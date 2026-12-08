# 🛡️ Cybersecurity, Post-Quantum Cryptography & Compliance — Atelier by GallusTech

> [🇫🇷 Français](security.md) | 🇬🇧 **English** | [🏛️ Formal Threat Model](threat-model.md) | [📋 Security Policy](../SECURITY.md) | [🏠 README](../README.en.md)

This document details the comprehensive cybersecurity architecture of **Atelier by GallusTech**, engineered to the **CNSA 2.0 / NIST Level 5** profile: Post-Quantum Zero-Knowledge E2EE, `#k=` Zero-Knowledge public sharing, server kernel hardening, tamper-evident hash-chained auditing, GPU TEE-attested Sovereign AI, DevSecOps supply chain controls, and certification readiness (**PASSI / ISO 27001 / CSPN / Common Criteria / SecNumCloud 3.2**).

---

## 1. Defense-in-Depth & Target of Evaluation (TOE)

![Security & Media Distribution Flow](assets/security-flow.svg)

Atelier isolates its security-critical **Target of Evaluation (TOE)** (PHP Kernel + Auth/RBAC + Zero-Knowledge E2EE Vault + Hardening) from userland productivity apps and third-party HTML5/WASM applications (`apps/external/`):

1. **Centralized CSRF Enforcement**: Every mutating endpoint (`ActionRouter::MUTATING_ACTIONS` + `manifest.backend` actions flagged `mutating: true`) requires a session-bound cryptographic token validated in constant time (`hash_equals`) via `X-CSRF-Token`.
2. **VFS Sandboxing & Anti-Traversal**: `PathValidator::canonicalize()` confines all paths strictly inside their authorized root (`storage/media/` or `storage/users/<login>/`), blocking `..`, null bytes `\0`, symlinks, dotfiles, and dangerous or double extensions (`.php`, `.phtml`, `.phar`, `.sh`, `.exe`, `evil.php.jpg`, `.htaccess`, `.user.ini`).
3. **DNS-Pinned Anti-SSRF (`UrlValidator`)**: All outbound server HTTP requests (cloud drivers, OAuth, webhooks, `.ics` feeds, browser proxy, LLMs, KMS, SIEM, TEE attestation) resolve IPv4/IPv6 prior to connection, block RFC 1918, loopback `127.0.0.0/8`, link-local, cloud metadata `169.254.169.254`, IPv4-mapped IPv6, and NAT64, and pin the validated IP via `CURLOPT_RESOLVE`.
4. **SVG Sanitization & Anti-XSS**: `SecurityManager::sanitizeSvgContent()` strips scripts, foreignObjects, and inline handlers from uploaded SVGs (including White-Label logos); SVGs are served with `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'none'; sandbox;`.
5. **Apache / Nginx Parity**: [`.htaccess`](../.htaccess) and [`docker/nginx.conf`](../docker/nginx.conf) both enforce HTTP `403` on `storage/`, `config/`, `tests/`, `bin/`, `docker/`, `system/kernel/`, `system/boot/`, all dotfiles `.*`, and any `.php` inside `apps/`.

---

## 2. Post-Quantum Zero-Knowledge E2EE (CNSA 2.0 / Level 5)

### 2.1 Binary Instance Storage Policy (`CryptoPolicyService`)
- **`standard_webdav`**: Server-readable user spaces, native OS WebDAV `/dav/home`, GD/FFmpeg thumbnails, and SQLite search.
- **`e2ee_encrypted`**: 100% of user spaces (`storage/users/`) encrypted client-side in `ATE2` envelopes. On transition: automatic pre-E2EE backup, physical separation and purge of plaintext user thumbnails (`storage/.thumbnails/users/`), hard-blocking of `/dav/home` (`HTTP 403`), and `403 X-Atelier-E2EE: locked` on `thumb.php`.
- The shared public gallery (`storage/media/`) always remains unencrypted by design.

### 2.2 Mandatory Cryptographic Primitives
Weak legacy curves ≤ 256 bits (`P-256`, `X25519`, `Ed25519`, `RSA-2048`) are **explicitly rejected** for E2EE vaults:
- **Active NIST Level-5 Suites**:
  - `p384-mlkem1024-aes256gcm-sha384` *(Hybrid ECDH P-384 + FIPS 203 ML-KEM-1024, HKDF-SHA-384, Argon2id)*
  - `p521-mlkem1024-aes256gcm-sha512` *(Hybrid ECDH P-521 + FIPS 203 ML-KEM-1024, HKDF-SHA-512)*
  - `mlkem1024-pure-aes256gcm-sha512` *(Pure Post-Quantum FIPS 203 ML-KEM-1024, zero ECC)*
- **FIPS 203 Implementation (`MlKem1024.js`)**: Includes §7.3 `H(ek)` verification, branchless implicit rejection, immutable `VaultRootKey` v2 indirection (recovery keys survive unlimited post-quantum suite rotations), and explicit RAM zeroization (`zeroize()`) on lock/unload.
- **Streaming `ATE2` Envelopes & Metadata Privacy**:
  - Chunked `AES-256-GCM` encryption (1–4 MB chunks) with a random 256-bit per-file `DEK` and chunk-bound AAD preventing reordering or truncation.
  - **Traffic-analysis size padding** (`none`, `block_64k`, `pow2`).
  - **Optional opaque filenames (`opaque_metadata_manifest`)**: Files stored as `e2ee_<uuid>.ate2` paired with `AES-256-GCM` encrypted folder manifests.
  - **Encrypted IndexedDB caches**: Local thumbnails and search indexes encrypted under HKDF keys derived from `HomeFolderKey` and wiped on `lock()`.

---

## 3. Zero-Knowledge E2EE Sharing (`/s/<token>#k=...`) & Client Delivery

### 3.1 Pure Zero-Knowledge `#k=` Fragment Sharing (E2EE Folders & Files)
- **Zero `homeFolderKey` Exposure**: The owner's browser reads only the ~400-byte `ATE2` headers (`crypto_read_ate2_headers`), unwraps only the per-file `DEK`s for items inside the shared path (plus their decrypted filenames and MIME types), and seals them in `AES-256-GCM` under a fresh random 256-bit `shareKey` (AAD `atelier-e2ee-share-v1|<scope>`).
- **Zero Server Knowledge**: Only the opaque ciphertext (`share_links.e2ee_keyring`) is persisted server-side; `shareKey` lives strictly in the **URL `#k=...` fragment** (never transmitted in HTTP requests or server logs).
- **100% Client-Side Decryption & ZIP**: Recipients stream encrypted blobs via `delivery.php?asset=raw`, decrypt locally via `decryptFileBytesWithDek()`, and assemble ZIP downloads purely in-browser (`buildStoreZip`). Revoking the share immediately cuts access to the keyring and raw blobs.

### 3.2 Client Delivery Galleries (Unencrypted Folders)
- **Fail-Closed HD Lock**: When `allow_hd_download = 0`, any `asset=hd` or `asset=zip` request returns `HTTP 403` (`hd_download_locked`); if PHP GD is unavailable while watermarking or HD lock is active, the endpoint returns `HTTP 503` rather than leaking unwatermarked originals.
- **Inline Viewing (`raw=1`) vs Direct Download (`download=1`)**: Distinct RBAC control via `can_download_item` and `can_download_archive`.

---

## 4. Kernel Hardening, KMS/HSM, Hash-Chained Audit & Sovereign AI

- **Phishing-Resistant Auth (WebAuthn FIDO2)**: Native `rpIdHash`, origin, challenge, and `signCount` anti-cloning verification, `ES384`/`ES512` preference (`webauthn_enforce_p384`), and enforced `webauthn_policy` blocking password downgrade and requiring User Verification (`UV`).
- **Strict Nonce CSP & Origin Isolation**: Per-request cryptographic `nonce` (`legacy` / `report_only` / `enforce`, zero third-party script CDNs, zero inline `on*=` handlers, `csp_report` collector), plus dedicated Same-Origin Policy isolation for `apps/external/` via `external_apps_origin`.
- **Fail-Closed Server Secret Vault & KMS/HSM (`CredentialVault`, `KmsConnector`)**: Versioned keyring (`storage/.vault_keyring.json`) using `libsodium XChaCha20-Poly1305` (`v3:sodium:<kid>:`) or `OpenSSL AES-256-GCM` (`v1:gcm:<kid>:`), lossless master-key rotation, `fail_closed_crypto` forbidding pure-PHP fallback, and HashiCorp Vault / PKCS#11 / Cloud KMS connectors.
- **Tamper-Evident Audit Chain v2 (`AuditLogger`) & WORM SIEM**: Every audit entry is linked in a `SHA-384` + `HMAC-SHA-384` hash-chain continuous across key rotations (`kid`), verifiable via `verifyChain()`, with optional path/IP pseudonymization in E2EE mode and async WORM forwarding to SIEM collectors (`CEF`, `JSON`, `OpenTelemetry`).
- **Sovereign AI & GPU TEE Remote Attestation (`TeeAttestationService`)**: 3 E2EE AI policies (`sovereign_only` returning `403 e2ee_cloud_ai_blocked` on third-party clouds, `cloud_no_e2ee_context`, `allow_cloud_with_warning`) + cryptographic verification of **RFC 9334 EAT / NVIDIA NRAS / AMD SEV-SNP / Intel TDX** attestation tokens (≥ 384-bit signatures, strict alg↔key binding, anti-replay nonce, pinned vendor key).

---

## 5. DevSecOps Supply Chain, SBOM & Certification Trajectory

- **CI Pipelines (`.github/workflows/security-sdlc.yml` & `docker-publish.yml`)**:
  - Automated suites (`php tests/run_tests.php`: 429+ PHP Security assertions, 314 PHP Functional assertions, 418 JS Runtime assertions).
  - **SAST**: `PHPStan` Level 6, `Semgrep` (`p/php`, `p/javascript`, `p/owasp-top-ten`), `CodeQL`.
  - **Secrets & Containers**: `Gitleaks`, `Trivy`, automated **CycloneDX 1.5 & SPDX 2.3 SBOM** (`php bin/generate_sbom.php`), and keyless **Cosign** OCI image signing (all GitHub Actions pinned by full commit SHA).
- **Compliance & Audit Dossier (`ComplianceService`)**: SuperAdmin readiness dashboard and 1-click sealed evidence export (JSON/Markdown) across 3 certification tiers:
  - **Tier 1**: **PASSI (ANSSI)**, **ISO/IEC 27001**, **HDS**, **SOC 2 Type II**.
  - **Tier 2**: **CSPN (ANSSI)**, **Common Criteria / EUCC (ISO/IEC 15408)**, **FIPS 140-3**.
  - **Tier 3**: **SecNumCloud 3.2 (ANSSI)**, **BSI C5**, **EUCS**, **Diffusion Restreinte (DR)**.
- **Coordinated Vulnerability Disclosure (CVD)**: See [`SECURITY.md`](../SECURITY.md) (48 business-hour acknowledgment, Critical remediation ≤ 7 days).
