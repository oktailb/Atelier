# Atelier by GallusTech 🚀

> [🇫🇷 Français](README.md) | 🇬🇧 **English**

**Atelier by GallusTech** is a **sovereign WebOS desktop environment, modern file manager, media cloud, collaborative suite, WASM creative studio, White-Label client delivery portal, and AI-assisted workspace**, built in **pure PHP 7.4+ / PHP 8.x and Vanilla JavaScript** (zero heavy frameworks, zero mandatory Composer/npm dependencies, zero external database server required).

Its founding principle remains intact: **drop your media or documents into any folder on the server or mounted cloud volume, and they immediately become browsable, searchable, shareable, and end-to-end encryptable.**

---

![Atelier by GallusTech Preview](screenshot.webp)

## 📚 Documentation Hub (EN / FR)

| Guide | 🇬🇧 English | 🇫🇷 Français | Audience |
|---|---|---|---|
| **Overview & Quick Start** | [`README.en.md`](README.en.md) | [`README.md`](README.md) | Everyone |
| **Technical Index** | [`DOCUMENTATION.md`](DOCUMENTATION.md) | [`DOCUMENTATION.md`](DOCUMENTATION.md) | Everyone |
| **User Guide** | [`docs/user-guide.en.md`](docs/user-guide.en.md) | [`docs/user-guide.md`](docs/user-guide.md) | End users, photographers, teams |
| **Administrator Guide** | [`docs/admin-guide.en.md`](docs/admin-guide.en.md) | [`docs/admin-guide.md`](docs/admin-guide.md) | Operators, DevOps, SuperAdmins |
| **Developer Guide** | [`docs/developer-guide.en.md`](docs/developer-guide.en.md) | [`docs/developer-guide.md`](docs/developer-guide.md) *(+ [`architecture.md`](docs/architecture.md), [`apps-guide.md`](docs/apps-guide.md))* | Kernel & plugin developers |
| **Cybersecurity & Compliance** | [`docs/security.en.md`](docs/security.en.md) *(+ [`SECURITY.md`](SECURITY.md), [`docs/threat-model.md`](docs/threat-model.md))* | [`docs/security.md`](docs/security.md) | CISOs, PASSI/CSPN/SecNumCloud auditors |

---

## 🌟 Core Capabilities

### 🖥️ 1. Modern WebOS Desktop Environment
- **Multi-Tasking Window Manager (`WindowManager`)**: Magnetic edge/quarter snapping, **multiple virtual desktops**, **Exposé** overview, unsaved-changes guards, and **9 retro/modern window themes** (`wm-styles/`: macOS, Aqua, Mac OS Classic, Windows 11, Windows 9x, Windows 3.11, AmigaOS, BeOS/Haiku, Window Maker).
- **Interactive Desktop**: Snap-to-grid icons, rubber-band lasso selection, per-user isolated desktop shortcuts, **Desktop Widgets**, **Launchpad**, **Notification Center**, dynamic wallpapers, and a modernized Dock.
- **Cross-App Productivity**: **Command Palette (`Ctrl+Shift+P`)**, **Focus / Pomodoro timer** (Web Audio synthesis), **document templates (`.templates/`)**, collaborative **Soft-Lock presence**, and an interactive **5-step onboarding tour**.
- **Complete White-Label Branding**: Per-instance custom brand name, subtitle (optional hiding of *"by GallusTech"*), logo & favicon uploads (sanitized SVG, PNG, WebP, ICO), primary/secondary accent palette, default theme, custom domain, login screen copy, and legal notices/URLs.
- **Themes, Native Typography & i18n**: 4 built-in themes (`polaroid-classic`, `dark-glass`, `light-minimal`, `cyberpunk`), zero external font CDNs, live hot-swappable **French (FR)**, **English (EN)**, and **Japanese (JA)** localization, and installable **PWA** (`manifest.webmanifest` + `sw.js`).

---

### 🗂️ 2. Modern File Explorer & Content-Addressed Time Machine (`CAS SHA-256`)
- **3 View Profiles + Folder Inheritance**: **Pro** *(sortable folders-first table)*, **Thumbnails** *(Grid/Mosaic)*, and **Media** *(Polaroid/Cinema + Autorun)*.
- **Single or Double Click & Desktop Ergonomics**: Live-configurable **Single or Double Click** mode (*Settings → Explorer*), multi-tabs (`Ctrl+T`/`Ctrl+W`), Dual-Pane Commander (`F3`), breadcrumb + editable path bar (`Ctrl+L`), inline rename (`F2`), **Quick Look (`Space`)**, SQLite multi-criteria search (plus **client-side encrypted IndexedDB search** in E2EE mode), resumable chunked uploads (`uploadChunked`), and recursive folder drag-and-drop.
- **Deduplicated Time Machine (`CAS SHA-256`)**: Automatic versioning up to **30 revisions**, named milestones, **pure-JS line-by-line diff**, **Before/After** image comparison slider, 1-click non-destructive restore, and a per-user **30-day Trash**.

---

### 📂 3. Built-in Application Suite (`apps/`) & WASM Studio

| Application | Icon | Highlights |
|---|:---:|---|
| **File Explorer** | 🗂️ | Tabs, Dual-Pane `F3`, Quick Look `Space`, 3-tab Inspector (EXIF/Tags/Time Machine), 30-day Trash, SQLite & encrypted E2EE search. |
| **Calendar & Booking** | 📅 | 4 views (Month/Week/Day/Agenda), RFC 5545 recurrence (`BYDAY`/`EXDATE`), `.ics` import/export, RSVP invites, public booking pages (`/book/<token>`), read-only iCal feeds (`/cal/<token>.ics`), and AI agent tools. |
| **Image Viewer** | 🖼️ | Deep Zoom up to 10x, pan, rotation, color filters, EXIF inspection, and transparent `ATE2` E2EE decryption. |
| **Video & Audio Players** | 🎬🎵 | `.vtt`/`.srt` subtitles, 0.25x–2x playback speed, PiP, video wall, Canvas spectrum analyzer, ID3 tags & playlists. |
| **Document Viewer & Editor** | 📄 | **PDF**, **Markdown** (live split editor via local `marked`), **LaTeX**, and **Source Code** (local `Prism`), 100% self-hosted. |
| **Archive Manager** | 📦 | Browse, extract, and create archives on the fly (ZIP, TAR, GZ, 7Z, RAR). |
| **Maps & Geolocation** | 🗺️ | Self-hosted **Leaflet** (LF+CRLF SRI), GPS marker clustering, chronological track & EXIF timestamp inference. |
| **Tribune Libre** | 💬 | Real-time community chat (Bouchot), interactive clocks, Totoz, isolated OAuth2, ephemeral media & scheduled posts. |
| **Calculator & 2D Plotter** | 📐 | Safe AST parser (zero `eval`), scientific (`DEG`/`RAD`/`GRAD`), 8–64 bit Programmer mode, multi-curve 2D Canvas plotter. |
| **Autorun Studio & SysMon** | 🎞️📊 | Timeline-synchronized media presentations, live server telemetry, async job queue & diagnostics. |
| **Control Panel** | ⚙️ | 3-tier RBAC, Users/2FA/Passkeys/OIDC, **White-Label Branding**, Storage & Cloud (10 drivers), **Workflow Studio**, **Unified Package Manager**, **Prod Health & Maintenance**, **PQC Crypto Policy**, **Kernel Hardening**, and **Compliance & Audit**. |
| **Web / WASM App Host** | 🔗 | Secure admin deployment (`ExternalAppManager`), **Bidirectional VFS Bridge** (`WebAppVfsBridge`), AI agent bridge (`craft-web-api`), and optional SOP origin isolation (`external_apps_origin`). |
| **Retro Games Suite** | 🎮 | **Checkers** (10×10 international + 8×8 + Minimax AI), **8 Queens**, **Foot Pong**, **Towers of Hanoi**, **Pipe Connect** — all AI Companion-ready. |

---

### 🤖 4. Universal AI Agent ("Companion v2") & Workflow Studio
- **Multi-Window AI Hub (`Ctrl+K` / `Alt+Space`)**: Drag-and-drop / `@mention` attached context, multi-window targeting (native & WASM Craft apps), dynamic capability manifest, and 3 autonomy levels (`Read-Only`, `Assisted HITL`, `Autonomous`).
- **Zero-Dependency Multi-LLM Gateway & FinOps BYOK**: Works with **OpenAI / OpenRouter / Mistral / vLLM / LM Studio**, **Anthropic**, **Google Gemini**, and **Ollama** (local/LAN). Real-time **quotas & spend telemetry** (SVG circular gauges, 5h/24h/7d windows, spend caps, immutable prefix caching, auxiliary compaction, and safety circuit breakers).
- **Sovereign AI Guardrails (E2EE)**: In E2EE mode, third-party cloud LLMs are strictly blocked (`403 e2ee_cloud_ai_blocked`) with 3 configurable policies and **cryptographic GPU TEE remote attestation** (NVIDIA NRAS, AMD SEV-SNP, Intel TDX, RFC 9334 EAT).
- **Workflow Studio (Automations)**: Event-driven rules (`on_upload`, `on_tag_added`, `cron`), local actions, HMAC-SHA256 anti-SSRF webhooks, and AI Markdown summaries with anti-loop guards.

---

### 🌐 5. Sharing, Client Delivery Galleries & Hybrid Storage (10 Drivers)
- **Client Delivery Gallery Mode (`/s/<token>`)**:
  - Clean White-Label standalone client portal without WebOS chrome, **3 switchable layouts** (**Mosaic / Polaroid / Cinema**), optional password, expiration, and download limits.
  - **Dynamic server-side GD watermarking** (`diagonal`, `tiled`, `center`, `bottom_right`, opacity 10–90%) and **strict HD download lock (`HTTP 403`)** prior to approval/payment.
  - **Client Proofing**: Favorites, 1–5 star ratings, timestamped comments, selection submission with lock, 1-click **Lightroom / Capture One** filename list copy, and selective **HD ZIP downloads**.
- **Zero-Knowledge E2EE Public Sharing (`/s/<token>#k=...`)**:
  - For any E2EE-encrypted folder or file, the owner's browser seals only the per-file `DEK`s inside an encrypted keyring unlocked by a dedicated 256-bit key in the **URL `#k=...` fragment** (never sent to the server, zero `homeFolderKey` exposure).
  - Pure client-side WebCrypto decryption for **photos, videos, audio, PDFs, text/Markdown, and any documents**, including **100% client-side ZIP generation**.
- **10 Native Zero-Dependency Cloud & Storage Drivers**:
  - **S3 / Cloudflare R2 / MinIO / Scaleway / Backblaze B2** & **Google Cloud Storage (HMAC)** (native AWS SigV4)
  - **Azure Blob Storage** (SharedKey HMAC-SHA256 & SAS)
  - **Dropbox** (OAuth2 PKCE), **OneDrive / SharePoint** (Microsoft Graph PKCE), **Google Drive** (OAuth2 `drive.file` + **Google Photos Picker**)
  - **WebDAV** (Nextcloud, Synology, kDrive), **FTP / FTPS (explicit TLS)**, **SFTP (SSH2 with TOFU/pinned host-key fingerprints)**, **Remote Git** (GitHub/GitLab/Gitea/Forgejo HTTPS API), and **Local Server Folder** (admin)
  - **Portability Archive Importer**: **Google Takeout**, **Meta / Facebook / Instagram**, and **Apple iCloud** (preserves EXIF, timestamps & folder structure).
- **Native WebDAV Gateway (`/dav/`)**: Mount directly from Windows, macOS, and Linux via dedicated *App Passwords* (automatically hard-blocked on `/dav/home` in E2EE mode).

---

### 🛡️ 6. Sovereign Cybersecurity & Post-Quantum Cryptography (CNSA 2.0 / Level 5)
- **Post-Quantum Zero-Knowledge E2EE**: NIST Level 5 suites only (hybrid `ECDH P-384/P-521 + FIPS 203 ML-KEM-1024` or pure `ML-KEM-1024`, `AES-256-GCM`, `HKDF-SHA-384/512`, `Argon2id`) explicitly rejecting weak curves ≤ 256 bits (`P-256`, `X25519`, `Ed25519`).
- **Metadata & Traffic Privacy**: Streaming `ATE2` envelopes with **size padding** (`block_64k`/`pow2`), **opaque filenames** (`e2ee_<uuid>.ate2`) + `AES-256-GCM` encrypted folder manifests, and encrypted IndexedDB thumbnail & search caches.
- **Kernel Hardening & Compliance**: **Passkeys / WebAuthn FIDO2** (`ES384`/`ES512`), strict per-request **cryptographic `nonce` CSP**, **fail-closed** server secret vault (`libsodium XChaCha20-Poly1305` / `OpenSSL AES-256-GCM` + **KMS/HSM** connector), **hash-chained `SHA-384` + `HMAC-SHA-384` audit logs** with **WORM SIEM** forwarding (`CEF`/`JSON`/`OpenTelemetry`), automated **CycloneDX 1.5 & SPDX 2.3 SBOM** (`bin/generate_sbom.php`), and 1-click **Compliance & Audit Dossier** (PASSI / ISO 27001 / CSPN / Common Criteria / SecNumCloud 3.2 tiers).

---

## ⚡ Installation & Quick Start

### Option 1 — Docker Compose (Recommended for Production)
Multi-architecture image (`linux/amd64` + `linux/arm64`) published to GHCR with **PHP 8.3-FPM, Nginx, Supervisor (worker included), GD/WebP, EXIF, Zip, SQLite, cURL, SSH2, and FFmpeg**:

```bash
docker compose pull && docker compose up -d
# or build locally:
docker compose up -d --build
```
Open `http://localhost:8080/setup` to run the environment diagnostic and create the initial **SuperAdmin** (the wizard permanently self-locks with HTTP `403` once an admin exists).

### Option 2 — Local Development
Requirements: **PHP 7.4+** or **PHP 8.x** (`gd`, `exif`, `fileinfo`, `zip`, `pdo_sqlite`, `curl`, `openssl`, `sodium` recommended; optional: `ssh2`, **FFmpeg**).

```bash
php -S localhost:8080
```
Open `http://localhost:8080/setup`, then `http://localhost:8080`.

### Option 3 — Traditional Web Server (Apache / Nginx / Caddy)
```bash
chown -R www-data:www-data /var/www/html/atelier/storage /var/www/html/atelier/config
chmod -R 775 /var/www/html/atelier/storage /var/www/html/atelier/config
php bin/set_admin_password.php "YourStrongPassword"
```
See the **[Administrator Guide](docs/admin-guide.en.md)** for Nginx/HTTPS setup, background workers (`bin/worker.php`), backups, and production hardening.

---

## 🧪 Automated Test Suite & Security CI

```bash
# Full suite: PHP Security (429+ assertions) + PHP Functional (314 assertions) + JS Runtime (418 assertions)
php tests/run_tests.php

# Generate CycloneDX 1.5 & SPDX 2.3 SBOM
php bin/generate_sbom.php
```
GitHub Actions CI (`.github/workflows/security-sdlc.yml` and `docker-publish.yml`) automatically runs **PHPStan Level 6**, **Semgrep (PHP/JS/OWASP Top 10)**, **CodeQL**, **Gitleaks**, **Trivy**, **SBOM generation**, and keyless **Cosign** OCI signing.

---

## 📜 License & Credits

Crafted by **GallusTech**. See [`LICENSE`](LICENSE) and [`SECURITY.md`](SECURITY.md).
