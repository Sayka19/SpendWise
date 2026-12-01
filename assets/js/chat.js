/* "Ask SpendWise" chat page. No inline handlers (the Content-Security-Policy forbids them).
 * The conversation lives only in this page; it is sent back with each question so the assistant remembers context. */
(function () {
  var form = document.getElementById('chat-form');
  if (!form) return;
  var log = document.getElementById('chat-log');
  var input = document.getElementById('chat-input');
  var send = document.getElementById('chat-send');
  var remaining = document.getElementById('chat-remaining');
  var history = [];
  var busy = false;

  var errors = {
    login: 'Your session has expired. Please reload the page and sign in again.',
    csrf: 'Your session has expired. Please reload the page.',
    slow_down: 'Please wait a moment between messages.',
    disabled: 'The AI assistant is switched off by the administrator.',
    not_configured: 'The AI assistant is not set up yet.',
    consent: 'Please reload the page and turn the assistant on first.',
    bad_message: 'Please type a question (up to 1000 characters).',
    daily_limit: 'You have used all of today\'s messages. Please come back tomorrow.'
  };

  function add(text, who) {
    var d = document.createElement('div');
    d.className = 'chat-msg ' + who;
    d.textContent = text;
    log.appendChild(d);
    log.scrollTop = log.scrollHeight;
    return d;
  }

  function ask(question) {
    if (busy || !question.trim()) return;
    busy = true;
    send.disabled = true;
    add(question, 'me');
    input.value = '';
    var wait = add('Thinking...', 'bot wait');

    var body = new URLSearchParams();
    body.set('action', 'send');
    body.set('csrf_token', form.dataset.csrf);
    body.set('message', question);
    body.set('history', JSON.stringify(history));

    fetch(form.dataset.url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.ok) {
          wait.className = 'chat-msg bot' + (j.fallback ? ' fallback' : '');
          wait.textContent = String(j.reply).split('**').join('');
          if (!j.fallback) {
            history.push({ role: 'user', content: question }, { role: 'assistant', content: j.reply });
            history = history.slice(-10);
          }
          if (typeof j.remaining === 'number') remaining.textContent = j.remaining;
        } else {
          wait.className = 'chat-msg bot error';
          wait.textContent = errors[j && j.error] || 'Something went wrong. Please try again.';
        }
      })
      .catch(function () {
        wait.className = 'chat-msg bot error';
        wait.textContent = 'Could not reach the server. If you were signed out, reload the page.';
      })
      .then(function () {
        busy = false;
        send.disabled = false;
        input.focus();
        log.scrollTop = log.scrollHeight;
      });
  }

  form.addEventListener('submit', function (e) { e.preventDefault(); ask(input.value); });
  document.querySelectorAll('.chat-chip').forEach(function (b) {
    b.addEventListener('click', function () { ask(b.textContent); });
  });
})();
