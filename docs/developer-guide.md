# 🛠️ Guide Développeur — Atelier by GallusTech

> 🇫🇷 **Français** | [🇬🇧 English](developer-guide.en.md) | [🏠 README](../README.md) | [📖 Portail Doc](../DOCUMENTATION.md)

Ce guide technique de référence couvre l'architecture Micro-Kernel + Userland d'**Atelier by GallusTech**, le développement d'applications natives et d'extensions backend, l'intégration **Compagnon-First** et **E2EE**, l'ajout de connecteurs de stockage, les règles strictes du dépôt et la suite de tests automatisés.

> 📌 **Compléments** : [`docs/architecture.md`](architecture.md) (schémas SVG), [`docs/apps-guide.md`](apps-guide.md) (référence détaillée `WebOSToolkit`), [`docs/private-extensions.md`](private-extensions.md) (modules privés) et [`apps/template-app/`](../apps/template-app/) (gabarit complet prêt à cloner).

---

## 1. Architecture Micro-Kernel PHP + Userland Vanilla JS

![Architecture Modulaire Atelier by GallusTech](assets/architecture.svg)

### 1.1 Structure du dépôt
```text
├── index.php                       # Shell HTML WebOS (+ routage /s/<token> galerie -> delivery.php)
├── config/                         # Configuration statique admin (config.php, security.php, mime_types.php, themes.php)
├── storage/                        # Données runtime (atelier.sqlite, media/, users/, branding/, backups/, versions/, trash/)
├── locales/{fr,en,ja}.json         # Locales cœur WebOS/shell uniquement
├── system/
│   ├── boot/                       # Bootstrap BIOS + autoloader PSR-4 (Atelier\Kernel\*)
│   ├── endpoints/                  # 11 points d'entrée HTTP (seule couche exposée)
│   ├── kernel/                     # Noyau PHP pur (Actions/, Auth/, Config/, Data/, FS/, Media/, Ops/, Security/, Storage/, ...)
│   └── userland/                   # Runtime JS Vanilla (core/, services/, crypto/, desktop/, delivery/, i18n/, theme/, ui/)
├── apps/                           # Applications natives auto-découvertes (PluginDiscovery) + apps/external/ (WASM)
├── bin/                            # CLI : worker.php, set_admin_password.php, generate_sbom.php
└── tests/                          # Suites PHP + Node.js sans framework externe
```

### 1.2 Les 11 Points d'Entrée HTTP (`system/endpoints/`)
| Endpoint | Route publique | Rôle & Garde-fous |
|---|---|---|
| `api.php` | `api.php` | Passerelle Syscall unique (`ActionRouter`), CSRF global sur `MUTATING_ACTIONS`, mode Maintenance, routage `manifest.backend`. |
| `thumb.php` | `thumb.php` | Miniatures GD/FFmpeg + streaming inline (`raw=1`) vs téléchargement (`download=1`), garde `403 X-Atelier-E2EE: locked`. |
| `delivery.php` | `delivery.php`, `/s/<token>` | Portail autonome **Galerie de Livraison Client** (filigrane GD, HD `403`, proofing) & flux `asset=raw` pour partages E2EE `#k=`. |
| `branding_asset.php` | `branding_asset.php` | Logo et favicon Marque Blanche (ETag, `nosniff`, CSP SVG sandboxée). |
| `archive.php` | `archive.php` | Export d'archives ZIP/TAR en streaming. |
| `dav.php` | `/dav/*` | Passerelle WebDAV RFC 4918 (*App Passwords*, `/dav/home` bloqué `403` en E2EE). |
| `export.php` | `/e/<token>` | Téléchargement & confirmation `SHA-256` d'export RGPD. |
| `calendar_public.php` | `/book/<token>`, `/cal/<token>.ics` | Réservation publique & flux iCalendar lecture seule. |
| `avatar.php` | `avatar.php` | Avatars utilisateurs validés PNG/JPEG/WebP (anti-SVG). |
| `webapp.php` | `webapp.php` | Distribution isolée d'apps externes (support `external_apps_origin`). |
| `setup.php` | `/setup` | Assistant d'installation (auto-verrouillé `403` dès qu'un admin existe). |

### 1.3 Persistance Dual-Driver (`AtelierStore`) & Migrations
- `AtelierStore::forRoot($projectRoot)` instancie automatiquement `SqliteStoreDriver` (`storage/atelier.sqlite` en mode **WAL**) ou `JsonStoreDriver` (`storage/atelier_db/`) si `PDO_SQLITE` est absent.
- **Toute évolution de schéma** (actuellement **v14**) doit être ajoutée simultanément dans :
  1. [`SqliteStoreDriver.php`](../system/kernel/Data/SqliteStoreDriver.php) (bloc transactionnel idempotent + `schema_migrations` + `storage_meta`),
  2. [`JsonStoreDriver.php`](../system/kernel/Data/JsonStoreDriver.php) (`ALLOWED_TABLES` si nouvelle table),
  3. [`MaintenanceAndMigrationService.php`](../system/kernel/Ops/MaintenanceAndMigrationService.php) (`TARGET_SCHEMA_VERSION` et `MIGRATION_CATALOG`).

---

## 2. Règles d'Ingénierie Impératives (CI & Revue)

Ces invariants (définis dans [`.agents/AGENTS.md`](../.agents/AGENTS.md) et vérifiés par `tests/test_js_runtime.mjs` + `Semgrep` + `PHPStan`) sont **obligatoires** :

1. **Zéro `fetch()` brut côté client** : passez toujours par `this.api` / `window.sys.api` (`SyscallClient` : `get`, `post`, `upload`, `uploadChunked`, `getText`, `getArrayBuffer`). Cela garantit le CSRF automatique, la resynchronisation de session et le respect de `document.baseURI` (routes `/s/<token>`).
2. **i18n strict (zéro fallback hardcodé & parité FR/EN/JA)** :
   - N'écrivez **jamais** `this.t('cle') || 'Texte en dur'`. Appelez `this.t('cle', params)` directement.
   - Les clés propres à une application vivent **exclusivement** dans `apps/<app>/locales/{fr,en,ja}.json` (jamais dans les fichiers racine `locales/`, réservés au shell WebOS). Les 3 fichiers `fr`, `en`, `ja` doivent avoir exactement les mêmes clés.
3. **Tokens CSS réels uniquement** : utilisez exclusivement les tokens définis dans [`config/themes.php`](../config/themes.php) (`--window-bg`, `--bg-main`, `--bg-card`, `--header-bg`, `--menu-bar-bg`, `--sidebar-bg`, `--text-main`, `--text-muted`, `--border-color`, `--border-color-hover`, `--accent-primary`). Interdiction absolue de variables inexistantes (ex. `--bg-panel`) ou de couleurs codées en dur cassant les thèmes clair/sombre.
4. **CSP Nonce Stricte** : aucun attribut inline `onclick=`/`onerror=`/`onload=` dans le HTML généré ; utilisez `addEventListener()`.
5. **Zéro dépendance externe obligatoire & Anti-SSRF** : PHP 7.4+/8.x pur (zéro `vendor/`), JS Vanilla pur, et toute requête HTTP sortante PHP passe obligatoirement par `UrlValidator::validateExternalUrl()` avec *DNS pinning* `CURLOPT_RESOLVE`.
6. **Iso-Fonctionnalité** : tout refactoring doit préserver 100 % des raccourcis, fonctionnalités et tests existants.

---

## 3. Développer une Application Native (`apps/<id>/`)

### 3.1 `manifest.json` & Backend sécurisé
```json
{
  "id": "mon-app",
  "name": "Mon App",
  "version": "1.0.0",
  "icon": "⚡",
  "category": "utilities",
  "enabled_by_default": true,
  "extensions": ["txt"],
  "scripts": ["engine.js"],
  "entry": { "js": "app.js", "css": "style.css" },
  "backend": {
    "controller": "backend/MonAppActions.php",
    "class": "MonAppActions",
    "actions": {
      "mon_app_read": { "mutating": false },
      "mon_app_save": { "mutating": true }
    }
  }
}
```
> **Sécurité backend** : tout accès HTTP direct à `apps/**/*.php` est bloqué en `403`. Les actions déclarées dans `manifest.backend` sont routées par `ActionRouter` via `system/endpoints/api.php`, avec vérification CSRF automatique pour toute action `"mutating": true`. Les données dynamiques s'écrivent uniquement sous `storage/` (jamais dans `config/`).

### 3.2 Classe `WebOSApp` & Contrat Compagnon-First
```javascript
class MonApp extends window.sys.App {
  constructor() {
    super({ id: 'mon-app', title: 'apps.mon-app.title', icon: '⚡', width: 820, height: 560 });
  }
  onInit() { this.subscribe('theme:changed', () => this.render()); }
  renderContent() { return `<div style="background:var(--bg-card);color:var(--text-main);">${this.t('mon_app.hello')}</div>`; }

  // Contrat Agent IA Compagnon-First :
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
window.sys.appManager.register(new MonApp());
```
- **Sécurité IA** : encapsulez tout contenu non fiable injecté dans un prompt (fichiers, événements calendrier, messages) dans des balises explicites (`[UNTRUSTED_FILE_CONTENT]`, `[UNTRUSTED_CALENDAR_EVENTS]`) et classez toute écriture en `risk: 'mutate'` ou `'mutate_fs'` pour imposer la confirmation *Human-in-the-Loop*.

---

## 4. Intégrer le Chiffrement E2EE (`window.sys.e2ee`)

Pour rendre une application 100 % compatible avec les comptes E2EE sans gérer manuellement la cryptographie :
- **Lecture média** : `const url = await window.sys.e2ee.fetchFileBlobUrl(relPath, fallbackUrl)` (déchiffre l'enveloppe `ATE2` en RAM si nécessaire et retourne une URL `blob:` révocable).
- **Lecture / Écriture texte** : `fetchTextFile(relPath, url)` et `saveTextFile(relPath, content)`.
- **Téléchargement déchiffré** : `downloadFile(relPath, url, filename)`.
- **Partages Zero-Knowledge `#k=`** : `createShareKeyringForPath(relPath)` + `window.AtelierE2ee.openZeroKnowledgeShareKeyring()` / `decryptFileBytesWithDek()`.

---

## 5. Ajouter un Connecteur de Stockage (`StorageDriverInterface`)

Tout nouveau volume cloud implémente [`system/kernel/Storage/StorageDriverInterface.php`](../system/kernel/Storage/StorageDriverInterface.php) :
- Méthodes clés : `testConnection()`, `listDir(string $relPath = ''): array` (retournant `['directories' => [...], 'files' => [...]]`), `stat()`, `getContent()`, `streamToOutput()`, `putContent(string $relPath, string $content, string $mime = 'application/octet-stream')`, `putFile()`, `mkdir()`, `delete()`, `rename()`.
- Enregistrez le driver dans [`ExternalMountManager.php`](../system/kernel/Storage/ExternalMountManager.php), chiffrez tous les secrets via [`CredentialVault.php`](../system/kernel/Storage/CredentialVault.php) et validez toute URL externe via `UrlValidator::validateExternalUrl()`.

---

## 6. Applications Web / WASM Externes (`WebAppHost`)

Les apps HTML5/WASM déployées dans `apps/external/<id>/` communiquent avec Atelier via :
- **Pont VFS Bidirectionnel (`WebAppVfsBridge`)** : lancement avec `?host=parent`, ouverture/sauvegarde directe dans le VFS Atelier (y compris E2EE).
- **Pont Agent IA (`WebAppAgentBridge` / `craft-web-api`)** : expose `commands()`, `docInspect()`, `execute()` au Compagnon IA via `postMessage` vérifié par origine et `source`.
- **Isolation SOP** : en production durcie, servez `apps/external/` sur un domaine distinct via `external_apps_origin`.

---

## 7. Tests Automatisés, Analyse Statique & SBOM

```bash
# 1. Suite complète (Sécurité PHP + Fonctionnel PHP + Runtime JS Iso-Fonctionnel)
php tests/run_tests.php

# 2. Tests individuels
php tests/SecurityUnitTest.php      # 429+ assertions sécurité, E2EE, RBAC, Phase B/D/H/I/J
php tests/GeneralUnitTest.php       # 314 assertions fonctionnelles
node tests/test_js_runtime.mjs      # 418 assertions JS runtime, WebCrypto ML-KEM/ATE2/#k= & parité FR/EN/JA

# 3. Analyse statique & SBOM
phpstan analyse --configuration=phpstan.neon --memory-limit=512M
php bin/generate_sbom.php
```
*(Sous Windows, si OpenSSL CLI nécessite la config locale pour WebAuthn : `$env:OPENSSL_CONF = 'C:\php\extras\ssl\openssl.cnf'`.)*
Les workflows CI [`.github/workflows/security-sdlc.yml`](../.github/workflows/security-sdlc.yml) et [`docker-publish.yml`](../.github/workflows/docker-publish.yml) exécutent PHPStan Niveau 6, Semgrep, CodeQL, Gitleaks, Trivy et la signature Cosign sur chaque push/PR.
