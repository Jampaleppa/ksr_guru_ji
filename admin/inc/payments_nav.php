<?php
/**
 * Shared Navigation Bar for all KSR PAY Admin & Super Admin pages (/admin/payments/*).
 */
if (!function_exists('ksrPaymentsNavRender')) {
    function ksrPaymentsNavRender(): void
    {
        $script = basename($_SERVER['SCRIPT_NAME'] ?? 'dashboard.php');
        $role = strtolower((string)($_SESSION['user_role'] ?? $_SESSION['admin_role'] ?? $_SESSION['role'] ?? 'admin'));
        $isSuper = !empty($_SESSION['admin_is_super']) || ($role === 'super_admin');
        $adminName = htmlspecialchars((string)($_SESSION['admin_name'] ?? $_SESSION['name'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
        $roleLabel = htmlspecialchars(strtoupper(str_replace('_', ' ', $role)), ENT_QUOTES, 'UTF-8');

        $links = [
            'dashboard.php'      => ['Overview', 'fa-tachometer-alt'],
            'transactions.php'   => ['Transactions', 'fa-exchange-alt'],
            'pending.php'        => ['Pending UPI/Bank', 'fa-hourglass-half'],
            'successful.php'     => ['Successful', 'fa-check-circle'],
            'failed.php'         => ['Failed', 'fa-times-circle'],
            'cod.php'            => ['COD Desk', 'fa-money-bill-wave'],
            'reconciliation.php' => ['Reconciliation', 'fa-balance-scale'],
            'bank-credits.php'   => ['Bank Credits', 'fa-university'],
            'refunds.php'        => ['Refunds', 'fa-undo'],
            'disputes.php'       => ['Disputes', 'fa-gavel'],
            'support-cases.php'  => ['Support Cases', 'fa-headset'],
            'settlement.php'     => ['Settlement', 'fa-file-invoice-dollar'],
            'reports.php'        => ['Reports', 'fa-chart-bar'],
            'audit-logs.php'     => ['Audit Logs', 'fa-clipboard-list'],
            'settings.php'       => ['Pay Settings', 'fa-cog'],
        ];
        if ($isSuper) {
            $links['permissions.php'] = ['RBAC Permissions', 'fa-user-shield'];
        }
        ?>
<style>
.ksr-pay-admin-bar{background:linear-gradient(135deg,#0f172a 0%,#134e4a 100%);color:#f8fafc;padding:.85rem 1.25rem;box-shadow:0 4px 16px rgba(15,23,42,.18);margin-bottom:1.25rem;font-family:'Inter',system-ui,sans-serif}
.ksr-pay-admin-top{max-width:1280px;margin:0 auto .7rem;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap}
.ksr-pay-brand{display:flex;align-items:center;gap:.75rem;flex-wrap:wrap}
.ksr-pay-brand a.back-admin{background:rgba(255,255,255,.14);color:#fff;text-decoration:none;padding:.4rem .8rem;border-radius:8px;font-size:.82rem;font-weight:700;border:1px solid rgba(255,255,255,.2)}
.ksr-pay-brand a.back-admin:hover{background:rgba(255,255,255,.24)}
.ksr-pay-brand .title{font-weight:800;font-size:1.05rem;letter-spacing:.2px}
.ksr-pay-user{display:flex;align-items:center;gap:.55rem;font-size:.82rem}
.ksr-pay-role{background:#10b981;color:#052e16;padding:.2rem .55rem;border-radius:999px;font-weight:800;font-size:.7rem}
.ksr-pay-tabs{max-width:1280px;margin:0 auto;display:flex;gap:.45rem;flex-wrap:wrap}
.ksr-pay-tabs a{color:#cbd5e1;text-decoration:none;font-size:.78rem;font-weight:600;padding:.38rem .7rem;border-radius:7px;background:rgba(255,255,255,.07);transition:.15s;display:inline-flex;align-items:center;gap:.35rem}
.ksr-pay-tabs a:hover{background:rgba(255,255,255,.16);color:#fff}
.ksr-pay-tabs a.active{background:#10b981;color:#052e16;font-weight:800}
</style>
<div class="ksr-pay-admin-bar">
  <div class="ksr-pay-admin-top">
    <div class="ksr-pay-brand">
      <a class="back-admin" href="/admin/dashboard.php"><i class="fas fa-arrow-left"></i> Main Admin Dashboard</a>
      <a class="back-admin" href="/admin/payments.php"><i class="fas fa-receipt"></i> Orders &amp; Payments</a>
      <?php if ($isSuper): ?>
        <a class="back-admin" href="/admin/admins.php" style="background:rgba(245,158,11,.25);border-color:rgba(251,191,36,.45)"><i class="fas fa-crown"></i> Super Admin Console</a>
      <?php endif; ?>
      <span class="title"><i class="fas fa-shield-alt"></i> KSR GURU JI PAY Center</span>
    </div>
    <div class="ksr-pay-user">
      <span><?= $adminName ?></span>
      <span class="ksr-pay-role"><?= $roleLabel ?></span>
      <a class="back-admin" href="/admin/login.php?logout=1" style="background:rgba(239,68,68,.25);border-color:rgba(248,113,113,.4)"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
  </div>
  <nav class="ksr-pay-tabs" aria-label="Payments Administration">
    <?php foreach ($links as $file => [$label, $icon]): ?>
      <a href="/admin/payments/<?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?>" class="<?= $script === $file ? 'active' : '' ?>">
        <i class="fas <?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>"></i>
        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
      </a>
    <?php endforeach; ?>
  </nav>
</div>
        <?php
    }
}
ksrPaymentsNavRender();
