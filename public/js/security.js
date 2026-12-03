/**
 * Attach the session CSRF token to same-origin AJAX requests.
 *
 * The token is published by csrf_meta() in each page head. jQuery and fetch are
 * patched here, and a capture-phase submit listener covers dynamically-created
 * forms.
 */
(function () {
  'use strict';

  // Escape untrusted values before they are interpolated into HTML strings.
  // Pages that build markup with template literals should call escapeHtml().
  var escapeHtml = function (value) {
    if (value === null || value === undefined) {
      return '';
    }
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  };

  window.escapeHtml = window.escapeHtml || escapeHtml;
  window.escHtml = window.escHtml || escapeHtml;

  var meta = document.querySelector('meta[name="csrf-token"]');
  var token = meta ? meta.getAttribute('content') : '';
  if (!token) {
    return;
  }

  function sameOriginWrite(method, url) {
    return ['POST', 'PUT', 'PATCH', 'DELETE'].indexOf(method.toUpperCase()) !== -1
      && new URL(url, document.baseURI).origin === window.location.origin;
  }

  if (window.jQuery) {
    window.jQuery.ajaxPrefilter(function (options, originalOptions, xhr) {
      if (sameOriginWrite(options.type, options.url)) {
        xhr.setRequestHeader('X-CSRF-Token', token);
      }
    });
  }

  var nativeFetch = window.fetch;
  if (typeof nativeFetch === 'function') {
    window.fetch = function (input, init) {
      init = init || {};
      var request = input instanceof Request ? input : null;
      var method = init.method || (request && request.method) || 'GET';
      if (sameOriginWrite(method, request ? request.url : input)) {
        var headers = new Headers(init.headers || (request && request.headers) || {});
        if (!headers.has('X-CSRF-Token')) {
          headers.set('X-CSRF-Token', token);
        }
        init = Object.assign({}, init, { headers: headers });
      }

      return nativeFetch.call(this, input, init);
    };
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    var submitter = event.submitter;
    if (!(form instanceof HTMLFormElement) || !sameOriginWrite(
      submitter && submitter.hasAttribute('formmethod') ? submitter.formMethod : form.method,
      submitter && submitter.hasAttribute('formaction') ? submitter.formAction : form.action
    )) {
      return;
    }
    if (form.querySelector('input[name="csrf_token"]')) {
      return;
    }
    var input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'csrf_token';
    input.value = token;
    form.appendChild(input);
    setTimeout(function () { input.remove(); }, 0);
  }, true);
})();
