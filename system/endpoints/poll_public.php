<?php
/**
 * Atelier by GallusTech - FEAT-13: Public Polls, Date Scheduling & Forms Endpoint (`/f/<token>`)
 * Serves a clean, White-Label, zero-JS-required HTML page (`script-src 'none'`) with:
 *   - Password gate (when protected) + CSRF token + RateLimiter anti-spam
 *   - Framadate/Doodle-style date matrix (Yes / Maybe / No) with live majority slot highlight
 *   - Single / Multiple choice poll with live progress bars
 *   - Structured lightweight forms (text, textarea, single_choice, multiple_choice, date, rating 1-5)
 */

$project_root = dirname(dirname(__DIR__));
require_once $project_root . '/system/boot/bootstrap.php';
require_once $project_root . '/system/kernel/functions.php';
require_once $project_root . '/apps/polls/backend/PollService.php';

use Atelier\Apps\Polls\Backend\PollService;
use Atelier\Kernel\BrandingService;
use Atelier\Kernel\Security\CsrfManager;
use Atelier\Kernel\Security\RateLimiter;

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; img-src 'self' data:; script-src 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'none';");
}

ensure_session_started();
$csrfToken = CsrfManager::getToken();

$token = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$resolved = PollService::resolvePublicPoll($project_root, $token);

$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
if (preg_match('#^(.*)/system/endpoints/[^/]+$#', $scriptName, $m)) {
    $appBase = $m[1];
} elseif (preg_match('#^(.*)/f/[A-Za-z0-9_-]{12,128}/?$#', $scriptName, $m)) {
    $appBase = $m[1];
} else {
    $appBase = dirname($scriptName);
}
$appBase = rtrim(str_replace('\\', '/', $appBase), '/');
if ($appBase === '.') $appBase = '';
$baseHref = ($appBase === '' ? '' : $appBase) . '/';

$branding = BrandingService::getPublicBranding(
    $project_root,
    (string)($gallery_title ?? 'Atelier'),
    (string)($gallery_brand_subtitle ?? 'by GallusTech')
);
$brandName = (string)$branding['brand_name'];
$accent1 = (string)$branding['accent_color'];
$accent2 = (string)$branding['accent_secondary'];
$logoUrl = !empty($branding['logo_url']) ? (string)$branding['logo_url'] : '';
if ($logoUrl !== '' && !preg_match('#^(?:https?://|data:|/)#i', $logoUrl)) {
    $logoUrl = $baseHref . ltrim($logoUrl, '/');
}

$h = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

if (empty($resolved['ok'])) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>404 — ' . $h($brandName) . '</title></head><body style="font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;"><div style="max-width:440px;padding:28px;border-radius:16px;background:#fff;border:1px solid #e2e8f0;text-align:center;"><h2>🗳️ Sondage ou formulaire introuvable</h2><p style="color:#64748b;font-size:0.9rem;">Ce lien est invalide ou a été supprimé.</p></div></body></html>';
    exit;
}

$rawRow = $resolved['raw_row'];
$poll = $resolved['poll'];
$responses = $resolved['responses'];
$analytics = $resolved['analytics'];
$unlocked = PollService::isPublicPollUnlocked($rawRow);

$statusMsg = '';
$statusOk = false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // SEC-2026-M14: Block public form writes during Maintenance Mode (503)
    if (\Atelier\Kernel\Ops\MaintenanceAndMigrationService::isMaintenanceActive($project_root)) {
        http_response_code(503);
        header('Retry-After: 60');
        $statusMsg = 'Maintenance en cours : les soumissions sont temporairement suspendues. Veuillez réessayer dans quelques instants.';
    } else {
    $submittedCsrf = trim((string)($_POST['csrf_token'] ?? ''));
    $postAction = trim((string)($_POST['poll_action'] ?? 'submit'));
    if (!CsrfManager::verifyToken($submittedCsrf)) {
        http_response_code(403);
        $statusMsg = 'Jeton de sécurité (CSRF) expiré ou invalide. Rechargez la page et réessayez.';
    } elseif ($postAction === 'unlock') {
        $rlKey = 'poll_pwd_' . md5(RateLimiter::getClientIp() . '|' . $token);
        if (!RateLimiter::check($rlKey, 10, 600)) {
            http_response_code(429);
            $statusMsg = 'Trop de tentatives de mot de passe. Réessayez dans quelques minutes.';
        } else {
            RateLimiter::increment($rlKey);
            $pwd = (string)($_POST['poll_password'] ?? '');
            if (PollService::unlockPublicPoll($rawRow, $pwd)) {
                $unlocked = true;
            } else {
                http_response_code(401);
                $statusMsg = 'Mot de passe incorrect.';
            }
        }
    } else {
        $rlKey = 'poll_sub_' . md5(RateLimiter::getClientIp() . '|' . $token);
        if (!RateLimiter::check($rlKey, 12, 600)) {
            http_response_code(429);
            $statusMsg = 'Trop de réponses envoyées récemment. Veuillez réessayer dans quelques minutes.';
        } else {
            RateLimiter::increment($rlKey);
            $res = PollService::submitResponse($project_root, $token, $_POST, true);
            if (!empty($res['success'])) {
                $statusOk = true;
                $statusMsg = 'Merci ! Votre réponse a bien été enregistrée.';
                $reloaded = PollService::resolvePublicPoll($project_root, $token);
                if (!empty($reloaded['ok'])) {
                    $resolved = $reloaded;
                    $poll = $reloaded['poll'];
                    $responses = $reloaded['responses'];
                    $analytics = $reloaded['analytics'];
                }
            } else {
                http_response_code((int)($res['status'] ?? 400));
                $statusMsg = (string)($res['error'] ?? 'Impossible d\'enregistrer votre réponse.');
            }
        }
    }
    }
}

$canSubmit = $unlocked && empty($resolved['is_closed']) && empty($resolved['is_expired']) && empty($resolved['is_full']);
$hideResults = !empty($poll['settings']['hide_results_public']);
$kind = (string)$poll['kind'];
$schema = is_array($poll['schema'] ?? null) ? $poll['schema'] : [];
$allowMaybe = !empty($poll['settings']['allow_maybe']);
$allowMultiple = !empty($poll['settings']['allow_multiple']);
$winningSlotId = (string)($analytics['winning_slot']['id'] ?? '');

$kindBadge = $kind === 'date_poll' ? '📅 Prise de date' : ($kind === 'choice_poll' ? '☑️ Sondage' : '📋 Formulaire');

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <base href="<?= $h($baseHref) ?>">
  <meta name="theme-color" content="<?= $h($accent1) ?>">
  <title><?= $unlocked ? $h($poll['title']) : 'Accès protégé' ?> — <?= $h($brandName) ?></title>
  <style>
    :root { --accent: <?= $h($accent1) ?>; --accent-2: <?= $h($accent2) ?>; }
    * { box-sizing: border-box; }
    body { margin:0; font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif; background:#f8fafc; color:#0f172a; line-height:1.5; padding:24px 16px 48px; }
    .wrap { max-width:920px; margin:0 auto; }
    .topbar { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:18px; }
    .brand { display:flex; align-items:center; gap:10px; font-weight:700; color:#0f172a; }
    .brand-badge { width:34px; height:34px; border-radius:9px; background:linear-gradient(135deg,var(--accent),var(--accent-2)); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-weight:800; object-fit:contain; }
    .pill { display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border-radius:999px; font-size:0.78rem; font-weight:600; background:#e2e8f0; color:#334155; }
    .pill-ok { background:#dcfce7; color:#166534; }
    .pill-warn { background:#fef3c7; color:#92400e; }
    .card { background:#fff; border:1px solid #e2e8f0; border-radius:16px; padding:24px; box-shadow:0 10px 30px rgba(15,23,42,0.05); margin-bottom:18px; }
    h1 { margin:0 0 6px; font-size:1.45rem; }
    .desc { margin:0 0 14px; color:#475569; white-space:pre-wrap; }
    .meta-row { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:10px; }
    .msg { padding:12px 14px; border-radius:10px; margin-bottom:16px; font-size:0.9rem; font-weight:500; }
    .msg-ok { background:#dcfce7; color:#166534; border:1px solid #86efac; }
    .msg-err { background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; }
    .form-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:16px; }
    @media (max-width:640px) { .form-grid { grid-template-columns:1fr; } }
    label.lbl { display:block; font-size:0.84rem; font-weight:600; margin-bottom:5px; color:#1e293b; }
    input[type=text], input[type=email], input[type=password], input[type=date], textarea, select {
      width:100%; padding:9px 12px; border:1px solid #cbd5e1; border-radius:9px; font:inherit; background:#fff; color:#0f172a;
    }
    .btn { display:inline-flex; align-items:center; justify-content:center; gap:7px; padding:11px 20px; border:none; border-radius:10px; background:var(--accent); color:#fff; font-weight:700; font-size:0.94rem; cursor:pointer; }
    .btn:hover { opacity:0.93; }
    .matrix-wrap { overflow-x:auto; margin:14px 0 18px; border:1px solid #e2e8f0; border-radius:12px; }
    table.matrix { width:100%; border-collapse:collapse; font-size:0.86rem; }
    table.matrix th, table.matrix td { padding:10px 10px; border-bottom:1px solid #e2e8f0; border-right:1px solid #f1f5f9; text-align:center; }
    table.matrix th:first-child, table.matrix td:first-child { text-align:left; font-weight:600; min-width:140px; }
    table.matrix th { background:#f8fafc; vertical-align:bottom; }
    table.matrix th.winner { background:#ecfdf5; border-bottom:2px solid #10b981; }
    .vote-yes { background:#dcfce7; color:#166534; font-weight:700; }
    .vote-maybe { background:#fef3c7; color:#92400e; font-weight:700; }
    .vote-no { background:#f1f5f9; color:#94a3b8; }
    .radio-group { display:flex; flex-direction:column; gap:5px; align-items:flex-start; }
    .radio-pill { display:inline-flex; align-items:center; gap:5px; font-size:0.78rem; cursor:pointer; white-space:nowrap; }
    .opt-card { display:flex; align-items:center; gap:10px; padding:11px 13px; border:1px solid #cbd5e1; border-radius:10px; margin-bottom:8px; cursor:pointer; }
    .opt-card:hover { border-color:var(--accent); background:#f8fafc; }
    .bar-track { height:8px; border-radius:99px; background:#e2e8f0; overflow:hidden; margin-top:5px; }
    .bar-fill { height:100%; background:var(--accent); border-radius:99px; }
    .field-block { margin-bottom:16px; }
    .stars-row { display:flex; gap:10px; flex-wrap:wrap; }
    .footer { text-align:center; color:#64748b; font-size:0.78rem; margin-top:26px; }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="topbar">
      <div class="brand">
        <?php if ($logoUrl !== ''): ?>
          <img src="<?= $h($logoUrl) ?>" alt="" class="brand-badge" style="background:transparent;">
        <?php else: ?>
          <span class="brand-badge"><?= $h(mb_strtoupper(mb_substr($brandName, 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
        <?php endif; ?>
        <span><?= $h($brandName) ?></span>
      </div>
      <div class="meta-row" style="margin:0;">
        <?php if ($unlocked): ?>
          <span class="pill"><?= $h($kindBadge) ?></span>
          <span class="pill"><?= (int)count($responses) ?> réponse(s)</span>
          <?php if (!empty($resolved['is_closed'])): ?>
            <span class="pill pill-warn">🔒 Clôturé</span>
          <?php elseif (!empty($resolved['is_expired'])): ?>
            <span class="pill pill-warn">⏱️ Expiré</span>
          <?php elseif (!empty($resolved['is_full'])): ?>
            <span class="pill pill-warn">🚫 Complet</span>
          <?php else: ?>
            <span class="pill pill-ok">🟢 Ouvert</span>
          <?php endif; ?>
        <?php else: ?>
          <span class="pill pill-warn">🔒 Protégé</span>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <?php if ($unlocked): ?>
        <h1><?= $h($poll['title']) ?></h1>
        <?php if ($poll['description'] !== ''): ?>
          <p class="desc"><?= $h($poll['description']) ?></p>
        <?php endif; ?>
        <div class="meta-row">
          <?php if ($poll['location'] !== ''): ?>
            <span class="pill">📍 <?= $h($poll['location']) ?></span>
          <?php endif; ?>
          <?php if ($kind === 'date_poll'): ?>
            <span class="pill">🌐 <?= $h($poll['timezone']) ?></span>
          <?php endif; ?>
          <?php if ($poll['expires_at'] !== null): ?>
            <span class="pill">⏱️ Clôture : <?= $h(gmdate('Y-m-d H:i', (int)$poll['expires_at'])) ?> UTC</span>
          <?php endif; ?>
          <?php if ($poll['max_responses'] !== null): ?>
            <span class="pill">👥 Limite : <?= (int)count($responses) ?> / <?= (int)$poll['max_responses'] ?></span>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <h1>🔒 Accès protégé</h1>
      <?php endif; ?>

      <?php if ($statusMsg !== ''): ?>
        <div class="msg <?= $statusOk ? 'msg-ok' : 'msg-err' ?>"><?= $h($statusMsg) ?></div>
      <?php endif; ?>

      <?php if (!$unlocked): ?>
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
          <input type="hidden" name="poll_action" value="unlock">
          <div class="field-block">
            <label class="lbl" for="poll_password">🔒 Ce sondage est protégé par mot de passe</label>
            <input type="password" id="poll_password" name="poll_password" required autofocus placeholder="Entrez le mot de passe…">
          </div>
          <button type="submit" class="btn">🔓 Déverrouiller</button>
        </form>
      <?php else: ?>
        <?php if ($kind === 'date_poll'): ?>
          <?php if (!$hideResults && !empty($analytics['winning_slot'])): ?>
            <div class="msg msg-ok" style="margin-top:10px;">
              🏆 <strong>Créneau majoritaire actuel :</strong> <?= $h($analytics['winning_slot']['label']) ?>
              (<?= (int)$analytics['winning_slot']['yes'] ?> oui<?= (int)$analytics['winning_slot']['maybe'] > 0 ? ', ' . (int)$analytics['winning_slot']['maybe'] . ' si besoin' : '' ?>)
            </div>
          <?php endif; ?>

          <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
            <input type="hidden" name="poll_action" value="submit">

            <div class="matrix-wrap">
              <table class="matrix">
                <thead>
                  <tr>
                    <th>Participant</th>
                    <?php foreach ($schema as $s): ?>
                      <?php $isWin = !$hideResults && $winningSlotId !== '' && $winningSlotId === (string)$s['id']; ?>
                      <th class="<?= $isWin ? 'winner' : '' ?>">
                        <?= $isWin ? '🏆 ' : '' ?><?= $h($s['label']) ?>
                      </th>
                    <?php endforeach; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php if (!$hideResults): ?>
                    <?php foreach ($responses as $r): ?>
                      <tr>
                        <td><?= $h($r['respondent_name']) ?></td>
                        <?php foreach ($schema as $s): ?>
                          <?php $v = strtolower((string)($r['answers'][$s['id']] ?? 'no')); ?>
                          <td class="vote-<?= $h($v) ?>">
                            <?= $v === 'yes' ? '✅' : ($v === 'maybe' ? '🟡' : '—') ?>
                          </td>
                        <?php endforeach; ?>
                      </tr>
                    <?php endforeach; ?>
                    <tr style="background:#f8fafc;font-weight:700;">
                      <td>Total (Oui<?= $allowMaybe ? ' / Si besoin' : '' ?>)</td>
                      <?php foreach ($analytics['slots'] ?? [] as $sl): ?>
                        <td>
                          ✅ <?= (int)$sl['yes'] ?><?= $allowMaybe ? ' · 🟡 ' . (int)$sl['maybe'] : '' ?>
                        </td>
                      <?php endforeach; ?>
                    </tr>
                  <?php endif; ?>

                  <?php if ($canSubmit): ?>
                    <tr style="background:#eff6ff;">
                      <td><strong>Votre vote</strong></td>
                      <?php foreach ($schema as $s): ?>
                        <?php $fname = 'slot_' . (string)$s['id']; ?>
                        <td>
                          <div class="radio-group">
                            <label class="radio-pill"><input type="radio" name="<?= $h($fname) ?>" value="yes"> ✅ Oui</label>
                            <?php if ($allowMaybe): ?>
                              <label class="radio-pill"><input type="radio" name="<?= $h($fname) ?>" value="maybe"> 🟡 Si besoin</label>
                            <?php endif; ?>
                            <label class="radio-pill"><input type="radio" name="<?= $h($fname) ?>" value="no" checked> ❌ Non</label>
                          </div>
                        </td>
                      <?php endforeach; ?>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

            <?php if ($canSubmit): ?>
              <div class="form-grid">
                <div>
                  <label class="lbl" for="respondent_name">Votre nom *</label>
                  <input type="text" id="respondent_name" name="respondent_name" required maxlength="100" placeholder="Ex. Claire Martin">
                </div>
                <div>
                  <label class="lbl" for="respondent_email">E-mail <?= !empty($poll['settings']['require_email']) ? '*' : '(optionnel)' ?></label>
                  <input type="email" id="respondent_email" name="respondent_email" <?= !empty($poll['settings']['require_email']) ? 'required' : '' ?> maxlength="160" placeholder="claire@exemple.fr">
                </div>
              </div>
              <div class="field-block">
                <label class="lbl" for="comment">Commentaire (optionnel)</label>
                <textarea id="comment" name="comment" rows="2" maxlength="1000" placeholder="Précision ou contrainte horaire…"></textarea>
              </div>
              <button type="submit" class="btn">✅ Enregistrer mes disponibilités</button>
            <?php endif; ?>
          </form>

        <?php elseif ($kind === 'choice_poll'): ?>
          <?php if ($canSubmit): ?>
            <form method="POST" style="margin-top:14px;">
              <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
              <input type="hidden" name="poll_action" value="submit">
              <div class="form-grid">
                <div>
                  <label class="lbl" for="respondent_name">Votre nom *</label>
                  <input type="text" id="respondent_name" name="respondent_name" required maxlength="100" placeholder="Ex. Claire Martin">
                </div>
                <div>
                  <label class="lbl" for="respondent_email">E-mail <?= !empty($poll['settings']['require_email']) ? '*' : '(optionnel)' ?></label>
                  <input type="email" id="respondent_email" name="respondent_email" <?= !empty($poll['settings']['require_email']) ? 'required' : '' ?> maxlength="160">
                </div>
              </div>
              <div class="field-block">
                <label class="lbl"><?= $allowMultiple ? 'Vos choix (plusieurs possibles) *' : 'Votre choix *' ?></label>
                <?php foreach ($schema as $opt): ?>
                  <label class="opt-card">
                    <input type="<?= $allowMultiple ? 'checkbox' : 'radio' ?>" name="selected<?= $allowMultiple ? '[]' : '' ?>" value="<?= $h($opt['id']) ?>" <?= !$allowMultiple ? 'required' : '' ?>>
                    <span><?= $h($opt['label']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <div class="field-block">
                <label class="lbl" for="comment">Commentaire (optionnel)</label>
                <textarea id="comment" name="comment" rows="2" maxlength="1000"></textarea>
              </div>
              <button type="submit" class="btn">🗳️ Voter</button>
            </form>
          <?php endif; ?>

          <?php if (!$hideResults && !empty($analytics['options'])): ?>
            <div style="margin-top:22px;padding-top:16px;border-top:1px solid #e2e8f0;">
              <h3 style="margin:0 0 12px;font-size:1rem;">📊 Résultats actuels (<?= (int)count($responses) ?> vote(s))</h3>
              <?php foreach ($analytics['options'] as $opt): ?>
                <div style="margin-bottom:10px;">
                  <div style="display:flex;justify-content:space-between;font-size:0.86rem;">
                    <strong><?= $h($opt['label']) ?></strong>
                    <span><?= (int)$opt['votes'] ?> (<?= $h($opt['percent']) ?>%)</span>
                  </div>
                  <div class="bar-track"><div class="bar-fill" style="width:<?= min(100, max(0, (float)$opt['percent'])) ?>%;"></div></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

        <?php else: /* structured form */ ?>
          <?php if ($canSubmit): ?>
            <form method="POST" style="margin-top:14px;">
              <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
              <input type="hidden" name="poll_action" value="submit">
              <div class="form-grid">
                <div>
                  <label class="lbl" for="respondent_name">Votre nom *</label>
                  <input type="text" id="respondent_name" name="respondent_name" required maxlength="100" placeholder="Ex. Claire Martin">
                </div>
                <div>
                  <label class="lbl" for="respondent_email">E-mail <?= !empty($poll['settings']['require_email']) ? '*' : '(optionnel)' ?></label>
                  <input type="email" id="respondent_email" name="respondent_email" <?= !empty($poll['settings']['require_email']) ? 'required' : '' ?> maxlength="160">
                </div>
              </div>

              <?php foreach ($schema as $f): ?>
                <?php $fid = 'field_' . (string)$f['id']; $req = !empty($f['required']); ?>
                <div class="field-block">
                  <label class="lbl" for="<?= $h($fid) ?>"><?= $h($f['label']) ?><?= $req ? ' *' : '' ?></label>
                  <?php if ($f['type'] === 'textarea'): ?>
                    <textarea id="<?= $h($fid) ?>" name="<?= $h($fid) ?>" rows="3" maxlength="4000" <?= $req ? 'required' : '' ?> placeholder="<?= $h($f['placeholder'] ?? '') ?>"></textarea>
                  <?php elseif ($f['type'] === 'date'): ?>
                    <input type="date" id="<?= $h($fid) ?>" name="<?= $h($fid) ?>" <?= $req ? 'required' : '' ?>>
                  <?php elseif ($f['type'] === 'single_choice'): ?>
                    <?php foreach (($f['options'] ?? []) as $opt): ?>
                      <label class="opt-card"><input type="radio" name="<?= $h($fid) ?>" value="<?= $h($opt) ?>" <?= $req ? 'required' : '' ?>> <span><?= $h($opt) ?></span></label>
                    <?php endforeach; ?>
                  <?php elseif ($f['type'] === 'multiple_choice'): ?>
                    <?php foreach (($f['options'] ?? []) as $opt): ?>
                      <label class="opt-card"><input type="checkbox" name="<?= $h($fid) ?>[]" value="<?= $h($opt) ?>"> <span><?= $h($opt) ?></span></label>
                    <?php endforeach; ?>
                  <?php elseif ($f['type'] === 'rating'): ?>
                    <div class="stars-row">
                      <?php for ($s = 1; $s <= 5; $s++): ?>
                        <label class="opt-card" style="margin:0;padding:8px 12px;"><input type="radio" name="<?= $h($fid) ?>" value="<?= $s ?>" <?= $req ? 'required' : '' ?>> <span><?= str_repeat('★', $s) ?> (<?= $s ?>/5)</span></label>
                      <?php endfor; ?>
                    </div>
                  <?php else: ?>
                    <input type="text" id="<?= $h($fid) ?>" name="<?= $h($fid) ?>" maxlength="500" <?= $req ? 'required' : '' ?> placeholder="<?= $h($f['placeholder'] ?? '') ?>">
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>

              <button type="submit" class="btn">📨 Envoyer le formulaire</button>
            </form>
          <?php else: ?>
            <p style="color:#64748b;">Ce formulaire n'accepte plus de nouvelles réponses.</p>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="footer">
      <?php if (!empty($branding['legal_company'])): ?>
        <strong><?= $h($branding['legal_company']) ?></strong>
      <?php elseif (empty($branding['hide_powered_by'])): ?>
        Propulsé par <strong><?= $h($brandName) ?></strong>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
