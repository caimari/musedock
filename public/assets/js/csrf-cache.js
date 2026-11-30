(function () {
  'use strict';

  window.MuseDockCachedCsrf = true;

  var token = '';
  var formTime = '';
  var loading = null;
  var waiting = new WeakSet();
  var tokenInputs = 'input[name="_csrf"], input[name="_token"], input[name="_csrf_token"]';

  function fill(scope) {
    scope.querySelectorAll(tokenInputs).forEach(function (input) { input.value = token; });
    if (formTime) {
      scope.querySelectorAll('input[name="_ft"]').forEach(function (input) { input.value = formTime; });
    }
  }

  function refresh() {
    if (token) return Promise.resolve();
    if (loading) return loading;
    loading = fetch('/csrf-token', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (response) {
        if (!response.ok) throw new Error('csrf');
        return response.json();
      })
      .then(function (data) {
        if (!data || typeof data.token !== 'string' || !data.token) throw new Error('csrf');
        token = data.token;
        formTime = typeof data.ft === 'string' ? data.ft : '';
        fill(document);
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (!meta) {
          meta = document.createElement('meta');
          meta.setAttribute('name', 'csrf-token');
          document.head.appendChild(meta);
        }
        meta.setAttribute('content', token);
      })
      .then(function () { loading = null; }, function (error) { loading = null; throw error; });
    return loading;
  }

  function clearError(form) {
    var message = form.querySelector('[data-md-csrf-error]');
    if (message) message.remove();
  }

  function showError(form) {
    clearError(form);
    var message = document.createElement('p');
    message.setAttribute('data-md-csrf-error', '');
    message.setAttribute('role', 'alert');
    message.textContent = 'No se pudo validar el formulario. Inténtalo de nuevo.';
    form.appendChild(message);
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || form.tagName !== 'FORM' || event.defaultPrevented
        || String(form.method).toUpperCase() === 'GET' || !form.querySelector(tokenInputs)) return;
    if (token) {
      fill(form);
      clearError(form);
      return;
    }

    // Bubble listeners (including AJAX forms) only receive the later, complete submission.
    event.preventDefault();
    event.stopImmediatePropagation();
    if (waiting.has(form)) return;
    waiting.add(form);
    var submitter = event.submitter;
    refresh().then(function () {
      waiting.delete(form);
      fill(form);
      clearError(form);
      if (typeof HTMLFormElement.prototype.requestSubmit === 'function') {
        HTMLFormElement.prototype.requestSubmit.call(form, submitter || undefined);
      } else {
        // Older browsers still receive one cancellable event for AJAX integrations.
        var retry = new Event('submit', { bubbles: true, cancelable: true });
        Object.defineProperty(retry, 'submitter', { value: submitter || null });
        if (form.dispatchEvent(retry)) {
          var buttonValue = null;
          if (submitter && submitter.name) {
            buttonValue = document.createElement('input');
            buttonValue.type = 'hidden'; buttonValue.name = submitter.name; buttonValue.value = submitter.value;
            form.appendChild(buttonValue);
          }
          HTMLFormElement.prototype.submit.call(form);
          if (buttonValue) buttonValue.remove();
        }
      }
    }).catch(function () {
      waiting.delete(form);
      showError(form);
    });
  }, true);

  refresh().catch(function () { /* A submit retries and displays an error if needed. */ });
})();
