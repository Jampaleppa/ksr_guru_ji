<?php
// marketplace/auth/login.php
declare(strict_types=1);

require_once __DIR__ . '/../init.php';

if (getCurrentUser()) {
    header("Location: " . MKT_BASE_URL . "/index.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($phone) || empty($password)) {
        $error = "Please provide both phone number and password.";
    } else {
        $db = marketplace_conn();
        $stmt = $db->prepare("SELECT * FROM users WHERE phone = ? LIMIT 1");
        $stmt->execute([$phone]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && verifyPassword($password, $user['password_hash'])) {
            if ($user['status'] === 'suspended') {
                $error = "This account is suspended. Please contact support.";
            } else {
                $_SESSION['mkt_user_id'] = $user['id'];
                regenerateSession();
                loginSuccessReset($phone);
                $redirect = $_GET['redirect'] ?? MKT_BASE_URL . '/index.php';
                header("Location: " . $redirect);
                exit;
            }
        } else {
            loginFailureRecord($phone);
            $error = "Invalid phone number or password.";
        }
    }
}

$pageTitle = "Sign In";
require_once __DIR__ . '/../header.php';
?>

<div style="max-width: 420px; margin: 3rem auto; padding: 2rem; background: var(--bg-card); border-radius: var(--radius); box-shadow: var(--shadow);">
  <h2 style="margin-top: 0; color: var(--brand-green-dark); font-size: 1.5rem; text-align: center;">Sign In to KSR GURU JI</h2>
  
  <?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="POST" action="">
    <div class="form-group">
      <label for="phone" class="form-label">Phone Number</label>
      <input type="tel" id="phone" name="phone" class="form-input" placeholder="9876543210" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label for="password" class="form-label">Password</label>
      <input type="password" id="password" name="password" class="form-input" required>
    </div>

    <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 1rem;">Sign In</button>
  </form>

  <div style="margin-top: 1.5rem; text-align: center; font-size: 0.9rem; color: var(--text-muted);">
    Don't have an account? <a href="<?= MKT_BASE_URL ?>/auth/register.php" style="color: var(--brand-green); font-weight: bold;">Register here</a>
    <br><br>
    Want to sell products? <a href="<?= MKT_BASE_URL ?>/auth/seller-register.php" style="color: var(--brand-amber); font-weight: bold;">Become a Seller</a>
  </div>
</div>

<?php require_once __DIR__ . '/../footer.php'; ?>
