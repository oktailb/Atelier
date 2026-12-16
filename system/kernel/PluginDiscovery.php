<?php
namespace Atelier\Kernel;

/**
 * Kernel Application & Plugin Discovery Engine
 * Scans `apps/` directory and auto-mounts all applications with their manifests, JS, CSS, and HTML/PHP UI templates.
 */
class PluginDiscovery {

    /**
     * Get list of disabled application IDs from storage, configuration, or manifest declarations
     */
    public static function getDisabledAppIds(string $project_root): array {
        $storage_file = $project_root . '/storage/disabled_apps.json';
        if (file_exists($storage_file)) {
            $content = @file_get_contents($storage_file);
            $decoded = @json_decode($content, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        global $disabled_apps;
        if (isset($disabled_apps) && is_array($disabled_apps)) {
            return $disabled_apps;
        }

        $config_file = $project_root . '/config/disabled_apps.json';
        if (file_exists($config_file)) {
            $content = @file_get_contents($config_file);
            $decoded = @json_decode($content, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return self::getManifestDeclaredDisabledAppIds($project_root);
    }

    /**
     * Inspects discovered app manifests for declarative disabled status ("enabled": false or "enabled_by_default": false)
     */
    public static function getManifestDeclaredDisabledAppIds(string $project_root): array {
        $apps_dir = $project_root . '/apps';
        if (!is_dir($apps_dir)) {
            return [];
        }

        $disabled = [];
        $folders = @scandir($apps_dir) ?: [];
        $manifest_files = [];

        foreach ($folders as $folder) {
            if ($folder[0] === '.') continue;
            $p = $apps_dir . '/' . $folder;
            if (!is_dir($p)) continue;

            if (file_exists($p . '/manifest.json')) {
                $manifest_files[] = $p . '/manifest.json';
            } else {
                $sub_folders = @scandir($p) ?: [];
                foreach ($sub_folders as $sub) {
                    if ($sub[0] === '.') continue;
                    $sp = $p . '/' . $sub;
                    if (is_dir($sp) && file_exists($sp . '/manifest.json')) {
                        $manifest_files[] = $sp . '/manifest.json';
                    }
                }
            }
        }

        foreach ($manifest_files as $m_file) {
            $content = @file_get_contents($m_file);
            $manifest = @json_decode($content, true);
            if (is_array($manifest) && StandaloneWebAppManifestSynthesizer::isAtelierManifest($manifest, dirname($m_file))) {
                $app_id = $manifest['id'] ?? basename(dirname($m_file));
                $enabled_decl = $manifest['enabled'] ?? $manifest['enabled_by_default'] ?? null;
                if ($enabled_decl === false) {
                    $disabled[] = (string)$app_id;
                }
            }
        }

        return array_values(array_unique($disabled));
    }

    /**
     * Discovers all modular apps in apps/<app_name>/
     * @param string $project_root
     * @param bool $include_disabled Whether to include disabled apps (e.g. for Settings UI)
     */
    public static function getDiscoveredApps(string $project_root, bool $include_disabled = false): array {
        $apps_dir = $project_root . '/apps';
        $apps = [];
        if (!is_dir($apps_dir)) {
            return $apps;
        }

        $disabled_ids = self::getDisabledAppIds($project_root);
        $folders = @scandir($apps_dir) ?: [];
        $app_dirs = [];

        foreach ($folders as $folder) {
            if ($folder[0] === '.') continue;
            $app_path = $apps_dir . '/' . $folder;
            if (!is_dir($app_path)) continue;

            if (file_exists($app_path . '/manifest.json') || file_exists($app_path . '/app.js') || file_exists($app_path . '/' . $folder . '.js') || StandaloneWebAppManifestSynthesizer::isStandaloneWebApp($app_path, $folder)) {
                $app_dirs[$folder] = $app_path;
            } else {
                // Check 1 level of subdirectories (e.g., apps/games/*)
                $sub_folders = @scandir($app_path) ?: [];
                foreach ($sub_folders as $sub) {
                    if ($sub[0] === '.') continue;
                    $sub_path = $app_path . '/' . $sub;
                    if (is_dir($sub_path) && (file_exists($sub_path . '/manifest.json') || file_exists($sub_path . '/app.js') || file_exists($sub_path . '/' . $sub . '.js') || StandaloneWebAppManifestSynthesizer::isStandaloneWebApp($sub_path, $sub))) {
                        $app_dirs[$folder . '/' . $sub] = $sub_path;
                    }
                }
            }
        }

        foreach ($app_dirs as $rel_key => $app_path) {
            $folder = basename($app_path);
            $parent_dir = (strpos($rel_key, '/') !== false) ? dirname($rel_key) : '';
            $is_neutral_container = in_array(strtolower($parent_dir), ['external', 'externals', 'third-party', '3rdparty'], true);
            $manifest_file = $app_path . '/manifest.json';
            $manifest = [];
            $is_standalone_web = false;

            $has_atelier_manifest = false;
            $decoded_manifest = null;
            if (!$is_neutral_container && file_exists($manifest_file)) {
                $content = @file_get_contents($manifest_file);
                $decoded_manifest = @json_decode($content, true);
                if (is_array($decoded_manifest) && StandaloneWebAppManifestSynthesizer::isAtelierManifest($decoded_manifest, $app_path)) {
                    $manifest = $decoded_manifest;
                    $has_atelier_manifest = true;
                }
            }
            if (!$has_atelier_manifest && StandaloneWebAppManifestSynthesizer::isStandaloneWebApp($app_path, $folder)) {
                $manifest = StandaloneWebAppManifestSynthesizer::synthesize($app_path, $rel_key, $project_root);
                $is_standalone_web = true;
            } elseif ($is_neutral_container) {
                // Security (AUD-2026-01): Never load non-standalone folders under apps/external/ as native apps
                continue;
            } elseif (!$has_atelier_manifest && is_array($decoded_manifest)) {
                $manifest = $decoded_manifest;
            }

            $real_app_path = realpath($app_path);
            $real_app_prefix = $real_app_path !== false ? rtrim(str_replace('\\', '/', $real_app_path), '/') . '/' : '';
            $resolve_app_rel = static function (string $candidate) use ($app_path, $real_app_prefix): ?string {
                $clean = ltrim(str_replace('\\', '/', trim($candidate)), '/');
                if ($clean === '' || strpos($clean, '..') !== false || strpos($clean, "\0") !== false) {
                    return null;
                }
                $full = $app_path . '/' . $clean;
                if (!file_exists($full) || !is_file($full) || is_link($full)) {
                    return null;
                }
                $rp = realpath($full);
                if ($rp === false || $real_app_prefix === '') {
                    return null;
                }
                $rpNorm = str_replace('\\', '/', $rp);
                if (strpos($rpNorm, $real_app_prefix) !== 0) {
                    return null;
                }
                return $clean;
            };

            $app_id = $manifest['id'] ?? $folder;
            $is_enabled = !in_array($app_id, $disabled_ids, true);
            $is_healthy = !isset($manifest['health']['ok']) || !empty($manifest['health']['ok']);

            // Skip unhealthy standalone deployments (e.g. 0-byte incomplete upload) unless include_disabled=true
            if (!$include_disabled && !$is_healthy) {
                continue;
            }

            // Skip completely if app is disabled and we only want active apps
            if (!$include_disabled && !$is_enabled) {
                continue;
            }

            // SemVer deduplication when multiple versioned folders of the same app coexist
            if (isset($apps[$app_id])) {
                $existing_healthy = !isset($apps[$app_id]['manifest']['health']['ok']) || !empty($apps[$app_id]['manifest']['health']['ok']);
                $new_ver = (string)($manifest['version'] ?? '0.0.0');
                $old_ver = (string)($apps[$app_id]['version'] ?? '0.0.0');
                if ($existing_healthy && !$is_healthy) {
                    continue;
                }
                if ($existing_healthy === $is_healthy && version_compare($new_ver, $old_ver, '<=')) {
                    continue;
                }
            }

            // Find JS entry point (never for standalone / external web apps)
            $js_entry = null;
            if (!$is_standalone_web && !$is_neutral_container) {
                $candJs = !empty($manifest['entry']['js']) ? $resolve_app_rel((string)$manifest['entry']['js']) : null;
                if ($candJs !== null) {
                    $js_entry = 'apps/' . $rel_key . '/' . $candJs;
                } elseif (file_exists($app_path . '/app.js')) {
                    $js_entry = 'apps/' . $rel_key . '/app.js';
                } elseif (file_exists($app_path . '/' . $folder . '.js')) {
                    $js_entry = 'apps/' . $rel_key . '/' . $folder . '.js';
                }
            }

            // Find HTML entry point (for standalone third-party web apps or iframe-hosted apps)
            $html_entry = null;
            if (!empty($manifest['entry']['html'])) {
                $candidate_html = str_replace('\\', '/', (string)$manifest['entry']['html']);
                $prefix = 'apps/' . $rel_key . '/';
                $relHtml = (strpos($candidate_html, $prefix) === 0) ? substr($candidate_html, strlen($prefix)) : $candidate_html;
                $safeHtml = $resolve_app_rel($relHtml);
                if ($safeHtml !== null) {
                    $html_entry = $prefix . $safeHtml;
                }
            } elseif ($is_standalone_web) {
                $detected_html = StandaloneWebAppManifestSynthesizer::detectHtmlEntryFile($app_path);
                if ($detected_html !== null) {
                    $html_entry = 'apps/' . $rel_key . '/' . $detected_html;
                }
            }

            // Find CSS entry point
            $css_entry = null;
            if (!$is_standalone_web && !$is_neutral_container) {
                $candCss = !empty($manifest['entry']['css']) ? $resolve_app_rel((string)$manifest['entry']['css']) : null;
                $candStyle = !empty($manifest['styles'][0]) ? $resolve_app_rel((string)$manifest['styles'][0]) : null;
                if ($candCss !== null) {
                    $css_entry = 'apps/' . $rel_key . '/' . $candCss;
                } elseif ($candStyle !== null) {
                    $css_entry = 'apps/' . $rel_key . '/' . $candStyle;
                } elseif (file_exists($app_path . '/app.css')) {
                    $css_entry = 'apps/' . $rel_key . '/app.css';
                } elseif (file_exists($app_path . '/style.css')) {
                    $css_entry = 'apps/' . $rel_key . '/style.css';
                } elseif (file_exists($app_path . '/' . $folder . '.css')) {
                    $css_entry = 'apps/' . $rel_key . '/' . $folder . '.css';
                }
            }

            // Find Template / HTML UI entry point (never for standalone / external web apps — AUD-2026-01)
            $template_entry = null;
            if (!$is_standalone_web && !$is_neutral_container) {
                $candTpl = !empty($manifest['entry']['template']) ? $resolve_app_rel((string)$manifest['entry']['template']) : null;
                if ($candTpl !== null && preg_match('/\.(php|html)$/i', $candTpl)) {
                    $template_entry = 'apps/' . $rel_key . '/' . $candTpl;
                } elseif (file_exists($app_path . '/template.php')) {
                    $template_entry = 'apps/' . $rel_key . '/template.php';
                } elseif (file_exists($app_path . '/template.html')) {
                    $template_entry = 'apps/' . $rel_key . '/template.html';
                }
            }

            // Category resolution (treat `apps/external/` as a neutral container folder)
            $cat = !empty($manifest['category']) ? trim((string)$manifest['category']) : '';
            if ($cat === '' && $parent_dir !== '' && !$is_neutral_container) {
                $cat = $parent_dir;
            }

            // Find additional auxiliary JS scripts if defined in manifest (never for standalone / external web apps)
            $scripts = [];
            if (!$is_standalone_web && !$is_neutral_container && !empty($manifest['scripts']) && is_array($manifest['scripts'])) {
                foreach ($manifest['scripts'] as $s) {
                    $safeScript = $resolve_app_rel((string)$s);
                    if ($safeScript !== null) {
                        $scripts[] = 'apps/' . $rel_key . '/' . $safeScript;
                    }
                }
            }

            // Route external app icon URLs through system/endpoints/webapp.php so /apps/external/ stays HTTP 403
            $resolved_icon_url = isset($manifest['icon_url']) && is_string($manifest['icon_url'])
                ? trim($manifest['icon_url'])
                : null;
            if ($is_neutral_container && $resolved_icon_url !== null && $resolved_icon_url !== '') {
                $ext_prefix = 'apps/' . trim($rel_key, '/') . '/';
                if (stripos($resolved_icon_url, $ext_prefix) === 0) {
                    $rel_icon = ltrim(substr($resolved_icon_url, strlen($ext_prefix)), '/');
                    if ($rel_icon !== '' && strpos($rel_icon, '..') === false) {
                        $enc_icon = implode('/', array_map('rawurlencode', explode('/', $rel_icon)));
                        $resolved_icon_url = 'system/endpoints/webapp.php?app=' . rawurlencode($app_id) . '&asset=' . $enc_icon;
                        $manifest['icon_url'] = $resolved_icon_url;
                    }
                }
            }

            $apps[$app_id] = [
                'id'             => $app_id,
                'name'           => $manifest['name'] ?? ucfirst($folder),
                'version'        => $manifest['version'] ?? '1.0.0',
                'icon'           => $manifest['icon'] ?? '📱',
                'icon_url'       => $resolved_icon_url,
                'category'       => $cat,
                'parent_folder'  => $is_neutral_container ? '' : $parent_dir,
                'distribution'   => $is_standalone_web ? 'standalone-web' : ($manifest['distribution'] ?? 'native'),
                'manifest'       => $manifest,
                'locales'        => $manifest['locales'] ?? [],
                'js_entry'       => $js_entry,
                'html_entry'     => $html_entry,
                'scripts'        => $scripts,
                'css_entry'      => $css_entry,
                'template_entry' => $template_entry,
                'enabled'        => $is_enabled
            ];
        }

        return $apps;
    }

    /**
     * Aggregates all app-embedded translations for a given language code
     */
    public static function getAppTranslations(string $project_root, string $code, bool $include_disabled = false): array {
        $apps_dir = $project_root . '/apps';
        $translations = [];
        if (!is_dir($apps_dir)) {
            return $translations;
        }

        $disabled_ids = self::getDisabledAppIds($project_root);
        $code = strtolower($code);
        $folders = @scandir($apps_dir) ?: [];
        $app_dirs = [];

        foreach ($folders as $folder) {
            if ($folder[0] === '.') continue;
            $app_path = $apps_dir . '/' . $folder;
            if (!is_dir($app_path)) continue;

            if (file_exists($app_path . '/manifest.json') || file_exists($app_path . '/app.js') || file_exists($app_path . '/' . $folder . '.js') || StandaloneWebAppManifestSynthesizer::isStandaloneWebApp($app_path, $folder)) {
                $app_dirs[$folder] = $app_path;
            } else {
                $sub_folders = @scandir($app_path) ?: [];
                foreach ($sub_folders as $sub) {
                    if ($sub[0] === '.') continue;
                    $sub_path = $app_path . '/' . $sub;
                    if (is_dir($sub_path) && (file_exists($sub_path . '/manifest.json') || file_exists($sub_path . '/app.js') || file_exists($sub_path . '/' . $sub . '.js') || StandaloneWebAppManifestSynthesizer::isStandaloneWebApp($sub_path, $sub))) {
                        $app_dirs[$folder . '/' . $sub] = $sub_path;
                    }
                }
            }
        }

        foreach ($app_dirs as $rel_key => $app_path) {
            $folder = basename($app_path);
            $manifest_file = $app_path . '/manifest.json';
            $manifest = [];
            $has_atelier_manifest = false;
            $decoded_manifest = null;
            if (file_exists($manifest_file)) {
                $content = @file_get_contents($manifest_file);
                $decoded_manifest = @json_decode($content, true);
                if (is_array($decoded_manifest) && StandaloneWebAppManifestSynthesizer::isAtelierManifest($decoded_manifest, $app_path)) {
                    $manifest = $decoded_manifest;
                    $has_atelier_manifest = true;
                }
            }
            if (!$has_atelier_manifest && StandaloneWebAppManifestSynthesizer::isStandaloneWebApp($app_path, $folder)) {
                $manifest = StandaloneWebAppManifestSynthesizer::synthesize($app_path, $rel_key, $project_root);
            } elseif (!$has_atelier_manifest && is_array($decoded_manifest)) {
                $manifest = $decoded_manifest;
            }
            $app_id = $manifest['id'] ?? $folder;

            if (!$include_disabled && in_array($app_id, $disabled_ids, true)) {
                continue;
            }

            // 1. Check apps/<app>/locales/<code>.json
            $locale_file = $app_path . '/locales/' . $code . '.json';
            if (file_exists($locale_file)) {
                $content = @file_get_contents($locale_file);
                $json = @json_decode($content, true) ?: [];
                $t = $json['translations'] ?? $json;
                if (is_array($t)) {
                    self::flattenTranslations($t, '', $translations);
                }
            }

            // 2. Check apps/<app>/manifest.json -> locales[code]
            if (!empty($manifest['locales'][$code]) && is_array($manifest['locales'][$code])) {
                $loc = $manifest['locales'][$code];
                if (!empty($loc['title'])) {
                    $translations["apps.{$app_id}.title"] = $loc['title'];
                }
                if (!empty($loc['description'])) {
                    $translations["apps.{$app_id}.description"] = $loc['description'];
                }
                if (!empty($loc['translations']) && is_array($loc['translations'])) {
                    foreach ($loc['translations'] as $k => $v) {
                        $translations[$k] = $v;
                    }
                }
            }
            if (empty($translations["apps.{$app_id}.title"]) && !empty($manifest['name'])) {
                $translations["apps.{$app_id}.title"] = $manifest['name'];
            }
        }

        return $translations;
    }

    /**
     * Discovers all modular Explorer view plugins in apps/explorer/views/<view_id>/
     */
    public static function getDiscoveredViews(string $project_root): array {
        $views_dir = $project_root . '/apps/explorer/views';
        $views = [];
        if (!is_dir($views_dir)) {
            return $views;
        }

        $folders = @scandir($views_dir) ?: [];
        foreach ($folders as $folder) {
            if ($folder[0] === '.') continue;
            $view_path = $views_dir . '/' . $folder;
            if (!is_dir($view_path)) continue;

            $manifest_file = $view_path . '/manifest.json';
            $manifest = [];
            if (file_exists($manifest_file)) {
                $content = @file_get_contents($manifest_file);
                $manifest = @json_decode($content, true) ?: [];
            }

            // Find JS entry point
            $js_entry = null;
            if (!empty($manifest['entry']['js']) && file_exists($view_path . '/' . $manifest['entry']['js'])) {
                $js_entry = 'apps/explorer/views/' . $folder . '/' . $manifest['entry']['js'];
            } elseif (file_exists($view_path . '/view.js')) {
                $js_entry = 'apps/explorer/views/' . $folder . '/view.js';
            } elseif (file_exists($view_path . '/' . $folder . '.js')) {
                $js_entry = 'apps/explorer/views/' . $folder . '/' . $folder . '.js';
            }

            // Find CSS entry point
            $css_entry = null;
            if (!empty($manifest['entry']['css']) && file_exists($view_path . '/' . $manifest['entry']['css'])) {
                $css_entry = 'apps/explorer/views/' . $folder . '/' . $manifest['entry']['css'];
            } elseif (file_exists($view_path . '/view.css')) {
                $css_entry = 'apps/explorer/views/' . $folder . '/view.css';
            } elseif (file_exists($view_path . '/' . $folder . '.css')) {
                $css_entry = 'apps/explorer/views/' . $folder . '/' . $folder . '.css';
            }

            $views[$folder] = [
                'id'        => $manifest['id'] ?? $folder,
                'name'      => $manifest['name'] ?? ucfirst($folder),
                'nameKey'   => $manifest['nameKey'] ?? ('view.' . $folder),
                'icon'      => $manifest['icon'] ?? '🖼️',
                'manifest'  => $manifest,
                'js_entry'  => $js_entry,
                'css_entry' => $css_entry
            ];
        }

        return $views;
    }

    /**
     * Discovers all modular Window Manager skins in wm-styles/<style_name>/
     * @param string $project_root
     * @return array List of discovered window style definitions
     */
    public static function getDiscoveredWindowStyles(string $project_root): array {
        $styles_dir = $project_root . '/wm-styles';
        $styles = [];
        if (!is_dir($styles_dir)) {
            return $styles;
        }

        $folders = @scandir($styles_dir) ?: [];
        foreach ($folders as $folder) {
            if ($folder[0] === '.') continue;
            $style_path = $styles_dir . '/' . $folder;
            if (!is_dir($style_path)) continue;

            $json_file = null;
            if (file_exists($style_path . '/style.json')) {
                $json_file = $style_path . '/style.json';
            } elseif (file_exists($style_path . '/manifest.json')) {
                $json_file = $style_path . '/manifest.json';
            }

            $meta = [];
            if ($json_file) {
                $content = @file_get_contents($json_file);
                $meta = @json_decode((string)$content, true) ?: [];
            }

            $id = $meta['id'] ?? $folder;
            $name = $meta['name'] ?? ucfirst(str_replace(['-', '_'], ' ', $folder));
            $nameKey = $meta['nameKey'] ?? ('wm_style.' . $id . '.name');
            $desc = $meta['desc'] ?? '';
            $descKey = $meta['descKey'] ?? ('wm_style.' . $id . '.desc');
            $icon = $meta['icon'] ?? '🪟';
            $category = $meta['category'] ?? 'retro';

            // Find CSS file
            $css_entry = null;
            if (!empty($meta['css']) && file_exists($style_path . '/' . $meta['css'])) {
                $css_entry = 'wm-styles/' . $folder . '/' . $meta['css'];
            } elseif (file_exists($style_path . '/style.css')) {
                $css_entry = 'wm-styles/' . $folder . '/style.css';
            } elseif (file_exists($style_path . '/' . $folder . '.css')) {
                $css_entry = 'wm-styles/' . $folder . '/' . $folder . '.css';
            }

            $styles[] = [
                'id'        => $id,
                'name'      => $name,
                'nameKey'   => $nameKey,
                'desc'      => $desc,
                'descKey'   => $descKey,
                'icon'      => $icon,
                'category'  => $category,
                'css_entry' => $css_entry,
                'meta'      => $meta
            ];
        }

        return $styles;
    }

    /**
     * In-memory cache of discovered plugin backend actions keyed by project root.
     * @var array<string, array{actions: array<string, array{file: string, class: string, app_id: string}>, mutating_actions: string[]}>
     */
    private static $backendActionsCache = [];

    /**
     * Discovers plugin backend API actions declared in `apps/<id>/manifest.json` (`backend` block).
     * Enables generic, decoupled routing in ActionRouter without hardcoding app controllers in the Kernel.
     */
    public static function getDiscoveredBackendActions(string $project_root): array {
        $norm_root = rtrim(str_replace('\\', '/', $project_root), '/');
        if (isset(self::$backendActionsCache[$norm_root])) {
            return self::$backendActionsCache[$norm_root];
        }

        $actions = [];
        $mutating = [];
        $apps_dir = $norm_root . '/apps';
        if (is_dir($apps_dir)) {
            $disabled_ids = self::getDisabledAppIds($norm_root);
            $folders = @scandir($apps_dir) ?: [];
            $app_dirs = [];
            foreach ($folders as $folder) {
                if ($folder[0] === '.') continue;
                // Security (AUD-2026-01): External / third-party containers MUST NEVER register PHP backend routes
                if (in_array(strtolower($folder), ['external', 'externals', 'third-party', '3rdparty'], true)) {
                    continue;
                }
                $p = $apps_dir . '/' . $folder;
                if (!is_dir($p) || is_link($p)) continue;
                if (file_exists($p . '/manifest.json')) {
                    $app_dirs[$folder] = $p;
                } else {
                    $subs = @scandir($p) ?: [];
                    foreach ($subs as $sub) {
                        if ($sub[0] === '.') continue;
                        $sp = $p . '/' . $sub;
                        if (is_dir($sp) && !is_link($sp) && file_exists($sp . '/manifest.json')) {
                            $app_dirs[$folder . '/' . $sub] = $sp;
                        }
                    }
                }
            }

            foreach ($app_dirs as $rel_key => $app_path) {
                $manifest = @json_decode((string)@file_get_contents($app_path . '/manifest.json'), true);
                if (!is_array($manifest) || empty($manifest['backend']) || !is_array($manifest['backend'])) {
                    continue;
                }
                $app_id = (string)($manifest['id'] ?? basename($app_path));
                if (in_array($app_id, $disabled_ids, true)) {
                    continue;
                }
                $backend = $manifest['backend'];
                $rel_file = ltrim(str_replace('\\', '/', (string)($backend['file'] ?? '')), '/');
                $class_name = trim((string)($backend['class'] ?? ''));
                if ($rel_file === '' || strpos($rel_file, '..') !== false || strpos($rel_file, "\0") !== false || $class_name === '') {
                    continue;
                }
                // Security (AUD-2026-01): Backend controllers MUST be real .php files strictly inside the native app dir
                if (!preg_match('/\.php$/i', $rel_file)) {
                    continue;
                }
                $abs_file = $app_path . '/' . $rel_file;
                if (!file_exists($abs_file) || !is_file($abs_file) || is_link($abs_file)) {
                    continue;
                }
                $real_app = realpath($app_path);
                $real_file = realpath($abs_file);
                if ($real_app === false || $real_file === false) {
                    continue;
                }
                $real_app_norm = rtrim(str_replace('\\', '/', $real_app), '/') . '/';
                $real_file_norm = str_replace('\\', '/', $real_file);
                if (strpos($real_file_norm, $real_app_norm) !== 0) {
                    continue;
                }

                if (!empty($backend['actions']) && is_array($backend['actions'])) {
                    foreach ($backend['actions'] as $act) {
                        if (is_string($act) && $act !== '') {
                            $actions[$act] = [
                                'file'   => $real_file_norm,
                                'class'  => $class_name,
                                'app_id' => $app_id
                            ];
                        }
                    }
                }
                if (!empty($backend['mutating_actions']) && is_array($backend['mutating_actions'])) {
                    foreach ($backend['mutating_actions'] as $m_act) {
                        if (is_string($m_act) && $m_act !== '') {
                            $mutating[] = $m_act;
                        }
                    }
                }
            }
        }

        $result = [
            'actions'          => $actions,
            'mutating_actions' => array_values(array_unique($mutating))
        ];
        self::$backendActionsCache[$norm_root] = $result;
        return $result;
    }

    /**
     * Recursively flattens a nested array into dot-separated string keys
     */
    private static function flattenTranslations(array $array, string $prefix, array &$result): void {
        foreach ($array as $key => $val) {
            $fullKey = $prefix === '' ? $key : $prefix . '.' . $key;
            if (is_array($val)) {
                self::flattenTranslations($val, $fullKey, $result);
            } else {
                $result[$fullKey] = (string)$val;
            }
        }
    }
}
