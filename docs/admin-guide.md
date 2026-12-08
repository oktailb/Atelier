# ⚙️ Guide d'Administration — Atelier by GallusTech

> 🇫🇷 **Français** | [🇬🇧 English](admin-guide.en.md) | [🏠 README](../README.md) | [📖 Portail Doc](../DOCUMENTATION.md)

Ce guide couvre l'exploitation complète d'une instance **Atelier by GallusTech** : déploiement Docker/Apache/Nginx, multi-utilisateurs & RBAC 3 niveaux, authentification forte (2FA/Passkeys/OIDC), Marque Blanche, 10 connecteurs de stockage, Galeries de Livraison Client, IA FinOps & Workflow Studio, Gestionnaire de Packages, Exploitation Production (Santé/Maintenance/Migrations v14/Backups), et panneaux SuperAdmin (E2EE Post-Quantique, Durcissement & Conformité).

---

## 1. Déploiement, Assistant `/setup` & Architecture Serveur

### 1.1 Docker Compose (Recommandé)
L'image multi-architecture (`linux/amd64` + `linux/arm64`) publiée via [`.github/workflows/docker-publish.yml`](../.github/workflows/docker-publish.yml) sur GHCR inclut **PHP 8.3-FPM, Nginx, Supervisor (worker inclus), GD/WebP, EXIF, Zip, PDO_SQLite, cURL, Sodium, SSH2 et FFmpeg** :
```bash
docker compose pull && docker compose up -d
```
- Ouvrez `https://<votre-domaine>/setup` : l'assistant diagnostique l'environnement PHP et crée le premier compte **SuperAdmin**, puis se **verrouille définitivement (`HTTP 403`)**.
- Configuration Nginx de référence : [`docker/nginx.conf`](../docker/nginx.conf) (parité stricte avec [`.htaccess`](../.htaccess) : blocage `403` de `storage/`, `config/`, `tests/`, `bin/`, `system/kernel/`, `system/boot/`, dotfiles `.*` et `apps/*.php`, plus réécritures `/s/`, `/e/`, `/dav/`, `/book/`, `/cal/`, `branding_asset.php` et `delivery.php`).

### 1.2 Déploiement Classique (Apache / Nginx / Caddy)
```bash
chown -R www-data:www-data /var/www/html/atelier/storage /var/www/html/atelier/config
chmod -R 775 /var/www/html/atelier/storage /var/www/html/atelier/config
php bin/set_admin_password.php "MotDePasseMaitreFort"
```
- Extensions PHP recommandées : `pdo_sqlite`, `gd`, `exif`, `fileinfo`, `zip`, `curl`, `openssl`, `sodium` (`ssh2` pour le connecteur SFTP ; **FFmpeg** pour aperçus vidéo).
- Base de données : `storage/atelier.sqlite` (**SQLite WAL**, schéma **v14** auto-migré) avec repli automatique JSON atomique `storage/atelier_db/` si `PDO_SQLITE` est absent.

---

## 2. Comptes, Rôles, Isolation & RBAC 3 Niveaux

### 2.1 Rôles et modes d'administration
| Rôle / Session | Stockage | Privilèges |
|---|---|---|
| **`superadmin`** | Table `users` | Administration totale + panneaux sensibles (Politique Crypto PQC, Durcissement Noyau, KMS/SIEM, Conformité, Mises à jour système, Maintenance, Migrations). |
| **`admin`** | Table `users` | Gestion quotidienne (utilisateurs, groupes, partages, stockage, Marque Blanche, packages) + home isolé `users/<login>`. |
| **Admin « legacy »** | `.admin_password_hash` | Compte de secours (*break-glass*) avec home `users/admin`. À conserver uniquement avec un mot de passe très fort. |
| **`user`** | Table `users` | Home isolé `users/<login>/` (RW soumis au quota) + droits résolus par cascade RBAC sur la galerie publique et les montages. |
| **`guest`** | Table `users` | Compte invité nommé avec home isolé et droits restreints. |
| **Anonyme** | Aucun | Lecture seule sur la galerie publique `storage/media/` selon la matrice `roles.anonymous`. |

### 2.2 Isolation des bureaux & du stockage
- **Bureaux isolés** : visiteur anonyme → `storage/desktop.json` (lecture seule, `403` en écriture) ; compte en base → `users.preferences_json.desktop.shortcuts` ; admin legacy → `storage/desktop_admin.json`. Le modèle global se publie depuis *Apparence → Bureau par défaut*.
- **Droits par unité de stockage** : la fiche d'édition utilisateur permet de distinguer finement les droits sur la galerie publique, l'espace personnel et les montages externes sans casser l'isolation inter-utilisateurs.
- **Matrice RBAC en cascade (3 niveaux)** évaluée par `PermissionsManager::resolveEffectivePermissions()` :
  1. **Niveau 1 — Rôle** (`storage/permissions.json` : `anonymous` / `guest` / `user`)
  2. **Niveau 2 — Groupes** (`groups.permissions_json` : `inherit` / `allow` / `deny`, **`deny` prioritaire** en cas de conflit multi-groupes)
  3. **Niveau 3 — Utilisateur** (`users.permissions_json` : priorité maximale)
- **8 capacités contrôlées** : `can_upload`, `can_delete`, `can_move`, `can_comment`, `can_create_folder`, `can_download_archive`, `can_download_item`, `can_use_browser_proxy`.

---

## 3. Authentification Forte : Inscriptions, SMTP, 2FA, Passkeys & OIDC

- **Inscriptions (*Inscriptions, 2FA & SSO*)** : modes `disabled` *(défaut)*, `invite_only` (`?invite=<token>`), `approval` (file de validation admin) ou `open` ; liste blanche/noire de domaines e-mail, longueur minimale de mot de passe, quota par défaut et groupes par défaut.
- **E-mail & SMTP** : `outbox_log` *(journal local par défaut sans sortie réseau)*, `php_mail`, ou client **SMTP natif** (STARTTLS / SSL/TLS / AUTH LOGIN/PLAIN + test d'envoi). Configurez ici **l'URL publique de base** (utilisée pour les liens e-mail, `/s/<token>`, `/book/<token>` et callbacks OIDC).
- **2FA TOTP (RFC 6238)** : politiques `disabled`, `optional`, `required_admins`, `required_all`. QR Code SVG généré localement, protection anti-replay, 8 codes de secours hashés et réinitialisation admin 1-clic.
- **Passkeys / WebAuthn FIDO2** : vérification cryptographique native (`WebAuthnService.php`), préférence `ES384`/`ES512` (rejet optionnel de `P-256` via `webauthn_enforce_p384`) et politique `webauthn_policy` (`optional`, `required_admins`, `required_all`) bloquant le repli mot de passe et imposant `UV`.
- **SSO OpenID Connect (OIDC)** : découverte `.well-known/openid-configuration`, PKCE `S256`, vérification `state`. Callback : `https://<domaine>/?oidc_callback=1`.
- **Export RGPD & Suppression autonome de compte (`AccountExportService`)** : chaque utilisateur peut générer une archive ZIP signée (`/e/<token>`, empreinte `SHA-256`, purge immédiate sur confirmation de réception) ou supprimer son propre compte (protégé par mot de passe + 2FA + garde-fou dernier admin actif).

---

## 4. Marque Blanche (White-Label complète)

Depuis **Panneau de configuration → Marque Blanche** (`BrandingService.php`, réservé aux administrateurs) :
- **Identité** : activez la Marque Blanche, définissez le nom de marque, le sous-titre (avec option de masquage de *« by GallusTech »*), le slogan (*tagline*) et le nom de domaine personnalisé.
- **Visuels** : téléversez un **Logo** et une **Favicon** (PNG, WebP, ICO ou SVG — max 2 Mio ; validation magic-bytes + sanitisation SVG in-place via `SecurityManager::sanitizeSvgContent()`, servis avec ETag et CSP SVG sandboxée par `branding_asset.php`).
- **Couleurs & Thème** : palette primaire/secondaire `#RRGGBB` appliquée en direct (`--accent-primary`) et thème par défaut pour les nouveaux visiteurs.
- **Écran de connexion & Mentions légales** : titre/message personnalisé de la fenêtre d'authentification, raison sociale, e-mail de contact, URLs Mentions légales / Confidentialité / CGU et bloc de texte légal répercuté sur la connexion et sur tous les portails `/s/<token>`.

---

## 5. Galeries de Livraison Client & Partages Zero-Knowledge (`#k=`)

- **Liens signés (`/s/<token>`)** : modes `read`, `drop` (boîte de dépôt) et **`gallery` (Galerie de Livraison Client)** avec mot de passe, expiration et quota de téléchargements.
- **Livraison Client (dossiers non chiffrés)** : 3 vues (**Mosaïque / Polaroid / Cinéma**), filigrane GD dynamique mis en cache dans `storage/.thumbnails/delivery/`, verrouillage HD strict (`HTTP 403`), proofing client (favoris, notes, commentaires, validation/verrouillage) et revue photographe (copie Lightroom/Capture One + déverrouillage HD 1-clic).
- **Partages Zero-Knowledge E2EE (`/s/<token>#k=...`)** : lorsqu'un utilisateur partage un dossier de son coffre E2EE, seul un trousseau chiffré (`e2ee_keyring`, limité aux DEK des fichiers partagés) est stocké dans `share_links`. La clé `#k=` n'est jamais reçue ni stockée par le serveur. La révocation du lien coupe immédiatement l'accès au trousseau et aux blobs `asset=raw`.

---

## 6. Stockage Hybride, 10 Connecteurs Cloud & Importateurs

Depuis **Panneau de configuration → Stockage & Cloud** (`ExternalMountManager` + `CredentialVault` AES-256-GCM / XChaCha20-Poly1305) :

| Connecteur | Protocole / Auth | Points Clés |
|---|---|---|
| **S3 / R2 / MinIO / Scaleway / B2** | AWS SigV4 natif | Compatible **Google Cloud Storage (preset HMAC)** |
| **Azure Blob Storage** | SharedKey HMAC-SHA256 / SAS | Zéro SDK externe, anti-SSRF DNS-pinning |
| **Dropbox** | OAuth2 PKCE | Refresh automatique chiffré dans `CredentialVault` |
| **OneDrive / SharePoint** | Microsoft Graph OAuth2 PKCE | Personnel & Professionnel / Bibliothèques SharePoint |
| **Google Drive** | OAuth2 (`drive.file` & legacy) | Couplé au **Google Photos Picker** |
| **WebDAV** | RFC 4918 HTTP/HTTPS | Nextcloud, Synology, kDrive, OwnCloud |
| **FTP / FTPS** | cURL natif (TLS explicite) | Contrôle anti-SSRF + opt-in LAN explicite |
| **SFTP** | `ext-ssh2` | Vérification d'empreinte clé hôte (TOFU / pinning strict) |
| **Git distant** | HTTPS API (GitHub/GitLab/Gitea/Forgejo) | Parcours, lecture et commits directs sans `exec()` |
| **Dossier serveur local** | Chemin hôte (Admin uniquement) | Isolation `PathValidator` |

- **Importateurs d'archives** : **Google Takeout**, **Meta (Facebook/Instagram)** et **Apple iCloud** (ZIP/TGZ) avec préservation EXIF/horodatage et contrôle de quotas.
- **Time Machine CAS SHA-256 & Corbeille** : stockage dédupliqué (`storage/versions/`), rétention jusqu'à **30 révisions**, ramasse-miettes CAS depuis les paramètres, Corbeille 30 jours et réindexation SQLite (`rebuild_file_index`).
- **Passerelle WebDAV (`/dav/`)** : authentification par *App Passwords* ; automatiquement bloquée (`403`) sur `/dav/home` lorsque le mode E2EE est activé.

---

## 7. Compagnon IA, FinOps BYOK & Workflow Studio

- **Passerelle LLM (*IA & Agent*)** : configuration OpenAI / OpenRouter / Mistral / vLLM / LM Studio, Anthropic, Google Gemini et Ollama (local/LAN avec opt-in explicite).
- **FinOps & Quotas** : plafonds de coût/requêtes par fenêtre (`5h`, `24h`, `7j`), télémétrie cache/thinking, compaction auxiliaire et coupe-circuits de sécurité.
- **Workflow Studio** : création de règles automatisées (`on_upload`, `on_tag_added`, `cron`) exécutant des actions locales, des webhooks signés `HMAC-SHA256` (anti-SSRF strict) ou des synthèses IA Markdown isolées par ACL propriétaire et plafonnées (`ai_daily_quota`).

---

## 8. Packages, Applications Externes & Exploitation Production

### 8.1 Gestionnaire de Packages Unifié & Apps Externes
- **Catalogue signé & Canaux** : vérification cryptographique `SHA-256`/`SHA-384` + signatures `ECDSA P-384/P-521`, gestion des apps, thèmes, file de mises à jour et purge opt-in du cache Pyodide.
- **Apps Web / WASM (`ExternalAppManager`)** : déploiement ZIP ou URL avec audit staging anti-Zip-Slip / anti-Zip-Bomb 2 paliers / rejet `.php` et `.user.ini`, détection de releases GitHub avec **approbation manuelle obligatoire**, et isolation d'origine dédiée optionnelle (`external_apps_origin`).

### 8.2 Exploitation Production (SuperAdmin)
Depuis **Panneau de configuration → Système / Santé Prod & Mises à jour** :
- **Santé Prod & Alertes Ops** : diagnostic temps réel (PHP, extensions, disque, SQLite WAL, worker, webhooks d'alerte).
- **Mode Maintenance** : bannière globale avec auto-expiration (TTL configurable jusqu'à 24h) bloquant les écritures tout en laissant les routes SuperAdmin actives.
- **Migrations de schéma (v14)** : inspection de l'historique `schema_migrations` et exécution contrôlée (`run_storage_migrations`).
- **Mises à jour Atelier & Rollback** : changelog différentiel, pré-requis, application 1-clic et restauration instantanée.
- **Worker Asynchrone (`bin/worker.php`) & Backups** :
  ```bash
  # Exécution daemon (lancée par Supervisor sous Docker)
  php bin/worker.php --daemon --sleep=3
  # Ou exécution ponctuelle via cron
  php bin/worker.php --once
  ```
  Les sauvegardes complètes ZIP avec manifeste `SHA-256` (`InstanceBackupService`) sont stockées dans `storage/backups/` (`Deny from all`) et restaurables depuis l'interface SuperAdmin.

---

## 9. Panneaux SuperAdmin : E2EE Post-Quantique, Durcissement & Conformité

*(Voir le détail cryptographique dans [`docs/security.md`](security.md).)*
1. **Politique Crypto E2EE** : bascule binaire `standard_webdav` ↔ `e2ee_encrypted` (sauvegarde pré-E2EE automatique, purge des miniatures utilisateurs, suites NIST Niveau 5 : `p384-mlkem1024`, `p521-mlkem1024`, `mlkem1024-pure`, padding `block_64k`/`pow2`, manifestes opaques `e2ee_<uuid>.ate2`, politique IA souveraine 3 modes et attestation **GPU TEE**).
2. **Durcissement Noyau** : mode CSP `nonce` (`legacy` / `report_only` / `enforce`), origine isolée `external_apps_origin`, politique WebAuthn FIDO2 (`webauthn_enforce_p384`), `fail_closed_crypto`, connecteur **KMS/HSM** (Vault / PKCS#11 / Cloud KMS), rotation de clé maître sans perte, vérification d'intégrité de la chaîne d'audit `SHA-384` et export **SIEM WORM** (`CEF`/`JSON`/`OTel`).
3. **Conformité & Audit** : score de préparation sur 3 paliers (**PASSI / ISO 27001 / HDS / SOC 2**, **CSPN / Common Criteria / FIPS 140-3**, **SecNumCloud 3.2**), génération de dossier d'audit scellé (JSON/Markdown) et export **SBOM** (`php bin/generate_sbom.php`).

---

## 10. Checklist de Mise en Production

1. **HTTPS obligatoire** (TLS 1.3, idéalement échange de clés hybride post-quantique `X25519MLKEM768` / `SecP384r1MLKEM1024` côté Nginx/Traefik/Caddy).
2. Vérifier le blocage HTTP `403` sur `/storage/`, `/config/`, `/tests/`, `/bin/`, `/system/kernel/`, `/apps/*.php` et les fichiers `.*`.
3. Permissions strictes `0600` sur `storage/.vault_master.key`, `storage/.vault_keyring.json` et `storage/hardening_policy.json`.
4. Renseigner **l'URL publique de base** dans *E-mail & SMTP* et activer au minimum `2FA = required_admins` (ou Passkeys).
5. Sauvegarder régulièrement `storage/atelier.sqlite`, `storage/users/`, `storage/media/`, `storage/branding/`, `storage/.vault_master.key` et `config/`.
6. Exécuter `php tests/run_tests.php` après chaque mise à jour.
