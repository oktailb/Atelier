/**
 * Atelier by GallusTech - SuperAdmin Compliance & Audit Evidence Panel
 * (Phase J, Lot 4 — Automated Readiness Checklist, Certification Tiers & 1-Click Evidence Dossier / SBOM Export)
 */
(function (window, document) {
  'use strict';

  const state = {
    loading: false,
    exporting: false,
    dashboard: null,
    lastSeal: null,
    error: null
  };

  function getApi(settingsApp) {
    if (settingsApp && settingsApp.api) return settingsApp.api;
    if (window.sys && window.sys.api) return window.sys.api;
    return null;
  }

  function t(settingsApp, key, params) {
    if (settingsApp && typeof settingsApp.t === 'function') return settingsApp.t(key, params);
    const i18n = (window.sys && window.sys.i18n) || window.I18nEngine;
    if (i18n && typeof i18n.t === 'function') return i18n.t(key, params);
    return key;
  }

  function esc(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function isSuperAdminClient() {
    const user = (window.sys && window.sys.shares && typeof window.sys.shares.getCurrentUser === 'function' && window.sys.shares.getCurrentUser())
      || window.ATELIER_CURRENT_USER
      || null;
    if (user && typeof user === 'object') {
      return user.role === 'superadmin';
    }
    return Boolean((window.desktop && window.desktop.state && window.desktop.state.isAdmin) || window.IS_ADMIN);
  }

  function triggerDownload(filename, content, mime) {
    if (!document || typeof Blob === 'undefined' || typeof URL === 'undefined') return;
    const blob = new Blob([content], { type: mime || 'application/octet-stream' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => { try { URL.revokeObjectURL(url); } catch (e) {} }, 2500);
  }

  async function loadDashboard(container, settingsApp) {
    if (!isSuperAdminClient()) {
      renderPanel(container, settingsApp);
      return;
    }
    const api = getApi(settingsApp);
    if (!api) return;
    state.loading = true;
    state.error = null;
    renderPanel(container, settingsApp);
    try {
      const res = await api.get('compliance_get_dashboard');
      if (res && res.success) {
        state.dashboard = res;
      } else {
        state.error = (res && res.error) || t(settingsApp, 'compliance.err_load');
      }
    } catch (e) {
      state.error = (e && e.message) || t(settingsApp, 'compliance.err_load');
    } finally {
      state.loading = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleExportDossier(container, settingsApp, format) {
    const api = getApi(settingsApp);
    if (!api || state.exporting) return;
    state.exporting = true;
    renderPanel(container, settingsApp);
    try {
      const res = await api.post('compliance_export_dossier', { format });
      if (res && res.success && typeof res.content === 'string') {
        state.lastSeal = res.seal || null;
        triggerDownload(res.filename || `atelier-compliance-dossier.${format === 'markdown' ? 'md' : 'json'}`, res.content, res.mime);
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(t(settingsApp, 'compliance.export_ok_toast', { filename: res.filename || '' }));
        }
      } else if (settingsApp && settingsApp.toast) {
        settingsApp.toast.error((res && res.error) || t(settingsApp, 'compliance.err_export'));
      }
    } catch (e) {
      if (settingsApp && settingsApp.toast) {
        settingsApp.toast.error((e && e.message) || t(settingsApp, 'compliance.err_export'));
      }
    } finally {
      state.exporting = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleExportSbom(container, settingsApp, format) {
    const api = getApi(settingsApp);
    if (!api || state.exporting) return;
    state.exporting = true;
    renderPanel(container, settingsApp);
    try {
      const res = await api.post('compliance_generate_sbom', { format });
      if (res && res.success && typeof res.content === 'string') {
        triggerDownload(res.filename || 'atelier-sbom.cdx.json', res.content, res.mime);
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(t(settingsApp, 'compliance.sbom_ok_toast', { count: res.components_count || 0 }));
        }
      } else if (settingsApp && settingsApp.toast) {
        settingsApp.toast.error((res && res.error) || t(settingsApp, 'compliance.err_export'));
      }
    } catch (e) {
      if (settingsApp && settingsApp.toast) {
        settingsApp.toast.error((e && e.message) || t(settingsApp, 'compliance.err_export'));
      }
    } finally {
      state.exporting = false;
      renderPanel(container, settingsApp);
    }
  }

  function statusBadge(status, settingsApp) {
    if (status === 'pass' || status === 'ready') {
      return `<span style="padding:2px 8px;border-radius:999px;font-size:0.72rem;font-weight:700;background:#16a34a;color:#fff;white-space:nowrap;flex-shrink:0;">✓ ${esc(t(settingsApp, 'compliance.status_pass'))}</span>`;
    }
    if (status === 'warn' || status === 'partial') {
      return `<span style="padding:2px 8px;border-radius:999px;font-size:0.72rem;font-weight:700;background:#d97706;color:#fff;white-space:nowrap;flex-shrink:0;">! ${esc(t(settingsApp, 'compliance.status_warn'))}</span>`;
    }
    return `<span style="padding:2px 8px;border-radius:999px;font-size:0.72rem;font-weight:700;background:#dc2626;color:#fff;white-space:nowrap;flex-shrink:0;">✕ ${esc(t(settingsApp, 'compliance.status_fail'))}</span>`;
  }

  function renderPanel(container, settingsApp) {
    if (!container) return;
    const cardStyle = 'background:var(--bg-card);border:1px solid var(--border-color);border-radius:12px;padding:16px;margin-bottom:14px;color:var(--text-main);';

    if (!isSuperAdminClient()) {
      container.innerHTML = `
        <div class="settings-card" style="${cardStyle}">
          <h3 style="margin:0 0 8px 0;">📋 ${esc(t(settingsApp, 'compliance.title'))}</h3>
          <p style="margin:0;color:var(--text-muted);font-size:0.86rem;">🔒 ${esc(t(settingsApp, 'compliance.superadmin_only'))}</p>
        </div>
      `;
      return;
    }

    const dash = state.dashboard || {};
    const scorePct = typeof dash.score_pct === 'number' ? dash.score_pct : 0;
    const summary = dash.summary || { total: 0, passed: 0, warned: 0, failed: 0 };
    const tiers = dash.tiers || {};
    const checks = Array.isArray(dash.checks) ? dash.checks : [];
    const sdlc = dash.sdlc_files || {};
    const barColor = scorePct >= 80 ? '#16a34a' : (scorePct >= 50 ? '#d97706' : '#dc2626');

    const tierCards = [
      { key: 'tier1_passi_iso27001', title: t(settingsApp, 'compliance.tier1_title'), desc: t(settingsApp, 'compliance.tier1_desc') },
      { key: 'tier2_cspn_eucc', title: t(settingsApp, 'compliance.tier2_title'), desc: t(settingsApp, 'compliance.tier2_desc') },
      { key: 'tier3_secnumcloud', title: t(settingsApp, 'compliance.tier3_title'), desc: t(settingsApp, 'compliance.tier3_desc') }
    ].map(tc => {
      const info = tiers[tc.key] || { score_pct: 0, status: 'not_ready', blockers: [] };
      return `
        <div style="padding:12px;border-radius:10px;background:var(--bg-main);border:1px solid var(--border-color);display:flex;flex-direction:column;gap:6px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
            <strong style="font-size:0.84rem;">${esc(tc.title)}</strong>
            ${statusBadge(info.status, settingsApp)}
          </div>
          <div style="font-size:1.15rem;font-weight:700;color:var(--accent-primary);">${esc(info.score_pct)}%</div>
          <div style="font-size:0.75rem;color:var(--text-muted);">${esc(tc.desc)}</div>
        </div>
      `;
    }).join('');

    const checksHtml = checks.length === 0
      ? `<p style="margin:0;color:var(--text-muted);font-size:0.82rem;">${esc(t(settingsApp, 'compliance.loading'))}</p>`
      : `<div style="display:flex;flex-direction:column;gap:8px;">
          ${checks.map(c => {
            const detailText = c.detail_key
              ? t(settingsApp, c.detail_key, c.detail_params || {})
              : (c.detail || '');
            const actionBtn = (c.status !== 'pass' && c.action_tab)
              ? `<button type="button" class="comp-goto-tab-btn sysmon-action-btn" data-tab="${esc(c.action_tab)}" style="padding:3px 9px;font-size:0.72rem;white-space:nowrap;flex-shrink:0;">⚙️ ${esc(t(settingsApp, 'compliance.configure_btn'))}</button>`
              : '';
            return `
            <div style="padding:11px 13px;border-radius:10px;background:var(--bg-main);border:1px solid var(--border-color);display:flex;flex-direction:column;gap:6px;">
              <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                <div style="display:flex;align-items:center;gap:8px;min-width:0;flex:1;">
                  ${statusBadge(c.status, settingsApp)}
                  <strong style="font-size:0.84rem;line-height:1.3;">${esc(t(settingsApp, `compliance.chk_${c.id}`))}</strong>
                </div>
                <span style="font-size:0.75rem;font-weight:600;color:var(--text-muted);font-family:monospace;white-space:nowrap;flex-shrink:0;">${esc(c.score)}/${esc(c.weight)}</span>
              </div>
              <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                <div style="font-size:0.78rem;color:var(--text-muted);flex:1;min-width:220px;">${esc(detailText)}</div>
                <div style="display:flex;align-items:center;gap:5px;flex-wrap:wrap;justify-content:flex-end;">
                  ${(Array.isArray(c.frameworks) ? c.frameworks : []).map(fw => `
                    <span style="padding:2px 6px;border-radius:6px;font-size:0.68rem;background:var(--bg-card);border:1px solid var(--border-color);color:var(--text-muted);white-space:nowrap;">${esc(fw)}</span>
                  `).join('')}
                  ${actionBtn}
                </div>
              </div>
            </div>
          `;
          }).join('')}
        </div>`;

    const sdlcKeys = Object.keys(sdlc);
    const sdlcHtml = sdlcKeys.length === 0 ? '' : `
      <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;">
        ${sdlcKeys.map(k => `
          <span style="padding:4px 9px;border-radius:8px;font-size:0.74rem;font-family:monospace;background:var(--bg-main);border:1px solid var(--border-color);">
            ${sdlc[k] ? '✅' : '❌'} ${esc(k)}
          </span>
        `).join('')}
      </div>
    `;

    container.innerHTML = `
      <div class="compliance-panel-root" style="display:flex;flex-direction:column;gap:6px;">
        <!-- Header & Overall Score -->
        <div class="settings-card" style="${cardStyle}">
          <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
            <div>
              <h3 style="margin:0 0 4px 0;font-size:1.04rem;">📋 ${esc(t(settingsApp, 'compliance.title'))}</h3>
              <p style="margin:0;font-size:0.82rem;color:var(--text-muted);">${esc(t(settingsApp, 'compliance.subtitle'))}</p>
            </div>
            <button type="button" id="compRefreshBtn" class="sysmon-action-btn" ${state.loading ? 'disabled' : ''} style="padding:6px 12px;font-size:0.78rem;">
              🔄 ${esc(t(settingsApp, 'compliance.refresh_btn'))}
            </button>
          </div>
          ${state.error ? `<div style="margin-top:10px;padding:8px 10px;border-radius:8px;background:var(--bg-main);border:1px solid #ef4444;color:#ef4444;font-size:0.8rem;">⚠️ ${esc(state.error)}</div>` : ''}

          <div style="margin-top:14px;padding:12px 14px;border-radius:10px;background:var(--bg-main);border:1px solid var(--border-color);">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
              <span style="font-size:0.84rem;font-weight:600;">${esc(t(settingsApp, 'compliance.score_label'))}</span>
              <span style="font-size:1.05rem;font-weight:700;color:${barColor};">${esc(scorePct)}%</span>
            </div>
            <div style="height:8px;border-radius:999px;background:var(--bg-card);overflow:hidden;">
              <div style="height:100%;width:${Math.max(0, Math.min(100, scorePct))}%;background:${barColor};transition:width 0.25s;"></div>
            </div>
            <div style="margin-top:8px;font-size:0.77rem;color:var(--text-muted);">
              ${esc(t(settingsApp, 'compliance.summary_counts', { passed: summary.passed || 0, warned: summary.warned || 0, failed: summary.failed || 0, total: summary.total || 0 }))}
            </div>
          </div>
        </div>

        <!-- Certification Tiers -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 10px 0;font-size:0.93rem;">🏛️ ${esc(t(settingsApp, 'compliance.tiers_title'))}</h4>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
            ${tierCards}
          </div>
        </div>

        <!-- 1-Click Evidence Dossier & SBOM Export -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 6px 0;font-size:0.93rem;">📦 ${esc(t(settingsApp, 'compliance.export_title'))}</h4>
          <p style="margin:0 0 12px 0;font-size:0.8rem;color:var(--text-muted);">${esc(t(settingsApp, 'compliance.export_desc'))}</p>
          <div style="display:flex;flex-wrap:wrap;gap:8px;">
            <button type="button" id="compExportJsonBtn" class="sysmon-action-btn" ${state.exporting ? 'disabled' : ''} style="padding:8px 14px;font-size:0.8rem;background:var(--accent-primary);color:#fff;border:none;font-weight:600;">
              🧾 ${esc(t(settingsApp, 'compliance.export_json_btn'))}
            </button>
            <button type="button" id="compExportMdBtn" class="sysmon-action-btn" ${state.exporting ? 'disabled' : ''} style="padding:8px 14px;font-size:0.8rem;">
              📝 ${esc(t(settingsApp, 'compliance.export_md_btn'))}
            </button>
            <button type="button" id="compExportCdxBtn" class="sysmon-action-btn" ${state.exporting ? 'disabled' : ''} style="padding:8px 14px;font-size:0.8rem;">
              🧬 ${esc(t(settingsApp, 'compliance.export_cdx_btn'))}
            </button>
            <button type="button" id="compExportSpdxBtn" class="sysmon-action-btn" ${state.exporting ? 'disabled' : ''} style="padding:8px 14px;font-size:0.8rem;">
              📄 ${esc(t(settingsApp, 'compliance.export_spdx_btn'))}
            </button>
          </div>
          ${state.lastSeal ? `
            <div style="margin-top:10px;padding:8px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);font-size:0.73rem;font-family:monospace;word-break:break-all;">
              <strong>SHA-384:</strong> ${esc(state.lastSeal.sha384 || '')}
            </div>
          ` : ''}
          ${sdlcHtml}
        </div>

        <!-- Automated Checklist -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 10px 0;font-size:0.93rem;">✅ ${esc(t(settingsApp, 'compliance.checklist_title'))}</h4>
          ${checksHtml}
        </div>
      </div>
    `;

    const bind = (sel, fn) => { const el = container.querySelector(sel); if (el) el.addEventListener('click', fn); };
    bind('#compRefreshBtn', () => loadDashboard(container, settingsApp));
    bind('#compExportJsonBtn', () => handleExportDossier(container, settingsApp, 'json'));
    bind('#compExportMdBtn', () => handleExportDossier(container, settingsApp, 'markdown'));
    bind('#compExportCdxBtn', () => handleExportSbom(container, settingsApp, 'cyclonedx'));
    bind('#compExportSpdxBtn', () => handleExportSbom(container, settingsApp, 'spdx'));
    container.querySelectorAll('.comp-goto-tab-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        const targetTab = btn.dataset.tab;
        if (!targetTab || !settingsApp) return;
        if (typeof settingsApp.switchTab === 'function') {
          settingsApp.switchTab(targetTab);
        } else {
          settingsApp.currentTab = targetTab;
          if (typeof settingsApp.render === 'function') settingsApp.render();
        }
      });
    });
  }

  function render(container, settingsApp) {
    renderPanel(container, settingsApp);
    if (isSuperAdminClient() && !state.dashboard && !state.loading) {
      loadDashboard(container, settingsApp);
    }
  }

  window.AtelierCompliancePanel = {
    render,
    isSuperAdminClient
  };
})(window, typeof document !== 'undefined' ? document : null);
