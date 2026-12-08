# Atelier by GallusTech 🚀

> 🇫🇷 **Français** | [🇬🇧 English](README.en.md)

**Atelier by GallusTech** est un **environnement WebOS souverain, gestionnaire de fichiers moderne, cloud multimédia, suite collaborative, studio créatif WASM, portail de livraison client Marque Blanche et bureau assisté par IA**, conçu en **PHP 7.4+ / PHP 8.x et JavaScript Vanilla pur** (zéro framework lourd, zéro dépendance Composer/npm obligatoire, zéro serveur de base de données externe requis).

Le principe fondamental reste intact : **déposez vos médias ou documents dans n'importe quel dossier sur le serveur ou dans un volume cloud monté, et ils deviennent immédiatement explorables, organisables, partageables et chiffrables.**

---

![Aperçu Atelier by GallusTech](screenshot.webp)

## 📚 Portail de Documentation (FR / EN)

| Guide | 🇫🇷 Français | 🇬🇧 English | Public |
|---|---|---|---|
| **Présentation & Démarrage** | [`README.md`](README.md) | [`README.en.md`](README.en.md) | Tous |
| **Index Technique** | [`DOCUMENTATION.md`](DOCUMENTATION.md) | [`DOCUMENTATION.md`](DOCUMENTATION.md) | Tous |
| **Guide Utilisateur** | [`docs/user-guide.md`](docs/user-guide.md) | [`docs/user-guide.en.md`](docs/user-guide.en.md) | Utilisateurs, photographes, équipes |
| **Guide Administrateur** | [`docs/admin-guide.md`](docs/admin-guide.md) | [`docs/admin-guide.en.md`](docs/admin-guide.en.md) | Exploitants, DevOps, SuperAdmins |
| **Guide Développeur** | [`docs/developer-guide.md`](docs/developer-guide.md) *(+ [`architecture.md`](docs/architecture.md), [`apps-guide.md`](docs/apps-guide.md))* | [`docs/developer-guide.en.md`](docs/developer-guide.en.md) | Développeurs noyau & plugins |
| **Cybersécurité & Conformité** | [`docs/security.md`](docs/security.md) | [`docs/security.en.md`](docs/security.en.md) *(+ [`SECURITY.md`](SECURITY.md), [`docs/threat-model.md`](docs/threat-model.md))* | RSSI, auditeurs PASSI/CSPN/SecNumCloud |

---

## 🌟 Fonctionnalités Principales

### 🖥️ 1. Environnement de Bureau WebOS Moderne
- **Gestionnaire de Fenêtres Multi-Tâches (`WindowManager`)** : Snapping magnétique bord/quart d'écran, **Bureaux virtuels multiples**, vue **Exposé**, garde-fou anti-perte de modifications et **9 habillages de fenêtres** (`wm-styles/` : macOS, Aqua, Mac OS Classic, Windows 11, Windows 9x, Windows 3.11, AmigaOS, BeOS/Haiku, Window Maker).
- **Bureau Interactif** : Grille magnétique, sélection au lasso, raccourcis isolés par utilisateur, **Widgets de bureau**, **Launchpad**, **Centre de notifications**, fonds d'écran dynamiques et Dock modernisé.
- **Productivité Transverse** : **Palette de commandes (`Ctrl+Shift+P`)**, **Mode Focus / Pomodoro** avec synthèse Web Audio, **modèles de documents (`.templates/`)**, détection de présence collaborative (**Soft-Lock**) et **Visite guidée 5 étapes** au premier lancement.
- **Marque Blanche (White-Label complète)** : Personnalisation par instance du nom, sous-titre (masquage optionnel *« by GallusTech »*), logo/favicon (SVG sanitisé, PNG, WebP, ICO), palette primaire/secondaire, thème par défaut, domaine, écran de connexion et mentions légales.
- **Thèmes, Typographie Native & i18n** : 4 thèmes (`polaroid-classic`, `dark-glass`, `light-minimal`, `cyberpunk`), polices système natives (zéro CDN externe), traduction réactive temps réel **Français (FR)**, **Anglais (EN)** et **Japonais (JA)**, installable en **PWA** (`manifest.webmanifest` + `sw.js`).

---

### 🗂️ 2. Explorateur de Fichiers (Phase G) & Time Machine CAS SHA-256
- **3 profils d'affichage + héritage par dossier** : **Pro** *(tableau triable dossiers en premier)*, **Vignettes** *(Grille/Mosaïque)* et **Multimédia** *(Polaroid/Cinéma + Autorun)*.
- **Ouverture Simple ou Double Clic & Ergonomie Bureau** : Mode **Simple ou Double Clic** configurable en direct (*Paramètres → Explorateur*), onglets multiples (`Ctrl+T`/`Ctrl+W`), Double Volet Commander (`F3`), fil d'Ariane + barre d'adresse (`Ctrl+L`), renommage direct (`F2`), **Quick Look (`Espace`)**, recherche multi-critères SQLite (et **recherche chiffrée locale IndexedDB** en mode E2EE), transferts fragmentés résumables (`uploadChunked`) et glisser-déposer récursif de dossiers.
- **Time Machine Dédupliqué (`CAS SHA-256`)** : Historique automatique jusqu'à **30 révisions**, jalons nommés, **comparaison visuelle ligne-à-ligne (diff JS pur)**, slider **Avant/Après** pour les images et restauration non-destructive en 1 clic, complétés par une **Corbeille 30 jours** isolée par utilisateur.

---

### 📂 3. Suite d'Applications Natives (`apps/`) & Studio WASM

| Application | Icône | Capacités Clés |
|---|:---:|---|
| **Explorateur de Fichiers** | 🗂️ | Onglets, Double Volet `F3`, Quick Look `Espace`, Inspecteur 3 onglets (EXIF/Tags/Time Machine), Corbeille 30j, recherche SQLite & E2EE chiffrée. |
| **Calendrier & Réservations** | 📅 | 4 vues (Mois/Semaine/Jour/Agenda), récurrence RFC 5545 (`BYDAY`/`EXDATE`), import/export `.ics`, invitations RSVP, pages de prise de RDV publiques (`/book/<token>`), flux iCal (`/cal/<token>.ics`) et pilotage par l'Agent IA. |
| **Visionneuse d'Images** | 🖼️ | Deep Zoom jusqu'à 10x, panoramique, rotation, filtres colorimétriques, EXIF et déchiffrement transparent `ATE2`. |
| **Lecteur Vidéo & Audio** | 🎬🎵 | Sous-titres `.vtt`/`.srt`, vitesse 0.25x–2x, PiP, mur vidéo, analyseur de spectre Canvas, tags ID3 & playlists. |
| **Lecteur & Éditeur Documents** | 📄 | **PDF**, **Markdown** (éditeur scindé `marked`), **LaTeX** et **Code Source** (`Prism`), 100 % auto-hébergé. |
| **Gestionnaire d'Archives** | 📦 | Exploration, extraction et création à la volée (ZIP, TAR, GZ, 7Z, RAR). |
| **Cartes & Géolocalisation** | 🗺️ | **Leaflet** auto-hébergé (SRI LF+CRLF), clusters GPS, tracé chronologique et déduction EXIF. |
| **Tribune Libre** | 💬 | Messagerie communautaire temps réel (Bouchot), horloges, Totoz, OAuth2 isolé, médias temporaires & publications programmées. |
| **Calculatrice & Traceur 2D** | 📐 | Parseur AST sans `eval`, scientifique (`DEG`/`RAD`/`GRAD`), Programmeur 8–64 bits, traceur multi-courbes Canvas 2D. |
| **Autorun Studio & Moniteur** | 🎞️📊 | Présentations multimédia synchronisées, télémétrie serveur, file de jobs asynchrones et diagnostics. |
| **Panneau de Configuration** | ⚙️ | RBAC 3 niveaux, Utilisateurs/2FA/Passkeys/OIDC, **Marque Blanche**, Stockage & Cloud (10 connecteurs), **Workflow Studio**, **Gestionnaire de Packages**, **Santé Prod & Maintenance**, **Politique Crypto PQC**, **Durcissement Noyau** et **Conformité & Audit**. |
| **Hôte d'Apps Web / WASM** | 🔗 | Déploiement admin sécurisé (`ExternalAppManager`), **Pont VFS Bidirectionnel** (`WebAppVfsBridge`), pont Agent IA (`craft-web-api`) et isolation SOP optionnelle (`external_apps_origin`). |
| **Suite de Jeux Rétro** | 🎮 | **Dames** (10×10 international + 8×8 + IA Minimax), **8 Dames**, **Foot Pong**, **Tours de Hanoï**, **Pipe Connect** — tous compatibles Compagnon IA. |

---

### 🤖 4. Agent IA Universel (« Compagnon v2 ») & Workflow Studio
- **Hub IA Multi-Fenêtres (`Ctrl+K` / `Alt+Espace`)** : Contexte attaché par glisser-déposer ou `@mentions`, ciblage multi-fenêtres (apps natives et WASM Craft), manifeste dynamique de capacités et 3 niveaux d'autonomie (`Lecture seule`, `Assisté HITL`, `Autonome`).
- **Passerelle Multi-LLM & FinOps BYOK** : Compatible **OpenAI / OpenRouter / Mistral / vLLM / LM Studio**, **Anthropic**, **Google Gemini** et **Ollama** (local/LAN). Suivi temps réel des **quotas & coûts** (jauges circulaires SVG, fenêtres 5h/24h/7j, plafonds de dépense, mise en cache de préfixe, compaction auxiliaire et coupe-circuits).
- **Garde-fous IA Souveraine (E2EE)** : En mode E2EE, blocage strict des LLM cloud tiers (`403 e2ee_cloud_ai_blocked`) avec 3 politiques configurables et **attestation distante cryptographique GPU TEE** (NVIDIA NRAS, AMD SEV-SNP, Intel TDX, RFC 9334 EAT).
- **Workflow Studio (Automatisations)** : Règles déclenchées sur événements VFS (`on_upload`, `on_tag_added`, `cron`), actions locales/webhooks signés HMAC-SHA256 anti-SSRF et résumés IA Markdown avec garde-fous anti-boucle.

---

### 🌐 5. Partages, Galeries de Livraison Client & Stockage Hybride (10 Connecteurs)
- **Mode « Galerie de Livraison Client » (`/s/<token>`)** :
  - Portail autonome Marque Blanche sans chrome WebOS, **3 mises en page commutables** (**Mosaïque / Polaroid / Cinéma**), mot de passe, expiration et quota.
  - **Filigrane GD dynamique** mis en cache (`diagonal`, `tiled`, `center`, `bottom_right`, opacité 10–90 %) et **verrouillage HD strict (`HTTP 403`)** jusqu'à validation/paiement.
  - **Proofing client complet** : favoris, notes 1–5 étoiles, commentaires horodatés, soumission avec verrouillage, export liste **Lightroom / Capture One** en 1 clic et téléchargement **ZIP HD sélectif**.
- **Partage Public Zero-Knowledge E2EE (`/s/<token>#k=...`)** :
  - Pour tout dossier ou fichier chiffré E2EE, le navigateur du propriétaire scelle uniquement les clés `DEK` des fichiers partagés dans un trousseau chiffré sous une clé dédiée placée dans le **fragment `#k=...`** (jamais transmis au serveur, zéro exposition de `homeFolderKey`).
  - Déchiffrement 100 % côté client (WebCrypto) pour **photos, vidéos, audio, PDF, texte/Markdown et documents**, avec **ZIP généré côté client**.
- **10 Connecteurs Cloud & Stockage Natifs (Zéro Dépendance Composer)** :
  - **S3 / Cloudflare R2 / MinIO / Scaleway / Backblaze B2** & **Google Cloud Storage (HMAC)** (AWS SigV4 natif)
  - **Azure Blob Storage** (SharedKey HMAC-SHA256 & SAS)
  - **Dropbox** (OAuth2 PKCE), **OneDrive / SharePoint** (Microsoft Graph PKCE), **Google Drive** (OAuth2 `drive.file` + **Google Photos Picker**)
  - **WebDAV** (Nextcloud, Synology, kDrive), **FTP / FTPS (TLS explicite)**, **SFTP (SSH2 avec pinning d'empreinte hôte)**, **Git distant** (GitHub/GitLab/Gitea/Forgejo HTTPS API) et **Dossier serveur local** (admin)
  - **Importateur d'archives de portabilité** : **Google Takeout**, **Meta / Facebook / Instagram** et **Apple iCloud** (préservation EXIF, timestamps et structure).
- **Passerelle WebDAV native (`/dav/`)** : Montage natif Windows/macOS/Linux via *App Passwords* dédiés (automatiquement bloquée sur `/dav/home` en mode E2EE).

---

### 🛡️ 6. Cybersécurité Souveraine & Cryptographie Post-Quantique (CNSA 2.0 / Niveau 5)
- **E2EE Zero-Knowledge Post-Quantique** : Suites NIST Niveau 5 uniquement (`ECDH P-384/P-521 + FIPS 203 ML-KEM-1024` hybride ou `ML-KEM-1024` pur, `AES-256-GCM`, `HKDF-SHA-384/512`, `Argon2id`) avec rejet explicite des courbes ≤ 256 bits (`P-256`, `X25519`, `Ed25519`).
- **Confidentialité des Métadonnées** : Enveloppes `ATE2` par blocs avec **padding anti-analyse de taille** (`block_64k`/`pow2`), **noms de fichiers opaques** (`e2ee_<uuid>.ate2`) + manifestes chiffrés `AES-256-GCM`, cache miniatures & index de recherche chiffrés dans IndexedDB.
- **Durcissement Noyau & Conformité** : **Passkeys / WebAuthn FIDO2** (`ES384`/`ES512`), **CSP stricte à `nonce` cryptographique**, coffre secrets serveur **fail-closed** (`libsodium XChaCha20-Poly1305` / `OpenSSL AES-256-GCM` + connecteur **KMS/HSM**), **journal d'audit chaîné `SHA-384` + `HMAC-SHA-384`** avec export **SIEM WORM** (`CEF`/`JSON`/`OpenTelemetry`), génération **SBOM CycloneDX 1.5 & SPDX 2.3** (`bin/generate_sbom.php`) et **Dossier de Conformité** 1-clic (paliers PASSI / ISO 27001 / CSPN / Common Criteria / SecNumCloud 3.2).

---

## ⚡ Installation & Démarrage Rapide

### Option 1 — Docker Compose (Recommandé en production)
Image multi-architecture (`linux/amd64` + `linux/arm64`) publiée sur GHCR incluant **PHP 8.3-FPM, Nginx, Supervisor (worker inclus), GD/WebP, EXIF, Zip, SQLite, cURL, SSH2 et FFmpeg** :

```bash
docker compose pull && docker compose up -d
# ou en build local :
docker compose up -d --build
```
Ouvrez `http://localhost:8080/setup` pour diagnostiquer l'environnement et créer le premier **SuperAdmin** (l'assistant se verrouille définitivement en HTTP `403` dès qu'un administrateur existe).

### Option 2 — Développement Local Immédiat
Prérequis : **PHP 7.4+** ou **PHP 8.x** (`gd`, `exif`, `fileinfo`, `zip`, `pdo_sqlite`, `curl`, `openssl`, `sodium` recommandé ; optionnel : `ssh2`, **FFmpeg**).

```bash
php -S localhost:8080
```
Ouvrez `http://localhost:8080/setup` puis `http://localhost:8080`.

### Option 3 — Serveur Classique (Apache / Nginx / Caddy)
```bash
chown -R www-data:www-data /var/www/html/atelier/storage /var/www/html/atelier/config
chmod -R 775 /var/www/html/atelier/storage /var/www/html/atelier/config
php bin/set_admin_password.php "VotreMotDePasseFort"
```
Consultez le **[Guide Administrateur](docs/admin-guide.md)** pour la configuration Nginx/HTTPS, le worker asynchrone (`bin/worker.php`), les sauvegardes et le durcissement production.

---

## 🧪 Tests Automatisés & CI Sécurité

```bash
# Suite complète : Sécurité PHP (429+ assertions) + Fonctionnel PHP (314 assertions) + Runtime JS (418 assertions)
php tests/run_tests.php

# Génération SBOM CycloneDX 1.5 & SPDX 2.3
php bin/generate_sbom.php
```
Les pipelines CI GitHub Actions (`.github/workflows/security-sdlc.yml` et `docker-publish.yml`) exécutent automatiquement **PHPStan Niveau 6**, **Semgrep (PHP/JS/OWASP Top 10)**, **CodeQL**, **Gitleaks**, **Trivy**, la génération **SBOM** et la signature **Cosign** des images OCI.

---

## 📜 Licence & Crédits

Développé avec soin par **GallusTech**. Voir [`LICENSE`](LICENSE) et [`SECURITY.md`](SECURITY.md).
