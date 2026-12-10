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

/* PWA: registro do service worker e ativação de notificações por aparelho (PRD 15.2, RF-15). */
(function () {
  'use strict';
  if (!('serviceWorker' in navigator)) return;
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () { /* o app funciona sem */ });
  });

  function b64ToBytes(s) {
    var pad = '='.repeat((4 - s.length % 4) % 4);
    var raw = atob((s + pad).replace(/-/g, '+').replace(/_/g, '/'));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }
  function bytesToB64(buf) {
    var bin = '';
    new Uint8Array(buf).forEach(function (b) { bin += String.fromCharCode(b); });
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function post(url, data) {
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(data).toString()
    }).then(function (r) { return r.json().catch(function () { return { ok: r.ok }; }); });
  }

  document.addEventListener('DOMContentLoaded', function () {
    // Ao sair, o aparelho deixa de receber push desta conta (o servidor também apaga a assinatura).
    document.querySelectorAll('form[action="/sair"]').forEach(function (form) {
      form.addEventListener('submit', function (ev) {
        if (form.getAttribute('data-al-push-done')) return;
        ev.preventDefault();
        form.setAttribute('data-al-push-done', '1');
        var sent = false;
        var go = function () { if (!sent) { sent = true; form.submit(); } };
        navigator.serviceWorker.getRegistration().then(function (reg) { return reg && reg.pushManager ? reg.pushManager.getSubscription() : null; })
          .then(function (sub) { return sub ? sub.unsubscribe() : null; }).then(go, go);
        setTimeout(go, 1500);
      });
    });
    var box = document.querySelector('[data-al-push]');
    if (!box) return;
    var key = box.getAttribute('data-al-push-key');
    var status = box.querySelector('[data-al-push-status]');
    var on = box.querySelector('[data-al-push-enable]');
    var off = box.querySelector('[data-al-push-disable]');
    var ios = box.querySelector('[data-al-push-ios]');
    if (!key || !on || !off) return;
    function say(t) { if (status) status.textContent = t; }
    var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (!('PushManager' in window) || !('Notification' in window)) {
      if (isIOS && !standalone && ios) { ios.hidden = false; say('Para receber notificações neste aparelho, instale o app primeiro.'); }
      else say('Este navegador não recebe notificações. Os avisos continuam na central e por e-mail.');
      return;
    }
    if (Notification.permission === 'denied') {
      say('As notificações estão bloqueadas nas configurações do navegador. Os avisos continuam na central e por e-mail.');
      return;
    }
    function refresh() {
      navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
        if (!sub) { on.hidden = false; off.hidden = true; return; }
        // O aparelho pode ter sido ativado por outra conta: vale o que o servidor sabe sobre esta conta.
        return post('/avisos/push/estado', { endpoint: sub.endpoint }).then(function (r) {
          on.hidden = !!r.active; off.hidden = !r.active;
          if (r.active) say('Notificações ativadas neste aparelho.');
        });
      });
    }
    refresh();
    on.addEventListener('click', function () {
      on.disabled = true;
      // A permissão só é pedida depois que a pessoa escolhe ativar.
      Notification.requestPermission().then(function (perm) {
        if (perm !== 'granted') { say('Sem permissão, as notificações ficam desligadas. Os avisos continuam na central e por e-mail.'); return null; }
        return navigator.serviceWorker.ready.then(function (reg) {
          return reg.pushManager.getSubscription().then(function (sub) {
            return sub || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToBytes(key) });
          });
        }).then(function (sub) {
          return post('/avisos/push', { endpoint: sub.endpoint, p256dh: bytesToB64(sub.getKey('p256dh')), auth: bytesToB64(sub.getKey('auth')) })
            .then(function (r) {
              if (!r.ok) { sub.unsubscribe(); }
              say(r.message || (r.ok ? 'Notificações ativadas neste aparelho.' : 'Não conseguimos ativar agora.'));
            });
        });
      }).catch(function () { say('Não conseguimos ativar agora. Tente de novo em instantes.'); })
        .then(function () { on.disabled = false; refresh(); });
    });
    off.addEventListener('click', function () {
      off.disabled = true;
      navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
        if (!sub) return null;
        return post('/avisos/push/remover', { endpoint: sub.endpoint }).then(function (r) { return sub.unsubscribe().then(function () { say(r.message || 'Notificações desativadas.'); }); });
      }).catch(function () { say('Não conseguimos desativar agora.'); })
        .then(function () { off.disabled = false; refresh(); });
    });
  });
})();

/* Provocar: ao escolher a frase o WhatsApp abre em outra aba/app; o diálogo fecha para a tela ficar limpa na volta. */
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('[data-al-tease]') : null;
    if (!a) return;
    var d = a.closest('dialog');
    if (d && d.open) { setTimeout(function () { d.close('sent'); }, 300); }
  });
})();
