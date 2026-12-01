/**
 * Atelier by GallusTech - Phase H (Lot 3): Time Machine & Visual Diff Module (`apps/explorer/scripts/explorer-timemachine.js`)
 *
 * Provides:
 *   - Pure-JS line-by-line text/code diff engine (`computeLineDiff`) with common prefix/suffix trimming & LCS
 *   - Visual Diff Modal: unified line-numbered diff (+ / - highlights, changes-only filter)
 *   - Interactive Before / After image slider comparator (mouse, touch, and keyboard range input)
 *   - Named Snapshot creation modal (label + revision note) for files and entire folders
 *
 * Uses `window.sys.api` exclusively and `apps/explorer/locales/{fr,en,ja}.json` for all UI strings.
 */
(function (window, document) {
  'use strict';

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function t(inst, key, params) {
    if (inst && typeof inst.t === 'function') return inst.t(key, params);
    if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
      return window.I18nEngine.t(key, params);
    }
    return key;
  }

  /**
   * Computes a deterministic line-by-line diff between `oldText` and `newText`.
   * Returns `{ ops: [{ type: 'same'|'add'|'del', oldLine, newLine, text }], stats: { added, removed, unchanged } }`.
   */
  function computeLineDiff(oldText, newText) {
    const a = String(oldText == null ? '' : oldText).replace(/\r\n/g, '\n').split('\n');
    const b = String(newText == null ? '' : newText).replace(/\r\n/g, '\n').split('\n');

    // Trim identical prefix and suffix to keep LCS matrix tiny and instantaneous
    let start = 0;
    const minLen = Math.min(a.length, b.length);
    while (start < minLen && a[start] === b[start]) start++;

    let endA = a.length - 1;
    let endB = b.length - 1;
    while (endA >= start && endB >= start && a[endA] === b[endB]) {
      endA--;
      endB--;
    }

    const ops = [];
    let added = 0;
    let removed = 0;
    let unchanged = 0;

    for (let i = 0; i < start; i++) {
      ops.push({ type: 'same', oldLine: i + 1, newLine: i + 1, text: a[i] });
      unchanged++;
    }

    const midA = a.slice(start, endA + 1);
    const midB = b.slice(start, endB + 1);
    const n = midA.length;
    const m = midB.length;

    if (n === 0 && m > 0) {
      for (let j = 0; j < m; j++) {
        ops.push({ type: 'add', oldLine: null, newLine: start + j + 1, text: midB[j] });
        added++;
      }
    } else if (m === 0 && n > 0) {
      for (let i = 0; i < n; i++) {
        ops.push({ type: 'del', oldLine: start + i + 1, newLine: null, text: midA[i] });
        removed++;
      }
    } else if (n > 0 && m > 0) {
      // Exact LCS when matrix <= 250k cells (~500x500 changed lines); block fallback for gigantic diffs
      if (n * m <= 250000) {
        const dp = new Array(n + 1);
        for (let i = 0; i <= n; i++) dp[i] = new Int32Array(m + 1);
        for (let i = n - 1; i >= 0; i--) {
          for (let j = m - 1; j >= 0; j--) {
            if (midA[i] === midB[j]) {
              dp[i][j] = dp[i + 1][j + 1] + 1;
            } else {
              dp[i][j] = dp[i + 1][j] >= dp[i][j + 1] ? dp[i + 1][j] : dp[i][j + 1];
            }
          }
        }
        let i = 0;
        let j = 0;
        while (i < n && j < m) {
          if (midA[i] === midB[j]) {
            ops.push({ type: 'same', oldLine: start + i + 1, newLine: start + j + 1, text: midA[i] });
            unchanged++;
            i++;
            j++;
          } else if (dp[i + 1][j] >= dp[i][j + 1]) {
            ops.push({ type: 'del', oldLine: start + i + 1, newLine: null, text: midA[i] });
            removed++;
            i++;
          } else {
            ops.push({ type: 'add', oldLine: null, newLine: start + j + 1, text: midB[j] });
            added++;
            j++;
          }
        }
        while (i < n) {
          ops.push({ type: 'del', oldLine: start + i + 1, newLine: null, text: midA[i] });
          removed++;
          i++;
        }
        while (j < m) {
          ops.push({ type: 'add', oldLine: null, newLine: start + j + 1, text: midB[j] });
          added++;
          j++;
        }
      } else {
        for (let i = 0; i < n; i++) {
          ops.push({ type: 'del', oldLine: start + i + 1, newLine: null, text: midA[i] });
          removed++;
        }
        for (let j = 0; j < m; j++) {
          ops.push({ type: 'add', oldLine: null, newLine: start + j + 1, text: midB[j] });
          added++;
        }
      }
    }

    const tailLen = a.length - 1 - endA;
    for (let k = 0; k < tailLen; k++) {
      ops.push({
        type: 'same',
        oldLine: endA + 1 + k + 1,
        newLine: endB + 1 + k + 1,
        text: a[endA + 1 + k]
      });
      unchanged++;
    }

    return { ops, stats: { added, removed, unchanged } };
  }

  function renderTextDiffHtml(inst, diffData, changesOnly = false) {
    const computed = computeLineDiff(diffData.old_text || '', diffData.current_text || '');
    const rows = changesOnly ? computed.ops.filter(o => o.type !== 'same') : computed.ops;

    const rowsHtml = rows.length === 0
      ? `<div class="tm-diff-identical">✅ ${esc(t(inst, 'explorer.tm_diff_identical'))}</div>`
      : `<table class="tm-diff-table"><tbody>${rows.map(o => {
          const mark = o.type === 'add' ? '+' : (o.type === 'del' ? '-' : ' ');
          return `<tr class="tm-diff-row tm-diff-${o.type}">
            <td class="tm-diff-ln">${o.oldLine != null ? o.oldLine : ''}</td>
            <td class="tm-diff-ln">${o.newLine != null ? o.newLine : ''}</td>
            <td class="tm-diff-sign">${mark}</td>
            <td class="tm-diff-code"><code>${esc(o.text)}</code></td>
          </tr>`;
        }).join('')}</tbody></table>`;

    return {
      stats: computed.stats,
      html: rowsHtml
    };
  }

  function renderImageComparatorHtml(inst, diffData) {
    return `
      <div class="tm-img-compare-wrap">
        <div class="tm-img-stage" id="tmImgStage">
          <img class="tm-img-after" src="${esc(diffData.current_data_url)}" alt="${esc(t(inst, 'explorer.tm_diff_after'))}" draggable="false" />
          <div class="tm-img-before-layer" id="tmImgBeforeLayer" style="clip-path:inset(0 50% 0 0);">
            <img class="tm-img-before" src="${esc(diffData.old_data_url)}" alt="${esc(t(inst, 'explorer.tm_diff_before'))}" draggable="false" />
          </div>
          <div class="tm-img-divider" id="tmImgDivider" style="left:50%;">
            <span class="tm-img-handle">⇄</span>
          </div>
          <span class="tm-img-badge tm-img-badge-left">${esc(t(inst, 'explorer.tm_diff_before'))}</span>
          <span class="tm-img-badge tm-img-badge-right">${esc(t(inst, 'explorer.tm_diff_after'))}</span>
        </div>
        <div class="tm-img-slider-row">
          <span>${esc(t(inst, 'explorer.tm_diff_before'))}</span>
          <input type="range" id="tmImgSlider" class="tm-img-slider" min="0" max="100" value="50" />
          <span>${esc(t(inst, 'explorer.tm_diff_after'))}</span>
        </div>
      </div>`;
  }

  function bindImageComparatorEvents(modalEl) {
    const stage = modalEl.querySelector('#tmImgStage');
    const beforeLayer = modalEl.querySelector('#tmImgBeforeLayer');
    const divider = modalEl.querySelector('#tmImgDivider');
    const slider = modalEl.querySelector('#tmImgSlider');
    if (!stage || !beforeLayer || !divider || !slider) return;

    const applyPct = (pct) => {
      const clamped = Math.max(0, Math.min(100, Number(pct) || 50));
      beforeLayer.style.clipPath = `inset(0 ${100 - clamped}% 0 0)`;
      divider.style.left = `${clamped}%`;
      slider.value = String(Math.round(clamped));
    };

    slider.addEventListener('input', () => applyPct(slider.value));

    let dragging = false;
    const updateFromClientX = (clientX) => {
      const rect = stage.getBoundingClientRect();
      if (!rect.width) return;
      const pct = ((clientX - rect.left) / rect.width) * 100;
      applyPct(pct);
    };

    stage.addEventListener('pointerdown', (e) => {
      dragging = true;
      if (typeof stage.setPointerCapture === 'function') {
        try { stage.setPointerCapture(e.pointerId); } catch (err) {}
      }
      updateFromClientX(e.clientX);
    });
    stage.addEventListener('pointermove', (e) => {
      if (!dragging) return;
      updateFromClientX(e.clientX);
    });
    stage.addEventListener('pointerup', () => { dragging = false; });
    stage.addEventListener('pointercancel', () => { dragging = false; });
  }

  async function openDiffModal(inst, filePath, opts = {}) {
    if (!filePath || !window.sys || !window.sys.api) return;
    const versionId = opts.versionId || '';
    const snapshotId = opts.snapshotId || '';
    const onRestore = typeof opts.onRestore === 'function' ? opts.onRestore : null;

    // Remove any previous diff modal
    const existing = document.getElementById('explorerTmDiffModal');
    if (existing) existing.remove();

    const backdrop = document.createElement('div');
    backdrop.id = 'explorerTmDiffModal';
    backdrop.className = 'tm-modal-backdrop';
    backdrop.innerHTML = `
      <div class="tm-modal-card" role="dialog" aria-modal="true">
        <div class="tm-modal-header">
          <div class="tm-modal-title">🕒 ${esc(t(inst, 'explorer.tm_diff_title'))} — <code>${esc(filePath)}</code></div>
          <button type="button" class="tm-modal-close" id="tmDiffCloseBtn">✕</button>
        </div>
        <div class="tm-modal-body" id="tmDiffBody">
          <div class="tm-diff-loading">${esc(t(inst, 'explorer.versions_loading'))}</div>
        </div>
      </div>`;
    document.body.appendChild(backdrop);

    const close = () => {
      document.removeEventListener('keydown', onKey);
      backdrop.remove();
    };
    const onKey = (e) => { if (e.key === 'Escape') close(); };
    document.addEventListener('keydown', onKey);
    backdrop.addEventListener('click', (e) => { if (e.target === backdrop) close(); });
    const closeBtn = backdrop.querySelector('#tmDiffCloseBtn');
    if (closeBtn) closeBtn.addEventListener('click', close);

    const body = backdrop.querySelector('#tmDiffBody');
    try {
      const res = await window.sys.api.get('get_version_diff', {
        file: filePath,
        version_id: versionId,
        snapshot_id: snapshotId
      });
      if (!res || !res.success) {
        body.innerHTML = `<div class="tm-diff-error">⚠️ ${esc((res && res.error) || t(inst, 'explorer.tm_diff_error'))}</div>`;
        return;
      }

      const fmtSize = (b) => (inst && inst.stateManager) ? inst.stateManager.formatBytes(b) : `${b} B`;
      const oldDt = res.old_meta && res.old_meta.created_at
        ? new Date(res.old_meta.created_at * 1000).toLocaleString()
        : '—';
      const oldSha = (res.old_meta && res.old_meta.sha256) ? String(res.old_meta.sha256).slice(0, 10) : '';
      const curSha = (res.current_meta && res.current_meta.sha256) ? String(res.current_meta.sha256).slice(0, 10) : '';

      let changesOnly = false;
      const renderBody = () => {
        let contentHtml = '';
        let statsHtml = '';
        if (res.mode === 'text') {
          const built = renderTextDiffHtml(inst, res, changesOnly);
          statsHtml = `
            <span class="tm-stat-add">+${built.stats.added}</span>
            <span class="tm-stat-del">-${built.stats.removed}</span>
            <label class="tm-changes-toggle">
              <input type="checkbox" id="tmChangesOnlyChk" ${changesOnly ? 'checked' : ''} />
              <span>${esc(t(inst, 'explorer.tm_diff_changes_only'))}</span>
            </label>`;
          contentHtml = `
            ${res.truncated ? `<div class="tm-diff-notice">ℹ️ ${esc(t(inst, 'explorer.tm_diff_truncated'))}</div>` : ''}
            <div class="tm-diff-scroll">${built.html}</div>`;
        } else if (res.mode === 'image') {
          contentHtml = renderImageComparatorHtml(inst, res);
        } else {
          contentHtml = `
            <div class="tm-diff-binary">
              <div>📦 ${esc(t(inst, 'explorer.tm_diff_binary'))}</div>
              <div>${esc(t(inst, 'explorer.tm_diff_before'))}: <code>${esc(oldSha || '—')}</code> (${esc(fmtSize((res.old_meta && res.old_meta.size_bytes) || 0))})</div>
              <div>${esc(t(inst, 'explorer.tm_diff_after'))}: <code>${esc(curSha || '—')}</code> (${esc(fmtSize((res.current_meta && res.current_meta.size_bytes) || 0))})</div>
              ${res.identical ? `<div class="tm-diff-identical">✅ ${esc(t(inst, 'explorer.tm_diff_identical'))}</div>` : ''}
            </div>`;
        }

        body.innerHTML = `
          <div class="tm-diff-toolbar">
            <div class="tm-diff-meta">
              <span>🕓 ${esc(oldDt)}</span>
              ${oldSha ? `<span><code>${esc(oldSha)}</code> → <code>${esc(curSha)}</code></span>` : ''}
              ${statsHtml}
            </div>
            <div class="tm-diff-actions">
              ${onRestore ? `<button type="button" id="tmDiffRestoreBtn" class="tm-btn-primary">↩️ ${esc(t(inst, 'explorer.versions_restore_btn'))}</button>` : ''}
            </div>
          </div>
          ${contentHtml}`;

        const chk = body.querySelector('#tmChangesOnlyChk');
        if (chk) {
          chk.addEventListener('change', () => {
            changesOnly = chk.checked;
            renderBody();
          });
        }
        const restoreBtn = body.querySelector('#tmDiffRestoreBtn');
        if (restoreBtn && onRestore) {
          restoreBtn.addEventListener('click', async () => {
            close();
            await onRestore();
          });
        }
        if (res.mode === 'image') {
          bindImageComparatorEvents(body);
        }
      };

      renderBody();
    } catch (err) {
      body.innerHTML = `<div class="tm-diff-error">⚠️ ${esc(err && err.message ? err.message : t(inst, 'explorer.tm_diff_error'))}</div>`;
    }
  }

  async function promptCreateSnapshot(inst, targetPath, targetType = 'file') {
    if (!window.sys || !window.sys.api) return false;
    const defaultLabel = `v-${new Date().toISOString().slice(0, 16).replace('T', ' ')}`;
    const label = (window.sys.dialog && typeof window.sys.dialog.prompt === 'function')
      ? await window.sys.dialog.prompt({
          title: t(inst, 'explorer.tm_snap_create_title'),
          message: t(inst, 'explorer.tm_snap_label_prompt'),
          defaultValue: defaultLabel,
          selectAll: true
        })
      : window.prompt(t(inst, 'explorer.tm_snap_label_prompt'), defaultLabel);
    if (!label || !String(label).trim()) return false;

    const note = (window.sys.dialog && typeof window.sys.dialog.prompt === 'function')
      ? await window.sys.dialog.prompt({
          title: t(inst, 'explorer.tm_snap_create_title'),
          message: t(inst, 'explorer.tm_snap_note_prompt'),
          defaultValue: ''
        })
      : (window.prompt(t(inst, 'explorer.tm_snap_note_prompt'), '') || '');
    if (note === null) return false;

    try {
      const res = await window.sys.api.post('create_snapshot', {
        path: targetPath || '',
        label: String(label).trim(),
        note: String(note || '').trim()
      });
      if (res && res.success) {
        if (inst && typeof inst.showToast === 'function') {
          inst.showToast('📸 ' + t(inst, 'explorer.tm_snap_created', { label: res.snapshot.label, count: res.snapshot.file_count }), 'success');
        }
        return true;
      }
      if (inst && typeof inst.showToast === 'function') {
        inst.showToast('⚠️ ' + ((res && res.error) || t(inst, 'explorer.tm_snap_error')), 'error');
      }
      return false;
    } catch (err) {
      if (inst && typeof inst.showToast === 'function') {
        inst.showToast('⚠️ ' + t(inst, 'explorer.err_network', { message: err.message }), 'error');
      }
      return false;
    }
  }

  window.ExplorerTimeMachine = {
    computeLineDiff,
    openDiffModal,
    promptCreateSnapshot
  };
})(window, document);
