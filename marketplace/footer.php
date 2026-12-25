<?php
// marketplace/footer.php
// Page shell footer. Pair with header.php.
$bodyContent = $bodyContent ?? '';
?>
  <?= $bodyContent ?>
</main>

<!-- Footer -->
<footer class="footer">
  <div class="footer-inner">
    <div class="footer-col">
      <div class="footer-brand"><?= MKT_BRAND_NAME ?></div>
      <div style="font-size:0.85rem; color:var(--text-muted); line-height:1.6;">
        Gajendragad, Karnataka – 582114<br>
        &#9993; support@ksrguru.com<br>
        &#9742; +91 8088584421 / +91 8762474406
      </div>
    </div>
    <div class="footer-col">
      <h4>Shop</h4>
      <ul>
        <li><a href="<?= MKT_BASE_URL ?>/index.php">Home</a></li>
        <li><a href="<?= MKT_BASE_URL ?>/pricing.php">Pricing</a></li>
        <li><a href="<?= MKT_BASE_URL ?>/shops.php">Shops</a></li>
        <li><a href="<?= MKT_BASE_URL ?>/cart.php">Cart</a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h4>Sell with us</h4>
      <ul>
        <li><a href="<?= MKT_BASE_URL ?>/auth/seller-register.php">Become a seller</a></li>
        <li><a href="<?= MKT_BASE_URL ?>/seller/dashboard.php">Seller dashboard</a></li>
        <li><a href="<?= MKT_BASE_URL ?>/b2b.php">B2B wholesale</a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h4>Support</h4>
      <ul>
        <li><a href="<?= MKT_BASE_URL ?>/contact.php">Contact us</a></li>
        <li><a href="<?= MKT_BASE_URL ?>/account.php">My account</a></li>
        <li><a href="#">Order tracking</a></li>
      </ul>
    </div>
  </div>
  <div class="footer-bottom">
    &copy; 2026 <?= MKT_BRAND_NAME ?> Marketplace. Gajendragad, Karnataka. All rights reserved.
  </div>
</footer>

<div id="toast"></div>

<script>
const MKT_BASE_URL = <?= json_encode(MKT_BASE_URL) ?>;
function toast(msg, type = 'info') {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.className = 'show';
  t.style.background = type === 'success' ? 'var(--brand-green-dark)' : (type === 'error' ? 'var(--error)' : 'rgba(0,0,0,0.85)');
  setTimeout(() => t.classList.remove('show'), 3000);
}
document.getElementById('mobileMenuBtn')?.addEventListener('click', () => {
  alert('Menu: Home, Pricing, Shops, Compare, B2B Wholesale, Seller Dashboard, Contact');
});
</script>
</body>
</html>
