/* Small shared behaviours, so pages need no inline event handlers (the Content-Security-Policy forbids them).
 *   data-confirm="Question?"  on a <form> or <button>  -> asks before submitting
 *   data-autosubmit           on a <select>/<input>    -> submits its form when changed
 *   data-print                on a <button>            -> opens the print dialog
 * Number inputs also lose focus when the mouse wheel is used over them, so scrolling never changes an amount.
 */
document.addEventListener('submit', function (e) {
  var f = e.target;
  if (f.dataset && f.dataset.confirm && !window.confirm(f.dataset.confirm)) e.preventDefault();
}, true);

document.addEventListener('click', function (e) {
  var el = e.target.closest ? e.target.closest('[data-confirm],[data-print]') : null;
  if (!el) return;
  if (el.hasAttribute('data-print')) { window.print(); return; }
  if (el.tagName !== 'FORM' && !window.confirm(el.dataset.confirm)) e.preventDefault();
}, true);

document.addEventListener('change', function (e) {
  if (e.target.hasAttribute && e.target.hasAttribute('data-autosubmit') && e.target.form) e.target.form.submit();
});

document.addEventListener('wheel', function (e) {
  var t = e.target;
  if (t && t.type === 'number' && document.activeElement === t) t.blur();
}, { passive: true });
