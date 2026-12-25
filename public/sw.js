/* A Lista — service worker. Guarda só a estrutura pública (estilos, scripts, fontes, ícones e a página
   sem conexão). Páginas e dados da pessoa nunca ficam no cache. Push: conteúdo genérico, destino interno. */
'use strict';
var VERSION = 'alista-v11';
var PRECACHE = [
  '/offline.html',
  '/alista/tokens.css', '/alista/alista.css', '/alista/alista.js',
  '/app.css', '/app.js', '/desejos.js',
  '/alista/fonts/inter-latin-opsz-normal.woff2',
  '/alista/assets/favicon.svg', '/alista/assets/logo_horizontal_cor.svg', '/alista/assets/app_arredondado_192px.png'
];
var STATIC = /^\/(alista\/|app\.css$|app\.js$|desejos\.js$|offline\.html$|entrar\.js$)/;

self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(VERSION).then(function (c) { return c.addAll(PRECACHE); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== VERSION; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (req.mode === 'navigate') {
    // Sempre da rede; sem conexão, a página explicativa.
    event.respondWith(fetch(req).catch(function () { return caches.match('/offline.html'); }));
    return;
  }
  if (STATIC.test(url.pathname) && /^\?v=[0-9a-f]{8}$/.test(url.search)) {
    // Com versão no endereço o arquivo nunca muda: cache primeiro. Versão nova é outro endereço, busca na rede e troca a antiga.
    event.respondWith(caches.open(VERSION).then(function (cache) {
      return cache.match(req).then(function (hit) {
        return hit || fetch(req).then(function (res) {
          if (res.ok && res.type === 'basic') {
            var copy = res.clone();
            cache.keys().then(function (keys) {
              return Promise.all(keys.filter(function (k) {
                var u = new URL(k.url);
                return u.pathname === url.pathname && u.search !== '' && u.search !== url.search;
              }).map(function (k) { return cache.delete(k); }));
            }).then(function () { return cache.put(req, copy); });
          }
          return res;
        }).catch(function () {
          return cache.match(req, { ignoreSearch: true }).then(function (old) { return old || Response.error(); });
        });
      });
    }));
    return;
  }
  if (STATIC.test(url.pathname) && url.search === '') {
    event.respondWith(caches.open(VERSION).then(function (cache) {
      return cache.match(req).then(function (hit) {
        var net = fetch(req).then(function (res) {
          if (res.ok && res.type === 'basic') cache.put(req, res.clone());
          return res;
        }).catch(function () { return hit; });
        return hit || net;
      });
    }));
  }
});

self.addEventListener('push', function (event) {
  var data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
  var url = typeof data.url === 'string' && data.url.charAt(0) === '/' && data.url.charAt(1) !== '/' ? data.url : '/avisos';
  event.waitUntil(self.registration.showNotification(data.title || 'A Lista', {
    body: data.body || 'Você tem um aviso em A Lista.',
    icon: '/alista/assets/app_arredondado_192px.png',
    badge: '/alista/assets/favicon_48px.png',
    tag: data.tag || 'alista',
    lang: 'pt-BR',
    data: { url: url }
  }));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = (event.notification.data && event.notification.data.url) || '/avisos';
  // Abrir só leva ao aviso (que exige entrar); nunca reserva, compra ou altera nada.
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (var i = 0; i < list.length; i++) {
      if ('focus' in list[i] && 'navigate' in list[i]) return list[i].navigate(url).then(function (c) { return c && c.focus(); }).catch(function () { return self.clients.openWindow(url); });
    }
    return self.clients.openWindow(url);
  }));
});
