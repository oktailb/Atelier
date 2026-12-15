<?php
namespace Atelier\Kernel\Security;

/**
 * Kernel URL Validator & SSRF-Safe HTTP Client
 * Validates public URLs/IPs (IPv4, IPv6, IPv4-mapped IPv6, CGNAT) and performs
 * redirect-safe, DNS-rebinding-resistant cURL fetches.
 */
class UrlValidator {

    private const BLOCKED_HOSTS = [
        'localhost',
        'loopback',
        'broadcasthost',
        '127.0.0.1',
        '0.0.0.0',
        '::1',
        '::',
        '169.254.169.254',
        'metadata.google.internal',
        'metadata'
    ];

    /**
     * Validates that a single IPv4 or IPv6 address is strictly publicly routable.
     */
    public static function isSafePublicIp(string $ip): bool {
        $ip = trim($ip, " \t\n\r\0\x0B[]");
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        // Check IPv6: unpack ALL IPv4-embedded/transition prefixes & enforce strict Global Unicast 2000::/3 (AUD-2026-11)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = @inet_pton($ip);
            if ($packed === false || strlen($packed) !== 16) {
                return false;
            }
            $prefix12 = substr($packed, 0, 12);
            // ::ffff:0:0/96 (IPv4-mapped), ::/96 (IPv4-compatible), 64:ff9b::/96 (RFC 6052 NAT64)
            if ($prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff"
                || $prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"
                || $prefix12 === "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00"
                || $prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff\x00\x00") {
                $v4 = @inet_ntop(substr($packed, 12, 4));
                return $v4 !== false && self::isSafePublicIp($v4);
            }
            // RFC 8215 NAT64 Local-Use 64:ff9b:1::/48
            if (substr($packed, 0, 6) === "\x00\x64\xff\x9b\x00\x01") {
                return false;
            }
            $first_byte = ord($packed[0]);
            $second_byte = ord($packed[1]);
            // Strict IPv6 Global Unicast allowlist: 2000::/3 only (rejects ::/128, ::1, fc00::/7, fe80::/10, fec0::/10, ff00::/8)
            if (($first_byte & 0xe0) !== 0x20) {
                return false;
            }
            // Reject 6to4 (2002::/16), Teredo (2001:0000::/32), Documentation (2001:0db8::/32), Benchmarking (2001:0002::/48), Orchid (2001:0010::/28)
            if ($first_byte === 0x20 && $second_byte === 0x02) return false;
            if (substr($packed, 0, 4) === "\x20\x01\x00\x00") return false;
            if (substr($packed, 0, 4) === "\x20\x01\x0d\xb8") return false;
            if (substr($packed, 0, 6) === "\x20\x01\x00\x02\x00\x00") return false;
            if (substr($packed, 0, 3) === "\x20\x01\x00" && (ord($packed[3]) & 0xf0) === 0x10) return false;
        }

        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        // Additional explicit IPv4 checks: 0/8, loopback, link-local, CGNAT, benchmark, TEST-NET, multicast/reserved (AUD-2026-11)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            $u = (int)sprintf('%u', $long);
            if (($u & 0xFF000000) === 0x00000000) return false; // 0.0.0.0/8
            if (($u & 0xFF000000) === 0x7F000000) return false; // 127.0.0.0/8
            if (($u & 0xFFFF0000) === 0xA9FE0000) return false; // 169.254.0.0/16
            if (($u & 0xFFC00000) === 0x64400000) return false; // 100.64.0.0/10 CGNAT
            if (($u & 0xFFFE0000) === 0xC6120000) return false; // 198.18.0.0/15 Benchmarking
            if (($u & 0xFFFFFF00) === 0xC0000200) return false; // 192.0.2.0/24 TEST-NET-1
            if (($u & 0xFFFFFF00) === 0xC6336400) return false; // 198.51.100.0/24 TEST-NET-2
            if (($u & 0xFFFFFF00) === 0xCB007100) return false; // 203.0.113.0/24 TEST-NET-3
            if (($u & 0xF0000000) === 0xE0000000) return false; // 224.0.0.0/4 Multicast
            if (($u & 0xF0000000) === 0xF0000000) return false; // 240.0.0.0/4 Reserved
        }

        return true;
    }

    /**
     * Detects cloud instance metadata / link-local / unspecified IPs across IPv4, IPv6,
     * IPv4-mapped IPv6, IPv4-compatible, SIIT, 6to4, and NAT64 — blocked EVEN when `allow_private_lan = true` (SEC-AUD-22 / AUD-2026-11).
     */
    public static function isCloudMetadataIp(string $ip): bool {
        $ip = trim($ip, " \t\n\r\0\x0B[]");
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return true;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = @inet_pton($ip);
            if ($packed === false || strlen($packed) !== 16) {
                return true;
            }
            if ($packed === str_repeat("\x00", 16)) {
                return true; // :: unspecified
            }
            $prefix12 = substr($packed, 0, 12);
            // IPv4-mapped ::ffff:0:0/96, IPv4-compatible ::/96, SIIT ::ffff:0:0:0/96, NAT64 64:ff9b::/96
            if ($prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff"
                || $prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"
                || $prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff\x00\x00"
                || $prefix12 === "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00") {
                $v4 = @inet_ntop(substr($packed, 12, 4));
                return $v4 === false || self::isCloudMetadataIp($v4);
            }
            // RFC 8215 NAT64 Local-Use 64:ff9b:1::/48 (embedded IPv4 in bytes 12..15)
            if (substr($packed, 0, 6) === "\x00\x64\xff\x9b\x00\x01") {
                $v4 = @inet_ntop(substr($packed, 12, 4));
                return $v4 === false || self::isCloudMetadataIp($v4);
            }
            // 6to4 2002::/16 (embedded IPv4 in bytes 2..5)
            if (ord($packed[0]) === 0x20 && ord($packed[1]) === 0x02) {
                $v4 = @inet_ntop(substr($packed, 2, 4));
                return $v4 === false || self::isCloudMetadataIp($v4);
            }
            // Link-local fe80::/10
            if (ord($packed[0]) === 0xfe && (ord($packed[1]) & 0xc0) === 0x80) {
                return true;
            }
            // AWS EC2 IPv6 IMDS (fd00:ec2::254)
            $awsImdsV6 = @inet_pton('fd00:ec2::254');
            if ($awsImdsV6 !== false && $packed === $awsImdsV6) {
                return true;
            }
            return false;
        }
        $long = ip2long($ip);
        if ($long === false) {
            return true;
        }
        $u = (int)sprintf('%u', $long);
        // 0.0.0.0/8, 169.254.0.0/16 (AWS/GCP/Azure IMDS), 100.100.100.200 (Alibaba IMDS)
        if (($u & 0xFF000000) === 0x00000000) return true;
        if (($u & 0xFFFF0000) === 0xA9FE0000) return true;
        if ($u === 0x646464C8) return true;
        return false;
    }

    /**
     * Validates a URL when admin explicitly allows private LAN services (e.g. Ollama, MinIO, NAS),
     * while STILL blocking cloud metadata hosts/IPs (IPv4+IPv6+mapped+NAT64) and pinning DNS IPs.
     */
    /**
     * SEC-2026-L01: Detects non-canonical IPv4 literal notations accepted by libc/cURL
     * (single-label decimal/hex/octal like 2130706433 or 0x7f000001, short dotted forms
     * like 127.1 / 127.0.1, octal-prefixed octets like 0177.0.0.1, or hex octets like 0x7f.0.0.1).
     */
    private static function isNonCanonicalIpv4Literal(string $hostLower): bool {
        if (preg_match('/^(0x[0-9a-f]+|\d+)$/i', $hostLower)) {
            return true;
        }
        if (preg_match('/^(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+)){1,3}$/i', $hostLower)) {
            return true;
        }
        return false;
    }

    public static function resolveAndValidateLanUrl(string $url): ?array {
        if ($url === '' || preg_match('/[\x00-\x1f\x7f]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) return null;
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) return null;
        if (isset($parts['user']) || isset($parts['pass'])) return null;

        $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) return null;

        $rawHost = trim((string)$parts['host'], '[]');
        $hostLower = rtrim(strtolower($rawHost), '.');
        if ($hostLower === '' || in_array($hostLower, ['169.254.169.254', 'metadata.google.internal', 'metadata', 'fd00:ec2::254', '100.100.100.200'], true)) {
            return null;
        }

        if (filter_var($rawHost, FILTER_VALIDATE_IP)) {
            if (self::isCloudMetadataIp($rawHost)) {
                return null;
            }
            return ['url' => $url, 'scheme' => $scheme, 'host' => $rawHost, 'port' => $port, 'ips' => [$rawHost]];
        }

        if (self::isNonCanonicalIpv4Literal($hostLower)) {
            return null;
        }

        $resolved = [];
        $records = @dns_get_record($hostLower, DNS_A + (defined('DNS_AAAA') ? DNS_AAAA : 0));
        if (is_array($records)) {
            foreach ($records as $r) {
                if (!empty($r['ip'])) $resolved[] = $r['ip'];
                if (!empty($r['ipv6'])) $resolved[] = $r['ipv6'];
            }
        }
        if (empty($resolved)) {
            $v4s = @gethostbynamel($hostLower);
            if (is_array($v4s)) {
                $resolved = $v4s;
            } else {
                $v4 = @gethostbyname($hostLower);
                if ($v4 && $v4 !== $hostLower) $resolved[] = $v4;
            }
        }
        $resolved = array_values(array_unique($resolved));
        // Security (AUD-2026-11): Fail closed when DNS resolution returns no IP (prevents unpinned DNS rebinding / IMDS)
        if (empty($resolved)) {
            return null;
        }
        foreach ($resolved as $rip) {
            if (self::isCloudMetadataIp($rip)) {
                return null;
            }
        }

        return ['url' => $url, 'scheme' => $scheme, 'host' => $rawHost, 'port' => $port, 'ips' => $resolved];
    }

    /**
     * Parses, resolves DNS, and validates that a URL points exclusively to safe public HTTP(S) IPs.
     * Returns ['url' => ..., 'scheme' => ..., 'host' => ..., 'port' => ..., 'ips' => [...]] or null if unsafe.
     */
    public static function resolveAndValidateUrl(string $url): ?array {
        if ($url === '' || preg_match('/[\x00-\x1f\x7f]/', $url)) {
            return null;
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        // Reject embedded credentials (prevents URL parser confusion like http://safe.com@127.0.0.1/)
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) {
            return null;
        }

        $raw_host = trim($parts['host'], '[]');
        $host_lower = rtrim(strtolower($raw_host), '.');
        if ($host_lower === '') {
            return null;
        }

        // Block localhost / loopback / cloud metadata keywords
        if (in_array($host_lower, self::BLOCKED_HOSTS, true)) {
            return null;
        }

        // Block internal/local TLDs
        if (preg_match('/\.(local|internal|lan|home|corp|localdomain)$/i', $host_lower)) {
            return null;
        }

        // Direct IP literal
        if (filter_var($raw_host, FILTER_VALIDATE_IP)) {
            if (!self::isSafePublicIp($raw_host)) {
                return null;
            }
            return [
                'url'    => $url,
                'scheme' => $scheme,
                'host'   => $raw_host,
                'port'   => $port,
                'ips'    => [$raw_host]
            ];
        }

        // Reject non-standard integer/octal/hex/short IPv4 representations (e.g. 2130706433, 0x7f000001, 0177.0.0.1, 127.1)
        if (self::isNonCanonicalIpv4Literal($host_lower)) {
            return null;
        }

        // Resolve DNS A and AAAA records
        $resolved_ips = [];
        $records = @dns_get_record($raw_host, DNS_A + (defined('DNS_AAAA') ? DNS_AAAA : 0));
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ip'])) {
                    $resolved_ips[] = $record['ip'];
                }
                if (!empty($record['ipv6'])) {
                    $resolved_ips[] = $record['ipv6'];
                }
            }
        }

        if (empty($resolved_ips)) {
            $ips_v4 = @gethostbynamel($raw_host);
            if (is_array($ips_v4)) {
                foreach ($ips_v4 as $ip) {
                    $resolved_ips[] = $ip;
                }
            } else {
                $ip = @gethostbyname($raw_host);
                if ($ip && $ip !== $raw_host) {
                    $resolved_ips[] = $ip;
                }
            }
        }

        $resolved_ips = array_values(array_unique($resolved_ips));
        if (empty($resolved_ips)) {
            return null;
        }

        foreach ($resolved_ips as $rip) {
            if (!self::isSafePublicIp($rip)) {
                return null;
            }
        }

        return [
            'url'    => $url,
            'scheme' => $scheme,
            'host'   => $raw_host,
            'port'   => $port,
            'ips'    => $resolved_ips
        ];
    }

    /**
     * Boolean convenience check for SSRF validation.
     */
    public static function isSafePublicUrl(string $url): bool {
        return self::resolveAndValidateUrl($url) !== null;
    }

    /**
     * Validates an external HTTP(S) URL against SSRF rules (with optional admin-only private LAN allowlist)
     * and returns DNS-pinned connection metadata ready for `CURLOPT_RESOLVE`.
     *
     * @return array{valid: bool, ok: bool, url: string, host: string, port: int, ip: string, resolved_ip: string, curl_resolve: string, error: string}
     */
    public static function validateExternalUrl(string $url, bool $allowPrivateLan = false): array {
        $resolved = $allowPrivateLan
            ? self::resolveAndValidateLanUrl($url)
            : self::resolveAndValidateUrl($url);

        if ($resolved === null) {
            return [
                'valid'        => false,
                'ok'           => false,
                'url'          => $url,
                'host'         => '',
                'port'         => 0,
                'ip'           => '',
                'resolved_ip'  => '',
                'curl_resolve' => '',
                'error'        => 'Blocked external URL (SSRF / private network / metadata protection).'
            ];
        }

        $host = (string)($resolved['host'] ?? '');
        $port = (int)($resolved['port'] ?? 443);
        $ips = is_array($resolved['ips'] ?? null) ? $resolved['ips'] : [];
        $pinnedIp = !empty($ips) ? (string)$ips[0] : '';
        // SEC-2026-L01: Never emit CURLOPT_RESOLVE when $host is already a direct IP literal
        $curlResolve = ($host !== '' && !filter_var($host, FILTER_VALIDATE_IP) && $port > 0 && $pinnedIp !== '')
            ? ($host . ':' . $port . ':' . (strpos($pinnedIp, ':') !== false ? '[' . $pinnedIp . ']' : $pinnedIp))
            : '';

        return [
            'valid'        => true,
            'ok'           => true,
            'url'          => (string)($resolved['url'] ?? $url),
            'host'         => $host,
            'port'         => $port,
            'ip'           => $pinnedIp,
            'resolved_ip'  => $pinnedIp,
            'curl_resolve' => $curlResolve,
            'error'        => ''
        ];
    }

    /**
     * Resolves a potentially relative HTTP Location header against a base URL.
     */
    public static function resolveRedirectUrl(string $base_url, string $location): ?string {
        $location = trim($location);
        if ($location === '' || preg_match('/[\x00-\x1f\x7f]/', $location)) {
            return null;
        }

        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        // Reject other explicit schemes (file:, gopher:, javascript:, etc.)
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $location)) {
            return null;
        }

        $base = parse_url($base_url);
        if (!$base || empty($base['scheme']) || empty($base['host'])) {
            return null;
        }

        $scheme = strtolower($base['scheme']);
        $host = $base['host'];
        $port = isset($base['port']) ? ':' . $base['port'] : '';

        // Protocol-relative URL (//example.com/path)
        if (strpos($location, '//') === 0) {
            return $scheme . ':' . $location;
        }

        $origin = $scheme . '://' . $host . $port;
        if ($location[0] === '/') {
            return $origin . $location;
        }

        $base_path = $base['path'] ?? '/';
        $dir = preg_replace('#/[^/]*$#', '/', $base_path);
        return $origin . $dir . $location;
    }

    /**
     * Performs an SSRF-hardened HTTP request via cURL with:
     * - Per-hop redirect validation (CURLOPT_FOLLOWLOCATION disabled)
     * - DNS IP pinning via CURLOPT_RESOLVE (prevents DNS rebinding)
     * - Protocol restriction (HTTP/HTTPS only)
     * - Maximum response size cap (prevents OOM DoS)
     */
    public static function safeCurlFetch(string $url, array $options = []): array {
        $method = strtoupper($options['method'] ?? 'GET');
        $headers = $options['headers'] ?? [];
        $post_data = $options['post_data'] ?? null;
        $connect_timeout = (int)($options['connect_timeout'] ?? 4);
        $timeout = (int)($options['timeout'] ?? 8);
        $max_redirects = (int)($options['max_redirects'] ?? 5);
        $follow_redirects = (bool)($options['follow_redirects'] ?? true);
        $user_agent = (string)($options['user_agent'] ?? 'Atelier-GallusTech/1.0');
        $max_bytes = (int)($options['max_bytes'] ?? (5 * 1024 * 1024));

        if (!function_exists('curl_init')) {
            return [
                'success'      => false,
                'ssrf_blocked' => false,
                'status_code'  => 502,
                'content_type' => '',
                'headers'      => [],
                'cookies'      => [],
                'location'     => '',
                'final_url'    => $url,
                'body'         => '',
                'error'        => 'Extension PHP cURL indisponible.'
            ];
        }

        $current_url = $url;
        $init_parts = parse_url($url) ?: [];
        $init_scheme = strtolower((string)($init_parts['scheme'] ?? ''));
        $init_host = strtolower((string)($init_parts['host'] ?? ''));
        $init_port = isset($init_parts['port']) ? (int)$init_parts['port'] : ($init_scheme === 'https' ? 443 : 80);
        $initial_origin = $init_scheme . '://' . $init_host . ':' . $init_port;
        $hops = 0;

        while (true) {
            $validated = self::resolveAndValidateUrl($current_url);
            if ($validated === null) {
                return [
                    'success'      => false,
                    'ssrf_blocked' => true,
                    'status_code'  => 403,
                    'content_type' => '',
                    'headers'      => [],
                    'cookies'      => [],
                    'location'     => '',
                    'final_url'    => $current_url,
                    'body'         => '',
                    'error'        => 'Accès refusé : adresse IP ou redirection vers un réseau privé non autorisée (anti-SSRF).'
                ];
            }

            $pinned_ip = $validated['ips'][0];
            $host = $validated['host'];
            $port = $validated['port'];

            // Security (AUD-2026-33): Strip sensitive headers on ANY origin change (host, port, or HTTPS->HTTP downgrade)
            $hop_origin = strtolower((string)$validated['scheme']) . '://' . strtolower((string)$host) . ':' . (int)$port;
            $hop_headers = [];
            $is_cross_origin = ($hops > 0 && $hop_origin !== $initial_origin);
            foreach ($headers as $h) {
                if (!is_string($h) || trim($h) === '') continue;
                if ($is_cross_origin && preg_match('/^(cookie|authorization)\s*:/i', trim($h))) {
                    continue;
                }
                $hop_headers[] = trim($h);
            }

            $resp_headers = [];
            $resp_body = '';
            $size_exceeded = false;

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $current_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, max(1, $connect_timeout));
            curl_setopt($ch, CURLOPT_TIMEOUT, max(2, $timeout));
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_NOSIGNAL, true);
            curl_setopt($ch, CURLOPT_USERAGENT, $user_agent);

            if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            }

            // Pin hostname -> validated IP to defeat DNS rebinding (only for domain names)
            if (!filter_var($host, FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
                $resolve_ip = (strpos($pinned_ip, ':') !== false) ? "[{$pinned_ip}]" : $pinned_ip;
                curl_setopt($ch, CURLOPT_RESOLVE, ["{$host}:{$port}:{$resolve_ip}"]);
            }

            if (!empty($hop_headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $hop_headers);
            }

            if ($method === 'POST' && $hops === 0) {
                curl_setopt($ch, CURLOPT_POST, true);
                if ($post_data !== null) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                }
            } else {
                curl_setopt($ch, CURLOPT_HTTPGET, true);
            }

            curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch_handle, string $header_line) use (&$resp_headers): int {
                $trimmed = trim($header_line);
                if ($trimmed !== '') {
                    $resp_headers[] = $trimmed;
                }
                return strlen($header_line);
            });

            curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch_handle, string $chunk) use (&$resp_body, $max_bytes, &$size_exceeded): int {
                $len = strlen($chunk);
                if (strlen($resp_body) + $len > $max_bytes) {
                    $size_exceeded = true;
                    return 0; // Abort transfer
                }
                $resp_body .= $chunk;
                return $len;
            });

            $ok = @curl_exec($ch);
            $status_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $content_type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $curl_error = curl_error($ch);
            curl_close($ch);

            if ($size_exceeded) {
                return [
                    'success'      => false,
                    'ssrf_blocked' => false,
                    'status_code'  => 413,
                    'content_type' => $content_type,
                    'headers'      => $resp_headers,
                    'cookies'      => [],
                    'location'     => '',
                    'final_url'    => $current_url,
                    'body'         => '',
                    'error'        => 'Réponse distante trop volumineuse.'
                ];
            }

            if ($ok === false && $status_code === 0) {
                return [
                    'success'      => false,
                    'ssrf_blocked' => false,
                    'status_code'  => 502,
                    'content_type' => '',
                    'headers'      => $resp_headers,
                    'cookies'      => [],
                    'location'     => '',
                    'final_url'    => $current_url,
                    'body'         => '',
                    'error'        => $curl_error ?: 'Impossible de contacter le serveur distant.'
                ];
            }

            $location = '';
            $cookies = [];
            foreach ($resp_headers as $hline) {
                if (stripos($hline, 'Location:') === 0) {
                    $location = trim(substr($hline, 9));
                } elseif (stripos($hline, 'Set-Cookie:') === 0 && preg_match('/^Set-Cookie:\s*([^;]+)/i', $hline, $mc)) {
                    $cookies[] = trim($mc[1]);
                }
            }

            // Follow HTTP redirects manually with re-validation on every hop
            if ($follow_redirects && in_array($status_code, [301, 302, 303, 307, 308], true) && $location !== '') {
                if ($hops >= $max_redirects) {
                    return [
                        'success'      => false,
                        'ssrf_blocked' => false,
                        'status_code'  => 502,
                        'content_type' => '',
                        'headers'      => $resp_headers,
                        'cookies'      => $cookies,
                        'location'     => $location,
                        'final_url'    => $current_url,
                        'body'         => '',
                        'error'        => 'Trop de redirections HTTP.'
                    ];
                }

                $next_url = self::resolveRedirectUrl($current_url, $location);
                if ($next_url === null) {
                    return [
                        'success'      => false,
                        'ssrf_blocked' => true,
                        'status_code'  => 403,
                        'content_type' => '',
                        'headers'      => $resp_headers,
                        'cookies'      => $cookies,
                        'location'     => $location,
                        'final_url'    => $current_url,
                        'body'         => '',
                        'error'        => 'Redirection vers une URL ou un protocole non autorisé (anti-SSRF).'
                    ];
                }

                $current_url = $next_url;
                $hops++;
                if ($status_code === 303) {
                    $method = 'GET';
                    $post_data = null;
                }
                continue;
            }

            $success = ($status_code >= 200 && $status_code < 400);
            return [
                'success'      => $success,
                'ssrf_blocked' => false,
                'status_code'  => $status_code ?: 200,
                'content_type' => $content_type,
                'headers'      => $resp_headers,
                'cookies'      => $cookies,
                'location'     => $location,
                'final_url'    => $current_url,
                'body'         => $resp_body,
                'error'        => $success ? '' : ($curl_error ?: "Code HTTP {$status_code}")
            ];
        }
    }
}
