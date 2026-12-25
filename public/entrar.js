/* Entrada: prova de navegador contra robôs (App\Services\BotGuard). Roda sozinha enquanto a pessoa digita o e-mail.
   Fica fora do cache do service worker de propósito: precisa combinar com o servidor. Sem ela, o servidor pede uma soma. */
(function () {
  'use strict';
  var form = document.querySelector('form[data-al-guard]');
  if (!form || !window.crypto || !crypto.subtle || !window.TextEncoder) return;
  var token = form.elements.selo.value;
  var bits = parseInt(form.getAttribute('data-al-guard'), 10);
  var enc = new TextEncoder();
  var BATCH = 64;

  function attempt(n) {
    return crypto.subtle.digest('SHA-256', enc.encode(token + ':' + n)).then(function (buf) {
      return (new DataView(buf).getUint32(0) >>> (32 - bits)) === 0 ? n : -1;
    });
  }
  function search(from) {
    var jobs = [];
    for (var i = 0; i < BATCH; i++) jobs.push(attempt(from + i));
    return Promise.all(jobs).then(function (found) {
      var hit = found.filter(function (n) { return n >= 0; })[0];
      return hit === undefined ? search(from + BATCH) : hit;
    });
  }

  var done = false;
  // Preenchimento automático pode enviar em menos de 2 s; segura o envio em vez de incomodar a pessoa.
  var minimum = new Promise(function (ok) { setTimeout(ok, 2500); });
  var ready = Promise.all([search(0).then(function (n) { form.elements.prova.value = String(n); }), minimum])
    .then(function () { done = true; }, function () { done = true; });

  form.addEventListener('submit', function (ev) {
    if (done) return;
    ev.preventDefault();
    var sent = false;
    var go = function () { if (!sent) { sent = true; done = true; form.submit(); } };
    ready.then(go);
    setTimeout(go, 10000);
  });
})();
