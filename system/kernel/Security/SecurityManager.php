<?php
namespace Atelier\Kernel\Security;

use Atelier\Kernel\Auth\AuthManager;

/**
 * Kernel Security Manager
 * Manages admin authentication, secure session handling, and access permissions.
 */
class SecurityManager {

    public static function ensureSessionStarted(?string $session_save_path = null): void {
        AuthManager::ensureSessionStarted($session_save_path);
    }

    public static function isAdminLoggedIn(): bool {
        return AuthManager::isAdminLoggedIn();
    }

    public static function setAdminLoggedIn(bool $state): void {
        AuthManager::ensureSessionStarted();
        if ($state) {
            $_SESSION['atelier_admin_logged'] = true;
            $_SESSION['is_admin'] = true;
        } else {
            unset($_SESSION['atelier_admin_logged']);
            unset($_SESSION['is_admin']);
        }
    }

    public static function getAdminPasswordHash(string $base_dir = '', string $legacy_hash = ''): string {
        return AuthManager::getPasswordHash($legacy_hash, $base_dir);
    }

    public static function updateAdminPasswordHash(string $new_password, string $base_dir = ''): bool {
        return AuthManager::updatePasswordHash($new_password, $base_dir);
    }

    public static function getCsrfToken(): string {
        return CsrfManager::getToken();
    }

    public static function verifyCsrfToken(?string $token): bool {
        return CsrfManager::verifyToken($token);
    }


    /**
     * @param mixed $mixed
     * @return mixed
     */
    public static function sanitizeUtf8($mixed) {
        if (is_array($mixed)) {
            $cleaned = [];
            foreach ($mixed as $k => $v) {
                $clean_key = is_string($k) ? mb_convert_encoding($k, 'UTF-8', 'UTF-8') : $k;
                $cleaned[$clean_key] = self::sanitizeUtf8($v);
            }
            return $cleaned;
        }
        if (is_string($mixed)) {
            return mb_convert_encoding($mixed, 'UTF-8', 'UTF-8');
        }
        return $mixed;
    }

    /** Maximum allowed SVG payload size (10 MiB) to bound XML DOM memory usage. */
    public const MAX_SVG_BYTES = 10485760;

    /** Maximum allowed DOM element count inside a single SVG document. */
    private const MAX_SVG_NODES = 50000;

    /**
     * Strict static SVG element allowlist (lowercase local names).
     * Explicitly excludes: script, style, iframe, object, embed, foreignObject, applet,
     * audio, video, meta, link, base, animate, set, animateMotion, animateTransform,
     * discard, mpath, handler, feImage, and any HTML/MathML elements.
     *
     * @var array<string, true>
     */
    private const SVG_ALLOWED_ELEMENTS = [
        'svg'                 => true,
        'g'                   => true,
        'defs'                => true,
        'symbol'              => true,
        'use'                 => true,
        'title'               => true,
        'desc'                => true,
        'metadata'            => true,
        'switch'              => true,
        'a'                   => true,
        'view'                => true,
        // Shapes & paths
        'path'                => true,
        'rect'                => true,
        'circle'              => true,
        'ellipse'             => true,
        'line'                => true,
        'polyline'            => true,
        'polygon'             => true,
        // Text
        'text'                => true,
        'tspan'               => true,
        'textpath'            => true,
        // Raster image (href strictly restricted to raster base64 data: URIs)
        'image'               => true,
        // Clipping, masking, patterns & markers
        'clippath'            => true,
        'mask'                => true,
        'pattern'             => true,
        'marker'              => true,
        // Gradients & paint servers
        'lineargradient'      => true,
        'radialgradient'      => true,
        'stop'                => true,
        'solidcolor'          => true,
        // Safe SVG filter primitives (feImage intentionally omitted)
        'filter'              => true,
        'feblend'             => true,
        'fecolormatrix'       => true,
        'fecomponenttransfer' => true,
        'fecomposite'         => true,
        'feconvolvematrix'    => true,
        'fediffuselighting'   => true,
        'fedisplacementmap'   => true,
        'fedistantlight'      => true,
        'fedropshadow'        => true,
        'feflood'             => true,
        'fefunca'             => true,
        'fefuncb'             => true,
        'fefuncg'             => true,
        'fefuncr'             => true,
        'fegaussianblur'      => true,
        'femerge'             => true,
        'femergenode'         => true,
        'femorphology'        => true,
        'feoffset'            => true,
        'fepointlight'        => true,
        'fespecularlighting'  => true,
        'fespotlight'         => true,
        'fetile'              => true,
        'feturbulence'        => true,
    ];

    /**
     * Strict SVG attribute allowlist (lowercase local names; `href`, `style`, and `values`
     * are validated by dedicated handlers).
     *
     * @var array<string, true>
     */
    private const SVG_ALLOWED_ATTRIBUTES = [
        // Core & accessibility
        'id'                          => true,
        'class'                       => true,
        'lang'                        => true,
        'space'                       => true,
        'tabindex'                    => true,
        'role'                        => true,
        'aria-label'                  => true,
        'aria-labelledby'             => true,
        'aria-describedby'            => true,
        'aria-hidden'                 => true,
        // Viewport, geometry & transforms
        'version'                     => true,
        'viewbox'                     => true,
        'preserveaspectratio'         => true,
        'x'                           => true,
        'y'                           => true,
        'x1'                          => true,
        'y1'                          => true,
        'x2'                          => true,
        'y2'                          => true,
        'cx'                          => true,
        'cy'                          => true,
        'r'                           => true,
        'rx'                          => true,
        'ry'                          => true,
        'width'                       => true,
        'height'                      => true,
        'd'                           => true,
        'points'                      => true,
        'pathlength'                  => true,
        'dx'                          => true,
        'dy'                          => true,
        'rotate'                      => true,
        'textlength'                  => true,
        'lengthadjust'                => true,
        'startoffset'                 => true,
        'method'                      => true,
        'spacing'                     => true,
        'side'                        => true,
        'transform'                   => true,
        'transform-origin'            => true,
        // Paint servers, patterns, clips, masks, markers & filters
        'gradientunits'               => true,
        'gradienttransform'           => true,
        'spreadmethod'                => true,
        'fx'                          => true,
        'fy'                          => true,
        'fr'                          => true,
        'offset'                      => true,
        'patternunits'                => true,
        'patterncontentunits'         => true,
        'patterntransform'            => true,
        'clippathunits'               => true,
        'maskunits'                   => true,
        'maskcontentunits'            => true,
        'markerunits'                 => true,
        'markerwidth'                 => true,
        'markerheight'                => true,
        'refx'                        => true,
        'refy'                        => true,
        'orient'                      => true,
        'filterunits'                 => true,
        'primitiveunits'              => true,
        'in'                          => true,
        'in2'                         => true,
        'result'                      => true,
        'mode'                        => true,
        'type'                        => true,
        'stddeviation'                => true,
        'edgemode'                    => true,
        'order'                       => true,
        'kernelmatrix'                => true,
        'divisor'                     => true,
        'bias'                        => true,
        'targetx'                     => true,
        'targety'                     => true,
        'preservealpha'               => true,
        'surfacescale'                => true,
        'diffuseconstant'             => true,
        'specularconstant'            => true,
        'specularexponent'            => true,
        'scale'                       => true,
        'xchannelselector'            => true,
        'ychannelselector'            => true,
        'azimuth'                     => true,
        'elevation'                   => true,
        'pointsatx'                   => true,
        'pointsaty'                   => true,
        'pointsatz'                   => true,
        'limitingconeangle'           => true,
        'k1'                          => true,
        'k2'                          => true,
        'k3'                          => true,
        'k4'                          => true,
        'operator'                    => true,
        'radius'                      => true,
        'basefrequency'               => true,
        'numoctaves'                  => true,
        'seed'                        => true,
        'stitchtiles'                 => true,
        'slope'                       => true,
        'intercept'                   => true,
        'amplitude'                   => true,
        'exponent'                    => true,
        'tablevalues'                 => true,
        'z'                           => true,
        // Presentation & typography
        'fill'                        => true,
        'fill-opacity'                => true,
        'fill-rule'                   => true,
        'stroke'                      => true,
        'stroke-dasharray'            => true,
        'stroke-dashoffset'           => true,
        'stroke-linecap'              => true,
        'stroke-linejoin'             => true,
        'stroke-miterlimit'           => true,
        'stroke-opacity'              => true,
        'stroke-width'                => true,
        'opacity'                     => true,
        'color'                       => true,
        'stop-color'                  => true,
        'stop-opacity'                => true,
        'flood-color'                 => true,
        'flood-opacity'               => true,
        'lighting-color'              => true,
        'color-interpolation'         => true,
        'color-interpolation-filters' => true,
        'enable-background'           => true,
        'display'                     => true,
        'visibility'                  => true,
        'overflow'                    => true,
        'clip'                        => true,
        'clip-path'                   => true,
        'clip-rule'                   => true,
        'mask'                        => true,
        'filter'                      => true,
        'marker-start'                => true,
        'marker-mid'                  => true,
        'marker-end'                  => true,
        'paint-order'                 => true,
        'shape-rendering'             => true,
        'text-rendering'              => true,
        'image-rendering'             => true,
        'color-rendering'             => true,
        'vector-effect'               => true,
        'mix-blend-mode'              => true,
        'isolation'                   => true,
        'font-family'                 => true,
        'font-size'                   => true,
        'font-size-adjust'            => true,
        'font-stretch'                => true,
        'font-style'                  => true,
        'font-variant'                => true,
        'font-weight'                 => true,
        'letter-spacing'              => true,
        'word-spacing'                => true,
        'text-anchor'                 => true,
        'text-decoration'             => true,
        'dominant-baseline'           => true,
        'alignment-baseline'          => true,
        'baseline-shift'              => true,
        'direction'                   => true,
        'unicode-bidi'                => true,
        'writing-mode'                => true,
        'kerning'                     => true,
        'glyph-orientation-horizontal'=> true,
        'glyph-orientation-vertical'  => true,
        'cursor'                      => true,
        'pointer-events'              => true,
        'target'                      => true,
        'rel'                         => true,
    ];

    /**
     * Strict inline `style="..."` CSS property allowlist for SVG elements.
     *
     * @var array<string, true>
     */
    private const SVG_ALLOWED_STYLE_PROPERTIES = [
        'fill'               => true,
        'fill-opacity'       => true,
        'fill-rule'          => true,
        'stroke'             => true,
        'stroke-width'       => true,
        'stroke-opacity'     => true,
        'stroke-linecap'     => true,
        'stroke-linejoin'    => true,
        'stroke-dasharray'   => true,
        'stroke-dashoffset'  => true,
        'stroke-miterlimit'  => true,
        'opacity'            => true,
        'color'              => true,
        'stop-color'         => true,
        'stop-opacity'       => true,
        'flood-color'        => true,
        'flood-opacity'      => true,
        'lighting-color'     => true,
        'font-family'        => true,
        'font-size'          => true,
        'font-style'         => true,
        'font-weight'        => true,
        'font-variant'       => true,
        'text-anchor'        => true,
        'text-decoration'    => true,
        'dominant-baseline'  => true,
        'alignment-baseline' => true,
        'letter-spacing'     => true,
        'word-spacing'       => true,
        'display'            => true,
        'visibility'         => true,
        'overflow'           => true,
        'clip-path'          => true,
        'clip-rule'          => true,
        'mask'               => true,
        'filter'             => true,
        'marker-start'       => true,
        'marker-mid'         => true,
        'marker-end'         => true,
        'paint-order'        => true,
        'mix-blend-mode'     => true,
        'isolation'          => true,
        'transform'          => true,
        'transform-origin'   => true,
        'vector-effect'      => true,
        'shape-rendering'    => true,
        'text-rendering'     => true,
        'image-rendering'    => true,
        'enable-background'  => true,
        'white-space'        => true,
        'cursor'             => true,
        'pointer-events'     => true,
    ];

    /**
     * Presentation attributes that may legitimately contain a local `url(#id)` paint server reference.
     *
     * @var array<string, true>
     */
    private const SVG_PAINT_REF_ATTRIBUTES = [
        'fill'         => true,
        'stroke'       => true,
        'clip-path'    => true,
        'mask'         => true,
        'filter'       => true,
        'marker-start' => true,
        'marker-mid'   => true,
        'marker-end'   => true,
        'cursor'       => true,
    ];

    /**
     * Stateful scanner that removes XML `<!DOCTYPE ...>` declarations (including nested
     * `[ <!ENTITY ...> ]` internal subsets, quoted strings, and XML comments) and fails
     * closed (`null`) on unclosed/malformed DTD syntax or any residual DTD declarations.
     */
    private static function stripXmlDoctypes(string $xml): ?string {
        $len = strlen($xml);
        $out = '';
        $pos = 0;

        while ($pos < $len) {
            $idx = stripos($xml, '<!DOCTYPE', $pos);
            if ($idx === false) {
                $out .= substr($xml, $pos);
                break;
            }
            $out .= substr($xml, $pos, $idx - $pos);
            $i = $idx + 9;
            $inQuote = null;
            $bracketDepth = 0;
            $closed = false;

            while ($i < $len) {
                $ch = $xml[$i];
                if ($inQuote !== null) {
                    if ($ch === $inQuote) {
                        $inQuote = null;
                    }
                    $i++;
                    continue;
                }
                if ($ch === '<' && substr($xml, $i, 4) === '<!--') {
                    $endComment = strpos($xml, '-->', $i + 4);
                    if ($endComment === false) {
                        return null;
                    }
                    $i = $endComment + 3;
                    continue;
                }
                if ($ch === '"' || $ch === "'") {
                    $inQuote = $ch;
                    $i++;
                    continue;
                }
                if ($ch === '[') {
                    $bracketDepth++;
                    $i++;
                    continue;
                }
                if ($ch === ']') {
                    if ($bracketDepth <= 0) {
                        return null;
                    }
                    $bracketDepth--;
                    $i++;
                    continue;
                }
                if ($ch === '>' && $bracketDepth === 0) {
                    $i++;
                    $closed = true;
                    break;
                }
                $i++;
            }

            if (!$closed || $bracketDepth !== 0 || $inQuote !== null) {
                return null;
            }
            $pos = $i;
        }

        // Fail closed if any DTD/entity declaration survived outside or after DOCTYPE
        if (preg_match('/<!(?:DOCTYPE|ENTITY|ELEMENT|ATTLIST|NOTATION)\b/i', $out) === 1) {
            return null;
        }

        return $out;
    }

    /**
     * Validates paint/reference values (`fill`, `stroke`, `filter`, `clip-path`, `mask`, CSS values).
     * Blocks CSS backslash escapes, external `url(...)` targets, and active schemes; permits only
     * local fragment `url(#id)` references.
     */
    private static function isSafeSvgPaintValue(string $value): bool {
        if (strpos($value, '\\') !== false || strpos($value, '/*') !== false) {
            return false;
        }
        $norm = strtolower((string)preg_replace('/[\x00-\x20\x7f]+/', '', $value));
        if (preg_match('/(?:javascript:|vbscript:|data:|expression\s*\(|@import|behavior\s*:|-moz-binding)/i', $norm) === 1) {
            return false;
        }
        if (stripos($value, 'url') !== false && preg_match_all('/url\s*\(([^)]*)\)/i', $value, $matches) > 0) {
            foreach ($matches[1] as $rawTarget) {
                $target = trim($rawTarget, " \t\n\r\0\x0B\"'");
                if (preg_match('/^#[A-Za-z_][A-Za-z0-9_.:-]*$/', $target) !== 1) {
                    return false;
                }
            }
        }
        // Reject unclosed `url(` token
        if (preg_match('/url\s*\(/i', $value) === 1 && preg_match('/url\s*\([^)]*\)/i', $value) !== 1) {
            return false;
        }
        return true;
    }

    /**
     * Sanitizes an inline `style="..."` attribute on an SVG element against a strict
     * property allowlist and local-only `url(#id)` policy.
     */
    private static function sanitizeSvgInlineStyle(string $style): string {
        if (trim($style) === '') {
            return '';
        }
        // Block CSS escapes (\75rl), comments, at-rules (@import), braces, and active functions
        if (preg_match('/[\\\\<>{}@]|\/\*|expression\s*\(|javascript\s*:|vbscript\s*:|behavior\s*:|-moz-binding/i', $style) === 1) {
            return '';
        }

        $safeDecls = [];
        foreach (explode(';', $style) as $decl) {
            $decl = trim($decl);
            if ($decl === '') {
                continue;
            }
            $colonPos = strpos($decl, ':');
            if ($colonPos === false) {
                continue;
            }
            $prop = strtolower(trim(substr($decl, 0, $colonPos)));
            $val = trim(substr($decl, $colonPos + 1));
            if ($prop === '' || $val === '' || !isset(self::SVG_ALLOWED_STYLE_PROPERTIES[$prop])) {
                continue;
            }
            if (!self::isSafeSvgPaintValue($val)) {
                continue;
            }
            $safeDecls[] = $prop . ': ' . $val;
        }

        return implode('; ', $safeDecls);
    }

    /**
     * Validates `href` / `xlink:href` strictly according to the owning SVG element tag.
     */
    private static function isSafeSvgHref(string $elementLocalName, string $rawHref): bool {
        $trimmed = trim($rawHref);
        if ($trimmed === '' || preg_match('/[\x00-\x1f\x7f]/', $trimmed) === 1) {
            return false;
        }
        $norm = strtolower((string)preg_replace('/[\x00-\x20\x7f]+/', '', $trimmed));
        if (preg_match('/^(?:javascript:|vbscript:|file:|blob:|data:(?:text\/html|application\/xhtml|image\/svg))/i', $norm) === 1) {
            return false;
        }

        // Local fragment references only for `<use>`, `<textPath>`, gradients, patterns & filters
        if (in_array($elementLocalName, ['use', 'textpath', 'lineargradient', 'radialgradient', 'pattern', 'filter'], true)) {
            return preg_match('/^#[A-Za-z_][A-Za-z0-9_.:-]*$/', $trimmed) === 1;
        }

        // Raster base64 data URIs ONLY for `<image>` (blocks SSRF/tracking http(s) & nested SVG)
        if ($elementLocalName === 'image') {
            return preg_match('/^data:image\/(?:png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+\/\s]+=*$/i', $trimmed) === 1;
        }

        // Anchor links: local fragment or safe http(s)/mailto URL
        if ($elementLocalName === 'a') {
            if (preg_match('/^#[A-Za-z_][A-Za-z0-9_.:-]*$/', $trimmed) === 1) {
                return true;
            }
            return preg_match('/^(?:https?:\/\/|mailto:)/i', $trimmed) === 1;
        }

        return false;
    }

    /**
     * Strict, fail-closed SVG sanitizer operating on an in-memory XML string (SEC-2026-H10).
     *
     * Returns the sanitized `<svg ...>...</svg>` string on success, or `null` if the payload
     * is malformed XML, oversized, non-SVG, contains broken DTD/entity declarations, or if
     * `ext-dom` / `LIBXML_NONET` is unavailable. Never falls back to regex-only sanitization.
     */
    public static function sanitizeSvgString(string $raw): ?string {
        if ($raw === '' || strlen($raw) > self::MAX_SVG_BYTES || strpos($raw, "\0") !== false) {
            return null;
        }
        if (!class_exists('\DOMDocument') || !defined('LIBXML_NONET')) {
            return null;
        }

        // Strip UTF-8 BOM if present
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        }
        if (trim($raw) === '') {
            return null;
        }

        // Reject gzipped SVG (.svgz) or binary payloads disguised as .svg
        if (strncmp($raw, "\x1F\x8B", 2) === 0 || strncmp($raw, 'ATE2', 4) === 0) {
            return null;
        }

        // 1. Statefully remove any DOCTYPE (including internal `[...]` DTD subsets) — fail closed on malformed DTD
        $content = self::stripXmlDoctypes($raw);
        if ($content === null) {
            return null;
        }

        // 2. Neutralize non-standard XML entity references (`&xxe;`) and null numeric refs (`&#0;`/`&#x0;`)
        //    while preserving the 5 predefined XML entities (`amp`, `lt`, `gt`, `quot`, `apos`) and non-null char refs.
        $content = preg_replace('/&#(?:0+|x0+);/i', '', $content);
        if (!is_string($content)) {
            return null;
        }
        $content = preg_replace('/&(?!(?:amp|lt|gt|quot|apos|#\d+|#x[0-9a-fA-F]+);)[A-Za-z_][A-Za-z0-9_.:-]*;/', '', $content);
        if (!is_string($content) || trim($content) === '') {
            return null;
        }

        // 3. Strict XML DOM parsing with external entity/network loading disabled (FAIL CLOSED on parse error)
        $prevErrors = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->resolveExternals = false;
        $dom->substituteEntities = false;
        $dom->validateOnParse = false;
        $flags = LIBXML_NONET | LIBXML_NOCDATA;
        if (defined('LIBXML_COMPACT')) {
            $flags |= LIBXML_COMPACT;
        }
        $loaded = @$dom->loadXML($content, $flags);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        if (!$loaded || $dom->doctype !== null || !$dom->documentElement instanceof \DOMElement) {
            return null;
        }

        $root = $dom->documentElement;
        $rootLocal = strtolower((string)$root->localName);
        $rootNs = (string)($root->namespaceURI ?? '');
        if ($rootLocal !== 'svg' || ($rootNs !== '' && $rootNs !== 'http://www.w3.org/2000/svg')) {
            return null;
        }

        // 4. Strict DOM allowlist traversal (elements, namespaces, attributes, comments & PIs)
        $xpath = new \DOMXPath($dom);
        $allNodesList = $xpath->query('//* | //comment() | //processing-instruction()');
        if ($allNodesList === false) {
            return null;
        }
        if ($allNodesList->length > self::MAX_SVG_NODES) {
            return null;
        }

        $allNodes = [];
        foreach ($allNodesList as $node) {
            $allNodes[] = $node;
        }

        $allowedAttrNamespaces = [
            ''                                    => true,
            'http://www.w3.org/2000/svg'          => true,
            'http://www.w3.org/1999/xlink'        => true,
            'http://www.w3.org/XML/1998/namespace'=> true,
        ];

        foreach (array_reverse($allNodes) as $node) {
            // Strip all comments, processing instructions (<?xml-stylesheet), and entity refs
            if ($node instanceof \DOMComment || $node instanceof \DOMProcessingInstruction || $node instanceof \DOMEntityReference) {
                if ($node->parentNode !== null) {
                    $node->parentNode->removeChild($node);
                }
                continue;
            }
            if (!($node instanceof \DOMElement)) {
                continue;
            }

            $lname = strtolower((string)$node->localName);
            $nodeNs = (string)($node->namespaceURI ?? '');

            // Enforce strict SVG namespace & element allowlist
            if (($nodeNs !== '' && $nodeNs !== 'http://www.w3.org/2000/svg') || !isset(self::SVG_ALLOWED_ELEMENTS[$lname])) {
                if ($node->parentNode !== null) {
                    $node->parentNode->removeChild($node);
                }
                continue;
            }

            if ($node->hasAttributes()) {
                /** @var list<\DOMAttr> $toRemove */
                $toRemove = [];
                /** @var list<array{attr: \DOMAttr, value: string}> $toUpdate */
                $toUpdate = [];

                foreach ($node->attributes as $attr) {
                    $attrNs = (string)($attr->namespaceURI ?? '');
                    $aname = strtolower((string)$attr->nodeName);
                    $alocal = strtolower((string)$attr->localName);
                    $aval = (string)$attr->nodeValue;

                    // Block disallowed namespaces, event handlers (`on*`), and `xml:base`
                    if (!isset($allowedAttrNamespaces[$attrNs])
                        || strpos($aname, 'on') === 0
                        || strpos($alocal, 'on') === 0
                        || ($attrNs === 'http://www.w3.org/XML/1998/namespace' && !in_array($alocal, ['space', 'lang', 'id'], true))) {
                        $toRemove[] = $attr;
                        continue;
                    }

                    // Strict URI validation on `href` / `xlink:href`
                    if ($alocal === 'href') {
                        if (!self::isSafeSvgHref($lname, $aval)) {
                            $toRemove[] = $attr;
                        }
                        continue;
                    }

                    // Strict inline CSS property & local-url sanitization on `style`
                    if ($alocal === 'style') {
                        $cleanStyle = self::sanitizeSvgInlineStyle($aval);
                        if ($cleanStyle === '') {
                            $toRemove[] = $attr;
                        } else {
                            $toUpdate[] = ['attr' => $attr, 'value' => $cleanStyle];
                        }
                        continue;
                    }

                    // `values` is only allowed on `<feColorMatrix>` as numeric matrix entries
                    if ($alocal === 'values') {
                        if ($lname !== 'fecolormatrix' || preg_match('/^[\s0-9.+\-eE,]+$/', $aval) !== 1) {
                            $toRemove[] = $attr;
                        }
                        continue;
                    }

                    // Enforce strict attribute allowlist
                    if (!isset(self::SVG_ALLOWED_ATTRIBUTES[$alocal])) {
                        $toRemove[] = $attr;
                        continue;
                    }

                    // Restrict `url(...)` references in paint/filter/clip/mask attributes to local `#id`
                    if (isset(self::SVG_PAINT_REF_ATTRIBUTES[$alocal]) && !self::isSafeSvgPaintValue($aval)) {
                        $toRemove[] = $attr;
                        continue;
                    }

                    // Defense-in-depth scheme check across all remaining allowed attributes
                    $avalNorm = strtolower((string)preg_replace('/[\x00-\x20\x7f]+/', '', $aval));
                    if (preg_match('/(?:javascript:|vbscript:|data:(?:text\/html|application\/xhtml|image\/svg))/i', $avalNorm) === 1) {
                        $toRemove[] = $attr;
                    }
                }

                foreach ($toRemove as $rmAttr) {
                    $node->removeAttributeNode($rmAttr);
                }
                foreach ($toUpdate as $upd) {
                    $upd['attr']->nodeValue = $upd['value'];
                }
            }
        }

        // 5. Serialize ONLY the sanitized root `<svg>` element (strips any document-level PIs/comments)
        $serialized = $dom->saveXML($dom->documentElement);
        if (!is_string($serialized) || trim($serialized) === '') {
            return null;
        }

        // Post-serialization invariant check (fail closed if any forbidden tag/DTD survived)
        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b|<\?xml-stylesheet\b|<(?:script|style|iframe|object|embed|foreignobject|handler|animate|animatemotion|animatetransform|set|feimage)\b/i', $serialized) === 1) {
            return null;
        }

        return $serialized;
    }

    /**
     * Sanitizes an SVG file on disk in place using the fail-closed allowlist sanitizer.
     * Returns `false` (without writing) if the file is unreadable, oversized, malformed XML,
     * or not a valid SVG document — callers MUST unlink or reject the file on `false`.
     */
    public static function sanitizeSvgContent(string $filepath): bool {
        if (!is_file($filepath) || is_link($filepath) || !is_readable($filepath)) {
            return false;
        }

        $size = @filesize($filepath);
        if ($size === false || $size <= 0 || $size > self::MAX_SVG_BYTES) {
            return false;
        }

        $raw = @file_get_contents($filepath);
        if (!is_string($raw) || trim($raw) === '') {
            return false;
        }

        $clean = self::sanitizeSvgString($raw);
        if ($clean === null) {
            return false;
        }

        $result = @file_put_contents($filepath, $clean, LOCK_EX);
        return ($result !== false);
    }
}
