<?php

declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';
require_once __DIR__ . '/../inc/payment_settings_helper.php';

use KsrPay\PaymentMethodEvaluator;
use KsrPay\SecurityManager;

SecurityManager::requireAdminPage();

$sec     = new SecurityManager();
$csrf    = $sec->generateCSRFToken();
$adminId = (int)($_SESSION['user_id'] ?? 0);
$msg     = '';
$msgType = 'ok';

// ── AJAX Instant Toggle Handler ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$sec->validateCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
        exit;
    }

    $action = (string)$_POST['ajax_action'];
    $code   = strtolower(trim((string)($_POST['code'] ?? '')));
    $val    = !empty($_POST['value']) && $_POST['value'] !== '0';

    try {
        if ($action === 'toggle_method' && $code !== '') {
            ksrAdminSyncMethodEnabled($pdo, $code, $val);
            $notice = strtoupper($code) . ($val ? ' enabled.' : ' disabled.');
        } elseif ($action === 'toggle_maintenance' && $code !== '') {
            ksrAdminUpsertGatewaySetting($pdo, $code, 'maintenance_mode', $val ? '1' : '0', $adminId);
            ksrAdminDeleteGlobalSetting($pdo, $code . '_maintenance_mode');
            $notice = strtoupper($code) . ' maintenance mode ' . ($val ? 'enabled.' : 'disabled.');
        } elseif ($action === 'toggle_global_maintenance') {
            ksrAdminUpsertGlobalSetting($pdo, 'payment_maintenance_mode', $val ? '1' : '0', 'payment');
            $notice = 'Global payment maintenance ' . ($val ? 'enabled.' : 'disabled.');
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Unknown action.']);
            exit;
        }

        if (class_exists('\RazorpayHelper') && method_exists('\RazorpayHelper', 'reset')) {
            \RazorpayHelper::reset();
        }
        $eval = (new PaymentMethodEvaluator($pdo))->evaluateAll([]);
        echo json_encode([
            'success' => true,
            'message' => $notice,
            'methods' => $eval['methods'],
            'health'  => $eval['health'],
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ── Standard Form POST Handlers ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action'])) {
    if (!$sec->validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $msg     = 'Invalid CSRF token. Please refresh and try again.';
        $msgType = 'error';
    } else {
        $formAction = (string)$_POST['form_action'];

        if ($formAction === 'save_global') {
            $maintMode = !empty($_POST['payment_maintenance_mode']) ? '1' : '0';
            $maintMsg  = trim((string)($_POST['payment_maintenance_message'] ?? ''));
            $cutStart  = trim((string)($_POST['payment_cutoff_start'] ?? ''));
            $cutEnd    = trim((string)($_POST['payment_cutoff_end'] ?? ''));

            if (!ksrAdminValidateTimeHHMM($cutStart) || !ksrAdminValidateTimeHHMM($cutEnd)) {
                $msg     = 'Global cutoff times must be in HH:MM (24-hour) format.';
                $msgType = 'error';
            } elseif (($cutStart !== '' && $cutEnd === '') || ($cutStart === '' && $cutEnd !== '')) {
                $msg     = 'Global cutoff start and end times must both be provided.';
                $msgType = 'error';
            } else {
                ksrAdminUpsertGlobalSetting($pdo, 'payment_maintenance_mode', $maintMode, 'payment');
                ksrAdminUpsertGlobalSetting($pdo, 'payment_maintenance_message', $maintMsg, 'payment');
                ksrAdminUpsertGlobalSetting($pdo, 'payment_cutoff_start', $cutStart, 'payment');
                ksrAdminUpsertGlobalSetting($pdo, 'payment_cutoff_end', $cutEnd, 'payment');
                $msg     = 'Global payment controls saved.';
                $msgType = 'ok';
            }
        } elseif ($formAction === 'save_method_conditions') {
            $codes  = (array)($_POST['method_codes'] ?? []);
            $errors = [];

            foreach ($codes as $rawCode) {
                $code = strtolower(trim((string)$rawCode));
                if ($code === '') {
                    continue;
                }
                $mInput = (array)($_POST['methods'][$code] ?? []);
                $res    = ksrAdminSaveMethodConditions($pdo, $code, $adminId, $mInput);
                if (empty($res['ok'])) {
                    $errors[] = $res['error'] ?? "Failed to save {$code}.";
                }

                if ($code === 'cod') {
                    $allowedRes = ksrAdminNormalizePincodes((string)($mInput['allowed_pincodes'] ?? ''));
                    $blockedRes = ksrAdminNormalizePincodes((string)($mInput['blocked_pincodes'] ?? ''));
                    if (!$allowedRes['ok']) {
                        $errors[] = 'COD allowed pincodes invalid: ' . implode(', ', $allowedRes['invalid']);
                    } elseif (!$blockedRes['ok']) {
                        $errors[] = 'COD blocked pincodes invalid: ' . implode(', ', $blockedRes['invalid']);
                    } else {
                        ksrAdminUpsertGatewaySetting($pdo, 'cod', 'allowed_pincodes', $allowedRes['value'], $adminId);
                        ksrAdminUpsertGatewaySetting($pdo, 'cod', 'blocked_pincodes', $blockedRes['value'], $adminId);
                        ksrAdminDeleteGlobalSetting($pdo, 'cod_allowed_pincodes');
                        ksrAdminDeleteGlobalSetting($pdo, 'cod_blocked_pincodes');
                    }
                }
            }

            if ($errors) {
                $msg     = implode(' ', $errors);
                $msgType = 'error';
            } else {
                $msg     = 'All payment method conditions saved and live immediately.';
                $msgType = 'ok';
            }
        } elseif ($formAction === 'add_method') {
            $res = ksrAdminCreatePaymentMethod($pdo, (array)($_POST['new_method'] ?? []));
            if (!empty($res['ok'])) {
                $msg     = 'New payment method added and available for configuration.';
                $msgType = 'ok';
            } else {
                $msg     = $res['error'] ?? 'Could not add payment method.';
                $msgType = 'error';
            }
        } elseif ($formAction === 'save_gateway_keys') {
            $errors = [];

            $upiId = trim((string)($_POST['upi__upi_id'] ?? ''));
            if ($upiId !== '' && !str_contains($upiId, '@')) {
                $errors[] = 'UPI ID must be a valid VPA containing @ (e.g. merchant@sbi).';
            }

            $ifsc = strtoupper(trim((string)($_POST['bank_transfer__ifsc'] ?? '')));
            if ($ifsc !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
                $errors[] = 'IFSC code must be 11 characters (e.g. SBIN0001234).';
            }

            if ($errors) {
                $msg     = implode(' ', $errors);
                $msgType = 'error';
            } else {
                $allowed = [
                    'upi'           => ['merchant_name', 'upi_id', 'display_name', 'qr_image_path', 'mcc'],
                    'bank_transfer' => ['account_holder', 'bank_name', 'account_number', 'ifsc', 'account_type', 'branch'],
                ];

                foreach ($allowed as $gateway => $keys) {
                    foreach ($keys as $key) {
                        $postKey = $gateway . '__' . $key;
                        if (isset($_POST[$postKey])) {
                            $val = trim((string)$_POST[$postKey]);
                            if ($gateway === 'bank_transfer' && $key === 'ifsc') {
                                $val = strtoupper($val);
                            }
                            ksrAdminUpsertGatewaySetting($pdo, $gateway, $key, $val, $adminId, 0);
                        }
                    }
                }

                // Razorpay settings (stored in both `settings` and `payment_gateway_settings` for cross-schema compatibility)
                $rzpEnabled = !empty($_POST['razorpay_enabled']) ? '1' : '0';
                $rzpKeyId   = trim((string)($_POST['razorpay_key_id'] ?? ''));
                $rzpSecret  = trim((string)($_POST['razorpay_key_secret'] ?? ''));
                $rzpWebhook = trim((string)($_POST['razorpay_webhook_secret'] ?? ''));

                if ($rzpKeyId !== '' && !preg_match('/^rzp_(test|live)_[A-Za-z0-9]+$/', $rzpKeyId)) {
                    $msg     = 'Razorpay Key ID should start with rzp_test_ or rzp_live_.';
                    $msgType = 'error';
                } else {
                    ksrAdminUpsertGlobalSetting($pdo, 'razorpay_enabled', $rzpEnabled, 'payment');
                    ksrAdminUpsertGatewaySetting($pdo, 'razorpay', 'enabled', $rzpEnabled, $adminId, 0);
                    ksrAdminSyncMethodEnabled($pdo, 'razorpay', $rzpEnabled === '1');
                    if (isset($_POST['razorpay_key_id'])) {
                        ksrAdminUpsertGlobalSetting($pdo, 'razorpay_key_id', $rzpKeyId, 'payment');
                        ksrAdminUpsertGatewaySetting($pdo, 'razorpay', 'key_id', $rzpKeyId, $adminId, 0);
                    }
                    if ($rzpSecret !== '') {
                        ksrAdminUpsertGlobalSetting($pdo, 'razorpay_key_secret', $rzpSecret, 'payment');
                        ksrAdminUpsertGatewaySetting($pdo, 'razorpay', 'key_secret', $rzpSecret, $adminId, 1);
                    }
                    if ($rzpWebhook !== '') {
                        ksrAdminUpsertGlobalSetting($pdo, 'razorpay_webhook_secret', $rzpWebhook, 'payment');
                        ksrAdminUpsertGatewaySetting($pdo, 'razorpay', 'webhook_secret', $rzpWebhook, $adminId, 1);
                    }

                    if (class_exists('\RazorpayHelper') && method_exists('\RazorpayHelper', 'reset')) {
                        \RazorpayHelper::reset();
                    }
                    $msg     = 'Gateway credentials and merchant details saved.';
                    $msgType = 'ok';
                }
            }
        }
    }
}

// ── Load Current State ───────────────────────────────────────────────────────
$gwData         = ksrAdminLoadGatewaySettings($pdo);
$gwSettings     = $gwData['settings'];
$gwHasSecret    = $gwData['has_secret'];
$globalSettings = ksrAdminLoadGlobalSettings($pdo);
$evaluator      = new PaymentMethodEvaluator($pdo);
$initialEval    = $evaluator->evaluateAll([]);
$evalMethods    = $initialEval['methods'];
$evalHealth     = $initialEval['health'];

$rzpGw          = $gwSettings['razorpay'] ?? [];
$rzpGwSec       = $gwHasSecret['razorpay'] ?? [];
$rzpKeyId       = (string)($globalSettings['razorpay_key_id'] ?? $rzpGw['key_id'] ?? getenv('RAZORPAY_KEY_ID') ?: '');
$rzpHasSecret   = !empty($globalSettings['razorpay_key_secret']) || !empty($rzpGwSec['key_secret']) || !empty($rzpGw['key_secret']) || !empty(getenv('RAZORPAY_KEY_SECRET'));
$rzpHasWebhook  = !empty($globalSettings['razorpay_webhook_secret']) || !empty($rzpGwSec['webhook_secret']) || !empty($rzpGw['webhook_secret']) || !empty(getenv('RAZORPAY_WEBHOOK_SECRET'));
$rzpEnabledRaw  = $globalSettings['razorpay_enabled'] ?? $rzpGw['enabled'] ?? null;
$rzpEnabledFlag = $rzpEnabledRaw !== null
    ? ($rzpEnabledRaw === '1')
    : (!empty($rzpKeyId) && $rzpHasSecret);

if (!function_exists('sv')) {
    function sv(array $settings, string $gw, string $key): string
    {
        return htmlspecialchars((string)($settings[$gw][$key] ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Payment Methods &amp; Gateway Settings — Admin — KSR GURU JI PAY</title>
  <link rel="stylesheet" href="/assets/css/style.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    .admin-wrap{max-width:1180px;margin:1.5rem auto;padding:0 1rem}
    .page-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.8rem;margin-bottom:1.2rem}
    .page-head h2{margin:0;color:#0f172a;font-size:1.35rem}
    .section{background:#fff;border-radius:12px;padding:1.4rem;box-shadow:0 2px 10px rgba(0,0,0,.06);margin-bottom:1.4rem;border:1px solid #e5e7eb}
    .section h3{margin-top:0;color:#1a7f4b;font-size:1.05rem;border-bottom:2px solid #f1f5f9;padding-bottom:.6rem;display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap}
    .grid-2{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem}
    .grid-3{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.85rem}
    .form-row{display:flex;flex-direction:column;gap:.3rem;margin-bottom:.85rem}
    label{font-weight:600;font-size:.83rem;color:#475569}
    input[type=text],input[type=number],input[type=password],input[type=time],select,textarea{padding:.55rem .7rem;border:1px solid #cbd5e1;border-radius:7px;font-size:.9rem;width:100%;box-sizing:border-box;background:#fff}
    input:focus,select:focus,textarea:focus{border-color:#1a7f4b;outline:none;box-shadow:0 0 0 3px rgba(26,127,75,.12)}
    .btn-save{padding:.65rem 1.4rem;background:#1a7f4b;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:700;font-size:.92rem;display:inline-flex;align-items:center;gap:.45rem}
    .btn-save:hover{background:#15663c}
    .btn-sec{padding:.5rem 1rem;background:#f1f5f9;color:#0f172a;border:1px solid #cbd5e1;border-radius:7px;cursor:pointer;font-weight:600;font-size:.85rem;text-decoration:none;display:inline-flex;align-items:center;gap:.4rem}
    .msg-ok{color:#14532d;background:#dcfce7;border:1px solid #86efac;padding:.75rem 1rem;border-radius:8px;margin-bottom:1rem;font-weight:600}
    .msg-error{color:#7f1d1d;background:#fee2e2;border:1px solid #fca5a5;padding:.75rem 1rem;border-radius:8px;margin-bottom:1rem;font-weight:600}
    .warning-box{background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:.75rem 1rem;font-size:.85rem;margin-bottom:1.1rem;color:#78350f}
    .badge{display:inline-flex;align-items:center;gap:.3rem;padding:.2rem .6rem;border-radius:999px;font-size:.75rem;font-weight:700}
    .b-ok{background:#dcfce7;color:#166534}
    .b-err{background:#fee2e2;color:#991b1b}
    .b-warn{background:#fef3c7;color:#92400e}
    .b-info{background:#dbeafe;color:#1e40af}
    .b-muted{background:#e2e8f0;color:#334155}
    .method-card{border:1px solid #e2e8f0;border-radius:10px;padding:1.1rem;margin-bottom:1rem;background:#fafafa}
    .method-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.7rem;margin-bottom:.85rem;padding-bottom:.6rem;border-bottom:1px solid #e2e8f0}
    .method-title{display:flex;align-items:center;gap:.55rem;font-weight:800;font-size:1rem;color:#0f172a}
    .toggle-group{display:flex;align-items:center;gap:1rem;flex-wrap:wrap}
    .switch-lbl{display:inline-flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.83rem;font-weight:700;color:#334155}
    .sim-bar{background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;padding:1rem;margin-bottom:1rem}
    .sim-results{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.8rem}
    .sim-card{border:1px solid #e2e8f0;border-radius:8px;padding:.85rem;background:#fff}
    .sim-card.ok{border-left:4px solid #16a34a}
    .sim-card.blocked{border-left:4px solid #dc2626;background:#fffafa}
    .toast{position:fixed;bottom:1.25rem;right:1.25rem;z-index:2000;padding:.75rem 1.1rem;border-radius:8px;font-weight:700;font-size:.88rem;box-shadow:0 8px 24px rgba(0,0,0,.18);display:none}
    .toast.ok{background:#065f46;color:#fff}
    .toast.err{background:#991b1b;color:#fff}
  </style>
</head>
<body>
<?php require_once __DIR__ . '/../inc/payments_nav.php'; ?>

<div class="admin-wrap">
  <div class="page-head">
    <h2><i class="fas fa-sliders-h" style="color:#1a7f4b"></i> Payment Methods, Conditions &amp; Gateway Settings</h2>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <a href="/admin/payments/cod.php" class="btn-sec"><i class="fas fa-money-bill-wave"></i> COD Desk &amp; Rules</a>
      <a href="/admin/payments/dashboard.php" class="btn-sec"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </div>
  </div>

  <?php if ($msg): ?>
    <div class="msg-<?= $msgType ?>"><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>

  <div class="warning-box">
    <i class="fas fa-bolt" style="color:#d97706"></i>
    Changes take effect <strong>immediately</strong> on checkout (<code>/api/payment/methods.php</code>) and server-side order creation (<code>/api/payment/create.php</code>).
    Secret keys are never echoed back into HTML inputs—leave secret fields blank to keep the existing secret.
  </div>

  <!-- 1. Real-Time Health & Condition Simulator -->
  <div class="section">
    <h3>
      <span><i class="fas fa-heartbeat"></i> Live Gateway Health &amp; Real-Time Condition Simulator</span>
      <span id="liveHealthSummary">
        <span class="badge <?= !empty($evalHealth['ok']) ? 'b-ok' : 'b-err' ?>">
          <?= !empty($evalHealth['ok']) ? 'System Healthy' : 'Attention Needed' ?>
        </span>
        <span class="badge b-info"><?= (int)($evalHealth['available_count'] ?? 0) ?> / <?= (int)($evalHealth['total_count'] ?? 0) ?> Available</span>
      </span>
    </h3>

    <div class="sim-bar">
      <div class="grid-3" style="align-items:end">
        <div class="form-row" style="margin-bottom:0">
          <label for="simAmount">Test Order Amount (₹)</label>
          <input type="number" id="simAmount" value="500" min="0" step="1">
        </div>
        <div class="form-row" style="margin-bottom:0">
          <label for="simPincode">Delivery Pincode</label>
          <input type="text" id="simPincode" value="560001" maxlength="10" placeholder="e.g. 560001">
        </div>
        <div class="form-row" style="margin-bottom:0">
          <label for="simService">Service Type</label>
          <select id="simService">
            <option value="grocery">Grocery / Standard</option>
            <option value="doctor_consultation">Doctor Consultation</option>
            <option value="doctor_assist">Doctor Assist</option>
            <option value="telehealth">Telehealth</option>
          </select>
        </div>
        <div class="form-row" style="margin-bottom:0">
          <label for="simShipping">Shipping State</label>
          <select id="simShipping">
            <option value="standard">Standard</option>
            <option value="express">Express</option>
            <option value="digital">Digital / Virtual</option>
            <option value="prepaid_only">Prepaid Only</option>
          </select>
        </div>
        <div class="form-row" style="margin-bottom:0">
          <label for="simGuest">Customer Type</label>
          <select id="simGuest">
            <option value="0">Logged-in User</option>
            <option value="1">Guest Checkout</option>
          </select>
        </div>
        <div>
          <button type="button" class="btn-sec" onclick="refreshSimulator()" style="width:100%;justify-content:center">
            <i class="fas fa-sync-alt"></i> Evaluate Live
          </button>
        </div>
      </div>
    </div>

    <div id="simResults" class="sim-results">
      <?php foreach ($evalMethods as $em):
        $mCode = $em['code'];
        $cfgAnchor = in_array($mCode, ['razorpay', 'card', 'netbanking'], true) ? '#razorpay-config' : ($mCode === 'upi' ? '#upi-config' : ($mCode === 'bank_transfer' ? '#bank-config' : ''));
      ?>
        <div class="sim-card <?= $em['available'] ? 'ok' : 'blocked' ?>">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem;margin-bottom:.35rem">
            <strong><i class="fas <?= htmlspecialchars($em['icon'], ENT_QUOTES, 'UTF-8') ?>" style="color:#1a7f4b"></i> <?= htmlspecialchars($em['label'], ENT_QUOTES, 'UTF-8') ?></strong>
            <label class="switch-lbl" title="One-click enable/disable">
              <input type="checkbox" data-quick-toggle="<?= htmlspecialchars($mCode, ENT_QUOTES, 'UTF-8') ?>"
                     <?= $em['is_enabled'] ? 'checked' : '' ?>
                     onchange="instantToggle('toggle_method', '<?= htmlspecialchars($mCode, ENT_QUOTES, 'UTF-8') ?>', this.checked)">
              <span><?= $em['is_enabled'] ? 'On' : 'Off' ?></span>
            </label>
          </div>
          <div style="font-size:.78rem;color:#475569;margin-bottom:.35rem;display:flex;gap:.3rem;flex-wrap:wrap;align-items:center">
            <span class="badge <?= $em['available'] ? 'b-ok' : 'b-err' ?>"><?= $em['available'] ? 'Available' : 'Blocked' ?></span>
            <span class="badge b-muted">Mode: <?= htmlspecialchars($em['gateway_mode'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="badge <?= $em['gateway_ready'] ? 'b-ok' : 'b-warn' ?>"><?= htmlspecialchars($em['gateway_status'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <div style="font-size:.8rem;color:<?= $em['available'] ? '#166534' : '#991b1b' ?>">
            <?= htmlspecialchars($em['condition_message'], ENT_QUOTES, 'UTF-8') ?>
            <?php if (!$em['gateway_ready'] && $cfgAnchor !== ''): ?>
              <a href="<?= $cfgAnchor ?>" style="color:#1d4ed8;font-weight:700;margin-left:.25rem">Configure Keys →</a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- 2. Global Payment Maintenance & Cutoff Window -->
  <div class="section">
    <h3>
      <span><i class="fas fa-shield-alt"></i> Global Payment Maintenance &amp; Cutoff Window</span>
      <label class="switch-lbl">
        <input type="checkbox" id="globalMaintToggle" <?= ($globalSettings['payment_maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?>
               onchange="instantToggle('toggle_global_maintenance', '', this.checked)">
        Global Maintenance Mode
      </label>
    </h3>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="form_action" value="save_global">
      <div class="grid-3">
        <div class="form-row">
          <label>Maintenance Mode</label>
          <select name="payment_maintenance_mode">
            <option value="0" <?= ($globalSettings['payment_maintenance_mode'] ?? '0') !== '1' ? 'selected' : '' ?>>Off (Normal Operation)</option>
            <option value="1" <?= ($globalSettings['payment_maintenance_mode'] ?? '0') === '1' ? 'selected' : '' ?>>On (Pause All Payments)</option>
          </select>
        </div>
        <div class="form-row">
          <label>Daily Cutoff Start (HH:MM)</label>
          <input type="text" name="payment_cutoff_start" value="<?= htmlspecialchars($globalSettings['payment_cutoff_start'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 23:45">
        </div>
        <div class="form-row">
          <label>Daily Cutoff End (HH:MM)</label>
          <input type="text" name="payment_cutoff_end" value="<?= htmlspecialchars($globalSettings['payment_cutoff_end'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 00:15">
        </div>
      </div>
      <div class="form-row">
        <label>Global Maintenance Message (shown to customers when paused)</label>
        <input type="text" name="payment_maintenance_message" value="<?= htmlspecialchars($globalSettings['payment_maintenance_message'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Payments are temporarily paused for scheduled maintenance.">
      </div>
      <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save Global Controls</button>
    </form>
  </div>

  <!-- 3. Per-Method Conditions & Rules -->
  <div class="section">
    <h3><span><i class="fas fa-tasks"></i> Payment Methods &amp; Real-Time Conditions</span></h3>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="form_action" value="save_method_conditions">

      <?php foreach ($evalMethods as $em):
        $code = $em['code'];
        $gw   = $gwSettings[$code] ?? [];
        $minInr = $em['min_amount'] !== null ? number_format((float)$em['min_amount'], 2, '.', '') : '1.00';
        $maxInr = $em['max_amount'] !== null ? number_format((float)$em['max_amount'], 2, '.', '') : '';
        $guestAllowed = ($gw['guest_allowed'] ?? ($globalSettings[$code . '_guest_allowed'] ?? '1')) !== '0';
        $maintOn = ($gw['maintenance_mode'] ?? ($globalSettings[$code . '_maintenance_mode'] ?? '0')) === '1';
        $maintMsg = $gw['maintenance_message'] ?? ($globalSettings[$code . '_maintenance_message'] ?? '');
        $cutStart = $gw['cutoff_start'] ?? ($globalSettings[$code . '_cutoff_start'] ?? '');
        $cutEnd = $gw['cutoff_end'] ?? ($globalSettings[$code . '_cutoff_end'] ?? '');
      ?>
        <input type="hidden" name="method_codes[]" value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>">
        <div class="method-card">
          <div class="method-head">
            <div class="method-title">
              <i class="fas <?= htmlspecialchars($em['icon'], ENT_QUOTES, 'UTF-8') ?>" style="color:#1a7f4b"></i>
              <span><?= htmlspecialchars($em['label'], ENT_QUOTES, 'UTF-8') ?></span>
              <code style="font-size:.78rem;background:#e2e8f0;padding:.15rem .45rem;border-radius:5px"><?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?></code>
              <span class="badge <?= $em['gateway_ready'] ? 'b-ok' : 'b-warn' ?>">
                <?= htmlspecialchars($em['gateway_status'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($em['gateway_mode'], ENT_QUOTES, 'UTF-8') ?>)
              </span>
            </div>
            <div class="toggle-group">
              <label class="switch-lbl">
                <input type="checkbox" data-card-toggle="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][is_enabled]" value="1"
                       <?= $em['is_enabled'] ? 'checked' : '' ?>
                       onchange="instantToggle('toggle_method', '<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>', this.checked)">
                Enabled
              </label>
              <label class="switch-lbl">
                <input type="checkbox" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][maintenance_mode]" value="1"
                       <?= $maintOn ? 'checked' : '' ?>
                       onchange="instantToggle('toggle_maintenance', '<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>', this.checked)">
                Method Maintenance
              </label>
              <label class="switch-lbl">
                <input type="checkbox" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][guest_allowed]" value="1"
                       <?= $guestAllowed ? 'checked' : '' ?>>
                Allow Guests
              </label>
            </div>
          </div>

          <div class="grid-3">
            <div class="form-row">
              <label>Display Label</label>
              <input type="text" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][label]" value="<?= htmlspecialchars($em['label'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="form-row">
              <label>Description</label>
              <input type="text" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][description]" value="<?= htmlspecialchars($em['description'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="form-row">
              <label>Icon Class (FontAwesome)</label>
              <input type="text" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][icon]" value="<?= htmlspecialchars($em['icon'], ENT_QUOTES, 'UTF-8') ?>" placeholder="fa-credit-card">
            </div>
            <div class="form-row">
              <label>Display Order</label>
              <input type="number" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][display_order]" value="<?= (int)$em['display_order'] ?>" min="1" max="255">
            </div>
            <div class="form-row">
              <label>Min Amount (₹)</label>
              <input type="number" step="0.01" min="0" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][min_amount_inr]" value="<?= htmlspecialchars($minInr, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="form-row">
              <label>Max Amount (₹, blank = no limit)</label>
              <input type="number" step="0.01" min="0" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][max_amount_inr]" value="<?= htmlspecialchars($maxInr, ENT_QUOTES, 'UTF-8') ?>" placeholder="No limit">
            </div>
            <div class="form-row">
              <label>Cutoff Window (HH:MM – HH:MM)</label>
              <div style="display:flex;gap:.4rem">
                <input type="text" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][cutoff_start]" value="<?= htmlspecialchars($cutStart, ENT_QUOTES, 'UTF-8') ?>" placeholder="Start">
                <input type="text" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][cutoff_end]" value="<?= htmlspecialchars($cutEnd, ENT_QUOTES, 'UTF-8') ?>" placeholder="End">
              </div>
            </div>
          </div>

          <div class="form-row" style="margin-bottom:<?= $code === 'cod' ? '.8rem' : '0' ?>">
            <label>Maintenance / Custom Condition Message</label>
            <input type="text" name="methods[<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>][maintenance_message]" value="<?= htmlspecialchars($maintMsg, ENT_QUOTES, 'UTF-8') ?>" placeholder="Shown to customer when this method is in maintenance">
          </div>

          <?php if ($code === 'cod'): ?>
            <div class="grid-2">
              <div class="form-row" style="margin-bottom:0">
                <label>COD Allowed Pincodes (comma-separated, blank = all)</label>
                <input type="text" name="methods[cod][allowed_pincodes]" value="<?= sv($gwSettings, 'cod', 'allowed_pincodes') ?>" placeholder="e.g. 560001, 560002">
              </div>
              <div class="form-row" style="margin-bottom:0">
                <label>COD Blocked Pincodes (comma-separated)</label>
                <input type="text" name="methods[cod][blocked_pincodes]" value="<?= sv($gwSettings, 'cod', 'blocked_pincodes') ?>" placeholder="e.g. 110001, 400001">
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>

      <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save All Method Conditions</button>
    </form>
  </div>

  <!-- 3b. Add New Payment Method -->
  <div class="section">
    <h3><span><i class="fas fa-plus-circle"></i> Add New Payment Method</span></h3>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="form_action" value="add_method">
      <div class="grid-3">
        <div class="form-row">
          <label>Method Code * (lowercase, e.g. <code>card</code>, <code>wallet</code>)</label>
          <input type="text" name="new_method[code]" required pattern="[a-z][a-z0-9_]{1,29}" placeholder="e.g. razorpay">
        </div>
        <div class="form-row">
          <label>Display Label *</label>
          <input type="text" name="new_method[label]" required maxlength="100" placeholder="e.g. Credit / Debit Card">
        </div>
        <div class="form-row">
          <label>Description</label>
          <input type="text" name="new_method[description]" maxlength="255" placeholder="Short description shown at checkout">
        </div>
        <div class="form-row">
          <label>Icon Class (FontAwesome)</label>
          <input type="text" name="new_method[icon]" value="fa-credit-card" placeholder="fa-credit-card">
        </div>
        <div class="form-row">
          <label>Display Order</label>
          <input type="number" name="new_method[display_order]" value="20" min="1" max="255">
        </div>
        <div class="form-row" style="justify-content:center">
          <label class="switch-lbl" style="margin-top:1.1rem">
            <input type="checkbox" name="new_method[is_enabled]" value="1" checked>
            Enable Immediately
          </label>
        </div>
      </div>
      <button type="submit" class="btn-save"><i class="fas fa-plus"></i> Add Payment Method</button>
    </form>
  </div>

  <!-- 4. Gateway Credentials & Merchant Details -->
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="form_action" value="save_gateway_keys">

    <div class="section" id="razorpay-config">
      <h3>
        <span><i class="fas fa-bolt"></i> Razorpay Online Gateway (Razorpay / Cards / NetBanking)</span>
        <span class="badge <?= str_starts_with($rzpKeyId, 'rzp_live_') ? 'b-ok' : (str_starts_with($rzpKeyId, 'rzp_test_') ? 'b-warn' : 'b-muted') ?>">
          <?= str_starts_with($rzpKeyId, 'rzp_live_') ? 'Live Mode' : (str_starts_with($rzpKeyId, 'rzp_test_') ? 'Test Mode' : 'Unconfigured') ?>
        </span>
      </h3>
      <p style="margin:.2rem 0 .9rem;font-size:.83rem;color:#475569">
        Configuring Razorpay Test (<code>rzp_test_...</code>) or Live (<code>rzp_live_...</code>) credentials powers <strong>Razorpay</strong>, <strong>Card</strong>, and <strong>NetBanking</strong> online payments at checkout.
      </p>
      <div class="grid-2">
        <div class="form-row">
          <label><input type="checkbox" name="razorpay_enabled" value="1" <?= $rzpEnabledFlag ? 'checked' : '' ?>> Enable Razorpay Gateway</label>
        </div>
        <div class="form-row">
          <label>Razorpay Key ID</label>
          <input type="text" name="razorpay_key_id" value="<?= htmlspecialchars($rzpKeyId, ENT_QUOTES, 'UTF-8') ?>" placeholder="rzp_test_... or rzp_live_...">
        </div>
        <div class="form-row">
          <label>Razorpay Key Secret 🔒 <?= $rzpHasSecret ? '<span class="badge b-ok">Configured</span>' : '<span class="badge b-warn">Not Set</span>' ?></label>
          <input type="password" name="razorpay_key_secret" value="" placeholder="<?= $rzpHasSecret ? 'Leave blank to keep existing secret' : 'Enter Razorpay Key Secret' ?>" autocomplete="new-password">
        </div>
        <div class="form-row">
          <label>Razorpay Webhook Secret 🔒 <?= $rzpHasWebhook ? '<span class="badge b-ok">Configured</span>' : '<span class="badge b-muted">Optional</span>' ?></label>
          <input type="password" name="razorpay_webhook_secret" value="" placeholder="<?= $rzpHasWebhook ? 'Leave blank to keep existing webhook secret' : 'Enter Webhook Secret' ?>" autocomplete="new-password">
        </div>
      </div>
    </div>

    <div class="section" id="upi-config">
      <h3><span><i class="fas fa-mobile-alt"></i> UPI Merchant Settings</span></h3>
      <div class="grid-2">
        <div class="form-row"><label>Merchant Name</label>
          <input type="text" name="upi__merchant_name" value="<?= sv($gwSettings, 'upi', 'merchant_name') ?>" placeholder="KSR GURU JI">
        </div>
        <div class="form-row"><label>UPI ID (VPA)</label>
          <input type="text" name="upi__upi_id" value="<?= sv($gwSettings, 'upi', 'upi_id') ?>" placeholder="yourmerchant@sbi">
        </div>
        <div class="form-row"><label>Display Name (shown to customers)</label>
          <input type="text" name="upi__display_name" value="<?= sv($gwSettings, 'upi', 'display_name') ?>" placeholder="KSR GURU JI PAY">
        </div>
        <div class="form-row"><label>QR Image Path</label>
          <input type="text" name="upi__qr_image_path" value="<?= sv($gwSettings, 'upi', 'qr_image_path') ?>" placeholder="/assets/images/upi-qr.png">
        </div>
        <div class="form-row"><label>Merchant Category Code (MCC)</label>
          <input type="text" name="upi__mcc" value="<?= sv($gwSettings, 'upi', 'mcc') ?>" placeholder="5411">
        </div>
      </div>
    </div>

    <div class="section" id="bank-config">
      <h3><span><i class="fas fa-university"></i> Bank Transfer Settings</span></h3>
      <div class="grid-2">
        <div class="form-row"><label>Account Holder Name</label>
          <input type="text" name="bank_transfer__account_holder" value="<?= sv($gwSettings, 'bank_transfer', 'account_holder') ?>" placeholder="KSR GURU JI">
        </div>
        <div class="form-row"><label>Bank Name</label>
          <input type="text" name="bank_transfer__bank_name" value="<?= sv($gwSettings, 'bank_transfer', 'bank_name') ?>" placeholder="State Bank of India">
        </div>
        <div class="form-row"><label>Account Number 🔒</label>
          <input type="text" name="bank_transfer__account_number" value="<?= sv($gwSettings, 'bank_transfer', 'account_number') ?>" placeholder="Your account number" autocomplete="off">
        </div>
        <div class="form-row"><label>IFSC Code</label>
          <input type="text" name="bank_transfer__ifsc" value="<?= sv($gwSettings, 'bank_transfer', 'ifsc') ?>" placeholder="SBIN0001234">
        </div>
        <div class="form-row"><label>Account Type</label>
          <input type="text" name="bank_transfer__account_type" value="<?= sv($gwSettings, 'bank_transfer', 'account_type') ?>" placeholder="Current">
        </div>
        <div class="form-row"><label>Branch</label>
          <input type="text" name="bank_transfer__branch" value="<?= sv($gwSettings, 'bank_transfer', 'branch') ?>" placeholder="Main Branch">
        </div>
      </div>
    </div>

    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save Gateway Credentials</button>
  </form>
</div>

<div id="toast" class="toast"></div>

<script>
const CSRF_TOKEN = <?= json_encode($csrf) ?>;

function showToast(text, ok = true) {
  const el = document.getElementById('toast');
  el.textContent = text;
  el.className = 'toast ' + (ok ? 'ok' : 'err');
  el.style.display = 'block';
  clearTimeout(window.__toastTimer);
  window.__toastTimer = setTimeout(() => { el.style.display = 'none'; }, 3200);
}

async function instantToggle(action, code, checked) {
  const fd = new FormData();
  fd.append('csrf_token', CSRF_TOKEN);
  fd.append('ajax_action', action);
  fd.append('code', code);
  fd.append('value', checked ? '1' : '0');

  try {
    const res = await fetch('/admin/payments/settings.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (!res.ok || !data.success) {
      showToast(data.error || 'Failed to update setting.', false);
      return;
    }
    if (action === 'toggle_method' && code) {
      document.querySelectorAll(`[data-quick-toggle="${code}"], [data-card-toggle="${code}"]`).forEach(cb => {
        cb.checked = !!checked;
      });
    }
    showToast(data.message || 'Updated.', true);
    refreshSimulator();
  } catch (e) {
    showToast('Network error updating setting.', false);
  }
}

function escHtml(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

async function refreshSimulator() {
  const params = new URLSearchParams({
    amount: document.getElementById('simAmount').value || '0',
    pincode: document.getElementById('simPincode').value.trim(),
    service_type: document.getElementById('simService').value,
    shipping_state: document.getElementById('simShipping').value,
    is_guest: document.getElementById('simGuest').value,
    only_available: '0'
  });

  try {
    const res = await fetch('/api/payment/methods.php?' + params.toString(), { cache: 'no-store' });
    const data = await res.json();
    if (!data || !data.success) return;

    const h = data.health || {};
    document.getElementById('liveHealthSummary').innerHTML =
      `<span class="badge ${h.ok ? 'b-ok' : 'b-err'}">${h.ok ? 'System Healthy' : (h.maintenance_mode ? 'Maintenance Mode' : 'Attention Needed')}</span> ` +
      `<span class="badge b-info">${Number(h.available_count || 0)} / ${Number(h.total_count || 0)} Available</span>`;

    const container = document.getElementById('simResults');
    container.innerHTML = (data.methods || []).map(m => {
      const cfgAnchor = ['razorpay', 'card', 'netbanking'].includes(m.code)
        ? '#razorpay-config'
        : (m.code === 'upi' ? '#upi-config' : (m.code === 'bank_transfer' ? '#bank-config' : ''));
      const cfgLink = (!m.gateway_ready && cfgAnchor)
        ? ` <a href="${cfgAnchor}" style="color:#1d4ed8;font-weight:700;margin-left:.25rem">Configure Keys →</a>`
        : '';
      return `
      <div class="sim-card ${m.available ? 'ok' : 'blocked'}">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem;margin-bottom:.35rem">
          <strong><i class="fas ${escHtml(m.icon || 'fa-credit-card')}" style="color:#1a7f4b"></i> ${escHtml(m.label)}</strong>
          <label class="switch-lbl" title="One-click enable/disable">
            <input type="checkbox" data-quick-toggle="${escHtml(m.code)}" ${m.is_enabled ? 'checked' : ''}
                   onchange="instantToggle('toggle_method', '${escHtml(m.code)}', this.checked)">
            <span>${m.is_enabled ? 'On' : 'Off'}</span>
          </label>
        </div>
        <div style="font-size:.78rem;color:#475569;margin-bottom:.35rem;display:flex;gap:.3rem;flex-wrap:wrap;align-items:center">
          <span class="badge ${m.available ? 'b-ok' : 'b-err'}">${m.available ? 'Available' : 'Blocked'}</span>
          <span class="badge b-muted">Mode: ${escHtml(m.gateway_mode)}</span>
          <span class="badge ${m.gateway_ready ? 'b-ok' : 'b-warn'}">${escHtml(m.gateway_status)}</span>
          <span class="badge b-muted">${escHtml(m.reason_code)}</span>
        </div>
        <div style="font-size:.8rem;color:${m.available ? '#166534' : '#991b1b'}">${escHtml(m.condition_message)}${cfgLink}</div>
      </div>`;
    }).join('');
  } catch (e) {
    // ignore transient errors
  }
}

['simAmount', 'simPincode', 'simService', 'simShipping', 'simGuest'].forEach(id => {
  const el = document.getElementById(id);
  if (el) {
    el.addEventListener('input', refreshSimulator);
    el.addEventListener('change', refreshSimulator);
  }
});
</script>
</body>
</html>
