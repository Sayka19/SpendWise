  </main>
</div>

<?php layout_scripts(LAYOUT_SCRIPTS_APP); ?>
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