/**
 * Atelier Userland - Zero-Privilege Sandboxed Iframe VFS Shim (`webapp-vfs-shim.js`)
 *
 * Injected by `system/endpoints/webapp.php` into standalone / external web app HTML entrypoints
 * so sandboxed apps running in an opaque (`null`) origin or a dedicated `external_apps_origin`
 * retain 100% transparent Atelier VFS Open/Save/Drop/Close integration over `postMessage`
 * while preserving strict SOP isolation (ZERO access to parent DOM, cookies, tokens, or E2EE keys).
 */
(function (window) {
  'use strict';

  if (!window || !window.parent || window.parent === window) return;
  if (window.__sgVfsShimInstalled) return;
  window.__sgVfsShimInstalled = true;
  window.__sgVfsBridgeInstalled = true;

  const MAX_TRACKED_BLOBS = 32;
  const initCfg = (window.__ATELIER_VFS_SHIM_CFG__ && typeof window.__ATELIER_VFS_SHIM_CFG__ === 'object')
    ? window.__ATELIER_VFS_SHIM_CFG__
    : {};
  const cfg = {
    enabled: initCfg.enabled !== false,
    hookOpen: initCfg.hookOpen !== false,
    hookSave: initCfg.hookSave !== false
  };

  let reqSeq = 0;
  const pending = new Map();

  function nextRequestId(prefix) {
    reqSeq += 1;
    return `${prefix}_${reqSeq}_${Math.random().toString(36).slice(2, 10)}`;
  }

  function postToParent(payload, transferList) {
    try {
      if (Array.isArray(transferList) && transferList.length > 0) {
        window.parent.postMessage(payload, '*', transferList);
      } else {
        window.parent.postMessage(payload, '*');
      }
      return true;
    } catch (_e) {
      return false;
    }
  }

  function sendRequest(payload, transferList) {
    return new Promise((resolve, reject) => {
      const requestId = payload.requestId || nextRequestId('vfs');
      payload.requestId = requestId;
      pending.set(requestId, { resolve, reject });
      if (!postToParent(payload, transferList)) {
        pending.delete(requestId);
        reject(new Error('Unable to communicate with Atelier host window.'));
      }
    });
  }

  function pickerTypesToAccept(pickerOptions) {
    if (!pickerOptions || !Array.isArray(pickerOptions.types) || pickerOptions.types.length === 0) {
      return '*/*';
    }
    const tokens = [];
    pickerOptions.types.forEach((t) => {
      if (!t || !t.accept || typeof t.accept !== 'object') return;
      Object.entries(t.accept).forEach(([mime, exts]) => {
        if (Array.isArray(exts) && exts.length > 0) {
          exts.forEach((e) => { if (e) tokens.push(String(e)); });
        } else if (mime) {
          tokens.push(String(mime));
        }
      });
    });
    return tokens.length > 0 ? Array.from(new Set(tokens)).join(',') : '*/*';
  }

  function dataUrlToBlob(dataUrl) {
    const parts = String(dataUrl).split(',');
    const header = parts[0] || '';
    const data = parts[1] || '';
    const mimeMatch = header.match(/data:([^;]+)/i);
    const mime = mimeMatch ? mimeMatch[1] : 'application/octet-stream';
    if (/;base64/i.test(header)) {
      const bin = atob(data);
      const bytes = new Uint8Array(bin.length);
      for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
      return new Blob([bytes], { type: mime });
    }
    return new Blob([decodeURIComponent(data)], { type: mime });
  }

  function createVirtualHandle(meta) {
    const fileName = (meta && meta.name) ? String(meta.name) : 'document';
    const handleId = (meta && meta.handleId) ? String(meta.handleId) : '';
    let currentMime = (meta && meta.mime) ? String(meta.mime) : 'application/octet-stream';
    let cachedFile = (meta && meta.buffer instanceof ArrayBuffer)
      ? new File([meta.buffer], fileName, { type: currentMime })
      : null;

    return {
      kind: 'file',
      name: fileName,
      async queryPermission() { return 'granted'; },
      async requestPermission() { return 'granted'; },
      async getFile() {
        if (cachedFile) return cachedFile;
        cachedFile = new File([], fileName, { type: currentMime });
        return cachedFile;
      },
      async createWritable() {
        const chunks = [];
        let closed = false;
        return {
          async write(data) {
            if (closed) throw new Error('Writable stream is closed.');
            if (data instanceof Blob) {
              chunks.push(data);
            } else if (data instanceof ArrayBuffer) {
              chunks.push(new Uint8Array(data.slice(0)));
            } else if (ArrayBuffer.isView(data)) {
              chunks.push(new Uint8Array(data.buffer.slice(data.byteOffset, data.byteOffset + data.byteLength)));
            } else if (typeof data === 'string') {
              chunks.push(new Blob([data], { type: 'text/plain;charset=utf-8' }));
            } else if (data && typeof data === 'object' && data.type === 'write' && data.data !== undefined) {
              await this.write(data.data);
            } else if (data !== null && data !== undefined) {
              chunks.push(new Blob([String(data)]));
            }
          },
          async seek() {},
          async truncate(size) {
            if (size === 0) chunks.length = 0;
          },
          async abort() {
            closed = true;
            chunks.length = 0;
          },
          async close() {
            if (closed) return;
            closed = true;
            const finalBlob = new Blob(chunks, { type: currentMime });
            const buf = await finalBlob.arrayBuffer();
            if (handleId) {
              const res = await sendRequest({
                type: 'webos:vfs-save-direct',
                handleId,
                mime: currentMime,
                data: buf
              }, [buf]);
              if (!res || !res.success) {
                throw new Error((res && res.error) || 'VFS save failed.');
              }
              cachedFile = new File([finalBlob], fileName, { type: currentMime });
            } else {
              const res = await sendRequest({
                type: 'webos:vfs-save',
                filename: fileName,
                mime: currentMime,
                data: buf,
                allowLocalFallback: false
              }, [buf]);
              if (!res || !res.success) {
                throw new Error((res && res.error) || 'VFS save failed.');
              }
              cachedFile = new File([finalBlob], fileName, { type: currentMime });
            }
          }
        };
      }
    };
  }

  // Listen to replies, live VFS config updates, and synthetic file drops from Atelier parent
  window.addEventListener('message', (event) => {
    if (!event || event.source !== window.parent) return;
    const msg = event.data;
    if (!msg || typeof msg !== 'object') return;

    if (msg.type === 'webos:vfs-config') {
      if (typeof msg.enabled === 'boolean') cfg.enabled = msg.enabled;
      if (typeof msg.hookOpen === 'boolean') cfg.hookOpen = msg.hookOpen;
      if (typeof msg.hookSave === 'boolean') cfg.hookSave = msg.hookSave;
      return;
    }

    if (msg.type === 'webos:open-file-bytes' && msg.buffer instanceof ArrayBuffer) {
      try {
        const mime = msg.mime || 'application/octet-stream';
        const fileName = msg.name || 'document';
        const fileObj = new File([msg.buffer], fileName, { type: mime });
        if (typeof window.DataTransfer === 'function' && typeof window.DragEvent === 'function') {
          const dt = new window.DataTransfer();
          dt.items.add(fileObj);
          const target = (window.document && (window.document.querySelector('canvas') || window.document.body || window.document.documentElement)) || null;
          if (target) {
            ['dragenter', 'dragover', 'drop'].forEach((evtType) => {
              const evt = new window.DragEvent(evtType, {
                bubbles: true,
                cancelable: true,
                dataTransfer: dt
              });
              target.dispatchEvent(evt);
            });
          }
        }
      } catch (_e) {}
      return;
    }

    if (msg.type === 'webos:craft-probe') {
      const found = findCraftApi();
      postToParent({
        type: 'webos:craft-ready',
        callId: msg.callId || null,
        found: Boolean(found),
        prefix: found ? found.prefix : '',
        methods: found ? found.methods : {}
      });
      return;
    }

    if (msg.type === 'webos:craft-rpc' && msg.callId) {
      handleCraftRpc(msg);
      return;
    }

    if (msg.requestId && pending.has(msg.requestId)) {
      const entry = pending.get(msg.requestId);
      pending.delete(msg.requestId);
      entry.resolve(msg);
    }
  });

  // 1. Blob URL registry (captures blobs before immediate revokeObjectURL)
  const blobRegistry = new Map();
  if (window.URL && typeof window.URL.createObjectURL === 'function') {
    const origCreateObjectURL = window.URL.createObjectURL.bind(window.URL);
    const origRevokeObjectURL = typeof window.URL.revokeObjectURL === 'function'
      ? window.URL.revokeObjectURL.bind(window.URL)
      : null;

    window.URL.createObjectURL = function (obj) {
      const url = origCreateObjectURL(obj);
      if (obj && (typeof Blob === 'undefined' || obj instanceof Blob)) {
        blobRegistry.set(url, obj);
        if (blobRegistry.size > MAX_TRACKED_BLOBS) {
          const oldest = blobRegistry.keys().next().value;
          blobRegistry.delete(oldest);
        }
      }
      return url;
    };

    if (origRevokeObjectURL) {
      window.URL.revokeObjectURL = function (url) {
        setTimeout(() => blobRegistry.delete(url), 15000);
        return origRevokeObjectURL(url);
      };
    }
  }

  // 2. OPEN HOOK A: Intercept <input type="file">.click()
  if (window.HTMLInputElement && window.HTMLInputElement.prototype && typeof window.HTMLInputElement.prototype.click === 'function') {
    const origInputClick = window.HTMLInputElement.prototype.click;
    window.HTMLInputElement.prototype.click = function () {
      const isFileInput = this && String(this.type || '').toLowerCase() === 'file';
      if (!isFileInput || this.__sgBypassVfsHook || !cfg.enabled || !cfg.hookOpen) {
        return origInputClick.apply(this, arguments);
      }
      const inputEl = this;
      sendRequest({
        type: 'webos:vfs-pick',
        accept: inputEl.accept || '*/*',
        multiple: Boolean(inputEl.multiple),
        allowLocalFallback: true
      }).then((res) => {
        if (!res || res.cancelled) {
          try { inputEl.dispatchEvent(new Event('cancel', { bubbles: false })); } catch (_e) {}
          return;
        }
        if (res.localFallback) {
          inputEl.__sgBypassVfsHook = true;
          try {
            origInputClick.call(inputEl);
          } finally {
            setTimeout(() => { inputEl.__sgBypassVfsHook = false; }, 100);
          }
          return;
        }
        const files = Array.isArray(res.files) ? res.files : [];
        if (files.length === 0) return;
        const dt = new DataTransfer();
        files.forEach((f) => {
          if (f && f.buffer instanceof ArrayBuffer) {
            dt.items.add(new File([f.buffer], f.name || 'file', { type: f.mime || 'application/octet-stream' }));
          }
        });
        try {
          inputEl.files = dt.files;
        } catch (_err) {
          Object.defineProperty(inputEl, 'files', { value: dt.files, configurable: true });
        }
        inputEl.dispatchEvent(new Event('input', { bubbles: true }));
        inputEl.dispatchEvent(new Event('change', { bubbles: true }));
      }).catch(() => {});
    };
  }

  // 3. OPEN HOOK B: Intercept window.showOpenFilePicker() (native iframe Promise -> wasm-bindgen compatible)
  const origShowOpenFilePicker = typeof window.showOpenFilePicker === 'function'
    ? window.showOpenFilePicker.bind(window)
    : null;
  const origNativeInputClick = (window.HTMLInputElement && window.HTMLInputElement.prototype && typeof window.HTMLInputElement.prototype.click === 'function')
    ? window.HTMLInputElement.prototype.click
    : null;
  function pickLocalFilesViaInput(accept, multiple) {
    return new Promise((resolve, reject) => {
      if (!window.document || !origNativeInputClick) {
        reject(new DOMException('Local file picker unavailable', 'NotSupportedError'));
        return;
      }
      const inp = window.document.createElement('input');
      inp.type = 'file';
      inp.accept = accept || '*/*';
      inp.multiple = Boolean(multiple);
      inp.style.display = 'none';
      inp.__sgBypassVfsHook = true;
      const cleanup = () => { try { inp.remove(); } catch (_e) {} };
      inp.addEventListener('change', () => {
        const list = Array.from(inp.files || []);
        cleanup();
        if (list.length === 0) {
          reject(new DOMException('The user aborted a request.', 'AbortError'));
          return;
        }
        resolve(list.map((f) => ({
          kind: 'file',
          name: f.name,
          async queryPermission() { return 'granted'; },
          async requestPermission() { return 'granted'; },
          async getFile() { return f; }
        })));
      }, { once: true });
      inp.addEventListener('cancel', () => {
        cleanup();
        reject(new DOMException('The user aborted a request.', 'AbortError'));
      }, { once: true });
      (window.document.body || window.document.documentElement).appendChild(inp);
      origNativeInputClick.call(inp);
    });
  }
  window.showOpenFilePicker = async function (pickerOpts) {
    if (!cfg.enabled || !cfg.hookOpen) {
      if (origShowOpenFilePicker) {
        try { return await origShowOpenFilePicker(pickerOpts); } catch (_e) {}
      }
      return pickLocalFilesViaInput(pickerTypesToAccept(pickerOpts), Boolean(pickerOpts && pickerOpts.multiple));
    }
    const accept = pickerTypesToAccept(pickerOpts);
    const multiple = Boolean(pickerOpts && pickerOpts.multiple);
    const res = await sendRequest({
      type: 'webos:vfs-pick',
      accept,
      multiple,
      allowLocalFallback: true
    });
    if (!res || res.cancelled) {
      throw new DOMException('The user aborted a request.', 'AbortError');
    }
    if (res.localFallback) {
      if (origShowOpenFilePicker) {
        try { return await origShowOpenFilePicker(pickerOpts); } catch (_e) {}
      }
      return pickLocalFilesViaInput(accept, multiple);
    }
    const files = Array.isArray(res.files) ? res.files : [];
    return files.map((f) => createVirtualHandle(f));
  };

  // 4. SAVE HOOK A: Intercept window.showSaveFilePicker()
  const origShowSaveFilePicker = typeof window.showSaveFilePicker === 'function'
    ? window.showSaveFilePicker.bind(window)
    : null;
  window.showSaveFilePicker = async function (pickerOpts) {
    if (!cfg.enabled || !cfg.hookSave) {
      if (origShowSaveFilePicker) return origShowSaveFilePicker(pickerOpts);
      throw new DOMException('Save picker unavailable', 'NotSupportedError');
    }
    const res = await sendRequest({
      type: 'webos:vfs-pick-save',
      suggestedName: (pickerOpts && pickerOpts.suggestedName) || 'export.bin',
      accept: pickerTypesToAccept(pickerOpts),
      allowLocalFallback: Boolean(origShowSaveFilePicker)
    });
    if (!res || res.cancelled) {
      throw new DOMException('The user aborted a request.', 'AbortError');
    }
    if (res.localFallback && origShowSaveFilePicker) {
      return origShowSaveFilePicker(pickerOpts);
    }
    if (!res.handleId) {
      throw new DOMException('Save destination unavailable.', 'AbortError');
    }
    return createVirtualHandle({
      name: res.filename || ((pickerOpts && pickerOpts.suggestedName) || 'export.bin'),
      handleId: res.handleId,
      mime: 'application/octet-stream',
      buffer: null
    });
  };

  // 5. SAVE HOOK B: Intercept <a download href="blob:...|data:...">
  if (window.HTMLAnchorElement && window.HTMLAnchorElement.prototype && typeof window.HTMLAnchorElement.prototype.click === 'function') {
    const origAnchorClick = window.HTMLAnchorElement.prototype.click;
    window.HTMLAnchorElement.prototype.click = function () {
      const href = String(this.getAttribute ? (this.getAttribute('href') || '') : (this.href || ''));
      const isDownload = this && typeof this.hasAttribute === 'function' && this.hasAttribute('download');
      const isExportUrl = href.startsWith('blob:') || href.startsWith('data:');
      if (!isDownload || !isExportUrl || this.__sgBypassVfsHook || !cfg.enabled || !cfg.hookSave) {
        return origAnchorClick.apply(this, arguments);
      }

      const anchorEl = this;
      const suggestedName = anchorEl.getAttribute('download') || 'export.bin';
      let blobPromise;
      if (href.startsWith('blob:') && blobRegistry.has(href)) {
        blobPromise = Promise.resolve(blobRegistry.get(href));
      } else if (href.startsWith('data:')) {
        blobPromise = Promise.resolve(dataUrlToBlob(href));
      } else {
        blobPromise = window.fetch(href).then((r) => r.blob());
      }

      blobPromise.then(async (capturedBlob) => {
        const buf = await capturedBlob.arrayBuffer();
        const res = await sendRequest({
          type: 'webos:vfs-save',
          filename: suggestedName,
          mime: capturedBlob.type || 'application/octet-stream',
          data: buf,
          allowLocalFallback: true
        }, [buf]);

        if (res && res.localFallback) {
          const tempUrl = window.URL.createObjectURL(capturedBlob);
          const dl = window.document.createElement('a');
          dl.href = tempUrl;
          dl.download = suggestedName;
          dl.__sgBypassVfsHook = true;
          window.document.body.appendChild(dl);
          try {
            origAnchorClick.call(dl);
          } finally {
            dl.remove();
            setTimeout(() => { try { window.URL.revokeObjectURL(tempUrl); } catch (_e) {} }, 5000);
          }
        }
      }).catch(() => {
        anchorEl.__sgBypassVfsHook = true;
        try { origAnchorClick.call(anchorEl); } finally { anchorEl.__sgBypassVfsHook = false; }
      });
    };
  }

  // 6. Capture-phase DOM click hook for visible <input type="file"> & <a download>
  if (window.document && typeof window.document.addEventListener === 'function') {
    window.document.addEventListener('click', (evt) => {
      if (!cfg.enabled || !evt || !evt.target) return;
      const target = evt.target;
      if (cfg.hookOpen && target.tagName === 'INPUT' && String(target.type || '').toLowerCase() === 'file' && !target.__sgBypassVfsHook) {
        evt.preventDefault();
        evt.stopImmediatePropagation();
        target.click();
        return;
      }
      const anchor = typeof target.closest === 'function' ? target.closest('a[download]') : null;
      if (cfg.hookSave && anchor && !anchor.__sgBypassVfsHook) {
        const href = String(anchor.getAttribute('href') || '');
        if (href.startsWith('blob:') || href.startsWith('data:')) {
          evt.preventDefault();
          evt.stopImmediatePropagation();
          anchor.click();
        }
      }
    }, true);
  }

  // 7. Intercept window.close() inside sandboxed iframe -> notify Atelier host
  try {
    const origClose = typeof window.close === 'function' ? window.close.bind(window) : null;
    window.close = function () {
      if (postToParent({ type: 'webos:close' })) return;
      if (origClose) {
        try { origClose(); } catch (_e) {}
      }
    };
  } catch (_e) {}

  // 9. Zero-privilege Craft Agent RPC bridge (`craft-web-api` over postMessage for opaque/cross-origin sandboxes)
  function isCraftHandle(obj) {
    return Boolean(obj && typeof obj === 'object' && typeof obj.commands === 'function' && typeof obj.execute === 'function');
  }

  function describeCraftMethods(api) {
    return {
      commands: typeof api.commands === 'function',
      execute: typeof api.execute === 'function',
      docInspect: typeof api.docInspect === 'function',
      uiInspect: typeof api.uiInspect === 'function',
      screenshot: typeof api.screenshot === 'function',
      request: typeof api.request === 'function'
    };
  }

  function findCraftApi() {
    const candidates = [];
    if (initCfg.craftPrefix) candidates.push(String(initCfg.craftPrefix));
    if (initCfg.appId) {
      candidates.push(String(initCfg.appId));
      candidates.push(String(initCfg.appId).replace(/[^a-z0-9]/gi, '').toLowerCase());
    }
    for (let i = 0; i < candidates.length; i++) {
      const key = candidates[i];
      if (!key) continue;
      try {
        if (isCraftHandle(window[key])) {
          return { prefix: key, api: window[key], methods: describeCraftMethods(window[key]) };
        }
      } catch (_e) {}
    }
    try {
      const keys = Object.keys(window);
      for (let i = 0; i < keys.length; i++) {
        const key = keys[i];
        if (!/craft/i.test(key)) continue;
        try {
          if (isCraftHandle(window[key])) {
            return { prefix: key, api: window[key], methods: describeCraftMethods(window[key]) };
          }
        } catch (_e) {}
      }
    } catch (_e) {}
    return null;
  }

  function findBackstageCloseBtn() {
    if (!window.document || typeof window.document.querySelectorAll !== 'function') return null;
    try {
      const direct = window.document.querySelector('[data-backstage-close], [data-action="close-backstage"], .backstage-back, .backstage-close');
      if (direct && typeof direct.click === 'function') return direct;
      const buttons = window.document.querySelectorAll('button, [role="button"]');
      for (let i = 0; i < buttons.length; i++) {
        const btn = buttons[i];
        if (!btn || typeof btn.click !== 'function') continue;
        const style = typeof window.getComputedStyle === 'function' ? window.getComputedStyle(btn) : null;
        if (style && (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0')) continue;
        const txt = String(btn.textContent || '').replace(/\s+/g, ' ').trim();
        if (txt && /^[\s<←‹\u2039\u2190]*((?:revenir|retour)\s+[àa]|back\s+to)(?=\s|$)/i.test(txt)) {
          return btn;
        }
      }
    } catch (_e) {}
    return null;
  }

  async function handleCraftRpc(msg) {
    const callId = String(msg.callId || '');
    const method = String(msg.method || '');
    const args = (msg.args && typeof msg.args === 'object') ? msg.args : {};
    try {
      if (method === 'domAction') {
        const act = String(args.action || '');
        if (act === 'hasBackstageClose') {
          postToParent({ type: 'webos:craft-rpc-result', callId, ok: true, result: Boolean(findBackstageCloseBtn()) });
          return;
        }
        if (act === 'clickBackstageClose') {
          const btn = findBackstageCloseBtn();
          if (btn) {
            btn.click();
            postToParent({ type: 'webos:craft-rpc-result', callId, ok: true, result: true });
          } else {
            postToParent({ type: 'webos:craft-rpc-result', callId, ok: true, result: false });
          }
          return;
        }
        if (act === 'dispatchEscape') {
          const doc = window.document;
          const canvas = doc && typeof doc.querySelector === 'function' ? doc.querySelector('canvas') : null;
          if (typeof window.KeyboardEvent === 'function') {
            const mkEsc = (t) => new window.KeyboardEvent(t, { key: 'Escape', code: 'Escape', keyCode: 27, which: 27, bubbles: true, cancelable: true });
            if (typeof window.focus === 'function') window.focus();
            if (canvas && typeof canvas.focus === 'function') canvas.focus();
            [window, doc, canvas].filter(Boolean).forEach((el) => {
              if (typeof el.dispatchEvent === 'function') {
                el.dispatchEvent(mkEsc('keydown'));
                el.dispatchEvent(mkEsc('keyup'));
              }
            });
          }
          postToParent({ type: 'webos:craft-rpc-result', callId, ok: true, result: true });
          return;
        }
        if (act === 'repaintCanvas') {
          const doc = window.document;
          const canvas = doc && typeof doc.querySelector === 'function' ? doc.querySelector('canvas') : null;
          if (canvas && typeof canvas.dispatchEvent === 'function') {
            if (typeof window.PointerEvent === 'function') {
              canvas.dispatchEvent(new window.PointerEvent('pointermove', { clientX: 20, clientY: 20, bubbles: true }));
            } else if (typeof window.MouseEvent === 'function') {
              canvas.dispatchEvent(new window.MouseEvent('mousemove', { clientX: 20, clientY: 20, bubbles: true }));
            }
          }
          if (typeof window.Event === 'function' && typeof window.dispatchEvent === 'function') {
            window.dispatchEvent(new window.Event('resize'));
          }
          postToParent({ type: 'webos:craft-rpc-result', callId, ok: true, result: true });
          return;
        }
        postToParent({ type: 'webos:craft-rpc-result', callId, ok: false, error: `Unknown domAction '${act}'.` });
        return;
      }

      const found = findCraftApi();
      if (!found || !found.api) {
        postToParent({ type: 'webos:craft-rpc-result', callId, ok: false, error: 'Craft API not yet available in iframe.' });
        return;
      }
      const api = found.api;
      let res;
      if (method === 'commands') {
        res = await api.commands();
      } else if (method === 'execute') {
        res = await api.execute(String(args.cmd || ''), args.params || {});
      } else if (method === 'docInspect') {
        if (typeof api.docInspect !== 'function') throw new Error('docInspect() not supported.');
        res = await api.docInspect(args.params || {});
      } else if (method === 'uiInspect') {
        if (typeof api.uiInspect !== 'function') throw new Error('uiInspect() not supported.');
        res = await api.uiInspect(args.params || {});
      } else if (method === 'request') {
        if (typeof api.request !== 'function') throw new Error('request() not supported.');
        res = await api.request(String(args.rpcMethod || ''), args.params || {});
      } else if (method === 'screenshot') {
        if (typeof api.screenshot === 'function') {
          try { res = await api.screenshot(args.params || {}); } catch (_e) { res = null; }
        }
        if (!res && window.document && typeof window.document.querySelector === 'function') {
          const canvas = window.document.querySelector('canvas');
          if (canvas && typeof canvas.toDataURL === 'function' && canvas.width > 0 && canvas.height > 0) {
            res = canvas.toDataURL('image/png');
          }
        }
      } else {
        throw new Error(`Unsupported Craft RPC method '${method}'.`);
      }
      postToParent({ type: 'webos:craft-rpc-result', callId, ok: true, result: res });
    } catch (err) {
      postToParent({
        type: 'webos:craft-rpc-result',
        callId,
        ok: false,
        error: (err && err.message) ? err.message : String(err || 'Craft RPC failed.')
      });
    }
  }

  let craftAnnounced = false;
  function tryAnnounceCraftReady() {
    if (craftAnnounced) return true;
    const found = findCraftApi();
    if (!found) return false;
    craftAnnounced = true;
    postToParent({
      type: 'webos:craft-ready',
      found: true,
      prefix: found.prefix,
      methods: found.methods
    });
    return true;
  }

  // 8b. Track beforeunload listeners inside sandboxed iframe & mirror dirty state to Atelier host
  try {
    if (typeof window.addEventListener === 'function' && typeof window.removeEventListener === 'function') {
      const origWinAdd = window.addEventListener.bind(window);
      const origWinRemove = window.removeEventListener.bind(window);
      const trackedBeforeUnload = new Set();
      let lastReportedDirty = false;
      const syncDirtyToParent = () => {
        const isDirty = trackedBeforeUnload.size > 0 || typeof window.onbeforeunload === 'function';
        if (isDirty !== lastReportedDirty) {
          lastReportedDirty = isDirty;
          postToParent({ type: 'webos:dirty', dirty: isDirty });
        }
      };
      window.addEventListener = function (type, listener, options) {
        if (String(type).toLowerCase() === 'beforeunload' && listener) {
          trackedBeforeUnload.add(listener);
          syncDirtyToParent();
        }
        return origWinAdd(type, listener, options);
      };
      window.removeEventListener = function (type, listener, options) {
        if (String(type).toLowerCase() === 'beforeunload' && listener) {
          trackedBeforeUnload.delete(listener);
          syncDirtyToParent();
        }
        return origWinRemove(type, listener, options);
      };
    }
  } catch (_e) {}

  // 8. Forward WASM boot lifecycle & runtime errors to Atelier boot overlay
  try {
    window.addEventListener('TrunkApplicationStarted', () => {
      postToParent({ type: 'webos:boot-ready' });
      if (!tryAnnounceCraftReady()) {
        let tries = 0;
        const t = setInterval(() => {
          tries += 1;
          if (tryAnnounceCraftReady() || tries >= 40) clearInterval(t);
        }, 250);
      }
    });
    if (!tryAnnounceCraftReady() && typeof setInterval === 'function') {
      let pollTicks = 0;
      const pollTimer = setInterval(() => {
        pollTicks += 1;
        if (tryAnnounceCraftReady() || pollTicks >= 120) clearInterval(pollTimer);
      }, 250);
    }
    window.addEventListener('error', (evt) => {
      const msg = (evt && (evt.message || (evt.error && evt.error.message))) || 'Runtime error';
      postToParent({ type: 'webos:boot-error', message: String(msg) });
    });
    window.addEventListener('unhandledrejection', (evt) => {
      const reason = evt && evt.reason;
      const msg = (reason && reason.message) ? reason.message : String(reason || '');
      if (/webgpu|webgl|wasm|fetch|network|memory|abort|failed/i.test(msg)) {
        postToParent({ type: 'webos:boot-error', message: msg });
      }
    });
  } catch (_e) {}
})(typeof window !== 'undefined' ? window : globalThis);
