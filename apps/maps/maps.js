/**
 * Atelier by GallusTech - Maps & GPS Route Explorer App (Multi-Instance)
 * Modular WebOS Map Application with Leaflet, Multi-layer Tiles, Chronological Trajectory & Smart Timeline AI Deduction.
 * Supports concurrent multi-instances to compare trajectories from multiple folders side-by-side.
 */
(function (window) {
  'use strict';
  const document = window.document;

  class MapsInstance {
    constructor(app, id, options = {}) {
      this.app = app;
      this.id = id;
      this.winId = `maps-${id}`;
      this.options = options;

      this.currentFiles = Array.isArray(options.files) ? [...options.files] : [];
      this.currentPath = options.currentPath || '';
      this.focusPath = options.focusPath || (options.file ? options.file.path : null);
      this.mode = (options.singleItem === true || (!!options.file && !options.files)) ? 'single' : 'folder';
      this.singleFile = options.file || (this.focusPath ? this.currentFiles.find(f => f.path === this.focusPath) : null);

      const optLat = (options.lat !== undefined && options.lat !== null && options.lat !== '') ? Number(options.lat) : undefined;
      const rawLng = (options.lng !== undefined && options.lng !== null && options.lng !== '')
        ? options.lng
        : ((options.lon !== undefined && options.lon !== null && options.lon !== '') ? options.lon : undefined);
      const optLng = rawLng !== undefined ? Number(rawLng) : undefined;
      const optZoom = (options.zoom !== undefined && options.zoom !== null && options.zoom !== '' && !isNaN(Number(options.zoom)))
        ? Number(options.zoom)
        : undefined;

      this.initialCenter = (optLat !== undefined && optLng !== undefined && !isNaN(optLat) && !isNaN(optLng))
        ? { lat: optLat, lng: optLng, zoom: (optZoom !== undefined ? optZoom : 13) }
        : null;

      this.isSmartGpsEnabled = true;
      this.isRouteVisible = true;
      this.currentLayer = 'streets';
      this.leafletMap = null;
      this.markersLayer = null;
      this.routeLayer = null;
      this.tileLayers = {};
      this.win = null;

      this.initWindow();
    }

    t(key, replacements = {}) {
      return this.app.t(key, replacements);
    }

    escapeHtml(str) {
      return this.app.escapeHtml(str);
    }

    initWindow() {
      const baseAppTitle = (window.sys && window.sys.appManager)
        ? window.sys.appManager.getAppTitle('maps')
        : (this.t('map.title'));

      let displayTitle = baseAppTitle;
      if (this.mode === 'single' && this.singleFile) {
        displayTitle = `${baseAppTitle} : ${this.singleFile.name}`;
      } else if (this.currentPath) {
        const folderName = this.currentPath.split('/').filter(Boolean).pop() || this.currentPath;
        displayTitle = `${baseAppTitle} : ${folderName}`;
      } else if (this.id > 1) {
        displayTitle = `${baseAppTitle} #${this.id}`;
      }

      const fileName = (this.mode === 'single' && this.singleFile) ? this.singleFile.name : '';
      const defaultW = Math.min(1080, Math.max(540, Math.round(window.innerWidth * 0.85)));
      const defaultH = Math.min(740, Math.max(400, Math.round(window.innerHeight * 0.80)));

      const bodyHtml = `
        <div class="webos-map-window" id="mapWin-${this.id}">
          <div class="map-toolbar-inner">
            <div class="map-title-group">
              <div class="map-title-text" id="mapsWinTitleText-${this.id}">🗺️ ${this.escapeHtml(displayTitle)}</div>
              <span id="mapsWinCountBadge-${this.id}" class="map-count-badge">Calcul en cours...</span>
            </div>
            <div class="map-controls-group" id="mapsWinControlsGroup-${this.id}">
              <div class="map-layer-selector">
                <button type="button" class="map-layer-btn active" data-layer="streets" title="${this.escapeHtml(this.t('map.layer_streets'))}">🗺️ Rues</button>
                <button type="button" class="map-layer-btn" data-layer="dark" title="${this.escapeHtml(this.t('map.layer_dark'))}">🌙 Sombre</button>
                <button type="button" class="map-layer-btn" data-layer="satellite" title="${this.escapeHtml(this.t('map.layer_satellite'))}">🛰️ Satellite</button>
              </div>
              <button type="button" id="mapsWinSmartGpsBtn-${this.id}" class="map-ctrl-btn active" style="${this.mode === 'single' ? 'display:none;' : ''}" title="${this.escapeHtml(this.t('map.smart_deduction'))}">
                <span>${this.escapeHtml(this.t('map.smart_deduction'))}</span> (<span id="mapsWinSmartCount-${this.id}">0</span>)
              </button>
              <button type="button" id="mapsWinRouteBtn-${this.id}" class="map-ctrl-btn active" style="${this.mode === 'single' ? 'display:none;' : ''}" title="${this.escapeHtml(this.t('map.route'))}">
                〰️ ${this.escapeHtml(this.t('map.route'))}
              </button>
              <button type="button" id="mapsWinShowAllBtn-${this.id}" class="map-ctrl-btn" style="${this.mode === 'single' && this.currentFiles.length > 1 ? '' : 'display:none;'}" title="Afficher l'ensemble des photos géolocalisées du dossier">
                📁 Voir tout le dossier
              </button>
              <button type="button" id="mapsWinRecenterBtn-${this.id}" class="map-ctrl-btn" title="${this.escapeHtml(this.t('map.recenter'))}">
                🎯 ${this.escapeHtml(this.t('map.recenter'))}
              </button>

            </div>
          </div>
          <div id="webosLeafletCanvas-${this.id}" class="map-canvas-container" style="width:100%;height:100%;flex:1;position:relative;background:#0f172a;"></div>
        </div>
      `;

      if (!window.WindowManager) return;

      this.win = window.WindowManager.createWindow({
        id: this.winId,
        appId: 'maps',
        appName: baseAppTitle,
        fileName: fileName,
        title: displayTitle,
        icon: '🗺️',
        width: defaultW,
        height: defaultH,
        content: bodyHtml,
        onFocus: () => {
          this.app.setActiveInstance(this);
          if (this.leafletMap) {
            setTimeout(() => this.leafletMap.invalidateSize(), 50);
          }
        },
        onResize: () => {
          if (this.leafletMap) this.leafletMap.invalidateSize();
        },
        onMaximize: () => {
          if (this.leafletMap) setTimeout(() => this.leafletMap.invalidateSize(), 150);
        },
        onClose: () => {
          this.destroy();
        }
      });

      // If no files passed (e.g. launched from Desktop), load gallery files asynchronously
      if (this.currentFiles.length === 0 && !this.singleFile) {
        this.loadGalleryFiles();
      } else {
        setTimeout(() => {
          this.initMapCanvas();
          this.renderMapContent();
          this.bindWindowControls();
        }, 60);
      }
    }

    async loadGalleryFiles() {
      try {
        const json = await window.sys.api.get('', { dir: this.currentPath, _t: Date.now() });
        if (json && json.success && Array.isArray(json.files)) {
          this.currentFiles = json.files;
        }
      } catch (e) {
        console.error('[MapsInstance] Failed to load files:', e);
      }
      setTimeout(() => {
        this.initMapCanvas();
        this.renderMapContent();
        this.bindWindowControls();
      }, 60);
    }

    destroy() {
      if (this.leafletMap) {
        this.leafletMap.remove();
        this.leafletMap = null;
      }
      this.app.instances.delete(this.id);
      if (this.app.activeInstance === this) {
        this.app.activeInstance = null;
        const remaining = Array.from(this.app.instances.values());
        if (remaining.length > 0) {
          this.app.setActiveInstance(remaining[remaining.length - 1]);
        }
      }
    }

    switchToFolderMode() {
      this.mode = 'folder';
      this.focusPath = null;
      this.singleFile = null;

      const baseAppTitle = (window.sys && window.sys.appManager)
        ? window.sys.appManager.getAppTitle('maps')
        : (this.t('map.title'));

      let displayTitle = baseAppTitle;
      if (this.currentPath) {
        const folderName = this.currentPath.split('/').filter(Boolean).pop() || this.currentPath;
        displayTitle = `${baseAppTitle} : ${folderName}`;
      } else if (this.id > 1) {
        displayTitle = `${baseAppTitle} #${this.id}`;
      }

      window.WindowManager.setTitle(this.winId, displayTitle);
      const titleTextEl = document.getElementById(`mapsWinTitleText-${this.id}`);
      if (titleTextEl) titleTextEl.textContent = `🗺️ ${displayTitle}`;

      const smartBtn = document.getElementById(`mapsWinSmartGpsBtn-${this.id}`);
      const routeBtn = document.getElementById(`mapsWinRouteBtn-${this.id}`);
      const showAllBtn = document.getElementById(`mapsWinShowAllBtn-${this.id}`);
      if (smartBtn) smartBtn.style.display = '';
      if (routeBtn) routeBtn.style.display = '';
      if (showAllBtn) showAllBtn.style.display = 'none';

      this.renderMapContent();
      this.app.updateMenuBarForActiveInstance();
    }

    initMapCanvas() {
      const container = document.getElementById(`webosLeafletCanvas-${this.id}`);
      if (!container || !window.L) return;

      if (this.leafletMap) {
        this.leafletMap.remove();
        this.leafletMap = null;
      }

      this.tileLayers = {
        streets: window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 19,
          attribution: '&copy; OpenStreetMap contributors'
        }),
        dark: window.L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
          maxZoom: 19,
          attribution: '&copy; CARTO &copy; OpenStreetMap'
        }),
        satellite: window.L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
          maxZoom: 19,
          attribution: '&copy; Esri World Imagery'
        })
      };

      const initialLayer = this.tileLayers[this.currentLayer] || this.tileLayers.streets;
      const defaultCenter = this.initialCenter
        ? [this.initialCenter.lat, this.initialCenter.lng]
        : [46.603354, 1.888334];
      const defaultZoom = this.initialCenter
        ? this.initialCenter.zoom
        : 5;

      this.leafletMap = window.L.map(container, {
        center: defaultCenter,
        zoom: defaultZoom,
        layers: [initialLayer],
        zoomControl: true
      });

      this.markersLayer = (typeof window.L.markerClusterGroup === 'function')
        ? window.L.markerClusterGroup({
          maxClusterRadius: 40,
          spiderfyOnMaxZoom: true,
          showCoverageOnHover: false
        })
        : window.L.featureGroup();

      this.leafletMap.addLayer(this.markersLayer);
    }

    setTileLayer(layerName) {
      if (!this.leafletMap || !this.tileLayers[layerName]) return;
      Object.values(this.tileLayers).forEach(layer => {
        if (this.leafletMap.hasLayer(layer)) this.leafletMap.removeLayer(layer);
      });
      this.tileLayers[layerName].addTo(this.leafletMap);
      this.currentLayer = layerName;

      const root = this.win ? this.win.element : document;
      if (root) {
        root.querySelectorAll('.map-layer-btn').forEach(btn => {
          btn.classList.toggle('active', btn.dataset.layer === layerName);
        });
      }
    }

    toggleSmartGps() {
      this.isSmartGpsEnabled = !this.isSmartGpsEnabled;
      const btn = document.getElementById(`mapsWinSmartGpsBtn-${this.id}`);
      if (btn) btn.classList.toggle('active', this.isSmartGpsEnabled);
      this.renderMapContent();
      this.app.updateMenuBarForActiveInstance();
    }

    toggleRoute() {
      this.isRouteVisible = !this.isRouteVisible;
      const btn = document.getElementById(`mapsWinRouteBtn-${this.id}`);
      if (btn) btn.classList.toggle('active', this.isRouteVisible);
      if (this.routeLayer && this.leafletMap) {
        if (this.isRouteVisible) {
          this.routeLayer.addTo(this.leafletMap);
        } else {
          this.leafletMap.removeLayer(this.routeLayer);
        }
      }
      this.app.updateMenuBarForActiveInstance();
    }

    recenterMap() {
      if (!this.leafletMap || !this.markersLayer) return;
      const bounds = this.markersLayer.getBounds();
      if (bounds && bounds.isValid()) {
        this.leafletMap.fitBounds(bounds, { padding: [40, 40] });
      } else if (this.initialCenter) {
        this.leafletMap.setView([this.initialCenter.lat, this.initialCenter.lng], this.initialCenter.zoom);
      }
    }

    moveTo(params = {}) {
      if (!this.leafletMap) return false;
      const lat = params.lat !== undefined ? Number(params.lat) : undefined;
      const lng = (params.lng !== undefined ? params.lng : params.lon) !== undefined
        ? Number(params.lng !== undefined ? params.lng : params.lon)
        : undefined;
      const currentZoom = typeof this.leafletMap.getZoom === 'function' ? this.leafletMap.getZoom() : 13;
      const zoom = (params.zoom !== undefined && !isNaN(Number(params.zoom))) ? Number(params.zoom) : currentZoom;

      if (lat !== undefined && lng !== undefined && !isNaN(lat) && !isNaN(lng)) {
        if (params.animate !== false && typeof this.leafletMap.flyTo === 'function') {
          this.leafletMap.flyTo([lat, lng], zoom, { duration: 1.5 });
        } else if (typeof this.leafletMap.setView === 'function') {
          this.leafletMap.setView([lat, lng], zoom);
        }
        return true;
      }
      return false;
    }

    whereIam() {
      if (!this.leafletMap) return null;
      const center = typeof this.leafletMap.getCenter === 'function' ? this.leafletMap.getCenter() : null;
      const zoom = typeof this.leafletMap.getZoom === 'function' ? this.leafletMap.getZoom() : 13;
      const lat = center ? parseFloat(center.lat.toFixed(6)) : 0;
      const lng = center ? parseFloat(center.lng.toFixed(6)) : 0;
      return {
        lat,
        lon: lng,
        lng,
        zoom
      };
    }

    renderMapContent() {
      if (!this.leafletMap || !this.markersLayer) return;

      const allMapped = this.app.computeSmartGpsLocations(this.currentFiles, this.isSmartGpsEnabled);
      let mapped = allMapped;

      // In Single Item Mode, filter down to the single photo
      if (this.mode === 'single' && this.focusPath) {
        mapped = allMapped.filter(i => i.file.path === this.focusPath);
        // Fallback: If not in allMapped but singleFile has direct GPS coordinates
        if (mapped.length === 0 && this.singleFile && this.singleFile.exif?.gps?.lat && this.singleFile.exif?.gps?.lng) {
          mapped = [{
            file: this.singleFile,
            gps_source: 'native',
            lat: this.singleFile.exif.gps.lat,
            lng: this.singleFile.exif.gps.lng,
            time: (this.singleFile.effective_mtime || this.singleFile.mtime || 0) * 1000
          }];
        }
      }

      const nativeCount = mapped.filter(i => i.gps_source === 'native').length;
      const magicCount = mapped.filter(i => i.gps_source !== 'native').length;

      const badgeEl = document.getElementById(`mapsWinCountBadge-${this.id}`);
      if (badgeEl) {
        if (this.mode === 'single') {
          badgeEl.textContent = magicCount > 0 ? '✨ 1 photo (position estimée)' : '📍 1 photo géolocalisée';
        } else {
          const extra = magicCount > 0 ? ` + ${magicCount} estimée(s)` : '';
          badgeEl.textContent = `${nativeCount}${extra} photo(s) géolocalisée(s)`;
        }
      }

      const smartCountEl = document.getElementById(`mapsWinSmartCount-${this.id}`);
      if (smartCountEl) smartCountEl.textContent = magicCount;

      this.markersLayer.clearLayers();
      if (this.routeLayer && this.leafletMap) {
        this.leafletMap.removeLayer(this.routeLayer);
        this.routeLayer = null;
      }

      if (mapped.length === 0) return;

      const latLngs = [];
      let focusMarker = null;

      mapped.forEach(item => {
        const file = item.file;
        const lat = item.lat;
        const lng = item.lng;
        latLngs.push([lat, lng]);

        const isFocused = this.focusPath === file.path;
        const isMagic = item.gps_source !== 'native';

        const markerClass = `marker-bubble ${(isFocused || this.mode === 'single') ? 'highlight' : ''} ${isMagic ? 'magic' : ''}`;
        const sparkle = isMagic ? `<div class="marker-magic-sparkle" title="Position déduite par horodatage">✨</div>` : '';
        const pointer = isMagic ? `marker-pointer magic-pointer` : `marker-pointer`;

        const rawImgSrc = String(file.thumb_url || file.file_url || '');
        const safeImgSrc = /^\s*(?:javascript|vbscript|data):/i.test(rawImgSrc) ? '' : this.escapeHtml(rawImgSrc);

        const markerIcon = window.L.divIcon({
          className: 'custom-map-marker',
          html: `
            <div class="${markerClass}">
              <img src="${safeImgSrc}" alt="${this.escapeHtml(file.name)}" loading="lazy" />
              ${sparkle}
            </div>
            <div class="${pointer}"></div>
          `,
          iconSize: [44, 52],
          iconAnchor: [22, 50],
          popupAnchor: [0, -48]
        });

        const marker = window.L.marker([lat, lng], { icon: markerIcon });

        let badgeHtml = '';
        if (item.gps_source === 'interpolated') {
          badgeHtml = `<div class="map-popup-magic-badge">✨ Position estimée (+${item.delta_min}m)</div>`;
        } else if (item.gps_source === 'extrapolated') {
          badgeHtml = `<div class="map-popup-magic-badge">✨ Position estimée (${item.delta_min}m de « ${this.escapeHtml(item.anchor_name || '')} »)</div>`;
        } else {
          badgeHtml = `<div style="font-size:0.75rem;color:#4ade80;margin-bottom:4px;font-weight:600;">📍 Coordonnées GPS réelles</div>`;
        }

        const dateStr = file.exif?.datetime || new Date((file.effective_mtime || file.mtime) * 1000).toLocaleString();

        const popupHtml = `
          <div class="map-popup-card">
            <img src="${safeImgSrc}" class="map-popup-thumb" id="popupThumb-${this.id}-${file.path.replace(/[^a-zA-Z0-9]/g, '_')}" alt="${this.escapeHtml(file.name)}" />
            <div class="map-popup-body">
              ${badgeHtml}
              <div class="map-popup-title" title="${this.escapeHtml(file.name)}">${this.escapeHtml(file.name)}</div>
              <div class="map-popup-meta">📅 ${this.escapeHtml(dateStr)} • ${this.escapeHtml(file.size_formatted || '')}</div>
              <button type="button" class="map-popup-btn" id="popupOpenBtn-${this.id}-${file.path.replace(/[^a-zA-Z0-9]/g, '_')}">
                🖼️ Ouvrir dans la visionneuse
              </button>
            </div>
          </div>
        `;

        marker.bindPopup(popupHtml, {
          className: 'atelier-leaflet-popup',
          maxWidth: 240,
          autoClose: false,
          closeOnClick: false
        });

        marker.on('popupopen', () => {
          const cleanId = file.path.replace(/[^a-zA-Z0-9]/g, '_');
          const openBtn = document.getElementById(`popupOpenBtn-${this.id}-${cleanId}`);
          const thumbEl = document.getElementById(`popupThumb-${this.id}-${cleanId}`);
          const openAction = () => {
            if (window.MediaViewerRegistry) {
              const ctx = {
                state: {
                  filteredFiles: this.currentFiles.length > 0 ? this.currentFiles : [file],
                  files: this.currentFiles.length > 0 ? this.currentFiles : [file],
                  isAdmin: !!window.IS_ADMIN,
                  userRights: {}
                },
                t: (k, p) => this.t(k, p),
                escapeHtml: (s) => this.escapeHtml(s)
              };
              window.MediaViewerRegistry.open(file, {}, ctx);
            }
          };
          if (openBtn) openBtn.onclick = openAction;
          if (thumbEl) thumbEl.onclick = openAction;
        });

        this.markersLayer.addLayer(marker);

        if (isFocused || this.mode === 'single') {
          focusMarker = marker;
        }
      });

      // Render Chronological Route Line only in Folder Mode with > 1 photo
      if (this.mode === 'folder' && latLngs.length > 1) {
        this.routeLayer = window.L.polyline(latLngs, {
          color: '#6366f1',
          weight: 4,
          opacity: 0.85,
          dashArray: '8, 8',
          lineCap: 'round',
          lineJoin: 'round'
        });

        if (this.isRouteVisible) {
          this.routeLayer.addTo(this.leafletMap);
        }
      }

      // Center view and automatically open billboard/popup
      if (this.initialCenter) {
        this.leafletMap.setView([this.initialCenter.lat, this.initialCenter.lng], this.initialCenter.zoom);
        if (focusMarker) {
          setTimeout(() => {
            focusMarker.openPopup();
          }, 150);
        }
      } else if (focusMarker) {
        this.leafletMap.setView(focusMarker.getLatLng(), 16);
        setTimeout(() => {
          focusMarker.openPopup();
        }, 150);
      } else if (latLngs.length > 0) {
        this.recenterMap();
      } else {
        this.leafletMap.setView([46.603354, 1.888334], 5);
      }

      setTimeout(() => { if (this.leafletMap) this.leafletMap.invalidateSize(); }, 100);
      setTimeout(() => { if (this.leafletMap) this.leafletMap.invalidateSize(); }, 350);
    }

    bindWindowControls() {
      const root = this.win ? this.win.element : document;
      if (!root) return;

      // Layer buttons
      root.querySelectorAll('.map-layer-btn').forEach(btn => {
        btn.onclick = () => this.setTileLayer(btn.dataset.layer);
      });

      // Smart GPS Toggle
      const smartBtn = root.querySelector(`#mapsWinSmartGpsBtn-${this.id}`);
      if (smartBtn) smartBtn.onclick = () => this.toggleSmartGps();

      // Route Toggle
      const routeBtn = root.querySelector(`#mapsWinRouteBtn-${this.id}`);
      if (routeBtn) routeBtn.onclick = () => this.toggleRoute();

      // Show All Button (Single Item Mode -> Folder Mode)
      const showAllBtn = root.querySelector(`#mapsWinShowAllBtn-${this.id}`);
      if (showAllBtn) showAllBtn.onclick = () => this.switchToFolderMode();

      // Recenter
      const recenterBtn = root.querySelector(`#mapsWinRecenterBtn-${this.id}`);
      if (recenterBtn) recenterBtn.onclick = () => this.recenterMap();
    }
  }

  const WebOSApp = (window.sys && window.sys.App) || window.WebOSApp || Object;

  class WebOSMapsApp extends WebOSApp {
    constructor() {
      super({
        id: 'maps',
        title: 'map.title',
        icon: '🗺️'
      });
      this.instances = new Map();
      this.instanceCounter = 0;
      this.activeInstance = null;

      this.initMapsGlobalHandlers();
    }

    initMapsGlobalHandlers() {
      window.sys = window.sys || {};
      window.sys.openMaps = (options) => this.open(options);
      window.sys.computeSmartGpsLocations = (files, enabled) => this.computeSmartGpsLocations(files, enabled);
    }

    onLocaleChanged() {
      this.instances.forEach(inst => {
        if (inst.leafletMap) {
          inst.renderMapContent();
        }
      });
      this.updateMenuBarForActiveInstance();
    }

    setActiveInstance(instance) {
      this.activeInstance = instance;
      this.bindMenuBar();
    }

    getActiveInstance() {
      return this.activeInstance || Array.from(this.instances.values()).pop() || null;
    }

    updateMenuBarForActiveInstance() {
      this.bindMenuBar();
    }

    bindMenuBar() {
      if (!window.MenuBarManager) return;
      const active = this.getActiveInstance();
      if (!active) return;

      window.MenuBarManager.registerAppMenu('maps', (container) => {
        const isSingle = active.mode === 'single';
        const activeItemTitle = (isSingle && active.singleFile) ? active.singleFile.name : this.t('map.title');

        container.innerHTML = `
          <div class="app-menu-left">
            <span class="app-menu-pill active" style="font-weight:600;">🗺️ ${this.escapeHtml(activeItemTitle)}</span>
            <button type="button" class="app-menu-pill" id="menuMapsLayerDark">🌙 Sombre</button>
            <button type="button" class="app-menu-pill" id="menuMapsLayerStreets">🗺️ Rues</button>
            <button type="button" class="app-menu-pill" id="menuMapsLayerSat">🛰️ Satellite</button>
            ${!isSingle ? `
              <button type="button" class="app-menu-pill ${active.isSmartGpsEnabled ? 'active' : ''}" id="menuMapsToggleSmart">${this.escapeHtml(this.t('map.smart_deduction'))}</button>
              <button type="button" class="app-menu-pill ${active.isRouteVisible ? 'active' : ''}" id="menuMapsToggleRoute">〰️ ${this.escapeHtml(this.t('map.route'))}</button>
            ` : (active.currentFiles.length > 1 ? `
              <button type="button" class="app-menu-pill" id="menuMapsShowAllBtn">📁 Voir tout le dossier</button>
            ` : '')}
          </div>
          <div class="app-menu-right">
            <button type="button" class="app-menu-pill" id="menuMapsRecenter">🎯 ${this.escapeHtml(this.t('map.recenter'))}</button>
            <button type="button" class="app-menu-pill" id="menuMapsFsBtn">⛶ ${this.escapeHtml(this.t('lightbox.fullscreen'))}</button>
          </div>
        `;


        const btnDark = container.querySelector('#menuMapsLayerDark');
        const btnStreets = container.querySelector('#menuMapsLayerStreets');
        const btnSat = container.querySelector('#menuMapsLayerSat');
        const btnSmart = container.querySelector('#menuMapsToggleSmart');
        const btnRoute = container.querySelector('#menuMapsToggleRoute');
        const btnShowAll = container.querySelector('#menuMapsShowAllBtn');
        const btnRecenter = container.querySelector('#menuMapsRecenter');
        const btnFs = container.querySelector('#menuMapsFsBtn');

        if (btnDark) btnDark.onclick = () => active.setTileLayer('dark');
        if (btnStreets) btnStreets.onclick = () => active.setTileLayer('streets');
        if (btnSat) btnSat.onclick = () => active.setTileLayer('satellite');
        if (btnSmart) btnSmart.onclick = () => active.toggleSmartGps();
        if (btnRoute) btnRoute.onclick = () => active.toggleRoute();
        if (btnShowAll) btnShowAll.onclick = () => active.switchToFolderMode();
        if (btnRecenter) btnRecenter.onclick = () => active.recenterMap();
        if (btnFs) btnFs.onclick = () => window.WindowManager.toggleMaximize(active.winId);
      });
      window.MenuBarManager.setActiveApp('maps');
    }

    /**
     * Smart GPS Deduction & Timeline Interpolation Algorithm
     */
    computeSmartGpsLocations(files, enableSmart = true) {
      if (!files || files.length === 0) return [];

      const sorted = [...files]
        .filter(f => ['image', 'video'].includes(f.category || 'image'))
        .sort((a, b) => (a.effective_mtime || a.mtime || 0) - (b.effective_mtime || b.mtime || 0));

      const nativeGpsItems = [];
      sorted.forEach((f, idx) => {
        const lat = f.exif?.gps?.lat;
        const lng = f.exif?.gps?.lng;
        if (typeof lat === 'number' && typeof lng === 'number' && !isNaN(lat) && !isNaN(lng)) {
          nativeGpsItems.push({ file: f, index: idx, time: (f.effective_mtime || f.mtime || 0) * 1000, lat, lng });
        }
      });

      if (nativeGpsItems.length === 0) return [];

      const result = [];
      const maxInterpolationGapMs = 2 * 3600 * 1000; // 2 hours
      const maxInterpolationDistKm = 50;              // 50 km
      const maxSpeedKmH = 130;                        // 130 km/h
      const maxExtrapolationGapMs = 1 * 3600 * 1000; // 1 hour

      const haversineKm = (lat1, lon1, lat2, lon2) => {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
          Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
          Math.sin(dLon / 2) * Math.sin(dLon / 2);
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
      };

      sorted.forEach((file) => {
        const lat = file.exif?.gps?.lat;
        const lng = file.exif?.gps?.lng;
        const time = (file.effective_mtime || file.mtime || 0) * 1000;

        // 1. Native GPS
        if (typeof lat === 'number' && typeof lng === 'number' && !isNaN(lat) && !isNaN(lng)) {
          result.push({
            file,
            gps_source: 'native',
            lat,
            lng,
            time
          });
          return;
        }

        if (!enableSmart) return;

        // 2. Linear Interpolation between two temporal anchors
        let prevAnchor = null;
        let nextAnchor = null;

        for (let i = 0; i < nativeGpsItems.length; i++) {
          if (nativeGpsItems[i].time <= time) {
            prevAnchor = nativeGpsItems[i];
          }
          if (nativeGpsItems[i].time >= time) {
            nextAnchor = nativeGpsItems[i];
            break;
          }
        }

        if (prevAnchor && nextAnchor && prevAnchor !== nextAnchor) {
          const timeDiff = nextAnchor.time - prevAnchor.time;
          if (timeDiff > 0 && timeDiff <= maxInterpolationGapMs) {
            const distKm = haversineKm(prevAnchor.lat, prevAnchor.lng, nextAnchor.lat, nextAnchor.lng);
            const speedKmH = distKm / (timeDiff / 3600000);

            if (distKm <= maxInterpolationDistKm && speedKmH <= maxSpeedKmH) {
              const progress = (time - prevAnchor.time) / timeDiff;
              const interpolatedLat = prevAnchor.lat + progress * (nextAnchor.lat - prevAnchor.lat);
              const interpolatedLng = prevAnchor.lng + progress * (nextAnchor.lng - prevAnchor.lng);

              result.push({
                file,
                gps_source: 'interpolated',
                lat: interpolatedLat,
                lng: interpolatedLng,
                time,
                anchor_prev: prevAnchor.file.name,
                anchor_next: nextAnchor.file.name,
                delta_min: Math.round((time - prevAnchor.time) / 60000)
              });
              return;
            }
          }
        }

        // 3. Extrapolation to closest single anchor
        let closestAnchor = null;
        let minGapMs = Infinity;

        nativeGpsItems.forEach(anchor => {
          const gap = Math.abs(anchor.time - time);
          if (gap < minGapMs) {
            minGapMs = gap;
            closestAnchor = anchor;
          }
        });

        if (closestAnchor && minGapMs <= maxExtrapolationGapMs) {
          result.push({
            file,
            gps_source: 'extrapolated',
            lat: closestAnchor.lat,
            lng: closestAnchor.lng,
            time,
            anchor_name: closestAnchor.file.name,
            delta_min: Math.round(minGapMs / 60000)
          });
        }
      });

      return result;
    }

    /**
     * Opens or focuses a Maps application window instance
     */
    open(options = {}) {
      // If an existing instance with same folder path exists, focus it (unless explicit newWindow)
      if (options.currentPath && !options.newWindow) {
        for (const inst of this.instances.values()) {
          if (inst.currentPath === options.currentPath) {
            if (inst.win && inst.win.state === 'minimized') {
              window.WindowManager.restoreWindow(inst.winId);
            }
            window.WindowManager.focusWindow(inst.winId);
            const optLat = (options.lat !== undefined && options.lat !== null && options.lat !== '') ? Number(options.lat) : undefined;
            const rawLng = (options.lng !== undefined && options.lng !== null && options.lng !== '')
              ? options.lng
              : ((options.lon !== undefined && options.lon !== null && options.lon !== '') ? options.lon : undefined);
            const optLng = rawLng !== undefined ? Number(rawLng) : undefined;
            if (optLat !== undefined && optLng !== undefined && !isNaN(optLat) && !isNaN(optLng)) {
              const optZoom = (options.zoom !== undefined && options.zoom !== null && options.zoom !== '' && !isNaN(Number(options.zoom)))
                ? Number(options.zoom)
                : (inst.initialCenter?.zoom || 13);
              inst.initialCenter = { lat: optLat, lng: optLng, zoom: optZoom };
              inst.moveTo({ lat: optLat, lng: optLng, zoom: optZoom, animate: options.animate !== false });
            }
            return inst;
          }
        }
      }

      this.instanceCounter++;
      const id = this.instanceCounter;
      const instance = new MapsInstance(this, id, options);
      this.instances.set(id, instance);
      this.setActiveInstance(instance);
      return instance;
    }

    whereIam(winId = null) {
      let instance = null;
      if (winId) {
        const idNum = Number(String(winId).replace('maps-', ''));
        instance = this.instances.get(idNum);
      }
      if (!instance) {
        instance = this.activeInstance || Array.from(this.instances.values())[0];
      }
      return instance ? instance.whereIam() : null;
    }

    moveTo(params = {}, winId = null) {
      let instance = null;
      if (winId) {
        const idNum = Number(String(winId).replace('maps-', ''));
        instance = this.instances.get(idNum);
      }
      if (!instance) {
        instance = this.activeInstance || Array.from(this.instances.values())[0];
      }
      return instance ? instance.moveTo(params) : false;
    }

    handleCommand(command, params = {}, winId = null) {
      let instance = null;
      if (winId) {
        const idNum = Number(String(winId).replace('maps-', ''));
        instance = this.instances.get(idNum);
      }
      if (!instance) {
        instance = this.activeInstance || Array.from(this.instances.values())[0];
      }
      if (!instance) return false;

      switch (command) {
        case 'whereIam':
          return instance.whereIam();
        case 'moveTo':
        case 'flyTo':
          return instance.moveTo(params);
        case 'setView':
          return instance.moveTo({ ...params, animate: false });
        case 'zoomIn':
          if (instance.leafletMap && typeof instance.leafletMap.zoomIn === 'function') {
            instance.leafletMap.zoomIn();
            return true;
          }
          return false;
        case 'zoomOut':
          if (instance.leafletMap && typeof instance.leafletMap.zoomOut === 'function') {
            instance.leafletMap.zoomOut();
            return true;
          }
          return false;
        case 'recenter':
          instance.recenterMap();
          return true;
        default:
          return false;
      }
    }

    // -------------------------------------------------------------------------
    // UNIVERSAL AI AGENT CONTRACT (Phase E — Lot 4 + Phase I — Lot 0.A Compagnon-First)
    // -------------------------------------------------------------------------
    _resolveAgentInstance(winId = null) {
      if (winId && this.instances) {
        for (const inst of this.instances.values()) {
          if (inst && ((inst.win && inst.win.id === winId) || inst.winId === winId)) return inst;
        }
      }
      return this.activeInstance || Array.from(this.instances.values())[0] || null;
    }

    _getGeoMarkers(inst) {
      return (inst.currentFiles || [])
        .filter((f) => f && f.gps && Number.isFinite(Number(f.gps.lat)) && Number.isFinite(Number(f.gps.lng)))
        .map((f, idx) => ({
          id: `p${idx + 1}`,
          name: String(f.name || ''),
          path: String(f.path || ''),
          lat: Number(f.gps.lat),
          lng: Number(f.gps.lng)
        }));
    }

    _showCompanionBanner(inst, msg) {
      const clean = String(msg || '').trim();
      if (!clean || !inst || !inst.win || !inst.win.element) return;
      const host = inst.win.element.querySelector('.window-content') || inst.win.element;
      if (!host) return;
      let bar = host.querySelector('.maps-companion-banner');
      if (!bar) {
        bar = document.createElement('div');
        bar.className = 'maps-companion-banner';
        bar.style.cssText = 'position:relative;z-index:500;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 12px;font-size:0.78rem;background:rgba(99,102,241,0.16);border-bottom:1px solid rgba(99,102,241,0.38);color:var(--text-main,#f8fafc);';
        host.insertBefore(bar, host.firstChild);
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
    }

    _haversineKm(lat1, lng1, lat2, lng2) {
      const R = 6371.0088;
      const toRad = (d) => (d * Math.PI) / 180;
      const dLat = toRad(lat2 - lat1);
      const dLng = toRad(lng2 - lng1);
      const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
      return 2 * R * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    getAgentContext() {
      const winId = arguments.length > 0 ? arguments[0] : null;
      const inst = this._resolveAgentInstance(winId);
      if (!inst) return null;
      const pos = typeof inst.whereIam === 'function' ? inst.whereIam() : null;
      const markers = this._getGeoMarkers(inst);
      return {
        window_id: (inst.win && inst.win.id) || null,
        current_path: inst.currentPath || '',
        layer: inst.currentLayer || 'streets',
        mode: inst.mode || 'folder',
        center: pos,
        files_count: Array.isArray(inst.currentFiles) ? inst.currentFiles.length : 0,
        markers_count: markers.length,
        markers_preview: markers.slice(0, 12)
      };
    }

    getAgentTools() {
      return [
        {
          name: 'get_view',
          description: 'Returns the current Maps viewport coordinates (lat, lng, zoom), active layer, and geolocated photo markers with short IDs (p1, p2...).',
          risk: 'read',
          parameters: { type: 'object', properties: {} }
        },
        {
          name: 'list_markers',
          description: 'Lists or filters geolocated photo markers in the active Maps window by optional filename/path query.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              query: { type: 'string', description: 'Optional case-insensitive filter on photo name or path' },
              limit: { type: 'integer', description: 'Max markers to return (default 40)' }
            }
          }
        },
        {
          name: 'focus_marker',
          description: 'Flies the map to a geolocated photo marker by short ID ("p1") or filename/path, with an optional in-window commentary banner.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              marker: { type: 'string', description: 'Marker ID ("p1"), filename, or VFS path' },
              zoom: { type: 'number', description: 'Optional zoom level (default 15)' },
              commentary: { type: 'string', description: 'Optional short note displayed inside the Maps window' }
            },
            required: ['marker']
          }
        },
        {
          name: 'measure_route',
          description: 'Computes great-circle distance (km and miles) along a sequence of marker IDs ("p1", "p2"...) or explicit {lat, lng} points.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              markers: { type: 'array', items: { type: 'string' }, description: 'Ordered list of marker IDs or filenames (e.g. ["p1", "p2"])' },
              points: {
                type: 'array',
                description: 'Optional explicit GPS points [{lat, lng, label?}] if markers is omitted',
                items: { type: 'object', properties: { lat: { type: 'number' }, lng: { type: 'number' }, label: { type: 'string' } } }
              },
              commentary: { type: 'string', description: 'Optional short summary displayed in the Maps banner' }
            }
          }
        },
        {
          name: 'move_to',
          description: 'Moves or flies the Maps viewport to specific GPS coordinates (latitude, longitude, zoom).',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              lat: { type: 'number', description: 'Latitude (-90 to 90)' },
              lng: { type: 'number', description: 'Longitude (-180 to 180)' },
              zoom: { type: 'number', description: 'Optional zoom level (2 to 18, default 13)' },
              commentary: { type: 'string', description: 'Optional short note displayed inside the Maps window' }
            },
            required: ['lat', 'lng']
          }
        },
        {
          name: 'set_layer',
          description: 'Changes the map tile layer (streets, dark, satellite) or recenters on photo markers.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              layer: { type: 'string', description: 'Tile layer: streets, dark, or satellite' },
              recenter: { type: 'boolean', description: 'If true, recenters map to fit all markers' },
              commentary: { type: 'string', description: 'Optional short note displayed inside the Maps window' }
            }
          }
        }
      ];
    }

    executeAgentTool(name, args = {}, ctx = {}) {
      const targetWinId = (args && args.window_id) || (ctx && ctx.windowId) || null;
      const inst = this._resolveAgentInstance(targetWinId);
      if (!inst) return { success: false, error: 'No open Maps window.' };

      const showNote = () => {
        if (args && args.commentary) this._showCompanionBanner(inst, args.commentary);
      };

      if (name === 'get_view') {
        const pos = typeof inst.whereIam === 'function' ? inst.whereIam() : null;
        const geoFiles = this._getGeoMarkers(inst).slice(0, 30);
        return {
          success: true,
          current_path: inst.currentPath || '',
          layer: inst.currentLayer || 'streets',
          center: pos,
          markers_count: geoFiles.length,
          markers: geoFiles
        };
      }

      if (name === 'list_markers') {
        const q = String(args.query || '').trim().toLowerCase();
        const limit = Math.max(1, Math.min(100, parseInt(args.limit, 10) || 40));
        let markers = this._getGeoMarkers(inst);
        if (q) {
          markers = markers.filter((m) => m.name.toLowerCase().includes(q) || m.path.toLowerCase().includes(q) || m.id.toLowerCase() === q);
        }
        return { success: true, total: markers.length, markers: markers.slice(0, limit) };
      }

      if (name === 'focus_marker') {
        const ref = String(args.marker || '').trim().toLowerCase();
        const markers = this._getGeoMarkers(inst);
        const found = markers.find((m) =>
          m.id.toLowerCase() === ref ||
          m.name.toLowerCase() === ref ||
          m.path.toLowerCase() === ref ||
          (ref.length >= 2 && m.name.toLowerCase().includes(ref))
        );
        if (!found) {
          return {
            success: false,
            rejected: true,
            error: `Marker '${args.marker || ''}' not found.`,
            valid_markers: markers.slice(0, 15).map((m) => ({ id: m.id, name: m.name }))
          };
        }
        const zoom = Math.max(2, Math.min(18, Number.isFinite(Number(args.zoom)) ? Number(args.zoom) : 15));
        if (typeof inst.moveTo === 'function') {
          inst.moveTo({ lat: found.lat, lng: found.lng, zoom, animate: true });
        }
        showNote();
        return { success: true, focused: found, zoom };
      }

      if (name === 'measure_route') {
        const markers = this._getGeoMarkers(inst);
        const pts = [];
        if (Array.isArray(args.markers) && args.markers.length > 0) {
          for (const rawRef of args.markers) {
            const ref = String(rawRef || '').trim().toLowerCase();
            const m = markers.find((x) => x.id.toLowerCase() === ref || x.name.toLowerCase() === ref || x.path.toLowerCase() === ref);
            if (!m) {
              return { success: false, rejected: true, error: `Unknown marker '${rawRef}'.`, valid_markers: markers.slice(0, 15).map((x) => ({ id: x.id, name: x.name })) };
            }
            pts.push({ label: m.name || m.id, lat: m.lat, lng: m.lng });
          }
        } else if (Array.isArray(args.points) && args.points.length > 0) {
          for (const p of args.points) {
            const lat = Number(p && p.lat);
            const lng = Number(p && p.lng);
            if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
              return { success: false, rejected: true, error: 'Each point requires valid lat (-90..90) and lng (-180..180).' };
            }
            pts.push({ label: String((p && p.label) || `${lat.toFixed(4)},${lng.toFixed(4)}`), lat, lng });
          }
        }
        if (pts.length < 2) {
          return { success: false, rejected: true, error: 'At least 2 markers or GPS points are required to measure a route.' };
        }
        let totalKm = 0;
        const segments = [];
        for (let i = 0; i < pts.length - 1; i++) {
          const d = this._haversineKm(pts[i].lat, pts[i].lng, pts[i + 1].lat, pts[i + 1].lng);
          totalKm += d;
          segments.push({ from: pts[i].label, to: pts[i + 1].label, km: Number(d.toFixed(3)) });
        }
        showNote();
        return {
          success: true,
          waypoints: pts.length,
          total_km: Number(totalKm.toFixed(3)),
          total_miles: Number((totalKm * 0.621371).toFixed(3)),
          segments
        };
      }

      if (name === 'move_to') {
        const lat = Number(args.lat);
        const lng = Number(args.lng);
        const zoom = args.zoom !== undefined ? Number(args.zoom) : 13;
        if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
          return { success: false, rejected: true, error: 'Valid lat (-90..90) and lng (-180..180) are required.' };
        }
        inst.moveTo({ lat, lng, zoom: Math.max(2, Math.min(18, Number.isFinite(zoom) ? zoom : 13)), animate: true });
        showNote();
        return { success: true, moved_to: { lat, lng, zoom } };
      }

      if (name === 'set_layer') {
        if (args.recenter) {
          inst.recenterMap();
        }
        const layer = String(args.layer || '').toLowerCase();
        if (layer && !['streets', 'dark', 'satellite'].includes(layer)) {
          return { success: false, rejected: true, error: 'Layer must be streets, dark, or satellite.' };
        }
        if (['streets', 'dark', 'satellite'].includes(layer)) {
          if (inst.leafletMap && inst.tileLayers && inst.tileLayers[layer]) {
            Object.values(inst.tileLayers).forEach((l) => {
              if (inst.leafletMap.hasLayer(l)) inst.leafletMap.removeLayer(l);
            });
            inst.tileLayers[layer].addTo(inst.leafletMap);
            inst.currentLayer = layer;
            const root = inst.win ? inst.win.element : document;
            if (root) {
              root.querySelectorAll('.map-layer-btn').forEach((btn) => {
                btn.classList.toggle('active', btn.dataset.layer === layer);
              });
            }
          }
        }
        showNote();
        return { success: true, layer: inst.currentLayer, recentered: Boolean(args.recenter) };
      }

      return { success: false, error: `Unknown maps tool '${name}'.` };
    }
  }

  // Instantiate and mount Maps App
  const mapsApp = new WebOSMapsApp();
  window.MapsApp = mapsApp;
  window.mapsApp = mapsApp;

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('maps', mapsApp);
  }
})(window);
