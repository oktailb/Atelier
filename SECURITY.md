# Security Policy — Atelier by GallusTech

## 1. Supported Versions

Atelier follows a continuous-hardening release model (`main` + SemVer `v*.*.*` tags). Security fixes are delivered on the active release line:

| Release Line | Security Support |
|---|---|
| Latest `v*.*.*` / `main` | Supported (active patches & advisories) |
| Previous minor versions | Best-effort backport for Critical CVEs |
| Unsupported / modified forks | Not supported |

---

## 2. Cryptographic & Hardening Baseline (CNSA 2.0 / Level 5)

Atelier enforces a strict high-assurance cryptographic floor (Phase J):

- **Forbidden Legacy Curves**: Curves $\le 256$ bits (`P-256`, `X25519`, `Ed25519`) are explicitly rejected for Zero-Knowledge E2EE vaults (`CryptoPolicyService`) and can be strictly rejected for Passkeys / WebAuthn FIDO2 (`webauthn_enforce_p384`).
- **Active Post-Quantum Suites**:
  - `p384-mlkem1024-aes256gcm-sha384` (Hybrid `ECDH P-384 + FIPS 203 ML-KEM-1024`, `AES-256-GCM`, `HKDF-SHA-384`, `Argon2id`)
  - `p521-mlkem1024-aes256gcm-sha512` (Hybrid `ECDH P-521 + FIPS 203 ML-KEM-1024`, `AES-256-GCM`, `HKDF-SHA-512`)
  - `pqc-pure-mlkem1024-mldsa87-aes256gcm-sha512` (Pure Post-Quantum `ML-KEM-1024 + ML-DSA-87 / SLH-DSA-256`)
- **Fail-Closed Server Crypto**: `CredentialVault` supports `OpenSSL AES-256-GCM` (`v1:gcm:`) and `libsodium XChaCha20-Poly1305` (`v3:sodium:`), with a strict `fail_closed_crypto` mode forbidding any pure-PHP fallback.
- **Tamper-Evident Audit Logging**: `AuditLogger` v2 seals every audit entry in a `SHA-384` + `HMAC-SHA-384` hash-chain with optional WORM forwarding to external SIEM collectors (`CEF`, `JSON`, `OpenTelemetry`).
- **Strict Nonce CSP & Origin Isolation**: Per-request cryptographic `nonce` (`legacy` / `report_only` / `enforce`), violation collector (`csp_report`), and dedicated origin isolation (`external_apps_origin`) for `apps/external/`.

---

## 3. Reporting a Vulnerability (Coordinated Vulnerability Disclosure)

We welcome responsible security research and coordinated vulnerability disclosure (CVD).

**Please DO NOT open public GitHub issues for suspected security vulnerabilities.**

### How to Report
1. Use **GitHub Private Vulnerability Reporting** (*Security → Advisories → Report a vulnerability*) on the repository, **or**
2. Contact the maintainers privately via the security contact channel listed in the repository metadata (`security@gallustech.example` / maintainer PGP key if published).

### What to Include
- Clear description of the vulnerability, affected component(s), and security impact.
- Step-by-step reproduction instructions or minimal proof-of-concept (PoC).
- Environment details (PHP version, SQLite vs JSON driver, reverse proxy / Docker image SHA, E2EE mode enabled/disabled).
- Suggested remediation or patch, if available.

### Response & Disclosure Timelines (SLA)
- **Acknowledgment**: within **48 business hours**.
- **Initial Triage & Severity Assessment (CVSS v3.1 / v4.0)**: within **5 business days**.
- **Remediation Target**:
  - Critical (RCE, Auth bypass, E2EE key leakage, Path traversal): **7 days**
  - High (XSS in core shell, CSRF bypass, SSRF, privilege escalation): **14 days**
  - Medium / Low: **30–60 days**
- **Coordinated Public Disclosure**: 90 days maximum after report (or earlier once a patch and advisory are released), with full credit to the reporter unless anonymity is requested.

---

## 4. Scope & Out-of-Scope

### In Scope
- Atelier PHP Kernel (`system/kernel/`, `system/endpoints/`, `index.php`, `dav.php`, `share.php`)
- Userland Core & E2EE Engine (`system/userland/core/`, `system/userland/services/`)
- Built-in Applications (`apps/`)
- Authentication, RBAC, ACLs, WebAuthn FIDO2, WebDAV `/dav/`, Share links `/s/`, External App archive auditing, AI Gateway anti-SSRF & Sovereign AI guardrails.

### Out of Scope
- Third-party standalone WASM applications deployed manually by an instance administrator under `apps/external/` (unless the bug breaches Atelier's sandbox/origin isolation or `ExternalAppManager` archive security checks).
- Denial-of-service via volumetric network flooding or misconfigured reverse proxies lacking HTTPS/TLS.
- Attacks requiring physical access to an unlocked administrator workstation or compromise of the host OS / root shell.

---

## 5. Verification & Audits

- Automated security test suite: `php tests/run_tests.php` (`SecurityUnitTest.php`, `GeneralUnitTest.php`, `test_js_runtime.mjs`).
- Formal Threat Model & Certification Architecture: [`docs/threat-model.md`](docs/threat-model.md).
- Automated SBOM generation (CycloneDX 1.5 & SPDX 2.3): `php bin/generate_sbom.php`.
