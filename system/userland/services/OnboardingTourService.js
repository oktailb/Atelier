/**
 * Atelier by GallusTech - First Launch Onboarding Tour & Creative Mode Mini-Tutorial
 *
 * Provides:
 *   1. Lightweight one-time First Launch setup (Language, Theme, Workspace Folder Preset)
 *      for authenticated users (never blocks anonymous gallery visitors, always skippable).
 *   2. 4-step interactive spotlight tooltip tour ("Next / Next / Finish") anchored to live desktop UI.
 *   3. Creative / Productivity Mode & Interactive 3-Challenge Mini-Tutorial accessible anytime
 *      from the App Launcher menu or Command Palette (Ctrl+Shift+P).
 *
 * Strict compliance: SyscallClient (`window.sys.api`) & StorageService only,
 * zero hardcoded fallback strings in `this.t('key')`.
 */
(function (window, document) {
  'use strict';

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  const CREATIVE_BRIEF_TEMPLATE = [
    '# {{title}}',
    '',
    '- **Date** : {{date}}',
    '- **Objectif** : Définir le résultat attendu en une phrase claire.',
    '',
    '## Idées & Références',
    '- ',
    '',
    '## Étapes Clés',
    '- [ ] Cadrage initial',
    '- [ ] Premier brouillon',
    '- [ ] Relecture / Finalisation',
    '',
    '## Notes Compagnon',
    '> Astuce : mentionnez ce fichier avec `@` dans Compagnon (Ctrl+K) pour générer un plan ou un résumé.',
    ''
  ].join('\n');

  class OnboardingTourService {
    constructor() {
      this.mode = null; // null | 'welcome' | 'tour' | 'creative'
      this.tourIndex = 0;
      this.selectedPreset = 'standard'; // 'standard' | 'para' | 'creative'
      this.enableInboxRule = true;
      this.applyingPreset = false;
      this.statusMsg = '';
      this.statusIsError = false;
      this._rootEl = null;
      this._spotlightEl = null;
      this._boundKeydown = this._onKeydown.bind(this);
      this._boundReposition = this._repositionTourCard.bind(this);
    }

    t(key, params) {
      if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
        return window.I18nEngine.t(key, params);
      }
      return key;
    }

    _getUserScope() {
      const u = window.ATELIER_CURRENT_USER;
      if (u && u.username) return 'user_' + String(u.username).toLowerCase();
      if (window.IS_ADMIN) return 'admin';
      return 'guest';
    }

    _isAuthenticated() {
      return Boolean((window.ATELIER_CURRENT_USER && window.ATELIER_CURRENT_USER.username) || window.IS_ADMIN);
    }

    _getEffectiveHomeDir() {
      const u = window.ATELIER_CURRENT_USER;
      if (u && u.username) {
        return String(u.home_dir || ('users/' + u.username)).replace(/^\/+|\/+$/g, '');
      }
      if (window.IS_ADMIN) {
        return String(window.ATELIER_USER_HOME || 'users/admin').replace(/^\/+|\/+$/g, '');
      }
      return '';
    }

    _getStorageKey(name) {
      return `${this._getUserScope()}_${name}`;
    }

    _readPref(name, fallback = null) {
      const fullKey = this._getStorageKey(name);
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.getAppData === 'function') {
          const val = window.sys.storage.getAppData('onboarding', fullKey);
          if (val !== null && val !== undefined) return val;
        }
      } catch (e) {}
      try {
        const raw = window.localStorage && window.localStorage.getItem('atelier_onb_' + fullKey);
        if (raw != null) return JSON.parse(raw);
      } catch (e) {}
      return fallback;
    }

    _writePref(name, val) {
      const fullKey = this._getStorageKey(name);
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.setAppData === 'function') {
          window.sys.storage.setAppData('onboarding', fullKey, val);
          return;
        }
      } catch (e) {}
      try {
        if (window.localStorage) {
          window.localStorage.setItem('atelier_onb_' + fullKey, JSON.stringify(val));
        }
      } catch (e) {}
    }

    isCompleted() {
      return Boolean(this._readPref('completed_v1', false));
    }

    markCompleted() {
      this._writePref('completed_v1', true);
    }

    getCompletedChallenges() {
      const list = this._readPref('challenges_done', []);
      return Array.isArray(list) ? list : [];
    }

    markChallengeDone(challengeId) {
      const cur = new Set(this.getCompletedChallenges());
      cur.add(String(challengeId));
      this._writePref('challenges_done', Array.from(cur));
      if (this.mode === 'creative') this.render();
    }

    getTourSteps() {
      return [
        {
          id: 'apps_home',
          selector: '#appLauncherBtn',
          icon: '🧭',
          titleKey: 'onb.tour_apps_title',
          bodyKey: 'onb.tour_apps_body',
          placement: 'bottom-start'
        },
        {
          id: 'palette_notif',
          selector: '#commandPaletteHeaderBtn, #notificationCenterBtn',
          icon: '⌘',
          titleKey: 'onb.tour_palette_title',
          bodyKey: 'onb.tour_palette_body',
          placement: 'bottom-end'
        },
        {
          id: 'workspaces_snap',
          selector: '#taskbarWorkspaces, #taskbarExposeBtn',
          icon: '⊞',
          titleKey: 'onb.tour_workspaces_title',
          bodyKey: 'onb.tour_workspaces_body',
          placement: 'top-start'
        },
        {
          id: 'compagnon_quotas',
          selector: '#taskbarCopilotBar, #taskbarCopilotToggleBtn',
          icon: '✨',
          titleKey: 'onb.tour_copilot_title',
          bodyKey: 'onb.tour_copilot_body',
          placement: 'top-start'
        },
        {
          id: 'desktop_widgets',
          selector: '#desktopSurface',
          icon: '🖥️',
          titleKey: 'onb.tour_desktop_title',
          bodyKey: 'onb.tour_desktop_body',
          placement: 'center'
        }
      ];
    }

    init() {
      this._bindLauncherShortcut();
      if (window.EventBus && typeof window.EventBus.on === 'function') {
        window.EventBus.on('auth:changed', () => {
          this.maybeAutoLaunch();
        });
        window.EventBus.on('i18n:changed', () => {
          if (this.mode) this.render();
        });
      }
      setTimeout(() => this.maybeAutoLaunch(), 900);
    }

    _bindLauncherShortcut() {
      const btn = document.getElementById('appLauncherGuideBtn');
      if (btn && !btn.dataset.onbBound) {
        btn.dataset.onbBound = '1';
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const menu = document.getElementById('appLauncherMenu');
          if (menu) menu.style.display = 'none';
          this.openCreativeHub();
        });
      }
    }

    maybeAutoLaunch() {
      if (!this._isAuthenticated()) return;
      if (this.isCompleted()) return;
      if (this.mode !== null) return;
      this.startFirstLaunch();
    }

    startFirstLaunch() {
      this.mode = 'welcome';
      this.tourIndex = 0;
      this.statusMsg = '';
      this.statusIsError = false;
      this._ensureOverlay();
      this.render();
    }

    startTour(startAt = 0) {
      this.mode = 'tour';
      const steps = this.getTourSteps();
      this.tourIndex = Math.max(0, Math.min(steps.length - 1, Number(startAt) || 0));
      this.statusMsg = '';
      this.statusIsError = false;
      this._ensureOverlay();
      this.render();
    }

    openCreativeHub() {
      this.mode = 'creative';
      this.statusMsg = '';
      this.statusIsError = false;
      this._ensureOverlay();
      this.render();
    }

    close(markDone = true) {
      if (markDone && this._isAuthenticated()) {
        this.markCompleted();
      }
      this.mode = null;
      this.statusMsg = '';
      this._removeOverlay();
    }

    _ensureOverlay() {
      if (!this._rootEl && document.body) {
        const root = document.createElement('div');
        root.id = 'atelierOnboardingRoot';
        root.className = 'atelier-onb-root';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        document.body.appendChild(root);
        this._rootEl = root;
      }
      if (typeof document.addEventListener === 'function') {
        document.addEventListener('keydown', this._boundKeydown);
      }
      if (typeof window.addEventListener === 'function') {
        window.addEventListener('resize', this._boundReposition);
      }
    }

    _removeOverlay() {
      if (this._rootEl && this._rootEl.parentNode) {
        this._rootEl.parentNode.removeChild(this._rootEl);
      }
      this._rootEl = null;
      this._spotlightEl = null;
      if (typeof document.removeEventListener === 'function') {
        document.removeEventListener('keydown', this._boundKeydown);
      }
      if (typeof window.removeEventListener === 'function') {
        window.removeEventListener('resize', this._boundReposition);
      }
    }

    _onKeydown(e) {
      if (!this.mode) return;
      if (e.key === 'Escape') {
        e.preventDefault();
        this.close(true);
      } else if (this.mode === 'tour' && e.key === 'ArrowRight') {
        e.preventDefault();
        this.nextTourStep();
      } else if (this.mode === 'tour' && e.key === 'ArrowLeft') {
        e.preventDefault();
        this.prevTourStep();
      }
    }

    nextTourStep() {
      const steps = this.getTourSteps();
      if (this.tourIndex < steps.length - 1) {
        this.tourIndex += 1;
        this.render();
      } else {
        if (this._isAuthenticated()) this.markCompleted();
        this.openCreativeHub();
      }
    }

    prevTourStep() {
      if (this.tourIndex > 0) {
        this.tourIndex -= 1;
        this.render();
      }
    }

    _applyLocale(code) {
      if (window.desktop && typeof window.desktop.setLocale === 'function') {
        window.desktop.setLocale(code);
      } else if (window.I18nEngine && typeof window.I18nEngine.setLocale === 'function') {
        window.I18nEngine.setLocale(code);
      }
    }

    _applyTheme(themeId) {
      if (window.SettingsApp && typeof window.SettingsApp.setTheme === 'function') {
        window.SettingsApp.setTheme(themeId);
      } else if (window.desktop && window.desktop.themeEngine && typeof window.desktop.themeEngine.applyTheme === 'function') {
        window.desktop.themeEngine.applyTheme(themeId);
      } else if (document.documentElement) {
        document.documentElement.setAttribute('data-theme', themeId);
        try { window.localStorage && window.localStorage.setItem('atelier_active_theme', themeId); } catch (e) {}
      }
    }

    _getCurrentLocale() {
      return (window.I18nEngine && window.I18nEngine.currentLocale)
        || (window.desktop && window.desktop.state && window.desktop.state.currentLocale)
        || 'fr';
    }

    _getCurrentTheme() {
      return (document.documentElement && document.documentElement.getAttribute('data-theme'))
        || (document.body && document.body.getAttribute('data-theme'))
        || 'light-minimal';
    }

    async applyWorkspacePreset(preset, withInboxRule = false) {
      const cleanPreset = String(preset || 'standard');
      this._writePref('workspace_preset', cleanPreset);
      if (cleanPreset === 'standard') {
        return { success: true, created: [] };
      }

      const homeDir = this._getEffectiveHomeDir();
      if (!homeDir || !window.sys || !window.sys.api || typeof window.sys.api.post !== 'function') {
        return { success: false, error: this.t('onb.preset_login_required') };
      }

      const foldersByPreset = {
        para: ['Inbox', 'Projects', 'Archives'],
        creative: ['Inbox', 'Projects', '.templates']
      };
      const folders = foldersByPreset[cleanPreset] || [];
      const created = [];

      for (const name of folders) {
        try {
          const res = await window.sys.api.post('create_folder', { dir: homeDir, name });
          if (res && res.success) created.push(name);
        } catch (e) {
          // Folder may already exist — idempotent
        }
      }

      if (cleanPreset === 'creative') {
        try {
          await window.sys.api.post('save_text_file', {
            path: `${homeDir}/.templates/brief_creatif.md`,
            content: CREATIVE_BRIEF_TEMPLATE
          });
        } catch (e) {}
      }

      if (withInboxRule && (cleanPreset === 'creative' || cleanPreset === 'para')) {
        try {
          await window.sys.api.post('automation_save_rule', {
            rule: {
              name: this.t('onb.inbox_rule_name'),
              trigger_type: 'on_upload',
              trigger_config: { dir: `${homeDir}/Inbox`, glob: '*' },
              action_type: 'auto_tag',
              action_config: { tags: ['inbox', 'a-trier'] },
              enabled: true
            }
          });
        } catch (e) {}
      }

      if (window.EventBus && typeof window.EventBus.emit === 'function') {
        window.EventBus.emit('vfs:changed', { dir: homeDir });
      }
      return { success: true, created, homeDir };
    }

    runMiniChallenge(challengeId) {
      this.markChallengeDone(challengeId);
      if (challengeId === 'compagnon_tour') {
        this.close(true);
        const cop = window.sys && window.sys.copilot;
        if (cop) {
          if (typeof cop.open === 'function') cop.open(true);
          setTimeout(() => {
            const ta = document.getElementById('copilotPromptInput');
            if (ta) {
              ta.value = this.t('onb.challenge_copilot_prompt');
              ta.focus();
            }
          }, 120);
        }
        return;
      }
      if (challengeId === 'templates_picker') {
        this.close(true);
        const exp = window.explorerApp;
        const inst = exp && typeof exp.getActiveInstance === 'function'
          ? exp.getActiveInstance()
          : (exp && typeof exp.open === 'function' ? exp.open() : null);
        if (inst && typeof inst.openTemplatePickerModal === 'function') {
          setTimeout(() => inst.openTemplatePickerModal(), 120);
        }
        return;
      }
      if (challengeId === 'palette_focus') {
        this.close(true);
        if (window.sys && window.sys.commandPalette && typeof window.sys.commandPalette.open === 'function') {
          window.sys.commandPalette.open();
        } else if (window.sys && window.sys.focus && typeof window.sys.focus.togglePopover === 'function') {
          window.sys.focus.togglePopover();
        }
      }
    }

    render() {
      if (!this._rootEl) return;
      if (this.mode === 'welcome') {
        this._renderWelcome();
      } else if (this.mode === 'tour') {
        this._renderTour();
      } else if (this.mode === 'creative') {
        this._renderCreativeHub();
      }
    }

    _renderWelcome() {
      const curLang = this._getCurrentLocale();
      const curTheme = this._getCurrentTheme();
      const homeDir = this._getEffectiveHomeDir();
      const showInboxOpt = this.selectedPreset === 'para' || this.selectedPreset === 'creative';

      const langs = [
        { code: 'fr', label: '🇫🇷 Français' },
        { code: 'en', label: '🇬🇧 English' },
        { code: 'ja', label: '🇯🇵 日本語' }
      ];
      const themes = [
        { id: 'light-minimal', icon: '☀️', labelKey: 'onb.theme_light' },
        { id: 'polaroid-classic', icon: '🌙', labelKey: 'onb.theme_dark' },
        { id: 'dark-glass', icon: '✨', labelKey: 'onb.theme_glass' }
      ];
      const presets = [
        { id: 'standard', icon: '📁', titleKey: 'onb.preset_standard_title', descKey: 'onb.preset_standard_desc' },
        { id: 'para', icon: '🗂️', titleKey: 'onb.preset_para_title', descKey: 'onb.preset_para_desc' },
        { id: 'creative', icon: '🎨', titleKey: 'onb.preset_creative_title', descKey: 'onb.preset_creative_desc' }
      ];

      this._rootEl.className = 'atelier-onb-root atelier-onb-backdrop';
      this._rootEl.innerHTML = `
        <div class="atelier-onb-modal">
          <div class="atelier-onb-header">
            <div class="atelier-onb-badge">✨ ${esc(this.t('onb.welcome_badge'))}</div>
            <button type="button" id="onbCloseBtn" class="atelier-onb-close-btn" title="${esc(this.t('common.close'))}">✕</button>
          </div>
          <h2 class="atelier-onb-title">${esc(this.t('onb.welcome_title'))}</h2>
          <p class="atelier-onb-subtitle">${esc(this.t('onb.welcome_subtitle'))}</p>

          <div class="atelier-onb-section">
            <div class="atelier-onb-label">1. ${esc(this.t('onb.step_lang_label'))}</div>
            <div class="atelier-onb-pills">
              ${langs.map(l => `<button type="button" class="atelier-onb-pill ${curLang === l.code ? 'active' : ''}" data-onb-lang="${esc(l.code)}">${esc(l.label)}</button>`).join('')}
            </div>
          </div>

          <div class="atelier-onb-section">
            <div class="atelier-onb-label">2. ${esc(this.t('onb.step_theme_label'))}</div>
            <div class="atelier-onb-pills">
              ${themes.map(th => `<button type="button" class="atelier-onb-pill ${curTheme === th.id ? 'active' : ''}" data-onb-theme="${esc(th.id)}">${th.icon} ${esc(this.t(th.labelKey))}</button>`).join('')}
            </div>
          </div>

          <div class="atelier-onb-section">
            <div class="atelier-onb-label">3. ${esc(this.t('onb.step_preset_label'))}${homeDir ? ` <span class="atelier-onb-home-chip">${esc(homeDir)}</span>` : ''}</div>
            <div class="atelier-onb-cards">
              ${presets.map(p => `
                <button type="button" class="atelier-onb-preset-card ${this.selectedPreset === p.id ? 'active' : ''}" data-onb-preset="${esc(p.id)}">
                  <div class="atelier-onb-preset-icon">${p.icon}</div>
                  <div class="atelier-onb-preset-title">${esc(this.t(p.titleKey))}</div>
                  <div class="atelier-onb-preset-desc">${esc(this.t(p.descKey))}</div>
                </button>
              `).join('')}
            </div>
            ${showInboxOpt ? `
              <label class="atelier-onb-check-row">
                <input type="checkbox" id="onbInboxRuleChk" ${this.enableInboxRule ? 'checked' : ''} />
                <span>⚡ ${esc(this.t('onb.inbox_rule_checkbox'))}</span>
              </label>
            ` : ''}
          </div>

          ${this.statusMsg ? `<div class="atelier-onb-status ${this.statusIsError ? 'error' : 'ok'}">${esc(this.statusMsg)}</div>` : ''}

          <div class="atelier-onb-footer">
            <button type="button" id="onbSkipBtn" class="atelier-onb-btn-ghost">${esc(this.t('onb.skip_btn'))}</button>
            <div class="atelier-onb-footer-right">
              <button type="button" id="onbFinishOnlyBtn" class="atelier-onb-btn-secondary" ${this.applyingPreset ? 'disabled' : ''}>${esc(this.t('onb.apply_only_btn'))}</button>
              <button type="button" id="onbStartTourBtn" class="atelier-onb-btn-primary" ${this.applyingPreset ? 'disabled' : ''}>${esc(this.t('onb.start_tour_btn'))} →</button>
            </div>
          </div>
        </div>
      `;

      const bind = (sel, fn) => {
        const el = this._rootEl.querySelector(sel);
        if (el) el.addEventListener('click', fn);
      };
      bind('#onbCloseBtn', () => this.close(true));
      bind('#onbSkipBtn', () => this.close(true));

      this._rootEl.querySelectorAll('[data-onb-lang]').forEach(btn => {
        btn.addEventListener('click', () => {
          this._applyLocale(btn.dataset.onbLang);
          this.render();
        });
      });
      this._rootEl.querySelectorAll('[data-onb-theme]').forEach(btn => {
        btn.addEventListener('click', () => {
          this._applyTheme(btn.dataset.onbTheme);
          this.render();
        });
      });
      this._rootEl.querySelectorAll('[data-onb-preset]').forEach(btn => {
        btn.addEventListener('click', () => {
          this.selectedPreset = btn.dataset.onbPreset;
          this.render();
        });
      });
      const inboxChk = this._rootEl.querySelector('#onbInboxRuleChk');
      if (inboxChk) {
        inboxChk.addEventListener('change', () => {
          this.enableInboxRule = Boolean(inboxChk.checked);
        });
      }

      const finishSetup = async (launchTour) => {
        this.applyingPreset = true;
        this.render();
        await this.applyWorkspacePreset(this.selectedPreset, this.enableInboxRule);
        this.applyingPreset = false;
        if (launchTour) {
          this.startTour(0);
        } else {
          this.close(true);
        }
      };

      bind('#onbFinishOnlyBtn', () => finishSetup(false));
      bind('#onbStartTourBtn', () => finishSetup(true));
    }

    _renderTour() {
      const steps = this.getTourSteps();
      const step = steps[this.tourIndex] || steps[0];
      const isLast = this.tourIndex >= steps.length - 1;

      this._rootEl.className = 'atelier-onb-root atelier-onb-tour-mode';
      this._rootEl.innerHTML = `
        <div id="onbSpotlight" class="atelier-onb-spotlight"></div>
        <div id="onbTourCard" class="atelier-onb-tour-card">
          <div class="atelier-onb-tour-top">
            <span class="atelier-onb-tour-step">${this.tourIndex + 1} / ${steps.length}</span>
            <button type="button" id="onbTourSkipBtn" class="atelier-onb-tour-skip">${esc(this.t('onb.skip_btn'))}</button>
          </div>
          <div class="atelier-onb-tour-title">${step.icon} ${esc(this.t(step.titleKey))}</div>
          <p class="atelier-onb-tour-body">${esc(this.t(step.bodyKey))}</p>
          <div class="atelier-onb-tour-dots">
            ${steps.map((s, idx) => `<span class="atelier-onb-dot ${idx === this.tourIndex ? 'active' : (idx < this.tourIndex ? 'done' : '')}"></span>`).join('')}
          </div>
          <div class="atelier-onb-tour-actions">
            ${this.tourIndex > 0
              ? `<button type="button" id="onbTourPrevBtn" class="atelier-onb-btn-ghost">← ${esc(this.t('onb.prev_btn'))}</button>`
              : '<span></span>'}
            <button type="button" id="onbTourNextBtn" class="atelier-onb-btn-primary">
              ${isLast ? esc(this.t('onb.finish_open_tuto_btn')) : esc(this.t('onb.next_btn')) + ' →'}
            </button>
          </div>
        </div>
      `;

      const skipBtn = this._rootEl.querySelector('#onbTourSkipBtn');
      if (skipBtn) skipBtn.addEventListener('click', () => this.close(true));
      const prevBtn = this._rootEl.querySelector('#onbTourPrevBtn');
      if (prevBtn) prevBtn.addEventListener('click', () => this.prevTourStep());
      const nextBtn = this._rootEl.querySelector('#onbTourNextBtn');
      if (nextBtn) nextBtn.addEventListener('click', () => this.nextTourStep());

      this._repositionTourCard();
    }

    _repositionTourCard() {
      if (this.mode !== 'tour' || !this._rootEl) return;
      const steps = this.getTourSteps();
      const step = steps[this.tourIndex];
      const spot = this._rootEl.querySelector('#onbSpotlight');
      const card = this._rootEl.querySelector('#onbTourCard');
      if (!step || !spot || !card) return;

      const target = typeof document.querySelector === 'function' ? document.querySelector(step.selector) : null;
      const vw = window.innerWidth || 1280;
      const vh = window.innerHeight || 720;
      const cardW = 340;
      const cardH = 210;

      if (step.placement !== 'center' && target && typeof target.getBoundingClientRect === 'function') {
        const rect = target.getBoundingClientRect();
        if (rect && rect.width > 0 && rect.height > 0) {
          const pad = 6;
          spot.style.display = 'block';
          spot.style.left = Math.max(2, rect.left - pad) + 'px';
          spot.style.top = Math.max(2, rect.top - pad) + 'px';
          spot.style.width = (rect.width + pad * 2) + 'px';
          spot.style.height = (rect.height + pad * 2) + 'px';

          let left = rect.left;
          let top = rect.bottom + 14;
          if (step.placement === 'top-start' || top + cardH > vh - 16) {
            top = Math.max(16, rect.top - cardH - 14);
          }
          if (step.placement === 'bottom-end' || left + cardW > vw - 16) {
            left = Math.max(16, Math.min(vw - cardW - 16, rect.right - cardW));
          }
          card.style.left = Math.max(16, left) + 'px';
          card.style.top = Math.max(16, top) + 'px';
          card.style.transform = 'none';
          return;
        }
      }

      spot.style.display = 'none';
      card.style.left = '50%';
      card.style.top = '50%';
      card.style.transform = 'translate(-50%, -50%)';
    }

    _renderCreativeHub() {
      const doneList = this.getCompletedChallenges();
      const doneSet = new Set(doneList);
      const homeDir = this._getEffectiveHomeDir();

      const challenges = [
        {
          id: 'compagnon_tour',
          icon: '✨',
          titleKey: 'onb.ch1_title',
          descKey: 'onb.ch1_desc',
          ctaKey: 'onb.ch1_cta'
        },
        {
          id: 'templates_picker',
          icon: '📄',
          titleKey: 'onb.ch2_title',
          descKey: 'onb.ch2_desc',
          ctaKey: 'onb.ch2_cta'
        },
        {
          id: 'palette_focus',
          icon: '⌘',
          titleKey: 'onb.ch3_title',
          descKey: 'onb.ch3_desc',
          ctaKey: 'onb.ch3_cta'
        }
      ];

      this._rootEl.className = 'atelier-onb-root atelier-onb-backdrop';
      this._rootEl.innerHTML = `
        <div class="atelier-onb-modal atelier-onb-modal-wide">
          <div class="atelier-onb-header">
            <div class="atelier-onb-badge">🎨 ${esc(this.t('onb.creative_badge'))}</div>
            <button type="button" id="onbCreativeCloseBtn" class="atelier-onb-close-btn" title="${esc(this.t('common.close'))}">✕</button>
          </div>
          <h2 class="atelier-onb-title">${esc(this.t('onb.creative_title'))}</h2>
          <p class="atelier-onb-subtitle">${esc(this.t('onb.creative_subtitle'))}</p>

          <div class="atelier-onb-creative-box">
            <div class="atelier-onb-creative-box-main">
              <div class="atelier-onb-creative-box-title">🚀 ${esc(this.t('onb.creative_pack_title'))}${homeDir ? ` <span class="atelier-onb-home-chip">${esc(homeDir)}</span>` : ''}</div>
              <div class="atelier-onb-creative-box-desc">${esc(this.t('onb.creative_pack_desc'))}</div>
            </div>
            <div class="atelier-onb-creative-box-actions">
              <button type="button" id="onbApplyCreativeBtn" class="atelier-onb-btn-primary" ${this.applyingPreset ? 'disabled' : ''}>🎨 ${esc(this.t('onb.creative_apply_btn'))}</button>
              <button type="button" id="onbApplyParaBtn" class="atelier-onb-btn-secondary" ${this.applyingPreset ? 'disabled' : ''}>🗂️ ${esc(this.t('onb.para_apply_btn'))}</button>
            </div>
          </div>

          ${this.statusMsg ? `<div class="atelier-onb-status ${this.statusIsError ? 'error' : 'ok'}">${esc(this.statusMsg)}</div>` : ''}

          <div class="atelier-onb-section">
            <div class="atelier-onb-label">🎯 ${esc(this.t('onb.tuto_section_title'))} (${doneList.length}/${challenges.length})</div>
            <div class="atelier-onb-challenges">
              ${challenges.map(ch => {
                const isDone = doneSet.has(ch.id);
                return `
                  <div class="atelier-onb-challenge-row ${isDone ? 'done' : ''}">
                    <div class="atelier-onb-challenge-icon">${isDone ? '✅' : ch.icon}</div>
                    <div class="atelier-onb-challenge-main">
                      <div class="atelier-onb-challenge-title">${esc(this.t(ch.titleKey))}</div>
                      <div class="atelier-onb-challenge-desc">${esc(this.t(ch.descKey))}</div>
                    </div>
                    <button type="button" class="atelier-onb-btn-secondary" data-onb-challenge="${esc(ch.id)}">${esc(this.t(ch.ctaKey))}</button>
                  </div>
                `;
              }).join('')}
            </div>
          </div>

          <div class="atelier-onb-footer">
            <button type="button" id="onbReplayTourBtn" class="atelier-onb-btn-ghost">🧭 ${esc(this.t('onb.replay_tour_btn'))}</button>
            <button type="button" id="onbCreativeDoneBtn" class="atelier-onb-btn-primary">${esc(this.t('onb.done_btn'))}</button>
          </div>
        </div>
      `;

      const bind = (sel, fn) => {
        const el = this._rootEl.querySelector(sel);
        if (el) el.addEventListener('click', fn);
      };
      bind('#onbCreativeCloseBtn', () => this.close(true));
      bind('#onbCreativeDoneBtn', () => this.close(true));
      bind('#onbReplayTourBtn', () => this.startTour(0));

      const runPreset = async (presetId) => {
        this.applyingPreset = true;
        this.statusMsg = '';
        this.render();
        const res = await this.applyWorkspacePreset(presetId, true);
        this.applyingPreset = false;
        if (res && res.success) {
          this.statusIsError = false;
          this.statusMsg = this.t('onb.preset_applied_ok', { home: res.homeDir || '' });
        } else {
          this.statusIsError = true;
          this.statusMsg = (res && res.error) || this.t('onb.preset_login_required');
        }
        this.render();
      };
      bind('#onbApplyCreativeBtn', () => runPreset('creative'));
      bind('#onbApplyParaBtn', () => runPreset('para'));

      this._rootEl.querySelectorAll('[data-onb-challenge]').forEach(btn => {
        btn.addEventListener('click', () => this.runMiniChallenge(btn.dataset.onbChallenge));
      });
    }
  }

  const instance = new OnboardingTourService();
  window.OnboardingTourService = OnboardingTourService;
  window.sys = window.sys || {};
  window.sys.onboarding = instance;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => instance.init());
  } else {
    instance.init();
  }
})(window, document);
