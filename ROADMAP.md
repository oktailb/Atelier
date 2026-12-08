# 🗺️ Atelier by GallusTech — Feuille de Route Technique (`ROADMAP.md`)

Ce document recense exclusivement les **chantiers techniques et produit restant à réaliser** pour **Atelier by GallusTech**. Tout ce qui est livré est synthétisé dans la section 1 ; les détails sécurité/crypto livrés vivent dans [`SECURITY.md`](SECURITY.md) et [`docs/threat-model.md`](docs/threat-model.md).

> 📌 **Documents complémentaires** :
> - [`BUSINESS.md`](BUSINESS.md) : vision produit, positionnement marketing, modèles économiques (Open-Core / SaaS / B2B), Go-To-Market et risques.
> - [`TODO.md`](TODO.md) : backlog produit détaillé des nouvelles applications natives (`FEAT-*`).

---

## 1. Socle Déjà Livré *(Résumé)*

Les fondations cloud, sécurité, IA, Explorateur, productivité, cycle de vie prod et cybersécurité post-quantique sont en production et validées en CI (`php tests/run_tests.php` SQLite + `node tests/test_js_runtime.mjs` **415/415**, PHPStan niveau 6 **0 erreur**, Semgrep **0 alerte bloquante**, CodeQL, SBOM CycloneDX/SPDX et images Docker signées Cosign/SLSA, incluant la remédiation complète des audits `SEC-AUD-01..27` et `AUD-J-01..23`) :

| Phase | Périmètre livré | Statut |
|---|---|:---:|
| **Phase A** | Multi-utilisateurs SQLite WAL / JSON, RBAC 3 niveaux, inscription autonome, SMTP natif, 2FA TOTP + QR SVG local, OIDC PKCE, liens `/s/<token>`, quotas, sessions actives, export/suppression RGPD (`/e/<token>`). | ✅ |
| **Phase B (complet)** | `StorageDriver` unifié `ext://` (Local, WebDAV, S3/R2/GCS HMAC SigV4, Azure Blob SharedKey/SAS, Google Drive + `drive.file`, Dropbox API v2 PKCE, OneDrive/SharePoint Graph PKCE, Git distant GitHub/GitLab/Gitea, FTPS/FTP natif `ext-ftp`, SFTP natif `ext-ssh2` + épinglage SHA-256), importateur offline **Google Takeout / Meta / Apple** (`ArchiveImportService`), **Google Photos Picker API** (`GooglePickerService`), `CredentialVault` v3 AES-256-GCM/libsodium fail-closed, uploads chunked résumables, Corbeille 30j, versioning CAS, index SQLite incrémental. | ✅ |
| **Phase C** | Passerelle WebDAV `/dav/` (App Passwords + pré-auth `PUT`), worker asynchrone (`bin/worker.php`), sauvegardes d'instance ZIP + SHA-256, Docker Compose (PHP-FPM/Nginx/Supervisor/FFmpeg + `libsodium`), assistant `/setup`, PWA. | ✅ |
| **Phase D (Lots 1–2)** | Pont natif `?host=parent` + Synthétiseur v2 (`apps/external/`, distinction manifests W3C PWA vs natifs Atelier), pont VFS bidirectionnel `WebAppVfsBridge`, déploiement admin ZIP/URL anti-SSRF, veille SemVer GitHub avec validation admin, associations par défaut par utilisateur. | ✅ |
| **Phase E (Lots 1–4)** | Agent IA Universel **Compagnon** (`Ctrl+K`, multi-LLM OpenAI/Anthropic/Gemini/Ollama, FinOps BYOK + Quotas/Modèles SVG, Human-in-the-Loop, `WebAppAgentBridge` `craft-web-api` + `webos:agent-*`, contrat `WebOSApp`). | ✅ |
| **Phase G (Lots 1–6)** | Refonte complète de l'**Explorateur** : architecture modulaire, 3 profils (Pro Liste / Vignettes / Multimédia) avec héritage par dossier, onglets, sidebar arborescente, Double Volet `F3`, transferts chunked/dossiers, Inspecteur 3 onglets, Corbeille inline, Quick Look `Espace`, recherche multi-critères SQLite & 9 outils IA. | ✅ |
| **Phase H (Lots 1–5)** | Hub IA multi-fenêtres & contexte attaché `@fichier`/`@fenêtre`, Workflow Studio (`AutomationEngine` + `on_file_saved`), Time Machine CAS SHA-256 (30 révisions + snapshots + diff visuel texte/image), Palette `Ctrl+Shift+P`, Modèles `.templates/`, Soft-Lock & présence légère, Pomodoro/Ambiance Web Audio & Compagnon v2 (Vision VFS, Mémoire active, Sandbox JS). | ✅ |
| **Phase I (Lots 0–3)** | Standard *Compagnon-First* sur toutes les apps natives (Lot 0.A–D), veille & mise à jour 1-clic Git/Docker + rollback (Lot 1), gestionnaire de packages unifié + catalogues signés `ECDSA P-384/P-521` & `Ed25519` + compatibilité WASM/Pyodide (Lot 2), migrations de schéma v8–v12 avec rollback snapshot, mode maintenance HTTP 503, santé prod & alertes Ops Email/Webhook HMAC (Lot 3). | ✅ |
| **Phase J (Lots 1–4, socle logiciel)** | Politique binaire d'instance WebDAV vs E2EE Zero-Knowledge Post-Quantique Niveau 5 (`ML-KEM-1024` FIPS 203 + `P-384/P-521` + `VaultRootKey` v2, zéro courbe ≤ 256 bits), cloisonnement physique miniatures, manifestes chiffrés opaques `e2ee_<uuid>.ate2` + padding `64K`/`pow2`, cache miniatures & recherche chiffrés IndexedDB (Explorer + Palette), politique Compagnon IA E2EE 3 niveaux + attestation distante GPU TEE (`TeeAttestationService` NRAS/SEV-SNP/TDX ≥ 384 bits), Passkeys FIDO2 au login, CSP stricte à nonce (zéro `on*=` inline), isolation SOP `external_apps_origin`, KMS/HSM keyring, Audit chaîné SHA-384 + SIEM asynchrone, Conformité/SBOM CycloneDX+SPDX, CI SAST (`phpstan.neon` L6 / Semgrep / CodeQL) & Cosign/SLSA épinglée par SHA. | ✅ |

---

## 2. Architecture Cible Cloud (Vue d'Ensemble)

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

## 3. Chantiers Restants

### 🟧 Phase D *(Fin)* — Galeries de Livraison Client & Marque Blanche
*Objectif : livrer les deux fonctionnalités commerciales à forte valeur perçue pour photographes, créatifs et studios B2B.*

- [ ] **Mode « Galerie de Livraison Client »** *(effort `M`)* :
  - Présentation épurée sans barre WebOS complexe sur les liens partagés `/s/<token>` : choix de mise en page (Mosaïque / Polaroid / Cinéma).
  - **Filigrane dynamique** sur les aperçus (protégeant les originaux HD avant validation/paiement).
  - Système de **sélection / favoris client** (*proofing*), commentaires horodatés et téléchargement sélectif ZIP HD.
- [ ] **Marque Blanche (*White-Label*) complète** *(effort `S–M`)* :
  - Personnalisation par instance/organisation : nom de marque, logo, favicon, domaine personnalisé (`cloud.monstudio.fr`), palette de couleurs, page de connexion et mentions légales.

---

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

## 4. Ordre de Priorité Recommandé *(Chantiers Restants)*

1. **Phase D (fin)** : Galeries de Livraison Client (proofing, filigrane, sélection, ZIP HD) + Marque Blanche *(effort `M` — différenciateur commercial immédiat)*.
2. **Backlog Produit Haute Priorité ([`TODO.md`](TODO.md))** : nouvelles apps natives *Compagnon-First* (`FEAT-13` Sondages `/f/<token>`, `FEAT-15` Kanban/Tâches, `FEAT-16` Notes/Wiki, `FEAT-22` Timeline Photos, `FEAT-19` Visio WebRTC P2P).
3. **Phase F** : Démo live publique + Control Plane SaaS (« Atelier Cloud ») en silos isolés *(effort `L` — monétisation récurrente)*.
4. **Certifications Externes (Opérateur)** : audit indépendant **PASSI**, puis trajectoire **ISO 27001 / CSPN / SecNumCloud**.
