<?php
// ============================================================================
// ai-agent.php - Customer-facing AI agent for chat-based order acceptance
// Builds an order from the cart, notifies the delivery boy via WhatsApp/in-app.
// ============================================================================
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/cart_service.php';

ksrEnsureSessionStarted();
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$cart = ksrCartGetState(getDBConnection());
$cartItems  = $cart['items'] ?? [];
$cartTotal  = (float)($cart['total'] ?? 0.0);
$cartCount  = (int)($cart['count'] ?? count($cartItems));

$error      = '';
$success    = '';
$orderId    = null;
$orderNumber= null;

// AJAX: place order from cart via AI agent (accepts order, notifies delivery boy)
if (isset($_GET['ajax']) && $_GET['ajax'] === 'place_order') {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'POST method required']);
        exit;
    }
    $pdo = null;
    try { $pdo = getDBConnection(); } catch (Throwable $e) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Service temporarily unavailable.']);
        exit;
    }

    if (empty($cartItems)) {
        echo json_encode(['success' => false, 'error' => 'Your cart is empty. Add items before placing an order.']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $name     = trim((string)($input['customer_name']     ?? $_POST['customer_name']     ?? ''));
    $phone    = trim((string)($input['customer_phone']    ?? $_POST['customer_phone']    ?? ''));
    $email    = trim((string)($input['customer_email']    ?? $_POST['customer_email']    ?? ''));
    $address  = trim((string)($input['address']           ?? $_POST['address']           ?? ''));
    $city     = trim((string)($input['city']              ?? $_POST['city']              ?? ''));
    $state    = trim((string)($input['state']             ?? $_POST['state']             ?? ''));
    $pincode  = trim((string)($input['pincode']           ?? $_POST['pincode']           ?? ''));
    $notes    = trim((string)($input['notes']             ?? $_POST['notes']             ?? ''));
    $paymentMethod = trim((string)($input['payment_method'] ?? $_POST['payment_method'] ?? 'cod'));

    if ($name === '' || $phone === '' || $address === '' || $city === '' || $pincode === '') {
        echo json_encode(['success' => false, 'error' => 'Please fill in name, phone, address, city and pincode.']);
        exit;
    }
    if (!preg_match('/^[0-9]{10,15}$/', preg_replace('/\D+/', '', $phone))) {
        echo json_encode(['success' => false, 'error' => 'Please enter a valid phone number.']);
        exit;
    }

    // Build line items from cart for order insertion
    $lineItems = [];
    $total = 0.0;
    foreach ($cartItems as $item) {
        $qty     = max(1, (int)($item['qty'] ?? $item['quantity'] ?? 1));
        $price   = (float)($item['price'] ?? 0.0);
        $lineTotal = $price * $qty;
        $total  += $lineTotal;
        $lineItems[] = [
            'id'    => (string)($item['id'] ?? $item['product_id'] ?? ''),
            'name'  => trim((string)($item['name'] ?? $item['item_name'] ?? '')),
            'qty'   => $qty,
            'price' => $price,
            'line_total' => $lineTotal,
            'variant' => $item['variant'] ?? null,
        ];
    }

    if ($total <= 0) {
        echo json_encode(['success' => false, 'error' => 'Could not calculate order total.']);
        exit;
    }

    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $year   = date('Y');
    $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');

    // Generate collision-safe order number
    $orderNumber = '';
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $countSql = $isSqlite
            ? "SELECT COUNT(*) FROM orders WHERE strftime('%Y', created_at) = '$year'"
            : "SELECT COUNT(*) FROM orders WHERE YEAR(created_at) = $year";
        $st = $pdo->query($countSql);
        $count = $st ? (int)$st->fetchColumn() : 0;
        $suffix = ($attempt === 0) ? '' : ('-' . strtoupper(bin2hex(random_bytes(2))));
        $orderNumber = 'KSR-' . $year . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT) . $suffix;
        $chk = $pdo->prepare('SELECT 1 FROM orders WHERE order_number = ? LIMIT 1');
        $chk->execute([$orderNumber]);
        if (!$chk->fetchColumn()) break;
    }
    if (empty($orderNumber)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Order reference generation failed.']);
        exit;
    }

    $nowExpr = $isSqlite ? "datetime('now')" : "NOW()";
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            INSERT INTO orders (
                order_number, user_id, name, email, phone, address, city, state, pincode,
                total, payment_method, transaction_id, payment_status, notes, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', $nowExpr)
        ");
        $stmt->execute([
            $orderNumber, $userId, $name, $email, $phone, $address, $city, $state, $pincode,
            $total, $paymentMethod, null, 'pending', $notes
        ]);
        $orderId = (int)$pdo->lastInsertId();

        // Insert order items
        if (function_exists('ksrInsertOrderItems')) {
            ksrInsertOrderItems($pdo, $orderId, $lineItems);
        } else {
            $itemStmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, name, qty, price, line_total, variant) VALUES (?, ?, ?, ?, ?, ?, ?)");
            foreach ($lineItems as $li) {
                $itemStmt->execute([
                    $orderId, $li['id'], $li['name'], $li['qty'], $li['price'], $li['line_total'], $li['variant']
                ]);
            }
        }

        // ---- Notify delivery boy (in-app + WhatsApp) ----
        $deliveryResult = ['notified' => 0, 'whatsapp' => []];
        if (function_exists('delivery_notify_new_order')) {
            $deliveryResult = delivery_notify_new_order($pdo, $orderId);
        }

        // Clear cart after successful order
        $_SESSION['cart'] = [];

        $pdo->commit();
        echo json_encode([
            'success' => true,
            'order_id'   => $orderId,
            'order_number' => $orderNumber,
            'total'      => $total,
            'message'    => 'Order placed successfully! The delivery boy has been notified.',
            'delivery'   => $deliveryResult
        ]);
        exit;
    } catch (Throwable $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Could not place order: ' . $e->getMessage()]);
        exit;
    }
}

// AJAX: return current cart state for the frontend drawer
if (isset($_GET['ajax']) && $_GET['ajax'] === 'cart_state') {
    header('Content-Type: application/json; charset=utf-8');
    $pdo = null;
    try { $pdo = getDBConnection(); } catch (Throwable $e) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Service temporarily available.']);
        exit;
    }
    $cart = ksrCartGetState($pdo);
    echo json_encode([
        'success' => true,
        'items'  => $cart['items'] ?? [],
        'total'  => (float)($cart['total'] ?? 0.0),
        'count'  => (int)($cart['count'] ?? count($cart['items'] ?? []))
    ]);
    exit;
}

// Page CSS inline (keeps this single-file page self-contained like other category pages)
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f7b3a">
<title>AI Agent · Chat &amp; Order · KSR GURU JI</title>
<link rel="icon" href="company_logo.jpg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
:root{
  --brand:#0f7b3a; --brand-dark:#0b5d29; --ink:#0f172a; --muted:#64748b;
  --line:#e2e8f0; --bg:#f8fafc; --card:#ffffff; --ok:#15803d; --warn:#b45309; --danger:#dc2626;
}
* { box-sizing: border-box; margin:0; padding:0; }
html { scroll-behavior: smooth; }
body{
  font-family:'Plus Jakarta Sans',system-ui,-apple-system,Segoe UI,Roboto,sans-serif;
  color:var(--ink); background:var(--bg); line-height:1.5;
}
a { color:var(--brand); text-decoration:none; }
.container{max-width:900px;margin:0 auto;padding:0 16px;}

/* Header */
.site-header{
  background:var(--card); border-bottom:1px solid var(--line); position:sticky; top:0; z-index:40;
}
.header-inner{display:flex;align-items:center;justify-content:space-between;padding:10px 0;}
.brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:1.15rem;color:var(--ink);}
.brand img{width:34px;height:34px;border-radius:8px;object-fit:cover;}
.brand b{color:var(--brand);}

/* Hero */
.hero{padding:26px 0 6px;text-align:center;}
.hero h1{font-size:1.5rem;color:var(--ink);margin-bottom:6px;}
.hero p{color:var(--muted);font-size:0.95rem;}

/* Chat area */
.chat-shell{border:1px solid var(--line);border-radius:16px;background:var(--card);overflow:hidden;display:flex;flex-direction:col;height:70vh;max-height:72vh;}
.chat-messages{flex:1;overflow-y:auto;padding:18px 18px 10px;display:flex;flex-direction:col;gap:12px;}
.msg{display:flex;gap:10px;max-width:80%;animation:fadeIn .25s ease both;}
.msg.me{margin-left:auto;flex-direction:row-reverse;}
.msg .bubble{padding:10px 14px;border-radius:14px;font-size:0.95rem;line-height:1.45;white-space:pre-wrap;word-break:break-word;}
.msg.me .bubble{background:var(--brand);color:#fff;border-bottom-right-radius:4px;}
.msg.them .bubble{background:#f1f5f9;color:var(--ink);border-bottom-left-radius:4px;}
.msg.meta{font-size:0.78rem;color:var(--muted);margin-top:3px;margin-bottom:6px;}
.msg.me .meta{margin-left:auto;text-align:right;}
@keyframes fadeIn{from{opacity:0;transform:translateY(6px);}to{opacity:1;transform:translateY(0);}}
.typing{font-size:0.85rem;color:var(--muted);font-style:italic;}
.empty-chat{margin-top:auto;display:flex;flex-direction:col;align-items:center;gap:8px;color:var(--muted);}

/* Quick chips */
.chips{display:flex;gap:8px;flex-wrap:wrap;justify-content:center;padding:10px 18px 6px;background:var(--card);border-bottom:1px solid var(--line);}
.chip{font-size:0.82rem;padding:6px 12px;border-radius:20px;border:1px solid var(--line);background:#fff;color:var(--ink);cursor:pointer;}
.chip:hover{border-color:var(--brand);color:var(--brand);}

/* Input */
.chat-input{padding:12px 18px 18px;background:var(--card);border-top:1px solid var(--line);}
.input-wrap{display:flex;gap:8px;border:1px solid var(--line);border-radius:12px;background:#fff;overflow:hidden;}
.input-wrap input{flex:1;border:none;padding:10px 14px;font:inherit;outline:none;}
.input-wrap button{border:none;background:var(--brand);color:#fff;padding:10px 16px;font:inherit;font-weight:600;cursor:pointer;}
.input-wrap button:hover{background:var(--brand-dark);}

/* Cart drawer */
.cart-drawer{border:1px solid var(--line);border-radius:16px;background:var(--card);margin-top:14px;padding:14px;}
.cart-drawer h3{font-size:1rem;margin-bottom:10px;color:var(--ink);}
.cart-list{max-height:220px;overflow-y:auto;border:1px solid var(--line);border-radius:10px;padding:8px;margin-bottom:10px;}
.cart-item{display:flex;gap:10px;padding:8px 6px;border-bottom:1px solid var(--line);font-size:0.88rem;}
.cart-item:last-child{border-bottom:none;}
.cart-item img{width:34px;height:34px;border-radius:6px;object-fit:cover;background:#f1f5f9;}
.cart-item .t{flex:1;}
.cart-item .p{color:var(--muted);font-size:0.82rem;}
.cart-total{display:flex;justify-content:space-between;font-weight:700;font-size:1rem;margin-top:8px;padding-top:8px;border-top:1px solid var(--line);}

/* Order form (shown after AI confirms) */
.order-form{border:1px solid var(--line);border-radius:16px;background:var(--card);padding:16px;margin-top:14px;display:none;}
.order-form h3{font-size:1rem;margin-bottom:12px;color:var(--ink);}
.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
@media (max-width:600px){.grid-2{grid-template-columns:1fr;}}
.field{display:flex;flex-direction:col;gap:6px;}
.field label{font-size:0.82rem;color:var(--muted);font-weight:600;}
.field input{padding:9px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;outline:none;}
.field input:focus{border-color:var(--brand);}
/* Make text-like fields text input; tel for phone */
.field input[type="text"],.field input[type="email"],.field input[type="tel"]{appearance:none;}
.btn-place{width:100%;background:var(--brand);color:#fff;border:none;padding:12px;border-radius:12px;font:inherit;font-weight:700;font-size:1rem;cursor:pointer;}
.btn-place:hover{background:var(--brand-dark);}
.btn-place:disabled{opacity:.6;cursor:not-allowed;}
.alert{padding:10px 12px;border-radius:10px;font-size:0.9rem;margin-bottom:12px;display:none;}
.alert.error{background:#fef2f2;border:1px solid #fecaca;color:var(--danger);}
.alert.ok{background:#f0fdf4;border:1px solid #bbf7d0;color:var(--ok);}

/* Empty state illustration-ish */
.empty-icon{font-size:2.2rem;margin-bottom:6px;opacity:.6;}
</style>
</head>
<body>
<div class="container">
  <header class="site-header">
    <div class="header-inner">
      <div class="brand"><img src="company_logo.jpg" alt="logo" onerror="this.style.visibility='hidden'"><b>KSR GURU JI</b> <span style="color:var(--muted);font-weight:500;font-size:.85rem;">· AI Agent</span></div>
      <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
    </div>
  </header>

  <section class="hero">
    <h1>Chat with our AI agent</h1>
    <p>Tell me what you need and I’ll build your cart — then place the order and notify the delivery boy.</p>
  </section>

  <div id="alert" class="alert error"></div>
  <div id="alert-ok" class="alert ok"></div>

  <div class="chat-shell">
    <div class="chat-messages" id="messages">
      <div class="msg them">
        <div class="bubble">Hi! I’m your KSR GURU JI shopping assistant. You can ask me to add items to your cart (e.g. “add 2 kg basmati rice”), view your cart, or place an order. What would you like?</div>
        <div class="meta">Agent</div>
      </div>
      <div class="empty-chat" id="emptyState" style="display:none;">
        <div class="empty-icon">🛒</div>
        <div>Your cart is empty</div>
      </div>
    </div>
    <div class="chips" id="chips"></div>
    <div class="chat-input">
      <div class="input-wrap">
        <input type="text" id="userInput" placeholder="Type your message…" autocomplete="off">
        <button id="sendBtn"><i class="fa-solid fa-paper-plane"></i></button>
      </div>
      <div class="typing" id="typing" style="display:none;margin-top:6px;">Agent is typing…</div>
    </div>
  </div>

  <!-- Cart drawer -->
  <div class="cart-drawer" id="cartDrawer" style="display:none;">
    <h3>Your cart <span id="cartCount" style="font-weight:500;color:var(--brand);"></span></h3>
    <div class="cart-list" id="cartList"></div>
    <div class="cart-total"><span>Total</span><span id="cartTotal">₹0.00</span></div>
  </div>

  <!-- Order acceptance form -->
  <div class="order-form" id="orderForm">
    <h3>Place your order</h3>
    <div id="orderAlert" class="alert error"></div>
    <div class="grid-2">
      <div class="field"><label>Full name</label><input type="text" id="cName" required></div>
      <div class="field"><label>Phone</label><input type="tel" id="cPhone" required></div>
      <div class="field"><label>Email</label><input type="email" id="cEmail"></div>
      <div class="field"><label>Address</label><input type="text" id="cAddress" required></div>
      <div class="field"><label>City</label><input type="text" id="cCity" required></div>
      <div class="field"><label>State</label><input type="text" id="cState" required></div>
      <div class="field"><label>Pincode</label><input type="text" id="cPincode" required></div>
      <div class="field" style="grid-column:1/-1;"><label>Notes (optional)</label><input type="text" id="cNotes" placeholder="e.g. leave at door"></div>
    </div>
    <div class="field" style="margin-top:10px;">
      <label style="font-size:.82rem;color:var(--muted);">Payment method</label>
      <select id="cPayment" style="padding:9px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;width:100%;background:#fff;">
        <option value="cod">Cash on Delivery</option>
        <option value="upi">UPI</option>
        <option value="card">Card</option>
      </select>
    </div>
    <button class="btn-place" id="placeOrderBtn">Place Order &amp; Notify Delivery Boy</button>
    <div id="orderSuccess" style="margin-top:10px;font-weight:700;color:var(--ok);display:none;"></div>
  </div>

  <p style="text-align:center;color:var(--muted);font-size:0.85rem;margin-top:10px;">KSR GURU JI · AI-powered chat ordering</p>
</div>

<script>
const messagesEl = document.getElementById('messages');
const userInput  = document.getElementById('userInput');
const sendBtn    = document.getElementById('sendBtn');
const typingEl   = document.getElementById('typing');
const alertEl    = document.getElementById('alert');
const alertOkEl  = document.getElementById('alert-ok');
const emptyEl    = document.getElementById('emptyState');
const chipsEl    = document.getElementById('chips');
const cartDrawer = document.getElementById('cartDrawer');
const cartListEl = document.getElementById('cartList');
const cartCountEl= document.getElementById('cartCount');
const cartTotalEl= document.getElementById('cartTotal');
const orderForm  = document.getElementById('orderForm');
const placeBtn   = document.getElementById('placeOrderBtn');
const orderAlert = document.getElementById('orderAlert');
const orderOk    = document.getElementById('orderSuccess');

let cart = <?php echo json_encode($cartItems); ?>;
let cartTotal = <?php echo json_encode($cartTotal); ?>;
let cartCount = <?php echo json_encode($cartCount); ?>;

function showAlert(el,msg){ el.textContent=msg; el.style.display='block'; }
function hideAlert(el){ el.style.display='none'; }

function addMsg(text,who){
  const div=document.createElement('div');
  div.className='msg '+(who==='me'?'me':'them');
  const bubble=document.createElement('div'); bubble.className='bubble'; bubble.textContent=text;
  const meta=document.createElement('div'); meta.className='meta'; meta.textContent=who==='me'?'You':'Agent';
  div.appendChild(bubble); div.appendChild(meta);
  messagesEl.appendChild(div);
  messagesEl.scrollTop=messagesEl.scrollHeight;
  return div;
}
function setTyping(on){ typingEl.style.display=on?'block':'none'; if(on) messagesEl.scrollTop=messagesEl.scrollHeight; }

function renderCart(){
  cartCountEl.textContent = cartCount;
  cartTotalEl.textContent = '₹'+cartTotal.toFixed(2);
  if(cart.length===0){
    cartDrawer.style.display='none';
    emptyEl.style.display='flex';
    chipsEl.innerHTML='';
    return;
  }
  cartDrawer.style.display='block';
  emptyEl.style.display='none';
  cartListEl.innerHTML='';
  cart.forEach(it=>{
    const d=document.createElement('div'); d.className='cart-item';
    const img=document.createElement('img'); img.src=(it.image||'company_logo.jpg'); img.alt='';
    const t=document.createElement('div'); t.className='t';
    const name=document.createElement('div'); name.textContent=it.name+(it.variant?' · '+it.variant:'');
    const p=document.createElement('div'); p.className='p'; p.textContent='₹'+(Number(it.price||0)*it.qty).toFixed(2)+' × '+it.qty;
    t.appendChild(name); t.appendChild(p);
    d.appendChild(img); d.appendChild(t);
    cartListEl.appendChild(d);
  });
  // quick chips from cart
  chipsEl.innerHTML='';
  const view=document.createElement('button'); view.className='chip'; view.textContent='View cart'; view.onclick=()=>{cartDrawer.scrollIntoView({behavior:'smooth'});};
  const place=document.createElement('button'); place.className='chip'; place.textContent='Place order'; place.style.background=window.getComputedStyle(document.documentElement).getPropertyValue('--brand'); place.style.color='#fff'; place.style.borderColor='transparent'; place.onclick=()=>{orderForm.style.display='block';orderForm.scrollIntoView({behavior:'smooth'});};
  chipsEl.appendChild(view); chipsEl.appendChild(place);
}
renderCart();

async function loadCartFromServer(){
  try{
    const r=await fetch('ai-agent.php?ajax=cart_state',{credentials:'same-origin'});
    const j=await r.json();
    if(j.success){
      cart=j.items||[]; cartTotal=Number(j.total||0); cartCount=Number(j.count||cart.length); renderCart();
    }
  }catch(e){}
}

async function sendMessage(){
  const text=userInput.value.trim();
  if(!text) return;
  userInput.value='';
  addMsg(text,'me');
  setTyping(true);
  try{
    const r=await fetch('ai-enterprise/api.php?action=chat',{
      method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({message:text,category:'shopping',language:'en'})
    });
    const j=await r.json();
    setTyping(false);
    if(j.success){
      addMsg(j.reply||'I’m not sure how to help with that.','them');
      // If the agent confirms an order intent, offer to place it
      const low=(j.reply||'').toLowerCase();
      if((low.includes('place')||low.includes('order')||low.includes('checkout')) && cart.length>0){
        orderForm.style.display='block';
      }
    }else{
      addMsg(j.error||'Sorry, something went wrong.','them');
    }
  }catch(e){
    setTyping(false);
    addMsg('Could not reach the agent. Please try again.','them');
  }
}
sendBtn.onclick=sendMessage;
userInput.addEventListener('keydown',e=>{ if(e.key==='Enter') sendMessage(); });

// Place order from cart
placeBtn.onclick=async()=>{
  hideAlert(orderAlert); orderOk.style.display='none'; placeBtn.disabled=true;
  const payload={
    customer_name:document.getElementById('cName').value,
    customer_phone:document.getElementById('cPhone').value,
    customer_email:document.getElementById('cEmail').value,
    address:document.getElementById('cAddress').value,
    city:document.getElementById('cCity').value,
    state:document.getElementById('cState').value,
    pincode:document.getElementById('cPincode').value,
    notes:document.getElementById('cNotes').value,
    payment_method:document.getElementById('cPayment').value
  };
  try{
    const r=await fetch('ai-agent.php?ajax=place_order',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
    const j=await r.json();
    if(j.success){
      orderOk.textContent='Order '+j.order_number+' placed (₹'+Number(j.total).toFixed(2)+'). Delivery boy notified.';
      orderOk.style.display='block';
      orderForm.style.display='none';
      cart=[]; cartTotal=0; cartCount=0; renderCart();
      addMsg('Great! Order '+j.order_number+' has been placed and the delivery boy has been notified.','them');
    }else{
      showAlert(orderAlert,j.error||'Could not place order.');
    }
  }catch(e){
    showAlert(orderAlert,'Network error. Please try again.');
  }finally{
    placeBtn.disabled=false;
  }
};

// Initial cart load
loadCartFromServer();
</script>
</body>
</html>
