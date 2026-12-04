/**
 * Atelier by GallusTech - Phase E (Lot 1): AI Agent & LLM Configuration Panel (apps/settings/ai-panel.js)
 *
 * Modular Control Panel section (`ai_agent`):
 *   - User LLM profiles (OpenAI, Anthropic, Gemini, OpenRouter, Mistral, Ollama / LM Studio / vLLM)
 *     with server-side AES-256-GCM encryption (keys are never sent back to the browser)
 *   - Live provider connectivity test & automatic model discovery
 *   - Default autonomy level, system prompt, vision toggle & per-app permissions matrix
 *   - Admin policy card (global toggle, private LAN opt-in, allowed domains, rate limits, shared provider)
 */
(function (window) {
  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  const inputStyle = 'padding:7px 10px;border-radius:7px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.82rem;box-sizing:border-box;width:100%;';
  const labelStyle = 'display:flex;flex-direction:column;gap:4px;font-size:0.78rem;color:var(--text-muted);';
  const rowStyle = 'display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 11px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);flex-wrap:wrap;';

  async function renderAiPanel(container, settingsApp, opts = {}) {
    if (!container || !settingsApp) return;
    const t = (k, p) => settingsApp.t(k, p);

    container.innerHTML = `<div style="padding:18px;color:var(--text-muted);font-size:0.9rem;">${esc(t('common.loading'))}</div>`;

    const res = await settingsApp.api.get('ai_get_config');
    if (!res || !res.success) {
      container.innerHTML = window.sys.ui.card({
        title: 'ai.panel_title',
        icon: '✨',
        content: `<p style="margin:0;color:var(--text-muted);font-size:0.86rem;">${esc(t('ai.login_required'))}</p>`
      });
      return;
    }

    const canUse = Boolean(res.can_use);
    const presets = res.presets || {};
    const pubPolicy = res.public_policy || {};
    const adminPolicy = res.admin_policy || null;
    const cfg = res.config || {
      profiles: [],
      active_profile_id: '',
      active_model: '',
      autonomy_level: 'assisted',
      system_prompt: '',
      max_tool_steps: 8,
      vision_enabled: true,
      disabled_apps: []
    };

    const profiles = Array.isArray(cfg.profiles) ? cfg.profiles : [];
    const editingId = opts.editingProfileId || null;
    const editingProfile = editingId ? profiles.find(p => p.id === editingId) : null;
    const disabledSet = new Set(Array.isArray(cfg.disabled_apps) ? cfg.disabled_apps : []);

    // Build all selectable profile options (user profiles + optional shared instance provider)
    const selectableProfiles = [...profiles];
    if (pubPolicy.shared_provider_enabled) {
      selectableProfiles.unshift({
        id: '__shared__',
        label: `${pubPolicy.shared_provider_label || t('ai.shared_provider_default_label')} (${t('ai.shared_badge')})`,
        type: 'shared',
        default_model: pubPolicy.shared_provider_model || '',
        models: Array.isArray(pubPolicy.shared_provider_models) ? pubPolicy.shared_provider_models : []
      });
    }

    const activeProfileId = cfg.active_profile_id || (selectableProfiles[0] ? selectableProfiles[0].id : '');
    const activeProfileObj = selectableProfiles.find(p => p.id === activeProfileId) || selectableProfiles[0] || null;
    const activeModelsList = activeProfileObj
      ? Array.from(new Set([activeProfileObj.default_model, ...(activeProfileObj.models || [])].filter(Boolean)))
      : [];
    const activeModel = cfg.active_model || (activeProfileObj ? activeProfileObj.default_model : '');

    // -------------------------------------------------------------------------
    // CARD 1: USER LLM PROFILES & API KEYS
    // -------------------------------------------------------------------------
    let profilesCardHtml = '';
    if (!canUse && !settingsApp.isAdmin) {
      profilesCardHtml = window.sys.ui.card({
        title: 'ai.panel_title',
        icon: '✨',
        content: `<p style="margin:0;color:var(--text-muted);font-size:0.86rem;">${esc(t('ai.disabled_by_admin'))}</p>`
      });
    } else {
      const presetOptions = Object.keys(presets).map(k =>
        `<option value="${esc(k)}">${esc(presets[k].label || k)}</option>`
      ).join('');

      const profilesListHtml = profiles.length === 0
        ? `<p style="margin:10px 0 0 0;font-size:0.8rem;color:var(--text-muted);">${esc(t('ai.no_profiles'))}</p>`
        : `<div style="display:flex;flex-direction:column;gap:8px;margin-top:12px;">
            ${profiles.map(p => {
              const isDefault = p.id === activeProfileId;
              const keyBadge = p.has_api_key
                ? `<span style="padding:1px 7px;border-radius:99px;font-size:0.68rem;background:rgba(34,197,94,0.16);color:#22c55e;font-weight:600;">🔒 ${esc(t('ai.key_stored'))}</span>`
                : `<span style="padding:1px 7px;border-radius:99px;font-size:0.68rem;background:rgba(148,163,184,0.16);color:var(--text-muted);font-weight:600;">${esc(t('ai.key_none'))}</span>`;
              const activeBadge = isDefault
                ? `<span style="padding:1px 7px;border-radius:99px;font-size:0.68rem;background:rgba(99,102,241,0.18);color:var(--accent-primary,#6366f1);font-weight:700;">★ ${esc(t('ai.active_badge'))}</span>`
                : '';
              const modelCount = Array.isArray(p.models) ? p.models.length : 0;
              return `
                <div style="${rowStyle}">
                  <div style="min-width:200px;flex:1;">
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                      <strong style="font-size:0.84rem;">${esc(p.label)}</strong>
                      <code style="font-size:0.72rem;color:var(--text-muted);">${esc(p.type)}</code>
                      ${keyBadge}
                      ${activeBadge}
                    </div>
                    <div style="font-size:0.73rem;color:var(--text-muted);margin-top:2px;">
                      ${esc(p.base_url || 'default')} · <strong>${esc(p.default_model || '—')}</strong>${modelCount > 0 ? ` · ${esc(t('ai.models_count', { count: modelCount }))}` : ''}
                    </div>
                  </div>
                  <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                    <button type="button" class="ai-test-saved-btn sysmon-action-btn" data-id="${esc(p.id)}" style="padding:4px 9px;font-size:0.74rem;">🔍 ${esc(t('ai.test_btn'))}</button>
                    <button type="button" class="ai-edit-profile-btn sysmon-action-btn" data-id="${esc(p.id)}" style="padding:4px 9px;font-size:0.74rem;">✏️ ${esc(t('ai.edit_btn'))}</button>
                    <button type="button" class="ai-delete-profile-btn" data-id="${esc(p.id)}" style="padding:4px 9px;border-radius:6px;border:1px solid rgba(239,68,68,0.4);background:rgba(239,68,68,0.12);color:#ef4444;cursor:pointer;font-size:0.74rem;font-weight:600;">🗑️</button>
                  </div>
                </div>
              `;
            }).join('')}
          </div>`;

      const lanNotice = pubPolicy.allow_private_lan
        ? `<div style="padding:7px 10px;margin-bottom:10px;border-radius:7px;font-size:0.77rem;background:rgba(34,197,94,0.12);border:1px solid rgba(34,197,94,0.35);color:#22c55e;">🏠 ${esc(t('ai.lan_enabled_notice'))}</div>`
        : `<div style="padding:7px 10px;margin-bottom:10px;border-radius:7px;font-size:0.77rem;background:rgba(245,158,11,0.12);border:1px solid rgba(245,158,11,0.35);color:#f59e0b;">🛡️ ${esc(t('ai.lan_disabled_notice'))}</div>`;

      const formTitle = editingProfile ? t('ai.edit_profile_title') : t('ai.add_profile_title');
      const curType = editingProfile ? editingProfile.type : 'openai_compat';
      const curModelsStr = editingProfile && Array.isArray(editingProfile.models) ? editingProfile.models.join(', ') : '';

      profilesCardHtml = window.sys.ui.card({
        title: 'ai.profiles_title',
        icon: '🤖',
        content: `
          <p style="margin:0 0 10px 0;font-size:0.82rem;color:var(--text-muted);">${esc(t('ai.profiles_desc'))}</p>
          ${lanNotice}
          <div id="aiProfileStatusMsg" style="display:none;margin-bottom:10px;padding:7px 10px;border-radius:7px;font-size:0.8rem;border:1px solid var(--border-color);background:var(--bg-main);"></div>
          <form id="aiProfileForm" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px;padding:12px;border-radius:9px;border:1px solid var(--border-color);background:var(--bg-main);">
            <div style="grid-column:1 / -1;display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
              <strong style="font-size:0.83rem;">${esc(formTitle)}</strong>
              ${editingProfile ? `<button type="button" id="aiCancelEditBtn" class="sysmon-action-btn" style="padding:3px 9px;font-size:0.73rem;">✕ ${esc(t('ai.cancel_edit_btn'))}</button>` : `
                <label style="display:flex;align-items:center;gap:6px;font-size:0.76rem;color:var(--text-muted);">
                  <span>${esc(t('ai.preset_label'))}</span>
                  <select id="aiPresetSelect" style="padding:4px 8px;border-radius:6px;border:1px solid var(--border-color);background:var(--bg-card);color:var(--text-main);font-size:0.77rem;">
                    <option value="">— ${esc(t('ai.preset_choose'))} —</option>
                    ${presetOptions}
                  </select>
                </label>
              `}
            </div>
            <input type="hidden" id="aiProfId" value="${esc(editingProfile ? editingProfile.id : '')}" />
            <label style="${labelStyle}">
              <span>${esc(t('ai.label_field'))}</span>
              <input type="text" id="aiProfLabel" value="${esc(editingProfile ? editingProfile.label : '')}" placeholder="${esc(t('ai.label_placeholder'))}" required maxlength="80" style="${inputStyle}" />
            </label>
            <label style="${labelStyle}">
              <span>${esc(t('ai.type_field'))}</span>
              <select id="aiProfType" style="${inputStyle}">
                <option value="openai_compat" ${curType === 'openai_compat' ? 'selected' : ''}>OpenAI-Compatible (OpenAI / OpenRouter / Mistral / vLLM)</option>
                <option value="anthropic" ${curType === 'anthropic' ? 'selected' : ''}>Anthropic Claude</option>
                <option value="gemini" ${curType === 'gemini' ? 'selected' : ''}>Google Gemini</option>
                <option value="ollama" ${curType === 'ollama' ? 'selected' : ''}>Ollama (Local / LAN)</option>
              </select>
            </label>
            <label style="${labelStyle}">
              <span>${esc(t('ai.base_url_field'))}</span>
              <input type="url" id="aiProfBaseUrl" value="${esc(editingProfile ? editingProfile.base_url : 'https://api.openai.com/v1')}" placeholder="https://api.openai.com/v1" style="${inputStyle}" />
            </label>
            <label style="${labelStyle}">
              <span>${esc(t('ai.api_key_field'))}${editingProfile && editingProfile.has_api_key ? ` (${esc(t('ai.key_keep_hint'))})` : ''}</span>
              <input type="password" id="aiProfApiKey" value="" autocomplete="off" placeholder="${esc(editingProfile && editingProfile.has_api_key ? '••••••••••••••••' : t('ai.api_key_placeholder'))}" style="${inputStyle}" />
            </label>
            <label style="${labelStyle}">
              <span>${esc(t('ai.default_model_field'))}</span>
              <input type="text" id="aiProfDefaultModel" value="${esc(editingProfile ? editingProfile.default_model : 'gpt-4o-mini')}" placeholder="gpt-4o-mini / claude-sonnet-4 / llama3.2" style="${inputStyle}" />
            </label>
            <label style="${labelStyle}">
              <span>${esc(t('ai.models_list_field'))}</span>
              <input type="text" id="aiProfModels" value="${esc(curModelsStr)}" placeholder="model-a, model-b" style="${inputStyle}" />
            </label>
            <div id="aiProviderHelpBox" style="grid-column:1 / -1;display:none;padding:8px 10px;border-radius:7px;font-size:0.76rem;line-height:1.45;background:rgba(56,189,248,0.1);border:1px solid rgba(56,189,248,0.35);color:var(--text-main);"></div>
            <div style="grid-column:1 / -1;display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap;">
              ${editingProfile && editingProfile.has_api_key ? `
                <label style="margin-right:auto;display:flex;align-items:center;gap:6px;font-size:0.76rem;color:#ef4444;">
                  <input type="checkbox" id="aiProfClearKey" />
                  <span>${esc(t('ai.clear_key_label'))}</span>
                </label>
              ` : ''}
              <button type="button" id="aiTestDraftBtn" class="sysmon-action-btn" style="padding:6px 12px;font-size:0.78rem;">🔍 ${esc(t('ai.test_discover_btn'))}</button>
              <button type="submit" style="padding:6px 14px;border-radius:7px;border:none;background:var(--accent-primary,#6366f1);color:#fff;cursor:pointer;font-size:0.78rem;font-weight:600;">💾 ${esc(t('ai.save_profile_btn'))}</button>
            </div>
          </form>
          ${profilesListHtml}
        `
      });
    }

    // -------------------------------------------------------------------------
    // CARD 2: BEHAVIOR, AUTONOMY LEVEL & PER-APP PERMISSIONS MATRIX
    // -------------------------------------------------------------------------
    let behaviorCardHtml = '';
    if (canUse || settingsApp.isAdmin) {
      const discovered = window.ATELIER_DISCOVERED_APPS || {};
      const allApps = Object.keys(discovered).map(id => {
        const info = discovered[id] || {};
        const m = info.manifest || {};
        const isExt = info.distribution === 'standalone-web' || m.distribution === 'standalone-web' || m.runtime === 'iframe';
        const isGame = String(info.category || m.category || '').toLowerCase() === 'games';
        return {
          id,
          name: info.name || m.name || id,
          icon: info.icon || m.icon || '📦',
          kind: isExt ? 'external' : (isGame ? 'game' : 'native')
        };
      }).sort((a, b) => a.name.localeCompare(b.name));

      const appsGridHtml = allApps.length === 0
        ? ''
        : `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:6px;max-height:210px;overflow-y:auto;padding:8px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);">
            ${allApps.map(a => {
              const allowed = !disabledSet.has(a.id);
              const badge = a.kind === 'external' ? 'WASM' : (a.kind === 'game' ? '🎮' : 'OS');
              return `
                <label style="display:flex;align-items:center;gap:6px;font-size:0.77rem;color:var(--text-main);cursor:pointer;padding:3px 4px;border-radius:5px;">
                  <input type="checkbox" class="ai-app-allow-chk" data-app-id="${esc(a.id)}" ${allowed ? 'checked' : ''} />
                  <span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(a.name)}</span>
                  <span style="font-size:0.65rem;opacity:0.65;padding:1px 4px;border-radius:4px;border:1px solid var(--border-color);">${esc(badge)}</span>
                </label>
              `;
            }).join('')}
          </div>`;

      const profileSelectOpts = selectableProfiles.length === 0
        ? `<option value="">— ${esc(t('ai.no_profiles_short'))} —</option>`
        : selectableProfiles.map(p =>
            `<option value="${esc(p.id)}" ${p.id === activeProfileId ? 'selected' : ''}>${esc(p.label)}</option>`
          ).join('');

      const auxProfileId = cfg.auxiliary_profile_id || '';
      const auxModel = cfg.auxiliary_model || '';
      const auxProfileOpts = `<option value="">${esc(t('ai.finops_aux_same_as_main'))}</option>` + selectableProfiles.map(p =>
        `<option value="${esc(p.id)}" ${p.id === auxProfileId ? 'selected' : ''}>${esc(p.label)}</option>`
      ).join('');
      const thinkingBudget = cfg.thinking_budget || 'auto';
      const ecoMode = cfg.eco_mode || 'standard';
      const contextCaching = cfg.context_caching !== false;
      const autoCompactThr = cfg.auto_compact_threshold !== undefined ? cfg.auto_compact_threshold : 48000;
      const sessionCostCap = cfg.session_cost_cap_usd !== undefined ? cfg.session_cost_cap_usd : 0;
      const weeklyCostCap = cfg.weekly_cost_cap_usd !== undefined ? cfg.weekly_cost_cap_usd : 0;
      const dailyReqCap = cfg.daily_request_cap !== undefined ? cfg.daily_request_cap : 0;
      const iterConfirmThr = cfg.iteration_confirm_threshold !== undefined ? cfg.iteration_confirm_threshold : 10;

      const modelDataList = activeModelsList.map(m => `<option value="${esc(m)}"></option>`).join('');

      behaviorCardHtml = window.sys.ui.card({
        title: 'ai.behavior_title',
        icon: '🎛️',
        content: `
          <form id="aiBehaviorForm" style="display:flex;flex-direction:column;gap:12px;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
              <label style="${labelStyle}">
                <span>${esc(t('ai.active_profile_label'))}</span>
                <select id="aiActiveProfile" style="${inputStyle}">${profileSelectOpts}</select>
              </label>
              <label style="${labelStyle}">
                <span>${esc(t('ai.active_model_label'))}</span>
                <input type="text" id="aiActiveModel" list="aiActiveModelsDatalist" value="${esc(activeModel)}" placeholder="gpt-4o-mini" style="${inputStyle}" />
                <datalist id="aiActiveModelsDatalist">${modelDataList}</datalist>
              </label>
              <label style="${labelStyle}">
                <span>${esc(t('ai.autonomy_label'))}</span>
                <select id="aiAutonomyLevel" style="${inputStyle}">
                  <option value="read_only" ${cfg.autonomy_level === 'read_only' ? 'selected' : ''}>💬 ${esc(t('ai.autonomy_read_only'))}</option>
                  <option value="assisted" ${cfg.autonomy_level === 'assisted' ? 'selected' : ''}>🛡️ ${esc(t('ai.autonomy_assisted'))}</option>
                  <option value="autonomous_app" ${cfg.autonomy_level === 'autonomous_app' ? 'selected' : ''}>⚡ ${esc(t('ai.autonomy_autonomous_app'))}</option>
                </select>
              </label>
              <label style="${labelStyle}">
                <span>${esc(t('ai.max_steps_label'))} (max ${esc(pubPolicy.max_tool_steps || 10)})</span>
                <input type="number" id="aiMaxSteps" min="1" max="${esc(pubPolicy.max_tool_steps || 10)}" value="${esc(cfg.max_tool_steps || 8)}" style="${inputStyle}" />
              </label>
            </div>
            <label style="display:flex;align-items:center;gap:8px;font-size:0.8rem;color:var(--text-main);">
              <input type="checkbox" id="aiVisionEnabled" ${cfg.vision_enabled ? 'checked' : ''} />
              <span>👁️ ${esc(t('ai.vision_label'))}</span>
            </label>

            <div id="aiFinopsSection" style="padding:11px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);display:flex;flex-direction:column;gap:10px;">
              <div style="font-size:0.82rem;font-weight:700;color:var(--text-main);">💰 ${esc(t('ai.finops_section_title'))}</div>
              <div style="font-size:0.75rem;color:var(--text-muted);">${esc(t('ai.finops_section_desc'))}</div>
              <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(195px,1fr));gap:10px;">
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_aux_profile_label'))}</span>
                  <select id="aiAuxProfile" style="${inputStyle}">${auxProfileOpts}</select>
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_aux_model_label'))}</span>
                  <input type="text" id="aiAuxModel" value="${esc(auxModel)}" placeholder="gemini-2.5-flash-lite / gpt-4o-mini" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_thinking_label'))}</span>
                  <select id="aiThinkingBudget" style="${inputStyle}">
                    <option value="auto" ${thinkingBudget === 'auto' ? 'selected' : ''}>${esc(t('ai.finops_thinking_auto'))}</option>
                    <option value="off" ${thinkingBudget === 'off' ? 'selected' : ''}>${esc(t('ai.finops_thinking_off'))}</option>
                    <option value="low" ${thinkingBudget === 'low' ? 'selected' : ''}>${esc(t('ai.finops_thinking_low'))}</option>
                    <option value="medium" ${thinkingBudget === 'medium' ? 'selected' : ''}>${esc(t('ai.finops_thinking_medium'))}</option>
                    <option value="high" ${thinkingBudget === 'high' ? 'selected' : ''}>${esc(t('ai.finops_thinking_high'))}</option>
                  </select>
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_eco_label'))}</span>
                  <select id="aiEcoMode" style="${inputStyle}">
                    <option value="standard" ${ecoMode === 'standard' ? 'selected' : ''}>${esc(t('ai.finops_eco_standard'))}</option>
                    <option value="flex" ${ecoMode === 'flex' ? 'selected' : ''}>${esc(t('ai.finops_eco_flex'))}</option>
                    <option value="batch" ${ecoMode === 'batch' ? 'selected' : ''}>${esc(t('ai.finops_eco_batch'))}</option>
                  </select>
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_compact_threshold_label'))}</span>
                  <input type="number" id="aiAutoCompactThreshold" min="0" max="180000" step="4000" value="${esc(autoCompactThr)}" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_cost_cap_label'))}</span>
                  <input type="number" id="aiSessionCostCap" min="0" max="500" step="0.05" value="${esc(sessionCostCap)}" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_weekly_cost_cap_label'))}</span>
                  <input type="number" id="aiWeeklyCostCap" min="0" max="5000" step="0.50" value="${esc(weeklyCostCap)}" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_daily_req_cap_label'))}</span>
                  <input type="number" id="aiDailyReqCap" min="0" max="100000" step="10" value="${esc(dailyReqCap)}" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.finops_iter_confirm_label'))}</span>
                  <input type="number" id="aiIterConfirmThreshold" min="0" max="25" value="${esc(iterConfirmThr)}" style="${inputStyle}" />
                </label>
              </div>
              <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                <label style="display:flex;align-items:center;gap:8px;font-size:0.79rem;color:var(--text-main);">
                  <input type="checkbox" id="aiContextCaching" ${contextCaching ? 'checked' : ''} />
                  <span>⚡ ${esc(t('ai.finops_caching_label'))}</span>
                </label>
                <button type="button" id="aiResetUsageBtn" style="padding:5px 10px;border-radius:6px;border:1px solid var(--border-color);background:transparent;color:var(--text-muted);cursor:pointer;font-size:0.75rem;">🔄 ${esc(t('ai.finops_reset_usage_btn'))}</button>
              </div>
            </div>
            <label style="${labelStyle}">
              <span>${esc(t('ai.system_prompt_label'))}</span>
              <textarea id="aiSystemPrompt" rows="3" maxlength="4000" placeholder="${esc(t('ai.system_prompt_placeholder'))}" style="${inputStyle};resize:vertical;font-family:inherit;">${esc(cfg.system_prompt || '')}</textarea>
            </label>
            <div>
              <div style="font-size:0.78rem;color:var(--text-muted);margin-bottom:6px;">🧩 ${esc(t('ai.apps_scope_label'))}</div>
              ${appsGridHtml}
            </div>
            <div style="display:flex;justify-content:flex-end;">
              <button type="submit" style="padding:7px 16px;border-radius:7px;border:none;background:var(--accent-primary,#6366f1);color:#fff;cursor:pointer;font-size:0.8rem;font-weight:600;">💾 ${esc(t('ai.save_behavior_btn'))}</button>
            </div>
          </form>
        `
      });
    }

    // -------------------------------------------------------------------------
    // CARD 3: ADMIN POLICY & SHARED INSTANCE PROVIDER (Admin Only)
    // -------------------------------------------------------------------------
    let adminCardHtml = '';
    if (settingsApp.isAdmin && adminPolicy) {
      const sp = adminPolicy.shared_provider || {};
      const spType = sp.type || 'openai_compat';
      const domainsStr = Array.isArray(adminPolicy.allowed_domains) ? adminPolicy.allowed_domains.join(', ') : '';
      const spModelsStr = Array.isArray(sp.models) ? sp.models.join(', ') : '';

      adminCardHtml = window.sys.ui.card({
        title: 'ai.admin_policy_title',
        icon: '🛡️',
        content: `
          <p style="margin:0 0 12px 0;font-size:0.82rem;color:var(--text-muted);">${esc(t('ai.admin_policy_desc'))}</p>
          <div id="aiAdminStatusMsg" style="display:none;margin-bottom:10px;padding:7px 10px;border-radius:7px;font-size:0.8rem;border:1px solid var(--border-color);background:var(--bg-main);"></div>
          <form id="aiAdminPolicyForm" style="display:flex;flex-direction:column;gap:12px;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px;">
              <label style="display:flex;align-items:center;gap:8px;font-size:0.8rem;color:var(--text-main);">
                <input type="checkbox" id="aiAdmEnabled" ${adminPolicy.enabled ? 'checked' : ''} />
                <span>${esc(t('ai.admin_enabled_label'))}</span>
              </label>
              <label style="display:flex;align-items:center;gap:8px;font-size:0.8rem;color:var(--text-main);">
                <input type="checkbox" id="aiAdmAllowUsers" ${adminPolicy.allow_authenticated_users ? 'checked' : ''} />
                <span>${esc(t('ai.admin_allow_users_label'))}</span>
              </label>
              <label style="display:flex;align-items:center;gap:8px;font-size:0.8rem;color:var(--text-main);">
                <input type="checkbox" id="aiAdmAllowLan" ${adminPolicy.allow_private_lan ? 'checked' : ''} />
                <span>🏠 ${esc(t('ai.admin_allow_lan_label'))}</span>
              </label>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
              <label style="${labelStyle}">
                <span>${esc(t('ai.admin_allowed_domains_label'))}</span>
                <input type="text" id="aiAdmDomains" value="${esc(domainsStr)}" placeholder="api.openai.com, api.anthropic.com, generativelanguage.googleapis.com" style="${inputStyle}" />
              </label>
              <label style="${labelStyle}">
                <span>${esc(t('ai.admin_rate_limit_label'))}</span>
                <input type="number" id="aiAdmRateLimit" min="1" max="300" value="${esc(adminPolicy.rate_limit_per_minute || 30)}" style="${inputStyle}" />
              </label>
              <label style="${labelStyle}">
                <span>${esc(t('ai.admin_max_steps_label'))}</span>
                <input type="number" id="aiAdmMaxSteps" min="1" max="25" value="${esc(adminPolicy.max_tool_steps || 10)}" style="${inputStyle}" />
              </label>
            </div>

            <div style="padding:11px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);display:flex;flex-direction:column;gap:10px;">
              <label style="display:flex;align-items:center;gap:8px;font-size:0.82rem;font-weight:600;color:var(--text-main);">
                <input type="checkbox" id="aiAdmSharedEnabled" ${adminPolicy.shared_provider_enabled ? 'checked' : ''} />
                <span>🏢 ${esc(t('ai.admin_shared_enable_label'))}</span>
              </label>
              <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
                <label style="${labelStyle}">
                  <span>${esc(t('ai.label_field'))}</span>
                  <input type="text" id="aiAdmSharedLabel" value="${esc(sp.label || 'Instance Default LLM')}" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.type_field'))}</span>
                  <select id="aiAdmSharedType" style="${inputStyle}">
                    <option value="openai_compat" ${spType === 'openai_compat' ? 'selected' : ''}>OpenAI-Compatible</option>
                    <option value="anthropic" ${spType === 'anthropic' ? 'selected' : ''}>Anthropic Claude</option>
                    <option value="gemini" ${spType === 'gemini' ? 'selected' : ''}>Google Gemini</option>
                    <option value="ollama" ${spType === 'ollama' ? 'selected' : ''}>Ollama (Local / LAN)</option>
                  </select>
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.base_url_field'))}</span>
                  <input type="url" id="aiAdmSharedUrl" value="${esc(sp.base_url || '')}" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.api_key_field'))}${sp.has_api_key ? ` (${esc(t('ai.key_stored'))})` : ''}</span>
                  <input type="password" id="aiAdmSharedKey" value="" autocomplete="off" placeholder="${esc(sp.has_api_key ? '••••••••••••••••' : t('ai.api_key_placeholder'))}" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.default_model_field'))}</span>
                  <input type="text" id="aiAdmSharedModel" value="${esc(sp.default_model || '')}" style="${inputStyle}" />
                </label>
                <label style="${labelStyle}">
                  <span>${esc(t('ai.models_list_field'))}</span>
                  <input type="text" id="aiAdmSharedModels" value="${esc(spModelsStr)}" style="${inputStyle}" />
                </label>
              </div>
              <div style="display:flex;justify-content:flex-end;gap:8px;">
                <button type="button" id="aiAdmTestSharedBtn" class="sysmon-action-btn" style="padding:5px 11px;font-size:0.76rem;">🔍 ${esc(t('ai.test_discover_btn'))}</button>
              </div>
            </div>

            <div style="display:flex;justify-content:flex-end;">
              <button type="submit" style="padding:7px 16px;border-radius:7px;border:none;background:var(--accent-primary,#6366f1);color:#fff;cursor:pointer;font-size:0.8rem;font-weight:600;">💾 ${esc(t('ai.admin_save_btn'))}</button>
            </div>
          </form>
        `
      });
    }

    container.innerHTML = profilesCardHtml + behaviorCardHtml + adminCardHtml;

    // -------------------------------------------------------------------------
    // EVENT BINDINGS
    // -------------------------------------------------------------------------
    const profStatusEl = container.querySelector('#aiProfileStatusMsg');
    const helpBoxEl = container.querySelector('#aiProviderHelpBox');

    const detectPresetInfo = (type, baseUrl) => {
      const urlLower = String(baseUrl || '').toLowerCase();
      if (type === 'gemini' || urlLower.includes('generativelanguage.googleapis.com')) return presets.gemini || null;
      if (type === 'anthropic' || urlLower.includes('anthropic.com')) return presets.anthropic || null;
      if (type === 'ollama' || urlLower.includes('11434')) return presets.ollama || null;
      if (urlLower.includes('openrouter.ai')) return presets.openrouter || null;
      if (urlLower.includes('mistral.ai')) return presets.mistral || null;
      if (urlLower.includes('openai.com')) return presets.openai || null;
      return presets.openai_compat || null;
    };

    const renderProviderHelp = (presetInfo, extraErr = '') => {
      if (!helpBoxEl) return;
      if (!presetInfo && !extraErr) {
        helpBoxEl.style.display = 'none';
        helpBoxEl.innerHTML = '';
        return;
      }
      const errLower = String(extraErr || '').toLowerCase();
      const isSsrfErr = errLower.includes('ssrf') || errLower.includes('blocked');
      const isAuthErr = errLower.includes('401') || errLower.includes('403') || errLower.includes('key') || errLower.includes('auth') || errLower.includes('permission denied');
      let lines = [];
      if (isSsrfErr) {
        lines.push(`🛡️ <strong>${esc(t('ai.help_ssrf_title'))}</strong> — ${esc(t('ai.help_ssrf_desc'))}`);
      } else if (isAuthErr && presetInfo) {
        lines.push(`🔑 <strong>${esc(t('ai.help_auth_title'))}</strong> — ${esc(t(presetInfo.help_key || 'ai.help_openai_compat'))}`);
      } else if (presetInfo && presetInfo.help_key) {
        lines.push(`💡 ${esc(t(presetInfo.help_key))}`);
      }
      if (presetInfo && presetInfo.docs_url && /^https?:\/\//i.test(presetInfo.docs_url)) {
        lines.push(`<a href="${esc(presetInfo.docs_url)}" target="_blank" rel="noopener noreferrer" style="color:var(--accent-primary,#6366f1);font-weight:600;text-decoration:underline;">🔗 ${esc(t('ai.help_open_portal'))} (${esc(presetInfo.label || '')})</a>`);
      }
      // FEAT-31 (Step 3): BYOK billing safety (Project Spend Cap) & Paid-Tier privacy guidance
      if (presetInfo && presetInfo.requires_api_key) {
        lines.push(`🛡️ <strong>${esc(t('ai.help_spend_cap_title'))}</strong> — ${esc(t('ai.help_spend_cap_desc'))}`);
      }
      if (lines.length === 0) {
        helpBoxEl.style.display = 'none';
        return;
      }
      helpBoxEl.innerHTML = lines.join('<br>');
      helpBoxEl.style.display = 'block';
    };

    const setProfStatus = (msg, isError = false, ctxInfo = null) => {
      if (!profStatusEl) return;
      profStatusEl.textContent = msg;
      profStatusEl.style.display = msg ? 'block' : 'none';
      profStatusEl.style.color = isError ? '#ef4444' : '#22c55e';
      profStatusEl.style.borderColor = isError ? 'rgba(239,68,68,0.45)' : 'rgba(34,197,94,0.45)';
      if (isError && msg) {
        const pInfo = ctxInfo || detectPresetInfo(
          container.querySelector('#aiProfType')?.value || '',
          container.querySelector('#aiProfBaseUrl')?.value || ''
        );
        renderProviderHelp(pInfo, msg);
      }
    };

    const presetSel = container.querySelector('#aiPresetSelect');
    if (presetSel) {
      presetSel.addEventListener('change', () => {
        const key = presetSel.value;
        const p = presets[key];
        if (!p) {
          renderProviderHelp(null);
          return;
        }
        const lbl = container.querySelector('#aiProfLabel');
        const typ = container.querySelector('#aiProfType');
        const url = container.querySelector('#aiProfBaseUrl');
        const mdl = container.querySelector('#aiProfDefaultModel');
        const mdls = container.querySelector('#aiProfModels');
        if (lbl) lbl.value = p.label || '';
        if (typ) typ.value = p.type || 'openai_compat';
        if (url) url.value = p.base_url || '';
        if (mdl) mdl.value = p.default_model || '';
        if (mdls && Array.isArray(p.suggested_models)) mdls.value = p.suggested_models.join(', ');
        renderProviderHelp(p);
      });
    }
    if (editingProfile) {
      renderProviderHelp(detectPresetInfo(editingProfile.type, editingProfile.base_url));
    }

    const cancelEditBtn = container.querySelector('#aiCancelEditBtn');
    if (cancelEditBtn) {
      cancelEditBtn.addEventListener('click', () => renderAiPanel(container, settingsApp));
    }

    // Test draft profile & auto-populate discovered models
    const testDraftBtn = container.querySelector('#aiTestDraftBtn');
    if (testDraftBtn) {
      testDraftBtn.addEventListener('click', async () => {
        const profId = container.querySelector('#aiProfId')?.value || '';
        const type = container.querySelector('#aiProfType')?.value || 'openai_compat';
        const base_url = container.querySelector('#aiProfBaseUrl')?.value.trim() || '';
        const api_key = container.querySelector('#aiProfApiKey')?.value.trim() || '';
        testDraftBtn.disabled = true;
        setProfStatus('⏳ ' + t('ai.testing_status'), false);
        const r = await settingsApp.api.post('ai_test_profile', {
          profile_id: profId,
          profile: { type, base_url, api_key }
        });
        testDraftBtn.disabled = false;
        if (r && r.success) {
          const found = Array.isArray(r.models) ? r.models : [];
          if (found.length > 0) {
            const modelsInput = container.querySelector('#aiProfModels');
            const defInput = container.querySelector('#aiProfDefaultModel');
            if (modelsInput) modelsInput.value = found.slice(0, 30).join(', ');
            if (defInput && !defInput.value.trim()) defInput.value = found[0];
          }
          setProfStatus('✅ ' + (r.message || t('ai.test_ok')), false);
        } else {
          setProfStatus('❌ ' + ((r && r.error) || t('ai.test_failed')), true);
        }
      });
    }

    // Save (add or update) user profile
    const profForm = container.querySelector('#aiProfileForm');
    if (profForm) {
      profForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const pid = container.querySelector('#aiProfId')?.value.trim() || '';
        const label = container.querySelector('#aiProfLabel')?.value.trim() || 'LLM Profile';
        const type = container.querySelector('#aiProfType')?.value || 'openai_compat';
        const base_url = container.querySelector('#aiProfBaseUrl')?.value.trim() || '';
        const api_key = container.querySelector('#aiProfApiKey')?.value.trim() || '';
        const clear_api_key = Boolean(container.querySelector('#aiProfClearKey')?.checked);
        const default_model = container.querySelector('#aiProfDefaultModel')?.value.trim() || '';
        const rawModels = container.querySelector('#aiProfModels')?.value || '';
        const models = rawModels.split(',').map(s => s.trim()).filter(Boolean);

        const nextProfiles = profiles.map(p => ({ ...p }));
        const entry = { id: pid, label, type, base_url, default_model, models, clear_api_key };
        if (api_key) entry.api_key = api_key;

        if (pid) {
          const idx = nextProfiles.findIndex(p => p.id === pid);
          if (idx >= 0) nextProfiles[idx] = entry;
          else nextProfiles.push(entry);
        } else {
          nextProfiles.push(entry);
        }

        const r = await settingsApp.api.post('ai_save_user_config', {
          config: {
            profiles: nextProfiles,
            active_profile_id: cfg.active_profile_id || (nextProfiles.length === 1 ? (pid || '') : cfg.active_profile_id)
          }
        });
        if (r && r.success) {
          settingsApp.toast.success(t('ai.saved_toast'));
          if (window.EventBus) window.EventBus.emit('ai:config:changed', r.config || {});
          renderAiPanel(container, settingsApp);
        } else {
          setProfStatus('❌ ' + ((r && r.error) || t('users.action_error')), true);
        }
      });
    }

    // Edit / Test / Delete saved profiles
    container.querySelectorAll('.ai-edit-profile-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        renderAiPanel(container, settingsApp, { editingProfileId: btn.dataset.id });
      });
    });

    container.querySelectorAll('.ai-test-saved-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        const pid = btn.dataset.id;
        btn.disabled = true;
        setProfStatus('⏳ ' + t('ai.testing_status'), false);
        const r = await settingsApp.api.post('ai_test_profile', { profile_id: pid });
        btn.disabled = false;
        if (r && r.success) {
          setProfStatus('✅ ' + (r.message || t('ai.test_ok')), false);
          if (Array.isArray(r.models) && r.models.length > 0) {
            const nextProfiles = profiles.map(p => p.id === pid ? { ...p, models: r.models.slice(0, 40) } : { ...p });
            await settingsApp.api.post('ai_save_user_config', { config: { profiles: nextProfiles } });
            renderAiPanel(container, settingsApp);
          }
        } else {
          setProfStatus('❌ ' + ((r && r.error) || t('ai.test_failed')), true);
        }
      });
    });

    container.querySelectorAll('.ai-delete-profile-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        const pid = btn.dataset.id;
        const nextProfiles = profiles.filter(p => p.id !== pid);
        const nextActive = cfg.active_profile_id === pid ? (nextProfiles[0] ? nextProfiles[0].id : '') : cfg.active_profile_id;
        const r = await settingsApp.api.post('ai_save_user_config', {
          config: { profiles: nextProfiles, active_profile_id: nextActive }
        });
        if (r && r.success) {
          settingsApp.toast.info(t('ai.deleted_toast'));
          if (window.EventBus) window.EventBus.emit('ai:config:changed', r.config || {});
          renderAiPanel(container, settingsApp);
        }
      });
    });

    // Save behavior, active model, autonomy & per-app permissions
    const behaviorForm = container.querySelector('#aiBehaviorForm');
    if (behaviorForm) {
      behaviorForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const disabledApps = [];
        container.querySelectorAll('.ai-app-allow-chk').forEach(chk => {
          if (!chk.checked && chk.dataset.appId) disabledApps.push(chk.dataset.appId);
        });
        const r = await settingsApp.api.post('ai_save_user_config', {
          config: {
            active_profile_id: container.querySelector('#aiActiveProfile')?.value || '',
            active_model: container.querySelector('#aiActiveModel')?.value.trim() || '',
            auxiliary_profile_id: container.querySelector('#aiAuxProfile')?.value || '',
            auxiliary_model: container.querySelector('#aiAuxModel')?.value.trim() || '',
            autonomy_level: container.querySelector('#aiAutonomyLevel')?.value || 'assisted',
            max_tool_steps: Number(container.querySelector('#aiMaxSteps')?.value || 8),
            vision_enabled: Boolean(container.querySelector('#aiVisionEnabled')?.checked),
            context_caching: Boolean(container.querySelector('#aiContextCaching')?.checked),
            auto_compact_threshold: Number(container.querySelector('#aiAutoCompactThreshold')?.value ?? 48000),
            thinking_budget: container.querySelector('#aiThinkingBudget')?.value || 'auto',
            eco_mode: container.querySelector('#aiEcoMode')?.value || 'standard',
            session_cost_cap_usd: Number(container.querySelector('#aiSessionCostCap')?.value ?? 0),
            weekly_cost_cap_usd: Number(container.querySelector('#aiWeeklyCostCap')?.value ?? 0),
            daily_request_cap: Number(container.querySelector('#aiDailyReqCap')?.value ?? 0),
            iteration_confirm_threshold: Number(container.querySelector('#aiIterConfirmThreshold')?.value ?? 10),
            system_prompt: container.querySelector('#aiSystemPrompt')?.value || '',
            disabled_apps: disabledApps
          }
        });
        if (r && r.success) {
          settingsApp.toast.success(t('ai.saved_toast'));
          if (window.EventBus) window.EventBus.emit('ai:config:changed', r.config || {});
          renderAiPanel(container, settingsApp);
        } else {
          settingsApp.toast.error((r && r.error) || t('users.action_error'));
        }
      });
    }

    const resetUsageBtn = container.querySelector('#aiResetUsageBtn');
    if (resetUsageBtn) {
      resetUsageBtn.addEventListener('click', async () => {
        if (!window.confirm(t('ai.finops_reset_usage_confirm'))) return;
        resetUsageBtn.disabled = true;
        try {
          const r = await settingsApp.api.post('ai_reset_usage_ledger', {});
          if (r && r.success) {
            settingsApp.toast.success(t('ai.finops_reset_usage_toast'));
            if (window.EventBus) window.EventBus.emit('ai:config:changed', {});
          } else {
            settingsApp.toast.error((r && r.error) || t('users.action_error'));
          }
        } catch (err) {
          settingsApp.toast.error((err && err.message) || t('users.action_error'));
        } finally {
          resetUsageBtn.disabled = false;
        }
      });
    }

    // Admin policy form & shared provider test
    const admStatusEl = container.querySelector('#aiAdminStatusMsg');
    const setAdmStatus = (msg, isError = false) => {
      if (!admStatusEl) return;
      admStatusEl.textContent = msg;
      admStatusEl.style.display = msg ? 'block' : 'none';
      admStatusEl.style.color = isError ? '#ef4444' : '#22c55e';
      admStatusEl.style.borderColor = isError ? 'rgba(239,68,68,0.45)' : 'rgba(34,197,94,0.45)';
    };

    const testSharedBtn = container.querySelector('#aiAdmTestSharedBtn');
    if (testSharedBtn) {
      testSharedBtn.addEventListener('click', async () => {
        testSharedBtn.disabled = true;
        setAdmStatus('⏳ ' + t('ai.testing_status'), false);
        const r = await settingsApp.api.post('ai_test_profile', {
          is_shared: true,
          profile: {
            type: container.querySelector('#aiAdmSharedType')?.value || 'openai_compat',
            base_url: container.querySelector('#aiAdmSharedUrl')?.value.trim() || '',
            api_key: container.querySelector('#aiAdmSharedKey')?.value.trim() || ''
          }
        });
        testSharedBtn.disabled = false;
        if (r && r.success) {
          if (Array.isArray(r.models) && r.models.length > 0) {
            const mEl = container.querySelector('#aiAdmSharedModels');
            if (mEl) mEl.value = r.models.slice(0, 30).join(', ');
          }
          setAdmStatus('✅ ' + (r.message || t('ai.test_ok')), false);
        } else {
          setAdmStatus('❌ ' + ((r && r.error) || t('ai.test_failed')), true);
        }
      });
    }

    const admForm = container.querySelector('#aiAdminPolicyForm');
    if (admForm) {
      admForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const sharedKey = container.querySelector('#aiAdmSharedKey')?.value.trim() || '';
        const sharedPayload = {
          label: container.querySelector('#aiAdmSharedLabel')?.value.trim() || 'Instance Default LLM',
          type: container.querySelector('#aiAdmSharedType')?.value || 'openai_compat',
          base_url: container.querySelector('#aiAdmSharedUrl')?.value.trim() || '',
          default_model: container.querySelector('#aiAdmSharedModel')?.value.trim() || '',
          models: (container.querySelector('#aiAdmSharedModels')?.value || '').split(',').map(s => s.trim()).filter(Boolean)
        };
        if (sharedKey) sharedPayload.api_key = sharedKey;

        const r = await settingsApp.api.post('ai_save_admin_policy', {
          policy: {
            enabled: Boolean(container.querySelector('#aiAdmEnabled')?.checked),
            allow_authenticated_users: Boolean(container.querySelector('#aiAdmAllowUsers')?.checked),
            allow_private_lan: Boolean(container.querySelector('#aiAdmAllowLan')?.checked),
            allowed_domains: container.querySelector('#aiAdmDomains')?.value || '',
            rate_limit_per_minute: Number(container.querySelector('#aiAdmRateLimit')?.value || 30),
            max_tool_steps: Number(container.querySelector('#aiAdmMaxSteps')?.value || 10),
            shared_provider_enabled: Boolean(container.querySelector('#aiAdmSharedEnabled')?.checked),
            shared_provider: sharedPayload
          }
        });
        if (r && r.success) {
          settingsApp.toast.success(t('ai.admin_saved_toast'));
          if (window.EventBus) window.EventBus.emit('ai:config:changed', {});
          renderAiPanel(container, settingsApp);
        } else {
          setAdmStatus('❌ ' + ((r && r.error) || t('users.action_error')), true);
        }
      });
    }
  }

  window.AtelierAiPanel = {
    render: renderAiPanel
  };
})(window);
