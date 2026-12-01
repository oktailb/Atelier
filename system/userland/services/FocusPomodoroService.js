/**
 * Atelier WebOS - Phase H (Lot 4): Focus / Pomodoro Timer & Pure Web Audio Ambient Soundscapes
 * Taskbar tray widget featuring:
 *   - Pomodoro countdown (25m Focus / 5m Short Break / 15m Long Break) + session counter
 *   - 100% procedural Web Audio API soundscapes (Rain, Wind, Pink Noise) — zero external audio files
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

  const PRESETS = {
    focus: 25 * 60,
    short: 5 * 60,
    long: 15 * 60
  };

  class FocusPomodoroService {
    constructor() {
      this.mode = 'focus';
      this.remainingSeconds = PRESETS.focus;
      this.running = false;
      this.completedSessions = 0;
      this._timerId = null;

      // Pure Web Audio procedural synth state
      this.soundMode = 'off'; // 'off' | 'rain' | 'wind' | 'pink'
      this.volume = 0.35;
      this._audioCtx = null;
      this._activeNodes = [];
      this._masterGain = null;

      this._popoverOpen = false;
      this._bound = false;
    }

    init() {
      const btn = document.getElementById('taskbarFocusBtn');
      const pop = document.getElementById('taskbarFocusPopover');
      if (!btn || !pop || this._bound) return;
      this._bound = true;

      btn.onclick = (e) => {
        e.stopPropagation();
        this.togglePopover();
      };

      document.addEventListener('click', (e) => {
        if (this._popoverOpen && !e.target.closest('#taskbarFocusBtn') && !e.target.closest('#taskbarFocusPopover')) {
          this.hidePopover();
        }
      });

      this._updateTrayPill();
    }

    formatTime(totalSec) {
      const sec = Math.max(0, Math.floor(Number(totalSec) || 0));
      const m = Math.floor(sec / 60);
      const s = sec % 60;
      return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
    }

    setMode(mode) {
      if (!Object.prototype.hasOwnProperty.call(PRESETS, mode)) return;
      this.pause();
      this.mode = mode;
      this.remainingSeconds = PRESETS[mode];
      this._updateTrayPill();
      if (this._popoverOpen) this.renderPopover();
    }

    start() {
      if (this.running) return;
      if (this.remainingSeconds <= 0) {
        this.remainingSeconds = PRESETS[this.mode] || PRESETS.focus;
      }
      this.running = true;
      this._timerId = setInterval(() => this._tick(), 1000);
      this._updateTrayPill();
      if (this._popoverOpen) this.renderPopover();
    }

    pause() {
      if (!this.running) return;
      this.running = false;
      if (this._timerId) {
        clearInterval(this._timerId);
        this._timerId = null;
      }
      this._updateTrayPill();
      if (this._popoverOpen) this.renderPopover();
    }

    reset() {
      this.pause();
      this.remainingSeconds = PRESETS[this.mode] || PRESETS.focus;
      this._updateTrayPill();
      if (this._popoverOpen) this.renderPopover();
    }

    _tick() {
      if (!this.running) return;
      this.remainingSeconds = Math.max(0, this.remainingSeconds - 1);
      this._updateTrayPill();
      const timeEl = document.querySelector('#taskbarFocusPopover .focus-clock-readout');
      if (timeEl) timeEl.textContent = this.formatTime(this.remainingSeconds);

      if (this.remainingSeconds === 0) {
        this.pause();
        if (this.mode === 'focus') {
          this.completedSessions++;
        }
        this._playCompletionChime();
        const doneMsg = this.mode === 'focus'
          ? t('focus.done_focus', { count: this.completedSessions })
          : t('focus.done_break');
        if (window.sys && window.sys.toast && typeof window.sys.toast.success === 'function') {
          window.sys.toast.success('🍅 ' + doneMsg);
        }
        if (this._popoverOpen) this.renderPopover();
      }
    }

    // -------------------------------------------------------------
    // PURE WEB AUDIO API PROCEDURAL AMBIENT ENGINE (ZERO EXTERNAL FILES)
    // -------------------------------------------------------------
    _ensureAudioContext() {
      if (this._audioCtx) {
        if (this._audioCtx.state === 'suspended' && typeof this._audioCtx.resume === 'function') {
          this._audioCtx.resume().catch(() => {});
        }
        return this._audioCtx;
      }
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return null;
      try {
        this._audioCtx = new Ctx();
        return this._audioCtx;
      } catch (e) {
        return null;
      }
    }

    stopSound() {
      this._activeNodes.forEach((node) => {
        try {
          if (typeof node.stop === 'function') node.stop();
          if (typeof node.disconnect === 'function') node.disconnect();
        } catch (e) {}
      });
      this._activeNodes = [];
      this._masterGain = null;
      this.soundMode = 'off';
      this._updateTrayPill();
      if (this._popoverOpen) this.renderPopover();
    }

    setVolume(val) {
      const v = Math.max(0, Math.min(1, Number(val) || 0));
      this.volume = v;
      if (this._masterGain && this._audioCtx) {
        try {
          this._masterGain.gain.setTargetAtTime(v * 0.45, this._audioCtx.currentTime, 0.05);
        } catch (e) {
          this._masterGain.gain.value = v * 0.45;
        }
      }
    }

    setSound(mode) {
      const clean = ['off', 'rain', 'wind', 'pink'].includes(mode) ? mode : 'off';
      if (clean === 'off') {
        this.stopSound();
        return;
      }
      if (this.soundMode === clean && this._activeNodes.length > 0) {
        return;
      }
      this.stopSound();
      this.soundMode = clean;

      const ctx = this._ensureAudioContext();
      if (!ctx) {
        this._updateTrayPill();
        if (this._popoverOpen) this.renderPopover();
        return;
      }

      // Generate 3-second seamless procedural noise buffer (Paul Kellet pink noise or white noise)
      const sampleRate = ctx.sampleRate || 44100;
      const length = sampleRate * 3;
      const buffer = ctx.createBuffer(1, length, sampleRate);
      const data = buffer.getChannelData(0);

      let b0 = 0, b1 = 0, b2 = 0, b3 = 0, b4 = 0, b5 = 0, b6 = 0;
      for (let i = 0; i < length; i++) {
        const white = Math.random() * 2 - 1;
        b0 = 0.99886 * b0 + white * 0.0555179;
        b1 = 0.99332 * b1 + white * 0.0750759;
        b2 = 0.96900 * b2 + white * 0.1538520;
        b3 = 0.86650 * b3 + white * 0.3104856;
        b4 = 0.55000 * b4 + white * 0.5329522;
        b5 = -0.7616 * b5 - white * 0.0168980;
        const pink = (b0 + b1 + b2 + b3 + b4 + b5 + b6 + white * 0.5362) * 0.06;
        b6 = white * 0.115926;
        data[i] = (clean === 'rain') ? (pink * 0.7 + white * 0.12) : pink;
      }

      const src = ctx.createBufferSource();
      src.buffer = buffer;
      src.loop = true;

      const master = ctx.createGain();
      master.gain.value = this.volume * 0.45;
      this._masterGain = master;

      const nodes = [src, master];

      if (clean === 'rain') {
        const lp = ctx.createBiquadFilter();
        lp.type = 'lowpass';
        lp.frequency.value = 1800;
        const hp = ctx.createBiquadFilter();
        hp.type = 'highpass';
        hp.frequency.value = 260;
        src.connect(hp);
        hp.connect(lp);
        lp.connect(master);
        nodes.push(lp, hp);
      } else if (clean === 'wind') {
        const bp = ctx.createBiquadFilter();
        bp.type = 'bandpass';
        bp.frequency.value = 420;
        bp.Q.value = 1.6;

        const lfo = ctx.createOscillator();
        lfo.type = 'sine';
        lfo.frequency.value = 0.12;
        const lfoGain = ctx.createGain();
        lfoGain.gain.value = 220;
        lfo.connect(lfoGain);
        lfoGain.connect(bp.frequency);
        lfo.start();

        src.connect(bp);
        bp.connect(master);
        nodes.push(bp, lfo, lfoGain);
      } else {
        // Pure warm pink noise
        const lp = ctx.createBiquadFilter();
        lp.type = 'lowpass';
        lp.frequency.value = 1200;
        src.connect(lp);
        lp.connect(master);
        nodes.push(lp);
      }

      master.connect(ctx.destination);
      src.start();
      this._activeNodes = nodes;

      this._updateTrayPill();
      if (this._popoverOpen) this.renderPopover();
    }

    _playCompletionChime() {
      const ctx = this._ensureAudioContext();
      if (!ctx) return;
      try {
        const now = ctx.currentTime;
        [523.25, 659.25].forEach((freq, idx) => {
          const osc = ctx.createOscillator();
          const gain = ctx.createGain();
          osc.type = 'sine';
          osc.frequency.value = freq;
          gain.gain.setValueAtTime(0.001, now + idx * 0.18);
          gain.gain.exponentialRampToValueAtTime(0.18, now + idx * 0.18 + 0.03);
          gain.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.18 + 0.65);
          osc.connect(gain);
          gain.connect(ctx.destination);
          osc.start(now + idx * 0.18);
          osc.stop(now + idx * 0.18 + 0.7);
        });
      } catch (e) {}
    }

    _updateTrayPill() {
      const btn = document.getElementById('taskbarFocusBtn');
      const pill = document.getElementById('taskbarFocusPill');
      if (!btn || !pill) return;
      btn.classList.toggle('active', this.running || this.soundMode !== 'off');
      if (this.running) {
        pill.textContent = this.formatTime(this.remainingSeconds);
        pill.style.display = 'inline';
      } else if (this.soundMode !== 'off') {
        pill.textContent = this.soundMode === 'rain' ? '🌧️' : (this.soundMode === 'wind' ? '🌬️' : '〰️');
        pill.style.display = 'inline';
      } else {
        pill.textContent = '';
        pill.style.display = 'none';
      }
    }

    togglePopover() {
      if (this._popoverOpen) this.hidePopover();
      else this.showPopover();
    }

    showPopover() {
      const pop = document.getElementById('taskbarFocusPopover');
      if (!pop) return;
      this._popoverOpen = true;
      this.renderPopover();
      pop.style.display = 'block';
    }

    hidePopover() {
      const pop = document.getElementById('taskbarFocusPopover');
      this._popoverOpen = false;
      if (pop) pop.style.display = 'none';
    }

    renderPopover() {
      const pop = document.getElementById('taskbarFocusPopover');
      if (!pop) return;

      pop.innerHTML = `
        <div class="focus-pop-header">
          <span class="focus-pop-title">🍅 ${esc(t('focus.title'))}</span>
          <span class="focus-pop-sessions">${esc(t('focus.sessions_count', { count: this.completedSessions }))}</span>
        </div>
        <div class="focus-mode-tabs">
          <button type="button" class="focus-mode-btn${this.mode === 'focus' ? ' active' : ''}" data-mode="focus">${esc(t('focus.mode_focus'))}</button>
          <button type="button" class="focus-mode-btn${this.mode === 'short' ? ' active' : ''}" data-mode="short">${esc(t('focus.mode_short'))}</button>
          <button type="button" class="focus-mode-btn${this.mode === 'long' ? ' active' : ''}" data-mode="long">${esc(t('focus.mode_long'))}</button>
        </div>
        <div class="focus-clock-readout">${esc(this.formatTime(this.remainingSeconds))}</div>
        <div class="focus-controls">
          <button type="button" class="focus-ctrl-btn focus-primary-btn" data-action="toggle">
            ${this.running ? '⏸ ' + esc(t('focus.pause')) : '▶ ' + esc(t('focus.start'))}
          </button>
          <button type="button" class="focus-ctrl-btn" data-action="reset">↺ ${esc(t('focus.reset'))}</button>
        </div>
        <div class="focus-sound-section">
          <div class="focus-sound-label">🎧 ${esc(t('focus.ambient_title'))}</div>
          <div class="focus-sound-grid">
            <button type="button" class="focus-sound-btn${this.soundMode === 'off' ? ' active' : ''}" data-sound="off">🔇 ${esc(t('focus.sound_off'))}</button>
            <button type="button" class="focus-sound-btn${this.soundMode === 'rain' ? ' active' : ''}" data-sound="rain">🌧️ ${esc(t('focus.sound_rain'))}</button>
            <button type="button" class="focus-sound-btn${this.soundMode === 'wind' ? ' active' : ''}" data-sound="wind">🌬️ ${esc(t('focus.sound_wind'))}</button>
            <button type="button" class="focus-sound-btn${this.soundMode === 'pink' ? ' active' : ''}" data-sound="pink">〰️ ${esc(t('focus.sound_pink'))}</button>
          </div>
          <div class="focus-vol-row">
            <span>🔊</span>
            <input type="range" class="focus-vol-slider" min="0" max="100" value="${Math.round(this.volume * 100)}" aria-label="${esc(t('focus.volume'))}" />
            <span class="focus-vol-pct">${Math.round(this.volume * 100)}%</span>
          </div>
        </div>
      `;

      pop.querySelectorAll('.focus-mode-btn').forEach((b) => {
        b.onclick = () => this.setMode(b.dataset.mode);
      });
      const toggleBtn = pop.querySelector('[data-action="toggle"]');
      if (toggleBtn) toggleBtn.onclick = () => (this.running ? this.pause() : this.start());
      const resetBtn = pop.querySelector('[data-action="reset"]');
      if (resetBtn) resetBtn.onclick = () => this.reset();

      pop.querySelectorAll('.focus-sound-btn').forEach((b) => {
        b.onclick = () => this.setSound(b.dataset.sound);
      });
      const slider = pop.querySelector('.focus-vol-slider');
      const pctEl = pop.querySelector('.focus-vol-pct');
      if (slider) {
        slider.oninput = () => {
          const pct = parseInt(slider.value, 10) || 0;
          if (pctEl) pctEl.textContent = `${pct}%`;
          this.setVolume(pct / 100);
        };
      }
    }
  }

  const instance = new FocusPomodoroService();
  window.FocusPomodoroService = FocusPomodoroService;
  window.sys = window.sys || {};
  window.sys.focus = instance;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => instance.init());
  } else {
    instance.init();
  }
})(window, document);
