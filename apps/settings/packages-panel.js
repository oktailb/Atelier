/**
 * Atelier by GallusTech - Unified Package Manager Panel (Phase I — Lot 2)
 * Manages Release Channels (stable/beta/main), Signed Catalog Sources (SHA-256/Ed25519),
 * Prerequisite Checks, Batch Updates Queue, and Community Themes (`themes/`).
 */
(function (window) {
  'use strict';

  const esc = (s) => String(s == null ? '' : s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  const t = (key, replacements) => {
    if (window.I18nEngine && typeof window.I18nEngine.t === 'function') {
      return window.I18nEngine.t(key, replacements);
    }
    if (window.sys && window.sys.i18n && typeof window.sys.i18n.t === 'function') {
      return window.sys.i18n.t(key, replacements);
    }
    return key;
  };

  function getApi(settingsApp) {
    return (settingsApp && settingsApp.api) || (window.sys && window.sys.api) || null;
  }

  function isSuperAdminUser() {
    const u = window.ATELIER_CURRENT_USER;
    if (u && u.role) {
      return String(u.role).toLowerCase() === 'superadmin';
    }
    return Boolean(window.IS_ADMIN);
  }

  async function render(container, settingsApp) {
    if (!container) return;

    if (!isSuperAdminUser()) {
      container.innerHTML = `
        <div class="settings-section-card" style="padding:24px;text-align:center;">
          <div style="font-size:2rem;margin-bottom:8px;">🔒</div>
          <h3 style="margin:0 0 6px 0;">${esc(t('pkg.title'))}</h3>
          <p style="margin:0;color:var(--text-muted,#94a3b8);">${esc(t('pkg.admin_only'))}</p>
        </div>
      `;
      return;
    }

    const api = getApi(settingsApp);
    if (!api) return;

    container.innerHTML = `<div style="padding:20px;color:var(--text-muted,#94a3b8);">⏳ ${esc(t('pkg.loading'))}</div>`;

    let overview = null;
    try {
      overview = await api.get('pkg_get_overview', {});
    } catch (_e) {
      overview = null;
    }
    if (!overview || !overview.success) {
      container.innerHTML = `<div class="settings-section-card" style="padding:20px;color:#ef4444;">❌ ${esc((overview && overview.error) || t('pkg.load_error'))}</div>`;
      return;
    }

    const policy = overview.policy || { release_channel: 'stable', require_sha256: true, require_signature: false, catalog_sources: [] };
    const env = overview.environment || {};
    const core = overview.core || {};
    const queue = Array.isArray(overview.update_queue) ? overview.update_queue : [];
    const themes = Array.isArray(overview.themes) ? overview.themes : [];
    const sources = Array.isArray(policy.catalog_sources) ? policy.catalog_sources : [];
    const fmtCaps = (env.archive_formats && env.archive_formats.formats) ? env.archive_formats.formats : {};

    const formatBadges = Object.keys(fmtCaps).map(k => {
      const ok = !!(fmtCaps[k] && fmtCaps[k].supported);
      return `<span style="display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:999px;font-size:0.74rem;background:${ok ? 'rgba(16,185,129,0.16)' : 'rgba(148,163,184,0.14)'};color:${ok ? '#34d399' : '#94a3b8'};">${ok ? '✓' : '✕'} .${esc(k)}</span>`;
    }).join(' ');

    container.innerHTML = `
      <div class="pkg-panel-root" style="display:flex;flex-direction:column;gap:16px;">
        <div id="pkgStatusBanner" style="display:none;padding:10px 14px;border-radius:10px;font-size:0.84rem;"></div>

        <!-- 1. Environment & Release Channel Policy -->
        <div class="settings-section-card" style="padding:16px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
            <div>
              <h3 style="margin:0;">📦 ${esc(t('pkg.title'))}</h3>
              <p style="margin:4px 0 0 0;font-size:0.82rem;color:var(--text-muted,#94a3b8);">${esc(t('pkg.subtitle'))}</p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:0.78rem;">
              <span style="padding:3px 9px;border-radius:8px;background:rgba(99,102,241,0.16);color:#818cf8;">Atelier v${esc(env.atelier_version || core.version || '2.0.0')}</span>
              <span style="padding:3px 9px;border-radius:8px;background:rgba(56,189,248,0.16);color:#38bdf8;">PHP ${esc(env.php_version || '')}</span>
              <span style="padding:3px 9px;border-radius:8px;background:${env.sodium_available ? 'rgba(16,185,129,0.16)' : 'rgba(245,158,11,0.16)'};color:${env.sodium_available ? '#34d399' : '#fbbf24'};">Ed25519: ${esc(env.sodium_available ? t('pkg.sodium_ok') : t('pkg.sodium_missing'))}</span>
            </div>
          </div>

          <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px;">${formatBadges}</div>

          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end;">
            <div>
              <label for="pkgChannelSelect" style="display:block;font-size:0.8rem;font-weight:600;margin-bottom:4px;">${esc(t('pkg.channel_label'))}</label>
              <select id="pkgChannelSelect" class="webos-input" style="width:100%;">
                <option value="stable" ${policy.release_channel === 'stable' ? 'selected' : ''}>${esc(t('pkg.channel_stable'))}</option>
                <option value="beta" ${policy.release_channel === 'beta' ? 'selected' : ''}>${esc(t('pkg.channel_beta'))}</option>
                <option value="main" ${policy.release_channel === 'main' ? 'selected' : ''}>${esc(t('pkg.channel_main'))}</option>
              </select>
            </div>
            <label style="display:flex;align-items:center;gap:8px;font-size:0.83rem;cursor:pointer;">
              <input type="checkbox" id="pkgRequireSha" ${policy.require_sha256 ? 'checked' : ''} />
              <span>${esc(t('pkg.require_sha256'))}</span>
            </label>
            <label style="display:flex;align-items:center;gap:8px;font-size:0.83rem;cursor:pointer;">
              <input type="checkbox" id="pkgRequireSig" ${policy.require_signature ? 'checked' : ''} />
              <span>${esc(t('pkg.require_signature'))}</span>
            </label>
            <div>
              <button type="button" id="pkgSavePolicyBtn" class="webos-btn webos-btn-primary">💾 ${esc(t('pkg.save_policy_btn'))}</button>
            </div>
          </div>
        </div>

        <!-- 2. Batch Update Queue -->
        <div class="settings-section-card" style="padding:16px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
            <h4 style="margin:0;">🔄 ${esc(t('pkg.queue_title'))} (${queue.length})</h4>
            <div style="display:flex;gap:8px;">
              <button type="button" id="pkgCheckExtUpdatesBtn" class="webos-btn">🔍 ${esc(t('pkg.check_updates_btn'))}</button>
              <button type="button" id="pkgBatchUpdateBtn" class="webos-btn webos-btn-primary" ${queue.length === 0 ? 'disabled' : ''}>⚡ ${esc(t('pkg.batch_update_btn'))}</button>
            </div>
          </div>
          ${queue.length === 0 ? `
            <div style="font-size:0.84rem;color:var(--text-muted,#94a3b8);padding:8px 0;">✅ ${esc(t('pkg.queue_empty'))}</div>
          ` : `
            <div style="display:flex;flex-direction:column;gap:8px;">
              ${queue.map(item => `
                <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 12px;border-radius:8px;background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.08);gap:10px;flex-wrap:wrap;">
                  <div>
                    <strong>${esc(item.name)}</strong>
                    <span style="font-size:0.78rem;color:var(--text-muted,#94a3b8);margin-left:8px;">v${esc(item.current_version)} → <strong style="color:#34d399;">v${esc(item.new_version)}</strong></span>
                  </div>
                  <div style="display:flex;gap:8px;align-items:center;">
                    ${item.notes_url ? `<a href="${esc(item.notes_url)}" target="_blank" rel="noopener noreferrer" style="font-size:0.78rem;color:#818cf8;">${esc(t('pkg.changelog_link'))}</a>` : ''}
                  </div>
                </div>
              `).join('')}
            </div>
          `}
        </div>

        <!-- 3. Signed Catalog Sources & Explorer -->
        <div class="settings-section-card" style="padding:16px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
            <h4 style="margin:0;">📚 ${esc(t('pkg.catalogs_title'))}</h4>
            <button type="button" id="pkgRefreshCatalogBtn" class="webos-btn">🔄 ${esc(t('pkg.refresh_catalog_btn'))}</button>
          </div>

          <form id="pkgAddSourceForm" style="display:grid;grid-template-columns:1fr 2fr 1.5fr auto;gap:8px;margin-bottom:12px;align-items:start;">
            <input type="text" id="pkgSrcName" class="webos-input" placeholder="${esc(t('pkg.source_name_ph'))}" required />
            <input type="url" id="pkgSrcUrl" class="webos-input" placeholder="${esc(t('pkg.source_url_ph'))}" required />
            <textarea id="pkgSrcKey" rows="1" class="webos-input" style="resize:vertical;min-height:36px;font-family:monospace;font-size:0.78rem;" placeholder="${esc(t('pkg.source_key_ph'))}"></textarea>
            <button type="submit" class="webos-btn webos-btn-primary">+ ${esc(t('pkg.add_source_btn'))}</button>
          </form>

          <div id="pkgSourcesList" style="display:flex;flex-direction:column;gap:6px;margin-bottom:12px;">
            ${sources.length === 0 ? `<div style="font-size:0.82rem;color:var(--text-muted,#94a3b8);">${esc(t('pkg.no_sources'))}</div>` : sources.map((s, i) => `
              <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 10px;border-radius:8px;background:rgba(255,255,255,0.03);font-size:0.82rem;gap:8px;flex-wrap:wrap;">
                <div>
                  <strong>${esc(s.name)}</strong>
                  <code style="margin-left:8px;font-size:0.76rem;opacity:0.8;">${esc(s.url)}</code>
                  ${s.public_key ? `<span style="margin-left:6px;padding:1px 6px;border-radius:6px;background:rgba(16,185,129,0.16);color:#34d399;font-size:0.72rem;">🔑 Ed25519</span>` : ''}
                </div>
                <button type="button" class="webos-btn pkg-remove-src-btn" data-src-index="${i}">🗑️</button>
              </div>
            `).join('')}
          </div>

          <div id="pkgCatalogResults" style="display:flex;flex-direction:column;gap:8px;"></div>
        </div>

        <!-- 4. Community Themes -->
        <div class="settings-section-card" style="padding:16px;">
          <h4 style="margin:0 0 10px 0;">🎨 ${esc(t('pkg.themes_title'))} (${themes.length})</h4>
          <form id="pkgThemeUploadForm" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:12px;">
            <input type="file" id="pkgThemeFileInput" accept=".zip" class="webos-input" style="flex:1;min-width:220px;" />
            <button type="submit" class="webos-btn webos-btn-primary">⬆️ ${esc(t('pkg.install_theme_btn'))}</button>
          </form>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;">
            ${themes.map(th => `
              <div style="padding:10px 12px;border-radius:8px;background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.08);display:flex;flex-direction:column;gap:6px;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
                  <strong>${esc(th.name)}</strong>
                  <span style="font-size:0.72rem;padding:2px 6px;border-radius:6px;background:${th.builtin ? 'rgba(148,163,184,0.18)' : 'rgba(99,102,241,0.2)'};">${esc(th.builtin ? t('pkg.theme_builtin') : t('pkg.theme_community'))}</span>
                </div>
                <div style="font-size:0.76rem;color:var(--text-muted,#94a3b8);">v${esc(th.version)} · ${esc(th.author)}</div>
                ${th.builtin ? '' : `<button type="button" class="webos-btn pkg-uninstall-theme-btn" data-theme-id="${esc(th.id)}" style="align-self:flex-start;font-size:0.75rem;">🗑️ ${esc(t('pkg.uninstall_btn'))}</button>`}
              </div>
            `).join('')}
          </div>
        </div>
      </div>
    `;

    const statusEl = container.querySelector('#pkgStatusBanner');
    const setStatus = (msg, isErr = false) => {
      if (!statusEl) return;
      statusEl.style.display = 'block';
      statusEl.style.background = isErr ? 'rgba(239,68,68,0.18)' : 'rgba(16,185,129,0.16)';
      statusEl.style.color = isErr ? '#fecaca' : '#a7f3d0';
      statusEl.textContent = msg;
    };

    const collectCurrentPolicy = (overrideSources) => ({
      release_channel: container.querySelector('#pkgChannelSelect')?.value || 'stable',
      require_sha256: Boolean(container.querySelector('#pkgRequireSha')?.checked),
      require_signature: Boolean(container.querySelector('#pkgRequireSig')?.checked),
      catalog_sources: overrideSources !== undefined ? overrideSources : sources
    });

    const savePolicyBtn = container.querySelector('#pkgSavePolicyBtn');
    if (savePolicyBtn) {
      savePolicyBtn.addEventListener('click', async () => {
        const res = await api.post('pkg_save_policy', { policy: collectCurrentPolicy() });
        if (res && res.success) {
          if (settingsApp && settingsApp.toast) settingsApp.toast.success(t('pkg.policy_saved'));
          setStatus('✅ ' + t('pkg.policy_saved'), false);
        } else {
          setStatus('❌ ' + ((res && res.error) || t('pkg.save_error')), true);
        }
      });
    }

    const addSrcForm = container.querySelector('#pkgAddSourceForm');
    if (addSrcForm) {
      addSrcForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const name = container.querySelector('#pkgSrcName')?.value.trim() || '';
        const url = container.querySelector('#pkgSrcUrl')?.value.trim() || '';
        const public_key = container.querySelector('#pkgSrcKey')?.value.trim() || '';
        if (!name || !url) return;
        const nextSources = sources.concat([{ id: name.toLowerCase().replace(/[^a-z0-9_-]+/g, '-'), name, url, enabled: true, public_key }]);
        const res = await api.post('pkg_save_policy', { policy: collectCurrentPolicy(nextSources) });
        if (res && res.success) {
          render(container, settingsApp);
        } else {
          setStatus('❌ ' + ((res && res.error) || t('pkg.save_error')), true);
        }
      });
    }

    container.querySelectorAll('.pkg-remove-src-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        const idx = parseInt(btn.dataset.srcIndex, 10);
        const nextSources = sources.filter((_, i) => i !== idx);
        const res = await api.post('pkg_save_policy', { policy: collectCurrentPolicy(nextSources) });
        if (res && res.success) render(container, settingsApp);
      });
    });

    const refreshCatalogBtn = container.querySelector('#pkgRefreshCatalogBtn');
    const catalogHost = container.querySelector('#pkgCatalogResults');
    const loadCatalog = async () => {
      if (!catalogHost) return;
      catalogHost.innerHTML = `<div style="font-size:0.82rem;color:var(--text-muted,#94a3b8);">⏳ ${esc(t('pkg.loading'))}</div>`;
      const res = await api.get('pkg_list_catalog', {});
      if (!res || !res.success) {
        catalogHost.innerHTML = `<div style="color:#ef4444;font-size:0.82rem;">❌ ${esc((res && res.error) || t('pkg.load_error'))}</div>`;
        return;
      }
      const list = Array.isArray(res.packages) ? res.packages : [];
      if (list.length === 0) {
        catalogHost.innerHTML = `<div style="font-size:0.82rem;color:var(--text-muted,#94a3b8);">${esc(t('pkg.catalog_empty'))}</div>`;
        return;
      }
      catalogHost.innerHTML = list.map((p, idx) => {
        const compat = p.prerequisites && p.prerequisites.compatible !== false;
        const unmet = (p.prerequisites && Array.isArray(p.prerequisites.unmet)) ? p.prerequisites.unmet.join(' · ') : '';
        return `
          <div style="padding:10px 12px;border-radius:8px;background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.08);display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
            <div style="flex:1;min-width:220px;">
              <div>
                <strong>${esc(p.name)}</strong>
                <span style="font-size:0.76rem;color:var(--text-muted,#94a3b8);margin-left:6px;">v${esc(p.version)} · ${esc(p.kind)}</span>
                ${p.has_sha256 ? `<span style="margin-left:6px;font-size:0.72rem;color:#34d399;">✓ SHA-256</span>` : ''}
                ${p.signature_status === 'verified' ? `<span style="margin-left:6px;font-size:0.72rem;color:#34d399;">✓ Ed25519</span>` : ''}
              </div>
              ${p.description ? `<div style="font-size:0.8rem;color:var(--text-muted,#94a3b8);margin-top:3px;">${esc(p.description)}</div>` : ''}
              ${p.changelog ? `<div style="font-size:0.76rem;color:#cbd5e1;margin-top:4px;">📝 ${esc(p.changelog)}</div>` : ''}
              ${!compat ? `<div style="font-size:0.76rem;color:#f87171;margin-top:4px;">⚠️ ${esc(unmet)}</div>` : ''}
            </div>
            <button type="button" class="webos-btn webos-btn-primary pkg-install-cat-btn" data-pkg-idx="${idx}" ${!compat ? 'disabled' : ''}>
              ${esc(p.update_available ? t('pkg.update_btn') : (p.installed ? t('pkg.reinstall_btn') : t('pkg.install_btn')))}
            </button>
          </div>
        `;
      }).join('');

      catalogHost.querySelectorAll('.pkg-install-cat-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const pkg = list[parseInt(btn.dataset.pkgIdx, 10)];
          if (!pkg) return;
          btn.disabled = true;
          setStatus('⏳ ' + t('pkg.installing'), false);
          const pkgRef = {
            source_id: String(pkg.source_id || ''),
            package_id: String(pkg.id || ''),
            version: String(pkg.version || '')
          };
          let r = await api.post('pkg_install_from_catalog', pkgRef);
          if (r && r.requires_strip_confirmation && r.strip_confirm_token) {
            const sample = (r.blocked_files || []).slice(0, 8).join(', ');
            const ok = window.confirm(t('ext_apps.strip_forbidden_confirm_msg', { count: r.blocked_count || 1, files: sample }));
            if (ok) {
              r = await api.post('pkg_install_from_catalog', { ...pkgRef, strip_confirm_token: r.strip_confirm_token });
            }
          }
          if (r && r.success) {
            if (settingsApp && settingsApp.toast) settingsApp.toast.success(t('pkg.installed_ok', { name: pkg.name }));
            render(container, settingsApp);
          } else {
            btn.disabled = false;
            setStatus('❌ ' + ((r && r.error) || t('pkg.install_error')), true);
          }
        });
      });
    };

    if (refreshCatalogBtn) {
      refreshCatalogBtn.addEventListener('click', loadCatalog);
    }

    const checkExtBtn = container.querySelector('#pkgCheckExtUpdatesBtn');
    if (checkExtBtn) {
      checkExtBtn.addEventListener('click', async () => {
        checkExtBtn.disabled = true;
        await api.post('check_external_app_updates', {});
        render(container, settingsApp);
      });
    }

    const batchBtn = container.querySelector('#pkgBatchUpdateBtn');
    if (batchBtn) {
      batchBtn.addEventListener('click', async () => {
        batchBtn.disabled = true;
        setStatus('⏳ ' + t('pkg.batch_running'), false);
        const res = await api.post('pkg_batch_update', {});
        if (res && res.success) {
          if (settingsApp && settingsApp.toast) settingsApp.toast.success(t('pkg.batch_done', { count: res.updated || 0 }));
          render(container, settingsApp);
        } else {
          setStatus('⚠️ ' + t('pkg.batch_partial', { updated: (res && res.updated) || 0, failed: (res && res.failed) || 0 }), true);
          batchBtn.disabled = false;
        }
      });
    }

    const themeForm = container.querySelector('#pkgThemeUploadForm');
    if (themeForm) {
      themeForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const inp = container.querySelector('#pkgThemeFileInput');
        const file = inp && inp.files && inp.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('archive', file, file.name);
        setStatus('⏳ ' + t('pkg.installing'), false);
        const res = await api.upload('pkg_install_theme_archive', fd);
        if (res && res.success) {
          if (settingsApp && settingsApp.toast) settingsApp.toast.success(t('pkg.theme_installed', { name: (res.theme && res.theme.name) || file.name }));
          render(container, settingsApp);
        } else {
          setStatus('❌ ' + ((res && res.error) || t('pkg.install_error')), true);
        }
      });
    }

    container.querySelectorAll('.pkg-uninstall-theme-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        const themeId = btn.dataset.themeId;
        if (!themeId) return;
        const ok = window.confirm(t('pkg.uninstall_theme_confirm', { id: themeId }));
        if (!ok) return;
        const res = await api.post('pkg_uninstall_theme', { theme_id: themeId });
        if (res && res.success) render(container, settingsApp);
        else setStatus('❌ ' + ((res && res.error) || t('pkg.install_error')), true);
      });
    });
  }

  window.AtelierPackagesPanel = { render };
})(window);
