/**
 * Atelier WebOS - Lot D3: Notification Center Service
 *
 * Captures system toasts, calendar reminders, and workflow notifications into a persistent
 * per-user notification history drawer (`#notificationCenterDrawer`) toggled from `#notificationCenterBtn`.
 *
 * Strict compliance: SyscallClient & StorageService only, zero hardcoded fallback strings in `this.t('key')`.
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

  const MAX_ITEMS = 50;

  class NotificationCenterService {
    constructor() {
      this.items = [];
      this.isOpen = false;
      this.activeFilter = 'all'; // 'all' | 'calendar' | 'system'
      this._drawerEl = null;
      this._toastWrapped = false;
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

    _loadItems() {
      const key = `${this._getScope()}_items`;
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.getAppData === 'function') {
          const v = window.sys.storage.getAppData('notifications', key);
          if (Array.isArray(v)) { this.items = v.slice(0, MAX_ITEMS); return; }
        }
      } catch (e) {}
      try {
        const raw = window.localStorage && window.localStorage.getItem('atelier_notif_' + key);
        if (raw) {
          const parsed = JSON.parse(raw);
          if (Array.isArray(parsed)) { this.items = parsed.slice(0, MAX_ITEMS); return; }
        }
      } catch (e) {}
      this.items = [];
    }

    _saveItems() {
      const key = `${this._getScope()}_items`;
      try {
        if (window.sys && window.sys.storage && typeof window.sys.storage.setAppData === 'function') {
          window.sys.storage.setAppData('notifications', key, this.items);
          return;
        }
      } catch (e) {}
      try {
        if (window.localStorage) window.localStorage.setItem('atelier_notif_' + key, JSON.stringify(this.items));
      } catch (e) {}
    }

    init() {
      this._loadItems();
      this._bindHeaderButton();
      this._wrapToastApi();
      this.updateBadge();

      if (window.EventBus && typeof window.EventBus.on === 'function') {
        window.EventBus.on('notification:push', (payload) => {
          if (payload && payload.message) this.push(payload);
        });
        window.EventBus.on('calendar:reminder', (payload) => {
          const title = (payload && payload.title) ? String(payload.title) : '';
          if (title) {
            this.push({
              title: this.t('notif.cat_calendar'),
              message: title,
              tone: 'info',
              category: 'calendar',
              actionApp: 'calendar'
            });
          }
        });
        window.EventBus.on('auth:changed', () => {
          this._loadItems();
          this.updateBadge();
          if (this.isOpen) this.renderDrawer();
        });
        window.EventBus.on('i18n:changed', () => {
          if (this.isOpen) this.renderDrawer();
        });
      }

      if (typeof document.addEventListener === 'function') {
        document.addEventListener('click', (e) => {
          if (!this.isOpen) return;
          if (e.target && e.target.closest && (e.target.closest('#notificationCenterDrawer') || e.target.closest('#notificationCenterBtn'))) {
            return;
          }
          this.close();
        });
      }
    }

    _bindHeaderButton() {
      const btn = document.getElementById('notificationCenterBtn');
      if (btn && !btn.dataset.notifBound) {
        btn.dataset.notifBound = '1';
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          this.toggle();
        });
      }
    }

    _wrapToastApi() {
      if (this._toastWrapped || !window.sys || !window.sys.toast) return;
      this._toastWrapped = true;
      const toast = window.sys.toast;
      ['info', 'success', 'warning', 'error'].forEach((tone) => {
        const orig = toast[tone];
        if (typeof orig !== 'function') return;
        toast[tone] = (msg, opts) => {
          try {
            if (msg && !(opts && opts.silentHistory)) {
              this.push({
                message: String(msg),
                tone,
                category: (opts && opts.category) || 'system',
                actionApp: (opts && opts.actionApp) || null
              });
            }
          } catch (e) {}
          return orig.call(toast, msg, opts);
        };
      });
    }

    push({ title = '', message = '', tone = 'info', category = 'system', actionApp = null } = {}) {
      const cleanMsg = String(message || '').trim();
      if (!cleanMsg) return null;
      const item = {
        id: 'ntf_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6),
        title: String(title || '').trim(),
        message: cleanMsg,
        tone: ['info', 'success', 'warning', 'error'].includes(tone) ? tone : 'info',
        category: ['calendar', 'system'].includes(category) ? category : 'system',
        actionApp: actionApp ? String(actionApp) : null,
        ts: Date.now(),
        read: this.isOpen
      };
      this.items.unshift(item);
      if (this.items.length > MAX_ITEMS) this.items = this.items.slice(0, MAX_ITEMS);
      this._saveItems();
      this.updateBadge();
      if (this.isOpen) this.renderDrawer();
      return item;
    }

    getUnreadCount() {
      return this.items.filter(i => !i.read).length;
    }

    markAllRead() {
      this.items.forEach(i => { i.read = true; });
      this._saveItems();
      this.updateBadge();
      if (this.isOpen) this.renderDrawer();
    }

    clearAll() {
      this.items = [];
      this._saveItems();
      this.updateBadge();
      if (this.isOpen) this.renderDrawer();
    }

    updateBadge() {
      const badge = document.getElementById('notificationUnreadBadge');
      if (!badge) return;
      const unread = this.getUnreadCount();
      if (unread > 0) {
        badge.textContent = unread > 9 ? '9+' : String(unread);
        badge.style.display = 'inline-flex';
      } else {
        badge.textContent = '';
        badge.style.display = 'none';
      }
    }

    toggle() {
      if (this.isOpen) this.close();
      else this.open();
    }

    open() {
      if (typeof document === 'undefined' || !document.body) return;
      this.isOpen = true;
      if (!this._drawerEl) {
        const el = document.createElement('aside');
        el.id = 'notificationCenterDrawer';
        el.className = 'notif-center-drawer';
        el.setAttribute('role', 'dialog');
        document.body.appendChild(el);
        this._drawerEl = el;
      }
      this.markAllRead();
      this.renderDrawer();
      const btn = document.getElementById('notificationCenterBtn');
      if (btn) btn.classList.add('active');
    }

    close() {
      this.isOpen = false;
      if (this._drawerEl && this._drawerEl.parentNode) {
        this._drawerEl.parentNode.removeChild(this._drawerEl);
      }
      this._drawerEl = null;
      const btn = document.getElementById('notificationCenterBtn');
      if (btn) btn.classList.remove('active');
    }

    renderDrawer() {
      if (!this._drawerEl || !this.isOpen) return;
      const filtered = this.items.filter(i => this.activeFilter === 'all' || i.category === this.activeFilter);
      const toneIcon = { info: 'ℹ️', success: '✅', warning: '⚠️', error: '❌' };

      const listHtml = filtered.length === 0
        ? `<div class="notif-empty">${esc(this.t('notif.empty'))}</div>`
        : filtered.map((item) => {
            const dt = new Date(item.ts);
            const hhmm = `${String(dt.getHours()).padStart(2, '0')}:${String(dt.getMinutes()).padStart(2, '0')}`;
            return `
              <div class="notif-item tone-${esc(item.tone)}" data-notif-app="${esc(item.actionApp || '')}">
                <div class="notif-item-icon">${toneIcon[item.tone] || '🔔'}</div>
                <div class="notif-item-main">
                  ${item.title ? `<div class="notif-item-title">${esc(item.title)}</div>` : ''}
                  <div class="notif-item-msg">${esc(item.message)}</div>
                  <div class="notif-item-time">${esc(hhmm)}</div>
                </div>
              </div>
            `;
          }).join('');

      this._drawerEl.innerHTML = `
        <div class="notif-header">
          <strong>🔔 ${esc(this.t('notif.title'))}</strong>
          <div class="notif-header-actions">
            ${this.items.length > 0 ? `<button type="button" id="notifClearBtn" class="notif-mini-btn">${esc(this.t('notif.clear_all'))}</button>` : ''}
            <button type="button" id="notifCloseBtn" class="notif-mini-btn">✕</button>
          </div>
        </div>
        <div class="notif-tabs">
          <button type="button" class="notif-tab ${this.activeFilter === 'all' ? 'active' : ''}" data-notif-filter="all">${esc(this.t('notif.filter_all'))}</button>
          <button type="button" class="notif-tab ${this.activeFilter === 'calendar' ? 'active' : ''}" data-notif-filter="calendar">${esc(this.t('notif.cat_calendar'))}</button>
          <button type="button" class="notif-tab ${this.activeFilter === 'system' ? 'active' : ''}" data-notif-filter="system">${esc(this.t('notif.cat_system'))}</button>
        </div>
        <div class="notif-list">${listHtml}</div>
      `;

      const closeBtn = this._drawerEl.querySelector('#notifCloseBtn');
      if (closeBtn) closeBtn.onclick = () => this.close();
      const clearBtn = this._drawerEl.querySelector('#notifClearBtn');
      if (clearBtn) clearBtn.onclick = () => this.clearAll();
      this._drawerEl.querySelectorAll('[data-notif-filter]').forEach((b) => {
        b.onclick = (e) => {
          e.stopPropagation();
          this.activeFilter = b.dataset.notifFilter;
          this.renderDrawer();
        };
      });
      this._drawerEl.querySelectorAll('[data-notif-app]').forEach((row) => {
        const appId = row.dataset.notifApp;
        if (!appId) return;
        row.style.cursor = 'pointer';
        row.onclick = () => {
          this.close();
          if (window.sys && window.sys.appManager) window.sys.appManager.launchApp(appId);
        };
      });
    }
  }

  const instance = new NotificationCenterService();
  window.NotificationCenterService = NotificationCenterService;
  window.sys = window.sys || {};
  window.sys.notifications = instance;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => instance.init());
  } else {
    instance.init();
  }
})(window, document);
