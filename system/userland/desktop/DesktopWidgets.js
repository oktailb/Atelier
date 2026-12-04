/**
 * Atelier WebOS - Lot D2: Opt-In Draggable Desktop Widgets
 *
 * Lightweight glass widgets mounted on `#desktopSurface`:
 *   - clock  : Live clock, localized date & 1-click Focus/Pomodoro toggle
 *   - agenda : Today's Calendar events (authenticated users)
 *   - notes  : Persistent quick scratchpad with 1-click save to VFS Documents
 *   - quotas : Live Compagnon AI usage & quota glance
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

  const WIDGET_IDS = ['clock', 'agenda', 'notes', 'quotas'];

  class DesktopWidgetsManager {
    constructor() {
      this.layerEl = null;
      this.clockTimer = null;
      this.agendaEvents = null;
      this.quotasSnapshot = null;
      this.enabled = { clock: true, agenda: false, notes: false, quotas: false };
      this.positions = {}; // { widgetId: { x, y } }
      this.noteText = '';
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

    _isAuthenticated() {
      return Boolean((window.ATELIER_CURRENT_USER && window.ATELIER_CURRENT_USER.username) || window.IS_ADMIN);
    }

    _getHomeDir() {
      const u = window.ATELIER_CURRENT_USER;
      if (u && u.username) return String(u.home_dir || ('users/' + u.username)).replace(/^\/+|\/+$/g, '');
      if (window.IS_ADMIN) return String(window.ATELIER_USER_HOME || 'users/admin').replace(/^\/+|\/+$/g, '');
      return '';
    }

    _readState(name, fallback) {
      const key = `${this._getScope()}_${name}`;
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.getAppData === 'function') {
          const v = window.sys.storage.getAppData('desktop_widgets', key);
          if (v !== null && v !== undefined) return v;
        }
      } catch (e) {}
      try {
        const raw = window.localStorage && window.localStorage.getItem('atelier_dw_' + key);
        if (raw != null) return JSON.parse(raw);
      } catch (e) {}
      return fallback;
    }

    _writeState(name, val) {
      const key = `${this._getScope()}_${name}`;
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.setAppData === 'function') {
          window.sys.storage.setAppData('desktop_widgets', key, val);
          return;
        }
      } catch (e) {}
      try {
        if (window.localStorage) window.localStorage.setItem('atelier_dw_' + key, JSON.stringify(val));
      } catch (e) {}
    }

    loadState() {
      const savedEnabled = this._readState('enabled', null);
      if (savedEnabled && typeof savedEnabled === 'object') {
        this.enabled = Object.assign({ clock: true, agenda: false, notes: false, quotas: false }, savedEnabled);
      } else {
        this.enabled = { clock: true, agenda: false, notes: false, quotas: false };
      }
      const savedPos = this._readState('positions', {});
      this.positions = (savedPos && typeof savedPos === 'object') ? savedPos : {};
      const savedNote = this._readState('note_text', '');
      this.noteText = typeof savedNote === 'string' ? savedNote : '';
    }

    init() {
      const surface = document.getElementById('desktopSurface');
      if (!surface) return;
      this.layerEl = document.getElementById('desktopWidgetsLayer');
      if (!this.layerEl) {
        this.layerEl = document.createElement('div');
        this.layerEl.id = 'desktopWidgetsLayer';
        this.layerEl.className = 'desktop-widgets-layer';
        surface.appendChild(this.layerEl);
      }

      this.loadState();
      this.render();
      this.startClockTicker();

      if (this.enabled.agenda) this.refreshAgenda();
      if (this.enabled.quotas) this.refreshQuotas();

      if (window.EventBus && typeof window.EventBus.on === 'function') {
        window.EventBus.on('auth:changed', () => {
          this.agendaEvents = null;
          this.quotasSnapshot = null;
          this.loadState();
          this.render();
          if (this.enabled.agenda) this.refreshAgenda();
          if (this.enabled.quotas) this.refreshQuotas();
        });
        window.EventBus.on('i18n:changed', () => this.render());
        window.EventBus.on('calendar:changed', () => {
          if (this.enabled.agenda) this.refreshAgenda();
        });
      }
    }

    getWidgetCatalog() {
      return [
        { id: 'clock', icon: '🕒', labelKey: 'desktop.widget_clock' },
        { id: 'agenda', icon: '📅', labelKey: 'desktop.widget_agenda' },
        { id: 'notes', icon: '📝', labelKey: 'desktop.widget_notes' },
        { id: 'quotas', icon: '📊', labelKey: 'desktop.widget_quotas' }
      ];
    }

    isEnabled(widgetId) {
      return Boolean(this.enabled[widgetId]);
    }

    toggleWidget(widgetId, forceState) {
      if (!WIDGET_IDS.includes(widgetId)) return false;
      const next = (typeof forceState === 'boolean') ? forceState : !this.enabled[widgetId];
      this.enabled[widgetId] = next;
      this._writeState('enabled', this.enabled);
      this.render();
      if (next && widgetId === 'agenda') this.refreshAgenda();
      if (next && widgetId === 'quotas') this.refreshQuotas();
      return next;
    }

    resetPositions() {
      this.positions = {};
      this._writeState('positions', {});
      this.render();
    }

    startClockTicker() {
      if (this.clockTimer) clearInterval(this.clockTimer);
      this.clockTimer = setInterval(() => this._updateClockText(), 15000);
    }

    _updateClockText() {
      if (!this.layerEl) return;
      const timeEl = this.layerEl.querySelector('#dwClockTime');
      const dateEl = this.layerEl.querySelector('#dwClockDate');
      if (!timeEl && !dateEl) return;
      const now = new Date();
      const loc = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';
      if (timeEl) {
        timeEl.textContent = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
      }
      if (dateEl) {
        try {
          dateEl.textContent = now.toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long' });
        } catch (e) {
          dateEl.textContent = now.toDateString();
        }
      }
    }

    async refreshAgenda() {
      if (!this._isAuthenticated() || !window.sys || !window.sys.api || typeof window.sys.api.get !== 'function') {
        this.agendaEvents = [];
        this.render();
        return;
      }
      const now = new Date();
      const start = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 0, 0, 0);
      const end = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 23, 59, 59);
      try {
        const res = await window.sys.api.get('calendar_list_events', {
          start: Math.floor(start.getTime() / 1000),
          end: Math.floor(end.getTime() / 1000)
        });
        this.agendaEvents = (res && res.success && Array.isArray(res.events)) ? res.events.slice(0, 5) : [];
      } catch (e) {
        this.agendaEvents = [];
      }
      this.render();
    }

    async refreshQuotas() {
      if (!this._isAuthenticated() || !window.sys || !window.sys.api || typeof window.sys.api.get !== 'function') {
        this.quotasSnapshot = null;
        this.render();
        return;
      }
      try {
        const res = await window.sys.api.get('ai_get_quotas');
        if (res && res.success) this.quotasSnapshot = res;
      } catch (e) {}
      this.render();
    }

    _renderWidgetBody(id) {
      if (id === 'clock') {
        const now = new Date();
        const loc = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';
        let dateStr = now.toDateString();
        try { dateStr = now.toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long' }); } catch (e) {}
        return `
          <div class="dw-clock-time" id="dwClockTime">${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}</div>
          <div class="dw-clock-date" id="dwClockDate">${esc(dateStr)}</div>
          <button type="button" class="dw-action-pill" data-dw-act="focus">🍅 ${esc(this.t('focus.title'))}</button>
        `;
      }

      if (id === 'agenda') {
        if (!this._isAuthenticated()) {
          return `<div class="dw-muted">${esc(this.t('desktop.widget_login_needed'))}</div>`;
        }
        const evs = this.agendaEvents;
        if (evs === null) {
          return `<div class="dw-muted">${esc(this.t('desktop.widget_loading'))}</div>`;
        }
        if (evs.length === 0) {
          return `
            <div class="dw-muted">${esc(this.t('desktop.widget_agenda_empty'))}</div>
            <button type="button" class="dw-action-pill" data-dw-act="calendar">📅 ${esc(this.t('desktop.widget_open_calendar'))}</button>
          `;
        }
        const itemsHtml = evs.map((ev) => {
          const d = new Date((Number(ev.start_ts) || 0) * 1000);
          const hhmm = ev.all_day ? '—' : `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
          return `<div class="dw-agenda-item"><span class="dw-agenda-time">${esc(hhmm)}</span><span class="dw-agenda-title">${esc(ev.title || '')}</span></div>`;
        }).join('');
        return `
          <div class="dw-agenda-list">${itemsHtml}</div>
          <button type="button" class="dw-action-pill" data-dw-act="calendar">📅 ${esc(this.t('desktop.widget_open_calendar'))}</button>
        `;
      }

      if (id === 'notes') {
        return `
          <textarea id="dwQuickNoteInput" class="dw-note-textarea" rows="4" placeholder="${esc(this.t('desktop.widget_notes_ph'))}">${esc(this.noteText)}</textarea>
          <div class="dw-note-foot">
            <button type="button" class="dw-action-pill" data-dw-act="save_note">💾 ${esc(this.t('desktop.widget_notes_save_vfs'))}</button>
          </div>
        `;
      }

      if (id === 'quotas') {
        if (!this._isAuthenticated()) {
          return `<div class="dw-muted">${esc(this.t('desktop.widget_login_needed'))}</div>`;
        }
        const q = this.quotasSnapshot;
        if (!q) {
          return `<div class="dw-muted">${esc(this.t('desktop.widget_loading'))}</div>`;
        }
        const profs = Array.isArray(q.profiles) ? q.profiles.slice(0, 3) : [];
        const rows = profs.length === 0
          ? `<div class="dw-muted">${esc(this.t('copilot.quotas_no_profiles'))}</div>`
          : profs.map((p) => {
              const badge = p.mode === 'local'
                ? '∞ Local'
                : (p.weekly_remaining_pct !== null && p.weekly_remaining_pct !== undefined
                  ? `${p.weekly_remaining_pct}%`
                  : `${(p.windows && p.windows['7d'] && p.windows['7d'].requests) || 0} req`);
              return `<div class="dw-quota-line"><span>${esc(p.label)}</span><strong>${esc(badge)}</strong></div>`;
            }).join('');
        return `
          <div class="dw-quota-list">${rows}</div>
          <button type="button" class="dw-action-pill" data-dw-act="open_quotas">📊 ${esc(this.t('copilot.quotas_title'))}</button>
        `;
      }

      return '';
    }

    render() {
      if (!this.layerEl) return;
      const catalog = this.getWidgetCatalog();
      const activeWidgets = catalog.filter(w => this.enabled[w.id]);
      const vw = (typeof window !== 'undefined' && window.innerWidth) ? window.innerWidth : 1280;

      this.layerEl.innerHTML = activeWidgets.map((w, idx) => {
        const pos = this.positions[w.id];
        const left = (pos && typeof pos.x === 'number') ? pos.x : Math.max(16, vw - 266);
        const top = (pos && typeof pos.y === 'number') ? pos.y : (16 + idx * 172);
        return `
          <section class="desktop-widget-card" data-widget-id="${esc(w.id)}" style="left:${left}px;top:${top}px;">
            <header class="desktop-widget-head">
              <span class="desktop-widget-title">${w.icon} ${esc(this.t(w.labelKey))}</span>
              <button type="button" class="desktop-widget-close" data-dw-close="${esc(w.id)}" title="${esc(this.t('common.close'))}">✕</button>
            </header>
            <div class="desktop-widget-body">${this._renderWidgetBody(w.id)}</div>
          </section>
        `;
      }).join('');

      this._bindEvents();
    }

    _bindEvents() {
      if (!this.layerEl) return;
      this.layerEl.querySelectorAll('[data-dw-close]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          this.toggleWidget(btn.dataset.dwClose, false);
        });
      });

      this.layerEl.querySelectorAll('[data-dw-act]').forEach((btn) => {
        btn.addEventListener('click', async (e) => {
          e.stopPropagation();
          const act = btn.dataset.dwAct;
          if (act === 'focus' && window.sys && window.sys.focus) {
            window.sys.focus.togglePopover();
          } else if (act === 'calendar' && window.sys && window.sys.appManager) {
            window.sys.appManager.launchApp('calendar');
          } else if (act === 'open_quotas' && window.sys && window.sys.copilot) {
            window.sys.copilot.open(false);
            window.sys.copilot.toggleQuotasPanel(true);
          } else if (act === 'save_note') {
            const home = this._getHomeDir();
            if (!home || !window.sys || !window.sys.api) return;
            const res = await window.sys.api.post('save_text_file', {
              path: `${home}/Documents/note_bureau.md`,
              content: this.noteText || ''
            });
            if (res && res.success && window.sys.toast) {
              window.sys.toast.success(this.t('desktop.widget_notes_saved_toast'));
            }
          }
        });
      });

      const noteTa = this.layerEl.querySelector('#dwQuickNoteInput');
      if (noteTa) {
        noteTa.addEventListener('input', () => {
          this.noteText = noteTa.value;
          this._writeState('note_text', this.noteText);
        });
      }

      // Draggable widget headers
      this.layerEl.querySelectorAll('.desktop-widget-card').forEach((card) => {
        const wid = card.dataset.widgetId;
        const head = card.querySelector('.desktop-widget-head');
        if (!head) return;
        let dragging = false;
        let sx = 0, sy = 0, ox = 0, oy = 0;

        head.addEventListener('pointerdown', (e) => {
          if (e.target.closest('button')) return;
          dragging = true;
          sx = e.clientX;
          sy = e.clientY;
          ox = parseInt(card.style.left, 10) || 0;
          oy = parseInt(card.style.top, 10) || 0;
          card.classList.add('is-dragging');
          head.setPointerCapture?.(e.pointerId);
        });
        head.addEventListener('pointermove', (e) => {
          if (!dragging) return;
          const nx = Math.max(8, Math.min((window.innerWidth || 1280) - 252, ox + (e.clientX - sx)));
          const ny = Math.max(8, Math.min((window.innerHeight || 720) - 160, oy + (e.clientY - sy)));
          card.style.left = nx + 'px';
          card.style.top = ny + 'px';
        });
        const finishDrag = (e) => {
          if (!dragging) return;
          dragging = false;
          card.classList.remove('is-dragging');
          head.releasePointerCapture?.(e.pointerId);
          this.positions[wid] = {
            x: parseInt(card.style.left, 10) || 0,
            y: parseInt(card.style.top, 10) || 0
          };
          this._writeState('positions', this.positions);
        };
        head.addEventListener('pointerup', finishDrag);
        head.addEventListener('pointercancel', finishDrag);
      });
    }
  }

  const instance = new DesktopWidgetsManager();
  window.DesktopWidgetsManager = DesktopWidgetsManager;
  window.sys = window.sys || {};
  window.sys.desktopWidgets = instance;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => instance.init());
  } else {
    instance.init();
  }
})(window, document);
