<?php
// marketplace/pricing.php
// Public pricing page detailing subscription tiers and transaction commission rates.
declare(strict_types=1);

$pageTitle = "Seller Pricing & Subscription Plans";
require_once __DIR__ . '/header.php';
?>

<div class="pricing-hero" style="text-align:center; padding: 3rem 1rem 2rem;">
  <h1 style="font-size: 2.2rem; margin-bottom: 0.5rem; color: var(--brand-green-dark);">Flexible Pricing for Every Seller</h1>
  <p style="font-size: 1.1rem; color: var(--text-muted); max-width: 600px; margin: 0 auto;">
    Choose the right plan to grow your business on KSR GURU JI Marketplace. Transparent fees, no hidden charges.
  </p>
</div>

<div class="pricing-grid" style="display: flex; gap: 1.5rem; max-width: 1000px; margin: 0 auto 3rem; flex-wrap: wrap; justify-content: center;">
  <!-- Free Tier -->
  <div class="card" style="flex: 1; min-width: 280px; max-width: 320px; padding: 2rem; border-top: 4px solid var(--border-color); display: flex; flex-direction: column;">
    <h3 style="font-size: 1.4rem; margin-bottom: 0.5rem;">Starter Plan</h3>
    <div style="font-size: 2rem; font-weight: bold; margin-bottom: 1rem; color: var(--text-dark);">
      &#8377;0 <span style="font-size: 0.9rem; font-weight: normal; color: var(--text-muted);">/ month</span>
    </div>
    <ul style="list-style: none; padding: 0; margin: 0 0 1.5rem; line-height: 2;">
      <li>&#10004; Up to 50 active listings</li>
      <li>&#10004; Standard commission: 5%</li>
      <li>&#10004; Basic analytics</li>
      <li>&#10004; Weekly payout settlements</li>
    </ul>
    <a href="<?= MKT_BASE_URL ?>/auth/seller-register.php?plan=starter" class="btn btn-secondary" style="margin-top: auto; text-align: center;">Get Started Free</a>
  </div>

  <!-- Growth Tier -->
  <div class="card" style="flex: 1; min-width: 280px; max-width: 320px; padding: 2rem; border-top: 4px solid var(--brand-green); position: relative; display: flex; flex-direction: column; background: #fafdfb;">
    <div style="position: absolute; top: -12px; right: 20px; background: var(--brand-green); color: white; padding: 2px 10px; font-size: 0.75rem; border-radius: 12px; text-transform: uppercase; font-weight: bold;">Popular</div>
    <h3 style="font-size: 1.4rem; margin-bottom: 0.5rem;">Growth Plan</h3>
    <div style="font-size: 2rem; font-weight: bold; margin-bottom: 1rem; color: var(--brand-green-dark);">
      &#8377;499 <span style="font-size: 0.9rem; font-weight: normal; color: var(--text-muted);">/ month</span>
    </div>
    <ul style="list-style: none; padding: 0; margin: 0 0 1.5rem; line-height: 2;">
      <li>&#10004; Up to 500 active listings</li>
      <li>&#10004; Reduced commission: 3.5%</li>
      <li>&#10004; Priority store placement</li>
      <li>&#10004; Daily payout settlements</li>
      <li>&#10004; WhatsApp notification suite</li>
    </ul>
    <a href="<?= MKT_BASE_URL ?>/auth/seller-register.php?plan=growth" class="btn btn-primary" style="margin-top: auto; text-align: center;">Start 14-Day Trial</a>
  </div>

  <!-- Enterprise Tier -->
  <div class="card" style="flex: 1; min-width: 280px; max-width: 320px; padding: 2rem; border-top: 4px solid var(--brand-amber); display: flex; flex-direction: column;">
    <h3 style="font-size: 1.4rem; margin-bottom: 0.5rem;">Enterprise Plan</h3>
    <div style="font-size: 2rem; font-weight: bold; margin-bottom: 1rem; color: var(--text-dark);">
      &#8377;1,499 <span style="font-size: 0.9rem; font-weight: normal; color: var(--text-muted);">/ month</span>
    </div>
    <ul style="list-style: none; padding: 0; margin: 0 0 1.5rem; line-height: 2;">
      <li>&#10004; Unlimited listings</li>
      <li>&#10004; Lowest commission: 2%</li>
      <li>&#10004; Dedicated account manager</li>
      <li>&#10004; Instant payouts</li>
      <li>&#10004; Custom B2B pricing module</li>
    </ul>
    <a href="<?= MKT_BASE_URL ?>/auth/seller-register.php?plan=enterprise" class="btn btn-secondary" style="margin-top: auto; text-align: center;">Contact Sales</a>
  </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
