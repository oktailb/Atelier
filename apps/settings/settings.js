/**
 * Atelier by GallusTech - Settings & Control Panel Application (apps/settings/settings.js)
 * Modernized Control Panel inheriting from WebOSApp (window.sys.App)
 */
(function (window) {
  const PERMISSION_KEYS = [
    { key: 'can_upload', labelKey: 'admin.perm_upload' },
    { key: 'can_delete', labelKey: 'admin.perm_delete' },
    { key: 'can_move', labelKey: 'admin.perm_move' },
    { key: 'can_comment', labelKey: 'admin.perm_comment' },
    { key: 'can_create_folder', labelKey: 'admin.perm_create_folder' },
    { key: 'can_download_archive', labelKey: 'admin.perm_download_archive' },
    { key: 'can_download_item', labelKey: 'admin.perm_download_item' },
    { key: 'can_use_browser_proxy', labelKey: 'settings.perm_browser_proxy' },
    { key: 'can_use_ai_agent', labelKey: 'settings.perm_ai_agent' }
  ];

  const MATRIX_ROLES = [
    { id: 'anonymous', labelKey: 'settings.role_anonymous' },
    { id: 'guest', labelKey: 'settings.role_guest' },
    { id: 'user', labelKey: 'settings.role_user' }
  ];

  class SettingsApp extends window.sys.App {
    constructor() {
      super({
        id: 'settings',
        title: 'settings.app_title',
        icon: '⚙️',
        width: 1060,
        height: 680,
        minWidth: 660,
        minHeight: 460,
        resizable: true,
        tabLayout: 'sidebar',
        tabs: [
          { id: 'security', label: 'settings.tab_security', icon: '🛡️', group: 'settings.group_access' },
          { id: 'crypto_policy', label: 'settings.tab_crypto_policy', icon: '⚛️', group: 'settings.group_access' },
          { id: 'hardening', label: 'settings.tab_hardening', icon: '🏛️', group: 'settings.group_access' },
          { id: 'compliance', label: 'settings.tab_compliance', icon: '📋', group: 'settings.group_access' },
          { id: 'users', label: 'settings.tab_users_accounts', icon: '👤', group: 'settings.group_access' },
          { id: 'registration', label: 'settings.tab_registration', icon: '🔐', group: 'settings.group_access' },
          { id: 'mail', label: 'settings.tab_mail', icon: '✉️', group: 'settings.group_access' },
          { id: 'shares', label: 'settings.tab_shares_audit', icon: '💽', group: 'settings.group_access' },
          { id: 'appearance', label: 'settings.tab_appearance', icon: '🎨', group: 'settings.group_interface' },
          { id: 'branding', label: 'settings.tab_branding', icon: '🏷️', group: 'settings.group_interface' },
          { id: 'explorer', label: 'settings.tab_explorer', icon: '🗂️', group: 'settings.group_interface' },
          { id: 'autostart', label: 'settings.tab_autostart', icon: '🚀', group: 'settings.group_interface' },
          { id: 'storage', label: 'settings.tab_storage', icon: '☁️', group: 'settings.group_system' },
          { id: 'ai_agent', label: 'settings.tab_ai_agent', icon: '✨', group: 'settings.group_system' },
          { id: 'automations', label: 'settings.tab_automations', icon: '⚡', group: 'settings.group_system' },
          { id: 'plugins', label: 'settings.tab_plugins', icon: '🧩', group: 'settings.group_system' },
          { id: 'packages', label: 'settings.tab_packages', icon: '📦', group: 'settings.group_system' },
          { id: 'updates', label: 'settings.tab_updates', icon: '🔄', group: 'settings.group_system' },
          { id: 'system', label: 'settings.tab_system', icon: '⚙️', group: 'settings.group_system' },
          { id: 'privacy', label: 'settings.tab_privacy', icon: '🍪', group: 'settings.group_system' }
        ],
        state: {
          permissions: {},
          rolePermissions: { anonymous: {}, guest: {}, user: {} },
          globalDesktopShortcuts: null,
          systemInfo: null,
          testResults: null,
          isTesting: false,
          activeWallpaper: (window.sys && window.sys.storage && typeof window.sys.storage.getPref === 'function')
            ? (window.sys.storage.getPref('wallpaper', 'nebula', 'atelier_desktop_wallpaper') || 'nebula')
            : (localStorage.getItem('atelier_desktop_wallpaper') || 'nebula'),
          activeTheme: (window.sys && window.sys.storage && typeof window.sys.storage.getPref === 'function')
            ? (window.sys.storage.getPref('theme', 'light-minimal', 'atelier_active_theme') || 'light-minimal')
            : (localStorage.getItem('atelier_active_theme') || 'light-minimal'),
          activeWmStyle: (window.sys && window.sys.storage && typeof window.sys.storage.getPref === 'function')
            ? (window.sys.storage.getPref('window_style', 'macos', 'atelier_window_style') || 'macos')
            : (localStorage.getItem('atelier_window_style') || 'macos')
        }
      });

      this.customSections = [];
    }

    _getUserPref(key, fallback, legacyKey) {
      if (window.sys && window.sys.storage && typeof window.sys.storage.getPref === 'function') {
        return window.sys.storage.getPref(key, fallback, legacyKey) || fallback;
      }
      try {
        return (legacyKey && localStorage.getItem(legacyKey)) || fallback;
      } catch (e) {
        return fallback;
      }
    }

    _setUserPref(key, value, legacyKey) {
      if (window.sys && window.sys.storage && typeof window.sys.storage.setPref === 'function') {
        window.sys.storage.setPref(key, value, { legacyLocalKey: legacyKey });
        return;
      }
      try {
        if (legacyKey) localStorage.setItem(legacyKey, value);
      } catch (e) { }
    }

    onInit() {
      if (window.EventBus) {
        window.EventBus.on('settings:register_section', (section) => this.registerSection(section));
        window.EventBus.on('locale:changed', () => this.render());
        window.EventBus.on('theme:changed', ({ themeId }) => {
          this.state.activeTheme = themeId;
          this.render();
        });
        window.EventBus.on('wm:style:changed', ({ styleId }) => {
          this.state.activeWmStyle = styleId;
          this.render();
        });
        window.EventBus.on('auth:changed', () => {
          this.applySavedWallpaper(false);
          this.applySavedTheme(true);
          this.applySavedWindowStyle(true);
          const prefLocale = this._getUserPref('locale', '', null);
          if (prefLocale && window.I18nEngine && window.I18nEngine.currentLocale !== prefLocale && typeof window.I18nEngine.setLocale === 'function') {
            window.I18nEngine.setLocale(prefLocale);
          }
          if (this.window) this.render();
        });
      }
      this.applySavedWallpaper(false);
      this.applySavedTheme(true);
      this.applySavedWindowStyle(true);
      this.loadWindowStyles();
    }

    onOpen() {
      this.loadPermissions();
      this.loadSystemInfo();
      this.loadAutostartConfig();
      this.loadDisabledApps();
      this.loadWindowStyles();
      if (this.isAdmin) this.loadGlobalDesktopTemplate();
    }

    registerSection(section) {
      if (!section || !section.id || typeof section.render !== 'function') return;
      const existingIdx = this.customSections.findIndex(s => s.id === section.id);
      if (existingIdx >= 0) {
        this.customSections[existingIdx] = section;
      } else {
        this.customSections.push(section);
        if (!this.tabs.some(t => t.id === section.id)) {
          this.tabs.push({ id: section.id, label: section.title, icon: section.icon || '🔌' });
          // Refresh live tab bar if Settings window is already open
          const nav = document.getElementById(`${this.id}TabNav`);
          const tabRow = nav ? nav.firstElementChild : null;
          if (tabRow && !tabRow.querySelector(`[data-tab="${section.id}"]`)) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `webos-tab-item ${section.id === this.currentTab ? 'active' : ''}`;
            btn.dataset.tab = section.id;
            btn.innerHTML = `${section.icon ? `<span>${this.escapeHtml(section.icon)}</span>` : ''}<span>${this.escapeHtml(this.t(section.title))}</span>`;
            tabRow.appendChild(btn);
          }
        }
      }
      this.render();
    }

    renderTab(tabId) {
      switch (tabId) {
        case 'security': return this.renderSecurityTab();
        case 'crypto_policy':
        case 'hardening':
        case 'compliance':
        case 'users':
        case 'registration':
        case 'mail':
        case 'shares':
        case 'storage':
        case 'ai_agent':
        case 'automations':
        case 'explorer':
        case 'branding':
        case 'packages':
        case 'updates':
          return `<div id="settingsCustomSection_${tabId}"></div>`;
        case 'appearance': return this.renderAppearanceTab();
        case 'autostart': return this.renderAutostartTab();
        case 'system': return this.renderSystemTab();
        case 'privacy': return this.renderPrivacyTab();
        case 'plugins': return this.renderPluginsTab();
        default: {
          const custom = this.customSections.find(s => s.id === tabId);
          if (custom) {
            return `<div id="settingsCustomSection_${custom.id}"></div>`;
          }
          return this.renderSecurityTab();
        }
      }
    }

    bindEvents(container) {
      if (!container || !window.sys || !window.sys.ui || !window.sys.ui.bindActions) return;

      window.sys.ui.bindActions(container, {
        'click #settingsAuthActionBtn': () => this.handleAuthAction(),
        'click #settingsAuthLogoutBtn': () => this.logoutAdmin(),
        'submit #settingsLoginForm': (form, e) => { e.preventDefault(); this.loginAdmin(container); },
        'click #settingsSavePermsBtn': () => this.savePermissions(container),
        'click #settingsPublishGlobalDesktopBtn': () => this.publishCurrentDesktopAsGlobal(),
        'click [data-remove-global-sc]': (btn) => this.removeGlobalDesktopShortcut(btn.dataset.removeGlobalSc),
        'submit #settingsChangePassForm': (form, e) => { e.preventDefault(); this.changePassword(container); },
        'click [data-wallpaper-id]': (tile) => {
          const wId = tile.dataset.wallpaperId;
          this.setWallpaper(wId);
          container.querySelectorAll('[data-wallpaper-id]').forEach(t => t.classList.toggle('active', t === tile));
        },
        'click #applyCustomWallpaperBtn': () => {
          const input = container.querySelector('#customWallpaperInput');
          if (input && input.value.trim()) {
            this.setCustomWallpaper(input.value.trim());
            container.querySelectorAll('[data-wallpaper-id]').forEach(t => t.classList.remove('active'));
          }
        },
        'click [data-theme-id]': (card) => {
          const tId = card.dataset.themeId;
          this.setTheme(tId);
          container.querySelectorAll('[data-theme-id]').forEach(c => c.classList.toggle('active', c === card));
        },
        'click [data-wm-style-id]': (card) => {
          const styleId = card.dataset.wmStyleId;
          this.setWindowStyle(styleId);
          container.querySelectorAll('[data-wm-style-id]').forEach(c => c.classList.toggle('active', c === card));
        },
        'click #settingsSaveAutostartBtn': () => this.saveAutostartConfig(container),
        'change #settingsLangListBox': (select) => {
          const lang = select.value;
          this._setUserPref('locale', lang, null);
          if (window.desktop && typeof window.desktop.setLocale === 'function') {
            window.desktop.setLocale(lang);
          } else if (window.I18nEngine) {
            window.I18nEngine.setLocale(lang);
          }
        },
        'click #settingsRunTestsBtn': () => this.runUnitTests(container),
        'click #setCookieSaveBtn': () => this.saveCookiePreferences(container),
        'click #settingsResetStorageBtn': () => this.resetLocalStorage(),
        'change .app-enable-toggle': (chk) => {
          const aId = chk.dataset.appId;
          const enabled = chk.checked;
          if (window.sys && window.sys.appManager) {
            window.sys.appManager.setAppEnabled(aId, enabled);
            const appName = window.sys.appManager.getAppTitle(aId);
            this.toast.success(enabled ? this.t('settings.app_enabled_msg', { name: appName }) : this.t('settings.app_disabled_msg', { name: appName }));
            this.render();
          }
        },
        'click [data-launch-app]': (btn) => {
          const aId = btn.dataset.launchApp;
          if (window.sys && window.sys.appManager) {
            window.sys.appManager.launchApp(aId);
          }
        }
      });

      // Bind modular Users/Registration/Mail/Shares/Storage & AI Agent panels if active
      const modularPanelSections = ['users', 'registration', 'mail', 'shares', 'storage'];
      if (this.currentTab === 'crypto_policy' && window.AtelierCryptoPolicyPanel && typeof window.AtelierCryptoPolicyPanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_crypto_policy');
        if (panelArea) {
          window.AtelierCryptoPolicyPanel.render(panelArea, this);
        }
      } else if (this.currentTab === 'hardening' && window.AtelierHardeningPanel && typeof window.AtelierHardeningPanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_hardening');
        if (panelArea) {
          window.AtelierHardeningPanel.render(panelArea, this);
        }
      } else if (this.currentTab === 'compliance' && window.AtelierCompliancePanel && typeof window.AtelierCompliancePanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_compliance');
        if (panelArea) {
          window.AtelierCompliancePanel.render(panelArea, this);
        }
      } else if (this.currentTab === 'ai_agent' && window.AtelierAiPanel && typeof window.AtelierAiPanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_ai_agent');
        if (panelArea) {
          window.AtelierAiPanel.render(panelArea, this);
        }
      } else if (this.currentTab === 'automations' && window.AtelierAutomationsPanel && typeof window.AtelierAutomationsPanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_automations');
        if (panelArea) {
          window.AtelierAutomationsPanel.render(panelArea, this);
        }
      } else if (this.currentTab === 'explorer' && window.AtelierExplorerPanel && typeof window.AtelierExplorerPanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_explorer');
        if (panelArea) {
          window.AtelierExplorerPanel.render(panelArea, this);
        }
      } else if (this.currentTab === 'branding' && window.AtelierBrandingPanel && typeof window.AtelierBrandingPanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_branding');
        if (panelArea) {
          window.AtelierBrandingPanel.render(panelArea, this);
        }
      } else if (this.currentTab === 'packages' && window.AtelierPackagesPanel && typeof window.AtelierPackagesPanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_packages');
        if (panelArea) {
          window.AtelierPackagesPanel.render(panelArea, this);
        }
      } else if (this.currentTab === 'updates' && window.AtelierUpdatesPanel && typeof window.AtelierUpdatesPanel.render === 'function') {
        const panelArea = container.querySelector('#settingsCustomSection_updates');
        if (panelArea) {
          window.AtelierUpdatesPanel.render(panelArea, this);
        }
      } else if (modularPanelSections.includes(this.currentTab) && window.AtelierUsersPanel && typeof window.AtelierUsersPanel.renderSection === 'function') {
        const panelArea = container.querySelector(`#settingsCustomSection_${this.currentTab}`);
        if (panelArea) {
          window.AtelierUsersPanel.renderSection(this.currentTab, panelArea, this);
        }
      } else {
        const custom = this.customSections.find(s => s.id === this.currentTab);
        if (custom) {
          const customArea = container.querySelector(`#settingsCustomSection_${custom.id}`);
          if (customArea && typeof custom.render === 'function') {
            custom.render(customArea, this);
          }
        }
      }

      // If Security tab is active and user is logged in, populate Self-Profile, Active Sessions, WebDAV App Passwords & Account Data/Deletion cards
      if (this.currentTab === 'security' && window.AtelierUsersPanel) {
        const profHost = container.querySelector('#settingsSelfProfileHost');
        if (profHost && typeof window.AtelierUsersPanel.renderSelfProfileCard === 'function') {
          window.AtelierUsersPanel.renderSelfProfileCard(profHost, this);
        }
        const sessHost = container.querySelector('#settingsActiveSessionsHost');
        if (sessHost && typeof window.AtelierUsersPanel.renderSessionsCard === 'function') {
          window.AtelierUsersPanel.renderSessionsCard(sessHost, this);
        }
        const davHost = container.querySelector('#settingsAppPasswordsHost');
        if (davHost && typeof window.AtelierUsersPanel.renderAppPasswordsCard === 'function') {
          window.AtelierUsersPanel.renderAppPasswordsCard(davHost, this);
        }
        const dangerHost = container.querySelector('#settingsAccountDangerHost');
        if (dangerHost && typeof window.AtelierUsersPanel.renderAccountDangerZoneCard === 'function') {
          window.AtelierUsersPanel.renderAccountDangerZoneCard(dangerHost, this);
        }
      }

      // If System tab is active, populate Async Jobs Worker & Instance Backups cards (Admin)
      if (this.currentTab === 'system' && window.AtelierUsersPanel && typeof window.AtelierUsersPanel.renderJobsAndBackupsSection === 'function') {
        const jobsHost = container.querySelector('#settingsJobsBackupsHost');
        if (jobsHost) {
          window.AtelierUsersPanel.renderJobsAndBackupsSection(jobsHost, this);
        }
      }

      // If Plugins tab is active, populate User Default File Associations & Admin External Apps Manager
      if (this.currentTab === 'plugins' && window.AtelierUsersPanel && typeof window.AtelierUsersPanel.renderExternalAppsSection === 'function') {
        const extHost = container.querySelector('#settingsExternalAppsHost');
        if (extHost) {
          window.AtelierUsersPanel.renderExternalAppsSection(extHost, this);
        }
      }

      this.bindAutostartEvents(container);
    }

    // -------------------------------------------------------------
    // TAB 1: SECURITY & GUEST PERMISSIONS MATRIX
    // -------------------------------------------------------------
    renderSecurityTab() {
      const currentUser = (window.sys && window.sys.shares && window.sys.shares.getCurrentUser()) || window.ATELIER_CURRENT_USER || null;
      const isLoggedIn = this.isAdmin || Boolean(currentUser);
      const connectedLabel = currentUser
        ? `${currentUser.display_name || currentUser.username} (@${currentUser.username} · ${currentUser.role})`
        : this.t('admin.status_connected');

      const authContent = isLoggedIn ? `
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
          <div>
            <div style="font-weight:700; font-size:0.95rem; margin-bottom:4px; color:#22c55e;">
              ${this.escapeHtml(connectedLabel)}
            </div>
            <div style="font-size:0.8rem; color:var(--text-muted);">
              ${this.escapeHtml(this.isAdmin ? this.t('admin.active_notice') : this.t('auth.user_active_notice'))}
            </div>
          </div>
          <button type="button" id="settingsAuthLogoutBtn" class="sysmon-action-btn" style="padding:6px 14px; font-size:0.85rem; background:rgba(239,68,68,0.2); color:#f87171; border:1px solid rgba(239,68,68,0.4);">
            🚪 ${this.t('admin.logout_btn')}
          </button>
        </div>
      ` : `
        <div>
          <div style="font-size:0.85rem; color:var(--text-muted); margin-bottom:12px;">
            ${this.t('auth.login_notice')}
          </div>
          <form id="settingsLoginForm" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <input type="text" id="settingsUserInput" class="admin-input" style="flex:0.85; min-width:160px;" placeholder="${this.escapeHtml(this.t('auth.username_optional_placeholder'))}" autocomplete="username" />
            <input type="password" id="settingsPassInput" class="admin-input" style="flex:1; min-width:180px;" placeholder="${this.escapeHtml(this.t('auth.password_placeholder'))}" required autofocus autocomplete="current-password" />
            <button type="submit" class="sysmon-action-btn" style="padding:8px 18px; background:var(--accent-primary, #6366f1); color:#fff; font-weight:600;">
              🔑 ${this.t('admin.login_btn')}
            </button>
          </form>
          <div id="settingsLoginError" style="display:none; color:#f87171; font-size:0.85rem; margin-top:8px;"></div>
        </div>
      `;

      const rolesMatrix = this.state.rolePermissions || {
        anonymous: this.state.permissions || {},
        guest: this.state.permissions || {},
        user: this.state.permissions || {}
      };

      const permsContent = `
        <p style="font-size:0.8rem; color:var(--text-muted); margin-bottom:12px;">
          ${this.escapeHtml(this.t('settings.perms_cascade_hint'))}
        </p>
        <div class="permissions-matrix-wrap" id="settingsPermsGrid" style="overflow-x:auto;">
          <table style="width:100%; border-collapse:collapse; font-size:0.83rem;">
            <thead>
              <tr style="border-bottom:1px solid var(--border-color);">
                <th style="text-align:left; padding:8px 6px; color:var(--text-muted); font-weight:600;">${this.escapeHtml(this.t('settings.perm_action_col'))}</th>
                ${MATRIX_ROLES.map(r => `<th style="text-align:center; padding:8px 6px; color:var(--text-main); font-weight:600; white-space:nowrap;">${this.escapeHtml(this.t(r.labelKey))}</th>`).join('')}
              </tr>
            </thead>
            <tbody>
              ${PERMISSION_KEYS.map(p => `
                <tr style="border-bottom:1px solid var(--border-color);">
                  <td style="padding:8px 6px; color:var(--text-main);">${this.escapeHtml(this.t(p.labelKey))}</td>
                  ${MATRIX_ROLES.map(r => {
        const checked = !!(rolesMatrix[r.id] && rolesMatrix[r.id][p.key]);
        return `
                      <td style="text-align:center; padding:8px 6px;">
                        <input type="checkbox" id="set_perm_${r.id}_${p.key}" data-perm-role="${r.id}" data-perm-key="${p.key}" ${checked ? 'checked' : ''} ${this.isAdmin ? '' : 'disabled'} style="width:16px; height:16px; cursor:${this.isAdmin ? 'pointer' : 'not-allowed'};" />
                      </td>
                    `;
      }).join('')}
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>

        <div style="display:flex; gap:10px; margin-top:14px; align-items:center;">
          <button type="button" id="settingsSavePermsBtn" class="sysmon-action-btn" style="flex:1; justify-content:center; padding:10px; background:var(--accent-primary, #6366f1); color:#fff;" ${this.isAdmin ? '' : 'disabled'}>
            💾 ${this.t('admin.perm_save_btn')}
          </button>
        </div>
        <div id="settingsPermsMsg" class="admin-success-msg" style="display:none; margin-top:10px;"></div>
      `;

      const changePassContent = this.isAdmin ? `
        <form id="settingsChangePassForm" style="display:flex; gap:10px; flex-wrap:wrap;">
          <input type="password" id="settingsNewPassInput" class="admin-input" style="flex:1; min-width:200px;" placeholder="${this.t('admin.new_password_placeholder')}" required minlength="4" />
          <button type="submit" class="sysmon-action-btn" style="padding:8px 16px; background:var(--accent-primary, #6366f1); color:#fff;">
            ${this.t('admin.save_new_password')}
          </button>
        </form>
        <div id="settingsPassMsg" style="margin-top:10px;"></div>
      ` : '';

      return `
        ${window.sys.ui.card({
        title: 'auth.account_session_title',
        icon: currentUser ? (this.isAdmin ? '🛡️' : '👤') : '🔐',
        content: authContent
      })}

        ${currentUser ? `<div id="settingsSelfProfileHost"></div>` : ''}

        ${(!currentUser || this.isAdmin) ? window.sys.ui.card({
        title: 'admin.perms_title',
        icon: '🛡️',
        content: permsContent
      }) : ''}

        ${this.isAdmin ? window.sys.ui.card({
        title: 'admin.change_password',
        icon: '🔑',
        content: changePassContent
      }) : ''}

        ${isLoggedIn ? `<div id="settingsActiveSessionsHost"></div>` : ''}

        ${currentUser ? `<div id="settingsAppPasswordsHost"></div>` : ''}

        ${currentUser ? `<div id="settingsAccountDangerHost"></div>` : ''}
      `;
    }

    async loginAdmin(container) {
      const userInput = container.querySelector('#settingsUserInput');
      const input = container.querySelector('#settingsPassInput');
      const errEl = container.querySelector('#settingsLoginError');
      if (!input || !input.value) return;
      const username = userInput ? userInput.value.trim() : '';

      try {
        const json = await this.api.post('login', { username, password: input.value });
        if (json.success) {
          const isAdmin = json.is_admin !== undefined ? Boolean(json.is_admin) : true;
          window.IS_ADMIN = isAdmin;
          window.ATELIER_CURRENT_USER = json.user || null;
          if (Array.isArray(json.mounted_volumes)) {
            window.ATELIER_MOUNTED_VOLUMES = json.mounted_volumes;
          }
          if (window.desktop) {
            window.desktop.state.isAdmin = isAdmin;
            if (json.csrf_token) {
              window.desktop.state.csrfToken = json.csrf_token;
              window.CSRF_TOKEN = json.csrf_token;
              window.ATELIER_CSRF_TOKEN = json.csrf_token;
            }
            const adminBtn = document.getElementById('adminBtn');
            if (adminBtn) adminBtn.classList.add('active');
          }
          if (window.sys && window.sys.shares && typeof window.sys.shares.refreshIdentity === 'function') {
            await window.sys.shares.refreshIdentity();
          }
          if (window.explorerApp && typeof window.explorerApp.loadDirectory === 'function') {
            window.explorerApp.loadDirectory(window.explorerApp.state?.currentPath);
          }
          if (window.EventBus) {
            window.EventBus.emit('fs:changed');
          }
          if (json.user && !isAdmin) {
            this.toast.success(this.t('auth.user_login_success', { name: json.user.display_name || json.user.username }));
          } else {
            this.toast.success(this.t('admin.login_success'));
          }
          this.render();
        } else {
          if (errEl) {
            errEl.textContent = '❌ ' + (json.error || this.t('admin.wrong_password'));
            errEl.style.display = 'block';
          }
        }
      } catch (err) {
        if (errEl) {
          errEl.textContent = '❌ ' + err.message;
          errEl.style.display = 'block';
        }
      }
    }

    async logoutAdmin() {
      try {
        await this.api.post('logout', {});
        window.IS_ADMIN = false;
        window.ATELIER_CURRENT_USER = null;
        window.ATELIER_MOUNTED_VOLUMES = [];
        window.ATELIER_USER_PREFERENCES = {};
        if (window.desktop) {
          window.desktop.state.isAdmin = false;
          const adminBtn = document.getElementById('adminBtn');
          if (adminBtn) adminBtn.classList.remove('active');
        }
        if (window.sys && window.sys.shares && typeof window.sys.shares.refreshIdentity === 'function') {
          await window.sys.shares.refreshIdentity();
        }
        if (window.explorerApp && typeof window.explorerApp.loadDirectory === 'function') {
          window.explorerApp.loadDirectory(window.explorerApp.state?.currentPath);
        }
        if (window.EventBus) {
          window.EventBus.emit('fs:changed');
        }
        this.toast.info(this.t('auth.logout_success'));
        this.render();
      } catch (e) { }
    }

    handleAuthAction() {
      if (this.isAdmin) {
        this.logoutAdmin();
      }
    }

    async savePermissions(container) {
      const roles = { anonymous: {}, guest: {}, user: {} };

      MATRIX_ROLES.forEach(r => {
        PERMISSION_KEYS.forEach(p => {
          const chk = container.querySelector(`#set_perm_${r.id}_${p.key}`);
          if (chk) roles[r.id][p.key] = chk.checked;
        });
      });

      try {
        const json = await this.api.post('save_permissions', { roles });

        const msgEl = container.querySelector('#settingsPermsMsg');
        if (json.success) {
          this.state.permissions = json.permissions || roles.anonymous;
          this.state.rolePermissions = json.roles || roles;
          if (msgEl) {
            msgEl.textContent = '✅ ' + this.t('admin.perm_save_success');
            msgEl.style.display = 'block';
            setTimeout(() => { msgEl.style.display = 'none'; }, 4000);
          }
          this.toast.success(this.t('admin.perm_save_success'));
        } else {
          alert(json.error || this.t('admin.perm_save_error'));
        }
      } catch (err) {
        alert(this.t('admin.perm_save_error') + ': ' + err.message);
      }
    }

    async changePassword(container) {
      const input = container.querySelector('#settingsNewPassInput');
      const msgEl = container.querySelector('#settingsPassMsg');
      if (!input || !input.value) return;

      try {
        const json = await this.api.post('change_password', { new_password: input.value });

        if (json.success) {
          input.value = '';
          if (msgEl) {
            msgEl.innerHTML = '<div class="admin-success-msg">✅ ' + this.escapeHtml(json.message || this.t('admin.password_changed_success')) + '</div>';
            setTimeout(() => { msgEl.innerHTML = ''; }, 4000);
          }
        } else {
          if (msgEl) {
            msgEl.innerHTML = '<div class="admin-error-msg">❌ ' + this.escapeHtml(json.error || this.t('admin.password_change_error')) + '</div>';
          }
        }
      } catch (err) {
        if (msgEl) {
          msgEl.innerHTML = `<div class="admin-error-msg">❌ ${this.escapeHtml(this.t('admin.password_change_error'))}: ${this.escapeHtml(err && err.message ? err.message : '')}</div>`;
        }
      }
    }

    // -------------------------------------------------------------
    // TAB 2: APPEARANCE & DESKTOP WALLPAPER & THEMES
    // -------------------------------------------------------------
    renderAppearanceTab() {
      const wallpapers = (window.sys && window.sys.theme) ? window.sys.theme.getWallpapers() : [];
      const themes = (window.sys && window.sys.theme) ? window.sys.theme.getThemes() : [];

      const wallpaperContent = `
        <div class="settings-card-title">${this.t('settings.wallpaper_presets')}</div>
        ${window.sys.ui.wallpaperGrid({ wallpapers, activeWallpaperId: this.state.activeWallpaper })}

        <div style="margin-top:1.25rem;">
          <label style="display:block; font-size:0.85rem; color:var(--text-muted); margin-bottom:0.4rem;">
            ${this.t('settings.wallpaper_custom_label')}
          </label>
          <div style="display:flex; gap:8px;">
            <input type="text" id="customWallpaperInput" class="admin-input" placeholder="${this.t('settings.wallpaper_custom_placeholder')}" style="flex:1;" />
            <button type="button" id="applyCustomWallpaperBtn" class="sysmon-action-btn" style="padding:6px 14px; background:var(--accent-primary, #6366f1); color:#fff;">
              ${this.t('settings.wallpaper_apply')}
            </button>
          </div>
        </div>
      `;

      const themeContent = `
        <p style="font-size:0.8rem; color:var(--text-muted); margin-bottom:12px;">
          ${this.t('settings.theme_desc')}
        </p>
        ${window.sys.ui.themeGrid({ themes, activeThemeId: this.state.activeTheme })}
      `;

      const windowStyles = (this.state.windowStyles && this.state.windowStyles.length > 0)
        ? this.state.windowStyles
        : ((window.WindowManager && typeof window.WindowManager.getWindowStyles === 'function')
          ? window.WindowManager.getWindowStyles()
          : (window.ATELIER_DISCOVERED_WM_STYLES || []));

      const windowStyleContent = `
        <p style="font-size:0.8rem; color:var(--text-muted); margin-bottom:12px;">
          ${this.t('settings.wm_style_desc')}
        </p>
        ${window.sys.ui.windowStyleGrid({ styles: windowStyles, activeStyleId: this.state.activeWmStyle })}
      `;

      const globalShortcuts = Array.isArray(this.state.globalDesktopShortcuts) ? this.state.globalDesktopShortcuts : [];
      const desktopTemplateCard = this.isAdmin ? window.sys.ui.card({
        title: 'settings.desktop_template_title',
        icon: '🖥️',
        content: `
          <p style="font-size:0.8rem; color:var(--text-muted); margin-bottom:12px;">
            ${this.escapeHtml(this.t('settings.desktop_template_desc'))}
          </p>
          <div style="display:flex; flex-direction:column; gap:6px; margin-bottom:12px;">
            ${globalShortcuts.length === 0
            ? `<div style="font-size:0.82rem; color:var(--text-muted);">${this.escapeHtml(this.t('settings.desktop_template_empty'))}</div>`
            : globalShortcuts.map(sc => `
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:6px 10px; border-radius:7px; border:1px solid var(--border-color); background:var(--bg-card); font-size:0.82rem;">
                  <span>${this.escapeHtml(sc.icon || '🗔')} <strong>${this.escapeHtml(sc.name || sc.defaultName || sc.appId || sc.id)}</strong> <span style="color:var(--text-muted); font-size:0.74rem;">(${this.escapeHtml(sc.type || 'app')})</span></span>
                  <button type="button" data-remove-global-sc="${this.escapeHtml(sc.id)}" style="padding:3px 8px; border-radius:5px; border:1px solid rgba(239,68,68,0.4); background:rgba(239,68,68,0.12); color:#ef4444; cursor:pointer; font-size:0.74rem;">🗑️</button>
                </div>
              `).join('')}
          </div>
          <button type="button" id="settingsPublishGlobalDesktopBtn" class="sysmon-action-btn" style="padding:7px 14px; background:var(--accent-primary, #6366f1); color:#fff; font-weight:600;">
            🌐 ${this.escapeHtml(this.t('settings.desktop_template_publish_btn'))}
          </button>
        `
      }) : '';

      return `
        ${window.sys.ui.card({
        title: 'settings.wallpaper_title',
        icon: '🖼️',
        content: wallpaperContent
      })}

        ${window.sys.ui.card({
        title: 'settings.theme_title',
        icon: '🎭',
        content: themeContent
      })}

        ${window.sys.ui.card({
        title: 'settings.wm_style_title',
        icon: '🪟',
        content: windowStyleContent
      })}

        ${desktopTemplateCard}
      `;
    }

    // -------------------------------------------------------------
    // TAB 3: SYSTEM & APP AUTOSTART CONFIGURATION
    // -------------------------------------------------------------
    async loadAutostartConfig() {
      try {
        const json = await this.api.get('get_autostart_settings');
        if (json && json.success && json.config) {
          this.state.autostartConfig = json.config;
          window.ATELIER_AUTOSTART_CONFIG = json.config;
        }
      } catch (e) { }
    }

    renderAutostartTab() {
      const discoveredApps = (window.sys && window.sys.appManager) ? window.sys.appManager.getAllApps(true) : [];

      const autostartCfg = this.state.autostartConfig || (window.ATELIER_AUTOSTART_CONFIG || { enabled: true, apps: [{ appId: 'explorer', state: 'normal', enabled: true }] });
      const masterEnabled = autostartCfg.enabled !== false;
      const appsList = autostartCfg.apps || [];

      const getAppCfg = (appId) => {
        const item = appsList.find(a => a.appId === appId);
        if (item) return item;
        if (appId === 'explorer') return { appId: 'explorer', state: 'normal', enabled: true };
        return { appId: appId, state: 'normal', enabled: false };
      };

      const sortedApps = [...discoveredApps].sort((a, b) => {
        const idxA = appsList.findIndex(item => item.appId === a.id);
        const idxB = appsList.findIndex(item => item.appId === b.id);
        if (idxA !== -1 && idxB !== -1) return idxA - idxB;
        if (idxA !== -1) return -1;
        if (idxB !== -1) return 1;
        return 0;
      });

      const masterContent = window.sys.ui.toggleRow({
        id: 'autostart_master_toggle',
        label: '🚀 ' + this.t('autostart.master_toggle'),
        desc: 'autostart.master_hint',
        checked: masterEnabled,
        disabled: !this.isAdmin,
        statusLabel: ''
      });

      const appsContent = `
        <div class="autostart-apps-table-container">
          ${sortedApps.map(app => {
        const cfg = getAppCfg(app.id);
        return `
              <div class="autostart-app-row" data-app-id="${this.escapeHtml(app.id)}" style="display:flex; align-items:center; justify-content:space-between; padding:12px 14px; border-bottom:1px solid var(--border-color, rgba(255,255,255,0.06)); gap:12px;">
                <div style="display:flex; align-items:center; gap:6px; flex-shrink:0;">
                  <button type="button" class="sysmon-action-btn autostart-move-up" data-app-id="${this.escapeHtml(app.id)}" title="${this.escapeHtml(this.t('autostart.move_up'))}" ${this.isAdmin ? '' : 'disabled'} style="padding:4px 8px; font-size:0.75rem;">▲</button>
                  <button type="button" class="sysmon-action-btn autostart-move-down" data-app-id="${this.escapeHtml(app.id)}" title="${this.escapeHtml(this.t('autostart.move_down'))}" ${this.isAdmin ? '' : 'disabled'} style="padding:4px 8px; font-size:0.75rem;">▼</button>
                </div>

                <div style="display:flex; align-items:center; gap:12px; flex:1; min-width:0;">
                  <span style="font-size:1.4rem; flex-shrink:0;">${(window.IconHelper && typeof window.IconHelper.renderAppIcon === 'function') ? window.IconHelper.renderAppIcon(app, app.icon || '🗔') : this.escapeHtml(app.icon || '🗔')}</span>
                  <div style="min-width:0;">
                    <div style="font-weight:600; color:var(--text-main); font-size:0.9rem;">${this.escapeHtml(app.name || app.id)}</div>
                    <div style="font-size:0.75rem; color:var(--text-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${this.escapeHtml(app.description || '')}</div>
                  </div>
                </div>

                <div style="display:flex; align-items:center; gap:12px; flex-shrink:0;">
                  <select class="sort-select autostart-state-select" data-app-id="${app.id}" ${cfg.enabled ? '' : 'disabled'} ${this.isAdmin ? '' : 'disabled'} style="font-size:0.8rem; padding:6px 10px;">
                    <option value="maximized" ${cfg.state === 'maximized' ? 'selected' : ''}>${this.t('autostart.state_maximized')}</option>
                    <option value="normal" ${(cfg.state === 'normal' || cfg.state === 'floating') ? 'selected' : ''}>${this.t('autostart.state_normal')}</option>
                    <option value="minimized" ${cfg.state === 'minimized' ? 'selected' : ''}>${this.t('autostart.state_minimized')}</option>
                  </select>

                  <label class="permission-toggle-row" style="margin:0; padding:0; border:none;">
                    <input type="checkbox" class="autostart-app-enable-toggle" data-app-id="${app.id}" ${cfg.enabled ? 'checked' : ''} ${this.isAdmin ? '' : 'disabled'} />
                  </label>
                </div>
              </div>
            `;
      }).join('')}
        </div>

        <div style="display:flex; gap:10px; margin-top:14px; align-items:center;">
          <button type="button" id="settingsSaveAutostartBtn" class="sysmon-action-btn" style="flex:1; justify-content:center; padding:10px; background:var(--accent-primary, #6366f1); color:#fff;" ${this.isAdmin ? '' : 'disabled'}>
            💾 ${this.t('autostart.save_btn')}
          </button>
        </div>
        <div id="settingsAutostartMsg" class="admin-success-msg" style="display:none; margin-top:10px;"></div>
      `;

      return `
        ${window.sys.ui.card({
        title: 'autostart.global_title',
        icon: '⚡',
        content: masterContent
      })}

        ${window.sys.ui.card({
        title: 'autostart.apps_title',
        icon: '🗔',
        content: appsContent
      })}
      `;
    }

    bindAutostartEvents(container) {
      const updateMoveButtonStates = () => {
        const rows = container.querySelectorAll('.autostart-app-row');
        rows.forEach((r, idx) => {
          const upBtn = r.querySelector('.autostart-move-up');
          const downBtn = r.querySelector('.autostart-move-down');
          if (upBtn) upBtn.disabled = !this.isAdmin || idx === 0;
          if (downBtn) downBtn.disabled = !this.isAdmin || idx === rows.length - 1;
        });
      };

      container.querySelectorAll('.autostart-move-up').forEach(btn => {
        btn.onclick = (e) => {
          if (!this.isAdmin) return;
          const row = e.target.closest('.autostart-app-row');
          if (row && row.previousElementSibling && row.previousElementSibling.classList.contains('autostart-app-row')) {
            row.parentNode.insertBefore(row, row.previousElementSibling);
            updateMoveButtonStates();
          }
        };
      });

      container.querySelectorAll('.autostart-move-down').forEach(btn => {
        btn.onclick = (e) => {
          if (!this.isAdmin) return;
          const row = e.target.closest('.autostart-app-row');
          if (row && row.nextElementSibling && row.nextElementSibling.classList.contains('autostart-app-row')) {
            row.parentNode.insertBefore(row.nextElementSibling, row);
            updateMoveButtonStates();
          }
        };
      });

      updateMoveButtonStates();

      container.querySelectorAll('.autostart-app-enable-toggle').forEach(chk => {
        chk.onchange = (e) => {
          const appId = e.target.dataset.appId;
          const sel = container.querySelector(`.autostart-state-select[data-app-id="${appId}"]`);
          if (sel) sel.disabled = !e.target.checked || !this.isAdmin;
        };
      });
    }

    async saveAutostartConfig(container) {
      if (!this.isAdmin) {
        alert(this.t('autostart.admin_only_desc'));
        return;
      }

      const msgEl = container.querySelector('#settingsAutostartMsg');
      const masterToggle = container.querySelector('#autostart_master_toggle');
      const isMasterEnabled = masterToggle ? masterToggle.checked : true;

      const appRows = container.querySelectorAll('.autostart-app-row');
      const apps = [];

      appRows.forEach(row => {
        const appId = row.dataset.appId;
        const chk = row.querySelector('.autostart-app-enable-toggle');
        const sel = row.querySelector('.autostart-state-select');
        if (appId) {
          apps.push({
            appId: appId,
            enabled: chk ? chk.checked : false,
            state: sel ? sel.value : 'normal'
          });
        }
      });

      const configData = { enabled: isMasterEnabled, apps };
      this.state.autostartConfig = configData;
      window.ATELIER_AUTOSTART_CONFIG = configData;

      try {
        const json = await this.api.post('save_autostart_settings', { autostart: configData, config: configData });

        if (json && json.success) {
          if (msgEl) {
            msgEl.textContent = '✅ ' + this.t('autostart.save_success');
            msgEl.style.display = 'block';
            setTimeout(() => { msgEl.style.display = 'none'; }, 3000);
          }
          this.toast.success(this.t('autostart.save_success'));
        } else {
          alert(json.error || this.t('autostart.save_error'));
        }
      } catch (err) {
        alert(this.t('autostart.save_error') + ': ' + err.message);
      }
    }

    // -------------------------------------------------------------
    // TAB 4: SYSTEM & ENVIRONMENT DIAGNOSTICS & UNIT TESTS
    // -------------------------------------------------------------
    renderSystemTab() {
      const diag = this.state.systemInfo || {};
      const currentLocale = (window.desktop && window.desktop.state && window.desktop.state.currentLocale) || 'fr';

      const userAgent = navigator.userAgent || '';
      let browserName = 'Browser';
      if (userAgent.includes('Firefox')) browserName = 'Firefox';
      else if (userAgent.includes('Edg/')) browserName = 'Edge';
      else if (userAgent.includes('Chrome')) browserName = 'Chrome / Chromium';
      else if (userAgent.includes('Safari')) browserName = 'Safari';

      let osName = 'OS';
      if (userAgent.includes('Win')) osName = 'Windows';
      else if (userAgent.includes('Mac')) osName = 'macOS';
      else if (userAgent.includes('Linux')) osName = 'Linux';
      else if (userAgent.includes('Android')) osName = 'Android';
      else if (userAgent.includes('iPhone') || userAgent.includes('iPad')) osName = 'iOS';

      const screenRes = `${window.screen.width} × ${window.screen.height} (${window.devicePixelRatio || 1}x)`;

      const langContent = window.sys.ui.settingRow({
        label: 'nav.switch_lang',
        desc: 'settings.lang_selector_desc',
        controlHtml: window.sys.ui.languageSelect({ currentLocale })
      });

      const serverDiagGrid = window.sys.ui.infoGrid([
        { label: 'Version PHP', value: diag.php_version || 'PHP 8+' },
        { label: 'Serveur Web', value: diag.server_software ? diag.server_software.split(' ')[0] : 'Web Server' },
        { label: 'Extension GD', value: diag.gd_available !== false ? '✅ Active' : '❌ Missing' },
        { label: 'Extension EXIF', value: diag.exif_available !== false ? '✅ Active' : '❌ Missing' },
        { label: 'ZipArchive', value: diag.zip_available !== false ? '✅ Active' : '❌ Missing' },
        { label: 'FFmpeg CLI', value: diag.ffmpeg_available ? ('✅ ' + this.t('settings.status_detected')) : ('⚠️ ' + this.t('settings.status_optional')) }
      ]);

      const clientDiagGrid = window.sys.ui.infoGrid([
        { label: 'settings.browser_name', value: browserName },
        { label: 'settings.browser_os', value: osName },
        { label: 'settings.browser_resolution', value: screenRes },
        { label: 'Moteur WebGL', value: window.WebGLRenderingContext ? ('✅ ' + this.t('settings.webgl_accelerated')) : ('⚠️ ' + this.t('settings.webgl_software')) }
      ]);

      const testsContent = `
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:12px;">
          <div>
            <div style="font-weight:600; font-size:0.9rem;">${this.t('settings.tests_title')}</div>
            <div style="font-size:0.75rem; color:var(--text-muted);">${this.t('settings.tests_desc')}</div>
          </div>
          <button type="button" id="settingsRunTestsBtn" class="sysmon-action-btn" style="padding:6px 14px; background:var(--accent-primary, #6366f1); color:#fff;">
            ${this.state.isTesting ? '⏳ ' + this.t('settings.tests_running') : '🧪 ' + this.t('settings.tests_run_btn')}
          </button>
        </div>
        <div id="settingsTestReportContainer" class="test-runner-container" style="${this.state.testResults ? 'display:block;' : 'display:none;'}">
          ${this.renderTestReportHTML(this.state.testResults)}
        </div>
      `;

      return `
        ${window.sys.ui.card({
        title: 'settings.lang_selector_title',
        icon: '🌐',
        content: langContent
      })}

        ${window.sys.ui.card({
        title: 'settings.system_diagnostics',
        icon: '📊',
        content: serverDiagGrid
      })}

        ${window.sys.ui.card({
        title: 'settings.browser_info_title',
        icon: '💻',
        content: clientDiagGrid
      })}

        ${window.sys.ui.card({
        title: 'settings.tests_title',
        icon: '🧪',
        content: testsContent
      })}

        <div id="settingsJobsBackupsHost" style="display:flex;flex-direction:column;gap:14px;margin-top:14px;"></div>
      `;
    }

    async runUnitTests(container) {
      this.state.isTesting = true;
      const runBtn = container.querySelector('#settingsRunTestsBtn');
      const reportContainer = container.querySelector('#settingsTestReportContainer');

      if (runBtn) {
        runBtn.disabled = true;
        runBtn.textContent = '⏳ ' + this.t('settings.tests_running');
      }

      if (reportContainer) {
        reportContainer.style.display = 'block';
        reportContainer.innerHTML = `<div style="padding:1rem; text-align:center; color:var(--text-muted);">⏳ ${this.t('settings.tests_running')}</div>`;
      }

      try {
        const json = await this.api.get('run_unit_tests');

        this.state.testResults = json;

        if (reportContainer) {
          reportContainer.innerHTML = this.renderTestReportHTML(json);
        }
      } catch (err) {
        if (reportContainer) {
          reportContainer.innerHTML = `<div class="admin-error-msg">❌ ${this.escapeHtml(this.t('settings.tests_error'))}: ${this.escapeHtml(err && err.message ? err.message : '')}</div>`;
        }
      } finally {
        this.state.isTesting = false;
        if (runBtn) {
          runBtn.disabled = false;
          runBtn.textContent = '🧪 ' + this.t('settings.tests_run_btn');
        }
      }
    }

    renderTestReportHTML(data) {
      if (!data || !data.summary) return '';

      const s = data.summary;
      const suites = data.suites || [];

      return `
        <div class="test-summary-header">
          <div style="display:flex; align-items:center; gap:10px;">
            <span style="font-size:1.4rem;">${s.all_passed ? '🎉' : '⚠️'}</span>
            <div>
              <div style="font-weight:700; font-size:0.95rem; color:${s.all_passed ? '#22c55e' : '#ef4444'};">
                ${s.all_passed ? this.t('settings.tests_all_passed') : this.t('settings.tests_failed_count', { count: s.failed })}
              </div>
              <div style="font-size:0.8rem; color:var(--text-muted);">${this.t('settings.tests_summary')} • ${s.total} tests</div>
            </div>
          </div>
          <div class="test-summary-stats">
            <span class="test-stat-badge test-stat-pass">✅ ${s.passed} ${this.t('settings.tests_passed_short')}</span>
            ${s.failed > 0 ? `<span class="test-stat-badge test-stat-fail">❌ ${this.t('settings.tests_failed_count', { count: s.failed })}</span>` : ''}
            <span class="test-stat-badge test-stat-time">⚡ ${s.duration_ms} ms</span>
          </div>
        </div>

        ${suites.map(suite => `
          <details class="test-suite-accordion" open>
            <summary>
              <span>${suite.name} (${suite.passed}/${suite.total})</span>
              <span class="test-stat-badge ${suite.failed === 0 ? 'test-stat-pass' : 'test-stat-fail'}" style="font-size:0.75rem;">
                ${suite.failed === 0 ? '100%' : this.t('settings.tests_failed_short', { count: suite.failed })}
              </span>
            </summary>
            <div class="test-suite-body">
              ${(suite.tests || []).map(t => `
                <div class="test-case-row ${t.status === 'PASS' ? 'pass' : 'fail'}">
                  <span>${t.status === 'PASS' ? '✅' : '❌'} ${t.name}</span>
                  ${t.details ? `<span style="font-size:0.75rem; color:#ef4444;">${t.details}</span>` : ''}
                </div>
              `).join('')}
            </div>
          </details>
        `).join('')}
      `;
    }

    // -------------------------------------------------------------
    // TAB 5: PRIVACY & EMBEDDED COOKIES MANAGER
    // -------------------------------------------------------------
    renderPrivacyTab() {
      let cookieConsent = { necessary: true, preferences: true, cdn: true };
      try {
        const stored = localStorage.getItem('atelier_cookie_consent');
        if (stored) cookieConsent = { ...cookieConsent, ...JSON.parse(stored) };
      } catch (e) { }

      const cookieOpts = [
        { id: 'setCookieOptNecessary', titleKey: 'cookie.opt_necessary_title', descKey: 'cookie.opt_necessary_desc', badgeKey: 'cookie.opt_necessary_badge', badgeClass: 'cookie-badge-req', checked: true, disabled: true },
        { id: 'setCookieOptPreferences', titleKey: 'cookie.opt_pref_title', descKey: 'cookie.opt_pref_desc', badgeKey: 'cookie.opt_pref_badge', badgeClass: 'cookie-badge-opt', checked: !!cookieConsent.preferences, disabled: false },
        { id: 'setCookieOptCdn', titleKey: 'cookie.opt_cdn_title', descKey: 'cookie.opt_cdn_desc', badgeKey: 'cookie.opt_cdn_badge', badgeClass: 'cookie-badge-opt', checked: !!cookieConsent.cdn, disabled: false }
      ];

      const privacyContent = `
        <div class="cookie-options-embedded-list">
          ${cookieOpts.map(opt => window.sys.ui.toggleRow({
        id: opt.id,
        label: `${this.t(opt.titleKey)} <span class="cookie-option-badge ${opt.badgeClass}">${this.t(opt.badgeKey)}</span>`,
        desc: opt.descKey,
        checked: opt.checked,
        disabled: opt.disabled,
        allowHtml: true,
        statusLabel: ''
      })).join('')}
        </div>

        <div style="display:flex; gap:10px; margin-top:14px;">
          <button type="button" id="setCookieSaveBtn" class="sysmon-action-btn" style="flex:1; justify-content:center; padding:10px; background:var(--accent-primary, #6366f1); color:#fff;">
            💾 ${this.t('cookie.save_preferences')}
          </button>
        </div>
        <div id="setCookieSuccessMsg" class="admin-success-msg" style="display:none; margin-top:10px;"></div>
      `;

      const resetContent = window.sys.ui.settingRow({
        label: 'settings.reset_cache_title',
        desc: 'settings.reset_cache_desc',
        controlHtml: `
          <button type="button" id="settingsResetStorageBtn" class="sysmon-action-btn kill" style="padding:6px 14px;">
            🗑️ ${this.t('settings.reset_cache_btn')}
          </button>
        `
      });

      return `
        <div id="cookieConsentBanner" style="display:none;"></div>
        ${window.sys.ui.card({
        title: 'cookie.modal_title',
        icon: '🛡️',
        content: privacyContent
      })}

        ${window.sys.ui.card({
        title: 'settings.reset_defaults',
        icon: '🗑️',
        content: resetContent
      })}
      `;
    }

    saveCookiePreferences(container) {
      const pref = container.querySelector('#setCookieOptPreferences');
      const cdn = container.querySelector('#setCookieOptCdn');
      const payload = {
        necessary: true,
        preferences: pref ? pref.checked : true,
        cdn: cdn ? cdn.checked : true,
        timestamp: Date.now()
      };
      localStorage.setItem('atelier_cookie_consent', JSON.stringify(payload));

      const banner = document.getElementById('cookieConsentBanner');
      if (banner) banner.style.display = 'none';

      const msgEl = container.querySelector('#setCookieSuccessMsg');
      if (msgEl) {
        msgEl.textContent = '✅ ' + this.t('settings.cookie_saved');
        msgEl.style.display = 'block';
        setTimeout(() => { msgEl.style.display = 'none'; }, 4000);
      }
      if (window.sys && window.sys.ui && window.sys.ui.toast) {
        window.sys.ui.toast.success(this.t('settings.cookie_saved'));
      }
    }

    resetLocalStorage() {
      if (confirm(this.t('settings.privacy_reset_prompt'))) {
        if (window.sys && window.sys.storage && typeof window.sys.storage.clearUserScope === 'function') {
          window.sys.storage.clearUserScope();
        } else {
          localStorage.removeItem('atelier_desktop_wallpaper');
          localStorage.removeItem('atelier_active_theme');
          localStorage.removeItem('atelier_favorites');
          localStorage.removeItem('atelier_view_mode');
          localStorage.removeItem('atelier_cookie_consent');
        }
        window.location.reload();
      }
    }

    // -------------------------------------------------------------
    // TAB 6: PLUGINS & APPLICATION MODULES (Extensible)
    // -------------------------------------------------------------
    renderPluginsTab() {
      const apps = (window.sys && window.sys.appManager) ? window.sys.appManager.getAllApps(true) : [];

      const appsContent = `
        <div class="settings-apps-list">
          ${apps.map(app => {
        const controlsHtml = `
              <div style="display:flex; align-items:center; gap:14px;">
                <label class="permission-toggle-row" style="margin:0; padding:0; border:none; display:flex; align-items:center; gap:6px;">
                  <span style="font-size:0.8rem; color:${app.enabled ? 'var(--accent-primary, #6366f1)' : 'var(--text-muted)'}; font-weight:600;">
                    ${app.enabled ? this.t('settings.app_enabled') : this.t('settings.app_disabled')}
                  </span>
                  <input type="checkbox" class="app-enable-toggle" data-app-id="${app.id}" ${app.enabled ? 'checked' : ''} ${this.isAdmin ? '' : 'disabled'} />
                </label>
                <button type="button" class="sysmon-action-btn" data-launch-app="${app.id}" ${app.enabled ? '' : 'disabled'} style="padding:6px 14px;">
                  ▶ ${this.t('settings.launch_app')}
                </button>
              </div>
            `;

        return window.sys.ui.settingRow({
          icon: app.icon || '🗔',
          label: app.name,
          subLabel: `(${app.id})`,
          desc: app.description || this.t('settings.extensible_desc'),
          controlHtml: controlsHtml
        });
      }).join('')}
        </div>
      `;

      return `<div id="settingsExternalAppsHost" style="display:flex;flex-direction:column;gap:14px;margin-bottom:16px;"></div>` + window.sys.ui.card({
        title: 'settings.tab_plugins',
        icon: '🧩',
        content: appsContent
      });
    }

    // -------------------------------------------------------------
    // ACTIONS & DATA HELPERS
    // -------------------------------------------------------------
    async loadPermissions() {
      try {
        const json = await this.api.get('get_permissions');
        if (json.success && json.permissions) {
          this.state.permissions = json.permissions;
          this.state.rolePermissions = json.roles || {
            anonymous: json.permissions,
            guest: json.permissions,
            user: json.permissions
          };
          if (this.currentTab === 'security') this.render();
        }
      } catch (err) {
        console.error('[SettingsApp] Error loading permissions:', err);
      }
    }

    async loadGlobalDesktopTemplate() {
      try {
        const json = await this.api.get('get_desktop_shortcuts', { scope: 'global' });
        if (json && json.success && Array.isArray(json.shortcuts)) {
          this.state.globalDesktopShortcuts = json.shortcuts;
          if (this.currentTab === 'appearance') this.render();
        }
      } catch (e) { }
    }

    async publishCurrentDesktopAsGlobal() {
      if (!this.isAdmin) return;
      const currentShortcuts = (window.ATELIER_DESKTOP_CONFIG && Array.isArray(window.ATELIER_DESKTOP_CONFIG.shortcuts))
        ? window.ATELIER_DESKTOP_CONFIG.shortcuts
        : [];
      const res = await this.api.post('save_desktop_shortcuts', { scope: 'global', shortcuts: currentShortcuts });
      if (res && res.success) {
        this.state.globalDesktopShortcuts = res.shortcuts || currentShortcuts;
        this.toast.success(this.t('settings.desktop_template_saved_toast'));
        if (this.currentTab === 'appearance') this.render();
      }
    }

    async removeGlobalDesktopShortcut(shortcutId) {
      if (!this.isAdmin || !shortcutId) return;
      const next = (this.state.globalDesktopShortcuts || []).filter(s => s.id !== shortcutId);
      const res = await this.api.post('save_desktop_shortcuts', { scope: 'global', shortcuts: next });
      if (res && res.success) {
        this.state.globalDesktopShortcuts = res.shortcuts || next;
        this.toast.success(this.t('settings.desktop_template_saved_toast'));
        if (this.currentTab === 'appearance') this.render();
      }
    }

    async loadSystemInfo() {
      try {
        const json = await this.api.get('get_system_info');
        if (json.success && json.system_info) {
          this.state.systemInfo = json.system_info;
          if (this.currentTab === 'system') this.render();
        }
      } catch (err) {
        console.error('[SettingsApp] Error loading system info:', err);
      }
    }

    async loadDisabledApps() {
      try {
        const json = await this.api.get('get_disabled_apps');
        if (json && json.success && Array.isArray(json.disabled_apps)) {
          window.ATELIER_DISABLED_APPS = json.disabled_apps;
          try {
            localStorage.setItem('atelier_disabled_apps', JSON.stringify(json.disabled_apps));
          } catch (e) { }
          if (this.currentTab === 'plugins') this.render();
        }
      } catch (err) {
        console.error('[SettingsApp] Error loading disabled apps:', err);
      }
    }

    setWallpaper(wallpaperId, persist = true) {
      const wallpapers = (window.sys && window.sys.theme) ? window.sys.theme.getWallpapers() : [];
      const preset = wallpapers.find(w => w.id === wallpaperId);
      if (!preset) return;

      this.state.activeWallpaper = wallpaperId;
      if (persist) {
        this._setUserPref('wallpaper', wallpaperId, 'atelier_desktop_wallpaper');
      }

      const surface = document.getElementById('desktopSurface') || document.getElementById('webosDesktop');
      if (surface) {
        surface.style.background = preset.style;
        surface.style.backgroundImage = preset.style;
      }

      if (window.EventBus) {
        window.EventBus.emit('wallpaper:changed', { wallpaperId, style: preset.style });
      }
    }

    setCustomWallpaper(customStyle, persist = true) {
      this.state.activeWallpaper = 'custom';
      if (persist) {
        this._setUserPref('wallpaper', `custom:${customStyle}`, 'atelier_desktop_wallpaper');
      }

      const surface = document.getElementById('desktopSurface') || document.getElementById('webosDesktop');
      if (surface) {
        if (customStyle.startsWith('http://') || customStyle.startsWith('https://') || customStyle.includes('/')) {
          surface.style.background = `url("${customStyle}") center center / cover no-repeat fixed`;
        } else {
          surface.style.background = customStyle;
        }
      }

      if (window.EventBus) {
        window.EventBus.emit('wallpaper:changed', { wallpaperId: 'custom', style: customStyle });
      }
    }

    applySavedWallpaper(persist = false) {
      const saved = this._getUserPref('wallpaper', 'nebula', 'atelier_desktop_wallpaper') || 'nebula';
      if (saved.startsWith('custom:')) {
        const custom = saved.replace('custom:', '');
        this.setCustomWallpaper(custom, persist);
      } else {
        this.setWallpaper(saved, persist);
      }
    }

    setTheme(themeId, silent = false, persist = true) {
      const theme = (window.sys && window.sys.theme) ? window.sys.theme.getTheme(themeId) : null;
      if (!theme) return;

      this.state.activeTheme = themeId;
      if (persist) {
        this._setUserPref('theme', themeId, 'atelier_active_theme');
        document.cookie = `atelier_theme=${encodeURIComponent(themeId)};path=/;max-age=31536000;SameSite=Lax`;
      }

      document.documentElement.setAttribute('data-theme', themeId);
      document.body.setAttribute('data-theme', themeId);
      document.querySelectorAll('.webos-window').forEach(win => win.setAttribute('data-theme', themeId));

      const rootStyle = document.documentElement.style;
      rootStyle.setProperty('--bg-main', theme.bg_main);
      rootStyle.setProperty('--window-bg', theme.window_bg || theme.bg_main);
      rootStyle.setProperty('--header-bg', theme.header_bg || theme.card_bg);
      rootStyle.setProperty('--menu-bar-bg', theme.menu_bar_bg || theme.bg_main);
      rootStyle.setProperty('--sidebar-bg', theme.sidebar_bg || 'rgba(0,0,0,0.25)');
      rootStyle.setProperty('--polaroid-bg', theme.polaroid_bg);
      rootStyle.setProperty('--polaroid-text', theme.polaroid_text);
      rootStyle.setProperty('--polaroid-sub', theme.polaroid_sub);
      rootStyle.setProperty('--accent-primary', theme.accent);
      rootStyle.setProperty('--accent', theme.accent);
      rootStyle.setProperty('--bg-card', theme.card_bg);
      rootStyle.setProperty('--card-bg', theme.card_bg);
      rootStyle.setProperty('--border-color', theme.border_color || 'rgba(255,255,255,0.08)');
      rootStyle.setProperty('--border-color-hover', theme.border_color_hover || 'rgba(99,102,241,0.4)');
      rootStyle.setProperty('--text-main', theme.text_main);
      rootStyle.setProperty('--text-muted', theme.text_muted);

      const dynamicStyle = document.getElementById('dynamic-theme-vars');
      if (dynamicStyle) {
        dynamicStyle.textContent = `
          :root, :root[data-theme="${themeId}"], body[data-theme="${themeId}"] {
            --bg-main: ${theme.bg_main};
            --window-bg: ${theme.window_bg || theme.bg_main};
            --header-bg: ${theme.header_bg || theme.card_bg};
            --menu-bar-bg: ${theme.menu_bar_bg || theme.bg_main};
            --sidebar-bg: ${theme.sidebar_bg || 'rgba(0,0,0,0.25)'};
            --polaroid-bg: ${theme.polaroid_bg};
            --polaroid-text: ${theme.polaroid_text};
            --polaroid-sub: ${theme.polaroid_sub};
            --accent-primary: ${theme.accent};
            --accent: ${theme.accent};
            --bg-card: ${theme.card_bg};
            --card-bg: ${theme.card_bg};
            --border-color: ${theme.border_color || 'rgba(255,255,255,0.08)'};
            --border-color-hover: ${theme.border_color_hover || 'rgba(99,102,241,0.4)'};
            --text-main: ${theme.text_main};
            --text-muted: ${theme.text_muted};
          }
        `;
      }

      if (!silent) {
        this.toast.info(this.t('settings.theme_applied', { name: theme.name }));
      }

      if (window.EventBus) {
        window.EventBus.emit('theme:changed', { themeId });
      }
    }

    applySavedTheme(silent = true) {
      const saved = this._getUserPref('theme', 'light-minimal', 'atelier_active_theme') || 'light-minimal';
      this.setTheme(saved, silent, false);
    }

    setWindowStyle(styleId, silent = false, persist = true) {
      this.state.activeWmStyle = styleId;
      if (window.WindowManager && typeof window.WindowManager.setWindowStyle === 'function') {
        window.WindowManager.setWindowStyle(styleId, persist);
      } else {
        if (persist) this._setUserPref('window_style', styleId, 'atelier_window_style');
        document.documentElement.setAttribute('data-wm-style', styleId);
      }
      if (!silent) {
        this.toast.info(this.t('settings.wm_style_applied'));
      }
      if (this.window) this.render();
    }

    applySavedWindowStyle(silent = true) {
      const saved = this._getUserPref('window_style', 'macos', 'atelier_window_style') || 'macos';
      this.setWindowStyle(saved, silent, false);
    }

    async loadWindowStyles() {
      if (window.ATELIER_DISCOVERED_WM_STYLES && window.ATELIER_DISCOVERED_WM_STYLES.length > 0) {
        this.state.windowStyles = window.ATELIER_DISCOVERED_WM_STYLES;
      }
      try {
        const json = await this.api.get('get_wm_styles');
        if (json && json.success && Array.isArray(json.styles) && json.styles.length > 0) {
          this.state.windowStyles = json.styles;
          window.ATELIER_DISCOVERED_WM_STYLES = json.styles;
          if (window.WindowManager) window.WindowManager.stylesCache = json.styles;
          this.render();
        }
      } catch (e) { }
    }
  }

  // Instantiate & export
  window.SettingsApp = new SettingsApp();
})(window);
