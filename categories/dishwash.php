<?php
// ============================================================
// dishwash.php - Dynamic Dishwash product page (FIXED)
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../session.php';
require_once __DIR__ . '/../functions.php';
// Start session
ksrEnsureSessionStarted();
// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
  $_SESSION['cart'] = [];
}
// Handle AJAX requests for this page
if (isset($_GET['ajax'])) {
  header('Content-Type: application/json; charset=utf-8');
  $action = $_GET['ajax'] ?? '';
  switch ($action) {
    case 'products':
      $search = $_GET['search'] ?? '';
      echo json_encode(getDishwashProducts($search));
      exit;
    case 'cart':
      require_once __DIR__ . '/../includes/cart_service.php';
      $cartPdo = null;
      try {
        $cartPdo = getDBConnection();
      } catch (Throwable $e) {
        $cartPdo = null;
      }
      echo json_encode(ksrCartGetState($cartPdo)['cart'], JSON_UNESCAPED_UNICODE);
      exit;
    case 'add_cart':
      if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
        exit;
      }
      require_once __DIR__ . '/../includes/cart_service.php';
      $submittedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
      if ($submittedCsrf !== null && $submittedCsrf !== '' && !ksrVerifyCsrfToken((string)$submittedCsrf)) {
        http_response_code(419);
        echo json_encode(['success' => false, 'error' => 'Security token expired. Please refresh the page and try again.', 'csrf_token' => ksrCsrfToken()], JSON_UNESCAPED_UNICODE);
        exit;
      }
      $pdo = null;
      try {
        $pdo = getDBConnection();
      } catch (Throwable $e) {
        $pdo = null;
      }
      if (!$pdo) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Service temporarily unavailable.', 'csrf_token' => ksrCsrfToken()], JSON_UNESCAPED_UNICODE);
        exit;
      }
      $rawId = trim((string)($_POST['id'] ?? ''));
      $id = (int)$rawId;
      $qty = max(1, min(999, (int)($_POST['qty'] ?? ($_POST['quantity'] ?? 1))));
      $clientName = trim((string)($_POST['name'] ?? ''));
      $variant = trim((string)($_POST['variant'] ?? ''));
      $resolvedInput = [
        'id'              => $rawId,
        'qty'             => $qty,
        'variant'         => $variant !== '' ? $variant : null,
        'name'            => $clientName,
        'kn'              => trim((string)($_POST['kn'] ?? '')),
        'image'           => trim((string)($_POST['image'] ?? '')),
        'price'           => 0,
        'store'           => 'dishwash',
        'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? ($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ''))),
      ];
      if ($id > 0) {
        $dbProd = function_exists('getProductById') ? getProductById($id) : null;
        $fallbackHit = null;
        foreach (getFallbackDishwashProducts() as $fp) {
          if ((int)$fp['id'] === $id && ($clientName === '' || strcasecmp(trim((string)$fp['name']), $clientName) === 0)) {
            $fallbackHit = $fp;
            break;
          }
        }
        if ($dbProd && ($clientName === '' ? !$fallbackHit || strcasecmp(trim((string)$dbProd['name']), (string)$fallbackHit['name']) === 0 : strcasecmp(trim((string)$dbProd['name']), $clientName) === 0)) {
          $resolvedInput['name'] = (string)$dbProd['name'];
          $resolvedInput['kn'] = (string)($dbProd['kn_name'] ?? $dbProd['name']);
          $resolvedInput['price'] = (float)($dbProd['price'] ?? 0);
          $resolvedInput['store'] = '';
        } elseif ($fallbackHit) {
          $resolvedInput['name'] = (string)$fallbackHit['name'];
          $resolvedInput['kn'] = (string)($fallbackHit['kn_name'] ?? $fallbackHit['nameKn'] ?? $fallbackHit['name']);
          $resolvedInput['price'] = (float)($fallbackHit['price'] ?? 0);
          $resolvedInput['image'] = (string)($fallbackHit['imageUrl'] ?? $fallbackHit['image'] ?? $resolvedInput['image']);
          $resolvedInput['store'] = 'dishwash';
        }
      }
      $resp = ksrCartAddItem($pdo, $resolvedInput);
      $status = (int)($resp['http_status'] ?? 200);
      unset($resp['http_status']);
      if ($status >= 400) {
        http_response_code($status);
      }
      echo json_encode($resp, JSON_UNESCAPED_UNICODE);
      exit;
    case 'update_cart':
      if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
        exit;
      }
      require_once __DIR__ . '/../includes/cart_service.php';
      $submittedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
      if ($submittedCsrf !== null && $submittedCsrf !== '' && !ksrVerifyCsrfToken((string)$submittedCsrf)) {
        http_response_code(419);
        echo json_encode(['success' => false, 'error' => 'Security token expired. Please refresh the page and try again.', 'csrf_token' => ksrCsrfToken()], JSON_UNESCAPED_UNICODE);
        exit;
      }
      $pdo = null;
      try {
        $pdo = getDBConnection();
      } catch (Throwable $e) {
        $pdo = null;
      }
      if (!$pdo) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Service temporarily unavailable.', 'csrf_token' => ksrCsrfToken()], JSON_UNESCAPED_UNICODE);
        exit;
      }
      $id = trim((string)($_POST['id'] ?? ''));
      $qty = (int)($_POST['qty'] ?? 0);
      $resp = ksrCartUpdateItem($pdo, $qty <= 0 ? 'remove' : 'update', $id, $qty);
      $status = (int)($resp['http_status'] ?? 200);
      unset($resp['http_status']);
      if ($status >= 400) {
        http_response_code($status);
      }
      echo json_encode($resp, JSON_UNESCAPED_UNICODE);
      exit;
    case 'remove_cart':
      if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
        exit;
      }
      require_once __DIR__ . '/../includes/cart_service.php';
      $submittedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
      if ($submittedCsrf !== null && $submittedCsrf !== '' && !ksrVerifyCsrfToken((string)$submittedCsrf)) {
        http_response_code(419);
        echo json_encode(['success' => false, 'error' => 'Security token expired. Please refresh the page and try again.', 'csrf_token' => ksrCsrfToken()], JSON_UNESCAPED_UNICODE);
        exit;
      }
      $pdo = null;
      try {
        $pdo = getDBConnection();
      } catch (Throwable $e) {
        $pdo = null;
      }
      if (!$pdo) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Service temporarily unavailable.', 'csrf_token' => ksrCsrfToken()], JSON_UNESCAPED_UNICODE);
        exit;
      }
      $id = trim((string)($_POST['id'] ?? ''));
      $resp = ksrCartUpdateItem($pdo, 'remove', $id, 0);
      $status = (int)($resp['http_status'] ?? 200);
      unset($resp['http_status']);
      if ($status >= 400) {
        http_response_code($status);
      }
      echo json_encode($resp, JSON_UNESCAPED_UNICODE);
      exit;
    case 'clear_cart':
      if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
        exit;
      }
      require_once __DIR__ . '/../includes/cart_service.php';
      $submittedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
      if ($submittedCsrf !== null && $submittedCsrf !== '' && !ksrVerifyCsrfToken((string)$submittedCsrf)) {
        http_response_code(419);
        echo json_encode(['success' => false, 'error' => 'Security token expired. Please refresh the page and try again.', 'csrf_token' => ksrCsrfToken()], JSON_UNESCAPED_UNICODE);
        exit;
      }
      $pdo = null;
      try {
        $pdo = getDBConnection();
      } catch (Throwable $e) {
        $pdo = null;
      }
      if (!$pdo) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Service temporarily unavailable.', 'csrf_token' => ksrCsrfToken()], JSON_UNESCAPED_UNICODE);
        exit;
      }
      $resp = ksrCartUpdateItem($pdo, 'clear', '', 0);
      $status = (int)($resp['http_status'] ?? 200);
      unset($resp['http_status']);
      if ($status >= 400) {
        http_response_code($status);
      }
      echo json_encode($resp, JSON_UNESCAPED_UNICODE);
      exit;
    default:
      echo json_encode(['error' => 'Invalid action']);
      exit;
  }
}
// ============================================================
// HELPER: Normalize image path (Windows → web-relative)
// ============================================================
if (!function_exists('normalizeImagePath')) {
  function normalizeImagePath(?string $rawPath): string
  {
    return ksrNormalizeFlatImage($rawPath);
  }
}
// ============================================================
// FETCH DISHWASH PRODUCTS FROM DATABASE (PDO)
// ============================================================
function getDishwashProducts(string $search = ''): array
{
  try {
    $pdo = getDBConnection();
    $schema = getProductSchemaInfo();
    $descCol = $schema["desc_col"];
    $imgCol = $schema["img_col"];
    $sql = "SELECT p.id, p.name, p.kn_name, p.price, p.category_id, p.icon, p.emoji, p.is_featured,
                       c.name AS category_name, c.kn_name AS category_kn,
                       {$descCol} AS description_en,
                       {$imgCol} AS image
                FROM products p
                JOIN categories c ON p.category_id = c.id
                WHERE (c.slug = 'dishwash' OR c.id = 'dishwash' OR c.name LIKE '%Dish%')";
    $params = [];
    if ($search !== '') {
      $sql .= " AND (p.name LIKE ? OR p.kn_name LIKE ? OR {$descCol} LIKE ?)";
      $searchWild = '%' . $search . '%';
      $params[] = $searchWild;
      $params[] = $searchWild;
      $params[] = $searchWild;
    }
    $sql .= " ORDER BY p.name ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
      $row['description_en'] = $row['description_en'] ?? 'Quality dishwash product';
      if (!empty($row['image'])) {
        $row['image'] = normalizeImagePath($row['image']);
      }
      $row['variants'] = [['label' => '1 unit', 'price' => $row['price']]];
      $row['subcategory'] = 'accessories';
      if (stripos($row['name'], 'liquid') !== false || stripos($row['name'], 'gel') !== false) {
        $row['subcategory'] = 'liquid';
      } elseif (stripos($row['name'], 'powder') !== false) {
        $row['subcategory'] = 'powder';
      }
    }
    return $rows;
  } catch (Throwable $e) {
    return [];
  }
}
// ============================================================
// FALLBACK: If no products from DB, load static data from JSON
// ============================================================
function getFallbackDishwashProducts(): array
{
  static $fallback = null;
  if ($fallback !== null) {
    return $fallback;
  }
  $jsonPath = __DIR__ . '/dishwash-fallback.json';
  if (file_exists($jsonPath)) {
    $fallback = json_decode(file_get_contents($jsonPath), true);
    if (is_array($fallback)) {
      return $fallback;
    }
  }
  $json = '[
  {"id":1,"name":"Vim Dishwash Liquid Gel Lemon","nameKn":"Vim ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್ ಜೆಲ್ ಲಿಂಬೆ","category":"liquid","price":932,"imageUrl":"images\\\\Vim Dishwash Liquid Gel Lemon 930.jpg","description":"Lemon fresh gel, cuts grease effectively."},
  {"id":2,"name":"Pril Dishwash Liquid Lime","nameKn":"Pril ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್ ಲೈಮ್","category":"liquid","price":192,"imageUrl":"images\\\\Pril Dishwash Liquid Lime 190.jpg","description":"Lime scented, gentle on hands."},
  {"id":3,"name":"Exo Dishwash Liquid","nameKn":"Exo ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":112,"imageUrl":"images\\\\Exo Dishwash Liquid 200.jpg","description":"Powerful degreaser, economical."},
  {"id":4,"name":"Genteel Dishwash Liquid","nameKn":"Genteel ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":107,"imageUrl":"images\\\\Genteel Dishwash Liquid 101.jpg","description":"Mild on skin, tough on stains."},
  {"id":5,"name":"Fortune Dishwash Liquid","nameKn":"Fortune ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":262,"imageUrl":"images\\\\Fortune Dishwash Liquid 260.jpg","description":"Budget-friendly, removes oil quickly."},
  {"id":6,"name":"Godrej Ezee Dishwash Liquid","nameKn":"Godrej Ezee ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":132,"imageUrl":"images\\\\Godrej Ezee Dishwash Liquid 250.jpg","description":"Powerful formula, safe for utensils."},
  {"id":7,"name":"Amazon Brand Presto Dishwash Liquid","nameKn":"Amazon Presto ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":101,"imageUrl":"images\\\\Amazon Brand Presto Dishwash Liquid 450.jpg","description":"Value pack, long-lasting."},
  {"id":8,"name":"Herbal Strategi Dishwash Liquid","nameKn":"Herbal Strategi ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":322,"imageUrl":"images\\\\Herbal Strategi Dishwash Liquid 320.jpg","description":"Natural ingredients, eco-friendly."},
  {"id":9,"name":"Safewash Dishwash Liquid","nameKn":"Safewash ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":232,"imageUrl":"images\\\\Safewash Dishwash Liquid 225.jpg","description":"Antibacterial, fresh fragrance."},
  {"id":10,"name":"Clean Mate Dishwash Liquid","nameKn":"Clean Mate ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":142,"imageUrl":"images\\\\Clean Mate Dishwash Liquid 132.jpg","description":"Daily use, effective on grease."},
  {"id":41,"name":"Vim Dishwash Liquid Refill","nameKn":"Vim ರೀಫಿಲ್","category":"liquid","price":302,"imageUrl":"images\\\\Vim Dishwash Liquid Refill Pack 300.jpg","description":"Economy refill pack, same formula."},
  {"id":42,"name":"Exo Dishwash Liquid Refill","nameKn":"Exo ರೀಫಿಲ್","category":"liquid","price":282,"imageUrl":"images\\\\Exo Dishwash Liquid Refill 280.jpg","description":"Bulk refill, saves plastic."},
  {"id":43,"name":"Genteel Dishwash Liquid Refill","nameKn":"Genteel ರೀಫಿಲ್","category":"liquid","price":272,"imageUrl":"images\\\\Genteel Dishwash Liquid Refill 270.jpg","description":"Large pouch, easy pour."},
  {"id":11,"name":"Vim Dishwash Powder","nameKn":"Vim ಡಿಶ್ವಾಶ್ ಪುಡಿ","category":"powder","price":97,"imageUrl":"images\\\\Vim Dishwash Powder 85.jpg","description":"Powder formula, deep cleaning."},
  {"id":13,"name":"Exo Dishwash Powder","nameKn":"Exo ಡಿಶ್ವಾಶ್ ಪುಡಿ","category":"powder","price":87,"imageUrl":"images\\\\Exo Dishwash Powder 50.jpg","description":"Scrubs away burnt food."},
  {"id":14,"name":"Genteel Dishwash Powder","nameKn":"Genteel ಡಿಶ್ವಾಶ್ ಪುಡಿ","category":"powder","price":452,"imageUrl":"images\\\\Genteel Dishwash Powder 450.jpg","description":"Gentle on utensils, tough on dirt."},
  {"id":15,"name":"Fortune Dishwash Powder","nameKn":"Fortune ಡಿಶ್ವಾಶ್ ಪುಡಿ","category":"powder","price":662,"imageUrl":"images\\\\Fortune Dishwash Powder 660.jpg","description":"Best value for daily use."},
  {"id":16,"name":"Amazon Presto Dishwash Powder","nameKn":"Amazon Presto ಪುಡಿ","category":"powder","price":72,"imageUrl":"images\\\\Amazon Presto Dishwash Powder 590.jpg","description":"Fragrance-free, high efficiency."},
  {"id":17,"name":"Herbal Strategi Dishwash Powder","nameKn":"Herbal Strategi ಪುಡಿ","category":"powder","price":152,"imageUrl":"images\\\\Herbal Strategi Dishwash Powder 150.jpg","description":"Natural ingredients, plant-based."},
  {"id":18,"name":"Safewash Dishwash Powder","nameKn":"Safewash ಪುಡಿ","category":"powder","price":67,"imageUrl":"images\\\\Safewash Dishwash Powder.jpg","description":"Antibacterial, safe for families."},
  {"id":19,"name":"Clean Mate Dishwash Powder","nameKn":"Clean Mate ಪುಡಿ","category":"powder","price":782,"imageUrl":"images\\\\Clean Mate Dishwash Powder 760.jpg","description":"Small pack, travel friendly."},
  {"id":20,"name":"Eco Friendly Dishwash Powder","nameKn":"Eco Friendly ಪುಡಿ","category":"powder","price":202,"imageUrl":"images\\\\Eco Friendly Dishwash Powder 200.jpg","description":"Biodegradable, zero chemicals."},
  {"id":51,"name":"Vim Dishwash Powder Economy Pack","nameKn":"Vim ಎಕಾನಮಿ ಪ್ಯಾಕ್","category":"powder","price":442,"imageUrl":"images\\\\Vim Dishwash Powder Economy Pack 430.jpg","description":"Family pack, 2x quantity."},
  {"id":21,"name":"Finish Dishwasher 110 Tablets Classic","nameKn":"Finish ಕ್ಲಾಸಿಕ್ ಟ್ಯಾಬ್ಲೆಟ್","category":"tablets","price":1352,"imageUrl":"images\\\\Finish Dishwasher 110 Tablets Classic 1350.jpg","description":"All-in-one, machine safe."},
  {"id":22,"name":"Finish Quantum Tablets","nameKn":"Finish ಕ್ವಾಂಟಮ್","category":"tablets","price":1502,"imageUrl":"images\\\\Finish Quantum Dishwasher Tablets 1500.jpg","description":"Premium power, glass protection."},
  {"id":23,"name":"Bosch Dishwasher Tablets","nameKn":"Bosch ಟ್ಯಾಬ್ಲೆಟ್","category":"tablets","price":322,"imageUrl":"images\\\\Bosch Dishwasher Tablets 500.jpg","description":"Designed for Bosch machines."},
  {"id":24,"name":"IFB Dishwasher Tablets","nameKn":"IFB ಟ್ಯಾಬ್ಲೆಟ್","category":"tablets","price":282,"imageUrl":"images\\\\IFB Dishwasher Tablets 700.jpg","description":"Anti-limescale, rinse aid."},
  {"id":25,"name":"Fortune Dishwasher Tablets","nameKn":"Fortune ಟ್ಯಾಬ್ಲೆಟ್","category":"tablets","price":702,"imageUrl":"images\\\\Fortune Dishwasher Tablets 700.jpg","description":"Budget tablets, good for daily."},
  {"id":26,"name":"Genteel Dishwasher Tablets","nameKn":"Genteel ಟ್ಯಾಬ್ಲೆಟ್","category":"tablets","price":2702,"imageUrl":"images\\\\Genteel Dishwasher Tablets 2650.jpg","description":"Gentle on dishes, effective."},
  {"id":27,"name":"Pril Dishwasher Tablets Large Pack","nameKn":"Pril ದೊಡ್ಡ ಪ್ಯಾಕ್","category":"tablets","price":602,"imageUrl":"images\\\\Pril Dishwasher Tablets Large Pack 400.jpg","description":"30 tablets, great value."},
  {"id":28,"name":"All-in-One Dishwasher Tablets","nameKn":"ಆಲ್ ಇನ್ ವನ್","category":"tablets","price":652,"imageUrl":"images\\\\All-in-One Dishwasher Tablets 750.jpg","description":"Complete care with salt function."},
  {"id":31,"name":"Scotch Brite Scrub Sponge","nameKn":"Scotch Brite ಸ್ಕ್ರಬ್ ಸ್ಪಂಜ್","category":"accessories","price":72,"imageUrl":"images\\\\Scotch Brite Scrub Sponge 70.jpg","description":"Non-scratch, dual side sponge."},
  {"id":32,"name":"Scotch Brite Steel Scrubber","nameKn":"Scotch Brite ಸ್ಟೀಲ್ ಸ್ಕ್ರಬ್ಬರ್","category":"accessories","price":27,"imageUrl":"images\\\\Scotch Brite Steel Scrubber 25.jpg","description":"For tough stains, rust resistant."},
  {"id":33,"name":"Gala Scrub Pad","nameKn":"Gala ಸ್ಕ್ರಬ್ ಪ್ಯಾಡ್","category":"accessories","price":72,"imageUrl":"images\\\\Gala Scrub Pad 70.jpg","description":"Economical scrub pad."},
  {"id":34,"name":"Vim Scrubber Pad","nameKn":"Vim ಸ್ಕ್ರಬ್ಬರ್ ಪ್ಯಾಡ್","category":"accessories","price":17,"imageUrl":"images\\\\Vim Scrubber Pad 10.jpg","description":"Durable, good grip."},
  {"id":35,"name":"Plastic Dish Brush","nameKn":"ಪ್ಲಾಸ್ಟಿಕ್ ಡಿಶ್ ಬ್ರಷ್","category":"accessories","price":602,"imageUrl":"images\\\\Plastic Dish Brush 600.jpg","description":"Ergonomic handle, nylon bristles."},
  {"id":36,"name":"Steel Dish Cleaning Brush","nameKn":"ಸ್ಟೀಲ್ ಡಿಶ್ ಕ್ಲೀನಿಂಗ್ ಬ್ರಷ್","category":"accessories","price":72,"imageUrl":"images\\\\Steel Dish Cleaning Brush.jpg","description":"Stainless steel, long lasting."},
  {"id":37,"name":"Microfiber Cleaning Cloth","nameKn":"ಮೈಕ್ರೋಫೈಬರ್ ಕ್ಲೀನಿಂಗ್ ಕ್ಲಾತ್","category":"accessories","price":102,"imageUrl":"images\\\\Microfiber Cleaning Cloth 100.jpg","description":"Lint-free, absorbent."},
  {"id":38,"name":"Dishwashing Gloves Rubber","nameKn":"ಡಿಶ್ವಾಶಿಂಗ್ ಗ್ಲೌಸ್","category":"accessories","price":702,"imageUrl":"images\\\\Dishwashing Gloves Rubber 700.jpg","description":"Protects hands, non-slip."},
  {"id":39,"name":"Sink Cleaning Brush","nameKn":"ಸಿಂಕ್ ಕ್ಲೀನಿಂಗ್ ಬ್ರಷ್","category":"accessories","price":82,"imageUrl":"images\\\\Sink Cleaning Brush 50.jpg","description":"Angled head, for corners."},
  {"id":40,"name":"Soap Holder for Dishwash","nameKn":"ಸೋಪು ಹೋಲ್ಡರ್","category":"accessories","price":152,"imageUrl":"images\\\\Soap Holder for Dishwash 150.jpg","description":"Draining tray, keeps soap dry."},
  {"id":71,"name":"Scotch Brite Heavy Duty Scrubber","nameKn":"Scotch Brite ಹೆವಿ ಡ್ಯೂಟಿ","category":"accessories","price":32,"imageUrl":"images\\\\Scotch Brite Heavy Duty Scrubber 30.jpg","description":"For burnt pans, extra strong."},
  {"id":73,"name":"Gala Scrubber Combo Pack","nameKn":"Gala ಕಾಂಬೊ","category":"accessories","price":62,"imageUrl":"images\\\\Gala Scrubber Combo Pack 180.jpg","description":"Value pack of 5 scrub pads."},
  {"id":74,"name":"Long Handle Dish Brush","nameKn":"ಲಾಂಗ್ ಹ್ಯಾಂಡಲ್ ಬ್ರಷ್","category":"accessories","price":122,"imageUrl":"images\\\\Long Handle Dish Brush.jpg","description":"Reaches deep utensils."},
  {"id":75,"name":"Bottle Cleaning Brush Set","nameKn":"ಬಾಟಲ್ ಬ್ರಷ್ ಸೆಟ್","category":"accessories","price":1002,"imageUrl":"images\\\\Bottle Cleaning Brush Set 1000.jpg","description":"2 sizes, for narrow necks."},
  {"id":76,"name":"Dishwashing Gloves Premium","nameKn":"ಪ್ರೀಮಿಯಂ ಗ್ಲೌಸ್","category":"accessories","price":202,"imageUrl":"images\\\\Dishwashing Gloves Premium 200.jpg","description":"Cotton lined, extra comfort."},
  {"id":77,"name":"Sink Drain Cleaning Brush","nameKn":"ಸಿಂಕ್ ಡ್ರೈನ್ ಬ್ರಷ್","category":"accessories","price":402,"imageUrl":"images\\\\Sink Drain Cleaning Brush 400.jpg","description":"Flexible, removes debris."},
  {"id":78,"name":"Dish Drying Mat","nameKn":"ಡಿಶ್ ಡ್ರೈಯಿಂಗ್ ಮಾಟ್","category":"accessories","price":552,"imageUrl":"images\\\\Dish Drying Mat 550.jpg","description":"Quick dry, non-slip."},
  {"id":79,"name":"Soap Dispenser for Kitchen","nameKn":"ಸೋಪು ಡಿಸ್ಪೆನ್ಸರ್","category":"accessories","price":302,"imageUrl":"images\\\\Soap Dispenser for Kitchen 180.jpg","description":"Stainless steel, pump action."},
  {"id":80,"name":"Scrubber Holder Stand","nameKn":"ಸ್ಕ್ರಬ್ಬರ್ ಹೋಲ್ಡರ್","category":"accessories","price":82,"imageUrl":"images\\\\Scrubber Holder Stand 250.jpg","description":"Keeps sink organized."},
  {"id":81,"name":"Dish Rack Steel","nameKn":"ಡಿಶ್ ರ್ಯಾಕ್ ಸ್ಟೀಲ್","category":"accessories","price":902,"imageUrl":"images\\\\Dish Rack Steel.jpg","description":"Rust-proof, large capacity."},
  {"id":82,"name":"Dishwash Bar Holder","nameKn":"ಬಾರ್ ಹೋಲ್ಡರ್","category":"accessories","price":52,"imageUrl":"images\\\\Dishwash Bar Holder 140.jpg","description":"Simple plastic holder."},
  {"id":83,"name":"Sink Organizer Basket","nameKn":"ಸಿಂಕ್ ಆರ್ಗನೈಜರ್","category":"accessories","price":202,"imageUrl":"images\\\\Sink Organizer Basket 200.jpg","description":"Holds sponges and brushes."},
  {"id":84,"name":"Sponge with Handle","nameKn":"ಹ್ಯಾಂಡಲ್ ಸ್ಪಂಜ್","category":"accessories","price":662,"imageUrl":"images\\\\Sponge with Handle 660.jpg","description":"Prevents hand contact with water."},
  {"id":85,"name":"Dish Cleaning Brush Rotating","nameKn":"ರೊಟೇಟಿಂಗ್ ಬ್ರಷ್","category":"accessories","price":362,"imageUrl":"images\\\\Dish Cleaning Brush Rotating 360.jpg","description":"360° rotation, fills with soap."},
  {"id":86,"name":"Dish Cleaning Kit Combo","nameKn":"ಕ್ಲೀನಿಂಗ್ ಕಿಟ್ ಕಾಂಬೊ","category":"accessories","price":552,"imageUrl":"images\\\\Dish Cleaning Kit Combo 550.jpg","description":"Sponge, brush, gloves, cloth."},
  {"id":87,"name":"Premium Sink Cleaning Kit","nameKn":"ಪ್ರೀಮಿಯಂ ಸಿಂಕ್ ಕಿಟ್","category":"accessories","price":502,"imageUrl":"images\\\\Premium Sink Cleaning Kit 500.jpg","description":"Complete set with caddy."},
  {"id":88,"name":"Complete Kitchen Cleaning Set","nameKn":"ಕಂಪ್ಲೀಟ್ ಕಿಚನ್ ಸೆಟ್","category":"accessories","price":392,"imageUrl":"images\\\\Complete Kitchen Cleaning Set 390.jpg","description":"Everything for daily cleaning."},
  {"id":9700,"name":"Clean Mate Dishwash Liquid Industrial","nameKn":"ಕ್ಲೀನ್ ಮೇಟ್ ಇಂಡಸ್ಟ್ರಿಯಲ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":162,"imageUrl":"images/Clean Mate Dishwash Liquid Industrial 160.jpg","description":"Commercial strength dishwashing gel pack."},
  {"id":9701,"name":"Clean Mate Dishwash Liquid Large","nameKn":"ಕ್ಲೀನ್ ಮೇಟ್ ಲಾರ್ಜ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":134,"imageUrl":"images/Clean Mate Dishwash Liquid Large 132.jpg","description":"Large economy bottle for everyday kitchen cleaning."},
  {"id":9702,"name":"Dishwash Bar 10","nameKn":"ಡಿಶ್ವಾಶ್ ಬಾರ್ ₹10","category":"accessories","price":12,"imageUrl":"images/Dishwash Bar 10.jpg","description":"Compact everyday utensil cleaning bar."},
  {"id":9703,"name":"Dishwash Bar 50","nameKn":"ಡಿಶ್ವಾಶ್ ಬಾರ್","category":"accessories","price":52,"imageUrl":"images/Dishwash Bar 50.jpg","description":"Long-lasting dishwash tub bar."},
  {"id":9704,"name":"Dishwash Bar Pack (4 pcs)","nameKn":"ಡಿಶ್ವಾಶ್ ಬಾರ್ 4 ಪ್ಯಾಕ್","category":"accessories","price":82,"imageUrl":"images/Dishwash Bar Pack (4 pcs) 80.jpg","description":"Family value multipack of 4 dishwash bars."},
  {"id":9705,"name":"Dishwash Liquid 130","nameKn":"ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್ 130","category":"liquid","price":132,"imageUrl":"images/Dishwash Liquid 130.jpg","description":"Concentrated grease-cutting liquid gel."},
  {"id":9706,"name":"Dishwash Liquid Lemon","nameKn":"ಲೆಮನ್ ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":92,"imageUrl":"images/Dishwash Liquid Lemon 90.jpg","description":"Zesty lemon formula leaves utensils sparkling."},
  {"id":9707,"name":"Dishwash Liquid Orange","nameKn":"ಆರೆಂಜ್ ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":192,"imageUrl":"images/Dishwash Liquid Orange 190.jpg","description":"Fresh orange grease remover dishwash gel."},
  {"id":9708,"name":"Eco Dishwash Powder Bulk Pack","nameKn":"ಇಕೋ ಡಿಶ್ವಾಶ್ ಪೌಡರ್ ಬಲ್ಕ್","category":"powder","price":272,"imageUrl":"images/Eco Dishwash Powder Bulk Pack 270.jpg","description":"Eco-friendly dishwashing powder bulk pack."},
  {"id":9709,"name":"Eco Dishwash Powder Premium","nameKn":"ಇಕೋ ಡಿಶ್ವಾಶ್ ಪೌಡರ್ ಪ್ರೀಮಿಯಂ","category":"powder","price":252,"imageUrl":"images/Eco Dishwash Powder Premium 250.jpg","description":"Plant-based gentle utensil scouring powder."},
  {"id":9710,"name":"Eco Friendly Dishwash Liquid","nameKn":"ಇಕೋ ಫ್ರೆಂಡ್ಲಿ ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್","category":"liquid","price":702,"imageUrl":"images/Eco Friendly Dishwash Liquid 700.jpg","description":"Biodegradable vegan dishwashing liquid jar."},
  {"id":9711,"name":"Exo Dishwash Liquid Bulk Pack","nameKn":"ಎಕ್ಸೋ ಡಿಶ್ವಾಶ್ ಲಿಕ್ವಿಡ್ ಬಲ್ಕ್","category":"liquid","price":202,"imageUrl":"images/Exo Dishwash Liquid Bulk Pack 200.jpg","description":"Anti-bacterial cyclozan formula bulk pack."},
  {"id":9712,"name":"Exo Dishwash Powder Mini","nameKn":"ಎಕ್ಸೋ ಡಿಶ್ವಾಶ್ ಪೌಡರ್ 32","category":"powder","price":34,"imageUrl":"images/Exo Dishwash Powder 32.jpg","description":"Handy anti-bacterial scouring powder."},
  {"id":9713,"name":"Fortune Dishwash Liquid Refill","nameKn":"ಫಾರ್ಚೂನ್ ಲಿಕ್ವಿಡ್ ರೀಫಿಲ್","category":"liquid","price":172,"imageUrl":"images/Fortune Dishwash Liquid Refill 170.jpg","description":"Economy dishwash liquid refill pouch."},
  {"id":9714,"name":"Pril Dishwash Liquid Refill","nameKn":"ಪ್ರಿಲ್ ಲಿಕ್ವಿಡ್ ರೀಫಿಲ್","category":"liquid","price":177,"imageUrl":"images/Pril Dishwash Liquid Refill 175.jpg","description":"Active lime dishwash refill pouch."},
  {"id":9715,"name":"Safewash Dishwash Liquid Bulk","nameKn":"ಸೇಫ್‌ವಾಶ್ ಲಿಕ್ವಿಡ್ ಬಲ್ಕ್","category":"liquid","price":502,"imageUrl":"images/Safewash Dishwash Liquid Bulk 500.jpg","description":"Large hygienic dishwashing liquid can."}
]';
  $data = json_decode($json, true);
  if (!is_array($data)) {
    return [];
  }
  // Convert to our product format with image paths fixed
  $result = [];
  foreach ($data as $item) {
    $id = $item['id'] ?? (1000 + count($result));
    $category = $item['category'] ?? 'accessories';
    if (!in_array($category, ['liquid', 'powder', 'accessories'])) {
      $category = 'accessories';
    }
    // Fix image path: convert Windows/subdir path to flat ../images/<file>
    $imagePath = ksrNormalizeFlatImage($item['imageUrl'] ?? $item['image'] ?? '');
    $result[] = [
      'id' => $id,
      'name' => $item['name'],
      'kn_name' => $item['nameKn'] ?? $item['name'],
      'price' => (float) $item['price'],
      'category' => $category,
      'variants' => [['label' => '1 unit', 'price' => (float) $item['price']]],
      'emoji' => '🧴',
      'description_en' => $item['description'] ?? 'Quality dishwash product',
      'image' => $imagePath
    ];
  }
  $fallback = $result;
  file_put_contents($jsonPath, json_encode($fallback, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
  return $fallback;
}
// Get products (always load full catalog + merge DB entries cleanly)
$products = ksrMergeCategoryProducts(getDishwashProducts(), getFallbackDishwashProducts(), [
  'nameField' => 'name',
  'imageField' => 'image',
  'updateMatchedPrice' => true,
]);
// Ensure each product has a 'variants' array and an 'image' key
foreach ($products as &$p) {
  if (!isset($p['variants']) || !is_array($p['variants']) || empty($p['variants'])) {
    $p['variants'] = [['label' => '1 unit', 'price' => $p['price']]];
  }
  // Ensure image key exists (fallback to empty)
  $p['image'] = $p['image'] ?? '';
}
unset($p);
// Get cart count and total
$cartCount = array_sum(array_column($_SESSION['cart'], 'qty'));
$cartTotal = array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $_SESSION['cart']));
// Top picks
$topPicks = array_slice($products, 0, 6);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
  <title>Dishwash · Premium Dishwashing Solutions · KSR Guru</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap" rel="stylesheet">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Inter', sans-serif;
    }

    body {
      background: #f9f6f2;
      padding: 24px 20px;
      min-height: 100vh;
    }

    #app {
      max-width: 1400px;
      width: 100%;
      margin: 0 auto;
      background: white;
      border-radius: 40px;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.05);
      padding: 28px 32px 40px;
    }

    .header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 28px;
      flex-wrap: wrap;
      gap: 16px;
    }

    .shop-name h1 {
      font-size: 2.2rem;
      font-weight: 700;
      color: #3e2c1b;
      line-height: 1.2;
    }

    .shop-name .kannada {
      font-size: 1.1rem;
      color: #b45f2b;
      font-weight: 500;
    }

    .cart-link {
      background: #f7ede3;
      padding: 12px 24px;
      border-radius: 60px;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      transition: background 0.2s;
      text-decoration: none;
      color: inherit;
      font-weight: 600;
      font-size: 0.95rem;
      position: relative;
    }

    .cart-link i {
      font-size: 1.4rem;
      color: #c97e2c;
    }

    .cart-link .cart-badge {
      background: #b45f2b;
      color: white;
      font-size: 0.85rem;
      font-weight: 700;
      padding: 2px 10px;
      border-radius: 40px;
      margin-left: 6px;
    }

    .cart-link:hover {
      background: #ffe2d0;
    }

    .secondary-nav {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-bottom: 28px;
    }

    .secondary-nav a {
      background: #f3eee9;
      padding: 10px 20px;
      border-radius: 50px;
      font-size: 0.9rem;
      font-weight: 500;
      color: #5c3e24;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      transition: background 0.2s;
    }

    .secondary-nav a:hover {
      background: #e5d5c4;
    }

    .search-section {
      margin-bottom: 32px;
    }

    .search-box {
      display: flex;
      align-items: center;
      background: #f3eee9;
      border-radius: 60px;
      padding: 8px 24px;
      margin-bottom: 20px;
      border: 1px solid #e6d9cd;
      max-width: 500px;
    }

    .search-box i {
      color: #b45f2b;
      font-size: 1.2rem;
      margin-right: 14px;
    }

    .search-box input {
      flex: 1;
      border: none;
      background: transparent;
      padding: 14px 0;
      font-size: 1rem;
      outline: none;
      color: #2f2216;
    }

    .filter-pills {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
    }

    .pill {
      background: #f3eee9;
      padding: 10px 24px;
      border-radius: 60px;
      font-size: 1rem;
      font-weight: 500;
      color: #4f3e2e;
      cursor: pointer;
      transition: all 0.2s;
    }

    .pill.active {
      background: #5c3e24;
      color: white;
    }

    .pill:hover {
      background: #e0cfbf;
    }

    .top-picks {
      margin: 32px 0 40px;
      background: linear-gradient(135deg, #fff6ed 0%, #fee9dd 100%);
      border-radius: 36px;
      padding: 24px 28px;
      border: 1px solid #fadbc8;
    }

    .top-picks h3 {
      font-size: 1.8rem;
      font-weight: 700;
      color: #3e2c1b;
      margin-bottom: 20px;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .top-picks h3 i {
      color: #e67e22;
      font-size: 2rem;
    }

    .top-picks-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
      gap: 24px;
    }

    .top-pick-card {
      background: white;
      border-radius: 28px;
      padding: 16px;
      text-align: center;
      box-shadow: 0 8px 18px rgba(0, 0, 0, 0.05);
      transition: transform 0.2s;
    }

    .top-pick-card:hover {
      transform: translateY(-6px);
    }

    .top-pick-img {
      width: 100%;
      aspect-ratio: 1;
      border-radius: 24px;
      background: #fcf4ec;
      margin-bottom: 12px;
      font-size: 3.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }

    .top-pick-img img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .top-pick-name {
      font-weight: 700;
      font-size: 1rem;
      color: #2f2216;
    }

    .top-pick-price {
      font-size: 1.1rem;
      font-weight: 800;
      color: #b45f2b;
      margin: 8px 0;
    }

    .top-pick-btn {
      background: #b45f2b;
      border: none;
      color: white;
      width: 44px;
      height: 44px;
      border-radius: 50px;
      font-size: 1.2rem;
      cursor: pointer;
      transition: 0.1s;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto;
    }

    .top-pick-btn:active {
      transform: scale(0.94);
    }

    .product-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 28px;
      margin-top: 20px;
      margin-bottom: 50px;
    }

    .product-card {
      background: white;
      border-radius: 32px;
      padding: 18px 16px 22px;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.04);
      border: 1px solid #f2e5d9;
      transition: transform 0.2s, box-shadow 0.2s;
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
    }

    .product-card:hover {
      transform: translateY(-6px);
      box-shadow: 0 20px 30px rgba(0, 0, 0, 0.08);
    }

    .product-image {
      width: 100px;
      height: 100px;
      border-radius: 50px;
      background: #fcf4ec;
      border: 2px solid #f0d9c4;
      font-size: 3.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }

    .product-image img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .product-name {
      font-weight: 700;
      font-size: 1.1rem;
      color: #2f2216;
      margin-top: 4px;
    }

    .product-name-kn {
      font-size: 0.8rem;
      color: #7b5f45;
      margin-bottom: 6px;
    }

    .product-description {
      font-size: 0.8rem;
      color: #8a6e54;
      margin: 6px 0 10px;
      line-height: 1.4;
      padding: 0 4px;
    }

    .variant-selector {
      width: 100%;
      background: #fef7f0;
      border: 1px solid #e8d9cd;
      border-radius: 60px;
      padding: 10px;
      font-size: 0.85rem;
      font-weight: 500;
      margin: 10px 0;
      cursor: pointer;
    }

    .price-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      width: 100%;
      margin-top: 8px;
    }

    .product-price {
      font-weight: 800;
      font-size: 1.2rem;
      color: #b45f2b;
    }

    .add-btn {
      background: #b45f2b;
      border: none;
      color: white;
      width: 48px;
      height: 48px;
      border-radius: 60px;
      font-size: 1.4rem;
      cursor: pointer;
      transition: 0.1s;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .add-btn.added-flash {
      background: #4caf50 !important;
      color: white !important;
    }

    .add-btn:active {
      transform: scale(0.95);
    }

    .cart-sidebar {
      position: fixed;
      top: 0;
      right: -420px;
      width: 400px;
      height: 100vh;
      background: #fffefc;
      box-shadow: -8px 0 40px rgba(0, 0, 0, 0.1);
      transition: right 0.3s cubic-bezier(0.2, 0.9, 0.4, 1.1);
      z-index: 1100;
      display: flex;
      flex-direction: column;
      border-left: 2px solid #f3e1d2;
    }

    .cart-sidebar.open {
      right: 0;
    }

    .cart-header {
      padding: 24px;
      border-bottom: 2px solid #f5e6db;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .cart-header h3 {
      font-size: 1.5rem;
      color: #3b2a1d;
      display: flex;
      gap: 10px;
    }

    .close-cart {
      font-size: 1.6rem;
      color: #a67b60;
      cursor: pointer;
      background: none;
      border: none;
    }

    .cart-items {
      flex: 1;
      overflow-y: auto;
      padding: 20px;
    }

    .empty-cart {
      text-align: center;
      margin-top: 60px;
      color: #b99278;
    }

    .cart-item {
      display: flex;
      gap: 14px;
      margin-bottom: 24px;
      padding-bottom: 18px;
      border-bottom: 1px solid #f0e0d2;
      align-items: center;
    }

    .cart-item-image {
      width: 44px;
      height: 44px;
      background: #daf0e2;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
      flex-shrink: 0;
      font-size: 1.5rem;
    }

    .cart-item-details {
      flex: 1;
    }

    .cart-item-name {
      font-weight: 700;
      margin-bottom: 4px;
      font-size: 0.9rem;
    }

    .cart-item-price {
      color: #c25a3a;
      font-weight: 600;
      font-size: 0.85rem;
    }

    .cart-item-actions {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-top: 10px;
    }

    .cart-item-actions button {
      background: #f9ede5;
      width: 30px;
      height: 30px;
      border-radius: 40px;
      font-weight: 700;
      border: none;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .cart-item-actions button:hover {
      background: #edd3c2;
    }

    .cart-footer {
      padding: 24px;
      border-top: 2px solid #f3e2d4;
    }

    .cart-total {
      display: flex;
      justify-content: space-between;
      font-weight: 800;
      font-size: 1.3rem;
      margin-bottom: 20px;
    }

    .checkout-btn,
    .continue-shopping {
      width: 100%;
      padding: 14px;
      border-radius: 50px;
      font-weight: 700;
      margin-bottom: 12px;
      border: none;
      cursor: pointer;
    }

    .checkout-btn {
      background: #c25a3a;
      color: white;
    }

    .continue-shopping {
      background: none;
      border: 1px solid #dcbfab;
      color: #5e4330;
    }

    .overlay {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.4);
      backdrop-filter: blur(3px);
      z-index: 1050;
      display: none;
    }

    .overlay.active {
      display: block;
    }

    footer {
      text-align: center;
      font-size: 0.85rem;
      color: #b9a690;
      margin-top: 20px;
      padding-top: 16px;
      border-top: 1px solid #f0e3d7;
    }

    @media (max-width: 680px) {
      #app {
        padding: 20px;
      }

      .product-grid {
        grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
        gap: 18px;
      }

      .top-picks-grid {
        grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
      }

      .product-image {
        width: 90px;
        height: 90px;
      }

      .cart-sidebar {
        width: 100%;
        right: -100%;
      }
    }
  </style>
  <link rel="stylesheet" href="category-style.css">
  <script src="gallery.js"></script>
  <link rel="stylesheet" href="../index.css">
  <link rel="stylesheet" href="../mobile-app.css?v=3.0" />
</head>

<body>
  <div id="app">
    <?php
    $base_url = '../';
    include __DIR__ . '/../includes/global-header.php';
    ?>
    <div class="search-section">
      <div class="search-box">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" id="searchInput" placeholder="Search product / ಹುಡುಕಿ">
      </div>
      <div class="filter-pills" id="filterPills">
        <div class="pill active" data-category="all">All / ಎಲ್ಲ</div>
        <div class="pill" data-category="liquid">Liquid / ದ್ರವ</div>
        <div class="pill" data-category="powder">Powder / ಪುಡಿ</div>
        <div class="pill" data-category="accessories">Accessories / ಉಪಕರಣಗಳು</div>
      </div>
    </div>
    <div class="top-picks" id="topPicksSection">
      <h3><i class="fas fa-fire"></i> Top Picks · Bestsellers</h3>
      <div class="top-picks-grid" id="topPicksGrid"></div>
    </div>
    <div class="product-grid" id="productGrid">
    </div>
  </div>
  <script>
    (function() {
      const products = <?php
                        $out = [];
                        foreach ($products as $p) {
                          // Determine category
                          $subcat = $p['category'] ?? 'accessories';
                          if (!in_array($subcat, ['liquid', 'powder', 'accessories'])) {
                            $subcat = 'accessories';
                          }
                          $out[] = [
                            'id' => $p['id'],
                            'nameEn' => $p['name'],
                            'nameKn' => $p['kn_name'] ?? $p['name'],
                            'category' => $subcat,
                            'variants' => $p['variants'] ?? [['label' => '1 unit', 'price' => $p['price']]],
                            'emoji' => $p['emoji'] ?? '🧴',
                            'description' => $p['description_en'] ?? 'Dishwash helper product',
                            'image' => $p['image'] ?? '',
                            'images' => $p['images'] ?? []
                          ];
                        }
                        echo json_encode($out);
                        ?>;
      let cart = [];
      const _pendingAdds = new Set();
      const basePath = 'dishwash.php';
      const cartCountSpan = document.getElementById('cartCount');
      const searchInput = document.getElementById('searchInput');
      const filterPills = document.querySelectorAll('#filterPills .pill');
      const cartLink = document.getElementById('cartLink');
      const grid = document.getElementById('productGrid');
      const topPicksGrid = document.getElementById('topPicksGrid');
      let activeCategory = 'all';
      let searchTerm = '';

      function applyCartState(data) {
        if (!data) return;
        if (data.csrf_token) window.KSR_CSRF_TOKEN = data.csrf_token;
        const cartArr = Array.isArray(data)
          ? data
          : (Array.isArray(data.cart) ? data.cart : Object.values(data.cart || {}));
        cart = cartArr;
        updateCartUI(typeof data.cartCount === 'number' ? data.cartCount : undefined);
      }

      function loadCart() {
        if (window.KSRCart && typeof window.KSRCart.hydrateFromServer === 'function') {
          window.KSRCart.hydrateFromServer(true).then(applyCartState).catch(console.error);
          return;
        }
        fetch('/update_cart.php?action=get', { credentials: 'same-origin', cache: 'no-store' })
          .then(res => res.json())
          .then(applyCartState)
          .catch(console.error);
      }

      function updateCartUI(serverCount) {
        if (window.KSRCart && typeof window.KSRCart.syncBadges === 'function') {
          window.KSRCart.syncBadges(serverCount, cart);
          return;
        }
        const totalQty = (typeof serverCount === 'number')
          ? serverCount
          : cart.reduce((sum, item) => sum + (Number(item.qty || item.quantity || 1) || 0), 0);
        document.querySelectorAll('#cartCount, .cart-count, .cart-badge, #cartBadgeCount, #bottomNavCartBadge').forEach(b => {
          if (b.id === 'bottomNavCartBadge') {
            b.innerText = totalQty;
            b.style.display = totalQty > 0 ? 'flex' : 'none';
          } else {
            b.innerText = totalQty;
          }
        });
        if (cartCountSpan) cartCountSpan.innerText = totalQty;
      }

      function addToCart(productId, triggerBtn) {
        const ev = (typeof window !== 'undefined' ? window.event : null);
        const activeBtn = triggerBtn
          || (ev && ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('button') : null)
          || document.querySelector(`button.add-btn[data-pid="${productId}"]`);
        const prodIdNum = parseInt(productId);
        let product = null;
        if (typeof products !== 'undefined' && Array.isArray(products)) {
          product = products.find(p => String(p.id) === String(productId) || p.id === prodIdNum);
        }
        // Find the variant selector in the DOM for this product
        const sel = document.querySelector(`.variant-selector[data-base="${productId}"]`);
        let selectedVariant = null;
        let selectedPrice = 0;
        if (sel && product && product.variants) {
          const idx = parseInt(sel.value);
          selectedVariant = product.variants[idx];
          if (selectedVariant) {
            selectedPrice = parseFloat(selectedVariant.price);
          }
        } else if (product) {
          // Fallback to first variant
          const firstVar = product.variants ? product.variants[0] : null;
          selectedVariant = firstVar;
          selectedPrice = firstVar ? parseFloat(firstVar.price) : 0;
        }
        const finalName = product ? (product.nameEn || product.name || '') : '';
        const finalKn = product ? (product.nameKn || product.kn_name || '') : '';
        const variantLabel = selectedVariant ? (selectedVariant.label || '') : '';
        const payload = {
          id: productId,
          qty: 1,
          store: 'dishwash',
          variant: variantLabel,
          price: selectedPrice,
          name: finalName,
          image: product ? (product.image || '') : '',
          kn: finalKn,
          button: activeBtn,
          openDrawer: true
        };

        if (window.KSRCart && typeof window.KSRCart.add === 'function') {
          window.KSRCart.add(payload)
            .then(data => {
              if (data && data.in_flight) return;
              if (data && data.success) {
                applyCartState(data);
              } else {
                alert((data && data.error) || 'Failed to add product to cart');
              }
            })
            .catch(err => {
              console.error(err);
              alert('Error adding product to cart.');
            });
          return;
        }

        const lockKey = `${productId}|${variantLabel.toLowerCase()}|dishwash`;
        if (_pendingAdds.has(lockKey) || (activeBtn && activeBtn.dataset && activeBtn.dataset.ksrAddBusy === '1')) {
          return;
        }
        _pendingAdds.add(lockKey);
        if (activeBtn && activeBtn.dataset) {
          activeBtn.dataset.ksrAddBusy = '1';
          activeBtn.disabled = true;
        }

        const formData = new FormData();
        formData.append('id', productId);
        formData.append('qty', 1);
        formData.append('store', 'dishwash');
        if (product) {
          formData.append('name', finalName);
          formData.append('kn', finalKn);
          formData.append('price', selectedPrice);
          if (variantLabel) {
            formData.append('variant', variantLabel);
          }
          formData.append('image', product.image || '');
        }
        const csrf = window.KSR_CSRF_TOKEN || (document.querySelector('meta[name="ksr-csrf-token"]')?.getAttribute('content') || '');
        if (csrf) formData.append('csrf_token', csrf);

        fetch('/add_cart.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
              'X-Requested-With': 'XMLHttpRequest',
              ...(csrf ? { 'X-CSRF-Token': csrf } : {})
            }
          })
          .then(res => res.text())
          .then(text => {
            let data;
            try {
              const jsonStart = text.indexOf('{');
              if (jsonStart !== -1) {
                data = JSON.parse(text.substring(jsonStart));
              }
            } catch (e) {
              console.warn("Cart response parse warning:", text);
            }
            if (!data) {
              console.error("Invalid cart response:", text);
              return;
            }
            if (data.success) {
              applyCartState(data);
              openCart();
            } else {
              alert(data.error || 'Failed to add product to cart');
            }
          })
          .catch(err => {
            console.error(err);
            alert("Error adding product to cart.");
          })
          .finally(() => {
            _pendingAdds.delete(lockKey);
            if (activeBtn && activeBtn.dataset) {
              setTimeout(() => {
                activeBtn.disabled = false;
                delete activeBtn.dataset.ksrAddBusy;
              }, 320);
            }
          });
      }

      function updateCartQty(productId, qty) {
        if (typeof window.updateGlobalCartQty === 'function') {
          window.updateGlobalCartQty(productId, qty);
          return;
        }
        if (window.KSRCart && typeof window.KSRCart.update === 'function') {
          window.KSRCart.update(qty <= 0 ? 'remove' : 'update', productId, qty).then(applyCartState);
          return;
        }
        const fd = new FormData();
        fd.append('action', qty <= 0 ? 'remove' : 'update');
        fd.append('id', productId);
        fd.append('qty', qty);
        const csrf = window.KSR_CSRF_TOKEN || '';
        if (csrf) fd.append('csrf_token', csrf);
        fetch('/update_cart.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
              'X-Requested-With': 'XMLHttpRequest',
              ...(csrf ? { 'X-CSRF-Token': csrf } : {})
            }
          })
          .then(res => res.json())
          .then(data => {
            if (data && data.success) {
              applyCartState(data);
            }
          })
          .catch(console.error);
      }

      function removeFromCart(productId) {
        if (typeof window.removeGlobalCartItem === 'function') {
          window.removeGlobalCartItem(productId);
          return;
        }
        if (window.KSRCart && typeof window.KSRCart.remove === 'function') {
          window.KSRCart.remove(productId).then(applyCartState);
          return;
        }
        const fd = new FormData();
        fd.append('action', 'remove');
        fd.append('id', productId);
        const csrf = window.KSR_CSRF_TOKEN || '';
        if (csrf) fd.append('csrf_token', csrf);
        fetch('/update_cart.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
              'X-Requested-With': 'XMLHttpRequest',
              ...(csrf ? { 'X-CSRF-Token': csrf } : {})
            }
          })
          .then(res => res.json())
          .then(data => {
            if (data && data.success) {
              applyCartState(data);
            }
          })
          .catch(console.error);
      }

      function openCart() {
        if (typeof window.openCartDrawer === 'function') {
          window.openCartDrawer();
        } else {
          window.location.href = '/cart.php';
        }
      }

      function closeCart() {
        if (typeof window.closeCartDrawer === 'function') {
          window.closeCartDrawer();
        }
      }

      function renderProducts() {
        const filtered = products.filter(p => {
          const matchCat = activeCategory === 'all' || p.category === activeCategory;
          const matchSearch = searchTerm === '' || p.nameEn.toLowerCase().includes(searchTerm) || p.nameKn.toLowerCase().includes(searchTerm);
          return matchCat && matchSearch;
        });
        if (!filtered.length) {
          grid.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:60px;">✨ No dishwash products found ✨</div>';
          return;
        }
        grid.innerHTML = filtered.map(p => {
          const defaultVariant = 0;
          const defaultPrice = p.variants[defaultVariant]?.price || 0;
          const imageHtml = window.ksrGalleryMediaHtml(p, {
            emoji: p.emoji || '🧴'
          });
          return `<div class="product-card" data-base="${p.id}">
        <div class="product-image">${imageHtml}</div>
        <div class="product-name">${p.nameEn}</div>
        ${p.nameKn && p.nameKn.toLowerCase() !== (p.nameEn || p.name).toLowerCase() ? `<div class="product-name-kn">${p.nameKn}</div>` : ""}
        <div class="product-description">${p.description}</div>
        ${p.variants && p.variants.length > 1 
          ? `<select class="variant-selector" data-base="${p.id}">
              ${p.variants.map((v, i) => `<option value="${i}" ${i===defaultVariant?'selected':''}>${v.label} - ₹${v.price}</option>`).join('')}
             </select>`
          : `<div class="variant-text" style="font-size:0.85rem; font-weight:600; color:#4f3e2e; text-align:center; margin:10px 0; padding:10px; background:#fef7f0; border-radius:60px; border:1px solid #e8d9cd;">${p.variants && p.variants[0] ? p.variants[0].label : '1 unit'}</div>`
        }
        <div class="price-row">
          <div class="product-price">₹${defaultPrice}</div>
          <button class="add-btn" data-pid="${p.id}" onclick="window.addToCart(${p.id})"><i class="fas fa-cart-plus"></i></button>
        </div>
      </div>`;
        }).join('');
        document.querySelectorAll('.variant-selector').forEach(sel => {
          const base = sel.dataset.base;
          const priceDiv = sel.closest('.product-card').querySelector('.product-price');
          sel.addEventListener('change', function() {
            const prod = products.find(p => p.id == base);
            if (!prod) return;
            const idx = parseInt(this.value);
            const price = prod.variants[idx]?.price || 0;
            if (priceDiv) priceDiv.innerText = `₹${price}`;
          });
        });
      }

      function renderTopPicks() {
        const topProds = products.filter(p => p.id % 2 === 1).slice(0, 6);
        if (!topProds.length) return;
        topPicksGrid.innerHTML = topProds.map(p => {
          const firstVariant = p.variants[0];
          const imageHtml = p.image ? `<img src="${p.image}" alt="" onerror="this.style.display='none';this.parentElement.innerHTML='${p.emoji}'">` : p.emoji;
          return `<div class="top-pick-card">
        <div class="top-pick-img">${imageHtml}</div>
        <div class="top-pick-name">${p.nameEn}</div>
        <div class="top-pick-price">₹${firstVariant?.price || 0}</div>
        <button class="top-pick-btn" onclick="window.addToCart(${p.id})"><i class="fas fa-plus"></i></button>
      </div>`;
        }).join('');
      }
      searchInput.addEventListener('input', function(e) {
        searchTerm = this.value.toLowerCase();
        renderProducts();
      });
      filterPills.forEach(pill => {
        pill.addEventListener('click', function() {
          filterPills.forEach(p => p.classList.remove('active'));
          this.classList.add('active');
          activeCategory = this.dataset.category;
          renderProducts();
        });
      });
      if (cartLink && !cartLink.dataset.ksrDrawerBound) {
        cartLink.dataset.ksrDrawerBound = '1';
        cartLink.addEventListener('click', function(e) {
          if (typeof window.openCartDrawer === 'function') {
            e.preventDefault();
            window.openCartDrawer();
          }
        });
      }
      document.addEventListener('ksr:cart-updated', function(e) {
        if (e && e.detail) applyCartState(e.detail);
      });
      window.addToCart = addToCart;
      window.changeQty = updateCartQty;
      window.removeItem = removeFromCart;
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadCart);
      } else {
        loadCart();
      }
      renderTopPicks();
      renderProducts();
    })();
  </script>

  <?php include __DIR__ . '/../includes/user-footer.php'; ?>
  <script src="sorting.js"></script>

  <!-- Mobile Bottom Navigation -->
  <?php if (file_exists(__DIR__ . '/../mobile-bottom-nav.php')) require_once __DIR__ . '/../mobile-bottom-nav.php'; ?>
  <script src="/assets/js/mobile-app.js?v=3.0" defer></script>
</body>

</html>