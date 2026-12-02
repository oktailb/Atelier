/**
 * Atelier by GallusTech - Checkers / International Draughts Rules & Minimax Engine
 * Supports:
 *   - 10x10 International Draughts (flying kings, backward pawn captures, mandatory maximum capture rule)
 *   - 8x8 Classic Draughts / Checkers (single-step kings, forward pawn captures, mandatory capture)
 *   - Official Manoury square numbering (1..50 / 1..32) + algebraic notation (a1..j10)
 *   - LLM-friendly legal move list, ASCII board renderer, flexible move parser, and local Alpha-Beta AI
 */
(function (window) {
  'use strict';

  const WHITE_MAN = 1;
  const WHITE_KING = 2;
  const BLACK_MAN = -1;
  const BLACK_KING = -2;

  const DIRS = [
    [-1, -1],
    [-1, 1],
    [1, -1],
    [1, 1]
  ];

  function colorOf(piece) {
    if (piece > 0) return 'white';
    if (piece < 0) return 'black';
    return null;
  }

  function isKing(piece) {
    return piece === WHITE_KING || piece === BLACK_KING;
  }

  function opposite(color) {
    return color === 'white' ? 'black' : 'white';
  }

  class CheckersEngine {
    constructor(variant = '10x10') {
      this.reset(variant);
    }

    reset(variant = '10x10') {
      this.variant = (variant === '8x8') ? '8x8' : '10x10';
      this.size = this.variant === '8x8' ? 8 : 10;
      this.flyingKings = this.variant === '10x10';
      this.backwardPawnCapture = this.variant === '10x10';
      this.majorityCapture = this.variant === '10x10';

      this.board = this._createInitialBoard();
      this.turn = 'white';
      this.moveHistory = [];
      this.undoStack = [];
      this.halfMoveClock = 0; // Plies without capture or pawn move (draw at 80 plies = 40 full moves)
      this.positionCounts = new Map();
      this.winner = null; // 'white' | 'black' | 'draw' | null
      this.endReason = null;
      this.lastMove = null;
      this._recordPosition();
    }

    _createInitialBoard() {
      const n = this.size;
      const rowsPerSide = n === 10 ? 4 : 3;
      const grid = Array.from({ length: n }, () => new Array(n).fill(0));
      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          if (!this.isPlayableSquare(r, c)) continue;
          if (r < rowsPerSide) grid[r][c] = BLACK_MAN;
          else if (r >= n - rowsPerSide) grid[r][c] = WHITE_MAN;
        }
      }
      return grid;
    }

    isPlayableSquare(r, c) {
      if (r < 0 || c < 0 || r >= this.size || c >= this.size) return false;
      return ((r + c) % 2) === 1;
    }

    /**
     * Converts (r, c) on a dark square to official Manoury square number (1..50 for 10x10, 1..32 for 8x8).
     */
    rcToManoury(r, c) {
      if (!this.isPlayableSquare(r, c)) return null;
      const perRow = this.size / 2;
      return r * perRow + Math.floor(c / 2) + 1;
    }

    /**
     * Converts official Manoury square number to [r, c].
     */
    manouryToRC(num) {
      const sq = parseInt(num, 10);
      const maxSq = (this.size * this.size) / 2;
      if (!Number.isFinite(sq) || sq < 1 || sq > maxSq) return null;
      const perRow = this.size / 2;
      const zero = sq - 1;
      const r = Math.floor(zero / perRow);
      const idxInRow = zero % perRow;
      const c = (r % 2 === 0) ? (idxInRow * 2 + 1) : (idxInRow * 2);
      return [r, c];
    }

    rcToAlgebraic(r, c) {
      if (r < 0 || c < 0 || r >= this.size || c >= this.size) return '';
      const colChar = String.fromCharCode(97 + c); // a..j
      const rowNum = this.size - r; // bottom row = 1, top row = size
      return `${colChar}${rowNum}`;
    }

    algebraicToRC(str) {
      const m = /^([a-j])(\d{1,2})$/i.exec(String(str || '').trim());
      if (!m) return null;
      const c = m[1].toLowerCase().charCodeAt(0) - 97;
      const rowNum = parseInt(m[2], 10);
      const r = this.size - rowNum;
      if (!this.isPlayableSquare(r, c)) return null;
      return [r, c];
    }

    parseSquare(token) {
      if (token == null) return null;
      if (typeof token === 'number' && Number.isInteger(token)) {
        return this.manouryToRC(token);
      }
      const s = String(token).trim();
      if (/^\d{1,2}$/.test(s)) {
        return this.manouryToRC(parseInt(s, 10));
      }
      return this.algebraicToRC(s);
    }

    _cloneBoard(board = this.board) {
      return board.map(row => row.slice());
    }

    _positionKey(board = this.board, turn = this.turn) {
      let out = turn === 'white' ? 'W:' : 'B:';
      for (let r = 0; r < this.size; r++) {
        for (let c = 0; c < this.size; c++) {
          if (this.isPlayableSquare(r, c)) {
            const p = board[r][c];
            out += p === 0 ? '.' : (p === 1 ? 'w' : (p === 2 ? 'W' : (p === -1 ? 'b' : 'B')));
          }
        }
      }
      return out;
    }

    _recordPosition() {
      const k = this._positionKey();
      this.positionCounts.set(k, (this.positionCounts.get(k) || 0) + 1);
    }

    /**
     * Generates all legal moves for `color` on `board`, applying mandatory capture & majority capture rules.
     */
    getLegalMoves(color = this.turn, board = this.board) {
      const captures = [];
      const quiets = [];

      for (let r = 0; r < this.size; r++) {
        for (let c = 0; c < this.size; c++) {
          const piece = board[r][c];
          if (colorOf(piece) !== color) continue;
          const pieceCaps = this._findCapturesFrom(board, r, c, piece, [[r, c]], [], new Set());
          if (pieceCaps.length > 0) {
            for (const cap of pieceCaps) captures.push(cap);
          } else if (captures.length === 0) {
            const pieceQuiets = this._findQuietMovesFrom(board, r, c, piece);
            for (const q of pieceQuiets) quiets.push(q);
          }
        }
      }

      let rawMoves = [];
      if (captures.length > 0) {
        if (this.majorityCapture) {
          let maxCap = 0;
          for (const m of captures) {
            if (m.capturesRC.length > maxCap) maxCap = m.capturesRC.length;
          }
          rawMoves = captures.filter(m => m.capturesRC.length === maxCap);
        } else {
          rawMoves = captures;
        }
      } else {
        rawMoves = quiets;
      }

      // Deduplicate identical (from, path, captures) sequences and assign deterministic IDs
      const seen = new Set();
      const formatted = [];
      for (const m of rawMoves) {
        const pathManoury = m.pathRC.map(([rr, cc]) => this.rcToManoury(rr, cc));
        const capManoury = m.capturesRC.map(([rr, cc]) => this.rcToManoury(rr, cc));
        const sig = `${pathManoury.join('x')}|${capManoury.slice().sort((a, b) => a - b).join(',')}`;
        if (seen.has(sig)) continue;
        seen.add(sig);

        const fromRC = m.pathRC[0];
        const toRC = m.pathRC[m.pathRC.length - 1];
        const fromM = pathManoury[0];
        const toM = pathManoury[pathManoury.length - 1];
        const piece = board[fromRC[0]][fromRC[1]];
        const promotes = !isKing(piece) && (
          (color === 'white' && toRC[0] === 0) ||
          (color === 'black' && toRC[0] === this.size - 1)
        );
        const sep = m.capturesRC.length > 0 ? 'x' : '-';
        const notation = m.capturesRC.length > 0
          ? pathManoury.join('x')
          : `${fromM}${sep}${toM}`;

        formatted.push({
          id: `m${formatted.length + 1}`,
          from: fromM,
          to: toM,
          fromRC,
          toRC,
          fromAlg: this.rcToAlgebraic(fromRC[0], fromRC[1]),
          toAlg: this.rcToAlgebraic(toRC[0], toRC[1]),
          path: pathManoury,
          pathRC: m.pathRC,
          captures: capManoury,
          capturesRC: m.capturesRC,
          isCapture: m.capturesRC.length > 0,
          promotes,
          notation
        });
      }

      return formatted;
    }

    _findQuietMovesFrom(board, r, c, piece) {
      const moves = [];
      const col = colorOf(piece);
      if (isKing(piece)) {
        for (const [dr, dc] of DIRS) {
          let nr = r + dr;
          let nc = c + dc;
          while (this.isPlayableSquare(nr, nc) && board[nr][nc] === 0) {
            moves.push({ pathRC: [[r, c], [nr, nc]], capturesRC: [] });
            if (!this.flyingKings) break;
            nr += dr;
            nc += dc;
          }
        }
      } else {
        const forwardDr = col === 'white' ? -1 : 1;
        for (const dc of [-1, 1]) {
          const nr = r + forwardDr;
          const nc = c + dc;
          if (this.isPlayableSquare(nr, nc) && board[nr][nc] === 0) {
            moves.push({ pathRC: [[r, c], [nr, nc]], capturesRC: [] });
          }
        }
      }
      return moves;
    }

    _findCapturesFrom(board, r, c, piece, pathRC, capturesRC, capturedKeys) {
      const col = colorOf(piece);
      const enemy = opposite(col);
      const results = [];

      if (isKing(piece) && this.flyingKings) {
        // Flying king capture (International Draughts): slide to an enemy piece, land on any empty square beyond it
        for (const [dr, dc] of DIRS) {
          let nr = r + dr;
          let nc = c + dc;
          while (this.isPlayableSquare(nr, nc) && board[nr][nc] === 0) {
            nr += dr;
            nc += dc;
          }
          if (!this.isPlayableSquare(nr, nc)) continue;
          const target = board[nr][nc];
          const key = `${nr},${nc}`;
          if (colorOf(target) !== enemy || capturedKeys.has(key)) continue;

          // Land on any empty square beyond the captured piece
          let lr = nr + dr;
          let lc = nc + dc;
          while (this.isPlayableSquare(lr, lc) && board[lr][lc] === 0) {
            const nextBoard = this._cloneBoard(board);
            nextBoard[r][c] = 0;
            nextBoard[lr][lc] = piece;
            // In International Draughts, captured pieces remain on the board as obstacles until end of sequence,
            // so we keep `target` on `nextBoard[nr][nc]` while marking `key` in `capturedKeys`.
            const nextCaptured = new Set(capturedKeys);
            nextCaptured.add(key);
            const nextPath = pathRC.concat([[lr, lc]]);
            const nextCaps = capturesRC.concat([[nr, nc]]);

            const continuations = this._findCapturesFrom(nextBoard, lr, lc, piece, nextPath, nextCaps, nextCaptured);
            if (continuations.length > 0) {
              for (const cont of continuations) results.push(cont);
            } else {
              results.push({ pathRC: nextPath, capturesRC: nextCaps });
            }
            lr += dr;
            lc += dc;
          }
        }
      } else {
        // Man (or 8x8 short king) capture
        const allowedDirs = isKing(piece) || this.backwardPawnCapture
          ? DIRS
          : (col === 'white' ? [[-1, -1], [-1, 1]] : [[1, -1], [1, 1]]);

        for (const [dr, dc] of allowedDirs) {
          const mr = r + dr;
          const mc = c + dc;
          const lr = r + dr * 2;
          const lc = c + dc * 2;
          if (!this.isPlayableSquare(lr, lc)) continue;
          const target = board[mr][mc];
          const key = `${mr},${mc}`;
          if (colorOf(target) !== enemy || capturedKeys.has(key)) continue;
          if (board[lr][lc] !== 0) continue;

          const nextBoard = this._cloneBoard(board);
          nextBoard[r][c] = 0;
          nextBoard[lr][lc] = piece;
          const nextCaptured = new Set(capturedKeys);
          nextCaptured.add(key);
          const nextPath = pathRC.concat([[lr, lc]]);
          const nextCaps = capturesRC.concat([[mr, mc]]);

          // In 8x8 draughts, reaching the king row stops the turn immediately
          const hitsKingRow8x8 = (this.variant === '8x8' && !isKing(piece) &&
            ((col === 'white' && lr === 0) || (col === 'black' && lr === this.size - 1)));

          if (hitsKingRow8x8) {
            results.push({ pathRC: nextPath, capturesRC: nextCaps });
          } else {
            const continuations = this._findCapturesFrom(nextBoard, lr, lc, piece, nextPath, nextCaps, nextCaptured);
            if (continuations.length > 0) {
              for (const cont of continuations) results.push(cont);
            } else {
              results.push({ pathRC: nextPath, capturesRC: nextCaps });
            }
          }
        }
      }

      return results;
    }

    /**
     * Resolves a flexible move specification from an LLM or UI against the current legal moves.
     * Supports: "m2", 2, "32-28", "32x21x12", { move: "m2" }, { from: 32, to: 28 }, { from: "c3", to: "d4" }.
     */
    resolveMove(spec) {
      const legal = this.getLegalMoves();
      if (legal.length === 0) return { move: null, error: 'No legal moves available.' };

      if (spec && typeof spec === 'object' && spec.id && !spec.from && !spec.to) {
        spec = spec.id;
      }

      // String or number shorthand
      if (typeof spec === 'string' || typeof spec === 'number') {
        const raw = String(spec).trim();
        // Match move ID: "m3", "M3", "m3:18-23", "m3 (18-23)"
        const idMatch = /^m(\d+)(?:$|[\s:(\-])/i.exec(raw);
        if (idMatch) {
          const found = legal.find(m => m.id.toLowerCase() === `m${idMatch[1]}`);
          if (found) return { move: found };
        }
        // Match exact notation: "32-28", "28x19x10", stripping optional "(K)" / "👑" promotion suffix
        const norm = raw.toLowerCase()
          .replace(/\(k\)|👑/gi, '')
          .replace(/^m\d+\s*:\s*/i, '')
          .replace(/\s+/g, '')
          .replace(/->|→|to/g, '-')
          .replace(/×/g, 'x');
        const exact = legal.find(m => m.notation.toLowerCase() === norm);
        if (exact) return { move: exact };

        // Match first->last notation like "28x10" or "28-10" or "c3-d4"
        const parts = norm.split(/[-x]/).filter(Boolean);
        if (parts.length >= 2) {
          const fromRC = this.parseSquare(parts[0]);
          const toRC = this.parseSquare(parts[parts.length - 1]);
          if (fromRC && toRC) {
            const fromM = this.rcToManoury(fromRC[0], fromRC[1]);
            const toM = this.rcToManoury(toRC[0], toRC[1]);
            const byEndpoints = legal.filter(m => m.from === fromM && m.to === toM);
            if (byEndpoints.length === 1) return { move: byEndpoints[0] };
            if (byEndpoints.length > 1) {
              // Match intermediate squares if provided
              const fullPath = parts.map(p => {
                const rc = this.parseSquare(p);
                return rc ? this.rcToManoury(rc[0], rc[1]) : null;
              });
              const pathMatch = byEndpoints.find(m => m.path.join(',') === fullPath.join(','));
              return { move: pathMatch || byEndpoints[0] };
            }
          }
        }
        return {
          move: null,
          error: `Illegal or unrecognized move '${raw}'. Choose one of: ${legal.map(m => `${m.id} (${m.notation})`).join(', ')}`
        };
      }

      // Object form: { move?, move_id?, notation?, from?, to? }
      if (spec && typeof spec === 'object') {
        const direct = spec.move || spec.move_id || spec.notation;
        if (direct !== undefined && direct !== null && String(direct).trim() !== '') {
          return this.resolveMove(String(direct));
        }
        if (spec.from !== undefined && spec.to !== undefined) {
          const fromRC = this.parseSquare(spec.from);
          const toRC = this.parseSquare(spec.to);
          if (!fromRC || !toRC) {
            return { move: null, error: `Invalid square coordinate (from='${spec.from}', to='${spec.to}').` };
          }
          const fromM = this.rcToManoury(fromRC[0], fromRC[1]);
          const toM = this.rcToManoury(toRC[0], toRC[1]);
          const matches = legal.filter(m => m.from === fromM && m.to === toM);
          if (matches.length > 0) return { move: matches[0] };
          return {
            move: null,
            error: `Move ${fromM} -> ${toM} is not legal right now. Legal moves: ${legal.map(m => `${m.id} (${m.notation})`).join(', ')}`
          };
        }
      }

      return { move: null, error: 'Missing move parameter.' };
    }

    /**
     * Applies a legal move (resolved via `resolveMove`), updates history, promotion, and game-over state.
     */
    applyMove(spec, meta = {}) {
      if (this.winner) {
        return { success: false, error: `Game is already over (winner: ${this.winner}).` };
      }

      const resolved = (spec && spec.pathRC && spec.from && spec.to)
        ? { move: spec }
        : this.resolveMove(spec);
      if (!resolved.move) {
        return { success: false, error: resolved.error };
      }

      const move = resolved.move;
      // Save undo snapshot
      this.undoStack.push({
        board: this._cloneBoard(),
        turn: this.turn,
        halfMoveClock: this.halfMoveClock,
        winner: this.winner,
        endReason: this.endReason,
        lastMove: this.lastMove,
        positionKey: this._positionKey()
      });

      const [fr, fc] = move.fromRC;
      const [tr, tc] = move.toRC;
      const piece = this.board[fr][fc];
      const movingColor = this.turn;

      this.board[fr][fc] = 0;
      for (const [cr, cc] of move.capturesRC) {
        this.board[cr][cc] = 0;
      }

      let finalPiece = piece;
      if (move.promotes) {
        finalPiece = movingColor === 'white' ? WHITE_KING : BLACK_KING;
      }
      this.board[tr][tc] = finalPiece;

      if (move.isCapture || !isKing(piece)) {
        this.halfMoveClock = 0;
      } else {
        this.halfMoveClock++;
      }

      const record = {
        ply: this.moveHistory.length + 1,
        turnNumber: Math.floor(this.moveHistory.length / 2) + 1,
        color: movingColor,
        notation: move.notation,
        from: move.from,
        to: move.to,
        path: move.path,
        captures: move.captures,
        promotes: move.promotes,
        by: meta.by || 'player',
        commentary: meta.commentary ? String(meta.commentary).slice(0, 320) : ''
      };
      this.moveHistory.push(record);
      this.lastMove = move;
      this.turn = opposite(movingColor);
      this._recordPosition();

      // Check victory / draw conditions
      const nextLegal = this.getLegalMoves(this.turn);
      const counts = this.getPieceCounts();
      if (nextLegal.length === 0) {
        this.winner = movingColor;
        this.endReason = (counts[this.turn].total === 0) ? 'no_pieces' : 'no_moves';
      } else if (this.halfMoveClock >= 80) {
        this.winner = 'draw';
        this.endReason = 'forty_moves';
      } else if ((this.positionCounts.get(this._positionKey()) || 0) >= 3) {
        this.winner = 'draw';
        this.endReason = 'repetition';
      }

      return { success: true, move, record };
    }

    undo() {
      if (this.undoStack.length === 0) return false;
      const currentKey = this._positionKey();
      const cnt = this.positionCounts.get(currentKey) || 0;
      if (cnt <= 1) this.positionCounts.delete(currentKey);
      else this.positionCounts.set(currentKey, cnt - 1);

      const snap = this.undoStack.pop();
      this.board = snap.board;
      this.turn = snap.turn;
      this.halfMoveClock = snap.halfMoveClock;
      this.winner = snap.winner;
      this.endReason = snap.endReason;
      this.lastMove = snap.lastMove;
      this.moveHistory.pop();
      return true;
    }

    getPieceCounts(board = this.board) {
      const res = {
        white: { men: 0, kings: 0, total: 0 },
        black: { men: 0, kings: 0, total: 0 }
      };
      for (let r = 0; r < this.size; r++) {
        for (let c = 0; c < this.size; c++) {
          const p = board[r][c];
          if (p === WHITE_MAN) { res.white.men++; res.white.total++; }
          else if (p === WHITE_KING) { res.white.kings++; res.white.total++; }
          else if (p === BLACK_MAN) { res.black.men++; res.black.total++; }
          else if (p === BLACK_KING) { res.black.kings++; res.black.total++; }
        }
      }
      return res;
    }

    getPiecesList() {
      const white = [];
      const black = [];
      for (let r = 0; r < this.size; r++) {
        for (let c = 0; c < this.size; c++) {
          const p = this.board[r][c];
          if (p === 0) continue;
          const sq = this.rcToManoury(r, c);
          const tag = isKing(p) ? `K${sq}` : `${sq}`;
          if (p > 0) white.push(tag);
          else black.push(tag);
        }
      }
      return { white, black };
    }

    /**
     * Compact, LLM-legible ASCII board with row/column axes and Manoury range hints.
     * Legend: w=white man, W=white king, b=black man, B=black king, .=empty dark square
     */
    toAsciiBoard() {
      const n = this.size;
      const cols = Array.from({ length: n }, (_, i) => String.fromCharCode(97 + i)).join(' ');
      const lines = [`    ${cols}`];
      for (let r = 0; r < n; r++) {
        const rowNum = String(n - r).padStart(2, ' ');
        const cells = [];
        for (let c = 0; c < n; c++) {
          if (!this.isPlayableSquare(r, c)) {
            cells.push(' ');
          } else {
            const p = this.board[r][c];
            cells.push(p === 0 ? '.' : (p === WHITE_MAN ? 'w' : (p === WHITE_KING ? 'W' : (p === BLACK_MAN ? 'b' : 'B'))));
          }
        }
        const firstSq = r * (n / 2) + 1;
        const lastSq = (r + 1) * (n / 2);
        lines.push(`${rowNum} |${cells.join(' ')}| (${firstSq}-${lastSq})`);
      }
      return lines.join('\n');
    }

    exportPDN() {
      const lines = [
        `[GameType "${this.variant === '10x10' ? '20' : '21'}"]`,
        `[Variant "${this.variant}"]`,
        `[Result "${this.winner === 'white' ? '2-0' : (this.winner === 'black' ? '0-2' : (this.winner === 'draw' ? '1-1' : '*'))}"]`,
        ''
      ];
      const tokens = [];
      for (let i = 0; i < this.moveHistory.length; i += 2) {
        const num = Math.floor(i / 2) + 1;
        const w = this.moveHistory[i];
        const b = this.moveHistory[i + 1];
        tokens.push(b ? `${num}. ${w.notation} ${b.notation}` : `${num}. ${w.notation}`);
      }
      lines.push(tokens.join(' '));
      return lines.join('\n');
    }

    // -------------------------------------------------------------------------
    // LOCAL ALPHA-BETA MINIMAX ENGINE (for Local AI mode & Coach Hints)
    // -------------------------------------------------------------------------
    _applyMoveOnBoard(board, move, color) {
      const next = this._cloneBoard(board);
      const [fr, fc] = move.fromRC;
      const [tr, tc] = move.toRC;
      let p = next[fr][fc];
      next[fr][fc] = 0;
      for (const [cr, cc] of move.capturesRC) next[cr][cc] = 0;
      if (move.promotes) p = color === 'white' ? WHITE_KING : BLACK_KING;
      next[tr][tc] = p;
      return next;
    }

    evaluateBoard(board = this.board) {
      let score = 0; // positive favors white, negative favors black
      const n = this.size;
      const centerMin = Math.floor(n / 2) - 2;
      const centerMax = Math.floor(n / 2) + 1;
      const kingVal = this.flyingKings ? 340 : 210;

      for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
          const p = board[r][c];
          if (p === 0) continue;
          const isCenter = (r >= centerMin && r <= centerMax && c >= centerMin && c <= centerMax);
          const isEdge = (c === 0 || c === n - 1);

          if (p === WHITE_MAN) {
            const advance = (n - 1 - r) * 6;
            const backRow = (r === n - 1) ? 14 : 0;
            score += 100 + advance + backRow + (isCenter ? 14 : 0) + (isEdge ? 4 : 0);
          } else if (p === WHITE_KING) {
            score += kingVal + (isCenter ? 22 : 0);
          } else if (p === BLACK_MAN) {
            const advance = r * 6;
            const backRow = (r === 0) ? 14 : 0;
            score -= 100 + advance + backRow + (isCenter ? 14 : 0) + (isEdge ? 4 : 0);
          } else if (p === BLACK_KING) {
            score -= kingVal + (isCenter ? 22 : 0);
          }
        }
      }
      return score;
    }

    computeBestMove(level = 'medium') {
      const legal = this.getLegalMoves(this.turn);
      if (legal.length === 0) return null;
      if (legal.length === 1) return { move: legal[0], score: this.evaluateBoard() };

      const depth = level === 'easy' ? 2 : (level === 'hard' ? 5 : 4);
      const maximizing = this.turn === 'white';
      let bestMove = legal[0];
      let bestScore = maximizing ? -Infinity : Infinity;
      const deadline = Date.now() + (level === 'hard' ? 950 : 450);

      // Move ordering: captures and promotions first for faster alpha-beta pruning
      const ordered = legal.slice().sort((a, b) => {
        const wa = (a.captures.length * 100) + (a.promotes ? 50 : 0);
        const wb = (b.captures.length * 100) + (b.promotes ? 50 : 0);
        return wb - wa;
      });

      const alphabeta = (board, d, alpha, beta, side) => {
        if (d <= 0 || Date.now() > deadline) {
          return this.evaluateBoard(board);
        }
        const moves = this.getLegalMoves(side, board);
        if (moves.length === 0) {
          return side === 'white' ? (-100000 - d) : (100000 + d);
        }
        if (side === 'white') {
          let val = -Infinity;
          for (const mv of moves) {
            const nb = this._applyMoveOnBoard(board, mv, side);
            val = Math.max(val, alphabeta(nb, d - 1, alpha, beta, 'black'));
            alpha = Math.max(alpha, val);
            if (alpha >= beta) break;
          }
          return val;
        } else {
          let val = Infinity;
          for (const mv of moves) {
            const nb = this._applyMoveOnBoard(board, mv, side);
            val = Math.min(val, alphabeta(nb, d - 1, alpha, beta, 'white'));
            beta = Math.min(beta, val);
            if (alpha >= beta) break;
          }
          return val;
        }
      };

      const scored = [];
      for (const mv of ordered) {
        const nb = this._applyMoveOnBoard(this.board, mv, this.turn);
        const sc = alphabeta(nb, depth - 1, -Infinity, Infinity, opposite(this.turn));
        scored.push({ move: mv, score: sc });
        if (maximizing ? sc > bestScore : sc < bestScore) {
          bestScore = sc;
          bestMove = mv;
        }
      }

      // Slight variety on easy mode so games feel organic
      if (level === 'easy' && scored.length > 1) {
        scored.sort((a, b) => maximizing ? (b.score - a.score) : (a.score - b.score));
        const pool = scored.slice(0, Math.min(3, scored.length));
        const picked = pool[Math.floor(Math.random() * pool.length)];
        return picked;
      }

      return { move: bestMove, score: bestScore };
    }
  }

  window.CheckersEngine = CheckersEngine;
})(window);
