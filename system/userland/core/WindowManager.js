/**
 * Atelier by GallusTech - WebOS Window Manager (WindowManager.js)
 * Universal, high-performance window manager with multi-window stacking,
 * snappy hardware-accelerated dragging, 8-direction resizing, and taskbar docking.
 */
(function(window) {
  'use strict';

  class WebOSWindowManager {
    constructor() {
      this.windows = new Map(); // id -> WindowInstance
      this.activeWindowId = null;
      this.baseZIndex = 100;
      this.topZIndex = 100;
      this.desktop = null;
      this.taskbar = null;
      this.taskbarProvider = null;
      this.stylesCache = [];
      this.currentWindowStyle = this.readSavedWindowStyle();
      this.workspaceCount = 4;
      this.currentWorkspace = 1;
      this.exposeOpen = false;
      this._snapGhostEl = null;
      this._exposeEl = null;
    }

    readSavedWindowStyle() {
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.getPref === 'function') {
          return window.sys.storage.getPref('window_style', 'macos', 'atelier_window_style') || 'macos';
        }
        if (window.ATELIER_USER_PREFERENCES && window.ATELIER_USER_PREFERENCES.window_style) {
          return window.ATELIER_USER_PREFERENCES.window_style;
        }
        if (typeof localStorage !== 'undefined') {
          return localStorage.getItem('atelier_window_style') || 'macos';
        }
      } catch (e) {}
      return 'macos';
    }

    getWindowStyles() {
      if (window.ATELIER_DISCOVERED_WM_STYLES && Array.isArray(window.ATELIER_DISCOVERED_WM_STYLES) && window.ATELIER_DISCOVERED_WM_STYLES.length > 0) {
        return window.ATELIER_DISCOVERED_WM_STYLES;
      }
      if (this.stylesCache && Array.isArray(this.stylesCache) && this.stylesCache.length > 0) {
        return this.stylesCache;
      }
      return [];
    }

    async loadWindowStyles() {
      try {
        if (window.sys && window.sys.api && typeof window.sys.api.get === 'function') {
          const res = await window.sys.api.get('get_wm_styles');
          if (res && res.success && Array.isArray(res.styles) && res.styles.length > 0) {
            this.stylesCache = res.styles;
            window.ATELIER_DISCOVERED_WM_STYLES = res.styles;
            return this.stylesCache;
          }
        }
      } catch (e) {}
      return this.getWindowStyles();
    }

    ensureStyleSheet(styleId) {
      if (!styleId || document.getElementById(`wm-style-${styleId}`)) return;
      const styles = this.getWindowStyles();
      const match = styles.find(s => s.id === styleId);
      const cssPath = match?.css_entry || `wm-styles/${styleId}/style.css`;
      const link = document.createElement('link');
      link.id = `wm-style-${styleId}`;
      link.rel = 'stylesheet';
      link.href = `${cssPath}?v=${Date.now()}`;
      document.head.appendChild(link);
    }

    setWindowStyle(styleId, persist = true) {
      const styles = this.getWindowStyles();
      const match = styles.find(s => s.id === styleId);
      this.currentWindowStyle = match ? match.id : styleId;
      if (persist) {
        try {
          if (window.sys && window.sys.storage && typeof window.sys.storage.setPref === 'function') {
            window.sys.storage.setPref('window_style', this.currentWindowStyle, { legacyLocalKey: 'atelier_window_style' });
          } else {
            localStorage.setItem('atelier_window_style', this.currentWindowStyle);
          }
        } catch (e) {}
      }
      this.applyWindowStyle(this.currentWindowStyle);
      if (window.EventBus) {
        window.EventBus.emit('wm:style:changed', { styleId: this.currentWindowStyle });
      }
    }

    applyWindowStyle(styleId) {
      const targetStyle = styleId || this.currentWindowStyle || 'macos';
      this.ensureStyleSheet(targetStyle);
      document.documentElement.setAttribute('data-wm-style', targetStyle);
      if (this.desktop && this.desktop.setAttribute) {
        this.desktop.setAttribute('data-wm-style', targetStyle);
      }
      this.windows.forEach(win => {
        if (win.element) {
          win.element.setAttribute('data-wm-style', targetStyle);
        }
      });
    }

    init() {
      this.desktop = document.getElementById('webosDesktop') || document.body;
      this.taskbar = document.getElementById('webosTaskbar');
      this.loadWindowStyles();

      if (this.taskbar && !this.taskbarProvider) {
        this.initTaskbarDOM();
        this.startClock();
      }

      this.applyWindowStyle(this.currentWindowStyle);

      // Close on Escape, window snapping & Exposé/Workspace keyboard shortcuts
      window.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          if (this.exposeOpen) {
            this.closeExpose();
            return;
          }
          this.hidePreview();
          this.hideCalendar();
          if (this.activeWindowId) {
            const win = this.windows.get(this.activeWindowId);
            if (win && win.isModal) {
              this.closeWindow(win.id);
            }
          }
          return;
        }

        const tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
        const inEditable = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (e.target && e.target.isContentEditable);

        // Ctrl+Alt+1..4 -> switch virtual workspace
        if (e.ctrlKey && e.altKey && !e.shiftKey && ['1', '2', '3', '4'].includes(e.key)) {
          e.preventDefault();
          this.switchWorkspace(Number(e.key));
          return;
        }

        // Alt+W or Alt+` -> toggle Exposé overview
        if (e.altKey && !e.ctrlKey && !e.metaKey && (e.key === '`' || e.key === '²' || e.key === 'Tab')) {
          e.preventDefault();
          this.toggleExpose();
          return;
        }

        if (inEditable || !this.activeWindowId) return;

        // Alt+ArrowLeft / ArrowRight / ArrowUp / ArrowDown -> snap active window
        if (e.altKey && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
          if (e.key === 'ArrowLeft') {
            e.preventDefault();
            this.snapWindow(this.activeWindowId, 'left');
          } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            this.snapWindow(this.activeWindowId, 'right');
          } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            this.snapWindow(this.activeWindowId, 'maximize');
          } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            const cur = this.windows.get(this.activeWindowId);
            if (cur && (cur.state === 'maximized' || cur.snapZone)) {
              this.unsnapWindow(cur.id);
            } else if (cur) {
              this.minimizeWindow(cur.id);
            }
          }
        }
      });

      document.addEventListener('click', (e) => {
        if (!e.target.closest('#taskbarCalendarBtn') && !e.target.closest('#taskbarCalendarPopover')) {
          this.hideCalendar();
        }
      });

      if (window.sys && window.sys.events) {
        window.sys.events.on('locale:changed', ({ code }) => this.onLocaleChanged(code));
        window.sys.events.on('theme:changed', ({ themeId }) => this.onThemeChanged(themeId));
      }
      if (window.EventBus) {
        window.EventBus.on('theme:changed', ({ themeId }) => this.onThemeChanged(themeId));
        window.EventBus.on('auth:changed', () => {
          const style = this.readSavedWindowStyle();
          this.setWindowStyle(style, false);
        });
      }
    }

    initTaskbarDOM() {
      if (!this.taskbar) return;

      // If taskbar structure doesn't exist yet, populate standard layout
      if (!this.taskbar.querySelector('#taskbarAppsContainer')) {
        this.taskbar.innerHTML = `
          <!-- Left: Brand info & Cookie Settings -->
          <div class="taskbar-left-zone">
            <span class="taskbar-brand-link" title="Atelier by GallusTech">
              <span style="display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:5px;background:linear-gradient(135deg,#4f46e5,#2563eb);color:#fff;font-weight:800;font-size:0.68rem;margin-right:4px;">A</span>
              <strong>Atelier</strong> <span style="opacity:0.7;font-size:0.74rem;">by GallusTech</span>
            </span>
            <span class="taskbar-separator">•</span>
            <button type="button" id="openCookieSettingsBtn" class="taskbar-cookie-btn" title="Gérer vos préférences de confidentialité et cookies">
              🍪 Cookies
            </button>
          </div>

          <!-- Center: Running Applications & Pinned Apps -->
          <div class="taskbar-apps-container" id="taskbarAppsContainer"></div>

          <!-- Right: System Tray & Quick Widgets -->
          <div class="taskbar-tray-container" id="taskbarTrayContainer">
            <button type="button" class="taskbar-tray-btn" id="taskbarSysmonBtn" title="Moniteur Système (Télémétrie)">
              <span class="taskbar-tray-icon">📊</span>
              <span id="taskbarFpsPill" class="taskbar-tray-pill">60 FPS</span>
            </button>

            <button type="button" class="taskbar-clock-btn" id="taskbarCalendarBtn" title="Calendrier &amp; Horloge">
              <span id="taskbarClockTime" class="taskbar-clock-time">--:--</span>
              <span id="taskbarClockDate" class="taskbar-clock-date">--/--</span>
            </button>

            <button type="button" class="taskbar-show-desktop" id="taskbarShowDesktopBtn" title="Afficher le Bureau"></button>
          </div>
        `;
      }

      // Ensure Preview Card and Calendar Popover elements exist in DOM
      if (!document.getElementById('taskbarPreviewCard')) {
        const prevEl = document.createElement('div');
        prevEl.id = 'taskbarPreviewCard';
        prevEl.className = 'taskbar-preview-card';
        prevEl.style.display = 'none';
        document.body.appendChild(prevEl);
      }

      if (!document.getElementById('taskbarCalendarPopover')) {
        const calEl = document.createElement('div');
        calEl.id = 'taskbarCalendarPopover';
        calEl.className = 'taskbar-calendar-popover';
        calEl.style.display = 'none';
        document.body.appendChild(calEl);
      }

      // Wire System Tray Buttons
      const sysmonBtn = this.taskbar.querySelector('#taskbarSysmonBtn');
      if (sysmonBtn) {
        sysmonBtn.onclick = () => {
          if (window.SystemMonitorApp && typeof window.SystemMonitorApp.open === 'function') {
            window.SystemMonitorApp.open();
          } else if (window.sys && window.sys.appManager) {
            window.sys.appManager.launchApp('system-monitor');
          }
        };
      }

      const calBtn = this.taskbar.querySelector('#taskbarCalendarBtn');
      if (calBtn) {
        calBtn.onclick = (e) => {
          e.stopPropagation();
          this.toggleCalendar();
        };
      }

      const showDesktopBtn = this.taskbar.querySelector('#taskbarShowDesktopBtn');
      if (showDesktopBtn) {
        showDesktopBtn.onclick = () => this.toggleShowDesktop();
      }
    }

    startClock() {
      const update = () => {
        const now = new Date();
        const timeEl = document.getElementById('taskbarClockTime');
        const dateEl = document.getElementById('taskbarClockDate');
        if (timeEl) {
          const h = String(now.getHours()).padStart(2, '0');
          const m = String(now.getMinutes()).padStart(2, '0');
          timeEl.textContent = `${h}:${m}`;
        }
        if (dateEl) {
          const d = String(now.getDate()).padStart(2, '0');
          const mo = String(now.getMonth() + 1).padStart(2, '0');
          dateEl.textContent = `${d}/${mo}`;
        }
      };
      update();
      setInterval(update, 1000);
    }

    toggleShowDesktop() {
      const windows = Array.from(this.windows.values());
      if (windows.length === 0) return;

      const nonMin = windows.filter(w => w.state !== 'minimized');
      if (nonMin.length > 0) {
        // Minimize all
        this._previouslyOpen = nonMin.map(w => w.id);
        windows.forEach(w => this.minimizeWindow(w.id));
      } else if (this._previouslyOpen && this._previouslyOpen.length > 0) {
        // Restore all previously open
        this._previouslyOpen.forEach(id => this.restoreWindow(id));
        this._previouslyOpen = null;
      } else {
        // Restore all
        windows.forEach(w => this.restoreWindow(w.id));
      }
    }

    toggleCalendar() {
      const popover = document.getElementById('taskbarCalendarPopover');
      if (!popover) return;

      if (popover.style.display !== 'none') {
        this.hideCalendar();
        return;
      }

      const now = new Date();
      const year = now.getFullYear();
      const month = now.getMonth();
      const today = now.getDate();

      const monthNames = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
      const dayNames = ['Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa', 'Di'];

      const firstDay = new Date(year, month, 1).getDay(); // 0 is Sun
      const daysInMonth = new Date(year, month + 1, 0).getDate();
      const startingCol = (firstDay === 0 ? 6 : firstDay - 1); // Monday based

      let daysHtml = '';
      for (let i = 0; i < startingCol; i++) {
        daysHtml += `<div class="cal-day empty"></div>`;
      }
      for (let d = 1; d <= daysInMonth; d++) {
        const isToday = (d === today);
        daysHtml += `<div class="cal-day ${isToday ? 'today' : ''}">${d}</div>`;
      }

      popover.innerHTML = `
        <div class="cal-header">
          <span class="cal-title">📅 ${monthNames[month]} ${year}</span>
          <span class="cal-time">${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}:${String(now.getSeconds()).padStart(2, '0')}</span>
        </div>
        <div class="cal-grid">
          ${dayNames.map(dn => `<div class="cal-day-name">${dn}</div>`).join('')}
          ${daysHtml}
        </div>
      `;
      popover.style.display = 'block';
    }

    hideCalendar() {
      const popover = document.getElementById('taskbarCalendarPopover');
      if (popover) popover.style.display = 'none';
    }

    showPreview(win, targetEl) {
      let preview = document.getElementById('taskbarPreviewCard');
      if (!preview) {
        preview = document.createElement('div');
        prevEl.id = 'taskbarPreviewCard';
        prevEl.className = 'taskbar-preview-card';
        document.body.appendChild(prevEl);
      }
      if (!win || !targetEl) return;

      const rect = targetEl.getBoundingClientRect();
      const snippet = win.fileName ? `Fichier : ${win.fileName}` : (win.appName || 'Application WebOS');

      preview.innerHTML = `
        <div class="preview-header">
          <span class="preview-icon">${win.icon}</span>
          <span class="preview-title">${this.escapeHtml(win.title)}</span>
          <button type="button" class="preview-close-btn" title="Fermer (✕)">✕</button>
        </div>
        <div class="preview-body">
          <div class="preview-snapshot">
            <span style="font-size: 2rem; margin-bottom: 4px;">${win.icon}</span>
            <span style="font-size: 0.78rem; font-weight: 500; color: var(--text-main); margin-bottom: 2px;">${this.escapeHtml(snippet)}</span>
            <span style="font-size: 0.7rem; color: ${win.state === 'minimized' ? 'var(--text-muted)' : 'var(--accent-primary)'}; margin-top: 4px;">${win.state === 'minimized' ? '● Minimisée' : '● Au premier plan'}</span>
          </div>
        </div>
      `;

      const closeBtn = preview.querySelector('.preview-close-btn');
      if (closeBtn) {
        closeBtn.onclick = (e) => {
          e.stopPropagation();
          this.closeWindow(win.id);
          this.hidePreview();
        };
      }

      preview.onclick = (e) => {
        if (e.target.closest('.preview-close-btn')) return;
        if (win.state === 'minimized') this.restoreWindow(win.id);
        else this.focusWindow(win.id);
        this.hidePreview();
      };

      preview.onmouseenter = () => {
        this._isHoveringPreview = true;
      };

      preview.onmouseleave = () => {
        this._isHoveringPreview = false;
        this.hidePreview();
      };

      preview.style.display = 'block';
      const previewWidth = preview.offsetWidth || 230;
      const leftPos = Math.max(10, Math.min(window.innerWidth - previewWidth - 10, rect.left + (rect.width / 2) - (previewWidth / 2)));
      preview.style.left = `${leftPos}px`;
      preview.style.bottom = `${Math.max(48, window.innerHeight - rect.top + 8)}px`;
    }

    hidePreview() {
      const preview = document.getElementById('taskbarPreviewCard');
      if (preview) preview.style.display = 'none';
    }

    /**
     * Registers a modular taskbar provider (e.g. apps/taskbar or third-party dock)
     * @param {Object} provider
     */
    registerTaskbarProvider(provider) {
      this.taskbarProvider = provider;
      if (provider && typeof provider.init === 'function') {
        try {
          provider.init(this);
        } catch (e) {
          console.error('[WindowManager] Error initializing taskbar provider:', e);
        }
      }
      this.updateTaskbar();
    }

    updateTaskbar() {
      // Fire change event to EventBus for any listening taskbar/dock
      if (window.EventBus) {
        window.EventBus.emit('windows:change', { windows: this.windows, activeWindowId: this.activeWindowId });
      }
      if (window.sys && window.sys.events) {
        window.sys.events.emit('windows:change', { windows: this.windows, activeWindowId: this.activeWindowId });
      }

      // Delegate to registered taskbar provider if available
      if (this.taskbarProvider && typeof this.taskbarProvider.updateWindows === 'function') {
        try {
          this.taskbarProvider.updateWindows(this.windows, this.activeWindowId);
          return;
        } catch (e) {
          console.warn('[WindowManager] Error in taskbarProvider.updateWindows:', e);
        }
      }

      this.taskbar = document.getElementById('webosTaskbar');
      if (!this.taskbar) return;
      let appsContainer = document.getElementById('taskbarAppsContainer');
      if (!appsContainer) {
        this.initTaskbarDOM();
        appsContainer = document.getElementById('taskbarAppsContainer');
      }
      if (!appsContainer) return;

      appsContainer.innerHTML = '';

      // Render items for each open window
      this.windows.forEach(win => {
        const item = document.createElement('button');
        item.type = 'button';
        const isActive = (this.activeWindowId === win.id && win.state !== 'minimized');
        const isMin = (win.state === 'minimized');

        item.className = `taskbar-item ${isActive ? 'active' : ''} ${isMin ? 'minimized' : ''}`;
        item.title = win.title;
        item.innerHTML = `
          <span class="taskbar-icon">${win.icon}</span>
          <span class="taskbar-label">${this.escapeHtml(win.title)}</span>
          <span class="taskbar-indicator"></span>
        `;

        // Click Handling
        item.onclick = () => {
          this.hidePreview();
          if (win.state === 'minimized') {
            this.restoreWindow(win.id);
          } else if (this.activeWindowId === win.id) {
            this.minimizeWindow(win.id);
          } else {
            this.focusWindow(win.id);
          }
        };

        // Hover Window Peeking Preview
        item.onmouseenter = () => {
          if (this._hoverTimer) clearTimeout(this._hoverTimer);
          this._hoverTimer = setTimeout(() => {
            this.showPreview(win, item);
          }, 150);
        };

        item.onmouseleave = (e) => {
          if (this._hoverTimer) clearTimeout(this._hoverTimer);
          setTimeout(() => {
            if (!this._isHoveringPreview) {
              this.hidePreview();
            }
          }, 120);
        };

        appsContainer.appendChild(item);
      });
    }

    onThemeChanged(themeId) {
      this.windows.forEach(win => {
        if (win.element) {
          win.element.setAttribute('data-theme', themeId);
        }
      });
      this.updateTaskbar();
    }

    /**
     * Creates or retrieves a window
     * @param {Object} config - Window configuration
     */
    createWindow(config) {
      const id = config.id || `win-${Date.now()}-${Math.random().toString(36).substr(2, 5)}`;
      
      // If window already exists, bring it to focus
      if (this.windows.has(id)) {
        const existing = this.windows.get(id);
        if (existing.state === 'minimized') {
          this.restoreWindow(id);
        }
        this.focusWindow(id);
        return existing;
      }

      const defaultW = Math.min(window.innerWidth * 0.85, config.width || 880);
      const defaultH = Math.min(window.innerHeight * 0.80, config.height || 580);
      const defaultX = Math.max(20, (window.innerWidth - defaultW) / 2 + (this.windows.size * 25) % 150);
      const defaultY = Math.max(60, (window.innerHeight - defaultH) / 2 + (this.windows.size * 25) % 150);

      const win = {
        id: id,
        appId: config.appId || 'app',
        appName: config.appName || 'Application',
        fileName: config.fileName || '',
        title: config.title || `${config.appName || 'Application'}${config.fileName ? ` : ${config.fileName}` : ''}`,
        icon: config.icon || '🗔',
        state: config.state || (config.isMaximized ? 'maximized' : 'floating'), // 'floating' | 'maximized' | 'minimized' | 'fullscreen'
        x: defaultX,
        y: defaultY,
        width: defaultW,
        height: defaultH,
        prevBounds: { x: defaultX, y: defaultY, width: defaultW, height: defaultH },
        minWidth: config.minWidth || 320,
        minHeight: config.minHeight || 220,
        isModal: !!config.isModal,
        isClosable: config.isClosable !== false,
        isMinimizable: config.isMinimizable !== false,
        isMaximizable: config.isMaximizable !== false,
        isDraggable: config.isDraggable !== false,
        isResizable: config.isResizable !== false,
        zIndex: ++this.topZIndex,
        workspace: Math.max(1, Math.min(this.workspaceCount, Number(config.workspace) || this.currentWorkspace)),
        snapZone: null,
        element: null,
        headerEl: null,
        bodyEl: null,
        taskbarEl: null,
        onBeforeClose: config.onBeforeClose || null,
        onClose: config.onClose || null,
        onResize: config.onResize || null,
        onFocus: config.onFocus || null
      };

      this.windows.set(id, win);
      this.renderWindowDOM(win, config);
      this.updateTaskbar();
      this.focusWindow(id);

      if (win.state === 'maximized') {
        this.applyMaximized(win);
      } else if (win.state === 'minimized') {
        this.minimizeWindow(win.id);
      } else {
        this.applyBounds(win);
      }

      if (window.EventBus) {
        window.EventBus.emit('window:create', { windowId: id, appId: win.appId, win });
      }

      return win;
    }

    renderWindowDOM(win, config) {
      const el = document.createElement('div');
      el.id = `window-${win.id}`;
      el.className = `webos-window app-${win.appId} ${win.state === 'maximized' ? 'is-maximized' : ''}`;
      el.style.zIndex = win.zIndex;
      
      const curTheme = document.documentElement.getAttribute('data-theme') || (window.localStorage && window.localStorage.getItem('atelier_active_theme')) || 'light-minimal';
      el.setAttribute('data-theme', curTheme);

      const curWmStyle = this.currentWindowStyle || document.documentElement.getAttribute('data-wm-style') || 'macos';
      el.setAttribute('data-wm-style', curWmStyle);

      el.innerHTML = `
        <div class="window-header">
          <div class="window-traffic-lights">
            ${win.isClosable ? `<button type="button" class="win-btn win-close" title="Fermer (✕)">✕</button>` : ''}
            ${win.isMinimizable ? `<button type="button" class="win-btn win-minimize" title="Minimiser (—)">−</button>` : ''}
            ${win.isMaximizable ? `<button type="button" class="win-btn win-maximize" title="Maximiser / Restaurer (🗖)">🗖</button>` : ''}
          </div>
          <div class="window-title-group">
            <span class="window-icon">${win.icon}</span>
            <span class="window-title-text">${this.escapeHtml(win.title)}</span>
          </div>
          <div class="window-header-actions" id="win-actions-${win.id}"></div>
        </div>
        <div class="window-body" id="win-body-${win.id}"></div>
        ${win.isResizable ? `
          <div class="win-resize-handle res-n" data-handle="n"></div>
          <div class="win-resize-handle res-s" data-handle="s"></div>
          <div class="win-resize-handle res-e" data-handle="e"></div>
          <div class="win-resize-handle res-w" data-handle="w"></div>
          <div class="win-resize-handle res-ne" data-handle="ne"></div>
          <div class="win-resize-handle res-nw" data-handle="nw"></div>
          <div class="win-resize-handle res-se" data-handle="se"></div>
          <div class="win-resize-handle res-sw" data-handle="sw"></div>
        ` : ''}
      `;

      if (!this.desktop) this.init();
      const mountPoint = this.desktop || document.getElementById('webosDesktop') || document.body;
      mountPoint.appendChild(el);

      win.element = el;
      win.headerEl = el.querySelector('.window-header');
      win.bodyEl = el.querySelector('.window-body');
      win.actionsEl = el.querySelector('.window-header-actions');

      // Populate content if provided
      if (config.content) {
        if (typeof config.content === 'string') {
          win.bodyEl.innerHTML = config.content;
        } else if (config.content instanceof HTMLElement) {
          win.bodyEl.appendChild(config.content);
        }
      }

      // Bind Window Controls
      const closeBtn = el.querySelector('.win-close');
      const minBtn = el.querySelector('.win-minimize');
      const maxBtn = el.querySelector('.win-maximize');

      if (closeBtn) closeBtn.onclick = (e) => { e.stopPropagation(); this.closeWindow(win.id); };
      if (minBtn) minBtn.onclick = (e) => { e.stopPropagation(); this.minimizeWindow(win.id); };
      if (maxBtn) maxBtn.onclick = (e) => { e.stopPropagation(); this.toggleMaximize(win.id); };

      // Focus on mousedown / touchstart
      el.addEventListener('pointerdown', () => this.focusWindow(win.id), { passive: true });

      // Double click header to toggle maximize
      if (win.isMaximizable && win.headerEl) {
        win.headerEl.addEventListener('dblclick', (e) => {
          if (e.target.closest('button, input, a, .window-header-actions')) return;
          this.toggleMaximize(win.id);
        });
      }

      // Snappy Hardware-Accelerated Dragging
      if (win.isDraggable && win.headerEl) {
        this.bindWindowDragging(win);
      }

      // 8-Direction Resizing
      if (win.isResizable) {
        this.bindWindowResizing(win);
      }
    }

    /**
     * Snappy 60fps Hardware-Accelerated Dragging with Edge/Corner Window Snapping
     */
    bindWindowDragging(win) {
      let isDragging = false;
      let startX = 0;
      let startY = 0;
      let initialWinX = 0;
      let initialWinY = 0;
      let currentTransformX = 0;
      let currentTransformY = 0;
      let pendingSnapZone = null;
      let rafId = null;

      const header = win.headerEl;

      const onPointerDown = (e) => {
        if (win.state === 'fullscreen') return;
        if (e.target.closest('button, input, a, select, textarea, .window-header-actions')) return;

        // Allow dragging out of maximized or snapped state seamlessly
        if (win.state === 'maximized' || win.snapZone) {
          const prevW = (win.prevBounds && win.prevBounds.width > 240) ? win.prevBounds.width : Math.min(860, Math.round(window.innerWidth * 0.65));
          const prevH = (win.prevBounds && win.prevBounds.height > 180) ? win.prevBounds.height : Math.min(560, Math.round(window.innerHeight * 0.65));
          const ratioX = Math.max(0.15, Math.min(0.85, e.clientX / Math.max(1, window.innerWidth)));
          win.state = 'floating';
          win.snapZone = null;
          win.element.classList.remove('is-maximized', 'is-snapped');
          win.width = prevW;
          win.height = prevH;
          win.x = Math.round(e.clientX - prevW * ratioX);
          win.y = Math.max(52, Math.round(e.clientY - 18));
          this.applyBounds(win);
        }

        isDragging = true;
        startX = e.clientX;
        startY = e.clientY;
        initialWinX = win.x;
        initialWinY = win.y;
        currentTransformX = 0;
        currentTransformY = 0;
        pendingSnapZone = null;

        win.element.classList.add('is-dragging');
        header.setPointerCapture?.(e.pointerId);
      };

      const onPointerMove = (e) => {
        if (!isDragging) return;

        const dx = e.clientX - startX;
        const dy = e.clientY - startY;

        currentTransformX = dx;
        currentTransformY = dy;

        const zone = win.isResizable ? this.detectSnapZone(e.clientX, e.clientY) : null;
        if (zone !== pendingSnapZone) {
          pendingSnapZone = zone;
          if (zone) {
            this.showSnapGhost(zone);
          } else {
            this.hideSnapGhost();
          }
        }

        if (!rafId) {
          rafId = requestAnimationFrame(() => {
            if (isDragging) {
              win.element.style.transform = `translate3d(${currentTransformX}px, ${currentTransformY}px, 0)`;
            }
            rafId = null;
          });
        }
      };

      const onPointerUp = (e) => {
        if (!isDragging) return;
        isDragging = false;

        if (rafId) {
          cancelAnimationFrame(rafId);
          rafId = null;
        }

        win.element.classList.remove('is-dragging');
        header.releasePointerCapture?.(e.pointerId);
        this.hideSnapGhost();

        if (pendingSnapZone) {
          const z = pendingSnapZone;
          pendingSnapZone = null;
          win.element.style.transform = 'none';
          this.snapWindow(win.id, z);
          return;
        }

        // Commit final coordinates
        const newX = Math.max(-win.width + 100, Math.min(window.innerWidth - 100, initialWinX + currentTransformX));
        const newY = Math.max(52, Math.min(window.innerHeight - 80, initialWinY + currentTransformY));

        win.x = newX;
        win.y = newY;
        win.element.style.transform = 'none';
        win.element.style.left = `${win.x}px`;
        win.element.style.top = `${win.y}px`;
      };

      header.addEventListener('pointerdown', onPointerDown);
      window.addEventListener('pointermove', onPointerMove);
      window.addEventListener('pointerup', onPointerUp);
      window.addEventListener('pointercancel', onPointerUp);
    }

    // -------------------------------------------------------------------------
    // LOT D1: WINDOW SNAPPING, VIRTUAL WORKSPACES & EXPOSÉ OVERVIEW
    // -------------------------------------------------------------------------
    getWorkAreaBounds() {
      const topBarH = 52;
      const taskbarH = 42;
      const vw = Math.max(320, window.innerWidth || 1280);
      const vh = Math.max(320, window.innerHeight || 720);
      return { x: 0, y: topBarH, width: vw, height: Math.max(240, vh - topBarH - taskbarH) };
    }

    getSnapBounds(zone) {
      const area = this.getWorkAreaBounds();
      const halfW = Math.floor(area.width / 2);
      const halfH = Math.floor(area.height / 2);
      switch (zone) {
        case 'left':
          return { x: area.x, y: area.y, width: halfW, height: area.height };
        case 'right':
          return { x: area.x + halfW, y: area.y, width: area.width - halfW, height: area.height };
        case 'top-left':
          return { x: area.x, y: area.y, width: halfW, height: halfH };
        case 'top-right':
          return { x: area.x + halfW, y: area.y, width: area.width - halfW, height: halfH };
        case 'bottom-left':
          return { x: area.x, y: area.y + halfH, width: halfW, height: area.height - halfH };
        case 'bottom-right':
          return { x: area.x + halfW, y: area.y + halfH, width: area.width - halfW, height: area.height - halfH };
        case 'maximize':
        case 'top':
          return { x: area.x, y: area.y, width: area.width, height: area.height };
        default:
          return null;
      }
    }

    detectSnapZone(clientX, clientY) {
      const vw = window.innerWidth || 1280;
      const vh = window.innerHeight || 720;
      const edge = 20;
      const corner = 110;
      const nearLeft = clientX <= edge;
      const nearRight = clientX >= vw - edge;
      const nearTop = clientY <= 60;
      const nearBottom = clientY >= vh - 64;

      if (nearLeft) {
        if (clientY <= corner + 40) return 'top-left';
        if (clientY >= vh - corner - 40) return 'bottom-left';
        return 'left';
      }
      if (nearRight) {
        if (clientY <= corner + 40) return 'top-right';
        if (clientY >= vh - corner - 40) return 'bottom-right';
        return 'right';
      }
      if (nearTop && !nearBottom) {
        return 'maximize';
      }
      return null;
    }

    showSnapGhost(zone) {
      const bounds = this.getSnapBounds(zone);
      if (!bounds || typeof document === 'undefined' || !document.body) return;
      if (!this._snapGhostEl) {
        const g = document.createElement('div');
        g.id = 'wmSnapGhost';
        g.className = 'wm-snap-ghost';
        document.body.appendChild(g);
        this._snapGhostEl = g;
      }
      const g = this._snapGhostEl;
      g.style.display = 'block';
      g.style.left = (bounds.x + 6) + 'px';
      g.style.top = (bounds.y + 6) + 'px';
      g.style.width = Math.max(40, bounds.width - 12) + 'px';
      g.style.height = Math.max(40, bounds.height - 12) + 'px';
    }

    hideSnapGhost() {
      if (this._snapGhostEl) {
        this._snapGhostEl.style.display = 'none';
      }
    }

    snapWindow(id, zone) {
      const win = this.windows.get(id);
      if (!win || !win.element) return false;
      if (zone === 'maximize' || zone === 'top') {
        if (win.state !== 'maximized') {
          win.prevBounds = { x: win.x, y: win.y, width: win.width, height: win.height };
        }
        win.state = 'maximized';
        win.snapZone = null;
        win.element.classList.remove('is-snapped');
        this.applyMaximized(win);
        this.updateTaskbar();
        return true;
      }
      const bounds = this.getSnapBounds(zone);
      if (!bounds) return false;
      if (!win.snapZone && win.state !== 'maximized') {
        win.prevBounds = { x: win.x, y: win.y, width: win.width, height: win.height };
      }
      win.state = 'floating';
      win.snapZone = zone;
      win.x = bounds.x;
      win.y = bounds.y;
      win.width = bounds.width;
      win.height = bounds.height;
      win.element.classList.remove('is-maximized');
      win.element.classList.add('is-snapped');
      this.applyBounds(win);
      this.focusWindow(id);
      if (typeof win.onResize === 'function') {
        try { win.onResize(win); } catch (e) {}
      }
      if (window.EventBus) {
        window.EventBus.emit('window:snap', { windowId: id, zone, bounds });
      }
      return true;
    }

    unsnapWindow(id) {
      const win = this.windows.get(id);
      if (!win || !win.element) return false;
      win.snapZone = null;
      win.element.classList.remove('is-snapped', 'is-maximized');
      win.state = 'floating';
      if (win.prevBounds && win.prevBounds.width > 200) {
        win.x = win.prevBounds.x;
        win.y = win.prevBounds.y;
        win.width = win.prevBounds.width;
        win.height = win.prevBounds.height;
      }
      this.applyBounds(win);
      this.updateTaskbar();
      return true;
    }

    switchWorkspace(targetWs) {
      const next = Math.max(1, Math.min(this.workspaceCount, Number(targetWs) || 1));
      if (next === this.currentWorkspace) return this.currentWorkspace;
      this.currentWorkspace = next;
      let topWin = null;
      this.windows.forEach((w) => {
        if (!w || !w.element) return;
        const ws = Number(w.workspace) || 1;
        const onCur = (ws === this.currentWorkspace);
        w.element.classList.toggle('is-other-workspace', !onCur);
        if (!onCur) {
          w.element.style.display = 'none';
        } else if (w.state !== 'minimized') {
          w.element.style.display = 'flex';
          if (!topWin || w.zIndex > topWin.zIndex) topWin = w;
        }
      });
      if (topWin) {
        this.focusWindow(topWin.id);
      } else {
        this.activeWindowId = null;
        if (window.MenuBarManager && typeof window.MenuBarManager.restoreDefaultMenu === 'function') {
          window.MenuBarManager.restoreDefaultMenu();
        }
      }
      this.updateTaskbar();
      if (this.exposeOpen) this.renderExpose();
      if (window.EventBus) {
        window.EventBus.emit('wm:workspace:changed', { workspace: this.currentWorkspace });
      }
      return this.currentWorkspace;
    }

    moveWindowToWorkspace(winId, targetWs) {
      const win = this.windows.get(winId);
      const next = Math.max(1, Math.min(this.workspaceCount, Number(targetWs) || 1));
      if (!win) return false;
      win.workspace = next;
      const onCur = (next === this.currentWorkspace);
      if (win.element) {
        win.element.classList.toggle('is-other-workspace', !onCur);
        win.element.style.display = (onCur && win.state !== 'minimized') ? 'flex' : 'none';
      }
      if (!onCur && this.activeWindowId === winId) {
        this.activeWindowId = null;
      }
      this.updateTaskbar();
      if (this.exposeOpen) this.renderExpose();
      if (window.EventBus) {
        window.EventBus.emit('wm:workspace:changed', { workspace: this.currentWorkspace, movedWindowId: winId, targetWorkspace: next });
      }
      return true;
    }

    getWorkspaceWindows(ws = this.currentWorkspace) {
      return Array.from(this.windows.values()).filter(w => (Number(w.workspace) || 1) === ws);
    }

    toggleExpose() {
      if (this.exposeOpen) {
        this.closeExpose();
      } else {
        this.openExpose();
      }
    }

    openExpose() {
      if (typeof document === 'undefined' || !document.body) return;
      this.exposeOpen = true;
      if (!this._exposeEl) {
        const el = document.createElement('div');
        el.id = 'wmExposeOverlay';
        el.className = 'wm-expose-overlay';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        document.body.appendChild(el);
        this._exposeEl = el;
      }
      this.renderExpose();
    }

    closeExpose() {
      this.exposeOpen = false;
      if (this._exposeEl && this._exposeEl.parentNode) {
        this._exposeEl.parentNode.removeChild(this._exposeEl);
      }
      this._exposeEl = null;
    }

    _t(key, params) {
      if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
        return window.I18nEngine.t(key, params);
      }
      return key;
    }

    renderExpose() {
      if (!this._exposeEl || !this.exposeOpen) return;
      const wsNums = [1, 2, 3, 4];
      const curWins = this.getWorkspaceWindows(this.currentWorkspace).sort((a, b) => b.zIndex - a.zIndex);

      const wsBarHtml = wsNums.map((n) => {
        const cnt = this.getWorkspaceWindows(n).length;
        const active = n === this.currentWorkspace ? 'active' : '';
        return `<button type="button" class="wm-expose-ws-btn ${active}" data-ws="${n}">${this.escapeHtml(this._t('wm.workspace_n', { n }))}${cnt > 0 ? ` <span class="wm-expose-ws-cnt">${cnt}</span>` : ''}</button>`;
      }).join('');

      const cardsHtml = curWins.length === 0
        ? `<div class="wm-expose-empty">${this.escapeHtml(this._t('wm.expose_empty'))}</div>`
        : curWins.map((w) => {
            const isAct = w.id === this.activeWindowId && w.state !== 'minimized';
            const moveBtns = wsNums.filter(n => n !== (Number(w.workspace) || 1))
              .map(n => `<button type="button" class="wm-expose-mini-btn" data-move-win="${this.escapeHtml(w.id)}" data-move-ws="${n}" title="${this.escapeHtml(this._t('wm.move_to_ws', { n }))}">→${n}</button>`).join('');
            return `
              <div class="wm-expose-card ${isAct ? 'active' : ''}" data-focus-win="${this.escapeHtml(w.id)}">
                <div class="wm-expose-card-head">
                  <span class="wm-expose-card-icon">${w.icon || '📱'}</span>
                  <span class="wm-expose-card-title">${this.escapeHtml(w.title || w.appId || '')}</span>
                  <button type="button" class="wm-expose-mini-btn danger" data-close-win="${this.escapeHtml(w.id)}" title="${this.escapeHtml(this._t('common.close'))}">✕</button>
                </div>
                <div class="wm-expose-card-preview">
                  <div class="wm-expose-card-badge">${this.escapeHtml(w.appId || 'app')} · ${this.escapeHtml(w.snapZone || w.state || 'floating')}</div>
                </div>
                <div class="wm-expose-card-foot">
                  <div class="wm-expose-snap-group">
                    <button type="button" class="wm-expose-mini-btn" data-snap-win="${this.escapeHtml(w.id)}" data-snap-zone="left" title="${this.escapeHtml(this._t('wm.snap_left'))}">◧</button>
                    <button type="button" class="wm-expose-mini-btn" data-snap-win="${this.escapeHtml(w.id)}" data-snap-zone="right" title="${this.escapeHtml(this._t('wm.snap_right'))}">◨</button>
                    <button type="button" class="wm-expose-mini-btn" data-snap-win="${this.escapeHtml(w.id)}" data-snap-zone="maximize" title="${this.escapeHtml(this._t('wm.snap_max'))}">⬜</button>
                  </div>
                  <div class="wm-expose-move-group">${moveBtns}</div>
                </div>
              </div>`;
          }).join('');

      this._exposeEl.innerHTML = `
        <div class="wm-expose-inner">
          <div class="wm-expose-header">
            <div class="wm-expose-title">⊞ ${this.escapeHtml(this._t('wm.expose_title'))}</div>
            <div class="wm-expose-ws-bar">${wsBarHtml}</div>
            <button type="button" id="wmExposeCloseBtn" class="wm-expose-close">✕</button>
          </div>
          <div class="wm-expose-grid">${cardsHtml}</div>
        </div>
      `;

      this._exposeEl.onclick = (e) => {
        if (e.target === this._exposeEl) this.closeExpose();
      };
      const closeBtn = this._exposeEl.querySelector('#wmExposeCloseBtn');
      if (closeBtn) closeBtn.onclick = () => this.closeExpose();

      this._exposeEl.querySelectorAll('[data-ws]').forEach((b) => {
        b.onclick = (e) => {
          e.stopPropagation();
          this.switchWorkspace(Number(b.dataset.ws));
        };
      });
      this._exposeEl.querySelectorAll('[data-close-win]').forEach((b) => {
        b.onclick = (e) => {
          e.stopPropagation();
          this.closeWindow(b.dataset.closeWin);
          this.renderExpose();
        };
      });
      this._exposeEl.querySelectorAll('[data-snap-win]').forEach((b) => {
        b.onclick = (e) => {
          e.stopPropagation();
          const wid = b.dataset.snapWin;
          this.restoreWindow(wid);
          this.snapWindow(wid, b.dataset.snapZone);
          this.closeExpose();
        };
      });
      this._exposeEl.querySelectorAll('[data-move-win]').forEach((b) => {
        b.onclick = (e) => {
          e.stopPropagation();
          this.moveWindowToWorkspace(b.dataset.moveWin, Number(b.dataset.moveWs));
        };
      });
      this._exposeEl.querySelectorAll('[data-focus-win]').forEach((card) => {
        card.onclick = (e) => {
          if (e.target.closest('button')) return;
          const wid = card.dataset.focusWin;
          this.restoreWindow(wid);
          this.closeExpose();
        };
      });
    }

    /**
     * 8-Direction Resizing Engine
     */
    bindWindowResizing(win) {
      let isResizing = false;
      let activeHandle = null;
      let startX = 0;
      let startY = 0;
      let startW = 0;
      let startH = 0;
      let startPosX = 0;
      let startPosY = 0;

      const handles = win.element.querySelectorAll('.win-resize-handle');
      handles.forEach(handle => {
        handle.addEventListener('pointerdown', (e) => {
          if (win.state === 'maximized' || win.state === 'fullscreen') return;
          e.stopPropagation();
          e.preventDefault();

          isResizing = true;
          activeHandle = handle.dataset.handle;
          startX = e.clientX;
          startY = e.clientY;
          startW = win.width;
          startH = win.height;
          startPosX = win.x;
          startPosY = win.y;

          win.element.classList.add('is-resizing');
          handle.setPointerCapture?.(e.pointerId);
        });
      });

      window.addEventListener('pointermove', (e) => {
        if (!isResizing || !activeHandle) return;

        const dx = e.clientX - startX;
        const dy = e.clientY - startY;

        let newW = startW;
        let newH = startH;
        let newX = startPosX;
        let newY = startPosY;

        if (activeHandle.includes('e')) newW = Math.max(win.minWidth, startW + dx);
        if (activeHandle.includes('s')) newH = Math.max(win.minHeight, startH + dy);
        if (activeHandle.includes('w')) {
          const adjW = Math.max(win.minWidth, startW - dx);
          newX = startPosX + (startW - adjW);
          newW = adjW;
        }
        if (activeHandle.includes('n')) {
          const adjH = Math.max(win.minHeight, startH - dy);
          newY = startPosY + (startH - adjH);
          newH = adjH;
        }

        win.x = newX;
        win.y = newY;
        win.width = newW;
        win.height = newH;
        this.applyBounds(win);
      });

      const onResizeEnd = (e) => {
        if (!isResizing) return;
        isResizing = false;
        activeHandle = null;
        win.element.classList.remove('is-resizing');
      };

      window.addEventListener('pointerup', onResizeEnd);
      window.addEventListener('pointercancel', onResizeEnd);
    }

    applyBounds(win) {
      if (!win.element) return;
      win.element.style.left = `${win.x}px`;
      win.element.style.top = `${win.y}px`;
      win.element.style.width = `${win.width}px`;
      win.element.style.height = `${win.height}px`;
      win.element.style.transform = 'none';
    }

    applyMaximized(win) {
      if (!win.element) return;
      win.element.classList.add('is-maximized');
      win.element.style.left = '0px';
      win.element.style.top = '52px';
      win.element.style.width = '100vw';
      win.element.style.height = 'calc(100vh - 94px)'; // Leave room for top bar (52px) and taskbar (42px)
      win.element.style.transform = 'none';

      const maxBtn = win.element.querySelector('.win-maximize');
      if (maxBtn) {
        maxBtn.title = 'Restaurer (🗗)';
      }
    }

    focusWindow(id) {
      const win = this.windows.get(id);
      if (!win || !win.element) return;

      const wasAlreadyActive = (this.activeWindowId === id);

      this.activeWindowId = id;
      win.zIndex = ++this.topZIndex;
      win.element.style.zIndex = win.zIndex;

      // Update active styling
      this.windows.forEach(w => {
        if (w.element) {
          w.element.classList.toggle('is-active', w.id === id);
        }
      });

      this.updateTaskbar();

      if (!wasAlreadyActive) {
        // Emit focus event to MenuBarManager and EventBus
        if (window.EventBus) {
          window.EventBus.emit('window:focus', { windowId: id, appId: win.appId, win });
        }

        if (typeof win.onFocus === 'function') {
          win.onFocus(win);
        }
      }
    }

    minimizeWindow(id) {
      const win = this.windows.get(id);
      if (!win || !win.element) return;

      win.state = 'minimized';
      win.element.classList.add('is-minimized');
      win.element.style.display = 'none';

      this.updateTaskbar();

      // Focus next top window
      const remaining = Array.from(this.windows.values())
        .filter(w => w.state !== 'minimized')
        .sort((a, b) => b.zIndex - a.zIndex);

      if (remaining.length > 0) {
        this.focusWindow(remaining[0].id);
      } else {
        this.activeWindowId = null;
        if (window.MenuBarManager) {
          window.MenuBarManager.restoreDefaultMenu();
        }
      }
    }

    restoreWindow(id) {
      const win = this.windows.get(id);
      if (!win || !win.element) return;

      win.element.style.display = 'flex';
      win.element.classList.remove('is-minimized');

      if (win.state === 'maximized') {
        this.applyMaximized(win);
      } else {
        win.state = 'floating';
        this.applyBounds(win);
      }

      this.focusWindow(id);
    }

    toggleMaximize(id) {
      const win = this.windows.get(id);
      if (!win || !win.element) return;

      if (win.state === 'maximized') {
        win.state = 'floating';
        win.element.classList.remove('is-maximized');

        const fallbackW = Math.min(880, Math.max(480, Math.round(window.innerWidth * 0.75)));
        const fallbackH = Math.min(580, Math.max(360, Math.round(window.innerHeight * 0.70)));
        const fallbackX = Math.max(20, Math.round((window.innerWidth - fallbackW) / 2));
        const fallbackY = Math.max(60, Math.round((window.innerHeight - fallbackH) / 2));

        const hasValidPrev = win.prevBounds &&
                             win.prevBounds.width > 200 &&
                             win.prevBounds.height > 150 &&
                             win.prevBounds.width < (window.innerWidth - 40);

        win.x = hasValidPrev ? win.prevBounds.x : fallbackX;
        win.y = hasValidPrev ? win.prevBounds.y : fallbackY;
        win.width = hasValidPrev ? win.prevBounds.width : fallbackW;
        win.height = hasValidPrev ? win.prevBounds.height : fallbackH;

        this.applyBounds(win);

        const maxBtn = win.element.querySelector('.win-maximize');
        if (maxBtn) {
          maxBtn.title = 'Maximiser (🗖)';
        }
      } else {
        win.prevBounds = { x: win.x, y: win.y, width: win.width, height: win.height };
        win.state = 'maximized';
        this.applyMaximized(win);
      }

      this.updateTaskbar();
    }

    maximizeWindow(id) {
      this.toggleMaximize(id);
    }

    minimizeWindow(id) {
      this.minimize(id);
    }

    restoreWindow(id) {
      this.restore(id);
    }

    closeWindow(id, options = {}) {
      const win = this.windows.get(id);
      if (!win) return false;

      const force = Boolean(options && options.force);
      if (!force && win._closingInProgress) {
        return false;
      }

      if (!force && typeof win.onBeforeClose === 'function') {
        let decision;
        try {
          decision = win.onBeforeClose(win, options);
        } catch (err) {
          console.warn(`[WindowManager] onBeforeClose error for ${id}:`, err);
          decision = true;
        }
        if (decision === false) return false;
        if (decision && typeof decision.then === 'function') {
          win._closingInProgress = true;
          decision.then((allowed) => {
            win._closingInProgress = false;
            if (allowed !== false && this.windows.has(id)) {
              this.closeWindow(id, { ...options, force: true });
            }
          }).catch(() => {
            win._closingInProgress = false;
          });
          return false;
        }
      }

      if (typeof win.onClose === 'function') {
        const res = win.onClose(win, options);
        if (!force && res === false) return false;
      }

      if (win.element && win.element.parentNode) {
        win.element.parentNode.removeChild(win.element);
      }

      this.windows.delete(id);
      this.updateTaskbar();

      if (window.EventBus) {
        window.EventBus.emit('window:close', { windowId: id, appId: win.appId });
      }

      // Focus next top window
      const remaining = Array.from(this.windows.values())
        .filter(w => w.state !== 'minimized')
        .sort((a, b) => b.zIndex - a.zIndex);

      if (remaining.length > 0) {
        this.focusWindow(remaining[0].id);
      } else {
        this.activeWindowId = null;
        if (window.MenuBarManager) {
          window.MenuBarManager.restoreDefaultMenu();
        }
      }
      return true;
    }

    setTitle(id, title) {
      const win = this.windows.get(id);
      if (!win) return;
      win.title = title;
      const titleEl = win.element?.querySelector('.window-title-text');
      if (titleEl) titleEl.textContent = title;
      this.updateTaskbar();
    }

    onLocaleChanged(code) {
      this.windows.forEach(win => {
        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle(win.appId)
          : win.appName;

        win.appName = appTitle;
        win.title = `${appTitle}${win.fileName ? ` : ${win.fileName}` : ''}`;

        if (win.element) {
          const titleEl = win.element.querySelector('.window-title-text');
          if (titleEl) {
            titleEl.textContent = win.title;
          }
        }

        if (typeof win.onLocaleChanged === 'function') {
          try {
            win.onLocaleChanged(code);
          } catch (e) {
            console.error('[WindowManager] Error in win.onLocaleChanged', e);
          }
        }
      });

      this.updateTaskbar();

      // Re-trigger onFocus on active window to update the active top contextual menubar
      if (this.activeWindowId && this.windows.has(this.activeWindowId)) {
        const activeWin = this.windows.get(this.activeWindowId);
        if (typeof activeWin.onFocus === 'function') {
          try {
            activeWin.onFocus();
          } catch (e) {
            console.error('[WindowManager] Error refreshing active window onFocus', e);
          }
        }
      }
    }

    escapeHtml(str) {
      if (typeof str !== 'string') return '';
      return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
  }

  window.WindowManager = new WebOSWindowManager();
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => window.WindowManager.init());
  } else {
    window.WindowManager.init();
  }
})(window);
