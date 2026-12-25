/* A Lista — cadastro, importação e rascunho de desejos (PRD 5, 4.3). Sem JS inline (CSP script-src 'self'). */
(function () {
  'use strict';

  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  // Endereço sem "https://" (www.loja.com.br/..., loja.com.br/...); o servidor completa do mesmo jeito (WishInput::completeLinks).
  // Sem "lookbehind": iPhone anterior ao iOS 16.4 não entende e o arquivo inteiro deixaria de funcionar.
  var BARE_RE = /^(?:www\.[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:\/.*)?|[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|net|org|br|shop|store|app|co|me|ly|io|eu|to)\/.+)$/i;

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

  /* --------------------------------------------- foto: diminui no aparelho, para foto grande de celular não ser recusada */
  var MAX_SIDE = 2000, MAX_BYTES = 5 * 1024 * 1024;
  function drawn(bmp, side) {
    var k = Math.min(1, side / Math.max(bmp.width, bmp.height));
    var c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(bmp.width * k)); c.height = Math.max(1, Math.round(bmp.height * k));
    var g = c.getContext('2d');
    g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
    g.drawImage(bmp, 0, 0, c.width, c.height);
    return c;
  }
  function bitmap(file) {
    if (!window.createImageBitmap) return Promise.reject(new Error('sem suporte'));
    return createImageBitmap(file, { imageOrientation: 'from-image' });
  }
  // Devolve o arquivo pronto para enviar; se o aparelho não souber diminuir, devolve o original.
  function shrink(file) {
    return bitmap(file).then(function (bmp) {
      if (file.size <= 1024 * 1024 && Math.max(bmp.width, bmp.height) <= MAX_SIDE && /^image\/(jpeg|png|webp)$/.test(file.type)) return file;
      return new Promise(function (ok) {
        drawn(bmp, MAX_SIDE).toBlob(function (b) {
          ok(b ? new File([b], file.name.replace(/\.[a-z0-9]+$/i, '') + '.jpg', { type: 'image/jpeg' }) : file);
        }, 'image/jpeg', 0.86);
      });
    }).catch(function () { return file; });
  }
  function photoProblem(f) {
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return 'Essa foto não abre aqui. Use uma foto JPG, PNG ou WebP.';
    return f.size > MAX_BYTES ? 'Essa foto passa de 5 MB. Escolha outra ou mande uma cópia menor.' : '';
  }

  /* --------------------------------------------- novo desejo: um campo só (U01, U04, U05, U15). */
  var MAX_BATCH = 10;
  function initNew() {
    var form = document.querySelector('form[data-al-quick]');
    if (!form) return;
    var link = form.querySelector('textarea[name="link"]');
    if (!link) return;
    var file = form.querySelector('input[type="file"]');
    var busyBtn = form.querySelector('button[type="submit"][data-al-busy]');
    var preparing = null; // foto sendo diminuída: o envio espera
    function submit() { if (form.requestSubmit) form.requestSubmit(); else form.submit(); }
    function hasFile() { return !!(file && file.files && file.files.length); }
    function urlsIn(text) {
      var seen = {}, out = [];
      text.split(/[\s<>"']+/).forEach(function (u) {
        var at = u.search(/https?:\/\//i);
        u = at >= 0 ? u.slice(at) : u.replace(/^[(\[]+/, '');
        if (at < 0 && !BARE_RE.test(u)) return;
        u = u.replace(/[.,;:!?…]+$/, ''); if (!seen[u]) { seen[u] = 1; out.push(u); } });
      return out;
    }
    function insertText(text) {
      // Nunca substitui o que já foi escrito: junta numa linha nova.
      var cur = link.value.replace(/\s+$/, '');
      link.value = cur ? cur + '\n' + text : text;
      link.dispatchEvent(new Event('input', { bubbles: true }));
    }
    function fieldError(msg) {
      var p = form.querySelector('[data-al-quick-error]');
      if (!p) {
        p = document.createElement('p');
        p.className = 'al-error'; p.id = 'importar-erro'; p.setAttribute('data-al-quick-error', '');
        link.insertAdjacentElement('afterend', p);
      }
      p.textContent = msg;
      link.setAttribute('aria-invalid', 'true');
      link.setAttribute('aria-describedby', 'importar-erro importar-ajuda');
      link.focus();
    }
    link.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text') || '';
      var urls = urlsIn(text);
      var onlyUrl = urls.length === 1 && text.trim() === urls[0];
      // Um link sozinho colado num campo vazio já busca. Mensagem com comentário fica para a pessoa conferir.
      if (onlyUrl && link.value.trim() === '' && !hasFile()) {
        e.preventDefault();
        link.value = urls[0];
        setTimeout(submit, 50);
      } else if (urls.length > 1) {
        setTimeout(function () { toast('Encontramos ' + urlsIn(link.value).length + ' links. Confira e toque em "Continuar".'); }, 50);
      }
    });
    link.addEventListener('input', function () {
      var p = form.querySelector('[data-al-quick-error]');
      if (p) { p.remove(); link.removeAttribute('aria-invalid'); link.setAttribute('aria-describedby', 'importar-ajuda'); }
    });
    // Enter cria linha nova; Ctrl/Cmd + Enter continua.
    link.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !e.isComposing) { e.preventDefault(); submit(); }
    });
    form.addEventListener('submit', function (e) {
      var n = urlsIn(link.value).length;
      if (n > MAX_BATCH) {
        e.preventDefault(); e.stopImmediatePropagation();
        fieldError('Há ' + n + ' links. Escolha até ' + MAX_BATCH + ' para este lote; apague os outros e guarde para a próxima vez.');
        return;
      }
      if (!n && !hasFile() && link.value.trim() === '') {
        e.preventDefault(); e.stopImmediatePropagation();
        fieldError('Cole o link da loja ou escreva o que você quer ganhar.');
        return;
      }
      if (preparing) {
        e.preventDefault(); e.stopImmediatePropagation();
        var submitter = e.submitter;
        preparing.then(function () { if (form.requestSubmit) form.requestSubmit(submitter || undefined); else form.submit(); });
        return;
      }
      if (busyBtn) busyBtn.setAttribute('data-al-busy', hasFile() ? 'Enviando foto…' : (n ? 'Buscando na loja…' : 'Preparando desejo…'));
    }, true);

    // Foto: prévia com trocar e tirar, sem enviar sozinha (o texto escrito vai junto).
    var preview = form.querySelector('[data-al-file-preview]');
    function showFile() {
      if (!preview) return;
      if (!hasFile()) { preview.hidden = true; return; }
      var f = file.files[0];
      var thumb = preview.querySelector('[data-al-file-thumb]');
      // Miniatura como data: (a política de segurança da página não aceita blob:).
      if (thumb) bitmap(f).then(function (bmp) { thumb.src = drawn(bmp, 160).toDataURL('image/jpeg', 0.8); thumb.hidden = false; }).catch(function () { thumb.hidden = true; });
      var name = preview.querySelector('[data-al-file-name]');
      if (name) name.textContent = 'Foto escolhida: ' + f.name;
      preview.hidden = false;
    }
    if (file) {
      var choose = function () {
        if (!hasFile()) { showFile(); return; }
        var mine = preparing = shrink(file.files[0]).then(function (f) {
          if (preparing !== mine) return;
          preparing = null;
          var problem = photoProblem(f);
          if (problem) { file.value = ''; toast(problem, 'error'); }
          else if (f !== file.files[0]) { try { var dt = new DataTransfer(); dt.items.add(f); file.files = dt.files; } catch (err) { /* envia a original */ } }
          showFile();
        });
      };
      file.addEventListener('change', choose);
      var clear = preview && preview.querySelector('[data-al-file-clear]');
      if (clear) clear.addEventListener('click', function () { preparing = null; file.value = ''; showFile(); file.focus(); });
    }

    // Arrastar: só link, texto simples ou imagem; o navegador não sai da página.
    form.addEventListener('dragover', function (e) { e.preventDefault(); form.classList.add('is-dragging'); });
    form.addEventListener('dragleave', function (e) { if (!form.contains(e.relatedTarget)) form.classList.remove('is-dragging'); });
    form.addEventListener('drop', function (e) {
      e.preventDefault();
      form.classList.remove('is-dragging');
      var dt = e.dataTransfer;
      if (!dt) return;
      if (dt.files && dt.files.length && /^image\/(jpeg|png|webp)$/.test(dt.files[0].type) && file) {
        try { file.files = dt.files; choose(); } catch (err) { toast('Use o botão "Juntar uma foto".'); }
        return;
      }
      var text = dt.getData('text/uri-list') || dt.getData('text/plain') || '';
      text = text.split(/\r?\n/).filter(function (l) { return l && l.charAt(0) !== '#'; }).join('\n').trim();
      if (text) { insertText(text); link.focus(); } else { toast('Dá para soltar aqui um link ou um texto.'); }
    });

    var wrap = form.querySelector('[data-al-clip-wrap]');
    var btn = wrap && wrap.querySelector('[data-al-paste]');
    if (wrap && btn && navigator.clipboard && navigator.clipboard.readText) {
      wrap.hidden = false;
      btn.addEventListener('click', function () {
        navigator.clipboard.readText().then(function (text) {
          var urls = urlsIn(text || '');
          if (!urls.length) { toast('Não encontramos um link copiado. Cole no campo acima.'); link.focus(); return; }
          if (link.value.trim() === '' && urls.length === 1 && !hasFile()) { link.value = urls[0]; submit(); return; }
          insertText(urls.join('\n'));
          toast('Link colado. Confira e toque em "Continuar".');
          link.focus();
        }).catch(function () { toast('O navegador não deixou ler o que foi copiado. Cole no campo acima.'); link.focus(); });
      });
    }

    // U01: ao voltar para esta aba, confere se o perfil em uso ainda é o da tela, sem apagar nada.
    var dest = document.querySelector('[data-al-dest]');
    var warn = document.querySelector('[data-al-dest-warn]');
    function checkProfile() {
      if (!dest || !warn || document.visibilityState === 'hidden') return;
      fetch('/meu-perfil/em-uso', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) { if (j && j.profile) warn.hidden = String(j.profile) === dest.getAttribute('data-al-dest'); })
        .catch(function () {});
    }
    document.addEventListener('visibilitychange', checkProfile);
    window.addEventListener('pageshow', function (e) { if (e.persisted) checkProfile(); });
    setInterval(checkProfile, 30000);
  }

  /* --------------------------------------------- revisão: roda a busca e atualiza a tela quando termina (U05) */
  var KNOWN = ['pending', 'fetching', 'enriching', 'done', 'partial', 'multiple', 'blocked', 'failed', 'cancelled'];
  function jobOk(j) { return j && j.httpStatus === 200 && KNOWN.indexOf(j.status) !== -1; }
  function initImport() {
    var box = document.querySelector('[data-al-import]');
    if (!box) return;
    var status = box.getAttribute('data-al-import-status');
    var id = box.getAttribute('data-al-import');
    if (status !== 'pending' && status !== 'fetching') return;
    // Evita recarregar em sequência quando o servidor está com problema (uma tentativa automática por job).
    var key = 'al-import-tried-' + id;
    try { if (sessionStorage.getItem(key)) return; sessionStorage.setItem(key, '1'); } catch (e) { /* sem armazenamento */ }
    var run = box.querySelector('[data-al-import-run]');
    if (run) run.hidden = true;
    var form = document.getElementById('desejo-form');
    function failed(msg) {
      if (run) run.hidden = false;
      toast(msg, 'error');
    }
    post('/importar/' + id + '/processar', {}).then(function (j) {
      if (j.httpStatus === 401) { failed('Sua sessão terminou. Entre de novo para continuar; o rascunho está salvo.'); return; }
      if (!jobOk(j)) { failed('Não conseguimos confirmar a busca. Toque em "Buscar agora" ou preencha à mão.'); return; }
      if (j.status === 'pending' || j.status === 'fetching') { failed('A busca ainda não terminou. Toque em "Buscar agora" daqui a pouco.'); return; }
      // A pessoa já começou a editar: só recarrega depois que o que ela digitou foi gravado (o servidor respeita os campos editados).
      var before = form && form.__alSave && form.__alDirty && form.__alDirty() ? form.__alSave() : Promise.resolve(true);
      before.then(function (saved) {
        if (saved) location.reload();
        else toast('A busca terminou. Salve o que você escreveu para ver o resultado.', 'error');
      });
    }).catch(function () { failed('Sem conexão. Tente buscar de novo.'); });
  }

  /* --------------------------------------------- rascunho com autosave, versão e estados honestos (U02, U03) */
  function initAutosave() {
    var form = document.querySelector('form[data-al-autosave]');
    if (!form) return;
    var url = form.getAttribute('data-al-autosave');
    var version = parseInt(form.getAttribute('data-al-version'), 10) || 0;
    var versionField = form.querySelector('[data-al-version-field]');
    var indicator = form.querySelector('[data-al-save]') || document.querySelector('[data-al-save]');
    var timer = null, inflight = null, again = false, blocked = false, dirty = false, submitting = false;
    var NAMES = { manual_price: 'o preço', title: 'o nome', description: 'os detalhes', quantity: 'a quantidade', source_url: 'o link',
      variant_size: 'o tamanho', variant_color: 'a cor', variant_model: 'o modelo', variant_sku: 'o código' };
    function show(state, text, action) {
      if (!indicator) return;
      indicator.className = 'al-save al-save--' + state;
      var s = indicator.querySelector('span');
      if (s) s.textContent = text;
      var old = indicator.querySelector('a, button');
      if (old) old.remove();
      if (action) indicator.appendChild(action);
    }
    function retryButton() {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'al-link'; b.textContent = 'Tentar de novo';
      b.addEventListener('click', function () { save(); });
      return b;
    }
    function clearFieldErrors() {
      form.querySelectorAll('[data-al-autosave-error]').forEach(function (p) {
        var f = document.getElementById(p.getAttribute('data-al-for'));
        if (f) { f.removeAttribute('aria-invalid'); f.removeAttribute('aria-describedby'); }
        p.remove();
      });
    }
    function fieldErrors(errors) {
      clearFieldErrors();
      Object.keys(errors).forEach(function (k) {
        var f = form.querySelector('[name="' + k + '"]');
        if (!f || !f.id) return;
        var p = document.createElement('p');
        p.className = 'al-error'; p.id = 'auto-erro-' + k;
        p.setAttribute('data-al-autosave-error', ''); p.setAttribute('data-al-for', f.id);
        p.textContent = errors[k];
        f.setAttribute('aria-invalid', 'true'); f.setAttribute('aria-describedby', p.id);
        (f.closest('.al-inline-row') || f).insertAdjacentElement('afterend', p);
      });
    }
    function fields() {
      var data = {};
      new FormData(form).forEach(function (v, k) {
        if (k === '_csrf' || k === 'intent' || k === 'groups[]' || k === 'version') return;
        data[k] = v;
      });
      data['groups[]'] = Array.prototype.map.call(form.querySelectorAll('input[name="groups[]"]:checked'), function (c) { return c.value; });
      data.groups_sent = '1';
      if (!form.querySelector('input[name="is_favorite"]:checked')) data.is_favorite = '';
      data.version = String(version);
      // Nome ainda em branco não é erro enquanto a pessoa preenche o resto; só é cobrado ao salvar.
      if (!String(data.title || '').trim()) delete data.title;
      return data;
    }
    // Resolve true só quando a última versão foi aceita inteira pelo servidor.
    function save() {
      if (blocked) return Promise.resolve(false);
      if (inflight) { again = true; return inflight; }
      clearTimeout(timer);
      if (!navigator.onLine) { show('offline', 'Sem conexão. Ainda não foi salvo.', retryButton()); return Promise.resolve(false); }
      show('saving', 'Salvando…');
      var sentDirty = dirty;
      dirty = false;
      inflight = post(url, fields()).then(function (j) {
        if (j.httpStatus === 200 && j.ok === true && typeof j.version === 'number') {
          version = j.version;
          if (versionField) versionField.value = String(version);
          var errs = j.errors || {};
          var keys = Object.keys(errs);
          if (!keys.length) { clearFieldErrors(); if (!dirty) show('saved', 'Rascunho salvo'); return !dirty; }
          fieldErrors(errs);
          var what = keys.map(function (k) { return NAMES[k] || 'um campo'; }).join(' e ');
          show('error', 'Revise ' + what + '. Os outros campos foram salvos.');
          return false;
        }
        dirty = dirty || sentDirty;
        if (j.httpStatus === 401) {
          blocked = true;
          var a = document.createElement('a');
          a.className = 'al-link'; a.textContent = 'Entrar de novo'; a.target = '_blank';
          a.href = '/entrar?volta=' + encodeURIComponent(location.pathname);
          show('error', 'Entre novamente para continuar.', a);
        } else if (j.httpStatus === 409) {
          blocked = true;
          var v = document.createElement('a');
          v.className = 'al-link'; v.textContent = 'Ver a outra versão'; v.target = '_blank'; v.href = location.pathname;
          show('error', 'Há outra versão deste rascunho. O que está aqui não foi salvo.', v);
        } else {
          show('error', 'Não foi possível confirmar o salvamento.', retryButton());
        }
        return false;
      }).catch(function () {
        dirty = true;
        show('offline', 'Não foi possível confirmar o salvamento.', retryButton());
        return false;
      }).then(function (ok) {
        inflight = null;
        if (again) { again = false; return save(); }
        return ok;
      });
      return inflight;
    }
    function changed() {
      dirty = true;
      if (!blocked) show('pending', 'Alterações ainda não salvas');
    }
    form.__alSave = save;
    form.__alDirty = function () { return dirty || !!inflight; };
    form.addEventListener('input', function () { changed(); clearTimeout(timer); timer = setTimeout(save, 1200); });
    form.addEventListener('change', function (e) {
      if (e.target && (e.target.tagName === 'SELECT' || e.target.type === 'checkbox')) { changed(); clearTimeout(timer); timer = setTimeout(save, 300); }
    });
    window.addEventListener('online', function () { if (dirty) save(); });
    window.addEventListener('offline', function () { if (dirty) show('offline', 'Sem conexão. Ainda não foi salvo.'); });
    window.addEventListener('beforeunload', function (e) {
      if (!submitting && (dirty || inflight) && !blocked) { e.preventDefault(); e.returnValue = ''; }
    });
    // Enter num campo de uma linha confirma o campo; publicar para a família é só pelo botão.
    form.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.isComposing && e.target.tagName === 'INPUT' && !/^(checkbox|radio|submit|button|file)$/.test(e.target.type)) { e.preventDefault(); e.target.blur(); }
    });
    form.__alLeave = function () { submitting = true; };
    // Ao enviar, espera a gravação em curso terminar para não mandar uma versão velha.
    form.addEventListener('submit', function (e) {
      clearTimeout(timer);
      if (inflight) {
        e.preventDefault(); e.stopImmediatePropagation();
        var submitter = e.submitter;
        inflight.then(function () { submitting = true; if (form.requestSubmit) form.requestSubmit(submitter); else form.submit(); });
        return;
      }
      submitting = true;
      blocked = true;
    }, true);
  }

  /* --------------------------------------------- fotos, lojas e busca têm formulários próprios que recarregam a tela:
     o que a pessoa já mudou no desejo volta para os campos em vez de sumir. */
  function initKeepEdits() {
    var form = document.getElementById('desejo-form');
    if (!form || !window.sessionStorage) return;
    var isDraft = form.hasAttribute('data-al-autosave');
    var key = 'al-desejo:' + location.pathname;
    var leaving = false;
    var skip = /^(_csrf|version|groups_sent|volta|intent)$/;
    function controls() { return Array.prototype.filter.call(form.elements, function (f) { return f.name && !skip.test(f.name) && f.type !== 'file' && f.type !== 'submit'; }); }
    function idOf(f) { return f.type === 'checkbox' ? f.name + '=' + f.value : f.name; }
    function valOf(f) { return f.type === 'checkbox' ? (f.checked ? '1' : '') : f.value; }
    var initial = {};
    controls().forEach(function (f) { initial[idOf(f)] = valOf(f); });
    function changes() {
      var out = {}, n = 0;
      controls().forEach(function (f) { var k = idOf(f); if (initial[k] !== valOf(f)) { out[k] = valOf(f); n++; } });
      return n ? out : null;
    }
    try {
      var kept = JSON.parse(sessionStorage.getItem(key) || 'null');
      sessionStorage.removeItem(key);
      if (kept && Date.now() - kept.at < 10 * 60000) {
        controls().forEach(function (f) {
          var v = kept.data[idOf(f)];
          if (v === undefined || v === valOf(f)) return;
          if (f.type === 'checkbox') f.checked = v === '1'; else f.value = v;
          f.dispatchEvent(new Event('input', { bubbles: true }));
          f.dispatchEvent(new Event('change', { bubbles: true }));
        });
      }
    } catch (e) { /* sem armazenamento */ }
    function keep() {
      var data = changes();
      try { if (data) sessionStorage.setItem(key, JSON.stringify({ at: Date.now(), data: data })); } catch (e) { /* sem armazenamento */ }
      leaving = true;
      if (form.__alLeave) form.__alLeave();
    }
    document.querySelectorAll('.al-screen__content form[method="post"], main form[method="post"]').forEach(function (side) {
      if (side === form || side.id === 'foto-form') return;
      if (side.closest('dialog')) { side.addEventListener('submit', function () { leaving = true; if (form.__alLeave) form.__alLeave(); }); return; }
      side.addEventListener('submit', function (e) {
        if (isDraft && form.__alDirty && form.__alDirty()) {
          e.preventDefault(); e.stopImmediatePropagation();
          var submitter = e.submitter;
          form.__alSave().then(function (ok) {
            if (!ok) keep(); else { leaving = true; form.__alLeave(); }
            if (side.requestSubmit) side.requestSubmit(submitter || undefined); else side.submit();
          });
          return;
        }
        if (!leaving) { if (isDraft) { leaving = true; } else keep(); }
      }, true);
    });
    form.addEventListener('submit', function () { leaving = true; });
    if (!isDraft) window.addEventListener('beforeunload', function (e) {
      if (!leaving && changes()) { e.preventDefault(); e.returnValue = ''; }
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) leaving = false; });
  }

  /* --------------------------------------------- campo de link: completa o "https://" que faltou */
  function initLinkFields() {
    document.querySelectorAll('input[name="source_url"], input[name="offer_url"]').forEach(function (f) {
      f.addEventListener('blur', function () {
        var v = f.value.trim();
        if (v && !/^[a-z][a-z0-9+.-]*:/i.test(v) && /^[^\s\/@]+\.[a-z]{2,}([\/?].*)?$/i.test(v)) {
          f.value = 'https://' + v;
          f.dispatchEvent(new Event('input', { bubbles: true }));
        }
      });
    });
  }

  /* --------------------------------------------- resumo de quem vai ver, junto do botão de salvar (U02) */
  function initAudience() {
    var form = document.getElementById('desejo-form');
    var box = form && form.querySelector('[data-al-who-summary]');
    if (!box) return;
    var text = box.querySelector('[data-al-who-text]');
    var change = box.querySelector('[data-al-who-change]');
    var primary = form.querySelector('[data-al-primary]');
    var managed = box.getAttribute('data-managed');
    var isDraft = box.getAttribute('data-draft') === '1';
    var current = (box.getAttribute('data-current') || '').split(',').filter(Boolean);
    var boxes = Array.prototype.slice.call(form.querySelectorAll('input[name="groups[]"]'));
    if (!boxes.length) return;
    function nameOf(c) { var s = c.parentElement.querySelector('span'); return s ? s.textContent : ''; }
    function update() {
      var on = boxes.filter(function (c) { return c.checked; });
      var names = on.map(nameOf);
      var label = !names.length ? (managed ? 'Fora dos grupos · só quem organiza ' + managed + ' vê' : 'Só você')
        : names.length === 1 ? names[0] : names.length + ' grupos: ' + names.join(', ');
      if (text) text.textContent = label;
      if (primary && isDraft) {
        var span = primary.querySelector('span');
        var l = names.length ? 'Salvar e compartilhar' : (managed ? 'Salvar na lista de ' + managed : 'Salvar só para mim');
        if (span) span.textContent = l;
      }
      if (change && !isDraft) {
        var ids = on.map(function (c) { return c.value; });
        var added = boxes.filter(function (c) { return c.checked && current.indexOf(c.value) === -1; }).map(nameOf);
        var removed = boxes.filter(function (c) { return !c.checked && current.indexOf(c.value) !== -1; }).map(nameOf);
        var parts = [];
        if (added.length) parts.push('Vai passar a aparecer para ' + added.join(', ') + '.');
        if (removed.length) parts.push('Vai sair de ' + removed.join(', ') + (ids.length ? '.' : ' e da lista da família.'));
        change.textContent = parts.join(' ');
        change.hidden = !parts.length;
      }
    }
    boxes.forEach(function (c) { c.addEventListener('change', update); });
    update();
  }

  /* --------------------------------------------- lote: processa um link por vez, sem supor sucesso (U05) */
  function initBatch() {
    var list = document.querySelector('[data-al-batch]');
    if (!list) return;
    var all = Array.prototype.slice.call(list.querySelectorAll('[data-al-job]'));
    var statusLine = document.querySelector('[data-al-batch-status]');
    var LABEL = {
      pending: 'Na fila', fetching: 'Lendo a página', enriching: 'Completando',
      done: 'Pronto para revisar', partial: 'Faltou parte das informações', multiple: 'Escolha o produto',
      blocked: 'A loja não deixou ler', failed: 'Não conseguimos ler', cancelled: 'Cancelado', unknown: 'Não deu para confirmar'
    };
    function summary(running) {
      var c = { saved: parseInt(list.getAttribute('data-al-saved'), 10) || 0, ready: 0, partial: 0, failed: 0, waiting: 0 };
      all.forEach(function (r) {
        var st = r.getAttribute('data-al-job-status');
        if (st === 'closed') return;
        if (st === 'done') c.ready++;
        else if (st === 'partial' || st === 'multiple') c.partial++;
        else if (st === 'pending' || st === 'fetching' || st === 'enriching') c.waiting++;
        else c.failed++;
      });
      var parts = [];
      if (c.saved) parts.push(c.saved + (c.saved === 1 ? ' salvo' : ' salvos'));
      if (c.ready) parts.push(c.ready + (c.ready === 1 ? ' pronto' : ' prontos'));
      if (c.partial) parts.push(c.partial + (c.partial === 1 ? ' incompleto' : ' incompletos'));
      if (c.failed) parts.push(c.failed + (c.failed === 1 ? ' com problema' : ' com problema'));
      if (c.waiting) parts.push(c.waiting + ' aguardando');
      if (statusLine) statusLine.textContent = (running ? 'Buscando… ' : '') + (parts.length ? parts.join(' · ') + '.' : '') + (running ? ' Pode sair desta tela; os rascunhos ficam salvos.' : (c.failed || c.waiting ? ' Tente de novo cada um ou preencha à mão.' : (c.ready || c.partial ? ' Revise cada um e salve os que quiser.' : ' Tudo revisado.')));
    }
    function setRow(row, st, title) {
      var name = row.querySelector('[data-al-job-title]');
      if (name && title && title !== 'Novo desejo') name.textContent = title;
      var icon = row.querySelector('[data-al-job-icon]');
      var tpl = document.querySelector('[data-al-icons]');
      var shape = tpl && tpl.content.querySelector('[data-for~="' + st + '"]');
      if (icon && shape) icon.innerHTML = shape.innerHTML;
      var go = row.querySelector('a[href*="/editar"]');
      if (go) go.textContent = st === 'failed' || st === 'blocked' || st === 'unknown' ? 'Preencher à mão' : 'Revisar';
      row.setAttribute('data-al-job-status', st);
      var label = row.querySelector('[data-al-job-label]');
      if (label) label.textContent = LABEL[st] || LABEL.unknown;
      var f = row.querySelector('form[data-al-job-retry]');
      if (f) f.hidden = !(st === 'failed' || st === 'blocked' || st === 'unknown' || st === 'pending' || st === 'fetching');
    }
    function process(row, retry) {
      var label = row.querySelector('[data-al-job-label]');
      if (label) label.textContent = 'Lendo a página';
      var path = '/importar/' + row.getAttribute('data-al-job') + '/' + (retry ? 'tentar' : 'processar');
      return post(path, {}).then(function (j) {
        setRow(row, jobOk(j) ? j.status : 'unknown', j.title);
      }).catch(function () { setRow(row, 'unknown'); });
    }
    all.forEach(function (row) {
      var f = row.querySelector('form[data-al-job-retry]');
      if (!f) return;
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        process(row, true).then(function () { summary(false); });
      });
    });
    var queue = all.filter(function (r) { return r.getAttribute('data-al-job-status') === 'pending'; });
    if (!queue.length) { summary(false); return; }
    var failures = 0;
    function next() {
      var row = queue.shift();
      if (!row) { summary(false); return; }
      summary(true);
      process(row, false).then(function () {
        if (row.getAttribute('data-al-job-status') === 'unknown') failures++;
        // Servidor fora do ar: para de insistir sozinho e deixa cada linha com "Tentar de novo".
        if (failures >= 3) { summary(false); return; }
        next();
      });
    }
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
    // Foto no editor: envia sem recarregar a página, então nada do que foi digitado se perde (U04).
    document.querySelectorAll('input[type="file"][data-al-autosubmit]').forEach(function (input) {
      input.addEventListener('change', function () {
        if (!input.files || !input.files.length || !input.form) return; // cancelar o seletor não muda nada
        toast('Enviando foto…');
        shrink(input.files[0]).then(function (f) {
          var problem = photoProblem(f);
          if (problem) { toast(problem, 'error'); input.value = ''; return; }
          var body = new FormData(input.form);
          body.set(input.name, f, f.name);
          send(body);
        });
        function send(body) { fetch(input.form.action, { method: 'POST', credentials: 'same-origin', body: body, headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf } })
          .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { j.httpStatus = r.status; return j; }); })
          .then(function (j) {
            input.value = '';
            if (j.httpStatus !== 200 || !j.ok || !j.media) { toast(j.message || 'Não conseguimos enviar a foto. Tente outra ou continue sem ela.', 'error'); return; }
            var box = document.querySelector('.al-wish-card__media');
            if (box && j.media.main) {
              var img = box.querySelector('img');
              if (!img) {
                var empty = box.querySelector('.al-wish-card__photo-empty');
                img = document.createElement('img');
                img.alt = 'Foto do desejo';
                if (empty) empty.replaceWith(img); else box.insertBefore(img, box.firstChild);
              }
              img.src = '/midia/' + j.media.id;
            }
            var count = document.querySelector('#imagens summary span');
            if (count) count.textContent = '(' + j.media.count + ')';
            toast(j.media.main ? 'Foto adicionada.' : 'Foto adicionada em Fotos.', 'success');
          })
          .catch(function () { input.value = ''; toast('Sem conexão. A foto não foi enviada; o texto continua aqui.', 'error'); }); }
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

  /* --------------------------------------------- coração do dono: grava antes de mostrar (U06) */
  function initFavorites() {
    document.querySelectorAll('form[data-al-fav]').forEach(function (form) {
      var btn = form.querySelector('button');
      var on = form.querySelector('input[name="on"]');
      var busy = false;
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (busy) return; // duplo toque: uma gravação por vez
        busy = true;
        btn.setAttribute('aria-busy', 'true');
        var want = on.value === '1';
        post(form.action, { on: want ? '1' : '' }).then(function (j) {
          if (j.httpStatus !== 200 || !j.ok) throw new Error('fail');
          var saved = !!j.favorite;
          btn.setAttribute('aria-pressed', saved ? 'true' : 'false');
          on.value = saved ? '' : '1';
          toast(saved ? 'Marcado como “quero muito”.' : 'Tirado dos “quero muito”.', 'success');
          // Filtro "Só favoritos": o cartão sai e o foco vai para o resumo.
          if (!saved && /[?&]favoritos=1/.test(location.search)) {
            var li = form.closest('li');
            if (li) li.remove();
            var res = document.querySelector('[data-al-results]');
            if (res) {
              var left = document.querySelectorAll('.al-list > li').length;
              res.textContent = left === 0 ? 'Nenhum favorito agora. Limpe o filtro para ver toda a lista.' : (left === 1 ? '1 desejo encontrado' : left + ' desejos encontrados');
              res.focus();
            }
          } else { btn.focus(); }
        }).catch(function () {
          toast('Não conseguimos salvar. Tente de novo.', 'error');
        }).then(function () { busy = false; btn.removeAttribute('aria-busy'); });
      });
    });
  }

  ready(function () {
    initFavorites();
    initNew();
    initAutosave();
    initInline();
    initAudience();
    initLinkFields();
    initKeepEdits();
    initImport();
    initBatch();
  });
})();
