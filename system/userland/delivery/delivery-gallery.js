/**
 * Atelier by GallusTech - Standalone Client Delivery Gallery Controller (Phase D)
 * Layouts: Mosaic / Polaroid / Cinema + Dynamic Watermarked Previews + Client Proofing
 * (Favorites, Ratings, Timestamped Comments, Selection Submit) + Selective HD ZIP Download.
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
        client_message: cfg.client_message || ''
      },
      layout: cfg.default_layout || 'mosaic',
      filterFavorites: false,
      items: [],
      lightboxIndex: -1,
      clientName: (() => {
        try { return localStorage.getItem('atelier_delivery_client_name') || ''; } catch (_) { return ''; }
      })()
    };

    const branding = cfg.branding || {};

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
      renderGallery();
    }

    function triggerZipDownload(favoritesOnly) {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = resolveUrl(`delivery.php?token=${encodeURIComponent(cfg.token)}&asset=zip`);
      form.style.display = 'none';
      const inpFav = document.createElement('input');
      inpFav.name = 'favorites_only';
      inpFav.value = favoritesOnly ? '1' : '0';
      form.appendChild(inpFav);
      document.body.appendChild(form);
      form.submit();
      setTimeout(() => form.remove(), 1000);
    }

    function renderGallery() {
      document.body.setAttribute('data-layout', state.layout);
      const brandName = branding.brand_name || 'Atelier';
      const initial = brandName.trim().charAt(0).toUpperCase() || 'A';
      const favCount = state.items.filter(it => it.is_favorite).length;
      const visible = getVisibleItems();
      const canDownload = Boolean(state.gallery.allow_hd_download);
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
            <span class="dl-pill">📷 ${esc(t('delivery.total_items', { count: state.items.length }))}</span>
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
                      ${it.category === 'video'
                        ? `<video src="${esc(resolveUrl(it.preview_url))}" muted playsinline preload="metadata"></video>`
                        : `<img src="${esc(resolveUrl(state.layout === 'cinema' ? it.preview_url : it.thumb_url))}" alt="${esc(it.name)}" loading="lazy" />`}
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
                        ${canDownload && it.download_url ? `
                          <a class="dl-icon-btn" href="${esc(resolveUrl(it.download_url))}" download="${esc(it.name)}" title="${esc(t('delivery.download_hd'))}" style="text-decoration:none;">⬇️</a>
                        ` : ''}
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

    function renderLightbox() {
      document.querySelector('.dl-lightbox')?.remove();
      const visible = getVisibleItems();
      const it = visible[state.lightboxIndex];
      if (!it) return;

      const canDownload = Boolean(state.gallery.allow_hd_download);
      const lb = document.createElement('div');
      lb.className = 'dl-lightbox';
      lb.innerHTML = `
        <div class="dl-lb-stage">
          <button type="button" class="dl-lb-nav dl-lb-prev" id="dlLbPrev" aria-label="Previous">‹</button>
          ${it.category === 'video'
            ? `<video src="${esc(resolveUrl(it.preview_url))}" controls autoplay></video>`
            : `<img src="${esc(resolveUrl(it.preview_url))}" alt="${esc(it.name)}" />`}
          <button type="button" class="dl-lb-nav dl-lb-next" id="dlLbNext" aria-label="Next">›</button>
        </div>

        <aside class="dl-lb-sidebar">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
            <strong style="font-size:0.9rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${esc(it.name)}">${esc(it.name)}</strong>
            <button type="button" id="dlLbClose" class="dl-btn" style="padding:4px 9px;">✕</button>
          </div>
          <div style="font-size:0.75rem;opacity:0.65;">
            ${state.lightboxIndex + 1} / ${visible.length}${it.width && it.height ? ` · ${it.width}×${it.height}` : ''}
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

          ${canDownload && it.download_url ? `
            <a href="${esc(resolveUrl(it.download_url))}" download="${esc(it.name)}" class="dl-btn dl-btn-primary" style="justify-content:center;text-decoration:none;">
              ⬇️ ${esc(t('delivery.download_hd'))}
            </a>
          ` : `<div class="dl-pill dl-pill-warn" style="text-align:center;">🛡️ ${esc(t('delivery.hd_protected_badge'))}</div>`}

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

      lb.querySelector('#dlLbClose')?.addEventListener('click', closeLightbox);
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

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})(window, document);
