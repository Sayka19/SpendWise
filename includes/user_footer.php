  </main>
</div>

<script src="<?= BASE_URL ?>/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/password-toggle.js"></script>
<script src="<?= BASE_URL ?>/assets/js/app.js"></script>
<script nonce="<?= csp_nonce() ?>">
  var sidebar = document.getElementById('sidebar');
  var overlay = document.getElementById('sidebarOverlay');
  var toggle  = document.getElementById('sidebarToggle');

  function toggleSidebar() {
    sidebar.classList.toggle('open');
    overlay.classList.toggle('show');
  }
  toggle.addEventListener('click', toggleSidebar);
  overlay.addEventListener('click', toggleSidebar);
</script>
</body>
</html>