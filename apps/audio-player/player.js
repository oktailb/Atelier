/**
 * Atelier by GallusTech - Audio Player Application
 * Autonomous audio player widget with playback controls, glowing frequency wave animation, and ID3 tags.
 */
(function (window) {
  'use strict';

  const AudioViewerPlugin = {
    id: 'audio-pip',
    nameKey: 'viewer.audio',
    categories: ['audio'],
    extensions: ['mp3', 'ogg', 'wav', 'm4a', 'flac', 'aac', 'wma', 'opus'],
    mimeTypes: ['audio/*'],
    defaultTarget: 'pip',
    supportsFullscreen: false,
    supportsPip: true,
    cssPath: 'apps/audio-player/player.css',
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
      const allAudio = (Array.isArray(options.playlist) && options.playlist.length > 0)
        ? options.playlist
        : ((effectiveCtx.state && Array.isArray(effectiveCtx.state.filteredFiles))
          ? effectiveCtx.state.filteredFiles.filter((f) => f && (f.category === 'audio' || this.extensions.includes(String(f.extension || '').toLowerCase())))
          : [file]);
      const playlist = allAudio.length > 0 ? allAudio : [file];
      const currentIndex = Math.max(0, playlist.findIndex((f) => f && f.path === file.path));

      const isE2eeAudio = Boolean(window.sys && window.sys.e2ee && typeof window.sys.e2ee.resolveFileObjectUrl === 'function' && window.sys.e2ee.isUserSpacePath(file.path));
      const initialAudSrc = (isE2eeAudio && window.sys.e2ee.isE2eeActive()) ? '' : file.file_url;
      const canDownloadItem = effectiveCtx.state.isAdmin || (effectiveCtx.state.userRights ? effectiveCtx.state.userRights.can_download_item !== false : true);
      const controlsListAttr = canDownloadItem ? '' : 'controlsList="nodownload"';
      const cleanPathId = encodeURIComponent(file.path).replace(/%/g, '_');
      const winId = `audio-${cleanPathId}`;

      // 1. WebOS Window Manager Mode (Primary)
      if (window.WindowManager) {
        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle('audio-player')
          : (effectiveCtx.t('apps.audio-player.title'));

        const win = window.WindowManager.createWindow({
          id: winId,
          appId: 'audio-player',
          appName: appTitle,
          fileName: file.name,
          title: `${appTitle} : ${file.name}`,
          icon: '🎵',
          width: 480,
          height: 220,
          content: `
            <div class="webos-audio-card" id="audioCard-${cleanPathId}" style="padding:1.5rem;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1rem;height:100%;background:var(--window-bg, var(--bg-main));color:var(--text-main);position:relative;">
              <div style="font-size:2.5rem;animation:pulse 2s infinite ease-in-out;">🎵</div>
              <div id="audioTitle-${cleanPathId}" style="font-weight:600;color:var(--text-main);text-align:center;max-width:90%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${effectiveCtx.escapeHtml(file.comment || file.name)}</div>
              <audio id="audio-${cleanPathId}" src="${initialAudSrc}" controls ${controlsListAttr} autoplay style="width:100%;max-width:380px;"></audio>
            </div>
          `,
          onClose: () => {
            const aud = document.getElementById(`audio-${cleanPathId}`);
            if (aud) {
              aud.pause();
              aud.src = '';
            }
            this.instances.delete(winId);
          },
          onFocus: () => {
            if (window.MenuBarManager) {
              window.MenuBarManager.registerAppMenu('audio-player', (container) => {
                const inst = this.instances.get(winId);
                const curFile = (inst && inst.file) || file;
                container.innerHTML = `
                  <div class="app-menu-left">
                    <span class="app-menu-pill active" style="font-weight:600;">🎵 ${effectiveCtx.escapeHtml(curFile.name)}</span>
                    <button type="button" class="app-menu-pill" id="menuAudPlayPauseBtn">⏯️ Lecture / Pause</button>
                    <button type="button" class="app-menu-pill" id="menuAudMuteBtn">🔊 Muet</button>
                    <button type="button" class="app-menu-pill" id="menuAudInfoBtn">ℹ️ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}</button>
                  </div>
                `;
                const aud = document.getElementById(`audio-${cleanPathId}`);
                if (aud) {
                  const ppBtn = container.querySelector('#menuAudPlayPauseBtn');
                  const muteBtn = container.querySelector('#menuAudMuteBtn');
                  const infoBtn = container.querySelector('#menuAudInfoBtn');
                  if (ppBtn) ppBtn.onclick = () => { if (aud.paused) aud.play(); else aud.pause(); };
                  if (muteBtn) muteBtn.onclick = () => { aud.muted = !aud.muted; muteBtn.textContent = aud.muted ? '🔇 Rétablir son' : '🔊 Muet'; };
                  if (infoBtn) infoBtn.onclick = () => { if (window.sys && window.sys.showMetadata) window.sys.showMetadata(curFile); };
                }
              });
              window.MenuBarManager.setActiveApp('audio-player');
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
          shuffle: false,
          getAudio: () => document.getElementById(`audio-${cleanPathId}`)
        });

        if (isE2eeAudio) {
          window.sys.e2ee.resolveFileObjectUrl(file.file_url, file.path).then((resolvedUrl) => {
            const aud = document.getElementById(`audio-${cleanPathId}`);
            if (aud && resolvedUrl) {
              aud.src = resolvedUrl;
              try { const p = aud.play(); if (p && p.catch) p.catch(() => {}); } catch (_e) {}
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
        <div class="audio-pip-wrapper">
          <div class="audio-pip-icon">🎵</div>
          <audio id="pipActiveAudio" src="${file.file_url}" controls ${controlsListAttr} autoplay style="width:100%;"></audio>
        </div>
      `;

      return true;
    },

    // -------------------------------------------------------------------------
    // UNIVERSAL AI AGENT CONTRACT (Phase I — Lot 0.B Compagnon-First)
    // -------------------------------------------------------------------------
    isWindowOpen() {
      return (this.instances && this.instances.size > 0) || Boolean(document.getElementById('pipActiveAudio'));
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
      const host = (inst.cleanPathId && document.getElementById(`audioCard-${inst.cleanPathId}`))
        || (inst.win && inst.win.element ? inst.win.element.querySelector('.window-content') : null);
      if (!host) return;
      let bar = host.querySelector('.audio-companion-banner');
      if (!bar) {
        bar = document.createElement('div');
        bar.className = 'audio-companion-banner';
        bar.style.cssText = 'position:absolute;top:0;left:0;right:0;z-index:10;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:5px 10px;font-size:0.75rem;background:rgba(99,102,241,0.16);border-bottom:1px solid rgba(99,102,241,0.38);color:var(--text-main,#f8fafc);';
        host.appendChild(bar);
      }
      bar.innerHTML = '';
      const span = document.createElement('span');
      span.textContent = `✨ ${clean}`;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = '✕';
      btn.style.cssText = 'background:transparent;border:none;color:inherit;cursor:pointer;font-size:0.75rem;opacity:0.75;';
      btn.onclick = () => bar.remove();
      bar.appendChild(span);
      bar.appendChild(btn);
    },

    _switchTrack(inst, nextIndex) {
      if (!inst || !Array.isArray(inst.playlist) || inst.playlist.length === 0) return null;
      const idx = ((nextIndex % inst.playlist.length) + inst.playlist.length) % inst.playlist.length;
      const track = inst.playlist[idx];
      if (!track) return null;
      if (!track.file_url && track.path) {
        track.file_url = `system/endpoints/thumb.php?file=${encodeURIComponent(track.path)}&raw=1`;
      }
      inst.currentIndex = idx;
      inst.file = track;
      const aud = typeof inst.getAudio === 'function' ? inst.getAudio() : null;
      if (aud) {
        const assignAndPlay = (srcUrl) => {
          aud.src = srcUrl;
          if (typeof aud.play === 'function') {
            try { const p = aud.play(); if (p && typeof p.catch === 'function') p.catch(() => {}); } catch (_e) {}
          }
        };
        if (window.sys && window.sys.e2ee && typeof window.sys.e2ee.resolveFileObjectUrl === 'function' && window.sys.e2ee.isUserSpacePath(track.path)) {
          window.sys.e2ee.resolveFileObjectUrl(track.file_url, track.path).then(assignAndPlay).catch(() => {});
        } else {
          assignAndPlay(track.file_url);
        }
      }
      const titleEl = inst.cleanPathId && document.getElementById(`audioTitle-${inst.cleanPathId}`);
      if (titleEl) titleEl.textContent = track.comment || track.name || '';
      return track;
    },

    getAgentContext() {
      const winId = arguments.length > 0 ? arguments[0] : null;
      const inst = this._resolveAgentInstance(winId);
      if (!inst) return null;
      const aud = typeof inst.getAudio === 'function' ? inst.getAudio() : null;
      return {
        window_id: inst.winId || null,
        track_name: inst.file ? inst.file.name : '',
        track_path: inst.file ? inst.file.path : '',
        paused: aud ? Boolean(aud.paused) : true,
        current_time: aud ? Number((aud.currentTime || 0).toFixed(1)) : 0,
        duration: aud && Number.isFinite(aud.duration) ? Number(aud.duration.toFixed(1)) : null,
        volume: aud ? Number((aud.volume ?? 1).toFixed(2)) : 1,
        muted: aud ? Boolean(aud.muted) : false,
        playback_rate: aud ? Number((aud.playbackRate || 1).toFixed(2)) : 1,
        loop: aud ? Boolean(aud.loop) : false,
        shuffle: Boolean(inst.shuffle),
        playlist_index: (inst.currentIndex || 0) + 1,
        playlist_count: Array.isArray(inst.playlist) ? inst.playlist.length : 1,
        playlist: (inst.playlist || []).slice(0, 20).map((t, i) => ({ id: `t${i + 1}`, name: t.name, path: t.path }))
      };
    },

    getAgentTools() {
      return [
        {
          name: 'get_state',
          description: 'Reads the Audio Player state (current track, timecode, duration, volume, shuffle/loop, and playlist items t1..tN).',
          risk: 'read',
          parameters: { type: 'object', properties: {} }
        },
        {
          name: 'control',
          description: 'Controls Audio Player playback (play, pause, toggle, next, prev, seek, volume, mute, playback_rate, loop, shuffle, select_track).',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              action: { type: 'string', enum: ['play', 'pause', 'toggle', 'next', 'prev', 'seek', 'volume', 'mute', 'playback_rate', 'loop', 'shuffle', 'select_track'] },
              time: { type: 'string', description: 'Target time in seconds or MM:SS when action=seek' },
              volume: { type: 'number', description: 'Volume 0.0 to 1.0 when action=volume' },
              speed: { type: 'number', description: 'Playback speed 0.25 to 4.0 when action=playback_rate' },
              track: { type: 'string', description: 'Track ID ("t2"), 1-based index, or name when action=select_track' },
              enabled: { type: 'boolean', description: 'Optional boolean for mute/loop/shuffle' },
              commentary: { type: 'string', description: 'Optional short note shown in the Audio Player window' }
            },
            required: ['action']
          }
        },
        {
          name: 'load_tracks',
          description: 'Loads audio tracks from a VFS directory or explicit list of audio paths into Audio Player.',
          risk: 'mutate_app',
          alwaysAvailable: false,
          parameters: {
            type: 'object',
            properties: {
              dir: { type: 'string', description: 'VFS folder path to load audio files from' },
              paths: { type: 'array', items: { type: 'string' }, description: 'Optional explicit VFS audio file paths' },
              commentary: { type: 'string', description: 'Optional short note shown in the Audio Player window' }
            }
          }
        }
      ];
    },

    async executeAgentTool(name, args = {}, ctx = {}) {
      const targetWinId = (args && args.window_id) || (ctx && ctx.windowId) || null;
      const inst = this._resolveAgentInstance(targetWinId);

      if (name === 'load_tracks') {
        const api = ctx.api || (window.sys && window.sys.api);
        let tracks = [];
        if (Array.isArray(args.paths) && args.paths.length > 0) {
          tracks = args.paths.map((p) => {
            const clean = String(p || '').replace(/\\/g, '/').replace(/^\/+/, '');
            const nm = clean.split('/').pop() || clean;
            return { name: nm, path: clean, category: 'audio', file_url: `system/endpoints/thumb.php?file=${encodeURIComponent(clean)}&raw=1` };
          }).filter((t) => t.path);
        } else if (args.dir !== undefined && api && typeof api.get === 'function') {
          const res = await api.get('get_gallery', { dir: String(args.dir || '') });
          if (!res || !res.success) return { success: false, error: (res && res.error) || 'Failed to read audio directory.' };
          tracks = (res.files || []).filter((f) => f && (f.category === 'audio' || (!f.category && this.extensions.includes(String(f.extension || '').toLowerCase()))));
        }
        if (tracks.length === 0) {
          return { success: false, rejected: true, error: 'No audio tracks found to load.' };
        }
        if (inst) {
          inst.playlist = tracks;
          this._switchTrack(inst, 0);
          if (args.commentary) this._showCompanionBanner(inst, args.commentary);
        } else {
          this.open(tracks[0], { playlist: tracks });
          const newInst = this._resolveAgentInstance();
          if (args.commentary && newInst) this._showCompanionBanner(newInst, args.commentary);
        }
        return { success: true, loaded_count: tracks.length, current_track: tracks[0].name, playlist: tracks.slice(0, 20).map((t, i) => ({ id: `t${i + 1}`, name: t.name })) };
      }

      if (!inst) return { success: false, error: 'No open Audio Player window.' };
      const aud = typeof inst.getAudio === 'function' ? inst.getAudio() : null;
      const showNote = () => { if (args && args.commentary) this._showCompanionBanner(inst, args.commentary); };

      if (name === 'get_state') {
        return Object.assign({ success: true }, this.getAgentContext(inst.winId));
      }

      if (name === 'control') {
        const act = String(args.action || '').toLowerCase();
        if (act === 'play') {
          if (aud && typeof aud.play === 'function') { try { const p = aud.play(); if (p && p.catch) p.catch(() => {}); } catch (_e) {} }
        } else if (act === 'pause') {
          if (aud && typeof aud.pause === 'function') aud.pause();
        } else if (act === 'toggle') {
          if (aud) { if (aud.paused) { const p = aud.play && aud.play(); if (p && p.catch) p.catch(() => {}); } else if (aud.pause) aud.pause(); }
        } else if (act === 'next') {
          const nextIdx = inst.shuffle && inst.playlist.length > 1
            ? Math.floor(Math.random() * inst.playlist.length)
            : (inst.currentIndex || 0) + 1;
          this._switchTrack(inst, nextIdx);
        } else if (act === 'prev') {
          this._switchTrack(inst, (inst.currentIndex || 0) - 1);
        } else if (act === 'select_track') {
          const ref = String(args.track || '').trim().toLowerCase();
          const list = inst.playlist || [];
          let targetIdx = -1;
          const m = /^t?(\d+)$/i.exec(ref);
          if (m) targetIdx = parseInt(m[1], 10) - 1;
          else targetIdx = list.findIndex((t) => String(t.name || '').toLowerCase() === ref || String(t.name || '').toLowerCase().includes(ref));
          if (targetIdx < 0 || targetIdx >= list.length) {
            return { success: false, rejected: true, error: `Track '${args.track || ''}' not found.`, valid_tracks: list.slice(0, 15).map((t, i) => ({ id: `t${i + 1}`, name: t.name })) };
          }
          this._switchTrack(inst, targetIdx);
        } else if (act === 'seek') {
          const sec = this._parseTimeSec(args.time);
          if (!Number.isFinite(sec)) return { success: false, rejected: true, error: 'Valid time (seconds or MM:SS) required.' };
          if (aud) aud.currentTime = Math.max(0, Number.isFinite(aud.duration) ? Math.min(aud.duration, sec) : sec);
        } else if (act === 'volume') {
          const v = Number(args.volume);
          if (!Number.isFinite(v) || v < 0 || v > 1) return { success: false, rejected: true, error: 'Volume must be between 0.0 and 1.0.' };
          if (aud) aud.volume = v;
        } else if (act === 'mute') {
          if (aud) aud.muted = typeof args.enabled === 'boolean' ? args.enabled : !aud.muted;
        } else if (act === 'playback_rate') {
          const sp = Number(args.speed);
          if (!Number.isFinite(sp) || sp < 0.25 || sp > 4) return { success: false, rejected: true, error: 'Playback speed must be between 0.25 and 4.0.' };
          if (aud) aud.playbackRate = sp;
        } else if (act === 'loop') {
          if (aud) aud.loop = typeof args.enabled === 'boolean' ? args.enabled : !aud.loop;
        } else if (act === 'shuffle') {
          inst.shuffle = typeof args.enabled === 'boolean' ? args.enabled : !inst.shuffle;
        } else {
          return { success: false, rejected: true, error: `Unknown audio control action '${act}'.` };
        }
        showNote();
        return Object.assign({ success: true, action: act }, this.getAgentContext(inst.winId));
      }

      return { success: false, error: `Unknown audio-player tool '${name}'.` };
    }
  };

  window.AudioPlayerApp = AudioViewerPlugin;
  window.audioPlayerApp = AudioViewerPlugin;

  if (window.MediaViewerRegistry) {
    window.MediaViewerRegistry.register(AudioViewerPlugin);
  }

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('audio-player', AudioViewerPlugin);
  }
})(window);
