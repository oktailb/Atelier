/**
 * Atelier by GallusTech - Pipe Connect & Netwalk Game
 * Modern WebOS multi-instance puzzle app with procedural spanning-tree generation,
 * wrap-around circular map (torus) mode, real-time energy flow propagation, hint solver, and sound FX.
 */
(function(window) {
  'use strict';

  class PipeSoundEngine {
    get audio() { return (window.sys && window.sys.audio) || null; }
    playRotate() { if (this.audio) this.audio.playRotate(); }
    playFlow() { if (this.audio) this.audio.playFlow(); }
    playVictory() { if (this.audio) this.audio.playVictory(); }
  }

  class PipeInstance {
    constructor(app, id, options = {}) {
      this.app = app;
      this.id = id;
      this.winId = `pipe-${id}`;
      this.options = options;

      this.sound = new PipeSoundEngine();
      this.gridSize = parseInt(options.gridSize, 10) || 5; // 4 to 8
      this.isWrapAround = (options.wrap === true || options.isWrapAround === true); // Torus mode
      
      this.grid = []; // 2D array of cells: { r, c, baseMask: [U,R,D,L], currentAngle: 0, targetAngle: 0, connected: false }
      this.source = { r: 0, c: 0 };
      this.movesCount = 0;
      this.startTime = null;
      this.elapsedSeconds = 0;
      this.timerInterval = null;
      this.isWon = false;
      this.autoSolving = false;

      this.win = null;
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
        ? window.sys.appManager.getAppTitle('pipe')
        : this.t('games.pipe.title');

      const defaultW = Math.min(760, Math.max(500, Math.round(window.innerWidth * 0.65)));
      const defaultH = Math.min(820, Math.max(540, Math.round(window.innerHeight * 0.85)));

      const bodyHtml = `
        <div class="pipe-app" id="pipeApp-${this.id}">
          <!-- Header Bar -->
          <div class="pipe-header">
            <div class="pipe-stats">
              <span class="pipe-stat-pill connected" id="connectedPill-${this.id}">
                ${this.t('games.pipe.connected_count', { count: 0, total: this.gridSize * this.gridSize })}
              </span>
              <span class="pipe-stat-pill ${this.isWrapAround ? 'wrap-mode' : ''}" id="wrapModePill-${this.id}">
                ${this.isWrapAround ? this.t('games.pipe.wrap_on') : this.t('games.pipe.wrap_off')}
              </span>
              <span class="pipe-stat-pill" id="timerPill-${this.id}">
                ⏱️ <span id="timerVal-${this.id}">00:00</span>
              </span>
              <span class="pipe-stat-pill" id="movesPill-${this.id}">
                ${this.t('games.pipe.rotations', { count: 0 })}
              </span>
            </div>

            <div class="pipe-controls">
              <button type="button" class="pipe-btn" id="hintBtn-${this.id}" title="${this.t('games.pipe.hint')}">
                ${this.t('games.pipe.hint')}
              </button>
              <button type="button" class="pipe-btn accent" id="solveBtn-${this.id}" title="${this.t('games.pipe.solver')}">
                ${this.t('games.pipe.solver')}
              </button>
              <button type="button" class="pipe-btn primary" id="resetBtn-${this.id}" title="${this.t('games.pipe.new_puzzle')}">
                ${this.t('games.pipe.new_puzzle')}
              </button>
            </div>
          </div>

          <div class="pipe-companion-banner" id="pipeCompanionBanner-${this.id}" style="display:none;padding:6px 14px;background:rgba(99,102,241,0.18);border-bottom:1px solid rgba(129,140,248,0.4);color:#e0e7ff;font-size:0.82rem;align-items:center;justify-content:space-between;gap:8px;"></div>

          <!-- Arena -->
          <div class="pipe-arena" id="pipeArena-${this.id}">
            <div class="pipe-grid-wrapper ${this.isWrapAround ? 'circular-wrap' : ''}" id="gridWrapper-${this.id}">
              ${this.isWrapAround ? `
                <div class="wrap-indicator-top">${this.t('games.pipe.wrap_north')}</div>
                <div class="wrap-indicator-bottom">${this.t('games.pipe.wrap_south')}</div>
                <div class="wrap-indicator-left">${this.t('games.pipe.wrap_west')}</div>
                <div class="wrap-indicator-right">${this.t('games.pipe.wrap_east')}</div>
              ` : ''}
              <div class="pipe-grid" id="pipeGrid-${this.id}"></div>
            </div>

            <!-- Victory Modal -->
            <div class="pipe-modal" id="victoryModal-${this.id}" style="display:none;">
              <div class="pipe-card">
                <div style="font-size:3.5rem;margin-bottom:0.5rem;">⚡</div>
                <div class="pipe-card-title">${this.t('games.pipe.victory_title')}</div>
                <p id="winMsg-${this.id}" style="color:#e2e8f0;margin-bottom:1.5rem;font-weight:600;"></p>
                <div style="display:flex;gap:12px;justify-content:center;">
                  <button type="button" class="pipe-btn primary" id="winPlayAgainBtn-${this.id}">
                    ${this.t('games.pipe.play_again')}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      `;

      this.win = window.WindowManager.createWindow({
        id: this.winId,
        appId: 'pipe',
        appName: appTitle,
        title: `${appTitle} (${this.gridSize}x${this.gridSize}${this.isWrapAround ? ' - ' + this.t('games.pipe.wrap_on') : ''})`,
        icon: '🔧',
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
          this.stopTimer();
          this.app.instances.delete(this.id);
        },
        onResize: () => {
          this.resizeGrid();
        }
      });

      this.cacheDom();
      this.bindEvents();
      this.generatePuzzle();
    }

    cacheDom() {
      this.el.app = document.getElementById(`pipeApp-${this.id}`);
      this.el.grid = document.getElementById(`pipeGrid-${this.id}`);
      this.el.gridWrapper = document.getElementById(`gridWrapper-${this.id}`);
      this.el.connectedPill = document.getElementById(`connectedPill-${this.id}`);
      this.el.movesPill = document.getElementById(`movesPill-${this.id}`);
      this.el.timerVal = document.getElementById(`timerVal-${this.id}`);
      this.el.wrapModePill = document.getElementById(`wrapModePill-${this.id}`);
      this.el.victoryModal = document.getElementById(`victoryModal-${this.id}`);
      this.el.winMsg = document.getElementById(`winMsg-${this.id}`);
      this.el.companionBanner = document.getElementById(`pipeCompanionBanner-${this.id}`);
    }

    showCompanionBanner(message, isError = false) {
      const el = this.el.companionBanner || document.getElementById(`pipeCompanionBanner-${this.id}`);
      if (!el || !message) return;
      el.style.display = 'flex';
      el.style.background = isError ? 'rgba(239,68,68,0.2)' : 'rgba(99,102,241,0.18)';
      el.style.borderBottomColor = isError ? 'rgba(248,113,113,0.45)' : 'rgba(129,140,248,0.4)';
      el.style.color = isError ? '#fecaca' : '#e0e7ff';
      el.textContent = `${isError ? '⚠️' : '✨'} ${String(message).trim()}`;
      if (this._bannerTimer) clearTimeout(this._bannerTimer);
      this._bannerTimer = setTimeout(() => {
        if (el) el.style.display = 'none';
      }, isError ? 9000 : 7000);
    }

    bindEvents() {
      const resetBtn = document.getElementById(`resetBtn-${this.id}`);
      const hintBtn = document.getElementById(`hintBtn-${this.id}`);
      const solveBtn = document.getElementById(`solveBtn-${this.id}`);
      const winPlayAgainBtn = document.getElementById(`winPlayAgainBtn-${this.id}`);

      if (resetBtn) resetBtn.onclick = () => this.generatePuzzle();
      if (hintBtn) hintBtn.onclick = () => this.showHint();
      if (solveBtn) solveBtn.onclick = () => this.autoSolve();
      if (winPlayAgainBtn) winPlayAgainBtn.onclick = () => { this.hideVictory(); this.generatePuzzle(); };
    }

    updateMenuBar() {
      if (!window.MenuBarManager) return;
      window.MenuBarManager.registerAppMenu('pipe', (container) => {
        container.innerHTML = `
          <div class="app-menu-left">
            <button type="button" class="app-menu-pill" id="menuPipeNewBtn">${this.t('games.pipe.new_puzzle')}</button>
            <button type="button" class="app-menu-pill" id="menuPipeHintBtn">${this.t('games.pipe.hint')}</button>
            <button type="button" class="app-menu-pill" id="menuPipeSolveBtn">${this.t('games.pipe.solver')}</button>
            <button type="button" class="app-menu-pill ${this.isWrapAround ? 'active' : ''}" id="menuPipeWrapBtn">
              ${this.isWrapAround ? this.t('games.pipe.wrap_btn_on') : this.t('games.pipe.wrap_btn_off')}
            </button>
            <select class="app-menu-pill" id="menuPipeSizeSelect" style="background:rgba(255,255,255,0.1);color:#fff;border:none;border-radius:8px;padding:4px 8px;cursor:pointer;">
              ${[4,5,6,7,8].map(n => `<option value="${n}" ${n === this.gridSize ? 'selected' : ''} style="background:#0f172a;color:#fff;">${this.t('games.pipe.size_select', { size: n })}</option>`).join('')}
            </select>
          </div>
          <div class="app-menu-right">
            <button type="button" class="app-menu-pill" id="menuPipeFsBtn">${this.t('games.pipe.fullscreen')}</button>
          </div>
        `;

        const newBtn = container.querySelector('#menuPipeNewBtn');
        const hintBtn = container.querySelector('#menuPipeHintBtn');
        const solveBtn = container.querySelector('#menuPipeSolveBtn');
        const wrapBtn = container.querySelector('#menuPipeWrapBtn');
        const sizeSelect = container.querySelector('#menuPipeSizeSelect');
        const fsBtn = container.querySelector('#menuPipeFsBtn');

        if (newBtn) newBtn.onclick = () => this.generatePuzzle();
        if (hintBtn) hintBtn.onclick = () => this.showHint();
        if (solveBtn) solveBtn.onclick = () => this.autoSolve();
        if (wrapBtn) wrapBtn.onclick = () => this.toggleWrapAround();
        if (sizeSelect) sizeSelect.onchange = (e) => this.setGridSize(parseInt(e.target.value, 10));
        if (fsBtn) fsBtn.onclick = () => { if (window.WindowManager) window.WindowManager.toggleMaximize(this.winId); };
      });
      window.MenuBarManager.setActiveApp('pipe');
    }

    toggleWrapAround() {
      this.isWrapAround = !this.isWrapAround;
      if (window.WindowManager) {
        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle('pipe')
          : this.t('games.pipe.title');
        window.WindowManager.setTitle(this.winId, `${appTitle} (${this.gridSize}x${this.gridSize}${this.isWrapAround ? ' - ' + this.t('games.pipe.wrap_on') : ''})`);
      }
      if (this.el.wrapModePill) {
        this.el.wrapModePill.className = `pipe-stat-pill ${this.isWrapAround ? 'wrap-mode' : ''}`;
        this.el.wrapModePill.textContent = this.isWrapAround ? this.t('games.pipe.wrap_on') : this.t('games.pipe.wrap_off');
      }
      if (this.el.gridWrapper) {
        if (this.isWrapAround) {
          this.el.gridWrapper.classList.add('circular-wrap');
        } else {
          this.el.gridWrapper.classList.remove('circular-wrap');
        }
      }
      this.updateMenuBar();
      this.generatePuzzle();
    }

    setGridSize(n) {
      if (n < 3 || n > 10) return;
      this.gridSize = n;
      if (window.WindowManager) {
        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle('pipe')
          : this.t('games.pipe.title');
        window.WindowManager.setTitle(this.winId, `${appTitle} (${this.gridSize}x${this.gridSize}${this.isWrapAround ? ' - ' + this.t('games.pipe.wrap_on') : ''})`);
      }
      if (this.el.totalCellsCount) this.el.totalCellsCount.textContent = n * n;
      this.generatePuzzle();
    }

    /**
     * Procedural Spanning-Tree Puzzle Generator
     */
    generatePuzzle() {
      const n = this.gridSize;
      const total = n * n;
      this.source = { r: Math.floor(n / 2), c: Math.floor(n / 2) };

      // Initialize empty grid [U, R, D, L]
      this.grid = [];
      for (let r = 0; r < n; r++) {
        const row = [];
        for (let c = 0; c < n; c++) {
          row.push({
            r,
            c,
            baseMask: [0, 0, 0, 0], // [Up, Right, Down, Left]
            currentAngle: 0,
            targetAngle: 0,
            solutionAngle: 0,
            connected: false,
            isSource: (r === this.source.r && c === this.source.c)
          });
        }
        this.grid.push(row);
      }

      // Generate Spanning Tree with randomized DFS
      const visited = new Set();
      const stack = [{ r: this.source.r, c: this.source.c }];
      visited.add(`${this.source.r},${this.source.c}`);

      const DIRS = [
        { dr: -1, dc: 0, outDir: 0, inDir: 2 }, // Up
        { dr: 0, dc: 1, outDir: 1, inDir: 3 },  // Right
        { dr: 1, dc: 0, outDir: 2, inDir: 0 },  // Down
        { dr: 0, dc: -1, outDir: 3, inDir: 1 }  // Left
      ];

      while (stack.length > 0) {
        const curr = stack[stack.length - 1];
        const neighbors = [];

        DIRS.forEach(d => {
          let nr = curr.r + d.dr;
          let nc = curr.c + d.dc;

          if (this.isWrapAround) {
            nr = (nr + n) % n;
            nc = (nc + n) % n;
          }

          if (nr >= 0 && nr < n && nc >= 0 && nc < n && !visited.has(`${nr},${nc}`)) {
            neighbors.push({ nr, nc, outDir: d.outDir, inDir: d.inDir });
          }
        });

        if (neighbors.length > 0) {
          const chosen = neighbors[Math.floor(Math.random() * neighbors.length)];
          // Connect current cell to chosen neighbor
          this.grid[curr.r][curr.c].baseMask[chosen.outDir] = 1;
          this.grid[chosen.nr][chosen.nc].baseMask[chosen.inDir] = 1;

          visited.add(`${chosen.nr},${chosen.nc}`);
          stack.push({ r: chosen.nr, c: chosen.nc });
        } else {
          stack.pop();
        }
      }

      // Scramble: Randomly rotate each tile (except optionally the source hub)
      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          const cell = this.grid[r][c];
          cell.solutionAngle = 0; // The baseMask is the solution

          const randTurns = Math.floor(Math.random() * 4); // 0, 1, 2, 3 turns of 90 deg
          cell.currentAngle = randTurns * 90;
          cell.targetAngle = cell.currentAngle;
        }
      }

      this.movesCount = 0;
      this.isWon = false;
      this.hideVictory();
      this.renderGrid();
      this.recalculateFlow();
      this.startTimer();
    }

    /**
     * Calculates active port mask after applying current rotation angle
     */
    getRotatedMask(cell) {
      const turns = Math.round((cell.currentAngle % 360 + 360) % 360 / 90);
      const mask = [...cell.baseMask];
      // Clockwise shift by turns
      for (let t = 0; t < turns; t++) {
        const last = mask.pop();
        mask.unshift(last);
      }
      return mask; // [Up, Right, Down, Left]
    }

    /**
     * Propagates energy / fluid flow starting from the source hub
     */
    recalculateFlow() {
      const n = this.gridSize;
      // Reset connected state
      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          this.grid[r][c].connected = false;
        }
      }

      const sourceCell = this.grid[this.source.r][this.source.c];
      sourceCell.connected = true;

      const queue = [sourceCell];
      const visited = new Set([`${this.source.r},${this.source.c}`]);

      const DIRS = [
        { dr: -1, dc: 0, outDir: 0, inDir: 2 }, // Up
        { dr: 0, dc: 1, outDir: 1, inDir: 3 },  // Right
        { dr: 1, dc: 0, outDir: 2, inDir: 0 },  // Down
        { dr: 0, dc: -1, outDir: 3, inDir: 1 }  // Left
      ];

      let connectedCount = 1;

      while (queue.length > 0) {
        const curr = queue.shift();
        const currMask = this.getRotatedMask(curr);

        DIRS.forEach(d => {
          if (currMask[d.outDir] === 1) {
            let nr = curr.r + d.dr;
            let nc = curr.c + d.dc;

            if (this.isWrapAround) {
              nr = (nr + n) % n;
              nc = (nc + n) % n;
            }

            if (nr >= 0 && nr < n && nc >= 0 && nc < n) {
              const neighbor = this.grid[nr][nc];
              const neighborMask = this.getRotatedMask(neighbor);

              // Check if neighbor opens back towards curr
              if (neighborMask[d.inDir] === 1) {
                if (!visited.has(`${nr},${nc}`)) {
                  visited.add(`${nr},${nc}`);
                  neighbor.connected = true;
                  connectedCount++;
                  queue.push(neighbor);
                }
              }
            }
          }
        });
      }

      // Update UI connected count
      if (this.el.connectedPill) {
        this.el.connectedPill.textContent = this.t('games.pipe.connected_count', { count: connectedCount, total: n * n });
      }

      // Update DOM cell classes
      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          const cellEl = document.getElementById(`pipeCell-${this.id}-${r}-${c}`);
          if (cellEl) {
            if (this.grid[r][c].connected) {
              cellEl.classList.add('connected');
            } else {
              cellEl.classList.remove('connected');
            }
          }
        }
      }

      // Check Win Condition: All cells connected & NO dead-end open leaks
      if (connectedCount === n * n && !this.isWon) {
        let hasLeak = false;
        for (let r = 0; r < n; r++) {
          for (let c = 0; c < n; c++) {
            const cell = this.grid[r][c];
            const mask = this.getRotatedMask(cell);
            DIRS.forEach(d => {
              if (mask[d.outDir] === 1) {
                let nr = r + d.dr;
                let nc = c + d.dc;
                if (this.isWrapAround) {
                  nr = (nr + n) % n;
                  nc = (nc + n) % n;
                }
                if (nr < 0 || nr >= n || nc < 0 || nc >= n) {
                  hasLeak = true;
                } else {
                  const nMask = this.getRotatedMask(this.grid[nr][nc]);
                  if (nMask[d.inDir] !== 1) {
                    hasLeak = true;
                  }
                }
              }
            });
          }
        }

        if (!hasLeak) {
          this.isWon = true;
          this.stopTimer();
          this.sound.playVictory();
          this.celebrateVictory();
        }
      }
    }

    renderGrid() {
      if (!this.el.grid) return;
      const n = this.gridSize;
      this.el.grid.innerHTML = '';
      this.el.grid.style.gridTemplateColumns = `repeat(${n}, 1fr)`;
      this.el.grid.style.gridTemplateRows = `repeat(${n}, 1fr)`;

      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          const cell = this.grid[r][c];
          const cellEl = document.createElement('div');
          cellEl.className = `pipe-cell ${cell.isSource ? 'source-cell' : ''}`;
          cellEl.id = `pipeCell-${this.id}-${r}-${c}`;

          const svg = this.createPipeSvg(cell);
          cellEl.appendChild(svg);

          // Left Click = Clockwise 90 deg
          cellEl.onclick = (e) => {
            e.preventDefault();
            this.rotateCell(r, c, 90);
          };

          // Right Click = Counter-Clockwise 90 deg
          cellEl.oncontextmenu = (e) => {
            e.preventDefault();
            this.rotateCell(r, c, -90);
          };

          this.el.grid.appendChild(cellEl);
        }
      }

      this.resizeGrid();
    }

    resizeGrid() {
      const arena = document.getElementById(`pipeArena-${this.id}`);
      if (!arena || !this.el.grid) return;

      const availW = arena.clientWidth - 80;
      const availH = arena.clientHeight - 80;
      const boardSize = Math.min(540, Math.max(280, Math.min(availW, availH)));

      this.el.grid.style.width = `${boardSize}px`;
      this.el.grid.style.height = `${boardSize}px`;
    }

    rotateCell(r, c, deltaAngle) {
      if (this.isWon) return;
      const cell = this.grid[r][c];
      cell.currentAngle += deltaAngle;
      this.movesCount++;
      if (this.el.movesPill) {
        this.el.movesPill.textContent = this.t('games.pipe.rotations', { count: this.movesCount });
      }

      const svg = document.getElementById(`pipeSvg-${this.id}-${r}-${c}`);
      if (svg) {
        svg.style.transform = `rotate(${cell.currentAngle}deg)`;
      }

      this.sound.playRotate();
      this.recalculateFlow();
    }

    createPipeSvg(cell) {
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('viewBox', '0 0 100 100');
      svg.className.baseVal = 'pipe-svg';
      svg.id = `pipeSvg-${this.id}-${cell.r}-${cell.c}`;
      svg.style.transform = `rotate(${cell.currentAngle}deg)`;

      const mask = cell.baseMask; // [Up, Right, Down, Left]
      const paths = [];

      if (mask[0]) paths.push('M50,50 L50,0');
      if (mask[1]) paths.push('M50,50 L100,50');
      if (mask[2]) paths.push('M50,50 L50,100');
      if (mask[3]) paths.push('M50,50 L0,50');

      const d = paths.join(' ');

      // Outer Pipe Body
      const bodyPath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      bodyPath.setAttribute('d', d);
      bodyPath.className.baseVal = 'pipe-body';
      svg.appendChild(bodyPath);

      // Inner Pipe Liquid / Core
      const innerPath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      innerPath.setAttribute('d', d);
      innerPath.className.baseVal = 'pipe-inner';
      svg.appendChild(innerPath);

      // Source Hub Terminal circle
      if (cell.isSource) {
        const hub = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        hub.setAttribute('cx', '50');
        hub.setAttribute('cy', '50');
        hub.setAttribute('r', '14');
        hub.className.baseVal = 'pipe-source-hub';
        svg.appendChild(hub);
      }

      return svg;
    }

    showHint() {
      const n = this.gridSize;
      // Find a misplaced pipe
      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          const cell = this.grid[r][c];
          const currTurns = Math.round((cell.currentAngle % 360 + 360) % 360 / 90);
          if (currTurns !== 0) {
            // Found misplaced tile
            const cellEl = document.getElementById(`pipeCell-${this.id}-${r}-${c}`);
            if (cellEl) {
              cellEl.classList.add('hint-active');
              setTimeout(() => cellEl.classList.remove('hint-active'), 1800);
            }
            if (window.sys && window.sys.desktop && typeof window.sys.desktop.showToast === 'function') {
              window.sys.desktop.showToast(this.t('games.pipe.hint_msg', { row: r + 1, col: c + 1 }), 'info');
            }
            return;
          }
        }
      }
    }

    autoSolve() {
      const n = this.gridSize;
      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          const cell = this.grid[r][c];
          cell.currentAngle = 0;
          const svg = document.getElementById(`pipeSvg-${this.id}-${r}-${c}`);
          if (svg) {
            svg.style.transform = `rotate(0deg)`;
          }
        }
      }
      this.recalculateFlow();
    }

    celebrateVictory() {
      if (this.el.winMsg) {
        this.el.winMsg.textContent = this.t('games.pipe.victory_msg', {
          size: this.gridSize,
          moves: this.movesCount,
          time: this.formatTime(this.elapsedSeconds)
        });
      }
      if (this.el.victoryModal) {
        this.el.victoryModal.style.display = 'flex';
      }
      if (window.sys && window.sys.desktop && typeof window.sys.desktop.showToast === 'function') {
        window.sys.desktop.showToast(`🎉 ${this.t('games.pipe.victory_title')}`, 'success');
      }
    }

    hideVictory() {
      if (this.el.victoryModal) {
        this.el.victoryModal.style.display = 'none';
      }
    }

    startTimer() {
      this.stopTimer();
      this.startTime = Date.now();
      this.timerInterval = setInterval(() => {
        this.elapsedSeconds = Math.floor((Date.now() - this.startTime) / 1000);
        if (this.el.timerVal) {
          this.el.timerVal.textContent = this.formatTime(this.elapsedSeconds);
        }
      }, 1000);
    }

    stopTimer() {
      if (this.timerInterval) {
        clearInterval(this.timerInterval);
        this.timerInterval = null;
      }
    }

    formatTime(sec) {
      const m = Math.floor(sec / 60).toString().padStart(2, '0');
      const s = (sec % 60).toString().padStart(2, '0');
      return `${m}:${s}`;
    }

    updateLocale() {
      const appTitle = (window.sys && window.sys.appManager)
        ? window.sys.appManager.getAppTitle('pipe')
        : this.t('games.pipe.title');

      if (window.WindowManager) {
        window.WindowManager.setTitle(this.winId, `${appTitle} (${this.gridSize}x${this.gridSize}${this.isWrapAround ? ' - ' + this.t('games.pipe.wrap_on') : ''})`);
      }

      if (this.el.wrapModePill) {
        this.el.wrapModePill.textContent = this.isWrapAround ? this.t('games.pipe.wrap_on') : this.t('games.pipe.wrap_off');
      }

      const hintBtn = document.getElementById(`hintBtn-${this.id}`);
      const solveBtn = document.getElementById(`solveBtn-${this.id}`);
      const resetBtn = document.getElementById(`resetBtn-${this.id}`);
      const winPlayAgainBtn = document.getElementById(`winPlayAgainBtn-${this.id}`);
      const winTitle = this.el.victoryModal ? this.el.victoryModal.querySelector('.pipe-card-title') : null;

      if (hintBtn) { hintBtn.textContent = this.t('games.pipe.hint'); hintBtn.title = this.t('games.pipe.hint'); }
      if (solveBtn) { solveBtn.textContent = this.t('games.pipe.solver'); solveBtn.title = this.t('games.pipe.solver'); }
      if (resetBtn) { resetBtn.textContent = this.t('games.pipe.new_puzzle'); resetBtn.title = this.t('games.pipe.new_puzzle'); }
      if (winPlayAgainBtn) winPlayAgainBtn.textContent = this.t('games.pipe.play_again');
      if (winTitle) winTitle.textContent = this.t('games.pipe.victory_title');

      if (this.isWrapAround && this.el.gridWrapper) {
        const topInd = this.el.gridWrapper.querySelector('.wrap-indicator-top');
        const btmInd = this.el.gridWrapper.querySelector('.wrap-indicator-bottom');
        const leftInd = this.el.gridWrapper.querySelector('.wrap-indicator-left');
        const rightInd = this.el.gridWrapper.querySelector('.wrap-indicator-right');
        if (topInd) topInd.textContent = this.t('games.pipe.wrap_north');
        if (btmInd) btmInd.textContent = this.t('games.pipe.wrap_south');
        if (leftInd) leftInd.textContent = this.t('games.pipe.wrap_west');
        if (rightInd) rightInd.textContent = this.t('games.pipe.wrap_east');
      }

      if (this.isWon) {
        this.celebrateVictory();
      }

      this.recalculateFlow();
      this.updateMenuBar();
    }

    // -------------------------------------------------------------
    // AGENT HELPERS (ASCII Board, Leaks & Symmetric Hint)
    // -------------------------------------------------------------
    _maskToGlyph(mask) {
      const bits = (mask[0] ? 1 : 0) | (mask[1] ? 2 : 0) | (mask[2] ? 4 : 0) | (mask[3] ? 8 : 0);
      const glyphs = ['·', '╵', '╶', '└', '╷', '│', '┌', '├', '╴', '┘', '─', '┴', '┐', '┤', '┬', '┼'];
      return glyphs[bits] || '·';
    }

    _maskToPorts(mask) {
      const dirs = ['U', 'R', 'D', 'L'];
      let out = '';
      for (let i = 0; i < 4; i++) {
        if (mask[i]) out += dirs[i];
      }
      return out || '-';
    }

    _getCellLeaks(r, c) {
      const n = this.gridSize;
      const cell = this.grid[r] && this.grid[r][c];
      if (!cell) return [];
      const mask = this.getRotatedMask(cell);
      const DIRS = [
        { dr: -1, dc: 0, outDir: 0, inDir: 2, label: 'U' },
        { dr: 0, dc: 1, outDir: 1, inDir: 3, label: 'R' },
        { dr: 1, dc: 0, outDir: 2, inDir: 0, label: 'D' },
        { dr: 0, dc: -1, outDir: 3, inDir: 1, label: 'L' }
      ];
      const leaks = [];
      for (const d of DIRS) {
        if (mask[d.outDir] !== 1) continue;
        let nr = r + d.dr;
        let nc = c + d.dc;
        if (this.isWrapAround) {
          nr = (nr + n) % n;
          nc = (nc + n) % n;
        }
        if (nr < 0 || nr >= n || nc < 0 || nc >= n) {
          leaks.push(d.label);
        } else {
          const nMask = this.getRotatedMask(this.grid[nr][nc]);
          if (nMask[d.inDir] !== 1) leaks.push(d.label);
        }
      }
      return leaks;
    }

    buildAsciiGrid() {
      const n = this.gridSize;
      const header = '    ' + Array.from({ length: n }, (_, c) => `c${c + 1} `).join('');
      const rows = [header];
      for (let r = 0; r < n; r++) {
        let line = `r${r + 1}  `;
        for (let c = 0; c < n; c++) {
          const cell = this.grid[r][c];
          const g = this._maskToGlyph(this.getRotatedMask(cell));
          const mark = cell.isSource ? 'S' : (cell.connected ? '*' : ' ');
          line += `${g}${mark} `;
        }
        rows.push(line.trimEnd());
      }
      return rows.join('\n');
    }

    findNextHint() {
      const n = this.gridSize;
      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          const cell = this.grid[r][c];
          const currMask = this.getRotatedMask(cell);
          const sameAsSolution = currMask.every((v, i) => v === cell.baseMask[i]);
          if (!sameAsSolution) {
            // Compute minimum clockwise 90-degree turns (1..3) to match baseMask
            let minTurns = 1;
            const testMask = [...currMask];
            for (let t = 1; t <= 3; t++) {
              const last = testMask.pop();
              testMask.unshift(last);
              if (testMask.every((v, i) => v === cell.baseMask[i])) {
                minTurns = t;
                break;
              }
            }
            return {
              coord: `r${r + 1}c${c + 1}`,
              row: r + 1,
              col: c + 1,
              current_ports: this._maskToPorts(currMask),
              suggested_cw_turns: minTurns
            };
          }
        }
      }
      return null;
    }

    getAgentSnapshot() {
      const n = this.gridSize;
      let connectedCount = 0;
      const unconnected = [];
      const leaking = [];
      const tiles = [];

      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          const cell = this.grid[r][c];
          if (cell.connected) connectedCount++;
          else unconnected.push(`r${r + 1}c${c + 1}`);
          const leaks = this._getCellLeaks(r, c);
          if (leaks.length > 0) leaking.push(`r${r + 1}c${c + 1}`);
          tiles.push({
            coord: `r${r + 1}c${c + 1}`,
            row: r + 1,
            col: c + 1,
            ports: this._maskToPorts(this.getRotatedMask(cell)),
            connected: !!cell.connected,
            is_source: !!cell.isSource,
            leaks
          });
        }
      }

      return {
        app_id: 'pipe',
        window_id: this.winId,
        grid_size: n,
        wrap_around: !!this.isWrapAround,
        source: {
          row: this.source.r + 1,
          col: this.source.c + 1,
          coord: `r${this.source.r + 1}c${this.source.c + 1}`
        },
        connected_count: connectedCount,
        total_cells: n * n,
        moves_count: this.movesCount,
        elapsed_seconds: this.elapsedSeconds,
        is_won: !!this.isWon,
        legend: 'S=source, *=powered, ports use U/R/D/L, coordinates are 1-based r<row>c<col>',
        ascii_grid: this.buildAsciiGrid(),
        unconnected_coords: unconnected.slice(0, 25),
        leaking_coords: leaking.slice(0, 25),
        tiles
      };
    }
  }

  const WebOSGameApp = (window.sys && window.sys.GameApp) || window.WebOSGameApp || Object;

  class WebOSPipeApp extends WebOSGameApp {
    constructor() {
      super({
        id: 'pipe',
        title: 'apps.pipe.title',
        icon: '🔧'
      });
      this.instances = new Map();
      this.instanceCounter = 0;
    }

    open(options = {}) {
      this.instanceCounter++;
      const id = this.instanceCounter;
      const instance = new PipeInstance(this, id, options);
      this.instances.set(id, instance);
      return instance;
    }

    onLocaleChanged() {
      this.instances.forEach(inst => inst.updateLocale());
    }

    // =========================================================================
    // UNIVERSAL AI AGENT CONTRACT (Phase I — Lot 0.C : Compagnon-First)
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

    _parseCoord(args, gridSize) {
      let r = null;
      let c = null;

      if (args.coord !== undefined && args.coord !== null && String(args.coord).trim() !== '') {
        const s = String(args.coord).trim();
        // Accept "r2c3", "R2C3", "r2c3:UL", "2,3", "2-3", or chess-like "B3" (col letter, 1-based row)
        const rcMatch = s.match(/^r\s*(\d+)\s*[,:;\-\s]*c\s*(\d+)/i);
        const pairMatch = s.match(/^(\d+)\s*[,;:\-\s]\s*(\d+)/);
        const colRowMatch = s.match(/^([a-z])\s*(\d+)$/i);
        if (rcMatch) {
          r = parseInt(rcMatch[1], 10);
          c = parseInt(rcMatch[2], 10);
        } else if (pairMatch) {
          r = parseInt(pairMatch[1], 10);
          c = parseInt(pairMatch[2], 10);
        } else if (colRowMatch) {
          c = colRowMatch[1].toUpperCase().charCodeAt(0) - 64;
          r = parseInt(colRowMatch[2], 10);
        }
      }

      if (r === null && args.row !== undefined && args.col !== undefined) {
        r = parseInt(args.row, 10);
        c = parseInt(args.col, 10);
      }

      if (!Number.isInteger(r) || !Number.isInteger(c) || r < 1 || r > gridSize || c < 1 || c > gridSize) {
        return null;
      }
      return { r: r - 1, c: c - 1, coord: `r${r}c${c}` };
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
          description: 'Reads the full Pipe Connect puzzle state including ASCII grid, port orientations (U/R/D/L), powered cells, and open leaks.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              window_id: { type: 'string', description: 'Optional target Pipe window_id' }
            }
          }
        },
        {
          name: 'rotate_tile',
          description: 'Rotates a pipe tile by 1 to 3 quarter-turns (clockwise by default, or counter-clockwise) in a single call and returns the updated board.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              coord: { type: 'string', description: '1-based tile coordinate such as "r2c3", "2,3", or "C2"' },
              row: { type: 'integer', description: '1-based row index (alternative to coord)' },
              col: { type: 'integer', description: '1-based column index (alternative to coord)' },
              turns: { type: 'integer', description: 'Number of 90-degree turns (1, 2, 3, or -1 for counter-clockwise; default 1)' },
              direction: { type: 'string', enum: ['cw', 'ccw'], description: 'Rotation direction (default "cw")' },
              window_id: { type: 'string', description: 'Optional target Pipe window_id' },
              commentary: { type: 'string', description: 'Optional short note displayed in the Pipe window banner' }
            }
          }
        },
        {
          name: 'hint',
          description: 'Finds a misplaced pipe tile, highlights it in the window, and returns its coordinate and required clockwise turns.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              window_id: { type: 'string', description: 'Optional target Pipe window_id' },
              commentary: { type: 'string', description: 'Optional short note displayed in the Pipe window banner' }
            }
          }
        },
        {
          name: 'new_game',
          description: 'Starts a new Pipe Connect puzzle with optional grid size (4..8) and wrap-around torus mode.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              grid_size: { type: 'integer', description: 'Grid size from 4 to 8 (default current size)' },
              wrap_around: { type: 'boolean', description: 'Enable or disable circular torus wrap-around mode' },
              window_id: { type: 'string', description: 'Optional target Pipe window_id' },
              commentary: { type: 'string', description: 'Optional short note displayed in the Pipe window banner' }
            }
          }
        }
      ];
    }

    async executeAgentTool(toolName, args = {}) {
      const inst = this._resolveAgentInstance(args.window_id || null);
      if (!inst) {
        return { success: false, rejected: true, error: 'No Pipe Connect window is currently open.' };
      }

      if (toolName === 'get_state') {
        return Object.assign({ success: true }, inst.getAgentSnapshot());
      }

      if (toolName === 'rotate_tile') {
        if (inst.isWon) {
          inst.showCompanionBanner('Le circuit est déjà résolu ! Lance une nouvelle partie avec new_game.', true);
          return {
            success: false,
            rejected: true,
            error: 'Puzzle is already solved. Start a new_game to continue playing.',
            is_won: true
          };
        }

        const pos = this._parseCoord(args, inst.gridSize);
        if (!pos) {
          const validBounds = `r1c1..r${inst.gridSize}c${inst.gridSize}`;
          inst.showCompanionBanner(`Coordonnée invalide (attendu ${validBounds})`, true);
          return {
            success: false,
            rejected: true,
            error: `Invalid tile coordinate. Expected 1-based coordinate within ${validBounds} (e.g. "r2c3").`,
            valid_range: validBounds
          };
        }

        let rawTurns = args.turns !== undefined ? parseInt(args.turns, 10) : 1;
        if (!Number.isInteger(rawTurns) || rawTurns === 0 || Math.abs(rawTurns) > 3) {
          return {
            success: false,
            rejected: true,
            error: 'turns must be an integer in {-3, -2, -1, 1, 2, 3}.'
          };
        }
        const dir = String(args.direction || 'cw').toLowerCase();
        const stepAngle = (dir === 'ccw' || rawTurns < 0) ? -90 : 90;
        const steps = Math.abs(rawTurns);

        for (let i = 0; i < steps; i++) {
          if (inst.isWon) break;
          inst.rotateCell(pos.r, pos.c, stepAngle);
        }

        const snap = inst.getAgentSnapshot();
        const cell = inst.grid[pos.r][pos.c];
        const newPorts = inst._maskToPorts(inst.getRotatedMask(cell));

        if (inst.isWon) {
          inst.showCompanionBanner(args.commentary || `Circuit complet en ${inst.movesCount} rotations !`, false);
        } else if (args.commentary) {
          inst.showCompanionBanner(args.commentary, false);
        }

        return Object.assign({
          success: true,
          rotated: pos.coord,
          steps,
          direction: stepAngle > 0 ? 'cw' : 'ccw',
          new_ports: newPorts,
          victory_notice: inst.isWon ? `PUZZLE SOLVED in ${inst.movesCount} rotations! Congratulate the player.` : null
        }, snap);
      }

      if (toolName === 'hint') {
        if (inst.isWon) {
          return { success: true, already_solved: true, hint: null };
        }
        const h = inst.findNextHint();
        if (!h) {
          return { success: true, already_solved: true, hint: null };
        }
        const cellEl = document.getElementById(`pipeCell-${inst.id}-${h.row - 1}-${h.col - 1}`);
        if (cellEl) {
          cellEl.classList.add('hint-active');
          setTimeout(() => cellEl.classList.remove('hint-active'), 1800);
        }
        inst.showCompanionBanner(
          args.commentary || `Indice : tuile ${h.coord} (${h.suggested_cw_turns} quart(s) de tour horaire)`,
          false
        );
        return {
          success: true,
          window_id: inst.winId,
          hint: h
        };
      }

      if (toolName === 'new_game') {
        if (args.grid_size !== undefined) {
          const sz = parseInt(args.grid_size, 10);
          if (!Number.isInteger(sz) || sz < 4 || sz > 8) {
            return {
              success: false,
              rejected: true,
              error: 'grid_size must be an integer between 4 and 8.',
              valid_sizes: [4, 5, 6, 7, 8]
            };
          }
          inst.gridSize = sz;
        }
        if (typeof args.wrap_around === 'boolean') {
          inst.isWrapAround = args.wrap_around;
        }
        if (window.WindowManager) {
          const appTitle = (window.sys && window.sys.appManager)
            ? window.sys.appManager.getAppTitle('pipe')
            : inst.t('games.pipe.title');
          window.WindowManager.setTitle(inst.winId, `${appTitle} (${inst.gridSize}x${inst.gridSize}${inst.isWrapAround ? ' - ' + inst.t('games.pipe.wrap_on') : ''})`);
        }
        if (inst.el.wrapModePill) {
          inst.el.wrapModePill.className = `pipe-stat-pill ${inst.isWrapAround ? 'wrap-mode' : ''}`;
          inst.el.wrapModePill.textContent = inst.isWrapAround ? inst.t('games.pipe.wrap_on') : inst.t('games.pipe.wrap_off');
        }
        if (inst.el.gridWrapper) {
          if (inst.isWrapAround) inst.el.gridWrapper.classList.add('circular-wrap');
          else inst.el.gridWrapper.classList.remove('circular-wrap');
        }
        inst.updateMenuBar();
        inst.generatePuzzle();
        if (args.commentary) {
          inst.showCompanionBanner(args.commentary, false);
        }
        return Object.assign({ success: true }, inst.getAgentSnapshot());
      }

      return { success: false, rejected: true, error: `Unknown pipe tool: ${toolName}` };
    }
  }

  // Instantiate and mount WebOS Pipe Game App
  const pipeApp = new WebOSPipeApp();
  window.PipeApp = pipeApp;
  window.pipeApp = pipeApp;

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('pipe', pipeApp);
  }

})(window);
