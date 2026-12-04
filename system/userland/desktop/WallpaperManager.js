/**
 * Atelier WebOS - Central Wallpaper & Desktop Appearance Manager (Lot D4)
 * Handles curated gradients, adaptive time-of-day dynamic wallpaper, dim/blur controls,
 * quick desktop picker modal, and Taskbar/Dock style switching.
 *
 * Strict compliance: StorageService only, zero hardcoded fallback strings in `this.t('key')`.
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

  class WallpaperManager {
    constructor() {
      this.currentWallpaper = null;
      this.currentTaskbarStyle = 'classic';
      this.dynamicTimer = null;
      this._pickerEl = null;
    }

    t(key, params) {
      if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
        return window.I18nEngine.t(key, params);
      }
      return key;
    }

    init() {
      this.restoreSavedWallpaper();
      this.restoreTaskbarStyle();

      if (window.EventBus) {
        window.EventBus.on('wallpaper:change', (data) => {
          this.setWallpaper(data.wallpaper || data);
        });
        window.EventBus.on('auth:changed', () => {
          this.restoreSavedWallpaper();
          this.restoreTaskbarStyle();
        });
      }
    }

    restoreSavedWallpaper() {
      try {
        const saved = (window.sys && window.sys.storage && typeof window.sys.storage.getPref === 'function')
          ? window.sys.storage.getPref('wallpaper', null, 'atelier_desktop_wallpaper')
          : (window.localStorage && window.localStorage.getItem('atelier_desktop_wallpaper'));
        if (saved) {
          this.apply(saved);
        }
      } catch (e) {}
    }

    restoreTaskbarStyle() {
      try {
        const saved = (window.sys && window.sys.storage && typeof window.sys.storage.getPref === 'function')
          ? window.sys.storage.getPref('taskbar_style', 'classic', 'atelier_taskbar_style')
          : ((window.localStorage && window.localStorage.getItem('atelier_taskbar_style')) || 'classic');
        this.setTaskbarStyle(saved === 'dock' ? 'dock' : 'classic', false);
      } catch (e) {
        this.setTaskbarStyle('classic', false);
      }
    }

    setTaskbarStyle(style, save = true) {
      const clean = style === 'dock' ? 'dock' : 'classic';
      this.currentTaskbarStyle = clean;
      if (document.body) {
        document.body.setAttribute('data-taskbar-style', clean);
      }
      if (save) {
        try {
          if (window.sys && window.sys.storage && typeof window.sys.storage.setPref === 'function') {
            window.sys.storage.setPref('taskbar_style', clean, { legacyLocalKey: 'atelier_taskbar_style' });
          } else if (window.localStorage) {
            window.localStorage.setItem('atelier_taskbar_style', clean);
          }
        } catch (e) {}
      }
      if (window.EventBus && typeof window.EventBus.emit === 'function') {
        window.EventBus.emit('desktop:taskbar_style:changed', { style: clean });
      }
      return clean;
    }

    getDynamicSkyGradient(hourOverride = null) {
      const h = (typeof hourOverride === 'number') ? hourOverride : new Date().getHours();
      if (h >= 5 && h < 8) {
        return 'radial-gradient(at 20% 20%, rgba(251, 146, 60, 0.35) 0px, transparent 55%), radial-gradient(at 80% 80%, rgba(99, 102, 241, 0.35) 0px, transparent 55%), linear-gradient(135deg, #1e1b4b 0%, #4338ca 50%, #f97316 100%)';
      }
      if (h >= 8 && h < 17) {
        return 'radial-gradient(at 15% 15%, rgba(56, 189, 248, 0.38) 0px, transparent 55%), radial-gradient(at 85% 85%, rgba(99, 102, 241, 0.24) 0px, transparent 55%), linear-gradient(135deg, #0f172a 0%, #1d4ed8 55%, #0ea5e9 100%)';
      }
      if (h >= 17 && h < 20) {
        return 'radial-gradient(at 20% 80%, rgba(244, 63, 94, 0.36) 0px, transparent 55%), radial-gradient(at 80% 20%, rgba(168, 85, 247, 0.35) 0px, transparent 55%), linear-gradient(135deg, #1e1b4b 0%, #7e22ce 55%, #ea580c 100%)';
      }
      return 'radial-gradient(at 15% 10%, rgba(99, 102, 241, 0.32) 0px, transparent 55%), radial-gradient(at 85% 90%, rgba(16, 185, 129, 0.22) 0px, transparent 55%), linear-gradient(135deg, #030712 0%, #0f172a 55%, #1e1b4b 100%)';
    }

    setWallpaper(val, save = true) {
      if (!val) return;
      this.apply(val);
      if (save) {
        try {
          if (window.sys && window.sys.storage && typeof window.sys.storage.setPref === 'function') {
            window.sys.storage.setPref('wallpaper', val, { legacyLocalKey: 'atelier_desktop_wallpaper' });
          } else if (window.localStorage) {
            window.localStorage.setItem('atelier_desktop_wallpaper', val);
          }
        } catch (e) {}
      }
    }

    apply(val) {
      this.currentWallpaper = val;
      if (this.dynamicTimer) {
        clearInterval(this.dynamicTimer);
        this.dynamicTimer = null;
      }

      let resolved = String(val);
      if (resolved === 'dynamic:sky') {
        resolved = this.getDynamicSkyGradient();
        this.dynamicTimer = setInterval(() => {
          if (this.currentWallpaper === 'dynamic:sky') {
            this._paintBackground(this.getDynamicSkyGradient());
          }
        }, 15 * 60 * 1000);
      }
      this._paintBackground(resolved);
    }

    _paintBackground(val) {
      const desktopSurface = document.getElementById('desktopSurface') || document.getElementById('webosDesktop') || document.body;
      const targets = [desktopSurface, document.body].filter(Boolean);

      targets.forEach(target => {
        if (val.startsWith('http://') || val.startsWith('https://') || val.startsWith('system/') || val.startsWith('data:') || val.includes('.jpg') || val.includes('.png') || val.includes('.webp')) {
          target.style.backgroundImage = `url("${val}")`;
          target.style.backgroundSize = 'cover';
          target.style.backgroundPosition = 'center';
          target.style.backgroundRepeat = 'no-repeat';
        } else if (val.includes('gradient') || val.includes('#') || val.startsWith('rgb')) {
          target.style.backgroundImage = val.includes('gradient') ? val : 'none';
          target.style.backgroundColor = val.includes('gradient') ? '' : val;
          target.style.backgroundSize = '';
          target.style.backgroundPosition = '';
        } else {
          target.style.backgroundImage = val;
        }
      });
    }

    getPresets() {
      return [
        { id: 'dynamic_sky', name: 'Ciel Dynamique (Jour/Nuit)', value: 'dynamic:sky', preview: this.getDynamicSkyGradient() },
        { id: 'dark_mesh', name: 'Dark Aurora', value: 'radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.30) 0px, transparent 50%), radial-gradient(at 100% 100%, rgba(236, 72, 153, 0.24) 0px, transparent 50%), #0b0f19' },
        { id: 'nordic_teal', name: 'Nordic Aurora', value: 'radial-gradient(at 15% 15%, rgba(20, 184, 166, 0.32) 0px, transparent 55%), radial-gradient(at 85% 80%, rgba(59, 130, 246, 0.28) 0px, transparent 55%), #09131c' },
        { id: 'kyoto_dusk', name: 'Kyoto Dusk', value: 'radial-gradient(at 20% 80%, rgba(244, 63, 94, 0.28) 0px, transparent 55%), radial-gradient(at 80% 15%, rgba(251, 191, 36, 0.22) 0px, transparent 55%), #161124' },
        { id: 'deep_ocean', name: 'Deep Ocean', value: 'linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #0f172a 100%)' },
        { id: 'light_silk', name: 'Light Silk', value: 'radial-gradient(at 10% 10%, rgba(99, 102, 241, 0.16) 0px, transparent 55%), radial-gradient(at 90% 90%, rgba(56, 189, 248, 0.16) 0px, transparent 55%), #f1f5f9' },
        { id: 'minimal_slate', name: 'Clean Slate', value: '#0f172a' }
      ];
    }

    openQuickPicker() {
      if (typeof document === 'undefined' || !document.body) return;
      this.closeQuickPicker();
      const el = document.createElement('div');
      el.id = 'desktopWallpaperPicker';
      el.className = 'atelier-onb-root atelier-onb-backdrop';
      el.setAttribute('role', 'dialog');
      el.setAttribute('aria-modal', 'true');

      const presets = this.getPresets();
      const cardsHtml = presets.map((p) => {
        const bg = p.preview || p.value;
        const active = this.currentWallpaper === p.value ? 'active' : '';
        return `
          <button type="button" class="wp-preset-tile ${active}" data-wp-val="${esc(p.value)}">
            <div class="wp-preset-swatch" style="background:${esc(bg)};"></div>
            <span class="wp-preset-name">${esc(p.name)}</span>
          </button>
        `;
      }).join('');

      el.innerHTML = `
        <div class="atelier-onb-modal">
          <div class="atelier-onb-header">
            <div class="atelier-onb-badge">🖼️ ${esc(this.t('desktop.wp_picker_title'))}</div>
            <button type="button" id="wpPickerCloseBtn" class="atelier-onb-close-btn">✕</button>
          </div>
          <div class="wp-presets-grid">${cardsHtml}</div>
          <div class="atelier-onb-section">
            <div class="atelier-onb-label">🎛️ ${esc(this.t('desktop.wp_taskbar_style_label'))}</div>
            <div class="atelier-onb-pills">
              <button type="button" class="atelier-onb-pill ${this.currentTaskbarStyle === 'classic' ? 'active' : ''}" data-tb-style="classic">${esc(this.t('desktop.ctx_taskbar_classic'))}</button>
              <button type="button" class="atelier-onb-pill ${this.currentTaskbarStyle === 'dock' ? 'active' : ''}" data-tb-style="dock">${esc(this.t('desktop.ctx_taskbar_dock'))}</button>
            </div>
          </div>
          <div class="atelier-onb-footer">
            <span></span>
            <button type="button" id="wpPickerDoneBtn" class="atelier-onb-btn-primary">${esc(this.t('onb.done_btn'))}</button>
          </div>
        </div>
      `;

      document.body.appendChild(el);
      this._pickerEl = el;

      el.addEventListener('click', (e) => {
        if (e.target === el) this.closeQuickPicker();
      });
      const c1 = el.querySelector('#wpPickerCloseBtn');
      const c2 = el.querySelector('#wpPickerDoneBtn');
      if (c1) c1.onclick = () => this.closeQuickPicker();
      if (c2) c2.onclick = () => this.closeQuickPicker();

      el.querySelectorAll('[data-wp-val]').forEach((btn) => {
        btn.onclick = () => {
          this.setWallpaper(btn.dataset.wpVal, true);
          el.querySelectorAll('[data-wp-val]').forEach(b => b.classList.toggle('active', b === btn));
        };
      });
      el.querySelectorAll('[data-tb-style]').forEach((btn) => {
        btn.onclick = () => {
          this.setTaskbarStyle(btn.dataset.tbStyle, true);
          el.querySelectorAll('[data-tb-style]').forEach(b => b.classList.toggle('active', b === btn));
        };
      });
    }

    closeQuickPicker() {
      if (this._pickerEl && this._pickerEl.parentNode) {
        this._pickerEl.parentNode.removeChild(this._pickerEl);
      }
      this._pickerEl = null;
    }
  }

  window.WallpaperManager = WallpaperManager;
  window.sys = window.sys || {};
  window.sys.wallpaper = new WallpaperManager();

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => window.sys.wallpaper.init());
  } else {
    window.sys.wallpaper.init();
  }

})(window, document);
