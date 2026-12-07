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

  const BYDAY_CODES = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

  function parseRruleUi(rrule) {
    const s = String(rrule || '').toUpperCase();
    const mFreq = s.match(/FREQ=(DAILY|WEEKLY|MONTHLY|YEARLY)/);
    const mCnt = s.match(/COUNT=(\d+)/);
    const mBy = s.match(/BYDAY=([A-Z,]+)/);
    const byday = mBy
      ? mBy[1].split(',').map(x => x.trim()).filter(x => BYDAY_CODES.includes(x))
      : [];
    return {
      freq: mFreq ? mFreq[1] : '',
      count: mCnt ? mCnt[1] : '',
      byday
    };
  }

  function buildRruleUi(freq, count, byday) {
    if (!freq) return '';
    const parts = [`FREQ=${freq}`];
    if ((freq === 'WEEKLY' || freq === 'DAILY') && Array.isArray(byday) && byday.length > 0) {
      const clean = byday.filter(d => BYDAY_CODES.includes(d));
      if (clean.length > 0) parts.push(`BYDAY=${clean.join(',')}`);
    }
    const cnt = parseInt(count, 10);
    if (cnt > 0 && cnt <= 365) parts.push(`COUNT=${cnt}`);
    return parts.join(';');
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
      this.miniMonthDate = new Date();
      this.calendars = [];
      this.hiddenCalendarIds = new Set();
      this.events = [];
      this.searchQuery = '';
      this.shareTargets = { users: [], groups: [] };
      this.modalMode = null; // null | 'event' | 'calendar' | 'import_ics'
      this.modalData = null;
      this.copilotBanner = null;
      this.highlightedSlots = [];
      this.clipboardEvent = null;
      this.selectedEventId = null;
      this.draggingEventOcc = null;
      this.contextMenu = null; // { x, y, type: 'event'|'slot', event?, dayIso?, hour? }
      this._keydownBound = null;
      this._reminderTimer = null;
      this._notifiedReminders = new Set();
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
      if (!this._keydownBound) {
        this._keydownBound = (e) => this._handleKeydown(e);
        document.addEventListener('keydown', this._keydownBound);
      }
      this._startRealtimeReminderLoop();
      await this.loadAll();
      this._checkRealtimeReminders();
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

    onClose() {
      if (this._keydownBound) {
        document.removeEventListener('keydown', this._keydownBound);
        this._keydownBound = null;
      }
      if (this._reminderTimer) {
        clearInterval(this._reminderTimer);
        this._reminderTimer = null;
      }
      this.contextMenu = null;
    }

    _startRealtimeReminderLoop() {
      if (this._reminderTimer) return;
      this._reminderTimer = setInterval(() => this._checkRealtimeReminders(), 30000);
    }

    _playChime() {
      try {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return;
        const ctx = new AC();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(660, ctx.currentTime);
        osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.14);
        gain.gain.setValueAtTime(0.06, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.35);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.36);
      } catch (e) {}
    }

    _checkRealtimeReminders() {
      if (!this.isLoggedIn() || !Array.isArray(this.events) || this.events.length === 0) return;
      const nowSec = Math.floor(Date.now() / 1000);
      for (const ev of this.events) {
        const remMin = Number(ev.reminder_minutes || 0);
        if (remMin <= 0 || ev.all_day) continue;
        const startSec = Number(ev.start_ts || 0);
        const diffSec = startSec - nowSec;
        if (diffSec > 0 && diffSec <= remMin * 60) {
          const key = `cal_rem_${ev.occurrence_id}`;
          if (this._notifiedReminders.has(key)) continue;
          try { if (window.sessionStorage && window.sessionStorage.getItem(key)) continue; } catch (e) {}
          this._notifiedReminders.add(key);
          try { if (window.sessionStorage) window.sessionStorage.setItem(key, '1'); } catch (e) {}
          const minsLeft = Math.max(1, Math.round(diffSec / 60));
          if (this.toast) {
            this.toast.info(this.t('cal.realtime_reminder_toast', { title: ev.title, minutes: minsLeft }));
          }
          this._playChime();
        }
      }
    }

    _handleKeydown(e) {
      if (!this.window) return;
      const wm = window.WindowManager;
      if (wm && wm.activeWindowId && wm.activeWindowId !== this.window.id) return;
      const tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
      const isTyping = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || Boolean(e.target && e.target.isContentEditable);

      if (e.key === 'Escape') {
        if (this.modalMode) {
          this.modalMode = null;
          this.modalData = null;
          this.render();
          return;
        }
        if (this.clipboardEvent) {
          this.clipboardEvent = null;
          this.render();
        }
        return;
      }
      if (isTyping) return;
      const mod = e.ctrlKey || e.metaKey;
      if (mod && String(e.key).toLowerCase() === 'c' && this.selectedEventId) {
        const ev = this.events.find(x => String(x.occurrence_id) === String(this.selectedEventId));
        if (ev) {
          e.preventDefault();
          this.copyEvent(ev);
        }
      } else if (mod && String(e.key).toLowerCase() === 'v' && this.clipboardEvent) {
        e.preventDefault();
        this.pasteEventAt(this.focusDate || new Date(), null);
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

    async ensureShareTargetsLoaded() {
      if ((this.shareTargets.users && this.shareTargets.users.length > 0) || !this.api || !this.isLoggedIn()) return;
      try {
        const tRes = await this.api.get('calendar_list_share_targets');
        if (tRes && tRes.success) {
          this.shareTargets = { users: tRes.users || [], groups: tRes.groups || [] };
        }
      } catch (e) {}
    }

    copyEvent(ev) {
      if (!ev) return;
      const durationSec = Math.max(900, Number(ev.end_ts || 0) - Number(ev.start_ts || 0));
      const startDt = new Date(Number(ev.start_ts || 0) * 1000);
      const writable = this.getWritableCalendars();
      const targetCalId = (ev.calendar_access === 'owner' || ev.calendar_access === 'write')
        ? Number(ev.calendar_id || 0)
        : (writable[0] ? Number(writable[0].id) : 0);
      this.clipboardEvent = {
        calendar_id: targetCalId,
        title: String(ev.title || ''),
        durationSec,
        origHour: startDt.getHours(),
        origMin: startDt.getMinutes(),
        all_day: Boolean(ev.all_day),
        color: String(ev.color || ''),
        location: String(ev.location || ''),
        description: String(ev.description || ''),
        rrule: String(ev.rrule || ''),
        reminder_minutes: Number(ev.reminder_minutes || 0),
        vfs_path: String(ev.vfs_path || ''),
        attendees: Array.isArray(ev.attendees) ? JSON.parse(JSON.stringify(ev.attendees)) : [],
        automations: Array.isArray(ev.automations) ? JSON.parse(JSON.stringify(ev.automations)) : []
      };
      if (this.toast) this.toast.info(this.t('cal.event_copied_toast', { title: this.clipboardEvent.title }));
      this.render();
    }

    async pasteEventAt(targetDate, targetHour = null, targetMinute = 0) {
      if (!this.clipboardEvent || !this.api) return;
      const bp = this.clipboardEvent;
      const d = targetDate instanceof Date ? new Date(targetDate.getTime()) : new Date();
      const hh = targetHour !== null ? Number(targetHour) : (bp.all_day ? 0 : bp.origHour);
      const mm = targetHour !== null ? Number(targetMinute || 0) : (bp.all_day ? 0 : bp.origMin);
      d.setHours(hh, mm, 0, 0);
      const startTs = Math.floor(d.getTime() / 1000);
      const endTs = bp.all_day ? (startTs + 86399) : (startTs + bp.durationSec);
      const res = await this.api.post('calendar_save_event', {
        calendar_id: bp.calendar_id || 0,
        title: bp.title,
        all_day: bp.all_day,
        start_ts: startTs,
        end_ts: endTs,
        color: bp.color,
        location: bp.location,
        description: bp.description,
        rrule: bp.rrule,
        reminder_minutes: bp.reminder_minutes,
        vfs_path: bp.vfs_path,
        attendees: bp.attendees,
        automations: bp.automations,
        timezone: getBrowserTimezone()
      });
      if (res && res.success) {
        if (this.toast) this.toast.success(this.t('cal.event_pasted_toast', { title: bp.title }));
        await this.loadEvents(true);
      } else if (this.toast) {
        this.toast.error((res && res.error) || this.t('cal.error_generic'));
      }
    }

    async moveEventTo(ev, newStartTs) {
      if (!ev || !this.api) return;
      if (ev.calendar_access !== 'owner' && ev.calendar_access !== 'write') return;
      const origOccStart = Number(ev.start_ts);
      const deltaTs = newStartTs - origOccStart;
      if (deltaTs === 0) return;

      // For recurring events, shift the master series start/end by deltaTs so earlier occurrences are NEVER truncated!
      const baseStart = (ev.is_recurring && ev.series_start_ts) ? Number(ev.series_start_ts) : origOccStart;
      const baseEnd = (ev.is_recurring && ev.series_end_ts) ? Number(ev.series_end_ts) : Number(ev.end_ts);
      const dur = Math.max(900, baseEnd - baseStart);
      const targetStartTs = baseStart + deltaTs;
      const targetEndTs = ev.all_day ? (targetStartTs + 86399) : (targetStartTs + dur);

      const res = await this.api.post('calendar_save_event', {
        id: Number(ev.id),
        start_ts: targetStartTs,
        end_ts: targetEndTs,
        timezone: getBrowserTimezone()
      });
      if (res && res.success) {
        const conflictsCnt = Array.isArray(res.conflicts) ? res.conflicts.length : 0;
        if (this.toast) {
          if (conflictsCnt > 0) this.toast.warning(this.t('cal.event_saved_conflict_toast', { count: conflictsCnt }));
          else this.toast.success(this.t('cal.event_moved_toast'));
        }
        await this.loadEvents(true);
      } else if (this.toast) {
        this.toast.error((res && res.error) || this.t('cal.error_generic'));
      }
    }

    async resizeEventDuration(ev, newDurationSec) {
      if (!ev || !this.api) return;
      if (ev.calendar_access !== 'owner' && ev.calendar_access !== 'write') return;
      const safeDur = Math.max(900, Math.min(86400, Math.round(newDurationSec / 900) * 900));
      const baseStart = (ev.is_recurring && ev.series_start_ts) ? Number(ev.series_start_ts) : Number(ev.start_ts);
      const baseEnd = (ev.is_recurring && ev.series_end_ts) ? Number(ev.series_end_ts) : Number(ev.end_ts);
      if ((baseEnd - baseStart) === safeDur) return;
      const res = await this.api.post('calendar_save_event', {
        id: Number(ev.id),
        start_ts: baseStart,
        end_ts: baseStart + safeDur,
        timezone: getBrowserTimezone()
      });
      if (res && res.success) {
        if (this.toast) this.toast.success(this.t('cal.event_resized_toast'));
        await this.loadEvents(true);
      } else if (this.toast) {
        this.toast.error((res && res.error) || this.t('cal.error_generic'));
      }
    }

    async duplicateEventByDays(ev, deltaDays = 1) {
      if (!ev || !this.api) return;
      const dur = Math.max(900, Number(ev.end_ts) - Number(ev.start_ts));
      const s = new Date(Number(ev.start_ts) * 1000);
      s.setDate(s.getDate() + deltaDays);
      const newStartTs = Math.floor(s.getTime() / 1000);
      const writable = this.getWritableCalendars();
      const targetCalId = (ev.calendar_access === 'owner' || ev.calendar_access === 'write')
        ? Number(ev.calendar_id || 0)
        : (writable[0] ? Number(writable[0].id) : 0);
      const res = await this.api.post('calendar_save_event', {
        calendar_id: targetCalId,
        title: ev.title,
        color: ev.color || '',
        all_day: Boolean(ev.all_day),
        start_ts: newStartTs,
        end_ts: ev.all_day ? (newStartTs + 86399) : (newStartTs + dur),
        location: ev.location || '',
        description: ev.description || '',
        reminder_minutes: Number(ev.reminder_minutes || 0),
        vfs_path: ev.vfs_path || '',
        attendees: Array.isArray(ev.attendees) ? ev.attendees : [],
        automations: Array.isArray(ev.automations) ? ev.automations : [],
        timezone: getBrowserTimezone()
      });
      if (res && res.success) {
        if (this.toast) this.toast.success(this.t('cal.event_pasted_toast', { title: ev.title }));
        await this.loadEvents(true);
      }
    }

    async quickRecolorEvent(ev, hex) {
      if (!ev || !this.api) return;
      if (ev.calendar_access !== 'owner' && ev.calendar_access !== 'write') return;
      const res = await this.api.post('calendar_save_event', {
        id: Number(ev.id),
        color: String(hex || ''),
        timezone: getBrowserTimezone()
      });
      if (res && res.success) {
        await this.loadEvents(true);
      }
    }

    async excludeSingleOccurrence(ev, dateIso = null) {
      if (!ev || !this.api) return;
      const iso = dateIso || toDateInputVal(new Date(Number(ev.start_ts) * 1000));
      const res = await this.api.post('calendar_exclude_occurrence', {
        event_id: Number(ev.id),
        date: iso
      });
      if (res && res.success) {
        if (this.toast) this.toast.success(this.t('cal.occurrence_excluded_toast', { date: iso }));
        this.modalMode = null;
        this.modalData = null;
        await this.loadEvents(true);
      } else if (this.toast) {
        this.toast.error((res && res.error) || this.t('cal.error_generic'));
      }
    }

    async syncSubscription(calId) {
      if (!this.api || !calId) return;
      const res = await this.api.post('calendar_sync_subscription', { calendar_id: Number(calId) });
      if (res && res.success) {
        if (this.toast) this.toast.success(this.t('cal.sub_synced_toast', { count: res.imported || 0 }));
        await this.loadAll();
      } else if (this.toast) {
        this.toast.error((res && res.error) || this.t('cal.error_generic'));
      }
    }

    openEventModal(existingEvent = null, presetDate = null, presetHour = 9, presetEndTs = null) {
      this.contextMenu = null;
      const writable = this.getWritableCalendars();
      const defaultCalId = (existingEvent && existingEvent.calendar_id) || (writable[0] ? writable[0].id : 0);
      let startDt = presetDate ? new Date(presetDate.getTime()) : new Date(this.focusDate.getTime());
      if (!presetDate) startDt.setHours(presetHour, 0, 0, 0);
      else if (presetHour !== null) startDt.setHours(presetHour, 0, 0, 0);
      let endDt = presetEndTs ? new Date(presetEndTs * 1000) : new Date(startDt.getTime() + 3600 * 1000);

      let occStartDt = startDt;
      let occEndDt = endDt;
      if (existingEvent) {
        occStartDt = new Date(Number(existingEvent.start_ts) * 1000);
        occEndDt = new Date(Number(existingEvent.end_ts) * 1000);
        // Always edit a recurring series using its true master start/end (never the clicked occurrence's later date!)
        const masterStart = (existingEvent.is_recurring && existingEvent.series_start_ts)
          ? Number(existingEvent.series_start_ts)
          : Number(existingEvent.start_ts);
        const masterEnd = (existingEvent.is_recurring && existingEvent.series_end_ts)
          ? Number(existingEvent.series_end_ts)
          : Number(existingEvent.end_ts);
        startDt = new Date(masterStart * 1000);
        endDt = new Date(masterEnd * 1000);
      }

      const rr = parseRruleUi(existingEvent ? existingEvent.rrule : '');
      const isInv = Boolean(existingEvent && existingEvent.is_invitation);
      const isRo = Boolean(existingEvent && (existingEvent.calendar_access === 'read' || isInv));
      const startDayOnly = new Date(startDt.getFullYear(), startDt.getMonth(), startDt.getDate());
      const endDayOnly = new Date(endDt.getFullYear(), endDt.getMonth(), endDt.getDate());
      const daySpan = Math.max(0, Math.round((endDayOnly.getTime() - startDayOnly.getTime()) / 86400000));
      this.modalMode = 'event';
      this.modalData = {
        id: existingEvent ? Number(existingEvent.id) : 0,
        calendar_id: defaultCalId,
        readonly: isRo,
        is_invitation: isInv,
        is_recurring: Boolean(existingEvent && existingEvent.is_recurring),
        edit_scope: 'series', // 'series' | 'single'
        occ_date: toDateInputVal(occStartDt),
        occ_start_date: toDateInputVal(occStartDt),
        occ_start_time: toTimeInputVal(occStartDt),
        occ_end_date: toDateInputVal(occEndDt),
        occ_end_time: toTimeInputVal(occEndDt),
        series_start_date: toDateInputVal(startDt),
        series_start_time: toTimeInputVal(startDt),
        series_end_date: toDateInputVal(endDt),
        series_end_time: toTimeInputVal(endDt),
        my_rsvp_status: existingEvent ? (existingEvent.my_rsvp_status || null) : null,
        organizer_name: existingEvent ? String(existingEvent.organizer_name || '') : '',
        title: existingEvent ? String(existingEvent.title || '') : '',
        color: existingEvent ? String(existingEvent.color || '') : '',
        all_day: existingEvent ? Boolean(existingEvent.all_day) : false,
        start_date: toDateInputVal(startDt),
        start_time: toTimeInputVal(startDt),
        end_date: toDateInputVal(endDt),
        end_time: toTimeInputVal(endDt),
        day_span: daySpan,
        rec_freq: rr.freq,
        rec_count: rr.count,
        rec_byday: rr.byday || [],
        reminder_minutes: existingEvent ? Number(existingEvent.reminder_minutes || 0) : 15,
        location: existingEvent ? String(existingEvent.location || '') : '',
        vfs_path: existingEvent ? String(existingEvent.vfs_path || '') : '',
        description: existingEvent ? String(existingEvent.description || '') : '',
        attendees: existingEvent && Array.isArray(existingEvent.attendees) ? JSON.parse(JSON.stringify(existingEvent.attendees)) : [],
        automations: existingEvent && Array.isArray(existingEvent.automations) ? JSON.parse(JSON.stringify(existingEvent.automations)) : [],
        _rawEvent: existingEvent || null
      };
      this.render();
      if (!(this.shareTargets.users && this.shareTargets.users.length > 0)) {
        this.ensureShareTargetsLoaded().then(() => {
          if (this.modalMode === 'event' && this.window) this.render();
        });
      }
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
        const rawUrl = `system/endpoints/thumb.php?file=${encodeURIComponent(vfsPath)}&raw=1`;
        const icsText = (window.sys && window.sys.e2ee && typeof window.sys.e2ee.fetchDecryptedText === 'function' && window.sys.e2ee.isUserSpacePath(vfsPath))
          ? await window.sys.e2ee.fetchDecryptedText(rawUrl, vfsPath)
          : await this.api.getText(rawUrl);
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

      const clipboardBarHtml = this.clipboardEvent
        ? `<div class="cal-clipboard-banner" id="calClipboardBanner">
             <span>📋 ${this.escapeHtml(this.t('cal.clipboard_banner', { title: this.clipboardEvent.title }))}</span>
             <div style="display:flex;gap:6px;">
               <button type="button" id="calPasteNowBtn" class="cal-btn cal-btn-sm cal-btn-primary">📋 ${this.escapeHtml(this.t('cal.paste_btn'))}</button>
               <button type="button" id="calClearClipboardBtn" class="cal-btn cal-btn-sm">✕</button>
             </div>
           </div>`
        : '';

      const calListHtml = this.calendars.map((c) => {
        const checked = !this.hiddenCalendarIds.has(Number(c.id));
        const accessBadge = c.access === 'read'
          ? `<span style="font-size:0.65rem;opacity:0.7;">(${this.escapeHtml(this.t('cal.access_read_badge'))})</span>`
          : (c.access === 'write' ? `<span style="font-size:0.65rem;opacity:0.7;">(${this.escapeHtml(this.t('cal.access_write_badge'))})</span>` : '');
        const subSyncBtn = (c.access === 'owner' && c.is_subscription)
          ? `<button type="button" class="cal-icon-btn cal-sync-sub-btn" data-cal-id="${c.id}" title="${this.escapeHtml(this.t('cal.sub_sync_btn'))}">🔄</button>`
          : '';
        return `
          <div class="cal-list-row">
            <input type="checkbox" class="cal-vis-chk" data-cal-id="${c.id}" ${checked ? 'checked' : ''} />
            <span class="cal-dot" style="background:${this.escapeHtml(c.color)};"></span>
            <span class="cal-list-name" title="${this.escapeHtml(c.name)}">${c.is_subscription ? '🌐 ' : ''}${this.escapeHtml(c.name)} ${accessBadge}</span>
            ${subSyncBtn}
            ${c.access === 'owner' ? `<button type="button" class="cal-icon-btn cal-edit-cal-btn" data-cal-id="${c.id}" title="${this.escapeHtml(this.t('cal.modal_cal_edit'))}">⚙️</button>` : ''}
          </div>
        `;
      }).join('');

      return `
        <div class="cal-app" id="calAppRoot">
          <aside class="cal-sidebar">
            <button type="button" id="calNewEventBtn" class="cal-btn cal-btn-primary">➕ ${this.escapeHtml(this.t('cal.new_event_btn'))}</button>
            ${this.renderMiniCalendar(filteredEvents)}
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
            ${clipboardBarHtml}
            <div class="cal-viewport">
              ${slotsBarHtml}
              ${viewportHtml}
            </div>
          </section>
          ${this.renderModal()}
          ${this.renderContextMenu()}
        </div>
      `;
    }

    renderMiniCalendar(events) {
      const m = this.miniMonthDate || this.focusDate || new Date();
      const first = new Date(m.getFullYear(), m.getMonth(), 1);
      const start = startOfWeekMonday(first);
      const today = new Date();
      const focus = this.focusDate || today;
      const loc = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';
      let title = `${m.getFullYear()}-${pad2(m.getMonth() + 1)}`;
      try { title = first.toLocaleDateString(loc, { month: 'short', year: 'numeric' }); } catch (e) {}

      const eventDays = new Set();
      (events || []).forEach(ev => {
        if (ev.start_ts) eventDays.add(toDateInputVal(new Date(Number(ev.start_ts) * 1000)));
      });

      const dows = [1, 2, 3, 4, 5, 6, 7].map(i => `<span class="cal-mini-dow">${this.escapeHtml(this.t('cal.dow_' + i).slice(0, 1))}</span>`).join('');
      let daysHtml = '';
      for (let i = 0; i < 42; i++) {
        const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
        const iso = toDateInputVal(d);
        const other = d.getMonth() !== m.getMonth();
        const isTd = isSameLocalDay(d, today);
        const isFoc = isSameLocalDay(d, focus);
        const hasEv = eventDays.has(iso);
        daysHtml += `<button type="button" class="cal-mini-day ${other ? 'is-other' : ''} ${isTd ? 'is-today' : ''} ${isFoc ? 'is-focus' : ''} ${hasEv ? 'has-ev' : ''}" data-mini-day="${iso}">${d.getDate()}</button>`;
      }

      return `
        <div class="cal-mini-cal">
          <div class="cal-mini-hdr">
            <button type="button" id="calMiniPrevBtn" class="cal-icon-btn">◀</button>
            <span class="cal-mini-title">${this.escapeHtml(title)}</span>
            <button type="button" id="calMiniNextBtn" class="cal-icon-btn">▶</button>
          </div>
          <div class="cal-mini-grid">${dows}${daysHtml}</div>
        </div>
      `;
    }

    renderContextMenu() {
      const cm = this.contextMenu;
      if (!cm) return '';
      const style = `left:${Math.max(8, Math.round(cm.x))}px;top:${Math.max(8, Math.round(cm.y))}px;`;
      if (cm.type === 'event' && cm.event) {
        const ev = cm.event;
        const writable = ev.calendar_access === 'owner' || ev.calendar_access === 'write';
        const quickColors = writable
          ? `<div class="cal-ctx-colors">${COLOR_SWATCHES.slice(0, 6).map(hex =>
              `<button type="button" class="cal-ctx-color-dot" data-ctx-color="${hex}" style="background:${hex};" title="${hex}"></button>`
            ).join('')}</div>`
          : '';
        return `
          <div class="cal-ctx-menu" id="calCtxMenu" style="${style}">
            <button type="button" class="cal-ctx-item" data-ctx-act="edit">✏️ ${this.escapeHtml(this.t('cal.ctx_edit'))}</button>
            <button type="button" class="cal-ctx-item" data-ctx-act="copy">📋 ${this.escapeHtml(this.t('cal.copy_event_btn'))}</button>
            <button type="button" class="cal-ctx-item" data-ctx-act="dup_day">📄 ${this.escapeHtml(this.t('cal.ctx_dup_day'))}</button>
            <button type="button" class="cal-ctx-item" data-ctx-act="dup_week">📅 ${this.escapeHtml(this.t('cal.ctx_dup_week'))}</button>
            ${quickColors}
            ${writable && ev.is_recurring ? `<button type="button" class="cal-ctx-item cal-ctx-danger" data-ctx-act="exclude_occ">🚫 ${this.escapeHtml(this.t('cal.ctx_exclude_occ'))}</button>` : ''}
            ${writable ? `<button type="button" class="cal-ctx-item cal-ctx-danger" data-ctx-act="delete">🗑️ ${this.escapeHtml(this.t('cal.delete_btn'))}</button>` : ''}
          </div>
        `;
      }
      if (cm.type === 'slot') {
        return `
          <div class="cal-ctx-menu" id="calCtxMenu" style="${style}">
            <button type="button" class="cal-ctx-item" data-ctx-act="new_here">➕ ${this.escapeHtml(this.t('cal.new_event_btn'))}</button>
            ${this.clipboardEvent ? `<button type="button" class="cal-ctx-item" data-ctx-act="paste_here">📋 ${this.escapeHtml(this.t('cal.paste_btn'))} « ${this.escapeHtml(this.clipboardEvent.title)} »</button>` : ''}
          </div>
        `;
      }
      return '';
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
          const evBg = ev.effective_color || ev.color || ev.calendar_color || '#3b82f6';
          const canDrag = ev.calendar_access === 'owner' || ev.calendar_access === 'write';
          const icons = `${ev.is_invitation ? '✉️ ' : ''}${ev.is_recurring ? '🔁 ' : ''}${(ev.automations && ev.automations.length) ? '⚡ ' : ''}`;
          return `<div class="cal-ev-pill ${this.selectedEventId === String(ev.occurrence_id) ? 'is-selected' : ''}" data-ev-occ="${this.escapeHtml(ev.occurrence_id)}" ${canDrag ? 'draggable="true"' : ''} style="background:${this.escapeHtml(evBg)};" title="${this.escapeHtml(ev.title)}">${icons}${this.escapeHtml(timePrefix + ev.title)}</div>`;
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
          const bg = this.escapeHtml(ev.effective_color || ev.color || ev.calendar_color || '#3b82f6');
          const canDrag = ev.calendar_access === 'owner' || ev.calendar_access === 'write';
          const icons = `${ev.is_invitation ? '✉️ ' : ''}${ev.is_recurring ? '🔁 ' : ''}${(ev.attendees && ev.attendees.length) ? '👥 ' : ''}${(ev.automations && ev.automations.length) ? '⚡ ' : ''}`;
          const tooltip = `${startLbl} – ${endLbl} · ${ev.title}${ev.location ? ' (' + ev.location + ')' : ''}`;

          return `
            <div class="cal-time-ev ${compact ? 'is-compact' : ''} ${this.selectedEventId === String(ev.occurrence_id) ? 'is-selected' : ''}"
                 data-ev-occ="${this.escapeHtml(ev.occurrence_id)}"
                 ${canDrag ? 'draggable="true"' : ''}
                 style="top:${topPx}px;height:${heightPx}px;left:calc(${leftPct.toFixed(2)}% + 2px);width:calc(${widthPct.toFixed(2)}% - 4px);background:${bg};"
                 title="${this.escapeHtml(tooltip)}">
              ${compact
                ? `<div class="cal-time-ev-inline">${icons}<span>${this.escapeHtml(startLbl)}</span> <strong>${this.escapeHtml(ev.title)}</strong></div>`
                : `<div class="cal-time-ev-title">${icons}${this.escapeHtml(ev.title)}</div>
                   <div class="cal-time-ev-meta">${this.escapeHtml(startLbl)} – ${this.escapeHtml(endLbl)}</div>
                   ${showLoc ? `<div class="cal-time-ev-loc">📍 ${this.escapeHtml(ev.location)}</div>` : ''}`}
              ${canDrag ? `<div class="cal-time-ev-resize" data-resize-occ="${this.escapeHtml(ev.occurrence_id)}" title="${this.escapeHtml(this.t('cal.resize_hint'))}"></div>` : ''}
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
              <div class="cal-agenda-bar" style="background:${this.escapeHtml(ev.effective_color || ev.color || ev.calendar_color || '#3b82f6')};"></div>
              <div class="cal-agenda-time">${this.escapeHtml(timeLbl)}</div>
              <div style="flex:1;min-width:0;">
                <div style="font-weight:700;">${ev.is_invitation ? '✉️ ' : ''}${ev.is_recurring ? '🔁 ' : ''}${ev.reminder_minutes > 0 ? '🔔 ' : ''}${(ev.automations && ev.automations.length) ? '⚡ ' : ''}${this.escapeHtml(ev.title)}</div>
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

        const swatchesHtml = `
          <div class="cal-swatch-row">
            <button type="button" class="cal-swatch-btn ${!d.color ? 'active' : ''}" data-pick-color="" ${dis} title="${this.escapeHtml(this.t('cal.color_auto'))}">${this.escapeHtml(this.t('cal.color_auto'))}</button>
            ${COLOR_SWATCHES.map(hex => `
              <button type="button" class="cal-swatch-dot ${d.color === hex ? 'active' : ''}" data-pick-color="${hex}" style="background:${hex};" ${dis} title="${hex}"></button>
            `).join('')}
            <input type="color" id="calEvColorPicker" value="${this.escapeHtml(d.color || '#3b82f6')}" ${dis} style="width:28px;height:24px;padding:0;border:none;background:transparent;cursor:pointer;" />
            <input type="hidden" id="calEvColor" value="${this.escapeHtml(d.color || '')}" />
          </div>
        `;

        const inviteRsvpHtml = d.is_invitation
          ? `<div class="cal-rsvp-box">
               <span>✉️ ${this.escapeHtml(this.t('cal.invited_by', { organizer: d.organizer_name || 'Atelier' }))} · <strong>${this.escapeHtml(this.t('cal.rsvp_' + (d.my_rsvp_status || 'pending')))}</strong></span>
               <div style="display:flex;gap:6px;">
                 <button type="button" class="cal-btn cal-btn-sm cal-btn-primary cal-rsvp-btn" data-rsvp="accepted">✅ ${this.escapeHtml(this.t('cal.rsvp_accept_btn'))}</button>
                 <button type="button" class="cal-btn cal-btn-sm cal-btn-danger cal-rsvp-btn" data-rsvp="declined">❌ ${this.escapeHtml(this.t('cal.rsvp_decline_btn'))}</button>
               </div>
             </div>`
          : '';

        const userInviteOpts = (this.shareTargets.users || []).map(u =>
          `<option value="${u.id}">👤 ${this.escapeHtml(u.display_name)} (@${this.escapeHtml(u.username)})</option>`
        ).join('');
        const attChipsHtml = (d.attendees || []).map((a, idx) => {
          const stIcon = a.status === 'accepted' ? '✅' : (a.status === 'declined' ? '❌' : '⏳');
          const lbl = a.name || a.username || a.email || '?';
          return `<span class="cal-chip">${stIcon} ${this.escapeHtml(lbl)}${a.email ? ` <small style="opacity:.7;">(${this.escapeHtml(a.email)})</small>` : ''}${!d.readonly ? ` <button type="button" class="cal-chip-rm cal-rm-att-btn" data-att-idx="${idx}">×</button>` : ''}</span>`;
        }).join('');

        const autoRowsHtml = (d.automations || []).map((r, idx) => {
          const trigLbl = r.trigger === 'on_end' ? this.t('cal.auto_trig_end') : this.t('cal.auto_trig_start');
          const actLbl = r.action === 'create_mom'
            ? this.t('cal.auto_act_mom')
            : (r.action === 'send_recap_email' ? this.t('cal.auto_act_recap') : this.t('cal.auto_act_email'));
          const detail = r.action === 'create_mom'
            ? (r.config && r.config.dir ? `📁 ${r.config.dir}` : '📁 Documents')
            : (r.config && r.config.to ? `→ ${r.config.to}` : `→ ${this.t('cal.auto_all_attendees')}`);
          return `
            <div class="cal-auto-row">
              <span>⚡ <strong>${this.escapeHtml(trigLbl)}</strong> → ${this.escapeHtml(actLbl)} <small style="opacity:.78;">(${this.escapeHtml(detail)})</small></span>
              ${!d.readonly ? `<button type="button" class="cal-btn cal-btn-sm cal-btn-danger cal-rm-auto-btn" data-auto-idx="${idx}">×</button>` : ''}
            </div>
          `;
        }).join('');

        return `
          <div class="cal-modal-backdrop" id="calModalBackdrop">
            <form class="cal-modal" id="calEventForm">
              <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                <h3 style="margin:0;">📅 ${this.escapeHtml(this.t(d.id ? 'cal.modal_event_edit' : 'cal.modal_event_new'))}</h3>
                ${d.id ? `<div style="display:flex;gap:5px;">
                  <button type="button" id="calCopyEvBtn" class="cal-btn cal-btn-sm" title="${this.escapeHtml(this.t('cal.copy_event_btn'))}">📋 ${this.escapeHtml(this.t('cal.copy_event_btn'))}</button>
                  <button type="button" id="calAiMomBtn" class="cal-btn cal-btn-sm" title="${this.escapeHtml(this.t('cal.ai_prep_btn'))}">✨ ${this.escapeHtml(this.t('cal.ai_prep_btn'))}</button>
                </div>` : ''}
              </div>
              ${inviteRsvpHtml}
              ${d.is_recurring && !d.readonly ? `
                <div class="cal-rec-scope-box">
                  <div style="font-size:0.76rem;margin-bottom:6px;">🔁 ${this.escapeHtml(this.t('cal.recurring_edit_notice', { start_date: d.series_start_date || d.start_date }))}</div>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <button type="button" class="cal-btn cal-btn-sm ${d.edit_scope === 'series' ? 'cal-btn-primary' : ''}" data-rec-scope="series">${this.escapeHtml(this.t('cal.scope_series'))}</button>
                    <button type="button" class="cal-btn cal-btn-sm ${d.edit_scope === 'single' ? 'cal-btn-primary' : ''}" data-rec-scope="single">${this.escapeHtml(this.t('cal.scope_single', { date: d.occ_date }))}</button>
                    <button type="button" id="calExcludeOccBtn" class="cal-btn cal-btn-sm cal-btn-danger">🚫 ${this.escapeHtml(this.t('cal.exclude_occ_btn', { date: d.occ_date }))}</button>
                  </div>
                </div>
              ` : ''}
              <label class="cal-field">
                <span>${this.escapeHtml(this.t('cal.field_title'))}</span>
                <input type="text" id="calEvTitle" value="${this.escapeHtml(d.title)}" placeholder="${this.escapeHtml(this.t('cal.field_title_ph'))}" required ${dis} />
              </label>
              <div class="cal-form-grid">
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_calendar'))}</span>
                  <select id="calEvCalId" ${dis}>${calOpts}</select>
                </label>
                <div class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_event_color'))}</span>
                  ${swatchesHtml}
                </div>
              </div>
              <label style="display:flex;align-items:center;gap:7px;font-size:0.8rem;cursor:pointer;">
                <input type="checkbox" id="calEvAllDay" ${d.all_day ? 'checked' : ''} ${dis} />
                <span>${this.escapeHtml(this.t('cal.field_all_day'))}</span>
              </label>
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
              ${d.edit_scope !== 'single' && (d.rec_freq === 'WEEKLY' || d.rec_freq === 'DAILY') ? `
                <div class="cal-subbox" id="calBydayBox">
                  <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:5px;">
                    <span style="font-size:0.75rem;font-weight:700;">📅 ${this.escapeHtml(this.t('cal.field_byday'))}</span>
                    ${!d.readonly ? `<button type="button" id="calWeekdaysPresetBtn" class="cal-btn cal-btn-sm">${this.escapeHtml(this.t('cal.weekdays_preset_btn'))}</button>` : ''}
                  </div>
                  <div class="cal-byday-row">
                    ${BYDAY_CODES.map((code, idx) => {
                      const active = Array.isArray(d.rec_byday) && d.rec_byday.includes(code);
                      return `<label class="cal-byday-pill ${active ? 'active' : ''}"><input type="checkbox" class="cal-byday-chk" value="${code}" ${active ? 'checked' : ''} ${dis} /><span>${this.escapeHtml(this.t('cal.dow_' + (idx + 1)))}</span></label>`;
                    }).join('')}
                  </div>
                </div>
              ` : ''}
              <div class="cal-form-grid">
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_location'))}</span>
                  <input type="text" id="calEvLocation" value="${this.escapeHtml(d.location)}" placeholder="${this.escapeHtml(this.t('cal.field_location_ph'))}" ${dis} />
                </label>
                <label class="cal-field">
                  <span>${this.escapeHtml(this.t('cal.field_vfs_path'))}</span>
                  <div style="display:flex;gap:5px;">
                    <input type="text" id="calEvVfsPath" value="${this.escapeHtml(d.vfs_path)}" style="flex:1;" ${dis} />
                    ${d.vfs_path ? `<button type="button" class="cal-btn cal-btn-sm cal-open-vfs-btn" data-vfs-path="${this.escapeHtml(d.vfs_path)}" title="${this.escapeHtml(this.t('cal.open_vfs_btn'))}">📄</button>` : ''}
                    ${!d.readonly ? `<button type="button" id="calPickVfsBtn" class="cal-btn cal-btn-sm">📎 ${this.escapeHtml(this.t('cal.pick_vfs_btn'))}</button>` : ''}
                  </div>
                </label>
              </div>
              <div class="cal-subbox">
                <strong style="font-size:0.78rem;">👥 ${this.escapeHtml(this.t('cal.attendees_title'))}</strong>
                <div class="cal-chips-wrap">${attChipsHtml || `<span style="font-size:0.74rem;opacity:.65;">${this.escapeHtml(this.t('cal.attendees_empty'))}</span>`}</div>
                ${!d.readonly ? `
                  <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:6px;">
                    <select id="calInviteUserSel" style="flex:1;min-width:130px;padding:5px 7px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.77rem;">
                      <option value="">${this.escapeHtml(this.t('cal.invite_user_ph'))}</option>
                      ${userInviteOpts}
                    </select>
                    <input type="email" id="calInviteEmailInput" placeholder="${this.escapeHtml(this.t('cal.invite_email_ph'))}" style="flex:1;min-width:140px;padding:5px 7px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.77rem;" />
                    <button type="button" id="calAddAttendeeBtn" class="cal-btn cal-btn-sm">➕ ${this.escapeHtml(this.t('cal.invite_add_btn'))}</button>
                  </div>
                ` : ''}
              </div>
              <div class="cal-subbox">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
                  <strong style="font-size:0.78rem;">⚡ ${this.escapeHtml(this.t('cal.automations_title'))}</strong>
                  ${d.id && !d.readonly && d.automations && d.automations.length > 0
                    ? `<button type="button" id="calRunAutosNowBtn" class="cal-btn cal-btn-sm">▶ ${this.escapeHtml(this.t('cal.auto_run_now_btn'))}</button>`
                    : ''}
                </div>
                <div style="display:flex;flex-direction:column;gap:4px;margin-top:5px;">
                  ${autoRowsHtml || `<span style="font-size:0.74rem;opacity:.65;">${this.escapeHtml(this.t('cal.automations_empty'))}</span>`}
                </div>
                ${!d.readonly ? `
                  <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:6px;">
                    <select id="calAutoTrigSel" style="padding:5px 7px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.76rem;">
                      <option value="on_start">${this.escapeHtml(this.t('cal.auto_trig_start'))}</option>
                      <option value="on_end">${this.escapeHtml(this.t('cal.auto_trig_end'))}</option>
                    </select>
                    <select id="calAutoActSel" style="flex:1;min-width:140px;padding:5px 7px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.76rem;">
                      <option value="create_mom">📝 ${this.escapeHtml(this.t('cal.auto_act_mom'))}</option>
                      <option value="send_email">✉️ ${this.escapeHtml(this.t('cal.auto_act_email'))}</option>
                      <option value="send_recap_email">📬 ${this.escapeHtml(this.t('cal.auto_act_recap'))}</option>
                    </select>
                    <input type="text" id="calAutoTargetInput" placeholder="${this.escapeHtml(this.t('cal.auto_target_ph'))}" style="flex:1;min-width:120px;padding:5px 7px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.76rem;" />
                    <button type="button" id="calAddAutoBtn" class="cal-btn cal-btn-sm">➕ ${this.escapeHtml(this.t('cal.auto_add_btn'))}</button>
                  </div>
                ` : ''}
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
              <label class="cal-field">
                <span>🌐 ${this.escapeHtml(this.t('cal.sub_url_label'))}</span>
                <input type="url" id="calSourceUrlInput" value="${this.escapeHtml(c.source_url || '')}" placeholder="https://example.org/holidays.ics" />
              </label>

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
      if (byId('calClearClipboardBtn')) byId('calClearClipboardBtn').addEventListener('click', () => { this.clipboardEvent = null; this.render(); });
      if (byId('calPasteNowBtn')) byId('calPasteNowBtn').addEventListener('click', () => { this.pasteEventAt(this.focusDate || new Date(), null); });

      // Mini-calendar navigation & jump
      if (byId('calMiniPrevBtn')) {
        byId('calMiniPrevBtn').addEventListener('click', () => {
          const m = this.miniMonthDate || new Date();
          this.miniMonthDate = new Date(m.getFullYear(), m.getMonth() - 1, 1);
          this.render();
        });
      }
      if (byId('calMiniNextBtn')) {
        byId('calMiniNextBtn').addEventListener('click', () => {
          const m = this.miniMonthDate || new Date();
          this.miniMonthDate = new Date(m.getFullYear(), m.getMonth() + 1, 1);
          this.render();
        });
      }
      root.querySelectorAll('[data-mini-day]').forEach(btn => {
        btn.addEventListener('click', () => {
          const [y, m, d] = String(btn.dataset.miniDay || '').split('-').map(Number);
          if (!y || !m || !d) return;
          this.focusDate = new Date(y, m - 1, d);
          this.miniMonthDate = new Date(y, m - 1, 1);
          this.loadEvents(true);
        });
      });

      // External .ics subscription sync button in sidebar
      root.querySelectorAll('.cal-sync-sub-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          this.syncSubscription(Number(btn.dataset.calId));
        });
      });

      // Close context menu on any root click outside the menu
      const appRoot = byId('calAppRoot');
      if (appRoot && this.contextMenu) {
        appRoot.addEventListener('click', (e) => {
          if (!e.target.closest('#calCtxMenu')) {
            this.contextMenu = null;
            this.render();
          }
        });
      }

      // Context menu item bindings
      if (byId('calCtxMenu') && this.contextMenu) {
        const cm = this.contextMenu;
        root.querySelectorAll('[data-ctx-act]').forEach(btn => {
          btn.addEventListener('click', async (e) => {
            e.stopPropagation();
            const act = btn.dataset.ctxAct;
            this.contextMenu = null;
            if (act === 'edit' && cm.event) this.openEventModal(cm.event);
            else if (act === 'copy' && cm.event) this.copyEvent(cm.event);
            else if (act === 'dup_day' && cm.event) await this.duplicateEventByDays(cm.event, 1);
            else if (act === 'dup_week' && cm.event) await this.duplicateEventByDays(cm.event, 7);
            else if (act === 'exclude_occ' && cm.event) await this.excludeSingleOccurrence(cm.event);
            else if (act === 'delete' && cm.event) {
              const ok = this.dialog
                ? await this.dialog.confirm({ title: this.t('cal.delete_btn'), message: this.t('cal.delete_event_confirm'), danger: true })
                : window.confirm(this.t('cal.delete_event_confirm'));
              if (ok) {
                const res = await this.api.post('calendar_delete_event', { id: Number(cm.event.id) });
                if (res && res.success) {
                  if (this.toast) this.toast.success(this.t('cal.event_deleted_toast'));
                  await this.loadEvents(true);
                }
              }
            } else if (act === 'new_here' && cm.dayIso) {
              const [y, m, d] = cm.dayIso.split('-').map(Number);
              this.openEventModal(null, new Date(y, m - 1, d), cm.hour !== null ? cm.hour : 9);
            } else if (act === 'paste_here' && cm.dayIso) {
              const [y, m, d] = cm.dayIso.split('-').map(Number);
              await this.pasteEventAt(new Date(y, m - 1, d), cm.hour, 0);
            }
          });
        });
        root.querySelectorAll('[data-ctx-color]').forEach(dot => {
          dot.addEventListener('click', async (e) => {
            e.stopPropagation();
            const hex = dot.dataset.ctxColor;
            this.contextMenu = null;
            if (cm.event) await this.quickRecolorEvent(cm.event, hex);
          });
        });
      }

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
          if (e.target.closest('.cal-open-vfs-btn') || e.target.closest('.cal-time-ev-resize')) return;
          e.stopPropagation();
          const occId = String(el.dataset.evOcc || '');
          this.selectedEventId = occId;
          const occ = this.events.find(x => String(x.occurrence_id) === occId);
          if (occ) this.openEventModal(occ);
        });
        el.addEventListener('contextmenu', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const occId = String(el.dataset.evOcc || '');
          const occ = this.events.find(x => String(x.occurrence_id) === occId);
          if (!occ) return;
          const appEl = byId('calAppRoot');
          const rect = (appEl && typeof appEl.getBoundingClientRect === 'function') ? appEl.getBoundingClientRect() : { left: 0, top: 0 };
          this.contextMenu = {
            type: 'event',
            event: occ,
            x: Math.min(Math.max(8, e.clientX - rect.left), Math.max(8, (rect.width || 600) - 210)),
            y: Math.min(Math.max(8, e.clientY - rect.top), Math.max(8, (rect.height || 500) - 260))
          };
          this.render();
        });
        if (el.getAttribute('draggable') === 'true') {
          el.addEventListener('dragstart', (e) => {
            if (e.target && e.target.classList && e.target.classList.contains('cal-time-ev-resize')) {
              e.preventDefault();
              return;
            }
            const occId = String(el.dataset.evOcc || '');
            this.draggingEventOcc = this.events.find(x => String(x.occurrence_id) === occId) || null;
            el.classList.add('is-dragging');
            if (e.dataTransfer) {
              e.dataTransfer.effectAllowed = 'move';
              e.dataTransfer.setData('text/plain', occId);
            }
          });
          el.addEventListener('dragend', () => {
            el.classList.remove('is-dragging');
            this.draggingEventOcc = null;
            root.querySelectorAll('.cal-drop-target').forEach(x => x.classList.remove('cal-drop-target'));
          });
        }
      });

      // Vertical mouse resize handles in Week/Day time grid (15-min snap, 48px = 60min)
      root.querySelectorAll('.cal-time-ev-resize').forEach(handle => {
        handle.addEventListener('mousedown', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const occId = String(handle.dataset.resizeOcc || '');
          const ev = this.events.find(x => String(x.occurrence_id) === occId);
          const block = handle.closest('.cal-time-ev');
          if (!ev || !block) return;
          const startY = e.clientY;
          const baseDurSec = Math.max(900, Number(ev.end_ts) - Number(ev.start_ts));
          const origHeight = block.getBoundingClientRect().height || Math.round((baseDurSec / 3600) * 48);
          let pendingDurSec = baseDurSec;
          block.setAttribute('draggable', 'false');

          const onMove = (mv) => {
            const deltaY = mv.clientY - startY;
            const deltaQuarterHours = Math.round(deltaY / 12); // 12px = 15 min
            pendingDurSec = Math.max(900, baseDurSec + deltaQuarterHours * 900);
            const newHeight = Math.max(22, Math.round((pendingDurSec / 3600) * 48) - 2);
            block.style.height = `${newHeight}px`;
            const metaEl = block.querySelector('.cal-time-ev-meta');
            if (metaEl) {
              const sLbl = toTimeInputVal(new Date(Number(ev.start_ts) * 1000));
              const eLbl = toTimeInputVal(new Date((Number(ev.start_ts) + pendingDurSec) * 1000));
              metaEl.textContent = `${sLbl} – ${eLbl}`;
            }
          };
          const onUp = () => {
            document.removeEventListener('mousemove', onMove);
            document.removeEventListener('mouseup', onUp);
            block.setAttribute('draggable', 'true');
            if (pendingDurSec !== baseDurSec) {
              this.resizeEventDuration(ev, pendingDurSec);
            } else {
              block.style.height = `${origHeight}px`;
            }
          };
          document.addEventListener('mousemove', onMove);
          document.addEventListener('mouseup', onUp);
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
          const hasHour = cell.dataset.hour !== undefined;
          const hour = hasHour ? Number(cell.dataset.hour) : null;
          if (this.clipboardEvent) {
            this.pasteEventAt(new Date(y, m - 1, d), hour, 0);
            return;
          }
          this.openEventModal(null, new Date(y, m - 1, d), hasHour ? hour : 9);
        });
        cell.addEventListener('contextmenu', (e) => {
          e.preventDefault();
          const iso = cell.dataset.dayIso;
          if (!iso) return;
          const appEl = byId('calAppRoot');
          const rect = (appEl && typeof appEl.getBoundingClientRect === 'function') ? appEl.getBoundingClientRect() : { left: 0, top: 0 };
          this.contextMenu = {
            type: 'slot',
            dayIso: iso,
            hour: cell.dataset.hour !== undefined ? Number(cell.dataset.hour) : null,
            x: Math.min(Math.max(8, e.clientX - rect.left), Math.max(8, (rect.width || 600) - 210)),
            y: Math.min(Math.max(8, e.clientY - rect.top), Math.max(8, (rect.height || 500) - 140))
          };
          this.render();
        });
        cell.addEventListener('dragover', (e) => {
          if (!this.draggingEventOcc) return;
          e.preventDefault();
          if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
          cell.classList.add('cal-drop-target');
        });
        cell.addEventListener('dragleave', () => {
          cell.classList.remove('cal-drop-target');
        });
        cell.addEventListener('drop', (e) => {
          cell.classList.remove('cal-drop-target');
          const ev = this.draggingEventOcc
            || (e.dataTransfer ? this.events.find(x => String(x.occurrence_id) === String(e.dataTransfer.getData('text/plain'))) : null);
          if (!ev) return;
          e.preventDefault();
          const iso = cell.dataset.dayIso;
          if (!iso) return;
          const [y, m, d] = iso.split('-').map(Number);
          const origStart = new Date(Number(ev.start_ts) * 1000);
          let targetHour = origStart.getHours();
          let targetMin = origStart.getMinutes();
          if (cell.dataset.hour !== undefined) {
            targetHour = Number(cell.dataset.hour);
            // Snap to 15-minute intervals based on drop Y inside the hour cell
            const rect = typeof cell.getBoundingClientRect === 'function' ? cell.getBoundingClientRect() : null;
            if (rect && rect.height > 0 && typeof e.clientY === 'number') {
              const ratio = Math.max(0, Math.min(0.99, (e.clientY - rect.top) / rect.height));
              targetMin = Math.floor(ratio * 4) * 15;
            } else {
              targetMin = 0;
            }
          }
          const newStartDt = new Date(y, m - 1, d, ev.all_day ? 0 : targetHour, ev.all_day ? 0 : targetMin, 0, 0);
          this.draggingEventOcc = null;
          this.moveEventTo(ev, Math.floor(newStartDt.getTime() / 1000));
        });
      });

      // Modal bindings
      const closeModal = () => { this.modalMode = null; this.modalData = null; this.render(); };
      const syncEventFormDraft = () => {
        if (this.modalMode !== 'event' || !this.modalData) return;
        const d = this.modalData;
        if (byId('calEvTitle')) d.title = byId('calEvTitle').value;
        if (byId('calEvCalId')) d.calendar_id = Number(byId('calEvCalId').value || d.calendar_id);
        if (byId('calEvColor')) d.color = byId('calEvColor').value;
        if (byId('calEvAllDay')) d.all_day = Boolean(byId('calEvAllDay').checked);
        if (byId('calEvStartDate')) d.start_date = byId('calEvStartDate').value;
        if (byId('calEvStartTime')) d.start_time = byId('calEvStartTime').value;
        if (byId('calEvEndDate')) d.end_date = byId('calEvEndDate').value;
        if (byId('calEvEndTime')) d.end_time = byId('calEvEndTime').value;
        if (byId('calEvRecFreq')) d.rec_freq = byId('calEvRecFreq').value;
        if (byId('calEvRecCount')) d.rec_count = byId('calEvRecCount').value;
        if (byId('calEvReminder')) d.reminder_minutes = Number(byId('calEvReminder').value || 0);
        if (byId('calEvLocation')) d.location = byId('calEvLocation').value;
        if (byId('calEvVfsPath')) d.vfs_path = byId('calEvVfsPath').value;
        if (byId('calEvDesc')) d.description = byId('calEvDesc').value;
      };

      if (byId('calCloseModalBtn')) byId('calCloseModalBtn').addEventListener('click', closeModal);
      if (byId('calModalBackdrop')) {
        byId('calModalBackdrop').addEventListener('click', (e) => {
          if (e.target.id === 'calModalBackdrop') closeModal();
        });
      }

      // Event modal: keep end_date synchronized when start_date changes (prevents accidental multi-day spans!)
      if (byId('calEvStartDate') && byId('calEvEndDate')) {
        byId('calEvStartDate').addEventListener('change', () => {
          const newStartStr = byId('calEvStartDate').value;
          if (!newStartStr) return;
          const [sy, sm, sd] = newStartStr.split('-').map(Number);
          if (!sy || !sm || !sd) return;
          const span = Number(this.modalData && this.modalData.day_span !== undefined ? this.modalData.day_span : 0);
          const shiftedEnd = new Date(sy, sm - 1, sd + Math.max(0, span));
          byId('calEvEndDate').value = toDateInputVal(shiftedEnd);
          if (this.modalData) {
            this.modalData.start_date = newStartStr;
            this.modalData.end_date = byId('calEvEndDate').value;
          }
        });
        byId('calEvEndDate').addEventListener('change', () => {
          const sStr = byId('calEvStartDate').value;
          const eStr = byId('calEvEndDate').value;
          if (!sStr || !eStr) return;
          if (eStr < sStr) {
            byId('calEvEndDate').value = sStr;
          }
          const [sy, sm, sd] = sStr.split('-').map(Number);
          const [ey, em, ed] = byId('calEvEndDate').value.split('-').map(Number);
          if (sy && ey && this.modalData) {
            const sD = new Date(sy, sm - 1, sd);
            const eD = new Date(ey, em - 1, ed);
            this.modalData.day_span = Math.max(0, Math.round((eD.getTime() - sD.getTime()) / 86400000));
            this.modalData.end_date = byId('calEvEndDate').value;
          }
        });
      }

      // Event modal: recurring scope toggle ('series' vs 'single'), exclude single occurrence & BYDAY weekdays
      root.querySelectorAll('[data-rec-scope]').forEach(btn => {
        btn.addEventListener('click', () => {
          syncEventFormDraft();
          const scope = btn.dataset.recScope === 'single' ? 'single' : 'series';
          this.modalData.edit_scope = scope;
          if (scope === 'single') {
            this.modalData.start_date = this.modalData.occ_start_date;
            this.modalData.start_time = this.modalData.occ_start_time;
            this.modalData.end_date = this.modalData.occ_end_date;
            this.modalData.end_time = this.modalData.occ_end_time;
          } else {
            this.modalData.start_date = this.modalData.series_start_date;
            this.modalData.start_time = this.modalData.series_start_time;
            this.modalData.end_date = this.modalData.series_end_date;
            this.modalData.end_time = this.modalData.series_end_time;
          }
          this.render();
        });
      });
      if (byId('calExcludeOccBtn')) {
        byId('calExcludeOccBtn').addEventListener('click', async () => {
          if (!this.modalData || !this.modalData.id) return;
          await this.excludeSingleOccurrence({ id: this.modalData.id }, this.modalData.occ_date);
        });
      }
      if (byId('calEvRecFreq')) {
        byId('calEvRecFreq').addEventListener('change', () => {
          syncEventFormDraft();
          this.render();
        });
      }
      root.querySelectorAll('.cal-byday-chk').forEach(chk => {
        chk.addEventListener('change', () => {
          syncEventFormDraft();
          const cur = Array.isArray(this.modalData.rec_byday) ? [...this.modalData.rec_byday] : [];
          const code = chk.value;
          if (chk.checked && !cur.includes(code)) cur.push(code);
          else if (!chk.checked) {
            const idx = cur.indexOf(code);
            if (idx >= 0) cur.splice(idx, 1);
          }
          this.modalData.rec_byday = BYDAY_CODES.filter(c => cur.includes(c));
          this.render();
        });
      });
      if (byId('calWeekdaysPresetBtn')) {
        byId('calWeekdaysPresetBtn').addEventListener('click', () => {
          syncEventFormDraft();
          this.modalData.rec_freq = 'WEEKLY';
          this.modalData.rec_byday = ['MO', 'TU', 'WE', 'TH', 'FR'];
          this.render();
        });
      }

      // Event modal: Copy & AI Prep/MoM buttons
      if (byId('calCopyEvBtn')) {
        byId('calCopyEvBtn').addEventListener('click', () => {
          const raw = this.modalData && this.modalData._rawEvent;
          if (raw) {
            this.modalMode = null;
            this.modalData = null;
            this.copyEvent(raw);
          }
        });
      }
      if (byId('calAiMomBtn')) {
        byId('calAiMomBtn').addEventListener('click', () => {
          syncEventFormDraft();
          const d = this.modalData || {};
          const attNames = (d.attendees || []).map(a => a.name || a.username || a.email).filter(Boolean).join(', ');
          const prompt = this.t('cal.ai_msg_event_mom', {
            title: d.title || '',
            date: `${d.start_date || ''} ${d.start_time || ''}`.trim(),
            attendees: attNames || '—',
            vfs_path: d.vfs_path || '—'
          });
          this.askCompagnon(prompt);
        });
      }

      // Event modal: Color swatches & color picker
      root.querySelectorAll('[data-pick-color]').forEach(btn => {
        btn.addEventListener('click', () => {
          syncEventFormDraft();
          this.modalData.color = String(btn.dataset.pickColor || '');
          this.render();
        });
      });
      if (byId('calEvColorPicker')) {
        byId('calEvColorPicker').addEventListener('input', (e) => {
          if (byId('calEvColor')) byId('calEvColor').value = e.target.value;
          if (this.modalData) this.modalData.color = e.target.value;
        });
      }

      // Event modal: RSVP response buttons (for invited users)
      root.querySelectorAll('.cal-rsvp-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const st = String(btn.dataset.rsvp || '');
          if (!st || !this.modalData || !this.modalData.id) return;
          const res = await this.api.post('calendar_rsvp_event', { event_id: this.modalData.id, status: st });
          if (res && res.success) {
            if (this.toast) this.toast.success(this.t('cal.rsvp_saved_toast'));
            this.modalData.my_rsvp_status = st;
            if (Array.isArray(res.attendees)) this.modalData.attendees = res.attendees;
            await this.loadEvents(false);
            this.render();
          } else if (this.toast) {
            this.toast.error((res && res.error) || this.t('cal.error_generic'));
          }
        });
      });

      // Event modal: Add / Remove Attendees
      if (byId('calAddAttendeeBtn')) {
        byId('calAddAttendeeBtn').addEventListener('click', () => {
          syncEventFormDraft();
          const uSel = byId('calInviteUserSel');
          const emInp = byId('calInviteEmailInput');
          const list = Array.isArray(this.modalData.attendees) ? this.modalData.attendees : [];
          if (uSel && uSel.value) {
            const uid = Number(uSel.value);
            const u = (this.shareTargets.users || []).find(x => Number(x.id) === uid);
            if (u && !list.some(a => Number(a.user_id) === uid)) {
              list.push({ user_id: uid, username: u.username, name: u.display_name || u.username, email: '', status: 'pending' });
            }
          }
          if (emInp && emInp.value.trim()) {
            const em = emInp.value.trim();
            if (!list.some(a => String(a.email || '').toLowerCase() === em.toLowerCase())) {
              list.push({ user_id: null, username: '', name: em.split('@')[0] || em, email: em, status: 'pending' });
            }
          }
          this.modalData.attendees = list;
          this.render();
        });
      }
      root.querySelectorAll('.cal-rm-att-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          syncEventFormDraft();
          const idx = Number(btn.dataset.attIdx);
          if (Array.isArray(this.modalData.attendees) && idx >= 0) {
            this.modalData.attendees.splice(idx, 1);
            this.render();
          }
        });
      });

      // Event modal: Add / Remove / Run Now Automations
      if (byId('calAddAutoBtn')) {
        byId('calAddAutoBtn').addEventListener('click', () => {
          syncEventFormDraft();
          const trig = byId('calAutoTrigSel')?.value || 'on_start';
          const act = byId('calAutoActSel')?.value || 'create_mom';
          const targetVal = byId('calAutoTargetInput')?.value.trim() || '';
          const list = Array.isArray(this.modalData.automations) ? this.modalData.automations : [];
          if (list.length >= 5) return;
          const cfg = act === 'create_mom'
            ? { dir: targetVal || 'Documents' }
            : { to: targetVal };
          list.push({
            id: 'auto_' + Date.now().toString(36),
            trigger: trig,
            offset_minutes: 0,
            action: act,
            config: cfg
          });
          this.modalData.automations = list;
          this.render();
        });
      }
      root.querySelectorAll('.cal-rm-auto-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          syncEventFormDraft();
          const idx = Number(btn.dataset.autoIdx);
          if (Array.isArray(this.modalData.automations) && idx >= 0) {
            this.modalData.automations.splice(idx, 1);
            this.render();
          }
        });
      });
      if (byId('calRunAutosNowBtn')) {
        byId('calRunAutosNowBtn').addEventListener('click', async () => {
          if (!this.modalData || !this.modalData.id) return;
          const res = await this.api.post('calendar_run_event_automations', { event_id: this.modalData.id });
          if (res && res.success) {
            if (res.vfs_path) this.modalData.vfs_path = res.vfs_path;
            if (this.toast) this.toast.success(this.t('cal.auto_ran_toast', { count: (res.results || []).length }));
            await this.loadEvents(false);
            this.render();
          } else if (this.toast) {
            this.toast.error((res && res.error) || this.t('cal.error_generic'));
          }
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
          const byday = Array.isArray(this.modalData.rec_byday) ? this.modalData.rec_byday : [];
          const rrule = buildRruleUi(freq, cnt, byday);
          const isSingleSplit = Boolean(this.modalData.id && this.modalData.is_recurring && this.modalData.edit_scope === 'single');

          const evPayload = {
            id: this.modalData.id || 0,
            calendar_id: Number(byId('calEvCalId')?.value || 0),
            title: byId('calEvTitle')?.value.trim() || '',
            color: byId('calEvColor')?.value || '',
            all_day: allDay,
            start_ts: sTs,
            end_ts: eTs,
            timezone: getBrowserTimezone(),
            rrule: isSingleSplit ? '' : rrule,
            reminder_minutes: Number(byId('calEvReminder')?.value || 0),
            location: byId('calEvLocation')?.value.trim() || '',
            vfs_path: byId('calEvVfsPath')?.value.trim() || '',
            description: byId('calEvDesc')?.value || '',
            attendees: Array.isArray(this.modalData.attendees) ? this.modalData.attendees : [],
            automations: Array.isArray(this.modalData.automations) ? this.modalData.automations : []
          };

          const res = isSingleSplit
            ? await this.api.post('calendar_edit_single_occurrence', {
                event_id: this.modalData.id,
                occurrence_date: this.modalData.occ_date,
                event: evPayload
              })
            : await this.api.post('calendar_save_event', evPayload);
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
          const srcUrl = byId('calSourceUrlInput')?.value.trim() || '';
          const res = await this.api.post('calendar_save_calendar', {
            id: this.modalData.id || 0,
            name: byId('calNameInput')?.value.trim() || '',
            color: byId('calColorInput')?.value || '#3b82f6',
            timezone: byId('calTzInput')?.value.trim() || 'Europe/Paris',
            source_url: srcUrl,
            booking_enabled: Boolean(byId('calBookingEnabled')?.checked),
            booking_config: {
              duration_min: Number(byId('calBookDur')?.value || 30),
              work_start_hour: Number(byId('calBookStartH')?.value || 9),
              work_end_hour: Number(byId('calBookEndH')?.value || 18)
            }
          });
          if (res && res.success) {
            if (this.toast) this.toast.success(this.t('cal.cal_saved_toast'));
            const savedCalId = res.calendar && res.calendar.id;
            closeModal();
            if (srcUrl && savedCalId) {
              await this.syncSubscription(savedCalId);
            } else {
              await this.loadAll();
            }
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
            color: ev.effective_color || ev.color || '',
            rrule: ev.rrule || '',
            location: ev.location || '',
            vfs_path: ev.vfs_path || '',
            attendees: Array.isArray(ev.attendees) ? ev.attendees.slice(0, 15).map(a => ({ username: a.username || '', name: a.name || '', status: a.status || 'pending' })) : [],
            automations: Array.isArray(ev.automations) ? ev.automations.map(r => ({ trigger: r.trigger, action: r.action })) : [],
            is_invitation: Boolean(ev.is_invitation),
            my_rsvp_status: ev.my_rsvp_status || null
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
              color: { type: 'string', description: 'Optional custom hex color (e.g. "#8b5cf6").' },
              attendees: { type: 'array', items: { type: 'string' }, description: 'Optional Atelier usernames or emails to invite.' },
              automations: { type: 'array', items: { type: 'object' }, description: 'Optional start/end automations (create_mom, send_email, send_recap_email).' },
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
          color: String(args.color || ''),
          start_iso: String(args.start_iso),
          end_iso: args.end_iso ? String(args.end_iso) : undefined,
          timezone: getBrowserTimezone(),
          all_day: Boolean(args.all_day),
          rrule: String(args.rrule || ''),
          location: String(args.location || ''),
          description: String(args.description || ''),
          reminder_minutes: Number(args.reminder_minutes || 15),
          vfs_path: String(args.vfs_path || ''),
          attendees: Array.isArray(args.attendees) ? args.attendees : [],
          automations: Array.isArray(args.automations) ? args.automations : []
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
        const payload = {
          id: target.id,
          calendar_id: target.calendar_id,
          timezone: getBrowserTimezone()
        };
        if (args.title !== undefined) payload.title = String(args.title);
        if (args.color !== undefined) payload.color = String(args.color);
        if (args.start_iso !== undefined) payload.start_iso = String(args.start_iso);
        if (args.end_iso !== undefined) payload.end_iso = String(args.end_iso);
        if (args.location !== undefined) payload.location = String(args.location);
        if (args.description !== undefined) payload.description = String(args.description);
        if (args.vfs_path !== undefined) payload.vfs_path = String(args.vfs_path);
        if (Array.isArray(args.attendees)) payload.attendees = args.attendees;
        if (Array.isArray(args.automations)) payload.automations = args.automations;
        const res = await this.api.post('calendar_save_event', payload);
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
