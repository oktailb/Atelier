/**
 * Atelier by GallusTech - Foot Pong Arcade Game
 * Modern WebOS multi-instance arcade soccer pong with dynamic mouse angle paddle physics,
 * ball spin, AI bot opponent, sound synthesizers, and goal celebration VFX.
 */
(function(window) {
  'use strict';

  class FootSoundEngine {
    get audio() { return (window.sys && window.sys.audio) || null; }
    playKick(power = 1) { if (this.audio) this.audio.playBounce(); }
    playBounce() { if (this.audio) this.audio.playBounce(); }
    playWhistle() { if (this.audio) this.audio.playClick(); }
    playGoal() { if (this.audio) this.audio.playWin(); }
  }

  class FootGameInstance {
    constructor(app, id, options = {}) {
      this.app = app;
      this.id = id;
      this.winId = `foot-${id}`;
      this.options = options;

      this.sound = new FootSoundEngine();
      this.difficulty = options.difficulty || 'normal'; // easy, normal, pro
      this.mode = options.mode || 'match'; // match, arcade

      // Virtual Coordinate Pitch Space: 1024 x 768
      this.V_WIDTH = 1024;
      this.V_HEIGHT = 768;
      this.GOAL_TOP = 260;
      this.GOAL_BOTTOM = 508;
      this.GOAL_DEPTH = 50;

      // Scores & Timers
      this.playerScore = 0;
      this.cpuScore = 0;
      this.targetScore = Math.max(1, Math.min(20, parseInt(options.targetScore, 10) || 5));
      this.matchDuration = Math.max(30, Math.min(600, parseInt(options.matchDuration, 10) || 120)); // seconds
      this.playerName = options.playerName ? String(options.playerName).trim().slice(0, 24) : '';
      this.cpuName = options.cpuName ? String(options.cpuName).trim().slice(0, 24) : '';
      this.matchElapsed = 0;
      this.matchLog = [];
      this.timerInterval = null;
      this.isPaused = false;
      this.isGameOver = false;

      // Ball State
      this.ball = {
        x: 512,
        y: 384,
        vx: 0,
        vy: 0,
        radius: 12,
        speed: 6.5,
        trail: []
      };

      // Player 1 Paddle (Mouse-Driven)
      this.player = {
        x: 180,
        y: 384,
        prevX: 180,
        prevY: 384,
        angle: 0,
        targetAngle: 0,
        size: 38,
        color: '#38bdf8'
      };

      // CPU Paddle (AI-Driven)
      this.cpu = {
        x: 844,
        y: 384,
        vx: 0,
        vy: 0,
        angle: Math.PI,
        size: 38,
        speed: 4.8,
        reactionLag: 0.15,
        color: '#f87171'
      };

      this.particles = [];
      this.animFrameId = null;
      this.win = null;
      this.canvas = null;
      this.ctx = null;
      this.el = {};

      if (window.sys && window.sys.events) {
        this.localeUnsub = window.sys.events.on('locale:changed', () => this.updateLocale());
      }

      this.initWindow();
    }

    t(key, replacements = {}) {
      return this.app.t(key, replacements);
    }

    initWindow() {
      const appTitle = (window.sys && window.sys.appManager)
        ? window.sys.appManager.getAppTitle('foot')
        : this.t('games.foot.title');

      const defaultW = Math.min(880, Math.max(540, Math.round(window.innerWidth * 0.72)));
      const defaultH = Math.min(680, Math.max(420, Math.round(window.innerHeight * 0.78)));

      const bodyHtml = `
        <div class="foot-pong-app" id="footApp-${this.id}">
          <!-- Scoreboard Header -->
          <div class="foot-header">
            <div class="foot-scoreboard">
              <div class="foot-team player">
                <span id="playerNameLabel-${this.id}">${this.playerName || this.t('games.foot.player')}</span>
                <span class="foot-score-badge" id="playerScore-${this.id}">0</span>
              </div>
              <span style="font-weight:900;color:rgba(255,255,255,0.4);">:</span>
              <div class="foot-team cpu">
                <span class="foot-score-badge" id="cpuScore-${this.id}">0</span>
                <span id="cpuNameLabel-${this.id}">${this.cpuName || this.t('games.foot.cpu')}</span>
              </div>
            </div>

            <div class="foot-meta">
              <span class="foot-pill">⏱️ <span id="timerBadge-${this.id}">02:00</span></span>
              <span class="foot-pill" id="diffBadge-${this.id}">${this.getDiffLabel()}</span>
            </div>

            <div style="display:flex;align-items:center;gap:8px;">
              <button type="button" class="foot-btn" id="pauseBtn-${this.id}">${this.isPaused ? this.t('games.foot.resume') : this.t('games.foot.pause')}</button>
              <button type="button" class="foot-btn primary" id="resetBtn-${this.id}">${this.t('games.foot.new_match')}</button>
            </div>
          </div>

          <div class="foot-companion-banner" id="footCompanionBanner-${this.id}" style="display:none;padding:6px 14px;background:rgba(16,185,129,0.18);border-bottom:1px solid rgba(52,211,153,0.4);color:#ecfdf5;font-size:0.82rem;align-items:center;gap:8px;"></div>

          <!-- Arena Pitch Viewport -->
          <div class="foot-arena" id="footArena-${this.id}">
            <div class="foot-canvas-wrapper" id="canvasWrapper-${this.id}">
              <canvas class="foot-canvas" id="footCanvas-${this.id}" width="1024" height="768"></canvas>
              <div class="foot-goal-banner" id="goalBanner-${this.id}">⚽ BUUUT !!!</div>
            </div>

            <!-- Match Over Modal -->
            <div class="foot-modal" id="footModal-${this.id}" style="display:none;">
              <div class="foot-card">
                <div class="foot-card-title" id="modalTitle-${this.id}">${this.t('games.foot.match_over')}</div>
                <div class="foot-card-score" id="modalScore-${this.id}">0 - 0</div>
                <p id="modalMsg-${this.id}" style="color:#e2e8f0;margin-bottom:1.5rem;font-weight:600;"></p>
                <div style="display:flex;justify-content:center;gap:12px;">
                  <button type="button" class="foot-btn primary" id="modalReplayBtn-${this.id}">${this.t('games.foot.replay')}</button>
                </div>
              </div>
            </div>
          </div>
        </div>
      `;

      this.win = window.WindowManager.createWindow({
        id: this.winId,
        appId: 'foot',
        appName: appTitle,
        title: `${appTitle} (1v1)`,
        icon: '⚽',
        width: defaultW,
        height: defaultH,
        content: bodyHtml,
        onFocus: () => {
          this.updateMenuBar();
        },
        onLocaleChanged: () => {
          this.updateLocale();
        },
        onClose: () => {
          if (this.localeUnsub) this.localeUnsub();
          this.stopLoop();
          this.app.instances.delete(this.id);
        },
        onResize: () => {
          this.resizeCanvas();
        }
      });

      this.cacheDom();
      this.bindEvents();
      this.resizeCanvas();
      this.resetMatch();
      this.startLoop();
    }

    cacheDom() {
      this.el.app = document.getElementById(`footApp-${this.id}`);
      this.canvas = document.getElementById(`footCanvas-${this.id}`);
      this.ctx = this.canvas ? this.canvas.getContext('2d') : null;
      this.el.playerNameLabel = document.getElementById(`playerNameLabel-${this.id}`);
      this.el.cpuNameLabel = document.getElementById(`cpuNameLabel-${this.id}`);
      this.el.playerScore = document.getElementById(`playerScore-${this.id}`);
      this.el.cpuScore = document.getElementById(`cpuScore-${this.id}`);
      this.el.timerBadge = document.getElementById(`timerBadge-${this.id}`);
      this.el.diffBadge = document.getElementById(`diffBadge-${this.id}`);
      this.el.goalBanner = document.getElementById(`goalBanner-${this.id}`);
      this.el.companionBanner = document.getElementById(`footCompanionBanner-${this.id}`);
      this.el.modal = document.getElementById(`footModal-${this.id}`);
      this.el.modalTitle = document.getElementById(`modalTitle-${this.id}`);
      this.el.modalScore = document.getElementById(`modalScore-${this.id}`);
      this.el.modalMsg = document.getElementById(`modalMsg-${this.id}`);
      this.el.canvasWrapper = document.getElementById(`canvasWrapper-${this.id}`);
    }

    showCompanionBanner(message, tone = 'info') {
      const el = this.el.companionBanner || document.getElementById(`footCompanionBanner-${this.id}`);
      if (!el || !message) return;
      const styles = {
        hype: { bg: 'rgba(245,158,11,0.22)', border: 'rgba(251,191,36,0.5)', color: '#fef3c7', icon: '🎙️' },
        tactical: { bg: 'rgba(56,189,248,0.18)', border: 'rgba(56,189,248,0.45)', color: '#e0f2fe', icon: '📋' },
        warning: { bg: 'rgba(239,68,68,0.2)', border: 'rgba(248,113,113,0.45)', color: '#fecaca', icon: '⚠️' },
        info: { bg: 'rgba(16,185,129,0.18)', border: 'rgba(52,211,153,0.4)', color: '#ecfdf5', icon: '✨' }
      };
      const st = styles[tone] || styles.info;
      el.style.display = 'flex';
      el.style.background = st.bg;
      el.style.borderBottomColor = st.border;
      el.style.color = st.color;
      el.textContent = `${st.icon} ${String(message).trim()}`;
      if (this._bannerTimer) clearTimeout(this._bannerTimer);
      this._bannerTimer = setTimeout(() => {
        if (el) el.style.display = 'none';
      }, tone === 'warning' ? 9000 : 7500);
    }

    bindEvents() {
      const resetBtn = document.getElementById(`resetBtn-${this.id}`);
      const pauseBtn = document.getElementById(`pauseBtn-${this.id}`);
      const replayBtn = document.getElementById(`modalReplayBtn-${this.id}`);

      if (resetBtn) resetBtn.onclick = () => this.resetMatch();
      if (pauseBtn) pauseBtn.onclick = () => this.togglePause();
      if (replayBtn) replayBtn.onclick = () => { this.hideModal(); this.resetMatch(); };

      if (this.canvas) {
        this.canvas.addEventListener('mousemove', (e) => this.onMouseMove(e));
        this.canvas.addEventListener('touchmove', (e) => this.onTouchMove(e), { passive: false });
      }
    }

    updateMenuBar() {
      if (!window.MenuBarManager) return;
      window.MenuBarManager.registerAppMenu('foot', (container) => {
        container.innerHTML = `
          <div class="app-menu-left">
            <button type="button" class="app-menu-pill" id="menuFootNewBtn">${this.t('games.foot.new_match')}</button>
            <button type="button" class="app-menu-pill" id="menuFootPauseBtn">${this.isPaused ? this.t('games.foot.resume') : this.t('games.foot.pause')}</button>
            <select class="app-menu-pill" id="menuFootDiffSelect" style="background:rgba(255,255,255,0.1);color:#fff;border:none;border-radius:8px;padding:4px 8px;cursor:pointer;">
              <option value="easy" ${this.difficulty === 'easy' ? 'selected' : ''} style="background:#022c22;color:#fff;">${this.t('games.foot.diff_easy')}</option>
              <option value="normal" ${this.difficulty === 'normal' ? 'selected' : ''} style="background:#022c22;color:#fff;">${this.t('games.foot.diff_normal')}</option>
              <option value="pro" ${this.difficulty === 'pro' ? 'selected' : ''} style="background:#022c22;color:#fff;">${this.t('games.foot.diff_pro')}</option>
            </select>
          </div>
          <div class="app-menu-right">
            <button type="button" class="app-menu-pill" id="menuFootFsBtn">${this.t('games.foot.fullscreen')}</button>
          </div>
        `;

        const newBtn = container.querySelector('#menuFootNewBtn');
        const pauseBtn = container.querySelector('#menuFootPauseBtn');
        const diffSelect = container.querySelector('#menuFootDiffSelect');
        const fsBtn = container.querySelector('#menuFootFsBtn');

        if (newBtn) newBtn.onclick = () => this.resetMatch();
        if (pauseBtn) pauseBtn.onclick = () => this.togglePause();
        if (diffSelect) diffSelect.onchange = (e) => this.setDifficulty(e.target.value);
        if (fsBtn) fsBtn.onclick = () => { if (window.WindowManager) window.WindowManager.toggleMaximize(this.winId); };
      });
      window.MenuBarManager.setActiveApp('foot');
    }

    getDiffLabel() {
      if (this.difficulty === 'easy') return this.t('games.foot.diff_easy');
      if (this.difficulty === 'pro') return this.t('games.foot.diff_pro');
      return this.t('games.foot.diff_normal');
    }

    setDifficulty(diff) {
      this.difficulty = diff;
      if (diff === 'easy') {
        this.cpu.speed = 3.6;
        this.cpu.reactionLag = 0.22;
      } else if (diff === 'pro') {
        this.cpu.speed = 6.2;
        this.cpu.reactionLag = 0.08;
      } else {
        this.cpu.speed = 4.8;
        this.cpu.reactionLag = 0.15;
      }
      if (this.el.diffBadge) this.el.diffBadge.textContent = this.getDiffLabel();
    }

    resizeCanvas() {
      const arena = document.getElementById(`footArena-${this.id}`);
      if (!arena || !this.el.canvasWrapper) return;

      const availW = arena.clientWidth - 24;
      const availH = arena.clientHeight - 24;

      const aspect = this.V_WIDTH / this.V_HEIGHT; // 4:3
      let w = availW;
      let h = Math.round(w / aspect);

      if (h > availH) {
        h = availH;
        w = Math.round(h * aspect);
      }

      this.el.canvasWrapper.style.width = `${w}px`;
      this.el.canvasWrapper.style.height = `${h}px`;
    }

    onMouseMove(e) {
      if (this.isPaused || this.isGameOver) return;
      const rect = this.canvas.getBoundingClientRect();
      const scaleX = this.V_WIDTH / rect.width;
      const scaleY = this.V_HEIGHT / rect.height;

      const rawX = (e.clientX - rect.left) * scaleX;
      const rawY = (e.clientY - rect.top) * scaleY;

      // Constrain player to left half of pitch
      const targetX = Math.max(40, Math.min(this.V_WIDTH * 0.48, rawX));
      const targetY = Math.max(40, Math.min(this.V_HEIGHT - 40, rawY));

      const dx = targetX - this.player.x;
      const dy = targetY - this.player.y;

      // Dynamic angle calculation based on motion vector
      if (Math.hypot(dx, dy) > 2) {
        this.player.targetAngle = Math.atan2(dy, dx);
      }

      this.player.prevX = this.player.x;
      this.player.prevY = this.player.y;
      this.player.x = targetX;
      this.player.y = targetY;
    }

    onTouchMove(e) {
      if (e.touches && e.touches[0]) {
        e.preventDefault();
        this.onMouseMove(e.touches[0]);
      }
    }

    togglePause() {
      this.isPaused = !this.isPaused;
      const pauseBtn = document.getElementById(`pauseBtn-${this.id}`);
      if (pauseBtn) pauseBtn.textContent = this.isPaused ? this.t('games.foot.resume') : this.t('games.foot.pause');
      this.updateMenuBar();
    }

    resetMatch() {
      this.playerScore = 0;
      this.cpuScore = 0;
      this.matchElapsed = 0;
      this.matchLog = [];
      this.isGameOver = false;
      this.isPaused = false;
      this.hideModal();
      this.setDifficulty(this.difficulty);
      this.updateScoreUI();
      if (this.el.timerBadge) {
        const m = Math.floor(this.matchDuration / 60).toString().padStart(2, '0');
        const s = (this.matchDuration % 60).toString().padStart(2, '0');
        this.el.timerBadge.textContent = `${m}:${s}`;
      }
      this.resetBall(1); // 1 = toward player, -1 = toward CPU
      this.startTimer();
      this.sound.playWhistle();
    }

    resetBall(direction = 1) {
      this.ball.x = this.V_WIDTH / 2;
      this.ball.y = this.V_HEIGHT / 2;
      const angle = (Math.random() * 0.8 - 0.4) + (direction === 1 ? 0 : Math.PI);
      const speed = 6.0;
      this.ball.vx = Math.cos(angle) * speed;
      this.ball.vy = Math.sin(angle) * speed;
      this.ball.trail = [];
    }

    startTimer() {
      clearInterval(this.timerInterval);
      this.timerInterval = setInterval(() => {
        if (this.isPaused || this.isGameOver) return;
        this.matchElapsed++;
        const remaining = Math.max(0, this.matchDuration - this.matchElapsed);
        if (this.el.timerBadge) {
          const m = Math.floor(remaining / 60).toString().padStart(2, '0');
          const s = (remaining % 60).toString().padStart(2, '0');
          this.el.timerBadge.textContent = `${m}:${s}`;
        }
        if (remaining <= 0) {
          this.endMatch();
        }
      }, 1000);
    }

    updateScoreUI() {
      if (this.el.playerScore) this.el.playerScore.textContent = this.playerScore;
      if (this.el.cpuScore) this.el.cpuScore.textContent = this.cpuScore;
    }

    handleGoal(scoringTeam) {
      this.sound.playGoal();
      if (scoringTeam === 'player') {
        this.playerScore++;
      } else {
        this.cpuScore++;
      }
      this.matchLog.push({
        type: 'goal',
        team: scoringTeam,
        elapsed_seconds: this.matchElapsed,
        score: `${this.playerScore}-${this.cpuScore}`
      });
      if (this.matchLog.length > 30) this.matchLog.shift();
      this.updateScoreUI();

      // Show goal banner
      if (this.el.goalBanner) {
        this.el.goalBanner.textContent = scoringTeam === 'player' ? this.t('games.foot.goal_player') : this.t('games.foot.goal_cpu');
        this.el.goalBanner.classList.add('active');
        setTimeout(() => {
          if (this.el.goalBanner) this.el.goalBanner.classList.remove('active');
        }, 1500);
      }

      if (this.playerScore >= this.targetScore || this.cpuScore >= this.targetScore) {
        this.endMatch();
      } else {
        setTimeout(() => {
          this.resetBall(scoringTeam === 'player' ? -1 : 1);
        }, 1600);
      }
    }

    endMatch() {
      this.isGameOver = true;
      clearInterval(this.timerInterval);

      if (this.el.modal) {
        const isWin = this.playerScore > this.cpuScore;
        const isDraw = this.playerScore === this.cpuScore;

        if (this.el.modalTitle) {
          this.el.modalTitle.textContent = isWin ? this.t('games.foot.win_title') : (isDraw ? this.t('games.foot.draw_title') : this.t('games.foot.lose_title'));
          this.el.modalTitle.style.color = isWin ? '#fbbf24' : (isDraw ? '#38bdf8' : '#f87171');
        }
        if (this.el.modalScore) this.el.modalScore.textContent = `${this.playerScore} - ${this.cpuScore}`;
        if (this.el.modalMsg) {
          this.el.modalMsg.textContent = isWin
            ? this.t('games.foot.win_msg', { diff: this.getDiffLabel() })
            : (isDraw ? this.t('games.foot.draw_msg') : this.t('games.foot.lose_msg'));
        }
        this.el.modal.style.display = 'flex';
      }
    }

    hideModal() {
      if (this.el.modal) this.el.modal.style.display = 'none';
    }

    startLoop() {
      const loop = () => {
        this.update();
        this.draw();
        this.animFrameId = requestAnimationFrame(loop);
      };
      this.animFrameId = requestAnimationFrame(loop);
    }

    stopLoop() {
      if (this.animFrameId) {
        cancelAnimationFrame(this.animFrameId);
        this.animFrameId = null;
      }
      clearInterval(this.timerInterval);
    }

    update() {
      if (this.isPaused || this.isGameOver) return;

      // Smooth player angle rotation towards target angle
      let angleDiff = this.player.targetAngle - this.player.angle;
      while (angleDiff > Math.PI) angleDiff -= Math.PI * 2;
      while (angleDiff < -Math.PI) angleDiff += Math.PI * 2;
      this.player.angle += angleDiff * 0.2;

      // CPU AI Logic
      const targetCpuY = this.ball.y;
      const cpuDy = targetCpuY - this.cpu.y;
      this.cpu.y += Math.sign(cpuDy) * Math.min(Math.abs(cpuDy), this.cpu.speed);
      this.cpu.y = Math.max(40, Math.min(this.V_HEIGHT - 40, this.cpu.y));

      // CPU angle orienting towards player goal
      const cpuTargetAngle = Math.atan2(this.V_HEIGHT / 2 - this.cpu.y, -300);
      this.cpu.angle += (cpuTargetAngle - this.cpu.angle) * 0.1;

      // Ball Physics
      this.ball.x += this.ball.vx;
      this.ball.y += this.ball.vy;

      // Ball Trail
      this.ball.trail.push({ x: this.ball.x, y: this.ball.y, alpha: 1.0 });
      if (this.ball.trail.length > 8) this.ball.trail.shift();

      // Top / Bottom Wall Bounces
      if (this.ball.y - this.ball.radius <= 0) {
        this.ball.y = this.ball.radius;
        this.ball.vy = Math.abs(this.ball.vy);
        this.sound.playBounce();
      } else if (this.ball.y + this.ball.radius >= this.V_HEIGHT) {
        this.ball.y = this.V_HEIGHT - this.ball.radius;
        this.ball.vy = -Math.abs(this.ball.vy);
        this.sound.playBounce();
      }

      // Left Wall / Goal check
      if (this.ball.x - this.ball.radius <= 0) {
        if (this.ball.y >= this.GOAL_TOP && this.ball.y <= this.GOAL_BOTTOM) {
          // Goal for CPU!
          this.handleGoal('cpu');
          this.ball.vx = 0;
          this.ball.vy = 0;
        } else {
          this.ball.x = this.ball.radius;
          this.ball.vx = Math.abs(this.ball.vx);
          this.sound.playBounce();
        }
      }

      // Right Wall / Goal check
      if (this.ball.x + this.ball.radius >= this.V_WIDTH) {
        if (this.ball.y >= this.GOAL_TOP && this.ball.y <= this.GOAL_BOTTOM) {
          // Goal for Player!
          this.handleGoal('player');
          this.ball.vx = 0;
          this.ball.vy = 0;
        } else {
          this.ball.x = this.V_WIDTH - this.ball.radius;
          this.ball.vx = -Math.abs(this.ball.vx);
          this.sound.playBounce();
        }
      }

      // Player Collision (Paddle with dynamic deflection angle)
      this.checkPaddleCollision(this.player, true);

      // CPU Collision
      this.checkPaddleCollision(this.cpu, false);

      // Update Particles
      this.particles.forEach((p, idx) => {
        p.x += p.vx;
        p.y += p.vy;
        p.alpha -= 0.03;
        if (p.alpha <= 0) this.particles.splice(idx, 1);
      });
    }

    checkPaddleCollision(paddle, isPlayer) {
      const dist = Math.hypot(this.ball.x - paddle.x, this.ball.y - paddle.y);
      if (dist < paddle.size + this.ball.radius) {
        // Impact vector
        const impactAngle = Math.atan2(this.ball.y - paddle.y, this.ball.x - paddle.x);
        const normalAngle = paddle.angle + (isPlayer ? 0 : Math.PI);
        const deflection = (impactAngle + normalAngle) / 2;

        const currentSpeed = Math.min(14, Math.hypot(this.ball.vx, this.ball.vy) * 1.05 + 0.3);
        this.ball.vx = Math.cos(deflection) * currentSpeed;
        this.ball.vy = Math.sin(deflection) * currentSpeed;

        // Ensure horizontal velocity keeps ball advancing
        if (isPlayer && this.ball.vx < 2) this.ball.vx = 2.5;
        if (!isPlayer && this.ball.vx > -2) this.ball.vx = -2.5;

        this.sound.playKick(currentSpeed / 8);

        // Spawn hit sparks
        for (let i = 0; i < 8; i++) {
          this.particles.push({
            x: this.ball.x,
            y: this.ball.y,
            vx: (Math.random() * 4 - 2),
            vy: (Math.random() * 4 - 2),
            color: paddle.color,
            alpha: 1.0
          });
        }
      }
    }

    draw() {
      if (!this.ctx) return;
      const ctx = this.ctx;
      ctx.clearRect(0, 0, this.V_WIDTH, this.V_HEIGHT);

      // 1. Draw Football Pitch
      this.drawPitch(ctx);

      // 2. Draw Ball Trail
      this.ball.trail.forEach((t, i) => {
        ctx.save();
        ctx.fillStyle = `rgba(255, 255, 255, ${(i / this.ball.trail.length) * 0.35})`;
        ctx.beginPath();
        ctx.arc(t.x, t.y, this.ball.radius * (0.5 + 0.5 * (i / this.ball.trail.length)), 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
      });

      // 3. Draw Ball
      ctx.save();
      ctx.fillStyle = '#ffffff';
      ctx.shadowColor = 'rgba(255,255,255,0.6)';
      ctx.shadowBlur = 10;
      ctx.beginPath();
      ctx.arc(this.ball.x, this.ball.y, this.ball.radius, 0, Math.PI * 2);
      ctx.fill();

      // Ball pentagon pattern
      ctx.fillStyle = '#0f172a';
      ctx.beginPath();
      ctx.arc(this.ball.x, this.ball.y, this.ball.radius * 0.4, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();

      // 4. Draw Paddles
      this.drawPaddle(ctx, this.player, true);
      this.drawPaddle(ctx, this.cpu, false);

      // 5. Draw Particles
      this.particles.forEach(p => {
        ctx.save();
        ctx.globalAlpha = p.alpha;
        ctx.fillStyle = p.color;
        ctx.beginPath();
        ctx.arc(p.x, p.y, 3, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
      });
    }

    drawPitch(ctx) {
      // Grass Stripes
      const stripes = 8;
      const stripeW = this.V_WIDTH / stripes;
      for (let i = 0; i < stripes; i++) {
        ctx.fillStyle = i % 2 === 0 ? '#15803d' : '#166534';
        ctx.fillRect(i * stripeW, 0, stripeW, this.V_HEIGHT);
      }

      ctx.save();
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.4)';
      ctx.lineWidth = 4;

      // Outer Pitch Border
      ctx.strokeRect(20, 20, this.V_WIDTH - 40, this.V_HEIGHT - 40);

      // Halfway Line & Center Circle
      ctx.beginPath();
      ctx.moveTo(this.V_WIDTH / 2, 20);
      ctx.lineTo(this.V_WIDTH / 2, this.V_HEIGHT - 20);
      ctx.stroke();

      ctx.beginPath();
      ctx.arc(this.V_WIDTH / 2, this.V_HEIGHT / 2, 80, 0, Math.PI * 2);
      ctx.stroke();

      ctx.fillStyle = '#ffffff';
      ctx.beginPath();
      ctx.arc(this.V_WIDTH / 2, this.V_HEIGHT / 2, 5, 0, Math.PI * 2);
      ctx.fill();

      // Left Penalty Box & Goal
      ctx.strokeRect(20, 184, 160, 400);
      ctx.strokeRect(20, 260, 60, 248);
      ctx.fillStyle = 'rgba(56, 189, 248, 0.15)';
      ctx.fillRect(0, this.GOAL_TOP, 20, this.GOAL_BOTTOM - this.GOAL_TOP);

      // Right Penalty Box & Goal
      ctx.strokeRect(this.V_WIDTH - 180, 184, 160, 400);
      ctx.strokeRect(this.V_WIDTH - 80, 260, 60, 248);
      ctx.fillStyle = 'rgba(248, 113, 113, 0.15)';
      ctx.fillRect(this.V_WIDTH - 20, this.GOAL_TOP, 20, this.GOAL_BOTTOM - this.GOAL_TOP);

      ctx.restore();
    }

    drawPaddle(ctx, paddle, isPlayer) {
      ctx.save();
      ctx.translate(paddle.x, paddle.y);
      ctx.rotate(paddle.angle);

      // Butterfly / Bowtie Soccer Paddle with Glow
      ctx.shadowColor = paddle.color;
      ctx.shadowBlur = 12;

      // Base triangle 1
      ctx.fillStyle = paddle.color;
      ctx.beginPath();
      ctx.moveTo(paddle.size, paddle.size * 0.7);
      ctx.lineTo(paddle.size, -paddle.size * 0.7);
      ctx.lineTo(0, 0);
      ctx.closePath();
      ctx.fill();

      // Base triangle 2 (counter-wing)
      ctx.fillStyle = isPlayer ? '#0284c7' : '#dc2626';
      ctx.beginPath();
      ctx.moveTo(-paddle.size * 0.6, paddle.size * 0.5);
      ctx.lineTo(-paddle.size * 0.6, -paddle.size * 0.5);
      ctx.lineTo(0, 0);
      ctx.closePath();
      ctx.fill();

      // Center pivot ring
      ctx.fillStyle = '#ffffff';
      ctx.beginPath();
      ctx.arc(0, 0, 5, 0, Math.PI * 2);
      ctx.fill();

      ctx.restore();
    }
    updateLocale() {
      const appTitle = (window.sys && window.sys.appManager)
        ? window.sys.appManager.getAppTitle('foot')
        : this.t('games.foot.title');

      if (window.WindowManager) {
        window.WindowManager.setTitle(this.winId, `${appTitle} (1v1)`);
      }

      const playerTeam = this.el.playerNameLabel || (this.el.app ? this.el.app.querySelector('.foot-team.player span:first-child') : null);
      const cpuTeam = this.el.cpuNameLabel || (this.el.app ? this.el.app.querySelector('.foot-team.cpu span:last-child') : null);
      const pauseBtn = document.getElementById(`pauseBtn-${this.id}`);
      const resetBtn = document.getElementById(`resetBtn-${this.id}`);
      const replayBtn = document.getElementById(`modalReplayBtn-${this.id}`);

      if (playerTeam && !this.playerName) playerTeam.textContent = this.t('games.foot.player');
      if (cpuTeam && !this.cpuName) cpuTeam.textContent = this.t('games.foot.cpu');
      if (this.el.diffBadge) this.el.diffBadge.textContent = this.getDiffLabel();
      if (pauseBtn) pauseBtn.textContent = this.isPaused ? this.t('games.foot.resume') : this.t('games.foot.pause');
      if (resetBtn) resetBtn.textContent = this.t('games.foot.new_match');
      if (replayBtn) replayBtn.textContent = this.t('games.foot.replay');

      if (this.isGameOver) {
        this.endMatch();
      }

      this.updateMenuBar();
    }

    getAgentSnapshot() {
      const remaining = Math.max(0, this.matchDuration - this.matchElapsed);
      let winner = null;
      if (this.isGameOver) {
        winner = this.playerScore > this.cpuScore ? 'player' : (this.cpuScore > this.playerScore ? 'cpu' : 'draw');
      }
      return {
        app_id: 'foot',
        window_id: this.winId,
        role: 'coach_commentator',
        realtime_note: '60 FPS real-time arcade match controlled by the player and local CPU AI. Act as Coach, Commentator, or Match Organizer (no real-time paddle steering).',
        player_name: this.playerName || this.t('games.foot.player'),
        cpu_name: this.cpuName || this.t('games.foot.cpu'),
        score: {
          player: this.playerScore,
          cpu: this.cpuScore
        },
        target_score: this.targetScore,
        difficulty: this.difficulty,
        elapsed_seconds: this.matchElapsed,
        remaining_seconds: remaining,
        match_duration: this.matchDuration,
        is_paused: !!this.isPaused,
        is_game_over: !!this.isGameOver,
        winner,
        recent_events: this.matchLog.slice(-10)
      };
    }
  }

  const WebOSGameApp = (window.sys && window.sys.GameApp) || window.WebOSGameApp || Object;

  class WebOSFootApp extends WebOSGameApp {
    constructor() {
      super({
        id: 'foot',
        title: 'apps.foot.title',
        icon: '⚽'
      });
      this.instances = new Map();
      this.instanceCounter = 0;
    }

    open(options = {}) {
      this.instanceCounter++;
      const id = this.instanceCounter;
      const instance = new FootGameInstance(this, id, options);
      this.instances.set(id, instance);
      return instance;
    }

    onLocaleChanged() {
      this.instances.forEach(inst => inst.updateLocale());
    }

    // =========================================================================
    // UNIVERSAL AI AGENT CONTRACT (Phase I — Lot 0.C : Coach & Commentateur)
    // =========================================================================

    isWindowOpen() {
      return this.instances.size > 0;
    }

    _resolveAgentInstance(windowId = null) {
      if (windowId !== null && windowId !== undefined && windowId !== '') {
        for (const inst of this.instances.values()) {
          if (inst.winId === windowId || String(inst.id) === String(windowId)) return inst;
        }
      }
      if (window.WindowManager && window.WindowManager.activeWindowId) {
        for (const inst of this.instances.values()) {
          if (inst.winId === window.WindowManager.activeWindowId) return inst;
        }
      }
      let last = null;
      for (const inst of this.instances.values()) last = inst;
      return last;
    }

    getAgentContext() {
      const winId = arguments.length > 0 ? arguments[0] : null;
      const inst = this._resolveAgentInstance(winId);
      if (!inst) return null;
      return inst.getAgentSnapshot();
    }

    getAgentTools() {
      return [
        {
          name: 'get_state',
          description: 'Reads the live Foot Pong scoreboard, timer, difficulty, status, and recent goal timeline.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              window_id: { type: 'string', description: 'Optional target Foot window_id' }
            }
          }
        },
        {
          name: 'configure_match',
          description: 'Configures match rules (difficulty easy/normal/pro, target_score 1..20, match_duration 30..600s, custom team names) and optionally restarts the match.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              difficulty: { type: 'string', enum: ['easy', 'normal', 'pro'], description: 'CPU AI difficulty' },
              target_score: { type: 'integer', description: 'Goals needed to win (1..20)' },
              match_duration: { type: 'integer', description: 'Match duration in seconds (30..600)' },
              player_name: { type: 'string', description: 'Custom display name for player team (max 24 chars)' },
              cpu_name: { type: 'string', description: 'Custom display name for CPU team (max 24 chars)' },
              restart: { type: 'boolean', description: 'Restart match immediately with the new settings (default false)' },
              window_id: { type: 'string', description: 'Optional target Foot window_id' },
              commentary: { type: 'string', description: 'Optional coach/commentator message shown in the window banner' }
            }
          }
        },
        {
          name: 'control',
          description: 'Controls match lifecycle (pause, resume, toggle_pause, new_match). Never micro-steers the real-time 60 FPS paddle.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            required: ['action'],
            properties: {
              action: { type: 'string', enum: ['pause', 'resume', 'toggle_pause', 'new_match'], description: 'Match lifecycle action' },
              window_id: { type: 'string', description: 'Optional target Foot window_id' },
              commentary: { type: 'string', description: 'Optional live commentary shown in the window banner' }
            }
          }
        },
        {
          name: 'post_commentary',
          description: 'Displays a live sports commentator line or tactical coaching tip inside the Foot window banner without interrupting gameplay.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            required: ['message'],
            properties: {
              message: { type: 'string', description: 'Short live commentary or tactical tip (max 160 chars)' },
              tone: { type: 'string', enum: ['hype', 'tactical', 'warning', 'info'], description: 'Banner visual tone (default "hype")' },
              window_id: { type: 'string', description: 'Optional target Foot window_id' }
            }
          }
        }
      ];
    }

    async executeAgentTool(toolName, args = {}) {
      const inst = this._resolveAgentInstance(args.window_id || null);
      if (!inst) {
        return { success: false, rejected: true, error: 'No Foot Pong window is currently open.' };
      }

      if (toolName === 'get_state') {
        return Object.assign({ success: true }, inst.getAgentSnapshot());
      }

      if (toolName === 'configure_match') {
        if (args.difficulty !== undefined) {
          const d = String(args.difficulty).toLowerCase().trim();
          if (!['easy', 'normal', 'pro'].includes(d)) {
            return { success: false, rejected: true, error: `Invalid difficulty '${args.difficulty}'.`, valid_values: ['easy', 'normal', 'pro'] };
          }
          inst.setDifficulty(d);
        }
        if (args.target_score !== undefined) {
          const ts = parseInt(args.target_score, 10);
          if (!Number.isInteger(ts) || ts < 1 || ts > 20) {
            return { success: false, rejected: true, error: 'target_score must be an integer between 1 and 20.' };
          }
          inst.targetScore = ts;
        }
        if (args.match_duration !== undefined) {
          const md = parseInt(args.match_duration, 10);
          if (!Number.isInteger(md) || md < 30 || md > 600) {
            return { success: false, rejected: true, error: 'match_duration must be an integer between 30 and 600 seconds.' };
          }
          inst.matchDuration = md;
          if (inst.el.timerBadge && inst.matchElapsed === 0) {
            const m = Math.floor(md / 60).toString().padStart(2, '0');
            const s = (md % 60).toString().padStart(2, '0');
            inst.el.timerBadge.textContent = `${m}:${s}`;
          }
        }
        if (args.player_name !== undefined) {
          inst.playerName = String(args.player_name || '').trim().slice(0, 24);
          if (inst.el.playerNameLabel) inst.el.playerNameLabel.textContent = inst.playerName || inst.t('games.foot.player');
        }
        if (args.cpu_name !== undefined) {
          inst.cpuName = String(args.cpu_name || '').trim().slice(0, 24);
          if (inst.el.cpuNameLabel) inst.el.cpuNameLabel.textContent = inst.cpuName || inst.t('games.foot.cpu');
        }
        if (args.restart === true) {
          inst.resetMatch();
        } else {
          inst.updateMenuBar();
        }
        if (args.commentary) {
          inst.showCompanionBanner(args.commentary, 'tactical');
        }
        return Object.assign({ success: true }, inst.getAgentSnapshot());
      }

      if (toolName === 'control') {
        const act = String(args.action || '').toLowerCase().trim();
        if (act === 'pause') {
          if (!inst.isPaused) inst.togglePause();
        } else if (act === 'resume') {
          if (inst.isPaused) inst.togglePause();
        } else if (act === 'toggle_pause') {
          inst.togglePause();
        } else if (act === 'new_match') {
          inst.resetMatch();
        } else {
          return {
            success: false,
            rejected: true,
            error: `Invalid control action '${args.action}'.`,
            valid_actions: ['pause', 'resume', 'toggle_pause', 'new_match']
          };
        }
        if (args.commentary) {
          inst.showCompanionBanner(args.commentary, 'info');
        }
        return Object.assign({ success: true, action: act }, inst.getAgentSnapshot());
      }

      if (toolName === 'post_commentary') {
        const msg = String(args.message || '').trim().slice(0, 160);
        if (!msg) {
          return { success: false, rejected: true, error: 'message is required and must be non-empty.' };
        }
        const tone = ['hype', 'tactical', 'warning', 'info'].includes(args.tone) ? args.tone : 'hype';
        inst.showCompanionBanner(msg, tone);
        return {
          success: true,
          window_id: inst.winId,
          message: msg,
          tone
        };
      }

      return { success: false, rejected: true, error: `Unknown foot tool: ${toolName}` };
    }
  }

  // Instantiate and mount WebOS Foot Pong App
  const footApp = new WebOSFootApp();
  window.FootApp = footApp;
  window.footApp = footApp;

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('foot', footApp);
  }

})(window);
