/* Shared show/hide control for password fields (login, register, profile).
 *
 * Markup:  <input type="password" id="pw"> <button type="button" class="btn pw-toggle" data-target="pw"></button>
 * The icon shows the CURRENT state: closed eye = password hidden, open eye = password visible.
 */
(function () {
  function render(btn, visible) {
    var icon = btn.querySelector('i');
    if (!icon) { icon = document.createElement('i'); btn.appendChild(icon); }
    icon.className = 'bi ' + (visible ? 'bi-eye' : 'bi-eye-slash');
    btn.setAttribute('aria-pressed', String(visible));
    btn.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    btn.title = visible ? 'Hide password' : 'Show password';
  }
  document.querySelectorAll('.pw-toggle').forEach(function (btn) {
    var field = document.getElementById(btn.dataset.target);
    if (!field) return;
    render(btn, field.type !== 'password');
    btn.addEventListener('click', function () {
      var show = field.type === 'password';
      field.type = show ? 'text' : 'password';
      render(btn, show);
      field.focus();
    });
  });
})();
