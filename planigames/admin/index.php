<?php
/**
 * PLANIGAMES — PHP Admin (Flat-File CMS für All-Inkl / KAS).
 * Login -> Dashboard -> Editor. Speichert direkt in ../data/*.json,
 * Uploads nach ../media/. Keine Datenbank, keine externen Dienste.
 */
require __DIR__ . '/lib.php';
$SCHEMA = require __DIR__ . '/schema.php';
pg_session_boot();

// Falls der eingeloggte Zugang inzwischen entfernt wurde: ausloggen
if (pg_logged_in() && !pg_current_user()) { $_SESSION = []; session_destroy(); }

$action = $_GET['action'] ?? '';

/* ---- Upload-Endpoint (nur eingeloggt) ---- */
if ($action === 'upload') {
  if (!pg_logged_in()) { http_response_code(403); exit('{"error":"Nicht eingeloggt"}'); }
  pg_csrf_check();
  pg_handle_upload();
  exit;
}

/* ---- Benachrichtigungen: Echtzeit-Zähler (AJAX-Polling) ---- */
if ($action === 'notif_counts') {
  header('Content-Type: application/json');
  if (!pg_logged_in()) { http_response_code(403); exit('{"error":"Nicht eingeloggt"}'); }
  session_write_close();         // IMAP-Abfragen dürfen andere Admin-Seiten nicht blockieren
  $n = pg_notifications(true);   // Mail live vom IMAP (gedrosselt) -> neue Mails ohne Reload
  echo json_encode(['counts' => $n, 'notes' => pg_notif_notes($n)], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ---- Cockpit: „Neue Nachrichten“ frisch vom Mailserver (im Hintergrund) ---- */
if ($action === 'ck_inbox') {
  header('Content-Type: application/json; charset=utf-8');
  if (!pg_logged_in()) { http_response_code(403); exit('{"ok":false,"error":"Nicht eingeloggt"}'); }
  session_write_close();                                    // IMAP darf andere Admin-Seiten nicht blockieren
  $items = []; $mailUnread = 0;
  if (pg_mailbox_access()) { $items = pg_inbox_preview_all(true, 45)['items']; $mailUnread = pg_mail_unread_total(); }   // alle eigenen Postfächer
  $contUnread = pg_can('contacts') ? pg_contacts_unread() : 0;
  echo json_encode(['ok' => true, 'html' => pg_ck_messages($items), 'unread' => ($mailUnread ?: 0) + $contUnread, 'mail' => $mailUnread, 'contacts' => $contUnread], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ---- Logo-Ausschnitt speichern (im Browser gemessen: sichtbarer Teil ohne durchsichtigen Rand) ---- */
if ($action === 'game_logobox') {
  header('Content-Type: application/json; charset=utf-8');
  if (!pg_logged_in() || !pg_can('games')) { http_response_code(403); exit('{"ok":false,"error":"Keine Berechtigung"}'); }
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
  pg_csrf_check();
  session_write_close();
  echo json_encode(pg_game_logobox_set((string) ($_POST['slug'] ?? ''), (string) ($_POST['logo'] ?? ''), (string) ($_POST['box'] ?? '')));
  exit;
}

/* ---- Medien-Liste (für „Aus Bibliothek wählen") ---- */
if ($action === 'medialist') {
  header('Content-Type: application/json');
  if (!pg_logged_in()) { http_response_code(403); exit('{"error":"Nicht eingeloggt"}'); }
  $out = [];
  if (is_dir(PG_MEDIA_DIR)) {
    foreach (scandir(PG_MEDIA_DIR) as $f) {
      if ($f === '.' || $f === '..' || $f[0] === '.' || is_dir(PG_MEDIA_DIR . '/' . $f) || pg_media_is_webp_copy($f)) continue;
      $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
      $out[] = ['path' => '/media/' . $f, 'name' => $f,
        'img' => in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'avif'], true),
        'mtime' => @filemtime(PG_MEDIA_DIR . '/' . $f) ?: 0];
    }
    usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']); // neueste zuerst
  }
  echo json_encode(['files' => $out], JSON_UNESCAPED_SLASHES);
  exit;
}

/* ---- Board: Reihenfolge per Drag&Drop speichern (AJAX) ---- */
if ($action === 'board_save') {
  header('Content-Type: application/json');
  if (!pg_logged_in()) { http_response_code(403); exit('{"error":"Nicht eingeloggt"}'); }
  pg_csrf_check();
  $order = json_decode($_POST['order'] ?? '[]', true);
  if (!is_array($order)) { echo '{"error":"ungültig"}'; exit; }
  $board = pg_board_load();
  $bi = pg_board_index($board, (string) ($_POST['board'] ?? ''));
  $cols = $board['boards'][$bi]['columns'] ?? [];
  // Karten nach ID auffindbar machen + Ursprungsspalte merken (für archivierte Karten, die nicht im DOM sind)
  $byId = []; $origCol = [];
  foreach ($cols as $c) foreach (($c['cards'] ?? []) as $card) if (!empty($card['id'])) { $byId[$card['id']] = $card; $origCol[$card['id']] = $c['id']; }
  $titles = [];
  foreach ($cols as $c) $titles[$c['id']] = $c['title'] ?? '';
  $newCols = []; $idx = [];
  foreach ($order as $col) {
    $cid = $col['col'] ?? '';
    if (!isset($titles[$cid])) continue;
    $cards = [];
    foreach (($col['cards'] ?? []) as $cardId) if (isset($byId[$cardId])) { $cards[] = $byId[$cardId]; unset($byId[$cardId]); }
    $idx[$cid] = count($newCols);
    $newCols[] = ['id' => $cid, 'title' => $titles[$cid], 'cards' => $cards];
  }
  // übrig gebliebene (z. B. archivierte) Karten zurück in ihre Ursprungsspalte
  foreach ($byId as $cardId => $card) {
    $oc = $origCol[$cardId] ?? null;
    if ($oc !== null && isset($idx[$oc])) $newCols[$idx[$oc]]['cards'][] = $card;
    elseif ($newCols) $newCols[0]['cards'][] = $card;
  }
  if ($newCols) { $board['boards'][$bi]['columns'] = $newCols; pg_board_save($board); }
  echo '{"ok":true}'; exit;
}

/* ---- Board: Checklisten-Punkt umschalten (AJAX) ---- */
if ($action === 'board_toggle') {
  header('Content-Type: application/json');
  if (!pg_logged_in()) { http_response_code(403); exit('{"error":"Nicht eingeloggt"}'); }
  pg_csrf_check();
  $cardId = (string) ($_POST['card'] ?? '');
  $i = (int) ($_POST['i'] ?? -1);
  $board = pg_board_load();
  $done = 0; $total = 0; $found = false;
  foreach ($board['boards'] as &$bd) foreach ($bd['columns'] as &$c) foreach ($c['cards'] as &$card) {
    if (($card['id'] ?? '') === $cardId && isset($card['checklist'][$i])) {
      $card['checklist'][$i]['done'] = empty($card['checklist'][$i]['done']);
      foreach ($card['checklist'] as $it) { $total++; if (!empty($it['done'])) $done++; }
      $found = true;
    }
  }
  unset($bd, $c, $card);
  if ($found) { pg_board_save($board); echo json_encode(['ok' => true, 'done' => $done, 'total' => $total]); }
  else echo '{"error":"nicht gefunden"}';
  exit;
}

/* ---- Logout ---- */
if ($action === 'logout') { if (pg_logged_in()) pg_log_activity('Abgemeldet'); $_SESSION = []; session_destroy(); header('Location: index.php'); exit; }

/* ---- Registrierung per Einladungs-Link ---- */
if ($action === 'register') {
  $token = $_GET['token'] ?? $_POST['token'] ?? '';
  $inv = pg_invite_find($token);
  $err = '';
  if (!$inv) {
    pg_view_head('Einladung');
    echo '<div class="auth"><div class="auth-card">';
    echo '<div class="brand">' . pg_brand_mark() . '<span>PLANI<span class="grad">GAMES</span> · Admin</span></div>';
    echo '<h1>Einladung ungültig</h1>';
    echo '<p class="muted">Dieser Einladungslink ist ungültig oder abgelaufen. Bitte den Owner um eine neue Einladung.</p>';
    echo '<a class="btn-primary" href="index.php" style="display:inline-block;margin-top:1rem;text-decoration:none">Zum Login</a>';
    echo '</div></div>'; pg_view_foot(); exit;
  }
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    $name = trim($_POST['name'] ?? '');
    $p1 = $_POST['pw'] ?? ''; $p2 = $_POST['pw2'] ?? '';
    if (pg_user_find($inv['email'])) { $err = 'Für diese E-Mail gibt es bereits ein Konto. Bitte einloggen.'; }
    elseif (strlen($p1) < 8) $err = 'Bitte mindestens 8 Zeichen.';
    elseif ($p1 !== $p2) $err = 'Die Passwörter stimmen nicht überein.';
    else {
      pg_user_add($inv['email'], $p1, $inv['role'] ?? 'editor', $name);
      pg_invite_delete($token);
      session_regenerate_id(true);
      pg_login_user(['email'=>$inv['email'], 'role'=>$inv['role'] ?? 'editor']);
      header('Location: index.php'); exit;
    }
  }
  pg_view_head('Registrieren');
  echo '<div class="auth"><div class="auth-card">';
  echo '<div class="brand">' . pg_brand_mark() . '<span>PLANI<span class="grad">GAMES</span> · Admin</span></div>';
  echo '<h1>Konto erstellen</h1>';
  echo '<p class="muted">Du wurdest als Teammitglied eingeladen. Lege dein Passwort fest für:</p>';
  echo '<p style="margin:.3rem 0 0;font-weight:600">' . pg_h($inv['email']) . '</p>';
  if ($err) echo '<p class="err">' . pg_h($err) . '</p>';
  echo '<form method="post"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">';
  echo '<input type="hidden" name="token" value="' . pg_h($token) . '">';
  echo '<input type="text" name="name" placeholder="Dein Name" autofocus>';
  echo '<input type="password" name="pw" placeholder="Passwort (min. 8 Zeichen)" required>';
  echo '<input type="password" name="pw2" placeholder="Passwort wiederholen" required>';
  echo '<button class="btn-primary" type="submit">Konto erstellen &amp; loslegen</button></form>';
  echo '</div></div>'; pg_view_foot(); exit;
}

/* ---- Ersteinrichtung: ersten Owner anlegen ---- */
if (!pg_users_exist()) {
  $err = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $p1 = $_POST['pw'] ?? ''; $p2 = $_POST['pw2'] ?? '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Bitte gib eine gültige E-Mail-Adresse ein.';
    elseif (strlen($p1) < 8) $err = 'Bitte mindestens 8 Zeichen.';
    elseif ($p1 !== $p2) $err = 'Die Passwörter stimmen nicht überein.';
    else {
      pg_user_add($email, $p1, 'owner', $name);
      session_regenerate_id(true);
      pg_login_user(['email'=>$email, 'role'=>'owner']);
      header('Location: index.php'); exit;
    }
  }
  pg_view_head('Einrichten');
  echo '<div class="auth"><div class="auth-card">';
  echo '<div class="brand">' . pg_brand_mark() . '<span>PLANI<span class="grad">GAMES</span> · Admin</span></div>';
  echo '<h1>Willkommen! Erstelle dein Konto</h1>';
  echo '<p class="muted">Das ist das Owner-Konto. Du kannst später weitere Teammitglieder per E-Mail einladen.</p>';
  if ($err) echo '<p class="err">' . pg_h($err) . '</p>';
  echo '<form method="post"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">';
  echo '<input type="text" name="name" placeholder="Dein Name" autofocus>';
  echo '<input type="email" name="email" placeholder="E-Mail-Adresse" required>';
  echo '<input type="password" name="pw" placeholder="Passwort (min. 8 Zeichen)" required>';
  echo '<input type="password" name="pw2" placeholder="Passwort wiederholen" required>';
  echo '<button class="btn-primary" type="submit">Konto anlegen &amp; starten</button></form>';
  echo '</div></div>'; pg_view_foot(); exit;
}

/* ---- Login (mit optionalem 2-Faktor-Schritt) ---- */
if (!pg_logged_in()) {
  if (isset($_GET['cancel'])) { unset($_SESSION['pg_2fa']); header('Location: index.php'); exit; }
  $err = '';
  // 2FA-Wartezustand abgelaufen? (5 Minuten)
  if (!empty($_SESSION['pg_2fa']) && ($_SESSION['pg_2fa']['time'] ?? 0) < time() - 300) unset($_SESSION['pg_2fa']);
  $stage = !empty($_SESSION['pg_2fa']['email']) ? '2fa' : 'login';

  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    $lock = pg_login_locked();
    if ($lock > 0) {
      $err = 'Zu viele Fehlversuche. Bitte in ' . ceil($lock / 60) . ' Minute(n) erneut versuchen.';
    } elseif (isset($_POST['twofa'])) {
      // Zweiter Schritt: TOTP- oder Backup-Code prüfen
      $pend = $_SESSION['pg_2fa'] ?? null;
      $u = $pend ? pg_user_find($pend['email']) : null;
      if (!$u || !pg_user_has_2fa($u)) { unset($_SESSION['pg_2fa']); $stage = 'login'; $err = 'Sitzung abgelaufen. Bitte erneut anmelden.'; }
      else {
        $code = (string) ($_POST['code'] ?? '');
        $okCode = pg_totp_verify($u['totp'], $code, 4, $u['totp_skew'] ?? 0);
        $okBackup = false;
        if (!$okCode) { $okBackup = pg_backup_code_consume($u, $code); if ($okBackup) pg_user_update($u['email'], ['totp_backup' => $u['totp_backup']]); }
        if ($okCode || $okBackup) {
          pg_login_clear(); unset($_SESSION['pg_2fa']); session_regenerate_id(true); pg_login_user($u);
          if (!empty($_POST['trust_device'])) pg_trusted_remember($u['email']);   // Gerät merken
          pg_log_activity('login', ($u['email'] ?? '') . ($okBackup ? ' · Backup-Code' : ' · 2FA'));
          header('Location: index.php'); exit;
        }
        pg_login_record_fail(); $stage = '2fa'; $err = 'Code ungültig. Bitte erneut versuchen.'; usleep(400000);
      }
    } else {
      // Erster Schritt: E-Mail + Passwort
      $u = pg_user_check(trim($_POST['email'] ?? ''), $_POST['pw'] ?? '');
      if ($u && pg_user_has_2fa($u) && pg_trusted_current($u)) {
        // Vertrautes Gerät -> zweiten Faktor überspringen (Passwort war ja korrekt)
        pg_login_clear(); session_regenerate_id(true); pg_login_user($u);
        pg_log_activity('login', ($u['email'] ?? '') . ' · vertrautes Gerät');
        header('Location: index.php'); exit;
      } elseif ($u && pg_user_has_2fa($u)) {
        $_SESSION['pg_2fa'] = ['email' => $u['email'], 'time' => time()]; $stage = '2fa';
      } elseif ($u) {
        pg_login_clear(); session_regenerate_id(true); pg_login_user($u);
        pg_log_activity('login', $u['email'] ?? '');
        header('Location: index.php'); exit;
      } else {
        pg_login_record_fail(); $err = 'E-Mail oder Passwort falsch.'; usleep(400000);
      }
    }
  }

  pg_view_head('Login');
  echo '<div class="auth"><div class="auth-card">';
  echo '<div class="brand">' . pg_brand_mark() . '<span>PLANI<span class="grad">GAMES</span> · Admin</span></div>';
  if ($stage === '2fa') {
    echo '<h1>Bestätigung</h1>';
    echo '<p class="muted" style="margin:-.4rem 0 1rem;font-size:.88rem">Gib den 6-stelligen Code aus deiner Authenticator-App ein.</p>';
    if ($err) echo '<p class="err">' . pg_h($err) . '</p>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="twofa" value="1">';
    echo '<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 \-]*" maxlength="9" placeholder="123 456" required autofocus class="otp-input">';
    echo '<label class="trust-row"><input type="checkbox" name="trust_device" value="1"> Diesem Gerät vertrauen (30 Tage) – kein Code beim nächsten Mal</label>';
    echo '<button class="btn-primary" type="submit">Anmelden</button></form>';
    echo '<p class="muted" style="margin-top:1rem;font-size:.82rem">Kein Zugriff auf die App? Gib einen deiner <b>Wiederherstellungscodes</b> ein.</p>';
    echo '<p style="margin-top:.6rem"><a class="muted" style="font-size:.82rem" href="index.php?cancel=1">← Andere Anmeldung</a></p>';
  } else {
    echo '<h1>Anmelden</h1>';
    if ($err) echo '<p class="err">' . pg_h($err) . '</p>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">';
    echo '<input type="email" name="email" placeholder="E-Mail-Adresse" required autofocus>';
    echo '<input type="password" name="pw" placeholder="Passwort" required>';
    echo '<button class="btn-primary" type="submit">Einloggen</button></form>';
    echo '<p class="muted" style="margin-top:1rem;font-size:.85rem">Per Einladung hier? Nutze den Link aus deiner E-Mail.</p>';
  }
  echo '</div></div>'; pg_view_foot(); exit;
}

// Ab hier: eingeloggt. Tägliches Auto-Backup anstoßen (cron-frei, idempotent).
if (pg_is_owner()) pg_backup_auto_maybe();

/* ---- Übersetzung (Deutsch ist die Vorlage) ---- */
if (in_array($action, ['tr_save', 'tr_sync', 'tr_one', 'tr_settings'], true)) {
  $json = $action !== 'tr_save';
  $fail = function ($code, $msg) use ($json) {
    http_response_code($code);
    if ($json) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE)); }
    exit($msg);
  };
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') $fail(405, 'Nur per Formular.');
  pg_csrf_check();
  if ($action === 'tr_settings') {
    if (!pg_can('studio') && !pg_is_owner()) $fail(403, 'Keine Berechtigung.');
    $ok = pg_tr_settings_save(['auto' => !empty($_POST['auto'])]);
    unset($_SESSION['pg_tr_pend']);
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode(['ok' => (bool) $ok, 'auto' => !empty($_POST['auto'])]));
  }
  $key = (string) ($_POST['collection'] ?? '');
  if (!isset($SCHEMA[$key]) || empty($SCHEMA[$key]['file'])) $fail(404, 'Unbekannter Bereich.');
  if (!pg_can($key)) $fail(403, 'Keine Berechtigung für diesen Bereich.');
  $scope = preg_replace('/[^\w.@#\-]/u', '', (string) ($_POST['scope'] ?? ''));
  if ($scope !== '' && strpos($scope, $key === 'games' ? 'games.' : '') !== 0) $scope = '';

  if ($action === 'tr_save') {
    [$ok, $n] = pg_tr_save($SCHEMA, $key, $_POST['tr'] ?? [], $_POST['trh'] ?? [], $_POST['trok'] ?? []);
    if ($ok && $n) pg_log_activity('Gespeichert', $SCHEMA[$key]['label'] . ' (EN · ' . $n . ' Text' . ($n === 1 ? '' : 'e') . ')');
    unset($_SESSION['pg_tr_pend']);
    $back = (string) ($_POST['back'] ?? '');
    if (!preg_match('/^index\.php\?[\w=&%.@#\-]*$/', $back)) $back = 'index.php?collection=' . rawurlencode($key) . '&lang=en';
    if (isset($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => (bool) $ok, 'changed' => $n, 'time' => date('H:i')])); }
    header('Location: ' . $back . ($ok ? '&saved=1' : '&error=1')); exit;
  }
  // lange Übersetzungsläufe dürfen andere Admin-Seiten nicht blockieren
  session_write_close();
  header('Content-Type: application/json; charset=utf-8');
  if ($action === 'tr_one') {
    $ip = (string) ($_POST['ip'] ?? '');
    $hit = null;
    foreach (pg_tr_state($SCHEMA, $key, $scope)['leaves'] as $l) if ($l['ip'] === $ip) { $hit = $l; break; }
    if (!$hit) $fail(404, 'Text nicht gefunden – bitte Seite neu laden.');
    @set_time_limit(70);
    $en = pg_translate_try($hit['de'], 'de', 'en', microtime(true) + 25);
    $err = $en === null ? ($GLOBALS['pg_tr_err'] ?? ['kind' => 'offline', 'detail' => '']) : null;
    if ($en !== null || $err['kind'] !== 'time') pg_tr_note($en !== null || (int) ($GLOBALS['pg_tr_work'] ?? 0) > 0, $err && $err['kind'] !== 'reject' ? $err : null,
                                                          $err && $err['kind'] === 'reject' ? [$hit['h'] => (string) $err['detail']] : [], $en !== null ? [$hit['h']] : []);
    $until = (int) (pg_tr_run()['pause_until'] ?? 0);
    exit(json_encode($en === null ? ['ok' => false, 'kind' => $err['kind'], 'error' => pg_tr_why($err['kind'], $until)]
                                  : ['ok' => true, 'en' => $en, 'h' => $hit['h']], JSON_UNESCAPED_UNICODE));
  }
  // tr_sync: nur ein Lauf gleichzeitig (z. B. zwei offene Tabs)
  $lk = @fopen(PG_DATA_DIR . '/.i18n-sync.lock', 'c');
  if ($lk && !flock($lk, LOCK_EX | LOCK_NB)) exit(json_encode(['ok' => true, 'busy' => true]));
  $mode = in_array($_POST['mode'] ?? '', ['auto', 'force', 'confirm'], true) ? $_POST['mode'] : 'auto';
  if ($mode === 'force' && !empty($_POST['first'])) pg_backup_write('safety');   // vor „Alles neu übersetzen“ sichern
  $res = pg_tr_sync($SCHEMA, $key, $scope, $mode, (array) ($_POST['ips'] ?? []), 14, !empty($_POST['manual']), (array) ($_POST['ex'] ?? []));
  if ($res['done'] > 0) pg_log_activity($mode === 'confirm' ? 'Übersetzung bestätigt' : 'Automatisch übersetzt', $SCHEMA[$key]['label'] . ' (EN · ' . $res['done'] . ' Text' . ($res['done'] === 1 ? '' : 'e') . ')');
  if ($lk) { flock($lk, LOCK_UN); fclose($lk); }
  exit(json_encode($res, JSON_UNESCAPED_UNICODE));
}

/* ---- Warteliste anschreiben: Vorschau, Testmail, Versand in Etappen ---- */
if (in_array($action, ['wl_preview', 'wl_test', 'wl_start', 'wl_step'], true)) {
  if (!pg_logged_in() || !pg_can('subscribers') || !pg_can('mail')) { http_response_code(403); exit('Keine Berechtigung.'); }
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
  pg_csrf_check();
  $scope = pg_adm_wl_scope_lib($_POST['scope'] ?? '');
  $opts = ['card' => !empty($_POST['card']), 'optin' => !empty($_POST['optin']), 'keys' => !empty($_POST['keys']) && pg_is_owner(),
           'platform' => trim((string) ($_POST['platform'] ?? '')), 'sig' => (string) ($_POST['sig'] ?? '')];
  $subject = trim((string) ($_POST['subject'] ?? ''));
  $html = (string) ($_POST['message_html'] ?? '');
  $empty = trim(strip_tags($html)) === '' && strpos($html, '[[spiel:') === false;
  if ($action === 'wl_preview') {
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; img-src https: http: data:; style-src 'unsafe-inline'");
    $sample = $opts['keys'] ? ['key' => 'ABCDE-FGHIJ-KLMNO', 'platform' => $opts['platform'] !== '' ? $opts['platform'] : 'Steam'] : null;
    echo pg_wl_mail_html($empty ? '<p>Hier steht deine Nachricht …</p>' : $html, $scope, 'beispiel@warteliste.de', 1, $sample, $opts);
    exit;
  }
  header('Content-Type: application/json; charset=utf-8');
  if ($action === 'wl_step') {
    session_write_close();
    exit(json_encode(pg_wl_campaign_step(preg_replace('/[^a-f0-9]/', '', (string) ($_POST['id'] ?? ''))), JSON_UNESCAPED_UNICODE));
  }
  if ($subject === '' || $empty) exit(json_encode(['ok' => false, 'error' => 'Betreff und Nachricht dürfen nicht leer sein.']));
  $gTitle = (string) ((pg_mail_game_info($scope) ?? [])['title'] ?? $scope);
  if ($action === 'wl_test') {
    $me = pg_current_email();
    [$fName, $fEmail, $fReply] = pg_mail_sender($opts['sig']);
    $sample = $opts['keys'] ? ['key' => 'TEST-KEY-12345', 'platform' => $opts['platform'] !== '' ? $opts['platform'] : 'Steam'] : null;
    $ok = pg_send_mail($me, '[Test] ' . strtr($subject, ['{platz}' => '1', '{spiel}' => $gTitle]), pg_wl_mail_html($html, $scope, $me, 1, $sample, $opts), $fReply, ['from_name' => $fName, 'from_email' => $fEmail]);
    exit(json_encode(['ok' => (bool) $ok, 'to' => $me, 'error' => $ok ? '' : 'Testmail konnte nicht gesendet werden – bitte SMTP-Einstellungen prüfen.'], JSON_UNESCAPED_UNICODE));
  }
  // wl_start: Empfänger festlegen und Versand anlegen (gesendet wird in Etappen über wl_step)
  $mode = in_array($_POST['mode'] ?? '', ['all', 'new', 'top'], true) ? $_POST['mode'] : 'all';
  $rcpt = pg_wl_recipients($scope, $mode, (int) ($_POST['n'] ?? 0));
  if ($opts['keys']) { $avail = pg_wl_keys_available($scope, $opts['platform']); if ($avail < count($rcpt)) $rcpt = array_slice($rcpt, 0, $avail); }
  if (!$rcpt) exit(json_encode(['ok' => false, 'error' => $opts['keys'] ? 'Keine freien Keys vorhanden.' : 'Keine Empfänger ausgewählt.'], JSON_UNESCAPED_UNICODE));
  $id = bin2hex(random_bytes(6));
  $camp = pg_wl_campaigns();
  $camp[$id] = ['scope' => $scope, 'title' => $gTitle, 'subject' => $subject, 'html' => pg_mail_sanitize_html($html), 'opts' => $opts,
                'recipients' => $rcpt, 'sent' => [], 'failed' => [], 'skipped' => [], 'created' => date('c'), 'by' => pg_current_email()];
  pg_wl_campaigns_save($camp);
  exit(json_encode(['ok' => true, 'id' => $id, 'total' => count($rcpt)]));
}

/* ---- Warteliste anschreiben: Seite ---- */
if (($_GET['view'] ?? '') === 'waitlist_mail') {
  if (!pg_can('subscribers') || !pg_can('mail')) { header('Location: index.php?view=waitlist'); exit; }
  require_once __DIR__ . '/view-waitlist-mail.php';
  pg_wl_mail_view($SCHEMA);
  exit;
}

/* ---- Devlog & Team: Einträge anlegen, duplizieren, löschen, sortieren ---- */
if (in_array($action, ['item_create', 'item_duplicate', 'item_delete', 'items_reorder'], true)) {
  $key = (string) ($_POST['collection'] ?? '');
  if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !pg_item_list_key($key)) { header('Location: index.php'); exit; }
  pg_csrf_check();
  if (!pg_can($key)) { http_response_code(403); exit('Keine Berechtigung.'); }
  $to = fn($item, $q = '') => 'index.php?collection=' . $key . ($item !== '' ? '&item=' . rawurlencode($item) : '') . $q;
  if ($action === 'items_reorder') {
    header('Content-Type: application/json');
    exit(json_encode(['ok' => $key === 'team' && pg_items_reorder($SCHEMA, $key, json_decode((string) ($_POST['order'] ?? '[]'), true))]));
  }
  if ($action === 'item_create') {
    [$ok, $res] = pg_item_create($SCHEMA, $key, $_POST['title'] ?? '', (string) ($_POST['game'] ?? ''));
    header('Location: ' . ($ok ? $to($res, '&created=1') : $to('', '&ierr=' . rawurlencode($res)))); exit;
  }
  $args = [$SCHEMA, $key, (int) ($_POST['idx'] ?? -1), (string) ($_POST['orig'] ?? ''), (string) ($_POST['fp'] ?? '')];
  if ($action === 'item_duplicate') {
    [$ok, $res] = pg_item_duplicate(...$args);
    header('Location: ' . ($ok ? $to($res, '&duplicated=1') : $to((string) ($_POST['orig'] ?? ''), '&ierr=' . rawurlencode($res)))); exit;
  }
  [$ok, $res] = pg_item_delete(...$args);
  header('Location: ' . ($ok ? $to('', '&deleted=' . rawurlencode($res)) : $to((string) ($_POST['orig'] ?? ''), '&ierr=' . rawurlencode($res)))); exit;
}

/* ---- Spiele: Aktionen der Spiele-Verwaltung (Master-Detail) ---- */
if (in_array($action, ['game_create', 'game_duplicate', 'game_delete', 'game_rename', 'games_reorder'], true)) {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php?collection=games'); exit; }
  pg_csrf_check();
  if (!pg_can('games')) { http_response_code(403); exit('Keine Berechtigung.'); }
  $gIdx = (int) ($_POST['idx'] ?? -1); $gOrig = (string) ($_POST['orig'] ?? '');
  $back = fn($slug, $q = '') => 'index.php?collection=games' . ($slug !== '' ? '&game=' . rawurlencode($slug) : '') . $q;
  if ($action === 'games_reorder') {
    header('Content-Type: application/json');
    $order = json_decode((string) ($_POST['order'] ?? '[]'), true);
    echo json_encode(['ok' => is_array($order) && pg_games_reorder($order)]);
    exit;
  }
  if ($action === 'game_create') {
    [$ok, $res] = pg_game_create($SCHEMA, $_POST['title'] ?? '');
    header('Location: ' . ($ok ? $back($res, '&created=1') : $back('', '&gerr=' . rawurlencode($res)))); exit;
  }
  if ($action === 'game_duplicate') {
    [$ok, $res] = pg_game_duplicate($gIdx, $gOrig);
    header('Location: ' . ($ok ? $back($res, '&duplicated=1') : $back($gOrig, '&gerr=' . rawurlencode($res)))); exit;
  }
  if ($action === 'game_delete') {
    [$ok, $res] = pg_game_delete($gIdx, $gOrig);
    header('Location: ' . ($ok ? $back('', '&deleted=' . rawurlencode($res)) : $back($gOrig, '&gerr=' . rawurlencode($res)))); exit;
  }
  if ($action === 'game_rename') {
    [$ok, $res] = pg_game_rename($gIdx, $gOrig, $_POST['slug'] ?? '');
    if (!$ok) { header('Location: ' . $back($gOrig, '&tab=settings&gerr=' . rawurlencode($res))); exit; }
    $c = $res['counts'];
    header('Location: ' . $back($res['new'], '&tab=settings&renamed=' . rawurlencode($res['old'])
      . '&mc=' . rawurlencode(implode(',', [$c['waitlist'], $c['suggestions'], $c['board'], $c['posts'], $c['views'], $c['en']])))); exit;
  }
}

/* ---- Speichern ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
  pg_csrf_check();
  $key = $_POST['collection'] ?? '';
  if (!isset($SCHEMA[$key])) { http_response_code(404); exit('Unbekannter Bereich.'); }
  if (!pg_can($key)) { http_response_code(403); exit('Keine Berechtigung für diesen Bereich.'); }
  // Englisch wird ausschließlich über die Übersetzungs-Ansicht gespeichert (Deutsch ist die Vorlage)
  $lang = 'de';

  // Spiele: es wird nur DAS bearbeitete Spiel gespeichert – alle anderen bleiben unangetastet
  if ($key === 'games' && isset($_POST['game_orig'])) {
    $gIdx = (int) ($_POST['game_idx'] ?? -1); $gOrig = (string) $_POST['game_orig'];
    [$ok, $res] = pg_game_save_de($SCHEMA, $gIdx, $gOrig, $_POST['g'] ?? []);
    if ($ok) pg_log_activity('Gespeichert', 'Spiele · ' . (is_array($res) ? ($res['title'] ?? $gOrig) : $gOrig) . ' (' . strtoupper($lang) . ')');
    if (isset($_POST['ajax'])) {
      header('Content-Type: application/json');
      echo json_encode(['ok' => (bool) $ok, 'time' => date('H:i'), 'error' => $ok ? '' : (is_string($res) ? $res : 'Speichern fehlgeschlagen'),
        'tr_pending' => $ok ? pg_tr_pending_all($SCHEMA) : (object) []]);
      exit;
    }
    $tab = preg_replace('/[^a-z]/', '', (string) ($_POST['game_tab'] ?? ''));
    header('Location: index.php?collection=games&game=' . rawurlencode($gOrig) . '&lang=' . $lang . ($tab !== '' ? '&tab=' . $tab : '')
      . ($ok ? '&saved=1' : '&gerr=' . rawurlencode(is_string($res) ? $res : 'Speichern fehlgeschlagen')));
    exit;
  }
  // Devlog & Team: nur DER bearbeitete Eintrag wird gespeichert
  if (pg_item_list_key($key) && isset($_POST['item_orig'])) {
    $r = pg_item_save($SCHEMA, $key, (int) ($_POST['item_idx'] ?? -1), (string) $_POST['item_orig'], (string) ($_POST['item_fp'] ?? ''), $_POST['it'] ?? [], !isset($_POST['ajax']));
    if ($r['ok']) pg_log_activity('Gespeichert', $SCHEMA[$key]['label'] . ' · ' . $r['title'] . ($r['sent'] ? ' · Newsletter an ' . $r['sent'] : ''));
    if (isset($_POST['ajax'])) {
      header('Content-Type: application/json');
      echo json_encode($r['ok'] ? ['ok' => true, 'time' => date('H:i'), 'fp' => $r['fp'], 'item_key' => $r['key'], 'sent' => $r['sent'], 'note' => $r['note'], 'tr_pending' => pg_tr_pending_all($SCHEMA)]
                                : ['ok' => false, 'error' => $r['error']], JSON_UNESCAPED_UNICODE);
      exit;
    }
    header('Location: index.php?collection=' . $key . '&item=' . rawurlencode($r['ok'] ? $r['key'] : (string) $_POST['item_orig'])
      . ($r['ok'] ? '&saved=1' . ($r['sent'] ? '&sent=' . $r['sent'] : '') : '&ierr=' . rawurlencode($r['error'])));
    exit;
  }
  $data = pg_normalize_fields($SCHEMA[$key]['fields'], $_POST['d'] ?? []);
  // Bereiche mit eigener Admin-Seite (z. B. Press Kit) werden dort gespeichert – hier unverändert übernehmen
  $pgOld = null;
  foreach ($SCHEMA[$key]['fields'] as $pgF) {
    if (empty($pgF['page']) || empty($pgF['name'])) continue;
    if ($pgOld === null) $pgOld = pg_load_json($SCHEMA[$key]['file']);
    if (is_array($pgOld) && array_key_exists($pgF['name'], $pgOld)) $data[$pgF['name']] = $pgOld[$pgF['name']];
  }

  // Auto-Newsletter: veröffentlichte Patchnotes mit "notify" einmalig versenden (nur DE-Basis)
  $sentCount = 0;
  if ($key === 'patchnotes' && $lang === 'de' && isset($data['posts']) && is_array($data['posts'])) {
    $old = pg_load_json($SCHEMA[$key]['file']);
    $oldNotified = [];
    foreach (($old['posts'] ?? []) as $op) if (!empty($op['slug'])) $oldNotified[$op['slug']] = $op['notified'] ?? '';
    foreach ($data['posts'] as &$post) {
      $slug = $post['slug'] ?? '';
      $already = $oldNotified[$slug] ?? '';
      $post['notified'] = $already;   // bisherigen Status erhalten (nicht im Schema -> sonst verloren)
      $isPublic = empty($post['draft']) && (empty($post['publishAt']) || strtotime($post['publishAt']) <= time());
      if (!empty($post['notify']) && $isPublic && $already === '') {
        $n = pg_newsletter_send_post($post);
        if ($n > 0) { $post['notified'] = date('c'); $sentCount += $n; }
      }
    }
    unset($post);
  }

  // Papierkorb: entfernte Einträge (nur DE-Basis) vor dem Überschreiben sichern
  $trashField = pg_trash_field($key);
  if ($trashField && $lang === 'de') {
    pg_trash_capture($key, $trashField, pg_load_json($SCHEMA[$key]['file']), $data);
  }

  $ok = pg_save_json(pg_lang_file($SCHEMA[$key]['file'], $lang), $data);
  if ($ok) pg_log_activity('Gespeichert', $SCHEMA[$key]['label'] . ' (' . strtoupper($lang) . ')' . ($sentCount ? ' · Newsletter an ' . $sentCount : ''));
  // Autosave/AJAX: JSON zurückgeben statt Redirect
  if (isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => $ok, 'sent' => $sentCount, 'time' => date('H:i'), 'tr_pending' => $ok ? pg_tr_pending_all($SCHEMA) : (object) []]);
    exit;
  }
  $extra = $sentCount > 0 ? '&sent=' . $sentCount : '';
  $sxTab = preg_replace('/[^a-z0-9\-]/', '', (string) ($_POST['sx_tab'] ?? ''));
  if ($sxTab !== '') $extra .= '&tab=' . $sxTab;                       // zurück zum geöffneten Abschnitt
  header('Location: index.php?collection=' . urlencode($key) . '&lang=' . $lang . ($ok ? '&saved=1' : '&error=1') . $extra);
  exit;
}


/* ---- Backup: Export (alle Inhalte als eine Datei) ---- */
if ($action === 'backup_export') {
  if (!pg_is_owner()) { http_response_code(403); exit('Keine Berechtigung.'); }
  $json = json_encode(pg_backup_build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  $fname = 'planigames-backup-' . date('Y-m-d-Hi') . '.json';
  header('Content-Type: application/json; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $fname . '"');
  header('Content-Length: ' . strlen($json));
  echo $json; exit;
}

/* ---- Backup: gespeicherten Snapshot herunterladen ---- */
if ($action === 'backup_download') {
  if (!pg_is_owner()) { http_response_code(403); exit('Keine Berechtigung.'); }
  $name = (string) ($_GET['file'] ?? '');
  $path = PG_BACKUP_DIR . '/' . $name;
  if (!pg_backup_name_ok($name) || !is_file($path)) { http_response_code(404); exit('Nicht gefunden.'); }
  header('Content-Type: application/json; charset=utf-8');
  header('Content-Disposition: attachment; filename="planigames-' . $name . '"');
  header('Content-Length: ' . filesize($path));
  readfile($path); exit;
}

/* ---- Backup: jetzt sichern / Snapshot wiederherstellen / löschen ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['backup_now']) || isset($_POST['restore_backup']) || isset($_POST['delete_backup']))) {
  if (!pg_is_owner()) { http_response_code(403); exit('Keine Berechtigung.'); }
  pg_csrf_check();
  if (isset($_POST['backup_now'])) {
    $name = pg_backup_write('manual');
    $_SESSION['pg_backup_msg'] = $name ? ['ok', '✓ Snapshot gespeichert: ' . $name] : ['err', 'Konnte nicht speichern (Schreibrechte am Ordner data/backups prüfen).'];
  } else {
    $name = (string) ($_POST['file'] ?? '');
    $path = PG_BACKUP_DIR . '/' . $name;
    if (!pg_backup_name_ok($name) || !is_file($path)) {
      $_SESSION['pg_backup_msg'] = ['err', 'Backup nicht gefunden.'];
    } elseif (isset($_POST['delete_backup'])) {
      @unlink($path);
      $_SESSION['pg_backup_msg'] = ['ok', 'Snapshot gelöscht.'];
    } else { // restore_backup
      $data = json_decode((string) file_get_contents($path), true);
      $n = 0;
      if (is_array($data) && isset($data['files']) && is_array($data['files'])) {
        foreach ($data['files'] as $fn => $content) {
          $base = basename((string) $fn);
          if (pg_backup_allowed($base) && is_string($content) && @file_put_contents(PG_DATA_DIR . '/' . $base, $content) !== false) $n++;
        }
      }
      if ($n > 0) pg_log_activity('Backup wiederhergestellt', $name . ' (' . $n . ' Dateien)');
      $_SESSION['pg_backup_msg'] = $n > 0 ? ['ok', '✓ Wiederhergestellt aus ' . $name . ': ' . $n . ' Dateien.'] : ['err', 'Backup enthielt keine gültigen Inhalte.'];
    }
  }
  header('Location: index.php?view=backup'); exit;
}

/* ---- Backup: Import (Inhalte aus einer Backup-Datei wiederherstellen) ---- */
if ($action === 'backup_import' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!pg_is_owner()) { http_response_code(403); exit('Keine Berechtigung.'); }
  pg_csrf_check();
  $msg = null;
  if (empty($_FILES['backup']['tmp_name']) || !is_uploaded_file($_FILES['backup']['tmp_name'])) {
    $msg = ['err', 'Keine Datei empfangen. Bitte eine Backup-Datei auswählen.'];
  } else {
    $data = json_decode((string) file_get_contents($_FILES['backup']['tmp_name']), true);
    if (!is_array($data) || (($data['_meta']['app'] ?? '') !== 'PLANIGAMES') || !isset($data['files']) || !is_array($data['files'])) {
      $msg = ['err', 'Das ist keine gültige PLANIGAMES-Backup-Datei.'];
    } else {
      $n = 0;
      foreach ($data['files'] as $name => $content) {
        $base = basename((string) $name);
        if (!pg_backup_allowed($base) || !is_string($content)) continue;
        if (@file_put_contents(PG_DATA_DIR . '/' . $base, $content) !== false) $n++;
      }
      if ($n > 0) pg_log_activity('Backup eingespielt', $n . ' Dateien');
      $msg = $n > 0
        ? ['ok', '✓ Backup eingespielt: ' . $n . ' Datei' . ($n === 1 ? '' : 'en') . ' wiederhergestellt.']
        : ['err', 'Die Datei enthielt keine gültigen Inhalte.'];
    }
  }
  $_SESSION['pg_backup_msg'] = $msg;
  header('Location: index.php?view=backup'); exit;
}

/* ---- Newsletter-Abos: CSV-Export ---- */
if ($action === 'subscribers_csv') {
  if (!pg_can('subscribers')) { http_response_code(403); exit('Keine Berechtigung.'); }
  $list = pg_load_json(PG_DATA_DIR . '/subscribers.json');
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="newsletter-abos.csv"');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['email', 'date', 'source']);
  foreach ($list as $r) fputcsv($out, [$r['email'] ?? '', $r['date'] ?? '', $r['source'] ?? '']);
  fclose($out); exit;
}

/* ---- Newsletter-Abos: leeren ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_subscribers'])) {
  pg_csrf_check();
  if (!pg_can('subscribers')) { http_response_code(403); exit('Keine Berechtigung.'); }
  pg_save_json(PG_DATA_DIR . '/subscribers.json', []);
  header('Location: index.php?view=subscribers&cleared=1'); exit;
}

/* ---- Newsletter-Abos: Ansicht ---- */
if (($_GET['view'] ?? '') === 'subscribers') {
  if (!pg_can('subscribers')) { header('Location: index.php'); exit; }
  require_once __DIR__ . '/view-community.php';
  pg_subscribers_view($SCHEMA);
  exit;
}

/* ---- Beta-Warteliste / Vorschläge: Bereich-Helfer ---- */
/* Bereich (scope) → Anzeigename: Spieltitel oder „Startseite". (einmal pro Request gecacht) */
function pg_scope_labels(){
  static $map = null;
  if ($map !== null) return $map;
  $map = ['' => '🏠 Startseite'];
  $g = pg_load_json(PG_DATA_DIR . '/games.json');
  foreach (($g['games'] ?? []) as $game) {
    $slug = strtolower(trim((string) ($game['slug'] ?? '')));
    if ($slug !== '') $map[$slug] = '🎮 ' . ($game['title'] ?? $slug);
  }
  return $map;
}
function pg_scope_label($scope){
  $scope = strtolower(trim((string) $scope));
  $m = pg_scope_labels();
  return $m[$scope] ?? ('🎮 ' . $scope);
}

/* ---- Beta-Warteliste: Ranking-Helfer (pro Bereich, gespiegelt aus waitlist.php) ---- */
function pg_adm_wl_scope($raw){ return preg_replace('/[^a-z0-9\-]/', '', strtolower((string) $raw)); }
function pg_adm_wl_referrals($scoped, $code){
  if ($code === '') return 0;
  $n = 0; foreach ($scoped as $e) if (($e['ref'] ?? '') === $code) $n++;
  return $n;
}
function pg_adm_wl_ranked($scoped){
  $rows = array_values($scoped);
  usort($rows, function ($a, $b) use ($rows) {
    $ra = pg_adm_wl_referrals($rows, $a['code'] ?? '');
    $rb = pg_adm_wl_referrals($rows, $b['code'] ?? '');
    if ($ra !== $rb) return $rb <=> $ra;
    return strcmp((string)($a['date'] ?? ''), (string)($b['date'] ?? ''));
  });
  return $rows;
}
/* Liste → [ scope => ranked rows[] ] (Startseite zuerst, dann alphabetisch) */
function pg_adm_wl_groups($list){
  $byScope = [];
  foreach ($list as $e) {
    if (!is_array($e) || empty($e['email'])) continue;
    $byScope[pg_adm_wl_scope($e['scope'] ?? '')][] = $e;
  }
  uksort($byScope, fn($a, $b) => $a === '' ? -1 : ($b === '' ? 1 : strcmp($a, $b)));
  foreach ($byScope as $sc => $rows) $byScope[$sc] = pg_adm_wl_ranked($rows);
  return $byScope;
}

/* ---- Beta-Warteliste: CSV-Export ---- */
if ($action === 'waitlist_csv') {
  if (!pg_can('subscribers')) { http_response_code(403); exit('Keine Berechtigung.'); }
  $list = pg_load_json(PG_DATA_DIR . '/waitlist.json'); if (!is_array($list)) $list = [];
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="beta-warteliste.csv"');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['bereich', 'position', 'email', 'date', 'referrals', 'code', 'referred_by']);
  foreach (pg_adm_wl_groups($list) as $sc => $ranked) {
    $label = pg_scope_label($sc); $pos = 0;
    foreach ($ranked as $r) {
      $pos++;
      fputcsv($out, [$label, $pos, $r['email'] ?? '', $r['date'] ?? '',
        pg_adm_wl_referrals($ranked, $r['code'] ?? ''), $r['code'] ?? '', $r['ref'] ?? '']);
    }
  }
  fclose($out); exit;
}

/* ---- Beta-Warteliste: leeren ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_waitlist'])) {
  pg_csrf_check();
  if (!pg_can('subscribers')) { http_response_code(403); exit('Keine Berechtigung.'); }
  pg_save_json(PG_DATA_DIR . '/waitlist.json', []);
  header('Location: index.php?view=waitlist&cleared=1'); exit;
}

/* ---- Beta-Warteliste: Ansicht (pro Spiel) ---- */
if (($_GET['view'] ?? '') === 'waitlist') {
  if (!pg_can('subscribers')) { header('Location: index.php'); exit; }
  require_once __DIR__ . '/view-community.php';
  pg_waitlist_view($SCHEMA);
  exit;
}

/* ---- Kontakt-Anfragen: einzeln löschen / alle leeren ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['delete_contact']) || isset($_POST['clear_contacts']))) {
  pg_csrf_check();
  if (!pg_can('contacts')) { http_response_code(403); exit('Keine Berechtigung.'); }
  $list = pg_load_json(PG_DATA_DIR . '/contacts.json');
  if (isset($_POST['clear_contacts'])) {
    $list = [];
  } else {
    $i = (int) ($_POST['idx'] ?? -1);
    if (isset($list[$i])) array_splice($list, $i, 1);
  }
  pg_save_json(PG_DATA_DIR . '/contacts.json', array_values($list));
  header('Location: index.php?view=contacts' . (isset($_POST['clear_contacts']) ? '&cleared=1' : '&deleted=1')); exit;
}

/* ---- Kontakt-Anfrage: Status setzen (offen / beantwortet / erledigt) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_contact_status'])) {
  pg_csrf_check();
  if (!pg_can('contacts')) { http_response_code(403); exit('Keine Berechtigung.'); }
  $list = pg_load_json(PG_DATA_DIR . '/contacts.json');
  $i = (int) ($_POST['idx'] ?? -1);
  $st = (string) ($_POST['status'] ?? '');
  if (isset($list[$i]) && array_key_exists($st, pg_contact_statuses())) {
    $list[$i]['status'] = $st;
    pg_save_json(PG_DATA_DIR . '/contacts.json', $list);
  }
  $fl = trim((string) ($_POST['filter'] ?? ''));
  header('Location: index.php?view=contacts' . ($fl !== '' ? '&filter=' . urlencode($fl) : '') . '&sel=' . $i . '&status_set=1'); exit;
}

/* ---- Devlog-Kommentare: Moderation ---- */
if (($_GET['view'] ?? '') === 'comments' || isset($_POST['approve_comment']) || isset($_POST['unapprove_comment']) || isset($_POST['delete_comment'])) {
  if (!pg_can('contacts')) { header('Location: index.php'); exit; }
  $cfile = PG_DATA_DIR . '/comments.json';
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    $list = pg_load_json($cfile); if (!is_array($list)) $list = [];
    $id = (string) ($_POST['id'] ?? '');
    if (isset($_POST['delete_comment'])) {
      $list = array_values(array_filter($list, fn($c) => ($c['id'] ?? '') !== $id));
    } else {
      $set = isset($_POST['approve_comment']);
      foreach ($list as &$c) if (($c['id'] ?? '') === $id) $c['approved'] = $set;
      unset($c);
    }
    pg_save_json($cfile, $list);
    header('Location: index.php?view=comments'); exit;
  }
  require_once __DIR__ . '/view-community.php';
  pg_comments_view($SCHEMA);
  exit;
}

/* ---- Key-Verteilung (Presse/Streamer) ---- */
if ($action === 'keys_export') {
  if (!pg_is_owner()) { http_response_code(403); exit('Keine Berechtigung.'); }
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="planigames-keys-' . date('Y-m-d') . '.csv"');
  $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, ['Key', 'Spiel', 'Plattform', 'Status', 'Empfänger', 'E-Mail', 'Notiz', 'Datum']);
  foreach (pg_keys_load() as $k) fputcsv($out, [$k['key'] ?? '', $k['game'] ?? '', $k['platform'] ?? '', $k['status'] ?? '', $k['recipient'] ?? '', $k['email'] ?? '', $k['note'] ?? '', substr($k['date'] ?? '', 0, 10)]);
  fclose($out); exit;
}
$pg_keys_posts = ['keys_add', 'key_assign', 'key_redeem', 'key_reset', 'key_del', 'keys_set_game'];
if (($_GET['view'] ?? '') === 'keys' || array_intersect($pg_keys_posts, array_keys($_POST))) {
  if (!pg_is_owner()) { header('Location: index.php'); exit; }
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    $keys = pg_keys_load();
    $id = (string) ($_POST['id'] ?? '');
    $gameOk = function ($g) { $g = strtolower(trim((string) $g)); foreach (pg_games_data('de')['games'] as $x) if (is_array($x) && strtolower((string) ($x['slug'] ?? '')) === $g) return $g; return ''; };
    $extra = '';
    if (isset($_POST['keys_add'])) {
      $platform = trim((string) ($_POST['platform'] ?? '')) ?: 'Steam';
      $game = $gameOk($_POST['game'] ?? '');
      $have = []; foreach ($keys as $k) $have[strtoupper(trim((string) ($k['key'] ?? '')))] = true;
      $added = 0; $dup = 0;
      foreach (preg_split('/\r?\n/', (string) ($_POST['bulk'] ?? '')) as $line) {
        $code = trim($line); if ($code === '') continue;
        $code = mb_substr($code, 0, 80);
        if (!empty($have[strtoupper($code)])) { $dup++; continue; }               // doppelt → überspringen
        $have[strtoupper($code)] = true;
        $keys[] = ['id' => bin2hex(random_bytes(5)), 'key' => $code, 'platform' => $platform, 'game' => $game,
          'status' => 'available', 'recipient' => '', 'email' => '', 'note' => '', 'date' => date('c')];
        $added++;
      }
      if ($added) { pg_keys_save($keys); pg_log_activity('Keys hinzugefügt', $added . '× ' . $platform . ($game !== '' ? ' · ' . $game : '')); }
      $extra = '&added=' . $added . ($dup ? '&dup=' . $dup : '');
    } elseif (isset($_POST['key_assign'])) {
      foreach ($keys as &$k) if (($k['id'] ?? '') === $id) {
        $k['recipient'] = trim((string) ($_POST['recipient'] ?? '')); $k['email'] = trim((string) ($_POST['email'] ?? '')); $k['note'] = trim((string) ($_POST['note'] ?? ''));
        if (isset($_POST['game'])) $k['game'] = $gameOk($_POST['game']);
        $was = $k['status'] ?? 'available';
        if ($was !== 'redeemed') $k['status'] = $k['recipient'] !== '' || $k['email'] !== '' ? 'assigned' : 'available';
        if (($k['status'] ?? '') === 'assigned' && $was !== 'assigned') $k['assignedAt'] = date('c');
      }
      unset($k); pg_keys_save($keys);
    } elseif (isset($_POST['keys_set_game'])) {
      $game = $gameOk($_POST['game'] ?? ''); $n = 0;
      if ($game !== '') {
        foreach ($keys as &$k) { if ($gameOk($k['game'] ?? '') === '') { $k['game'] = $game; $n++; } }
        unset($k); pg_keys_save($keys);
      }
      $extra = '&moved=' . $n; $_POST['ret'] = 'game=' . rawurlencode($game);
    } elseif (isset($_POST['key_redeem'])) {
      foreach ($keys as &$k) if (($k['id'] ?? '') === $id) { $k['status'] = 'redeemed'; $k['redeemedAt'] = date('c'); } unset($k); pg_keys_save($keys);
    } elseif (isset($_POST['key_reset'])) {
      foreach ($keys as &$k) if (($k['id'] ?? '') === $id) { $k['status'] = 'available'; $k['recipient'] = ''; $k['email'] = ''; unset($k['assignedAt'], $k['redeemedAt']); } unset($k); pg_keys_save($keys);
    } elseif (isset($_POST['key_del'])) {
      $keys = array_values(array_filter($keys, fn($k) => ($k['id'] ?? '') !== $id)); pg_keys_save($keys);
    }
    $ret = preg_replace('/[^a-z0-9=&%_\-]/i', '', (string) ($_POST['ret'] ?? ''));
    header('Location: index.php?view=keys' . ($ret !== '' ? '&' . $ret : '') . $extra); exit;
  }
  require_once __DIR__ . '/view-keys.php';
  pg_keys_view($SCHEMA);
  exit;
}

/* ---- Vorschlagsbox: Moderation ---- */
if (($_GET['view'] ?? '') === 'suggestions' || isset($_POST['approve_sugg']) || isset($_POST['del_sugg']) || isset($_POST['sugg_status'])) {
  if (!pg_can('contacts')) { header('Location: index.php'); exit; }
  $sfile = PG_DATA_DIR . '/suggestions.json';
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    $list = pg_load_json($sfile); if (!is_array($list)) $list = [];
    $id = (string) ($_POST['id'] ?? '');
    if (isset($_POST['del_sugg'])) {
      $list = array_values(array_filter($list, fn($s) => ($s['id'] ?? '') !== $id));
    } elseif (isset($_POST['approve_sugg'])) {
      foreach ($list as &$s) if (($s['id'] ?? '') === $id) $s['approved'] = true; unset($s);
    } elseif (isset($_POST['sugg_status'])) {
      $st = (string) ($_POST['status'] ?? 'open');
      if (in_array($st, ['open', 'planned', 'done'], true)) { foreach ($list as &$s) if (($s['id'] ?? '') === $id) $s['status'] = $st; unset($s); }
    }
    pg_save_json($sfile, $list);
    $ret = preg_replace('/[^a-z0-9=&%\-]/i', '', (string) ($_POST['ret'] ?? ''));
    header('Location: index.php?view=suggestions' . ($ret !== '' ? '&' . $ret : '')); exit;
  }
  require_once __DIR__ . '/view-community.php';
  pg_suggestions_view($SCHEMA);
  exit;
}

/* ---- Schnellantwort-Vorlagen: speichern ---- */
$pg_tpl_field = ['name'=>'templates','label'=>'Schnellantwort-Vorlagen','widget'=>'list','summary'=>'title','label_singular'=>'Vorlage',
  'hint'=>'Textbausteine für wiederkehrende Antworten. Im E-Mail-Postfach unter „Verfassen" einfügbar.','fields'=>[
    ['name'=>'title','label'=>'Titel','widget'=>'string','hint'=>'Kurzname, z. B. „Danke für Feedback".'],
    ['name'=>'body','label'=>'Text','widget'=>'text'],
  ]];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_templates'])) {
  pg_csrf_check();
  if (!(pg_can('mail') || pg_can('contacts'))) { http_response_code(403); exit('Keine Berechtigung.'); }
  $norm = pg_normalize_field($pg_tpl_field, $_POST['d']['templates'] ?? []);
  $norm = array_values(array_filter($norm, fn($t) => trim(($t['title'] ?? '') . ($t['body'] ?? '')) !== ''));
  pg_templates_save($norm);
  header('Location: index.php?view=templates&saved=1'); exit;
}

/* ---- Schnellantwort-Vorlagen: Ansicht ---- */
if (($_GET['view'] ?? '') === 'templates') {
  if (!(pg_can('mail') || pg_can('contacts'))) { header('Location: index.php'); exit; }
  $tpls = pg_templates_load();
  $GLOBALS['pg_crumb_group'] = 'Community';
  pg_view_head('Schnellantworten');
  pg_view_topbar($SCHEMA, null);
  if (isset($_GET['saved'])) echo '<div class="flash ok">✓ Vorlagen gespeichert.</div>';
  $card = function ($i, $t) {
    return '<div class="tpl-card ck-card" data-tpl-card><div class="tpl-top"><input type="text" name="d[templates][' . $i . '][title]" value="' . pg_h($t['title'] ?? '') . '" placeholder="Titel, z. B. „Danke für dein Feedback“" class="tpl-title" aria-label="Titel">'
         . '<button type="button" class="icon-btn" data-tpl-del title="Vorlage entfernen" aria-label="Vorlage entfernen">' . pg_icon('trash') . '</button></div>'
         . '<textarea name="d[templates][' . $i . '][body]" rows="5" placeholder="Text der Antwort …" aria-label="Text">' . pg_h($t['body'] ?? '') . '</textarea></div>';
  };
  echo '<div class="mx mx-wide mx-one" data-mx>' . pg_mx_nav('templates');
  echo '<form method="post" class="ck-card mx-pane tpl-form" id="editor"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
     . '<div class="tpl-head"><div><h2>Schnellantworten</h2><p>Textbausteine für wiederkehrende Antworten – beim Verfassen einer Mail mit einem Klick eingefügt.</p></div>'
     . '<div class="gd-acts"><button type="button" class="btn btn-sm" data-tpl-add>' . pg_icon('plus') . 'Vorlage</button><button class="btn btn-primary btn-sm" name="save_templates" value="1">' . pg_icon('check') . 'Speichern</button></div></div>'
     . '<div class="tpl-grid" data-tpl-grid>';
  foreach (array_values($tpls) as $i => $t) echo $card($i, $t);
  echo '</div><p class="tpl-empty" data-tpl-empty' . ($tpls ? ' hidden' : '') . '>Noch keine Vorlagen – leg mit „Vorlage“ die erste an.</p>'
     . '<template data-tpl-new>' . $card('__N__', []) . '</template></form></div>';
  pg_view_foot();
  exit;
}

/* ---- Planungs-Board (Kanban, mehrere Boards) ---- */
$pg_board_posts = ['board_add_card', 'board_edit_card', 'board_del_card', 'board_add_col', 'board_rename_col', 'board_del_col', 'board_archive_card', 'board_unarchive_card', 'board_add', 'board_rename', 'board_del'];
if (($_GET['view'] ?? '') === 'board' || array_intersect($pg_board_posts, array_keys($_POST))) {
  if (!pg_logged_in()) { header('Location: index.php'); exit; }
  $board = pg_board_load();
  $mkLabels = function ($s) {
    $out = [];
    foreach (explode(',', (string) $s) as $l) { $l = trim($l); if ($l !== '' && !in_array($l, $out, true)) $out[] = mb_substr($l, 0, 24); }
    return array_slice($out, 0, 8);
  };
  // aktuelles Board bestimmen
  $bi = pg_board_index($board, (string) ($_GET['board'] ?? $_POST['board'] ?? ''));
  $curId = $board['boards'][$bi]['id'];

  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    // --- Board-Verwaltung ---
    if (isset($_POST['board_add'])) {
      $nb = ['id' => pg_board_id('board'), 'name' => trim((string) ($_POST['name'] ?? '')) ?: 'Neues Board', 'game' => trim((string) ($_POST['game'] ?? '')), 'columns' => pg_board_default_columns()];
      $board['boards'][] = $nb; pg_board_save($board);
      header('Location: index.php?view=board&board=' . urlencode($nb['id'])); exit;
    }
    if (isset($_POST['board_rename'])) {
      $name = trim((string) ($_POST['name'] ?? ''));
      if ($name !== '') { $board['boards'][$bi]['name'] = $name; $board['boards'][$bi]['game'] = trim((string) ($_POST['game'] ?? '')); pg_board_save($board); }
      header('Location: index.php?view=board&board=' . urlencode($curId)); exit;
    }
    if (isset($_POST['board_del'])) {
      if (count($board['boards']) > 1) { array_splice($board['boards'], $bi, 1); pg_board_save($board); }
      header('Location: index.php?view=board'); exit;
    }
    // --- Karten / Spalten im aktuellen Board ---
    $colId = $_POST['col'] ?? '';
    $cardId = $_POST['card'] ?? '';
    $ci = -1;
    foreach ($board['boards'][$bi]['columns'] as $k => $c) if ($c['id'] === $colId) $ci = $k;
    if (isset($_POST['board_add_card']) && $ci >= 0) {
      $title = trim((string) ($_POST['title'] ?? ''));
      if ($title !== '') {
        $board['boards'][$bi]['columns'][$ci]['cards'][] = ['id' => pg_board_id('card'), 'title' => $title, 'text' => '', 'color' => '',
          'due' => '', 'game' => $board['boards'][$bi]['game'] ?? '', 'priority' => '', 'assignee' => '', 'labels' => [], 'checklist' => [], 'comments' => [], 'image' => pg_store_upload('cardimg'), 'archived' => false, 'created' => date('c')];
        pg_board_save($board);
      }
    } elseif (isset($_POST['board_edit_card'])) {
      $chk = [];
      $texts = (array) ($_POST['chk_text'] ?? []);
      $dones = (array) ($_POST['chk_done'] ?? []);
      foreach ($texts as $i => $tx) { $tx = trim((string) $tx); if ($tx === '') continue; $chk[] = ['text' => mb_substr($tx, 0, 120), 'done' => isset($dones[$i])]; }
      foreach (preg_split('/\r?\n/', (string) ($_POST['chk_new'] ?? '')) as $ln) { $ln = trim($ln); if ($ln !== '') $chk[] = ['text' => mb_substr($ln, 0, 120), 'done' => false]; }
      $newCmt = trim((string) ($_POST['comment_new'] ?? ''));
      foreach ($board['boards'][$bi]['columns'] as &$c) foreach ($c['cards'] as &$card) {
        if (($card['id'] ?? '') === $cardId) {
          $card['title'] = trim((string) ($_POST['title'] ?? $card['title']));
          $card['text']  = trim((string) ($_POST['text'] ?? ''));
          $col = (string) ($_POST['color'] ?? '');
          $card['color'] = array_key_exists($col, pg_board_colors()) ? $col : '';
          $card['due']   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['due'] ?? '')) ? $_POST['due'] : '';
          $card['game']  = trim((string) ($_POST['game'] ?? ''));
          $pr = (string) ($_POST['priority'] ?? '');
          $card['priority'] = array_key_exists($pr, pg_board_priorities()) ? $pr : '';
          $as = (string) ($_POST['assignee'] ?? '');
          $card['assignee'] = array_key_exists($as, pg_board_assignees()) ? $as : '';
          $card['labels'] = $mkLabels($_POST['labels'] ?? '');
          $card['checklist'] = $chk;
          // Bild: neues hochgeladenes ersetzt, "entfernen" leert, sonst bleibt es.
          $newImg = pg_store_upload('cardimg');
          if ($newImg !== '') $card['image'] = $newImg;
          elseif (!empty($_POST['img_remove'])) $card['image'] = '';
          if ($newCmt !== '') {
            $card['comments'] = (array) ($card['comments'] ?? []);
            $card['comments'][] = ['author' => pg_current_email(), 'text' => mb_substr($newCmt, 0, 1000), 'date' => date('c')];
          }
        }
      }
      unset($c, $card);
      pg_board_save($board);
    } elseif (isset($_POST['board_archive_card']) || isset($_POST['board_unarchive_card'])) {
      $arch = isset($_POST['board_archive_card']);
      foreach ($board['boards'][$bi]['columns'] as &$c) foreach ($c['cards'] as &$card) if (($card['id'] ?? '') === $cardId) $card['archived'] = $arch;
      unset($c, $card);
      pg_board_save($board);
    } elseif (isset($_POST['board_del_card'])) {
      foreach ($board['boards'][$bi]['columns'] as &$c) $c['cards'] = array_values(array_filter($c['cards'], fn($x) => ($x['id'] ?? '') !== $cardId));
      unset($c);
      pg_board_save($board);
    } elseif (isset($_POST['board_add_col'])) {
      $board['boards'][$bi]['columns'][] = ['id' => pg_board_id('col'), 'title' => trim((string) ($_POST['title'] ?? '')) ?: 'Neue Spalte', 'cards' => []];
      pg_board_save($board);
    } elseif (isset($_POST['board_rename_col']) && $ci >= 0) {
      $title = trim((string) ($_POST['title'] ?? ''));
      if ($title !== '') { $board['boards'][$bi]['columns'][$ci]['title'] = $title; pg_board_save($board); }
    } elseif (isset($_POST['board_del_col']) && $ci >= 0) {
      array_splice($board['boards'][$bi]['columns'], $ci, 1);
      pg_board_save($board);
    }
    $back = 'index.php?view=board&board=' . urlencode($curId) . (isset($_POST['ret_archive']) ? '&archive=1' : '');
    header('Location: ' . $back); exit;
  }

  require_once __DIR__ . '/view-board.php';
  pg_board_view($SCHEMA, $board, $bi, $curId);
  exit;
}

/* ---- Konto & 2-Faktor-Authentifizierung ---- */
if (($_GET['view'] ?? '') === 'account' || isset($_POST['start_2fa']) || isset($_POST['confirm_2fa'])
    || isset($_POST['disable_2fa']) || isset($_POST['regen_backup'])) {
  if (!pg_logged_in()) { header('Location: index.php'); exit; }
  $me = pg_current_user();
  $flash = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    if (isset($_POST['start_2fa']) && !pg_user_has_2fa($me)) {
      $_SESSION['pg_totp_setup'] = pg_totp_secret();
      header('Location: index.php?view=account#twofa'); exit;
    } elseif (isset($_POST['cancel_setup'])) {
      unset($_SESSION['pg_totp_setup']);
      header('Location: index.php?view=account#twofa'); exit;
    } elseif (isset($_POST['confirm_2fa']) && !empty($_SESSION['pg_totp_setup'])) {
      $sec = $_SESSION['pg_totp_setup'];
      // Großes Fenster bei der Einrichtung + Uhr-Abweichung dauerhaft merken
      $skew = pg_totp_find_skew($sec, $_POST['code'] ?? '', 20);
      if ($skew !== null) {
        $codes = pg_backup_codes_gen(8);
        pg_user_update($me['email'], ['totp' => $sec, 'totp_enabled' => true, 'totp_skew' => $skew, 'totp_backup' => pg_backup_codes_hash($codes)]);
        unset($_SESSION['pg_totp_setup']);
        $_SESSION['pg_backup_show'] = $codes;
        pg_log_activity('2FA aktiviert' . ($skew !== 0 ? ' (Uhr-Abweichung ' . ($skew * 30) . 's ausgeglichen)' : ''));
        header('Location: index.php?view=account&enabled=1#twofa'); exit;
      }
      $flash = '<div class="flash err">Code stimmt nicht. Tipp: Gib den Code ein, <b>solange er in der App angezeigt wird</b> (er wechselt alle 30 s). Prüfe außerdem unten „Code wird nicht akzeptiert?".</div>';
    } elseif (isset($_POST['disable_2fa']) && pg_user_has_2fa($me)) {
      if (pg_totp_verify($me['totp'], $_POST['code'] ?? '', 4, $me['totp_skew'] ?? 0) || pg_backup_code_consume($me, $_POST['code'] ?? '')) {
        pg_user_update($me['email'], ['totp' => '', 'totp_enabled' => false, 'totp_skew' => 0, 'totp_backup' => []]);
        pg_log_activity('2FA deaktiviert');
        header('Location: index.php?view=account&disabled=1#twofa'); exit;
      }
      $flash = '<div class="flash err">Code stimmt nicht – 2FA bleibt aktiv.</div>';
    } elseif (isset($_POST['regen_backup']) && pg_user_has_2fa($me)) {
      if (pg_totp_verify($me['totp'], $_POST['code'] ?? '', 4, $me['totp_skew'] ?? 0)) {
        $codes = pg_backup_codes_gen(8);
        pg_user_update($me['email'], ['totp_backup' => pg_backup_codes_hash($codes)]);
        $_SESSION['pg_backup_show'] = $codes;
        pg_log_activity('2FA Backup-Codes erneuert');
        header('Location: index.php?view=account#twofa'); exit;
      }
      $flash = '<div class="flash err">Code stimmt nicht.</div>';
    }
  }
  $me = pg_current_user(); // nach evtl. Änderung neu laden
  $backupShow = $_SESSION['pg_backup_show'] ?? null; unset($_SESSION['pg_backup_show']);
  pg_view_head('Konto');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor sys">';
  if (isset($_GET['enabled']))  echo '<div class="flash ok">✓ Zwei-Faktor-Authentifizierung aktiviert.</div>';
  if (isset($_GET['disabled'])) echo '<div class="flash ok">✓ Zwei-Faktor-Authentifizierung deaktiviert.</div>';
  echo $flash;
  echo '<div class="editor-head"><div><h1>Konto &amp; Sicherheit</h1>'
     . '<p class="muted">' . pg_h($me['email'] ?? '') . ' · ' . pg_h(ucfirst($me['role'] ?? '')) . '</p></div></div>';
  echo '<div class="fields"><section id="twofa" class="ck-card acc-card"><div class="ck-card-h"><span class="ck-card-t">' . pg_icon('shield') . 'Zwei-Faktor-Anmeldung (2FA)</span>'
     . (pg_user_has_2fa($me) ? '<span class="chip st-rel" style="margin-left:auto"><i></i>aktiv</span>' : '<span class="chip st-dev" style="margin-left:auto"><i></i>aus</span>') . '</div><div class="acc-b">';
  $csrf = pg_h(pg_csrf());

  // Frisch erzeugte Backup-Codes (nur einmal anzeigen)
  if ($backupShow) {
    echo '<div class="bk-codes"><p><b>🔑 Deine Wiederherstellungscodes</b> – jetzt sicher speichern! '
       . 'Jeder Code funktioniert einmal, falls du keinen Zugriff auf die App hast.</p><div class="bk-grid">';
    foreach ($backupShow as $c) echo '<code>' . pg_h($c) . '</code>';
    echo '</div></div>';
  }

  if (pg_user_has_2fa($me)) {
    $remain = count($me['totp_backup'] ?? []);
    echo '<p>Status: <span class="cstatus st-erledigt">✓ Aktiv</span></p>';
    echo '<p class="muted">Beim Login wird zusätzlich ein 6-stelliger Code aus deiner App verlangt. '
       . 'Verbleibende Wiederherstellungscodes: <b>' . $remain . '</b>.</p>';
    echo '<div class="acc-actions">';
    echo '<form method="post" class="codeform"><input type="hidden" name="csrf" value="' . $csrf . '">'
       . '<input type="text" name="code" inputmode="numeric" placeholder="App-Code" class="otp-input sm" required>'
       . '<button class="btn-add" name="regen_backup" value="1">Backup-Codes neu erzeugen</button></form>';
    echo '<form method="post" class="codeform" onsubmit="return confirm(\'2FA wirklich deaktivieren?\')"><input type="hidden" name="csrf" value="' . $csrf . '">'
       . '<input type="text" name="code" inputmode="numeric" placeholder="App- oder Backup-Code" class="otp-input sm" required>'
       . '<button class="btn-danger sm" name="disable_2fa" value="1">2FA deaktivieren</button></form>';
    echo '</div>';
  } elseif (!empty($_SESSION['pg_totp_setup'])) {
    $sec = $_SESSION['pg_totp_setup'];
    $uri = pg_otpauth_uri($sec, $me['email'] ?? 'admin');
    echo '<ol class="setup-steps">';
    echo '<li>Öffne deine Authenticator-App (Google Authenticator, Authy, 1Password …) und scanne den QR-Code:';
    echo '<div class="qr-box" data-otpauth="' . pg_h($uri) . '"><div class="qr-loading">QR wird geladen …</div></div>';
    echo '<p class="muted" style="font-size:.82rem">Kein Scanner? Schlüssel <b>antippen zum Kopieren</b> und in der App einfügen (Typ: „zeitbasiert / TOTP"):<br>'
       . '<code class="totp-key" data-copy="' . pg_h($sec) . '" title="Tippen zum Kopieren">' . pg_h(trim(chunk_split($sec, 4, ' '))) . '</code></p></li>';
    echo '<li>Gib zur Bestätigung den aktuell angezeigten 6-stelligen Code ein:';
    echo '<form method="post" class="codeform" style="margin-top:.6rem"><input type="hidden" name="csrf" value="' . $csrf . '">'
       . '<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="123 456" class="otp-input sm" required autofocus>'
       . '<button class="btn-primary" name="confirm_2fa" value="1">Aktivieren</button>'
       . '<button class="btn-add" name="cancel_setup" value="1" formnovalidate>Abbrechen</button></form></li>';
    echo '</ol>';
    // Diagnose: Serverzeit + aktuell gültiger Code → hilft bei Uhrzeit-Problemen
    echo '<details class="twofa-diag"><summary>Code wird nicht akzeptiert? Hier prüfen</summary>'
       . '<p class="muted" style="font-size:.82rem;margin:.5rem 0">Die App und der Server müssen dieselbe Uhrzeit haben. <b>Genau jetzt</b> sollte deine App diesen Code zeigen:</p>'
       . '<p><code class="totp-key" style="font-size:1.2rem;letter-spacing:.15em">' . pg_h(pg_totp_code($sec)) . '</code> <span class="muted" style="font-size:.78rem">(wechselt alle 30 s)</span></p>'
       . '<p class="muted" style="font-size:.8rem">Serverzeit (UTC): <b>' . pg_h(gmdate('H:i:s')) . '</b> · ' . pg_h(date('H:i:s')) . ' lokal.<br>'
       . 'Die Uhr-Abweichung wird beim Aktivieren automatisch ausgeglichen.</p></details>';
    // QR-Bibliothek INLINE einbetten (kein externer/separater Datei-Abruf nötig → funktioniert immer)
    $qrlib = @file_get_contents(__DIR__ . '/assets/qrcode.min.js');
    if ($qrlib) echo '<script>' . $qrlib . '</script>';
    echo '<script>(function(){var b=document.querySelector(".qr-box");if(!b)return;'
       . 'if(!window.QRCode){b.innerHTML="<p class=\"err\" style=\"font-size:.82rem;padding:1rem\">QR-Bibliothek fehlt – bitte den Schlüssel oben antippen, kopieren und in der App manuell einfügen.</p>";}'
       . 'else{b.innerHTML="";try{new QRCode(b,{text:b.getAttribute("data-otpauth"),width:220,height:220,colorDark:"#000000",colorLight:"#ffffff",correctLevel:QRCode.CorrectLevel.L});}'
       . 'catch(e){b.innerHTML="<p class=\"err\" style=\"font-size:.82rem;padding:1rem\">QR konnte nicht erzeugt werden – bitte Schlüssel manuell einfügen.</p>";}}'
       . 'document.querySelectorAll("[data-copy]").forEach(function(el){el.addEventListener("click",function(){var t=el.getAttribute("data-copy");'
       . 'function done(){el.classList.add("copied");var o=el.textContent;el.textContent="✓ kopiert";setTimeout(function(){el.textContent=o;el.classList.remove("copied");},1400);}'
       . 'if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done,function(){});}else{try{var ta=document.createElement("textarea");ta.value=t;document.body.appendChild(ta);ta.select();document.execCommand("copy");ta.remove();done();}catch(e){}}});});'
       . '})();</script>';
  } else {
    echo '<p class="muted">Schütze deinen Zugang zusätzlich mit einer Authenticator-App. Nach dem Passwort wird dann ein '
       . 'einmaliger 6-stelliger Code abgefragt.</p>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '">'
       . '<button class="btn-primary" name="start_2fa" value="1">2FA einrichten</button></form>';
  }
  echo '</div></section></div></div>';
  pg_view_foot();
  exit;
}

/* ---- Globale Suche ---- */
if (($_GET['view'] ?? '') === 'search') {
  if (!pg_logged_in()) { header('Location: index.php'); exit; }
  $q = trim((string) ($_GET['q'] ?? ''));
  pg_view_head('Suche');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor wide sys">';
  echo '<div class="editor-head"><div><h1>Suche</h1>'
     . '<p class="muted">Durchsucht alle Inhalte, Kontakt-Anfragen, Vorlagen &amp; Medien.</p></div></div>';
  echo '<form method="get" class="searchbar"><input type="hidden" name="view" value="search">'
     . '<input type="search" name="q" value="' . pg_h($q) . '" placeholder="Suchbegriff … (mind. 2 Zeichen)" autofocus>'
     . '<button class="btn-primary" type="submit">Suchen</button></form>';
  if ($q !== '' && mb_strlen($q) >= 2) {
    $groups = [];
    // 1) Inhalts-Sammlungen
    foreach ($SCHEMA as $key => $coll) {
      if (!pg_can($key)) continue;
      $matches = [];
      $collData = pg_load_json($coll['file']);
      pg_search_walk($collData, $q, [], $matches);
      foreach ($matches as $m) {
        $href = 'index.php?collection=' . pg_h($key);
        // Spiele: direkt zum betroffenen Spiel + passenden Reiter springen
        if ($key === 'games' && ($m['path'][0] ?? '') === 'games' && isset($m['path'][1]) && !empty($collData['games'][$m['path'][1]]['slug'])) {
          $f2 = (string) ($m['path'][2] ?? '');
          $tab = in_array($f2, ['blocks', 'lore'], true) ? 'page' : (in_array($f2, ['accent', 'accent2', 'particleColor', 'cover', 'coverAlt', 'logo', 'logoScale', 'logoPos'], true) ? 'look' : 'settings');
          $href = 'index.php?collection=games&game=' . rawurlencode((string) $collData['games'][$m['path'][1]]['slug']) . '&tab=' . $tab;   // wird bei der Ausgabe escaped
        }
        $groups[$coll['label']][] = ['icon' => $coll['icon'], 'href' => $href,
          'label' => pg_search_pathlabel($m['path']), 'snip' => $m['snip']];
      }
    }
    // 2) Kontakt-Anfragen
    if (pg_can('contacts')) {
      foreach (pg_load_json(PG_DATA_DIR . '/contacts.json') as $r) {
        $hay = trim(($r['name'] ?? '') . ' ' . ($r['email'] ?? '') . ' ' . ($r['subject'] ?? '') . ' ' . ($r['message'] ?? ''));
        if ($hay !== '' && mb_stripos($hay, $q) !== false) {
          $groups['Kontakt-Anfragen'][] = ['icon' => '✉️', 'href' => 'index.php?view=contacts',
            'label' => $r['name'] ?? 'Anfrage', 'snip' => pg_search_snippet($hay, $q)];
        }
      }
    }
    // 3) Schnellantwort-Vorlagen
    if (pg_can('mail') || pg_can('contacts')) {
      foreach (pg_templates_load() as $t) {
        $hay = trim(($t['title'] ?? '') . ' ' . ($t['body'] ?? ''));
        if ($hay !== '' && mb_stripos($hay, $q) !== false) {
          $groups['Schnellantworten'][] = ['icon' => '⚡', 'href' => 'index.php?view=templates',
            'label' => $t['title'] ?? 'Vorlage', 'snip' => pg_search_snippet($hay, $q)];
        }
      }
    }
    // 4) Medien-Dateinamen
    if (is_dir(PG_MEDIA_DIR)) {
      foreach (scandir(PG_MEDIA_DIR) as $f) {
        if ($f[0] === '.' || is_dir(PG_MEDIA_DIR . '/' . $f) || pg_media_is_webp_copy($f)) continue;
        if (mb_stripos($f, $q) !== false) {
          $groups['Medien'][] = ['icon' => '🖼️', 'href' => 'index.php?view=media', 'label' => $f, 'snip' => '/media/' . $f];
        }
      }
    }
    $total = array_sum(array_map('count', $groups));
    echo '<p class="muted" style="margin:.2rem 0 1rem">' . $total . ' Treffer für „<b>' . pg_h($q) . '</b>".</p>';
    if (!$total) {
      echo '<div class="mailnote">Nichts gefunden. Tipp: anderer Begriff oder kürzer suchen.</div>';
    } else {
      foreach ($groups as $area => $hits) {
        echo '<h2 class="sub-h">' . pg_h($area) . ' <span class="muted" style="font-weight:400">(' . count($hits) . ')</span></h2>';
        echo '<div class="searchres">';
        foreach (array_slice($hits, 0, 30) as $h) {
          echo '<a class="sr-item" href="' . pg_h($h['href']) . '">'
             . '<span class="sr-ico">' . pg_h($h['icon']) . '</span>'
             . '<span class="sr-body"><span class="sr-label">' . pg_h($h['label']) . '</span>'
             . '<span class="sr-snip">' . pg_search_highlight($h['snip'], $q) . '</span></span></a>';
        }
        echo '</div>';
      }
    }
  }
  echo '</div>';
  pg_view_foot();
  exit;
}

/* ---- Kontakt-Anfragen: Ansicht ---- */
if (($_GET['view'] ?? '') === 'contacts') {
  if (!pg_can('contacts')) { header('Location: index.php'); exit; }
  $list = pg_load_json(PG_DATA_DIR . '/contacts.json');
  $sel = isset($_GET['sel']) && ctype_digit((string) $_GET['sel']) && isset($list[(int) $_GET['sel']]) ? (int) $_GET['sel'] : -1;
  // gelesen = geöffnet (wie im Postfach)
  if ($sel >= 0 && empty($list[$sel]['read'])) { $list[$sel]['read'] = true; pg_save_json(PG_DATA_DIR . '/contacts.json', $list); }
  $statuses = pg_contact_statuses();
  $filter = (string) ($_GET['filter'] ?? '');
  if (!array_key_exists($filter, $statuses)) $filter = '';
  $counts = ['' => count($list)];
  foreach ($statuses as $k => $_) $counts[$k] = 0;
  foreach ($list as $r) $counts[pg_contact_status($r)]++;
  $indexed = [];
  foreach ($list as $i => $r) if ($filter === '' || pg_contact_status($r) === $filter) $indexed[] = [$i, $r];
  $indexed = array_reverse($indexed);
  $GLOBALS['pg_crumb_group'] = 'Community';
  pg_view_head('Kontakt-Anfragen');
  pg_view_topbar($SCHEMA, null);
  if (isset($_GET['cleared'])) echo '<div class="flash ok">✓ Alle Anfragen gelöscht.</div>';
  if (isset($_GET['deleted'])) echo '<div class="flash ok">✓ Anfrage gelöscht.</div>';
  if (isset($_GET['status_set'])) echo '<div class="flash ok">✓ Status geändert.</div>';
  $q = fn($extra) => 'index.php?view=contacts' . ($filter !== '' ? '&filter=' . urlencode($filter) : '') . $extra;
  echo '<div class="mx' . ($sel >= 0 ? ' has-sel' : '') . '" data-mx>' . pg_mx_nav('contacts');
  // ---- Liste ----
  echo '<section class="ck-card mx-list"><div class="mx-list-h"><label class="g-inp">' . pg_icon('search') . '<input type="search" placeholder="Anfragen durchsuchen…" data-mx-search aria-label="Anfragen durchsuchen"></label></div>';
  if ($list) {
    echo '<div class="mx-tabs"><div class="g-seg">';
    foreach (['' => 'Alle'] + $statuses as $k => $lbl)
      echo '<a class="' . ($k === $filter ? 'on' : '') . '" href="' . pg_h('index.php?view=contacts' . ($k !== '' ? '&filter=' . urlencode($k) : '')) . '">' . pg_h($lbl) . '<span class="n">' . (int) ($counts[$k] ?? 0) . '</span></a>';
    echo '</div></div>';
  }
  if (!$indexed) {
    echo '<div class="mx-empty">' . pg_icon('chat') . '<b>' . ($list ? 'Keine Anfragen mit diesem Status.' : 'Noch keine Anfragen.') . '</b>'
       . ($list ? '' : '<span>Sie erscheinen hier, sobald jemand das Kontaktformular auf der Website nutzt.</span>') . '</div>';
  } else {
    echo '<ul class="mx-rows" data-mx-rows>';
    foreach ($indexed as [$i, $r]) {
      $t = strtotime((string) ($r['date'] ?? '')) ?: 0;
      $when = $t ? (date('Y-m-d', $t) === date('Y-m-d') ? date('H:i', $t) : (date('Y', $t) === date('Y') ? date('d.m.', $t) : date('d.m.y', $t))) : '';
      $cst = pg_contact_status($r);
      echo '<li><a class="mx-row' . (empty($r['read']) ? ' unread' : '') . ($i === $sel ? ' on' : '') . '" href="' . pg_h($q('&sel=' . $i)) . '" data-q="' . pg_h(mb_strtolower(($r['name'] ?? '') . ' ' . ($r['email'] ?? '') . ' ' . ($r['subject'] ?? '') . ' ' . ($r['message'] ?? ''))) . '">'
         . '<span class="ud"></span><span class="mf">' . pg_h(($r['name'] ?? '') !== '' ? $r['name'] : ($r['email'] ?? '')) . '</span><span class="mt">' . pg_h($when) . '</span>'
         . '<span class="ms">' . pg_h(($r['subject'] ?? '') !== '' ? $r['subject'] : 'Kontaktanfrage') . '</span>'
         . '<span class="mp"><span class="cst st-' . $cst . '">' . pg_h($statuses[$cst]) . '</span>' . pg_h(mb_strimwidth(preg_replace('/\s+/u', ' ', (string) ($r['message'] ?? '')), 0, 90, '…')) . '</span></a></li>';
    }
    echo '</ul>';
    echo '<form method="post" class="mx-listfoot" onsubmit="return confirm(\'Wirklich ALLE Anfragen löschen?\')"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
       . '<span>' . count($list) . ' Anfrage' . (count($list) === 1 ? '' : 'n') . '</span><button class="btn btn-ghost btn-sm" name="clear_contacts" value="1">' . pg_icon('trash') . 'Alle löschen</button></form>';
  }
  echo '</section>';
  // ---- Lesebereich ----
  echo '<article class="ck-card mx-read">';
  if ($sel >= 0) {
    $r = $list[$sel];
    $cst = pg_contact_status($r);
    $subj = trim((string) ($r['subject'] ?? ''));
    $name = trim((string) ($r['name'] ?? ''));
    $ini = mb_strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', preg_replace('/[^\p{L} ]/u', '', $name)) ?: [], 0, 2)))) ?: '✉';
    $replySubj = rawurlencode('Re: ' . ($subj ?: 'Deine Anfrage'));
    $quote = "\n\n\n— Deine Nachricht vom " . substr((string) ($r['date'] ?? ''), 0, 10) . " —\n" . preg_replace('/^/m', '> ', (string) ($r['message'] ?? ''));
    $replyHref = pg_can('mail') ? 'mail.php?tab=compose&mb=main&to=' . rawurlencode($r['email'] ?? '') . '&subject=' . $replySubj . '&body=' . rawurlencode($quote)
                                : 'mailto:' . ($r['email'] ?? '') . '?subject=' . $replySubj;
    $csrfIn = '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="idx" value="' . $sel . '">';
    echo '<div class="mx-read-h"><a class="btn btn-ghost btn-sm mx-back" href="' . pg_h($q('')) . '">' . pg_icon('back') . 'Zurück</a>'
       . '<h2>' . pg_h($subj !== '' ? $subj : 'Kontaktanfrage') . '</h2>'
       . '<div class="mx-from"><span class="avatar">' . pg_h($ini) . '</span><div><b>' . pg_h($name !== '' ? $name : 'Unbekannt') . '</b><span>' . pg_h($r['email'] ?? '') . ' · ' . pg_h($r['date'] ? date('d.m.Y · H:i', strtotime((string) $r['date']) ?: time()) : '') . '</span></div>'
       . '<div class="mx-acts"><a class="btn btn-primary btn-sm" href="' . pg_h($replyHref) . '">' . pg_icon('undo') . 'Antworten</a>'
       . '<form method="post" onsubmit="return confirm(\'Diese Anfrage löschen?\')">' . $csrfIn . '<button class="btn btn-sm g-btn-danger" name="delete_contact" value="1" title="Löschen">' . pg_icon('trash') . '</button></form></div></div>'
       . '<div class="cst-bar"><span>Status</span><div class="g-seg">';
    foreach ($statuses as $k => $lbl) {
      echo $k === $cst ? '<span class="on cst-on st-' . $k . '"><i></i>' . pg_h($lbl) . '</span>'
                       : '<form method="post">' . $csrfIn . '<input type="hidden" name="status" value="' . pg_h($k) . '"><input type="hidden" name="filter" value="' . pg_h($filter) . '"><button name="set_contact_status" value="1">' . pg_h($lbl) . '</button></form>';
    }
    echo '</div></div></div>';
    echo '<div class="mx-body"><div class="mx-text">' . nl2br(pg_h((string) ($r['message'] ?? ''))) . '</div></div>';
  } else {
    echo '<div class="mx-empty">' . pg_icon('chat') . '<b>Wähle eine Anfrage aus.</b><span>Antworten geht direkt aus dem Postfach – mit deiner Signatur.</span></div>';
  }
  echo '</article></div>';
  pg_view_foot();
  exit;
}

/* ---- Medien-Datei löschen ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_media'])) {
  pg_csrf_check();
  $name = basename($_POST['file'] ?? '');
  $path = PG_MEDIA_DIR . '/' . $name;
  // Geschützte Dateien (z. B. das OG-Bild) nicht löschbar
  $protected = ['og.jpg'];
  if ($name !== '' && !in_array($name, $protected, true) && is_file($path)) {
    @unlink($path);
    if (preg_match('/\.(jpe?g|png)$/i', $name)) @unlink($path . '.webp');   // zugehörige WebP-Kopie
  }
  header('Location: index.php?view=media&deleted=1'); exit;
}

/* ---- Medien: fehlende WebP-Kopien erstellen (schnellere Bilder) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['make_webp'])) {
  pg_csrf_check();
  @set_time_limit(90);
  $t0 = microtime(true); $made = 0;
  foreach (pg_webp_todo() as $f) {
    if (microtime(true) - $t0 > 20) break;   // in Etappen, damit der Server nicht abbricht
    if (pg_make_webp(PG_MEDIA_DIR . '/' . $f)) $made++;
  }
  header('Location: index.php?view=media&webp=' . $made . '&webpleft=' . count(pg_webp_todo())); exit;
}

/* ---- Press Kit: eigene Seite (Daten liegen wie bisher in studio.json unter „presskit“) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['presskit_save'])) {
  pg_csrf_check();
  if (!pg_can('studio')) { http_response_code(403); exit('Keine Berechtigung.'); }
  $pkDef = null;
  foreach ($SCHEMA['studio']['fields'] as $f) if (($f['name'] ?? '') === 'presskit') $pkDef = $f;
  $file = $SCHEMA['studio']['file'];
  $all = pg_load_json($file);
  if (!$pkDef || !is_array($all) || !$all) { header('Location: index.php?view=presskit&error=1'); exit; }   // nie eine leere Datei schreiben
  $all['presskit'] = pg_normalize_field($pkDef, $_POST['d']['presskit'] ?? []);
  $ok = pg_save_json($file, $all);
  if ($ok) pg_log_activity('Gespeichert', 'Press Kit (DE)');
  header('Location: index.php?view=presskit&' . ($ok ? 'saved=1' : 'error=1')); exit;
}
if (($_GET['view'] ?? '') === 'presskit') {
  if (!pg_can('studio')) { header('Location: index.php'); exit; }
  require_once __DIR__ . '/view-games.php';                     // Karten-Baustein
  $pkDef = null;
  foreach ($SCHEMA['studio']['fields'] as $f) if (($f['name'] ?? '') === 'presskit') $pkDef = $f;
  $studioData = pg_load_json($SCHEMA['studio']['file']);
  $pk = is_array($studioData['presskit'] ?? null) ? $studioData['presskit'] : [];
  $sub = function ($names) use ($pkDef) { return array_values(array_filter($pkDef['fields'], fn($f) => in_array($f['name'] ?? '', $names, true))); };
  $on = !isset($pk['enabled']) || !empty($pk['enabled']);
  $GLOBALS['pg_crumb_group'] = 'Spielbetrieb';
  pg_view_head('Press Kit');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor wide sys pk-page">';
  if (isset($_GET['saved'])) echo '<div class="flash ok">✓ Gespeichert. Das Press Kit ist live auf der Website.</div>';
  if (isset($_GET['error'])) echo '<div class="flash err">Konnte nicht speichern – Schreibrechte am Ordner data/ prüfen.</div>';
  echo '<form method="post" class="pk-form" data-pk-form><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="presskit_save" value="1">';
  echo '<div class="editor-head"><div><h1>Press Kit</h1><p class="muted">Was Presse &amp; Creator auf <code>presse.html</code> finden: Einleitung, Fakten, Downloads und eure Spiele mit Logo, Titelbild und weiteren Dateien.</p></div>'
     . '<div class="gd-acts editor-actions"><a class="btn btn-sm" href="index.php?collection=studio&amp;lang=en" title="Englische Texte des Press Kits bearbeiten">EN</a>'
     . '<a class="btn btn-sm" href="../presse.html?lang=de" target="_blank" rel="noopener">' . pg_icon('ext') . 'Ansehen</a>'
     . '<button class="btn btn-primary btn-sm" type="submit">' . pg_icon('check') . 'Speichern</button></div></div>';
  $chip = '<span class="chip ' . ($on ? 'st-rel' : '') . '" style="margin-left:auto"><i></i>' . ($on ? 'aktiv' : 'aus') . '</span>';
  echo pg_gv_card('download', 'Allgemein', pg_render_fields($sub(['enabled', 'intro', 'contactEmail']), $pk, 'd[presskit]', 'studio.presskit'), $chip, 'Ist das Press Kit aus, zeigt presse.html „nicht verfügbar“ und der Link im Footer verschwindet.');
  echo pg_gv_card('list', 'Fakten (Fact Sheet)', pg_render_fields($sub(['facts']), $pk, 'd[presskit]', 'studio.presskit'), '', 'z. B. Studio, Gegründet, Standort, Aktuelles Spiel – genau diese Zeilen erscheinen.');
  echo pg_gv_card('download', 'Downloads (Studio)', pg_render_fields($sub(['downloads']), $pk, 'd[presskit]', 'studio.presskit'), '', 'Dateien für alle: z. B. Studio-Logo, Logo-Paket (ZIP), Pressemitteilung (PDF).');
  echo pg_gv_card('game', 'Spiele im Press Kit', pg_render_fields($sub(['gamesMode', 'games']), $pk, 'd[presskit]', 'studio.presskit'), '', 'Bestimme, welche Spiele mit welchen Dateien erscheinen.');
  echo '<div class="editor-foot g-foot"><span class="hint">Englische Texte: oben „EN“.</span><button class="btn btn-primary" type="submit">' . pg_icon('check') . 'Speichern</button></div>';
  echo '</form></div>';
  pg_view_foot();
  exit;
}

/* ---- FRONTLINERS: Posteingang & Challenges fürs Spiel (nur Inhaber) ---- */
if ($action === 'fl' || ($_GET['view'] ?? '') === 'frontliners') {
  // Schutz wie im FRONTLINERS-Handoff: nicht in fremde Seiten einbetten, Formulare nur an uns
  header('X-Frame-Options: DENY');
  header("Content-Security-Policy: frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'");
  header('Referrer-Policy: same-origin');
}
// Übersetzungshilfe im FRONTLINERS-Formular (Englisch ↔ Deutsch, gleicher Dienst & Zwischenspeicher wie die Website)
if ($action === 'fl_tr') {
  header('Content-Type: application/json; charset=utf-8');
  if (!pg_is_owner()) { http_response_code(403); exit('{"ok":false,"error":"Keine Berechtigung."}'); }
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false,"error":"Nur per Formular."}'); }
  pg_csrf_check();
  session_write_close();
  @set_time_limit(70);
  $from = ($_POST['from'] ?? '') === 'en' ? 'en' : 'de'; $to = $from === 'en' ? 'de' : 'en';
  $out = []; $deadline = microtime(true) + 30;
  foreach (array_slice((array) ($_POST['t'] ?? []), 0, 6, true) as $k => $txt) {
    $k = preg_replace('/[^a-z_]/', '', (string) $k); $txt = mb_substr((string) $txt, 0, 4000);
    if ($k === '') continue;
    if (trim($txt) === '') { $out[$k] = ''; continue; }
    $r = pg_translate_try($txt, $from, $to, $deadline);
    if ($r === null) { $e = $GLOBALS['pg_tr_err'] ?? ['kind' => 'offline']; exit(json_encode(['ok' => false, 'error' => pg_tr_why($e['kind'], (int) ($e['until'] ?? 0))], JSON_UNESCAPED_UNICODE)); }
    $out[$k] = $r;
  }
  exit(json_encode(['ok' => true, 't' => (object) $out], JSON_UNESCAPED_UNICODE));
}
if ($action === 'fl') {
  if (!pg_is_owner()) { http_response_code(403); exit('Keine Berechtigung.'); }
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php?view=frontliners'); exit; }
  pg_csrf_check();
  require_once __DIR__ . '/view-frontliners.php';
  pg_fl_post();
}
if (($_GET['view'] ?? '') === 'frontliners') {
  if (!pg_is_owner()) { header('Location: index.php'); exit; }
  require_once __DIR__ . '/view-frontliners.php';
  pg_fl_view($SCHEMA);
  exit;
}

/* ---- Medien-Bibliothek (alle eingeloggten) ---- */
if (($_GET['view'] ?? '') === 'media') {
  if (!pg_logged_in()) { header('Location: index.php'); exit; }
  $files = [];
  if (is_dir(PG_MEDIA_DIR)) {
    foreach (scandir(PG_MEDIA_DIR) as $f) {
      if ($f === '.' || $f === '..' || $f[0] === '.') continue;
      $p = PG_MEDIA_DIR . '/' . $f;
      if (!is_file($p) || pg_media_is_webp_copy($f)) continue;
      $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
      if (!in_array($ext, PG_UPLOAD_EXT, true)) continue;
      $files[] = ['name' => $f, 'ext' => $ext, 'size' => filesize($p), 'time' => filemtime($p)];
    }
  }
  usort($files, fn($a, $b) => $b['time'] <=> $a['time']);
  $isImg = fn($e) => in_array($e, ['jpg','jpeg','png','webp','gif','svg','avif'], true);
  $isVid = fn($e) => in_array($e, ['mp4','webm','ogg','mov'], true);
  $fmtSize = function($b){ if ($b < 1024) return $b . ' B'; if ($b < 1048576) return round($b/1024) . ' KB'; return round($b/1048576, 1) . ' MB'; };

  pg_view_head('Medien');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor wide sys">';
  if (isset($_GET['deleted'])) echo '<div class="flash ok">✓ Datei gelöscht.</div>';
  if (isset($_GET['webp'])) {
    $wl = (int) ($_GET['webpleft'] ?? 0);
    echo '<div class="flash ok">✓ ' . (int) $_GET['webp'] . ' schnellere Bildversion' . ((int) $_GET['webp'] === 1 ? '' : 'en') . ' erstellt.'
       . ($wl ? ' Noch ' . $wl . ' übrig – bitte noch einmal auf „Jetzt erstellen“ klicken.' : ' Alles erledigt.') . '</div>';
  }
  echo '<div class="editor-head"><div><h1>Medien</h1>'
     . '<p class="muted">' . count($files) . ' Datei' . (count($files) === 1 ? '' : 'en') . ' im Ordner <code>/media</code>. Pfad kopieren und in beliebige Bild-/Datei-Felder einsetzen.</p></div></div>';
  echo '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">';
  echo '<div class="media-upload"><label class="btn-up">📤 Datei hochladen<input type="file" id="lib-upload" accept="image/*,video/*" hidden></label>'
     . '<span class="muted" id="lib-upload-status">JPG, PNG, WebP, SVG, GIF, MP4, WebM … bis ca. 30 MB.</span></div>';
  // Schnellere Bilder: zu JPG/PNG legt der Upload automatisch eine kleinere WebP-Version an
  if (pg_webp_supported()) {
    $webTodo = pg_webp_todo();
    echo '<div class="mailnote" data-webp-note>⚡ <b>Schnellere Bilder:</b> Zu jedem hochgeladenen JPG/PNG legt das System automatisch eine kleinere WebP-Version an. '
       . 'Die Website liefert sie Browsern aus, die das können – Adresse und Aussehen bleiben gleich.';
    if ($webTodo) {
      echo '<form method="post" style="margin-top:.6rem"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
         . '<button class="btn-add" name="make_webp" value="1">⚡ Jetzt für ' . count($webTodo) . ' ältere' . (count($webTodo) === 1 ? 's Bild' : ' Bilder') . ' erstellen</button></form>';
    } else {
      echo ' <b>Alle Bilder sind bereit.</b>';
    }
    echo '</div>';
  }
  if (!$files) {
    echo '<p class="muted">Noch keine Dateien hochgeladen.</p>';
  } else {
    echo '<div class="media-grid">';
    foreach ($files as $f) {
      $url = '../media/' . rawurlencode($f['name']);
      $path = '/media/' . $f['name'];
      echo '<div class="media-tile">';
      echo '<div class="media-thumb">';
      if ($isImg($f['ext'])) echo '<img src="' . pg_h($url) . '" alt="" loading="lazy">';
      elseif ($isVid($f['ext'])) echo '<video src="' . pg_h($url) . '" muted></video>';
      else echo '<span class="ext">' . pg_h($f['ext']) . '</span>';
      echo '</div>';
      echo '<div class="media-meta"><span class="media-name">' . pg_h($f['name']) . '</span>'
         . '<span class="media-size">' . $fmtSize($f['size']) . '</span>';
      echo '<div class="media-row">';
      echo '<button type="button" data-copy="' . pg_h($path) . '">Pfad kopieren</button>';
      echo '<form method="post" onsubmit="return confirm(\'Diese Datei wirklich löschen? Sie könnte auf der Website verwendet werden.\')" style="flex:1;display:flex">'
         . '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
         . '<input type="hidden" name="file" value="' . pg_h($f['name']) . '">'
         . '<button class="del" type="submit" name="delete_media" value="1" style="width:100%">Löschen</button></form>';
      echo '</div></div></div>';
    }
    echo '</div>';
  }
  echo '<div class="media-copied" id="media-copied">Pfad kopiert ✓</div>';
  echo '</div>';
  pg_view_foot();
  exit;
}

/* ---- Backup & Wiederherstellung (nur Owner) ---- */
if (($_GET['view'] ?? '') === 'backup') {
  if (!pg_is_owner()) { header('Location: index.php'); exit; }
  $files = pg_backup_filenames();
  pg_view_head('Backup');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor sys">';
  if (!empty($_SESSION['pg_backup_msg'])) {
    [$type, $text] = $_SESSION['pg_backup_msg']; unset($_SESSION['pg_backup_msg']);
    echo '<div class="flash ' . ($type === 'ok' ? 'ok' : 'err') . '">' . pg_h($text) . '</div>';
  }
  echo '<div class="editor-head"><div><h1>Backup &amp; Wiederherstellung</h1>'
     . '<p class="muted">Sichere alle deine Inhalte &amp; Einstellungen als eine Datei – und spiele sie bei Bedarf wieder ein.</p></div>'
     . '<a class="btn-primary" href="index.php?action=backup_export">📥 Backup exportieren</a></div>';
  echo '<div class="mailnote">Die Backup-Datei enthält <b>' . count($files) . ' Datei' . (count($files) === 1 ? '' : 'en') . '</b>: '
     . 'alle Inhalte (Studio, Spiele, Devlog, Team, Rechtliches), die Newsletter-Abos sowie deine Login- und Mail-Einstellungen.<br>'
     . '<b>Tipp:</b> Lade vor jedem Hochladen zu All-Inkl einmal ein Backup herunter – dann bist du komplett abgesichert. '
     . 'Bewahre die Datei sicher auf, sie enthält Zugangsdaten.</div>';

  // Automatische Snapshots auf dem Server
  $snaps = pg_backup_list();
  $lastAuto = pg_backup_last_auto_time();
  echo '<h2 class="sub-h" style="border-top:1px solid var(--line);padding-top:1.2rem;margin-top:1.6rem">Automatische Backups</h2>';
  echo '<p class="hint" style="margin:0 0 .8rem">Das System legt <b>einmal täglich</b> automatisch einen Snapshot auf dem Server an (im Ordner <code>data/backups/</code>, nicht öffentlich abrufbar). '
     . 'Letztes Auto-Backup: <b>' . ($lastAuto ? pg_h(date('d.m.Y H:i', $lastAuto)) : 'noch keins') . '</b>. '
     . 'Es werden die letzten ' . PG_BACKUP_KEEP_AUTO . ' Tage + ' . PG_BACKUP_KEEP_MANUAL . ' manuelle Snapshots behalten.</p>';
  echo '<form method="post" style="margin:0 0 1rem"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
     . '<button class="btn-add" name="backup_now" value="1">＋ Jetzt Snapshot sichern</button></form>';
  if (!$snaps) {
    echo '<div class="mailnote">Noch keine Snapshots vorhanden – beim nächsten Tagesbesuch wird automatisch einer angelegt, oder sichere jetzt manuell.</div>';
  } else {
    echo '<table class="subs"><thead><tr><th>Snapshot</th><th>Typ</th><th>Größe</th><th>Erstellt</th><th></th></tr></thead><tbody>';
    foreach ($snaps as $b) {
      $csrf = pg_h(pg_csrf());
      echo '<tr><td><code>' . pg_h($b['name']) . '</code></td>'
         . '<td>' . (($b['kind'] ?? '') === 'safety' ? 'Sicherheitskopie' : ($b['auto'] ? 'Automatisch' : 'Manuell')) . '</td>'
         . '<td>' . number_format($b['size'] / 1024, 0, ',', '.') . ' KB</td>'
         . '<td>' . pg_h(date('d.m.Y H:i', $b['time'])) . '</td>'
         . '<td style="white-space:nowrap"><a class="btn-add" href="index.php?action=backup_download&file=' . urlencode($b['name']) . '">↓</a> '
         . '<form method="post" style="display:inline" onsubmit="return confirm(\'Diesen Snapshot einspielen? Aktuelle Inhalte werden überschrieben.\')"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="file" value="' . pg_h($b['name']) . '"><button class="btn-add" name="restore_backup" value="1">↺ Einspielen</button></form> '
         . '<form method="post" style="display:inline" onsubmit="return confirm(\'Snapshot löschen?\')"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="file" value="' . pg_h($b['name']) . '"><button class="btn-danger sm" name="delete_backup" value="1">✕</button></form>'
         . '</td></tr>';
    }
    echo '</tbody></table>';
  }
  echo '<h2 class="sub-h" style="border-top:1px solid var(--line);padding-top:1.2rem;margin-top:1.6rem">Wiederherstellen</h2>';
  echo '<p class="hint" style="margin:0 0 .8rem">Lädt eine zuvor exportierte Backup-Datei hoch und <b>überschreibt</b> die aktuellen Inhalte mit dem Stand aus der Datei.</p>';
  echo '<form method="post" action="index.php?action=backup_import" enctype="multipart/form-data" '
     . 'onsubmit="return confirm(\'Backup wirklich einspielen? Die aktuellen Inhalte werden mit dem Stand aus der Datei überschrieben.\')">';
  echo '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">';
  echo '<div class="media-upload"><label class="btn-up">Datei wählen'
     . '<input type="file" name="backup" accept="application/json,.json" required '
     . 'onchange="this.closest(\'form\').querySelector(\'[data-impname]\').textContent=(this.files[0]||{}).name||\'Keine Datei gewählt\'"></label>'
     . '<span class="muted" data-impname>Keine Datei gewählt</span></div>';
  echo '<div class="editor-foot"><button class="btn-danger" type="submit">Backup einspielen</button></div>';
  echo '</form>';
  echo '</div>';
  pg_view_foot();
  exit;
}

/* ---- Aktivitätsprotokoll (nur Owner) ---- */
if (($_GET['view'] ?? '') === 'activity') {
  if (!pg_is_owner()) { header('Location: index.php'); exit; }
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_activity'])) {
    pg_csrf_check(); pg_save_json(PG_ACTIVITY_FILE, []); header('Location: index.php?view=activity&cleared=1'); exit;
  }
  $log = array_reverse(pg_load_json(PG_ACTIVITY_FILE));
  pg_view_head('Protokoll');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor wide sys">';
  if (isset($_GET['cleared'])) echo '<div class="flash ok">✓ Protokoll geleert.</div>';
  echo '<div class="editor-head"><div><h1>Protokoll</h1>'
     . '<p class="muted">Die letzten Aktionen im Dashboard (max. 300). IP-Adressen werden anonymisiert gespeichert.</p></div></div>';
  if (!$log) {
    echo '<div class="mailnote">Noch keine Aktivitäten aufgezeichnet.</div>';
  } else {
    echo '<table class="subs"><thead><tr><th>Zeitpunkt</th><th>Benutzer</th><th>Aktion</th><th>Details</th></tr></thead><tbody>';
    foreach ($log as $e) {
      echo '<tr><td>' . pg_h(str_replace('T', ' ', substr($e['time'] ?? '', 0, 16))) . '</td>'
         . '<td>' . pg_h($e['user'] ?? '') . '</td>'
         . '<td>' . pg_h($e['action'] ?? '') . '</td>'
         . '<td>' . pg_h($e['detail'] ?? '') . '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<form method="post" class="clear-form" onsubmit="return confirm(\'Protokoll wirklich leeren?\')">'
       . '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
       . '<button class="btn-danger" name="clear_activity" value="1">Protokoll leeren</button></form>';
  }
  echo '</div>';
  pg_view_foot();
  exit;
}

/* ---- Papierkorb (gelöschte Einträge) ---- */
if (($_GET['view'] ?? '') === 'trash') {
  if (!pg_logged_in()) { header('Location: index.php'); exit; }
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    $t = pg_trash_load();
    if (isset($_POST['empty_trash'])) {
      pg_save_json(PG_TRASH_FILE, []); header('Location: index.php?view=trash&emptied=1'); exit;
    }
    $i = (int) ($_POST['idx'] ?? -1);
    if (isset($t[$i])) {
      $entry = $t[$i];
      if (isset($_POST['restore'])) {
        $coll = $entry['collection']; $field = $entry['field'];
        if (isset($SCHEMA[$coll]) && pg_can($coll)) {
          $cur = pg_load_json($SCHEMA[$coll]['file']);
          if (!isset($cur[$field]) || !is_array($cur[$field])) $cur[$field] = [];
          $item = $entry['item'];
          // Adresse inzwischen vergeben? → eindeutige Variante, damit nichts doppelt ist
          if (is_array($item) && !empty($item['slug'])) {
            $taken = array_map(fn($x) => is_array($x) ? strtolower((string) ($x['slug'] ?? '')) : '', $cur[$field]);
            if (in_array(strtolower((string) $item['slug']), $taken, true)) {
              $base = (string) $item['slug']; $n = 2;
              while (in_array(strtolower($base . '-' . $n), $taken, true)) $n++;
              $item['slug'] = $base . '-' . $n;
            }
            if ($coll === 'games') pg_redirect_clear('games', (string) $item['slug']);
          }
          $cur[$field][] = $item;
          pg_save_json($SCHEMA[$coll]['file'], $cur);
          pg_log_activity('Wiederhergestellt', $entry['title'] . ' (' . $coll . ')');
        }
      }
      array_splice($t, $i, 1);
      pg_save_json(PG_TRASH_FILE, $t);
      header('Location: index.php?view=trash&' . (isset($_POST['restore']) ? 'restored=1' : 'deleted=1')); exit;
    }
    header('Location: index.php?view=trash'); exit;
  }
  $trash = pg_trash_load();
  $indexed = [];
  foreach ($trash as $i => $e) $indexed[] = [$i, $e];
  $indexed = array_reverse($indexed);
  pg_view_head('Papierkorb');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor wide sys">';
  if (isset($_GET['restored'])) echo '<div class="flash ok">✓ Eintrag wiederhergestellt.</div>';
  if (isset($_GET['deleted'])) echo '<div class="flash ok">✓ Endgültig gelöscht.</div>';
  if (isset($_GET['emptied'])) echo '<div class="flash ok">✓ Papierkorb geleert.</div>';
  echo '<div class="editor-head"><div><h1>Papierkorb</h1>'
     . '<p class="muted">Gelöschte Spiele &amp; Devlog-Beiträge der letzten Zeit – wiederherstellbar. Wiederherstellung fügt den Eintrag (deutsche Fassung) wieder hinzu.</p></div></div>';
  if (!$indexed) {
    echo '<div class="mailnote">Der Papierkorb ist leer. Hier landen gelöschte Spiele und Devlog-Beiträge automatisch.</div>';
  } else {
    echo '<table class="subs"><thead><tr><th>Eintrag</th><th>Bereich</th><th>Gelöscht</th><th></th></tr></thead><tbody>';
    foreach ($indexed as [$i, $e]) {
      $collLabel = $SCHEMA[$e['collection']]['label'] ?? $e['collection'];
      echo '<tr><td><b>' . pg_h($e['title']) . '</b></td><td>' . pg_h($collLabel) . '</td>'
         . '<td>' . pg_h(str_replace('T', ' ', substr($e['deletedAt'] ?? '', 0, 16))) . '</td><td style="white-space:nowrap">'
         . '<form method="post" style="display:inline">'
         . '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="idx" value="' . $i . '">'
         . '<button class="btn-add" name="restore" value="1">↩︎ Wiederherstellen</button></form> '
         . '<form method="post" style="display:inline" onsubmit="return confirm(\'Endgültig löschen? Das kann nicht rückgängig gemacht werden.\')">'
         . '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="idx" value="' . $i . '">'
         . '<button class="btn-danger sm" name="delete_perm" value="1">Löschen</button></form>'
         . '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<form method="post" class="clear-form" onsubmit="return confirm(\'Papierkorb komplett leeren? Alle Einträge gehen endgültig verloren.\')">'
       . '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
       . '<button class="btn-danger" name="empty_trash" value="1">Papierkorb leeren</button></form>';
  }
  echo '</div>';
  pg_view_foot();
  exit;
}

/* ---- Statistik (datenschutzfreundlich) ---- */
/* ---- SEO-Assistent (ganze Seite prüfen) ---- */
if (($_GET['view'] ?? '') === 'seo') {
  if (!pg_logged_in()) { header('Location: index.php'); exit; }
  $studio = pg_load_json(PG_DATA_DIR . '/studio.json');
  $games = pg_load_json(PG_DATA_DIR . '/games.json')['games'] ?? [];
  $posts = pg_load_json(PG_DATA_DIR . '/patchnotes.json')['posts'] ?? [];
  $team  = pg_load_json(PG_DATA_DIR . '/team.json')['members'] ?? [];
  $legal = pg_load_json(PG_DATA_DIR . '/legal.json');
  $checks = [];
  $add = function ($status, $label, $msg, $fix = '') use (&$checks) { $checks[] = compact('status', 'label', 'msg', 'fix'); };
  $has = fn($v) => trim((string) $v) !== '';

  // Grundlagen
  $add($has($studio['name'] ?? '') ? 'ok' : 'fail', 'Studio-Name', $has($studio['name'] ?? '') ? 'Gesetzt.' : 'Fehlt – wichtig für Titel & Marke.', 'index.php?collection=studio');
  $add($has($studio['tagline'] ?? '') || $has($studio['intro'] ?? '') ? 'ok' : 'warn', 'Tagline / Intro', $has($studio['tagline'] ?? '') || $has($studio['intro'] ?? '') ? 'Vorhanden.' : 'Kurzbeschreibung hilft Suchmaschinen & Social-Previews.', 'index.php?collection=studio');
  $add($has($studio['logo'] ?? '') ? 'ok' : 'warn', 'Logo', $has($studio['logo'] ?? '') ? 'Eigenes Logo hinterlegt.' : 'Kein Logo – es wird die Schrift-Wortmarke genutzt.', 'index.php?collection=studio');
  $add($has($studio['favicon'] ?? '') ? 'ok' : 'warn', 'Favicon', $has($studio['favicon'] ?? '') ? 'Gesetzt.' : 'Browser-Tab-Icon fehlt.', 'index.php?collection=studio');
  $add($has($studio['email'] ?? '') ? 'ok' : 'warn', 'Kontakt-E-Mail', $has($studio['email'] ?? '') ? 'Gesetzt.' : 'Für Presse & Kontakt empfehlenswert.', 'index.php?collection=studio');
  $add(count(array_filter((array) ($studio['socials'] ?? []), fn($x) => $has($x['url'] ?? '') && ($x['url'] ?? '') !== '#')) ? 'ok' : 'warn', 'Social-Links', 'Verlinkte Profile stärken Sichtbarkeit & „sameAs"-Daten.', 'index.php?collection=studio');
  // Technik
  $add(is_file(PG_MEDIA_DIR . '/og.jpg') ? 'ok' : 'fail', 'OG-Vorschaubild', is_file(PG_MEDIA_DIR . '/og.jpg') ? 'media/og.jpg vorhanden (Social-Preview).' : 'media/og.jpg fehlt – Links sehen beim Teilen schlecht aus.', 'index.php?view=media');
  $add(is_file(__DIR__ . '/../sitemap.php') ? 'ok' : 'warn', 'Sitemap', 'sitemap.xml wird dynamisch erzeugt.', '');
  $add(is_file(__DIR__ . '/../robots.txt') ? 'ok' : 'warn', 'robots.txt', 'Vorhanden.', '');
  // Recht (DE-Pflicht)
  $add($has($legal['impressum'] ?? '') ? 'ok' : 'fail', 'Impressum', $has($legal['impressum'] ?? '') ? 'Gefüllt.' : 'In Deutschland Pflicht!', 'index.php?collection=legal');
  $add($has($legal['datenschutz'] ?? '') ? 'ok' : 'fail', 'Datenschutzerklärung', $has($legal['datenschutz'] ?? '') ? 'Gefüllt.' : 'In Deutschland Pflicht!', 'index.php?collection=legal');

  // Spiele
  $gNoCover = 0; $gNoAlt = 0; $gNoTag = 0; $galleryNoAlt = 0;
  foreach ($games as $g) {
    if (!$has($g['cover'] ?? '')) $gNoCover++;
    elseif (!$has($g['coverAlt'] ?? '')) $gNoAlt++;
    if (!$has($g['tagline'] ?? '')) $gNoTag++;
    foreach ((array) ($g['blocks'] ?? []) as $bl) {
      if (($bl['type'] ?? '') === 'gallery') foreach ((array) ($bl['images'] ?? []) as $im) if ($has($im['image'] ?? '') && !$has($im['alt'] ?? '')) $galleryNoAlt++;
    }
  }
  if ($games) {
    $add($gNoCover ? 'warn' : 'ok', 'Spiel-Cover', $gNoCover ? $gNoCover . ' Spiel(e) ohne Cover-Bild.' : 'Alle Spiele haben ein Cover.', 'index.php?collection=games');
    $add($gNoAlt ? 'warn' : 'ok', 'Cover-Alt-Texte (Spiele)', $gNoAlt ? $gNoAlt . ' Spiel-Cover ohne Alt-Text (SEO & Barrierefreiheit).' : 'Alle Cover haben Alt-Texte.', 'index.php?collection=games');
    $add($gNoTag ? 'warn' : 'ok', 'Spiel-Taglines', $gNoTag ? $gNoTag . ' Spiel(e) ohne Kurzbeschreibung.' : 'Alle Spiele beschrieben.', 'index.php?collection=games');
    $add($galleryNoAlt ? 'warn' : 'ok', 'Galerie-Alt-Texte', $galleryNoAlt ? $galleryNoAlt . ' Galerie-Bild(er) ohne Alt-Text.' : 'Galerie-Bilder beschriftet.', 'index.php?collection=games');
  }
  // Devlog
  $pNoExcerpt = 0; $pNoAlt = 0;
  foreach ($posts as $p) {
    if (!$has($p['excerpt'] ?? '')) $pNoExcerpt++;
    if ($has($p['cover'] ?? '') && !$has($p['coverAlt'] ?? '')) $pNoAlt++;
  }
  if ($posts) {
    $add($pNoExcerpt ? 'warn' : 'ok', 'Devlog-Kurzfassungen', $pNoExcerpt ? $pNoExcerpt . ' Beitrag/Beiträge ohne Kurzfassung (Teaser/Meta-Description).' : 'Alle Beiträge haben eine Kurzfassung.', 'index.php?collection=patchnotes');
    $add($pNoAlt ? 'warn' : 'ok', 'Devlog-Titelbild-Alt', $pNoAlt ? $pNoAlt . ' Titelbild(er) ohne Alt-Text.' : 'Titelbilder beschriftet.', 'index.php?collection=patchnotes');
  }
  // Team
  $tNoAlt = 0; foreach ($team as $m) if ($has($m['photo'] ?? '') && !$has($m['photoAlt'] ?? '')) $tNoAlt++;
  if ($team) $add($tNoAlt ? 'warn' : 'ok', 'Team-Foto-Alt-Texte', $tNoAlt ? $tNoAlt . ' Foto(s) ohne Alt-Text.' : 'Team-Fotos beschriftet.', 'index.php?collection=team');

  $okN = count(array_filter($checks, fn($c) => $c['status'] === 'ok'));
  $warnN = count(array_filter($checks, fn($c) => $c['status'] === 'warn'));
  $failN = count(array_filter($checks, fn($c) => $c['status'] === 'fail'));
  $score = count($checks) ? (int) round(($okN + 0.5 * $warnN) / count($checks) * 100) : 100;

  pg_view_head('SEO-Assistent');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor wide sys">';
  echo '<div class="editor-head"><div><h1>SEO-Assistent</h1>'
     . '<p class="muted">Prüft deine ganze Seite auf Suchmaschinen- &amp; Social-Optimierung.</p></div></div>';
  $scoreColor = $score >= 80 ? '#5fd07f' : ($score >= 50 ? '#e6c07b' : '#e06c75');
  echo '<div class="seo-score"><div class="seo-ring" style="--p:' . $score . ';--c:' . $scoreColor . '"><span>' . $score . '</span></div>'
     . '<div><div class="seo-score-lbl">SEO-Punktzahl</div>'
     . '<div class="muted">' . $okN . ' ok · ' . $warnN . ' Hinweis' . ($warnN === 1 ? '' : 'e') . ' · ' . $failN . ' kritisch</div></div></div>';
  echo '<div class="seo-list">';
  $icon = ['ok' => '✓', 'warn' => '!', 'fail' => '✕'];
  foreach ($checks as $c) {
    echo '<div class="seo-item seo-' . $c['status'] . '">'
       . '<span class="seo-dot">' . $icon[$c['status']] . '</span>'
       . '<span class="seo-body"><span class="seo-label">' . pg_h($c['label']) . '</span>'
       . '<span class="seo-msg">' . pg_h($c['msg']) . '</span></span>'
       . ($c['fix'] ? '<a class="seo-fix" href="' . pg_h($c['fix']) . '">Beheben →</a>' : '')
       . '</div>';
  }
  echo '</div></div>';
  pg_view_foot();
  exit;
}

/* ---- Statistik: CSV-Export ---- */
if ($action === 'stats_csv') {
  if (!pg_logged_in()) { http_response_code(403); exit('Keine Berechtigung.'); }
  $s = pg_load_json(PG_DATA_DIR . '/stats.json');
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="planigames-statistik-' . date('Y-m-d') . '.csv"');
  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, ['Typ', 'Schlüssel', 'Wert']);
  fputcsv($out, ['gesamt', 'total', (int) ($s['total'] ?? 0)]);
  foreach (['days' => 'tag', 'pages' => 'seite', 'refs' => 'verweis', 'regions' => 'region'] as $k => $lbl) {
    $arr = $s[$k] ?? [];
    if ($k === 'days') ksort($arr); else arsort($arr);
    foreach ($arr as $key => $val) fputcsv($out, [$lbl, $key, (int) $val]);
  }
  fclose($out); exit;
}

if (($_GET['view'] ?? '') === 'stats') {
  if (!pg_logged_in()) { header('Location: index.php'); exit; }
  require_once __DIR__ . '/view-stats.php';
  pg_stats_view($SCHEMA);
  exit;
}

/* ---- Team & Zugänge (nur Owner) ---- */
if (($_GET['view'] ?? '') === 'users') {
  if (!pg_is_owner()) { header('Location: index.php'); exit; }
  $flash = ''; $inviteLink = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pg_csrf_check();
    if (isset($_POST['invite'])) {
      $email = trim($_POST['email'] ?? '');
      $role = ($_POST['role'] ?? 'editor') === 'owner' ? 'owner' : 'editor';
      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $flash = '<div class="flash err">Bitte gültige E-Mail eingeben.</div>'; }
      elseif (pg_user_find($email)) { $flash = '<div class="flash err">Diese Person hat bereits ein Konto.</div>'; }
      else {
        $token = pg_invite_create($email, $role);
        $inviteLink = pg_base_url() . '/index.php?action=register&token=' . $token;
        $sent = pg_send_invite_mail($email, $inviteLink, $role === 'owner' ? 'Owner' : 'Editor', pg_current_email());
        pg_log_activity('Einladung erstellt', $email . ' (' . $role . ')');
        $flash = '<div class="flash ok">✓ Einladung erstellt' . ($sent ? ' und per E-Mail verschickt' : ' (E-Mail konnte nicht versendet werden – Link unten kopieren)') . '.</div>';
      }
    } elseif (isset($_POST['updateuser'])) {
      $email = $_POST['email'] ?? '';
      $u = pg_user_find($email);
      if ($u) {
        $newRole = ($_POST['role'] ?? 'editor') === 'owner' ? 'owner' : 'editor';
        // Letzten Owner nicht herabstufen
        if (($u['role'] ?? '') === 'owner' && $newRole !== 'owner' && pg_owner_count() <= 1) {
          $flash = '<div class="flash err">Der letzte Owner kann nicht herabgestuft werden.</div>';
        } else {
          $areas = $newRole === 'owner' ? [] : array_values(array_intersect((array)($_POST['areas'] ?? []), array_keys(pg_areas_map())));
          pg_user_update($email, ['role' => $newRole, 'areas' => $areas]);
          pg_log_activity('Zugang geändert', $email . ' → ' . $newRole);
          $flash = '<div class="flash ok">Berechtigungen aktualisiert.</div>';
        }
      }
    } elseif (isset($_POST['revoke'])) {
      pg_invite_delete($_POST['token'] ?? ''); $flash = '<div class="flash ok">Einladung zurückgezogen.</div>';
    } elseif (isset($_POST['deluser'])) {
      $email = $_POST['email'] ?? '';
      if (strcasecmp($email, pg_current_email()) === 0) $flash = '<div class="flash err">Du kannst dich nicht selbst entfernen.</div>';
      elseif (($u = pg_user_find($email)) && ($u['role'] ?? '') === 'owner' && pg_owner_count() <= 1) $flash = '<div class="flash err">Der letzte Owner kann nicht entfernt werden.</div>';
      else { pg_user_delete($email); pg_log_activity('Zugang entfernt', $email); $flash = '<div class="flash ok">Zugang entfernt.</div>'; }
    }
  }
  pg_view_head('Zugänge');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor sys">';
  echo '<div class="editor-head"><div><h1>Zugänge &amp; Rollen</h1>'
     . '<p class="muted">Wer darf das Dashboard bearbeiten? Lade Leute per E-Mail ein.</p></div></div>';
  echo $flash;
  if ($inviteLink) echo '<div class="field"><label class="flabel">Einladungslink (kopieren &amp; senden)</label>'
     . '<input type="text" readonly onclick="this.select()" value="' . pg_h($inviteLink) . '"></div>';

  // Rollen-Erklärung
  echo '<div class="roles-note"><b>Owner</b> – darf alles: Inhalte bearbeiten <i>und</i> Mitglieder einladen/verwalten. '
     . '<b>Editor</b> – darf Inhalte bearbeiten. Pro Editor legst du unten fest, <i>welche Bereiche</i> er bearbeiten darf.</div>';

  // Aktive Mitglieder
  echo '<h2 class="sub-h">Mitglieder</h2>';
  foreach (pg_users_load() as $u) {
    $isSelf = strcasecmp($u['email'], pg_current_email()) === 0;
    $isOwner = ($u['role'] ?? '') === 'owner';
    $areas = pg_user_areas($u);
    echo '<div class="member">';
    echo '<div class="member-head"><div><div class="member-name">' . pg_h($u['name'] ?: '—')
       . ($isSelf ? ' <span class="muted">(du)</span>' : '') . '</div>'
       . '<div class="muted" style="font-size:.85rem">' . pg_h($u['email']) . '</div></div>'
       . '<span class="' . ($isOwner ? 'role-owner' : 'role-editor') . '">' . ($isOwner ? 'Owner' : 'Editor') . '</span></div>';
    if ($isSelf) {
      echo '<p class="muted" style="font-size:.83rem;margin:.6rem 0 0">Dein eigenes Konto – Rolle hier nicht änderbar.</p>';
    } else {
      echo '<form method="post" class="member-form"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
         . '<input type="hidden" name="email" value="' . pg_h($u['email']) . '">';
      echo '<label class="ml">Rolle</label>'
         . '<select name="role" onchange="this.closest(\'form\').querySelector(\'[data-areas]\').style.display=this.value===\'owner\'?\'none\':\'\'">'
         . '<option value="editor"' . ($isOwner ? '' : ' selected') . '>Editor</option>'
         . '<option value="owner"' . ($isOwner ? ' selected' : '') . '>Owner</option></select>';
      echo '<div data-areas class="areas"' . ($isOwner ? ' style="display:none"' : '') . '><span class="ml">Darf bearbeiten:</span>';
      foreach (pg_areas_map() as $k => $lbl) {
        echo '<label class="chk"><input type="checkbox" name="areas[]" value="' . pg_h($k) . '"'
           . (in_array($k, $areas, true) ? ' checked' : '') . '> ' . pg_h($lbl) . '</label>';
      }
      echo '</div>';
      echo '<div class="member-actions"><button class="btn-add" name="updateuser" value="1">Speichern</button>'
         . '<button class="btn-danger sm" name="deluser" value="1" onclick="return confirm(\'Zugang wirklich entfernen?\')">Entfernen</button></div>';
      echo '</form>';
    }
    echo '</div>';
  }

  // Einladen
  echo '<h2 class="sub-h">Neues Mitglied einladen</h2>';
  echo '<form method="post" class="invite-form"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">';
  echo '<input type="email" name="email" placeholder="email@beispiel.de" required>';
  echo '<select name="role"><option value="editor">Editor (Inhalte bearbeiten)</option><option value="owner">Owner (darf auch einladen)</option></select>';
  echo '<button class="btn-primary" name="invite" value="1">Einladen</button></form>';

  // Offene Einladungen
  $inv = pg_invites_load();
  if ($inv) {
    echo '<h2 class="sub-h">Offene Einladungen</h2><table class="subs"><thead><tr><th>E-Mail</th><th>Rolle</th><th>Link</th><th></th></tr></thead><tbody>';
    foreach ($inv as $x) {
      $link = pg_base_url() . '/index.php?action=register&token=' . $x['token'];
      echo '<tr><td>' . pg_h($x['email']) . '</td><td>' . pg_h($x['role']) . '</td>'
         . '<td><input type="text" readonly onclick="this.select()" value="' . pg_h($link) . '" style="font-size:.75rem"></td>'
         . '<td><form method="post" style="margin:0"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
         . '<input type="hidden" name="token" value="' . pg_h($x['token']) . '">'
         . '<button class="btn-danger sm" name="revoke" value="1">Zurückziehen</button></form></td></tr>';
    }
    echo '</tbody></table>';
  }
  echo '</div>';
  pg_view_foot();
  exit;
}

/* ---- Editor ---- */
if (isset($_GET['collection']) && isset($SCHEMA[$_GET['collection']])) {
  $key = $_GET['collection'];
  if (!pg_can($key)) { header('Location: index.php'); exit; }
  $coll = $SCHEMA[$key];
  $lang = ($_GET['lang'] ?? 'de') === 'en' ? 'en' : 'de';
  // Spiele: eigene Verwaltung (Liste + Einzel-Editor mit Reitern)
  if ($key === 'games') { require_once __DIR__ . '/view-games.php'; pg_games_view($SCHEMA, $lang); exit; }
  // Devlog & Team: Liste + Detail (wie die Spiele)
  if ($key === 'patchnotes' || $key === 'team') { require_once __DIR__ . '/view-items.php'; pg_items_view($SCHEMA, $key, $lang); exit; }
  $previewUrl = [
    'studio' => '../index.html', 'team' => '../index.html#team-section',
    'games' => '../games.html', 'patchnotes' => '../devlog.php', 'legal' => '../rechtliches.html',
  ][$key] ?? '../index.html';
  $withLang = fn($u, $l) => preg_replace('/(#.*)?$/', (strpos($u, '?') === false ? '?' : '&') . 'lang=' . $l . '$1', $u, 1);
  $trc = pg_tr_state($SCHEMA, $key)['count'];
  $trOpen = $trc['outdated'] + $trc['missing'] + $trc['unchecked'];
  $trPct = $trc['total'] ? (int) floor($trc['ok'] / $trc['total'] * 100) : 100;
  $langSw = pg_lang_switch('index.php?collection=' . $key, 'index.php?collection=' . $key . '&lang=en', $lang, $trPct, $trOpen);

  /* ---- Englisch: einheitliche Übersetzungs-Ansicht (Deutsch ist die Vorlage) ---- */
  if ($lang === 'en') {
    require_once __DIR__ . '/view-translate.php';
    pg_view_head($coll['label'] . ' · Englisch');
    pg_view_topbar($SCHEMA, $key);
    if (isset($_GET['saved'])) echo '<div class="flash ok">✓ Englisch gespeichert – die Website ist aktuell.</div>';
    if (isset($_GET['error'])) echo '<div class="flash err">Konnte nicht speichern – Schreibrechte am Ordner data/ prüfen.</div>';
    echo '<div class="tr-page"><div class="tr-pagehead"><div><h1>' . pg_h($coll['label']) . ' <span>· Englisch</span></h1>'
       . '<p>Alle englischen Texte dieses Bereichs – links jeweils das deutsche Original.</p></div>'
       . '<div class="tr-ph-acts">' . $langSw
       . '<a class="btn btn-sm" href="' . pg_h($withLang($previewUrl, 'en')) . '" target="_blank" rel="noopener">' . pg_icon('ext') . 'Ansehen (EN)</a>'
       . '<button class="btn-primary btn-sm" type="submit" form="trf">' . pg_icon('check') . 'Englisch speichern</button></div></div>';
    echo pg_tr_view($SCHEMA, $key, '', ['back' => 'index.php?collection=' . rawurlencode($key) . '&lang=en']);
    echo '</div>';
    pg_view_foot();
    exit;
  }
  // Studio & Rechtliches: Abschnitte mit Reitern
  if ($key === 'studio' || $key === 'legal') { require_once __DIR__ . '/view-sections.php'; pg_sections_view($SCHEMA, $key); exit; }
  $data = pg_load_json($coll['file']);

  pg_view_head($coll['label']);
  pg_view_topbar($SCHEMA, $key);
  if (isset($_GET['saved']))      echo '<div class="flash ok">✓ Gespeichert. Änderungen sind live auf der Website.</div>';
  if (isset($_GET['sent']))       echo '<div class="flash ok">📣 Newsletter verschickt: ' . (int)$_GET['sent'] . ' Abonnent' . ((int)$_GET['sent'] === 1 ? '' : 'en') . ' benachrichtigt.</div>';
  if (isset($_GET['error']))      echo '<div class="flash err">Konnte nicht speichern – Schreibrechte am Ordner data/ prüfen.</div>';
  $previewUrl = $withLang($previewUrl, 'de');
  // Bei „Spiele" direkt die erste Spielseite zeigen (dort baut man die Blöcke), nicht nur die Übersicht
  if ($key === 'games') {
    $firstSlug = '';
    foreach (($data['games'] ?? []) as $gEntry) { if (!empty($gEntry['slug'])) { $firstSlug = (string) $gEntry['slug']; break; } }
    $previewUrl = $firstSlug !== '' ? '../game.php?slug=' . rawurlencode($firstSlug) : '../games.html';
  }
  echo '<form method="post" class="editor" id="editor" data-autosave data-preview="' . pg_h($previewUrl) . '">';
  echo '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">';
  echo '<input type="hidden" name="collection" value="' . pg_h($key) . '">';
  echo '<input type="hidden" name="lang" value="de">';
  echo '<div class="editor-head"><div><h1>' . pg_h($coll['icon']) . ' ' . pg_h($coll['label']) . '</h1>'
     . '<p class="muted">Änderungen werden direkt auf dem Server gespeichert. Englisch zieht automatisch nach.</p></div>'
     . '<div class="editor-actions"><span class="save-status" data-save-status></span>' . $langSw
     . '<button type="button" class="btn-add" data-split-toggle title="Live-Vorschau neben dem Editor">⊟ Vorschau</button>'
     . '<a class="btn-preview" href="' . pg_h($previewUrl) . '" target="_blank" rel="noopener">↗ Tab</a>'
     . '<button class="btn-primary" type="submit" name="save" value="1">Speichern</button></div></div>';
  echo '<div class="fields">';
  echo pg_render_fields($coll['fields'], $data, 'd', $key);
  echo '</div>';
  echo '<div class="editor-foot"><button class="btn-primary" type="submit" name="save" value="1">Speichern</button></div>';
  echo '</form>';
  pg_view_foot();
  exit;
}

/* ---- Cockpit (Startseite) ---- */
pg_view_head('Cockpit');
pg_view_topbar($SCHEMA, null);
$me = pg_current_user() ?: [];
$firstName = trim(explode(' ', trim((string) ($me['name'] ?? '')))[0] ?? '');
$isOwner = pg_is_owner();
$canSubs = pg_can('subscribers'); $canCont = pg_can('contacts');
$canMail = pg_mailbox_access(); $canMailMain = pg_can('mail');   // irgendein Postfach / Hauptpostfach
$gamesData = array_values(array_filter((array) (pg_load_json(PG_DATA_DIR . '/games.json')['games'] ?? []), 'is_array'));
$gameTitle = [];
foreach ($gamesData as $g) if (!empty($g['slug'])) $gameTitle[strtolower((string) $g['slug'])] = (string) ($g['title'] ?? $g['slug']);
$sugg = pg_load_json(PG_DATA_DIR . '/suggestions.json'); if (!is_array($sugg)) $sugg = [];
$sugg = array_values(array_filter($sugg, 'is_array'));
$wl = pg_load_json(PG_DATA_DIR . '/waitlist.json'); if (!is_array($wl)) $wl = [];
$wl = array_values(array_filter($wl, fn($e) => is_array($e) && !empty($e['email'])));
$subs = pg_load_json(PG_DATA_DIR . '/subscribers.json'); if (!is_array($subs)) $subs = [];
$subs = array_values(array_filter($subs, 'is_array'));
$st = pg_load_json(PG_DATA_DIR . '/stats.json');
$statDays = (array) ($st['days'] ?? []);
$statPages = (array) ($st['pages'] ?? []);
$cutWeek = date('Y-m-d', strtotime('-6 day'));
$sinceWeek = fn($list) => count(array_filter($list, fn($r) => substr((string) ($r['date'] ?? ''), 0, 10) >= $cutWeek));
$scopeName = fn($sc) => $sc === '' ? 'Startseite' : ($gameTitle[strtolower((string) $sc)] ?? $sc);

/* ── „Heute wichtig": priorisierte Aufgaben aus allen Bereichen ── */
$todo = [];   // [icon, ton, titel, info, link, button]
$sec = pg_selfcheck_data();
$alarm = ($sec['exposed'] ?? null) === true;   // wird als Banner ganz oben gezeigt
// Ungelesene Mails & Kontaktanfragen stehen prominent unter „Neue Nachrichten“ (nicht doppelt als Aufgabe)
$mailUnread = $canMail ? pg_mail_unread_total() : 0;
$contUnread = $canCont ? pg_contacts_unread() : 0;
if ($canCont && ($n = pg_suggestions_pending())) {
  $by = [];
  foreach ($sugg as $s) if (empty($s['approved'])) { $k = $scopeName((string) ($s['scope'] ?? '')); $by[$k] = ($by[$k] ?? 0) + 1; }
  arsort($by);
  $todo[] = ['bulb', 'warn', $n . ' Vorschl' . ($n === 1 ? 'ag wartet' : 'äge warten') . ' auf Freigabe', implode(' · ', array_map(fn($k, $v) => $k . ' ' . $v, array_keys($by), $by)), 'index.php?view=suggestions', 'Prüfen'];
}
if ($canCont && ($n = pg_comments_pending())) $todo[] = ['chat', 'info', $n . ' Kommentar' . ($n === 1 ? '' : 'e') . ' zur Moderation', 'Devlog-Kommentare warten auf Freigabe', 'index.php?view=comments', 'Prüfen'];
// Board: überfällige & bald fällige Karten
$due = [];
$tomorrow = date('Y-m-d', strtotime('+1 day'));
foreach ((array) (pg_board_load()['boards'] ?? []) as $bd) foreach ((array) ($bd['columns'] ?? []) as $col) foreach ((array) ($col['cards'] ?? []) as $card) {
  if (!is_array($card) || !empty($card['archived']) || empty($card['due'])) continue;
  if ($card['due'] <= $tomorrow) $due[] = ['t' => (string) ($card['title'] ?? ''), 'd' => (string) $card['due'], 'g' => (string) ($card['game'] ?? ''), 'b' => (string) ($bd['id'] ?? '')];
}
usort($due, fn($a, $b) => strcmp($a['d'], $b['d']));
if ($due) {
  $first = $due[0];
  $over = $first['d'] < date('Y-m-d');
  $when = $over ? 'überfällig seit ' . date('d.m.', strtotime($first['d'])) : ($first['d'] === date('Y-m-d') ? 'heute fällig' : 'morgen fällig');
  $todo[] = ['kanban', $over ? 'danger' : 'ok', 'Board: „' . mb_strimwidth($first['t'], 0, 48, '…') . '“ ist ' . $when,
    (count($due) > 1 ? '+' . (count($due) - 1) . ' weitere Karte' . (count($due) > 2 ? 'n' : '') . ' bald fällig' : ($first['g'] !== '' ? $scopeName($first['g']) : 'Planungs-Board')),
    'index.php?view=board' . ($first['b'] !== '' ? '&board=' . rawurlencode($first['b']) : ''), 'Ansehen'];
}
$i18n = pg_tr_report($SCHEMA);
foreach ($i18n as $k => $r) $i18n[$k]['open'] = $r['outdated'] + $r['missing'] + $r['unchecked'];
$gaps = array_filter($i18n, fn($r) => $r['open'] > 0);
uasort($gaps, fn($a, $b) => $b['open'] <=> $a['open']);
$trAuto = !empty(pg_tr_settings()['auto']);
// bei automatischem Nachziehen nur melden, was wirklich jemand ansehen muss (ungeprüfte Altbestände, Texte für Handarbeit)
foreach ($gaps as $k => $r) $gaps[$k]['need'] = $trAuto ? $r['unchecked'] + (int) ($r['skipped'] ?? 0) : $r['open'];
uasort($gaps, fn($a, $b) => $b['need'] <=> $a['need']);
foreach (array_slice($gaps, 0, 2, true) as $k => $r) {
  if (!$r['need']) continue;
  $bits = array_filter([!$trAuto && $r['outdated'] ? $r['outdated'] . ' veraltet' : '', !$trAuto && $r['missing'] ? $r['missing'] . ' fehlen' : '', $r['unchecked'] ? $r['unchecked'] . ' ungeprüft' : '',
                        $trAuto && !empty($r['skipped']) ? $r['skipped'] . ' von Hand übersetzen' : '']);
  $todo[] = ['globe', 'info', $r['label'] . ': Englisch prüfen', implode(' · ', $bits), 'index.php?collection=' . rawurlencode($k) . '&lang=en', 'Ansehen'];
}
if ($me && !pg_user_has_2fa($me)) $todo[] = ['shield', 'warn', 'Zwei-Faktor-Anmeldung aktivieren', 'schützt dein Konto zusätzlich zum Passwort', 'index.php?view=account', 'Einrichten'];
$backups = $isOwner ? pg_backup_list() : [];
$lastBackup = $backups ? (int) $backups[0]['time'] : 0;
if ($isOwner && (!$lastBackup || $lastBackup < time() - 3 * 86400)) $todo[] = ['archive', 'warn', $lastBackup ? 'Letztes Backup ist älter als 3 Tage' : 'Noch kein Backup vorhanden', 'Ein Klick sichert alle Inhalte', 'index.php?view=backup', 'Sichern'];

$toneVar = ['accent' => 'var(--accent)', 'violet' => 'var(--violet)', 'warn' => 'var(--warn)', 'info' => 'var(--info)', 'ok' => 'var(--ok)', 'danger' => 'var(--danger)'];
$toneSoft = ['accent' => 'var(--accent-soft)', 'violet' => 'var(--violet-soft)', 'warn' => 'var(--warn-soft)', 'info' => 'var(--info-soft)', 'ok' => 'var(--ok-soft)', 'danger' => 'var(--danger-soft)'];
$nTodo = count($todo);

/* ── Kopf ── */
$fmtDate = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'][(int) date('w')] . ', ' . (int) date('j') . '. '
  . ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int) date('n')];
$nNew = $mailUnread + $contUnread;
$leadBits = [];
if ($nNew) $leadBits[] = '<b>' . $nNew . ' neue Nachricht' . ($nNew === 1 ? '' : 'en') . '</b>';
if ($nTodo) $leadBits[] = '<b>' . $nTodo . ' Aufgabe' . ($nTodo === 1 ? '' : 'n') . '</b>';
echo '<div class="ck">';
echo '<div class="ck-hello"><div><div class="ck-eyebrow">' . pg_h($fmtDate) . '</div>'
   . '<h1 class="ck-title">' . pg_h(pg_greeting()) . ($firstName !== '' ? ', ' . pg_h($firstName) : '') . ' 👋</h1>'
   . '<p class="ck-lead">' . ($leadBits ? implode(' und ', $leadBits) . ' warten auf dich — alles andere läuft.' : 'Alles erledigt — nichts wartet auf dich. Zeit fürs Spiel! 🎮') . '</p></div>';
echo '<div class="ck-quick">';
if ($canMail) echo '<a class="btn" href="mail.php?tab=compose">' . pg_icon('mail') . 'Mail schreiben</a>';
if (pg_can('patchnotes')) echo '<a class="btn" href="index.php?collection=patchnotes&amp;new=1">' . pg_icon('devlog') . 'Devlog-Beitrag</a>';
if (pg_can('games')) echo '<a class="btn btn-primary" href="index.php?collection=games">' . pg_icon('game') . 'Spiele bearbeiten</a>';
echo '</div></div>';

if ($alarm) echo '<div class="ck-alarm" role="alert">' . pg_icon('alert') . '<div><b>Interne Daten sind öffentlich erreichbar</b>'
   . '<span>Die neuen .htaccess-Dateien (im Hauptordner und in data/) per FTP hochladen – dann verschwindet dieser Hinweis.</span></div></div>';

/* ── Kennzahlen (groß) ── */
$kpis = [];
$vis14 = pg_stats_series($statDays, 14);
$last7 = array_sum(array_slice($vis14, -7)); $prev7 = array_sum(array_slice($vis14, 0, 7));
$delta = $prev7 > 0 ? (int) round(($last7 - $prev7) / $prev7 * 100) : null;
$kpis[] = ['eye', 'Besuche · 7 Tage', number_format($last7, 0, ',', '.'), $delta === null ? '' : ($delta >= 0 ? '+' : '') . $delta . ' %', $delta === null || $delta >= 0 ? 'up' : 'down',
  'gesamt ' . number_format((int) ($st['total'] ?? 0), 0, ',', '.') . ' · heute ' . (int) end($vis14), array_values($vis14), '#ff9a3d', 'index.php?view=stats'];
if ($canSubs) {
  $kpis[] = ['list', 'Beta-Warteliste', number_format(count($wl), 0, ',', '.'), '+' . $sinceWeek($wl), 'up', 'neue Anmeldungen diese Woche', array_values(pg_daily_counts($wl, 14)), '#3ddc97', 'index.php?view=waitlist'];
  $conf = count(array_filter($subs, fn($r) => ($r['confirmed'] ?? true) !== false));
  $kpis[] = ['mega', 'Newsletter', number_format(count($subs), 0, ',', '.'), '+' . $sinceWeek($subs), 'up', $conf . ' bestätigt', array_values(pg_daily_counts($subs, 14)), '#6ea8ff', 'index.php?view=subscribers'];
}
if ($canCont) {
  $kpis[] = ['bulb', 'Vorschläge', number_format(count($sugg), 0, ',', '.'), '+' . $sinceWeek($sugg), 'up', 'davon ' . pg_suggestions_pending() . ' offen', array_values(pg_daily_counts($sugg, 14)), '#ffc53d', 'index.php?view=suggestions'];
}
echo '<div class="ck-kpis-wrap"><div class="ck-kpis" data-n="' . count($kpis) . '" title="Verlauf der letzten 14 Tage">';
foreach ($kpis as [$ic, $label, $val, $d, $dir, $sub, $series, $col, $href]) {
  echo '<a class="ck-card ck-kpi" href="' . pg_h($href) . '"><div class="ck-kpi-l">' . pg_icon($ic) . pg_h($label) . pg_icon('chev', 'ck-kpi-go') . '</div>'
     . '<div class="ck-kpi-v">' . pg_h($val) . ($d !== '' ? '<span class="ck-delta ' . $dir . '">' . pg_h($d) . '</span>' : '') . '</div>'
     . '<div class="ck-kpi-s">' . pg_h($sub) . '</div>' . pg_spark_svg($series, $col) . '</a>';
}
echo '</div></div>';

/* ── Neue Nachrichten (prominent) + Aufgaben (kompakt, rechts) ── */
echo '<div class="ck-main">';
if ($canMail || $canCont) {
  $prev = $canMail ? pg_inbox_preview_all(false, 60) : ['items' => [], 'stale' => false];
  $needRefresh = $canMail && $prev['stale'];
  echo '<section class="ck-card ck-inbox"' . ($needRefresh ? ' data-ck-refresh' : '') . '><div class="ck-card-h"><span class="ck-card-t">' . pg_icon('inbox') . 'Neue Nachrichten</span>'
     . '<span class="ck-count' . ($nNew ? '' : ' zero') . '" data-ck-unread>' . $nNew . '</span>'
     . '<span class="ck-sync" data-ck-sync' . ($needRefresh ? '' : ' hidden') . '>' . pg_icon('refresh') . 'wird aktualisiert …</span>'
     . '<span class="ck-links">' . ($canMail ? '<a class="ck-more" href="mail.php">Postfach' . ($mailUnread ? ' <b>' . $mailUnread . '</b>' : '') . pg_icon('chev') . '</a>' : '')
     . ($canCont ? '<a class="ck-more" href="index.php?view=contacts">Anfragen' . ($contUnread ? ' <b>' . $contUnread . '</b>' : '') . pg_icon('chev') . '</a>' : '') . '</span></div>'
     . '<div data-ck-msgs>' . pg_ck_messages($prev['items']) . '</div>'
     . ($canMailMain && !pg_mail_configured_recv() ? '<p class="ck-hint">' . pg_icon('mail') . 'Postfach noch nicht verbunden – ' . (pg_is_owner() ? '<a href="mail.php?tab=settings">jetzt einrichten</a>' : 'der Owner kann es unter „Postfach → Einstellungen“ verbinden') . '.</p>' : '')
     . '</section>';
}
echo '<section class="ck-card ck-tasks"><div class="ck-card-h"><span class="ck-card-t">' . pg_icon('zap') . 'Zu erledigen</span>'
   . ($nTodo ? '<span class="ck-count sm">' . $nTodo . '</span>' : '') . '</div>';
if ($todo) {
  echo '<ul class="ck-todo">';
  foreach ($todo as $ti => [$ic, $tone, $t, $m, $href, $cta]) {
    $inner = '<span class="ck-todo-ic" style="color:' . $toneVar[$tone] . ';background:' . $toneSoft[$tone] . '">' . pg_icon($ic) . '</span>'
       . '<span class="ck-todo-tx"><span class="ck-todo-t">' . pg_h($t) . '</span>' . ($m !== '' ? '<span class="ck-todo-m">' . pg_h($m) . '</span>' : '') . '</span>';
    echo '<li class="' . ($tone === 'danger' ? 'is-danger' : '') . ($ti >= 6 ? ' ck-more-item' : '') . '"' . ($ti >= 6 ? ' hidden' : '') . '>' . ($href !== ''
      ? '<a class="ck-todo-row" href="' . pg_h($href) . '" title="' . pg_h($cta) . '">' . $inner . pg_icon('chev', 'ck-todo-go') . '</a>'
      : '<div class="ck-todo-row">' . $inner . '</div>') . '</li>';
  }
  echo '</ul>';
  if ($nTodo > 6) echo '<button type="button" class="ck-showmore" data-ck-showmore>+' . ($nTodo - 6) . ' weitere anzeigen</button>';
} else {
  echo '<div class="ck-empty sm">' . pg_icon('check') . '<b>Alles erledigt.</b><span>Fällige Karten, Freigaben & Hinweise erscheinen hier.</span></div>';
}
echo '</section>';
echo '</div>';

/* ── Spiele ── */
if (pg_can('games') && $gamesData) {
  $stLbl = ['development' => ['In Entwicklung', 'st-dev'], 'announced' => ['Angekündigt', 'st-ann'], 'demo' => ['Demo verfügbar', 'st-demo'],
            'early' => ['Early Access', 'st-early'], 'released' => ['Veröffentlicht', 'st-rel'], 'paused' => ['Pausiert', 'st-paused']];
  echo '<div class="ck-sec"><h2>Deine Spiele</h2><a class="ck-more" href="index.php?collection=games">Alle verwalten' . pg_icon('chev') . '</a></div>';
  echo '<div class="ck-games-wrap"><div class="ck-games" data-n="' . min(5, count($gamesData)) . '">';
  foreach ($gamesData as $g) {
    $slug = (string) ($g['slug'] ?? ''); $lslug = strtolower($slug);
    $cover = (string) ($g['cover'] ?? '');
    [$cpath] = explode('#', $cover . '#');
    $fp = preg_match('/#focus=(\d+),(\d+)/', $cover, $m) ? $m[1] . '% ' . $m[2] . '%' : '50% 50%';
    $stt = $stLbl[$g['status'] ?? 'development'] ?? $stLbl['development'];
    $nW = count(array_filter($wl, fn($e) => strtolower((string) ($e['scope'] ?? '')) === $lslug));
    $nS = count(array_filter($sugg, fn($s) => strtolower((string) ($s['scope'] ?? '')) === $lslug));
    $nV = (int) ($statPages['game:' . $slug] ?? 0);
    $acc = preg_match('/^#[0-9a-f]{6}$/i', (string) ($g['accent'] ?? '')) ? $g['accent'] : '#ff7d1a';
    echo '<article class="ck-game" style="--acc:' . pg_h($acc) . '"><a class="ck-game-media" href="index.php?collection=games&amp;game=' . rawurlencode($slug) . '">'
       . ($cpath !== '' ? '<img class="cv" src="' . pg_h($cpath) . '" alt="" loading="lazy" style="object-position:' . $fp . '">' : '')
       . '<span class="chip ' . $stt[1] . '"><i></i>' . pg_h($stt[0]) . '</span>'
       . (!empty($g['featured']) ? '<span class="ck-star">★ Startseite</span>' : '')
       . (function () use ($g, $slug) {               // Logo groß & mittig – nur der sichtbare Teil (ohne durchsichtigen Rand)
           $src = pg_logo_src($g);
           if ($src === '') return '<span class="ttl">' . pg_h($g['title'] ?? $slug) . '</span>';
           $box = pg_logo_box_parse($g['logoBox'] ?? '', $src);
           if ($box) return pg_logo_crop_html($src, $box, (string) ($g['title'] ?? ''), 'ck-glogo');
           $src2 = preg_match('#^(https?:)?//|^data:#', $src) ? $src : '../' . ltrim($src, '/');
           return '<span class="ck-glogo is-plain" data-logo-sync="' . pg_h($slug) . '" data-logo-src="' . pg_h($src) . '"><img src="' . pg_h($src2) . '" alt="' . pg_h($g['title'] ?? '') . '"></span>';
         })()
       . '</a><div class="ck-game-stats">'
       . '<div><b>' . number_format($nW, 0, ',', '.') . '</b><span>Warteliste</span></div>'
       . '<div><b>' . $nS . '</b><span>Vorschläge</span></div>'
       . '<div><b>' . number_format($nV, 0, ',', '.') . '</b><span>Aufrufe</span></div></div>'
       . '<div class="ck-game-acts"><a class="btn btn-sm" href="index.php?collection=games&amp;game=' . rawurlencode($slug) . '">' . pg_icon('edit') . 'Bearbeiten</a>'
       . '<a class="btn btn-sm btn-ghost" href="../game.php?slug=' . rawurlencode($slug) . '" target="_blank" rel="noopener">' . pg_icon('ext') . 'Ansehen</a></div></article>';
  }
  echo '</div></div>';
}

/* ── Aktivität + System & Übersetzungen ── */
echo '<div class="ck-two">';
echo '<section class="ck-card"><div class="ck-card-h"><span class="ck-card-t">' . pg_icon('clock') . ($isOwner ? 'Letzte Aktivität' : 'Zuletzt bearbeitet') . '</span>'
   . ($isOwner ? '<a class="ck-more" href="index.php?view=activity">Protokoll' . pg_icon('chev') . '</a>' : '') . '</div><ul class="ck-feed">';
if ($isOwner) {
  $names = [];
  foreach (pg_users_load() as $u) if (!empty($u['email'])) $names[strtolower($u['email'])] = trim(explode(' ', trim((string) ($u['name'] ?? '')))[0] ?? '');
  // gleiche Aktionen derselben Person direkt hintereinander zusammenfassen („3× angemeldet“)
  $log = []; $grpKey = null;
  foreach (array_reverse((array) pg_load_json(PG_ACTIVITY_FILE)) as $a) {
    if (!is_array($a)) continue;
    $k = strtolower((string) ($a['user'] ?? '')) . '|' . ($a['action'] ?? '') . '|' . (($a['action'] ?? '') === 'login' ? '' : ($a['detail'] ?? ''));
    if ($k === $grpKey) { $log[count($log) - 1]['n']++; continue; }
    if (count($log) >= 5) break;
    $a['n'] = 1; $log[] = $a; $grpKey = $k;
  }
  $icMap = ['login' => 'user', 'Gespeichert' => 'edit', 'E-Mail gesendet' => 'send', 'Newsletter verschickt' => 'mega', 'Abgemeldet' => 'logout',
            'Wiederhergestellt' => 'undo', 'Backup eingespielt' => 'archive', 'Backup wiederhergestellt' => 'archive', 'Keys hinzugefügt' => 'key',
            'Einladung erstellt' => 'user', 'Zugang geändert' => 'shield', 'Zugang entfernt' => 'shield'];
  foreach ($log as $a) {
    if (!is_array($a)) continue;
    $who = (string) ($a['user'] ?? '');
    $nm = $names[strtolower($who)] ?? '';
    $nm = $nm !== '' ? $nm : (strpos($who, '@') !== false ? strstr($who, '@', true) : $who);
    $act = (string) ($a['action'] ?? ''); $det = trim((string) ($a['detail'] ?? ''));
    $verbs = ['login' => 'hat sich angemeldet', 'Abgemeldet' => 'hat sich abgemeldet', 'Gespeichert' => 'hat gespeichert',
              'E-Mail gesendet' => 'hat eine E-Mail gesendet', 'Newsletter verschickt' => 'hat den Newsletter verschickt',
              'Wiederhergestellt' => 'hat wiederhergestellt', 'Backup eingespielt' => 'hat ein Backup eingespielt',
              'Backup wiederhergestellt' => 'hat ein Backup wiederhergestellt', 'Keys hinzugefügt' => 'hat Keys hinzugefügt',
              'Einladung erstellt' => 'hat eine Einladung erstellt', 'Zugang geändert' => 'hat einen Zugang geändert',
              'Zugang entfernt' => 'hat einen Zugang entfernt', '2FA deaktiviert' => 'hat 2FA deaktiviert',
              '2FA Backup-Codes erneuert' => 'hat die 2FA-Backup-Codes erneuert'];
    $label = $verbs[$act] ?? (strncmp($act, '2FA aktiviert', 13) === 0 ? 'hat ' . $act : '· ' . $act);
    if ($a['n'] > 1) $label .= ' (' . $a['n'] . '×)';
    if ($act === 'login') $det = preg_match('/·\s*(.+)$/u', $det, $mm) ? $mm[1] : '';
    $t = strtotime((string) ($a['time'] ?? '')) ?: 0;
    echo '<li><span class="ck-fi">' . pg_icon($icMap[$act] ?? 'clock') . '</span><div><div class="ck-ft"><b>' . pg_h($nm ?: '—') . '</b> ' . pg_h($label)
       . ($det !== '' && $act !== 'login' ? ' · <span class="muted">' . pg_h(mb_strimwidth($det, 0, 70, '…')) . '</span>' : '') . '</div>'
       . '<div class="ck-fm">' . ($t ? pg_h(pg_time_ago($t)) : '') . ($act === 'login' && $det !== '' ? ' · ' . pg_h($det) : '') . '</div></div></li>';
  }
  if (!$log) echo '<li class="muted">Noch keine Aktivität protokolliert.</li>';
} else {
  $recent = [];
  foreach ($SCHEMA as $rk => $rc) {
    if (!pg_can($rk) || empty($rc['file']) || !is_file($rc['file'])) continue;
    $recent[] = [$rk, $rc['label'], filemtime($rc['file'])];
  }
  usort($recent, fn($a, $b) => $b[2] - $a[2]);
  foreach (array_slice($recent, 0, 6) as [$rk, $lbl, $mt]) {
    echo '<li><span class="ck-fi">' . pg_icon('edit') . '</span><div><div class="ck-ft"><a href="index.php?collection=' . pg_h($rk) . '"><b>' . pg_h($lbl) . '</b></a></div><div class="ck-fm">' . pg_h(pg_time_ago($mt)) . '</div></div></li>';
  }
}
echo '</ul></section>';

echo '<div class="ck-col">';
// System & Sicherheit
$sys = [];
$exp = $sec['exposed'] ?? null;
$sys[] = ['lock', $exp === true ? 'danger' : ($exp === false ? 'ok' : 'muted'), 'Schutz interner Daten', $exp === true ? 'AUS – .htaccess hochladen!' : ($exp === false ? 'aktiv' : 'nicht prüfbar')];
if ($isOwner) {
  $us = pg_users_load(); $with = count(array_filter($us, 'pg_user_has_2fa'));
  $sys[] = ['shield', $with === count($us) ? 'ok' : 'warn', 'Zwei-Faktor-Anmeldung', $with . ' von ' . count($us) . ' Admins'];
  $sys[] = ['archive', $lastBackup && $lastBackup > time() - 3 * 86400 ? 'ok' : 'warn', 'Letztes Backup', $lastBackup ? pg_time_ago($lastBackup) : 'noch keins'];
} else {
  $sys[] = ['shield', $me && pg_user_has_2fa($me) ? 'ok' : 'warn', 'Zwei-Faktor-Anmeldung', $me && pg_user_has_2fa($me) ? 'aktiv' : 'aus'];
}
if ($canMailMain) {
  $ms = pg_mail_configured_send(); $mr = pg_mail_configured_recv();
  $sys[] = ['server', $ms && $mr ? 'ok' : 'warn', 'Mail (Senden / Empfangen)', ($ms ? 'Senden ✓' : 'Senden fehlt') . ' · ' . ($mr ? 'Empfang ✓' : 'Empfang fehlt')];
}
$big = pg_media_large();
$sys[] = ['image', $big ? 'warn' : 'ok', 'Bildgrößen auf der Website', $big ? count($big) . ' Bild' . (count($big) === 1 ? '' : 'er') . ' über 3 MB' : 'alles im grünen Bereich'];
$allOk = !array_filter($sys, fn($r) => in_array($r[1], ['warn', 'danger'], true));
echo '<section class="ck-card"><div class="ck-card-h"><span class="ck-card-t">' . pg_icon('shield') . 'System &amp; Sicherheit</span>'
   . '<span class="chip ' . ($allOk ? 'st-rel' : 'st-dev') . '" style="margin-left:auto"><i></i>' . ($allOk ? 'Alles im grünen Bereich' : 'Bitte prüfen') . '</span></div><ul class="ck-health">';
$tc = ['ok' => 'var(--ok)', 'warn' => 'var(--warn)', 'danger' => 'var(--danger)', 'muted' => 'var(--muted)'];
foreach ($sys as [$ic, $tone, $label, $val]) {
  $link = $label === 'Bildgrößen auf der Website' && $big ? 'index.php?view=media' : ($label === 'Letztes Backup' ? 'index.php?view=backup' : ($label === 'Zwei-Faktor-Anmeldung' && !$isOwner ? 'index.php?view=account' : ''));
  echo '<li><span style="color:' . $tc[$tone] . '">' . pg_icon($ic) . '</span>' . pg_h($label)
     . ($link !== '' ? '<a class="ck-hv" href="' . pg_h($link) . '">' . pg_h($val) . '</a>' : '<span class="ck-hv">' . pg_h($val) . '</span>') . '</li>';
}
echo '</ul></section>';
// Übersetzungen
if ($i18n) {
  uasort($i18n, fn($a, $b) => ($b['open'] <=> $a['open']) ?: strcmp($a['label'], $b['label']));
  echo '<section class="ck-card"><div class="ck-card-h"><span class="ck-card-t">' . pg_icon('globe') . 'Englisch (passt zum Deutschen)</span></div><div class="ck-i18n">';
  foreach ($i18n as $k => $r) {
    $pct = $r['pct'];
    echo '<a class="ck-i18n-row" href="index.php?collection=' . pg_h($k) . '&amp;lang=en"><span>' . pg_h($r['label']) . '</span>'
       . '<span class="ck-bar' . ($pct === 100 ? ' full' : '') . '"><i style="width:' . $pct . '%"></i></span>'
       . '<span class="ck-pct' . ($pct === 100 ? ' full' : '') . '">' . $pct . '%</span></a>';
  }
  echo '</div></section>';
}
echo '</div></div>';   // .ck-col, .ck-two
echo '</div>';          // .ck
pg_view_foot();


/* VIEW-HELFER liegen jetzt in lib.php (von index.php & mail.php gemeinsam genutzt). */
