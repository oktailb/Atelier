# 🗺️ Atelier by GallusTech — Feuille de Route Technique (`ROADMAP.md`)

Ce document recense exclusivement les **chantiers techniques et produit restant à réaliser** pour **Atelier by GallusTech**.

> 📌 **Documents complémentaires** :
> - [`BUSINESS.md`](BUSINESS.md) : vision produit, positionnement marketing, modèles économiques (Open-Core / SaaS / B2B), Go-To-Market et risques.
> - [`TODO.md`](TODO.md) : backlog opérationnel court terme (outils, jeux, améliorations ponctuelles).

---

## 1. Socle Déjà Livré *(Résumé)*

Les fondations cloud, sécurité, IA, Explorateur, productivité, cycle de vie prod et cybersécurité post-quantique sont en production et validées par **1 147 / 1 147 tests automatisés** (`php tests/run_tests.php` + `node tests/test_js_runtime.mjs`, incluant la remédiation complète des audits de sécurité `SEC-AUD-01..27` et `AUD-J-01..23`) :

| Phase | Périmètre livré | Statut |
|---|---|:---:|
| **Phase A** | Multi-utilisateurs SQLite WAL / JSON, RBAC 3 niveaux, inscription autonome, SMTP natif, 2FA TOTP + QR SVG local, OIDC PKCE, liens `/s/<token>`, quotas, sessions actives, export/suppression RGPD (`/e/<token>`). | ✅ |
| **Phase B (socle)** | `StorageDriver` (Local, S3/R2 SigV4, WebDAV, Google Drive) en `ext://`, `CredentialVault` AES-256-GCM/libsodium à keyring versionné, uploads chunked résumables, Corbeille 30j, versioning CAS, index SQLite incrémental. | ✅ |
| **Phase C** | Passerelle WebDAV `/dav/` (App Passwords + pré-auth `PUT`), worker asynchrone (`bin/worker.php`), sauvegardes d'instance ZIP + SHA-256, Docker Compose (PHP-FPM/Nginx/Supervisor/FFmpeg + `libsodium`), assistant `/setup`, PWA. | ✅ |
| **Phase D (Lots 1–2)** | Pont natif `?host=parent` + Synthétiseur v2 (`apps/external/`), déploiement admin ZIP/URL anti-SSRF, veille SemVer GitHub avec validation admin, associations par défaut par utilisateur. | ✅ |
| **Phase E (Lots 1–4)** | Agent IA Universel **Compagnon** (`Ctrl+K`, multi-LLM OpenAI/Anthropic/Gemini/Ollama, FinOps BYOK, Human-in-the-Loop, `WebAppAgentBridge` `craft-web-api` + `webos:agent-*`, contrat `WebOSApp`). | ✅ |
| **Phase G (Lots 1–6)** | Refonte complète de l'**Explorateur** : architecture modulaire, 3 profils (Pro Liste / Vignettes / Multimédia) avec héritage par dossier, onglets, sidebar arborescente, Double Volet `F3`, transferts chunked/dossiers, Inspecteur 3 onglets, Corbeille inline, Quick Look `Espace`, recherche multi-critères SQLite & 9 outils IA. | ✅ |
| **Phase H (Lots 1–5)** | Hub IA multi-fenêtres & contexte attaché `@fichier`/`@fenêtre`, Workflow Studio (`AutomationEngine` + `on_file_saved`), Time Machine CAS SHA-256 (30 révisions + snapshots + diff visuel), Palette `Ctrl+Shift+P`, Modèles `.templates/`, Soft-Lock, Pomodoro/Ambiance & Compagnon v2 (Vision VFS, Mémoire active, Sandbox JS). | ✅ |
| **Phase I (Lots 0–3)** | Standard *Compagnon-First* sur toutes les apps natives (Lot 0.A–D), veille & mise à jour 1-clic Git/Docker + rollback (Lot 1), gestionnaire de packages unifié + catalogues signés `ECDSA P-384/P-521` & `Ed25519` + compatibilité WASM/Pyodide (Lot 2), migrations de schéma v8 avec rollback snapshot, mode maintenance HTTP 503, santé prod & alertes Ops Email/Webhook HMAC (Lot 3). | ✅ |
| **Phase J (Lots 1–4)** | E2EE Zero-Knowledge Post-Quantique Niveau 5 (`ML-KEM-1024` + `P-384/P-521` + `VaultRootKey` v2), manifestes chiffrés opaques `e2ee_<uuid>.ate2` + padding + cache/recherche IndexedDB, politique IA E2EE 3 niveaux + attestation GPU TEE (`TeeAttestationService`), Passkeys FIDO2 appliqués au login, CSP stricte à nonce (zéro `on*=` inline), isolation SOP `external_apps_origin`, Keyring KMS, Audit chaîné SHA-384 + SIEM asynchrone, Conformité/SBOM CycloneDX+SPDX, CI SAST/Cosign/SLSA épinglée par SHA & remédiation complète `AUD-J-01..23`. | ✅ |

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

### 🛡️ Phase J — Cybersécurité Haute Exigence, E2EE Post-Quantique & Trajectoire Certification
*Objectif : porter la confidentialité des données, des métadonnées et des actions utilisateur au niveau de l'état de l'art post-quantique (*Zero-Knowledge* résistant à la menace « Harvest Now, Decrypt Later »), tout en préparant Atelier à être auditable et certifiable par les autorités les plus exigeantes (ANSSI / BSI / NIST).*

> **Atout structurel d'Atelier** : chaîne d'approvisionnement quasi-nulle (zéro `node_modules`, zéro `vendor/` Composer → SBOM trivial pour un auditeur CESTI) et exécution des applications bureautiques/créatives *Craft* en **WASM 100 % côté client** (permettant d'éditer un document déchiffré en mémoire navigateur puis rechiffré avant envoi, sans qu'aucun serveur ne voie jamais le contenu en clair).

#### Architecture Cryptographique Cible (Profil CNSA 2.0 / NIST Catégorie 5 — ECC ≥ 384 bits strict minimum + Post-Quantique + Crypto-Agilité)

> **Principe de précaution (retrait des courbes ≤ 256 bits)** : au vu des signaux récents sur la fragilisation accélérée des courbes elliptiques ≤ 256 bits (attaques assistées par IA / progrès sur le logarithme discret et menace *Harvest Now, Decrypt Later*), Atelier **exclut les courbes 256 bits (`P-256`, `X25519`, `Ed25519`) pour toute nouvelle brique de haute sécurité**. Toute hybridation impose **ECC ≥ 384 bits (`P-384` / `X448` / `P-521`) au strict minimum**, systématiquement couplée à des primitives **Post-Quantiques Niveau 5 (réseaux euclidiens & hash-based, sans aucune dépendance aux courbes elliptiques)**, avec **crypto-agilité native** (versioning d'algorithme dans chaque enveloppe chiffrée et chaque signature pour migrer en un clic si un seuil de 384 bits devenait insuffisant).

| Usage | Primitives cibles (Profil CNSA 2.0 / Niveau 5) | Standard / Référence |
|---|---|---|
| **Chiffrement fichiers, blocs & manifestes** | `AES-256-GCM` ou `XChaCha20-Poly1305` (chunks 1–4 Mo, zéro courbe elliptique, 128 bits PQ face à Grover) | NIST SP 800-38D / CNSA 2.0 |
| **Hachage, KDF & dérivation maître** | `SHA-384` / `SHA-512` (ou `SHA3-512`), `HKDF-SHA-384/512`, `Argon2id` (memory-hard) + clé de récupération 256/512 bits hors-ligne | RFC 9106 / FIPS 180-4 / CNSA 2.0 |
| **Partage & encapsulation de clés (KEM)** | **Hybride `P-384` / `X448` (ou `P-521`) + `ML-KEM-1024`** *(avec option **PQC pur `ML-KEM-1024`** sans ECC)* via brique WASM vérifiée (`libcrux`) | FIPS 203 (Niveau 5) / CNSA 2.0 |
| **Signatures (identité, catalogues, audit)** | **Hybride `ECDSA P-384` / `Ed448` (ou `P-521`) + `ML-DSA-87`** ; **`SLH-DSA-256`** *(100 % basé sur le hachage, zéro hypothèse algébrique/ECC)* pour clés racines et journaux long terme | FIPS 204 / FIPS 205 (Niveau 5) / CNSA 2.0 |
| **Transport réseau (Reverse Proxy)** | **TLS 1.3 hybride `SecP384r1MLKEM1024`** (ou `MLKEM1024` + `P-384`/`P-521`, désactivation des courbes ≤ 256 bits en profil durci) sur Nginx / Traefik / OpenSSL 3.5+ | IETF / CNSA 2.0 |

- [x] **Lot 1 & Lot 1.5 — Politique Binaire d'Instance, E2EE Post-Quantique Niveau 5 & Raccordement Complet Apps Natives** *(livré & testé — `CryptoPolicyService`, `CryptoActions`, `MlKem1024.js`, `E2eeCryptoService.js`, cloisonnement physique des miniatures `media/` vs `users/`, garde-fous WebDAV/`thumb.php`/`FileIndexManager`/`FileActions`, bridge WASM Craft `WebAppVfsBridge`, raccordement complet Explorer + `image-viewer` + `doc-viewer` + `audio-player` + `video-player` + QuickLook, pastille Taskbar + Gestionnaire de Coffre avec migration vérifiée & déchiffrement réversible/rollback, et IHM SuperAdmin `apps/settings/crypto-policy-panel.js` FR/EN/JA)* :
  - **Séparation claire des périmètres (modèle simple et sans ambiguïté pour l'utilisateur)** :
    - **Galerie / Médias communs & publics (`storage/media/`)** : restent **toujours en clair** côté serveur (vignettes GD/FFmpeg, streaming HTTP Range, liens publics `/s/<token>`, galeries de livraison client).
    - **Tous les espaces utilisateurs (`storage/users/<user>/`)** : pilotés par un **choix binaire global au niveau de l'instance** décidé par le SuperAdmin :
      1. **Mode Standard (WebDAV OS natif)** : espaces utilisateurs en clair côté serveur avec passerelle WebDAV `/dav/`, miniatures FFmpeg/GD, recherche SQLite serveur et Workflow Studio serveur complets.
      2. **Mode Confidentialité Maximale (Espaces Utilisateurs Intégralement Chiffrés E2EE + PQC)** : **100 %** des espaces utilisateurs (fichiers, sous-dossiers, métadonnées, partages inter-utilisateurs) sont chiffrés de bout en bout côté client (*Zero-Knowledge*). La passerelle **WebDAV `/dav/` est automatiquement désactivée** sur les espaces utilisateurs (zéro exposition de blobs opaques et garantie Zero-Knowledge sans exception), tandis que l'édition dans le navigateur via les apps WASM *Craft* reste totalement fluide.
  - **Hiérarchie de clés 100 % côté client (Web Worker dédié, crypto-agile)** :
    - Enveloppes chiffrées auto-décrites (`suite_id`, ex. `p384-mlkem1024-aes256gcm-sha384` ou `mlkem1024-pure-aes256gcm-sha512`) permettant le **re-wrapping / rotation de suite** sans casser les espaces existants si une courbe (même 384 bits) devait être dépréciée.
    - Mot de passe → `Argon2id` → Clé Maître (jamais transmise au serveur) → déchiffrement de la biclé hybride utilisateur (**`P-384`/`X448` + `ML-KEM-1024`**, ou `P-521 + ML-KEM-1024`, clé publique stockée dans `users.public_key`).
    - Clé symétrique par espace/dossier partagé (`FolderKey`, 256 bits) encapsulée individuellement pour chaque destinataire autorisé.
    - Clé aléatoire unique par fichier (`DEK`, `HKDF-SHA-384/512`) + chiffrement en streaming par **chunks de 1–4 Mo** (compatible `ChunkedUploadManager` sans saturer la RAM).
    - Mécanisme de **récupération hors-ligne obligatoire** (phrase/clé ≥ 256 bits imprimable à la première ouverture en mode E2EE) et **rotation de clés** lors de la révocation d'un membre sur un dossier partagé.
  - **Transition sur instance existante** : sauvegarde pré-vol obligatoire (`InstanceBackupService`) avant bascule vers le mode E2EE, **purge sécurisée immédiate des caches dérivés en clair** (miniatures, entrées d'index SQLite et caches métadonnées liés aux `storage/users/`), puis migration chiffrée progressive **côté client** de l'espace de chaque utilisateur lors de sa prochaine connexion (après confirmation de sa clé de secours).
  - **Intégration native avec la suite WASM (*Craft*)** : déchiffrement en mémoire dans `WebAppVfsBridge` → édition locale dans WordCraft / GridCraft / DeckCraft / CADCraft / PhotoCraft → rechiffrement transparent avant sauvegarde VFS (zéro octet en clair côté serveur).
  - **Atténuation du risque « serveur JS malveillant » (TOFU Web E2EE)** : SRI strict (`SHA-384` / `SHA-512`) sur tous les scripts noyau, builds reproductibles signés, et à terme extension navigateur de vérification d'empreinte (*Code Verify*) ou **client léger encapsulé signé** (Tauri / PWA vérifiée) contrôlant le hash du frontend avant de déverrouiller les clés.
  - **IHM Admin — Politique Crypto & Choix Binaire WebDAV vs Espaces Utilisateurs Chiffrés (`apps/settings/crypto-policy-panel.js`, SuperAdmin, FR/EN/JA)** :
    - **Sélecteur binaire explicite** (2 cartes radio avec encart pédagogique intégré expliquant clairement le compromis : *WebDAV natif + traitements serveur* **vs** *chiffrement E2EE intégral de tous les espaces utilisateurs + désactivation automatique de WebDAV sur les homes + maintien en clair de la galerie commune/publique*).
    - Sélecteur de **suite cryptographique active** (`P-384 + ML-KEM-1024`, `P-521 + ML-KEM-1024`, ou `PQC Pur ML-KEM-1024 + ML-DSA-87 / SLH-DSA-256`) avec verrou explicite bloquant toute courbe ≤ 256 bits (`P-256`, `X25519`, `Ed25519`).
    - Réglage des paramètres `Argon2id` (mémoire, itérations, parallélisme), taille des chunks E2EE (1–4 Mo), suivi de progression de la migration chiffrée des comptes existants, et bouton d'orchestration de **re-wrapping / migration de suite**.
- [x] **Lot 2 — Confidentialité des Métadonnées, des Actions & de l'IA Souveraine** *(livré & testé : padding `block_64k`/`pow2` avec estimateur de surcoût stockage en direct, manifeste chiffré AES-256-GCM de métadonnées & noms UUID opaques `e2ee_<uuid>.ate2` dans `CryptoPolicyService` + `E2eeCryptoService` + Explorateur, cache de miniatures chiffré AES-256-GCM en IndexedDB persistant au F5, recherche chiffrée client-side branchée dans l'Explorateur et la Palette `Ctrl+Shift+P`, politique Compagnon IA E2EE configurable à 3 niveaux `sovereign_only` / `cloud_no_e2ee_context` / `allow_cloud_with_warning` avec bandeaux visuels + garde-fou serveur/client + audit + allowlist domaines souverains, vérification cryptographique d'attestation distante GPU TEE `TeeAttestationService` NVIDIA H100/B200 NRAS / AMD SEV-SNP / Intel TDX ≥ 384 bits anti-rejeu/anti-SSRF + panneau visuel SuperAdmin, et pseudonymisation/minimisation des journaux `AuditLogger` — WebGPU navigateur conservé comme option secondaire)* :
  - **Chiffrement des métadonnées** dans les espaces E2EE : noms de fichiers, arborescence, tags, commentaires, tâches et événements stockés dans un **manifeste chiffré côté client** ; le serveur ne stocke que des blobs UUID opaques avec **padding de taille** (paliers de puissance de 2 / blocs fixes pour limiter la corrélation de trafic).
  - **Cloisonnement strict des miniatures & génération/recherche 100 % client-side** :
    - **Séparation physique obligatoire des miniatures** entre la galerie commune (`storage/.thumbnails/media/`) et les espaces utilisateurs (jamais de mélange dans un cache commun ; en mode E2EE, **aucune miniature en clair** n'est générée ni stockée par `thumb.php`/GD/FFmpeg côté serveur, et les miniatures résiduelles sont purgées à la bascule).
    - Miniatures des espaces E2EE générées dans le navigateur (Canvas) et mises en **cache local chiffré AES-256-GCM en IndexedDB** (persistant au `F5`, LRU borné) ; **index inversé chiffré** synchronisé en IndexedDB local et branché dans l'Explorateur + Palette de commandes (`Ctrl+Shift+P`) pour recherche instantanée sans exposer les requêtes au serveur.
  - **Confidentialité Compagnon IA (Politique E2EE configurable à 3 niveaux)** :
    - 3 modes configurables par le SuperAdmin dans *Crypto & E2EE* : **`sovereign_only`** (défaut E2EE : blocage strict 403 des LLM cloud tiers, uniquement Ollama / LAN / domaines TEE), **`cloud_no_e2ee_context`** (hybride : autorise Gemini/Claude/OpenAI pour l'OS et les apps Craft tout en bloquant la lecture/pièce jointe des fichiers E2EE `users/...`), et **`allow_cloud_with_warning`** (libre à risque assumé, confirmation SuperAdmin + bandeau d'alerte permanent dans Compagnon + trace `AuditLogger`).
    - Support des modes **IA 100 % Souveraine** : LLM local auto-hébergé sur LAN (Ollama / vLLM), allowlist de domaines souverains / **Confidential Computing GPU** (NVIDIA H100/B200 TEE + AMD SEV-SNP / Intel TDX avec attestation distante), et option secondaire WebGPU navigateur.
  - **Minimisation & pseudonymisation des logs** : zéro donnée métier, chemin en clair ou contenu dans les logs applicatifs/HTTP ; identifiants pseudonymisés.
  - **IHM Admin — Confidentialité, Métadonnées & Garde-fous IA Souveraine (Control Panel)** :
    - Politique de **padding de taille** des blobs chiffrés (désactivé / blocs 64 Ko / paliers puissance de 2) avec estimation en direct du surcoût stockage.
    - Sélecteur 3 niveaux de **politique Compagnon IA en E2EE** (`sovereign_only` / `cloud_no_e2ee_context` / `allow_cloud_with_warning` avec confirmation de risque), liste blanche des moteurs IA souverains autorisés (Ollama LAN, vLLM, enclaves GPU TEE) et vérification visuelle d'attestation distante.
    - Contrôles de **minimisation/pseudonymisation des journaux** (masquage des chemins, noms de fichiers et IP, durée de rétention RGPD configurable).
- [x] **Lot 3 — Durcissement Noyau « Certification-Ready » (TOE Isolée & Zéro Crypto Artisanale)** *(livré & testé : `CredentialVault` v3 libsodium/AES-256-GCM fail-closed, `KmsConnector` local/HashiCorp Vault/PKCS#11/Cloud KMS anti-SSRF + rotation atomique clé maître, `WebAuthnService` + `WebAuthnClient.js` FIDO2 P-384/P-521 anti-clonage, `HardeningService` CSP strict à nonce par requête Report-Only/Enforce + collecteur violations + isolation d'origine `external_apps_origin` dans `WebAppHost.js`, `AuditLogger` v2 chaîné `SHA-384` + HMAC-SHA-384 + export SIEM CEF/JSON/OTel WORM anti-SSRF, et IHM SuperAdmin `apps/settings/hardening-panel.js` FR/EN/JA)* :
  - **Découpage d'une *Target of Evaluation (TOE)* minimale et hermétique** : isoler le périmètre certifiable (*Noyau Auth/RBAC + Gestion des clés + Coffre E2EE*) du reste des applications et jeux ; servir les apps externes (`apps/external/`) sur une **origine/sous-domaine dédié** (isolation SOP totale protégeant cookies, DOM et IndexedDB du coffre).
  - **CSP stricte sans `unsafe-inline`** : migration progressive vers une Content-Security-Policy à **`nonce` cryptographique par requête** (suppression des `style="..."`, `onclick="..."` et scripts inline non-noncés) + activation de **`Trusted Types`** sur le DOM critique.
  - **Zéro cryptographie « maison »** : suppression de tout fallback artisanal (ex. mode *fail-closed* exigeant `ext-openssl` ou `ext-sodium` dans `CredentialVault`) et recours exclusif à des bibliothèques auditées / vérifiées formellement (`OpenSSL 3.5+` / `libsodium` côté serveur, `WebCrypto` + `libcrux` WASM côté client).
  - **Authentification résistante au phishing & gestion HSM/KMS** :
    - Support natif **Passkeys / WebAuthn (FIDO2)** en complément du TOTP 2FA, avec rotation courte et liaison de session durcie.
    - Remplacement du fichier `.vault_master.key` sur disque par un connecteur **KMS / HSM** (PKCS#11, HashiCorp Vault ou enveloppe matérielle cloud souverain) pour les secrets côté serveur.
  - **Journaux d'audit infalsifiables (`AuditLogger` v2) & migration signatures paquets** : chaînage cryptographique (`SHA-384`/`SHA-512` hash-chain + signature hybride `P-384/Ed448 + ML-DSA-87` ou `SLH-DSA-256`), migration de la vérification des catalogues/paquets (`PackageManagerService`) au-delà d'`Ed25519` seul, et export temps réel vers un **SIEM externe immuable (WORM)** via Syslog TLS / CEF / OpenTelemetry.
  - **IHM Admin — Durcissement Noyau, HSM/KMS, FIDO2 & SIEM (Control Panel)** :
    - Panneau **Passkeys / WebAuthn FIDO2** : politique par rôle (optionnel / obligatoire), exigence d'attestation matérielle et gestion/révocation des clés enregistrées.
    - Panneau **Isolation & CSP** : bascule `Report-Only` → `Enforce` (avec journal des violations CSP détectées) et configuration de l'origine/sous-domaine dédié aux apps externes (`apps/external/`).
    - Panneau **KMS / HSM & Modules Crypto** : sélection du fournisseur de clé maître (PKCS#11 / HashiCorp Vault / KMS cloud), bouton **« Tester la connexion & rotation »**, et indicateurs temps réel des versions `OpenSSL` / `libsodium` / mode *fail-closed*.
    - Panneau **Audit Chaîné & SIEM** : configuration du collecteur WORM (Syslog TLS / CEF / OpenTelemetry + test d'envoi) et bouton **« Vérifier l'intégrité cryptographique de la chaîne d'audit »** avec rapport visuel.
- [x] **Lot 4 — Gouvernance SDLC, Conformité & Trajectoire de Certifications** *(socle technique livré & testé : `SECURITY.md`, Modèle de Menace formel `docs/threat-model.md`, générateur SBOM `bin/generate_sbom.php` CycloneDX 1.5 + SPDX 2.3, CI SAST `.github/workflows/security-sdlc.yml` PHPStan/Semgrep/CodeQL/SBOM, signature Cosign + provenance SLSA dans `.github/workflows/docker-publish.yml`, moteur `ComplianceService` scellé `SHA-384 + HMAC-SHA-384` et IHM SuperAdmin `apps/settings/compliance-panel.js` FR/EN/JA ; audits externes PASSI/ISO 27001/CSPN/SecNumCloud à planifier côté opérateur)* :
  - **Chaîne de livraison vérifiable (SDLC / Supply Chain)** :
    - `SECURITY.md` (politique de divulgation coordonnée), **Modèle de Menace & Architecture Sécurité** formels (`docs/threat-model.md`), matrice cryptographique documentée.
    - CI sécurisée : **SAST continu** (PHPStan niveau max, Semgrep, CodeQL), génération automatique de **SBOM CycloneDX / SPDX**, builds Docker reproductibles et signés (**Cosign / SLSA / `P-384/Ed448 + ML-DSA-87` ou `SLH-DSA-256`**).
  - **IHM Admin — Tableau de Bord « Conformité & Dossier d'Audit » (Control Panel SuperAdmin)** :
    - Checklist automatisée en temps réel (score de préparation : TLS hybride PQ actif, zéro courbe ≤ 256 bits, CSP stricte en mode `Enforce`, KMS/HSM actif, 2FA/FIDO2 imposé aux admins, intégrité de la chaîne d'audit, vérification des signatures SBOM/releases).
    - Export en 1 clic d'un **dossier de preuves techniques** (JSON / Markdown / archive signée) prêt à remettre aux auditeurs **PASSI / ISO 27001 / CSPN**.
  - **Trajectoire progressive vers les référentiels les plus exigeants** :
    1. **Palier 1 — Hygiène & Entreprise** : Audit indépendant **PASSI** (qualifié ANSSI : pentest boîte grise + revue de code + architecture), **ISO/IEC 27001** (SMSI de l'opérateur), **HDS** (santé France) et **SOC 2 Type II**.
    2. **Palier 2 — Certification Produit Logiciel** :
       - **CSPN (Certification de Sécurité de Premier Niveau — ANSSI)** sur la *TOE* (*Noyau + Coffre E2EE*, ~35–60 jours en CESTI) — meilleur levier stratégique pour valider le produit.
       - **Critères Communs / EUCC (ISO/IEC 15408 — EAL2 à EAL4+)** : cible de sécurité (*Security Target*), traçabilité formelle exigences ↔ architecture ↔ code ↔ tests, évaluation CESTI.
       - **FIPS 140-3 (NIST / CMVP)** : utilisation exclusive de modules cryptographiques déjà validés FIPS (OpenSSL FIPS provider) pour le marché nord-américain / gouvernemental.
    3. **Palier 3 — Souveraineté & Cloud de Confiance Étatique** :
       - **SecNumCloud 3.2 (ANSSI)** / **BSI C5** / **EUCS** : exploitation d'*Atelier Cloud* par une entité européenne (immunité extraterritoriale / anti-CLOUD Act) sur infrastructure qualifiée, SOC 24/7, HSM dédiés et audits PASSI récurrents.
       - **Qualification ANSSI (Élémentaire / Standard / Renforcée)** + **Visa de Sécurité** pour le traitement de données **Diffusion Restreinte (DR)** et opérateurs OIV/OSE.

---

### 🟥 Phase F — Infrastructure SaaS Hébergée (« Atelier Cloud »)
*Objectif : proposer un service hébergé clé en main, rentable dès les premiers clients et sécurisé par isolation stricte (voir [`BUSINESS.md`](BUSINESS.md) pour la tarification et le Go-To-Market).*

- [ ] **Architecture « Silo par Client »** :
  - Chaque client/studio dispose de **son propre micro-conteneur isolé + sa base SQLite dédiée + son préfixe/bucket S3/R2 dédié** (Docker / Coolify / Nomad + Traefik TLS automatique) pour une isolation maximale et une migration/résiliation triviale.
- [ ] **Portail Client & Facturation (Control Plane)** :
  - Inscription, choix de formule, paiement récurrent (Stripe / Paddle), provisionnement automatique en < 30 secondes, gestion du domaine personnalisé et suivi de consommation de stockage.
- [ ] **Souveraineté & Coffre-fort E2EE** :
  - Hébergement 100 % européen (Hetzner / Scaleway / OVH / Outscale SecNumCloud + Object Storage EU), TLS 1.3 hybride PQ et intégration directe du **Coffre E2EE Zero-Knowledge Post-Quantique** défini en **Phase J**.

---

## 4. Ordre de Priorité Recommandé *(Chantiers Restants)*

1. **Phase D (fin)** : Galeries de Livraison Client (proofing, filigrane, sélection, ZIP HD) + Marque Blanche *(effort `M` — différenciateur commercial immédiat ; Phases H, I & J socle technique déjà livrées)*.
2. **Backlog Produit Haute Priorité (`TODO.md`)** : nouvelles apps natives *Compagnon-First* (`FEAT-13` Sondages `/f/<token>`, `FEAT-15` Kanban/Tâches, `FEAT-16` Notes/Wiki, `FEAT-22` Timeline Photos, `FEAT-19` Visio WebRTC P2P).
3. **Phase F** : Démo live publique + Control Plane SaaS (« Atelier Cloud ») en silos isolés *(effort `L` — monétisation récurrente)*.
4. **Certifications & Audits Externes (Opérateur)** : audit indépendant **PASSI** (boîte grise), puis trajectoire **ISO 27001 / CSPN / SecNumCloud** appuyée sur le dossier de preuves scellé `ComplianceService` *(socle logiciel Phase J 100 % prêt)*.
5. **Phase B (extensions)** : Connecteurs cloud additionnels (OneDrive/Dropbox/iCloud/Google Picker/Takeout) selon la demande terrain.
