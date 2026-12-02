/**
 * Atelier by GallusTech - Archive Manager Application
 * Autonomous archive inspector displaying internal file structures, unpacked sizes, search filter, and compression stats in WebOS Windows.
 */
(function (window) {
  'use strict';

  const ArchiveViewerPlugin = {
    id: 'archive-viewer',
    nameKey: 'viewer.archive',
    categories: ['archive'],
    extensions: ['zip', 'tar', 'gz', 'bz2', '7z', 'rar', 'xz', 'tgz'],
    mimeTypes: ['application/zip', 'application/x-tar', 'application/gzip', 'application/x-7z-compressed', 'application/x-rar-compressed'],
    defaultTarget: 'pip',
    supportsFullscreen: true,
    supportsPip: true,
    cssPath: 'apps/archive-manager/manager.css',
    instances: new Map(),

    async open(file, options = {}, ctx = null) {
      const effectiveCtx = (ctx && ctx.state) ? ctx : (
        (window.explorerApp && typeof window.explorerApp.getActiveInstance === 'function' && window.explorerApp.getActiveInstance())
        || {
          state: {
            filteredFiles: [file],
            files: [file],
            isAdmin: !!window.IS_ADMIN,
            userRights: {}
          },
          t: (k, p) => (window.I18nEngine ? window.I18nEngine.t(k, p) : k),
          escapeHtml: (s) => (s ? String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;') : '')
        }
      );

      const filesList = (effectiveCtx.state && Array.isArray(effectiveCtx.state.filteredFiles)) ? effectiveCtx.state.filteredFiles : [file];
      const foundIdx = filesList.findIndex(f => f.path === file.path);
      const index = (typeof options.index === 'number') ? options.index : (foundIdx !== -1 ? foundIdx : 0);

      const canDownloadItem = effectiveCtx.state.isAdmin || (effectiveCtx.state.userRights ? effectiveCtx.state.userRights.can_download_item : true);
      const cleanPathId = encodeURIComponent(file.path).replace(/%/g, '_');
      const winId = `archive-${cleanPathId}`;

      // 1. WebOS Window Manager Mode (Primary)
      if (window.WindowManager) {
        const defaultW = Math.min(840, Math.max(480, Math.round(window.innerWidth * 0.75)));
        const defaultH = Math.min(580, Math.max(360, Math.round(window.innerHeight * 0.70)));
        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle('archive-manager')
          : (effectiveCtx.t('apps.archive-manager.title'));

        let keyHandler = null;

        const win = window.WindowManager.createWindow({
          id: winId,
          appId: 'archive-manager',
          appName: appTitle,
          fileName: file.name,
          title: `${appTitle} : ${file.name}`,
          icon: '📦',
          width: defaultW,
          height: defaultH,
          content: `
            <div class="webos-archive-container" style="width:100%;height:100%;display:flex;flex-direction:column;background:#0d1117;color:#c9d1d9;overflow:hidden;">
              <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 16px;background:rgba(255,255,255,0.03);border-bottom:1px solid rgba(255,255,255,0.08);gap:10px;">
                <span style="font-size:0.9rem;font-weight:600;color:#f8fafc;">📦 ${effectiveCtx.escapeHtml(file.name)}</span>
                <div style="display:flex;gap:10px;align-items:center;">
                  <input type="text" id="archiveFilterInput-${cleanPathId}" data-i18n-placeholder="archive.filter_placeholder" placeholder="${effectiveCtx.escapeHtml(effectiveCtx.t('archive.filter_placeholder'))}" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.15);color:#fff;border-radius:12px;padding:4px 10px;font-size:0.8rem;outline:none;" />
                  ${canDownloadItem ? `<a href="${file.file_url}" download="${effectiveCtx.escapeHtml(file.name)}" class="app-menu-pill" style="font-size:0.75rem;padding:5px 12px;text-decoration:none;background:#6366f1;color:#fff;display:flex;align-items:center;gap:6px;border-radius:8px;"><span data-i18n="lightbox.download">📥 ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.download'))}</span></a>` : ''}
                </div>
              </div>
              <div id="archiveCompanionBanner-${cleanPathId}" style="display:none;padding:6px 14px;background:rgba(99,102,241,0.16);border-bottom:1px solid rgba(129,140,248,0.35);color:#e0e7ff;font-size:0.8rem;align-items:center;gap:8px;"></div>
              <div id="archiveStats-${cleanPathId}" style="display:flex;gap:1.5rem;padding:8px 16px;background:rgba(255,255,255,0.015);border-bottom:1px solid rgba(255,255,255,0.06);font-size:0.82rem;color:var(--text-muted,#94a3b8);">
                <div><span data-i18n="archive.compressed_size">${effectiveCtx.escapeHtml(effectiveCtx.t('archive.compressed_size'))}</span> : <strong style="color:#f8fafc;">${file.size_formatted || ''}</strong></div>
                <div id="archiveStatUncompressed-${cleanPathId}">${effectiveCtx.escapeHtml(effectiveCtx.t('archive.analyzing'))}</div>
              </div>
              <div id="archiveFileList-${cleanPathId}" style="flex:1;overflow-y:auto;padding:8px 16px;display:flex;flex-direction:column;gap:4px;">
                <div style="padding:2.5rem;text-align:center;color:var(--text-muted,#94a3b8);">${effectiveCtx.escapeHtml(effectiveCtx.t('archive.reading'))}</div>
              </div>
            </div>
          `,
          onFocus: () => {
            if (window.MenuBarManager) {
              window.MenuBarManager.registerAppMenu('archive-manager', (container) => {
                container.innerHTML = `
                  <div class="app-menu-left">
                    <span class="app-menu-pill active" style="font-weight:600;">📦 ${effectiveCtx.escapeHtml(file.name)}</span>
                    ${canDownloadItem ? `<a href="${file.file_url}" download="${effectiveCtx.escapeHtml(file.name)}" class="app-menu-pill" style="text-decoration:none;">📥 ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.download'))}</a>` : ''}
                    <button type="button" class="app-menu-pill" id="menuArchInfoBtn">ℹ️ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}</button>
                  </div>
                  <div class="app-menu-right">
                    <button type="button" class="app-menu-pill" id="menuArchFsBtn">⛶ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.fullscreen'))}</button>
                  </div>
                `;
                const info = container.querySelector('#menuArchInfoBtn');
                const fs = container.querySelector('#menuArchFsBtn');
                if (info) info.onclick = () => { if (window.sys && window.sys.showMetadata) window.sys.showMetadata(file); };
                if (fs) fs.onclick = () => { if (window.WindowManager) window.WindowManager.toggleMaximize(winId); };
              });
              window.MenuBarManager.setActiveApp('archive-manager');
            }
          },
          onClose: () => {
            if (keyHandler) window.removeEventListener('keydown', keyHandler);
            this.instances.delete(winId);
          }
        });

        const inst = {
          winId,
          win,
          cleanPathId,
          file,
          entries: [],
          rawItems: [],
          stats: {
            compressed_size: file.size_formatted || null,
            uncompressed_size: null,
            files_count: 0,
            compression_ratio: null
          },
          filterQuery: '',
          filterInput: null,
          renderFileList: null,
          loaded: false,
          error: null,
          bannerTimer: null
        };
        this.instances.set(winId, inst);

        // Shortcut I
        keyHandler = (e) => {
          if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
          if (e.key === 'i' || e.key === 'I') {
            if (win.element && win.element.classList.contains('active')) {
              if (window.sys && window.sys.showMetadata) window.sys.showMetadata(file);
            }
          }
        };
        window.addEventListener('keydown', keyHandler);

        // Load Archive Metadata Asynchronously
        try {
          const json = await window.sys.api.fs.getMetadata(file.path);

          const listEl = document.getElementById(`archiveFileList-${cleanPathId}`);
          const statsEl = document.getElementById(`archiveStats-${cleanPathId}`);
          const filterInput = document.getElementById(`archiveFilterInput-${cleanPathId}`);
          inst.filterInput = filterInput;

          if (json && json.success && json.metadata && json.metadata.specific && json.metadata.specific.archive) {
            const arch = json.metadata.specific.archive;
            const allFiles = arch.files || arch.files_sample || arch.sample_files || [];
            inst.rawItems = allFiles;
            inst.entries = allFiles.map((f, i) => {
              const name = (typeof f === 'string') ? f : (f.name || `entry_${i + 1}`);
              return {
                id: `e${i + 1}`,
                name,
                size: (typeof f === 'object' && typeof f.size === 'number') ? f.size : null,
                size_formatted: (typeof f === 'object' && f.size_formatted) ? f.size_formatted : '',
                is_dir: name.endsWith('/')
              };
            });
            inst.stats = {
              compressed_size: file.size_formatted || null,
              uncompressed_size: arch.uncompressed_size_formatted || null,
              files_count: arch.files_count !== undefined ? arch.files_count : inst.entries.length,
              compression_ratio: arch.compression_ratio || null
            };
            inst.loaded = true;

            if (statsEl) {
              statsEl.innerHTML = `
                <div>${effectiveCtx.escapeHtml(effectiveCtx.t('archive.compressed_size'))} : <strong style="color:#f8fafc;">${file.size_formatted || ''}</strong></div>
                ${arch.uncompressed_size_formatted ? `<div>${effectiveCtx.escapeHtml(effectiveCtx.t('meta.uncompressed_size'))} : <strong style="color:#f8fafc;">${arch.uncompressed_size_formatted}</strong></div>` : ''}
                ${arch.files_count !== undefined ? `<div>${effectiveCtx.escapeHtml(effectiveCtx.t('meta.files_count'))} : <strong style="color:#f8fafc;">${arch.files_count}</strong></div>` : ''}
                ${arch.compression_ratio ? `<div>${effectiveCtx.escapeHtml(effectiveCtx.t('meta.compression_ratio'))} : <strong style="color:#f8fafc;">${arch.compression_ratio}</strong></div>` : ''}
              `;
            }

            const renderFileList = (items) => {
              if (!listEl) return;
              if (!items || items.length === 0) {
                listEl.innerHTML = `<div style="padding:2.5rem;text-align:center;color:var(--text-muted,#94a3b8);">${effectiveCtx.escapeHtml(effectiveCtx.t('archive.no_matching_files'))}</div>`;
                return;
              }

              listEl.innerHTML = items.map(f => {
                const name = (typeof f === 'string') ? f : (f.name || 'Fichier');
                const size = (typeof f === 'object' && f.size_formatted) ? f.size_formatted : '';
                const isDir = name.endsWith('/');

                let icon = isDir ? '📁' : '📄';
                const fileExt = name.split('.').pop().toLowerCase();
                if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'].includes(fileExt)) icon = '🖼️';
                else if (['mp4', 'mov', 'webm', 'avi', 'mkv'].includes(fileExt)) icon = '🎬';
                else if (['mp3', 'wav', 'ogg', 'flac'].includes(fileExt)) icon = '🎵';
                else if (['zip', 'tar', 'gz', '7z', 'rar'].includes(fileExt)) icon = '📦';
                else if (['pdf'].includes(fileExt)) icon = '📑';

                return `
                  <div style="display:flex;align-items:center;justify-content:space-between;padding:6px 10px;background:rgba(255,255,255,0.03);border-radius:6px;font-size:0.85rem;">
                    <span>${icon} ${effectiveCtx.escapeHtml(name)}</span>
                    ${size ? `<span style="font-size:0.75rem;color:var(--text-muted,#94a3b8);">${size}</span>` : ''}
                  </div>
                `;
              }).join('');
            };

            inst.renderFileList = renderFileList;
            renderFileList(allFiles);

            if (filterInput) {
              filterInput.oninput = (e) => {
                const query = e.target.value.toLowerCase().trim();
                inst.filterQuery = query;
                if (!query) {
                  renderFileList(allFiles);
                  return;
                }
                const filtered = allFiles.filter(item => {
                  const name = (typeof item === 'string') ? item : (item.name || '');
                  return name.toLowerCase().includes(query);
                });
                renderFileList(filtered);
              };
            }

          } else {
            inst.loaded = true;
            if (listEl) {
              listEl.innerHTML = `
                <div style="padding:2.5rem;text-align:center;">
                  <div style="font-size:2.5rem;margin-bottom:0.75rem;">📦</div>
                  <div style="font-weight:600;color:#f8fafc;margin-bottom:0.4rem;">${effectiveCtx.escapeHtml(file.name)}</div>
                  <p style="color:var(--text-muted,#94a3b8);font-size:0.85rem;margin-bottom:1.25rem;">${effectiveCtx.escapeHtml(effectiveCtx.t('archive.unavailable_online'))}</p>
                  ${canDownloadItem ? `<a href="${file.file_url}" download="${effectiveCtx.escapeHtml(file.name)}" class="app-menu-pill" style="text-decoration:none;padding:8px 16px;background:#6366f1;color:#fff;border-radius:8px;font-weight:600;">${effectiveCtx.escapeHtml(effectiveCtx.t('archive.download_complete'))}</a>` : ''}
                </div>
              `;
            }
          }
        } catch (err) {
          inst.loaded = true;
          inst.error = err && err.message ? err.message : String(err);
          const listEl = document.getElementById(`archiveFileList-${cleanPathId}`);
          if (listEl) {
            listEl.innerHTML = `<div style="padding:2.5rem;text-align:center;color:#ef4444;">Erreur lors de l'inspection de l'archive: ${effectiveCtx.escapeHtml(inst.error)}</div>`;
          }
        }

        return true;
      }

      // 2. Fallback Lightbox Mode
      if (!effectiveCtx.el) return false;
      effectiveCtx.state.lightboxIndex = index;
      effectiveCtx.el.lightboxTitle.textContent = `Gestionnaire d'Archives : ${file.name}`;
      effectiveCtx.el.lightboxContent.innerHTML = `<div style="padding:2rem;text-align:center;">${effectiveCtx.escapeHtml(file.name)}</div>`;
      effectiveCtx.el.lightbox.classList.add('open');
      return true;
    },

    // =========================================================================
    // UNIVERSAL AI AGENT CONTRACT (Phase I — Lot 0.B : Compagnon-First)
    // =========================================================================

    isWindowOpen() {
      return this.instances.size > 0;
    },

    _resolveAgentInstance(windowId = null) {
      if (windowId && this.instances.has(windowId)) {
        return this.instances.get(windowId);
      }
      if (window.WindowManager && window.WindowManager.activeWindowId && this.instances.has(window.WindowManager.activeWindowId)) {
        return this.instances.get(window.WindowManager.activeWindowId);
      }
      let last = null;
      for (const inst of this.instances.values()) last = inst;
      return last;
    },

    _showCompanionBanner(inst, message, isError = false) {
      if (!inst || !message || typeof document === 'undefined') return;
      const el = document.getElementById(`archiveCompanionBanner-${inst.cleanPathId}`);
      if (!el) return;
      el.style.display = 'flex';
      el.style.background = isError ? 'rgba(239,68,68,0.18)' : 'rgba(99,102,241,0.16)';
      el.style.borderBottomColor = isError ? 'rgba(248,113,113,0.45)' : 'rgba(129,140,248,0.35)';
      el.style.color = isError ? '#fecaca' : '#e0e7ff';
      el.textContent = `${isError ? '⚠️' : '✨'} ${String(message).trim()}`;
      if (inst.bannerTimer) clearTimeout(inst.bannerTimer);
      inst.bannerTimer = setTimeout(() => {
        if (el) el.style.display = 'none';
      }, isError ? 9000 : 6500);
    },

    _resolveEntrySelectors(inst, selectors) {
      if (!Array.isArray(selectors) || selectors.length === 0) return { resolved: [], invalid: [] };
      const byId = new Map();
      const byName = new Map();
      (inst.entries || []).forEach(e => {
        byId.set(String(e.id).toLowerCase(), e.name);
        byName.set(String(e.name).toLowerCase(), e.name);
      });
      const resolved = [];
      const invalid = [];
      for (const raw of selectors) {
        const s = String(raw || '').trim();
        if (!s) continue;
        // Tolerate "e1" or "e1:folder/file.txt"
        const idMatch = s.match(/^(e\d+)(?:\s*[:\-]\s*.*)?$/i);
        if (idMatch && byId.has(idMatch[1].toLowerCase())) {
          resolved.push(byId.get(idMatch[1].toLowerCase()));
          continue;
        }
        if (byName.has(s.toLowerCase())) {
          resolved.push(byName.get(s.toLowerCase()));
          continue;
        }
        // Allow direct relative path / prefix even if archive preview was truncated
        if (!s.includes('..') && !s.startsWith('/') && !/^[a-zA-Z]:/.test(s)) {
          resolved.push(s);
        } else {
          invalid.push(s);
        }
      }
      return { resolved: Array.from(new Set(resolved)), invalid };
    },

    getAgentContext() {
      const winId = arguments.length > 0 ? arguments[0] : null;
      const inst = this._resolveAgentInstance(winId);
      if (!inst) return null;

      return {
        app_id: 'archive-manager',
        window_id: inst.winId,
        file_name: inst.file ? inst.file.name : null,
        file_path: inst.file ? inst.file.path : null,
        loaded: !!inst.loaded,
        stats: inst.stats,
        active_filter: inst.filterQuery || '',
        total_indexed_entries: (inst.entries || []).length,
        entries_preview: (inst.entries || []).slice(0, 20).map(e => ({
          id: e.id,
          name: e.name,
          size: e.size_formatted || null,
          is_dir: !!e.is_dir
        }))
      };
    },

    getAgentTools() {
      return [
        {
          name: 'list_entries',
          description: 'Lists entries inside the open archive window with short IDs (e1..eN), sizes, and pagination.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              window_id: { type: 'string', description: 'Optional target archive window_id' },
              dir_prefix: { type: 'string', description: 'Optional subfolder prefix filter inside the archive' },
              offset: { type: 'integer', description: 'Pagination offset (default 0)' },
              limit: { type: 'integer', description: 'Max entries to return (default 50, max 150)' }
            }
          }
        },
        {
          name: 'search_entries',
          description: 'Searches entries inside the open archive by substring or extension and updates the live UI filter.',
          risk: 'read',
          parameters: {
            type: 'object',
            required: ['query'],
            properties: {
              query: { type: 'string', description: 'Case-insensitive substring or extension (e.g. ".pdf", "report")' },
              window_id: { type: 'string', description: 'Optional target archive window_id' },
              limit: { type: 'integer', description: 'Max matches to return (default 50, max 150)' },
              commentary: { type: 'string', description: 'Optional short feedback shown in the archive window banner' }
            }
          }
        },
        {
          name: 'extract_entries',
          description: 'Extracts all or selected entries (by short ID e1..eN or relative path) from a .zip archive into a VFS folder (HITL confirmed, Zip-Slip & quota safe).',
          risk: 'mutate_fs',
          parameters: {
            type: 'object',
            properties: {
              window_id: { type: 'string', description: 'Optional target archive window_id' },
              archive_path: { type: 'string', description: 'Optional VFS path to .zip archive (defaults to active archive window)' },
              dest_dir: { type: 'string', description: 'Target VFS directory (defaults to archive parent folder)' },
              subfolder: { type: 'string', description: 'Optional subfolder name to create inside dest_dir (omit for auto "<name>_extracted", pass "" to extract directly into dest_dir)' },
              entries: {
                type: 'array',
                items: { type: 'string' },
                description: 'Optional list of entry IDs (e.g. ["e1", "e4"]) or paths to extract. Omit to extract all safe entries.'
              },
              commentary: { type: 'string', description: 'Optional short feedback shown in the archive window banner' }
            }
          }
        },
        {
          name: 'create_archive',
          description: 'Enqueues a background ZIP archive build job for a VFS directory (HITL confirmed).',
          risk: 'mutate_fs',
          parameters: {
            type: 'object',
            required: ['dir'],
            properties: {
              dir: { type: 'string', description: 'VFS folder path to archive into a ZIP' },
              window_id: { type: 'string', description: 'Optional archive window_id for banner feedback' },
              commentary: { type: 'string', description: 'Optional short feedback shown in the archive window banner' }
            }
          }
        }
      ];
    },

    async executeAgentTool(toolName, args = {}, ctx = {}) {
      const api = (ctx && ctx.api) || (window.sys && window.sys.api) || null;
      const inst = this._resolveAgentInstance(args.window_id || null);

      if (toolName === 'list_entries') {
        if (!inst) {
          return { success: false, rejected: true, error: 'No archive-manager window is currently open.' };
        }
        const prefix = String(args.dir_prefix || '').replace(/^\/+/, '').toLowerCase();
        const offset = Math.max(0, parseInt(args.offset, 10) || 0);
        const limit = Math.min(150, Math.max(1, parseInt(args.limit, 10) || 50));

        let filtered = inst.entries || [];
        if (prefix) {
          filtered = filtered.filter(e => e.name.toLowerCase().startsWith(prefix));
        }
        const slice = filtered.slice(offset, offset + limit);
        return {
          success: true,
          window_id: inst.winId,
          file_path: inst.file ? inst.file.path : null,
          total_matching: filtered.length,
          offset,
          limit,
          entries: slice,
          stats: inst.stats
        };
      }

      if (toolName === 'search_entries') {
        if (!inst) {
          return { success: false, rejected: true, error: 'No archive-manager window is currently open.' };
        }
        const query = String(args.query || '').trim();
        if (!query) {
          return { success: false, rejected: true, error: 'query is required and must be non-empty.' };
        }
        const qLower = query.toLowerCase();
        const limit = Math.min(150, Math.max(1, parseInt(args.limit, 10) || 50));

        const matches = (inst.entries || []).filter(e => e.name.toLowerCase().includes(qLower));
        inst.filterQuery = qLower;

        if (inst.filterInput) {
          inst.filterInput.value = query;
        }
        if (typeof inst.renderFileList === 'function') {
          const uiMatches = (inst.rawItems || []).filter(item => {
            const n = (typeof item === 'string') ? item : (item.name || '');
            return n.toLowerCase().includes(qLower);
          });
          inst.renderFileList(uiMatches);
        }

        if (args.commentary) {
          this._showCompanionBanner(inst, args.commentary, false);
        } else {
          this._showCompanionBanner(inst, `Filtre « ${query} » : ${matches.length} résultat(s)`, false);
        }

        return {
          success: true,
          window_id: inst.winId,
          query,
          total_matches: matches.length,
          matches: matches.slice(0, limit)
        };
      }

      if (toolName === 'extract_entries') {
        const archivePath = String(args.archive_path || (inst && inst.file ? inst.file.path : '') || '').trim();
        if (!archivePath) {
          return { success: false, rejected: true, error: 'No archive_path provided and no archive-manager window is open.' };
        }
        if (!api || typeof api.post !== 'function') {
          return { success: false, error: 'System API client is unavailable.' };
        }

        let resolvedEntries = [];
        if (Array.isArray(args.entries) && args.entries.length > 0) {
          const check = this._resolveEntrySelectors(inst || { entries: [] }, args.entries);
          if (check.invalid.length > 0) {
            if (inst) this._showCompanionBanner(inst, `Entrées invalides : ${check.invalid.join(', ')}`, true);
            return {
              success: false,
              rejected: true,
              error: `Invalid or unsafe entry selector(s): ${check.invalid.join(', ')}`,
              valid_entries_sample: (inst && inst.entries ? inst.entries.slice(0, 15).map(e => `${e.id}:${e.name}`) : [])
            };
          }
          resolvedEntries = check.resolved;
        }

        const payload = { path: archivePath };
        if (args.dest_dir !== undefined && args.dest_dir !== null) {
          payload.dest_dir = String(args.dest_dir).trim();
        }
        if (args.subfolder !== undefined && args.subfolder !== null) {
          payload.subfolder = String(args.subfolder);
        }
        if (resolvedEntries.length > 0) {
          payload.entries = resolvedEntries;
        }

        const res = await api.post('extract_archive', payload);
        if (!res || !res.success) {
          const errMsg = (res && res.error) ? res.error : 'Archive extraction failed.';
          if (inst) this._showCompanionBanner(inst, errMsg, true);
          return { success: false, rejected: true, error: errMsg };
        }

        const note = args.commentary || `${res.extracted_count} fichier(s) extrait(s) vers ${res.dest_dir}`;
        if (inst) this._showCompanionBanner(inst, note, false);
        if (window.sys && window.sys.eventBus) {
          window.sys.eventBus.emit('fs:refresh', { dir: res.dest_dir });
        }

        return {
          success: true,
          window_id: inst ? inst.winId : null,
          archive_path: archivePath,
          dest_dir: res.dest_dir,
          extracted_count: res.extracted_count,
          total_bytes: res.total_bytes,
          extracted: res.extracted || [],
          skipped_count: res.skipped_count || 0,
          skipped: res.skipped || []
        };
      }

      if (toolName === 'create_archive') {
        const dir = String(args.dir || '').trim();
        if (!dir) {
          return { success: false, rejected: true, error: 'dir is required to create a ZIP archive.' };
        }
        if (!api || typeof api.post !== 'function') {
          return { success: false, error: 'System API client is unavailable.' };
        }

        const res = await api.post('enqueue_job', {
          job_type: 'build_zip_archive',
          dir
        });
        if (!res || !res.success) {
          const errMsg = (res && res.error) ? res.error : 'Failed to enqueue ZIP archive build job.';
          if (inst) this._showCompanionBanner(inst, errMsg, true);
          return { success: false, rejected: true, error: errMsg };
        }

        const note = args.commentary || `Création d'archive ZIP lancée pour « ${dir} »`;
        if (inst) this._showCompanionBanner(inst, note, false);
        return {
          success: true,
          window_id: inst ? inst.winId : null,
          dir,
          job: res.job || res
        };
      }

      return { success: false, rejected: true, error: `Unknown archive-manager tool: ${toolName}` };
    }
  };

  window.ArchiveManagerApp = ArchiveViewerPlugin;
  window.archiveManagerApp = ArchiveViewerPlugin;

  if (window.MediaViewerRegistry) {
    window.MediaViewerRegistry.register(ArchiveViewerPlugin);
  }

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('archive-manager', ArchiveViewerPlugin);
  }
})(window);
