/*
 * Lets the attendance page open without internet.
 * - assets (CSS, JS, fonts, logos) are kept on the phone; their address changes when they change
 * - pages always come from the internet; without it the stored attendance page opens
 * Only modules/attendance/offline.php is stored, and it is removed at sign-out (see app.js).
 */
var ASSETS = 'gitaloy-assets';
var PRIVATE = 'gitaloy-private';
var base = self.location.pathname.replace(/\/sw\.js$/, '');
var offlinePage = base + '/modules/attendance/offline.php';

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });

/* Keeps one version of each file: the new one replaces the old. */
function keep(request, response) {
    return caches.open(ASSETS).then(function (cache) {
        return cache.delete(request, { ignoreSearch: true }).then(function () { return cache.put(request, response); });
    });
}
function storeOfflinePage() {
    return fetch(offlinePage, { credentials: 'same-origin', cache: 'no-store' }).then(function (response) {
        // A redirect means signed out or not allowed: nothing to store.
        if (response.ok && !response.redirected) {
            return caches.open(PRIVATE).then(function (cache) { return cache.put(offlinePage, response); });
        }
    });
}

self.addEventListener('message', function (event) {
    if (!event.data || event.data.type !== 'prepare') return;
    var files = (event.data.files || []).map(function (url) {
        return caches.match(url).then(function (found) {
            return found || fetch(url).then(function (response) { if (response.ok) return keep(url, response); });
        });
    });
    event.waitUntil(Promise.all(files.concat(storeOfflinePage())).catch(function () { /* tried again on the next page */ }));
});

self.addEventListener('fetch', function (event) {
    var request = event.request, url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.pathname.indexOf(base + '/assets/') === 0) {
        event.respondWith(caches.match(request).then(function (found) {
            return found || fetch(request).then(function (response) {
                if (response.ok && response.status === 200) event.waitUntil(keep(request, response.clone()));
                return response;
            });
        }));
        return;
    }
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(function () {
            return caches.match(offlinePage).then(function (page) {
                return page || new Response('<!DOCTYPE html><html lang="bn"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Gitaloy</title>'
                    + '<body style="font-family:sans-serif;max-width:32rem;margin:15vh auto;padding:0 1.5rem;line-height:1.7;color:#064e3b"><h1>ইন্টারনেট নেই</h1><p>ইন্টারনেট এলে আবার চেষ্টা করুন।</p><p>No internet. Please try again later.</p></body></html>',
                    { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
            });
        }));
    }
});
