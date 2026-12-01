/**
 * Atelier WebOS - Phase H (Lot 4): Collaborative Soft-Lock & Lightweight Presence Service
 * Warns non-blockingly when another user is actively editing the same VFS file,
 * offering "Open Read-Only", "Duplicate", or "Edit Anyway", with 30s heartbeats and clean release.
 */
(function (window, document) {
  'use strict';

  function t(key, params) {
    if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
      return window.I18nEngine.t(key, params);
    }
    if (window.desktop && typeof window.desktop.t === 'function') {
      return window.desktop.t(key, params);
    }
    return key;
  }

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  class FilePresenceService {
    constructor() {
      this._heldLocks = new Map(); // normalizedPath => { path, appId, timer }
      this._boundUnload = false;
    }

    _norm(path) {
      return String(path || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
    }

    _isLoggedIn() {
      return Boolean(
        window.IS_ADMIN ||
        window.ATELIER_CURRENT_USER ||
        (window.sys && window.sys.shares && typeof window.sys.shares.isLoggedIn === 'function' && window.sys.shares.isLoggedIn())
      );
    }

    _ensureUnloadHook() {
      if (this._boundUnload) return;
      this._boundUnload = true;
      window.addEventListener('beforeunload', () => {
        this.releaseAll();
      });
    }

    /**
     * Checks & acquires a soft-lock for `filePath`.
     * Returns `{ mode: 'edit' | 'readonly' | 'duplicate' | 'cancel', lock, duplicatedPath? }`.
     */
    async checkAndAcquire(filePath, options = {}) {
      const clean = this._norm(filePath);
      if (!clean || clean.startsWith('ext://') || !this._isLoggedIn() || !window.sys || !window.sys.api) {
        return { mode: 'edit', lock: null };
      }
      const appId = String(options.appId || 'editor');

      try {
        const res = await window.sys.api.post('file_lock_acquire', {
          path: clean,
          app_id: appId,
          force: false
        });
        if (!res || !res.success) {
          return { mode: 'edit', lock: null };
        }
        if (!res.locked_by_other) {
          this._startHeartbeat(clean, appId);
          return { mode: 'edit', lock: res.lock || null };
        }

        // Another user is actively editing -> non-blocking choice modal
        const choice = await this._promptConflict(clean, res.lock || {});
        if (choice === 'readonly') {
          return { mode: 'readonly', lock: res.lock || null };
        }
        if (choice === 'duplicate') {
          const dupPath = await this._duplicateFile(clean);
          return { mode: 'duplicate', lock: res.lock || null, duplicatedPath: dupPath };
        }
        if (choice === 'edit') {
          const forced = await window.sys.api.post('file_lock_acquire', {
            path: clean,
            app_id: appId,
            force: true
          });
          this._startHeartbeat(clean, appId);
          return { mode: 'edit', lock: (forced && forced.lock) || null };
        }
        return { mode: 'cancel', lock: res.lock || null };
      } catch (err) {
        return { mode: 'edit', lock: null };
      }
    }

    _startHeartbeat(cleanPath, appId) {
      this._ensureUnloadHook();
      const prev = this._heldLocks.get(cleanPath);
      if (prev && prev.timer) clearInterval(prev.timer);

      const timer = setInterval(() => {
        if (!window.sys || !window.sys.api) return;
        window.sys.api.post('file_lock_acquire', {
          path: cleanPath,
          app_id: appId,
          force: false
        }).catch(() => {});
      }, 30000);

      this._heldLocks.set(cleanPath, { path: cleanPath, appId, timer });
    }

    async release(filePath) {
      const clean = this._norm(filePath);
      if (!clean) return;
      const rec = this._heldLocks.get(clean);
      if (rec && rec.timer) clearInterval(rec.timer);
      this._heldLocks.delete(clean);

      if (!this._isLoggedIn() || !window.sys || !window.sys.api) return;
      try {
        await window.sys.api.post('file_lock_release', { path: clean });
      } catch (e) {}
    }

    releaseAll() {
      const paths = Array.from(this._heldLocks.keys());
      paths.forEach((p) => {
        const rec = this._heldLocks.get(p);
        if (rec && rec.timer) clearInterval(rec.timer);
        this._heldLocks.delete(p);
        if (window.sys && window.sys.api) {
          window.sys.api.post('file_lock_release', { path: p }).catch(() => {});
        }
      });
    }

    async _duplicateFile(cleanPath) {
      if (!window.sys || !window.sys.api || !window.sys.api.fs) return null;
      const slash = cleanPath.lastIndexOf('/');
      const parent = slash >= 0 ? cleanPath.slice(0, slash) : '';
      const base = slash >= 0 ? cleanPath.slice(slash + 1) : cleanPath;
      const dot = base.lastIndexOf('.');
      const stamp = new Date().toISOString().slice(11, 16).replace(':', '');
      const copyName = dot > 0
        ? `${base.slice(0, dot)}_copy_${stamp}${base.slice(dot)}`
        : `${base}_copy_${stamp}`;

      try {
        const res = await window.sys.api.fs.copyItem(cleanPath, parent, copyName);
        if (res && res.success) {
          const nextPath = parent ? `${parent}/${copyName}` : copyName;
          if (window.EventBus) {
            window.EventBus.emit('fs:changed', { action: 'copy', dir: parent });
          }
          if (window.sys.toast && typeof window.sys.toast.success === 'function') {
            window.sys.toast.success(t('presence.duplicated_ok', { name: copyName }));
          }
          return nextPath;
        }
      } catch (e) {}
      return null;
    }

    _promptConflict(cleanPath, lock) {
      return new Promise((resolve) => {
        const fileName = cleanPath.split('/').pop() || cleanPath;
        const holder = lock.holder_name || lock.holder_username || t('presence.unknown_user');
        const mins = Math.max(1, Math.round((Number(lock.age_seconds) || 0) / 60));

        const backdrop = document.createElement('div');
        backdrop.className = 'presence-lock-backdrop';
        backdrop.setAttribute('role', 'dialog');
        backdrop.setAttribute('aria-modal', 'true');
        backdrop.innerHTML = `
          <div class="presence-lock-card">
            <div class="presence-lock-header">
              <span>🔒 ${esc(t('presence.conflict_title'))}</span>
            </div>
            <div class="presence-lock-body">
              <p>${esc(t('presence.conflict_message', { name: fileName, holder, minutes: mins }))}</p>
            </div>
            <div class="presence-lock-actions">
              <button type="button" class="presence-btn presence-btn-primary" data-choice="readonly">👁️ ${esc(t('presence.btn_readonly'))}</button>
              <button type="button" class="presence-btn" data-choice="duplicate">📄 ${esc(t('presence.btn_duplicate'))}</button>
              <button type="button" class="presence-btn presence-btn-warn" data-choice="edit">✏️ ${esc(t('presence.btn_edit_anyway'))}</button>
            </div>
          </div>
        `;

        const done = (choice) => {
          if (backdrop.parentNode) backdrop.parentNode.removeChild(backdrop);
          resolve(choice);
        };

        backdrop.addEventListener('click', (e) => {
          if (e.target === backdrop) done('readonly');
        });
        backdrop.querySelectorAll('[data-choice]').forEach((btn) => {
          btn.onclick = () => done(btn.dataset.choice);
        });

        document.body.appendChild(backdrop);
      });
    }
  }

  const instance = new FilePresenceService();
  window.FilePresenceService = FilePresenceService;
  window.sys = window.sys || {};
  window.sys.presence = instance;
})(window, document);
