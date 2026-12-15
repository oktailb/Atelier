<?php
/**
 * Atelier by GallusTech - Isolated Client JS Sandbox Web Worker (SEC-2026-H16)
 *
 * Served with strict browser-enforced CSP (`connect-src 'none'`, `script-src 'unsafe-eval'` only,
 * `worker-src 'none'`, `child-src 'none'`) inside a Dedicated WorkerGlobalScope where:
 *   - `window` and `document` do NOT exist (zero DOM, zero `<a>`/`<form>`/`<img>` exfiltration)
 *   - `self.location` is a read-only `WorkerLocation` (navigation exfiltration is impossible)
 *   - `fetch`, `XMLHttpRequest`, `WebSocket`, `EventSource`, `importScripts`, `Worker`,
 *     `indexedDB`, `caches`, `BroadcastChannel` and `navigator.sendBeacon` are blocked by CSP
 *     AND stripped/frozen from `self` + prototypes before evaluating pure JS expressions.
 */

header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-eval'; connect-src 'none'; worker-src 'none'; child-src 'none';");
?>
'use strict';

(function () {
  var _post = self.postMessage.bind(self);

  function stripProps(target, keys) {
    if (!target) return;
    for (var i = 0; i < keys.length; i++) {
      var k = keys[i];
      try {
        Object.defineProperty(target, k, {
          value: undefined,
          writable: false,
          configurable: false
        });
      } catch (e) {
        try { delete target[k]; } catch (e2) {}
      }
    }
  }

  var globalBlocklist = [
    'fetch', 'XMLHttpRequest', 'WebSocket', 'EventSource',
    'Worker', 'SharedWorker', 'importScripts',
    'indexedDB', 'caches', 'BroadcastChannel', 'MessageChannel',
    'openDatabase', 'FileReaderSync', 'FileSystemSyncAccessHandle',
    'webkitRequestFileSystemSync', 'webkitResolveLocalFileSystemSyncURL'
  ];
  stripProps(self, globalBlocklist);
  try {
    var proto = Object.getPrototypeOf(self);
    while (proto && proto !== Object.prototype) {
      stripProps(proto, globalBlocklist);
      proto = Object.getPrototypeOf(proto);
    }
  } catch (e) {}

  try {
    if (typeof navigator !== 'undefined' && navigator) {
      var navBlocklist = ['sendBeacon', 'storage', 'locks', 'serviceWorker', 'credentials', 'clipboard', 'usb', 'bluetooth', 'gpu'];
      stripProps(navigator, navBlocklist);
      var navProto = Object.getPrototypeOf(navigator);
      if (navProto && navProto !== Object.prototype) {
        stripProps(navProto, navBlocklist);
      }
    }
  } catch (e) {}

  self.addEventListener('message', function (ev) {
    var msg = ev && ev.data;
    if (!msg || typeof msg.callId !== 'string' || typeof msg.code !== 'string') return;
    var code = msg.code.trim();
    if (!code || code.length > 8000) {
      _post({ callId: msg.callId, success: false, error: 'Sandbox code must be between 1 and 8000 characters.' });
      return;
    }
    try {
      var fn = new Function(
        'data',
        'self', 'globalThis', 'fetch', 'XMLHttpRequest', 'WebSocket',
        'EventSource', 'importScripts', 'Worker', 'SharedWorker',
        'indexedDB', 'caches', 'BroadcastChannel', 'navigator', 'location',
        '"use strict";\n' + code
      );
      var out = fn.call(null, msg.data);
      var serialized = JSON.stringify(out);
      if (serialized && serialized.length > 20000) {
        _post({ callId: msg.callId, success: true, result: serialized.slice(0, 20000), truncated: true });
      } else {
        _post({ callId: msg.callId, success: true, result: out, truncated: false });
      }
    } catch (err) {
      _post({
        callId: msg.callId,
        success: false,
        error: err && err.message ? String(err.message) : String(err)
      });
    }
  });

  _post({ ready: true });
})();
