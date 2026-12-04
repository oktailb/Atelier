<?php
/**
 * Atelier by GallusTech - Internationalization Engine (Backend)
 */

namespace Atelier\Kernel\I18n;

use Atelier\Kernel\PluginDiscovery;

class I18nEngine {
    private static ?array $cached_translations = null;
    private static ?string $cached_locale = null;

    /**
     * Resolve project root directory
     */
    private static function resolveProjectRoot(string $base_dir = ''): string {
        if (!empty($base_dir) && is_dir($base_dir . '/locales')) {
            return $base_dir;
        }
        $candidate = dirname(dirname(dirname(__DIR__)));
        if (is_dir($candidate . '/locales')) {
            return $candidate;
        }
        return $base_dir ?: $candidate;
    }

    /**
     * Discover all available JSON locale dictionaries in locales/ directory
     */
    public static function getAvailableLocales(string $base_dir): array {
        $root = self::resolveProjectRoot($base_dir);
        $locales_dir = $root . '/locales';
        $locales = [];

        if (is_dir($locales_dir)) {
            $files = scandir($locales_dir);
            foreach ($files as $file) {
                if ($file === '.' || $file === '..' || !str_ends_with(strtolower($file), '.json')) {
                    continue;
                }

                $code = basename($file, '.json');
                $full_path = $locales_dir . '/' . $file;
                $content = @file_get_contents($full_path);
                $data = $content ? json_decode($content, true) : null;

                if (is_array($data)) {
                    $locales[$code] = [
                        'code'        => $code,
                        'name'        => $data['_meta']['name'] ?? strtoupper($code),
                        'native_name' => $data['_meta']['native_name'] ?? ($data['_meta']['name'] ?? strtoupper($code)),
                        'flag'        => $data['_meta']['flag'] ?? '🌐',
                        'flag_svg'    => self::getLocaleFlagSvg($code),
                        'direction'   => $data['_meta']['direction'] ?? 'ltr'
                    ];
                }
            }
        }

        if (empty($locales)) {
            $locales['fr'] = [
                'code'        => 'fr',
                'name'        => 'Français',
                'native_name' => 'Français',
                'flag'        => '🇫🇷',
                'flag_svg'    => self::getLocaleFlagSvg('fr'),
                'direction'   => 'ltr'
            ];
            $locales['en'] = [
                'code'        => 'en',
                'name'        => 'English',
                'native_name' => 'English',
                'flag'        => '🇬🇧',
                'flag_svg'    => self::getLocaleFlagSvg('en'),
                'direction'   => 'ltr'
            ];
        }

        return $locales;
    }

    /**
     * Crisp inline 16x12 SVG flags so Windows browsers never render regional-indicator emojis as "FR FR" / "GB EN".
     */
    public static function getLocaleFlagSvg(string $code): string {
        $c = strtolower(trim($code));
        $base = 'width="16" height="12" viewBox="0 0 16 12" style="display:inline-block;vertical-align:-1px;border-radius:2px;box-shadow:0 0 0 1px rgba(0,0,0,0.14);" aria-hidden="true"';
        if ($c === 'fr') {
            return '<svg ' . $base . '><rect width="5.34" height="12" fill="#0055A4"/><rect x="5.33" width="5.34" height="12" fill="#FFFFFF"/><rect x="10.66" width="5.34" height="12" fill="#EF4135"/></svg>';
        }
        if ($c === 'en' || $c === 'gb') {
            return '<svg ' . $base . '><rect width="16" height="12" fill="#012169"/><path d="M0 0L16 12M16 0L0 12" stroke="#FFFFFF" stroke-width="2.2"/><path d="M0 0L16 12M16 0L0 12" stroke="#C8102E" stroke-width="1"/><path d="M8 0V12M0 6H16" stroke="#FFFFFF" stroke-width="3.2"/><path d="M8 0V12M0 6H16" stroke="#C8102E" stroke-width="1.8"/></svg>';
        }
        if ($c === 'ja' || $c === 'jp') {
            return '<svg ' . $base . '><rect width="16" height="12" fill="#FFFFFF"/><circle cx="8" cy="6" r="3.4" fill="#BC002D"/></svg>';
        }
        return '';
    }

    /**
     * Get HTML SVG flag (cross-platform) or emoji fallback for a given locale
     */
    public static function getLocaleFlagHtml($locale_or_code, string $fallback = '🌐', array $available_locales = []): string {
        $code = '';
        $flag = '';
        $flagSvg = '';
        if (is_array($locale_or_code)) {
            $code = (string)($locale_or_code['code'] ?? '');
            $flag = (string)($locale_or_code['flag'] ?? '');
            $flagSvg = (string)($locale_or_code['flag_svg'] ?? '');
        } elseif (is_string($locale_or_code)) {
            $code = $locale_or_code;
            if (!empty($available_locales[$locale_or_code]['flag_svg'])) {
                $flagSvg = (string)$available_locales[$locale_or_code]['flag_svg'];
            }
            if (!empty($available_locales[$locale_or_code]['flag'])) {
                $flag = (string)$available_locales[$locale_or_code]['flag'];
            }
        }

        if ($flagSvg === '' && $code !== '') {
            $flagSvg = self::getLocaleFlagSvg($code);
        }
        if ($flagSvg !== '') {
            return '<span class="locale-flag" aria-hidden="true">' . $flagSvg . '</span>';
        }

        if (empty($flag)) {
            $flag = $fallback;
        }

        return '<span class="locale-flag" aria-hidden="true">' . htmlspecialchars($flag, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    /**
     * Detect preferred locale from browser HTTP_ACCEPT_LANGUAGE
     */
    public static function detectBrowserLocale(array $available_locales, string $default = 'fr'): string {
        if (!empty($_COOKIE['atelier_locale'])) {
            $cookie_code = strtolower(trim((string)$_COOKIE['atelier_locale']));
            if (isset($available_locales[$cookie_code])) {
                return $cookie_code;
            }
        }

        if (!isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) || empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            return $default;
        }

        $http_accept = strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE']);
        $languages = explode(',', $http_accept);

        foreach ($languages as $lang_entry) {
            $parts = explode(';', trim($lang_entry));
            $code = trim($parts[0]);
            $primary_code = explode('-', $code)[0];

            if (isset($available_locales[$code])) {
                return $code;
            }
            if (isset($available_locales[$primary_code])) {
                return $primary_code;
            }
        }

        return $default;
    }

    /**
     * Load locale JSON translations with auto-fallback to French/English and merge modular app translations
     */
    public static function loadLocaleTranslations(string $base_dir, string $code): array {
        $root = self::resolveProjectRoot($base_dir);
        $locales_dir = $root . '/locales';

        $code = strtolower(basename($code));
        $file = $locales_dir . '/' . $code . '.json';
        $translations = [];

        if (file_exists($file)) {
            $content = @file_get_contents($file);
            $parsed = $content ? json_decode($content, true) : null;
            if (is_array($parsed)) {
                $translations = $parsed['translations'] ?? $parsed;
            }
        } elseif (file_exists($locales_dir . '/fr.json')) {
            $content = @file_get_contents($locales_dir . '/fr.json');
            $parsed = $content ? json_decode($content, true) : null;
            if (is_array($parsed)) {
                $translations = $parsed['translations'] ?? $parsed;
            }
        }

        // Merge discovered modular app translations
        $app_trans = PluginDiscovery::getAppTranslations($root, $code);
        if (!empty($app_trans)) {
            $translations = array_merge($translations, $app_trans);
        }

        return $translations;
    }

    /**
     * Translate a translation key in PHP backend
     */
    public static function translate(string $key, array $replacements = [], ?string $locale = null, string $base_dir = ''): string {
        if (empty($base_dir)) {
            global $real_base_dir, $project_root;
            $base_dir = $project_root ?? ($real_base_dir ?? dirname(dirname(dirname(__DIR__))));
        }

        if ($locale === null) {
            global $default_locale;
            if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['atelier_locale'])) {
                $locale = $_SESSION['atelier_locale'];
            } elseif (!empty($_COOKIE['atelier_locale'])) {
                $locale = $_COOKIE['atelier_locale'];
            } else {
                $locale = $default_locale ?? 'fr';
            }
        }

        if (self::$cached_translations === null || self::$cached_locale !== $locale) {
            self::$cached_locale = $locale;
            self::$cached_translations = self::loadLocaleTranslations($base_dir, $locale);
        }

        $translations = self::$cached_translations;

        $result = $translations[$key] ?? null;
        if ($result === null) {
            $segments = explode('.', $key);
            $curr = $translations;
            $found = true;
            foreach ($segments as $segment) {
                if (is_array($curr) && isset($curr[$segment])) {
                    $curr = $curr[$segment];
                } else {
                    $found = false;
                    break;
                }
            }
            if ($found && is_string($curr)) {
                $result = $curr;
            }
        }

        if ($result === null) {
            $result = $key;
        }

        if (!empty($replacements)) {
            foreach ($replacements as $placeholder => $val) {
                $result = str_replace(':' . $placeholder, (string)$val, $result);
                $result = str_replace('{' . $placeholder . '}', (string)$val, $result);
            }
        }

        return $result;
    }
}
