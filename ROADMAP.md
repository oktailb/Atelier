# 🗺️ Atelier by GallusTech — Feuille de Route Technique (`ROADMAP.md`)

Ce document recense exclusivement les **chantiers techniques et produit restant à réaliser** pour **Atelier by GallusTech**. Tout ce qui est livré est synthétisé dans la section 1 ; les détails sécurité/crypto livrés vivent dans [`SECURITY.md`](SECURITY.md) et [`docs/threat-model.md`](docs/threat-model.md).

> 📌 **Documents complémentaires** :
> - [`BUSINESS.md`](BUSINESS.md) : vision produit, positionnement marketing, modèles économiques (Open-Core / SaaS / B2B), Go-To-Market et risques.
> - [`TODO.md`](TODO.md) : backlog produit détaillé des nouvelles applications natives (`FEAT-*`).

---

## 1. Architecture Cible Cloud (Vue d'Ensemble)

```mermaid
flowchart TB
    Client["Navigateur WebOS (Desktop, Apps Natives, Apps WASM + VFS Bridge)"]
    OSClient["Clients OS Natifs (Windows/macOS/Linux/Mobile via WebDAV)"]

    subgraph Edge["Passerelle & Sécurité (Nginx / Traefik / TLS 1.3 PQ)"]
        Proxy["Reverse Proxy + Rate Limit + CSP Nonce + SSL"]
    end

    subgraph Kernel["Noyau PHP Atelier by GallusTech (TOE)"]
        Auth["Auth & RBAC (Users, Groups, 2FA, FIDO2, OIDC, Share Links)"]
        Api["API Gateway + AppEndpoint + ActionRouter"]
        AiGw["AI Gateway (Multi-LLM Proxy, Politique E2EE 3 niveaux, TEE, Anti-SSRF)"]
        WebDav["Passerelle WebDAV"]
        Vfs["Couche VFS Unifiée (Quotas, Trash, CAS, ACL, Coffre E2EE)"]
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

## 2. Chantiers Restants

### 🟥 Phase F — Infrastructure SaaS Hébergée (« Atelier Cloud »)
*Objectif : proposer un service hébergé clé en main, rentable dès les premiers clients et sécurisé par isolation stricte (voir [`BUSINESS.md`](BUSINESS.md) pour la tarification et le Go-To-Market).*

- [ ] **Architecture « Silo par Client »** :
  - Chaque client/studio dispose de **son propre micro-conteneur isolé + sa base SQLite dédiée + son préfixe/bucket S3/R2 dédié** (Docker / Coolify / Nomad + Traefik TLS automatique) pour une isolation maximale et une migration/résiliation triviale.
- [ ] **Portail Client & Facturation (Control Plane)** :
  - Inscription, choix de formule, paiement récurrent (Stripe / Paddle), provisionnement automatique en < 30 secondes, gestion du domaine personnalisé et suivi de consommation de stockage.
- [ ] **Souveraineté & Coffre-fort E2EE** :
  - Hébergement 100 % européen (Hetzner / Scaleway / OVH / Outscale SecNumCloud + Object Storage EU), TLS 1.3 hybride PQ et intégration directe du **Coffre E2EE Zero-Knowledge Post-Quantique** livré en Phase J.

---

### 🏛️ Phase J *(Suite Opérateur & Extensions Optionnelles)* — Certifications Externes & Durcissement Avancé
*Le socle logiciel Phase J (Lots 1–4 + remédiation `AUD-J-01..23`) est terminé ; restent les jalons d'évaluation externe côté opérateur et quelques extensions optionnelles long terme.*

- [ ] **Trajectoire d'Audits & Certifications Externes (Opérateur)** — appuyée sur le dossier de preuves scellé `ComplianceService` et la CI SAST/SBOM/Cosign :
  1. **Palier 1 — Hygiène & Entreprise** : Audit indépendant **PASSI** (qualifié ANSSI : pentest boîte grise + revue de code + architecture), **ISO/IEC 27001** (SMSI), **HDS** et **SOC 2 Type II**.
  2. **Palier 2 — Certification Produit Logiciel** : **CSPN (ANSSI)** sur la *TOE* (*Noyau + Coffre E2EE*), **Critères Communs / EUCC** (ISO/IEC 15408) et **FIPS 140-3** (OpenSSL FIPS provider).
  3. **Palier 3 — Souveraineté Étatique** : **SecNumCloud 3.2 (ANSSI)** / **BSI C5** / **EUCS** et qualification **Diffusion Restreinte (DR)**.
- [ ] **Extensions Cryptographiques Optionnelles *(long terme)*** :
  - Atténuation TOFU Web E2EE : extension navigateur de vérification d'empreinte (*Code Verify*) ou **client léger encapsulé signé** (Tauri / PWA vérifiée) contrôlant le hash du frontend avant déverrouillage.
  - Intégration optionnelle de primitives WASM formellement vérifiées (`libcrux`) pour `ML-KEM-1024`, signatures hybrides `ML-DSA-87` / `SLH-DSA-256` et `Trusted Types` DOM strict.
  - Inférence LLM 100 % navigateur via **WebGPU** *(option secondaire, complémentaire aux modes IA Souveraine LAN / TEE et hybride déjà livrés)*.

---

### 🛡️ Chantier Sécurité & Ingénierie — Garde-Fous Structurels *(Post-Audit 2026)*
*Objectif : empêcher structurellement la réapparition des classes de vulnérabilités identifiées lors de l'audit 2026 (`SEC-2026-C01..C07`, `H01..H16`) via l'architecture, l'outillage CI/SAST, les tests adversariaux et la méthode.*

#### 1. Architecture (*Secure by Construction*)
- [ ] **ACL centralisée & *deny-by-default* dans `ActionRouter`** : déclarer explicitement pour chaque action le rôle minimal requis (`public`, `user`, `admin`, `superadmin`) et l'exigence CSRF directement dans `system/kernel/Actions/ActionRouter.php`, vérifiés avant tout contrôleur.
- [ ] **Déclaration obligatoire de portée E2EE dans `AgentToolRegistry`** : exiger sur chaque outil IA enregistré une propriété `e2eeScope` (`none` | `path_args` | `active_window` | `blocked_in_cloud`) avec refus par défaut (*fail-closed*) en cas d'omission.
- [ ] **Source unique de vérité (Single Source of Truth) sur les invariants critiques** :
  - `AuthManager::assertCanManageTargetUser()` (protection SuperAdmin centralisée),
  - `TotpService::isActiveForUser($row)` (éliminer toute référence libre à des colonnes DB comme `totp_enabled`),
  - `DotfileManager::isDirAccessible()` / `isDirPrivate()` appelé partout (importateurs cloud, livraisons, partage),
  - `VfsPath::normalize()` exécuté *avant* tout contrôle d'accès,
  - Capacités explicites (`can_read`, `can_list`, `can_upload`, `can_overwrite`) dans `ShareManager` au lieu d'une échelle numérique linéaire.
- [ ] **Zéro post-traitement HTML par regex & encapsulation des secrets JS** : manipuler le DOM (`TEXT_NODE` / `TreeWalker`) après sanitisation (jamais de substitution de marqueurs après DOMPurify), et encapsuler toute clé/session JS sensible dans des champs privés `#field` ou closures.
- [ ] **Isolation stricte des contenus non fiables** : liste blanche MIME + vérification magic bytes sur tous les `Blob`, et exécution des contenus actifs/tiers (apps externes, PDF, SVG, sandbox JS) en origine opaque (`sandbox` sans `allow-same-origin`) ou origine dédiée.

#### 2. Tests & Analyse Statique (CI `security-sdlc.yml`)
- [ ] **Étendre PHPStan niveau 6 (`phpstan.neon`)** : couvrir `system/kernel/Actions`, `system/kernel/AI`, `system/kernel/FS`, `system/kernel/Storage`, `system/endpoints`, `index.php` et `apps/*/backend` avec PHPDoc typés sur les lignes DB critiques.
- [ ] **Ajouter une vérification statique JS sans bundler** : exécuter ESLint (`no-undef`, `no-unused-vars`) ou `tsc --noEmit --allowJs --checkJs` sur `system/userland/` et `apps/` en CI pour éliminer le code mort silencieux (ex. méthodes/propriétés inexistantes).
- [ ] **Ajouter des règles Semgrep maison (`.semgrep/atelier-security.yml`)** :
  - Bloquer `new Blob(..., { type: ... })` hors helper `sanitizeBlobMime`,
  - Bloquer `<object` / `<embed` dans les viewers,
  - Bloquer `allow-same-origin` combiné à `allow-scripts` sur les iframes d'apps externes,
  - Bloquer `ffmpeg`/`ffprobe` sans `-protocol_whitelist file`,
  - Bloquer `ftp_pasv` sans `FTP_USEPASVADDRESS=false` et lectures réseau non bornées dans les drivers externes,
  - Bloquer les accès directs aux colonnes/marqueurs sensibles hors helpers canoniques.
- [ ] **Tests par matrices & tests adversariaux** :
  - **Matrice RBAC automatique** : vérifier que 100 % des actions `ActionRouter` refusent les rôles inférieurs (échec immédiat si une nouvelle action n'est pas classée),
  - **Test d'inventaire des outils IA** : vérifier que 100 % des outils enregistrés dans `AgentToolRegistry` passent un test comportemental sous `blockE2eeContext: true`,
  - **Tests négatifs systématiques** (contournements réels : `""`, `..`, `~/`, `.private`, MIME falsifié, bascule de modèle) au lieu de simples vérifications `includes(...)`,
  - **Mini-suite Playwright en CI** (5–10 scénarios navigateur réel : CSP, `blob:` XSS, Markdown/LaTeX, SVG, sandbox iframe).

#### 3. Méthode & Discipline Projet
- [ ] **Inscrire les invariants sécurité dans `.agents/AGENTS.md`** : codifier les règles ci-dessus au même niveau contraignant que les règles i18n, `fetch()` et tokens CSS.
- [ ] **Revue « Red Team » systématique en fin de feature** : checklist fixe en 5 points avant clôture (RBAC par rôle, entrées vides/path traversal/MIME, impact E2EE, comportement *fail-closed*, preuves par tests négatifs).
- [ ] **Constantes de schéma & tests sur vraie base SQLite** : centraliser les noms de colonnes/rôles critiques dans des constantes PHP et valider les services critiques contre le schéma SQLite réel.

---

## 3. Ordre de Priorité Recommandé *(Chantiers Restants)*

1. **Remédiation Audit Sécurité 2026 & Garde-Fous Structurels** : finaliser les constats `H01..H16` / `M01..M16` puis ancrer les garde-fous CI/Architecture ci-dessus.
2. **Backlog Produit Haute Priorité ([`TODO.md`](TODO.md))** : nouvelles apps natives *Compagnon-First* (`FEAT-15` Kanban/Tâches, `FEAT-16` Notes/Wiki, `FEAT-22` Timeline Photos, `FEAT-19` Visio WebRTC P2P).
3. **Phase F** : Démo live publique + Control Plane SaaS (« Atelier Cloud ») en silos isolés *(effort `L` — monétisation récurrente)*.
4. **Certifications Externes (Opérateur)** : audit indépendant **PASSI**, puis trajectoire **ISO 27001 / CSPN / SecNumCloud**.
