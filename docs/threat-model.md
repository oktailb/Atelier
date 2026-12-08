# Formal Threat Model & Security Architecture — Atelier by GallusTech

> **Document ID**: `ATELIER-TM-J4-v1.1`  
> **Scope**: Target of Evaluation (TOE) — Kernel, Auth/RBAC, E2EE Zero-Knowledge Vault, Hardening & Supply Chain  
> **Target Compliance Frameworks**: PASSI (ANSSI), ISO/IEC 27001, HDS, SOC 2 Type II, CSPN (ANSSI), Common Criteria / EUCC (ISO/IEC 15408), FIPS 140-3, SecNumCloud 3.2

---

## 1. Target of Evaluation (TOE) & Trust Boundaries

Atelier separates its security-critical **Target of Evaluation (TOE)** from userland productivity apps and third-party standalone HTML5/WASM applications (`apps/external/`).

```mermaid
flowchart TB
    subgraph Client["Untrusted / User Browser Boundary"]
        UI["Core WebOS Shell (Nonce CSP)"]
        Vault["E2EE Zero-Knowledge Engine<br/>(WebCrypto + FIPS 203 ML-KEM-1024 + IndexedDB)"]
        WA["WebAuthn FIDO2 Client (P-384 / P-521)"]
        ExtFrame["Sandboxed External App Iframe<br/>(Optional Dedicated Origin: external_apps_origin)"]
    end

    subgraph TOE["Server-Side Target of Evaluation (PHP Kernel)"]
        Router["ActionRouter + CSRF + RateLimiter"]
        Auth["AuthManager + RBAC + WebAuthnService"]
        VFS["PathValidator + VFS + ExternalAppManager"]
        Crypto["CryptoPolicyService + CredentialVault (Fail-Closed) + KmsConnector"]
        Audit["AuditLogger v2 (SHA-384 Hash-Chain + Pseudonymizer)"]
        Comp["ComplianceService (Readiness & Sealed Dossier)"]
        AI["AiAgentActions + LlmGateway (Anti-SSRF + Sovereign AI Guard)"]
    end

    subgraph Storage["Isolated Storage & External Services"]
        DB["SQLite WAL / JSON Store"]
        Media["storage/media (Public Gallery — Unencrypted)"]
        Users["storage/users (User Homes — Plaintext or ATE2 Ciphertext)"]
        KMS["External KMS / HSM (Vault / PKCS#11 / Cloud KMS)"]
        SIEM["External SIEM Collector (WORM: CEF / JSON / OTel)"]
    end

    UI <-->|"HTTPS + CSRF + Nonce"| Router
    Vault <-->|"ATE2 Ciphertext Only"| VFS
    WA <-->|"ECDSA Challenge/Response"| Auth
    ExtFrame -.->|"Strict postMessage Origin Check"| UI

    Router --> Auth
    Router --> VFS
    Router --> Crypto
    Router --> AI
    Router --> Comp
    Auth --> Audit
    VFS --> DB
    VFS --> Media
    VFS --> Users
    Crypto --> KMS
    Audit --> DB
    Audit -.->|"HMAC-SHA-384 Signed (Anti-SSRF)"| SIEM
```

### Key Architectural Invariants
1. **Binary Instance Storage Policy (`CryptoPolicyService`)**:
   - `standard_webdav`: Server-readable user spaces (`storage/users/`), native OS WebDAV (`/dav/home`), server GD/FFmpeg thumbnails, SQLite search.
   - `e2ee_encrypted`: 100% of `storage/users/` encrypted client-side (`ATE2` chunked `AES-256-GCM` envelopes with optional `block_64k`/`pow2` size padding). `/dav/home` is hard-blocked (`403`), plaintext user thumbnails are physically separated (`storage/.thumbnails/users/`) and purged on transition, and server-side `thumb.php` emits `403 X-Atelier-E2EE: locked`.
   - `storage/media` (shared public gallery) always remains unencrypted by design.
2. **Zero-Knowledge Boundary**: In `e2ee_encrypted` mode, user passphrases, recovery keys, `HomeFolderKey`, `FolderKey`, and per-file `DEK` never leave client memory; the server only stores wrapped key blobs (`vault_keys`) and `ATE2` ciphertext.
3. **Origin Isolation for Untrusted Web Apps**: Standalone external HTML5/WASM apps in `apps/external/` are sandboxed via iframe `sandbox` attributes, stripped of dangerous executables/PHP at install time (`ExternalAppManager`), and can be served from a dedicated `external_apps_origin` to achieve full browser Same-Origin Policy (SOP) isolation from cookies, DOM, and IndexedDB.

---

## 2. Cryptographic Inventory & Policy Matrix

| Layer | Purpose | Primitive / Standard | Security Level | Enforcement Point |
|---|---|---|---|---|
| **Client E2EE KDF** | Passphrase → Master Key | `Argon2id` (configurable mem/iter/par) / `PBKDF2-SHA-384` fallback | $\ge 256$-bit | `E2eeCryptoService.js` |
| **Client E2EE KEM** | Post-Quantum Key Encapsulation | `FIPS 203 ML-KEM-1024` (with §7.3 `H(ek)` check + branchless implicit rejection + RAM zeroization) + `ECDH P-384` / `P-521` (Hybrid or Pure PQC) & immutable `VaultRootKey` v2 | NIST Level 5 / CNSA 2.0 | `MlKem1024.js`, `E2eeCryptoService.js`, `CryptoPolicyService.php` |
| **Client File & Metadata Encryption** | Streaming Chunked Files, Opaque Manifests & `#k=` ZK Shares | `AES-256-GCM` (`ATE2` v1/v2, 1–4 MB chunks, per-file `HKDF-SHA-384/512` DEK, size padding `block_64k`/`pow2`), opaque `e2ee_<uuid>.ate2` filenames + `AES-256-GCM` manifests, and `#k=` fragment-keyed per-file DEK share keyrings (zero `homeFolderKey` exposure) | 256-bit AEAD | `E2eeCryptoService.js`, `CryptoPolicyService.php`, `DeliveryGalleryService.php` |
| **Client Search & Thumbs** | Local Metadata Search & Thumbnails in E2EE | `AES-256-GCM` encrypted IndexedDB blobs (`HKDF` derived from `HomeFolderKey`), zeroed on `lock()` | 256-bit AEAD | `E2eeCryptoService.js` |
| **Confidential GPU TEE** | Sovereign AI Remote Attestation | RFC 9334 EAT / NVIDIA NRAS / AMD SEV-SNP / Intel TDX (`ES384`/`ES512`/`RS384`/`RS512`, strict alg↔key binding, anti-replay nonce, pinned vendor key + DNS-pinning) | $\ge 384$-bit EC / $\ge 3072$-bit RSA | `TeeAttestationService.php` |
| **WebAuthn / FIDO2** | Phishing-Resistant Auth | `ECDSA P-384 (ES384)` / `P-521 (ES512)` preferred; `P-256 (ES256)` rejected when `webauthn_enforce_p384=true`; enforced `webauthn_policy` blocks password downgrade & requires UV (`0x04`) | $\ge 192$-bit classical (384-bit curve) | `WebAuthnService.php`, `AuthActions.php`, `WebAuthnClient.js` |
| **Server Secret Vault** | API Keys, OAuth, TOTP, KMS/SIEM Tokens | Versioned keyring (`kid`) with `v3:sodium:` (`XChaCha20-Poly1305-IETF`) or `v1:gcm:` (`OpenSSL AES-256-GCM`); pure-PHP fallback forbidden in `fail_closed_crypto` | 256-bit AEAD | `CredentialVault.php`, `KmsConnector.php` |
| **Audit Chain & SIEM** | Tamper-Evident Logging | `SHA-384` chain link + `HMAC-SHA-384` keyed seal (`HKDF-SHA-384` purpose key with `kid` keyring continuity) + async WORM SIEM queue (`bin/worker.php`) | 384-bit integrity | `AuditLogger.php` |
| **Package & CI Supply Chain** | Catalog, Archive & CI Integrity | `SHA-256` / `SHA-384` digests + `ECDSA P-384/P-521` (and legacy `Ed25519`) catalog verification + SHA-pinned GitHub Actions + Cosign / SLSA | Integrity + Authenticity | `PackageManagerService.php`, `.github/workflows/` |

---

## 3. STRIDE Threat Matrix & Controls

| Category | Threat Scenario | Primary Mitigations in Atelier | Verification Coverage |
|---|---|---|---|
| **Spoofing (S)** | Credential phishing, session fixation, stolen password reuse | Native Passkeys / WebAuthn FIDO2 (`WebAuthnService` with `rpIdHash`, origin, challenge & `signCount` anti-cloning), TOTP 2FA, `SameSite` cookies, session regeneration on login, per-IP `RateLimiter` | `SecurityUnitTest.php` (Tests 4, 6, 17) |
| **Tampering (T)** | Audit log erasure/editing, malicious ZIP upload, SQL/path injection, tampered E2EE chunks | `AuditLogger` v2 `SHA-384` + `HMAC-SHA-384` hash-chain (`verifyChain()`), `ExternalAppManager` 2-tier anti-Zip-Bomb + extension blocklist, `PathValidator::canonicalize()` (blocks traversal, null bytes, `~/../`), `AES-256-GCM` auth tags per chunk | `SecurityUnitTest.php` (Tests 1, 7, 10, 17) |
| **Repudiation (R)** | Admin or user denies sensitive action (policy change, key rotation, share creation) | Immutable chained `audit_logs` with actor, action, timestamp, optional pseudonymized path/IP, and real-time WORM export to external SIEM (`CEF` / `JSON` / `OTel`) | `SecurityUnitTest.php` (Tests 16, 17) |
| **Information Disclosure (I)** | Server compromise exposing user files, AI cloud leakage of private docs, SSRF to internal metadata/LAN, XSS stealing DOM/tokens | Full client-side E2EE (`ATE2`) with size padding (`block_64k`/`pow2`), Sovereign AI `403 e2ee_cloud_ai_blocked` guard, `UrlValidator` anti-SSRF (blocks RFC 1918, `127.0.0.0/8`, `169.254.169.254`, `file://`, `gopher://`), strict per-request `nonce` CSP + SVG sanitization | `SecurityUnitTest.php` (Tests 2, 12, 16, 17), `test_js_runtime.mjs` |
| **Denial of Service (D)** | Zip-bomb archive upload, chunked upload lying `total_size`, brute-force login, runaway AI loops | 2-tier Zip-Bomb limits (soft SHA-256 confirmation token + hard unbypassable ceilings), real byte counting in `ChunkedUploadManager` (`413`), `RateLimiter`, AI FinOps session cost/step circuit breakers | `SecurityUnitTest.php` (Tests 6, 10, 14) |
| **Elevation of Privilege (E)** | Regular user or standard admin accessing SuperAdmin crypto/hardening/update APIs, cross-user file access, CSRF | Strict RBAC (`AuthManager::isSuperAdminLoggedIn()` returning `403`), per-user home isolation & scoped ACLs, centralized `ActionRouter::MUTATING_ACTIONS` CSRF enforcement, `ExternalAppManager` forbidding `.php`/dangerous `.htaccess` | `SecurityUnitTest.php` (Tests 3, 5, 11, 16, 17) |

---

## 4. Residual Risks & Operational Assumptions

1. **Web E2EE TOFU (Trust On First Use)**: In browser-based E2EE, a fully compromised web server could theoretically serve tampered JavaScript to a future login. Mitigated by strict `nonce` CSP, reproducible CI builds, Cosign/SLSA attestations, SBOM verification, and future signed native/PWA code-verification wrapper.
2. **Host OS / Reverse Proxy Security**: TLS 1.3 (ideally with hybrid post-quantum key exchange such as `X25519MLKEM768` / `SecP384r1MLKEM1024` at Nginx/Traefik/Caddy), OS file permissions (`0600` on `.vault_master.key` and `hardening_policy.json`), and external KMS/HSM availability remain the responsibility of the hosting operator.
3. **Metadata Visibility When Opaque Manifests Are Disabled**: Directory/filename lengths remain visible in `storage/users/` only when `opaque_metadata_manifest` is disabled (mitigated by enabling `opaque_metadata_manifest` for `e2ee_<uuid>.ate2` storage, blob size padding `block_64k`/`pow2`, and audit log path pseudonymization).

---

## 5. Certification & Audit Trajectory

| Tier | Target Standards | Key Prerequisites Covered by Atelier | Operator / External Actions |
|---|---|---|---|
| **Tier 1 — Enterprise Hygiene** | **PASSI (ANSSI)**, **ISO/IEC 27001**, **HDS**, **SOC 2 Type II** | Automated Security/JS test suites, SAST CI (`PHPStan` + `Semgrep` + `CodeQL`), CycloneDX/SPDX SBOM, `SECURITY.md`, Threat Model, `ComplianceService` 1-click evidence dossier | Commission independent PASSI grey-box pentest & code audit; operate ISMS (ISO 27001) |
| **Tier 2 — Product Certification** | **CSPN (ANSSI)**, **Common Criteria / EUCC (EAL2–EAL4+)**, **FIPS 140-3** | Isolated TOE (Kernel + E2EE Vault), `fail_closed_crypto` on OpenSSL/libsodium, strict `nonce` CSP, `external_apps_origin` SOP isolation, P-384+ FIDO2 Passkeys, chained SHA-384 audit | Engage CESTI lab with Security Target mapped to TOE; run OpenSSL FIPS 140-3 provider in container |
| **Tier 3 — Sovereign State Cloud** | **SecNumCloud 3.2 (ANSSI)**, **BSI C5**, **EUCS**, **Diffusion Restreinte (DR)** | Sovereign AI guardrails (zero third-party cloud LLM), HSM/KMS integration, WORM SIEM export, Post-Quantum Level-5 E2EE | EU-owned operating entity (anti-extraterritoriality), qualified sovereign IaaS, 24/7 SOC, dedicated HSM |
