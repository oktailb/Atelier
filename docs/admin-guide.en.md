# ⚙️ Administrator Guide — Atelier by GallusTech

> [🇫🇷 Français](admin-guide.md) | 🇬🇧 **English** | [🏠 README](../README.en.md) | [📖 Documentation Hub](../DOCUMENTATION.md)

This guide covers complete administration and production operations for **Atelier by GallusTech**: Docker/Apache/Nginx deployment, multi-user accounts & 3-tier RBAC, strong authentication (2FA/Passkeys/OIDC), White-Label branding, 10 native cloud storage connectors, Client Delivery Galleries, FinOps AI & Workflow Studio, Unified Package Manager, Production Operations (Health/Maintenance/v14 Migrations/Backups), and SuperAdmin security panels (Post-Quantum E2EE, Kernel Hardening & Compliance).

---

## 1. Deployment, `/setup` Wizard & Server Architecture

### 1.1 Docker Compose (Recommended)
The multi-architecture image (`linux/amd64` + `linux/arm64`) published via [`.github/workflows/docker-publish.yml`](../.github/workflows/docker-publish.yml) on GHCR bundles **PHP 8.3-FPM, Nginx, Supervisor (worker included), GD/WebP, EXIF, Zip, PDO_SQLite, cURL, Sodium, SSH2, and FFmpeg**:
```bash
docker compose pull && docker compose up -d
```
- Open `https://<your-domain>/setup`: the wizard diagnoses PHP extensions and creates the initial **SuperAdmin**, then **permanently self-locks (`HTTP 403`)**.
- Reference Nginx config: [`docker/nginx.conf`](../docker/nginx.conf) (full parity with [`.htaccess`](../.htaccess): `403` blocks on `storage/`, `config/`, `tests/`, `bin/`, `system/kernel/`, `system/boot/`, dotfiles `.*`, and `apps/*.php`, plus rewrites for `/s/`, `/e/`, `/dav/`, `/book/`, `/cal/`, `branding_asset.php`, and `delivery.php`).

### 1.2 Traditional Web Server (Apache / Nginx / Caddy)
```bash
chown -R www-data:www-data /var/www/html/atelier/storage /var/www/html/atelier/config
chmod -R 775 /var/www/html/atelier/storage /var/www/html/atelier/config
php bin/set_admin_password.php "StrongMasterPassword"
```
- Recommended PHP extensions: `pdo_sqlite`, `gd`, `exif`, `fileinfo`, `zip`, `curl`, `openssl`, `sodium` (`ssh2` for SFTP; **FFmpeg** for video previews).
- Persistence: `storage/atelier.sqlite` (**SQLite WAL**, auto-migrated schema **v14**) with automatic atomic JSON fallback (`storage/atelier_db/`) when `PDO_SQLITE` is unavailable.

---

## 2. Accounts, Roles, Isolation & 3-Tier RBAC

### 2.1 Roles & Administration Modes
| Role / Session | Storage | Privileges |
|---|---|---|
| **`superadmin`** | `users` table | Full administration + sensitive panels (PQC Crypto Policy, Kernel Hardening, KMS/SIEM, Compliance, System Updates, Maintenance, Migrations). |
| **`admin`** | `users` table | Day-to-day administration (users, groups, shares, storage, White-Label, packages) + isolated home `users/<login>`. |
| **Legacy Admin** | `.admin_password_hash` | Break-glass fallback account with `users/admin` home. Keep only with a very strong password. |
| **`user`** | `users` table | Isolated home `users/<login>/` (RW within quota) + RBAC-resolved permissions on public gallery and mounts. |
| **`guest`** | `users` table | Named external account with isolated home and restricted rights. |
| **Anonymous** | None | Read-only access to `storage/media/` according to `roles.anonymous`. |

### 2.2 Desktop & Storage Isolation
- **Isolated Desktops**: anonymous visitor → `storage/desktop.json` (read-only, `403` on writes); DB user → `users.preferences_json.desktop.shortcuts`; legacy admin → `storage/desktop_admin.json`. Publish the global default layout from *Appearance → Default Desktop*.
- **Per-Storage-Unit Permissions**: User edit dialogs allow distinct rights across public gallery, personal home, and mounted external volumes without breaking cross-user isolation.
- **3-Tier Cascading RBAC Matrix** (`PermissionsManager::resolveEffectivePermissions()`):
  1. **Tier 1 — Role** (`storage/permissions.json`: `anonymous` / `guest` / `user`)
  2. **Tier 2 — Groups** (`groups.permissions_json`: `inherit` / `allow` / `deny`; **`deny` overrides `allow`** across conflicting groups)
  3. **Tier 3 — User** (`users.permissions_json`: highest precedence)
- **8 Controlled Capabilities**: `can_upload`, `can_delete`, `can_move`, `can_comment`, `can_create_folder`, `can_download_archive`, `can_download_item`, `can_use_browser_proxy`.

---

## 3. Strong Authentication: Registration, SMTP, 2FA, Passkeys & OIDC

- **Registration (*Registration, 2FA & SSO*)**: `disabled` *(default)*, `invite_only` (`?invite=<token>`), `approval` (admin queue), or `open`; email domain allow/block lists, min password length, default quota, and default groups.
- **Email & SMTP**: `outbox_log` *(local log with zero outbound network traffic — default)*, `php_mail`, or native **SMTP client** (STARTTLS / SSL/TLS / AUTH LOGIN/PLAIN + test email). Set your **Public Base URL** here for email links, `/s/<token>`, `/book/<token>`, and OIDC callbacks.
- **TOTP 2FA (RFC 6238)**: `disabled`, `optional`, `required_admins`, `required_all`. 100% locally generated SVG QR code, anti-replay time-step protection, 8 hashed single-use recovery codes, and 1-click admin 2FA reset.
- **Passkeys / WebAuthn FIDO2**: Native verification (`WebAuthnService.php`), prefers `ES384`/`ES512` (optional `P-256` rejection via `webauthn_enforce_p384`) and enforced `webauthn_policy` (`optional`, `required_admins`, `required_all`) blocking password downgrade and requiring User Verification (`UV`).
- **OpenID Connect (OIDC) SSO**: `.well-known/openid-configuration` discovery, PKCE `S256`, `state` verification. Callback URI: `https://<domain>/?oidc_callback=1`.
- **GDPR Export & Self-Service Account Deletion (`AccountExportService`)**: Users can generate a time-limited signed ZIP archive (`/e/<token>`, `SHA-256` verification, immediate disk purge on receipt confirmation) or delete their own account (protected by password + 2FA + last-active-admin safeguard).

---

## 4. Complete White-Label Branding

Under **Control Panel → White-Label Branding** (`BrandingService.php`, admins only):
- **Identity**: Enable White-Label, customize brand name, subtitle (optional toggle to hide *"by GallusTech"*), tagline, and custom hostname.
- **Visual Assets**: Upload **Logo** and **Favicon** (PNG, WebP, ICO, or SVG — max 2 MiB; magic-byte validation + in-place SVG sanitization via `SecurityManager::sanitizeSvgContent()`, served with ETag & sandboxed SVG CSP by `branding_asset.php`).
- **Palette & Default Theme**: Primary/secondary `#RRGGBB` colors applied live (`--accent-primary`) and default theme for first-time visitors.
- **Login Screen & Legal Notices**: Custom login title/message, company name, legal email, Legal/Privacy/Terms URLs, and legal notice block rendered on the login dialog and every `/s/<token>` portal.

---

## 5. Client Delivery Galleries & Zero-Knowledge E2EE Shares (`#k=`)

- **Signed Links (`/s/<token>`)**: `read`, `drop` (upload dropbox), and **`gallery` (Client Delivery Gallery)** with optional password, expiration, and download quota.
- **Client Delivery (unencrypted folders)**: 3 switchable layouts (**Mosaic / Polaroid / Cinema**), cached dynamic GD watermarking (`storage/.thumbnails/delivery/`), strict HD lock (`HTTP 403`), client proofing (favorites, ratings, comments, submission lock), and photographer review UI (1-click Lightroom/Capture One export + HD unlock toggle).
- **Zero-Knowledge E2EE Shares (`/s/<token>#k=...`)**: When sharing from an E2EE account, only an encrypted per-file DEK keyring (`e2ee_keyring`) is stored on `share_links`. The `#k=` fragment key never reaches the server. Revoking the link immediately blocks keyring and `asset=raw` access.

---

## 6. Hybrid Storage, 10 Native Cloud Connectors & Importers

Under **Control Panel → Storage & Cloud** (`ExternalMountManager` + `CredentialVault` AES-256-GCM / XChaCha20-Poly1305):

| Driver | Protocol / Auth | Highlights |
|---|---|---|
| **S3 / R2 / MinIO / Scaleway / B2** | Native AWS SigV4 | Includes **Google Cloud Storage (HMAC preset)** |
| **Azure Blob Storage** | SharedKey HMAC-SHA256 / SAS | Zero external SDK, DNS-pinned anti-SSRF |
| **Dropbox** | OAuth2 PKCE | Automatic encrypted token refresh |
| **OneDrive / SharePoint** | Microsoft Graph OAuth2 PKCE | Personal & Business / SharePoint document libraries |
| **Google Drive** | OAuth2 (`drive.file` & legacy) | Paired with **Google Photos Picker** |
| **WebDAV** | RFC 4918 HTTP/HTTPS | Nextcloud, Synology, kDrive, OwnCloud |
| **FTP / FTPS** | Native PHP cURL (explicit TLS) | Anti-SSRF + explicit LAN opt-in |
| **SFTP** | `ext-ssh2` | TOFU / strict pinned host-key fingerprint verification |
| **Remote Git** | HTTPS API (GitHub/GitLab/Gitea/Forgejo) | Browse, read & commit without `exec()` |
| **Local Server Folder** | Host path (Admin only) | Strict `PathValidator` confinement |

- **Portability Archive Importers**: **Google Takeout**, **Meta (Facebook/Instagram)**, and **Apple iCloud** (ZIP/TGZ) preserving EXIF metadata, capture timestamps, and quotas.
- **Time Machine (`CAS SHA-256`) & Trash**: Deduplicated revision storage (`storage/versions/`), up to **30 revisions**, CAS garbage collector, 30-day Trash, and SQLite re-indexing (`rebuild_file_index`).
- **WebDAV Gateway (`/dav/`)**: Authenticated via *App Passwords*; automatically hard-blocked (`403`) on `/dav/home` when E2EE is enabled.

---

## 7. AI Companion, FinOps BYOK & Workflow Studio

- **LLM Gateway (*AI & Agent*)**: Configure OpenAI / OpenRouter / Mistral / vLLM / LM Studio, Anthropic, Google Gemini, and Ollama (local/LAN with explicit admin opt-in).
- **FinOps & Quotas**: Usage caps across `5h`, `24h`, and `7d` windows, cache/thinking cost telemetry, auxiliary compaction, and runaway-loop circuit breakers.
- **Workflow Studio**: Event-driven automation rules (`on_upload`, `on_tag_added`, `cron`) triggering local actions, `HMAC-SHA256` signed anti-SSRF webhooks, or owner-ACL-scoped AI Markdown summaries capped by `ai_daily_quota`.

---

## 8. Unified Package Manager, External Apps & Production Ops

### 8.1 Unified Package Manager & External Apps
- **Signed Catalogs & Channels**: `SHA-256`/`SHA-384` digests + `ECDSA P-384/P-521` signature verification, app/theme management, update queue, and opt-in Pyodide cache purge.
- **External Web / WASM Apps (`ExternalAppManager`)**: ZIP or URL deployment with staging audit (anti-Zip-Slip, 2-tier anti-Zip-Bomb, `.php`/`.user.ini` rejection), GitHub release tracking with **mandatory manual approval**, and optional dedicated SOP origin (`external_apps_origin`).

### 8.2 Production Operations (SuperAdmin)
Under **Control Panel → System / Prod Health & Updates**:
- **Production Health & Ops Alerts**: Live diagnostics (PHP, extensions, disk, SQLite WAL, worker queue, alert webhooks).
- **Maintenance Mode**: Global banner with auto-expiry TTL (up to 24h) blocking mutations while keeping SuperAdmin control routes open.
- **Schema Migrations (v14)**: Inspect `schema_migrations` and execute controlled upgrades (`run_storage_migrations`).
- **System Updates & Rollback**: Differential changelog, pre-flight checks, 1-click apply, and instant rollback.
- **Async Worker (`bin/worker.php`) & Backups**:
  ```bash
  # Daemon mode (managed by Supervisor in Docker)
  php bin/worker.php --daemon --sleep=3
  # Or cron one-shot mode
  php bin/worker.php --once
  ```
  Full instance ZIP backups with `SHA-256` manifests (`InstanceBackupService`) live in `storage/backups/` (`Deny from all`) with 1-click SuperAdmin restore.

---

## 9. SuperAdmin Security Panels: Post-Quantum E2EE, Hardening & Compliance

*(See [`docs/security.en.md`](security.en.md) for cryptographic specifications.)*
1. **E2EE Crypto Policy**: Binary toggle `standard_webdav` ↔ `e2ee_encrypted` (automatic pre-E2EE backup, user thumbnail purge, NIST Level-5 suites `p384-mlkem1024`, `p521-mlkem1024`, `mlkem1024-pure`, `block_64k`/`pow2` padding, opaque `e2ee_<uuid>.ate2` manifests, 3-level Sovereign AI policy, and **GPU TEE** attestation).
2. **Kernel Hardening**: Per-request `nonce` CSP (`legacy` / `report_only` / `enforce`), dedicated `external_apps_origin`, WebAuthn FIDO2 policy (`webauthn_enforce_p384`), `fail_closed_crypto`, **KMS/HSM** connector (Vault / PKCS#11 / Cloud KMS), lossless master-key rotation, `SHA-384` audit-chain verification, and **WORM SIEM** forwarding (`CEF`/`JSON`/`OTel`).
3. **Compliance & Audit Dossier**: Readiness scoring across 3 tiers (**PASSI / ISO 27001 / HDS / SOC 2**, **CSPN / Common Criteria / FIPS 140-3**, **SecNumCloud 3.2**), sealed JSON/Markdown audit dossier export, and **SBOM** generation (`php bin/generate_sbom.php`).

---

## 10. Production Go-Live Checklist

1. **Enforce HTTPS** (TLS 1.3, ideally with hybrid post-quantum key exchange such as `X25519MLKEM768` / `SecP384r1MLKEM1024` at Nginx/Traefik/Caddy).
2. Verify HTTP `403` blocks on `/storage/`, `/config/`, `/tests/`, `/bin/`, `/system/kernel/`, `/apps/*.php`, and dotfiles `.*`.
3. Enforce strict `0600` permissions on `storage/.vault_master.key`, `storage/.vault_keyring.json`, and `storage/hardening_policy.json`.
4. Configure **Public Base URL** under *Email & SMTP* and enforce at least `2FA = required_admins` (or Passkeys).
5. Back up `storage/atelier.sqlite`, `storage/users/`, `storage/media/`, `storage/branding/`, `storage/.vault_master.key`, and `config/`.
6. Run `php tests/run_tests.php` after every upgrade.
