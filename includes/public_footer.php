</main>

<footer class="public-footer mt-auto">
  <div class="container pt-5 pb-4">
    <div class="row g-4 g-lg-5">
      <div class="col-lg-5">
        <a class="brand-link" href="<?= BASE_URL ?>/index.php">
          <span class="brand-logo"><i class="bi bi-wallet2"></i></span>
          <span class="brand-text">Spend<span class="brand-accent">Wise</span></span>
        </a>
        <p class="footer-about mt-3 mb-0">An AI-powered personal finance manager built for Bangladesh. All amounts are in Bangladeshi Taka (৳).</p>
      </div>
      <div class="col-6 col-md-4 col-lg-2">
        <h2 class="footer-title">Explore</h2>
        <ul class="footer-links">
          <li><a href="<?= BASE_URL ?>/index.php">Home</a></li>
          <li><a href="<?= BASE_URL ?>/features.php">Features</a></li>
          <li><a href="<?= BASE_URL ?>/about.php">About</a></li>
        </ul>
      </div>
      <div class="col-6 col-md-4 col-lg-2">
        <h2 class="footer-title">Account</h2>
        <ul class="footer-links">
          <li><a href="<?= BASE_URL ?>/auth/login.php">Login</a></li>
          <?php if ($reg_open): ?><li><a href="<?= BASE_URL ?>/auth/register.php">Create account</a></li><?php endif; ?>
        </ul>
      </div>
      <div class="col-12 col-md-4 col-lg-3">
        <h2 class="footer-title">Legal</h2>
        <ul class="footer-links">
          <li><a href="<?= BASE_URL ?>/privacy.php">Privacy Policy</a></li>
          <li><a href="<?= BASE_URL ?>/terms.php">Terms of Use</a></li>
        </ul>
      </div>
    </div>
    <hr class="footer-rule">
    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> SpendWise. All rights reserved.</span>
      <span>Estimates and suggestions are not financial advice.</span>
    </div>
  </div>
</footer>

<script src="<?= BASE_URL ?>/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/password-toggle.js"></script>
<script src="<?= BASE_URL ?>/assets/js/app.js"></script>
</body>
</html>
