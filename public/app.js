/* A Lista — comportamentos da aplicação (sem inline, CSP script-src 'self'). */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    // Botão de envio mostra carregamento e evita duplo envio (PRD 4.2: carregamento e repetição segura).
    document.querySelectorAll('form').forEach(function (form) {
      form.addEventListener('submit', function () {
        var btn = form.querySelector('[data-al-busy]');
        if (!btn) return;
        var label = btn.querySelector('span');
        if (label) label.textContent = btn.getAttribute('data-al-busy');
        btn.setAttribute('aria-busy', 'true');
        setTimeout(function () { btn.disabled = true; }, 0);
      });
    });

    // Contagem regressiva do reenvio do código.
    document.querySelectorAll('[data-al-countdown]').forEach(function (btn) {
      var left = parseInt(btn.getAttribute('data-al-countdown'), 10) || 0;
      var label = btn.querySelector('span');
      var timer = setInterval(function () {
        left -= 1;
        if (left <= 0) {
          clearInterval(timer);
          btn.disabled = false;
          if (label) label.textContent = 'Reenviar código';
        } else if (label) {
          label.textContent = 'Reenviar código em ' + left + 's';
        }
      }, 1000);
    });

    // Compartilhar pelo menu do aparelho, por ação manual (PRD 3.3).
    document.querySelectorAll('[data-al-share]').forEach(function (btn) {
      if (!navigator.share) { btn.hidden = true; return; }
      btn.addEventListener('click', function () {
        var src = document.getElementById(btn.getAttribute('data-al-share'));
        navigator.share({ title: 'A Lista', text: btn.getAttribute('data-al-share-text') || '', url: src ? src.value : location.href })
          .catch(function () {});
      });
    });

    // Código: só dígitos.
    document.querySelectorAll('input[autocomplete="one-time-code"]').forEach(function (input) {
      input.addEventListener('input', function () { input.value = input.value.replace(/\D/g, '').slice(0, 6); });
    });
  });
})();
