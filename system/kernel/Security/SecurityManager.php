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

    public static function sanitizeSvgContent(string $filepath): bool {
        if (!file_exists($filepath) || !is_readable($filepath)) {
            return false;
        }

        $content = @file_get_contents($filepath);
        if ($content === false || trim($content) === '') {
            return false;
        }

        // 1. Remove XML declarations and DocType with potential entity declarations / XXE
        $content = preg_replace('/<!DOCTYPE[^>]*(\[[\s\S]*?\])?\s*>/is', '', $content);
        $content = preg_replace('/<!ENTITY[^>]*>/is', '', $content);

        // 2. DOMDocument structural sanitization pass (when ext-dom is available, SEC-AUD-27)
        if (class_exists('DOMDocument') && defined('LIBXML_NONET')) {
            $prevErrors = libxml_use_internal_errors(true);
            $dom = new \DOMDocument();
            $loaded = @$dom->loadXML($content, LIBXML_NONET | LIBXML_NOCDATA);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);

            if ($loaded && $dom->documentElement) {
                // Security (AUD-2026-27): Also strip SMIL animation & event handler tags (`animate`, `set`, `animatemotion`, `animatetransform`, `handler`)
                $blockedTags = [
                    'script', 'iframe', 'object', 'embed', 'foreignobject', 'applet',
                    'audio', 'video', 'meta', 'link', 'base',
                    'animate', 'set', 'animatemotion', 'animatetransform', 'handler'
                ];
                $xpath = new \DOMXPath($dom);
                $allNodes = [];
                foreach ($xpath->query('//*') ?: [] as $node) {
                    $allNodes[] = $node;
                }
                foreach (array_reverse($allNodes) as $node) {
                    if (!($node instanceof \DOMElement)) continue;
                    $lname = strtolower((string)$node->localName);
                    if (in_array($lname, $blockedTags, true)) {
                        if ($node->parentNode) $node->parentNode->removeChild($node);
                        continue;
                    }
                    // Strip on* handlers and dangerous URI schemes across all attributes (including custom XLink prefixes & SMIL)
                    if ($node->hasAttributes()) {
                        $toRemove = [];
                        $toNeutralize = [];
                        foreach ($node->attributes as $attr) {
                            $aname = strtolower((string)$attr->nodeName);
                            $alocal = strtolower((string)$attr->localName);
                            $aval = (string)$attr->nodeValue;
                            $avalNorm = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $aval));
                            if (strpos($aname, 'on') === 0 || strpos($alocal, 'on') === 0) {
                                $toRemove[] = $attr;
                            } elseif (in_array($alocal, ['href', 'src', 'action', 'formaction', 'values', 'to', 'from'], true)
                                && preg_match('/(?:^|;)(?:javascript:|vbscript:|data:(?:text\/html|application\/xhtml|image\/svg))/i', $avalNorm)) {
                                $toNeutralize[] = $attr;
                            } elseif ($alocal === 'style' && preg_match('/(expression\s*\(|javascript\s*:|url\s*\(\s*["\']?\s*(?:javascript|data:text\/html))/i', $avalNorm)) {
                                $toRemove[] = $attr;
                            }
                        }
                        foreach ($toRemove as $rmAttr) {
                            $node->removeAttributeNode($rmAttr);
                        }
                        foreach ($toNeutralize as $neutAttr) {
                            $neutAttr->nodeValue = '#';
                        }
                    }
                }
                $serialized = $dom->saveXML($dom->documentElement);
                if (is_string($serialized) && trim($serialized) !== '') {
                    $content = $serialized;
                }
            }
        }

        // 3. Defense-in-depth regex pass (also handles malformed XML fragments & custom XLink prefixes)
        $content = preg_replace('/<script\b[^>]*>([\s\S]*?)<\/script>/is', '', $content);
        $content = preg_replace('/<script\b[^>]*\/>/is', '', $content);
        $content = preg_replace('/<(iframe|object|embed|animate|set|animatemotion|animatetransform|handler)\b[^>]*>([\s\S]*?)<\/\1>/is', '', $content);
        $content = preg_replace('/<(iframe|object|embed|animate|set|animatemotion|animatetransform|handler)\b[^>]*\/?>/is', '', $content);
        $content = preg_replace('/<foreignobject\b[^>]*>([\s\S]*?)<\/foreignobject>/is', '', $content);
        $content = preg_replace('/<foreignobject\b[^>]*\/>/is', '', $content);
        $content = preg_replace('/\bon[a-zA-Z0-9_-]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $content);
        $content = preg_replace('/((?:[a-zA-Z0-9_-]+:)?href|src|values|to|from)\s*=\s*["\'][^"\']*(?:javascript\s*:|vbscript\s*:|data\s*:\s*(?:text\/html|application\/xhtml|image\/svg))[^"\']*["\']/is', '$1="#"', $content);

        $result = @file_put_contents($filepath, $content, LOCK_EX);
        return ($result !== false);
    }
}
