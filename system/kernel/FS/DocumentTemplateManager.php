<?php
/**
 * Atelier by GallusTech - Phase H (Lot 4): Document Templates Manager
 * Combines built-in localized productivity templates (meeting notes, project tracker,
 * budget sheet, structured note) with custom user/global `.templates/` folders.
 */

namespace Atelier\Kernel\FS;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\UserManager;
use Atelier\Kernel\Media\FormatRegistry;
use Atelier\Kernel\Security\PathValidator;

class DocumentTemplateManager {

    public const MAX_TEMPLATE_BYTES = 2097152; // 2 MB cap for custom templates

    /**
     * Built-in starter templates (zero disk setup required; localized FR/EN/JA).
     */
    public static function getBuiltInTemplates(string $locale = 'fr'): array {
        $lang = in_array($locale, ['fr', 'en', 'ja'], true) ? $locale : 'fr';
        $defs = [
            'meeting_notes' => [
                'id'           => 'builtin:meeting_notes',
                'source'       => 'builtin',
                'icon'         => '📝',
                'extension'    => 'md',
                'default_name' => $lang === 'en' ? 'meeting-notes.md' : ($lang === 'ja' ? 'kaigi-gijiroku.md' : 'compte-rendu-reunion.md'),
                'title'        => $lang === 'en' ? 'Meeting Notes' : ($lang === 'ja' ? '議事録' : 'Compte-rendu de réunion'),
                'description'  => $lang === 'en' ? 'Agenda, attendees, decisions & action items' : ($lang === 'ja' ? '議題・参加者・決定事項・アクション項目' : 'Ordre du jour, participants, décisions et actions'),
                'content'      => $lang === 'en'
                    ? "# {{title}}\n\n- **Date:** {{date}}\n- **Facilitator:** {{author}}\n- **Attendees:** \n\n## Agenda\n1. \n2. \n\n## Key Decisions\n- \n\n## Action Items\n- [ ] Task — *Owner* (Due: )\n"
                    : ($lang === 'ja'
                        ? "# {{title}}\n\n- **日付:** {{date}}\n- **作成者:** {{author}}\n- **参加者:** \n\n## 議題\n1. \n2. \n\n## 決定事項\n- \n\n## アクション項目\n- [ ] タスク — *担当者* (期限: )\n"
                        : "# {{title}}\n\n- **Date :** {{date}}\n- **Animateur :** {{author}}\n- **Participants :** \n\n## Ordre du jour\n1. \n2. \n\n## Décisions clés\n- \n\n## Plan d'actions\n- [ ] Action à mener — *Responsable* (Échéance : )\n")
            ],
            'project_tracker' => [
                'id'           => 'builtin:project_tracker',
                'source'       => 'builtin',
                'icon'         => '🚀',
                'extension'    => 'md',
                'default_name' => $lang === 'en' ? 'project-tracker.md' : ($lang === 'ja' ? 'project-kanri.md' : 'suivi-projet.md'),
                'title'        => $lang === 'en' ? 'Project Tracker' : ($lang === 'ja' ? 'プロジェクト管理' : 'Suivi de projet'),
                'description'  => $lang === 'en' ? 'Objectives, milestones, risks & status table' : ($lang === 'ja' ? '目標・マイルストーン・リスク・進捗表' : 'Objectifs, jalons, risques et tableau d\'avancement'),
                'content'      => $lang === 'en'
                    ? "# {{title}}\n\n> Created on {{date}} by {{author}}\n\n## Goals\n- \n\n## Milestones\n| Milestone | Owner | Target Date | Status |\n| --- | --- | --- | --- |\n| Phase 1 | {{author}} | {{date}} | In Progress |\n\n## Risks & Blockers\n- \n"
                    : ($lang === 'ja'
                        ? "# {{title}}\n\n> 作成日: {{date}} / 作成者: {{author}}\n\n## 目的\n- \n\n## マイルストーン\n| マイルストーン | 担当 | 目標日 | 状態 |\n| --- | --- | --- | --- |\n| フェーズ1 | {{author}} | {{date}} | 進行中 |\n\n## リスクと課題\n- \n"
                        : "# {{title}}\n\n> Créé le {{date}} par {{author}}\n\n## Objectifs\n- \n\n## Jalons\n| Jalon | Responsable | Échéance | Statut |\n| --- | --- | --- | --- |\n| Phase 1 | {{author}} | {{date}} | En cours |\n\n## Risques & Points d'attention\n- \n")
            ],
            'budget_sheet' => [
                'id'           => 'builtin:budget_sheet',
                'source'       => 'builtin',
                'icon'         => '💶',
                'extension'    => 'csv',
                'default_name' => $lang === 'en' ? 'budget.csv' : ($lang === 'ja' ? 'yosan.csv' : 'budget.csv'),
                'title'        => $lang === 'en' ? 'Budget Sheet (CSV)' : ($lang === 'ja' ? '予算シート (CSV)' : 'Tableau de budget (CSV)'),
                'description'  => $lang === 'en' ? 'Categories, planned vs. actual amounts' : ($lang === 'ja' ? 'カテゴリ別の予算と実績管理' : 'Catégories, montants prévus et réels'),
                'content'      => $lang === 'en'
                    ? "Category,Item,Planned,Actual,Notes\nOperations,Hosting,120,0,Monthly\nDesign,Assets,250,0,\nMarketing,Campaign,400,0,\n"
                    : ($lang === 'ja'
                        ? "カテゴリ,項目,予算,実績,備考\n運用,サーバー費,15000,0,月額\nデザイン,素材,30000,0,\n広報,キャンペーン,50000,0,\n"
                        : "Categorie,Poste,Prevu,Reel,Notes\nInfrastructure,Hebergement,120,0,Mensuel\nCreation,Licences,250,0,\nCommunication,Campagne,400,0,\n")
            ],
            'structured_note' => [
                'id'           => 'builtin:structured_note',
                'source'       => 'builtin',
                'icon'         => '📒',
                'extension'    => 'md',
                'default_name' => $lang === 'en' ? 'structured-note.md' : ($lang === 'ja' ? 'memo-note.md' : 'note-structuree.md'),
                'title'        => $lang === 'en' ? 'Structured Note' : ($lang === 'ja' ? '構造化ノート' : 'Note structurée'),
                'description'  => $lang === 'en' ? 'Context, key takeaways, references & checklist' : ($lang === 'ja' ? '概要・要点・参考リンク・チェックリスト' : 'Contexte, points clés, références et checklist'),
                'content'      => $lang === 'en'
                    ? "# {{title}}\n\n*Date: {{date}} — Author: {{author}}*\n\n## Summary\n\n\n## Key Points\n- \n\n## Checklist\n- [ ] \n\n## References\n- \n"
                    : ($lang === 'ja'
                        ? "# {{title}}\n\n*日付: {{date}} — 作成者: {{author}}*\n\n## 要約\n\n\n## ポイント\n- \n\n## チェックリスト\n- [ ] \n\n## 参考資料\n- \n"
                        : "# {{title}}\n\n*Date : {{date}} — Auteur : {{author}}*\n\n## Synthèse\n\n\n## Points essentiels\n- \n\n## Checklist\n- [ ] \n\n## Références\n- \n")
            ]
        ];

        return array_values($defs);
    }

    /**
     * Lists built-in templates plus custom templates discovered inside `.templates/`
     * (global gallery `.templates/`, personal `users/<login>/.templates/`, and current dir `.templates/`).
     */
    public static function listTemplates(string $mediaDir, string $currentDir = '', string $locale = 'fr'): array {
        $templates = [];
        foreach (self::getBuiltInTemplates($locale) as $tpl) {
            unset($tpl['content']);
            $templates[] = $tpl;
        }

        $realMedia = rtrim(str_replace('\\', '/', (string)realpath($mediaDir)), '/');
        if ($realMedia === '') {
            return $templates;
        }

        $scanDirs = [];
        // 1. User or legacy-admin personal .templates/ (lives in PathValidator::getUsersRoot($mediaDir), separate from public mediaDir!)
        $uHome = AuthManager::getEffectiveHomeDir();
        if ($uHome !== '') {
            $absHome = PathValidator::sanitizePath($uHome, $mediaDir, true);
            if ($absHome) {
                $scanDirs['user'] = [
                    'dir'        => rtrim(str_replace('\\', '/', $absHome), '/') . '/.templates',
                    'rel_prefix' => $uHome . '/.templates',
                    'root_guard' => rtrim(str_replace('\\', '/', (string)(realpath(PathValidator::getUsersRoot($mediaDir)) ?: PathValidator::getUsersRoot($mediaDir))), '/')
                ];
            }
        }
        // 2. Current folder .templates/ (if distinct & accessible)
        $cleanCur = trim(str_replace('\\', '/', $currentDir), '/');
        if ($cleanCur !== '' && strpos($cleanCur, '..') === false) {
            $absCur = PathValidator::sanitizePath($cleanCur, $mediaDir, true);
            if ($absCur && DotfileManager::isDirAccessible($absCur, $mediaDir)) {
                $curTplDir = rtrim(str_replace('\\', '/', $absCur), '/') . '/.templates';
                $already = false;
                foreach ($scanDirs as $sd) { if ($sd['dir'] === $curTplDir) $already = true; }
                if (!$already) {
                    $isUsersCur = (strcasecmp($cleanCur, 'users') === 0 || stripos($cleanCur, 'users/') === 0);
                    $scanDirs['folder'] = [
                        'dir'        => $curTplDir,
                        'rel_prefix' => $cleanCur . '/.templates',
                        'root_guard' => $isUsersCur
                            ? rtrim(str_replace('\\', '/', (string)(realpath(PathValidator::getUsersRoot($mediaDir)) ?: PathValidator::getUsersRoot($mediaDir))), '/')
                            : $realMedia
                    ];
                }
            }
        }
        // 3. Global gallery .templates/
        $globalTplDir = $realMedia . '/.templates';
        $hasGlobal = false;
        foreach ($scanDirs as $sd) { if ($sd['dir'] === $globalTplDir) $hasGlobal = true; }
        if (!$hasGlobal) {
            $scanDirs['global'] = [
                'dir'        => $globalTplDir,
                'rel_prefix' => '.templates',
                'root_guard' => $realMedia
            ];
        }

        $seenIds = [];
        foreach ($scanDirs as $scope => $cfg) {
            $dirAbs = $cfg['dir'];
            $rootGuard = $cfg['root_guard'];
            if (!is_dir($dirAbs) || is_link($dirAbs)) continue;
            $realDir = rtrim(str_replace('\\', '/', (string)realpath($dirAbs)), '/');
            if ($realDir === '' || ($realDir !== $rootGuard && strpos($realDir, $rootGuard . '/') !== 0)) {
                continue;
            }
            foreach (@scandir($realDir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || $entry[0] === '.') continue;
                $fileAbs = $realDir . '/' . $entry;
                if (!is_file($fileAbs) || is_link($fileAbs)) continue;
                $sz = (int)@filesize($fileAbs);
                if ($sz > self::MAX_TEMPLATE_BYTES) continue;
                $ext = strtolower((string)pathinfo($entry, PATHINFO_EXTENSION));
                if (FormatRegistry::hasForbiddenDoubleExtension($entry) || ($ext !== '' && FormatRegistry::isForbiddenExtension($ext))) {
                    continue;
                }
                $relPath = trim($cfg['rel_prefix'], '/') . '/' . $entry;
                $id = 'custom:' . $relPath;
                if (isset($seenIds[$id])) continue;
                $seenIds[$id] = true;

                $stem = pathinfo($entry, PATHINFO_FILENAME);
                $prettyTitle = ucfirst(str_replace(['_', '-'], ' ', $stem));
                $templates[] = [
                    'id'           => $id,
                    'source'       => $scope,
                    'icon'         => in_array($ext, ['csv', 'tsv', 'xls', 'xlsx'], true) ? '📊' : '📑',
                    'extension'    => $ext,
                    'default_name' => $entry,
                    'title'        => $prettyTitle,
                    'description'  => '.templates/' . $entry
                ];
            }
        }

        return $templates;
    }

    /**
     * Instantiates a template into `$targetDir/$filename`, enforcing security, ACLs, and disk quotas.
     */
    public static function createFromTemplate(
        string $projectRoot,
        string $mediaDir,
        string $templateId,
        string $targetDir,
        string $filename,
        string $locale = 'fr',
        array $mediaTypes = []
    ): array {
        $cleanName = trim(str_replace(['\\', '/'], '', $filename));
        $cleanName = preg_replace('/[\x00-\x1f\x7f]+/', '', $cleanName);
        if ($cleanName === '' || $cleanName[0] === '.' || strpos($cleanName, '..') !== false) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid filename.'];
        }
        $ext = strtolower((string)pathinfo($cleanName, PATHINFO_EXTENSION));
        if (FormatRegistry::hasForbiddenDoubleExtension($cleanName) || ($ext !== '' && FormatRegistry::isForbiddenExtension($ext))) {
            return ['success' => false, 'status' => 403, 'error' => 'Forbidden file extension.'];
        }

        $cleanDir = trim(str_replace('\\', '/', $targetDir), '/');
        if (strpos($cleanDir, '..') !== false || strpos($cleanDir, "\0") !== false) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid destination folder.'];
        }

        $absTargetDir = ($cleanDir === '')
            ? realpath($mediaDir)
            : PathValidator::sanitizePath($cleanDir, $mediaDir, true);
        if (!$absTargetDir || !is_dir($absTargetDir)) {
            return ['success' => false, 'status' => 404, 'error' => 'Destination folder not found.'];
        }
        $relDir = ($cleanDir === '') ? '' : PathValidator::getRelativePath($absTargetDir, $mediaDir);

        // Enforce write permissions (SEC-2026-H03: never allow template creation inside a drop-only link)
        if (!AuthManager::isAdminLoggedIn()) {
            if (!DotfileManager::isDirAccessible($absTargetDir, $mediaDir)
                || !PermissionsManager::hasPermission('can_upload', $mediaDir, $relDir)
                || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($relDir, $mediaDir)) {
                return ['success' => false, 'status' => 403, 'error' => 'Write permission denied.'];
            }
        }

        // Resolve template content
        $content = null;
        $isText = true;
        $tplId = trim($templateId);
        if (strpos($tplId, 'builtin:') === 0) {
            foreach (self::getBuiltInTemplates($locale) as $tpl) {
                if ($tpl['id'] === $tplId) {
                    $content = (string)$tpl['content'];
                    break;
                }
            }
            if ($content === null) {
                return ['success' => false, 'status' => 404, 'error' => 'Template not found.'];
            }
        } elseif (strpos($tplId, 'custom:') === 0) {
            $tplRel = trim(substr($tplId, 7), '/');
            // Must explicitly live inside a `.templates/` folder (prevents reading arbitrary files!)
            if ($tplRel === '' || strpos($tplRel, '..') !== false || strpos($tplRel, "\0") !== false || !preg_match('#(?:^|/)\.templates/[^/]+$#', $tplRel)) {
                return ['success' => false, 'status' => 403, 'error' => 'Invalid template reference.'];
            }
            $isUsersTpl = (stripos($tplRel, 'users/') === 0);
            if ($isUsersTpl) {
                $usersRoot = rtrim(str_replace('\\', '/', (string)(realpath(PathValidator::getUsersRoot($mediaDir)) ?: PathValidator::getUsersRoot($mediaDir))), '/');
                $subAfterUsers = substr($tplRel, 6);
                $candidate = $usersRoot . '/' . $subAfterUsers;
                $guardRoot = $usersRoot;
            } else {
                $realMedia = rtrim(str_replace('\\', '/', (string)realpath($mediaDir)), '/');
                $candidate = $realMedia . '/' . $tplRel;
                $guardRoot = $realMedia;
            }
            $realCand = realpath($candidate);
            if (!$realCand || !is_file($realCand) || is_link($candidate)) {
                return ['success' => false, 'status' => 404, 'error' => 'Template file not found.'];
            }
            $realCandNorm = str_replace('\\', '/', $realCand);
            if ($guardRoot === '' || strpos($realCandNorm, $guardRoot . '/') !== 0) {
                return ['success' => false, 'status' => 403, 'error' => 'Template outside allowed root.'];
            }
            // Enforce user namespace & dotfile ACL isolation on custom templates (AUD-2026-09)
            if (!AuthManager::isAdminLoggedIn()) {
                if ($isUsersTpl) {
                    if (!\Atelier\Kernel\Auth\ShareManager::canReadPath($tplRel, $mediaDir)) {
                        return ['success' => false, 'status' => 403, 'error' => 'Template access denied.'];
                    }
                } else {
                    $tplParentDir = dirname(dirname($realCandNorm));
                    if (!DotfileManager::isDirAccessible($tplParentDir, $mediaDir)) {
                        return ['success' => false, 'status' => 403, 'error' => 'Template access denied.'];
                    }
                }
            }
            if ((int)@filesize($realCand) > self::MAX_TEMPLATE_BYTES) {
                return ['success' => false, 'status' => 413, 'error' => 'Template exceeds size limit.'];
            }
            $raw = @file_get_contents($realCand);
            if ($raw === false) {
                return ['success' => false, 'status' => 500, 'error' => 'Failed to read template.'];
            }
            $tplExt = strtolower((string)pathinfo($realCand, PATHINFO_EXTENSION));
            $isText = in_array($tplExt, ['md', 'markdown', 'txt', 'csv', 'tsv', 'json', 'yaml', 'yml', 'html', 'htm', 'xml', 'tex', 'ini'], true);
            $content = $raw;
        } else {
            return ['success' => false, 'status' => 400, 'error' => 'Unknown template identifier.'];
        }

        if ($isText) {
            $user = AuthManager::getCurrentUser();
            $author = $user ? (string)($user['display_name'] ?: $user['username']) : (AuthManager::isAdminLoggedIn() ? 'Admin' : 'Atelier');
            $title = ucfirst(str_replace(['_', '-'], ' ', (string)pathinfo($cleanName, PATHINFO_FILENAME)));
            $content = strtr($content, [
                '{{date}}'     => gmdate('Y-m-d'),
                '{{datetime}}' => gmdate('Y-m-d H:i'),
                '{{title}}'    => $title,
                '{{author}}'   => $author
            ]);
        }

        $destAbs = rtrim(str_replace('\\', '/', $absTargetDir), '/') . '/' . $cleanName;
        if (file_exists($destAbs) || is_link($destAbs)) {
            return ['success' => false, 'status' => 409, 'error' => 'A file with this name already exists.'];
        }

        // Enforce personal disk quota inside users/<username>
        $destRel = $relDir === '' ? $cleanName : ($relDir . '/' . $cleanName);
        if (preg_match('#^users/([^/]+)(?:/|$)#i', $destRel, $um)) {
            $owner = UserManager::findByUsername($projectRoot, $um[1]);
            if ($owner && (int)($owner['quota_bytes'] ?? 0) > 0) {
                $qinfo = UserManager::getUserQuotaInfo($projectRoot, $mediaDir, $owner);
                if (($qinfo['used_bytes'] + strlen($content)) > $qinfo['quota_bytes']) {
                    return ['success' => false, 'status' => 413, 'error' => 'Disk quota exceeded.'];
                }
            }
        }

        if (@file_put_contents($destAbs, $content, LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to create file from template.'];
        }
        $destExt = strtolower((string)pathinfo($cleanName, PATHINFO_EXTENSION));
        if ($destExt === 'svg') {
            if (!\Atelier\Kernel\Security\SecurityManager::sanitizeSvgContent($destAbs)) {
                @unlink($destAbs);
                return ['success' => false, 'status' => 400, 'error' => 'Unsafe SVG content rejected.'];
            }
        }
        @chmod($destAbs, 0644);

        FileIndexManager::upsertFile($projectRoot, $mediaDir, $destAbs, $mediaTypes);
        AuditLogger::log($projectRoot, 'template_create', $destRel, 'ok', ['template_id' => $tplId]);

        return [
            'success' => true,
            'status'  => 200,
            'file'    => [
                'name' => $cleanName,
                'path' => $destRel,
                'size' => strlen($content)
            ]
        ];
    }
}
