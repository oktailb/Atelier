/**
 * Atelier by GallusTech - Phase H (Lot 2): Workflow Studio / Automations Panel (`apps/settings/automations-panel.js`)
 *
 * Mounted inside Control Panel (`settings` app, tab `automations`).
 * Provides:
 *   - Guided IFTTT rule editor ("When Trigger -> Then Action") with dynamic fields per trigger/action
 *   - Rule list with status badges, enable/disable toggle, instant manual test runner, edit & delete
 *   - Execution history (`automation_runs`) with status badges, target path, duration, and summary/error
 *
 * Security & Quality invariants:
 *   - Uses `window.sys.api` (`SyscallClient`) exclusively for all backend calls.
 *   - Zero hardcoded fallback strings in `t()` calls — all labels live in `apps/settings/locales/{fr,en,ja}.json`.
 *   - Full HTML escaping (`esc()`) for every dynamic value.
 */
(function (window) {
  'use strict';

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function t(key, params) {
    if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
      return window.I18nEngine.t(key, params);
    }
    return key;
  }

  function formatTs(ts) {
    if (!ts) return '—';
    try {
      return new Date(Number(ts) * 1000).toLocaleString();
    } catch (e) {
      return String(ts);
    }
  }

  const state = {
    subtab: 'rules', // 'rules' | 'runs'
    rules: [],
    runs: [],
    isAdmin: false,
    loaded: false,
    loading: false,
    editingRule: null, // null | rule object
    showForm: false
  };

  function getDefaultDraft() {
    return {
      id: 0,
      name: '',
      enabled: true,
      trigger_type: 'on_upload',
      trigger_config: { dir: '', glob: '*' },
      action_type: 'auto_tag',
      action_config: { tags: [], append: true },
      ai_daily_quota: 20
    };
  }

  async function loadData(container, settingsApp) {
    if (!window.sys || !window.sys.api) return;
    state.loading = true;
    renderView(container, settingsApp);
    try {
      const [rulesRes, runsRes] = await Promise.all([
        window.sys.api.get('automation_list_rules'),
        window.sys.api.get('automation_list_runs', { limit: 60 })
      ]);
      if (rulesRes && rulesRes.success) {
        state.rules = Array.isArray(rulesRes.rules) ? rulesRes.rules : [];
        state.isAdmin = Boolean(rulesRes.is_admin);
      }
      if (runsRes && runsRes.success) {
        state.runs = Array.isArray(runsRes.runs) ? runsRes.runs : [];
      }
      state.loaded = true;
    } catch (e) {
      if (settingsApp && settingsApp.toast) settingsApp.toast.error(t('auto.err_load'));
    } finally {
      state.loading = false;
      renderView(container, settingsApp);
    }
  }

  function renderTriggerFields(draft) {
    const tc = draft.trigger_config || {};
    const trig = draft.trigger_type || 'on_upload';
    const dirField = `
      <div class="auto-field">
        <label>${esc(t('auto.field_dir'))}</label>
        <input type="text" id="autoTrigDir" value="${esc(tc.dir || '')}" placeholder="${esc(t('auto.field_dir_ph'))}" />
      </div>`;

    if (trig === 'schedule') {
      return `
        <div class="auto-grid-2">
          <div class="auto-field">
            <label>${esc(t('auto.field_cron'))}</label>
            <input type="text" id="autoTrigCron" value="${esc(tc.cron || '0 * * * *')}" placeholder="0 * * * *" />
            <small>${esc(t('auto.field_cron_hint'))}</small>
          </div>
          ${dirField}
        </div>`;
    }
    if (trig === 'on_tag_added') {
      return `
        <div class="auto-grid-2">
          ${dirField}
          <div class="auto-field">
            <label>${esc(t('auto.field_tag_filter'))}</label>
            <input type="text" id="autoTrigTag" value="${esc(tc.tag || '')}" placeholder="${esc(t('auto.field_tag_filter_ph'))}" />
          </div>
        </div>`;
    }
    if (trig === 'on_dropbox_upload') {
      return `
        <div class="auto-grid-3">
          ${dirField}
          <div class="auto-field">
            <label>${esc(t('auto.field_share_token'))}</label>
            <input type="text" id="autoTrigToken" value="${esc(tc.share_token || '')}" placeholder="${esc(t('auto.field_share_token_ph'))}" />
          </div>
          <div class="auto-field">
            <label>${esc(t('auto.field_glob'))}</label>
            <input type="text" id="autoTrigGlob" value="${esc(tc.glob || '*')}" placeholder="*.pdf, *.md" />
          </div>
        </div>`;
    }
    // on_upload
    return `
      <div class="auto-grid-2">
        ${dirField}
        <div class="auto-field">
          <label>${esc(t('auto.field_glob'))}</label>
          <input type="text" id="autoTrigGlob" value="${esc(tc.glob || '*')}" placeholder="*.pdf, *.jpg, *.md" />
        </div>
      </div>`;
  }

  function renderActionFields(draft) {
    const ac = draft.action_config || {};
    const act = draft.action_type || 'auto_tag';

    if (act === 'auto_tag') {
      const tagStr = Array.isArray(ac.tags) ? ac.tags.join(', ') : String(ac.tags || '');
      return `
        <div class="auto-field">
          <label>${esc(t('auto.field_tags'))}</label>
          <input type="text" id="autoActTags" value="${esc(tagStr)}" placeholder="${esc(t('auto.field_tags_ph'))}" />
        </div>
        <label class="auto-chk-row">
          <input type="checkbox" id="autoActAppend" ${ac.append !== false ? 'checked' : ''} />
          <span>${esc(t('auto.field_tags_append'))}</span>
        </label>`;
    }

    if (act === 'vfs_move_rename') {
      return `
        <div class="auto-grid-2">
          <div class="auto-field">
            <label>${esc(t('auto.field_target_dir'))}</label>
            <input type="text" id="autoActTargetDir" value="${esc(ac.target_dir || '')}" placeholder="${esc(t('auto.field_target_dir_ph'))}" />
          </div>
          <div class="auto-field">
            <label>${esc(t('auto.field_rename_tpl'))}</label>
            <input type="text" id="autoActRenameTpl" value="${esc(ac.rename_template || '')}" placeholder="{date}_{stem}.{ext}" />
            <small>${esc(t('auto.field_rename_hint'))}</small>
          </div>
        </div>`;
    }

    if (act === 'ai_summarize_md') {
      const mode = ac.mode || 'summarize';
      return `
        <div class="auto-grid-3">
          <div class="auto-field">
            <label>${esc(t('auto.field_ai_mode'))}</label>
            <select id="autoActAiMode">
              <option value="summarize" ${mode === 'summarize' ? 'selected' : ''}>${esc(t('auto.ai_mode_summarize'))}</option>
              <option value="extract" ${mode === 'extract' ? 'selected' : ''}>${esc(t('auto.ai_mode_extract'))}</option>
              <option value="classify" ${mode === 'classify' ? 'selected' : ''}>${esc(t('auto.ai_mode_classify'))}</option>
            </select>
          </div>
          <div class="auto-field">
            <label>${esc(t('auto.field_output_dir'))}</label>
            <input type="text" id="autoActOutDir" value="${esc(ac.output_dir || '')}" placeholder="${esc(t('auto.field_output_dir_ph'))}" />
          </div>
          <div class="auto-field">
            <label>${esc(t('auto.field_ai_quota'))}</label>
            <input type="number" id="autoActAiQuota" min="1" max="100" value="${esc(draft.ai_daily_quota || 20)}" />
          </div>
        </div>
        <div class="auto-field">
          <label>${esc(t('auto.field_ai_prompt'))}</label>
          <textarea id="autoActAiPrompt" rows="2" placeholder="${esc(t('auto.field_ai_prompt_ph'))}">${esc(ac.prompt || '')}</textarea>
        </div>`;
    }

    if (act === 'send_email') {
      return `
        <div class="auto-grid-2">
          <div class="auto-field">
            <label>${esc(t('auto.field_email_to'))}</label>
            <input type="email" id="autoActEmailTo" value="${esc(ac.to || '')}" placeholder="alice@example.com" />
          </div>
          <div class="auto-field">
            <label>${esc(t('auto.field_email_subject'))}</label>
            <input type="text" id="autoActEmailSubject" value="${esc(ac.subject || 'Atelier: {name}')}" />
          </div>
        </div>
        <div class="auto-field">
          <label>${esc(t('auto.field_email_body'))}</label>
          <textarea id="autoActEmailBody" rows="2">${esc(ac.body || 'Rule {rule_name} triggered on {path} ({date}).')}</textarea>
        </div>`;
    }

    // webhook
    return `
      <div class="auto-grid-2">
        <div class="auto-field">
          <label>${esc(t('auto.field_webhook_url'))}</label>
          <input type="url" id="autoActWebhookUrl" value="${esc(ac.url || '')}" placeholder="https://hooks.example.com/atelier" />
          <small>${esc(t('auto.field_webhook_ssrf'))}</small>
        </div>
        <div class="auto-field">
          <label>${esc(t('auto.field_webhook_secret'))}</label>
          <input type="password" id="autoActWebhookSecret" value="" placeholder="${esc(ac.has_secret ? t('auto.field_webhook_secret_saved') : t('auto.field_webhook_secret_ph'))}" autocomplete="new-password" />
        </div>
      </div>`;
  }

  function renderFormHtml(draft) {
    return `
      <div class="auto-card auto-form-card">
        <div class="auto-card-header">
          <strong>${esc(draft.id ? t('auto.form_edit_title') : t('auto.form_new_title'))}</strong>
          <button type="button" id="autoCancelFormBtn" class="auto-btn-ghost">${esc(t('common.cancel'))}</button>
        </div>
        <div class="auto-grid-2">
          <div class="auto-field">
            <label>${esc(t('auto.field_name'))}</label>
            <input type="text" id="autoRuleName" value="${esc(draft.name || '')}" placeholder="${esc(t('auto.field_name_ph'))}" />
          </div>
          <div class="auto-field">
            <label>${esc(t('auto.field_trigger'))}</label>
            <select id="autoTriggerSelect">
              <option value="on_upload" ${draft.trigger_type === 'on_upload' ? 'selected' : ''}>📤 ${esc(t('auto.trig_on_upload'))}</option>
              <option value="on_file_saved" ${draft.trigger_type === 'on_file_saved' ? 'selected' : ''}>💾 ${esc(t('auto.trig_on_file_saved'))}</option>
              <option value="on_dropbox_upload" ${draft.trigger_type === 'on_dropbox_upload' ? 'selected' : ''}>📥 ${esc(t('auto.trig_on_dropbox_upload'))}</option>
              <option value="on_tag_added" ${draft.trigger_type === 'on_tag_added' ? 'selected' : ''}>🏷️ ${esc(t('auto.trig_on_tag_added'))}</option>
              <option value="schedule" ${draft.trigger_type === 'schedule' ? 'selected' : ''}>⏰ ${esc(t('auto.trig_schedule'))}</option>
            </select>
          </div>
        </div>
        <div class="auto-subbox">
          <div class="auto-subbox-title">${esc(t('auto.section_when'))}</div>
          ${renderTriggerFields(draft)}
        </div>
        <div class="auto-field" style="margin-top:8px;">
          <label>${esc(t('auto.field_action'))}</label>
          <select id="autoActionSelect">
            <option value="auto_tag" ${draft.action_type === 'auto_tag' ? 'selected' : ''}>🏷️ ${esc(t('auto.act_auto_tag'))}</option>
            <option value="vfs_move_rename" ${draft.action_type === 'vfs_move_rename' ? 'selected' : ''}>📂 ${esc(t('auto.act_vfs_move_rename'))}</option>
            <option value="ai_summarize_md" ${draft.action_type === 'ai_summarize_md' ? 'selected' : ''}>✨ ${esc(t('auto.act_ai_summarize_md'))}</option>
            <option value="send_email" ${draft.action_type === 'send_email' ? 'selected' : ''}>✉️ ${esc(t('auto.act_send_email'))}</option>
            <option value="webhook" ${draft.action_type === 'webhook' ? 'selected' : ''}>🔗 ${esc(t('auto.act_webhook'))}</option>
          </select>
        </div>
        <div class="auto-subbox">
          <div class="auto-subbox-title">${esc(t('auto.section_then'))}</div>
          ${renderActionFields(draft)}
        </div>
        <div class="auto-form-footer">
          <label class="auto-chk-row">
            <input type="checkbox" id="autoRuleEnabled" ${draft.enabled !== false ? 'checked' : ''} />
            <span>${esc(t('auto.field_enabled'))}</span>
          </label>
          <button type="button" id="autoSaveRuleBtn" class="auto-btn-primary">💾 ${esc(t('auto.save_rule_btn'))}</button>
        </div>
      </div>`;
  }

  function readDraftFromDom(container, baseDraft) {
    const draft = Object.assign({}, baseDraft);
    const val = (id) => {
      const el = container.querySelector('#' + id);
      return el ? el.value : '';
    };
    const chk = (id, def = true) => {
      const el = container.querySelector('#' + id);
      return el ? Boolean(el.checked) : def;
    };

    draft.name = val('autoRuleName').trim();
    draft.trigger_type = val('autoTriggerSelect') || draft.trigger_type;
    draft.action_type = val('autoActionSelect') || draft.action_type;
    draft.enabled = chk('autoRuleEnabled', true);

    if (draft.trigger_type === 'schedule') {
      draft.trigger_config = { cron: val('autoTrigCron').trim() || '0 * * * *', dir: val('autoTrigDir').trim() };
    } else if (draft.trigger_type === 'on_tag_added') {
      draft.trigger_config = { dir: val('autoTrigDir').trim(), tag: val('autoTrigTag').trim() };
    } else if (draft.trigger_type === 'on_dropbox_upload') {
      draft.trigger_config = { dir: val('autoTrigDir').trim(), share_token: val('autoTrigToken').trim(), glob: val('autoTrigGlob').trim() || '*' };
    } else {
      draft.trigger_config = { dir: val('autoTrigDir').trim(), glob: val('autoTrigGlob').trim() || '*' };
    }

    if (draft.action_type === 'auto_tag') {
      draft.action_config = {
        tags: val('autoActTags').split(/[,;]+/).map(s => s.trim()).filter(Boolean),
        append: chk('autoActAppend', true)
      };
    } else if (draft.action_type === 'vfs_move_rename') {
      draft.action_config = {
        target_dir: val('autoActTargetDir').trim(),
        rename_template: val('autoActRenameTpl').trim()
      };
    } else if (draft.action_type === 'ai_summarize_md') {
      draft.ai_daily_quota = Math.max(1, Math.min(100, parseInt(val('autoActAiQuota'), 10) || 20));
      draft.action_config = {
        mode: val('autoActAiMode') || 'summarize',
        output_dir: val('autoActOutDir').trim(),
        prompt: val('autoActAiPrompt').trim()
      };
    } else if (draft.action_type === 'send_email') {
      draft.action_config = {
        to: val('autoActEmailTo').trim(),
        subject: val('autoActEmailSubject').trim(),
        body: val('autoActEmailBody').trim()
      };
    } else if (draft.action_type === 'webhook') {
      draft.action_config = {
        url: val('autoActWebhookUrl').trim(),
        secret: val('autoActWebhookSecret').trim()
      };
    }
    return draft;
  }

  function renderRulesListHtml() {
    if (state.rules.length === 0) {
      return `<div class="auto-empty">${esc(t('auto.empty_rules'))}</div>`;
    }
    return state.rules.map(r => {
      const trigLbl = t('auto.trig_' + r.trigger_type);
      const actLbl = t('auto.act_' + r.action_type);
      const statusBadge = r.last_status
        ? `<span class="auto-badge auto-st-${esc(r.last_status)}">${esc(r.last_status)}</span>`
        : '';
      return `
        <div class="auto-card auto-rule-row ${r.enabled ? '' : 'is-disabled'}">
          <div class="auto-rule-main">
            <div class="auto-rule-title-row">
              <strong>${esc(r.name)}</strong>
              <span class="auto-badge">${esc(trigLbl)}</span>
              <span>→</span>
              <span class="auto-badge auto-badge-act">${esc(actLbl)}</span>
              ${statusBadge}
            </div>
            <div class="auto-rule-meta">
              ${esc(t('auto.runs_counter', { count: r.run_count || 0 }))} · ${esc(t('auto.last_run_lbl'))}: ${esc(formatTs(r.last_run_at))}
            </div>
          </div>
          <div class="auto-rule-actions">
            <label class="auto-switch" title="${esc(t('auto.field_enabled'))}">
              <input type="checkbox" data-auto-toggle="${r.id}" ${r.enabled ? 'checked' : ''} />
            </label>
            <button type="button" class="auto-btn-ghost" data-auto-test="${r.id}" title="${esc(t('auto.test_rule_btn'))}">▶</button>
            <button type="button" class="auto-btn-ghost" data-auto-edit="${r.id}" title="${esc(t('auto.edit_rule_btn'))}">✏️</button>
            <button type="button" class="auto-btn-ghost auto-danger" data-auto-delete="${r.id}" title="${esc(t('auto.delete_rule_btn'))}">🗑️</button>
          </div>
        </div>`;
    }).join('');
  }

  function renderRunsListHtml() {
    if (state.runs.length === 0) {
      return `<div class="auto-empty">${esc(t('auto.empty_runs'))}</div>`;
    }
    const ruleNameById = new Map(state.rules.map(r => [r.id, r.name]));
    return `
      <div class="auto-runs-table-wrap">
        <table class="auto-runs-table">
          <thead>
            <tr>
              <th>${esc(t('auto.col_date'))}</th>
              <th>${esc(t('auto.col_rule'))}</th>
              <th>${esc(t('auto.col_target'))}</th>
              <th>${esc(t('auto.col_status'))}</th>
              <th>${esc(t('auto.col_details'))}</th>
            </tr>
          </thead>
          <tbody>
            ${state.runs.map(run => `
              <tr>
                <td>${esc(formatTs(run.created_at))}</td>
                <td>${esc(ruleNameById.get(run.rule_id) || ('#' + run.rule_id))}</td>
                <td><code>${esc(run.target_path || '—')}</code></td>
                <td><span class="auto-badge auto-st-${esc(run.status)}">${esc(run.status)}</span> (${run.duration_ms || 0} ms)</td>
                <td>${esc(run.error_message || run.summary || '—')}</td>
              </tr>`).join('')}
          </tbody>
        </table>
      </div>`;
  }

  function renderView(container, settingsApp) {
    if (!container) return;
    const isLoggedIn = Boolean(window.ATELIER_CURRENT_USER || window.IS_ADMIN);
    if (!isLoggedIn) {
      container.innerHTML = `<div class="auto-empty">🔒 ${esc(t('auto.login_required'))}</div>`;
      return;
    }

    container.innerHTML = `
      <style>
        .auto-wrap { display:flex; flex-direction:column; gap:12px; color:var(--text-main); }
        .auto-header { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; }
        .auto-header h3 { margin:0; font-size:1.05rem; }
        .auto-header p { margin:3px 0 0; font-size:0.8rem; color:var(--text-muted); }
        .auto-tabs { display:flex; gap:6px; align-items:center; }
        .auto-tab-btn, .auto-btn-ghost, .auto-btn-primary {
          padding:6px 12px; border-radius:8px; cursor:pointer; font-size:0.8rem; font-weight:600;
          border:1px solid var(--border-color); background:var(--bg-card); color:var(--text-main);
        }
        .auto-tab-btn.active, .auto-btn-primary {
          background:var(--accent-primary, #4f46e5); color:#fff; border-color:transparent;
        }
        .auto-danger { color:#ef4444; }
        .auto-card {
          background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; padding:12px;
        }
        .auto-card-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
        .auto-rule-row { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; }
        .auto-rule-row.is-disabled { opacity:0.6; }
        .auto-rule-title-row { display:flex; align-items:center; gap:6px; flex-wrap:wrap; font-size:0.86rem; }
        .auto-rule-meta { font-size:0.74rem; color:var(--text-muted); margin-top:4px; }
        .auto-rule-actions { display:flex; align-items:center; gap:6px; }
        .auto-badge {
          display:inline-block; padding:2px 7px; border-radius:999px; font-size:0.7rem;
          background:var(--bg-main); border:1px solid var(--border-color);
        }
        .auto-badge-act { border-color:var(--accent-primary, #6366f1); }
        .auto-st-completed { background:rgba(22,163,74,0.18); border-color:rgba(22,163,74,0.5); color:#22c55e; }
        .auto-st-failed { background:rgba(239,68,68,0.18); border-color:rgba(239,68,68,0.5); color:#ef4444; }
        .auto-st-skipped { background:rgba(245,158,11,0.18); border-color:rgba(245,158,11,0.5); color:#f59e0b; }
        .auto-grid-2 { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:10px; }
        .auto-grid-3 { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:10px; }
        .auto-field { display:flex; flex-direction:column; gap:4px; margin-bottom:8px; }
        .auto-field label { font-size:0.76rem; font-weight:600; color:var(--text-muted); }
        .auto-field input, .auto-field select, .auto-field textarea {
          padding:7px 9px; border-radius:7px; border:1px solid var(--border-color);
          background:var(--bg-main); color:var(--text-main); font-size:0.8rem; font-family:inherit;
        }
        .auto-field small { font-size:0.71rem; color:var(--text-muted); }
        .auto-subbox {
          margin-top:8px; padding:10px; border-radius:8px; border:1px dashed var(--border-color); background:var(--bg-main);
        }
        .auto-subbox-title { font-size:0.72rem; font-weight:700; text-transform:uppercase; color:var(--text-muted); margin-bottom:8px; }
        .auto-chk-row { display:inline-flex; align-items:center; gap:6px; font-size:0.8rem; cursor:pointer; }
        .auto-form-footer { display:flex; align-items:center; justify-content:space-between; margin-top:10px; }
        .auto-empty { padding:24px; text-align:center; color:var(--text-muted); background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; font-size:0.84rem; }
        .auto-guard-note { font-size:0.75rem; color:var(--text-muted); padding:8px 10px; border-radius:8px; background:var(--bg-card); border:1px solid var(--border-color); }
        .auto-runs-table-wrap { overflow-x:auto; border:1px solid var(--border-color); border-radius:10px; background:var(--bg-card); }
        .auto-runs-table { width:100%; border-collapse:collapse; font-size:0.77rem; }
        .auto-runs-table th, .auto-runs-table td { padding:8px 10px; border-bottom:1px solid var(--border-color); text-align:left; }
        .auto-runs-table th { color:var(--text-muted); font-weight:600; }
      </style>
      <div class="auto-wrap">
        <div class="auto-header">
          <div>
            <h3>⚡ ${esc(t('auto.title'))}</h3>
            <p>${esc(t('auto.subtitle'))}</p>
          </div>
          <div class="auto-tabs">
            <button type="button" class="auto-tab-btn ${state.subtab === 'rules' ? 'active' : ''}" data-auto-subtab="rules">${esc(t('auto.tab_rules'))} (${state.rules.length})</button>
            <button type="button" class="auto-tab-btn ${state.subtab === 'runs' ? 'active' : ''}" data-auto-subtab="runs">${esc(t('auto.tab_runs'))} (${state.runs.length})</button>
            <button type="button" id="autoNewRuleBtn" class="auto-btn-primary">➕ ${esc(t('auto.new_rule_btn'))}</button>
            <button type="button" id="autoRefreshBtn" class="auto-btn-ghost" title="${esc(t('auto.refresh_btn'))}">🔄</button>
          </div>
        </div>
        <div class="auto-guard-note">🛡️ ${esc(t('auto.guardrails_note'))}</div>
        ${state.showForm ? renderFormHtml(state.editingRule || getDefaultDraft()) : ''}
        ${state.loading && !state.loaded ? `<div class="auto-empty">${esc(t('auto.loading'))}</div>` : (state.subtab === 'runs' ? renderRunsListHtml() : renderRulesListHtml())}
      </div>
    `;

    bindEvents(container, settingsApp);
  }

  function bindEvents(container, settingsApp) {
    container.querySelectorAll('[data-auto-subtab]').forEach(btn => {
      btn.addEventListener('click', () => {
        state.subtab = btn.dataset.autoSubtab || 'rules';
        renderView(container, settingsApp);
      });
    });

    const newBtn = container.querySelector('#autoNewRuleBtn');
    if (newBtn) {
      newBtn.addEventListener('click', () => {
        state.subtab = 'rules';
        state.editingRule = getDefaultDraft();
        state.showForm = true;
        renderView(container, settingsApp);
      });
    }

    const refreshBtn = container.querySelector('#autoRefreshBtn');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', () => loadData(container, settingsApp));
    }

    const cancelBtn = container.querySelector('#autoCancelFormBtn');
    if (cancelBtn) {
      cancelBtn.addEventListener('click', () => {
        state.showForm = false;
        state.editingRule = null;
        renderView(container, settingsApp);
      });
    }

    const trigSel = container.querySelector('#autoTriggerSelect');
    if (trigSel) {
      trigSel.addEventListener('change', () => {
        state.editingRule = readDraftFromDom(container, state.editingRule || getDefaultDraft());
        state.editingRule.trigger_type = trigSel.value;
        renderView(container, settingsApp);
      });
    }

    const actSel = container.querySelector('#autoActionSelect');
    if (actSel) {
      actSel.addEventListener('change', () => {
        state.editingRule = readDraftFromDom(container, state.editingRule || getDefaultDraft());
        state.editingRule.action_type = actSel.value;
        renderView(container, settingsApp);
      });
    }

    const saveBtn = container.querySelector('#autoSaveRuleBtn');
    if (saveBtn) {
      saveBtn.addEventListener('click', async () => {
        const draft = readDraftFromDom(container, state.editingRule || getDefaultDraft());
        const res = await window.sys.api.post('automation_save_rule', { rule: draft });
        if (res && res.success) {
          state.showForm = false;
          state.editingRule = null;
          if (settingsApp && settingsApp.toast) settingsApp.toast.success(t('auto.saved_toast'));
          await loadData(container, settingsApp);
        } else if (settingsApp && settingsApp.toast) {
          settingsApp.toast.error((res && res.error) || t('auto.err_save'));
        }
      });
    }

    container.querySelectorAll('[data-auto-toggle]').forEach(chk => {
      chk.addEventListener('change', async () => {
        const id = parseInt(chk.dataset.autoToggle, 10);
        const res = await window.sys.api.post('automation_toggle_rule', { rule_id: id, enabled: chk.checked });
        if (res && res.success) {
          await loadData(container, settingsApp);
        } else if (settingsApp && settingsApp.toast) {
          settingsApp.toast.error((res && res.error) || t('auto.err_save'));
        }
      });
    });

    container.querySelectorAll('[data-auto-edit]').forEach(btn => {
      btn.addEventListener('click', () => {
        const id = parseInt(btn.dataset.autoEdit, 10);
        const found = state.rules.find(r => r.id === id);
        if (!found) return;
        state.editingRule = JSON.parse(JSON.stringify(found));
        state.showForm = true;
        renderView(container, settingsApp);
      });
    });

    container.querySelectorAll('[data-auto-delete]').forEach(btn => {
      btn.addEventListener('click', async () => {
        const id = parseInt(btn.dataset.autoDelete, 10);
        const ok = (settingsApp && settingsApp.dialog && typeof settingsApp.dialog.confirm === 'function')
          ? await settingsApp.dialog.confirm(t('auto.delete_confirm'), t('auto.delete_rule_btn'), true)
          : window.confirm(t('auto.delete_confirm'));
        if (!ok) return;
        const res = await window.sys.api.post('automation_delete_rule', { rule_id: id });
        if (res && res.success) {
          if (settingsApp && settingsApp.toast) settingsApp.toast.success(t('auto.deleted_toast'));
          await loadData(container, settingsApp);
        }
      });
    });

    container.querySelectorAll('[data-auto-test]').forEach(btn => {
      btn.addEventListener('click', async () => {
        const id = parseInt(btn.dataset.autoTest, 10);
        const found = state.rules.find(r => r.id === id);
        let samplePath = (found && found.trigger_config && found.trigger_config.dir) || '';
        if (settingsApp && settingsApp.dialog && typeof settingsApp.dialog.prompt === 'function') {
          const entered = await settingsApp.dialog.prompt({
            title: t('auto.test_rule_btn'),
            message: t('auto.test_path_prompt'),
            defaultValue: samplePath
          });
          if (entered === null || entered === undefined) return;
          samplePath = String(entered).trim();
        }
        const res = await window.sys.api.post('automation_test_rule', { rule_id: id, target_path: samplePath, sync: true });
        if (res && res.success) {
          if (settingsApp && settingsApp.toast) settingsApp.toast.success(t('auto.test_ok_toast'));
          state.subtab = 'runs';
          await loadData(container, settingsApp);
        } else if (settingsApp && settingsApp.toast) {
          settingsApp.toast.error((res && (res.error || (res.result && res.result.error))) || t('auto.test_fail_toast'));
          await loadData(container, settingsApp);
        }
      });
    });
  }

  window.AtelierAutomationsPanel = {
    render(container, settingsApp) {
      if (!state.loaded && !state.loading) {
        loadData(container, settingsApp);
      } else {
        renderView(container, settingsApp);
      }
    },
    resetCache() {
      state.loaded = false;
      state.rules = [];
      state.runs = [];
      state.showForm = false;
      state.editingRule = null;
    }
  };
})(window);
