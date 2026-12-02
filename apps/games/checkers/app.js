/**
 * Atelier by GallusTech - Checkers / International Draughts WebOS App (`apps/games/checkers/app.js`)
 * Designed from the ground up for seamless play with Compagnon AI (1-call legal moves, live ASCII + Manoury context,
 * auto-turn trigger, tactical commentary bubble) as well as offline Minimax AI and local 2-player mode.
 */
(function (window, document) {
  'use strict';

  function esc(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  class CheckersSound {
    get audio() { return (window.sys && window.sys.audio) || null; }
    playSelect() { if (this.audio && typeof this.audio.playClick === 'function') this.audio.playClick(); }
    playMove() { if (this.audio && typeof this.audio.playMove === 'function') this.audio.playMove(); }
    playError() { if (this.audio && typeof this.audio.playError === 'function') this.audio.playError(); }
    playWin() { if (this.audio && typeof this.audio.playWin === 'function') this.audio.playWin(); }
  }

  class CheckersInstance {
    constructor(app, id, options = {}) {
      this.app = app;
      this.id = id;
      this.winId = `checkers-${id}`;
      this.sound = new CheckersSound();

      this.variant = options.variant === '8x8' ? '8x8' : '10x10';
      this.mode = ['vs_companion', 'vs_local_ai', 'pvp'].includes(options.mode)
        ? options.mode
        : 'vs_companion';
      this.humanColor = options.playerColor === 'black' ? 'black' : 'white';
      this.aiLevel = ['easy', 'medium', 'hard'].includes(options.aiLevel) ? options.aiLevel : 'medium';
      this.flipped = this.humanColor === 'black';
      this.showCoords = true;
      this.autoCompanion = true;

      this.engine = new window.CheckersEngine(this.variant);
      this.selectedRC = null;
      this.hintMove = null;
      this.companionThinking = false;
      this.companionMessage = '';
      this.localAiTimer = null;

      this.win = null;
      this.el = {};

      if (window.sys && window.sys.events) {
        this.localeUnsub = window.sys.events.on('locale:changed', () => this.renderAll());
      }

      this.initWindow();
    }

    t(key, params) {
      return this.app.t(key, params);
    }

    get opponentColor() {
      return this.humanColor === 'white' ? 'black' : 'white';
    }

    isHumanTurn() {
      if (this.engine.winner) return false;
      if (this.mode === 'pvp') return true;
      return this.engine.turn === this.humanColor;
    }

    initWindow() {
      const appTitle = (window.sys && window.sys.appManager)
        ? window.sys.appManager.getAppTitle('checkers')
        : this.t('games.checkers.title');

      const defaultW = Math.min(920, Math.max(660, Math.round(window.innerWidth * 0.74)));
      const defaultH = Math.min(720, Math.max(540, Math.round(window.innerHeight * 0.80)));

      const bodyHtml = `
        <div class="checkers-app" id="checkersApp-${this.id}">
          <div class="checkers-toolbar">
            <div class="checkers-toolbar-group">
              <select class="checkers-select" id="chkMode-${this.id}">
                <option value="vs_companion">${esc(this.t('games.checkers.mode_companion'))}</option>
                <option value="vs_local_ai">${esc(this.t('games.checkers.mode_local_ai'))}</option>
                <option value="pvp">${esc(this.t('games.checkers.mode_pvp'))}</option>
              </select>
              <select class="checkers-select" id="chkVariant-${this.id}">
                <option value="10x10">${esc(this.t('games.checkers.variant_10x10'))}</option>
                <option value="8x8">${esc(this.t('games.checkers.variant_8x8'))}</option>
              </select>
              <select class="checkers-select" id="chkSide-${this.id}">
                <option value="white">${esc(this.t('games.checkers.side_white'))}</option>
                <option value="black">${esc(this.t('games.checkers.side_black'))}</option>
              </select>
              <select class="checkers-select" id="chkLevel-${this.id}" style="display:none;">
                <option value="easy">${esc(this.t('games.checkers.level_easy'))}</option>
                <option value="medium">${esc(this.t('games.checkers.level_medium'))}</option>
                <option value="hard">${esc(this.t('games.checkers.level_hard'))}</option>
              </select>
            </div>
            <div class="checkers-toolbar-group">
              <button type="button" class="checkers-btn companion" id="chkAskCompBtn-${this.id}">
                ${esc(this.t('games.checkers.ask_companion_btn'))}
              </button>
              <label class="checkers-auto-toggle" id="chkAutoWrap-${this.id}">
                <input type="checkbox" id="chkAutoComp-${this.id}" checked>
                <span id="chkAutoCompLbl-${this.id}">${esc(this.t('games.checkers.auto_companion'))}</span>
              </label>
              <button type="button" class="checkers-btn" id="chkHintBtn-${this.id}">${esc(this.t('games.checkers.hint_btn'))}</button>
              <button type="button" class="checkers-btn" id="chkUndoBtn-${this.id}">${esc(this.t('games.checkers.undo_btn'))}</button>
              <button type="button" class="checkers-btn" id="chkFlipBtn-${this.id}">${esc(this.t('games.checkers.flip_btn'))}</button>
              <button type="button" class="checkers-btn" id="chkCoordsBtn-${this.id}">${esc(this.t('games.checkers.coords_btn'))}</button>
              <button type="button" class="checkers-btn primary" id="chkNewBtn-${this.id}">${esc(this.t('games.checkers.new_game_btn'))}</button>
            </div>
          </div>

          <div class="checkers-main">
            <div class="checkers-board-stage">
              <div class="checkers-board-frame">
                <div class="checkers-grid" id="chkGrid-${this.id}"></div>
              </div>
            </div>

            <div class="checkers-side">
              <div class="checkers-card" id="chkStatusCard-${this.id}"></div>
              <div class="checkers-card checkers-companion-box" id="chkCompanionCard-${this.id}"></div>
              <div class="checkers-card checkers-history-card">
                <div class="checkers-history-header">
                  <span id="chkHistTitle-${this.id}">${esc(this.t('games.checkers.history_title'))}</span>
                  <button type="button" class="checkers-btn" id="chkCopyPdnBtn-${this.id}" style="padding:2px 7px; font-size:0.72rem;">
                    ${esc(this.t('games.checkers.copy_pdn_btn'))}
                  </button>
                </div>
                <div class="checkers-history-list" id="chkHistoryList-${this.id}"></div>
              </div>
            </div>
          </div>
        </div>
      `;

      this.win = window.WindowManager.createWindow({
        id: this.winId,
        appId: 'checkers',
        title: appTitle,
        icon: '⚫',
        width: defaultW,
        height: defaultH,
        minWidth: 560,
        minHeight: 480,
        resizable: true,
        content: bodyHtml,
        onClose: () => {
          this.cleanup();
          this.app.removeInstance(this.id);
        }
      });

      this.cacheElements();
      this.bindEvents();
      this.renderAll();

      if (this.mode === 'vs_local_ai' && this.humanColor === 'black') {
        this.scheduleLocalAiTurn();
      }
    }

    cacheElements() {
      const q = (id) => document.getElementById(`${id}-${this.id}`);
      this.el = {
        modeSel: q('chkMode'),
        variantSel: q('chkVariant'),
        sideSel: q('chkSide'),
        levelSel: q('chkLevel'),
        askCompBtn: q('chkAskCompBtn'),
        autoWrap: q('chkAutoWrap'),
        autoChk: q('chkAutoComp'),
        autoLbl: q('chkAutoCompLbl'),
        hintBtn: q('chkHintBtn'),
        undoBtn: q('chkUndoBtn'),
        flipBtn: q('chkFlipBtn'),
        coordsBtn: q('chkCoordsBtn'),
        newBtn: q('chkNewBtn'),
        grid: q('chkGrid'),
        statusCard: q('chkStatusCard'),
        companionCard: q('chkCompanionCard'),
        histTitle: q('chkHistTitle'),
        copyPdnBtn: q('chkCopyPdnBtn'),
        histList: q('chkHistoryList')
      };
    }

    bindEvents() {
      if (this.el.modeSel) {
        this.el.modeSel.addEventListener('change', () => {
          this.mode = this.el.modeSel.value;
          this.resetGame();
        });
      }
      if (this.el.variantSel) {
        this.el.variantSel.addEventListener('change', () => {
          this.variant = this.el.variantSel.value;
          this.resetGame();
        });
      }
      if (this.el.sideSel) {
        this.el.sideSel.addEventListener('change', () => {
          this.humanColor = this.el.sideSel.value === 'black' ? 'black' : 'white';
          this.flipped = this.humanColor === 'black';
          this.resetGame();
        });
      }
      if (this.el.levelSel) {
        this.el.levelSel.addEventListener('change', () => {
          this.aiLevel = this.el.levelSel.value;
        });
      }
      if (this.el.autoChk) {
        this.el.autoChk.addEventListener('change', () => {
          this.autoCompanion = this.el.autoChk.checked;
        });
      }
      if (this.el.askCompBtn) {
        this.el.askCompBtn.addEventListener('click', () => this.triggerCompanionTurn());
      }
      if (this.el.hintBtn) {
        this.el.hintBtn.addEventListener('click', () => this.showHint());
      }
      if (this.el.undoBtn) {
        this.el.undoBtn.addEventListener('click', () => this.undoTurn());
      }
      if (this.el.flipBtn) {
        this.el.flipBtn.addEventListener('click', () => {
          this.flipped = !this.flipped;
          this.renderBoard();
        });
      }
      if (this.el.coordsBtn) {
        this.el.coordsBtn.addEventListener('click', () => {
          this.showCoords = !this.showCoords;
          this.renderBoard();
        });
      }
      if (this.el.newBtn) {
        this.el.newBtn.addEventListener('click', () => this.resetGame());
      }
      if (this.el.copyPdnBtn) {
        this.el.copyPdnBtn.addEventListener('click', () => this.copyPdn());
      }
    }

    cleanup() {
      if (this.localAiTimer) {
        clearTimeout(this.localAiTimer);
        this.localAiTimer = null;
      }
      if (typeof this.localeUnsub === 'function') {
        this.localeUnsub();
        this.localeUnsub = null;
      }
    }

    resetGame(opts = {}) {
      if (this.localAiTimer) {
        clearTimeout(this.localAiTimer);
        this.localAiTimer = null;
      }
      if (opts.variant === '8x8' || opts.variant === '10x10') this.variant = opts.variant;
      if (['vs_companion', 'vs_local_ai', 'pvp'].includes(opts.mode)) this.mode = opts.mode;
      if (opts.player_color === 'white' || opts.player_color === 'black') {
        this.humanColor = opts.player_color;
        this.flipped = this.humanColor === 'black';
      }
      if (['easy', 'medium', 'hard'].includes(opts.ai_level)) this.aiLevel = opts.ai_level;

      this.engine.reset(this.variant);
      this.selectedRC = null;
      this.hintMove = null;
      this.companionThinking = false;
      this.companionMessage = '';
      this.companionStatusKind = 'normal'; // 'normal' | 'warning' | 'victory'
      this.lastRejectedMove = null;
      if (this._companionQueueTimer) {
        clearTimeout(this._companionQueueTimer);
        this._companionQueueTimer = null;
      }
      this.renderAll();

      if (this.mode === 'vs_local_ai' && !this.isHumanTurn()) {
        this.scheduleLocalAiTurn();
      } else if (this.mode === 'vs_companion' && !this.isHumanTurn() && this.autoCompanion) {
        setTimeout(() => this.triggerCompanionTurn(), 250);
      }
    }

    undoTurn() {
      if (this.localAiTimer) {
        clearTimeout(this.localAiTimer);
        this.localAiTimer = null;
      }
      if (this.engine.moveHistory.length === 0) return;

      // In vs AI / vs Companion, undo back to the human's turn if possible
      this.engine.undo();
      if (this.mode !== 'pvp' && !this.isHumanTurn() && this.engine.moveHistory.length > 0) {
        this.engine.undo();
      }
      this.selectedRC = null;
      this.hintMove = null;
      this.companionThinking = false;
      this.renderAll();
    }

    showHint() {
      if (this.engine.winner) return;
      const best = this.engine.computeBestMove('medium');
      if (!best || !best.move) return;
      this.hintMove = best.move;
      this.renderBoard();
      if (window.sys && window.sys.desktop && typeof window.sys.desktop.showToast === 'function') {
        window.sys.desktop.showToast(this.t('games.checkers.hint_toast', { notation: best.move.notation }), 'info');
      }
    }

    copyPdn() {
      const pdn = this.engine.exportPDN();
      const notify = () => {
        if (window.sys && window.sys.desktop && typeof window.sys.desktop.showToast === 'function') {
          window.sys.desktop.showToast(this.t('games.checkers.pdn_copied'), 'success');
        }
      };
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(pdn).then(notify).catch(() => {});
      }
    }

    onCellClick(r, c) {
      if (this.engine.winner || !this.isHumanTurn() || this.companionThinking) return;
      if (!this.engine.isPlayableSquare(r, c)) return;

      const legal = this.engine.getLegalMoves();
      const clickedManoury = this.engine.rcToManoury(r, c);

      // If a piece is already selected, check if clicked square completes a legal move
      if (this.selectedRC) {
        const selM = this.engine.rcToManoury(this.selectedRC[0], this.selectedRC[1]);
        const matching = legal.filter(m => m.from === selM && m.to === clickedManoury);
        if (matching.length > 0) {
          this.commitMove(matching[0], { by: 'human' });
          return;
        }
      }

      // Otherwise select a movable piece of the current side
      const hasMoves = legal.some(m => m.from === clickedManoury);
      if (hasMoves) {
        this.selectedRC = [r, c];
        this.hintMove = null;
        this.sound.playSelect();
        this.renderBoard();
      } else {
        if (this.selectedRC) {
          this.selectedRC = null;
          this.renderBoard();
        }
        if (this.engine.board[r][c] !== 0) {
          this.sound.playError();
        }
      }
    }

    commitMove(spec, meta = {}) {
      const res = this.engine.applyMove(spec, meta);
      if (!res.success) return res;

      this.selectedRC = null;
      this.hintMove = null;
      this.lastRejectedMove = null;
      if (meta.by === 'companion') {
        this.companionThinking = false;
        this.companionStatusKind = 'normal';
        if (meta.commentary) {
          this.companionMessage = String(meta.commentary);
        } else {
          this.companionMessage = `${res.move.notation}${res.move.promotes ? ' 👑' : ''}`;
        }
      }

      if (this.engine.winner) {
        this.sound.playWin();
        this.companionStatusKind = 'victory';
      } else {
        this.sound.playMove();
      }

      this.renderAll();

      // Trigger opponent turn OR notify Compagnon explicitly on game over
      if (!this.engine.winner) {
        if (this.mode === 'vs_local_ai' && !this.isHumanTurn()) {
          this.scheduleLocalAiTurn();
        } else if (this.mode === 'vs_companion' && !this.isHumanTurn() && meta.by === 'human' && this.autoCompanion) {
          setTimeout(() => this.triggerCompanionTurn(), 220);
        }
      } else if (this.mode === 'vs_companion' && meta.by === 'human') {
        setTimeout(() => this.notifyCompanionGameOver(), 260);
      }

      return res;
    }

    scheduleLocalAiTurn() {
      if (this.localAiTimer) clearTimeout(this.localAiTimer);
      this.localAiTimer = setTimeout(() => {
        this.localAiTimer = null;
        if (this.engine.winner || this.mode !== 'vs_local_ai' || this.isHumanTurn()) return;
        const best = this.engine.computeBestMove(this.aiLevel);
        if (best && best.move) {
          this.commitMove(best.move, { by: 'local_ai' });
        }
      }, 280);
    }

    enableFluentAutonomy() {
      const cop = window.sys && window.sys.copilot;
      if (!cop) return;
      cop.autonomyLevel = 'autonomous_app';
      if (window.sys && window.sys.api && typeof window.sys.api.post === 'function') {
        window.sys.api.post('ai_save_user_config', {
          config: { autonomy_level: 'autonomous_app' }
        }).catch(() => {});
      }
      if (typeof cop.renderFooterControls === 'function') {
        cop.renderFooterControls();
      }
      if (window.sys && window.sys.desktop && typeof window.sys.desktop.showToast === 'function') {
        window.sys.desktop.showToast(this.t('games.checkers.fluent_mode_enabled'), 'success');
      }
      this.renderCompanionCard();
    }

    async triggerCompanionTurn(queueRetries = 0) {
      if (this.engine.winner || this.companionThinking) return;
      const cop = window.sys && window.sys.copilot;
      if (!cop || typeof cop.sendPrompt !== 'function') {
        this.companionStatusKind = 'warning';
        this.companionMessage = this.t('games.checkers.companion_unavailable');
        this.renderCompanionCard();
        return;
      }
      if (cop.configLoaded && !cop.canUse) {
        this.companionStatusKind = 'warning';
        this.companionMessage = this.t('games.checkers.companion_unavailable');
        this.renderCompanionCard();
        return;
      }
      // Never silently drop the turn if Compagnon is still finishing its previous reply: wait briefly!
      if (cop.isRunning) {
        if (queueRetries < 30) {
          this.companionStatusKind = 'normal';
          this.companionMessage = this.t('games.checkers.companion_waiting_queue');
          this.renderCompanionCard();
          if (this._companionQueueTimer) clearTimeout(this._companionQueueTimer);
          this._companionQueueTimer = setTimeout(() => {
            this._companionQueueTimer = null;
            this.triggerCompanionTurn(queueRetries + 1);
          }, 400);
        }
        return;
      }

      // Focus the Checkers window so `autonomous_app` matches `activeWindow.app_id === 'checkers'`
      if (window.WindowManager && this.win && typeof window.WindowManager.focusWindow === 'function') {
        window.WindowManager.focusWindow(this.win.id);
      }

      const legal = this.engine.getLegalMoves();
      if (legal.length === 0) return;

      const lastRec = this.engine.moveHistory[this.engine.moveHistory.length - 1];
      const movesCompact = legal.map(m => `${m.id} (${m.notation}${m.promotes ? ' K' : ''})`).join(', ');
      const sideLabel = this.engine.turn;
      const moveCountBefore = this.engine.moveHistory.length;
      const mandatoryNote = legal[0].isCapture ? 'MANDATORY CAPTURE ACTIVE! ' : '';
      const prompt = [
        `Checkers (${this.variant}) — your turn as ${sideLabel}.`,
        lastRec ? `Last move: ${lastRec.color} played ${lastRec.notation}.` : 'Opening move.',
        `${mandatoryNote}Legal move IDs: ${movesCompact}.`,
        `You MUST execute your move by calling app_checkers_play_move({ move: "<id>", commentary: "<1 concise sentence in user language>" }) where <id> is strictly one of: ${legal.map(m => m.id).join(', ')}. Do NOT only write a move in text.`
      ].join(' ');

      this.lastRejectedMove = null;
      this.companionStatusKind = 'normal';
      this.companionThinking = true;
      this.renderAll();

      try {
        await cop.sendPrompt(prompt);

        // Verify the move was actually committed on the board; if not, issue ONE corrective nudge!
        if (!this.engine.winner && this.engine.turn === sideLabel && this.engine.moveHistory.length === moveCountBefore && !cop.isRunning) {
          const freshLegal = this.engine.getLegalMoves();
          const freshIds = freshLegal.map(m => `${m.id} (${m.notation})`).join(', ');
          const nudge = this.lastRejectedMove
            ? `CORRECTION REQUIRED: Your previous move attempt "${this.lastRejectedMove.attempted}" was REJECTED (${this.lastRejectedMove.reason}). Call app_checkers_play_move({ move: "<id>", commentary: "<short note>" }) right now using strictly one legal ID from: ${freshIds}.`
            : `ACTION REQUIRED: No move was executed on the Checkers board (you only replied in text without invoking the tool). Call app_checkers_play_move({ move: "<id>", commentary: "<short note>" }) right now using strictly one legal ID from: ${freshIds}.`;
          await cop.sendPrompt(nudge);
        }

        // Still not played? Surface crystal-clear diagnostic in the Checkers panel
        if (!this.engine.winner && this.engine.turn === sideLabel && this.engine.moveHistory.length === moveCountBefore) {
          this.companionStatusKind = 'warning';
          this.companionMessage = this.lastRejectedMove
            ? this.t('games.checkers.companion_rejected_move', {
                attempted: this.lastRejectedMove.attempted || '?',
                reason: this.lastRejectedMove.reason || ''
              })
            : this.t('games.checkers.companion_did_not_play');
        }
      } finally {
        this.companionThinking = false;
        this.renderAll();
      }
    }

    async notifyCompanionGameOver(queueRetries = 0) {
      if (!this.engine.winner || this.mode !== 'vs_companion') return;
      const cop = window.sys && window.sys.copilot;
      if (!cop || typeof cop.sendPrompt !== 'function') return;
      if (cop.configLoaded && !cop.canUse) return;
      if (cop.isRunning) {
        if (queueRetries < 25) {
          setTimeout(() => this.notifyCompanionGameOver(queueRetries + 1), 400);
        }
        return;
      }

      const outcome = this.engine.winner === 'draw'
        ? 'draw'
        : (this.engine.winner === this.opponentColor ? 'won' : 'lost');
      const lastRec = this.engine.moveHistory[this.engine.moveHistory.length - 1];
      const msgKey = outcome === 'won'
        ? 'games.checkers.companion_gameover_won'
        : (outcome === 'lost' ? 'games.checkers.companion_gameover_lost' : 'games.checkers.companion_gameover_draw');
      this.companionStatusKind = 'victory';
      this.companionMessage = this.t(msgKey);
      this.renderCompanionCard();

      const prompt = [
        `Checkers (${this.variant}) GAME OVER!`,
        `Winner: ${this.engine.winner} (reason: ${this.engine.endReason || 'end'}).`,
        `Result for you (${this.opponentColor}): YOU ${outcome.toUpperCase()}.`,
        lastRec ? `Final move: ${lastRec.color} played ${lastRec.notation}.` : '',
        `React concisely in 1-2 friendly sentences in the user's language (do NOT call app_checkers_play_move).`
      ].filter(Boolean).join(' ');

      try {
        await cop.sendPrompt(prompt);
        const lastAsst = Array.isArray(cop.messages)
          ? [...cop.messages].reverse().find(m => m && m.role === 'assistant' && m.content)
          : null;
        if (lastAsst && lastAsst.content) {
          this.companionMessage = String(lastAsst.content).replace(/\s+/g, ' ').trim().slice(0, 220);
          this.renderCompanionCard();
        }
      } catch (e) {}
    }

    renderAll() {
      this.syncToolbar();
      this.renderBoard();
      this.renderStatusCard();
      this.renderCompanionCard();
      this.renderHistory();
    }

    syncToolbar() {
      if (this.el.modeSel) this.el.modeSel.value = this.mode;
      if (this.el.variantSel) this.el.variantSel.value = this.variant;
      if (this.el.sideSel) {
        this.el.sideSel.value = this.humanColor;
        this.el.sideSel.style.display = this.mode === 'pvp' ? 'none' : '';
      }
      if (this.el.levelSel) {
        this.el.levelSel.value = this.aiLevel;
        this.el.levelSel.style.display = this.mode === 'vs_local_ai' ? '' : 'none';
      }
      const showCompControls = this.mode === 'vs_companion';
      if (this.el.askCompBtn) {
        this.el.askCompBtn.style.display = showCompControls ? '' : 'none';
        this.el.askCompBtn.disabled = Boolean(this.engine.winner || this.companionThinking);
        this.el.askCompBtn.textContent = this.t('games.checkers.ask_companion_btn');
      }
      if (this.el.autoWrap) {
        this.el.autoWrap.style.display = showCompControls ? '' : 'none';
      }
      if (this.el.autoChk) this.el.autoChk.checked = this.autoCompanion;
      if (this.el.autoLbl) this.el.autoLbl.textContent = this.t('games.checkers.auto_companion');
      if (this.el.hintBtn) this.el.hintBtn.textContent = this.t('games.checkers.hint_btn');
      if (this.el.undoBtn) {
        this.el.undoBtn.textContent = this.t('games.checkers.undo_btn');
        this.el.undoBtn.disabled = this.engine.moveHistory.length === 0 || this.companionThinking;
      }
      if (this.el.flipBtn) this.el.flipBtn.textContent = this.t('games.checkers.flip_btn');
      if (this.el.coordsBtn) this.el.coordsBtn.textContent = this.t('games.checkers.coords_btn');
      if (this.el.newBtn) this.el.newBtn.textContent = this.t('games.checkers.new_game_btn');
      if (this.el.histTitle) this.el.histTitle.textContent = this.t('games.checkers.history_title');
      if (this.el.copyPdnBtn) this.el.copyPdnBtn.textContent = this.t('games.checkers.copy_pdn_btn');
    }

    renderBoard() {
      const grid = this.el.grid;
      if (!grid) return;

      const n = this.engine.size;
      grid.style.gridTemplateColumns = `repeat(${n}, 1fr)`;
      grid.style.gridTemplateRows = `repeat(${n}, 1fr)`;

      const legal = this.engine.winner ? [] : this.engine.getLegalMoves();
      const captureMandatory = legal.length > 0 && legal[0].isCapture;
      const mustCaptureFrom = new Set(captureMandatory ? legal.map(m => m.from) : []);
      const selM = this.selectedRC ? this.engine.rcToManoury(this.selectedRC[0], this.selectedRC[1]) : null;
      const targetMap = new Map();
      if (selM !== null) {
        for (const m of legal) {
          if (m.from === selM) targetMap.set(m.to, m.isCapture);
        }
      }

      const last = this.engine.lastMove;
      const hint = this.hintMove;

      const frag = document.createDocumentFragment();
      for (let vr = 0; vr < n; vr++) {
        for (let vc = 0; vc < n; vc++) {
          const r = this.flipped ? (n - 1 - vr) : vr;
          const c = this.flipped ? (n - 1 - vc) : vc;
          const dark = this.engine.isPlayableSquare(r, c);
          const cell = document.createElement('div');
          cell.className = `checkers-cell ${dark ? 'dark' : 'light'}`;

          if (dark) {
            const sq = this.engine.rcToManoury(r, c);
            cell.dataset.sq = String(sq);
            if (last && last.from === sq) cell.classList.add('last-from');
            if (last && last.to === sq) cell.classList.add('last-to');
            if (selM === sq) cell.classList.add('selected');
            if (hint && hint.from === sq) cell.classList.add('hint-from');
            if (hint && hint.to === sq) cell.classList.add('hint-to');
            if (this.isHumanTurn() && mustCaptureFrom.has(sq)) cell.classList.add('must-capture');
            if (targetMap.has(sq)) {
              cell.classList.add('legal-target');
              if (targetMap.get(sq)) cell.classList.add('legal-capture');
            }

            if (this.showCoords) {
              const numEl = document.createElement('span');
              numEl.className = 'checkers-sq-num';
              numEl.textContent = String(sq);
              cell.appendChild(numEl);
            }

            const p = this.engine.board[r][c];
            if (p !== 0) {
              const pieceEl = document.createElement('div');
              const pColor = p > 0 ? 'white' : 'black';
              const pKing = Math.abs(p) === 2 ? ' king' : '';
              pieceEl.className = `checkers-piece ${pColor}${pKing}`;
              cell.appendChild(pieceEl);
            }

            cell.addEventListener('click', () => this.onCellClick(r, c));
          }

          frag.appendChild(cell);
        }
      }

      grid.innerHTML = '';
      grid.appendChild(frag);
    }

    renderStatusCard() {
      if (!this.el.statusCard) return;
      const counts = this.engine.getPieceCounts();
      const legal = this.engine.winner ? [] : this.engine.getLegalMoves();
      const captureMandatory = legal.length > 0 && legal[0].isCapture;

      const turnText = this.engine.turn === 'white'
        ? this.t('games.checkers.turn_white')
        : this.t('games.checkers.turn_black');

      let endHtml = '';
      if (this.engine.winner) {
        const winKey = this.engine.winner === 'white'
          ? 'games.checkers.winner_white'
          : (this.engine.winner === 'black' ? 'games.checkers.winner_black' : 'games.checkers.winner_draw');
        const reasonKey = this.engine.endReason ? `games.checkers.reason_${this.engine.endReason}` : '';
        endHtml = `
          <div class="checkers-victory-banner">
            <div>${esc(this.t(winKey))}</div>
            ${reasonKey ? `<div style="font-size:0.74rem; font-weight:500; margin-top:2px; opacity:0.9;">${esc(this.t(reasonKey))}</div>` : ''}
          </div>
        `;
      }

      const capHtml = (!this.engine.winner && captureMandatory)
        ? `<div class="checkers-mandatory-badge">${esc(this.t('games.checkers.mandatory_capture', { count: legal.length }))}</div>`
        : '';

      this.el.statusCard.innerHTML = `
        <div class="checkers-turn-banner">
          <span class="checkers-turn-dot ${this.engine.turn}"></span>
          <span>${esc(turnText)}</span>
        </div>
        <div class="checkers-score-row">
          <div class="checkers-pill">⚪ ${esc(this.t('games.checkers.white_label'))}: ${counts.white.total}${counts.white.kings ? ` (👑${counts.white.kings})` : ''}</div>
          <div class="checkers-pill">⚫ ${esc(this.t('games.checkers.black_label'))}: ${counts.black.total}${counts.black.kings ? ` (👑${counts.black.kings})` : ''}</div>
        </div>
        ${capHtml}
        ${endHtml}
      `;
    }

    renderCompanionCard() {
      if (!this.el.companionCard) return;
      const cop = window.sys && window.sys.copilot;
      const needsFluentTip = this.mode === 'vs_companion' && cop && cop.autonomyLevel !== 'autonomous_app';
      const bodyText = this.companionThinking
        ? `⏳ ${this.t('games.checkers.companion_thinking')}`
        : (this.companionMessage || this.t('games.checkers.companion_ready'));

      const msgStyle = this.companionStatusKind === 'warning'
        ? 'color:#f59e0b; border-left:3px solid #f59e0b; padding-left:8px;'
        : (this.companionStatusKind === 'victory' ? 'color:#22c55e; font-weight:600;' : '');

      this.el.companionCard.innerHTML = `
        <div class="checkers-companion-header">
          <span>✨ ${esc(this.t('games.checkers.companion_panel_title'))}</span>
        </div>
        <div class="checkers-companion-msg" style="${msgStyle}">${esc(bodyText)}</div>
        ${needsFluentTip ? `
          <div class="checkers-autonomy-tip">
            <span>${esc(this.t('games.checkers.companion_autonomy_tip'))}</span>
            <button type="button" class="checkers-btn companion" id="chkEnableFluentBtn-${this.id}" style="align-self:flex-start;">
              ${esc(this.t('games.checkers.enable_fluent_mode_btn'))}
            </button>
          </div>
        ` : ''}
      `;

      const fluentBtn = document.getElementById(`chkEnableFluentBtn-${this.id}`);
      if (fluentBtn) {
        fluentBtn.addEventListener('click', () => this.enableFluentAutonomy());
      }
    }

    renderHistory() {
      const list = this.el.histList;
      if (!list) return;
      const hist = this.engine.moveHistory;
      if (hist.length === 0) {
        list.innerHTML = `<div style="font-size:0.76rem; color:var(--text-muted); padding:6px;">${esc(this.t('games.checkers.history_empty'))}</div>`;
        return;
      }

      const rows = [];
      for (let i = 0; i < hist.length; i += 2) {
        const num = Math.floor(i / 2) + 1;
        const w = hist[i];
        const b = hist[i + 1];
        rows.push(`
          <div class="checkers-history-row">
            <span style="color:var(--text-muted);">${num}.</span>
            <span>${esc(w ? w.notation : '')}${w && w.promotes ? '👑' : ''}</span>
            <span>${esc(b ? b.notation : '')}${b && b.promotes ? '👑' : ''}</span>
          </div>
        `);
      }
      list.innerHTML = rows.join('');
      list.scrollTop = list.scrollHeight;
    }

    buildAgentSnapshot(includeTacticalHint = false) {
      const legal = this.engine.winner ? [] : this.engine.getLegalMoves();
      const outcome = this.engine.winner
        ? (this.engine.winner === 'draw' ? 'draw' : (this.engine.winner === this.opponentColor ? 'won' : 'lost'))
        : null;
      const snap = {
        variant: this.variant,
        mode: this.mode,
        human_color: this.humanColor,
        companion_color: this.opponentColor,
        turn: this.engine.turn,
        move_count: this.engine.moveHistory.length,
        game_over: Boolean(this.engine.winner),
        winner: this.engine.winner,
        outcome_for_companion: outcome,
        end_reason: this.engine.endReason,
        last_rejected_move: this.lastRejectedMove,
        counts: this.engine.getPieceCounts(),
        pieces: this.engine.getPiecesList(),
        ascii_board: this.engine.toAsciiBoard(),
        last_move: this.engine.lastMove ? {
          notation: this.engine.lastMove.notation,
          from: this.engine.lastMove.from,
          to: this.engine.lastMove.to,
          captures: this.engine.lastMove.captures,
          promotes: this.engine.lastMove.promotes
        } : null,
        capture_mandatory: legal.length > 0 && legal[0].isCapture,
        legal_moves: legal.map(m => ({
          id: m.id,
          notation: m.notation,
          from: m.from,
          to: m.to,
          captures: m.captures,
          promotes: m.promotes
        })),
        recent_history: this.engine.moveHistory.slice(-10).map(h => `${h.turnNumber}.${h.color === 'white' ? 'W' : 'B'}:${h.notation}`),
        instruction_hint: 'Play directly in ONE call using app_checkers_play_move({ move: "<id or notation>", commentary: "<short tactical note>" }).'
      };
      if (includeTacticalHint && !this.engine.winner) {
        const best = this.engine.computeBestMove('medium');
        snap.tactical_eval_centipawns = this.engine.evaluateBoard();
        snap.suggested_move = best && best.move ? { id: best.move.id, notation: best.move.notation } : null;
      }
      return snap;
    }
  }

  class WebOSCheckersApp {
    constructor() {
      this.id = 'checkers';
      this.instances = new Map();
      this.counter = 0;
    }

    t(key, replacements) {
      const i18n = (window.sys && window.sys.i18n) || window.I18nEngine;
      if (i18n && typeof i18n.t === 'function') {
        return i18n.t(key, replacements);
      }
      return key;
    }

    open(options = {}) {
      // Reuse active instance by default so Compagnon & user stay on the same board
      const existing = this._getActiveInstance();
      if (existing && !options.forceNew) {
        if (window.WindowManager && existing.win && typeof window.WindowManager.focusWindow === 'function') {
          window.WindowManager.focusWindow(existing.win.id);
        }
        return existing;
      }
      this.counter++;
      const inst = new CheckersInstance(this, this.counter, options);
      this.instances.set(this.counter, inst);
      return inst;
    }

    removeInstance(id) {
      this.instances.delete(id);
    }

    _getActiveInstance() {
      if (this.instances.size === 0) return null;
      const wm = window.WindowManager;
      if (wm && wm.activeWindowId) {
        for (const inst of this.instances.values()) {
          if (inst.win && inst.win.id === wm.activeWindowId) return inst;
        }
      }
      return Array.from(this.instances.values()).pop();
    }

    // -------------------------------------------------------------------------
    // UNIVERSAL NATIVE WEBOSAPP AGENT CONTRACT (Compagnon-First)
    // -------------------------------------------------------------------------
    getAgentContext() {
      const inst = this._getActiveInstance();
      if (!inst) return null;
      return inst.buildAgentSnapshot(false);
    }

    getAgentTools() {
      return [
        {
          name: 'get_state',
          description: 'Reads the full Checkers board (ASCII + Manoury coordinates), all precomputed legal moves with IDs (m1, m2...), move history, and a tactical evaluation.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              include_hint: { type: 'boolean', description: 'If true, includes a local Minimax tactical suggestion' }
            }
          }
        },
        {
          name: 'play_move',
          description: 'Plays one legal Checkers move on the live board. Accepts a move ID ("m1"), Manoury notation ("32-28", "28x19x10"), or from/to squares, plus an optional short commentary displayed inside the game window.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              move: { type: 'string', description: 'Preferred: legal move ID (e.g. "m1") or official notation (e.g. "32-28" or "28x19x10")' },
              from: { type: 'string', description: 'Optional source square (Manoury number "32" or algebraic "c3") if move is omitted' },
              to: { type: 'string', description: 'Optional destination square (Manoury number "28" or algebraic "d4") if move is omitted' },
              commentary: { type: 'string', description: 'Optional short friendly/tactical remark shown inside the Checkers Companion bubble' }
            }
          }
        },
        {
          name: 'new_game',
          description: 'Starts a new Checkers game with optional variant ("10x10" or "8x8"), mode ("vs_companion", "vs_local_ai", "pvp"), player_color ("white" or "black"), and ai_level ("easy", "medium", "hard").',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              variant: { type: 'string', enum: ['10x10', '8x8'] },
              mode: { type: 'string', enum: ['vs_companion', 'vs_local_ai', 'pvp'] },
              player_color: { type: 'string', enum: ['white', 'black'] },
              ai_level: { type: 'string', enum: ['easy', 'medium', 'hard'] }
            }
          }
        },
        {
          name: 'undo_move',
          description: 'Undoes the last Checkers move (or last turn).',
          risk: 'mutate_app',
          parameters: { type: 'object', properties: {} }
        },
        {
          name: 'hint',
          description: 'Computes and highlights the best tactical move on the Checkers board (Coach mode).',
          risk: 'read',
          parameters: { type: 'object', properties: {} }
        }
      ];
    }

    executeAgentTool(name, args = {}) {
      const inst = this._getActiveInstance();
      if (!inst) {
        return { success: false, error: 'No open Checkers window. Launch "checkers" first via os_launch_app.' };
      }

      if (name === 'get_state') {
        return Object.assign({ success: true }, inst.buildAgentSnapshot(Boolean(args.include_hint)));
      }

      if (name === 'play_move') {
        if (inst.engine.winner) {
          const outcome = inst.engine.winner === 'draw'
            ? 'draw'
            : (inst.engine.winner === inst.opponentColor ? 'won' : 'lost');
          return {
            success: false,
            rejected: true,
            game_over: true,
            winner: inst.engine.winner,
            outcome_for_companion: outcome,
            end_reason: inst.engine.endReason,
            error: `Game is already over (winner: ${inst.engine.winner}, you ${outcome}). Do not call play_move.`
          };
        }
        if (args.color && String(args.color).toLowerCase() !== inst.engine.turn) {
          return {
            success: false,
            rejected: true,
            error: `Turn mismatch: it is currently ${inst.engine.turn}'s turn, not ${args.color}'s.`
          };
        }
        const res = inst.commitMove(args, {
          by: 'companion',
          commentary: args.commentary ? String(args.commentary) : ''
        });
        if (!res.success) {
          const attempted = String(args.move || (args.from && args.to ? `${args.from}-${args.to}` : '') || '');
          const legal = inst.engine.getLegalMoves();
          inst.lastRejectedMove = { attempted, reason: res.error };
          inst.companionStatusKind = 'warning';
          inst.companionMessage = inst.t('games.checkers.companion_rejected_move', {
            attempted: attempted || '?',
            reason: res.error
          });
          inst.renderCompanionCard();
          return {
            success: false,
            rejected: true,
            capture_mandatory: legal.length > 0 && legal[0].isCapture,
            error: res.error,
            legal_moves: legal.map(m => ({ id: m.id, notation: m.notation }))
          };
        }
        const snap = inst.buildAgentSnapshot(false);
        const out = Object.assign({
          success: true,
          played: {
            notation: res.move.notation,
            from: res.move.from,
            to: res.move.to,
            captures: res.move.captures,
            promotes: res.move.promotes
          }
        }, snap);
        if (snap.game_over) {
          out.game_over_notice = `GAME OVER! Winner: ${snap.winner} (${snap.end_reason || 'end'}). Outcome for you: ${snap.outcome_for_companion}.`;
        }
        return out;
      }

      if (name === 'new_game') {
        inst.resetGame(args);
        return Object.assign({ success: true }, inst.buildAgentSnapshot(false));
      }

      if (name === 'undo_move') {
        inst.undoTurn();
        return Object.assign({ success: true }, inst.buildAgentSnapshot(false));
      }

      if (name === 'hint') {
        const best = inst.engine.computeBestMove('medium');
        if (!best || !best.move) {
          return { success: false, error: 'No legal move available.' };
        }
        inst.hintMove = best.move;
        inst.renderBoard();
        return {
          success: true,
          hint: { id: best.move.id, notation: best.move.notation, from: best.move.from, to: best.move.to, captures: best.move.captures },
          eval_centipawns: best.score
        };
      }

      return { success: false, error: `Unknown checkers tool '${name}'.` };
    }
  }

  const checkersApp = new WebOSCheckersApp();
  window.CheckersApp = checkersApp;
  window.checkersApp = checkersApp;

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('checkers', checkersApp);
  }
})(window, document);
