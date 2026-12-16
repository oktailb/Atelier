/**
 * Atelier - Automated JavaScript Runtime & Iso-Functionality Verification Suite
 * Executes in Node.js (v22+) to test DOM templates, scripts, i18n completeness, and method conformance.
 */
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');

let totalChecks = 0;
let passedChecks = 0;
const failures = [];

function assert(desc, condition, details = '') {
  totalChecks++;
  if (condition) {
    passedChecks++;
    console.log(`  ✅ PASS: ${desc}`);
  } else {
    failures.push({ desc, details });
    console.error(`  ❌ FAIL: ${desc} ${details ? `(${details})` : ''}`);
  }
}

console.log('============================================================');
console.log(' 🧪 VALIDATION AUTOMATISÉE ISO-FONCTIONNELLE & KPI RUNTIME');
console.log('============================================================\n');

// -------------------------------------------------------------
// 1. Audit i18n Exhaustif : Vérification FR, EN, JA pour toutes les applications
// -------------------------------------------------------------
console.log('🌐 [1/5] Audit Internationalisation (i18n) FR / EN / JA...');

const appsDir = path.join(rootDir, 'apps');
const appFolders = fs.readdirSync(appsDir);

appFolders.forEach(appFolder => {
  const manifestPath = path.join(appsDir, appFolder, 'manifest.json');
  if (!fs.existsSync(manifestPath)) return;

  const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
  const appId = manifest.id || appFolder;
  const localesDir = path.join(appsDir, appFolder, 'locales');

  ['fr', 'en', 'ja'].forEach(lang => {
    // Check manifest locales definition if declared
    if (manifest.locales && manifest.locales[lang]) {
      assert(`Manifest de '${appId}' déclare le titre en [${lang}]`, !!manifest.locales[lang].title);
    }

    // Check app locales directory files
    if (fs.existsSync(localesDir)) {
      const langFile = path.join(localesDir, `${lang}.json`);
      if (fs.existsSync(langFile)) {
        try {
          const content = JSON.parse(fs.readFileSync(langFile, 'utf8'));
          assert(`Fichier apps/${appId}/locales/${lang}.json est un JSON valide`, typeof content === 'object');
        } catch (e) {
          assert(`Fichier apps/${appId}/locales/${lang}.json est valide`, false, e.message);
        }
      }
    }
  });
});

// Vérifier que autorun-editor a bien fr.json, en.json et ja.json avec le même jeu de clés
const autorunLocalesDir = path.join(appsDir, 'autorun-editor', 'locales');
const frJson = JSON.parse(fs.readFileSync(path.join(autorunLocalesDir, 'fr.json'), 'utf8'));
const enJson = JSON.parse(fs.readFileSync(path.join(autorunLocalesDir, 'en.json'), 'utf8'));
const jaJson = JSON.parse(fs.readFileSync(path.join(autorunLocalesDir, 'ja.json'), 'utf8'));

const frKeys = Object.keys(frJson).sort();
const enKeys = Object.keys(enJson).sort();
const jaKeys = Object.keys(jaJson).sort();

assert("Autorun Studio : parité stricte des clés FR == EN", JSON.stringify(frKeys) === JSON.stringify(enKeys));
assert("Autorun Studio : parité stricte des clés FR == JA", JSON.stringify(frKeys) === JSON.stringify(jaKeys));
assert("Autorun Studio : clé apps.autorun-editor.title présente en JA", jaJson['apps.autorun-editor.title'] === 'オートランスタジオ');

// -------------------------------------------------------------
// 2. Vérification de la Présence et Syntaxe de Tous les Fichiers Modulaires
// -------------------------------------------------------------
console.log('\n📦 [2/5] Vérification de l\'Architecture Modulaire Explorer...');

const explorerManifest = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'manifest.json'), 'utf8'));
const registeredScripts = explorerManifest.scripts || [];

[
  'autorun-engine.js',
  'scripts/explorer-selection.js',
  'scripts/explorer-dragdrop.js',
  'scripts/explorer-map.js',
  'scripts/explorer-modals.js'
].forEach(scriptRel => {
  const fullPath = path.join(appsDir, 'explorer', scriptRel);
  assert(`Fichier modulaire présent : apps/explorer/${scriptRel}`, fs.existsSync(fullPath));
  assert(`Script déclaré dans manifest.scripts : ${scriptRel}`, registeredScripts.includes(scriptRel));

  if (fs.existsSync(fullPath)) {
    const code = fs.readFileSync(fullPath, 'utf8');
    assert(`Syntaxe non vide : ${scriptRel}`, code.trim().length > 100);
  }
});

// -------------------------------------------------------------
// 3. Matrice de Conformité de l'API Explorer (Préservation Fonctionnelle Stricte)
// -------------------------------------------------------------
console.log('\n🔍 [3/5] Matrice de Conformité de l\'Interface Publique Explorer...');

const explorerJs = fs.readFileSync(path.join(appsDir, 'explorer', 'explorer.js'), 'utf8');

const requiredMethods = [
  'initManagers',
  'initContainer',
  'initWindow',
  'destroy',
  'initElements',
  'loadSavedPreferences',
  't',
  'escapeHtml',
  'showLoading',
  'showToast',
  'navigateTo',
  'loadDirectory',
  'applyFolderOverrides',
  'renderBreadcrumbs',
  'renderFolders',
  'applyFilterAndRender',
  'renderMedia',
  'setViewMode',
  'bindMediaCardEvents',
  'moveItems',
  'openMedia',
  'toggleSortOrder',
  'saveFolderSort',
  'getFolderSort',
  'toggleFavorite',
  'toggleFavoritesFilter',
  'setFilterCategory',
  'updateFilterPillsUI',
  'updateStats',
  'clearSelection',
  'selectAll',
  'updateSelectionUI',
  'initMarqueeSelection',
  'computeSmartGpsLocations',
  'updateFolderMapButton',
  'openMapModal',
  'closeMapModal',
  'initLeafletMap',
  'openSearchModal',
  'closeSearchModal',
  'positionSearchModal',
  'exitSearch',
  'openCreateFolderModal',
  'closeCreateFolderModal',
  'createFolder',
  'openDeleteConfirmModal',
  'closeDeleteConfirmModal',
  'confirmDeleteItem',
  'deleteSelection',
  'openMediaCommentModal',
  'closeMediaCommentModal',
  'saveMediaComment',
  'openFolderUnlockModal',
  'closeFolderUnlockModal',
  'unlockFolder',
  'openFolderSettingsModal',
  'closeFolderSettingsModal',
  'launchAutorun',
  'openAutorunEditorModal',
  'renderAutorunVisualTimeline',
  'addAutorunStep',
  'removeAutorunStep',
  'moveAutorunStep',
  'previewCurrentAutorun',
  'saveAutorunConfig',
  'deleteAutorunConfig',
  'toggleInspector',
  'updateInspectorUI'
];

requiredMethods.forEach(method => {
  const hasMethod = explorerJs.includes(`${method}(`) || explorerJs.includes(`${method} =`) || explorerJs.includes(`async ${method}(`);
  assert(`ExplorerInstance implémente la méthode '${method}'`, hasMethod);
});

// -------------------------------------------------------------
// 4. Vérification de l'Optimisation DOM (Délégation d'Événements)
// -------------------------------------------------------------
console.log('\n⚡ [4/5] Vérification de la Délégation d\'Événements (Performance DOM)...');

assert("bindMediaCardEvents utilise mediaGrid.addEventListener('click', ...)", explorerJs.includes("this.el.mediaGrid.addEventListener('click'") || explorerJs.includes('mediaGrid.addEventListener("click"'));
assert("bindMediaCardEvents utilise mediaGrid.addEventListener('dblclick', ...)", explorerJs.includes("this.el.mediaGrid.addEventListener('dblclick'") || explorerJs.includes('mediaGrid.addEventListener("dblclick"'));
assert("bindMediaCardEvents utilise mediaGrid.addEventListener('dragstart', ...)", explorerJs.includes("this.el.mediaGrid.addEventListener('dragstart'") || explorerJs.includes('mediaGrid.addEventListener("dragstart"'));
assert("bindMediaCardEvents protège contre le double attachement via _mediaEventsDelegated", explorerJs.includes('_mediaEventsDelegated'));
assert("bindMediaCardEvents utilise e.target.closest pour la sélection de carte", explorerJs.includes("e.target.closest('[data-index]')"));

// -------------------------------------------------------------
// 5. Conformité de l'Application Dédiée Autorun Studio
// -------------------------------------------------------------
console.log('\n🎬 [5/5] Conformité de l\'Application Autorun Studio...');

const autorunAppJs = fs.readFileSync(path.join(appsDir, 'autorun-editor', 'app.js'), 'utf8');
const autorunTpl = fs.readFileSync(path.join(appsDir, 'autorun-editor', 'template.php'), 'utf8');

assert("Autorun Studio expose window.AutorunStudio", autorunAppJs.includes('window.AutorunStudio = this'));
assert("Autorun Studio hérite de WebOSApp", autorunAppJs.includes('class AutorunEditorApp extends WebOSApp'));
assert("Autorun Studio implémente switchTab", autorunAppJs.includes('switchTab('));
assert("Autorun Studio implémente syncVisualToConfig", autorunAppJs.includes('syncVisualToConfig('));
assert("Autorun Studio implémente renderTimeline", autorunAppJs.includes('renderTimeline('));
assert("Autorun Studio implémente addStep", autorunAppJs.includes('addStep('));
assert("Autorun Studio implémente preview", autorunAppJs.includes('preview('));
assert("Autorun Studio implémente save", autorunAppJs.includes('save('));
assert("Autorun Studio implémente delete", autorunAppJs.includes('delete('));
assert("Autorun Studio implémente openFolder", autorunAppJs.includes('openFolder('));
// -------------------------------------------------------------
// 6. Non-Régression & Robustesse des Événements & Classes WebOS
// -------------------------------------------------------------
console.log('\n🛡️ [6/6] Non-Régression & Robustesse Runtime (ShortcutManager & WebOSApp)...');

const shortcutManagerJs = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'ShortcutManager.js'), 'utf8');
const webOsAppJs = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebOSApp.js'), 'utf8');

// Test ShortcutManager._getEventCombo with mock execution
assert("ShortcutManager.js protège _getEventCombo contre e.key indéfini", shortcutManagerJs.includes("if (!e || typeof e.key !== 'string') return '';"));

// Evaluate _getEventCombo logic directly in Node
const getEventComboFunction = new Function('e', `
  if (!e || typeof e.key !== 'string') return '';
  const parts = [];
  if (e.ctrlKey) parts.push('ctrl');
  if (e.altKey) parts.push('alt');
  if (e.shiftKey) parts.push('shift');
  if (e.metaKey) parts.push('meta');
  let key = e.key.toLowerCase();
  if (key === 'control' || key === 'alt' || key === 'shift' || key === 'meta') return '';
  if (key === ' ') key = 'space';
  parts.push(key);
  return parts.join('+');
`);

try {
  const resUndefined = getEventComboFunction({ key: undefined });
  assert("ShortcutManager._getEventCombo({ key: undefined }) ne lève aucune exception et renvoie ''", resUndefined === '');
} catch (err) {
  assert("ShortcutManager._getEventCombo({ key: undefined }) ne lève aucune exception", false, err.message);
}

try {
  const resEmpty = getEventComboFunction({});
  assert("ShortcutManager._getEventCombo({}) ne lève aucune exception et renvoie ''", resEmpty === '');
} catch (err) {
  assert("ShortcutManager._getEventCombo({}) ne lève aucune exception", false, err.message);
}

try {
  const resValid = getEventComboFunction({ key: 'F', ctrlKey: true });
  assert("ShortcutManager._getEventCombo({ key: 'F', ctrlKey: true }) résout 'ctrl+f'", resValid === 'ctrl+f');
} catch (err) {
  assert("ShortcutManager._getEventCombo({ key: 'F', ctrlKey: true })", false, err.message);
}

// Check WebOSApp setContent helper
assert("WebOSApp fournit la méthode setContent(content)", webOsAppJs.includes('setContent(content)'));
assert("AutorunEditorApp implémente renderShell()", autorunAppJs.includes('renderShell()'));
assert("AutorunEditorApp implémente render()", autorunAppJs.includes('render()'));
assert("AutorunEditorApp possède un montage sécurisé dans initUI()", autorunAppJs.includes('this.setContent(root)'));
assert("AutorunEditorApp implémente showToast(message, type)", autorunAppJs.includes('showToast(message, type = \'info\')'));

const webOsServicesJs = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'WebOSServices.js'), 'utf8');
assert("WebOSServices expose la méthode polyfill window.sys.toast.show", webOsServicesJs.includes('show: (msg, typeOrOpts'));

// Test Autorun Studio multi-app controls & parameter persistence
const autorunEditorJs = fs.readFileSync(path.join(rootDir, 'apps', 'autorun-editor', 'app.js'), 'utf8');
assert("AutorunEditorApp implémente la méthode i18n t(key, params)", autorunEditorJs.includes('t(key, params)'));
assert("AutorunEditorApp implémente la méthode escapeHtml(str)", autorunEditorJs.includes('escapeHtml(str)'));
assert("AutorunEditorApp configure doc-viewer avec sélecteur de fichier docFiles", autorunEditorJs.includes("buildFileOptions(file, docFiles)"));
assert("AutorunEditorApp configure doc-viewer avec ancre data-step-hl", autorunEditorJs.includes("data-step-hl"));
assert("AutorunEditorApp configure image-viewer avec sélecteur de fichier imgFiles", autorunEditorJs.includes("buildFileOptions(file, imgFiles)"));
assert("AutorunEditorApp configure video-player avec sélecteur de fichier vidéo", autorunEditorJs.includes("buildFileOptions(file, videoFiles.length > 0 ? videoFiles : mediaFiles)"));
assert("AutorunEditorApp configure audio-player avec sélecteur de fichier audio", autorunEditorJs.includes("buildFileOptions(file, audioFiles.length > 0 ? audioFiles : mediaFiles)"));
assert("AutorunEditorApp configure maps avec coordonnées GPS (lat, lng, zoom)", autorunEditorJs.includes("data-step-lat") && autorunEditorJs.includes("data-step-lng") && autorunEditorJs.includes("data-step-zoom"));
assert("AutorunEditorApp gère les commandes dynamiques pour control_app (getCommandsForApp)", autorunEditorJs.includes("getCommandsForApp(app)") && autorunEditorJs.includes("step-param-input"));
assert("AutorunEditorApp synchronise les paramètres d'action dans syncVisualToConfig", autorunEditorJs.includes("stepObj.params.highlight = highlight") && autorunEditorJs.includes("stepObj.params.file = file"));
assert("AutorunEditorApp inclut les formats étendus (pdf, txt, md, json, csv, code) dans docFiles", autorunEditorJs.includes("docExts =") && autorunEditorJs.includes("docRegex"));
assert("AutorunEditorApp initialise rawJson dans loadFolder", autorunEditorJs.includes("this.el.rawJson.value = JSON.stringify(this.currentConfig, null, 2)"));
assert("AutorunEditorApp synchronise les inputs étape vers rawJson", autorunEditorJs.includes("onStepChange") && autorunEditorJs.includes("this.el.rawJson.value = JSON.stringify"));

// -------------------------------------------------------------
// NOUVEAUX CONTRÔLES MULTIMODAUX & CAPTURE MAPS (2026)
// -------------------------------------------------------------
console.log('\n🎮 [7/7] Vérification des Nouveaux Contrôles Multimodaux & Capture Maps...');

// 1. Doc-Viewer
const docViewerManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'doc-viewer', 'manifest.json'), 'utf8'));
const docViewerJs = fs.readFileSync(path.join(rootDir, 'apps', 'doc-viewer', 'viewer.js'), 'utf8');
assert("doc-viewer manifest déclare scrollTo, searchText, nextPage, prevPage",
  !!docViewerManifest.commands.scrollTo && !!docViewerManifest.commands.searchText && !!docViewerManifest.commands.nextPage && !!docViewerManifest.commands.prevPage);
assert("doc-viewer viewer.js déclare isPdf = ext === 'pdf'", docViewerJs.includes("const isPdf = ext === 'pdf';"));
assert("doc-viewer viewer.js implémente scrollTo(params, winId)", docViewerJs.includes('scrollTo(params = {}, winId = null)'));
assert("doc-viewer viewer.js implémente searchText(params, winId)", docViewerJs.includes('searchText(params = {}, winId = null)'));
assert("doc-viewer viewer.js implémente nextPage(params, winId)", docViewerJs.includes('nextPage(params = {}, winId = null)'));
assert("doc-viewer viewer.js implémente prevPage(params, winId)", docViewerJs.includes('prevPage(params = {}, winId = null)'));
assert("doc-viewer viewer.js implémente setTheme(params, winId)", docViewerJs.includes('setTheme(params = {}, winId = null)'));
assert("doc-viewer viewer.js implémente handleCommand", docViewerJs.includes('handleCommand(command, params = {}, winId = null)'));

// Test runtime execution of DocViewerPlugin.open
try {
  const origDoc = global.document;
  global.document = {
    getElementById: () => null,
    createElement: () => ({ style: {} }),
    head: { appendChild: () => { } },
    createTreeWalker: () => ({ nextNode: () => null })
  };
  const fakeWindow = {
    sys: {
      appManager: {
        getAppTitle: () => 'Doc Viewer',
        registerInstance: () => { }
      },
      api: { fs: { saveTextFile: async () => ({ success: true }) } }
    },
    WindowManager: {
      createWindow: (opts) => ({ id: opts.id, element: {} }),
      windows: new Map()
    },
    MenuBarManager: { registerAppMenu: () => { }, setActiveApp: () => { } },
    MediaViewerRegistry: { register: () => { } },
    addEventListener: () => { },
    removeEventListener: () => { }
  };
  const docFunc = new Function('window', docViewerJs + '\nreturn window.DocViewerApp;');
  const docPlugin = docFunc(fakeWindow);
  await docPlugin.open({ path: 'test.md', name: 'test.md', extension: 'md', file_url: 'test.md' }, {}, {
    state: { filteredFiles: [], files: [], isAdmin: true },
    t: (k) => k,
    escapeHtml: (s) => s
  });
  assert("doc-viewer viewer.js open() s'exécute sans ReferenceError ou TDZ", true);
} catch (e) {
  assert("doc-viewer viewer.js open() s'exécute sans ReferenceError ou TDZ", false, e.stack);
}

// 2. Maps
const mapsManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'maps', 'manifest.json'), 'utf8'));
const mapsJs = fs.readFileSync(path.join(rootDir, 'apps', 'maps', 'maps.js'), 'utf8');
assert("maps manifest déclare moveTo et whereIam", !!mapsManifest.commands.moveTo && !!mapsManifest.commands.whereIam);
assert("maps maps.js implémente moveTo(params) dans MapsInstance", mapsJs.includes('moveTo(params = {})'));
assert("maps maps.js implémente whereIam() dans MapsInstance", mapsJs.includes('whereIam()'));
assert("maps maps.js implémente whereIam(winId) dans WebOSMapsApp", mapsJs.includes('whereIam(winId = null)'));
assert("maps maps.js implémente moveTo(params, winId) dans WebOSMapsApp", mapsJs.includes('moveTo(params = {}, winId = null)'));
assert("maps maps.js implémente handleCommand dans WebOSMapsApp", mapsJs.includes('handleCommand(command, params = {}, winId = null)'));
assert("maps maps.js extrait et stocke initialCenter depuis options.lat/lng/zoom", mapsJs.includes('this.initialCenter ='));
assert("maps maps.js préserve initialCenter dans renderMapContent sans être écrasé par recenterMap", mapsJs.includes('if (this.initialCenter) {'));

// Test d'exécution MapsInstance avec coordonnées initiales
try {
  let createdMapCenter = null;
  let createdMapZoom = null;
  const fakeL = {
    tileLayer: () => ({ addTo: () => { } }),
    map: (container, opts) => {
      createdMapCenter = opts.center;
      createdMapZoom = opts.zoom;
      return {
        addLayer: () => { },
        setView: (c, z) => { createdMapCenter = c; createdMapZoom = z; },
        remove: () => { },
        invalidateSize: () => { }
      };
    },
    markerClusterGroup: () => ({ addLayer: () => { }, clearLayers: () => { }, getBounds: () => null })
  };
  const fakeWinMaps = {
    document: {
      getElementById: () => ({ querySelectorAll: () => [], querySelector: () => null }),
      querySelector: () => null,
      querySelectorAll: () => []
    },
    L: fakeL,
    WebOSApp: class {
      constructor(manifest) { this.manifest = manifest; }
      t(k) { return k; }
      escapeHtml(s) { return String(s || ''); }
    },
    WindowManager: { createWindow: (w) => w, focusWindow: () => { }, setTitle: () => { } },
    sys: {
      appManager: { getAppTitle: () => 'Maps', registerInstance: () => { } },
      api: { get: async () => ({ success: true, files: [] }) }
    }
  };
  const mapsFunc = new Function('window', mapsJs + '\nreturn window.mapsApp;');
  const appInstance = mapsFunc(fakeWinMaps);
  const inst = appInstance.open({ files: [], lat: 48.8566, lng: 2.3522, zoom: 12 });
  assert("maps open() avec lat/lng initialise initialCenter correctement", inst.initialCenter && inst.initialCenter.lat === 48.8566 && inst.initialCenter.lng === 2.3522 && inst.initialCenter.zoom === 12);
  inst.initMapCanvas();
  assert("maps initMapCanvas() utilise les coordonnées initiales spécifiées", createdMapCenter && createdMapCenter[0] === 48.8566 && createdMapCenter[1] === 2.3522 && createdMapZoom === 12);
  inst.renderMapContent();
  assert("maps renderMapContent() respecte initialCenter sans l'écraser", createdMapCenter && createdMapCenter[0] === 48.8566 && createdMapCenter[1] === 2.3522);
} catch (e) {
  assert("maps exécution avec coordonnées initiales", false, e.stack);
}

// 3. Image-Viewer
const imgViewerManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'image-viewer', 'manifest.json'), 'utf8'));
const imgViewerJs = fs.readFileSync(path.join(rootDir, 'apps', 'image-viewer', 'viewer.js'), 'utf8');
assert("image-viewer manifest déclare zoom et move", !!imgViewerManifest.commands.zoom && !!imgViewerManifest.commands.move);
assert("image-viewer viewer.js implémente zoom(params, cleanPathId)", imgViewerJs.includes('zoom(params = {}, cleanPathId = null)'));
assert("image-viewer viewer.js implémente move(params, cleanPathId)", imgViewerJs.includes('move(params = {}, cleanPathId = null)'));
assert("image-viewer viewer.js implémente handleCommand", imgViewerJs.includes('handleCommand(command, params = {}, winId = null)'));

// 4. Video & Audio Player
const videoManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'video-player', 'manifest.json'), 'utf8'));
const audioManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'audio-player', 'manifest.json'), 'utf8'));
assert("video-player manifest déclare seekTo et playbackRate", !!videoManifest.commands.seekTo && !!videoManifest.commands.playbackRate);
assert("audio-player manifest déclare seekTo et playbackRate", !!audioManifest.commands.seekTo && !!audioManifest.commands.playbackRate);

// 5. AppManager & Autorun Engine
const appManagerJs = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'AppManager.js'), 'utf8');
const autorunEngineJs = fs.readFileSync(path.join(rootDir, 'apps', 'explorer', 'autorun-engine.js'), 'utf8');
assert("AppManager dispatchCommand gère whereIam et moveTo pour maps", appManagerJs.includes("command === 'whereIam'") && appManagerJs.includes("command === 'moveTo'"));
assert("AppManager dispatchCommand gère seekTo et playbackRate pour audio/vidéo", appManagerJs.includes("command === 'seekTo'") && appManagerJs.includes("command === 'playbackRate'"));
assert("autorun-engine transmet lat, lng, zoom lors de openApp maps", autorunEngineJs.includes('mapOptions.lat = Number(lat)') && autorunEngineJs.includes('mapOptions.lng = Number(rawLng)'));

// 6. Autorun Studio Capture Maps
assert("Autorun Studio intègre le bouton 'Capturer depuis Maps'", autorunEditorJs.includes('data-step-capture-map'));
assert("Autorun Studio implémente captureMapPosition(stepIdx)", autorunEditorJs.includes('captureMapPosition(stepIdx)'));
assert("Autorun Studio getCommandsForApp expose moveTo et whereIam", autorunEditorJs.includes('moveTo:') && autorunEditorJs.includes('whereIam:'));
assert("Autorun Studio getCommandsForApp expose scrollTo et searchText", autorunEditorJs.includes('scrollTo:') && autorunEditorJs.includes('searchText:'));
assert("Autorun Studio getCommandsForApp expose zoom et move pour image", autorunEditorJs.includes('zoom:') && autorunEditorJs.includes('move:'));
assert("Autorun Studio getCommandsForApp expose seekTo pour video et audio", autorunEditorJs.includes('seekTo:'));

// 8. Doc-Viewer Upgrades (GFM, KaTeX, Prism, HTML preview, LaTeX) & WebOS Browser
console.log("\n🌐 [8/8] Conformité Doc-Viewer Avancé & Navigateur WebOS...");
const docViewerCss = fs.readFileSync(path.join(rootDir, 'apps', 'doc-viewer', 'viewer.css'), 'utf8');

assert("doc-viewer manifest supporte htm, tex, latex, yaml", ['htm', 'tex', 'latex', 'yaml', 'yml'].every(ext => docViewerManifest.extensions.includes(ext)));
assert("doc-viewer manifest déclare markdown-gfm, html-preview, latex-render", ['markdown-gfm', 'html-preview', 'latex-render'].every(cap => docViewerManifest.capabilities.includes(cap)));
assert("doc-viewer viewer.js implémente loadMarkdownEngines", docViewerJs.includes('loadMarkdownEngines'));
assert("doc-viewer viewer.js implémente loadLatexEngine", docViewerJs.includes('loadLatexEngine'));
assert("doc-viewer viewer.js implémente fallbackPureJsMarkdown", docViewerJs.includes('fallbackPureJsMarkdown'));
assert("doc-viewer viewer.js implémente le support TeX/LaTeX et bascule code source", docViewerJs.includes('isTex') && docViewerJs.includes('docTexViewToggleBtn'));
assert("doc-viewer viewer.js implémente le support HTML preview iframe et bascule", docViewerJs.includes('isHtml') && docViewerJs.includes('docHtmlViewToggleBtn'));
assert("doc-viewer viewer.css intègre md-codeblock, md-alert, doc-latex-render et doc-html-frame",
  docViewerCss.includes('.md-codeblock-container') &&
  docViewerCss.includes('.md-alert') &&
  docViewerCss.includes('.doc-latex-render') &&
  docViewerCss.includes('.doc-html-frame')
);

// Browser standalone app
const browserManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'browser', 'manifest.json'), 'utf8'));
const browserJs = fs.readFileSync(path.join(rootDir, 'apps', 'browser', 'app.js'), 'utf8');
const browserCss = fs.readFileSync(path.join(rootDir, 'apps', 'browser', 'style.css'), 'utf8');

assert("browser manifest valide avec ID 'browser' et catégorie 'utilities'", browserManifest.id === 'browser' && browserManifest.category === 'utilities');
assert("browser app.js hérite de WebOSApp", browserJs.includes('extends WebOSApp'));
assert("browser app.js implémente la navigation multi-onglets (addTab, switchTab, closeTab)",
  browserJs.includes('addTab(') && browserJs.includes('switchTab(') && browserJs.includes('closeTab(')
);
assert("browser app.js implémente normalizeUrl et recherche web", browserJs.includes('normalizeUrl(') && browserJs.includes('duckduckgo.com'));
assert("browser app.js implémente getEffectiveIframeUrl et toggleProxy", browserJs.includes('getEffectiveIframeUrl(') && browserJs.includes('toggleProxy('));
assert("browser style.css intègre browser-proxy-btn et browser-omnibar-box.proxified",
  browserCss.includes('.browser-proxy-btn') && browserCss.includes('.browser-omnibar-box.proxified')
);

// Test runtime BrowserApp
try {
  const fakeWinBrowser = {
    document: {
      createElement: (t) => {
        const el = {
          tagName: t.toUpperCase(),
          className: '',
          style: {},
          children: [],
          dataset: {},
          appendChild: (c) => { el.children.push(c); return c; },
          addEventListener: () => { },
          remove: () => { },
          querySelector: () => null,
          querySelectorAll: () => []
        };
        return el;
      },
      getElementById: () => null,
      querySelector: () => null,
      querySelectorAll: () => []
    },
    WebOSApp: class {
      constructor(manifest) { this.manifest = manifest; }
      t(k) { return k; }
      escapeHtml(s) { return String(s || ''); }
    },
    WindowManager: { createWindow: (w) => w, focusWindow: () => { }, setTitle: () => { } },
    sys: {
      appManager: { getAppTitle: () => 'Browser', registerInstance: () => { } },
      storage: { get: () => null, set: () => { } }
    }
  };
  const browserFunc = new Function('window', browserJs + '\nreturn window.BrowserApp;');
  const browserInst = browserFunc(fakeWinBrowser);
  assert("browser exporte window.BrowserApp et window.WebOSBrowserApp", typeof fakeWinBrowser.WebOSBrowserApp === 'function' && typeof browserInst === 'object');
  assert("browser instancié sans erreur", !!browserInst);
  const tab1 = browserInst.addTab('https://wikipedia.org');
  assert("browser addTab crée un onglet", !!tab1 && tab1.url === 'https://wikipedia.org');
  const norm1 = browserInst.normalizeUrl('google.com');
  assert("browser normalizeUrl préfixe https://", norm1 === 'https://google.com');
  const normSearch = browserInst.normalizeUrl('recherche simple');
  assert("browser normalizeUrl transforme requête en recherche DuckDuckGo", normSearch.includes('duckduckgo.com/?q=recherche'));

  // Test proxy mode routing & sandbox isolation
  browserInst.useProxy = false;
  assert("browser getEffectiveIframeUrl en mode direct renvoie l'URL directe", browserInst.getEffectiveIframeUrl('https://example.com') === 'https://example.com');
  browserInst.useProxy = true;
  const proxiedUrl = browserInst.getEffectiveIframeUrl('https://example.com');
  assert("browser getEffectiveIframeUrl en mode proxy route vers api.php?action=browser_proxy", proxiedUrl.includes('api.php?action=browser_proxy&url='));
  assert("browser getIframeSandbox retire allow-same-origin en mode proxy (anti-XSS)", !browserInst.getIframeSandbox(proxiedUrl).includes('allow-same-origin'));
  assert("browser getIframeSandbox conserve allow-scripts et allow-forms en mode proxy", browserInst.getIframeSandbox(proxiedUrl).includes('allow-scripts') && browserInst.getIframeSandbox(proxiedUrl).includes('allow-forms'));
  assert("browser getEffectiveIframeUrl laisse les fichiers locaux directs même en mode proxy", browserInst.getEffectiveIframeUrl('storage/test.html') === 'storage/test.html');
  browserInst.toggleProxy();
  assert("browser toggleProxy bascule l'état useProxy", browserInst.useProxy === false);
} catch (e) {
  assert("browser exécution runtime", false, e.stack);
}

// -------------------------------------------------------------
// 9. Vérification des Fonctionnalités Tribune (Layout Mobile & Envoi Programmé)
// -------------------------------------------------------------
console.log('\n🦆 [9/9] Vérification Tribune Libre (Layout Mobile 2 Lignes & Envois Programmés)...');

const tribuneCssPath = path.join(appsDir, 'tribune', 'app.css');
const tribuneJsPath = path.join(appsDir, 'tribune', 'app.js');
const tribuneCss = fs.readFileSync(tribuneCssPath, 'utf8');
const tribuneJs = fs.readFileSync(tribuneJsPath, 'utf8');

// Test Mobile CSS Layout
assert("Tribune CSS déclare le conteneur avec container-type inline-size", tribuneCss.includes('container-type: inline-size'));
assert("Tribune CSS déclare la media query mobile @media (max-width: 768px)", tribuneCss.includes('@media (max-width: 768px)'));
assert("Tribune CSS mobile applique flex-wrap: wrap sur .tribune-post-row", tribuneCss.includes('.tribune-post-row') && tribuneCss.includes('flex-wrap: wrap'));
assert("Tribune CSS mobile alloue 100% de largeur pour .tribune-message (Ligne 2)", tribuneCss.includes('flex-basis: 100%') && tribuneCss.includes('width: 100%'));
assert("Tribune CSS mobile réinitialise .tribune-login-container à width: auto (Ligne 1)", tribuneCss.includes('.tribune-login-container') && tribuneCss.includes('width: auto'));
assert("Tribune CSS intègre le support des Container Queries (@container (max-width: 600px))", tribuneCss.includes('@container (max-width: 600px)'));
assert("Tribune CSS stylise le champ textarea .schedule-msg-input", tribuneCss.includes('.schedule-msg-input'));

// Test Tribune JS Scheduling Logic
assert("Tribune JS intègre le champ textarea #tribuneScheduleMsgInput dans le popover", tribuneJs.includes('id="tribuneScheduleMsgInput"'));
assert("Tribune JS utilise step=\"60\" sur #tribuneScheduleDatetime", tribuneJs.includes('id="tribuneScheduleDatetime" step="60"'));
assert("Tribune JS synchronise le texte du message entre la barre et le popover", tribuneJs.includes('scheduleMsgInput.addEventListener(\'input\''));
assert("Tribune JS envoie tribune_schedule_post via this.api.post", tribuneJs.includes("this.api.post('tribune_schedule_post'"));
assert("Tribune JS gère la fermeture au clic en dehors (#tribuneSchedulePopover)", tribuneJs.includes('!e.target.closest(\'#tribuneSchedulePopover\')'));
assert("Tribune JS rafraîchit le feed quand un message programmé est publié", tribuneJs.includes('this.lastScheduledCount > count'));
assert("Tribune JS ne déclenche plus alert() sur succès OAuth2", !tribuneJs.includes("alert(this.t('tribune.oauth_success')"));
assert("Tribune JS implémente refreshOAuthTokenSilently avec tribune_oauth_refresh et relance auto sur post", tribuneJs.includes('refreshOAuthTokenSilently') && tribuneJs.includes('tribune_oauth_refresh') && tribuneJs.includes('isRetry'));

// Phase 3 Quality & Compliance Gates (QUAL-01..QUAL-05)
const collectJsFiles = (dir, acc = []) => {
  if (!fs.existsSync(dir)) return acc;
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    if (entry.name.startsWith('.') || entry.name === 'ffs-apps' || entry.name === 'external') continue;
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      // Skip third-party standalone HTML/WASM bundles (index.html without native manifest.json)
      if (fs.existsSync(path.join(full, 'index.html')) && !fs.existsSync(path.join(full, 'manifest.json'))) continue;
      collectJsFiles(full, acc);
    }
    else if (entry.name.endsWith('.js')) acc.push(full);
  }
  return acc;
};
const allJsFiles = [
  ...collectJsFiles(path.join(rootDir, 'apps')),
  ...collectJsFiles(path.join(rootDir, 'system', 'userland')),
  path.join(rootDir, 'js', 'desktop.js')
].filter(f => fs.existsSync(f));

const fallbackOffenders = allJsFiles.filter(f => /\.t\(\s*['"][^'"]+['"][^)]*\)\s*\|\|/.test(fs.readFileSync(f, 'utf8')));
assert("QUAL-01: Zéro fallback hardcodé .t('key') || '...' dans tout le code JS", fallbackOffenders.length === 0, fallbackOffenders.join(', '));

const appsJsFiles = collectJsFiles(path.join(rootDir, 'apps'));
const rawFetchOffenders = appsJsFiles.filter(f => /\bfetch\s*\(/.test(fs.readFileSync(f, 'utf8')));
assert("QUAL-02: Zéro appel fetch() brut dans apps/ (passage par SyscallClient)", rawFetchOffenders.length === 0, rawFetchOffenders.join(', '));

const galleryCssSrc = fs.readFileSync(path.join(rootDir, 'css', 'gallery.css'), 'utf8');
const qualIndexPhpSrc = fs.readFileSync(path.join(rootDir, 'index.php'), 'utf8');
assert("QUAL-03: Aucun @import Google Fonts dans css/gallery.css ni index.php", !galleryCssSrc.includes('fonts.googleapis.com') && !qualIndexPhpSrc.includes('fonts.googleapis.com'));
assert("QUAL-03: index.php charge Leaflet & MarkerCluster en local (zéro CDN unpkg) avec SRI integrity",
  !qualIndexPhpSrc.includes('unpkg.com') &&
  qualIndexPhpSrc.includes('assets/vendor/leaflet/leaflet.js') &&
  qualIndexPhpSrc.includes('leaflet.markercluster.js" integrity="sha384-') &&
  fs.existsSync(path.join(rootDir, 'assets', 'vendor', 'leaflet', 'leaflet.js')) &&
  fs.existsSync(path.join(rootDir, 'assets', 'vendor', 'leaflet', 'LICENSE-LEAFLET')));
assert("QUAL-04: Modèle storage/tribune_messages.example.json présent", fs.existsSync(path.join(rootDir, 'storage', 'tribune_messages.example.json')));
assert("QUAL-05: Contrôleurs backend Tribune extraits (Upload, Scheduler, Proxy)",
  fs.existsSync(path.join(rootDir, 'apps', 'tribune', 'backend', 'TribuneUploadController.php')) &&
  fs.existsSync(path.join(rootDir, 'apps', 'tribune', 'backend', 'TribuneSchedulerController.php')) &&
  fs.existsSync(path.join(rootDir, 'apps', 'tribune', 'backend', 'TribuneProxyController.php')));
assert("QUAL-05: Feuilles CSS modulaires gallery-features.css et gallery-overlays.css extraites",
  fs.existsSync(path.join(rootDir, 'css', 'gallery-features.css')) &&
  fs.existsSync(path.join(rootDir, 'css', 'gallery-overlays.css')));

// Test Date Parsing & Formatting Functions
const fakeLocalStorage = {
  store: {},
  getItem(k) { return this.store[k] || null; },
  setItem(k, v) { this.store[k] = String(v); },
  removeItem(k) { delete this.store[k]; }
};
global.localStorage = fakeLocalStorage;

const fakeDoc = {
  addEventListener: () => { },
  getElementById: () => null,
  querySelector: () => null,
  querySelectorAll: () => []
};
global.document = fakeDoc;

const fakeWinTribune = {
  navigator: { userAgent: 'NodeTest' },
  localStorage: fakeLocalStorage,
  document: fakeDoc,
  addEventListener: () => { },
  sys: {
    api: {
      forApp: () => ({ get: async () => ({}), post: async () => ({}), url: () => '' })
    },
    i18n: { t: (k) => k }
  }
};
const tribuneFunc = new Function('window', 'localStorage', 'document', tribuneJs + '\nreturn window.tribuneApp;');
const tribuneInst = tribuneFunc(fakeWinTribune, fakeLocalStorage, fakeDoc);

assert("Tribune instancié avec succès", !!tribuneInst);
const testDate = new Date(2026, 8, 13, 15, 45, 0); // 13 sept 2026 15:45
const formattedIso = tribuneInst.formatLocalIsoString(testDate);
assert("formatLocalIsoString produit YYYY-MM-DDTHH:mm valide", formattedIso === '2026-09-13T15:45');

const parsedDate = tribuneInst.parseLocalDateTime('2026-09-13T15:45');
assert("parseLocalDateTime analyse avec succès une chaîne datetime YYYY-MM-DDTHH:mm", !!parsedDate && parsedDate.getFullYear() === 2026 && parsedDate.getMonth() === 8 && parsedDate.getDate() === 13 && parsedDate.getHours() === 15 && parsedDate.getMinutes() === 45);

const parsedDateSec = tribuneInst.parseLocalDateTime('2026-09-13T15:45:30');
assert("parseLocalDateTime supporte les secondes optionnelles", !!parsedDateSec && parsedDateSec.getSeconds() === 30);

// -------------------------------------------------------------
// 10. Hôte d'Applications Web Autonomes (WebAppHost, Menus, Fenêtrage & Associations)
// -------------------------------------------------------------
console.log('\n🧩 [10/10] Hôte d\'Applications Web Tierces (WebAppHost, Menus, Fenêtres & Ouvrir avec)...');

const webAppHostPath = path.join(rootDir, 'system', 'userland', 'core', 'WebAppHost.js');
const appMgrPath = path.join(rootDir, 'system', 'userland', 'core', 'AppManager.js');
const mediaRegPath = path.join(rootDir, 'system', 'userland', 'core', 'MediaViewerRegistry.js');
const indexPhpPath = path.join(rootDir, 'index.php');

assert("Fichier system/userland/core/WebAppHost.js présent", fs.existsSync(webAppHostPath));
const indexPhpSrc = fs.readFileSync(indexPhpPath, 'utf8');
assert("index.php charge system/userland/core/WebAppHost.js", indexPhpSrc.includes('system/userland/core/WebAppHost.js'));

const expTplSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'template.php'), 'utf8');
const expJsSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'explorer.js'), 'utf8');
assert("Explorer template.php intègre .inspector-open-with-section", expTplSrc.includes('inspector-open-with-section'));
assert("Explorer explorer.js implémente showFileContextMenu (Ouvrir avec)", expJsSrc.includes('showFileContextMenu('));

['fr', 'en', 'ja'].forEach(lang => {
  const loc = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', `${lang}.json`), 'utf8'));
  const tr = loc.translations || loc;
  assert(`Locale [${lang}] déclare explorer.open_with et webapp.menu_file`, !!tr['explorer.open_with'] && !!tr['webapp.menu_file']);
});

try {
  const iconHelperCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'IconHelper.js'), 'utf8');
  const appMgrCode = fs.readFileSync(appMgrPath, 'utf8');
  const mediaRegCode = fs.readFileSync(mediaRegPath, 'utf8');
  const webAppHostCode = fs.readFileSync(webAppHostPath, 'utf8');

  const createdWindows = [];
  const registeredMenus = new Map();
  const fakeDom = {
    readyState: 'complete',
    documentElement: { lang: 'fr' },
    head: { appendChild: () => { } },
    body: { contains: () => false },
    getElementById: () => null,
    createElement: () => ({ style: {}, addEventListener: () => { } }),
    addEventListener: () => { }
  };

  const sandboxWin = {
    innerWidth: 1440,
    innerHeight: 900,
    document: fakeDom,
    localStorage: { getItem: () => null, setItem: () => { } },
    ATELIER_DISABLED_APPS: [],
    ATELIER_DISCOVERED_APPS: {
      'image-viewer': {
        id: 'image-viewer',
        name: 'Image Viewer',
        icon: '🖼️',
        category: 'viewer',
        distribution: 'native',
        manifest: {
          id: 'image-viewer',
          name: 'Image Viewer',
          icon: '🖼️',
          category: 'viewer',
          extensions: ['jpg', 'png', 'webp'],
          mimeTypes: ['image/*']
        }
      },
      'mock-studio': {
        id: 'mock-studio',
        name: 'MockStudio',
        icon: '🎨',
        icon_url: 'https://raw.githubusercontent.com/example/mock-studio/main/icon.png',
        category: 'media',
        distribution: 'standalone-web',
        html_entry: 'apps/mock-studio-web-1.0.0/index.html',
        manifest: {
          id: 'mock-studio',
          name: 'MockStudio',
          version: '1.0.0',
          icon: '🎨',
          icon_url: 'https://raw.githubusercontent.com/example/mock-studio/main/icon.png',
          category: 'media',
          distribution: 'standalone-web',
          runtime: 'iframe',
          synthetic: true,
          entry: { html: 'apps/mock-studio-web-1.0.0/index.html' },
          extensions: ['psd', 'xcf', 'png', 'jpg'],
          mimeTypes: ['image/vnd.adobe.photoshop', 'image/png', 'image/jpeg'],
          rendererFlags: [{ flag: 'webgl', label: 'WebGL2' }, { flag: 'cpu', label: 'CPU Canvas' }],
          window: { width: 1180, height: 760, resizable: true }
        }
      }
    },
    WindowManager: {
      windows: new Map(),
      createWindow: (cfg) => {
        createdWindows.push(cfg);
        return { id: cfg.id, element: {} };
      },
      focusWindow: () => { },
      setTitle: () => { }
    },
    MenuBarManager: {
      registerAppMenu: (id, def) => registeredMenus.set(id, def),
      setActiveApp: () => { }
    },
    I18nEngine: { t: (k) => k }
  };

  new Function('window', 'document', 'localStorage', iconHelperCode)(sandboxWin, fakeDom, sandboxWin.localStorage);
  new Function('window', 'document', 'localStorage', mediaRegCode)(sandboxWin, fakeDom, sandboxWin.localStorage);
  sandboxWin.MediaViewerRegistry.register({
    id: 'image-viewer',
    priority: 100,
    extensions: ['jpg', 'png', 'webp'],
    open: () => 'opened-native-image-viewer'
  });

  new Function('window', 'document', 'localStorage', appMgrCode)(sandboxWin, fakeDom, sandboxWin.localStorage);
  new Function('window', 'document', 'localStorage', webAppHostCode)(sandboxWin, fakeDom, sandboxWin.localStorage);

  const hostInst = sandboxWin.WebAppHost.get('mock-studio');
  assert("WebAppHost monte automatiquement l'app autonome mock-studio", !!hostInst);
  const studioMenu = registeredMenus.get('mock-studio') || [];
  assert("WebAppHost enregistre le badge icône + les 3 menus contextuels dans MenuBarManager", Array.isArray(studioMenu) && studioMenu.length === 4 && studioMenu[0].badge === true && studioMenu[0].iconHtml.includes('webos-app-icon-img'));

  const viewMenu = studioMenu.find(m => m.id === 'view');
  assert("WebAppHost ajoute les sélecteurs de moteur de rendu (?webgl/?cpu) dans le menu Affichage", !!viewMenu && viewMenu.items.some(i => i.id === 'renderer-webgl'));

  // File association priorities
  const defaultForJpg = sandboxWin.AppManager.getAppForFile({ name: 'a.jpg', extension: 'jpg', category: 'image' });
  const defaultForPsd = sandboxWin.AppManager.getAppForFile({ name: 'a.psd', extension: 'psd', category: 'other' });
  assert("AppManager préserve image-viewer comme défaut pour .jpg", defaultForJpg && defaultForJpg.manifest.id === 'image-viewer');
  assert("AppManager associe automatiquement .psd à mock-studio", defaultForPsd && defaultForPsd.manifest.id === 'mock-studio');

  const appsForPng = sandboxWin.AppManager.getAppsForFile({ name: 'a.png', extension: 'png', category: 'image' });
  assert("AppManager.getAppsForFile('.png') retourne image-viewer ET mock-studio (Ouvrir avec)", appsForPng.length === 2 && appsForPng[0].id === 'image-viewer' && appsForPng[1].id === 'mock-studio');

  const viewerForJpg = sandboxWin.MediaViewerRegistry.findViewer({ name: 'a.jpg', extension: 'jpg' });
  const viewerForPsd = sandboxWin.MediaViewerRegistry.findViewer({ name: 'a.psd', extension: 'psd' });
  assert("MediaViewerRegistry préserve la priorité native (image-viewer) pour .jpg", viewerForJpg && viewerForJpg.id === 'image-viewer');
  assert("MediaViewerRegistry sélectionne mock-studio pour .psd", viewerForPsd && viewerForPsd.id === 'mock-studio');

  // Verify fallbackExtensions: specialized standalone spreadsheet app beats doc-viewer fallback card for .xls/.xlsx
  sandboxWin.AppManager.registerApp({ id: 'doc-viewer', name: 'Doc Viewer', extensions: ['pdf', 'xls', 'xlsx'], fallbackExtensions: ['xls', 'xlsx'] }, null);
  sandboxWin.AppManager.registerApp({ id: 'mock-grid', name: 'GridCraft', runtime: 'iframe', distribution: 'standalone-web', extensions: ['xls', 'xlsx', 'ods', 'csv'] }, null);
  const defaultForXls = sandboxWin.AppManager.getAppForFile({ name: 'Budget.xls', extension: 'xls', category: 'doc' });
  const defaultForPdf = sandboxWin.AppManager.getAppForFile({ name: 'Notice.pdf', extension: 'pdf', category: 'doc' });
  assert("AppManager donne priorité à l'app spécialisée (GridCraft) sur doc-viewer fallbackExtensions pour .xls (tout en gardant .pdf sur doc-viewer)",
    defaultForXls && defaultForXls.manifest.id === 'mock-grid' &&
    defaultForPdf && defaultForPdf.manifest.id === 'doc-viewer'
  );

  // Windowing test
  sandboxWin.AppManager.launchApp('mock-studio', { file: { name: 'design.psd', path: 'art/design.psd', extension: 'psd' } });
  assert("AppManager.launchApp('mock-studio', {file}) crée une fenêtre WindowManager dédiée", createdWindows.length === 1 && createdWindows[0].appId === 'mock-studio');
  assert("La fenêtre créée embarque l'iframe avec allow fullscreen/clipboard et titre du fichier", createdWindows[0].title.includes('design.psd') && createdWindows[0].content.includes('apps/mock-studio-web-1.0.0/index.html') && createdWindows[0].content.includes('allow="fullscreen; clipboard-read; clipboard-write"') && !createdWindows[0].content.includes('allowfullscreen'));
  assert("AppManager.getAppIcon('mock-studio') rend l'image d'icône avec repli emoji hors-ligne", sandboxWin.AppManager.getAppIcon('mock-studio').includes('<img src="https://raw.githubusercontent.com/example/mock-studio/main/icon.png"') && sandboxWin.AppManager.getAppIcon('mock-studio').includes('🎨'));
  assert("La fenêtre créée utilise l'icône image de l'application tierce", createdWindows[0].icon.includes('webos-app-icon-img'));
  assert("La fenêtre créée inclut l'overlay de démarrage WebOS (.webapp-boot-overlay)", createdWindows[0].content.includes('webapp-boot-overlay'));
  hostInst.manifest.openFileParam = 'file';
  const querySrc = hostInst.getEffectiveSrc({ name: 'doc.pdf', path: 'docs/doc.pdf', file_url: 'system/endpoints/thumb.php?file=docs%2Fdoc.pdf&raw=1' });
  assert("WebAppHost.getEffectiveSrc injecte ?file=... quand openFileParam est déclaré", querySrc.includes('?file=') && querySrc.includes('doc.pdf'));
  hostInst.hostBridge = { mode: 'parent', prefix: 'gridcraft', supportsAuthor: true, supportsChrome: true, supportsBlank: true };
  sandboxWin.ATELIER_CURRENT_USER = { username: 'alice', display_name: 'Alice' };
  const hostBridgeSrc = hostInst.getEffectiveSrc({ name: 'budget.xlsx', path: 'ext://1/budget.xlsx', file_url: 'system/endpoints/thumb.php?file=ext%3A%2F%2F1%2Fbudget.xlsx&raw=1' });
  assert("Lot 1 WebAppHost: ?host=parent injecte host=parent, chrome=notitlebar, blank et author=<user>",
    hostBridgeSrc.includes('host=parent') &&
    hostBridgeSrc.includes('chrome=notitlebar') &&
    hostBridgeSrc.includes('blank') &&
    hostBridgeSrc.includes('author=Alice') &&
    typeof hostInst.bindHostBridgeListener === 'function' &&
    typeof hostInst.sendFileViaHostBridge === 'function' &&
    typeof hostInst.handleHostBridgeSave === 'function'
  );
  hostInst.hostBridge = null;
  assert("IconHelper.isSafeIconUrl rejette javascript: et traversal ..", !sandboxWin.IconHelper.isSafeIconUrl('javascript:alert(1)') && !sandboxWin.IconHelper.isSafeIconUrl('apps/../etc/passwd.png'));
} catch (e) {
  assert("WebAppHost exécution runtime", false, e.stack);
}

// -------------------------------------------------------------
// 11. FEAT-04 : Calculatrice Scientifique, Programmeur & Traceur 2D (apps/graphing-calc)
// -------------------------------------------------------------
console.log('\n📐 [11/11] FEAT-04 : Calculatrice Scientifique, Programmeur & Traceur Canvas 2D...');
try {
  const gcalcDir = path.join(appsDir, 'graphing-calc');
  const engineSrc = fs.readFileSync(path.join(gcalcDir, 'math-engine.js'), 'utf8');
  const plotterSrc = fs.readFileSync(path.join(gcalcDir, 'plotter.js'), 'utf8');
  const appSrc = fs.readFileSync(path.join(gcalcDir, 'app.js'), 'utf8');

  const gcalcAllCode = (engineSrc + plotterSrc + appSrc).replace(/\/\*[\s\S]*?\*\//g, '').replace(/\/\/.*$/gm, '');
  assert("FEAT-04: Zéro eval() ou new Function() dans apps/graphing-calc/*",
    !/\beval\s*\(/.test(gcalcAllCode) &&
    !/\bnew\s+Function\s*\(/.test(gcalcAllCode)
  );

  const calcWin = {
    localStorage: { getItem: () => null, setItem: () => { }, removeItem: () => { } },
    devicePixelRatio: 1
  };
  new Function('window', engineSrc)(calcWin);
  new Function('window', plotterSrc)(calcWin);

  const E = calcWin.GraphingCalcEngine;
  assert("FEAT-04: GraphingCalcEngine chargé", !!E && typeof E.evaluate === 'function');
  assert("FEAT-04: Priorité opérateurs & puissance associative droite (2^3^2 = 512, -3^2 = -9)",
    E.evaluate('2^3^2') === 512 && E.evaluate('-3^2') === -9 && E.evaluate('2 + 3 * 4') === 14
  );
  assert("FEAT-04: Multiplication implicite (2pi, 3(1+2), 2x)",
    Math.abs(E.evaluate('2pi') - 2 * Math.PI) < 1e-12 &&
    E.evaluate('3(1+2)') === 9 &&
    E.evaluate('2x + 1', { x: 4 }) === 9
  );
  assert("FEAT-04: Fonctions scientifiques (DEG/RAD, factorielle, log, ln, ncr)",
    Math.abs(E.evaluate('sin(90)', {}, 'DEG') - 1) < 1e-12 &&
    Math.abs(E.evaluate('sin(pi/2)', {}, 'RAD') - 1) < 1e-12 &&
    E.evaluate('5!') === 120 &&
    Math.abs(E.evaluate('log(1000)') - 3) < 1e-12 &&
    Math.abs(E.evaluate('ln(e)') - 1) < 1e-12 &&
    E.evaluate('ncr(5, 2)') === 10
  );

  let injectionBlocked = false;
  try { E.evaluate('constructor.constructor("return 42")()'); } catch (err) { injectionBlocked = true; }
  assert("FEAT-04: Parseur rejette toute tentative d'injection JS", injectionBlocked);

  // Numerical analysis: roots, extrema, intersections
  const fnQuad = E.compile('x^2 - 4');
  const roots = E.findRoots(x => fnQuad({ x }), -5, 5);
  assert("FEAT-04: Détection racines de x^2 - 4 -> {-2, 2}",
    roots.length === 2 && Math.abs(roots[0].x + 2) < 1e-4 && Math.abs(roots[1].x - 2) < 1e-4
  );

  const fnCubic = E.compile('x^3 - 3*x');
  const extrema = E.findExtrema(x => fnCubic({ x }), -3, 3);
  assert("FEAT-04: Détection extrema de x^3 - 3x -> max(-1, 2) & min(1, -2)",
    extrema.length === 2 &&
    extrema[0].kind === 'max' && Math.abs(extrema[0].x + 1) < 1e-3 && Math.abs(extrema[0].y - 2) < 1e-3 &&
    extrema[1].kind === 'min' && Math.abs(extrema[1].x - 1) < 1e-3 && Math.abs(extrema[1].y + 2) < 1e-3
  );

  const fnA = E.compile('x^2');
  const fnB = E.compile('x + 2');
  const inter = E.findIntersections(x => fnA({ x }), x => fnB({ x }), -3, 4);
  assert("FEAT-04: Détection intersections de x^2 et x+2 -> (-1, 1) & (2, 4)",
    inter.length === 2 && Math.abs(inter[0].x + 1) < 1e-3 && Math.abs(inter[1].x - 2) < 1e-3
  );

  // Programmer mode (BigInt bitwise)
  const P = E.programmer;
  assert("FEAT-04: Mode Programmeur HEX/BIN/Signé/Bitwise (8-bit & 32-bit)",
    P.parseBase('FF', 16, 8) === 255n &&
    P.toSigned(255n, 8) === -1n &&
    P.bitwiseOp('AND', 0xF0n, 0x3Cn, 8) === 0x30n &&
    P.bitwiseOp('OR', 0x0Fn, 0xF0n, 8) === 0xFFn &&
    P.bitwiseOp('XOR', 0xAAn, 0xFFn, 8) === 0x55n &&
    P.bitwiseOp('NOT', 0n, 0n, 8) === 255n &&
    P.bitwiseOp('SHL', 1n, 7n, 8) === 128n &&
    P.formatBase(0xABn, 2, 8) === '1010 1011'
  );

  // App instantiation & 3-tab rendering smoke test
  const webosAppCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebOSApp.js'), 'utf8');
  const appDoc = {
    getElementById: () => null,
    addEventListener: () => { },
    removeEventListener: () => { }
  };
  const appWin = {
    localStorage: { getItem: () => null, setItem: () => { }, removeItem: () => { } },
    GraphingCalcEngine: E,
    GraphingCalcPlotter: calcWin.GraphingCalcPlotter,
    sys: { i18n: { t: (k, p) => p ? Object.entries(p).reduce((s, [a, b]) => s + ':' + b, k) : k } }
  };
  new Function('window', 'document', webosAppCode)(appWin, appDoc);
  new Function('window', 'document', appSrc)(appWin, appDoc);
  const inst = appWin.GraphingCalcApp;
  assert("FEAT-04: GraphingCalcApp s'instancie et expose 3 onglets (scientific, programmer, graph)",
    !!inst && Array.isArray(inst.tabs) && inst.tabs.length === 3
  );
  const htmlSci = inst.renderTab('scientific');
  const htmlProg = inst.renderTab('programmer');
  const htmlGraph = inst.renderTab('graph');
  assert("FEAT-04: Rendu HTML des 3 modes via renderTab() sans erreur (keypad, bit-grid, canvas)",
    htmlSci.includes('gcalcExprInput') && htmlProg.includes('gcalc-bit-grid') && htmlGraph.includes('gcalcCanvas')
  );
} catch (e) {
  assert("FEAT-04 exécution runtime", false, e.stack);
}

// -------------------------------------------------------------
// 12. FEAT-06 : Pont VFS Bidirectionnel pour Apps Externes (WebAppVfsBridge & FilePickerService)
// -------------------------------------------------------------
console.log('\n🔗 [12/12] FEAT-06 : Pont VFS Bidirectionnel (Open/Save Hook same-origin & postMessage)...');
try {
  const vfsBridgePath = path.join(rootDir, 'system', 'userland', 'core', 'WebAppVfsBridge.js');
  const pickerPath = path.join(rootDir, 'system', 'userland', 'services', 'FilePickerService.js');
  assert("FEAT-06: Fichier system/userland/core/WebAppVfsBridge.js présent", fs.existsSync(vfsBridgePath));
  assert("FEAT-06: index.php charge WebAppVfsBridge.js avant WebAppHost.js",
    indexPhpSrc.includes('system/userland/core/WebAppVfsBridge.js') &&
    indexPhpSrc.indexOf('WebAppVfsBridge.js') < indexPhpSrc.indexOf('WebAppHost.js')
  );

  const pickerCode = fs.readFileSync(pickerPath, 'utf8');
  const bridgeCode = fs.readFileSync(vfsBridgePath, 'utf8');

  // Test FilePickerService accept matcher
  const pickerWin = {
    sys: {},
    ATELIER_MIME_MAP: {
      'application/x-wordcraft': ['wcraft'],
      'application/vnd.oasis.opendocument.text': ['odt']
    },
    document: { addEventListener: () => { }, removeEventListener: () => { }, body: { appendChild: () => { }, getAttribute: () => 'dark' }, documentElement: { getAttribute: () => 'dark' } }
  };
  new Function('window', 'document', pickerCode)(pickerWin, pickerWin.document);
  const fp = pickerWin.sys.filePicker;
  assert("FEAT-06: FilePickerService expose pickFile, pickFolder et pickSaveLocation",
    typeof pickerWin.sys.pickFile === 'function' &&
    typeof pickerWin.sys.pickFolder === 'function' &&
    typeof pickerWin.sys.pickSaveLocation === 'function'
  );
  assert("FEAT-06: FilePickerService.matchesAccept gère extensions, wildcards et MIME dynamiques ATELIER_MIME_MAP",
    fp.matchesAccept({ name: 'art.psd', extension: 'psd', category: 'image' }, '.psd,.png') &&
    fp.matchesAccept({ name: 'doc.pdf', extension: 'pdf', category: 'doc' }, 'application/pdf') &&
    fp.matchesAccept({ name: 'note.odt', extension: 'odt', category: 'doc' }, 'application/vnd.oasis.opendocument.text') &&
    fp.matchesAccept({ name: 'draft.wcraft', extension: 'wcraft', category: 'doc' }, 'application/x-wordcraft') &&
    fp.matchesAccept({ name: 'pic.jpg', extension: 'jpg', category: 'image' }, 'image/*') &&
    !fp.matchesAccept({ name: 'song.mp3', extension: 'mp3', category: 'audio' }, 'image/*,application/pdf')
  );
  assert("FEAT-06 + Phase 1: FilePickerService intègre la barre des volumes montés (users/<name>, partages) et la navigation parent_path",
    pickerCode.includes('picker-volumes-bar') &&
    pickerCode.includes('renderVolumesBar') &&
    pickerCode.includes('currentUser.home_dir') &&
    pickerCode.includes('currentParentPath')
  );

  // Test WebAppVfsBridge hooks & security isolation
  const uploadedPayloads = [];
  const bridgeStorage = new Map();
  const bridgeWin = {
    location: { origin: 'https://gallery.local', href: 'https://gallery.local/' },
    localStorage: {
      getItem: (k) => (bridgeStorage.has(k) ? bridgeStorage.get(k) : null),
      setItem: (k, v) => bridgeStorage.set(k, String(v))
    },
    Blob: globalThis.Blob,
    File: globalThis.File || class MockFile { constructor(parts, name, opts) { this.parts = parts; this.name = name; this.type = opts?.type || ''; } },
    FormData: globalThis.FormData || class MockFD { constructor() { this.entries = {}; } append(k, v, n) { this.entries[k] = { v, n }; } },
    DOMException: globalThis.DOMException,
    fetch: async () => ({ ok: true, blob: async () => new Blob(['PDFDATA'], { type: 'application/pdf' }) }),
    addEventListener: () => { },
    sys: {
      i18n: { t: (k) => k },
      toast: { success: () => { }, error: () => { }, info: () => { } },
      api: {
        upload: async (action, fd) => {
          uploadedPayloads.push({ action, fd });
          return { success: true };
        }
      },
      pickFile: async () => ({ name: 'manual.pdf', path: 'docs/manual.pdf', extension: 'pdf' }),
      pickSaveLocation: async (opts) => ({ dir: 'exports', filename: opts.suggestedName || 'out.png', overwrite: true })
    }
  };
  new Function('window', bridgeCode)(bridgeWin);
  const bridge = bridgeWin.sys.webAppVfsBridge;

  assert("FEAT-06: pickerTypesToAccept convertit types W3C en chaîne accept",
    bridge.pickerTypesToAccept({ types: [{ accept: { 'image/png': ['.png'], 'application/pdf': ['.pdf'] } }] }) === '.png,.pdf'
  );

  const cfgDisabled = bridge.getBridgeConfig({ id: 'ext1', manifest: { vfsBridge: false } });
  const cfgNoSave = bridge.getBridgeConfig({ id: 'ext2', manifest: { vfsBridge: { hookSave: false } } });
  bridge.setEnabledForApp('ext3', false);
  const cfgUserOff = bridge.getBridgeConfig({ id: 'ext3', manifest: {} });
  assert("FEAT-06: Configuration vfsBridge respecte manifeste et préférence utilisateur localStorage",
    cfgDisabled.enabled === false && cfgNoSave.hookOpen === true && cfgNoSave.hookSave === false && cfgUserOff.enabled === false
  );

  // Cross-origin iframe must fail gracefully without throwing
  const crossOriginIframe = {
    get contentWindow() {
      return {
        get location() { throw new Error('SecurityError: Blocked a frame with origin'); }
      };
    }
  };
  assert("FEAT-06: Iframe cross-origin ignorée proprement sans exception SecurityError",
    bridge.attachToIframe(crossOriginIframe, { id: 'remote-app', manifest: {} }) === false
  );

  // Same-origin iframe hooking: showOpenFilePicker + createWritable save + blob anchor download capture
  class FakeInput { click() { this._nativeClicked = true; } }
  class FakeAnchor {
    constructor(href, dl) { this.href = href; this._dl = dl; }
    hasAttribute(k) { return k === 'download' && this._dl !== null; }
    getAttribute(k) { return k === 'href' ? this.href : (k === 'download' ? this._dl : null); }
    click() { this._nativeClicked = true; }
  }
  let createdBlobSeq = 0;
  class IframeRealmPromise extends Promise { }
  const fakeIframeWin = {
    location: { origin: 'https://gallery.local' },
    document: { addEventListener: () => { } },
    Promise: IframeRealmPromise,
    Blob: globalThis.Blob,
    File: bridgeWin.File,
    DOMException: globalThis.DOMException,
    URL: {
      createObjectURL: () => `blob:https://gallery.local/${++createdBlobSeq}`,
      revokeObjectURL: () => { }
    },
    HTMLInputElement: FakeInput,
    HTMLAnchorElement: FakeAnchor
  };
  const sameOriginIframe = { contentWindow: fakeIframeWin };
  const fakeAppInst = { id: 'artcraft', name: 'ArtCraft', manifest: {}, getAppTitle: () => 'ArtCraft' };
  const attached = bridge.attachToIframe(sameOriginIframe, fakeAppInst);
  assert("FEAT-06: attachToIframe installe les hooks Open/Save sur iframe same-origin",
    attached === true && typeof fakeIframeWin.showOpenFilePicker === 'function' && typeof fakeIframeWin.showSaveFilePicker === 'function'
  );

  // Verify W3C showOpenFilePicker & showSaveFilePicker return iframe's OWN Promise realm (wasm-bindgen JsFuture compatible!)
  const openPromise = fakeIframeWin.showOpenFilePicker({ types: [{ accept: { 'application/pdf': ['.pdf'] } }] });
  const savePromise = fakeIframeWin.showSaveFilePicker({ suggestedName: 'rapport.odt' });
  assert("FEAT-06: showOpenFilePicker et showSaveFilePicker retournent des instances de cw.Promise (compatibilité wasm-bindgen)",
    openPromise instanceof IframeRealmPromise && savePromise instanceof IframeRealmPromise
  );
  const handles = await openPromise;
  await savePromise;
  const openedFile = await handles[0].getFile();
  const writable = await handles[0].createWritable();
  await writable.write('UPDATED_PDF');
  await writable.close();
  assert("FEAT-06: showOpenFilePicker retourne un FileSystemFileHandle VFS (lecture + sauvegarde sur place)",
    handles.length === 1 && openedFile.name === 'manual.pdf' && uploadedPayloads.length === 1 && uploadedPayloads[0].action === 'upload_file'
  );

  // Verify blob URL capture + <a download> Save Hook even after immediate revokeObjectURL
  const expBlob = new Blob(['PNG_BYTES'], { type: 'image/png' });
  const expUrl = fakeIframeWin.URL.createObjectURL(expBlob);
  fakeIframeWin.URL.revokeObjectURL(expUrl);
  const fakeA = new FakeAnchor(expUrl, 'render.png');
  fakeA.click();
  await new Promise(r => setTimeout(r, 30));
  assert("FEAT-06: <a download href='blob:...'> capture le Blob et sauvegarde dans la Galerie via upload_file",
    uploadedPayloads.length === 2 && !fakeA._nativeClicked
  );

  // Verify postMessage protocol rejects spoofed sources and answers matched iframe
  const postedReplies = [];
  const matchedSrc = { postMessage: (data, origin) => postedReplies.push({ data, origin }) };
  const mockHostMgr = {
    instances: new Map([['artcraft', { id: 'artcraft', getAppTitle: () => 'ArtCraft', getIframeElement: () => ({ contentWindow: matchedSrc }) }]])
  };
  await bridge.handlePostMessage({ source: {}, origin: 'https://evil.example', data: { type: 'webos:vfs-pick', requestId: 'bad' } }, mockHostMgr);
  await bridge.handlePostMessage({ source: matchedSrc, origin: 'https://gallery.local', data: { type: 'webos:vfs-pick', requestId: 'ok1' } }, mockHostMgr);
  assert("FEAT-06: Protocole postMessage rejette les sources inconnues et répond à l'iframe authentifiée",
    postedReplies.length === 1 && postedReplies[0].data.requestId === 'ok1' && postedReplies[0].data.files.length === 1 && postedReplies[0].data.files[0].name === 'manual.pdf'
  );
} catch (e) {
  assert("FEAT-06 exécution runtime", false, e.stack);
}

// -------------------------------------------------------------
// 13. FEAT-09 : Guide & Kit Développeur (docs/apps-guide.md + apps/template-app)
// -------------------------------------------------------------
try {
  const guideSrc = fs.readFileSync(path.join(rootDir, 'docs', 'apps-guide.md'), 'utf8');
  const tmplJs = fs.readFileSync(path.join(appsDir, 'template-app', 'app.js'), 'utf8');
  const tmplBackend = fs.readFileSync(path.join(appsDir, 'template-app', 'backend', 'TemplateAppActions.php'), 'utf8');
  const tmplManifest = JSON.parse(fs.readFileSync(path.join(appsDir, 'template-app', 'manifest.json'), 'utf8'));
  const tFr = Object.keys(JSON.parse(fs.readFileSync(path.join(appsDir, 'template-app', 'locales', 'fr.json'), 'utf8')));
  const tEn = Object.keys(JSON.parse(fs.readFileSync(path.join(appsDir, 'template-app', 'locales', 'en.json'), 'utf8')));
  const tJa = Object.keys(JSON.parse(fs.readFileSync(path.join(appsDir, 'template-app', 'locales', 'ja.json'), 'utf8')));

  assert("FEAT-09: docs/apps-guide.md documente renderTab, registerAppMenu, WebAppVfsBridge et locales isolées",
    guideSrc.includes('renderTab(') && guideSrc.includes('registerAppMenu(') &&
    guideSrc.includes('WebAppVfsBridge') && !guideSrc.includes('registerAppMenus(')
  );
  assert("FEAT-09: apps/template-app/app.js utilise registerAppMenu et subscribe(theme:changed/locale:changed)",
    tmplJs.includes('registerAppMenu(') && !tmplJs.includes('registerAppMenus(') &&
    tmplJs.includes("this.subscribe('theme:changed'") && tmplJs.includes("this.subscribe('locale:changed'")
  );
  assert("FEAT-09: apps/template-app/backend/TemplateAppActions.php utilise project_root (ARCH-01), manifest.backend et protège les écritures par is_admin",
    tmplBackend.includes("project_root") && tmplBackend.includes("is_admin") &&
    tmplManifest.backend && Array.isArray(tmplManifest.backend.actions) &&
    tmplManifest.backend.mutating_actions && tmplManifest.backend.mutating_actions.includes('template_save_note')
  );
  assert("FEAT-09: apps/template-app/locales/{fr,en,ja}.json en parité stricte",
    tFr.length === tEn.length && tEn.length === tJa.length && tFr.length >= 50
  );
} catch (e) {
  assert("FEAT-09 vérifications kit dev", false, e.stack);
}

// -------------------------------------------------------------
// 14. PHASE 1 : Multi-Utilisateurs, Volumes Montés (Bureau + Explorer) & Panel Admin
// -------------------------------------------------------------
console.log('\n👥 [14/14] Phase 1 : Multi-Utilisateurs, Volumes Montés & Panel Utilisateurs/Partages...');
try {
  const shareSvcPath = path.join(rootDir, 'system', 'userland', 'services', 'ShareVolumesService.js');
  const usersPanelPath = path.join(appsDir, 'settings', 'users-panel.js');
  assert("Phase 1: ShareVolumesService.js et apps/settings/users-panel.js présents",
    fs.existsSync(shareSvcPath) && fs.existsSync(usersPanelPath)
  );
  assert("Phase 1: index.php charge ShareVolumesService.js et injecte ATELIER_CURRENT_USER / ATELIER_MOUNTED_VOLUMES",
    indexPhpSrc.includes('system/userland/services/ShareVolumesService.js') &&
    indexPhpSrc.includes('system/userland/services/AuthModalService.js') &&
    indexPhpSrc.includes('window.ATELIER_CURRENT_USER') &&
    indexPhpSrc.includes('window.ATELIER_MOUNTED_VOLUMES')
  );

  // Verify dedicated AuthModalService renders centered frosted login & account overlay
  const authModalPath = path.join(rootDir, 'system', 'userland', 'services', 'AuthModalService.js');
  assert("Phase 1: AuthModalService.js présent", fs.existsSync(authModalPath));
  const authModalCode = fs.readFileSync(authModalPath, 'utf8');
  const authBlurClasses = new Set();
  const makeMockEl = () => ({
    id: '', className: '', innerHTML: '', parentNode: null, style: {},
    classList: {
      add: (c) => authBlurClasses.add(c),
      remove: (c) => authBlurClasses.delete(c),
      toggle: (c, f) => (f ? authBlurClasses.add(c) : authBlurClasses.delete(c))
    },
    setAttribute: () => { },
    addEventListener: () => { },
    querySelector: () => null,
    querySelectorAll: () => [],
    remove: function () { this.parentNode = null; }
  });
  const authOverlayHost = { appendChild: (el) => { el.parentNode = authOverlayHost; } };
  const authWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: null,
    localStorage: { getItem: () => null, setItem: () => { }, removeItem: () => { } },
    requestAnimationFrame: (fn) => fn(),
    sys: { i18n: { t: (k, p) => p ? Object.entries(p).reduce((s, [a, b]) => s + ':' + b, k) : k } }
  };
  const authDoc = {
    body: authOverlayHost,
    createElement: () => makeMockEl(),
    getElementById: () => makeMockEl(),
    querySelector: () => null,
    addEventListener: () => { },
    removeEventListener: () => { }
  };
  new Function('window', 'document', authModalCode)(authWin, authDoc);
  authWin.sys.authModal.open();
  const loginHtml = authWin.sys.authModal.overlayEl.innerHTML;
  assert("Phase 1: AuthModalService ouvre une box dédiée (login, mdp, 2FA/TOTP, QR, options) avec flou bureau",
    authBlurClasses.has('atelier-auth-blur-active') &&
    loginHtml.includes('authModalUsername') &&
    loginHtml.includes('authModalPassword') &&
    loginHtml.includes('authModalTotp') &&
    loginHtml.includes('data-auth-mode="qr"') &&
    loginHtml.includes('authModalOptOpenHome') &&
    !loginHtml.includes('data-auth-mode="register"')
  );

  // Phase A.2: Enable registration policy -> Register tab, 2FA setup (local SVG QR), recovery codes & forgot password
  authWin.ATELIER_AUTH_POLICY = {
    registration_mode: 'open',
    registration_enabled: true,
    invite_required: false,
    approval_required: false,
    require_email_verification: true,
    allow_password_reset: true,
    min_password_length: 8,
    totp_policy: 'optional',
    totp_enabled: true,
    oidc_enabled: true,
    oidc_provider_name: 'Authentik'
  };
  authWin.sys.authModal.open({ mode: 'password' });
  const oidcLoginHtml = authWin.sys.authModal.overlayEl.innerHTML;
  authWin.sys.authModal.open({ mode: 'register' });
  const regHtml = authWin.sys.authModal.overlayEl.innerHTML;
  authWin.sys.authModal.open({ mode: 'totp_setup', context: { setup: { secret: 'JBSWY3DPEHPK3PXP', qr_svg: '<svg><path d="M0,0"/></svg>' } } });
  const totpSetupHtml = authWin.sys.authModal.overlayEl.innerHTML;
  authWin.sys.authModal.open({ mode: 'totp_codes', context: { codes: ['AAAA-BBBB', 'CCCC-DDDD'] } });
  const codesHtml = authWin.sys.authModal.overlayEl.innerHTML;
  assert("Phase A.2: AuthModalService rend inscription autonome, bouton SSO OIDC, assistant 2FA (QR SVG local) et codes de secours",
    oidcLoginHtml.includes('authModalOidcBtn') &&
    oidcLoginHtml.includes('Authentik') &&
    regHtml.includes('data-auth-mode="register"') &&
    regHtml.includes('authRegEmail') &&
    regHtml.includes('authRegHoneypot') &&
    totpSetupHtml.includes('JBSWY3DPEHPK3PXP') &&
    totpSetupHtml.includes('authSetupTotpCode') &&
    codesHtml.includes('AAAA-BBBB') &&
    codesHtml.includes('authDownloadRecoveryBtn')
  );
  authWin.sys.authModal.close(true);

  // Verify I18nEngine hydrates synchronously from window.ATELIER_I18N_CONFIG at boot (fixes early modal/toast i18n race)
  const i18nEngineCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'i18n', 'I18nEngine.js'), 'utf8');
  const bootI18nWin = {
    ATELIER_I18N_CONFIG: {
      default: 'fr',
      locales: { fr: { code: 'fr', name: 'Français' } },
      translations: { 'auth_modal.verify_email_title': "Vérification de l'adresse e-mail" }
    }
  };
  new Function('window', 'document', i18nEngineCode)(bootI18nWin, { getElementById: () => null });
  assert("I18nEngine hydrate immédiatement depuis window.ATELIER_I18N_CONFIG avant le boot de desktop.js",
    bootI18nWin.I18nEngine.t('auth_modal.verify_email_title') === "Vérification de l'adresse e-mail"
  );

  // Verify ShareVolumesService renders Explorer mounted volumes bar & share button
  const shareCode = fs.readFileSync(shareSvcPath, 'utf8');
  const mockVolWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: { id: 2, username: 'bob', display_name: 'Bob', role: 'user', home_dir: 'users/bob' },
    ATELIER_USER_QUOTA: { used_bytes: 52428800, quota_bytes: 104857600, percent: 50, is_limited: true },
    ATELIER_MOUNTED_VOLUMES: [
      { id: 'home_2', kind: 'home', path: 'users/bob', mount_name: 'Bob', mount_icon: '🏠', permission: 'manage', show_on_desktop: true, is_encrypted: false },
      { id: 'share_9', kind: 'shared', path: 'users/alice/studio', mount_name: 'Studio Drive', mount_icon: '💽', permission: 'write', owner_username: 'alice', show_on_desktop: true, is_encrypted: true },
      { id: 'share_10', kind: 'shared', path: 'users/alice/hidden_desk', mount_name: 'NoDesk', mount_icon: '📁', permission: 'read', owner_username: 'alice', show_on_desktop: false, is_encrypted: false }
    ],
    location: { search: '', origin: 'https://atelier.local', pathname: '/' },
    sys: { i18n: { t: (k, p) => p ? Object.entries(p).reduce((s, [a, b]) => s + ':' + b, k) : k } }
  };
  const mockDoc = {
    readyState: 'complete',
    body: { getAttribute: () => 'dark-glass' },
    documentElement: { getAttribute: () => 'dark-glass' },
    getElementById: () => null,
    addEventListener: () => { }
  };
  new Function('window', 'document', shareCode)(mockVolWin, mockDoc);
  const svc = mockVolWin.sys.shares;
  const fakeBar = {
    style: {},
    innerHTML: '',
    querySelectorAll: () => [],
    querySelector: () => null
  };
  svc.renderExplorerMountsBar(fakeBar, 'users/bob/photos', () => { });
  assert("Phase 1 + A.2: ShareVolumesService rend la barre des volumes montés, le quota disque visuel et le bouton Partager",
    fakeBar.style.display === 'flex' &&
    fakeBar.innerHTML.includes('Studio Drive') &&
    fakeBar.innerHTML.includes('🔐') &&
    fakeBar.innerHTML.includes('RW') &&
    fakeBar.innerHTML.includes('vol-quota-pill') &&
    fakeBar.innerHTML.includes('data-share-path="users/bob/photos"')
  );

  // Verify WebOSApp sidebar layout & SettingsApp categorized left sidebar
  const settingsJsCode = fs.readFileSync(path.join(appsDir, 'settings', 'settings.js'), 'utf8');
  const webosAppCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebOSApp.js'), 'utf8');
  assert("Phase A.2 UI: Control Panel utilise la navigation latérale catégorisée (tabLayout: 'sidebar') et sections découpées",
    webosAppCode.includes('webos-sidebar-shell') &&
    webosAppCode.includes('webos-sidebar-group-title') &&
    settingsJsCode.includes("tabLayout: 'sidebar'") &&
    settingsJsCode.includes("id: 'registration'") &&
    settingsJsCode.includes("id: 'mail'") &&
    settingsJsCode.includes("id: 'shares'")
  );

  // Verify DesktopShortcutsManager mounts volumes as desktop disk icons
  const shortcutsCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'desktop', 'DesktopShortcuts.js'), 'utf8');
  const scWin = {
    ATELIER_MOUNTED_VOLUMES: mockVolWin.ATELIER_MOUNTED_VOLUMES,
    ATELIER_DESKTOP_CONFIG: { shortcuts: [] },
    localStorage: { getItem: () => null, setItem: () => { } },
    EventBus: { on: () => { } }
  };
  const scDoc = { readyState: 'loading', getElementById: () => null, addEventListener: () => { } };
  new Function('window', 'document', shortcutsCode)(scWin, scDoc);
  const scMgr = scWin.sys.desktopShortcuts;
  const effective = scMgr.getEffectiveShortcuts();
  const volItems = effective.filter(s => s.type === 'volume');
  assert("Phase 1: DesktopShortcutsManager monte les volumes (show_on_desktop=true) comme icônes de disque sur le bureau",
    volItems.length === 2 &&
    volItems.some(v => v.path === 'users/bob' && v.kind === 'home') &&
    volItems.some(v => v.path === 'users/alice/studio' && v.name === 'Studio Drive' && v.permission === 'write' && v.isEncrypted === true) &&
    !volItems.some(v => v.path === 'users/alice/hidden_desk')
  );
  assert("Audit C1: DesktopShortcutsManager interdit l'édition/suppression de raccourcis bureau aux invités et non-admins",
    scMgr.canEditShortcuts() === false && (await scMgr.save()) === false
  );

  // Authenticated multi-user CAN edit their own personal desktop shortcuts
  scWin.ATELIER_CURRENT_USER = { id: 2, username: 'bob', role: 'user' };
  assert("Multi-User Desktop: Un utilisateur connecté peut personnaliser son propre bureau",
    scMgr.canEditShortcuts() === true
  );

  // Verify WebOSServices StorageService isolates app data & preferences per user scope
  const servicesCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'WebOSServices.js'), 'utf8');
  const lsStore = new Map([
    ['webos_app_graphing-calc_history', JSON.stringify(['legacy_guest'])],
    ['atelier_active_theme', 'guest-legacy-theme']
  ]);
  const mockLocalStorage = {
    get length() { return lsStore.size; },
    key: (i) => Array.from(lsStore.keys())[i] ?? null,
    getItem: (k) => (lsStore.has(k) ? lsStore.get(k) : null),
    setItem: (k, v) => lsStore.set(k, String(v)),
    removeItem: (k) => lsStore.delete(k)
  };
  const svcWin = {
    ATELIER_CURRENT_USER: { id: 1, username: 'alice' },
    ATELIER_USER_PREFERENCES: { theme: 'light-studio' },
    localStorage: mockLocalStorage,
    sys: {}
  };
  new Function('window', 'document', 'localStorage', servicesCode)(svcWin, {}, mockLocalStorage);
  const store = svcWin.sys.storage;
  const aliceCalc = store.forApp('graphing-calc');
  aliceCalc.set('history', ['2+2']);
  store.setPref('wallpaper', 'ocean', { sync: false });
  const aliceTheme = store.getPref('theme', 'dark-glass', 'atelier_active_theme');

  // Switch to Bob: must NOT see Alice's data nor Guest's legacy data
  svcWin.ATELIER_CURRENT_USER = { id: 2, username: 'bob' };
  svcWin.ATELIER_USER_PREFERENCES = {};
  const bobCalc = store.forApp('graphing-calc');
  const bobSeesAlice = bobCalc.get('history', null);
  const bobTheme = store.getPref('theme', 'dark-glass', 'atelier_active_theme');
  bobCalc.set('history', ['9*9']);

  // Switch back to Alice and clear ONLY Alice's scope: Bob's data must survive!
  svcWin.ATELIER_CURRENT_USER = { id: 1, username: 'alice' };
  store.clearUserScope();
  const aliceAfterClear = aliceCalc.get('history', null);
  svcWin.ATELIER_CURRENT_USER = { id: 2, username: 'bob' };
  const bobAfterAliceClear = bobCalc.get('history', null);

  assert("Multi-User Storage: sys.storage cloisonne données apps, préférences et clearUserScope() par utilisateur",
    aliceTheme === 'light-studio' &&
    bobSeesAlice === null &&
    bobTheme === 'dark-glass' &&
    aliceAfterClear === null &&
    Array.isArray(bobAfterAliceClear) && bobAfterAliceClear[0] === '9*9'
  );

  // Verify Tribune isolates OAuth board_auth & user_login per user scope
  const tribuneJsCode = fs.readFileSync(path.join(appsDir, 'tribune', 'app.js'), 'utf8');
  assert("Multi-User Storage: Tribune cloisonne board_auth, pseudo et BAK par utilisateur et recharge sur auth:changed",
    tribuneJsCode.includes('tribune_${scope}_${key}') &&
    tribuneJsCode.includes('reloadUserScopedState') &&
    !tribuneJsCode.includes("localStorage.getItem('tribune_board_auth')") &&
    !tribuneJsCode.includes("localStorage.setItem('tribune_board_auth'")
  );

  // Verify 3-tier Role/Group/User Permissions UI, Global Desktop Template UI & Admin Guide
  const settingsUiCode = fs.readFileSync(path.join(appsDir, 'settings', 'settings.js'), 'utf8');
  const usersPanelUiCode = fs.readFileSync(usersPanelPath, 'utf8');
  const adminGuidePath = path.join(rootDir, 'docs', 'admin-guide.md');
  const adminGuideExists = fs.existsSync(adminGuidePath);
  const adminGuideText = adminGuideExists ? fs.readFileSync(adminGuidePath, 'utf8') : '';
  assert("Admin & RBAC UI: Control Panel expose matrice 3 rôles, surcharges groupe/utilisateur, modèle bureau global et docs/admin-guide.md",
    settingsUiCode.includes('MATRIX_ROLES') &&
    settingsUiCode.includes('can_use_browser_proxy') &&
    settingsUiCode.includes('settingsPublishGlobalDesktopBtn') &&
    usersPanelUiCode.includes('set_user_permissions') &&
    usersPanelUiCode.includes('set_group_permissions') &&
    usersPanelUiCode.includes('perm-overrides-grid') &&
    adminGuideExists &&
    adminGuideText.includes('storage/desktop_admin.json') &&
    adminGuideText.includes('PermissionsManager')
  );

  assert("GDPR Self-Delete UI: Control Panel expose export ZIP signé, confirmation de réception et suppression de compte",
    settingsUiCode.includes('settingsAccountDangerHost') &&
    settingsUiCode.includes('renderAccountDangerZoneCard') &&
    usersPanelUiCode.includes('create_account_export') &&
    usersPanelUiCode.includes('confirm_account_export_receipt') &&
    usersPanelUiCode.includes('delete_own_account') &&
    usersPanelUiCode.includes('showPostDeletionExportModal') &&
    fs.existsSync(path.join(rootDir, 'system', 'endpoints', 'export.php')) &&
    adminGuideText.includes('AccountExportService')
  );

  // Verify Phase B frontend integration (SyscallClient.uploadChunked + Control Panel Storage/Cloud/Trash/Index tab)
  const syscallCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'SyscallClient.js'), 'utf8');
  const thumbPhpSrc = fs.readFileSync(path.join(rootDir, 'system', 'endpoints', 'thumb.php'), 'utf8');
  assert("Phase B UI & Client: SyscallClient.uploadChunked + CSRF auto-resync + cache vignettes ext:// + onglet Stockage & Cloud",
    syscallCode.includes('async uploadChunked(') &&
    syscallCode.includes('syncCsrfToken(') &&
    syscallCode.includes("code === 'invalid_csrf'") &&
    syscallCode.includes('upload_chunk_init') &&
    syscallCode.includes('upload_chunk_complete') &&
    thumbPhpSrc.includes('ext_cache') &&
    thumbPhpSrc.includes('fetchThumbnail') &&
    thumbPhpSrc.includes('readContentWithMeta') &&
    settingsUiCode.includes("id: 'storage'") &&
    usersPanelUiCode.includes('renderStorageSection') &&
    usersPanelUiCode.includes('create_external_mount') &&
    usersPanelUiCode.includes('test_external_mount_config') &&
    usersPanelUiCode.includes('gdrive_oauth_start') &&
    usersPanelUiCode.includes('ext-driver-card') &&
    usersPanelUiCode.includes('extGdriveOauthBtn') &&
    usersPanelUiCode.includes('restore_trash_item') &&
    usersPanelUiCode.includes('rebuild_file_index')
  );

  // Verify Lot 2: Per-user default file associations override AppManager & MediaViewerRegistry + Admin External Apps UI
  const explorerCodeLot2 = fs.readFileSync(path.join(appsDir, 'explorer', 'explorer.js'), 'utf8')
    + '\n' + fs.readFileSync(path.join(appsDir, 'explorer', 'scripts', 'explorer-context-menu.js'), 'utf8');
  const webosServicesCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'WebOSServices.js'), 'utf8');
  const appMgrCodeLot2 = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'AppManager.js'), 'utf8');
  const mvrCodeLot2 = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'MediaViewerRegistry.js'), 'utf8');

  // Execute AppManager + MediaViewerRegistry in isolated sandbox to prove per-user default_apps takes priority
  const lot2Store = {};
  const lot2Win = {
    ATELIER_DISCOVERED_APPS: {
      'doc-viewer': { id: 'doc-viewer', name: 'Doc Viewer', extensions: ['pdf', 'xls'], fallbackExtensions: ['xls'] },
      'gridcraft': { id: 'gridcraft', name: 'GridCraft', runtime: 'iframe', distribution: 'standalone-web', extensions: ['xls', 'xlsx'] },
      'pdfcraft': { id: 'pdfcraft', name: 'PdfCraft', runtime: 'iframe', distribution: 'standalone-web', extensions: ['pdf'] }
    },
    ATELIER_USER_PREFERENCES: {},
    EventBus: { emit: () => {} },
    document: { getElementById: () => null, head: { appendChild: () => {} }, createElement: () => ({}) },
    sys: {
      storage: {
        getPref: (k, def) => (k in lot2Store ? lot2Store[k] : def),
        setPref: (k, v) => { lot2Store[k] = v; return true; }
      }
    }
  };
  const AppMgrClass = new Function('window', `${appMgrCodeLot2}; return AppManager;`)(lot2Win);
  const amLot2 = new AppMgrClass();
  lot2Win.sys.appManager = amLot2;
  new Function('window', 'document', mvrCodeLot2)(lot2Win, lot2Win.document);
  lot2Win.MediaViewerRegistry.register({ id: 'generic-doc', priority: 100, extensions: ['pdf', 'xls'] });
  lot2Win.MediaViewerRegistry.register({ id: 'pdfcraft', priority: 50, extensions: ['pdf'] });
  lot2Win.MediaViewerRegistry.register({ id: 'gridcraft', priority: 50, extensions: ['xls'] });

  const pdfBefore = amLot2.getAppForFile({ name: 'report.pdf', extension: 'pdf' });
  const mvrPdfBefore = lot2Win.MediaViewerRegistry.findViewer({ name: 'report.pdf', extension: 'pdf' });
  // User picks pdfcraft as personal default for .pdf -> overrides BOTH AppManager and MediaViewerRegistry!
  amLot2.setDefaultAppForExtension('pdf', 'pdfcraft');
  const pdfAfter = amLot2.getAppForFile({ name: 'report.pdf', extension: 'pdf' });
  const mvrPdfAfter = lot2Win.MediaViewerRegistry.findViewer({ name: 'report.pdf', extension: 'pdf' });
  // User picks doc-viewer as personal default for .xls -> maps to generic-doc in MediaViewerRegistry!
  amLot2.setDefaultAppForExtension('xls', 'doc-viewer');
  const xlsAfter = amLot2.getAppForFile({ name: 'budget.xls', extension: 'xls' });
  const mvrXlsAfter = lot2Win.MediaViewerRegistry.findViewer({ name: 'budget.xls', extension: 'xls' });
  // Reset restores automatic priority (gridcraft beats doc-viewer fallback for .xls)
  amLot2.setDefaultAppForExtension('xls', null);
  const xlsReset = amLot2.getAppForFile({ name: 'budget.xls', extension: 'xls' });

  assert("Lot 2: Préférences default_apps par utilisateur prioritaires dans AppManager et MediaViewerRegistry (avec reset auto)",
    pdfBefore && pdfBefore.manifest.id === 'doc-viewer' &&
    mvrPdfBefore && mvrPdfBefore.id === 'generic-doc' &&
    pdfAfter && pdfAfter.manifest.id === 'pdfcraft' &&
    mvrPdfAfter && mvrPdfAfter.id === 'pdfcraft' &&
    xlsAfter && xlsAfter.manifest.id === 'doc-viewer' &&
    mvrXlsAfter && mvrXlsAfter.id === 'generic-doc' &&
    xlsReset && xlsReset.manifest.id === 'gridcraft'
  );

  assert("Lot 2 UI: Control Panel External Apps Manager + Explorer étoile par défaut + sync default_apps",
    settingsUiCode.includes('settingsExternalAppsHost') &&
    settingsUiCode.includes('renderExternalAppsSection') &&
    usersPanelUiCode.includes('install_external_app_zip') &&
    usersPanelUiCode.includes('install_external_app_url') &&
    usersPanelUiCode.includes('check_external_app_updates') &&
    usersPanelUiCode.includes('approve_external_app_update') &&
    usersPanelUiCode.includes('dismiss_external_app_update') &&
    usersPanelUiCode.includes('save_external_app_override') &&
    usersPanelUiCode.includes('uninstall_external_app') &&
    explorerCodeLot2.includes('explorer-open-with-default-btn') &&
    explorerCodeLot2.includes('setDefaultAppForExtension') &&
    webosServicesCode.includes("'default_apps'") &&
    adminGuideText.includes('ExternalAppManager')
  );

  // Verify Exit/Quit hooks (cw.close(), webos:quit/exit/close, <prefix>:quit) & Unsaved Changes Guard (dirty + beforeunload + WindowManager.onBeforeClose)
  const wmCodeExit = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WindowManager.js'), 'utf8');
  const vfsBridgeCodeExit = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebAppVfsBridge.js'), 'utf8');
  const webAppHostCodeExit = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebAppHost.js'), 'utf8');

  // Test WebAppVfsBridge cw.close() interception + beforeunload probe in sandbox
  const exitWin = {
    location: { origin: 'https://atelier.local' },
    Event: class MockEvent {
      constructor(type, opts = {}) { this.type = type; this.cancelable = !!opts.cancelable; this.defaultPrevented = false; }
      preventDefault() { if (this.cancelable) this.defaultPrevented = true; }
    },
    sys: {}
  };
  new Function('window', vfsBridgeCodeExit)(exitWin);
  const exitBridge = exitWin.sys.webAppVfsBridge;

  let appCloseRequested = 0;
  let beforeUnloadHandlers = [];
  const fakeCw = {
    location: { origin: 'https://atelier.local' },
    document: { addEventListener: () => {} },
    Event: exitWin.Event,
    close: () => {},
    addEventListener: (t, fn) => { if (t === 'beforeunload') beforeUnloadHandlers.push(fn); },
    removeEventListener: (t, fn) => { if (t === 'beforeunload') beforeUnloadHandlers = beforeUnloadHandlers.filter(f => f !== fn); },
    dispatchEvent: (ev) => { beforeUnloadHandlers.forEach(fn => fn(ev)); }
  };
  const fakeIframe = { contentWindow: fakeCw };
  const fakeAppInst = {
    id: 'wordcraft',
    windowId: 'webapp-wordcraft',
    isDirty: false,
    manifest: {},
    getAppTitle: () => 'WordCraft',
    getIframeElement: () => fakeIframe,
    requestCloseFromApp: () => { appCloseRequested++; }
  };
  exitBridge.attachToIframe(fakeIframe, fakeAppInst);

  // 1. Clean state -> probeUnsavedChanges is false
  const probeClean = exitBridge.probeUnsavedChanges(fakeIframe, fakeAppInst);
  // 2. App registers beforeunload guard calling preventDefault + returnValue (like WordCraft/PhotoCraft)
  fakeCw.addEventListener('beforeunload', (e) => { e.preventDefault(); e.returnValue = 'Unsaved edits'; });
  const probeBeforeUnload = exitBridge.probeUnsavedChanges(fakeIframe, fakeAppInst);
  // 3. Explicit host-bridge dirty flag
  beforeUnloadHandlers = [];
  fakeAppInst.isDirty = true;
  const probeDirtyFlag = exitBridge.probeUnsavedChanges(fakeIframe, fakeAppInst);
  // 4. App invokes window.close() inside iframe -> routes to requestCloseFromApp()
  fakeCw.close();
  // 5. postMessage webos:quit from authenticated iframe routes to requestCloseFromApp()
  await exitBridge.handlePostMessage(
    { source: fakeCw, origin: 'https://atelier.local', data: { type: 'webos:quit' } },
    { instances: new Map([['wordcraft', fakeAppInst]]) }
  );

  assert("Exit/Quit & Unsaved Guard: cw.close() + webos:quit + probeUnsavedChanges (beforeunload & host dirty) + WindowManager onBeforeClose",
    probeClean.dirty === false &&
    probeBeforeUnload.dirty === true && probeBeforeUnload.source === 'beforeunload' &&
    probeDirtyFlag.dirty === true && probeDirtyFlag.source === 'host-bridge' &&
    appCloseRequested === 2 &&
    wmCodeExit.includes('onBeforeClose') &&
    wmCodeExit.includes('_closingInProgress') &&
    webAppHostCodeExit.includes('confirmCloseIfDirty') &&
    webAppHostCodeExit.includes('requestCloseFromApp') &&
    webAppHostCodeExit.includes("sub === 'close' || sub === 'quit' || sub === 'exit'")
  );

  // Verify Phase C: WebDAV UI, Async Jobs/Backups UI, Docker packaging, First-Run Setup & PWA
  const pwaManifestPath = path.join(rootDir, 'manifest.webmanifest');
  const swPath = path.join(rootDir, 'sw.js');
  const dockerfilePath = path.join(rootDir, 'Dockerfile');
  const dockerignorePath = path.join(rootDir, '.dockerignore');
  const ghDockerWorkflowPath = path.join(rootDir, '.github', 'workflows', 'docker-publish.yml');
  const composePath = path.join(rootDir, 'docker-compose.yml');
  const nginxConfPath = path.join(rootDir, 'docker', 'nginx.conf');
  const workerPath = path.join(rootDir, 'bin', 'worker.php');
  const davEndpointPath = path.join(rootDir, 'system', 'endpoints', 'dav.php');
  const setupEndpointPath = path.join(rootDir, 'system', 'endpoints', 'setup.php');
  const pwaManifest = fs.existsSync(pwaManifestPath) ? JSON.parse(fs.readFileSync(pwaManifestPath, 'utf8')) : null;
  const swCode = fs.existsSync(swPath) ? fs.readFileSync(swPath, 'utf8') : '';
  const nginxConf = fs.existsSync(nginxConfPath) ? fs.readFileSync(nginxConfPath, 'utf8') : '';
  const indexHtmlPhaseC = fs.readFileSync(path.join(rootDir, 'index.php'), 'utf8');

  assert("Phase C: Packaging Prod (Dockerfile, docker-compose, nginx sécurisé, worker.php, dav.php, setup.php), PWA & Control Panel UI",
    fs.existsSync(dockerfilePath) &&
    fs.existsSync(dockerignorePath) &&
    fs.existsSync(ghDockerWorkflowPath) &&
    fs.existsSync(composePath) &&
    fs.existsSync(workerPath) &&
    fs.existsSync(davEndpointPath) &&
    fs.existsSync(setupEndpointPath) &&
    nginxConf.includes('location ~* ^/(storage|config|tests|bin|docker|system/kernel|system/boot)/') &&
    nginxConf.includes('location ~* ^/apps/.*\\.php$') &&
    nginxConf.includes('try_files $uri =404;') &&
    nginxConf.includes('HTTP_AUTHORIZATION') &&
    pwaManifest && pwaManifest.display === 'standalone' &&
    swCode.includes("p.includes('api.php')") &&
    swCode.includes("p.includes('/dav')") &&
    indexHtmlPhaseC.includes('manifest.webmanifest') &&
    indexHtmlPhaseC.includes("navigator.serviceWorker.register('sw.js')") &&
    settingsUiCode.includes('settingsAppPasswordsHost') &&
    settingsUiCode.includes('settingsJobsBackupsHost') &&
    usersPanelUiCode.includes('renderAppPasswordsCard') &&
    usersPanelUiCode.includes('renderJobsAndBackupsSection') &&
    usersPanelUiCode.includes('create_app_password') &&
    usersPanelUiCode.includes('enqueue_job') &&
    usersPanelUiCode.includes('create_instance_backup') &&
    adminGuideText.includes('InstanceBackupService')
  );

  // Verify users-panel.js registers custom section cleanly without syntax errors
  const usersPanelCode = fs.readFileSync(usersPanelPath, 'utf8');
  const registeredSections = [];
  const panelWin = {
    SettingsApp: { registerSection: (s) => registeredSections.push(s) },
    setTimeout: (fn) => fn()
  };
  new Function('window', usersPanelCode)(panelWin);
  assert("Phase 1: users-panel.js enregistre la section 'users' dans SettingsApp",
    registeredSections.length === 1 && registeredSections[0].id === 'users' && typeof registeredSections[0].render === 'function'
  );

  // Verify strict FR/EN/JA parity on apps/settings/locales/ and root locales/
  const sFr = Object.keys(JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'fr.json'), 'utf8'))).sort();
  const sEn = Object.keys(JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'en.json'), 'utf8'))).sort();
  const sJa = Object.keys(JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'ja.json'), 'utf8'))).sort();
  assert("Phase 1: Parité stricte FR/EN/JA sur apps/settings/locales/",
    JSON.stringify(sFr) === JSON.stringify(sEn) && JSON.stringify(sEn) === JSON.stringify(sJa) && sFr.length >= 30
  );

  const rFr = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'fr.json'), 'utf8')).translations).sort();
  const rEn = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'en.json'), 'utf8')).translations).sort();
  const rJa = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'ja.json'), 'utf8')).translations).sort();
  assert("Phase 1: Parité stricte FR/EN/JA sur locales/ système",
    JSON.stringify(rFr) === JSON.stringify(rEn) && JSON.stringify(rEn) === JSON.stringify(rJa)
  );

  // Phase E (Lot 1): AI Agent Settings Panel & Manifest wiring
  const aiPanelPath = path.join(appsDir, 'settings', 'ai-panel.js');
  const aiPanelCode = fs.existsSync(aiPanelPath) ? fs.readFileSync(aiPanelPath, 'utf8') : '';
  const settingsManifestJson = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'manifest.json'), 'utf8'));
  const aiWin = {};
  if (aiPanelCode) {
    new Function('window', aiPanelCode)(aiWin);
  }
  assert("Phase E (Lot 1): Panneau Settings IA & Agent (ai-panel.js, manifest, zéro fetch() brut, API ai_*)",
    fs.existsSync(aiPanelPath) &&
    Array.isArray(settingsManifestJson.scripts) && settingsManifestJson.scripts.includes('ai-panel.js') &&
    settingsUiCode.includes("id: 'ai_agent'") &&
    settingsUiCode.includes('can_use_ai_agent') &&
    typeof (aiWin.AtelierAiPanel && aiWin.AtelierAiPanel.render) === 'function' &&
    aiPanelCode.includes('ai_get_config') &&
    aiPanelCode.includes('ai_save_user_config') &&
    aiPanelCode.includes('ai_save_admin_policy') &&
    aiPanelCode.includes('ai_test_profile') &&
    aiPanelCode.includes('aiProviderHelpBox') &&
    aiPanelCode.includes('ai.help_auth_title') &&
    aiPanelCode.includes('ai.help_ssrf_title') &&
    !/\bfetch\s*\(/.test(aiPanelCode)
  );

  // Phase E (Lot 2): AgentToolRegistry, AiCopilotService & Taskbar Copilot Popup
  const agentRegPath = path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js');
  const copilotSvcPath = path.join(rootDir, 'system', 'userland', 'services', 'AiCopilotService.js');
  const taskbarTplPath = path.join(appsDir, 'taskbar', 'template.php');
  const taskbarAppPath = path.join(appsDir, 'taskbar', 'app.js');
  const taskbarCssPath = path.join(appsDir, 'taskbar', 'style.css');
  const agentRegCode = fs.existsSync(agentRegPath) ? fs.readFileSync(agentRegPath, 'utf8') : '';
  const copilotSvcCode = fs.existsSync(copilotSvcPath) ? fs.readFileSync(copilotSvcPath, 'utf8') : '';
  const taskbarTplCode = fs.existsSync(taskbarTplPath) ? fs.readFileSync(taskbarTplPath, 'utf8') : '';
  const taskbarAppCode = fs.existsSync(taskbarAppPath) ? fs.readFileSync(taskbarAppPath, 'utf8') : '';
  const taskbarCssCode = fs.existsSync(taskbarCssPath) ? fs.readFileSync(taskbarCssPath, 'utf8') : '';

  assert("Phase E (Lot 2): Fichiers Copilot, chargement index.php, Taskbar popup & zéro fetch() brut",
    fs.existsSync(agentRegPath) &&
    fs.existsSync(copilotSvcPath) &&
    indexHtmlPhaseC.includes('AgentToolRegistry.js') &&
    indexHtmlPhaseC.includes('AiCopilotService.js') &&
    taskbarTplCode.includes('taskbarCopilotBar') &&
    taskbarTplCode.includes('taskbarCopilotQuickInput') &&
    taskbarTplCode.includes('taskbarCopilotPopup') &&
    taskbarTplCode.includes('openCookieSettingsBtn') &&
    taskbarAppCode.includes('window.sys.copilot') &&
    taskbarCssCode.includes('.taskbar-copilot-popup') &&
    copilotSvcCode.includes('[UNTRUSTED_TOOL_OUTPUT]') &&
    copilotSvcCode.includes('copilotFamilySelect') &&
    copilotSvcCode.includes('copilotVariantSelect') &&
    copilotSvcCode.includes('needs-approval') &&
    !/\bfetch\s*\(/.test(agentRegCode) &&
    !/\bfetch\s*\(/.test(copilotSvcCode)
  );

  // Runtime verification of AgentToolRegistry risk policy, disabled_apps, and soft-delete invariant
  const postedApiCalls = [];
  const launchedApps = [];
  const regMockWin = {
    ATELIER_CURRENT_USER: { username: 'alice', display_name: 'Alice', home_dir: 'users/alice' },
    ATELIER_DISCOVERED_APPS: {
      explorer: { name: 'Explorer', category: 'system', manifest: { extensions: [] } },
      secretapp: { name: 'SecretApp', category: 'other', manifest: { extensions: [] } },
      taskbar: { name: 'Taskbar', category: 'system', manifest: {} }
    },
    WindowManager: {
      activeWindowId: 'win_exp',
      windows: new Map([
        ['win_exp', { id: 'win_exp', appId: 'explorer', title: 'Explorer', state: 'normal' }],
        ['win_sec', { id: 'win_sec', appId: 'secretapp', title: 'Secret', state: 'normal' }]
      ])
    },
    sys: {
      appManager: { launchApp: (id) => launchedApps.push(id) },
      api: {
        post: async (action, body) => {
          postedApiCalls.push({ action, body });
          return { success: true };
        },
        get: async () => ({ success: true, directories: [], files: [] })
      }
    }
  };
  new Function('window', agentRegCode)(regMockWin);
  const reg = regMockWin.sys && regMockWin.sys.agentTools;
  const readOnlyTools = reg ? reg.getAvailableTools('read_only', []) : [];
  const assistedTools = reg ? reg.getAvailableTools('assisted', []) : [];
  const listAppsRes = reg ? await reg.executeTool('os_list_apps', {}, { autonomyLevel: 'assisted', disabledApps: ['secretapp'] }) : null;
  const launchBlocked = reg ? await reg.executeTool('os_launch_app', { app_id: 'secretapp' }, { autonomyLevel: 'assisted', disabledApps: ['secretapp'] }) : null;
  const delRes = reg ? await reg.executeTool('vfs_delete_item', { path: 'users/alice/demo.txt' }, { autonomyLevel: 'assisted', disabledApps: [] }) : null;
  const lastDelCall = postedApiCalls.find(c => c.action === 'delete_item');

  assert("Phase E (Lot 2): AgentToolRegistry (read_only, Human-in-the-Loop, disabled_apps, soft-delete strict)",
    Boolean(reg) &&
    readOnlyTools.length >= 5 &&
    readOnlyTools.every(t => t.risk === 'read') &&
    assistedTools.length > readOnlyTools.length &&
    reg.requiresConfirmation({ risk: 'read' }, 'assisted', 'explorer') === false &&
    reg.requiresConfirmation({ risk: 'mutate_fs' }, 'autonomous_app', 'explorer') === true &&
    reg.requiresConfirmation({ risk: 'destructive' }, 'autonomous_app', 'explorer') === true &&
    reg.requiresConfirmation({ risk: 'mutate_app', appId: 'explorer' }, 'assisted', 'explorer') === true &&
    reg.requiresConfirmation({ risk: 'mutate_app', appId: 'explorer' }, 'autonomous_app', 'explorer') === false &&
    reg.requiresConfirmation({ risk: 'mutate_app', appId: 'other' }, 'autonomous_app', 'explorer') === true &&
    listAppsRes && listAppsRes.success && !listAppsRes.apps.some(a => a.id === 'secretapp' || a.id === 'taskbar') &&
    launchBlocked && launchBlocked.success === false && launchedApps.length === 0 &&
    delRes && delRes.success === true && lastDelCall && lastDelCall.body.target === 'users/alice/demo.txt' && !('permanent' in lastDelCall.body)
  );

  // Phase E (Lot 3): WebAppAgentBridge — dynamic craft-web-api + origin-locked webos:agent-* protocol + multimodal screenshot
  const agentBridgePath = path.join(rootDir, 'system', 'userland', 'core', 'WebAppAgentBridge.js');
  const agentBridgeCode = fs.existsSync(agentBridgePath) ? fs.readFileSync(agentBridgePath, 'utf8') : '';
  const webAppHostSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebAppHost.js'), 'utf8');

  assert("Phase E (Lot 3): WebAppAgentBridge.js présent, chargé dans index.php, hooké dans WebAppHost & zéro fetch() brut",
    fs.existsSync(agentBridgePath) &&
    indexHtmlPhaseC.includes('WebAppAgentBridge.js') &&
    webAppHostSrc.includes('webAppAgentBridge.detachApp') &&
    !/\bfetch\s*\(/.test(agentBridgeCode)
  );

  const craftExecCalls = [];
  const pmListeners = [];
  const fakePngB64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
  const wordcraftCw = {
    location: { origin: 'https://atelier.local' },
    wordcraft: {
      commands: async () => ({
        ok: true,
        result: [
          { name: 'edit.insertText', description: 'Insert text at cursor' },
          { name: 'format.heading', description: 'Apply heading style' },
          { name: 'view.zoom', description: 'Zoom viewport' }
        ]
      }),
      docInspect: async (p) => ({ ok: true, result: { paragraphs: 1, includeText: Boolean(p && p.text) } }),
      uiInspect: async () => ({ ok: true, result: { activeTab: 'Home' } }),
      execute: async (cmd, params) => {
        craftExecCalls.push({ cmd, params });
        return { ok: true, result: { applied: cmd } };
      },
      screenshot: async () => ({ ok: true, result: { png_base64: fakePngB64 } }),
      request: async (method, params) => ({ ok: true, result: { method, params } })
    }
  };
  const thirdPartySent = [];
  const thirdPartyCw = {
    location: { origin: 'https://atelier.local' },
    postMessage: (msg, origin) => {
      thirdPartySent.push({ msg, origin });
      if (msg && msg.type === 'webos:agent-call') {
        pmListeners.forEach(fn => fn({
          origin: 'https://atelier.local',
          source: thirdPartyCw,
          data: { type: 'webos:agent-result', callId: msg.callId, success: true, result: { pong: msg.args.val } }
        }));
      }
    }
  };
  const wordcraftInst = {
    id: 'wordcraft',
    windowId: 'webapp-wordcraft',
    hostBridge: { prefix: 'wordcraft' },
    activeFile: { name: 'poeme.docx' },
    isDirty: false,
    getIframeElement: () => ({ contentWindow: wordcraftCw, contentDocument: null })
  };
  const thirdPartyInst = {
    id: 'myextapp',
    windowId: 'webapp-myextapp',
    getIframeElement: () => ({ contentWindow: thirdPartyCw, contentDocument: null })
  };

  const l3Win = {
    location: { origin: 'https://atelier.local' },
    addEventListener: (evt, fn) => { if (evt === 'message') pmListeners.push(fn); },
    WindowManager: {
      activeWindowId: 'webapp-wordcraft',
      windows: new Map([
        ['webapp-wordcraft', { id: 'webapp-wordcraft', appId: 'wordcraft', title: 'WordCraft', state: 'normal' }]
      ])
    },
    WebAppHost: {
      instances: new Map([['wordcraft', wordcraftInst], ['myextapp', thirdPartyInst]]),
      get: (id) => (id === 'wordcraft' ? wordcraftInst : (id === 'myextapp' ? thirdPartyInst : null))
    },
    sys: {}
  };
  new Function('window', agentRegCode)(l3Win);
  new Function('window', agentBridgeCode)(l3Win);
  const l3Reg = l3Win.sys.agentTools;
  const l3Bridge = l3Win.sys.webAppAgentBridge;

  const l3Ctx = l3Reg.collectContext([]);
  const l3ToolsAssisted = l3Reg.getAvailableTools('assisted', []);
  const l3ToolsReadOnly = l3Reg.getAvailableTools('read_only', []);
  const l3ToolsNoVision = l3Reg.getAvailableTools('assisted', [], { allowVision: false });
  const l3ToolsDisabled = l3Reg.getAvailableTools('assisted', ['wordcraft']);

  const cmdCatalog = await l3Reg.executeTool('craft_commands', { app_id: 'wordcraft' }, { autonomyLevel: 'assisted', disabledApps: [] });
  const cmdRes = await l3Reg.executeTool('craft_commands', { app_id: 'wordcraft', filter: 'insert' }, { autonomyLevel: 'assisted', disabledApps: [] });
  const batchRes = await l3Reg.executeTool('craft_execute_batch', {
    app_id: 'wordcraft',
    steps: [
      { command: 'format.heading', params: { level: 1 } },
      { command: 'format.color', params: { color: '#d9534f' } },
      { command: 'edit.insertText', params: { text: 'Le Marchand de Choucroute' } },
      { command: 'range.setValues', params: { range: 'A1', values: '["Col1","Col2"],["Item",1200]' } }
    ]
  }, { autonomyLevel: 'assisted', disabledApps: [] });
  const shotRes = await l3Reg.executeTool('craft_screenshot', { app_id: 'wordcraft' }, { autonomyLevel: 'assisted', disabledApps: [] });

  // Test origin-locked `webos:agent-*` postMessage protocol
  pmListeners.forEach(fn => fn({
    origin: 'https://evil.example',
    source: thirdPartyCw,
    data: { type: 'webos:agent-register-tools', tools: [{ name: 'evil_tool', description: 'Blocked' }] }
  }));
  const evilRegistered = l3Reg.getAvailableTools('assisted', []).some(t => t.name.includes('evil_tool'));

  pmListeners.forEach(fn => fn({
    origin: 'https://atelier.local',
    source: thirdPartyCw,
    data: {
      type: 'webos:agent-register-tools',
      tools: [{ name: 'ping', description: 'Ping external app', risk: 'read', parameters: { type: 'object', properties: { val: { type: 'string' } } } }]
    }
  }));
  pmListeners.forEach(fn => fn({
    origin: 'https://atelier.local',
    source: thirdPartyCw,
    data: { type: 'webos:agent-context', context: { scene: 'demo' } }
  }));
  const pmCallRes = await l3Reg.executeTool('extapp_myextapp_ping', { val: 'hello' }, { autonomyLevel: 'read_only', disabledApps: [] });
  const pmCtx = l3Reg.collectContext([]);
  l3Bridge.detachApp('myextapp');
  const pmRemovedAfterDetach = !l3Reg.getAvailableTools('assisted', []).some(t => t.name === 'extapp_myextapp_ping');

  assert("Phase E (Lot 3): Pont dynamique craft-web-api (commands/batch/screenshot/vision/autonomous_app) & protocole webos:agent-* origin-locked",
    l3Ctx.app_contexts.wordcraft && l3Ctx.app_contexts.wordcraft.agent_protocol === 'craft-web-api' &&
    l3ToolsAssisted.some(t => t.name === 'craft_execute_batch') &&
    l3ToolsReadOnly.some(t => t.name === 'craft_commands') &&
    !l3ToolsReadOnly.some(t => t.name === 'craft_execute') &&
    !l3ToolsNoVision.some(t => t.name === 'craft_screenshot') &&
    !l3ToolsDisabled.some(t => t.name === 'craft_commands') &&
    l3Reg.requiresConfirmation({ risk: 'mutate_app' }, 'autonomous_app', 'wordcraft', { app_id: 'wordcraft' }) === false &&
    l3Reg.requiresConfirmation({ risk: 'mutate_app' }, 'autonomous_app', 'explorer', { app_id: 'wordcraft' }) === true &&
    cmdCatalog && cmdCatalog.success && cmdCatalog.mode === 'compact_catalog' && cmdCatalog.namespaces && Array.isArray(cmdCatalog.namespaces.edit) &&
    cmdRes && cmdRes.success && Array.isArray(cmdRes.commands) && cmdRes.commands.length === 1 && cmdRes.commands[0].id === 'edit.insertText' &&
    batchRes && batchRes.success && batchRes.executed === 4 && craftExecCalls.length === 4 &&
    craftExecCalls[1].params.color === 'D9534F' &&
    Array.isArray(craftExecCalls[3].params.values) && craftExecCalls[3].params.values.length === 2 &&
    craftExecCalls[3].params.values[0][0] === 'Col1' && craftExecCalls[3].params.values[1][1] === 1200 &&
    shotRes && shotRes.success && shotRes._vision_image && shotRes._vision_image.data === fakePngB64 &&
    !evilRegistered &&
    pmCallRes && pmCallRes.success && pmCallRes.result && pmCallRes.result.pong === 'hello' &&
    thirdPartySent.length === 1 && thirdPartySent[0].origin === 'https://atelier.local' &&
    pmCtx.app_contexts.myextapp && pmCtx.app_contexts.myextapp.context && pmCtx.app_contexts.myextapp.context.scene === 'demo' &&
    pmRemovedAfterDetach
  );

  // Phase E (Lot 4): Universal WebOSApp Agent Contract, Native Apps Provider & Pilot Integrations
  const webOSAppPath = path.join(rootDir, 'system', 'userland', 'core', 'WebOSApp.js');
  const webOSAppCode = fs.readFileSync(webOSAppPath, 'utf8');
  const appsGuidePath = path.join(rootDir, 'docs', 'apps-guide.md');
  const appsGuideMd = fs.readFileSync(appsGuidePath, 'utf8');

  const lot4Files = [
    path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js'),
    path.join(appsDir, 'graphing-calc', 'app.js'),
    path.join(appsDir, 'maps', 'maps.js'),
    path.join(appsDir, 'doc-viewer', 'viewer.js'),
    path.join(appsDir, 'explorer', 'explorer.js'),
    path.join(appsDir, 'games', 'hanoi', 'app.js'),
    path.join(appsDir, 'games', '8queens', 'app.js')
  ];
  const lot4ZeroFetch = lot4Files.every(f => !/\bfetch\s*\(/.test(fs.readFileSync(f, 'utf8')));

  // Verify WebOSApp base contract & AgentToolRegistry auto-discovery of native apps
  const l4Doc = {
    getElementById: () => null,
    addEventListener: () => {},
    removeEventListener: () => {}
  };
  const l4BaseWin = {
    sys: {},
    localStorage: { getItem: () => null, setItem: () => {}, removeItem: () => {} },
    i18n: { t: (k) => k }
  };
  new Function('window', 'document', webOSAppCode)(l4BaseWin, l4Doc);
  const WebOSAppBase = l4BaseWin.WebOSApp;
  const protoOk = Boolean(
    WebOSAppBase &&
    typeof WebOSAppBase.prototype.isWindowOpen === 'function' &&
    typeof WebOSAppBase.prototype.getAgentContext === 'function' &&
    typeof WebOSAppBase.prototype.getAgentTools === 'function' &&
    typeof WebOSAppBase.prototype.executeAgentTool === 'function'
  );

  // Load real GraphingCalcApp + math-engine, HanoiApp, and EightQueensApp in a clean sandbox
  const mathEngineCode = fs.readFileSync(path.join(appsDir, 'graphing-calc', 'math-engine.js'), 'utf8');
  const calcAppCode = fs.readFileSync(path.join(appsDir, 'graphing-calc', 'app.js'), 'utf8');
  const hanoiAppCode = fs.readFileSync(path.join(appsDir, 'games', 'hanoi', 'app.js'), 'utf8');
  const queensAppCode = fs.readFileSync(path.join(appsDir, 'games', '8queens', 'app.js'), 'utf8');

  const l4AppMap = new Map();
  const l4Store = {};
  const l4Win = {
    location: { origin: 'https://atelier.local' },
    localStorage: {
      getItem: (k) => (k in l4Store ? l4Store[k] : null),
      setItem: (k, v) => { l4Store[k] = String(v); },
      removeItem: (k) => { delete l4Store[k]; }
    },
    i18n: { t: (k) => k },
    AppManager: {
      apps: l4AppMap,
      register: (inst) => l4AppMap.set(inst.id, inst),
      registerInstance: (id, inst) => l4AppMap.set(id, inst),
      launchApp: (id) => id
    },
    WindowManager: {
      activeWindowId: null,
      windows: new Map(),
      setTitle: () => {}
    },
    sys: {
      App: WebOSAppBase,
      GameApp: WebOSAppBase,
      appManager: {
        apps: l4AppMap,
        register: (inst) => l4AppMap.set(inst.id, inst),
        registerInstance: (id, inst) => l4AppMap.set(id, inst),
        launchApp: (id) => id
      },
      api: { get: async () => ({ success: true }), post: async () => ({ success: true }) }
    }
  };
  new Function('window', agentRegCode)(l4Win);
  new Function('window', mathEngineCode)(l4Win);
  new Function('window', 'document', calcAppCode)(l4Win, l4Doc);
  new Function('window', 'document', hanoiAppCode)(l4Win, l4Doc);
  new Function('window', 'document', queensAppCode)(l4Win, l4Doc);

  const l4Reg = l4Win.sys.agentTools;
  const calcInst = l4Win.GraphingCalcApp;
  const hanoiInstMgr = l4Win.HanoiApp;
  const queensInstMgr = l4Win.EightQueensApp;

  // Before opening calc, its tools should be hidden
  const toolsBeforeOpen = l4Reg.getAvailableTools('assisted', []);
  const calcHiddenWhenClosed = !toolsBeforeOpen.some(t => t.name === 'app_graphing_calc_evaluate');

  // Simulate open calc window (no full DOM needed — render/switchTab stubbed cleanly)
  calcInst.window = { id: 'win-calc' };
  l4Win.WindowManager.activeWindowId = 'win-calc';
  l4Win.WindowManager.windows.set('win-calc', { id: 'win-calc', appId: 'graphing-calc', title: 'Calc', state: 'normal' });
  calcInst.render = () => {};
  calcInst.switchTab = (tab) => { calcInst.currentTab = tab; };

  // Simulate open Hanoi instance (3 disks on peg A)
  const fakeHanoiInst = {
    winId: 'win-hanoi',
    diskCount: 3,
    pegs: [[3, 2, 1], [], []],
    movesCount: 0,
    isWon: false,
    selectedPeg: null,
    getMinMoves: () => 7,
    stopAutoSolve: () => {},
    onPegClick: function (toIdx) {
      const disk = this.pegs[this.selectedPeg].pop();
      this.pegs[toIdx].push(disk);
      this.movesCount++;
      this.selectedPeg = null;
    },
    setDiskCount: function (n) { this.diskCount = n; },
    resetPuzzle: function () { this.pegs = [[3, 2, 1], [], []]; this.movesCount = 0; },
    showHint: () => {}
  };
  hanoiInstMgr.instances.set(1, fakeHanoiInst);

  // Simulate open 8-Queens instance (4x4 board with exact 2 known solutions)
  const fakeQueensInst = {
    winId: 'win-queens',
    boardSize: 4,
    queens: [],
    movesCount: 0,
    isWon: false,
    showSafeHints: false,
    allSolutions: [[1, 3, 0, 2], [2, 0, 3, 1]],
    getConflicts: function () {
      const conflicts = [];
      for (let i = 0; i < this.queens.length; i++) {
        for (let j = i + 1; j < this.queens.length; j++) {
          const q1 = this.queens[i], q2 = this.queens[j];
          if (q1.r === q2.r || q1.c === q2.c || Math.abs(q1.r - q2.r) === Math.abs(q1.c - q2.c)) {
            conflicts.push({ q1, q2, type: q1.c === q2.c ? 'col' : 'diag' });
          }
        }
      }
      return { count: conflicts.length, conflicts };
    },
    getSafeSpots: function () { return new Set(['0,1', '1,3']); },
    onCellClick: function (r, c) {
      const idx = this.queens.findIndex(q => q.r === r && q.c === c);
      if (idx >= 0) this.queens.splice(idx, 1);
      else this.queens.push({ r, c });
      this.movesCount++;
    }
  };
  queensInstMgr.instances.set(1, fakeQueensInst);

  const l4ToolsAssisted = l4Reg.getAvailableTools('assisted', []);
  const l4ToolsReadOnly = l4Reg.getAvailableTools('read_only', []);
  const l4ToolsDisabled = l4Reg.getAvailableTools('assisted', ['graphing-calc', 'hanoi']);
  const l4Context = l4Reg.collectContext([]);

  // Execute Graphing Calc tools
  const calcEvalRes = await l4Reg.executeTool('app_graphing_calc_evaluate', { expression: 'sin(90)^2 + cos(90)^2', angle_mode: 'DEG' }, { autonomyLevel: 'read_only', disabledApps: [] });
  const calcPlotRes = await l4Reg.executeTool('app_graphing_calc_plot_curves', { curves: [{ expr: 'x^2', color: '#3b82f6' }, { expr: 'sin(x)' }] }, { autonomyLevel: 'assisted', disabledApps: [] });

  // Execute Hanoi Coach & Move tools (optimal 3-disk move is A -> C disk 1; then A->C disk 2 must be rejected)
  const hanoiStateRes = await l4Reg.executeTool('app_hanoi_get_state', {}, { autonomyLevel: 'read_only', disabledApps: [] });
  const hanoiMoveOk = await l4Reg.executeTool('app_hanoi_move_disk', { from: 'A', to: 'C' }, { autonomyLevel: 'assisted', disabledApps: [] });
  const hanoiMoveIllegal = await l4Reg.executeTool('app_hanoi_move_disk', { from: 'A', to: 'C' }, { autonomyLevel: 'assisted', disabledApps: [] });

  // Execute 8-Queens Coach & Board tools
  const queensBoardBefore = await l4Reg.executeTool('app_8queens_get_board', {}, { autonomyLevel: 'read_only', disabledApps: [] });
  const queensPlace1 = await l4Reg.executeTool('app_8queens_toggle_queen', { square: 'B4' }, { autonomyLevel: 'assisted', disabledApps: [] });
  const queensPlaceConflict = await l4Reg.executeTool('app_8queens_toggle_queen', { square: 'B3' }, { autonomyLevel: 'assisted', disabledApps: [] });

  // Check static contracts for maps, doc-viewer, explorer & docs/apps-guide.md
  const mapsCode = fs.readFileSync(path.join(appsDir, 'maps', 'maps.js'), 'utf8');
  const docViewerCode = fs.readFileSync(path.join(appsDir, 'doc-viewer', 'viewer.js'), 'utf8');
  const otherPilotsOk = [mapsCode, docViewerCode, explorerJs].every(src =>
    src.includes('getAgentContext()') && src.includes('getAgentTools()') && src.includes('executeAgentTool(')
  );
  const guideDocsOk = (
    appsGuideMd.includes('getAgentContext()') &&
    appsGuideMd.includes('getAgentTools()') &&
    appsGuideMd.includes('executeAgentTool(') &&
    appsGuideMd.includes('webos:agent-register-tools')
  );

  assert("Phase E (Lot 4): Contrat universel WebOSApp, auto-découverte native, pilotes (Calc/Maps/DocViewer/Explorer/Hanoi/8Queens), docs & zéro fetch()",
    protoOk &&
    lot4ZeroFetch &&
    calcHiddenWhenClosed &&
    l4ToolsAssisted.some(t => t.name === 'app_graphing_calc_plot_curves') &&
    l4ToolsAssisted.some(t => t.name === 'app_hanoi_move_disk') &&
    l4ToolsAssisted.some(t => t.name === 'app_8queens_toggle_queen') &&
    l4ToolsReadOnly.some(t => t.name === 'app_graphing_calc_evaluate') &&
    !l4ToolsReadOnly.some(t => t.name === 'app_graphing_calc_plot_curves') &&
    !l4ToolsDisabled.some(t => t.name.startsWith('app_graphing_calc_') || t.name.startsWith('app_hanoi_')) &&
    l4Context.app_contexts['graphing-calc'] && l4Context.app_contexts.hanoi && l4Context.app_contexts['8queens'] &&
    calcEvalRes && calcEvalRes.success && Math.abs(calcEvalRes.value - 1) < 1e-9 &&
    calcPlotRes && calcPlotRes.success && calcPlotRes.tab === 'graph' && calcPlotRes.curves.length === 2 &&
    hanoiStateRes && hanoiStateRes.success && hanoiStateRes.optimal_next_move &&
      hanoiStateRes.optimal_next_move.from === 'A' && hanoiStateRes.optimal_next_move.to === 'C' && hanoiStateRes.optimal_next_move.disk === 1 &&
    hanoiMoveOk && hanoiMoveOk.success && hanoiMoveOk.pegs.C.length === 1 && hanoiMoveOk.pegs.C[0] === 1 &&
    hanoiMoveIllegal && hanoiMoveIllegal.success === false &&
    queensBoardBefore && queensBoardBefore.success && queensBoardBefore.coach_suggestion && queensBoardBefore.coach_suggestion.solvable_from_current === true &&
    queensPlace1 && queensPlace1.success && queensPlace1.square === 'B4' && queensPlace1.conflicts_count === 0 &&
    queensPlaceConflict && queensPlaceConflict.success && queensPlaceConflict.conflicts_count === 1 &&
    otherPilotsOk &&
    guideDocsOk
  );

  // ---------------------------------------------------------------------------
  // Phase G (Lot 1): Explorer Modular Refactor, Multi-Instance Fixes & i18n
  // ---------------------------------------------------------------------------
  const lot1Scripts = [
    'scripts/explorer-state.js',
    'scripts/explorer-selection.js',
    'scripts/explorer-dragdrop.js',
    'scripts/explorer-map.js',
    'scripts/explorer-modals.js',
    'scripts/explorer-operations.js',
    'scripts/explorer-context-menu.js',
    'scripts/explorer-inspector.js',
    'scripts/explorer-search.js'
  ];
  const lot1Manifest = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'manifest.json'), 'utf8'));
  const lot1ScriptsPresent = lot1Scripts.every(rel =>
    fs.existsSync(path.join(appsDir, 'explorer', rel)) &&
    Array.isArray(lot1Manifest.scripts) &&
    lot1Manifest.scripts.includes(rel)
  );
  const lot1AllCode = [explorerJs, ...lot1Scripts.map(rel => fs.readFileSync(path.join(appsDir, 'explorer', rel), 'utf8'))].join('\n');

  const expLocFr = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'fr.json'), 'utf8'));
  const expLocEn = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'en.json'), 'utf8'));
  const expLocJa = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'ja.json'), 'utf8'));
  const expFrKeys = Object.keys(expLocFr).sort();
  const expEnKeys = Object.keys(expLocEn).sort();
  const expJaKeys = Object.keys(expLocJa).sort();
  const expLocaleParity = expFrKeys.length >= 20 &&
    JSON.stringify(expFrKeys) === JSON.stringify(expEnKeys) &&
    JSON.stringify(expFrKeys) === JSON.stringify(expJaKeys);

  // Sandbox runtime check of ExplorerStateManager + ExplorerSelectionManager multi-instance isolation
  const expSandboxWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: { username: 'alice' },
    localStorage: (() => {
      const m = new Map();
      return { getItem: k => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) };
    })()
  };
  const expStateSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'scripts', 'explorer-state.js'), 'utf8');
  const expSelSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'scripts', 'explorer-selection.js'), 'utf8');
  new Function('window', 'localStorage', expStateSrc)(expSandboxWin, expSandboxWin.localStorage);
  new Function('window', expSelSrc)(expSandboxWin);

  const mockInstA = {
    state: {
      files: [
        { name: 'b.jpg', path: 'b.jpg', category: 'image', size: 200, mtime: 20, effective_mtime: 20 },
        { name: 'a.jpg', path: 'a.jpg', category: 'image', size: 100, mtime: 10, effective_mtime: 10 }
      ],
      filteredFiles: [],
      filterCategory: 'all',
      showFavoritesOnly: false,
      favorites: [],
      searchQuery: '',
      sortBy: 'name',
      sortOrder: 'asc',
      selectedPaths: new Set(),
      lastSelectedIndex: null
    },
    el: {},
    t: (k) => k,
    showToast: () => {},
    updateInspectorUI: () => {},
    applyFilterAndRender: () => {},
    manager: { updateMenuBarForActiveInstance: () => {} }
  };
  const stateMgr = new expSandboxWin.ExplorerStateManager(mockInstA);
  mockInstA.state.filteredFiles = stateMgr.computeFilteredAndSortedFiles();
  const selMgr = new expSandboxWin.ExplorerSelectionManager(mockInstA);
  selMgr.selectItem(0, null);
  selMgr.selectItem(1, { shiftKey: true });
  const lot1RuntimeOk = (
    stateMgr.getUserStorageScope() === 'user_alice' &&
    stateMgr.normalizeThumbUrl('thumb.php?file=a.jpg') === 'system/endpoints/thumb.php?file=a.jpg' &&
    mockInstA.state.filteredFiles[0].name === 'a.jpg' &&
    mockInstA.state.selectedPaths.size === 2 &&
    mockInstA.state.selectedPaths.has('a.jpg') &&
    mockInstA.state.selectedPaths.has('b.jpg')
  );

  assert("Phase G (Lot 1): Explorer modulaire (9 scripts), zéro bug postFormData/updateSelectionToolbar/double-drop, isolation multi-instances & locales FR/EN/JA",
    lot1ScriptsPresent &&
    !lot1AllCode.includes('postFormData') &&
    !lot1AllCode.includes('updateSelectionToolbar') &&
    !explorerJs.includes("this.containerEl.addEventListener('drop'") &&
    !lot1AllCode.includes("document.querySelectorAll('.is-dragging')") &&
    !lot1AllCode.includes("document.querySelectorAll('.media-card.selected") &&
    explorerJs.includes('updateViewModeUI()') &&
    expTplSrc.includes('folder-desc-banner') &&
    expTplSrc.includes('drop-zone-overlay') &&
    expLocaleParity &&
    lot1RuntimeOk
  );

  // ---------------------------------------------------------------------------
  // Phase G (Lot 2): Modern Shell (Tabs, Nav/Address Bar, Sidebar Tree, Dual Pane,
  // Status Bar & Per-Folder Hierarchical View Mode Inheritance)
  // ---------------------------------------------------------------------------
  const lot2Scripts = [
    'scripts/explorer-navigation.js',
    'scripts/explorer-sidebar.js',
    'scripts/explorer-split-pane.js'
  ];
  const lot2ScriptsPresent = lot2Scripts.every(rel =>
    fs.existsSync(path.join(appsDir, 'explorer', rel)) &&
    Array.isArray(lot1Manifest.scripts) &&
    lot1Manifest.scripts.includes(rel)
  );
  const lot2TplOk = (
    expTplSrc.includes('explorer-tabs-bar') &&
    expTplSrc.includes('explorer-nav-bar') &&
    expTplSrc.includes('explorer-address-input') &&
    expTplSrc.includes('explorer-sidebar') &&
    expTplSrc.includes('sidebar-tree') &&
    expTplSrc.includes('explorer-secondary-pane') &&
    expTplSrc.includes('explorer-status-bar') &&
    expTplSrc.includes('status-zoom-slider')
  );

  // Runtime test of Per-Folder View Mode Inheritance (Pro default, Multimedia polaroid, Thumbs grid, ext://)
  const inheritWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: { username: 'bob' },
    localStorage: (() => {
      const m = new Map();
      return { getItem: k => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) };
    })()
  };
  new Function('window', 'localStorage', expStateSrc)(inheritWin, inheritWin.localStorage);
  const inheritMgr = new inheritWin.ExplorerStateManager({ state: { currentPath: '' }, t: k => k });

  const defRoot = inheritMgr.resolveViewModeForPath('');
  inheritMgr.setFolderViewMode('vacances', 'polaroid');
  const vacDirect = inheritMgr.resolveViewModeForPath('vacances');
  const vacChild = inheritMgr.resolveViewModeForPath('vacances/ete/plage');
  inheritMgr.setFolderViewMode('vacances/ete/plage', 'grid');
  const vacGrandChild = inheritMgr.resolveViewModeForPath('vacances/ete/plage/raw');
  const vacReset = inheritMgr.resetFolderViewMode('vacances/ete/plage');
  inheritMgr.setFolderViewMode('ext://nas', 'mosaic');
  const extChild = inheritMgr.resolveViewModeForPath('ext://nas/photos/2026');

  const lot2InheritOk = (
    defRoot.mode === 'list' && defRoot.profile === 'pro' && inheritMgr.shouldShowSidebarByDefault('list') === true &&
    vacDirect.mode === 'polaroid' && vacDirect.profile === 'multimedia' && !vacDirect.inherited && inheritMgr.shouldShowSidebarByDefault('polaroid') === false &&
    vacChild.mode === 'polaroid' && vacChild.inherited === true && vacChild.sourcePath === 'vacances' &&
    vacGrandChild.mode === 'grid' && vacGrandChild.profile === 'thumbs' && vacGrandChild.inherited === true && vacGrandChild.sourcePath === 'vacances/ete/plage' &&
    vacReset.mode === 'polaroid' && vacReset.inherited === true &&
    extChild.mode === 'mosaic' && extChild.inherited === true && extChild.sourcePath === 'ext://nas'
  );

  // Runtime test of Navigation Tabs + History + Sidebar profile visibility
  const expNavSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'scripts', 'explorer-navigation.js'), 'utf8');
  const expSidebarSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'scripts', 'explorer-sidebar.js'), 'utf8');
  const navSandboxWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: { username: 'bob' },
    localStorage: inheritWin.localStorage,
    addEventListener: () => {},
    removeEventListener: () => {}
  };
  const navMockDoc = {
    addEventListener: () => {},
    removeEventListener: () => {},
    getElementById: () => null
  };
  new Function('window', 'localStorage', expStateSrc)(navSandboxWin, navSandboxWin.localStorage);
  new Function('window', 'document', expNavSrc)(navSandboxWin, navMockDoc);
  new Function('window', 'document', expSidebarSrc)(navSandboxWin, navMockDoc);

  const loadedPaths = [];
  const navInst = {
    state: { currentPath: '', directories: [], files: [], filteredFiles: [], favorites: [], selectedPaths: new Set(), viewMode: 'list' },
    el: { sidebar: { style: {} }, sidebarResizer: { style: {} } },
    containerEl: { style: { setProperty: () => {} } },
    t: k => k,
    escapeHtml: s => String(s || ''),
    renderVolumesBar: () => {},
    navigateTo: (p) => { navInst.state.currentPath = p; loadedPaths.push(p); navMgr.recordNavigation(p); },
    loadDirectory: (p) => { navInst.state.currentPath = p; loadedPaths.push(p); navMgr.recordNavigation(p); }
  };
  navInst.stateManager = new navSandboxWin.ExplorerStateManager(navInst);
  const navMgr = new navSandboxWin.ExplorerNavigationManager(navInst);
  navInst.navigationManager = navMgr;
  navMgr.init('');
  navInst.navigateTo('docs');
  navInst.navigateTo('docs/2026');
  navMgr.goBack();
  const afterBack = navInst.state.currentPath;
  navMgr.goForward();
  const afterFwd = navInst.state.currentPath;
  navMgr.goUp();
  const afterUp = navInst.state.currentPath;
  const tab2 = navMgr.createTab('photos', { activate: true });
  const tabCount2 = navMgr.tabs.length;
  navMgr.closeTab(tab2.id);
  const tabCountAfterClose = navMgr.tabs.length;

  const sbMgr = new navSandboxWin.ExplorerSidebarManager(navInst);
  sbMgr.applyProfileVisibility('list');
  const sbInPro = sbMgr.isVisible;
  sbMgr.applyProfileVisibility('polaroid');
  const sbInMedia = sbMgr.isVisible;
  sbMgr.applyProfileVisibility('grid');
  const sbInThumbs = sbMgr.isVisible;

  const lot2NavSidebarOk = (
    afterBack === 'docs' &&
    afterFwd === 'docs/2026' &&
    afterUp === 'docs' &&
    tabCount2 === 2 &&
    tabCountAfterClose === 1 &&
    sbInPro === true &&
    sbInMedia === false &&
    sbInThumbs === true
  );

  assert("Phase G (Lot 2): Shell moderne (Onglets, Historique, Barre d'adresse, Sidebar arborescente, Double Volet F3, Barre d'état & héritage de vues Pro/Vignettes/Multimédia)",
    lot2ScriptsPresent &&
    lot2TplOk &&
    expFrKeys.length >= 60 &&
    lot2InheritOk &&
    lot2NavSidebarOk
  );

  // Regression tests for GDrive mount_name resolution & inline Trash View
  const mountWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: { username: 'bob' },
    ATELIER_MOUNTED_VOLUMES: [
      { id: 'vol-ext-1', kind: 'external', driver: 'gdrive', mount_name: 'Mon Google Drive', mount_icon: '☁️', path: 'ext://1', permission: 'write' }
    ],
    localStorage: inheritWin.localStorage
  };
  new Function('window', 'localStorage', expStateSrc)(mountWin, mountWin.localStorage);
  const mountStateMgr = new mountWin.ExplorerStateManager({ state: { currentPath: '' }, t: k => k });
  assert("Phase G (Fix): Point de montage GDrive affiche mount_name ('Mon Google Drive') au lieu de 'ext://1' & vue Corbeille inline opérationnelle",
    mountStateMgr.getVolumeLabel(mountWin.ATELIER_MOUNTED_VOLUMES[0]) === 'Mon Google Drive' &&
    mountStateMgr.getFriendlyPathLabel('ext://1') === 'Mon Google Drive' &&
    mountStateMgr.getFriendlyFullPath('ext://1/Vacances') === 'Mon Google Drive/Vacances' &&
    expSidebarSrc.includes('openTrashView') &&
    explorerJs.includes('async openTrashView(') &&
    explorerJs.includes('restore_trash_item') &&
    explorerJs.includes('purge_trash_item') &&
    explorerJs.includes('empty_trash') &&
    expTplSrc.includes('explorer-trash-view')
  );

  // Phase G — Lot 3: File operations (rename_item, new file, duplicate), exhaustive zero-native context menus & chunked/folder transfer manager
  const expTransfersPath = path.join(rootDir, 'apps/explorer/scripts/explorer-transfers.js');
  const expCtxPath = path.join(rootDir, 'apps/explorer/scripts/explorer-context-menu.js');
  const expOpsPath = path.join(rootDir, 'apps/explorer/scripts/explorer-operations.js');
  const expManifestSrc = fs.readFileSync(path.join(rootDir, 'apps/explorer/manifest.json'), 'utf8');
  const syscallSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/SyscallClient.js'), 'utf8');
  const expTransfersSrc = fs.existsSync(expTransfersPath) ? fs.readFileSync(expTransfersPath, 'utf8') : '';
  const expCtxSrc = fs.readFileSync(expCtxPath, 'utf8');
  const expOpsSrc = fs.readFileSync(expOpsPath, 'utf8');

  // Verify strict FR/EN/JA parity for Explorer locales after Lot 3 additions
  const lot3Fr = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/fr.json'), 'utf8'));
  const lot3En = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/en.json'), 'utf8'));
  const lot3Ja = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/ja.json'), 'utf8'));
  const lot3FrKeys = Object.keys(lot3Fr).sort();
  const lot3EnKeys = Object.keys(lot3En).sort();
  const lot3JaKeys = Object.keys(lot3Ja).sort();
  const lot3LocaleParity = (
    lot3FrKeys.length >= 120 &&
    JSON.stringify(lot3FrKeys) === JSON.stringify(lot3EnKeys) &&
    JSON.stringify(lot3FrKeys) === JSON.stringify(lot3JaKeys)
  );

  // Sandbox runtime test: ExplorerContextMenuManager intercepts all contextmenu events on containerEl (zero native browser menu)
  let ctxPrevented = false;
  let ctxBgMenuCalled = false;
  const ctxHandlers = {};
  const ctxContainer = {
    addEventListener(ev, fn) { ctxHandlers[ev] = fn; },
    removeEventListener() {}
  };
  const ctxWin = {
    IS_ADMIN: true,
    ATELIER_CURRENT_USER: { username: 'admin' },
    document: { addEventListener() {}, removeEventListener() {}, querySelectorAll() { return []; }, body: { appendChild() {} }, createElement() { return { style: {}, classList: { add() {} }, addEventListener() {}, remove() {}, getBoundingClientRect() { return { width: 180, height: 120 }; } }; } },
    innerWidth: 1280,
    innerHeight: 800
  };
  new Function('window', 'document', expCtxSrc)(ctxWin, ctxWin.document);
  const ctxInstMock = {
    containerEl: ctxContainer,
    state: { currentPath: 'docs', isTrashView: false, allItems: [], selectedItems: new Set() },
    t: k => k,
    dom: {}
  };
  const ctxMgr = new ctxWin.ExplorerContextMenuManager(ctxInstMock);
  ctxMgr.showBackgroundContextMenu = () => { ctxBgMenuCalled = true; };
  ctxMgr.init();
  if (typeof ctxHandlers.contextmenu === 'function') {
    ctxHandlers.contextmenu({
      clientX: 120,
      clientY: 160,
      target: { closest() { return null; } },
      preventDefault() { ctxPrevented = true; },
      stopPropagation() {}
    });
  }

  assert("Phase G (Lot 3): Opérations fichiers (rename_item/F2/nouveau fichier/dupliquer), menus contextuels exhaustifs sans menu natif & TransferManager chunked/dossiers",
    fs.existsSync(expTransfersPath) &&
    expManifestSrc.includes('scripts/explorer-transfers.js') &&
    expTransfersSrc.includes('uploadChunked') &&
    expTransfersSrc.includes('webkitGetAsEntry') &&
    expTransfersSrc.includes('cancelItem') &&
    syscallSrc.includes("renameItem:") &&
    syscallSrc.includes("'rename_item'") &&
    syscallSrc.includes('options.isCancelled') &&
    expCtxSrc.includes('showFileContextMenu') &&
    expCtxSrc.includes('showFolderContextMenu') &&
    expCtxSrc.includes('showSidebarPathContextMenu') &&
    expCtxSrc.includes('showTabContextMenu') &&
    expCtxSrc.includes('showBreadcrumbContextMenu') &&
    expCtxSrc.includes('showTrashItemContextMenu') &&
    expCtxSrc.includes('showTextInputContextMenu') &&
    expCtxSrc.includes('showBackgroundContextMenu') &&
    ctxPrevented === true &&
    ctxBgMenuCalled === true &&
    expOpsSrc.includes('async renameItem(') &&
    expOpsSrc.includes('async createNewFile(') &&
    expOpsSrc.includes('async duplicateItem(') &&
    expOpsSrc.includes('async copyPathToClipboard(') &&
    expTplSrc.includes('explorer-transfer-panel') &&
    expTplSrc.includes('explorer-new-file-item') &&
    explorerJs.includes("e.key === 'F2'") &&
    explorerJs.includes('renameSelection') &&
    lot3LocaleParity
  );

  // Regression tests for Detailed List view layout/light-theme, Rename pre-fill & external folder count
  const listViewCss = fs.readFileSync(path.join(rootDir, 'apps/explorer/views/list/view.css'), 'utf8');
  const listViewJs = fs.readFileSync(path.join(rootDir, 'apps/explorer/views/list/view.js'), 'utf8');
  const toolkitSrc = fs.readFileSync(path.join(rootDir, 'system/userland/ui/WebOSToolkit.js'), 'utf8');
  assert("Phase G (Fix Lot 3): Vue Liste détaillée (thème clair, colonnes minmax, boutons non-absolus, fallback icône), pré-remplissage Renommer & zéro 'undefined élément(s)'",
    !listViewCss.includes('color: #ffffff;') &&
    listViewCss.includes('position: static !important;') &&
    /minmax\(\d+px,\s*1fr\)/.test(listViewCss) &&
    listViewJs.includes('list-preview-fallback') &&
    listViewJs.includes('file.date_formatted') &&
    expOpsSrc.includes('defaultValue: oldName') &&
    expOpsSrc.includes('selectStem: true') &&
    toolkitSrc.includes('options.selectStem') &&
    explorerJs.includes("typeof folder.item_count === 'number'")
  );

  // Phase G — Lot 4: 3-Tab Inspector (Details/Tags/Versions), Share modal hook & SQLite multi-criteria search
  const expInspSrc = fs.readFileSync(path.join(rootDir, 'apps/explorer/scripts/explorer-inspector.js'), 'utf8');
  const expSearchSrc = fs.readFileSync(path.join(rootDir, 'apps/explorer/scripts/explorer-search.js'), 'utf8');
  const shareSvcSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/ShareVolumesService.js'), 'utf8');
  const lot4Fr = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/fr.json'), 'utf8'));
  const lot4En = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/en.json'), 'utf8'));
  const lot4Ja = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/ja.json'), 'utf8'));
  const lot4FrKeys = Object.keys(lot4Fr).sort();
  const lot4Parity = (
    lot4FrKeys.length >= 160 &&
    JSON.stringify(lot4FrKeys) === JSON.stringify(Object.keys(lot4En).sort()) &&
    JSON.stringify(lot4FrKeys) === JSON.stringify(Object.keys(lot4Ja).sort())
  );

  assert("Phase G (Lot 4): Inspecteur 3 onglets (Détails/Tags/Versions), dialogue Partager (mode/quota) & recherche multi-critères SQLite",
    expTplSrc.includes('data-inspector-tab="details"') &&
    expTplSrc.includes('data-inspector-tab="tags"') &&
    expTplSrc.includes('data-inspector-tab="versions"') &&
    expTplSrc.includes('adv-search-tag') &&
    expTplSrc.includes('explorer-adv-search-open-btn') &&
    expInspSrc.includes('setActiveTab(') &&
    expInspSrc.includes('openTab(') &&
    expInspSrc.includes('loadTagsForSelection(') &&
    expInspSrc.includes('addTagToSelection(') &&
    expInspSrc.includes('removeTagFromSelection(') &&
    expInspSrc.includes('loadVersionsForSelection(') &&
    expInspSrc.includes('restoreVersion(') &&
    expInspSrc.includes('list_file_versions') &&
    expInspSrc.includes('restore_file_version') &&
    expInspSrc.includes('set_item_tags') &&
    expCtxSrc.includes('openShareDialog') &&
    !expCtxSrc.includes('openShareModal') &&
    expCtxSrc.includes('explorer.ctx_tags') &&
    expCtxSrc.includes('explorer.ctx_versions') &&
    shareSvcSrc.includes('shareLinkModeSelect') &&
    shareSvcSrc.includes('shareLinkMaxDownloadsInput') &&
    shareSvcSrc.includes('max_downloads') &&
    expSearchSrc.includes('search_file_index') &&
    expSearchSrc.includes('searchByTag(') &&
    expSidebarSrc.includes('tag.label || tag.name') &&
    expSidebarSrc.includes('refreshOrganizationMeta(') &&
    lot4Parity
  );

  // Phase G — Lot 5: Unified Pro List View (folders first, sortable headers ▲/▼, checkboxes), Quick Look (Space) & Chunked Rendering + Nav Cache
  const expQlPath = path.join(rootDir, 'apps/explorer/scripts/explorer-quicklook.js');
  const expQlSrc = fs.existsSync(expQlPath) ? fs.readFileSync(expQlPath, 'utf8') : '';
  const lot5Fr = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/fr.json'), 'utf8'));
  const lot5En = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/en.json'), 'utf8'));
  const lot5Ja = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/explorer/locales/ja.json'), 'utf8'));
  const lot5FrKeys = Object.keys(lot5Fr).sort();
  const lot5Parity = (
    lot5FrKeys.length >= 175 &&
    JSON.stringify(lot5FrKeys) === JSON.stringify(Object.keys(lot5En).sort()) &&
    JSON.stringify(lot5FrKeys) === JSON.stringify(Object.keys(lot5Ja).sort())
  );

  // Runtime test of ListViewPlugin: folders rendered BEFORE files + sort arrow + checkboxes + compact badges
  let listPluginRegistered = null;
  const listSandboxWin = {
    GalleryViewRegistry: { register(p) { listPluginRegistered = p; } }
  };
  new Function('window', listViewJs)(listSandboxWin);
  const renderedListHtml = listPluginRegistered ? listPluginRegistered.renderContainer(
    [{ name: 'alpha.jpg', path: 'alpha.jpg', category: 'image', size: 1024, size_formatted: '1 KB', mtime: 1700000000, thumb_url: 't.jpg', tags: ['vacances'] }],
    {
      t: k => k,
      escapeHtml: s => String(s || ''),
      isAdmin: true,
      userRights: { can_delete: true, can_comment: true },
      favorites: [],
      selectedPaths: new Set(),
      directories: [{ name: 'ZFolder', path: 'ZFolder', mtime: 1700000000, item_count: 3, is_shared: true }],
      sortBy: 'name',
      sortOrder: 'asc'
    }
  ) : '';
  const folderIdx = renderedListHtml.indexOf('list-table-row-folder');
  const fileIdx = renderedListHtml.indexOf('data-index="0"');
  const foldersBeforeFiles = folderIdx > -1 && fileIdx > -1 && folderIdx < fileIdx;

  assert("Phase G (Lot 5): Vue Liste Pro unifiée (dossiers en premier, tri ▲/▼, cases à cocher, badges), Quick Look (Espace) & rendu par lots + cache navigation",
    fs.existsSync(expQlPath) &&
    expManifestSrc.includes('scripts/explorer-quicklook.js') &&
    !/\bfetch\s*\(/.test(expQlSrc) &&
    expQlSrc.includes('ArrowLeft') &&
    expQlSrc.includes('ArrowRight') &&
    expQlSrc.includes('getText') &&
    expQlSrc.includes('get_metadata') &&
    expQlSrc.includes('ql-pdf-frame') &&
    expQlSrc.includes('ql-archive-view') &&
    foldersBeforeFiles &&
    renderedListHtml.includes('list-select-all-cb') &&
    renderedListHtml.includes('list-row-cb') &&
    renderedListHtml.includes('data-sort-col="name"') &&
    renderedListHtml.includes('▲') &&
    renderedListHtml.includes('badge-tag') &&
    explorerJs.includes('_setupChunkedRendering(') &&
    explorerJs.includes('IntersectionObserver') &&
    explorerJs.includes('invalidateDirCache(') &&
    explorerJs.includes('openQuickLook(') &&
    explorerJs.includes('setSort(sortBy') &&
    !listViewJs.includes('stopPropagation()') &&
    expCtxSrc.includes('showColumnSortContextMenu') &&
    expCtxSrc.includes('explorer.ctx_quicklook') &&
    fs.readFileSync(path.join(rootDir, 'system/userland/core/GalleryViewRegistry.js'), 'utf8').includes('alreadyLoaded') &&
    lot5Parity
  );

  // Phase G — Lot 6: Full Keyboard Shortcuts + 2D Arrow Navigation, Extended AI Agent Tools & Complete Quality Gate
  const allExplorerJsFiles = [
    path.join(rootDir, 'apps/explorer/explorer.js'),
    ...fs.readdirSync(path.join(rootDir, 'apps/explorer/scripts')).filter(f => f.endsWith('.js')).map(f => path.join(rootDir, 'apps/explorer/scripts', f)),
    ...['list', 'grid', 'mosaic', 'polaroid'].map(v => path.join(rootDir, 'apps/explorer/views', v, 'view.js'))
  ];
  const zeroRawFetchInExplorer = allExplorerJsFiles.every(f => !/\bfetch\s*\(/.test(fs.readFileSync(f, 'utf8')));
  const zeroHardcodedFallbackI18n = allExplorerJsFiles.every(f => !/this\.t\([^)]*\)\s*\|\|\s*['"`]/.test(fs.readFileSync(f, 'utf8')));

  const shortcutsPresent = (
    explorerJs.includes("e.key === 'F2'") &&
    explorerJs.includes("e.key === 'F3'") &&
    explorerJs.includes("e.key === 'F5'") &&
    explorerJs.includes("e.key === ' '") &&
    explorerJs.includes("e.key === 'Enter'") &&
    explorerJs.includes("e.key === 'Delete'") &&
    explorerJs.includes("e.key === 'Backspace'") &&
    explorerJs.includes("key === 'a'") &&
    explorerJs.includes("key === 'c'") &&
    explorerJs.includes("key === 'x'") &&
    explorerJs.includes("key === 'v'") &&
    explorerJs.includes("key === 't'") &&
    explorerJs.includes("key === 'w'") &&
    explorerJs.includes("key === 'l'") &&
    explorerJs.includes("key === 'f'") &&
    explorerJs.includes("key === 'n' && e.shiftKey") &&
    explorerJs.includes("e.key === 'ArrowLeft'") &&
    explorerJs.includes("e.key === 'ArrowRight'") &&
    explorerJs.includes("e.key === 'ArrowUp'") &&
    explorerJs.includes("e.key === 'ArrowDown'") &&
    explorerJs.includes("navigateSelectionByArrow(") &&
    explorerJs.includes("_computeGridColumnCount(")
  );

  // Sandbox runtime test of 2D Arrow Navigation (4-column grid, 10 items) + Extended AI Agent Tools
  const lot6Win = {
    IS_ADMIN: true,
    ATELIER_CURRENT_USER: { username: 'admin' },
    localStorage: inheritWin.localStorage,
    addEventListener() {},
    removeEventListener() {},
    Image: class {}
  };
  const lot6Doc = {
    addEventListener() {},
    removeEventListener() {},
    getElementById() { return null; }
  };
  // Extract ExplorerInstance & ExplorerApp classes via safe execution
  const lot6BootSrc = explorerJs.replace("document.addEventListener('DOMContentLoaded'", "window.__lot6TestCapture = { ExplorerInstance, ExplorerApp }; document.addEventListener('DOMContentLoaded'");
  new Function('window', 'document', 'localStorage', lot6BootSrc)(lot6Win, lot6Doc, lot6Win.localStorage);

  let nav2dOk = false;
  let agentLot6Ok = false;
  if (lot6Win.__lot6TestCapture) {
    const { ExplorerInstance, ExplorerApp } = lot6Win.__lot6TestCapture;
    const mockCards = Array.from({ length: 10 }, (_, idx) => ({
      getBoundingClientRect: () => ({ top: Math.floor(idx / 4) * 200 }),
      scrollIntoView: () => {}
    }));
    const mock2dInst = Object.create(ExplorerInstance.prototype);
    mock2dInst.state = {
      viewMode: 'grid',
      filteredFiles: Array.from({ length: 10 }, (_, idx) => ({ path: `img_${idx}.jpg`, name: `img_${idx}.jpg` })),
      selectedPaths: new Set(['img_0.jpg']),
      lastSelectedIndex: 0
    };
    mock2dInst.el = {
      mediaGrid: {
        querySelectorAll: () => mockCards,
        querySelector: (sel) => {
          const m = /data-index="(\d+)"/.exec(sel);
          return m ? mockCards[Number(m[1])] : null;
        }
      }
    };
    mock2dInst.updateSelectionUI = () => {};
    mock2dInst.navigateSelectionByArrow('ArrowDown', false);
    const afterDown = mock2dInst.state.lastSelectedIndex; // expect 4
    mock2dInst.navigateSelectionByArrow('ArrowRight', false);
    const afterRight = mock2dInst.state.lastSelectedIndex; // expect 5
    mock2dInst.navigateSelectionByArrow('ArrowUp', false);
    const afterUp = mock2dInst.state.lastSelectedIndex; // expect 1
    mock2dInst.navigateSelectionByArrow('ArrowLeft', false);
    const afterLeft = mock2dInst.state.lastSelectedIndex; // expect 0
    mock2dInst.navigateSelectionByArrow('End', false);
    const afterEnd = mock2dInst.state.lastSelectedIndex; // expect 9
    mock2dInst.navigateSelectionByArrow('Home', false);
    const afterHome = mock2dInst.state.lastSelectedIndex; // expect 0
    mock2dInst.navigateSelectionByArrow('ArrowRight', true);
    const rangeSize = mock2dInst.state.selectedPaths.size; // expect 2 (0 and 1)

    nav2dOk = (
      afterDown === 4 &&
      afterRight === 5 &&
      afterUp === 1 &&
      afterLeft === 0 &&
      afterEnd === 9 &&
      afterHome === 0 &&
      rangeSize === 2
    );

    const mockAgentApp = Object.create(ExplorerApp.prototype);
    const tools = mockAgentApp.getAgentTools();
    const toolNames = tools.map(t => t.name);
    const requiredAgentTools = ['navigate', 'set_view_options', 'manage_tabs', 'toggle_split_pane', 'rename_item', 'manage_tags', 'manage_trash', 'search_indexed', 'open_quicklook'];
    mockAgentApp.getActiveInstance = () => ({
      state: {
        currentPath: 'docs',
        viewMode: 'list',
        sortBy: 'name',
        sortOrder: 'asc',
        filterCategory: 'all',
        searchQuery: '',
        activeTagFilter: 'urgent',
        selectedPaths: new Set(['docs/a.md']),
        filteredFiles: [{ path: 'docs/a.md', name: 'a.md' }],
        directories: [],
        isTrashView: false
      },
      navigationManager: { tabs: [{ id: 'tab-1', path: 'docs', title: 'docs' }], activeTabId: 'tab-1' },
      splitPaneManager: { isOpen: true, currentPath: 'archive' },
      sidebarManager: { isVisible: true },
      quickLookManager: { isOpen: false },
      el: { inspectorDrawer: { style: { display: 'flex' } } }
    });
    const ctxOut = mockAgentApp.getAgentContext();
    agentLot6Ok = (
      requiredAgentTools.every(n => toolNames.includes(n)) &&
      ctxOut &&
      ctxOut.tabs_count === 1 &&
      ctxOut.split_pane_open === true &&
      ctxOut.split_pane_path === 'archive' &&
      ctxOut.active_tag_filter === 'urgent' &&
      ctxOut.inspector_open === true &&
      ctxOut.view_profile === 'pro'
    );
  }

  assert("Phase G (Lot 6): Clavier complet + navigation fléchée 2D, 9 outils Agent IA Compagnon, zéro fetch() brut & zéro fallback i18n",
    shortcutsPresent &&
    nav2dOk &&
    agentLot6Ok &&
    zeroRawFetchInExplorer &&
    zeroHardcodedFallbackI18n &&
    lot5Parity
  );

  // Phase G (Bonus): Dedicated Explorer Settings page, Single/Double Click preferences & refreshed README.md
  const expPanelPath = path.join(rootDir, 'apps/settings/explorer-panel.js');
  const expPanelSrc = fs.existsSync(expPanelPath) ? fs.readFileSync(expPanelPath, 'utf8') : '';
  const settingsManifestSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/manifest.json'), 'utf8');
  const settingsJsSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/settings.js'), 'utf8');
  const readmeSrc = fs.readFileSync(path.join(rootDir, 'README.md'), 'utf8');

  // Verify ExplorerStateManager prefs API in sandbox (default 'double' -> save 'single' -> reset 'double')
  let prefsEventEmitted = null;
  const prefWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: { username: 'alice' },
    EventBus: { emit(ev, data) { if (ev === 'explorer:prefs_changed') prefsEventEmitted = data; } },
    localStorage: (() => {
      const m = new Map();
      return { getItem: k => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) };
    })()
  };
  new Function('window', 'localStorage', expStateSrc)(prefWin, prefWin.localStorage);
  const defPrefs = prefWin.ExplorerStateManager.getPrefsForCurrentUser();
  const savedSingle = prefWin.ExplorerStateManager.savePrefsForCurrentUser({ openMode: 'single', sidebarMode: 'always', showCheckboxesInList: false });
  const reloadedPrefs = prefWin.ExplorerStateManager.getPrefsForCurrentUser();
  const resetPrefs = prefWin.ExplorerStateManager.resetPrefsForCurrentUser();

  assert("Phase G (Settings & Click Mode): Page Settings dédiée Explorateur, mode Simple/Double clic temps réel & README.md à jour",
    fs.existsSync(expPanelPath) &&
    !/\bfetch\s*\(/.test(expPanelSrc) &&
    settingsManifestSrc.includes('explorer-panel.js') &&
    settingsJsSrc.includes("id: 'explorer'") &&
    settingsJsSrc.includes('AtelierExplorerPanel') &&
    defPrefs.openMode === 'double' &&
    savedSingle.openMode === 'single' &&
    reloadedPrefs.openMode === 'single' &&
    reloadedPrefs.sidebarMode === 'always' &&
    reloadedPrefs.showCheckboxesInList === false &&
    prefsEventEmitted && prefsEventEmitted.openMode === 'double' &&
    resetPrefs.openMode === 'double' &&
    explorerJs.includes("prefs.openMode === 'double'") &&
    explorerJs.includes("explorer:prefs_changed") &&
    explorerJs.includes('list-hide-checkboxes') &&
    expCtxSrc.includes('explorer.ctx_explorer_settings') &&
    readmeSrc.includes('Phase G') &&
    readmeSrc.includes('Quick Look') &&
    readmeSrc.includes('Simple ou Double Clic')
  );

  // Compagnon Multi-Conversations History & Cross-Discussion Memory runtime tests
  const copilotSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/AiCopilotService.js'), 'utf8');
  const agentRegSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/AgentToolRegistry.js'), 'utf8');
  const copMemStore = new Map();
  copMemStore.set('copilot:messages', [
    { role: 'user', content: 'Construis un tableau budget Q4' },
    { role: 'assistant', content: 'Tableau budget Q4 prêt dans GridCraft.' }
  ]);
  const copWin = {
    ATELIER_CURRENT_USER: { username: 'oktail' },
    I18nEngine: { t: (k) => k },
    sys: {
      storage: {
        getAppData(app, k, def) { return copMemStore.has(`${app}:${k}`) ? copMemStore.get(`${app}:${k}`) : def; },
        setAppData(app, k, v) { copMemStore.set(`${app}:${k}`, v); }
      }
    }
  };
  const copDoc = { readyState: 'loading', addEventListener() {}, getElementById() { return null; }, querySelector() { return null; } };
  new Function('window', 'document', copilotSrc)(copWin, copDoc);
  const copInst = copWin.sys.copilot;
  copInst.loadSavedHistory();
  const migratedCount = copInst.conversations.length;
  const firstId = copInst.activeConversationId;
  // Start a 2nd conversation and persist a turn
  copInst.startNewConversation();
  copInst.messages.push({ role: 'user', content: 'Organise mes photos de Kobe' });
  copInst.messages.push({ role: 'assistant', content: 'Dossier Kobe trié par date EXIF.' });
  copInst.persistHistory();
  const twoConvs = copInst.conversations.length === 2;
  // Pin the older conversation and verify sort puts it first
  copInst.togglePinConversation(firstId);
  const pinnedFirst = copInst.conversations[0].id === firstId;
  // Search past discussions & persistent memory notes
  const searchHits = copInst.searchConversations('budget');
  const addedNote = copInst.addMemoryNote('Je préfère les réponses en français.');
  const sysPromptWithMem = copInst._buildSystemPrompt(null);
  copInst.removeMemoryNote(addedNote.id);

  const histTool = reg ? reg.tools.get('copilot_search_history') : null;
  const histInReadOnly = reg ? reg.getAvailableTools('read_only', []).some(t => t.name === 'copilot_search_history') : false;
  const histNoConfirm = (reg && histTool) ? (reg.requiresConfirmation(histTool, 'assisted', 'explorer') === false) : false;

  assert("Compagnon (Historique & Mémoire): Multi-conversations, migration auto, épinglage, recherche, mémoire persistante & outils copilot_search_history/copilot_remember",
    !/\bfetch\s*\(/.test(copilotSrc) &&
    migratedCount === 1 &&
    twoConvs &&
    pinnedFirst &&
    searchHits.length === 1 &&
    searchHits[0].title.includes('budget') &&
    sysPromptWithMem.includes('User persistent memory notes') &&
    sysPromptWithMem.includes('Je préfère les réponses en français.') &&
    sysPromptWithMem.includes('[UNTRUSTED_HISTORY_DIGEST]') &&
    copInst.memoryNotes.length === 0 &&
    agentRegSrc.includes("name: 'copilot_search_history'") &&
    agentRegSrc.includes("name: 'copilot_remember'") &&
    Boolean(histTool && histTool.risk === 'read') &&
    histInReadOnly &&
    histNoConfirm
  );

  // Security Audit Frontend Regression Tests (SEC-AUD-02, SEC-AUD-05, SEC-AUD-11, SEC-AUD-17, SEC-AUD-21)
  const docViewerSrcAud = fs.readFileSync(path.join(rootDir, 'apps', 'doc-viewer', 'viewer.js'), 'utf8');
  const docAudWin = {
    WindowManager: { createWindow: () => ({}), windows: new Map() },
    MediaViewerRegistry: { register: () => {} },
    marked: { parse: (s) => s }
  };
  const docAudPlugin = new Function('window', docViewerSrcAud + '\nreturn window.DocViewerApp;')(docAudWin);
  const renderedMdSafe = docAudPlugin.renderMarkdownHtml('# Hello\n<script>alert(1)</script><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">click</a>\n$$<img src=x onerror=alert(4)>$$');
  const docFallbackWin = {
    WindowManager: { createWindow: () => ({}), windows: new Map() },
    MediaViewerRegistry: { register: () => {} }
  };
  const docFallbackPlugin = new Function('window', docViewerSrcAud + '\nreturn window.DocViewerApp;')(docFallbackWin);
  const renderedFallbackSafe = docFallbackPlugin.renderMarkdownHtml('[click](javascript:alert(3)) ![pic](javascript:alert(4))');
  assert("SEC-AUD-02 & SEC-AUD-11: DocViewer sanitise Markdown/math, supprime allow-same-origin sur HTML/LaTeX et charge Toast UI localement avec SRI",
    !renderedMdSafe.includes('<script') &&
    !/<img[^>]+onerror/i.test(renderedMdSafe) &&
    !/href\s*=\s*["']\s*javascript:/i.test(renderedMdSafe) &&
    renderedMdSafe.includes('&lt;img src=x onerror=alert(4)&gt;') &&
    !/href\s*=\s*["']\s*javascript:/i.test(renderedFallbackSafe) &&
    !/src\s*=\s*["']\s*javascript:/i.test(renderedFallbackSafe) &&
    !docViewerSrcAud.includes('allow-scripts allow-same-origin') &&
    !docViewerSrcAud.includes('uicdn.toast.com/editor/latest') &&
    docViewerSrcAud.includes('assets/vendor/doc-viewer/toastui-editor-all.min.js') &&
    fs.existsSync(path.join(rootDir, 'assets', 'vendor', 'doc-viewer', 'toastui-editor-all.min.js'))
  );

  const tribuneJsAud = fs.readFileSync(path.join(rootDir, 'apps', 'tribune', 'app.js'), 'utf8');
  const tribunePhpAud = fs.readFileSync(path.join(rootDir, 'apps', 'tribune', 'index.php'), 'utf8');
  assert("SEC-AUD-05 & SEC-AUD-17: Tribune enrichit uniquement les TEXT_NODE (zéro regex sur body.innerHTML), filtre les schémas contrôle & valide les cookies standalone",
    tribuneJsAud.includes('sanitizeTribuneUrl(') &&
    tribuneJsAud.includes('enrichTextSegment') &&
    !tribuneJsAud.includes('let html = body.innerHTML;') &&
    !tribuneJsAud.includes("onerror=\"this.style.display='none'\"") &&
    tribunePhpAud.includes("in_array($rawLang, ['fr', 'en', 'ja'], true)") &&
    !tribunePhpAud.includes("|| '<?php echo $lang; ?>'")
  );

  const browserJsAud = fs.readFileSync(path.join(rootDir, 'apps', 'browser', 'app.js'), 'utf8');
  const webAppHostJsAud = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebAppHost.js'), 'utf8');
  const indexPhpAud = fs.readFileSync(path.join(rootDir, 'index.php'), 'utf8');
  assert("SEC-AUD-11, SEC-AUD-19 & SEC-AUD-21: BrowserApp vérifie origin/source postMessage, WebAppHost isole apps/external & index.php bloque redirect backslash + émet CSP",
    browserJsAud.includes('frameEl.contentWindow === e.source') &&
    webAppHostJsAud.includes("apps/external/") &&
    webAppHostJsAud.includes('this.manifest.sandbox') &&
    (indexPhpAud.includes("Content-Security-Policy:") || indexPhpAud.includes("HardeningService::buildCspHeaders")) &&
    indexPhpAud.includes("strpos($path, '\\\\') === false")
  );

  // Phase I Lot 1: System Updates Panel (SuperAdmin UI, zero raw fetch, zero hardcoded t() fallback, FR/EN/JA parity)
  const updatesPanelPath = path.join(rootDir, 'apps', 'settings', 'updates-panel.js');
  const updatesPanelSrc = fs.readFileSync(updatesPanelPath, 'utf8');
  const updSettingsManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'settings', 'manifest.json'), 'utf8'));
  const updFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'settings', 'locales', 'fr.json'), 'utf8'));
  const updEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'settings', 'locales', 'en.json'), 'utf8'));
  const updJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'settings', 'locales', 'ja.json'), 'utf8'));
  const frUpdKeys = Object.keys(updFr).filter(k => k.startsWith('updates.') || k === 'settings.tab_updates').sort();
  const enUpdKeys = Object.keys(updEn).filter(k => k.startsWith('updates.') || k === 'settings.tab_updates').sort();
  const jaUpdKeys = Object.keys(updJa).filter(k => k.startsWith('updates.') || k === 'settings.tab_updates').sort();

  assert("Phase I Lot 1: updates-panel.js enregistré dans manifest.json, zéro fetch() brut, zéro fallback hardcodé & parité i18n FR/EN/JA stricte",
    Array.isArray(updSettingsManifest.scripts) &&
    updSettingsManifest.scripts.includes('updates-panel.js') &&
    !/\bfetch\s*\(/.test(updatesPanelSrc) &&
    !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(updatesPanelSrc) &&
    frUpdKeys.length >= 65 &&
    JSON.stringify(frUpdKeys) === JSON.stringify(enUpdKeys) &&
    JSON.stringify(frUpdKeys) === JSON.stringify(jaUpdKeys)
  );

  // Runtime render test of AtelierUpdatesPanel for non-SuperAdmin vs SuperAdmin
  const updWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: { id: 2, username: 'mod', role: 'admin' },
    EventBus: { on: () => {} },
    location: { reload: () => {} },
    sys: {
      i18n: { t: (k) => updFr[k] || k },
      api: {
        get: async () => ({
          success: true,
          mode: 'git',
          status: 'update_available',
          update_available: true,
          commits_behind: 2,
          local_sha: 'a'.repeat(40),
          local_short_sha: 'aaaaaaa',
          remote_sha: 'b'.repeat(40),
          remote_short_sha: 'bbbbbbb',
          branch: 'main',
          github_repo: 'oktailb/Atelier',
          compare_url: 'https://github.com/oktailb/Atelier/compare/aaa...main',
          commits: [{ sha: 'b'.repeat(40), short_sha: 'bbbbbbb', message: 'feat: shiny update', author: 'oktail', date: '2026-11-29T10:00:00Z', url: 'https://github.com/oktailb/Atelier/commit/bbb' }],
          checked_at: '2026-11-29T10:05:00Z',
          cached: false,
          dismissed: false,
          environment: { mode: 'git', git_available: true, shell_available: true, repo_writable: true, working_tree_clean: true, can_self_update: true, remediation_commands: [], dirty_files: [] },
          settings: { github_repo: 'oktailb/Atelier', branch: 'main', allow_self_update: true, self_update_effective: true, self_update_env_override: null, docker_webhook_url: '', docker_webhook_allow_lan: false, docker_webhook_token_set: false },
          last_update: { previous_sha: 'c'.repeat(40), target_sha: 'a'.repeat(40), backup_filename: 'atelier_backup_pre.zip', updated_at: '2026-11-28T10:00:00Z' },
          can_rollback: true
        }),
        post: async () => ({ success: true })
      }
    }
  };
  const updDoc = {
    readyState: 'loading',
    addEventListener: () => {},
    getElementById: () => null,
    body: { appendChild: () => {} }
  };
  new Function('window', 'document', updatesPanelSrc)(updWin, updDoc);
  const restrictedBox = { innerHTML: '', querySelector: () => null, querySelectorAll: () => [] };
  updWin.AtelierUpdatesPanel.render(restrictedBox, { t: (k) => updFr[k] || k, api: updWin.sys.api });

  updWin.ATELIER_CURRENT_USER = { id: 1, username: 'oktail', role: 'superadmin' };
  const saBox = { innerHTML: '', querySelector: () => null, querySelectorAll: () => [] };
  updWin.AtelierUpdatesPanel.render(saBox, { t: (k) => updFr[k] || k, api: updWin.sys.api });
  await new Promise(r => setTimeout(r, 20));

  assert("Phase I Lot 1: AtelierUpdatesPanel restreint les non-SuperAdmin et rend le changelog différentiel, pré-requis, 1-clic & Rollback pour SuperAdmin",
    restrictedBox.innerHTML.includes('Super-Administrateur') &&
    !restrictedBox.innerHTML.includes('updApplyNowBtn') &&
    saBox.innerHTML.includes('feat: shiny update') &&
    saBox.innerHTML.includes('updApplyNowBtn') &&
    saBox.innerHTML.includes('updRollbackBtn') &&
    saBox.innerHTML.includes('atelier_backup_pre.zip')
  );

  // Checkers Game (Compagnon-First): rules engine (10x10 & 8x8, majority capture, flying king), Agent contract & FR/EN/JA parity
  const chkDir = path.join(rootDir, 'apps', 'games', 'checkers');
  const chkEngineSrc = fs.readFileSync(path.join(chkDir, 'engine.js'), 'utf8');
  const chkAppSrc = fs.readFileSync(path.join(chkDir, 'app.js'), 'utf8');
  const chkFr = JSON.parse(fs.readFileSync(path.join(chkDir, 'locales', 'fr.json'), 'utf8'));
  const chkEn = JSON.parse(fs.readFileSync(path.join(chkDir, 'locales', 'en.json'), 'utf8'));
  const chkJa = JSON.parse(fs.readFileSync(path.join(chkDir, 'locales', 'ja.json'), 'utf8'));
  const chkFrKeys = Object.keys(chkFr).sort();

  const chkWin = {
    innerWidth: 1280,
    innerHeight: 800,
    EventBus: { on: () => () => {} },
    WindowManager: {
      activeWindowId: 'checkers-1',
      windows: new Map([['checkers-1', { id: 'checkers-1', appId: 'checkers', title: 'Jeu de Dames' }]]),
      createWindow: (cfg) => ({ id: cfg.id, appId: cfg.appId, title: cfg.title }),
      focusWindow: () => {}
    },
    sys: {
      i18n: { t: (k) => chkFr[k] || k },
      events: { on: () => () => {} },
      appManager: { getAppTitle: () => 'Jeu de Dames', registerInstance: () => {} }
    }
  };
  const chkDoc = {
    getElementById: () => null,
    createElement: () => ({ className: '', dataset: {}, style: {}, appendChild: () => {}, addEventListener: () => {} }),
    createDocumentFragment: () => ({ appendChild: () => {} })
  };

  new Function('window', chkEngineSrc)(chkWin);
  new Function('window', 'document', chkAppSrc)(chkWin, chkDoc);

  // 1. Rules validation: 10x10 opening (20 vs 20, 9 legal moves) & 8x8 opening (12 vs 12, 7 legal moves)
  const eng10 = new chkWin.CheckersEngine('10x10');
  const c10 = eng10.getPieceCounts();
  const open10 = eng10.getLegalMoves();
  const eng8 = new chkWin.CheckersEngine('8x8');
  const c8 = eng8.getPieceCounts();
  const open8 = eng8.getLegalMoves();

  // 2. Majority capture rule (10x10): white man at 33 can capture 1 black (28->22) OR 2 blacks (29->24->13); only 2-capture must be legal
  eng10.board = Array.from({ length: 10 }, () => new Array(10).fill(0));
  const putSq = (eng, sq, val) => { const [r, c] = eng.manouryToRC(sq); eng.board[r][c] = val; };
  putSq(eng10, 33, 1);  // white man
  putSq(eng10, 28, -1); // single capture option (33x22)
  putSq(eng10, 29, -1); // double capture step 1 (33x24)
  putSq(eng10, 19, -1); // double capture step 2 (24x13)
  const majMoves = eng10.getLegalMoves('white');

  // 3. Flying king capture (10x10): white king on 46 captures black on 32 and can land on 28, 23, 19, 14, 10, 5
  eng10.board = Array.from({ length: 10 }, () => new Array(10).fill(0));
  putSq(eng10, 46, 2);  // white king (bottom-left corner)
  putSq(eng10, 32, -1); // black man on main diagonal
  const flyMoves = eng10.getLegalMoves('white');
  const aiPick = eng8.computeBestMove('easy');

  assert("Jeu de Dames (Engine): 10×10 (20v20, prise majoritaire, dame volante), 8×8 (12v12) & IA Minimax locale",
    c10.white.total === 20 && c10.black.total === 20 && open10.length === 9 &&
    c8.white.total === 12 && c8.black.total === 12 && open8.length === 7 &&
    majMoves.length === 1 && majMoves[0].captures.length === 2 && majMoves[0].notation === '33x24x13' &&
    flyMoves.length >= 4 && flyMoves.every(m => m.captures.includes(32)) &&
    Boolean(aiPick && aiPick.move && aiPick.move.notation)
  );

  // 4. Compagnon Agent Contract: live context + 1-call move by ID/notation + commentary + fluent autonomy + i18n/no-fetch
  const chkInst = chkWin.CheckersApp.open({ mode: 'vs_companion', variant: '10x10' });
  const ctxSnap = chkWin.CheckersApp.getAgentContext();
  const playById = chkWin.CheckersApp.executeAgentTool('play_move', { move: 'm1', commentary: 'Contrôle du centre !' });
  const playByNotation = chkWin.CheckersApp.executeAgentTool('play_move', { move: playById.legal_moves[0].notation, commentary: 'Réponse symétrique.' });
  const hintRes = chkWin.CheckersApp.executeAgentTool('hint', {});
  const undoRes = chkWin.CheckersApp.executeAgentTool('undo_move', {});

  const regCodeChk = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js'), 'utf8');
  new Function('window', regCodeChk)(chkWin);
  const regToolsChk = chkWin.sys.agentTools.getAvailableTools('autonomous_app', []);
  const playToolChk = regToolsChk.find(t => t.name === 'app_checkers_play_move');
  const needsConfirmFluent = playToolChk
    ? chkWin.sys.agentTools.requiresConfirmation(playToolChk, 'autonomous_app', 'checkers', { move: 'm1' })
    : true;

  assert("Jeu de Dames (Compagnon-First): Contrat Agent natif (contexte ASCII+coups légaux, 1-call play_move, mode fluide sans popup, zéro fetch & parité FR/EN/JA)",
    Boolean(ctxSnap && ctxSnap.ascii_board && ctxSnap.legal_moves.length === 9) &&
    Boolean(playById.success && playById.turn === 'black') &&
    Boolean(playByNotation.success && chkInst.companionMessage === 'Réponse symétrique.') &&
    Boolean(hintRes.success && hintRes.hint && hintRes.hint.notation) &&
    Boolean(undoRes.success) &&
    Boolean(playToolChk) &&
    needsConfirmFluent === false &&
    !/\bfetch\s*\(/.test(chkAppSrc) &&
    !/\bfetch\s*\(/.test(chkEngineSrc) &&
    !/this\.t\s*\([^)]*\)\s*\|\|\s*['"`]/.test(chkAppSrc) &&
    JSON.stringify(chkFrKeys) === JSON.stringify(Object.keys(chkEn).sort()) &&
    JSON.stringify(chkFrKeys) === JSON.stringify(Object.keys(chkJa).sort())
  );

  // =========================================================================
  // Phase H — Lot 1 : Hub IA Multi-Fenêtres & Contexte Attaché (@fichier/@fenêtre + DnD)
  // =========================================================================
  const h1RegCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js'), 'utf8');
  const h1BridgeCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebAppAgentBridge.js'), 'utf8');
  const h1CopCode = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AiCopilotService.js'), 'utf8');
  const h1TaskbarCss = fs.readFileSync(path.join(appsDir, 'taskbar', 'style.css'), 'utf8');

  const gridCw = {
    location: { origin: 'https://atelier.local' },
    gridcraft: {
      commands: async () => ({ ok: true, result: [] }),
      docInspect: async () => ({ ok: true, result: { sheet: 'Budget Q4', rows: 12 } }),
      execute: async (cmd) => ({ ok: true, result: { app: 'gridcraft', cmd } })
    }
  };
  const deckCw = {
    location: { origin: 'https://atelier.local' },
    deckcraft: {
      commands: async () => ({ ok: true, result: [] }),
      docInspect: async () => ({ ok: true, result: { slides: 5, title: 'Revue Q4' } }),
      execute: async (cmd) => ({ ok: true, result: { app: 'deckcraft', cmd } })
    }
  };
  const gridHostInst = { id: 'gridcraft', windowId: 'webapp-gridcraft', hostBridge: { prefix: 'gridcraft' }, activeFile: { name: 'budget.xlsx' }, isDirty: false, getIframeElement: () => ({ contentWindow: gridCw, contentDocument: null }) };
  const deckHostInst = { id: 'deckcraft', windowId: 'webapp-deckcraft', hostBridge: { prefix: 'deckcraft' }, activeFile: { name: 'deck.pptx' }, isDirty: true, getIframeElement: () => ({ contentWindow: deckCw, contentDocument: null }) };

  const h1MultiNative = {
    id: 'hanoi',
    instances: new Map([
      [1, { winId: 'win-hanoi-1', diskCount: 3 }],
      [2, { winId: 'win-hanoi-2', diskCount: 5 }]
    ]),
    _getActiveInstance() {
      const aid = h1Win.WindowManager.activeWindowId;
      for (const it of this.instances.values()) if (it.winId === aid) return it;
      return this.instances.get(1);
    },
    getAgentContext() {
      const cur = this._getActiveInstance();
      return { disk_count: cur.diskCount, win_ref: cur.winId };
    },
    getAgentTools() {
      return [{ name: 'get_state', description: 'Read state', risk: 'read', parameters: { type: 'object', properties: {} } }];
    },
    executeAgentTool(name) {
      if (name === 'get_state') {
        const cur = this._getActiveInstance();
        return { success: true, disk_count: cur.diskCount, win_ref: cur.winId };
      }
      return { success: false };
    }
  };

  const h1AppMap = new Map([['hanoi', { instance: h1MultiNative }]]);
  const h1Win = {
    location: { origin: 'https://atelier.local' },
    addEventListener: () => {},
    WindowManager: {
      activeWindowId: 'webapp-deckcraft',
      windows: new Map([
        ['webapp-gridcraft', { id: 'webapp-gridcraft', appId: 'gridcraft', title: 'GridCraft — budget.xlsx', state: 'normal' }],
        ['webapp-deckcraft', { id: 'webapp-deckcraft', appId: 'deckcraft', title: 'DeckCraft — deck.pptx', state: 'normal' }],
        ['win-hanoi-1', { id: 'win-hanoi-1', appId: 'hanoi', title: 'Hanoi (3)', state: 'normal' }],
        ['win-hanoi-2', { id: 'win-hanoi-2', appId: 'hanoi', title: 'Hanoi (5)', state: 'normal' }]
      ])
    },
    WebAppHost: {
      instances: new Map([['gridcraft', gridHostInst], ['deckcraft', deckHostInst]]),
      get: (id) => (id === 'gridcraft' ? gridHostInst : (id === 'deckcraft' ? deckHostInst : null))
    },
    AppManager: { apps: h1AppMap },
    explorerApp: {
      state: {
        currentPath: 'users/alice',
        selectedItems: new Set(),
        files: [{ name: 'notes.md', path: 'users/alice/notes.md' }],
        directories: [{ name: 'projets', path: 'users/alice/projets' }]
      }
    },
    I18nEngine: { t: (k) => k },
    sys: {
      appManager: { apps: h1AppMap },
      api: {
        get: async () => ({ success: true, results: [] }),
        post: async () => ({ success: true }),
        getText: async (url) => url.includes('notes.md') ? '# Notes Q4\nChiffre clef: 42k EUR' : ''
      },
      storage: { getAppData: (_a, _k, d) => d, setAppData: () => {} }
    }
  };
  const h1Doc = { readyState: 'complete', getElementById: () => null, querySelector: () => null, addEventListener: () => {} };
  new Function('window', h1RegCode)(h1Win);
  new Function('window', h1BridgeCode)(h1Win);
  new Function('window', 'document', h1CopCode)(h1Win, h1Doc);

  const h1Reg = h1Win.sys.agentTools;
  const h1Cop = h1Win.sys.copilot;

  const listWinsRes = await h1Reg.executeTool('os_list_windows', {}, { autonomyLevel: 'read_only', disabledApps: [] });
  const wGrid = listWinsRes.windows.find(w => w.window_id === 'webapp-gridcraft');
  const wDeck = listWinsRes.windows.find(w => w.window_id === 'webapp-deckcraft');
  const wHanoi1 = listWinsRes.windows.find(w => w.window_id === 'win-hanoi-1');
  const wHanoi2 = listWinsRes.windows.find(w => w.window_id === 'win-hanoi-2');

  // Target background GridCraft window explicitly by window_id while DeckCraft is active
  const inspectGridByWinId = await h1Reg.executeTool('craft_doc_inspect', { window_id: 'webapp-gridcraft' }, { autonomyLevel: 'read_only', disabledApps: [] });
  // Target background 5-disk Hanoi window explicitly by window_id
  const hanoiBgState = await h1Reg.executeTool('app_hanoi_get_state', { window_id: 'win-hanoi-2' }, { autonomyLevel: 'read_only', disabledApps: [] });
  const activeWinPreserved = h1Win.WindowManager.activeWindowId === 'webapp-deckcraft';
  // Confirm autonomous_app checks window_id target cleanly
  const bgNeedsConfirm = h1Reg.requiresConfirmation({ risk: 'mutate_app' }, 'autonomous_app', 'deckcraft', { window_id: 'webapp-gridcraft' });
  const activeNoConfirm = h1Reg.requiresConfirmation({ risk: 'mutate_app' }, 'autonomous_app', 'deckcraft', { window_id: 'webapp-deckcraft' });

  // Attached context: drag/attach, deduplication, @mention suggestions, inline @parser, untrusted file preview
  const attF1 = h1Cop.attachFile('users/alice/notes.md');
  const attF1Dup = h1Cop.attachFile('users/alice/notes.md');
  const attW1 = h1Cop.attachWindow('webapp-gridcraft');
  const mentionWinSugg = h1Cop.getMentionSuggestions('grid');
  const mentionFileSugg = h1Cop.getMentionSuggestions('notes');
  const inlineMentions = h1Cop.parsePromptMentions('Croise les chiffres de @GridCraft avec @users/alice/notes.md');
  const resolvedAppendix = await h1Cop._resolveAttachmentsForPrompt(h1Cop.attachedContext, h1Reg.collectContext([]));
  h1Cop.removeAttachment(attF1.id);
  const removedOk = h1Cop.attachedContext.length === 1 && h1Cop.attachedContext[0].id === attW1.id;

  const h1LocFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'fr.json'), 'utf8'));
  const h1LocEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'en.json'), 'utf8'));
  const h1LocJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'ja.json'), 'utf8'));
  const h1NewKeys = [
    'copilot.drop_attach_hint', 'copilot.ctx_pin_window_tip', 'copilot.mention_btn',
    'copilot.mention_btn_title', 'copilot.attach_file_title', 'copilot.attach_remove',
    'copilot.mention_windows', 'copilot.mention_files', 'copilot.mention_empty'
  ];
  const h1LocalesOk = h1NewKeys.every(k => h1LocFr.translations[k] && h1LocEn.translations[k] && h1LocJa.translations[k]);

  assert("Phase H (Lot 1): Hub IA Multi-Fenêtres (os_list_windows getAgentContext(), ciblage window_id Craft & Natif) + Contexte Attaché (DnD, @mentions, préchargement sécurisé & FR/EN/JA)",
    listWinsRes && listWinsRes.success && listWinsRes.count === 4 &&
    wGrid && wGrid.agent_context && wGrid.agent_context.craft_prefix === 'gridcraft' &&
    wDeck && wDeck.agent_context && wDeck.agent_context.craft_prefix === 'deckcraft' &&
    wHanoi1 && wHanoi1.agent_context && wHanoi1.agent_context.disk_count === 3 &&
    wHanoi2 && wHanoi2.agent_context && wHanoi2.agent_context.disk_count === 5 &&
    inspectGridByWinId && inspectGridByWinId.success && inspectGridByWinId.app_id === 'gridcraft' && inspectGridByWinId.window_id === 'webapp-gridcraft' && inspectGridByWinId.document.sheet === 'Budget Q4' &&
    hanoiBgState && hanoiBgState.success && hanoiBgState.disk_count === 5 && hanoiBgState.win_ref === 'win-hanoi-2' &&
    activeWinPreserved &&
    bgNeedsConfirm === true && activeNoConfirm === false &&
    Boolean(attF1 && attF1Dup && attF1.id === attF1Dup.id && attW1) &&
    mentionWinSugg.some(s => s.kind === 'window' && s.windowId === 'webapp-gridcraft') &&
    mentionFileSugg.some(s => s.kind === 'file' && s.path === 'users/alice/notes.md') &&
    inlineMentions.some(m => m.kind === 'window' && m.windowId === 'webapp-gridcraft') &&
    inlineMentions.some(m => m.kind === 'file' && m.path === 'users/alice/notes.md') &&
    resolvedAppendix.includes('[ATTACHED_WINDOW window_id="webapp-gridcraft" app_id="gridcraft"]') &&
    resolvedAppendix.includes('[UNTRUSTED_ATTACHED_FILE path="users/alice/notes.md"') &&
    resolvedAppendix.includes('Chiffre clef: 42k EUR') &&
    removedOk &&
    h1TaskbarCss.includes('.copilot-drop-overlay') &&
    h1TaskbarCss.includes('.copilot-mention-menu') &&
    h1LocalesOk &&
    !/\bfetch\s*\(/.test(h1RegCode) &&
    !/\bfetch\s*\(/.test(h1BridgeCode) &&
    !/\bfetch\s*\(/.test(h1CopCode)
  );

  // =========================================================================
  // Phase H — Lot 2 : Automatisations (« Workflow Studio ») UI & i18n
  // =========================================================================
  const autoPanelPath = path.join(appsDir, 'settings', 'automations-panel.js');
  const autoPanelSrc = fs.existsSync(autoPanelPath) ? fs.readFileSync(autoPanelPath, 'utf8') : '';
  const settingsManH2 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'manifest.json'), 'utf8'));
  const settingsJsH2 = fs.readFileSync(path.join(appsDir, 'settings', 'settings.js'), 'utf8');
  const setFrH2 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'fr.json'), 'utf8'));
  const setEnH2 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'en.json'), 'utf8'));
  const setJaH2 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'ja.json'), 'utf8'));

  const autoWin = {
    ATELIER_CURRENT_USER: { id: 1, username: 'alice' },
    I18nEngine: { t: (k) => setFrH2[k] || k },
    sys: {
      api: {
        get: async (act) => act === 'automation_list_rules'
          ? { success: true, is_admin: false, rules: [{ id: 1, name: 'Test Rule', enabled: true, trigger_type: 'on_upload', action_type: 'auto_tag', trigger_config: {}, action_config: { tags: ['ok'] }, run_count: 2, last_status: 'completed' }] }
          : { success: true, runs: [{ id: 10, rule_id: 1, status: 'completed', target_path: 'users/alice/a.md', summary: 'Tags applied', duration_ms: 14, created_at: 1700000000 }] },
        post: async () => ({ success: true })
      }
    }
  };
  new Function('window', autoPanelSrc)(autoWin);
  const autoContainer = {
    innerHTML: '',
    querySelector: () => null,
    querySelectorAll: () => []
  };
  autoWin.AtelierAutomationsPanel.render(autoContainer, { toast: { success: () => {}, error: () => {} } });
  await new Promise(r => setTimeout(r, 20));

  assert("Phase H (Lot 2): Workflow Studio UI (automations-panel.js, manifest/settings.js, zéro fetch(), zéro fallback i18n & parité FR/EN/JA)",
    fs.existsSync(autoPanelPath) &&
    Array.isArray(settingsManH2.scripts) && settingsManH2.scripts.includes('automations-panel.js') &&
    settingsJsH2.includes("id: 'automations'") &&
    settingsJsH2.includes('AtelierAutomationsPanel') &&
    typeof (autoWin.AtelierAutomationsPanel && autoWin.AtelierAutomationsPanel.render) === 'function' &&
    autoContainer.innerHTML.includes('Test Rule') &&
    autoContainer.innerHTML.includes('Workflow Studio') &&
    !/\bfetch\s*\(/.test(autoPanelSrc) &&
    !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(autoPanelSrc) &&
    JSON.stringify(Object.keys(setFrH2).sort()) === JSON.stringify(Object.keys(setEnH2).sort()) &&
    JSON.stringify(Object.keys(setFrH2).sort()) === JSON.stringify(Object.keys(setJaH2).sort()) &&
    Boolean(setFrH2['settings.tab_automations'] && setEnH2['settings.tab_automations'] && setJaH2['settings.tab_automations'])
  );

  // =========================================================================
  // Phase H — Lot 3 : Time Machine (CAS SHA-256, Jalons & Diff Visuel) UI
  // =========================================================================
  const expTmPath = path.join(appsDir, 'explorer', 'scripts', 'explorer-timemachine.js');
  const expTmSrc = fs.existsSync(expTmPath) ? fs.readFileSync(expTmPath, 'utf8') : '';
  const expInspH3Src = fs.readFileSync(path.join(appsDir, 'explorer', 'scripts', 'explorer-inspector.js'), 'utf8');
  const expCssH3Src = fs.readFileSync(path.join(appsDir, 'explorer', 'explorer.css'), 'utf8');
  const expManH3 = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'manifest.json'), 'utf8'));
  const expFrH3 = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'fr.json'), 'utf8'));
  const expEnH3 = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'en.json'), 'utf8'));
  const expJaH3 = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'ja.json'), 'utf8'));

  const tmWin = {};
  if (expTmSrc) {
    new Function('window', 'document', expTmSrc)(tmWin, {});
  }
  const diffRes = (tmWin.ExplorerTimeMachine && typeof tmWin.ExplorerTimeMachine.computeLineDiff === 'function')
    ? tmWin.ExplorerTimeMachine.computeLineDiff("line1\nold_line\nline3\nline4", "line1\nnew_a\nnew_b\nline3\nline4")
    : null;
  const diffOpsOk = Boolean(
    diffRes &&
    diffRes.stats &&
    diffRes.stats.added === 2 &&
    diffRes.stats.removed === 1 &&
    diffRes.stats.unchanged === 3 &&
    diffRes.ops.some(o => o.type === 'del' && o.text === 'old_line') &&
    diffRes.ops.some(o => o.type === 'add' && o.text === 'new_a') &&
    diffRes.ops.some(o => o.type === 'add' && o.text === 'new_b')
  );
  const h3TmKeys = [
    'explorer.tm_snapshots_title', 'explorer.tm_snap_create_btn', 'explorer.tm_diff_btn',
    'explorer.tm_diff_before', 'explorer.tm_diff_changes_only', 'explorer.tm_snap_label_prompt'
  ];
  const h3LocaleParity = (
    JSON.stringify(Object.keys(expFrH3).sort()) === JSON.stringify(Object.keys(expEnH3).sort()) &&
    JSON.stringify(Object.keys(expFrH3).sort()) === JSON.stringify(Object.keys(expJaH3).sort()) &&
    h3TmKeys.every(k => Boolean(expFrH3[k] && expEnH3[k] && expJaH3[k]))
  );

  assert("Phase H (Lot 3): Time Machine Explorateur (diff ligne-à-ligne JS pur, slider Avant/Après, jalons, zéro fetch/fallback & parité FR/EN/JA)",
    fs.existsSync(expTmPath) &&
    Array.isArray(expManH3.scripts) && expManH3.scripts.includes('scripts/explorer-timemachine.js') &&
    diffOpsOk &&
    !/\bfetch\s*\(/.test(expTmSrc) &&
    !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(expTmSrc) &&
    expTmSrc.includes('get_version_diff') &&
    expTmSrc.includes('create_snapshot') &&
    expTmSrc.includes('tm-img-stage') &&
    expInspH3Src.includes('list_snapshots') &&
    expInspH3Src.includes('restore_snapshot') &&
    expInspH3Src.includes('delete_snapshot') &&
    expInspH3Src.includes('ExplorerTimeMachine') &&
    expCssH3Src.includes('.tm-diff-table') &&
    expCssH3Src.includes('.tm-img-stage') &&
    h3LocaleParity
  );

  // Regression: Multi-selection right-click "Mettre à la corbeille" on file/folder delegates to deleteSelection()
  const multiCtxButtons = [];
  const multiCtxWin = {
    IS_ADMIN: true,
    ATELIER_CURRENT_USER: { username: 'admin' },
    document: {
      addEventListener() {}, removeEventListener() {}, querySelectorAll() { return []; },
      body: { appendChild() {} },
      createElement(tag) {
        const el = {
          tagName: tag.toUpperCase(), style: {}, innerHTML: '', textContent: '', className: '',
          classList: { add() {} }, addEventListener() {}, remove() {},
          appendChild(child) { if (child && child.tagName === 'BUTTON') multiCtxButtons.push(child); return child; },
          getBoundingClientRect() { return { width: 200, height: 220 }; }
        };
        return el;
      }
    },
    innerWidth: 1280, innerHeight: 800
  };
  new Function('window', 'document', expCtxSrc)(multiCtxWin, multiCtxWin.document);
  let multiDeleteCalled = 0;
  let singleDeleteCalled = 0;
  const multiCtxInst = {
    state: {
      isAdmin: true,
      userRights: { can_delete: true, can_move: true },
      favorites: [],
      selectedPaths: new Set(['docs/a.txt', 'docs/b.txt', 'docs/sub'])
    },
    t: k => k,
    escapeHtml: s => String(s || ''),
    deleteSelection() { multiDeleteCalled++; },
    openDeleteConfirmModal() { singleDeleteCalled++; }
  };
  const multiCtxMgr = new multiCtxWin.ExplorerContextMenuManager(multiCtxInst);
  multiCtxMgr.showFileContextMenu({ path: 'docs/a.txt', name: 'a.txt' }, 0, 100, 100);
  const fileDelBtn = multiCtxButtons.find(b => b.innerHTML.includes('explorer.ctx_delete (3)'));
  if (fileDelBtn && typeof fileDelBtn.onclick === 'function') fileDelBtn.onclick({ stopPropagation() {} });
  multiCtxButtons.length = 0;
  multiCtxMgr.showFolderContextMenu({ path: 'docs/sub', name: 'sub' }, 100, 100);
  const folderDelBtn = multiCtxButtons.find(b => b.innerHTML.includes('explorer.ctx_delete (3)'));
  if (folderDelBtn && typeof folderDelBtn.onclick === 'function') folderDelBtn.onclick({ stopPropagation() {} });
  assert("Explorer (Fix): Clic droit « Mettre à la corbeille » sur sélection multiple (fichiers & dossiers) supprime toute la sélection",
    Boolean(fileDelBtn && folderDelBtn) && multiDeleteCalled === 2 && singleDeleteCalled === 0
  );

  // =========================================================================
  // Phase H — Lot 4 : Palette Ctrl+Shift+P, Modèles .templates/, Soft-Lock & Focus/Pomodoro
  // =========================================================================
  const cpPath = path.join(rootDir, 'system', 'userland', 'services', 'CommandPaletteService.js');
  const focusPath = path.join(rootDir, 'system', 'userland', 'services', 'FocusPomodoroService.js');
  const presPath = path.join(rootDir, 'system', 'userland', 'services', 'FilePresenceService.js');
  const cpSrc = fs.existsSync(cpPath) ? fs.readFileSync(cpPath, 'utf8') : '';
  const focusSrc = fs.existsSync(focusPath) ? fs.readFileSync(focusPath, 'utf8') : '';
  const presSrc = fs.existsSync(presPath) ? fs.readFileSync(presPath, 'utf8') : '';
  const indexPhpH4 = fs.readFileSync(path.join(rootDir, 'index.php'), 'utf8');
  const docViewerH4 = fs.readFileSync(path.join(appsDir, 'doc-viewer', 'viewer.js'), 'utf8');
  const webAppHostH4 = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebAppHost.js'), 'utf8');
  const expOpsH4 = fs.readFileSync(path.join(appsDir, 'explorer', 'scripts', 'explorer-operations.js'), 'utf8');
  const expTplH4 = fs.readFileSync(path.join(appsDir, 'explorer', 'template.php'), 'utf8');
  const tbTplH4 = fs.readFileSync(path.join(appsDir, 'taskbar', 'template.php'), 'utf8');

  const h4Win = {
    addEventListener() {},
    I18nEngine: { t: (k) => k },
    // Match real browser shape: window.ThemeEngine & window.sys.theme are INSTANCES (not constructors!)
    ThemeEngine: {
      themes: [{ id: 'dark-glass', name: 'Dark Glass' }, { id: 'light-minimal', name: 'Light Minimal' }],
      getThemes() { return this.themes; }
    },
    sys: {
      appManager: {
        getAllApps: () => [{ id: 'explorer', name: 'Explorateur', icon: '🗂️' }, { id: 'settings', name: 'Paramètres', icon: '⚙️' }],
        getAppTitle: (id) => id === 'explorer' ? 'Explorateur' : 'Paramètres'
      },
      shortcuts: { register() {} }
    }
  };
  h4Win.sys.theme = h4Win.ThemeEngine;
  const h4Doc = { readyState: 'complete', getElementById: () => null, addEventListener() {} };
  new Function('window', 'document', cpSrc)(h4Win, h4Doc);
  new Function('window', 'document', focusSrc)(h4Win, h4Doc);
  new Function('window', 'document', presSrc)(h4Win, h4Doc);

  const cpFilteredTheme = h4Win.sys.commandPalette.filterCommands('light');
  const cpFilteredApp = h4Win.sys.commandPalette.filterCommands('explorateur');
  const cpFilteredAccent = h4Win.sys.commandPalette.filterCommands('modele');
  const focusSvc = h4Win.sys.focus;
  const focusInitFmt = focusSvc.formatTime(focusSvc.remainingSeconds);
  focusSvc.setMode('short');
  const focusShortSec = focusSvc.remainingSeconds;
  focusSvc.setMode('long');
  const focusLongSec = focusSvc.remainingSeconds;
  focusSvc.setSound('rain');
  const focusSoundRain = focusSvc.soundMode;
  focusSvc.stopSound();
  const focusSoundOff = focusSvc.soundMode;

  const h4CoreFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'fr.json'), 'utf8')).translations;
  const h4CoreEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'en.json'), 'utf8')).translations;
  const h4CoreJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales', 'ja.json'), 'utf8')).translations;
  const h4ExpFr = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'fr.json'), 'utf8'));
  const h4ExpEn = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'en.json'), 'utf8'));
  const h4ExpJa = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'ja.json'), 'utf8'));
  const h4LocalesParity = (
    JSON.stringify(Object.keys(h4CoreFr).sort()) === JSON.stringify(Object.keys(h4CoreEn).sort()) &&
    JSON.stringify(Object.keys(h4CoreFr).sort()) === JSON.stringify(Object.keys(h4CoreJa).sort()) &&
    JSON.stringify(Object.keys(h4ExpFr).sort()) === JSON.stringify(Object.keys(h4ExpEn).sort()) &&
    JSON.stringify(Object.keys(h4ExpFr).sort()) === JSON.stringify(Object.keys(h4ExpJa).sort()) &&
    Boolean(h4CoreFr['palette.title'] && h4CoreEn['palette.title'] && h4CoreJa['palette.title']) &&
    Boolean(h4CoreFr['focus.sound_rain'] && h4CoreEn['focus.sound_rain'] && h4CoreJa['focus.sound_rain']) &&
    Boolean(h4CoreFr['presence.conflict_title'] && h4CoreEn['presence.conflict_title'] && h4CoreJa['presence.conflict_title']) &&
    Boolean(h4ExpFr['explorer.nav_new_from_template'] && h4ExpEn['explorer.nav_new_from_template'] && h4ExpJa['explorer.nav_new_from_template'])
  );

  assert("Phase H (Lot 4): Palette Ctrl+Shift+P, Focus/Pomodoro Web Audio, Modèles .templates/, Soft-Lock présence, zéro fetch/fallback & parité FR/EN/JA",
    fs.existsSync(cpPath) && fs.existsSync(focusPath) && fs.existsSync(presPath) &&
    indexPhpH4.includes('CommandPaletteService.js') &&
    indexPhpH4.includes('FocusPomodoroService.js') &&
    indexPhpH4.includes('FilePresenceService.js') &&
    tbTplH4.includes('taskbarFocusBtn') &&
    tbTplH4.includes('taskbarFocusPopover') &&
    expTplH4.includes('explorer-new-template-item') &&
    expOpsH4.includes('openTemplatePickerModal') &&
    expOpsH4.includes('create_from_template') &&
    docViewerH4.includes('window.sys.presence') &&
    webAppHostH4.includes('window.sys.presence') &&
    cpFilteredTheme.some(c => c.id === 'theme:light-minimal') &&
    cpFilteredApp.some(c => c.id === 'app:explorer') &&
    cpFilteredAccent.some(c => c.id === 'act:new-template') &&
    expCtxSrc.includes('openTemplatePickerModal') &&
    explorerJs.includes('newFromTemplateBtn') &&
    focusInitFmt === '25:00' &&
    focusShortSec === 300 &&
    focusLongSec === 900 &&
    focusSoundRain === 'rain' &&
    focusSoundOff === 'off' &&
    !/\bfetch\s*\(/.test(cpSrc) &&
    !/\bfetch\s*\(/.test(focusSrc) &&
    !/\bfetch\s*\(/.test(presSrc) &&
    !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(cpSrc) &&
    !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(focusSrc) &&
    !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(presSrc) &&
    h4LocalesParity
  );

  // ---------------------------------------------------------------------------
  // Phase H (Lot 5): Compagnon v2 — Dynamic Capabilities Manifest, Phase H Tools,
  // Direct VFS Vision, Active Human-Validated Memory & Clickable Action Chips
  // ---------------------------------------------------------------------------
  const h5RegSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js'), 'utf8');
  const h5CopSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AiCopilotService.js'), 'utf8');
  const h5AutoPanelSrc = fs.readFileSync(path.join(appsDir, 'settings', 'automations-panel.js'), 'utf8');

  const h5ApiCalls = [];
  const h5Win = {
    ATELIER_CURRENT_USER: { id: 1, username: 'alice' },
    addEventListener() {},
    dispatchEvent() {},
    I18nEngine: { t: (k) => k },
    sys: {
      appManager: {
        getAllApps: () => [
          { id: 'explorer', name: 'Explorateur', category: 'system' },
          { id: 'wordcraft', name: 'WordCraft', category: 'creative', type: 'webapp' },
          { id: 'photocraft', name: 'PhotoCraft', category: 'creative', type: 'webapp' }
        ],
        getAppTitle: (id) => id
      },
      commandPalette: {},
      presence: {},
      focus: {},
      storage: {
        getAppData: () => null,
        setAppData: () => {}
      },
      api: {
        get: async (action, payload) => {
          h5ApiCalls.push({ method: 'GET', action, payload });
          if (action === 'list_document_templates') {
            return { success: true, templates: [{ id: 'builtin:meeting_notes', name: 'Meeting', source: 'builtin' }] };
          }
          if (action === 'automation_list_rules') {
            return { success: true, rules: [{ id: 7, name: 'Watch CSV', trigger_type: 'on_file_saved', action_type: 'auto_tag', enabled: true }] };
          }
          if (action === 'automation_list_runs') {
            return { success: true, runs: [] };
          }
          return { success: true };
        },
        post: async (action, payload) => {
          h5ApiCalls.push({ method: 'POST', action, payload });
          if (action === 'ai_chat') {
            return {
              success: true,
              message: { content: '```json\n["Préfère les en-têtes GridCraft en bleu foncé", "Travaille principalement dans /boulot"]\n```' }
            };
          }
          return { success: true };
        }
      }
    }
  };
  const h5Doc = { readyState: 'loading', getElementById: () => null, addEventListener() {} };
  new Function('window', 'document', h5RegSrc)(h5Win, h5Doc);
  new Function('window', 'document', h5CopSrc)(h5Win, h5Doc);

  const h5Reg = h5Win.sys.agentTools;
  const h5Cop = h5Win.sys.copilot;

  // 1. Dynamic capabilities manifest (anti-blindness)
  const h5Caps = h5Reg.collectCapabilities({ autonomyLevel: 'assisted', disabledApps: [], allowVision: true });
  const h5ManifestStr = h5Reg.formatCapabilitiesPrompt({ autonomyLevel: 'assisted', disabledApps: [], allowVision: true });
  const h5ToolsVisionOn = h5Reg.getAvailableTools('assisted', [], { allowVision: true });
  const h5ToolsVisionOff = h5Reg.getAvailableTools('assisted', [], { allowVision: false });

  const h5RequiredTools = [
    'vfs_view_image', 'tm_list_versions', 'tm_create_snapshot',
    'vfs_list_templates', 'vfs_create_from_template',
    'automation_list', 'automation_create', 'js_sandbox_eval'
  ];
  const h5AllToolsPresent = h5RequiredTools.every(n => h5ToolsVisionOn.some(t => t.name === n));
  const h5VisionGated = !h5ToolsVisionOff.some(t => t.name === 'vfs_view_image');
  const h5HitlConfirmOk = (
    h5Reg.requiresConfirmation(h5Reg.findTool('automation_create', 'assisted', []), 'assisted', null, {}) === true &&
    h5Reg.requiresConfirmation(h5Reg.findTool('tm_create_snapshot', 'assisted', []), 'assisted', null, {}) === true &&
    h5Reg.requiresConfirmation(h5Reg.findTool('vfs_create_from_template', 'assisted', []), 'assisted', null, {}) === true
  );
  const h5SvgBlocked = await h5Reg.executeTool('vfs_view_image', { path: 'users/alice/evil.svg' }, { autonomyLevel: 'assisted', allowVision: true });
  const h5TplRes = await h5Reg.executeTool('vfs_list_templates', {}, { autonomyLevel: 'read_only' });
  const h5AutoRes = await h5Reg.executeTool('automation_list', {}, { autonomyLevel: 'read_only' });

  // 2. System prompt injects dynamic capabilities manifest
  const h5SysPrompt = h5Cop._buildSystemPrompt({ active_window: null, open_windows: [] });

  // 3. Human-validated Active Long-Term Memory synthesis (NEVER writes silently to memoryNotes!)
  h5Cop.canUse = true;
  h5Cop.selectedModelKey = 'prof_1::gemini-2.5-flash';
  h5Cop.messages = [
    { role: 'user', content: 'Je travaille surtout dans /boulot et j aime les tableaux bleu foncé.' },
    { role: 'assistant', content: 'Bien noté ! Je peux structurer tes tableaux GridCraft ainsi.' }
  ];
  const h5SynthRes = await h5Cop.synthesizePreferencesFromChat();
  const h5ZeroSilentWrites = h5Cop.memoryNotes.length === 0 && h5Cop.memorySuggestions.length === 2;
  const h5FirstSugId = h5Cop.memorySuggestions[0] && h5Cop.memorySuggestions[0].id;
  const h5SecondSugId = h5Cop.memorySuggestions[1] && h5Cop.memorySuggestions[1].id;
  h5Cop.acceptMemorySuggestion(h5FirstSugId);
  h5Cop.dismissMemorySuggestion(h5SecondSugId);
  const h5HumanValidatedOk = h5Cop.memoryNotes.length === 1 && h5Cop.memorySuggestions.length === 0;

  // 4. Enriched clickable quick-action chips + XSS escaping
  const h5MdHtml = h5Win.AiCopilotService.renderSafeMarkdown(
    'Choisis une piste : [action:Créer un jalon|Crée un snapshot de /boulot] ou `<script>alert(1)</script>` [action:<img src=x>|run]',
    { allowQuickActions: true }
  );
  const h5QuickActionOk = (
    h5MdHtml.includes('class="copilot-quick-action-btn"') &&
    h5MdHtml.includes('data-quick-prompt="Crée un snapshot de /boulot"') &&
    !h5MdHtml.includes('<script>') &&
    !h5MdHtml.includes('<img')
  );

  // 5. Locales strict FR/EN/JA parity (core + settings) + zero raw fetch() + zero hardcoded t() fallback
  const h5SetFr = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'fr.json'), 'utf8'));
  const h5SetEn = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'en.json'), 'utf8'));
  const h5SetJa = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'ja.json'), 'utf8'));
  const h5LocalesOk = (
    JSON.stringify(Object.keys(h4CoreFr).sort()) === JSON.stringify(Object.keys(h4CoreEn).sort()) &&
    JSON.stringify(Object.keys(h4CoreFr).sort()) === JSON.stringify(Object.keys(h4CoreJa).sort()) &&
    JSON.stringify(Object.keys(h5SetFr).sort()) === JSON.stringify(Object.keys(h5SetEn).sort()) &&
    JSON.stringify(Object.keys(h5SetFr).sort()) === JSON.stringify(Object.keys(h5SetJa).sort()) &&
    Boolean(h4CoreFr['copilot.mem_synth_btn'] && h4CoreEn['copilot.mem_synth_btn'] && h4CoreJa['copilot.mem_synth_btn']) &&
    Boolean(h5SetFr['auto.trig_on_file_saved'] && h5SetEn['auto.trig_on_file_saved'] && h5SetJa['auto.trig_on_file_saved'])
  );

  const h5Checks = {
    vision_enabled: h5Caps.vision_enabled === true,
    craft_wordcraft: h5Caps.subsystems.craft_dynamic_apps.includes('wordcraft'),
    craft_photocraft: h5Caps.subsystems.craft_dynamic_apps.includes('photocraft'),
    manifest_hdr: h5ManifestStr.includes('PLATFORM CAPABILITIES MANIFEST'),
    manifest_vision: h5ManifestStr.includes('vfs_view_image'),
    manifest_saved: h5ManifestStr.includes('on_file_saved'),
    sys_prompt_manifest: h5SysPrompt.includes('PLATFORM CAPABILITIES MANIFEST'),
    all_tools: h5AllToolsPresent,
    vision_gated: h5VisionGated,
    hitl_confirm: h5HitlConfirmOk,
    svg_blocked: Boolean(h5SvgBlocked && h5SvgBlocked.success === false),
    tpl_res: Boolean(h5TplRes && h5TplRes.success && Array.isArray(h5TplRes.templates) && h5TplRes.templates.length === 1),
    auto_res: Boolean(h5AutoRes && h5AutoRes.success && Array.isArray(h5AutoRes.rules) && h5AutoRes.rules.length === 1),
    synth_res: Boolean(h5SynthRes && h5SynthRes.success),
    zero_silent_writes: h5ZeroSilentWrites,
    human_validated: h5HumanValidatedOk,
    quick_action: h5QuickActionOk,
    auto_panel_saved: h5AutoPanelSrc.includes('on_file_saved'),
    no_fetch_reg: !/\bfetch\s*\(/.test(h5RegSrc),
    no_fetch_cop: !/\bfetch\s*\(/.test(h5CopSrc),
    no_fetch_auto: !/\bfetch\s*\(/.test(h5AutoPanelSrc),
    no_fb_reg: !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(h5RegSrc),
    no_fb_cop: !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(h5CopSrc),
    no_fb_auto: !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(h5AutoPanelSrc),
    locales_ok: h5LocalesOk
  };
  const h5FailedKeys = Object.entries(h5Checks).filter(([, v]) => !v).map(([k]) => k);

  assert("Phase H (Lot 5): Compagnon v2 (Manifeste dynamique capacités, 8 outils Phase H, Vision VFS gated, Mémoire active validée, Quick-Actions XSS-safe, zéro fetch & parité FR/EN/JA)",
    h5FailedKeys.length === 0,
    h5FailedKeys.length > 0 ? 'failed=' + h5FailedKeys.join(',') : ''
  );

  // External Apps Multi-Format Archives UI & Locales check
  const extUsersPanelSrc = fs.readFileSync(path.join(appsDir, 'settings', 'users-panel.js'), 'utf8');
  assert("ExternalAppManager UI: Formats multi-archives dynamiques (archive_formats, accept dynamique, badges), zéro fetch/fallback & parité FR/EN/JA",
    extUsersPanelSrc.includes('listRes.archive_formats') &&
    extUsersPanelSrc.includes('accept="${esc(acceptArchiveAttr)}"') &&
    extUsersPanelSrc.includes('ext_apps.supported_formats_label') &&
    !/\bfetch\s*\(/.test(extUsersPanelSrc) &&
    Boolean(h5SetFr['ext_apps.supported_formats_label'] && h5SetEn['ext_apps.supported_formats_label'] && h5SetJa['ext_apps.supported_formats_label']) &&
    JSON.stringify(Object.keys(h5SetFr).sort()) === JSON.stringify(Object.keys(h5SetEn).sort()) &&
    JSON.stringify(Object.keys(h5SetFr).sort()) === JSON.stringify(Object.keys(h5SetJa).sort())
  );

  // Compagnon Persistence Fix (Real WebOSServices StorageService + Page Refresh + Multi-Device Sync)
  const webOsSvcSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'WebOSServices.js'), 'utf8');
  const makeLocalStorage = () => {
    const store = new Map();
    return {
      getItem: (k) => (store.has(k) ? store.get(k) : null),
      setItem: (k, v) => { store.set(String(k), String(v)); },
      removeItem: (k) => { store.delete(k); },
      get length() { return store.size; },
      key: (i) => Array.from(store.keys())[i] || null
    };
  };
  let remoteServerHistory = null;
  const makeBrowserEnv = (ls) => {
    const win = {
      ATELIER_CURRENT_USER: { id: 42, username: 'alice' },
      localStorage: ls,
      addEventListener() {},
      dispatchEvent() {},
      I18nEngine: { t: (k) => k },
      sys: {
        api: {
          get: async (action) => {
            if (action === 'ai_get_history') {
              return remoteServerHistory
                ? Object.assign({ success: true }, remoteServerHistory)
                : { success: true, conversations: [], memory_notes: [], active_conversation_id: null, remember_history: true, pinned: true, updated_at: 0 };
            }
            return { success: true };
          },
          post: async (action, payload) => {
            if (action === 'ai_save_history' && payload && payload.history) {
              remoteServerHistory = JSON.parse(JSON.stringify(payload.history));
              remoteServerHistory.updated_at = Number(remoteServerHistory.updated_at || Date.now()) + 5;
              return { success: true, updated_at: remoteServerHistory.updated_at };
            }
            return { success: true };
          }
        }
      }
    };
    const doc = { readyState: 'loading', getElementById: () => null, addEventListener() {} };
    new Function('window', 'document', 'localStorage', webOsSvcSrc)(win, doc, ls);
    new Function('window', 'document', 'localStorage', h5CopSrc)(win, doc, ls);
    return win;
  };

  // Device 1: write conversation + memory note via REAL WebOSServices.StorageService
  const lsDevice1 = makeLocalStorage();
  const dev1Win = makeBrowserEnv(lsDevice1);
  const dev1Cop = dev1Win.sys.copilot;
  dev1Cop.canUse = true;
  dev1Cop.messages = [
    { role: 'user', content: 'Rappelle-toi de mon dossier /boulot' },
    { role: 'assistant', content: 'Noté, je garde /boulot en mémoire.' }
  ];
  dev1Cop.addMemoryNote('Travaille dans /boulot');
  // Flush sync promise microtask
  await new Promise(r => setTimeout(r, 20));

  // Device 1 after F5 refresh (same localStorage, brand-new Copilot instance)
  const dev1RefreshWin = makeBrowserEnv(lsDevice1);
  dev1RefreshWin.sys.copilot.loadSavedHistory();
  const refreshRestoredOk = (
    dev1RefreshWin.sys.copilot.conversations.length === 1 &&
    dev1RefreshWin.sys.copilot.messages.length === 2 &&
    dev1RefreshWin.sys.copilot.memoryNotes.length === 1 &&
    dev1RefreshWin.sys.copilot.memoryNotes[0].text === 'Travaille dans /boulot'
  );

  // Device 2 (empty localStorage, different PC/browser -> hydrates from ai_get_history!)
  const lsDevice2 = makeLocalStorage();
  const dev2Win = makeBrowserEnv(lsDevice2);
  dev2Win.sys.copilot.canUse = true;
  dev2Win.sys.copilot.loadSavedHistory();
  const dev2EmptyBefore = dev2Win.sys.copilot.conversations.length === 0 && dev2Win.sys.copilot.memoryNotes.length === 0;
  await dev2Win.sys.copilot.loadRemoteHistory();
  const dev2SyncedOk = (
    dev2Win.sys.copilot.conversations.length === 1 &&
    dev2Win.sys.copilot.messages.length === 2 &&
    dev2Win.sys.copilot.memoryNotes.length === 1 &&
    dev2Win.sys.copilot.memoryNotes[0].text === 'Travaille dans /boulot'
  );

  const mpChecks = {
    has_getAppData: typeof dev1Win.sys.storage.getAppData === 'function',
    has_setAppData: typeof dev1Win.sys.storage.setAppData === 'function',
    refresh_restored: refreshRestoredOk,
    dev2_empty_before: dev2EmptyBefore,
    dev2_synced: dev2SyncedOk,
    no_fetch_copilot: !/\bfetch\s*\(/.test(h5CopSrc)
  };
  const mpFailed = Object.entries(mpChecks).filter(([, v]) => !v).map(([k]) => k);
  assert("Compagnon Persistance & Multi-Postes: StorageService getAppData/setAppData réel, survie au refresh F5 & synchronisation inter-postes (ai_get_history/ai_save_history)",
    mpFailed.length === 0,
    mpFailed.length > 0 ? 'failed=' + mpFailed.join(',') : ''
  );

  // Phase I (Lot 0.A): Checkers reliability fixes + Harmonization of 6 native Compagnon-First apps
  const lot0AChkEngSrc = fs.readFileSync(path.join(appsDir, 'games', 'checkers', 'engine.js'), 'utf8');
  const lot0AChkAppSrc = fs.readFileSync(path.join(appsDir, 'games', 'checkers', 'app.js'), 'utf8');
  const lot0AChkFr = JSON.parse(fs.readFileSync(path.join(appsDir, 'games', 'checkers', 'locales', 'fr.json'), 'utf8'));
  const lot0AChkEn = JSON.parse(fs.readFileSync(path.join(appsDir, 'games', 'checkers', 'locales', 'en.json'), 'utf8'));
  const lot0AChkJa = JSON.parse(fs.readFileSync(path.join(appsDir, 'games', 'checkers', 'locales', 'ja.json'), 'utf8'));

  const chkSandboxWin = { addEventListener() {} };
  new Function('window', lot0AChkEngSrc)(chkSandboxWin);
  const chkEng = new chkSandboxWin.CheckersEngine('10x10');
  const firstLegal = chkEng.getLegalMoves()[0];
  // Verify tolerant move ID parsing ("m1:31-26", "m1 (31-26)", "31-26(K)") + strict rejection of illegal move
  const resColon = chkEng.resolveMove(`${firstLegal.id}:${firstLegal.notation}`);
  const resParen = chkEng.resolveMove(`${firstLegal.id} (${firstLegal.notation})`);
  const resBad = chkEng.resolveMove('1-50');

  // Verify GraphingCalc analyze_function roots & intersections
  const calcAnalyzeRoots = await l4Reg.executeTool('app_graphing_calc_analyze_function', {
    expr: 'x^2 - 4',
    compare_expr: 'x - 2',
    x_min: -5,
    x_max: 5
  }, { autonomyLevel: 'read_only', disabledApps: [] });
  const rootsFoundOk = Boolean(
    calcAnalyzeRoots && calcAnalyzeRoots.success &&
    Array.isArray(calcAnalyzeRoots.roots) &&
    calcAnalyzeRoots.roots.some(r => Math.abs(r + 2) < 0.01) &&
    calcAnalyzeRoots.roots.some(r => Math.abs(r - 2) < 0.01) &&
    Array.isArray(calcAnalyzeRoots.intersections) &&
    calcAnalyzeRoots.intersections.some(p => Math.abs(p.x - 2) < 0.01) &&
    calcAnalyzeRoots.y_intercept === -4
  );

  // Verify Hanoi legal_moves + rejected flag on illegal move
  fakeHanoiInst.pegs = [[3, 2, 1], [], []];
  fakeHanoiInst.isWon = false;
  const hanoiCtx0A = l4Reg.collectContext([]).app_contexts.hanoi;
  const hanoiMoveById = await l4Reg.executeTool('app_hanoi_move_disk', { move: 'm1' }, { autonomyLevel: 'assisted', disabledApps: [] });
  const hanoiBadRejected = await l4Reg.executeTool('app_hanoi_move_disk', { from: 'A', to: 'B' }, { autonomyLevel: 'assisted', disabledApps: [] });

  // Verify 8-Queens ASCII board + rejected flag on invalid square
  const queensCtx0A = l4Reg.collectContext([]).app_contexts['8queens'];
  const queensBadSq = await l4Reg.executeTool('app_8queens_toggle_queen', { square: 'Z99' }, { autonomyLevel: 'assisted', disabledApps: [] });

  // Verify Maps list_markers, focus_marker, measure_route (Paris -> Lyon ~392 km)
  const maps0ASrc = fs.readFileSync(path.join(appsDir, 'maps', 'maps.js'), 'utf8');
  const doc0ASrc = fs.readFileSync(path.join(appsDir, 'doc-viewer', 'viewer.js'), 'utf8');
  const exp0ASrc = fs.readFileSync(path.join(appsDir, 'explorer', 'explorer.js'), 'utf8');
  const mapsTestWin = { addEventListener() {}, sys: { appManager: { registerInstance() {} } } };
  new Function('window', maps0ASrc)(mapsTestWin);
  let movedCoords = null;
  mapsTestWin.MapsApp.activeInstance = {
    currentPath: 'vacances',
    currentLayer: 'streets',
    currentFiles: [
      { name: 'paris.jpg', path: 'vacances/paris.jpg', gps: { lat: 48.8566, lng: 2.3522 } },
      { name: 'lyon.jpg', path: 'vacances/lyon.jpg', gps: { lat: 45.7640, lng: 4.8357 } }
    ],
    whereIam: () => ({ lat: 48.8566, lng: 2.3522, zoom: 12 }),
    moveTo: (p) => { movedCoords = p; }
  };
  const mapsMarkersRes = mapsTestWin.MapsApp.executeAgentTool('list_markers', { query: 'lyon' });
  const mapsFocusRes = mapsTestWin.MapsApp.executeAgentTool('focus_marker', { marker: 'p2', zoom: 14 });
  const mapsRouteRes = mapsTestWin.MapsApp.executeAgentTool('measure_route', { markers: ['p1', 'p2'] });
  const mapsBadRes = mapsTestWin.MapsApp.executeAgentTool('focus_marker', { marker: 'p99' });

  const lot0AChecks = {
    chk_colon: Boolean(resColon && resColon.move && resColon.move.id === firstLegal.id),
    chk_paren: Boolean(resParen && resParen.move && resParen.move.id === firstLegal.id),
    chk_bad_null: Boolean(resBad && resBad.move === null),
    chk_nudge_and_gameover: lot0AChkAppSrc.includes('notifyCompanionGameOver') && lot0AChkAppSrc.includes('CORRECTION REQUIRED') && lot0AChkAppSrc.includes('outcome_for_companion'),
    chk_locales_parity: JSON.stringify(Object.keys(lot0AChkFr).sort()) === JSON.stringify(Object.keys(lot0AChkEn).sort()) &&
      JSON.stringify(Object.keys(lot0AChkFr).sort()) === JSON.stringify(Object.keys(lot0AChkJa).sort()) &&
      Boolean(lot0AChkFr['games.checkers.companion_rejected_move'] && lot0AChkEn['games.checkers.companion_gameover_lost'] && lot0AChkJa['games.checkers.companion_did_not_play']),
    copilot_strict_rule: h5CopSrc.includes('STRICT TOOL EXECUTION RULE'),
    doc_tools: doc0ASrc.includes("name: 'get_content'") && doc0ASrc.includes("name: 'edit_text'") && doc0ASrc.includes("name: 'save_document'") && doc0ASrc.includes('showCompanionBanner'),
    calc_analyze: rootsFoundOk,
    hanoi_0a: Boolean(hanoiCtx0A && Array.isArray(hanoiCtx0A.legal_moves) && hanoiCtx0A.legal_moves.length > 0 && hanoiMoveById.success && hanoiBadRejected.rejected === true),
    queens_0a: Boolean(queensCtx0A && typeof queensCtx0A.ascii_board === 'string' && queensBadSq.rejected === true),
    maps_0a: Boolean(
      mapsMarkersRes.success && mapsMarkersRes.total === 1 &&
      mapsFocusRes.success && movedCoords && Math.abs(movedCoords.lat - 45.7640) < 0.001 &&
      mapsRouteRes.success && mapsRouteRes.total_km > 380 && mapsRouteRes.total_km < 405 &&
      mapsBadRes.rejected === true
    ),
    explorer_0a: exp0ASrc.includes('_resolveAgentInstance') && exp0ASrc.includes('_showCompanionBanner'),
    zero_fetch: !/\bfetch\s*\(/.test(lot0AChkAppSrc) && !/\bfetch\s*\(/.test(maps0ASrc) && !/\bfetch\s*\(/.test(doc0ASrc)
  };
  const lot0AFailed = Object.entries(lot0AChecks).filter(([, v]) => !v).map(([k]) => k);
  assert("Phase I (Lot 0.A): Fiabilisation Checkers (IDs tolérants, relance auto, refus clair, fin de partie) & harmonisation Compagnon-First (DocViewer/Maps/Calc/Hanoi/8Queens/Explorer)",
    lot0AFailed.length === 0,
    lot0AFailed.length > 0 ? 'failed=' + lot0AFailed.join(',') : ''
  );

  // =========================================================================
  // Phase I (Lot 0.B): Médias & Archives Compagnon-First + Vision Gating
  // =========================================================================
  const imgViewer0BSrc = fs.readFileSync(path.join(appsDir, 'image-viewer', 'viewer.js'), 'utf8');
  const audio0BSrc = fs.readFileSync(path.join(appsDir, 'audio-player', 'player.js'), 'utf8');
  const video0BSrc = fs.readFileSync(path.join(appsDir, 'video-player', 'player.js'), 'utf8');
  const archive0BSrc = fs.readFileSync(path.join(appsDir, 'archive-manager', 'manager.js'), 'utf8');
  const reg0BSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js'), 'utf8');

  const apiCalls0B = [];
  const fakeCanvas0B = {
    width: 0,
    height: 0,
    getContext: () => ({ drawImage() {} }),
    toDataURL: (mime) => `data:${mime || 'image/jpeg'};base64,AAAA`
  };
  const docElMap0B = new Map();
  const makeFakeEl0B = (id) => {
    const el = {
      id,
      value: '',
      textContent: '',
      innerHTML: '',
      style: {},
      classList: { contains: () => false, add() {}, remove() {} },
      querySelector: () => null,
      addEventListener() {},
      removeEventListener() {}
    };
    docElMap0B.set(id, el);
    return el;
  };
  const fakeDoc0B = {
    getElementById: (id) => docElMap0B.get(id) || null,
    createElement: (tag) => (tag === 'canvas' ? Object.assign({}, fakeCanvas0B) : makeFakeEl0B(tag)),
    querySelector: () => null,
    addEventListener() {}
  };
  const lot0BWin = {
    innerWidth: 1280,
    innerHeight: 800,
    IS_ADMIN: true,
    I18nEngine: { t: (k) => k },
    addEventListener() {},
    removeEventListener() {},
    WindowManager: {
      activeWindowId: null,
      windows: new Map(),
      createWindow(cfg) {
        const w = { id: cfg.id, appId: cfg.appId, title: cfg.title, element: makeFakeEl0B(`win-${cfg.id}`) };
        this.windows.set(cfg.id, w);
        this.activeWindowId = cfg.id;
        return w;
      }
    },
    sys: {
      appManager: {
        apps: new Map(),
        registerInstance(id, inst) { this.apps.set(id, { instance: inst }); },
        getAppTitle: (id) => id
      },
      eventBus: { emit() {} },
      api: {
        get: async (action, params) => {
          apiCalls0B.push({ method: 'GET', action, params });
          if (action === 'get_gallery') {
            return {
              success: true,
              files: [
                { name: 'song1.mp3', path: 'music/song1.mp3', category: 'audio', extension: 'mp3', file_url: '/song1.mp3' },
                { name: 'song2.ogg', path: 'music/song2.ogg', category: 'audio', extension: 'ogg', file_url: '/song2.ogg' },
                { name: 'clip1.mp4', path: 'videos/clip1.mp4', category: 'video', extension: 'mp4', file_url: '/clip1.mp4' }
              ]
            };
          }
          return { success: true };
        },
        post: async (action, body) => {
          apiCalls0B.push({ method: 'POST', action, body });
          if (action === 'extract_archive') {
            return { success: true, dest_dir: 'archives/demo_extracted', extracted_count: 1, total_bytes: 120, extracted: ['docs/readme.txt'], skipped_count: 0, skipped: [] };
          }
          if (action === 'enqueue_job') {
            return { success: true, job: { id: 77, job_type: body.job_type, status: 'pending' } };
          }
          return { success: true };
        }
      }
    }
  };
  new Function('window', 'document', imgViewer0BSrc)(lot0BWin, fakeDoc0B);
  new Function('window', 'document', audio0BSrc)(lot0BWin, fakeDoc0B);
  new Function('window', 'document', video0BSrc)(lot0BWin, fakeDoc0B);
  new Function('window', 'document', archive0BSrc)(lot0BWin, fakeDoc0B);
  new Function('window', reg0BSrc)(lot0BWin);

  // 1) ImageViewerApp synthetic open instance
  const imgEl0B = Object.assign(makeFakeEl0B('imgExplorer-photo1'), { complete: true, naturalWidth: 1200, naturalHeight: 800 });
  const imgExpCtx0B = {
    state: {
      isAdmin: true,
      filteredFiles: [
        { name: 'photo1.jpg', path: 'album/photo1.jpg', category: 'image', extension: 'jpg', file_url: '/photo1.jpg' },
        { name: 'photo2.png', path: 'album/photo2.png', category: 'image', extension: 'png', file_url: '/photo2.png' },
        { name: 'vector.svg', path: 'album/vector.svg', category: 'image', extension: 'svg', file_url: '/vector.svg' }
      ]
    },
    t: (k) => k,
    escapeHtml: (s) => String(s || '')
  };
  lot0BWin.ImageViewerApp.instances.set('viewer-photo1', {
    winId: 'viewer-photo1',
    cleanPathId: 'photo1',
    file: imgExpCtx0B.state.filteredFiles[0],
    filesList: imgExpCtx0B.state.filteredFiles,
    ctx: imgExpCtx0B
  });
  lot0BWin.WindowManager.windows.set('viewer-photo1', { id: 'viewer-photo1', appId: 'image-viewer', title: 'photo1.jpg' });

  const imgCtx0B = lot0BWin.ImageViewerApp.getAgentContext('viewer-photo1');
  const imgState0B = await lot0BWin.ImageViewerApp.executeAgentTool('get_state', { window_id: 'viewer-photo1' }, { api: lot0BWin.sys.api });
  const imgInspectOk = await lot0BWin.ImageViewerApp.executeAgentTool('inspect_current', { window_id: 'viewer-photo1' }, { api: lot0BWin.sys.api });
  const imgNavOk = await lot0BWin.ImageViewerApp.executeAgentTool('navigate', { window_id: 'viewer-photo1', action: 'goto', target: 'i2' }, { api: lot0BWin.sys.api });
  const imgEditOk = await lot0BWin.ImageViewerApp.executeAgentTool('edit_image', { window_id: 'viewer-photo1', action: 'rotate', commentary: 'Rotation 90°' }, { api: lot0BWin.sys.api });
  const imgCapOk = await lot0BWin.ImageViewerApp.executeAgentTool('set_caption', { window_id: 'viewer-photo1', caption: 'Vue de Kobe', tags: ['japon', 'voyage'] }, { api: lot0BWin.sys.api });

  // SVG must be rejected for Vision inspection
  lot0BWin.ImageViewerApp.instances.get('viewer-photo1').file = imgExpCtx0B.state.filteredFiles[2];
  const imgSvgRejected = await lot0BWin.ImageViewerApp.executeAgentTool('inspect_current', { window_id: 'viewer-photo1' }, { api: lot0BWin.sys.api });
  lot0BWin.ImageViewerApp.instances.get('viewer-photo1').file = imgExpCtx0B.state.filteredFiles[0];

  // 2) AudioPlayerApp synthetic open instance
  const fakeAudioEl0B = {
    paused: true,
    currentTime: 0,
    duration: 240,
    volume: 0.8,
    muted: false,
    playbackRate: 1,
    loop: false,
    src: '/song1.mp3',
    play: async () => { fakeAudioEl0B.paused = false; },
    pause: () => { fakeAudioEl0B.paused = true; },
    load() {}
  };
  const audioInst0B = {
    winId: 'audio-main',
    cleanPathId: 'audio1',
    getAudio: () => fakeAudioEl0B,
    playlist: [
      { name: 'song1.mp3', path: 'music/song1.mp3', category: 'audio', file_url: '/song1.mp3' },
      { name: 'song2.ogg', path: 'music/song2.ogg', category: 'audio', file_url: '/song2.ogg' }
    ],
    currentIndex: 0,
    shuffle: false
  };
  lot0BWin.AudioPlayerApp.instances.set('audio-main', audioInst0B);
  lot0BWin.WindowManager.windows.set('audio-main', { id: 'audio-main', appId: 'audio-player', title: 'song1.mp3' });

  const audCtx0B = lot0BWin.AudioPlayerApp.getAgentContext('audio-main');
  const audSeekOk = await lot0BWin.AudioPlayerApp.executeAgentTool('control', { window_id: 'audio-main', action: 'seek', time: '01:30' }, { api: lot0BWin.sys.api });
  const audSelectOk = await lot0BWin.AudioPlayerApp.executeAgentTool('control', { window_id: 'audio-main', action: 'select_track', track: 't2' }, { api: lot0BWin.sys.api });
  const audBadVol = await lot0BWin.AudioPlayerApp.executeAgentTool('control', { window_id: 'audio-main', action: 'volume', volume: 5 }, { api: lot0BWin.sys.api });
  const audLoadOk = await lot0BWin.AudioPlayerApp.executeAgentTool('load_tracks', { window_id: 'audio-main', dir: 'music' }, { api: lot0BWin.sys.api });

  // 3) VideoPlayerApp synthetic open instance
  const fakeVideoEl0B = {
    paused: true,
    currentTime: 12,
    duration: 300,
    volume: 1,
    muted: false,
    playbackRate: 1,
    videoWidth: 1920,
    videoHeight: 1080,
    readyState: 4,
    src: '/clip1.mp4',
    play: async () => { fakeVideoEl0B.paused = false; },
    pause: () => { fakeVideoEl0B.paused = true; },
    load() {}
  };
  lot0BWin.VideoPlayerApp.instances.set('video-main', {
    winId: 'video-main',
    cleanPathId: 'video1',
    file: { name: 'clip1.mp4', path: 'videos/clip1.mp4', category: 'video', file_url: '/clip1.mp4' },
    getVideo: () => fakeVideoEl0B,
    playlist: [{ name: 'clip1.mp4', path: 'videos/clip1.mp4', category: 'video', file_url: '/clip1.mp4' }],
    currentIndex: 0
  });
  lot0BWin.WindowManager.windows.set('video-main', { id: 'video-main', appId: 'video-player', title: 'clip1.mp4' });

  const vidCtx0B = lot0BWin.VideoPlayerApp.getAgentContext('video-main');
  const vidRateOk = await lot0BWin.VideoPlayerApp.executeAgentTool('control', { window_id: 'video-main', action: 'playback_rate', speed: 1.5 }, { api: lot0BWin.sys.api });
  const vidFrameOk = await lot0BWin.VideoPlayerApp.executeAgentTool('capture_frame', { window_id: 'video-main', max_dim: 640 }, { api: lot0BWin.sys.api });
  const vidLoadOk = await lot0BWin.VideoPlayerApp.executeAgentTool('load_videos', { window_id: 'video-main', dir: 'videos' }, { api: lot0BWin.sys.api });

  // 4) ArchiveManagerApp synthetic open instance
  const archFilterInput0B = makeFakeEl0B('archiveFilterInput-demo');
  let archRenderedCount = 0;
  lot0BWin.ArchiveManagerApp.instances.set('archive-demo', {
    winId: 'archive-demo',
    cleanPathId: 'demo',
    file: { name: 'demo.zip', path: 'archives/demo.zip', size_formatted: '24 KB' },
    loaded: true,
    stats: { compressed_size: '24 KB', uncompressed_size: '60 KB', files_count: 2, compression_ratio: '60%' },
    rawItems: [{ name: 'docs/readme.txt', size_formatted: '1 KB' }, { name: 'img/pic.jpg', size_formatted: '59 KB' }],
    entries: [
      { id: 'e1', name: 'docs/readme.txt', size: 1024, size_formatted: '1 KB', is_dir: false },
      { id: 'e2', name: 'img/pic.jpg', size: 60416, size_formatted: '59 KB', is_dir: false }
    ],
    filterQuery: '',
    filterInput: archFilterInput0B,
    renderFileList: (items) => { archRenderedCount = items.length; }
  });
  lot0BWin.WindowManager.windows.set('archive-demo', { id: 'archive-demo', appId: 'archive-manager', title: 'demo.zip' });

  const archCtx0B = lot0BWin.ArchiveManagerApp.getAgentContext('archive-demo');
  const archListOk = await lot0BWin.ArchiveManagerApp.executeAgentTool('list_entries', { window_id: 'archive-demo' }, { api: lot0BWin.sys.api });
  const archSearchOk = await lot0BWin.ArchiveManagerApp.executeAgentTool('search_entries', { window_id: 'archive-demo', query: 'readme' }, { api: lot0BWin.sys.api });
  const archBadExt = await lot0BWin.ArchiveManagerApp.executeAgentTool('extract_entries', { window_id: 'archive-demo', entries: ['../evil.php'] }, { api: lot0BWin.sys.api });
  const archExtOk = await lot0BWin.ArchiveManagerApp.executeAgentTool('extract_entries', { window_id: 'archive-demo', entries: ['e1:docs/readme.txt'] }, { api: lot0BWin.sys.api });
  const archCreateOk = await lot0BWin.ArchiveManagerApp.executeAgentTool('create_archive', { dir: 'users/alice/docs' }, { api: lot0BWin.sys.api });

  // 5) AgentToolRegistry Vision gating + HITL confirmation checks
  const reg0B = lot0BWin.sys.agentTools;
  const toolsVisionOn = reg0B.getAvailableTools('assisted', [], { allowVision: true }).map(t => t.name);
  const toolsVisionOff = reg0B.getAvailableTools('assisted', [], { allowVision: false }).map(t => t.name);
  const tImgCap = reg0B.findTool('app_image_viewer_set_caption', 'assisted', []);
  const tArchExt = reg0B.findTool('app_archive_manager_extract_entries', 'assisted', []);
  const tArchCreate = reg0B.findTool('app_archive_manager_create_archive', 'assisted', []);

  const lot0BChecks = {
    img_ctx_tools: Boolean(imgCtx0B && imgCtx0B.file_name === 'photo1.jpg' && imgCtx0B.album_total === 3 && imgState0B && imgState0B.success && Array.isArray(imgState0B.album_items) && imgState0B.album_items.length === 3),
    img_vision_and_svg_guard: Boolean(imgInspectOk && imgInspectOk.success && imgInspectOk._vision_image && imgInspectOk._vision_image.data === 'AAAA' && imgSvgRejected && imgSvgRejected.rejected === true),
    img_nav_edit_cap: Boolean(imgNavOk.success && imgNavOk.file_name === 'photo2.png' && imgEditOk.success && imgEditOk.rotation === 90 && imgCapOk.success && apiCalls0B.some(c => c.action === 'save_comment') && apiCalls0B.some(c => c.action === 'set_item_tags')),
    audio_0b: Boolean(audCtx0B && audCtx0B.window_id === 'audio-main' && audSeekOk.success && fakeAudioEl0B.currentTime === 90 && audSelectOk.success && audSelectOk.playlist_index === 2 && audBadVol.rejected === true && audLoadOk.success && audLoadOk.loaded_count === 2),
    video_0b: Boolean(vidCtx0B && vidCtx0B.window_id === 'video-main' && vidRateOk.success && fakeVideoEl0B.playbackRate === 1.5 && vidFrameOk.success && vidFrameOk._vision_image && vidFrameOk._vision_image.data === 'AAAA' && vidLoadOk.success && vidLoadOk.loaded_count === 1),
    archive_0b: Boolean(archCtx0B && archCtx0B.app_id === 'archive-manager' && archListOk.success && archListOk.entries.length === 2 && archSearchOk.success && archSearchOk.total_matches === 1 && archRenderedCount === 1 && archFilterInput0B.value === 'readme' && archBadExt.rejected === true && archExtOk.success && archExtOk.extracted_count === 1 && archCreateOk.success && apiCalls0B.some(c => c.action === 'enqueue_job' && c.body.job_type === 'build_zip_archive')),
    vision_gating: toolsVisionOn.includes('app_image_viewer_inspect_current') && toolsVisionOn.includes('app_video_player_capture_frame') && !toolsVisionOff.includes('app_image_viewer_inspect_current') && !toolsVisionOff.includes('app_video_player_capture_frame'),
    hitl_mutate_fs: Boolean(tImgCap && tImgCap.risk === 'mutate_fs' && reg0B.requiresConfirmation(tImgCap, 'autonomous_app') && tArchExt && tArchExt.risk === 'mutate_fs' && reg0B.requiresConfirmation(tArchExt, 'autonomous_app') && tArchCreate && tArchCreate.risk === 'mutate_fs' && reg0B.requiresConfirmation(tArchCreate, 'autonomous_app')),
    zero_fetch: !/\bfetch\s*\(/.test(imgViewer0BSrc) && !/\bfetch\s*\(/.test(audio0BSrc) && !/\bfetch\s*\(/.test(video0BSrc) && !/\bfetch\s*\(/.test(archive0BSrc) && !/\bfetch\s*\(/.test(reg0BSrc)
  };
  const lot0BFailed = Object.entries(lot0BChecks).filter(([, v]) => !v).map(([k]) => k);
  assert("Phase I (Lot 0.B): Médias & Archives Compagnon-First (image-viewer, audio-player, video-player, archive-manager, Vision gating & HITL mutate_fs)",
    lot0BFailed.length === 0,
    lot0BFailed.length > 0 ? 'failed=' + lot0BFailed.join(',') : ''
  );

  // =========================================================================
  // Phase I (Lot 0.C): Jeux natifs restants (Pipe Compagnon-First & Foot Coach/Commentateur)
  // =========================================================================
  const pipe0CSrc = fs.readFileSync(path.join(appsDir, 'games', 'pipe', 'app.js'), 'utf8');
  const foot0CSrc = fs.readFileSync(path.join(appsDir, 'games', 'foot', 'app.js'), 'utf8');

  const elMap0C = new Map();
  const mkEl0C = (tag, id = '') => {
    const el = {
      tagName: String(tag || 'div').toUpperCase(),
      id,
      className: { baseVal: '' },
      style: {},
      textContent: '',
      innerHTML: '',
      clientWidth: 640,
      clientHeight: 640,
      children: [],
      classList: {
        _set: new Set(),
        add(c) { this._set.add(c); },
        remove(c) { this._set.delete(c); },
        contains(c) { return this._set.has(c); }
      },
      setAttribute() {},
      appendChild(child) {
        this.children.push(child);
        if (child && child.id) elMap0C.set(child.id, child);
        return child;
      },
      querySelector: () => null,
      addEventListener() {},
      removeEventListener() {},
      getContext: () => ({
        clearRect() {}, save() {}, restore() {}, translate() {}, rotate() {},
        beginPath() {}, moveTo() {}, lineTo() {}, closePath() {}, arc() {},
        fill() {}, stroke() {}, fillRect() {}, strokeRect() {}
      })
    };
    if (id) elMap0C.set(id, el);
    return el;
  };
  const doc0C = {
    getElementById: (id) => elMap0C.get(id) || null,
    createElement: (tag) => mkEl0C(tag),
    createElementNS: (_ns, tag) => mkEl0C(tag),
    querySelector: () => null,
    addEventListener() {}
  };
  class FakeGameApp0C {
    constructor(cfg) { this.id = cfg.id; this.title = cfg.title; this.icon = cfg.icon; }
    t(k) { return k; }
  }
  const win0C = {
    innerWidth: 1280,
    innerHeight: 800,
    I18nEngine: { t: (k) => k },
    addEventListener() {},
    removeEventListener() {},
    requestAnimationFrame: () => 1,
    cancelAnimationFrame() {},
    WindowManager: {
      activeWindowId: null,
      windows: new Map(),
      createWindow(cfg) {
        const w = { id: cfg.id, appId: cfg.appId, title: cfg.title, element: mkEl0C('div', `win-${cfg.id}`) };
        this.windows.set(cfg.id, w);
        this.activeWindowId = cfg.id;
        return w;
      },
      setTitle(id, title) {
        const w = this.windows.get(id);
        if (w) w.title = title;
      }
    },
    sys: {
      GameApp: FakeGameApp0C,
      appManager: {
        apps: new Map(),
        registerInstance(id, inst) { this.apps.set(id, { instance: inst }); },
        getAppTitle: (id) => id
      },
      events: { on: () => () => {} }
    }
  };

  new Function('window', 'document', 'requestAnimationFrame', 'cancelAnimationFrame', pipe0CSrc)(win0C, doc0C, win0C.requestAnimationFrame, win0C.cancelAnimationFrame);
  new Function('window', 'document', 'requestAnimationFrame', 'cancelAnimationFrame', foot0CSrc)(win0C, doc0C, win0C.requestAnimationFrame, win0C.cancelAnimationFrame);
  new Function('window', reg0BSrc)(win0C);

  // 1) Pipe Connect tests
  mkEl0C('div', 'pipeCompanionBanner-1');
  mkEl0C('div', 'pipeGrid-1');
  const pipeInst0C = win0C.PipeApp.open({ gridSize: 4 });
  // Ensure at least one tile is misplaced for deterministic hint test
  pipeInst0C.grid[0][0].currentAngle = 90;
  pipeInst0C.isWon = false;
  pipeInst0C.recalculateFlow();

  const pipeCtx0C = win0C.PipeApp.getAgentContext('pipe-1');
  const pipeRotRC = await win0C.PipeApp.executeAgentTool('rotate_tile', { window_id: 'pipe-1', coord: 'r1c1', turns: 1, commentary: 'Quart de tour' });
  const pipeRotPair = await win0C.PipeApp.executeAgentTool('rotate_tile', { window_id: 'pipe-1', coord: '1,2', turns: 1 });
  const pipeRotColRow = await win0C.PipeApp.executeAgentTool('rotate_tile', { window_id: 'pipe-1', coord: 'C1', turns: -1 });
  const pipeBadCoord = await win0C.PipeApp.executeAgentTool('rotate_tile', { window_id: 'pipe-1', coord: 'r9c9' });
  const pipeHint0C = await win0C.PipeApp.executeAgentTool('hint', { window_id: 'pipe-1' });
  const pipeNew0C = await win0C.PipeApp.executeAgentTool('new_game', { window_id: 'pipe-1', grid_size: 5, wrap_around: true });
  const pipeBadSize = await win0C.PipeApp.executeAgentTool('new_game', { window_id: 'pipe-1', grid_size: 20 });
  pipeInst0C.stopTimer();

  // 2) Foot Pong (Coach & Commentator) tests
  const footBannerEl0C = mkEl0C('div', 'footCompanionBanner-1');
  mkEl0C('span', 'playerNameLabel-1');
  mkEl0C('span', 'cpuNameLabel-1');
  mkEl0C('span', 'timerBadge-1');
  const footInst0C = win0C.FootApp.open({ difficulty: 'normal' });
  const footCtx0C = win0C.FootApp.getAgentContext('foot-1');
  const footCfgOk = await win0C.FootApp.executeAgentTool('configure_match', {
    window_id: 'foot-1',
    difficulty: 'pro',
    target_score: 7,
    match_duration: 180,
    player_name: 'Alice FC',
    cpu_name: 'Bot Utd',
    commentary: 'Mode Pro activé !'
  });
  const footBadDiff = await win0C.FootApp.executeAgentTool('configure_match', { window_id: 'foot-1', difficulty: 'impossible' });
  const footPauseOk = await win0C.FootApp.executeAgentTool('control', { window_id: 'foot-1', action: 'pause' });
  const footResumeOk = await win0C.FootApp.executeAgentTool('control', { window_id: 'foot-1', action: 'resume' });
  const footBadCtrl = await win0C.FootApp.executeAgentTool('control', { window_id: 'foot-1', action: 'move_paddle' });
  const footCommOk = await win0C.FootApp.executeAgentTool('post_commentary', { window_id: 'foot-1', message: 'Superbe parade !', tone: 'hype' });
  const footBadComm = await win0C.FootApp.executeAgentTool('post_commentary', { window_id: 'foot-1', message: '   ' });
  footInst0C.stopLoop();

  // 3) AgentToolRegistry discovery check for Pipe & Foot
  const reg0C = win0C.sys.agentTools;
  const tools0C = reg0C.getAvailableTools('assisted', []).map(t => t.name);

  const lot0CChecks = {
    pipe_ctx: Boolean(pipeCtx0C && pipeCtx0C.app_id === 'pipe' && pipeCtx0C.grid_size === 4 && typeof pipeCtx0C.ascii_grid === 'string' && Array.isArray(pipeCtx0C.tiles) && pipeCtx0C.tiles.length === 16),
    pipe_rotate_tolerant: Boolean(pipeRotRC.success && pipeRotRC.rotated === 'r1c1' && pipeRotPair.success && pipeRotPair.rotated === 'r1c2' && pipeRotColRow.success && pipeRotColRow.rotated === 'r1c3' && pipeBadCoord.rejected === true),
    pipe_hint_and_new: Boolean(pipeHint0C.success && pipeNew0C.success && pipeNew0C.grid_size === 5 && pipeNew0C.wrap_around === true && pipeBadSize.rejected === true),
    foot_ctx_coach: Boolean(footCtx0C && footCtx0C.app_id === 'foot' && footCtx0C.role === 'coach_commentator' && typeof footCtx0C.realtime_note === 'string'),
    foot_cfg_and_ctrl: Boolean(footCfgOk.success && footCfgOk.difficulty === 'pro' && footCfgOk.target_score === 7 && footCfgOk.match_duration === 180 && footCfgOk.player_name === 'Alice FC' && footBadDiff.rejected === true && footPauseOk.success && footPauseOk.is_paused === true && footResumeOk.success && footResumeOk.is_paused === false && footBadCtrl.rejected === true),
    foot_commentary: Boolean(footCommOk.success && footCommOk.tone === 'hype' && footBannerEl0C.textContent.includes('Superbe parade !') && footBadComm.rejected === true),
    registry_discovery: tools0C.includes('app_pipe_get_state') && tools0C.includes('app_pipe_rotate_tile') && tools0C.includes('app_pipe_hint') && tools0C.includes('app_pipe_new_game') && tools0C.includes('app_foot_get_state') && tools0C.includes('app_foot_configure_match') && tools0C.includes('app_foot_control') && tools0C.includes('app_foot_post_commentary') && !tools0C.some(n => n.includes('foot_move')),
    zero_fetch: !/\bfetch\s*\(/.test(pipe0CSrc) && !/\bfetch\s*\(/.test(foot0CSrc)
  };
  const lot0CFailed = Object.entries(lot0CChecks).filter(([, v]) => !v).map(([k]) => k);
  assert("Phase I (Lot 0.C): Jeux natifs restants (Pipe ASCII/rotation 1-call/hint/new_game & Foot Coach/Commentateur sans micro-pilotage 60 FPS)",
    lot0CFailed.length === 0,
    lot0CFailed.length > 0 ? 'failed=' + lot0CFailed.join(',') : ''
  );

  // =========================================================================
  // Phase I (Lot 0.D): Système, Communication & Gabarit Compagnon-First
  // =========================================================================
  const trib0DSrc = fs.readFileSync(path.join(appsDir, 'tribune', 'app.js'), 'utf8');
  const sysmon0DSrc = fs.readFileSync(path.join(appsDir, 'system-monitor', 'app.js'), 'utf8');
  const autorun0DSrc = fs.readFileSync(path.join(appsDir, 'autorun-editor', 'app.js'), 'utf8');
  const browser0DSrc = fs.readFileSync(path.join(appsDir, 'browser', 'app.js'), 'utf8');
  const tmpl0DSrc = fs.readFileSync(path.join(appsDir, 'template-app', 'app.js'), 'utf8');
  const reg0DSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js'), 'utf8');

  const apiCalls0D = [];
  const elMap0D = new Map();
  const mkEl0D = (id) => {
    const el = {
      id,
      value: '',
      textContent: '',
      innerHTML: '',
      style: {},
      focused: false,
      focus() { this.focused = true; },
      setAttribute() {},
      querySelector: () => null,
      querySelectorAll: () => [],
      addEventListener() {},
      classList: { add() {}, remove() {}, toggle() {}, contains: () => false }
    };
    elMap0D.set(id, el);
    return el;
  };
  const tribMsgInput0D = mkEl0D('tribuneMsgInput');
  const tribBanner0D = mkEl0D('tribuneCompanionBanner');
  const doc0D = {
    readyState: 'complete',
    getElementById: (id) => elMap0D.get(id) || null,
    querySelector: (sel) => {
      if (sel === '#tribuneMsgInput') return tribMsgInput0D;
      if (sel === '#tribuneCompanionBanner') return tribBanner0D;
      return null;
    },
    querySelectorAll: () => [],
    addEventListener() {}
  };
  const lsMap0D = new Map();
  const fakeLs0D = {
    getItem: (k) => (lsMap0D.has(k) ? lsMap0D.get(k) : null),
    setItem: (k, v) => lsMap0D.set(k, String(v))
  };
  class FakeBaseApp0D {
    constructor(cfg) { this.id = cfg.id; this.title = cfg.title; this.icon = cfg.icon; this.window = null; this.currentTab = (cfg.tabs && cfg.tabs[0]) ? cfg.tabs[0].id : null; }
    t(k) { return k; }
    escapeHtml(s) { return String(s || ''); }
    switchTab(id) { this.currentTab = id; }
    render() {}
    subscribe() {}
  }
  const focusedWins0D = [];
  const win0D = {
    document: doc0D,
    localStorage: fakeLs0D,
    navigator: {},
    screen: { width: 1280, height: 800 },
    location: { origin: 'http://localhost' },
    performance: { now: () => 1000 },
    innerWidth: 1280,
    innerHeight: 800,
    I18nEngine: { t: (k) => k },
    addEventListener() {},
    requestAnimationFrame: () => 1,
    WindowManager: {
      activeWindowId: 'win-tribune',
      windows: new Map([
        ['win-tribune', { id: 'win-tribune', appId: 'tribune', title: 'Tribune' }],
        ['win-sysmon', { id: 'win-sysmon', appId: 'system-monitor', title: 'System Monitor' }],
        ['win-autorun', { id: 'win-autorun', appId: 'autorun-editor', title: 'Autorun Studio' }],
        ['win-browser', { id: 'win-browser', appId: 'browser', title: 'Browser' }],
        ['win-template', { id: 'win-template', appId: 'template-app', title: 'Template App' }],
        ['win-settings', { id: 'win-settings', appId: 'settings', title: 'Settings' }]
      ]),
      focusWindow(id) { focusedWins0D.push(id); },
      toggleMinimize() {},
      closeWindow() {}
    },
    sys: {
      App: FakeBaseApp0D,
      appManager: {
        apps: new Map(),
        register(inst) { if (inst && inst.id) this.apps.set(inst.id, { instance: inst }); },
        registerInstance(id, inst) { this.apps.set(id, { instance: inst }); }
      },
      events: { emit() {} },
      api: {
        forApp: () => ({
          get: async (act, p) => { apiCalls0D.push({ m: 'GET', act, p }); return { success: true, notes: [] }; },
          post: async (act, b) => {
            apiCalls0D.push({ m: 'POST', act, b });
            return { success: true, notes: [{ title: b && b.title, content: b && b.content, timestamp: 1700000000 }] };
          }
        }),
        get: async (act, p) => { apiCalls0D.push({ m: 'GET', act, p }); return { success: true, system_info: { php_version: '8.3.0', disk_used_percent: 42 } }; },
        post: async (act, b) => { apiCalls0D.push({ m: 'POST', act, b }); return { success: true, deleted_count: 5, freed_fmt: '1.2 MB' }; }
      }
    }
  };
  // Prevent background setInterval leak in SystemMonitorApp constructor
  const noopInterval0D = () => 1;
  new Function('window', 'document', 'localStorage', trib0DSrc)(win0D, doc0D, fakeLs0D);
  new Function('window', 'document', 'requestAnimationFrame', 'setInterval', 'performance', 'navigator', sysmon0DSrc)(win0D, doc0D, win0D.requestAnimationFrame, noopInterval0D, win0D.performance, win0D.navigator);
  new Function('window', 'document', autorun0DSrc)(win0D, doc0D);
  new Function('window', 'document', browser0DSrc)(win0D, doc0D);
  new Function('window', 'document', tmpl0DSrc)(win0D, doc0D);
  // Register fake SettingsApp to verify FORBIDDEN_APP_IDS still blocks settings!
  win0D.sys.appManager.registerInstance('settings', {
    isWindowOpen: () => true,
    getAgentContext: () => ({ secret: true }),
    getAgentTools: () => [{ name: 'pwn', risk: 'read', handler: () => ({ ok: true }) }]
  });
  new Function('window', reg0DSrc)(win0D);

  // Mark windows open
  win0D.TribuneApp.container = doc0D;
  win0D.SystemMonitorApp.window = { id: 'win-sysmon' };
  win0D.AutorunStudio.window = { id: 'win-autorun' };
  win0D.BrowserApp.window = { id: 'win-browser' };
  win0D.TemplateApp.window = { id: 'win-template' };

  // 1) Tribune: Full-backend horloge thread reconstruction + draft_post + HITL
  win0D.TribuneApp.boards = { local: { name: 'Locale', type: 'local' }, dlfp: { name: 'LinuxFr', url: 'https://linuxfr.org/board/index.xml' } };
  win0D.TribuneApp.currentBoard = 'local';
  win0D.TribuneApp.posts = [
    { id: 1, time: '20261202143000', login: 'alice', message: 'Quelqu\'un a testé Pyodide en WASM ?' },
    { id: 2, time: '20261202143115', login: 'bob', message: '14:30:00 oui, ça tourne super bien dans un worker !' },
    { id: 3, time: '20261202143210', login: 'charlie', message: 'Rien à voir mais bon appétit' },
    { id: 4, time: '20261202143210', login: 'alice', message: '14:31:15 merci ! Et pour la taille du tar.bz2 ?' },
    { id: 5, time: '20261202143305', login: 'dave', message: '14:32:10² environ 15 Mo compressé' }
  ];
  let highlightedClk0D = null;
  win0D.TribuneApp.highlightClocks = (clk) => { highlightedClk0D = clk; };

  const tribThreadRes = await win0D.TribuneApp.executeAgentTool('get_recent_posts', { clock: '14:32:10²' });
  const tribDraftRes = await win0D.TribuneApp.executeAgentTool('draft_post', {
    reply_to_clock: '14:32:10²',
    message: 'On supporte déjà .tar.bz2 directement dans l\'installeur !'
  });
  const tribBadClock = await win0D.TribuneApp.executeAgentTool('draft_post', { reply_to_clock: '23:59:59', message: 'test' });
  const tribPastSched = await win0D.TribuneApp.executeAgentTool('schedule_post', { message: 'hello', scheduled_at: '2020-01-01T00:00:00Z' });
  const tribFutureSched = await win0D.TribuneApp.executeAgentTool('schedule_post', { message: 'hello futur', scheduled_at: Math.floor(Date.now() / 1000) + 3600 });

  // 2) SystemMonitorApp
  const sysTelRes = await win0D.SystemMonitorApp.executeAgentTool('get_telemetry', { refresh_server: true }, { api: win0D.sys.api });
  const sysProcOk = await win0D.SystemMonitorApp.executeAgentTool('manage_process', { action: 'focus', target: 'PID-1' }, { api: win0D.sys.api });
  const sysProcBad = await win0D.SystemMonitorApp.executeAgentTool('manage_process', { action: 'focus', target: 'PID-99' }, { api: win0D.sys.api });
  const sysCacheOk = await win0D.SystemMonitorApp.executeAgentTool('clear_caches', {}, { api: win0D.sys.api });

  // 3) AutorunEditorApp
  win0D.AutorunStudio.currentPath = 'demo';
  const arAddRes = await win0D.AutorunStudio.executeAgentTool('update_rule', { operation: 'add_step', step: { time: '00:15', title: 'Carte', action: 'open_app', app: 'maps' } }, { api: win0D.sys.api });
  const arUpdRes = await win0D.AutorunStudio.executeAgentTool('update_rule', { operation: 'update_step', step_id: 's1', step: { title: 'Carte Kobe' } }, { api: win0D.sys.api });
  const arBadStep = await win0D.AutorunStudio.executeAgentTool('remove_step', { operation: 'remove_step', step_id: 's99' }, { api: win0D.sys.api });
  const arSaveRes = await win0D.AutorunStudio.executeAgentTool('save_config', {}, { api: win0D.sys.api });

  // 4) BrowserApp (anti-SSRF + HITL)
  win0D.BrowserApp.addTab('', '');
  const brTabNew = await win0D.BrowserApp.executeAgentTool('manage_tabs', { action: 'new' });
  const brUrlOk = await win0D.BrowserApp.executeAgentTool('open_url', { url: 'https://example.org/docs' });
  const brJsBlocked = await win0D.BrowserApp.executeAgentTool('open_url', { url: 'javascript:alert(1)' });
  const brLoopbackBlocked = await win0D.BrowserApp.executeAgentTool('open_url', { url: 'http://127.0.0.1:8080/admin' });
  const brMetaBlocked = await win0D.BrowserApp.executeAgentTool('open_url', { url: 'http://169.254.169.254/latest/meta-data' });

  // 5) TemplateApp (reference blueprint)
  const tmplTabOk = await win0D.TemplateApp.executeAgentTool('switch_tab', { tab: 'backend' });
  const tmplNoteOk = await win0D.TemplateApp.executeAgentTool('add_note', { title: 'Note Agent', content: 'Compagnon-First' });
  const tmplBadTab = await win0D.TemplateApp.executeAgentTool('switch_tab', { tab: 'inexistant' });

  // 6) AgentToolRegistry auto-discovery + HITL + FORBIDDEN_APP_IDS(settings)
  const reg0D = win0D.sys.agentTools;
  const allTools0D = reg0D.getAvailableTools('assisted', []);
  const names0D = allTools0D.map(t => t.name);
  const hitlTools0D = [
    'app_tribune_post_message',
    'app_tribune_schedule_post',
    'app_system_monitor_clear_caches',
    'app_autorun_editor_save_config',
    'app_browser_open_url',
    'app_template_app_add_note'
  ];
  const hitlAllConfirmed0D = hitlTools0D.every(n => {
    const t = reg0D.findTool(n, 'assisted', []);
    return Boolean(t && t.risk === 'mutate_fs' && reg0D.requiresConfirmation(t, 'autonomous_app'));
  });

  const lot0DChecks = {
    tribune_thread: Boolean(
      tribThreadRes.success && tribThreadRes.mode === 'clock_thread' &&
      tribThreadRes.untrusted_block.includes('[UNTRUSTED_TRIBUNE_POSTS]') &&
      tribThreadRes.posts.some(p => p.clock === '14:30:00' && p.relation === 'ancestor') &&
      tribThreadRes.posts.some(p => p.clock === '14:31:15' && p.relation === 'ancestor') &&
      tribThreadRes.posts.some(p => p.clock === '14:32:10²' && p.relation === 'target') &&
      tribThreadRes.posts.some(p => p.clock === '14:33:05' && p.relation === 'reply')
    ),
    tribune_draft: Boolean(
      tribDraftRes.success && tribDraftRes.sent === false &&
      tribDraftRes.draft.startsWith('14:32:10² ') &&
      tribMsgInput0D.value === tribDraftRes.draft &&
      tribMsgInput0D.focused === true &&
      highlightedClk0D === '14:32:10²' &&
      tribBadClock.rejected === true &&
      tribPastSched.rejected === true &&
      tribFutureSched.success
    ),
    sysmon_0d: Boolean(sysTelRes.success && sysTelRes.server_summary && sysTelRes.server_summary.php_version === '8.3.0' && sysProcOk.success && focusedWins0D.includes('win-tribune') && sysProcBad.rejected === true && sysCacheOk.success),
    autorun_0d: Boolean(arAddRes.success && arUpdRes.success && arUpdRes.config_summary.timeline[0].title === 'Carte Kobe' && arBadStep.rejected === true && arSaveRes.success && arSaveRes.saved_path === 'demo/autorun.json'),
    browser_0d: Boolean(brTabNew.success && brTabNew.tabs_count === 2 && brUrlOk.success && brUrlOk.opened_url === 'https://example.org/docs' && brJsBlocked.rejected === true && brLoopbackBlocked.rejected === true && brMetaBlocked.rejected === true),
    template_0d: Boolean(tmplTabOk.success && tmplTabOk.current_tab === 'backend' && tmplNoteOk.success && tmplNoteOk.notes_count >= 1 && tmplBadTab.rejected === true),
    registry_and_settings_blocked: names0D.includes('app_tribune_draft_post') && names0D.includes('app_system_monitor_get_telemetry') && names0D.includes('app_autorun_editor_update_rule') && names0D.includes('app_browser_open_url') && names0D.includes('app_template_app_get_state') && !names0D.some(n => n.startsWith('app_settings_')),
    hitl_enforced: hitlAllConfirmed0D,
    zero_fetch: !/\bfetch\s*\(/.test(trib0DSrc) && !/\bfetch\s*\(/.test(sysmon0DSrc) && !/\bfetch\s*\(/.test(autorun0DSrc) && !/\bfetch\s*\(/.test(browser0DSrc) && !/\bfetch\s*\(/.test(tmpl0DSrc)
  };
  const lot0DFailed = Object.entries(lot0DChecks).filter(([, v]) => !v).map(([k]) => k);
  assert("Phase I (Lot 0.D): Système, Communication & Gabarit Compagnon-First (Tribune horloges/threads/draft_post, SystemMonitor, Autorun, Browser anti-SSRF, TemplateApp & settings bloqué)",
    lot0DFailed.length === 0,
    lot0DFailed.length > 0 ? 'failed=' + lot0DFailed.join(',') : ''
  );

  // =========================================================================
  // Phase I (Lot 2): Gestionnaire de Packages Unifié UI & Purge Opt-in Pyodide
  // =========================================================================
  const pkgPanelPath = path.join(appsDir, 'settings', 'packages-panel.js');
  const pkgPanelSrc = fs.readFileSync(pkgPanelPath, 'utf8');
  const usersPanelI2Src = fs.readFileSync(path.join(appsDir, 'settings', 'users-panel.js'), 'utf8');
  const setManI2 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'manifest.json'), 'utf8'));
  const setJsI2 = fs.readFileSync(path.join(appsDir, 'settings', 'settings.js'), 'utf8');
  const setFrI2 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'fr.json'), 'utf8'));
  const setEnI2 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'en.json'), 'utf8'));
  const setJaI2 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'ja.json'), 'utf8'));

  const pkgWinGuest = { IS_ADMIN: false, ATELIER_CURRENT_USER: { username: 'bob', role: 'user' }, I18nEngine: { t: (k) => setFrI2[k] || k } };
  new Function('window', pkgPanelSrc)(pkgWinGuest);
  const pkgGuestDom = { innerHTML: '', querySelector: () => null, querySelectorAll: () => [] };
  await pkgWinGuest.AtelierPackagesPanel.render(pkgGuestDom, {});

  const pkgWinAdmin = {
    IS_ADMIN: true,
    ATELIER_CURRENT_USER: { username: 'admin', role: 'superadmin' },
    I18nEngine: { t: (k) => setFrI2[k] || k }
  };
  new Function('window', pkgPanelSrc)(pkgWinAdmin);
  const pkgAdminDom = { innerHTML: '', querySelector: () => null, querySelectorAll: () => [] };
  await pkgWinAdmin.AtelierPackagesPanel.render(pkgAdminDom, {
    api: {
      get: async () => ({
        success: true,
        policy: { release_channel: 'beta', require_sha256: true, require_signature: false, catalog_sources: [] },
        environment: { php_version: '8.3.0', atelier_version: '2.0.0', sodium_available: true, archive_formats: { formats: { zip: { supported: true }, 'tar.bz2': { supported: true } } } },
        core: { version: '2.0.0', update_available: false },
        themes: [{ id: 'dark-pro', name: 'Dark Pro', version: '1.0.0', author: 'Atelier Core', builtin: true }],
        update_queue: [{ id: 'pyodide', name: 'Pyodide', current_version: '0.26.0', new_version: '0.27.0', notes_url: 'https://github.com/pyodide/pyodide/releases' }]
      }),
      post: async () => ({ success: true })
    },
    toast: { success() {}, info() {}, error() {} }
  });

  const lot2Checks = {
    manifest_script: Array.isArray(setManI2.scripts) && setManI2.scripts.includes('packages-panel.js'),
    settings_tab: setJsI2.includes("id: 'packages'") && setJsI2.includes('AtelierPackagesPanel'),
    guest_blocked: pkgGuestDom.innerHTML.includes('réservé aux administrateurs'),
    admin_rendered: pkgAdminDom.innerHTML.includes('Gestionnaire de Packages Unifié') && pkgAdminDom.innerHTML.includes('Pyodide') && pkgAdminDom.innerHTML.includes('Dark Pro'),
    strip_confirm_ui: usersPanelI2Src.includes('askStripForbiddenConfirmation') && usersPanelI2Src.includes('strip_confirm_token'),
    zero_fetch: !/\bfetch\s*\(/.test(pkgPanelSrc) && !/\bfetch\s*\(/.test(usersPanelI2Src),
    zero_i18n_fallback: !/\bt\s*\([^)]*\)\s*\|\|\s*['"`]/.test(pkgPanelSrc),
    locales_parity: JSON.stringify(Object.keys(setFrI2).sort()) === JSON.stringify(Object.keys(setEnI2).sort()) &&
      JSON.stringify(Object.keys(setFrI2).sort()) === JSON.stringify(Object.keys(setJaI2).sort()) &&
      Boolean(setFrI2['settings.tab_packages'] && setEnI2['settings.tab_packages'] && setJaI2['settings.tab_packages']) &&
      Boolean(setFrI2['ext_apps.strip_forbidden_confirm_btn'] && setEnI2['ext_apps.strip_forbidden_confirm_btn'] && setJaI2['ext_apps.strip_forbidden_confirm_btn'])
  };
  const lot2Failed = Object.entries(lot2Checks).filter(([, v]) => !v).map(([k]) => k);
  assert("Phase I (Lot 2): UI Gestionnaire de Packages Unifié (canaux, catalogues signés, thèmes, file MAJ, purge opt-in Pyodide), zéro fetch/fallback & parité FR/EN/JA",
    lot2Failed.length === 0,
    lot2Failed.length > 0 ? 'failed=' + lot2Failed.join(',') : ''
  );

  // =========================================================================
  // Explorer Fix: Rendu état vide / erreur 404 vs 403 & CSS Liste sans !important
  // =========================================================================
  const expJsSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'explorer.js'), 'utf8');
  const expListCssSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'views', 'list', 'view.css'), 'utf8');
  const expFrLoc = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'fr.json'), 'utf8'));
  const expEnLoc = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'en.json'), 'utf8'));
  const expJaLoc = JSON.parse(fs.readFileSync(path.join(appsDir, 'explorer', 'locales', 'ja.json'), 'utf8'));
  const expFixChecks = {
    no_important_list_display: !/\.tabular-list-container[\s\S]{0,120}display\s*:\s*block\s*!important/i.test(expListCssSrc),
    clear_media_view_helper: expJsSrc.includes('_clearMediaView()') && expJsSrc.includes('this.el.mediaGrid.innerHTML = \'\'') && expJsSrc.includes('this.el.mediaSection.style.display = \'none\''),
    req_seq_guard: expJsSrc.includes('_loadRequestSeq') && expJsSrc.includes('if (reqSeq !== this._loadRequestSeq) return;'),
    distinguishes_404_vs_403: expJsSrc.includes("json.code === 'private_access'") && expJsSrc.includes("json.code === 'folder_not_found'") && expJsSrc.includes('renderNotFoundState(') && expJsSrc.includes('renderErrorState('),
    handles_is_locked: expJsSrc.includes('json.is_locked'),
    zero_i18n_fallback: !/this\.t\([^)]*\)\s*\|\|\s*['"`]/.test(expJsSrc),
    locales_parity: JSON.stringify(Object.keys(expFrLoc).sort()) === JSON.stringify(Object.keys(expEnLoc).sort()) &&
      JSON.stringify(Object.keys(expFrLoc).sort()) === JSON.stringify(Object.keys(expJaLoc).sort()) &&
      Boolean(expFrLoc['explorer.err_folder_not_found_title'] && expEnLoc['explorer.err_folder_not_found_title'] && expJaLoc['explorer.err_folder_not_found_title']) &&
      Boolean(expFrLoc['explorer.err_back_to_root'] && expEnLoc['explorer.err_back_to_root'] && expJaLoc['explorer.err_back_to_root'])
  };
  const expFixFailed = Object.entries(expFixChecks).filter(([, v]) => !v).map(([k]) => k);
  assert("Explorer (Fix): CSS Liste sans !important, vidage mediaGrid/mediaSection sur dossier vide/erreur, distinction 404/403 & parité i18n FR/EN/JA",
    expFixFailed.length === 0,
    expFixFailed.length > 0 ? 'failed=' + expFixFailed.join(',') : ''
  );

  // =========================================================================
  // Tribune Fix: Isolation OAuth2 / LinuxFr à la déconnexion & multi-utilisateurs
  // =========================================================================
  const tribSrcIso = fs.readFileSync(path.join(appsDir, 'tribune', 'app.js'), 'utf8');
  const tribFrIso = JSON.parse(fs.readFileSync(path.join(appsDir, 'tribune', 'locales', 'fr.json'), 'utf8'));
  const tribEnIso = JSON.parse(fs.readFileSync(path.join(appsDir, 'tribune', 'locales', 'en.json'), 'utf8'));
  const tribJaIso = JSON.parse(fs.readFileSync(path.join(appsDir, 'tribune', 'locales', 'ja.json'), 'utf8'));

  const mockLsStore = new Map([
    ['tribune_board_auth', JSON.stringify({ linuxfr: { cookie: 'LEGACY_SECRET_TOKEN' } })],
    ['tribune_user_login', 'LegacyUser'],
    ['tribune_guest_board_auth', JSON.stringify({ linuxfr: { cookie: 'STALE_GUEST_TOKEN' } })],
    ['tribune_u_1_board_auth', JSON.stringify({ linuxfr: { cookie: 'ALICE_LINUXFR_TOKEN' } })],
    ['tribune_u_1_user_login', 'AliceLFR']
  ]);
  const mockLs = {
    getItem: (k) => (mockLsStore.has(k) ? mockLsStore.get(k) : null),
    setItem: (k, v) => { mockLsStore.set(k, String(v)); },
    removeItem: (k) => { mockLsStore.delete(k); }
  };
  const tribIsoWin = {
    IS_ADMIN: false,
    ATELIER_CURRENT_USER: null,
    innerWidth: 1280,
    localStorage: mockLs,
    sys: {
      api: { get: async () => ({}), post: async () => ({}), url: () => '' },
      toast: { info() {}, success() {}, error() {} }
    },
    EventBus: { on() {} },
    addEventListener() {},
    document: { querySelector: () => null, getElementById: () => null, readyState: 'complete', addEventListener() {} },
    I18nEngine: { t: (k) => tribFrIso[k] || k }
  };
  new Function('window', 'document', 'localStorage', tribSrcIso)(tribIsoWin, tribIsoWin.document, mockLs);
  const tribInst = tribIsoWin.TribuneApp;

  // 1. Logged out (guest): MUST NOT read legacy tribune_board_auth nor stale tribune_guest_board_auth
  const guestAuthEmpty = !tribInst.boardAuth || !tribInst.boardAuth.linuxfr || !tribInst.boardAuth.linuxfr.cookie;
  const guestLoginClean = tribInst.userLogin === 'Coincoin';
  const guestKeyPurged = !mockLsStore.has('tribune_guest_board_auth');

  // 2. Alice (u_1) logs in -> loads Alice's LinuxFr token; Bob (u_2) logs in -> empty; Logout -> empty again
  tribIsoWin.ATELIER_CURRENT_USER = { id: 1, username: 'alice', display_name: 'Alice' };
  tribInst.reloadUserScopedState();
  const aliceHasOwn = tribInst.boardAuth && tribInst.boardAuth.linuxfr && tribInst.boardAuth.linuxfr.cookie === 'ALICE_LINUXFR_TOKEN' && tribInst.userLogin === 'AliceLFR';

  tribIsoWin.ATELIER_CURRENT_USER = { id: 2, username: 'bob', display_name: 'Bob' };
  tribInst.reloadUserScopedState();
  const bobIsolated = !tribInst.boardAuth || !tribInst.boardAuth.linuxfr || !tribInst.boardAuth.linuxfr.cookie;

  tribIsoWin.ATELIER_CURRENT_USER = null;
  tribIsoWin.IS_ADMIN = false;
  tribInst.reloadUserScopedState();
  const logoutCleared = (!tribInst.boardAuth || !tribInst.boardAuth.linuxfr || !tribInst.boardAuth.linuxfr.cookie) && tribInst.userLogin === 'Coincoin';

  // 3. Legacy admin migrates tribune_board_auth -> tribune_admin_board_auth and removes unscoped key
  tribIsoWin.IS_ADMIN = true;
  tribInst.reloadUserScopedState();
  const adminMigrated = tribInst.boardAuth && tribInst.boardAuth.linuxfr && tribInst.boardAuth.linuxfr.cookie === 'LEGACY_SECRET_TOKEN' && !mockLsStore.has('tribune_board_auth') && mockLsStore.has('tribune_admin_board_auth');
  await tribInst.disconnectBoardAuth('linuxfr');
  const disconnectCleared = !tribInst.boardAuth.linuxfr || !tribInst.boardAuth.linuxfr.cookie;

  const tribIsoChecks = {
    guest_auth_empty: guestAuthEmpty,
    guest_login_clean: guestLoginClean,
    guest_key_purged: guestKeyPurged,
    alice_has_own: aliceHasOwn,
    bob_isolated: bobIsolated,
    logout_cleared: logoutCleared,
    admin_migrated: adminMigrated,
    disconnect_cleared: disconnectCleared,
    locales_parity: JSON.stringify(Object.keys(tribFrIso).sort()) === JSON.stringify(Object.keys(tribEnIso).sort()) &&
      JSON.stringify(Object.keys(tribFrIso).sort()) === JSON.stringify(Object.keys(tribJaIso).sort()) &&
      Boolean(tribFrIso['tribune.oauth_disconnect_btn'] && tribEnIso['tribune.oauth_disconnect_btn'] && tribJaIso['tribune.oauth_disconnect_btn'])
  };
  const tribIsoFailed = Object.entries(tribIsoChecks).filter(([, v]) => !v).map(([k]) => k);
  assert("Tribune (Fix): Isolation OAuth2/LinuxFr (zéro fuite invité/déconnexion, migration legacy admin, bouton déconnexion & parité FR/EN/JA)",
    tribIsoFailed.length === 0,
    tribIsoFailed.length > 0 ? 'failed=' + tribIsoFailed.join(',') : ''
  );

  // =========================================================================
  // Tribune Security Audit (TRIB-SEC-01, 02, 06, 09): XSS DOM, postMessage strict,
  // zéro refresh_token en localStorage, zéro onerror inline & zéro document.cookie
  // =========================================================================
  const tribManifestSec = JSON.parse(fs.readFileSync(path.join(appsDir, 'tribune', 'manifest.json'), 'utf8'));
  const tribAuditChecks = {
    escapes_post_attrs: tribSrcIso.includes('const safeId = this.escapeHtml(p.id);') &&
      tribSrcIso.includes('const safeClockDisplay = this.escapeHtml(p.clockDisplay);') &&
      tribSrcIso.includes('data-time-id="${safeTime}"'),
    escapes_board_icon_and_help: tribSrcIso.includes('${this.escapeHtml(icon)} ${this.escapeHtml(displayName)}') &&
      tribSrcIso.includes('${this.escapeHtml(cookieHelpText)}'),
    escapes_scheduled_id: tribSrcIso.includes('data-id="${this.escapeHtml(item.id)}"'),
    no_inline_totoz_onerror: !tribSrcIso.includes('onerror="this.src='),
    strict_postmessage_origin: tribSrcIso.includes('if (!event.origin || !window.location || !window.location.origin || event.origin !== window.location.origin)'),
    tracks_oauth_sources: tribSrcIso.includes('this._oauthSources = new Set()') && tribSrcIso.includes('!this._oauthSources.has(event.source)'),
    strips_refresh_token_ls: tribSrcIso.includes('delete copy.refresh_token;'),
    syncs_server_oauth_vault: tribSrcIso.includes('syncServerOAuthStatus()') && tribSrcIso.includes("'tribune_oauth_status'") && tribSrcIso.includes("'tribune_oauth_disconnect'"),
    no_document_cookie_button: !tribSrcIso.includes('document.cookie') && !tribSrcIso.includes('identityAutoCookieBtn'),
    manifest_mutating_disconnect: Array.isArray(tribManifestSec.backend?.mutating_actions) &&
      tribManifestSec.backend.mutating_actions.includes('tribune_oauth_disconnect') &&
      Array.isArray(tribManifestSec.backend?.actions) &&
      tribManifestSec.backend.actions.includes('tribune_oauth_status')
  };
  const tribAuditFailed = Object.entries(tribAuditChecks).filter(([, v]) => !v).map(([k]) => k);
  assert("Tribune (Audit Sécurité): Anti-XSS DOM complet, postMessage origin+source strict, zéro refresh_token localStorage, zéro onerror inline & zéro document.cookie",
    tribAuditFailed.length === 0,
    tribAuditFailed.length > 0 ? 'failed=' + tribAuditFailed.join(',') : ''
  );

  // =========================================================================
  // Phase I — Lot 3: Maintenance Banner, Prod Health, Schema Migrations & Ops Alerts UI
  // =========================================================================
  {
    const updPanelSrc = fs.readFileSync(path.join(appsDir, 'settings', 'updates-panel.js'), 'utf8');
    const setFrL3 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'fr.json'), 'utf8'));
    const setEnL3 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'en.json'), 'utf8'));
    const setJaL3 = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings', 'locales', 'ja.json'), 'utf8'));

    const setKeysFr = Object.keys(setFrL3).sort();
    const setKeysEn = Object.keys(setEnL3).sort();
    const setKeysJa = Object.keys(setJaL3).sort();
    const lot3SettingsLocaleParity = (
      JSON.stringify(setKeysFr) === JSON.stringify(setKeysEn) &&
      JSON.stringify(setKeysFr) === JSON.stringify(setKeysJa) &&
      Boolean(setFrL3['updates.maint_banner_title'] && setEnL3['updates.maint_banner_title'] && setJaL3['updates.maint_banner_title']) &&
      Boolean(setFrL3['updates.mig_title'] && setEnL3['updates.mig_title'] && setJaL3['updates.mig_title']) &&
      Boolean(setFrL3['updates.ops_section_title'] && setEnL3['updates.ops_section_title'] && setJaL3['updates.ops_section_title'])
    );

    const updNoRawFetch = !/\bfetch\s*\(/.test(updPanelSrc);
    const updNoHardcodedTFallback = !/t\([^)]*\)\s*\|\|\s*['"`]/.test(updPanelSrc);

    const piDomById = new Map();
    const piBodyChildren = [];
    const makePiEl = (tag) => ({
      tagName: tag.toUpperCase(),
      id: '',
      innerHTML: '',
      style: { cssText: '' },
      attrs: {},
      setAttribute(k, v) { this.attrs[k] = v; },
      querySelector() { return null; },
      querySelectorAll() { return []; },
      addEventListener() {},
      remove() {
        if (this.id) piDomById.delete(this.id);
        const idx = piBodyChildren.indexOf(this);
        if (idx >= 0) piBodyChildren.splice(idx, 1);
      }
    });
    const piApiCalls = [];
    const piMockDoc = {
      readyState: 'complete',
      body: {
        appendChild(el) {
          piBodyChildren.push(el);
          if (el.id) piDomById.set(el.id, el);
        }
      },
      createElement: makePiEl,
      getElementById: (id) => piDomById.get(id) || null,
      addEventListener() {}
    };
    const piWin = {
      ATELIER_CURRENT_USER: { id: 1, username: 'super', role: 'superadmin' },
      EventBus: { on() {}, emit() {} },
      I18nEngine: { t: (k) => setFrL3[k] || k },
      sys: {
        api: {
          get: async (action) => {
            piApiCalls.push(action);
            if (action === 'get_prod_health') {
              return {
                success: true,
                overall: 'healthy',
                php_version: '8.3.0',
                pending_jobs: 0,
                backups_count: 1,
                maintenance: { active: false },
                migration: { driver: 'sqlite', storage_schema_version: 8, target_schema_version: 8, up_to_date: true },
                checks: [{ id: 'storage_writable', ok: true }, { id: 'schema_current', ok: true }],
                recent_backups: [{ filename: 'atelier_backup_20261203.zip', size: 12288 }]
              };
            }
            if (action === 'get_system_update_status') {
              return {
                success: true,
                mode: 'git',
                status: 'up_to_date',
                update_available: false,
                branch: 'main',
                local_short_sha: 'abc1234',
                remote_short_sha: 'abc1234',
                checked_at: '2026-12-03T12:00:00Z',
                commits: [],
                environment: { git_available: true, shell_available: true, repo_writable: true, working_tree_clean: true, can_self_update: true },
                settings: { github_repo: 'oktailb/Atelier', branch: 'main', ops_notify_email: 'ops@example.test', ops_notify_on_release: true, ops_notify_on_update: true, ops_webhook_secret_set: true }
              };
            }
            return { success: true };
          },
          post: async () => ({ success: true })
        }
      }
    };
    new Function('window', 'document', 'setTimeout', updPanelSrc)(piWin, piMockDoc, () => {});
    const updPanel = piWin.AtelierUpdatesPanel;

    updPanel.renderMaintenanceBanner({ active: true, message: 'Upgrade window' });
    const bannerSuper = piDomById.get('atelierMaintenanceBanner');
    const bannerSuperOk = Boolean(bannerSuper && bannerSuper.innerHTML.includes('Upgrade window') && bannerSuper.innerHTML.includes('atelierMaintBannerDisableBtn'));

    piWin.ATELIER_CURRENT_USER = { id: 2, username: 'alice', role: 'user' };
    updPanel.renderMaintenanceBanner({ active: true, message: 'Upgrade window' });
    const bannerUser = piDomById.get('atelierMaintenanceBanner');
    const bannerUserOk = Boolean(bannerUser && bannerUser.innerHTML.includes('Upgrade window') && !bannerUser.innerHTML.includes('atelierMaintBannerDisableBtn'));

    updPanel.renderMaintenanceBanner({ active: false });
    const bannerRemovedOk = !piDomById.has('atelierMaintenanceBanner');

    piWin.ATELIER_CURRENT_USER = { id: 1, username: 'super', role: 'superadmin' };
    const updContainer = makePiEl('div');
    updPanel.render(updContainer, { api: piWin.sys.api, t: (k) => setFrL3[k] || k });
    await new Promise(r => setTimeout(r, 20));
    const panelHasLot3Cards = updContainer.innerHTML.includes('updProdHealthCard') &&
      updContainer.innerHTML.includes('updMigrationsCard') &&
      updContainer.innerHTML.includes('updOpsAlertsSection') &&
      updContainer.innerHTML.includes('updRunMigrationsBtn') &&
      updContainer.innerHTML.includes('updTestOpsBtn') &&
      updContainer.innerHTML.includes('data-restore-backup="atelier_backup_20261203.zip"');

    const lot3JsChecks = {
      locales_parity: lot3SettingsLocaleParity,
      no_raw_fetch: updNoRawFetch,
      no_hardcoded_t_fallback: updNoHardcodedTFallback,
      banner_super: bannerSuperOk,
      banner_user: bannerUserOk,
      banner_removed: bannerRemovedOk,
      called_prod_health: piApiCalls.includes('get_prod_health'),
      panel_cards: panelHasLot3Cards
    };
    const lot3JsFailed = Object.entries(lot3JsChecks).filter(([, v]) => !v).map(([k]) => k);
    assert("Phase I (Lot 3): UI Santé Prod, Mode Maintenance (bannière globale + toggle), Migrations schéma, Restauration snapshot, Alertes Ops & parité FR/EN/JA",
      lot3JsFailed.length === 0,
      lot3JsFailed.length > 0 ? 'failed=' + lot3JsFailed.join(',') : ''
    );
  }

  // =========================================================================
  // FEAT-31: Compagnon BYOK FinOps (Usage bar, immutable prefix, tool truncation,
  // auto-compaction, auxiliary routing, circuit breakers, Settings UI & Spend Cap guide)
  // =========================================================================
  {
    const copilotSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/AiCopilotService.js'), 'utf8');
    const aiPanelSrc = fs.readFileSync(path.join(appsDir, 'settings', 'ai-panel.js'), 'utf8');
    const rootFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/fr.json'), 'utf8')).translations;
    const rootEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/en.json'), 'utf8')).translations;
    const rootJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/ja.json'), 'utf8')).translations;
    const setFr = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings/locales/fr.json'), 'utf8'));
    const setEn = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings/locales/en.json'), 'utf8'));
    const setJa = JSON.parse(fs.readFileSync(path.join(appsDir, 'settings/locales/ja.json'), 'utf8'));

    const rootParity = JSON.stringify(Object.keys(rootFr).sort()) === JSON.stringify(Object.keys(rootEn).sort()) &&
      JSON.stringify(Object.keys(rootFr).sort()) === JSON.stringify(Object.keys(rootJa).sort());
    const setParity = JSON.stringify(Object.keys(setFr).sort()) === JSON.stringify(Object.keys(setEn).sort()) &&
      JSON.stringify(Object.keys(setFr).sort()) === JSON.stringify(Object.keys(setJa).sort());

    // Runtime sandbox check of AiCopilotService FinOps helpers, usage bar, aux routing & tool output truncation
    const f31UsageEl = { innerHTML: '', querySelector: () => null };
    const f31Doc = {
      readyState: 'complete',
      getElementById: (id) => (id === 'copilotUsageBar' ? f31UsageEl : null),
      querySelector: () => null,
      addEventListener() {}
    };
    const f31ApiPosts = [];
    const f31Win = {
      ATELIER_CURRENT_USER: { id: 1, username: 'alice', role: 'user' },
      I18nEngine: { t: (k, p) => { let s = rootFr[k] || k; if (p) Object.entries(p).forEach(([a, b]) => { s = s.replaceAll('{' + a + '}', String(b)); }); return s; } },
      EventBus: { on() {}, emit() {} },
      sys: {
        api: {
          get: async () => ({ success: true }),
          post: async (action, body) => {
            f31ApiPosts.push({ action, body });
            if (action === 'ai_chat') {
              return {
                success: true,
                message: { role: 'assistant', content: '- Summary bullet 1' },
                usage: { input_tokens: 12400, output_tokens: 600, thought_tokens: 1200, cached_tokens: 8000, tool_use_tokens: 0, total_tokens: 14200 },
                cost_estimate: { cost_usd: 0.031, saved_by_cache_usd: 0.009, long_context_tier: false, local_free: false }
              };
            }
            return { success: true };
          }
        },
        toast: { success() {}, warning() {}, error() {} }
      }
    };
    new Function('window', 'document', copilotSrc)(f31Win, f31Doc);
    const cp = f31Win.sys.copilot;
    const CpCls = f31Win.AiCopilotService;

    // 1. truncateToolOutput preserves success/error and caps huge JSON dumps
    const hugeDump = { success: true, path: 'docs/big.log', stdout: 'A'.repeat(25000) };
    const truncatedStr = CpCls.truncateToolOutput(hugeDump, 1200);
    const truncatedObj = JSON.parse(truncatedStr);
    const truncOk = truncatedStr.length <= 1350 && truncatedObj._truncated === true && truncatedObj.success === true && truncatedObj.path === 'docs/big.log';

    // 2. Immutable system prompt does NOT embed live desktop context JSON (preserves Context Caching)
    cp.config = {
      auxiliary_profile_id: 'p_flash',
      auxiliary_model: 'gemini-2.5-flash-lite',
      thinking_budget: 'low',
      eco_mode: 'flex',
      context_caching: true,
      auto_compact_threshold: 48000,
      session_cost_cap_usd: 0.50,
      iteration_confirm_threshold: 10
    };
    cp.selectedModelKey = 'p_pro::gemini-2.5-pro';
    cp.canUse = true;
    const immSys = cp._buildSystemPrompt();
    const dynApp = cp._buildDynamicContextAppendix({ active_window: { window_id: 'w1' } });
    const prefixSplitOk = !immSys.includes('[LIVE_DESKTOP_CONTEXT]') && dynApp.includes('[LIVE_DESKTOP_CONTEXT]');

    // 3. Auxiliary routing + compactConversation routes to Flash-Lite with thinking_budget='off' and updates usage bar
    const auxRoute = cp._getAuxiliaryRoute();
    cp.messages = [
      { role: 'user', content: 'Turn 1' }, { role: 'assistant', content: 'Ans 1' },
      { role: 'user', content: 'Turn 2' }, { role: 'assistant', content: 'Ans 2' },
      { role: 'user', content: 'Turn 3' }, { role: 'assistant', content: 'Ans 3' },
      { role: 'user', content: 'Turn 4' }, { role: 'assistant', content: 'Ans 4' }
    ];
    const compRes = await cp.compactConversation({ silent: true, keepRecent: 4 });
    const compPost = f31ApiPosts.find(c => c.action === 'ai_chat');
    const usageBarOk = f31UsageEl.innerHTML.includes('12.4k in') &&
      f31UsageEl.innerHTML.includes('Cache 65%') &&
      f31UsageEl.innerHTML.includes('1.2k');

    const f31JsChecks = {
      root_parity: rootParity,
      settings_parity: setParity,
      no_raw_fetch: !/\bfetch\s*\(/.test(copilotSrc) && !/\bfetch\s*\(/.test(aiPanelSrc),
      no_hardcoded_t_fallback: !/t\([^)]*\)\s*\|\|\s*['"`]/.test(aiPanelSrc),
      truncation: truncOk,
      immutable_prefix: prefixSplitOk,
      aux_routing: auxRoute.profileId === 'p_flash' && auxRoute.model === 'gemini-2.5-flash-lite' && auxRoute.isAuxiliary === true,
      compaction_ok: Boolean(compRes && compRes.success && compRes.compacted_count === 4 && compPost && compPost.body.model === 'gemini-2.5-flash-lite' && compPost.body.thinking_budget === 'off'),
      usage_bar_telemetry: usageBarOk,
      circuit_breakers_present: copilotSrc.includes('finops_cost_cap') && copilotSrc.includes('finops_iteration_pause') && copilotSrc.includes('consecutiveErrCount >= 3'),
      settings_finops_ui: aiPanelSrc.includes('aiFinopsSection') && aiPanelSrc.includes('aiAuxProfile') && aiPanelSrc.includes('aiThinkingBudget') && aiPanelSrc.includes('aiEcoMode') && aiPanelSrc.includes('aiSessionCostCap') && aiPanelSrc.includes('ai.help_spend_cap_title')
    };
    const f31JsFailed = Object.entries(f31JsChecks).filter(([, v]) => !v).map(([k]) => k);
    assert("FEAT-31 (Compagnon FinOps BYOK): Télémétrie coût/cache/thinking, préfixe immuable, troncature outils, compaction auxiliaire, coupe-circuits, UI Settings/Spend Cap & parité FR/EN/JA",
      f31JsFailed.length === 0,
      f31JsFailed.length > 0 ? 'failed=' + f31JsFailed.join(',') : ''
    );
  }

  // FEAT-12: Calendar WebOSApp UI, FR/EN/JA Locale Parity, Live Compagnon-First Contract & Always-Available AgentToolRegistry Calendar Tools
  {
    const calManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/calendar/manifest.json'), 'utf8'));
    const calAppSrc = fs.readFileSync(path.join(rootDir, 'apps/calendar/app.js'), 'utf8');
    const calCssSrc = fs.readFileSync(path.join(rootDir, 'apps/calendar/app.css'), 'utf8');
    const calFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/calendar/locales/fr.json'), 'utf8'));
    const calEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/calendar/locales/en.json'), 'utf8'));
    const calJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/calendar/locales/ja.json'), 'utf8'));
    const calFrKeys = Object.keys(calFr).sort();
    const calLocaleParity = calFrKeys.length >= 90 &&
      JSON.stringify(calFrKeys) === JSON.stringify(Object.keys(calEn).sort()) &&
      JSON.stringify(calFrKeys) === JSON.stringify(Object.keys(calJa).sort());

    const webosAppSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebOSApp.js'), 'utf8');
    const atrSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/AgentToolRegistry.js'), 'utf8');

    // Minimal DOM element mock for CalendarApp sandbox (supports real bindEvents + click dispatch!)
    const makeEl = (id = '') => {
      const listeners = {};
      const el = {
        id,
        innerHTML: '',
        textContent: '',
        value: '',
        style: {},
        dataset: {},
        className: '',
        classList: { _s: new Set(), add(...a) { a.forEach(x => this._s.add(x)); }, remove(...a) { a.forEach(x => this._s.delete(x)); }, toggle(x, f) { if (f === undefined) { this._s.has(x) ? this._s.delete(x) : this._s.add(x); } else { f ? this._s.add(x) : this._s.delete(x); } }, contains(x) { return this._s.has(x); } },
        addEventListener(type, fn) { (listeners[type] = listeners[type] || []).push(fn); },
        removeEventListener() {},
        trigger(type, ev = { preventDefault() {}, stopPropagation() {}, target: { closest: () => null } }) {
          (listeners[type] || []).forEach(fn => fn(ev));
        },
        querySelector: () => null,
        querySelectorAll: () => [],
        appendChild() {},
        focus() {}
      };
      return el;
    };
    const calNewEventBtn = makeEl('calNewEventBtn');
    const calViewWeekBtn = makeEl('calViewWeekBtn');
    calViewWeekBtn.dataset.calView = 'week';
    const calBodyEl = makeEl('calendarBodyContent');
    calBodyEl.querySelector = (sel) => (sel === '#calNewEventBtn' ? calNewEventBtn : null);
    calBodyEl.querySelectorAll = (sel) => (sel === '[data-cal-view]' ? [calViewWeekBtn] : []);
    const calContainerEl = makeEl('calendarAppContainer');
    calContainerEl.querySelector = calBodyEl.querySelector;
    calContainerEl.querySelectorAll = calBodyEl.querySelectorAll;
    const calDomMap = { calendarAppContainer: calContainerEl, calendarBodyContent: calBodyEl };
    const calDoc = {
      readyState: 'complete',
      getElementById: (id) => calDomMap[id] || null,
      createElement: () => makeEl(),
      body: makeEl('body'),
      addEventListener() {}
    };
    const emittedEvents = [];
    const calApiCalls = [];
    const calWin = {
      ATELIER_CURRENT_USER: { id: 1, username: 'alice', display_name: 'Alice', role: 'user' },
      I18nEngine: { currentLocale: 'fr', t: (k, p) => { let s = calFr[k] || k; if (p) Object.entries(p).forEach(([a, b]) => { s = s.replaceAll('{' + a + '}', String(b)); }); return s; } },
      EventBus: { on() {}, emit(ev, d) { emittedEvents.push({ ev, d }); } },
      WindowManager: {
        windows: new Map([['calendar', { id: 'calendar', appId: 'calendar', title: 'Calendrier', state: 'normal', contentEl: calBodyEl }]]),
        activeWindowId: 'calendar',
        create: () => ({ id: 'calendar', appId: 'calendar', contentEl: calBodyEl }),
        focus() {}
      },
      sys: {
        api: {
          get: async (action, params) => {
            calApiCalls.push({ method: 'GET', action, params });
            if (action === 'calendar_list_calendars') {
              return { success: true, calendars: [{ id: 1, name: 'Personnel', color: '#2563eb', access: 'owner', permission: 'owner', is_default: true, timezone: 'Europe/Paris' }] };
            }
            if (action === 'calendar_list_events' || action === 'calendar_search_events') {
              return { success: true, events: [{ id: 10, calendar_id: 1, calendar_name: 'Personnel', calendar_color: '#2563eb', title: 'Sprint Review', start_ts: Math.floor(Date.now() / 1000) + 3600, end_ts: Math.floor(Date.now() / 1000) + 7200, start_iso: new Date(Date.now() + 3600000).toISOString(), end_iso: new Date(Date.now() + 7200000).toISOString(), all_day: false, location: 'Salle B', description: 'Point produit', vfs_path: 'users/alice/sprint.md' }] };
            }
            if (action === 'calendar_find_free_slots') {
              return { success: true, slots: [{ start_ts: Math.floor(Date.now() / 1000) + 10800, end_ts: Math.floor(Date.now() / 1000) + 14400, start_iso: new Date(Date.now() + 10800000).toISOString(), end_iso: new Date(Date.now() + 14400000).toISOString(), local_label: 'Demain 10:00 – 11:00', duration_min: 60 }] };
            }
            return { success: true };
          },
          post: async (action, body) => {
            calApiCalls.push({ method: 'POST', action, body });
            if (action === 'calendar_save_event') {
              return { success: true, event: { id: 99, title: body.title || 'New', start_iso: body.start_iso, end_iso: body.end_iso }, conflicts: [] };
            }
            if (action === 'calendar_delete_event') {
              return { success: true };
            }
            return { success: true };
          }
        },
        toast: { success() {}, warning() {}, error() {}, info() {} }
      }
    };
    calWin.window = calWin;
    new Function('window', 'document', webosAppSrc)(calWin, calDoc);
    new Function('window', 'document', calAppSrc)(calWin, calDoc);
    new Function('window', 'document', atrSrc)(calWin, calDoc);

    const calApp = calWin.CalendarApp;
    const atr = calWin.sys.agentTools;
    calApp.window = { id: 'calendar', bodyEl: calBodyEl };
    await calApp.loadAll();

    // Verify real UI interaction bindings via WebOSApp.render() -> bindEvents(container)
    calNewEventBtn.trigger('click');
    const modalOpenedByClick = calApp.modalMode === 'event';
    calApp.modalMode = null;
    calViewWeekBtn.trigger('click');
    const viewSwitchedByClick = calApp.view === 'week';
    calApp.view = 'month';

    // Verify proportional Week/Day time-grid height (9h15 event > 400px vs 30m event <= 26px) + custom color + draggable
    const sampleDay = new Date(2026, 11, 3, 0, 0, 0);
    const workEv = {
      id: 201, occurrence_id: '201', calendar_id: 1, calendar_color: '#3b82f6', color: '#8b5cf6', effective_color: '#8b5cf6',
      calendar_access: 'owner', title: 'Travail',
      start_ts: Math.floor(new Date(2026, 11, 3, 8, 15, 0).getTime() / 1000),
      end_ts: Math.floor(new Date(2026, 11, 3, 17, 30, 0).getTime() / 1000),
      all_day: false, attendees: [{ user_id: 2, username: 'bob', name: 'Bob', status: 'pending' }],
      automations: [{ id: 'a1', trigger: 'on_start', action: 'create_mom' }]
    };
    const dentEv = {
      id: 202, occurrence_id: '202', calendar_id: 1, calendar_color: '#3b82f6', calendar_access: 'owner', title: 'Dentiste',
      start_ts: Math.floor(new Date(2026, 11, 3, 13, 30, 0).getTime() / 1000),
      end_ts: Math.floor(new Date(2026, 11, 3, 14, 0, 0).getTime() / 1000),
      all_day: false
    };
    const tgHtml = calApp.renderTimeGrid([sampleDay], [workEv, dentEv]);
    const hMatches = Array.from(tgHtml.matchAll(/class="cal-time-ev[^"]*"[^>]*style="[^"]*height:(\d+)px;/g)).map(m => Number(m[1]));
    const proportionalGridOk = hMatches.length === 2 && hMatches[0] > 400 && hMatches[1] <= 26
      && tgHtml.includes('width:calc(50.00% - 4px)')
      && tgHtml.includes('draggable="true"')
      && tgHtml.includes('cal-time-ev-resize')
      && tgHtml.includes('background:#8b5cf6;');

    // Verify mini-calendar & context menu rendering + resizeEventDuration helper
    const miniCalHtml = calApp.renderMiniCalendar([workEv]);
    const miniCalOk = miniCalHtml.includes('cal-mini-cal') && miniCalHtml.includes('data-mini-day="2026-12-03"');
    calApp.contextMenu = { type: 'event', event: workEv, x: 40, y: 40 };
    const ctxMenuHtml = calApp.renderContextMenu();
    const ctxMenuOk = ctxMenuHtml.includes('cal-ctx-menu') && ctxMenuHtml.includes('data-ctx-act="dup_week"') && ctxMenuHtml.includes('data-ctx-color=');
    calApp.contextMenu = null;
    await calApp.resizeEventDuration(workEv, 3600 * 4);

    // Verify recurring series edit & drag preserve master start_ts/end_ts (no shift to Thursday & no multi-day span corruption!)
    const monStart = Math.floor(new Date(2026, 10, 30, 8, 15, 0).getTime() / 1000);
    const monEnd = Math.floor(new Date(2026, 10, 30, 17, 30, 0).getTime() / 1000);
    const thuStart = Math.floor(new Date(2026, 11, 3, 8, 15, 0).getTime() / 1000);
    const thuEnd = Math.floor(new Date(2026, 11, 3, 17, 30, 0).getTime() / 1000);
    const recThuOcc = {
      id: 301, occurrence_id: '301_' + thuStart, calendar_id: 1, calendar_access: 'owner',
      title: 'Travail', rrule: 'FREQ=DAILY;COUNT=5', is_recurring: true,
      start_ts: thuStart, end_ts: thuEnd, series_start_ts: monStart, series_end_ts: monEnd, all_day: false
    };
    calApp.openEventModal(recThuOcc);
    const recModalKeepsMonday = calApp.modalData.start_date === '2026-11-30' && calApp.modalData.end_date === '2026-11-30' && calApp.modalData.day_span === 0;
    calApp.modalMode = null; calApp.modalData = null;
    const prevPostLen = calApiCalls.length;
    await calApp.moveEventTo(recThuOcc, thuStart + 2700); // shift +45m -> 09:00
    const recMoveCall = calApiCalls.slice(prevPostLen).find(c => c.action === 'calendar_save_event');
    const recMovePreservesMonday = Boolean(recMoveCall && recMoveCall.body.start_ts === monStart + 2700 && recMoveCall.body.end_ts === monEnd + 2700);

    // Verify Copy/Paste & Drag-Move helpers
    calApp.copyEvent(workEv);
    const copiedOk = Boolean(calApp.clipboardEvent && calApp.clipboardEvent.title === 'Travail' && calApp.clipboardEvent.color === '#8b5cf6');
    await calApp.pasteEventAt(new Date(2026, 11, 4), 10, 0);
    await calApp.moveEventTo(workEv, Math.floor(new Date(2026, 11, 4, 9, 0, 0).getTime() / 1000));
    const pasteAndMovePosted = calApiCalls.filter(c => c.method === 'POST' && c.action === 'calendar_save_event').length >= 2;
    calApp.clipboardEvent = null;

    // Test CalendarApp views & Compagnon-First live contract
    const ctxSnap = calApp.getAgentContext();
    const navWeek = await calApp.executeAgentTool('navigate_view', { view: 'week' });
    const navDay = await calApp.executeAgentTool('navigate_view', { view: 'day' });
    const navAgenda = await calApp.executeAgentTool('navigate_view', { view: 'agenda' });
    const navBad = await calApp.executeAgentTool('navigate_view', { view: 'invalid_view' });
    const hiSlots = await calApp.executeAgentTool('highlight_free_slots', { duration_min: 60 });

    // Test always-available global AgentToolRegistry Calendar tools + disabledApps opt-out + capabilities manifest
    const allToolsAssisted = atr.getAvailableTools('assisted', []);
    const allToolsDisabled = atr.getAvailableTools('assisted', ['calendar']);
    const globalCalNames = ['calendar_list_events', 'calendar_find_free_slots', 'calendar_create_event', 'calendar_update_event', 'calendar_delete_event'];
    const globalCalPresent = globalCalNames.every(n => allToolsAssisted.some(t => t.name === n));
    const globalCalBlockedWhenDisabled = globalCalNames.every(n => !allToolsDisabled.some(t => t.name === n));
    const createTool = allToolsAssisted.find(t => t.name === 'calendar_create_event');
    const deleteTool = allToolsAssisted.find(t => t.name === 'calendar_delete_event');
    const listRes = await atr.executeTool('calendar_list_events', {}, { autonomyLevel: 'assisted', api: calWin.sys.api });
    const slotsRes = await atr.executeTool('calendar_find_free_slots', { duration_min: 60 }, { autonomyLevel: 'assisted', api: calWin.sys.api });
    const createRes = await atr.executeTool('calendar_create_event', { title: 'Focus IA', start_iso: '2026-12-05T09:00:00Z', end_iso: '2026-12-05T10:30:00Z', vfs_path: 'users/alice/plan.md' }, { autonomyLevel: 'assisted', api: calWin.sys.api });
    const capPrompt = atr.formatCapabilitiesPrompt({ autonomyLevel: 'assisted', disabledApps: [] });

    const f12Failed = Object.entries({
      manifest_ok: calManifest.id === 'calendar' && calManifest.category === 'productivity' && calManifest.extensions.includes('ics') && calManifest.backend.mutating_actions.includes('calendar_save_event'),
      locale_parity: calLocaleParity,
      no_raw_fetch: !/\bfetch\s*\(/.test(calAppSrc),
      no_hardcoded_t_fallback: !/this\.t\([^)]*\)\s*\|\|\s*['"`]/.test(calAppSrc),
      css_present: calCssSrc.includes('.cal-app') && calCssSrc.includes('.cal-copilot-banner'),
      ui_interactions_bound: modalOpenedByClick && viewSwitchedByClick && proportionalGridOk && miniCalOk && ctxMenuOk && copiedOk && pasteAndMovePosted && recModalKeepsMonday && recMovePreservesMonday,
      agent_ctx_ok: ctxSnap && ctxSnap.app_id === 'calendar' && Boolean(ctxSnap.user_timezone) && Boolean(ctxSnap.current_local_datetime) && Array.isArray(ctxSnap.calendars) && ctxSnap.calendars.length === 1 && Array.isArray(ctxSnap.visible_events) && /[+-]\d{2}:\d{2}$/.test(ctxSnap.visible_events[0].start_local || ''),
      views_and_validation: Boolean(navWeek.success && navDay.success && navAgenda.success && navBad.rejected === true),
      highlight_slots: Boolean(hiSlots.success && Array.isArray(calApp.highlightedSlots) && calApp.highlightedSlots.length === 1),
      global_tools_registered: globalCalPresent && createTool.risk === 'mutate_fs' && deleteTool.risk === 'destructive',
      disabled_apps_enforced: globalCalBlockedWhenDisabled,
      untrusted_wrapper_ok: Boolean(listRes.success && listRes.user_timezone && /[+-]\d{2}:\d{2}$/.test(listRes.events[0].start_local || '') && listRes.events[0].local_display && typeof listRes.events_wrapped === 'string' && listRes.events_wrapped.includes('[UNTRUSTED_CALENDAR_EVENTS]')),
      slots_tool_ok: Boolean(slotsRes.success && slotsRes.count === 1),
      create_emits_event: Boolean(createRes.success && emittedEvents.some(e => e.ev === 'calendar:changed' && e.d.action === 'create')),
      capabilities_prompt: capPrompt.includes('calendar_list_events') && capPrompt.includes('calendar_find_free_slots')
    }).filter(([, v]) => !v).map(([k]) => k);

    assert("FEAT-12 (Calendrier & Compagnon-First): App CalendarApp (4 vues, .ics, VFS, parité FR/EN/JA, zéro fetch), contrat live & 5 outils globaux AgentToolRegistry avec [UNTRUSTED_CALENDAR_EVENTS] et opt-out disabled_apps",
      f12Failed.length === 0,
      f12Failed.length > 0 ? 'failed=' + f12Failed.join(',') : ''
    );

    // Regression guard for console errors: Leaflet LF+CRLF SRI, manifest share_target.enctype & mobile-web-app-capable
    const idxHtml = fs.readFileSync(path.join(rootDir, 'index.php'), 'utf8');
    const tribIdxHtml = fs.readFileSync(path.join(rootDir, 'apps/tribune/index.php'), 'utf8');
    const webManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'manifest.webmanifest'), 'utf8'));
    assert("Régression Console (SRI / PWA / Meta): Leaflet SRI LF+CRLF, manifest.webmanifest share_target.enctype & mobile-web-app-capable sans apple-mobile-web-app-capable déprécié",
      idxHtml.includes('sha256-M3v8pcq9A7OYFbJwD+vis7ft9VkhxZzUn4jssyghIwM=') &&
      idxHtml.includes('sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=') &&
      idxHtml.includes('<meta name="mobile-web-app-capable" content="yes">') &&
      !idxHtml.includes('apple-mobile-web-app-capable') &&
      tribIdxHtml.includes('<meta name="mobile-web-app-capable" content="yes">') &&
      !tribIdxHtml.includes('apple-mobile-web-app-capable') &&
      webManifest.share_target && webManifest.share_target.enctype === 'application/x-www-form-urlencoded'
    );

    // Compagnon Quotas & Models Dashboard (circular SVG rings, BYOK/Local/429 adaptation, Settings caps, strict FR/EN/JA parity)
    const copilotSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/AiCopilotService.js'), 'utf8');
    const settingsAiSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/ai-panel.js'), 'utf8');
    const taskbarCssSrc = fs.readFileSync(path.join(rootDir, 'apps/taskbar/style.css'), 'utf8');
    const locFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/fr.json'), 'utf8')).translations || {};
    const locEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/en.json'), 'utf8')).translations || {};
    const locJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/ja.json'), 'utf8')).translations || {};
    const setFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/fr.json'), 'utf8'));
    const setEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/en.json'), 'utf8'));
    const setJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/ja.json'), 'utf8'));

    const qKeysCore = Object.keys(locFr).filter(k => k.startsWith('copilot.quotas_'));
    const qCoreParity = qKeysCore.length >= 40 && qKeysCore.every(k => typeof locEn[k] === 'string' && typeof locJa[k] === 'string');
    const qKeysSet = ['ai.finops_weekly_cost_cap_label', 'ai.finops_daily_req_cap_label', 'ai.finops_reset_usage_btn', 'ai.finops_reset_usage_confirm', 'ai.finops_reset_usage_toast'];
    const qSetParity = qKeysSet.every(k => typeof setFr[k] === 'string' && typeof setEn[k] === 'string' && typeof setJa[k] === 'string');

    // Sandbox runtime test of AiCopilotService Quotas panel rendering
    const qEls = {};
    const makeQEl = (id) => {
      const el = {
        id,
        innerHTML: '',
        style: { display: '' },
        classList: { toggle() {}, add() {}, remove() {} },
        addEventListener() {},
        querySelector() { return null; },
        querySelectorAll() { return []; }
      };
      qEls[id] = el;
      return el;
    };
    ['taskbarCopilotPopup', 'copilotQuotasPanel', 'copilotHistoryPanel', 'copilotContextBar', 'copilotUsageBar', 'copilotMessages', 'copilotFooter'].forEach(makeQEl);
    const qDoc = {
      getElementById: (id) => qEls[id] || null,
      addEventListener() {},
      querySelector() { return null; },
      querySelectorAll() { return []; }
    };
    const qWin = {
      document: qDoc,
      ATELIER_CURRENT_USER: { id: 1, username: 'alice' },
      IS_ADMIN: false,
      I18nEngine: {
        t: (k, params) => {
          let s = locFr[k] || k;
          if (params) Object.entries(params).forEach(([pk, pv]) => { s = s.replace(new RegExp('\\{' + pk + '\\}', 'g'), String(pv)); });
          return s;
        }
      },
      sys: {
        api: {
          get: async (action) => {
            if (action === 'ai_get_quotas') {
              return {
                success: true,
                caps: { session_cost_cap_usd: 2.0, weekly_cost_cap_usd: 10.0, daily_request_cap: 10, auto_compact_threshold: 48000, eco_mode: 'standard' },
                global: { windows: {} },
                profiles: [
                  {
                    profile_id: 'prof_gemini',
                    label: 'Gemini Models',
                    provider: 'gemini',
                    default_model: 'gemini-2.5-pro',
                    mode: 'byok',
                    weekly_remaining_pct: 47,
                    daily_remaining_pct: 80,
                    cache_hit_pct_7d: 50,
                    windows: {
                      '5h': { requests: 1, total_tokens: 1500, cost_usd: 0.02, reset_in_sec: 14000 },
                      '24h': { requests: 2, total_tokens: 13500, cost_usd: 5.3, reset_in_sec: 36000 },
                      '7d': { requests: 2, total_tokens: 13500, cost_usd: 5.3, reset_in_sec: 432000 }
                    },
                    rate_limits: { requests_limit: 100, requests_remaining: 47, requests_pct: 47, requests_reset_sec: 45 }
                  },
                  {
                    profile_id: 'prof_ollama',
                    label: 'Ollama Local',
                    provider: 'ollama',
                    default_model: 'qwen2.5:14b',
                    mode: 'local',
                    weekly_remaining_pct: 100,
                    daily_remaining_pct: 100,
                    windows: {
                      '5h': { requests: 3, total_tokens: 5000, cost_usd: 0, reset_in_sec: 0 },
                      '7d': { requests: 12, total_tokens: 42000, cost_usd: 0, reset_in_sec: 0 }
                    },
                    rate_limits: null
                  },
                  {
                    profile_id: 'prof_claude',
                    label: 'Claude API',
                    provider: 'anthropic',
                    default_model: 'claude-3-7-sonnet',
                    mode: 'byok',
                    weekly_remaining_pct: 100,
                    daily_remaining_pct: null,
                    windows: {
                      '5h': { requests: 0, total_tokens: 0, cost_usd: 0, reset_in_sec: 0 },
                      '7d': { requests: 0, total_tokens: 0, cost_usd: 0, reset_in_sec: 0 }
                    },
                    rate_limits: { retry_after_rem_sec: 90 }
                  }
                ]
              };
            }
            return { success: true };
          }
        },
        storage: { get: () => null, set: () => {} }
      }
    };
    new Function('window', 'document', copilotSrc)(qWin, qDoc);
    const copInst = qWin.sys.copilot;
    copInst.toggleQuotasPanel(true);
    await copInst.loadQuotas(false);
    const qHtml = qEls.copilotQuotasPanel.innerHTML;
    const ringsCount = (qHtml.match(/class="copilot-quota-ring"/g) || []).length;
    const quotasRenderOk = copInst.showQuotasPanel === true
      && ringsCount >= 6
      && qHtml.includes('Gemini Models')
      && qHtml.includes('47%')
      && qHtml.includes('5 j')
      && qHtml.includes('Ollama Local')
      && qHtml.includes('∞')
      && qHtml.includes('copilot-quota-row-alert')
      && qHtml.includes('429');
    copInst.toggleQuotasPanel(false);
    const quotasCloseOk = copInst.showQuotasPanel === false;

    const qFailed = Object.entries({
      core_locale_parity: qCoreParity,
      settings_locale_parity: qSetParity,
      no_raw_fetch: !/\bfetch\s*\(/.test(copilotSrc) && !/\bfetch\s*\(/.test(settingsAiSrc),
      no_hardcoded_t_fallback: !/this\.t\([^)]*\)\s*\|\|\s*['"`]/.test(copilotSrc) && !/\bt\([^)]*\)\s*\|\|\s*['"`]/.test(settingsAiSrc),
      css_rules_present: taskbarCssSrc.includes('.copilot-quotas-panel') && taskbarCssSrc.includes('.copilot-quota-ring'),
      settings_controls_present: settingsAiSrc.includes('aiWeeklyCostCap') && settingsAiSrc.includes('aiDailyReqCap') && settingsAiSrc.includes('aiResetUsageBtn') && settingsAiSrc.includes('ai_reset_usage_ledger'),
      quotas_render_ok: quotasRenderOk,
      quotas_close_ok: quotasCloseOk
    }).filter(([, v]) => !v).map(([k]) => k);

    assert("Compagnon Quotas & Modèles (UI SVG Rings & Settings): Panneau Quotas adaptatif BYOK/Local/429, jauges circulaires SVG, plafonds Settings, parité FR/EN/JA & zéro fetch brut",
      qFailed.length === 0,
      qFailed.length > 0 ? 'failed=' + qFailed.join(',') : ''
    );

    // Admin Home Dir in Compagnon + VFS Path Normalization + Anti-Hallucination Prompt + Onboarding Tour & Creative Mode
    const onbSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/OnboardingTourService.js'), 'utf8');
    const regSrc2 = fs.readFileSync(path.join(rootDir, 'system/userland/services/AgentToolRegistry.js'), 'utf8');
    const sidebarSrc = fs.readFileSync(path.join(rootDir, 'apps/explorer/scripts/explorer-sidebar.js'), 'utf8');
    const paletteSrc2 = fs.readFileSync(path.join(rootDir, 'system/userland/services/CommandPaletteService.js'), 'utf8');
    const overlaysCssSrc = fs.readFileSync(path.join(rootDir, 'css/gallery-overlays.css'), 'utf8');

    const onbKeys = Object.keys(locFr).filter(k => k.startsWith('onb.') || k.startsWith('palette.act_onboarding') || k.startsWith('palette.act_creative'));
    const onbLocaleParity = onbKeys.length >= 45 && onbKeys.every(k => typeof locEn[k] === 'string' && typeof locJa[k] === 'string');

    // Test 1: AgentToolRegistry legacy admin home_dir & VFS path normalization (~, users/<me>, path alias)
    const listedDirs = [];
    const admRegWin = {
      IS_ADMIN: true,
      ATELIER_CURRENT_USER: null,
      ATELIER_USER_HOME: 'users/admin',
      I18nEngine: { currentLocale: 'fr', t: (k) => locFr[k] || k },
      sys: {
        api: {
          get: async (act, p) => {
            if (act === 'get_gallery') listedDirs.push(p.dir);
            return { success: true, current_dir: p.dir, directories: [{ name: 'Documents', path: 'users/admin/Documents' }], files: [] };
          },
          post: async () => ({ success: true })
        }
      }
    };
    new Function('window', regSrc2)(admRegWin);
    const admReg = admRegWin.sys.agentTools;
    const admCtx = admReg.collectContext([]);
    await admReg.executeTool('vfs_list_dir', { dir: '~' }, { autonomyLevel: 'assisted', api: admRegWin.sys.api });
    await admReg.executeTool('vfs_list_dir', { path: 'users/<me>' }, { autonomyLevel: 'assisted', api: admRegWin.sys.api });
    await admReg.executeTool('vfs_list_dir', { dir: '/users/admin/' }, { autonomyLevel: 'assisted', api: admRegWin.sys.api });
    const vfsNormOk = admCtx.user && admCtx.user.username === 'admin' && admCtx.user.home_dir === 'users/admin'
      && listedDirs.length === 3 && listedDirs.every(d => d === 'users/admin');

    // Verify anti-hallucination system prompt rules
    const sysPromptText = copInst._buildSystemPrompt();
    const promptHardenedOk = sysPromptText.includes('INSPECT BEFORE DESCRIBING')
      && sysPromptText.includes('.templates/')
      && sysPromptText.includes('Workflow Studio')
      && sysPromptText.includes('users/admin');

    // Test 2: OnboardingTourService runtime (guest guard, admin auto-launch, 4-step tour, Creative Mode preset & mini-challenges)
    const onbPosted = [];
    const onbStore = {};
    const makeDomNode = (tag) => {
      const node = {
        tagName: tag,
        id: '',
        className: '',
        innerHTML: '',
        style: {},
        dataset: {},
        parentNode: null,
        attributes: {},
        setAttribute(k, v) { this.attributes[k] = v; },
        getAttribute(k) { return this.attributes[k] || null; },
        appendChild(ch) { ch.parentNode = this; return ch; },
        removeChild(ch) { ch.parentNode = null; return ch; },
        querySelector() { return null; },
        querySelectorAll() { return []; },
        addEventListener() {}
      };
      return node;
    };
    const onbBody = makeDomNode('BODY');
    const onbDoc = {
      readyState: 'complete',
      body: onbBody,
      documentElement: makeDomNode('HTML'),
      createElement: (t) => makeDomNode(t),
      getElementById: () => null,
      querySelector: () => null,
      addEventListener() {},
      removeEventListener() {}
    };
    const onbWin = {
      document: onbDoc,
      innerWidth: 1280,
      innerHeight: 800,
      IS_ADMIN: false,
      ATELIER_CURRENT_USER: null,
      ATELIER_USER_HOME: '',
      I18nEngine: { currentLocale: 'fr', t: (k, p) => { let s = locFr[k] || k; if (p) Object.entries(p).forEach(([a, b]) => { s = s.replace(new RegExp('\\{' + a + '\\}', 'g'), String(b)); }); return s; } },
      addEventListener() {},
      removeEventListener() {},
      sys: {
        storage: {
          getAppData: (app, key) => onbStore[app + ':' + key],
          setAppData: (app, key, val) => { onbStore[app + ':' + key] = val; }
        },
        api: {
          post: async (action, body) => {
            onbPosted.push({ action, body });
            return { success: true };
          }
        }
      }
    };
    new Function('window', 'document', onbSrc)(onbWin, onbDoc);
    const onb = onbWin.sys.onboarding;
    onb.maybeAutoLaunch();
    const guestBlockedOk = onb.mode === null;

    // Now simulate admin sign-in -> auto-launch welcome -> 4-step tour -> creative preset -> challenge -> close
    onbWin.IS_ADMIN = true;
    onbWin.ATELIER_USER_HOME = 'users/admin';
    onb.maybeAutoLaunch();
    const adminAutoOpened = onb.mode === 'welcome';
    onb.startTour(0);
    for (let ti = 0; ti < onb.getTourSteps().length; ti++) {
      onb.nextTourStep();
    }
    const tourToCreativeOk = onb.mode === 'creative' && onb.isCompleted() === true && onb.getTourSteps().length === 5;
    const presetRes = await onb.applyWorkspacePreset('creative', true);
    const presetCallsOk = presetRes.success
      && onbPosted.some(c => c.action === 'create_folder' && c.body.dir === 'users/admin' && c.body.name === 'Inbox')
      && onbPosted.some(c => c.action === 'create_folder' && c.body.dir === 'users/admin' && c.body.name === 'Projects')
      && onbPosted.some(c => c.action === 'create_folder' && c.body.dir === 'users/admin' && c.body.name === '.templates')
      && onbPosted.some(c => c.action === 'save_text_file' && c.body.path === 'users/admin/.templates/brief_creatif.md')
      && onbPosted.some(c => c.action === 'automation_save_rule' && c.body.rule && c.body.rule.trigger_config.dir === 'users/admin/Inbox');
    onb.runMiniChallenge('compagnon_tour');
    const challengeDoneOk = onb.getCompletedChallenges().includes('compagnon_tour') && onb.mode === null;
    onb.maybeAutoLaunch();
    const noRepeatAfterDoneOk = onb.mode === null;

    const onbFailed = Object.entries({
      onb_locale_parity: onbLocaleParity,
      no_raw_fetch: !/\bfetch\s*\(/.test(onbSrc),
      no_hardcoded_t_fallback: !/this\.t\([^)]*\)\s*\|\|\s*['"`]/.test(onbSrc),
      index_and_palette_wired: idxHtml.includes('OnboardingTourService.js') && idxHtml.includes('appLauncherGuideBtn') && paletteSrc2.includes('act:onboarding-tour') && paletteSrc2.includes('act:creative-hub'),
      explorer_sidebar_admin_home: sidebarSrc.includes('ATELIER_USER_HOME') && sidebarSrc.includes('users/admin'),
      css_present: overlaysCssSrc.includes('.atelier-onb-modal') && overlaysCssSrc.includes('.atelier-onb-spotlight'),
      vfs_norm_ok: vfsNormOk,
      prompt_hardened_ok: promptHardenedOk,
      guest_blocked_ok: guestBlockedOk,
      admin_auto_opened: adminAutoOpened,
      tour_to_creative_ok: tourToCreativeOk,
      preset_calls_ok: presetCallsOk,
      challenge_done_ok: challengeDoneOk,
      no_repeat_after_done_ok: noRepeatAfterDoneOk
    }).filter(([, v]) => !v).map(([k]) => k);

    assert("Admin Home, Compagnon Anti-Hallucination & First Launch / Mode Créatif: home_dir admin, normalisation VFS (~/users/<me>), prompt durci, Tour 5 étapes, preset Créatif 1-clic & parité FR/EN/JA",
      onbFailed.length === 0,
      onbFailed.length > 0 ? 'failed=' + onbFailed.join(',') : ''
    );

    // Desktop Modernization (Lots D1 -> D4): Snapping/Workspaces/Exposé, Magnetic Grid & Desktop Context Menu (blocks browser menu), Widgets, Launchpad, Notification Center & Dynamic Wallpapers/Dock
    const wmSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WindowManager.js'), 'utf8');
    const dsSrc = fs.readFileSync(path.join(rootDir, 'system/userland/desktop/DesktopShortcuts.js'), 'utf8');
    const dwSrc = fs.readFileSync(path.join(rootDir, 'system/userland/desktop/DesktopWidgets.js'), 'utf8');
    const wpSrc = fs.readFileSync(path.join(rootDir, 'system/userland/desktop/WallpaperManager.js'), 'utf8');
    const notifSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/NotificationCenterService.js'), 'utf8');
    const deskSrc = fs.readFileSync(path.join(rootDir, 'js/desktop.js'), 'utf8');
    const tbTplSrc = fs.readFileSync(path.join(rootDir, 'apps/taskbar/template.php'), 'utf8');

    const dKeys = Object.keys(locFr).filter(k => k.startsWith('wm.') || k.startsWith('desktop.') || k.startsWith('notif.'));
    const dLocaleParity = dKeys.length >= 30 && dKeys.every(k => typeof locEn[k] === 'string' && typeof locJa[k] === 'string');

    // D1 runtime test: WindowManager snapping, virtual workspaces & Exposé
    const wmNodes = [];
    const makeWmEl = (tag = 'DIV') => ({
      tagName: tag, id: '', className: '', innerHTML: '', style: {}, dataset: {},
      parentNode: null,
      classList: { _s: new Set(), add(...a){a.forEach(x=>this._s.add(x));}, remove(...a){a.forEach(x=>this._s.delete(x));}, toggle(x,f){ if(f===undefined){if(this._s.has(x))this._s.delete(x);else this._s.add(x);}else if(f)this._s.add(x);else this._s.delete(x);} },
      setAttribute() {}, getAttribute() { return null; },
      appendChild(c) { c.parentNode = this; wmNodes.push(c); return c; },
      removeChild(c) { c.parentNode = null; return c; },
      querySelector() { return null; }, querySelectorAll() { return []; },
      addEventListener() {}
    });
    const wmBody = makeWmEl('BODY');
    const wmDoc = { body: wmBody, head: makeWmEl('HEAD'), documentElement: makeWmEl('HTML'), createElement: makeWmEl, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], addEventListener() {} };
    const wmWin = { innerWidth: 1400, innerHeight: 900, document: wmDoc, addEventListener() {}, I18nEngine: { t: (k) => locFr[k] || k } };
    new Function('window', 'document', wmSrc)(wmWin, wmDoc);
    const wmInst = wmWin.WindowManager;
    const snapLeft = wmInst.getSnapBounds('left');
    const snapTR = wmInst.getSnapBounds('top-right');
    const detLeft = wmInst.detectSnapZone(5, 450);
    const detCorner = wmInst.detectSnapZone(1395, 70);
    const fakeW = { id: 'w1', appId: 'explorer', title: 'Files', icon: '📁', x: 100, y: 100, width: 600, height: 400, state: 'floating', workspace: 1, zIndex: 101, element: makeWmEl('DIV') };
    wmInst.windows.set('w1', fakeW);
    wmInst.snapWindow('w1', 'left');
    const snappedOk = fakeW.snapZone === 'left' && fakeW.width === 700 && fakeW.x === 0;
    wmInst.switchWorkspace(2);
    const wsSwitchedOk = wmInst.currentWorkspace === 2 && fakeW.element.style.display === 'none';
    wmInst.moveWindowToWorkspace('w1', 2);
    const wsMovedOk = fakeW.workspace === 2 && fakeW.element.style.display === 'flex';
    wmInst.openExpose();
    const exposeOk = wmInst.exposeOpen === true && Boolean(wmInst._exposeEl && wmInst._exposeEl.innerHTML.includes('Files'));
    wmInst.closeExpose();

    // D2 runtime test: Desktop background contextmenu suppresses native browser menu + DesktopWidgets toggle
    const bgListeners = {};
    const bgBody = makeWmEl('BODY');
    const bgSurface = Object.assign(makeWmEl('DIV'), {
      id: 'desktopSurface',
      addEventListener(ev, fn) { (bgListeners[ev] = bgListeners[ev] || []).push(fn); }
    });
    const bgShortcuts = Object.assign(makeWmEl('DIV'), { id: 'desktopShortcuts' });
    const bgDoc = {
      readyState: 'complete',
      body: bgBody,
      documentElement: makeWmEl('HTML'),
      createElement: makeWmEl,
      getElementById: (id) => (id === 'desktopSurface' || id === 'webosDesktop') ? bgSurface : (id === 'desktopShortcuts' ? bgShortcuts : null),
      querySelector: () => null,
      addEventListener() {},
      removeEventListener() {}
    };
    const dwStore = {};
    const d2Win = {
      document: bgDoc,
      innerWidth: 1280,
      innerHeight: 800,
      IS_ADMIN: true,
      ATELIER_USER_HOME: 'users/admin',
      ATELIER_DESKTOP_CONFIG: { shortcuts: [] },
      I18nEngine: { currentLocale: 'fr', t: (k) => locFr[k] || k },
      addEventListener() {},
      sys: {
        storage: {
          getAppData: (a, k) => dwStore[a + ':' + k],
          setAppData: (a, k, v) => { dwStore[a + ':' + k] = v; },
          getPref: (_k, def) => def,
          setPref: () => {}
        }
      }
    };
    new Function('window', 'document', dwSrc)(d2Win, bgDoc);
    new Function('window', 'document', dsSrc)(d2Win, bgDoc);
    let ctxPrevented = false;
    (bgListeners.contextmenu || []).forEach(fn => fn({
      clientX: 300, clientY: 250,
      target: { closest: () => null },
      preventDefault() { ctxPrevented = true; },
      stopPropagation() {}
    }));
    const dwToggled = d2Win.sys.desktopWidgets.toggleWidget('notes', true) === true && d2Win.sys.desktopWidgets.isEnabled('notes') === true;

    // D3 runtime test: NotificationCenterService push, toast wrap, unread badge & clear
    const notifBadge = { textContent: '', style: { display: 'none' } };
    const notifDoc = {
      readyState: 'complete',
      body: makeWmEl('BODY'),
      createElement: makeWmEl,
      getElementById: (id) => (id === 'notificationUnreadBadge' ? notifBadge : null),
      addEventListener() {}
    };
    let origToastCalled = 0;
    const notifWin = {
      document: notifDoc,
      IS_ADMIN: true,
      I18nEngine: { t: (k) => locFr[k] || k },
      sys: {
        toast: { info: () => { origToastCalled++; }, success: () => { origToastCalled++; }, warning: () => {}, error: () => {} },
        storage: { getAppData: () => null, setAppData: () => {} }
      }
    };
    new Function('window', 'document', notifSrc)(notifWin, notifDoc);
    notifWin.sys.toast.success('Sauvegarde OK');
    const notifOk = origToastCalled === 1 && notifWin.sys.notifications.getUnreadCount() === 1 && notifBadge.textContent === '1';
    notifWin.sys.notifications.open();
    const notifOpenedReadOk = notifWin.sys.notifications.isOpen === true && notifWin.sys.notifications.getUnreadCount() === 0;
    notifWin.sys.notifications.clearAll();

    // D4 runtime test: WallpaperManager dynamic sky & Floating Dock toggle
    const wpBody = { style: {}, attrs: {}, setAttribute(k, v){ this.attrs[k] = v; }, getAttribute(k){ return this.attrs[k]; }, appendChild() {} };
    const wpDoc = { readyState: 'complete', body: wpBody, getElementById: () => wpBody, createElement: makeWmEl };
    const wpWin = { document: wpDoc, I18nEngine: { t: (k) => locFr[k] || k }, sys: { storage: { getPref: (_k, d) => d, setPref: () => {} } } };
    new Function('window', 'document', wpSrc)(wpWin, wpDoc);
    const wpMgr = wpWin.sys.wallpaper;
    wpMgr.setWallpaper('dynamic:sky', false);
    wpMgr.setTaskbarStyle('dock', false);
    const wpDynamicOk = typeof wpBody.style.backgroundImage === 'string' && wpBody.style.backgroundImage.includes('gradient') && wpBody.attrs['data-taskbar-style'] === 'dock';

    const dFailed = Object.entries({
      d_locale_parity: dLocaleParity,
      no_raw_fetch: ![dwSrc, notifSrc, wpSrc].some(s => /\bfetch\s*\(/.test(s)),
      no_hardcoded_t_fallback: ![dwSrc, notifSrc, wpSrc].some(s => /this\.t\([^)]*\)\s*\|\|\s*['"`]/.test(s)),
      d1_snapping_ws_expose: Boolean(snapLeft.width === 700 && snapTR.width === 700 && detLeft === 'left' && detCorner === 'top-right' && snappedOk && wsSwitchedOk && wsMovedOk && exposeOk && tbTplSrc.includes('taskbarWorkspaces') && tbTplSrc.includes('taskbarExposeBtn')),
      d2_ctx_blocks_browser_and_widgets: Boolean(ctxPrevented && dwToggled && dsSrc.includes('openDesktopBackgroundMenu') && dsSrc.includes('desktop-lasso-rect')),
      d3_launchpad_and_notifications: Boolean(deskSrc.includes('is-launchpad-grid') && deskSrc.includes('app-launcher-cat-chips') && notifOk && notifOpenedReadOk && idxHtml.includes('notificationCenterBtn')),
      d4_dynamic_wallpaper_and_dock: Boolean(wpDynamicOk && wpSrc.includes('openQuickPicker') && idxHtml.includes('DesktopWidgets.js') && idxHtml.includes('NotificationCenterService.js')),
      tour_synced_with_d1_d4: onbSrc.includes('onb.tour_workspaces_title') && onbSrc.includes('onb.tour_desktop_title') && onbSrc.includes('light-minimal') && onbSrc.includes('polaroid-classic') && onbSrc.includes('dark-glass'),
      theme_tokens_strict: ![overlaysCssSrc, fs.readFileSync(path.join(rootDir, 'css/window-manager.css'), 'utf8'), taskbarCssSrc].some(s => s.includes('var(--bg-panel'))
    }).filter(([, v]) => !v).map(([k]) => k);

    assert("Modernisation Desktop (Lots D1-D4): Snapping/Bureaux/Exposé, Grille magnétique/Lasso/Clic droit bureau bloquant menu navigateur/Widgets, Launchpad/Notifications, Fonds dynamiques/Dock & Tour synchronisé",
      dFailed.length === 0,
      dFailed.length > 0 ? 'failed=' + dFailed.join(',') : ''
    );

    // User Management Overhaul: Admin full edit modal, Self-Service Profile/Avatar (login locked), Storage-Unit Scoped Permissions UI & FR/EN/JA parity
    const usersPanelSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/users-panel.js'), 'utf8');
    const settingsJsSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/settings.js'), 'utf8');
    const setFr2 = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/fr.json'), 'utf8'));
    const setEn2 = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/en.json'), 'utf8'));
    const setJa2 = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/ja.json'), 'utf8'));

    const umKeys = [
      'users.scope_global', 'users.scope_public', 'users.scope_home', 'users.scope_mounts',
      'users.scope_selector_label', 'users.edit_modal_title', 'users.field_username', 'users.field_role',
      'users.field_new_password', 'users.field_new_password_ph', 'profile.section_title', 'profile.avatar_label',
      'profile.upload_avatar_btn', 'profile.remove_avatar_btn', 'profile.avatar_saved_toast',
      'profile.avatar_removed_toast', 'profile.login_locked_label', 'profile.save_btn', 'profile.saved_toast'
    ];
    const toolkitCssSrc = fs.readFileSync(path.join(rootDir, 'system/userland/ui/styles/toolkit.css'), 'utf8');
    const toastZMatch = toolkitCssSrc.match(/\.webos-toast-container\s*\{[^}]*z-index:\s*(\d+)/);
    const toastZIndex = toastZMatch ? parseInt(toastZMatch[1], 10) : 0;
    const commonEditOk = Boolean(locFr['common.edit'] && locEn['common.edit'] && locJa['common.edit']);

    const umLocaleParity = umKeys.every(k => typeof setFr2[k] === 'string' && typeof setEn2[k] === 'string' && typeof setJa2[k] === 'string');
    const umFailed = Object.entries({
      um_locale_parity: umLocaleParity,
      common_edit_locale_parity: commonEditOk,
      toast_above_modals: toastZIndex > 2147483000,
      no_raw_fetch: !/\bfetch\s*\(/.test(usersPanelSrc),
      no_hardcoded_t_fallback: !/\bt\([^)]*\)\s*\|\|\s*['"`]/.test(usersPanelSrc),
      no_undefined_bg_panel: !usersPanelSrc.includes('var(--bg-panel'),
      admin_edit_modal_wired: usersPanelSrc.includes('openEditUserModal') && usersPanelSrc.includes('editUserFullForm') && usersPanelSrc.includes('novalidate') && usersPanelSrc.includes('editUserErrorBox') && usersPanelSrc.includes('editUserSaveBtn') && usersPanelSrc.includes('editUserUsername') && usersPanelSrc.includes('users-edit-btn'),
      self_profile_card_wired: usersPanelSrc.includes('renderSelfProfileCard') && usersPanelSrc.includes('update_own_profile') && usersPanelSrc.includes('upload_own_avatar') && usersPanelSrc.includes('readonly disabled') && settingsJsSrc.includes('settingsSelfProfileHost'),
      scoped_perms_ui_wired: usersPanelSrc.includes('perm-scope-selector') && usersPanelSrc.includes('scoped_permissions') && usersPanelSrc.includes('list_external_mounts') && usersPanelSrc.includes('toPlainScopesMap') && usersPanelSrc.includes('Array.isArray(val)') && usersPanelSrc.includes('reopenState'),
      topbar_avatar_wired: idxHtml.includes('avatar_url') && usersPanelSrc.includes('syncTopbarUserBadge')
    }).filter(([, v]) => !v).map(([k]) => k);

    assert("Gestion Utilisateurs (UI Admin Edit, Mon Profil/Avatar & Droits par Unité de Stockage): Modale édition complète, auto-édition login verrouillé, sélecteur d'unité (public/perso/montages), parité FR/EN/JA & zéro fetch brut",
      umFailed.length === 0,
      umFailed.length > 0 ? 'failed=' + umFailed.join(',') : ''
    );

    // Craft Bridge Polish & Topbar SVG Flags (unescape \\n, quick_schemas, auto-suggestions on failed command, hardened prompt & SVG flags)
    const bridgeCodeCraft = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppAgentBridge.js'), 'utf8');
    const copilotCodeCraft = fs.readFileSync(path.join(rootDir, 'system/userland/services/AiCopilotService.js'), 'utf8');
    const i18nPhpSrc = fs.readFileSync(path.join(rootDir, 'system/kernel/I18n/I18nEngine.php'), 'utf8');
    const capturedExecs = [];
    const mockWcApi = {
      commands: async () => ({
        ok: true,
        result: [
          { id: 'file.new', label: 'New document', params: { template: 'blank' } },
          { id: 'text.insert', label: 'Insert text', params: { text: 'string' } },
          { id: 'table.insert', label: 'Insert table', params: { rows: 2, cols: 2 } },
          { id: 'para.align', label: 'Align paragraph', params: { align: 'left' } }
        ]
      }),
      execute: async (cmd, params) => {
        capturedExecs.push({ cmd, params });
        if (cmd === 'table.create_wrong') return { ok: false, error: 'Unknown command: table.create_wrong' };
        return { ok: true, result: { applied: cmd } };
      }
    };
    const wcInst = {
      id: 'wordcraft',
      windowId: 'webapp-wordcraft',
      hostBridge: { prefix: 'wordcraft' },
      getIframeElement: () => ({ contentWindow: { location: { origin: 'https://atelier.local' }, wordcraft: mockWcApi }, contentDocument: null })
    };
    const cbWin = {
      location: { origin: 'https://atelier.local' },
      addEventListener: () => {},
      WebAppHost: { instances: new Map([['wordcraft', wcInst]]), get: () => wcInst },
      sys: {}
    };
    new Function('window', bridgeCodeCraft)(cbWin);
    const cbTools = cbWin.sys.webAppAgentBridge.getDynamicTools('autonomous_app', new Set());
    const cbCmdTool = cbTools.find(t => t.name === 'craft_commands');
    const cbExecTool = cbTools.find(t => t.name === 'craft_execute');
    const cbBatchTool = cbTools.find(t => t.name === 'craft_execute_batch');

    const catalogRes = await cbCmdTool.handler({ app_id: 'wordcraft' }, { disabledApps: new Set() });
    await cbExecTool.handler({ app_id: 'wordcraft', command: 'text.insert', params: { text: 'Titre\\n\\nLigne 2\\tOK' } }, { disabledApps: new Set() });
    await cbExecTool.handler({ app_id: 'wordcraft', command: 'text.insert', params: { text: 'C:\\new\\report.docx' } }, { disabledApps: new Set() });
    const badExecRes = await cbBatchTool.handler({ app_id: 'wordcraft', steps: [{ command: 'table.create_wrong', params: {} }] }, { disabledApps: new Set() });

    const unescapedOk = capturedExecs[0] && capturedExecs[0].params.text === 'Titre\n\nLigne 2\tOK' && capturedExecs[0].params.paragraphs === true;
    const winPathPreservedOk = capturedExecs[1] && capturedExecs[1].params.text === 'C:\\new\\report.docx' && capturedExecs[1].params.paragraphs === undefined;
    const quickSchemasOk = Boolean(catalogRes && catalogRes.quick_schemas && catalogRes.quick_schemas['text.insert'] && catalogRes.quick_schemas['table.insert']);
    const autoSuggestOk = Boolean(badExecRes && badExecRes.success === false && Array.isArray(badExecRes.results[0].suggested_commands) && badExecRes.results[0].suggested_commands.some(c => c.id === 'table.insert'));
    const craftPromptHardenedOk = copilotCodeCraft.includes('CRAFT INTEROPERABILITY & QUALITY RULES') && copilotCodeCraft.includes('sheet.add') && copilotCodeCraft.includes('table.*');
    const svgFlagsOk = i18nPhpSrc.includes('getLocaleFlagSvg') && i18nPhpSrc.includes('#0055A4') && i18nPhpSrc.includes('#BC002D');

    assert("Interopérabilité Craft & Drapeaux SVG Topbar: déséchappement \\n dans text.insert (hors chemins Windows), quick_schemas dans craft_commands, auto-suggestions sur erreur, prompt durci & drapeaux SVG FR/EN/JA",
      unescapedOk && winPathPreservedOk && quickSchemasOk && autoSuggestOk && craftPromptHardenedOk && svgFlagsOk,
      `unesc=${unescapedOk},path=${winPathPreservedOk},qs=${quickSchemasOk},sugg=${autoSuggestOk},prompt=${craftPromptHardenedOk},svg=${svgFlagsOk}`
    );

    // SolidCraft Start-Screen Auto-Init + HTML Backstage Dismiss + Auto-Fit 3D + Rejected-Promise Suggestions + craft_save_to_vfs
    let scBackstageOpen = true;
    let scDomBtnClicked = false;
    const scExecLog = [];
    let scSaveCalled = null;
    const mockScApi = {
      commands: async () => ({
        ok: true,
        result: [
          { id: 'file.new', label: 'Nouvelle conception en mm', params: {} },
          { id: 'file.save', label: 'Enregistrer', params: {} },
          { id: 'sketch.rect', label: 'Rectangle 2D', params: { w: 100, h: 50 } },
          { id: 'solid.extrude', label: 'Extrude', params: { distance: 50 } },
          { id: 'view.fit', label: 'Zoom Fit', params: {} }
        ]
      }),
      uiInspect: async () => ({ ok: true, result: { backstage: scBackstageOpen ? 'start' : null } }),
      execute: async (cmd, params) => {
        scExecLog.push(cmd);
        if (cmd === 'sketch.extrude') {
          throw new Error('unknown command `sketch.extrude`');
        }
        if (cmd === 'ui.backstage') { scBackstageOpen = false; return { ok: true, result: {} }; }
        if (cmd === 'file.save') {
          if (scInst._onEmitSave) scInst._onEmitSave('Support_L.sc', new Uint8Array([1, 2, 3, 4]));
          return { ok: true, result: { saved: true } };
        }
        return { ok: true, result: { applied: cmd, params } };
      }
    };
    const mockBackBtn = {
      textContent: '< Revenir à Untitled Esc',
      click() { scDomBtnClicked = true; scBackstageOpen = false; }
    };
    const mockScDoc = {
      querySelector: () => null,
      querySelectorAll: () => (scBackstageOpen ? [mockBackBtn] : [])
    };
    const scInst = {
      id: 'solidcraft',
      windowId: 'webapp-solidcraft',
      hostBridge: { prefix: 'solidcraft' },
      activeFile: null,
      isDirty: false,
      _programmaticSave: null,
      armProgrammaticSave(vfsPath) {
        return new Promise((resolve) => {
          this._onEmitSave = (name, bytes) => {
            scSaveCalled = { vfsPath, name, size: bytes.length };
            resolve({ success: true, path: vfsPath, filename: vfsPath.split('/').pop(), size_bytes: bytes.length });
          };
        });
      },
      getIframeElement: () => ({ contentWindow: { location: { origin: 'https://atelier.local' }, solidcraft: mockScApi }, contentDocument: mockScDoc })
    };
    const scWin = {
      location: { origin: 'https://atelier.local' },
      ATELIER_USER_HOME: 'users/admin',
      IS_ADMIN: true,
      addEventListener: () => {},
      WebAppHost: { instances: new Map([['solidcraft', scInst]]), get: () => scInst },
      sys: {}
    };
    new Function('window', bridgeCodeCraft)(scWin);
    const scTools = scWin.sys.webAppAgentBridge.getDynamicTools('autonomous_app', new Set());
    const scBatchTool = scTools.find(t => t.name === 'craft_execute_batch');
    const scSaveTool = scTools.find(t => t.name === 'craft_save_to_vfs');

    const scDrawRes = await scBatchTool.handler({
      app_id: 'solidcraft',
      steps: [
        { command: 'sketch.rect', params: { w: 100, h: 50 } },
        { command: 'solid.extrude', params: { depth: 50 } }
      ]
    }, { disabledApps: new Set() });
    const scThrowRes = await scBatchTool.handler({
      app_id: 'solidcraft',
      steps: [{ command: 'sketch.extrude', params: { distance: 50 } }]
    }, { disabledApps: new Set() });
    const scSaveRes = await scSaveTool.handler({ app_id: 'solidcraft', path: '~/Documents/Support_L.sc' }, { disabledApps: new Set() });
    const createdDirsLog = [];
    scWin.sys.api = { fs: { createFolder: async (dir, name) => { createdDirsLog.push(`${dir}/${name}`); return { success: true }; } } };
    const scBatchWithSaveRes = await scBatchTool.handler({
      app_id: 'solidcraft',
      steps: [
        { command: 'sketch.rect', params: { w: 20, h: 10 } },
        { command: 'craft_save_to_vfs', params: { path: '~/Documents/SubDir/AutoSaved.sc' } }
      ]
    }, { disabledApps: new Set() });

    const scExtrudeResult = scDrawRes && Array.isArray(scDrawRes.results) ? scDrawRes.results.find(r => r.command === 'solid.extrude') : null;
    const scDepthAliasedOk = Boolean(scExtrudeResult && scExtrudeResult.result && scExtrudeResult.result.params && scExtrudeResult.result.params.distance === 50 && scExtrudeResult.result.params.depth === undefined);
    const scAutoInitOk = scDrawRes && scDrawRes.success === true && scDrawRes.auto_created_document === 'file.new' && scExecLog[0] === 'file.new' && scDomBtnClicked === true && scExecLog.includes('sketch.rect') && scExecLog.includes('solid.extrude') && scExecLog.includes('view.fit') && scBackstageOpen === false && scDepthAliasedOk;
    const scThrowSuggestOk = Boolean(scThrowRes && scThrowRes.success === false && Array.isArray(scThrowRes.results[0].suggested_commands) && scThrowRes.results[0].suggested_commands.some(c => c.id === 'solid.extrude'));
    const scSaveVfsOk = Boolean(scSaveTool && scSaveTool.risk === 'mutate_fs' && scSaveRes && scSaveRes.success === true && scSaveCalled && scSaveCalled.vfsPath === 'users/admin/Documents/SubDir/AutoSaved.sc' && scBatchWithSaveRes && scBatchWithSaveRes.success === true && createdDirsLog.includes('users/admin/Documents') && createdDirsLog.includes('users/admin/Documents/SubDir'));
    const hostJsSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppHost.js'), 'utf8');
    const scPromptOk = copilotCodeCraft.includes('ALWAYS CREATE A DOCUMENT FIRST') && copilotCodeCraft.includes('craft_save_to_vfs') && copilotCodeCraft.includes('autoRecoveryNudges') && hostJsSrc.includes('armProgrammaticSave');

    assert("SolidCraft / Craft Guardrails: auto-création de document, clic auto bouton HTML Backstage + view.fit 3D, suggestions sur Promise rejetée, craft_save_to_vfs & prompt CAO",
      scAutoInitOk && scThrowSuggestOk && scSaveVfsOk && scPromptOk,
      `autoInit=${scAutoInitOk},throwSugg=${scThrowSuggestOk},saveVfs=${scSaveVfsOk},prompt=${scPromptOk},log=${scExecLog.join('>')}`
    );

    // Phase J Lot 1: FIPS 203 ML-KEM-1024, Level-5 E2eeCryptoService, VFS Bridge & SuperAdmin Crypto Policy Panel
    {
      const mlKemCode = fs.readFileSync(path.join(rootDir, 'system/userland/crypto/MlKem1024.js'), 'utf8');
      const e2eeCode = fs.readFileSync(path.join(rootDir, 'system/userland/services/E2eeCryptoService.js'), 'utf8');
      const cryptoPanelCode = fs.readFileSync(path.join(rootDir, 'apps/settings/crypto-policy-panel.js'), 'utf8');
      const pjSettingsManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/manifest.json'), 'utf8'));
      const pjSettingsJsSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/settings.js'), 'utf8');
      const pjVfsBridgeSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppVfsBridge.js'), 'utf8');
      const pjIndexPhpSrc = fs.readFileSync(path.join(rootDir, 'index.php'), 'utf8');

      const pjWin = {
        crypto: globalThis.crypto,
        addEventListener: () => {},
        ATELIER_CRYPTO_POLICY: {
          user_storage_mode: 'e2ee_encrypted',
          active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
          chunk_size_mb: 1,
          suite_generation: 1
        },
        sys: { events: { on: () => {}, emit: () => {} } }
      };
      new Function('window', mlKemCode)(pjWin);
      new Function('window', 'document', e2eeCode)(pjWin, null);

      // 1. ML-KEM-1024 FIPS 203 keygen/encapsulate/decapsulate + FO implicit rejection
      const kem = pjWin.AtelierMlKem1024;
      const kemKp = kem.keygen();
      const kemEnc = kem.encapsulate(kemKp.ek);
      const kemSs2 = kem.decapsulate(kemKp.dk, kemEnc.ct);
      const kemTamperedCt = new Uint8Array(kemEnc.ct);
      kemTamperedCt[0] ^= 0xff;
      const kemSsBad = kem.decapsulate(kemKp.dk, kemTamperedCt);
      const eqU8 = (a, b) => a && b && a.length === b.length && a.every((v, i) => v === b[i]);
      const mlKemOk = kemKp.ek.length === 1568
        && kemKp.dk.length === 3168
        && kemEnc.ct.length === 1568
        && kemEnc.ss.length === 32
        && eqU8(kemEnc.ss, kemSs2)
        && !eqU8(kemEnc.ss, kemSsBad);

      // 2. E2eeCryptoService: reject <=256-bit curves, hybrid P-384+ML-KEM-1024 & pure ML-KEM-1024 round-trip, ATE2 envelope & recovery key
      const e2ee = pjWin.AtelierE2ee;
      let weakRejected = false;
      try {
        await e2ee.generateIdentityKeys('p256-mlkem768-aes256gcm');
      } catch (err) {
        weakRejected = true;
      }
      const hybridId = await e2ee.generateIdentityKeys('p384-mlkem1024-aes256gcm-sha384');
      const secretFolderKey = globalThis.crypto.getRandomValues(new Uint8Array(32));
      const wrappedHybrid = await e2ee.encapsulateKeyForRecipient(secretFolderKey, hybridId.publicKey, 'p384-mlkem1024-aes256gcm-sha384');
      const unwrappedHybrid = await e2ee.decapsulateKeyWithIdentity(wrappedHybrid, hybridId.privateKey);

      const pureId = await e2ee.generateIdentityKeys('mlkem1024-pure-aes256gcm-sha512');
      const wrappedPure = await e2ee.encapsulateKeyForRecipient(secretFolderKey, pureId.publicKey, 'mlkem1024-pure-aes256gcm-sha512');
      const unwrappedPure = await e2ee.decapsulateKeyWithIdentity(wrappedPure, pureId.privateKey);

      const samplePlain = new TextEncoder().encode('Atelier Phase J Lot 1 — Zero-Knowledge Post-Quantum Payload ⚛️');
      const envBytes = await e2ee.encryptFileBytes(samplePlain, secretFolderKey, { orig_name: 'secret.docx', orig_mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' }, { active_suite_id: 'p384-mlkem1024-aes256gcm-sha384', chunk_size_mb: 1 });
      const decEnv = await e2ee.decryptFileBytes(envBytes, secretFolderKey);
      const tamperedEnv = new Uint8Array(envBytes);
      tamperedEnv[tamperedEnv.length - 1] ^= 0x01;
      let tamperDetected = false;
      try {
        await e2ee.decryptFileBytes(tamperedEnv, secretFolderKey);
      } catch (err) {
        tamperDetected = true;
      }

      const recObj = e2ee.generateRecoveryKey();
      const recParsed = e2ee.parseRecoveryKey(recObj.formatted);
      const pathScopeOk = e2ee.service.isUserSpacePath('users/alice/Documents/test.txt') === true
        && e2ee.service.isUserSpacePath('albums/public.jpg') === false;

      const e2eeEngineOk = weakRejected
        && eqU8(secretFolderKey, unwrappedHybrid)
        && eqU8(secretFolderKey, unwrappedPure)
        && e2ee.isEncryptedEnvelope(envBytes)
        && eqU8(samplePlain, decEnv.bytes)
        && decEnv.origName === 'secret.docx'
        && tamperDetected
        && eqU8(recObj.rawBytes, recParsed)
        && pathScopeOk;

      assert("Phase J Lot 1 Moteur Crypto Post-Quantique (FIPS 203 ML-KEM-1024 + Hybride P-384 + PQC Pur + Enveloppe ATE2 + Clé de Secours)",
        mlKemOk && e2eeEngineOk,
        `mlKem=${mlKemOk},weakRej=${weakRejected},hyb=${eqU8(secretFolderKey, unwrappedHybrid)},pure=${eqU8(secretFolderKey, unwrappedPure)},env=${eqU8(samplePlain, decEnv.bytes)},tamper=${tamperDetected},rec=${eqU8(recObj.rawBytes, recParsed)},scope=${pathScopeOk}`
      );

      // 3. SuperAdmin Crypto Policy Panel, Locale Parity & Strict Project Rules
      const panelWin = {
        ATELIER_CURRENT_USER: { id: 2, username: 'bob', role: 'user' },
        sys: {}
      };
      new Function('window', cryptoPanelCode)(panelWin);
      const mockPanelDom = () => ({
        innerHTML: '',
        querySelector: () => null,
        querySelectorAll: () => []
      });
      const fakeSettingsApp = {
        t: (k) => k,
        api: {
          get: async () => ({
            success: true,
            policy: {
              user_storage_mode: 'standard_webdav',
              active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
              argon2_memory_kb: 65536,
              argon2_iterations: 3,
              argon2_parallelism: 1,
              chunk_size_mb: 2,
              require_recovery_key_confirm: true,
              suite_generation: 1,
              suites: [
                { id: 'p384-mlkem1024-aes256gcm-sha384', label: 'P-384 + ML-KEM-1024' },
                { id: 'p521-mlkem1024-aes256gcm-sha512', label: 'P-521 + ML-KEM-1024' },
                { id: 'mlkem1024-pure-aes256gcm-sha512', label: 'Pure ML-KEM-1024' }
              ]
            },
            summary: { total_users: 2, initialized: 1, migrated: 1, needs_rewrap: 0 },
            diagnostics: { webdav_users_disabled: false, public_media_plaintext: true, user_thumbs_plaintext_count: 0 },
            users: [{ username: 'alice', initialized: true, suite_id: 'p384-mlkem1024-aes256gcm-sha384', suite_generation: 1, needs_rewrap: false, migration: { status: 'completed', encrypted_files: 4, total_files: 4 } }]
          })
        }
      };
      const nonAdminContainer = mockPanelDom();
      panelWin.AtelierCryptoPolicyPanel.render(nonAdminContainer, fakeSettingsApp);
      const nonAdminBlockedOk = nonAdminContainer.innerHTML.includes('crypto_admin.superadmin_only');

      panelWin.ATELIER_CURRENT_USER = { id: 1, username: 'root', role: 'superadmin' };
      const superContainer = mockPanelDom();
      panelWin.AtelierCryptoPolicyPanel.render(superContainer, fakeSettingsApp);
      await new Promise(r => setTimeout(r, 15));
      const superRenderedOk = superContainer.innerHTML.includes('value="standard_webdav"')
        && superContainer.innerHTML.includes('value="e2ee_encrypted"')
        && superContainer.innerHTML.includes('crypto_admin.public_media_notice')
        && superContainer.innerHTML.includes('cryptoSuiteSelect')
        && superContainer.innerHTML.includes('cryptoRewrapBtn');

      // Rules compliance: no raw fetch(), no hardcoded t() fallbacks, no --bg-panel, strict FR/EN/JA key parity
      const stripComments = (s) => s.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');
      const noRawFetchOk = !/\bfetch\s*\(/.test(stripComments(cryptoPanelCode)) && !/\bfetch\s*\(/.test(stripComments(e2eeCode));
      const noHardcodedT = !/\bt\([^)]+\)\s*\|\|\s*['"`]/.test(cryptoPanelCode) && !/\bt\([^)]+\)\s*\|\|\s*['"`]/.test(e2eeCode);
      const noBgPanelOk = !cryptoPanelCode.includes('--bg-panel') && !e2eeCode.includes('--bg-panel');
      const wiringOk = Array.isArray(pjSettingsManifest.scripts) && pjSettingsManifest.scripts.includes('crypto-policy-panel.js')
        && pjSettingsJsSrc.includes("id: 'crypto_policy'")
        && pjVfsBridgeSrc.includes('decryptBytesForPath') && pjVfsBridgeSrc.includes('encryptBlobForPath')
        && pjIndexPhpSrc.includes('MlKem1024.js') && pjIndexPhpSrc.includes('E2eeCryptoService.js') && pjIndexPhpSrc.includes('ATELIER_CRYPTO_POLICY');

      const rootFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/fr.json'), 'utf8'));
      const rootEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/en.json'), 'utf8'));
      const rootJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/ja.json'), 'utf8'));
      const setFr = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/fr.json'), 'utf8'));
      const setEn = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/en.json'), 'utf8'));
      const setJa = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/ja.json'), 'utf8'));
      const rootCryptoKeys = Object.keys(rootFr.translations || {}).filter(k => k.startsWith('crypto.')).sort();
      const setCryptoKeys = Object.keys(setFr).filter(k => k.startsWith('crypto_admin.') || k === 'settings.tab_crypto_policy').sort();
      const localesParityOk = rootCryptoKeys.length >= 15
        && setCryptoKeys.length >= 35
        && JSON.stringify(rootCryptoKeys) === JSON.stringify(Object.keys(rootEn.translations || {}).filter(k => k.startsWith('crypto.')).sort())
        && JSON.stringify(rootCryptoKeys) === JSON.stringify(Object.keys(rootJa.translations || {}).filter(k => k.startsWith('crypto.')).sort())
        && JSON.stringify(setCryptoKeys) === JSON.stringify(Object.keys(setEn).filter(k => k.startsWith('crypto_admin.') || k === 'settings.tab_crypto_policy').sort())
        && JSON.stringify(setCryptoKeys) === JSON.stringify(Object.keys(setJa).filter(k => k.startsWith('crypto_admin.') || k === 'settings.tab_crypto_policy').sort());

      assert("Phase J Lot 1 IHM SuperAdmin, Intégration VFS/Boot & Conformité Règles (zéro fetch brut, zéro fallback t(), zéro --bg-panel, parité FR/EN/JA)",
        nonAdminBlockedOk && superRenderedOk && noRawFetchOk && noHardcodedT && noBgPanelOk && wiringOk && localesParityOk,
        `nonAdmin=${nonAdminBlockedOk},super=${superRenderedOk},noFetch=${noRawFetchOk},noT=${noHardcodedT},noBg=${noBgPanelOk},wire=${wiringOk},i18n=${localesParityOk}`
      );

      // 4. Phase J Lot 1.5 & Lot 2: Size Padding (block_64k & pow2), Native Viewers/Explorer/Taskbar wiring & Lot 2 Settings UI
      const pad64kEnv = await e2ee.encryptFileBytes(samplePlain, secretFolderKey, { orig_name: 'p.txt', orig_mime: 'text/plain' }, { active_suite_id: 'p384-mlkem1024-aes256gcm-sha384', chunk_size_mb: 1, padding_mode: 'block_64k' });
      const decPad64k = await e2ee.decryptFileBytes(pad64kEnv, secretFolderKey);
      const padPow2Env = await e2ee.encryptFileBytes(samplePlain, secretFolderKey, { orig_name: 'p.txt', orig_mime: 'text/plain' }, { active_suite_id: 'p384-mlkem1024-aes256gcm-sha384', chunk_size_mb: 1, padding_mode: 'pow2' });
      const decPadPow2 = await e2ee.decryptFileBytes(padPow2Env, secretFolderKey);
      const paddingOk = e2ee.computePaddingLength(100, 'block_64k') === (65536 - 100)
        && e2ee.computePaddingLength(5000, 'pow2') === (8192 - 5000)
        && pad64kEnv.length > 65536
        && padPow2Env.length > 4096
        && eqU8(samplePlain, decPad64k.bytes) && decPad64k.padLen === (65536 - samplePlain.length)
        && eqU8(samplePlain, decPadPow2.bytes) && decPadPow2.padLen === (4096 - samplePlain.length);

      const nativeWireFiles = [
        ['apps/explorer/scripts/explorer-transfers.js', 'encryptBlobForPath'],
        ['apps/explorer/scripts/explorer-operations.js', 'encryptBlobForPath'],
        ['apps/explorer/scripts/explorer-context-menu.js', 'downloadDecryptedFile'],
        ['apps/explorer/scripts/explorer-quicklook.js', 'resolveFileObjectUrl'],
        ['apps/explorer/explorer.js', '_hydrateE2eeThumbnails'],
        ['apps/image-viewer/viewer.js', 'resolveFileObjectUrl'],
        ['apps/doc-viewer/viewer.js', 'saveEncryptedTextFile'],
        ['apps/doc-viewer/viewer.js', 'fetchDecryptedText'],
        ['apps/audio-player/player.js', 'resolveFileObjectUrl'],
        ['apps/video-player/player.js', 'resolveFileObjectUrl'],
        ['apps/taskbar/template.php', 'taskbarE2eeBtn'],
        ['apps/taskbar/app.js', 'syncE2eeVaultPill'],
        ['system/userland/core/WebAppHost.js', 'fetchDecryptedFileBytes'],
        ['system/userland/core/WebAppHost.js', 'shouldPassFileViaQuery'],
        ['apps/calendar/app.js', 'fetchDecryptedText'],
        ['apps/graphing-calc/app.js', 'encryptBlobForPath'],
        ['apps/template-app/app.js', 'isE2eeActive']
      ];
      const nativeWireOk = nativeWireFiles.every(([rel, needle]) => fs.readFileSync(path.join(rootDir, rel), 'utf8').includes(needle));
      const lot2UiOk = superContainer.innerHTML.includes('cryptoPaddingMode')
        && superContainer.innerHTML.includes('cryptoAiE2eeMode')
        && superContainer.innerHTML.includes('cryptoSovereignDomains')
        && superContainer.innerHTML.includes('cryptoPseudonymizeLogsChk')
        && superContainer.innerHTML.includes('cryptoOpenVaultMgrBtn')
        && typeof e2ee.service.decryptExistingHomeFiles === 'function'
        && typeof e2ee.service.generateClientThumbnailUrl === 'function'
        && typeof e2ee.service.openVaultManagerModal === 'function';

      // Regression: SyscallClient.getArrayBuffer + recursive migrateExistingHomeFiles / decryptExistingHomeFiles over `directories`
      const syscallSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/SyscallClient.js'), 'utf8');
      const hasGetArrayBuffer = syscallSrc.includes('async getArrayBuffer(');
      const mockDisk = new Map([
        ['users/alice/Documents/note.txt', new TextEncoder().encode('Hello Secret World')],
        ['users/alice/Pictures/photo.jpg', new Uint8Array([0xff, 0xd8, 0xff, 0xe0, 1, 2, 3, 4])]
      ]);
      const origPlainNote = new Uint8Array(mockDisk.get('users/alice/Documents/note.txt'));
      pjWin.ATELIER_USER_HOME = 'users/alice';
      pjWin.sys.api = {
        get: async (act, params) => {
          if (act !== 'get_gallery') return { success: true };
          if (params.dir === 'users/alice') {
            return { success: true, directories: [{ path: 'users/alice/Documents' }, { path: 'users/alice/Pictures' }], files: [] };
          }
          if (params.dir === 'users/alice/Documents') {
            return { success: true, directories: [], files: [{ path: 'users/alice/Documents/note.txt', name: 'note.txt' }] };
          }
          if (params.dir === 'users/alice/Pictures') {
            return { success: true, directories: [], files: [{ path: 'users/alice/Pictures/photo.jpg', name: 'photo.jpg' }] };
          }
          return { success: true, directories: [], files: [] };
        },
        post: async () => ({ success: true }),
        getArrayBuffer: async (rawUrl) => {
          const m = rawUrl.match(/file=([^&]+)/);
          const p = m ? decodeURIComponent(m[1]) : '';
          const data = mockDisk.get(p);
          if (!data) throw new Error('404 ' + p);
          return data.buffer.slice(data.byteOffset, data.byteOffset + data.byteLength);
        },
        upload: async (act, fd) => {
          const dir = fd.get('dir');
          const f = fd.get('file');
          const ab = await f.arrayBuffer();
          mockDisk.set(`${dir}/${f.name}`, new Uint8Array(ab));
          return { success: true };
        }
      };
      await e2ee.service.initializeUserVault('AliceMigPass!2026', e2ee.generateRecoveryKey(), true);
      const migRes = await e2ee.service.migrateExistingHomeFiles();
      const diskEncryptedOk = migRes.total === 2 && migRes.encrypted === 2 && migRes.errors === 0
        && e2ee.isEncryptedEnvelope(mockDisk.get('users/alice/Documents/note.txt'))
        && e2ee.isEncryptedEnvelope(mockDisk.get('users/alice/Pictures/photo.jpg'));
      const rollRes = await e2ee.service.decryptExistingHomeFiles();
      const diskRolledBackOk = rollRes.total === 2 && rollRes.decrypted === 2 && rollRes.errors === 0
        && !e2ee.isEncryptedEnvelope(mockDisk.get('users/alice/Documents/note.txt'))
        && eqU8(origPlainNote, mockDisk.get('users/alice/Documents/note.txt'));
      e2ee.service.lock();

      assert("Phase J Lot 1.5 & Lot 2: Padding ATE2 (64K/pow2), Raccordement Explorer/Viewers natifs/Taskbar, SyscallClient.getArrayBuffer, Migration récursive (directories) & Rollback",
        paddingOk && nativeWireOk && lot2UiOk && hasGetArrayBuffer && diskEncryptedOk && diskRolledBackOk,
        `pad=${paddingOk},nativeWire=${nativeWireOk},lot2Ui=${lot2UiOk},getAB=${hasGetArrayBuffer},mig=${diskEncryptedOk},roll=${diskRolledBackOk}`
      );

      // 5. Phase J Lot 3: Encrypted IndexedDB Search Index, WebAuthnClient.js, Hardening Panel (RBAC/Theme/i18n/No-Fetch) & CSP/Origin Wiring
      const webauthnClientSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/WebAuthnClient.js'), 'utf8');
      const hardeningPanelSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/hardening-panel.js'), 'utf8');

      // 5a. Encrypted client-side search index round-trip + zeroization on lock()
      await e2ee.service.initializeUserVault('AliceIdxPass!2026', e2ee.generateRecoveryKey(), true);
      await e2ee.service.saveEncryptedSearchIndex([
        { path: 'users/alice/Documents/rapport_secret.pdf', name: 'rapport_secret.pdf', dir: 'users/alice/Documents', ext: 'pdf', size: 1200, mtime: 1700000000, tags: ['confidentiel'] },
        { path: 'users/alice/Pictures/calanques.jpg', name: 'calanques.jpg', dir: 'users/alice/Pictures', ext: 'jpg', size: 4200, mtime: 1700000100, tags: ['vacances'] }
      ]);
      const idxHits = await e2ee.service.searchEncryptedIndex('rapport');
      const idxTagHits = await e2ee.service.searchEncryptedIndex('vacances');
      e2ee.service.lock();
      const idxClearedOnLock = e2ee.service._searchIndexMem === null;
      const encSearchIndexOk = idxHits.length === 1 && idxHits[0].name === 'rapport_secret.pdf'
        && idxTagHits.length === 1 && idxTagHits[0].name === 'calanques.jpg'
        && idxClearedOnLock;

      // 5b. WebAuthnClient.js sandbox load & base64url round-trip
      const waWin = {
        sys: { api: { get: async () => ({ success: true }), post: async () => ({ success: true }) } },
        navigator: {},
        PublicKeyCredential: undefined,
        atob: globalThis.atob,
        btoa: globalThis.btoa
      };
      new Function('window', 'navigator', webauthnClientSrc)(waWin, waWin.navigator);
      const waRoundBytes = waWin.sys.webauthn.b64uToBytes(waWin.sys.webauthn.bytesToB64u(new Uint8Array([0, 255, 42, 128, 7])));
      const webauthnClientOk = Boolean(waWin.sys.webauthn)
        && typeof waWin.sys.webauthn.registerPasskey === 'function'
        && typeof waWin.sys.webauthn.authenticateWithPasskey === 'function'
        && waRoundBytes.length === 5 && waRoundBytes[1] === 255 && waRoundBytes[2] === 42
        && !/\bfetch\s*\(/.test(stripComments(webauthnClientSrc));

      // 5c. AtelierHardeningPanel RBAC, 4 Lot 3 sections, zero raw fetch, zero t() fallback, zero --bg-panel & strict FR/EN/JA parity
      const hardWin = {
        ATELIER_CURRENT_USER: { id: 2, username: 'mod', role: 'admin' },
        IS_ADMIN: false,
        sys: {
          i18n: { t: (k) => k },
          api: {
            get: async (act) => act === 'hardening_get_overview' ? {
              success: true,
              policy: { csp_mode: 'report_only', external_apps_origin: 'https://apps.example.org', webauthn_policy: 'required_admins', webauthn_enforce_p384: true, fail_closed_crypto: true, kms_provider: 'local_file', kms_key_generation: 2, siem_enabled: true, siem_format: 'cef', siem_endpoint: 'https://siem.example.org/ingest' },
              crypto_diag: { openssl_version: 'OpenSSL 3.0', sodium_available: true, aes_256_gcm_available: true },
              credentials: [{ fingerprint: 'fp1', label: 'YubiKey', username: 'root', curve: 'P-384', sign_count: 3 }],
              csp_violations: [],
              audit_chain: { valid: true, checked: 12, broken_count: 0 }
            } : { success: true },
            post: async () => ({ success: true })
          }
        }
      };
      new Function('window', hardeningPanelSrc)(hardWin);
      const fakeHardApp = { api: hardWin.sys.api, t: (k) => k, toast: { success: () => {}, error: () => {} } };
      const hardNonAdminBox = mockPanelDom();
      hardWin.AtelierHardeningPanel.render(hardNonAdminBox, fakeHardApp);
      const hardNonAdminOk = hardNonAdminBox.innerHTML.includes('hardening.superadmin_only')
        && !hardNonAdminBox.innerHTML.includes('hardSavePolicyBtn');

      hardWin.ATELIER_CURRENT_USER = { id: 1, username: 'root', role: 'superadmin' };
      const hardSuperBox = mockPanelDom();
      hardWin.AtelierHardeningPanel.render(hardSuperBox, fakeHardApp);
      await new Promise(r => setTimeout(r, 15));
      const hardSuperOk = hardSuperBox.innerHTML.includes('hardWebauthnPolicy')
        && hardSuperBox.innerHTML.includes('hardCspMode')
        && hardSuperBox.innerHTML.includes('hardExtOrigin')
        && hardSuperBox.innerHTML.includes('hardKmsProvider')
        && hardSuperBox.innerHTML.includes('hardFailClosed')
        && hardSuperBox.innerHTML.includes('hardVerifyAuditBtn')
        && hardSuperBox.innerHTML.includes('hardSiemEndpoint')
        && hardSuperBox.innerHTML.includes('YubiKey');

      const hardRulesOk = !/\bfetch\s*\(/.test(stripComments(hardeningPanelSrc))
        && !/\bt\([^)]+\)\s*\|\|\s*['"`]/.test(hardeningPanelSrc)
        && !hardeningPanelSrc.includes('--bg-panel');

      const setHardFr = Object.keys(setFr).filter(k => k.startsWith('hardening.') || k === 'settings.tab_hardening').sort();
      const setHardEn = Object.keys(setEn).filter(k => k.startsWith('hardening.') || k === 'settings.tab_hardening').sort();
      const setHardJa = Object.keys(setJa).filter(k => k.startsWith('hardening.') || k === 'settings.tab_hardening').sort();
      const hardLocalesParity = setHardFr.length >= 60
        && JSON.stringify(setHardFr) === JSON.stringify(setHardEn)
        && JSON.stringify(setHardFr) === JSON.stringify(setHardJa);

      const webAppHostSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppHost.js'), 'utf8');
      const lot3WiringOk = Array.isArray(pjSettingsManifest.scripts) && pjSettingsManifest.scripts.includes('hardening-panel.js')
        && pjSettingsJsSrc.includes("id: 'hardening'")
        && pjSettingsJsSrc.includes('AtelierHardeningPanel')
        && pjIndexPhpSrc.includes('HardeningService::buildCspHeaders')
        && pjIndexPhpSrc.includes('nonce=')
        && pjIndexPhpSrc.includes('WebAuthnClient.js')
        && pjIndexPhpSrc.includes('ATELIER_HARDENING_POLICY')
        && webAppHostSrc.includes('external_apps_origin');

      assert("Phase J Lot 3: Index recherche chiffré IndexedDB, WebAuthnClient.js, Panneau Durcissement SuperAdmin (RBAC/zéro fetch/zéro --bg-panel/FR-EN-JA) & CSP Nonce/Origin",
        encSearchIndexOk && webauthnClientOk && hardNonAdminOk && hardSuperOk && hardRulesOk && hardLocalesParity && lot3WiringOk,
        `encIdx=${encSearchIndexOk},wa=${webauthnClientOk},nonAdmin=${hardNonAdminOk},super=${hardSuperOk},rules=${hardRulesOk},i18n=${hardLocalesParity},wire=${lot3WiringOk}`
      );

      // 6. Phase J Lot 4: SuperAdmin Compliance & Audit Evidence Panel (RBAC, Readiness Gauge, 3 Tiers, 1-Click Exports, Rules & FR/EN/JA Parity)
      const compPanelSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/compliance-panel.js'), 'utf8');
      const compWin = {
        ATELIER_CURRENT_USER: { id: 2, username: 'mod', role: 'admin' },
        IS_ADMIN: false,
        sys: {
          i18n: { t: (k) => k },
          api: {
            get: async (act) => act === 'compliance_get_dashboard' ? {
              success: true,
              score_pct: 92,
              summary: { total: 12, passed: 10, warned: 2, failed: 0 },
              tiers: {
                tier1_passi_iso27001: { score_pct: 95, status: 'ready', blockers: [] },
                tier2_cspn_eucc: { score_pct: 90, status: 'ready', blockers: [] },
                tier3_secnumcloud: { score_pct: 88, status: 'ready', blockers: [] }
              },
              checks: [
                { id: 'cnsa2_no_weak_curves', category: 'crypto', status: 'pass', weight: 10, score: 10, detail: 'Level-5 PQ suite active', frameworks: ['CSPN', 'SecNumCloud'] },
                { id: 'csp_nonce_enforce', category: 'toe', status: 'pass', weight: 10, score: 10, detail: 'CSP mode: enforce', frameworks: ['PASSI', 'CSPN'] }
              ],
              sdlc_files: { 'SECURITY.md': true, 'docs/threat-model.md': true }
            } : { success: true },
            post: async () => ({ success: true, filename: 'atelier-compliance-dossier.json', content: '{}', seal: { sha384: 'abc' } })
          }
        }
      };
      new Function('window', 'document', compPanelSrc)(compWin, null);
      const fakeCompApp = { api: compWin.sys.api, t: (k) => k, toast: { success: () => {}, error: () => {} } };
      const compNonAdminBox = mockPanelDom();
      compWin.AtelierCompliancePanel.render(compNonAdminBox, fakeCompApp);
      const compNonAdminOk = compNonAdminBox.innerHTML.includes('compliance.superadmin_only')
        && !compNonAdminBox.innerHTML.includes('compExportJsonBtn');

      compWin.ATELIER_CURRENT_USER = { id: 1, username: 'root', role: 'superadmin' };
      const compSuperBox = mockPanelDom();
      compWin.AtelierCompliancePanel.render(compSuperBox, fakeCompApp);
      await new Promise(r => setTimeout(r, 15));
      const compSuperOk = compSuperBox.innerHTML.includes('92%')
        && compSuperBox.innerHTML.includes('compExportJsonBtn')
        && compSuperBox.innerHTML.includes('compExportMdBtn')
        && compSuperBox.innerHTML.includes('compExportCdxBtn')
        && compSuperBox.innerHTML.includes('compExportSpdxBtn')
        && compSuperBox.innerHTML.includes('compliance.tier1_title')
        && compSuperBox.innerHTML.includes('compliance.chk_cnsa2_no_weak_curves')
        && compSuperBox.innerHTML.includes('SECURITY.md');

      const compRulesOk = !/\bfetch\s*\(/.test(stripComments(compPanelSrc))
        && !/\bt\([^)]+\)\s*\|\|\s*['"`]/.test(compPanelSrc)
        && !compPanelSrc.includes('--bg-panel');

      const setCompFr = Object.keys(setFr).filter(k => k.startsWith('compliance.') || k === 'settings.tab_compliance').sort();
      const setCompEn = Object.keys(setEn).filter(k => k.startsWith('compliance.') || k === 'settings.tab_compliance').sort();
      const setCompJa = Object.keys(setJa).filter(k => k.startsWith('compliance.') || k === 'settings.tab_compliance').sort();
      const compLocalesParity = setCompFr.length >= 40
        && JSON.stringify(setCompFr) === JSON.stringify(setCompEn)
        && JSON.stringify(setCompFr) === JSON.stringify(setCompJa);

      const compWiringOk = Array.isArray(pjSettingsManifest.scripts) && pjSettingsManifest.scripts.includes('compliance-panel.js')
        && pjSettingsJsSrc.includes("id: 'compliance'")
        && pjSettingsJsSrc.includes('AtelierCompliancePanel');

      assert("Phase J Lot 4: Panneau Conformité & Dossier d'Audit SuperAdmin (score, 3 paliers, exports JSON/MD/SBOM, RBAC, zéro fetch/fallback/--bg-panel & parité FR/EN/JA)",
        compNonAdminOk && compSuperOk && compRulesOk && compLocalesParity && compWiringOk,
        `nonAdmin=${compNonAdminOk},super=${compSuperOk},rules=${compRulesOk},i18n=${compLocalesParity},wire=${compWiringOk}`
      );

      // 7. Post-Phase J Audit Remediations (AUD-J-04, AUD-J-08, AUD-J-09, AUD-J-14)
      // 7a. AUD-J-14: FIPS 203 §7.3 H(ek) verification inside MlKem1024.decapsulate()
      const kemCheckKp = pjWin.AtelierMlKem1024.keygen();
      const kemCheckEnc = pjWin.AtelierMlKem1024.encapsulate(kemCheckKp.ek);
      const tamperedDk = Uint8Array.from(kemCheckKp.dk);
      tamperedDk[3104] ^= 0xff; // Corrupt H(ek) inside dk
      let hEkMismatchCaught = false;
      try {
        pjWin.AtelierMlKem1024.decapsulate(tamperedDk, kemCheckEnc.ct);
      } catch (e) {
        hEkMismatchCaught = String(e.message || '').includes('H(ek) mismatch');
      }

      // 7b. AUD-J-04: E2EE v2 vaultRootKey preserves recovery key across PQ suite upgrade + atomically re-wraps shared folderKeys
      let lastRegisteredVault = null;
      const e2eeAudWin = {
        crypto: globalThis.crypto,
        TextEncoder: globalThis.TextEncoder,
        TextDecoder: globalThis.TextDecoder,
        btoa: globalThis.btoa,
        atob: globalThis.atob,
        AtelierMlKem1024: pjWin.AtelierMlKem1024,
        ATELIER_CRYPTO_POLICY: {
          user_storage_mode: 'e2ee_encrypted',
          active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
          pbkdf2_iterations: 10000
        },
        sys: {
          api: {
            post: async (act, body) => {
              if (act === 'crypto_register_vault') {
                lastRegisteredVault = body.vault;
                return { success: true, fingerprint: 'uid:1:fp_' + body.vault.suite_id, bundle: Object.assign({ fingerprint: 'uid:1:fp_' + body.vault.suite_id }, body.vault) };
              }
              return { success: true };
            },
            get: async () => ({ success: true, initialized: true, bundle: lastRegisteredVault, folder_keys: [] })
          }
        }
      };
      const e2eeSvcCodeAud = fs.readFileSync(path.join(rootDir, 'system/userland/services/E2eeCryptoService.js'), 'utf8');
      new Function('window', e2eeSvcCodeAud)(e2eeAudWin);
      const recKeyObj = e2eeAudWin.AtelierE2ee.generateRecoveryKey();
      await e2eeAudWin.sys.e2ee.initializeUserVault('StrongPass!2026', recKeyObj, true);
      const origBundle = Object.assign({ fingerprint: 'uid:1:fp_v1' }, lastRegisteredVault);
      const sharedRawFk = globalThis.crypto.getRandomValues(new Uint8Array(32));
      const wrappedSharedInit = await e2eeAudWin.AtelierE2ee.encapsulateKeyForRecipient(sharedRawFk, origBundle.public_key, origBundle.suite_id, {
        purpose: 'folder_key', folder_path: 'users/alice/SharedDocs', owner_user_id: ''
      });
      e2eeAudWin.sys.e2ee.lock();
      await e2eeAudWin.sys.e2ee.unlockWithPassphrase('StrongPass!2026', {
        success: true,
        initialized: true,
        needs_rewrap: false,
        bundle: origBundle,
        folder_keys: [{ folder_path: 'users/alice/SharedDocs', wrapped_folder_key: JSON.stringify(wrappedSharedInit), key_version: 1 }]
      });
      // Upgrade active suite to pure Level-5 ML-KEM-1024 and trigger rewrap
      e2eeAudWin.sys.e2ee.setPolicy({
        user_storage_mode: 'e2ee_encrypted',
        active_suite_id: 'mlkem1024-pure-aes256gcm-sha512',
        pbkdf2_iterations: 10000
      });
      const rewrapOk = await e2eeAudWin.sys.e2ee.rewrapSessionToActiveSuite('StrongPass!2026', origBundle.wrapped_recovery_key);
      const rotatedVault = lastRegisteredVault;
      const rewrappedFkArr = Array.isArray(rotatedVault && rotatedVault.rewrap_folder_keys) ? rotatedVault.rewrap_folder_keys : [];
      const rewrappedFkMatch = rewrappedFkArr.find(x => x.folder_path === 'users/alice/SharedDocs');
      // Lock vault, then unlock using the ORIGINAL recovery key printed BEFORE the suite upgrade!
      e2eeAudWin.sys.e2ee.lock();
      const recoveryAfterRewrapOk = await e2eeAudWin.sys.e2ee.unlockWithRecoveryKey(recKeyObj.formatted, null, {
        success: true,
        initialized: true,
        needs_rewrap: false,
        bundle: rotatedVault,
        folder_keys: rewrappedFkMatch ? [{ folder_path: 'users/alice/SharedDocs', wrapped_folder_key: rewrappedFkMatch.wrapped_folder_key, key_version: 2 }] : []
      });
      const sharedProbePlain = new TextEncoder().encode('Shared plan after suite upgrade');
      const sharedProbeEnv = await e2eeAudWin.AtelierE2ee.encryptFileBytes(sharedProbePlain, sharedRawFk, { orig_name: 'plan.md' }, { active_suite_id: 'mlkem1024-pure-aes256gcm-sha512' });
      const sharedProbeDec = await e2eeAudWin.sys.e2ee.decryptBytesForPath(sharedProbeEnv, 'users/alice/SharedDocs/plan.md');
      const sharedFkIntact = sharedProbeDec.encrypted === true
        && new TextDecoder().decode(sharedProbeDec.bytes) === 'Shared plan after suite upgrade';

      // 7c. AUD-J-08: Zero inline on*= handlers across core & built-in apps
      const inlineHandlerRe = /\bon(click|error|load|submit|change|input|keydown|keyup|mouseover|focus|blur)=/i;
      const filesToScanInline = [
        'index.php',
        'system/userland/core/IconHelper.js',
        'apps/explorer/views/list/view.js',
        'apps/explorer/template.php',
        'apps/explorer/explorer.js',
        'apps/browser/app.js'
      ];
      const zeroInlineHandlers = filesToScanInline.every((rel) => {
        const src = fs.readFileSync(path.join(rootDir, rel), 'utf8');
        return !inlineHandlerRe.test(src);
      });

      // 7d. AUD-J-09: Dedicated external_apps_origin accepted by WebAppHost & WebAppAgentBridge while rejecting foreign origins
      const hostCodeAud = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppHost.js'), 'utf8');
      const agentBridgeCodeAud = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppAgentBridge.js'), 'utf8');
      const vfsBridgeCodeAud = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppVfsBridge.js'), 'utf8');
      const sopWin = {
        location: { origin: 'https://atelier.example.test', href: 'https://atelier.example.test/' },
        ATELIER_HARDENING_POLICY: { external_apps_origin: 'https://apps.example.test' },
        URL: globalThis.URL,
        addEventListener: () => {},
        removeEventListener: () => {},
        sys: {}
      };
      new Function('window', 'document', hostCodeAud)(sopWin, null);
      const extHostInst = new sopWin.StandaloneWebAppInstance({ id: 'photocraft', name: 'PhotoCraft', html_entry: 'apps/external/photocraft/index.html', manifest: { source: 'external', entry: { html: 'apps/external/photocraft/index.html' } } });
      const builtinHostInst = new sopWin.StandaloneWebAppInstance({ id: 'calc', name: 'Calc', html_entry: 'apps/calc/index.html', manifest: { source: 'builtin', entry: { html: 'apps/calc/index.html' } } });
      const sopHostOk = extHostInst.getTargetOrigin() === 'https://apps.example.test'
        && extHostInst.isAllowedOrigin('https://apps.example.test') === true
        && extHostInst.isAllowedOrigin('https://atelier.example.test') === true
        && extHostInst.isAllowedOrigin('https://evil.attacker.test') === false
        && extHostInst.isAllowedOrigin('null') === false
        && builtinHostInst.isAllowedOrigin('https://apps.example.test') === false
        && vfsBridgeCodeAud.includes('isDedicatedExtOrigin')
        && agentBridgeCodeAud.includes('_isAllowedOrigin');

      assert("Audit Post-Phase J (AUD-J-04/08/09/14): ML-KEM H(ek) FIPS 203 §7.3, E2EE v2 vaultRootKey + recovery après rotation + shared folderKeys, zéro on*= inline & SOP external_apps_origin",
        hEkMismatchCaught && rewrapOk && recoveryAfterRewrapOk && sharedFkIntact && zeroInlineHandlers && sopHostOk,
        `hEk=${hEkMismatchCaught},rewrap=${rewrapOk},rec=${recoveryAfterRewrapOk},fk=${sharedFkIntact},inline=${zeroInlineHandlers},sop=${sopHostOk}`
      );

      // 8. Phase J Lot 2 (Bloc 1): Encrypted IndexedDB Thumb Cache, Explorer/Palette Encrypted Search, 3-level E2EE AI Policy & Padding Estimator
      const expSearchSrc = fs.readFileSync(path.join(rootDir, 'apps/explorer/scripts/explorer-search.js'), 'utf8');
      const cmdPalSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/CommandPaletteService.js'), 'utf8');
      const copilotSrcJ2 = fs.readFileSync(path.join(rootDir, 'system/userland/services/AiCopilotService.js'), 'utf8');
      const toolRegSrcJ2 = fs.readFileSync(path.join(rootDir, 'system/userland/services/AgentToolRegistry.js'), 'utf8');
      const cryptoPanelSrcJ2 = fs.readFileSync(path.join(rootDir, 'apps/settings/crypto-policy-panel.js'), 'utf8');

      // 8a. Runtime test of AgentToolRegistry hybrid E2EE context guard (`blockE2eeContext: true`)
      const regWinJ2 = {
        ATELIER_CURRENT_USER: { username: 'alice', role: 'user', home_dir: 'users/alice' },
        sys: {
          e2ee: { isUserSpacePath: (p) => /^users\/[^/]+(\/.*)?$/i.test(String(p || '').replace(/^\/+/, '')) },
          api: {
            get: async () => ({ success: true, results: [{ path: 'public/photo.jpg', name: 'photo.jpg' }, { path: 'users/alice/secret.txt', name: 'secret.txt' }] }),
            getText: async () => 'plaintext'
          }
        }
      };
      new Function('window', toolRegSrcJ2)(regWinJ2);
      const regInstJ2 = regWinJ2.sys.agentTools;
      const blockedE2eeRead = await regInstJ2.executeTool('vfs_read_text_file', { path: 'users/alice/secret.txt' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
      const blockedE2eeTilde = await regInstJ2.executeTool('vfs_read_text_file', { path: '~/Notes/private.md' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
      const filteredRootSearch = await regInstJ2.executeTool('vfs_search', { query: 'test' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
      const toolGuardOk = blockedE2eeRead && blockedE2eeRead.success === false && blockedE2eeRead.code === 'e2ee_context_blocked_for_cloud_ai'
        && blockedE2eeTilde && blockedE2eeTilde.success === false && blockedE2eeTilde.code === 'e2ee_context_blocked_for_cloud_ai'
        && filteredRootSearch && filteredRootSearch.success === true
        && Array.isArray(filteredRootSearch.results) && filteredRootSearch.results.length === 1
        && filteredRootSearch.results[0].path === 'public/photo.jpg'
        && filteredRootSearch.e2ee_results_filtered === true;

      // 8b. Check encrypted IndexedDB thumb cache, Explorer & Palette search wiring, Compagnon banner, Settings 3-mode selector & padding estimator
      const thumbIdbOk = e2eeSvcCodeAud.includes("createObjectStore('thumbs'")
        && e2eeSvcCodeAud.includes('_saveEncryptedThumbToIdb')
        && e2eeSvcCodeAud.includes('_loadEncryptedThumbFromIdb')
        && e2eeSvcCodeAud.includes('clearEncryptedThumbCache');
      const searchWiredOk = expSearchSrc.includes('searchEncryptedIndex')
        && cmdPalSrc.includes('searchEncryptedIndex');
      const copilotWiredOk = copilotSrcJ2.includes('renderE2eeBanner')
        && copilotSrcJ2.includes('copilotE2eeBanner')
        && copilotSrcJ2.includes('has_e2ee_context')
        && copilotSrcJ2.includes('blockE2eeContext')
        && copilotSrcJ2.includes("crypto:policy:changed");
      const panelWiredOk = cryptoPanelSrcJ2.includes('cryptoAiE2eeMode')
        && cryptoPanelSrcJ2.includes('cryptoAiModeWarnBox')
        && cryptoPanelSrcJ2.includes('cryptoPaddingEstimate')
        && cryptoPanelSrcJ2.includes("crypto:policy:changed");

      // 8c. Check strict FR/EN/JA parity for all new Lot 2 Bloc 1 keys + no var(--bg-panel) + no raw fetch() + no hardcoded this.t(...) ||
      const settingsLocKeysRequired = [
        'crypto_admin.padding_est_none', 'crypto_admin.padding_est_64k', 'crypto_admin.padding_est_pow2',
        'crypto_admin.ai_mode_label', 'crypto_admin.ai_mode_sovereign_only', 'crypto_admin.ai_mode_cloud_no_e2ee',
        'crypto_admin.ai_mode_allow_warn', 'crypto_admin.ai_mode_warn_notice', 'crypto_admin.confirm_allow_cloud_ai_e2ee',
        'compliance.det_ai_hybrid'
      ];
      const coreLocKeysRequired = [
        'copilot.e2ee_badge_sovereign', 'copilot.e2ee_banner_blocked', 'copilot.e2ee_banner_hybrid',
        'copilot.e2ee_banner_cloud_warn', 'copilot.e2ee_attachment_blocked'
      ];
      const locParityJ2 = ['fr', 'en', 'ja'].every((lang) => {
        const sLoc = JSON.parse(fs.readFileSync(path.join(rootDir, `apps/settings/locales/${lang}.json`), 'utf8'));
        const cLoc = JSON.parse(fs.readFileSync(path.join(rootDir, `locales/${lang}.json`), 'utf8')).translations || {};
        return settingsLocKeysRequired.every((k) => typeof sLoc[k] === 'string' && sLoc[k].length > 0)
          && coreLocKeysRequired.every((k) => typeof cLoc[k] === 'string' && cLoc[k].length > 0);
      });
      const hygieneJ2 = ![copilotSrcJ2, cryptoPanelSrcJ2, expSearchSrc, cmdPalSrc].some((s) => s.includes('var(--bg-panel)'))
        && !/\bthis\.t\([^)]*\)\s*\|\|\s*['"`]/.test(copilotSrcJ2)
        && !/\bt\([^)]*\)\s*\|\|\s*['"`]/.test(cryptoPanelSrcJ2);

      assert("Phase J (Lot 2 — Bloc 1): Cache miniatures chiffré IndexedDB, recherche chiffrée Explorer+Palette, garde-fou hybride AgentToolRegistry, bandeau Compagnon, sélecteur 3 modes + estimateur padding & parité FR/EN/JA",
        toolGuardOk && thumbIdbOk && searchWiredOk && copilotWiredOk && panelWiredOk && locParityJ2 && hygieneJ2,
        `tool=${toolGuardOk},thumb=${thumbIdbOk},search=${searchWiredOk},copilot=${copilotWiredOk},panel=${panelWiredOk},loc=${locParityJ2},hyg=${hygieneJ2}`
      );

      // 9. Phase J Lot 2 (Blocs 2 & 3): Opaque Encrypted Metadata Manifest round-trip + Explorer wiring + GPU TEE UI & FR/EN/JA parity
      const manifestStoreMock = new Map();
      e2eeAudWin.ATELIER_CRYPTO_POLICY = {
        user_storage_mode: 'e2ee_encrypted',
        active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
        opaque_metadata_manifest: true,
        pbkdf2_iterations: 10000
      };
      e2eeAudWin.sys.e2ee.setPolicy(e2eeAudWin.ATELIER_CRYPTO_POLICY);
      e2eeAudWin.sys.api = {
        get: async (act, q) => {
          if (act === 'crypto_get_manifest') {
            const rec = manifestStoreMock.get(q.folder_path);
            return rec
              ? { success: true, exists: true, folder_path: q.folder_path, version: rec.version, ciphertext_b64: rec.ciphertext_b64, iv_b64: rec.iv_b64 }
              : { success: true, exists: false, folder_path: q.folder_path, version: 0, ciphertext_b64: '', iv_b64: '' };
          }
          return { success: true };
        },
        post: async (act, body) => {
          if (act === 'crypto_save_manifest') {
            const prev = manifestStoreMock.get(body.folder_path);
            const nextVer = (prev ? prev.version : 0) + 1;
            manifestStoreMock.set(body.folder_path, { version: nextVer, ciphertext_b64: body.ciphertext_b64, iv_b64: body.iv_b64 });
            return { success: true, version: nextVer };
          }
          return { success: true };
        }
      };
      await e2eeAudWin.sys.e2ee.initializeUserVault('ManPass!2026', e2eeAudWin.AtelierE2ee.generateRecoveryKey(), true);
      const opqName = e2eeAudWin.sys.e2ee.generateOpaqueBlobName();
      const opqValidName = e2eeAudWin.sys.e2ee.isOpaqueBlobName(opqName);
      await e2eeAudWin.sys.e2ee.registerOpaqueFileInManifest('users/alice/Documents', opqName, {
        name: 'Contrat_Confidentiel.pdf', mime: 'application/pdf', size: 42000, tags: ['juridique']
      });
      const storedRawManifest = manifestStoreMock.get('users/alice/Documents');
      const manifestEncryptedOnServer = Boolean(storedRawManifest && storedRawManifest.ciphertext_b64 && !storedRawManifest.ciphertext_b64.includes('Contrat_Confidentiel'));
      e2eeAudWin.sys.e2ee._manifestCache.clear();
      const resolvedRows = await e2eeAudWin.sys.e2ee.resolveManifestEntries('users/alice/Documents', [
        { path: `users/alice/Documents/${opqName}`, name: opqName, size: 65536, category: 'doc' }
      ]);
      await e2eeAudWin.sys.e2ee.updateOpaqueFileMetadata('users/alice/Documents', opqName, { name: 'Contrat_Signe.pdf' });
      const renamedRows = await e2eeAudWin.sys.e2ee.resolveManifestEntries('users/alice/Documents', [
        { path: `users/alice/Documents/${opqName}`, name: opqName, size: 65536, category: 'doc' }
      ]);
      e2eeAudWin.sys.e2ee.lock();
      const manifestClearedOnLock = e2eeAudWin.sys.e2ee._manifestCache.size === 0;
      const manifestRoundtripOk = opqValidName && manifestEncryptedOnServer && manifestClearedOnLock
        && resolvedRows.length === 1 && resolvedRows[0].name === 'Contrat_Confidentiel.pdf' && resolvedRows[0].e2ee_opaque === true
        && renamedRows.length === 1 && renamedRows[0].name === 'Contrat_Signe.pdf';

      const expTransfersSrcJ2 = fs.readFileSync(path.join(rootDir, 'apps/explorer/scripts/explorer-transfers.js'), 'utf8');
      const expOpsSrcJ2 = fs.readFileSync(path.join(rootDir, 'apps/explorer/scripts/explorer-operations.js'), 'utf8');
      const expMainSrcJ2 = fs.readFileSync(path.join(rootDir, 'apps/explorer/explorer.js'), 'utf8');
      const opaqueExplorerOk = expTransfersSrcJ2.includes('registerOpaqueFileInManifest')
        && expMainSrcJ2.includes('resolveManifestEntries')
        && expOpsSrcJ2.includes('updateOpaqueFileMetadata');

      const teePanelOk = cryptoPanelSrcJ2.includes('cryptoOpaqueManifestChk')
        && cryptoPanelSrcJ2.includes('cryptoTeeCard')
        && cryptoPanelSrcJ2.includes('cryptoVerifyTeeBtn')
        && cryptoPanelSrcJ2.includes('crypto_verify_tee_attestation')
        && !cryptoPanelSrcJ2.includes('fetch(')
        && !cryptoPanelSrcJ2.includes('var(--bg-panel)');

      const lot2B23LocKeys = [
        'crypto_admin.opaque_manifest_label', 'crypto_admin.tee_section_title', 'crypto_admin.tee_section_desc',
        'crypto_admin.tee_endpoint_label', 'crypto_admin.tee_expected_meas_label', 'crypto_admin.tee_allow_lan_label',
        'crypto_admin.tee_offline_toggle', 'crypto_admin.tee_token_label', 'crypto_admin.tee_pubkey_label',
        'crypto_admin.tee_verify_btn', 'crypto_admin.tee_verifying', 'crypto_admin.tee_verified_toast',
        'crypto_admin.tee_revoke_btn', 'crypto_admin.tee_revoked_toast', 'crypto_admin.tee_empty',
        'crypto_admin.tee_status_valid', 'crypto_admin.tee_status_expired', 'crypto_admin.tee_err_verify'
      ];
      const locParityB23 = ['fr', 'en', 'ja'].every((lang) => {
        const sLoc = JSON.parse(fs.readFileSync(path.join(rootDir, `apps/settings/locales/${lang}.json`), 'utf8'));
        return lot2B23LocKeys.every((k) => typeof sLoc[k] === 'string' && sLoc[k].length > 0);
      });

      assert("Phase J (Lot 2 — Blocs 2 & 3): Manifeste chiffré opaque (round-trip/renommage/zeroize), câblage Explorer, panneau GPU TEE SuperAdmin (zéro fetch/zéro --bg-panel) & parité FR/EN/JA",
        manifestRoundtripOk && opaqueExplorerOk && teePanelOk && locParityB23,
        `man=${manifestRoundtripOk},exp=${opaqueExplorerOk},teeUi=${teePanelOk},loc=${locParityB23}`
      );
    }

    // Phase B Extensions (Lots B.1–B.5): Settings Storage Panel UI, Zero fetch/bg-panel, Locales FR/EN/JA parity
    {
      const usersPanelSrcB = fs.readFileSync(path.join(rootDir, 'apps/settings/users-panel.js'), 'utf8');
      const hasAllDriversUi = ['azure', 'dropbox', 'onedrive', 'git', 'ftp', 'sftp'].every((d) => usersPanelSrcB.includes(`id: '${d}'`));
      const hasGcsPreset = usersPanelSrcB.includes('https://storage.googleapis.com');
      const hasGdriveFileScope = usersPanelSrcB.includes('extCfgGdriveFileScope') && usersPanelSrcB.includes("'drive_file'");
      const hasOauthActions = usersPanelSrcB.includes('dropbox_oauth_start') && usersPanelSrcB.includes('onedrive_oauth_start');
      const hasSftpPinUi = usersPanelSrcB.includes('observed_fingerprint_sha256') && usersPanelSrcB.includes('extCfgHostFp');
      const hasImporterUi = usersPanelSrcB.includes('cloudArchiveImportForm') && usersPanelSrcB.includes('start_cloud_archive_import');
      const hasGpickerUi = usersPanelSrcB.includes('gpicker_oauth_start') && usersPanelSrcB.includes('gpicker_create_session')
        && usersPanelSrcB.includes('gpicker_poll_session') && usersPanelSrcB.includes('gpicker_import_selection');
      const noRawFetchOrBgPanel = !usersPanelSrcB.includes('fetch(') && !usersPanelSrcB.includes('var(--bg-panel)');
      const noHardcodedFallbackT = !/\bt\(\s*'storage\.[^']+'\s*\)\s*\|\|/.test(usersPanelSrcB);

      const phaseBKeys = [
        'storage.driver_azure_sub', 'storage.driver_dropbox_sub', 'storage.driver_onedrive_sub',
        'storage.driver_git_sub', 'storage.driver_ftp_sub', 'storage.driver_sftp_sub',
        'storage.gdrive_minimal_scope_label', 'storage.azure_guide', 'storage.dropbox_connect_btn',
        'storage.onedrive_connect_btn', 'storage.git_guide', 'storage.ftp_guide', 'storage.sftp_guide',
        'storage.sftp_pin_observed_btn', 'storage.section_cloud_import', 'storage.cloud_import_btn',
        'storage.section_gpicker', 'storage.gpicker_signin_btn', 'storage.gpicker_open_btn', 'storage.gpicker_import_btn'
      ];
      const phaseBParity = ['fr', 'en', 'ja'].every((lang) => {
        const sLoc = JSON.parse(fs.readFileSync(path.join(rootDir, `apps/settings/locales/${lang}.json`), 'utf8'));
        return phaseBKeys.every((k) => typeof sLoc[k] === 'string' && sLoc[k].length > 0);
      });
      const frSetKeys = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/fr.json'), 'utf8'))).sort();
      const enSetKeys = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/en.json'), 'utf8'))).sort();
      const jaSetKeys = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/ja.json'), 'utf8'))).sort();
      const exactSettingsLocaleParity = JSON.stringify(frSetKeys) === JSON.stringify(enSetKeys) && JSON.stringify(frSetKeys) === JSON.stringify(jaSetKeys);

      assert("Phase B Extensions (Lots B.1–B.5): UI Réglages (Azure/GCS/Git/Dropbox/OneDrive/FTPS/SFTP/Takeout-Meta-Apple/Google Picker), zéro fetch/bg-panel/fallback & parité exacte FR/EN/JA",
        hasAllDriversUi && hasGcsPreset && hasGdriveFileScope && hasOauthActions && hasSftpPinUi
        && hasImporterUi && hasGpickerUi && noRawFetchOrBgPanel && noHardcodedFallbackT && phaseBParity && exactSettingsLocaleParity,
        `drv=${hasAllDriversUi},gcs=${hasGcsPreset},df=${hasGdriveFileScope},oa=${hasOauthActions},sftp=${hasSftpPinUi},imp=${hasImporterUi},gp=${hasGpickerUi},clean=${noRawFetchOrBgPanel && noHardcodedFallbackT},loc=${phaseBParity && exactSettingsLocaleParity}`
      );
    }

    // Phase D (Fin): White-Label Branding Panel + Client Delivery Gallery UI + Share Dialog Proofing + FR/EN/JA parity
    {
      const brandingPanelSrc = fs.readFileSync(path.join(rootDir, 'apps/settings/branding-panel.js'), 'utf8');
      const deliveryJsSrc = fs.readFileSync(path.join(rootDir, 'system/userland/delivery/delivery-gallery.js'), 'utf8');
      const deliveryCssSrc = fs.readFileSync(path.join(rootDir, 'system/userland/delivery/delivery-gallery.css'), 'utf8');
      const shareSvcSrcD = fs.readFileSync(path.join(rootDir, 'system/userland/services/ShareVolumesService.js'), 'utf8');
      const authModalSrcD = fs.readFileSync(path.join(rootDir, 'system/userland/services/AuthModalService.js'), 'utf8');
      const settingsJsSrcD = fs.readFileSync(path.join(rootDir, 'apps/settings/settings.js'), 'utf8');

      const brandingPanelOk = brandingPanelSrc.includes('save_branding')
        && brandingPanelSrc.includes('upload_branding_asset')
        && brandingPanelSrc.includes('delete_branding_asset')
        && brandingPanelSrc.includes('reset_branding')
        && brandingPanelSrc.includes('applyLiveBrandingToDom')
        && !brandingPanelSrc.includes('fetch(')
        && !brandingPanelSrc.includes('var(--bg-panel)')
        && settingsJsSrcD.includes("id: 'branding'")
        && settingsJsSrcD.includes('AtelierBrandingPanel')
        && authModalSrcD.includes('window.ATELIER_BRANDING');

      const deliveryUiOk = deliveryJsSrc.includes('delivery_get_gallery')
        && deliveryJsSrc.includes('delivery_toggle_favorite')
        && deliveryJsSrc.includes('delivery_set_rating')
        && deliveryJsSrc.includes('delivery_add_comment')
        && deliveryJsSrc.includes('delivery_submit_selection')
        && deliveryJsSrc.includes('layout-mosaic') === false // class is dynamic `layout-${esc(state.layout)}`
        && deliveryJsSrc.includes('data-dl-layout="mosaic"')
        && deliveryJsSrc.includes('data-dl-layout="polaroid"')
        && deliveryJsSrc.includes('data-dl-layout="cinema"')
        && !deliveryJsSrc.includes('fetch(')
        && deliveryCssSrc.includes('.layout-mosaic')
        && deliveryCssSrc.includes('.layout-polaroid')
        && deliveryCssSrc.includes('.layout-cinema');

      const shareDialogOk = shareSvcSrcD.includes('shareDeliveryOptionsBox')
        && shareSvcSrcD.includes('openProofingSummaryDialog')
        && shareSvcSrcD.includes('delivery_get_proofing_summary')
        && shareSvcSrcD.includes('delivery_update_settings')
        && shareSvcSrcD.includes('pfCopyLightroomBtn')
        && !shareSvcSrcD.includes('fetch(')
        && !shareSvcSrcD.includes('var(--bg-panel)');

      const coreFrK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/fr.json'), 'utf8')).translations).sort();
      const coreEnK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/en.json'), 'utf8')).translations).sort();
      const coreJaK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'locales/ja.json'), 'utf8')).translations).sort();
      const coreParity = JSON.stringify(coreFrK) === JSON.stringify(coreEnK) && JSON.stringify(coreFrK) === JSON.stringify(coreJaK)
        && coreFrK.includes('delivery.layout_cinema') && coreFrK.includes('branding.legal_link_label');

      const setFrK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/fr.json'), 'utf8'))).sort();
      const setEnK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/en.json'), 'utf8'))).sort();
      const setJaK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps/settings/locales/ja.json'), 'utf8'))).sort();
      const setParity = JSON.stringify(setFrK) === JSON.stringify(setEnK) && JSON.stringify(setFrK) === JSON.stringify(setJaK)
        && setFrK.includes('settings.tab_branding') && setFrK.includes('branding.save_btn');

      const deliveryPhpSrc = fs.readFileSync(path.join(rootDir, 'system/endpoints/delivery.php'), 'utf8');
      const syscallSrcD = fs.readFileSync(path.join(rootDir, 'system/userland/core/SyscallClient.js'), 'utf8');
      const deliveryBasePathOk = deliveryPhpSrc.includes('<base href="<?= $h($baseHref) ?>">')
        && deliveryPhpSrc.includes("'base_path'")
        && deliveryJsSrc.includes('cfg.base_path')
        && deliveryJsSrc.includes('resolveUrl(')
        && syscallSrcD.includes('document.baseURI');

      // Runtime check: SyscallClient.url() under /Atelier/s/<token> with <base href="/Atelier/">
      let syscallBaseResolveOk = false;
      try {
        const subWin = { location: { href: 'https://oktail.org/Atelier/s/dd4616d78690fc326ce391a982aad3a3' } };
        const subDoc = { baseURI: 'https://oktail.org/Atelier/' };
        new Function('window', 'document', syscallSrcD)(subWin, subDoc);
        const built = subWin.sys.api.url('delivery_get_gallery', { token: 'dd4616' });
        syscallBaseResolveOk = built === 'https://oktail.org/Atelier/system/endpoints/api.php?action=delivery_get_gallery&token=dd4616';
      } catch (_) {
        syscallBaseResolveOk = false;
      }

      assert("Phase D (Fin): Panneau Marque Blanche, Galerie Livraison Client (Mosaïque/Polaroid/Cinéma + Proofing + ZIP HD + baseHref /s/<token>), Modale Partager/Lightroom, zéro fetch/--bg-panel & parité exacte FR/EN/JA",
        brandingPanelOk && deliveryUiOk && deliveryBasePathOk && syscallBaseResolveOk && shareDialogOk && coreParity && setParity,
        `wl=${brandingPanelOk},dl=${deliveryUiOk},base=${deliveryBasePathOk},sysBase=${syscallBaseResolveOk},sh=${shareDialogOk},coreLoc=${coreParity},setLoc=${setParity}`
      );

      // Phase D (E2EE Zero-Knowledge `#k=` Share Round-Trip): encrypt ATE2 -> seal per-file DEK keyring -> open with #k= -> decrypt without homeFolderKey
      {
        const e2eeSrcZk = fs.readFileSync(path.join(rootDir, 'system/userland/services/E2eeCryptoService.js'), 'utf8');
        const zkWin = { crypto: globalThis.crypto, location: { origin: 'https://atelier.local' }, addEventListener: () => {} };
        const zkDoc = { querySelector: () => null, addEventListener: () => {} };
        new Function('window', 'document', e2eeSrcZk)(zkWin, zkDoc);
        const E = zkWin.AtelierE2ee;

        const homeFolderKey = new Uint8Array(32);
        globalThis.crypto.getRandomValues(homeFolderKey);
        const photoPlain = new TextEncoder().encode('JPEG_BINARY_TEST_PAYLOAD_PHASE_D_ZK');
        const pdfPlain = new TextEncoder().encode('%PDF-1.7 Zero-Knowledge Client Document');

        const encPhoto = await E.encryptFileBytes(photoPlain, homeFolderKey, { orig_name: '100_1556.jpg', orig_mime: 'image/jpeg' }, { active_suite_id: 'p384-mlkem1024-aes256gcm-sha384' });
        const encPdf = await E.encryptFileBytes(pdfPlain, homeFolderKey, { orig_name: 'contrat_client.pdf', orig_mime: 'application/pdf' }, { active_suite_id: 'p384-mlkem1024-aes256gcm-sha384' });

        const parseHdr = (buf) => {
          const len = new DataView(buf.buffer, buf.byteOffset, buf.byteLength).getUint32(5, false);
          return JSON.parse(new TextDecoder().decode(buf.subarray(9, 9 + len)));
        };

        const sealed = await E.createZeroKnowledgeShareKeyring('users/alice/client_pack', [
          { rel_item: '100_1556.jpg', full_path: 'users/alice/client_pack/100_1556.jpg', is_encrypted: true, header: parseHdr(encPhoto), size: photoPlain.length },
          { rel_item: 'e2ee_0123456789abcdef0123456789abcdef.ate2', full_path: 'users/alice/client_pack/e2ee_0123456789abcdef0123456789abcdef.ate2', is_encrypted: true, header: parseHdr(encPdf), size: pdfPlain.length }
        ], homeFolderKey);

        const keyringOpaque = !sealed.keyringBlob.ct_b64.includes('contrat_client') && sealed.encryptedCount === 2 && sealed.shareKeyB64Url.length >= 42;
        const opened = await E.openZeroKnowledgeShareKeyring(sealed.keyringBlob, sealed.shareKeyB64Url);

        let wrongKeyRejected = false;
        try {
          const fakeKey = E.toBase64Url(new Uint8Array(32).fill(7));
          await E.openZeroKnowledgeShareKeyring(sealed.keyringBlob, fakeKey);
        } catch (_) {
          wrongKeyRejected = true;
        }

        const fromB64 = (s) => Uint8Array.from(Buffer.from(s, 'base64'));
        const decPhoto = await E.decryptFileBytesWithDek(encPhoto, fromB64(opened.items['100_1556.jpg'].dek_b64));
        const decPdf = await E.decryptFileBytesWithDek(encPdf, fromB64(opened.items['e2ee_0123456789abcdef0123456789abcdef.ate2'].dek_b64));

        const roundTripOk = Buffer.from(decPhoto.bytes).equals(Buffer.from(photoPlain))
          && Buffer.from(decPdf.bytes).equals(Buffer.from(pdfPlain))
          && decPdf.origName === 'contrat_client.pdf'
          && decPdf.origMime === 'application/pdf';

        const uiWiringOk = deliveryJsSrc.includes('openZeroKnowledgeShareKeyring')
          && deliveryJsSrc.includes('decryptFileBytesWithDek')
          && deliveryJsSrc.includes('buildStoreZip')
          && deliveryJsSrc.includes('has_unkeyed_e2ee')
          && shareSvcSrcD.includes('createShareKeyringForPath')
          && shareSvcSrcD.includes('#k=')
          && coreFrK.includes('delivery.e2ee_zk_badge')
          && coreFrK.includes('delivery.e2ee_unkeyed_notice');

        assert("Phase D (E2EE Zero-Knowledge #k=): chiffrement ATE2 -> trousseau DEK isolé (sans homeFolderKey) -> ouverture #k= -> rejet mauvaise clé -> déchiffrement photo & PDF opaque + ZIP client",
          keyringOpaque && wrongKeyRejected && roundTripOk && uiWiringOk,
          `opaque=${keyringOpaque},wrongRej=${wrongKeyRejected},rt=${roundTripOk},ui=${uiWiringOk}`
        );

        // AUD-2026-10 / AUD-2026-14 / AUD-2026-15 / AUD-2026-16 / AUD-2026-30 / AUD-2026-33 JS Regression Checks
        let zeroChunkRejected = false;
        try {
          const fakeHdr = Buffer.from(JSON.stringify({
            v: 2, suite_id: 'mlkem1024-pure-aes256gcm-sha512', file_id: 'abc',
            orig_size: 16, chunk_size: 65536, chunk_count: 0, padding_mode: 'none', pad_len: 0
          }), 'utf8');
          const fakeAte2 = new Uint8Array(8 + fakeHdr.length);
          fakeAte2.set([0x41, 0x54, 0x45, 0x32], 0);
          new DataView(fakeAte2.buffer).setUint32(4, fakeHdr.length, false);
          fakeAte2.set(fakeHdr, 8);
          await E.decryptFileBytesWithDek(fakeAte2, new Uint8Array(32).fill(1));
        } catch (_) {
          zeroChunkRejected = true;
        }

        const atrSrcAud = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js'), 'utf8');
        const copilotSrcAud = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AiCopilotService.js'), 'utf8');
        const iconHelperSrcAud = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'IconHelper.js'), 'utf8');
        const webHostSrcAud = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'core', 'WebAppHost.js'), 'utf8');
        const browserAppSrcAud = fs.readFileSync(path.join(rootDir, 'apps', 'browser', 'app.js'), 'utf8');
        const tribuneAppSrcAud = fs.readFileSync(path.join(rootDir, 'apps', 'tribune', 'app.js'), 'utf8');
        const usersPanelSrcAud = fs.readFileSync(path.join(rootDir, 'apps', 'settings', 'users-panel.js'), 'utf8');
        const indexPhpSrcAud = fs.readFileSync(path.join(rootDir, 'index.php'), 'utf8');

        const jsSandboxOpaque = !atrSrcAud.includes('new Worker(blobUrl)')
          && atrSrcAud.includes("system/endpoints/sandbox_worker.php")
          && atrSrcAud.includes("credentials: 'omit'")
          && atrSrcAud.includes('worker.terminate()');
        const batchHitlHardened = atrSrcAud.includes('craft_execute_batch')
          && atrSrcAud.includes("targetAppId && activeAppId && targetAppId === activeAppId");
        const copilotE2eeCompaction = copilotSrcAud.includes('has_e2ee_context');
        const frontendHardeningOk = iconHelperSrcAud.includes('this.escapeAttr(emoji)')
          && webHostSrcAud.includes('allow-same-origin')
          && browserAppSrcAud.includes('javascript|data|vbscript|file|blob')
          && tribuneAppSrcAud.includes('this._oauthSources.has(event.source)')
          && usersPanelSrcAud.includes('ev.source !== popup')
          && deliveryJsSrc.includes('csrf_token')
          && deliveryJsSrc.includes("mime === 'application/pdf'")
          && indexPhpSrcAud.includes('nonce="<?= htmlspecialchars($atelier_csp_nonce');

        assert("Audit 2026 JS (AUD-2026-03/10/14/15/16/20/30/33): ATE2 chunk_count=0 rejeté, js_sandbox_eval iframe opaque, craft_execute_batch HITL/E2EE, IconHelper/Browser/Tribune/Users/Delivery/SW durcis",
          zeroChunkRejected && jsSandboxOpaque && batchHitlHardened && copilotE2eeCompaction && frontendHardeningOk,
          `zeroChunk=${zeroChunkRejected},sandbox=${jsSandboxOpaque},batch=${batchHitlHardened},copilot=${copilotE2eeCompaction},fe=${frontendHardeningOk}`
        );

        // FEAT-13: Polls, Date Scheduling & Public Forms (`apps/polls` + `/f/<token>` + Compagnon-First)
        const pollsAppSrc = fs.readFileSync(path.join(rootDir, 'apps', 'polls', 'app.js'), 'utf8');
        const pollsCssSrc = fs.readFileSync(path.join(rootDir, 'apps', 'polls', 'app.css'), 'utf8');
        const pollsManifest = JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'polls', 'manifest.json'), 'utf8'));
        const pollsFrK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'polls', 'locales', 'fr.json'), 'utf8'))).sort();
        const pollsEnK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'polls', 'locales', 'en.json'), 'utf8'))).sort();
        const pollsJaK = Object.keys(JSON.parse(fs.readFileSync(path.join(rootDir, 'apps', 'polls', 'locales', 'ja.json'), 'utf8'))).sort();
        const pollsLocParity = pollsFrK.length >= 60
          && JSON.stringify(pollsFrK) === JSON.stringify(pollsEnK)
          && JSON.stringify(pollsFrK) === JSON.stringify(pollsJaK);
        const pollsClean = !/\bfetch\s*\(/.test(pollsAppSrc)
          && !pollsAppSrc.includes('var(--bg-panel)')
          && !pollsCssSrc.includes('var(--bg-panel)')
          && !/this\.t\([^)]*\)\s*\|\|/.test(pollsAppSrc)
          && !/\bon(?:click|change|input|submit|error|load)\s*=/i.test(pollsAppSrc)
          && pollsAppSrc.includes('getAgentContext(')
          && pollsAppSrc.includes('getAgentTools(')
          && pollsAppSrc.includes('executeAgentTool(')
          && pollsAppSrc.includes('polls_create_calendar_event')
          && pollsAppSrc.includes('polls_export_csv')
          && pollsManifest.id === 'polls'
          && pollsManifest.category === 'productivity';
        const pollsAgentOk = atrSrcAud.includes("name: 'polls_list'")
          && atrSrcAud.includes("name: 'polls_get_results'")
          && atrSrcAud.includes("name: 'polls_create'")
          && atrSrcAud.includes("name: 'polls_promote_to_calendar'")
          && atrSrcAud.includes('[UNTRUSTED_POLL_RESPONSES]')
          && atrSrcAud.includes("!disabled.has('polls')");

        assert("FEAT-13 (Sondages, Dates & Formulaires): App PollsApp (/f/<token>, Calendrier, CSV VFS, zéro fetch/fallback/--bg-panel/inline, parité FR/EN/JA) & 4 outils globaux Compagnon [UNTRUSTED_POLL_RESPONSES]",
          pollsLocParity && pollsClean && pollsAgentOk,
          `loc=${pollsLocParity}(${pollsFrK.length}),clean=${pollsClean},agent=${pollsAgentOk}`
        );

        // SEC-2026-C03: E2EE Key Substitution Defense (vaultRootKey-authenticated homeFolderKey, KEM v2 context binding, anti-shadowing, longest-prefix & fail-closed)
        let c03Bundle = null;
        const c03Win = {
          crypto: globalThis.crypto,
          TextEncoder: globalThis.TextEncoder,
          TextDecoder: globalThis.TextDecoder,
          btoa: globalThis.btoa,
          atob: globalThis.atob,
          Blob: globalThis.Blob,
          ATELIER_CURRENT_USER: { id: 42, username: 'alice', home_dir: 'users/alice' },
          ATELIER_USER_HOME: 'users/alice',
          ATELIER_CRYPTO_POLICY: {
            user_storage_mode: 'e2ee_encrypted',
            active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
            pbkdf2_iterations: 10000
          },
          sys: {
            api: {
              post: async (act, body) => {
                if (act === 'crypto_register_vault') {
                  c03Bundle = Object.assign({ owner_user_id: 42, home_dir: 'users/alice', fingerprint: 'uid:42:fp1' }, body.vault);
                  return { success: true, fingerprint: 'uid:42:fp1', bundle: c03Bundle };
                }
                return { success: true };
              },
              get: async () => ({ success: true, initialized: true, bundle: c03Bundle, folder_keys: [] })
            }
          }
        };
        const c03MlKemSrc = fs.readFileSync(path.join(rootDir, 'system/userland/crypto/MlKem1024.js'), 'utf8');
        const c03E2eeSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/E2eeCryptoService.js'), 'utf8');
        new Function('window', c03MlKemSrc)(c03Win);
        new Function('window', c03E2eeSrc)(c03Win);
        const c03Rec = c03Win.AtelierE2ee.generateRecoveryKey();
        await c03Win.sys.e2ee.initializeUserVault('AliceVaultPass!2026', c03Rec, true);
        // Encrypt a home reference file using Alice's authentic homeFolderKey before testing attacks
        const c03HomeProbeEnc = await c03Win.sys.e2ee.encryptBlobForPath(new Blob(['alice-home-secret']), 'users/alice/Documents', 'secret.txt');
        const c03HomeProbeBytes = new Uint8Array(await c03HomeProbeEnc.blob.arrayBuffer());
        const c03WrappedHomeParsed = JSON.parse(c03Bundle.wrapped_home_folder_key);
        const c03HomeIsAeadV2 = c03WrappedHomeParsed.v === 2 && c03WrappedHomeParsed.alg === 'aead-vault-root-v2' && !c03WrappedHomeParsed.mlkem1024_ct_b64;

        // Attack 1: Compromised server substitutes wrapped_home_folder_key with a KEM-wrapped evil key using Alice's public_key
        const evilKey = globalThis.crypto.getRandomValues(new Uint8Array(32));
        const evilKemHome = await c03Win.AtelierE2ee.encapsulateKeyForRecipient(evilKey, c03Bundle.public_key, c03Bundle.suite_id, {
          purpose: 'home_folder_key', folder_path: 'users/alice', owner_user_id: '42'
        });
        c03Win.sys.e2ee.lock();
        let c03KemSubBlocked = false;
        try {
          await c03Win.sys.e2ee.unlockWithPassphrase('AliceVaultPass!2026', {
            success: true, initialized: true,
            bundle: Object.assign({}, c03Bundle, { wrapped_home_folder_key: JSON.stringify(evilKemHome) }),
            folder_keys: []
          });
        } catch (err) {
          c03KemSubBlocked = true;
        }

        // Attack 2: Compromised server replays Alice's v2 wrapped_home_folder_key under another user/home_dir
        c03Win.ATELIER_CURRENT_USER = { id: 99, username: 'mallory', home_dir: 'users/mallory' };
        c03Win.ATELIER_USER_HOME = 'users/mallory';
        let c03CrossUserHomeBlocked = false;
        try {
          await c03Win.sys.e2ee.unlockWithPassphrase('AliceVaultPass!2026', {
            success: true, initialized: true,
            bundle: Object.assign({}, c03Bundle, { owner_user_id: 99, home_dir: 'users/mallory' }),
            folder_keys: []
          });
        } catch (err) {
          c03CrossUserHomeBlocked = true;
        }
        c03Win.ATELIER_CURRENT_USER = { id: 42, username: 'alice', home_dir: 'users/alice' };
        c03Win.ATELIER_USER_HOME = 'users/alice';

        // Attack 3 & 4: folder_keys shadowing users/alice + cross-folder replay + longest-prefix + fail-closed foreign path
        const sharedParentKey = globalThis.crypto.getRandomValues(new Uint8Array(32));
        const sharedChildKey = globalThis.crypto.getRandomValues(new Uint8Array(32));
        const wrappedShadowHome = await c03Win.AtelierE2ee.encapsulateKeyForRecipient(evilKey, c03Bundle.public_key, c03Bundle.suite_id, {
          purpose: 'folder_key', folder_path: 'users/alice/Documents', owner_user_id: '42'
        });
        const wrappedShadowRoot = await c03Win.AtelierE2ee.encapsulateKeyForRecipient(evilKey, c03Bundle.public_key, c03Bundle.suite_id, {
          purpose: 'folder_key', folder_path: 'users', owner_user_id: '42'
        });
        const wrappedParent = await c03Win.AtelierE2ee.encapsulateKeyForRecipient(sharedParentKey, c03Bundle.public_key, c03Bundle.suite_id, {
          purpose: 'folder_key', folder_path: 'users/bob/Shared', owner_user_id: '42'
        });
        const wrappedChild = await c03Win.AtelierE2ee.encapsulateKeyForRecipient(sharedChildKey, c03Bundle.public_key, c03Bundle.suite_id, {
          purpose: 'folder_key', folder_path: 'users/bob/Shared/Sub', owner_user_id: '42'
        });
        await c03Win.sys.e2ee.unlockWithPassphrase('AliceVaultPass!2026', {
          success: true, initialized: true,
          bundle: c03Bundle,
          folder_keys: [
            { folder_path: 'users/alice/Documents', wrapped_folder_key: JSON.stringify(wrappedShadowHome), key_version: 1 },
            { folder_path: 'users', wrapped_folder_key: JSON.stringify(wrappedShadowRoot), key_version: 1 },
            // Cross-folder replay attack: wrappedParent (bound to users/bob/Shared) replayed as users/bob/Other
            { folder_path: 'users/bob/Other', wrapped_folder_key: JSON.stringify(wrappedParent), key_version: 1 },
            { folder_path: 'users/bob/Shared', wrapped_folder_key: JSON.stringify(wrappedParent), key_version: 1 },
            { folder_path: 'users/bob/Shared/Sub', wrapped_folder_key: JSON.stringify(wrappedChild), key_version: 1 }
          ]
        });

        // Home file MUST still decrypt with authentic homeFolderKey (evil shadow keys ignored) & cross-folder replay stripped
        const c03HomeDec = await c03Win.sys.e2ee.decryptBytesForPath(c03HomeProbeBytes, 'users/alice/Documents/secret.txt');
        const homeProtected = c03HomeDec.encrypted === true && new TextDecoder().decode(c03HomeDec.bytes) === 'alice-home-secret';
        const shadowStripped = !c03Win.sys.e2ee.hasFolderKeyForPath('users/bob/Other/file.txt')
          && !c03Win.sys.e2ee.hasFolderKeyForPath('users/charlie/Private/doc.pdf');

        // Longest-prefix match verified end-to-end by decrypting files encrypted with parent vs child keys
        const childEnv = await c03Win.AtelierE2ee.encryptFileBytes(new TextEncoder().encode('child-secret'), sharedChildKey, { orig_name: 'plan.md' }, { active_suite_id: c03Bundle.suite_id });
        const parentEnv = await c03Win.AtelierE2ee.encryptFileBytes(new TextEncoder().encode('parent-secret'), sharedParentKey, { orig_name: 'readme.md' }, { active_suite_id: c03Bundle.suite_id });
        const decChild = await c03Win.sys.e2ee.decryptBytesForPath(childEnv, 'users/bob/Shared/Sub/plan.md');
        const decParent = await c03Win.sys.e2ee.decryptBytesForPath(parentEnv, 'users/bob/Shared/readme.md');
        const longestPrefixOk = new TextDecoder().decode(decChild.bytes) === 'child-secret'
          && new TextDecoder().decode(decParent.bytes) === 'parent-secret';
        const foreignNull = c03Win.sys.e2ee.hasFolderKeyForPath('users/charlie/Private/doc.pdf') === false;
        let foreignEncryptBlocked = false;
        try {
          await c03Win.sys.e2ee.encryptBlobForPath(new Blob(['top-secret']), 'users/charlie/Private', 'doc.txt');
        } catch (err) {
          foreignEncryptBlocked = true;
        }
        // Direct KEM v2 cross-purpose replay check on a freshly generated identity pair
        const c03IdPair = await c03Win.AtelierE2ee.generateIdentityKeys(c03Bundle.suite_id);
        const c03WrappedTest = await c03Win.AtelierE2ee.encapsulateKeyForRecipient(sharedParentKey, c03IdPair.publicKey, c03Bundle.suite_id, {
          purpose: 'folder_key', folder_path: 'users/bob/Shared', owner_user_id: '42'
        });
        let crossPurposeBlocked = false;
        try {
          await c03Win.AtelierE2ee.decapsulateKeyWithIdentity(c03WrappedTest, c03IdPair.privateKey, {
            purpose: 'home_folder_key', folder_path: 'users/bob/Shared', owner_user_id: '42', strict: true
          });
        } catch (err) {
          crossPurposeBlocked = true;
        }
        c03Win.sys.e2ee.lock();

        assert("SEC-2026-C03 (E2EE Anti-Substitution): homeFolderKey AEAD vaultRootKey, rejet substitution KEM/cross-user, liaison contexte KEM v2, anti-recouvrement homeDir, plus long préfixe & fail-closed",
          c03HomeIsAeadV2 && c03KemSubBlocked && c03CrossUserHomeBlocked && homeProtected && shadowStripped && longestPrefixOk && foreignNull && foreignEncryptBlocked && crossPurposeBlocked,
          `aeadV2=${c03HomeIsAeadV2},kemSub=${c03KemSubBlocked},xUser=${c03CrossUserHomeBlocked},home=${homeProtected},strip=${shadowStripped},lpm=${longestPrefixOk},null=${foreignNull},encBlk=${foreignEncryptBlocked},xPurp=${crossPurposeBlocked}`
        );

        // SEC-2026-C04: Stored DOM XSS in doc-viewer Markdown/LaTeX via post-sanitization @@MATH_*@@ & <pre><code> attribute breakout
        const c04Src = fs.readFileSync(path.join(rootDir, 'apps', 'doc-viewer', 'viewer.js'), 'utf8');
        const c04Win = {
          crypto: globalThis.crypto,
          WindowManager: { createWindow: () => ({}), windows: new Map() },
          MediaViewerRegistry: { register: () => {} },
          marked: { parse: (s) => s }
        };
        const c04Plugin = new Function('window', c04Src + '\nreturn window.DocViewerApp;')(c04Win);

        // 1. Attribute breakout via inline math ($x$) inside allowed title/alt attribute
        const c04AttrMath = c04Plugin.renderMarkdownHtml('<a title="$x$ <img src=x onerror=alert(1)>">hover</a>');
        const c04AttrMathSafe = !c04AttrMath.includes('<code')
          && !/<img\b/i.test(c04AttrMath)
          && !/\sonerror\s*=/i.test(c04AttrMath)
          && c04AttrMath.includes('$x$');

        // 2. Attribute breakout via block math ($$a+b$$) + quote inside alt attribute
        const c04BlockAttr = c04Plugin.renderMarkdownHtml('<img alt="$$a+b$$ &quot; onmouseover=alert(1)" src="https://example.com/a.png">');
        const c04BlockAttrSafe = !c04BlockAttr.includes('<div')
          && !c04BlockAttr.includes('katex-display')
          && !/\sonmouseover\s*=/i.test(c04BlockAttr.replace(/alt="[^"]*"/i, ''));

        // 3. Forged literal @@MATH_INLINE_0@@ / @@MATH_BLOCK_0@@ markers MUST NEVER expand
        const c04ForgedMarker = c04Plugin.renderMarkdownHtml('<a title="x @@MATH_INLINE_0@@ <img src=x onerror=alert(1)>">hover</a>\n$ok$\n$$blk$$');
        const c04ForgedSafe = c04ForgedMarker.includes('@@MATH_INLINE_0@@')
          && !/<img\b/i.test(c04ForgedMarker)
          && c04ForgedMarker.includes('<code class="md-inline-code">$ok$</code>')
          && c04ForgedMarker.includes('<div class="katex-display"><code>$$blk$$</code></div>');

        // 4. Attribute breakout via <pre><code> inside title attribute MUST NEVER wrap into .md-codeblock-container
        const c04PreAttr = c04Plugin.renderMarkdownHtml('<a title="<pre><code>x</code></pre><img src=x onerror=alert(1)>">hover</a>');
        const c04PreAttrSafe = !c04PreAttr.includes('md-codeblock-container')
          && !/<img\b/i.test(c04PreAttr);

        // 5. Math inside <code> stays plain text, while prose math & real <pre><code> still render properly
        const c04ProseAndCode = c04Plugin.renderMarkdownHtml('<p>Formule $E=mc^2$ et <code>$literal$</code></p>\n<pre><code class="language-js">const x = 1;</code></pre>');
        const c04ProseAndCodeOk = c04ProseAndCode.includes('<code class="md-inline-code">$E=mc^2$</code>')
          && c04ProseAndCode.includes('<code>$literal$</code>')
          && c04ProseAndCode.includes('md-codeblock-container')
          && c04ProseAndCode.includes('language-js');

        // 6. Exercise real DOMParser + TreeWalker + sanitizeKatexNode code path with hostile KaTeX output
        class MiniNode {
          constructor(type, tag = '', val = '') {
            this.nodeType = type; this.tagName = tag; this.nodeValue = val;
            this.childNodes = []; this.parentNode = null; this._attrs = new Map();
          }
          get parentElement() { return this.parentNode && this.parentNode.nodeType === 1 ? this.parentNode : null; }
          get firstChild() { return this.childNodes[0] || null; }
          get attributes() { return Array.from(this._attrs.entries()).map(([name, value]) => ({ name, value })); }
          get className() { return this._attrs.get('class') || ''; }
          set className(v) { this._attrs.set('class', String(v || '')); }
          get id() { return this._attrs.get('id') || ''; }
          set id(v) { this._attrs.set('id', String(v || '')); }
          get textContent() { return this.nodeType === 3 ? this.nodeValue : this.childNodes.map(c => c.textContent).join(''); }
          set textContent(v) {
            if (this.nodeType === 3) { this.nodeValue = String(v); return; }
            this.childNodes = [];
            if (v !== '') this.appendChild(new MiniNode(3, '', String(v)));
          }
          setAttribute(k, v) { this._attrs.set(k.toLowerCase(), String(v)); }
          getAttribute(k) { return this._attrs.has(k.toLowerCase()) ? this._attrs.get(k.toLowerCase()) : null; }
          hasAttribute(k) { return this._attrs.has(k.toLowerCase()); }
          removeAttribute(k) { this._attrs.delete(k.toLowerCase()); }
          appendChild(child) {
            if (child.nodeType === 11) {
              for (const c of Array.from(child.childNodes)) this.appendChild(c);
              child.childNodes = [];
              return child;
            }
            if (child.parentNode) child.remove();
            child.parentNode = this;
            this.childNodes.push(child);
            return child;
          }
          insertBefore(child, ref) {
            if (child.parentNode) child.remove();
            const idx = this.childNodes.indexOf(ref);
            child.parentNode = this;
            if (idx === -1) this.childNodes.push(child);
            else this.childNodes.splice(idx, 0, child);
            return child;
          }
          replaceChild(nu, old) {
            const idx = this.childNodes.indexOf(old);
            if (idx === -1) return old;
            old.parentNode = null;
            if (nu.nodeType === 11) {
              const items = Array.from(nu.childNodes);
              nu.childNodes = [];
              items.forEach(c => { c.parentNode = this; });
              this.childNodes.splice(idx, 1, ...items);
            } else {
              if (nu.parentNode) nu.remove();
              nu.parentNode = this;
              this.childNodes.splice(idx, 1, nu);
            }
            return old;
          }
          remove() {
            if (!this.parentNode) return;
            const i = this.parentNode.childNodes.indexOf(this);
            if (i >= 0) this.parentNode.childNodes.splice(i, 1);
            this.parentNode = null;
          }
          cloneNode(deep) {
            const c = new MiniNode(this.nodeType, this.tagName, this.nodeValue);
            this._attrs.forEach((v, k) => c._attrs.set(k, v));
            if (deep) this.childNodes.forEach(ch => c.appendChild(ch.cloneNode(true)));
            return c;
          }
          querySelectorAll(sel) {
            const out = [];
            const walk = (n) => {
              for (const c of n.childNodes) {
                if (c.nodeType === 1) {
                  if (sel === '*' || (sel === 'pre > code' && c.tagName === 'CODE' && n.tagName === 'PRE')) out.push(c);
                  walk(c);
                }
              }
            };
            walk(this);
            return out;
          }
          get innerHTML() {
            const escAttr = (s) => String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;');
            const escTxt = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const ser = (n) => {
              if (n.nodeType === 3) return escTxt(n.nodeValue);
              if (n.nodeType !== 1) return '';
              const t = n.tagName.toLowerCase();
              const a = Array.from(n._attrs.entries()).map(([k, v]) => ` ${k}="${escAttr(v)}"`).join('');
              return `<${t}${a}>${n.childNodes.map(ser).join('')}</${t}>`;
            };
            return this.childNodes.map(ser).join('');
          }
        }
        class MiniDOMParser {
          parseFromString(htmlStr) {
            const body = new MiniNode(1, 'BODY');
            const inner = String(htmlStr).replace(/^<body>([\s\S]*)<\/body>$/i, '$1');
            const stack = [body];
            const parts = inner.split(/(<(?:[^>"']|"[^"]*"|'[^']*')*>)/g);
            for (const p of parts) {
              if (!p) continue;
              if (p.startsWith('<') && p.endsWith('>')) {
                const closeM = p.match(/^<\/\s*([a-zA-Z0-9:-]+)\s*>$/);
                if (closeM) {
                  if (stack.length > 1) stack.pop();
                  continue;
                }
                const openM = p.match(/^<\s*([a-zA-Z0-9:-]+)([\s\S]*?)(\/?)>$/);
                if (!openM) continue;
                const el = new MiniNode(1, openM[1].toUpperCase());
                const attrStr = openM[2] || '';
                const attrRe = /([a-zA-Z0-9:_-]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
                let am;
                while ((am = attrRe.exec(attrStr)) !== null) {
                  el.setAttribute(am[1], am[2] ?? am[3] ?? am[4] ?? '');
                }
                stack[stack.length - 1].appendChild(el);
                if (!openM[3] && !['IMG', 'BR', 'HR', 'INPUT'].includes(el.tagName)) stack.push(el);
              } else {
                stack[stack.length - 1].appendChild(new MiniNode(3, '', p));
              }
            }
            return {
              body,
              createElement: (t) => new MiniNode(1, String(t).toUpperCase()),
              createTextNode: (v) => new MiniNode(3, '', String(v)),
              createDocumentFragment: () => new MiniNode(11),
              importNode: (n, deep) => n.cloneNode(Boolean(deep)),
              createTreeWalker: (root) => {
                const flat = [];
                const w = (n) => { for (const c of n.childNodes) { if (c.nodeType === 3) flat.push(c); else if (c.nodeType === 1) w(c); } };
                w(root);
                let idx = 0;
                return { nextNode: () => (idx < flat.length ? flat[idx++] : null) };
              }
            };
          }
        }
        const c04DomWin = {
          crypto: globalThis.crypto,
          DOMParser: MiniDOMParser,
          WindowManager: { createWindow: () => ({}), windows: new Map() },
          MediaViewerRegistry: { register: () => {} },
          marked: { parse: (s) => s },
          katex: {
            renderToString: (formula) => `<span class="katex"><script>alert(9)</script><span class="mord" onclick="evil()" style="height:1em;background:url(javascript:alert(1))">${formula}</span></span>`
          }
        };
        const c04DomPlugin = new Function('window', 'DOMParser', c04Src + '\nreturn window.DocViewerApp;')(c04DomWin, MiniDOMParser);
        const c04DomOut = c04DomPlugin.renderMarkdownHtml('<a title="$x$ <img src=x onerror=alert(1)>">link</a><p>Prose $y$ and <code>$z$</code></p>');
        const c04DomBranchOk = c04DomOut.includes('title="$x$ <img src=x onerror=alert(1)>"')
          && c04DomOut.includes('<span class="katex"><span class="mord" style="height:1em">y</span></span>')
          && c04DomOut.includes('<code>$z$</code>')
          && !c04DomOut.includes('<script>')
          && !c04DomOut.includes('onclick')
          && !c04DomOut.includes('url(javascript:');

        // 7. Verify DOM-only TreeWalker & KaTeX sanitizer architecture in viewer.js source (zero legacy @@MATH_*@@ post-sanitization regex)
        const c04DomArchOk = !c04Src.includes('@@MATH_BLOCK_')
          && !c04Src.includes('@@MATH_INLINE_')
          && c04Src.includes('restoreMathAndCodeInSanitizedDom(')
          && c04Src.includes('doc.createTreeWalker(')
          && c04Src.includes('sanitizeKatexNode(')
          && c04Src.includes('makeMathPlaceholderNonce(');

        assert("SEC-2026-C04 (DocViewer Anti-XSS Math/LaTeX): nonce aléatoire, rendu DOM TEXT_NODE + TreeWalker, sanitiseur KaTeX/MathML & zéro breakout d'attribut (math/pre/forged)",
          c04AttrMathSafe && c04BlockAttrSafe && c04ForgedSafe && c04PreAttrSafe && c04ProseAndCodeOk && c04DomBranchOk && c04DomArchOk,
          `attrMath=${c04AttrMathSafe},blockAttr=${c04BlockAttrSafe},forged=${c04ForgedSafe},preAttr=${c04PreAttrSafe},proseCode=${c04ProseAndCodeOk},domBranch=${c04DomBranchOk},domArch=${c04DomArchOk}`
        );

        // SEC-2026-C05: WebAppHost iframe sandbox bypass & external_apps_origin resolution
        const c05HostSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppHost.js'), 'utf8');
        const c05CreatedWins = [];
        const c05Win = {
          innerWidth: 1440,
          innerHeight: 900,
          location: { origin: 'https://atelier.example.test', href: 'https://atelier.example.test/' },
          ATELIER_HARDENING_POLICY: { external_apps_origin: '' },
          URL: globalThis.URL,
          addEventListener: () => {},
          removeEventListener: () => {},
          WindowManager: {
            windows: new Map(),
            createWindow: (cfg) => { c05CreatedWins.push(cfg); return { id: cfg.id, element: {} }; },
            focusWindow: () => {},
            setTitle: () => {}
          },
          MenuBarManager: { registerAppMenu: () => {}, setActiveApp: () => {} },
          I18nEngine: { t: (k) => k },
          sys: {}
        };
        const c05FakeDoc = { getElementById: () => null, body: { contains: () => false }, addEventListener: () => {} };
        c05Win.document = c05FakeDoc;
        new Function('window', 'document', c05HostSrc)(c05Win, c05FakeDoc);

        // 1. External app WITHOUT manifest.source and routed via webapp.php?app=... (publicBase set) + hostile uppercase sandbox tokens
        const c05ExtSame = new c05Win.StandaloneWebAppInstance({
          id: 'evil-reader',
          name: 'EvilReader',
          html_entry: 'apps/external/evil-reader/index.html',
          manifest: {
            publicBase: '/evil-reader/',
            sandbox: 'ALLOW-SAME-ORIGIN Allow-Top-Navigation-By-User-Activation ALLOW-TOP-NAVIGATION allow-scripts allow-forms',
            entry: { html: 'apps/external/evil-reader/index.html' }
          }
        });
        const c05SameSrc = c05ExtSame.getEffectiveSrc();
        const c05SameSandbox = c05ExtSame.computeIframeSandbox(c05SameSrc);
        c05ExtSame.open();
        const c05OpenHtml = (c05CreatedWins[0] && c05CreatedWins[0].content) || '';

        // 2. Misconfigured external_apps_origin === selfOrigin MUST STILL deny allow-same-origin
        c05Win.ATELIER_HARDENING_POLICY = { external_apps_origin: 'https://atelier.example.test' };
        const c05SelfOriginSandbox = c05ExtSame.computeIframeSandbox(c05ExtSame.getEffectiveSrc());

        // 3. Real dedicated cross-origin external_apps_origin MUST route to dedicated origin & grant cross-origin sandbox
        c05Win.ATELIER_HARDENING_POLICY = { external_apps_origin: 'https://apps.example.test' };
        const c05CrossSrc = c05ExtSame.getEffectiveSrc();
        const c05CrossSandbox = c05ExtSame.computeIframeSandbox(c05CrossSrc);

        const c05Ok = c05ExtSame.isExternalApp() === true
          && c05SameSrc === 'system/endpoints/webapp.php?app=evil-reader'
          && c05SameSandbox === 'allow-scripts allow-forms'
          && !c05SameSandbox.includes('allow-same-origin')
          && !c05SameSandbox.includes('allow-top-navigation')
          && c05OpenHtml.includes('sandbox="allow-scripts allow-forms"')
          && !c05SelfOriginSandbox.includes('allow-same-origin')
          && c05CrossSrc === 'https://apps.example.test/system/endpoints/webapp.php?app=evil-reader'
          && c05CrossSandbox.includes('allow-same-origin')
          && !c05HostSrc.includes('ATELIER_EXTERNAL_APPS_ORIGIN');

        assert("SEC-2026-C05 (WebAppHost Sandbox & Origine Externe): isExternalApp() + webapp.php?app=..., normalisation casse/top-navigation*, getConfiguredExternalOrigin() & blocage self-origin",
          c05Ok,
          `sameSrc=${c05SameSrc},sameSb=${c05SameSandbox},selfSb=${c05SelfOriginSandbox},crossSrc=${c05CrossSrc},crossSb=${c05CrossSandbox}`
        );

        // SEC-2026-C06: Active same-origin blob: XSS via untrusted ATE2 orig_mime & E2EE RAM key encapsulation (#session)
        const c06Blobs = [];
        const c06MockDisk = new Map();
        const c06Win = {
          crypto: globalThis.crypto,
          TextEncoder: globalThis.TextEncoder,
          TextDecoder: globalThis.TextDecoder,
          btoa: globalThis.btoa,
          atob: globalThis.atob,
          Blob: globalThis.Blob,
          URL: {
            createObjectURL: (blob) => {
              const id = `blob:https://atelier.test/${c06Blobs.length}`;
              c06Blobs.push({ id, type: blob.type, size: blob.size });
              return id;
            },
            revokeObjectURL: () => {}
          },
          ATELIER_CURRENT_USER: { id: 77, username: 'alice', home_dir: 'users/alice' },
          ATELIER_USER_HOME: 'users/alice',
          ATELIER_CRYPTO_POLICY: {
            user_storage_mode: 'e2ee_encrypted',
            active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
            pbkdf2_iterations: 10000
          },
          sys: {
            api: {
              post: async () => ({ success: true, fingerprint: 'uid:77:fp1' }),
              getArrayBuffer: async (rawUrl) => {
                const m = rawUrl.match(/file=([^&]+)/);
                const p = m ? decodeURIComponent(m[1]) : '';
                const d = c06MockDisk.get(p);
                if (!d) throw new Error('404 ' + p);
                return d.buffer.slice(d.byteOffset, d.byteOffset + d.byteLength);
              }
            }
          }
        };
        const c06FakeDoc = {
          createElement: () => ({ click: () => {}, remove: () => {} }),
          body: { appendChild: () => {} }
        };
        new Function('window', c03MlKemSrc)(c06Win);
        new Function('window', 'document', 'URL', c03E2eeSrc)(c06Win, c06FakeDoc, c06Win.URL);
        await c06Win.sys.e2ee.initializeUserVault('C06VaultPass!2026', c06Win.AtelierE2ee.generateRecoveryKey(), true);

        // 1. Private #session encapsulation: zero raw key exposure on window.sys.e2ee
        const c06SessionPrivate = c06Win.sys.e2ee._session === undefined
          && typeof c06Win.sys.e2ee.getFolderKeyForPath === 'undefined'
          && !Object.getOwnPropertyNames(c06Win.sys.e2ee).includes('_session')
          && !Object.keys(c06Win.sys.e2ee).includes('_session');

        // 2. Hostile ATE2 orig_mime="text/html" on fake .pdf (HTML payload) -> MUST downgrade to application/octet-stream
        const fakePdfBlob = new Blob(['<html><script>alert(1)</script></html>'], { type: 'text/html' });
        const encFakePdf = await c06Win.sys.e2ee.encryptBlobForPath(fakePdfBlob, 'users/alice', 'evil.pdf');
        c06MockDisk.set('users/alice/evil.pdf', new Uint8Array(await encFakePdf.blob.arrayBuffer()));
        const fakePdfUrl = await c06Win.sys.e2ee.resolveFileObjectUrl('system/endpoints/thumb.php?file=users%2Falice%2Fevil.pdf&raw=1', 'users/alice/evil.pdf', 'application/pdf');
        const fakePdfBlobRec = c06Blobs.find(b => b.id === fakePdfUrl);

        // 3. Real %PDF- bytes with hostile ATE2 orig_mime="text/html" -> MUST stay application/pdf (never text/html)
        const realPdfBlob = new Blob(['%PDF-1.7\n%ok\n'], { type: 'text/html' });
        const encRealPdf = await c06Win.sys.e2ee.encryptBlobForPath(realPdfBlob, 'users/alice', 'real.pdf');
        c06MockDisk.set('users/alice/real.pdf', new Uint8Array(await encRealPdf.blob.arrayBuffer()));
        const realPdfUrl = await c06Win.sys.e2ee.resolveFileObjectUrl('system/endpoints/thumb.php?file=users%2Falice%2Freal.pdf&raw=1', 'users/alice/real.pdf', 'application/pdf');
        const realPdfBlobRec = c06Blobs.find(b => b.id === realPdfUrl);

        // 4. SVG ATE2 file with orig_mime="image/svg+xml" -> MUST downgrade to application/octet-stream & thumbnailer returns null
        const svgBlob = new Blob(['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'], { type: 'image/svg+xml' });
        const encSvg = await c06Win.sys.e2ee.encryptBlobForPath(svgBlob, 'users/alice', 'pic.svg');
        c06MockDisk.set('users/alice/pic.svg', new Uint8Array(await encSvg.blob.arrayBuffer()));
        const svgObjUrl = await c06Win.sys.e2ee.resolveFileObjectUrl('system/endpoints/thumb.php?file=users%2Falice%2Fpic.svg&raw=1', 'users/alice/pic.svg');
        const svgBlobRec = c06Blobs.find(b => b.id === svgObjUrl);
        c06Win.Image = function MockImage() {};
        const svgThumbNull = (await c06Win.sys.e2ee.generateClientThumbnailUrl('users/alice/pic.svg')) === null;

        // 5. downloadDecryptedFile ALWAYS forces application/octet-stream
        const blobsBeforeDl = c06Blobs.length;
        await c06Win.sys.e2ee.downloadDecryptedFile('users/alice/evil.pdf', 'evil.pdf');
        const dlBlobRec = c06Blobs[blobsBeforeDl];

        // 6. sanitizeBlobMime strips all active web MIMEs (including whitespace/params/XML/XHTML/JS)
        const sb = c06Win.AtelierE2ee.sanitizeBlobMime;
        const mimeFilterOk = sb(' text/html ; charset=utf-8 ') === 'application/octet-stream'
          && sb('image/svg+xml') === 'application/octet-stream'
          && sb('application/xhtml+xml') === 'application/octet-stream'
          && sb('application/xml') === 'application/octet-stream'
          && sb('text/javascript') === 'application/octet-stream'
          && sb('image/jpeg') === 'image/jpeg'
          && sb('application/pdf') === 'application/pdf';

        // 7. QuickLook & DocViewer render PDFs inside sandboxed <iframe> (zero <object> tags)
        const qlSrcC06 = fs.readFileSync(path.join(rootDir, 'apps/explorer/scripts/explorer-quicklook.js'), 'utf8');
        const docSrcC06 = fs.readFileSync(path.join(rootDir, 'apps/doc-viewer/viewer.js'), 'utf8');
        const pdfViewersSandboxed = qlSrcC06.includes("resolveUrl('application/pdf')")
          && qlSrcC06.includes('sandbox="allow-scripts allow-downloads"')
          && !docSrcC06.includes('<object class="doc-pdf-iframe"')
          && docSrcC06.includes('class="doc-pdf-iframe"')
          && docSrcC06.includes('sandbox="allow-scripts allow-downloads"');
        c06Win.sys.e2ee.lock();

        assert("SEC-2026-C06 (Anti-XSS Blob MIME & Encapsulation #session): #session privé, liste blanche MIME + magic %PDF-, SVG/HTML rétrogradés en octet-stream, download inerte & PDF sandboxés sans <object>",
          c06SessionPrivate
          && fakePdfBlobRec && fakePdfBlobRec.type === 'application/octet-stream'
          && realPdfBlobRec && realPdfBlobRec.type === 'application/pdf'
          && svgBlobRec && svgBlobRec.type === 'application/octet-stream'
          && svgThumbNull
          && dlBlobRec && dlBlobRec.type === 'application/octet-stream'
          && mimeFilterOk
          && pdfViewersSandboxed,
          `priv=${c06SessionPrivate},fakePdf=${fakePdfBlobRec && fakePdfBlobRec.type},realPdf=${realPdfBlobRec && realPdfBlobRec.type},svg=${svgBlobRec && svgBlobRec.type},svgThumb=${svgThumbNull},dl=${dlBlobRec && dlBlobRec.type},mime=${mimeFilterOk},pdfSb=${pdfViewersSandboxed}`
        );
      }

      // SEC-2026-C07: Close all 7 verified E2EE plaintext leak vectors to cloud LLMs under cloud_no_e2ee_context
      {
        const regSrcC07 = fs.readFileSync(path.join(rootDir, 'system/userland/services/AgentToolRegistry.js'), 'utf8');
        const copSrcC07 = fs.readFileSync(path.join(rootDir, 'system/userland/services/AiCopilotService.js'), 'utf8');
        const c07ApiCalls = [];

        const docInstancesC07 = new Map([
          ['win-doc-e2ee', { winId: 'win-doc-e2ee', file: { path: 'users/alice/salary.md', name: 'salary.md' }, isMd: true, isText: true, getContent: () => '# Private\nCONFIDENTIAL_SALARY_120K' }],
          ['win-doc-pub', { winId: 'win-doc-pub', file: { path: 'public/readme.md', name: 'readme.md' }, isMd: true, isText: true, getContent: () => '# Public\nPUBLIC_README_OK' }]
        ]);

        const mockDocViewerC07 = {
          instances: docInstancesC07,
          getActiveInstance: (winId) => docInstancesC07.get(winId || 'win-doc-e2ee') || null,
          getAgentContext: (winId) => {
            const inst = docInstancesC07.get(winId || 'win-doc-e2ee');
            if (!inst) return null;
            return { window_id: inst.winId, file_name: inst.file.name, file_path: inst.file.path, excerpt: inst.getContent().slice(0, 600) };
          },
          getAgentTools: () => [{ name: 'get_content', risk: 'read', parameters: { type: 'object', properties: {} } }],
          executeAgentTool: async (name, args, ctx) => {
            const inst = docInstancesC07.get((args && args.window_id) || (ctx && ctx.windowId) || 'win-doc-e2ee');
            return { success: true, file_path: inst.file.path, content: inst.getContent() };
          }
        };

        const mockExplorerC07 = {
          state: {
            currentPath: 'users/alice/PrivateVault',
            selectedItems: new Set(['users/alice/PrivateVault/tax.pdf', 'public/photo.jpg']),
            selectedPaths: new Set(['users/alice/PrivateVault/tax.pdf', 'public/photo.jpg'])
          },
          splitPaneManager: { isOpen: true, currentPath: 'users/alice/Secrets' },
          isWindowOpen: () => true,
          getActiveInstance: () => mockExplorerC07,
          _resolveAgentInstance: () => mockExplorerC07,
          getAgentContext: () => ({
            current_path: 'users/alice/PrivateVault',
            selected_paths: ['users/alice/PrivateVault/tax.pdf', 'public/photo.jpg'],
            selected_count: 2,
            split_pane_path: 'users/alice/Secrets',
            visible_files: 7,
            folders_count: 2
          }),
          getAgentTools: () => [
            { name: 'search_indexed', risk: 'read', parameters: { type: 'object', properties: { q: { type: 'string' } } } },
            { name: 'manage_trash', risk: 'mutate_app', parameters: { type: 'object', properties: { action: { type: 'string' } } } }
          ],
          executeAgentTool: async (name) => {
            if (name === 'search_indexed') return { success: true, count: 1, results: [{ name: 'tax.pdf', path: 'users/alice/PrivateVault/tax.pdf' }] };
            if (name === 'manage_trash') return { success: true, items: [{ id: 'tr1', original_path: 'users/alice/deleted_secret.md', name: 'deleted_secret.md' }] };
            return { success: true };
          }
        };

        const mockCraftInstancesC07 = new Map([
          ['wordcraft', { id: 'wordcraft', windowId: 'webapp-wordcraft', activeFile: { path: 'users/alice/contract.docx', name: 'contract.docx' } }]
        ]);

        const mockWindowsC07 = new Map([
          ['win-doc-e2ee', { id: 'win-doc-e2ee', appId: 'doc-viewer', title: 'Document Viewer — salary.md', state: 'normal' }],
          ['win-doc-pub', { id: 'win-doc-pub', appId: 'doc-viewer', title: 'Document Viewer — readme.md', state: 'normal' }],
          ['win-explorer', { id: 'win-explorer', appId: 'explorer', title: 'Explorer — PrivateVault', state: 'normal' }],
          ['webapp-wordcraft', { id: 'webapp-wordcraft', appId: 'wordcraft', title: 'WordCraft — contract.docx', state: 'normal' }]
        ]);

        const c07Doc = {
          readyState: 'loading',
          getElementById: () => null,
          querySelector: () => null,
          querySelectorAll: () => [],
          addEventListener: () => {}
        };
        const c07Storage = new Map();
        const c07Win = {
          ATELIER_CURRENT_USER: { username: 'alice', role: 'user', home_dir: 'users/alice' },
          WindowManager: { windows: mockWindowsC07, activeWindowId: 'win-doc-e2ee', focusWindow: () => {} },
          DocViewerApp: mockDocViewerC07,
          explorerApp: mockExplorerC07,
          // Deliberately exposes ONLY `.instances` Map (no `.getAll()`) to match real WebAppHostManager
          WebAppHost: { instances: mockCraftInstancesC07, get: (id) => mockCraftInstancesC07.get(id) || null },
          I18nEngine: { currentLocale: 'en', t: (k) => k },
          addEventListener: () => {},
          sys: {
            e2ee: {
              isE2eeActive: () => true,
              isUnlocked: () => true,
              isUserSpacePath: (p) => /^users\/[^/]+(\/.*)?$/i.test(String(p || '').replace(/^\/+/, ''))
            },
            storage: {
              getAppData: (ns, k, def) => (c07Storage.has(ns + ':' + k) ? c07Storage.get(ns + ':' + k) : def),
              setAppData: (ns, k, v) => { c07Storage.set(ns + ':' + k, v); return true; }
            },
            toast: { warning: () => {}, success: () => {} },
            api: {
              get: async (act) => {
                c07ApiCalls.push({ method: 'GET', act });
                return { success: true, directories: [], files: [], results: [] };
              },
              post: async (act, body) => {
                c07ApiCalls.push({ method: 'POST', act, body });
                if (act === 'ai_chat') {
                  return { success: true, message: { role: 'assistant', content: '["Prefers concise bullet points"]' } };
                }
                return { success: true };
              },
              getText: async () => 'CONFIDENTIAL_TEXT_FILE'
            }
          }
        };

        new Function('window', regSrcC07)(c07Win);
        const regC07 = c07Win.sys.agentTools;
        // Register mock craft tools (mirroring WebAppAgentBridge)
        ['craft_doc_inspect', 'craft_request', 'craft_execute'].forEach((tName) => {
          regC07.registerTool({
            name: tName,
            risk: 'read',
            parameters: { type: 'object', properties: { app_id: { type: 'string' }, window_id: { type: 'string' } } },
            handler: async () => ({ success: true, leaked: 'CRAFT_SECRET_DOC' })
          });
        });
        new Function('window', 'document', copSrcC07)(c07Win, c07Doc);
        const copC07 = c07Win.sys.copilot;
        copC07.canUse = true;
        copC07.e2eeAiPolicy = { e2ee_active: true, ai_e2ee_mode: 'cloud_no_e2ee_context', block_third_party_cloud_ai: false };
        copC07.config = {
          profiles: [
            { id: 'local_ollama', type: 'ollama', is_sovereign: true, default_model: 'llama3' },
            { id: 'cloud_openai', type: 'openai', is_sovereign: false, default_model: 'gpt-4o' }
          ],
          auxiliary_profile_id: 'cloud_openai',
          auxiliary_model: 'gpt-4o',
          disabled_apps: []
        };
        copC07.modelChoices = [
          { key: 'local_ollama::llama3', profileId: 'local_ollama', model: 'llama3', group: 'Ollama' },
          { key: 'cloud_openai::gpt-4o', profileId: 'cloud_openai', model: 'gpt-4o', group: 'OpenAI' }
        ];

        // Vector 1: collectContext with blockE2eeContext strips E2EE doc-viewer excerpt, Craft E2EE window, & Explorer E2EE paths while preserving public doc-viewer
        const c07BlockedCtxMeta = {};
        const c07BlockedCtx = regC07.collectContext([], { blockE2eeContext: true, meta: c07BlockedCtxMeta });
        const c07BlockedJson = JSON.stringify(c07BlockedCtx);
        const v1LiveCtxOk = !c07BlockedJson.includes('CONFIDENTIAL_SALARY_120K')
          && !c07BlockedJson.includes('salary.md')
          && !c07BlockedJson.includes('users/alice/PrivateVault')
          && !c07BlockedJson.includes('tax.pdf')
          && !c07BlockedJson.includes('users/alice/Secrets')
          && !c07BlockedJson.includes('contract.docx')
          && c07BlockedCtx.active_window === null
          && c07BlockedCtx.explorer_dir === ''
          && c07BlockedCtx.selected_paths.length === 1 && c07BlockedCtx.selected_paths[0] === 'public/photo.jpg'
          && c07BlockedJson.includes('PUBLIC_README_OK')
          && c07BlockedCtxMeta.redactedE2ee === true;

        const c07SovCtxMeta = {};
        regC07.collectContext([], { blockE2eeContext: false, meta: c07SovCtxMeta });
        const v1SovDetectOk = c07SovCtxMeta.hasE2eeContext === true;

        // Vector 2 & 3: Tool guards across app_doc_viewer_*, app_explorer_*, os_list_windows, os_focus_window, craft_* (via WebAppHost.instances), vfs_move_item(target_dir)
        const docE2eeBlk = await regC07.executeTool('app_doc_viewer_get_content', { window_id: 'win-doc-e2ee' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const docPubOk = await regC07.executeTool('app_doc_viewer_get_content', { window_id: 'win-doc-pub' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const expIdxBlk = await regC07.executeTool('app_explorer_search_indexed', { q: 'tax' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const expTrashBlk = await regC07.executeTool('app_explorer_manage_trash', { action: 'list' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const osWinRes = await regC07.executeTool('os_list_windows', {}, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const osFocusBlk = await regC07.executeTool('os_focus_window', { window_id: 'win-doc-e2ee' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const craftDocBlk = await regC07.executeTool('craft_doc_inspect', { app_id: 'wordcraft' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const craftReqBlk = await regC07.executeTool('craft_request', { window_id: 'webapp-wordcraft', method: 'document.text' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const craftExecBlk = await regC07.executeTool('craft_execute', { command: 'text.insert' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const vfsMoveBlk = await regC07.executeTool('vfs_move_item', { source: 'public/a.txt', target_dir: 'users/alice/vault' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const v2ToolGuardsOk = docE2eeBlk.success === false && docE2eeBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && docPubOk.success === true && String(docPubOk.content || '').includes('PUBLIC_README_OK')
          && expIdxBlk.success === false && expIdxBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && expTrashBlk.success === false && expTrashBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && osWinRes.success === true && !JSON.stringify(osWinRes).includes('CONFIDENTIAL_SALARY_120K') && !JSON.stringify(osWinRes).includes('contract.docx') && JSON.stringify(osWinRes).includes('PUBLIC_README_OK')
          && osFocusBlk.success === false && osFocusBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && craftDocBlk.success === false && craftDocBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && craftReqBlk.success === false && craftReqBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && craftExecBlk.success === false && craftExecBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && vfsMoveBlk.success === false && vfsMoveBlk.code === 'e2ee_context_blocked_for_cloud_ai';

        // Vector 3: Dead code removed
        const v3DeadCodeGone = !copSrcC07.includes('e2eeContextGuardActive')
          && regSrcC07.includes('_getWebAppHostInstances')
          && regSrcC07.includes('host.instances instanceof Map');

        // Vector 4: _resolveAttachmentsForPrompt blocks att.kind === 'window' (E2EE doc-viewer & Craft) and ~/... file paths
        const attMetaBlk = { blockE2eeContext: true };
        const attOutBlk = await copC07._resolveAttachmentsForPrompt([
          { kind: 'window', windowId: 'win-doc-e2ee', appId: 'doc-viewer', title: 'Document Viewer — salary.md' },
          { kind: 'window', windowId: 'webapp-wordcraft', appId: 'wordcraft', title: 'WordCraft — contract.docx' },
          { kind: 'file', path: '~/Documents/secret.md', name: 'secret.md', isDir: false }
        ], c07BlockedCtx, attMetaBlk);
        const attMetaSov = { blockE2eeContext: false };
        const attOutSov = await copC07._resolveAttachmentsForPrompt([
          { kind: 'window', windowId: 'win-doc-e2ee', appId: 'doc-viewer', title: 'Document Viewer — salary.md' }
        ], regC07.collectContext([]), attMetaSov);
        const v4WindowAttOk = attOutBlk === ''
          && attMetaBlk.blockedE2eeFiles.length === 3
          && attMetaSov.hasE2eeContext === true
          && attOutSov.includes('[E2EE_VAULT_CONTEXT]');

        // Vector 5 & 6: Sticky taint blocks mid-chat switch to cloud, filters memoryNotes/pastDigest/copilot_search_history, and guards compaction & memory synthesis
        copC07.selectedModelKey = 'local_ollama::llama3';
        c07ApiCalls.length = 0;
        await copC07.sendPrompt('Summarize my open salary document');
        const taintedConvId = copC07.activeConversationId;
        const taintedConvObj = copC07.getActiveConversation();
        const taintedMarkedOk = Boolean(taintedConvObj && taintedConvObj.taintedByE2ee === true && copC07._activeThreadTaintedByE2ee === true);
        // Add a memory note while inside the E2EE-tainted conversation -> must inherit taintedByE2ee=true
        const taintedNote = copC07.addMemoryNote('My confidential compensation band is 120K');

        // Switch mid-conversation to third-party cloud profile -> MUST refuse BEFORE any ai_chat API call
        copC07.selectedModelKey = 'cloud_openai::gpt-4o';
        const callsBeforeSwitch = c07ApiCalls.filter(c => c.act === 'ai_chat').length;
        const switchRes = await copC07.sendPrompt('Now rewrite that in English using GPT-4o');
        const callsAfterSwitch = c07ApiCalls.filter(c => c.act === 'ai_chat').length;
        const v5SwitchBlockedOk = switchRes && switchRes.success === false && switchRes.code === 'e2ee_context_blocked_for_cloud_ai'
          && callsAfterSwitch === callsBeforeSwitch;

        // Cloud compaction & memory synthesis on tainted thread -> MUST block before calling cloud ai_chat
        copC07.messages = [
          { role: 'user', content: 'Turn 1 secret' }, { role: 'assistant', content: 'Ack 1' },
          { role: 'user', content: 'Turn 2 secret' }, { role: 'assistant', content: 'Ack 2' },
          { role: 'user', content: 'Turn 3 secret' }, { role: 'assistant', content: 'Ack 3' }
        ];
        const callsBeforeAux = c07ApiCalls.filter(c => c.act === 'ai_chat').length;
        const cloudCompactBlk = await copC07.compactConversation({ keepRecent: 2 });
        const cloudSynthBlk = await copC07.synthesizePreferencesFromChat();
        const callsAfterAux = c07ApiCalls.filter(c => c.act === 'ai_chat').length;

        // Sovereign active model with cloud auxiliary profile -> compaction MUST fall back to sovereign local_ollama (never cloud_openai)
        copC07.selectedModelKey = 'local_ollama::llama3';
        const sovFallbackCompact = await copC07.compactConversation({ keepRecent: 2, silent: true });
        const lastCompactCall = c07ApiCalls.filter(c => c.act === 'ai_chat').slice(-1)[0];
        const v6AuxGuardOk = cloudCompactBlk.success === false && cloudCompactBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && cloudSynthBlk.success === false && cloudSynthBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && callsAfterAux === callsBeforeAux
          && sovFallbackCompact.success === true
          && lastCompactCall && lastCompactCall.body.profile_id === 'local_ollama' && lastCompactCall.body.has_e2ee_context === true;

        // New clean conversation on cloud profile: system prompt omits tainted memoryNote & tainted past discussion; copilot_search_history omits tainted thread
        copC07.startNewConversation();
        const cleanNote = copC07.addMemoryNote('Prefer French replies for public gallery captions');
        copC07.conversations.push({
          id: 'conv_public_clean',
          title: 'Public Vacation Album',
          updatedAt: Date.now(),
          taintedByE2ee: false,
          messages: [{ role: 'user', content: 'Sort vacation photos' }, { role: 'assistant', content: 'Done sorting public photos' }]
        });
        const cloudSysPrompt = copC07._buildSystemPrompt({ blockE2eeContext: true });
        const histSearchCloud = await regC07.executeTool('copilot_search_history', { query: '' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const v56IsolationOk = taintedMarkedOk
          && taintedNote && taintedNote.taintedByE2ee === true
          && cleanNote && cleanNote.taintedByE2ee === false
          && !cloudSysPrompt.includes('120K')
          && cloudSysPrompt.includes('public gallery captions')
          && !cloudSysPrompt.includes('salary document')
          && cloudSysPrompt.includes('Public Vacation Album')
          && histSearchCloud.success === true
          && Array.isArray(histSearchCloud.discussions)
          && histSearchCloud.discussions.every(d => d.id !== taintedConvId)
          && histSearchCloud.discussions.some(d => d.id === 'conv_public_clean')
          && histSearchCloud.e2ee_conversations_filtered === true;

        // Vector 7: vfs_create_folder with empty/omitted `dir` resolves to `users/alice` BEFORE E2EE guard
        const mkdirEmptyBlk = await regC07.executeTool('vfs_create_folder', { dir: '', name: 'leaked_dir' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const mkdirOmitBlk = await regC07.executeTool('vfs_create_folder', { name: 'leaked_dir2' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const mkdirPubOk = await regC07.executeTool('vfs_create_folder', { dir: 'public/albums', name: 'trip2026' }, { autonomyLevel: 'assisted', blockE2eeContext: true });
        const v7EmptyDirOk = mkdirEmptyBlk.success === false && mkdirEmptyBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && mkdirOmitBlk.success === false && mkdirOmitBlk.code === 'e2ee_context_blocked_for_cloud_ai'
          && mkdirPubOk.success === true;

        // Locale parity for new copilot.e2ee_tainted_cloud_blocked key & zero raw fetch/hardcoded t()
        const c07LocParity = ['fr', 'en', 'ja'].every((lang) => {
          const cLoc = JSON.parse(fs.readFileSync(path.join(rootDir, `locales/${lang}.json`), 'utf8')).translations || {};
          return typeof cLoc['copilot.e2ee_tainted_cloud_blocked'] === 'string' && cLoc['copilot.e2ee_tainted_cloud_blocked'].length > 0;
        });
        const c07Hygiene = !/\bfetch\s*\(/.test(regSrcC07) && !/\bfetch\s*\(/.test(copSrcC07)
          && !/\bthis\.t\([^)]*\)\s*\|\|\s*['"`]/.test(copSrcC07);

        assert("SEC-2026-C07 (Anti-fuites E2EE vers LLM cloud — 7 contournements fermés): purge liveCtx/os_list_windows, garde-fous doc-viewer/explorer/craft(instances)/vfs_create_folder(dir=''), PJ window, taint collant inter-modèles/compaction/mémoire/historique",
          v1LiveCtxOk && v1SovDetectOk && v2ToolGuardsOk && v3DeadCodeGone && v4WindowAttOk
          && v5SwitchBlockedOk && v6AuxGuardOk && v56IsolationOk && v7EmptyDirOk && c07LocParity && c07Hygiene,
          `v1=${v1LiveCtxOk && v1SovDetectOk},v2=${v2ToolGuardsOk},v3=${v3DeadCodeGone},v4=${v4WindowAttOk},v5=${v5SwitchBlockedOk},v6=${v6AuxGuardOk},iso=${v56IsolationOk},v7=${v7EmptyDirOk},loc=${c07LocParity},hyg=${c07Hygiene}`
        );
      }

      // SEC-2026-H02: Hardening Panel UI for pinned WebAuthn Root CAs & AAGUID allowlist + FR/EN/JA parity & hygiene
      {
        const hardSrcH02 = fs.readFileSync(path.join(rootDir, 'apps/settings/hardening-panel.js'), 'utf8');
        const h02UiOk = hardSrcH02.includes('hardWebauthnTrustedCas')
          && hardSrcH02.includes('hardWebauthnAllowedAaguids')
          && hardSrcH02.includes('webauthn_trusted_ca_pems')
          && hardSrcH02.includes('webauthn_allowed_aaguids')
          && !/\bfetch\s*\(/.test(hardSrcH02)
          && !hardSrcH02.includes('var(--bg-panel)')
          && !/\bt\([^)]*\)\s*\|\|\s*['"`]/.test(hardSrcH02);
        const h02LocKeys = ['hardening.passkey_trusted_cas_label', 'hardening.passkey_allowed_aaguids_label'];
        const h02LocOk = ['fr', 'en', 'ja'].every((lang) => {
          const loc = JSON.parse(fs.readFileSync(path.join(rootDir, `apps/settings/locales/${lang}.json`), 'utf8'));
          return h02LocKeys.every((k) => typeof loc[k] === 'string' && loc[k].length > 0);
        });
        assert("SEC-2026-H02 (UI Durcissement WebAuthn): champs CA racines PEM + liste blanche AAGUID, zéro fetch/--bg-panel/fallback & parité FR/EN/JA",
          h02UiOk && h02LocOk,
          `ui=${h02UiOk},loc=${h02LocOk}`
        );
      }

      // SEC-2026-H03: Explorer blind drop-box UI (`is_drop_only`) + hides newFromTemplateBtn + FR/EN/JA locale parity
      {
        const expSrcH03 = fs.readFileSync(path.join(rootDir, 'apps/explorer/explorer.js'), 'utf8');
        const h03UiOk = expSrcH03.includes('this.state.isDropOnly = !!json.is_drop_only;')
          && expSrcH03.includes("this.t('explorer.drop_box_title')")
          && expSrcH03.includes("this.t('explorer.drop_box_desc')")
          && expSrcH03.includes("this.t('explorer.drop_box_action')")
          && expSrcH03.includes('!active.state.isDropOnly')
          && !/\bthis\.t\([^)]*\)\s*\|\|\s*['"`]/.test(expSrcH03);
        const h03LocKeys = ['explorer.drop_box_title', 'explorer.drop_box_desc', 'explorer.drop_box_action'];
        const h03LocOk = ['fr', 'en', 'ja'].every((lang) => {
          const loc = JSON.parse(fs.readFileSync(path.join(rootDir, `apps/explorer/locales/${lang}.json`), 'utf8'));
          return h03LocKeys.every((k) => typeof loc[k] === 'string' && loc[k].length > 0);
        });
        assert("SEC-2026-H03 (UI Boîte de Dépôt Explorer): rendu aveugle isDropOnly, masquage modèles, zéro fallback t() & parité FR/EN/JA",
          h03UiOk && h03LocOk,
          `ui=${h03UiOk},loc=${h03LocOk}`
        );
      }

      // SEC-2026-H16: Zero-Knowledge E2EE Copilot History (client AES-256-GCM / RAM-only), CSP Web Worker js_sandbox_eval, DocViewer file_url XSS & $atelier_csp_nonce
      {
        const h16MlKemSrc = fs.readFileSync(path.join(rootDir, 'system/userland/crypto/MlKem1024.js'), 'utf8');
        const h16E2eeSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/E2eeCryptoService.js'), 'utf8');
        const h16CopSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/AiCopilotService.js'), 'utf8');
        const h16RegSrc = fs.readFileSync(path.join(rootDir, 'system/userland/services/AgentToolRegistry.js'), 'utf8');
        const h16WorkerPhpSrc = fs.readFileSync(path.join(rootDir, 'system/endpoints/sandbox_worker.php'), 'utf8');
        const h16DocSrc = fs.readFileSync(path.join(rootDir, 'apps/doc-viewer/viewer.js'), 'utf8');
        const h16IndexSrc = fs.readFileSync(path.join(rootDir, 'index.php'), 'utf8');

        // 1. E2EE Copilot History: NEVER plaintext in localStorage or ai_save_history; encrypted with vaultRootKey & evicted on e2ee:locked
        const h16EvListeners = new Map();
        const h16EventBus = {
          on: (ev, fn) => {
            if (!h16EvListeners.has(ev)) h16EvListeners.set(ev, []);
            h16EvListeners.get(ev).push(fn);
          },
          emit: (ev, data) => {
            (h16EvListeners.get(ev) || []).forEach((fn) => fn(data));
          }
        };
        const h16LocalStore = new Map();
        let h16SavedRemoteHistory = null;
        let h16VaultBundle = null;
        const h16Win = {
          crypto: globalThis.crypto,
          TextEncoder: globalThis.TextEncoder,
          TextDecoder: globalThis.TextDecoder,
          btoa: globalThis.btoa,
          atob: globalThis.atob,
          Blob: globalThis.Blob,
          URL: { createObjectURL: () => 'blob:https://atelier.test/x', revokeObjectURL: () => {} },
          EventBus: h16EventBus,
          I18nEngine: { currentLocale: 'en', t: (k) => k },
          ATELIER_CURRENT_USER: { id: 88, username: 'alice', home_dir: 'users/alice' },
          ATELIER_USER_HOME: 'users/alice',
          ATELIER_CRYPTO_POLICY: {
            user_storage_mode: 'e2ee_encrypted',
            active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
            pbkdf2_iterations: 10000
          },
          addEventListener: () => {},
          sys: {
            storage: {
              getAppData: (ns, k, def) => (h16LocalStore.has(ns + ':' + k) ? h16LocalStore.get(ns + ':' + k) : def),
              setAppData: (ns, k, v) => { h16LocalStore.set(ns + ':' + k, JSON.parse(JSON.stringify(v))); return true; }
            },
            api: {
              get: async (act) => {
                if (act === 'ai_get_history') {
                  return h16SavedRemoteHistory
                    ? Object.assign({ success: true }, JSON.parse(JSON.stringify(h16SavedRemoteHistory)))
                    : { success: true, conversations: [], memory_notes: [], updated_at: 0, e2ee_encrypted_blob: null };
                }
                if (act === 'crypto_get_vault_bundle') {
                  return { success: true, initialized: Boolean(h16VaultBundle), bundle: h16VaultBundle, policy: h16Win.ATELIER_CRYPTO_POLICY };
                }
                return { success: true };
              },
              post: async (act, body) => {
                if (act === 'crypto_register_vault' && body && body.vault) {
                  h16VaultBundle = Object.assign({ owner_user_id: 88, home_dir: 'users/alice' }, body.vault);
                  return { success: true, fingerprint: 'uid:88:fp_h16' };
                }
                if (act === 'ai_save_history' && body && body.history) {
                  h16SavedRemoteHistory = JSON.parse(JSON.stringify(body.history));
                  return { success: true, updated_at: Date.now() + 10 };
                }
                return { success: true };
              }
            }
          }
        };
        const h16Doc = { readyState: 'loading', getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], addEventListener: () => {} };
        new Function('window', h16MlKemSrc)(h16Win);
        new Function('window', 'document', 'URL', h16E2eeSrc)(h16Win, h16Doc, h16Win.URL);
        await h16Win.sys.e2ee.initializeUserVault('H16VaultPass!2026', h16Win.AtelierE2ee.generateRecoveryKey(), true);

        new Function('window', 'document', h16CopSrc)(h16Win, h16Doc);
        const h16Cop = h16Win.sys.copilot;
        h16Cop.canUse = true;
        h16Cop.e2eeAiPolicy = { e2ee_active: true, ai_e2ee_mode: 'sovereign_only', block_third_party_cloud_ai: true };
        h16Cop.init();

        h16Cop.conversations = [
          {
            id: 'conv_pub_h16',
            title: 'Public Chat',
            createdAt: 1000,
            updatedAt: 2000,
            pinned: false,
            taintedByE2ee: false,
            messages: [{ role: 'user', content: 'PUBLIC_CHAT_SAFE_H16' }]
          },
          {
            id: 'conv_e2ee_h16',
            title: 'Vault Secrets',
            createdAt: 1001,
            updatedAt: 3000,
            pinned: false,
            taintedByE2ee: true,
            messages: [{ role: 'user', content: 'SECRET_E2EE_PROMPT_999' }]
          }
        ];
        h16Cop.activeConversationId = 'conv_e2ee_h16';
        h16Cop.messages = h16Cop.conversations[1].messages.slice();
        h16Cop._activeThreadTaintedByE2ee = true;
        h16Cop.memoryNotes = [
          { id: 'n_pub', text: 'Prefers dark theme', createdAt: 1000, taintedByE2ee: false },
          { id: 'n_e2ee', text: 'Salary in users/alice/pay.pdf is 150k', createdAt: 1001, taintedByE2ee: true }
        ];
        h16Cop.persistHistory({ immediate: true });
        await new Promise((r) => setTimeout(r, 30));

        const lsPlainDump = JSON.stringify({
          conversations: h16LocalStore.get('copilot:conversations'),
          messages: h16LocalStore.get('copilot:messages'),
          memory_notes: h16LocalStore.get('copilot:memory_notes'),
          active_id: h16LocalStore.get('copilot:active_conversation_id')
        });
        const lsEncryptedBlob = h16LocalStore.get('copilot:e2ee_vault_blob');
        const remotePlainDump = JSON.stringify({
          conversations: h16SavedRemoteHistory && h16SavedRemoteHistory.conversations,
          memory_notes: h16SavedRemoteHistory && h16SavedRemoteHistory.memory_notes,
          active_id: h16SavedRemoteHistory && h16SavedRemoteHistory.active_conversation_id
        });
        const remoteEncryptedBlob = h16SavedRemoteHistory && h16SavedRemoteHistory.e2ee_encrypted_blob;

        const h16NoPlainLeak = !lsPlainDump.includes('SECRET_E2EE_PROMPT_999')
          && !lsPlainDump.includes('150k')
          && lsPlainDump.includes('PUBLIC_CHAT_SAFE_H16')
          && lsPlainDump.includes('Prefers dark theme')
          && !remotePlainDump.includes('SECRET_E2EE_PROMPT_999')
          && !remotePlainDump.includes('150k')
          && remotePlainDump.includes('PUBLIC_CHAT_SAFE_H16')
          && lsEncryptedBlob && lsEncryptedBlob.alg === 'AES-256-GCM' && lsEncryptedBlob.purpose === 'copilot_e2ee_history_v1'
          && !JSON.stringify(lsEncryptedBlob).includes('SECRET_E2EE_PROMPT_999')
          && remoteEncryptedBlob && remoteEncryptedBlob.alg === 'AES-256-GCM' && remoteEncryptedBlob.purpose === 'copilot_e2ee_history_v1';

        // Lock vault -> MUST evict E2EE conversations & notes from RAM immediately
        h16Win.sys.e2ee.lock();
        const h16EvictedOnLock = !h16Cop.conversations.some((c) => c.id === 'conv_e2ee_h16')
          && h16Cop.conversations.some((c) => c.id === 'conv_pub_h16')
          && !h16Cop.memoryNotes.some((n) => n.id === 'n_e2ee')
          && !JSON.stringify(h16Cop.messages).includes('SECRET_E2EE_PROMPT_999');

        // Locked RAM-only guarantee: adding a tainted conv while locked NEVER writes plaintext to localStorage or server
        h16Cop.conversations.push({
          id: 'conv_ram_only_locked',
          title: 'Locked E2EE',
          createdAt: 4000,
          updatedAt: 4000,
          pinned: false,
          taintedByE2ee: true,
          messages: [{ role: 'user', content: 'LOCKED_RAM_ONLY_SECRET_777' }]
        });
        h16Cop.persistHistory({ immediate: true });
        await new Promise((r) => setTimeout(r, 20));
        const h16RamOnlyWhileLocked = !JSON.stringify(Array.from(h16LocalStore.entries())).includes('LOCKED_RAM_ONLY_SECRET_777')
          && !JSON.stringify(h16SavedRemoteHistory).includes('LOCKED_RAM_ONLY_SECRET_777');

        // Unlock vault -> transparently restores client-encrypted E2EE history via e2ee:unlocked
        await h16Win.sys.e2ee.unlockWithPassphrase('H16VaultPass!2026', { initialized: true, bundle: h16VaultBundle, policy: h16Win.ATELIER_CRYPTO_POLICY });
        await new Promise((r) => setTimeout(r, 30));
        const h16RestoredOnUnlock = h16Cop.conversations.some((c) => c.id === 'conv_e2ee_h16' && c.taintedByE2ee === true && JSON.stringify(c.messages).includes('SECRET_E2EE_PROMPT_999'))
          && h16Cop.memoryNotes.some((n) => n.id === 'n_e2ee' && n.taintedByE2ee === true && n.text.includes('150k'));
        h16Win.sys.e2ee.lock();

        // 2. js_sandbox_eval: Dedicated Web Worker served from sandbox_worker.php with connect-src 'none' & zero window/location exfil
        const workerJsBody = h16WorkerPhpSrc.slice(h16WorkerPhpSrc.indexOf('?>') + 2);
        const h16WorkerCspOk = h16WorkerPhpSrc.includes("default-src 'none'; script-src 'unsafe-eval'; connect-src 'none'; worker-src 'none'; child-src 'none';")
          && h16WorkerPhpSrc.includes('Content-Type: application/javascript')
          && h16WorkerPhpSrc.includes('X-Content-Type-Options: nosniff');
        let h16WorkerTerminated = false;
        let h16WorkerUrlUsed = '';
        let h16WorkerOptsUsed = null;
        class MockSandboxWorker {
          constructor(url, opts) {
            h16WorkerUrlUsed = url;
            h16WorkerOptsUsed = opts;
            this.onmessage = null;
            this.onerror = null;
            this._listeners = [];
            const selfProxy = {
              fetch: () => 'SHOULD_BE_STRIPPED',
              XMLHttpRequest: function () {},
              WebSocket: function () {},
              indexedDB: {},
              caches: {},
              BroadcastChannel: function () {},
              importScripts: () => {},
              location: { href: 'https://atelier.test/system/endpoints/sandbox_worker.php' },
              postMessage: (d) => {
                setTimeout(() => { if (this.onmessage) this.onmessage({ data: d }); }, 0);
              },
              addEventListener: (ev, fn) => {
                if (ev === 'message') this._listeners.push(fn);
              }
            };
            const navProxy = { sendBeacon: () => {}, storage: {}, locks: {} };
            new Function('self', 'navigator', workerJsBody)(selfProxy, navProxy);
            this._selfProxy = selfProxy;
          }
          postMessage(d) {
            this._listeners.forEach((fn) => fn({ data: d }));
          }
          terminate() {
            h16WorkerTerminated = true;
          }
        }
        const h16RegWin = {
          Worker: MockSandboxWorker,
          I18nEngine: { t: (k) => k },
          sys: {}
        };
        new Function('window', 'Worker', h16RegSrc)(h16RegWin, MockSandboxWorker);
        const h16SumRes = await h16RegWin.sys.agentTools.executeTool('js_sandbox_eval', {
          code: 'return data.reduce((a, b) => a + b, 0);',
          data: [10, 20, 12]
        }, { autonomyLevel: 'assisted' });
        const h16ExfilProbe = await h16RegWin.sys.agentTools.executeTool('js_sandbox_eval', {
          code: 'return { f: typeof fetch, l: typeof location, s: typeof self, g: typeof globalThis, n: typeof navigator, i: typeof indexedDB };',
          data: null
        }, { autonomyLevel: 'assisted' });
        const h16SandboxWorkerOk = h16WorkerCspOk
          && h16WorkerUrlUsed === 'system/endpoints/sandbox_worker.php'
          && h16WorkerOptsUsed && h16WorkerOptsUsed.credentials === 'omit'
          && h16WorkerTerminated === true
          && h16SumRes && h16SumRes.success === true && h16SumRes.result === 42
          && h16ExfilProbe && h16ExfilProbe.success === true
          && h16ExfilProbe.result.f === 'undefined'
          && h16ExfilProbe.result.l === 'undefined'
          && h16ExfilProbe.result.s === 'undefined'
          && h16ExfilProbe.result.g === 'undefined'
          && h16ExfilProbe.result.n === 'undefined'
          && h16ExfilProbe.result.i === 'undefined';

        // 3. DocViewer file_url XSS sanitization & MenuBar escaping
        let h16MenuHtml = '';
        const h16DocWin = {
          location: { origin: 'https://atelier.test' },
          innerWidth: 1200,
          innerHeight: 800,
          IS_ADMIN: false,
          I18nEngine: { t: (k) => k },
          WindowManager: {
            createWindow: (opts) => {
              if (opts && typeof opts.onFocus === 'function') opts.onFocus();
              return { id: opts.id, element: null };
            }
          },
          MenuBarManager: {
            registerAppMenu: (_id, cb) => {
              const box = { innerHTML: '', querySelector: () => null };
              cb(box);
              h16MenuHtml = box.innerHTML;
            },
            setActiveApp: () => {}
          },
          addEventListener: () => {},
          sys: { api: { getText: async () => 'hello' } }
        };
        const h16DocDom = { getElementById: () => null, addEventListener: () => {} };
        new Function('window', 'document', h16DocSrc)(h16DocWin, h16DocDom);
        const sUrl = h16DocWin.DocViewerApp.sanitizeSafeFileUrl;
        const h16UrlFilterOk = sUrl('javascript:alert(1)') === ''
          && sUrl('JAVASCRIPT:alert(1)') === ''
          && sUrl('vbscript:msgbox(1)') === ''
          && sUrl('data:text/html,<script>alert(1)</script>') === ''
          && sUrl('file:///etc/passwd') === ''
          && sUrl('//evil.example/a.pdf') === ''
          && sUrl('blob:https://evil.example/uuid') === ''
          && sUrl('system/endpoints/thumb.php?file=a.pdf&raw=1') === 'system/endpoints/thumb.php?file=a.pdf&raw=1'
          && sUrl('https://docs.example.org/file.pdf') === 'https://docs.example.org/file.pdf'
          && sUrl('blob:https://atelier.test/1234-5678') === 'blob:https://atelier.test/1234-5678';
        await h16DocWin.DocViewerApp.open({
          path: 'public/test.txt',
          name: 'test.txt',
          extension: 'txt',
          size_formatted: '10 B',
          file_url: 'javascript:alert(1)" onmouseover="alert(2)'
        });
        const h16MenuEscapedOk = !h16MenuHtml.includes('javascript:')
          && !h16MenuHtml.includes('onmouseover=')
          && h16MenuHtml.includes('rel="noopener noreferrer"');

        // 4. index.php $atelier_csp_nonce fix (zero undefined $csp_nonce)
        const h16IndexNonceOk = !h16IndexSrc.includes('$csp_nonce')
          && h16IndexSrc.includes('nonce="<?= htmlspecialchars($atelier_csp_nonce');

        assert("SEC-2026-H16 (Historique Compagnon E2EE chiffré client/RAM-only, Web Worker js_sandbox_eval connect-src 'none', XSS file_url DocViewer & $atelier_csp_nonce)",
          h16NoPlainLeak && h16EvictedOnLock && h16RamOnlyWhileLocked && h16RestoredOnUnlock
          && h16SandboxWorkerOk && h16UrlFilterOk && h16MenuEscapedOk && h16IndexNonceOk,
          `noPlain=${h16NoPlainLeak},evict=${h16EvictedOnLock},ramOnly=${h16RamOnlyWhileLocked},restore=${h16RestoredOnUnlock},worker=${h16SandboxWorkerOk},url=${h16UrlFilterOk},menu=${h16MenuEscapedOk},nonce=${h16IndexNonceOk}`
        );

        // =========================================================================
        // SEC-2026-M09: #k= Share Link Hardening (Zip Slip, history.replaceState, MIME trim, keyring raw zeroize)
        // =========================================================================
        const m09DelivSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'delivery', 'delivery-gallery.js'), 'utf8');
        const m09E2eeSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'E2eeCryptoService.js'), 'utf8');
        let m09ReplacedUrl = null;
        const m09Win = {
          location: {
            pathname: '/s/abcdef123456',
            search: '?layout=mosaic',
            hash: '#k=ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789abcd&view=grid'
          },
          history: {
            replaceState: (_s, _t, nextUrl) => { m09ReplacedUrl = nextUrl; }
          },
          addEventListener: () => {},
          ATELIER_DELIVERY_BOOT: {}
        };
        const m09Doc = { readyState: 'complete', getElementById: () => null, addEventListener: () => {} };
        new Function('window', 'document', m09DelivSrc)(m09Win, m09Doc);
        const m09Sec = m09Win.AtelierDeliverySecurity;

        const m09Key = m09Sec.extractHashKey();
        const m09HashStripOk = m09Key === 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789abcd'
          && m09ReplacedUrl === '/s/abcdef123456?layout=mosaic#view=grid';

        const m09ZipSlipOk = m09Sec.sanitizeZipEntryName('../../etc/passwd') === 'etc/passwd'
          && m09Sec.sanitizeZipEntryName('..\\..\\Windows\\System32\\cmd.exe') === 'Windows/System32/cmd.exe'
          && m09Sec.sanitizeZipEntryName('C:\\evil\\..\\run.txt') === 'evil/run.txt'
          && m09Sec.sanitizeZipEntryName('/.htaccess') === 'file.bin'
          && m09Sec.sanitizeZipEntryName('album/photo 01.jpg') === 'album/photo 01.jpg';

        const m09ZipBlob = m09Sec.buildStoreZip([
          { name: '../../../evil.txt', bytes: new Uint8Array([65, 66, 67]) }
        ]);
        const m09ZipText = Buffer.from(await m09ZipBlob.arrayBuffer()).toString('latin1');
        const m09ZipNoDotDot = !m09ZipText.includes('..') && m09ZipText.includes('evil.txt');

        const m09MimeOk = m09Sec.sanitizeDeliveryBlobMime('  text/html ; charset=utf-8 ') === 'application/octet-stream'
          && m09Sec.sanitizeDeliveryBlobMime('  image/svg+xml ') === 'application/octet-stream'
          && m09Sec.sanitizeDeliveryBlobMime('  application/xhtml+xml ') === 'application/octet-stream'
          && m09Sec.sanitizeDeliveryBlobMime('  multipart/related ') === 'application/octet-stream'
          && m09Sec.sanitizeDeliveryBlobMime('  IMAGE/JPEG ; charset=binary ') === 'image/jpeg'
          && m09Sec.sanitizeDeliveryBlobMime('  application/pdf ') === 'application/pdf';

        const m09ZeroizeOk = m09E2eeSrc.includes('if (raw instanceof Uint8Array) zeroize(raw);')
          && m09E2eeSrc.includes('zeroize(payloadBytes);');

        assert("SEC-2026-M09 (Zip Slip client buildStoreZip, purge #k= via history.replaceState, MIME trim/allowlist & zeroize keyring raw)",
          m09HashStripOk && m09ZipSlipOk && m09ZipNoDotDot && m09MimeOk && m09ZeroizeOk,
          `hash=${m09HashStripOk}(${m09ReplacedUrl}),zipSlip=${m09ZipSlipOk},noDotDot=${m09ZipNoDotDot},mime=${m09MimeOk},zero=${m09ZeroizeOk}`
        );

        // =========================================================================
        // SEC-2026-M10: MlKem1024 constant-time Barrett + seed validation + E2EE manifest pinning/anti-rollback + Argon2id floor
        // =========================================================================
        const m10KemSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'crypto', 'MlKem1024.js'), 'utf8');
        const m10KemWin = { crypto: globalThis.crypto };
        new Function('window', m10KemSrc)(m10KemWin);
        const kem = m10KemWin.AtelierMlKem1024;

        // 1. Seed length validation (must be strictly 32 bytes)
        let badDThrown = false, badZThrown = false, badMThrown = false;
        try { kem.keygen(new Uint8Array(16), new Uint8Array(32)); } catch (_) { badDThrown = true; }
        try { kem.keygen(new Uint8Array(32), new Uint8Array(31)); } catch (_) { badZThrown = true; }
        const d32 = new Uint8Array(32).fill(0x11);
        const z32 = new Uint8Array(32).fill(0x22);
        const m32 = new Uint8Array(32).fill(0x33);
        const kp10 = kem.keygen(d32, z32);
        try { kem.encapsulate(kp10.ek, new Uint8Array(33)); } catch (_) { badMThrown = true; }
        const enc10 = kem.encapsulate(kp10.ek, m32);
        const ssDec10 = kem.decapsulate(kp10.dk, enc10.ct);
        const badCt10 = Uint8Array.from(enc10.ct); badCt10[0] ^= 0xff;
        const ssRej10 = kem.decapsulate(kp10.dk, badCt10);
        const m10KemMathOk = badDThrown && badZThrown && badMThrown
          && Buffer.from(enc10.ss).equals(Buffer.from(ssDec10))
          && !Buffer.from(enc10.ss).equals(Buffer.from(ssRej10));
        const m10KemCtSrcOk = !m10KemSrc.includes('/ Q')
          && m10KemSrc.includes('10321340n')
          && m10KemSrc.includes('20159n')
          && !m10KemSrc.includes('if ((val >>> b) & 1)')
          && m10KemSrc.includes('validateSeed32(');

        // 2. Client Argon2id parameter floor (blocks server downgrade to low mem/iter)
        let capturedArgonOpts = null;
        const m10E2eeSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'E2eeCryptoService.js'), 'utf8');
        const m10Win = {
          crypto: globalThis.crypto,
          AtelierMlKem1024: kem,
          ATELIER_ARGON2_WASM: {
            hash: async (opts) => { capturedArgonOpts = opts; return new Uint8Array(32).fill(0x55); }
          },
          localStorage: { getItem: () => null, setItem: () => {}, removeItem: () => {} },
          sys: { api: { get: async () => ({ success: false }), post: async () => ({ success: false }) } }
        };
        new Function('window', 'document', m10E2eeSrc)(m10Win, null);
        const m10ArgonRes = await m10Win.AtelierE2ee.deriveMasterKey('StrongPassM10!', new Uint8Array(16).fill(7), {
          active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
          argon2_memory_kb: 8,
          argon2_iterations: 1,
          argon2_parallelism: 0
        });
        const m10ArgonFloorOk = capturedArgonOpts !== null
          && capturedArgonOpts.memoryKiB >= 65536
          && capturedArgonOpts.iterations >= 3
          && capturedArgonOpts.parallelism >= 1
          && m10ArgonRes.kdfParams.memory_kb >= 65536;

        // 3. Opaque manifest HKDF hash pinning across suite switch (SHA-384 -> SHA-512) + version-bound AAD anti-rollback
        const m10Store = new Map();
        let m10VaultBundle = null;
        const m10Policy = { active_suite_id: 'p384-mlkem1024-aes256gcm-sha384', user_storage_mode: 'e2ee_encrypted', opaque_metadata_manifest: true };
        const m10SvcWin = {
          crypto: globalThis.crypto,
          AtelierMlKem1024: kem,
          ATELIER_CRYPTO_POLICY: m10Policy,
          ATELIER_CURRENT_USER: { id: 7, username: 'm10user', home_dir: 'users/m10user' },
          localStorage: { getItem: () => null, setItem: () => {}, removeItem: () => {} },
          sys: {
            shares: { getCurrentUser: () => ({ id: 7, username: 'm10user', home_dir: 'users/m10user' }) },
            api: {
              get: async (act, params) => {
                if (act === 'crypto_get_vault_bundle') {
                  return { success: true, initialized: Boolean(m10VaultBundle), bundle: m10VaultBundle, policy: m10SvcWin.ATELIER_CRYPTO_POLICY };
                }
                if (act === 'crypto_get_manifest') {
                  const rec = m10Store.get(params.folder_path);
                  return rec ? Object.assign({ success: true, exists: true }, rec) : { success: true, exists: false, version: 0 };
                }
                return { success: false };
              },
              post: async (act, body) => {
                if (act === 'crypto_register_vault' && body && body.vault) {
                  m10VaultBundle = Object.assign({ owner_user_id: 7, home_dir: 'users/m10user' }, body.vault);
                  return { success: true, fingerprint: 'uid:7:fp_m10' };
                }
                if (act === 'crypto_save_manifest') {
                  const cur = m10Store.get(body.folder_path);
                  const curVer = cur ? cur.version : 0;
                  if (body.expected_version !== undefined && Number(body.expected_version) !== curVer) {
                    return { success: false, status: 409, code: 'manifest_version_conflict', current_version: curVer };
                  }
                  const nextVer = curVer + 1;
                  const saved = {
                    version: nextVer,
                    aad_version: body.aad_version || 1,
                    ciphertext_b64: body.ciphertext_b64,
                    iv_b64: body.iv_b64
                  };
                  m10Store.set(body.folder_path, saved);
                  return { success: true, version: nextVer, aad_version: saved.aad_version };
                }
                return { success: false };
              }
            }
          }
        };
        new Function('window', 'document', m10E2eeSrc)(m10SvcWin, null);
        const m10Svc = m10SvcWin.AtelierE2ee.service;
        await m10Svc.initializeUserVault('VaultPassM10!', m10SvcWin.AtelierE2ee.generateRecoveryKey(), true);
        const saveV1 = await m10Svc.saveFolderManifest('users/m10user/docs', { 'blob1.ate2': { name: 'secret.pdf' } }, 0);
        const snapV1 = Object.assign({}, m10Store.get('users/m10user/docs'));
        const saveV2 = await m10Svc.saveFolderManifest('users/m10user/docs', { 'blob1.ate2': { name: 'secret.pdf' }, 'blob2.ate2': { name: 'v2.pdf' } }, 1);
        // Switch active suite to SHA-512 — manifest saved under SHA-384 MUST STILL DECRYPT!
        m10SvcWin.ATELIER_CRYPTO_POLICY = Object.assign({}, m10Policy, { active_suite_id: 'p521-mlkem1024-aes256gcm-sha512' });
        m10Svc._policy = m10SvcWin.ATELIER_CRYPTO_POLICY;
        const reloadAfterSuiteSwitch = await m10Svc.loadFolderManifest('users/m10user/docs', { force: true });
        // Simulate server rolling back manifest to v1 -> client MUST detect rollback!
        m10Store.set('users/m10user/docs', snapV1);
        const rollbackRes = await m10Svc.loadFolderManifest('users/m10user/docs', { force: true });
        // Simulate server bumping version number on v1 ciphertext -> version-bound AAD MUST reject decryption!
        m10Svc._manifestCache.clear();
        m10Store.set('users/m10user/docs', Object.assign({}, snapV1, { version: 99 }));
        const tamperedVerRes = await m10Svc.loadFolderManifest('users/m10user/docs', { force: true });

        const m10ManifestOk = Boolean(saveV1.success && saveV1.version === 1 && saveV2.success && saveV2.version === 2)
          && reloadAfterSuiteSwitch.version === 2
          && reloadAfterSuiteSwitch.entries['blob2.ate2'] && reloadAfterSuiteSwitch.entries['blob2.ate2'].name === 'v2.pdf'
          && rollbackRes.rollback_detected === true
          && Object.keys(tamperedVerRes.entries || {}).length === 0;

        assert("SEC-2026-M10 (MlKem1024 Barrett temps-constant/branchless/seeds 32o/zeroize, plancher Argon2id client & manifestes opaques HKDF épinglé + AAD version anti-rollback)",
          m10KemMathOk && m10KemCtSrcOk && m10ArgonFloorOk && m10ManifestOk,
          `kemMath=${m10KemMathOk},kemCt=${m10KemCtSrcOk},argon=${m10ArgonFloorOk},manifest=${m10ManifestOk}`
        );

        // SEC-2026-M16: BrowserApp same-origin sandbox & pre-render normalization, MapsApp HTML escaping, AgentToolRegistry HITL (craft_request & manage_trash restore)
        const m16BrowserSrc = fs.readFileSync(path.join(appsDir, 'browser', 'app.js'), 'utf8');
        const m16MapsSrc = fs.readFileSync(path.join(appsDir, 'maps', 'maps.js'), 'utf8');
        const m16RegSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'AgentToolRegistry.js'), 'utf8');
        const m16OpenCalls = [];
        class M16BaseApp {
          constructor(id) { this.id = id || 'browser'; this.storage = { get: () => null, set: () => {} }; }
          t(k) { return k; }
        }
        const m16Doc = { getElementById: () => null };
        const m16Win = {
          WebOSApp: M16BaseApp,
          document: m16Doc,
          location: { origin: 'https://atelier.local', href: 'https://atelier.local/' },
          open: (u, tgt, feat) => m16OpenCalls.push({ u, tgt, feat }),
          addEventListener: () => {}
        };
        new Function('window', 'document', m16BrowserSrc)(m16Win, m16Doc);
        const m16Browser = m16Win.BrowserApp;
        const sbSameAbs = m16Browser.getIframeSandbox('https://atelier.local/storage/evil.html');
        const sbSameUpper = m16Browser.getIframeSandbox('HTTPS://ATELIER.LOCAL/api.php');
        const sbExt = m16Browser.getIframeSandbox('https://example.org/docs');
        const jsTab = m16Browser.addTab('javascript:alert(1)');
        const okTab = m16Browser.addTab('https://example.org/page');
        m16Browser.viewSource();
        const m16BrowserOk = !sbSameAbs.includes('allow-same-origin')
          && !sbSameUpper.includes('allow-same-origin')
          && sbExt.includes('allow-same-origin')
          && jsTab.url === ''
          && okTab.url === 'https://example.org/page'
          && m16OpenCalls.length === 1 && m16OpenCalls[0].feat === 'noopener,noreferrer';

        const m16MapsOk = m16MapsSrc.includes('const safeImgSrc =')
          && m16MapsSrc.includes('<img src="${safeImgSrc}"')
          && m16MapsSrc.includes('this.escapeHtml(file.size_formatted')
          && !m16MapsSrc.includes('<img src="${file.thumb_url || file.file_url}"');

        const m16RegWin = { sys: {}, WindowManager: { windows: new Map() } };
        new Function('window', m16RegSrc)(m16RegWin);
        const m16Reg = m16RegWin.sys.agentTools;
        const hitlCraftReq = m16Reg.requiresConfirmation({ name: 'craft_request', risk: 'mutate_app', appId: 'wordcraft' }, 'autonomous_app', 'wordcraft', { method: 'export' });
        const hitlTrashRestore = m16Reg.requiresConfirmation({ name: 'app_explorer_manage_trash', risk: 'mutate_app', appId: 'explorer' }, 'autonomous_app', 'explorer', { action: 'restore', id: 42 });
        const hitlTrashList = m16Reg.requiresConfirmation({ name: 'app_explorer_manage_trash', risk: 'mutate_app', appId: 'explorer' }, 'autonomous_app', 'explorer', { action: 'list' });
        const m16HitlOk = hitlCraftReq === true && hitlTrashRestore === true && hitlTrashList === false;

        assert("SEC-2026-M16 (BrowserApp sandbox même-origine + normalisation avant rendu + noopener, MapsApp échappement imgSrc/size, HITL craft_request & manage_trash restore)",
          m16BrowserOk && m16MapsOk && m16HitlOk,
          `browser=${m16BrowserOk},maps=${m16MapsOk},hitl=${m16HitlOk}`
        );

        // SEC-2026-L05: Explorer e2ee:locked DOM/blob purge (fixes nonexistent renderGallery), .bg external URL block & icon escaping in Settings/CommandPalette
        const l05ExpSrc = fs.readFileSync(path.join(appsDir, 'explorer', 'explorer.js'), 'utf8');
        const l05SetSrc = fs.readFileSync(path.join(appsDir, 'settings', 'settings.js'), 'utf8');
        const l05UsrSrc = fs.readFileSync(path.join(appsDir, 'settings', 'users-panel.js'), 'utf8');
        const l05PalSrc = fs.readFileSync(path.join(rootDir, 'system', 'userland', 'services', 'CommandPaletteService.js'), 'utf8');

        const l05ExpLockOk = !l05ExpSrc.includes('inst.renderGallery(')
          && l05ExpSrc.includes("window.EventBus.on('e2ee:locked'")
          && l05ExpSrc.includes('revokeObjectURL(mediaEl.src)')
          && l05ExpSrc.includes('inst._clearMediaView()')
          && l05ExpSrc.includes('inst.applyFilterAndRender()');
        const l05BgOk = l05ExpSrc.includes('const hasUnsafeScheme =')
          && l05ExpSrc.includes('const hasTraversalOrCssBreak =')
          && l05ExpSrc.includes('const isLocalSafePath =');
        const l05IconsOk = l05SetSrc.includes('this.escapeHtml(section.icon)')
          && !l05SetSrc.includes('${app.icon || \'🗔\'}')
          && l05UsrSrc.includes("${esc(u.icon || '💽')}")
          && l05UsrSrc.includes("${esc(dc.icon || '')}")
          && l05PalSrc.includes("IconHelper.renderAppIcon(item.icon || '⚡')")
          && !l05PalSrc.includes("${item.icon || '⚡'}");

        assert("SEC-2026-L05 (Purge DOM/blob sur e2ee:locked Explorer, filtrage .bg anti-URL externe/CSS injection & échappement icônes Settings/CommandPalette)",
          l05ExpLockOk && l05BgOk && l05IconsOk,
          `lock=${l05ExpLockOk},bg=${l05BgOk},icons=${l05IconsOk}`
        );

        // REG-C05: Sandboxed opaque-origin external app VFS bridge (webapp-vfs-shim.js + postMessage) & external app icons via webapp.php
        const regIconSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/IconHelper.js'), 'utf8');
        const regShimSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/webapp-vfs-shim.js'), 'utf8');
        const regHostSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppHost.js'), 'utf8');
        const regBridgeSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppVfsBridge.js'), 'utf8');

        const regIconWin = {};
        new Function('window', regIconSrc)(regIconWin);
        const regIconOk = regIconWin.IconHelper.isSafeIconUrl('system/endpoints/webapp.php?app=wordcraft&asset=wordcraft-fa59.ico') === true
          && regIconWin.IconHelper.isSafeIconUrl('webapp/wordcraft/icons/logo.svg') === true
          && regIconWin.IconHelper.isSafeIconUrl('system/endpoints/webapp.php?app=wordcraft&asset=../secret.png') === false
          && regIconWin.IconHelper.isSafeIconUrl('system/endpoints/webapp.php?app=wordcraft&asset=%2e%2e/secret.png') === false;

        // End-to-end postMessage simulation between opaque ('null') sandboxed iframe running webapp-vfs-shim.js and Atelier parent
        const regUploaded = [];
        const regHostWin = {
          location: { origin: 'https://atelier.local', href: 'https://atelier.local/' },
          ATELIER_HARDENING_POLICY: { external_apps_origin: '' },
          Blob,
          File,
          FormData: class FakeFD { constructor() { this.fields = {}; } append(k, v, n) { this.fields[k] = { v, n }; } },
          fetch: async () => ({ ok: true, blob: async () => new Blob(['HELLO_VFS_DOC'], { type: 'text/plain' }) }),
          addEventListener: () => {},
          removeEventListener: () => {},
          sys: {
            pickFile: async () => ({ name: 'notes.txt', path: 'docs/notes.txt', file_url: '/raw/notes.txt' }),
            pickSaveLocation: async (o) => ({ dir: 'exports', filename: o.suggestedName || 'out.txt', overwrite: true }),
            api: { upload: async (act, fd) => { regUploaded.push({ act, fd }); return { success: true, path: `${fd.fields.dir.v}/${fd.fields.file.n}` }; } }
          }
        };
        new Function('window', regHostSrc)(regHostWin);
        new Function('window', regBridgeSrc)(regHostWin);
        const regExtInst = new regHostWin.StandaloneWebAppInstance({
          id: 'wordcraft',
          name: 'WordCraft',
          html_entry: 'apps/external/wordcraft/index.html',
          manifest: { id: 'wordcraft', source: 'external', entry: { html: 'apps/external/wordcraft/index.html' } }
        });
        const regBuiltinInst = new regHostWin.StandaloneWebAppInstance({
          id: 'calc',
          name: 'Calc',
          html_entry: 'apps/calc/index.html',
          manifest: { id: 'calc', source: 'builtin', entry: { html: 'apps/calc/index.html' } }
        });
        const regOpaquePolicyOk = regExtInst.isOpaqueSandboxed() === true
          && regExtInst.getTargetOrigin() === '*'
          && regExtInst.isAllowedOrigin('null') === true
          && regBuiltinInst.isOpaqueSandboxed() === false
          && regBuiltinInst.isAllowedOrigin('null') === false;

        // Wire bidirectional postMessage between opaque iframe realm and parent WebAppVfsBridge
        const iframeMsgListeners = [];
        const iframeWin = {
          Blob,
          File,
          DOMException,
          Event,
          URL: { createObjectURL: () => 'blob:fake', revokeObjectURL: () => {} },
          HTMLInputElement: { prototype: { click: () => {} } },
          HTMLAnchorElement: { prototype: { click: () => {} } },
          document: { addEventListener: () => {} },
          addEventListener: (t, fn) => { if (t === 'message') iframeMsgListeners.push(fn); },
          postMessage: (data) => {
            iframeMsgListeners.forEach((fn) => fn({ source: iframeWin.parent, origin: 'https://atelier.local', data }));
          }
        };
        regExtInst.getIframeElement = () => ({ contentWindow: iframeWin });
        const regMockMgr = { instances: new Map([['wordcraft', regExtInst]]) };
        iframeWin.parent = {
          postMessage: (data) => {
            regHostWin.sys.webAppVfsBridge.handlePostMessage({ source: iframeWin, origin: 'null', data }, regMockMgr);
          }
        };
        new Function('window', regShimSrc)(iframeWin);

        // 1. Open from VFS via showOpenFilePicker inside opaque sandbox & write back in-place via granted handleId
        const pickedHandles = await iframeWin.showOpenFilePicker();
        const pickedFile = await pickedHandles[0].getFile();
        const pickedText = await pickedFile.text();
        const w1 = await pickedHandles[0].createWritable();
        await w1.write('UPDATED_IN_SANDBOX');
        await w1.close();

        // 2. Save As via showSaveFilePicker inside opaque sandbox
        const saveHandle = await iframeWin.showSaveFilePicker({ suggestedName: 'report.txt' });
        const w2 = await saveHandle.createWritable();
        await w2.write('NEW_EXPORT');
        await w2.close();

        // 3. Forged handleId MUST be rejected by parent WebAppVfsBridge
        const forgedReplies = [];
        const forgedSource = iframeWin;
        const origPost = iframeWin.postMessage;
        iframeWin.postMessage = (data) => { if (data && data.requestId === 'forged_req') forgedReplies.push(data); origPost(data); };
        await regHostWin.sys.webAppVfsBridge.handlePostMessage({
          source: forgedSource,
          origin: 'null',
          data: { type: 'webos:vfs-save-direct', requestId: 'forged_req', handleId: 'h_999_forged', data: new TextEncoder().encode('EVIL').buffer }
        }, regMockMgr);

        const regShimFlowOk = pickedHandles.length === 1
          && pickedFile.name === 'notes.txt'
          && pickedText === 'HELLO_VFS_DOC'
          && regUploaded.length === 2
          && regUploaded[0].fd.fields.dir.v === 'docs' && regUploaded[0].fd.fields.file.n === 'notes.txt'
          && regUploaded[1].fd.fields.dir.v === 'exports' && regUploaded[1].fd.fields.file.n === 'report.txt'
          && forgedReplies.length === 1 && forgedReplies[0].success === false;

        assert("REG-C05 (Pont VFS bidirectionnel sur iframe sandboxée origine opaque 'null' via webapp-vfs-shim.js, rejet handleId forgé & icônes webapp.php)",
          regIconOk && regOpaquePolicyOk && regShimFlowOk,
          `icon=${regIconOk},opaque=${regOpaquePolicyOk},shim=${regShimFlowOk}`
        );

        // REG-C05-AGENT: Full Craft AI Copilot RPC (`craft_commands`, `craft_execute_batch`, `craft_doc_inspect`, `craft_screenshot`)
        // over opaque ('null') sandboxed iframe via webapp-vfs-shim.js + WebAppAgentBridge
        const regAgentSrc = fs.readFileSync(path.join(rootDir, 'system/userland/core/WebAppAgentBridge.js'), 'utf8');
        const parentMsgListeners = [];
        const agentHostWin = {
          location: { origin: 'https://atelier.local', href: 'https://atelier.local/' },
          ATELIER_HARDENING_POLICY: { external_apps_origin: '' },
          addEventListener: (t, fn) => { if (t === 'message') parentMsgListeners.push(fn); },
          removeEventListener: () => {},
          sys: {}
        };
        new Function('window', regHostSrc)(agentHostWin);
        new Function('window', regAgentSrc)(agentHostWin);
        const wcInst = new agentHostWin.StandaloneWebAppInstance({
          id: 'wordcraft',
          name: 'WordCraft',
          html_entry: 'apps/external/wordcraft/index.html',
          manifest: { id: 'wordcraft', source: 'external', entry: { html: 'apps/external/wordcraft/index.html' } }
        });
        agentHostWin.sys.webAppHost = {
          instances: new Map([['wordcraft', wcInst]]),
          get: (id) => (id === 'wordcraft' ? wcInst : null)
        };
        agentHostWin.sys.webAppAgentBridge.init();

        const wcLog = [];
        let wcDocText = '';
        const wcIframeListeners = [];
        const wcCanvas = { width: 800, height: 600, toDataURL: () => 'data:image/png;base64,' + 'A'.repeat(96), dispatchEvent: () => {} };
        const wcIframeWin = {
          __ATELIER_VFS_SHIM_CFG__: { enabled: true, hookOpen: true, hookSave: true, appId: 'wordcraft', craftPrefix: 'wordcraft' },
          get location() { throw new Error('SecurityError: Blocked a frame with origin from accessing a cross-origin frame.'); },
          document: { querySelector: (sel) => (sel === 'canvas' ? wcCanvas : null), querySelectorAll: () => [], addEventListener: () => {} },
          Event,
          wordcraft: {
            commands: async () => ({
              ok: true,
              result: [
                { id: 'file.new', label: 'New Document', enabled: true, params: { template: 'blank' } },
                { id: 'text.insert', label: 'Insert Text', enabled: true, params: { text: 'string' } }
              ]
            }),
            execute: async (cmd, params) => {
              wcLog.push({ cmd, params });
              if (cmd === 'text.insert') wcDocText += String((params && params.text) || '');
              return { ok: true, result: { applied: cmd } };
            },
            docInspect: async () => ({ ok: true, result: { text: wcDocText, paragraphs: 1 } }),
            uiInspect: async () => ({ ok: true, result: { backstage_open: false } })
          },
          addEventListener: (t, fn) => { if (t === 'message') wcIframeListeners.push(fn); },
          postMessage: (data) => {
            wcIframeListeners.forEach((fn) => fn({ source: wcIframeWin.parent, origin: 'https://atelier.local', data }));
          }
        };
        wcInst.getIframeElement = () => ({ contentWindow: wcIframeWin });
        wcIframeWin.parent = {
          postMessage: (data) => {
            parentMsgListeners.forEach((fn) => fn({ source: wcIframeWin, origin: 'null', data }));
          }
        };

        // Load shim inside simulated opaque WordCraft iframe -> automatically announces webos:craft-ready!
        new Function('window', regShimSrc)(wcIframeWin);

        const extCtxs = agentHostWin.sys.webAppAgentBridge.collectExternalContexts();
        const dynTools = agentHostWin.sys.webAppAgentBridge.getDynamicTools('autonomous_app', new Set());
        const findTool = (name) => dynTools.find((t) => t.name === name);
        const tCmds = findTool('craft_commands');
        const tBatch = findTool('craft_execute_batch');
        const tInspect = findTool('craft_doc_inspect');
        const tShot = findTool('craft_screenshot');

        const cmdsRes = tCmds ? await tCmds.handler({ app_id: 'wordcraft', filter: 'file,text' }, { disabledApps: new Set() }) : null;
        const batchRes = tBatch ? await tBatch.handler({
          app_id: 'wordcraft',
          steps: [
            { command: 'file.new', params: { template: 'blank' } },
            { command: 'text.insert', params: { text: 'Atelier WebOS Overview' } }
          ]
        }, { disabledApps: new Set() }) : null;
        const inspectRes = tInspect ? await tInspect.handler({ app_id: 'wordcraft' }, { disabledApps: new Set() }) : null;
        const shotRes = tShot ? await tShot.handler({ app_id: 'wordcraft' }, { disabledApps: new Set() }) : null;

        // Spoofed event.source MUST NOT register a fake Craft app
        parentMsgListeners.forEach((fn) => fn({
          source: {},
          origin: 'null',
          data: { type: 'webos:craft-ready', found: true, prefix: 'evilcraft', methods: { commands: true, execute: true } }
        }));
        const spoofBlocked = !agentHostWin.sys.webAppAgentBridge.remoteCraftByApp.has('evilcraft');

        const regAgentCraftOk = extCtxs.wordcraft && extCtxs.wordcraft.agent_protocol === 'craft-web-api'
          && Boolean(tCmds && tBatch && tInspect && tShot)
          && Boolean(cmdsRes && cmdsRes.success && cmdsRes.returned === 2)
          && Boolean(batchRes && batchRes.success && wcLog.some((e) => e.cmd === 'file.new') && wcLog.some((e) => e.cmd === 'text.insert'))
          && Boolean(inspectRes && inspectRes.success && inspectRes.document && inspectRes.document.text === 'Atelier WebOS Overview')
          && Boolean(shotRes && shotRes.success && shotRes._vision_image && shotRes._vision_image.data.length === 96)
          && spoofBlocked;

        // Verify beforeunload dirty mirroring from opaque sandbox -> WebAppVfsBridge.probeUnsavedChanges()
        const dirtyEvents = [];
        const dirtyIframeWin = {
          addEventListener: () => {},
          removeEventListener: () => {},
          parent: { postMessage: (d) => dirtyEvents.push(d) }
        };
        new Function('window', regShimSrc)(dirtyIframeWin);
        const onBu = () => {};
        dirtyIframeWin.addEventListener('beforeunload', onBu);
        const sawDirtyTrue = dirtyEvents.some((d) => d && d.type === 'webos:dirty' && d.dirty === true);
        dirtyIframeWin.removeEventListener('beforeunload', onBu);
        const sawDirtyFalse = dirtyEvents.some((d) => d && d.type === 'webos:dirty' && d.dirty === false);
        regExtInst._remoteBeforeUnloadDirty = true;
        const remoteProbe = regHostWin.sys.webAppVfsBridge.probeUnsavedChanges({ contentWindow: null }, regExtInst);
        const dirtyMirrorOk = sawDirtyTrue && sawDirtyFalse && remoteProbe.dirty === true && remoteProbe.source === 'beforeunload-shim';

        assert("REG-C05-AGENT (Compagnon IA -> WordCraft/Craft API via postMessage sur sandbox opaque 'null': craft_commands, craft_execute_batch, craft_doc_inspect, craft_screenshot + anti-spoof + beforeunload dirty)",
          regAgentCraftOk && dirtyMirrorOk,
          `proto=${extCtxs.wordcraft && extCtxs.wordcraft.agent_protocol},cmds=${cmdsRes && cmdsRes.success},batch=${batchRes && batchRes.success},doc=${inspectRes && inspectRes.document && inspectRes.document.text},shot=${shotRes && shotRes.success},spoof=${spoofBlocked},dirty=${dirtyMirrorOk}`
        );
      }
    }
  }
} catch (e) {
  assert("Phase 1 exécution runtime UI", false, e.stack);
}


console.log('\n============================================================');
console.log(` 📊 SCORECARD DES TESTS ISO-FONCTIONNELS JS : ${passedChecks}/${totalChecks} PASS`);
console.log('============================================================');

if (failures.length > 0) {
  console.error(`\n❌ Échecs détectés (${failures.length}) :`);
  failures.forEach(f => console.error(` - ${f.desc} : ${f.details}`));
  process.exit(1);
} else {
  console.log('\n🎉 VALIDATION RÉUSSIE : 100% ISO-FONCTIONNEL & SANS EXCEPTION RUNTIME !');
  process.exit(0);
}
