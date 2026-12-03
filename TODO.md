# 📋 Atelier by GallusTech — Feuille de Route & Backlog (`TODO.md`)

Ce document recense les évolutions produit restantes (**Phase 4**) pour **Atelier by GallusTech**, ordonnées par priorité, complexité et dépendances.

> [!NOTE]
> - **Historique achevé et archivé** : Phases 0 & 1 (Cybersécurité `SEC-01`–`SEC-11`), Phase 2 (Architecture noyau `ARCH-01`–`ARCH-03` + OAuth2 Tribune silencieux), Phase 3 (Qualité, i18n, `SyscallClient`, SRI, hygiène Git & découpage modulaire `QUAL-01`–`QUAL-05`), ainsi que `FEAT-01` (`system-monitor`), `FEAT-02` (`taskbar`), `FEAT-03` (`tribune`) et `FEAT-04` (`graphing-calc` — Calculatrice Scientifique, Programmeur & Traceur 2D) sont **terminés et validés** (`826/826 PASS`).
> - **Règles d'exécution (`.agents/AGENTS.md`)** :
>   - Toute fonctionnalité ou refactorisation doit rester **100 % iso-fonctionnelle**, sans fallback hardcodé dans `this.t('key')`.
>   - Les traductions spécifiques à une application doivent vivre dans `apps/<app>/locales/{fr,en,ja}.json` (et non dans `locales/`).
>   - Toute livraison est validée par `php tests/run_tests.php` (PHP Sécurité + PHP Fonctionnel + Node.js Runtime).

---

## 📊 Tableau de Suivi — Phase 4 (Backlog Actif)

| ID | Titre | Priorité | Complexité | Dépendances | Statut |
|---|---|:---:|:---:|---|:---:|
| `FEAT-06` | 🔗 Pont VFS Bidirectionnel pour Apps Externes (`WebAppHost` Open/Save Hook) | **P4 (Haute)** | `M` | `WebAppHost` | ✅ Fait |
| `FEAT-09` | 📚 Guide & Kit Développeur d'Applications WebOS (`docs/apps-guide.md` + `template-app`) | **P4 (Moyenne)** | `S` | — | ✅ Fait |
| `FEAT-12` | 📅 Calendrier, Agenda Partagé & CalDAV (`.ics`, rappels worker, Compagnon) | **P4 (Haute)** | `M` | `AtelierStore`, `Mailer` | ⬜ À faire |
| `FEAT-13` | 🗳️ Sondages, Prise de Date & Formulaires Publics (`/f/<token>`, façon Framadate) | **P4 (Haute)** | `S` | `FEAT-12` *(optionnel)* | ⬜ À faire |
| `FEAT-15` | ✅ Kanban & Gestionnaire de Tâches (`apps/tasks`, VFS + Compagnon) | **P4 (Haute)** | `M` | — | ⬜ À faire |
| `FEAT-16` | 🧠 Notes & Second Cerveau Wiki (`apps/notes`, `.md` + `[[wiki-links]]` + graphe) | **P4 (Haute)** | `M` | `doc-viewer` | ⬜ À faire |
| `FEAT-22` | 📸 Timeline Photos, Albums Virtuels & Déduplication (`apps/photos`, découplé `image-viewer`/`maps`) | **P4 (Haute)** | `M–L` | `FileIndexManager`, `image-viewer`, `maps` | ⬜ À faire |
| `FEAT-19` | 🎥 Visio & Partage d'Écran WebRTC P2P (`apps/meet`, signalisation PHP + `/m/<token>`) | **P4 (Haute)** | `M–L` | `AtelierStore` *(TURN opt.)* | ⬜ À faire |
| `FEAT-23` | 💬 Liseuse BD / Mangas & Comics `.cbz`/`.cbr` (`apps/comics-reader`, complément `epubReader`) | **P4 (Moyenne)** | `S` | `ArchiveEngine` | ⬜ À faire |
| `FEAT-25` | 🔐 Coffre-fort de Mots de Passe Zero-Knowledge E2EE (`apps/vault`, WebCrypto + TOTP) | **P4 (Moyenne)** | `M` | WebCrypto | ⬜ À faire |
| `FEAT-21` | 📰 Lecteur RSS, Podcasts & « Lire plus tard » (`apps/reader`, worker + revue IA) | **P4 (Moyenne)** | `S–M` | `bin/worker.php`, `UrlValidator` | ⬜ À faire |
| `FEAT-20` | 💬 Messagerie Privée & Salons d'Équipe (`apps/chat`, DM/groupes + E2EE opt.) | **P4 (Moyenne)** | `M` | `AtelierStore`, `users.public_key` | ⬜ À faire |
| `FEAT-14` | 📇 Carnet d'Adresses & vCard / CardDAV Léger (`apps/contacts`) | **P4 (Moyenne)** | `S–M` | `AtelierStore` | ⬜ À faire |
| `FEAT-17` | 📊 Tableur Léger CSV/TSV & Formules (`apps/sheets`) | **P4 (Moyenne)** | `M` | VFS | ⬜ À faire |
| `FEAT-18` | 🎨 Tableau Blanc Infini & Schémas (`apps/whiteboard`, post-its + Mermaid IA) | **P4 (Moyenne)** | `M` | Canvas/SVG | ⬜ À faire |
| `FEAT-26` | 🧰 Boîte à Outils Développeur & Fichiers (« Swiss Army Knife », `apps/toolbox`) | **P4 (Moyenne)** | `S` | — | ⬜ À faire |
| `FEAT-24` | 🎙️ Dictaphone, Mémo Vocal & Studio Audio Léger (`apps/recorder`) | **P4 (Moyenne)** | `S` | Web Audio / VFS | ⬜ À faire |
| `FEAT-05` | 🛠️ CLI & Terminal WebOS / VFS (100 % sans shell OS) | **P4 (Moyenne)** | `M` | — | ⬜ À faire |
| `FEAT-10` | 👥 Jeux Multijoueurs & Table Virtuelle de JDR / VTT (`apps/games/*`) | **P4 (Moyenne)** | `XL` | — | ⬜ À faire |
| `FEAT-29` | 🏠 Tableau de Bord & Widgets Bureau (`apps/dashboard` — agenda, tâches, RSS, quota) | **P4 (Moyenne)** | `S–M` | `FEAT-12`, `FEAT-15`, `FEAT-21` | ⬜ À faire |
| `FEAT-27` | 💶 Suivi de Budget & Finances Personnelles (`apps/budget`, CSV/OFX local & IA) | **P4 (Basse)** | `M` | VFS | ⬜ À faire |
| `FEAT-28` | 🍳 Hub Maison : Recettes `.md`, Courses Partagées & Garanties (`apps/home-hub`) | **P4 (Basse)** | `S–M` | VFS, Groupes | ⬜ À faire |
| `FEAT-30` | 🧊 Visionneuse 3D `.stl`/`.obj`/`.gltf`/`.glb` (`apps/model-viewer`) | **P4 (Basse)** | `M` | WebGL / VFS | ⬜ À faire |
| `FEAT-08` | 🕹️ Émulateurs Rétro 8/16-Bits & Doom Wasm (`apps/retro-station`) | **P4 (Basse)** | `L` | `WebAppHost` | ⬜ À faire |
| `FEAT-11` | 🔌 Atelier d'Émulation Matérielle Modulaire & Chimères (`apps/silicon-lab`) | **P4 (R&D)** | `XL` | `FEAT-08` | ⬜ À faire |
| `FEAT-07` | 🗄️ Visionneuse SQLite Client-Side (`apps/sql-viewer` — Optionnel) | **P4 (En réflexion)** | `M` | — | 💭 En réflexion |

---

## 🚀 Phase 4 — Feuille de Route Produit & Nouvelles Applications

### - [x] `FEAT-06` — 🔗 Pont VFS Bidirectionnel pour Apps Externes (`WebAppHost` Open/Save Hooking)
- **Priorité** : `P4 (Haute)` | **Complexité** : `M` | **Dépendances** : `system/userland/core/WebAppHost.js`
- **Description technique** :
  - Améliorer l'intégration transparente des applications autonomes/WASM auto-hébergées en *same-origin* dans `apps/` (ex. suite ArtCraft / PdfCraft / PixelCraft) afin qu'elles puissent **ouvrir et enregistrer directement les fichiers du VFS Atelier by GallusTech** sans obliger l'utilisateur à télécharger puis ré-uploader manuellement.
  - **Interception *same-origin* optionnelle (déclarable par app dans `config/external_apps.json` ou `manifest.json`)** :
    1. **Ouverture VFS (`Open Hook`)** : interception de `HTMLInputElement.prototype.click` (lorsque `type === 'file'`) et de `contentWindow.showOpenFilePicker()` dans l'iframe → ouvre un sélecteur de fichiers WebOS (galerie VFS filtrée par `accept`) avec un bouton de repli « Fichier local de l'ordinateur », puis injecte le `File` via `DataTransfer` + événement `change`.
    2. **Enregistrement VFS (`Save Hook`)** : interception de `contentWindow.showSaveFilePicker()` et des téléchargements `blob:` (`<a download>`) → propose « Enregistrer dans la Galerie WebOS » (dossier courant ou choix de dossier, via `SyscallClient.upload('upload_file', ...)` si l'utilisateur a la permission `can_upload`) en plus du téléchargement local.
    3. **Protocole `postMessage` standardisé** (`webos:vfs-pick`, `webos:vfs-save`, `webos:file-saved`) pour les apps tierces qui souhaitent s'y intégrer nativement (y compris *cross-origin*).
  - **Limites documentées** : le hooking DOM/API s'applique aux apps *same-origin* hébergées sous `apps/` ; les apps externes *cross-origin* restent limitées au protocole `postMessage` / paramètres d'URL (politique SOP navigateur).
- **Rapport d'exécution** :
  - *Statut* : `Terminé (2026-11-23)`
  - *Modifications* :
    - Création de `system/userland/core/WebAppVfsBridge.js` : capture `URL.createObjectURL` (survit aux `revokeObjectURL` immédiats), Open Hooks (`HTMLInputElement.prototype.click`, `showOpenFilePicker` avec `FileSystemFileHandle` virtuel + `createWritable()`), Save Hooks (`showSaveFilePicker`, `<a download href="blob:...|data:...">`), capture-phase DOM click hook, protocole `postMessage` authentifié par `event.source` (`webos:vfs-pick` / `webos:vfs-save`), configuration par manifeste (`vfsBridge`) et toggle utilisateur par app (`localStorage`).
    - Enrichissement de `system/userland/services/FilePickerService.js` : ajout de `pickSaveLocation()`, repli « Fichier local / Télécharger sur le PC » (`allowLocalFallback`), filtrage `accept` étendu aux MIME types exacts, migration sur `SyscallClient`, échappement HTML, i18n complet (`locales/{fr,en,ja}.json`, parité 745/745/745) et adaptation thème clair/sombre.
    - Intégration dans `system/userland/core/WebAppHost.js` (attachement automatique dans `attachIframeWindowHooks()`, ouverture multi-dossiers VFS & toggle `🔗 Pont VFS Galerie` dans le menu Fichier) et chargement dans `index.php`.
  - *Tests & Vérifications* : +11 nouvelles assertions `FEAT-06` dans `tests/test_js_runtime.mjs` ; suite complète **`239/239` Sécurité PHP + `283/283` Fonctionnels PHP + `315/315` Runtime JS = `837/837 PASS`** (`exit code 0`).
  - *Notes / Incidents* : Les iframes *cross-origin* sont ignorées proprement sans exception `SecurityError`.

---

### - [ ] `FEAT-05` — 🛠️ CLI & Terminal WebOS / VFS (`apps/terminal` — 100 % sans shell OS)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `M` | **Dépendances** : Aucune *(zéro `exec`/`proc_open` côté serveur : surface d'attaque système nulle)*
- **Description technique** :
  - Catégorie `system` | Icône `💻` | Locales autonomes dans `apps/terminal/locales/{fr,en,ja}.json`.
  - **Conçu comme un vrai CLI d'administration & de productivité WebOS** (et non un faux bash cosmétique ni un shell OS exposé), branché exclusivement sur `SyscallClient` et les services du bureau (respect strict de `PathValidator`, `DotfileManager` `.private`/`.password`, `PermissionsManager` et CSRF) :
    - **Commandes VFS lecture (Invité & Admin)** : `pwd`, `cd`, `ls [-l|-a]`, `tree`, `cat`, `head`, `tail`, `stat`, `exif <image>`, `find`, `grep`, `search <requête>`, `zip` (téléchargement d'archive du dossier).
    - **Commandes VFS écriture (Admin / selon permissions)** : `mkdir`, `touch`, `cp`, `mv`, `rm`, `comment <fichier> "<texte>"`, `lock` / `unlock` (gestion `.private`/`.password`).
    - **Commandes de pilotage WebOS** : `open <fichier>` (via `AppManager`), `launch <app>`, `ps` (fenêtres actives), `kill <winId>`, `theme [nom]`, `locale [fr|en|ja]`, `apps [list|enable|disable <id>]`, `sysinfo`, `cache clear` (Admin), `calc <expr>` (réutilise `GraphingCalcEngine`), `help`, `man <cmd>`, `clear`, `history`.
    - **Ergonomie CLI** : pipes côté client (`| grep`, `| head`, `| tail`, `| sort`, `| count`), autocomplétion `Tab` (commandes + chemins VFS du répertoire courant), historique persistant (`↑`/`↓`), coloration ANSI légère.
  - **Note sécurité** : aucune exécution de commandes OS côté PHP (`proc_open`/`exec` définitivement exclus). Si un environnement Linux complet est souhaité un jour, il relèvera d'un module 100 % client-side en WebAssembly (ex. BusyBox/v86 via `WebAppHost`).
- **Rapport d'exécution** :
  - *Statut* : `À faire`
  - *Date / Commit* : `—`
  - *Tests & Vérifications* : `—`
  - *Notes / Incidents* : `—`

---

### - [x] `FEAT-09` — 📚 Guide & Kit Développeur d'Applications WebOS (`docs/apps-guide.md` + `apps/template-app`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `S` | **Dépendances** : Aucune
- **Description technique** :
  - Rédiger un guide pas-à-pas complet et illustré (`docs/apps-guide.md`) couvrant tout le cycle de création et d'intégration d'une application dans Atelier by GallusTech :
    1. **Anatomie d'une app native** : structure `apps/<id>/`, `manifest.json` (`id`, `category`, `icon`, `scripts`, `entry`, `extensions`, `mimeTypes`, `autostartCapable`).
    2. **Cycle de vie `WebOSApp`** : `renderTab(tabId)` (apps à onglets) vs `renderContent()`, `bindEvents()`, `onOpen()`/`onClose()`, `this.storage`, `this.toast`, `this.dialog`, `MenuBarManager`, thèmes clair/sombre.
    3. **Internationalisation isolée** : création de `apps/<id>/locales/{fr,en,ja}.json`, chargement automatique par `PluginDiscovery::getAppTranslations()`, règle zéro fallback hardcodé dans `this.t()`.
    4. **Appels backend & sécurité** : `SyscallClient` (`this.api.get`/`post`/`upload`/`getText`), déclaration d'actions backend dynamiques dans `manifest.json` (`backend.actions` / `mutating_actions`), contrôles `AuthManager`, `PermissionsManager`, `PathValidator`, `DotfileManager` et `RateLimiter`.
    5. **Intégration d'apps web/WASM tierces** : auto-découverte `StandaloneWebAppManifestSynthesizer`, surcharges `config/external_apps.json`, pont fichiers `WebAppHost`.
    6. **Tests & validation** : comment ajouter des tests PHP (`GeneralUnitTest.php`, `SecurityUnitTest.php`) et runtime JS (`test_js_runtime.mjs`).
  - Synchroniser et moderniser `apps/template-app/` pour qu'il serve de squelette copier-coller 100 % conforme à ces bonnes pratiques.
- **Rapport d'exécution** :
  - *Statut* : `Terminé (2026-11-23)`
  - *Modifications* :
    - Refonte complète de `docs/apps-guide.md` (8 chapitres : anatomie, `manifest.json`, cycle de vie `WebOSApp` avec distinction `renderTab` vs `renderContent`, services Userland, i18n isolée par app, design system multi-thèmes, backend PHP Option A `AppEndpoint` / Option B `manifest.backend` + checklist sécurité, intégration d'apps WASM/tierces + `WebAppVfsBridge` + `postMessage`, et tests automatisés). Mise à jour de `README.md` (ajout Calculatrice & Hôte WASM/VFS).
    - Modernisation de `apps/template-app/` (`manifest.json` v2.1 format `entry`, `api.php` utilisant `project_root` `ARCH-01` + garde `is_admin` + validation longueurs, `app.js` corrigeant `MenuBarManager.registerAppMenu()`, `this.subscribe('theme:changed'/'locale:changed')`, démos `pickFile()` + `pickSaveLocation()` et 100 % i18n sans chaînes françaises en dur dans `apps/template-app/locales/{fr,en,ja}.json` en parité 56/56/56).
  - *Tests & Vérifications* : `php -l apps/template-app/api.php` OK ; +4 assertions `FEAT-09` ajoutées dans `tests/test_js_runtime.mjs` ; suite complète **`239/239` Sécurité PHP + `283/283` Fonctionnels PHP + `319/319` Runtime JS = `841/841 PASS`** (`exit code 0`).
  - *Notes / Incidents* : Plusieurs bugs latents du modèle d'origine (`registerAppMenus`, `theme:change`/`locale:change`, `base_dir` au lieu de `project_root`) ont été corrigés au passage.

---

### - [ ] `FEAT-10` — 👥 Jeux Multijoueurs & Table Virtuelle de JDR / VTT (`apps/games/jdr`, `chess-2p`, `konquest`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `XL` *(réalisable jeu par jeu)* | **Dépendances** : Aucune *(réutilisation du pattern SSE/polling sécurisé + stockage `storage/`)*
- **Description technique** :
  - Catégorie `games` | Locales autonomes `apps/games/<jeu>/locales/{fr,en,ja}.json` | **Socle réseau partagé léger** (salles identifiées par code de session, jetons de joueur, synchronisation par polling/SSE sécurisé sans dépendance WebSocket externe, purge automatique des salles inactives).
  - **1. Table Virtuelle de Jeu de Rôle — VTT « Table Idéale » (`apps/games/jdr`, 🎲)** *(chantier dédié — l'intégration Compagnon a été volontairement différée du Lot 0.C tant que le socle VTT n'est pas construit)* :
    - **Architecture duale & cloisonnement strict MJ vs Joueurs** :
      - Création de campagne et salle de session par le MJ (code d'invitation, jetons de rôle), persistance JSON dans `storage/` + export/import dans le VFS (sauvegarde de campagne).
      - **Séparation serveur stricte des secrets** : notes de scénario, calque caché, motivations des PNJ, jets derrière paravent et suggestions Co-MJ ne transitent **jamais** dans le payload réseau envoyé aux clients Joueurs.
    - **Espace Joueurs (immersion & fluidité)** :
      - **Plateau tactique interactif (Canvas 2D)** : chargement de cartes directement depuis la **galerie Atelier by GallusTech**, zoom/pan fluide, grille **carrée ou hexagonale** calibrable (échelle en mètres/cases), règle de mesure, gabarits de zones (cône, cercle, ligne) et **Brouillard de guerre (*Fog of War*)** révélé en temps réel par le MJ.
      - **Fiches de personnages & Jet 1-clic** : fiches modulaires (modèles JSON génériques ou systèmes classiques : caractéristiques, PV/ressources, états, inventaire, notes personnelles) reliées au moteur de dés (`1d20+5`, `2d20kh1` avantage/désavantage, `4d6dl1`, `1d100`, macros).
      - **Chat RP, Handouts & Ambiance** : historique horodaté, chuchotements (`/w`), affichage plein écran des *handouts* (lettres, indices, portraits issus de la galerie) poussés par le MJ, et lecteur d'ambiance sonore synchronisé pointant sur les fichiers audio du VFS.
    - **Écran du MJ & Gestion avancée des PNJ** :
      - **Gestionnaire de PNJ & Factions** : bibliothèque de PNJ réutilisables (portraits VFS, personnalité, tics de langage, motivations publiques vs secrètes, niveau de confiance envers le groupe, journal de leurs interactions passées, fiches de combat rapides).
      - **Calque caché, Scènes & Initiative** : pions/pièges/embuscades invisibles jusqu'à révélation 1-clic, pinceau/polygone *Fog of War*, traqueur d'initiative & tours de combat, scénario structuré en actes/scènes avec **horloges de menace (*clocks*)** et pistes/indices clés cochables.
    - **Compagnon Co-MJ (Assistant Privé du MJ — exclusif à la vue MJ)** :
      - **Contexte temps réel sécurisé (`getAgentContext()`)** : scène active, objectifs & secrets du MJ, fiches PJ/PNJ, derniers échanges RP/jets de dés et horloges de menace (zéro fuite automatique vers le chat joueurs ; toute publication publique passe par brouillon/validation HITL du MJ).
      - **Radar comportemental & Alertes utiles** : signaux discrets dans le panneau MJ lorsque les joueurs s'éloignent de l'intrigue, se séparent (opportunité d'embuscade ou de tension), contournent un obstacle de façon imprévue, démasquent un PNJ trop tôt, ou lorsqu'un joueur reste en retrait trop longtemps (proposition d'accroche personnelle).
      - **Guider, Piéger & Rythmer la partie** : propositions instantanées de pistes organiques pour ramener le groupe sans *railroading*, idées de pièges/complications/fausses pistes ou dilemmes moraux taillés sur les forces, faiblesses et historiques des PJ.
      - **Improvisation PNJ, Scénario & Rencontres** : création à la volée de PNJ crédibles (avec secret et réplique d'entrée), brouillons de dialogues RP cohérents avec le vécu de la campagne, descriptions sensorielles rapides et ajustement de difficulté d'une rencontre.
      - **Mémoire vivante de campagne** : suivi automatique des conséquences, dettes et promesses laissées par le groupe, mise à jour proposée du journal de campagne Markdown dans le VFS (`doc-viewer`) et génération du récapitulatif « Précédemment… » en début de séance suivante.
  - **2. Échecs & Dames 2 Joueurs (`apps/games/chess-2p`, ♟️)** :
    - **Échecs complets** : validation stricte de tous les coups légaux (roque, prise en passant, promotion, détection échec / mat / pat / nulle par répétition), surbrillance des coups possibles, historique algébrique, import/export **FEN / PGN**.
    - **Dames internationales (10×10) / classiques (8×8)** : ✅ *Livré en solo/local/IA Minimax + Compagnon-First dans `apps/games/checkers/`* (reste le mode 2 joueurs en ligne par salle partagée).
    - **Modes de jeu** : local (*pass-and-play* sur le même écran), solo contre **IA JS intégrée** (Minimax + élagage Alpha-Bêta à profondeur configurable), et **2 joueurs en ligne** par code de partie avec pendule (Blitz / Rapide / Classique).
  - **3. Konquest — Stratégie Spatiale 4X (`apps/games/konquest`, 🪐)** :
    - **Galaxie procédurale au tour par tour** : carte stellaire configurable (taille, nombre de planètes neutres, joueurs humains + bots IA de différents profils : agressif, défensif, expansionniste).
    - **Mécaniques tactiques** : chaque planète possède production/tour, garnison et *kill-ratio* (efficacité de combat) ; envoi de flottes avec délai de transit proportionnel à la distance euclidienne, résolution simultanée des batailles en fin de tour.
    - **Options avancées** : brouillard de guerre galactique (statistiques des planètes ennemies masquées jusqu'à reconnaissance), statistiques/courbes de puissance en fin de partie, mode hotseat local ou multijoueur tour par tour via salle partagée.
- **Rapport d'exécution** :
  - *Statut* : `À faire`
  - *Date / Commit* : `—`
  - *Tests & Vérifications* : `—`
  - *Notes / Incidents* : `—`

---

### - [ ] `FEAT-08` — 🕹️ Émulateurs Rétro 8/16-Bits & Doom Wasm (`apps/retro-station`)
- **Priorité** : `P4 (Basse)` | **Complexité** : `L` | **Dépendances** : `WebAppHost`
- **Description technique** :
  - Catégorie `games` | Icône `👾`.
  - Exécution de cœurs WASM / pur JS (NES, GB/GBC, Chip-8, C64, ZX Spectrum, Amstrad CPC, Apple II, Doom Shareware Wasm, DOSBox-lite) en s'appuyant sur `WebAppHost` / `StandaloneWebAppManifestSynthesizer` (associations `.nes`, `.gb`, `.gba`, `.wad` déjà présentes).
  - Glisser-déposer de ROMs depuis l'Explorateur, *Save States* dans `this.storage` ou VFS, support HTML5 Gamepad API.
- **Rapport d'exécution** :
  - *Statut* : `À faire`
  - *Date / Commit* : `—`
  - *Tests & Vérifications* : `—`
  - *Notes / Incidents* : `—`

---

### - [ ] `FEAT-11` — 🔌 Atelier d'Émulation Matérielle Modulaire & Machines Chimères (`apps/silicon-lab`)
- **Priorité** : `P4 (Exploration / R&D)` | **Complexité** : `XL` *(incrémental en jalons `M` → `L` → `XL`)* | **Dépendances** : `FEAT-08` *(synergie émulation)*, `WebAppHost` / Web Workers
- **Description technique** :
  - Catégorie `development` / `games` | Icône `🔌`.
  - **Architecture « Backplane Virtuel » pilotée par profils JSON** (100 % côté client, JS pur avec `TypedArray` + Web Worker, prêt pour substitution ponctuelle WASM) :
    - **Cœur Bus & Horloge (`BusMatrix`, `PagedMemoryMap`, `ClockScheduler`)** : table de pages mémoire rapide O(1) (ex. pages de 256 o / 1 Ko) pour RAM/ROM/Bank-Switching + routage MMIO / ports I/O + synchronisation multi-horloges par quanta (scanline / événements IRQ/NMI/DMA).
    - **Modules CPU indépendants** (contrat uniforme `reset()`, `step()`, `irq()`, `nmi()`, `getState()`/`setState()`) :
      1. **Jalon 1 (MVP)** : **Z80** (et variante **SM83** Game Boy), **MOS 6502** (et 2A03 sans BCD).
      2. **Jalon 2** : **Motorola 6809** / **68000** (table de décodage 64K sur opcodes 16 bits, utile pour TI-89/TI-92, Atari ST, Mega Drive, ou coprocesseurs).
    - **Modules Périphériques enfichables** :
      - Mémoire (`RAM`, `ROM`, `Flash`, `BankMapper` TI/CPC/MBC).
      - Vidéo : LCD monochrome `T6A04` (96×64 TI-83), Texte/HGR Apple II, `CRTC 6845` + Gate Array (CPC), `PPU 2C02` (NES), `VDP TMS9918` (MSX/SMS), et une carte vidéo modulaire inspirée **OCS Amiga-lite** (bitplanes, palette 4096 couleurs, Copper/Blitter simplifié).
      - Audio (`AY-3-8912`, `SN76489`, beeper 1-bit, synthétiseur Paula-lite via `AudioWorklet`).
      - Entrées/Sorties : matrices clavier configurables en JSON (TI-83 7×8, CPC 10×8, Apple II ASCII), Gamepad HTML5, UART série / Link port, lecteur disquette/K7 virtuel.
    - **Profils JSON de machines réelles & « Chimères »** :
      - *Machines réelles* : **TI-83 / TI-83+** (MVP idéal : Z80 + LCD T6A04 + clavier matriciel, support ROM utilisateur depuis le VFS + OS libre type KnightOS/mini-BIOS), **RC2014 / CP/M**, **ZX Spectrum 48K**, **Apple II+**, **Amstrad CPC 464/6128**, **NES**, **TI-89 (68k)**.
      - *Machines Chimères (« Franken-Machines »)* : assemblage libre en JSON (ex. **Apple II double-CPU 6502+Z80** façon Microsoft SoftCard, **Z80 + carte vidéo OCS 4096 couleurs**, **TI-83 couleur**) accompagné d'un **mini-assembleur / moniteur open-source** et de démos homebrew (puisqu'une ROM propriétaire 6502 ne s'exécute pas nativement sur Z80 sans pont/coprocesseur).
    - **Outils d'ingénierie intégrés** : débogueur pas-à-pas, désassembleur live, inspecteur registres/drapeaux/mémoire hexadécimale, visualiseur de topologie bus JSON, *Save States* JSON/binaires dans le VFS.
  - **Exigence légale & sécurité** : **aucune ROM/firmware propriétaire sous copyright dans le dépôt** ; chargement exclusif de ROMs fournies par l'utilisateur (VFS ou drag-and-drop local en mémoire) + fourniture de firmwares/BIOS/démos 100 % open-source pour un fonctionnement immédiat.
- **Rapport d'exécution** :
  - *Statut* : `À faire`
  - *Date / Commit* : `—`
  - *Tests & Vérifications* : `—`
  - *Notes / Incidents* : `—`

---

### - [ ] `FEAT-07` — 🗄️ Visionneuse SQLite Client-Side (`apps/sql-viewer` — Optionnel / En réflexion)
- **Priorité** : `P4 (En réflexion)` | **Complexité** : `M` | **Dépendances** : Aucune
- **Description technique** :
  - Catégorie `development` | Icône `🗄️`.
  - Périmètre volontairement allégé et **100 % côté client** (sans pont MySQL/sockets serveur) : ouverture directe des fichiers `.sqlite`/`.sqlite3`/`.db` de la galerie via `sql.js` (WASM) pour explorer le schéma (tables, index, vues), exécuter des requêtes `SELECT` en lecture sûre et exporter les résultats en `CSV`/`JSON`.
- **Rapport d'exécution** :
  - *Statut* : `En réflexion`
  - *Date / Commit* : `—`
  - *Tests & Vérifications* : `—`
  - *Notes / Incidents* : `—`

---

## 🌟 Nouvelles Applications Cloud, Productivité, Communication & Vie Quotidienne (`FEAT-12` – `FEAT-30`)

> [!TIP]
> Toutes ces applications respectent les invariants d'**Atelier by GallusTech** : stack légère **PHP + SQLite/JSON + JS Vanilla**, zéro grosse dépendance externe obligatoire, locales isolées `apps/<app>/locales/{fr,en,ja}.json`, respect strict des ACL/quotas/CSRF et contrat **Compagnon-First** (`getAgentContext()` / `executeAgentTool()`).

---

### - [ ] `FEAT-12` — 📅 Calendrier, Agenda Partagé & CalDAV (`apps/calendar`)
- **Priorité** : `P4 (Haute)` | **Complexité** : `M` | **Dépendances** : `AtelierStore`, `bin/worker.php`, `Mailer`
- **Description technique** :
  - Catégorie `productivity` | Icône `📅` | Locales autonomes `apps/calendar/locales/{fr,en,ja}.json`.
  - **Vues & Agendas** : vues Mois / Semaine / Jour / Agenda, multi-calendriers colorés (personnel, famille, projets partagés avec des utilisateurs ou groupes Atelier), événements récurrents (`RRULE` simple : quotidien, hebdomadaire, mensuel, annuel), fuseaux horaires et recherche.
  - **Interopérabilité & Rappels** : import/export standard **`.ics` (iCalendar)**, flux abonnement privé en lecture seule (jeton signé), rappels e-mail automatiques traités par `bin/worker.php` + `Mailer`, et à terme exposition **CalDAV** légère sur le modèle de `/dav/`.
  - **Prise de rendez-vous** : page publique optionnelle `/book/<token>` exposant uniquement les créneaux libres configurés par l'utilisateur.
  - **Compagnon-First** : consultation des disponibilités (`list_events`, `find_free_slots`), synthèse de la journée/semaine, et création/déplacement d'événements en HITL (*« bloque 2h demain matin pour le dossier client »*).
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-13` — 🗳️ Sondages, Prise de Date & Formulaires Publics (`apps/polls`)
- **Priorité** : `P4 (Haute)` | **Complexité** : `S` | **Dépendances** : `FEAT-12` *(intégration optionnelle)*
- **Description technique** :
  - Catégorie `productivity` | Icône `🗳️` | Locales autonomes `apps/polls/locales/{fr,en,ja}.json`.
  - **Prise de date (façon Framadate / Doodle)** : création rapide d'un sondage de créneaux (Oui / Si besoin / Non) ou de choix multiples, partageable par lien public `/f/<token>` (avec date d'expiration, mot de passe ou limite de réponses optionnels, anti-spam `RateLimiter`).
  - **Formulaires légers** : collecte structurée (texte, choix unique/multiple, date, note) avec export 1-clic des réponses en `.csv` dans le VFS et création directe de l'événement retenu dans `apps/calendar`.
  - **Compagnon-First** : création guidée d'un sondage, synthèse des résultats et détection automatique du créneau majoritaire.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-14` — 📇 Carnet d'Adresses & vCard / CardDAV Léger (`apps/contacts`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `S–M` | **Dépendances** : `AtelierStore`
- **Description technique** :
  - Catégorie `productivity` | Icône `📇` | Locales autonomes `apps/contacts/locales/{fr,en,ja}.json`.
  - Fiches contacts complètes (nom, e-mails, téléphones, adresses, organisation, anniversaire relié au Calendrier, avatar depuis le VFS, tags/groupes), carnets personnels + carnets partagés par groupe Atelier et annuaire interne des comptes actifs.
  - Import/export standard **`.vcf` (vCard 3.0/4.0)**, déduplication assistée, et exposition **CardDAV** légère ultérieure.
  - **Compagnon-First** : recherche rapide de contact (`search_contacts`) et brouillon de fiche structurée à partir d'un texte/signature copié (validation HITL).
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-15` — ✅ Kanban & Gestionnaire de Tâches (`apps/tasks`)
- **Priorité** : `P4 (Haute)` | **Complexité** : `M` | **Dépendances** : Aucune *(synergie `FEAT-12` Calendrier & Workflow Studio)*
- **Description technique** :
  - Catégorie `productivity` | Icône `✅` | Locales autonomes `apps/tasks/locales/{fr,en,ja}.json`.
  - Tableaux Kanban glisser-déposer (colonnes personnalisables, sous-tâches/checklists, priorités, étiquettes, dates d'échéance synchronisées avec le Calendrier, assignation multi-utilisateurs sur les tableaux partagés, pièces jointes pointant vers le VFS).
  - **Portabilité VFS & Time Machine** : option de sauvegarde directe d'un tableau au format `.kanban.json` ou Markdown dans un dossier du VFS (versionné dans Time Machine CAS et synchronisable en WebDAV).
  - **Compagnon-First** : lecture du tableau (`get_board`), ajout/déplacement de cartes en HITL, et synergie multi-fenêtres avec `doc-viewer` (*« extrait les actions de ce compte-rendu et crée les cartes Kanban »*).
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-16` — 🧠 Notes & Second Cerveau Wiki (`apps/notes`)
- **Priorité** : `P4 (Haute)` | **Complexité** : `M` | **Dépendances** : `doc-viewer` *(réutilisation sanitisation Markdown)*
- **Description technique** :
  - Catégorie `productivity` | Icône `🧠` | Locales autonomes `apps/notes/locales/{fr,en,ja}.json`.
  - Prise de notes ultra-rapide stockée sous forme de **vrais fichiers `.md`** dans `users/<me>/Documents/Notes/` (100 % ouvert, portable WebDAV, protégé par Time Machine CAS et Soft-Lock).
  - **Fonctionnalités *Obsidian-lite*** : liens bidirectionnels `[[Note]]` + panneau *Backlinks*, tags `#sujet`, vue **Graphe de connaissances** interactive (Canvas/SVG), recherche plein-texte instantanée via l'index SQLite et capture rapide depuis la Palette `Ctrl+Shift+P`.
  - **Compagnon-First** : recherche sémantique/mots-clés dans les notes personnelles (`search_notes`), création/enrichissement de notes structurées et synthèse transversale d'un dossier de notes.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-17` — 📊 Tableur Léger CSV/TSV & Formules (`apps/sheets`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `M` | **Dépendances** : VFS *(associations `.csv`, `.tsv`)*
- **Description technique** :
  - Catégorie `productivity` | Icône `📊` | Locales autonomes `apps/sheets/locales/{fr,en,ja}.json`.
  - Éditeur tabulaire fluide pour `.csv` / `.tsv` (sans serveur Collabora/OnlyOffice) : édition de cellules au clavier, ajout/suppression de lignes/colonnes, tri & filtres multi-colonnes, formules usuelles (`SUM`, `AVG`, `MIN`, `MAX`, `COUNT`, `IF`, références `A1:B10` évaluées dans un parseur sûr sans `eval`), graphiques SVG rapides (barres/courbes/camembert) et respect du Soft-Lock.
  - **Compagnon-First** : analyse statistique du tableau (`get_sheet_summary`), génération de formules/colonnes calculées et nettoyage de données en HITL.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-18` — 🎨 Tableau Blanc Infini & Schémas (`apps/whiteboard`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `M` | **Dépendances** : VFS *(extensions `.board.json`, export `.png`/`.svg`)*
- **Description technique** :
  - Catégorie `productivity` | Icône `🎨` | Locales autonomes `apps/whiteboard/locales/{fr,en,ja}.json`.
  - Canvas infini (zoom/pan fluide) avec outils dessin main levée, formes géométriques, connecteurs/flèches aimantés, post-its colorés, zones texte, collage d'images directement depuis le VFS, historique Annuler/Rétablir et export PNG/SVG vers le VFS.
  - **Compagnon-First** : génération automatique de mindmaps, organigrammes ou schémas d'architecture (JSON de nœuds/arêtes ou import Mermaid) déposés directement sur le tableau.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-19` — 🎥 Visio & Partage d'Écran WebRTC P2P (`apps/meet`)
- **Priorité** : `P4 (Haute)` | **Complexité** : `M–L` | **Dépendances** : `AtelierStore` *(serveur TURN `coturn` optionnel en Docker)*
- **Description technique** :
  - Catégorie `communication` | Icône `🎥` | Locales autonomes `apps/meet/locales/{fr,en,ja}.json`.
  - **Architecture adaptée à PHP (zéro Node.js requis)** :
    - **Mode P2P WebRTC maillé (2 à 5 participants)** : signalisation légère en pur PHP + SQLite (échange SDP/ICE par polling rapide 1 s ou SSE court, purge automatique des salles inactives), STUN configurable + support `coturn` (identifiants temporaires HMAC) dans `docker-compose.yml` pour traverser les NAT/pare-feux stricts.
    - **Mode Pont SFU (> 6 participants, optionnel)** : configuration admin vers une instance externe Jitsi / LiveKit auto-hébergée.
  - **Expérience réunion intégrée** : salles éphémères partageables par lien invité `/m/<token>` (avec salle d'attente / mot de passe optionnel), audio/vidéo, **partage d'écran** (`getDisplayMedia`), chat texte de séance, et bloc-notes collaboratif enregistré en Markdown dans le VFS.
  - **Compagnon-First** : prise de notes assistée et génération du compte-rendu + actions Kanban en fin de réunion.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-20` — 💬 Messagerie Privée & Salons d'Équipe (`apps/chat`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `M` | **Dépendances** : `AtelierStore`, `users.public_key`
- **Description technique** :
  - Catégorie `communication` | Icône `💬` | Locales autonomes `apps/chat/locales/{fr,en,ja}.json`.
  - Complément **privé et interne** à `apps/tribune` (qui reste un bouchot public/externe) : messages directs 1-à-1 entre comptes Atelier et salons privés associés aux groupes RBAC.
  - **Intégration VFS & Sécurité** : glisser-déposer de fichiers VFS avec aperçus sécurisés, réactions, recherche dans l'historique, notifications en barre des tâches, et option de **chiffrement de bout en bout (E2EE)** exploitant les colonnes `public_key` / `key_salt` déjà présentes dans la table `users`.
  - **Compagnon-First** : résumé des messages non lus d'un salon (encapsulé `[UNTRUSTED_CHAT_MESSAGES]`) et rédaction de brouillons de réponse (publication strictement HITL).
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-21` — 📰 Lecteur RSS, Podcasts & « Lire plus tard » (`apps/reader`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `S–M` | **Dépendances** : `bin/worker.php`, `UrlValidator`
- **Description technique** :
  - Catégorie `communication` | Icône `📰` | Locales autonomes `apps/reader/locales/{fr,en,ja}.json`.
  - Agrégateur **RSS 2.0 / Atom / JSON Feed** par utilisateur (dossiers thématiques, import/export **OPML**, statut lu/favori, lecture audio intégrée des flux Podcasts via `audio-player`).
  - Rafraîchissement planifié par `bin/worker.php` via `UrlValidator::safeCurlFetch` (anti-SSRF strict + sanitisation HTML DOMPurify-like côté client).
  - **Mode « Lire plus tard »** : sauvegarde d'un article nettoyé en fichier Markdown dans `users/<me>/Documents/Lectures/`.
  - **Compagnon-First** : **revue de presse quotidienne / thématique** synthétisant les articles non lus (avec liens sources vérifiés et protection anti-prompt-injection `[UNTRUSTED_FEED_CONTENT]`).
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-22` — 📸 Timeline Photos, Albums Virtuels & Déduplication (`apps/photos`)
- **Priorité** : `P4 (Haute)` | **Complexité** : `M–L` | **Dépendances** : `FileIndexManager` (SQLite), `image-viewer`, `maps`
- **Description technique** :
  - Catégorie `media` | Icône `📸` | Locales autonomes `apps/photos/locales/{fr,en,ja}.json` | **Ne déclare pas `mimeTypes`/`extensions` `image/*`** (évite toute collision avec `image-viewer`).
  - **Défi d'architecture — Photothèque découplée (zéro duplication avec `image-viewer`, `maps` et `explorer`)** :
    1. **Source de vérité unique dans le noyau (`FileIndexManager` + `MediaCatalogService`)** : enrichir la table SQLite `file_index` avec `taken_at` (`EXIF DateTimeOriginal`, fallback `mtime`), `camera_model`, `width`, `height`, `sha256` (calculé en tâche de fond par `bin/worker.php`), plus les tables `virtual_albums` / `virtual_album_items` — API de requêtage média unique respectant les ACL `DotfileManager`/`ShareManager`.
    2. **Délégation stricte de la visionneuse & retouche à `apps/image-viewer`** : `apps/photos` ne réimplémente ni lightbox, ni panneau EXIF, ni studio de retouche ; cliquer une photo ouvre `image-viewer` en lui passant la **playlist virtuelle** (mois, recherche ou album virtuel courant) via `AppManager`, avec synchronisation retour des favoris/tags/légendes via `EventBus`.
    3. **Délégation stricte de la cartographie Leaflet à `apps/maps`** : aucun second moteur Leaflet embarqué dans `apps/photos` ; un bouton *« Voir sur la carte 🗺️ »* transmet le jeu de photos filtré (année, album, tags) à `apps/maps` (et réciproquement, `apps/maps` peut ouvrir la photo dans `image-viewer` ou filtrer dans `apps/photos`). À terme, la modale Leaflet historique de `apps/explorer` (`ExplorerMapManager`) pourra elle aussi être unifiée vers `apps/maps`.
  - **Fonctionnalités propres à `apps/photos` (façon Immich / Google Photos)** :
    - **Frise chronologique infinie** regroupée par Année / Mois / Jour (curseur temporel latéral), filtres transversaux par appareil photo, présence GPS, favoris, tags ou plage de dates.
    - **Albums virtuels** (une même photo dans plusieurs albums sans jamais dupliquer le fichier sur disque) + partage d'album familial en 1 clic via `/s/<token>`.
    - **Souvenirs « Ce jour-là »** (photos prises à la même date les années précédentes) et **Détecteur de doublons** exacts (`sha256`) pour libérer du quota.
  - **Compagnon-First** : création d'albums thématiques par critères EXIF/date/lieu/tags, recherche dans la photothèque et légendage assisté par Vision (`vfs_view_image`).
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-23` — 📚 Liseuse BD, Mangas & Comics `.cbz`/`.cbr` (`apps/comics-reader`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `S` | **Dépendances** : `ArchiveEngine` *(complément naturel à l'`epubReader` tiers)*
- **Description technique** :
  - Catégorie `media` | Icône `🗯️` | Locales autonomes `apps/comics-reader/locales/{fr,en,ja}.json`.
  - **Ciblée sur les formats non couverts par l'`epubReader` tiers** : ouverture directe des archives **`.cbz`** (ZIP natif via `ZipArchive` / `ArchiveEngine`, sans tout extraire sur disque), **`.cbr`** (RAR si `unrar`/`7z` présent via `BinaryLocator`) et **`.cbt`** (TAR).
  - **Confort de lecture** : modes page simple / **double-page** (avec détection intelligente des planches panoramiques), sens de lecture **Occidental (LTR) ou Manga (RTL)**, ajustement hauteur/largeur, loupe de zoom, préchargement silencieux des 2 pages suivantes, raccourcis clavier/tactile, et **sauvegarde automatique de la page courante + marque-pages** par utilisateur (`users.preferences_json` / `AtelierStore`).
  - **Sécurité** : filtrage strict des entrées image raster uniquement (`.jpg`, `.jpeg`, `.png`, `.webp`, `.gif`), protection Zip-Slip/Zip-Bomb, en-têtes `CSP: sandbox` + `nosniff`.
  - **Compagnon-First** : état de lecture (`get_state` : titre, page courante/total, marque-pages), navigation (`go_to_page`) et résumé/note de lecture dans le VFS.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-24` — 🎙️ Dictaphone, Mémo Vocal & Studio Audio Léger (`apps/recorder`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `S` | **Dépendances** : Web Audio API / `MediaRecorder` / VFS
- **Description technique** :
  - Catégorie `media` | Icône `🎙️` | Locales autonomes `apps/recorder/locales/{fr,en,ja}.json`.
  - Enregistrement micro directement depuis le navigateur avec visualiseur de forme d'onde temps réel, pause/reprise, marquage de chapitres/timestamps en direct, découpe début/fin simple, et sauvegarde 1-clic dans `users/<me>/Music/` ou `Documents/` (`.webm`/`.ogg`/`.wav`).
  - Idéal pour mémos vocaux, prises de notes rapides, cours ou enregistrement local d'idées.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-25` — 🔐 Coffre-fort de Mots de Passe Zero-Knowledge E2EE (`apps/vault`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `M` | **Dépendances** : WebCrypto API (`SubtleCrypto`), `AtelierStore`
- **Description technique** :
  - Catégorie `utilities` | Icône `🔐` | Locales autonomes `apps/vault/locales/{fr,en,ja}.json`.
  - **Architecture strictement Zero-Knowledge** : chiffrement/déchiffrement **100 % côté client** via WebCrypto (`AES-256-GCM` + dérivation `PBKDF2-SHA256` ≥ 600 000 itérations depuis un mot de passe maître jamais transmis au serveur) ; le serveur ne stocke qu'un blob chiffré + sel par utilisateur.
  - **Fonctionnalités** : coffres fiches identifiants / notes sécurisées / clés SSH, **générateur de mots de passe & passphrases**, générateur de codes **2FA TOTP** intégré (compatible RFC 6238), verrouillage automatique après inactivité, purge automatique du presse-papiers après 30 s, et import/export chiffré (Bitwarden JSON / KeePass CSV).
  - **Sécurité Compagnon** : comme `settings`, `vault` est **strictement exclu** de `AgentToolRegistry` (`FORBIDDEN_APP_IDS`) — aucune IA ne peut lire ou interagir avec le coffre.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-26` — 🧰 Boîte à Outils Développeur & Fichiers (« Swiss Army Knife », `apps/toolbox`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `S` | **Dépendances** : Aucune *(100 % client-side JS)*
- **Description technique** :
  - Catégorie `development` | Icône `🧰` | Locales autonomes `apps/toolbox/locales/{fr,en,ja}.json`.
  - Collection d'outils instantanés hors-ligne en un seul onglet : formateur/validateur **JSON / YAML / XML**, testeur **Regex** avec groupes surlignés, encodeur/décodeur **Base64 / URL / JWT** (inspection sans envoi réseau), calculateur de **Hash (SHA-256/512)** sur texte ou fichier VFS, générateur **UUID v4 / QR Code SVG**, convertisseur couleurs (`HEX`/`RGB`/`HSL` + contraste WCAG) & timestamps Unix/ISO, et comparateur **Diff** rapide entre deux fichiers du VFS.
  - **Compagnon-First** : peut appeler les transformateurs et expliquer une regex ou un diff directement dans la fenêtre.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-27` — 💶 Suivi de Budget & Finances Personnelles (`apps/budget`)
- **Priorité** : `P4 (Basse)` | **Complexité** : `M` | **Dépendances** : VFS *(import `.csv`/`.ofx`)*
- **Description technique** :
  - Catégorie `productivity` | Icône `💶` | Locales autonomes `apps/budget/locales/{fr,en,ja}.json`.
  - Gestion budgétaire 100 % locale et souveraine (aucune connexion bancaire tierce obligatoire) : import de relevés `.csv` / `.ofx` depuis le VFS, catégorisation par règles automatiques, budgets mensuels par catégorie, suivi d'abonnements récurrents et graphiques SVG d'évolution des dépenses/épargne.
  - **Compagnon-First** : analyse des postes de dépenses, détection d'anomalies/doublons d'abonnements et catégorisation assistée (validation HITL).
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-28` — 🍳 Hub Maison : Recettes, Courses Partagées & Garanties (`apps/home-hub`)
- **Priorité** : `P4 (Basse)` | **Complexité** : `S–M` | **Dépendances** : VFS, Groupes Atelier
- **Description technique** :
  - Catégorie `utilities` | Icône `🍳` | Locales autonomes `apps/home-hub/locales/{fr,en,ja}.json`.
  - **Carnet de Recettes** stocké en `.md` / JSON illustré avec des photos du VFS, recalcul automatique des quantités selon le nombre de convives, mode « Cuisine » (écran épuré gros caractères + minuteurs intégrés), et envoi 1-clic des ingrédients vers une **Liste de courses partagée** entre membres d'un groupe famille.
  - **Coffre Garanties & Maison** : suivi des appareils/factures/garanties pointant directement vers les PDF/scans rangés dans le VFS, avec rappel avant fin de garantie via `bin/worker.php`.
  - **Compagnon-First** : idées de menus à partir d'ingrédients disponibles, conversion d'unités et génération automatique de la liste de courses.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-29` — 🏠 Tableau de Bord & Widgets Bureau (`apps/dashboard`)
- **Priorité** : `P4 (Moyenne)` | **Complexité** : `S–M` | **Dépendances** : `FEAT-12`, `FEAT-15`, `FEAT-21` *(modularité progressive)*
- **Description technique** :
  - Catégorie `system` | Icône `🏠` | Locales autonomes `apps/dashboard/locales/{fr,en,ja}.json`.
  - Vue synthétique configurable par utilisateur (en fenêtre ou en panneau widgets sur le Bureau) regroupant des cartes légères : horloge/date, prochains rendez-vous (`apps/calendar`), tâches prioritaires du jour (`apps/tasks`), derniers articles non lus (`apps/reader`), fichiers récents & jauge de quota VFS, et raccourcis rapides Compagnon.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`

---

### - [ ] `FEAT-30` — 🧊 Visionneuse 3D `.stl` / `.obj` / `.gltf` / `.glb` (`apps/model-viewer`)
- **Priorité** : `P4 (Basse)` | **Complexité** : `M` | **Dépendances** : WebGL / VFS
- **Description technique** :
  - Catégorie `media` | Icône `🧊` | Locales autonomes `apps/model-viewer/locales/{fr,en,ja}.json`.
  - Ouverture directe depuis l'Explorateur des modèles 3D (`.stl` binaire/ASCII, `.obj`, `.gltf`, `.glb` — très utile pour impression 3D, CAO légère ou assets créatifs) : rotation/zoom/pan fluides, mode filaire (*wireframe*), affichage des dimensions exactes (boîte englobante en mm), changement d'éclairage/matériau et capture d'instantané PNG enregistrée dans le VFS.
- **Rapport d'exécution** :
  - *Statut* : `À faire` | *Date / Commit* : `—` | *Tests* : `—`
