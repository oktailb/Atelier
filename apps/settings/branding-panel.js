/**
 * Atelier by GallusTech - White-Label & Instance Branding Control Panel (Phase D)
 * Admin-only tab for customizing instance identity, logo, favicon, color palette,
 * custom domain, login experience, and legal notices.
 */
(function (window, document) {
  'use strict';

  function esc(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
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

  function applyLiveBrandingToDom(branding) {
    if (!branding || typeof branding !== 'object') return;
    window.ATELIER_BRANDING = branding;

    const root = document.documentElement;
    if (branding.enabled && branding.accent_color) {
      root.style.setProperty('--accent-primary', branding.accent_color);
      root.style.setProperty('--accent', branding.accent_color);
    } else {
      root.style.removeProperty('--accent-primary');
      root.style.removeProperty('--accent');
    }

    const titleEl = document.querySelector('.brand-title');
    if (titleEl && branding.brand_name) {
      titleEl.textContent = branding.brand_name;
    }
    const subEl = document.querySelector('.brand-subtitle');
    if (subEl) {
      subEl.textContent = branding.brand_subtitle || '';
      subEl.style.display = branding.brand_subtitle ? '' : 'none';
    }
    document.title = branding.brand_name + (branding.brand_subtitle ? (' ' + branding.brand_subtitle) : '');

    const favEl = document.getElementById('atelierFaviconLink');
    if (favEl && branding.favicon_url) {
      favEl.setAttribute('href', branding.favicon_url);
    }

    const logoEl = document.getElementById('atelierBrandLogo');
    if (logoEl && logoEl.parentNode) {
      if (branding.logo_url) {
        const img = document.createElement('img');
        img.id = 'atelierBrandLogo';
        img.className = 'brand-logo brand-logo-img';
        img.alt = '';
        img.src = branding.logo_url;
        img.style.cssText = 'width:24px;height:24px;border-radius:7px;object-fit:contain;flex-shrink:0;';
        logoEl.replaceWith(img);
      } else {
        const span = document.createElement('span');
        span.id = 'atelierBrandLogo';
        span.className = 'brand-logo';
        span.setAttribute('aria-hidden', 'true');
        const initial = String(branding.brand_name || 'A').trim().charAt(0).toUpperCase() || 'A';
        const c1 = branding.accent_color || '#4f46e5';
        const c2 = branding.accent_secondary || '#2563eb';
        span.style.cssText = `display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:7px;background:linear-gradient(135deg,${c1},${c2});color:#fff;font-weight:800;font-size:0.85rem;letter-spacing:-0.02em;flex-shrink:0;`;
        span.textContent = initial;
        logoEl.replaceWith(span);
      }
    }
  }

  function readFileAsBase64(file) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(String(reader.result || ''));
      reader.onerror = () => reject(new Error('File read error'));
      reader.readAsDataURL(file);
    });
  }

  async function render(container, settingsApp) {
    if (!container || !settingsApp || !settingsApp.api) return;

    if (!settingsApp.isAdmin) {
      container.innerHTML = window.sys.ui.card({
        title: 'branding.section_title',
        icon: '🏷️',
        content: `<div style="font-size:0.85rem;color:var(--text-muted);">${esc(t(settingsApp, 'branding.admin_required'))}</div>`
      });
      return;
    }

    container.innerHTML = `<div style="padding:18px;font-size:0.85rem;color:var(--text-muted);">⏳ ${esc(t(settingsApp, 'branding.loading'))}</div>`;

    const res = await settingsApp.api.get('get_branding');
    const pub = (res && res.branding) || {};
    const cfg = (res && res.raw) || pub;

    const inputStyle = 'padding:7px 10px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.83rem;width:100%;box-sizing:border-box;';
    const labelStyle = 'display:block;font-size:0.76rem;font-weight:600;color:var(--text-main);margin-bottom:4px;';
    const hintStyle = 'font-size:0.72rem;color:var(--text-muted);margin-top:3px;line-height:1.35;';

    const brandInitial = String(cfg.brand_name || 'A').trim().charAt(0).toUpperCase() || 'A';
    const previewAccent1 = cfg.accent_color || '#4f46e5';
    const previewAccent2 = cfg.accent_secondary || '#2563eb';

    const identityCard = window.sys.ui.card({
      title: 'branding.identity_card_title',
      icon: '🏷️',
      content: `
        <p style="font-size:0.8rem;color:var(--text-muted);margin:0 0 12px;line-height:1.45;">
          ${esc(t(settingsApp, 'branding.desc'))}
        </p>

        <div id="wlLivePreview" style="padding:12px 14px;border-radius:10px;border:1px solid var(--border-color);background:var(--header-bg);display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap;">
          <div style="display:flex;align-items:center;gap:10px;">
            ${pub.logo_url
              ? `<img id="wlPreviewLogoImg" src="${esc(pub.logo_url)}" alt="" style="width:30px;height:30px;border-radius:8px;object-fit:contain;" />`
              : `<span id="wlPreviewLogoMonogram" style="display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:8px;background:linear-gradient(135deg,${esc(previewAccent1)},${esc(previewAccent2)});color:#fff;font-weight:800;font-size:0.95rem;">${esc(brandInitial)}</span>`}
            <div>
              <div style="display:flex;align-items:baseline;gap:6px;">
                <strong id="wlPreviewName" style="font-size:0.95rem;color:var(--text-main);">${esc(cfg.brand_name || 'Atelier')}</strong>
                <span id="wlPreviewSub" style="font-size:0.74rem;color:var(--text-muted);">${cfg.hide_powered_by ? '' : esc(cfg.brand_subtitle || '')}</span>
              </div>
              <div id="wlPreviewTagline" style="font-size:0.72rem;color:var(--text-muted);">${esc(cfg.tagline || '')}</div>
            </div>
          </div>
          <span id="wlPreviewBadge" style="padding:4px 10px;border-radius:99px;font-size:0.74rem;font-weight:700;color:#fff;background:linear-gradient(135deg,${esc(previewAccent1)},${esc(previewAccent2)});">
            ${esc(t(settingsApp, 'branding.preview_badge'))}
          </span>
        </div>

        <form id="wlBrandingForm" style="display:flex;flex-direction:column;gap:14px;">
          <div style="display:flex;gap:18px;flex-wrap:wrap;padding:10px 12px;border-radius:9px;border:1px solid var(--border-color);background:var(--bg-card);">
            <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.82rem;font-weight:600;color:var(--text-main);cursor:pointer;">
              <input type="checkbox" id="wlEnabled" ${cfg.enabled ? 'checked' : ''} />
              <span>${esc(t(settingsApp, 'branding.enable_label'))}</span>
            </label>
            <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.82rem;color:var(--text-main);cursor:pointer;">
              <input type="checkbox" id="wlHidePoweredBy" ${cfg.hide_powered_by ? 'checked' : ''} />
              <span>${esc(t(settingsApp, 'branding.hide_powered_label'))}</span>
            </label>
          </div>

          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px;">
            <div>
              <label for="wlBrandName" style="${labelStyle}">${esc(t(settingsApp, 'branding.brand_name_label'))}</label>
              <input type="text" id="wlBrandName" maxlength="64" value="${esc(cfg.brand_name || 'Atelier')}" placeholder="Studio Lumière" style="${inputStyle}" />
            </div>
            <div>
              <label for="wlBrandSubtitle" style="${labelStyle}">${esc(t(settingsApp, 'branding.brand_subtitle_label'))}</label>
              <input type="text" id="wlBrandSubtitle" maxlength="64" value="${esc(cfg.brand_subtitle || '')}" placeholder="Client Portal" style="${inputStyle}" />
            </div>
            <div>
              <label for="wlCustomDomain" style="${labelStyle}">${esc(t(settingsApp, 'branding.custom_domain_label'))}</label>
              <input type="text" id="wlCustomDomain" maxlength="253" value="${esc(cfg.custom_domain || '')}" placeholder="cloud.monstudio.fr" style="${inputStyle}" />
              <div style="${hintStyle}">${esc(t(settingsApp, 'branding.custom_domain_hint'))}</div>
            </div>
            <div>
              <label for="wlDefaultTheme" style="${labelStyle}">${esc(t(settingsApp, 'branding.default_theme_label'))}</label>
              <select id="wlDefaultTheme" style="${inputStyle}">
                <option value="" ${!cfg.default_theme ? 'selected' : ''}>${esc(t(settingsApp, 'branding.theme_system_default'))}</option>
                <option value="light-minimal" ${cfg.default_theme === 'light-minimal' ? 'selected' : ''}>Light Minimal</option>
                <option value="polaroid-classic" ${cfg.default_theme === 'polaroid-classic' ? 'selected' : ''}>Polaroid Classic</option>
                <option value="dark-glass" ${cfg.default_theme === 'dark-glass' ? 'selected' : ''}>Dark Glass</option>
                <option value="cyberpunk" ${cfg.default_theme === 'cyberpunk' ? 'selected' : ''}>Cyberpunk</option>
              </select>
            </div>
          </div>

          <div>
            <label for="wlTagline" style="${labelStyle}">${esc(t(settingsApp, 'branding.tagline_label'))}</label>
            <input type="text" id="wlTagline" maxlength="180" value="${esc(cfg.tagline || '')}" style="${inputStyle}" />
          </div>

          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;">
            <div>
              <label for="wlAccentColor" style="${labelStyle}">${esc(t(settingsApp, 'branding.accent_primary_label'))}</label>
              <div style="display:flex;gap:8px;align-items:center;">
                <input type="color" id="wlAccentPicker" value="${esc(previewAccent1)}" style="width:42px;height:34px;border:1px solid var(--border-color);border-radius:7px;background:var(--bg-card);cursor:pointer;" />
                <input type="text" id="wlAccentColor" value="${esc(previewAccent1)}" maxlength="7" style="${inputStyle}font-family:monospace;" />
              </div>
            </div>
            <div>
              <label for="wlAccentSecondary" style="${labelStyle}">${esc(t(settingsApp, 'branding.accent_secondary_label'))}</label>
              <div style="display:flex;gap:8px;align-items:center;">
                <input type="color" id="wlAccentSecondaryPicker" value="${esc(previewAccent2)}" style="width:42px;height:34px;border:1px solid var(--border-color);border-radius:7px;background:var(--bg-card);cursor:pointer;" />
                <input type="text" id="wlAccentSecondary" value="${esc(previewAccent2)}" maxlength="7" style="${inputStyle}font-family:monospace;" />
              </div>
            </div>
          </div>

          <div style="padding-top:10px;border-top:1px solid var(--border-color);display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
            <div>
              <label for="wlLoginTitle" style="${labelStyle}">${esc(t(settingsApp, 'branding.login_title_label'))}</label>
              <input type="text" id="wlLoginTitle" maxlength="100" value="${esc(cfg.login_title || '')}" placeholder="${esc(t(settingsApp, 'branding.login_title_placeholder'))}" style="${inputStyle}" />
            </div>
            <div>
              <label for="wlLoginMessage" style="${labelStyle}">${esc(t(settingsApp, 'branding.login_message_label'))}</label>
              <input type="text" id="wlLoginMessage" maxlength="500" value="${esc(cfg.login_message || '')}" placeholder="${esc(t(settingsApp, 'branding.login_message_placeholder'))}" style="${inputStyle}" />
            </div>
          </div>

          <div style="padding-top:10px;border-top:1px solid var(--border-color);">
            <div style="font-size:0.78rem;font-weight:700;color:var(--text-main);margin-bottom:8px;">⚖️ ${esc(t(settingsApp, 'branding.legal_section_title'))}</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
              <div>
                <label for="wlLegalCompany" style="${labelStyle}">${esc(t(settingsApp, 'branding.legal_company_label'))}</label>
                <input type="text" id="wlLegalCompany" maxlength="120" value="${esc(cfg.legal_company || '')}" placeholder="Studio Lumière SAS" style="${inputStyle}" />
              </div>
              <div>
                <label for="wlLegalEmail" style="${labelStyle}">${esc(t(settingsApp, 'branding.legal_email_label'))}</label>
                <input type="email" id="wlLegalEmail" value="${esc(cfg.legal_email || '')}" placeholder="contact@monstudio.fr" style="${inputStyle}" />
              </div>
              <div>
                <label for="wlLegalUrl" style="${labelStyle}">${esc(t(settingsApp, 'branding.legal_url_label'))}</label>
                <input type="url" id="wlLegalUrl" value="${esc(cfg.legal_url || '')}" placeholder="https://monstudio.fr/mentions-legales" style="${inputStyle}" />
              </div>
              <div>
                <label for="wlPrivacyUrl" style="${labelStyle}">${esc(t(settingsApp, 'branding.privacy_url_label'))}</label>
                <input type="url" id="wlPrivacyUrl" value="${esc(cfg.privacy_url || '')}" placeholder="https://monstudio.fr/confidentialite" style="${inputStyle}" />
              </div>
              <div>
                <label for="wlTermsUrl" style="${labelStyle}">${esc(t(settingsApp, 'branding.terms_url_label'))}</label>
                <input type="url" id="wlTermsUrl" value="${esc(cfg.terms_url || '')}" placeholder="https://monstudio.fr/cgu" style="${inputStyle}" />
              </div>
            </div>
            <div style="margin-top:10px;">
              <label for="wlLegalNotice" style="${labelStyle}">${esc(t(settingsApp, 'branding.legal_notice_label'))}</label>
              <textarea id="wlLegalNotice" rows="3" maxlength="4000" placeholder="${esc(t(settingsApp, 'branding.legal_notice_placeholder'))}" style="${inputStyle}resize:vertical;">${esc(cfg.legal_notice || '')}</textarea>
            </div>
          </div>

          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding-top:6px;">
            <button type="button" id="wlResetBtn" class="sysmon-action-btn" style="padding:7px 14px;border:1px solid rgba(239,68,68,0.45);background:rgba(239,68,68,0.12);color:#ef4444;font-weight:600;font-size:0.8rem;">
              ♻️ ${esc(t(settingsApp, 'branding.reset_btn'))}
            </button>
            <button type="submit" id="wlSaveBtn" class="sysmon-action-btn" style="padding:8px 18px;background:var(--accent-primary);color:#fff;font-weight:700;font-size:0.83rem;">
              💾 ${esc(t(settingsApp, 'branding.save_btn'))}
            </button>
          </div>
        </form>
      `
    });

    const assetsCard = window.sys.ui.card({
      title: 'branding.assets_card_title',
      icon: '🖼️',
      content: `
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;">
          <div style="padding:12px;border-radius:10px;border:1px solid var(--border-color);background:var(--bg-card);display:flex;flex-direction:column;gap:8px;">
            <div style="font-weight:600;font-size:0.84rem;color:var(--text-main);">${esc(t(settingsApp, 'branding.logo_title'))}</div>
            <div style="${hintStyle}">${esc(t(settingsApp, 'branding.logo_hint'))}</div>
            ${pub.logo_url ? `<img src="${esc(pub.logo_url)}" alt="Logo" style="max-height:48px;max-width:180px;object-fit:contain;border-radius:6px;padding:4px;border:1px solid var(--border-color);background:var(--bg-main);" />` : ''}
            <input type="file" id="wlLogoFileInput" accept=".png,.jpg,.jpeg,.webp,.gif,.svg" style="font-size:0.78rem;color:var(--text-main);" />
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <button type="button" id="wlLogoUploadBtn" class="sysmon-action-btn" style="padding:6px 12px;background:var(--accent-primary);color:#fff;font-size:0.78rem;font-weight:600;">⬆️ ${esc(t(settingsApp, 'branding.upload_btn'))}</button>
              ${pub.has_logo ? `<button type="button" id="wlLogoDeleteBtn" class="sysmon-action-btn" style="padding:6px 12px;border:1px solid rgba(239,68,68,0.45);background:rgba(239,68,68,0.12);color:#ef4444;font-size:0.78rem;">🗑️ ${esc(t(settingsApp, 'branding.remove_btn'))}</button>` : ''}
            </div>
          </div>

          <div style="padding:12px;border-radius:10px;border:1px solid var(--border-color);background:var(--bg-card);display:flex;flex-direction:column;gap:8px;">
            <div style="font-weight:600;font-size:0.84rem;color:var(--text-main);">${esc(t(settingsApp, 'branding.favicon_title'))}</div>
            <div style="${hintStyle}">${esc(t(settingsApp, 'branding.favicon_hint'))}</div>
            ${pub.favicon_url ? `<img src="${esc(pub.favicon_url)}" alt="Favicon" style="width:32px;height:32px;object-fit:contain;border-radius:6px;padding:4px;border:1px solid var(--border-color);background:var(--bg-main);" />` : ''}
            <input type="file" id="wlFaviconFileInput" accept=".png,.ico,.svg,.webp" style="font-size:0.78rem;color:var(--text-main);" />
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <button type="button" id="wlFaviconUploadBtn" class="sysmon-action-btn" style="padding:6px 12px;background:var(--accent-primary);color:#fff;font-size:0.78rem;font-weight:600;">⬆️ ${esc(t(settingsApp, 'branding.upload_btn'))}</button>
              ${pub.has_favicon ? `<button type="button" id="wlFaviconDeleteBtn" class="sysmon-action-btn" style="padding:6px 12px;border:1px solid rgba(239,68,68,0.45);background:rgba(239,68,68,0.12);color:#ef4444;font-size:0.78rem;">🗑️ ${esc(t(settingsApp, 'branding.remove_btn'))}</button>` : ''}
            </div>
          </div>
        </div>
      `
    });

    container.innerHTML = `${identityCard}${assetsCard}`;

    // Sync color pickers <-> hex inputs & live preview
    const syncPreview = () => {
      const n = container.querySelector('#wlBrandName')?.value.trim() || 'Atelier';
      const hideSub = Boolean(container.querySelector('#wlHidePoweredBy')?.checked);
      const sub = hideSub ? '' : (container.querySelector('#wlBrandSubtitle')?.value.trim() || '');
      const tag = container.querySelector('#wlTagline')?.value.trim() || '';
      const c1 = container.querySelector('#wlAccentColor')?.value.trim() || '#4f46e5';
      const c2 = container.querySelector('#wlAccentSecondary')?.value.trim() || '#2563eb';
      const pName = container.querySelector('#wlPreviewName');
      const pSub = container.querySelector('#wlPreviewSub');
      const pTag = container.querySelector('#wlPreviewTagline');
      const pBadge = container.querySelector('#wlPreviewBadge');
      const pMono = container.querySelector('#wlPreviewLogoMonogram');
      if (pName) pName.textContent = n;
      if (pSub) pSub.textContent = sub;
      if (pTag) pTag.textContent = tag;
      if (/^#[0-9a-fA-F]{6}$/.test(c1) && /^#[0-9a-fA-F]{6}$/.test(c2)) {
        const grad = `linear-gradient(135deg,${c1},${c2})`;
        if (pBadge) pBadge.style.background = grad;
        if (pMono) {
          pMono.style.background = grad;
          pMono.textContent = n.charAt(0).toUpperCase() || 'A';
        }
      }
    };

    const picker1 = container.querySelector('#wlAccentPicker');
    const hex1 = container.querySelector('#wlAccentColor');
    const picker2 = container.querySelector('#wlAccentSecondaryPicker');
    const hex2 = container.querySelector('#wlAccentSecondary');
    picker1?.addEventListener('input', () => { if (hex1) hex1.value = picker1.value; syncPreview(); });
    hex1?.addEventListener('input', () => { if (picker1 && /^#[0-9a-fA-F]{6}$/.test(hex1.value)) picker1.value = hex1.value; syncPreview(); });
    picker2?.addEventListener('input', () => { if (hex2) hex2.value = picker2.value; syncPreview(); });
    hex2?.addEventListener('input', () => { if (picker2 && /^#[0-9a-fA-F]{6}$/.test(hex2.value)) picker2.value = hex2.value; syncPreview(); });
    ['#wlBrandName', '#wlBrandSubtitle', '#wlTagline', '#wlHidePoweredBy'].forEach((sel) => {
      container.querySelector(sel)?.addEventListener('input', syncPreview);
      container.querySelector(sel)?.addEventListener('change', syncPreview);
    });

    container.querySelector('#wlBrandingForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = container.querySelector('#wlSaveBtn');
      if (btn) btn.disabled = true;
      const payload = {
        enabled: Boolean(container.querySelector('#wlEnabled')?.checked),
        hide_powered_by: Boolean(container.querySelector('#wlHidePoweredBy')?.checked),
        brand_name: container.querySelector('#wlBrandName')?.value.trim() || 'Atelier',
        brand_subtitle: container.querySelector('#wlBrandSubtitle')?.value.trim() || '',
        tagline: container.querySelector('#wlTagline')?.value.trim() || '',
        custom_domain: container.querySelector('#wlCustomDomain')?.value.trim() || '',
        default_theme: container.querySelector('#wlDefaultTheme')?.value || '',
        accent_color: container.querySelector('#wlAccentColor')?.value.trim() || '#4f46e5',
        accent_secondary: container.querySelector('#wlAccentSecondary')?.value.trim() || '#2563eb',
        login_title: container.querySelector('#wlLoginTitle')?.value.trim() || '',
        login_message: container.querySelector('#wlLoginMessage')?.value.trim() || '',
        legal_company: container.querySelector('#wlLegalCompany')?.value.trim() || '',
        legal_email: container.querySelector('#wlLegalEmail')?.value.trim() || '',
        legal_url: container.querySelector('#wlLegalUrl')?.value.trim() || '',
        privacy_url: container.querySelector('#wlPrivacyUrl')?.value.trim() || '',
        terms_url: container.querySelector('#wlTermsUrl')?.value.trim() || '',
        legal_notice: container.querySelector('#wlLegalNotice')?.value.trim() || ''
      };
      const saveRes = await settingsApp.api.post('save_branding', payload);
      if (btn) btn.disabled = false;
      if (saveRes && saveRes.success) {
        applyLiveBrandingToDom(saveRes.branding);
        settingsApp.toast.success(t(settingsApp, 'branding.saved_toast'));
        render(container, settingsApp);
      } else {
        settingsApp.toast.error((saveRes && saveRes.error) || t(settingsApp, 'users.action_error'));
      }
    });

    container.querySelector('#wlResetBtn')?.addEventListener('click', async () => {
      const r = await settingsApp.api.post('reset_branding', {});
      if (r && r.success) {
        applyLiveBrandingToDom(r.branding);
        settingsApp.toast.info(t(settingsApp, 'branding.reset_toast'));
        render(container, settingsApp);
      } else {
        settingsApp.toast.error((r && r.error) || t(settingsApp, 'users.action_error'));
      }
    });

    const bindAssetUpload = (kind, inputId, btnId, delId) => {
      container.querySelector(btnId)?.addEventListener('click', async () => {
        const inp = container.querySelector(inputId);
        const file = inp && inp.files && inp.files[0];
        if (!file) {
          settingsApp.toast.error(t(settingsApp, 'branding.select_file_first'));
          return;
        }
        try {
          const b64 = await readFileAsBase64(file);
          const upRes = await settingsApp.api.post('upload_branding_asset', {
            kind,
            filename: file.name,
            data_base64: b64
          });
          if (upRes && upRes.success) {
            applyLiveBrandingToDom(upRes.branding);
            settingsApp.toast.success(t(settingsApp, 'branding.asset_uploaded_toast'));
            render(container, settingsApp);
          } else {
            settingsApp.toast.error((upRes && upRes.error) || t(settingsApp, 'users.action_error'));
          }
        } catch (_) {
          settingsApp.toast.error(t(settingsApp, 'users.action_error'));
        }
      });

      container.querySelector(delId)?.addEventListener('click', async () => {
        const delRes = await settingsApp.api.post('delete_branding_asset', { kind });
        if (delRes && delRes.success) {
          applyLiveBrandingToDom(delRes.branding);
          settingsApp.toast.info(t(settingsApp, 'branding.asset_removed_toast'));
          render(container, settingsApp);
        } else {
          settingsApp.toast.error((delRes && delRes.error) || t(settingsApp, 'users.action_error'));
        }
      });
    };

    bindAssetUpload('logo', '#wlLogoFileInput', '#wlLogoUploadBtn', '#wlLogoDeleteBtn');
    bindAssetUpload('favicon', '#wlFaviconFileInput', '#wlFaviconUploadBtn', '#wlFaviconDeleteBtn');
  }

  window.AtelierBrandingPanel = {
    render,
    applyLiveBrandingToDom
  };
})(window, document);
