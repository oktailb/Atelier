/**
 * Atelier by GallusTech - Video & Video Wall Player Application
 * Combines floating PiP video player + multi-screen synchronized video wall engine.
 */
(function (window) {
  'use strict';

  // -------------------------------------------------------------
  // 1. STANDARD VIDEO PLAYER (PiP + Fullscreen)
  // -------------------------------------------------------------
  const VideoViewerPlugin = {
    id: 'video-pip',
    nameKey: 'viewer.video',
    categories: ['video'],
    extensions: ['mp4', 'webm', 'ogg', 'mov', 'm4v', 'mkv', 'avi', 'wmv'],
    mimeTypes: ['video/*'],
    defaultTarget: 'pip',
    supportsFullscreen: true,
    supportsPip: true,
    cssPath: 'apps/video-player/player.css',
    instances: new Map(),

    _parseTimeSec(val) {
      if (typeof val === 'number' && Number.isFinite(val)) return Math.max(0, val);
      const s = String(val || '').trim();
      if (!s) return NaN;
      if (/^\d+(?:\.\d+)?$/.test(s)) return Number(s);
      const parts = s.split(':').map(Number);
      if (parts.some((n) => !Number.isFinite(n))) return NaN;
      if (parts.length === 2) return parts[0] * 60 + parts[1];
      if (parts.length === 3) return parts[0] * 3600 + parts[1] * 60 + parts[2];
      return NaN;
    },

    open(file, options = {}, ctx = null) {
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

      if (file && !file.file_url && file.path) {
        file.file_url = `system/endpoints/thumb.php?file=${encodeURIComponent(file.path)}&raw=1`;
      }
      const allVids = (Array.isArray(options.playlist) && options.playlist.length > 0)
        ? options.playlist
        : ((effectiveCtx.state && Array.isArray(effectiveCtx.state.filteredFiles))
          ? effectiveCtx.state.filteredFiles.filter((f) => f && (f.category === 'video' || this.extensions.includes(String(f.extension || '').toLowerCase())))
          : [file]);
      const playlist = allVids.length > 0 ? allVids : [file];
      const currentIndex = Math.max(0, playlist.findIndex((f) => f && f.path === file.path));

      const isE2eeVideo = Boolean(window.sys && window.sys.e2ee && typeof window.sys.e2ee.resolveFileObjectUrl === 'function' && window.sys.e2ee.isUserSpacePath(file.path));
      const initialVidSrc = (isE2eeVideo && window.sys.e2ee.isE2eeActive()) ? '' : file.file_url;
      const canDownloadItem = effectiveCtx.state.isAdmin || (effectiveCtx.state.userRights ? effectiveCtx.state.userRights.can_download_item !== false : true);
      const controlsListAttr = canDownloadItem ? '' : 'controlsList="nodownload"';
      const cleanPathId = encodeURIComponent(file.path).replace(/%/g, '_');
      const winId = `video-${cleanPathId}`;

      // 1. WebOS Window Manager Mode (Primary)
      if (window.WindowManager) {
        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle('video-player')
          : (effectiveCtx.t('apps.video-player.title'));

        const win = window.WindowManager.createWindow({
          id: winId,
          appId: 'video-player',
          appName: appTitle,
          fileName: file.name,
          title: `${appTitle} : ${file.name}`,
          icon: '🎬',
          width: 720,
          height: 480,
          content: `
            <div class="webos-video-container" id="videoContainer-${cleanPathId}" style="width:100%;height:100%;background:#000;display:flex;align-items:center;justify-content:center;position:relative;">
              <video id="video-${cleanPathId}" src="${initialVidSrc}" controls ${controlsListAttr} autoplay playsinline style="width:100%;height:100%;object-fit:contain;"></video>
            </div>
          `,
          onClose: () => {
            const vid = document.getElementById(`video-${cleanPathId}`);
            if (vid) {
              vid.pause();
              vid.src = '';
            }
            this.instances.delete(winId);
          },
          onFocus: () => {
            if (window.MenuBarManager) {
              window.MenuBarManager.registerAppMenu('video-player', (container) => {
                const inst = this.instances.get(winId);
                const curFile = (inst && inst.file) || file;
                container.innerHTML = `
                  <div class="app-menu-left">
                    <span class="app-menu-pill active" style="font-weight:600;">🎬 ${effectiveCtx.escapeHtml(curFile.name)}</span>
                    <button type="button" class="app-menu-pill" id="menuVidPlayPauseBtn">⏯️ Lecture / Pause</button>
                    <button type="button" class="app-menu-pill" id="menuVidMuteBtn">🔊 Muet</button>
                    <button type="button" class="app-menu-pill" id="menuVidInfoBtn">ℹ️ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}</button>
                  </div>
                  <div class="app-menu-right">
                    <button type="button" class="app-menu-pill" id="menuVidFullscreenBtn">⛶ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.fullscreen'))}</button>
                  </div>
                `;
                const vid = document.getElementById(`video-${cleanPathId}`);
                if (vid) {
                  const ppBtn = container.querySelector('#menuVidPlayPauseBtn');
                  const muteBtn = container.querySelector('#menuVidMuteBtn');
                  const infoBtn = container.querySelector('#menuVidInfoBtn');
                  const fsBtn = container.querySelector('#menuVidFullscreenBtn');
                  if (ppBtn) ppBtn.onclick = () => { if (vid.paused) vid.play(); else vid.pause(); };
                  if (muteBtn) muteBtn.onclick = () => { vid.muted = !vid.muted; muteBtn.textContent = vid.muted ? '🔇 Rétablir son' : '🔊 Muet'; };
                  if (infoBtn) infoBtn.onclick = () => { if (window.sys && window.sys.showMetadata) window.sys.showMetadata(curFile); };
                  if (fsBtn) fsBtn.onclick = () => { if (vid.requestFullscreen) vid.requestFullscreen(); };
                }
              });
              window.MenuBarManager.setActiveApp('video-player');
            }
          }
        });

        this.instances.set(winId, {
          winId,
          win,
          cleanPathId,
          file,
          playlist,
          currentIndex,
          getVideo: () => document.getElementById(`video-${cleanPathId}`)
        });

        if (isE2eeVideo) {
          window.sys.e2ee.resolveFileObjectUrl(file.file_url, file.path).then((resolvedUrl) => {
            const vid = document.getElementById(`video-${cleanPathId}`);
            if (vid && resolvedUrl) {
              vid.src = resolvedUrl;
              try { const p = vid.play(); if (p && p.catch) p.catch(() => {}); } catch (_e) {}
            }
          }).catch(() => {});
        }

        // Shortcut I
        const keyHandler = (e) => {
          if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
          if (e.key === 'i' || e.key === 'I') {
            if (win.element && win.element.classList.contains('active')) {
              const inst = this.instances.get(winId);
              if (window.sys && window.sys.showMetadata) window.sys.showMetadata((inst && inst.file) || file);
            }
          }
        };
        window.addEventListener('keydown', keyHandler);
        return true;
      }

      // 2. Legacy PiP Fallback Mode
      if (!effectiveCtx.el || !effectiveCtx.el.pipWidget || !effectiveCtx.el.pipMediaContainer) return false;
      effectiveCtx.state.currentPipFile = file;
      if (effectiveCtx.el.pipTitle) effectiveCtx.el.pipTitle.innerText = file.comment || file.name;
      effectiveCtx.el.pipWidget.style.display = 'flex';
      effectiveCtx.el.pipWidget.classList.remove('minimized');
      if (effectiveCtx.el.pipInfoPanel) effectiveCtx.el.pipInfoPanel.style.display = 'none';

      effectiveCtx.el.pipMediaContainer.innerHTML = `
        <div class="video-pip-content">
          <video id="pipActiveVideo" src="${file.file_url}" controls ${controlsListAttr} autoplay playsinline style="width:100%;height:100%;object-fit:contain;"></video>
        </div>
      `;

      this.bindVideoShortcuts(effectiveCtx);
      return true;
    },

    bindVideoShortcuts(ctx) {
      const video = document.getElementById('pipActiveVideo');
      if (!video) return;

      video.ondblclick = (e) => {
        e.stopPropagation();
        ctx.togglePipExpanded();
      };

      const keyHandler = (e) => {
        if (!document.getElementById('pipActiveVideo')) {
          window.removeEventListener('keydown', keyHandler);
          return;
        }

        const isInputFocused = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
        if (isInputFocused) return;

        if (e.code === 'Space' && (ctx.el.pipWidget.classList.contains('expanded') || document.activeElement === video)) {
          e.preventDefault();
          if (video.paused) video.play(); else video.pause();
        } else if (e.key === 'm' || e.key === 'M') {
          video.muted = !video.muted;
        } else if (e.key === 'f' || e.key === 'F') {
          if (ctx.el.pipWidget.classList.contains('expanded')) {
            ctx.togglePipExpanded(false);
          } else {
            ctx.togglePipExpanded(true);
          }
        } else if (e.key === 'ArrowRight' && ctx.el.pipWidget.classList.contains('expanded')) {
          video.currentTime = Math.min(video.duration, video.currentTime + 5);
        } else if (e.key === 'ArrowLeft' && ctx.el.pipWidget.classList.contains('expanded')) {
          video.currentTime = Math.max(0, video.currentTime - 5);
        }
      };

      window.addEventListener('keydown', keyHandler);
    },

    // -------------------------------------------------------------------------
    // UNIVERSAL AI AGENT CONTRACT (Phase I — Lot 0.B Compagnon-First)
    // -------------------------------------------------------------------------
    isWindowOpen() {
      return (this.instances && this.instances.size > 0)
        || Boolean(document.getElementById('pipActiveVideo'))
        || Boolean(document.getElementById('videowallStage'));
    },

    _resolveAgentInstance(winId = null) {
      if (winId && this.instances && this.instances.has(winId)) return this.instances.get(winId);
      const wm = window.WindowManager;
      if (wm && wm.activeWindowId && this.instances && this.instances.has(wm.activeWindowId)) {
        return this.instances.get(wm.activeWindowId);
      }
      if (this.instances && this.instances.size > 0) return Array.from(this.instances.values()).pop();
      return null;
    },

    _showCompanionBanner(inst, msg) {
      const clean = String(msg || '').trim();
      if (!clean || !inst) return;
      const host = (inst.cleanPathId && document.getElementById(`videoContainer-${inst.cleanPathId}`))
        || (inst.win && inst.win.element ? inst.win.element.querySelector('.window-content') : null);
      if (!host) return;
      let bar = host.querySelector('.video-companion-banner');
      if (!bar) {
        bar = document.createElement('div');
        bar.className = 'video-companion-banner';
        bar.style.cssText = 'position:absolute;top:0;left:0;right:0;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 12px;font-size:0.78rem;background:rgba(15,23,42,0.86);backdrop-filter:blur(8px);border-bottom:1px solid rgba(99,102,241,0.45);color:#f8fafc;';
        host.appendChild(bar);
      }
      bar.innerHTML = '';
      const span = document.createElement('span');
      span.textContent = `✨ ${clean}`;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = '✕';
      btn.style.cssText = 'background:transparent;border:none;color:inherit;cursor:pointer;font-size:0.78rem;opacity:0.75;';
      btn.onclick = () => bar.remove();
      bar.appendChild(span);
      bar.appendChild(btn);
    },

    getAgentContext() {
      const winId = arguments.length > 0 ? arguments[0] : null;
      const inst = this._resolveAgentInstance(winId);
      if (!inst) return null;
      const vid = typeof inst.getVideo === 'function' ? inst.getVideo() : null;
      return {
        window_id: inst.winId || null,
        file_name: inst.file ? inst.file.name : '',
        file_path: inst.file ? inst.file.path : '',
        paused: vid ? Boolean(vid.paused) : true,
        current_time: vid ? Number((vid.currentTime || 0).toFixed(1)) : 0,
        duration: vid && Number.isFinite(vid.duration) ? Number(vid.duration.toFixed(1)) : null,
        volume: vid ? Number((vid.volume ?? 1).toFixed(2)) : 1,
        muted: vid ? Boolean(vid.muted) : false,
        playback_rate: vid ? Number((vid.playbackRate || 1).toFixed(2)) : 1,
        dimensions: vid && vid.videoWidth ? { width: vid.videoWidth, height: vid.videoHeight } : null,
        playlist_index: (inst.currentIndex || 0) + 1,
        playlist_count: Array.isArray(inst.playlist) ? inst.playlist.length : 1
      };
    },

    getAgentTools() {
      return [
        {
          name: 'get_state',
          description: 'Reads the active Video Player state (filename, VFS path, timecode, duration, paused, playback rate, dimensions, and playlist).',
          risk: 'read',
          parameters: { type: 'object', properties: {} }
        },
        {
          name: 'control',
          description: 'Controls Video Player playback (play, pause, toggle, seek, volume, mute, playback_rate, next, prev).',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              action: { type: 'string', enum: ['play', 'pause', 'toggle', 'seek', 'volume', 'mute', 'playback_rate', 'next', 'prev'] },
              time: { type: 'string', description: 'Target time in seconds or MM:SS when action=seek' },
              volume: { type: 'number', description: 'Volume 0.0 to 1.0 when action=volume' },
              speed: { type: 'number', description: 'Playback speed 0.25 to 4.0 when action=playback_rate' },
              enabled: { type: 'boolean', description: 'Optional boolean for mute' },
              commentary: { type: 'string', description: 'Optional short note displayed inside the Video Player window' }
            },
            required: ['action']
          }
        },
        {
          name: 'capture_frame',
          description: 'Captures the current video frame as a resized JPEG for direct multimodal Vision inspection (gated on Vision setting).',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              max_dim: { type: 'integer', description: 'Optional max frame dimension in pixels (256-1024, default 1024)' }
            }
          }
        },
        {
          name: 'load_videos',
          description: 'Loads video file(s) from a VFS folder or explicit paths into Video Player.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              dir: { type: 'string', description: 'VFS directory path to load videos from' },
              paths: { type: 'array', items: { type: 'string' }, description: 'Optional explicit VFS video file paths' },
              commentary: { type: 'string', description: 'Optional short note shown in Video Player' }
            }
          }
        }
      ];
    },

    async executeAgentTool(name, args = {}, ctx = {}) {
      const targetWinId = (args && args.window_id) || (ctx && ctx.windowId) || null;
      const inst = this._resolveAgentInstance(targetWinId);

      if (name === 'load_videos') {
        const api = ctx.api || (window.sys && window.sys.api);
        let vids = [];
        if (Array.isArray(args.paths) && args.paths.length > 0) {
          vids = args.paths.map((p) => {
            const clean = String(p || '').replace(/\\/g, '/').replace(/^\/+/, '');
            const nm = clean.split('/').pop() || clean;
            return { name: nm, path: clean, category: 'video', file_url: `system/endpoints/thumb.php?file=${encodeURIComponent(clean)}&raw=1` };
          }).filter((v) => v.path);
        } else if (args.dir !== undefined && api && typeof api.get === 'function') {
          const res = await api.get('get_gallery', { dir: String(args.dir || '') });
          if (!res || !res.success) return { success: false, error: (res && res.error) || 'Failed to read video directory.' };
          vids = (res.files || []).filter((f) => f && (f.category === 'video' || (!f.category && this.extensions.includes(String(f.extension || '').toLowerCase()))));
        }
        if (vids.length === 0) return { success: false, rejected: true, error: 'No video files found to load.' };
        this.open(vids[0], { playlist: vids });
        const newInst = this._resolveAgentInstance();
        if (args.commentary && newInst) this._showCompanionBanner(newInst, args.commentary);
        return { success: true, loaded_count: vids.length, current_video: vids[0].name };
      }

      if (!inst) return { success: false, error: 'No open Video Player window.' };
      const vid = typeof inst.getVideo === 'function' ? inst.getVideo() : null;
      const showNote = () => { if (args && args.commentary) this._showCompanionBanner(inst, args.commentary); };

      if (name === 'get_state') {
        return Object.assign({
          success: true,
          playlist: (inst.playlist || []).slice(0, 20).map((v, i) => ({ id: `v${i + 1}`, name: v.name, path: v.path }))
        }, this.getAgentContext(inst.winId));
      }

      if (name === 'capture_frame') {
        if (!vid || !vid.videoWidth || !vid.videoHeight) {
          return { success: false, rejected: true, error: 'Video frame is not ready yet (video has not loaded dimensions).' };
        }
        try {
          const maxDim = Math.max(256, Math.min(1024, parseInt(args.max_dim, 10) || 1024));
          const scale = Math.min(1, maxDim / Math.max(vid.videoWidth, vid.videoHeight));
          const w = Math.max(1, Math.round(vid.videoWidth * scale));
          const h = Math.max(1, Math.round(vid.videoHeight * scale));
          const canvas = document.createElement('canvas');
          canvas.width = w;
          canvas.height = h;
          canvas.getContext('2d').drawImage(vid, 0, 0, w, h);
          const dataUrl = canvas.toDataURL('image/jpeg', 0.85);
          const b64 = dataUrl.split(',')[1] || '';
          return {
            success: true,
            file_path: inst.file ? inst.file.path : '',
            timecode: Number((vid.currentTime || 0).toFixed(1)),
            width: w,
            height: h,
            _vision_image: { mime_type: 'image/jpeg', data: b64, label: `${inst.file ? inst.file.name : 'video'} @ ${(vid.currentTime || 0).toFixed(1)}s` }
          };
        } catch (err) {
          return { success: false, error: err && err.message ? err.message : 'Unable to capture video frame.' };
        }
      }

      if (name === 'control') {
        const act = String(args.action || '').toLowerCase();
        if (act === 'play') {
          if (vid && vid.play) { try { const p = vid.play(); if (p && p.catch) p.catch(() => {}); } catch (_e) {} }
        } else if (act === 'pause') {
          if (vid && vid.pause) vid.pause();
        } else if (act === 'toggle') {
          if (vid) { if (vid.paused) { const p = vid.play && vid.play(); if (p && p.catch) p.catch(() => {}); } else if (vid.pause) vid.pause(); }
        } else if (act === 'seek') {
          const sec = this._parseTimeSec(args.time);
          if (!Number.isFinite(sec)) return { success: false, rejected: true, error: 'Valid time (seconds or MM:SS) required.' };
          if (vid) vid.currentTime = Math.max(0, Number.isFinite(vid.duration) ? Math.min(vid.duration, sec) : sec);
        } else if (act === 'volume') {
          const v = Number(args.volume);
          if (!Number.isFinite(v) || v < 0 || v > 1) return { success: false, rejected: true, error: 'Volume must be between 0.0 and 1.0.' };
          if (vid) vid.volume = v;
        } else if (act === 'mute') {
          if (vid) vid.muted = typeof args.enabled === 'boolean' ? args.enabled : !vid.muted;
        } else if (act === 'playback_rate') {
          const sp = Number(args.speed);
          if (!Number.isFinite(sp) || sp < 0.25 || sp > 4) return { success: false, rejected: true, error: 'Playback speed must be between 0.25 and 4.0.' };
          if (vid) vid.playbackRate = sp;
        } else if (act === 'next' || act === 'prev') {
          const list = inst.playlist || [];
          if (list.length <= 1) return { success: false, rejected: true, error: 'Only one video in current playlist.' };
          const delta = act === 'next' ? 1 : -1;
          const nextIdx = ((inst.currentIndex || 0) + delta + list.length) % list.length;
          const nextVid = list[nextIdx];
          inst.currentIndex = nextIdx;
          inst.file = nextVid;
          if (!nextVid.file_url && nextVid.path) nextVid.file_url = `system/endpoints/thumb.php?file=${encodeURIComponent(nextVid.path)}&raw=1`;
          if (vid) {
            const assignAndPlay = (srcUrl) => { vid.src = srcUrl; if (vid.play) { const p = vid.play(); if (p && p.catch) p.catch(() => {}); } };
            if (window.sys && window.sys.e2ee && typeof window.sys.e2ee.resolveFileObjectUrl === 'function' && window.sys.e2ee.isUserSpacePath(nextVid.path)) {
              window.sys.e2ee.resolveFileObjectUrl(nextVid.file_url, nextVid.path).then(assignAndPlay).catch(() => {});
            } else {
              assignAndPlay(nextVid.file_url);
            }
          }
        } else {
          return { success: false, rejected: true, error: `Unknown video control action '${act}'.` };
        }
        showNote();
        return Object.assign({ success: true, action: act }, this.getAgentContext(inst.winId));
      }

      return { success: false, error: `Unknown video-player tool '${name}'.` };
    }
  };

  // -------------------------------------------------------------
  // 2. SYNCHRONIZED VIDEO WALL MULTI-SCREEN ENGINE (.vwall)
  // -------------------------------------------------------------
  const VideoWallViewerPlugin = {
    id: 'video-wall',
    nameKey: 'viewer.videowall',
    categories: ['videowall'],
    extensions: ['vwall', 'videowall', 'vwall.ini', 'videowall.ini'],
    mimeTypes: ['application/x-videowall', 'text/x-videowall'],
    defaultTarget: 'lightbox',
    supportsFullscreen: true,
    supportsPip: false,
    cssPath: 'apps/video-player/player.css',

    activeWall: null,
    syncIntervalId: null,

    async open(file, options, ctx) {
      if (!ctx) return false;
      const index = (typeof options.index === 'number') ? options.index : ctx.state.filteredFiles.findIndex(f => f.path === file.path);
      if (index === -1) return false;

      this.cleanup();
      const cleanPathId = encodeURIComponent(file.path).replace(/%/g, '_');
      const winId = `vwall-${cleanPathId}`;

      // 1. WebOS Window Manager Mode (Primary)
      if (window.WindowManager) {
        const defaultW = Math.min(960, Math.max(540, Math.round(window.innerWidth * 0.80)));
        const defaultH = Math.min(640, Math.max(380, Math.round(window.innerHeight * 0.75)));
        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle('videowall')
          : (ctx.t('apps.video-player.title'));

        const win = window.WindowManager.createWindow({
          id: winId,
          appId: 'videowall',
          appName: appTitle,
          fileName: file.name,
          title: `${appTitle} : ${file.name}`,
          icon: '🎬',
          width: defaultW,
          height: defaultH,
          content: `
            <div class="webos-vwall-container" id="vwallWinContent-${cleanPathId}" style="width:100%;height:100%;display:flex;flex-direction:column;background:#06080d;position:relative;overflow:hidden;">
              <div style="color:#cbd5e1;font-size:1.1rem;display:flex;align-items:center;justify-content:center;height:100%;gap:10px;" id="vwallLoading-${cleanPathId}">
                <div style="font-size:2rem;animation:spin 1s infinite linear;">⚙️</div>
                Chargement de la configuration du mur vidéo...
              </div>
            </div>
          `,
          onClose: () => {
            this.cleanup();
          },
          onFocus: () => {
            if (window.MenuBarManager) {
              window.MenuBarManager.registerAppMenu('videowall', (container) => {
                container.innerHTML = `
                  <div class="app-menu-left">
                    <span class="app-menu-pill active" style="font-weight:600;">🎬 ${ctx.escapeHtml(file.name)}</span>
                    <button type="button" class="app-menu-pill" id="menuVwPlayBtn">▶ Lecture / Pause</button>
                    <span class="app-menu-pill" style="opacity:0.8;">⚡ Synchronisé</span>
                  </div>
                  <div class="app-menu-right">
                    <button type="button" class="app-menu-pill" id="menuVwFsBtn">⛶ Plein Écran</button>
                  </div>
                `;
                const pb = container.querySelector('#menuVwPlayBtn');
                const fs = container.querySelector('#menuVwFsBtn');
                if (pb) pb.onclick = () => {
                  const masterBtn = document.getElementById('vwallMasterPlayBtn');
                  if (masterBtn) masterBtn.click();
                };
                if (fs) fs.onclick = () => { if (window.WindowManager) window.WindowManager.toggleMaximize(winId); };
              });
              window.MenuBarManager.setActiveApp('videowall');
            }
          }
        });

        try {
          const iniText = await window.sys.api.getText(file.file_url);
          const config = this.parseIniConfig(iniText);
          const targetContainer = document.getElementById(`vwallWinContent-${cleanPathId}`);
          if (targetContainer) {
            targetContainer.innerHTML = '';
            this.renderVideoWallToContainer(targetContainer, file, config, ctx);
          }
        } catch (err) {
          const targetContainer = document.getElementById(`vwallWinContent-${cleanPathId}`);
          if (targetContainer) {
            targetContainer.innerHTML = `<div style="color:#ef4444;padding:2rem;text-align:center;">Erreur de chargement: ${ctx.escapeHtml(err && err.message ? err.message : String(err))}</div>`;
          }
        }
        return true;
      }

      // 2. Legacy Fallback
      if (!ctx.el) return false;
      ctx.state.lightboxIndex = index;
      ctx.el.lightboxTitle.textContent = `🎬 Mur Vidéo: ${file.name}`;
      ctx.el.lightboxContent.innerHTML = `<div class="videowall-modal-content">Chargement...</div>`;
      ctx.el.lightbox.classList.add('open');
      try {
        const iniText = await window.sys.api.getText(file.file_url);
        const config = this.parseIniConfig(iniText);
        this.renderVideoWall(file, config, ctx);
      } catch (err) { }
      return true;
    },

    parseIniConfig(text) {
      const lines = text.split(/\r?\n/);
      const globals = {};
      const sections = {};
      let currentSection = null;

      for (let rawLine of lines) {
        const line = rawLine.trim();
        if (!line || line.startsWith(';') || line.startsWith('#')) continue;

        const secMatch = line.match(/^\[(.*?)\]$/);
        if (secMatch) {
          currentSection = secMatch[1].trim();
          sections[currentSection] = {};
          continue;
        }

        const eqIdx = line.indexOf('=');
        if (eqIdx !== -1) {
          const key = line.substring(0, eqIdx).trim();
          const val = line.substring(eqIdx + 1).trim();

          if (currentSection) {
            sections[currentSection][key] = val;
          } else {
            globals[key] = val;
          }
        }
      }

      return { globals, sections };
    },

    resolveAssetUrl(assetPath, vwallFile) {
      if (!assetPath) return '';
      const trimmed = assetPath.trim();
      if (trimmed.startsWith('http://') || trimmed.startsWith('https://') || trimmed.startsWith('data:')) {
        return trimmed;
      }

      const vwallPath = (vwallFile && vwallFile.path) ? vwallFile.path.replace(/\\/g, '/') : '';
      const dirParts = vwallPath.includes('/') ? vwallPath.substring(0, vwallPath.lastIndexOf('/')).split('/') : [];

      const cleanAsset = trimmed.replace(/\\/g, '/').replace(/^\//, '');
      const assetSegments = cleanAsset.split('/');

      const resolvedParts = [...dirParts];
      for (const seg of assetSegments) {
        if (!seg || seg === '.') {
          continue;
        } else if (seg === '..') {
          if (resolvedParts.length > 0) {
            resolvedParts.pop();
          }
        } else {
          resolvedParts.push(seg);
        }
      }

      const finalRelativePath = resolvedParts.join('/');
      return `system/endpoints/thumb.php?file=${encodeURIComponent(finalRelativePath)}&raw=1`;
    },

    resolveVideoUrl(secName, secConfig, vwallFile, ctx) {
      if (secConfig.file || secConfig.src) {
        const rel = String(secConfig.file || secConfig.src).trim();
        // Security (AUD-2026-15): Disallow data:/javascript: URLs in .vwall
        if (/^https?:\/\//i.test(rel)) {
          return rel;
        }
        return this.resolveAssetUrl(rel, vwallFile);
      }

      if (secConfig.liveUrl) {
        const live = String(secConfig.liveUrl).trim();
        if (/^https?:\/\//i.test(live)) {
          return live;
        }
        if (live.endsWith('.mp4') && !/^[a-z][a-z0-9+.-]*:/i.test(live)) {
          return this.resolveAssetUrl(live, vwallFile);
        }
      }

      const found = ctx.state.filteredFiles.find(f => {
        const nameWithoutExt = f.name.substring(0, f.name.lastIndexOf('.')) || f.name;
        return nameWithoutExt.toLowerCase() === secName.toLowerCase() && f.category === 'video';
      });

      if (found) {
        return found.file_url;
      }

      return this.resolveAssetUrl(`${secName}.mp4`, vwallFile);
    },

    renderVideoWallToContainer(targetContainer, file, config, ctx) {
      this.renderVideoWall(file, config, ctx, targetContainer);
    },

    renderVideoWall(file, config, ctx, customContainer = null) {
      const { globals, sections } = config;
      const baseW = parseFloat(globals.width) || 1920;
      const baseH = parseFloat(globals.height) || 1080;
      const resyncThreshold = parseFloat(globals.resyncThreshold) || 200;
      const resyncInterval = parseFloat(globals.resyncInterval) || 3000;

      let orderKeys = Object.keys(sections);
      if (globals.displayOrder) {
        const customOrder = globals.displayOrder.split(':').map(s => s.trim());
        orderKeys = customOrder.filter(k => sections[k]);
        for (let k of Object.keys(sections)) {
          if (!orderKeys.includes(k)) orderKeys.push(k);
        }
      }

      let overlayHtml = '';
      if (globals.overlay) {
        const overlayUrl = this.resolveAssetUrl(globals.overlay, file);
        overlayHtml = `<img class="videowall-overlay-img" src="${ctx.escapeHtml(overlayUrl)}" alt="Cockpit Overlay" />`;
      }

      let screensHtml = '';
      const screensData = [];
      const ALLOWED_FITS = new Set(['fill', 'contain', 'cover', 'none', 'scale-down']);
      const rawDefaultFit = String(globals.fit || 'fill').trim().toLowerCase();
      const defaultFit = ALLOWED_FITS.has(rawDefaultFit) ? rawDefaultFit : 'fill';

      for (let secName of orderKeys) {
        const sec = sections[secName];
        const x = parseFloat(sec.x) || 0;
        const y = parseFloat(sec.y) || 0;
        const w = parseFloat(sec.width) || 400;
        const h = parseFloat(sec.height) || 300;
        const rotate = parseInt(sec.rotate, 10) || 0;
        const layer = (sec.layer === 'fg') ? 'layer-fg' : 'layer-bg';
        const rawSecFit = String(sec.fit || defaultFit).trim().toLowerCase();
        const secFit = ALLOWED_FITS.has(rawSecFit) ? rawSecFit : defaultFit;
        const safeDomId = String(secName).replace(/[^a-zA-Z0-9_-]/g, '_') || 'screen';

        const ox = parseFloat(sec.ox);
        const oy = parseFloat(sec.oy);
        const owidth = parseFloat(sec.owidth);
        const oheight = parseFloat(sec.oheight);
        const hasAperture = !isNaN(ox) && !isNaN(oy) && !isNaN(owidth) && !isNaN(oheight) && owidth > 0 && oheight > 0;

        let leftPct, topPct, widthPct, heightPct;
        let videoStyle = '';

        if (hasAperture) {
          leftPct = ((x + ox) / baseW) * 100;
          topPct = ((y + oy) / baseH) * 100;
          widthPct = (owidth / baseW) * 100;
          heightPct = (oheight / baseH) * 100;
          const vLeft = -(ox / owidth) * 100;
          const vTop = -(oy / oheight) * 100;
          const vW = (w / owidth) * 100;
          const vH = (h / oheight) * 100;
          videoStyle = `position: absolute; left: ${vLeft}%; top: ${vTop}%; width: ${vW}%; height: ${vH}%; object-fit: ${secFit};`;
        } else {
          leftPct = (x / baseW) * 100;
          topPct = (y / baseH) * 100;
          widthPct = (w / baseW) * 100;
          heightPct = (h / baseH) * 100;

          if (rotate % 180 !== 0) {
            const vWidthPct = (h / w) * 100;
            const vHeightPct = (w / h) * 100;
            videoStyle = `position: absolute; top: 50%; left: 50%; width: ${vWidthPct}%; height: ${vHeightPct}%; transform: translate(-50%, -50%) rotate(${rotate}deg); transform-origin: center center; object-fit: ${secFit};`;
          } else if (rotate !== 0) {
            videoStyle = `width: 100%; height: 100%; transform: rotate(${rotate}deg); transform-origin: center center; object-fit: ${secFit};`;
          } else {
            videoStyle = `width: 100%; height: 100%; object-fit: ${secFit};`;
          }
        }

        const videoUrl = this.resolveVideoUrl(secName, sec, file, ctx);

        screensData.push({
          id: safeDomId,
          label: secName,
          url: videoUrl,
          layer: sec.layer || 'bg'
        });

        screensHtml += `
          <div class="videowall-screen ${layer}" id="vwall_screen_${safeDomId}" data-screen-id="${safeDomId}"
               style="left:${leftPct}%; top:${topPct}%; width:${widthPct}%; height:${heightPct}%;">
            <span class="videowall-screen-label">${ctx.escapeHtml(secName)}</span>
            <video id="vwall_video_${safeDomId}" src="${ctx.escapeHtml(videoUrl)}" playsinline preload="auto"
                   style="${videoStyle}" muted></video>
          </div>
        `;
      }

      const wallHtml = `
        <div class="videowall-modal-content" style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;">
          <div class="videowall-stage" id="videowallStage" style="aspect-ratio: ${baseW} / ${baseH};">
            <div class="videowall-canvas" id="videowallCanvas">
              ${screensHtml}
              ${overlayHtml}
            </div>

            <div class="videowall-controls-bar" id="videowallControlsBar">
              <button id="vwallMasterPlayBtn" class="videowall-btn" title="Lecture / Pause (Espace)">▶</button>
              
              <div class="videowall-progress-wrap">
                <input type="range" id="vwallMasterSeek" class="videowall-seek-slider" min="0" max="100" value="0" step="0.1" />
                <span class="videowall-time-display" id="vwallMasterTime">00:00 / 00:00</span>
              </div>

              <select id="vwallAudioSelect" class="videowall-audio-select" title="Piste audio active">
                ${screensData.map(s => `<option value="${ctx.escapeHtml(s.id)}">🔊 Audio: ${ctx.escapeHtml(s.label)}</option>`).join('')}
              </select>

              <select id="vwallFitSelect" class="videowall-audio-select" title="Mode de cadrage (Fit)">
                <option value="fill" selected>🖼️ Remplir (fill)</option>
                <option value="contain">🔍 Ajuster (contain)</option>
                <option value="cover">✂️ Découper (cover)</option>
              </select>

              <select id="vwallSpeedSelect" class="videowall-audio-select" title="Vitesse de lecture">
                <option value="0.5">0.5x</option>
                <option value="1" selected>1.0x</option>
                <option value="1.5">1.5x</option>
                <option value="2">2.0x</option>
              </select>

              <span class="videowall-sync-badge" id="vwallSyncBadge">⚡ Synchronisé</span>
              <button id="vwallFullscreenBtn" class="videowall-btn" title="Plein écran (F)">⛶</button>
            </div>
          </div>
        </div>
      `;

      if (customContainer) {
        customContainer.innerHTML = wallHtml;
      } else if (ctx.el && ctx.el.lightboxContent) {
        ctx.el.lightboxContent.innerHTML = wallHtml;
      }

      this.initSyncEngine(screensData, resyncThreshold, resyncInterval, ctx);
    },

    initSyncEngine(screensData, thresholdMs, intervalMs, ctx) {
      const videos = screensData.map(s => document.getElementById(`vwall_video_${s.id}`)).filter(Boolean);
      if (videos.length === 0) return;

      const masterVideo = videos[0];
      let isSeeking = false;
      let activeAudioId = screensData[0]?.id;

      const playBtn = document.getElementById('vwallMasterPlayBtn');
      const seekSlider = document.getElementById('vwallMasterSeek');
      const timeDisplay = document.getElementById('vwallMasterTime');
      const audioSelect = document.getElementById('vwallAudioSelect');
      const fitSelect = document.getElementById('vwallFitSelect');
      const speedSelect = document.getElementById('vwallSpeedSelect');
      const fullscreenBtn = document.getElementById('vwallFullscreenBtn');
      const syncBadge = document.getElementById('vwallSyncBadge');

      const setAudioSource = (sourceId) => {
        activeAudioId = sourceId;
        screensData.forEach(s => {
          const v = document.getElementById(`vwall_video_${s.id}`);
          const screenEl = document.getElementById(`vwall_screen_${s.id}`);
          if (v) {
            v.muted = (s.id !== sourceId);
          }
          if (screenEl) {
            screenEl.classList.toggle('active-audio', s.id === sourceId);
          }
        });
      };
      setAudioSource(activeAudioId);

      screensData.forEach(s => {
        const screenEl = document.getElementById(`vwall_screen_${s.id}`);
        if (screenEl) {
          screenEl.onclick = (e) => {
            e.stopPropagation();
            if (audioSelect) audioSelect.value = s.id;
            setAudioSource(s.id);
          };
        }
      });

      const togglePlay = () => {
        if (masterVideo.paused) {
          videos.forEach(v => v.play().catch(() => { }));
          if (playBtn) playBtn.textContent = '⏸';
        } else {
          videos.forEach(v => v.pause());
          if (playBtn) playBtn.textContent = '▶';
        }
      };

      if (playBtn) playBtn.onclick = togglePlay;

      masterVideo.ontimeupdate = () => {
        if (isSeeking) return;
        const cur = masterVideo.currentTime;
        const dur = masterVideo.duration || 1;
        if (seekSlider) seekSlider.value = (cur / dur) * 100;
        if (timeDisplay) {
          const formatTime = (sec) => {
            const m = Math.floor(sec / 60).toString().padStart(2, '0');
            const s = Math.floor(sec % 60).toString().padStart(2, '0');
            return `${m}:${s}`;
          };
          timeDisplay.textContent = `${formatTime(cur)} / ${formatTime(dur)}`;
        }
      };

      if (seekSlider) {
        seekSlider.oninput = () => {
          isSeeking = true;
          const targetTime = (seekSlider.value / 100) * (masterVideo.duration || 1);
          videos.forEach(v => { v.currentTime = targetTime; });
        };
        seekSlider.onchange = () => {
          isSeeking = false;
        };
      }

      if (audioSelect) {
        audioSelect.onchange = (e) => setAudioSource(e.target.value);
      }

      if (fitSelect) {
        fitSelect.onchange = (e) => {
          const fitVal = e.target.value;
          videos.forEach(v => { v.style.objectFit = fitVal; });
        };
      }

      if (speedSelect) {
        speedSelect.onchange = (e) => {
          const rate = parseFloat(e.target.value) || 1.0;
          videos.forEach(v => { v.playbackRate = rate; });
        };
      }

      if (fullscreenBtn) {
        fullscreenBtn.onclick = () => {
          const stage = document.getElementById('videowallStage');
          if (!document.fullscreenElement) {
            stage.requestFullscreen().catch(() => { });
          } else {
            document.exitFullscreen().catch(() => { });
          }
        };
      }

      const thresholdSecs = thresholdMs / 1000.0;
      this.syncIntervalId = setInterval(() => {
        if (masterVideo.paused || isSeeking) return;

        const masterTime = masterVideo.currentTime;
        let hasDrift = false;

        videos.forEach(v => {
          if (v !== masterVideo && v.readyState >= 2) {
            const diff = Math.abs(v.currentTime - masterTime);
            if (diff > thresholdSecs) {
              v.currentTime = masterTime;
              hasDrift = true;
            }
          }
        });

        if (syncBadge) {
          if (hasDrift) {
            syncBadge.textContent = '⚡ Réaligné';
            syncBadge.style.borderColor = '#eab308';
            syncBadge.style.color = '#fde047';
            setTimeout(() => {
              syncBadge.textContent = '⚡ Synchronisé';
              syncBadge.style.borderColor = 'rgba(34, 197, 94, 0.4)';
              syncBadge.style.color = '#4ade80';
            }, 1200);
          }
        }
      }, intervalMs);

      const keyHandler = (e) => {
        if (!document.getElementById('videowallStage')) {
          window.removeEventListener('keydown', keyHandler);
          return;
        }

        const isInputFocused = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
        if (isInputFocused && document.activeElement !== seekSlider) return;

        if (e.code === 'Space') {
          e.preventDefault();
          togglePlay();
        } else if (e.key === 'm' || e.key === 'M') {
          const currentAudioVideo = document.getElementById(`vwall_video_${activeAudioId}`);
          if (currentAudioVideo) currentAudioVideo.muted = !currentAudioVideo.muted;
        } else if (e.key === 'f' || e.key === 'F') {
          const stage = document.getElementById('videowallStage');
          if (!document.fullscreenElement) stage.requestFullscreen().catch(() => { });
          else document.exitFullscreen().catch(() => { });
        } else if (e.key === 'ArrowRight') {
          videos.forEach(v => { v.currentTime = Math.min(v.duration || 99999, v.currentTime + 5); });
        } else if (e.key === 'ArrowLeft') {
          videos.forEach(v => { v.currentTime = Math.max(0, v.currentTime - 5); });
        }
      };

      window.addEventListener('keydown', keyHandler);
    },

    cleanup() {
      if (this.syncIntervalId) {
        clearInterval(this.syncIntervalId);
        this.syncIntervalId = null;
      }
    }
  };

  window.VideoPlayerApp = VideoViewerPlugin;
  window.videoPlayerApp = VideoViewerPlugin;
  window.VideoWallApp = VideoWallViewerPlugin;
  window.videoWallApp = VideoWallViewerPlugin;

  // Register with system MediaViewerRegistry
  if (window.MediaViewerRegistry) {
    window.MediaViewerRegistry.register(VideoViewerPlugin);
    window.MediaViewerRegistry.register(VideoWallViewerPlugin);
  }

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('video-player', VideoViewerPlugin);
  }
})(window);
