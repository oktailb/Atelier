/**
 * Atelier by GallusTech - Passkeys / WebAuthn (FIDO2) Client Service (`window.sys.webauthn`)
 * (Phase J, Lot 3 — Phishing-resistant hardware authentication, P-384+ preferred)
 * Uses strictly `window.sys.api` (zero raw network calls).
 */
(function (window) {
  'use strict';

  function b64uToBytes(str) {
    const clean = String(str || '').replace(/-/g, '+').replace(/_/g, '/');
    const pad = clean.length % 4;
    const padded = pad ? clean + '='.repeat(4 - pad) : clean;
    const bin = atob(padded);
    const out = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out;
  }

  function bytesToB64u(buf) {
    const u8 = buf instanceof Uint8Array ? buf : new Uint8Array(buf);
    let bin = '';
    for (let i = 0; i < u8.length; i++) bin += String.fromCharCode(u8[i]);
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
  }

  function isSupported() {
    return Boolean(
      typeof window !== 'undefined'
      && window.PublicKeyCredential
      && navigator && navigator.credentials
      && typeof navigator.credentials.create === 'function'
      && typeof navigator.credentials.get === 'function'
    );
  }

  async function registerPasskey(label = 'Passkey') {
    if (!isSupported()) {
      throw new Error('WebAuthn / Passkeys are not supported in this browser or context (HTTPS required).');
    }
    const api = window.sys && window.sys.api;
    if (!api) throw new Error('API client unavailable.');

    const begin = await api.post('webauthn_reg_begin', {});
    if (!begin || !begin.success || !begin.options) {
      throw new Error((begin && begin.error) || 'Failed to start Passkey registration.');
    }

    const opts = begin.options;
    const publicKey = {
      challenge: b64uToBytes(opts.challenge),
      rp: opts.rp,
      user: {
        id: b64uToBytes(opts.user.id),
        name: opts.user.name,
        displayName: opts.user.displayName
      },
      pubKeyCredParams: opts.pubKeyCredParams,
      timeout: opts.timeout || 60000,
      attestation: opts.attestation || 'none',
      excludeCredentials: (opts.excludeCredentials || []).map((c) => ({
        type: 'public-key',
        id: b64uToBytes(c.id)
      })),
      authenticatorSelection: opts.authenticatorSelection || { residentKey: 'preferred', userVerification: 'preferred' }
    };

    const cred = await navigator.credentials.create({ publicKey });
    if (!cred || !cred.response) {
      throw new Error('Passkey creation cancelled.');
    }

    const finish = await api.post('webauthn_reg_finish', {
      label: String(label || 'Passkey').trim() || 'Passkey',
      clientDataJSON: bytesToB64u(cred.response.clientDataJSON),
      attestationObject: bytesToB64u(cred.response.attestationObject)
    });
    if (!finish || !finish.success) {
      throw new Error((finish && finish.error) || 'Passkey registration verification failed.');
    }
    return finish.credential;
  }

  async function authenticateWithPasskey(username = '') {
    if (!isSupported()) {
      throw new Error('WebAuthn / Passkeys are not supported in this browser or context (HTTPS required).');
    }
    const api = window.sys && window.sys.api;
    if (!api) throw new Error('API client unavailable.');

    const begin = await api.post('webauthn_auth_begin', { username: String(username || '').trim() });
    if (!begin || !begin.success || !begin.options) {
      throw new Error((begin && begin.error) || 'Failed to start Passkey sign-in.');
    }

    const opts = begin.options;
    const publicKey = {
      challenge: b64uToBytes(opts.challenge),
      rpId: opts.rpId,
      timeout: opts.timeout || 60000,
      userVerification: opts.userVerification || 'preferred',
      allowCredentials: (opts.allowCredentials || []).map((c) => ({
        type: 'public-key',
        id: b64uToBytes(c.id)
      }))
    };

    const assertion = await navigator.credentials.get({ publicKey });
    if (!assertion || !assertion.response) {
      throw new Error('Passkey authentication cancelled.');
    }

    const finish = await api.post('webauthn_auth_finish', {
      credentialId: bytesToB64u(assertion.rawId),
      clientDataJSON: bytesToB64u(assertion.response.clientDataJSON),
      authenticatorData: bytesToB64u(assertion.response.authenticatorData),
      signature: bytesToB64u(assertion.response.signature)
    });
    if (!finish || !finish.success) {
      throw new Error((finish && finish.error) || 'Passkey verification failed.');
    }
    if (finish.csrf_token && typeof api.syncCsrfToken === 'function') {
      api.syncCsrfToken(finish.csrf_token);
    }
    if (window.EventBus && typeof window.EventBus.emit === 'function') {
      window.EventBus.emit('auth:changed', { user: finish.user, isAdmin: Boolean(finish.is_admin) });
    }
    return finish;
  }

  async function listCredentials(all = false) {
    const api = window.sys && window.sys.api;
    if (!api) return [];
    const res = await api.get('webauthn_list_credentials', all ? { all: 1 } : {});
    return (res && res.success && Array.isArray(res.credentials)) ? res.credentials : [];
  }

  async function revokeCredential(fingerprint) {
    const api = window.sys && window.sys.api;
    if (!api) return { success: false };
    return api.post('webauthn_revoke_credential', { fingerprint });
  }

  window.sys = window.sys || {};
  window.sys.webauthn = {
    isSupported,
    b64uToBytes,
    bytesToB64u,
    registerPasskey,
    authenticateWithPasskey,
    listCredentials,
    revokeCredential
  };
})(window);
