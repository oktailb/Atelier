/**
 * Atelier by GallusTech - Share, Mounted Volumes & Multi-User Session Service
 * Manages:
 * - Current user identity (`window.ATELIER_CURRENT_USER`) and mounted volumes (`window.ATELIER_MOUNTED_VOLUMES`)
 * - Explorer "Mounted Volumes & Shared Drives" bar with 1-click navigation & Share button
 * - Modal Share Dialog (User/Group mounted disk shares + Signed External Share Links)
 * - Automatic `?share=<token>` URL link handler (with password prompt if protected)
 */
(function (window, document) {
  'use strict';

  window.sys = window.sys || {};

  function escapeHtml(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function t(key, replacements = {}) {
    if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
      return window.I18nEngine.t(key, replacements);
    }
    if (window.sys && window.sys.i18n && typeof window.sys.i18n.t === 'function') {
      return window.sys.i18n.t(key, replacements);
    }
    if (window.desktop && typeof window.desktop.t === 'function') {
      return window.desktop.t(key, replacements);
    }
    return key;
  }

  function showToast(level, msg) {
    const toast = (window.sys && window.sys.toast) || (window.sys && window.sys.ui && window.sys.ui.toast);
    if (toast && typeof toast[level] === 'function') {
      toast[level](msg);
    }
  }

  function isLightTheme() {
    const active = String(
      document.body?.getAttribute('data-theme') ||
      document.documentElement?.getAttribute('data-theme') || ''
    ).toLowerCase();
    return active.includes('light');
  }

  function formatBytesCompact(bytes) {
    const b = Number(bytes) || 0;
    if (b >= 1024 * 1024 * 1024) return (b / (1024 * 1024 * 1024)).toFixed(1) + ' Go';
    if (b >= 1024 * 1024) return (b / (1024 * 1024)).toFixed(1) + ' Mo';
    if (b >= 1024) return Math.round(b / 1024) + ' Ko';
    return b + ' o';
  }

  class ShareVolumesService {
    constructor() {
      this.currentUser = window.ATELIER_CURRENT_USER || null;
      this.volumes = Array.isArray(window.ATELIER_MOUNTED_VOLUMES) ? window.ATELIER_MOUNTED_VOLUMES : [];
      this.quota = window.ATELIER_USER_QUOTA || null;
      this.storeDriver = '';
      // Volatile RAM-only cache of `#k=` fragment keys created during this unlocked session (never persisted)
      this._ephemeralE2eeShareKeys = new Map();
      if (window.EventBus && typeof window.EventBus.on === 'function') {
        window.EventBus.on('e2ee:locked', () => this._ephemeralE2eeShareKeys.clear());
        window.EventBus.on('auth:changed', () => this._ephemeralE2eeShareKeys.clear());
      }
    }

    getCurrentUser() {
      return this.currentUser || window.ATELIER_CURRENT_USER || null;
    }

    getVolumes() {
      return Array.isArray(this.volumes) ? this.volumes : [];
    }

    getQuota() {
      return this.quota || window.ATELIER_USER_QUOTA || null;
    }

    isLoggedIn() {
      return Boolean(window.IS_ADMIN || this.getCurrentUser());
    }

    async refreshIdentity() {
      if (!window.sys || !window.sys.api) return null;
      const res = await window.sys.api.get('get_current_user');
      if (res && res.success) {
        if (res.csrf_token && window.sys && window.sys.api && typeof window.sys.api.syncCsrfToken === 'function') {
          window.sys.api.syncCsrfToken(res.csrf_token);
        }
        this.currentUser = res.user || null;
        this.volumes = Array.isArray(res.mounted_volumes) ? res.mounted_volumes : [];
        this.quota = res.quota || null;
        this.storeDriver = res.store_driver || '';
        window.ATELIER_CURRENT_USER = this.currentUser;
        window.ATELIER_MOUNTED_VOLUMES = this.volumes;
        window.ATELIER_USER_QUOTA = this.quota;
        window.ATELIER_USER_PREFERENCES = (res.preferences && typeof res.preferences === 'object') ? res.preferences : {};
        if (res.desktop_config && typeof res.desktop_config === 'object') {
          window.ATELIER_DESKTOP_CONFIG = res.desktop_config;
        }
        window.IS_ADMIN = Boolean(res.is_admin);
        this.updateHeaderUserBadge();
        this.emitChange();
        if (window.sys && window.sys.desktopShortcuts && typeof window.sys.desktopShortcuts.render === 'function') {
          window.sys.desktopShortcuts.render();
        }
      }
      return res;
    }

    emitChange() {
      const payload = {
        user: this.currentUser,
        isAdmin: Boolean(window.IS_ADMIN),
        volumes: this.volumes
      };
      if (window.EventBus && typeof window.EventBus.emit === 'function') {
        window.EventBus.emit('volumes:changed', payload);
        window.EventBus.emit('auth:changed', payload);
      }
      if (window.sys && window.sys.events && window.sys.events !== window.EventBus && typeof window.sys.events.emit === 'function') {
        window.sys.events.emit('volumes:changed', payload);
      }
    }

    updateHeaderUserBadge() {
      const btnEl = document.getElementById('adminBtn');
      const iconEl = document.getElementById('adminBtnIcon');
      const textEl = document.getElementById('adminBtnText');
      if (!textEl) return;
      const user = this.getCurrentUser();
      if (user) {
        const label = user.display_name || user.username;
        if (iconEl) iconEl.textContent = window.IS_ADMIN ? '🛡️' : '👤';
        textEl.textContent = label;
        if (btnEl) {
          btnEl.classList.add('active');
          btnEl.title = `${label} (@${user.username} · ${user.role})`;
        }
      } else if (window.IS_ADMIN) {
        const label = t('nav.admin');
        if (iconEl) iconEl.textContent = '🔑';
        textEl.textContent = label;
        if (btnEl) {
          btnEl.classList.add('active');
          btnEl.title = label;
        }
      } else {
        const label = t('auth.sign_in_short');
        if (iconEl) iconEl.textContent = '🔑';
        textEl.textContent = label;
        if (btnEl) {
          btnEl.classList.remove('active');
          btnEl.title = label;
        }
      }
    }

    /**
     * Renders the "Mounted Volumes & Shares" strip inside an Explorer window.
     */
    renderExplorerMountsBar(barEl, currentDir, onNavigate) {
      if (!barEl) return;
      const volumes = this.getVolumes();
      const isLoggedIn = this.isLoggedIn();
      const canShareCurrent = Boolean(
        currentDir && isLoggedIn && (
          window.IS_ADMIN ||
          (this.currentUser && currentDir.startsWith(this.currentUser.home_dir || ('users/' + this.currentUser.username)))
        )
      );

      if (volumes.length === 0 && !canShareCurrent) {
        barEl.style.display = 'none';
        barEl.innerHTML = '';
        return;
      }

      barEl.style.display = 'flex';
      const normCur = String(currentDir || '').replace(/^\/+|\/+$/g, '');

      const pillsHtml = [
        `<button type="button" class="vol-pill ${normCur === '' ? 'active' : ''}" data-vol-path="">
          <span>💾</span><span>${escapeHtml(t('nav.root'))}</span>
        </button>`
      ];

      volumes.forEach((v) => {
        const vPath = String(v.path || '').replace(/^\/+|\/+$/g, '');
        const isActive = normCur === vPath || normCur.startsWith(vPath + '/');
        const permBadge = v.kind === 'shared'
          ? `<span class="vol-perm-badge ${v.permission === 'read' ? 'is-ro' : 'is-rw'}">${v.permission === 'read' ? 'R' : 'RW'}</span>`
          : '';
        const lockIcon = v.is_encrypted ? ' 🔐' : '';
        const titleTip = v.kind === 'shared'
          ? t('volumes.shared_by_tooltip', { owner: v.owner_name || v.owner_username, perm: v.permission })
          : t('volumes.home_tooltip');

        pillsHtml.push(`
          <button type="button" class="vol-pill ${isActive ? 'active' : ''}" data-vol-path="${escapeHtml(vPath)}" title="${escapeHtml(titleTip)}">
            <span>${escapeHtml(v.mount_icon || (v.kind === 'home' ? '🏠' : '💽'))}</span>
            <span>${escapeHtml(v.mount_name)}${lockIcon}</span>
            ${permBadge}
          </button>
        `);
      });

      const quota = this.getQuota();
      const quotaPillHtml = (quota && quota.is_limited) ? `
        <span class="vol-pill vol-quota-pill" style="cursor:default;pointer-events:none;font-size:0.74rem;gap:6px;" title="${escapeHtml(formatBytesCompact(quota.used_bytes) + ' / ' + formatBytesCompact(quota.quota_bytes))}">
          <span>📊</span>
          <span>${escapeHtml(formatBytesCompact(quota.used_bytes))} / ${escapeHtml(formatBytesCompact(quota.quota_bytes))}</span>
          <span style="display:inline-block;width:44px;height:5px;border-radius:99px;background:rgba(148,163,184,0.28);overflow:hidden;">
            <span style="display:block;height:100%;width:${Math.min(100, Number(quota.percent) || 0)}%;background:${quota.percent >= 90 ? '#ef4444' : (quota.percent >= 70 ? '#f59e0b' : '#22c55e')};"></span>
          </span>
        </span>
      ` : '';

      const shareBtnHtml = canShareCurrent ? `
        <button type="button" class="vol-pill vol-share-action" data-share-path="${escapeHtml(normCur)}" style="margin-left:${quotaPillHtml ? '6px' : 'auto'};">
          <span>🔗</span><span>${escapeHtml(t('shares.share_folder_btn'))}</span>
        </button>
      ` : '';

      barEl.innerHTML = `
        <div class="explorer-volumes-list" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; width:100%;">
          ${pillsHtml.join('')}
          ${quotaPillHtml ? `<span style="margin-left:auto;display:inline-flex;align-items:center;gap:6px;">${quotaPillHtml}${shareBtnHtml}</span>` : shareBtnHtml}
        </div>
      `;

      barEl.querySelectorAll('[data-vol-path]').forEach((btn) => {
        btn.addEventListener('click', () => {
          if (typeof onNavigate === 'function') {
            onNavigate(btn.dataset.volPath || '');
          }
        });
      });

      const shareBtn = barEl.querySelector('[data-share-path]');
      if (shareBtn) {
        shareBtn.addEventListener('click', () => {
          this.openShareDialog(shareBtn.dataset.sharePath);
        });
      }
    }

    /**
     * Opens the modal dialog to share a folder or file with another user/group (mounted disk) or via signed link.
     */
    async openShareDialog(folderPath, options = {}) {
      const cleanPath = String(folderPath || '').replace(/^\/+|\/+$/g, '');
      if (!cleanPath || !window.sys || !window.sys.api) return;
      const isFile = Boolean(options && options.isFile);
      const justCreatedE2eeUrl = (options && typeof options.justCreatedE2eeUrl === 'string') ? options.justCreatedE2eeUrl : '';
      const e2eeSvc = window.sys && window.sys.e2ee;
      const isE2eePath = Boolean(
        e2eeSvc &&
        typeof e2eeSvc.isE2eeActive === 'function' &&
        e2eeSvc.isE2eeActive() &&
        typeof e2eeSvc.isUserSpacePath === 'function' &&
        e2eeSvc.isUserSpacePath(cleanPath)
      );

      const [usersRes, groupsRes, sharesRes, linksRes] = await Promise.all([
        window.sys.api.get('list_users'),
        window.sys.api.get('list_groups'),
        window.sys.api.get('list_user_shares', { all: window.IS_ADMIN ? '1' : '0' }),
        window.sys.api.get('list_share_links')
      ]);

      const users = (usersRes && usersRes.success && Array.isArray(usersRes.users)) ? usersRes.users : [];
      const groups = (groupsRes && groupsRes.success && Array.isArray(groupsRes.groups)) ? groupsRes.groups : [];
      const existingShares = ((sharesRes && sharesRes.shares) || []).filter(s => String(s.source_path) === cleanPath);
      const existingLinks = ((linksRes && linksRes.links) || []).filter(l => String(l.target_path) === cleanPath && !l.revoked_at);

      const light = isLightTheme();
      const bg = light ? '#ffffff' : 'var(--window-bg, #1e293b)';
      const fg = light ? '#0f172a' : 'var(--text-main, #f8fafc)';
      const muted = light ? '#64748b' : 'var(--text-muted, #94a3b8)';
      const border = light ? 'rgba(15,23,42,0.14)' : 'rgba(255,255,255,0.12)';
      const inputBg = light ? '#f8fafc' : 'rgba(0,0,0,0.28)';

      const overlay = document.createElement('div');
      overlay.className = 'webos-share-modal-overlay';
      overlay.style.cssText = 'position:fixed;inset:0;z-index:100100;background:rgba(15,23,42,0.72);backdrop-filter:blur(8px);display:flex;align-items:center;justify-content:center;padding:16px;';

      const defaultMountName = cleanPath.split('/').pop() || cleanPath;
      const modal = document.createElement('div');
      modal.style.cssText = `width:640px;max-width:96vw;max-height:88vh;overflow-y:auto;background:${bg};color:${fg};border:1px solid ${border};border-radius:14px;box-shadow:0 24px 50px rgba(0,0,0,0.45);padding:20px;display:flex;flex-direction:column;gap:16px;`;

      const targetOptionsHtml = [
        ...users.map(u => `<option value="user:${u.id}">👤 ${escapeHtml(u.display_name || u.username)} (@${escapeHtml(u.username)})</option>`),
        ...groups.map(g => `<option value="group:${g.id}">👥 ${escapeHtml(g.display_name || g.name)}</option>`)
      ].join('');

      modal.innerHTML = `
        <div style="display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid ${border};padding-bottom:10px;">
          <div>
            <div style="font-weight:700;font-size:1rem;">🔗 ${escapeHtml(t('shares.modal_title'))}</div>
            <div style="font-size:0.78rem;color:${muted};font-family:monospace;">/${escapeHtml(cleanPath)}</div>
          </div>
          <button type="button" class="share-modal-close" style="background:none;border:none;color:${muted};font-size:1.3rem;cursor:pointer;">✕</button>
        </div>

        ${!isFile ? `
        <div style="display:flex;flex-direction:column;gap:10px;padding:12px;border:1px solid ${border};border-radius:10px;">
          <div style="font-weight:600;font-size:0.9rem;">💽 ${escapeHtml(t('shares.mount_section_title'))}</div>
          ${targetOptionsHtml ? `
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
              <select id="shareTargetSelect" style="padding:7px 9px;border-radius:7px;border:1px solid ${border};background:${inputBg};color:${fg};">
                ${targetOptionsHtml}
              </select>
              <select id="sharePermSelect" style="padding:7px 9px;border-radius:7px;border:1px solid ${border};background:${inputBg};color:${fg};">
                <option value="read">${escapeHtml(t('shares.perm_read'))}</option>
                <option value="write">${escapeHtml(t('shares.perm_write'))}</option>
              </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr auto;gap:8px;align-items:center;">
              <input type="text" id="shareMountNameInput" value="${escapeHtml(defaultMountName)}" placeholder="${escapeHtml(t('shares.mount_name_placeholder'))}" style="padding:7px 9px;border-radius:7px;border:1px solid ${border};background:${inputBg};color:${fg};" />
              <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.8rem;color:${muted};cursor:pointer;">
                <input type="checkbox" id="shareShowDesktop" checked />
                <span>${escapeHtml(t('shares.show_on_desktop'))}</span>
              </label>
            </div>
            <button type="button" id="shareCreateMountBtn" style="align-self:flex-start;padding:7px 14px;border-radius:7px;border:none;background:var(--accent,#4f46e5);color:#fff;font-weight:600;cursor:pointer;">
              ➕ ${escapeHtml(t('shares.add_mount_btn'))}
            </button>
          ` : `<div style="font-size:0.82rem;color:${muted};">${escapeHtml(t('shares.no_users_hint'))}</div>`}

          ${existingShares.length > 0 ? `
            <div style="display:flex;flex-direction:column;gap:6px;margin-top:6px;">
              ${existingShares.map(s => `
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 10px;border-radius:7px;background:${inputBg};font-size:0.82rem;">
                  <span>${escapeHtml(s.mount_icon || '💽')} <strong>${escapeHtml(s.mount_name)}</strong> → ${escapeHtml(s.target_label)} (${escapeHtml(s.permission)})</span>
                  <button type="button" class="share-revoke-mount-btn" data-id="${s.id}" style="padding:3px 8px;border-radius:5px;border:1px solid rgba(239,68,68,0.4);background:rgba(239,68,68,0.12);color:#ef4444;cursor:pointer;font-size:0.75rem;">${escapeHtml(t('shares.revoke_btn'))}</button>
                </div>
              `).join('')}
            </div>
          ` : ''}
        </div>
        ` : ''}

        <div style="display:flex;flex-direction:column;gap:10px;padding:12px;border:1px solid ${border};border-radius:10px;">
          <div style="font-weight:600;font-size:0.9rem;">🌐 ${escapeHtml(t('shares.link_section_title'))}</div>
          ${isE2eePath ? `
            <div style="padding:9px 11px;border-radius:8px;border:1px solid rgba(16,185,129,0.35);background:rgba(16,185,129,0.1);font-size:0.78rem;line-height:1.45;">
              <strong>🔐 ${escapeHtml(t('delivery.e2ee_zk_badge'))}</strong> — ${escapeHtml(t('delivery.e2ee_zk_share_banner'))}
            </div>
          ` : ''}
          ${justCreatedE2eeUrl ? `
            <div style="padding:10px 12px;border-radius:8px;border:1px solid rgba(14,165,233,0.45);background:rgba(14,165,233,0.1);display:flex;flex-direction:column;gap:6px;">
              <div style="font-size:0.78rem;font-weight:700;">🔑 ${escapeHtml(t('delivery.e2ee_zk_once_title'))}</div>
              <div style="display:flex;gap:6px;align-items:center;">
                <input type="text" readonly id="shareJustCreatedE2eeUrl" value="${escapeHtml(justCreatedE2eeUrl)}" style="flex:1;padding:6px 8px;border-radius:6px;border:1px solid ${border};background:${bg};color:${fg};font-family:monospace;font-size:0.74rem;" />
                <button type="button" id="shareCopyJustCreatedE2eeBtn" style="padding:6px 10px;border-radius:6px;border:none;background:#0ea5e9;color:#fff;font-weight:600;cursor:pointer;font-size:0.78rem;">📋 ${escapeHtml(t('delivery.copy_btn'))}</button>
              </div>
              <div style="font-size:0.73rem;color:${muted};">${escapeHtml(t('delivery.e2ee_zk_once_warning'))}</div>
            </div>
          ` : ''}
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <input type="password" id="shareLinkPassInput" placeholder="${escapeHtml(t('shares.link_password_placeholder'))}" style="padding:7px 9px;border-radius:7px;border:1px solid ${border};background:${inputBg};color:${fg};" />
            <select id="shareLinkExpireSelect" style="padding:7px 9px;border-radius:7px;border:1px solid ${border};background:${inputBg};color:${fg};">
              <option value="0">${escapeHtml(t('shares.expire_never'))}</option>
              <option value="86400">24h</option>
              <option value="604800">7d</option>
              <option value="2592000">30d</option>
            </select>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <select id="shareLinkModeSelect" style="padding:7px 9px;border-radius:7px;border:1px solid ${border};background:${inputBg};color:${fg};">
              ${!isE2eePath ? `<option value="read">👁️ ${escapeHtml(t('shares.link_mode_read'))}</option>` : ''}
              ${(!isFile || isE2eePath) ? `<option value="gallery" ${isE2eePath ? 'selected' : ''}>${isE2eePath ? '🔐' : '🖼️'} ${escapeHtml(isE2eePath ? t('delivery.e2ee_zk_mode_option') : t('shares.link_mode_gallery'))}</option>` : ''}
              ${!isFile && !isE2eePath ? `<option value="drop">📥 ${escapeHtml(t('shares.link_mode_drop'))}</option>` : ''}
            </select>
            <input type="number" id="shareLinkMaxDownloadsInput" min="1" step="1" placeholder="${escapeHtml(t('shares.link_max_downloads_placeholder'))}" style="padding:7px 9px;border-radius:7px;border:1px solid ${border};background:${inputBg};color:${fg};" />
          </div>

          <div id="shareDeliveryOptionsBox" style="display:none;flex-direction:column;gap:8px;padding:10px;border-radius:8px;border:1px solid ${border};background:${inputBg};">
            <div style="font-size:0.78rem;font-weight:700;color:${fg};">📸 ${escapeHtml(t('delivery.options_title'))}</div>
            <div style="display:grid;grid-template-columns:${isE2eePath ? '1fr' : '1fr 1fr'};gap:8px;">
              <select id="shareDeliveryLayoutSelect" style="padding:6px 8px;border-radius:7px;border:1px solid ${border};background:${bg};color:${fg};font-size:0.8rem;">
                <option value="mosaic">▦ ${escapeHtml(t('delivery.layout_mosaic'))}</option>
                <option value="polaroid">🖼️ ${escapeHtml(t('delivery.layout_polaroid'))}</option>
                <option value="cinema">🎬 ${escapeHtml(t('delivery.layout_cinema'))}</option>
              </select>
              ${!isE2eePath ? `
              <select id="shareDeliveryWmPosSelect" style="padding:6px 8px;border-radius:7px;border:1px solid ${border};background:${bg};color:${fg};font-size:0.8rem;">
                <option value="diagonal">${escapeHtml(t('delivery.wm_pos_diagonal'))}</option>
                <option value="tiled">${escapeHtml(t('delivery.wm_pos_tiled'))}</option>
                <option value="center">${escapeHtml(t('delivery.wm_pos_center'))}</option>
                <option value="bottom_right">${escapeHtml(t('delivery.wm_pos_bottom_right'))}</option>
              </select>
              ` : ''}
            </div>
            ${!isE2eePath ? `
            <div style="display:grid;grid-template-columns:2fr 1fr;gap:8px;">
              <input type="text" id="shareDeliveryWmText" maxlength="120" placeholder="${escapeHtml(t('delivery.wm_text_placeholder'))}" style="padding:6px 8px;border-radius:7px;border:1px solid ${border};background:${bg};color:${fg};font-size:0.8rem;" />
              <input type="number" id="shareDeliveryWmOpacity" min="10" max="90" value="35" title="${escapeHtml(t('delivery.wm_opacity_label'))}" style="padding:6px 8px;border-radius:7px;border:1px solid ${border};background:${bg};color:${fg};font-size:0.8rem;" />
            </div>
            ` : ''}
            <input type="text" id="shareDeliveryClientMsg" maxlength="500" placeholder="${escapeHtml(t('delivery.client_msg_placeholder'))}" style="padding:6px 8px;border-radius:7px;border:1px solid ${border};background:${bg};color:${fg};font-size:0.8rem;" />
            <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:0.78rem;color:${fg};">
              <label style="display:inline-flex;align-items:center;gap:5px;cursor:pointer;">
                <input type="checkbox" id="shareDeliveryAllowProofing" checked />
                <span>${escapeHtml(t('delivery.allow_proofing_label'))}</span>
              </label>
              ${!isE2eePath ? `
              <label style="display:inline-flex;align-items:center;gap:5px;cursor:pointer;">
                <input type="checkbox" id="shareDeliveryAllowHd" checked />
                <span>${escapeHtml(t('delivery.allow_hd_label'))}</span>
              </label>
              ` : ''}
            </div>
          </div>

          <button type="button" id="shareCreateLinkBtn" style="align-self:flex-start;padding:7px 14px;border-radius:7px;border:none;background:#0ea5e9;color:#fff;font-weight:600;cursor:pointer;">
            ${isE2eePath ? '🔐' : '🔗'} ${escapeHtml(t('shares.create_link_btn'))}
          </button>

          ${existingLinks.length > 0 ? `
            <div style="display:flex;flex-direction:column;gap:6px;margin-top:6px;">
              ${existingLinks.map(l => {
                const cachedK = l.is_e2ee_share ? (this._ephemeralE2eeShareKeys.get(Number(l.id)) || '') : '';
                const baseLinkUrl = l.mode === 'gallery'
                  ? `${window.location.origin}${window.location.pathname.replace(/\/[^/]*$/, '')}/s/${encodeURIComponent(l.token)}`
                  : `${window.location.origin}${window.location.pathname}?share=${encodeURIComponent(l.token)}`;
                const url = cachedK ? `${baseLinkUrl}#k=${cachedK}` : baseLinkUrl;
                const modeTag = l.is_e2ee_share
                  ? `🔐 ZK · ${l.delivery_layout || 'mosaic'}`
                  : (l.mode === 'drop' ? '📥 drop' : (l.mode === 'gallery' ? `🖼️ ${l.delivery_layout || 'gallery'}` : '👁️ read'));
                const dlBadge = l.max_downloads ? ` · ${escapeHtml(t('shares.link_downloads_badge', { used: l.download_count || 0, max: l.max_downloads }))}` : '';
                const hdBadge = (!l.is_e2ee_share && l.mode === 'gallery' && !Number(l.allow_hd_download ?? 1)) ? ' · 🛡️' : '';
                const expBadge = l.expires_at ? ` · ⏱️ ${new Date(l.expires_at * 1000).toLocaleDateString()}` : '';
                const missingKey = Boolean(l.is_e2ee_share && !cachedK);
                return `
                  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 10px;border-radius:7px;background:${inputBg};font-size:0.78rem;">
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${l.has_password ? '🔒 ' : (l.is_e2ee_share ? '🔐 ' : '🔗 ')}<code>${l.mode === 'gallery' ? '/s/' : '?share='}${escapeHtml(l.token.slice(0, 12))}…${l.is_e2ee_share ? '#k=…' : ''}</code> <span style="opacity:0.75;">[${modeTag}${hdBadge}${dlBadge}${expBadge}]</span></span>
                    <div style="display:flex;gap:6px;flex-shrink:0;">
                      ${l.mode === 'gallery' ? `<button type="button" class="share-proofing-review-btn" data-id="${l.id}" title="${escapeHtml(t('delivery.review_proofing_btn'))}" style="padding:3px 8px;border-radius:5px;border:1px solid ${border};background:transparent;color:${fg};cursor:pointer;font-size:0.75rem;">❤️ ${escapeHtml(t('delivery.review_short_btn'))}</button>` : ''}
                      ${missingKey
                        ? `<span title="${escapeHtml(t('delivery.e2ee_key_not_stored_hint'))}" style="padding:3px 7px;border-radius:5px;border:1px solid ${border};opacity:0.6;font-size:0.72rem;cursor:help;">🔑 #k?</span>`
                        : `<button type="button" class="share-copy-link-btn" data-url="${escapeHtml(url)}" style="padding:3px 8px;border-radius:5px;border:1px solid ${border};background:transparent;color:${fg};cursor:pointer;font-size:0.75rem;">📋</button>`}
                      <button type="button" class="share-revoke-link-btn" data-id="${l.id}" style="padding:3px 8px;border-radius:5px;border:1px solid rgba(239,68,68,0.4);background:rgba(239,68,68,0.12);color:#ef4444;cursor:pointer;font-size:0.75rem;">${escapeHtml(t('shares.revoke_btn'))}</button>
                    </div>
                  </div>
                `;
              }).join('')}
            </div>
          ` : ''}
        </div>
      `;

      overlay.appendChild(modal);
      document.body.appendChild(overlay);

      const close = () => overlay.remove();
      modal.querySelector('.share-modal-close')?.addEventListener('click', close);
      overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });

      modal.querySelector('#shareCreateMountBtn')?.addEventListener('click', async () => {
        const rawTarget = modal.querySelector('#shareTargetSelect')?.value || '';
        const [targetType, targetId] = rawTarget.split(':');
        const permission = modal.querySelector('#sharePermSelect')?.value || 'read';
        const mountName = modal.querySelector('#shareMountNameInput')?.value || defaultMountName;
        const showOnDesktop = Boolean(modal.querySelector('#shareShowDesktop')?.checked);

        const res = await window.sys.api.post('create_user_share', {
          source_path: cleanPath,
          target_type: targetType,
          target_id: parseInt(targetId, 10),
          permission,
          mount_name: mountName,
          show_on_desktop: showOnDesktop ? 1 : 0
        });
        if (res && res.success) {
          showToast('success', t('shares.mount_created_toast'));
          close();
          await this.refreshIdentity();
          this.openShareDialog(cleanPath);
        } else {
          showToast('error', (res && res.error) || t('shares.action_error'));
        }
      });

      modal.querySelectorAll('.share-revoke-mount-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const res = await window.sys.api.post('revoke_user_share', { share_id: parseInt(btn.dataset.id, 10) });
          if (res && res.success) {
            showToast('info', t('shares.revoked_toast'));
            close();
            await this.refreshIdentity();
            this.openShareDialog(cleanPath);
          }
        });
      });

      const modeSelect = modal.querySelector('#shareLinkModeSelect');
      const deliveryBox = modal.querySelector('#shareDeliveryOptionsBox');
      const syncDeliveryBox = () => {
        if (deliveryBox && modeSelect) {
          deliveryBox.style.display = modeSelect.value === 'gallery' ? 'flex' : 'none';
        }
      };
      modeSelect?.addEventListener('change', syncDeliveryBox);
      syncDeliveryBox();

      modal.querySelector('#shareCopyJustCreatedE2eeBtn')?.addEventListener('click', () => {
        const inp = modal.querySelector('#shareJustCreatedE2eeUrl');
        const val = inp ? inp.value : justCreatedE2eeUrl;
        if (val && navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(val).then(() => showToast('success', t('shares.link_copied')));
        }
      });

      modal.querySelector('#shareCreateLinkBtn')?.addEventListener('click', async () => {
        const btn = modal.querySelector('#shareCreateLinkBtn');
        const password = modal.querySelector('#shareLinkPassInput')?.value || '';
        const ttl = parseInt(modal.querySelector('#shareLinkExpireSelect')?.value || '0', 10);
        const mode = isE2eePath ? 'gallery' : (modal.querySelector('#shareLinkModeSelect')?.value || 'read');
        const maxDlRaw = modal.querySelector('#shareLinkMaxDownloadsInput')?.value || '';
        const maxDownloads = parseInt(maxDlRaw, 10) > 0 ? parseInt(maxDlRaw, 10) : null;
        const expiresAt = ttl > 0 ? Math.floor(Date.now() / 1000) + ttl : null;
        const linkPayload = {
          target_path: cleanPath,
          password,
          mode,
          max_downloads: maxDownloads,
          expires_at: expiresAt
        };
        if (mode === 'gallery') {
          linkPayload.delivery_layout = modal.querySelector('#shareDeliveryLayoutSelect')?.value || 'mosaic';
          linkPayload.client_message = modal.querySelector('#shareDeliveryClientMsg')?.value.trim() || '';
          linkPayload.allow_proofing = modal.querySelector('#shareDeliveryAllowProofing')?.checked ? 1 : 0;
          if (!isE2eePath) {
            linkPayload.watermark_text = modal.querySelector('#shareDeliveryWmText')?.value.trim() || '';
            linkPayload.watermark_position = modal.querySelector('#shareDeliveryWmPosSelect')?.value || 'diagonal';
            linkPayload.watermark_opacity = parseInt(modal.querySelector('#shareDeliveryWmOpacity')?.value || '35', 10) || 35;
            linkPayload.allow_hd_download = modal.querySelector('#shareDeliveryAllowHd')?.checked ? 1 : 0;
          } else {
            linkPayload.allow_hd_download = 1;
          }
        }

        let shareKeyB64Url = '';
        if (isE2eePath && e2eeSvc && typeof e2eeSvc.createShareKeyringForPath === 'function') {
          if (btn) btn.disabled = true;
          try {
            const kr = await e2eeSvc.createShareKeyringForPath(cleanPath);
            linkPayload.e2ee_keyring = kr.keyringBlob;
            shareKeyB64Url = kr.shareKeyB64Url;
          } catch (e) {
            if (btn) btn.disabled = false;
            showToast('error', (e && e.message) || t('delivery.e2ee_keyring_create_error'));
            return;
          }
          if (btn) btn.disabled = false;
        }

        const res = await window.sys.api.post('create_share_link', linkPayload);
        if (res && res.success && res.link) {
          const baseShareUrl = mode === 'gallery'
            ? `${window.location.origin}${window.location.pathname.replace(/\/[^/]*$/, '')}/s/${encodeURIComponent(res.link.token)}`
            : `${window.location.origin}${window.location.pathname}?share=${encodeURIComponent(res.link.token)}`;
          const shareUrl = shareKeyB64Url ? `${baseShareUrl}#k=${shareKeyB64Url}` : baseShareUrl;
          if (shareKeyB64Url && res.link.id) {
            this._ephemeralE2eeShareKeys.set(Number(res.link.id), shareKeyB64Url);
          }
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(shareUrl).catch(() => {});
          }
          showToast('success', t('shares.link_created_copied'));
          close();
          this.openShareDialog(cleanPath, shareKeyB64Url ? { ...options, justCreatedE2eeUrl: shareUrl } : options);
        } else {
          showToast('error', (res && res.error) || t('shares.action_error'));
        }
      });

      modal.querySelectorAll('.share-proofing-review-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          this.openProofingSummaryDialog(parseInt(btn.dataset.id, 10), () => {
            close();
            this.openShareDialog(cleanPath, options);
          });
        });
      });

      modal.querySelectorAll('.share-copy-link-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(btn.dataset.url).then(() => showToast('success', t('shares.link_copied')));
          }
        });
      });

      modal.querySelectorAll('.share-revoke-link-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const res = await window.sys.api.post('revoke_share_link', { link_id: parseInt(btn.dataset.id, 10) });
          if (res && res.success) {
            showToast('info', t('shares.revoked_toast'));
            close();
            this.openShareDialog(cleanPath);
          }
        });
      });
    }

    /**
     * Opens the photographer/studio Proofing Review Dialog for a Client Delivery Gallery link.
     * Displays client favorites, ratings, timestamped comments, Lightroom filter copy, and 1-click HD unlock.
     */
    async openProofingSummaryDialog(linkId, onUpdated = null) {
      if (!linkId || !window.sys || !window.sys.api) return;
      const res = await window.sys.api.get('delivery_get_proofing_summary', { link_id: linkId });
      if (!res || !res.success) {
        showToast('error', (res && res.error) || t('shares.action_error'));
        return;
      }

      const ov = document.createElement('div');
      ov.style.cssText = 'position:fixed;inset:0;z-index:100200;background:rgba(15,23,42,0.75);backdrop-filter:blur(8px);display:flex;align-items:center;justify-content:center;padding:16px;';

      const box = document.createElement('div');
      box.style.cssText = 'width:620px;max-width:96vw;max-height:86vh;overflow-y:auto;background:var(--window-bg);color:var(--text-main);border:1px solid var(--border-color);border-radius:14px;padding:20px;display:flex;flex-direction:column;gap:14px;box-shadow:0 24px 50px rgba(0,0,0,0.45);';

      const favs = Array.isArray(res.favorites) ? res.favorites : [];
      const comments = Array.isArray(res.comments) ? res.comments : [];
      const subs = Array.isArray(res.submissions) ? res.submissions : [];

      box.innerHTML = `
        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--border-color);padding-bottom:10px;">
          <div>
            <div style="font-weight:700;font-size:1rem;">❤️ ${escapeHtml(t('delivery.review_modal_title'))} — ${escapeHtml(res.label || '')}</div>
            <div style="font-size:0.76rem;color:var(--text-muted);">${escapeHtml(t('delivery.review_stats', { favs: favs.length, comments: comments.length }))}</div>
          </div>
          <button type="button" id="pfReviewClose" style="background:none;border:none;color:var(--text-muted);font-size:1.3rem;cursor:pointer;">✕</button>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;padding:10px 12px;border-radius:9px;border:1px solid var(--border-color);background:var(--bg-card);">
          <button type="button" id="pfToggleHdBtn" style="padding:6px 12px;border-radius:7px;border:none;background:${res.allow_hd_download ? '#16a34a' : 'var(--accent-primary)'};color:#fff;font-weight:600;font-size:0.79rem;cursor:pointer;">
            ${res.allow_hd_download ? '🔓 ' + escapeHtml(t('delivery.hd_currently_unlocked')) : '🔑 ' + escapeHtml(t('delivery.unlock_hd_now_btn'))}
          </button>
          <button type="button" id="pfToggleLockBtn" style="padding:6px 12px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-weight:600;font-size:0.79rem;cursor:pointer;">
            ${res.proofing_locked ? '🔓 ' + escapeHtml(t('delivery.unlock_proofing_btn')) : '🔒 ' + escapeHtml(t('delivery.lock_proofing_btn'))}
          </button>
          ${res.lightroom_filter ? `
            <button type="button" id="pfCopyLightroomBtn" style="padding:6px 12px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-weight:600;font-size:0.79rem;cursor:pointer;">
              📋 ${escapeHtml(t('delivery.copy_lightroom_btn'))}
            </button>
          ` : ''}
        </div>

        ${subs.length > 0 ? `
          <div style="padding:10px 12px;border-radius:9px;border:1px solid rgba(34,197,94,0.35);background:rgba(34,197,94,0.1);font-size:0.8rem;">
            <div style="font-weight:700;margin-bottom:4px;">✅ ${escapeHtml(t('delivery.submissions_title'))}</div>
            ${subs.map(s => `<div><strong>${escapeHtml(s.client_name || 'Client')}</strong> (${new Date((s.created_at || 0) * 1000).toLocaleString()})${s.note ? ' — ' + escapeHtml(s.note) : ''}</div>`).join('')}
          </div>
        ` : ''}

        <div>
          <div style="font-weight:700;font-size:0.84rem;margin-bottom:6px;">❤️ ${escapeHtml(t('delivery.favorites_list_title'))} (${favs.length})</div>
          ${favs.length === 0
            ? `<div style="font-size:0.8rem;color:var(--text-muted);">${escapeHtml(t('delivery.empty_favorites'))}</div>`
            : `<div style="display:flex;flex-wrap:wrap;gap:6px;">
                ${favs.map(f => `<span style="padding:4px 9px;border-radius:99px;border:1px solid var(--border-color);background:var(--bg-card);font-size:0.76rem;font-family:monospace;">${escapeHtml(f.name)}${f.rating > 0 ? ' · ' + '★'.repeat(f.rating) : ''}</span>`).join('')}
              </div>`}
        </div>

        <div>
          <div style="font-weight:700;font-size:0.84rem;margin-bottom:6px;">💬 ${escapeHtml(t('delivery.comments_title'))} (${comments.length})</div>
          ${comments.length === 0
            ? `<div style="font-size:0.8rem;color:var(--text-muted);">${escapeHtml(t('delivery.no_comments'))}</div>`
            : `<div style="display:flex;flex-direction:column;gap:6px;">
                ${comments.map(c => `
                  <div style="padding:8px 10px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-card);font-size:0.8rem;">
                    <div style="font-size:0.72rem;color:var(--text-muted);margin-bottom:3px;"><code>${escapeHtml(c.name)}</code> · <strong>${escapeHtml(c.client_name || 'Client')}</strong> · ${new Date((c.created_at || 0) * 1000).toLocaleString()}</div>
                    <div>${escapeHtml(c.comment)}</div>
                  </div>
                `).join('')}
              </div>`}
        </div>
      `;

      ov.appendChild(box);
      document.body.appendChild(ov);
      const closeOv = () => ov.remove();
      box.querySelector('#pfReviewClose')?.addEventListener('click', closeOv);
      ov.addEventListener('click', (e) => { if (e.target === ov) closeOv(); });

      box.querySelector('#pfCopyLightroomBtn')?.addEventListener('click', () => {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(res.lightroom_filter).then(() => showToast('success', t('delivery.lightroom_copied_toast')));
        }
      });

      box.querySelector('#pfToggleHdBtn')?.addEventListener('click', async () => {
        const nextHd = res.allow_hd_download ? 0 : 1;
        const up = await window.sys.api.post('delivery_update_settings', { link_id: linkId, allow_hd_download: nextHd });
        if (up && up.success) {
          showToast('success', t('delivery.settings_updated_toast'));
          closeOv();
          if (typeof onUpdated === 'function') onUpdated();
        }
      });

      box.querySelector('#pfToggleLockBtn')?.addEventListener('click', async () => {
        const nextLock = res.proofing_locked ? 0 : 1;
        const up = await window.sys.api.post('delivery_update_settings', { link_id: linkId, proofing_locked: nextLock });
        if (up && up.success) {
          showToast('success', t('delivery.settings_updated_toast'));
          closeOv();
          if (typeof onUpdated === 'function') onUpdated();
        }
      });
    }

    /**
     * Handles incoming `?share=<token>` links on page boot.
     */
    async checkIncomingShareLink() {
      if (!window.location || !window.location.search || !window.sys || !window.sys.api) return;
      const params = new URLSearchParams(window.location.search);
      const token = params.get('share');
      if (!token) return;

      let res = await window.sys.api.post('access_share_link', { token });
      if (res && res.requires_password) {
        const promptFn = window.sys.dialog && typeof window.sys.dialog.prompt === 'function'
          ? () => window.sys.dialog.prompt({ title: t('shares.link_password_prompt_title'), message: t('shares.link_password_prompt_msg') })
          : () => Promise.resolve(window.prompt(t('shares.link_password_prompt_msg')));
        const pwd = await promptFn();
        if (!pwd) return;
        res = await window.sys.api.post('access_share_link', { token, password: pwd });
      }

      if (res && res.success && res.target_path) {
        showToast('success', t('shares.link_opened_toast', { label: res.label || res.target_path }));
        setTimeout(() => {
          if (window.explorerApp && typeof window.explorerApp.open === 'function') {
            window.explorerApp.open({ dir: res.target_path });
          }
        }, 250);
      } else if (res && res.error) {
        showToast('error', res.error);
      }
    }
  }

  const service = new ShareVolumesService();
  window.ShareVolumesService = ShareVolumesService;
  window.sys.shares = service;

  if (document && typeof document.addEventListener === 'function') {
    const boot = () => {
      service.updateHeaderUserBadge();
      service.checkIncomingShareLink();
      if (window.EventBus && typeof window.EventBus.on === 'function') {
        window.EventBus.on('locale:changed', () => service.updateHeaderUserBadge());
        window.EventBus.on('auth:changed', () => service.updateHeaderUserBadge());
      }
    };
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', boot);
    } else {
      boot();
    }
  }
})(window, document);
