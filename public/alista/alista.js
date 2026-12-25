/* A Lista — comportamento dos componentes (sem dependências). Expõe window.ALista.
   Uso: carregue depois do HTML (defer). ALista.init() roda sozinho no DOMContentLoaded;
   chame ALista.init(elemento) de novo depois de inserir HTML dinâmico. */
(function () {
  'use strict';

  var ICON_CHECK = '<svg class="al-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>';
  var ICON_ALERT = '<svg class="al-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>';
  var ICON_X = '<svg class="al-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

  /* ---------------------------------------------------------------- máscaras */
  function digits(v) { return String(v || '').replace(/\D/g, ''); }

  var masks = {
    moeda: function (v) {
      // Quem digita 300 quer R$ 300,00. Mesma regra de Mask::moedaParaFloat no PHP.
      var s = String(v || '').replace(/[^\d.,]/g, '');
      if (!digits(s)) return '';
      var c = s.lastIndexOf(','), p = s.lastIndexOf('.'), dec = -1;
      if (c >= 0 && p >= 0) dec = Math.max(c, p);
      else if (c >= 0) dec = s.indexOf(',') === c ? c : -1;
      else if (p >= 0) dec = s.indexOf('.') === p && s.length - p - 1 !== 3 ? p : -1;
      var n = dec < 0 ? Number(digits(s)) : Number((digits(s.slice(0, dec)) || '0') + '.' + digits(s.slice(dec + 1)));
      var parts = n.toFixed(2).split('.');
      return 'R$ ' + parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + parts[1];
    },
    data: function (v) {
      var d = digits(v).slice(0, 8);
      if (d.length > 4) return d.slice(0, 2) + '/' + d.slice(2, 4) + '/' + d.slice(4);
      if (d.length > 2) return d.slice(0, 2) + '/' + d.slice(2);
      return d;
    },
    hora: function (v) {
      var d = digits(v).slice(0, 4);
      return d.length > 2 ? d.slice(0, 2) + ':' + d.slice(2) : d;
    },
    cep: function (v) {
      var d = digits(v).slice(0, 8);
      return d.length > 5 ? d.slice(0, 5) + '-' + d.slice(5) : d;
    },
    cartao: function (v) {
      return digits(v).slice(0, 19).replace(/(\d{4})(?=\d)/g, '$1 ');
    },
    /* CPF até 11 dígitos; CNPJ (numérico ou alfanumérico) a partir de 12 caracteres ou com letra */
    'cpf-cnpj': function (v) {
      var s = String(v || '').toUpperCase().replace(/[^0-9A-Z]/g, '');
      var isCnpj = /[A-Z]/.test(s) || s.length > 11;
      if (!isCnpj) {
        var d = s.slice(0, 11);
        if (d.length > 9) return d.slice(0, 3) + '.' + d.slice(3, 6) + '.' + d.slice(6, 9) + '-' + d.slice(9);
        if (d.length > 6) return d.slice(0, 3) + '.' + d.slice(3, 6) + '.' + d.slice(6);
        if (d.length > 3) return d.slice(0, 3) + '.' + d.slice(3);
        return d;
      }
      var base = s.slice(0, 12), dv = s.slice(12).replace(/\D/g, '').slice(0, 2), c = base + dv, out = '';
      for (var i = 0; i < c.length; i++) {
        if (i === 2 || i === 5) out += '.';
        if (i === 8) out += '/';
        if (i === 12) out += '-';
        out += c[i];
      }
      return out;
    },
    /* +55 editável; Brasil com 8 ou 9 dígitos: +55 (47) 99999-9999 */
    telefone: function (v) {
      v = String(v || '');
      if (!v.trim()) return '';
      var cc, rest;
      var m = v.match(/^\s*\+(\d{1,3})\s+(.*)$/);
      if (m) { cc = m[1]; rest = digits(m[2]); }
      else {
        var all = digits(v);
        if (/^\s*\+/.test(v) && all.length <= 3) return '+' + all;
        if (/^\s*\+/.test(v)) { cc = all.slice(0, 2); rest = all.slice(2); }
        else { cc = '55'; rest = all; }
      }
      if (cc !== '55') {
        rest = rest.slice(0, 15 - cc.length);
        return '+' + cc + (rest ? ' ' + rest.replace(/(\d{3,4})(?=\d{4})/g, '$1 ') : ' ');
      }
      rest = rest.slice(0, 11);
      var out = '+55 ';
      if (!rest) return out;
      out += '(' + rest.slice(0, 2);
      if (rest.length < 3) return out;
      out += ') ';
      var n = rest.slice(2);
      if (n.length > 8) return out + n.slice(0, 5) + '-' + n.slice(5);
      if (n.length > 4) return out + n.slice(0, 4) + '-' + n.slice(4);
      return out + n;
    }
  };

  function significant(s) { return String(s).replace(/[^0-9A-Za-z]/g, '').length; }

  function applyMask(input) {
    var fn = masks[input.getAttribute('data-mask')];
    if (!fn) return;
    var old = input.value, pos = input.selectionStart == null ? old.length : input.selectionStart;
    var atEnd = pos >= old.length, before = significant(old.slice(0, pos));
    var next = fn(old);
    if (next === old) return;
    input.value = next;
    if (document.activeElement !== input) return;
    var caret = next.length;
    if (!atEnd) {
      for (var i = 0, n = 0; i < next.length; i++) {
        if (/[0-9A-Za-z]/.test(next[i])) n++;
        if (n >= before) { caret = i + 1; break; }
      }
      if (before === 0) caret = 0;
    }
    try { input.setSelectionRange(caret, caret); } catch (e) { /* tipo sem seleção */ }
  }

  function initMasks(root) {
    root.querySelectorAll('input[data-mask]').forEach(function (input) {
      if (input.__alMask) return;
      input.__alMask = true;
      // Dinheiro só ganha o formato ao sair do campo: formatar a cada tecla transformava 300 em R$ 3,00.
      input.addEventListener(input.getAttribute('data-mask') === 'moeda' ? 'change' : 'input', function () { applyMask(input); });
      if (input.getAttribute('data-mask') === 'telefone') {
        input.addEventListener('focus', function () { if (!input.value) input.value = '+55 '; });
        input.addEventListener('blur', function () { if (/^\+\d{1,3}\s*$/.test(input.value)) input.value = ''; });
      }
      if (input.value) applyMask(input);
    });
  }

  /* ---------------------------------------------------------------- toggles */
  function initToggles(root) {
    root.querySelectorAll('[data-al-toggle]').forEach(function (btn) {
      if (btn.__alToggle) return;
      btn.__alToggle = true;
      btn.addEventListener('click', function () {
        var mode = btn.getAttribute('data-al-toggle');
        if (mode === 'single') {
          var group = btn.closest('[role="group"], [role="radiogroup"]') || btn.parentNode;
          group.querySelectorAll('[data-al-toggle="single"]').forEach(function (b) { b.setAttribute('aria-pressed', String(b === btn)); });
        } else {
          btn.setAttribute('aria-pressed', String(btn.getAttribute('aria-pressed') !== 'true'));
        }
        btn.dispatchEvent(new CustomEvent('al:toggle', { bubbles: true, detail: { pressed: btn.getAttribute('aria-pressed') === 'true', value: btn.value } }));
      });
    });
  }

  /* ---------------------------------------------------------------- abas */
  function initTabs(root) {
    root.querySelectorAll('[role="tablist"]').forEach(function (list) {
      if (list.__alTabs) return;
      list.__alTabs = true;
      var tabs = Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
      function select(tab, focus) {
        tabs.forEach(function (t) {
          var on = t === tab;
          t.setAttribute('aria-selected', String(on));
          t.tabIndex = on ? 0 : -1;
          var panel = document.getElementById(t.getAttribute('aria-controls'));
          if (panel) panel.hidden = !on;
        });
        if (focus) tab.focus();
      }
      tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { select(tab, false); });
        tab.addEventListener('keydown', function (e) {
          var k = e.key, j = i;
          if (k === 'ArrowRight') j = (i + 1) % tabs.length;
          else if (k === 'ArrowLeft') j = (i - 1 + tabs.length) % tabs.length;
          else if (k === 'Home') j = 0;
          else if (k === 'End') j = tabs.length - 1;
          else return;
          e.preventDefault();
          select(tabs[j], true);
        });
      });
    });
  }

  /* ---------------------------------------------------------------- diálogo */
  function initDialogs(root) {
    root.querySelectorAll('[data-al-dialog-open]').forEach(function (btn) {
      if (btn.__alDlg) return;
      btn.__alDlg = true;
      btn.addEventListener('click', function () {
        var d = document.getElementById(btn.getAttribute('data-al-dialog-open'));
        if (d && d.showModal && !d.open) {
          d.showModal();
          // U13: foco inicial seguro (nunca na ação destrutiva) e volta ao botão que abriu.
          var safe = d.querySelector('[data-al-dialog-close], .al-dialog__actions .al-btn--secondary');
          if (safe) safe.focus();
          d.addEventListener('close', function () { btn.focus(); }, { once: true });
        }
      });
    });
    root.querySelectorAll('dialog.al-dialog').forEach(function (d) {
      if (d.__alDlg) return;
      d.__alDlg = true;
      d.addEventListener('click', function (e) { if (e.target === d && d.hasAttribute('data-al-light-dismiss')) d.close('cancel'); });
      d.querySelectorAll('[data-al-dialog-close]').forEach(function (b) {
        b.addEventListener('click', function () { d.close(b.getAttribute('data-al-dialog-close') || 'cancel'); });
      });
    });
  }

  /* ---------------------------------------------------------------- copiar, contador, alertas, reservar */
  function initMisc(root) {
    root.querySelectorAll('[data-al-copy]').forEach(function (btn) {
      if (btn.__alCopy) return;
      btn.__alCopy = true;
      btn.addEventListener('click', function () {
        var src = document.getElementById(btn.getAttribute('data-al-copy'));
        var text = src ? (src.value || src.textContent) : '';
        // Só confirma quando a cópia deu certo de verdade; senão deixa o link selecionado para copiar à mão.
        var done = function () { ALista.toast(btn.getAttribute('data-al-copied') || 'Link copiado.', { tone: 'success' }); };
        var failed = function () {
          if (src && src.select) { src.focus(); src.select(); }
          ALista.toast('Não consegui copiar automaticamente. Selecione o link e use Copiar.', { tone: 'error' });
        };
        var tryFallback = function () { if (fallback(src)) done(); else failed(); };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, tryFallback);
        else tryFallback();
      });
    });
    function fallback(src) {
      if (!src || !src.select) return false;
      src.select();
      try { return document.execCommand('copy') === true; } catch (e) { return false; }
    }

    root.querySelectorAll('textarea[maxlength][data-al-count]').forEach(function (t) {
      if (t.__alCount) return;
      t.__alCount = true;
      var out = document.getElementById(t.getAttribute('data-al-count'));
      var max = +t.getAttribute('maxlength');
      var upd = function () { if (out) out.textContent = t.value.length + '/' + max; };
      t.addEventListener('input', upd); upd();
    });

    root.querySelectorAll('[data-al-dismiss]').forEach(function (b) {
      if (b.__alDismiss) return;
      b.__alDismiss = true;
      b.addEventListener('click', function () { var box = b.closest('.al-alert, .al-toast'); if (box) box.remove(); });
    });

    /* Demonstração local de reserva: troca o botão pelo estado. Em produção, envie ao servidor e re-renderize. */
    root.querySelectorAll('[data-al-reserve-demo]').forEach(function (b) {
      if (b.__alRes) return;
      b.__alRes = true;
      b.addEventListener('click', function () {
        var span = document.createElement('span');
        span.className = 'al-state al-state--mine';
        span.textContent = 'Reservado por você';
        b.replaceWith(span);
        ALista.toast('Reservado. Só você sabe que vai dar esse presente.', { tone: 'success' });
      });
    });
  }

  /* ---------------------------------------------------------------- toast */
  function region() {
    var r = document.querySelector('.al-toasts:not(.al-toasts--inline)');
    if (!r) {
      r = document.createElement('div');
      r.className = 'al-root al-toasts';
      r.setAttribute('role', 'status');
      r.setAttribute('aria-live', 'polite');
      document.body.appendChild(r);
    }
    return r;
  }

  /* ---------------------------------------------------------------- voltar (data-al-back), sem JS inline por causa da CSP */
  function initBack(root) {
    root.querySelectorAll('[data-al-back]').forEach(function (btn) {
      if (btn.__alBack) return;
      btn.__alBack = true;
      // Link com destino (<a href>) vai sempre para o pai lógico da tela: o histórico do navegador leva
      // de volta a formulários já enviados e telas intermediárias, o que confundia as pessoas.
      if (btn.tagName === 'A' && btn.getAttribute('href')) return;
      btn.addEventListener('click', function (e) {
        var fallback = btn.getAttribute('data-al-back');
        if (fallback && fallback !== 'true' && fallback !== '') { e.preventDefault(); window.location.href = fallback; }
        else if (window.history.length > 1) { e.preventDefault(); window.history.back(); }
      });
    });
  }

  /* ---------------------------------------------------------------- quantidade (data-al-stepper) */
  function initSteppers(root) {
    root.querySelectorAll('[data-al-stepper]').forEach(function (box) {
      if (box.__alStepper) return;
      box.__alStepper = true;
      var input = box.querySelector('input');
      var minus = box.querySelector('[data-al-step="-1"]');
      var plus = box.querySelector('[data-al-step="1"]');
      function bounds() {
        return { min: parseInt(input.min || '1', 10), max: parseInt(input.max || '99', 10) };
      }
      function sync() {
        var b = bounds(), v = parseInt(input.value, 10);
        if (minus) minus.disabled = input.disabled || !(v > b.min);
        if (plus) plus.disabled = input.disabled || !(v < b.max);
      }
      box.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-al-step]');
        if (!btn || btn.disabled) return;
        var b = bounds(), v = parseInt(input.value, 10);
        if (isNaN(v)) v = b.min;
        input.value = Math.max(b.min, Math.min(b.max, v + parseInt(btn.getAttribute('data-al-step'), 10)));
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        sync();
      });
      input.addEventListener('input', sync);
      input.addEventListener('blur', function () {
        var b = bounds(), v = parseInt(input.value, 10);
        if (isNaN(v)) v = b.min;
        input.value = Math.max(b.min, Math.min(b.max, v));
        sync();
      });
      sync();
    });
  }

  /* ---------------------------------------------------------------- importação (data-al-drop) */
  function initDrop(root) {
    root.querySelectorAll('[data-al-drop]').forEach(function (form) {
      if (form.__alDrop) return;
      form.__alDrop = true;
      var zone = form.querySelector('.al-import__drop');
      var file = form.querySelector('input[type="file"]');
      var link = form.querySelector('input[type="url"]');
      if (!zone || !file) return;
      function show(name) {
        zone.classList.toggle('has-file', !!name);
        var s = zone.querySelector('span');
        if (s && name) s.textContent = 'Imagem escolhida: ' + name;
      }
      file.addEventListener('change', function () { show(file.files[0] && file.files[0].name); });
      ['dragenter', 'dragover'].forEach(function (ev) {
        zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('is-over'); });
      });
      ['dragleave', 'drop'].forEach(function (ev) {
        zone.addEventListener(ev, function () { zone.classList.remove('is-over'); });
      });
      zone.addEventListener('drop', function (e) {
        e.preventDefault();
        var dt = e.dataTransfer;
        if (dt.files && dt.files.length) {
          try { file.files = dt.files; } catch (err) { /* navegador antigo: usa o seletor */ }
          show(dt.files[0].name);
        } else if (link) {
          var text = dt.getData('text/uri-list') || dt.getData('text/plain');
          if (text) { link.value = text.trim().split(/\s+/)[0]; link.focus(); }
        }
      });
    });
  }

  var ALista = {
    masks: masks,
    mask: function (type, value) { return masks[type] ? masks[type](value) : value; },
    init: function (root) {
      root = root || document;
      initMasks(root); initToggles(root); initTabs(root); initDialogs(root); initMisc(root); initSteppers(root); initDrop(root); initBack(root);
      return root;
    },
    /* ALista.toast('Desejo adicionado.', {tone: 'success'|'error'|'neutral', timeout: 4000}) */
    toast: function (message, opts) {
      opts = opts || {};
      var t = document.createElement('div');
      t.className = 'al-toast';
      var icon = opts.tone === 'error' ? ICON_ALERT : opts.tone === 'success' ? ICON_CHECK : '';
      t.innerHTML = icon + '<span class="al-toast__text"></span><button type="button" class="al-iconbtn" aria-label="Fechar aviso" data-al-dismiss>' + ICON_X + '</button>';
      t.querySelector('.al-toast__text').textContent = message;
      region().appendChild(t);
      initMisc(t);
      var ms = opts.timeout == null ? 4000 : opts.timeout;
      if (ms > 0) setTimeout(function () { t.remove(); }, ms);
      return t;
    },
    open: function (id) { var d = document.getElementById(id); if (d && d.showModal) d.showModal(); },
    close: function (id, value) { var d = document.getElementById(id); if (d) d.close(value); }
  };

  window.ALista = ALista;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { ALista.init(document); });
  else ALista.init(document);
})();
