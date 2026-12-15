/**
 * Atelier by GallusTech - Standalone Client Delivery Gallery Controller (Phase D + Zero-Knowledge E2EE #k=)
 * Layouts: Mosaic / Polaroid / Cinema + Dynamic Watermarked Previews (Standard) +
 * Pure Client-Side Zero-Knowledge E2EE Decryption via `#k=` URL fragment (Photos, Videos, Audio, PDF, Docs + ZK ZIP) +
 * Client Proofing (Favorites, Ratings, Timestamped Comments, Selection Submit).
 */
(function (window, document) {
  'use strict';

  function esc(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function safeUrl(u) {
    return (typeof u === 'string' && /^https?:\/\//i.test(u.trim())) ? u.trim() : '';
  }

  function formatBytes(n) {
    const b = Number(n) || 0;
    if (b >= 1024 * 1024 * 1024) return (b / (1024 * 1024 * 1024)).toFixed(1) + ' GB';
    if (b >= 1024 * 1024) return (b / (1024 * 1024)).toFixed(1) + ' MB';
    if (b >= 1024) return Math.round(b / 1024) + ' KB';
    return b + ' B';
  }

  function classifyCategoryFromName(name, mime = '') {
    const m = String(mime || '').toLowerCase();
    if (m.startsWith('image/')) return 'image';
    if (m.startsWith('video/')) return 'video';
    if (m.startsWith('audio/')) return 'audio';
    if (m === 'application/pdf') return 'pdf';
    if (m.startsWith('text/')) return 'text';
    const ext = String(name || '').split('.').pop().toLowerCase();
    if (['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif', 'svg'].includes(ext)) return 'image';
    if (['mp4', 'webm', 'mov', 'm4v', 'ogv', 'mkv'].includes(ext)) return 'video';
    if (['mp3', 'wav', 'flac', 'ogg', 'm4a', 'aac', 'opus'].includes(ext)) return 'audio';
    if (ext === 'pdf') return 'pdf';
    if (['txt', 'md', 'markdown', 'json', 'csv', 'xml', 'log', 'yaml', 'yml', 'ini', 'toml'].includes(ext)) return 'text';
    return 'document';
  }

  function docIconForCategory(cat) {
    if (cat === 'audio') return '🎵';
    if (cat === 'pdf') return '📄';
    if (cat === 'text') return '📝';
    if (cat === 'video') return '🎬';
    if (cat === 'image') return '🖼️';
    return '📎';
  }

  function extractHashKey() {
    const rawHash = String(window.location.hash || '');
    const m = rawHash.match(/(?:^#|&)k=([A-Za-z0-9_-]{32,128})/);
    const key = m ? m[1] : '';
    // Security (SEC-2026-M09): Strip `#k=` from browser URL bar & history immediately after extraction
    if (key && window.history && typeof window.history.replaceState === 'function') {
      try {
        const cleanPath = String(window.location.pathname || '') + String(window.location.search || '');
        const remaining = rawHash
          .replace(/^#/, '')
          .split('&')
          .filter((part) => part !== '' && !/^k=/.test(part))
          .join('&');
        window.history.replaceState(null, '', remaining ? `${cleanPath}#${remaining}` : cleanPath);
      } catch (_) {}
    }
    return key;
  }

  /**
   * Sanitizes a MIME type for safe same-origin Blob creation (SEC-2026-M09):
   * trims whitespace, strips parameters (`;...`), and downgrades any active or non-whitelisted type.
   */
  function sanitizeDeliveryBlobMime(rawMime) {
    if (window.AtelierE2ee && typeof window.AtelierE2ee.sanitizeBlobMime === 'function') {
      return window.AtelierE2ee.sanitizeBlobMime(rawMime);
    }
    const base = String(rawMime || '').trim().toLowerCase().split(';')[0].trim();
    if (!base || !/^[a-z0-9][a-z0-9.+-]*\/[a-z0-9][a-z0-9.+-]*$/.test(base)) {
      return 'application/octet-stream';
    }
    if (/(?:html|xhtml|xml|svg|javascript|ecmascript|vbscript|hta|mhtml|rfc822|related|shockwave)/i.test(base)) {
      return 'application/octet-stream';
    }
    if (/^(?:image\/(?:jpeg|jpg|png|gif|webp|avif|bmp|x-icon|vnd\.microsoft\.icon|heic|heif|tiff)|video\/(?:mp4|webm|ogg|quicktime|x-matroska|x-msvideo)|audio\/(?:mpeg|mp3|wav|x-wav|ogg|opus|flac|aac|mp4|webm)|application\/pdf|text\/(?:plain|csv|markdown))$/.test(base)) {
      return base;
    }
    return 'application/octet-stream';
  }

  /**
   * Sanitizes a ZIP entry path against client-side Zip Slip (SEC-2026-M09):
   * rejects `..`, `.`, leading `/` or `\`, drive letters (`C:`), dotfiles, and control chars.
   */
  function sanitizeZipEntryName(rawName) {
    let cleaned = String(rawName || '')
      .replace(/[\x00-\x1f\x7f]/g, '')
      .replace(/\\/g, '/')
      .replace(/^[a-zA-Z]:/, '')
      .replace(/^\/+/, '');
    const safeSegments = cleaned
      .split('/')
      .map((seg) => seg.trim())
      .filter((seg) => seg !== '' && seg !== '.' && seg !== '..' && !seg.startsWith('.'))
      .map((seg) => seg.replace(/[:*?"<>|]/g, '_'));
    if (safeSegments.length === 0) {
      return 'file.bin';
    }
    return safeSegments.join('/');
  }

  function fromBase64Bytes(b64) {
    const bin = atob(String(b64 || ''));
    const out = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out;
  }

  // Pure JS PKZIP (STORE + CRC-32) builder for 100% client-side Zero-Knowledge ZIP downloads
  const CRC32_TABLE = (() => {
    const tbl = new Uint32Array(256);
    for (let i = 0; i < 256; i++) {
      let c = i;
      for (let j = 0; j < 8; j++) {
        c = (c & 1) ? (0xedb88320 ^ (c >>> 1)) : (c >>> 1);
      }
      tbl[i] = c >>> 0;
    }
    return tbl;
  })();

  function crc32(bytes) {
    let c = 0xffffffff;
    for (let i = 0; i < bytes.length; i++) {
      c = CRC32_TABLE[(c ^ bytes[i]) & 0xff] ^ (c >>> 8);
    }
    return (c ^ 0xffffffff) >>> 0;
  }

  function buildStoreZip(entries) {
    const enc = new TextEncoder();
    const localParts = [];
    const centralParts = [];
    let offset = 0;
    const usedNames = new Set();

    for (const entry of entries) {
      let safeName = sanitizeZipEntryName(entry && entry.name);
      if (usedNames.has(safeName)) {
        const dot = safeName.lastIndexOf('.');
        const base = dot > 0 ? safeName.slice(0, dot) : safeName;
        const ext = dot > 0 ? safeName.slice(dot) : '';
        let n = 2;
        while (usedNames.has(`${base}_${n}${ext}`)) n++;
        safeName = `${base}_${n}${ext}`;
      }
      usedNames.add(safeName);

      const nameBytes = enc.encode(safeName);
      const data = entry.bytes instanceof Uint8Array ? entry.bytes : new Uint8Array(entry.bytes);
      const sum = crc32(data);

      const local = new Uint8Array(30 + nameBytes.length);
      const lv = new DataView(local.buffer);
      lv.setUint32(0, 0x04034b50, true);
      lv.setUint16(4, 20, true);
      lv.setUint16(6, 0x0800, true); // UTF-8 filename flag
      lv.setUint16(8, 0, true);      // STORE
      lv.setUint32(14, sum, true);
      lv.setUint32(18, data.length, true);
      lv.setUint32(22, data.length, true);
      lv.setUint16(26, nameBytes.length, true);
      local.set(nameBytes, 30);

      localParts.push(local, data);

      const central = new Uint8Array(46 + nameBytes.length);
      const cv = new DataView(central.buffer);
      cv.setUint32(0, 0x02014b50, true);
      cv.setUint16(4, 20, true);
      cv.setUint16(6, 20, true);
      cv.setUint16(8, 0x0800, true);
      cv.setUint16(10, 0, true);
      cv.setUint32(16, sum, true);
      cv.setUint32(20, data.length, true);
      cv.setUint32(24, data.length, true);
      cv.setUint16(28, nameBytes.length, true);
      cv.setUint32(42, offset, true);
      central.set(nameBytes, 46);
      centralParts.push(central);

      offset += local.length + data.length;
    }

    let centralSize = 0;
    for (const c of centralParts) centralSize += c.length;

    const eocd = new Uint8Array(22);
    const ev = new DataView(eocd.buffer);
    ev.setUint32(0, 0x06054b50, true);
    ev.setUint16(8, entries.length, true);
    ev.setUint16(10, entries.length, true);
    ev.setUint32(12, centralSize, true);
    ev.setUint32(16, offset, true);

    return new Blob([...localParts, ...centralParts, eocd], { type: 'application/zip' });
  }

  function boot() {
    const cfg = window.ATELIER_DELIVERY_BOOT || {};
    const root = document.getElementById('deliveryGalleryApp');
    if (!root || !cfg.token) return;

    const dict = (cfg.translations && typeof cfg.translations === 'object') ? cfg.translations : {};
    const t = (key, params = {}) => {
      let s = dict[key] || key;
      Object.entries(params).forEach(([k, v]) => {
        s = s.replace(new RegExp(`\\{${k}\\}`, 'g'), String(v));
      });
      return s;
    };

    const basePath = (typeof cfg.base_path === 'string' && cfg.base_path) ? cfg.base_path : '';
    const resolveUrl = (u) => {
      if (!u || typeof u !== 'string') return '';
      if (/^(?:https?:\/\/|data:|blob:|\/)/i.test(u)) return u;
      return basePath + u.replace(/^\/+/, '');
    };

    const api = (basePath && typeof window.SyscallClient === 'function')
      ? new window.SyscallClient(basePath + 'system/endpoints/api.php')
      : (window.sys && window.sys.api);

    const state = {
      unlocked: Boolean(cfg.unlocked),
      gallery: {
        label: cfg.label || '',
        delivery_layout: cfg.default_layout || 'mosaic',
        allow_proofing: Boolean(cfg.allow_proofing),
        allow_hd_download: Boolean(cfg.allow_hd_download),
        allow_zip: Boolean(cfg.allow_zip),
        proofing_locked: Boolean(cfg.proofing_locked),
        watermark_text: cfg.watermark_text || '',
        client_message: cfg.client_message || '',
        is_e2ee_share: Boolean(cfg.is_e2ee_share),
        e2ee_keyring: null,
        has_unkeyed_e2ee: false
      },
      layout: cfg.default_layout || 'mosaic',
      filterFavorites: false,
      items: [],
      lightboxIndex: -1,
      e2eeShareKey: extractHashKey(),
      e2eeKeyringItems: null, // rel_item -> { dek_b64, name, mime, size }
      decryptedCache: new Map(), // rel_item -> { blobUrl, bytes, mime, name, textPreview? }
      decryptingInFlight: new Map(),
      clientName: (() => {
        try { return localStorage.getItem('atelier_delivery_client_name') || ''; } catch (_) { return ''; }
      })()
    };

    const branding = cfg.branding || {};

    window.addEventListener('beforeunload', () => {
      state.decryptedCache.forEach((v) => {
        if (v && v.blobUrl) {
          try { URL.revokeObjectURL(v.blobUrl); } catch (_) {}
        }
        if (v && v.bytes instanceof Uint8Array) v.bytes.fill(0);
      });
      state.decryptedCache.clear();
      state.e2eeKeyringItems = null;
      state.e2eeShareKey = '';
    });

    function showToast(msg) {
      const old = document.querySelector('.dl-toast');
      if (old) old.remove();
      const el = document.createElement('div');
      el.className = 'dl-toast';
      el.textContent = msg;
      document.body.appendChild(el);
      setTimeout(() => el.remove(), 3200);
    }

    function fmtTime(ts) {
      if (!ts) return '';
      try { return new Date(Number(ts) * 1000).toLocaleString(); } catch (_) { return ''; }
    }

    function getVisibleItems() {
      return state.filterFavorites ? state.items.filter(it => it.is_favorite) : state.items;
    }

    function renderFooter() {
      const links = [];
      if (safeUrl(branding.legal_url)) links.push(`<a href="${esc(safeUrl(branding.legal_url))}" target="_blank" rel="noopener noreferrer">${esc(t('branding.legal_link_label'))}</a>`);
      if (safeUrl(branding.privacy_url)) links.push(`<a href="${esc(safeUrl(branding.privacy_url))}" target="_blank" rel="noopener noreferrer">${esc(t('branding.privacy_link_label'))}</a>`);
      if (safeUrl(branding.terms_url)) links.push(`<a href="${esc(safeUrl(branding.terms_url))}" target="_blank" rel="noopener noreferrer">${esc(t('branding.terms_link_label'))}</a>`);
      const powered = branding.hide_powered_by ? '' : `<span>${esc(branding.brand_name || 'Atelier')}</span>`;
      return `
        <footer class="dl-footer">
          ${branding.legal_company ? `<strong>${esc(branding.legal_company)}</strong>` : powered}
          ${branding.legal_email ? ` · <span>${esc(branding.legal_email)}</span>` : ''}
          ${links.length > 0 ? `<div style="margin-top:6px;">${links.join('')}</div>` : ''}
          ${branding.legal_notice ? `<div style="max-width:720px;margin:8px auto 0;white-space:pre-wrap;">${esc(branding.legal_notice)}</div>` : ''}
        </footer>
      `;
    }

    function renderPasswordGate(errorMsg = '') {
      const brandName = branding.brand_name || 'Atelier';
      const initial = brandName.trim().charAt(0).toUpperCase() || 'A';
      root.innerHTML = `
        <div class="dl-gate-wrap">
          <div class="dl-gate-card">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;">
              ${branding.logo_url
                ? `<img src="${esc(resolveUrl(branding.logo_url))}" alt="" class="dl-brand-logo dl-brand-logo-img" />`
                : `<span class="dl-brand-logo">${esc(initial)}</span>`}
              <div>
                <div style="font-weight:700;font-size:1rem;">${esc(brandName)}</div>
                <div style="font-size:0.78rem;opacity:0.7;">${esc(state.gallery.label)}</div>
              </div>
            </div>
            <h2 style="margin:0 0 8px;font-size:1.15rem;">🔒 ${esc(t('delivery.password_gate_title'))}</h2>
            <p style="margin:0 0 14px;font-size:0.84rem;opacity:0.75;">${esc(t('delivery.password_gate_desc'))}</p>
            ${errorMsg ? `<div style="padding:9px 11px;border-radius:8px;background:rgba(239,68,68,0.12);color:#dc2626;font-size:0.82rem;margin-bottom:10px;">${esc(errorMsg)}</div>` : ''}
            <form id="dlPasswordForm" style="display:flex;flex-direction:column;gap:10px;">
              <input type="password" id="dlPasswordInput" class="dl-input" required autofocus placeholder="${esc(t('delivery.password_placeholder'))}" />
              <button type="submit" class="dl-btn dl-btn-primary" style="justify-content:center;padding:10px;">
                🔓 ${esc(t('delivery.unlock_btn'))}
              </button>
            </form>
          </div>
        </div>
        ${renderFooter()}
      `;

      document.getElementById('dlPasswordForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const pwd = document.getElementById('dlPasswordInput')?.value || '';
        const res = await api.post('access_share_link', { token: cfg.token, password: pwd });
        if (res && res.success) {
          state.unlocked = true;
          await loadGallery();
        } else {
          renderPasswordGate((res && res.error) || t('delivery.wrong_password'));
        }
      });
    }

    function renderKeyGate(errorMsg = '') {
      const brandName = branding.brand_name || 'Atelier';
      const initial = brandName.trim().charAt(0).toUpperCase() || 'A';
      root.innerHTML = `
        <div class="dl-gate-wrap">
          <div class="dl-gate-card">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;">
              ${branding.logo_url
                ? `<img src="${esc(resolveUrl(branding.logo_url))}" alt="" class="dl-brand-logo dl-brand-logo-img" />`
                : `<span class="dl-brand-logo">${esc(initial)}</span>`}
              <div>
                <div style="font-weight:700;font-size:1rem;">${esc(brandName)}</div>
                <div style="font-size:0.78rem;opacity:0.7;">${esc(state.gallery.label)}</div>
              </div>
            </div>
            <h2 style="margin:0 0 8px;font-size:1.15rem;">🔐 ${esc(t('delivery.e2ee_key_gate_title'))}</h2>
            <p style="margin:0 0 14px;font-size:0.84rem;opacity:0.75;">${esc(t('delivery.e2ee_key_gate_desc'))}</p>
            ${errorMsg ? `<div style="padding:9px 11px;border-radius:8px;background:rgba(239,68,68,0.12);color:#dc2626;font-size:0.82rem;margin-bottom:10px;">${esc(errorMsg)}</div>` : ''}
            <form id="dlKeyForm" style="display:flex;flex-direction:column;gap:10px;">
              <input type="text" id="dlKeyInput" class="dl-input" required autofocus placeholder="${esc(t('delivery.e2ee_key_placeholder'))}" />
              <button type="submit" class="dl-btn dl-btn-primary" style="justify-content:center;padding:10px;">
                🔓 ${esc(t('delivery.unlock_btn'))}
              </button>
            </form>
          </div>
        </div>
        ${renderFooter()}
      `;

      document.getElementById('dlKeyForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        let raw = (document.getElementById('dlKeyInput')?.value || '').trim();
        const m = raw.match(/(?:^#|&)k=([A-Za-z0-9_-]{32,128})/);
        if (m) raw = m[1];
        state.e2eeShareKey = raw;
        await openE2eeKeyringAndRender();
      });
    }

    async function decryptItemToCache(it) {
      if (!it || !it.is_encrypted) return null;
      const cached = state.decryptedCache.get(it.rel_item);
      if (cached) return cached;
      if (state.decryptingInFlight.has(it.rel_item)) {
        return state.decryptingInFlight.get(it.rel_item);
      }

      const promise = (async () => {
        const metaEntry = state.e2eeKeyringItems && state.e2eeKeyringItems[it.rel_item];
        if (!metaEntry || !metaEntry.dek_b64 || !it.raw_url || !window.AtelierE2ee) {
          return null;
        }
        const buf = await api.getArrayBuffer(resolveUrl(it.raw_url));
        const dek = fromBase64Bytes(metaEntry.dek_b64);
        let dec;
        try {
          dec = await window.AtelierE2ee.decryptFileBytesWithDek(new Uint8Array(buf), dek);
        } finally {
          dek.fill(0);
        }
        const rawMime = String(dec.origMime || metaEntry.mime || 'application/octet-stream').trim().toLowerCase();
        // Security (AUD-2026-04 / SEC-2026-M09): Trim, strip params & enforce safe Blob MIME allowlist
        const safeBlobMime = sanitizeDeliveryBlobMime(rawMime);
        const mime = safeBlobMime;
        const rawOrigName = dec.origName || metaEntry.name || it.name;
        const name = sanitizeZipEntryName(rawOrigName).split('/').pop() || 'file.bin';
        const blob = new Blob([dec.bytes], { type: safeBlobMime });
        const blobUrl = URL.createObjectURL(blob);
        const entry = {
          blobUrl,
          bytes: dec.bytes,
          mime,
          name,
          textPreview: it.category === 'text' ? new TextDecoder().decode(dec.bytes.subarray(0, 262144)) : null
        };
        state.decryptedCache.set(it.rel_item, entry);
        return entry;
      })().finally(() => {
        state.decryptingInFlight.delete(it.rel_item);
      });

      state.decryptingInFlight.set(it.rel_item, promise);
      return promise;
    }

    async function hydrateVisibleEncryptedMedia() {
      const visible = getVisibleItems();
      const targets = visible.filter(it => it.is_encrypted && (it.category === 'image' || it.category === 'video'));
      const concurrency = 4;
      let cursor = 0;

      async function worker() {
        while (cursor < targets.length) {
          const it = targets[cursor++];
          try {
            const dec = await decryptItemToCache(it);
            if (!dec || !dec.blobUrl) continue;
            const wrap = root.querySelector(`.dl-card[data-rel="${CSS.escape(it.rel_item)}"] .dl-media-wrap`);
            if (!wrap) continue;
            if (it.category === 'video') {
              wrap.innerHTML = `<video src="${esc(dec.blobUrl)}" muted playsinline preload="metadata"></video>`;
            } else {
              wrap.innerHTML = `<img src="${esc(dec.blobUrl)}" alt="${esc(it.name)}" loading="lazy" />`;
            }
          } catch (_) {
            const wrap = root.querySelector(`.dl-card[data-rel="${CSS.escape(it.rel_item)}"] .dl-media-wrap`);
            if (wrap) {
              wrap.innerHTML = `<div class="dl-decrypt-placeholder"><span class="dl-doc-icon">⚠️</span><span class="dl-doc-size">${esc(t('delivery.e2ee_decrypt_error'))}</span></div>`;
            }
          }
        }
      }

      await Promise.all(Array.from({ length: Math.min(concurrency, targets.length) }, () => worker()));
    }

    async function openE2eeKeyringAndRender() {
      if (!state.e2eeShareKey) {
        renderKeyGate();
        return;
      }
      if (!window.AtelierE2ee || typeof window.AtelierE2ee.openZeroKnowledgeShareKeyring !== 'function') {
        root.innerHTML = `<div class="dl-gate-wrap"><div class="dl-gate-card"><h3>⚠️ ${esc(t('delivery.e2ee_decrypt_error'))}</h3></div></div>`;
        return;
      }
      try {
        const opened = await window.AtelierE2ee.openZeroKnowledgeShareKeyring(state.gallery.e2ee_keyring, state.e2eeShareKey);
        state.e2eeKeyringItems = opened.items || {};
        // Enrich item metadata (real decrypted filename, MIME, size & category — works for opaque .ate2 names too)
        state.items = state.items.map((it) => {
          const kr = state.e2eeKeyringItems[it.rel_item];
          if (!kr) return it;
          const realName = kr.name || it.name;
          const realMime = kr.mime || 'application/octet-stream';
          const realCat = classifyCategoryFromName(realName, realMime);
          return Object.assign({}, it, {
            name: realName,
            mime: realMime,
            size: kr.size || it.size,
            ext: (realName.includes('.') ? realName.split('.').pop().toLowerCase() : it.ext),
            category: realCat
          });
        });
        renderGallery();
      } catch (_) {
        renderKeyGate(t('delivery.e2ee_invalid_key'));
      }
    }

    async function loadGallery() {
      const res = await api.get('delivery_get_gallery', { token: cfg.token });
      if (res && res.requires_password) {
        state.unlocked = false;
        renderPasswordGate();
        return;
      }
      if (!res || !res.success) {
        root.innerHTML = `<div class="dl-gate-wrap"><div class="dl-gate-card"><h3>⚠️ ${esc((res && res.error) || t('delivery.load_error'))}</h3></div></div>`;
        return;
      }
      state.gallery = Object.assign(state.gallery, res.gallery || {});
      state.layout = state.gallery.delivery_layout || state.layout || 'mosaic';
      state.items = Array.isArray(res.items) ? res.items : [];

      if (state.gallery.has_unkeyed_e2ee) {
        root.innerHTML = `
          <div class="dl-gate-wrap">
            <div class="dl-gate-card">
              <h2 style="margin:0 0 8px;font-size:1.1rem;">🔐 ${esc(t('delivery.e2ee_unkeyed_title'))}</h2>
              <p style="margin:0;font-size:0.85rem;opacity:0.8;line-height:1.5;">${esc(t('delivery.e2ee_unkeyed_notice'))}</p>
            </div>
          </div>
          ${renderFooter()}
        `;
        return;
      }

      if (state.gallery.is_e2ee_share && state.gallery.e2ee_keyring) {
        await openE2eeKeyringAndRender();
        return;
      }

      renderGallery();
    }

    async function downloadSingleItem(it) {
      if (!it) return;
      if (it.is_encrypted) {
        showToast(t('delivery.e2ee_decrypting_toast'));
        try {
          const dec = await decryptItemToCache(it);
          if (!dec || !dec.blobUrl) {
            showToast(t('delivery.e2ee_decrypt_error'));
            return;
          }
          const a = document.createElement('a');
          a.href = dec.blobUrl;
          a.download = dec.name || it.name;
          document.body.appendChild(a);
          a.click();
          setTimeout(() => a.remove(), 250);
        } catch (_) {
          showToast(t('delivery.e2ee_decrypt_error'));
        }
        return;
      }
      if (it.download_url) {
        const a = document.createElement('a');
        a.href = resolveUrl(it.download_url);
        a.download = it.name;
        document.body.appendChild(a);
        a.click();
        setTimeout(() => a.remove(), 250);
      }
    }

    async function triggerZipDownload(favoritesOnly) {
      if (state.gallery.is_e2ee_share) {
        const targets = favoritesOnly ? state.items.filter(it => it.is_favorite) : state.items;
        if (targets.length === 0) {
          showToast(t('delivery.empty_favorites'));
          return;
        }
        showToast(t('delivery.e2ee_zip_building_toast', { count: targets.length }));
        const zipEntries = [];
        for (const it of targets) {
          try {
            if (it.is_encrypted) {
              const dec = await decryptItemToCache(it);
              if (dec && dec.bytes) {
                zipEntries.push({ name: dec.name || it.name, bytes: dec.bytes });
              }
            } else if (it.raw_url || it.download_url) {
              const buf = await api.getArrayBuffer(resolveUrl(it.raw_url || it.download_url));
              zipEntries.push({ name: it.name, bytes: new Uint8Array(buf) });
            }
          } catch (_) {
            // Skip unreadable item
          }
        }
        if (zipEntries.length === 0) {
          showToast(t('delivery.e2ee_decrypt_error'));
          return;
        }
        const blob = buildStoreZip(zipEntries);
        const url = URL.createObjectURL(blob);
        const slug = (state.gallery.label || 'atelier-share').replace(/[^A-Za-z0-9_-]+/g, '_').slice(0, 48) || 'atelier-share';
        const a = document.createElement('a');
        a.href = url;
        a.download = `${slug}${favoritesOnly ? '_selection' : ''}.zip`;
        document.body.appendChild(a);
        a.click();
        setTimeout(() => {
          a.remove();
          URL.revokeObjectURL(url);
        }, 1500);
        return;
      }

      const form = document.createElement('form');
      form.method = 'POST';
      form.action = resolveUrl(`delivery.php?token=${encodeURIComponent(cfg.token)}&asset=zip`);
      form.style.display = 'none';
      const inpCsrf = document.createElement('input');
      inpCsrf.type = 'hidden';
      inpCsrf.name = 'csrf_token';
      inpCsrf.value = String(cfg.csrf_token || window.CSRF_TOKEN || '');
      form.appendChild(inpCsrf);
      const inpFav = document.createElement('input');
      inpFav.name = 'favorites_only';
      inpFav.value = favoritesOnly ? '1' : '0';
      form.appendChild(inpFav);
      document.body.appendChild(form);
      form.submit();
      setTimeout(() => form.remove(), 1000);
    }

    function renderCardMediaHtml(it) {
      if (it.is_encrypted) {
        const cached = state.decryptedCache.get(it.rel_item);
        if (it.category === 'image') {
          return cached && cached.blobUrl
            ? `<img src="${esc(cached.blobUrl)}" alt="${esc(it.name)}" loading="lazy" />`
            : `<div class="dl-decrypt-placeholder"><span class="dl-doc-icon">🔐</span><span class="dl-doc-size">${esc(t('delivery.e2ee_decrypting_label'))}</span></div>`;
        }
        if (it.category === 'video') {
          return cached && cached.blobUrl
            ? `<video src="${esc(cached.blobUrl)}" muted playsinline preload="metadata"></video>`
            : `<div class="dl-decrypt-placeholder"><span class="dl-doc-icon">🎬</span><span class="dl-doc-size">${esc(t('delivery.e2ee_decrypting_label'))}</span></div>`;
        }
        return `
          <div class="dl-doc-tile">
            <span class="dl-doc-icon">${docIconForCategory(it.category)}</span>
            <span class="dl-doc-ext">${esc(it.ext || it.category)}</span>
            <span class="dl-doc-size">${esc(formatBytes(it.size))}</span>
          </div>
        `;
      }

      if (it.category === 'video') {
        return `<video src="${esc(resolveUrl(it.preview_url))}" muted playsinline preload="metadata"></video>`;
      }
      if (it.category === 'image') {
        return `<img src="${esc(resolveUrl(state.layout === 'cinema' ? it.preview_url : it.thumb_url))}" alt="${esc(it.name)}" loading="lazy" />`;
      }
      return `
        <div class="dl-doc-tile">
          <span class="dl-doc-icon">${docIconForCategory(it.category)}</span>
          <span class="dl-doc-ext">${esc(it.ext || it.category)}</span>
          <span class="dl-doc-size">${esc(formatBytes(it.size))}</span>
        </div>
      `;
    }

    function renderGallery() {
      document.body.setAttribute('data-layout', state.layout);
      const brandName = branding.brand_name || 'Atelier';
      const initial = brandName.trim().charAt(0).toUpperCase() || 'A';
      const favCount = state.items.filter(it => it.is_favorite).length;
      const visible = getVisibleItems();
      const canDownload = Boolean(state.gallery.allow_hd_download) || Boolean(state.gallery.is_e2ee_share);
      const canZip = canDownload && Boolean(state.gallery.allow_zip);

      root.innerHTML = `
        <header class="dl-header">
          <div class="dl-header-inner">
            <div class="dl-brand">
              ${branding.logo_url
                ? `<img src="${esc(resolveUrl(branding.logo_url))}" alt="${esc(brandName)}" class="dl-brand-logo dl-brand-logo-img" />`
                : `<span class="dl-brand-logo">${esc(initial)}</span>`}
              <div>
                <div class="dl-brand-name">${esc(brandName)}</div>
                <div class="dl-gallery-title">${esc(state.gallery.label)}</div>
              </div>
            </div>

            <div class="dl-controls">
              <div class="dl-seg" role="group" aria-label="Layout">
                <button type="button" class="dl-seg-btn ${state.layout === 'mosaic' ? 'active' : ''}" data-dl-layout="mosaic">▦ ${esc(t('delivery.layout_mosaic'))}</button>
                <button type="button" class="dl-seg-btn ${state.layout === 'polaroid' ? 'active' : ''}" data-dl-layout="polaroid">🖼️ ${esc(t('delivery.layout_polaroid'))}</button>
                <button type="button" class="dl-seg-btn ${state.layout === 'cinema' ? 'active' : ''}" data-dl-layout="cinema">🎬 ${esc(t('delivery.layout_cinema'))}</button>
              </div>

              ${state.gallery.allow_proofing ? `
                <button type="button" id="dlFilterFavBtn" class="dl-btn ${state.filterFavorites ? 'dl-btn-primary' : ''}">
                  ❤️ ${esc(t('delivery.favorites_count', { count: favCount }))}
                </button>
              ` : ''}

              ${canZip && favCount > 0 ? `
                <button type="button" id="dlZipFavBtn" class="dl-btn dl-btn-primary">
                  ⬇️ ${esc(t('delivery.download_selection_zip', { count: favCount }))}
                </button>
              ` : ''}

              ${canZip ? `
                <button type="button" id="dlZipAllBtn" class="dl-btn">
                  📦 ${esc(t('delivery.download_all_zip'))}
                </button>
              ` : ''}

              ${state.gallery.allow_proofing && !state.gallery.proofing_locked ? `
                <button type="button" id="dlSubmitSelBtn" class="dl-btn dl-btn-success">
                  ✅ ${esc(t('delivery.submit_selection_btn'))}
                </button>
              ` : ''}
            </div>
          </div>
        </header>

        <section class="dl-hero">
          <div>
            <h1>${esc(state.gallery.label)}</h1>
            ${state.gallery.client_message ? `<p class="dl-hero-msg">${esc(state.gallery.client_message)}</p>` : ''}
          </div>
          <div class="dl-badges">
            <span class="dl-pill">📁 ${esc(t('delivery.total_items', { count: state.items.length }))}</span>
            ${state.gallery.is_e2ee_share ? `<span class="dl-pill dl-pill-zk">🔐 ${esc(t('delivery.e2ee_zk_badge'))}</span>` : ''}
            ${!canDownload ? `<span class="dl-pill dl-pill-warn">🛡️ ${esc(t('delivery.hd_protected_badge'))}</span>` : ''}
            ${state.gallery.proofing_locked ? `<span class="dl-pill dl-pill-warn">🔒 ${esc(t('delivery.selection_locked_badge'))}</span>` : ''}
          </div>
        </section>

        <main class="dl-main">
          ${visible.length === 0
            ? `<div style="text-align:center;padding:60px 16px;opacity:0.7;">${esc(state.filterFavorites ? t('delivery.empty_favorites') : t('delivery.empty_gallery'))}</div>`
            : `<div class="dl-grid layout-${esc(state.layout)}">
                ${visible.map((it, idx) => `
                  <article class="dl-card" data-dl-idx="${idx}" data-rel="${esc(it.rel_item)}">
                    <div class="dl-media-wrap">
                      ${renderCardMediaHtml(it)}
                    </div>
                    <div class="dl-card-overlay">
                      <span class="dl-card-name" title="${esc(it.name)}">${esc(it.name)}</span>
                      <div class="dl-card-actions">
                        ${it.comments && it.comments.length > 0 ? `<span class="dl-icon-btn" title="Comments">💬 ${it.comments.length}</span>` : ''}
                        ${state.gallery.allow_proofing ? `
                          <button type="button" class="dl-icon-btn dl-fav-toggle ${it.is_favorite ? 'is-fav' : ''}" data-rel="${esc(it.rel_item)}" title="${esc(t('delivery.toggle_favorite'))}">
                            ${it.is_favorite ? '❤️' : '🤍'}
                          </button>
                        ` : ''}
                        ${canDownload ? (it.is_encrypted
                          ? `<button type="button" class="dl-icon-btn dl-e2ee-dl-btn" data-rel="${esc(it.rel_item)}" title="${esc(t('delivery.download_hd'))}">⬇️</button>`
                          : (it.download_url ? `<a class="dl-icon-btn" href="${esc(resolveUrl(it.download_url))}" download="${esc(it.name)}" title="${esc(t('delivery.download_hd'))}" style="text-decoration:none;">⬇️</a>` : ''))
                        : ''}
                      </div>
                    </div>
                  </article>
                `).join('')}
              </div>`}
        </main>

        ${renderFooter()}
      `;

      // Bind layout switches
      root.querySelectorAll('[data-dl-layout]').forEach((btn) => {
        btn.addEventListener('click', () => {
          state.layout = btn.dataset.dlLayout || 'mosaic';
          renderGallery();
        });
      });

      root.querySelector('#dlFilterFavBtn')?.addEventListener('click', () => {
        state.filterFavorites = !state.filterFavorites;
        renderGallery();
      });

      root.querySelector('#dlZipFavBtn')?.addEventListener('click', () => triggerZipDownload(true));
      root.querySelector('#dlZipAllBtn')?.addEventListener('click', () => triggerZipDownload(false));

      root.querySelector('#dlSubmitSelBtn')?.addEventListener('click', () => openSubmitSelectionModal());

      // Favorite toggle buttons (stop propagation so lightbox doesn't open)
      root.querySelectorAll('.dl-fav-toggle').forEach((btn) => {
        btn.addEventListener('click', async (e) => {
          e.stopPropagation();
          await toggleFavorite(btn.dataset.rel);
        });
      });

      // E2EE client-side decrypted download buttons
      root.querySelectorAll('.dl-e2ee-dl-btn').forEach((btn) => {
        btn.addEventListener('click', async (e) => {
          e.stopPropagation();
          const target = state.items.find(x => x.rel_item === btn.dataset.rel);
          await downloadSingleItem(target);
        });
      });

      // Download links stop propagation
      root.querySelectorAll('.dl-card a').forEach((a) => {
        a.addEventListener('click', (e) => e.stopPropagation());
      });

      // Open lightbox on card click
      root.querySelectorAll('.dl-card').forEach((card) => {
        card.addEventListener('click', () => {
          const idx = parseInt(card.dataset.dlIdx || '0', 10);
          openLightbox(idx);
        });
      });

      // Progressively decrypt encrypted images/videos into revocable blob: URLs
      if (state.gallery.is_e2ee_share) {
        hydrateVisibleEncryptedMedia();
      }
    }

    async function toggleFavorite(relItem) {
      if (!relItem || state.gallery.proofing_locked) return;
      const item = state.items.find(x => x.rel_item === relItem);
      if (!item) return;
      const nextFav = !item.is_favorite;
      const res = await api.post('delivery_toggle_favorite', {
        token: cfg.token,
        item: relItem,
        is_favorite: nextFav ? 1 : 0,
        client_name: state.clientName
      });
      if (res && res.success) {
        item.is_favorite = Boolean(res.is_favorite);
        renderGallery();
        if (state.lightboxIndex >= 0) renderLightbox();
      } else {
        showToast((res && res.error) || t('delivery.action_error'));
      }
    }

    async function setRating(relItem, stars) {
      if (!relItem || state.gallery.proofing_locked) return;
      const item = state.items.find(x => x.rel_item === relItem);
      if (!item) return;
      const res = await api.post('delivery_set_rating', {
        token: cfg.token,
        item: relItem,
        rating: stars,
        client_name: state.clientName
      });
      if (res && res.success) {
        item.rating = Number(res.rating) || 0;
        renderLightbox();
      } else {
        showToast((res && res.error) || t('delivery.action_error'));
      }
    }

    function openLightbox(visibleIdx) {
      const visible = getVisibleItems();
      if (!visible[visibleIdx]) return;
      state.lightboxIndex = visibleIdx;
      renderLightbox();
    }

    function closeLightbox() {
      state.lightboxIndex = -1;
      document.querySelector('.dl-lightbox')?.remove();
    }

    async function populateLightboxStage(stageEl, it) {
      const holder = stageEl.querySelector('#dlLbContent');
      if (!holder) return;

      let mediaUrl = '';
      let textPreview = null;

      if (it.is_encrypted) {
        holder.innerHTML = `<div class="dl-lb-doc"><span class="dl-doc-icon">🔐</span><div>${esc(t('delivery.e2ee_decrypting_label'))}</div></div>`;
        try {
          const dec = await decryptItemToCache(it);
          if (!dec) {
            holder.innerHTML = `<div class="dl-lb-doc"><span class="dl-doc-icon">⚠️</span><div>${esc(t('delivery.e2ee_decrypt_error'))}</div></div>`;
            return;
          }
          mediaUrl = dec.blobUrl;
          textPreview = dec.textPreview;
        } catch (_) {
          holder.innerHTML = `<div class="dl-lb-doc"><span class="dl-doc-icon">⚠️</span><div>${esc(t('delivery.e2ee_decrypt_error'))}</div></div>`;
          return;
        }
      } else {
        mediaUrl = resolveUrl(it.preview_url || it.raw_url || it.download_url || '');
        if (it.category === 'text' && mediaUrl) {
          try {
            textPreview = (await api.getText(mediaUrl)).slice(0, 262144);
          } catch (_) {
            textPreview = null;
          }
        }
      }

      // Guard against rapid navigation while async decryption was running
      const current = getVisibleItems()[state.lightboxIndex];
      if (!current || current.rel_item !== it.rel_item) return;

      if (it.category === 'image') {
        holder.innerHTML = `<img src="${esc(mediaUrl)}" alt="${esc(it.name)}" />`;
      } else if (it.category === 'video') {
        holder.innerHTML = `<video src="${esc(mediaUrl)}" controls autoplay></video>`;
      } else if (it.category === 'audio') {
        holder.innerHTML = `
          <div class="dl-lb-doc">
            <span class="dl-doc-icon">🎵</span>
            <div style="font-weight:700;">${esc(it.name)}</div>
            <audio src="${esc(mediaUrl)}" controls autoplay style="width:100%;max-width:460px;"></audio>
          </div>
        `;
      } else if (it.category === 'pdf' && mediaUrl && (!it.is_encrypted || (state.decryptedCache.get(it.rel_item)?.mime === 'application/pdf'))) {
        holder.innerHTML = `<div class="dl-lb-doc"><iframe class="dl-lb-pdf" src="${esc(mediaUrl)}" title="${esc(it.name)}"></iframe></div>`;
      } else if (it.category === 'text' && textPreview !== null) {
        holder.innerHTML = `<div class="dl-lb-doc"><pre class="dl-lb-text">${esc(textPreview)}</pre></div>`;
      } else {
        holder.innerHTML = `
          <div class="dl-lb-doc">
            <span class="dl-doc-icon">${docIconForCategory(it.category)}</span>
            <div style="font-weight:700;font-size:1rem;">${esc(it.name)}</div>
            <div style="opacity:0.7;font-size:0.84rem;">${esc(it.ext ? it.ext.toUpperCase() : '')} · ${esc(formatBytes(it.size))}</div>
            <button type="button" id="dlLbStageDlBtn" class="dl-btn dl-btn-primary">⬇️ ${esc(t('delivery.download_hd'))}</button>
          </div>
        `;
        holder.querySelector('#dlLbStageDlBtn')?.addEventListener('click', () => downloadSingleItem(it));
      }
    }

    function renderLightbox() {
      document.querySelector('.dl-lightbox')?.remove();
      const visible = getVisibleItems();
      const it = visible[state.lightboxIndex];
      if (!it) return;

      const canDownload = Boolean(state.gallery.allow_hd_download) || Boolean(state.gallery.is_e2ee_share);
      const lb = document.createElement('div');
      lb.className = 'dl-lightbox';
      lb.innerHTML = `
        <div class="dl-lb-stage">
          <button type="button" class="dl-lb-nav dl-lb-prev" id="dlLbPrev" aria-label="Previous">‹</button>
          <div id="dlLbContent" style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;"></div>
          <button type="button" class="dl-lb-nav dl-lb-next" id="dlLbNext" aria-label="Next">›</button>
        </div>

        <aside class="dl-lb-sidebar">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
            <strong style="font-size:0.9rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${esc(it.name)}">${esc(it.name)}</strong>
            <button type="button" id="dlLbClose" class="dl-btn" style="padding:4px 9px;">✕</button>
          </div>
          <div style="font-size:0.75rem;opacity:0.65;">
            ${state.lightboxIndex + 1} / ${visible.length}${it.width && it.height ? ` · ${it.width}×${it.height}` : ''}${it.size ? ` · ${esc(formatBytes(it.size))}` : ''}
          </div>

          ${state.gallery.allow_proofing ? `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
              <button type="button" id="dlLbFavBtn" class="dl-btn ${it.is_favorite ? 'dl-btn-primary' : ''}" ${state.gallery.proofing_locked ? 'disabled' : ''}>
                ${it.is_favorite ? '❤️' : '🤍'} ${esc(it.is_favorite ? t('delivery.favorited') : t('delivery.add_favorite'))}
              </button>
              <div class="dl-stars">
                ${[1, 2, 3, 4, 5].map(n => `
                  <button type="button" class="dl-star-btn ${n <= (it.rating || 0) ? 'active' : ''}" data-star="${n}" ${state.gallery.proofing_locked ? 'disabled' : ''}>★</button>
                `).join('')}
              </div>
            </div>
          ` : ''}

          ${canDownload ? (it.is_encrypted
            ? `<button type="button" id="dlLbE2eeDlBtn" class="dl-btn dl-btn-primary" style="justify-content:center;">⬇️ ${esc(t('delivery.download_hd'))}</button>`
            : (it.download_url ? `<a href="${esc(resolveUrl(it.download_url))}" download="${esc(it.name)}" class="dl-btn dl-btn-primary" style="justify-content:center;text-decoration:none;">⬇️ ${esc(t('delivery.download_hd'))}</a>` : ''))
          : `<div class="dl-pill dl-pill-warn" style="text-align:center;">🛡️ ${esc(t('delivery.hd_protected_badge'))}</div>`}

          ${state.gallery.allow_proofing ? `
            <div style="font-weight:700;font-size:0.82rem;margin-top:4px;">💬 ${esc(t('delivery.comments_title'))} (${(it.comments || []).length})</div>
            <div class="dl-comments-list" id="dlCommentsList">
              ${(it.comments || []).length === 0
                ? `<div style="font-size:0.78rem;opacity:0.55;">${esc(t('delivery.no_comments'))}</div>`
                : (it.comments || []).map(c => `
                  <div class="dl-comment-item">
                    <div class="dl-comment-meta"><strong>${esc(c.client_name || 'Client')}</strong> · ${esc(fmtTime(c.created_at))}</div>
                    <div>${esc(c.comment)}</div>
                  </div>
                `).join('')}
            </div>

            ${!state.gallery.proofing_locked ? `
              <form id="dlCommentForm" style="display:flex;flex-direction:column;gap:8px;padding-top:8px;border-top:1px solid rgba(255,255,255,0.1);">
                <input type="text" id="dlClientNameInp" class="dl-input" maxlength="80" value="${esc(state.clientName)}" placeholder="${esc(t('delivery.client_name_placeholder'))}" />
                <textarea id="dlCommentTextInp" class="dl-input" rows="2" maxlength="1000" required placeholder="${esc(t('delivery.comment_placeholder'))}"></textarea>
                <button type="submit" class="dl-btn dl-btn-primary" style="justify-content:center;">💬 ${esc(t('delivery.add_comment_btn'))}</button>
              </form>
            ` : ''}
          ` : ''}
        </aside>
      `;

      document.body.appendChild(lb);
      populateLightboxStage(lb, it);

      lb.querySelector('#dlLbClose')?.addEventListener('click', closeLightbox);
      lb.querySelector('#dlLbE2eeDlBtn')?.addEventListener('click', () => downloadSingleItem(it));
      lb.querySelector('#dlLbPrev')?.addEventListener('click', () => {
        state.lightboxIndex = (state.lightboxIndex - 1 + visible.length) % visible.length;
        renderLightbox();
      });
      lb.querySelector('#dlLbNext')?.addEventListener('click', () => {
        state.lightboxIndex = (state.lightboxIndex + 1) % visible.length;
        renderLightbox();
      });
      lb.querySelector('#dlLbFavBtn')?.addEventListener('click', () => toggleFavorite(it.rel_item));
      lb.querySelectorAll('[data-star]').forEach((sBtn) => {
        sBtn.addEventListener('click', () => setRating(it.rel_item, parseInt(sBtn.dataset.star || '0', 10)));
      });

      lb.querySelector('#dlCommentForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const nameVal = lb.querySelector('#dlClientNameInp')?.value.trim() || '';
        const textVal = lb.querySelector('#dlCommentTextInp')?.value.trim() || '';
        if (!textVal) return;
        if (nameVal) {
          state.clientName = nameVal;
          try { localStorage.setItem('atelier_delivery_client_name', nameVal); } catch (_) { }
        }
        const res = await api.post('delivery_add_comment', {
          token: cfg.token,
          item: it.rel_item,
          client_name: nameVal || 'Client',
          comment: textVal
        });
        if (res && res.success && res.comment) {
          it.comments = it.comments || [];
          it.comments.push(res.comment);
          renderGallery();
          renderLightbox();
          showToast(t('delivery.comment_added_toast'));
        } else {
          showToast((res && res.error) || t('delivery.action_error'));
        }
      });
    }

    function openSubmitSelectionModal() {
      const favCount = state.items.filter(it => it.is_favorite).length;
      const ov = document.createElement('div');
      ov.style.cssText = 'position:fixed;inset:0;z-index:150;background:rgba(2,6,23,0.78);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;padding:18px;';
      ov.innerHTML = `
        <div class="dl-gate-card" style="max-width:460px;">
          <h3 style="margin:0 0 8px;">✅ ${esc(t('delivery.submit_modal_title'))}</h3>
          <p style="margin:0 0 12px;font-size:0.84rem;opacity:0.75;">${esc(t('delivery.submit_modal_desc', { count: favCount }))}</p>
          <form id="dlSubmitForm" style="display:flex;flex-direction:column;gap:10px;">
            <input type="text" id="dlSubName" class="dl-input" maxlength="80" required value="${esc(state.clientName)}" placeholder="${esc(t('delivery.client_name_placeholder'))}" />
            <textarea id="dlSubNote" class="dl-input" rows="3" maxlength="1000" placeholder="${esc(t('delivery.submit_note_placeholder'))}"></textarea>
            <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.8rem;cursor:pointer;">
              <input type="checkbox" id="dlSubLock" />
              <span>${esc(t('delivery.submit_lock_label'))}</span>
            </label>
            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px;">
              <button type="button" id="dlSubCancel" class="dl-btn">${esc(t('common.cancel'))}</button>
              <button type="submit" class="dl-btn dl-btn-success">✅ ${esc(t('delivery.submit_confirm_btn'))}</button>
            </div>
          </form>
        </div>
      `;
      document.body.appendChild(ov);
      ov.querySelector('#dlSubCancel')?.addEventListener('click', () => ov.remove());
      ov.addEventListener('click', (e) => { if (e.target === ov) ov.remove(); });
      ov.querySelector('#dlSubmitForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const client_name = ov.querySelector('#dlSubName')?.value.trim() || 'Client';
        const note = ov.querySelector('#dlSubNote')?.value.trim() || '';
        const lock_selection = Boolean(ov.querySelector('#dlSubLock')?.checked);
        state.clientName = client_name;
        try { localStorage.setItem('atelier_delivery_client_name', client_name); } catch (_) { }
        const res = await api.post('delivery_submit_selection', {
          token: cfg.token,
          client_name,
          note,
          lock_selection: lock_selection ? 1 : 0
        });
        ov.remove();
        if (res && res.success) {
          if (lock_selection) {
            state.gallery.proofing_locked = true;
            renderGallery();
          }
          showToast(t('delivery.selection_submitted_toast'));
        } else {
          showToast((res && res.error) || t('delivery.action_error'));
        }
      });
    }

    document.addEventListener('keydown', (e) => {
      if (state.lightboxIndex < 0) return;
      if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) return;
      const visible = getVisibleItems();
      if (e.key === 'Escape') closeLightbox();
      else if (e.key === 'ArrowLeft' && visible.length > 0) {
        state.lightboxIndex = (state.lightboxIndex - 1 + visible.length) % visible.length;
        renderLightbox();
      } else if (e.key === 'ArrowRight' && visible.length > 0) {
        state.lightboxIndex = (state.lightboxIndex + 1) % visible.length;
        renderLightbox();
      } else if ((e.key === 'f' || e.key === 'F') && visible[state.lightboxIndex]) {
        toggleFavorite(visible[state.lightboxIndex].rel_item);
      }
    });

    if (!state.unlocked) {
      renderPasswordGate();
    } else {
      loadGallery();
    }
  }

  window.AtelierDeliverySecurity = {
    extractHashKey,
    sanitizeDeliveryBlobMime,
    sanitizeZipEntryName,
    buildStoreZip
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})(window, document);
