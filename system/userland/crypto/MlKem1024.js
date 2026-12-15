/**
 * Atelier by GallusTech - Pure FIPS 203 ML-KEM-1024 (NIST Level 5 Post-Quantum KEM)
 * Zero external dependencies; works identically in browsers and Node.js.
 *
 * Parameters (FIPS 203 Table 2 — ML-KEM-1024):
 *   n = 256, q = 3329, k = 4, eta1 = 2, eta2 = 2, du = 11, dv = 5
 *   ek = 1568 bytes, dk = 3168 bytes, ct = 1568 bytes, ss = 32 bytes
 */
(function (root) {
  'use strict';

  // =========================================================================
  // 1. FIPS 202 Keccak-f[1600] (SHA3-256, SHA3-512, SHAKE128, SHAKE256)
  // =========================================================================
  const RC_LO = new Uint32Array([
    0x00000001, 0x00008082, 0x0000808a, 0x80008000, 0x0000808b, 0x80000001,
    0x80008081, 0x00008009, 0x0000008a, 0x00000088, 0x80008009, 0x8000000a,
    0x8000808b, 0x0000008b, 0x00008089, 0x00008003, 0x00008002, 0x00000080,
    0x0000800a, 0x8000000a, 0x80008081, 0x00008080, 0x80000001, 0x80008008
  ]);
  const RC_HI = new Uint32Array([
    0x00000000, 0x00000000, 0x80000000, 0x80000000, 0x00000000, 0x00000000,
    0x80000000, 0x80000000, 0x00000000, 0x00000000, 0x00000000, 0x00000000,
    0x00000000, 0x80000000, 0x80000000, 0x80000000, 0x80000000, 0x80000000,
    0x00000000, 0x80000000, 0x80000000, 0x80000000, 0x00000000, 0x80000000
  ]);
  const RHO_OFFSETS = [
    0, 1, 62, 28, 27, 36, 44, 6, 55, 20, 3, 10, 43,
    25, 39, 41, 45, 15, 21, 8, 18, 2, 61, 56, 14
  ];
  const PI_LANE = [
    0, 10, 20, 5, 15, 16, 1, 11, 21, 6, 7, 17, 2,
    12, 22, 23, 8, 18, 3, 13, 14, 24, 9, 19, 4
  ];

  function keccakF1600(lo, hi) {
    const cLo = new Uint32Array(5);
    const cHi = new Uint32Array(5);
    const bLo = new Uint32Array(25);
    const bHi = new Uint32Array(25);

    for (let round = 0; round < 24; round++) {
      // Theta
      for (let x = 0; x < 5; x++) {
        cLo[x] = lo[x] ^ lo[x + 5] ^ lo[x + 10] ^ lo[x + 15] ^ lo[x + 20];
        cHi[x] = hi[x] ^ hi[x + 5] ^ hi[x + 10] ^ hi[x + 15] ^ hi[x + 20];
      }
      for (let x = 0; x < 5; x++) {
        const xm1 = (x + 4) % 5;
        const xp1 = (x + 1) % 5;
        const rLo = (cLo[xp1] << 1) | (cHi[xp1] >>> 31);
        const rHi = (cHi[xp1] << 1) | (cLo[xp1] >>> 31);
        const dLo = cLo[xm1] ^ rLo;
        const dHi = cHi[xm1] ^ rHi;
        for (let y = 0; y < 25; y += 5) {
          lo[x + y] ^= dLo;
          hi[x + y] ^= dHi;
        }
      }
      // Rho & Pi
      for (let i = 0; i < 25; i++) {
        const r = RHO_OFFSETS[i];
        const j = PI_LANE[i];
        const aLo = lo[i];
        const aHi = hi[i];
        if (r === 0) {
          bLo[j] = aLo;
          bHi[j] = aHi;
        } else if (r < 32) {
          bLo[j] = (aLo << r) | (aHi >>> (32 - r));
          bHi[j] = (aHi << r) | (aLo >>> (32 - r));
        } else {
          const s = r - 32;
          bLo[j] = (aHi << s) | (aLo >>> (32 - s));
          bHi[j] = (aLo << s) | (aHi >>> (32 - s));
        }
      }
      // Chi
      for (let y = 0; y < 25; y += 5) {
        for (let x = 0; x < 5; x++) {
          const x1 = (x + 1) % 5;
          const x2 = (x + 2) % 5;
          lo[y + x] = bLo[y + x] ^ ((~bLo[y + x1]) & bLo[y + x2]);
          hi[y + x] = bHi[y + x] ^ ((~bHi[y + x1]) & bHi[y + x2]);
        }
      }
      // Iota
      lo[0] ^= RC_LO[round];
      hi[0] ^= RC_HI[round];
    }
  }

  function keccakSponge(input, rateBytes, domainSep, outLen) {
    const lo = new Uint32Array(25);
    const hi = new Uint32Array(25);
    const bytes = new Uint8Array(200);

    let offset = 0;
    while (offset < input.length) {
      const take = Math.min(rateBytes, input.length - offset);
      for (let i = 0; i < take; i++) {
        const lane = i >> 3;
        const shift = (i & 7) * 8;
        if (shift < 32) lo[lane] ^= (input[offset + i] << shift);
        else hi[lane] ^= (input[offset + i] << (shift - 32));
      }
      offset += take;
      if (take === rateBytes && offset < input.length) {
        keccakF1600(lo, hi);
      } else if (take === rateBytes && offset === input.length) {
        keccakF1600(lo, hi);
        // Domain separator starts in a fresh block at byte 0
        lo[0] ^= domainSep;
        const lastIdx = rateBytes - 1;
        const lastLane = lastIdx >> 3;
        const lastShift = (lastIdx & 7) * 8;
        if (lastShift < 32) lo[lastLane] ^= (0x80 << lastShift);
        else hi[lastLane] ^= (0x80 << (lastShift - 32));
        keccakF1600(lo, hi);
        offset = -1; // mark padded
        break;
      } else {
        // Partial final block: apply domainSep at byte `take` and 0x80 at `rateBytes - 1`
        const lane1 = take >> 3;
        const shift1 = (take & 7) * 8;
        if (shift1 < 32) lo[lane1] ^= (domainSep << shift1);
        else hi[lane1] ^= (domainSep << (shift1 - 32));

        const lastIdx = rateBytes - 1;
        const lastLane = lastIdx >> 3;
        const lastShift = (lastIdx & 7) * 8;
        if (lastShift < 32) lo[lastLane] ^= (0x80 << lastShift);
        else hi[lastLane] ^= (0x80 << (lastShift - 32));
        keccakF1600(lo, hi);
        offset = -1;
        break;
      }
    }

    if (offset === 0) {
      // Empty input
      lo[0] ^= domainSep;
      const lastIdx = rateBytes - 1;
      const lastLane = lastIdx >> 3;
      const lastShift = (lastIdx & 7) * 8;
      if (lastShift < 32) lo[lastLane] ^= (0x80 << lastShift);
      else hi[lastLane] ^= (0x80 << (lastShift - 32));
      keccakF1600(lo, hi);
    }

    const out = new Uint8Array(outLen);
    let outPos = 0;
    while (outPos < outLen) {
      for (let i = 0; i < 25; i++) {
        const b = i * 8;
        bytes[b] = lo[i] & 0xff;
        bytes[b + 1] = (lo[i] >>> 8) & 0xff;
        bytes[b + 2] = (lo[i] >>> 16) & 0xff;
        bytes[b + 3] = (lo[i] >>> 24) & 0xff;
        bytes[b + 4] = hi[i] & 0xff;
        bytes[b + 5] = (hi[i] >>> 8) & 0xff;
        bytes[b + 6] = (hi[i] >>> 16) & 0xff;
        bytes[b + 7] = (hi[i] >>> 24) & 0xff;
      }
      const copyLen = Math.min(rateBytes, outLen - outPos);
      out.set(bytes.subarray(0, copyLen), outPos);
      outPos += copyLen;
      if (outPos < outLen) {
        keccakF1600(lo, hi);
      }
    }
    return out;
  }

  function sha3_256(data) { return keccakSponge(data, 136, 0x06, 32); }
  function sha3_512(data) { return keccakSponge(data, 72, 0x06, 64); }
  function shake128(data, outLen) { return keccakSponge(data, 168, 0x1f, outLen); }
  function shake256(data, outLen) { return keccakSponge(data, 136, 0x1f, outLen); }

  function concatBytes(...arrays) {
    let total = 0;
    for (const a of arrays) total += a.length;
    const out = new Uint8Array(total);
    let off = 0;
    for (const a of arrays) {
      out.set(a, off);
      off += a.length;
    }
    return out;
  }

  function getRandomBytes(len) {
    const out = new Uint8Array(len);
    const cryptoObj = (typeof globalThis !== 'undefined' && globalThis.crypto)
      || (root && root.crypto);
    if (!cryptoObj || typeof cryptoObj.getRandomValues !== 'function') {
      throw new Error('CSPRNG (crypto.getRandomValues) is unavailable.');
    }
    cryptoObj.getRandomValues(out);
    return out;
  }

  // =========================================================================
  // 2. FIPS 203 ML-KEM-1024 Algebra (q = 3329, n = 256, k = 4)
  // =========================================================================
  const Q = 3329;
  const N = 256;
  const K = 4;
  const ETA1 = 2;
  const ETA2 = 2;
  const DU = 11;
  const DV = 5;

  function zeroize(buf) {
    if (buf && typeof buf.fill === 'function') {
      buf.fill(0);
    }
  }

  // SEC-2026-M10: Constant-time branchless integer Barrett reduction mod Q=3329 (zero `/` or `%` on secret coefficients)
  function modQ(x) {
    const qEst = Number((BigInt(x) * 20159n) >> 26n);
    let r = x - Math.imul(qEst, Q);
    r += Q & (r >> 31);
    r -= Q & ((Q - 1 - r) >> 31);
    r += Q & (r >> 31);
    r -= Q & ((Q - 1 - r) >> 31);
    return r;
  }

  function powMod(base, exp) {
    let res = 1;
    let b = modQ(base);
    let e = exp;
    while (e > 0) {
      if (e & 1) res = (res * b) % Q;
      b = (b * b) % Q;
      e >>>= 1;
    }
    return res;
  }

  function bitRev7(x) {
    let r = 0;
    for (let i = 0; i < 7; i++) {
      r = (r << 1) | ((x >> i) & 1);
    }
    return r;
  }

  // Precompute NTT zetas (FIPS 203 Section 4.3)
  const ZETAS = new Int32Array(128);
  const BASE_ZETAS = new Int32Array(128);
  for (let i = 0; i < 128; i++) {
    const br = bitRev7(i);
    ZETAS[i] = powMod(17, br);
    BASE_ZETAS[i] = powMod(17, 2 * br + 1);
  }
  const INV_128 = 3303; // 128^-1 mod 3329

  function ntt(f) {
    const a = Int32Array.from(f);
    let i = 1;
    for (let len = 128; len >= 2; len >>= 1) {
      for (let start = 0; start < N; start += 2 * len) {
        const zeta = ZETAS[i++];
        for (let j = start; j < start + len; j++) {
          const t = modQ(Math.imul(zeta, a[j + len]));
          a[j + len] = modQ(a[j] - t);
          a[j] = modQ(a[j] + t);
        }
      }
    }
    return a;
  }

  function invNtt(f) {
    const a = Int32Array.from(f);
    let i = 127;
    for (let len = 2; len <= 128; len <<= 1) {
      for (let start = 0; start < N; start += 2 * len) {
        const zeta = ZETAS[i--];
        for (let j = start; j < start + len; j++) {
          const t = a[j];
          a[j] = modQ(t + a[j + len]);
          a[j + len] = modQ(Math.imul(zeta, modQ(a[j + len] - t)));
        }
      }
    }
    for (let j = 0; j < N; j++) {
      a[j] = modQ(Math.imul(a[j], INV_128));
    }
    return a;
  }

  function multiplyNtts(f, g) {
    const h = new Int32Array(N);
    for (let i = 0; i < 128; i++) {
      const a0 = f[2 * i];
      const a1 = f[2 * i + 1];
      const b0 = g[2 * i];
      const b1 = g[2 * i + 1];
      const gamma = BASE_ZETAS[i];
      h[2 * i] = modQ(Math.imul(a0, b0) + Math.imul(modQ(Math.imul(a1, b1)), gamma));
      h[2 * i + 1] = modQ(Math.imul(a0, b1) + Math.imul(a1, b0));
    }
    return h;
  }

  function polyAdd(a, b) {
    const out = new Int32Array(N);
    for (let i = 0; i < N; i++) out[i] = modQ(a[i] + b[i]);
    return out;
  }

  function polySub(a, b) {
    const out = new Int32Array(N);
    for (let i = 0; i < N; i++) out[i] = modQ(a[i] - b[i]);
    return out;
  }

  // SEC-2026-M10 (KyberSlash mitigation): Constant-time integer Barrett compression (zero `/` division on secret data)
  // Exact for all x in [0, 3328] and all d in {1, 4, 5, 10, 11}: floor(((x << d) + 1664) * 10321340 / 2^35) mod 2^d
  function compress(x, d) {
    const twoD = 1 << d;
    const t = BigInt(((x & 0xfff) << d) + 1664);
    return Number((t * 10321340n) >> 35n) & (twoD - 1);
  }

  function decompress(y, d) {
    return (Math.imul(y, Q) + (1 << (d - 1))) >>> d;
  }

  // SEC-2026-M10: Branchless bit packing (no secret-dependent conditional branch)
  function byteEncode(poly, d) {
    const out = new Uint8Array((N * d) / 8);
    let bitPos = 0;
    for (let i = 0; i < N; i++) {
      const val = poly[i];
      for (let b = 0; b < d; b++) {
        out[bitPos >> 3] |= (((val >>> b) & 1) << (bitPos & 7));
        bitPos++;
      }
    }
    return out;
  }

  function byteDecode(bytes, d) {
    const poly = new Int32Array(N);
    const mask = (1 << d) - 1;
    let bitPos = 0;
    for (let i = 0; i < N; i++) {
      let val = 0;
      for (let b = 0; b < d; b++) {
        const bit = (bytes[bitPos >> 3] >>> (bitPos & 7)) & 1;
        val |= (bit << b);
        bitPos++;
      }
      poly[i] = d === 12 ? modQ(val) : (val & mask);
    }
    return poly;
  }

  function sampleNtt(rho, jByte, iByte) {
    const seed = concatBytes(rho, new Uint8Array([jByte, iByte]));
    // 672 bytes (4 SHAKE128 blocks) is >99.9999% sufficient; expand if ever needed
    let streamLen = 672;
    let buf = shake128(seed, streamLen);
    const a = new Int32Array(N);
    let idx = 0;
    let pos = 0;
    while (idx < N) {
      if (pos + 3 > buf.length) {
        streamLen += 336;
        buf = shake128(seed, streamLen);
      }
      const d1 = buf[pos] + 256 * (buf[pos + 1] & 0x0f);
      const d2 = (buf[pos + 1] >>> 4) + 16 * buf[pos + 2];
      pos += 3;
      if (d1 < Q) a[idx++] = d1;
      if (d2 < Q && idx < N) a[idx++] = d2;
    }
    return a;
  }

  function samplePolyCbd(sigma, nonce, eta) {
    const prf = shake256(concatBytes(sigma, new Uint8Array([nonce])), 64 * eta);
    const poly = new Int32Array(N);
    for (let i = 0; i < N; i++) {
      let x = 0;
      let y = 0;
      const baseBit = 2 * i * eta;
      for (let j = 0; j < eta; j++) {
        const b1 = baseBit + j;
        const b2 = baseBit + eta + j;
        x += (prf[b1 >> 3] >>> (b1 & 7)) & 1;
        y += (prf[b2 >> 3] >>> (b2 & 7)) & 1;
      }
      poly[i] = modQ(x - y);
    }
    return poly;
  }

  function kPkeKeyGen(dSeed) {
    const g = sha3_512(concatBytes(dSeed, new Uint8Array([K])));
    const rho = g.subarray(0, 32);
    const sigma = g.subarray(32, 64);

    // Matrix A_hat (k x k)
    const A = Array.from({ length: K }, () => new Array(K));
    for (let i = 0; i < K; i++) {
      for (let j = 0; j < K; j++) {
        A[i][j] = sampleNtt(rho, j, i);
      }
    }

    let nonce = 0;
    const sHat = new Array(K);
    const eHat = new Array(K);
    for (let i = 0; i < K; i++) sHat[i] = ntt(samplePolyCbd(sigma, nonce++, ETA1));
    for (let i = 0; i < K; i++) eHat[i] = ntt(samplePolyCbd(sigma, nonce++, ETA1));

    // t_hat = A_hat * s_hat + e_hat
    const tHat = new Array(K);
    for (let i = 0; i < K; i++) {
      let acc = new Int32Array(N);
      for (let j = 0; j < K; j++) {
        acc = polyAdd(acc, multiplyNtts(A[i][j], sHat[j]));
      }
      tHat[i] = polyAdd(acc, eHat[i]);
    }

    const ekParts = tHat.map(p => byteEncode(p, 12));
    ekParts.push(rho);
    const ekPke = concatBytes(...ekParts);
    const dkPke = concatBytes(...sHat.map(p => byteEncode(p, 12)));
    // Zeroize secret intermediates (SEC-2026-M10)
    zeroize(g);
    for (let i = 0; i < K; i++) { zeroize(sHat[i]); zeroize(eHat[i]); }
    return { ekPke, dkPke };
  }

  function kPkeEncrypt(ekPke, m, rSeed) {
    const tHat = new Array(K);
    for (let i = 0; i < K; i++) {
      tHat[i] = byteDecode(ekPke.subarray(i * 384, (i + 1) * 384), 12);
    }
    const rho = ekPke.subarray(K * 384, K * 384 + 32);

    const A = Array.from({ length: K }, () => new Array(K));
    for (let i = 0; i < K; i++) {
      for (let j = 0; j < K; j++) {
        A[i][j] = sampleNtt(rho, j, i);
      }
    }

    let nonce = 0;
    const yHat = new Array(K);
    const e1 = new Array(K);
    for (let i = 0; i < K; i++) yHat[i] = ntt(samplePolyCbd(rSeed, nonce++, ETA1));
    for (let i = 0; i < K; i++) e1[i] = samplePolyCbd(rSeed, nonce++, ETA2);
    const e2 = samplePolyCbd(rSeed, nonce++, ETA2);

    // u = invNTT(A^T * y_hat) + e1
    const u = new Array(K);
    for (let i = 0; i < K; i++) {
      let acc = new Int32Array(N);
      for (let j = 0; j < K; j++) {
        acc = polyAdd(acc, multiplyNtts(A[j][i], yHat[j]));
      }
      u[i] = polyAdd(invNtt(acc), e1[i]);
    }

    // mu = Decompress_1(ByteDecode_1(m))
    const mBits = byteDecode(m, 1);
    const mu = new Int32Array(N);
    for (let i = 0; i < N; i++) mu[i] = decompress(mBits[i], 1);

    // v = invNTT(t_hat^T * y_hat) + e2 + mu
    let tDotY = new Int32Array(N);
    for (let i = 0; i < K; i++) {
      tDotY = polyAdd(tDotY, multiplyNtts(tHat[i], yHat[i]));
    }
    const v = polyAdd(polyAdd(invNtt(tDotY), e2), mu);

    const c1Parts = u.map(poly => {
      const comp = new Int32Array(N);
      for (let i = 0; i < N; i++) comp[i] = compress(poly[i], DU);
      return byteEncode(comp, DU);
    });
    const vComp = new Int32Array(N);
    for (let i = 0; i < N; i++) vComp[i] = compress(v[i], DV);
    const c2 = byteEncode(vComp, DV);
    const ct = concatBytes(...c1Parts, c2);
    // Zeroize secret intermediates (SEC-2026-M10)
    for (let i = 0; i < K; i++) { zeroize(yHat[i]); zeroize(e1[i]); zeroize(u[i]); }
    zeroize(e2); zeroize(mBits); zeroize(mu); zeroize(tDotY); zeroize(v); zeroize(vComp);
    return ct;
  }

  function kPkeDecrypt(dkPke, c) {
    const uStride = 32 * DU; // 352 bytes per polynomial
    const u = new Array(K);
    for (let i = 0; i < K; i++) {
      const dec = byteDecode(c.subarray(i * uStride, (i + 1) * uStride), DU);
      const poly = new Int32Array(N);
      for (let j = 0; j < N; j++) poly[j] = decompress(dec[j], DU);
      u[i] = poly;
    }
    const vDec = byteDecode(c.subarray(K * uStride), DV);
    const v = new Int32Array(N);
    for (let j = 0; j < N; j++) v[j] = decompress(vDec[j], DV);

    const sHat = new Array(K);
    for (let i = 0; i < K; i++) {
      sHat[i] = byteDecode(dkPke.subarray(i * 384, (i + 1) * 384), 12);
    }

    let sDotU = new Int32Array(N);
    for (let i = 0; i < K; i++) {
      sDotU = polyAdd(sDotU, multiplyNtts(sHat[i], ntt(u[i])));
    }
    const w = polySub(v, invNtt(sDotU));
    const mBits = new Int32Array(N);
    for (let i = 0; i < N; i++) mBits[i] = compress(w[i], 1);
    const msg = byteEncode(mBits, 1);
    // Zeroize secret intermediates (SEC-2026-M10)
    for (let i = 0; i < K; i++) { zeroize(sHat[i]); }
    zeroize(sDotU); zeroize(w); zeroize(mBits);
    return msg;
  }

  function validateSeed32(seed, label) {
    if (seed === null || seed === undefined) {
      return getRandomBytes(32);
    }
    const arr = seed instanceof Uint8Array ? Uint8Array.from(seed) : Uint8Array.from(seed);
    if (arr.length !== 32) {
      zeroize(arr);
      throw new Error(`Invalid ML-KEM-1024 ${label} length (expected 32 bytes).`);
    }
    return arr;
  }

  function constantTimeEqual(a, b) {
    if (a.length !== b.length) return false;
    let diff = 0;
    for (let i = 0; i < a.length; i++) diff |= (a[i] ^ b[i]);
    return diff === 0;
  }

  /**
   * FIPS 203 Algorithm 19: ML-KEM.KeyGen() -> { ek (1568 B), dk (3168 B) }
   */
  function keygen(dSeed = null, zSeed = null) {
    const d = validateSeed32(dSeed, 'dSeed');
    const z = validateSeed32(zSeed, 'zSeed');
    try {
      const { ekPke, dkPke } = kPkeKeyGen(d);
      const hEk = sha3_256(ekPke);
      const dk = concatBytes(dkPke, ekPke, hEk, z);
      zeroize(dkPke);
      return { ek: ekPke, dk };
    } finally {
      zeroize(d);
      zeroize(z);
    }
  }

  /**
   * FIPS 203 Algorithm 20: ML-KEM.Encaps(ek) -> { ct (1568 B), ss (32 B) }
   */
  function encapsulate(ek, mSeed = null) {
    if (!(ek instanceof Uint8Array) || ek.length !== 1568) {
      throw new Error('Invalid ML-KEM-1024 encapsulation key (expected 1568 bytes).');
    }
    // Modulus check (FIPS 203 Section 7.2)
    for (let i = 0; i < K; i++) {
      const slice = ek.subarray(i * 384, (i + 1) * 384);
      const reEncoded = byteEncode(byteDecode(slice, 12), 12);
      if (!constantTimeEqual(slice, reEncoded)) {
        throw new Error('Invalid ML-KEM-1024 encapsulation key: coefficient >= q.');
      }
    }
    const m = validateSeed32(mSeed, 'mSeed');
    const mWithHash = concatBytes(m, sha3_256(ek));
    const g = sha3_512(mWithHash);
    try {
      const ss = Uint8Array.from(g.subarray(0, 32));
      const r = g.subarray(32, 64);
      const ct = kPkeEncrypt(ek, m, r);
      return { ct, ss };
    } finally {
      zeroize(m);
      zeroize(mWithHash);
      zeroize(g);
    }
  }

  /**
   * FIPS 203 Algorithm 21: ML-KEM.Decaps(dk, ct) -> ss (32 B, with FO implicit rejection)
   */
  function decapsulate(dk, ct) {
    if (!(dk instanceof Uint8Array) || dk.length !== 3168) {
      throw new Error('Invalid ML-KEM-1024 decapsulation key (expected 3168 bytes).');
    }
    if (!(ct instanceof Uint8Array) || ct.length !== 1568) {
      throw new Error('Invalid ML-KEM-1024 ciphertext (expected 1568 bytes).');
    }
    const dkPke = dk.subarray(0, 1536);
    const ekPke = dk.subarray(1536, 3104);
    const hEk = dk.subarray(3104, 3136);
    const z = dk.subarray(3136, 3168);

    // AUD-J-14 / FIPS 203 Section 7.3: Decapsulation key hash check H(ek) === dk[3104..3136]
    if (!constantTimeEqual(sha3_256(ekPke), hEk)) {
      throw new Error('Invalid ML-KEM-1024 decapsulation key: H(ek) mismatch.');
    }

    const mPrime = kPkeDecrypt(dkPke, ct);
    const mPrimeHEk = concatBytes(mPrime, hEk);
    const gPrime = sha3_512(mPrimeHEk);
    const zCt = concatBytes(z, ct);
    const kBar = shake256(zCt, 32);
    let cPrime = null;
    try {
      const kPrime = gPrime.subarray(0, 32);
      const rPrime = gPrime.subarray(32, 64);
      cPrime = kPkeEncrypt(ekPke, mPrime, rPrime);

      // Constant-time branchless select between kPrime (valid) and kBar (implicit rejection)
      const match = constantTimeEqual(ct, cPrime);
      const mask = (-Number(match)) & 0xff;
      const invMask = (~mask) & 0xff;
      const out = new Uint8Array(32);
      for (let i = 0; i < 32; i++) {
        out[i] = (kPrime[i] & mask) | (kBar[i] & invMask);
      }
      return out;
    } finally {
      // Zeroize all intermediate secret buffers (SEC-2026-M10)
      zeroize(mPrime);
      zeroize(mPrimeHEk);
      zeroize(gPrime);
      zeroize(zCt);
      zeroize(kBar);
      if (cPrime) zeroize(cPrime);
    }
  }

  const api = {
    SPEC: {
      name: 'ML-KEM-1024',
      standard: 'FIPS 203',
      nistLevel: 5,
      ekBytes: 1568,
      dkBytes: 3168,
      ctBytes: 1568,
      ssBytes: 32
    },
    keygen,
    encapsulate,
    decapsulate,
    sha3_256,
    sha3_512,
    shake128,
    shake256
  };

  if (root) {
    root.AtelierMlKem1024 = api;
  }
})(typeof window !== 'undefined' ? window : globalThis);
