/**
 * Atelier WebOS - Desktop Shortcuts Manager
 * Handles desktop icons grid, drag-and-drop creation, context menus, and persistence.
 */

(function (window, document) {
  'use strict';

  class DesktopShortcutsManager {
    constructor() {
      this.container = null;
      this.surface = null;
      this.selectedIds = new Set();
      this.gridCellW = 98;
      this.gridCellH = 104;
      this.gridPad = 16;
      this.positions = {};
    }

    t(key, params) {
      if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
        return window.I18nEngine.t(key, params);
      }
      return key;
    }

    _getScope() {
      const u = window.ATELIER_CURRENT_USER;
      if (u && u.username) return 'user_' + String(u.username).toLowerCase();
      if (window.IS_ADMIN) return 'admin';
      return 'guest';
    }

    _getHomeDir() {
      const u = window.ATELIER_CURRENT_USER;
      if (u && u.username) return String(u.home_dir || ('users/' + u.username)).replace(/^\/+|\/+$/g, '');
      if (window.IS_ADMIN) return String(window.ATELIER_USER_HOME || 'users/admin').replace(/^\/+|\/+$/g, '');
      return '';
    }

    loadPositions() {
      const key = `${this._getScope()}_icon_positions`;
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.getAppData === 'function') {
          const val = window.sys.storage.getAppData('desktop_grid', key);
          if (val && typeof val === 'object') { this.positions = val; return; }
        }
      } catch (e) {}
      try {
        const raw = window.localStorage && window.localStorage.getItem('atelier_dg_' + key);
        if (raw) { this.positions = JSON.parse(raw) || {}; return; }
      } catch (e) {}
      this.positions = {};
    }

    savePositions() {
      const key = `${this._getScope()}_icon_positions`;
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.setAppData === 'function') {
          window.sys.storage.setAppData('desktop_grid', key, this.positions);
          return;
        }
      } catch (e) {}
      try {
        if (window.localStorage) window.localStorage.setItem('atelier_dg_' + key, JSON.stringify(this.positions));
      } catch (e) {}
    }

    resetGridPositions() {
      this.positions = {};
      this.savePositions();
      this.render();
    }

    canEditShortcuts() {
      return Boolean(
        window.IS_ADMIN ||
        (window.ATELIER_CURRENT_USER && (window.ATELIER_CURRENT_USER.id || window.ATELIER_CURRENT_USER.username)) ||
        (window.desktop && window.desktop.state && window.desktop.state.isAdmin)
      );
    }

    init() {
      this.container = document.getElementById('desktopShortcuts');
      this.surface = document.getElementById('desktopSurface');
      this.loadPositions();

      // Server-authoritative desktop shortcuts (do NOT let stale/guest localStorage overwrite admin config)
      this.render();
      this.initDropZone();
      this.initContextMenu();
      this.initDesktopSurfaceInteractions();

      if (window.EventBus && typeof window.EventBus.on === 'function') {
        window.EventBus.on('volumes:changed', () => this.render());
        window.EventBus.on('auth:changed', () => {
          this.selectedIds.clear();
          this.loadPositions();
          this.render();
        });
      }
    }

    getEffectiveShortcuts() {
      const config = window.ATELIER_DESKTOP_CONFIG || {};
      const baseShortcuts = (config.shortcuts || []).filter(s => s.enabled !== false);
      const mountedVolumes = Array.isArray(window.ATELIER_MOUNTED_VOLUMES)
        ? window.ATELIER_MOUNTED_VOLUMES.filter(v => v && v.show_on_desktop !== false)
        : [];

      const volumeShortcuts = mountedVolumes.map(v => ({
        id: v.id || `vol-${v.path}`,
        type: 'volume',
        kind: v.kind || 'shared',
        name: v.mount_name || v.path,
        icon: v.mount_icon || (v.kind === 'home' ? '🏠' : '💽'),
        path: v.path,
        permission: v.permission || 'read',
        ownerName: v.owner_name || v.owner_username || '',
        isEncrypted: Boolean(v.is_encrypted)
      }));

      return [...baseShortcuts, ...volumeShortcuts];
    }

    render() {
      if (!this.container) this.container = document.getElementById('desktopShortcuts');
      if (!this.container) return;

      const shortcuts = this.getEffectiveShortcuts();

      if (shortcuts.length === 0) {
        this.container.innerHTML = '';
        return;
      }

      const appMgr = window.sys && window.sys.appManager;

      this.container.innerHTML = shortcuts.map(shortcut => {
        const type = shortcut.type || 'app';
        let label = shortcut.name || shortcut.defaultName || shortcut.appId || 'Raccourci';

        if (shortcut.nameKey && window.sys && window.sys.i18n) {
          const trans = window.sys.i18n.t(shortcut.nameKey);
          if (trans && trans !== shortcut.nameKey) label = trans;
        } else if (type === 'app' && appMgr && shortcut.appId) {
          label = appMgr.getAppTitle(shortcut.appId);
        }

        let iconContent = '';
        let extraBadge = '';
        let tooltip = label;
        if (type === 'volume') {
          iconContent = this.escapeHtml(shortcut.icon || '💽');
          const permTag = shortcut.kind === 'shared'
            ? (shortcut.permission === 'read' ? 'R' : 'RW')
            : '';
          extraBadge = permTag
            ? `<span class="desktop-shortcut-badge" style="font-size:0.62rem;font-weight:700;padding:1px 4px;border-radius:4px;background:${shortcut.permission === 'read' ? '#0ea5e9' : '#22c55e'};color:#fff;">${permTag}</span>`
            : '';
          if (shortcut.isEncrypted) {
            extraBadge += `<span class="desktop-shortcut-badge" style="left:4px;right:auto;">🔐</span>`;
          }
          if (shortcut.kind === 'shared' && shortcut.ownerName) {
            tooltip = `${label} (${shortcut.ownerName} · ${shortcut.permission})`;
          }
        } else if (type === 'folder') {
          if (shortcut.cover_url) {
            iconContent = `<img src="${this.escapeHtml(shortcut.cover_url)}" class="desktop-shortcut-thumb" alt="${this.escapeHtml(label)}" /><span class="desktop-shortcut-badge">📁</span>`;
          } else {
            iconContent = this.escapeHtml(shortcut.icon || '📁');
          }
        } else if (type === 'file') {
          if (shortcut.thumb_url) {
            iconContent = `<img src="${this.escapeHtml(shortcut.thumb_url)}" class="desktop-shortcut-thumb" alt="${this.escapeHtml(label)}" />`;
          } else {
            const fallbackIcon = window.IconHelper ? window.IconHelper.getFileIcon(shortcut) : '📄';
            iconContent = this.escapeHtml(shortcut.icon || fallbackIcon);
          }
        } else {
          iconContent = (appMgr && typeof appMgr.getAppIcon === 'function' && shortcut.appId)
            ? appMgr.getAppIcon(shortcut.appId)
            : this.escapeHtml(shortcut.icon || '🗔');
        }

        const customPos = this.positions && this.positions[shortcut.id];
        const posStyle = (customPos && typeof customPos.col === 'number' && typeof customPos.row === 'number')
          ? ` style="position:absolute;left:${this.gridPad + customPos.col * this.gridCellW}px;top:${this.gridPad + customPos.row * this.gridCellH}px;"`
          : '';
        const isSel = this.selectedIds.has(shortcut.id);

        return `
          <button type="button" class="desktop-shortcut-card ${type === 'volume' ? 'desktop-volume-card' : ''} ${isSel ? 'is-selected' : ''}" data-shortcut-id="${this.escapeHtml(shortcut.id)}" data-shortcut-type="${this.escapeHtml(type)}" title="${this.escapeHtml(tooltip)}"${posStyle}>
            <div class="desktop-shortcut-icon">${iconContent}${extraBadge}</div>
            <span class="desktop-shortcut-label">${this.escapeHtml(label)}</span>
          </button>
        `;
      }).join('');

      const hasFreePos = Object.keys(this.positions || {}).length > 0;
      this.container.classList.toggle('is-free-grid', hasFreePos);

      this.container.querySelectorAll('.desktop-shortcut-card').forEach(card => {
        const id = card.dataset.shortcutId;
        const shortcut = shortcuts.find(s => s.id === id);
        if (!shortcut) return;

        let didDragIcon = false;
        let ptrDown = false;
        let startX = 0, startY = 0;

        card.addEventListener('pointerdown', (e) => {
          if (e.button !== 0) return;
          ptrDown = true;
          didDragIcon = false;
          startX = e.clientX;
          startY = e.clientY;
        });

        card.addEventListener('pointermove', (e) => {
          if (!ptrDown) return;
          if (!didDragIcon && (Math.abs(e.clientX - startX) > 6 || Math.abs(e.clientY - startY) > 6)) {
            didDragIcon = true;
            card.classList.add('is-dragging-icon');
            card.setPointerCapture?.(e.pointerId);
          }
          if (didDragIcon && this.surface) {
            const rect = this.surface.getBoundingClientRect();
            const relX = Math.max(0, e.clientX - rect.left - this.gridCellW / 2);
            const relY = Math.max(0, e.clientY - rect.top - this.gridCellH / 2);
            card.style.position = 'absolute';
            card.style.left = `${relX}px`;
            card.style.top = `${relY}px`;
          }
        });

        const endIconDrag = (e) => {
          if (!ptrDown) return;
          ptrDown = false;
          if (didDragIcon && this.surface) {
            card.classList.remove('is-dragging-icon');
            card.releasePointerCapture?.(e.pointerId);
            const rect = this.surface.getBoundingClientRect();
            const col = Math.max(0, Math.round((e.clientX - rect.left - this.gridPad - this.gridCellW / 2) / this.gridCellW));
            const row = Math.max(0, Math.round((e.clientY - rect.top - this.gridPad - this.gridCellH / 2) / this.gridCellH));
            this.positions[id] = { col, row };
            this.savePositions();
            card.style.position = 'absolute';
            card.style.left = `${this.gridPad + col * this.gridCellW}px`;
            card.style.top = `${this.gridPad + row * this.gridCellH}px`;
            this.container.classList.add('is-free-grid');
          }
        };
        card.addEventListener('pointerup', endIconDrag);
        card.addEventListener('pointercancel', endIconDrag);

        card.addEventListener('click', (e) => {
          e.stopPropagation();
          if (didDragIcon) {
            didDragIcon = false;
            return;
          }
          if (e.ctrlKey || e.metaKey) {
            if (this.selectedIds.has(id)) this.selectedIds.delete(id);
            else this.selectedIds.add(id);
            card.classList.toggle('is-selected', this.selectedIds.has(id));
            return;
          }
          this.selectedIds.clear();
          this.container.querySelectorAll('.desktop-shortcut-card.is-selected').forEach(c => c.classList.remove('is-selected'));
          this.launch(shortcut);
        });

        card.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') {
            e.stopPropagation();
            this.launch(shortcut);
          }
        });
      });
    }

    launch(shortcut) {
      if (!shortcut) return;
      const type = shortcut.type || 'app';

      if (type === 'app') {
        if (shortcut.appId === 'explorer' && window.explorerApp && typeof window.explorerApp.open === 'function') {
          window.explorerApp.open();
          return;
        }
        const appMgr = window.sys && window.sys.appManager;
        if (appMgr && typeof appMgr.launchApp === 'function') {
          appMgr.launchApp(shortcut.appId);
        }
      } else if (type === 'folder' || type === 'volume') {
        if (window.explorerApp && typeof window.explorerApp.open === 'function') {
          window.explorerApp.open({ dir: shortcut.path });
        } else if (window.sys && window.sys.appManager && typeof window.sys.appManager.launchApp === 'function') {
          window.sys.appManager.launchApp('explorer', { dir: shortcut.path });
        }
      } else if (type === 'file') {
        const ext = '.' + (shortcut.extension || shortcut.path.split('.').pop() || '').toLowerCase();
        const cat = shortcut.category || (window.IconHelper ? window.IconHelper.getFileCategory(shortcut.name || shortcut.path) : 'other');

        if (cat === 'image' || cat === 'video' || cat === 'audio') {
          const appMgr = window.sys && window.sys.appManager;
          const targetApp = (cat === 'image') ? 'image-viewer' : (cat === 'video' ? 'video-player' : 'audio-player');
          if (appMgr && appMgr.isAppRegistered(targetApp)) {
            appMgr.launchApp(targetApp, { file: shortcut });
            return;
          }
        }

        if (window.explorerApp && typeof window.explorerApp.open === 'function') {
          window.explorerApp.open({ dir: shortcut.path });
        }
      }
    }

    initDropZone() {
      const dropZones = [document.getElementById('desktopSurface'), document.getElementById('webosDesktop')].filter(Boolean);

      dropZones.forEach(zone => {
        zone.addEventListener('dragover', (e) => {
          if (!this.canEditShortcuts()) return;
          if (e.dataTransfer.types.includes('application/atelier-item') || e.dataTransfer.types.includes('application/json')) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'copy';
          }
        });

        zone.addEventListener('drop', async (e) => {
          if (!this.canEditShortcuts()) return;
          e.preventDefault();
          let itemData = window.ATELIER_DRAGGING_ITEM_DATA;

          if (!itemData) {
            try {
              const raw = e.dataTransfer.getData('application/atelier-item') || e.dataTransfer.getData('application/json');
              if (raw) itemData = JSON.parse(raw);
            } catch (err) {}
          }

          if (!itemData) return;

          window.ATELIER_DESKTOP_CONFIG = window.ATELIER_DESKTOP_CONFIG || {};
          window.ATELIER_DESKTOP_CONFIG.shortcuts = window.ATELIER_DESKTOP_CONFIG.shortcuts || [];

          if (itemData.type === 'app') {
            const exists = window.ATELIER_DESKTOP_CONFIG.shortcuts.some(s => (s.type === 'app' || s.appId) && s.appId === itemData.appId);
            if (exists) {
              if (window.sys && window.sys.toast) window.sys.toast.info("Ce raccourci d'application existe déjà sur le bureau");
              return;
            }

            const newShortcut = {
              id: `sc_app_${itemData.appId}_${Date.now()}`,
              type: 'app',
              appId: itemData.appId,
              name: itemData.name,
              defaultName: itemData.defaultName || itemData.name,
              icon: itemData.icon || '🗔',
              enabled: true
            };

            window.ATELIER_DESKTOP_CONFIG.shortcuts.push(newShortcut);
            this.render();
            await this.save();
            if (window.sys && window.sys.toast) window.sys.toast.success(`Raccourci ajouté : « ${newShortcut.name} »`);
            return;
          }

          const exists = window.ATELIER_DESKTOP_CONFIG.shortcuts.some(s => s.path === itemData.path);
          if (exists) {
            if (window.sys && window.sys.toast) window.sys.toast.info('Ce raccourci existe déjà sur le bureau');
            return;
          }

          const newShortcut = {
            id: `sc_${Date.now()}_${Math.random().toString(36).substr(2, 4)}`,
            type: itemData.type || 'file',
            path: itemData.path,
            name: itemData.name || itemData.path.split('/').pop(),
            defaultName: itemData.name || itemData.path.split('/').pop(),
            icon: itemData.icon || (itemData.type === 'folder' ? '📁' : '📄'),
            thumb_url: itemData.thumb_url || null,
            cover_url: itemData.cover_url || null,
            category: itemData.category || null,
            extension: itemData.extension || null,
            enabled: true
          };

          window.ATELIER_DESKTOP_CONFIG.shortcuts.push(newShortcut);
          this.render();
          await this.save();
          if (window.sys && window.sys.toast) window.sys.toast.success(`Raccourci créé : « ${newShortcut.name} »`);
        });
      });
    }

    async save() {
      if (!this.canEditShortcuts()) return false;
      const shortcuts = (window.ATELIER_DESKTOP_CONFIG && window.ATELIER_DESKTOP_CONFIG.shortcuts) || [];

      try {
        const api = (window.sys && window.sys.api) || window.SyscallClient;
        if (api && typeof api.post === 'function') {
          const json = await api.post('save_desktop_shortcuts', { shortcuts });
          if (json && json.success && Array.isArray(json.shortcuts)) {
            window.ATELIER_DESKTOP_CONFIG.shortcuts = json.shortcuts;
            return true;
          }
        }
      } catch (e) {
        console.error('[DesktopShortcuts] Failed to save shortcuts:', e);
      }
      return false;
    }

    initContextMenu() {
      if (!this.container) this.container = document.getElementById('desktopShortcuts');
      if (!this.container) return;

      this.container.addEventListener('contextmenu', (e) => {
        const card = e.target.closest('.desktop-shortcut-card');
        if (!card) return;

        e.preventDefault();
        e.stopPropagation();

        const shortcutId = card.dataset.shortcutId;
        const shortcut = this.getEffectiveShortcuts().find(s => s.id === shortcutId);
        if (!shortcut) return;

        const oldMenu = document.getElementById('desktopContextMenu');
        if (oldMenu) oldMenu.remove();

        const menu = document.createElement('div');
        menu.id = 'desktopContextMenu';
        menu.className = 'custom-context-menu';
        menu.style.position = 'fixed';
        menu.style.zIndex = '999999';
        menu.style.left = `${Math.min(e.clientX, window.innerWidth - 200)}px`;
        menu.style.top = `${Math.min(e.clientY, window.innerHeight - 150)}px`;
        menu.style.display = 'flex';
        menu.style.flexDirection = 'column';
        menu.style.minWidth = '180px';

        const icon = shortcut.icon || (shortcut.type === 'folder' ? '📁' : '📄');
        const canDelete = this.canEditShortcuts() && shortcut.type !== 'volume';
        const deleteItemHtml = canDelete ? `
          <div class="context-menu-divider"></div>
          <button type="button" class="context-menu-item danger" id="desktopCtxDelete">
            <span>🗑️</span> <span>Supprimer le raccourci</span>
          </button>
        ` : '';
        menu.innerHTML = `
          <div class="context-menu-header">
            <span>${icon}</span> <span>${this.escapeHtml(shortcut.name || shortcut.defaultName || shortcut.appId)}</span>
          </div>
          <button type="button" class="context-menu-item" id="desktopCtxOpen">
            <span>▶️</span> <span>Ouvrir</span>
          </button>
          ${deleteItemHtml}
        `;

        document.body.appendChild(menu);

        const closeMenu = () => {
          menu.remove();
          document.removeEventListener('click', closeMenu);
          document.removeEventListener('contextmenu', closeMenu);
        };

        setTimeout(() => document.addEventListener('click', closeMenu), 50);

        const openBtn = menu.querySelector('#desktopCtxOpen');
        if (openBtn) {
          openBtn.onclick = () => {
            closeMenu();
            this.launch(shortcut);
          };
        }

        const deleteBtn = menu.querySelector('#desktopCtxDelete');
        if (deleteBtn) {
          deleteBtn.onclick = async () => {
            closeMenu();
            window.ATELIER_DESKTOP_CONFIG.shortcuts = (window.ATELIER_DESKTOP_CONFIG.shortcuts || []).filter(s => s.id !== shortcutId);
            this.render();
            await this.save();
            if (window.sys && window.sys.toast) window.sys.toast.info('Raccourci supprimé du bureau');
          };
        }
      });
    }

    /**
     * Lot D2: Desktop Background Context Menu (suppresses native browser right-click menu)
     * + Lasso Multi-Select on empty desktop surface.
     */
    initDesktopSurfaceInteractions() {
      const targetEl = document.getElementById('webosDesktop') || document.getElementById('desktopSurface');
      const surface = document.getElementById('desktopSurface') || targetEl;
      if (!targetEl || !surface) return;

      // 1. Desktop background right-click -> custom WebOS context menu (blocks browser context menu)
      targetEl.addEventListener('contextmenu', (e) => {
        if (e.target && e.target.closest && e.target.closest('.webos-window, .desktop-shortcut-card, .desktop-widget-card, .custom-context-menu, input, textarea, [contenteditable="true"]')) {
          return;
        }
        e.preventDefault();
        e.stopPropagation();
        this.openDesktopBackgroundMenu(e.clientX, e.clientY);
      });

      // 2. Lasso multi-selection on empty desktop surface
      let lassoActive = false;
      let lassoRectEl = null;
      let lx0 = 0, ly0 = 0;

      surface.addEventListener('pointerdown', (e) => {
        if (e.button !== 0) return;
        if (e.target && e.target.closest && e.target.closest('.desktop-shortcut-card, .desktop-widget-card, .webos-window')) return;
        lassoActive = true;
        lx0 = e.clientX;
        ly0 = e.clientY;
        this.selectedIds.clear();
        if (this.container) {
          this.container.querySelectorAll('.desktop-shortcut-card.is-selected').forEach(c => c.classList.remove('is-selected'));
        }
      });

      window.addEventListener('pointermove', (e) => {
        if (!lassoActive) return;
        const dx = Math.abs(e.clientX - lx0);
        const dy = Math.abs(e.clientY - ly0);
        if (!lassoRectEl && (dx > 6 || dy > 6)) {
          lassoRectEl = document.createElement('div');
          lassoRectEl.className = 'desktop-lasso-rect';
          document.body.appendChild(lassoRectEl);
        }
        if (lassoRectEl) {
          const left = Math.min(lx0, e.clientX);
          const top = Math.min(ly0, e.clientY);
          const right = Math.max(lx0, e.clientX);
          const bottom = Math.max(ly0, e.clientY);
          lassoRectEl.style.left = left + 'px';
          lassoRectEl.style.top = top + 'px';
          lassoRectEl.style.width = (right - left) + 'px';
          lassoRectEl.style.height = (bottom - top) + 'px';

          if (this.container) {
            this.selectedIds.clear();
            this.container.querySelectorAll('.desktop-shortcut-card').forEach((card) => {
              const r = card.getBoundingClientRect();
              const hit = !(r.right < left || r.left > right || r.bottom < top || r.top > bottom);
              card.classList.toggle('is-selected', hit);
              if (hit && card.dataset.shortcutId) this.selectedIds.add(card.dataset.shortcutId);
            });
          }
        }
      });

      const endLasso = () => {
        if (!lassoActive) return;
        lassoActive = false;
        if (lassoRectEl && lassoRectEl.parentNode) {
          lassoRectEl.parentNode.removeChild(lassoRectEl);
        }
        lassoRectEl = null;
      };
      window.addEventListener('pointerup', endLasso);
      window.addEventListener('pointercancel', endLasso);
    }

    openDesktopBackgroundMenu(clientX, clientY) {
      const oldMenu = document.getElementById('desktopContextMenu');
      if (oldMenu) oldMenu.remove();

      const menu = document.createElement('div');
      menu.id = 'desktopContextMenu';
      menu.className = 'custom-context-menu desktop-bg-context-menu';
      menu.style.position = 'fixed';
      menu.style.zIndex = '999999';
      menu.style.left = `${Math.min(clientX, Math.max(12, (window.innerWidth || 1280) - 245))}px`;
      menu.style.top = `${Math.min(clientY, Math.max(12, (window.innerHeight || 720) - 360))}px`;
      menu.style.display = 'flex';
      menu.style.flexDirection = 'column';
      menu.style.minWidth = '230px';

      const homeDir = this._getHomeDir();
      const dw = window.sys && window.sys.desktopWidgets;
      const widgetItems = (dw && typeof dw.getWidgetCatalog === 'function')
        ? dw.getWidgetCatalog().map((w) => {
            const on = dw.isEnabled(w.id);
            return `<button type="button" class="context-menu-item" data-bg-widget="${this.escapeHtml(w.id)}"><span>${on ? '☑️' : '⬜'}</span> <span>${w.icon} ${this.escapeHtml(this.t(w.labelKey))}</span></button>`;
          }).join('')
        : '';

      const curTaskbarStyle = (document.body && document.body.getAttribute('data-taskbar-style')) || 'classic';
      const dockToggleLabel = curTaskbarStyle === 'dock'
        ? this.t('desktop.ctx_taskbar_classic')
        : this.t('desktop.ctx_taskbar_dock');

      menu.innerHTML = `
        <div class="context-menu-header"><span>🖥️</span> <span>${this.escapeHtml(this.t('desktop.ctx_title'))}</span></div>
        ${homeDir ? `<button type="button" class="context-menu-item" data-bg-act="new_folder"><span>📁</span> <span>${this.escapeHtml(this.t('desktop.ctx_new_folder'))}</span></button>` : ''}
        <button type="button" class="context-menu-item" data-bg-act="new_template"><span>✨</span> <span>${this.escapeHtml(this.t('desktop.ctx_new_template'))}</span></button>
        <div class="context-menu-divider"></div>
        <div class="context-menu-sublabel">${this.escapeHtml(this.t('desktop.ctx_widgets_header'))}</div>
        ${widgetItems}
        <div class="context-menu-divider"></div>
        <button type="button" class="context-menu-item" data-bg-act="wallpaper"><span>🖼️</span> <span>${this.escapeHtml(this.t('desktop.ctx_wallpaper'))}</span></button>
        <button type="button" class="context-menu-item" data-bg-act="toggle_dock"><span>🎛️</span> <span>${this.escapeHtml(dockToggleLabel)}</span></button>
        <button type="button" class="context-menu-item" data-bg-act="align_icons"><span>📐</span> <span>${this.escapeHtml(this.t('desktop.ctx_align_icons'))}</span></button>
        <button type="button" class="context-menu-item" data-bg-act="expose"><span>⊞</span> <span>${this.escapeHtml(this.t('wm.expose_title'))}</span></button>
        <div class="context-menu-divider"></div>
        <button type="button" class="context-menu-item" data-bg-act="guide"><span>🧭</span> <span>${this.escapeHtml(this.t('onb.launcher_guide_btn'))}</span></button>
        <button type="button" class="context-menu-item" data-bg-act="settings"><span>⚙️</span> <span>${this.escapeHtml(this.t('desktop.ctx_settings'))}</span></button>
      `;

      document.body.appendChild(menu);

      const closeMenu = () => {
        if (menu.parentNode) menu.remove();
        document.removeEventListener('click', closeMenu);
        document.removeEventListener('keydown', onKey);
      };
      const onKey = (ev) => { if (ev.key === 'Escape') closeMenu(); };
      setTimeout(() => {
        document.addEventListener('click', closeMenu);
        document.addEventListener('keydown', onKey);
      }, 30);

      menu.querySelectorAll('[data-bg-widget]').forEach((btn) => {
        btn.onclick = (ev) => {
          ev.stopPropagation();
          if (dw && typeof dw.toggleWidget === 'function') {
            dw.toggleWidget(btn.dataset.bgWidget);
          }
          closeMenu();
        };
      });

      menu.querySelectorAll('[data-bg-act]').forEach((btn) => {
        btn.onclick = async (ev) => {
          ev.stopPropagation();
          const act = btn.dataset.bgAct;
          closeMenu();
          if (act === 'new_folder' && homeDir) {
            const name = window.prompt(this.t('desktop.ctx_new_folder_prompt'));
            if (name && name.trim() && window.sys && window.sys.api) {
              const r = await window.sys.api.post('create_folder', { dir: homeDir, name: name.trim() });
              if (r && r.success) {
                if (window.EventBus) window.EventBus.emit('vfs:changed', { dir: homeDir });
                if (window.sys.toast) window.sys.toast.success(this.t('desktop.ctx_folder_created', { name: name.trim() }));
              }
            }
          } else if (act === 'new_template') {
            const exp = window.explorerApp;
            const inst = exp && typeof exp.getActiveInstance === 'function'
              ? exp.getActiveInstance()
              : (exp && typeof exp.open === 'function' ? exp.open() : null);
            if (inst && typeof inst.openTemplatePickerModal === 'function') {
              setTimeout(() => inst.openTemplatePickerModal(), 80);
            }
          } else if (act === 'wallpaper') {
            if (window.sys && window.sys.wallpaper && typeof window.sys.wallpaper.openQuickPicker === 'function') {
              window.sys.wallpaper.openQuickPicker();
            } else if (window.sys && window.sys.appManager) {
              window.sys.appManager.launchApp('settings');
            }
          } else if (act === 'toggle_dock') {
            const next = (document.body && document.body.getAttribute('data-taskbar-style') === 'dock') ? 'classic' : 'dock';
            if (window.sys && window.sys.wallpaper && typeof window.sys.wallpaper.setTaskbarStyle === 'function') {
              window.sys.wallpaper.setTaskbarStyle(next);
            } else if (document.body) {
              document.body.setAttribute('data-taskbar-style', next);
            }
          } else if (act === 'align_icons') {
            this.resetGridPositions();
            if (dw && typeof dw.resetPositions === 'function') dw.resetPositions();
          } else if (act === 'expose') {
            if (window.WindowManager && typeof window.WindowManager.toggleExpose === 'function') {
              window.WindowManager.toggleExpose();
            }
          } else if (act === 'guide') {
            if (window.sys && window.sys.onboarding && typeof window.sys.onboarding.openCreativeHub === 'function') {
              window.sys.onboarding.openCreativeHub();
            }
          } else if (act === 'settings') {
            if (window.sys && window.sys.appManager) window.sys.appManager.launchApp('settings');
          }
        };
      });
    }

    escapeHtml(str) {
      if (!str) return '';
      return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
  }

  window.sys = window.sys || {};
  window.sys.desktopShortcuts = new DesktopShortcutsManager();

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => window.sys.desktopShortcuts.init());
  } else {
    window.sys.desktopShortcuts.init();
  }

})(window, document);
