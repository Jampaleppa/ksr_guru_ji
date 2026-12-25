<?php
// marketplace/auth/register.php
declare(strict_types=1);

require_once __DIR__ . '/../init.php';

if (getCurrentUser()) {
    header("Location: " . MKT_BASE_URL . "/index.php");
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($name) || empty($phone) || empty($password)) {
        $error = "Name, phone and password are required.";
    } else {
        $db = marketplace_conn();
        $stmt = $db->prepare("SELECT id FROM users WHERE phone = ? LIMIT 1");
        $stmt->execute([$phone]);
        if ($stmt->fetch()) {
            $error = "Phone number already registered.";
        } else {
            try {
                $db->beginTransaction();
                $stmt = $db->prepare("INSERT INTO users (name, mobile, email, password_hash, role, status, preferred_lang, created_at)
                                      VALUES (?, ?, ?, ?, 'customer', 'active', 'en', NOW())");
                $stmt->execute([$name, $phone, $email ?: null, hashPassword($password)]);
                $db->commit();
                $_SESSION['mkt_user_id'] = $db->lastInsertId();
                regenerateSession();
                header("Location: " . MKT_BASE_URL . "/index.php");
                exit;
            } catch (Throwable $e) {
                $db->rollBack();
                $error = "Registration failed. Please try again.";
            }
        }
    }
}

$pageTitle = "Create Account";
require_once __DIR__ . '/../header.php';
?>

<div style="max-width: 440px; margin: 2rem auto; padding: 2rem; background: var(--bg-card); border-radius: var(--radius); box-shadow: var(--shadow);">
  <h2 style="margin-top: 0; color: var(--brand-green-dark); font-size: 1.5rem; text-align: center;">Create Your Account</h2>

  <?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>

  <form method="POST" action="">
    <div class="form-group">
      <label for="name" class="form-label">Full Name</label>
      <input type="text" id="name" name="name" class="form-input" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label for="phone" class="form-label">Phone Number</label>
      <input type="tel" id="phone" name="phone" class="form-input" placeholder="9876543210" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label for="email" class="form-label">Email Address (optional)</label>
      <input type="email" id="email" name="email" class="form-input" placeholder="you@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label for="password" class="form-label">Password</label>
      <input type="password" id="password" name="password" class="form-input" required>
    </div>

    <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 1rem;">Create Account</button>
  </form>

  <div style="margin-top: 1.5rem; text-align: center; font-size: 0.9rem; color: var(--text-muted);">
    Already have an account? <a href="<?= MKT_BASE_URL ?>/auth/login.php" style="color: var(--brand-green); font-weight: bold;">Sign in</a>
    <br><br>
    Want to sell products? <a href="<?= MKT_BASE_URL ?>/auth/seller-register.php" style="color: var(--brand-amber); font-weight: bold;">Become a Seller</a>
  </div>
</div>

<?php require_once __DIR__ . '/../footer.php'; ?>
