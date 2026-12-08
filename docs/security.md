# 🛡️ Cybersécurité, Cryptographie Post-Quantique & Conformité — Atelier by GallusTech

> 🇫🇷 **Français** | [🇬🇧 English](security.en.md) | [🏛️ Threat Model (EN)](threat-model.md) | [📋 Security Policy](../SECURITY.md) | [🏠 README](../README.md)

Ce document décrit l'architecture de cybersécurité complète d'**Atelier by GallusTech**, conçue selon le profil **CNSA 2.0 / NIST Niveau 5** : chiffrement de bout en bout Zero-Knowledge post-quantique, partage public Zero-Knowledge `#k=`, durcissement du noyau serveur, chaîne d'audit infalsifiable, IA souveraine attestée GPU TEE, chaîne logicielle DevSecOps et trajectoire de certification (**PASSI / ISO 27001 / CSPN / Common Criteria / SecNumCloud 3.2**).

---

## 1. Principes de Défense en Profondeur & Périmètre TOE

![Flux de Sécurité et Distribution Média](assets/security-flow.svg)

Atelier sépare strictement sa **cible d'évaluation sécurité (TOE — Target of Evaluation)** (Noyau PHP + Auth/RBAC + Coffre E2EE Zero-Knowledge + Durcissement) des applications productives et des applications web/WASM tierces (`apps/external/`) :

1. **CSRF Centralisé** : tout appel mutant (`ActionRouter::MUTATING_ACTIONS` + plugins `manifest.backend` déclarés `mutating: true`) exige un jeton cryptographique de session validé en temps constant (`hash_equals`) via `X-CSRF-Token`.
2. **Isolation VFS & Anti-Directory Traversal** : `PathValidator::canonicalize()` normalise et confine tout chemin dans sa racine autorisée (`storage/media/` ou `storage/users/<login>/`), bloque `..`, octets nuls `\0`, liens symboliques, dotfiles cachés et extensions exécutables ou doubles (`.php`, `.phtml`, `.phar`, `.sh`, `.exe`, `evil.php.jpg`, `.htaccess`, `.user.ini`).
3. **Anti-SSRF Strict avec DNS Pinning (`UrlValidator`)** : toute requête sortante (connecteurs Cloud, OAuth, webhooks, abonnements `.ics`, proxy navigateur, LLM, KMS, SIEM, attestation TEE) résout les IPv4/IPv6 avant connexion, bloque RFC 1918, loopback `127.0.0.0/8`, link-local, métadonnées cloud `169.254.169.254`, IPv4-mapped IPv6 et NAT64, et épingle l'IP validée via `CURLOPT_RESOLVE`.
4. **Sanitisation SVG & Anti-XSS** : `SecurityManager::sanitizeSvgContent()` nettoie tout SVG téléversé (y compris logos Marque Blanche) ; les SVG sont servis avec `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'none'; sandbox;`.
5. **Parité Apache / Nginx** : [`.htaccess`](../.htaccess) et [`docker/nginx.conf`](../docker/nginx.conf) bloquent en HTTP `403` `storage/`, `config/`, `tests/`, `bin/`, `docker/`, `system/kernel/`, `system/boot/`, tous les dotfiles `.*` et tout `.php` sous `apps/`.

---

## 2. Cryptographie Post-Quantique Zero-Knowledge (CNSA 2.0 / Niveau 5)

### 2.1 Politique binaire d'instance (`CryptoPolicyService`)
- **`standard_webdav`** : espaces utilisateurs lisibles par le serveur, montage OS WebDAV `/dav/home`, miniatures GD/FFmpeg et recherche SQLite.
- **`e2ee_encrypted`** : 100 % des espaces personnels (`storage/users/`) chiffrés côté client en enveloppes `ATE2`. Lors de la bascule : sauvegarde automatique pré-E2EE, séparation et purge des miniatures utilisateurs (`storage/.thumbnails/users/`), blocage dur de `/dav/home` (`HTTP 403`) et en-tête `403 X-Atelier-E2EE: locked` sur `thumb.php`.
- La galerie publique (`storage/media/`) reste non chiffrée par conception.

### 2.2 Primitives cryptographiques imposées
Les courbes classiques ≤ 256 bits (`P-256`, `X25519`, `Ed25519`, `RSA-2048`) sont **explicitement interdites** dans le coffre E2EE :
- **Suites Niveau 5 actives** :
  - `p384-mlkem1024-aes256gcm-sha384` *(Hybride ECDH P-384 + FIPS 203 ML-KEM-1024, HKDF-SHA-384, Argon2id)*
  - `p521-mlkem1024-aes256gcm-sha512` *(Hybride ECDH P-521 + FIPS 203 ML-KEM-1024, HKDF-SHA-512)*
  - `mlkem1024-pure-aes256gcm-sha512` *(Post-Quantique pur FIPS 203 ML-KEM-1024 sans ECC)*
- **Implémentation FIPS 203 (`MlKem1024.js`)** : vérification `H(ek)` (§7.3), rejet implicite sans branchement (*branchless implicit rejection*), indirection `VaultRootKey` v2 (clé de secours survivant aux rotations de suite post-quantique) et mise à zéro mémoire (`zeroize()`) au verrouillage et à la fermeture.
- **Enveloppes fichiers `ATE2` & Confidentialité des métadonnées** :
  - Chiffrement par blocs streamés (1–4 Mo) en `AES-256-GCM` avec `DEK` aléatoire 256 bits unique par fichier, AAD authentifiant l'index de bloc et le bloc final.
  - **Padding anti-analyse de taille** (`none`, `block_64k`, `pow2`).
  - **Noms opaques optionnels (`opaque_metadata_manifest`)** : fichiers stockés sous `e2ee_<uuid>.ate2` + manifeste de dossier chiffré `AES-256-GCM`.
  - **Miniatures & index de recherche chiffrés** localement dans `IndexedDB` (clé dérivée par HKDF de `HomeFolderKey`, purgée sur `lock()`).

---

## 3. Partage Public Zero-Knowledge E2EE (`/s/<token>#k=...`) & Livraison Client

### 3.1 Partage Zero-Knowledge par fragment `#k=` (dossiers/fichiers E2EE)
- **Zéro exposition de `homeFolderKey`** : le navigateur du propriétaire lit uniquement les en-têtes `ATE2` (~400 octets/fichier via `crypto_read_ate2_headers`), déroule en RAM la `DEK` propre à chaque fichier partagé (plus son vrai nom et MIME) et scelle ce trousseau en `AES-256-GCM` sous une **clé aléatoire dédiée `shareKey` de 256 bits** (AAD `atelier-e2ee-share-v1|<scope>`).
- **Zéro connaissance serveur** : seul le trousseau chiffré (`share_links.e2ee_keyring`) est stocké côté serveur ; la clé `shareKey` vit uniquement dans le **fragment d'URL `#k=...`** (jamais envoyé en HTTP ni inscrit dans les logs serveur).
- **Déchiffrement & ZIP 100 % navigateur** : le destinataire récupère les blobs chiffrés via `delivery.php?asset=raw`, déchiffre localement via `decryptFileBytesWithDek()` et génère ses archives ZIP 100 % côté client (`buildStoreZip`). La révocation du lien bloque immédiatement l'accès serveur.

### 3.2 Galeries de Livraison Client (dossiers non chiffrés)
- **Fail-closed HD** : lorsque `allow_hd_download = 0`, toute requête `asset=hd` ou `asset=zip` est rejetée en `HTTP 403` (`hd_download_locked`) ; si PHP GD est indisponible alors qu'un filigrane ou un verrou HD est actif, le serveur renvoie `HTTP 503` sans jamais fuiter l'original.
- **Visionnage (`raw=1`) vs Téléchargement (`download=1`)** : contrôle distinct via la matrice RBAC (`can_download_item`, `can_download_archive`).

---

## 4. Durcissement Noyau, KMS/HSM, Audit Chaîné & IA Souveraine

- **Authentification résistante au phishing (WebAuthn FIDO2)** : vérification native `rpIdHash`, origine, challenge et compteur anti-clonage (`signCount`), préférence `ES384`/`ES512` (`webauthn_enforce_p384`) et politique `webauthn_policy` bloquant le repli mot de passe et exigeant `UV`.
- **CSP stricte à `nonce` cryptographique** : modes `legacy`, `report_only` et `enforce` (zéro CDN tiers, zéro `on*=` inline, collecteur `csp_report`), et isolation **Same-Origin Policy** dédiée pour `apps/external/` via `external_apps_origin`.
- **Coffre Secrets Serveur Fail-Closed & KMS/HSM (`CredentialVault`, `KmsConnector`)** : trousseau versionné (`storage/.vault_keyring.json`) en `libsodium XChaCha20-Poly1305` (`v3:sodium:<kid>:`) ou `OpenSSL AES-256-GCM` (`v1:gcm:<kid>:`), rotation de clé maître sans perte, interdiction du repli PHP pur (`fail_closed_crypto`) et connecteurs HashiCorp Vault / PKCS#11 / Cloud KMS.
- **Journal d'Audit Chaîné v2 (`AuditLogger`) & SIEM WORM** : chaque entrée est scellée par chaînage `SHA-384` + `HMAC-SHA-384` continu à travers les rotations (`kid`), vérifiable via `verifyChain()`, avec pseudonymisation optionnelle des chemins/IP en mode E2EE et expédition asynchrone WORM vers SIEM (`CEF`, `JSON`, `OpenTelemetry`).
- **IA Souveraine & Attestation GPU TEE (`TeeAttestationService`)** : 3 politiques E2EE (`sovereign_only` → bloque tout LLM cloud tiers en `403 e2ee_cloud_ai_blocked`, `cloud_no_e2ee_context`, `allow_cloud_with_warning`) + vérification cryptographique de jetons d'attestation distante **RFC 9334 EAT / NVIDIA NRAS / AMD SEV-SNP / Intel TDX** (signature ≥ 384 bits, liaison stricte algorithme↔clé, nonce anti-replay et clé vendeur épinglée).

---

## 5. Chaîne Logicielle DevSecOps, SBOM & Trajectoire de Certification

- **Pipelines CI (`.github/workflows/security-sdlc.yml` & `docker-publish.yml`)** :
  - Suites automatisées (`php tests/run_tests.php` : 429+ assertions Sécurité PHP, 314 Fonctionnel PHP, 418 Runtime JS).
  - **SAST** : `PHPStan` Niveau 6, `Semgrep` (`p/php`, `p/javascript`, `p/owasp-top-ten`), `CodeQL`.
  - **Secrets & Conteneurs** : `Gitleaks`, `Trivy`, génération **SBOM CycloneDX 1.5 & SPDX 2.3** (`php bin/generate_sbom.php`) et signature **Cosign** keyless des images OCI (GitHub Actions épinglées par SHA complet).
- **Dossier de Conformité (`ComplianceService`)** : tableau de bord SuperAdmin et export scellé (JSON/Markdown) couvrant 3 paliers :
  - **Palier 1** : **PASSI (ANSSI)**, **ISO/IEC 27001**, **HDS**, **SOC 2 Type II**.
  - **Palier 2** : **CSPN (ANSSI)**, **Critères Communs / EUCC (ISO/IEC 15408)**, **FIPS 140-3**.
  - **Palier 3** : **SecNumCloud 3.2 (ANSSI)**, **BSI C5**, **EUCS**, **Diffusion Restreinte (DR)**.
- **Divulgation coordonnée de vulnérabilités (CVD)** : voir [`SECURITY.md`](../SECURITY.md) (accusé sous 48h ouvrées, remédiation Critique ≤ 7 jours).
