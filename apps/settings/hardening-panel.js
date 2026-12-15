/**
 * Atelier by GallusTech - SuperAdmin Kernel Hardening & Certification Panel
 * (Phase J, Lot 3 — Passkeys FIDO2, Strict Nonce CSP & Origin Isolation, KMS/HSM & Fail-Closed Crypto, Chained Audit & SIEM)
 */
(function (window) {
  'use strict';

  const state = {
    loading: false,
    saving: false,
    testingKms: false,
    rotatingKms: false,
    verifyingAudit: false,
    testingSiem: false,
    registeringPasskey: false,
    overview: null,
    kmsResult: null,
    siemResult: null,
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
      const res = await api.get('hardening_get_overview');
      if (res && res.success) {
        state.overview = res;
      } else {
        state.error = (res && res.error) || t(settingsApp, 'hardening.err_load');
      }
    } catch (e) {
      state.error = (e && e.message) || t(settingsApp, 'hardening.err_load');
    } finally {
      state.loading = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleSavePolicy(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.saving) return;

    const val = (sel, fallback) => {
      const el = container.querySelector(sel);
      return el ? el.value : fallback;
    };
    const chk = (sel, fallback) => {
      const el = container.querySelector(sel);
      return el ? Boolean(el.checked) : fallback;
    };

    const policy = {
      webauthn_policy: val('#hardWebauthnPolicy', 'optional'),
      webauthn_require_attestation: chk('#hardWebauthnAttest', false),
      webauthn_enforce_p384: chk('#hardWebauthnP384', false),
      webauthn_trusted_ca_pems: val('#hardWebauthnTrustedCas', ''),
      webauthn_allowed_aaguids: val('#hardWebauthnAllowedAaguids', ''),
      csp_mode: val('#hardCspMode', 'legacy'),
      external_apps_origin: val('#hardExtOrigin', ''),
      fail_closed_crypto: chk('#hardFailClosed', false),
      kms_provider: val('#hardKmsProvider', 'local_file'),
      kms_endpoint: val('#hardKmsEndpoint', ''),
      kms_allow_lan: chk('#hardKmsAllowLan', false),
      kms_token: val('#hardKmsToken', ''),
      siem_enabled: chk('#hardSiemEnabled', false),
      siem_format: val('#hardSiemFormat', 'cef'),
      siem_endpoint: val('#hardSiemEndpoint', ''),
      siem_allow_lan: chk('#hardSiemAllowLan', false),
      siem_secret: val('#hardSiemSecret', '')
    };

    state.saving = true;
    renderPanel(container, settingsApp);
    try {
      const res = await api.post('hardening_save_policy', { policy });
      if (res && res.success) {
        if (settingsApp && settingsApp.toast) settingsApp.toast.success(t(settingsApp, 'hardening.saved_toast'));
        await loadOverview(container, settingsApp);
      } else {
        const err = (res && res.error) || t(settingsApp, 'hardening.err_save');
        state.error = err;
        if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
      }
    } catch (e) {
      const err = (e && e.message) || t(settingsApp, 'hardening.err_save');
      state.error = err;
      if (settingsApp && settingsApp.toast) settingsApp.toast.error(err);
    } finally {
      state.saving = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleTestKms(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.testingKms) return;
    state.testingKms = true;
    renderPanel(container, settingsApp);
    try {
      const res = await api.post('hardening_test_kms', {
        kms_provider: (container.querySelector('#hardKmsProvider') || {}).value,
        kms_endpoint: (container.querySelector('#hardKmsEndpoint') || {}).value,
        kms_allow_lan: Boolean((container.querySelector('#hardKmsAllowLan') || {}).checked),
        kms_token: (container.querySelector('#hardKmsToken') || {}).value
      });
      state.kmsResult = res;
      if (settingsApp && settingsApp.toast) {
        if (res && res.success) settingsApp.toast.success(res.detail || t(settingsApp, 'hardening.kms_test_ok'));
        else settingsApp.toast.error((res && res.error) || t(settingsApp, 'hardening.kms_test_fail'));
      }
    } finally {
      state.testingKms = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleRotateKms(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.rotatingKms) return;
    const msg = t(settingsApp, 'hardening.kms_rotate_confirm');
    const ok = (settingsApp && settingsApp.dialog && typeof settingsApp.dialog.confirm === 'function')
      ? await settingsApp.dialog.confirm({ title: t(settingsApp, 'hardening.kms_rotate_btn'), message: msg })
      : window.confirm(msg);
    if (!ok) return;

    state.rotatingKms = true;
    renderPanel(container, settingsApp);
    try {
      const res = await api.post('hardening_rotate_vault_key', {});
      if (res && res.success) {
        if (settingsApp && settingsApp.toast) settingsApp.toast.success(t(settingsApp, 'hardening.kms_rotate_ok', { gen: res.key_generation || 1 }));
        await loadOverview(container, settingsApp);
      } else if (settingsApp && settingsApp.toast) {
        settingsApp.toast.error((res && res.error) || t(settingsApp, 'hardening.err_save'));
      }
    } finally {
      state.rotatingKms = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleVerifyAuditChain(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.verifyingAudit) return;
    state.verifyingAudit = true;
    renderPanel(container, settingsApp);
    try {
      const res = await api.get('hardening_verify_audit_chain', { limit: 500 });
      if (res && res.success && state.overview) {
        state.overview.audit_chain = res;
      }
      if (settingsApp && settingsApp.toast) {
        if (res && res.valid) settingsApp.toast.success(t(settingsApp, 'hardening.audit_valid_toast', { count: res.checked || 0 }));
        else settingsApp.toast.error(t(settingsApp, 'hardening.audit_broken_toast', { broken: (res && res.broken_count) || 1 }));
      }
    } finally {
      state.verifyingAudit = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleTestSiem(container, settingsApp) {
    const api = getApi(settingsApp);
    if (!api || state.testingSiem) return;
    state.testingSiem = true;
    renderPanel(container, settingsApp);
    try {
      const res = await api.post('hardening_test_siem', {
        siem_endpoint: (container.querySelector('#hardSiemEndpoint') || {}).value,
        siem_format: (container.querySelector('#hardSiemFormat') || {}).value,
        siem_allow_lan: Boolean((container.querySelector('#hardSiemAllowLan') || {}).checked)
      });
      state.siemResult = res;
      if (settingsApp && settingsApp.toast) {
        if (res && res.success) settingsApp.toast.success(t(settingsApp, 'hardening.siem_test_ok'));
        else settingsApp.toast.error((res && res.error) || t(settingsApp, 'hardening.siem_test_fail'));
      }
    } finally {
      state.testingSiem = false;
      renderPanel(container, settingsApp);
    }
  }

  async function handleRegisterPasskey(container, settingsApp) {
    const webauthn = window.sys && window.sys.webauthn;
    if (!webauthn || state.registeringPasskey) return;
    const labelInp = container.querySelector('#hardPasskeyLabel');
    const label = (labelInp && labelInp.value.trim()) || 'Passkey';
    state.registeringPasskey = true;
    renderPanel(container, settingsApp);
    try {
      const cred = await webauthn.registerPasskey(label);
      if (settingsApp && settingsApp.toast) {
        settingsApp.toast.success(t(settingsApp, 'hardening.passkey_reg_ok', { label: cred.label, curve: cred.curve }));
      }
      await loadOverview(container, settingsApp);
    } catch (e) {
      if (settingsApp && settingsApp.toast) {
        settingsApp.toast.error((e && e.message) || t(settingsApp, 'hardening.passkey_reg_fail'));
      }
    } finally {
      state.registeringPasskey = false;
      renderPanel(container, settingsApp);
    }
  }

  function renderPanel(container, settingsApp) {
    if (!container) return;
    const cardStyle = 'background:var(--bg-card);border:1px solid var(--border-color);border-radius:12px;padding:16px;margin-bottom:14px;color:var(--text-main);';
    const inputStyle = 'padding:7px 10px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.84rem;width:100%;box-sizing:border-box;';

    if (!isSuperAdminClient()) {
      container.innerHTML = `
        <div class="settings-card" style="${cardStyle}">
          <h3 style="margin:0 0 8px 0;">🛡️ ${esc(t(settingsApp, 'hardening.title'))}</h3>
          <p style="margin:0;color:var(--text-muted);font-size:0.86rem;">🔒 ${esc(t(settingsApp, 'hardening.superadmin_only'))}</p>
        </div>
      `;
      return;
    }

    const ov = state.overview || {};
    const pol = ov.policy || {
      csp_mode: 'legacy',
      external_apps_origin: '',
      webauthn_policy: 'optional',
      webauthn_require_attestation: false,
      webauthn_enforce_p384: false,
      webauthn_trusted_ca_pems: '',
      webauthn_allowed_aaguids: [],
      fail_closed_crypto: false,
      kms_provider: 'local_file',
      kms_endpoint: '',
      kms_allow_lan: false,
      kms_key_generation: 1,
      siem_enabled: false,
      siem_format: 'cef',
      siem_endpoint: '',
      siem_allow_lan: false
    };
    const diag = ov.crypto_diag || {};
    const creds = Array.isArray(ov.credentials) ? ov.credentials : [];
    const cspLogs = Array.isArray(ov.csp_violations) ? ov.csp_violations : [];
    const chain = ov.audit_chain || { valid: true, checked: 0, broken_count: 0, head_hash: '' };

    const credsHtml = creds.length === 0
      ? `<p style="margin:8px 0 0 0;font-size:0.8rem;color:var(--text-muted);">${esc(t(settingsApp, 'hardening.passkey_empty'))}</p>`
      : `<div style="margin-top:10px;display:flex;flex-direction:column;gap:6px;">
          ${creds.map(c => `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);font-size:0.8rem;">
              <div>
                <strong>🔑 ${esc(c.label)}</strong>
                <span style="color:var(--text-muted);margin-left:6px;">(${esc(c.username)} · ${esc(c.curve)} · #${esc(c.sign_count)})</span>
              </div>
              <button type="button" class="hard-revoke-passkey-btn sysmon-action-btn" data-fp="${esc(c.fingerprint)}" style="padding:4px 10px;font-size:0.75rem;">
                🗑️ ${esc(t(settingsApp, 'hardening.passkey_revoke_btn'))}
              </button>
            </div>
          `).join('')}
        </div>`;

    const cspLogsHtml = cspLogs.length === 0
      ? `<p style="margin:8px 0 0 0;font-size:0.8rem;color:var(--text-muted);">${esc(t(settingsApp, 'hardening.csp_no_violations'))}</p>`
      : `<div style="margin-top:8px;max-height:160px;overflow:auto;display:flex;flex-direction:column;gap:4px;">
          ${cspLogs.slice(0, 15).map(v => `
            <div style="padding:6px 8px;border-radius:6px;background:var(--bg-main);border:1px solid var(--border-color);font-size:0.75rem;font-family:monospace;">
              <span>[${esc(v.at)}]</span> <strong>${esc(v.violated_directive)}</strong> → ${esc(v.blocked_uri || v.source_file)}
            </div>
          `).join('')}
        </div>`;

    container.innerHTML = `
      <div class="hardening-panel-root" style="display:flex;flex-direction:column;gap:6px;">
        <div class="settings-card" style="${cardStyle}">
          <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
            <div>
              <h3 style="margin:0 0 4px 0;font-size:1.04rem;">🛡️ ${esc(t(settingsApp, 'hardening.title'))}</h3>
              <p style="margin:0;font-size:0.82rem;color:var(--text-muted);">${esc(t(settingsApp, 'hardening.subtitle'))}</p>
            </div>
            <button type="button" id="hardRefreshBtn" class="sysmon-action-btn" ${state.loading ? 'disabled' : ''} style="padding:6px 12px;font-size:0.78rem;">
              🔄 ${esc(t(settingsApp, 'hardening.refresh_btn'))}
            </button>
          </div>
          ${state.error ? `<div style="margin-top:10px;padding:8px 10px;border-radius:8px;background:var(--bg-main);border:1px solid #ef4444;color:#ef4444;font-size:0.8rem;">⚠️ ${esc(state.error)}</div>` : ''}
        </div>

        <!-- 1. Passkeys / WebAuthn FIDO2 -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 10px 0;font-size:0.93rem;">🔑 ${esc(t(settingsApp, 'hardening.passkey_section_title'))}</h4>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'hardening.passkey_policy_label'))}</span>
              <select id="hardWebauthnPolicy" style="${inputStyle}">
                <option value="optional" ${pol.webauthn_policy === 'optional' ? 'selected' : ''}>${esc(t(settingsApp, 'hardening.passkey_pol_optional'))}</option>
                <option value="required_admins" ${pol.webauthn_policy === 'required_admins' ? 'selected' : ''}>${esc(t(settingsApp, 'hardening.passkey_pol_admins'))}</option>
                <option value="required_all" ${pol.webauthn_policy === 'required_all' ? 'selected' : ''}>${esc(t(settingsApp, 'hardening.passkey_pol_all'))}</option>
              </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'hardening.passkey_new_label'))}</span>
              <div style="display:flex;gap:6px;">
                <input type="text" id="hardPasskeyLabel" placeholder="YubiKey 5 / MacBook" style="${inputStyle}" />
                <button type="button" id="hardRegPasskeyBtn" class="sysmon-action-btn" ${state.registeringPasskey ? 'disabled' : ''} style="white-space:nowrap;padding:7px 12px;font-size:0.78rem;background:var(--accent-primary);color:#fff;border:none;">
                  ➕ ${esc(t(settingsApp, 'hardening.passkey_reg_btn'))}
                </button>
              </div>
            </label>
          </div>
          <label style="display:flex;align-items:center;gap:8px;margin-top:10px;font-size:0.81rem;cursor:pointer;">
            <input type="checkbox" id="hardWebauthnAttest" ${pol.webauthn_require_attestation ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'hardening.passkey_attest_label'))}</span>
          </label>
          <label style="display:flex;align-items:center;gap:8px;margin-top:6px;font-size:0.81rem;cursor:pointer;">
            <input type="checkbox" id="hardWebauthnP384" ${pol.webauthn_enforce_p384 ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'hardening.passkey_p384_label'))}</span>
          </label>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;margin-top:10px;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.78rem;">
              <span>${esc(t(settingsApp, 'hardening.passkey_trusted_cas_label'))}</span>
              <textarea id="hardWebauthnTrustedCas" rows="3" placeholder="-----BEGIN CERTIFICATE-----&#10;...&#10;-----END CERTIFICATE-----" style="${inputStyle}font-family:monospace;font-size:0.74rem;resize:vertical;">${esc(pol.webauthn_trusted_ca_pems || '')}</textarea>
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.78rem;">
              <span>${esc(t(settingsApp, 'hardening.passkey_allowed_aaguids_label'))}</span>
              <textarea id="hardWebauthnAllowedAaguids" rows="3" placeholder="2fc0579f-8113-47ea-b116-bb5a8db9202a" style="${inputStyle}font-family:monospace;font-size:0.74rem;resize:vertical;">${esc(Array.isArray(pol.webauthn_allowed_aaguids) ? pol.webauthn_allowed_aaguids.join('\n') : '')}</textarea>
            </label>
          </div>
          ${credsHtml}
        </div>

        <!-- 2. Strict CSP & External Apps Origin Isolation -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 10px 0;font-size:0.93rem;">🧱 ${esc(t(settingsApp, 'hardening.csp_section_title'))}</h4>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'hardening.csp_mode_label'))}</span>
              <select id="hardCspMode" style="${inputStyle}">
                <option value="legacy" ${pol.csp_mode === 'legacy' ? 'selected' : ''}>${esc(t(settingsApp, 'hardening.csp_mode_legacy'))}</option>
                <option value="report_only" ${pol.csp_mode === 'report_only' ? 'selected' : ''}>${esc(t(settingsApp, 'hardening.csp_mode_report'))}</option>
                <option value="enforce" ${pol.csp_mode === 'enforce' ? 'selected' : ''}>${esc(t(settingsApp, 'hardening.csp_mode_enforce'))}</option>
              </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'hardening.ext_origin_label'))}</span>
              <input type="text" id="hardExtOrigin" value="${esc(pol.external_apps_origin || '')}" placeholder="https://apps.atelier.example" style="${inputStyle}" />
            </label>
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;margin-top:10px;">
            <span style="font-size:0.78rem;color:var(--text-muted);">${esc(t(settingsApp, 'hardening.csp_violations_count', { count: cspLogs.length }))}</span>
            ${cspLogs.length > 0 ? `<button type="button" id="hardClearCspBtn" class="sysmon-action-btn" style="padding:4px 10px;font-size:0.74rem;">🧹 ${esc(t(settingsApp, 'hardening.csp_clear_btn'))}</button>` : ''}
          </div>
          ${cspLogsHtml}
        </div>

        <!-- 3. KMS / HSM & Fail-Closed Crypto Modules -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 10px 0;font-size:0.93rem;">🏦 ${esc(t(settingsApp, 'hardening.kms_section_title'))}</h4>
          <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px;font-size:0.77rem;">
            <span style="padding:4px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);">
              OpenSSL: <strong>${esc(diag.openssl_version || 'N/A')}</strong>
            </span>
            <span style="padding:4px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);">
              libsodium: <strong>${esc(diag.sodium_available ? (diag.sodium_version || 'OK') : 'N/A')}</strong>
            </span>
            <span style="padding:4px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);">
              AES-256-GCM: <strong>${esc(diag.aes_256_gcm_available ? 'OK' : 'NO')}</strong>
            </span>
            <span style="padding:4px 10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);">
              Key Gen: <strong>#${esc(pol.kms_key_generation || 1)}</strong>
            </span>
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'hardening.kms_provider_label'))}</span>
              <select id="hardKmsProvider" style="${inputStyle}">
                <option value="local_file" ${pol.kms_provider === 'local_file' ? 'selected' : ''}>${esc(t(settingsApp, 'hardening.kms_local'))}</option>
                <option value="hashicorp_vault" ${pol.kms_provider === 'hashicorp_vault' ? 'selected' : ''}>HashiCorp Vault</option>
                <option value="pkcs11_hsm" ${pol.kms_provider === 'pkcs11_hsm' ? 'selected' : ''}>PKCS#11 HSM</option>
                <option value="cloud_kms" ${pol.kms_provider === 'cloud_kms' ? 'selected' : ''}>Sovereign Cloud KMS</option>
              </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'hardening.kms_endpoint_label'))}</span>
              <input type="text" id="hardKmsEndpoint" value="${esc(pol.kms_endpoint || '')}" placeholder="https://vault.internal:8200" style="${inputStyle}" />
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;grid-column:1 / -1;">
              <span>${esc(t(settingsApp, 'hardening.kms_token_label'))} ${pol.has_kms_token ? '(✓)' : ''}</span>
              <input type="password" id="hardKmsToken" autocomplete="off" placeholder="••••••••" style="${inputStyle}" />
            </label>
          </div>
          <label style="display:flex;align-items:center;gap:8px;margin-top:10px;font-size:0.81rem;cursor:pointer;">
            <input type="checkbox" id="hardFailClosed" ${pol.fail_closed_crypto ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'hardening.fail_closed_label'))}</span>
          </label>
          <label style="display:flex;align-items:center;gap:8px;margin-top:6px;font-size:0.81rem;cursor:pointer;">
            <input type="checkbox" id="hardKmsAllowLan" ${pol.kms_allow_lan ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'hardening.kms_allow_lan_label'))}</span>
          </label>
          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;">
            <button type="button" id="hardTestKmsBtn" class="sysmon-action-btn" ${state.testingKms ? 'disabled' : ''} style="padding:6px 12px;font-size:0.78rem;">
              🔌 ${esc(t(settingsApp, 'hardening.kms_test_btn'))}
            </button>
            <button type="button" id="hardRotateKmsBtn" class="sysmon-action-btn" ${state.rotatingKms ? 'disabled' : ''} style="padding:6px 12px;font-size:0.78rem;">
              🔁 ${esc(t(settingsApp, 'hardening.kms_rotate_btn'))}
            </button>
          </div>
        </div>

        <!-- 4. Tamper-Evident Audit Chain (SHA-384) & SIEM WORM -->
        <div class="settings-card" style="${cardStyle}">
          <h4 style="margin:0 0 10px 0;font-size:0.93rem;">⛓️ ${esc(t(settingsApp, 'hardening.audit_section_title'))}</h4>
          <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:10px 12px;border-radius:8px;background:var(--bg-main);border:1px solid ${chain.valid ? 'var(--border-color)' : '#ef4444'};margin-bottom:12px;font-size:0.8rem;">
            <div>
              <strong>${chain.valid ? '✅' : '❌'} ${esc(chain.valid ? t(settingsApp, 'hardening.audit_chain_ok') : t(settingsApp, 'hardening.audit_chain_broken'))}</strong>
              <span style="color:var(--text-muted);margin-left:8px;">(${esc(chain.checked || 0)} · SHA-384)</span>
            </div>
            <button type="button" id="hardVerifyAuditBtn" class="sysmon-action-btn" ${state.verifyingAudit ? 'disabled' : ''} style="padding:5px 12px;font-size:0.77rem;">
              🔍 ${esc(t(settingsApp, 'hardening.audit_verify_btn'))}
            </button>
          </div>
          <label style="display:flex;align-items:center;gap:8px;margin-bottom:10px;font-size:0.81rem;cursor:pointer;">
            <input type="checkbox" id="hardSiemEnabled" ${pol.siem_enabled ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'hardening.siem_enabled_label'))}</span>
          </label>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'hardening.siem_format_label'))}</span>
              <select id="hardSiemFormat" style="${inputStyle}">
                <option value="cef" ${pol.siem_format === 'cef' ? 'selected' : ''}>CEF (ArcSight / Splunk / Wazuh)</option>
                <option value="json" ${pol.siem_format === 'json' ? 'selected' : ''}>JSON Webhook (WORM)</option>
                <option value="otel" ${pol.siem_format === 'otel' ? 'selected' : ''}>OpenTelemetry LogRecord</option>
              </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;">
              <span>${esc(t(settingsApp, 'hardening.siem_endpoint_label'))}</span>
              <input type="text" id="hardSiemEndpoint" value="${esc(pol.siem_endpoint || '')}" placeholder="https://siem.example.org/ingest" style="${inputStyle}" />
            </label>
            <label style="display:flex;flex-direction:column;gap:4px;font-size:0.8rem;grid-column:1 / -1;">
              <span>${esc(t(settingsApp, 'hardening.siem_secret_label'))} ${pol.has_siem_secret ? '(✓)' : ''}</span>
              <input type="password" id="hardSiemSecret" autocomplete="off" placeholder="••••••••" style="${inputStyle}" />
            </label>
          </div>
          <label style="display:flex;align-items:center;gap:8px;margin-top:8px;font-size:0.81rem;cursor:pointer;">
            <input type="checkbox" id="hardSiemAllowLan" ${pol.siem_allow_lan ? 'checked' : ''} />
            <span>${esc(t(settingsApp, 'hardening.siem_allow_lan_label'))}</span>
          </label>

          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid var(--border-color);">
            <button type="button" id="hardTestSiemBtn" class="sysmon-action-btn" ${state.testingSiem ? 'disabled' : ''} style="padding:7px 14px;font-size:0.8rem;">
              📡 ${esc(t(settingsApp, 'hardening.siem_test_btn'))}
            </button>
            <button type="button" id="hardSavePolicyBtn" class="sysmon-action-btn" ${state.saving ? 'disabled' : ''} style="padding:8px 18px;font-size:0.83rem;background:var(--accent-primary);color:#fff;border:none;font-weight:600;">
              💾 ${esc(state.saving ? t(settingsApp, 'hardening.saving') : t(settingsApp, 'hardening.save_btn'))}
            </button>
          </div>
        </div>
      </div>
    `;

    const bind = (sel, fn) => { const el = container.querySelector(sel); if (el) el.addEventListener('click', fn); };
    bind('#hardRefreshBtn', () => loadOverview(container, settingsApp));
    bind('#hardSavePolicyBtn', () => handleSavePolicy(container, settingsApp));
    bind('#hardTestKmsBtn', () => handleTestKms(container, settingsApp));
    bind('#hardRotateKmsBtn', () => handleRotateKms(container, settingsApp));
    bind('#hardVerifyAuditBtn', () => handleVerifyAuditChain(container, settingsApp));
    bind('#hardTestSiemBtn', () => handleTestSiem(container, settingsApp));
    bind('#hardRegPasskeyBtn', () => handleRegisterPasskey(container, settingsApp));
    bind('#hardClearCspBtn', async () => {
      const api = getApi(settingsApp);
      if (api) {
        await api.post('hardening_clear_csp_violations', {});
        await loadOverview(container, settingsApp);
      }
    });
    container.querySelectorAll('.hard-revoke-passkey-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const fp = btn.dataset.fp;
        const api = getApi(settingsApp);
        if (!fp || !api) return;
        const res = await api.post('webauthn_revoke_credential', { fingerprint: fp });
        if (res && res.success) {
          if (settingsApp && settingsApp.toast) settingsApp.toast.success(t(settingsApp, 'hardening.passkey_revoked_toast'));
          await loadOverview(container, settingsApp);
        }
      });
    });
  }

  function render(container, settingsApp) {
    renderPanel(container, settingsApp);
    if (isSuperAdminClient() && !state.overview && !state.loading) {
      loadOverview(container, settingsApp);
    }
  }

  window.AtelierHardeningPanel = {
    render,
    isSuperAdminClient
  };
})(window);
