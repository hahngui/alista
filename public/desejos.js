/* A Lista — cadastro, importação e rascunho de desejos (PRD 5, 4.3). Sem JS inline (CSP script-src 'self'). */
(function () {
  'use strict';

  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var URL_RE = /https?:\/\/[^\s<>"']+/gi;

  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }
  function toast(msg, tone) {
    if (window.ALista && window.ALista.toast) window.ALista.toast(msg, { tone: tone || 'neutral' });
  }
  function post(url, data) {
    var body = new URLSearchParams();
    Object.keys(data || {}).forEach(function (k) {
      var v = data[k];
      if (Array.isArray(v)) v.forEach(function (x) { body.append(k, x); }); else if (v != null) body.append(k, v);
    });
    return fetch(url, {
      method: 'POST', credentials: 'same-origin', body: body,
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' }
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { j.httpStatus = r.status; return j; });
    });
  }

  /* --------------------------------------------- novo desejo: um campo só. Colar um link envia sozinho. */
  function initNew() {
    var form = document.querySelector('form[data-al-quick]');
    if (!form) return;
    var link = form.querySelector('textarea[name="link"]');
    if (!link) return;
    function submit() { if (form.requestSubmit) form.requestSubmit(); else form.submit(); }
    link.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text') || '';
      var urls = text.match(URL_RE) || [];
      // Um link colado num campo vazio já busca; vários links ficam no campo para a pessoa conferir.
      if (urls.length === 1 && link.value.trim() === '') {
        e.preventDefault();
        link.value = urls[0];
        setTimeout(submit, 50);
      } else if (urls.length > 1) {
        setTimeout(function () { toast('Encontramos ' + urls.length + ' links. Toque em "Continuar" para buscar todos.'); }, 50);
      }
    });
    // Enter envia; Shift+Enter quebra a linha (para colar vários links).
    link.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); if (link.value.trim() !== '') submit(); }
    });
    var file = form.querySelector('input[type="file"]');
    if (file) file.addEventListener('change', function () { if (file.files && file.files.length) submit(); });
    var wrap = form.querySelector('[data-al-clip-wrap]');
    var btn = wrap && wrap.querySelector('[data-al-paste]');
    if (wrap && btn && navigator.clipboard && navigator.clipboard.readText) {
      wrap.hidden = false;
      btn.addEventListener('click', function () {
        navigator.clipboard.readText().then(function (text) {
          var urls = (text || '').match(URL_RE) || [];
          if (!urls.length) { toast('Não encontramos um link copiado. Cole no campo acima.'); link.focus(); return; }
          link.value = urls.join('\n');
          submit();
        }).catch(function () { toast('O navegador não deixou ler o que foi copiado. Cole no campo acima.'); link.focus(); });
      });
    }
  }

  /* --------------------------------------------- revisão: roda a busca e atualiza a tela quando termina */
  function initImport() {
    var box = document.querySelector('[data-al-import]');
    if (!box) return;
    var status = box.getAttribute('data-al-import-status');
    var id = box.getAttribute('data-al-import');
    if (status !== 'pending' && status !== 'fetching') return;
    var run = box.querySelector('[data-al-import-run]');
    if (run) run.hidden = true;
    var form = document.getElementById('desejo-form');
    var dirty = false;
    if (form) form.addEventListener('input', function () { dirty = true; });
    post('/importar/' + id + '/processar', {}).then(function (j) {
      if (dirty && form && form.__alSave) {
        // A pessoa já começou a editar: salva o que digitou antes de recarregar (o servidor respeita os campos editados).
        return form.__alSave().then(function () { location.reload(); });
      }
      location.reload();
    }).catch(function () {
      if (run) run.hidden = false;
      toast('Sem conexão. Tente buscar de novo.', 'error');
    });
  }

  /* --------------------------------------------- rascunho com autosave, versão e aviso de conexão */
  function initAutosave() {
    var form = document.querySelector('form[data-al-autosave]');
    if (!form) return;
    var url = form.getAttribute('data-al-autosave');
    var version = parseInt(form.getAttribute('data-al-version'), 10) || 0;
    var indicator = document.querySelector('[data-al-save]');
    var timer = null, inflight = null, pending = false, conflict = false;
    var LABEL = {
      saving: 'Salvando…', saved: 'Rascunho salvo',
      offline: 'Sem conexão. Ainda não foi salvo.', error: 'Não foi possível salvar. Tente de novo.'
    };
    function show(state, text) {
      if (!indicator) return;
      indicator.className = 'al-save al-save--' + state;
      var s = indicator.querySelector('span');
      if (s) s.textContent = text || LABEL[state];
    }
    function fields() {
      var data = {};
      new FormData(form).forEach(function (v, k) {
        if (k === '_csrf' || k === 'intent' || k === 'groups[]') return;
        data[k] = v;
      });
      if (!form.querySelector('input[name="is_favorite"]:checked')) data.is_favorite = '';
      data.version = String(version);
      return data;
    }
    function save() {
      if (conflict) return Promise.resolve();
      if (inflight) { pending = true; return inflight; }
      if (!navigator.onLine) { show('offline'); return Promise.resolve(); }
      show('saving');
      inflight = post(url, fields()).then(function (j) {
        if (j.ok) { version = j.version; show('saved'); }
        else if (j.httpStatus === 409) {
          conflict = true;
          show('error', 'Este rascunho mudou em outra tela. Recarregue para ver a versão mais nova.');
        } else { show('error'); }
      }).catch(function () { show('offline'); }).then(function () {
        inflight = null;
        if (pending) { pending = false; return save(); }
      });
      return inflight;
    }
    form.__alSave = save;
    form.addEventListener('input', function (e) {
      if (e.target && e.target.name === 'groups[]') return;
      clearTimeout(timer);
      timer = setTimeout(save, 1200);
    });
    form.addEventListener('change', function (e) {
      if (e.target && (e.target.tagName === 'SELECT' || e.target.type === 'checkbox') && e.target.name !== 'groups[]') {
        clearTimeout(timer); timer = setTimeout(save, 300);
      }
    });
    window.addEventListener('online', function () { save(); });
    window.addEventListener('offline', function () { show('offline'); });
    // Ao enviar o formulário, o autosave para (o POST normal grava tudo).
    form.addEventListener('submit', function () { clearTimeout(timer); conflict = true; });
  }

  /* --------------------------------------------- lote: processa um link por vez */
  function initBatch() {
    var list = document.querySelector('[data-al-batch]');
    if (!list) return;
    var rows = Array.prototype.slice.call(list.querySelectorAll('[data-al-job-status="pending"]'));
    if (!rows.length) return;
    var statusLine = document.querySelector('[data-al-batch-status]');
    var LABEL = {
      done: 'Pronto para revisar', partial: 'Faltou parte das informações', multiple: 'Escolha o produto',
      blocked: 'A loja não deixou ler', failed: 'Não conseguimos ler', cancelled: 'Cancelado'
    };
    var total = rows.length, n = 0;
    function next() {
      var row = rows.shift();
      if (!row) {
        if (statusLine) statusLine.textContent = 'Busca concluída. Revise cada rascunho e salve os que quiser.';
        return;
      }
      n++;
      if (statusLine) statusLine.textContent = 'Buscando ' + n + ' de ' + total + ' links. Pode sair desta tela; os rascunhos ficam salvos.';
      var label = row.querySelector('[data-al-job-label]');
      if (label) label.textContent = 'Lendo a página';
      post('/importar/' + row.getAttribute('data-al-job') + '/processar', {}).then(function (j) {
        if (label) label.textContent = LABEL[j.status] || 'Pronto para revisar';
        row.setAttribute('data-al-job-status', j.status || '');
        var f = row.querySelector('form');
        if (f) { if (j.status === 'failed') f.hidden = false; else f.remove(); }
      }).catch(function () {
        if (label) label.textContent = 'Sem conexão. Toque em Buscar agora.';
      }).then(next);
    }
    rows.forEach(function (r) { var f = r.querySelector('form'); if (f) f.hidden = true; });
    next();
  }

  /* --------------------------------------------- edição no próprio texto: cresce sozinho, foto envia sozinha */
  function initInline() {
    function grow(t) { t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; }
    document.querySelectorAll('textarea[data-al-grow]').forEach(function (t) {
      grow(t);
      t.addEventListener('input', function () { grow(t); });
      // Nome do desejo é uma linha só: Enter não quebra linha.
      if (t.name === 'title') t.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    });
    window.addEventListener('resize', function () { document.querySelectorAll('textarea[data-al-grow]').forEach(grow); });
    document.querySelectorAll('input[type="file"][data-al-autosubmit]').forEach(function (input) {
      input.addEventListener('change', function () {
        if (!input.files || !input.files.length || !input.form) return;
        var wish = document.getElementById('desejo-form');
        // Guarda o que já foi digitado antes de sair da tela para enviar a foto.
        var pending = wish && wish.__alSave ? wish.__alSave() : Promise.resolve();
        toast('Enviando a foto…');
        pending.then(function () { if (input.form.requestSubmit) input.form.requestSubmit(); else input.form.submit(); });
      });
    });
    // Link com âncora para uma seção recolhida (#imagens, #onde-comprar) abre a seção.
    function openHash() {
      var el = location.hash && document.getElementById(location.hash.slice(1));
      // Abre a seção recolhida que contém o alvo (ex.: voltar de um formulário salvo para #preferencias).
      for (var d = el; d; d = d.parentElement) { if (d.tagName === 'DETAILS') d.open = true; }
    }
    openHash();
    window.addEventListener('hashchange', openHash);
  }

  ready(function () {
    // Botão "Vou dar esse!" do cartão leva ao detalhe, onde a reserva é confirmada.
    document.querySelectorAll('[data-al-href]').forEach(function (el) {
      el.addEventListener('click', function () { location.href = el.getAttribute('data-al-href'); });
    });
    initNew();
    initAutosave();
    initInline();
    initImport();
    initBatch();
  });
})();
