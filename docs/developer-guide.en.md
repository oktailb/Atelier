# 🛠️ Developer Guide — Atelier by GallusTech

> [🇫🇷 Français](developer-guide.md) | 🇬🇧 **English** | [🏠 README](../README.en.md) | [📖 Documentation Hub](../DOCUMENTATION.md)

This reference guide documents the **Atelier by GallusTech** Micro-Kernel + Userland architecture, native app & backend plugin development, **Companion-First** AI contracts, transparent **E2EE** integration, custom storage drivers, mandatory engineering rules, and the automated testing & DevSecOps pipeline.

> 📌 **Related Docs**: [`docs/architecture.md`](architecture.md) (SVG diagrams), [`docs/apps-guide.md`](apps-guide.md) (`WebOSToolkit` reference), [`docs/private-extensions.md`](private-extensions.md) (private extensions), and [`apps/template-app/`](../apps/template-app/) (ready-to-clone skeleton app).

---

## 1. PHP Micro-Kernel + Vanilla JS Userland Architecture

![Atelier by GallusTech Modular Architecture](assets/architecture.svg)

### 1.1 Repository Layout
```text
├── index.php                       # WebOS HTML Shell (+ /s/<token> gallery routing -> delivery.php)
├── config/                         # Static admin config (config.php, security.php, mime_types.php, themes.php)
├── storage/                        # Runtime data (atelier.sqlite, media/, users/, branding/, backups/, versions/, trash/)
├── locales/{fr,en,ja}.json         # Core WebOS/shell locales only
├── system/
│   ├── boot/                       # BIOS bootstrap + PSR-4 autoloader (Atelier\Kernel\*)
│   ├── endpoints/                  # 11 HTTP entry points (sole public surface)
│   ├── kernel/                     # Pure PHP Kernel (Actions/, Auth/, Config/, Data/, FS/, Media/, Ops/, Security/, Storage/, ...)
│   └── userland/                   # Vanilla JS Runtime (core/, services/, crypto/, desktop/, delivery/, i18n/, theme/, ui/)
├── apps/                           # Auto-discovered native apps (PluginDiscovery) + apps/external/ (WASM)
├── bin/                            # CLI tools: worker.php, set_admin_password.php, generate_sbom.php
└── tests/                          # Zero-dependency PHP + Node.js test suites
```

### 1.2 The 11 HTTP Entry Points (`system/endpoints/`)
| Endpoint | Public Route | Responsibility & Guardrails |
|---|---|---|
| `api.php` | `api.php` | Unified Syscall Gateway (`ActionRouter`), global CSRF on `MUTATING_ACTIONS`, Maintenance Mode gate, `manifest.backend` dispatch. |
| `thumb.php` | `thumb.php` | GD/FFmpeg thumbnails + inline streaming (`raw=1`) vs download (`download=1`), `403 X-Atelier-E2EE: locked` guard. |
| `delivery.php` | `delivery.php`, `/s/<token>` | Standalone **Client Delivery Gallery** (GD watermark, HD `403`, proofing) & `asset=raw` streaming for Zero-Knowledge E2EE `#k=` shares. |
| `branding_asset.php` | `branding_asset.php` | White-Label logo & favicon delivery (ETag, `nosniff`, sandboxed SVG CSP). |
| `archive.php` | `archive.php` | On-the-fly streaming ZIP/TAR export. |
| `dav.php` | `/dav/*` | RFC 4918 WebDAV Gateway (*App Passwords*, `/dav/home` hard-blocked `403` in E2EE). |
| `export.php` | `/e/<token>` | Signed GDPR ZIP download & `SHA-256` receipt confirmation. |
| `calendar_public.php` | `/book/<token>`, `/cal/<token>.ics` | Public appointment booking & read-only iCalendar feed. |
| `avatar.php` | `avatar.php` | Validated PNG/JPEG/WebP user avatars (anti-SVG). |
| `webapp.php` | `webapp.php` | Isolated external app serving (supports dedicated `external_apps_origin`). |
| `setup.php` | `/setup` | First-run setup wizard (permanently self-locks `403` once an admin exists). |

### 1.3 Dual-Driver Persistence (`AtelierStore`) & Schema Migrations
- `AtelierStore::forRoot($projectRoot)` automatically initializes `SqliteStoreDriver` (`storage/atelier.sqlite` in **WAL** mode) or falls back to atomic `JsonStoreDriver` (`storage/atelier_db/`) when `PDO_SQLITE` is absent.
- **Every schema change** (currently **v14**) MUST be updated in lockstep across:
  1. [`SqliteStoreDriver.php`](../system/kernel/Data/SqliteStoreDriver.php) (idempotent transactional migration + `schema_migrations` + `storage_meta`),
  2. [`JsonStoreDriver.php`](../system/kernel/Data/JsonStoreDriver.php) (`ALLOWED_TABLES` if adding a table),
  3. [`MaintenanceAndMigrationService.php`](../system/kernel/Ops/MaintenanceAndMigrationService.php) (`TARGET_SCHEMA_VERSION` and `MIGRATION_CATALOG`).

---

## 2. Mandatory Engineering Rules (Enforced by CI & Tests)

These invariants (defined in [`.agents/AGENTS.md`](../.agents/AGENTS.md) and enforced by `tests/test_js_runtime.mjs`, `Semgrep`, and `PHPStan`) are strictly required:

1. **Zero raw `fetch()` in client code**: Always use `this.api` / `window.sys.api` (`SyscallClient`: `get`, `post`, `upload`, `uploadChunked`, `getText`, `getArrayBuffer`). This enforces automatic CSRF handling, session resync, and `document.baseURI` resolution (e.g. under `/s/<token>`).
2. **Strict i18n (zero hardcoded fallbacks & exact FR/EN/JA parity)**:
   - Never write `this.t('key') || 'Fallback'`. Call `this.t('key', params)` directly so missing keys surface immediately.
   - App-specific translations MUST live inside `apps/<app>/locales/{fr,en,ja}.json` (never in root `locales/`, reserved for the WebOS shell), with identical key sets across `fr`, `en`, and `ja`.
3. **Real CSS Theme Tokens Only**: Use exclusively tokens defined in [`config/themes.php`](../config/themes.php) (`--window-bg`, `--bg-main`, `--bg-card`, `--header-bg`, `--menu-bar-bg`, `--sidebar-bg`, `--text-main`, `--text-muted`, `--border-color`, `--border-color-hover`, `--accent-primary`). Never reference non-existent variables (such as `--bg-panel`) or hardcoded colors that break contrast across light/dark themes.
4. **Strict Nonce CSP**: Zero inline event attributes (`onclick=`, `onerror=`, `onload=`); always attach listeners via `addEventListener()`.
5. **Zero External Dependencies & Anti-SSRF**: Pure PHP 7.4+/8.x (no `vendor/`), pure Vanilla JS, and every outbound PHP HTTP call MUST go through `UrlValidator::validateExternalUrl()` with `CURLOPT_RESOLVE` DNS pinning.
6. **100% Iso-Functional Refactoring**: Preserve all existing features, shortcuts, and passing tests without regression.

---

## 3. Building a Native Application (`apps/<id>/`)

### 3.1 `manifest.json` & Secure Backend Routing
```json
{
  "id": "my-app",
  "name": "My App",
  "version": "1.0.0",
  "icon": "⚡",
  "category": "utilities",
  "enabled_by_default": true,
  "extensions": ["txt"],
  "scripts": ["engine.js"],
  "entry": { "js": "app.js", "css": "style.css" },
  "backend": {
    "controller": "backend/MyAppActions.php",
    "class": "MyAppActions",
    "actions": {
      "my_app_read": { "mutating": false },
      "my_app_save": { "mutating": true }
    }
  }
}
```
> **Backend Security**: Direct HTTP access to `apps/**/*.php` returns `403`. Actions declared in `manifest.backend` are dispatched centrally by `ActionRouter` through `system/endpoints/api.php`, with automatic CSRF validation for any `"mutating": true` action. Runtime files MUST be written under `storage/` (never `config/`).

### 3.2 `WebOSApp` Class & Companion-First AI Contract
```javascript
class MyApp extends window.sys.App {
  constructor() {
    super({ id: 'my-app', title: 'apps.my-app.title', icon: '⚡', width: 820, height: 560 });
  }
  onInit() { this.subscribe('theme:changed', () => this.render()); }
  renderContent() { return `<div style="background:var(--bg-card);color:var(--text-main);">${this.t('my_app.hello')}</div>`; }

  // Companion-First AI Agent contract:
  getAgentContext() { return { active_item: this.currentItem || null }; }
  getAgentTools() {
    return [
      { name: 'get_state', description: 'Read current app state', risk: 'read', parameters: { type: 'object', properties: {} } },
      { name: 'update_item', description: 'Modify item (requires HITL)', risk: 'mutate', parameters: { type: 'object', properties: { value: { type: 'string' } }, required: ['value'] } }
    ];
  }
  async executeAgentTool(name, args) {
    if (name === 'get_state') return { success: true, state: this.getAgentContext() };
    if (name === 'update_item') { this.currentItem = args.value; this.render(); return { success: true }; }
    return { success: false, error: 'Unknown tool' };
  }
}
window.sys.appManager.register(new MyApp());
```
- **AI Prompt Safety**: Always wrap untrusted content injected into AI prompts inside explicit delimiters (`[UNTRUSTED_FILE_CONTENT]`, `[UNTRUSTED_CALENDAR_EVENTS]`) and mark any write tool `risk: 'mutate'` or `'mutate_fs'` to enforce *Human-in-the-Loop* confirmation.

---

## 4. Transparent E2EE Integration (`window.sys.e2ee`)

Make any app E2EE-ready without writing manual crypto plumbing:
- **Media playback**: `const url = await window.sys.e2ee.fetchFileBlobUrl(relPath, fallbackUrl)` (transparently decrypts `ATE2` envelopes in RAM into revocable `blob:` URLs).
- **Text Read/Write**: `fetchTextFile(relPath, url)` and `saveTextFile(relPath, content)`.
- **Decrypted Downloads**: `downloadFile(relPath, url, filename)`.
- **Zero-Knowledge `#k=` Shares**: `createShareKeyringForPath(relPath)` + `window.AtelierE2ee.openZeroKnowledgeShareKeyring()` / `decryptFileBytesWithDek()`.

---

## 5. Adding a Storage Connector (`StorageDriverInterface`)

Implement [`system/kernel/Storage/StorageDriverInterface.php`](../system/kernel/Storage/StorageDriverInterface.php):
- Required methods: `testConnection()`, `listDir(string $relPath = ''): array` (returning `['directories' => [...], 'files' => [...]]`), `stat()`, `getContent()`, `streamToOutput()`, `putContent(string $relPath, string $content, string $mime = 'application/octet-stream')`, `putFile()`, `mkdir()`, `delete()`, `rename()`.
- Register the driver in [`ExternalMountManager.php`](../system/kernel/Storage/ExternalMountManager.php), encrypt all credentials via [`CredentialVault.php`](../system/kernel/Storage/CredentialVault.php), and validate every remote endpoint with `UrlValidator::validateExternalUrl()`.

---

## 6. External Web / WASM Applications (`WebAppHost`)

Standalone HTML5/WASM apps deployed under `apps/external/<id>/` integrate with Atelier via:
- **Bidirectional VFS Bridge (`WebAppVfsBridge`)**: Launched with `?host=parent`, enabling direct open/save into Atelier VFS (including E2EE homes).
- **AI Agent Bridge (`WebAppAgentBridge` / `craft-web-api`)**: Exposes `commands()`, `docInspect()`, and `execute()` to the AI Companion over strict origin- and source-verified `postMessage`.
- **SOP Isolation**: In hardened production, serve `apps/external/` from a dedicated domain via `external_apps_origin`.

---

## 7. Automated Testing, Static Analysis & SBOM

```bash
# 1. Complete test suite (PHP Security + PHP Functional + JS Runtime Iso-Functional)
php tests/run_tests.php

# 2. Individual suites
php tests/SecurityUnitTest.php      # 429+ assertions: security, E2EE, RBAC, Phases B/D/H/I/J
php tests/GeneralUnitTest.php       # 314 functional assertions
node tests/test_js_runtime.mjs      # 418 JS runtime assertions, real WebCrypto ML-KEM/ATE2/#k= & FR/EN/JA parity

# 3. Static Analysis & SBOM
phpstan analyse --configuration=phpstan.neon --memory-limit=512M
php bin/generate_sbom.php
```
*(On Windows, if PHP OpenSSL needs an explicit config path for WebAuthn tests: `$env:OPENSSL_CONF = 'C:\php\extras\ssl\openssl.cnf'`.)*
GitHub Actions workflows [`.github/workflows/security-sdlc.yml`](../.github/workflows/security-sdlc.yml) and [`docker-publish.yml`](../.github/workflows/docker-publish.yml) run PHPStan Level 6, Semgrep, CodeQL, Gitleaks, Trivy, SBOM generation, and Cosign signing on every push/PR.
