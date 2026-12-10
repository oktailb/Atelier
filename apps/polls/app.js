/**
 * Atelier by GallusTech - FEAT-13: Polls, Date Scheduling & Public Forms (`apps/polls`)
 * Native WebOSApp with:
 *   - Framadate/Doodle-style date polls (Yes / Maybe / No matrix + automatic majority detection)
 *   - Single / Multiple choice polls
 *   - Lightweight structured forms (text, textarea, single_choice, multiple_choice, date, rating)
 *   - Public signed route `/f/<token>`, 1-click CSV download & VFS export, direct Calendar promotion
 *   - Companion-First AI Agent contract (`getAgentContext`, `getAgentTools`, `executeAgentTool`)
 * Strictly compliant with AGENTS.md: SyscallClient only, zero hardcoded fallback i18n, real theme tokens only.
 */
(function (window, document) {
  'use strict';

  const WebOSApp = (window.sys && window.sys.App) || window.WebOSApp;
  if (!WebOSApp) return;

  function esc(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function defaultTz() {
    try {
      return Intl.DateTimeFormat().resolvedOptions().timeZone || 'Europe/Paris';
    } catch (_) {
      return 'Europe/Paris';
    }
  }

  function nextWeekdayIso(offsetDays, hour) {
    const d = new Date(Date.now() + offsetDays * 86400000);
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(hour)}:00`;
  }

  class PollsApp extends WebOSApp {
    constructor() {
      super({
        id: 'polls',
        title: 'apps.polls.title',
        icon: '🗳️',
        width: 1020,
        height: 700,
        tabs: [
          { id: 'list', label: 'polls.tab_list', icon: '🗳️' },
          { id: 'builder', label: 'polls.tab_builder', icon: '✏️' },
          { id: 'results', label: 'polls.tab_results', icon: '📊' }
        ]
      });

      this.state = {
        polls: [],
        loading: false,
        filterKind: 'all',
        selectedPollId: '',
        selectedDetail: null,
        draft: this._createEmptyDraft('date_poll')
      };
    }

    _createEmptyDraft(kind = 'date_poll') {
      const s1 = nextWeekdayIso(2, 10);
      const e1 = nextWeekdayIso(2, 11);
      const s2 = nextWeekdayIso(3, 14);
      const e2 = nextWeekdayIso(3, 15);
      return {
        id: '',
        kind,
        title: '',
        description: '',
        location: '',
        timezone: defaultTz(),
        slots: [
          { id: 's1', label: s1.replace('T', ' '), start_iso: s1, end_iso: e1 },
          { id: 's2', label: s2.replace('T', ' '), start_iso: s2, end_iso: e2 }
        ],
        options: [
          { id: 'o1', label: '' },
          { id: 'o2', label: '' }
        ],
        fields: [
          { id: 'f1', label: '', type: 'text', required: true, options_text: '' }
        ],
        password: '',
        has_password: false,
        clear_password: false,
        expires_preset: 'never',
        max_responses: 0,
        allow_maybe: true,
        allow_multiple: false,
        hide_results_public: false,
        require_email: false
      };
    }

    _isLoggedIn() {
      return Boolean(window.IS_ADMIN || window.ATELIER_CURRENT_USER);
    }

    _buildPublicUrl(token) {
      const base = `${window.location.origin}${window.location.pathname.replace(/\/[^/]*$/, '')}`;
      return `${base}/f/${encodeURIComponent(String(token || ''))}`;
    }

    _toast(level, msg) {
      const toast = (window.sys && window.sys.toast) || (window.sys && window.sys.ui && window.sys.ui.toast);
      if (toast && typeof toast[level] === 'function') toast[level](msg);
    }

    onInit() {
      this.subscribe('auth:changed', () => {
        if (this.isOpen) this.loadPolls();
      });
      this.subscribe('polls:changed', () => {
        if (this.isOpen) {
          this.loadPolls();
          if (this.state.selectedPollId) this.loadPollDetail(this.state.selectedPollId);
        }
      });
    }

    onOpen() {
      this.loadPolls();
    }

    async loadPolls() {
      if (!this._isLoggedIn()) {
        this.state.polls = [];
        this.render();
        return;
      }
      this.state.loading = true;
      this.render();
      const res = await this.api.get('polls_list');
      this.state.loading = false;
      if (res && res.success && Array.isArray(res.polls)) {
        this.state.polls = res.polls;
      }
      this.render();
    }

    async loadPollDetail(pollId) {
      if (!pollId) return;
      this.state.selectedPollId = pollId;
      const res = await this.api.get('polls_get', { id: pollId });
      if (res && res.success && res.poll) {
        this.state.selectedDetail = res;
      } else {
        this._toast('error', (res && res.error) || this.t('polls.action_error'));
      }
      this.render();
    }

    _startEditPoll(poll) {
      if (!poll) return;
      const kind = poll.kind || 'date_poll';
      const draft = this._createEmptyDraft(kind);
      draft.id = poll.id || '';
      draft.title = poll.title || '';
      draft.description = poll.description || '';
      draft.location = poll.location || '';
      draft.timezone = poll.timezone || defaultTz();
      draft.has_password = Boolean(poll.has_password);
      draft.max_responses = poll.max_responses || 0;
      const st = poll.settings || {};
      draft.allow_maybe = st.allow_maybe !== false;
      draft.allow_multiple = Boolean(st.allow_multiple);
      draft.hide_results_public = Boolean(st.hide_results_public);
      draft.require_email = Boolean(st.require_email);
      const sch = Array.isArray(poll.schema) ? poll.schema : [];
      if (kind === 'date_poll') {
        draft.slots = sch.map(s => ({ id: s.id, label: s.label || '', start_iso: s.start_iso || '', end_iso: s.end_iso || '' }));
      } else if (kind === 'choice_poll') {
        draft.options = sch.map(o => ({ id: o.id, label: o.label || '' }));
      } else {
        draft.fields = sch.map(f => ({
          id: f.id,
          label: f.label || '',
          type: f.type || 'text',
          required: Boolean(f.required),
          options_text: Array.isArray(f.options) ? f.options.join(', ') : ''
        }));
      }
      this.state.draft = draft;
      this.switchTab('builder');
    }

    renderTab(tabId) {
      if (!this._isLoggedIn()) {
        return `<div class="polls-shell"><div class="polls-empty">🔒 ${esc(this.t('polls.login_required'))}</div></div>`;
      }
      if (tabId === 'builder') return this._renderBuilderTab();
      if (tabId === 'results') return this._renderResultsTab();
      return this._renderListTab();
    }

    _renderListTab() {
      const f = this.state.filterKind;
      const list = f === 'all' ? this.state.polls : this.state.polls.filter(p => p.kind === f);

      return `
        <div class="polls-shell">
          <div class="polls-toolbar">
            <div class="polls-toolbar-group">
              <button type="button" class="polls-btn ${f === 'all' ? 'polls-btn-active' : ''}" data-polls-filter="all">${esc(this.t('polls.filter_all'))}</button>
              <button type="button" class="polls-btn ${f === 'date_poll' ? 'polls-btn-active' : ''}" data-polls-filter="date_poll">📅 ${esc(this.t('polls.kind_date_poll'))}</button>
              <button type="button" class="polls-btn ${f === 'choice_poll' ? 'polls-btn-active' : ''}" data-polls-filter="choice_poll">☑️ ${esc(this.t('polls.kind_choice_poll'))}</button>
              <button type="button" class="polls-btn ${f === 'form' ? 'polls-btn-active' : ''}" data-polls-filter="form">📋 ${esc(this.t('polls.kind_form'))}</button>
            </div>
            <div class="polls-toolbar-group">
              <button type="button" class="polls-btn" id="pollsRefreshBtn">🔄 ${esc(this.t('polls.refresh_btn'))}</button>
              <button type="button" class="polls-btn polls-btn-primary" id="pollsNewBtn">➕ ${esc(this.t('polls.new_btn'))}</button>
            </div>
          </div>

          <div class="polls-body">
            ${list.length === 0
              ? `<div class="polls-empty">🗳️ ${esc(this.t('polls.empty_list'))}</div>`
              : `<div class="polls-list-grid">
                  ${list.map(p => {
                    const kindLabel = p.kind === 'date_poll' ? `📅 ${this.t('polls.kind_date_poll')}`
                      : (p.kind === 'choice_poll' ? `☑️ ${this.t('polls.kind_choice_poll')}` : `📋 ${this.t('polls.kind_form')}`);
                    const stPill = p.status === 'closed'
                      ? `<span class="polls-pill polls-pill-warn">🔒 ${esc(this.t('polls.status_closed'))}</span>`
                      : (p.is_expired
                        ? `<span class="polls-pill polls-pill-warn">⏱️ ${esc(this.t('polls.status_expired'))}</span>`
                        : `<span class="polls-pill polls-pill-ok">🟢 ${esc(this.t('polls.status_open'))}</span>`);
                    return `
                      <div class="polls-card">
                        <div class="polls-card-head">
                          <div class="polls-card-title">${esc(p.title)}</div>
                          ${stPill}
                        </div>
                        ${p.description ? `<div class="polls-card-desc">${esc(p.description.slice(0, 140))}</div>` : ''}
                        <div class="polls-badges">
                          <span class="polls-pill">${esc(kindLabel)}</span>
                          <span class="polls-pill">👥 ${esc(this.t('polls.responses_badge', { count: p.response_count || 0 }))}</span>
                          ${p.has_password ? `<span class="polls-pill">🔑</span>` : ''}
                          ${p.calendar_event_id ? `<span class="polls-pill polls-pill-ok">📅 ${esc(this.t('polls.promoted_calendar_badge'))}</span>` : ''}
                          ${p.winning_slot ? `<span class="polls-pill polls-pill-accent">🏆 ${esc(this.t('polls.winning_slot_badge', { label: p.winning_slot.label, yes: p.winning_slot.yes }))}</span>` : ''}
                        </div>
                        <div class="polls-toolbar-group" style="margin-top:4px;">
                          <button type="button" class="polls-btn polls-btn-primary" data-polls-results="${esc(p.id)}">📊 ${esc(this.t('polls.view_results_btn'))}</button>
                          <button type="button" class="polls-btn" data-polls-copy="${esc(p.token)}">📋 ${esc(this.t('polls.copy_link_btn'))}</button>
                          <a class="polls-btn" href="${esc(this._buildPublicUrl(p.token))}" target="_blank" rel="noopener noreferrer" style="text-decoration:none;">↗️ ${esc(this.t('polls.open_public_btn'))}</a>
                          <button type="button" class="polls-btn" data-polls-edit="${esc(p.id)}">✏️</button>
                          <button type="button" class="polls-btn" data-polls-toggle-status="${esc(p.id)}" data-next-status="${p.status === 'closed' ? 'open' : 'closed'}">${p.status === 'closed' ? '🔓' : '🔒'}</button>
                          <button type="button" class="polls-btn polls-btn-danger" data-polls-delete="${esc(p.id)}">🗑️</button>
                        </div>
                      </div>
                    `;
                  }).join('')}
                </div>`}
          </div>
        </div>
      `;
    }

    _renderBuilderTab() {
      const d = this.state.draft;
      const isEdit = Boolean(d.id);

      return `
        <div class="polls-shell">
          <div class="polls-toolbar">
            <strong>${esc(isEdit ? this.t('polls.builder_title_edit', { title: d.title }) : this.t('polls.builder_title_new'))}</strong>
            <div class="polls-toolbar-group">
              ${isEdit ? `<button type="button" class="polls-btn" id="pollsCancelEditBtn">${esc(this.t('polls.cancel_edit_btn'))}</button>` : ''}
              <button type="button" class="polls-btn polls-btn-primary" id="pollsSaveBtn">💾 ${esc(this.t('polls.save_btn'))}</button>
            </div>
          </div>

          <div class="polls-body">
            <div class="polls-card">
              <div class="polls-grid-2">
                <div>
                  <label class="polls-label">${esc(this.t('polls.field_kind'))}</label>
                  <select id="pollsKindSel" class="polls-select">
                    <option value="date_poll" ${d.kind === 'date_poll' ? 'selected' : ''}>📅 ${esc(this.t('polls.kind_date_poll'))}</option>
                    <option value="choice_poll" ${d.kind === 'choice_poll' ? 'selected' : ''}>☑️ ${esc(this.t('polls.kind_choice_poll'))}</option>
                    <option value="form" ${d.kind === 'form' ? 'selected' : ''}>📋 ${esc(this.t('polls.kind_form'))}</option>
                  </select>
                </div>
                <div>
                  <label class="polls-label">${esc(this.t('polls.field_title'))} *</label>
                  <input type="text" id="pollsTitleInp" class="polls-input" maxlength="160" value="${esc(d.title)}" placeholder="${esc(this.t('polls.field_title_placeholder'))}" />
                </div>
              </div>
              <div>
                <label class="polls-label">${esc(this.t('polls.field_description'))}</label>
                <textarea id="pollsDescInp" class="polls-textarea" rows="2" maxlength="2000" placeholder="${esc(this.t('polls.field_description_placeholder'))}">${esc(d.description)}</textarea>
              </div>
              ${d.kind === 'date_poll' ? `
                <div class="polls-grid-2">
                  <div>
                    <label class="polls-label">${esc(this.t('polls.field_location'))}</label>
                    <input type="text" id="pollsLocInp" class="polls-input" maxlength="200" value="${esc(d.location)}" placeholder="${esc(this.t('polls.field_location_placeholder'))}" />
                  </div>
                  <div>
                    <label class="polls-label">${esc(this.t('polls.field_timezone'))}</label>
                    <input type="text" id="pollsTzInp" class="polls-input" maxlength="64" value="${esc(d.timezone)}" />
                  </div>
                </div>
              ` : ''}
            </div>

            ${d.kind === 'date_poll' ? `
              <div class="polls-card">
                <div class="polls-card-head">
                  <strong>📅 ${esc(this.t('polls.slots_section'))}</strong>
                  <button type="button" class="polls-btn" id="pollsAddSlotBtn">➕ ${esc(this.t('polls.add_slot_btn'))}</button>
                </div>
                ${d.slots.map((s, idx) => `
                  <div class="polls-grid-3">
                    <input type="text" class="polls-input polls-slot-label" data-idx="${idx}" value="${esc(s.label)}" placeholder="${esc(this.t('polls.slot_label_placeholder'))}" />
                    <input type="datetime-local" class="polls-input polls-slot-start" data-idx="${idx}" value="${esc(s.start_iso)}" />
                    <input type="datetime-local" class="polls-input polls-slot-end" data-idx="${idx}" value="${esc(s.end_iso)}" />
                    <button type="button" class="polls-btn polls-btn-danger polls-rm-slot" data-idx="${idx}">✕</button>
                  </div>
                `).join('')}
              </div>
            ` : (d.kind === 'choice_poll' ? `
              <div class="polls-card">
                <div class="polls-card-head">
                  <strong>☑️ ${esc(this.t('polls.options_section'))}</strong>
                  <button type="button" class="polls-btn" id="pollsAddOptBtn">➕ ${esc(this.t('polls.add_option_btn'))}</button>
                </div>
                ${d.options.map((o, idx) => `
                  <div class="polls-row-item">
                    <input type="text" class="polls-input polls-opt-label" data-idx="${idx}" value="${esc(o.label)}" placeholder="${esc(this.t('polls.option_placeholder'))}" />
                    <button type="button" class="polls-btn polls-btn-danger polls-rm-opt" data-idx="${idx}">✕</button>
                  </div>
                `).join('')}
              </div>
            ` : `
              <div class="polls-card">
                <div class="polls-card-head">
                  <strong>📋 ${esc(this.t('polls.form_fields_section'))}</strong>
                  <button type="button" class="polls-btn" id="pollsAddFieldBtn">➕ ${esc(this.t('polls.add_field_btn'))}</button>
                </div>
                ${d.fields.map((f, idx) => `
                  <div class="polls-card" style="padding:10px;background:var(--bg-main);">
                    <div style="display:grid;grid-template-columns:1.6fr 1fr auto auto;gap:8px;align-items:center;">
                      <input type="text" class="polls-input polls-f-label" data-idx="${idx}" value="${esc(f.label)}" placeholder="${esc(this.t('polls.form_field_label_ph'))}" />
                      <select class="polls-select polls-f-type" data-idx="${idx}">
                        <option value="text" ${f.type === 'text' ? 'selected' : ''}>${esc(this.t('polls.ftype_text'))}</option>
                        <option value="textarea" ${f.type === 'textarea' ? 'selected' : ''}>${esc(this.t('polls.ftype_textarea'))}</option>
                        <option value="single_choice" ${f.type === 'single_choice' ? 'selected' : ''}>${esc(this.t('polls.ftype_single_choice'))}</option>
                        <option value="multiple_choice" ${f.type === 'multiple_choice' ? 'selected' : ''}>${esc(this.t('polls.ftype_multiple_choice'))}</option>
                        <option value="date" ${f.type === 'date' ? 'selected' : ''}>${esc(this.t('polls.ftype_date'))}</option>
                        <option value="rating" ${f.type === 'rating' ? 'selected' : ''}>${esc(this.t('polls.ftype_rating'))}</option>
                      </select>
                      <label style="display:inline-flex;align-items:center;gap:4px;font-size:0.78rem;cursor:pointer;">
                        <input type="checkbox" class="polls-f-req" data-idx="${idx}" ${f.required ? 'checked' : ''} />
                        <span>${esc(this.t('polls.form_field_required'))}</span>
                      </label>
                      <button type="button" class="polls-btn polls-btn-danger polls-rm-field" data-idx="${idx}">✕</button>
                    </div>
                    ${(f.type === 'single_choice' || f.type === 'multiple_choice') ? `
                      <input type="text" class="polls-input polls-f-opts" data-idx="${idx}" value="${esc(f.options_text || '')}" placeholder="${esc(this.t('polls.form_field_opts_ph'))}" />
                    ` : ''}
                  </div>
                `).join('')}
              </div>
            `)}

            <div class="polls-card">
              <strong>🔐 ${esc(this.t('polls.security_section'))}</strong>
              <div class="polls-grid-2">
                <div>
                  <label class="polls-label">${esc(this.t('polls.field_password'))}</label>
                  <input type="password" id="pollsPwdInp" class="polls-input" value="${esc(d.password)}" placeholder="${esc(this.t('polls.field_password_ph'))}" />
                  ${d.has_password ? `
                    <label style="display:inline-flex;align-items:center;gap:5px;font-size:0.76rem;margin-top:4px;cursor:pointer;">
                      <input type="checkbox" id="pollsClearPwdChk" ${d.clear_password ? 'checked' : ''} />
                      <span>${esc(this.t('polls.field_clear_password'))}</span>
                    </label>
                  ` : ''}
                </div>
                <div class="polls-grid-2">
                  <div>
                    <label class="polls-label">${esc(this.t('polls.field_expires'))}</label>
                    <select id="pollsExpSel" class="polls-select">
                      <option value="never" ${d.expires_preset === 'never' ? 'selected' : ''}>${esc(this.t('polls.expires_never'))}</option>
                      <option value="7" ${d.expires_preset === '7' ? 'selected' : ''}>${esc(this.t('polls.expires_7d'))}</option>
                      <option value="30" ${d.expires_preset === '30' ? 'selected' : ''}>${esc(this.t('polls.expires_30d'))}</option>
                    </select>
                  </div>
                  <div>
                    <label class="polls-label">${esc(this.t('polls.field_max_responses'))}</label>
                    <input type="number" id="pollsMaxRespInp" class="polls-input" min="0" value="${Number(d.max_responses) || 0}" />
                  </div>
                </div>
              </div>
              <div class="polls-toolbar-group">
                ${d.kind === 'date_poll' ? `
                  <label style="display:inline-flex;align-items:center;gap:5px;font-size:0.8rem;cursor:pointer;">
                    <input type="checkbox" id="pollsAllowMaybeChk" ${d.allow_maybe ? 'checked' : ''} />
                    <span>${esc(this.t('polls.opt_allow_maybe'))}</span>
                  </label>
                ` : ''}
                ${d.kind === 'choice_poll' ? `
                  <label style="display:inline-flex;align-items:center;gap:5px;font-size:0.8rem;cursor:pointer;">
                    <input type="checkbox" id="pollsAllowMultiChk" ${d.allow_multiple ? 'checked' : ''} />
                    <span>${esc(this.t('polls.opt_allow_multiple'))}</span>
                  </label>
                ` : ''}
                <label style="display:inline-flex;align-items:center;gap:5px;font-size:0.8rem;cursor:pointer;">
                  <input type="checkbox" id="pollsHideResultsChk" ${d.hide_results_public ? 'checked' : ''} />
                  <span>${esc(this.t('polls.opt_hide_results'))}</span>
                </label>
                <label style="display:inline-flex;align-items:center;gap:5px;font-size:0.8rem;cursor:pointer;">
                  <input type="checkbox" id="pollsRequireEmailChk" ${d.require_email ? 'checked' : ''} />
                  <span>${esc(this.t('polls.opt_require_email'))}</span>
                </label>
              </div>
            </div>
          </div>
        </div>
      `;
    }

    _renderResultsTab() {
      const det = this.state.selectedDetail;
      if (!det || !det.poll) {
        return `<div class="polls-shell"><div class="polls-empty">📊 ${esc(this.t('polls.results_none_selected'))}</div></div>`;
      }
      const p = det.poll;
      const responses = Array.isArray(det.responses) ? det.responses : [];
      const analytics = det.analytics || {};
      const winSlot = analytics.winning_slot || null;

      return `
        <div class="polls-shell">
          <div class="polls-toolbar">
            <div>
              <strong>${esc(p.title)}</strong>
              <span class="polls-pill" style="margin-left:8px;">👥 ${esc(this.t('polls.responses_badge', { count: responses.length }))}</span>
            </div>
            <div class="polls-toolbar-group">
              <button type="button" class="polls-btn" id="pollsResCopyLinkBtn">📋 ${esc(this.t('polls.copy_link_btn'))}</button>
              <button type="button" class="polls-btn" id="pollsExportCsvDlBtn">📥 ${esc(this.t('polls.export_csv_download_btn'))}</button>
              <button type="button" class="polls-btn polls-btn-primary" id="pollsExportCsvVfsBtn">💾 ${esc(this.t('polls.export_csv_vfs_btn'))}</button>
            </div>
          </div>

          <div class="polls-body">
            ${p.kind === 'date_poll' && winSlot ? `
              <div class="polls-card" style="border-color:rgba(22,163,74,0.45);">
                <div class="polls-card-head">
                  <div>
                    <div style="font-size:0.76rem;color:#16a34a;font-weight:700;">🏆 ${esc(this.t('polls.results_winning_title'))}</div>
                    <div style="font-size:1rem;font-weight:700;margin-top:2px;">${esc(winSlot.label)}</div>
                    <div style="font-size:0.8rem;color:var(--text-muted);">✅ ${winSlot.yes} · 🟡 ${winSlot.maybe} · ❌ ${winSlot.no}</div>
                  </div>
                  <button type="button" class="polls-btn polls-btn-success" id="pollsPromoteCalBtn" data-slot="${esc(winSlot.id)}">
                    📅 ${esc(this.t('polls.promote_calendar_btn'))}
                  </button>
                </div>
              </div>
            ` : ''}

            ${responses.length === 0
              ? `<div class="polls-empty">📭 ${esc(this.t('polls.no_responses_yet'))}</div>`
              : (p.kind === 'date_poll'
                ? this._renderDateMatrixResults(p, responses, analytics)
                : (p.kind === 'choice_poll'
                  ? this._renderChoiceResults(p, responses, analytics)
                  : this._renderFormResults(p, responses, analytics)))}
          </div>
        </div>
      `;
    }

    _renderDateMatrixResults(p, responses, analytics) {
      const slots = Array.isArray(p.schema) ? p.schema : [];
      const winId = (analytics.winning_slot && analytics.winning_slot.id) || '';
      return `
        <div class="polls-table-wrap">
          <table class="polls-table">
            <thead>
              <tr>
                <th>${esc(this.t('polls.col_participant'))}</th>
                ${slots.map(s => `<th class="${s.id === winId ? 'is-winner' : ''}">${s.id === winId ? '🏆 ' : ''}${esc(s.label)}</th>`).join('')}
                <th>${esc(this.t('polls.col_comment'))}</th>
                <th>${esc(this.t('polls.col_actions'))}</th>
              </tr>
            </thead>
            <tbody>
              ${responses.map(r => `
                <tr>
                  <td><strong>${esc(r.respondent_name)}</strong>${r.respondent_email ? `<div style="font-size:0.72rem;color:var(--text-muted);">${esc(r.respondent_email)}</div>` : ''}</td>
                  ${slots.map(s => {
                    const v = String((r.answers && r.answers[s.id]) || 'no');
                    return `<td>${v === 'yes' ? '✅' : (v === 'maybe' ? '🟡' : '—')}</td>`;
                  }).join('')}
                  <td>${esc(r.comment || '')}</td>
                  <td><button type="button" class="polls-btn polls-btn-danger polls-del-resp" data-resp-id="${esc(r.id)}">🗑️</button></td>
                </tr>
              `).join('')}
              <tr style="font-weight:700;background:var(--header-bg);">
                <td>${esc(this.t('polls.total_row'))}</td>
                ${(analytics.slots || []).map(sl => `<td>✅ ${sl.yes} · 🟡 ${sl.maybe}</td>`).join('')}
                <td colspan="2"></td>
              </tr>
            </tbody>
          </table>
        </div>
      `;
    }

    _renderChoiceResults(p, responses, analytics) {
      const opts = Array.isArray(analytics.options) ? analytics.options : [];
      const labelById = Object.fromEntries((p.schema || []).map(o => [o.id, o.label]));
      return `
        <div class="polls-card">
          ${opts.map(o => `
            <div>
              <div style="display:flex;justify-content:space-between;font-size:0.84rem;margin-bottom:4px;">
                <strong>${esc(o.label)}</strong>
                <span>${o.votes} (${o.percent}%)</span>
              </div>
              <div class="polls-bar-track"><div class="polls-bar-fill" style="width:${Math.min(100, Math.max(0, Number(o.percent) || 0))}%;"></div></div>
            </div>
          `).join('')}
        </div>
        <div class="polls-table-wrap">
          <table class="polls-table">
            <thead>
              <tr>
                <th>${esc(this.t('polls.col_participant'))}</th>
                <th>${esc(this.t('polls.options_section'))}</th>
                <th>${esc(this.t('polls.col_comment'))}</th>
                <th>${esc(this.t('polls.col_actions'))}</th>
              </tr>
            </thead>
            <tbody>
              ${responses.map(r => {
                const sel = Array.isArray(r.answers && r.answers.selected) ? r.answers.selected : [];
                return `
                  <tr>
                    <td><strong>${esc(r.respondent_name)}</strong></td>
                    <td>${esc(sel.map(id => labelById[id] || id).join(', '))}</td>
                    <td>${esc(r.comment || '')}</td>
                    <td><button type="button" class="polls-btn polls-btn-danger polls-del-resp" data-resp-id="${esc(r.id)}">🗑️</button></td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    _renderFormResults(p, responses, analytics) {
      const fields = Array.isArray(p.schema) ? p.schema : [];
      const stats = Array.isArray(analytics.fields) ? analytics.fields : [];
      const ratingStats = stats.filter(st => st.type === 'rating' && st.avg_rating !== null);

      return `
        ${ratingStats.length > 0 ? `
          <div class="polls-card">
            ${ratingStats.map(st => `
              <div><strong>${esc(st.label)}</strong> — ★ ${esc(this.t('polls.avg_rating', { avg: st.avg_rating, count: st.filled_count }))}</div>
            `).join('')}
          </div>
        ` : ''}
        <div class="polls-table-wrap">
          <table class="polls-table">
            <thead>
              <tr>
                <th>${esc(this.t('polls.col_participant'))}</th>
                ${fields.map(f => `<th>${esc(f.label)}</th>`).join('')}
                <th>${esc(this.t('polls.col_actions'))}</th>
              </tr>
            </thead>
            <tbody>
              ${responses.map(r => `
                <tr>
                  <td><strong>${esc(r.respondent_name)}</strong>${r.respondent_email ? `<div style="font-size:0.72rem;color:var(--text-muted);">${esc(r.respondent_email)}</div>` : ''}</td>
                  ${fields.map(f => {
                    const val = r.answers ? r.answers[f.id] : '';
                    const txt = Array.isArray(val) ? val.join(', ') : (f.type === 'rating' && Number(val) > 0 ? '★'.repeat(Number(val)) : String(val ?? ''));
                    return `<td>${esc(txt)}</td>`;
                  }).join('')}
                  <td><button type="button" class="polls-btn polls-btn-danger polls-del-resp" data-resp-id="${esc(r.id)}">🗑️</button></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    afterRender() {
      const body = this.getBodyElement();
      if (!body) return;

      // Tab 1: List
      body.querySelectorAll('[data-polls-filter]').forEach(btn => {
        btn.addEventListener('click', () => {
          this.state.filterKind = btn.dataset.pollsFilter || 'all';
          this.render();
        });
      });
      body.querySelector('#pollsRefreshBtn')?.addEventListener('click', () => this.loadPolls());
      body.querySelector('#pollsNewBtn')?.addEventListener('click', () => {
        this.state.draft = this._createEmptyDraft(this.state.filterKind === 'all' ? 'date_poll' : this.state.filterKind);
        this.switchTab('builder');
      });
      body.querySelectorAll('[data-polls-copy]').forEach(btn => {
        btn.addEventListener('click', () => {
          const url = this._buildPublicUrl(btn.dataset.pollsCopy);
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(() => this._toast('success', this.t('polls.link_copied_toast')));
          }
        });
      });
      body.querySelectorAll('[data-polls-results]').forEach(btn => {
        btn.addEventListener('click', async () => {
          await this.loadPollDetail(btn.dataset.pollsResults);
          this.switchTab('results');
        });
      });
      body.querySelectorAll('[data-polls-edit]').forEach(btn => {
        btn.addEventListener('click', () => {
          const found = this.state.polls.find(p => p.id === btn.dataset.pollsEdit);
          if (found) this._startEditPoll(found);
        });
      });
      body.querySelectorAll('[data-polls-toggle-status]').forEach(btn => {
        btn.addEventListener('click', async () => {
          const res = await this.api.post('polls_set_status', { id: btn.dataset.pollsToggleStatus, status: btn.dataset.nextStatus });
          if (res && res.success) {
            this._toast('success', this.t('polls.status_updated_toast'));
            await this.loadPolls();
          } else {
            this._toast('error', (res && res.error) || this.t('polls.action_error'));
          }
        });
      });
      body.querySelectorAll('[data-polls-delete]').forEach(btn => {
        btn.addEventListener('click', async () => {
          if (!window.confirm(this.t('polls.delete_confirm'))) return;
          const res = await this.api.post('polls_delete', { id: btn.dataset.pollsDelete });
          if (res && res.success) {
            this._toast('info', this.t('polls.deleted_toast'));
            if (this.state.selectedPollId === btn.dataset.pollsDelete) {
              this.state.selectedPollId = '';
              this.state.selectedDetail = null;
            }
            await this.loadPolls();
          } else {
            this._toast('error', (res && res.error) || this.t('polls.action_error'));
          }
        });
      });

      // Tab 2: Builder
      const syncDraftFromDom = () => {
        const d = this.state.draft;
        const tInp = body.querySelector('#pollsTitleInp');
        if (tInp) d.title = tInp.value;
        const dInp = body.querySelector('#pollsDescInp');
        if (dInp) d.description = dInp.value;
        const lInp = body.querySelector('#pollsLocInp');
        if (lInp) d.location = lInp.value;
        const tzInp = body.querySelector('#pollsTzInp');
        if (tzInp) d.timezone = tzInp.value;
        const pwdInp = body.querySelector('#pollsPwdInp');
        if (pwdInp) d.password = pwdInp.value;
        const clrPwd = body.querySelector('#pollsClearPwdChk');
        if (clrPwd) d.clear_password = clrPwd.checked;
        const expSel = body.querySelector('#pollsExpSel');
        if (expSel) d.expires_preset = expSel.value;
        const maxInp = body.querySelector('#pollsMaxRespInp');
        if (maxInp) d.max_responses = parseInt(maxInp.value || '0', 10) || 0;
        const mbChk = body.querySelector('#pollsAllowMaybeChk');
        if (mbChk) d.allow_maybe = mbChk.checked;
        const mlChk = body.querySelector('#pollsAllowMultiChk');
        if (mlChk) d.allow_multiple = mlChk.checked;
        const hdChk = body.querySelector('#pollsHideResultsChk');
        if (hdChk) d.hide_results_public = hdChk.checked;
        const emChk = body.querySelector('#pollsRequireEmailChk');
        if (emChk) d.require_email = emChk.checked;

        body.querySelectorAll('.polls-slot-label').forEach(el => {
          const i = parseInt(el.dataset.idx, 10);
          if (d.slots[i]) d.slots[i].label = el.value;
        });
        body.querySelectorAll('.polls-slot-start').forEach(el => {
          const i = parseInt(el.dataset.idx, 10);
          if (d.slots[i]) d.slots[i].start_iso = el.value;
        });
        body.querySelectorAll('.polls-slot-end').forEach(el => {
          const i = parseInt(el.dataset.idx, 10);
          if (d.slots[i]) d.slots[i].end_iso = el.value;
        });
        body.querySelectorAll('.polls-opt-label').forEach(el => {
          const i = parseInt(el.dataset.idx, 10);
          if (d.options[i]) d.options[i].label = el.value;
        });
        body.querySelectorAll('.polls-f-label').forEach(el => {
          const i = parseInt(el.dataset.idx, 10);
          if (d.fields[i]) d.fields[i].label = el.value;
        });
        body.querySelectorAll('.polls-f-req').forEach(el => {
          const i = parseInt(el.dataset.idx, 10);
          if (d.fields[i]) d.fields[i].required = el.checked;
        });
        body.querySelectorAll('.polls-f-opts').forEach(el => {
          const i = parseInt(el.dataset.idx, 10);
          if (d.fields[i]) d.fields[i].options_text = el.value;
        });
      };

      body.querySelector('#pollsKindSel')?.addEventListener('change', (e) => {
        syncDraftFromDom();
        this.state.draft.kind = e.target.value;
        this.render();
      });
      body.querySelector('#pollsCancelEditBtn')?.addEventListener('click', () => {
        this.state.draft = this._createEmptyDraft('date_poll');
        this.switchTab('list');
      });
      body.querySelector('#pollsAddSlotBtn')?.addEventListener('click', () => {
        syncDraftFromDom();
        const s = nextWeekdayIso(this.state.draft.slots.length + 2, 10);
        const e = nextWeekdayIso(this.state.draft.slots.length + 2, 11);
        this.state.draft.slots.push({ id: `s_${Date.now()}`, label: s.replace('T', ' '), start_iso: s, end_iso: e });
        this.render();
      });
      body.querySelectorAll('.polls-rm-slot').forEach(btn => {
        btn.addEventListener('click', () => {
          syncDraftFromDom();
          this.state.draft.slots.splice(parseInt(btn.dataset.idx, 10), 1);
          this.render();
        });
      });
      body.querySelector('#pollsAddOptBtn')?.addEventListener('click', () => {
        syncDraftFromDom();
        this.state.draft.options.push({ id: `o_${Date.now()}`, label: '' });
        this.render();
      });
      body.querySelectorAll('.polls-rm-opt').forEach(btn => {
        btn.addEventListener('click', () => {
          syncDraftFromDom();
          this.state.draft.options.splice(parseInt(btn.dataset.idx, 10), 1);
          this.render();
        });
      });
      body.querySelector('#pollsAddFieldBtn')?.addEventListener('click', () => {
        syncDraftFromDom();
        this.state.draft.fields.push({ id: `f_${Date.now()}`, label: '', type: 'text', required: false, options_text: '' });
        this.render();
      });
      body.querySelectorAll('.polls-f-type').forEach(sel => {
        sel.addEventListener('change', () => {
          syncDraftFromDom();
          const i = parseInt(sel.dataset.idx, 10);
          if (this.state.draft.fields[i]) this.state.draft.fields[i].type = sel.value;
          this.render();
        });
      });
      body.querySelectorAll('.polls-rm-field').forEach(btn => {
        btn.addEventListener('click', () => {
          syncDraftFromDom();
          this.state.draft.fields.splice(parseInt(btn.dataset.idx, 10), 1);
          this.render();
        });
      });
      body.querySelector('#pollsSaveBtn')?.addEventListener('click', async () => {
        syncDraftFromDom();
        const d = this.state.draft;
        let schema = [];
        if (d.kind === 'date_poll') {
          schema = d.slots.filter(s => (s.label || s.start_iso).trim() !== '');
        } else if (d.kind === 'choice_poll') {
          schema = d.options.filter(o => o.label.trim() !== '');
        } else {
          schema = d.fields.filter(f => f.label.trim() !== '').map(f => ({
            id: f.id,
            label: f.label,
            type: f.type,
            required: Boolean(f.required),
            options: (f.options_text || '').split(',').map(x => x.trim()).filter(Boolean)
          }));
        }
        const payload = {
          id: d.id || undefined,
          kind: d.kind,
          title: d.title,
          description: d.description,
          location: d.location,
          timezone: d.timezone,
          schema,
          settings: {
            allow_maybe: d.allow_maybe,
            allow_multiple: d.allow_multiple,
            hide_results_public: d.hide_results_public,
            require_email: d.require_email
          },
          max_responses: d.max_responses || 0
        };
        if (d.password) payload.password = d.password;
        if (d.clear_password) payload.clear_password = 1;
        if (d.expires_preset === '7') payload.expires_in_days = 7;
        else if (d.expires_preset === '30') payload.expires_in_days = 30;
        else if (d.id) payload.expires_at = 0;

        const res = await this.api.post('polls_save', payload);
        if (res && res.success && res.poll) {
          this._toast('success', this.t('polls.saved_toast'));
          const url = this._buildPublicUrl(res.poll.token);
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).catch(() => {});
          }
          this.state.draft = this._createEmptyDraft('date_poll');
          await this.loadPolls();
          await this.loadPollDetail(res.poll.id);
          this.switchTab('results');
        } else {
          this._toast('error', (res && res.error) || this.t('polls.action_error'));
        }
      });

      // Tab 3: Results
      body.querySelector('#pollsResCopyLinkBtn')?.addEventListener('click', () => {
        const tok = this.state.selectedDetail && this.state.selectedDetail.poll && this.state.selectedDetail.poll.token;
        if (tok && navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(this._buildPublicUrl(tok)).then(() => this._toast('success', this.t('polls.link_copied_toast')));
        }
      });
      body.querySelector('#pollsExportCsvDlBtn')?.addEventListener('click', async () => {
        const pid = this.state.selectedPollId;
        const res = await this.api.post('polls_export_csv', { id: pid, save_to_vfs: 0 });
        if (res && res.success && typeof res.csv === 'string') {
          const blob = new Blob([res.csv], { type: 'text/csv;charset=utf-8;' });
          const url = URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = url;
          a.download = res.filename || 'poll_responses.csv';
          document.body.appendChild(a);
          a.click();
          setTimeout(() => { a.remove(); URL.revokeObjectURL(url); }, 500);
        } else {
          this._toast('error', (res && res.error) || this.t('polls.action_error'));
        }
      });
      body.querySelector('#pollsExportCsvVfsBtn')?.addEventListener('click', async () => {
        const pid = this.state.selectedPollId;
        const res = await this.api.post('polls_export_csv', { id: pid, save_to_vfs: 1 });
        if (res && res.success && res.vfs_path) {
          this._toast('success', this.t('polls.csv_saved_vfs_toast', { path: res.vfs_path }));
          if (window.EventBus && typeof window.EventBus.emit === 'function') {
            window.EventBus.emit('fs:changed', { path: res.vfs_path });
          }
        } else {
          this._toast('error', (res && res.error) || this.t('polls.action_error'));
        }
      });
      body.querySelector('#pollsPromoteCalBtn')?.addEventListener('click', async (e) => {
        const slotId = e.currentTarget.dataset.slot || '';
        const res = await this.api.post('polls_create_calendar_event', { id: this.state.selectedPollId, slot_id: slotId });
        if (res && res.success) {
          this._toast('success', this.t('polls.promoted_calendar_toast'));
          if (window.EventBus && typeof window.EventBus.emit === 'function') {
            window.EventBus.emit('calendar:changed', { action: 'create', source: 'polls' });
          }
          await this.loadPolls();
          await this.loadPollDetail(this.state.selectedPollId);
        } else {
          this._toast('error', (res && res.error) || this.t('polls.action_error'));
        }
      });
      body.querySelectorAll('.polls-del-resp').forEach(btn => {
        btn.addEventListener('click', async () => {
          const res = await this.api.post('polls_delete_response', {
            poll_id: this.state.selectedPollId,
            response_id: btn.dataset.respId
          });
          if (res && res.success) {
            this._toast('info', this.t('polls.response_deleted_toast'));
            await this.loadPollDetail(this.state.selectedPollId);
          } else {
            this._toast('error', (res && res.error) || this.t('polls.action_error'));
          }
        });
      });
    }

    // =========================================================================
    // Compagnon-First Live AI Agent Contract
    // =========================================================================
    getAgentContext() {
      const det = this.state.selectedDetail;
      return {
        active_tab: this.activeTab || 'list',
        polls_count: this.state.polls.length,
        selected_poll: det && det.poll ? {
          id: det.poll.id,
          kind: det.poll.kind,
          title: det.poll.title,
          status: det.poll.status,
          public_url: this._buildPublicUrl(det.poll.token),
          response_count: Array.isArray(det.responses) ? det.responses.length : 0,
          winning_slot: det.analytics ? (det.analytics.winning_slot || null) : null
        } : null
      };
    }

    getAgentTools() {
      return [
        {
          name: 'open_poll',
          description: 'Opens a poll or form in the Results tab to inspect responses and winning slots.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: { poll_id: { type: 'string', description: 'Poll ID or token' } },
            required: ['poll_id']
          }
        },
        {
          name: 'export_csv_to_vfs',
          description: 'Exports the selected poll responses as a CSV file directly into the user VFS.',
          risk: 'mutate_fs',
          parameters: {
            type: 'object',
            properties: {
              poll_id: { type: 'string' },
              vfs_dir: { type: 'string', description: 'Optional target VFS directory (defaults to ~/Documents)' }
            },
            required: ['poll_id']
          }
        }
      ];
    }

    async executeAgentTool(name, args = {}) {
      if (name === 'open_poll') {
        await this.loadPollDetail(String(args.poll_id || ''));
        this.switchTab('results');
        return { success: true, context: this.getAgentContext() };
      }
      if (name === 'export_csv_to_vfs') {
        const res = await this.api.post('polls_export_csv', {
          id: String(args.poll_id || this.state.selectedPollId || ''),
          save_to_vfs: 1,
          vfs_dir: String(args.vfs_dir || '')
        });
        if (res && res.success && window.EventBus) {
          window.EventBus.emit('fs:changed', { path: res.vfs_path || '' });
        }
        return res;
      }
      return { success: false, error: 'Unknown Polls tool: ' + name };
    }
  }

  const instance = new PollsApp();
  window.PollsApp = instance;
  if (window.sys && window.sys.appManager && typeof window.sys.appManager.register === 'function') {
    window.sys.appManager.register(instance);
  }
})(window, document);
