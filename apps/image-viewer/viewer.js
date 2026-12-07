/**
 * Atelier by GallusTech - Image Viewer Application
 * Fully autonomous Image Lightbox Explorer + Canvas Retouching Studio + Filter/Save Engine.
 */
(function (window) {
  'use strict';

  const ImageViewerPlugin = {
    id: 'image-viewer',
    nameKey: 'viewer.image',
    categories: ['image'],
    extensions: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'heic', 'bmp', 'ico', 'tiff'],
    mimeTypes: ['image/*'],
    defaultTarget: 'lightbox',
    supportsFullscreen: true,
    supportsPip: false,
    cssPath: 'apps/image-viewer/viewer.css',
    instances: new Map(),

    // Internal Explorer State
    zoomState: {
      scale: 1,
      translateX: 0,
      translateY: 0,
      rotation: 0,
      isDragging: false,
      startX: 0,
      startY: 0
    },

    // Internal Canvas Studio State
    editorState: {
      file: null,
      imageObj: null,
      sourceCanvas: document.createElement('canvas'),
      rotation: 0,
      flipH: false,
      flipV: false,
      brightness: 0,
      contrast: 0,
      saturation: 0,
      filter: 'none',
      isCropping: false,
      cropRatio: 'free',
      cropBox: { x: 0, y: 0, w: 0, h: 0 },
      isDraggingCrop: false,
      activeCropHandle: null,
      cropDragStart: { x: 0, y: 0 },
      cropBoxStart: null,
      isInitialized: false
    },

    /**
     * Opens an image file in a WebOS Floating Window
     */
    open(file, options = {}, ctx = null) {
      const effectiveCtx = (ctx && ctx.state) ? ctx : (
        (window.explorerApp && typeof window.explorerApp.getActiveInstance === 'function' && window.explorerApp.getActiveInstance())
        || {
          state: {
            filteredFiles: [file],
            files: [file],
            isAdmin: !!window.IS_ADMIN,
            userRights: {}
          },
          t: (k, p) => (window.I18nEngine ? window.I18nEngine.t(k, p) : k),
          escapeHtml: (s) => (s ? String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;') : '')
        }
      );

      const filesList = (effectiveCtx.state && Array.isArray(effectiveCtx.state.filteredFiles)) ? effectiveCtx.state.filteredFiles : [file];
      const foundIdx = filesList.findIndex(f => f.path === file.path);
      const index = (typeof options.index === 'number') ? options.index : (foundIdx !== -1 ? foundIdx : 0);

      this.currentCtx = effectiveCtx;
      if (file && file.file_url && typeof file.file_url === 'string' && file.file_url.startsWith('thumb.php?')) {
        file.file_url = 'system/endpoints/' + file.file_url;
      }
      if (file && !file.file_url && file.path) {
        file.file_url = `system/endpoints/thumb.php?file=${encodeURIComponent(file.path)}&raw=1`;
      }
      this.currentFile = file;
      this.currentIndex = index;


      const isE2eeUserFile = Boolean(window.sys && window.sys.e2ee && typeof window.sys.e2ee.resolveFileObjectUrl === 'function' && window.sys.e2ee.isUserSpacePath(file.path));
      const isEditableImage = effectiveCtx.state.isAdmin && (file.category === 'image' || !file.category) && file.extension !== 'svg' && !(isE2eeUserFile && window.sys.e2ee.isE2eeActive());
      const canDownloadItem = effectiveCtx.state.isAdmin || (effectiveCtx.state.userRights ? effectiveCtx.state.userRights.can_download_item !== false : true);
      const cleanPathId = encodeURIComponent(file.path).replace(/%/g, '_');
      const winId = `image-${cleanPathId}`;
      const freshFileUrl = (file.file_url && !file.file_url.startsWith('blob:') && !file.file_url.startsWith('data:'))
        ? (file.file_url + (file.file_url.includes('?') ? '&' : '?') + 'v=' + (file.mtime || Date.now()))
        : file.file_url;
      const initialImgSrc = (isE2eeUserFile && window.sys.e2ee.isE2eeActive()) ? '' : freshFileUrl;

      // Reset zoom state for this view
      this.resetZoom();

      if (window.WindowManager) {
        const defaultW = Math.min(920, Math.max(480, Math.round(window.innerWidth * 0.75)));
        const defaultH = Math.min(640, Math.max(360, Math.round(window.innerHeight * 0.70)));
        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle('image-viewer')
          : (effectiveCtx.t('apps.image-viewer.title'));

        const win = window.WindowManager.createWindow({
          id: winId,
          appId: 'image-viewer',
          appName: appTitle,
          fileName: file.name,
          title: `${appTitle} : ${file.name}`,
          icon: '🖼️',
          width: (typeof options.width === 'number') ? options.width : defaultW,
          height: (typeof options.height === 'number') ? options.height : defaultH,
          x: (typeof options.x === 'number') ? options.x : undefined,
          y: (typeof options.y === 'number') ? options.y : undefined,
          content: `
            <div class="webos-image-window-content" id="imgWinContent-${cleanPathId}" style="width:100%;height:100%;display:flex;flex-direction:column;position:relative;overflow:hidden;background:var(--window-bg, var(--bg-main, #090a0f));">
              <div class="image-viewer-container" id="imageViewerContainer-${cleanPathId}" style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;cursor:grab;">
                <img id="imgExplorer-${cleanPathId}" src="${initialImgSrc}" alt="${effectiveCtx.escapeHtml(file.name)}" class="explorer-img" style="max-width:100%;max-height:100%;object-fit:contain;user-select:none;transition:transform 0.15s cubic-bezier(0.2,0,0,1);" draggable="false" ${canDownloadItem ? '' : 'oncontextmenu="return false;"'} />
              </div>
              <div class="image-floating-toolbar" style="position:absolute;bottom:14px;left:50%;transform:translateX(-50%);display:flex;align-items:center;gap:6px;background:var(--menu-bar-bg, var(--bg-card, rgba(15,23,42,0.85)));backdrop-filter:blur(16px);padding:4px 10px;border-radius:9999px;border:1px solid var(--border-color, rgba(255,255,255,0.15));box-shadow:0 10px 25px rgba(0,0,0,0.5);z-index:10;">
                <button type="button" class="image-explorer-btn" id="imgZoomIn-${cleanPathId}" data-i18n-title="lightbox.zoom_in" title="${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.zoom_in'))}">➕</button>
                <button type="button" class="image-explorer-btn" id="imgZoomOut-${cleanPathId}" data-i18n-title="lightbox.zoom_out" title="${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.zoom_out'))}">➖</button>
                <button type="button" class="image-explorer-btn" id="imgReset-${cleanPathId}" data-i18n-title="lightbox.reset_zoom" title="${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.reset_zoom'))}">🔄</button>
                <button type="button" class="image-explorer-btn" id="imgRotate-${cleanPathId}" data-i18n-title="lightbox.rotate" title="${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.rotate'))}">⟳</button>
                <span id="imgZoomBadge-${cleanPathId}" style="font-size:0.75rem;font-weight:700;color:var(--text-main, #f8fafc);padding:0 4px;">100%</span>
                <button type="button" class="image-explorer-btn" id="imgInfoBtn-${cleanPathId}" data-i18n-title="lightbox.metadata_btn" title="${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}">ℹ️</button>
                ${isEditableImage ? `<button type="button" class="image-explorer-btn" id="imgEdit-${cleanPathId}" data-i18n-title="lightbox.edit_image" style="background:var(--accent-primary,#6366f1);color:#fff;border-radius:12px;padding:0 8px;width:auto;font-size:0.75rem;font-weight:600;" title="${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.edit_image'))}"><span data-i18n="lightbox.edit_image_btn">🎨 ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.edit_image_btn'))}</span></button>` : ''}
              </div>
            </div>
          `,
          onClose: () => {
            this.instances.delete(winId);
            if (this.currentFile && this.currentFile.path === file.path && this.instances.size === 0) {
              this.currentFile = null;
            }
          },
          onFocus: () => {
            this.currentFile = file;
            this.currentIndex = index;
            this.currentCtx = effectiveCtx;
            if (window.MenuBarManager) {
              window.MenuBarManager.registerAppMenu('image-viewer', (container) => {
                container.innerHTML = `
                  <div class="app-menu-left">
                    <span class="app-menu-pill active" style="font-weight:600;">🖼️ ${effectiveCtx.escapeHtml(file.name)}</span>
                    <button type="button" class="app-menu-pill" id="menuImgZoomInBtn">➕ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.zoom_in'))}</button>
                    <button type="button" class="app-menu-pill" id="menuImgZoomOutBtn">➖ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.zoom_out'))}</button>
                    <button type="button" class="app-menu-pill" id="menuImgResetBtn">🔄 ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.reset_zoom'))}</button>
                    <button type="button" class="app-menu-pill" id="menuImgRotateBtn">⟳ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.rotate'))}</button>
                    <button type="button" class="app-menu-pill" id="menuImgInfoBtn">ℹ️ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}</button>
                    ${isEditableImage ? `<button type="button" class="app-menu-pill" id="menuImgEditBtn" style="background:var(--accent-primary,#6366f1);color:#fff;">🎨 ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.edit_image_btn'))}</button>` : ''}
                  </div>
                  <div class="app-menu-right">
                    <button type="button" class="app-menu-pill" id="menuImgFsBtn">⛶ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.fullscreen'))}</button>
                  </div>
                `;
                const zi = container.querySelector('#menuImgZoomInBtn');
                const zo = container.querySelector('#menuImgZoomOutBtn');
                const rz = container.querySelector('#menuImgResetBtn');
                const ro = container.querySelector('#menuImgRotateBtn');
                const info = container.querySelector('#menuImgInfoBtn');
                const ed = container.querySelector('#menuImgEditBtn');
                const fs = container.querySelector('#menuImgFsBtn');
                if (zi) zi.onclick = () => this.adjustZoom(0.3, cleanPathId);
                if (zo) zo.onclick = () => this.adjustZoom(-0.3, cleanPathId);
                if (rz) rz.onclick = () => this.resetZoom(cleanPathId);
                if (ro) ro.onclick = () => this.rotateImage(cleanPathId);
                if (info) info.onclick = () => { if (window.sys && window.sys.showMetadata) window.sys.showMetadata(file); };
                if (ed) ed.onclick = () => this.openImageEditor(file, effectiveCtx);
                if (fs) fs.onclick = () => { if (window.WindowManager) window.WindowManager.toggleMaximize(winId); };
              });
              window.MenuBarManager.setActiveApp('image-viewer');
            }
          }
        });

        this.instances.set(winId, { winId, win, cleanPathId, file, filesList, index, ctx: effectiveCtx });
        this.bindWindowImageEvents(win, file, cleanPathId, effectiveCtx);
        if (isE2eeUserFile) {
          window.sys.e2ee.resolveFileObjectUrl(freshFileUrl, file.path).then((resolvedUrl) => {
            const imgEl = document.getElementById(`imgExplorer-${cleanPathId}`);
            if (imgEl && resolvedUrl) imgEl.src = resolvedUrl;
          }).catch(() => {});
        } else {
          const existingImg = document.getElementById(`imgExplorer-${cleanPathId}`);
          if (existingImg && freshFileUrl) existingImg.src = freshFileUrl;
        }
        return true;
      }

      // Legacy fallback
      ctx.state.lightboxIndex = index;
      ctx.el.lightboxTitle.textContent = `Visionneuse d'Image : ${file.name}`;
      ctx.el.lightboxContent.innerHTML = `
        <div class="image-viewer-container" id="imageViewerContainer">
          <img id="lightboxExplorerImg" src="${file.file_url}" alt="${ctx.escapeHtml(file.name)}" class="explorer-img" draggable="false" ${canDownloadItem ? '' : 'oncontextmenu="return false;"'} />
        </div>
      `;
      this.bindExplorerEvents(ctx);
      ctx.el.lightbox.classList.add('open');
      return true;
    },

    bindWindowImageEvents(win, file, cleanPathId, ctx) {
      const img = document.getElementById(`imgExplorer-${cleanPathId}`);
      const container = document.getElementById(`imageViewerContainer-${cleanPathId}`);
      if (!img || !container) return;

      const zoomInBtn = document.getElementById(`imgZoomIn-${cleanPathId}`);
      const zoomOutBtn = document.getElementById(`imgZoomOut-${cleanPathId}`);
      const resetBtn = document.getElementById(`imgReset-${cleanPathId}`);
      const rotateBtn = document.getElementById(`imgRotate-${cleanPathId}`);
      const infoBtn = document.getElementById(`imgInfoBtn-${cleanPathId}`);
      const editBtn = document.getElementById(`imgEdit-${cleanPathId}`);

      if (zoomInBtn) zoomInBtn.onclick = () => this.adjustZoom(0.3, cleanPathId);
      if (zoomOutBtn) zoomOutBtn.onclick = () => this.adjustZoom(-0.3, cleanPathId);
      if (resetBtn) resetBtn.onclick = () => this.resetZoom(cleanPathId);
      if (rotateBtn) rotateBtn.onclick = () => this.rotateImage(cleanPathId);
      if (infoBtn) infoBtn.onclick = () => { if (window.sys && window.sys.showMetadata) window.sys.showMetadata(file); };
      if (editBtn) editBtn.onclick = () => this.openImageEditor(file, ctx);

      // Keyboard shortcut I for info
      const keyHandler = (e) => {
        if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
        if (e.key === 'i' || e.key === 'I') {
          if (win.element && win.element.classList.contains('active')) {
            if (window.sys && window.sys.showMetadata) window.sys.showMetadata(file);
          }
        }
      };
      window.addEventListener('keydown', keyHandler);

      // Pan Drag
      container.onmousedown = (e) => this.startDrag(e, cleanPathId);
      window.addEventListener('mousemove', (e) => this.doDrag(e, cleanPathId));
      window.addEventListener('mouseup', (e) => this.endDrag(e, cleanPathId));

      // Wheel Zoom
      container.onwheel = (e) => {
        e.preventDefault();
        const delta = e.deltaY < 0 ? 0.25 : -0.25;
        this.adjustZoom(delta, cleanPathId);
      };

      // Double Click Zoom
      img.ondblclick = (e) => {
        e.stopPropagation();
        if (this.zoomState.scale > 1) {
          this.resetZoom(cleanPathId);
        } else {
          this.adjustZoom(1.5, cleanPathId);
        }
      };
    },

    resetZoom(cleanPathId = null) {
      this.zoomState = {
        scale: 1,
        translateX: 0,
        translateY: 0,
        rotation: 0,
        isDragging: false,
        startX: 0,
        startY: 0
      };
      this.updateExplorerTransform(true, cleanPathId);
    },

    clampTranslate(cleanPathId = null) {
      const img = (cleanPathId && document.getElementById(`imgExplorer-${cleanPathId}`)) || document.querySelector('.webos-window.active .explorer-img') || document.getElementById('lightboxExplorerImg');
      if (!img) return;

      const { scale, rotation } = this.zoomState;
      if (scale <= 1) {
        this.zoomState.translateX = 0;
        this.zoomState.translateY = 0;
        return;
      }

      const container = (cleanPathId && document.getElementById(`imageViewerContainer-${cleanPathId}`)) || img.parentElement;
      const containerWidth = container ? container.clientWidth : window.innerWidth;
      const containerHeight = container ? container.clientHeight : window.innerHeight;

      const imgW = img.offsetWidth || containerWidth;
      const imgH = img.offsetHeight || containerHeight;
      const isRotated = (rotation % 180 !== 0);
      const effW = isRotated ? imgH : imgW;
      const effH = isRotated ? imgW : imgH;

      const scaledW = effW * scale;
      const scaledH = effH * scale;

      const maxPanX = Math.max((scaledW - containerWidth) / 2, (containerWidth * (scale - 1)) / 2, (effW * (scale - 1)) / 2) + 80;
      const maxPanY = Math.max((scaledH - containerHeight) / 2, (containerHeight * (scale - 1)) / 2, (effH * (scale - 1)) / 2) + 80;

      this.zoomState.translateX = Math.min(maxPanX, Math.max(-maxPanX, this.zoomState.translateX));
      this.zoomState.translateY = Math.min(maxPanY, Math.max(-maxPanY, this.zoomState.translateY));
    },

    adjustZoom(delta, cleanPathId = null) {
      let newScale = Math.min(Math.max(1, this.zoomState.scale + delta), 5);
      newScale = Math.round(newScale * 100) / 100;

      if (newScale === 1) {
        this.zoomState.translateX = 0;
        this.zoomState.translateY = 0;
      }

      this.zoomState.scale = newScale;
      this.clampTranslate(cleanPathId);
      this.updateExplorerTransform(true, cleanPathId);
    },

    rotateImage(cleanPathId = null) {
      this.zoomState.rotation = (this.zoomState.rotation + 90) % 360;
      this.clampTranslate(cleanPathId);
      this.updateExplorerTransform(true, cleanPathId);
    },

    zoom(params = {}, cleanPathId = null) {
      const factor = params.factor !== undefined ? Number(params.factor) : (params.scale !== undefined ? Number(params.scale) : undefined);
      if (factor !== undefined && !isNaN(factor) && factor > 0) {
        let newScale = Math.min(Math.max(0.1, factor), 10);
        newScale = Math.round(newScale * 100) / 100;
        if (newScale === 1) {
          this.zoomState.translateX = 0;
          this.zoomState.translateY = 0;
        }
        this.zoomState.scale = newScale;
        this.clampTranslate(cleanPathId);
        this.updateExplorerTransform(true, cleanPathId);
        return true;
      }
      return false;
    },

    move(params = {}, cleanPathId = null) {
      const x = params.x !== undefined ? Number(params.x) : (params.translateX !== undefined ? Number(params.translateX) : undefined);
      const y = params.y !== undefined ? Number(params.y) : (params.translateY !== undefined ? Number(params.translateY) : undefined);
      let changed = false;
      if (x !== undefined && !isNaN(x)) {
        this.zoomState.translateX = x;
        changed = true;
      }
      if (y !== undefined && !isNaN(y)) {
        this.zoomState.translateY = y;
        changed = true;
      }
      if (changed) {
        this.clampTranslate(cleanPathId);
        this.updateExplorerTransform(true, cleanPathId);
        return true;
      }
      return false;
    },

    startDrag(e, cleanPathId = null) {
      if (this.zoomState.scale <= 1) return;
      if (e.target.closest('button, input, a, .image-floating-toolbar, .webos-window-header')) return;
      e.preventDefault();

      this.zoomState.isDragging = true;
      this.zoomState.startX = e.clientX - this.zoomState.translateX;
      this.zoomState.startY = e.clientY - this.zoomState.translateY;

      const img = (cleanPathId && document.getElementById(`imgExplorer-${cleanPathId}`)) || document.querySelector('.webos-window.active .explorer-img') || document.getElementById('lightboxExplorerImg');
      if (img) img.classList.add('is-panning');
    },

    doDrag(e, cleanPathId = null) {
      if (!this.zoomState.isDragging) return;
      e.preventDefault();
      this.zoomState.translateX = e.clientX - this.zoomState.startX;
      this.zoomState.translateY = e.clientY - this.zoomState.startY;
      this.clampTranslate(cleanPathId);
      this.updateExplorerTransform(false, cleanPathId);
    },

    endDrag(e, cleanPathId = null) {
      if (!this.zoomState.isDragging) return;
      this.zoomState.isDragging = false;
      const img = (cleanPathId && document.getElementById(`imgExplorer-${cleanPathId}`)) || document.querySelector('.webos-window.active .explorer-img') || document.getElementById('lightboxExplorerImg');
      if (img) img.classList.remove('is-panning');
      this.updateExplorerTransform(true, cleanPathId);
    },

    updateExplorerTransform(withTransition = true, cleanPathId = null) {
      const img = (cleanPathId && document.getElementById(`imgExplorer-${cleanPathId}`)) || document.querySelector('.webos-window.active .explorer-img') || document.getElementById('lightboxExplorerImg');
      if (!img) return;

      img.style.transition = withTransition ? 'transform 0.25s cubic-bezier(0.2, 0, 0, 1)' : 'none';
      img.style.transform = `translate(${this.zoomState.translateX}px, ${this.zoomState.translateY}px) scale(${this.zoomState.scale}) rotate(${this.zoomState.rotation}deg)`;

      const badge = (cleanPathId && document.getElementById(`imgZoomBadge-${cleanPathId}`)) || document.querySelector('.webos-window.active [id^="imgZoomBadge"]') || document.getElementById('zoomBadge');
      if (badge) {
        badge.textContent = `${Math.round(this.zoomState.scale * 100)}%`;
      }
    },

    // -------------------------------------------------------------
    // CANVAS RETOUCHING STUDIO & CROP/FILTER ENGINE
    // -------------------------------------------------------------
    openImageEditor(file, ctx) {
      const modal = document.getElementById('imageEditorModal');
      if (!modal) return;

      this.editorState.file = file;
      const nameBadge = document.getElementById('editorImageNameBadge');
      if (nameBadge) nameBadge.textContent = file.name;

      if (!this.editorState.isInitialized) {
        this.initEditorControls(ctx);
        this.editorState.isInitialized = true;
      }

      ctx.showLoading(true);
      const img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = () => {
        ctx.showLoading(false);
        this.editorState.imageObj = img;

        // Initialize source canvas with original image resolution
        const srcCanvas = this.editorState.sourceCanvas;
        srcCanvas.width = img.naturalWidth;
        srcCanvas.height = img.naturalHeight;
        const sctx = srcCanvas.getContext('2d');
        sctx.drawImage(img, 0, 0);

        this.resetImageEditorState();
        modal.classList.add('open');
        this.renderEditorCanvas();
      };

      img.onerror = () => {
        ctx.showLoading(false);
        ctx.showToast(ctx.t('editor.load_error'), 'error');
      };

      img.src = file.file_url + (file.file_url.includes('?') ? '&' : '?') + 't=' + Date.now();
    },

    closeImageEditor() {
      const modal = document.getElementById('imageEditorModal');
      if (!modal) return;
      modal.classList.remove('open');
      this.closeSaveChoiceModal();
    },

    initEditorControls(ctx) {
      const closeBtn = document.getElementById('imageEditorCloseBtn');
      if (closeBtn) closeBtn.onclick = () => this.closeImageEditor();

      const resetAllBtn = document.getElementById('editorResetAllBtn');
      if (resetAllBtn) resetAllBtn.onclick = () => this.resetImageEditor();

      // Rotation & Flip Controls
      const rotCcwBtn = document.getElementById('editorRotateCcwBtn');
      const rotCwBtn = document.getElementById('editorRotateCwBtn');
      const flipHBtn = document.getElementById('editorFlipHBtn');
      const flipVBtn = document.getElementById('editorFlipVBtn');

      if (rotCcwBtn) rotCcwBtn.onclick = () => this.rotateEditor(-90);
      if (rotCwBtn) rotCwBtn.onclick = () => this.rotateEditor(90);
      if (flipHBtn) flipHBtn.onclick = () => this.flipEditor('h');
      if (flipVBtn) flipVBtn.onclick = () => this.flipEditor('v');

      // Crop Toggle & Apply
      const toggleCropBtn = document.getElementById('editorToggleCropBtn');
      const applyCropBtn = document.getElementById('editorApplyCropBtn');
      if (toggleCropBtn) toggleCropBtn.onclick = () => this.toggleCrop();
      if (applyCropBtn) applyCropBtn.onclick = () => this.applyCrop();

      // Crop Aspect Ratios
      const ratioBtns = document.querySelectorAll('.crop-ratio-btn');
      ratioBtns.forEach(btn => {
        btn.onclick = () => {
          ratioBtns.forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
          this.editorState.cropRatio = btn.dataset.ratio || 'free';
          if (!this.editorState.isCropping) {
            this.toggleCrop(true);
          } else {
            this.initDefaultCropBox();
            this.updateCropBoxDOM();
          }
        };
      });

      // Color Adjustments Sliders
      const setupSlider = (id, prop, unit = '%') => {
        const slider = document.getElementById(id);
        const valSpan = document.getElementById(`${id.replace('Slider', 'Val')}`);
        if (slider) {
          slider.oninput = (e) => {
            this.editorState[prop] = parseInt(e.target.value, 10);
            if (valSpan) valSpan.textContent = `${this.editorState[prop]}${unit}`;
            this.renderEditorCanvas();
          };
        }
      };

      setupSlider('editorBrightnessSlider', 'brightness');
      setupSlider('editorContrastSlider', 'contrast');
      setupSlider('editorSaturationSlider', 'saturation');

      // Quick Filter Buttons
      const filterBtns = document.querySelectorAll('.editor-filter-btn');
      filterBtns.forEach(btn => {
        btn.onclick = () => {
          filterBtns.forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
          this.editorState.filter = btn.dataset.filter || 'none';
          this.renderEditorCanvas();
        };
      });

      // Save Choice Trigger
      const openSaveChoiceBtn = document.getElementById('editorOpenSaveChoiceBtn');
      if (openSaveChoiceBtn) openSaveChoiceBtn.onclick = () => this.openSaveChoiceModal(ctx);

      const saveChoiceCloseBtn = document.getElementById('saveChoiceCloseBtn');
      const saveChoiceCancelBtn = document.getElementById('saveChoiceCancelBtn');
      if (saveChoiceCloseBtn) saveChoiceCloseBtn.onclick = () => this.closeSaveChoiceModal();
      if (saveChoiceCancelBtn) saveChoiceCancelBtn.onclick = () => this.closeSaveChoiceModal();

      const choiceModal = document.getElementById('imageSaveChoiceModal');
      if (choiceModal) {
        choiceModal.onclick = (e) => {
          if (e.target === choiceModal) this.closeSaveChoiceModal();
        };
      }

      // Save mode radio visual state
      const saveRadios = document.querySelectorAll('input[name="saveImageModeRadio"]');
      saveRadios.forEach(radio => {
        radio.onchange = () => {
          document.querySelectorAll('.save-choice-card').forEach(card => card.classList.remove('active'));
          const parentCard = radio.closest('.save-choice-card');
          if (parentCard) parentCard.classList.add('active');
        };
      });

      const saveChoiceConfirmBtn = document.getElementById('saveChoiceConfirmBtn');
      if (saveChoiceConfirmBtn) {
        saveChoiceConfirmBtn.onclick = () => {
          const radio = document.querySelector('input[name="saveImageModeRadio"]:checked');
          const saveMode = radio ? radio.value : 'copy';
          this.saveEditedImage(saveMode, ctx);
        };
      }

      // Crop Drag & Resize Interactions
      this.initCropInteractions();
    },

    resetImageEditorState() {
      this.editorState.rotation = 0;
      this.editorState.flipH = false;
      this.editorState.flipV = false;
      this.editorState.brightness = 0;
      this.editorState.contrast = 0;
      this.editorState.saturation = 0;
      this.editorState.filter = 'none';
      this.editorState.isCropping = false;
      this.editorState.cropRatio = 'free';

      const bSlider = document.getElementById('editorBrightnessSlider');
      const cSlider = document.getElementById('editorContrastSlider');
      const sSlider = document.getElementById('editorSaturationSlider');
      const bVal = document.getElementById('editorBrightnessVal');
      const cVal = document.getElementById('editorContrastVal');
      const sVal = document.getElementById('editorSaturationVal');

      if (bSlider) bSlider.value = '0';
      if (cSlider) cSlider.value = '0';
      if (sSlider) sSlider.value = '0';
      if (bVal) bVal.textContent = '0%';
      if (cVal) cVal.textContent = '0%';
      if (sVal) sVal.textContent = '0%';

      document.querySelectorAll('.editor-filter-btn').forEach(b => b.classList.toggle('active', b.dataset.filter === 'none'));
      document.querySelectorAll('.crop-ratio-btn').forEach(b => b.classList.toggle('active', b.dataset.ratio === 'free'));

      const cropBox = document.getElementById('editorCropBox');
      const toggleCropBtn = document.getElementById('editorToggleCropBtn');
      if (cropBox) cropBox.style.display = 'none';
      if (toggleCropBtn) toggleCropBtn.classList.remove('active');
    },

    resetImageEditor() {
      if (!this.editorState.imageObj) return;
      const srcCanvas = this.editorState.sourceCanvas;
      srcCanvas.width = this.editorState.imageObj.naturalWidth;
      srcCanvas.height = this.editorState.imageObj.naturalHeight;
      const sctx = srcCanvas.getContext('2d');
      sctx.drawImage(this.editorState.imageObj, 0, 0);

      this.resetImageEditorState();
      this.renderEditorCanvas();
    },

    rotateEditor(degrees) {
      this.editorState.rotation = (this.editorState.rotation + degrees + 360) % 360;
      this.renderEditorCanvas();
      if (this.editorState.isCropping) {
        this.initDefaultCropBox();
        this.updateCropBoxDOM();
      }
    },

    flipEditor(axis) {
      if (axis === 'h') this.editorState.flipH = !this.editorState.flipH;
      if (axis === 'v') this.editorState.flipV = !this.editorState.flipV;
      this.renderEditorCanvas();
    },

    toggleCrop(forceState) {
      const nextState = (forceState !== undefined) ? forceState : !this.editorState.isCropping;
      this.editorState.isCropping = nextState;
      const toggleCropBtn = document.getElementById('editorToggleCropBtn');
      const cropBox = document.getElementById('editorCropBox');
      if (toggleCropBtn) toggleCropBtn.classList.toggle('active', nextState);
      if (cropBox) cropBox.style.display = nextState ? 'block' : 'none';

      if (nextState) {
        this.initDefaultCropBox();
        this.updateCropBoxDOM();
      }
    },

    initDefaultCropBox() {
      const canvas = document.getElementById('editorCanvas');
      if (!canvas) return;

      const rect = canvas.getBoundingClientRect();
      const displayW = rect.width;
      const displayH = rect.height;

      let cropW = displayW * 0.8;
      let cropH = displayH * 0.8;

      if (this.editorState.cropRatio !== 'free') {
        const parts = this.editorState.cropRatio.split(':').map(Number);
        if (parts.length === 2) {
          const aspect = parts[0] / parts[1];
          if (cropW / cropH > aspect) {
            cropW = cropH * aspect;
          } else {
            cropH = cropW / aspect;
          }
        }
      }

      this.editorState.cropBox = {
        x: (displayW - cropW) / 2,
        y: (displayH - cropH) / 2,
        w: cropW,
        h: cropH
      };
    },

    updateCropBoxDOM() {
      const cropBox = document.getElementById('editorCropBox');
      if (!cropBox) return;
      const b = this.editorState.cropBox;
      cropBox.style.left = `${b.x}px`;
      cropBox.style.top = `${b.y}px`;
      cropBox.style.width = `${b.w}px`;
      cropBox.style.height = `${b.h}px`;
    },

    initCropInteractions() {
      const cropBox = document.getElementById('editorCropBox');
      const wrapper = document.getElementById('editorCanvasWrapper');
      if (!cropBox || !wrapper) return;

      const onPointerDown = (clientX, clientY, handle) => {
        this.editorState.isDraggingCrop = true;
        this.editorState.activeCropHandle = handle;
        this.editorState.cropDragStart = { x: clientX, y: clientY };
        this.editorState.cropBoxStart = { ...this.editorState.cropBox };
      };

      cropBox.addEventListener('mousedown', (e) => {
        e.stopPropagation();
        const handle = e.target.dataset.handle || null;
        onPointerDown(e.clientX, e.clientY, handle);
      });

      cropBox.addEventListener('touchstart', (e) => {
        if (e.touches.length === 1) {
          e.stopPropagation();
          const handle = e.target.dataset.handle || null;
          onPointerDown(e.touches[0].clientX, e.touches[0].clientY, handle);
        }
      }, { passive: false });

      const onPointerMove = (clientX, clientY) => {
        if (!this.editorState.isDraggingCrop) return;
        const canvas = document.getElementById('editorCanvas');
        if (!canvas) return;

        const maxW = canvas.getBoundingClientRect().width;
        const maxH = canvas.getBoundingClientRect().height;
        const dx = clientX - this.editorState.cropDragStart.x;
        const dy = clientY - this.editorState.cropDragStart.y;
        const start = this.editorState.cropBoxStart;
        const handle = this.editorState.activeCropHandle;
        const minSize = 30;

        let newBox = { ...start };

        if (!handle) {
          // Drag entire crop box
          newBox.x = Math.max(0, Math.min(maxW - start.w, start.x + dx));
          newBox.y = Math.max(0, Math.min(maxH - start.h, start.y + dy));
        } else {
          // Resize via handles
          if (handle.includes('e')) newBox.w = Math.max(minSize, Math.min(maxW - start.x, start.w + dx));
          if (handle.includes('s')) newBox.h = Math.max(minSize, Math.min(maxH - start.y, start.h + dy));
          if (handle.includes('w')) {
            const adjDx = Math.min(dx, start.w - minSize);
            newBox.x = Math.max(0, start.x + adjDx);
            newBox.w = start.w - (newBox.x - start.x);
          }
          if (handle.includes('n')) {
            const adjDy = Math.min(dy, start.h - minSize);
            newBox.y = Math.max(0, start.y + adjDy);
            newBox.h = start.h - (newBox.y - start.y);
          }

          // Apply aspect ratio constraint
          if (this.editorState.cropRatio !== 'free') {
            const parts = this.editorState.cropRatio.split(':').map(Number);
            if (parts.length === 2) {
              const aspect = parts[0] / parts[1];
              if (handle === 'e' || handle === 'w' || handle.includes('e') || handle.includes('w')) {
                newBox.h = newBox.w / aspect;
              } else {
                newBox.w = newBox.h * aspect;
              }
            }
          }
        }

        this.editorState.cropBox = newBox;
        this.updateCropBoxDOM();
      };

      window.addEventListener('mousemove', (e) => {
        if (this.editorState.isDraggingCrop) {
          e.preventDefault();
          onPointerMove(e.clientX, e.clientY);
        }
      });

      window.addEventListener('touchmove', (e) => {
        if (this.editorState.isDraggingCrop && e.touches.length === 1) {
          e.preventDefault();
          onPointerMove(e.touches[0].clientX, e.touches[0].clientY);
        }
      }, { passive: false });

      const onPointerUp = () => {
        this.editorState.isDraggingCrop = false;
        this.editorState.activeCropHandle = null;
      };

      window.addEventListener('mouseup', onPointerUp);
      window.addEventListener('touchend', onPointerUp);
    },

    applyCrop() {
      if (!this.editorState.isCropping) return;
      const canvas = document.getElementById('editorCanvas');
      if (!canvas) return;

      const rect = canvas.getBoundingClientRect();
      const scaleX = canvas.width / rect.width;
      const scaleY = canvas.height / rect.height;

      const box = this.editorState.cropBox;
      const cropX = Math.round(box.x * scaleX);
      const cropY = Math.round(box.y * scaleY);
      const cropW = Math.round(box.w * scaleX);
      const cropH = Math.round(box.h * scaleY);

      if (cropW <= 0 || cropH <= 0) return;

      // Extract cropped pixels from current display canvas
      const cropCanvas = document.createElement('canvas');
      cropCanvas.width = cropW;
      cropCanvas.height = cropH;
      const cctx = cropCanvas.getContext('2d');
      cctx.drawImage(canvas, cropX, cropY, cropW, cropH, 0, 0, cropW, cropH);

      // Store cropped output back into sourceCanvas
      const srcCanvas = this.editorState.sourceCanvas;
      srcCanvas.width = cropW;
      srcCanvas.height = cropH;
      const sctx = srcCanvas.getContext('2d');
      sctx.drawImage(cropCanvas, 0, 0);

      // Reset transformations
      this.editorState.rotation = 0;
      this.editorState.flipH = false;
      this.editorState.flipV = false;

      this.toggleCrop(false);
      this.renderEditorCanvas();
    },

    renderEditorCanvas() {
      const canvas = document.getElementById('editorCanvas');
      const src = this.editorState.sourceCanvas;
      if (!canvas || !src || src.width <= 0 || src.height <= 0) return;

      const rot = this.editorState.rotation;
      const isRotated90 = (rot === 90 || rot === 270);
      const destW = isRotated90 ? src.height : src.width;
      const destH = isRotated90 ? src.width : src.height;

      canvas.width = destW;
      canvas.height = destH;
      const ctx = canvas.getContext('2d');
      ctx.clearRect(0, 0, destW, destH);

      ctx.save();
      ctx.translate(destW / 2, destH / 2);
      ctx.rotate((rot * Math.PI) / 180);
      ctx.scale(this.editorState.flipH ? -1 : 1, this.editorState.flipV ? -1 : 1);

      // Build CSS filter string for canvas draw
      const b = 100 + this.editorState.brightness;
      const c = 100 + this.editorState.contrast;
      const s = 100 + this.editorState.saturation;
      let filterStr = `brightness(${b}%) contrast(${c}%) saturate(${s}%)`;

      if (this.editorState.filter === 'grayscale') filterStr += ' grayscale(100%)';
      if (this.editorState.filter === 'sepia') filterStr += ' sepia(85%)';
      if (this.editorState.filter === 'warm') filterStr += ' sepia(35%) saturate(140%)';
      if (this.editorState.filter === 'invert') filterStr += ' invert(100%)';

      ctx.filter = filterStr;
      ctx.drawImage(src, -src.width / 2, -src.height / 2);
      ctx.restore();

      const dimBadge = document.getElementById('editorImageDimBadge');
      if (dimBadge) {
        dimBadge.textContent = `${destW} × ${destH} px`;
      }
    },

    openSaveChoiceModal(ctx) {
      const choiceModal = document.getElementById('imageSaveChoiceModal');
      if (!choiceModal) return;

      const file = this.editorState.file;
      const previewCopy = document.getElementById('saveChoiceCopyNamePreview');
      const previewOverwrite = document.getElementById('saveChoiceOverwriteNamePreview');

      if (file) {
        const parts = file.name.split('.');
        const ext = parts.length > 1 ? '.' + parts.pop() : '';
        const base = parts.join('.');
        const cleanBase = base.replace(/_edited(_\d+)?$/i, '');
        if (previewCopy) previewCopy.textContent = `${cleanBase}_edited${ext}`;
        if (previewOverwrite) previewOverwrite.textContent = file.name;
      }

      choiceModal.classList.add('open');
    },

    closeSaveChoiceModal() {
      const choiceModal = document.getElementById('imageSaveChoiceModal');
      if (!choiceModal) return;
      choiceModal.classList.remove('open');
    },

    async saveEditedImage(saveMode, ctx) {
      const canvas = document.getElementById('editorCanvas');
      const file = this.editorState.file;
      if (!canvas || !file) return;

      const currentCtx = ctx || this.currentCtx || window.explorerApp || window.galleryApp;
      const csrfToken = (currentCtx && currentCtx.state && currentCtx.state.csrfToken)
        || (typeof window !== 'undefined' && window.CSRF_TOKEN)
        || (typeof window !== 'undefined' && window.ATELIER_CSRF_TOKEN)
        || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || (window.explorerApp && window.explorerApp.state && window.explorerApp.state.csrfToken)
        || (window.galleryApp && window.galleryApp.state && window.galleryApp.state.csrfToken)
        || '';

      if (currentCtx && typeof currentCtx.showLoading === 'function') {
        currentCtx.showLoading(true);
      }

      try {
        const ext = (file.extension || 'jpg').toLowerCase();
        const mime = (ext === 'png') ? 'image/png' : (ext === 'webp' ? 'image/webp' : 'image/jpeg');
        const quality = (mime === 'image/png') ? undefined : 0.92;
        const dataUrl = canvas.toDataURL(mime, quality);

        const json = await window.sys.api.post('edit_image', {
          target_path: file.path,
          save_mode: saveMode,
          image_data: dataUrl
        });

        if (currentCtx && typeof currentCtx.showLoading === 'function') {
          currentCtx.showLoading(false);
        }

        if (json.success) {
          this.closeSaveChoiceModal();
          this.closeImageEditor();
          if (currentCtx && typeof currentCtx.showToast === 'function') {
            currentCtx.showToast(json.message || 'Image enregistrée avec succès !', 'success');
          }

          // Reload gallery directory to display new/updated image
          if (currentCtx && typeof currentCtx.loadDirectory === 'function') {
            await currentCtx.loadDirectory(currentCtx.state.currentPath);
          }

          // If lightbox is open, refresh preview
          if (ctx.state.lightboxIndex !== null) {
            if (saveMode === 'overwrite') {
              ctx.openLightbox(ctx.state.lightboxIndex);
            } else {
              const copyIdx = ctx.state.filteredFiles.findIndex(f => f.name === json.file_name);
              if (copyIdx !== -1) {
                ctx.openLightbox(copyIdx);
              }
            }
          }
        } else {
          ctx.showToast('⚠️ ' + (json.error || 'Erreur lors de la sauvegarde.'), 'error');
        }
      } catch (err) {
        ctx.showLoading(false);
        ctx.showToast('⚠️ Erreur réseau lors de la sauvegarde : ' + err.message, 'error');
      }
    },

    handleCommand(command, params = {}, winId = null) {
      let cleanPathId = null;
      if (winId && typeof winId === 'string' && winId.startsWith('image-')) {
        cleanPathId = winId.replace('image-', '');
      }
      switch (command) {
        case 'zoom':
          return this.zoom(params, cleanPathId);
        case 'move':
          return this.move(params, cleanPathId);
        case 'zoomIn':
          this.adjustZoom(params.delta || 0.3, cleanPathId);
          return true;
        case 'zoomOut':
          this.adjustZoom(-(params.delta || 0.3), cleanPathId);
          return true;
        case 'resetZoom':
          this.resetZoom(cleanPathId);
          return true;
        case 'rotate':
          this.rotateImage(cleanPathId);
          return true;
        case 'next':
          if (this.currentCtx && typeof this.currentCtx.lightboxNext === 'function') {
            this.currentCtx.lightboxNext();
            return true;
          }
          return false;
        case 'prev':
          if (this.currentCtx && typeof this.currentCtx.lightboxPrev === 'function') {
            this.currentCtx.lightboxPrev();
            return true;
          }
          return false;
        case 'showImage':
          if (params.file) {
            return this.open(params.file, params, this.currentCtx);
          }
          return false;
        default:
          return false;
      }
    },

    // -------------------------------------------------------------------------
    // UNIVERSAL AI AGENT CONTRACT (Phase I — Lot 0.B Compagnon-First)
    // -------------------------------------------------------------------------
    isWindowOpen() {
      return (this.instances && this.instances.size > 0) || Boolean(this.currentFile);
    },

    _resolveAgentInstance(winId = null) {
      if (winId && this.instances && this.instances.has(winId)) {
        return this.instances.get(winId);
      }
      const wm = window.WindowManager;
      if (wm && wm.activeWindowId && this.instances && this.instances.has(wm.activeWindowId)) {
        return this.instances.get(wm.activeWindowId);
      }
      if (this.instances && this.instances.size > 0) {
        return Array.from(this.instances.values()).pop();
      }
      if (this.currentFile) {
        return {
          winId: null,
          win: null,
          cleanPathId: null,
          file: this.currentFile,
          filesList: (this.currentCtx && this.currentCtx.state && Array.isArray(this.currentCtx.state.filteredFiles))
            ? this.currentCtx.state.filteredFiles
            : [this.currentFile],
          index: this.currentIndex || 0,
          ctx: this.currentCtx
        };
      }
      return null;
    },

    _showCompanionBanner(inst, msg) {
      const clean = String(msg || '').trim();
      if (!clean || !inst) return;
      const host = (inst.cleanPathId && document.getElementById(`imgWinContent-${inst.cleanPathId}`))
        || (inst.win && inst.win.element ? inst.win.element.querySelector('.window-content') : null);
      if (!host) return;
      let bar = host.querySelector('.img-companion-banner');
      if (!bar) {
        bar = document.createElement('div');
        bar.className = 'img-companion-banner';
        bar.style.cssText = 'position:absolute;top:0;left:0;right:0;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 12px;font-size:0.78rem;background:rgba(15,23,42,0.88);backdrop-filter:blur(10px);border-bottom:1px solid rgba(99,102,241,0.45);color:#f8fafc;';
        host.appendChild(bar);
      }
      bar.innerHTML = '';
      const span = document.createElement('span');
      span.textContent = `✨ ${clean}`;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = '✕';
      btn.style.cssText = 'background:transparent;border:none;color:inherit;cursor:pointer;font-size:0.78rem;opacity:0.75;';
      btn.onclick = () => bar.remove();
      bar.appendChild(span);
      bar.appendChild(btn);
    },

    _getAlbumImages(inst) {
      const raw = (inst && Array.isArray(inst.filesList) && inst.filesList.length > 0)
        ? inst.filesList
        : ((inst && inst.ctx && inst.ctx.state && Array.isArray(inst.ctx.state.filteredFiles)) ? inst.ctx.state.filteredFiles : []);
      return raw.filter((f) => f && (f.category === 'image' || this.extensions.includes(String(f.extension || '').toLowerCase())));
    },

    getAgentContext() {
      const winId = arguments.length > 0 ? arguments[0] : null;
      const inst = this._resolveAgentInstance(winId);
      if (!inst || !inst.file) return null;
      const f = inst.file;
      const album = this._getAlbumImages(inst);
      const albumIdx = Math.max(0, album.findIndex((x) => x.path === f.path));
      const imgEl = (inst.cleanPathId && document.getElementById(`imgExplorer-${inst.cleanPathId}`)) || null;
      const ext = String(f.extension || (f.name && f.name.split('.').pop()) || '').toLowerCase();
      return {
        window_id: inst.winId || null,
        file_name: f.name || '',
        file_path: f.path || '',
        extension: ext,
        is_svg: ext === 'svg',
        album_index: albumIdx + 1,
        album_total: Math.max(1, album.length),
        scale: Number((this.zoomState.scale || 1).toFixed(2)),
        rotation: this.zoomState.rotation || 0,
        caption: f.comment || '',
        dimensions: imgEl && imgEl.naturalWidth ? { width: imgEl.naturalWidth, height: imgEl.naturalHeight } : null,
        exif: f.exif || null
      };
    },

    getAgentTools() {
      return [
        {
          name: 'get_state',
          description: 'Reads active Image Viewer state (filename, VFS path, zoom, rotation, EXIF, dimensions, caption, and surrounding album photos with short IDs i1..iN).',
          risk: 'read',
          parameters: { type: 'object', properties: {} }
        },
        {
          name: 'inspect_current',
          description: 'Captures the currently displayed raster image for direct multimodal Vision inspection (resizes up to 1024px; rejects SVG).',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              max_dim: { type: 'integer', description: 'Optional max dimension in pixels (256-1024, default 1024)' }
            }
          }
        },
        {
          name: 'navigate',
          description: 'Switches the displayed photo in the album (next, prev, or goto by 1-based index, short ID "i3", or filename).',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              action: { type: 'string', enum: ['next', 'prev', 'goto'], description: 'Navigation direction or goto' },
              target: { type: 'string', description: 'When action=goto: 1-based index ("3"), ID ("i3"), or filename' },
              commentary: { type: 'string', description: 'Optional short note displayed inside Image Viewer' }
            },
            required: ['action']
          }
        },
        {
          name: 'edit_image',
          description: 'Transforms the viewed image (rotate, zoom_in, zoom_out, zoom, reset, open_editor, or apply CSS preview filter: none|grayscale|sepia|invert|vintage).',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              action: { type: 'string', enum: ['rotate', 'zoom_in', 'zoom_out', 'zoom', 'reset', 'open_editor', 'apply_filter'] },
              factor: { type: 'number', description: 'Zoom scale factor when action=zoom (0.5 to 5)' },
              filter: { type: 'string', enum: ['none', 'grayscale', 'sepia', 'invert', 'vintage'], description: 'Preview filter when action=apply_filter' },
              commentary: { type: 'string', description: 'Optional short note displayed inside Image Viewer' }
            },
            required: ['action']
          }
        },
        {
          name: 'set_caption',
          description: 'Saves a caption (.comment) and/or tags on the currently viewed image in VFS (requires HITL approval).',
          risk: 'mutate_fs',
          parameters: {
            type: 'object',
            properties: {
              caption: { type: 'string', description: 'Caption text to save in .comment' },
              tags: { type: 'array', items: { type: 'string' }, description: 'Optional list of tags to attach to this image' },
              commentary: { type: 'string', description: 'Optional short confirmation note shown in Image Viewer' }
            }
          }
        }
      ];
    },

    async executeAgentTool(name, args = {}, ctx = {}) {
      const targetWinId = (args && args.window_id) || (ctx && ctx.windowId) || null;
      const inst = this._resolveAgentInstance(targetWinId);
      if (!inst || !inst.file) return { success: false, error: 'No open Image Viewer window.' };

      const showNote = () => {
        if (args && args.commentary) this._showCompanionBanner(inst, args.commentary);
      };

      if (name === 'get_state') {
        const album = this._getAlbumImages(inst);
        return Object.assign({
          success: true,
          album_items: album.slice(0, 30).map((f, idx) => ({ id: `i${idx + 1}`, name: f.name, path: f.path }))
        }, this.getAgentContext(inst.winId));
      }

      if (name === 'inspect_current') {
        const ext = String(inst.file.extension || (inst.file.name && inst.file.name.split('.').pop()) || '').toLowerCase();
        if (ext === 'svg') {
          return { success: false, rejected: true, error: 'SVG images are vector markup; inspect via vfs_read_text instead of raster Vision.' };
        }
        const maxDim = Math.max(256, Math.min(1024, parseInt(args.max_dim, 10) || 1024));
        const imgEl = (inst.cleanPathId && document.getElementById(`imgExplorer-${inst.cleanPathId}`)) || null;
        if (imgEl && imgEl.complete && imgEl.naturalWidth > 0 && typeof document !== 'undefined') {
          try {
            const scale = Math.min(1, maxDim / Math.max(imgEl.naturalWidth, imgEl.naturalHeight));
            const w = Math.max(1, Math.round(imgEl.naturalWidth * scale));
            const h = Math.max(1, Math.round(imgEl.naturalHeight * scale));
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const c2d = canvas.getContext('2d');
            c2d.drawImage(imgEl, 0, 0, w, h);
            const dataUrl = canvas.toDataURL('image/jpeg', 0.85);
            const b64 = dataUrl.split(',')[1] || '';
            return {
              success: true,
              file_path: inst.file.path,
              width: w,
              height: h,
              _vision_image: { mime_type: 'image/jpeg', data: b64, label: inst.file.name }
            };
          } catch (_e) {}
        }
        // Fallback to vfs_view_image tool if image element isn't rendered in canvas-readable form
        if (window.sys && window.sys.agentTools && typeof window.sys.agentTools.executeTool === 'function') {
          return await window.sys.agentTools.executeTool('vfs_view_image', { path: inst.file.path, max_dim: maxDim }, { autonomyLevel: 'read_only', allowVision: true });
        }
        return { success: false, error: 'Unable to capture image for visual inspection.' };
      }

      if (name === 'navigate') {
        const album = this._getAlbumImages(inst);
        if (album.length === 0) return { success: false, rejected: true, error: 'Album contains no navigable images.' };
        const curIdx = Math.max(0, album.findIndex((x) => x.path === inst.file.path));
        const act = String(args.action || '').toLowerCase();
        let nextIdx = curIdx;
        if (act === 'next') nextIdx = (curIdx + 1) % album.length;
        else if (act === 'prev') nextIdx = (curIdx - 1 + album.length) % album.length;
        else if (act === 'goto') {
          const ref = String(args.target || '').trim().toLowerCase();
          const idMatch = /^i?(\d+)$/i.exec(ref);
          if (idMatch) {
            const parsed = parseInt(idMatch[1], 10) - 1;
            if (parsed < 0 || parsed >= album.length) {
              return { success: false, rejected: true, error: `Index out of range (1..${album.length}).` };
            }
            nextIdx = parsed;
          } else {
            const byName = album.findIndex((f) => String(f.name || '').toLowerCase() === ref || String(f.name || '').toLowerCase().includes(ref));
            if (byName < 0) {
              return { success: false, rejected: true, error: `Image '${args.target || ''}' not found in album.`, valid_items: album.slice(0, 15).map((f, i) => ({ id: `i${i + 1}`, name: f.name })) };
            }
            nextIdx = byName;
          }
        } else {
          return { success: false, rejected: true, error: 'Action must be next, prev, or goto.' };
        }
        const nextFile = album[nextIdx];
        this.open(nextFile, { index: nextIdx }, inst.ctx || this.currentCtx);
        const newInst = this._resolveAgentInstance();
        if (args.commentary && newInst) this._showCompanionBanner(newInst, args.commentary);
        return { success: true, album_index: nextIdx + 1, album_total: album.length, file_name: nextFile.name, file_path: nextFile.path };
      }

      if (name === 'edit_image') {
        const act = String(args.action || '').toLowerCase();
        const cid = inst.cleanPathId || null;
        if (act === 'rotate') this.rotateImage(cid);
        else if (act === 'zoom_in') this.adjustZoom(0.35, cid);
        else if (act === 'zoom_out') this.adjustZoom(-0.35, cid);
        else if (act === 'zoom') {
          const f = Number(args.factor);
          if (!Number.isFinite(f) || f < 0.25 || f > 6) return { success: false, rejected: true, error: 'Zoom factor must be between 0.25 and 6.' };
          this.zoom({ factor: f }, cid);
        } else if (act === 'reset') {
          this.resetZoom(cid);
          const imgEl = cid && document.getElementById(`imgExplorer-${cid}`);
          if (imgEl) imgEl.style.filter = '';
        } else if (act === 'open_editor') {
          if (typeof this.openImageEditor === 'function') this.openImageEditor(inst.file, inst.ctx || this.currentCtx);
        } else if (act === 'apply_filter') {
          const fltMap = {
            none: '',
            grayscale: 'grayscale(100%)',
            sepia: 'sepia(80%)',
            invert: 'invert(100%)',
            vintage: 'sepia(45%) contrast(110%) saturate(85%)'
          };
          const flt = String(args.filter || 'none').toLowerCase();
          if (!(flt in fltMap)) return { success: false, rejected: true, error: 'Filter must be none, grayscale, sepia, invert, or vintage.' };
          const imgEl = cid && document.getElementById(`imgExplorer-${cid}`);
          if (imgEl) imgEl.style.filter = fltMap[flt];
        } else {
          return { success: false, rejected: true, error: `Unsupported edit_image action '${act}'.` };
        }
        showNote();
        return { success: true, action: act, scale: this.zoomState.scale, rotation: this.zoomState.rotation };
      }

      if (name === 'set_caption') {
        const api = ctx.api || (window.sys && window.sys.api);
        if (!api) return { success: false, error: 'Syscall API unavailable.' };
        const fullPath = String(inst.file.path || '').replace(/\\/g, '/').replace(/^\/+/, '');
        const slash = fullPath.lastIndexOf('/');
        const dir = slash >= 0 ? fullPath.slice(0, slash) : '';
        const filename = slash >= 0 ? fullPath.slice(slash + 1) : fullPath;
        const results = { success: true, file_path: fullPath };

        if (args.caption !== undefined) {
          const cap = String(args.caption);
          const cRes = await api.post('save_comment', { dir, filename, comment: cap });
          if (!cRes || !cRes.success) {
            return { success: false, error: (cRes && cRes.error) || 'Failed to save caption.' };
          }
          inst.file.comment = cap;
          results.caption = cap;
        }
        if (Array.isArray(args.tags)) {
          const cleanTags = args.tags.map((t) => String(t || '').trim()).filter(Boolean).slice(0, 20);
          const tRes = await api.post('set_item_tags', { path: fullPath, tags: cleanTags });
          if (!tRes || !tRes.success) {
            return { success: false, error: (tRes && tRes.error) || 'Failed to update tags.' };
          }
          results.tags = cleanTags;
        }
        showNote();
        return results;
      }

      return { success: false, error: `Unknown image-viewer tool '${name}'.` };
    }
  };

  window.ImageViewerApp = ImageViewerPlugin;
  window.imageViewerApp = ImageViewerPlugin;

  if (window.MediaViewerRegistry) {
    window.MediaViewerRegistry.register(ImageViewerPlugin);
  }

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('image-viewer', ImageViewerPlugin);
  }
})(window);
