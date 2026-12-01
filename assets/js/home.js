/* Home page hero demo: types a few sample expense descriptions and shows the category the model suggests for each.
 *
 * Every pair below was checked against the real trained model (ml/models), so the demo never shows a wrong suggestion.
 * Without JavaScript, or when the visitor prefers reduced motion, the first example simply stays on screen.
 * The preview is decorative (aria-hidden), so screen readers skip it. No inline handlers: the CSP forbids them.
 */
(function () {
  var text = document.getElementById('demoText');
  var tag = document.getElementById('demoSuggestion');
  if (!text || !tag) return;
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  var examples = [
    ['uber ride to office', 'Transport'],
    ['বিদ্যুৎ বিল', 'Bills'],            // Bangla: electricity bill
    ['lunch at restaurant', 'Food'],
    ['bought medicine from pharmacy', 'Health'],
    ['রিকশা ভাড়া', 'Transport']                 // Bangla: rickshaw fare
  ];
  var index = 0;

  // Runs fn after ms, but waits while the tab is in the background so the loop does not run unseen.
  function later(fn, ms) {
    setTimeout(function () { if (document.hidden) { later(fn, 500); } else { fn(); } }, ms);
  }

  function show(i) {
    var phrase = examples[i][0];
    var typed = 0;
    text.textContent = '';
    tag.textContent = '…';
    tag.classList.remove('pop');
    (function step() {
      typed++;
      text.textContent = phrase.slice(0, typed);
      if (typed < phrase.length) { later(step, 55); return; }
      later(function () {                       // a short pause, like the model thinking
        tag.textContent = examples[i][1];
        tag.classList.remove('pop');
        void tag.offsetWidth;                   // restart the small pop animation
        tag.classList.add('pop');
        later(function () { index = (index + 1) % examples.length; show(index); }, 2300);
      }, 450);
    })();
  }

  later(function () { show(1 % examples.length); index = 1; }, 2500);   // let the first, static example be read first
})();
