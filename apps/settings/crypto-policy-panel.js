/**
 * Atelier by GallusTech - SuperAdmin Cryptographic Policy & E2EE Panel
 * (Phase J, Lot 1 — Binary WebDAV vs E2EE User Spaces + Level-5 Post-Quantum Suites)
 */
(function (window) {
  'use strict';

  const state = {
    loading: false,
    saving: false,
    rewrapping: false,
    verifyingTee: false,
    overview: null,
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

  async function loadOverview(container, settingsApp) {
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
      const res = await api.get('crypto_get_admin_overview');
      if (res && res.success) {
        state.overview = res;
        if (res.policy && window.sys && window.sys.e2ee && typeof window.sys.e2ee.setPolicy === 'function') {
          window.sys.e2ee.setPolicy(res.policy);
        }
      } else {
        state.error = (res && res.error) || t(settingsApp, 'crypto_admin.err_load');
      }
    } catch (e) {
      state.error = (e && e.message) || t(settingsApp, 'crypto_admin.err_load');
    } finally {
      state.loading = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleSavePolicy(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.saving) return;

    const modeRadio = container.querySelector('input[name="cryptoStorageMode"]:checked');
    const mode = modeRadio ? modeRadio.value : 'standard_webdav';
    const curMode = (state.overview && state.overview.policy && state.overview.policy.user_storage_mode) || 'standard_webdav';

    if (curMode !== 'e2ee_encrypted' && mode === 'e2ee_encrypted') {
      const confirmMsg = t(settingsApp, 'crypto_admin.confirm_enable_e2ee');
      const ok = settingsApp && settingsApp.dialog && typeof settingsApp.dialog.confirm === 'function'
        ? await settingsApp.dialog.confirm({
            title: t(settingsApp, 'crypto_admin.mode_e2ee_title'),
            message: confirmMsg,
            confirmText: t(settingsApp, 'crypto_admin.save_btn')
          })
        : window.confirm(confirmMsg);
      if (!ok) return;
    }

    const suiteSel = container.querySelector('#cryptoSuiteSelect');
    const memInp = container.querySelector('#cryptoArgonMem');
    const iterInp = container.querySelector('#cryptoArgonIter');
    const parInp = container.querySelector('#cryptoArgonPar');
    const chunkInp = container.querySelector('#cryptoChunkMb');
    const recChk = container.querySelector('#cryptoRequireRecoveryChk');
    const padSel = container.querySelector('#cryptoPaddingMode');
    const opaqueChk = container.querySelector('#cryptoOpaqueManifestChk');
    const aiModeSel = container.querySelector('#cryptoAiE2eeMode');
    const sovDomInp = container.querySelector('#cryptoSovereignDomains');
    const pseudoChk = container.querySelector('#cryptoPseudonymizeLogsChk');
    const retInp = container.querySelector('#cryptoLogRetentionDays');

    const aiE2eeMode = aiModeSel ? aiModeSel.value : 'sovereign_only';
    const prevAiMode = (state.overview && state.overview.policy && state.overview.policy.ai_e2ee_mode) || 'sovereign_only';

    if (mode === 'e2ee_encrypted' && aiE2eeMode === 'allow_cloud_with_warning' && prevAiMode !== 'allow_cloud_with_warning') {
      const warnConfirm = t(settingsApp, 'crypto_admin.confirm_allow_cloud_ai_e2ee');
      const okWarn = settingsApp && settingsApp.dialog && typeof settingsApp.dialog.confirm === 'function'
        ? await settingsApp.dialog.confirm({
            title: t(settingsApp, 'crypto_admin.ai_mode_allow_warn'),
            message: warnConfirm,
            confirmText: t(settingsApp, 'crypto_admin.save_btn')
          })
        : window.confirm(warnConfirm);
      if (!okWarn) return;
    }

    const policy = {
      user_storage_mode: mode,
      active_suite_id: suiteSel ? suiteSel.value : 'p384-mlkem1024-aes256gcm-sha384',
      argon2_memory_kb: memInp ? Number(memInp.value) : 65536,
      argon2_iterations: iterInp ? Number(iterInp.value) : 3,
      argon2_parallelism: parInp ? Number(parInp.value) : 1,
      chunk_size_mb: chunkInp ? Number(chunkInp.value) : 2,
      require_recovery_key_confirm: recChk ? recChk.checked : true,
      padding_mode: padSel ? padSel.value : 'none',
      opaque_metadata_manifest: opaqueChk ? opaqueChk.checked : false,
      ai_e2ee_mode: aiE2eeMode,
      block_third_party_cloud_ai: aiE2eeMode === 'sovereign_only',
      sovereign_ai_domains: sovDomInp ? sovDomInp.value : '',
      pseudonymize_logs: pseudoChk ? pseudoChk.checked : false,
      log_retention_days: retInp ? Number(retInp.value) : 90
    };

    state.saving = true;
    renderPanel(container, settingsApp);

    try {
      const res = await api.post('crypto_save_policy', { policy });
      if (res && res.success) {
        if (res.policy && window.sys && window.sys.e2ee && typeof window.sys.e2ee.setPolicy === 'function') {
          window.sys.e2ee.setPolicy(res.policy);
        }
        if (window.EventBus && typeof window.EventBus.emit === 'function') {
          window.EventBus.emit('crypto:policy:changed', res.policy || policy);
        }
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(
            res.backup_filename
              ? t(settingsApp, 'crypto_admin.saved_with_backup_toast', { backup: res.backup_filename })
              : t(settingsApp, 'crypto_admin.saved_toast')
          );
        }
        await loadOverview(container, settingsApp);
      } else {
        const err = (res && res.error) || t(settingsApp, 'crypto_admin.err_save');
        if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
        state.error = err;
      }
    } catch (e) {
      const err = (e && e.message) || t(settingsApp, 'crypto_admin.err_save');
      if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
      state.error = err;
    } finally {
      state.saving = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleTriggerRewrap(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.rewrapping) return;

    const ok = settingsApp && settingsApp.dialog && typeof settingsApp.dialog.confirm === 'function'
      ? await settingsApp.dialog.confirm({
          title: t(settingsApp, 'crypto_admin.rewrap_btn'),
          message: t(settingsApp, 'crypto_admin.rewrap_confirm'),
          confirmText: t(settingsApp, 'crypto_admin.rewrap_btn')
        })
      : window.confirm(t(settingsApp, 'crypto_admin.rewrap_confirm'));
    if (!ok) return;

    state.rewrapping = true;
    renderPanel(container, settingsApp);
    try {
      const res = await api.post('crypto_trigger_rewrap', {});
      if (res && res.success) {
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(t(settingsApp, 'crypto_admin.rewrap_done_toast', { gen: (res.policy && res.policy.suite_generation) || 1 }));
        }
        await loadOverview(container, settingsApp);
      } else {
        if (settingsApp && settingsApp.toast) settingsApp.toast.error((res && res.error) || t(settingsApp, 'crypto_admin.err_save'));
      }
    } finally {
      state.rewrapping = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleVerifyTee(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.verifyingTee) return;
    const epInp = container.querySelector('#cryptoTeeEndpoint');
    const measInp = container.querySelector('#cryptoTeeExpectedMeas');
    const tokInp = container.querySelector('#cryptoTeeTokenInput');
    const pkInp = container.querySelector('#cryptoTeePubKeyInput');
    const lanChk = container.querySelector('#cryptoTeeAllowLanChk');

    const endpoint = epInp ? epInp.value.trim() : '';
    const token = tokInp ? tokInp.value.trim() : '';
    const publicKey = pkInp ? pkInp.value.trim() : '';
    const expectedMeas = measInp ? measInp.value.trim() : '';
    const allowLan = lanChk ? lanChk.checked : false;

    if (!endpoint) {
      if (settingsApp && settingsApp.toast) settingsApp.toast.error(t(settingsApp, 'crypto_admin.tee_err_verify'));
      return;
    }

    state.verifyingTee = true;
    state.error = null;
    renderPanel(container, settingsApp);
    try {
      const payload = {
        endpoint,
        domain: endpoint,
        expected_measurement_sha384: expectedMeas,
        allow_private_lan: allowLan
      };
      if (token) payload.token = token;
      if (publicKey) payload.public_key_pem = publicKey;
      const res = await api.post('crypto_verify_tee_attestation', payload);
      if (res && res.success) {
        const hw = (res.attestation && res.attestation.hardware_model) || 'TEE';
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(t(settingsApp, 'crypto_admin.tee_verified_toast', { hw }));
        }
        await loadOverview(container, settingsApp);
      } else {
        const err = (res && res.error) || t(settingsApp, 'crypto_admin.tee_err_verify');
        state.error = err;
        if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
      }
    } catch (e) {
      const err = (e && e.message) || t(settingsApp, 'crypto_admin.tee_err_verify');
      state.error = err;
      if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
    } finally {
      state.verifyingTee = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleRevokeTee(domain, container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || !domain) return;
    try {
      const res = await api.post('crypto_revoke_tee_attestation', { domain });
      if (res && res.success) {
        if (settingsApp && settingsApp.toast) {
          settingsApp.toast.success(t(settingsApp, 'crypto_admin.tee_revoked_toast', { domain }));
        }
        await loadOverview(container, settingsApp);
      }
    } catch (e) {}
  }

  function renderPanel(container, settingsApp) {
    if (!container) return;

    if (!isSuperAdminClient()) {
      container.innerHTML = `
        <div class="settings-card" style="padding:20px;background:var(--bg-card);border:1px solid var(--border-color);color:var(--text-main);">
          <h3 style="margin:0 0 8px 0;">🔒 ${esc(t(settingsApp, 'crypto_admin.superadmin_only_title'))}</h3>
          <p style="margin:0;font-size:0.86rem;color:var(--text-muted);">${esc(t(settingsApp, 'crypto_admin.superadmin_only_desc'))}</p>
        </div>
      `;
      return;
    }

    const ov = state.overview;
    const pol = (ov && ov.policy) || {
      user_storage_mode: 'standard_webdav',
      active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
      argon2_memory_kb: 65536,
      argon2_iterations: 3,
      argon2_parallelism: 1,
      chunk_size_mb: 2,
      require_recovery_key_confirm: true,
      suite_generation: 1,
      suites: []
    };
    const diag = (ov && ov.diagnostics) || {};
    const summary = (ov && ov.summary) || { total_users: 0, initialized: 0, migrated: 0, needs_rewrap: 0 };
    const users = Array.isArray(ov && ov.users) ? ov.users : [];
    const suites = Array.isArray(pol.suites) && pol.suites.length > 0 ? pol.suites : [
      { id: 'p384-mlkem1024-aes256gcm-sha384', label: 'Hybride P-384 + ML-KEM-1024 (AES-256-GCM / SHA-384)' },
      { id: 'p521-mlkem1024-aes256gcm-sha512', label: 'Hybride P-521 + ML-KEM-1024 (AES-256-GCM / SHA-512)' },
      { id: 'mlkem1024-pure-aes256gcm-sha512', label: 'PQC Pur ML-KEM-1024 (Zéro ECC, AES-256-GCM / SHA-512)' }
    ];

    const isE2ee = pol.user_storage_mode === 'e2ee_encrypted';
    const curPadMode = pol.padding_mode || 'none';
    const curAiMode = pol.ai_e2ee_mode || (pol.block_third_party_cloud_ai === false ? 'allow_cloud_with_warning' : 'sovereign_only');
    const padEstimateKey = (m) => (m === 'block_64k' ? 'crypto_admin.padding_est_64k' : (m === 'pow2' ? 'crypto_admin.padding_est_pow2' : 'crypto_admin.padding_est_none'));
    const inputStyle = 'padding:7px 10px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.82rem;width:100%;box-sizing:border-box;';
    const cardStyle = 'padding:16px;border-radius:12px;background:var(--bg-card);border:1px solid var(--border-color);color:var(--text-main);';

    const usersRows = users.length === 0
      ? `<div style="font-size:0.82rem;color:var(--text-muted);">${esc(t(settingsApp, 'crypto_admin.no_users'))}</div>`
      : `<div style="display:flex;flex-direction:column;gap:6px;margin-top:8px;">
          ${users.map(u => {
            const mig = u.migration || {};
            const stKey = u.needs_rewrap
              ? 'crypto_admin.user_status_rewrap'
              : (u.initialized ? (mig.status === 'completed' ? 'crypto_admin.user_status_ready' : 'crypto_admin.user_status_migrating') : 'crypto_admin.user_status_pending');
            const badgeBorder = u.needs_rewrap ? '#f59e0b' : (u.initialized ? '#22c55e' : 'var(--border-color)');
            const progressTxt = (mig.total_files > 0) ? ` (${mig.encrypted_files || 0}/${mig.total_files})` : '';
            return `
              <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:8px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);">
                <div style="font-size:0.83rem;">
                  <strong>${esc(u.display_name || u.username)}</strong> <span style="color:var(--text-muted);">@${esc(u.username)} · ${esc(u.role)}</span>
                  ${u.suite_id ? `<div style="font-size:0.74rem;color:var(--text-muted);font-family:monospace;">${esc(u.suite_id)} (gen ${u.suite_generation})</div>` : ''}
                </div>
                <span style="padding:3px 9px;border-radius:999px;font-size:0.75rem;font-weight:600;border:1px solid ${badgeBorder};background:var(--bg-card);color:var(--text-main);">
                  ${esc(t(settingsApp, stKey))}${esc(progressTxt)}
                </span>
              </div>
            `;
          }).join('')}
        </div>`;

    container.innerHTML = `
      <div style="display:flex;flex-direction:column;gap:14px;">
        <div class="settings-card" style="${cardStyle}">
          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:10px;">
            <div>
              <h3 style="margin:0 0 6px 0;">🛡️ ${esc(t(settingsApp, 'crypto_admin.title'))}</h3>
              <p style="margin:0;font-size:0.83rem;color:var(--text-muted);">${esc(t(settingsApp, 'crypto_admin.subtitle'))}</p>
            </div>
            <span style="padding:4px 10px;border-radius:999px;font-size:0.76rem;font-weight:700;background:var(--bg-main);border:1px solid var(--accent-primary);color:var(--text-main);">
              🚫 ${esc(t(settingsApp, 'crypto_admin.floor_badge'))}
            </span>
          </div>
          ${state.error ? `<div style="margin-top:10px;padding:8px 10px;border-radius:8px;border:1px solid #ef4444;background:var(--bg-main);color:#ef4444;font-size:0.8rem;">⚠️ ${esc(state.error)}</div>` : ''}
        </div>

        <!-- Binary Choice: WebDAV vs Full User-Space E2EE -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 6px 0;font-size:0.93rem;">🔀 ${esc(t(settingsApp, 'crypto_admin.binary_choice_title'))}</h4>
          <div style="padding:10px 12px;border-radius:8px;background:var(--sidebar-bg);border:1px solid var(--border-color);font-size:0.81rem;color:var(--text-main);margin-bottom:12px;">
            ℹ️ ${esc(t(settingsApp, 'crypto_admin.public_media_notice'))}
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;">
            <label style="display:flex;flex-direction:column;gap:6px;padding:14px;border-radius:10px;cursor:pointer;background:var(--bg-main);border:2px solid ${!isE2ee ? 'var(--accent-primary)' : 'var(--border-color)'};">
              <div style="display:flex;align-items:center;gap:8px;font-weight:700;font-size:0.88rem;">
                <input type="radio" name="cryptoStorageMode" value="standard_webdav" ${!isE2ee ? 'checked' : ''} />
                <span>💾 ${esc(t(settingsApp, 'crypto_admin.mode_standard_title'))}</span>
              </div>
              <div style="font-size:0.79rem;color:var(--text-muted);line-height:1.45;">
                ${esc(t(settingsApp, 'crypto_admin.mode_standard_desc'))}
              </div>
            </label>

            <label style="display:flex;flex-direction:column;gap:6px;padding:14px;border-radius:10px;cursor:pointer;background:var(--bg-main);border:2px solid ${isE2ee ? 'var(--accent-primary)' : 'var(--border-color)'};">
              <div style="display:flex;align-items:center;gap:8px;font-weight:700;font-size:0.88rem;">
                <input type="radio" name="cryptoStorageMode" value="e2ee_encrypted" ${isE2ee ? 'checked' : ''} />
                <span>🔐 ${esc(t(settingsApp, 'crypto_admin.mode_e2ee_title'))}</span>
              </div>
              <div style="font-size:0.79rem;color:var(--text-muted);line-height:1.45;">
                ${esc(t(settingsApp, 'crypto_admin.mode_e2ee_desc'))}
              </div>
            </label>
          </div>
        </div>

        <!-- Level-5 Post-Quantum Suite & KDF Parameters -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 10px 0;font-size:0.93rem;">⚛️ ${esc(t(settingsApp, 'crypto_admin.suite_section_title'))}</h4>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;grid-column:1 / -1;">
              <span>${esc(t(settingsApp, 'crypto_admin.suite_label'))}</span>
              <select id="cryptoSuiteSelect" style="${inputStyle}">
                ${suites.map(s => `<option value="${esc(s.id)}" ${pol.active_suite_id === s.id ? 'selected' : ''}>${esc(s.label || s.id)}</option>`).join('')}
              </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'crypto_admin.argon_mem_label'))}</span>
              <input type="number" id="cryptoArgonMem" min="16384" max="524288" step="1024" value="${esc(pol.argon2_memory_kb)}" style="${inputStyle}" />
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'crypto_admin.argon_iter_label'))}</span>
              <input type="number" id="cryptoArgonIter" min="2" max="10" step="1" value="${esc(pol.argon2_iterations)}" style="${inputStyle}" />
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'crypto_admin.argon_par_label'))}</span>
              <input type="number" id="cryptoArgonPar" min="1" max="4" step="1" value="${esc(pol.argon2_parallelism)}" style="${inputStyle}" />
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'crypto_admin.chunk_mb_label'))}</span>
              <input type="number" id="cryptoChunkMb" min="1" max="4" step="1" value="${esc(pol.chunk_size_mb)}" style="${inputStyle}" />
            </label>
          </div>
          <label style="display:flex;align-items:center;gap:8px;margin-top:12px;font-size:0.82rem;cursor:pointer;">
            <input type="checkbox" id="cryptoRequireRecoveryChk" ${pol.require_recovery_key_confirm ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'crypto_admin.require_recovery_label'))}</span>
          </label>
        </div>

        <!-- Lot 2: Blob Padding, Sovereign AI Isolation & Log Minimization -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 10px 0;font-size:0.93rem;">🛡️ ${esc(t(settingsApp, 'crypto_admin.lot2_title'))}</h4>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'crypto_admin.padding_label'))}</span>
              <select id="cryptoPaddingMode" style="${inputStyle}">
                <option value="none" ${curPadMode === 'none' ? 'selected' : ''}>${esc(t(settingsApp, 'crypto_admin.padding_none'))}</option>
                <option value="block_64k" ${curPadMode === 'block_64k' ? 'selected' : ''}>${esc(t(settingsApp, 'crypto_admin.padding_64k'))}</option>
                <option value="pow2" ${curPadMode === 'pow2' ? 'selected' : ''}>${esc(t(settingsApp, 'crypto_admin.padding_pow2'))}</option>
              </select>
              <span id="cryptoPaddingEstimate" style="font-size:0.74rem;color:var(--text-muted);padding:3px 2px;">${esc(t(settingsApp, padEstimateKey(curPadMode)))}</span>
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'crypto_admin.log_retention_label'))}</span>
              <input type="number" id="cryptoLogRetentionDays" min="7" max="3650" step="1" value="${esc(pol.log_retention_days || 90)}" style="${inputStyle}" />
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;grid-column:1 / -1;">
              <span>${esc(t(settingsApp, 'crypto_admin.ai_mode_label'))}</span>
              <select id="cryptoAiE2eeMode" style="${inputStyle}">
                <option value="sovereign_only" ${curAiMode === 'sovereign_only' ? 'selected' : ''}>🛡️ ${esc(t(settingsApp, 'crypto_admin.ai_mode_sovereign_only'))}</option>
                <option value="cloud_no_e2ee_context" ${curAiMode === 'cloud_no_e2ee_context' ? 'selected' : ''}>⚖️ ${esc(t(settingsApp, 'crypto_admin.ai_mode_cloud_no_e2ee'))}</option>
                <option value="allow_cloud_with_warning" ${curAiMode === 'allow_cloud_with_warning' ? 'selected' : ''}>⚠️ ${esc(t(settingsApp, 'crypto_admin.ai_mode_allow_warn'))}</option>
              </select>
            </label>
            <div id="cryptoAiModeWarnBox" style="grid-column:1 / -1;display:${curAiMode === 'allow_cloud_with_warning' ? 'block' : 'none'};padding:9px 12px;border-radius:8px;background:var(--bg-main);border:1px solid #f59e0b;color:var(--text-main);font-size:0.78rem;line-height:1.45;">
              ⚠️ ${esc(t(settingsApp, 'crypto_admin.ai_mode_warn_notice'))}
            </div>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;grid-column:1 / -1;">
              <span>${esc(t(settingsApp, 'crypto_admin.sovereign_domains_label'))}</span>
              <input type="text" id="cryptoSovereignDomains" value="${esc(Array.isArray(pol.sovereign_ai_domains) ? pol.sovereign_ai_domains.join(', ') : '')}" placeholder="llm.mon-domaine.fr, tee.enclave.local" style="${inputStyle}" />
            </label>
          </div>
          <label style="display:flex;align-items:center;gap:8px;margin-top:12px;font-size:0.82rem;cursor:pointer;">
            <input type="checkbox" id="cryptoOpaqueManifestChk" ${pol.opaque_metadata_manifest ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'crypto_admin.opaque_manifest_label'))}</span>
          </label>
          <label style="display:flex;align-items:center;gap:8px;margin-top:8px;font-size:0.82rem;cursor:pointer;">
            <input type="checkbox" id="cryptoPseudonymizeLogsChk" ${pol.pseudonymize_logs ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'crypto_admin.pseudonymize_logs_label'))}</span>
          </label>

          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid var(--border-color);">
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <button type="button" id="cryptoRewrapBtn" class="sysmon-action-btn" ${state.rewrapping ? 'disabled' : ''} style="padding:7px 14px;font-size:0.8rem;">
                🔁 ${esc(t(settingsApp, 'crypto_admin.rewrap_btn'))} (gen ${esc(pol.suite_generation || 1)})
              </button>
              <button type="button" id="cryptoOpenVaultMgrBtn" class="sysmon-action-btn" style="padding:7px 14px;font-size:0.8rem;">
                🔐 ${esc(t(settingsApp, 'crypto_admin.open_vault_mgr_btn'))}
              </button>
            </div>
            <button type="button" id="cryptoSavePolicyBtn" class="sysmon-action-btn" ${state.saving ? 'disabled' : ''} style="padding:8px 18px;font-size:0.83rem;background:var(--accent-primary);color:#fff;border:none;font-weight:600;">
              💾 ${esc(state.saving ? t(settingsApp, 'crypto_admin.saving') : t(settingsApp, 'crypto_admin.save_btn'))}
            </button>
          </div>
        </div>

        <!-- Confidential Computing / GPU TEE Remote Attestation (NVIDIA H100/B200, AMD SEV-SNP, Intel TDX) -->
        <div class="settings-card" id="cryptoTeeCard" style="${cardStyle}">
          <h4 style="margin:0 0 6px 0;font-size:0.93rem;">🔐 ${esc(t(settingsApp, 'crypto_admin.tee_section_title'))}</h4>
          <p style="margin:0 0 10px 0;font-size:0.79rem;color:var(--text-muted);">${esc(t(settingsApp, 'crypto_admin.tee_section_desc'))}</p>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'crypto_admin.tee_endpoint_label'))}</span>
              <input type="text" id="cryptoTeeEndpoint" placeholder="https://tee.enclave.local/.well-known/tee-attestation" style="${inputStyle}" />
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'crypto_admin.tee_expected_meas_label'))}</span>
              <input type="text" id="cryptoTeeExpectedMeas" placeholder="SHA-384 (optionnel)" style="${inputStyle}" />
            </label>
          </div>
          <label style="display:flex;align-items:center;gap:8px;margin-top:8px;font-size:0.8rem;cursor:pointer;">
            <input type="checkbox" id="cryptoTeeAllowLanChk" />
            <span>${esc(t(settingsApp, 'crypto_admin.tee_allow_lan_label'))}</span>
          </label>
          <details style="margin-top:8px;padding:8px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);font-size:0.79rem;">
            <summary style="cursor:pointer;font-weight:600;color:var(--text-main);">${esc(t(settingsApp, 'crypto_admin.tee_offline_toggle'))}</summary>
            <div style="display:flex;flex-direction:column;gap:8px;margin-top:8px;">
              <label style="display:flex;flex-direction:column;gap:4px;">
                <span>${esc(t(settingsApp, 'crypto_admin.tee_token_label'))}</span>
                <textarea id="cryptoTeeTokenInput" rows="2" placeholder="eyJhbGciOiJFUzM4NCIs..." style="${inputStyle};font-family:monospace;"></textarea>
              </label>
              <label style="display:flex;flex-direction:column;gap:4px;">
                <span>${esc(t(settingsApp, 'crypto_admin.tee_pubkey_label'))}</span>
                <textarea id="cryptoTeePubKeyInput" rows="2" placeholder="-----BEGIN PUBLIC KEY----- ... ou JWK EC P-384" style="${inputStyle};font-family:monospace;"></textarea>
              </label>
            </div>
          </details>
          <div style="display:flex;justify-content:flex-end;margin-top:10px;">
            <button type="button" id="cryptoVerifyTeeBtn" class="sysmon-action-btn" ${state.verifyingTee ? 'disabled' : ''} style="padding:7px 14px;font-size:0.8rem;">
              🛡️ ${esc(state.verifyingTee ? t(settingsApp, 'crypto_admin.tee_verifying') : t(settingsApp, 'crypto_admin.tee_verify_btn'))}
            </button>
          </div>
          <div id="cryptoTeeList" style="display:flex;flex-direction:column;gap:6px;margin-top:10px;">
            ${Array.isArray(ov && ov.tee_attestations) && ov.tee_attestations.length > 0
              ? ov.tee_attestations.map(a => `
                  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:8px 10px;border-radius:8px;background:var(--bg-main);border:1px solid ${a.valid ? '#22c55e' : '#f59e0b'};">
                    <div style="font-size:0.8rem;">
                      <strong>${esc(a.domain)}</strong>
                      <span style="color:var(--text-muted);"> · ${esc(a.hardware_model || a.tee_type)} · ${esc(a.signature_alg)}</span>
                      ${a.measurement_sha384 ? `<div style="font-size:0.72rem;color:var(--text-muted);font-family:monospace;">${esc(String(a.measurement_sha384).slice(0, 32))}…</div>` : ''}
                    </div>
                    <div style="display:flex;align-items:center;gap:6px;">
                      <span style="padding:2px 8px;border-radius:999px;font-size:0.73rem;font-weight:600;border:1px solid ${a.valid ? '#22c55e' : '#f59e0b'};background:var(--bg-card);color:var(--text-main);">
                        ${a.valid ? '✅ ' + esc(t(settingsApp, 'crypto_admin.tee_status_valid')) : '⚠️ ' + esc(t(settingsApp, 'crypto_admin.tee_status_expired'))}
                      </span>
                      <button type="button" class="sysmon-action-btn crypto-tee-revoke-btn" data-tee-domain="${esc(a.domain)}" style="padding:3px 8px;font-size:0.73rem;">
                        ${esc(t(settingsApp, 'crypto_admin.tee_revoke_btn'))}
                      </button>
                    </div>
                  </div>
                `).join('')
              : `<div style="font-size:0.79rem;color:var(--text-muted);">${esc(t(settingsApp, 'crypto_admin.tee_empty'))}</div>`}
          </div>
        </div>

        <!-- Isolation Diagnostics & Migration Tracker -->
        <div class="settings-card" style="${cardStyle}">
          <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
            <h4 style="margin:0;font-size:0.93rem;">📊 ${esc(t(settingsApp, 'crypto_admin.migration_title'))}</h4>
            <button type="button" id="cryptoRefreshBtn" class="sysmon-action-btn" ${state.loading ? 'disabled' : ''} style="padding:5px 12px;font-size:0.78rem;">
              🔄 ${esc(t(settingsApp, 'crypto_admin.refresh_btn'))}
            </button>
          </div>
          <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;font-size:0.78rem;">
            <span style="padding:4px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);">
              ${esc(t(settingsApp, 'crypto_admin.diag_webdav_users'))}: <strong>${esc(diag.webdav_users_disabled ? t(settingsApp, 'crypto_admin.status_disabled') : t(settingsApp, 'crypto_admin.status_enabled'))}</strong>
            </span>
            <span style="padding:4px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);">
              ${esc(t(settingsApp, 'crypto_admin.diag_user_thumbs'))}: <strong>${esc(diag.user_thumbs_plaintext_count ?? 0)}</strong>
            </span>
            <span style="padding:4px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);">
              ${esc(t(settingsApp, 'crypto_admin.diag_accounts_ready', { ready: summary.initialized, total: summary.total_users }))}
            </span>
          </div>
          ${usersRows}
        </div>
      </div>
    `;

    const saveBtn = container.querySelector('#cryptoSavePolicyBtn');
    if (saveBtn) saveBtn.addEventListener('click', () => handleSavePolicy(container, settingsApp));
    const rewrapBtn = container.querySelector('#cryptoRewrapBtn');
    if (rewrapBtn) rewrapBtn.addEventListener('click', () => handleTriggerRewrap(container, settingsApp));
    const vaultMgrBtn = container.querySelector('#cryptoOpenVaultMgrBtn');
    if (vaultMgrBtn) vaultMgrBtn.addEventListener('click', () => {
      if (window.sys && window.sys.e2ee && typeof window.sys.e2ee.openVaultManagerModal === 'function') {
        window.sys.e2ee.openVaultManagerModal();
      }
    });
    const refBtn = container.querySelector('#cryptoRefreshBtn');
    if (refBtn) refBtn.addEventListener('click', () => loadOverview(container, settingsApp));
    const padSelEl = container.querySelector('#cryptoPaddingMode');
    const padEstEl = container.querySelector('#cryptoPaddingEstimate');
    if (padSelEl && padEstEl) {
      padSelEl.addEventListener('change', () => {
        padEstEl.textContent = t(settingsApp, padEstimateKey(padSelEl.value));
      });
    }
    const aiModeSelEl = container.querySelector('#cryptoAiE2eeMode');
    const aiWarnBoxEl = container.querySelector('#cryptoAiModeWarnBox');
    if (aiModeSelEl && aiWarnBoxEl) {
      aiModeSelEl.addEventListener('change', () => {
        aiWarnBoxEl.style.display = aiModeSelEl.value === 'allow_cloud_with_warning' ? 'block' : 'none';
      });
    }
    const verifyTeeBtn = container.querySelector('#cryptoVerifyTeeBtn');
    if (verifyTeeBtn) verifyTeeBtn.addEventListener('click', () => handleVerifyTee(container, settingsApp));
    container.querySelectorAll('.crypto-tee-revoke-btn').forEach(btn => {
      btn.addEventListener('click', () => handleRevokeTee(btn.dataset.teeDomain, container, settingsApp));
    });
  }

  function render(container, settingsApp) {
    renderPanel(container, settingsApp);
    if (isSuperAdminClient() && !state.overview && !state.loading) {
      loadOverview(container, settingsApp);
    }
  }

  window.AtelierCryptoPolicyPanel = {
    render,
    isSuperAdminClient
  };
})(window);
