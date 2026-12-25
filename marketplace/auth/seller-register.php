<?php
// marketplace/auth/seller-register.php
declare(strict_types=1);

require_once __DIR__ . '/../init.php';

$error = '';
$success = '';
$plan = $_GET['plan'] ?? 'starter';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name          = trim($_POST['name'] ?? '');
    $phone         = trim($_POST['phone'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $password      = $_POST['password'] ?? '';
    $businessName  = trim($_POST['business_name'] ?? '');
    $gstNumber     = trim($_POST['gst_number'] ?? '');
    $panNumber     = trim($_POST['pan_number'] ?? '');
    $shopName      = trim($_POST['shop_name'] ?? '');
    $address       = trim($_POST['address'] ?? '');
    $city          = trim($_POST['city'] ?? '');
    $pincode       = trim($_POST['pincode'] ?? '');
    $categoryId    = $_POST['category_id'] ?? null;

    if (empty($name) || empty($phone) || empty($password) || empty($businessName) || empty($shopName) || empty($address) || empty($city) || empty($pincode)) {
        $error = "Please fill in all required fields.";
    } else {
        $db = marketplace_conn();
        try {
            $db->beginTransaction();

            // Find or create user account
            $stmt = $db->prepare("SELECT id FROM users WHERE mobile = ? LIMIT 1");
            $stmt->execute([$phone]);
            $user = $stmt->fetch();

            if ($user) {
                $userId = (int)$user['id'];
            } else {
                $stmt = $db->prepare("INSERT INTO users (name, mobile, email, password_hash, role, status, preferred_lang, created_at)
                                      VALUES (?, ?, ?, ?, 'customer', 'active', 'en', NOW())");
                $stmt->execute([$name, $phone, $email ?: null, hashPassword($password)]);
                $userId = (int)$db->lastInsertId();
            }

            // Create seller profile
            $stmt = $db->prepare("INSERT INTO sellers (user_id, business_name, legal_name, gst_number, pan_number, address_line1, city, pincode, state, contact_phone, contact_email, approval_status, commission_rate, subscription_plan, created_at, updated_at)
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Karnataka', ?, ?, 'pending', 5.0, ?, NOW(), NOW())");
            $stmt->execute([$userId, $businessName, $name, $gstNumber ?: null, $panNumber ?: null, $address, $city, $pincode, $phone, $email ?: null, $plan]);

            $sellerId = (int)$db->lastInsertId();

            // Create shop tied to seller
            $stmt = $db->prepare("INSERT INTO shops (seller_id, shop_name, slug, address_line1, city, pincode, state, phone, email, is_active, approved_at, created_at)
                                  VALUES (?, ?, ?, ?, ?, ?, 'Karnataka', ?, ?, 0, NULL, NOW())");
            $slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($shopName)));
            $stmt->execute([$sellerId, $shopName, $slug, $address, $city, $pincode, $phone, $email ?: null]);

            // Handle document uploads (GST cert + PAN card)
            $uploadDir = __DIR__ . '/../uploads/docs/';
            if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0755, true); }

            foreach (['gst_certificate', 'pan_card'] as $field) {
                if (!empty($_FILES[$field]['tmp_name'])) {
                    $ext = pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION);
                    $fileName = 'seller_' . $sellerId . '_' . $field . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    if (move_uploaded_file($_FILES[$field]['tmp_name'], $uploadDir . $fileName)) {
                        $docType = $field === 'gst_certificate' ? 'gst_certificate' : 'pan_card';
                        $stmt = $db->prepare("INSERT INTO seller_documents (seller_id, document_type, file_path, status, uploaded_at)
                                              VALUES (?, ?, ?, 'pending', NOW())");
                        $stmt->execute([$sellerId, $docType, 'uploads/docs/' . $fileName]);
                    }
                }
            }

            $db->commit();
            $success = "Seller registration submitted successfully! Your account is under review. You'll be notified once approved.";
        } catch (Throwable $e) {
            $db->rollBack();
            $error = "Registration failed. Please try again.";
        }
    }
}

// Fetch categories for the dropdown
$categories = [];
$db = marketplace_conn();
$stmt = $db->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name");
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Seller Registration";
require_once __DIR__ . '/../header.php';
?>

<div style="max-width: 700px; margin: 1.5rem auto; padding: 2rem; background: var(--bg-card); border-radius: var(--radius); box-shadow: var(--shadow);">
  <h2 style="margin-top: 0; color: var(--brand-green-dark); font-size: 1.5rem;">Become a Seller</h2>
  <p style="color: var(--text-muted);">Sell your products on KSR GURU JI Marketplace and reach customers across Gajendragad and beyond.</p>

  <?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>

  <form method="POST" action="" enctype="multipart/form-data">
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
      <div class="form-group">
        <label class="form-label">Full Name</label>
        <input type="text" name="name" class="form-input" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Phone Number</label>
        <input type="tel" name="phone" class="form-input" placeholder="9876543210" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-input" placeholder="you@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Password</label>
        <input type="password" name="password" class="form-input" required>
      </div>
      <div class="form-group">
        <label class="form-label">Business / Shop Name</label>
        <input type="text" name="shop_name" class="form-input" required value="<?= htmlspecialchars($_POST['shop_name'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Business Name (legal)</label>
        <input type="text" name="business_name" class="form-input" required value="<?= htmlspecialchars($_POST['business_name'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">GST Number</label>
        <input type="text" name="gst_number" class="form-input" placeholder="29ABCDE1234F1Z5" value="<?= htmlspecialchars($_POST['gst_number'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">PAN Number</label>
        <input type="text" name="pan_number" class="form-input" placeholder="ABCDE1234F" value="<?= htmlspecialchars($_POST['pan_number'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Address</label>
        <textarea name="address" class="form-input" rows="2" required><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">City</label>
        <input type="text" name="city" class="form-input" required value="<?= htmlspecialchars($_POST['city'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Pincode</label>
        <input type="text" name="pincode" class="form-input" placeholder="582114" required value="<?= htmlspecialchars($_POST['pincode'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Primary Category</label>
        <select name="category_id" class="form-input">
          <option value="">Select category</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>" <?= (isset($_POST['category_id']) && (int)$_POST['category_id'] === (int)$cat['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <h4 style="margin-top: 1.5rem; margin-bottom: 0.5rem; color: var(--text-dark);">Document Uploads</h4>
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
      <div class="form-group">
        <label class="form-label">GST Certificate <span style="font-weight:normal; font-size:0.8rem;">(PDF/Image)</span></label>
        <input type="file" name="gst_certificate" class="form-input">
      </div>
      <div class="form-group">
        <label class="form-label">PAN Card <span style="font-weight:normal; font-size:0.8rem;">(PDF/Image)</span></label>
        <input type="file" name="pan_card" class="form-input">
      </div>
    </div>

    <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 1rem;">
      By registering, you agree to our terms. Commission rates: Starter 5% / Growth 3.5% / Enterprise 2%.
    </p>

    <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 1rem;">Submit Seller Registration</button>
  </form>

  <div style="margin-top: 1.5rem; text-align: center; font-size: 0.9rem; color: var(--text-muted);">
    Already registered? <a href="<?= MKT_BASE_URL ?>/auth/login.php" style="color: var(--brand-green); font-weight: bold;">Sign in</a>
  </div>
</div>

<?php require_once __DIR__ . '/../footer.php'; ?>
