/**
 * Atelier WebOS - Phase H (Lot 4): Global Command Palette (`Ctrl+Shift+P`)
 * Spotlight / Raycast-style keyboard command launcher providing:
 *   - Instant SQLite file & folder search (`search_file_index`)
 *   - Application launcher (all enabled apps from `sys.appManager`)
 *   - Live Theme & Explorer View switching
 *   - System & Productivity quick actions (Focus/Pomodoro, Compagnon, New from Template, Trash, Fullscreen)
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

  class CommandPaletteService {
    constructor() {
      this.isOpen = false;
      this.backdropEl = null;
      this.inputEl = null;
      this.listEl = null;
      this.items = [];
      this.fileItems = [];
      this.selectedIndex = 0;
      this._searchTimer = null;
      this._searchSeq = 0;
      this._initialized = false;
      this._customCommands = [];
    }

    init() {
      if (this._initialized) return;
      this._initialized = true;

      if (window.sys && window.sys.shortcuts && typeof window.sys.shortcuts.register === 'function') {
        window.sys.shortcuts.register('ctrl+shift+p', () => this.toggle(), {
          scope: 'global',
          forceInInputs: true,
          description: 'Command Palette'
        });
        window.sys.shortcuts.register('meta+shift+p', () => this.toggle(), {
          scope: 'global',
          forceInInputs: true,
          description: 'Command Palette'
        });
      }

      // Fallback direct listener in case ShortcutManager isn't active in a test or early boot
      window.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.shiftKey && String(e.key || '').toLowerCase() === 'p') {
          e.preventDefault();
          e.stopPropagation();
          this.toggle();
        }
      });

      const hdrBtn = document.getElementById('commandPaletteHeaderBtn');
      if (hdrBtn && !hdrBtn._cpBound) {
        hdrBtn._cpBound = true;
        hdrBtn.onclick = () => this.toggle();
      }
    }

    registerCommand(cmd) {
      if (!cmd || !cmd.id || typeof cmd.run !== 'function') return;
      this._customCommands = this._customCommands.filter(c => c.id !== cmd.id);
      this._customCommands.push(cmd);
    }

    toggle() {
      if (this.isOpen) this.close();
      else this.open();
    }

    _norm(str) {
      return String(str == null ? '' : str)
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
    }

    _scoreMatch(query, text) {
      if (!query) return 1;
      const q = this._norm(query).trim();
      const s = this._norm(text);
      if (!q) return 1;
      if (s === q) return 100;
      if (s.startsWith(q)) return 80;
      const idx = s.indexOf(q);
      if (idx !== -1) return 60 - Math.min(20, idx);
      // Subsequence fuzzy match
      let qi = 0;
      for (let i = 0; i < s.length && qi < q.length; i++) {
        if (s[i] === q[qi]) qi++;
      }
      return qi === q.length ? 25 : 0;
    }

    _getExplorerApp() {
      return window.explorerApp || window.ExplorerApp || null;
    }

    collectStaticCommands() {
      const cmds = [];
      const catApps = t('palette.cat_apps');
      const catThemes = t('palette.cat_themes');
      const catViews = t('palette.cat_views');
      const catActions = t('palette.cat_actions');

      // 1. Registered Applications
      const appMgr = window.sys && window.sys.appManager;
      try {
        const apps = (appMgr && typeof appMgr.getAllApps === 'function') ? appMgr.getAllApps() : [];
        apps.forEach((raw) => {
          const app = (raw && raw.manifest) ? raw.manifest : raw;
          if (!app || !app.id || app.id === 'taskbar') return;
          const title = (appMgr && typeof appMgr.getAppTitle === 'function')
            ? appMgr.getAppTitle(app.id)
            : (app.name || app.id);
          cmds.push({
            id: `app:${app.id}`,
            category: catApps,
            icon: app.icon || '🗔',
            title,
            subtitle: app.description || app.id,
            keywords: `${app.id} ${title} ${app.category || ''}`,
            run: () => {
              if (appMgr && typeof appMgr.launchApp === 'function') {
                appMgr.launchApp(app.id);
              }
            }
          });
        });
      } catch (e) {}

      // 2. Quick System & Productivity Actions
      cmds.push({
        id: 'act:new-explorer',
        category: catActions,
        icon: '🗂️',
        title: t('palette.act_new_explorer'),
        subtitle: t('palette.act_new_explorer_desc'),
        keywords: 'explorer window new folder files explorateur fenetre',
        run: () => {
          const exp = this._getExplorerApp();
          if (exp && typeof exp.open === 'function') {
            exp.open({ newWindow: true });
          } else if (appMgr) {
            appMgr.launchApp('explorer', { newWindow: true });
          }
        }
      });

      cmds.push({
        id: 'act:new-template',
        category: catActions,
        icon: '✨',
        title: t('palette.act_new_template'),
        subtitle: t('palette.act_new_template_desc'),
        keywords: 'template modele document markdown csv nouveau',
        run: () => {
          const exp = this._getExplorerApp();
          const inst = exp && typeof exp.getActiveInstance === 'function'
            ? exp.getActiveInstance()
            : null;
          if (inst && typeof inst.openTemplatePickerModal === 'function') {
            inst.openTemplatePickerModal();
          } else if (exp && typeof exp.open === 'function') {
            const created = exp.open();
            if (created && typeof created.openTemplatePickerModal === 'function') {
              setTimeout(() => created.openTemplatePickerModal(), 250);
            }
          }
        }
      });

      cmds.push({
        id: 'act:focus-pomodoro',
        category: catActions,
        icon: '🍅',
        title: t('palette.act_focus'),
        subtitle: t('palette.act_focus_desc'),
        keywords: 'focus pomodoro timer sound rain wind pink ambiance pluie vent bruit rose',
        run: () => {
          if (window.sys && window.sys.focus && typeof window.sys.focus.togglePopover === 'function') {
            window.sys.focus.togglePopover();
          }
        }
      });

      cmds.push({
        id: 'act:copilot',
        category: catActions,
        icon: '🤖',
        title: t('palette.act_copilot'),
        subtitle: 'Ctrl+K',
        keywords: 'compagnon ai assistant copilot chat',
        run: () => {
          if (window.sys && window.sys.copilot && typeof window.sys.copilot.toggle === 'function') {
            window.sys.copilot.toggle();
          }
        }
      });

      cmds.push({
        id: 'act:trash',
        category: catActions,
        icon: '🗑️',
        title: t('palette.act_open_trash'),
        subtitle: t('palette.act_open_trash_desc'),
        keywords: 'corbeille trash deleted restore',
        run: () => {
          const exp = this._getExplorerApp();
          const inst = exp && typeof exp.getActiveInstance === 'function'
            ? exp.getActiveInstance()
            : (exp && typeof exp.open === 'function' ? exp.open() : null);
          if (inst && typeof inst.openTrashView === 'function') {
            inst.openTrashView();
          }
        }
      });

      cmds.push({
        id: 'act:expose-overview',
        category: catActions,
        icon: '⊞',
        title: t('wm.expose_title'),
        subtitle: 'Alt+`',
        keywords: 'expose overview fenetres bureaux virtuels workspaces snap',
        run: () => {
          if (window.WindowManager && typeof window.WindowManager.toggleExpose === 'function') {
            window.WindowManager.toggleExpose();
          }
        }
      });

      cmds.push({
        id: 'act:wallpaper-picker',
        category: catActions,
        icon: '🖼️',
        title: t('desktop.ctx_wallpaper'),
        subtitle: t('desktop.wp_picker_title'),
        keywords: 'fond ecran wallpaper dock barre taches apparence bureau',
        run: () => {
          if (window.sys && window.sys.wallpaper && typeof window.sys.wallpaper.openQuickPicker === 'function') {
            window.sys.wallpaper.openQuickPicker();
          }
        }
      });

      cmds.push({
        id: 'act:notifications',
        category: catActions,
        icon: '🔔',
        title: t('notif.title'),
        subtitle: t('notif.subtitle'),
        keywords: 'notifications alertes rappels cloche historique',
        run: () => {
          if (window.sys && window.sys.notifications && typeof window.sys.notifications.toggle === 'function') {
            window.sys.notifications.toggle();
          }
        }
      });

      cmds.push({
        id: 'act:onboarding-tour',
        category: catActions,
        icon: '🧭',
        title: t('palette.act_onboarding_tour'),
        subtitle: t('palette.act_onboarding_tour_desc'),
        keywords: 'onboarding tour bienvenue guide aide tutoriel first launch',
        run: () => {
          if (window.sys && window.sys.onboarding && typeof window.sys.onboarding.startFirstLaunch === 'function') {
            window.sys.onboarding.startFirstLaunch();
          }
        }
      });

      cmds.push({
        id: 'act:creative-hub',
        category: catActions,
        icon: '🎨',
        title: t('palette.act_creative_hub'),
        subtitle: t('palette.act_creative_hub_desc'),
        keywords: 'creatif creative para inbox projects templates tuto tutoriel workflow',
        run: () => {
          if (window.sys && window.sys.onboarding && typeof window.sys.onboarding.openCreativeHub === 'function') {
            window.sys.onboarding.openCreativeHub();
          }
        }
      });

      cmds.push({
        id: 'act:fullscreen',
        category: catActions,
        icon: '⛶',
        title: t('palette.act_fullscreen'),
        subtitle: 'F11',
        keywords: 'fullscreen plein ecran',
        run: () => {
          if (document.fullscreenElement && document.exitFullscreen) {
            document.exitFullscreen().catch(() => {});
          } else if (document.documentElement && document.documentElement.requestFullscreen) {
            document.documentElement.requestFullscreen().catch(() => {});
          }
        }
      });

      // 3. Explorer Views
      const viewModes = [
        { id: 'list', icon: '☰', labelKey: 'view.list' },
        { id: 'grid', icon: '▦', labelKey: 'view.grid' },
        { id: 'mosaic', icon: '☷', labelKey: 'view.mosaic' },
        { id: 'polaroid', icon: '🖼️', labelKey: 'view.polaroid' }
      ];
      viewModes.forEach((vm) => {
        const label = t(vm.labelKey);
        cmds.push({
          id: `view:${vm.id}`,
          category: catViews,
          icon: vm.icon,
          title: t('palette.switch_view', { view: label }),
          subtitle: vm.id,
          keywords: `view vue explorer ${vm.id} ${label}`,
          run: () => {
            const exp = this._getExplorerApp();
            const inst = exp && typeof exp.getActiveInstance === 'function'
              ? exp.getActiveInstance()
              : null;
            if (inst && typeof inst.setViewMode === 'function') {
              inst.setViewMode(vm.id);
            }
          }
        });
      });

      // 4. Themes (`window.sys.theme` / `window.ThemeEngine` is already an instance, not a class)
      try {
        const themeEngine =
          (window.sys && window.sys.theme) ||
          (window.desktop && window.desktop.themeEngine) ||
          (typeof window.ThemeEngine === 'function' ? new window.ThemeEngine() : window.ThemeEngine) ||
          null;
        const themes = (themeEngine && typeof themeEngine.getThemes === 'function')
          ? themeEngine.getThemes()
          : ((themeEngine && Array.isArray(themeEngine.themes)) ? themeEngine.themes : []);
        themes.forEach((th) => {
          cmds.push({
            id: `theme:${th.id}`,
            category: catThemes,
            icon: '🎨',
            title: t('palette.switch_theme', { theme: th.name || th.id }),
            subtitle: th.id,
            keywords: `theme couleur dark light ${th.id} ${th.name || ''}`,
            run: () => {
              if (window.SettingsApp && typeof window.SettingsApp.setTheme === 'function') {
                window.SettingsApp.setTheme(th.id);
              } else if (window.desktop && window.desktop.themeEngine && typeof window.desktop.themeEngine.applyTheme === 'function') {
                window.desktop.themeEngine.applyTheme(th.id);
              } else {
                document.documentElement.setAttribute('data-theme', th.id);
                document.body.setAttribute('data-theme', th.id);
                try { localStorage.setItem('atelier_active_theme', th.id); } catch (e) {}
              }
            }
          });
        });
      } catch (e) {}

      // 5. Custom registered commands
      this._customCommands.forEach((c) => cmds.push(c));
      return cmds;
    }

    filterCommands(query) {
      const q = String(query || '').trim();
      const staticCmds = this.collectStaticCommands();
      const scored = [];
      staticCmds.forEach((c) => {
        const sc = Math.max(
          this._scoreMatch(q, c.title),
          this._scoreMatch(q, c.subtitle),
          this._scoreMatch(q, c.keywords)
        );
        if (sc > 0) scored.push({ item: c, score: sc });
      });
      scored.sort((a, b) => b.score - a.score);
      const merged = [
        ...this.fileItems,
        ...scored.slice(0, 24).map(x => x.item)
      ];
      return merged;
    }

    open() {
      if (this.isOpen) return;
      this.isOpen = true;
      this.fileItems = [];
      this.selectedIndex = 0;

      const backdrop = document.createElement('div');
      backdrop.className = 'cmd-palette-backdrop';
      backdrop.setAttribute('role', 'dialog');
      backdrop.setAttribute('aria-modal', 'true');
      backdrop.setAttribute('aria-label', t('palette.title'));

      backdrop.innerHTML = `
        <div class="cmd-palette-card">
          <div class="cmd-palette-input-row">
            <span class="cmd-palette-search-icon" aria-hidden="true">⌘</span>
            <input type="text" class="cmd-palette-input" autocomplete="off" spellcheck="false"
              placeholder="${esc(t('palette.placeholder'))}" />
            <kbd class="cmd-palette-kbd">ESC</kbd>
          </div>
          <div class="cmd-palette-results" role="listbox"></div>
          <div class="cmd-palette-footer">
            <span><kbd>↑</kbd><kbd>↓</kbd> ${esc(t('palette.hint_navigate'))}</span>
            <span><kbd>↵</kbd> ${esc(t('palette.hint_execute'))}</span>
            <span><kbd>Ctrl+Shift+P</kbd></span>
          </div>
        </div>
      `;

      backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) this.close();
      });

      document.body.appendChild(backdrop);
      this.backdropEl = backdrop;
      this.inputEl = backdrop.querySelector('.cmd-palette-input');
      this.listEl = backdrop.querySelector('.cmd-palette-results');

      this.inputEl.addEventListener('input', () => {
        const q = this.inputEl.value;
        this.selectedIndex = 0;
        this.renderList(q);
        this._scheduleFileSearch(q);
      });

      this.inputEl.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          e.preventDefault();
          this.close();
        } else if (e.key === 'ArrowDown') {
          e.preventDefault();
          if (this.items.length > 0) {
            this.selectedIndex = (this.selectedIndex + 1) % this.items.length;
            this._highlightSelected();
          }
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          if (this.items.length > 0) {
            this.selectedIndex = (this.selectedIndex - 1 + this.items.length) % this.items.length;
            this._highlightSelected();
          }
        } else if (e.key === 'Enter') {
          e.preventDefault();
          this._executeSelected();
        }
      });

      this.renderList('');
      setTimeout(() => {
        if (this.inputEl) this.inputEl.focus();
      }, 15);
    }

    _scheduleFileSearch(query) {
      if (this._searchTimer) clearTimeout(this._searchTimer);
      const q = String(query || '').trim();
      if (q.length < 2 || !window.sys || !window.sys.api || typeof window.sys.api.get !== 'function') {
        this.fileItems = [];
        return;
      }
      const seq = ++this._searchSeq;
      this._searchTimer = setTimeout(async () => {
        try {
          const e2eeSvc = window.sys && window.sys.e2ee;
          const useE2eeIdx = Boolean(
            e2eeSvc && typeof e2eeSvc.isE2eeActive === 'function' && e2eeSvc.isE2eeActive()
            && typeof e2eeSvc.isUnlocked === 'function' && e2eeSvc.isUnlocked()
            && typeof e2eeSvc.searchEncryptedIndex === 'function'
          );
          const [res, e2eeHits] = await Promise.all([
            window.sys.api.get('search_file_index', { q, limit: 10 }),
            useE2eeIdx ? e2eeSvc.searchEncryptedIndex(q).catch(() => []) : Promise.resolve([])
          ]);
          if (!this.isOpen || seq !== this._searchSeq) return;
          const rows = (res && res.success && Array.isArray(res.results)) ? res.results.slice() : [];
          const seenPaths = new Set(rows.map((r) => String((r && (r.path || r.rel_path)) || '').toLowerCase()));
          for (const eh of (Array.isArray(e2eeHits) ? e2eeHits.slice(0, 10) : [])) {
            const ep = String((eh && eh.path) || '').replace(/^\/+/, '');
            if (!ep || seenPaths.has(ep.toLowerCase())) continue;
            const em = String((eh && eh.mime) || '');
            const eCat = em.startsWith('image/') ? 'image' : (em.startsWith('video/') ? 'video' : (em.startsWith('audio/') ? 'audio' : 'doc'));
            rows.push({
              path: ep,
              name: (eh && eh.name) || ep.split('/').pop() || ep,
              category: eCat,
              e2ee: true,
              file_url: `system/endpoints/thumb.php?file=${encodeURIComponent(ep)}&raw=1`
            });
            seenPaths.add(ep.toLowerCase());
          }
          const catFiles = t('palette.cat_files');
          this.fileItems = rows.slice(0, 15).map((f) => {
            const p = f.path || f.rel_path || '';
            const name = f.name || p.split('/').pop() || p;
            const baseIcon = f.category === 'image' ? '🖼️' : (f.category === 'video' ? '🎬' : (f.category === 'audio' ? '🎵' : (f.category === 'archive' ? '📦' : '📄')));
            const icon = f.e2ee ? '🔐' : baseIcon;
            return {
              id: `file:${p}`,
              category: catFiles,
              icon,
              title: name,
              subtitle: p,
              run: () => {
                if (window.sys && typeof window.sys.openFile === 'function') {
                  window.sys.openFile({ ...f, path: p, name });
                } else if (window.ExplorerApp && typeof window.ExplorerApp.open === 'function') {
                  const dir = p.includes('/') ? p.slice(0, p.lastIndexOf('/')) : '';
                  window.ExplorerApp.open({ dir });
                }
              }
            };
          });
          this.renderList(this.inputEl ? this.inputEl.value : q);
        } catch (err) {
          // Graceful degradation if index is offline
        }
      }, 160);
    }

    renderList(query) {
      if (!this.listEl) return;
      this.items = this.filterCommands(query);
      if (this.selectedIndex >= this.items.length) this.selectedIndex = 0;

      if (this.items.length === 0) {
        this.listEl.innerHTML = `<div class="cmd-palette-empty">${esc(t('palette.empty'))}</div>`;
        return;
      }

      let html = '';
      let lastCat = '';
      this.items.forEach((item, idx) => {
        if (item.category !== lastCat) {
          lastCat = item.category;
          html += `<div class="cmd-palette-cat">${esc(item.category)}</div>`;
        }
        const activeCls = idx === this.selectedIndex ? ' active' : '';
        const iconHtml = (window.IconHelper && typeof window.IconHelper.renderAppIcon === 'function')
          ? window.IconHelper.renderAppIcon(item.icon || '⚡')
          : esc(item.icon || '⚡');
        html += `
          <button type="button" class="cmd-palette-item${activeCls}" data-idx="${idx}" role="option" aria-selected="${idx === this.selectedIndex ? 'true' : 'false'}">
            <span class="cmd-palette-item-icon">${iconHtml}</span>
            <span class="cmd-palette-item-main">
              <span class="cmd-palette-item-title">${esc(item.title)}</span>
              ${item.subtitle ? `<span class="cmd-palette-item-sub">${esc(item.subtitle)}</span>` : ''}
            </span>
          </button>`;
      });

      this.listEl.innerHTML = html;
      this.listEl.querySelectorAll('.cmd-palette-item').forEach((btn) => {
        btn.onmouseenter = () => {
          this.selectedIndex = parseInt(btn.dataset.idx, 10) || 0;
          this._highlightSelected(false);
        };
        btn.onclick = () => {
          this.selectedIndex = parseInt(btn.dataset.idx, 10) || 0;
          this._executeSelected();
        };
      });
    }

    _highlightSelected(scroll = true) {
      if (!this.listEl) return;
      this.listEl.querySelectorAll('.cmd-palette-item').forEach((btn) => {
        const idx = parseInt(btn.dataset.idx, 10);
        const isSel = idx === this.selectedIndex;
        btn.classList.toggle('active', isSel);
        btn.setAttribute('aria-selected', isSel ? 'true' : 'false');
        if (isSel && scroll && typeof btn.scrollIntoView === 'function') {
          btn.scrollIntoView({ block: 'nearest' });
        }
      });
    }

    _executeSelected() {
      const target = this.items[this.selectedIndex];
      this.close();
      if (target && typeof target.run === 'function') {
        try { target.run(); } catch (err) { console.warn('[CommandPalette] Action error:', err); }
      }
    }

    close() {
      this.isOpen = false;
      if (this._searchTimer) {
        clearTimeout(this._searchTimer);
        this._searchTimer = null;
      }
      if (this.backdropEl && this.backdropEl.parentNode) {
        this.backdropEl.parentNode.removeChild(this.backdropEl);
      }
      this.backdropEl = null;
      this.inputEl = null;
      this.listEl = null;
    }
  }

  const instance = new CommandPaletteService();
  window.CommandPaletteService = CommandPaletteService;
  window.sys = window.sys || {};
  window.sys.commandPalette = instance;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => instance.init());
  } else {
    instance.init();
  }
})(window, document);
