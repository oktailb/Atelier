<?php
/**
 * Atelier by GallusTech - FEAT-12: Public Calendar Endpoint
 * Serves:
 *   - GET /cal/<token>.ics  (?feed=<token>) -> Read-only RFC 5545 iCalendar subscription feed
 *   - GET /book/<token>     (?book=<token>) -> Public appointment booking page (free slots ONLY)
 *   - POST /book/<token>    (?book=<token>) -> Rate-limited appointment booking submission
 */

$project_root = dirname(dirname(__DIR__));
require_once $project_root . '/system/boot/bootstrap.php';
require_once $project_root . '/system/kernel/functions.php';
require_once $project_root . '/apps/calendar/backend/CalendarService.php';

use Atelier\Apps\Calendar\Backend\CalendarService;
use Atelier\Kernel\Security\CsrfManager;
use Atelier\Kernel\Security\RateLimiter;

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
}

// 1. Private Read-Only iCalendar Feed (/cal/<token>.ics)
$feedToken = trim((string)($_GET['feed'] ?? ''));
if ($feedToken !== '') {
    $cal = CalendarService::getCalendarByFeedToken($project_root, $feedToken);
    if (!$cal) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Calendar feed not found.\n";
        exit;
    }
    $ics = CalendarService::exportCalendarIcs($project_root, $cal);
    header('Content-Type: text/calendar; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline; filename="atelier-calendar.ics"');
    header('Cache-Control: private, max-age=120');
    // text/calendar RFC 5545 stream with nosniff header (not HTML)
    // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
    echo $ics;
    exit;
}

// 2. Public Booking Page (/book/<token>)
$bookToken = trim((string)($_GET['book'] ?? ($_POST['book'] ?? '')));
if ($bookToken === '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Not found.\n";
    exit;
}

header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; script-src 'none'; frame-ancestors 'none';");
ensure_session_started();
$bookingCsrfToken = CsrfManager::getToken();

$info = CalendarService::getPublicBookingInfo($project_root, $bookToken, 14);
if (!$info) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Atelier — Rendez-vous</title></head><body style="font-family:system-ui,sans-serif;padding:40px;text-align:center;color:#334155;"><h2>Lien de prise de rendez-vous introuvable ou désactivé.</h2></body></html>';
    exit;
}

$statusMsg = '';
$statusOk = false;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // SEC-2026-M14: Block public booking writes during Maintenance Mode (503)
    if (\Atelier\Kernel\Ops\MaintenanceAndMigrationService::isMaintenanceActive($project_root)) {
        http_response_code(503);
        header('Retry-After: 60');
        $statusMsg = 'Maintenance en cours : les réservations sont temporairement suspendues. Veuillez réessayer dans quelques instants.';
    } else {
    $rlKey = 'cal_book_' . md5(RateLimiter::getClientIp() . '|' . $bookToken);
    // AUD-J-17: Require valid session CSRF token on public booking submissions
    $submittedCsrf = trim((string)($_POST['csrf_token'] ?? ''));
    if (!CsrfManager::verifyToken($submittedCsrf)) {
        http_response_code(403);
        $statusMsg = 'Jeton de sécurité (CSRF) expiré ou invalide. Veuillez recharger la page et réessayer.';
    } elseif (!RateLimiter::check($rlKey, 8, 600)) {
        http_response_code(429);
        $statusMsg = 'Trop de tentatives. Veuillez réessayer dans quelques minutes.';
    } else {
        RateLimiter::increment($rlKey);
        $res = CalendarService::submitPublicBooking($project_root, $bookToken, $_POST);
        if (!empty($res['success'])) {
            $statusOk = true;
            $statusMsg = 'Rendez-vous confirmé pour le créneau : ' . (string)($res['slot']['local_label'] ?? '');
            $info = CalendarService::getPublicBookingInfo($project_root, $bookToken, 14) ?: $info;
        } else {
            http_response_code((int)($res['status'] ?? 400));
            $statusMsg = (string)($res['error'] ?? 'Impossible de confirmer le rendez-vous.');
        }
    }
    }
}

$h = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>📅 <?= $h($info['calendar_name']) ?> — Prise de rendez-vous</title>
  <style>
    body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#f8fafc; color:#0f172a; padding:24px; }
    .card { max-width:560px; margin:24px auto; background:#fff; border:1px solid #e2e8f0; border-radius:16px; padding:26px; box-shadow:0 10px 30px rgba(15,23,42,0.06); }
    .hdr { display:flex; align-items:center; gap:10px; margin-bottom:14px; }
    .dot { width:14px; height:14px; border-radius:50%; background:<?= $h($info['calendar_color']) ?>; }
    h1 { margin:0; font-size:1.25rem; }
    .meta { color:#64748b; font-size:0.86rem; margin:0 0 18px; }
    label { display:block; font-size:0.85rem; font-weight:600; margin:12px 0 5px; }
    input, select, textarea { width:100%; box-sizing:border-box; padding:9px 11px; border:1px solid #cbd5e1; border-radius:8px; font:inherit; }
    button { margin-top:16px; width:100%; padding:11px; border:none; border-radius:10px; background:#2563eb; color:#fff; font-weight:700; font-size:0.95rem; cursor:pointer; }
    .msg { padding:11px 14px; border-radius:10px; margin-bottom:14px; font-size:0.88rem; }
    .ok { background:#dcfce7; color:#166534; border:1px solid #86efac; }
    .err { background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; }
  </style>
</head>
<body>
  <div class="card">
    <div class="hdr"><span class="dot"></span><h1>📅 <?= $h($info['calendar_name']) ?></h1></div>
    <p class="meta">Durée du créneau : <?= (int)$info['duration_min'] ?> min · Fuseau : <?= $h($info['timezone']) ?></p>
    <?php if ($statusMsg !== ''): ?>
      <div class="msg <?= $statusOk ? 'ok' : 'err' ?>"><?= $h($statusMsg) ?></div>
    <?php endif; ?>
    <?php if (empty($info['available_slots'])): ?>
      <p class="meta">Aucun créneau disponible dans les 14 prochains jours.</p>
    <?php else: ?>
      <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= $h($bookingCsrfToken) ?>">
        <label for="slot">Créneau disponible</label>
        <select id="slot" name="start_ts" required>
          <?php foreach ($info['available_slots'] as $s): ?>
            <option value="<?= (int)$s['start_ts'] ?>"><?= $h($s['local_label']) ?></option>
          <?php endforeach; ?>
        </select>
        <label for="name">Votre nom</label>
        <input id="name" name="name" type="text" required maxlength="80" placeholder="Alice Dupont">
        <label for="email">Votre e-mail</label>
        <input id="email" name="email" type="email" required maxlength="160" placeholder="alice@exemple.fr">
        <label for="note">Objet / Note (optionnel)</label>
        <textarea id="note" name="note" rows="3" maxlength="600" placeholder="Sujet du rendez-vous…"></textarea>
        <button type="submit">Confirmer le rendez-vous</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
