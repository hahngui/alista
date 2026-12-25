/* A Lista — comportamentos da aplicação (sem inline, CSP script-src 'self'). */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    // Envio de formulários, num lugar só e depois dos tratadores da própria tela (que podem ter cancelado o envio):
    // sem internet avisa em vez de cair na página do navegador; toque duplo não envia duas vezes; o botão mostra
    // que está trabalhando (PRD 4.2: carregamento e repetição segura).
    document.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return;
      var form = e.target;
      var isPost = (form.getAttribute('method') || '').toLowerCase() === 'post';
      if (isPost && navigator.onLine === false) {
        e.preventDefault();
        showToast('Você está sem internet. Nada foi enviado. Tente de novo quando a conexão voltar.');
        return;
      }
      if (isPost) {
        if (form.hasAttribute('data-al-sending')) { e.preventDefault(); return; }
        form.setAttribute('data-al-sending', '');
        // Baixar um arquivo não sai da tela: libera de novo depois de um instante.
        setTimeout(function () { form.removeAttribute('data-al-sending'); }, 4000);
      }
      var btn = (e.submitter && e.submitter.hasAttribute('data-al-busy')) ? e.submitter : form.querySelector('[data-al-busy]');
      if (!btn) return;
      var label = btn.querySelector('span');
      if (label) {
        btn.setAttribute('data-al-idle', label.textContent);
        label.textContent = btn.getAttribute('data-al-busy');
      }
      btn.setAttribute('aria-busy', 'true');
      setTimeout(function () { btn.disabled = true; }, 0);
    });

    function showToast(text) {
      var region = document.querySelector('.al-toasts');
      if (!region) return;
      region.querySelectorAll('[data-al-local]').forEach(function (t) { t.remove(); });
      var t = document.createElement('div');
      t.className = 'al-toast';
      t.setAttribute('role', 'alert');
      t.setAttribute('data-al-local', '');
      var p = document.createElement('p');
      p.className = 'al-toast__text';
      p.textContent = text;
      t.appendChild(p);
      region.appendChild(t);
      setTimeout(function () { t.remove(); }, 8000);
    }

    // U12: alturas reais do topo e da navegação de baixo viram variáveis CSS (barras e avisos não se cobrem).
    (function () {
      var page = document.querySelector('.al-page');
      if (!page) return;
      var top = document.querySelector('.al-page .al-appbar');
      var nav = document.querySelector('.al-page .al-nav');
      function measure() {
        if (top) document.documentElement.style.setProperty('--al-top-h', top.getBoundingClientRect().height + 'px');
        if (nav) {
          var bottomNav = getComputedStyle(nav).position === 'sticky' && nav.getBoundingClientRect().width >= window.innerWidth - 1;
          document.documentElement.style.setProperty('--al-nav-h', (bottomNav ? nav.getBoundingClientRect().height : 0) + 'px');
        }
      }
      measure();
      if (window.ResizeObserver) { var ro = new ResizeObserver(measure); if (top) ro.observe(top); if (nav) ro.observe(nav); }
      window.addEventListener('resize', measure);
    })();

    // Voltar pelo navegador (cache de página) não deixa botão travado em "Salvando…".
    window.addEventListener('pageshow', function (e) {
      if (!e.persisted) return;
      document.querySelectorAll('form[data-al-sending]').forEach(function (f) { f.removeAttribute('data-al-sending'); });
      document.querySelectorAll('button[aria-busy="true"]').forEach(function (b) {
        b.disabled = false;
        b.removeAttribute('aria-busy');
        var label = b.querySelector('span');
        if (label && b.hasAttribute('data-al-idle')) label.textContent = b.getAttribute('data-al-idle');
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
      var sent = false;
      input.addEventListener('input', function () {
        input.value = input.value.replace(/\D/g, '').slice(0, 6);
        // Seis números digitados, colados ou preenchidos pelo aparelho: entra sem precisar do botão.
        // Só na primeira vez; depois de um erro a pessoa confere com calma e toca em Entrar.
        if (input.value.length !== 6 || sent || !input.hasAttribute('data-al-code-auto')) return;
        sent = true;
        var btn = input.form.querySelector('button[type="submit"]');
        if (btn) btn.click();
      });
    });

    // Link para algo que está dentro de uma parte recolhida (#administrar, #conta…): abre antes de rolar até lá.
    function reveal() {
      var id = location.hash.slice(1);
      var el = id && document.getElementById(id);
      if (!el) return;
      var opened = false;
      for (var d = el.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) {
        if (!d.open) { d.open = true; opened = true; }
      }
      if (opened) el.scrollIntoView();
    }
    reveal();
    window.addEventListener('hashchange', reveal);

    // Menu "…" de cada participante fecha ao tocar fora ou com Esc, como qualquer menu.
    var menus = document.querySelectorAll('details.al-member-menu');
    if (menus.length) {
      document.addEventListener('click', function (e) {
        menus.forEach(function (m) { if (m.open && !m.contains(e.target)) m.open = false; });
      });
      document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        menus.forEach(function (m) { if (m.open) { m.open = false; m.querySelector('summary').focus(); } });
      });
    }

    // Confirmação do servidor some sozinha depois de dar tempo de ler.
    document.querySelectorAll('.al-toasts [data-al-autohide]').forEach(function (t) {
      var timer = null;
      function start() { clearTimeout(timer); timer = setTimeout(function () { t.remove(); }, 8000); }
      function hold() { clearTimeout(timer); }
      t.addEventListener('mouseenter', hold); t.addEventListener('focusin', hold);
      t.addEventListener('mouseleave', start); t.addEventListener('focusout', start);
      start();
    });

    // Erro não pode sumir nem ficar por cima dos botões: depois de um tempo sai de baixo e vira uma faixa no topo da tela.
    document.querySelectorAll('.al-toasts [data-al-error]').forEach(function (t) {
      setTimeout(function () {
        var main = document.getElementById('conteudo');
        var msg = t.querySelector('.al-toast__text') || t;
        if (!t.isConnected || !main) return;
        var box = document.createElement('div');
        box.className = 'al-alert al-alert--error al-alert--moved';
        var icon = t.querySelector('.al-icon');
        if (icon) box.appendChild(icon.cloneNode(true));
        var body = box.appendChild(document.createElement('div'));
        var p = body.appendChild(document.createElement('p'));
        p.className = 'al-alert__text';
        p.textContent = msg.textContent;
        var y = window.scrollY, h = document.documentElement.scrollHeight;
        main.insertBefore(box, main.firstChild);
        // Quem já rolou a tela não vê o conteúdo pular.
        if (y > 0) window.scrollTo(0, y + document.documentElement.scrollHeight - h);
        t.remove();
      }, 12000);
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
        if (!sub) { on.hidden = false; off.hidden = true; say('Desligadas neste aparelho. Toque em Ativar para receber avisos mesmo com o app fechado.'); return; }
        // O aparelho pode ter sido ativado por outra conta: vale o que o servidor sabe sobre esta conta.
        return post('/avisos/push/estado', { endpoint: sub.endpoint }).then(function (r) {
          on.hidden = !!r.active; off.hidden = !r.active;
          say(r.active ? 'Ativadas neste aparelho. Marque abaixo o que deve chegar aqui.' : 'Desligadas neste aparelho para esta conta.');
        });
      }).catch(function () { say('Não conseguimos conferir agora. Recarregue a página quando a internet voltar.'); });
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

/* Perfil "Sobre": cada campo salva sozinho (ao sair dele, ao escolher, ou depois de uma pausa digitando).
   Nada de vários formulários com botões separados: era fácil preencher uma parte e salvar outra. */
(function () {
  'use strict';
  var TYPING_PAUSE = 1500;

  function csrfToken() {
    var m = document.querySelector('meta[name="csrf-token"]');
    var i = document.querySelector('input[name="_csrf"]');
    return (m && m.content) || (i && i.value) || '';
  }
  function setToken(t) {
    if (!t) return;
    var m = document.querySelector('meta[name="csrf-token"]');
    if (m) m.content = t;
    document.querySelectorAll('input[name="_csrf"]').forEach(function (i) { i.value = t; });
  }
  // A sessão pode ter sido renovada em outra aba ou depois de muito tempo parada: busca um token novo na própria página.
  function refreshToken() {
    return fetch(location.pathname, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
      .then(function (r) { return r.text(); })
      .then(function (html) {
        var m = html.match(/<meta name="csrf-token" content="([^"]+)"/);
        if (m) setToken(m[1]);
        return !!m;
      });
  }
  function send(url, body, retried) {
    body.set('_csrf', csrfToken());
    return fetch(url, {
      method: 'POST', credentials: 'same-origin', keepalive: true,
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfToken() },
      body: new URLSearchParams(body)
    }).then(function (r) {
      if (r.status === 419 && !retried) {
        return refreshToken().then(function (ok) { return ok ? send(url, body, true) : { ok: false, message: 'Sua sessão expirou. Recarregue a página.' }; });
      }
      return r.json().catch(function () { return {}; }).then(function (data) {
        data.ok = r.ok && data.ok !== false;
        return data;
      });
    });
  }
  function grow(t) { t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; }
  function markEmpty(s) { s.classList.toggle('al-inline--empty', s.value === ''); }

  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    document.querySelectorAll('form[data-al-about-form]').forEach(function (form) {
      form.classList.add('al-js-autosave');
      var status = form.querySelector('[data-al-about-status]');
      var timer = null, saving = null, dirty = false, again = false;

      function say(text, tone) {
        if (!status) return;
        status.textContent = text;
        if (tone) status.setAttribute('data-tone', tone); else status.removeAttribute('data-tone');
      }
      function payload() {
        var data = new FormData(form);
        var d = data.get('birth_day'), m = data.get('birth_month');
        var note = null;
        if ((d === '') !== (m === '')) {
          // Aniversário pela metade ainda não vai: o resto salva normalmente.
          data.delete('birth_day'); data.delete('birth_month');
          note = d === '' ? 'Falta escolher o dia do aniversário.' : 'Falta escolher o mês do aniversário.';
        }
        var name = form.querySelector('[name="name"]');
        if (name && name.value.trim() === '') {
          data.delete('name');
          note = 'O nome não pode ficar vazio.';
          name.setAttribute('aria-invalid', 'true');
        } else if (name) {
          name.removeAttribute('aria-invalid');
        }
        return { data: data, note: note };
      }
      function save() {
        clearTimeout(timer);
        if (saving) { again = true; return saving; }
        if (!dirty) return Promise.resolve();
        dirty = false;
        var p = payload();
        say('Salvando…');
        saving = send(form.action, p.data).then(function (r) {
          if (!r.ok) { dirty = true; say(r.message || 'Não deu para salvar agora. Tente de novo.', 'error'); return; }
          if (p.note) say('Salvo. ' + p.note, 'error'); else say('Tudo salvo ✓', 'ok');
          var h = document.querySelector('[data-al-about-name]');
          if (h && r.name) h.textContent = r.name;
          var b = document.querySelector('[data-al-about-birthday]');
          if (b && !p.note) b.textContent = r.birthday ? 'Aniversário: ' + r.birthday : 'Conte seu aniversário logo abaixo';
        }, function () {
          dirty = true;
          say('Sem conexão. Salvamos assim que a internet voltar.', 'error');
        }).then(function () {
          saving = null;
          if (again) { again = false; return save(); }
        });
        return saving;
      }

      form.querySelectorAll('textarea').forEach(function (t) { grow(t); t.addEventListener('input', function () { grow(t); }); });
      form.querySelectorAll('select').forEach(function (s) { markEmpty(s); s.addEventListener('change', function () { markEmpty(s); }); });
      form.addEventListener('input', function () {
        dirty = true;
        say('');
        clearTimeout(timer);
        timer = setTimeout(save, TYPING_PAUSE);
      });
      form.addEventListener('change', function () { dirty = true; save(); });
      form.addEventListener('focusout', function () { if (dirty) save(); });
      form.addEventListener('submit', function (ev) { ev.preventDefault(); dirty = true; save(); });
      window.addEventListener('online', function () { if (dirty) save(); });
      // Saiu da tela (outra aba, fechou o app, tocou no menu): grava o que falta.
      window.addEventListener('pagehide', function () { if (dirty) save(); });
      document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden' && dirty) save(); });
    });

    // Tamanhos: pôr e tirar sem recarregar a página.
    document.querySelectorAll('form[data-al-size-add]').forEach(function (form) {
      var list = form.parentNode.querySelector('[data-al-sizes]');
      var status = document.createElement('p');
      status.className = 'al-about__status';
      status.setAttribute('role', 'status');
      status.setAttribute('aria-live', 'polite');
      form.after(status);
      function say(t, tone) { status.textContent = t; if (tone) status.setAttribute('data-tone', tone); else status.removeAttribute('data-tone'); }

      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var item = form.querySelector('[name="item"]'), size = form.querySelector('[name="size"]');
        if (!item.value.trim() || !size.value.trim()) { say('Escreva a peça e o tamanho.', 'error'); (item.value.trim() ? size : item).focus(); return; }
        var btn = form.querySelector('button[type="submit"]');
        btn.disabled = true;
        send(form.action, new FormData(form)).then(function (r) {
          if (!r.ok || !r.size) { say(r.message || 'Não deu para adicionar agora.', 'error'); return; }
          list.appendChild(chip(r.size));
          form.reset();
          item.focus();
          say(r.size.item + ' ' + r.size.size + ' adicionado ✓', 'ok');
        }, function () { say('Sem conexão. Tente de novo quando a internet voltar.', 'error'); })
          .then(function () { btn.disabled = false; });
      });

      function chip(s) {
        var li = document.createElement('li');
        li.className = 'al-size-chip';
        var text = document.createElement('span');
        text.className = 'al-size-chip__text';
        text.appendChild(document.createTextNode(s.item + ' '));
        var strong = document.createElement('strong');
        strong.textContent = s.size;
        text.appendChild(strong);
        var extra = [s.brand, s.note].filter(Boolean).join(' · ');
        if (extra) { var sm = document.createElement('small'); sm.textContent = extra; text.appendChild(document.createTextNode(' ')); text.appendChild(sm); }
        var f = document.createElement('form');
        f.method = 'post';
        f.action = s.remove;
        f.className = 'al-size-chip__remove';
        f.setAttribute('data-al-size-remove', '');
        var tok = document.createElement('input');
        tok.type = 'hidden'; tok.name = '_csrf'; tok.value = csrfToken();
        var b = document.createElement('button');
        b.type = 'submit';
        b.setAttribute('aria-label', 'Tirar ' + s.item + ' ' + s.size);
        b.innerHTML = '<svg class="al-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
        f.appendChild(tok); f.appendChild(b);
        li.appendChild(text); li.appendChild(f);
        return li;
      }

      list.addEventListener('submit', function (ev) {
        var f = ev.target.closest('form[data-al-size-remove]');
        if (!f) return;
        ev.preventDefault();
        var li = f.closest('li');
        var label = (f.querySelector('button') || {}).getAttribute ? f.querySelector('button').getAttribute('aria-label').replace(/^Tirar /, '') : '';
        send(f.action, new FormData(f)).then(function (r) {
          if (!r.ok) { say(r.message || 'Não deu para tirar agora.', 'error'); return; }
          li.remove();
          say(label + ' tirado.', 'ok');
          form.querySelector('[name="item"]').focus();
        }, function () { say('Sem conexão. Tente de novo quando a internet voltar.', 'error'); });
      });
    });
  });

  // U23, U26, U27: [data-al-show-when="campo"] aparece só quando o campo está marcado
  // (ou, com data-al-show-value="a b", quando o valor escolhido é um deles). Escondido, seus campos
  // ficam desabilitados e não vão no envio. Sem JS tudo aparece e o servidor ignora o que não vale.
  ready(function () {
    var blocks = document.querySelectorAll('[data-al-show-when]');
    if (!blocks.length) return;
    function current(form, name) {
      var els = form.querySelectorAll('[name="' + name + '"]');
      var val = null;
      els.forEach(function (el) {
        if (el.type === 'checkbox' || el.type === 'radio') { if (el.checked) val = el.value; }
        else val = el.value;
      });
      return val;
    }
    function apply(block) {
      var form = block.closest('form') || document;
      var name = block.getAttribute('data-al-show-when');
      var want = block.getAttribute('data-al-show-value');
      var v = current(form, name);
      var show = want ? want.split(' ').indexOf(v === null ? '' : v) !== -1 : v !== null;
      block.hidden = !show;
      block.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !show; });
    }
    blocks.forEach(function (block) {
      apply(block);
      var form = block.closest('form') || document;
      form.addEventListener('change', function () { apply(block); });
    });
  });
})();
