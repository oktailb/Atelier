/**
 * Atelier by GallusTech - FEAT-12: Calendar, Shared Agendas & Compagnon-First App (`apps/calendar/app.js`)
 *
 * Features:
 *  - Month / Week / Day / Agenda views with live search & multi-calendar visibility toggles
 *  - Multi-user & group calendar sharing (read / write), private .ics feed & /book/<token> public booking
 *  - Simple RFC 5545 recurrences (DAILY/WEEKLY/MONTHLY/YEARLY), email reminders (worker) & VFS document linking
 *  - Import/Export .ics (including direct double-click on .ics files from Explorer)
 *  - Compagnon-First AI contract (`isWindowOpen`, `getAgentContext`, `getAgentTools`, `executeAgentTool`,
 *    visual free-slot highlights & in-app ✨ banner + 1-click Assistant prompts)
 */
(function (window, document) {
  'use strict';

  const WebOSApp = (window.sys && window.sys.App) || window.WebOSApp;
  const COLOR_SWATCHES = ['#3b82f6', '#10b981', '#8b5cf6', '#f59e0b', '#ef4444', '#ec4899', '#06b6d4', '#64748b'];

  function pad2(n) {
    return String(Math.floor(Math.abs(Number(n) || 0))).padStart(2, '0');
  }

  function toDateInputVal(d) {
    return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
  }

  function toTimeInputVal(d) {
    return `${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
  }

  function getBrowserTimezone() {
    try {
      return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
    } catch (e) {
      return 'UTC';
    }
  }

  function formatUtcOffset(d) {
    const offMin = -d.getTimezoneOffset();
    const sign = offMin >= 0 ? '+' : '-';
    const abs = Math.abs(offMin);
    return `${sign}${pad2(Math.floor(abs / 60))}:${pad2(abs % 60)}`;
  }

  function formatLocalIso(d) {
    return `${toDateInputVal(d)}T${toTimeInputVal(d)}:${pad2(d.getSeconds())}${formatUtcOffset(d)}`;
  }

  function formatLocalDisplay(startTs, endTs, allDay) {
    const s = new Date(Number(startTs) * 1000);
    const e = new Date(Number(endTs) * 1000);
    const loc = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';
    const dayStr = s.toLocaleDateString(loc, { weekday: 'long', year: 'numeric', month: 'short', day: 'numeric' });
    const tz = getBrowserTimezone();
    const off = formatUtcOffset(s);
    if (allDay) return `${dayStr} (${tz}, UTC${off})`;
    return `${dayStr}, ${toTimeInputVal(s)} – ${toTimeInputVal(e)} (${tz}, UTC${off})`;
  }

  function parseLocalDateTime(dateStr, timeStr) {
    const [y, m, day] = String(dateStr || '').split('-').map(Number);
    if (!y || !m || !day) return null;
    const [hh, mm] = String(timeStr || '09:00').split(':').map(Number);
    const dt = new Date(y, m - 1, day, Number.isFinite(hh) ? hh : 9, Number.isFinite(mm) ? mm : 0, 0, 0);
    return Number.isNaN(dt.getTime()) ? null : Math.floor(dt.getTime() / 1000);
  }

  function startOfWeekMonday(d) {
    const copy = new Date(d.getFullYear(), d.getMonth(), d.getDate());
    const dow = copy.getDay(); // 0=Sun..6=Sat
    const diff = dow === 0 ? -6 : (1 - dow);
    copy.setDate(copy.getDate() + diff);
    return copy;
  }

  function isSameLocalDay(a, b) {
    return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
  }

  function parseRruleUi(rrule) {
    const s = String(rrule || '').toUpperCase();
    const mFreq = s.match(/FREQ=(DAILY|WEEKLY|MONTHLY|YEARLY)/);
    const mCnt = s.match(/COUNT=(\d+)/);
    return {
      freq: mFreq ? mFreq[1] : '',
      count: mCnt ? mCnt[1] : ''
    };
  }

  class CalendarApp extends WebOSApp {
    constructor() {
      super({
        id: 'calendar',
        title: 'apps.calendar.title',
        icon: '📅',
        width: 1040,
        height: 680
      });

      this.view = 'month'; // 'month' | 'week' | 'day' | 'agenda'
      this.focusDate = new Date();
      this.calendars = [];
      this.hiddenCalendarIds = new Set();
      this.events = [];
      this.searchQuery = '';
      this.shareTargets = { users: [], groups: [] };
      this.modalMode = null; // null | 'event' | 'calendar' | 'import_ics'
      this.modalData = null;
      this.copilotBanner = null;
      this.highlightedSlots = [];
      this.loading = false;
    }

    onInit() {
      this.subscribe('auth:changed', () => {
        this.calendars = [];
        this.events = [];
        this.modalMode = null;
        if (this.window) {
          this.loadAll();
        }
      });
      this.subscribe('calendar:changed', () => {
        if (this.window) this.loadAll();
      });
      this.subscribe('locale:changed', () => {
        if (this.window) {
          this.onLocaleChanged();
          this.render();
        }
      });
    }

    async onOpen(params = {}) {
      this.registerMenus();
      await this.loadAll();
      let filePath = '';
      if (typeof params === 'string') filePath = params;
      else if (params && typeof params === 'object') {
        if (typeof params.file === 'string') filePath = params.file;
        else if (params.file && typeof params.file.path === 'string') filePath = params.file.path;
        else if (typeof params.path === 'string') filePath = params.path;
      }
      if (filePath && /\.ics$/i.test(filePath)) {
        await this.importIcsFromVfsPath(filePath);
      }
    }

    onLocaleChanged() {
      if (this.window && window.WindowManager) {
        window.WindowManager.setTitle(this.window.id, `${this.icon} ${this.t('apps.calendar.title')}`);
      }
      this.registerMenus();
    }

    registerMenus() {
      if (!window.MenuBarManager || typeof window.MenuBarManager.registerAppMenu !== 'function') return;
      window.MenuBarManager.registerAppMenu('calendar', [
        {
          id: 'file',
          label: this.t('cal.menu_file'),
          items: [
            { id: 'cal-new-ev', label: this.t('cal.new_event_btn'), action: () => this.openEventModal(null) },
            { id: 'cal-new-cal', label: this.t('cal.new_calendar_btn'), action: () => this.openCalendarModal(null) },
            { separator: true },
            { id: 'cal-imp', label: this.t('cal.import_ics_btn'), action: () => this.openImportModal() },
            { id: 'cal-exp', label: this.t('cal.export_ics_btn'), action: () => this.exportDefaultIcs() },
            { separator: true },
            { id: 'cal-close', label: this.t('common.close'), action: () => this.close() }
          ]
        },
        {
          id: 'view',
          label: this.t('cal.menu_view'),
          items: [
            { id: 'cal-v-month', label: this.t('cal.view_month'), action: () => this.setView('month') },
            { id: 'cal-v-week', label: this.t('cal.view_week'), action: () => this.setView('week') },
            { id: 'cal-v-day', label: this.t('cal.view_day'), action: () => this.setView('day') },
            { id: 'cal-v-agenda', label: this.t('cal.view_agenda'), action: () => this.setView('agenda') },
            { separator: true },
            { id: 'cal-today', label: this.t('cal.today_btn'), action: () => { this.focusDate = new Date(); this.loadEvents(); } }
          ]
        }
      ]);
    }

    isLoggedIn() {
      return Boolean(window.ATELIER_CURRENT_USER || window.IS_ADMIN);
    }

    getVisibleRange() {
      const f = this.focusDate || new Date();
      if (this.view === 'month') {
        const first = new Date(f.getFullYear(), f.getMonth(), 1);
        const start = startOfWeekMonday(first);
        const end = new Date(start.getTime() + 42 * 86400 * 1000 - 1000);
        return { startTs: Math.floor(start.getTime() / 1000), endTs: Math.floor(end.getTime() / 1000), start, end };
      }
      if (this.view === 'week') {
        const start = startOfWeekMonday(f);
        const end = new Date(start.getTime() + 7 * 86400 * 1000 - 1000);
        return { startTs: Math.floor(start.getTime() / 1000), endTs: Math.floor(end.getTime() / 1000), start, end };
      }
      if (this.view === 'day') {
        const start = new Date(f.getFullYear(), f.getMonth(), f.getDate(), 0, 0, 0);
        const end = new Date(f.getFullYear(), f.getMonth(), f.getDate(), 23, 59, 59);
        return { startTs: Math.floor(start.getTime() / 1000), endTs: Math.floor(end.getTime() / 1000), start, end };
      }
      const start = new Date(f.getFullYear(), f.getMonth(), f.getDate(), 0, 0, 0);
      const end = new Date(start.getTime() + 30 * 86400 * 1000);
      return { startTs: Math.floor(start.getTime() / 1000), endTs: Math.floor(end.getTime() / 1000), start, end };
    }

    async loadAll() {
      if (!this.isLoggedIn() || !this.api) {
        if (this.window) this.render();
        return;
      }
      this.loading = true;
      if (this.window) this.render();
      try {
        const calRes = await this.api.get('calendar_list_calendars', { timezone: getBrowserTimezone() });
        if (calRes && calRes.success && Array.isArray(calRes.calendars)) {
          this.calendars = calRes.calendars;
        }
        await this.loadEvents(false);
      } catch (e) {
        if (this.toast) this.toast.error(this.t('cal.error_generic'));
      } finally {
        this.loading = false;
        if (this.window) this.render();
      }
    }

    async loadEvents(doRender = true) {
      if (!this.isLoggedIn() || !this.api) return;
      const range = this.getVisibleRange();
      try {
        const res = await this.api.get('calendar_list_events', {
          start_ts: range.startTs,
          end_ts: range.endTs
        });
        if (res && res.success && Array.isArray(res.events)) {
          this.events = res.events;
        }
      } catch (e) {}
      if (doRender && this.window) this.render();
    }

    setView(v) {
      if (!['month', 'week', 'day', 'agenda'].includes(v)) return;
      this.view = v;
      this.loadEvents(true);
    }

    navigate(delta) {
      const f = new Date(this.focusDate.getTime());
      if (this.view === 'month') f.setMonth(f.getMonth() + delta);
      else if (this.view === 'week') f.setDate(f.getDate() + delta * 7);
      else if (this.view === 'day') f.setDate(f.getDate() + delta);
      else f.setDate(f.getDate() + delta * 14);
      this.focusDate = f;
      this.loadEvents(true);
    }

    getFilteredEvents() {
      const q = this.searchQuery.trim().toLowerCase();
      return (this.events || []).filter((ev) => {
        if (this.hiddenCalendarIds.has(Number(ev.calendar_id))) return false;
        if (!q) return true;
        const hay = `${ev.title || ''} ${ev.description || ''} ${ev.location || ''} ${ev.calendar_name || ''}`.toLowerCase();
        return hay.includes(q);
      });
    }

    getWritableCalendars() {
      return (this.calendars || []).filter(c => c.access === 'owner' || c.access === 'write');
    }

    openEventModal(existingEvent = null, presetDate = null, presetHour = 9, presetEndTs = null) {
      const writable = this.getWritableCalendars();
      const defaultCalId = (existingEvent && existingEvent.calendar_id) || (writable[0] ? writable[0].id : 0);
      let startDt = presetDate ? new Date(presetDate.getTime()) : new Date(this.focusDate.getTime());
      if (!presetDate) startDt.setHours(presetHour, 0, 0, 0);
      else if (presetHour !== null) startDt.setHours(presetHour, 0, 0, 0);
      let endDt = presetEndTs ? new Date(presetEndTs * 1000) : new Date(startDt.getTime() + 3600 * 1000);

      if (existingEvent) {
        startDt = new Date(Number(existingEvent.start_ts) * 1000);
        endDt = new Date(Number(existingEvent.end_ts) * 1000);
      }

      const rr = parseRruleUi(existingEvent ? existingEvent.rrule : '');
      this.modalMode = 'event';
      this.modalData = {
        id: existingEvent ? Number(existingEvent.id) : 0,
        calendar_id: defaultCalId,
        readonly: Boolean(existingEvent && existingEvent.calendar_access === 'read'),
        title: existingEvent ? String(existingEvent.title || '') : '',
        all_day: existingEvent ? Boolean(existingEvent.all_day) : false,
        start_date: toDateInputVal(startDt),
        start_time: toTimeInputVal(startDt),
        end_date: toDateInputVal(endDt),
        end_time: toTimeInputVal(endDt),
        rec_freq: rr.freq,
        rec_count: rr.count,
        reminder_minutes: existingEvent ? Number(existingEvent.reminder_minutes || 0) : 15,
        location: existingEvent ? String(existingEvent.location || '') : '',
        vfs_path: existingEvent ? String(existingEvent.vfs_path || '') : '',
        description: existingEvent ? String(existingEvent.description || '') : ''
      };
      this.render();
    }

    async openCalendarModal(existingCal = null) {
      if (existingCal && existingCal.access === 'owner' && this.api) {
        try {
          const tRes = await this.api.get('calendar_list_share_targets');
          if (tRes && tRes.success) {
            this.shareTargets = { users: tRes.users || [], groups: tRes.groups || [] };
          }
        } catch (e) {}
      }
      this.modalMode = 'calendar';
      this.modalData = existingCal
        ? JSON.parse(JSON.stringify(existingCal))
        : {
            id: 0,
            name: '',
            color: COLOR_SWATCHES[this.calendars.length % COLOR_SWATCHES.length],
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'Europe/Paris',
            description: '',
            access: 'owner',
            booking_enabled: false,
            booking_config: { duration_min: 30, work_start_hour: 9, work_end_hour: 18, work_days: [1, 2, 3, 4, 5], buffer_min: 15, title_prefix: 'RDV' },
            shares: []
          };
      this.render();
    }

    openImportModal() {
      const writable = this.getWritableCalendars();
      this.modalMode = 'import_ics';
      this.modalData = {
        calendar_id: writable[0] ? writable[0].id : 0,
        ics: ''
      };
      this.render();
    }

    async importIcsFromVfsPath(vfsPath) {
      if (!this.api || typeof this.api.getText !== 'function') return;
      try {
        const icsText = await this.api.getText(`system/endpoints/thumb.php?file=${encodeURIComponent(vfsPath)}&raw=1`);
        if (!icsText || !icsText.includes('BEGIN:VCALENDAR')) {
          if (this.toast) this.toast.error(this.t('cal.error_generic'));
          return;
        }
        const writable = this.getWritableCalendars();
        const calId = writable[0] ? writable[0].id : 0;
        const res = await this.api.post('calendar_import_ics', { calendar_id: calId, ics: icsText });
        if (res && res.success) {
          if (this.toast) this.toast.success(this.t('cal.ics_imported_toast', { count: res.imported || 0 }));
          await this.loadEvents(true);
        } else if (this.toast) {
          this.toast.error((res && res.error) || this.t('cal.error_generic'));
        }
      } catch (e) {
        if (this.toast) this.toast.error(this.t('cal.error_generic'));
      }
    }

    async exportDefaultIcs(calId = 0) {
      if (!this.api) return;
      try {
        const res = await this.api.get('calendar_export_ics', calId ? { calendar_id: calId } : {});
        if (res && res.success && res.ics) {
          const blob = new Blob([res.ics], { type: 'text/calendar;charset=utf-8' });
          const url = URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = url;
          a.download = res.filename || 'atelier-calendar.ics';
          document.body.appendChild(a);
          a.click();
          a.remove();
          setTimeout(() => URL.revokeObjectURL(url), 1000);
          if (this.toast) this.toast.success(this.t('cal.ics_exported_toast'));
        }
      } catch (e) {
        if (this.toast) this.toast.error(this.t('cal.error_generic'));
      }
    }

    copyText(text) {
      const done = () => { if (this.toast) this.toast.success(this.t('cal.copied_toast')); };
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(text).then(done).catch(() => {});
        return;
      }
      try {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
        done();
      } catch (e) {}
    }

    askCompagnon(promptText) {
      const cp = window.sys && (window.sys.copilot || window.sys.compagnon);
      if (!cp) return;
      cp.open(true);
      if (typeof cp.sendPrompt === 'function' && !cp.isRunning) {
        cp.sendPrompt(promptText);
      }
    }

    showCopilotBanner(message) {
      this.copilotBanner = String(message || '').slice(0, 260);
      if (this.window) this.render();
    }

    // =========================================================================
    // RENDERERS
    // =========================================================================

    renderContent() {
      if (!this.isLoggedIn()) {
        return `<div class="cal-empty-msg"><h3>🔒 ${this.escapeHtml(this.t('apps.calendar.title'))}</h3><p>${this.escapeHtml(this.t('cal.login_required'))}</p></div>`;
      }

      const periodLabel = this.formatPeriodLabel();
      const filteredEvents = this.getFilteredEvents();

      let viewportHtml = '';
      if (this.view === 'month') viewportHtml = this.renderMonthView(filteredEvents);
      else if (this.view === 'week') viewportHtml = this.renderWeekView(filteredEvents);
      else if (this.view === 'day') viewportHtml = this.renderDayView(filteredEvents);
      else viewportHtml = this.renderAgendaView(filteredEvents);

      const slotsBarHtml = this.highlightedSlots.length > 0
        ? `<div style="margin-bottom:10px;padding:9px 12px;border-radius:10px;border:1px solid rgba(37,99,235,0.35);background:rgba(37,99,235,0.08);">
             <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:7px;">
               <strong style="font-size:0.79rem;">✨ ${this.escapeHtml(this.t('cal.suggested_slots_title'))}</strong>
               <button type="button" id="calClearSlotsBtn" class="cal-btn cal-btn-sm">${this.escapeHtml(this.t('cal.clear_slots_btn'))}</button>
             </div>
             <div style="display:flex;flex-wrap:wrap;gap:6px;">
               ${this.highlightedSlots.map((s, idx) => `
                 <button type="button" class="cal-free-slot-chip" data-book-slot="${idx}">+ ${this.escapeHtml(s.local_label || s.start_iso)}</button>
               `).join('')}
             </div>
           </div>`
        : '';

      const bannerHtml = this.copilotBanner
        ? `<div class="cal-copilot-banner" id="calCopilotBanner">
             <span>✨ ${this.escapeHtml(this.copilotBanner)}</span>
             <button type="button" id="calDismissBannerBtn" class="cal-icon-btn">✕</button>
           </div>`
        : '';

      const calListHtml = this.calendars.map((c) => {
        const checked = !this.hiddenCalendarIds.has(Number(c.id));
        const accessBadge = c.access === 'read'
          ? `<span style="font-size:0.65rem;opacity:0.7;">(${this.escapeHtml(this.t('cal.access_read_badge'))})</span>`
          : (c.access === 'write' ? `<span style="font-size:0.65rem;opacity:0.7;">(${this.escapeHtml(this.t('cal.access_write_badge'))})</span>` : '');
        return `
          <div class="cal-list-row">
            <input type="checkbox" class="cal-vis-chk" data-cal-id="${c.id}" ${checked ? 'checked' : ''} />
            <span class="cal-dot" style="background:${this.escapeHtml(c.color)};"></span>
            <span class="cal-list-name" title="${this.escapeHtml(c.name)}">${this.escapeHtml(c.name)} ${accessBadge}</span>
            ${c.access === 'owner' ? `<button type="button" class="cal-icon-btn cal-edit-cal-btn" data-cal-id="${c.id}" title="${this.escapeHtml(this.t('cal.modal_cal_edit'))}">⚙️</button>` : ''}
          </div>
        `;
      }).join('');

      return `
        <div class="cal-app" id="calAppRoot">
          <aside class="cal-sidebar">
            <button type="button" id="calNewEventBtn" class="cal-btn cal-btn-primary">➕ ${this.escapeHtml(this.t('cal.new_event_btn'))}</button>
            <div>
              <div class="cal-section-title">
                <span>${this.escapeHtml(this.t('cal.my_calendars'))}</span>
                <button type="button" id="calNewCalBtn" class="cal-icon-btn" title="${this.escapeHtml(this.t('cal.new_calendar_btn'))}">➕</button>
              </div>
              <div class="cal-list">${calListHtml}</div>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <button type="button" id="calImportIcsBtn" class="cal-btn cal-btn-sm" style="flex:1;">📥 ${this.escapeHtml(this.t('cal.import_ics_btn'))}</button>
              <button type="button" id="calExportIcsBtn" class="cal-btn cal-btn-sm" style="flex:1;">📤 ${this.escapeHtml(this.t('cal.export_ics_btn'))}</button>
            </div>
            <div class="cal-ai-box">
              <div class="cal-ai-title">✨ ${this.escapeHtml(this.t('cal.ai_box_title'))}</div>
              <button type="button" class="cal-ai-chip" data-ai-prompt="briefing">${this.escapeHtml(this.t('cal.ai_prompt_briefing'))}</button>
              <button type="button" class="cal-ai-chip" data-ai-prompt="free_slot">${this.escapeHtml(this.t('cal.ai_prompt_free_slot'))}</button>
              <button type="button" class="cal-ai-chip" data-ai-prompt="focus">${this.escapeHtml(this.t('cal.ai_prompt_focus'))}</button>
            </div>
          </aside>
          <section class="cal-main">
            <div class="cal-toolbar">
              <div class="cal-toolbar-group">
                <button type="button" id="calTodayBtn" class="cal-btn cal-btn-sm">${this.escapeHtml(this.t('cal.today_btn'))}</button>
                <button type="button" id="calPrevBtn" class="cal-btn cal-btn-sm">◀</button>
                <button type="button" id="calNextBtn" class="cal-btn cal-btn-sm">▶</button>
                <span class="cal-period-label">${this.escapeHtml(periodLabel)}</span>
              </div>
              <div class="cal-toolbar-group">
                <input type="search" id="calSearchInput" class="cal-search-input" value="${this.escapeHtml(this.searchQuery)}" placeholder="${this.escapeHtml(this.t('cal.search_ph'))}" />
                <div class="cal-view-tabs">
                  <button type="button" class="cal-view-tab ${this.view === 'month' ? 'active' : ''}" data-cal-view="month">${this.escapeHtml(this.t('cal.view_month'))}</button>
                  <button type="button" class="cal-view-tab ${this.view === 'week' ? 'active' : ''}" data-cal-view="week">${this.escapeHtml(this.t('cal.view_week'))}</button>
                  <button type="button" class="cal-view-tab ${this.view === 'day' ? 'active' : ''}" data-cal-view="day">${this.escapeHtml(this.t('cal.view_day'))}</button>
                  <button type="button" class="cal-view-tab ${this.view === 'agenda' ? 'active' : ''}" data-cal-view="agenda">${this.escapeHtml(this.t('cal.view_agenda'))}</button>
                </div>
              </div>
            </div>
            ${bannerHtml}
            <div class="cal-viewport">
              ${slotsBarHtml}
              ${viewportHtml}
            </div>
          </section>
          ${this.renderModal()}
        </div>
      `;
    }

    formatPeriodLabel() {
      const f = this.focusDate || new Date();
      const loc = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';
      try {
        if (this.view === 'month') {
          return f.toLocaleDateString(loc, { month: 'long', year: 'numeric' });
        }
        if (this.view === 'week') {
          const s = startOfWeekMonday(f);
          const e = new Date(s.getTime() + 6 * 86400 * 1000);
          return `${s.toLocaleDateString(loc, { day: 'numeric', month: 'short' })} – ${e.toLocaleDateString(loc, { day: 'numeric', month: 'short', year: 'numeric' })}`;
        }
        if (this.view === 'day') {
          return f.toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        }
        return `${this.t('cal.view_agenda')} · ${f.toLocaleDateString(loc, { month: 'long', year: 'numeric' })}`;
      } catch (e) {
        return toDateInputVal(f);
      }
    }

    renderMonthView(events) {
      const f = this.focusDate || new Date();
      const first = new Date(f.getFullYear(), f.getMonth(), 1);
      const gridStart = startOfWeekMonday(first);
      const today = new Date();
      const dows = [1, 2, 3, 4, 5, 6, 7].map(i => `<div class="cal-month-dow">${this.escapeHtml(this.t('cal.dow_' + i))}</div>`).join('');

      let cells = '';
      for (let i = 0; i < 42; i++) {
        const d = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
        const dayStartTs = Math.floor(new Date(d.getFullYear(), d.getMonth(), d.getDate(), 0, 0, 0).getTime() / 1000);
        const dayEndTs = dayStartTs + 86399;
        const dayEvs = events.filter(ev => ev.start_ts <= dayEndTs && ev.end_ts >= dayStartTs);
        const other = d.getMonth() !== f.getMonth();
        const isToday = isSameLocalDay(d, today);
        const shown = dayEvs.slice(0, 3).map(ev => {
          const timePrefix = ev.all_day ? '' : `${toTimeInputVal(new Date(ev.start_ts * 1000))} `;
          return `<div class="cal-ev-pill" data-ev-occ="${this.escapeHtml(ev.occurrence_id)}" style="background:${this.escapeHtml(ev.calendar_color || '#3b82f6')};" title="${this.escapeHtml(ev.title)}">${ev.is_recurring ? '🔁 ' : ''}${this.escapeHtml(timePrefix + ev.title)}</div>`;
        }).join('');
        const more = dayEvs.length > 3 ? `<div class="cal-ev-more">+${dayEvs.length - 3}</div>` : '';
        cells += `
          <div class="cal-month-cell ${other ? 'other-month' : ''} ${isToday ? 'is-today' : ''}" data-day-iso="${toDateInputVal(d)}">
            <span class="cal-day-num">${d.getDate()}</span>
            ${shown}
            ${more}
          </div>
        `;
      }
      return `<div class="cal-month-grid">${dows}${cells}</div>`;
    }

    renderWeekView(events) {
      const start = startOfWeekMonday(this.focusDate || new Date());
      const days = Array.from({ length: 7 }, (_, i) => new Date(start.getFullYear(), start.getMonth(), start.getDate() + i));
      return this.renderTimeGrid(days, events);
    }

    renderDayView(events) {
      const f = this.focusDate || new Date();
      return this.renderTimeGrid([new Date(f.getFullYear(), f.getMonth(), f.getDate())], events);
    }

    renderTimeGrid(days, events) {
      const loc = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';
      const today = new Date();
      const HOUR_PX = 48;

      // Determine visible hour bounds (default 07:00–22:00, auto-expanding if an event starts earlier or ends later)
      let startHour = 7;
      let endHour = 22;
      const dayTimedMap = new Map();
      const dayAllDayMap = new Map();
      let hasAnyAllDay = false;

      days.forEach(d => {
        const key = toDateInputVal(d);
        const dayStartTs = Math.floor(new Date(d.getFullYear(), d.getMonth(), d.getDate(), 0, 0, 0).getTime() / 1000);
        const dayEndTs = dayStartTs + 86400;
        const timed = [];
        const allDay = [];

        events.forEach(ev => {
          if (ev.end_ts <= dayStartTs || ev.start_ts >= dayEndTs) return;
          if (ev.all_day) {
            allDay.push(ev);
            hasAnyAllDay = true;
            return;
          }
          const clampedStart = Math.max(ev.start_ts, dayStartTs);
          const clampedEnd = Math.min(Math.max(ev.end_ts, ev.start_ts + 900), dayEndTs);
          const sMin = (clampedStart - dayStartTs) / 60;
          const eMin = Math.max(sMin + 15, (clampedEnd - dayStartTs) / 60);
          startHour = Math.min(startHour, Math.floor(sMin / 60));
          endHour = Math.max(endHour, Math.min(24, Math.ceil(eMin / 60)));
          timed.push({ ev, sMin, eMin });
        });

        // Compute side-by-side overlap columns for this day
        timed.sort((a, b) => (a.sMin - b.sMin) || ((b.eMin - b.sMin) - (a.eMin - a.sMin)));
        let cluster = [];
        let clusterEnd = -1;
        const flushCluster = () => {
          if (cluster.length === 0) return;
          const colEnds = [];
          cluster.forEach(item => {
            let colIdx = colEnds.findIndex(endM => endM <= item.sMin);
            if (colIdx === -1) {
              colIdx = colEnds.length;
              colEnds.push(item.eMin);
            } else {
              colEnds[colIdx] = item.eMin;
            }
            item.col = colIdx;
          });
          const totalCols = Math.max(1, colEnds.length);
          cluster.forEach(item => { item.totalCols = totalCols; });
          cluster = [];
          clusterEnd = -1;
        };
        timed.forEach(item => {
          if (cluster.length > 0 && item.sMin >= clusterEnd) {
            flushCluster();
          }
          cluster.push(item);
          clusterEnd = Math.max(clusterEnd, item.eMin);
        });
        flushCluster();

        dayTimedMap.set(key, timed);
        dayAllDayMap.set(key, allDay);
      });

      const totalHours = Math.max(1, endHour - startHour);
      const totalHeightPx = totalHours * HOUR_PX;
      const colTemplate = `54px repeat(${days.length}, minmax(0, 1fr))`;

      const hdrCols = days.map(d => {
        const lbl = d.toLocaleDateString(loc, { weekday: 'short', day: 'numeric' });
        const isTd = isSameLocalDay(d, today);
        return `<div class="cal-tg-day-hdr ${isTd ? 'is-today' : ''}">${this.escapeHtml(lbl)}</div>`;
      }).join('');

      const allDayRowHtml = hasAnyAllDay
        ? `<div class="cal-tg-allday-row" style="grid-template-columns:${colTemplate};">
             <div class="cal-tg-allday-lbl">${this.escapeHtml(this.t('cal.all_day'))}</div>
             ${days.map(d => {
               const items = dayAllDayMap.get(toDateInputVal(d)) || [];
               return `<div class="cal-tg-allday-cell">${items.map(ev =>
                 `<div class="cal-ev-pill" data-ev-occ="${this.escapeHtml(ev.occurrence_id)}" style="background:${this.escapeHtml(ev.calendar_color || '#3b82f6')};" title="${this.escapeHtml(ev.title)}">${ev.is_recurring ? '🔁 ' : ''}${this.escapeHtml(ev.title)}</div>`
               ).join('')}</div>`;
             }).join('')}
           </div>`
        : '';

      let axisHtml = '';
      for (let h = startHour; h < endHour; h++) {
        axisHtml += `<div class="cal-tg-hour-lbl" style="height:${HOUR_PX}px;">${pad2(h)}:00</div>`;
      }

      const nowMin = today.getHours() * 60 + today.getMinutes();
      const showNowLine = nowMin >= startHour * 60 && nowMin <= endHour * 60;
      const nowTopPx = Math.round(((nowMin - startHour * 60) / 60) * HOUR_PX);

      const dayColsHtml = days.map(d => {
        const key = toDateInputVal(d);
        const isTd = isSameLocalDay(d, today);
        let slotsHtml = '';
        for (let h = startHour; h < endHour; h++) {
          slotsHtml += `<div class="cal-time-slot-cell" style="height:${HOUR_PX}px;" data-day-iso="${key}" data-hour="${h}"></div>`;
        }

        const timed = dayTimedMap.get(key) || [];
        const blocksHtml = timed.map(({ ev, sMin, eMin, col, totalCols }) => {
          const topPx = Math.max(0, Math.round(((sMin - startHour * 60) / 60) * HOUR_PX));
          const rawHeightPx = Math.round(((eMin - sMin) / 60) * HOUR_PX) - 2;
          const heightPx = Math.max(22, Math.min(totalHeightPx - topPx - 1, rawHeightPx));
          const leftPct = (col * 100) / totalCols;
          const widthPct = 100 / totalCols;
          const startLbl = toTimeInputVal(new Date(ev.start_ts * 1000));
          const endLbl = toTimeInputVal(new Date(ev.end_ts * 1000));
          const compact = heightPx < 38;
          const showLoc = heightPx >= 58 && ev.location;
          const bg = this.escapeHtml(ev.calendar_color || '#3b82f6');
          const tooltip = `${startLbl} – ${endLbl} · ${ev.title}${ev.location ? ' (' + ev.location + ')' : ''}`;

          return `
            <div class="cal-time-ev ${compact ? 'is-compact' : ''}"
                 data-ev-occ="${this.escapeHtml(ev.occurrence_id)}"
                 style="top:${topPx}px;height:${heightPx}px;left:calc(${leftPct.toFixed(2)}% + 2px);width:calc(${widthPct.toFixed(2)}% - 4px);background:${bg};"
                 title="${this.escapeHtml(tooltip)}">
              ${compact
                ? `<div class="cal-time-ev-inline">${ev.is_recurring ? '🔁 ' : ''}<span>${this.escapeHtml(startLbl)}</span> <strong>${this.escapeHtml(ev.title)}</strong></div>`
                : `<div class="cal-time-ev-title">${ev.is_recurring ? '🔁 ' : ''}${this.escapeHtml(ev.title)}</div>
                   <div class="cal-time-ev-meta">${this.escapeHtml(startLbl)} – ${this.escapeHtml(endLbl)}</div>
                   ${showLoc ? `<div class="cal-time-ev-loc">📍 ${this.escapeHtml(ev.location)}</div>` : ''}`}
            </div>
          `;
        }).join('');

        const nowLineHtml = (isTd && showNowLine)
          ? `<div class="cal-tg-now-line" style="top:${nowTopPx}px;"></div>`
          : '';

        return `
          <div class="cal-tg-day-col ${isTd ? 'is-today' : ''}" style="height:${totalHeightPx}px;">
            ${slotsHtml}
            ${nowLineHtml}
            ${blocksHtml}
          </div>
        `;
      }).join('');

      return `
        <div class="cal-timegrid">
          <div class="cal-tg-header" style="grid-template-columns:${colTemplate};">
            <div class="cal-tg-corner"></div>
            ${hdrCols}
          </div>
          ${allDayRowHtml}
          <div class="cal-tg-body" style="grid-template-columns:${colTemplate};">
            <div class="cal-tg-axis" style="height:${totalHeightPx}px;">${axisHtml}</div>
            ${dayColsHtml}
          </div>
        </div>
      `;
    }

    renderAgendaView(events) {
      if (!events || events.length === 0) {
        return `<div class="cal-empty-msg">📅 ${this.escapeHtml(this.t('cal.no_events'))}</div>`;
      }
      const loc = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';
      const byDay = new Map();
      events.forEach(ev => {
        const d = new Date(ev.start_ts * 1000);
        const key = toDateInputVal(d);
        if (!byDay.has(key)) byDay.set(key, { date: d, items: [] });
        byDay.get(key).items.push(ev);
      });

      const groupsHtml = Array.from(byDay.values()).map(grp => {
        const dayHdr = grp.date.toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long' });
        const rowsHtml = grp.items.map(ev => {
          const timeLbl = ev.all_day
            ? this.t('cal.all_day')
            : `${toTimeInputVal(new Date(ev.start_ts * 1000))} – ${toTimeInputVal(new Date(ev.end_ts * 1000))}`;
          const vfsBtn = ev.vfs_path
            ? `<button type="button" class="cal-btn cal-btn-sm cal-open-vfs-btn" data-vfs-path="${this.escapeHtml(ev.vfs_path)}" style="margin-top:4px;">📄 ${this.escapeHtml(ev.vfs_path)}</button>`
            : '';
          return `
            <div class="cal-agenda-item" data-ev-occ="${this.escapeHtml(ev.occurrence_id)}">
              <div class="cal-agenda-bar" style="background:${this.escapeHtml(ev.calendar_color || '#3b82f6')};"></div>
              <div class="cal-agenda-time">${this.escapeHtml(timeLbl)}</div>
              <div style="flex:1;min-width:0;">
                <div style="font-weight:700;">${ev.is_recurring ? '🔁 ' : ''}${ev.reminder_minutes > 0 ? '🔔 ' : ''}${this.escapeHtml(ev.title)}</div>
                <div style="font-size:0.75rem;color:var(--text-muted);margin-top:2px;">
                  ${this.escapeHtml(ev.calendar_name)}${ev.location ? ` · 📍 ${this.escapeHtml(ev.location)}` : ''}
                </div>
                ${ev.description ? `<div style="font-size:0.77rem;margin-top:3px;opacity:0.88;">${this.escapeHtml(ev.description.slice(0, 180))}</div>` : ''}
                ${vfsBtn}
              </div>
            </div>
          `;
        }).join('');
        return `<div class="cal-agenda-day"><div class="cal-agenda-day-hdr">${this.escapeHtml(dayHdr)}</div>${rowsHtml}</div>`;
      }).join('');

      return `<div class="cal-agenda-list">${groupsHtml}</div>`;
    }

    renderModal() {
      if (!this.modalMode || !this.modalData) return '';

      if (this.modalMode === 'event') {
        const d = this.modalData;
        const writable = this.getWritableCalendars();
        const calOpts = (d.readonly ? this.calendars : writable).map(c =>
          `<option value="${c.id}" ${Number(c.id) === Number(d.calendar_id) ? 'selected' : ''}>${this.escapeHtml(c.name)}</option>`
        ).join('');
        const dis = d.readonly ? 'disabled' : '';
        return `
          <div class="cal-modal-backdrop" id="calModalBackdrop">
            <form class="cal-modal" id="calEventForm">
              <h3 style="margin:0;">📅 ${this.escapeHtml(this.t(d.id ? 'cal.modal_event_edit' : 'cal.modal_event_new'))}</h3>
              <label class="cal-field">
                <span>${this.escapeHtml(this.t('cal.field_title'))}</span>
                <input type="text" id="calEvTitle" value="${this.escapeHtml(d.title)}" placeholder="${this.escapeHtml(this.t('cal.field_title_ph'))}" required ${dis} />
              </label>
              <div class="cal-form-grid">
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_calendar'))}</span>
                  <select id="calEvCalId" ${dis}>${calOpts}</select>
                </label>
                <label style="display:flex;align-items:center;gap:7px;font-size:0.8rem;margin-top:16px;cursor:pointer;">
                  <input type="checkbox" id="calEvAllDay" ${d.all_day ? 'checked' : ''} ${dis} />
                  <span>${this.escapeHtml(this.t('cal.field_all_day'))}</span>
                </label>
              </div>
              <div class="cal-form-grid">
                <label class="cal-field"><span>${this.escapeHtml(this.t('cal.field_start_date'))}</span><input type="date" id="calEvStartDate" value="${this.escapeHtml(d.start_date)}" required ${dis} /></label>
                <label class="cal-field"><span>${this.escapeHtml(this.t('cal.field_start_time'))}</span><input type="time" id="calEvStartTime" value="${this.escapeHtml(d.start_time)}" ${dis} /></label>
                <label class="cal-field"><span>${this.escapeHtml(this.t('cal.field_end_date'))}</span><input type="date" id="calEvEndDate" value="${this.escapeHtml(d.end_date)}" required ${dis} /></label>
                <label class="cal-field"><span>${this.escapeHtml(this.t('cal.field_end_time'))}</span><input type="time" id="calEvEndTime" value="${this.escapeHtml(d.end_time)}" ${dis} /></label>
              </div>
              <div class="cal-form-grid">
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_recurrence'))}</span>
                  <select id="calEvRecFreq" ${dis}>
                    <option value="" ${!d.rec_freq ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rec_none'))}</option>
                    <option value="DAILY" ${d.rec_freq === 'DAILY' ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rec_daily'))}</option>
                    <option value="WEEKLY" ${d.rec_freq === 'WEEKLY' ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rec_weekly'))}</option>
                    <option value="MONTHLY" ${d.rec_freq === 'MONTHLY' ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rec_monthly'))}</option>
                    <option value="YEARLY" ${d.rec_freq === 'YEARLY' ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rec_yearly'))}</option>
                  </select>
                </label>
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_rec_count'))}</span>
                  <input type="number" id="calEvRecCount" min="1" max="365" value="${this.escapeHtml(d.rec_count)}" ${dis} />
                </label>
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_reminder'))}</span>
                  <select id="calEvReminder" ${dis}>
                    <option value="0" ${d.reminder_minutes === 0 ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rem_none'))}</option>
                    <option value="10" ${d.reminder_minutes === 10 ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rem_10m'))}</option>
                    <option value="15" ${d.reminder_minutes === 15 ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rem_15m'))}</option>
                    <option value="30" ${d.reminder_minutes === 30 ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rem_30m'))}</option>
                    <option value="60" ${d.reminder_minutes === 60 ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rem_1h'))}</option>
                    <option value="1440" ${d.reminder_minutes === 1440 ? 'selected' : ''}>${this.escapeHtml(this.t('cal.rem_1d'))}</option>
                  </select>
                </label>
              </div>
              <div class="cal-form-grid">
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_location'))}</span>
                  <input type="text" id="calEvLocation" value="${this.escapeHtml(d.location)}" placeholder="${this.escapeHtml(this.t('cal.field_location_ph'))}" ${dis} />
                </label>
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_vfs_path'))}</span>
                  <div style="display:flex;gap:5px;">
                    <input type="text" id="calEvVfsPath" value="${this.escapeHtml(d.vfs_path)}" style="flex:1;" ${dis} />
                    ${!d.readonly ? `<button type="button" id="calPickVfsBtn" class="cal-btn cal-btn-sm">📎 ${this.escapeHtml(this.t('cal.pick_vfs_btn'))}</button>` : ''}
                  </div>
                </label>
              </div>
              <label class="cal-field">
                <span>${this.escapeHtml(this.t('cal.field_description'))}</span>
                <textarea id="calEvDesc" rows="3" ${dis}>${this.escapeHtml(d.description)}</textarea>
              </label>
              <div class="cal-modal-actions">
                <div>
                  ${d.id && !d.readonly ? `<button type="button" id="calDeleteEvBtn" class="cal-btn cal-btn-danger">🗑️ ${this.escapeHtml(this.t('cal.delete_btn'))}</button>` : ''}
                </div>
                <div style="display:flex;gap:8px;">
                  <button type="button" id="calCloseModalBtn" class="cal-btn">${this.escapeHtml(this.t('cal.cancel_btn'))}</button>
                  ${!d.readonly ? `<button type="submit" class="cal-btn cal-btn-primary">💾 ${this.escapeHtml(this.t('cal.save_btn'))}</button>` : ''}
                </div>
              </div>
            </form>
          </div>
        `;
      }

      if (this.modalMode === 'calendar') {
        const c = this.modalData;
        const bCfg = c.booking_config || { duration_min: 30, work_start_hour: 9, work_end_hour: 18 };
        const origin = (window.location && window.location.origin) ? window.location.origin : '';
        const basePath = (window.location && window.location.pathname) ? window.location.pathname.replace(/\/[^/]*$/, '') : '';
        const feedUrl = c.feed_token ? `${origin}${basePath}/cal/${c.feed_token}.ics` : '';
        const bookUrl = c.booking_token ? `${origin}${basePath}/book/${c.booking_token}` : '';

        const userOpts = (this.shareTargets.users || []).map(u => `<option value="user:${u.id}">👤 ${this.escapeHtml(u.display_name)} (@${this.escapeHtml(u.username)})</option>`).join('');
        const groupOpts = (this.shareTargets.groups || []).map(g => `<option value="group:${g.id}">👥 ${this.escapeHtml(g.name)}</option>`).join('');
        const sharesRows = (c.shares || []).map(s => `
          <div style="display:flex;align-items:center;justify-content:space-between;padding:4px 8px;border-radius:6px;background:rgba(148,163,184,0.1);font-size:0.78rem;">
            <span>${s.target_type === 'group' ? '👥' : '👤'} #${s.target_id} (${this.escapeHtml(s.permission)})</span>
            <button type="button" class="cal-btn cal-btn-sm cal-btn-danger cal-unshare-btn" data-share-id="${s.id}">${this.escapeHtml(this.t('cal.share_revoke_btn'))}</button>
          </div>
        `).join('');

        return `
          <div class="cal-modal-backdrop" id="calModalBackdrop">
            <form class="cal-modal" id="calCalendarForm">
              <h3 style="margin:0;">⚙️ ${this.escapeHtml(this.t(c.id ? 'cal.modal_cal_edit' : 'cal.modal_cal_new'))}</h3>
              <div class="cal-form-grid">
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_cal_name'))}</span>
                  <input type="text" id="calNameInput" value="${this.escapeHtml(c.name)}" required />
                </label>
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_cal_color'))}</span>
                  <input type="color" id="calColorInput" value="${this.escapeHtml(c.color || '#3b82f6')}" style="height:36px;padding:2px;" />
                </label>
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_cal_tz'))}</span>
                  <input type="text" id="calTzInput" value="${this.escapeHtml(c.timezone || 'Europe/Paris')}" />
                </label>
              </div>

              <div style="padding-top:8px;border-top:1px solid var(--border-color);">
                <div style="font-weight:700;font-size:0.8rem;margin-bottom:6px;">🔗 ${this.escapeHtml(this.t('cal.links_title'))}</div>
                <label style="display:flex;align-items:center;gap:7px;font-size:0.8rem;cursor:pointer;margin-bottom:8px;">
                  <input type="checkbox" id="calBookingEnabled" ${c.booking_enabled ? 'checked' : ''} />
                  <span>${this.escapeHtml(this.t('cal.booking_enable_label'))}</span>
                </label>
                <div class="cal-form-grid">
                  <label class="cal-field"><span>${this.escapeHtml(this.t('cal.booking_duration_label'))}</span><input type="number" id="calBookDur" min="15" max="240" step="15" value="${Number(bCfg.duration_min) || 30}" /></label>
                  <label class="cal-field"><span>${this.escapeHtml(this.t('cal.booking_hours_label'))}</span>
                    <div style="display:flex;gap:5px;">
                      <input type="number" id="calBookStartH" min="0" max="22" value="${Number(bCfg.work_start_hour) || 9}" style="width:50%;" />
                      <input type="number" id="calBookEndH" min="1" max="24" value="${Number(bCfg.work_end_hour) || 18}" style="width:50%;" />
                    </div>
                  </label>
                </div>
                ${c.id && feedUrl ? `
                  <div class="cal-field" style="margin-top:8px;">
                    <span>${this.escapeHtml(this.t('cal.feed_url_label'))}</span>
                    <div style="display:flex;gap:5px;">
                      <input type="text" readonly value="${this.escapeHtml(feedUrl)}" style="flex:1;font-family:monospace;font-size:0.74rem;" />
                      <button type="button" class="cal-btn cal-btn-sm" id="calCopyFeedBtn">📋 ${this.escapeHtml(this.t('cal.copy_btn'))}</button>
                    </div>
                  </div>
                ` : ''}
                ${c.id && c.booking_enabled && bookUrl ? `
                  <div class="cal-field" style="margin-top:6px;">
                    <span>${this.escapeHtml(this.t('cal.booking_url_label'))}</span>
                    <div style="display:flex;gap:5px;">
                      <input type="text" readonly value="${this.escapeHtml(bookUrl)}" style="flex:1;font-family:monospace;font-size:0.74rem;" />
                      <button type="button" class="cal-btn cal-btn-sm" id="calCopyBookBtn">📋 ${this.escapeHtml(this.t('cal.copy_btn'))}</button>
                    </div>
                  </div>
                ` : ''}
                ${c.id ? `<button type="button" id="calRotateTokensBtn" class="cal-btn cal-btn-sm" style="margin-top:6px;">🔄 ${this.escapeHtml(this.t('cal.rotate_btn'))}</button>` : ''}
              </div>

              ${c.id ? `
                <div style="padding-top:8px;border-top:1px solid var(--border-color);">
                  <div style="font-weight:700;font-size:0.8rem;margin-bottom:6px;">👥 ${this.escapeHtml(this.t('cal.sharing_title'))}</div>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px;">
                    <select id="calShareTargetSel" style="flex:1;padding:6px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-card);color:inherit;">
                      ${userOpts}${groupOpts}
                    </select>
                    <select id="calSharePermSel" style="padding:6px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-card);color:inherit;">
                      <option value="read">${this.escapeHtml(this.t('cal.share_perm_read'))}</option>
                      <option value="write">${this.escapeHtml(this.t('cal.share_perm_write'))}</option>
                    </select>
                    <button type="button" id="calShareAddBtn" class="cal-btn cal-btn-sm">${this.escapeHtml(this.t('cal.share_add_btn'))}</button>
                  </div>
                  <div style="display:flex;flex-direction:column;gap:4px;">${sharesRows}</div>
                </div>
              ` : ''}

              <div class="cal-modal-actions">
                <div>
                  ${c.id && this.calendars.filter(x => x.access === 'owner').length > 1 ? `<button type="button" id="calDeleteCalBtn" class="cal-btn cal-btn-danger">🗑️ ${this.escapeHtml(this.t('cal.delete_btn'))}</button>` : ''}
                </div>
                <div style="display:flex;gap:8px;">
                  <button type="button" id="calCloseModalBtn" class="cal-btn">${this.escapeHtml(this.t('cal.cancel_btn'))}</button>
                  <button type="submit" class="cal-btn cal-btn-primary">💾 ${this.escapeHtml(this.t('cal.save_btn'))}</button>
                </div>
              </div>
            </form>
          </div>
        `;
      }

      if (this.modalMode === 'import_ics') {
        const writable = this.getWritableCalendars();
        const calOpts = writable.map(c =>
          `<option value="${c.id}" ${Number(c.id) === Number(this.modalData.calendar_id) ? 'selected' : ''}>${this.escapeHtml(c.name)}</option>`
        ).join('');
        return `
          <div class="cal-modal-backdrop" id="calModalBackdrop">
            <form class="cal-modal" id="calImportForm">
              <h3 style="margin:0;">📥 ${this.escapeHtml(this.t('cal.ics_import_title'))}</h3>
              <p style="margin:0;font-size:0.8rem;color:var(--text-muted);">${this.escapeHtml(this.t('cal.ics_import_prompt'))}</p>
              <label class="cal-field">
                <span>${this.escapeHtml(this.t('cal.field_calendar'))}</span>
                <select id="calImportCalId">${calOpts}</select>
              </label>
              <button type="button" id="calPickIcsVfsBtn" class="cal-btn">📁 ${this.escapeHtml(this.t('cal.ics_pick_vfs_btn'))}</button>
              <label class="cal-field">
                <span>VCALENDAR (.ics)</span>
                <textarea id="calImportIcsText" rows="7" placeholder="BEGIN:VCALENDAR&#10;...">${this.escapeHtml(this.modalData.ics || '')}</textarea>
              </label>
              <div class="cal-modal-actions">
                <span></span>
                <div style="display:flex;gap:8px;">
                  <button type="button" id="calCloseModalBtn" class="cal-btn">${this.escapeHtml(this.t('cal.cancel_btn'))}</button>
                  <button type="submit" class="cal-btn cal-btn-primary">📥 ${this.escapeHtml(this.t('cal.ics_import_submit'))}</button>
                </div>
              </div>
            </form>
          </div>
        `;
      }

      return '';
    }

    bindEvents(container) {
      const root = container
        || document.getElementById(`${this.id}BodyContent`)
        || document.getElementById(`${this.id}AppContainer`)
        || (this.window && this.window.bodyEl);
      if (!root) return;

      const byId = (id) => root.querySelector('#' + id);
      if (byId('calNewEventBtn')) byId('calNewEventBtn').addEventListener('click', () => this.openEventModal(null));
      if (byId('calNewCalBtn')) byId('calNewCalBtn').addEventListener('click', () => this.openCalendarModal(null));
      if (byId('calImportIcsBtn')) byId('calImportIcsBtn').addEventListener('click', () => this.openImportModal());
      if (byId('calExportIcsBtn')) byId('calExportIcsBtn').addEventListener('click', () => this.exportDefaultIcs(0));
      if (byId('calTodayBtn')) byId('calTodayBtn').addEventListener('click', () => { this.focusDate = new Date(); this.loadEvents(true); });
      if (byId('calPrevBtn')) byId('calPrevBtn').addEventListener('click', () => this.navigate(-1));
      if (byId('calNextBtn')) byId('calNextBtn').addEventListener('click', () => this.navigate(1));
      if (byId('calDismissBannerBtn')) byId('calDismissBannerBtn').addEventListener('click', () => { this.copilotBanner = null; this.render(); });
      if (byId('calClearSlotsBtn')) byId('calClearSlotsBtn').addEventListener('click', () => { this.highlightedSlots = []; this.render(); });

      const searchEl = byId('calSearchInput');
      if (searchEl) {
        searchEl.addEventListener('input', () => {
          this.searchQuery = searchEl.value;
          this.render();
          const re = root.querySelector('#calSearchInput');
          if (re) { re.focus(); re.setSelectionRange(re.value.length, re.value.length); }
        });
      }

      root.querySelectorAll('[data-cal-view]').forEach(btn => {
        btn.addEventListener('click', () => this.setView(btn.dataset.calView));
      });
      root.querySelectorAll('.cal-vis-chk').forEach(chk => {
        chk.addEventListener('change', () => {
          const cid = Number(chk.dataset.calId);
          if (chk.checked) this.hiddenCalendarIds.delete(cid);
          else this.hiddenCalendarIds.add(cid);
          this.render();
        });
      });
      root.querySelectorAll('.cal-edit-cal-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const cal = this.calendars.find(c => Number(c.id) === Number(btn.dataset.calId));
          if (cal) this.openCalendarModal(cal);
        });
      });
      root.querySelectorAll('[data-ai-prompt]').forEach(btn => {
        btn.addEventListener('click', () => {
          const key = btn.dataset.aiPrompt;
          if (key === 'briefing') this.askCompagnon(this.t('cal.ai_msg_briefing'));
          else if (key === 'free_slot') this.askCompagnon(this.t('cal.ai_msg_free_slot'));
          else if (key === 'focus') this.askCompagnon(this.t('cal.ai_msg_focus'));
        });
      });
      root.querySelectorAll('[data-book-slot]').forEach(btn => {
        btn.addEventListener('click', () => {
          const slot = this.highlightedSlots[Number(btn.dataset.bookSlot)];
          if (slot) {
            const sd = new Date(Number(slot.start_ts) * 1000);
            this.openEventModal(null, sd, sd.getHours(), Number(slot.end_ts));
          }
        });
      });
      root.querySelectorAll('[data-ev-occ]').forEach(el => {
        el.addEventListener('click', (e) => {
          if (e.target.closest('.cal-open-vfs-btn')) return;
          e.stopPropagation();
          const occ = this.events.find(x => String(x.occurrence_id) === String(el.dataset.evOcc));
          if (occ) this.openEventModal(occ);
        });
      });
      root.querySelectorAll('.cal-open-vfs-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const p = btn.dataset.vfsPath;
          if (p && window.sys && window.sys.appManager && typeof window.sys.appManager.openFile === 'function') {
            window.sys.appManager.openFile({ path: p, name: p.split('/').pop() || p });
          }
        });
      });
      root.querySelectorAll('.cal-month-cell, .cal-time-slot-cell').forEach(cell => {
        cell.addEventListener('click', () => {
          const iso = cell.dataset.dayIso;
          if (!iso) return;
          const [y, m, d] = iso.split('-').map(Number);
          const hour = cell.dataset.hour !== undefined ? Number(cell.dataset.hour) : 9;
          this.openEventModal(null, new Date(y, m - 1, d), hour);
        });
      });

      // Modal bindings
      const closeModal = () => { this.modalMode = null; this.modalData = null; this.render(); };
      if (byId('calCloseModalBtn')) byId('calCloseModalBtn').addEventListener('click', closeModal);
      if (byId('calModalBackdrop')) {
        byId('calModalBackdrop').addEventListener('click', (e) => {
          if (e.target.id === 'calModalBackdrop') closeModal();
        });
      }

      if (byId('calPickVfsBtn')) {
        byId('calPickVfsBtn').addEventListener('click', async () => {
          if (window.sys && typeof window.sys.pickFile === 'function') {
            const picked = await window.sys.pickFile({ allowLocalFallback: false });
            if (picked && picked.path && byId('calEvVfsPath')) {
              byId('calEvVfsPath').value = picked.path;
            }
          }
        });
      }

      if (byId('calEventForm')) {
        byId('calEventForm').addEventListener('submit', async (e) => {
          e.preventDefault();
          const allDay = Boolean(byId('calEvAllDay')?.checked);
          const sTs = parseLocalDateTime(byId('calEvStartDate')?.value, allDay ? '00:00' : byId('calEvStartTime')?.value);
          const eTs = parseLocalDateTime(byId('calEvEndDate')?.value, allDay ? '23:59' : byId('calEvEndTime')?.value);
          const freq = byId('calEvRecFreq')?.value || '';
          const cnt = byId('calEvRecCount')?.value.trim() || '';
          const rrule = freq ? (`FREQ=${freq}` + (cnt ? `;COUNT=${cnt}` : '')) : '';

          const res = await this.api.post('calendar_save_event', {
            id: this.modalData.id || 0,
            calendar_id: Number(byId('calEvCalId')?.value || 0),
            title: byId('calEvTitle')?.value.trim() || '',
            all_day: allDay,
            start_ts: sTs,
            end_ts: eTs,
            rrule,
            reminder_minutes: Number(byId('calEvReminder')?.value || 0),
            location: byId('calEvLocation')?.value.trim() || '',
            vfs_path: byId('calEvVfsPath')?.value.trim() || '',
            description: byId('calEvDesc')?.value || ''
          });
          if (res && res.success) {
            const conflictsCnt = Array.isArray(res.conflicts) ? res.conflicts.length : 0;
            if (this.toast) {
              if (conflictsCnt > 0) this.toast.warning(this.t('cal.event_saved_conflict_toast', { count: conflictsCnt }));
              else this.toast.success(this.t('cal.event_saved_toast'));
            }
            this.modalMode = null;
            this.modalData = null;
            await this.loadEvents(true);
          } else if (this.toast) {
            this.toast.error((res && res.error) || this.t('cal.error_generic'));
          }
        });
      }

      if (byId('calDeleteEvBtn')) {
        byId('calDeleteEvBtn').addEventListener('click', async () => {
          const ok = this.dialog
            ? await this.dialog.confirm({ title: this.t('cal.delete_btn'), message: this.t('cal.delete_event_confirm'), danger: true })
            : window.confirm(this.t('cal.delete_event_confirm'));
          if (!ok) return;
          const res = await this.api.post('calendar_delete_event', { id: this.modalData.id });
          if (res && res.success) {
            if (this.toast) this.toast.success(this.t('cal.event_deleted_toast'));
            closeModal();
            await this.loadEvents(true);
          }
        });
      }

      if (byId('calCalendarForm')) {
        byId('calCalendarForm').addEventListener('submit', async (e) => {
          e.preventDefault();
          const res = await this.api.post('calendar_save_calendar', {
            id: this.modalData.id || 0,
            name: byId('calNameInput')?.value.trim() || '',
            color: byId('calColorInput')?.value || '#3b82f6',
            timezone: byId('calTzInput')?.value.trim() || 'Europe/Paris',
            booking_enabled: Boolean(byId('calBookingEnabled')?.checked),
            booking_config: {
              duration_min: Number(byId('calBookDur')?.value || 30),
              work_start_hour: Number(byId('calBookStartH')?.value || 9),
              work_end_hour: Number(byId('calBookEndH')?.value || 18)
            }
          });
          if (res && res.success) {
            if (this.toast) this.toast.success(this.t('cal.cal_saved_toast'));
            closeModal();
            await this.loadAll();
          } else if (this.toast) {
            this.toast.error((res && res.error) || this.t('cal.error_generic'));
          }
        });
      }

      if (byId('calDeleteCalBtn')) {
        byId('calDeleteCalBtn').addEventListener('click', async () => {
          const ok = this.dialog
            ? await this.dialog.confirm({ title: this.t('cal.delete_btn'), message: this.t('cal.delete_cal_confirm'), danger: true })
            : window.confirm(this.t('cal.delete_cal_confirm'));
          if (!ok) return;
          const res = await this.api.post('calendar_delete_calendar', { id: this.modalData.id });
          if (res && res.success) {
            if (this.toast) this.toast.success(this.t('cal.cal_deleted_toast'));
            closeModal();
            await this.loadAll();
          }
        });
      }

      if (byId('calCopyFeedBtn')) {
        byId('calCopyFeedBtn').addEventListener('click', () => {
          const inp = byId('calCopyFeedBtn').previousElementSibling;
          if (inp && inp.value) this.copyText(inp.value);
        });
      }
      if (byId('calCopyBookBtn')) {
        byId('calCopyBookBtn').addEventListener('click', () => {
          const inp = byId('calCopyBookBtn').previousElementSibling;
          if (inp && inp.value) this.copyText(inp.value);
        });
      }
      if (byId('calRotateTokensBtn')) {
        byId('calRotateTokensBtn').addEventListener('click', async () => {
          const res = await this.api.post('calendar_rotate_tokens', { calendar_id: this.modalData.id, which: 'both' });
          if (res && res.success && res.calendar) {
            if (this.toast) this.toast.success(this.t('cal.rotated_toast'));
            await this.loadAll();
            const refreshed = this.calendars.find(c => Number(c.id) === Number(res.calendar.id));
            if (refreshed) this.openCalendarModal(refreshed);
          }
        });
      }
      if (byId('calShareAddBtn')) {
        byId('calShareAddBtn').addEventListener('click', async () => {
          const val = byId('calShareTargetSel')?.value || '';
          const [tType, tId] = val.split(':');
          if (!tType || !tId) return;
          const res = await this.api.post('calendar_share_calendar', {
            calendar_id: this.modalData.id,
            target_type: tType,
            target_id: Number(tId),
            permission: byId('calSharePermSel')?.value || 'read'
          });
          if (res && res.success) {
            if (this.toast) this.toast.success(this.t('cal.share_added_toast'));
            await this.loadAll();
            const refreshed = this.calendars.find(c => Number(c.id) === Number(this.modalData.id));
            if (refreshed) this.openCalendarModal(refreshed);
          }
        });
      }
      root.querySelectorAll('.cal-unshare-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const res = await this.api.post('calendar_unshare_calendar', { share_id: Number(btn.dataset.shareId) });
          if (res && res.success) {
            if (this.toast) this.toast.success(this.t('cal.share_revoked_toast'));
            await this.loadAll();
            const refreshed = this.calendars.find(c => Number(c.id) === Number(this.modalData.id));
            if (refreshed) this.openCalendarModal(refreshed);
          }
        });
      });

      if (byId('calPickIcsVfsBtn')) {
        byId('calPickIcsVfsBtn').addEventListener('click', async () => {
          if (window.sys && typeof window.sys.pickFile === 'function') {
            const picked = await window.sys.pickFile({ accept: '.ics', allowLocalFallback: false });
            if (picked && picked.path) {
              closeModal();
              await this.importIcsFromVfsPath(picked.path);
            }
          }
        });
      }
      if (byId('calImportForm')) {
        byId('calImportForm').addEventListener('submit', async (e) => {
          e.preventDefault();
          const ics = byId('calImportIcsText')?.value || '';
          const calId = Number(byId('calImportCalId')?.value || 0);
          const res = await this.api.post('calendar_import_ics', { calendar_id: calId, ics });
          if (res && res.success) {
            if (this.toast) this.toast.success(this.t('cal.ics_imported_toast', { count: res.imported || 0 }));
            closeModal();
            await this.loadEvents(true);
          } else if (this.toast) {
            this.toast.error((res && res.error) || this.t('cal.error_generic'));
          }
        });
      }
    }

    // =========================================================================
    // COMPAGNON-FIRST AI AGENT CONTRACT (Standard Checkers / Lot 0)
    // =========================================================================

    isWindowOpen() {
      return Boolean(this.window);
    }

    _resolveEventByShortOrRealId(rawId) {
      const s = String(rawId || '').trim();
      const filtered = this.getFilteredEvents();
      const mShort = s.match(/^e(\d+)$/i);
      if (mShort) {
        const idx = parseInt(mShort[1], 10) - 1;
        return filtered[idx] || null;
      }
      const numId = parseInt(s, 10);
      if (numId > 0) {
        return filtered.find(e => Number(e.id) === numId) || this.events.find(e => Number(e.id) === numId) || null;
      }
      return null;
    }

    getAgentContext() {
      const filtered = this.getFilteredEvents();
      const now = new Date();
      const userTz = getBrowserTimezone();
      const utcOff = formatUtcOffset(now);
      const loc = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';
      const nowHuman = `${now.toLocaleDateString(loc, { weekday: 'long', year: 'numeric', month: 'short', day: 'numeric' })}, ${toTimeInputVal(now)} (${userTz}, UTC${utcOff})`;
      return {
        app_id: 'calendar',
        window_id: this.window ? this.window.id : null,
        user_timezone: userTz,
        utc_offset: utcOff,
        current_local_datetime: nowHuman,
        timezone_note: 'All start_local / end_local / local_display values are already in the user\'s browser timezone. Always report times in user_timezone, never shift to UTC.',
        view: this.view,
        focus_date: toDateInputVal(this.focusDate || now),
        search_query: this.searchQuery || '',
        calendars: this.calendars.slice(0, 15).map((c, idx) => ({
          short_id: `c${idx + 1}`,
          id: c.id,
          name: c.name,
          access: c.access,
          timezone: c.timezone || userTz,
          visible: !this.hiddenCalendarIds.has(Number(c.id))
        })),
        visible_events_count: filtered.length,
        visible_events: filtered.slice(0, 25).map((ev, idx) => {
          const sDt = new Date(Number(ev.start_ts) * 1000);
          const eDt = new Date(Number(ev.end_ts) * 1000);
          return {
            short_id: `e${idx + 1}`,
            id: ev.id,
            calendar_id: ev.calendar_id,
            calendar_name: ev.calendar_name,
            title: ev.title,
            start_local: formatLocalIso(sDt),
            end_local: formatLocalIso(eDt),
            local_display: formatLocalDisplay(ev.start_ts, ev.end_ts, Boolean(ev.all_day)),
            all_day: Boolean(ev.all_day),
            rrule: ev.rrule || '',
            location: ev.location || '',
            vfs_path: ev.vfs_path || ''
          };
        }),
        highlighted_free_slots: this.highlightedSlots.slice(0, 10)
      };
    }

    getAgentTools() {
      return [
        {
          name: 'get_state',
          description: 'Reads the current open Calendar window state (active view, date, calendars c1..cN, visible events e1..eN, and highlighted free slots).',
          risk: 'read',
          parameters: { type: 'object', properties: {} }
        },
        {
          name: 'navigate_view',
          description: 'Switches the Calendar window view (month/week/day/agenda), jumps to a date (YYYY-MM-DD), or filters by search query.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              view: { type: 'string', enum: ['month', 'week', 'day', 'agenda'], description: 'Target calendar view.' },
              date: { type: 'string', description: 'Optional target date (YYYY-MM-DD).' },
              search: { type: 'string', description: 'Optional live filter query.' }
            }
          }
        },
        {
          name: 'highlight_free_slots',
          description: 'Computes real server-verified free slots and visually highlights them inside the Calendar UI so the user can book any slot in 1 click.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              duration_min: { type: 'integer', description: 'Required slot duration in minutes (default 60).' },
              start_iso: { type: 'string', description: 'Optional range start ISO date/time (defaults to now).' },
              end_iso: { type: 'string', description: 'Optional range end ISO date/time (defaults to +7 days).' },
              work_start_hour: { type: 'integer', description: 'Workday start hour (default 9).' },
              work_end_hour: { type: 'integer', description: 'Workday end hour (default 18).' },
              max_slots: { type: 'integer', description: 'Max slots to highlight (default 6).' }
            }
          }
        },
        {
          name: 'create_event',
          description: 'Creates a calendar event (HITL confirmed), checks conflicts, focuses its date and displays a Compagnon banner.',
          risk: 'mutate_fs',
          parameters: {
            type: 'object',
            required: ['title', 'start_iso'],
            properties: {
              title: { type: 'string', description: 'Event title.' },
              start_iso: { type: 'string', description: 'Start ISO timestamp (e.g. 2026-12-04T10:00:00Z).' },
              end_iso: { type: 'string', description: 'Optional end ISO timestamp (defaults to +1h).' },
              all_day: { type: 'boolean', description: 'All-day event flag.' },
              rrule: { type: 'string', description: 'Optional RFC 5545 recurrence (e.g. FREQ=WEEKLY;COUNT=4).' },
              location: { type: 'string', description: 'Optional location or video URL.' },
              description: { type: 'string', description: 'Optional notes.' },
              reminder_minutes: { type: 'integer', description: 'Optional email reminder in minutes (e.g. 15).' },
              vfs_path: { type: 'string', description: 'Optional Atelier VFS file path to link (e.g. users/alice/Documents/notes.md).' },
              calendar_id: { type: 'integer', description: 'Optional target calendar ID.' }
            }
          }
        },
        {
          name: 'update_event',
          description: 'Reschedules or edits an existing calendar event by short ID (e1..eN) or numeric ID (HITL confirmed).',
          risk: 'mutate_fs',
          parameters: {
            type: 'object',
            required: ['event_id'],
            properties: {
              event_id: { type: 'string', description: 'Short ID (e1) or numeric event ID.' },
              title: { type: 'string' },
              start_iso: { type: 'string' },
              end_iso: { type: 'string' },
              location: { type: 'string' },
              description: { type: 'string' },
              vfs_path: { type: 'string' }
            }
          }
        },
        {
          name: 'delete_event',
          description: 'Deletes a calendar event by short ID (e1..eN) or numeric ID (HITL confirmed).',
          risk: 'destructive',
          parameters: {
            type: 'object',
            required: ['event_id'],
            properties: {
              event_id: { type: 'string', description: 'Short ID (e1) or numeric event ID.' }
            }
          }
        }
      ];
    }

    async executeAgentTool(toolName, args = {}) {
      if (toolName === 'get_state') {
        return Object.assign({ success: true }, this.getAgentContext());
      }

      if (toolName === 'navigate_view') {
        const validViews = ['month', 'week', 'day', 'agenda'];
        if (args.view) {
          const v = String(args.view).toLowerCase().trim();
          if (!validViews.includes(v)) {
            return { success: false, rejected: true, error: `Unknown view '${args.view}'.`, valid_views: validViews };
          }
          this.view = v;
        }
        if (args.date) {
          const d = new Date(String(args.date));
          if (Number.isNaN(d.getTime())) {
            return { success: false, rejected: true, error: `Invalid date '${args.date}'. Expected YYYY-MM-DD.` };
          }
          this.focusDate = d;
        }
        if (args.search !== undefined) {
          this.searchQuery = String(args.search || '');
        }
        await this.loadEvents(true);
        return Object.assign({ success: true }, this.getAgentContext());
      }

      if (toolName === 'highlight_free_slots') {
        const params = {
          duration_min: Number(args.duration_min || 60),
          work_start_hour: args.work_start_hour !== undefined ? Number(args.work_start_hour) : 9,
          work_end_hour: args.work_end_hour !== undefined ? Number(args.work_end_hour) : 18,
          max_slots: Number(args.max_slots || 6),
          timezone: getBrowserTimezone()
        };
        if (args.start_iso) params.start = String(args.start_iso);
        if (args.end_iso) params.end = String(args.end_iso);
        const res = await this.api.get('calendar_find_free_slots', params);
        if (!res || !res.success) {
          return { success: false, rejected: true, error: (res && res.error) || 'Failed to compute free slots.' };
        }
        this.highlightedSlots = Array.isArray(res.slots) ? res.slots : [];
        this.showCopilotBanner(`${this.highlightedSlots.length} créneau(x) libre(s) (${params.duration_min} min) mis en avant`);
        return { success: true, timezone: params.timezone, slots: this.highlightedSlots, duration_min: params.duration_min };
      }

      if (toolName === 'create_event') {
        const title = String(args.title || '').trim();
        if (!title || !args.start_iso) {
          return { success: false, rejected: true, error: 'title and start_iso are required.' };
        }
        const res = await this.api.post('calendar_save_event', {
          calendar_id: Number(args.calendar_id || 0),
          title,
          start_iso: String(args.start_iso),
          end_iso: args.end_iso ? String(args.end_iso) : undefined,
          timezone: getBrowserTimezone(),
          all_day: Boolean(args.all_day),
          rrule: String(args.rrule || ''),
          location: String(args.location || ''),
          description: String(args.description || ''),
          reminder_minutes: Number(args.reminder_minutes || 15),
          vfs_path: String(args.vfs_path || '')
        });
        if (!res || !res.success) {
          return { success: false, rejected: true, error: (res && res.error) || 'Failed to create event.' };
        }
        if (res.event && res.event.start_ts) {
          this.focusDate = new Date(Number(res.event.start_ts) * 1000);
        }
        await this.loadEvents(true);
        this.showCopilotBanner(`Événement ajouté : ${title}`);
        return { success: true, event: res.event, conflicts: res.conflicts || [] };
      }

      if (toolName === 'update_event') {
        const target = this._resolveEventByShortOrRealId(args.event_id);
        if (!target) {
          return {
            success: false,
            rejected: true,
            error: `Unknown event '${args.event_id || ''}'.`,
            valid_events: this.getFilteredEvents().slice(0, 15).map((e, i) => `e${i + 1}:${e.title}`)
          };
        }
        const res = await this.api.post('calendar_save_event', {
          id: target.id,
          calendar_id: target.calendar_id,
          title: args.title !== undefined ? String(args.title) : target.title,
          start_iso: args.start_iso !== undefined ? String(args.start_iso) : target.start_iso,
          end_iso: args.end_iso !== undefined ? String(args.end_iso) : target.end_iso,
          timezone: getBrowserTimezone(),
          all_day: target.all_day,
          rrule: target.rrule || '',
          location: args.location !== undefined ? String(args.location) : target.location,
          description: args.description !== undefined ? String(args.description) : target.description,
          reminder_minutes: target.reminder_minutes || 0,
          vfs_path: args.vfs_path !== undefined ? String(args.vfs_path) : target.vfs_path
        });
        if (!res || !res.success) {
          return { success: false, rejected: true, error: (res && res.error) || 'Failed to update event.' };
        }
        await this.loadEvents(true);
        this.showCopilotBanner(`Événement mis à jour : ${res.event ? res.event.title : target.title}`);
        return { success: true, event: res.event, conflicts: res.conflicts || [] };
      }

      if (toolName === 'delete_event') {
        const target = this._resolveEventByShortOrRealId(args.event_id);
        if (!target) {
          return {
            success: false,
            rejected: true,
            error: `Unknown event '${args.event_id || ''}'.`,
            valid_events: this.getFilteredEvents().slice(0, 15).map((e, i) => `e${i + 1}:${e.title}`)
          };
        }
        const res = await this.api.post('calendar_delete_event', { id: target.id });
        if (!res || !res.success) {
          return { success: false, rejected: true, error: (res && res.error) || 'Failed to delete event.' };
        }
        await this.loadEvents(true);
        this.showCopilotBanner(`Événement supprimé : ${target.title}`);
        return { success: true, deleted_id: target.id, title: target.title };
      }

      return { success: false, rejected: true, error: `Unknown calendar tool: ${toolName}` };
    }
  }

  const instance = new CalendarApp();
  window.CalendarApp = instance;
  if (window.sys && window.sys.appManager) {
    window.sys.appManager.register(instance);
  }
})(window, document);
