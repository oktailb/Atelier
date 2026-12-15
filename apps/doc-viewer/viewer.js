/**
 * Atelier by GallusTech - Document Viewer Application
 * Autonomous viewer supporting embedded PDF preview, interactive Text/Markdown/Code reader,
 * and integrated WYSIWYG / Markdown Editor (Toast UI Editor) in WebOS Windows.
 */
(function (window) {
  'use strict';

  let toastUiLoadingPromise = null;
  let markdownEnginesPromise = null;
  let latexEnginePromise = null;

  /**
   * Lazy-loads locally vendored Toast UI Editor 3.2.2 assets on-demand (SRI verified)
   */
  function loadToastUiEditor() {
    if (window.toastui && window.toastui.Editor) {
      return Promise.resolve(window.toastui.Editor);
    }
    if (toastUiLoadingPromise) return toastUiLoadingPromise;

    toastUiLoadingPromise = new Promise((resolve, reject) => {
      if (!document.getElementById('toastui-editor-css')) {
        const link = document.createElement('link');
        link.id = 'toastui-editor-css';
        link.rel = 'stylesheet';
        link.href = 'assets/vendor/doc-viewer/toastui-editor.min.css';
        link.integrity = 'sha384-Uw+ry/KtbmFNRGJd+U+hpfJou1QMHCAQc8k8OdZkclgUySjn8aJJcVTkkCeSwP6H';
        document.head.appendChild(link);
      }
      if (!document.getElementById('toastui-editor-dark-css')) {
        const linkDark = document.createElement('link');
        linkDark.id = 'toastui-editor-dark-css';
        linkDark.rel = 'stylesheet';
        linkDark.href = 'assets/vendor/doc-viewer/toastui-editor-dark.min.css';
        linkDark.integrity = 'sha384-sVw6WIm9J/uQN297I6pVzNTIZf44KjU+hr4aeWw7/a6jmwjHKJHyaqawLS4LUIq0';
        document.head.appendChild(linkDark);
      }

      if (!document.getElementById('toastui-editor-js')) {
        const script = document.createElement('script');
        script.id = 'toastui-editor-js';
        script.src = 'assets/vendor/doc-viewer/toastui-editor-all.min.js';
        script.integrity = 'sha384-FF8a/n4tsDcp0oRDFHNNygVDoaTZfIGmaSzvbL8wMqj/8R5sD+JKKKqfQmwJQAQY';
        script.onload = () => {
          if (window.toastui && window.toastui.Editor) {
            resolve(window.toastui.Editor);
          } else {
            reject(new Error('Toast UI Editor is not defined on window.toastui'));
          }
        };
        script.onerror = () => reject(new Error('Failed to load vendored Toast UI Editor'));
        document.head.appendChild(script);
      } else {
        const interval = setInterval(() => {
          if (window.toastui && window.toastui.Editor) {
            clearInterval(interval);
            resolve(window.toastui.Editor);
          }
        }, 50);
      }
    });

    return toastUiLoadingPromise;
  }

  /**
   * Lazy-loads Marked.js, Prism.js and KaTeX on-demand
   */
  function loadMarkdownEngines() {
    if (markdownEnginesPromise) return markdownEnginesPromise;
    markdownEnginesPromise = new Promise((resolve) => {
      const loadScript = (id, src, integrity = '') => new Promise((res) => {
        if (document.getElementById(id)) return res();
        const s = document.createElement('script');
        s.id = id;
        s.src = src;
        if (integrity) {
          s.integrity = integrity;
          s.crossOrigin = 'anonymous';
        }
        s.onload = () => res();
        s.onerror = () => res(); // graceful fallback
        document.head.appendChild(s);
      });

      const loadLink = (id, href, integrity = '') => {
        if (document.getElementById(id)) return;
        const l = document.createElement('link');
        l.id = id;
        l.rel = 'stylesheet';
        l.href = href;
        if (integrity) {
          l.integrity = integrity;
          l.crossOrigin = 'anonymous';
        }
        document.head.appendChild(l);
      };

      loadLink('katex-css', 'https://cdn.jsdelivr.net/npm/katex@0.16.8/dist/katex.min.css', 'sha384-GvrOXuhMATgEsSwCs4smul74iXGOixntILdUW9XmUC6+HX0sLNAK3q71HotJqlAn');
      loadLink('prism-theme-css', 'assets/vendor/doc-viewer/prism-tomorrow.min.css', 'sha384-wFjoQjtV1y5jVHbt0p35Ui8aV8GVpEZkyF99OXWqP/eNJDU93D3Ugxkoyh6Y2I4A');

      Promise.all([
        loadScript('marked-js', 'assets/vendor/doc-viewer/marked.min.js', 'sha384-odPBjvtXVM/5hOYIr3A1dB+flh0c3wAT3bSesIOqEGmyUA4JoKf/YTWy0XKOYAY7'),
        loadScript('katex-js', 'https://cdn.jsdelivr.net/npm/katex@0.16.8/dist/katex.min.js', 'sha384-cpW21h6RZv/phavutF+AuVYrr+dA8xD9zs6FwLpaCct6O9ctzYFfFr4dgmgccOTx'),
        loadScript('prism-js', 'assets/vendor/doc-viewer/prism.min.js', 'sha384-BGaNxfftg+9+TtC098wxawPFVEUpKYvaiCgbB0iqAMjK/4jDdmUY+oGxrPNvnXEf')
      ]).then(() => {
        resolve();
      });
    });
    return markdownEnginesPromise;
  }

  /**
   * Lazy-loads LaTeX.js on-demand (SRI verified)
   */
  function loadLatexEngine() {
    if (latexEnginePromise) return latexEnginePromise;
    latexEnginePromise = new Promise((resolve) => {
      if (window.latexjs) return resolve(window.latexjs);

      const s = document.createElement('script');
      s.id = 'latexjs-js';
      s.src = 'https://cdn.jsdelivr.net/npm/latex.js@0.12.4/dist/latex.min.js';
      s.integrity = 'sha384-klIttfhL0XQxZ5krbPOFhHLmSZrzx0X/cZM6NSAfcqwxwRJKEsRoCGOZUS4OxJba';
      s.crossOrigin = 'anonymous';
      s.onload = () => resolve(window.latexjs || null);
      s.onerror = () => resolve(null);
      document.head.appendChild(s);
    });
    return latexEnginePromise;
  }

  function escapeHtmlLocal(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  /**
   * Strict URL allowlist validator for Markdown links & images (blocks javascript:, vbscript:, data:text/html, etc.)
   */
  function sanitizeUrl(rawUrl, allowDataImage = false) {
    if (!rawUrl || typeof rawUrl !== 'string') return '';
    // Strip ASCII control chars and whitespace before scheme inspection (browsers ignore \t/\r/\n inside schemes)
    const stripped = rawUrl.replace(/[\u0000-\u001F\u007F]+/g, '').trim();
    if (!stripped) return '';
    const lower = stripped.toLowerCase();
    if (lower.startsWith('http://') || lower.startsWith('https://') || lower.startsWith('mailto:')) {
      return stripped;
    }
    if (allowDataImage && /^data:image\/(png|jpe?g|gif|webp|avif);base64,[a-z0-9+/=\s]+$/i.test(stripped)) {
      return stripped;
    }
    // Relative paths or fragment links: reject any colon before first slash/query/hash (blocks unknown/script schemes)
    if (stripped.startsWith('#') || stripped.startsWith('/') && !stripped.startsWith('//') && !stripped.startsWith('/\\')) {
      return stripped;
    }
    const firstSep = stripped.search(/[/?#]/);
    const prefix = firstSep === -1 ? stripped : stripped.slice(0, firstSep);
    if (!prefix.includes(':')) {
      return stripped;
    }
    return '';
  }

  function escapeAngleBracketsInHtmlAttrs(rawHtml) {
    return String(rawHtml || '').replace(/<([a-zA-Z][a-zA-Z0-9:-]*)((?:\s+(?:[^>"']|"[^"]*"|'[^']*')*)?)\s*(\/?)>/g, (full, tag, attrs, selfClose) => {
      if (!attrs) return full;
      const safeAttrs = attrs.replace(/(\s+[a-zA-Z0-9:_-]+\s*=\s*)("([^"]*)"|'([^']*)')/g, (m, prefix, quoted, dq, sq) => {
        const q = quoted[0];
        const val = dq !== undefined ? dq : sq;
        const safeVal = val.replace(/</g, '&lt;').replace(/>/g, '&gt;');
        return `${prefix}${q}${safeVal}${q}`;
      });
      return `<${tag}${safeAttrs}${selfClose ? ' /' : ''}>`;
    });
  }

  function sanitizeDomSubtree(root) {
    const ALLOWED_TAGS = new Set([
      'H1', 'H2', 'H3', 'H4', 'H5', 'H6',
      'P', 'BR', 'HR', 'BLOCKQUOTE', 'PRE', 'CODE',
      'STRONG', 'B', 'EM', 'I', 'DEL', 'S', 'U', 'SUB', 'SUP', 'MARK', 'SMALL', 'KBD', 'ABBR',
      'UL', 'OL', 'LI', 'DL', 'DT', 'DD',
      'TABLE', 'THEAD', 'TBODY', 'TFOOT', 'TR', 'TH', 'TD', 'CAPTION',
      'A', 'IMG', 'DIV', 'SPAN', 'DETAILS', 'SUMMARY', 'FIGURE', 'FIGCAPTION', 'INPUT'
    ]);
    const DROP_SUBTREE_TAGS = new Set([
      'SCRIPT', 'STYLE', 'IFRAME', 'FRAME', 'FRAMESET', 'OBJECT', 'EMBED', 'APPLET',
      'SVG', 'MATH', 'TEMPLATE', 'NOSCRIPT', 'BASE', 'META', 'LINK', 'FORM', 'BUTTON', 'TEXTAREA', 'SELECT', 'AUDIO', 'VIDEO', 'SOURCE'
    ]);
    const GLOBAL_ALLOWED_ATTRS = new Set(['class', 'title', 'dir', 'lang']);
    const TAG_ALLOWED_ATTRS = {
      A: new Set(['href', 'target', 'rel']),
      IMG: new Set(['src', 'alt', 'width', 'height', 'loading']),
      TH: new Set(['align', 'colspan', 'rowspan']),
      TD: new Set(['align', 'colspan', 'rowspan']),
      OL: new Set(['start']),
      INPUT: new Set(['type', 'checked', 'disabled']),
      DETAILS: new Set(['open'])
    };

    const walk = (parent) => {
      const children = Array.from(parent.childNodes);
      for (const node of children) {
        if (node.nodeType === 8) { // Comment
          node.remove();
          continue;
        }
        if (node.nodeType !== 1) continue; // Keep text nodes
        const tag = node.tagName.toUpperCase();
        if (DROP_SUBTREE_TAGS.has(tag)) {
          node.remove();
          continue;
        }
        if (!ALLOWED_TAGS.has(tag)) {
          walk(node);
          while (node.firstChild) {
            parent.insertBefore(node.firstChild, node);
          }
          node.remove();
          continue;
        }
        if (tag === 'INPUT') {
          if ((node.getAttribute('type') || '').toLowerCase() !== 'checkbox') {
            node.remove();
            continue;
          }
          node.setAttribute('disabled', '');
        }

        const tagAttrs = TAG_ALLOWED_ATTRS[tag] || null;
        for (const attr of Array.from(node.attributes)) {
          const name = attr.name.toLowerCase();
          if (name.startsWith('on') || (!GLOBAL_ALLOWED_ATTRS.has(name) && !(tagAttrs && tagAttrs.has(name)))) {
            node.removeAttribute(attr.name);
            continue;
          }
          if (name === 'href') {
            const safe = sanitizeUrl(attr.value, false);
            if (safe) node.setAttribute('href', safe);
            else node.removeAttribute('href');
          } else if (name === 'src') {
            const safe = sanitizeUrl(attr.value, true);
            if (safe) node.setAttribute('src', safe);
            else node.removeAttribute('src');
          } else if (name === 'class') {
            const safeClasses = attr.value.split(/\s+/).filter(c => /^[a-zA-Z0-9_-]{1,64}$/.test(c)).join(' ');
            if (safeClasses) node.setAttribute('class', safeClasses);
            else node.removeAttribute('class');
          }
        }

        if (tag === 'A' && node.hasAttribute('href')) {
          node.setAttribute('target', '_blank');
          node.setAttribute('rel', 'noopener noreferrer');
        }
        walk(node);
      }
    };
    walk(root);
  }

  /**
   * Strict DOM allowlist HTML sanitizer for rendered Markdown (SEC-AUD-02 / SEC-2026-C04).
   * Strips active tags (<script>, <iframe>, <svg>, <object>, <form>, <style>, etc.),
   * all on* event handlers, unsafe URI schemes, and arbitrary style/id attributes.
   */
  function sanitizeMarkdownHtml(rawHtml) {
    if (!rawHtml || typeof rawHtml !== 'string') return '';

    if (typeof DOMParser === 'function') {
      const parser = new DOMParser();
      const doc = parser.parseFromString(`<body>${rawHtml}</body>`, 'text/html');
      sanitizeDomSubtree(doc.body);
      return doc.body.innerHTML;
    }

    // Headless fallback (e.g. Node unit tests without DOMParser): strip active tags, unsafe handlers/URIs & escape < > in attrs
    const stripped = rawHtml
      .replace(/<\s*(script|style|iframe|object|embed|svg|math|form|base|meta|link)\b[^>]*>[\s\S]*?<\s*\/\s*\1\s*>/gi, '')
      .replace(/<\s*(script|style|iframe|object|embed|svg|math|form|base|meta|link)\b[^>]*\/?>/gi, '')
      .replace(/\s+on[a-z]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)/gi, '')
      .replace(/\s+(href|src)\s*=\s*(?:"\s*(?:javascript|vbscript|data\s*:\s*text\/html)[^"]*"|'\s*(?:javascript|vbscript|data\s*:\s*text\/html)[^']*')/gi, '');
    return escapeAngleBracketsInHtmlAttrs(stripped);
  }

  /**
   * Strict sanitizer for KaTeX-rendered DOM fragments (defense-in-depth against MathML/SVG mXSS).
   */
  function sanitizeKatexStyleValue(rawStyle) {
    const SAFE_CSS_PROPS = new Set([
      'height', 'width', 'min-width', 'max-width', 'top', 'bottom', 'left', 'right',
      'margin', 'margin-left', 'margin-right', 'margin-top', 'margin-bottom',
      'padding', 'padding-left', 'padding-right', 'padding-top', 'padding-bottom',
      'border-bottom-width', 'border-top-width', 'border-right-width', 'border-left-width',
      'vertical-align', 'font-size', 'color', 'background-color', 'border-color',
      'position', 'display', 'transform', 'line-height'
    ]);
    const out = [];
    for (const part of String(rawStyle || '').split(';')) {
      const idx = part.indexOf(':');
      if (idx === -1) continue;
      const prop = part.slice(0, idx).trim().toLowerCase();
      const val = part.slice(idx + 1).trim();
      if (!SAFE_CSS_PROPS.has(prop) || !val) continue;
      if (/url\s*\(|expression\s*\(|javascript:|@import|behavior\s*:/i.test(val)) continue;
      if (!/^[a-zA-Z0-9#.%(),+\-\s/_]+$/.test(val)) continue;
      out.push(`${prop}:${val}`);
    }
    return out.join(';');
  }

  function sanitizeKatexNode(targetDoc, katexHtml) {
    const KATEX_ALLOWED_TAGS = new Set([
      'SPAN', 'DIV',
      'MATH', 'SEMANTICS', 'MROW', 'MI', 'MO', 'MN', 'MS', 'MTEXT', 'MSPACE',
      'MSUP', 'MSUB', 'MSUBSUP', 'MFRAC', 'MSQRT', 'MROOT', 'MOVER', 'MUNDER',
      'MUNDEROVER', 'MTABLE', 'MTR', 'MTD', 'MPADDED', 'MPHANTOM', 'MSTYLE', 'MENCLOSE',
      'ANNOTATION',
      'SVG', 'PATH', 'LINE', 'RECT', 'G'
    ]);
    const KATEX_DROP_TAGS = new Set([
      'SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'FOREIGNOBJECT', 'ANNOTATION-XML',
      'A', 'FORM', 'INPUT', 'BUTTON', 'LINK', 'META', 'BASE', 'TEMPLATE', 'NOSCRIPT', 'IMAGE', 'USE'
    ]);
    const KATEX_ALLOWED_ATTRS = new Set([
      'class', 'style', 'aria-hidden', 'xmlns', 'display', 'mathvariant', 'stretchy',
      'fence', 'separator', 'lspace', 'rspace', 'accent', 'accentunder', 'linethickness',
      'columnalign', 'rowspacing', 'columnspacing', 'width', 'height', 'viewbox',
      'preserveaspectratio', 'd', 'x1', 'y1', 'x2', 'y2', 'x', 'y', 'encoding'
    ]);

    const parser = new DOMParser();
    const kDoc = parser.parseFromString(`<body>${katexHtml}</body>`, 'text/html');
    const cleanWalk = (parent) => {
      for (const node of Array.from(parent.childNodes)) {
        if (node.nodeType === 8) {
          node.remove();
          continue;
        }
        if (node.nodeType !== 1) continue;
        const tag = node.tagName.toUpperCase();
        if (KATEX_DROP_TAGS.has(tag) || !KATEX_ALLOWED_TAGS.has(tag)) {
          node.remove();
          continue;
        }
        // Keep <annotation> strictly plain-text (never nested markup, preventing mXSS)
        if (tag === 'ANNOTATION') {
          node.textContent = node.textContent || '';
        }
        for (const attr of Array.from(node.attributes)) {
          const name = attr.name.toLowerCase();
          if (name.startsWith('on') || !KATEX_ALLOWED_ATTRS.has(name)) {
            node.removeAttribute(attr.name);
            continue;
          }
          if (name === 'style') {
            const safeStyle = sanitizeKatexStyleValue(attr.value);
            if (safeStyle) node.setAttribute('style', safeStyle);
            else node.removeAttribute('style');
          } else if (name === 'class') {
            const safeCls = attr.value.split(/\s+/).filter(c => /^[a-zA-Z0-9_-]{1,64}$/.test(c)).join(' ');
            if (safeCls) node.setAttribute('class', safeCls);
            else node.removeAttribute('class');
          }
        }
        cleanWalk(node);
      }
    };
    cleanWalk(kDoc.body);
    const frag = targetDoc.createDocumentFragment();
    for (const child of Array.from(kDoc.body.childNodes)) {
      frag.appendChild(targetDoc.importNode(child, true));
    }
    return frag;
  }

  function makeMathPlaceholderNonce() {
    try {
      const c = (typeof globalThis !== 'undefined' && globalThis.crypto) || (window && window.crypto);
      if (c && typeof c.getRandomValues === 'function') {
        const bytes = new Uint8Array(8);
        c.getRandomValues(bytes);
        return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
      }
    } catch (e) {}
    return Math.random().toString(36).slice(2, 10) + Math.random().toString(36).slice(2, 10);
  }

  function renderMathFallbackNode(doc, formula, isDisplay) {
    if (isDisplay) {
      const div = doc.createElement('div');
      div.className = 'katex-display';
      const code = doc.createElement('code');
      code.textContent = `$$${formula}$$`;
      div.appendChild(code);
      return div;
    }
    const code = doc.createElement('code');
    code.className = 'md-inline-code';
    code.textContent = `$${formula}$`;
    return code;
  }

  function renderMathDomFragment(doc, formula, isDisplay) {
    if (window.katex && typeof window.katex.renderToString === 'function') {
      try {
        const rendered = window.katex.renderToString(formula, { displayMode: isDisplay, throwOnError: false, trust: false, strict: false });
        return sanitizeKatexNode(doc, rendered);
      } catch (e) {
        return renderMathFallbackNode(doc, formula, isDisplay);
      }
    }
    return renderMathFallbackNode(doc, formula, isDisplay);
  }

  function restoreMathAndCodeInSanitizedDom(doc, nonce, mathBlocks, mathInlines) {
    const tokenRe = new RegExp(`ATELIERMATH_${nonce}_(BLOCK|INLINE)_(\\d+)_END`, 'g');
    const restorePlain = (str) => String(str || '').replace(tokenRe, (m, kind, idx) => {
      const i = Number(idx);
      if (kind === 'BLOCK') return `$$${mathBlocks[i] || ''}$$`;
      return `$${mathInlines[i] || ''}$`;
    });

    // 1. Restore any math placeholder that landed inside an element attribute as inert plain text (SEC-2026-C04)
    const allEls = doc.body.querySelectorAll('*');
    for (const el of allEls) {
      for (const attr of Array.from(el.attributes)) {
        if (attr.value && attr.value.includes(`ATELIERMATH_${nonce}_`)) {
          const restored = restorePlain(attr.value);
          const lname = attr.name.toLowerCase();
          if (lname === 'href') {
            const safe = sanitizeUrl(restored, false);
            if (safe) el.setAttribute('href', safe);
            else el.removeAttribute('href');
          } else if (lname === 'src') {
            const safe = sanitizeUrl(restored, true);
            if (safe) el.setAttribute('src', safe);
            else el.removeAttribute('src');
          } else if (lname === 'class') {
            const safeCls = restored.split(/\s+/).filter(c => /^[a-zA-Z0-9_-]{1,64}$/.test(c)).join(' ');
            if (safeCls) el.setAttribute('class', safeCls);
            else el.removeAttribute('class');
          } else {
            el.setAttribute(attr.name, restored);
          }
        }
      }
    }

    // 2. Render math strictly inside Node.TEXT_NODEs (skipping CODE/PRE/raw text ancestors)
    const SKIP_MATH_ANCESTORS = new Set(['CODE', 'PRE', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'NOSCRIPT']);
    const textNodes = [];
    if (typeof doc.createTreeWalker === 'function') {
      const showText = (typeof NodeFilter !== 'undefined' && NodeFilter.SHOW_TEXT) ? NodeFilter.SHOW_TEXT : 4;
      const walker = doc.createTreeWalker(doc.body, showText);
      let n;
      while ((n = walker.nextNode())) {
        if (n.nodeValue && n.nodeValue.includes(`ATELIERMATH_${nonce}_`)) {
          textNodes.push(n);
        }
      }
    } else {
      const collectText = (parent) => {
        for (const child of Array.from(parent.childNodes)) {
          if (child.nodeType === 3 && child.nodeValue && child.nodeValue.includes(`ATELIERMATH_${nonce}_`)) {
            textNodes.push(child);
          } else if (child.nodeType === 1) {
            collectText(child);
          }
        }
      };
      collectText(doc.body);
    }

    for (const textNode of textNodes) {
      const parent = textNode.parentNode;
      if (!parent) continue;
      let skip = false;
      let anc = parent;
      while (anc && anc.nodeType === 1) {
        if (SKIP_MATH_ANCESTORS.has(anc.tagName.toUpperCase())) {
          skip = true;
          break;
        }
        anc = anc.parentNode;
      }
      if (skip) {
        textNode.nodeValue = restorePlain(textNode.nodeValue);
        continue;
      }

      const raw = textNode.nodeValue || '';
      const frag = doc.createDocumentFragment();
      let lastIndex = 0;
      tokenRe.lastIndex = 0;
      let match;
      while ((match = tokenRe.exec(raw)) !== null) {
        if (match.index > lastIndex) {
          frag.appendChild(doc.createTextNode(raw.slice(lastIndex, match.index)));
        }
        const kind = match[1];
        const idx = Number(match[2]);
        const formula = kind === 'BLOCK' ? (mathBlocks[idx] || '') : (mathInlines[idx] || '');
        frag.appendChild(renderMathDomFragment(doc, formula, kind === 'BLOCK'));
        lastIndex = tokenRe.lastIndex;
      }
      if (lastIndex < raw.length) {
        frag.appendChild(doc.createTextNode(raw.slice(lastIndex)));
      }
      parent.replaceChild(frag, textNode);
    }

    // 3. Enhance <pre><code> blocks directly in the sanitized DOM (never via regex on serialized HTML)
    const preCodes = Array.from(doc.body.querySelectorAll('pre > code'));
    for (const codeEl of preCodes) {
      const preEl = codeEl.parentElement;
      if (!preEl || !preEl.parentNode) continue;
      if (preEl.closest && (preEl.closest('.md-codeblock-container') || preEl.closest('.katex-display'))) continue;

      const langMatch = (codeEl.className || '').match(/(?:^|\s)language-([a-zA-Z0-9_+-]+)/);
      const safeLang = langMatch ? langMatch[1] : '';
      const displayLang = (safeLang || 'code').toUpperCase();
      const codeId = 'code-' + Math.random().toString(36).slice(2, 9);

      const container = doc.createElement('div');
      container.className = 'md-codeblock-container';
      const header = doc.createElement('div');
      header.className = 'md-codeblock-header';
      const langSpan = doc.createElement('span');
      langSpan.textContent = displayLang;
      const copyBtn = doc.createElement('button');
      copyBtn.type = 'button';
      copyBtn.className = 'md-code-copy-btn';
      copyBtn.setAttribute('data-code-id', codeId);
      copyBtn.textContent = '📋 Copier';
      header.appendChild(langSpan);
      header.appendChild(copyBtn);

      codeEl.id = codeId;
      codeEl.className = safeLang ? `language-${safeLang}` : '';
      preEl.parentNode.replaceChild(container, preEl);
      container.appendChild(header);
      container.appendChild(preEl);
    }
  }

  /**
   * Pure JS Fallback Markdown-to-HTML parser (100% resilient offline)
   */
  function fallbackPureJsMarkdown(md) {
    if (!md || typeof md !== 'string') return '';
    let html = md;

    html = escapeHtmlLocal(html);

    html = html.replace(/```([\w-]*)\n([\s\S]*?)```/g, (match, lang, code) => {
      const cleanLang = lang ? ` class="language-${escapeHtmlLocal(lang)}"` : '';
      return `<pre class="md-codeblock"><code${cleanLang}>${code.trim()}</code></pre>`;
    });

    html = html.replace(/`([^`\n]+)`/g, '<code class="md-inline-code">$1</code>');
    html = html.replace(/^#{6}\s+(.+)$/gm, '<h6 class="md-h6">$1</h6>');
    html = html.replace(/^#{5}\s+(.+)$/gm, '<h5 class="md-h5">$1</h5>');
    html = html.replace(/^#{4}\s+(.+)$/gm, '<h4 class="md-h4">$1</h4>');
    html = html.replace(/^#{3}\s+(.+)$/gm, '<h3 class="md-h3">$1</h3>');
    html = html.replace(/^#{2}\s+(.+)$/gm, '<h2 class="md-h2">$1</h2>');
    html = html.replace(/^#{1}\s+(.+)$/gm, '<h1 class="md-h1">$1</h1>');
    html = html.replace(/^(\*{3,}|-{3,}|_{3,})$/gm, '<hr class="md-hr">');
    html = html.replace(/^&gt;\s+(.+)$/gm, '<blockquote class="md-blockquote"><p>$1</p></blockquote>');

    html = html.replace(/\*\*\*([^*]+)\*\*\*/g, '<strong><em>$1</em></strong>');
    html = html.replace(/___([^_]+)___/g, '<strong><em>$1</em></strong>');
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    html = html.replace(/__([^_]+)__/g, '<strong>$1</strong>');
    html = html.replace(/\*([^*]+)\*/g, '<em>$1</em>');
    html = html.replace(/_([^_]+)_/g, '<em>$1</em>');
    html = html.replace(/~~([^~]+)~~/g, '<del>$1</del>');

    html = html.replace(/!\[([^\]]*)\]\(([^)]+)\)/g, (match, alt, url) => {
      const cleanUrl = url.trim();
      if (cleanUrl.toLowerCase().startsWith('file://')) {
        return `<span class="md-local-ref" title="${escapeHtmlLocal(cleanUrl)}">🖼️ [${alt || cleanUrl.split('/').pop()}]</span>`;
      }
      const safeUrl = sanitizeUrl(cleanUrl.replace(/&amp;/g, '&'), true);
      if (!safeUrl) {
        return `<span class="md-local-ref">🖼️ [${alt || 'image'}]</span>`;
      }
      return `<img src="${escapeHtmlLocal(safeUrl)}" alt="${alt}" class="md-img" />`;
    });

    html = html.replace(/\[([^\]]+)\]\(([^)]+)\)/g, (match, text, url) => {
      const cleanUrl = url.trim();
      if (cleanUrl.toLowerCase().startsWith('file://')) {
        return `<span class="md-local-ref" title="${escapeHtmlLocal(cleanUrl)}">📄 ${text}</span>`;
      }
      const safeUrl = sanitizeUrl(cleanUrl.replace(/&amp;/g, '&'), false);
      if (!safeUrl) {
        return `<span class="md-link">${text}</span>`;
      }
      return `<a href="${escapeHtmlLocal(safeUrl)}" target="_blank" rel="noopener noreferrer" class="md-link">${text}</a>`;
    });

    // Lists
    const rawLines = html.split('\n');
    const processed = [];
    let activeList = null;

    for (let i = 0; i < rawLines.length; i++) {
      const line = rawLines[i];
      const taskMatch = line.match(/^\s*[-*+]\s+\[([ xX])\]\s+(.+)$/);
      if (taskMatch) {
        const checked = taskMatch[1].toLowerCase() === 'x';
        if (activeList !== 'task') {
          if (activeList) processed.push(`</${activeList === 'ol' ? 'ol' : 'ul'}>`);
          processed.push('<ul class="md-ul md-task-list">');
          activeList = 'task';
        }
        processed.push(`<li class="md-task-item"><input type="checkbox" ${checked ? 'checked ' : ''}disabled /> <span>${taskMatch[2]}</span></li>`);
        continue;
      }

      const ulMatch = line.match(/^\s*[-*+]\s+(.+)$/);
      if (ulMatch) {
        if (activeList !== 'ul') {
          if (activeList) processed.push(`</${activeList === 'ol' ? 'ol' : 'ul'}>`);
          processed.push('<ul class="md-ul">');
          activeList = 'ul';
        }
        processed.push(`<li class="md-li">${ulMatch[1]}</li>`);
        continue;
      }

      const olMatch = line.match(/^\s*(\d+)\.\s+(.+)$/);
      if (olMatch) {
        if (activeList !== 'ol') {
          if (activeList) processed.push(`</${activeList === 'ol' ? 'ol' : 'ul'}>`);
          processed.push('<ol class="md-ol">');
          activeList = 'ol';
        }
        processed.push(`<li class="md-oli">${olMatch[2]}</li>`);
        continue;
      }

      if (activeList) {
        processed.push(`</${activeList === 'ol' ? 'ol' : 'ul'}>`);
        activeList = null;
      }
      processed.push(line);
    }
    if (activeList) processed.push(`</${activeList === 'ol' ? 'ol' : 'ul'}>`);
    html = processed.join('\n');

    // Tables
    const lines = html.split('\n');
    let inTable = false;
    let tableHtml = '';
    const newLines = [];

    for (let i = 0; i < lines.length; i++) {
      const line = lines[i].trim();
      if (line.startsWith('|') && line.endsWith('|')) {
        if (!inTable) {
          inTable = true;
          tableHtml = '<table class="md-table"><tbody>';
        }
        if (/^\|[\s\-:|]+\|$/.test(line)) continue;
        const cells = line.slice(1, -1).split('|').map(c => c.trim());
        const isHeader = (i > 0 && i + 1 < lines.length && /^\|[\s\-:|]+\|$/.test(lines[i + 1].trim()));
        const tag = isHeader ? 'th' : 'td';
        tableHtml += '<tr>' + cells.map(c => `<${tag}>${c}</${tag}>`).join('') + '</tr>';
      } else {
        if (inTable) {
          inTable = false;
          tableHtml += '</tbody></table>';
          newLines.push(tableHtml);
          tableHtml = '';
        }
        newLines.push(lines[i]);
      }
    }
    if (inTable) {
      tableHtml += '</tbody></table>';
      newLines.push(tableHtml);
    }
    html = newLines.join('\n');

    const blocks = html.split(/\n{2,}/);
    html = blocks.map(block => {
      block = block.trim();
      if (!block) return '';
      if (/^<(h[1-6]|ul|ol|pre|blockquote|table|hr|img)/i.test(block)) {
        return block;
      }
      return `<p class="md-p">${block.replace(/\n/g, '<br/>')}</p>`;
    }).join('\n\n');

    return html;
  }

  /**
   * Enhanced Modern Markdown-to-HTML parser with KaTeX, Prism & GitHub Callouts
   * Security (SEC-2026-C04): Uses unpredictable per-render placeholders and restores
   * KaTeX & codeblock wrappers strictly on sanitized DOM TEXT_NODEs / elements (never via raw string regex into attributes).
   */
  function renderMarkdownHtml(md) {
    if (!md || typeof md !== 'string') return '';

    const mathBlocks = [];
    const mathInlines = [];
    const nonce = makeMathPlaceholderNonce();
    let processed = md;

    // 1. Extract & Protect Math Blocks: $$...$$
    processed = processed.replace(/\$\$([\s\S]*?)\$\$/g, (match, formula) => {
      const idx = mathBlocks.length;
      mathBlocks.push(formula.trim());
      return `ATELIERMATH_${nonce}_BLOCK_${idx}_END`;
    });

    // 2. Extract & Protect Inline Math: $...$
    processed = processed.replace(/(^|[^\\])\$([^\$\n]+?)\$/g, (match, prefix, formula) => {
      const idx = mathInlines.length;
      mathInlines.push(formula.trim());
      return `${prefix}ATELIERMATH_${nonce}_INLINE_${idx}_END`;
    });

    // 3. GitHub Alerts / Callouts: > [!NOTE], > [!TIP], > [!IMPORTANT], > [!WARNING], > [!CAUTION]
    const alertIcons = {
      note: 'ℹ️',
      tip: '💡',
      important: '🟣',
      warning: '⚠️',
      caution: '🛑'
    };
    processed = processed.replace(/^>\s*\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*\n((?:^>.*$\n?)*)/gmi, (match, type, content) => {
      const cleanType = type.toLowerCase();
      const icon = alertIcons[cleanType] || 'ℹ️';
      const cleanContent = content.replace(/^>\s?/gm, '').trim();
      return `\n\n<div class="md-alert md-alert-${cleanType}"><div class="md-alert-title"><span>${icon}</span> <span>${type}</span></div><div class="md-alert-content">${cleanContent}</div></div>\n\n`;
    });

    let html = '';
    // Use Marked if available, otherwise pure JS fallback
    if (window.marked && typeof window.marked.parse === 'function') {
      try {
        html = window.marked.parse(processed, { gfm: true, breaks: true });
      } catch (e) {
        html = fallbackPureJsMarkdown(processed);
      }
    } else {
      html = fallbackPureJsMarkdown(processed);
    }

    // Browser path: sanitize in DOMParser, then expand math strictly on TEXT_NODEs & enhance <pre><code> via DOM APIs
    if (typeof DOMParser === 'function') {
      const parser = new DOMParser();
      const doc = parser.parseFromString(`<body>${html}</body>`, 'text/html');
      sanitizeDomSubtree(doc.body);
      restoreMathAndCodeInSanitizedDom(doc, nonce, mathBlocks, mathInlines);
      return doc.body.innerHTML;
    }

    // Headless fallback (Node without DOMParser): sanitize first, then expand placeholders ONLY in text segments outside HTML tags/attributes & code/pre blocks
    html = sanitizeMarkdownHtml(html);
    const tokenRe = new RegExp(`ATELIERMATH_${nonce}_(BLOCK|INLINE)_(\\d+)_END`, 'g');
    const segments = html.split(/(<(?:[^>"']|"[^"]*"|'[^']*')*>)/g);
    let codeDepth = 0;
    let preDepth = 0;
    for (let i = 0; i < segments.length; i++) {
      const seg = segments[i];
      if (!seg) continue;
      if (seg.startsWith('<') && seg.endsWith('>')) {
        // Inside an HTML tag/attribute: NEVER inject HTML tags — restore escaped plain text only
        if (seg.includes(`ATELIERMATH_${nonce}_`)) {
          segments[i] = seg.replace(tokenRe, (m, kind, idx) => {
            const formula = kind === 'BLOCK' ? (mathBlocks[Number(idx)] || '') : (mathInlines[Number(idx)] || '');
            return escapeHtmlLocal(kind === 'BLOCK' ? `$$${formula}$$` : `$${formula}$`);
          });
        }
        if (/^<\s*code\b/i.test(seg) && !/\/>\s*$/.test(seg)) codeDepth++;
        else if (/^<\s*\/\s*code\s*>/i.test(seg)) codeDepth = Math.max(0, codeDepth - 1);
        else if (/^<\s*pre\b/i.test(seg) && !/\/>\s*$/.test(seg)) preDepth++;
        else if (/^<\s*\/\s*pre\s*>/i.test(seg)) preDepth = Math.max(0, preDepth - 1);
      } else if (seg.includes(`ATELIERMATH_${nonce}_`)) {
        segments[i] = seg.replace(tokenRe, (m, kind, idx) => {
          const formula = kind === 'BLOCK' ? (mathBlocks[Number(idx)] || '') : (mathInlines[Number(idx)] || '');
          if (codeDepth > 0 || preDepth > 0) {
            return escapeHtmlLocal(kind === 'BLOCK' ? `$$${formula}$$` : `$${formula}$`);
          }
          if (kind === 'BLOCK') {
            return `<div class="katex-display"><code>$$${escapeHtmlLocal(formula)}$$</code></div>`;
          }
          return `<code class="md-inline-code">$${escapeHtmlLocal(formula)}$</code>`;
        });
      }
    }
    html = segments.join('');

    // Enhance real <pre><code> blocks (attributes already have < > escaped so attribute breakout is impossible)
    html = html.replace(/<pre><code(?:\s+class="language-([^"]*)")?>([\s\S]*?)<\/code><\/pre>/gi, (match, lang, code) => {
      const safeLang = (lang || '').replace(/[^a-zA-Z0-9_+-]/g, '');
      const displayLang = escapeHtmlLocal((safeLang || 'code').toUpperCase());
      const codeId = 'code-' + Math.random().toString(36).slice(2, 9);
      return `
        <div class="md-codeblock-container">
          <div class="md-codeblock-header">
            <span>${displayLang}</span>
            <button type="button" class="md-code-copy-btn" data-code-id="${codeId}">📋 Copier</button>
          </div>
          <pre><code id="${codeId}" class="${safeLang ? 'language-' + safeLang : ''}">${code}</code></pre>
        </div>
      `;
    });

    return html;
  }

  const DocViewerPlugin = {
    id: 'generic-doc',
    renderMarkdownHtml,
    sanitizeMarkdownHtml,
    nameKey: 'viewer.doc',
    categories: ['doc', 'other'],
    // Register natively-rendered extensions at default priority (100);
    // binary Office formats (xls/xlsx/doc/docx/ppt/pptx/ods/odt) are handled via categories fallback
    // so specialized standalone apps (WebAppHost priority 50) take precedence when installed.
    extensions: ['pdf', 'txt', 'md', 'markdown', 'json', 'csv', 'tsv', 'xml', 'html', 'htm', 'tex', 'latex', 'js', 'css', 'php', 'py', 'sh', 'log', 'ini', 'sql', 'yaml', 'yml'],
    mimeTypes: ['application/pdf', 'text/*', 'application/json'],
    defaultTarget: 'pip',
    supportsFullscreen: true,
    supportsPip: true,
    cssPath: 'apps/doc-viewer/viewer.css',
    instances: new Map(),

    /**
     * SEC-2026-H16: Validates & sanitizes a file URL before interpolating into HTML attributes (`href`, `src`)
     * or fetching. Rejects `javascript:`, `vbscript:`, `data:`, `file:`, protocol-relative `//`, and control chars.
     */
    sanitizeSafeFileUrl(rawUrl) {
      const s = String(rawUrl == null ? '' : rawUrl).trim();
      if (!s || /[\x00-\x1f\x7f]/.test(s)) return '';
      if (s.startsWith('//')) return '';
      // Relative path / query / fragment without scheme (e.g. `system/endpoints/thumb.php?...`, `uploads/doc.md`)
      if (!/^[a-zA-Z][a-zA-Z0-9+.-]*:/.test(s)) {
        return s;
      }
      const lower = s.toLowerCase();
      if (lower.startsWith('http://') || lower.startsWith('https://')) {
        try {
          const u = new URL(s);
          if (u.protocol === 'http:' || u.protocol === 'https:') {
            return u.href;
          }
        } catch (e) {
          return '';
        }
        return '';
      }
      if (lower.startsWith('blob:')) {
        try {
          const origin = (typeof window !== 'undefined' && window.location && window.location.origin && window.location.origin !== 'null')
            ? window.location.origin
            : '';
          if (origin && s.startsWith('blob:' + origin + '/')) {
            return s;
          }
          if (!origin && /^blob:https?:\/\/[^/\s]+\/[a-zA-Z0-9-]+$/i.test(s)) {
            return s;
          }
        } catch (e) {}
        return '';
      }
      return '';
    },

    async open(file, options = {}, ctx = null) {
      const effectiveCtx = (ctx && ctx.state) ? ctx : (
        (window.explorerApp && typeof window.explorerApp.getActiveInstance === 'function' && window.explorerApp.getActiveInstance())
        || {
          state: {
            filteredFiles: [file],
            files: [file],
            isAdmin: !!window.IS_ADMIN,
            userRights: {}
          },
          t: (k, p) => (window.I18nEngine ? window.I18nEngine.t(k, p) : k),
          escapeHtml: (s) => (s ? String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;') : '')
        }
      );

      const filesList = (effectiveCtx.state && Array.isArray(effectiveCtx.state.filteredFiles)) ? effectiveCtx.state.filteredFiles : [file];
      const foundIdx = filesList.findIndex(f => f.path === file.path);
      const index = (typeof options.index === 'number') ? options.index : (foundIdx !== -1 ? foundIdx : 0);

      const canDownloadItem = effectiveCtx.state.isAdmin || (effectiveCtx.state.userRights ? effectiveCtx.state.userRights.can_download_item : true);
      const cleanPathId = encodeURIComponent(file.path).replace(/%/g, '_');
      const winId = `doc-${cleanPathId}`;
      const ext = (file.extension || (file.name && file.name.includes('.') ? file.name.split('.').pop() : '')).toLowerCase();
      const isPdf = ext === 'pdf';
      const isMd = ['md', 'markdown'].includes(ext);
      const isHtml = ['html', 'htm'].includes(ext);
      const isTex = ['tex', 'latex'].includes(ext);
      const isText = ['txt', 'md', 'markdown', 'json', 'csv', 'xml', 'html', 'htm', 'tex', 'latex', 'js', 'css', 'php', 'py', 'sh', 'log', 'ini', 'sql', 'yaml', 'yml'].includes(ext);
      const isEditableText = ['txt', 'md', 'markdown', 'json', 'csv', 'xml', 'html', 'htm', 'tex', 'latex', 'css', 'js', 'log', 'ini', 'sql', 'yaml', 'yml'].includes(ext) && !['php', 'phtml', 'phar', 'sh', 'exe'].includes(ext);
      const canEdit = (effectiveCtx.state.isAdmin || window.IS_ADMIN || (effectiveCtx.state.userRights && effectiveCtx.state.userRights.can_upload)) && isEditableText;

      // Notification helper
      const showNotification = (msg, type = 'info') => {
        if (typeof effectiveCtx.showToast === 'function') {
          effectiveCtx.showToast(msg, type);
        } else if (window.sys && window.sys.desktop && typeof window.sys.desktop.showToast === 'function') {
          window.sys.desktop.showToast(msg, type);
        } else if (window.galleryApp && typeof window.galleryApp.showToast === 'function') {
          window.galleryApp.showToast(msg, type);
        }
      };

      // 1. WebOS Window Mode (Primary)
      if (window.WindowManager) {
        const defaultW = Math.min(960, Math.max(540, Math.round(window.innerWidth * 0.75)));
        const defaultH = Math.min(700, Math.max(420, Math.round(window.innerHeight * 0.75)));

        let bodyHtml = '';

        const validatedFileUrl = DocViewerPlugin.sanitizeSafeFileUrl(file.file_url || '');
        const safeFileUrl = effectiveCtx.escapeHtml(validatedFileUrl || '#');
        const safeExtUpper = effectiveCtx.escapeHtml(ext.toUpperCase());
        if (ext === 'pdf') {
          const rawPdfHref = validatedFileUrl ? (validatedFileUrl + (validatedFileUrl.includes('?') ? '&' : '?') + 'v=' + (file.mtime || Date.now())) : '';
          const pdfUrl = effectiveCtx.escapeHtml(rawPdfHref || 'about:blank');
          const pdfLinkHref = effectiveCtx.escapeHtml(rawPdfHref || '#');
          bodyHtml = `
            <div class="webos-doc-container" style="width:100%;height:100%;display:flex;flex-direction:column;background:var(--window-bg, var(--bg-main, #1e293b));">
              <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 14px;background:var(--header-bg, var(--bg-card, rgba(0,0,0,0.3)));border-bottom:1px solid var(--border-color, rgba(255,255,255,0.1));">
                <span style="font-size:0.85rem;font-weight:600;color:var(--text-main, #f8fafc);">📄 ${effectiveCtx.escapeHtml(file.name)} (${effectiveCtx.escapeHtml(file.size_formatted)})</span>
                <div style="display:flex;gap:8px;">
                  <button type="button" id="docPdfInfoBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;cursor:pointer;border:none;background:var(--bg-card, rgba(255,255,255,0.1));color:var(--text-main, #fff);border-radius:8px;" data-i18n-title="lightbox.metadata_btn" title="${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}">ℹ️</button>
                  <a href="${pdfLinkHref}" target="_blank" rel="noopener noreferrer" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;text-decoration:none;color:var(--text-main, #fff);background:var(--bg-card, rgba(255,255,255,0.1));border-radius:8px;">↗ Nouvel onglet</a>
                  ${canDownloadItem ? `<a href="${pdfLinkHref}" download="${effectiveCtx.escapeHtml(file.name)}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;text-decoration:none;color:#fff;background:var(--accent-primary, #6366f1);border-radius:8px;"><span data-i18n="lightbox.download">📥 Télécharger</span></a>` : ''}
                </div>
              </div>
              <iframe id="docPdfEmbed-${cleanPathId}" class="doc-pdf-iframe" src="${pdfUrl}" title="${effectiveCtx.escapeHtml(file.name)}" sandbox="allow-scripts allow-downloads" referrerpolicy="no-referrer" style="width:100%;height:100%;border:none;flex:1;"></iframe>
            </div>
          `;
        } else if (isText) {
          bodyHtml = `
            <div class="webos-doc-container" style="width:100%;height:100%;display:flex;flex-direction:column;background:var(--window-bg, var(--bg-main, #0d1117));color:var(--text-main, #c9d1d9);position:relative;">
              <!-- Reader View Toolbar -->
              <div id="docReaderToolbar-${cleanPathId}" style="display:flex;align-items:center;justify-content:space-between;padding:8px 14px;background:var(--header-bg, var(--bg-card, rgba(255,255,255,0.03)));border-bottom:1px solid var(--border-color, rgba(255,255,255,0.08));">
                <span style="font-size:0.85rem;font-weight:600;color:var(--text-main, #f8fafc);">${isMd ? '📖' : (isHtml ? '🌐' : (isTex ? '📜' : '📝'))} ${effectiveCtx.escapeHtml(file.name)} (${effectiveCtx.escapeHtml(file.size_formatted)})</span>
                <div style="display:flex;gap:8px;align-items:center;">
                  <button type="button" id="docTextInfoBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;cursor:pointer;border:none;background:var(--bg-card, rgba(255,255,255,0.1));color:var(--text-main, #fff);border-radius:8px;" data-i18n-title="lightbox.metadata_btn" title="${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}">ℹ️</button>
                  <button type="button" id="docWinCopyBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;cursor:pointer;border:none;background:var(--bg-card, rgba(255,255,255,0.1));color:var(--text-main, #fff);border-radius:8px;">📋 Copier</button>
                  ${isMd ? `<button type="button" id="docMdViewToggleBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;cursor:pointer;border:none;background:var(--bg-card, rgba(255,255,255,0.12));color:var(--text-main, #fff);border-radius:8px;">📄 Code Source</button>` : ''}
                  ${isHtml ? `<button type="button" id="docHtmlViewToggleBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;cursor:pointer;border:none;background:var(--bg-card, rgba(255,255,255,0.12));color:var(--text-main, #fff);border-radius:8px;">📄 Code Source</button>` : ''}
                  ${isTex ? `<button type="button" id="docTexViewToggleBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;cursor:pointer;border:none;background:var(--bg-card, rgba(255,255,255,0.12));color:var(--text-main, #fff);border-radius:8px;">📄 Code Source TeX</button>` : ''}
                  ${canEdit ? `<button type="button" id="docEditToggleBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;cursor:pointer;border:none;background:var(--accent-primary,#6366f1);color:#fff;border-radius:8px;font-weight:600;"><span data-i18n="doc_editor.edit_btn">✏️ ${effectiveCtx.escapeHtml(effectiveCtx.t('doc_editor.edit_btn'))}</span></button>` : ''}
                  ${canDownloadItem ? `<a href="${safeFileUrl}" download="${effectiveCtx.escapeHtml(file.name)}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;text-decoration:none;color:var(--text-main, #fff);background:var(--bg-card, rgba(255,255,255,0.1));border-radius:8px;"><span data-i18n="lightbox.download">📥 Télécharger</span></a>` : ''}
                </div>
              </div>

              <!-- Reader Text / Markdown Content -->
              <div id="docWinTextContainer-${cleanPathId}" style="flex:1;display:flex;flex-direction:column;overflow:hidden;background:var(--window-bg, var(--bg-main, #0d1117));">
                <div id="docWinTextBody-${cleanPathId}" class="doc-text-body ${isMd ? 'doc-markdown-render' : 'doc-code-render'}">Chargement du document...</div>
              </div>

              <!-- WebOS Code & LaTeX Studio / Markdown Editor View -->
              <div id="docEditorView-${cleanPathId}" class="doc-editor-container" style="display:none;flex:1;flex-direction:column;">
                <div class="doc-editor-toolbar">
                  <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <span id="docEditorStatusBadge-${cleanPathId}" class="doc-status-badge saved">● Enregistré</span>
                    <span class="doc-editor-badge-lang">${isTex ? '📐 LaTeX' : (isMd ? '📝 Markdown' : (isHtml ? '🌐 HTML' : `📄 ${safeExtUpper}`))}</span>
                    <span style="font-size:0.75rem;color:var(--text-muted,#94a3b8);">(Ctrl+S pour enregistrer)</span>
                  </div>
                  <div style="display:flex;align-items:center;gap:8px;">
                    ${isMd ? `<button type="button" id="docToggleWysiwygBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 10px;background:var(--bg-card, rgba(255,255,255,0.1));color:var(--text-main, #fff);border:none;border-radius:8px;cursor:pointer;">✨ WYSIWYG</button>` : ''}
                    <button type="button" id="docSaveBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 14px;background:#22c55e;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:600;">💾 Enregistrer</button>
                    <button type="button" id="docCloseEditBtn-${cleanPathId}" class="app-menu-pill" style="font-size:0.75rem;padding:4px 12px;background:var(--bg-card, rgba(255,255,255,0.12));color:var(--text-main, #fff);border:none;border-radius:8px;cursor:pointer;">👁️ Mode Lecture (Rendu)</button>
                  </div>
                </div>

                ${isTex ? `
                <div id="docTexToolbar-${cleanPathId}" class="doc-tex-helper-bar">
                  <span class="doc-tex-bar-label">Macros LaTeX :</span>
                  <button type="button" class="doc-tex-pill" data-tex-macro="section" title="\\section{Titre}">\\section</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="subsection" title="\\subsection{Titre}">\\subsection</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="textbf" title="\\textbf{Texte gras}">\\textbf</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="textit" title="\\textit{Texte italique}">\\textit</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="math-block" title="$$ Équation $$">$$...$$</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="math-inline" title="$ Formule $">$...$</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="frac" title="\\frac{num}{den}">\\frac{}{}</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="env-itemize" title="\\begin{itemize} ... \\end{itemize}">\\begin{itemize}</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="env-enumerate" title="\\begin{enumerate} ... \\end{enumerate}">\\begin{enumerate}</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="item" title="\\item Nouvel élément">\\item</button>
                  <button type="button" class="doc-tex-pill" data-tex-macro="comment" title="% Commentaire">% Com</button>
                </div>
                ` : ''}

                <!-- Modern Code & Text Studio Area -->
                <div id="docCodeStudio-${cleanPathId}" class="doc-code-studio">
                  <div class="doc-code-editor-layout">
                    <div id="docCodeGutter-${cleanPathId}" class="doc-code-gutter" aria-hidden="true">1</div>
                    <textarea id="docCodeTextarea-${cleanPathId}" class="doc-code-textarea" spellcheck="false" autocomplete="off" autocapitalize="off" wrap="off"></textarea>
                  </div>
                  <div id="docCodeStatusBar-${cleanPathId}" class="doc-code-status-bar">
                    <span id="docCodePos-${cleanPathId}">Ligne 1, Col 1</span>
                    <span id="docCodeCounts-${cleanPathId}">0 lignes • 0 caractères</span>
                  </div>
                </div>

                <!-- Toast UI Container (Fallback WYSIWYG for Markdown only) -->
                <div id="docEditorHost-${cleanPathId}" style="display:none;flex:1;height:calc(100% - 42px);overflow:hidden;"></div>
              </div>
            </div>
          `;
        } else {
          bodyHtml = `
            <div class="webos-doc-container" style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:var(--window-bg, var(--bg-main, #0f172a));padding:2rem;">
              <div class="doc-viewer-card" style="background:var(--bg-card, rgba(30,41,59,0.7));backdrop-filter:blur(16px);border:1px solid var(--border-color, rgba(255,255,255,0.1));border-radius:16px;padding:2.5rem;text-align:center;max-width:440px;box-shadow:0 20px 40px rgba(0,0,0,0.5);">
                <div style="font-size:3.5rem;margin-bottom:1rem;">📄</div>
                <div style="font-size:1.15rem;font-weight:700;color:var(--text-main, #fff);margin-bottom:0.4rem;word-break:break-all;">${effectiveCtx.escapeHtml(file.name)}</div>
                <div style="font-size:0.85rem;color:var(--text-muted,#94a3b8);margin-bottom:1.5rem;">${effectiveCtx.escapeHtml(file.size_formatted)} • Format ${safeExtUpper}</div>
                <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
                  <button type="button" id="docCardInfoBtn-${cleanPathId}" class="app-menu-pill" style="padding:8px 16px;cursor:pointer;border:none;background:var(--bg-card, rgba(255,255,255,0.1));color:var(--text-main, #fff);border-radius:10px;"><span data-i18n="lightbox.metadata_btn">ℹ️ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}</span></button>
                  <a href="${safeFileUrl}" target="_blank" rel="noopener noreferrer" class="app-menu-pill" style="text-decoration:none;padding:8px 16px;background:var(--bg-card, rgba(255,255,255,0.12));color:var(--text-main, #fff);border-radius:10px;">↗ Ouvrir le fichier</a>
                  ${canDownloadItem ? `<a href="${safeFileUrl}" download="${effectiveCtx.escapeHtml(file.name)}" class="app-menu-pill" style="text-decoration:none;padding:8px 16px;background:var(--accent-primary, #6366f1);color:#fff;border-radius:10px;font-weight:600;"><span data-i18n="lightbox.download">📥 Télécharger</span></a>` : ''}
                </div>
              </div>
            </div>
          `;
        }

        const appTitle = (window.sys && window.sys.appManager)
          ? window.sys.appManager.getAppTitle('doc-viewer')
          : (effectiveCtx.t('apps.doc-viewer.title'));

        let activeEditorInstance = null;
        let isEditing = false;
        let isRawSourceMode = false;
        let currentRawText = '';

        const updateReaderDisplay = () => {
          const bodyEl = document.getElementById(`docWinTextBody-${cleanPathId}`);
          const mdToggleBtn = document.getElementById(`docMdViewToggleBtn-${cleanPathId}`);
          const htmlToggleBtn = document.getElementById(`docHtmlViewToggleBtn-${cleanPathId}`);
          const texToggleBtn = document.getElementById(`docTexViewToggleBtn-${cleanPathId}`);
          if (!bodyEl) return;

          // 1. Markdown Mode (Rich GFM, Math KaTeX, Prism Highlighting, Copy Buttons)
          if (isMd && !isRawSourceMode) {
            bodyEl.className = 'doc-text-body doc-markdown-render';
            bodyEl.style.padding = '';
            bodyEl.innerHTML = renderMarkdownHtml(currentRawText);
            if (mdToggleBtn) mdToggleBtn.textContent = '📄 Code Source';

            // Bind code block copy buttons
            bodyEl.querySelectorAll('.md-code-copy-btn').forEach(btn => {
              btn.onclick = (e) => {
                e.stopPropagation();
                const codeId = btn.dataset.codeId;
                const codeEl = document.getElementById(codeId);
                if (codeEl) {
                  navigator.clipboard.writeText(codeEl.textContent || '').then(() => {
                    const orig = btn.textContent;
                    btn.textContent = '✅ Copié !';
                    setTimeout(() => { btn.textContent = orig; }, 2000);
                  });
                }
              };
            });

            // Highlight syntax with Prism if loaded
            if (window.Prism && typeof window.Prism.highlightAllUnder === 'function') {
              try { window.Prism.highlightAllUnder(bodyEl); } catch (e) {}
            }
          }
          // 2. HTML Mode (Isolated Opaque-Origin Web Preview via srcdoc, never allow-same-origin)
          else if (isHtml && !isRawSourceMode) {
            bodyEl.className = 'doc-text-body';
            bodyEl.style.padding = '0';
            bodyEl.innerHTML = '';
            const frame = document.createElement('iframe');
            frame.className = 'doc-html-frame';
            frame.sandbox = 'allow-scripts';
            frame.title = file.name || 'HTML';
            frame.srcdoc = currentRawText || '';
            bodyEl.appendChild(frame);
            if (htmlToggleBtn) htmlToggleBtn.textContent = '📄 Code Source';
          }
          // 3. LaTeX Mode (Compiled TeX View via latex.js in High-Fidelity Paper Iframe)
          else if (isTex && !isRawSourceMode) {
            bodyEl.className = 'doc-text-body';
            bodyEl.style.padding = '0';
            bodyEl.style.overflow = 'hidden';
            bodyEl.innerHTML = `<div id="docLatexHost-${cleanPathId}" style="width:100%;height:100%;display:flex;flex-direction:column;background:var(--desk-bg, #f1f5f9);">
              <div id="docLatexLoading-${cleanPathId}" style="padding:2.5rem;text-align:center;color:var(--text-muted,#64748b);font-size:0.95rem;">
                ⏳ Compilation du document LaTeX via LaTeX.js...
              </div>
            </div>`;
            if (texToggleBtn) texToggleBtn.textContent = '📄 Code Source TeX';

            const compileTex = (latexjs) => {
              const host = document.getElementById(`docLatexHost-${cleanPathId}`);
              if (!host) return;

              try {
                if (latexjs && typeof latexjs.parse === 'function') {
                  const generator = new latexjs.HtmlGenerator({ hyphenate: false });
                  const parsed = latexjs.parse(currentRawText, { generator: generator });
                  const baseURL = "https://cdn.jsdelivr.net/npm/latex.js@0.12.4/dist/";
                  const doc = parsed.htmlDocument(baseURL);

                  // 1. Inject KaTeX CSS (SRI verified)
                  const katexLink = doc.createElement('link');
                  katexLink.rel = 'stylesheet';
                  katexLink.href = 'https://cdn.jsdelivr.net/npm/katex@0.16.8/dist/katex.min.css';
                  katexLink.integrity = 'sha384-GvrOXuhMATgEsSwCs4smul74iXGOixntILdUW9XmUC6+HX0sLNAK3q71HotJqlAn';
                  katexLink.crossOrigin = 'anonymous';
                  doc.head.appendChild(katexLink);

                  // 2. High-fidelity paper layout preserving LaTeX.js native CSS grid
                  const customStyle = doc.createElement('style');
                  customStyle.textContent = `
                    html {
                      background-color: #f1f5f9;
                      margin: 0;
                      padding: 0;
                      min-height: 100%;
                    }
                    body {
                      background-color: #ffffff !important;
                      color: #111827 !important;
                      max-width: 920px !important;
                      min-height: 100vh !important;
                      margin: 2rem auto !important;
                      box-shadow: 0 10px 40px rgba(0, 0, 0, 0.18), 0 2px 8px rgba(0, 0, 0, 0.08) !important;
                      border-radius: 2px !important;
                      box-sizing: border-box !important;
                    }
                    @media (max-width: 960px) {
                      html { background-color: #ffffff; }
                      body {
                        max-width: 100% !important;
                        margin: 0 !important;
                        box-shadow: none !important;
                        border-radius: 0 !important;
                      }
                    }
                  `;
                  doc.head.appendChild(customStyle);

                  const frame = document.createElement('iframe');
                  frame.className = 'doc-latex-frame';
                  frame.style.width = '100%';
                  frame.style.height = '100%';
                  frame.style.border = 'none';
                  frame.style.background = '#f1f5f9';
                  frame.title = file.name || 'LaTeX';
                  frame.sandbox = 'allow-scripts';

                  host.innerHTML = '';
                  host.appendChild(frame);
                  frame.srcdoc = '<!DOCTYPE html>\n' + doc.documentElement.outerHTML;
                } else {
                  host.innerHTML = `<div class="doc-markdown-render" style="padding:2rem;">` + renderMarkdownHtml(currentRawText) + `</div>`;
                }
              } catch (e) {
                console.warn('LaTeX.js parse error:', e);
                host.innerHTML = `
                  <div style="padding:2rem;max-width:900px;margin:0 auto;width:100%;box-sizing:border-box;">
                    <div style="color:#ef4444;background:rgba(239,68,68,0.12);border:1px solid rgba(239,68,68,0.3);border-left:4px solid #ef4444;border-radius:8px;padding:1.25rem 1.5rem;margin-bottom:1.5rem;font-family:sans-serif;">
                      <div style="font-weight:700;margin-bottom:0.4rem;display:flex;align-items:center;gap:8px;">
                        <span>⚠️</span> Diagnostic de compilation LaTeX.js
                      </div>
                      <div style="font-family:monospace;font-size:0.85rem;color:#fca5a5;word-break:break-word;">${effectiveCtx.escapeHtml(e.message)}</div>
                      <div style="margin-top:0.8rem;font-size:0.8rem;color:var(--text-muted,#94a3b8);">
                        Rendu de secours en mode mathématique universel (KaTeX) :
                      </div>
                    </div>
                    <div class="doc-markdown-render">${renderMarkdownHtml(currentRawText)}</div>
                  </div>`;
              }
            };

            if (window.latexjs && typeof window.latexjs.parse === 'function') {
              compileTex(window.latexjs);
            } else {
              loadLatexEngine().then(compileTex);
            }
          }
          // 4. Raw Code / Text Mode
          else {
            bodyEl.className = 'doc-text-body doc-code-render';
            bodyEl.style.padding = '';
            bodyEl.textContent = currentRawText;
            if (mdToggleBtn) mdToggleBtn.textContent = '👁️ Rendu Final';
            if (htmlToggleBtn) htmlToggleBtn.textContent = '🌐 Aperçu Web';
            if (texToggleBtn) texToggleBtn.textContent = '📜 Rendu LaTeX';
          }
        };

        let isWysiwygActive = false;
        let codeStudioBound = false;

        const setupCodeStudio = (textareaEl, gutterEl, posEl, countsEl, onDirty) => {
          const updateGutter = () => {
            if (!gutterEl) return;
            const lines = textareaEl.value.split('\n');
            const count = lines.length;
            let html = '';
            for (let i = 1; i <= count; i++) {
              html += `<div>${i}</div>`;
            }
            gutterEl.innerHTML = html;
          };

          const updateStatus = () => {
            const text = textareaEl.value;
            const selStart = textareaEl.selectionStart;
            const linesUpTo = text.substring(0, selStart).split('\n');
            const lineNum = linesUpTo.length;
            const colNum = linesUpTo[linesUpTo.length - 1].length + 1;
            const totalLines = text.split('\n').length;
            if (posEl) posEl.textContent = `Ligne ${lineNum}, Col ${colNum}`;
            if (countsEl) countsEl.textContent = `${totalLines} lignes • ${text.length} caractères`;
          };

          updateGutter();
          updateStatus();

          if (codeStudioBound) return;
          codeStudioBound = true;

          textareaEl.addEventListener('scroll', () => {
            if (gutterEl) gutterEl.scrollTop = textareaEl.scrollTop;
          });

          textareaEl.addEventListener('input', () => {
            updateGutter();
            updateStatus();
            if (onDirty) onDirty();
          });

          textareaEl.addEventListener('keyup', updateStatus);
          textareaEl.addEventListener('click', updateStatus);

          textareaEl.addEventListener('keydown', (e) => {
            if (e.key === 'Tab') {
              e.preventDefault();
              const start = textareaEl.selectionStart;
              const end = textareaEl.selectionEnd;
              const val = textareaEl.value;
              if (start === end) {
                textareaEl.value = val.substring(0, start) + '  ' + val.substring(end);
                textareaEl.selectionStart = textareaEl.selectionEnd = start + 2;
              } else {
                const before = val.substring(0, start);
                const sel = val.substring(start, end);
                const after = val.substring(end);
                const lines = sel.split('\n');
                if (e.shiftKey) {
                  const newLines = lines.map(l => l.startsWith('  ') ? l.slice(2) : (l.startsWith(' ') ? l.slice(1) : l));
                  textareaEl.value = before + newLines.join('\n') + after;
                } else {
                  const newLines = lines.map(l => '  ' + l);
                  textareaEl.value = before + newLines.join('\n') + after;
                }
                textareaEl.selectionStart = start;
                textareaEl.selectionEnd = start + (textareaEl.value.length - val.length);
              }
              updateGutter();
              updateStatus();
              if (onDirty) onDirty();
            } else if (e.key === 'Enter') {
              const start = textareaEl.selectionStart;
              const val = textareaEl.value;
              const lineStart = val.lastIndexOf('\n', start - 1) + 1;
              const currentLine = val.substring(lineStart, start);
              const matchIndent = currentLine.match(/^\s+/);
              if (matchIndent && matchIndent[0]) {
                e.preventDefault();
                const indent = matchIndent[0];
                textareaEl.value = val.substring(0, start) + '\n' + indent + val.substring(start);
                textareaEl.selectionStart = textareaEl.selectionEnd = start + 1 + indent.length;
                updateGutter();
                updateStatus();
                if (onDirty) onDirty();
              }
            }
          });
        };

        const insertTexMacro = (type) => {
          const textarea = document.getElementById(`docCodeTextarea-${cleanPathId}`);
          if (!textarea) return;
          const start = textarea.selectionStart;
          const end = textarea.selectionEnd;
          const val = textarea.value;
          const sel = val.substring(start, end);

          let before = '';
          let after = '';
          let defaultInside = '';

          switch (type) {
            case 'section':
              before = '\\section{';
              after = '}';
              defaultInside = 'Titre';
              break;
            case 'subsection':
              before = '\\subsection{';
              after = '}';
              defaultInside = 'Sous-titre';
              break;
            case 'textbf':
              before = '\\textbf{';
              after = '}';
              break;
            case 'textit':
              before = '\\textit{';
              after = '}';
              break;
            case 'math-block':
              before = '$$\n  ';
              after = '\n$$';
              break;
            case 'math-inline':
              before = '$';
              after = '$';
              break;
            case 'frac':
              before = '\\frac{';
              after = '}{b}';
              defaultInside = 'a';
              break;
            case 'env-itemize':
              before = '\\begin{itemize}\n  \\item ';
              after = '\n\\end{itemize}';
              break;
            case 'env-enumerate':
              before = '\\begin{enumerate}\n  \\item ';
              after = '\n\\end{enumerate}';
              break;
            case 'item':
              before = '\\item ';
              after = '';
              break;
            case 'comment':
              before = '% ';
              after = '';
              break;
            default:
              before = `\\${type}{`;
              after = '}';
          }

          const content = sel || defaultInside;
          const replacement = before + content + after;
          textarea.value = val.substring(0, start) + replacement + val.substring(end);
          textarea.selectionStart = start + before.length;
          textarea.selectionEnd = start + before.length + content.length;
          textarea.focus();
          textarea.dispatchEvent(new Event('input'));
        };

        // Function to perform file saving
        const saveDocument = async () => {
          let newContent = '';
          const textarea = document.getElementById(`docCodeTextarea-${cleanPathId}`);
          if (isWysiwygActive && activeEditorInstance && typeof activeEditorInstance.getMarkdown === 'function') {
            newContent = activeEditorInstance.getMarkdown();
          } else if (textarea) {
            newContent = textarea.value;
          } else if (activeEditorInstance && typeof activeEditorInstance.getMarkdown === 'function') {
            newContent = activeEditorInstance.getMarkdown();
          } else {
            newContent = currentRawText;
          }

          const badge = document.getElementById(`docEditorStatusBadge-${cleanPathId}`);
          const saveBtn = document.getElementById(`docSaveBtn-${cleanPathId}`);

          if (badge) {
            badge.className = 'doc-status-badge dirty';
            badge.textContent = '⏳ Enregistrement...';
          }
          if (saveBtn) saveBtn.disabled = true;

          try {
            const json = (window.sys && window.sys.e2ee && typeof window.sys.e2ee.saveEncryptedTextFile === 'function'
                && window.sys.e2ee.isE2eeActive() && window.sys.e2ee.isUserSpacePath(file.path))
              ? await window.sys.e2ee.saveEncryptedTextFile(file.path, newContent)
              : await window.sys.api.fs.saveTextFile(file.path, newContent);
            if (saveBtn) saveBtn.disabled = false;

            if (json.success) {
              currentRawText = newContent;
              file.file_url = file.file_url.replace(/([?&])t=\d+/, '') + (file.file_url.includes('?') ? '&' : '?') + 't=' + Date.now();
              if (badge) {
                badge.className = 'doc-status-badge saved';
                badge.textContent = '● Enregistré';
              }
              updateReaderDisplay();
              showNotification(json.message || 'Document enregistré avec succès !', 'success');
            } else {
              if (badge) {
                badge.className = 'doc-status-badge dirty';
                badge.textContent = '⚠️ Échec enregistrement';
              }
              showNotification('⚠️ ' + (json.error || 'Erreur lors de la sauvegarde.'), 'error');
            }
          } catch (err) {
            if (saveBtn) saveBtn.disabled = false;
            if (badge) {
              badge.className = 'doc-status-badge dirty';
              badge.textContent = '⚠️ Erreur réseau';
            }
            showNotification('⚠️ Erreur réseau : ' + err.message, 'error');
          }
        };

        // Function to toggle between Reader and Editor View
        const toggleEditor = async (forceState) => {
          if (!canEdit) return;
          const nextState = (forceState !== undefined) ? forceState : !isEditing;

          // Phase H (Lot 4): Collaborative Soft-Lock check when entering Edit mode
          if (nextState && !isEditing && file && file.path && window.sys && window.sys.presence && typeof window.sys.presence.checkAndAcquire === 'function') {
            const lockRes = await window.sys.presence.checkAndAcquire(file.path, { appId: 'doc-viewer' });
            if (lockRes && (lockRes.mode === 'readonly' || lockRes.mode === 'cancel')) {
              return;
            }
            if (lockRes && lockRes.mode === 'duplicate' && lockRes.duplicatedPath) {
              if (window.sys && typeof window.sys.openFile === 'function') {
                window.sys.openFile({
                  path: lockRes.duplicatedPath,
                  name: lockRes.duplicatedPath.split('/').pop(),
                  category: 'doc'
                });
              }
              return;
            }
          } else if (!nextState && isEditing && file && file.path && window.sys && window.sys.presence && typeof window.sys.presence.release === 'function') {
            window.sys.presence.release(file.path);
          }

          isEditing = nextState;

          const readerToolbar = document.getElementById(`docReaderToolbar-${cleanPathId}`);
          const textContainer = document.getElementById(`docWinTextContainer-${cleanPathId}`);
          const editorView = document.getElementById(`docEditorView-${cleanPathId}`);
          const textarea = document.getElementById(`docCodeTextarea-${cleanPathId}`);
          const gutterEl = document.getElementById(`docCodeGutter-${cleanPathId}`);
          const posEl = document.getElementById(`docCodePos-${cleanPathId}`);
          const countsEl = document.getElementById(`docCodeCounts-${cleanPathId}`);
          const badge = document.getElementById(`docEditorStatusBadge-${cleanPathId}`);

          if (readerToolbar) readerToolbar.style.display = isEditing ? 'none' : 'flex';
          if (textContainer) textContainer.style.display = isEditing ? 'none' : 'flex';
          if (editorView) editorView.style.display = isEditing ? 'flex' : 'none';

          if (isEditing) {
            if (textarea) {
              textarea.value = currentRawText;
              setupCodeStudio(textarea, gutterEl, posEl, countsEl, () => {
                if (badge) {
                  badge.className = 'doc-status-badge dirty';
                  badge.textContent = '● Non sauvegardé';
                }
              });
              setTimeout(() => { textarea.focus(); }, 50);
            }
          } else {
            // Returning to reader mode: sync text and refresh rendered preview
            if (textarea && !isWysiwygActive) {
              currentRawText = textarea.value;
            } else if (activeEditorInstance && isWysiwygActive) {
              currentRawText = activeEditorInstance.getMarkdown();
            }
            updateReaderDisplay();
          }
        };

        const win = window.WindowManager.createWindow({
          id: winId,
          appId: 'doc-viewer',
          appName: appTitle,
          fileName: file.name,
          title: `${appTitle} : ${file.name}`,
          icon: isMd ? '📖' : '📄',
          width: (typeof options.width === 'number') ? options.width : defaultW,
          height: (typeof options.height === 'number') ? options.height : defaultH,
          x: (typeof options.x === 'number') ? options.x : undefined,
          y: (typeof options.y === 'number') ? options.y : undefined,
          content: bodyHtml,
          onFocus: () => {
            if (window.MenuBarManager) {
              window.MenuBarManager.registerAppMenu('doc-viewer', (container) => {
                const menuSafeUrl = effectiveCtx.escapeHtml(DocViewerPlugin.sanitizeSafeFileUrl(file.file_url || '') || '#');
                container.innerHTML = `
                  <div class="app-menu-left">
                    <span class="app-menu-pill active" style="font-weight:600;">${isMd ? '📖' : '📄'} ${effectiveCtx.escapeHtml(file.name)}</span>
                    <a href="${menuSafeUrl}" target="_blank" rel="noopener noreferrer" class="app-menu-pill" style="text-decoration:none;">↗ ${effectiveCtx.escapeHtml(effectiveCtx.t('viewer.open_new_tab'))}</a>
                    ${canEdit ? `<button type="button" class="app-menu-pill" id="menuDocEditBtn" style="background:var(--accent-primary,#6366f1);color:#fff;">✏️ ${effectiveCtx.escapeHtml(effectiveCtx.t('doc_editor.edit_btn'))}</button>` : ''}
                    ${canDownloadItem ? `<a href="${menuSafeUrl}" download="${effectiveCtx.escapeHtml(file.name)}" class="app-menu-pill" style="text-decoration:none;">📥 ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.download'))}</a>` : ''}
                    <button type="button" class="app-menu-pill" id="menuDocInfoBtn">ℹ️ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.metadata_btn'))}</button>
                  </div>
                  <div class="app-menu-right">
                    <button type="button" class="app-menu-pill" id="menuDocFsBtn">⛶ ${effectiveCtx.escapeHtml(effectiveCtx.t('lightbox.fullscreen'))}</button>
                  </div>
                `;
                const info = container.querySelector('#menuDocInfoBtn');
                const fs = container.querySelector('#menuDocFsBtn');
                const menuEdit = container.querySelector('#menuDocEditBtn');

                if (info) info.onclick = () => { if (window.sys && window.sys.showMetadata) window.sys.showMetadata(file); };
                if (fs) fs.onclick = () => { if (window.WindowManager) window.WindowManager.toggleMaximize(winId); };
                if (menuEdit) menuEdit.onclick = () => toggleEditor();
              });
              window.MenuBarManager.setActiveApp('doc-viewer');
            }
          },
          onClose: () => {
            if (isEditing && file && file.path && window.sys && window.sys.presence && typeof window.sys.presence.release === 'function') {
              window.sys.presence.release(file.path);
            }
            DocViewerPlugin.instances.delete(winId);
          }
        });

        DocViewerPlugin.instances.set(winId, {
          winId,
          cleanPathId,
          file,
          isPdf,
          isMd,
          isText,
          currentPage: 1,
          toggleEditor: (forceState) => toggleEditor(forceState),
          isEditing: () => Boolean(isEditing),
          getContent: () => {
            const textarea = document.getElementById(`docCodeTextarea-${cleanPathId}`);
            if (isEditing && isWysiwygActive && activeEditorInstance && typeof activeEditorInstance.getMarkdown === 'function') {
              return String(activeEditorInstance.getMarkdown() || '');
            }
            if (isEditing && textarea) {
              return String(textarea.value || '');
            }
            if (typeof currentRawText === 'string' && currentRawText.length > 0) {
              return currentRawText;
            }
            const container = document.getElementById(`docWinTextBody-${cleanPathId}`) || document.getElementById(`docWinTextContainer-${cleanPathId}`);
            return container ? String(container.innerText || container.textContent || '') : '';
          },
          applyAgentEdit: async (mode, text, findStr) => {
            if (!isText && !isMd) {
              return { success: false, rejected: true, error: 'Current document is binary/PDF and cannot be edited as text.' };
            }
            if (!isEditing) {
              await toggleEditor(true);
              if (!isEditing) {
                return { success: false, rejected: true, locked: true, error: 'Unable to enter edit mode (document opened read-only or soft-locked by another user).' };
              }
            }
            const textarea = document.getElementById(`docCodeTextarea-${cleanPathId}`);
            let cur = '';
            if (isWysiwygActive && activeEditorInstance && typeof activeEditorInstance.getMarkdown === 'function') {
              cur = String(activeEditorInstance.getMarkdown() || '');
            } else if (textarea) {
              cur = String(textarea.value || '');
            } else {
              cur = String(currentRawText || '');
            }
            let next = cur;
            const insertText = String(text == null ? '' : text);
            if (mode === 'append') {
              next = cur + (cur.length > 0 && !cur.endsWith('\n') ? '\n' : '') + insertText;
            } else if (mode === 'prepend') {
              next = insertText + (insertText.length > 0 && !insertText.endsWith('\n') ? '\n' : '') + cur;
            } else if (mode === 'replace_match') {
              const target = String(findStr || '');
              if (!target || cur.indexOf(target) === -1) {
                return { success: false, rejected: true, error: `Text to replace not found in document.` };
              }
              next = cur.replace(target, insertText);
            } else if (mode === 'replace_all') {
              next = insertText;
            } else {
              return { success: false, rejected: true, error: `Invalid edit mode '${mode}'. Use append, prepend, replace_match, or replace_all.` };
            }
            currentRawText = next;
            if (isWysiwygActive && activeEditorInstance && typeof activeEditorInstance.setMarkdown === 'function') {
              activeEditorInstance.setMarkdown(next);
            }
            if (textarea) {
              textarea.value = next;
              textarea.dispatchEvent(new Event('input'));
            }
            if (typeof updateReaderDisplay === 'function' && !isEditing) {
              updateReaderDisplay();
            }
            return { success: true, char_count: next.length, line_count: next.split('\n').length };
          },
          saveDocument: async () => {
            if (!isText && !isMd) {
              return { success: false, rejected: true, error: 'Current document is not editable.' };
            }
            await saveDocument();
            return { success: true, file_path: file ? file.path : '' };
          },
          showCompanionBanner: (msg) => {
            const cleanMsg = String(msg || '').trim();
            if (!cleanMsg) return;
            const host = (win && win.element ? win.element.querySelector('.window-content') : null)
              || document.getElementById(`docWinTextContainer-${cleanPathId}`);
            if (!host) return;
            let bar = host.querySelector('.doc-companion-banner');
            if (!bar) {
              bar = document.createElement('div');
              bar.className = 'doc-companion-banner';
              bar.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 12px;font-size:0.78rem;background:rgba(99,102,241,0.14);border-bottom:1px solid rgba(99,102,241,0.35);color:var(--text-main,#f8fafc);';
              host.insertBefore(bar, host.firstChild);
            }
            bar.innerHTML = '';
            const span = document.createElement('span');
            span.textContent = `✨ ${cleanMsg}`;
            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.textContent = '✕';
            closeBtn.style.cssText = 'background:transparent;border:none;color:inherit;cursor:pointer;font-size:0.78rem;opacity:0.75;';
            closeBtn.onclick = () => bar.remove();
            bar.appendChild(span);
            bar.appendChild(closeBtn);
          },
          getContainer: () => document.getElementById(`docWinTextBody-${cleanPathId}`) || document.getElementById(`docWinTextContainer-${cleanPathId}`),
          getPdfEmbed: () => document.getElementById(`docPdfEmbed-${cleanPathId}`) || (win.element ? win.element.querySelector('object, iframe') : null)
        });

        // Bind in-window info & action buttons
        setTimeout(() => {
          const pdfInfo = document.getElementById(`docPdfInfoBtn-${cleanPathId}`);
          const textInfo = document.getElementById(`docTextInfoBtn-${cleanPathId}`);
          const cardInfo = document.getElementById(`docCardInfoBtn-${cleanPathId}`);
          const editBtn = document.getElementById(`docEditToggleBtn-${cleanPathId}`);
          const closeEditBtn = document.getElementById(`docCloseEditBtn-${cleanPathId}`);
          const saveBtn = document.getElementById(`docSaveBtn-${cleanPathId}`);
          const mdToggleBtn = document.getElementById(`docMdViewToggleBtn-${cleanPathId}`);
          const htmlToggleBtn = document.getElementById(`docHtmlViewToggleBtn-${cleanPathId}`);
          const texToggleBtn = document.getElementById(`docTexViewToggleBtn-${cleanPathId}`);

          const onInfo = () => { if (window.sys && window.sys.showMetadata) window.sys.showMetadata(file); };
          if (pdfInfo) pdfInfo.onclick = onInfo;
          if (textInfo) textInfo.onclick = onInfo;
          if (cardInfo) cardInfo.onclick = onInfo;
          if (editBtn) editBtn.onclick = () => toggleEditor(true);
          if (closeEditBtn) closeEditBtn.onclick = () => toggleEditor(false);
          if (saveBtn) saveBtn.onclick = () => saveDocument();

          if (mdToggleBtn) {
            mdToggleBtn.onclick = () => {
              isRawSourceMode = !isRawSourceMode;
              updateReaderDisplay();
            };
          }
          if (htmlToggleBtn) {
            htmlToggleBtn.onclick = () => {
              isRawSourceMode = !isRawSourceMode;
              updateReaderDisplay();
            };
          }
          if (texToggleBtn) {
            texToggleBtn.onclick = () => {
              isRawSourceMode = !isRawSourceMode;
              updateReaderDisplay();
            };
          }

          const texToolbar = document.getElementById(`docTexToolbar-${cleanPathId}`);
          if (texToolbar) {
            texToolbar.querySelectorAll('.doc-tex-pill').forEach(btn => {
              btn.onclick = () => insertTexMacro(btn.dataset.texMacro);
            });
          }

          const wysiwygBtn = document.getElementById(`docToggleWysiwygBtn-${cleanPathId}`);
          if (wysiwygBtn) {
            wysiwygBtn.onclick = async () => {
              isWysiwygActive = !isWysiwygActive;
              wysiwygBtn.textContent = isWysiwygActive ? '📄 Mode Code' : '✨ WYSIWYG';
              const codeStudio = document.getElementById(`docCodeStudio-${cleanPathId}`);
              const hostEl = document.getElementById(`docEditorHost-${cleanPathId}`);
              const textarea = document.getElementById(`docCodeTextarea-${cleanPathId}`);
              if (isWysiwygActive) {
                if (codeStudio) codeStudio.style.display = 'none';
                if (hostEl) hostEl.style.display = 'block';
                if (textarea) currentRawText = textarea.value;
                if (!activeEditorInstance && hostEl) {
                  showNotification('Chargement de l\'éditeur WYSIWYG...', 'info');
                  try {
                    const Editor = await loadToastUiEditor();
                    activeEditorInstance = new Editor({
                      el: hostEl,
                      height: '100%',
                      initialEditType: 'wysiwyg',
                      previewStyle: 'tab',
                      initialValue: currentRawText,
                      theme: 'dark',
                      usageStatistics: false
                    });
                    activeEditorInstance.on('change', () => {
                      const badge = document.getElementById(`docEditorStatusBadge-${cleanPathId}`);
                      if (badge) {
                        badge.className = 'doc-status-badge dirty';
                        badge.textContent = '● Non sauvegardé';
                      }
                    });
                  } catch (e) {
                    console.error('Failed to init Toast UI Editor:', e);
                    showNotification('⚠️ Erreur éditeur : ' + e.message, 'error');
                  }
                } else if (activeEditorInstance) {
                  activeEditorInstance.setMarkdown(currentRawText);
                }
              } else {
                if (activeEditorInstance) currentRawText = activeEditorInstance.getMarkdown();
                if (hostEl) hostEl.style.display = 'none';
                if (codeStudio) codeStudio.style.display = 'flex';
                if (textarea) {
                  textarea.value = currentRawText;
                  textarea.dispatchEvent(new Event('input'));
                  textarea.focus();
                }
              }
            };
          }
        }, 50);

        // Shortcut I (info) & Ctrl+S (save)
        const keyHandler = (e) => {
          if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) {
            if (win.element && win.element.classList.contains('active') && isEditing) {
              e.preventDefault();
              saveDocument();
              return;
            }
          }

          if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || isEditing) return;
          if (e.key === 'i' || e.key === 'I') {
            if (win.element && win.element.classList.contains('active')) {
              if (window.sys && window.sys.showMetadata) window.sys.showMetadata(file);
            }
          }
        };
        window.addEventListener('keydown', keyHandler);

        // Phase J Lot 1.5: Transparently decrypt E2EE PDFs in RAM for user spaces
        if (ext === 'pdf' && validatedFileUrl && window.sys && window.sys.e2ee && typeof window.sys.e2ee.resolveFileObjectUrl === 'function'
            && window.sys.e2ee.isUserSpacePath(file.path)) {
          const pdfRawUrl = validatedFileUrl + (validatedFileUrl.includes('?') ? '&' : '?') + 'v=' + (file.mtime || Date.now());
          window.sys.e2ee.resolveFileObjectUrl(pdfRawUrl, file.path, 'application/pdf').then((resolvedPdfUrl) => {
            if (!resolvedPdfUrl || resolvedPdfUrl === pdfRawUrl || !win.element) return;
            const ifr = win.element.querySelector('iframe.doc-pdf-iframe');
            if (ifr) ifr.setAttribute('src', resolvedPdfUrl);
            win.element.querySelectorAll('a[download], a[target="_blank"]').forEach((a) => {
              a.setAttribute('href', resolvedPdfUrl);
            });
          }).catch(() => {});
        }

        // Load Text / Markdown / HTML / LaTeX Asynchronously
        if (isText) {
          try {
            if (!validatedFileUrl) {
              throw new Error('Invalid or unsafe document URL.');
            }
            const fetchUrl = validatedFileUrl + (validatedFileUrl.includes('?') ? '&' : '?') + 't=' + Date.now();
            const text = (window.sys && window.sys.e2ee && typeof window.sys.e2ee.fetchDecryptedText === 'function' && window.sys.e2ee.isUserSpacePath(file.path))
              ? await window.sys.e2ee.fetchDecryptedText(fetchUrl, file.path)
              : await window.sys.api.getText(fetchUrl, { cache: 'no-store' });
            currentRawText = text;
            updateReaderDisplay();

            if (isMd) {
              loadMarkdownEngines().then(() => {
                if (isMd && !isRawSourceMode) updateReaderDisplay();
              });
            } else if (isTex) {
              loadLatexEngine().then(() => {
                if (isTex && !isRawSourceMode) updateReaderDisplay();
              });
            }

            const copyBtn = document.getElementById(`docWinCopyBtn-${cleanPathId}`);
            if (copyBtn) {
              copyBtn.onclick = () => {
                navigator.clipboard.writeText(currentRawText).then(() => {
                  copyBtn.textContent = '✓ Copié !';
                  setTimeout(() => { copyBtn.textContent = '📋 Copier'; }, 2000);
                });
              };
            }
          } catch (err) {
            const bodyEl = document.getElementById(`docWinTextBody-${cleanPathId}`);
            if (bodyEl) bodyEl.textContent = `Erreur lors de la lecture du fichier : ${err.message}`;
          }
        }

        return true;
      }

      // 2. Legacy Lightbox Fallback Mode
      if (!effectiveCtx.el) return false;
      effectiveCtx.state.lightboxIndex = index;
      effectiveCtx.el.lightboxTitle.textContent = `Lecteur de Documents : ${file.name}`;
      effectiveCtx.el.lightboxContent.innerHTML = `<div style="padding:2rem;text-align:center;">${effectiveCtx.escapeHtml(file.name)}</div>`;
      effectiveCtx.el.lightbox.classList.add('open');
      return true;
    },

    getActiveInstance(winId = null) {
      if (winId && this.instances.has(winId)) return this.instances.get(winId);
      const values = Array.from(this.instances.values());
      return values.length > 0 ? values[values.length - 1] : null;
    },

    scrollTo(params = {}, winId = null) {
      const inst = this.getActiveInstance(winId);
      if (!inst) return false;

      const target = params.page != null ? params.page : (params.highlight || params.selector || '1');
      const pageNum = parseInt(target, 10);

      if (inst.isPdf) {
        const embed = inst.getPdfEmbed();
        if (embed && !isNaN(pageNum) && pageNum > 0) {
          const safeBase = DocViewerPlugin.sanitizeSafeFileUrl((inst.file && inst.file.file_url) || '');
          if (!safeBase) return false;
          inst.currentPage = pageNum;
          const baseUrl = safeBase.split('#')[0];
          embed.src = `${baseUrl}#page=${pageNum}`;
          return true;
        }
      }

      const container = inst.getContainer();
      if (container) {
        if (typeof target === 'string' && (target.startsWith('#') || target.startsWith('.'))) {
          try {
            const el = container.querySelector(target);
            if (el) {
              el.scrollIntoView({ behavior: 'smooth', block: 'center' });
              el.style.transition = 'background 0.3s ease';
              el.style.background = 'rgba(99, 102, 241, 0.25)';
              setTimeout(() => { el.style.background = ''; }, 2200);
              return true;
            }
          } catch (e) {}
        }

        if (!isNaN(pageNum) && pageNum > 0) {
          inst.currentPage = pageNum;
          const scrollPos = (pageNum - 1) * container.clientHeight * 0.9;
          container.scrollTo({ top: scrollPos, behavior: 'smooth' });
          return true;
        }
      }
      return false;
    },

    searchText(params = {}, winId = null) {
      const query = params.string || params.query || params.text || '';
      if (!query) return false;
      const inst = this.getActiveInstance(winId);
      if (!inst) return false;
      const container = inst.getContainer();
      if (!container) return false;

      container.querySelectorAll('.doc-search-match').forEach(el => {
        const parent = el.parentNode;
        if (parent) {
          parent.replaceChild(document.createTextNode(el.textContent), el);
          parent.normalize();
        }
      });

      const shouldScroll = params.scrollto !== false && params.scrollto !== 'false' && params.scrollTo !== false;
      const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT, null, false);
      let node;
      let firstMatchSpan = null;
      const escaped = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      const regex = new RegExp(`(${escaped})`, 'gi');

      while ((node = walker.nextNode())) {
        const match = regex.exec(node.nodeValue);
        if (match) {
          const span = document.createElement('span');
          span.className = 'doc-search-match';
          span.style.background = 'rgba(234, 179, 8, 0.55)';
          span.style.color = '#fff';
          span.style.borderRadius = '3px';
          span.style.padding = '0 2px';
          span.style.boxShadow = '0 0 8px rgba(234, 179, 8, 0.8)';
          span.style.transition = 'all 0.3s ease';

          const splitText = node.splitText(match.index);
          splitText.splitText(match[0].length);
          span.textContent = splitText.nodeValue;
          splitText.parentNode.replaceChild(span, splitText);

          if (!firstMatchSpan) firstMatchSpan = span;
          break;
        }
      }

      if (firstMatchSpan && shouldScroll) {
        firstMatchSpan.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => {
          firstMatchSpan.style.background = 'rgba(99, 102, 241, 0.35)';
          firstMatchSpan.style.boxShadow = 'none';
        }, 2500);
        return true;
      }
      return !!firstMatchSpan;
    },

    nextPage(params = {}, winId = null) {
      const inst = this.getActiveInstance(winId);
      if (!inst) return false;
      if (inst.isPdf) {
        return this.scrollTo({ page: (inst.currentPage || 1) + 1 }, winId);
      }
      const container = inst.getContainer();
      if (container) {
        container.scrollBy({ top: container.clientHeight * 0.85, behavior: 'smooth' });
        inst.currentPage = (inst.currentPage || 1) + 1;
        return true;
      }
      return false;
    },

    prevPage(params = {}, winId = null) {
      const inst = this.getActiveInstance(winId);
      if (!inst) return false;
      if (inst.isPdf) {
        return this.scrollTo({ page: Math.max(1, (inst.currentPage || 1) - 1) }, winId);
      }
      const container = inst.getContainer();
      if (container) {
        container.scrollBy({ top: -container.clientHeight * 0.85, behavior: 'smooth' });
        inst.currentPage = Math.max(1, (inst.currentPage || 1) - 1);
        return true;
      }
      return false;
    },

    setTheme(params = {}, winId = null) {
      const theme = params.theme || 'dark';
      const inst = this.getActiveInstance(winId);
      if (!inst) return false;
      const container = inst.getContainer();
      if (container) {
        if (theme === 'light') {
          container.style.background = '#f8fafc';
          container.style.color = '#0f172a';
        } else if (theme === 'sepia') {
          container.style.background = '#fbf0d9';
          container.style.color = '#433422';
        } else {
          container.style.background = '';
          container.style.color = '';
        }
        return true;
      }
      return false;
    },

    handleCommand(command, params = {}, winId = null) {
      switch (command) {
        case 'nextPage':
          return this.nextPage(params, winId);
        case 'prevPage':
          return this.prevPage(params, winId);
        case 'scrollTo':
        case 'scroll':
          return this.scrollTo(params, winId);
        case 'searchText':
          return this.searchText(params, winId);
        case 'setTheme':
          return this.setTheme(params, winId);
        case 'toggleEdit': {
          const inst = this.getActiveInstance(winId);
          if (inst && typeof inst.toggleEditor === 'function') {
            inst.toggleEditor();
            return true;
          }
          return false;
        }
      }
      return false;
    },

    // -------------------------------------------------------------------------
    // UNIVERSAL AI AGENT CONTRACT (Phase E — Lot 4)
    // -------------------------------------------------------------------------
    isWindowOpen() {
      return Boolean(this.instances && this.instances.size > 0);
    },

    getAgentContext() {
      const winId = arguments.length > 0 ? arguments[0] : null;
      const inst = this.getActiveInstance(winId);
      if (!inst) return null;
      const content = typeof inst.getContent === 'function' ? inst.getContent() : '';
      const lines = content ? content.split('\n') : [];
      const headings = [];
      if (inst.isMd && lines.length > 0) {
        lines.forEach((ln, idx) => {
          const m = /^(#{1,4})\s+(.+)$/.exec(ln.trim());
          if (m && headings.length < 20) {
            headings.push({ line: idx + 1, level: m[1].length, text: m[2].trim().slice(0, 80) });
          }
        });
      }
      return {
        window_id: inst.winId || null,
        file_name: inst.file ? inst.file.name : '',
        file_path: inst.file ? inst.file.path : '',
        is_pdf: Boolean(inst.isPdf),
        is_markdown: Boolean(inst.isMd),
        is_editable: Boolean(inst.isText || inst.isMd),
        is_editing: typeof inst.isEditing === 'function' ? inst.isEditing() : false,
        current_page: inst.currentPage || 1,
        total_pages: inst.totalPages || null,
        char_count: content.length,
        line_count: lines.length,
        headings,
        excerpt: content.slice(0, 600)
      };
    },

    getAgentTools() {
      return [
        {
          name: 'get_content',
          description: 'Reads a bounded slice of text/Markdown content (plus Markdown outline headings) from the open Document Viewer window.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              start_line: { type: 'integer', description: '1-based starting line number (default 1)' },
              max_lines: { type: 'integer', description: 'Maximum lines to return (default 120, max 300)' }
            }
          }
        },
        {
          name: 'search_text',
          description: 'Searches and highlights matching text inside the currently open Document Viewer window.',
          risk: 'read',
          parameters: {
            type: 'object',
            properties: {
              query: { type: 'string', description: 'Text string to search and highlight' },
              commentary: { type: 'string', description: 'Optional short note shown in a banner inside Document Viewer' }
            },
            required: ['query']
          }
        },
        {
          name: 'navigate',
          description: 'Navigates pages (next, prev, or specific page number) or changes the reading theme (dark, light, sepia) in Document Viewer.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              action: { type: 'string', description: 'Navigation action: next, prev, or goto' },
              page: { type: 'number', description: 'Target page number when action is goto' },
              theme: { type: 'string', description: 'Optional reading theme: dark, light, or sepia' },
              commentary: { type: 'string', description: 'Optional short note shown in a banner inside Document Viewer' }
            }
          }
        },
        {
          name: 'edit_text',
          description: 'Edits the open text/Markdown document buffer inside Document Viewer (respects collaborative Soft-Lock). Does not overwrite disk until save_document is approved.',
          risk: 'mutate_app',
          parameters: {
            type: 'object',
            properties: {
              mode: { type: 'string', enum: ['append', 'prepend', 'replace_match', 'replace_all'], description: 'Edit operation mode' },
              text: { type: 'string', description: 'Text or Markdown to insert/replace with' },
              find: { type: 'string', description: 'Exact substring to replace when mode is replace_match' },
              commentary: { type: 'string', description: 'Optional short explanation shown inside Document Viewer' }
            },
            required: ['mode', 'text']
          }
        },
        {
          name: 'save_document',
          description: 'Saves the currently edited Document Viewer buffer back to VFS (triggers Time Machine snapshot & Soft-Lock safety).',
          risk: 'mutate_fs',
          parameters: {
            type: 'object',
            properties: {
              commentary: { type: 'string', description: 'Optional short confirmation note shown inside Document Viewer' }
            }
          }
        }
      ];
    },

    async executeAgentTool(name, args = {}, ctx = {}) {
      const targetWinId = (args && args.window_id) || (ctx && ctx.windowId) || null;
      const inst = this.getActiveInstance(targetWinId);
      if (!inst) return { success: false, error: 'No open Document Viewer window.' };

      const showNote = () => {
        if (args && args.commentary && typeof inst.showCompanionBanner === 'function') {
          inst.showCompanionBanner(args.commentary);
        }
      };

      if (name === 'get_content') {
        const full = typeof inst.getContent === 'function' ? inst.getContent() : '';
        const allLines = full ? full.split('\n') : [];
        const startLine = Math.max(1, parseInt(args.start_line, 10) || 1);
        const maxLines = Math.max(1, Math.min(300, parseInt(args.max_lines, 10) || 120));
        const slice = allLines.slice(startLine - 1, startLine - 1 + maxLines).join('\n').slice(0, 8000);
        return {
          success: true,
          file_path: inst.file ? inst.file.path : '',
          start_line: startLine,
          returned_lines: slice ? slice.split('\n').length : 0,
          total_lines: allLines.length,
          truncated: (startLine - 1 + maxLines) < allLines.length || full.length > 8000,
          content: slice
        };
      }

      if (name === 'search_text') {
        const query = String(args.query || '').trim();
        if (!query) return { success: false, rejected: true, error: 'Search query is required.' };
        const found = this.searchText({ query }, targetWinId);
        showNote();
        return { success: true, query, found: Boolean(found) };
      }

      if (name === 'navigate') {
        const act = String(args.action || '').toLowerCase();
        if (act === 'next') this.nextPage({}, targetWinId);
        else if (act === 'prev') this.prevPage({}, targetWinId);
        else if (act === 'goto' && Number.isFinite(Number(args.page))) this.scrollTo({ page: Number(args.page) }, targetWinId);
        if (args.theme && ['dark', 'light', 'sepia'].includes(String(args.theme).toLowerCase())) {
          this.setTheme({ theme: String(args.theme).toLowerCase() }, targetWinId);
        }
        showNote();
        return { success: true, current_page: inst.currentPage || 1, theme: args.theme || undefined };
      }

      if (name === 'edit_text') {
        if (typeof inst.applyAgentEdit !== 'function') {
          return { success: false, rejected: true, error: 'Document editor unavailable on this window.' };
        }
        const res = await inst.applyAgentEdit(String(args.mode || 'append'), args.text, args.find);
        if (res && res.success) showNote();
        return res;
      }

      if (name === 'save_document') {
        if (typeof inst.saveDocument !== 'function') {
          return { success: false, rejected: true, error: 'Document save unavailable on this window.' };
        }
        const res = await inst.saveDocument();
        if (res && res.success) showNote();
        return res;
      }

      return { success: false, error: `Unknown doc-viewer tool '${name}'.` };
    }
  };

  window.DocViewerApp = DocViewerPlugin;
  window.docViewerApp = DocViewerPlugin;

  if (window.MediaViewerRegistry) {
    window.MediaViewerRegistry.register(DocViewerPlugin);
  }

  if (window.sys && window.sys.appManager) {
    window.sys.appManager.registerInstance('doc-viewer', DocViewerPlugin);
  }
})(window);
