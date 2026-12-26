<?php
// ============================================================
// suggestion-box-unified.php
// CONSOLIDATED: Product Suggestions + Medical Suggestions
// Replaces: suggestion-box.php, final-suggest.php, final-suggestion-box.php
// ============================================================
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

// --- CSRF helpers ---
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}

function validateCsrf(): void
{
  if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(419);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Session expired. Please reload the page.']);
    exit;
  }
}

// --- WhatsApp notification helper (WhatsApp Business Platform template) ---
function sendWhatsAppConfirmation(string $phone, string $requestId, string $type, string $location = ''): void
{
  if (!defined('WHATSAPP_ACCESS_TOKEN') || !defined('WHATSAPP_PHONE_NUMBER_ID')) {
    error_log('WhatsApp credentials not set; skipping message to ' . $phone);
    return;
  }
  $accessToken = WHATSAPP_ACCESS_TOKEN;
  $phoneNumberId = WHATSAPP_PHONE_NUMBER_ID;
  $templateName = $type === 'product' ? 'product_suggestion' : 'medical_suggestion';
  $url = "https://graph.facebook.com/v20.0/{$phoneNumberId}/messages";
  $payload = [
    "messaging_product" => "whatsapp",
    "to" => $phone,
    "type" => "template",
    "template" => [
      "name" => $templateName,
      "language" => ["code" => "en_US"],
      "components" => [
        [
          "type" => "body",
          "parameters" => [
            ["type" => "text", "text" => $requestId],
            ["type" => "text", "text" => $location]
          ]
        ]
      ]
    ]
  ];
  $ch = curl_init($url);
  curl_setopt($ch, CURLOPT_POST, true);
  curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch, CURLOPT_TIMEOUT, 15);
  curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer {$accessToken}",
    "Content-Type: application/json"
  ]);
  $response = curl_exec($ch);
  $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $curlError = curl_error($ch);
  curl_close($ch);
  file_put_contents('whatsapp_log.txt', date('Y-m-d H:i:s') . " - Sent {$type} to {$phone} (Req {$requestId}) HTTP {$httpCode} " . ($curlError ? 'ERR:' . $curlError : '') . "\n", FILE_APPEND);
}

// --- Database: ensure tables exist (idempotent) ---
$pdo = null;
try {
  $pdo = getDBConnection();
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
  $isSqlite = $driver === 'sqlite';
  $autoInc = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
  $ts      = $isSqlite ? "TEXT DEFAULT (datetime('now'))" : 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP';

  $pdo->exec("CREATE TABLE IF NOT EXISTS product_suggestions (
        id $autoInc,
        user_id INT NULL,
        product_name VARCHAR(255) NOT NULL,
        category_id INT NULL,
        category_name VARCHAR(100) NULL,
        details TEXT NULL,
        preferred_price DECIMAL(10,2) NULL,
        customer_name VARCHAR(100) NOT NULL,
        customer_phone VARCHAR(15) NOT NULL,
        customer_email VARCHAR(150) NULL,
        request_id VARCHAR(50) NOT NULL UNIQUE,
        status VARCHAR(30) DEFAULT 'pending',
        admin_notes TEXT NULL,
        created_at $ts
    )");

  $pdo->exec("CREATE TABLE IF NOT EXISTS suggestions_medical (
        id VARCHAR(36) PRIMARY KEY,
        user_id INT NULL,
        patient_name VARCHAR(255) NOT NULL,
        age INT NOT NULL,
        gender VARCHAR(20) NOT NULL,
        shop_name VARCHAR(255) NOT NULL DEFAULT 'KSR GURU JI Pharmacy',
        symptoms TEXT NULL,
        suggested_meds TEXT NULL,
        diagnosis VARCHAR(255) NULL,
        date TEXT NULL,
        doctor_name VARCHAR(255) NULL,
        suggestion TEXT NOT NULL,
        payment VARCHAR(100) NULL,
        payment_status VARCHAR(50) DEFAULT 'Paid',
        upi_id VARCHAR(100) NULL,
        prescription_image TEXT NULL,
        resolved INTEGER DEFAULT 0,
        created_at $ts
    )");
} catch (Throwable $e) {
  error_log('suggestion-box-unified table init: ' . $e->getMessage());
}

// --- Prefill from query string (redirected from search) ---
$prefillProduct = trim((string)($_GET['product'] ?? ''));
$isNotFoundRedirect = !empty($_GET['not_found']);
$activeTab = $_GET['tab'] ?? 'product'; // 'product' | 'medical'

// --- API: JSON responses ---
if (isset($_GET['ajax'])) {
  header('Content-Type: application/json');
  $action = $_GET['ajax'];

  if ($action === 'submit_product' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $productName   = trim((string)($_POST['product_name'] ?? ''));
    $customerPhone = preg_replace('/[^0-9]/', '', (string)($_POST['customer_phone'] ?? ''));
    $customerName  = trim((string)($_POST['customer_name'] ?? ''));
    $details       = trim((string)($_POST['details'] ?? ''));
    $preferredPrice = !empty($_POST['preferred_price']) ? (float)$_POST['preferred_price'] : null;
    $categoryId    = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
    $customerEmail = filter_var(trim((string)($_POST['customer_email'] ?? '')), FILTER_SANITIZE_EMAIL);

    if (empty($productName)) {
      echo json_encode(['success' => false, 'error' => 'Product name required.']);
      exit;
    }
    if (strlen($customerName) < 2) {
      echo json_encode(['success' => false, 'error' => 'Please enter your full name.']);
      exit;
    }
    if (strlen($customerPhone) < 10) {
      echo json_encode(['success' => false, 'error' => 'Valid 10-digit phone number required.']);
      exit;
    }
    if (!empty($customerEmail) && !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
      echo json_encode(['success' => false, 'error' => 'Please enter a valid email address.']);
      exit;
    }

    try {
      $requestId = 'KSR-PROD-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
      $categoryName = null;
      if ($categoryId) {
        $st = $pdo->prepare("SELECT name FROM categories WHERE id = ? LIMIT 1");
        $st->execute([$categoryId]);
        $categoryName = $st->fetchColumn() ?: null;
      }
      $userId = $_SESSION['user_id'] ?? null;
      $stmt = $pdo->prepare("INSERT INTO product_suggestions
                (user_id, product_name, category_id, category_name, details, preferred_price, customer_name, customer_phone, customer_email, request_id)
                VALUES (?,?,?,?,?,?,?,?,?,?)");
      $stmt->execute([$userId, $productName, $categoryId, $categoryName, $details, $preferredPrice, $customerName, $customerPhone, $customerEmail, $requestId]);
      $location = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
      sendWhatsAppConfirmation($customerPhone, $requestId, 'product', $location);
      echo json_encode(['success' => true, 'request_id' => $requestId, 'message' => "✅ Thank you! We'll notify you when {$productName} is available. Ref: {$requestId}"]);
    } catch (Throwable $e) {
      error_log('product_suggestion insert: ' . $e->getMessage());
      echo json_encode(['success' => false, 'error' => 'Server error. Please try again.']);
    }
    exit;
  }

  if ($action === 'submit_medical' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $patientName  = trim((string)($_POST['patient_name'] ?? ''));
    $age          = (int)($_POST['age'] ?? 0);
    $gender       = trim((string)($_POST['gender'] ?? ''));
    $symptoms     = trim((string)($_POST['symptoms'] ?? ''));
    $suggestion   = trim((string)($_POST['suggestion'] ?? ''));
    $diagnosis    = trim((string)($_POST['diagnosis'] ?? ''));
    $suggestedMeds = trim((string)($_POST['suggested_meds'] ?? ''));
    $doctorName   = trim((string)($_POST['doctor_name'] ?? ''));
    $payment      = trim((string)($_POST['payment'] ?? 'Cash on Delivery'));

    if (empty($patientName) || $age < 1 || empty($gender) || empty($suggestion)) {
      echo json_encode(['success' => false, 'error' => 'Patient name, age, gender and suggestion are required.']);
      exit;
    }

    try {
      $requestId = 'KSR-MED-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
      $userId = $_SESSION['user_id'] ?? null;
      $shopName = trim((string)($_POST['shop_name'] ?? 'KSR GURU JI Pharmacy'));
      $stmt = $pdo->prepare("INSERT INTO suggestions_medical
                (id, user_id, patient_name, age, gender, shop_name, symptoms, diagnosis, suggested_meds, date, doctor_name, suggestion, payment)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
      $stmt->execute([$requestId, $userId, $patientName, $age, $gender, $shopName, $symptoms, $diagnosis, $suggestedMeds, date('Y-m-d'), $doctorName, $suggestion, $payment]);
      echo json_encode(['success' => true, 'request_id' => $requestId, 'message' => "✅ Medical suggestion submitted. Ref: {$requestId}"]);
    } catch (Throwable $e) {
      error_log('medical_suggestion insert: ' . $e->getMessage());
      echo json_encode(['success' => false, 'error' => 'Server error. Please try again.']);
    }
    exit;
  }

  echo json_encode(['success' => false, 'error' => 'Unknown action.']);
  exit;
}

// --- Categories for dropdown ---
$categories = [];
try {
  if ($pdo) {
    $categories = $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
  }
} catch (Throwable $ignore) {
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
  <title>Suggestion Box – KSR GURU JI</title>
  <link rel="manifest" href="/manifest.json">
  <meta name="theme-color" content="#0f7b3a">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="suggestion-box-style.css">
</head>
<body>
  <header class="sb-header">
    <a href="/index.php" class="sb-back" aria-label="Go back to home"><i class="fas fa-arrow-left"></i> Home</a>
    <div class="sb-title">
      <i class="fas fa-lightbulb"></i>
      <span>Suggestion Box</span>
    </div>
    <a href="https://wa.me/918762474406?text=Hello%20KSR%20GURU%20JI" class="sb-wa" target="_blank" rel="noopener" aria-label="WhatsApp KSR GURU JI"><i class="fab fa-whatsapp"></i> Chat</a>
  </header>

  <div class="sb-container">
    <?php if ($isNotFoundRedirect): ?>
      <div class="sb-alert sb-alert-info" role="status">
        We searched for <strong><?= htmlspecialchars($prefillProduct) ?></strong> but couldn't find it in our store. Use the form below to request it!
      </div>
    <?php endif; ?>

    <div class="sb-tabs">
      <button class="sb-tab-btn <?= $activeTab === 'product' ? 'active' : '' ?>" onclick="showTab('product')" role="tab" aria-selected="<?= $activeTab === 'product' ? 'true' : 'false' ?>">
        <i class="fas fa-box"></i> Product Request
      </button>
      <button class="sb-tab-btn <?= $activeTab === 'medical' ? 'active' : '' ?>" onclick="showTab('medical')" role="tab" aria-selected="<?= $activeTab === 'medical' ? 'true' : 'false' ?>">
        <i class="fas fa-notes-medical"></i> Medical Suggestion
      </button>
    </div>

    <!-- Product Suggestion Tab -->
    <div class="sb-tab-pane <?= $activeTab === 'product' ? 'active' : '' ?>" id="tab-product" role="tabpanel">
      <div class="sb-card">
        <div id="prod-alert" class="sb-alert"></div>
        <form id="prod-form" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
          <div class="sb-field">
            <label>Product Name <span class="req">*</span></label>
            <input name="product_name" required placeholder="e.g. Ashirwad Atta 10kg" value="<?= htmlspecialchars($prefillProduct) ?>" aria-required="true">
          </div>
          <div class="sb-field">
            <label>Category <span class="hint">(optional)</span></label>
            <select name="category_id">
              <option value="">— Select Category —</option>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="sb-field">
            <label>Preferred Price ₹ <span class="hint">(optional)</span></label>
            <input name="preferred_price" type="number" min="0" step="0.01" placeholder="e.g. 250.00" aria-label="Preferred price">
          </div>
          <div class="sb-field">
            <label>Details <span class="hint">(brand, weight, quantity, etc.)</span></label>
            <textarea name="details" rows="3" placeholder="Any details about the product..."></textarea>
          </div>
          <div class="sb-field">
            <label>Your Name <span class="req">*</span></label>
            <input name="customer_name" required placeholder="Your full name" aria-required="true">
          </div>
          <div class="sb-field">
            <label>Mobile Number <span class="req">*</span></label>
            <input name="customer_phone" required type="tel" placeholder="10-digit mobile number" maxlength="10" inputmode="numeric" aria-required="true">
          </div>
          <div class="sb-field">
            <label>Email <span class="hint">(optional)</span></label>
            <input name="customer_email" type="email" placeholder="yourname@email.com">
          </div>
          <button type="submit" class="sb-btn sb-btn-primary" id="prod-submit">
            <i class="fas fa-paper-plane"></i> Submit Product Request
          </button>
        </form>
      </div>
    </div>

    <!-- Medical Suggestion Tab -->
    <div class="sb-tab-pane <?= $activeTab === 'medical' ? 'active' : '' ?>" id="tab-medical" role="tabpanel">
      <div class="sb-card">
        <div id="med-alert" class="sb-alert"></div>
        <form id="med-form" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
          <div class="sb-field">
            <label>Patient Name <span class="req">*</span></label>
            <input name="patient_name" required placeholder="Patient full name" aria-required="true">
          </div>
          <div class="sb-row-2">
            <div class="sb-field">
              <label>Age <span class="req">*</span></label>
              <input name="age" required type="number" min="1" max="120" placeholder="Age" aria-required="true">
            </div>
            <div class="sb-field">
              <label>Gender <span class="req">*</span></label>
              <select name="gender" required aria-required="true">
                <option value="">— Select —</option>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
                <option value="Other">Other</option>
              </select>
            </div>
          </div>
          <div class="sb-field">
            <label>Symptoms <span class="hint">(optional)</span></label>
            <textarea name="symptoms" rows="3" placeholder="Describe the symptoms..."></textarea>
          </div>
          <div class="sb-row-2">
            <div class="sb-field">
              <label>Diagnosis <span class="hint">(optional)</span></label>
              <input name="diagnosis" placeholder="e.g. Fever, Cold">
            </div>
            <div class="sb-field">
              <label>Suggested Medicines <span class="hint">(optional)</span></label>
              <input name="suggested_meds" placeholder="Names of medicines you need...">
            </div>
          </div>
          <div class="sb-field">
            <label>Doctor Name <span class="hint">(optional)</span></label>
            <input name="doctor_name" placeholder="Prescribing doctor's name">
          </div>
          <div class="sb-field">
            <label>Your Suggestion / Message <span class="req">*</span></label>
            <textarea name="suggestion" required rows="3" placeholder="Describe what you need or any additional notes..." aria-required="true"></textarea>
          </div>
          <div class="sb-field">
            <label>Payment Method</label>
            <select name="payment">
              <option value="Cash on Delivery">Cash on Delivery</option>
              <option value="UPI">UPI</option>
              <option value="Online">Online</option>
            </select>
          </div>
          <button type="submit" class="sb-btn sb-btn-primary" id="med-submit">
            <i class="fas fa-paper-plane"></i> Submit Medical Suggestion
          </button>
        </form>
      </div>
    </div>

  </div>

  <script>
    function showTab(tab) {
      document.querySelectorAll('.sb-tab-btn').forEach(b => b.classList.remove('active'));
      document.querySelectorAll('.sb-tab-pane').forEach(p => p.classList.remove('active'));
      document.getElementById('tab-' + tab).classList.add('active');
      document.querySelectorAll('.sb-tab-btn').forEach(b => {
        if (b.textContent.toLowerCase().includes(tab === 'product' ? 'product' : 'medical')) b.classList.add('active');
      });
      document.getElementById('tab-' + tab).setAttribute('aria-selected', 'true');
      document.getElementById('tab-product').setAttribute('aria-selected', tab === 'product' ? 'true' : 'false');
      document.getElementById('tab-medical').setAttribute('aria-selected', tab === 'medical' ? 'true' : 'false');
    }

    function showAlert(id, type, msg) {
      const el = document.getElementById(id);
      el.className = 'sb-alert sb-alert-' + type;
      el.textContent = msg;
      el.style.display = 'block';
      el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      setTimeout(() => { el.style.display = 'none'; }, 7000);
    }

    function setBtnState(btnId, loading) {
      const btn = document.getElementById(btnId);
      if (loading) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Submitting…';
      } else {
        btn.disabled = false;
        const isMed = btnId === 'med-submit';
        btn.innerHTML = (isMed ? '<i class="fas fa-paper-plane"></i> Submit Medical Suggestion' : '<i class="fas fa-paper-plane"></i> Submit Product Request');
      }
    }

    document.getElementById('prod-form').addEventListener('submit', async function(e) {
      e.preventDefault();
      setBtnState('prod-submit', true);
      showAlert('prod-alert', '', '');
      const fd = new FormData(this);
      try {
        const res = await fetch('?ajax=submit_product', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.success) {
          showAlert('prod-alert', 'success', data.message);
          this.reset();
        } else {
          showAlert('prod-alert', 'error', data.error || 'Submission failed.');
        }
      } catch (err) {
        showAlert('prod-alert', 'error', 'Network error. Please try again.');
      } finally {
        setBtnState('prod-submit', false);
      }
    });

    document.getElementById('med-form').addEventListener('submit', async function(e) {
      e.preventDefault();
      setBtnState('med-submit', true);
      showAlert('med-alert', '', '');
      const fd = new FormData(this);
      try {
        const res = await fetch('?ajax=submit_medical', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.success) {
          showAlert('med-alert', 'success', data.message);
          this.reset();
        } else {
          showAlert('med-alert', 'error', data.error || 'Submission failed.');
        }
      } catch (err) {
        showAlert('med-alert', 'error', 'Network error. Please try again.');
      } finally {
        setBtnState('med-submit', false);
      }
    });
  </script>
</body>
</html>
