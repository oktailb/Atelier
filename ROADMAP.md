# 🗺️ Atelier by GallusTech — Feuille de Route Technique (`ROADMAP.md`)

Ce document recense exclusivement les **chantiers techniques et produit restant à réaliser** pour **Atelier by GallusTech**.

> 📌 **Documents complémentaires** :
> - [`BUSINESS.md`](BUSINESS.md) : vision produit, positionnement marketing, modèles économiques (Open-Core / SaaS / B2B), Go-To-Market et risques.
> - [`TODO.md`](TODO.md) : backlog opérationnel court terme (outils, jeux, améliorations ponctuelles).

---

## 1. Socle Déjà Livré *(Résumé)*

Les fondations cloud, sécurité, IA et Explorateur sont en production et validées par **1 040 / 1 040 tests automatisés** (`php tests/run_tests.php` + `node tests/test_js_runtime.mjs`, incluant la remédiation complète de l'audit de sécurité `SEC-AUD-01..27` et la veille/mise à jour système 1-clic Phase I Lot 1) :

| Phase | Périmètre livré | Statut |
|---|---|:---:|
| **Phase A** | Multi-utilisateurs SQLite WAL / JSON, RBAC 3 niveaux, inscription autonome, SMTP natif, 2FA TOTP + QR SVG local, OIDC PKCE, liens `/s/<token>`, quotas, sessions actives, export/suppression RGPD (`/e/<token>`). | ✅ |
| **Phase B** | `StorageDriver` (Local, S3/R2 SigV4, WebDAV, Google Drive) en `ext://`, `CredentialVault` AES-256-GCM, uploads chunked résumables, Corbeille 30j, versioning léger (5 révisions), index SQLite incrémental. | ✅ |
| **Phase C** | Passerelle WebDAV `/dav/` (App Passwords), worker asynchrone (`bin/worker.php`), sauvegardes d'instance ZIP + SHA-256, Docker Compose (PHP-FPM/Nginx/Supervisor/FFmpeg), assistant `/setup`, PWA. | ✅ |
| **Phase D (Lots 1–2)** | Pont natif `?host=parent` + Synthétiseur v2 (`apps/external/`), déploiement admin ZIP/URL anti-SSRF, veille SemVer GitHub avec validation admin, associations par défaut par utilisateur. | ✅ |
| **Phase E (Lots 1–4)** | Agent IA Universel **Compagnon** (`Ctrl+K`, multi-LLM OpenAI/Anthropic/Gemini/Ollama, Human-in-the-Loop, `WebAppAgentBridge` `craft-web-api` + `webos:agent-*`, contrat `WebOSApp`). | ✅ |
| **Phase G (Lots 1–6)** | Refonte complète de l'**Explorateur** : architecture modulaire, 3 profils (Pro Liste unifiée dossiers en premier / Vignettes / Multimédia) avec héritage par dossier, onglets, sidebar arborescente, Double Volet `F3`, zéro clic droit navigateur, transferts chunked/dossiers, Inspecteur 3 onglets (EXIF/Tags/Versions), Corbeille inline, Quick Look `Espace`, recherche multi-critères SQLite, flèches 2D, 9 outils IA et page dédiée dans les Paramètres (Simple/Double clic). | ✅ |
| **Phase I (Lots 0–3)** | Standard *Compagnon-First* sur toutes les apps natives (Lot 0.A–D), veille & mise à jour 1-clic Git/Docker + rollback (Lot 1), gestionnaire de packages unifié + catalogues signés SHA-256/Ed25519 + compatibilité WASM/Pyodide (Lot 2), migrations de schéma versionnées avec rollback snapshot, mode maintenance temporaire HTTP 503, santé prod & alertes Ops Email/Webhook HMAC (Lot 3). | ✅ |

---

## 2. Architecture Cible Cloud (Vue d'Ensemble)

```mermaid
flowchart TB
    Client["Navigateur WebOS (Desktop, Apps Natives, Apps WASM + VFS Bridge)"]
    OSClient["Clients OS Natifs (Windows/macOS/Linux/Mobile via WebDAV)"]

    subgraph Edge["Passerelle & Sécurité (Nginx / Traefik / TLS)"]
        Proxy["Reverse Proxy + Rate Limit + CSP + SSL"]
    end

    subgraph Kernel["Noyau PHP Atelier by GallusTech"]
        Auth["Auth & RBAC (Users, Groups, 2FA, OIDC, Share Links)"]
        Api["API Gateway + AppEndpoint + ActionRouter"]
        AiGw["AI Gateway (Multi-LLM Proxy, CredentialVault, Anti-SSRF)"]
        WebDav["Passerelle WebDAV"]
        Vfs["Couche VFS Unifiée (Quotas, Trash, Versioning, ACL)"]
        Worker["Worker Asynchrone (Miniatures, FFmpeg, ZIP, Indexation, Automatisations)"]
    end

    subgraph Data["Couche Données & Stockage"]
        Db["SQLite WAL (Self-Host) / PostgreSQL (SaaS)"]
        Storage["StorageDriver : Disque Local ou S3 / Cloudflare R2 / Scaleway"]
    end

    Client --> Proxy
    OSClient --> Proxy
    Proxy --> Auth
    Auth --> Api
    Auth --> WebDav
    Api --> Vfs
    Api --> AiGw
    WebDav --> Vfs
    Api --> Worker
    Vfs --> Db
    Vfs --> Storage
    Worker --> Db
    Worker --> Storage
```

> **Invariant préservé** : en mode auto-hébergé (*Community / Single-Node*), **SQLite (`PDO_SQLITE`) + disque local** restent le défaut zéro-dépendance déployable en 60 secondes.

---

## 3. Chantiers Restants

### ⚡ Phase H — Productivité Avancée, Automatisations & Time Machine (« Git-like »)
*Objectif : transformer Atelier en un poste de travail ultra-productif en exploitant les briques déjà présentes (`bin/worker.php`, `LlmGateway`, `TrashAndVersioningManager`, `AgentToolRegistry`, `AtelierStore`), tout en restant 100 % fidèle à la stack légère PHP + SQLite + JS Vanilla.*
*(Hors périmètre assumé : la co-édition temps réel CRDT multi-curseurs, trop dépendante du cœur interne de chaque application tierce WASM et inadaptée au modèle PHP stateless, est remplacée par un verrouillage doux léger).*

- [x] **Lot 1 — Hub IA Multi-Fenêtres & Contexte Attaché** *(effort `S` — livré & testé)* :
  - `os_list_windows` et `AgentToolRegistry.collectContext()` enrichis avec le `getAgentContext()`, le protocole et les outils disponibles de **toutes** les fenêtres ouvertes ; ciblage explicite par `window_id` dans `WebAppAgentBridge` (`craft_*`) et les outils natifs `app_*` (y compris multi-instances).
  - **Contexte attaché dans Compagnon** : glisser-déposer de fichiers/dossiers depuis l'Explorateur vers la barre ou la popup Compagnon, autocomplétion clavier/souris `@fichier` / `@fenêtre` (avec recherche VFS asynchrone), puces cliquables des fenêtres ouvertes, sélecteur VFS `📎` et préchargement sécurisé `[UNTRUSTED_ATTACHED_FILE]` des fichiers texte.
- [x] **Lot 2 — Automatisations (« Workflow Studio » / IFTTT intégré)** *(effort `M` — livré & testé)* :
  - Tables SQLite `automation_rules` et `automation_runs` (migration v7 `AtelierStore`), moteur `AutomationEngine.php`, API `AutomationActions.php` (CSRF) et exécution asynchrone par `JobQueueManager` + `bin/worker.php`.
  - **Déclencheurs** : `on_upload` (dossier + glob/extension), `on_dropbox_upload` (boîte de dépôt `/s/<token>`), `on_tag_added`, `schedule` (évaluateur cron 5 champs dans le worker).
  - **Actions natives** : auto-tagging (`ShareManager::setItemTags`), déplacement/renommage VFS sécurisé, résumé / extraction / classification IA vers Markdown (`LlmGateway` via clé utilisateur AES-256-GCM), notification email (`Mailer`) et webhook sortant (anti-SSRF `UrlValidator` + signature HMAC-SHA256).
  - **Garde-fous stricts & UI** : prévention des boucles infinies (`depth <= 1`), exécution dans les strictes ACL et quotas du propriétaire, journal d'exécution `automation_runs`, plafond quotidien IA (`ai_daily_quota`), et onglet dédié **⚡ Automatisations** (`apps/settings/automations-panel.js`, FR/EN/JA).
- [x] **Lot 3 — Time Machine & Historique « Git-like » Visuel** *(effort `M` — livré & testé)* :
  - `TrashAndVersioningManager` évolué vers un **Content-Addressed Store (CAS) SHA-256** en pur PHP (`storage/cas/objects/<xx>/<sha256>`, zéro dépendance au binaire `git`, rétro-compatible avec les anciennes versions `.bak`), portant la rétention à **30 révisions par fichier** avec déduplication automatique, statistiques CAS (`get_cas_stats`) et ramasse-miettes des blobs orphelins (`gc_cas_blobs`).
  - **Jalons nommés (« Snapshots / Tags »)** sur fichier unique **ou dossier entier** (`storage/snapshots/`, `create_snapshot`, `list_snapshots`, `restore_snapshot`, `delete_snapshot`) : manifeste JSON pointant vers les empreintes SHA-256 + note de révision, restauration non-destructive (sauvegarde automatique avant écrasement) et respect strict des ACL/quotas.
  - **Diff visuel intégré dans l'Explorateur** (`apps/explorer/scripts/explorer-timemachine.js` + onglet Versions de `explorer-inspector.js`, FR/EN/JA) : diff texte/code ligne-à-ligne en JS pur (numéros de ligne, filtre changements seuls), **comparateur d'images Avant/Après à curseur** (images raster via `get_version_diff`), et création/restauration de jalons directement depuis l'inspecteur.
- [x] **Lot 4 — Productivité Quotidienne & Présence Légère** *(effort `S` — livré & testé)* :
  - **Palette de commandes globale (`Ctrl+Shift+P`)** (`CommandPaletteService.js`, raccourci `ShortcutManager` + bouton `⌘`) : recherche instantanée SQLite (`search_file_index`), lancement d'applications, bascule de thèmes/vues Explorateur et actions système au clavier.
  - **Modèles de documents (`.templates/`)** (`DocumentTemplateManager.php` + `+ Nouveau → Depuis un modèle…` dans l'Explorateur) : 4 modèles intégrés localisés FR/EN/JA (compte-rendu de réunion, suivi de projet, budget CSV, note structurée) + découverte automatique des dossiers `.templates/` (personnel, dossier courant, global) avec substitution `{{date}}`/`{{title}}`/`{{author}}` et garde-fous ACL/extensions/quotas.
  - **Verrouillage doux collaboratif (*Soft-Lock* & Présence légère)** (`FileLockManager.php` TTL 90s + `FilePresenceService.js` intégré dans `DocViewer` et `WebAppHost`) : avertissement non-bloquant avec 3 choix (*Ouvrir en lecture seule*, *Dupliquer*, *Éditer quand même*), battement 30s et libération automatique.
  - **Widget Mode Focus / Pomodoro & Ambiance sonore** (`FocusPomodoroService.js` en barre des tâches) : minuteur Pomodoro (25/5/15 min + compteur de sessions + carillon synthétisé) et paysages sonores générés localement en **Web Audio API pure** (pluie, vent, bruit rose — zéro fichier audio tiers).
- [x] **Lot 5 — Compagnon v2 : Conscience Système, Vision VFS, Mémoire Active & Pont Phase H** *(effort `S–M` — livré & testé)* :
  - **Manifeste dynamique de capacités plateforme (anti-« cécité »)** : injection automatique dans le prompt système de Compagnon (`AiCopilotService._buildSystemPrompt` + `AgentToolRegistry.collectCapabilities()` / `formatCapabilitiesPrompt()`) d'un inventaire vivant et auto-maintenu des briques actives d'Atelier (Workflow Studio + `on_file_saved`, Time Machine CAS, Modèles `.templates/`, Soft-Lock, Vision `vfs_view_image` + `craft_screenshot` débloqué au lancement d'une app Craft, Palette `Ctrl+Shift+P`, Focus/Pomodoro, Sandbox JS, statut `allowVision`), afin qu'aucune nouvelle fonctionnalité ne reste invisible au LLM.
  - **Pont outils Compagnon × Phase H (`AgentToolRegistry`)** :
    - **Vision VFS directe (`vfs_view_image`)** : inspection visuelle directe d'une image raster du VFS (redimensionnée via canvas offscreen ≤ 1024px, rejet strict `.svg`, gated sur `allowVision` et modèle multimodal) sans nécessiter d'ouvrir une app Craft.
    - **Automatisations (`automation_list`, `automation_create`) + déclencheur `on_file_saved`** : consultation et proposition de règles d'observation/réaction (soumises à confirmation HITL et aux ACL propriétaire), avec déclenchement automatique non-bloquant lors de `save_text_file` (`FileActions.php` → `AutomationEngine::onFileSaved`) et option UI dans Workflow Studio (FR/EN/JA).
    - **Time Machine & Modèles (`tm_create_snapshot`, `tm_list_versions`, `vfs_list_templates`, `vfs_create_from_template`)** : création de jalons CAS de sécurité avant opération lourde et génération de documents depuis `.templates/` ou les modèles intégrés.
  - **Mémoire longue active (validation humaine)** : bouton *« ✨ Synthétiser mes préférences »* dans l'onglet Mémoire (`AiCopilotService.synthesizePreferencesFromChat()`) proposant 1–3 préférences structurées en cartes cliquables (*Retenir* / *Ignorer*, zéro écriture silencieuse).
  - **Bac à sable léger & réponses enrichies** : outil `js_sandbox_eval` exécutant les calculs/transformations JSON-CSV dans un **Blob Web Worker JS isolé** (timeout 2s, réseau/DOM désactivés, zéro exécution serveur) et boutons d'actions rapides cliquables `[action:Label|Prompt]` échappés XSS dans les bulles Compagnon.

---

### 📦 Phase I — Interactivité Native « Compagnon-First », Packages & Cycle de Vie en Production
*Objectif : hisser l'ensemble des applications natives WebOS au niveau d'interactivité « Compagnon-First » de référence (`games/checkers`), industrialiser la maintenance en production (VPS bare-metal `git pull` et conteneurs Docker GHCR) et unifier la gestion du cycle de vie des paquets (noyau Atelier, applications externes, thèmes et vues) sans recourir systématiquement au SSH, tout en maintenant un niveau de sécurité maximal (SuperAdmin uniquement, zéro `docker.sock`).*

- [x] **Lot 0 — Mise à niveau « Compagnon-First » des applications natives (standard *Checkers*)** *(effort `M–L` — livré & testé : Sous-lots 0.A, 0.B, 0.C & 0.D)* :
  - **Contrat cible & *Lessons Learned* (`games/checkers`)** : `getAgentContext()` auto-suffisant (état structuré + vue synthétique + actions légales avec IDs courts), exécution 1-appel (`executeAgentTool()`), tolérance de formatage des IDs (`"m1:18-23"`), rejet explicite (`rejected: true` + options valides + bandeau d'alerte in-app), relance corrective automatique si le LLM répond en prose sans appeler l'outil, file d'attente anti-drop quand Compagnon est occupé, notification explicite de fin de partie (victoire/défaite/nul), ciblage `window_id` multi-fenêtres et règle système anti-prose (`AiCopilotService`).
  - [x] **Sous-lot 0.A — Harmonisation des 6 apps déjà branchées + fiabilisation `checkers`** *(livré & testé)* :
    - `games/checkers` (résolution `"m1:18-23"`, file d'attente anti-drop, relance corrective 1-fois si coup non exécuté, diagnostic clair des refus/prises obligatoires & notification auto de victoire/défaite/nul à Compagnon),
    - `doc-viewer` (`get_content` borné, `edit_text` respectant le Soft-Lock, `save_document` HITL, outline Markdown, ciblage `window_id` & bandeau commentaire),
    - `maps` (`list_markers` avec IDs `p1..pN`, `focus_marker`, `measure_route` Haversine, ciblage `window_id` & bandeau in-app),
    - `graphing-calc` (`analyze_function` racines/extremums/intersections numériques & bandeau pédagogique in-app),
    - `games/hanoi` & `games/8queens` (`legal_moves` / damier ASCII, refus explicites `rejected: true`, `victory_notice` & bandeau Compagnon in-app),
    - `explorer` (ciblage `window_id` & bandeau de feedback discret auto-masqué).
  - [x] **Sous-lot 0.B — Médias & Archives** *(livré & testé)* :
    - `image-viewer` (`get_state` EXIF/zoom/album `i1..iN`, `inspect_current` connecté à la Vision avec refus `.svg`, `navigate`, `edit_image`, `set_caption` HITL `save_comment` + `set_item_tags` & bandeau ✨ in-app),
    - `audio-player` (`get_state`, `control` play/pause/toggle/next/prev/seek/volume/mute/playback_rate/loop/shuffle/select_track `t1..tN`, `load_tracks` & bandeau ✨ in-app),
    - `video-player` (`get_state`, `control`, `capture_frame` vers Vision Compagnon via canvas offscreen, `load_videos` & bandeau ✨ in-app),
    - `archive-manager` (`list_entries` `e1..eN`, `search_entries` avec filtre UI live, `extract_entries` HITL vers endpoint sécurisé `extract_archive` anti-Zip-Slip/quota/extensions interdites, `create_archive` HITL `enqueue_job` `build_zip_archive` & bandeau ✨ in-app).
  - [x] **Sous-lot 0.C — Jeux natifs restants** *(livré & testé)* :
    - `games/pipe` (grille ASCII Unicode + ports `U/R/D/L` + détection de fuites, `get_state`, `rotate_tile` 1-call tolérant `r2c3`/`2,3`/`C2` + `victory_notice`, `hint` symétrique, `new_game` & bandeau ✨ in-app),
    - `games/foot` (rôle **Coach / Commentateur / Organisateur** adapté au temps réel 60 FPS — zéro micro-pilotage de raquette : `get_state` + timeline des buts, `configure_match` difficulté/score cible/durée/noms d'équipes, `control` pause/reprise/nouveau match, `post_commentary` bandeau live in-app),
    - `games/jdr` *(différé vers le chantier VTT complet `FEAT-10` détaillé dans `TODO.md` : table idéale MJ/PNJ + joueurs + Compagnon Co-MJ privé)*.
  - [x] **Sous-lot 0.D — Système, Communication & Gabarit** *(livré & testé)* :
    - `system-monitor` (`get_telemetry`, `manage_process` par `window_id`/PID, `clear_caches` HITL),
    - `tribune` (`get_recent_posts` borné `[UNTRUSTED_TRIBUNE_POSTS]` avec reconstitution complète du fil de conversation par horloge sur tout le backend chargé, `draft_post` pré-remplissage sécurisé avec vérification d'horloge + surbrillance + bandeau ✨, `post_message`/`schedule_post` HITL, `switch_board`),
    - `autorun-editor` (`get_config`, `update_rule` `set_meta`/`add_step`/`update_step`/`remove_step`, `save_config` HITL),
    - `browser` (volontairement sobre anti-SSRF/quota : `get_state` URL/titre/onglets, `open_url` HITL bloquant `javascript:`/loopback/IP privées, `manage_tabs`),
    - `template-app` (squelette modèle *Compagnon-First* v2.2 prêt à l'emploi pour les futures apps).
  - *(Exception sécurité conservée : `settings` reste strictement bloqué dans `FORBIDDEN_APP_IDS`.)*
- [x] **Lot 1 — Veille & Mises à Jour Système 1-Clic (SuperAdmin)** *(effort `S–M` — livré)* :
  - **Détection universelle (`SystemUpdateService`)** : détection automatique du mode d'installation (**dépôt Git** via `.git`, **conteneur Docker** via `BUILD_INFO.json` / `ARG` injectés au build dans `Dockerfile` & `.github/workflows/docker-publish.yml`, ou **archive**).
  - **Comparaison & Changelog différentiel** : interrogation mise en cache (30 min) via `UrlValidator::safeCurlFetch` (`GitHub Compare API` ou `git fetch` + `git log HEAD..origin/<branch>`) exposant commits en retard, auteurs, dates, messages et liens GitHub.
  - **Alerte discrète & Carte Settings (SuperAdmin uniquement)** : toast/pastille au login SuperAdmin lorsqu'une mise à jour est disponible (avec « Ignorer cette version ») + section dédiée dans Control Panel affichant diagnostic d'environnement (`working tree` propre, permissions d'écriture PHP, `safe.directory`).
  - **Exécution sécurisée Mode Git (`git pull --ff-only`)** : opt-in explicite (`ATELIER_ALLOW_SELF_UPDATE`), réservé `superadmin` + CSRF + verrou `flock` + audit, **snapshot pré-vol automatique** (`InstanceBackupService::createBackup`), `git pull --ff-only origin <branch>`, `opcache_reset()` + purge des caches, bouton **Rollback** vers le SHA précédent et rechargement automatique du navigateur.
  - **Exécution sécurisée Mode Docker (sans `docker.sock`)** : commande `docker compose pull && docker compose up -d` prête à copier + support optionnel d'un **webhook de mise à jour authentifié** (Watchtower HTTP API / Portainer, token chiffré dans `CredentialVault`) avec attente du healthcheck et refresh auto.
- [x] **Lot 2 — Gestionnaire de Packages Unifié (Noyau, Apps, Thèmes & Extensions)** *(effort `M` — livré & testé)* :
  - **Service unifié (`PackageManagerService`) & UI Settings (`packages-panel.js`)** : unifie le cycle de vie Noyau, Applications externes (`apps/external/`), Thèmes communautaires (`themes/<slug>/` avec liste blanche CSS/polices/images stricte et protection des thèmes noyau) autour d'un **registre de catalogues JSON signés** (sommes **`SHA-256`** obligatoires + vérification de signature **Ed25519** optionnelle via `ext-sodium`) et d'une **file de mises à jour groupées** (`pkg_batch_update`) avec prévisualisation des notes de version (*changelog*).
  - **Canaux de livraison (*Release Channels*)** : choix par instance entre `stable` (tags SemVer `v*.*.*`), `beta` / pré-versions (`-alpha`/`-beta`/`-rc`), ou `main` (suivi continu).
  - **Vérifications d'intégrité & Pré-requis** : contrôle version PHP, extensions PHP, version minimale du noyau Atelier et formats d'archives avant toute installation ou mise à jour.
  - **Compatibilité WASM avancée (`ExternalAppManager` & `StandaloneWebAppManifestSynthesizer` — cas Pyodide)** : détection souple du point d'entrée HTML (`index.html`, `console.html`/`app.html`/`main.html`, ou `.html` unique à la racine) + **purge opt-in sécurisée** sur confirmation Admin explicite (`strip_confirm_token` lié SHA-256) des fichiers scripts/binaires non-web (`.bat`, `.sh`, etc.) sans garantie, tout en maintenant un blocage absolu non-contournable sur `.php`/`.phar`/`.htaccess` dangereux/symlinks/Zip-Slip.
- [x] **Lot 3 — Migrations Automatisées, Mode Maintenance & Santé Prod** *(effort `S–M` — livré & testé)* :
  - **Migrations de schéma versionnées (`MaintenanceAndMigrationService` + `SqliteStoreDriver` v8)** : suivi `storage_schema_version` sur SQLite & JSON, exécution idempotente et transactionnelle post-update (`SystemUpdateService::applyUpdate`) ou à la demande (`run_storage_migrations`), avec instantané pré-migration automatique et restauration automatique (`InstanceBackupService::restoreBackup` vérifié SHA-256 & anti-Zip-Slip) en cas d'échec.
  - **Bannière / Mode Maintenance léger (`storage/maintenance.json`)** : verrouillage temporaire des écritures API (`HTTP 503 maintenance_mode` dans `ActionRouter::dispatch`) pendant les mises à jour, migrations ou restaurations de sauvegarde (avec expiration TTL automatique et bypass SuperAdmin) + bannière globale légère côté client (`#atelierMaintenanceBanner`).
  - **Santé Prod (`get_prod_health`) & Notifications Ops (`notifyOps`)** : panneau de santé consolidé (stockage, backups, schéma, SQLite WAL, disque, OPcache, Vault, jobs, restauration d'instantanés) + alertes optionnelles par e-mail (`Mailer`) et/ou webhook sortant anti-SSRF signé `HMAC-SHA256` (`X-Atelier-Signature`) lors de la détection d'une nouvelle release (dédupliquée par `ops_last_notified_sha`), d'une mise à jour, d'un rollback ou d'un échec de migration.

---

### 🟧 Phase D *(Fin)* — Galeries de Livraison Client & Marque Blanche
*Objectif : livrer les deux fonctionnalités commerciales à forte valeur perçue pour photographes, créatifs et studios B2B.*

- [ ] **Mode « Galerie de Livraison Client »** *(effort `M`)* :
  - Présentation épurée sans barre WebOS complexe sur les liens partagés `/s/<token>` : choix de mise en page (Mosaïque / Polaroid / Cinéma).
  - **Filigrane dynamique** sur les aperçus (protégeant les originaux HD avant validation/paiement).
  - Système de **sélection / favoris client** (*proofing*), commentaires horodatés et téléchargement sélectif ZIP HD.
- [ ] **Marque Blanche (*White-Label*) complète** *(effort `S–M`)* :
  - Personnalisation par instance/organisation : nom de marque, logo, favicon, domaine personnalisé (`cloud.monstudio.fr`), palette de couleurs, page de connexion et mentions légales.

---

### ☁️ Phase B *(Extensions optionnelles)* — Connecteurs Cloud & Imports Tiers
- [ ] Connecteurs additionnels dans `ExternalMountManager` : **OneDrive** / **Dropbox** / **iCloud**.
- [ ] Assistant OAuth interactif **Google Picker** (`drive.file` / Google Photos Picker API).
- [ ] Connecteur **Instagram Business/Creator Graph API** & importateur d'archives **Meta / Google Takeout**.

---

### 🟥 Phase F — Infrastructure SaaS Hébergée (« Atelier Cloud »)
*Objectif : proposer un service hébergé clé en main, rentable dès les premiers clients et sécurisé par isolation stricte (voir [`BUSINESS.md`](BUSINESS.md) pour la tarification et le Go-To-Market).*

- [ ] **Architecture « Silo par Client »** :
  - Chaque client/studio dispose de **son propre micro-conteneur isolé + sa base SQLite dédiée + son préfixe/bucket S3/R2 dédié** (Docker / Coolify / Nomad + Traefik TLS automatique) pour une isolation maximale et une migration/résiliation triviale.
- [ ] **Portail Client & Facturation (Control Plane)** :
  - Inscription, choix de formule, paiement récurrent (Stripe / Paddle), provisionnement automatique en < 30 secondes, gestion du domaine personnalisé et suivi de consommation de stockage.
- [ ] **Souveraineté & Coffre-fort E2EE (Option future)** :
  - Hébergement 100 % européen (Hetzner / Scaleway / OVH + Object Storage EU), TLS 1.3 + chiffrement au repos, et option **coffre-fort chiffré de bout en bout (E2EE / Zero-Knowledge côté client)** via WebCrypto API (schéma DB déjà prêt en Phase A.1).

---

## 4. Ordre de Priorité Recommandé

1. **Phase H (Lots 1 → 4)** : Productivité avancée — Hub IA multi-fenêtres, **Workflow Studio**, **Time Machine « Git-like »**, Palette `Ctrl+Shift+P`, modèles `.templates/` et *Soft-Lock* *(effort `M` — fort impact quotidien ; Phase I Lot 1 déjà livré)*.
2. **Phase D (fin)** : Galeries de Livraison Client (proofing, filigrane, sélection) + Marque Blanche *(effort `M` — différenciateur commercial immédiat)*.
3. **Phase I (Lots 2 → 3)** : Gestionnaire de packages unifié (catalogues signés, canaux `stable`/`beta`/`main`), migrations versionnées et mode maintenance *(effort `M` — socle industriel pré-SaaS)*.
4. **Phase F** : Démo live publique + Control Plane SaaS (« Atelier Cloud ») *(effort `L` — monétisation récurrente en silos isolés)*.
5. **Phase B (extensions)** : Connecteurs cloud additionnels (OneDrive/Dropbox/iCloud/Google Picker/Takeout) selon la demande terrain.
