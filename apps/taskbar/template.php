<?php
// Atelier WebOS - Taskbar Application Template
// Mounted into the DOM when the taskbar app is enabled.
?>
<footer id="webosTaskbar" class="webos-taskbar app-footer">
  <!-- Left: Compagnon AI Quick Prompt & Cookie Settings -->
  <div class="taskbar-left-zone">
    <div id="taskbarCopilotBar" class="taskbar-copilot-bar">
      <button type="button" id="taskbarCopilotToggleBtn" class="taskbar-copilot-btn" title="Compagnon (Ctrl+K)" data-i18n-title="copilot.toggle_title">
        <span class="taskbar-copilot-spark" aria-hidden="true">✨</span>
      </button>
      <input type="text" id="taskbarCopilotQuickInput" class="taskbar-copilot-quick-input" placeholder="Demander au Compagnon… (Ctrl+K)" autocomplete="off" spellcheck="false" />
    </div>
    <div id="taskbarWorkspaces" class="taskbar-workspaces" aria-label="Workspaces">
      <button type="button" class="taskbar-ws-pill active" data-ws="1" title="Bureau 1 (Ctrl+Alt+1)">1</button>
      <button type="button" class="taskbar-ws-pill" data-ws="2" title="Bureau 2 (Ctrl+Alt+2)">2</button>
      <button type="button" class="taskbar-ws-pill" data-ws="3" title="Bureau 3 (Ctrl+Alt+3)">3</button>
      <button type="button" class="taskbar-ws-pill taskbar-expose-btn" id="taskbarExposeBtn" title="Vue Exposé (Alt+`)" data-i18n-title="wm.expose_title">⊞</button>
    </div>
    <span class="taskbar-separator">•</span>
    <button type="button" id="openCookieSettingsBtn" class="taskbar-cookie-btn" title="Gérer vos préférences de confidentialité et cookies" data-i18n-title="cookie.footer_link" data-i18n="cookie.footer_link">
      🍪 Cookies
    </button>
    <div id="cookieConsentBanner" style="display:none;"></div>
  </div>

  <!-- Center: Running Applications & Pinned Apps -->
  <div class="taskbar-apps-container" id="taskbarAppsContainer"></div>

  <!-- Right: System Tray (E2EE Vault, Focus/Pomodoro, Telemetry, Clock, Show Desktop) -->
  <div class="taskbar-tray-container" id="taskbarTrayContainer">
    <button type="button" class="taskbar-tray-btn" id="taskbarE2eeBtn" style="display: none;" title="<?php echo htmlspecialchars(__t('crypto.vault_mgr_title'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="crypto.vault_mgr_title">
      <span id="taskbarE2eeIcon" class="taskbar-tray-icon">🔒</span>
      <span id="taskbarE2eePill" class="taskbar-tray-pill">E2EE</span>
    </button>

    <button type="button" class="taskbar-tray-btn" id="taskbarFocusBtn" title="<?php echo htmlspecialchars(__t('focus.title'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="focus.title">
      <span class="taskbar-tray-icon">🍅</span>
      <span id="taskbarFocusPill" class="taskbar-tray-pill" style="display: none;"></span>
    </button>

    <button type="button" class="taskbar-tray-btn" id="taskbarSysmonBtn" title="Moniteur Système (Télémétrie)">
      <span class="taskbar-tray-icon">📊</span>
      <span id="taskbarFpsPill" class="taskbar-tray-pill">60 FPS</span>
    </button>

    <button type="button" class="taskbar-clock-btn" id="taskbarCalendarBtn" title="Calendrier &amp; Horloge">
      <span id="taskbarClockTime" class="taskbar-clock-time">--:--</span>
      <span id="taskbarClockDate" class="taskbar-clock-date">--/--</span>
    </button>

    <button type="button" class="taskbar-show-desktop" id="taskbarShowDesktopBtn" title="Afficher le Bureau"></button>
  </div>
</footer>

<!-- Floating Hover Preview Card (Window Peeking) -->
<div id="taskbarPreviewCard" class="taskbar-preview-card" style="display: none;"></div>

<!-- Mini Calendar Popover -->
<div id="taskbarCalendarPopover" class="taskbar-calendar-popover" style="display: none;"></div>

<!-- Focus / Pomodoro & Ambient Soundscapes Popover (Phase H Lot 4) -->
<div id="taskbarFocusPopover" class="taskbar-focus-popover" role="dialog" aria-label="Focus" style="display: none;"></div>

<!-- Bottom-Left Attached Compagnon AI Popover (Phase E Lot 2) -->
<aside id="taskbarCopilotPopup" class="taskbar-copilot-popup" role="dialog" aria-label="Compagnon" style="display: none;"></aside>
