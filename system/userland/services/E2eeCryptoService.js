/**
 * Atelier by GallusTech - Zero-Knowledge Post-Quantum E2EE Client Engine (`window.sys.e2ee`)
 * (Phase J, Lot 1 — CNSA 2.0 / NIST Level 5 Crypto-Agile Architecture)
 *
 * Security invariants:
 *   - Strictly rejects weak curves <= 256 bits (P-256, X25519, Ed25519).
 *   - Supports Level-5 suites:
 *       * `p384-mlkem1024-aes256gcm-sha384` (Hybrid ECDH P-384 + FIPS 203 ML-KEM-1024)
 *       * `p521-mlkem1024-aes256gcm-sha512` (Hybrid ECDH P-521 + FIPS 203 ML-KEM-1024)
 *       * `mlkem1024-pure-aes256gcm-sha512` (Pure Post-Quantum ML-KEM-1024, zero ECC)
 *   - Pluggable verified WASM hook (`window.ATELIER_PQC_WASM` / `window.ATELIER_ARGON2_WASM`)
 *     with audited WebCrypto + pure FIPS 203 `AtelierMlKem1024` built-in runtime.
 *   - Plaintext passphrases, Master Keys, Private Keys, and Folder Keys live ONLY in volatile RAM
 *     (NEVER written to localStorage/sessionStorage) and are zeroed on lock()/logout.
 *   - Zero raw `fetch()` calls — all backend calls use `window.sys.api` (SyscallClient).
 */
(function (window, document) {
  'use strict';

  const ENVELOPE_MAGIC = [0x41, 0x54, 0x45, 0x32]; // "ATE2"
  const ENVELOPE_VERSION = 1;

  const SUITES = {
    'p384-mlkem1024-aes256gcm-sha384': { id: 'p384-mlkem1024-aes256gcm-sha384', eccCurve: 'P-384', hash: 'SHA-384', hybrid: true },
    'p521-mlkem1024-aes256gcm-sha512': { id: 'p521-mlkem1024-aes256gcm-sha512', eccCurve: 'P-521', hash: 'SHA-512', hybrid: true },
    'mlkem1024-pure-aes256gcm-sha512': { id: 'mlkem1024-pure-aes256gcm-sha512', eccCurve: null, hash: 'SHA-512', hybrid: false }
  };

  const FORBIDDEN_CURVE_RE = /(p-?256|secp256|prime256|x25519|ed25519|curve25519|rsa-?2048)/i;

  // Security (SEC-2026-C06): Strict allowlist for client-side decrypted Blob URLs
  // Blocks active web MIME types (HTML, SVG, XHTML, XML, JS, Flash) from executing on same-origin blob: URLs.
  const SAFE_BLOB_MIME_ALLOWLIST = new Set([
    'application/pdf',
    'application/octet-stream',
    'application/json',
    'application/zip',
    'text/plain',
    'text/csv',
    'text/markdown',
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif',
    'image/avif',
    'image/bmp',
    'image/x-icon',
    'video/mp4',
    'video/webm',
    'video/ogg',
    'video/quicktime',
    'video/x-matroska',
    'audio/mpeg',
    'audio/ogg',
    'audio/wav',
    'audio/flac',
    'audio/mp4',
    'audio/aac',
    'audio/webm'
  ]);
  const SAFE_RASTER_IMAGE_MIMES = new Set([
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif',
    'image/avif',
    'image/bmp'
  ]);
  const ACTIVE_WEB_MIME_RE = /(html|svg|xml|javascript|ecmascript|vbscript|shockwave|flash|xhtml|xsl|xbl|mhtml|multipart\/related)/i;

  function sanitizeBlobMime(rawMime, fallbackMime = 'application/octet-stream') {
    const clean = (m) => String(m || '').split(';')[0].trim().toLowerCase();
    const isSafe = (m) => m !== '' && !ACTIVE_WEB_MIME_RE.test(m) && SAFE_BLOB_MIME_ALLOWLIST.has(m);
    const primary = clean(rawMime);
    if (isSafe(primary)) return primary;
    const fb = clean(fallbackMime);
    if (isSafe(fb)) return fb;
    return 'application/octet-stream';
  }

  function hasPdfMagicBytes(bytes) {
    if (!(bytes instanceof Uint8Array) || bytes.length < 5) return false;
    let start = 0;
    // Skip optional UTF-8 BOM or leading ASCII whitespace (max 32 bytes)
    if (bytes.length >= 3 && bytes[0] === 0xEF && bytes[1] === 0xBB && bytes[2] === 0xBF) start = 3;
    while (start < bytes.length && start < 32 && (bytes[start] === 0x20 || bytes[start] === 0x09 || bytes[start] === 0x0A || bytes[start] === 0x0D)) {
      start++;
    }
    return start + 5 <= bytes.length
      && bytes[start] === 0x25     // %
      && bytes[start + 1] === 0x50 // P
      && bytes[start + 2] === 0x44 // D
      && bytes[start + 3] === 0x46 // F
      && bytes[start + 4] === 0x2D; // -
  }

  function getCrypto() {
    const c = (typeof globalThis !== 'undefined' && globalThis.crypto) || (window && window.crypto);
    if (!c || !c.subtle) throw new Error('WebCrypto API (crypto.subtle) is unavailable (HTTPS or localhost required).');
    return c;
  }

  function getMlKem() {
    if (window.ATELIER_PQC_WASM && typeof window.ATELIER_PQC_WASM.mlkem1024Keygen === 'function') {
      return {
        keygen: () => window.ATELIER_PQC_WASM.mlkem1024Keygen(),
        encapsulate: (ek) => window.ATELIER_PQC_WASM.mlkem1024Encapsulate(ek),
        decapsulate: (dk, ct) => window.ATELIER_PQC_WASM.mlkem1024Decapsulate(dk, ct)
      };
    }
    const builtIn = window.AtelierMlKem1024 || (typeof globalThis !== 'undefined' && globalThis.AtelierMlKem1024);
    if (!builtIn) throw new Error('FIPS 203 ML-KEM-1024 module is not loaded.');
    return builtIn;
  }

  function t(key, params) {
    const i18n = (window.sys && window.sys.i18n) || window.I18nEngine;
    if (i18n && typeof i18n.t === 'function') return i18n.t(key, params);
    return key;
  }

  function esc(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function randBytes(len) {
    const out = new Uint8Array(len);
    getCrypto().getRandomValues(out);
    return out;
  }

  function concatBytes(...parts) {
    let total = 0;
    for (const p of parts) total += p.length;
    const out = new Uint8Array(total);
    let off = 0;
    for (const p of parts) {
      out.set(p, off);
      off += p.length;
    }
    return out;
  }

  function toBase64(bytes) {
    const u8 = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
    let bin = '';
    const chunk = 0x8000;
    for (let i = 0; i < u8.length; i += chunk) {
      bin += String.fromCharCode.apply(null, u8.subarray(i, i + chunk));
    }
    return btoa(bin);
  }

  function fromBase64(b64) {
    const bin = atob(String(b64 || ''));
    const out = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out;
  }

  function toBase64Url(bytes) {
    return toBase64(bytes).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
  }

  function fromBase64Url(str) {
    let s = String(str || '').trim().replace(/-/g, '+').replace(/_/g, '/');
    while (s.length % 4 !== 0) s += '=';
    return fromBase64(s);
  }

  function utf8Encode(str) {
    return new TextEncoder().encode(String(str));
  }

  function utf8Decode(bytes) {
    return new TextDecoder().decode(bytes);
  }

  function assertAllowedSuite(suiteId) {
    if (FORBIDDEN_CURVE_RE.test(String(suiteId || '')) || !SUITES[suiteId]) {
      throw new Error(`Unsupported or forbidden cryptographic suite: '${suiteId}' (minimum Level-5 >=384-bit / ML-KEM-1024 required).`);
    }
    return SUITES[suiteId];
  }

  function zeroize(buf) {
    if (buf instanceof Uint8Array) buf.fill(0);
  }

  // =========================================================================
  // CRYPTO PRIMITIVES (WebCrypto AES-256-GCM, HKDF-SHA-384/512, ECDH P-384/521, ML-KEM-1024)
  // =========================================================================

  async function importAesKey(rawKeyBytes, usages = ['encrypt', 'decrypt']) {
    return getCrypto().subtle.importKey('raw', rawKeyBytes, { name: 'AES-GCM', length: 256 }, false, usages);
  }

  async function aesGcmEncrypt(rawKeyBytes, plainBytes, aadBytes = null) {
    const key = await importAesKey(rawKeyBytes, ['encrypt']);
    const iv = randBytes(12);
    const params = { name: 'AES-GCM', iv, tagLength: 128 };
    if (aadBytes) params.additionalData = aadBytes;
    const ct = new Uint8Array(await getCrypto().subtle.encrypt(params, key, plainBytes));
    return { iv, ct };
  }

  async function aesGcmDecrypt(rawKeyBytes, iv, ct, aadBytes = null) {
    const key = await importAesKey(rawKeyBytes, ['decrypt']);
    const params = { name: 'AES-GCM', iv, tagLength: 128 };
    if (aadBytes) params.additionalData = aadBytes;
    return new Uint8Array(await getCrypto().subtle.decrypt(params, key, ct));
  }

  async function hkdfDeriveBytes(ikm, salt, infoStr, hashAlg = 'SHA-384', lengthBytes = 32) {
    const subtle = getCrypto().subtle;
    const baseKey = await subtle.importKey('raw', ikm, 'HKDF', false, ['deriveBits']);
    const bits = await subtle.deriveBits(
      { name: 'HKDF', hash: hashAlg, salt, info: utf8Encode(infoStr) },
      baseKey,
      lengthBytes * 8
    );
    return new Uint8Array(bits);
  }

  async function deriveMasterKey(passphrase, saltBytes, policy = {}) {
    const suite = assertAllowedSuite(policy.active_suite_id || 'p384-mlkem1024-aes256gcm-sha384');
    const passBytes = utf8Encode(passphrase);
    try {
      if (window.ATELIER_ARGON2_WASM && typeof window.ATELIER_ARGON2_WASM.hash === 'function') {
        // Security (SEC-2026-M10): Enforce strict client-side Argon2id floor so a compromised server cannot downgrade KDF
        const mem = Math.max(65536, Number(policy.argon2_memory_kb) || 65536);
        const iter = Math.max(3, Number(policy.argon2_iterations) || 3);
        const par = Math.max(1, Math.min(8, Number(policy.argon2_parallelism) || 1));
        const out = await window.ATELIER_ARGON2_WASM.hash({
          pass: passBytes,
          salt: saltBytes,
          memoryKiB: mem,
          iterations: iter,
          parallelism: par,
          hashLen: 32,
          type: 'argon2id'
        });
        return {
          keyBytes: new Uint8Array(out),
          kdfParams: { kdf: 'argon2id', memory_kb: mem, iterations: iter, parallelism: par }
        };
      }

      const iterations = Math.max(300000, Number(policy.pbkdf2_iterations) || 600000);
      const subtle = getCrypto().subtle;
      const passKey = await subtle.importKey('raw', passBytes, 'PBKDF2', false, ['deriveBits']);
      const bits = await subtle.deriveBits(
        { name: 'PBKDF2', salt: saltBytes, iterations, hash: suite.hash },
        passKey,
        256
      );
      return {
        keyBytes: new Uint8Array(bits),
        kdfParams: { kdf: `pbkdf2-${suite.hash.toLowerCase()}`, iterations }
      };
    } finally {
      zeroize(passBytes);
    }
  }

  function generateRecoveryKey() {
    const raw = randBytes(32);
    const hex = Array.from(raw, b => b.toString(16).padStart(2, '0')).join('').toUpperCase();
    const groups = [];
    for (let i = 0; i < hex.length; i += 8) groups.push(hex.slice(i, i + 8));
    return { rawBytes: raw, formatted: groups.join('-') };
  }

  function parseRecoveryKey(formatted) {
    const clean = String(formatted || '').replace(/[^0-9a-fA-F]/g, '');
    if (clean.length !== 64) {
      throw new Error('Recovery key must contain 64 hexadecimal characters (256 bits).');
    }
    const out = new Uint8Array(32);
    for (let i = 0; i < 32; i++) {
      out[i] = parseInt(clean.slice(i * 2, i * 2 + 2), 16);
    }
    return out;
  }

  async function generateIdentityKeys(suiteId = 'p384-mlkem1024-aes256gcm-sha384') {
    const suite = assertAllowedSuite(suiteId);
    const mlkem = getMlKem();
    const { ek, dk } = await mlkem.keygen();

    const publicKey = {
      version: 1,
      suite_id: suite.id,
      mlkem1024_ek_b64: toBase64(ek)
    };
    const privateKey = {
      version: 1,
      suite_id: suite.id,
      mlkem1024_dk_b64: toBase64(dk)
    };

    if (suite.hybrid) {
      const kp = await getCrypto().subtle.generateKey(
        { name: 'ECDH', namedCurve: suite.eccCurve },
        true,
        ['deriveBits']
      );
      publicKey.ecdh_jwk = await getCrypto().subtle.exportKey('jwk', kp.publicKey);
      privateKey.ecdh_jwk = await getCrypto().subtle.exportKey('jwk', kp.privateKey);
    }

    return { suiteId: suite.id, publicKey, privateKey };
  }

  function normalizeVfsPath(p) {
    return String(p || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
  }

  function isPathWithinDir(path, dir) {
    const cleanPath = normalizeVfsPath(path);
    const cleanDir = normalizeVfsPath(dir);
    if (!cleanPath || !cleanDir) return false;
    return cleanPath === cleanDir || cleanPath.startsWith(cleanDir + '/');
  }

  function doPathsOverlap(a, b) {
    return isPathWithinDir(a, b) || isPathWithinDir(b, a);
  }

  function normalizeWrapContext(ctx = {}) {
    const c = (ctx && typeof ctx === 'object') ? ctx : {};
    return {
      purpose: String(c.purpose || 'folder_key').trim() || 'folder_key',
      folder_path: normalizeVfsPath(c.folder_path || ''),
      owner_user_id: (c.owner_user_id != null && c.owner_user_id !== '') ? String(c.owner_user_id) : ''
    };
  }

  async function computeRecipientPubBinding(suite, ekBytes, ecdhJwkOrPubRaw) {
    let recEcdhRaw = null;
    if (suite.hybrid) {
      if (ecdhJwkOrPubRaw instanceof Uint8Array) {
        recEcdhRaw = ecdhJwkOrPubRaw;
      } else if (ecdhJwkOrPubRaw && typeof ecdhJwkOrPubRaw === 'object') {
        const pubOnlyJwk = {
          kty: ecdhJwkOrPubRaw.kty || 'EC',
          crv: ecdhJwkOrPubRaw.crv,
          x: ecdhJwkOrPubRaw.x,
          y: ecdhJwkOrPubRaw.y,
          ext: true
        };
        const pubKey = await getCrypto().subtle.importKey(
          'jwk',
          pubOnlyJwk,
          { name: 'ECDH', namedCurve: suite.eccCurve },
          true,
          []
        );
        recEcdhRaw = new Uint8Array(await getCrypto().subtle.exportKey('raw', pubKey));
      } else {
        throw new Error(`Missing recipient ECDH ${suite.eccCurve} public key for KEM transcript binding.`);
      }
    }
    const pubBindBytes = recEcdhRaw ? concatBytes(ekBytes, recEcdhRaw) : ekBytes;
    const digest = new Uint8Array(await getCrypto().subtle.digest(suite.hash, pubBindBytes));
    return { recEcdhRaw, pkHashB64u: toBase64Url(digest) };
  }

  function buildKemContextTag(ctx, pkHashB64u) {
    return `purpose=${ctx.purpose}|folder=${ctx.folder_path}|owner=${ctx.owner_user_id}|pk=${pkHashB64u}`;
  }

  function buildHomeKeyAad(ownerUserId, homeDir) {
    const uid = (ownerUserId != null && ownerUserId !== '') ? String(ownerUserId) : '';
    const home = normalizeVfsPath(homeDir || '');
    return utf8Encode(`atelier-home-fk-v2|uid:${uid}|home:${home}`);
  }

  async function computeKeySha384B64u(rawKeyBytes) {
    const digest = new Uint8Array(await getCrypto().subtle.digest('SHA-384', rawKeyBytes));
    return toBase64Url(digest);
  }

  function constantTimeEqualStrings(a, b) {
    const sa = String(a || '');
    const sb = String(b || '');
    if (sa.length !== sb.length || sa.length === 0) return false;
    let diff = 0;
    for (let i = 0; i < sa.length; i++) {
      diff |= (sa.charCodeAt(i) ^ sb.charCodeAt(i));
    }
    return diff === 0;
  }

  async function wrapHomeFolderKeyWithVaultRoot(homeFolderKey, vaultRootKey, bindingCtx = {}) {
    if (!(homeFolderKey instanceof Uint8Array) || homeFolderKey.length !== 32) {
      throw new Error('Invalid homeFolderKey (expected 32 bytes).');
    }
    if (!(vaultRootKey instanceof Uint8Array) || vaultRootKey.length !== 32) {
      throw new Error('vaultRootKey is required to authenticate homeFolderKey.');
    }
    const aad = buildHomeKeyAad(bindingCtx.owner_user_id, bindingCtx.home_dir);
    const enc = await aesGcmEncrypt(vaultRootKey, homeFolderKey, aad);
    return {
      v: 2,
      alg: 'aead-vault-root-v2',
      iv_b64: toBase64(enc.iv),
      ct_b64: toBase64(enc.ct)
    };
  }

  async function unwrapHomeFolderKeyWithVaultRoot(wrappedObj, vaultRootKey, bindingCtx = {}) {
    const obj = typeof wrappedObj === 'string' ? JSON.parse(wrappedObj) : wrappedObj;
    if (!obj || obj.v !== 2 || obj.alg !== 'aead-vault-root-v2' || !obj.iv_b64 || !obj.ct_b64) {
      throw new Error('Unauthenticated or legacy wrapped_home_folder_key rejected for v2 vault (SEC-2026-C03).');
    }
    if (!(vaultRootKey instanceof Uint8Array) || vaultRootKey.length !== 32) {
      throw new Error('vaultRootKey is required to unwrap authenticated homeFolderKey.');
    }
    const aad = buildHomeKeyAad(bindingCtx.owner_user_id, bindingCtx.home_dir);
    const plain = await aesGcmDecrypt(vaultRootKey, fromBase64(obj.iv_b64), fromBase64(obj.ct_b64), aad);
    if (!(plain instanceof Uint8Array) || plain.length !== 32) {
      zeroize(plain);
      throw new Error('Decrypted homeFolderKey has invalid length.');
    }
    return plain;
  }

  /**
   * Hybrid / Pure-PQ KEM Key Encapsulation (v2 — SEC-2026-C03):
   * Wraps `rawSecretBytes` (e.g. 32-byte FolderKey) for `recipientPublicKey`, binding recipient static public key
   * (`ek` + `rec_ecdh_pub`), `folder_path`, `owner_user_id`, and `purpose` in both the HKDF transcript and AEAD AAD.
   */
  async function encapsulateKeyForRecipient(rawSecretBytes, recipientPublicKey, suiteId, context = {}) {
    const suite = assertAllowedSuite(suiteId || (recipientPublicKey && recipientPublicKey.suite_id));
    if (!recipientPublicKey || !recipientPublicKey.mlkem1024_ek_b64) {
      throw new Error('Recipient public key is missing mlkem1024_ek_b64.');
    }
    if (FORBIDDEN_CURVE_RE.test(JSON.stringify(recipientPublicKey))) {
      throw new Error('Recipient public key uses a forbidden <=256-bit curve.');
    }

    const ek = fromBase64(recipientPublicKey.mlkem1024_ek_b64);
    const { ct: mlkemCt, ss: mlkemSs } = await getMlKem().encapsulate(ek);
    const ctx = normalizeWrapContext(context);

    let ecdhSs = null;
    let ikm = null;
    let wrapKey = null;
    try {
      let ikmParts;
      let ephJwk = null;
      const { recEcdhRaw, pkHashB64u } = await computeRecipientPubBinding(suite, ek, recipientPublicKey.ecdh_jwk);

      if (suite.hybrid) {
        if (!recipientPublicKey.ecdh_jwk || recipientPublicKey.ecdh_jwk.crv !== suite.eccCurve) {
          throw new Error(`Recipient public key must expose ECDH ${suite.eccCurve}.`);
        }
        const subtle = getCrypto().subtle;
        const recPub = await subtle.importKey('jwk', recipientPublicKey.ecdh_jwk, { name: 'ECDH', namedCurve: suite.eccCurve }, false, []);
        const ephKp = await subtle.generateKey({ name: 'ECDH', namedCurve: suite.eccCurve }, true, ['deriveBits']);
        const bitLen = suite.eccCurve === 'P-521' ? 528 : 384;
        ecdhSs = new Uint8Array(await subtle.deriveBits({ name: 'ECDH', public: recPub }, ephKp.privateKey, bitLen));
        ephJwk = await subtle.exportKey('jwk', ephKp.publicKey);
        const ephRaw = new Uint8Array(await subtle.exportKey('raw', ephKp.publicKey));
        ikmParts = [mlkemSs, ecdhSs, mlkemCt, ephRaw, ek, recEcdhRaw];
      } else {
        ikmParts = [mlkemSs, mlkemCt, ek];
      }

      const salt = randBytes(32);
      const ctxTag = buildKemContextTag(ctx, pkHashB64u);
      ikm = concatBytes(...ikmParts);
      wrapKey = await hkdfDeriveBytes(ikm, salt, `atelier-kem-v2:${suite.id}|${ctxTag}`, suite.hash, 32);
      const aad = utf8Encode(`atelier-wrap-v2:${suite.id}|${ctxTag}`);
      const { iv, ct } = await aesGcmEncrypt(wrapKey, rawSecretBytes, aad);

      return {
        v: 2,
        suite_id: suite.id,
        purpose: ctx.purpose,
        folder_path: ctx.folder_path,
        owner_user_id: ctx.owner_user_id,
        mlkem1024_ct_b64: toBase64(mlkemCt),
        ephemeral_ecdh_jwk: ephJwk,
        hkdf_salt_b64: toBase64(salt),
        iv_b64: toBase64(iv),
        wrapped_b64: toBase64(ct)
      };
    } finally {
      zeroize(mlkemSs);
      zeroize(ecdhSs);
      zeroize(ikm);
      zeroize(wrapKey);
    }
  }

  async function decapsulateKeyWithIdentity(wrappedObj, privateIdentity, expectedContext = null) {
    const obj = typeof wrappedObj === 'string' ? JSON.parse(wrappedObj) : wrappedObj;
    const suite = assertAllowedSuite(obj.suite_id);
    if (!privateIdentity || !privateIdentity.mlkem1024_dk_b64) {
      throw new Error('Private identity missing mlkem1024_dk_b64.');
    }
    // Security (AUD-2026-29): Prevent KEM suite downgrade (e.g. stripping ECDH from a hybrid identity)
    if (privateIdentity.suite_id && obj.suite_id !== privateIdentity.suite_id) {
      throw new Error(`Wrapped key suite (${obj.suite_id}) does not match identity suite (${privateIdentity.suite_id}).`);
    }

    const strictV2 = !expectedContext || expectedContext.strict !== false;
    const isV2 = Number(obj.v) === 2;
    if (!isV2 && strictV2) {
      throw new Error('Unauthenticated legacy KEM v1 wrapped key rejected (v2 context-bound envelope required).');
    }

    const dk = fromBase64(privateIdentity.mlkem1024_dk_b64);
    const mlkemCt = fromBase64(obj.mlkem1024_ct_b64);
    const mlkemSs = await getMlKem().decapsulate(dk, mlkemCt);

    let ecdhSs = null;
    let ikm = null;
    let wrapKey = null;
    try {
      let ikmParts;
      let hkdfInfo;
      let aad;

      if (isV2) {
        // FIPS 203 ML-KEM-1024: dk = dk_PKE(1536) || ek(1568) || H(ek)(32) || z(32)
        if (dk.length !== 3168) {
          throw new Error('Invalid ML-KEM-1024 decapsulation key length.');
        }
        const ek = dk.subarray(1536, 3104);
        const { recEcdhRaw, pkHashB64u } = await computeRecipientPubBinding(suite, ek, privateIdentity.ecdh_jwk);

        const objCtx = normalizeWrapContext(obj);
        const effCtx = Object.assign({}, objCtx);
        if (expectedContext && typeof expectedContext === 'object') {
          if (expectedContext.purpose != null && expectedContext.purpose !== '') {
            const expPurpose = String(expectedContext.purpose).trim();
            if (objCtx.purpose !== expPurpose) {
              throw new Error(`Wrapped key purpose mismatch: expected '${expPurpose}', got '${objCtx.purpose}'.`);
            }
            effCtx.purpose = expPurpose;
          }
          if (expectedContext.folder_path != null) {
            const expFolder = normalizeVfsPath(expectedContext.folder_path);
            if (objCtx.folder_path !== expFolder) {
              throw new Error(`Wrapped key folder_path mismatch: expected '${expFolder}', got '${objCtx.folder_path}'.`);
            }
            effCtx.folder_path = expFolder;
          }
          if (expectedContext.owner_user_id != null) {
            const expOwner = expectedContext.owner_user_id === '' ? '' : String(expectedContext.owner_user_id);
            if (objCtx.owner_user_id !== expOwner) {
              throw new Error(`Wrapped key owner_user_id mismatch: expected '${expOwner}', got '${objCtx.owner_user_id}'.`);
            }
            effCtx.owner_user_id = expOwner;
          }
        }

        if (suite.hybrid) {
          const subtle = getCrypto().subtle;
          const ephPub = await subtle.importKey('jwk', obj.ephemeral_ecdh_jwk, { name: 'ECDH', namedCurve: suite.eccCurve }, true, []);
          const ownPriv = await subtle.importKey('jwk', privateIdentity.ecdh_jwk, { name: 'ECDH', namedCurve: suite.eccCurve }, false, ['deriveBits']);
          const bitLen = suite.eccCurve === 'P-521' ? 528 : 384;
          ecdhSs = new Uint8Array(await subtle.deriveBits({ name: 'ECDH', public: ephPub }, ownPriv, bitLen));
          const ephRaw = new Uint8Array(await subtle.exportKey('raw', ephPub));
          ikmParts = [mlkemSs, ecdhSs, mlkemCt, ephRaw, ek, recEcdhRaw];
        } else {
          ikmParts = [mlkemSs, mlkemCt, ek];
        }

        const ctxTag = buildKemContextTag(effCtx, pkHashB64u);
        hkdfInfo = `atelier-kem-v2:${suite.id}|${ctxTag}`;
        aad = utf8Encode(`atelier-wrap-v2:${suite.id}|${ctxTag}`);
      } else {
        if (suite.hybrid) {
          const subtle = getCrypto().subtle;
          const ephPub = await subtle.importKey('jwk', obj.ephemeral_ecdh_jwk, { name: 'ECDH', namedCurve: suite.eccCurve }, true, []);
          const ownPriv = await subtle.importKey('jwk', privateIdentity.ecdh_jwk, { name: 'ECDH', namedCurve: suite.eccCurve }, false, ['deriveBits']);
          const bitLen = suite.eccCurve === 'P-521' ? 528 : 384;
          ecdhSs = new Uint8Array(await subtle.deriveBits({ name: 'ECDH', public: ephPub }, ownPriv, bitLen));
          const ephRaw = new Uint8Array(await subtle.exportKey('raw', ephPub));
          ikmParts = [mlkemSs, ecdhSs, mlkemCt, ephRaw];
        } else {
          ikmParts = [mlkemSs, mlkemCt];
        }
        hkdfInfo = `atelier-kem-v1:${suite.id}`;
        aad = utf8Encode(`atelier-wrap-v1:${suite.id}`);
      }

      const salt = fromBase64(obj.hkdf_salt_b64);
      ikm = concatBytes(...ikmParts);
      wrapKey = await hkdfDeriveBytes(ikm, salt, hkdfInfo, suite.hash, 32);
      return await aesGcmDecrypt(wrapKey, fromBase64(obj.iv_b64), fromBase64(obj.wrapped_b64), aad);
    } finally {
      zeroize(dk);
      zeroize(mlkemSs);
      zeroize(ecdhSs);
      zeroize(ikm);
      zeroize(wrapKey);
    }
  }

  // =========================================================================
  // STREAMING CHUNKED FILE ENVELOPE ("ATE2" v1)
  // =========================================================================

  function isEncryptedEnvelope(bytes) {
    if (!bytes) return false;
    const u8 = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
    return u8.length >= 16
      && u8[0] === ENVELOPE_MAGIC[0]
      && u8[1] === ENVELOPE_MAGIC[1]
      && u8[2] === ENVELOPE_MAGIC[2]
      && u8[3] === ENVELOPE_MAGIC[3]
      && u8[4] === ENVELOPE_VERSION;
  }

  function computePaddingLength(origLen, paddingMode = 'none') {
    const mode = String(paddingMode || 'none').toLowerCase();
    if (mode === 'block_64k') {
      const block = 65536;
      const target = Math.max(block, Math.ceil(Math.max(1, origLen) / block) * block);
      return target - origLen;
    }
    if (mode === 'pow2') {
      let target = 4096;
      while (target < origLen && target < 64 * 1048576) {
        target *= 2;
      }
      return target >= origLen ? (target - origLen) : 0;
    }
    return 0;
  }

  async function encryptFileBytes(plainBytes, folderKeyBytes, meta = {}, policy = {}) {
    const u8 = plainBytes instanceof Uint8Array ? plainBytes : new Uint8Array(plainBytes);
    const suite = assertAllowedSuite(policy.active_suite_id || 'p384-mlkem1024-aes256gcm-sha384');
    const chunkSize = Math.max(65536, Math.min(4 * 1048576, (Number(policy.chunk_size_mb) || 2) * 1048576));
    const fileId = toBase64(randBytes(16));
    const padLen = computePaddingLength(u8.length, policy.padding_mode || 'none');
    const payload = padLen > 0 ? concatBytes(u8, randBytes(padLen)) : u8;

    // Per-file random DEK wrapped with FolderKey via AES-256-GCM
    const dek = randBytes(32);
    const dekSalt = randBytes(16);
    const dekWrapKey = await hkdfDeriveBytes(folderKeyBytes, dekSalt, `atelier-dek-v1:${suite.id}`, suite.hash, 32);
    const dekAad = utf8Encode(`dek|${fileId}|${suite.id}`);
    const wrappedDek = await aesGcmEncrypt(dekWrapKey, dek, dekAad);
    zeroize(dekWrapKey);

    // Encrypt metadata (orig_name, orig_mime, orig_size, pad_len) with DEK so header never leaks plaintext names or exact unpadded size
    const encMeta = await aesGcmEncrypt(
      dek,
      utf8Encode(JSON.stringify({
        orig_name: String(meta.orig_name || ''),
        orig_mime: String(meta.orig_mime || 'application/octet-stream'),
        orig_size: u8.length,
        pad_len: padLen
      })),
      utf8Encode(`meta|${fileId}|${suite.id}`)
    );

    const chunkCount = Math.max(1, Math.ceil(payload.length / chunkSize));
    const headerObj = {
      v: ENVELOPE_VERSION,
      suite_id: suite.id,
      file_id: fileId,
      chunk_size: chunkSize,
      chunk_count: chunkCount,
      dek_salt_b64: toBase64(dekSalt),
      dek_iv_b64: toBase64(wrappedDek.iv),
      dek_ct_b64: toBase64(wrappedDek.ct),
      meta_iv_b64: toBase64(encMeta.iv),
      meta_ct_b64: toBase64(encMeta.ct)
    };
    const headerBytes = utf8Encode(JSON.stringify(headerObj));

    const prefix = new Uint8Array(9 + headerBytes.length);
    prefix[0] = ENVELOPE_MAGIC[0];
    prefix[1] = ENVELOPE_MAGIC[1];
    prefix[2] = ENVELOPE_MAGIC[2];
    prefix[3] = ENVELOPE_MAGIC[3];
    prefix[4] = ENVELOPE_VERSION;
    new DataView(prefix.buffer).setUint32(5, headerBytes.length, false);
    prefix.set(headerBytes, 9);

    const chunkBlocks = [prefix];
    for (let idx = 0; idx < chunkCount; idx++) {
      const start = idx * chunkSize;
      const end = Math.min(payload.length, start + chunkSize);
      const slice = payload.subarray(start, end);
      const isFinal = idx === (chunkCount - 1) ? 1 : 0;
      const aad = utf8Encode(`chunk|${fileId}|${suite.id}|${idx}|${isFinal}`);
      const enc = await aesGcmEncrypt(dek, slice, aad);
      const block = new Uint8Array(4 + 12 + enc.ct.length);
      new DataView(block.buffer).setUint32(0, enc.ct.length, false);
      block.set(enc.iv, 4);
      block.set(enc.ct, 16);
      chunkBlocks.push(block);
    }
    zeroize(dek);
    return concatBytes(...chunkBlocks);
  }

  async function decryptFileBytes(envelopeBytes, folderKeyBytes) {
    const u8 = envelopeBytes instanceof Uint8Array ? envelopeBytes : new Uint8Array(envelopeBytes);
    if (!isEncryptedEnvelope(u8)) {
      throw new Error('Data is not an ATELIER_E2EE_v1 envelope.');
    }
    const view = new DataView(u8.buffer, u8.byteOffset, u8.byteLength);
    const headerLen = view.getUint32(5, false);
    if (headerLen <= 0 || 9 + headerLen > u8.length) {
      throw new Error('Corrupted E2EE envelope header.');
    }
    const header = JSON.parse(utf8Decode(u8.subarray(9, 9 + headerLen)));
    const suite = assertAllowedSuite(header.suite_id);
    const fileId = String(header.file_id || '');
    const chunkCount = Number(header.chunk_count);
    // Security (AUD-2026-10): Reject zero/negative/non-integer chunk_count to prevent silent AEAD truncation bypass
    if (!Number.isInteger(chunkCount) || chunkCount < 1 || chunkCount > 1000000) {
      throw new Error('Invalid ATE2 chunk_count in envelope header.');
    }

    const dekWrapKey = await hkdfDeriveBytes(folderKeyBytes, fromBase64(header.dek_salt_b64), `atelier-dek-v1:${suite.id}`, suite.hash, 32);
    let dek;
    try {
      dek = await aesGcmDecrypt(dekWrapKey, fromBase64(header.dek_iv_b64), fromBase64(header.dek_ct_b64), utf8Encode(`dek|${fileId}|${suite.id}`));
    } finally {
      zeroize(dekWrapKey);
    }

    try {
      const metaRaw = await aesGcmDecrypt(dek, fromBase64(header.meta_iv_b64), fromBase64(header.meta_ct_b64), utf8Encode(`meta|${fileId}|${suite.id}`));
      const meta = JSON.parse(utf8Decode(metaRaw));

      const plainChunks = [];
      let pos = 9 + headerLen;
      for (let idx = 0; idx < chunkCount; idx++) {
        if (pos + 16 > u8.length) throw new Error(`Truncated E2EE envelope at chunk ${idx}.`);
        const ctLen = view.getUint32(pos, false);
        pos += 4;
        if (pos + 12 + ctLen > u8.length) throw new Error(`Corrupted E2EE chunk length at chunk ${idx}.`);
        const iv = u8.subarray(pos, pos + 12);
        const ct = u8.subarray(pos + 12, pos + 12 + ctLen);
        pos += 12 + ctLen;
        const isFinal = idx === (chunkCount - 1) ? 1 : 0;
        const aad = utf8Encode(`chunk|${fileId}|${suite.id}|${idx}|${isFinal}`);
        const pt = await aesGcmDecrypt(dek, iv, ct, aad);
        plainChunks.push(pt);
      }
      if (pos !== u8.length) {
        throw new Error('Unexpected trailing bytes after final E2EE chunk.');
      }

      const fullPlain = concatBytes(...plainChunks);
      // Security (AUD-2026-10): Enforce exact decrypted byte length against authenticated metadata (never silently clamp)
      const expectedPad = (typeof meta.pad_len === 'number' && Number.isInteger(meta.pad_len) && meta.pad_len >= 0) ? meta.pad_len : 0;
      if (typeof meta.orig_size !== 'number' || !Number.isInteger(meta.orig_size) || meta.orig_size < 0
          || fullPlain.length !== (meta.orig_size + expectedPad)) {
        throw new Error('E2EE decrypted payload length does not match authenticated metadata.');
      }
      const origSize = meta.orig_size;
      return {
        bytes: origSize < fullPlain.length ? fullPlain.slice(0, origSize) : fullPlain,
        origName: String(meta.orig_name || ''),
        origMime: String(meta.orig_mime || 'application/octet-stream'),
        suiteId: suite.id,
        padLen: Math.max(0, fullPlain.length - origSize)
      };
    } finally {
      zeroize(dek);
    }
  }

  /**
   * Unwraps a single file's 32-byte DEK and encrypted metadata from its ~400-byte ATE2 JSON header.
   */
  async function unwrapFileDekFromHeader(header, folderKeyBytes) {
    if (!header || typeof header !== 'object') {
      throw new Error('Missing ATE2 header.');
    }
    const suite = assertAllowedSuite(header.suite_id);
    const fileId = String(header.file_id || '');
    const dekWrapKey = await hkdfDeriveBytes(folderKeyBytes, fromBase64(header.dek_salt_b64), `atelier-dek-v1:${suite.id}`, suite.hash, 32);
    let dek;
    try {
      dek = await aesGcmDecrypt(dekWrapKey, fromBase64(header.dek_iv_b64), fromBase64(header.dek_ct_b64), utf8Encode(`dek|${fileId}|${suite.id}`));
    } finally {
      zeroize(dekWrapKey);
    }
    const metaRaw = await aesGcmDecrypt(dek, fromBase64(header.meta_iv_b64), fromBase64(header.meta_ct_b64), utf8Encode(`meta|${fileId}|${suite.id}`));
    const meta = JSON.parse(utf8Decode(metaRaw));
    return {
      dek,
      origName: String(meta.orig_name || ''),
      origMime: String(meta.orig_mime || 'application/octet-stream'),
      origSize: Number(meta.orig_size) || 0,
      suiteId: suite.id
    };
  }

  /**
   * Decrypts an `ATE2` v1 envelope directly using its per-file 32-byte DEK
   * (used by Zero-Knowledge `#k=...` public shares without ever exposing `homeFolderKey`).
   */
  async function decryptFileBytesWithDek(envelopeBytes, dekBytes) {
    const u8 = envelopeBytes instanceof Uint8Array ? envelopeBytes : new Uint8Array(envelopeBytes);
    if (!isEncryptedEnvelope(u8)) {
      throw new Error('Data is not an ATELIER_E2EE_v1 envelope.');
    }
    const dek = dekBytes instanceof Uint8Array ? dekBytes : new Uint8Array(dekBytes);
    if (dek.length !== 32) {
      throw new Error('Invalid 256-bit DEK length.');
    }
    const view = new DataView(u8.buffer, u8.byteOffset, u8.byteLength);
    const headerLen = view.getUint32(5, false);
    if (headerLen <= 0 || 9 + headerLen > u8.length) {
      throw new Error('Corrupted E2EE envelope header.');
    }
    const header = JSON.parse(utf8Decode(u8.subarray(9, 9 + headerLen)));
    const suite = assertAllowedSuite(header.suite_id);
    const fileId = String(header.file_id || '');
    const chunkCount = Number(header.chunk_count);
    // Security (AUD-2026-10): Reject zero/negative/non-integer chunk_count
    if (!Number.isInteger(chunkCount) || chunkCount < 1 || chunkCount > 1000000) {
      throw new Error('Invalid ATE2 chunk_count in envelope header.');
    }

    const metaRaw = await aesGcmDecrypt(dek, fromBase64(header.meta_iv_b64), fromBase64(header.meta_ct_b64), utf8Encode(`meta|${fileId}|${suite.id}`));
    const meta = JSON.parse(utf8Decode(metaRaw));

    const plainChunks = [];
    let pos = 9 + headerLen;
    for (let idx = 0; idx < chunkCount; idx++) {
      if (pos + 16 > u8.length) throw new Error(`Truncated E2EE envelope at chunk ${idx}.`);
      const ctLen = view.getUint32(pos, false);
      pos += 4;
      if (pos + 12 + ctLen > u8.length) throw new Error(`Corrupted E2EE chunk length at chunk ${idx}.`);
      const iv = u8.subarray(pos, pos + 12);
      const ct = u8.subarray(pos + 12, pos + 12 + ctLen);
      pos += 12 + ctLen;
      const isFinal = idx === (chunkCount - 1) ? 1 : 0;
      const aad = utf8Encode(`chunk|${fileId}|${suite.id}|${idx}|${isFinal}`);
      const pt = await aesGcmDecrypt(dek, iv, ct, aad);
      plainChunks.push(pt);
    }
    if (pos !== u8.length) {
      throw new Error('Unexpected trailing bytes after final E2EE chunk.');
    }

    const fullPlain = concatBytes(...plainChunks);
    const expectedPad = (typeof meta.pad_len === 'number' && Number.isInteger(meta.pad_len) && meta.pad_len >= 0) ? meta.pad_len : 0;
    if (typeof meta.orig_size !== 'number' || !Number.isInteger(meta.orig_size) || meta.orig_size < 0
        || fullPlain.length !== (meta.orig_size + expectedPad)) {
      throw new Error('E2EE decrypted payload length does not match authenticated metadata.');
    }
    const origSize = meta.orig_size;
    return {
      bytes: origSize < fullPlain.length ? fullPlain.slice(0, origSize) : fullPlain,
      origName: String(meta.orig_name || ''),
      origMime: String(meta.orig_mime || 'application/octet-stream'),
      suiteId: suite.id,
      padLen: Math.max(0, fullPlain.length - origSize)
    };
  }

  /**
   * Builds a Zero-Knowledge Share Keyring encrypted with a fresh random 256-bit `shareKey`
   * destined for the URL fragment `#k=...` (never transmitted to the server).
   * Only per-file DEKs inside `targetPath` are sealed — `homeFolderKey` is NEVER exposed.
   */
  async function createZeroKnowledgeShareKeyring(targetPath, headerEntries, resolveKeyFn) {
    const scope = String(targetPath || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
    const items = {};
    let encryptedCount = 0;

    for (const entry of (Array.isArray(headerEntries) ? headerEntries : [])) {
      if (!entry || !entry.is_encrypted || !entry.header) continue;
      const fk = typeof resolveKeyFn === 'function' ? resolveKeyFn(entry.full_path || scope) : resolveKeyFn;
      if (!(fk instanceof Uint8Array) || fk.length !== 32) {
        throw new Error('Missing unlocked E2EE folder key for shared path.');
      }
      const unwrapped = await unwrapFileDekFromHeader(entry.header, fk);
      try {
        items[String(entry.rel_item)] = {
          dek_b64: toBase64(unwrapped.dek),
          name: unwrapped.origName || String(entry.rel_item),
          mime: unwrapped.origMime || 'application/octet-stream',
          size: unwrapped.origSize || Number(entry.size) || 0
        };
        encryptedCount++;
      } finally {
        zeroize(unwrapped.dek);
      }
    }

    const shareKey = randBytes(32);
    const payloadBytes = utf8Encode(JSON.stringify({ v: 1, scope, items }));
    try {
      const aad = utf8Encode(`atelier-e2ee-share-v1|${scope}`);
      const enc = await aesGcmEncrypt(shareKey, payloadBytes, aad);
      return {
        shareKeyB64Url: toBase64Url(shareKey),
        keyringBlob: {
          v: 1,
          scope,
          iv_b64: toBase64(enc.iv),
          ct_b64: toBase64(enc.ct)
        },
        encryptedCount,
        totalCount: Array.isArray(headerEntries) ? headerEntries.length : 0
      };
    } finally {
      zeroize(payloadBytes);
      zeroize(shareKey);
    }
  }

  /**
   * Opens a Zero-Knowledge Share Keyring using the `#k=...` fragment key in the recipient's browser.
   */
  async function openZeroKnowledgeShareKeyring(keyringBlob, shareKeyB64Url) {
    if (!keyringBlob || typeof keyringBlob !== 'object' || !keyringBlob.iv_b64 || !keyringBlob.ct_b64) {
      throw new Error('Missing or invalid E2EE share keyring.');
    }
    const shareKey = fromBase64Url(shareKeyB64Url);
    if (shareKey.length !== 32) {
      zeroize(shareKey);
      throw new Error('Invalid Zero-Knowledge share key length.');
    }
    let raw = null;
    try {
      const scope = String(keyringBlob.scope || '');
      const aad = utf8Encode(`atelier-e2ee-share-v1|${scope}`);
      raw = await aesGcmDecrypt(shareKey, fromBase64(keyringBlob.iv_b64), fromBase64(keyringBlob.ct_b64), aad);
      const parsed = JSON.parse(utf8Decode(raw));
      if (!parsed || typeof parsed !== 'object' || typeof parsed.items !== 'object') {
        throw new Error('Corrupted E2EE share keyring payload.');
      }
      return parsed;
    } finally {
      if (raw instanceof Uint8Array) zeroize(raw);
      zeroize(shareKey);
    }
  }

  // =========================================================================
  // RUNTIME SERVICE & ZERO-KNOWLEDGE VAULT SESSION MANAGER
  // =========================================================================

  class E2eeCryptoService {
    // Security (SEC-2026-C06): Encapsulate volatile RAM key material in a true ES private field
    // so window.sys.e2ee._session NEVER exposes homeFolderKey, vaultRootKey, or privateKey.
    #session = null;

    constructor() {
      this._policy = window.ATELIER_CRYPTO_POLICY || null;
      this._bundleCache = null;
      this._objectUrls = new Map();
      this._thumbUrls = new Map();
      this._manifestCache = new Map();

      if (window.EventBus && typeof window.EventBus.on === 'function') {
        window.EventBus.on('auth:changed', () => {
          this.lock();
          this._bundleCache = null;
        });
        window.EventBus.on('fs:changed', (payload) => {
          const p = (payload && typeof payload === 'object') ? (payload.path || payload.file || null) : null;
          this.invalidatePathCache(p);
        });
      }
      if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
        window.addEventListener('beforeunload', () => this.lock());
      }
    }

    getPolicy() {
      return this._policy || window.ATELIER_CRYPTO_POLICY || {
        user_storage_mode: 'standard_webdav',
        active_suite_id: 'p384-mlkem1024-aes256gcm-sha384',
        chunk_size_mb: 2
      };
    }

    setPolicy(policy) {
      if (policy && typeof policy === 'object') {
        this._policy = policy;
        window.ATELIER_CRYPTO_POLICY = policy;
        if (window.EventBus && typeof window.EventBus.emit === 'function') {
          window.EventBus.emit('e2ee:policy_changed', policy);
        }
      }
    }

    isE2eeActive() {
      return this.getPolicy().user_storage_mode === 'e2ee_encrypted';
    }

    isOpaqueManifestEnabled() {
      return Boolean(this.isE2eeActive() && this.getPolicy().opaque_metadata_manifest);
    }

    isOpaqueBlobName(nameOrPath) {
      const base = String(nameOrPath || '').split('/').filter(Boolean).pop() || '';
      return /^e2ee_[0-9a-f]{32}\.ate2$/i.test(base);
    }

    generateOpaqueBlobName() {
      const bytes = randBytes(16);
      const hex = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
      return `e2ee_${hex}.ate2`;
    }

    isUserSpacePath(relPath) {
      const clean = String(relPath || '').replace(/\\/g, '/').replace(/^\/+/, '');
      return clean === 'users' || clean.startsWith('users/');
    }

    isUnlocked() {
      return Boolean(this.#session && this.#session.homeFolderKey instanceof Uint8Array);
    }

    lock() {
      if (this.#session) {
        zeroize(this.#session.vaultRootKey);
        zeroize(this.#session.homeFolderKey);
        if (this.#session.folderKeys instanceof Map) {
          this.#session.folderKeys.forEach(k => zeroize(k));
          this.#session.folderKeys.clear();
        }
        this.#session = null;
      }
      if (typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
        this._objectUrls.forEach(u => { try { URL.revokeObjectURL(u); } catch (e) {} });
        this._thumbUrls.forEach(u => { try { URL.revokeObjectURL(u); } catch (e) {} });
      }
      this._objectUrls.clear();
      this._thumbUrls.clear();
      this._manifestCache.clear();
      this._searchIndexMem = null;
      if (window.EventBus && typeof window.EventBus.emit === 'function') {
        window.EventBus.emit('e2ee:locked');
      }
    }

    async createShareKeyringForPath(targetPath) {
      if (!this.isUnlocked()) {
        const ok = await this.ensureUnlocked();
        if (!ok || !this.isUnlocked()) {
          throw new Error('E2EE vault must be unlocked to create a Zero-Knowledge share link.');
        }
      }
      const api = window.sys && window.sys.api;
      if (!api) throw new Error('SyscallClient unavailable.');
      const res = await api.get('crypto_read_ate2_headers', { path: targetPath });
      if (!res || !res.success) {
        throw new Error((res && res.error) || 'Failed to read ATE2 headers for share.');
      }
      return createZeroKnowledgeShareKeyring(
        res.path || targetPath,
        res.files || [],
        (fullPath) => this.#getFolderKeyForPath(fullPath)
      );
    }

    _resolveCurrentUserId(bundle = null) {
      const sharesUser = (window.sys && window.sys.shares && typeof window.sys.shares.getCurrentUser === 'function')
        ? window.sys.shares.getCurrentUser()
        : null;
      const curUser = sharesUser || window.ATELIER_CURRENT_USER || null;
      if (curUser && curUser.id != null && curUser.id !== '') {
        return String(curUser.id);
      }
      if (bundle && bundle.owner_user_id != null && bundle.owner_user_id !== '') {
        return String(bundle.owner_user_id);
      }
      return '';
    }

    _resolveEffectiveHomeDir(bundle = null) {
      const localHome = this._resolveCurrentHomeDir();
      if (localHome) return localHome;
      if (this.#session && this.#session.homeDir) {
        return normalizeVfsPath(this.#session.homeDir);
      }
      if (bundle && bundle.home_dir) {
        return normalizeVfsPath(bundle.home_dir);
      }
      return '';
    }

    hasFolderKeyForPath(relPath) {
      return this.#getFolderKeyForPath(relPath) instanceof Uint8Array;
    }

    #getFolderKeyForPath(relPath) {
      if (!this.#session) return null;
      const clean = normalizeVfsPath(relPath);
      if (!clean || clean.includes('..')) return null;

      const homeDir = this._resolveEffectiveHomeDir();
      // Security (SEC-2026-C03): User's own homeDir ALWAYS uses the vaultRootKey-authenticated homeFolderKey.
      // Shared folderKeys can NEVER shadow or override homeDir.
      if (homeDir && isPathWithinDir(clean, homeDir)) {
        return this.#session.homeFolderKey;
      }

      // Security (SEC-2026-C03): Longest-prefix match on shared folderKeys, strictly excluding homeDir overlaps and 'users' root
      let bestFolder = '';
      let bestKey = null;
      if (this.#session.folderKeys instanceof Map) {
        for (const [folder, key] of this.#session.folderKeys.entries()) {
          const normFolder = normalizeVfsPath(folder);
          if (!normFolder || normFolder === 'users' || normFolder.includes('..')) continue;
          if (homeDir && doPathsOverlap(normFolder, homeDir)) continue;
          if (isPathWithinDir(clean, normFolder) && normFolder.length > bestFolder.length) {
            bestFolder = normFolder;
            bestKey = key;
          }
        }
      }
      if (bestKey instanceof Uint8Array) {
        return bestKey;
      }

      // Security (SEC-2026-C03): Fail-closed for foreign paths outside homeDir when homeDir is known
      if (homeDir) {
        return null;
      }
      return this.#session.homeFolderKey;
    }

    async refreshBundle() {
      const api = window.sys && window.sys.api;
      if (!api) return null;
      const res = await api.get('crypto_get_vault_bundle');
      if (res && res.success) {
        this._lastBundleError = null;
        if (res.policy) this.setPolicy(res.policy);
        this._bundleCache = res;
        return res;
      }
      this._lastBundleError = (res && res.error) ? String(res.error) : 'HTTP 401';
      return null;
    }

    async initializeUserVault(passphrase, recoveryObj, recoveryConfirmed) {
      const api = window.sys && window.sys.api;
      if (!api) throw new Error('SyscallClient unavailable.');
      const policy = this.getPolicy();
      const suiteId = policy.active_suite_id || 'p384-mlkem1024-aes256gcm-sha384';

      const salt = randBytes(32);
      const { keyBytes: masterKey, kdfParams } = await deriveMasterKey(passphrase, salt, policy);
      const identity = await generateIdentityKeys(suiteId);
      const vaultRootKey = randBytes(32);
      const homeFolderKey = randBytes(32);
      const homeDir = this._resolveEffectiveHomeDir(this._bundleCache && this._bundleCache.bundle);
      const ownerUserId = this._resolveCurrentUserId(this._bundleCache && this._bundleCache.bundle);

      // Security (SEC-2026-C03): Bind SHA-384(homeFolderKey) inside vaultRootKey-encrypted privateKey
      // and wrap homeFolderKey directly under vaultRootKey (authenticated AEAD, NEVER public-key KEM)
      identity.privateKey.home_key_sha384 = await computeKeySha384B64u(homeFolderKey);

      // AUD-J-04: v2 immutable VaultRootKey indirection so recovery keys survive unlimited PQ suite upgrades
      const privBytes = utf8Encode(JSON.stringify(identity.privateKey));
      let encRk, encPriv, encRecovery, wrappedHome;
      try {
        encRk = await aesGcmEncrypt(masterKey, vaultRootKey, utf8Encode('atelier-rk-v2'));
        encPriv = await aesGcmEncrypt(vaultRootKey, privBytes, utf8Encode(`atelier-priv-v2:${suiteId}`));
        encRecovery = await aesGcmEncrypt(recoveryObj.rawBytes, vaultRootKey, utf8Encode('atelier-recovery-v2'));
        wrappedHome = await wrapHomeFolderKeyWithVaultRoot(homeFolderKey, vaultRootKey, {
          owner_user_id: ownerUserId,
          home_dir: homeDir
        });
      } finally {
        zeroize(masterKey);
        zeroize(privBytes);
      }

      const res = await api.post('crypto_register_vault', {
        vault: {
          suite_id: suiteId,
          public_key: identity.publicKey,
          key_salt: toBase64(salt),
          kdf_params: kdfParams,
          wrapped_private_key: JSON.stringify({
            v: 2,
            rk_iv_b64: toBase64(encRk.iv),
            rk_ct_b64: toBase64(encRk.ct),
            pk_iv_b64: toBase64(encPriv.iv),
            pk_ct_b64: toBase64(encPriv.ct)
          }),
          wrapped_recovery_key: JSON.stringify({
            v: 2,
            iv_b64: toBase64(encRecovery.iv),
            ct_b64: toBase64(encRecovery.ct)
          }),
          wrapped_home_folder_key: JSON.stringify(wrappedHome),
          recovery_confirmed: Boolean(recoveryConfirmed),
          migration_status: 'pending'
        }
      });

      if (!res || !res.success) {
        zeroize(vaultRootKey);
        zeroize(homeFolderKey);
        throw new Error((res && res.error) || 'Failed to register Zero-Knowledge vault.');
      }

      this.#session = {
        suiteId,
        fingerprint: (res.bundle && res.bundle.fingerprint) || res.fingerprint || null,
        ownerUserId: ownerUserId || ((res.bundle && res.bundle.owner_user_id != null) ? String(res.bundle.owner_user_id) : ''),
        homeDir: homeDir || normalizeVfsPath((res.bundle && res.bundle.home_dir) || ''),
        publicKey: identity.publicKey,
        privateKey: identity.privateKey,
        vaultRootKey,
        homeFolderKey,
        folderKeys: new Map(),
        folderKeyVersions: new Map()
      };
      if (window.EventBus && typeof window.EventBus.emit === 'function') {
        window.EventBus.emit('e2ee:unlocked', { suiteId });
      }
      return res;
    }

    async unlockWithPassphrase(passphrase, bundleRes = null) {
      const data = bundleRes || await this.refreshBundle();
      if (!data || !data.initialized || !data.bundle) {
        throw new Error('Vault is not initialized.');
      }
      const b = data.bundle;
      const suiteId = b.suite_id;
      const salt = fromBase64(b.key_salt);
      const kdfPolicy = Object.assign({}, this.getPolicy(), {
        active_suite_id: suiteId,
        pbkdf2_iterations: (b.kdf_params && b.kdf_params.iterations) || this.getPolicy().pbkdf2_iterations
      });
      const { keyBytes: masterKey } = await deriveMasterKey(passphrase, salt, kdfPolicy);
      const encPriv = JSON.parse(b.wrapped_private_key);
      let privateKey;
      let vaultRootKey = null;
      let plain = null;
      try {
        if (encPriv && encPriv.v === 2 && encPriv.rk_iv_b64 && encPriv.rk_ct_b64) {
          vaultRootKey = await aesGcmDecrypt(masterKey, fromBase64(encPriv.rk_iv_b64), fromBase64(encPriv.rk_ct_b64), utf8Encode('atelier-rk-v2'));
          plain = await aesGcmDecrypt(vaultRootKey, fromBase64(encPriv.pk_iv_b64), fromBase64(encPriv.pk_ct_b64), utf8Encode(`atelier-priv-v2:${suiteId}`));
        } else {
          plain = await aesGcmDecrypt(masterKey, fromBase64(encPriv.iv_b64), fromBase64(encPriv.ct_b64), utf8Encode(`atelier-priv-v1:${suiteId}`));
        }
        privateKey = JSON.parse(utf8Decode(plain));
      } catch (err) {
        zeroize(vaultRootKey);
        throw err;
      } finally {
        zeroize(masterKey);
        zeroize(plain);
      }
      return this._activateSession(data, privateKey, passphrase, vaultRootKey);
    }

    async unlockWithRecoveryKey(recoveryFormatted, newPassphrase = null, bundleRes = null) {
      const data = bundleRes || await this.refreshBundle();
      if (!data || !data.initialized || !data.bundle) {
        throw new Error('Vault is not initialized.');
      }
      const b = data.bundle;
      const suiteId = b.suite_id;
      const recBytes = parseRecoveryKey(recoveryFormatted);
      const encRec = JSON.parse(b.wrapped_recovery_key);
      let privateKey;
      let vaultRootKey = null;
      let plain = null;
      try {
        if (encRec && encRec.v === 2) {
          vaultRootKey = await aesGcmDecrypt(recBytes, fromBase64(encRec.iv_b64), fromBase64(encRec.ct_b64), utf8Encode('atelier-recovery-v2'));
          const encPriv = JSON.parse(b.wrapped_private_key);
          plain = await aesGcmDecrypt(vaultRootKey, fromBase64(encPriv.pk_iv_b64), fromBase64(encPriv.pk_ct_b64), utf8Encode(`atelier-priv-v2:${suiteId}`));
        } else {
          plain = await aesGcmDecrypt(recBytes, fromBase64(encRec.iv_b64), fromBase64(encRec.ct_b64), utf8Encode(`atelier-recovery-v1:${suiteId}`));
        }
        privateKey = JSON.parse(utf8Decode(plain));
      } catch (err) {
        zeroize(vaultRootKey);
        throw err;
      } finally {
        zeroize(recBytes);
        zeroize(plain);
      }
      return this._activateSession(data, privateKey, newPassphrase, vaultRootKey);
    }

    async _activateSession(data, privateKey, passphraseForRewrap = null, vaultRootKey = null) {
      const b = data.bundle;
      const homeDir = this._resolveEffectiveHomeDir(b);
      const ownerUserId = this._resolveCurrentUserId(b);

      // Security (SEC-2026-C03): On v2 vaults (with vaultRootKey), homeFolderKey MUST be AEAD-authenticated
      // under vaultRootKey (never unauthenticated public-key KEM) and match any privateKey commitment.
      let homeFolderKey;
      if (vaultRootKey instanceof Uint8Array) {
        homeFolderKey = await unwrapHomeFolderKeyWithVaultRoot(b.wrapped_home_folder_key, vaultRootKey, {
          owner_user_id: ownerUserId,
          home_dir: homeDir
        });
      } else {
        homeFolderKey = await decapsulateKeyWithIdentity(b.wrapped_home_folder_key, privateKey, {
          purpose: 'home_folder_key',
          folder_path: homeDir,
          owner_user_id: ownerUserId,
          strict: false
        });
      }
      if (privateKey && privateKey.home_key_sha384) {
        const actualHash = await computeKeySha384B64u(homeFolderKey);
        if (!constantTimeEqualStrings(actualHash, privateKey.home_key_sha384)) {
          zeroize(homeFolderKey);
          throw new Error('Home folder key cryptographic commitment mismatch (possible key substitution detected).');
        }
      }

      const folderKeys = new Map();
      const folderKeyVersions = new Map();
      if (Array.isArray(data.folder_keys)) {
        for (const fk of data.folder_keys) {
          try {
            const fkPath = normalizeVfsPath(fk && fk.folder_path);
            // Security (SEC-2026-C03): Reject empty, traversal, 'users' root, or any path overlapping user's homeDir
            if (!fkPath || fkPath === 'users' || fkPath.includes('..')) continue;
            if (homeDir && doPathsOverlap(fkPath, homeDir)) continue;
            const raw = await decapsulateKeyWithIdentity(fk.wrapped_folder_key, privateKey, {
              purpose: 'folder_key',
              folder_path: fkPath,
              owner_user_id: ownerUserId,
              strict: true
            });
            if (!(raw instanceof Uint8Array) || raw.length !== 32) {
              zeroize(raw);
              continue;
            }
            folderKeys.set(fkPath, raw);
            folderKeyVersions.set(fkPath, Number(fk.key_version) || 1);
          } catch (e) { /* skip unreadable or tampered share key */ }
        }
      }

      this.#session = {
        suiteId: b.suite_id,
        fingerprint: b.fingerprint || null,
        ownerUserId,
        homeDir,
        publicKey: b.public_key,
        privateKey,
        vaultRootKey,
        homeFolderKey,
        folderKeys,
        folderKeyVersions
      };

      // Crypto-agility: if SuperAdmin upgraded suite or triggered rewrap, automatically re-wrap keys with active suite
      if (data.needs_rewrap && passphraseForRewrap) {
        try {
          await this.rewrapSessionToActiveSuite(passphraseForRewrap, b.wrapped_recovery_key);
        } catch (e) { /* non-fatal on unlock */ }
      }

      if (window.EventBus && typeof window.EventBus.emit === 'function') {
        window.EventBus.emit('e2ee:unlocked', { suiteId: this.#session.suiteId });
      }
      return true;
    }

    async rewrapSessionToActiveSuite(passphrase, existingWrappedRecovery = '') {
      if (!this.#session) return false;
      const api = window.sys && window.sys.api;
      if (!api) return false;
      const policy = this.getPolicy();
      const targetSuite = policy.active_suite_id || 'p384-mlkem1024-aes256gcm-sha384';

      const newIdentity = await generateIdentityKeys(targetSuite);
      const homeDir = this._resolveEffectiveHomeDir();
      const ownerUserId = this.#session.ownerUserId != null ? String(this.#session.ownerUserId) : this._resolveCurrentUserId();
      newIdentity.privateKey.home_key_sha384 = await computeKeySha384B64u(this.#session.homeFolderKey);

      const salt = randBytes(32);
      const { keyBytes: masterKey, kdfParams } = await deriveMasterKey(passphrase, salt, policy);
      const privBytes = utf8Encode(JSON.stringify(newIdentity.privateKey));

      let wrappedPrivateStr;
      let wrappedRecoveryStr = existingWrappedRecovery;
      let wrappedHome;
      try {
        if (this.#session.vaultRootKey instanceof Uint8Array) {
          // AUD-J-04: Re-wrap private key under the immutable vaultRootKey so existingWrappedRecovery remains 100% valid!
          const encRk = await aesGcmEncrypt(masterKey, this.#session.vaultRootKey, utf8Encode('atelier-rk-v2'));
          const encPriv = await aesGcmEncrypt(this.#session.vaultRootKey, privBytes, utf8Encode(`atelier-priv-v2:${targetSuite}`));
          wrappedPrivateStr = JSON.stringify({
            v: 2,
            rk_iv_b64: toBase64(encRk.iv),
            rk_ct_b64: toBase64(encRk.ct),
            pk_iv_b64: toBase64(encPriv.iv),
            pk_ct_b64: toBase64(encPriv.ct)
          });
          // SEC-2026-C03: Keep homeFolderKey AEAD-authenticated under vaultRootKey
          wrappedHome = await wrapHomeFolderKeyWithVaultRoot(this.#session.homeFolderKey, this.#session.vaultRootKey, {
            owner_user_id: ownerUserId,
            home_dir: homeDir
          });
        } else {
          // Legacy v1 vault without vaultRootKey
          const encPriv = await aesGcmEncrypt(masterKey, privBytes, utf8Encode(`atelier-priv-v1:${targetSuite}`));
          wrappedPrivateStr = JSON.stringify({ iv_b64: toBase64(encPriv.iv), ct_b64: toBase64(encPriv.ct) });
          if (!wrappedRecoveryStr) {
            wrappedRecoveryStr = wrappedPrivateStr;
          }
          wrappedHome = await encapsulateKeyForRecipient(this.#session.homeFolderKey, newIdentity.publicKey, targetSuite, {
            purpose: 'home_folder_key',
            folder_path: homeDir,
            owner_user_id: ownerUserId
          });
        }
      } finally {
        zeroize(masterKey);
        zeroize(privBytes);
      }

      // AUD-J-04 + SEC-2026-C03: Re-encapsulate ALL non-home shared folder keys with full v2 context binding
      const rewrapFolderKeys = [];
      if (this.#session.folderKeys instanceof Map && this.#session.folderKeys.size > 0) {
        for (const [folderPath, rawFolderKey] of this.#session.folderKeys.entries()) {
          try {
            const normFolder = normalizeVfsPath(folderPath);
            if (!normFolder || normFolder === 'users' || (homeDir && doPathsOverlap(normFolder, homeDir))) continue;
            const wrappedFk = await encapsulateKeyForRecipient(rawFolderKey, newIdentity.publicKey, targetSuite, {
              purpose: 'folder_key',
              folder_path: normFolder,
              owner_user_id: ownerUserId
            });
            rewrapFolderKeys.push({
              folder_path: normFolder,
              wrapped_folder_key: JSON.stringify(wrappedFk)
            });
          } catch (e) { /* keep remaining folder keys progressing */ }
        }
      }

      const vaultPayload = {
        suite_id: targetSuite,
        public_key: newIdentity.publicKey,
        key_salt: toBase64(salt),
        kdf_params: kdfParams,
        wrapped_private_key: wrappedPrivateStr,
        wrapped_recovery_key: wrappedRecoveryStr,
        wrapped_home_folder_key: JSON.stringify(wrappedHome),
        rewrap_folder_keys: rewrapFolderKeys,
        recovery_confirmed: true,
        migration_status: 'completed'
      };
      if (this.#session.fingerprint) {
        vaultPayload.expected_previous_fingerprint = this.#session.fingerprint;
      }

      const res = await api.post('crypto_register_vault', { vault: vaultPayload });
      if (res && res.success) {
        this.#session.suiteId = targetSuite;
        this.#session.fingerprint = (res.bundle && res.bundle.fingerprint) || res.fingerprint || this.#session.fingerprint;
        this.#session.publicKey = newIdentity.publicKey;
        this.#session.privateKey = newIdentity.privateKey;
        if (this.#session.folderKeyVersions instanceof Map) {
          for (const item of rewrapFolderKeys) {
            this.#session.folderKeyVersions.set(item.folder_path, (this.#session.folderKeyVersions.get(item.folder_path) || 1) + 1);
          }
        }
        return true;
      }
      return false;
    }

    /**
     * Encrypts a Blob/File transparently before uploading to a user space in E2EE mode.
     * Returns original blob untouched for `storage/media/` or when E2EE mode is off.
     */
    async encryptBlobForPath(blob, targetDir, fileName) {
      if (!this.isE2eeActive() || !this.isUserSpacePath(targetDir)) {
        return { blob, encrypted: false };
      }
      const unlocked = await this.ensureUnlocked();
      if (!unlocked) {
        throw new Error('E2EE vault is locked.');
      }
      const folderKey = this.#getFolderKeyForPath(targetDir);
      if (!(folderKey instanceof Uint8Array)) {
        throw new Error(`No authorized E2EE folder key available for path '${targetDir}'.`);
      }
      const plainBytes = new Uint8Array(await blob.arrayBuffer());
      if (isEncryptedEnvelope(plainBytes)) {
        return { blob, encrypted: true };
      }
      const envBytes = await encryptFileBytes(plainBytes, folderKey, {
        orig_name: fileName || (blob && blob.name) || 'file',
        orig_mime: (blob && blob.type) || 'application/octet-stream'
      }, this.getPolicy());
      return {
        blob: new Blob([envBytes], { type: 'application/octet-stream' }),
        encrypted: true
      };
    }

    /**
     * Decrypts bytes downloaded from a user space if they carry the `ATE2` E2EE envelope.
     */
    async decryptBytesForPath(bytes, filePath) {
      const u8 = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
      if (!isEncryptedEnvelope(u8)) {
        return { bytes: u8, encrypted: false, origName: '', origMime: '' };
      }
      const unlocked = await this.ensureUnlocked();
      if (!unlocked) {
        throw new Error('E2EE vault is locked.');
      }
      const folderKey = this.#getFolderKeyForPath(filePath);
      if (!(folderKey instanceof Uint8Array)) {
        throw new Error(`No authorized E2EE folder key available for path '${filePath}'.`);
      }
      const dec = await decryptFileBytes(u8, folderKey);
      return { bytes: dec.bytes, encrypted: true, origName: dec.origName, origMime: dec.origMime };
    }

    /**
     * Resolves a file URL for native viewers (`image-viewer`, `video-player`, `audio-player`, `doc-viewer`, QuickLook).
     * Transparently fetches & decrypts `ATE2` envelopes in RAM and returns a revocable `blob:` URL.
     * For plaintext files or public gallery (`storage/media/`), returns `fileUrl` untouched.
     */
    async resolveFileObjectUrl(fileUrl, filePath, mimeHint = '') {
      const url = fileUrl || (filePath ? `system/endpoints/thumb.php?file=${encodeURIComponent(filePath)}&raw=1` : '');
      if (!url || !this.isUserSpacePath(filePath)) return url;
      const api = window.sys && window.sys.api;
      if (!api || typeof api.getArrayBuffer !== 'function') return url;

      const cleanPath = String(filePath || '').replace(/\\/g, '/').replace(/^\/+/, '');
      const cacheKey = `${cleanPath}|${url}`;
      if (this._objectUrls.has(cacheKey)) {
        return this._objectUrls.get(cacheKey);
      }

      const fetchUrl = url + (url.includes('?') ? '&' : '?') + '_e2ee=' + Date.now();
      const buf = await api.getArrayBuffer(fetchUrl, { cache: 'no-store' });
      const u8 = new Uint8Array(buf);
      if (!isEncryptedEnvelope(u8)) {
        return url;
      }
      const dec = await this.decryptBytesForPath(u8, filePath);
      const guessed = this._guessMimeFromPath(filePath);
      const safeHint = sanitizeBlobMime(mimeHint, '');
      const safeOrig = sanitizeBlobMime(dec.origMime, '');
      const safeGuessed = sanitizeBlobMime(guessed, 'application/octet-stream');
      // Security (SEC-2026-C06): Never allow untrusted ATE2 orig_mime to override a caller's safe mimeHint
      // or escalate to any active web MIME (HTML/SVG/XML/JS). Verify %PDF- magic bytes for PDFs.
      let mime = (mimeHint && safeHint !== 'application/octet-stream')
        ? safeHint
        : ((safeOrig && safeOrig !== 'application/octet-stream') ? safeOrig : safeGuessed);
      if (mime === 'application/pdf' && !hasPdfMagicBytes(dec.bytes)) {
        mime = 'application/octet-stream';
      }
      const blob = new Blob([dec.bytes], { type: mime });
      const objUrl = URL.createObjectURL(blob);
      this._objectUrls.set(cacheKey, objUrl);
      return objUrl;
    }

    /**
     * Fetches a text/Markdown/code file and transparently decrypts `ATE2` if encrypted.
     */
    async fetchDecryptedText(fileUrl, filePath) {
      const api = window.sys && window.sys.api;
      if (!api) throw new Error('API client unavailable.');
      const url = fileUrl || `system/endpoints/thumb.php?file=${encodeURIComponent(filePath)}&raw=1`;
      if (!this.isUserSpacePath(filePath) || typeof api.getArrayBuffer !== 'function') {
        return api.getText(url, { cache: 'no-store' });
      }
      const fetchUrl = url + (url.includes('?') ? '&' : '?') + '_e2ee=' + Date.now();
      const buf = await api.getArrayBuffer(fetchUrl, { cache: 'no-store' });
      const u8 = new Uint8Array(buf);
      if (!isEncryptedEnvelope(u8)) {
        return utf8Decode(u8);
      }
      const dec = await this.decryptBytesForPath(u8, filePath);
      return utf8Decode(dec.bytes);
    }

    /**
     * Saves a text/Markdown document: encrypts into `ATE2` when saving inside an E2EE user space,
     * otherwise delegates directly to `api.fs.saveTextFile`.
     */
    async saveEncryptedTextFile(filePath, text) {
      const api = window.sys && window.sys.api;
      if (!api) throw new Error('API client unavailable.');
      if (!this.isE2eeActive() || !this.isUserSpacePath(filePath)) {
        return api.fs.saveTextFile(filePath, text);
      }
      const clean = String(filePath || '').replace(/\\/g, '/').replace(/^\/+/, '');
      const idx = clean.lastIndexOf('/');
      const dir = idx >= 0 ? clean.slice(0, idx) : '';
      const name = idx >= 0 ? clean.slice(idx + 1) : clean;
      const blob = new Blob([utf8Encode(String(text ?? ''))], { type: 'text/plain;charset=utf-8' });
      const enc = await this.encryptBlobForPath(blob, dir, name);
      const fd = new FormData();
      fd.append('dir', dir);
      fd.append('overwrite', '1');
      fd.append('file', enc.blob, name);
      const res = await api.upload('upload_file', fd);
      this._invalidateCachedUrlForPath(clean);
      return res;
    }

    /**
     * Downloads a file cleanly: if encrypted (`ATE2`), decrypts in RAM before triggering browser download.
     */
    async downloadDecryptedFile(filePath, fileName, fallbackUrl = '') {
      const api = window.sys && window.sys.api;
      const dlUrl = fallbackUrl || `system/endpoints/thumb.php?file=${encodeURIComponent(filePath)}&download=1`;
      const rawUrl = `system/endpoints/thumb.php?file=${encodeURIComponent(filePath)}&raw=1&_e2ee=${Date.now()}`;
      const triggerLink = (href, name) => {
        const a = document.createElement('a');
        a.href = href;
        a.download = name || (filePath ? filePath.split('/').pop() : 'download');
        document.body.appendChild(a);
        a.click();
        a.remove();
      };

      if (!this.isUserSpacePath(filePath) || !api || typeof api.getArrayBuffer !== 'function') {
        triggerLink(dlUrl, fileName);
        return;
      }
      const buf = await api.getArrayBuffer(rawUrl, { cache: 'no-store' });
      const u8 = new Uint8Array(buf);
      if (!isEncryptedEnvelope(u8)) {
        triggerLink(dlUrl, fileName);
        return;
      }
      const dec = await this.decryptBytesForPath(u8, filePath);
      // Security (SEC-2026-C06): Force inert application/octet-stream for decrypted download Blobs
      const blobUrl = URL.createObjectURL(new Blob([dec.bytes], { type: 'application/octet-stream' }));
      triggerLink(blobUrl, fileName || dec.origName);
      setTimeout(() => { try { URL.revokeObjectURL(blobUrl); } catch (e) {} }, 10000);
    }

    /**
     * Generates a 100% client-side resized thumbnail (Canvas) for E2EE images (Lot 2),
     * backed by an AES-256-GCM encrypted IndexedDB cache so reloads do not re-download HD images.
     * Never prompts for unlock while scrolling — returns null if vault is still locked.
     */
    async generateClientThumbnailUrl(filePath, fileUrl = '', mtime = 0) {
      if (!this.isUserSpacePath(filePath) || !this.isUnlocked()) return null;
      if (typeof document === 'undefined' || typeof Image === 'undefined') return null;
      const cacheKey = `${filePath}|${mtime}`;
      if (this._thumbUrls.has(cacheKey)) return this._thumbUrls.get(cacheKey);

      // 1. Try persistent AES-256-GCM encrypted IndexedDB thumbnail cache first
      try {
        const cached = await this._loadEncryptedThumbFromIdb(filePath, mtime);
        if (cached && cached.bytes && cached.bytes.length > 0) {
          const cachedMime = SAFE_RASTER_IMAGE_MIMES.has(String(cached.mime || '').toLowerCase()) ? String(cached.mime).toLowerCase() : 'image/webp';
          const cachedUrl = URL.createObjectURL(new Blob([cached.bytes], { type: cachedMime }));
          this._thumbUrls.set(cacheKey, cachedUrl);
          return cachedUrl;
        }
      } catch (e) {}

      const api = window.sys && window.sys.api;
      if (!api || typeof api.getArrayBuffer !== 'function') return null;
      try {
        const guessedImgMime = String(this._guessMimeFromPath(filePath) || '').toLowerCase();
        // Security (SEC-2026-C06): Never create active SVG/HTML/XML blob URLs in client thumbnail generator
        if (!SAFE_RASTER_IMAGE_MIMES.has(guessedImgMime)) return null;
        const baseUrl = fileUrl || `system/endpoints/thumb.php?file=${encodeURIComponent(filePath)}&raw=1`;
        const url = baseUrl + (baseUrl.includes('?') ? '&' : '?') + '_e2ee=' + (mtime || Date.now());
        const buf = await api.getArrayBuffer(url, { cache: 'no-store' });
        const u8 = new Uint8Array(buf);
        const plainBytes = isEncryptedEnvelope(u8) ? (await this.decryptBytesForPath(u8, filePath)).bytes : u8;
        const srcUrl = URL.createObjectURL(new Blob([plainBytes], { type: guessedImgMime }));
        try {
          const thumbBlob = await new Promise((resolve) => {
            const img = new Image();
            img.onload = () => {
              try {
                const maxDim = 360;
                const scale = Math.min(1, maxDim / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
                const w = Math.max(1, Math.round((img.naturalWidth || maxDim) * scale));
                const h = Math.max(1, Math.round((img.naturalHeight || maxDim) * scale));
                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext('2d');
                if (!ctx) { resolve(null); return; }
                ctx.drawImage(img, 0, 0, w, h);
                canvas.toBlob((tb) => resolve(tb || null), 'image/webp', 0.8);
              } catch (e) { resolve(null); }
            };
            img.onerror = () => resolve(null);
            img.src = srcUrl;
          });
          if (thumbBlob) {
            const thumbUrl = URL.createObjectURL(thumbBlob);
            this._thumbUrls.set(cacheKey, thumbUrl);
            // Persist encrypted thumbnail asynchronously in IndexedDB (never blocks render)
            if (typeof thumbBlob.arrayBuffer === 'function') {
              thumbBlob.arrayBuffer()
                .then((ab) => this._saveEncryptedThumbToIdb(filePath, mtime, new Uint8Array(ab), thumbBlob.type || 'image/webp'))
                .catch(() => {});
            }
            return thumbUrl;
          }
          return null;
        } finally {
          try { URL.revokeObjectURL(srcUrl); } catch (e) {}
        }
      } catch (e) {
        return null;
      }
    }

    /**
     * Public cache invalidation for decrypted Blob URLs & client Canvas thumbnails (called on save / fs:changed).
     */
    invalidatePathCache(relPath = null) {
      if (!relPath) {
        if (typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
          this._objectUrls.forEach(u => { try { URL.revokeObjectURL(u); } catch (e) {} });
          this._thumbUrls.forEach(u => { try { URL.revokeObjectURL(u); } catch (e) {} });
        }
        this._objectUrls.clear();
        this._thumbUrls.clear();
        return;
      }
      const clean = String(relPath).replace(/\\/g, '/').replace(/^\/+/, '');
      this._invalidateCachedUrlForPath(clean);
    }

    _invalidateCachedUrlForPath(cleanPath) {
      for (const [k, u] of this._objectUrls.entries()) {
        if (k.startsWith(cleanPath + '|')) {
          try { URL.revokeObjectURL(u); } catch (e) {}
          this._objectUrls.delete(k);
        }
      }
      for (const [k, u] of this._thumbUrls.entries()) {
        if (k.startsWith(cleanPath + '|')) {
          try { URL.revokeObjectURL(u); } catch (e) {}
          this._thumbUrls.delete(k);
        }
      }
    }

    _guessMimeFromPath(filePath) {
      const ext = (String(filePath || '').split('.').pop() || '').toLowerCase();
      const map = {
        jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif', avif: 'image/avif', bmp: 'image/bmp', svg: 'image/svg+xml',
        mp4: 'video/mp4', webm: 'video/webm', mov: 'video/quicktime', mkv: 'video/x-matroska',
        mp3: 'audio/mpeg', wav: 'audio/wav', ogg: 'audio/ogg', flac: 'audio/flac', m4a: 'audio/mp4',
        pdf: 'application/pdf', txt: 'text/plain', md: 'text/markdown', json: 'application/json', html: 'text/html', css: 'text/css', js: 'text/javascript', csv: 'text/csv'
      };
      return map[ext] || 'application/octet-stream';
    }

    _resolveCurrentHomeDir() {
      const sharesUser = (window.sys && window.sys.shares && typeof window.sys.shares.getCurrentUser === 'function')
        ? window.sys.shares.getCurrentUser()
        : null;
      const curUser = sharesUser || window.ATELIER_CURRENT_USER || null;
      let home = window.ATELIER_USER_HOME
        || (curUser && curUser.home_dir)
        || (curUser && curUser.username ? `users/${curUser.username}` : '')
        || (window.IS_ADMIN ? 'users/admin' : '');
      return String(home || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
    }

    async _collectHomeFiles(api, homeDir) {
      const files = [];
      const visited = new Set();
      const walk = async (dir) => {
        const cleanDir = String(dir || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
        if (!cleanDir || visited.has(cleanDir)) return;
        visited.add(cleanDir);
        const res = await api.get('get_gallery', { dir: cleanDir });
        if (!res || !res.success) return;
        const items = Array.isArray(res.files) ? res.files : (Array.isArray(res.items) ? res.items : []);
        for (const it of items) {
          if (it && it.path) {
            files.push({
              path: String(it.path),
              dir: cleanDir,
              name: it.name || String(it.path).split('/').pop(),
              mime: it.mime || this._guessMimeFromPath(it.path)
            });
          }
        }
        const subdirs = Array.isArray(res.directories)
          ? res.directories
          : (Array.isArray(res.folders) ? res.folders : []);
        for (const d of subdirs) {
          if (d && d.path) await walk(d.path);
        }
      };
      await walk(homeDir);
      return files;
    }

    async _uploadReplacedFile(api, dir, name, bytes, mimeType) {
      const blob = new Blob([bytes], { type: mimeType || 'application/octet-stream' });
      const fileObj = (typeof File === 'function')
        ? new File([blob], name, { type: mimeType || 'application/octet-stream' })
        : blob;
      if (bytes.length >= 4 * 1048576 && typeof api.uploadChunked === 'function') {
        return api.uploadChunked(fileObj, dir, { overwrite: true });
      }
      const fd = new FormData();
      fd.append('dir', dir);
      fd.append('overwrite', '1');
      fd.append('file', fileObj, name);
      return api.upload('upload_file', fd);
    }

    /**
     * Client-side migration of existing plaintext files in the current user's home directory.
     * Verifies cryptographic round-trip before overwriting each file on the server.
     */
    async migrateExistingHomeFiles(onProgress = null) {
      if (!this.isUnlocked()) return { encrypted: 0, total: 0, errors: 0, lastError: 'Vault is locked.' };
      const api = window.sys && window.sys.api;
      const homeDir = this._resolveCurrentHomeDir();
      if (!api || !homeDir || !this.isUserSpacePath(homeDir)) {
        return { encrypted: 0, total: 0, errors: 0, lastError: 'No user home directory resolved.' };
      }

      const files = await this._collectHomeFiles(api, homeDir);
      const total = files.length;
      let encrypted = 0;
      let errors = 0;
      let lastError = '';
      await api.post('crypto_update_migration_status', { status: total === 0 ? 'completed' : 'in_progress', encrypted_files: 0, total_files: total });

      for (const f of files) {
        try {
          const rawUrl = `system/endpoints/thumb.php?file=${encodeURIComponent(f.path)}&raw=1&t=${Date.now()}`;
          if (typeof api.getArrayBuffer !== 'function') {
            throw new Error('SyscallClient.getArrayBuffer is unavailable.');
          }
          const buf = await api.getArrayBuffer(rawUrl, { cache: 'no-store' });
          const u8 = new Uint8Array(buf);
          if (isEncryptedEnvelope(u8)) {
            encrypted++;
          } else {
            const folderKey = this.#getFolderKeyForPath(f.dir);
            if (!(folderKey instanceof Uint8Array)) {
              throw new Error(`No authorized E2EE folder key available for path '${f.dir}'.`);
            }
            const env = await encryptFileBytes(u8, folderKey, { orig_name: f.name, orig_mime: f.mime }, this.getPolicy());
            // Integrity self-check before overwriting server file
            const check = await decryptFileBytes(env, folderKey);
            if (check.bytes.length !== u8.length) {
              throw new Error('Self-verification mismatch before upload.');
            }
            const up = await this._uploadReplacedFile(api, f.dir, f.name, env, 'application/octet-stream');
            if (up && up.success) {
              encrypted++;
              this._invalidateCachedUrlForPath(f.path);
            } else {
              errors++;
              lastError = (up && up.error) || `Upload failed for ${f.name}`;
              console.warn('[E2EE] Migration upload failed:', f.path, lastError);
            }
          }
          if (typeof onProgress === 'function') onProgress({ encrypted, total, errors, current: f.name });
        } catch (e) {
          errors++;
          lastError = (e && e.message) || String(e);
          console.warn('[E2EE] Migration failed for file:', f.path, lastError);
          if (typeof onProgress === 'function') onProgress({ encrypted, total, errors, current: f.name });
        }
      }

      await api.post('crypto_update_migration_status', {
        status: (errors === 0 && encrypted >= total) ? 'completed' : 'in_progress',
        encrypted_files: encrypted,
        total_files: total
      });
      return { encrypted, total, errors, lastError };
    }

    /**
     * Reversible client-side decryption of E2EE home files back to plaintext (safe rollback when returning to Standard WebDAV).
     */
    async decryptExistingHomeFiles(onProgress = null) {
      const unlocked = await this.ensureUnlocked();
      if (!unlocked) return { decrypted: 0, total: 0, errors: 0, lastError: 'Vault is locked.' };
      const api = window.sys && window.sys.api;
      const homeDir = this._resolveCurrentHomeDir();
      if (!api || !homeDir || !this.isUserSpacePath(homeDir)) {
        return { decrypted: 0, total: 0, errors: 0, lastError: 'No user home directory resolved.' };
      }

      const files = await this._collectHomeFiles(api, homeDir);
      const total = files.length;
      let decrypted = 0;
      let errors = 0;
      let lastError = '';

      for (const f of files) {
        try {
          const rawUrl = `system/endpoints/thumb.php?file=${encodeURIComponent(f.path)}&raw=1&t=${Date.now()}`;
          if (typeof api.getArrayBuffer !== 'function') {
            throw new Error('SyscallClient.getArrayBuffer is unavailable.');
          }
          const buf = await api.getArrayBuffer(rawUrl, { cache: 'no-store' });
          const u8 = new Uint8Array(buf);
          if (!isEncryptedEnvelope(u8)) {
            decrypted++;
          } else {
            const folderKey = this.#getFolderKeyForPath(f.dir);
            if (!(folderKey instanceof Uint8Array)) {
              throw new Error(`No authorized E2EE folder key available for path '${f.dir}'.`);
            }
            const dec = await decryptFileBytes(u8, folderKey);
            const up = await this._uploadReplacedFile(api, f.dir, f.name, dec.bytes, dec.origMime || this._guessMimeFromPath(f.path));
            if (up && up.success) {
              decrypted++;
              this._invalidateCachedUrlForPath(f.path);
            } else {
              errors++;
              lastError = (up && up.error) || `Upload failed for ${f.name}`;
              console.warn('[E2EE] Rollback upload failed:', f.path, lastError);
            }
          }
          if (typeof onProgress === 'function') onProgress({ decrypted, total, errors, current: f.name });
        } catch (e) {
          errors++;
          lastError = (e && e.message) || String(e);
          console.warn('[E2EE] Rollback failed for file:', f.path, lastError);
          if (typeof onProgress === 'function') onProgress({ decrypted, total, errors, current: f.name });
        }
      }

      await api.post('crypto_update_migration_status', { status: 'pending', encrypted_files: 0, total_files: total });
      return { decrypted, total, errors, lastError };
    }

    /**
     * Explicit Vault Manager Modal: unlock/lock, live migration plaintext -> E2EE, and reversible rollback E2EE -> plaintext.
     */
    async openVaultManagerModal() {
      if (!document || !document.body) return;
      const existing = document.getElementById('atelierE2eeVaultMgrModal');
      if (existing) existing.remove();

      const bundleData = await this.refreshBundle();
      const policy = (bundleData && bundleData.policy) || this.getPolicy();
      const unlocked = this.isUnlocked();
      const initialized = Boolean(bundleData && bundleData.initialized);

      const overlay = document.createElement('div');
      overlay.id = 'atelierE2eeVaultMgrModal';
      overlay.style.cssText = 'position:fixed;inset:0;z-index:200110;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.65);backdrop-filter:blur(8px);padding:16px;';
      overlay.innerHTML = `
        <div style="width:100%;max-width:480px;background:var(--window-bg);color:var(--text-main);border:1px solid var(--border-color);border-radius:14px;padding:20px;box-shadow:0 20px 50px rgba(0,0,0,0.45);">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
            <h3 style="margin:0;font-size:1.05rem;">⚛️ ${esc(t('crypto.vault_mgr_title'))}</h3>
            <button type="button" id="e2eeMgrClose" style="background:transparent;border:none;color:var(--text-muted);font-size:1.1rem;cursor:pointer;">✕</button>
          </div>
          <div style="padding:10px 12px;border-radius:10px;background:var(--bg-card);border:1px solid var(--border-color);font-size:0.83rem;margin-bottom:12px;">
            <div>${esc(t('crypto.vault_mgr_status'))}: <strong>${esc(unlocked ? t('crypto.vault_status_unlocked') : t('crypto.vault_status_locked'))}</strong></div>
            <div style="color:var(--text-muted);margin-top:4px;font-family:monospace;font-size:0.78rem;">${esc(policy.active_suite_id || '')}</div>
          </div>
          ${(!bundleData && this._lastBundleError) ? `<div style="margin-bottom:12px;padding:10px 12px;border-radius:8px;background:var(--bg-main);border:1px solid #ef4444;color:#ef4444;font-size:0.8rem;">⚠️ ${esc(this._lastBundleError)}</div>` : ''}
          <div id="e2eeMgrProgressBox" style="display:none;margin-bottom:12px;padding:10px;border-radius:8px;background:var(--bg-main);border:1px solid var(--border-color);font-size:0.8rem;">
            <div id="e2eeMgrProgressText"></div>
            <div style="height:6px;border-radius:999px;background:var(--bg-card);overflow:hidden;margin-top:6px;">
              <div id="e2eeMgrProgressBar" style="height:100%;width:0%;background:var(--accent-primary);transition:width 0.15s;"></div>
            </div>
          </div>
          <div style="display:flex;flex-direction:column;gap:8px;">
            ${!unlocked ? `
              <button type="button" id="e2eeMgrUnlockBtn" style="padding:9px 14px;border-radius:8px;border:none;background:var(--accent-primary);color:#fff;font-weight:600;cursor:pointer;">
                🔓 ${esc(initialized ? t('crypto.modal_unlock_btn') : t('crypto.modal_init_btn'))}
              </button>
            ` : `
              <button type="button" id="e2eeMgrMigrateBtn" style="padding:9px 14px;border-radius:8px;border:none;background:var(--accent-primary);color:#fff;font-weight:600;cursor:pointer;">
                🔐 ${esc(t('crypto.vault_mgr_migrate_btn'))}
              </button>
              <button type="button" id="e2eeMgrDecryptBtn" style="padding:8px 14px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-card);color:var(--text-main);cursor:pointer;">
                🔓 ${esc(t('crypto.vault_mgr_decrypt_btn'))}
              </button>
              <button type="button" id="e2eeMgrLockBtn" style="padding:8px 14px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);cursor:pointer;">
                🔒 ${esc(t('crypto.vault_mgr_lock_btn'))}
              </button>
            `}
          </div>
        </div>
      `;
      document.body.appendChild(overlay);

      overlay.querySelector('#e2eeMgrClose').addEventListener('click', () => overlay.remove());
      const progBox = overlay.querySelector('#e2eeMgrProgressBox');
      const progTxt = overlay.querySelector('#e2eeMgrProgressText');
      const progBar = overlay.querySelector('#e2eeMgrProgressBar');

      const unlockBtn = overlay.querySelector('#e2eeMgrUnlockBtn');
      if (unlockBtn) {
        unlockBtn.addEventListener('click', async () => {
          overlay.remove();
          const ok = await this.ensureUnlocked();
          if (ok && window.EventBus) window.EventBus.emit('fs:changed', { action: 'e2ee_unlocked' });
        });
      }
      const lockBtn = overlay.querySelector('#e2eeMgrLockBtn');
      if (lockBtn) {
        lockBtn.addEventListener('click', () => {
          this.lock();
          overlay.remove();
        });
      }
      const migBtn = overlay.querySelector('#e2eeMgrMigrateBtn');
      if (migBtn) {
        migBtn.addEventListener('click', async () => {
          migBtn.disabled = true;
          progBox.style.display = 'block';
          progTxt.textContent = t('crypto.vault_mgr_running');
          const res = await this.migrateExistingHomeFiles((p) => {
            const pct = p.total > 0 ? Math.round((p.encrypted / p.total) * 100) : 100;
            progBar.style.width = `${pct}%`;
            progTxt.textContent = `${p.encrypted}/${p.total} — ${p.current}`;
          });
          progBar.style.width = '100%';
          progTxt.textContent = t('crypto.vault_mgr_migrate_done', { done: res.encrypted, total: res.total })
            + (res.errors > 0 ? ` (⚠️ ${res.errors}: ${res.lastError || ''})` : '');
          migBtn.disabled = false;
          if (window.EventBus) window.EventBus.emit('fs:changed', { action: 'e2ee_migrated' });
        });
      }
      const decBtn = overlay.querySelector('#e2eeMgrDecryptBtn');
      if (decBtn) {
        decBtn.addEventListener('click', async () => {
          if (!window.confirm(t('crypto.vault_mgr_decrypt_confirm'))) return;
          decBtn.disabled = true;
          progBox.style.display = 'block';
          progTxt.textContent = t('crypto.vault_mgr_running');
          const res = await this.decryptExistingHomeFiles((p) => {
            const pct = p.total > 0 ? Math.round((p.decrypted / p.total) * 100) : 100;
            progBar.style.width = `${pct}%`;
            progTxt.textContent = `${p.decrypted}/${p.total} — ${p.current}`;
          });
          progBar.style.width = '100%';
          progTxt.textContent = t('crypto.vault_mgr_decrypt_done', { done: res.decrypted, total: res.total })
            + (res.errors > 0 ? ` (⚠️ ${res.errors}: ${res.lastError || ''})` : '');
          decBtn.disabled = false;
          if (window.EventBus) window.EventBus.emit('fs:changed', { action: 'e2ee_decrypted' });
        });
      }
    }

    // -------------------------------------------------------------------------
    // SEC-2026-H16: Zero-Knowledge Client-Encrypted App Blobs (e.g. Compagnon E2EE History)
    // Encrypted strictly in browser RAM with a key derived from `vaultRootKey` (server NEVER sees plaintext).
    // -------------------------------------------------------------------------

    async encryptPrivateAppBlob(purpose, payloadObj) {
      if (!this.isUnlocked() || !this.#session || !(this.#session.vaultRootKey instanceof Uint8Array)) {
        return null;
      }
      const cleanPurpose = String(purpose || '').trim().replace(/[^a-zA-Z0-9_.-]/g, '').slice(0, 64);
      if (!cleanPurpose) return null;
      const scope = this._resolveCurrentUserId() || this._resolveEffectiveHomeDir() || 'self';
      const blobKey = await hkdfDeriveBytes(
        this.#session.vaultRootKey,
        utf8Encode('atelier-zk-app-blob-v1'),
        `zk-blob|${scope}|${cleanPurpose}`,
        'SHA-384',
        32
      );
      let plainBytes = null;
      try {
        plainBytes = utf8Encode(JSON.stringify(payloadObj));
        const aad = utf8Encode(`zk-blob-v1|${scope}|${cleanPurpose}`);
        const enc = await aesGcmEncrypt(blobKey, plainBytes, aad);
        return {
          v: 1,
          alg: 'AES-256-GCM',
          purpose: cleanPurpose,
          iv_b64: toBase64(enc.iv),
          ct_b64: toBase64(enc.ct)
        };
      } catch (e) {
        return null;
      } finally {
        zeroize(blobKey);
        if (plainBytes) zeroize(plainBytes);
      }
    }

    async decryptPrivateAppBlob(purpose, envelope) {
      if (!this.isUnlocked() || !this.#session || !(this.#session.vaultRootKey instanceof Uint8Array)) {
        return null;
      }
      const cleanPurpose = String(purpose || '').trim().replace(/[^a-zA-Z0-9_.-]/g, '').slice(0, 64);
      if (!cleanPurpose || !envelope || typeof envelope !== 'object') return null;
      if (Number(envelope.v) !== 1 || envelope.alg !== 'AES-256-GCM' || envelope.purpose !== cleanPurpose) {
        return null;
      }
      if (typeof envelope.iv_b64 !== 'string' || typeof envelope.ct_b64 !== 'string' || !envelope.iv_b64 || !envelope.ct_b64) {
        return null;
      }
      const scope = this._resolveCurrentUserId() || this._resolveEffectiveHomeDir() || 'self';
      const blobKey = await hkdfDeriveBytes(
        this.#session.vaultRootKey,
        utf8Encode('atelier-zk-app-blob-v1'),
        `zk-blob|${scope}|${cleanPurpose}`,
        'SHA-384',
        32
      );
      let plainBytes = null;
      try {
        const aad = utf8Encode(`zk-blob-v1|${scope}|${cleanPurpose}`);
        plainBytes = await aesGcmDecrypt(blobKey, fromBase64(envelope.iv_b64), fromBase64(envelope.ct_b64), aad);
        return JSON.parse(utf8Decode(plainBytes));
      } catch (e) {
        return null;
      } finally {
        zeroize(blobKey);
        if (plainBytes) zeroize(plainBytes);
      }
    }

    // -------------------------------------------------------------------------
    // Encrypted Local Search Index in IndexedDB (Phase J, Lot 2)
    // Index payload is AES-256-GCM encrypted with a key derived from `homeFolderKey`.
    // -------------------------------------------------------------------------

    async _openSearchDb() {
      if (typeof indexedDB === 'undefined') return null;
      return new Promise((resolve) => {
        try {
          const req = indexedDB.open('atelier_e2ee_search_v1', 2);
          req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains('indices')) {
              db.createObjectStore('indices', { keyPath: 'scope' });
            }
            if (!db.objectStoreNames.contains('thumbs')) {
              const tStore = db.createObjectStore('thumbs', { keyPath: 'id' });
              tStore.createIndex('by_ts', 'ts', { unique: false });
            }
          };
          req.onsuccess = () => resolve(req.result);
          req.onerror = () => resolve(null);
        } catch (e) { resolve(null); }
      });
    }

    async _deriveThumbCacheKey(scope) {
      const suite = assertAllowedSuite(this.getPolicy().active_suite_id || 'p384-mlkem1024-aes256gcm-sha384');
      return hkdfDeriveBytes(this.#session.homeFolderKey, utf8Encode('atelier-thumb-cache-v1'), scope, suite.hash, 32);
    }

    async _thumbRecordId(scope, filePath, mtime) {
      const digest = await crypto.subtle.digest('SHA-256', utf8Encode(`${scope}|${filePath}|${mtime || 0}`));
      return Array.from(new Uint8Array(digest), (b) => b.toString(16).padStart(2, '0')).join('').slice(0, 32);
    }

    async _saveEncryptedThumbToIdb(filePath, mtime, thumbBytes, mime = 'image/webp') {
      if (!this.isUnlocked() || !thumbBytes || thumbBytes.length === 0) return false;
      const scope = this._resolveCurrentHomeDir() || 'default';
      const id = await this._thumbRecordId(scope, filePath, mtime);
      const tKey = await this._deriveThumbCacheKey(scope);
      try {
        const enc = await aesGcmEncrypt(tKey, thumbBytes, utf8Encode(`thumb|${scope}|${filePath}|${mtime || 0}`));
        const record = { id, scope, mime, iv: toBase64(enc.iv), ct: toBase64(enc.ct), ts: Date.now() };
        const db = await this._openSearchDb();
        if (!db || !db.objectStoreNames.contains('thumbs')) {
          if (db) db.close();
          return false;
        }
        await new Promise((resolve) => {
          const tx = db.transaction('thumbs', 'readwrite');
          const store = tx.objectStore('thumbs');
          store.put(record);
          // Lightweight LRU eviction above 250 encrypted thumbnails
          const countReq = store.count();
          countReq.onsuccess = () => {
            if (countReq.result > 250 && store.indexNames.contains('by_ts')) {
              let toDrop = countReq.result - 220;
              const curReq = store.index('by_ts').openCursor();
              curReq.onsuccess = () => {
                const cursor = curReq.result;
                if (cursor && toDrop > 0) {
                  cursor.delete();
                  toDrop--;
                  cursor.continue();
                }
              };
            }
          };
          tx.oncomplete = () => resolve(true);
          tx.onerror = () => resolve(false);
        });
        db.close();
        return true;
      } catch (e) {
        return false;
      } finally {
        zeroize(tKey);
      }
    }

    async _loadEncryptedThumbFromIdb(filePath, mtime) {
      if (!this.isUnlocked()) return null;
      const scope = this._resolveCurrentHomeDir() || 'default';
      const id = await this._thumbRecordId(scope, filePath, mtime);
      const db = await this._openSearchDb();
      if (!db || !db.objectStoreNames.contains('thumbs')) {
        if (db) db.close();
        return null;
      }
      const record = await new Promise((resolve) => {
        const tx = db.transaction('thumbs', 'readonly');
        const req = tx.objectStore('thumbs').get(id);
        req.onsuccess = () => resolve(req.result || null);
        req.onerror = () => resolve(null);
      });
      db.close();
      if (!record || !record.iv || !record.ct) return null;
      const tKey = await this._deriveThumbCacheKey(scope);
      try {
        const plain = await aesGcmDecrypt(tKey, fromBase64(record.iv), fromBase64(record.ct), utf8Encode(`thumb|${scope}|${filePath}|${mtime || 0}`));
        return { bytes: plain, mime: record.mime || 'image/webp' };
      } catch (e) {
        return null;
      } finally {
        zeroize(tKey);
      }
    }

    async clearEncryptedThumbCache() {
      this._thumbUrls.forEach((u) => { try { URL.revokeObjectURL(u); } catch (e) {} });
      this._thumbUrls.clear();
      const db = await this._openSearchDb();
      if (!db || !db.objectStoreNames.contains('thumbs')) {
        if (db) db.close();
        return false;
      }
      await new Promise((resolve) => {
        const tx = db.transaction('thumbs', 'readwrite');
        tx.objectStore('thumbs').clear();
        tx.oncomplete = () => resolve(true);
        tx.onerror = () => resolve(false);
      });
      db.close();
      return true;
    }

    async saveEncryptedSearchIndex(entries) {
      if (!this.isUnlocked()) return false;
      const scope = this._resolveCurrentHomeDir() || 'default';
      const suite = assertAllowedSuite(this.getPolicy().active_suite_id || 'p384-mlkem1024-aes256gcm-sha384');
      const idxKey = await hkdfDeriveBytes(this.#session.homeFolderKey, utf8Encode('atelier-search-idx-v1'), scope, suite.hash, 32);
      try {
        const plain = utf8Encode(JSON.stringify({ v: 1, updated_at: Date.now(), entries: Array.isArray(entries) ? entries : [] }));
        const enc = await aesGcmEncrypt(idxKey, plain, utf8Encode(`search-idx|${scope}`));
        const record = { scope, iv: toBase64(enc.iv), ct: toBase64(enc.ct), updated_at: Date.now() };
        this._searchIndexMem = Array.isArray(entries) ? entries : [];
        const db = await this._openSearchDb();
        if (db) {
          await new Promise((resolve) => {
            const tx = db.transaction('indices', 'readwrite');
            tx.objectStore('indices').put(record);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => resolve(false);
          });
          db.close();
        }
        return true;
      } finally {
        zeroize(idxKey);
      }
    }

    async loadEncryptedSearchIndex() {
      if (!this.isUnlocked()) return [];
      if (Array.isArray(this._searchIndexMem)) return this._searchIndexMem;
      const scope = this._resolveCurrentHomeDir() || 'default';
      const db = await this._openSearchDb();
      if (!db) return [];
      const record = await new Promise((resolve) => {
        const tx = db.transaction('indices', 'readonly');
        const req = tx.objectStore('indices').get(scope);
        req.onsuccess = () => resolve(req.result || null);
        req.onerror = () => resolve(null);
      });
      db.close();
      if (!record || !record.iv || !record.ct) return [];
      const suite = assertAllowedSuite(this.getPolicy().active_suite_id || 'p384-mlkem1024-aes256gcm-sha384');
      const idxKey = await hkdfDeriveBytes(this.#session.homeFolderKey, utf8Encode('atelier-search-idx-v1'), scope, suite.hash, 32);
      try {
        const plain = await aesGcmDecrypt(idxKey, fromBase64(record.iv), fromBase64(record.ct), utf8Encode(`search-idx|${scope}`));
        const parsed = JSON.parse(utf8Decode(plain));
        this._searchIndexMem = Array.isArray(parsed.entries) ? parsed.entries : [];
        return this._searchIndexMem;
      } catch (e) {
        return [];
      } finally {
        zeroize(idxKey);
      }
    }

    // =========================================================================
    // PHASE J LOT 2: ENCRYPTED OPAQUE METADATA MANIFEST (UUID BLOBS + TAGS/NOTES)
    // =========================================================================

    // SEC-2026-M10: Pin HKDF hash for opaque folder manifests to 'SHA-384' so switching
    // active_suite_id (e.g. SHA-384 -> SHA-512) never breaks decryption of existing manifests.
    async _deriveManifestKey(folderPath, hashAlg = 'SHA-384') {
      const cleanFolder = String(folderPath || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
      const fk = this.#getFolderKeyForPath(cleanFolder);
      if (!(fk instanceof Uint8Array)) return null;
      const pinnedHash = (hashAlg === 'SHA-512') ? 'SHA-512' : 'SHA-384';
      return hkdfDeriveBytes(fk, utf8Encode('atelier-manifest-v1'), cleanFolder, pinnedHash, 32);
    }

    _inferCategoryFromExt(ext) {
      const e = String(ext || '').toLowerCase().replace(/^\./, '');
      if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'svg', 'ico', 'heic', 'heif', 'tif', 'tiff'].includes(e)) return 'image';
      if (['mp4', 'm4v', 'webm', 'ogv', 'mov', 'mkv', 'avi'].includes(e)) return 'video';
      if (['mp3', 'wav', 'ogg', 'opus', 'm4a', 'flac', 'aac'].includes(e)) return 'audio';
      if (['zip', 'tar', 'gz', 'bz2', 'xz', 'rar', '7z'].includes(e)) return 'archive';
      return 'doc';
    }

    async loadFolderManifest(folderPath, opts = {}) {
      const cleanFolder = String(folderPath || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
      if (!this.isUnlocked() || !cleanFolder || !this.isUserSpacePath(cleanFolder)) {
        return { version: 0, entries: {} };
      }
      if (!opts.force && this._manifestCache.has(cleanFolder)) {
        return this._manifestCache.get(cleanFolder);
      }
      const api = window.sys && window.sys.api;
      if (!api || typeof api.get !== 'function') return { version: 0, entries: {} };
      const prevCached = this._manifestCache.get(cleanFolder);
      const minSeenVer = prevCached ? (Number(prevCached.version) || 0) : 0;
      try {
        const res = await api.get('crypto_get_manifest', { folder_path: cleanFolder });
        if (!res || !res.success || !res.exists || !res.ciphertext_b64 || !res.iv_b64) {
          if (minSeenVer > 0) {
            return { version: minSeenVer, entries: prevCached ? prevCached.entries : {}, rollback_detected: true };
          }
          const empty = { version: Number(res && res.version) || 0, entries: {} };
          this._manifestCache.set(cleanFolder, empty);
          return empty;
        }
        const serverVer = Number(res.version) || 1;
        // Security (SEC-2026-M10): Reject silent server rollback below last authenticated version
        if (minSeenVer > 0 && serverVer < minSeenVer) {
          return { version: minSeenVer, entries: prevCached ? prevCached.entries : {}, rollback_detected: true };
        }
        const aadVer = Number(res.aad_version) || 1;
        const ivBytes = fromBase64(res.iv_b64);
        const ctBytes = fromBase64(res.ciphertext_b64);

        const tryDecrypt = async (hashAlg) => {
          const mKey = await this._deriveManifestKey(cleanFolder, hashAlg);
          if (!mKey) return null;
          let plain = null;
          try {
            // Try version-bound AAD first (SEC-2026-M10), fallback to unversioned AAD only for legacy v1 records
            try {
              plain = await aesGcmDecrypt(mKey, ivBytes, ctBytes, utf8Encode(`manifest|${cleanFolder}|v=${serverVer}`));
            } catch (eVer) {
              if (aadVer >= 2) throw eVer;
              plain = await aesGcmDecrypt(mKey, ivBytes, ctBytes, utf8Encode(`manifest|${cleanFolder}`));
            }
            return JSON.parse(utf8Decode(plain));
          } finally {
            if (plain instanceof Uint8Array) zeroize(plain);
            zeroize(mKey);
          }
        };

        let parsed = null;
        try {
          parsed = await tryDecrypt('SHA-384');
        } catch (ePrimary) {
          // Legacy fallback only for manifests originally written under a SHA-512 suite before M10 pinning
          if (aadVer < 2) {
            parsed = await tryDecrypt('SHA-512');
          } else {
            throw ePrimary;
          }
        }
        if (!parsed) return { version: 0, entries: {} };
        const loaded = {
          version: serverVer,
          entries: (parsed && parsed.entries && typeof parsed.entries === 'object') ? parsed.entries : {}
        };
        this._manifestCache.set(cleanFolder, loaded);
        return loaded;
      } catch (e) {
        return { version: 0, entries: {} };
      }
    }

    async saveFolderManifest(folderPath, entriesObj, expectedVersion = null) {
      const cleanFolder = String(folderPath || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
      const api = window.sys && window.sys.api;
      if (!this.isUnlocked() || !cleanFolder || !this.isUserSpacePath(cleanFolder) || !api || typeof api.post !== 'function') {
        return { success: false };
      }
      const mKey = await this._deriveManifestKey(cleanFolder, 'SHA-384');
      if (!mKey) return { success: false };
      const cached = this._manifestCache.get(cleanFolder);
      const baseVer = (expectedVersion !== null && expectedVersion !== undefined)
        ? Number(expectedVersion)
        : (cached ? Number(cached.version) || 0 : 0);
      const nextVer = baseVer + 1;
      const payloadBytes = utf8Encode(JSON.stringify({ schema: 2, version: nextVer, entries: entriesObj || {} }));
      try {
        // Security (SEC-2026-M10): Bind monotonic manifest version into AEAD AAD (anti-rollback)
        const enc = await aesGcmEncrypt(mKey, payloadBytes, utf8Encode(`manifest|${cleanFolder}|v=${nextVer}`));
        const body = {
          folder_path: cleanFolder,
          ciphertext_b64: toBase64(enc.ct),
          iv_b64: toBase64(enc.iv),
          aad_version: 2,
          expected_version: baseVer
        };
        const res = await api.post('crypto_save_manifest', body);
        if (res && res.success) {
          const finalVer = Number(res.version) || nextVer;
          this._manifestCache.set(cleanFolder, { version: finalVer, entries: Object.assign({}, entriesObj || {}) });
          return { success: true, version: finalVer };
        }
        return res || { success: false };
      } finally {
        zeroize(payloadBytes);
        zeroize(mKey);
      }
    }

    async registerOpaqueFileInManifest(folderPath, opaqueName, meta = {}) {
      const cleanFolder = String(folderPath || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
      const cur = await this.loadFolderManifest(cleanFolder, { force: true });
      const nextEntries = Object.assign({}, cur.entries || {});
      const realName = String(meta.name || opaqueName);
      const ext = String(meta.ext || (realName.includes('.') ? realName.split('.').pop() : '')).toLowerCase();
      nextEntries[opaqueName] = {
        name: realName,
        ext,
        mime: String(meta.mime || 'application/octet-stream'),
        size: Number(meta.size) || 0,
        tags: Array.isArray(meta.tags) ? meta.tags.slice(0, 30) : [],
        notes: String(meta.notes || '').slice(0, 2000),
        updated_at: Date.now()
      };
      return this.saveFolderManifest(cleanFolder, nextEntries, cur.version);
    }

    async updateOpaqueFileMetadata(folderPath, opaqueName, patch = {}) {
      const cleanFolder = String(folderPath || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
      const cur = await this.loadFolderManifest(cleanFolder, { force: true });
      const nextEntries = Object.assign({}, cur.entries || {});
      const prev = nextEntries[opaqueName] || { name: opaqueName, ext: '', mime: 'application/octet-stream', size: 0, tags: [], notes: '' };
      const merged = Object.assign({}, prev, patch, { updated_at: Date.now() });
      if (patch && typeof patch.name === 'string' && !patch.ext) {
        merged.ext = patch.name.includes('.') ? patch.name.split('.').pop().toLowerCase() : '';
      }
      nextEntries[opaqueName] = merged;
      return this.saveFolderManifest(cleanFolder, nextEntries, cur.version);
    }

    async removeOpaqueFileFromManifest(folderPath, opaqueName) {
      const cleanFolder = String(folderPath || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
      const cur = await this.loadFolderManifest(cleanFolder, { force: true });
      if (!cur.entries || !cur.entries[opaqueName]) return { success: true };
      const nextEntries = Object.assign({}, cur.entries);
      delete nextEntries[opaqueName];
      return this.saveFolderManifest(cleanFolder, nextEntries, cur.version);
    }

    async resolveManifestEntries(folderPath, files) {
      if (!Array.isArray(files) || files.length === 0 || !this.isUnlocked()) return files;
      const cleanFolder = String(folderPath || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
      if (!cleanFolder || !this.isUserSpacePath(cleanFolder)) return files;
      const hasOpaque = files.some((f) => f && this.isOpaqueBlobName(f.name || f.path));
      if (!hasOpaque && !this.isOpaqueManifestEnabled()) return files;
      const manifest = await this.loadFolderManifest(cleanFolder);
      const map = (manifest && manifest.entries) || {};
      return files.map((f) => {
        if (!f) return f;
        const diskName = String(f.name || '').split('/').pop() || '';
        const meta = map[diskName];
        if (!meta) return f;
        const realName = String(meta.name || diskName);
        const realExt = String(meta.ext || (realName.includes('.') ? realName.split('.').pop() : '')).toLowerCase();
        return Object.assign({}, f, {
          opaque_name: diskName,
          e2ee_opaque: true,
          name: realName,
          ext: realExt,
          category: this._inferCategoryFromExt(realExt),
          mime: meta.mime || f.mime || 'application/octet-stream',
          real_size: Number(meta.size) || Number(f.size) || 0,
          tags: Array.isArray(meta.tags) ? meta.tags : (f.tags || []),
          notes: typeof meta.notes === 'string' ? meta.notes : ''
        });
      });
    }

    async rebuildEncryptedSearchIndex() {
      if (!this.isUnlocked()) return { indexed: 0 };
      const api = window.sys && window.sys.api;
      const homeDir = this._resolveCurrentHomeDir();
      if (!api || !homeDir || !this.isUserSpacePath(homeDir)) return { indexed: 0 };
      const files = await this._collectHomeFiles(api, homeDir);
      // Overlay decrypted manifest metadata per folder so opaque UUID blobs are searchable by real name & tags
      const byDir = new Map();
      for (const f of files) {
        const d = String(f.dir || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
        if (!byDir.has(d)) byDir.set(d, []);
        byDir.get(d).push(f);
      }
      const resolvedAll = [];
      for (const [d, list] of byDir.entries()) {
        const resolved = await this.resolveManifestEntries(d, list);
        resolvedAll.push(...resolved);
      }
      const entries = resolvedAll.map((f) => {
        const tags = Array.isArray(f.tags) ? f.tags : [];
        return {
          path: f.path,
          dir: f.dir,
          name: f.name,
          ext: f.ext || '',
          mime: f.mime,
          tags,
          tokens: `${f.name} ${f.dir} ${tags.join(' ')} ${f.notes || ''}`.toLowerCase()
        };
      });
      await this.saveEncryptedSearchIndex(entries);
      return { indexed: entries.length };
    }

    async searchEncryptedIndex(query, options = {}) {
      const q = String(query || '').trim().toLowerCase();
      if (!q || !this.isUnlocked()) return [];
      let entries = await this.loadEncryptedSearchIndex();
      if (entries.length === 0 && options && options.autoRebuild !== false) {
        try {
          await this.rebuildEncryptedSearchIndex();
          entries = await this.loadEncryptedSearchIndex();
        } catch (e) {}
      }
      const terms = q.split(/\s+/).filter(Boolean);
      return entries.filter((e) => {
        const tagStr = Array.isArray(e.tags) ? e.tags.join(' ') : '';
        const hay = String(e.tokens || `${e.name || ''} ${e.path || ''} ${tagStr}`).toLowerCase();
        return terms.every((term) => hay.includes(term));
      });
    }

    /**
     * Prompts the user with a clean Zero-Knowledge Setup or Unlock modal if the vault is locked.
     */
    async ensureUnlocked() {
      if (!this.isE2eeActive()) return true;
      if (this.isUnlocked()) return true;
      if (!document || !document.body) return false;

      const data = await this.refreshBundle();
      if (!data) return false;
      if (!data.initialized) {
        return this._openSetupModal(data);
      }
      return this._openUnlockModal(data);
    }

    _openSetupModal(data) {
      return new Promise((resolve) => {
        const existing = document.getElementById('atelierE2eeModal');
        if (existing) existing.remove();
        const recovery = generateRecoveryKey();
        const suiteId = (data.policy && data.policy.active_suite_id) || 'p384-mlkem1024-aes256gcm-sha384';

        const overlay = document.createElement('div');
        overlay.id = 'atelierE2eeModal';
        overlay.style.cssText = 'position:fixed;inset:0;z-index:200100;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.65);backdrop-filter:blur(8px);padding:16px;';
        overlay.innerHTML = `
          <div style="width:100%;max-width:480px;background:var(--window-bg);color:var(--text-main);border:1px solid var(--border-color);border-radius:14px;padding:20px;box-shadow:0 20px 50px rgba(0,0,0,0.45);">
            <h3 style="margin:0 0 8px 0;font-size:1.05rem;">🔐 ${esc(t('crypto.modal_setup_title'))}</h3>
            <p style="margin:0 0 12px 0;font-size:0.83rem;color:var(--text-muted);">${esc(t('crypto.modal_setup_desc', { suite: suiteId }))}</p>
            <div style="display:flex;flex-direction:column;gap:10px;">
              <label style="display:flex;flex-direction:column;gap:4px;font-size:0.82rem;">
                <span>${esc(t('crypto.modal_passphrase_label'))}</span>
                <input type="password" id="e2eePass1" autocomplete="new-password" style="padding:8px 10px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);" />
              </label>
              <label style="display:flex;flex-direction:column;gap:4px;font-size:0.82rem;">
                <span>${esc(t('crypto.modal_passphrase_confirm_label'))}</span>
                <input type="password" id="e2eePass2" autocomplete="new-password" style="padding:8px 10px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);" />
              </label>
              <div style="padding:10px;border-radius:8px;background:var(--bg-card);border:1px solid var(--border-color);">
                <div style="font-size:0.78rem;font-weight:700;margin-bottom:6px;">🔑 ${esc(t('crypto.modal_recovery_title'))}</div>
                <code id="e2eeRecoveryCode" style="display:block;font-size:0.78rem;word-break:break-all;padding:6px 8px;border-radius:6px;background:var(--bg-main);color:var(--text-main);user-select:all;">${esc(recovery.formatted)}</code>
                <button type="button" id="e2eeCopyRecBtn" style="margin-top:6px;padding:4px 10px;border-radius:6px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);font-size:0.76rem;cursor:pointer;">📋 ${esc(t('crypto.modal_copy_recovery'))}</button>
              </div>
              <label style="display:flex;align-items:flex-start;gap:8px;font-size:0.8rem;cursor:pointer;">
                <input type="checkbox" id="e2eeRecConfirmed" />
                <span>${esc(t('crypto.modal_recovery_confirm_chk'))}</span>
              </label>
              <div id="e2eeModalErr" style="display:none;color:#ef4444;font-size:0.8rem;"></div>
              <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px;">
                <button type="button" id="e2eeCancelBtn" style="padding:7px 14px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-card);color:var(--text-main);cursor:pointer;">${esc(t('crypto.modal_cancel'))}</button>
                <button type="button" id="e2eeSubmitBtn" style="padding:7px 16px;border-radius:8px;border:none;background:var(--accent-primary);color:#fff;font-weight:600;cursor:pointer;">🔐 ${esc(t('crypto.modal_init_btn'))}</button>
              </div>
            </div>
          </div>
        `;
        document.body.appendChild(overlay);

        const errEl = overlay.querySelector('#e2eeModalErr');
        const showErr = (m) => { errEl.textContent = m; errEl.style.display = 'block'; };

        overlay.querySelector('#e2eeCopyRecBtn').addEventListener('click', () => {
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(recovery.formatted).catch(() => {});
          }
        });
        overlay.querySelector('#e2eeCancelBtn').addEventListener('click', () => {
          zeroize(recovery.rawBytes);
          overlay.remove();
          resolve(false);
        });
        overlay.querySelector('#e2eeSubmitBtn').addEventListener('click', async () => {
          const p1 = overlay.querySelector('#e2eePass1').value;
          const p2 = overlay.querySelector('#e2eePass2').value;
          const chk = overlay.querySelector('#e2eeRecConfirmed').checked;
          if (p1.length < 10) return showErr(t('crypto.err_passphrase_short'));
          if (p1 !== p2) return showErr(t('crypto.err_passphrase_mismatch'));
          if (!chk) return showErr(t('crypto.err_recovery_required'));
          try {
            await this.initializeUserVault(p1, recovery, true);
            zeroize(recovery.rawBytes);
            overlay.remove();
            this.migrateExistingHomeFiles().catch(() => {});
            resolve(true);
          } catch (e) {
            showErr((e && e.message) || t('crypto.err_init_failed'));
          }
        });
      });
    }

    _openUnlockModal(data) {
      return new Promise((resolve) => {
        const existing = document.getElementById('atelierE2eeModal');
        if (existing) existing.remove();
        let useRecovery = false;

        const overlay = document.createElement('div');
        overlay.id = 'atelierE2eeModal';
        overlay.style.cssText = 'position:fixed;inset:0;z-index:200100;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.65);backdrop-filter:blur(8px);padding:16px;';
        overlay.innerHTML = `
          <div style="width:100%;max-width:420px;background:var(--window-bg);color:var(--text-main);border:1px solid var(--border-color);border-radius:14px;padding:20px;box-shadow:0 20px 50px rgba(0,0,0,0.45);">
            <h3 style="margin:0 0 8px 0;font-size:1.05rem;">🔓 ${esc(t('crypto.modal_unlock_title'))}</h3>
            <p style="margin:0 0 12px 0;font-size:0.83rem;color:var(--text-muted);">${esc(t('crypto.modal_unlock_desc'))}</p>
            <div style="display:flex;flex-direction:column;gap:10px;">
              <input type="password" id="e2eeUnlockInput" autocomplete="current-password" style="padding:8px 10px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-main);color:var(--text-main);" />
              <button type="button" id="e2eeToggleRecMode" style="align-self:flex-start;background:transparent;border:none;color:var(--accent-primary);font-size:0.78rem;cursor:pointer;padding:0;">🔑 ${esc(t('crypto.modal_use_recovery_btn'))}</button>
              <div id="e2eeUnlockErr" style="display:none;color:#ef4444;font-size:0.8rem;"></div>
              <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px;">
                <button type="button" id="e2eeUnlockCancel" style="padding:7px 14px;border-radius:8px;border:1px solid var(--border-color);background:var(--bg-card);color:var(--text-main);cursor:pointer;">${esc(t('crypto.modal_cancel'))}</button>
                <button type="button" id="e2eeUnlockSubmit" style="padding:7px 16px;border-radius:8px;border:none;background:var(--accent-primary);color:#fff;font-weight:600;cursor:pointer;">🔓 ${esc(t('crypto.modal_unlock_btn'))}</button>
              </div>
            </div>
          </div>
        `;
        document.body.appendChild(overlay);

        const inp = overlay.querySelector('#e2eeUnlockInput');
        const errEl = overlay.querySelector('#e2eeUnlockErr');
        const toggleBtn = overlay.querySelector('#e2eeToggleRecMode');
        toggleBtn.addEventListener('click', () => {
          useRecovery = !useRecovery;
          inp.type = useRecovery ? 'text' : 'password';
          inp.value = '';
          inp.focus();
        });
        overlay.querySelector('#e2eeUnlockCancel').addEventListener('click', () => {
          overlay.remove();
          resolve(false);
        });
        overlay.querySelector('#e2eeUnlockSubmit').addEventListener('click', async () => {
          const val = inp.value;
          if (!val) return;
          try {
            if (useRecovery) await this.unlockWithRecoveryKey(val, null, data);
            else await this.unlockWithPassphrase(val, data);
            overlay.remove();
            resolve(true);
          } catch (e) {
            errEl.textContent = t('crypto.err_unlock_failed');
            errEl.style.display = 'block';
          }
        });
      });
    }
  }

  const service = new E2eeCryptoService();
  window.sys = window.sys || {};
  window.sys.e2ee = service;
  window.AtelierE2ee = {
    SUITES,
    computePaddingLength,
    generateIdentityKeys,
    generateRecoveryKey,
    parseRecoveryKey,
    deriveMasterKey,
    encapsulateKeyForRecipient,
    decapsulateKeyWithIdentity,
    wrapHomeFolderKeyWithVaultRoot,
    unwrapHomeFolderKeyWithVaultRoot,
    encryptFileBytes,
    decryptFileBytes,
    decryptFileBytesWithDek,
    unwrapFileDekFromHeader,
    createZeroKnowledgeShareKeyring,
    openZeroKnowledgeShareKeyring,
    toBase64Url,
    fromBase64Url,
    isEncryptedEnvelope,
    sanitizeBlobMime,
    hasPdfMagicBytes,
    service
  };
})(window, typeof document !== 'undefined' ? document : null);
