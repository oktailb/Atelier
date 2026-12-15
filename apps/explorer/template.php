<?php
/**
 * Atelier by GallusTech - Explorer App UI Template & Modals
 * Injected automatically by the Kernel into the workspace.
 */
?>
<template id="explorerAppTemplate">
  <!-- Explorer Application Workspace (Mounted inside WebOS Window) -->
  <div class="webos-explorer-container">
    <!-- Native Tabs Bar (Ctrl+T / Ctrl+W, DnD targets) -->
    <div class="explorer-tabs-bar" role="tablist">
      <div class="explorer-tabs-list"></div>
      <button type="button" class="explorer-tab-new-btn" data-i18n-title="explorer.tab_new" title="<?php echo htmlspecialchars(__t('explorer.tab_new'), ENT_QUOTES, 'UTF-8'); ?>">＋</button>
    </div>

    <!-- Modern Navigation & Editable Address Bar -->
    <div class="explorer-nav-bar">
      <div class="explorer-nav-controls">
        <button type="button" class="explorer-nav-btn explorer-sidebar-toggle-btn active" data-i18n-title="explorer.sidebar_toggle" title="<?php echo htmlspecialchars(__t('explorer.sidebar_toggle'), ENT_QUOTES, 'UTF-8'); ?>">☰</button>
        <button type="button" class="explorer-nav-btn explorer-nav-back-btn" disabled data-i18n-title="explorer.nav_back" title="<?php echo htmlspecialchars(__t('explorer.nav_back'), ENT_QUOTES, 'UTF-8'); ?>">←</button>
        <button type="button" class="explorer-nav-btn explorer-nav-forward-btn" disabled data-i18n-title="explorer.nav_forward" title="<?php echo htmlspecialchars(__t('explorer.nav_forward'), ENT_QUOTES, 'UTF-8'); ?>">→</button>
        <button type="button" class="explorer-nav-btn explorer-nav-up-btn" disabled data-i18n-title="explorer.nav_up" title="<?php echo htmlspecialchars(__t('explorer.nav_up'), ENT_QUOTES, 'UTF-8'); ?>">↑</button>
        <button type="button" class="explorer-nav-btn explorer-nav-refresh-btn" data-i18n-title="explorer.nav_refresh" title="<?php echo htmlspecialchars(__t('explorer.nav_refresh'), ENT_QUOTES, 'UTF-8'); ?>">↻</button>
      </div>

      <!-- Breadcrumbs + Editable Address Bar (Ctrl+L) -->
      <div class="breadcrumbs-container explorer-address-bar">
        <nav class="breadcrumbs" aria-label="Breadcrumb Navigation">
          <span class="crumb-item crumb-active crumb-root-item" data-i18n-title="nav.root" title="<?php echo htmlspecialchars(__t('nav.root'), ENT_QUOTES, 'UTF-8'); ?>"><span class="crumb-root-icon" aria-hidden="true">💾</span> <span class="crumb-root-name" data-i18n="nav.root"><?php echo htmlspecialchars(__t('nav.root'), ENT_QUOTES, 'UTF-8'); ?></span></span>
        </nav>
        <input type="text" class="explorer-address-input" style="display: none;" data-i18n-placeholder="explorer.nav_address_placeholder" placeholder="<?php echo htmlspecialchars(__t('explorer.nav_address_placeholder'), ENT_QUOTES, 'UTF-8'); ?>" />
        <button type="button" class="explorer-address-edit-btn" data-i18n-title="explorer.nav_edit_path" title="<?php echo htmlspecialchars(__t('explorer.nav_edit_path'), ENT_QUOTES, 'UTF-8'); ?>">✎</button>
      </div>

      <div class="explorer-nav-actions">
        <!-- "+ New" Quick Action Menu -->
        <div class="explorer-new-dropdown">
          <button type="button" class="explorer-nav-btn explorer-nav-new-btn" style="display: none;">
            <span>＋</span> <span data-i18n="explorer.nav_new_btn"><?php echo htmlspecialchars(__t('explorer.nav_new_btn'), ENT_QUOTES, 'UTF-8'); ?></span>
          </button>
          <div class="explorer-new-menu" style="display: none;">
            <button type="button" class="explorer-new-menu-item explorer-new-folder-item">
              <span>📁</span> <span data-i18n="explorer.nav_new_folder"><?php echo htmlspecialchars(__t('explorer.nav_new_folder'), ENT_QUOTES, 'UTF-8'); ?></span>
            </button>
            <button type="button" class="explorer-new-menu-item explorer-new-file-item">
              <span>📄</span> <span data-i18n="explorer.nav_new_file"><?php echo htmlspecialchars(__t('explorer.nav_new_file'), ENT_QUOTES, 'UTF-8'); ?></span>
            </button>
            <button type="button" class="explorer-new-menu-item explorer-new-template-item">
              <span>✨</span> <span data-i18n="explorer.nav_new_from_template"><?php echo htmlspecialchars(__t('explorer.nav_new_from_template'), ENT_QUOTES, 'UTF-8'); ?></span>
            </button>
            <button type="button" class="explorer-new-menu-item explorer-new-upload-item">
              <span>📤</span> <span data-i18n="explorer.nav_upload"><?php echo htmlspecialchars(__t('explorer.nav_upload'), ENT_QUOTES, 'UTF-8'); ?></span>
            </button>
          </div>
          <input type="file" class="explorer-nav-upload-input" multiple style="display: none;" />
        </div>

        <!-- Dual Pane / Commander Toggle (F3) -->
        <button type="button" class="explorer-nav-btn explorer-split-toggle-btn" data-i18n-title="explorer.split_toggle" title="<?php echo htmlspecialchars(__t('explorer.split_toggle'), ENT_QUOTES, 'UTF-8'); ?>">◫</button>
      </div>
    </div>

    <!-- Mounted Volumes & Shared Drives Strip (shown automatically when Sidebar is hidden, e.g. Multimedia/Polaroid mode) -->
    <div class="explorer-volumes-bar" style="display: none; padding: 6px 12px; border-bottom: 1px solid var(--border-color, rgba(255,255,255,0.08)); background: var(--header-bg, rgba(0,0,0,0.06));"></div>

    <!-- Multimodal Autorun / VLog Presentation Banner -->
    <div class="explorer-autorun-banner" style="display: none;">
      <div class="autorun-banner-glow"></div>
      <div class="autorun-banner-content">
        <div class="autorun-badge">
          <span class="autorun-badge-dot"></span>
          <span class="autorun-badge-text" data-i18n="autorun.badge">VLog / Présentation</span>
        </div>
        <div class="autorun-info">
          <h3 class="autorun-title"></h3>
          <p class="autorun-description"></p>
        </div>
        <div class="autorun-actions">
          <button type="button" class="autorun-play-btn" data-i18n-title="autorun.play">
            <span class="autorun-play-icon">▶️</span>
            <span class="autorun-play-label" data-i18n="autorun.launch">Lancer la présentation</span>
          </button>
          <button type="button" class="autorun-edit-btn" style="display: none;" data-i18n-title="autorun.edit">
            ⚙️ <span data-i18n="autorun.settings">Autorun</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Filter Pills & Quick Toolbar Bar -->
    <div class="filter-bar">
      <!-- Quick Live Filter Search -->
      <div class="explorer-quick-search-wrapper">
        <span class="explorer-quick-search-icon" aria-hidden="true">🔍</span>
        <input type="search" class="explorer-quick-search-input" placeholder="Filtrer..." data-i18n-placeholder="explorer.quick_search_ph">
        <button type="button" class="explorer-quick-search-clear" style="display: none;" title="Effacer" data-i18n-title="nav.search_clear">✕</button>
        <button type="button" class="explorer-adv-search-open-btn" title="<?php echo htmlspecialchars(__t('explorer.adv_search_btn_title'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="explorer.adv_search_btn_title">⚙</button>
      </div>

      <div class="filter-pills">
        <button class="pill-btn active" data-category="all" data-i18n="view.filter_all"><?php echo htmlspecialchars(__t('view.filter_all'), ENT_QUOTES, 'UTF-8'); ?></button>
        <button class="pill-btn" data-category="image" data-i18n="view.filter_images"><?php echo htmlspecialchars(__t('view.filter_images'), ENT_QUOTES, 'UTF-8'); ?></button>
        <button class="pill-btn" data-category="video" data-i18n="view.filter_videos"><?php echo htmlspecialchars(__t('view.filter_videos'), ENT_QUOTES, 'UTF-8'); ?></button>
        <button class="pill-btn" data-category="audio" data-i18n="view.filter_audio"><?php echo htmlspecialchars(__t('view.filter_audio'), ENT_QUOTES, 'UTF-8'); ?></button>
        <button class="pill-btn" data-category="doc" data-i18n="view.filter_docs"><?php echo htmlspecialchars(__t('view.filter_docs'), ENT_QUOTES, 'UTF-8'); ?></button>
        <button class="pill-btn" data-category="archive" data-i18n="view.filter_archives"><?php echo htmlspecialchars(__t('view.filter_archives'), ENT_QUOTES, 'UTF-8'); ?></button>
      </div>

      <!-- Quick View Switcher Buttons (Pro List | Thumbnails Grid/Mosaic | Multimedia Polaroid) -->
      <div class="explorer-view-switcher">
        <button type="button" class="view-mode-btn" data-view="list" title="<?php echo htmlspecialchars(__t('view.list'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="view.list">☰</button>
        <button type="button" class="view-mode-btn" data-view="grid" title="<?php echo htmlspecialchars(__t('view.grid'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="view.grid">▦</button>
        <button type="button" class="view-mode-btn" data-view="mosaic" title="<?php echo htmlspecialchars(__t('view.mosaic'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="view.mosaic">☷</button>
        <button type="button" class="view-mode-btn" data-view="polaroid" title="<?php echo htmlspecialchars(__t('view.polaroid'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="view.polaroid">🖼️</button>
      </div>

      <div class="gallery-stats" data-i18n="stats.loading"><?php echo htmlspecialchars(__t('stats.loading'), ENT_QUOTES, 'UTF-8'); ?></div>

      <!-- Inspector Panel Toggle Button -->
      <button type="button" class="explorer-inspector-toggle-btn" title="Détails de l'élément" data-i18n-title="explorer.toggle_inspector">
        ℹ️ <span class="inspector-btn-text" data-i18n="explorer.details">Détails</span>
      </button>

      <!-- Folder Settings Button directly in Explorer toolbar -->
      <button type="button" class="explorer-folder-settings-btn" style="display: none;" title="<?php echo htmlspecialchars(__t('folder_settings.title'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="folder_settings.title">
        ⚙️ <span data-i18n="folder_settings.title"><?php echo htmlspecialchars(__t('folder_settings.title'), ENT_QUOTES, 'UTF-8'); ?></span>
      </button>

      <button type="button" class="folder-map-btn" style="display: none;" data-i18n-title="nav.map">
        🗺️ <span data-i18n="nav.map"><?php echo htmlspecialchars(__t('nav.map'), ENT_QUOTES, 'UTF-8'); ?></span>
      </button>

      <button type="button" class="explorer-autorun-btn" style="display: none;" title="<?php echo htmlspecialchars(__t('autorun.toolbar_btn'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="autorun.toolbar_btn">
        🎬 <span data-i18n="autorun.toolbar_btn"><?php echo htmlspecialchars(__t('autorun.toolbar_btn'), ENT_QUOTES, 'UTF-8'); ?></span>
      </button>
    </div>

    <!-- Main Workspace with Sidebar, Primary Pane, Secondary Commander Pane & Inspector Drawer -->
    <div class="explorer-workspace-split">
      <!-- Resizable Tree & Mounts Sidebar -->
      <aside class="explorer-sidebar" aria-label="Explorer Sidebar">
        <div class="explorer-sidebar-scroll">
          <div class="sidebar-section">
            <div class="sidebar-section-title" data-i18n="explorer.sidebar_quick_access"><?php echo htmlspecialchars(__t('explorer.sidebar_quick_access'), ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="sidebar-quick-access"></div>
          </div>

          <div class="sidebar-section sidebar-mounts-section" style="display: none;">
            <div class="sidebar-section-title" data-i18n="explorer.sidebar_mounts"><?php echo htmlspecialchars(__t('explorer.sidebar_mounts'), ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="sidebar-mounts"></div>
          </div>

          <div class="sidebar-section">
            <div class="sidebar-section-title" data-i18n="explorer.sidebar_tree"><?php echo htmlspecialchars(__t('explorer.sidebar_tree'), ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="sidebar-tree"></div>
          </div>

          <div class="sidebar-section">
            <div class="sidebar-section-title" data-i18n="explorer.sidebar_organization"><?php echo htmlspecialchars(__t('explorer.sidebar_organization'), ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="sidebar-organization"></div>
          </div>
        </div>
        <div class="sidebar-quota" style="display: none;"></div>
      </aside>
      <div class="explorer-sidebar-resizer" aria-hidden="true"></div>

      <main class="gallery-container">

      <?php if (!empty($storage_status['is_fallback'])): ?>
        <!-- Storage Diagnostic Warning Banner -->
        <div class="storage-diagnostic-banner" style="margin-bottom: 1.5rem; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.4); border-radius: 12px; padding: 1rem 1.25rem; color: #fbbf24; display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem;">
          <div style="display: flex; gap: 0.75rem; align-items: flex-start;">
            <span style="font-size: 1.5rem; line-height: 1;">⚠️</span>
            <div>
              <div style="font-weight: 700; font-size: 0.95rem; margin-bottom: 0.25rem; color: #fef08a;" data-i18n="storage.diag_fallback_title">
                <?php echo htmlspecialchars(__t('storage.diag_fallback_title'), ENT_QUOTES, 'UTF-8'); ?>
              </div>
              <div style="font-size: 0.85rem; line-height: 1.4; color: #fde68a;">
                <?php echo htmlspecialchars($storage_status['reason'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
              </div>
              <div style="margin-top: 0.5rem; font-size: 0.8rem; opacity: 0.9; display: flex; flex-direction: column; gap: 0.2rem; font-family: ui-monospace, monospace;">
                <div>📁 <strong data-i18n="storage.diag_configured"><?php echo htmlspecialchars(__t('storage.diag_configured'), ENT_QUOTES, 'UTF-8'); ?></strong> <?php echo htmlspecialchars($storage_status['configured_path'], ENT_QUOTES, 'UTF-8'); ?></div>
                <div>📍 <strong data-i18n="storage.diag_explored"><?php echo htmlspecialchars(__t('storage.diag_explored'), ENT_QUOTES, 'UTF-8'); ?></strong> <?php echo htmlspecialchars($storage_status['active_path'], ENT_QUOTES, 'UTF-8'); ?></div>
              </div>
              <div style="margin-top: 0.5rem; font-size: 0.8rem; color: #cbd5e1;" data-i18n="storage.diag_hint">
                💡 <em><?php echo htmlspecialchars(__t('storage.diag_hint'), ENT_QUOTES, 'UTF-8'); ?></em>
              </div>
            </div>
          </div>
          <button type="button" class="storage-diagnostic-close-btn" style="background: none; border: none; color: #fef08a; font-size: 1.2rem; cursor: pointer; padding: 0.2rem 0.5rem;" data-i18n-title="lightbox.close">✕</button>
        </div>
      <?php endif; ?>

      <!-- Per-Instance Folder Description Banner (.desc) -->
      <div class="folder-desc-banner" style="display: none;"></div>

      <!-- Search Active Results Banner -->
      <div class="search-results-banner" style="display: none;">
        <div class="search-results-left">
          <span class="search-results-badge" data-i18n="search.badge"><?php echo htmlspecialchars(__t('search.badge'), ENT_QUOTES, 'UTF-8'); ?></span>
          <span class="search-results-count-text search-results-text" data-i18n="search.results_found"><?php echo htmlspecialchars(__t('search.results_found'), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <button type="button" class="exit-search-btn" data-i18n-title="search.exit_title">
          <span data-i18n="search.exit_btn"><?php echo htmlspecialchars(__t('search.exit_btn'), ENT_QUOTES, 'UTF-8'); ?></span>
        </button>
      </div>

      <!-- Subfolders Section -->
      <section class="folder-section" style="display: none;">
        <h2 class="section-title">📂 <span data-i18n="nav.subfolders"><?php echo htmlspecialchars(__t('nav.subfolders'), ENT_QUOTES, 'UTF-8'); ?></span></h2>
        <div class="folders-grid"></div>
      </section>

      <!-- Media Section -->
      <section class="media-section">
        <div class="media-grid polaroid-grid"></div>
      </section>

      <!-- Inline Trash View (30-Day Soft Delete Bin) -->
      <section class="explorer-trash-view" style="display: none;"></section>

      <!-- Loading State -->
      <div class="loading-spinner">
        <div class="spinner"></div>
        <p data-i18n="stats.indexing"><?php echo htmlspecialchars(__t('stats.indexing'), ENT_QUOTES, 'UTF-8'); ?></p>
      </div>

      <!-- Empty State -->
      <div class="empty-state" style="display: none;">
        <div class="empty-state-icon">📂</div>
        <h3 data-i18n="stats.empty"><?php echo htmlspecialchars(__t('stats.empty'), ENT_QUOTES, 'UTF-8'); ?></h3>
        <p data-i18n="stats.drag_drop_hint"><?php echo htmlspecialchars(__t('stats.drag_drop_hint'), ENT_QUOTES, 'UTF-8'); ?></p>
        <?php if (\Atelier\Kernel\Auth\AuthManager::isAdminLoggedIn()): ?>
        <div style="margin-top: 0.75rem; font-size: 0.82rem; color: var(--text-muted); opacity: 0.85;">
          📁 <span data-i18n="stats.explored_location"><?php echo htmlspecialchars(__t('stats.explored_location'), ENT_QUOTES, 'UTF-8'); ?></span> : <code><?php echo htmlspecialchars((string)($storage_status['active_path'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code>
        </div>
        <?php endif; ?>
      </div>
      </main>

      <!-- Secondary Dual Pane (Commander Mode, F3) -->
      <section class="explorer-secondary-pane" style="display: none;" aria-label="Secondary Commander Pane">
        <div class="split-pane-header">
          <button type="button" class="split-pane-btn split-back-btn" disabled data-i18n-title="explorer.nav_back" title="<?php echo htmlspecialchars(__t('explorer.nav_back'), ENT_QUOTES, 'UTF-8'); ?>">←</button>
          <button type="button" class="split-pane-btn split-up-btn" disabled data-i18n-title="explorer.nav_up" title="<?php echo htmlspecialchars(__t('explorer.nav_up'), ENT_QUOTES, 'UTF-8'); ?>">↑</button>
          <button type="button" class="split-pane-btn split-refresh-btn" data-i18n-title="explorer.nav_refresh" title="<?php echo htmlspecialchars(__t('explorer.nav_refresh'), ENT_QUOTES, 'UTF-8'); ?>">↻</button>
          <div class="split-path-label"></div>
          <button type="button" class="split-pane-btn split-swap-btn" data-i18n-title="explorer.split_swap" title="<?php echo htmlspecialchars(__t('explorer.split_swap'), ENT_QUOTES, 'UTF-8'); ?>">⇄</button>
          <button type="button" class="split-pane-btn split-sync-btn" data-i18n-title="explorer.split_sync" title="<?php echo htmlspecialchars(__t('explorer.split_sync'), ENT_QUOTES, 'UTF-8'); ?>">≡</button>
          <button type="button" class="split-pane-btn split-close-btn" data-i18n-title="explorer.split_close" title="<?php echo htmlspecialchars(__t('explorer.split_close'), ENT_QUOTES, 'UTF-8'); ?>">✕</button>
        </div>
        <div class="split-pane-list"></div>
      </section>

      <!-- Side Inspector Drawer Panel -->
      <aside class="explorer-inspector-drawer" style="display: none;">
        <div class="inspector-header">
          <div class="inspector-title-row">
            <span class="inspector-badge">ℹ️ <span data-i18n="explorer.inspector_title">Inspecteur</span></span>
            <button type="button" class="inspector-close-btn" title="Fermer le panneau" data-i18n-title="lightbox.close">✕</button>
          </div>
        </div>

        <div class="inspector-content">
          <!-- Empty Inspector State -->
          <div class="inspector-empty-state">
            <span class="inspector-empty-icon">👆</span>
            <p data-i18n="explorer.inspector_empty">Sélectionnez un élément pour afficher ses propriétés détaillées.</p>
          </div>

          <!-- Populated Inspector State -->
          <div class="inspector-details" style="display: none;">
            <!-- 3-Tab Switcher: Details & EXIF | Tags | Versions -->
            <div class="inspector-tabs" role="tablist">
              <button type="button" class="inspector-tab-btn active" data-inspector-tab="details" role="tab" aria-selected="true">
                ℹ️ <span data-i18n="explorer.inspector_tab_details"><?php echo htmlspecialchars(__t('explorer.inspector_tab_details'), ENT_QUOTES, 'UTF-8'); ?></span>
              </button>
              <button type="button" class="inspector-tab-btn" data-inspector-tab="tags" role="tab" aria-selected="false">
                🏷️ <span data-i18n="explorer.inspector_tab_tags"><?php echo htmlspecialchars(__t('explorer.inspector_tab_tags'), ENT_QUOTES, 'UTF-8'); ?></span>
              </button>
              <button type="button" class="inspector-tab-btn" data-inspector-tab="versions" role="tab" aria-selected="false">
                🕓 <span data-i18n="explorer.inspector_tab_versions"><?php echo htmlspecialchars(__t('explorer.inspector_tab_versions'), ENT_QUOTES, 'UTF-8'); ?></span>
              </button>
            </div>

            <!-- TAB 1: Details & EXIF -->
            <div class="inspector-tab-pane" data-inspector-pane="details">
              <div class="inspector-preview-box">
                <img class="inspector-preview-img" src="" alt="Aperçu" style="display: none;">
                <div class="inspector-preview-icon" style="display: none;">📄</div>
              </div>
              <div class="inspector-filename-badge"></div>

              <div class="inspector-actions-row">
                <button type="button" class="inspector-action-btn inspector-open-btn" title="Ouvrir le fichier" data-i18n-title="explorer.open_item">
                  ▶️ <span data-i18n="explorer.open">Ouvrir</span>
                </button>
                <button type="button" class="inspector-action-btn inspector-quicklook-btn" title="Aperçu rapide (Espace)" data-i18n-title="explorer.quicklook">
                  👁️ <span data-i18n="explorer.preview">Aperçu</span>
                </button>
                <button type="button" class="inspector-action-btn inspector-share-btn" style="display: none;" title="<?php echo htmlspecialchars(__t('explorer.ctx_share'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="explorer.ctx_share">
                  🔗 <span data-i18n="explorer.inspector_share"><?php echo htmlspecialchars(__t('explorer.inspector_share'), ENT_QUOTES, 'UTF-8'); ?></span>
                </button>
              </div>

              <div class="inspector-open-with-section" style="display: none;">
                <div class="inspector-open-with-title" data-i18n="explorer.open_with"><?php echo htmlspecialchars(__t('explorer.open_with'), ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="inspector-open-with-list"></div>
              </div>

              <dl class="inspector-meta-list">
                <dt data-i18n="meta.filename">Nom</dt>
                <dd class="inspector-meta-name"></dd>

                <dt data-i18n="meta.filesize">Taille</dt>
                <dd class="inspector-meta-size"></dd>

                <dt data-i18n="meta.dimensions">Dimensions</dt>
                <dd class="inspector-meta-dim">-</dd>

                <dt data-i18n="meta.mtime">Modifié le</dt>
                <dd class="inspector-meta-date"></dd>

                <dt data-i18n="comment.title">Légende</dt>
                <dd class="inspector-meta-comment-cell">
                  <span class="inspector-meta-comment">-</span>
                  <div class="inspector-comment-editor" style="display: none;">
                    <input type="text" class="inspector-comment-input" data-i18n-placeholder="explorer.inspector_comment_placeholder" placeholder="<?php echo htmlspecialchars(__t('explorer.inspector_comment_placeholder'), ENT_QUOTES, 'UTF-8'); ?>" />
                    <button type="button" class="inspector-comment-save-btn" data-i18n="explorer.inspector_comment_save"><?php echo htmlspecialchars(__t('explorer.inspector_comment_save'), ENT_QUOTES, 'UTF-8'); ?></button>
                  </div>
                </dd>

                <dt data-i18n="meta.exif_title">EXIF / Appareil</dt>
                <dd class="inspector-meta-camera">-</dd>

                <dt data-i18n="nav.map">GPS</dt>
                <dd class="inspector-meta-gps">-</dd>
              </dl>
            </div>

            <!-- TAB 2: Tags (Single & Batch) -->
            <div class="inspector-tab-pane" data-inspector-pane="tags" style="display: none;">
              <div class="inspector-tags-batch-hint" style="display: none;"></div>
              <div class="inspector-tags-section-title" data-i18n="explorer.tags_current"><?php echo htmlspecialchars(__t('explorer.tags_current'), ENT_QUOTES, 'UTF-8'); ?></div>
              <div class="inspector-tags-chips"></div>
              <div class="inspector-tags-add-row">
                <input type="text" class="inspector-tags-input" data-i18n-placeholder="explorer.tags_add_placeholder" placeholder="<?php echo htmlspecialchars(__t('explorer.tags_add_placeholder'), ENT_QUOTES, 'UTF-8'); ?>" />
                <button type="button" class="inspector-tags-add-btn" data-i18n="explorer.tags_add_btn"><?php echo htmlspecialchars(__t('explorer.tags_add_btn'), ENT_QUOTES, 'UTF-8'); ?></button>
              </div>
              <div class="inspector-tags-suggestions-wrap" style="display: none;">
                <div class="inspector-tags-section-title" data-i18n="explorer.tags_suggestions"><?php echo htmlspecialchars(__t('explorer.tags_suggestions'), ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="inspector-tags-suggestions"></div>
              </div>
            </div>

            <!-- TAB 3: File Versions -->
            <div class="inspector-tab-pane" data-inspector-pane="versions" style="display: none;">
              <div class="inspector-versions-list"></div>
            </div>
          </div>
        </div>
      </aside>
    </div><!-- /.explorer-workspace-split -->

    <!-- Bottom Status Bar (Item Counts, Selection Size, View Inheritance, Thumbnail Zoom) -->
    <footer class="explorer-status-bar">
      <div class="explorer-status-left">
        <span class="status-items-count"></span>
        <span class="status-selection-info" style="display: none;"></span>
      </div>
      <div class="explorer-status-right">
        <span class="status-view-badge"></span>
        <button type="button" class="status-reset-inherit-btn" style="display: none;" data-i18n-title="explorer.view_reset_inherit" title="<?php echo htmlspecialchars(__t('explorer.view_reset_inherit'), ENT_QUOTES, 'UTF-8'); ?>">↺</button>
        <label class="status-zoom-wrap" style="display: none;" data-i18n-title="explorer.status_zoom" title="<?php echo htmlspecialchars(__t('explorer.status_zoom'), ENT_QUOTES, 'UTF-8'); ?>">
          <span aria-hidden="true">🔍</span>
          <input type="range" class="status-zoom-slider" min="120" max="320" step="10" value="210" />
        </label>
      </div>
    </footer>

    <!-- Floating Multi-Selection Action Toolbar -->
    <div class="selection-toolbar" style="display: none;">
      <span class="selection-toolbar-count" data-i18n="selection.selected_count" data-i18n-count="0"></span>
      <button type="button" class="selection-copy-btn selection-btn" data-i18n-title="clipboard.copy_tooltip" title="<?php echo htmlspecialchars(__t('clipboard.copy_tooltip'), ENT_QUOTES, 'UTF-8'); ?>">📋</button>
      <button type="button" class="selection-cut-btn selection-btn" data-i18n-title="clipboard.cut_tooltip" title="<?php echo htmlspecialchars(__t('clipboard.cut_tooltip'), ENT_QUOTES, 'UTF-8'); ?>">✂️</button>
      <button type="button" class="selection-delete-btn selection-btn" data-i18n-title="clipboard.delete_tooltip" title="<?php echo htmlspecialchars(__t('clipboard.delete_tooltip'), ENT_QUOTES, 'UTF-8'); ?>" style="color: var(--danger-color, #ef4444);">🗑️</button>
      <button type="button" class="selection-info-btn selection-btn" data-i18n="lightbox.metadata_btn"><?php echo htmlspecialchars(__t('lightbox.metadata_btn'), ENT_QUOTES, 'UTF-8'); ?></button>
      <button type="button" class="selection-select-all-btn selection-btn" data-i18n="selection.select_all"><?php echo htmlspecialchars(__t('selection.select_all'), ENT_QUOTES, 'UTF-8'); ?></button>
      <button type="button" class="selection-clear-btn selection-btn" data-i18n="selection.clear"><?php echo htmlspecialchars(__t('selection.clear'), ENT_QUOTES, 'UTF-8'); ?></button>
    </div>

    <!-- Google Drive Style Advanced Search Modal -->
    <div class="search-modal search-modal-backdrop" style="display: none;">
      <div class="search-modal-card">
        <div class="gdrive-modal-header">
          <h3 class="gdrive-modal-title" data-i18n="adv_search.title"><?php echo htmlspecialchars(__t('adv_search.title'), ENT_QUOTES, 'UTF-8'); ?></h3>
          <button type="button" class="search-modal-close-btn gdrive-modal-close" data-i18n-title="lightbox.close">✕</button>
        </div>

        <form class="search-advanced-form gdrive-search-form">
          <!-- Row 1: Type -->
          <div class="gdrive-form-row">
            <label class="gdrive-form-label" data-i18n="sort.title"><?php echo htmlspecialchars(__t('sort.title'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control">
              <select class="adv-search-category gdrive-select">
                <option value="all" data-i18n="adv_search.type_all"><?php echo htmlspecialchars(__t('adv_search.type_all'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="image" data-i18n="adv_search.type_image"><?php echo htmlspecialchars(__t('adv_search.type_image'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="video" data-i18n="adv_search.type_video"><?php echo htmlspecialchars(__t('adv_search.type_video'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="audio" data-i18n="adv_search.type_audio"><?php echo htmlspecialchars(__t('adv_search.type_audio'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="doc" data-i18n="view.filter_docs"><?php echo htmlspecialchars(__t('view.filter_docs'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="archive" data-i18n="view.filter_archives"><?php echo htmlspecialchars(__t('view.filter_archives'), ENT_QUOTES, 'UTF-8'); ?></option>
              </select>
            </div>
          </div>

          <!-- Row 2: Nom de l'élément -->
          <div class="gdrive-form-row">
            <label class="gdrive-form-label" data-i18n="sort.name"><?php echo htmlspecialchars(__t('sort.name'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control">
              <input type="text" class="adv-search-name gdrive-input" data-i18n-placeholder="nav.search_placeholder" placeholder="<?php echo htmlspecialchars(__t('nav.search_placeholder'), ENT_QUOTES, 'UTF-8'); ?>">
            </div>
          </div>

          <!-- Row 3: Contient les mots -->
          <div class="gdrive-form-row">
            <label class="gdrive-form-label" data-i18n="comment.title"><?php echo htmlspecialchars(__t('comment.title'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control">
              <input type="text" class="adv-search-words gdrive-input" data-i18n-placeholder="comment.placeholder" placeholder="<?php echo htmlspecialchars(__t('comment.placeholder'), ENT_QUOTES, 'UTF-8'); ?>">
            </div>
          </div>

          <!-- Row 3b: Tag -->
          <div class="gdrive-form-row">
            <label class="gdrive-form-label" data-i18n="explorer.adv_search_tag_label"><?php echo htmlspecialchars(__t('explorer.adv_search_tag_label'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control">
              <input type="text" class="adv-search-tag gdrive-input" data-i18n-placeholder="explorer.adv_search_tag_placeholder" placeholder="<?php echo htmlspecialchars(__t('explorer.adv_search_tag_placeholder'), ENT_QUOTES, 'UTF-8'); ?>">
            </div>
          </div>

          <!-- Row 4: Emplacement -->
          <div class="gdrive-form-row">
            <label class="gdrive-form-label" data-i18n="common.search"><?php echo htmlspecialchars(__t('common.search'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control">
              <select class="adv-search-location gdrive-select">
                <option value="everywhere" data-i18n="adv_search.loc_everywhere"><?php echo htmlspecialchars(__t('adv_search.loc_everywhere'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="current" data-i18n="adv_search.loc_current"><?php echo htmlspecialchars(__t('adv_search.loc_current'), ENT_QUOTES, 'UTF-8'); ?></option>
              </select>
            </div>
          </div>

          <!-- Row 5: Date -->
          <div class="gdrive-form-row">
            <label class="gdrive-form-label" data-i18n="sort.date"><?php echo htmlspecialchars(__t('sort.date'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control">
              <select class="adv-search-timing gdrive-select">
                <option value="all" data-i18n="adv_search.time_all"><?php echo htmlspecialchars(__t('adv_search.time_all'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="today" data-i18n="adv_search.time_today"><?php echo htmlspecialchars(__t('adv_search.time_today'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="week" data-i18n="adv_search.time_week"><?php echo htmlspecialchars(__t('adv_search.time_week'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="month" data-i18n="adv_search.time_month"><?php echo htmlspecialchars(__t('adv_search.time_month'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="year" data-i18n="adv_search.time_year"><?php echo htmlspecialchars(__t('adv_search.time_year'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="custom" data-i18n="adv_search.time_custom"><?php echo htmlspecialchars(__t('adv_search.time_custom'), ENT_QUOTES, 'UTF-8'); ?></option>
              </select>
            </div>
          </div>

          <!-- Row 5b: Custom Date Range -->
          <div class="adv-search-custom-date-row gdrive-form-row" style="display: none;">
            <label class="gdrive-form-label" data-i18n="adv_search.date_range"><?php echo htmlspecialchars(__t('adv_search.date_range'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control gdrive-date-range">
              <span class="gdrive-date-label" data-i18n="adv_search.date_from"><?php echo htmlspecialchars(__t('adv_search.date_from'), ENT_QUOTES, 'UTF-8'); ?></span>
              <input type="date" class="adv-search-date-from gdrive-input gdrive-date-input">
              <span class="gdrive-date-label" data-i18n="adv_search.date_to"><?php echo htmlspecialchars(__t('adv_search.date_to'), ENT_QUOTES, 'UTF-8'); ?></span>
              <input type="date" class="adv-search-date-to gdrive-input gdrive-date-input">
            </div>
          </div>

          <!-- Row 6: Taille -->
          <div class="gdrive-form-row">
            <label class="gdrive-form-label" data-i18n="sort.size"><?php echo htmlspecialchars(__t('sort.size'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control">
              <select class="adv-search-size gdrive-select">
                <option value="all" data-i18n="adv_search.size_all"><?php echo htmlspecialchars(__t('adv_search.size_all'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="small" data-i18n="adv_search.size_small"><?php echo htmlspecialchars(__t('adv_search.size_small'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="medium" data-i18n="adv_search.size_medium"><?php echo htmlspecialchars(__t('adv_search.size_medium'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="large" data-i18n="adv_search.size_large"><?php echo htmlspecialchars(__t('adv_search.size_large'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="xlarge" data-i18n="adv_search.size_xlarge"><?php echo htmlspecialchars(__t('adv_search.size_xlarge'), ENT_QUOTES, 'UTF-8'); ?></option>
              </select>
            </div>
          </div>

          <!-- Row 7: Options (GPS, Favoris) -->
          <div class="gdrive-form-row">
            <label class="gdrive-form-label" data-i18n="adv_search.options_label"><?php echo htmlspecialchars(__t('adv_search.options_label'), ENT_QUOTES, 'UTF-8'); ?></label>
            <div class="gdrive-form-control gdrive-checkbox-group">
              <label class="gdrive-checkbox-label">
                <input type="checkbox" class="adv-search-gps-only gdrive-checkbox">
                <span data-i18n="adv_search.gps_only">📍 <?php echo htmlspecialchars(__t('adv_search.gps_only'), ENT_QUOTES, 'UTF-8'); ?></span>
              </label>
              <label class="gdrive-checkbox-label">
                <input type="checkbox" class="adv-search-fav-only gdrive-checkbox">
                <span data-i18n="nav.favorites">❤️ <?php echo htmlspecialchars(__t('nav.favorites'), ENT_QUOTES, 'UTF-8'); ?></span>
              </label>
            </div>
          </div>

          <!-- Modal Footer -->
          <div class="gdrive-modal-footer">
            <button type="button" class="adv-search-reset-btn gdrive-btn-text" data-i18n="adv_search.reset"><?php echo htmlspecialchars(__t('adv_search.reset'), ENT_QUOTES, 'UTF-8'); ?></button>
            <button type="submit" class="adv-search-submit-btn gdrive-btn-primary" data-i18n="adv_search.submit"><?php echo htmlspecialchars(__t('adv_search.submit'), ENT_QUOTES, 'UTF-8'); ?></button>
          </div>
        </form>
      </div>
    </div>

    <!-- Interactive Leaflet Map & GPS Route Modal -->
    <div class="map-modal map-modal-backdrop" style="display: none;">
      <div class="map-modal-card">
        <div class="map-modal-header">
          <div class="map-modal-title-group">
            <h3 class="map-modal-title" data-i18n="map.title">🗺️ <?php echo htmlspecialchars(__t('map.title'), ENT_QUOTES, 'UTF-8'); ?></h3>
            <span class="map-modal-count-badge map-count-badge" data-i18n="map.count_badge"></span>
          </div>
          <div class="map-modal-controls">
            <div class="map-layer-selector">
              <button type="button" class="map-layer-btn" data-layer="dark" data-i18n-title="map.layer_dark" data-i18n="map.layer_dark">🌙 <?php echo htmlspecialchars(__t('map.layer_dark'), ENT_QUOTES, 'UTF-8'); ?></button>
              <button type="button" class="map-layer-btn active" data-layer="streets" data-i18n-title="map.layer_streets" data-i18n="map.layer_streets">🗺️ <?php echo htmlspecialchars(__t('map.layer_streets'), ENT_QUOTES, 'UTF-8'); ?></button>
              <button type="button" class="map-layer-btn" data-layer="satellite" data-i18n-title="map.layer_satellite" data-i18n="map.layer_satellite">🛰️ <?php echo htmlspecialchars(__t('map.layer_satellite'), ENT_QUOTES, 'UTF-8'); ?></button>
            </div>
            <button type="button" class="map-toggle-smart-gps-btn map-ctrl-btn active" data-i18n-title="map.smart_deduction">
              <span data-i18n="map.smart_deduction">✨ <?php echo htmlspecialchars(__t('map.smart_deduction'), ENT_QUOTES, 'UTF-8'); ?></span> (<span class="map-smart-gps-count">0</span>)
            </button>
            <button type="button" class="map-toggle-route-btn map-ctrl-btn active" data-i18n-title="map.route" data-i18n="map.route">
              〰️ <?php echo htmlspecialchars(__t('map.route'), ENT_QUOTES, 'UTF-8'); ?>
            </button>
            <button type="button" class="map-fit-bounds-btn map-ctrl-btn" data-i18n-title="map.recenter" data-i18n="map.recenter">
              🎯 <?php echo htmlspecialchars(__t('map.recenter'), ENT_QUOTES, 'UTF-8'); ?>
            </button>
            <button type="button" class="map-modal-close-btn map-modal-close" data-i18n-title="lightbox.close">✕</button>
          </div>
        </div>
        <div class="gallery-leaflet-map map-canvas"></div>
      </div>
    </div>

    <!-- Per-Instance Non-Blocking Transfer Queue Panel (Chunked & Folder Uploads) -->
    <div class="explorer-transfer-panel" style="display: none;"></div>

    <!-- Per-Instance External Drag & Drop Overlay -->
    <div class="drop-zone-overlay" style="display: none;">
      <div class="drop-zone-content">
        <div class="drop-zone-icon">📤</div>
        <div class="drop-zone-text" data-i18n="explorer.drop_files_hint"><?php echo htmlspecialchars(__t('explorer.drop_files_hint'), ENT_QUOTES, 'UTF-8'); ?></div>
      </div>
    </div>
  </div>
</template>

<!-- =============================================================
     SHARED APPLICATION MODALS (Mounted into WebOS Desktop Shell)
     ============================================================= -->

<!-- Folder Settings Modal (Admin Only) -->
<div id="folderSettingsModal" class="admin-modal" role="dialog" aria-hidden="true" style="display: none;">
  <div class="admin-modal-content">
    <div class="admin-modal-header">
      <h3 data-i18n="folder_settings.title">📁 <?php echo htmlspecialchars(__t('folder_settings.title'), ENT_QUOTES, 'UTF-8'); ?></h3>
      <button type="button" id="folderSettingsCloseBtn" class="lightbox-btn" title="<?php echo htmlspecialchars(__t('common.close'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="common.close">✕</button>
    </div>
    <div class="admin-modal-body">
      <form id="folderSettingsForm">
        <div class="form-group" style="margin-bottom: 1rem;">
          <label style="display: block; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.3rem;" data-i18n="folder_settings.dotfile_title"><?php echo htmlspecialchars(__t('folder_settings.dotfile_title'), ENT_QUOTES, 'UTF-8'); ?></label>
          <input type="text" id="dotfileTitleInput" class="admin-input" placeholder="<?php echo htmlspecialchars(__t('folder_settings.dotfile_title'), ENT_QUOTES, 'UTF-8'); ?>" />
        </div>

        <div class="form-group" style="margin-bottom: 1rem;">
          <label style="display: block; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.3rem;" data-i18n="folder_settings.dotfile_desc"><?php echo htmlspecialchars(__t('folder_settings.dotfile_desc'), ENT_QUOTES, 'UTF-8'); ?></label>
          <textarea id="dotfileDescInput" class="admin-input" rows="3" placeholder="<?php echo htmlspecialchars(__t('folder_settings.dotfile_desc'), ENT_QUOTES, 'UTF-8'); ?>" style="resize: vertical;"></textarea>
        </div>

        <div class="form-group" style="margin-bottom: 1rem;">
          <label style="display: block; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.3rem;" data-i18n="folder_settings.dotfile_access"><?php echo htmlspecialchars(__t('folder_settings.dotfile_access'), ENT_QUOTES, 'UTF-8'); ?></label>
          <select id="dotfileAccessModeSelect" class="sort-select" style="width: 100%;">
            <option value="public" data-i18n="folder_settings.access_public">🌐 <?php echo htmlspecialchars(__t('folder_settings.access_public'), ENT_QUOTES, 'UTF-8'); ?></option>
            <option value="private" data-i18n="folder_settings.access_private">👁️‍🗨️ <?php echo htmlspecialchars(__t('folder_settings.access_private'), ENT_QUOTES, 'UTF-8'); ?></option>
            <option value="password" data-i18n="folder_settings.access_password">🔒 <?php echo htmlspecialchars(__t('folder_settings.access_password'), ENT_QUOTES, 'UTF-8'); ?></option>
          </select>
        </div>

        <div id="folderPasswordGroup" class="form-group" style="margin-bottom: 1rem; display: none;">
          <label style="display: block; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.3rem;" data-i18n="folder_settings.password_label"><?php echo htmlspecialchars(__t('folder_settings.password_label'), ENT_QUOTES, 'UTF-8'); ?></label>
          <input type="password" id="dotfilePasswordInput" class="admin-input" placeholder="<?php echo htmlspecialchars(__t('folder_settings.password_label'), ENT_QUOTES, 'UTF-8'); ?>" />
        </div>

        <div class="form-group" style="margin-bottom: 1.5rem;">
          <label style="display: block; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.3rem;" data-i18n="folder_settings.dotfile_bg"><?php echo htmlspecialchars(__t('folder_settings.dotfile_bg'), ENT_QUOTES, 'UTF-8'); ?></label>
          <input type="text" id="dotfileBgInput" class="admin-input" placeholder="ex: #0f172a ou bg.jpg" />
        </div>

        <button type="submit" class="pill-btn active" style="width: 100%; justify-content: center;" data-i18n="common.save">
          <?php echo htmlspecialchars(__t('common.save'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
      </form>
    </div>
  </div>
</div>

<!-- Create Folder Modal -->
<div id="createFolderModal" class="admin-modal" role="dialog" aria-hidden="true" style="display: none;">
  <div class="admin-modal-content" style="max-width: 420px;">
    <div class="admin-modal-header">
      <h3 data-i18n="create_folder.title">📁 <?php echo htmlspecialchars(__t('create_folder.title'), ENT_QUOTES, 'UTF-8'); ?></h3>
      <button type="button" id="createFolderCloseBtn" class="lightbox-btn" title="<?php echo htmlspecialchars(__t('common.close'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="common.close">✕</button>
    </div>
    <div class="admin-modal-body">
      <form id="createFolderForm">
        <label for="createFolderNameInput" class="admin-label" data-i18n="create_folder.placeholder" style="display: block; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.3rem;"><?php echo htmlspecialchars(__t('create_folder.placeholder'), ENT_QUOTES, 'UTF-8'); ?> :</label>
        <input type="text" id="createFolderNameInput" class="admin-input" placeholder="ex: Vacances 2026, Événements..." data-i18n-placeholder="create_folder.placeholder" required />
        <div id="createFolderError" class="admin-error-msg" style="display: none;"></div>
        <button type="submit" class="pill-btn active" style="width: 100%; margin-top: 1rem; justify-content: center;" data-i18n="create_folder.submit">
          <?php echo htmlspecialchars(__t('create_folder.submit'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
      </form>
    </div>
  </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteConfirmModal" class="admin-modal" role="dialog" aria-hidden="true" style="display: none;">
  <div class="admin-modal-content" style="max-width: 440px; text-align: center;">
    <div class="admin-modal-header">
      <h3 style="color: #ef4444; width: 100%;" data-i18n="delete_confirm.title">🗑️ <?php echo htmlspecialchars(__t('delete_confirm.title'), ENT_QUOTES, 'UTF-8'); ?></h3>
      <button type="button" id="deleteConfirmCloseBtn" class="lightbox-btn" title="<?php echo htmlspecialchars(__t('common.close'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="common.close">✕</button>
    </div>
    <div class="admin-modal-body">
      <p id="deleteConfirmMessage" style="font-size: 0.95rem; margin: 1rem 0; color: var(--text-main); line-height: 1.5;"></p>
      <div style="display: flex; gap: 1rem; margin-top: 1.5rem; justify-content: center;">
        <button type="button" id="deleteCancelBtn" class="btn-toggle" style="flex: 1; justify-content: center;" data-i18n="common.cancel"><?php echo htmlspecialchars(__t('common.cancel'), ENT_QUOTES, 'UTF-8'); ?></button>
        <button type="button" id="deleteConfirmActionBtn" class="pill-btn active" style="flex: 1; background: #ef4444; color: white; justify-content: center; font-weight: 700;" data-i18n="common.delete">
          🗑️ <?php echo htmlspecialchars(__t('common.delete'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Visitor Folder Password Unlock Modal -->
<div id="folderUnlockModal" class="admin-modal" role="dialog" aria-hidden="true" style="display: none;">
  <div class="admin-modal-content">
    <div class="admin-modal-header">
      <h3 data-i18n="stats.folder_locked">🔒 <?php echo htmlspecialchars(__t('stats.folder_locked'), ENT_QUOTES, 'UTF-8'); ?></h3>
      <button type="button" id="folderUnlockCloseBtn" class="lightbox-btn" title="<?php echo htmlspecialchars(__t('common.close'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="common.close">✕</button>
    </div>
    <div class="admin-modal-body">
      <p style="margin-bottom: 1rem; color: var(--text-muted); font-size: 0.9rem;" data-i18n="stats.folder_locked_desc">
        <?php echo htmlspecialchars(__t('stats.folder_locked_desc'), ENT_QUOTES, 'UTF-8'); ?>
      </p>
      <form id="folderUnlockForm">
        <input type="hidden" id="folderUnlockPath" />
        <input type="password" id="folderPasswordInput" class="admin-input" placeholder="<?php echo htmlspecialchars(__t('folder_settings.password_label'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-placeholder="folder_settings.password_label" required />
        <div id="folderUnlockError" class="admin-error-msg" style="display: none;"></div>
        <button type="submit" class="pill-btn active" style="width: 100%; margin-top: 1rem; justify-content: center;" data-i18n="stats.folder_unlock_action">
          <?php echo htmlspecialchars(__t('stats.folder_unlock_action'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
      </form>
    </div>
  </div>
</div>

<!-- Media Legend Modal (Admin Only) -->
<div id="mediaCommentModal" class="admin-modal" role="dialog" aria-hidden="true" style="display: none;">
  <div class="admin-modal-content">
    <div class="admin-modal-header">
      <h3 id="mediaCommentModalTitle" data-i18n="comment.title">💬 <?php echo htmlspecialchars(__t('comment.title'), ENT_QUOTES, 'UTF-8'); ?></h3>
      <button type="button" id="mediaCommentCloseBtn" class="lightbox-btn" title="<?php echo htmlspecialchars(__t('common.close'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-title="common.close">✕</button>
    </div>
    <div class="admin-modal-body">
      <form id="mediaCommentForm">
        <input type="hidden" id="mediaCommentFilename" />
        <div id="mediaCommentFilenameBadge" style="margin-bottom: 0.75rem; font-weight: 600; font-size: 0.9rem; color: var(--text-main);"></div>
        <div class="form-group" style="margin-bottom: 1rem;">
          <input type="text" id="mediaCommentInput" class="admin-input" placeholder="<?php echo htmlspecialchars(__t('comment.placeholder'), ENT_QUOTES, 'UTF-8'); ?>" data-i18n-placeholder="comment.placeholder" />
        </div>
        <button type="submit" class="pill-btn active" style="width: 100%; justify-content: center;" data-i18n="common.save">
          <?php echo htmlspecialchars(__t('common.save'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
      </form>
    </div>
  </div>
</div>
