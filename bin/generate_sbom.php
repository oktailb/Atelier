#!/usr/bin/env php
<?php
/**
 * Atelier by GallusTech - Zero-Dependency SBOM Generator (Phase J, Lot 4)
 *
 * Produces deterministic CycloneDX 1.5 JSON and SPDX 2.3 JSON Software Bills of Materials
 * covering:
 *   - Atelier PHP Kernel & Userland modules (SHA-384 digests)
 *   - Vendored third-party browser libraries under assets/vendor/ (SHA-384 digests)
 *   - Installed native & external applications under apps/
 *   - Active PHP runtime & cryptographic extensions (OpenSSL, libsodium, SQLite, etc.)
 *
 * CLI usage:
 *   php bin/generate_sbom.php [--out-dir=storage/sbom] [--format=both|cyclonedx|spdx]
 */

namespace Atelier\Tools;

class SbomGenerator {

    public static function resolveVersion(string $projectRoot): string {
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $buildInfo = $root . '/BUILD_INFO.json';
        if (is_file($buildInfo)) {
            $d = @json_decode((string)@file_get_contents($buildInfo), true);
            if (is_array($d) && !empty($d['ref'])) {
                return (string)$d['ref'];
            }
        }
        $verFile = $root . '/config/version.php';
        if (is_file($verFile)) {
            $raw = (string)@file_get_contents($verFile);
            if (preg_match("/['\"]([0-9]+\.[0-9]+\.[0-9]+[^'\"]*)['\"]/", $raw, $m)) {
                return $m[1];
            }
        }
        return '1.0.0-dev';
    }

    /**
     * Collects inventory components with SHA-384 hashes across kernel, vendor assets, apps, and PHP runtime.
     */
    public static function collectComponents(string $projectRoot): array {
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $components = [];

        // 1. PHP Runtime & Crypto/Core Extensions
        $extList = ['openssl', 'sodium', 'pdo_sqlite', 'sqlite3', 'zip', 'gd', 'curl', 'mbstring', 'json'];
        foreach ($extList as $ext) {
            if (!extension_loaded($ext)) continue;
            $ver = phpversion($ext);
            if ($ext === 'openssl' && defined('OPENSSL_VERSION_TEXT')) {
                $ver = OPENSSL_VERSION_TEXT;
            } elseif ($ext === 'sodium' && defined('SODIUM_LIBRARY_VERSION')) {
                $ver = SODIUM_LIBRARY_VERSION;
            }
            $components[] = [
                'bom-ref'  => 'pkg:php-ext/' . $ext,
                'type'     => 'library',
                'group'    => 'php-runtime',
                'name'     => 'ext-' . $ext,
                'version'  => is_string($ver) && $ver !== '' ? $ver : PHP_VERSION,
                'purl'     => 'pkg:generic/php-ext-' . $ext . '@' . rawurlencode(is_string($ver) && $ver !== '' ? $ver : PHP_VERSION),
                'scope'    => 'required',
                'hashes'   => []
            ];
        }

        // 2. Vendored frontend libraries (assets/vendor/**)
        $vendorDir = $root . '/assets/vendor';
        if (is_dir($vendorDir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($vendorDir, \FilesystemIterator::SKIP_DOTS)
            );
            $vendorFiles = [];
            foreach ($it as $fi) {
                if (!$fi->isFile()) continue;
                $abs = str_replace('\\', '/', $fi->getPathname());
                $rel = ltrim(substr($abs, strlen($root)), '/');
                $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
                if (!in_array($ext, ['js', 'css', 'wasm', 'json'], true)) continue;
                $vendorFiles[] = [$rel, $abs];
            }
            usort($vendorFiles, static function ($a, $b) { return strcmp($a[0], $b[0]); });
            foreach ($vendorFiles as [$rel, $abs]) {
                $hash384 = hash_file('sha384', $abs) ?: '';
                $hash256 = hash_file('sha256', $abs) ?: '';
                $parts = explode('/', $rel);
                $group = $parts[2] ?? 'vendor';
                $components[] = [
                    'bom-ref' => 'vendor:' . $rel,
                    'type'    => 'library',
                    'group'   => 'assets/vendor/' . $group,
                    'name'    => basename($rel),
                    'version' => 'vendored',
                    'purl'    => 'pkg:generic/atelier-vendor/' . rawurlencode($rel),
                    'scope'   => 'required',
                    'hashes'  => [
                        ['alg' => 'SHA-384', 'content' => $hash384],
                        ['alg' => 'SHA-256', 'content' => $hash256]
                    ]
                ];
            }
        }

        // 3. TOE Kernel, Endpoints, Crypto & Core Userland Modules (digest-tracked — SEC-2026-L06)
        $toePaths = [
            'system/boot',
            'system/endpoints',
            'system/kernel',
            'system/userland/core',
            'system/userland/crypto',
            'system/userland/delivery',
            'system/userland/services'
        ];
        // Also include built-in application PHP backends (`apps/*/backend`)
        $appBackendDirs = glob($root . '/apps/*/backend', GLOB_ONLYDIR) ?: [];
        sort($appBackendDirs);
        foreach ($appBackendDirs as $abd) {
            $relAbd = ltrim(substr(str_replace('\\', '/', $abd), strlen($root)), '/');
            if ($relAbd !== '') {
                $toePaths[] = $relAbd;
            }
        }
        foreach ($toePaths as $sub) {
            $dir = $root . '/' . $sub;
            if (!is_dir($dir)) continue;
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            $files = [];
            foreach ($it as $fi) {
                if (!$fi->isFile()) continue;
                $abs = str_replace('\\', '/', $fi->getPathname());
                $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
                if (!in_array($ext, ['php', 'js'], true)) continue;
                $rel = ltrim(substr($abs, strlen($root)), '/');
                $files[] = [$rel, $abs];
            }
            usort($files, static function ($a, $b) { return strcmp($a[0], $b[0]); });
            foreach ($files as [$rel, $abs]) {
                $components[] = [
                    'bom-ref' => 'toe:' . $rel,
                    'type'    => 'file',
                    'group'   => $sub,
                    'name'    => $rel,
                    'version' => self::resolveVersion($root),
                    'scope'   => 'required',
                    'hashes'  => [
                        ['alg' => 'SHA-384', 'content' => hash_file('sha384', $abs) ?: '']
                    ]
                ];
            }
        }

        // 4. Built-in & External App Manifests
        $appsDir = $root . '/apps';
        if (is_dir($appsDir)) {
            $manifests = array_merge(
                glob($appsDir . '/*/manifest.json') ?: [],
                glob($appsDir . '/games/*/manifest.json') ?: [],
                glob($appsDir . '/external/*/manifest.json') ?: []
            );
            sort($manifests);
            foreach ($manifests as $mf) {
                $meta = @json_decode((string)@file_get_contents($mf), true);
                if (!is_array($meta)) continue;
                $id = (string)($meta['id'] ?? basename(dirname($mf)));
                $rel = ltrim(substr(str_replace('\\', '/', $mf), strlen($root)), '/');
                $components[] = [
                    'bom-ref' => 'app:' . $id,
                    'type'    => 'application',
                    'group'   => strpos($rel, 'apps/external/') === 0 ? 'external-app' : 'builtin-app',
                    'name'    => (string)($meta['name'] ?? $id),
                    'version' => (string)($meta['version'] ?? '1.0.0'),
                    'scope'   => 'optional',
                    'hashes'  => [
                        ['alg' => 'SHA-384', 'content' => hash_file('sha384', $mf) ?: '']
                    ]
                ];
            }
        }

        return $components;
    }

    public static function buildCycloneDx(string $projectRoot): array {
        $version = self::resolveVersion($projectRoot);
        $components = self::collectComponents($projectRoot);
        $serialSeed = hash('sha256', 'atelier-cdx|' . $version . '|' . count($components));
        $uuid = sprintf(
            '%s-%s-4%s-a%s-%s',
            substr($serialSeed, 0, 8),
            substr($serialSeed, 8, 4),
            substr($serialSeed, 13, 3),
            substr($serialSeed, 17, 3),
            substr($serialSeed, 20, 12)
        );

        return [
            'bomFormat'    => 'CycloneDX',
            'specVersion'  => '1.5',
            'serialNumber' => 'urn:uuid:' . $uuid,
            'version'      => 1,
            'metadata'     => [
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                'tools'     => [[
                    'vendor'  => 'GallusTech',
                    'name'    => 'Atelier SBOM Generator',
                    'version' => '1.0.0'
                ]],
                'component' => [
                    'bom-ref' => 'pkg:generic/gallustech/atelier@' . $version,
                    'type'    => 'application',
                    'name'    => 'Atelier by GallusTech',
                    'version' => $version,
                    'licenses' => [['license' => ['id' => 'MIT']]]
                ]
            ],
            'components'   => $components
        ];
    }

    public static function buildSpdx(string $projectRoot): array {
        $version = self::resolveVersion($projectRoot);
        $components = self::collectComponents($projectRoot);
        $packages = [];
        foreach ($components as $idx => $c) {
            $spdxId = 'SPDXRef-Comp-' . ($idx + 1);
            $checksums = [];
            foreach ($c['hashes'] ?? [] as $h) {
                $checksums[] = [
                    'algorithm'     => str_replace('-', '', (string)$h['alg']),
                    'checksumValue' => (string)$h['content']
                ];
            }
            $packages[] = [
                'SPDXID'           => $spdxId,
                'name'             => (string)$c['name'],
                'versionInfo'      => (string)$c['version'],
                'downloadLocation' => 'NOASSERTION',
                'filesAnalyzed'    => false,
                'supplier'         => 'Organization: GallusTech',
                'checksums'        => $checksums
            ];
        }

        return [
            'spdxVersion'       => 'SPDX-2.3',
            'dataLicense'       => 'CC0-1.0',
            'SPDXID'            => 'SPDXRef-DOCUMENT',
            'name'              => 'Atelier-by-GallusTech-' . $version,
            'documentNamespace' => 'https://gallustech.org/spdx/atelier/' . rawurlencode($version),
            'creationInfo'      => [
                'created'  => gmdate('Y-m-d\TH:i:s\Z'),
                'creators' => ['Tool: Atelier-SBOM-Generator-1.0.0', 'Organization: GallusTech']
            ],
            'packages'          => $packages
        ];
    }
}

// CLI execution entrypoint
if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    $projectRoot = dirname(__DIR__);
    $outDir = $projectRoot . '/storage/sbom';
    $format = 'both';

    foreach (array_slice($argv, 1) as $arg) {
        if (strpos($arg, '--out-dir=') === 0) {
            $outDir = substr($arg, 10);
        } elseif (strpos($arg, '--format=') === 0) {
            $format = strtolower(trim(substr($arg, 9)));
        }
    }

    if (!is_dir($outDir)) {
        @mkdir($outDir, 0755, true);
    }

    $written = [];
    if ($format === 'both' || $format === 'cyclonedx') {
        $cdx = SbomGenerator::buildCycloneDx($projectRoot);
        $cdxPath = rtrim($outDir, '/') . '/sbom.cdx.json';
        $json = json_encode($cdx, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        file_put_contents($cdxPath, $json);
        $written[] = [$cdxPath, hash('sha384', $json), count($cdx['components'])];
    }
    if ($format === 'both' || $format === 'spdx') {
        $spdx = SbomGenerator::buildSpdx($projectRoot);
        $spdxPath = rtrim($outDir, '/') . '/sbom.spdx.json';
        $json = json_encode($spdx, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        file_put_contents($spdxPath, $json);
        $written[] = [$spdxPath, hash('sha384', $json), count($spdx['packages'])];
    }

    foreach ($written as [$p, $sha384, $cnt]) {
        fwrite(STDOUT, "Generated {$p} ({$cnt} components, SHA-384: {$sha384})\n");
    }
    exit(0);
}
