/**
 * Atelier by GallusTech - Phase E (Lot 3): Dynamic External App Agent Bridge (`WebAppAgentBridge.js`)
 *
 * Dynamically discovers and bridges external standalone/WASM applications into `window.sys.agentTools`:
 *   1. ArtCraft WASM apps (`craft-web-api`): auto-discovers `iframe.contentWindow.<prefix>` exposing
 *      `commands()`, `execute()`, `docInspect()`, `uiInspect()`, `screenshot()`, `request()` across
 *      WordCraft, GridCraft, DeckCraft, CADCraft, PdfCraft, FilmCraft, and any future Craft app.
 *   2. Universal third-party external apps: open origin-locked `postMessage` cooperative protocol
 *      (`webos:agent-register-tools`, `webos:agent-context`, `webos:agent-call`, `webos:agent-result`).
 *
 * Security invariants:
 *   - Strictly verifies `event.origin === window.location.origin` AND `event.source === iframe.contentWindow`.
 *   - Enforces user `disabled_apps` exclusions and `read_only` / Human-in-the-Loop risk classification.
 *   - Caps screenshot payloads and tool outputs to protect memory and LLM context budgets.
 */
(function (window) {
  'use strict';

  const MAX_RESULT_CHARS = 28000;
  const MAX_BATCH_STEPS = 120;
  const MAX_SCREENSHOT_BASE64 = 1800000; // ~1.35 MB binary PNG max
  const RPC_TIMEOUT_MS = 20000;

  function plainObject(val) {
    return (val && typeof val === 'object' && !Array.isArray(val)) ? val : {};
  }

  /**
   * Repairs common LLM tool-call serialization quirks before dispatching to Craft WASM engines:
   *  - GridCraft `range.setValues` receiving JSON-stringified rows or 1D arrays instead of `[[...]]`
   *  - Hex color format mismatch (`#RRGGBB` required by DeckCraft/GridCraft vs bare `RRGGBB` in WordCraft)
   */
  function normalizeHexColorForApp(appId, val) {
    if (typeof val !== 'string') return val;
    const s = val.trim();
    const id = String(appId || '').toLowerCase();
    if (id === 'wordcraft') {
      return /^#[0-9a-f]{6}$/i.test(s) ? s.slice(1).toUpperCase() : val;
    }
    if (id === 'deckcraft' || id === 'gridcraft') {
      return /^[0-9a-f]{6}$/i.test(s) ? ('#' + s.toUpperCase()) : val;
    }
    return val;
  }

  function unescapeLlmTextLiterals(str) {
    if (typeof str !== 'string' || str.indexOf('\\') === -1) return str;
    // Repair common LLM double-escaped newline/tab sequences ("Line 1\\nLine 2") when no real newlines exist
    // Avoid touching Windows-like drive paths (e.g. C:\new) by checking for drive/path prefix.
    if (/^[a-zA-Z]:\\/.test(str)) return str;
    if (str.indexOf('\n') === -1 && /\\r\\n|\\n/.test(str)) {
      return str
        .replace(/\\r\\n/g, '\n')
        .replace(/\\n/g, '\n')
        .replace(/\\t/g, '\t');
    }
    return str;
  }

  function normalizeCraftCommandParams(appId, cmd, rawParams) {
    const params = Object.assign({}, plainObject(rawParams));
    const cmdLow = String(cmd || '').toLowerCase();

    // Auto-repair LLM double-escaped "\\n" / "\\t" inside Craft text insertion commands
    if (
      typeof params.text === 'string' &&
      /^(text\.|para\.|paragraph\.|shape\.|cell\.|note\.|comment\.|header\.|footer\.)/i.test(cmdLow)
    ) {
      params.text = unescapeLlmTextLiterals(params.text);
      // WordCraft `text.insert` requires `paragraphs: true` to split "\n" into real paragraphs
      if (String(appId || '').toLowerCase() === 'wordcraft' && cmdLow === 'text.insert' && params.text.indexOf('\n') !== -1 && params.paragraphs === undefined) {
        params.paragraphs = true;
      }
    }
    if (typeof params.content === 'string' && /^(text\.|para\.|paragraph\.|document\.)/i.test(cmdLow)) {
      params.content = unescapeLlmTextLiterals(params.content);
    }

    // SolidCraft/CADCraft convenience alias: `solid.extrude` / `surface.extrude` expects `distance`, not `depth`
    if ((cmdLow === 'solid.extrude' || cmdLow === 'surface.extrude') && params.distance === undefined && params.depth !== undefined) {
      params.distance = params.depth;
      delete params.depth;
    }

    // Auto-normalize hex color fields (`#RRGGBB` vs `RRGGBB`) per Craft app conventions
    if (typeof params.color === 'string') {
      params.color = normalizeHexColorForApp(appId, params.color);
    }
    if (params.colors && typeof params.colors === 'object' && !Array.isArray(params.colors)) {
      const fixedColors = {};
      for (const [k, v] of Object.entries(params.colors)) {
        fixedColors[k] = normalizeHexColorForApp(appId, v);
      }
      params.colors = fixedColors;
    }
    if (params.gradient && typeof params.gradient === 'object' && Array.isArray(params.gradient.stops)) {
      params.gradient = Object.assign({}, params.gradient, {
        stops: params.gradient.stops.map((st) =>
          (Array.isArray(st) && st.length >= 2) ? [st[0], normalizeHexColorForApp(appId, st[1])] : st
        )
      });
    }

    if (cmdLow === 'range.setvalues' && params.values !== undefined) {
      let v = params.values;

      // Case 1: LLM sent `values` as a JSON string (e.g. '[["a","b"]]' or '["a","b"],["c","d"]')
      if (typeof v === 'string') {
        const trimmed = v.trim();
        let parsed = null;
        try { parsed = JSON.parse(trimmed); } catch (e) {}
        if (parsed === null && trimmed.startsWith('[')) {
          try { parsed = JSON.parse('[' + trimmed + ']'); } catch (e) {}
        }
        if (Array.isArray(parsed)) {
          v = parsed;
        }
      }

      // Case 2: LLM sent array whose elements are JSON-stringified rows (or multi-row fragments)
      if (Array.isArray(v)) {
        const repairedRows = [];
        let changed = false;
        let allPrimitives = v.length > 0 && v.every((item) => !Array.isArray(item) && (item === null || typeof item !== 'object'));

        if (allPrimitives) {
          // Check whether elements are actually JSON-stringified row arrays like '["a","b"]' or '["a"],["b"]'
          const hasJsonArrayStr = v.some((item) => typeof item === 'string' && /^\s*\[/.test(item));
          if (hasJsonArrayStr) {
            for (const item of v) {
              if (typeof item === 'string' && /^\s*\[/.test(item)) {
                const t = item.trim();
                let parsed = null;
                try { parsed = JSON.parse(t); } catch (e) {}
                if (parsed === null) {
                  try { parsed = JSON.parse('[' + t + ']'); } catch (e) {}
                }
                if (Array.isArray(parsed)) {
                  if (parsed.length > 0 && parsed.every((sub) => Array.isArray(sub))) {
                    parsed.forEach((sub) => repairedRows.push(sub));
                  } else {
                    repairedRows.push(parsed);
                  }
                  changed = true;
                  continue;
                }
              }
              repairedRows.push([item]);
            }
          } else {
            // Plain 1D row like ["Header 1", "Header 2"] -> wrap as 1-row 2D matrix
            repairedRows.push(v);
            changed = true;
          }
        } else {
          for (const row of v) {
            if (Array.isArray(row) && row.length === 1 && typeof row[0] === 'string' && /^\s*\[/.test(row[0])) {
              const t = row[0].trim();
              let parsed = null;
              try { parsed = JSON.parse(t); } catch (e) {}
              if (parsed === null) {
                try { parsed = JSON.parse('[' + t + ']'); } catch (e) {}
              }
              if (Array.isArray(parsed)) {
                if (parsed.length > 0 && parsed.every((sub) => Array.isArray(sub))) {
                  parsed.forEach((sub) => repairedRows.push(sub));
                } else {
                  repairedRows.push(parsed);
                }
                changed = true;
                continue;
              }
            }
            repairedRows.push(Array.isArray(row) ? row : [row]);
          }
        }

        if (changed || repairedRows.length > 0) {
          params.values = repairedRows;
        }
      }
    }
    return params;
  }

  function withTimeout(promise, ms, label) {
    return new Promise((resolve, reject) => {
      let settled = false;
      const timer = setTimeout(() => {
        if (!settled) {
          settled = true;
          reject(new Error(`${label || 'Agent RPC'} timed out after ${ms}ms.`));
        }
      }, ms);
      Promise.resolve(promise).then(
        (val) => {
          if (!settled) {
            settled = true;
            clearTimeout(timer);
            resolve(val);
          }
        },
        (err) => {
          if (!settled) {
            settled = true;
            clearTimeout(timer);
            reject(err);
          }
        }
      );
    });
  }

  function unwrapCraftResult(raw) {
    if (raw && typeof raw === 'object' && ('ok' in raw)) {
      if (raw.ok === false) {
        return {
          success: false,
          error: String(raw.error || 'Craft API returned ok=false'),
          raw
        };
      }
      return {
        success: true,
        result: ('result' in raw) ? raw.result : raw
      };
    }
    return { success: true, result: raw };
  }

  function truncateValue(val, maxChars = MAX_RESULT_CHARS) {
    try {
      const json = JSON.stringify(val);
      if (typeof json === 'string' && json.length <= maxChars) {
        return { data: val, truncated: false };
      }
      if (Array.isArray(val)) {
        const sliced = [];
        let acc = 2;
        for (const item of val) {
          const itemStr = JSON.stringify(item);
          if (acc + itemStr.length + 2 > maxChars) break;
          sliced.push(item);
          acc += itemStr.length + 2;
        }
        return { data: sliced, truncated: true, total_items: val.length };
      }
      return {
        data: String(json).slice(0, maxChars) + '… [truncated]',
        truncated: true
      };
    } catch (e) {
      return { data: String(val).slice(0, maxChars), truncated: true };
    }
  }

  function extractBase64Png(raw) {
    if (!raw) return null;
    if (typeof raw === 'string') {
      const dataUrlMatch = raw.match(/^data:(image\/[a-zA-Z0-9.+-]+);base64,([A-Za-z0-9+/=\s]+)$/);
      if (dataUrlMatch) {
        return { mime: dataUrlMatch[1], data: dataUrlMatch[2].replace(/\s+/g, '') };
      }
      if (/^[A-Za-z0-9+/=]{64,}$/.test(raw.trim())) {
        return { mime: 'image/png', data: raw.trim() };
      }
      return null;
    }
    if (typeof raw === 'object') {
      const inner = ('result' in raw && raw.result) ? raw.result : raw;
      if (typeof inner === 'string') return extractBase64Png(inner);
      if (inner && typeof inner === 'object') {
        const b64 = inner.png_base64 || inner.pngBase64 || inner.pngbase64 || inner.data_base64 || inner.base64 || inner.data || inner.image || inner.png;
        if (typeof b64 === 'string' && b64.length > 32) {
          const parsed = extractBase64Png(b64);
          if (parsed) {
            return { mime: inner.mime || inner.mimeType || parsed.mime || 'image/png', data: parsed.data };
          }
        }
      }
    }
    return null;
  }

  function sanitizeToolIdPart(str) {
    return String(str || '').toLowerCase().replace(/[^a-z0-9_]/g, '_').replace(/_+/g, '_').replace(/^_|_$/g, '');
  }

  class WebAppAgentBridge {
    constructor() {
      this.pmToolsByApp = new Map();     // appId -> Array<toolDef>
      this.pmContextByApp = new Map();   // appId -> object
      this.remoteCraftByApp = new Map(); // appId -> { prefix, methods, iframe, inst }
      this.pendingCalls = new Map();     // callId -> { resolve, reject, timer, appId, isCraftRpc? }
      this._commandsCache = new Map();   // cacheKey -> { ts, list }
      this._callSeq = 0;
      this._bound = false;
      this._provider = null;
    }

    async _getEnabledCommands(t, forceRefresh = false) {
      if (!t || !t.api || typeof t.api.commands !== 'function') return [];
      const key = `${t.appId}:${t.windowId || ''}`;
      const cached = this._commandsCache.get(key);
      if (!forceRefresh && cached && (Date.now() - cached.ts) < 60000) {
        return cached.list;
      }
      const raw = await withTimeout(t.api.commands(), RPC_TIMEOUT_MS, `${t.prefix}.commands`);
      const unwrapped = unwrapCraftResult(raw);
      if (!unwrapped.success) return [];
      let list = unwrapped.result;
      if (list && typeof list === 'object' && !Array.isArray(list) && Array.isArray(list.commands)) {
        list = list.commands;
      }
      if (!Array.isArray(list)) return [];
      const enabled = list.filter((item) => !item || item.enabled !== false);
      this._commandsCache.set(key, { ts: Date.now(), list: enabled });
      return enabled;
    }

    _formatCompactCommand(item) {
      const entry = {
        id: item.id || item.name,
        label: item.label || item.description || ''
      };
      if (item.params !== undefined && item.params !== '{}') {
        const pStr = typeof item.params === 'string' ? item.params : JSON.stringify(item.params);
        entry.params = pStr.length > 360 ? (pStr.slice(0, 360) + '…') : item.params;
      }
      return entry;
    }

    async _suggestCommands(t, failedCmd) {
      try {
        const enabled = await this._getEnabledCommands(t, false);
        if (!enabled.length) return [];
        const low = String(failedCmd || '').toLowerCase();
        const parts = low.split(/[._\-\s]+/).filter(Boolean);
        const ns = low.includes('.') ? low.split('.')[0] : (parts[0] || '');
        const scored = [];
        for (const item of enabled) {
          const id = String((item && (item.id || item.name)) || '').toLowerCase();
          if (!id) continue;
          let score = 0;
          if (id === low) score += 100;
          if (ns && id.startsWith(ns + '.')) score += 40;
          for (const p of parts) {
            if (p.length >= 2 && id.includes(p)) score += 15;
          }
          if (score > 0) scored.push({ score, item });
        }
        scored.sort((a, b) => b.score - a.score);
        return scored.slice(0, 8).map((s) => this._formatCompactCommand(s.item));
      } catch (e) {
        return [];
      }
    }

    init() {
      if (!this._bound && typeof window.addEventListener === 'function') {
        this._bound = true;
        window.addEventListener('message', (evt) => this._handlePostMessage(evt));
      }
      this._registerWithRegistry();
    }

    _registerWithRegistry() {
      if (this._provider) return;
      const reg = window.sys && window.sys.agentTools;
      if (!reg || typeof reg.registerProvider !== 'function') return;

      this._provider = {
        id: 'webapp-agent-bridge',
        getContext: (ctx) => this.collectExternalContexts(ctx && ctx.disabledApps),
        getWindowContexts: (ctx) => this.collectExternalWindowContexts(ctx && ctx.disabledApps),
        getTools: (ctx) => this.getDynamicTools(ctx && ctx.autonomyLevel, ctx && ctx.disabledApps)
      };
      reg.registerProvider(this._provider);
    }

    /**
     * Cleans up any registered postMessage tools, context, and pending calls when an iframe closes or reloads.
     */
    detachApp(appId) {
      const id = String(appId || '');
      if (!id) return;
      this.pmToolsByApp.delete(id);
      this.pmContextByApp.delete(id);
      this.remoteCraftByApp.delete(id);
      for (const k of Array.from(this._commandsCache.keys())) {
        if (k === id || k.startsWith(id + ':')) {
          this._commandsCache.delete(k);
        }
      }
      for (const [callId, entry] of this.pendingCalls.entries()) {
        if (entry.appId === id) {
          clearTimeout(entry.timer);
          this.pendingCalls.delete(callId);
          entry.reject(new Error(`Application '${id}' closed before completing tool call.`));
        }
      }
    }

    /**
     * Returns all currently mounted standalone web app instances from WebAppHost.
     */
    _getHostInstances() {
      const host = (window.sys && window.sys.webAppHost) || window.WebAppHost;
      if (!host || !host.instances) return [];
      return Array.from(host.instances.values());
    }

    _invokeCraftRpc(inst, iframe, method, args = {}) {
      return new Promise((resolve, reject) => {
        if (!iframe || !iframe.contentWindow) {
          reject(new Error(`Iframe for '${(inst && inst.id) || 'craft'}' is not available.`));
          return;
        }
        const appId = String((inst && inst.id) || '');
        const callId = `crpc_${Date.now()}_${++this._callSeq}`;
        const timer = setTimeout(() => {
          this.pendingCalls.delete(callId);
          reject(new Error(`Craft RPC '${method}' on '${appId}' timed out after ${RPC_TIMEOUT_MS}ms.`));
        }, RPC_TIMEOUT_MS);

        this.pendingCalls.set(callId, { resolve, reject, timer, appId, isCraftRpc: true });
        const targetOrigin = (inst && typeof inst.getTargetOrigin === 'function')
          ? inst.getTargetOrigin()
          : ((window.location && window.location.origin) ? window.location.origin : '*');
        try {
          iframe.contentWindow.postMessage({
            type: 'webos:craft-rpc',
            callId,
            method,
            args: plainObject(args)
          }, targetOrigin);
        } catch (err) {
          clearTimeout(timer);
          this.pendingCalls.delete(callId);
          reject(err);
        }
      });
    }

    _buildRemoteCraftProxy(inst, iframe, info) {
      const m = (info && info.methods && typeof info.methods === 'object') ? info.methods : {};
      const proxy = {
        commands: () => this._invokeCraftRpc(inst, iframe, 'commands', {}),
        execute: (cmd, params = {}) => this._invokeCraftRpc(inst, iframe, 'execute', { cmd, params: plainObject(params) }),
        screenshot: (params = {}) => this._invokeCraftRpc(inst, iframe, 'screenshot', { params: plainObject(params) }),
        _domAction: (action) => this._invokeCraftRpc(inst, iframe, 'domAction', { action })
      };
      if (m.docInspect !== false) {
        proxy.docInspect = (params = {}) => this._invokeCraftRpc(inst, iframe, 'docInspect', { params: plainObject(params) });
      }
      if (m.uiInspect !== false) {
        proxy.uiInspect = (params = {}) => this._invokeCraftRpc(inst, iframe, 'uiInspect', { params: plainObject(params) });
      }
      if (m.request !== false) {
        proxy.request = (rpcMethod, params = {}) => this._invokeCraftRpc(inst, iframe, 'request', { rpcMethod, params: plainObject(params) });
      }
      return proxy;
    }

    /**
     * Detects a live `craft-web-api` handle on a mounted StandaloneWebAppInstance
     * (direct same-origin access OR zero-privilege postMessage proxy via webapp-vfs-shim.js for opaque/cross-origin sandboxes).
     */
    detectCraftApiForInstance(inst) {
      if (!inst || !inst.id) return null;
      const iframe = typeof inst.getIframeElement === 'function' ? inst.getIframeElement() : null;
      if (!iframe || !iframe.contentWindow) return null;

      let sameOriginOk = false;
      let cw = null;
      try {
        cw = iframe.contentWindow;
        // Same-origin probe
        void cw.location && cw.location.origin;
        sameOriginOk = true;
      } catch (e) {
        sameOriginOk = false;
      }

      if (sameOriginOk && cw) {
        const isCraftHandle = (obj) => Boolean(
          obj && typeof obj === 'object' &&
          typeof obj.commands === 'function' &&
          typeof obj.execute === 'function'
        );

        const candidates = [];
        if (inst.hostBridge && inst.hostBridge.prefix) candidates.push(String(inst.hostBridge.prefix));
        if (inst.manifest && inst.manifest.craftApiPrefix) candidates.push(String(inst.manifest.craftApiPrefix));
        candidates.push(String(inst.id));
        candidates.push(String(inst.id).replace(/[^a-z0-9]/gi, '').toLowerCase());

        for (const key of candidates) {
          if (!key) continue;
          try {
            if (isCraftHandle(cw[key])) {
              return { appId: inst.id, windowId: inst.windowId, prefix: key, api: cw[key], iframe, inst, isRemote: false };
            }
          } catch (e) {}
        }

        // Auto-discovery fallback: scan global keys ending with 'craft' or exposing craft-web-api signature
        try {
          const keys = Object.keys(cw);
          for (const key of keys) {
            if (!/craft/i.test(key)) continue;
            try {
              if (isCraftHandle(cw[key])) {
                return { appId: inst.id, windowId: inst.windowId, prefix: key, api: cw[key], iframe, inst, isRemote: false };
              }
            } catch (e) {}
          }
        } catch (e) {}
      }

      // Opaque-sandbox / cross-origin Craft API announced via webapp-vfs-shim.js (`webos:craft-ready`)
      const remote = this.remoteCraftByApp.get(String(inst.id));
      if (remote && remote.prefix && (!remote.iframe || remote.iframe === iframe || remote.iframe.contentWindow === iframe.contentWindow)) {
        return {
          appId: inst.id,
          windowId: inst.windowId,
          prefix: remote.prefix,
          api: this._buildRemoteCraftProxy(inst, iframe, remote),
          iframe,
          inst,
          isRemote: true
        };
      }

      // Throttled passive re-probe in case the iframe booted before WebAppAgentBridge initialized
      if (!sameOriginOk && iframe.contentWindow && typeof iframe.contentWindow.postMessage === 'function') {
        const now = Date.now();
        this._lastProbeAt = this._lastProbeAt || new Map();
        const prev = this._lastProbeAt.get(String(inst.id)) || 0;
        if (now - prev >= 1500) {
          this._lastProbeAt.set(String(inst.id), now);
          try {
            const targetOrigin = typeof inst.getTargetOrigin === 'function' ? inst.getTargetOrigin() : '*';
            iframe.contentWindow.postMessage({ type: 'webos:craft-probe' }, targetOrigin);
          } catch (_e) {}
        }
      }

      return null;
    }

    /**
     * Lists all currently open external apps that expose a live `craft-web-api` handle.
     */
    listLiveCraftApps(disabledSet = new Set()) {
      const found = [];
      for (const inst of this._getHostInstances()) {
        if (!inst || !inst.id || disabledSet.has(inst.id)) continue;
        const detected = this.detectCraftApiForInstance(inst);
        if (detected) found.push(detected);
      }
      return found;
    }

    /**
     * Waits up to `timeoutMs` for a launched external app to expose `craft-web-api` or `webos:agent-register-tools`.
     */
    async waitForAppReady(appId, timeoutMs = 8000) {
      const id = String(appId || '');
      if (!id) return { ready: false, protocol: null };
      const host = (window.sys && window.sys.webAppHost) || window.WebAppHost;
      const inst = host && typeof host.get === 'function' ? host.get(id) : null;
      if (!inst) return { ready: false, protocol: null };

      const start = Date.now();
      while (Date.now() - start < timeoutMs) {
        const craft = this.detectCraftApiForInstance(inst);
        if (craft) {
          return { ready: true, protocol: 'craft-web-api', prefix: craft.prefix };
        }
        if (this.pmToolsByApp.has(id) && this.pmToolsByApp.get(id).length > 0) {
          return { ready: true, protocol: 'webos:agent', tools_count: this.pmToolsByApp.get(id).length };
        }
        // Actively probe sandboxed/cross-origin iframe shim in case craft-ready fired earlier
        try {
          const iframe = typeof inst.getIframeElement === 'function' ? inst.getIframeElement() : null;
          if (iframe && iframe.contentWindow && typeof iframe.contentWindow.postMessage === 'function') {
            const targetOrigin = typeof inst.getTargetOrigin === 'function' ? inst.getTargetOrigin() : '*';
            iframe.contentWindow.postMessage({ type: 'webos:craft-probe' }, targetOrigin);
          }
        } catch (_e) {}
        await new Promise((r) => setTimeout(r, 250));
      }
      return { ready: false, protocol: null };
    }

    /**
     * Resolves a Craft app target by `window_id` or `app_id`, falling back to the active Craft window or sole open Craft app.
     */
    _resolveCraftTarget(requestedAppId, disabledSet, requestedWindowId = '') {
      const live = this.listLiveCraftApps(disabledSet);
      if (live.length === 0) {
        return { error: 'No Craft WASM application with craft-web-api is currently open. Launch one first with os_launch_app (e.g. wordcraft, gridcraft, deckcraft, cadcraft, pdfcraft, filmcraft).' };
      }
      if (requestedWindowId) {
        const winId = String(requestedWindowId).trim();
        const byWin = live.find((c) => c.windowId === winId);
        if (byWin) return { target: byWin };
        return { error: `No open Craft app found for window_id '${winId}'. Open Craft windows: ${live.map(c => `${c.appId} (${c.windowId})`).join(', ')}.` };
      }
      if (requestedAppId) {
        const wanted = String(requestedAppId).trim().toLowerCase();
        if (disabledSet && disabledSet.has(wanted)) {
          return { error: `Application '${wanted}' is excluded from AI Agent access.` };
        }
        const exact = live.find((c) => c.appId.toLowerCase() === wanted || c.prefix.toLowerCase() === wanted || String(c.windowId || '').toLowerCase() === wanted);
        if (!exact) {
          return { error: `Craft app '${requestedAppId}' is not currently open or its WASM API is still booting. Open Craft apps: ${live.map(c => c.appId).join(', ')}.` };
        }
        return { target: exact };
      }
      const wm = window.WindowManager;
      if (wm && wm.activeWindowId) {
        const activeMatch = live.find((c) => c.windowId === wm.activeWindowId);
        if (activeMatch) return { target: activeMatch };
      }
      if (live.length === 1) return { target: live[0] };
      return { error: `Multiple Craft apps are open (${live.map(c => `${c.appId} [${c.windowId}]`).join(', ')}). Specify app_id or window_id explicitly.` };
    }

    /**
     * Collects live external app context keyed by appId (Craft API availability + custom postMessage app context).
     */
    collectExternalContexts(disabledSet = new Set()) {
      const disabled = disabledSet instanceof Set ? disabledSet : new Set(Array.isArray(disabledSet) ? disabledSet : []);
      const contexts = {};

      for (const craft of this.listLiveCraftApps(disabled)) {
        contexts[craft.appId] = {
          agent_protocol: 'craft-web-api',
          window_id: craft.windowId || null,
          craft_prefix: craft.prefix,
          active_file: craft.inst.activeFile ? craft.inst.activeFile.name : null,
          is_dirty: Boolean(craft.inst.isDirty),
          available_tools: ['craft_commands', 'craft_doc_inspect', 'craft_ui_inspect', 'craft_execute', 'craft_execute_batch', 'craft_save_to_vfs', 'craft_screenshot']
        };
      }

      for (const [appId, customCtx] of this.pmContextByApp.entries()) {
        if (disabled.has(appId)) continue;
        const host = (window.sys && window.sys.webAppHost) || window.WebAppHost;
        const inst = host && typeof host.get === 'function' ? host.get(appId) : null;
        contexts[appId] = Object.assign({}, contexts[appId] || {}, {
          agent_protocol: 'webos:agent',
          window_id: (inst && inst.windowId) || null,
          context: customCtx
        });
      }

      return contexts;
    }

    /**
     * Collects live external app context keyed by window_id (Phase H Lot 1 — Multi-Window AI Hub).
     */
    collectExternalWindowContexts(disabledSet = new Set()) {
      const byApp = this.collectExternalContexts(disabledSet);
      const byWin = {};
      for (const snap of Object.values(byApp)) {
        if (snap && snap.window_id) {
          byWin[snap.window_id] = snap;
        }
      }
      return byWin;
    }

    _findBackstageCloseButton(doc) {
      if (!doc || typeof doc.querySelectorAll !== 'function') return null;
      try {
        const direct = doc.querySelector('[data-backstage-close], [data-action="close-backstage"], .backstage-back, .backstage-close');
        if (direct && typeof direct.click === 'function') return direct;
        const buttons = doc.querySelectorAll('button, [role="button"]');
        for (const btn of buttons) {
          if (!btn || typeof btn.click !== 'function') continue;
          const style = btn.ownerDocument && btn.ownerDocument.defaultView && typeof btn.ownerDocument.defaultView.getComputedStyle === 'function'
            ? btn.ownerDocument.defaultView.getComputedStyle(btn)
            : null;
          if (style && (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0')) continue;
          const txt = String(btn.textContent || '').replace(/\s+/g, ' ').trim();
          if (!txt) continue;
          if (/^[\s<←‹\u2039\u2190]*((?:revenir|retour)\s+[àa]|back\s+to)(?=\s|$)/i.test(txt)) {
            return btn;
          }
        }
      } catch (e) {}
      return null;
    }

    async _isBackstageOpen(target) {
      if (!target) return false;
      if (target.isRemote && target.api && typeof target.api._domAction === 'function') {
        try {
          const hasBtn = await withTimeout(target.api._domAction('hasBackstageClose'), 1500, 'domAction.hasBackstageClose');
          if (hasBtn) return true;
        } catch (_e) {}
      } else {
        try {
          const doc = target.iframe && target.iframe.contentDocument;
          if (this._findBackstageCloseButton(doc)) return true;
        } catch (_e) {}
      }
      if (!target.api || typeof target.api.uiInspect !== 'function') return false;
      try {
        const uiRaw = await withTimeout(target.api.uiInspect({}), 2500, `${target.prefix}.uiInspect`);
        const uiUnwrapped = unwrapCraftResult(uiRaw);
        const uiStr = JSON.stringify(uiUnwrapped.result || '').toLowerCase();
        return /"backstage(?:_open|_page|_visible)?"\s*:\s*(true|"[^"]+"|\{)/.test(uiStr)
          || /"(start_?screen|start_?page|file_?menu|home_?screen|welcome_?screen|welcome)"\s*:\s*true/.test(uiStr)
          || /"(screen|page|panel|overlay|mode|view)"\s*:\s*"(start|backstage|welcome|home|file_menu)"/.test(uiStr);
      } catch (e) {
        return false;
      }
    }

    async _dismissBackstage(target, forceTryApi = false) {
      if (!target) return false;
      let cw = null;
      let doc = null;
      let canvas = null;
      if (!target.isRemote) {
        try {
          cw = target.iframe && target.iframe.contentWindow;
          doc = target.iframe && target.iframe.contentDocument;
          canvas = doc && doc.querySelector('canvas');
        } catch (_e) {}
      }
      let dismissed = false;

      // 1. Click visible HTML Backstage "Back to / Revenir à <doc> [Esc]" button if present (e.g. SolidCraft HTML shell)
      if (target.isRemote && target.api && typeof target.api._domAction === 'function') {
        try {
          const clicked = await withTimeout(target.api._domAction('clickBackstageClose'), 1500, 'domAction.clickBackstageClose');
          if (clicked) dismissed = true;
        } catch (_e) {}
      } else {
        const closeBtn = this._findBackstageCloseButton(doc);
        if (closeBtn) {
          try {
            closeBtn.click();
            dismissed = true;
          } catch (e) {}
        }
      }

      const stillOpen = dismissed ? (await this._isBackstageOpen(target)) : (forceTryApi || await this._isBackstageOpen(target));
      if (!stillOpen) return dismissed;

      // 2. Try explicit API command (`ui.backstage` or any enabled `*backstage*` command)
      if (target.api && typeof target.api.execute === 'function') {
        try {
          await withTimeout(target.api.execute('ui.backstage', { page: null, open: false }), 1500, 'ui.backstage');
          dismissed = true;
        } catch (e) {}
        try {
          const enabled = await this._getEnabledCommands(target, false);
          const bsCmd = enabled.find((it) => {
            const id = String((it && (it.id || it.name)) || '').toLowerCase();
            return id && id !== 'ui.backstage' && /backstage|start_?screen|close_?welcome/.test(id);
          });
          if (bsCmd) {
            const bsId = String(bsCmd.id || bsCmd.name);
            await withTimeout(target.api.execute(bsId, { open: false, page: null, visible: false }), 1500, bsId).catch(() => {});
            dismissed = true;
          }
        } catch (e) {}
      }

      // 3. Dispatch Escape on window + document + canvas when backstage is still open (eframe/SolidCraft listen on window)
      const openBeforeEsc = await this._isBackstageOpen(target);
      if (openBeforeEsc || (forceTryApi && !dismissed)) {
        if (target.isRemote && target.api && typeof target.api._domAction === 'function') {
          try {
            await withTimeout(target.api._domAction('dispatchEscape'), 1500, 'domAction.dispatchEscape');
            dismissed = true;
          } catch (_e) {}
        } else {
          try {
            if (cw && typeof cw.KeyboardEvent === 'function') {
              const mkEsc = (type) => new cw.KeyboardEvent(type, { key: 'Escape', code: 'Escape', keyCode: 27, which: 27, bubbles: true, cancelable: true });
              if (typeof cw.focus === 'function') cw.focus();
              if (canvas && typeof canvas.focus === 'function') canvas.focus();
              [cw, doc, canvas].filter(Boolean).forEach((el) => {
                el.dispatchEvent(mkEsc('keydown'));
                el.dispatchEvent(mkEsc('keyup'));
              });
              dismissed = true;
            }
          } catch (e) {}
        }
      }
      return dismissed;
    }

    async _autoFrame3dViewport(target) {
      if (!target || !target.api || typeof target.api.execute !== 'function') return;
      try {
        const enabled = await this._getEnabledCommands(target, false);
        const fitCandidates = [
          'view.fit',
          'view.fit_all',
          'view.fitall',
          'view.zoom_to_fit',
          'view.zoomtofit',
          'view.frame_all',
          'view.frameall',
          'camera.fit',
          'camera.fit_all',
          'camera.frame_all',
          'camera.zoom_to_fit',
          'camera.home'
        ];
        for (const cand of fitCandidates) {
          const hit = enabled.find((it) => String((it && (it.id || it.name)) || '').toLowerCase() === cand);
          if (hit) {
            const fitId = String(hit.id || hit.name);
            await withTimeout(target.api.execute(fitId, {}), 2000, `${target.prefix}.execute(${fitId})`).catch(() => {});
            return;
          }
        }
      } catch (e) {}
    }

    /**
     * Ensures a Craft app is not still stuck on its Start Screen / Backstage without an initialized
     * document before running content/CAD drawing commands (`sketch.*`, `feature.*`, `text.*`, etc.).
     */
    async _ensureCraftDocumentReady(target, firstCmd) {
      const cmd = String(firstCmd || '').trim();
      if (!target || !target.api || !cmd) return null;
      if (/^(file|design|document|workbook|presentation|view|ui|app|window|help)\./i.test(cmd)) {
        return null;
      }
      const backstageOpen = await this._isBackstageOpen(target);
      if (!backstageOpen) return null;

      let autoCreatedCmd = null;
      const hasLoadedFile = Boolean(target.inst && (target.inst.activeFile || target.inst.isDirty));
      if (!hasLoadedFile) {
        const enabled = await this._getEnabledCommands(target, false);
        const preferredOrder = [
          'file.new',
          'file.newmm',
          'design.new',
          'document.new',
          'workbook.new',
          'presentation.new'
        ];
        let matchItem = null;
        for (const pref of preferredOrder) {
          matchItem = enabled.find((it) => String((it && (it.id || it.name)) || '').toLowerCase() === pref);
          if (matchItem) break;
        }
        if (matchItem) {
          const newCmdId = String(matchItem.id || matchItem.name);
          const idLow = String(target.appId || '').toLowerCase();
          const defaultParams = ['wordcraft', 'gridcraft', 'deckcraft'].includes(idLow)
            ? { template: 'blank' }
            : {};
          try {
            const rawNew = await withTimeout(
              target.api.execute(newCmdId, defaultParams),
              RPC_TIMEOUT_MS,
              `${target.prefix}.execute(${newCmdId})`
            );
            const unNew = unwrapCraftResult(rawNew);
            if (unNew.success) {
              autoCreatedCmd = newCmdId;
            }
          } catch (e) {}
        }
      }

      await this._revealAndRepaintCraftApp(target, true);
      return autoCreatedCmd;
    }

    /**
     * Dismisses Start Screen / Backstage overlay if still open after document creation or editing,
     * ensures the newest document is active, frames 3D geometry when relevant, and wakes canvas rendering.
     */
    async _revealAndRepaintCraftApp(target, ranDocOpen = false, ranSolidOp = false) {
      if (!target) return;
      let cw = null;
      let doc = null;
      let canvas = null;
      if (!target.isRemote) {
        try {
          cw = target.iframe && target.iframe.contentWindow;
          doc = target.iframe && target.iframe.contentDocument;
          canvas = doc && doc.querySelector('canvas');
        } catch (_e) {}
      }

      if (target.api) {
        if (ranDocOpen) {
          // 1. Ensure the newest open document is active in the root window
          try {
            const swRaw = await withTimeout(target.api.execute('view.switchWindows', {}), 2500, `${target.prefix}.switchWindows`);
            const sw = unwrapCraftResult(swRaw);
            const docs = sw.success && sw.result && Array.isArray(sw.result.documents) ? sw.result.documents : [];
            if (docs.length > 0) {
              const targetDoc = docs.find((d) => d && d.active) || docs[docs.length - 1];
              if (targetDoc && targetDoc.id !== undefined) {
                await withTimeout(target.api.execute('view.switchWindows', { id: targetDoc.id }), 2000, `${target.prefix}.switchWindows.id`).catch(() => {});
              }
            }
          } catch (e) {}
        }

        // 2. Always dismiss Backstage / Start Screen if still covering the document/viewport
        // Never force-dispatch Escape after sketch commands unless backstage is actually detected open!
        await this._dismissBackstage(target, false);

        // 3. Auto-frame 3D solid viewport after creating 3D geometry so the model is immediately visible
        if (ranSolidOp) {
          await this._autoFrame3dViewport(target);
        }
      }

      // 3. Wake eframe/egui reactive rendering so the updated canvas repaints immediately
      if (target.isRemote && target.api && typeof target.api._domAction === 'function') {
        try {
          await withTimeout(target.api._domAction('repaintCanvas'), 1500, 'domAction.repaintCanvas');
        } catch (_e) {}
      } else {
        try {
          if (cw && canvas) {
            if (typeof cw.PointerEvent === 'function') {
              canvas.dispatchEvent(new cw.PointerEvent('pointermove', { clientX: 20, clientY: 20, bubbles: true }));
            } else if (typeof cw.MouseEvent === 'function') {
              canvas.dispatchEvent(new cw.MouseEvent('mousemove', { clientX: 20, clientY: 20, bubbles: true }));
            }
            if (typeof cw.Event === 'function') {
              cw.dispatchEvent(new cw.Event('resize'));
            }
          }
        } catch (e) {}
      }
    }

    /**
     * Captures a PNG screenshot from a Craft app (`api.screenshot()` with same-origin `<canvas>` fallback).
     */
    async _captureCraftScreenshot(target, params = {}) {
      let parsed = null;
      if (typeof target.api.screenshot === 'function') {
        try {
          const raw = await withTimeout(target.api.screenshot(params || {}), RPC_TIMEOUT_MS, `${target.prefix}.screenshot`);
          const unwrapped = unwrapCraftResult(raw);
          if (unwrapped.success) {
            parsed = extractBase64Png(unwrapped.result);
          }
        } catch (e) {}
      }

      // Fallback: read the iframe's primary <canvas> directly (same-origin)
      if (!parsed) {
        try {
          const doc = target.iframe && target.iframe.contentDocument;
          const canvas = doc && doc.querySelector('canvas');
          if (canvas && typeof canvas.toDataURL === 'function' && canvas.width > 0 && canvas.height > 0) {
            const dataUrl = canvas.toDataURL('image/png');
            parsed = extractBase64Png(dataUrl);
          }
        } catch (e) {}
      }

      if (!parsed || !parsed.data) {
        return { success: false, error: `Unable to capture screenshot for '${target.appId}'.` };
      }

      if (parsed.data.length > MAX_SCREENSHOT_BASE64) {
        return {
          success: false,
          error: `Screenshot for '${target.appId}' exceeded maximum payload size (${Math.round(parsed.data.length / 1024)} KB base64).`
        };
      }

      return {
        success: true,
        app_id: target.appId,
        mime: parsed.mime || 'image/png',
        bytes_approx: Math.round((parsed.data.length * 3) / 4),
        _vision_image: {
          mime: parsed.mime || 'image/png',
          data: parsed.data
        }
      };
    }

    /**
     * Builds dynamic tool definitions for all live Craft apps + postMessage-registered third-party apps.
     */
    getDynamicTools(autonomyLevel = 'assisted', disabledSet = new Set()) {
      const disabled = disabledSet instanceof Set ? disabledSet : new Set(Array.isArray(disabledSet) ? disabledSet : []);
      const tools = [];
      const liveCraft = this.listLiveCraftApps(disabled);

      if (liveCraft.length > 0) {
        const openIds = liveCraft.map((c) => c.appId);
        const idsDesc = `Target open Craft app_id (${openIds.join(', ')}). Optional if window_id is provided or only one is open/active.`;
        const winIdDesc = `Optional exact window_id (from os_list_windows) to target a specific Craft window (e.g. ${liveCraft.map(c => c.windowId).filter(Boolean).join(', ') || 'webapp-wordcraft'}).`;

        tools.push({
          name: 'craft_commands',
          description: `Lists the internal engine commands supported by an open ArtCraft WASM app (${openIds.join(', ')}). Without filter/ids, returns a compact catalog of command IDs grouped by namespace (low token usage). Pass filter (e.g. "insert", "text", "font", "color", "paragraph", "style") or ids to retrieve exact parameter schemas before calling craft_execute / craft_execute_batch.`,
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              app_id: { type: 'string', description: idsDesc },
              window_id: { type: 'string', description: winIdDesc },
              filter: { type: 'string', description: 'Optional case-insensitive filter; supports comma-separated keywords (e.g. "text,font,color,para,file") to fetch multiple categories in one call.' },
              ids: {
                type: 'array',
                description: 'Optional list of exact command IDs (e.g. ["text.insert", "font.color"]) to inspect their exact parameter schemas.',
                items: { type: 'string' }
              }
            }
          },
          handler: async (args, ctx) => {
            const resolved = this._resolveCraftTarget(args.app_id, ctx.disabledApps, args.window_id);
            if (resolved.error) return { success: false, error: resolved.error };
            const t = resolved.target;
            const raw = await withTimeout(t.api.commands(), RPC_TIMEOUT_MS, `${t.prefix}.commands`);
            const unwrapped = unwrapCraftResult(raw);
            if (!unwrapped.success) return unwrapped;

            let list = unwrapped.result;
            if (list && typeof list === 'object' && !Array.isArray(list) && Array.isArray(list.commands)) {
              list = list.commands;
            }

            if (!Array.isArray(list)) {
              const bounded = truncateValue(list, 12000);
              return { success: true, app_id: t.appId, window_id: t.windowId, prefix: t.prefix, truncated: bounded.truncated, commands: bounded.data };
            }

            // Exclude currently disabled commands to reduce noise & tokens
            const enabledList = list.filter((item) => !item || item.enabled !== false);
            this._commandsCache.set(`${t.appId}:${t.windowId || ''}`, { ts: Date.now(), list: enabledList });
            const wantedIds = Array.isArray(args.ids)
              ? new Set(args.ids.map((s) => String(s || '').trim().toLowerCase()).filter(Boolean))
              : null;
            const filter = String(args.filter || '').trim().toLowerCase();

            // Compact overview mode when no filter/ids given (saves ~85% tokens on large Craft apps!)
            if (!filter && (!wantedIds || wantedIds.size === 0)) {
              const grouped = {};
              const quickSchemas = {};
              const CORE_QUICK_RE = /^(file\.(new|open|save)|sheet\.(add|new|select|read|rename)|range\.(setvalues|getvalues|select|clear)|cell\.set|text\.(insert|newline|enter)|para\.(new|align|style|heading)|table\.(insert|add|set)|slide\.(add|new|select))$/i;
              for (const item of enabledList) {
                const id = String((item && (item.id || item.name)) || '');
                if (!id) continue;
                const ns = id.includes('.') ? id.split('.')[0] : 'other';
                if (!grouped[ns]) grouped[ns] = [];
                const lbl = item.label ? `${id} (${item.label})` : id;
                grouped[ns].push(lbl);
                if (CORE_QUICK_RE.test(id)) {
                  quickSchemas[id] = this._formatCompactCommand(item).params ?? {};
                }
              }
              const bounded = truncateValue(grouped, 10000);
              return {
                success: true,
                app_id: t.appId,
                window_id: t.windowId,
                prefix: t.prefix,
                mode: 'compact_catalog',
                total_enabled: enabledList.length,
                truncated: bounded.truncated,
                hint: 'Core schemas are included in quick_schemas. For other commands, pass comma-separated filter (e.g. "file,text,para,table,format") or ids:[...] in ONE call.',
                quick_schemas: quickSchemas,
                namespaces: bounded.data
              };
            }

            let matched = enabledList;
            if (wantedIds && wantedIds.size > 0) {
              matched = enabledList.filter((item) => {
                const id = String((item && (item.id || item.name)) || '').toLowerCase();
                return wantedIds.has(id);
              });
            } else if (filter) {
              const terms = filter.split(/[,|]+/).map((s) => s.trim()).filter(Boolean);
              // Prioritize matches on id/label/location before matching verbose params prose
              const byMeta = enabledList.filter((item) => {
                const hay = `${item.id || item.name || ''} ${item.label || ''} ${item.description || ''} ${item.location || ''}`.toLowerCase();
                return terms.some((term) => hay.includes(term));
              });
              matched = byMeta.length > 0 ? byMeta : enabledList.filter((item) => {
                try {
                  const rawStr = JSON.stringify(item).toLowerCase();
                  return terms.some((term) => rawStr.includes(term));
                } catch (e) { return false; }
              });
            }

            const compactMatched = matched.slice(0, 60).map((item) => this._formatCompactCommand(item));

            const bounded = truncateValue(compactMatched, 14000);
            return {
              success: true,
              app_id: t.appId,
              window_id: t.windowId,
              prefix: t.prefix,
              total_matched: matched.length,
              returned: Array.isArray(bounded.data) ? bounded.data.length : 0,
              truncated: bounded.truncated || matched.length > 60,
              commands: bounded.data
            };
          }
        });

        tools.push({
          name: 'craft_doc_inspect',
          description: `Inspects the current document structure, paragraphs, cells, slides, or selection inside an open Craft app (${openIds.join(', ')}).`,
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              app_id: { type: 'string', description: idsDesc },
              window_id: { type: 'string', description: winIdDesc },
              params: { type: 'object', description: 'Optional inspection options (e.g. {"text": true} for WordCraft).' }
            }
          },
          handler: async (args, ctx) => {
            const resolved = this._resolveCraftTarget(args.app_id, ctx.disabledApps, args.window_id);
            if (resolved.error) return { success: false, error: resolved.error };
            const t = resolved.target;
            if (typeof t.api.docInspect !== 'function') {
              return { success: false, error: `'${t.appId}' does not expose docInspect().` };
            }
            const raw = await withTimeout(
              t.api.docInspect(plainObject(args.params)),
              RPC_TIMEOUT_MS,
              `${t.prefix}.docInspect`
            );
            const unwrapped = unwrapCraftResult(raw);
            if (!unwrapped.success) return unwrapped;
            const bounded = truncateValue(unwrapped.result, 14000);
            return { success: true, app_id: t.appId, window_id: t.windowId, truncated: bounded.truncated, document: bounded.data };
          }
        });

        tools.push({
          name: 'craft_ui_inspect',
          description: `Inspects the live UI state (active panels, tools, zoom, viewport) of an open Craft app (${openIds.join(', ')}).`,
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              app_id: { type: 'string', description: idsDesc },
              window_id: { type: 'string', description: winIdDesc },
              params: { type: 'object', description: 'Optional UI inspection parameters.' }
            }
          },
          handler: async (args, ctx) => {
            const resolved = this._resolveCraftTarget(args.app_id, ctx.disabledApps, args.window_id);
            if (resolved.error) return { success: false, error: resolved.error };
            const t = resolved.target;
            if (typeof t.api.uiInspect !== 'function') {
              return { success: false, error: `'${t.appId}' does not expose uiInspect().` };
            }
            const raw = await withTimeout(
              t.api.uiInspect(plainObject(args.params)),
              RPC_TIMEOUT_MS,
              `${t.prefix}.uiInspect`
            );
            const unwrapped = unwrapCraftResult(raw);
            if (!unwrapped.success) return unwrapped;
            const bounded = truncateValue(unwrapped.result, 12000);
            return { success: true, app_id: t.appId, window_id: t.windowId, truncated: bounded.truncated, ui: bounded.data };
          }
        });

        tools.push({
          name: 'craft_screenshot',
          description: `Captures a live PNG screenshot of an open Craft app viewport (${openIds.join(', ')}) so you can visually inspect the document layout and styling.`,
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              app_id: { type: 'string', description: idsDesc },
              window_id: { type: 'string', description: winIdDesc }
            }
          },
          handler: async (args, ctx) => {
            const resolved = this._resolveCraftTarget(args.app_id, ctx.disabledApps, args.window_id);
            if (resolved.error) return { success: false, error: resolved.error };
            return this._captureCraftScreenshot(resolved.target);
          }
        });

        tools.push({
          name: 'craft_execute',
          description: `Executes a single engine command inside an open Craft app (${openIds.join(', ')}). Discover valid command names & parameters first via craft_commands.`,
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              app_id: { type: 'string', description: idsDesc },
              window_id: { type: 'string', description: winIdDesc },
              command: { type: 'string', description: 'Exact Craft command name returned by craft_commands.' },
              params: { type: 'object', description: 'Command parameters object (optional).' }
            },
            required: ['command']
          },
          handler: async (args, ctx) => {
            const resolved = this._resolveCraftTarget(args.app_id, ctx.disabledApps, args.window_id);
            if (resolved.error) return { success: false, error: resolved.error };
            const cmd = String(args.command || '').trim();
            if (!cmd) return { success: false, error: 'Command name is required.' };
            const t = resolved.target;
            const autoCreated = await this._ensureCraftDocumentReady(t, cmd);
            let raw;
            try {
              raw = await withTimeout(
                t.api.execute(cmd, normalizeCraftCommandParams(t.appId, cmd, args.params)),
                RPC_TIMEOUT_MS,
                `${t.prefix}.execute(${cmd})`
              );
            } catch (err) {
              const suggested = await this._suggestCommands(t, cmd);
              const errOut = { success: false, error: err && err.message ? err.message : String(err) };
              if (suggested.length > 0) errOut.suggested_commands = suggested;
              if (autoCreated) errOut.auto_created_document = autoCreated;
              return errOut;
            }
            const unwrapped = unwrapCraftResult(raw);
            if (!unwrapped.success) {
              const suggested = await this._suggestCommands(t, cmd);
              const errOut = suggested.length > 0 ? Object.assign({}, unwrapped, { suggested_commands: suggested }) : unwrapped;
              if (autoCreated) errOut.auto_created_document = autoCreated;
              return errOut;
            }
            const ranDocOpen = /^(file|design|document|workbook|presentation)\.(new|open|newFromTemplate|newMm|newInches)$/i.test(cmd);
            const ranSolidOp = /^(solid|surface)\.(extrude|box|cylinder|sphere|torus|cone|revolve|sweep|loft|fillet|chamfer|hole)/i.test(cmd);
            if (ranDocOpen) {
              await this._dismissBackstage(t, true);
            }
            await this._revealAndRepaintCraftApp(t, ranDocOpen, ranSolidOp);
            const bounded = truncateValue(unwrapped.result, 12000);
            const out = { success: true, app_id: t.appId, window_id: t.windowId, command: cmd, result: bounded.data };
            if (autoCreated) out.auto_created_document = autoCreated;
            return out;
          }
        });

        tools.push({
          name: 'craft_execute_batch',
          description: `Executes an ordered sequence of up to ${MAX_BATCH_STEPS} engine commands inside an open Craft app (${openIds.join(', ')}) in one turn (ideal for writing and formatting multi-paragraph documents, tables, or slides efficiently).`,
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              app_id: { type: 'string', description: idsDesc },
              window_id: { type: 'string', description: winIdDesc },
              steps: {
                type: 'array',
                description: 'Ordered array of { command, params } steps to run sequentially.',
                items: {
                  type: 'object',
                  properties: {
                    command: { type: 'string', description: 'Craft command name' },
                    params: { type: 'object', description: 'Command parameters object' }
                  },
                  required: ['command']
                }
              },
              continue_on_error: { type: 'boolean', description: 'If true, continues remaining steps after a failed command (default false).' }
            },
            required: ['steps']
          },
          handler: async (args, ctx) => {
            const resolved = this._resolveCraftTarget(args.app_id, ctx.disabledApps, args.window_id);
            if (resolved.error) return { success: false, error: resolved.error };
            const rawSteps = Array.isArray(args.steps) ? args.steps : [];
            const steps = rawSteps.slice(0, MAX_BATCH_STEPS);
            if (steps.length === 0) return { success: false, error: 'steps array must contain at least 1 command.' };
            const t = resolved.target;
            const continueOnErr = Boolean(args.continue_on_error);
            const results = [];
            let allOk = true;
            let ranDocOpen = false;
            let ranSolidOp = false;
            const firstCmd = String((steps[0] && steps[0].command) || '').trim();
            const autoCreated = await this._ensureCraftDocumentReady(t, firstCmd);

            for (let i = 0; i < steps.length; i++) {
              const s = steps[i] || {};
              const cmd = String(s.command || '').trim();
              if (!cmd) {
                results.push({ step: i, command: '', success: false, error: 'Empty command name.' });
                allOk = false;
                if (!continueOnErr) break;
                continue;
              }
              // Gracefully handle LLMs placing `craft_save_to_vfs` as a step inside `craft_execute_batch`
              if (cmd.toLowerCase() === 'craft_save_to_vfs') {
                const savePath = s.params && (s.params.path || s.params.target || s.params.file);
                const savedRes = await this._executeCraftSaveToVfs(t, savePath);
                if (!savedRes.success) {
                  results.push({ step: i, command: cmd, success: false, error: savedRes.error || 'VFS save failed.' });
                  allOk = false;
                  if (!continueOnErr) break;
                } else {
                  results.push({ step: i, command: cmd, success: true, result: savedRes });
                }
                continue;
              }
              const isDocOpenStep = /^(file|design|document|workbook|presentation)\.(new|open|newFromTemplate|newMm|newInches)$/i.test(cmd);
              if (isDocOpenStep) ranDocOpen = true;
              if (/^(solid|surface)\.(extrude|box|cylinder|sphere|torus|cone|revolve|sweep|loft|fillet|chamfer|hole)/i.test(cmd)) ranSolidOp = true;
              try {
                const raw = await withTimeout(
                  t.api.execute(cmd, normalizeCraftCommandParams(t.appId, cmd, s.params)),
                  RPC_TIMEOUT_MS,
                  `${t.prefix}.execute(${cmd})`
                );
                const unwrapped = unwrapCraftResult(raw);
                if (!unwrapped.success) {
                  const suggested = await this._suggestCommands(t, cmd);
                  const stepErr = { step: i, command: cmd, success: false, error: unwrapped.error };
                  if (suggested.length > 0) stepErr.suggested_commands = suggested;
                  results.push(stepErr);
                  allOk = false;
                  if (!continueOnErr) break;
                } else {
                  results.push({ step: i, command: cmd, success: true, result: truncateValue(unwrapped.result, 1500).data });
                  // Dismiss Start/Backstage immediately after file.new before running subsequent drawing/sketch steps
                  if (isDocOpenStep) {
                    await this._dismissBackstage(t, true);
                  }
                }
              } catch (err) {
                const suggested = await this._suggestCommands(t, cmd);
                const stepErr = { step: i, command: cmd, success: false, error: err && err.message ? err.message : String(err) };
                if (suggested.length > 0) stepErr.suggested_commands = suggested;
                results.push(stepErr);
                allOk = false;
                if (!continueOnErr) break;
              }
            }

            await this._revealAndRepaintCraftApp(t, ranDocOpen, ranSolidOp);

            const firstFailed = results.find((r) => r && r.success === false);
            const batchOut = {
              success: allOk,
              app_id: t.appId,
              window_id: t.windowId,
              executed: results.length,
              total_requested: rawSteps.length,
              truncated: rawSteps.length > MAX_BATCH_STEPS,
              results
            };
            if (!allOk && firstFailed) {
              batchOut.error = `${firstFailed.command || 'step'}: ${firstFailed.error || 'Command failed'}`;
            }
            if (autoCreated) batchOut.auto_created_document = autoCreated;
            return batchOut;
          }
        });

        tools.push({
          name: 'craft_save_to_vfs',
          description: `Saves the active document of an open Craft app (${openIds.join(', ')}) directly to a target VFS path (e.g. "users/admin/Documents/Report.docx", "~/Documents/Specs.xlsx", "~/Documents/Part.sc") without prompting a file-picker dialog.`,
          risk: 'mutate_fs',
          parameters: {
            type: 'object',
            properties: {
              app_id: { type: 'string', description: idsDesc },
              window_id: { type: 'string', description: winIdDesc },
              path: { type: 'string', description: 'Destination VFS path including filename (e.g. "users/admin/Documents/Support_L.docx" or "~/Documents/Cotes.xlsx").' }
            },
            required: ['path']
          },
          handler: async (args, ctx) => {
            const resolved = this._resolveCraftTarget(args.app_id, ctx.disabledApps, args.window_id);
            if (resolved.error) return { success: false, error: resolved.error };
            return this._executeCraftSaveToVfs(resolved.target, args.path);
          }
        });

        tools.push({
          name: 'craft_request',
          description: `Sends a direct RPC method call via craft-web-api request(method, params) on an open Craft app (${openIds.join(', ')}) for specialized read/write endpoints not covered by craft_execute.`,
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              app_id: { type: 'string', description: idsDesc },
              window_id: { type: 'string', description: winIdDesc },
              method: { type: 'string', description: 'RPC method name (e.g. "document.text", "document.paragraph", "document.selection").' },
              params: { type: 'object', description: 'Optional method parameters object.' }
            },
            required: ['method']
          },
          handler: async (args, ctx) => {
            const resolved = this._resolveCraftTarget(args.app_id, ctx.disabledApps, args.window_id);
            if (resolved.error) return { success: false, error: resolved.error };
            const t = resolved.target;
            if (typeof t.api.request !== 'function') {
              return { success: false, error: `'${t.appId}' does not expose request().` };
            }
            const method = String(args.method || '').trim();
            if (!method) return { success: false, error: 'RPC method is required.' };
            const raw = await withTimeout(
              t.api.request(method, plainObject(args.params)),
              RPC_TIMEOUT_MS,
              `${t.prefix}.request(${method})`
            );
            const unwrapped = unwrapCraftResult(raw);
            if (!unwrapped.success) return unwrapped;
            const bounded = truncateValue(unwrapped.result, MAX_RESULT_CHARS);
            return { success: true, app_id: t.appId, window_id: t.windowId, method, truncated: bounded.truncated, result: bounded.data };
          }
        });
      }

      // Open cooperative `webos:agent-*` tools registered by third-party iframes
      for (const [appId, defs] of this.pmToolsByApp.entries()) {
        if (disabled.has(appId)) continue;
        const host = (window.sys && window.sys.webAppHost) || window.WebAppHost;
        const inst = host && typeof host.get === 'function' ? host.get(appId) : null;
        const iframe = inst && typeof inst.getIframeElement === 'function' ? inst.getIframeElement() : null;
        if (!iframe || !iframe.contentWindow) continue;

        for (const d of defs) {
          const safeToolName = `extapp_${sanitizeToolIdPart(appId)}_${sanitizeToolIdPart(d.name)}`;
          tools.push({
            name: safeToolName,
            description: `[${appId}] ${d.description || d.name}`,
            parameters: d.parameters || { type: 'object', properties: {} },
            risk: ['read', 'mutate_app', 'mutate_fs', 'destructive'].includes(d.risk) ? d.risk : 'mutate_app',
            appId,
            handler: (args) => this._invokePostMessageTool(appId, iframe, d.name, args)
          });
        }
      }

      return tools;
    }

    _isAllowedOrigin(origin, inst) {
      if (!origin) return false;
      if (origin === 'null') {
        return Boolean(inst && typeof inst.isOpaqueSandboxed === 'function' && inst.isOpaqueSandboxed());
      }
      const selfOrigin = (window.location && window.location.origin && window.location.origin !== 'null')
        ? window.location.origin
        : '';
      if (selfOrigin && origin === selfOrigin) return true;
      const rawExt = window.ATELIER_HARDENING_POLICY && window.ATELIER_HARDENING_POLICY.external_apps_origin;
      if (!rawExt || typeof rawExt !== 'string') return false;
      let extOrigin = '';
      try {
        const u = new URL(rawExt.trim());
        if (u.protocol === 'http:' || u.protocol === 'https:') extOrigin = u.origin;
      } catch (e) {
        extOrigin = rawExt.trim().replace(/\/+$/, '');
      }
      if (!extOrigin) return false;
      const isExternalInst = (inst && typeof inst.isExternalApp === 'function')
        ? inst.isExternalApp()
        : Boolean(inst && ((inst.htmlEntry && String(inst.htmlEntry).includes('apps/external/')) || (inst.manifest && inst.manifest.source === 'external')));
      return Boolean(isExternalInst && origin === extOrigin);
    }

    /**
     * Resolves which mounted WebAppHost instance owns a given `postMessage` event.source
     * (strictly pinned to main origin OR configured dedicated `external_apps_origin` for external apps, AUD-J-09).
     */
    _resolveSourceApp(event) {
      if (!event || !event.source) return null;
      for (const inst of this._getHostInstances()) {
        const iframe = typeof inst.getIframeElement === 'function' ? inst.getIframeElement() : null;
        if (iframe && iframe.contentWindow && iframe.contentWindow === event.source) {
          if (!this._isAllowedOrigin(event.origin, inst)) {
            return null;
          }
          return { appId: inst.id, inst, iframe, origin: event.origin };
        }
      }
      return null;
    }

    _handlePostMessage(event) {
      if (!event || !event.data || typeof event.data !== 'object') return;
      const msg = event.data;
      const type = String(msg.type || '');
      const isCraftMsg = (type === 'webos:craft-ready' || type === 'webos:craft-rpc-result');
      if (!type.startsWith('webos:agent-') && !isCraftMsg) return;

      const src = this._resolveSourceApp(event);
      if (!src) return;

      if (type === 'webos:craft-ready') {
        if (msg.found && msg.prefix) {
          this.remoteCraftByApp.set(src.appId, {
            prefix: String(msg.prefix).slice(0, 64),
            methods: plainObject(msg.methods),
            iframe: src.iframe,
            inst: src.inst
          });
        }
        return;
      }

      if (type === 'webos:craft-rpc-result') {
        const callId = String(msg.callId || '');
        const pending = this.pendingCalls.get(callId);
        if (!pending || !pending.isCraftRpc || pending.appId !== src.appId) return;
        clearTimeout(pending.timer);
        this.pendingCalls.delete(callId);
        if (msg.ok === false) {
          pending.reject(new Error(String(msg.error || 'Craft RPC failed.')));
        } else {
          pending.resolve(msg.result);
        }
        return;
      }

      if (type === 'webos:agent-register-tools') {
        const rawTools = Array.isArray(msg.tools) ? msg.tools.slice(0, 40) : [];
        const clean = [];
        for (const t of rawTools) {
          if (!t || typeof t !== 'object' || !t.name) continue;
          clean.push({
            name: String(t.name).slice(0, 64),
            description: String(t.description || '').slice(0, 500),
            parameters: (t.parameters && typeof t.parameters === 'object') ? t.parameters : { type: 'object', properties: {} },
            risk: ['read', 'mutate_app', 'mutate_fs', 'destructive'].includes(t.risk) ? t.risk : 'mutate_app'
          });
        }
        this.pmToolsByApp.set(src.appId, clean);
        return;
      }

      if (type === 'webos:agent-context') {
        if (msg.context && typeof msg.context === 'object') {
          this.pmContextByApp.set(src.appId, truncateValue(msg.context, 8000).data);
        } else {
          this.pmContextByApp.delete(src.appId);
        }
        return;
      }

      if (type === 'webos:agent-result') {
        const callId = String(msg.callId || '');
        const pending = this.pendingCalls.get(callId);
        if (!pending || pending.appId !== src.appId) return;
        clearTimeout(pending.timer);
        this.pendingCalls.delete(callId);

        if (msg.success === false) {
          pending.resolve({ success: false, error: String(msg.error || 'External app tool failed.') });
          return;
        }
        const out = {
          success: true,
          app_id: src.appId,
          result: truncateValue(msg.result, MAX_RESULT_CHARS).data
        };
        if (msg.image) {
          const img = extractBase64Png(msg.image);
          if (img && img.data.length <= MAX_SCREENSHOT_BASE64) {
            out._vision_image = img;
          }
        }
        pending.resolve(out);
      }
    }

    async _executeCraftSaveToVfs(t, rawPath) {
      if (!t || !t.inst || typeof t.inst.armProgrammaticSave !== 'function') {
        return { success: false, error: `Host bridge for '${(t && t.appId) || 'craft'}' does not support programmatic VFS save.` };
      }
      let targetPath = String(rawPath || '').trim().replace(/\\/g, '/').replace(/^\/+/, '');
      if (!targetPath) return { success: false, error: 'Destination VFS path is required.' };

      const homeDir = (window.ATELIER_CURRENT_USER && window.ATELIER_CURRENT_USER.home_dir)
        || window.ATELIER_USER_HOME
        || (window.IS_ADMIN ? 'users/admin' : '');
      const cleanHome = String(homeDir || '').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
      if (cleanHome) {
        if (targetPath === '~' || targetPath.startsWith('~/')) {
          targetPath = cleanHome + targetPath.slice(1);
        } else if (targetPath === 'home' || targetPath.startsWith('home/')) {
          targetPath = cleanHome + targetPath.slice(4);
        } else if (/^users\/(<me>|<username>|me|current_user)(\/.*)?$/i.test(targetPath)) {
          const rest = targetPath.replace(/^users\/(?:<me>|<username>|me|current_user)\/?/i, '');
          targetPath = rest ? `${cleanHome}/${rest}` : cleanHome;
        }
      }

      // Auto-create missing parent subfolders strictly inside the authenticated user's own home directory
      const lastSlash = targetPath.lastIndexOf('/');
      const parentDir = lastSlash > 0 ? targetPath.slice(0, lastSlash) : '';
      if (cleanHome && parentDir && parentDir.startsWith(cleanHome + '/') && window.sys && window.sys.api && window.sys.api.fs && typeof window.sys.api.fs.createFolder === 'function') {
        const relSub = parentDir.slice(cleanHome.length + 1);
        const parts = relSub.split('/').filter(Boolean);
        let cur = cleanHome;
        for (const seg of parts) {
          if (seg === '.' || seg === '..') break;
          try {
            await window.sys.api.fs.createFolder(cur, seg);
          } catch (_e) { /* already exists or denied — upload will report cleanly */ }
          cur = `${cur}/${seg}`;
        }
      }

      const enabled = await this._getEnabledCommands(t, false);
      const saveCandidates = ['file.save', 'file.saveas', 'file.save_as', 'file.export'];
      let saveCmd = 'file.save';
      for (const cand of saveCandidates) {
        const hit = enabled.find((it) => String((it && (it.id || it.name)) || '').toLowerCase() === cand);
        if (hit) {
          saveCmd = String(hit.id || hit.name);
          break;
        }
      }

      const savePromise = t.inst.armProgrammaticSave(targetPath, 15000);
      try {
        const execRaw = await withTimeout(t.api.execute(saveCmd, {}), RPC_TIMEOUT_MS, `${t.prefix}.execute(${saveCmd})`);
        const execUnwrapped = unwrapCraftResult(execRaw);
        if (!execUnwrapped.success) {
          if (t.inst._programmaticSave) {
            clearTimeout(t.inst._programmaticSave.timer);
            t.inst._programmaticSave = null;
          }
          return { success: false, app_id: t.appId, command: saveCmd, error: execUnwrapped.error };
        }
      } catch (err) {
        if (t.inst._programmaticSave) {
          clearTimeout(t.inst._programmaticSave.timer);
          t.inst._programmaticSave = null;
        }
        return { success: false, app_id: t.appId, command: saveCmd, error: err && err.message ? err.message : String(err) };
      }

      const saved = await savePromise;
      return Object.assign({ app_id: t.appId, window_id: t.windowId, command: saveCmd }, saved);
    }

    _invokePostMessageTool(appId, iframe, toolName, args) {
      return new Promise((resolve, reject) => {
        if (!iframe || !iframe.contentWindow) {
          resolve({ success: false, error: `Iframe for '${appId}' is not available.` });
          return;
        }
        const callId = `wac_${Date.now()}_${++this._callSeq}`;
        const timer = setTimeout(() => {
          this.pendingCalls.delete(callId);
          resolve({ success: false, error: `External app '${appId}' tool '${toolName}' timed out.` });
        }, RPC_TIMEOUT_MS);

        this.pendingCalls.set(callId, { resolve, reject, timer, appId });
        const hostInst = this._getHostInstances().find((x) => x && x.id === appId) || null;
        const targetOrigin = (hostInst && typeof hostInst.getTargetOrigin === 'function')
          ? hostInst.getTargetOrigin()
          : ((window.location && window.location.origin) ? window.location.origin : '*');
        try {
          iframe.contentWindow.postMessage({
            type: 'webos:agent-call',
            callId,
            name: toolName,
            args: args && typeof args === 'object' ? args : {}
          }, targetOrigin);
        } catch (err) {
          clearTimeout(timer);
          this.pendingCalls.delete(callId);
          resolve({ success: false, error: err && err.message ? err.message : 'postMessage dispatch failed.' });
        }
      });
    }
  }

  const bridge = new WebAppAgentBridge();
  window.sys = window.sys || {};
  window.sys.webAppAgentBridge = bridge;
  window.WebAppAgentBridge = WebAppAgentBridge;
  bridge.init();
})(window);
