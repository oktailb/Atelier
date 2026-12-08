# 📖 Portail de Documentation / Documentation Hub — Atelier by GallusTech

Bienvenue dans la documentation complète d'**Atelier by GallusTech** (disponible intégralement en **Français** et en **Anglais**).  
Welcome to the complete documentation for **Atelier by GallusTech** (fully available in **French** and **English**).

---

## 🧭 Navigation par Profil / Browse by Role

| Domaine / Area | 🇫🇷 Français | 🇬🇧 English | Contenu Clé / Key Topics |
|---|---|---|---|
| **🏠 Vue d'ensemble & Démarrage** | [`README.md`](README.md) | [`README.en.md`](README.en.md) | Présentation globale, installation Docker/PHP, aperçu des apps et tests. |
| **👤 Guide Utilisateur / User Guide** | [`docs/user-guide.md`](docs/user-guide.md) | [`docs/user-guide.en.md`](docs/user-guide.en.md) | Bureau WebOS, Explorateur, Time Machine, Calendrier, Compagnon IA, Partages `/s/` & Galeries Client, Coffre E2EE & `#k=`, WebDAV, RGPD. |
| **⚙️ Guide Administrateur / Admin Guide** | [`docs/admin-guide.md`](docs/admin-guide.md) | [`docs/admin-guide.en.md`](docs/admin-guide.en.md) | Comptes/RBAC 3 niveaux, 2FA/Passkeys/OIDC, **Marque Blanche**, 10 connecteurs Cloud/SFTP/Git & Importateurs, Packages, Santé Prod/Maintenance/Migrations v14, Worker, Docker & Backups. |
| **🛠️ Guide Développeur / Developer Guide** | [`docs/developer-guide.md`](docs/developer-guide.md) | [`docs/developer-guide.en.md`](docs/developer-guide.en.md) | Architecture Micro-Kernel + Userland, 11 endpoints HTTP, `ActionRouter`, `AtelierStore` (SQLite WAL/JSON), `WebOSApp`, `SyscallClient`, contrat Compagnon IA, E2EE API, règles strictes & tests. |
| **🛡️ Cybersécurité & Conformité / Cybersecurity** | [`docs/security.md`](docs/security.md) | [`docs/security.en.md`](docs/security.en.md) | Modèle Zero-Knowledge Post-Quantique (CNSA 2.0 / FIPS 203 ML-KEM-1024), partage `#k=`, durcissement noyau (CSP Nonce, KMS/HSM, Audit SHA-384, SIEM WORM, GPU TEE), CI/CD DevSecOps & trajectoire PASSI/CSPN/SecNumCloud. |

### 📎 Références Complémentaires / Additional References
- 🏗️ **[Architecture Système (FR)](docs/architecture.md)** — Micro-Kernel PHP, VFS, `PluginDiscovery`, séparation `config/` vs `storage/`.
- 🧩 **[Kit Création d'Applications (FR)](docs/apps-guide.md)** — Guide pas-à-pas `manifest.json`, `WebOSApp`, `WebOSToolkit`, `apps/template-app/`.
- 🔒 **[Extensions & Dépôts Privés (FR)](docs/private-extensions.md)** — Intégration de modules métier privés hors core.
- 🏛️ **[Formal Threat Model (EN)](docs/threat-model.md)** — Analyse STRIDE formelle, périmètre TOE, inventaire cryptographique et paliers de certification.
- 📋 **[Security Policy & CVD (EN)](SECURITY.md)** — Politique de divulgation coordonnée de vulnérabilités et SLA.
- 🧪 **[Suite de Tests (FR)](tests/README.md)** — Exécution et périmètre de `php tests/run_tests.php`.

---

![Architecture Atelier by GallusTech](docs/assets/architecture.svg)

## 📊 Schémas d'Architecture Vectoriels (SVG)

| Schéma SVG | Document Associé | Sujet Illustré |
|---|---|---|
| [**`architecture.svg`**](docs/assets/architecture.svg) | [`docs/architecture.md`](docs/architecture.md) / [`docs/developer-guide.md`](docs/developer-guide.md) | Découplage Micro-Kernel PHP vs Userland JS (Desktop, WindowManager, Syscalls). |
| [**`vfs-media-pipeline.svg`**](docs/assets/vfs-media-pipeline.svg) | [`docs/architecture.md`](docs/architecture.md) | Pipeline VFS, cache `storage/.thumbnails`, workers GD/FFmpeg, flux inline vs direct. |
| [**`security-flow.svg`**](docs/assets/security-flow.svg) | [`docs/security.md`](docs/security.md) / [`docs/security.en.md`](docs/security.en.md) | Passerelle de sécurité, validation CSRF/SSRF, contrôle d'accès et distribution média. |
| [**`app-lifecycle.svg`**](docs/assets/app-lifecycle.svg) | [`docs/apps-guide.md`](docs/apps-guide.md) / [`docs/developer-guide.md`](docs/developer-guide.md) | Cycle de vie d'une application : découverte, chargement, instanciation, montage UI, nettoyage mémoire. |
| [**`private-plugins.svg`**](docs/assets/private-plugins.svg) | [`docs/private-extensions.md`](docs/private-extensions.md) | Stratégie multi-dépôts, isolation des secrets et modules métier privés. |
