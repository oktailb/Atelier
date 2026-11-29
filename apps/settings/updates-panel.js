/**
 * Atelier by GallusTech - System Updates & Deployment Watch Panel (Phase I, Lot 1)
 * SuperAdmin-only Control Panel tab + discreet boot/login update notification banner.
 */
(function (window, document) {
  'use strict';

  const state = {
    loading: false,
    applying: false,
    rollingBack: false,
    saving: false,
    statusData: null,
    error: null,
    bannerDismissedSession: false,
    bootCheckScheduled: false
  };

  function getApi(settingsApp) {
    if (settingsApp && settingsApp.api) return settingsApp.api;
    if (window.sys && window.sys.api) return window.sys.api;
    return null;
  }

  function t(settingsApp, key, params) {
    if (settingsApp && typeof settingsApp.t === 'function') {
      return settingsApp.t(key, params);
    }
    const i18n = (window.sys && window.sys.i18n) || window.I18nEngine;
    if (i18n && typeof i18n.t === 'function') {
      return i18n.t(key, params);
    }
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

  function isSafeExternalUrl(url) {
    return typeof url === 'string' && /^https?:\/\//i.test(url.trim());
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

  function formatDate(iso) {
    if (!iso) return '—';
    try {
      const d = new Date(iso);
      if (Number.isNaN(d.getTime())) return String(iso);
      return d.toLocaleString();
    } catch (e) {
      return String(iso);
    }
  }

  function copyToClipboard(text, settingsApp) {
    const done = () => {
      if (settingsApp && settingsApp.toast) {
        settingsApp.toast.success(t(settingsApp, 'updates.copied_toast'));
      }
    };
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      navigator.clipboard.writeText(text).then(done).catch(() => {});
      return;
    }
    try {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
      done();
    } catch (e) { /* noop */ }
  }

  function removeBootBanner() {
    const existing = document.getElementById('atelierSystemUpdateBanner');
    if (existing) existing.remove();
  }

  function openUpdatesTab() {
    removeBootBanner();
    if (window.SettingsApp && typeof window.SettingsApp.open === 'function') {
      window.SettingsApp.open({ tab: 'updates' });
      return;
    }
    if (window.sys && window.sys.appManager && typeof window.sys.appManager.launchApp === 'function') {
      window.sys.appManager.launchApp('settings', { tab: 'updates' });
    }
  }

  function renderBootBanner(data) {
    if (!data || !data.update_available || data.dismissed || state.bannerDismissedSession || !isSuperAdminClient()) {
      removeBootBanner();
      return;
    }
    if (!document || !document.body) return;
    removeBootBanner();

    const latestCommit = Array.isArray(data.commits) && data.commits.length > 0 ? data.commits[0] : null;
    const count = Number(data.commits_behind) || (latestCommit ? 1 : 0);
    const title = t(null, 'updates.banner_title', { count });
    const subtitle = latestCommit
      ? `${latestCommit.short_sha} · ${latestCommit.message}`
      : `${data.local_short_sha || '—'} → ${data.remote_short_sha || '—'}`;

    const banner = document.createElement('div');
    banner.id = 'atelierSystemUpdateBanner';
    banner.setAttribute('role', 'status');
    banner.style.cssText = [
      'position:fixed',
      'right:18px',
      'bottom:64px',
      'z-index:9850',
      'max-width:380px',
      'width:calc(100vw - 36px)',
      'padding:14px 16px',
      'border-radius:14px',
      'background:rgba(15,23,42,0.92)',
      'backdrop-filter:blur(16px)',
      '-webkit-backdrop-filter:blur(16px)',
      'border:1px solid rgba(56,189,248,0.45)',
      'box-shadow:0 16px 40px rgba(0,0,0,0.45)',
      'color:#f8fafc',
      'font-size:0.86rem',
      'line-height:1.4'
    ].join(';');

    banner.innerHTML = `
      <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:10px;">
        <div style="min-width:0; flex:1;">
          <div style="font-weight:700; color:#38bdf8; margin-bottom:4px;">🔄 ${esc(title)}</div>
          <div style="font-size:0.78rem; color:#cbd5e1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="${esc(subtitle)}">
            ${esc(subtitle)}
          </div>
        </div>
        <button type="button" id="atelierUpdateBannerClose" aria-label="${esc(t(null, 'updates.banner_close'))}" style="background:transparent; border:none; color:#94a3b8; cursor:pointer; font-size:1.05rem; padding:0 4px; line-height:1;">×</button>
      </div>
      <div style="display:flex; gap:8px; margin-top:12px; flex-wrap:wrap;">
        <button type="button" id="atelierUpdateBannerOpen" style="flex:1; padding:6px 12px; border-radius:8px; border:none; background:linear-gradient(135deg,#0284c7,#2563eb); color:#fff; font-weight:600; font-size:0.8rem; cursor:pointer;">
          ${esc(t(null, 'updates.banner_open_btn'))}
        </button>
        <button type="button" id="atelierUpdateBannerDismiss" style="padding:6px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.35); background:rgba(30,41,59,0.7); color:#cbd5e1; font-size:0.78rem; cursor:pointer;">
          ${esc(t(null, 'updates.banner_dismiss_btn'))}
        </button>
      </div>
    `;

    document.body.appendChild(banner);

    const closeBtn = banner.querySelector('#atelierUpdateBannerClose');
    if (closeBtn) {
      closeBtn.addEventListener('click', () => {
        state.bannerDismissedSession = true;
        removeBootBanner();
      });
    }
    const openBtn = banner.querySelector('#atelierUpdateBannerOpen');
    if (openBtn) {
      openBtn.addEventListener('click', () => openUpdatesTab());
    }
    const dismissBtn = banner.querySelector('#atelierUpdateBannerDismiss');
    if (dismissBtn) {
      dismissBtn.addEventListener('click', async () => {
        state.bannerDismissedSession = true;
        removeBootBanner();
        const api = getApi(null);
        if (api && data.remote_sha) {
          try {
            await api.post('dismiss_system_update', { sha: data.remote_sha });
            if (state.statusData && state.statusData.remote_sha === data.remote_sha) {
              state.statusData.dismissed = true;
            }
          } catch (e) { /* silent */ }
        }
      });
    }
  }

  async function checkBootNotification() {
    if (!isSuperAdminClient()) {
      removeBootBanner();
      return;
    }
    const api = getApi(null);
    if (!api || typeof api.get !== 'function') return;
    try {
      const res = await api.get('get_system_update_status');
      if (res && res.success) {
        state.statusData = res;
        renderBootBanner(res);
      }
    } catch (e) {
      // Non-blocking silent check at boot
    }
  }

  async function loadStatus(container, settingsApp, force = false) {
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
      const res = await api.get('get_system_update_status', force ? { force: 1 } : {});
      if (res && res.success) {
        state.statusData = res;
        state.error = null;
        if (!res.update_available || res.dismissed) {
          removeBootBanner();
        }
      } else {
        state.error = (res && res.error) || t(settingsApp, 'updates.err_check_failed');
      }
    } catch (e) {
      state.error = (e && e.message) || t(settingsApp, 'updates.err_check_failed');
    } finally {
      state.loading = false;
      renderPanel(container, settingsApp);
    }
  }

  async function pollHealthAndReload(settingsApp) {
    const api = getApi(settingsApp);
    if (!api) {
      window.location.reload();
      return;
    }
    let attempts = 0;
    const maxAttempts = 20;
    const tick = async () => {
      attempts++;
      try {
        const res = await api.get('get_locales');
        if (res && res.success) {
          window.location.reload();
          return;
        }
      } catch (e) { /* container restarting */ }
      if (attempts >= maxAttempts) {
        window.location.reload();
        return;
      }
      setTimeout(tick, 2500);
    };
    setTimeout(tick, 3500);
  }

  async function handleApplyUpdate(container, settingsApp) {
    const data = state.statusData;
    if (!data || state.applying) return;

    const confirmMsg = data.mode === 'docker'
      ? t(settingsApp, 'updates.confirm_apply_docker')
      : t(settingsApp, 'updates.confirm_apply_git', { branch: data.branch || 'main', count: data.commits_behind || 0 });

    const confirmed = settingsApp && settingsApp.dialog
      ? await settingsApp.dialog.confirm({
          title: t(settingsApp, 'updates.apply_btn'),
          message: confirmMsg,
          confirmText: t(settingsApp, 'updates.apply_btn')
        })
      : window.confirm(confirmMsg);

    if (!confirmed) return;

    const api = getApi(settingsApp);
    if (!api) return;

    state.applying = true;
    renderPanel(container, settingsApp);

    try {
      const res = await api.post('apply_system_update', {});
      if (res && res.success) {
        removeBootBanner();
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(
            res.mode === 'docker_webhook'
              ? t(settingsApp, 'updates.docker_triggered_toast')
              : t(settingsApp, 'updates.apply_success_toast', { backup: res.backup_filename || '—' })
          );
        }
        if (res.poll_healthcheck) {
          pollHealthAndReload(settingsApp);
        } else if (res.reload_recommended) {
          setTimeout(() => window.location.reload(), 1400);
        } else {
          await loadStatus(container, settingsApp, true);
        }
      } else {
        const err = (res && res.error) || t(settingsApp, 'updates.err_apply_failed');
        if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
        state.error = err;
      }
    } catch (e) {
      const err = (e && e.message) || t(settingsApp, 'updates.err_apply_failed');
      if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
      state.error = err;
    } finally {
      state.applying = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleRollback(container, settingsApp) {
    const data = state.statusData;
    if (!data || !data.can_rollback || state.rollingBack) return;
    const prevSha = (data.last_update && data.last_update.previous_sha) ? data.last_update.previous_sha.slice(0, 7) : '—';

    const confirmed = settingsApp && settingsApp.dialog
      ? await settingsApp.dialog.confirm({
          title: t(settingsApp, 'updates.rollback_btn'),
          message: t(settingsApp, 'updates.confirm_rollback', { sha: prevSha }),
          confirmText: t(settingsApp, 'updates.rollback_btn'),
          danger: true
        })
      : window.confirm(t(settingsApp, 'updates.confirm_rollback', { sha: prevSha }));

    if (!confirmed) return;

    const api = getApi(settingsApp);
    if (!api) return;

    state.rollingBack = true;
    renderPanel(container, settingsApp);

    try {
      const res = await api.post('rollback_system_update', {});
      if (res && res.success) {
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(t(settingsApp, 'updates.rollback_success_toast', { sha: prevSha }));
        }
        setTimeout(() => window.location.reload(), 1400);
      } else {
        const err = (res && res.error) || t(settingsApp, 'updates.err_rollback_failed');
        if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
      }
    } catch (e) {
      const err = (e && e.message) || t(settingsApp, 'updates.err_rollback_failed');
      if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
    } finally {
      state.rollingBack = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleSaveSettings(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.saving) return;

    const repoInput = container.querySelector('#updRepoInput');
    const branchInput = container.querySelector('#updBranchInput');
    const allowSelfChk = container.querySelector('#updAllowSelfChk');
    const webhookUrlInput = container.querySelector('#updWebhookUrlInput');
    const webhookLanChk = container.querySelector('#updWebhookLanChk');
    const webhookTokenInput = container.querySelector('#updWebhookTokenInput');
    const clearTokenChk = container.querySelector('#updClearWebhookTokenChk');

    const payload = {
      github_repo: repoInput ? repoInput.value.trim() : '',
      branch: branchInput ? branchInput.value.trim() : '',
      allow_self_update: allowSelfChk ? allowSelfChk.checked : false,
      docker_webhook_url: webhookUrlInput ? webhookUrlInput.value.trim() : '',
      docker_webhook_allow_lan: webhookLanChk ? webhookLanChk.checked : false,
      clear_docker_webhook_token: clearTokenChk ? clearTokenChk.checked : false
    };
    if (webhookTokenInput && webhookTokenInput.value.trim() !== '') {
      payload.docker_webhook_token = webhookTokenInput.value.trim();
    }

    state.saving = true;
    renderPanel(container, settingsApp);

    try {
      const res = await api.post('save_system_update_settings', { settings: payload });
      if (res && res.success) {
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(t(settingsApp, 'updates.settings_saved_toast'));
        }
        await loadStatus(container, settingsApp, true);
      } else {
        const err = (res && res.error) || t(settingsApp, 'updates.err_save_failed');
        if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
      }
    } catch (e) {
      const err = (e && e.message) || t(settingsApp, 'updates.err_save_failed');
      if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
    } finally {
      state.saving = false;
      renderPanel(container, settingsApp);
    }
  }

  function renderDiagnosticChip(ok, label) {
    const color = ok ? '#22c55e' : '#f59e0b';
    const bg = ok ? 'rgba(34,197,94,0.14)' : 'rgba(245,158,11,0.14)';
    const border = ok ? 'rgba(34,197,94,0.35)' : 'rgba(245,158,11,0.35)';
    const icon = ok ? '✅' : '⚠️';
    return `<span style="display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border-radius:999px; font-size:0.78rem; font-weight:600; color:${color}; background:${bg}; border:1px solid ${border};">${icon} ${esc(label)}</span>`;
  }

  function renderPanel(container, settingsApp) {
    if (!container) return;

    if (!isSuperAdminClient()) {
      container.innerHTML = `
        <div class="settings-card" style="padding:20px;">
          <h3 style="margin:0 0 8px 0;">🔒 ${esc(t(settingsApp, 'updates.superadmin_only_title'))}</h3>
          <p style="margin:0; font-size:0.86rem; color:var(--text-muted);">${esc(t(settingsApp, 'updates.superadmin_only_desc'))}</p>
        </div>
      `;
      return;
    }

    const data = state.statusData;
    const env = (data && data.environment) || {};
    const cfg = (data && data.settings) || {};
    const mode = (data && data.mode) || 'unknown';
    const commits = Array.isArray(data && data.commits) ? data.commits : [];
    const lastUpdate = (data && data.last_update) || null;

    let statusBadgeHtml = '';
    if (state.loading && !data) {
      statusBadgeHtml = `<span style="padding:4px 10px; border-radius:999px; background:rgba(56,189,248,0.15); color:#38bdf8; font-size:0.8rem; font-weight:600;">⏳ ${esc(t(settingsApp, 'updates.status_checking'))}</span>`;
    } else if (data && data.update_available) {
      statusBadgeHtml = `<span style="padding:4px 10px; border-radius:999px; background:rgba(245,158,11,0.18); color:#fbbf24; border:1px solid rgba(245,158,11,0.4); font-size:0.8rem; font-weight:700;">🚀 ${esc(t(settingsApp, 'updates.status_available', { count: data.commits_behind || commits.length }))}</span>`;
    } else if (data && data.status === 'up_to_date') {
      statusBadgeHtml = `<span style="padding:4px 10px; border-radius:999px; background:rgba(34,197,94,0.15); color:#22c55e; border:1px solid rgba(34,197,94,0.35); font-size:0.8rem; font-weight:700;">✅ ${esc(t(settingsApp, 'updates.status_up_to_date'))}</span>`;
    } else if (data && data.status === 'local_ahead') {
      statusBadgeHtml = `<span style="padding:4px 10px; border-radius:999px; background:rgba(168,85,247,0.18); color:#c084fc; border:1px solid rgba(168,85,247,0.4); font-size:0.8rem; font-weight:700;">⬆️ ${esc(t(settingsApp, 'updates.status_local_ahead', { count: data.local_ahead_by || 0 }))}</span>`;
    } else if (data && data.status === 'diverged') {
      statusBadgeHtml = `<span style="padding:4px 10px; border-radius:999px; background:rgba(239,68,68,0.15); color:#f87171; border:1px solid rgba(239,68,68,0.35); font-size:0.8rem; font-weight:700;">⚠️ ${esc(t(settingsApp, 'updates.status_diverged'))}</span>`;
    } else if (state.error || (data && data.remote_error)) {
      statusBadgeHtml = `<span style="padding:4px 10px; border-radius:999px; background:rgba(239,68,68,0.15); color:#f87171; font-size:0.8rem; font-weight:700;">❌ ${esc(t(settingsApp, 'updates.status_error'))}</span>`;
    }

    const modeLabel = mode === 'git'
      ? t(settingsApp, 'updates.mode_git')
      : (mode === 'docker' ? t(settingsApp, 'updates.mode_docker') : t(settingsApp, 'updates.mode_archive'));

    const canApply = Boolean(data && env.can_self_update && !state.applying && !state.loading);
    const showApplyBtn = mode === 'git' || mode === 'docker';
    const compareLinkHtml = (data && isSafeExternalUrl(data.compare_url))
      ? `<a href="${esc(data.compare_url)}" target="_blank" rel="noopener noreferrer" style="color:#38bdf8; text-decoration:none; font-size:0.8rem;">🔗 ${esc(t(settingsApp, 'updates.view_github_diff'))}</a>`
      : '';

    const commitsHtml = commits.length > 0
      ? `<div style="max-height:260px; overflow-y:auto; display:flex; flex-direction:column; gap:6px; margin-top:10px;">
          ${commits.map(c => {
            const shaLink = isSafeExternalUrl(c.url)
              ? `<a href="${esc(c.url)}" target="_blank" rel="noopener noreferrer" style="font-family:monospace; font-size:0.78rem; color:#38bdf8; text-decoration:none; padding:2px 6px; border-radius:6px; background:rgba(56,189,248,0.12); flex-shrink:0;">${esc(c.short_sha)}</a>`
              : `<code style="font-size:0.78rem; padding:2px 6px; border-radius:6px; background:rgba(148,163,184,0.15);">${esc(c.short_sha)}</code>`;
            return `
              <div style="display:flex; align-items:flex-start; gap:10px; padding:8px 10px; border-radius:8px; background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.07);">
                ${shaLink}
                <div style="min-width:0; flex:1;">
                  <div style="font-size:0.84rem; font-weight:500; word-break:break-word;">${esc(c.message)}</div>
                  <div style="font-size:0.74rem; color:var(--text-muted); margin-top:2px;">${esc(c.author)} · ${esc(formatDate(c.date))}</div>
                </div>
              </div>
            `;
          }).join('')}
        </div>`
      : `<div style="font-size:0.83rem; color:var(--text-muted); margin-top:8px;">${esc(t(settingsApp, 'updates.no_pending_commits'))}</div>`;

    const remediationHtml = Array.isArray(env.remediation_commands) && env.remediation_commands.length > 0
      ? `<div style="margin-top:12px; padding:10px 12px; border-radius:8px; background:rgba(245,158,11,0.09); border:1px solid rgba(245,158,11,0.3);">
          <div style="font-size:0.8rem; font-weight:600; color:#fbbf24; margin-bottom:6px;">🛠️ ${esc(t(settingsApp, 'updates.remediation_title'))}</div>
          ${env.remediation_commands.map((cmd, idx) => `
            <div style="display:flex; align-items:center; gap:8px; margin-top:4px;">
              <code style="flex:1; font-size:0.78rem; padding:6px 8px; border-radius:6px; background:rgba(0,0,0,0.35); overflow-x:auto; white-space:nowrap;">${esc(cmd)}</code>
              <button type="button" class="sysmon-action-btn" data-copy-cmd="${idx}" style="padding:4px 10px; font-size:0.76rem;">📋 ${esc(t(settingsApp, 'updates.copy_btn'))}</button>
            </div>
          `).join('')}
        </div>`
      : '';

    const dirtyFilesHtml = Array.isArray(env.dirty_files) && env.dirty_files.length > 0
      ? `<div style="margin-top:10px; font-size:0.78rem; color:#fbbf24;">
          <strong>${esc(t(settingsApp, 'updates.dirty_files_label'))}:</strong>
          <code style="display:block; margin-top:4px; padding:6px 8px; border-radius:6px; background:rgba(0,0,0,0.3); white-space:pre-wrap;">${esc(env.dirty_files.join('\n'))}</code>
        </div>`
      : '';

    const dockerCommandsHtml = mode === 'docker'
      ? `<div style="margin-top:12px; padding:10px 12px; border-radius:8px; background:rgba(56,189,248,0.08); border:1px solid rgba(56,189,248,0.28);">
          <div style="font-size:0.8rem; font-weight:600; color:#38bdf8; margin-bottom:6px;">🐳 ${esc(t(settingsApp, 'updates.docker_cli_title'))}</div>
          <div style="display:flex; align-items:center; gap:8px;">
            <code style="flex:1; font-size:0.78rem; padding:6px 8px; border-radius:6px; background:rgba(0,0,0,0.35); overflow-x:auto;">docker compose pull &amp;&amp; docker compose up -d</code>
            <button type="button" id="updCopyDockerCmdBtn" class="sysmon-action-btn" style="padding:4px 10px; font-size:0.76rem;">📋 ${esc(t(settingsApp, 'updates.copy_btn'))}</button>
          </div>
          ${env.build_info ? `<div style="font-size:0.75rem; color:var(--text-muted); margin-top:6px;">${esc(t(settingsApp, 'updates.docker_build_meta', { ref: env.build_info.ref || '—', date: env.build_info.built_at || '—' }))}</div>` : ''}
        </div>`
      : '';

    const diagnosticsChipsHtml = mode === 'git'
      ? `<div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:8px;">
          ${renderDiagnosticChip(Boolean(env.git_available), t(settingsApp, 'updates.diag_git'))}
          ${renderDiagnosticChip(Boolean(env.shell_available), t(settingsApp, 'updates.diag_shell'))}
          ${renderDiagnosticChip(Boolean(env.repo_writable), t(settingsApp, 'updates.diag_writable'))}
          ${renderDiagnosticChip(Boolean(env.working_tree_clean), t(settingsApp, 'updates.diag_clean_tree'))}
          ${renderDiagnosticChip(Boolean(cfg.self_update_effective), t(settingsApp, 'updates.diag_opt_in'))}
        </div>`
      : (mode === 'docker'
          ? `<div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:8px;">
              ${renderDiagnosticChip(Boolean(env.build_info), t(settingsApp, 'updates.diag_build_info'))}
              ${renderDiagnosticChip(Boolean(cfg.docker_webhook_url), t(settingsApp, 'updates.diag_webhook'))}
            </div>`
          : `<p style="margin:6px 0 0 0; font-size:0.82rem; color:var(--text-muted);">${esc(t(settingsApp, 'updates.archive_mode_hint'))}</p>`);

    const envOverrideNotice = cfg.self_update_env_override !== null && cfg.self_update_env_override !== undefined
      ? `<div style="font-size:0.76rem; color:#38bdf8; margin-top:4px;">${esc(t(settingsApp, 'updates.env_override_notice', { value: cfg.self_update_env_override ? '1' : '0' }))}</div>`
      : '';

    const lastUpdateHtml = lastUpdate
      ? `<div class="settings-card" style="padding:14px 16px; margin-bottom:14px;">
          <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
            <div>
              <div style="font-weight:700; font-size:0.88rem;">🕒 ${esc(t(settingsApp, 'updates.last_update_title'))}</div>
              <div style="font-size:0.78rem; color:var(--text-muted); margin-top:3px;">
                ${esc(formatDate(lastUpdate.updated_at))}
                ${lastUpdate.previous_sha ? ` · <code>${esc(String(lastUpdate.previous_sha).slice(0, 7))}</code> → <code>${esc(String(lastUpdate.target_sha || '').slice(0, 7) || '—')}</code>` : ''}
                ${lastUpdate.backup_filename ? ` · 📦 ${esc(lastUpdate.backup_filename)}` : ''}
              </div>
            </div>
            ${data && data.can_rollback ? `
              <button type="button" id="updRollbackBtn" class="sysmon-action-btn" ${state.rollingBack ? 'disabled' : ''} style="padding:6px 12px; font-size:0.8rem; background:rgba(239,68,68,0.16); color:#f87171; border:1px solid rgba(239,68,68,0.4);">
                ↩️ ${esc(state.rollingBack ? t(settingsApp, 'updates.rolling_back') : t(settingsApp, 'updates.rollback_btn'))}
              </button>
            ` : ''}
          </div>
        </div>`
      : '';

    const errorBannerHtml = (state.error || (data && data.remote_error))
      ? `<div style="margin-top:10px; padding:8px 12px; border-radius:8px; background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.35); color:#fca5a5; font-size:0.8rem;">
          ⚠️ ${esc(state.error || data.remote_error)}
        </div>`
      : '';

    container.innerHTML = `
      <div style="display:flex; flex-direction:column; gap:14px;">
        <div class="settings-card" style="padding:18px;">
          <div style="display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:12px;">
            <div>
              <h3 style="margin:0 0 6px 0; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <span>🔄 ${esc(t(settingsApp, 'updates.title'))}</span>
                ${statusBadgeHtml}
              </h3>
              <div style="font-size:0.82rem; color:var(--text-muted); display:flex; flex-wrap:wrap; gap:12px; align-items:center;">
                <span><strong>${esc(t(settingsApp, 'updates.mode_label'))}:</strong> ${esc(modeLabel)}</span>
                <span><strong>${esc(t(settingsApp, 'updates.local_sha_label'))}:</strong> <code>${esc((data && data.local_short_sha) || '—')}</code></span>
                <span><strong>${esc(t(settingsApp, 'updates.remote_sha_label'))}:</strong> <code>${esc((data && data.remote_short_sha) || '—')}</code></span>
                <span><strong>${esc(t(settingsApp, 'updates.branch_label'))}:</strong> <code>${esc((data && data.branch) || 'main')}</code></span>
              </div>
              ${data ? `<div style="font-size:0.75rem; color:var(--text-muted); margin-top:4px;">${esc(t(settingsApp, 'updates.checked_at_label', { date: formatDate(data.checked_at) }))}${data.cached ? ` (${esc(t(settingsApp, 'updates.cached_label'))})` : ''}</div>` : ''}
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
              <button type="button" id="updCheckNowBtn" class="sysmon-action-btn" ${state.loading ? 'disabled' : ''} style="padding:7px 14px; font-size:0.82rem;">
                🔍 ${esc(state.loading ? t(settingsApp, 'updates.status_checking') : t(settingsApp, 'updates.check_now_btn'))}
              </button>
              ${showApplyBtn ? `
                <button type="button" id="updApplyNowBtn" class="sysmon-action-btn" ${canApply ? '' : 'disabled'} style="padding:7px 14px; font-size:0.82rem; background:${canApply ? 'linear-gradient(135deg,#0284c7,#2563eb)' : 'rgba(148,163,184,0.18)'}; color:#fff; border:none; opacity:${canApply ? '1' : '0.55'};">
                  ⚡ ${esc(state.applying ? t(settingsApp, 'updates.applying') : t(settingsApp, 'updates.apply_btn'))}
                </button>
              ` : ''}
            </div>
          </div>
          ${errorBannerHtml}
        </div>

        <div class="settings-card" style="padding:16px;">
          <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
            <h4 style="margin:0; font-size:0.92rem;">📜 ${esc(t(settingsApp, 'updates.changelog_title'))}</h4>
            ${compareLinkHtml}
          </div>
          ${commitsHtml}
        </div>

        <div class="settings-card" style="padding:16px;">
          <h4 style="margin:0 0 4px 0; font-size:0.92rem;">🩺 ${esc(t(settingsApp, 'updates.diagnostics_title'))}</h4>
          <div style="font-size:0.78rem; color:var(--text-muted);">${esc(t(settingsApp, 'updates.diagnostics_desc'))}</div>
          ${diagnosticsChipsHtml}
          ${dirtyFilesHtml}
          ${remediationHtml}
          ${dockerCommandsHtml}
        </div>

        ${lastUpdateHtml}

        <div class="settings-card" style="padding:16px;">
          <h4 style="margin:0 0 10px 0; font-size:0.92rem;">⚙️ ${esc(t(settingsApp, 'updates.config_title'))}</h4>
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
            <label style="display:flex; flex-direction:column; gap:4px; font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'updates.repo_label'))}</span>
              <input type="text" id="updRepoInput" value="${esc(cfg.github_repo || 'oktailb/Atelier')}" placeholder="owner/repo" style="padding:7px 10px; border-radius:8px; border:1px solid rgba(255,255,255,0.15); background:rgba(0,0,0,0.25); color:inherit;">
            </label>
            <label style="display:flex; flex-direction:column; gap:4px; font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'updates.branch_label'))}</span>
              <input type="text" id="updBranchInput" value="${esc(cfg.branch || 'main')}" placeholder="main" style="padding:7px 10px; border-radius:8px; border:1px solid rgba(255,255,255,0.15); background:rgba(0,0,0,0.25); color:inherit;">
            </label>
          </div>

          <div style="margin-top:12px;">
            <label style="display:flex; align-items:center; gap:8px; font-size:0.83rem; cursor:pointer;">
              <input type="checkbox" id="updAllowSelfChk" ${cfg.allow_self_update ? 'checked' : ''} ${cfg.self_update_env_override !== null && cfg.self_update_env_override !== undefined ? 'disabled' : ''}>
              <span>${esc(t(settingsApp, 'updates.allow_self_update_label'))}</span>
            </label>
            ${envOverrideNotice}
          </div>

          <div style="margin-top:14px; padding-top:12px; border-top:1px solid rgba(255,255,255,0.08);">
            <div style="font-size:0.82rem; font-weight:600; margin-bottom:8px;">🐳 ${esc(t(settingsApp, 'updates.docker_webhook_section'))}</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
              <label style="display:flex; flex-direction:column; gap:4px; font-size:0.8rem;">
                <span>${esc(t(settingsApp, 'updates.webhook_url_label'))}</span>
                <input type="url" id="updWebhookUrlInput" value="${esc(cfg.docker_webhook_url || '')}" placeholder="http://watchtower:8080/v1/update" style="padding:7px 10px; border-radius:8px; border:1px solid rgba(255,255,255,0.15); background:rgba(0,0,0,0.25); color:inherit;">
              </label>
              <label style="display:flex; flex-direction:column; gap:4px; font-size:0.8rem;">
                <span>${esc(t(settingsApp, 'updates.webhook_token_label'))}</span>
                <input type="password" id="updWebhookTokenInput" value="" placeholder="${esc(cfg.docker_webhook_token_set ? t(settingsApp, 'updates.webhook_token_saved_placeholder') : t(settingsApp, 'updates.webhook_token_placeholder'))}" autocomplete="new-password" style="padding:7px 10px; border-radius:8px; border:1px solid rgba(255,255,255,0.15); background:rgba(0,0,0,0.25); color:inherit;">
              </label>
            </div>
            <div style="display:flex; flex-wrap:wrap; gap:16px; margin-top:8px;">
              <label style="display:flex; align-items:center; gap:8px; font-size:0.8rem; cursor:pointer;">
                <input type="checkbox" id="updWebhookLanChk" ${cfg.docker_webhook_allow_lan ? 'checked' : ''}>
                <span>${esc(t(settingsApp, 'updates.webhook_allow_lan_label'))}</span>
              </label>
              ${cfg.docker_webhook_token_set ? `
                <label style="display:flex; align-items:center; gap:8px; font-size:0.8rem; color:#f87171; cursor:pointer;">
                  <input type="checkbox" id="updClearWebhookTokenChk">
                  <span>${esc(t(settingsApp, 'updates.webhook_clear_token_label'))}</span>
                </label>
              ` : ''}
            </div>
          </div>

          <div style="margin-top:14px; display:flex; justify-content:flex-end;">
            <button type="button" id="updSaveSettingsBtn" class="sysmon-action-btn" ${state.saving ? 'disabled' : ''} style="padding:7px 16px; font-size:0.82rem;">
              💾 ${esc(t(settingsApp, 'updates.save_settings_btn'))}
            </button>
          </div>
        </div>
      </div>
    `;

    const checkBtn = container.querySelector('#updCheckNowBtn');
    if (checkBtn) checkBtn.addEventListener('click', () => loadStatus(container, settingsApp, true));

    const applyBtn = container.querySelector('#updApplyNowBtn');
    if (applyBtn) applyBtn.addEventListener('click', () => handleApplyUpdate(container, settingsApp));

    const rollbackBtn = container.querySelector('#updRollbackBtn');
    if (rollbackBtn) rollbackBtn.addEventListener('click', () => handleRollback(container, settingsApp));

    const saveBtn = container.querySelector('#updSaveSettingsBtn');
    if (saveBtn) saveBtn.addEventListener('click', () => handleSaveSettings(container, settingsApp));

    const dockerCopyBtn = container.querySelector('#updCopyDockerCmdBtn');
    if (dockerCopyBtn) {
      dockerCopyBtn.addEventListener('click', () => copyToClipboard('docker compose pull && docker compose up -d', settingsApp));
    }

    container.querySelectorAll('[data-copy-cmd]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const idx = Number(btn.dataset.copyCmd);
        const cmd = Array.isArray(env.remediation_commands) ? env.remediation_commands[idx] : '';
        if (cmd) copyToClipboard(cmd, settingsApp);
      });
    });
  }

  function render(container, settingsApp) {
    renderPanel(container, settingsApp);
    if (isSuperAdminClient() && !state.statusData && !state.loading) {
      loadStatus(container, settingsApp, false);
    }
  }

  function initBootWatcher() {
    if (state.bootCheckScheduled) return;
    state.bootCheckScheduled = true;

    const scheduleCheck = () => {
      setTimeout(() => checkBootNotification(), 1800);
    };

    if (typeof document !== 'undefined') {
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scheduleCheck, { once: true });
      } else {
        scheduleCheck();
      }
    }

    if (window.EventBus && typeof window.EventBus.on === 'function') {
      window.EventBus.on('auth:changed', () => {
        state.statusData = null;
        state.bannerDismissedSession = false;
        if (isSuperAdminClient()) {
          setTimeout(() => checkBootNotification(), 600);
        } else {
          removeBootBanner();
        }
      });
    }
  }

  window.AtelierUpdatesPanel = {
    render,
    checkBootNotification,
    openUpdatesTab,
    isSuperAdminClient
  };

  initBootWatcher();
})(window, document);
