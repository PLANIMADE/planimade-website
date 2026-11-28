<?php
if (!function_exists('pg_h')) { http_response_code(404); exit; }   // nur über index.php nutzbar
/**
 * FRONTLINERS – Spielbetrieb: Posteingang (Nachrichten mit Geschenken) und Challenges (täglich, wöchentlich, Season).
 *
 * Das Spiel holt beim Start und danach alle 10 Minuten (HTTPS GET, ohne Anmeldung):
 *   https://planigames.com/frontliners/news.json         Posteingang
 *   https://planigames.com/frontliners/challenges.json   Challenges
 * frontliners/feed.php liefert beide aus data/ aus. Geschrieben werden sie nur hier – immer als Ganzes und atomar.
 *
 * In data/ (nie öffentlich, im Backup enthalten, beim Hochladen der Website unangetastet):
 *   frontliners.json             Admin-Speicher: je Eintrag Arbeitsstand („data“) und veröffentlichter Stand („live“)
 *   frontliners-catalog.json     hochgeladener Katalog (sonst der mitgelieferte: fl-catalog-default.php)
 *   frontliners-news.json        genau das, was das Spiel als news.json bekommt
 *   frontliners-challenges.json  genau das, was das Spiel als challenges.json bekommt
 *
 * Zugriff: nur Inhaber – wer hier schreiben darf, kann allen Spielern Geschenke machen.
 * Regeln (Längen, Grenzen, Ids) wie im Übergabeprotokoll „Website-Handoff“ des Spiels.
 */
const PG_FL_STORE     = PG_DATA_DIR . '/frontliners.json';
const PG_FL_CATALOG   = PG_DATA_DIR . '/frontliners-catalog.json';
const PG_FL_NEWS      = PG_DATA_DIR . '/frontliners-news.json';
const PG_FL_CHAL      = PG_DATA_DIR . '/frontliners-challenges.json';
const PG_FL_LOCK      = PG_DATA_DIR . '/.frontliners.lock';
const PG_FL_MAX_BYTES = 262144;          // 256 KB je Datei – Grenze des Spiels
const PG_FL_MAX_MSG   = 50;              // Nachrichten in news.json
const PG_FL_MAX_CHAL  = 60;              // Einträge in challenges.json (mehr ignoriert das Spiel)
const PG_FL_GRACE     = 93600;           // 26 Std.: Zeiten gelten in der Ortszeit jedes Spielers – erst danach ist ein Ende überall vorbei

/* =====================================================================
   Grundwerte
   ===================================================================== */
function pg_fl_periods(){ return ['daily' => 'Täglich', 'weekly' => 'Wöchentlich', 'season' => 'Season']; }
function pg_fl_bonus(){ return ['daily' => 500, 'weekly' => 2500, 'season' => 10000]; }
function pg_fl_reset_txt(){ return ['daily' => 'ab Mitternacht (Ortszeit)', 'weekly' => 'ab Montag 00:00 (Ortszeit)', 'season' => 'ab Season-Beginn']; }
// Geschenke im Posteingang: Feld → [Katalog-Liste, Bezeichnung, Wort im Belohnungstext]
function pg_fl_gift_fields(){
  return [
    'giftCamo'        => ['camos', 'Tarnmuster (Waffe)', 'CAMO'],
    'giftTitle'       => ['titles', 'Titel', 'TITLE'],
    'giftCard'        => ['cards', 'Visitenkarte', 'CARD'],
    'giftUniform'     => ['uniforms', 'Uniform', 'UNIFORM'],
    'giftVehicleCamo' => ['vehicleCamos', 'Fahrzeug-Tarnung', 'VEHICLE CAMO'],
    'giftWeapon'      => ['weapons', 'Waffe', ''],
  ];
}
// Belohnungen einer Challenge
function pg_fl_reward_fields(){
  return [
    'camo'        => ['camos', 'Tarnmuster (Waffe)', 'CAMO'],
    'title'       => ['titles', 'Titel', 'TITLE'],
    'card'        => ['cards', 'Visitenkarte', 'CARD'],
    'vehicleCamo' => ['vehicleCamos', 'Fahrzeug-Tarnung', 'VEHICLE CAMO'],
  ];
}
function pg_fl_audiences(){
  return [
    'everyone' => ['Alle Spieler', 'Jeder bekommt die Nachricht.'],
    'new'      => ['Neue Spieler', 'Nur wer weniger Spielstunden hat als angegeben.'],
    'veterans' => ['Erfahrene Spieler', 'Nur wer mindestens so viele Spielstunden hat.'],
    'back'     => ['Rückkehrer', 'Wer so viele Tage nicht gespielt hat. Die Nachricht bleibt, bis er sie abholt.'],
    'players'  => ['Bestimmte Spieler', 'Nur die eingetragenen Steam-IDs.'],
  ];
}
// Was gezählt wird – deutsche Beschreibung (wie im Übergabeprotokoll), falls der Katalog keine liefert
function pg_fl_known_stats(){
  return [
    'Kills'          => ['Eliminations', 'Gegner ausschalten'],
    'PrimaryKills'   => ['Eliminations with primary weapons', 'Gegner mit der Hauptwaffe ausschalten'],
    'Headshots'      => ['Headshot eliminations', 'Gegner per Kopfschuss ausschalten'],
    'Damage'         => ['Damage dealt', 'Schaden austeilen (Punkte)'],
    'Revives'        => ['Teammates revived', 'Mitspieler wiederbeleben'],
    'HotZoneMinutes' => ['Minutes fought in the Hot Zone', 'Minuten in der Hot Zone kämpfen'],
    'Deploys'        => ['Deploys', 'Einsätze (Spawns)'],
    'Matches'        => ['Matches played', 'Matches zu Ende spielen'],
    'Wins'           => ['Matches won', 'Matches gewinnen'],
    'PartyMatches'   => ['Matches played in a party', 'Matches in einer Party spielen'],
    'Earned'         => ['Money earned in matches ($)', 'Geld in Matches verdienen ($)'],
    'VehicleKills'   => ['Vehicles destroyed', 'Fahrzeuge zerstören'],
    'Level'          => ['Player level reached', 'Spieler-Level erreichen (zählt das Level selbst)'],
  ];
}
// Bekannte Icon-Namen mit deutscher Erklärung (der Rest erscheint mit seinem Namen)
function pg_fl_icon_hints(){
  return [
    'Skull' => 'Totenkopf', 'Target' => 'Zielscheibe', 'Medical' => 'Sanitäter-Kreuz', 'Medkit' => 'Verbandskasten', 'MedCrate' => 'Sanitätskiste',
    'Helmet' => 'Helm', 'Rank' => 'Rang', 'Crown' => 'Krone', 'Shield' => 'Schild', 'Burst' => 'Explosion', 'Cash' => 'Geld', 'Coin' => 'Münze',
    'Friends' => 'Freunde', 'Ammo' => 'Munition', 'AmmoCrate' => 'Munitionskiste', 'Backpack' => 'Rucksack', 'Bandage' => 'Verband',
    'Barrier' => 'Barriere', 'Bell' => 'Glocke', 'Bomb' => 'Bombe', 'Chat' => 'Sprechblase', 'Check' => 'Haken', 'Chevron' => 'Winkel',
    'Clock' => 'Uhr', 'DamageArc' => 'Treffer-Bogen', 'Diamond' => 'Diamant', 'Dot' => 'Punkt', 'Edit' => 'Stift', 'FreeKit' => 'Gratis-Ausrüstung',
    'Gear' => 'Zahnrad', 'Gem' => 'Edelstein', 'Hex' => 'Sechseck', 'HitMarker' => 'Trefferanzeige', 'LevelChevron' => 'Level-Abzeichen',
    'Lock' => 'Schloss', 'Mic' => 'Mikrofon', 'Monitor' => 'Bildschirm', 'Pin' => 'Stecknadel', 'Repair' => 'Reparatur', 'Sandbags' => 'Sandsäcke',
    'Sliders' => 'Regler', 'Speaker' => 'Lautsprecher', 'Tag' => 'Etikett', 'ThumbUp' => 'Daumen hoch', 'TraumaBag' => 'Notfalltasche',
    'Vest' => 'Schutzweste', 'Weather' => 'Wetter', 'Weight' => 'Gewicht', 'Power' => 'Ein/Aus', 'Play' => 'Abspielen', 'Plus' => 'Plus',
    'Veh_apc' => 'Schützenpanzer', 'Veh_attackheli' => 'Kampfhubschrauber', 'Veh_buggy' => 'Buggy', 'Veh_heli' => 'Hubschrauber',
    'Veh_lighttank' => 'Leichter Panzer', 'Veh_littlebird' => 'Kleiner Hubschrauber', 'Veh_spawntruck' => 'Spawn-Lkw', 'Veh_tank' => 'Panzer',
    'Veh_technical' => 'Pick-up mit MG', 'Veh_transport' => 'Transporter',
    'Cmd_Artillery' => 'Artillerie', 'Cmd_Drone' => 'Drohne', 'Cmd_Evacuate' => 'Evakuierung', 'Cmd_Gunship' => 'Gunship', 'Cmd_Missile' => 'Rakete',
    'Cmd_Smoke' => 'Rauch', 'Cmd_Strafe' => 'Tiefflug-Angriff', 'Cmd_Supply' => 'Nachschub',
    'ModeTDM' => 'Team Deathmatch', 'ModeCTF' => 'Capture the Flag', 'ModeFFA' => 'Jeder gegen jeden', 'ModeKC' => 'Kill Confirmed',
    'ModeSnD' => 'Suchen & Zerstören', 'ModeOITC' => 'One in the Chamber', 'ModeHotZone' => 'Hot Zone',
  ];
}

/* =====================================================================
   Speicher, Sperre, Katalog
   ===================================================================== */
function pg_fl_store_load(){
  $s = pg_load_json(PG_FL_STORE);
  $s = is_array($s) ? $s : [];
  $s += ['v' => 1, 'messages' => [], 'challenges' => [], 'season' => [], 'used' => [], 'pub' => []];
  foreach (['messages', 'challenges', 'used', 'pub'] as $k) if (!is_array($s[$k])) $s[$k] = [];
  $s['season'] = (is_array($s['season']) ? $s['season'] : []) + ['id' => '', 'name' => '', 'nameDe' => '', 'since' => 0, 'history' => []];
  if (!is_array($s['season']['history'])) $s['season']['history'] = [];
  return $s;
}
function pg_fl_store_save($s){
  foreach (['messages', 'challenges', 'used', 'pub'] as $k) if (!$s[$k]) $s[$k] = new stdClass();   // leere Objekte bleiben Objekte
  return pg_save_json(PG_FL_STORE, $s);
}
function pg_fl_lock(){ $h = @fopen(PG_FL_LOCK, 'c'); if ($h) flock($h, LOCK_EX); return $h; }
function pg_fl_unlock($h){ if ($h) { flock($h, LOCK_UN); fclose($h); } }

function pg_fl_catalog(){
  static $c = null;
  if ($c !== null) return $c;
  $src = 'upload';
  $raw = is_file(PG_FL_CATALOG) ? pg_load_json(PG_FL_CATALOG) : null;
  if (!is_array($raw) || !$raw) { $src = 'default'; $raw = @include __DIR__ . '/fl-catalog-default.php'; }
  if (!is_array($raw) || !$raw) { $src = 'none'; $raw = []; }
  return $c = pg_fl_catalog_norm($raw) + ['_src' => $src];
}
// Katalog in eine feste Form bringen: Listen als [id => Name]
function pg_fl_catalog_norm($raw){
  $out = ['game' => (string) ($raw['game'] ?? ''), 'version' => (string) ($raw['version'] ?? ''), 'made' => (string) ($raw['made'] ?? '')];
  foreach (['titles', 'cards', 'camos', 'uniforms', 'vehicleCamos', 'weapons', 'attachments'] as $k) {
    $out[$k] = [];
    foreach (is_array($raw[$k] ?? null) ? $raw[$k] : [] as $e) {
      $id = is_array($e) ? (string) ($e['id'] ?? '') : (is_string($e) ? $e : '');
      if (trim($id) === '' || !pg_fl_id_ok($id)) continue;
      $nm = is_array($e) ? trim((string) ($e['name'] ?? '')) : '';
      $out[$k][$id] = $nm !== '' ? mb_substr($nm, 0, 60) : $id;
    }
  }
  $out['challengeStats'] = [];
  foreach (is_array($raw['challengeStats'] ?? null) ? $raw['challengeStats'] : [] as $e) {
    if (!is_array($e) || !pg_fl_id_ok((string) ($e['id'] ?? ''))) continue;
    $out['challengeStats'][(string) $e['id']] = ['name' => mb_substr((string) ($e['name'] ?? $e['id']), 0, 80), 'de' => mb_substr((string) ($e['de'] ?? ''), 0, 80)];
  }
  $out['challengeIcons'] = [];
  foreach (is_array($raw['challengeIcons'] ?? null) ? $raw['challengeIcons'] : [] as $e) if (is_string($e) && pg_fl_id_ok($e)) $out['challengeIcons'][$e] = $e;
  $out['challengeIcons'] = array_values($out['challengeIcons']);
  $out['challenges'] = [];
  foreach (is_array($raw['challenges'] ?? null) ? $raw['challenges'] : [] as $e) {
    if (!is_array($e) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string) ($e['id'] ?? '')) || !isset(pg_fl_periods()[$e['period'] ?? ''])) continue;
    $out['challenges'][(string) $e['id']] = pg_fl_chal_from_array($e);
  }
  return $out;
}
// Auswahl „Was zählt?“: Id → deutsche Beschreibung
function pg_fl_stats($cat){
  $known = pg_fl_known_stats(); $out = [];
  foreach ($cat['challengeStats'] ?: array_map(fn($x) => ['name' => $x[0], 'de' => $x[1]], $known) as $id => $s)
    $out[$id] = $known[$id][1] ?? ($s['de'] !== '' ? $s['de'] : $s['name']);
  return $out;
}
function pg_fl_id_ok($v){ return (bool) preg_match('/^[\p{L}\p{N} _.\-]{1,64}$/u', (string) $v); }
function pg_fl_game(){
  foreach ((array) (pg_load_json(PG_DATA_DIR . '/games.json')['games'] ?? []) as $g)
    if (is_array($g) && (strtolower((string) ($g['slug'] ?? '')) === 'frontliners' || stripos((string) ($g['title'] ?? ''), 'frontliners') !== false)) return $g;
  return [];
}

/* =====================================================================
   Eingaben säubern
   ===================================================================== */
function pg_fl_clean($v, $cap){
  $s = str_replace(["\r\n", "\r"], "\n", (string) $v);
  if (!mb_check_encoding($s, 'UTF-8')) $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
  $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
  return mb_substr(trim($s), 0, $cap);
}
function pg_fl_line($v, $cap = 300){ return trim(preg_replace('/\s*\n\s*/u', ' ', pg_fl_clean($v, $cap))); }
function pg_fl_text($v, $cap = 6000){ return pg_fl_clean($v, $cap); }
function pg_fl_num($v){
  if (is_int($v)) return $v;
  $s = preg_replace('/[\s.,\']/u', '', (string) $v);                    // „5.000“ / „5,000“ / „5 000“
  if ($s === '' || !preg_match('/^-?\d{1,12}$/', $s)) return $s === '' ? 0 : -1;
  return (int) $s;
}
// „2026-12-24T18:00“ → „2026-12-24T18:00:00“; leer bleibt leer; Ungültiges bleibt stehen (die Prüfung meldet es)
function pg_fl_date($v){
  $v = trim((string) $v);
  if ($v === '') return '';
  if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/', $v, $m)
      && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[4] < 24 && (int) $m[5] < 60 && (int) ($m[6] ?? 0) < 60)
    return sprintf('%s-%s-%sT%s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], ($m[6] ?? '') !== '' ? $m[6] : '00');
  return mb_substr($v, 0, 40);
}
function pg_fl_date_ok($v){ return $v === '' || (bool) preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/', $v); }
function pg_fl_ts($v){ return pg_fl_date_ok($v) && $v !== '' ? (int) strtotime($v) : 0; }
// Auswahlfeld mit „Andere Id eintippen …“ lesen
function pg_fl_pick($p, $k){
  $v = (string) ($p[$k] ?? '');
  if ($v === '__other') $v = (string) ($p[$k . '__id'] ?? '');
  return pg_fl_line($v, 64);
}

/* =====================================================================
   Nachrichten (Posteingang)
   ===================================================================== */
function pg_fl_msg_blank(){
  return ['title' => '', 'body' => '', 'reward' => '', 'de_title' => '', 'de_body' => '', 'de_reward' => '',
          'cash' => 0, 'xp' => 0, 'audience' => 'everyone', 'hours' => 10, 'days' => 14, 'steamIds' => [], 'start' => '', 'end' => '',
          'giftTitle' => '', 'giftCard' => '', 'giftCamo' => '', 'giftUniform' => '', 'giftVehicleCamo' => '', 'giftWeapon' => '', 'giftAttachment' => ''];
}
function pg_fl_msg_from_post($p){
  $d = pg_fl_msg_blank();
  foreach (['title', 'reward', 'de_title', 'de_reward'] as $k) $d[$k] = pg_fl_line($p[$k] ?? '', 300);
  foreach (['body', 'de_body'] as $k) $d[$k] = pg_fl_text($p[$k] ?? '', 6000);
  foreach (['cash', 'xp', 'hours', 'days'] as $k) $d[$k] = pg_fl_num($p[$k] ?? 0);
  $d['audience'] = isset(pg_fl_audiences()[$p['audience'] ?? '']) ? (string) $p['audience'] : 'everyone';
  $ids = preg_split('/[\s,;]+/u', pg_fl_clean($p['steamIds'] ?? '', 40000), -1, PREG_SPLIT_NO_EMPTY);
  $d['steamIds'] = array_values(array_unique(array_map(fn($x) => mb_substr($x, 0, 40), array_slice($ids, 0, 2000))));
  $d['start'] = pg_fl_date($p['start'] ?? ''); $d['end'] = pg_fl_date($p['end'] ?? '');
  foreach (array_keys(pg_fl_gift_fields()) as $k) $d[$k] = pg_fl_pick($p, $k);
  $att = pg_fl_pick($p, 'att'); $attW = pg_fl_pick($p, 'attWeapon');
  $d['giftAttachment'] = $att === '' ? '' : ($attW !== '' ? $attW . '.' . $att : $att);
  return $d;
}
// Prüfung wie im Spiel → [Fehler je Feld, Warnungen]
function pg_fl_msg_check($d, $cat, $now = null){
  $now = $now ?? time(); $e = []; $w = [];
  $len = fn($s) => mb_strlen((string) $s);
  $n = fn($x) => number_format((int) $x, 0, ',', '.');
  if (trim($d['title']) === '') $e['title'] = 'Titel (Englisch) fehlt.';
  foreach (['title' => [80, 'Titel'], 'body' => [2000, 'Text'], 'reward' => [80, 'Belohnungstext'],
            'de_title' => [80, 'Titel (Deutsch)'], 'de_body' => [2000, 'Text (Deutsch)'], 'de_reward' => [80, 'Belohnungstext (Deutsch)']] as $k => [$max, $l])
    if ($len($d[$k]) > $max) $e[$k] = $l . ': höchstens ' . $n($max) . ' Zeichen (jetzt ' . $n($len($d[$k])) . ').';
  foreach (['cash' => 'Geld', 'xp' => 'XP'] as $k => $l) if ($d[$k] < 0 || $d[$k] > 1000000) $e[$k] = $l . ': eine Zahl von 0 bis 1.000.000.';
  foreach (pg_fl_gift_fields() as $k => [$list, $l]) {
    $v = $d[$k]; if ($v === '') continue;
    if (!pg_fl_id_ok($v)) $e[$k] = $l . ': ungültige Zeichen in der Id.';
    elseif ($cat[$list] && !isset($cat[$list][$v])) $w[] = $l . ' „' . $v . '“ steht nicht im Katalog – das Spiel ignoriert unbekannte Ids.';
  }
  if ($d['giftAttachment'] !== '') {
    $parts = explode('.', $d['giftAttachment'], 2);
    [$wp, $at] = count($parts) === 2 ? $parts : ['', $parts[0]];
    if (!pg_fl_id_ok($at) || ($wp !== '' && !pg_fl_id_ok($wp))) $e['giftAttachment'] = 'Aufsatz: ungültige Zeichen in der Id.';
    else {
      if ($cat['attachments'] && !isset($cat['attachments'][$at])) $w[] = 'Aufsatz „' . $at . '“ steht nicht im Katalog – das Spiel ignoriert unbekannte Ids.';
      if ($wp !== '' && $cat['weapons'] && !isset($cat['weapons'][$wp])) $w[] = 'Waffe „' . $wp . '“ (für den Aufsatz) steht nicht im Katalog.';
    }
  }
  $a = $d['audience'];
  if (($a === 'new' || $a === 'veterans') && ($d['hours'] < 1 || $d['hours'] > 100000)) $e['hours'] = 'Spielstunden: eine Zahl ab 1.';
  if ($a === 'back' && ($d['days'] < 1 || $d['days'] > 3650)) $e['days'] = 'Tage ohne Spielen: eine Zahl von 1 bis 3.650.';
  if ($a === 'players') {
    $bad = array_values(array_filter($d['steamIds'], fn($x) => !preg_match('/^\d{17}$/', $x)));
    if (!$d['steamIds']) $e['steamIds'] = 'Mindestens eine Steam-ID eintragen (SteamID64, 17 Ziffern).';
    elseif ($bad) $e['steamIds'] = 'Keine gültige SteamID64 (17 Ziffern): ' . implode(', ', array_slice($bad, 0, 4)) . (count($bad) > 4 ? ' …' : '');
    elseif (count($d['steamIds']) > 500) $e['steamIds'] = 'Höchstens 500 Steam-IDs je Nachricht (jetzt ' . count($d['steamIds']) . ').';
  }
  foreach (['start' => 'Start', 'end' => 'Ende'] as $k => $l) if (!pg_fl_date_ok($d[$k])) $e[$k] = $l . ': bitte ein gültiges Datum mit Uhrzeit wählen.';
  if (!isset($e['start']) && !isset($e['end']) && $d['start'] !== '' && $d['end'] !== '' && pg_fl_ts($d['end']) <= pg_fl_ts($d['start'])) $e['end'] = 'Das Ende muss nach dem Start liegen.';
  if (!isset($e['end']) && $d['end'] !== '' && pg_fl_ts($d['end']) < $now) $w[] = 'Das Ende liegt in der Vergangenheit – im Spiel wäre die Nachricht schon abgelaufen.';
  if ((trim($d['title']) !== '' && trim($d['de_title']) === '') || (trim($d['body']) !== '' && trim($d['de_body']) === ''))
    $w[] = 'Ohne deutschen Text sehen Spieler mit deutscher Spielsprache die englische Fassung.';
  return [$e, $w];
}
function pg_fl_msg_out($id, $d){
  $a = $d['audience'];
  $o = ['id' => $id, 'title' => $d['title'], 'body' => $d['body'], 'reward' => $d['reward'], 'cash' => (int) $d['cash'], 'xp' => (int) $d['xp'],
        'audience' => $a, 'hours' => ($a === 'new' || $a === 'veterans') ? (int) $d['hours'] : 0, 'days' => $a === 'back' ? (int) $d['days'] : 14,
        'steamIds' => $a === 'players' ? array_values(array_map('strval', $d['steamIds'])) : [], 'start' => $d['start'], 'end' => $d['end']];
  foreach (['giftTitle', 'giftCard', 'giftCamo', 'giftUniform', 'giftVehicleCamo', 'giftWeapon', 'giftAttachment'] as $k) $o[$k] = (string) $d[$k];
  $tr = [];
  foreach (['title', 'body', 'reward'] as $k) if (trim((string) $d['de_' . $k]) !== '') $tr[$k] = $d['de_' . $k];
  if ($tr) $o['translations'] = ['de' => $tr];
  return $o;
}
function pg_fl_msg_state($it, $now){
  $d = $it['live'] ?? null;
  if (!is_array($d)) return !empty($it['withdrawn']) ? 'withdrawn' : 'draft';
  if ($d['start'] !== '' && pg_fl_ts($d['start']) > $now) return 'planned';
  if ($d['end'] !== '' && pg_fl_ts($d['end']) <= $now) return 'expired';
  return 'live';
}

/* =====================================================================
   Challenges
   ===================================================================== */
function pg_fl_chal_blank($period = 'daily'){
  return ['period' => $period, 'text' => '', 'de_text' => '', 'icon' => 'Skull', 'stat' => 'Kills', 'goal' => 10, 'xp' => 250, 'cash' => 0,
          'camo' => '', 'title' => '', 'card' => '', 'vehicleCamo' => '', 'start' => '', 'end' => '', 'disabled' => false];
}
function pg_fl_chal_from_array($c){
  $d = pg_fl_chal_blank((string) ($c['period'] ?? 'daily'));
  foreach (['text', 'icon', 'stat', 'camo', 'title', 'card', 'vehicleCamo'] as $k) $d[$k] = pg_fl_line($c[$k] ?? $d[$k], 300);
  $d['de_text'] = pg_fl_line($c['translations']['de']['text'] ?? ($c['de_text'] ?? ''), 300);
  foreach (['goal', 'xp', 'cash'] as $k) $d[$k] = pg_fl_num($c[$k] ?? $d[$k]);
  $d['start'] = pg_fl_date($c['start'] ?? ''); $d['end'] = pg_fl_date($c['end'] ?? '');
  $d['disabled'] = !empty($c['disabled']);
  return $d;
}
function pg_fl_chal_from_post($p, $period){
  $d = pg_fl_chal_blank($period);
  $d['text'] = pg_fl_line($p['text'] ?? '', 300); $d['de_text'] = pg_fl_line($p['de_text'] ?? '', 300);
  $d['icon'] = pg_fl_pick($p, 'icon'); $d['stat'] = pg_fl_line($p['stat'] ?? '', 64);
  foreach (['goal', 'xp', 'cash'] as $k) $d[$k] = pg_fl_num($p[$k] ?? 0);
  foreach (array_keys(pg_fl_reward_fields()) as $k) $d[$k] = pg_fl_pick($p, $k);
  $d['start'] = pg_fl_date($p['start'] ?? ''); $d['end'] = pg_fl_date($p['end'] ?? '');
  return $d;
}
// Prüfung wie im Spiel → [Fehler je Feld, Warnungen]
function pg_fl_chal_check($id, $d, $cat, $builtin = null){
  $e = []; $w = [];
  $len = fn($s) => mb_strlen((string) $s);
  if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) $e['id'] = 'Id: nur A–Z, a–z, 0–9, _ und -, höchstens 64 Zeichen.';
  if (!isset(pg_fl_periods()[$d['period']])) $e['period'] = 'Bitte eine Periode wählen (täglich, wöchentlich oder Season).';
  if ($builtin && $d['period'] !== $builtin['period']) $e['period'] = 'Eine eingebaute Challenge bleibt in ihrer Periode – für eine andere: abschalten und eine eigene anlegen.';
  if (!empty($d['disabled'])) return [$e, $w];
  $stats = pg_fl_stats($cat);
  if (!isset($stats[$d['stat']])) $e['stat'] = 'Bitte bei „Was zählt?“ einen Eintrag aus der Liste wählen.';
  if ($d['goal'] < 1 || $d['goal'] > 1000000000) $e['goal'] = 'Ziel: eine Zahl von 1 bis 1.000.000.000.';
  if (trim($d['text']) === '') $e['text'] = 'Text (Englisch) fehlt – sonst zeigt das Spiel nur die Id.';
  elseif ($len($d['text']) > 120) $e['text'] = 'Text: höchstens 120 Zeichen (jetzt ' . $len($d['text']) . ').';
  if ($len($d['de_text']) > 120) $e['de_text'] = 'Text (Deutsch): höchstens 120 Zeichen (jetzt ' . $len($d['de_text']) . ').';
  if ($d['icon'] === '' || !pg_fl_id_ok($d['icon'])) $e['icon'] = 'Bitte ein Icon wählen.';
  elseif ($cat['challengeIcons'] && !in_array($d['icon'], $cat['challengeIcons'], true)) $w[] = 'Icon „' . $d['icon'] . '“ steht nicht im Katalog – das Spiel zeigt dann den Totenkopf.';
  if ($d['xp'] < 0 || $d['xp'] > 1000000) $e['xp'] = 'XP: eine Zahl von 0 bis 1.000.000.';
  if ($d['cash'] < 0 || $d['cash'] > 10000000) $e['cash'] = 'Geld: eine Zahl von 0 bis 10.000.000.';
  foreach (pg_fl_reward_fields() as $k => [$list, $l]) {
    $v = $d[$k]; if ($v === '') continue;
    if (!pg_fl_id_ok($v)) $e[$k] = $l . ': ungültige Zeichen in der Id.';
    elseif ($cat[$list] && !isset($cat[$list][$v])) $w[] = $l . ' „' . $v . '“ steht nicht im Katalog – das Spiel lässt die Belohnung weg (die Challenge bleibt).';
  }
  foreach (['start' => 'Start', 'end' => 'Ende'] as $k => $l) if (!pg_fl_date_ok($d[$k])) $e[$k] = $l . ': bitte ein gültiges Datum mit Uhrzeit wählen.';
  if (!isset($e['start']) && !isset($e['end']) && $d['start'] !== '' && $d['end'] !== '' && pg_fl_ts($d['end']) <= pg_fl_ts($d['start'])) $e['end'] = 'Das Ende muss nach dem Start liegen.';
  if (trim($d['text']) !== '' && trim($d['de_text']) === '') $w[] = 'Ohne deutschen Text sehen Spieler mit deutscher Spielsprache den englischen.';
  if ($d['period'] === 'season' && !isset($e['goal']) && !isset($e['stat'])) {
    if ($d['stat'] === 'Level') $w[] = '„Level“ zählt das Spieler-Level selbst: Wer das Level schon hat, ist sofort fertig.';
    elseif (($ref = pg_fl_low_goal_ref($cat, $d['stat'])) && $d['goal'] <= $ref)
      $w[] = 'Niedriges Ziel für eine Season-Challenge: Season-Zähler laufen ab Season-Beginn – viele Spieler dürften sie sofort erledigt haben (zum Vergleich: eine Wochen-Challenge verlangt ' . number_format($ref, 0, ',', '.') . ').';
  }
  return [$e, $w];
}
// Vergleichswert „niedrig“ für Season-Ziele: das Ziel der eingebauten Wochen-Challenge mit derselben Zählung (sonst 10)
function pg_fl_low_goal_ref($cat, $stat){
  $ref = 0;
  foreach ($cat['challenges'] as $c) if ($c['period'] === 'weekly' && $c['stat'] === $stat) $ref = max($ref, (int) $c['goal']);
  return $ref ?: 10;
}
function pg_fl_chal_out($id, $d){
  $o = ['id' => $id, 'period' => $d['period'], 'text' => $d['text'], 'icon' => $d['icon'], 'stat' => $d['stat'], 'goal' => (int) $d['goal'],
        'xp' => (int) $d['xp'], 'cash' => (int) $d['cash']];
  foreach (array_keys(pg_fl_reward_fields()) as $k) $o[$k] = (string) $d[$k];
  $o['start'] = $d['start']; $o['end'] = $d['end'];
  if (trim($d['de_text']) !== '') $o['translations'] = ['de' => ['text' => $d['de_text']]];
  return $o;
}
// Eingebaute Challenge: Zustand · eigene Challenge: wie Nachrichten
function pg_fl_chal_state($it, $now){
  if (($it['kind'] ?? '') === 'builtin') {
    $l = $it['live'] ?? null;
    if (!is_array($l)) return 'b-draft';
    return !empty($l['disabled']) ? 'b-off' : 'b-changed';
  }
  return pg_fl_msg_state($it, $now);
}
function pg_fl_state_chip($st){
  return [
    'live' => ['Live', 'st-rel'], 'planned' => ['Geplant', 'st-demo'], 'expired' => ['Abgelaufen', 'st-paused'],
    'draft' => ['Entwurf', 'st-dev'], 'withdrawn' => ['Zurückgezogen', 'st-paused'],
    'b-orig' => ['Original', 'st-ann'], 'b-changed' => ['Geändert', 'st-early'], 'b-off' => ['Abgeschaltet', 'fl-st-off'], 'b-draft' => ['Entwurf', 'st-dev'],
  ][$st] ?? [$st, 'st-ann'];
}
// Arbeitsstand ≠ veröffentlichter Stand?
function pg_fl_dirty($it){ return is_array($it['live'] ?? null) && json_encode($it['data'] ?? null) !== json_encode($it['live']); }

/* =====================================================================
   Öffentliche Dateien bauen & schreiben
   ===================================================================== */
function pg_fl_news_doc($store, $now, &$info = null){
  $info = ['expired' => [], 'dropped' => []];
  $rows = [];
  foreach ($store['messages'] as $id => $it) {
    $d = $it['live'] ?? null;
    if (!is_array($d)) continue;
    if ($d['end'] !== '' && pg_fl_ts($d['end']) < $now - PG_FL_GRACE) { $info['expired'][] = (string) $id; continue; }
    $rows[] = [(string) $id, $d, $d['start'] !== '' ? pg_fl_ts($d['start']) : (int) ($it['published'] ?? 0)];
  }
  usort($rows, fn($a, $b) => $b[2] <=> $a[2]);                            // die neuesten zuerst (Start, sonst Veröffentlichung)
  $info['dropped'] = array_column(array_slice($rows, PG_FL_MAX_MSG), 0);
  $rows = array_slice($rows, 0, PG_FL_MAX_MSG);
  return ['game' => 'FRONTLINERS', 'updated' => date('Y-m-d\TH:i:s', $now), 'messages' => array_map(fn($r) => pg_fl_msg_out($r[0], $r[1]), $rows)];
}
function pg_fl_chal_doc($store, $cat, $now){
  $order = ['daily' => 0, 'weekly' => 1, 'season' => 2];
  $bOrder = array_flip(array_keys($cat['challenges']));
  $rows = [];
  foreach ($store['challenges'] as $id => $it) {
    $d = $it['live'] ?? null;
    if (!is_array($d)) continue;
    $isB = ($it['kind'] ?? '') === 'builtin';
    if (!$isB && $d['end'] !== '' && pg_fl_ts($d['end']) < $now - PG_FL_GRACE) continue;   // abgelaufen – darf fehlen
    $rows[] = [$order[$d['period']] ?? 3, $isB ? 0 : 1, $bOrder[$id] ?? 999, (int) ($it['created'] ?? 0), (string) $id, $d, $isB];
  }
  usort($rows, fn($a, $b) => [$a[0], $a[1], $a[2], $a[3], $a[4]] <=> [$b[0], $b[1], $b[2], $b[3], $b[4]]);
  $doc = ['game' => 'FRONTLINERS', 'updated' => date('Y-m-d\TH:i:s', $now)];
  $s = $store['season'];
  if ($s['id'] !== '') $doc['season'] = $s['id'];
  if (trim($s['name']) !== '') $doc['seasonName'] = $s['name'];
  if (trim($s['nameDe']) !== '') $doc['translations'] = ['de' => ['seasonName' => $s['nameDe']]];
  $doc['challenges'] = array_map(fn($r) => ($r[6] && !empty($r[5]['disabled'])) ? ['id' => $r[4], 'disabled' => true] : pg_fl_chal_out($r[4], $r[5]), $rows);
  return $doc;
}
// Ganze Datei atomar schreiben (erst temporär, dann umbenennen) → [ok, Bytes | Meldung]
function pg_fl_write($file, $doc){
  $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
  $json = json_encode($doc, $flags | JSON_PRETTY_PRINT);
  if ($json !== false && strlen($json) > PG_FL_MAX_BYTES) $json = json_encode($doc, $flags);   // ohne Einrückung kleiner
  if ($json === false) return [false, 'Die Datei konnte nicht erzeugt werden.'];
  if (strlen($json) > PG_FL_MAX_BYTES) return [false, 'Die Datei wäre ' . ceil(strlen($json) / 1024) . ' KB groß – das Spiel nimmt höchstens 256 KB. Bitte Texte kürzen oder Einträge zurückziehen.'];
  $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
  if (@file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $file)) {
    @unlink($tmp);
    return [false, 'Konnte nicht schreiben – bitte die Schreibrechte am Ordner data/ prüfen.'];
  }
  return [true, strlen($json)];
}
// news.json bzw. challenges.json aus dem Speicher neu schreiben → [ok, Meldung, Infos]
function pg_fl_publish(&$store, $what, $now = null){
  $now = $now ?? time();
  if ($what === 'news') {
    $doc = pg_fl_news_doc($store, $now, $info);
    [$ok, $r] = pg_fl_write(PG_FL_NEWS, $doc);
    if ($ok) $store['pub']['news'] = ['at' => $now, 'by' => pg_current_email(), 'n' => count($doc['messages']), 'bytes' => $r];
    return [$ok, $ok ? '' : $r, $info];
  }
  $doc = pg_fl_chal_doc($store, pg_fl_catalog(), $now);
  if (count($doc['challenges']) > PG_FL_MAX_CHAL)
    return [false, 'Es wären ' . count($doc['challenges']) . ' Einträge in challenges.json – das Spiel liest höchstens ' . PG_FL_MAX_CHAL . '. Bitte zuerst Challenges zurückziehen oder Änderungen zurücksetzen.', []];
  [$ok, $r] = pg_fl_write(PG_FL_CHAL, $doc);
  if ($ok) $store['pub']['challenges'] = ['at' => $now, 'by' => pg_current_email(), 'n' => count($doc['challenges']), 'bytes' => $r];
  return [$ok, $ok ? '' : $r, []];
}
// Fehlt eine schon einmal veröffentlichte Datei (z. B. gelöscht), wird sie aus dem Speicher wiederhergestellt
function pg_fl_heal(){
  $s = pg_fl_store_load();
  $need = [];
  if (!empty($s['pub']['news']) && !is_file(PG_FL_NEWS)) $need[] = 'news';
  if (!empty($s['pub']['challenges']) && !is_file(PG_FL_CHAL)) $need[] = 'challenges';
  if (!$need) return;
  $lock = pg_fl_lock();
  $s = pg_fl_store_load();
  foreach ($need as $w) pg_fl_publish($s, $w);
  pg_fl_store_save($s);
  pg_fl_unlock($lock);
}
// Neue, nie zuvor benutzte Id: web-JJJJMMTT-kurzname (Challenges: web-d-/web-w-/web-s-…)
function pg_fl_new_id($store, $prefix, $text){
  $slug = trim(substr(pg_slugify($text), 0, 32), '-');
  if ($slug === '') $slug = 'eintrag';
  $base = $prefix . date('Ymd') . '-' . $slug; $id = $base; $n = 2;
  $cat = pg_fl_catalog();
  while (isset($store['used'][$id]) || isset($store['messages'][$id]) || isset($store['challenges'][$id]) || isset($cat['challenges'][$id])) $id = $base . '-' . $n++;
  return substr($id, 0, 64);
}
function pg_fl_item_new($id, $data, $kind){
  return ['id' => $id, 'kind' => $kind, 'data' => $data, 'live' => null, 'withdrawn' => false,
          'created' => time(), 'updated' => time(), 'published' => 0, 'by' => pg_current_email()];
}
// Nächste Season-Kennung: s2, s3, … (nie eine frühere wiederverwenden)
function pg_fl_next_season($store){
  $max = 1;
  foreach (array_merge([$store['season']['id']], array_column($store['season']['history'], 'id')) as $sid)
    if (preg_match('/^s(\d+)$/i', (string) $sid, $m)) $max = max($max, (int) $m[1]);
  return 's' . ($max + 1);
}

/* =====================================================================
   Meldungen über die Weiterleitung hinweg
   ===================================================================== */
function pg_fl_flash($type, $msg, $issues = [], $warn = []){
  $_SESSION['fl_flash'] = ['type' => $type, 'msg' => $msg, 'issues' => (array) $issues, 'warn' => array_values((array) $warn)];   // Fehler je Feld (Schlüssel bleiben)
}
function pg_fl_flash_take(){ $f = $_SESSION['fl_flash'] ?? null; unset($_SESSION['fl_flash']); return is_array($f) ? $f : null; }

/* =====================================================================
   Aktionen (POST index.php?action=fl) – nur Inhaber, CSRF geprüft
   ===================================================================== */
function pg_fl_post(){
  $kind = (string) ($_POST['kind'] ?? ''); $do = (string) ($_POST['do'] ?? '');
  $lock = pg_fl_lock();
  $back = 'index.php?view=frontliners';
  try {
    $store = pg_fl_store_load(); $cat = pg_fl_catalog(); $now = time();
    if ($kind === 'msg') $back = pg_fl_post_msg($store, $cat, $now, $do);
    elseif ($kind === 'chal') $back = pg_fl_post_chal($store, $cat, $now, $do);
    elseif ($kind === 'season') $back = pg_fl_post_season($store, $now, $do);
    elseif ($kind === 'catalog') $back = pg_fl_post_catalog($store, $do);
  } finally { pg_fl_unlock($lock); }
  header('Location: ' . $back); exit;
}
function pg_fl_save_or_fail($store, $back){
  if (pg_fl_store_save($store)) return true;
  pg_fl_flash('err', 'Konnte nicht speichern – bitte die Schreibrechte am Ordner data/ prüfen.');
  return false;
}

function pg_fl_post_msg(&$store, $cat, $now, $do){
  $base = 'index.php?view=frontliners&tab=inbox';
  $id = (string) ($_POST['id'] ?? '');
  if ($id !== '' && !isset($store['messages'][$id])) { pg_fl_flash('err', 'Diese Nachricht gibt es nicht (mehr).'); return $base; }
  $it = $id !== '' ? $store['messages'][$id] : null;
  $title = fn($d) => trim($d['title']) !== '' ? '„' . mb_strimwidth($d['title'], 0, 50, '…') . '“' : 'Nachricht';

  if ($do === 'duplicate' && $it) {
    $src = $it['data']; $nid = pg_fl_new_id($store, 'web-', $src['title'] !== '' ? $src['title'] : 'nachricht');
    $store['messages'][$nid] = pg_fl_item_new($nid, $src, 'message'); $store['used'][$nid] = $now;
    if (!pg_fl_save_or_fail($store, $base)) return $base . '&msg=' . rawurlencode($id);
    pg_fl_flash('ok', 'Kopie angelegt (Entwurf) – neue Id: ' . $nid);
    return $base . '&msg=' . rawurlencode($nid);
  }
  if (($do === 'withdraw' || $do === 'delete') && $it) {
    $wasLive = is_array($it['live'] ?? null);
    $prev = $store;
    if ($do === 'delete') unset($store['messages'][$id]);              // die Id bleibt gesperrt („used“)
    else { $store['messages'][$id]['live'] = null; $store['messages'][$id]['withdrawn'] = true; $store['messages'][$id]['withdrawnAt'] = $now; }
    if ($wasLive) {
      [$ok, $msg] = pg_fl_publish($store, 'news', $now);
      if (!$ok) { $store = $prev; pg_fl_flash('err', 'Nicht geändert: ' . $msg); return $base . '&msg=' . rawurlencode($id); }
    }
    if (!pg_fl_save_or_fail($store, $base)) return $base;
    pg_log_activity($do === 'delete' ? 'FRONTLINERS: Nachricht gelöscht' : 'FRONTLINERS: Nachricht zurückgezogen', $title($it['data']) . ' (' . $id . ')');
    pg_fl_flash('ok', ($do === 'delete' ? 'Gelöscht.' : 'Zurückgezogen.') . ($wasLive ? ' Sie verschwindet beim nächsten Abruf (spätestens nach 10 Minuten) aus dem Spiel. Wer das Geschenk schon abgeholt hat, behält es.' : ''));
    return $do === 'delete' ? $base : $base . '&msg=' . rawurlencode($id);
  }
  if ($do !== 'draft' && $do !== 'publish') return $base;

  $d = pg_fl_msg_from_post($_POST);
  if ($id === '') {
    $id = pg_fl_new_id($store, 'web-', $d['title'] !== '' ? $d['title'] : 'nachricht');
    $store['messages'][$id] = pg_fl_item_new($id, $d, 'message'); $store['used'][$id] = $now;
  }
  $store['messages'][$id]['data'] = $d; $store['messages'][$id]['updated'] = $now;
  $here = $base . '&msg=' . rawurlencode($id);
  if ($do === 'draft') {
    if (!pg_fl_save_or_fail($store, $here)) return $here;
    $live = is_array($store['messages'][$id]['live'] ?? null);
    pg_fl_flash('ok', 'Entwurf gespeichert – im Spiel ändert sich nichts.' . ($live ? ' Dort gilt weiter der veröffentlichte Stand.' : ''));
    return $here;
  }
  [$err, $warn] = pg_fl_msg_check($d, $cat, $now);
  if ($err) {
    pg_fl_save_or_fail($store, $here);
    pg_fl_flash('err', 'Nicht veröffentlicht – bitte zuerst korrigieren (als Entwurf gespeichert):', $err, $warn);
    return $here;
  }
  $prev = $store;
  $store['messages'][$id]['live'] = $d; $store['messages'][$id]['withdrawn'] = false;
  $store['messages'][$id]['published'] = $now; $store['messages'][$id]['by'] = pg_current_email();
  [$ok, $msg, $info] = pg_fl_publish($store, 'news', $now);
  if (!$ok) { $prev['messages'][$id]['data'] = $d; pg_fl_store_save($prev); pg_fl_flash('err', 'Nicht veröffentlicht: ' . $msg . ' (als Entwurf gespeichert)'); return $here; }
  if (!pg_fl_save_or_fail($store, $here)) return $here;
  if (in_array($id, $info['dropped'] ?? [], true)) $warn[] = 'Achtung: Es sind mehr als ' . PG_FL_MAX_MSG . ' Nachrichten aktiv – diese ist zu alt und fehlt in news.json. Bitte ältere zurückziehen.';
  elseif (!empty($info['dropped'])) $warn[] = count($info['dropped']) . ' ältere Nachricht(en) passen nicht mehr in news.json (höchstens ' . PG_FL_MAX_MSG . ') – bitte zurückziehen.';
  pg_log_activity('FRONTLINERS: Nachricht veröffentlicht', $title($d) . ' (' . $id . ')');
  $st = pg_fl_msg_state($store['messages'][$id], $now);
  pg_fl_flash('ok', $st === 'planned' ? 'Veröffentlicht – erscheint im Spiel ab ' . pg_fl_when($d['start']) . '.'
                                      : 'Veröffentlicht – im Spiel beim nächsten Start oder spätestens nach 10 Minuten.', [], $warn);
  return $here;
}

function pg_fl_post_chal(&$store, $cat, $now, $do){
  $id = (string) ($_POST['id'] ?? '');
  $it = $id !== '' ? ($store['challenges'][$id] ?? null) : null;
  $builtin = $id !== '' ? ($cat['challenges'][$id] ?? null) : null;
  $isB = $builtin !== null || (($it['kind'] ?? '') === 'builtin');
  $period = $builtin['period'] ?? ($it['data']['period'] ?? (string) ($_POST['period'] ?? 'daily'));
  if (!isset(pg_fl_periods()[$period])) $period = 'daily';
  $base = 'index.php?view=frontliners&tab=challenges&period=' . $period;
  $here = $base . '&chal=' . rawurlencode($id);
  if ($id !== '' && !$it && !$builtin) { pg_fl_flash('err', 'Diese Challenge gibt es nicht (mehr).'); return $base; }
  $label = fn($d) => '„' . mb_strimwidth((string) ($d['text'] ?? $id), 0, 50, '…') . '“';

  // ---- eingebaute: abschalten / einschalten / zurücksetzen ----
  if ($isB && in_array($do, ['disable', 'enable', 'reset'], true)) {
    $prev = $store;
    $orig = $builtin ?? ($it['data'] ?? pg_fl_chal_blank($period));
    if ($do === 'reset') unset($store['challenges'][$id]);
    elseif ($do === 'disable') {
      $d = ($it['data'] ?? $orig); $d['disabled'] = true;
      $store['challenges'][$id] = ($it ?? pg_fl_item_new($id, $d, 'builtin'));
      $store['challenges'][$id]['kind'] = 'builtin'; $store['challenges'][$id]['data'] = $d; $store['challenges'][$id]['live'] = $d;
      $store['challenges'][$id]['published'] = $now; $store['challenges'][$id]['by'] = pg_current_email();
    } else {                                                               // einschalten: eigene Änderung behalten, sonst Original
      $d = $it['data'] ?? $orig; $d['disabled'] = false;
      $same = $builtin && json_encode($d) === json_encode(array_merge($builtin, ['disabled' => false]));
      if ($same || !$it) unset($store['challenges'][$id]);
      else {
        [$errE] = pg_fl_chal_check($id, $d, $cat, $builtin);              // fehlerhafte Änderung nie ungeprüft veröffentlichen
        $store['challenges'][$id]['data'] = $d; $store['challenges'][$id]['live'] = $errE ? null : $d;
        if (!$errE) $store['challenges'][$id]['published'] = $now;
        $draftNote = $errE ? ' Deine Änderung daran hat noch Fehler und bleibt Entwurf – im Spiel gilt das Original.' : '';
      }
    }
    $hadLive = is_array($prev['challenges'][$id]['live'] ?? null);
    if ($do !== 'reset' || $hadLive) {
      [$ok, $msg] = pg_fl_publish($store, 'challenges', $now);
      if (!$ok) { $store = $prev; pg_fl_flash('err', 'Nicht geändert: ' . $msg); return $here; }
    }
    if (!pg_fl_save_or_fail($store, $here)) return $here;
    $txt = ['disable' => 'abgeschaltet', 'enable' => 'wieder eingeschaltet', 'reset' => 'auf das Original zurückgesetzt'][$do];
    pg_log_activity('FRONTLINERS: Challenge ' . $txt, $id . ' ' . $label($orig));
    pg_fl_flash('ok', 'Challenge ' . $id . ' ' . $txt . '.' . (($do !== 'reset' || $hadLive) ? ' Im Spiel beim nächsten Abruf (spätestens nach 10 Minuten).' : '') . ($draftNote ?? ''));
    return $here;
  }
  // ---- Kopie als eigene Challenge (auch von eingebauten: so „verschiebt“ man sie in eine andere Periode) ----
  if ($do === 'duplicate' && ($it || $builtin)) {
    $src = $it['data'] ?? $builtin; $src['disabled'] = false;
    $np = isset(pg_fl_periods()[$_POST['to_period'] ?? '']) ? (string) $_POST['to_period'] : $src['period'];
    $src['period'] = $np;
    $nid = pg_fl_new_id($store, 'web-' . $np[0] . '-', $src['text'] !== '' ? $src['text'] : 'challenge');
    $store['challenges'][$nid] = pg_fl_item_new($nid, $src, 'custom'); $store['used'][$nid] = $now;
    if (!pg_fl_save_or_fail($store, $here)) return $here;
    pg_fl_flash('ok', 'Als eigene Challenge kopiert (Entwurf) – neue Id: ' . $nid . ($isB ? '. Tipp: Das Original ggf. abschalten.' : ''));
    return 'index.php?view=frontliners&tab=challenges&period=' . $np . '&chal=' . rawurlencode($nid);
  }
  // ---- eigene: zurückziehen / löschen ----
  if (!$isB && $it && ($do === 'withdraw' || $do === 'delete')) {
    $wasLive = is_array($it['live'] ?? null);
    $prev = $store;
    if ($do === 'delete') unset($store['challenges'][$id]);
    else { $store['challenges'][$id]['live'] = null; $store['challenges'][$id]['withdrawn'] = true; $store['challenges'][$id]['withdrawnAt'] = $now; }
    if ($wasLive) {
      [$ok, $msg] = pg_fl_publish($store, 'challenges', $now);
      if (!$ok) { $store = $prev; pg_fl_flash('err', 'Nicht geändert: ' . $msg); return $here; }
    }
    if (!pg_fl_save_or_fail($store, $here)) return $here;
    pg_log_activity($do === 'delete' ? 'FRONTLINERS: Challenge gelöscht' : 'FRONTLINERS: Challenge zurückgezogen', $label($it['data']) . ' (' . $id . ')');
    pg_fl_flash('ok', ($do === 'delete' ? 'Gelöscht.' : 'Zurückgezogen.') . ($wasLive ? ' Sie verschwindet beim nächsten Abruf (spätestens nach 10 Minuten) aus dem Spiel.' : ''));
    return $do === 'delete' ? $base : $here;
  }
  if ($do !== 'draft' && $do !== 'publish') return $base;

  // ---- speichern / veröffentlichen ----
  $live = is_array($it['live'] ?? null);
  if (!$isB && !$live && isset(pg_fl_periods()[$_POST['period'] ?? ''])) $period = (string) $_POST['period'];   // eigene: Periode nur vor dem ersten Veröffentlichen wählbar
  $d = pg_fl_chal_from_post($_POST, $period);
  if ($id === '') {
    $id = pg_fl_new_id($store, 'web-' . $period[0] . '-', $d['text'] !== '' ? $d['text'] : 'challenge');
    $store['challenges'][$id] = pg_fl_item_new($id, $d, 'custom'); $store['used'][$id] = $now;
  } elseif (!$it) {
    $store['challenges'][$id] = pg_fl_item_new($id, $d, 'builtin');
  }
  elseif (!$isB && !$live && empty($it['published']) && ($it['data']['period'] ?? '') !== $period) {
    $nid = pg_fl_new_id($store, 'web-' . $period[0] . '-', $d['text'] !== '' ? $d['text'] : 'challenge');   // Id passt zur neuen Periode (alte bleibt gesperrt)
    $store['challenges'][$nid] = $store['challenges'][$id]; $store['challenges'][$nid]['id'] = $nid; unset($store['challenges'][$id]);
    $store['used'][$nid] = $now; $id = $nid;
  }
  $store['challenges'][$id]['data'] = $d; $store['challenges'][$id]['updated'] = $now;
  $here = 'index.php?view=frontliners&tab=challenges&period=' . $period . '&chal=' . rawurlencode($id);
  if ($do === 'draft') {
    if (!pg_fl_save_or_fail($store, $here)) return $here;
    pg_fl_flash('ok', 'Entwurf gespeichert – im Spiel ändert sich nichts.' . ($live ? ' Dort gilt weiter der veröffentlichte Stand.' : ($isB ? ' Dort gilt weiter das Original.' : '')));
    return $here;
  }
  [$err, $warn] = pg_fl_chal_check($id, $d, $cat, $builtin);
  if ($err) {
    pg_fl_save_or_fail($store, $here);
    pg_fl_flash('err', 'Nicht veröffentlicht – bitte zuerst korrigieren (als Entwurf gespeichert):', $err, $warn);
    return $here;
  }
  $prev = $store;
  $store['challenges'][$id]['live'] = $d; $store['challenges'][$id]['withdrawn'] = false;
  $store['challenges'][$id]['published'] = $now; $store['challenges'][$id]['by'] = pg_current_email();
  $same = $isB && $builtin && json_encode($d) === json_encode($builtin);
  if ($same) unset($store['challenges'][$id]);                               // identisch mit dem Original → keine Änderung nötig
  [$ok, $msg] = pg_fl_publish($store, 'challenges', $now);
  if (!$ok) { $prev['challenges'][$id]['data'] = $d; pg_fl_store_save($prev); pg_fl_flash('err', 'Nicht veröffentlicht: ' . $msg . ' (als Entwurf gespeichert)'); return $here; }
  if (!pg_fl_save_or_fail($store, $here)) return $here;
  pg_log_activity('FRONTLINERS: Challenge veröffentlicht', $id . ' ' . $label($d));
  pg_fl_flash('ok', $same ? 'Keine Abweichung vom Original – im Spiel gilt das Original.' : 'Veröffentlicht – im Spiel beim nächsten Start oder spätestens nach 10 Minuten.', [], $warn);
  return $here;
}

function pg_fl_post_season(&$store, $now, $do){
  $base = 'index.php?view=frontliners&tab=season';
  $s = $store['season'];
  $name = pg_fl_line($_POST['name'] ?? $s['name'], 200); $nameDe = pg_fl_line($_POST['nameDe'] ?? $s['nameDe'], 200);
  $err = [];
  if (mb_strlen($name) > 40) $err['name'] = 'Season-Name: höchstens 40 Zeichen.';
  if (mb_strlen($nameDe) > 40) $err['nameDe'] = 'Season-Name (Deutsch): höchstens 40 Zeichen.';
  if ($do === 'new' || $do === 'builtin') {
    if (empty($_POST['confirm'])) { pg_fl_flash('err', 'Bitte bestätigen, dass der Season-Fortschritt aller Spieler zurückgesetzt wird.'); return $base; }
    $new = $do === 'builtin' ? '' : pg_fl_line($_POST['newId'] ?? '', 64);
    if ($do === 'builtin') { $name = ''; $nameDe = ''; }                    // die eingebaute Season hat ihren eigenen Namen
    if ($do === 'new' && $new === '') $new = pg_fl_next_season($store);
    $used = array_merge([$s['id']], array_column($s['history'], 'id'));
    if ($do === 'new' && !preg_match('/^[A-Za-z0-9_-]{1,32}$/', $new)) $err['newId'] = 'Kennung: nur A–Z, a–z, 0–9, _ und -, höchstens 32 Zeichen.';
    elseif ($do === 'new' && in_array($new, $used, true)) $err['newId'] = 'Die Kennung „' . $new . '“ gab es schon – jede Season braucht eine neue.';
    if ($do === 'builtin' && $s['id'] === '') { pg_fl_flash('ok', 'Es gilt bereits die eingebaute Season des Spiels.'); return $base; }
    if ($err) { pg_fl_flash('err', 'Keine neue Season gestartet:', $err); return $base; }
    $prev = $store;
    $store['season']['history'][] = ['id' => $s['id'], 'name' => $s['name'], 'nameDe' => $s['nameDe'], 'from' => (int) $s['since'], 'to' => $now];
    $store['season']['id'] = $new; $store['season']['since'] = $now;
    $store['season']['name'] = $name; $store['season']['nameDe'] = $nameDe;
    [$ok, $msg] = pg_fl_publish($store, 'challenges', $now);
    if (!$ok) { $store = $prev; pg_fl_flash('err', 'Keine neue Season gestartet: ' . $msg); return $base; }
    if (!pg_fl_save_or_fail($store, $base)) return $base;
    pg_log_activity('FRONTLINERS: Neue Season', $new !== '' ? $new . ($name !== '' ? ' (' . $name . ')' : '') : 'zurück zur eingebauten Season');
    pg_fl_flash('ok', $new !== '' ? 'Neue Season „' . $new . '“ gestartet – beim nächsten Abruf beginnt für alle Spieler der Season-Fortschritt bei 0.'
                                  : 'Zurück zur eingebauten Season des Spiels – beim nächsten Abruf beginnt der Season-Fortschritt bei 0.');
    return $base;
  }
  if ($do === 'name') {
    if ($err) { pg_fl_flash('err', 'Nicht gespeichert:', $err); return $base; }
    $prev = $store;
    $store['season']['name'] = $name; $store['season']['nameDe'] = $nameDe;
    [$ok, $msg] = pg_fl_publish($store, 'challenges', $now);
    if (!$ok) { $store = $prev; pg_fl_flash('err', 'Nicht gespeichert: ' . $msg); return $base; }
    if (!pg_fl_save_or_fail($store, $base)) return $base;
    pg_log_activity('FRONTLINERS: Season-Name', $name !== '' ? $name : '(leer)');
    pg_fl_flash('ok', 'Season-Name gespeichert und veröffentlicht – der Fortschritt der Spieler bleibt erhalten.');
  }
  return $base;
}

function pg_fl_post_catalog(&$store, $do){
  $base = 'index.php?view=frontliners&tab=setup';
  if ($do === 'default') {
    if (is_file(PG_FL_CATALOG) && !@unlink(PG_FL_CATALOG)) { pg_fl_flash('err', 'Konnte den hochgeladenen Katalog nicht entfernen.'); return $base; }
    pg_log_activity('FRONTLINERS: Katalog', 'mitgelieferter Katalog');
    pg_fl_flash('ok', 'Es gilt wieder der mitgelieferte Katalog.');
    return $base;
  }
  if ($do !== 'upload') return $base;
  $f = $_FILES['catalog'] ?? null;
  if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { pg_fl_flash('err', 'Bitte die Datei catalog.json auswählen.'); return $base; }
  if ((int) $f['size'] > 2 * 1048576) { pg_fl_flash('err', 'Die Datei ist zu groß (höchstens 2 MB).'); return $base; }
  $raw = json_decode((string) file_get_contents($f['tmp_name']), true);
  if (!is_array($raw)) { pg_fl_flash('err', 'Das ist keine gültige JSON-Datei. Bitte die catalog.json aus dem FRONTLINERS-Dashboard nehmen (INBOX → EXPORT FOR THE WEBSITE).'); return $base; }
  $c = pg_fl_catalog_norm($raw);
  $n = count($c['camos']) + count($c['titles']) + count($c['cards']) + count($c['challengeStats']) + count($c['challenges']);
  if ($n === 0) { pg_fl_flash('err', 'In der Datei steht kein Katalog (keine Titel, Tarnmuster, Challenges …).'); return $base; }
  $warn = [];
  if (stripos($c['game'], 'frontliners') === false) $warn[] = 'In der Datei steht als Spiel „' . $c['game'] . '“ statt FRONTLINERS – bitte prüfen.';
  foreach ($store['challenges'] as $id => $it) if (($it['kind'] ?? '') === 'builtin' && !isset($c['challenges'][$id]))
    $warn[] = 'Die eingebaute Challenge ' . $id . ' fehlt im neuen Katalog – deine Änderung daran bleibt bestehen.';
  if (!pg_save_json(PG_FL_CATALOG, $raw)) { pg_fl_flash('err', 'Konnte den Katalog nicht speichern – Schreibrechte am Ordner data/ prüfen.'); return $base; }
  pg_log_activity('FRONTLINERS: Katalog hochgeladen', 'Version ' . ($c['version'] !== '' ? $c['version'] : '?'));
  pg_fl_flash('ok', 'Katalog' . ($c['version'] !== '' ? ' ' . $c['version'] : '') . ' übernommen: ' . count($c['titles']) . ' Titel, ' . count($c['cards']) . ' Visitenkarten, '
    . count($c['camos']) . ' Tarnmuster, ' . count($c['challenges']) . ' eingebaute Challenges.', [], $warn);
  return $base;
}

/* =====================================================================
   Ansicht
   ===================================================================== */
function pg_fl_when($v){
  $t = pg_fl_ts($v); if (!$t) return '';
  return date('d.m.Y', $t) === date('d.m.Y') ? 'heute ' . date('H:i', $t) : date('d.m.Y H:i', $t);
}
function pg_fl_money($n){ return '$' . number_format((int) $n, 0, '.', ','); }
// Belohnung, wie das Spiel sie ungefähr baut: „$5,000 + 2,000 XP + GOLD CAMO“
function pg_fl_reward_line($d, $cat, $fields){
  $p = [];
  if ((int) ($d['cash'] ?? 0) > 0) $p[] = pg_fl_money($d['cash']);
  if ((int) ($d['xp'] ?? 0) > 0) $p[] = number_format((int) $d['xp'], 0, '.', ',') . ' XP';
  foreach ($fields as $k => [$list, , $word]) {
    $v = (string) ($d[$k] ?? ''); if ($v === '') continue;
    $p[] = mb_strtoupper(($cat[$list][$v] ?? $v) . ($word !== '' ? ' ' . $word : ''));
  }
  if (($d['giftAttachment'] ?? '') !== '') {
    $parts = explode('.', $d['giftAttachment'], 2);
    [$wp, $at] = count($parts) === 2 ? $parts : ['', $parts[0]];
    $p[] = mb_strtoupper(($wp !== '' ? ($cat['weapons'][$wp] ?? $wp) . ' ' : '') . ($cat['attachments'][$at] ?? $at));
  }
  return implode(' + ', $p);
}
function pg_fl_aud_short($d){
  return ['everyone' => 'Alle', 'new' => 'Neue (< ' . (int) $d['hours'] . ' Std.)', 'veterans' => 'Erfahrene (ab ' . (int) $d['hours'] . ' Std.)',
          'back' => 'Rückkehrer (' . (int) $d['days'] . ' Tage)', 'players' => count($d['steamIds']) . ' Spieler'][$d['audience']] ?? 'Alle';
}
// Auswahl aus dem Katalog (+ „Andere Id eintippen …“, falls der Wert nicht im Katalog steht)
function pg_fl_select($name, $val, $opts, $none = '— keins —', $attrs = ''){
  $val = (string) $val; $known = $val === '' || isset($opts[$val]);
  $h = '<span class="fl-pick" data-fl-pick><select name="' . pg_h($name) . '"' . $attrs . '><option value="">' . pg_h($none) . '</option>';
  foreach ($opts as $k => $l) $h .= '<option value="' . pg_h($k) . '"' . ((string) $k === $val ? ' selected' : '') . '>' . pg_h($l) . '</option>';
  $h .= '<option value="__other"' . (!$known ? ' selected' : '') . '>✎ Andere Id eintippen …</option></select>'
      . '<input type="text" name="' . pg_h($name) . '__id" value="' . pg_h($known ? '' : $val) . '" placeholder="Id genau wie im Spiel" maxlength="64"' . ($known ? ' hidden' : '') . ' data-fl-other></span>';
  return $h;
}
function pg_fl_cat_opts($cat, $list){ $o = []; foreach ($cat[$list] as $id => $nm) $o[$id] = $nm . ($nm !== $id ? '  ·  ' . $id : ''); return $o; }
function pg_fl_icon_opts($cat){
  $hints = pg_fl_icon_hints();
  $weap = array_change_key_case(array_flip(array_map(fn($x) => strtoupper(preg_replace('/[^a-z0-9]/i', '', $x)), array_keys($cat['weapons']))), CASE_UPPER);
  $groups = ['Allgemein' => [], 'Waffen' => [], 'Fahrzeuge' => [], 'Spielmodi' => [], 'Unterstützung' => [], 'Embleme & Gruppen' => [], 'Baukasten' => []];
  foreach ($cat['challengeIcons'] ?: array_keys($hints) as $ic) {
    $pre = fn($x) => strncmp($ic, $x, strlen($x)) === 0;
    $g = $pre('Veh_') ? 'Fahrzeuge' : ($pre('Mode') ? 'Spielmodi' : ($pre('Cmd_') ? 'Unterstützung'
       : (preg_match('/^(Emblem|Group)/', $ic) ? 'Embleme & Gruppen' : ($pre('Bld') ? 'Baukasten'
       : ((preg_match('/^[A-Z0-9]+$/', $ic) && (isset($weap[strtoupper($ic)]) || preg_match('/\d/', $ic))) ? 'Waffen' : 'Allgemein')))));
    $groups[$g][$ic] = $ic . (isset($hints[$ic]) ? ' – ' . $hints[$ic] : '');
  }
  return array_filter($groups);
}
function pg_fl_field($label, $html, $hint = '', $err = '', $cls = ''){
  return '<div class="field fl-f' . ($cls !== '' ? ' ' . $cls : '') . ($err !== '' ? ' has-err' : '') . '"><label class="flabel">' . $label . '</label>' . $html
       . ($err !== '' ? '<p class="fl-ferr">' . pg_icon('alert') . pg_h($err) . '</p>' : '') . ($hint !== '' ? '<p class="hint">' . $hint . '</p>' : '') . '</div>';
}
// Übersetzungshilfe: die andere Sprache automatisch füllen (zum Prüfen)
function pg_fl_trbar($fields){
  return '<div class="fl-trbar"><button type="button" class="btn btn-sm" data-fl-tr="de>en" data-fl-fields="' . pg_h($fields) . '">' . pg_icon('globe') . 'Englisch aus Deutsch</button>'
       . '<button type="button" class="btn btn-sm" data-fl-tr="en>de" data-fl-fields="' . pg_h($fields) . '">' . pg_icon('globe') . 'Deutsch aus Englisch</button>'
       . '<span class="hint">Maschinell übersetzt – bitte kurz prüfen.</span></div>';
}
function pg_fl_issues_box($fl){
  $err = $fl && $fl['type'] === 'err';
  if (!$fl || (!$err && !$fl['warn'])) return '';
  $h = '<div class="fl-issues' . ($err ? ' is-err' : '') . '" role="alert" data-fl-issues>';
  if ($err) {
    $h .= '<b>' . pg_icon('alert') . pg_h($fl['msg']) . '</b>';
    if ($fl['issues']) { $h .= '<ul>'; foreach ($fl['issues'] as $x) $h .= '<li>' . pg_h($x) . '</li>'; $h .= '</ul>'; }
  }
  if ($fl['warn']) { $h .= '<b class="w">' . pg_icon('help') . 'Bitte beachten</b><ul class="w">'; foreach ($fl['warn'] as $x) $h .= '<li>' . pg_h($x) . '</li>'; $h .= '</ul>'; }
  return $h . '</div>';
}

function pg_fl_view($SCHEMA){
  require_once __DIR__ . '/view-games.php';                                     // Karten-Baustein pg_gv_card
  pg_fl_heal();
  $store = pg_fl_store_load(); $cat = pg_fl_catalog(); $now = time();
  $tab = in_array($_GET['tab'] ?? '', ['inbox', 'challenges', 'season', 'setup'], true) ? $_GET['tab'] : 'inbox';
  $fl = pg_fl_flash_take();
  $g = pg_fl_game();
  [$cp] = explode('#', (string) ($g['cover'] ?? '') . '#');
  $fp = preg_match('/#focus=(\d+),(\d+)/', (string) ($g['cover'] ?? ''), $m) ? $m[1] . '% ' . $m[2] . '%' : '50% 50%';
  $lg = trim(explode('#', (string) ($g['logo'] ?? ''))[0]);
  $src = fn($p) => preg_match('#^(https?:)?//#i', $p) ? $p : '../' . ltrim($p, '/');
  $acc = preg_match('/^#[0-9a-f]{6}$/i', (string) ($g['accent'] ?? '')) ? $g['accent'] : '#ff7d1a';

  // Zahlen für Kopf & Reiter
  $mc = ['live' => 0, 'planned' => 0, 'draft' => 0, 'expired' => 0, 'withdrawn' => 0];
  foreach ($store['messages'] as $it) $mc[pg_fl_msg_state($it, $now)]++;
  $cc = ['changed' => 0, 'off' => 0, 'custom' => 0, 'drafts' => 0];
  foreach ($store['challenges'] as $it) {
    $st = pg_fl_chal_state($it, $now);
    if ($st === 'b-changed') $cc['changed']++; elseif ($st === 'b-off') $cc['off']++;
    elseif (in_array($st, ['live', 'planned'], true)) $cc['custom']++;
    if (in_array($st, ['b-draft', 'draft'], true) || pg_fl_dirty($it)) $cc['drafts']++;
  }

  $GLOBALS['pg_crumb_group'] = 'Spielbetrieb';
  pg_view_head('FRONTLINERS');
  pg_view_topbar($SCHEMA, null);
  echo '<div class="editor wide sys fl" data-fl>';
  if ($fl && !$fl['issues']) echo '<div class="flash ' . ($fl['type'] === 'err' ? 'err' : 'ok') . '">' . ($fl['type'] === 'err' ? '' : '✓ ') . pg_h($fl['msg']) . '</div>';

  // ---- Kopfbereich (wie bei „Spiele“) ----
  $pills = '<span class="chip st-rel"><i></i>Posteingang: ' . $mc['live'] . ' live' . ($mc['planned'] ? ' · ' . $mc['planned'] . ' geplant' : '') . '</span>'
         . '<span class="chip st-early"><i></i>Challenges: ' . ($cc['changed'] + $cc['custom']) . ' aktiv' . ($cc['off'] ? ' · ' . $cc['off'] . ' aus' : '') . '</span>'
         . '<span class="chip st-ann"><i></i>Season: ' . pg_h($store['season']['id'] !== '' ? $store['season']['id'] : 'eingebaut') . '</span>';
  echo '<div class="gd-hero fl-hero" style="--acc:' . pg_h($acc) . '">'
     . ($cp !== '' ? '<img class="cv" src="' . pg_h($src($cp)) . '" alt="" style="object-position:' . $fp . '">' : '')
     . '<div class="gd-hero-in"><div class="gd-id">'
     . ($lg !== '' ? '<img class="lg" src="' . pg_h($src($lg)) . '" alt="FRONTLINERS">' : '<h2>FRONTLINERS</h2>')
     . '<h2 class="sm">Spielbetrieb – Nachrichten &amp; Challenges direkt ins Spiel, ohne Update</h2>'
     . '<div class="gd-pills">' . $pills . '</div></div>'
     . '<div class="gd-acts"><a class="btn btn-sm" href="../frontliners/news.json" target="_blank" rel="noopener" title="So sieht das Spiel den Posteingang">' . pg_icon('ext') . 'news.json</a>'
     . '<a class="btn btn-sm" href="../frontliners/challenges.json" target="_blank" rel="noopener" title="So sieht das Spiel die Challenges">' . pg_icon('ext') . 'challenges.json</a></div>'
     . '</div></div>';

  // ---- Reiter ----
  $tabs = [['inbox', 'Posteingang', $mc['draft'] ?: ''], ['challenges', 'Challenges', $cc['drafts'] ?: ''], ['season', 'Season', ''], ['setup', 'Katalog & Schnittstelle', '']];
  echo '<nav class="gd-tabs fl-tabs" aria-label="Bereiche">';
  foreach ($tabs as [$k, $l, $n]) echo '<a href="index.php?view=frontliners&amp;tab=' . $k . '" class="' . ($tab === $k ? 'on' : '') . '"' . ($tab === $k ? ' aria-current="page"' : '') . '>'
     . pg_h($l) . ($n !== '' ? '<span class="tn" title="Entwürfe / nicht veröffentlichte Änderungen">' . (int) $n . '</span>' : '') . '</a>';
  echo '</nav>';

  if ($tab === 'inbox') pg_fl_view_inbox($store, $cat, $now, $fl);
  elseif ($tab === 'challenges') pg_fl_view_chal($store, $cat, $now, $fl);
  elseif ($tab === 'season') pg_fl_view_season($store, $cat, $now, $fl);
  else pg_fl_view_setup($store, $cat, $now, $fl);

  // Katalog-Namen für Vorschau & Prüfung im Browser
  $js = ['names' => [], 'weapons' => $cat['weapons'], 'attachments' => $cat['attachments']];
  foreach (['titles', 'cards', 'camos', 'uniforms', 'vehicleCamos'] as $k) $js['names'][$k] = $cat[$k];
  echo '<script type="application/json" id="fl-cat">' . json_encode($js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
  echo '</div>';
  pg_view_foot();
}

/* ---------------- Posteingang ---------------- */
function pg_fl_view_inbox($store, $cat, $now, $fl){
  $sel = (string) ($_GET['msg'] ?? '');
  $isNew = $sel === 'new';
  $it = (!$isNew && $sel !== '') ? ($store['messages'][$sel] ?? null) : null;
  $msgs = $store['messages'];
  uasort($msgs, fn($a, $b) => (int) ($b['created'] ?? 0) <=> (int) ($a['created'] ?? 0));
  $cnt = ['all' => count($msgs), 'live' => 0, 'planned' => 0, 'draft' => 0, 'old' => 0];
  foreach ($msgs as $m) { $st = pg_fl_msg_state($m, $now); if (isset($cnt[$st])) $cnt[$st]++; else $cnt['old']++; }
  $news = is_file(PG_FL_NEWS) ? json_decode((string) file_get_contents(PG_FL_NEWS), true) : null;

  echo '<div class="gm fl-md' . ($it || $isNew ? ' has-sel' : ' no-sel') . '">';
  echo '<aside class="ck-card gm-list fl-list"><div class="gm-list-h"><h2>Nachrichten</h2><span class="gm-n">' . $cnt['all'] . '</span>'
     . '<a class="btn btn-primary btn-sm" href="index.php?view=frontliners&amp;tab=inbox&amp;msg=new">' . pg_icon('plus') . 'Neu</a></div>';
  if ($cnt['all'] > 3) {
    echo '<div class="g-seg" data-fl-filter><button type="button" class="on" data-ff="">Alle<span class="n">' . $cnt['all'] . '</span></button>';
    foreach (['live' => 'Live', 'planned' => 'Geplant', 'draft' => 'Entwürfe', 'old' => 'Archiv'] as $k => $l) if ($cnt[$k]) echo '<button type="button" data-ff="' . $k . '">' . $l . '<span class="n">' . $cnt[$k] . '</span></button>';
    echo '</div>';
  }
  echo '<ul class="gm-rows fl-rows">';
  foreach ($msgs as $id => $m) {
    $st = pg_fl_msg_state($m, $now); [$lbl, $cls] = pg_fl_state_chip($st);
    $d = $m['data']; $rw = pg_fl_reward_line($d, $cat, pg_fl_gift_fields());
    echo '<li class="gm-row fl-row' . ((string) $id === $sel ? ' on' : '') . '" data-ff="' . (in_array($st, ['live', 'planned', 'draft'], true) ? $st : 'old') . '">'
       . '<a class="gm-row-a" href="index.php?view=frontliners&amp;tab=inbox&amp;msg=' . rawurlencode((string) $id) . '">'
       . '<span class="fl-ico ' . ($rw !== '' ? 'gift' : '') . '">' . pg_icon($rw !== '' ? 'spark' : 'mail') . '</span>'
       . '<span class="gm-row-tx"><span class="gm-row-t">' . pg_h($d['title'] !== '' ? $d['title'] : '(ohne Titel)') . '</span>'
       . '<span class="gm-row-m"><span class="chip ' . $cls . '"><i></i>' . $lbl . '</span>' . (pg_fl_dirty($m) ? '<span class="fl-dirty" title="Geänderter Entwurf, noch nicht veröffentlicht">● Entwurf</span>' : '')
       . '<span class="fl-meta">' . pg_h(pg_fl_aud_short($d)) . ($rw !== '' ? ' · ' . pg_h(mb_strimwidth($rw, 0, 34, '…')) : '') . '</span></span></span></a></li>';
  }
  echo '</ul>';
  if (!$msgs) echo '<p class="gm-empty">Noch keine Nachrichten. Mit „Neu“ geht’s los.</p>';
  echo '<p class="gm-hint fl-filehint">' . pg_icon('server') . 'news.json: ' . (is_array($news) ? count($news['messages'] ?? []) . ' von ' . PG_FL_MAX_MSG . ' · ' . max(1, round(filesize(PG_FL_NEWS) / 1024)) . ' KB' : 'noch nicht veröffentlicht') . '</p>';
  echo '</aside>';

  echo '<section class="fl-ed">';
  if (!$it && !$isNew) {
    echo pg_gv_card('mail', 'Nachricht ins Spiel schicken',
      '<div class="fl-howto"><ol><li><b>Schreiben</b> – Titel und Text auf Englisch, daneben Deutsch.</li>'
      . '<li><b>Geschenk wählen</b> – Geld, XP, Tarnmuster, Titel … direkt aus dem Katalog des Spiels.</li>'
      . '<li><b>Veröffentlichen</b> – das Spiel holt die Nachricht beim Start oder spätestens nach 10 Minuten.</li></ol>'
      . '<a class="btn btn-primary" href="index.php?view=frontliners&amp;tab=inbox&amp;msg=new">' . pg_icon('plus') . 'Neue Nachricht</a></div>',
      '', 'Entwürfe bleiben nur hier im Admin. Wer ein Geschenk abgeholt hat, behält es – auch wenn die Nachricht später zurückgezogen wird.');
  } else pg_fl_msg_form($it, $sel, $cat, $now, $fl);
  echo '</section></div>';
}

function pg_fl_msg_form($it, $id, $cat, $now, $fl){
  $isNew = !$it;
  $d = $it['data'] ?? pg_fl_msg_blank();
  $live = is_array($it['live'] ?? null);
  $st = $it ? pg_fl_msg_state($it, $now) : 'draft';
  [$lbl, $cls] = pg_fl_state_chip($st);
  $errs = [];
  if ($fl && $fl['issues']) $errs = $fl['issues'];
  $e = fn($k) => (string) ($fl['issues'][$k] ?? '');
  $dt = fn($v) => pg_fl_date_ok($v) && $v !== '' ? substr($v, 0, 16) : '';
  $cnt = fn($n, $max, $k) => '<span class="fl-cnt" data-fl-count="' . $k . '" data-max="' . $max . '"></span>';
  [$attW, $att] = strpos($d['giftAttachment'], '.') !== false ? explode('.', $d['giftAttachment'], 2) : ['', $d['giftAttachment']];

  echo '<form method="post" action="index.php?action=fl" class="ck-card fl-form" data-fl-form="msg" novalidate>'
     . '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="kind" value="msg"><input type="hidden" name="id" value="' . pg_h($isNew ? '' : $id) . '">'
     . '<a class="fl-back" href="index.php?view=frontliners&amp;tab=inbox">← Alle Nachrichten</a>';
  // Kopf
  echo '<div class="fl-ed-h"><div class="fl-ed-t"><h2>' . pg_h($isNew ? 'Neue Nachricht' : ($d['title'] !== '' ? $d['title'] : '(ohne Titel)')) . '</h2>'
     . '<div class="fl-ed-m">' . ($isNew ? '<span class="chip st-dev"><i></i>Neu</span>' : '<span class="chip ' . $cls . '"><i></i>' . $lbl . '</span>')
     . (pg_fl_dirty($it ?? []) ? '<span class="fl-dirty">● Änderungen noch nicht veröffentlicht</span>' : '')
     . ($live ? '<span class="fl-pubinfo">veröffentlicht ' . pg_h(date('d.m.Y H:i', (int) $it['published'])) . '</span>' : '') . '</div></div>'
     . '<span class="fl-idpill" title="Die Id bleibt für immer – das Spiel merkt sich daran, wer das Geschenk schon abgeholt hat.">' . pg_icon('lock')
     . ($isNew ? 'Id entsteht beim ersten Speichern' : '<code>' . pg_h($id) . '</code>') . '</span></div>';
  echo pg_fl_issues_box($fl);

  echo '<div class="fl-cols"><div class="fl-main">';
  // ---- Text ----
  echo '<h3 class="field-group">Text<span class="fg-hint">Englisch ist der Haupttext. Ohne deutschen Text sehen deutsche Spieler den englischen. Das Spiel schreibt Titel in GROSSBUCHSTABEN.</span></h3>';
  echo pg_fl_trbar('title,body,reward');
  echo '<div class="fl-lang2"><div class="fl-lang"><span class="fl-flag">EN</span>'
     . pg_fl_field('Titel ' . $cnt(0, 80, 'title'), '<input type="text" name="title" value="' . pg_h($d['title']) . '" maxlength="120" data-fl-in="title" required>', '', $e('title'))
     . pg_fl_field('Text ' . $cnt(0, 2000, 'body'), '<textarea name="body" rows="6" data-fl-in="body">' . pg_h($d['body']) . '</textarea>', 'Zeilenumbrüche sind erlaubt.', $e('body'))
     . pg_fl_field('Belohnungstext <small>(optional)</small> ' . $cnt(0, 80, 'reward'), '<input type="text" name="reward" value="' . pg_h($d['reward']) . '" data-fl-in="reward" placeholder="leer = baut das Spiel selbst">', '', $e('reward'))
     . '</div><div class="fl-lang"><span class="fl-flag de">DE</span>'
     . pg_fl_field('Titel ' . $cnt(0, 80, 'de_title'), '<input type="text" name="de_title" value="' . pg_h($d['de_title']) . '" data-fl-in="de_title">', '', $e('de_title'))
     . pg_fl_field('Text ' . $cnt(0, 2000, 'de_body'), '<textarea name="de_body" rows="6" data-fl-in="de_body">' . pg_h($d['de_body']) . '</textarea>', '', $e('de_body'))
     . pg_fl_field('Belohnungstext <small>(optional)</small> ' . $cnt(0, 80, 'de_reward'), '<input type="text" name="de_reward" value="' . pg_h($d['de_reward']) . '" data-fl-in="de_reward" placeholder="leer = übersetzt das Spiel selbst">', '', $e('de_reward'))
     . '</div></div>';
  // ---- Geschenke ----
  echo '<h3 class="field-group">Geschenk<span class="fg-hint">Alles optional. Leerer Belohnungstext: Das Spiel schreibt die Belohnung selbst, z. B. „$5,000 + 2,000 XP + GOLD CAMO“, und übersetzt sie.</span></h3>';
  echo '<div class="fl-grid">'
     . pg_fl_field('Geld ($)', '<input type="number" name="cash" min="0" max="1000000" step="1" value="' . (int) $d['cash'] . '" data-fl-in="cash">', '0 bis 1.000.000', $e('cash'))
     . pg_fl_field('XP', '<input type="number" name="xp" min="0" max="1000000" step="1" value="' . (int) $d['xp'] . '" data-fl-in="xp">', '0 bis 1.000.000', $e('xp'));
  foreach (pg_fl_gift_fields() as $k => [$list, $l]) echo pg_fl_field($l, pg_fl_select($k, $d[$k], pg_fl_cat_opts($cat, $list), '— keins —', ' data-fl-in="' . $k . '" data-fl-list="' . $list . '"'), '', $e($k));
  echo pg_fl_field('Aufsatz', pg_fl_select('att', $att, pg_fl_cat_opts($cat, 'attachments'), '— keiner —', ' data-fl-in="att"'), '', $e('giftAttachment'))
     . pg_fl_field('… für Waffe', pg_fl_select('attWeapon', $attW, pg_fl_cat_opts($cat, 'weapons'), 'für jede Waffe', ' data-fl-in="attWeapon"'), 'Leer: der Aufsatz gilt für jede Waffe.')
     . '</div>';
  // ---- Zielgruppe ----
  echo '<h3 class="field-group">Wer bekommt sie?</h3><div class="fl-aud" role="radiogroup">';
  foreach (pg_fl_audiences() as $k => [$l, $h]) echo '<label class="fl-audopt"><input type="radio" name="audience" value="' . $k . '"' . ($d['audience'] === $k ? ' checked' : '') . ' data-fl-in="audience"><span><b>' . pg_h($l) . '</b><small>' . pg_h($h) . '</small></span></label>';
  echo '</div><div class="fl-audx">'
     . '<div data-fl-aud="new,veterans">' . pg_fl_field('Spielstunden', '<input type="number" name="hours" min="1" max="100000" value="' . max(0, (int) $d['hours']) . '" data-fl-in="hours">', 'Neue Spieler: <b>unter</b> diesem Wert. Erfahrene: <b>ab</b> diesem Wert.', $e('hours')) . '</div>'
     . '<div data-fl-aud="back">' . pg_fl_field('Tage ohne Spielen', '<input type="number" name="days" min="1" max="3650" value="' . max(0, (int) $d['days']) . '" data-fl-in="days">', 'Wer so lange nicht gespielt hat, bekommt sie – und behält sie, bis er sie abholt.', $e('days')) . '</div>'
     . '<div data-fl-aud="players">' . pg_fl_field('Steam-IDs <span class="fl-cnt" data-fl-ids></span>', '<textarea name="steamIds" rows="4" class="mono" placeholder="76561198000000000&#10;76561198000000001" data-fl-in="steamIds">' . pg_h(implode("\n", $d['steamIds'])) . '</textarea>',
        'SteamID64 (17 Ziffern), eine pro Zeile, höchstens 500. Hinweis: Die IDs stehen in der öffentlichen news.json – das Spiel prüft sie selbst.', $e('steamIds')) . '</div>'
     . '</div>';
  // ---- Zeitraum ----
  echo '<h3 class="field-group">Zeitraum<span class="fg-hint">Ortszeit des Spielers: „18:00“ heißt für jeden Spieler 18:00 bei ihm zu Hause.</span></h3><div class="fl-grid">'
     . pg_fl_field('Start', '<input type="datetime-local" name="start" value="' . pg_h($dt($d['start'])) . '" data-fl-in="start">', 'Leer = sofort.', $e('start'))
     . pg_fl_field('Ende', '<input type="datetime-local" name="end" value="' . pg_h($dt($d['end'])) . '" data-fl-in="end">', 'Leer = unbegrenzt.', $e('end'))
     . '</div>';
  echo '</div>';
  // ---- Vorschau ----
  echo '<aside class="fl-side"><div class="fl-prev-h"><span>Vorschau</span><span class="g-seg fl-prevlang"><button type="button" class="on" data-fl-plang="en">EN</button><button type="button" data-fl-plang="de">DE</button></span></div>'
     . '<div class="fl-prev" data-fl-preview><div class="fl-pv-top"><span>INBOX</span><span class="fl-pv-new">NEW</span></div>'
     . '<h4 data-pv="title"></h4><p data-pv="body"></p><div class="fl-pv-rw" data-pv="rwbox"><span class="fl-pv-rwl" data-pv="rwl">REWARD</span><b data-pv="reward"></b></div>'
     . '<div class="fl-pv-btn" data-pv="claim">CLAIM</div></div>'
     . '<p class="fl-prev-note">Ungefähr wie im Spiel. Erscheint beim nächsten Spielstart oder spätestens nach 10 Minuten.</p>'
     . '<ul class="fl-facts"><li data-pv="aud"></li><li data-pv="when"></li></ul></aside>';
  echo '</div>';
  // ---- Aktionen ----
  echo '<div class="fl-foot"><div class="fl-foot-l">'
     . '<button class="btn btn-primary" type="submit" name="do" value="publish">' . pg_icon('send') . ($live ? 'Änderungen veröffentlichen' : 'Veröffentlichen') . '</button>'
     . '<button class="btn" type="submit" name="do" value="draft">' . pg_icon('check') . 'Als Entwurf speichern</button></div>';
  if (!$isNew) {
    echo '<div class="fl-foot-r">'
       . '<button class="btn btn-sm" type="submit" name="do" value="duplicate" formnovalidate>' . pg_icon('copy') . 'Duplizieren</button>'
       . ($live ? '<button class="btn btn-sm" type="submit" name="do" value="withdraw" formnovalidate data-fl-confirm="Nachricht aus dem Spiel zurückziehen?&#10;&#10;Sie verschwindet beim nächsten Abruf. Wer das Geschenk schon abgeholt hat, behält es.">' . pg_icon('undo') . 'Zurückziehen</button>' : '')
       . '<button class="btn-danger btn-sm" type="submit" name="do" value="delete" formnovalidate data-fl-confirm="Nachricht endgültig löschen?' . ($live ? '&#10;&#10;Sie wird dabei auch aus dem Spiel genommen.' : '') . '&#10;Die Id wird nie wieder vergeben.">' . pg_icon('trash') . 'Löschen</button></div>';
  }
  echo '</div></form>';
}

/* ---------------- Challenges ---------------- */
function pg_fl_view_chal($store, $cat, $now, $fl){
  $period = isset(pg_fl_periods()[$_GET['period'] ?? '']) ? $_GET['period'] : 'daily';
  $sel = (string) ($_GET['chal'] ?? '');
  $isNew = $sel === 'new';
  // Zählung je Periode
  $per = ['daily' => 0, 'weekly' => 0, 'season' => 0];
  foreach ($cat['challenges'] as $c) $per[$c['period']]++;
  foreach ($store['challenges'] as $it) if (($it['kind'] ?? '') === 'custom' && isset($per[$it['data']['period'] ?? ''])) $per[$it['data']['period']]++;
  $doc = pg_fl_chal_doc($store, $cat, $now);
  echo '<div class="fl-ctop"><div class="g-seg fl-per">';
  foreach (pg_fl_periods() as $k => $l) echo '<a href="index.php?view=frontliners&amp;tab=challenges&amp;period=' . $k . '" class="' . ($k === $period ? 'on' : '') . '">' . $l . '<span class="n">' . $per[$k] . '</span></a>';
  echo '</div><span class="fl-cinfo">' . pg_icon('server') . 'challenges.json: ' . count($doc['challenges']) . ' von ' . PG_FL_MAX_CHAL . ' Einträgen'
     . (is_file(PG_FL_CHAL) ? '' : ' · noch nicht veröffentlicht') . '</span></div>';

  echo '<div class="gm fl-md ' . ($sel !== '' ? 'has-sel' : 'no-sel') . '">';
  echo '<aside class="ck-card gm-list fl-list"><div class="gm-list-h"><h2>' . pg_fl_periods()[$period] . '</h2>'
     . '<a class="btn btn-primary btn-sm" href="index.php?view=frontliners&amp;tab=challenges&amp;period=' . $period . '&amp;chal=new">' . pg_icon('plus') . 'Neu</a></div>';
  echo '<p class="fl-sub">Im Spiel eingebaut</p><ul class="gm-rows fl-rows">';
  $any = false;
  foreach ($cat['challenges'] as $id => $c) {
    if ($c['period'] !== $period) continue; $any = true;
    $it = $store['challenges'][$id] ?? null;
    $st = $it ? pg_fl_chal_state($it, $now) : 'b-orig'; [$lbl, $cls] = pg_fl_state_chip($st);
    $d = $it['data'] ?? $c;
    echo '<li class="gm-row fl-row' . ((string) $id === $sel ? ' on' : '') . '"><a class="gm-row-a" href="index.php?view=frontliners&amp;tab=challenges&amp;period=' . $period . '&amp;chal=' . rawurlencode((string) $id) . '">'
       . '<span class="fl-ico fl-cid">' . pg_h($id) . '</span><span class="gm-row-tx"><span class="gm-row-t' . ($st === 'b-off' ? ' fl-strike' : '') . '">' . pg_h($d['text'] !== '' ? $d['text'] : $id) . '</span>'
       . '<span class="gm-row-m"><span class="chip ' . $cls . '"><i></i>' . $lbl . '</span>' . ($it && pg_fl_dirty($it) ? '<span class="fl-dirty">● Entwurf</span>' : '')
       . '<span class="fl-meta">' . pg_h('Ziel ' . number_format((int) $d['goal'], 0, ',', '.') . ' · ' . number_format((int) $d['xp'], 0, ',', '.') . ' XP' . ((int) $d['cash'] ? ' · ' . pg_fl_money($d['cash']) : '')) . '</span></span></span></a></li>';
  }
  if (!$any) echo '<li class="gm-empty">' . ($cat['challenges'] ? 'Keine eingebauten in dieser Periode.' : 'Kein Katalog – eingebaute Challenges unbekannt.') . '</li>';
  echo '</ul><p class="fl-sub">Eigene Challenges</p><ul class="gm-rows fl-rows">';
  $own = array_filter($store['challenges'], fn($it) => ($it['kind'] ?? '') === 'custom' && ($it['data']['period'] ?? '') === $period);
  uasort($own, fn($a, $b) => (int) ($a['created'] ?? 0) <=> (int) ($b['created'] ?? 0));
  foreach ($own as $id => $it) {
    $st = pg_fl_chal_state($it, $now); [$lbl, $cls] = pg_fl_state_chip($st); $d = $it['data'];
    echo '<li class="gm-row fl-row' . ((string) $id === $sel ? ' on' : '') . '"><a class="gm-row-a" href="index.php?view=frontliners&amp;tab=challenges&amp;period=' . $period . '&amp;chal=' . rawurlencode((string) $id) . '">'
       . '<span class="fl-ico gift">' . pg_icon('star') . '</span><span class="gm-row-tx"><span class="gm-row-t">' . pg_h($d['text'] !== '' ? $d['text'] : '(ohne Text)') . '</span>'
       . '<span class="gm-row-m"><span class="chip ' . $cls . '"><i></i>' . $lbl . '</span>' . (pg_fl_dirty($it) ? '<span class="fl-dirty">● Entwurf</span>' : '')
       . '<span class="fl-meta">' . pg_h('Ziel ' . number_format((int) $d['goal'], 0, ',', '.') . ' · ' . number_format((int) $d['xp'], 0, ',', '.') . ' XP') . '</span></span></span></a></li>';
  }
  if (!$own) echo '<li class="gm-empty">Noch keine – mit „Neu“ anlegen.</li>';
  echo '</ul><p class="gm-hint fl-filehint">' . pg_icon('star') . 'Alle einer Periode geschafft: Bonus ' . number_format(pg_fl_bonus()[$period], 0, ',', '.') . ' XP · Zähler ' . pg_fl_reset_txt()[$period] . '</p></aside>';

  echo '<section class="fl-ed">';
  $builtin = $cat['challenges'][$sel] ?? null;
  $it = $store['challenges'][$sel] ?? null;
  if ($isNew || $builtin || $it) pg_fl_chal_form($sel, $it, $builtin, $isNew ? $period : null, $cat, $now, $fl);
  else echo pg_gv_card('star', 'Challenges ändern, abschalten oder neu anlegen',
      '<div class="fl-howto"><ol><li><b>Eingebaute anpassen</b> – links eine wählen: Zahlen, Text oder Belohnung ändern, abschalten oder zurücksetzen.</li>'
      . '<li><b>Eigene anlegen</b> – mit „Neu“: Was zählt, Ziel, Belohnung, Zeitraum.</li>'
      . '<li><b>Veröffentlichen</b> – das Spiel holt die Challenges beim Start oder spätestens nach 10 Minuten.</li></ol>'
      . '<p class="hint">Alle Challenges einer Periode teilen sich je einen Zähler pro „Was zählt?“ (' . pg_h(pg_fl_reset_txt()[$period]) . '). Eine neue Challenge zeigt sofort den Stand dieser Periode.</p></div>');
  echo '</section></div>';
}

function pg_fl_chal_form($id, $it, $builtin, $newPeriod, $cat, $now, $fl){
  $isNew = $newPeriod !== null;
  $isB = $builtin !== null;
  $d = $it['data'] ?? ($builtin ?? pg_fl_chal_blank($newPeriod ?? 'daily'));
  $period = $d['period'];
  $live = is_array($it['live'] ?? null);
  $st = $it ? pg_fl_chal_state($it, $now) : ($isB ? 'b-orig' : 'draft');
  [$lbl, $cls] = pg_fl_state_chip($st);
  $e = fn($k) => (string) ($fl['issues'][$k] ?? '');
  $dt = fn($v) => pg_fl_date_ok($v) && $v !== '' ? substr($v, 0, 16) : '';
  $stats = pg_fl_stats($cat);
  $off = $isB && !empty($it['live']['disabled']);
  $title = $isNew ? 'Neue Challenge' : ($d['text'] !== '' ? $d['text'] : $id);

  echo '<form method="post" action="index.php?action=fl" class="ck-card fl-form" data-fl-form="chal" novalidate>'
     . '<input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="kind" value="chal"><input type="hidden" name="id" value="' . pg_h($isNew ? '' : $id) . '">'
     . '<a class="fl-back" href="index.php?view=frontliners&amp;tab=challenges&amp;period=' . pg_h($period) . '">← Zurück zur Liste</a>';
  echo '<div class="fl-ed-h"><div class="fl-ed-t"><h2' . ($off ? ' class="fl-strike"' : '') . '>' . pg_h($title) . '</h2><div class="fl-ed-m">'
     . '<span class="chip ' . ($isNew ? 'st-dev' : $cls) . '"><i></i>' . ($isNew ? 'Neu' : $lbl) . '</span>'
     . '<span class="chip st-ann">' . pg_fl_periods()[$period] . '</span>'
     . ($it && pg_fl_dirty($it) ? '<span class="fl-dirty">● Änderungen noch nicht veröffentlicht</span>' : '')
     . ($live ? '<span class="fl-pubinfo">veröffentlicht ' . pg_h(date('d.m.Y H:i', (int) $it['published'])) . '</span>' : '') . '</div></div>'
     . '<span class="fl-idpill" title="Die Id ist der Speicher-Schlüssel für „erledigt“ – sie ändert sich nie.">' . pg_icon('lock') . ($isNew ? 'Id entsteht beim ersten Speichern' : '<code>' . pg_h($id) . '</code>') . '</span></div>';
  echo pg_fl_issues_box($fl);
  if ($isB) {
    $o = $builtin;
    echo '<div class="fl-orig">' . pg_icon('game') . '<span><b>Original im Spiel:</b> ' . pg_h($o['text']) . ' · ' . pg_h($o['stat']) . ' ' . number_format((int) $o['goal'], 0, ',', '.')
       . ' · ' . number_format((int) $o['xp'], 0, ',', '.') . ' XP' . ((int) $o['cash'] ? ' · ' . pg_fl_money($o['cash']) : '')
       . (($rl = pg_fl_reward_line(['cash' => 0, 'xp' => 0] + $o, $cat, pg_fl_reward_fields())) !== '' ? ' · ' . pg_h($rl) : '') . ' · Icon ' . pg_h($o['icon']) . '</span></div>';
    if ($off) echo '<div class="fl-issues"><b class="w">' . pg_icon('alert') . 'Diese Challenge ist im Spiel abgeschaltet.</b><ul class="w"><li>Mit „Einschalten“ gilt sie wieder' . ($it && json_encode(array_merge($it['data'], ['disabled' => false])) !== json_encode($builtin) ? ' – mit deiner Änderung' : '') . '.</li></ul></div>';
  }
  echo '<div class="fl-main">';
  if (!$isB) {
    $lockP = $live || !empty($it['published']);
    echo '<div class="fl-grid">' . pg_fl_field('Periode', $lockP
        ? '<input type="text" value="' . pg_h(pg_fl_periods()[$period]) . '" disabled><input type="hidden" name="period" value="' . pg_h($period) . '">'
        : '<select name="period" data-fl-in="period">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($k === $period ? ' selected' : '') . '>' . $l . '</option>', array_keys(pg_fl_periods()), pg_fl_periods())) . '</select>',
        $lockP ? 'Nach dem Veröffentlichen fest. Für eine andere Periode: „Duplizieren“.' : 'Täglich ' . pg_fl_reset_txt()['daily'] . ', wöchentlich ' . pg_fl_reset_txt()['weekly'] . '.', $e('period')) . '</div>';
  }
  echo '<div class="fl-season-note" data-fl-seasonnote' . ($period === 'season' ? '' : ' hidden') . '>' . pg_icon('alert') . '<span><b>Season-Challenges zählen ab Season-Beginn.</b> Kommt eine neue dazu, zählt sofort alles seit Season-Start – viele Spieler können sie dann schon erledigt haben. Lieber ein höheres Ziel wählen.</span></div>';
  echo '<h3 class="field-group">Text<span class="fg-hint">Kurz und klar, z. B. „Get 40 Headshots“ – höchstens 120 Zeichen. Immer ausfüllen, sonst zeigt das Spiel die Id.</span></h3>';
  echo pg_fl_trbar('text');
  echo '<div class="fl-lang2"><div class="fl-lang"><span class="fl-flag">EN</span>' . pg_fl_field('Text <span class="fl-cnt" data-fl-count="text" data-max="120"></span>', '<input type="text" name="text" value="' . pg_h($d['text']) . '" data-fl-in="text">', '', $e('text')) . '</div>'
     . '<div class="fl-lang"><span class="fl-flag de">DE</span>' . pg_fl_field('Text <span class="fl-cnt" data-fl-count="de_text" data-max="120"></span>', '<input type="text" name="de_text" value="' . pg_h($d['de_text']) . '" data-fl-in="de_text">', '', $e('de_text')) . '</div></div>';
  echo '<h3 class="field-group">Aufgabe</h3><div class="fl-grid">';
  $so = ''; foreach ($stats as $k => $l) $so .= '<option value="' . pg_h($k) . '"' . ($k === $d['stat'] ? ' selected' : '') . '>' . pg_h($l) . '  ·  ' . pg_h($k) . '</option>';
  if ($d['stat'] !== '' && !isset($stats[$d['stat']])) $so .= '<option value="' . pg_h($d['stat']) . '" selected>' . pg_h($d['stat']) . ' (nicht im Katalog)</option>';
  echo pg_fl_field('Was zählt?', '<select name="stat" data-fl-in="stat">' . $so . '</select>', 'Gezählt wird ' . pg_h(pg_fl_reset_txt()[$period]) . ' – für alle Challenges dieser Periode gemeinsam.', $e('stat'))
     . pg_fl_field('Ziel', '<input type="number" name="goal" min="1" max="1000000000" value="' . (int) $d['goal'] . '" data-fl-in="goal">', '1 bis 1.000.000.000', $e('goal'));
  $io = '<option value="">— Icon wählen —</option>'; $known = false;
  foreach (pg_fl_icon_opts($cat) as $grp => $ics) { $io .= '<optgroup label="' . pg_h($grp) . '">'; foreach ($ics as $k => $l) { $s = $k === $d['icon']; $known = $known || $s; $io .= '<option value="' . pg_h($k) . '"' . ($s ? ' selected' : '') . '>' . pg_h($l) . '</option>'; } $io .= '</optgroup>'; }
  $io .= '<option value="__other"' . (!$known && $d['icon'] !== '' ? ' selected' : '') . '>✎ Anderen Namen eintippen …</option>';
  echo pg_fl_field('Icon', '<span class="fl-pick" data-fl-pick><select name="icon" data-fl-in="icon">' . $io . '</select><input type="text" name="icon__id" value="' . pg_h(!$known ? $d['icon'] : '') . '" maxlength="64" placeholder="Icon-Name wie im Spiel"' . ($known || $d['icon'] === '' ? ' hidden' : '') . ' data-fl-other></span>',
       'Unbekannte Namen zeigt das Spiel als Totenkopf.', $e('icon'));
  echo '</div><h3 class="field-group">Belohnung</h3><div class="fl-grid">'
     . pg_fl_field('XP', '<input type="number" name="xp" min="0" max="1000000" value="' . (int) $d['xp'] . '" data-fl-in="xp">', '0 bis 1.000.000', $e('xp'))
     . pg_fl_field('Geld ($)', '<input type="number" name="cash" min="0" max="10000000" value="' . (int) $d['cash'] . '" data-fl-in="cash">', '0 bis 10.000.000', $e('cash'));
  foreach (pg_fl_reward_fields() as $k => [$list, $l]) echo pg_fl_field($l, pg_fl_select($k, $d[$k], pg_fl_cat_opts($cat, $list)), '', $e($k));
  echo '</div><h3 class="field-group">Zeitraum<span class="fg-hint">Außerhalb dieser Zeit ist die Challenge im Spiel nicht zu sehen. Ortszeit des Spielers.</span></h3><div class="fl-grid">'
     . pg_fl_field('Start', '<input type="datetime-local" name="start" value="' . pg_h($dt($d['start'])) . '">', 'Leer = sofort.', $e('start'))
     . pg_fl_field('Ende', '<input type="datetime-local" name="end" value="' . pg_h($dt($d['end'])) . '">', 'Leer = unbegrenzt.', $e('end'))
     . '</div></div>';
  // ---- Aktionen ----
  echo '<div class="fl-foot"><div class="fl-foot-l">'
     . '<button class="btn btn-primary" type="submit" name="do" value="publish">' . pg_icon('send') . ($live && !$off ? 'Änderungen veröffentlichen' : 'Veröffentlichen') . '</button>'
     . '<button class="btn" type="submit" name="do" value="draft">' . pg_icon('check') . 'Als Entwurf speichern</button></div><div class="fl-foot-r">';
  if ($isB) {
    echo ($off ? '<button class="btn btn-sm" type="submit" name="do" value="enable" formnovalidate>' . pg_icon('play') . 'Einschalten</button>'
               : '<button class="btn btn-sm" type="submit" name="do" value="disable" formnovalidate data-fl-confirm="Challenge ' . pg_h($id) . ' im Spiel abschalten?&#10;&#10;Sie verschwindet beim nächsten Abruf.">' . pg_icon('x') . 'Abschalten</button>')
       . ($it ? '<button class="btn btn-sm" type="submit" name="do" value="reset" formnovalidate data-fl-confirm="Alle Änderungen an ' . pg_h($id) . ' verwerfen?&#10;&#10;Im Spiel gilt dann wieder das Original.">' . pg_icon('undo') . 'Zurücksetzen</button>' : '')
       . '<button class="btn btn-sm" type="submit" name="do" value="duplicate" formnovalidate title="Als eigene Challenge kopieren – z. B. um sie in eine andere Periode zu verschieben">' . pg_icon('copy') . 'Als eigene kopieren</button>';
  } elseif (!$isNew) {
    echo '<button class="btn btn-sm" type="submit" name="do" value="duplicate" formnovalidate>' . pg_icon('copy') . 'Duplizieren</button>'
       . ($live ? '<button class="btn btn-sm" type="submit" name="do" value="withdraw" formnovalidate data-fl-confirm="Challenge aus dem Spiel zurückziehen?&#10;&#10;Sie verschwindet beim nächsten Abruf.">' . pg_icon('undo') . 'Zurückziehen</button>' : '')
       . '<button class="btn-danger btn-sm" type="submit" name="do" value="delete" formnovalidate data-fl-confirm="Challenge endgültig löschen?' . ($live ? '&#10;&#10;Sie wird dabei auch aus dem Spiel genommen.' : '') . '&#10;Die Id wird nie wieder vergeben.">' . pg_icon('trash') . 'Löschen</button>';
  }
  echo '</div></div></form>';
}

/* ---------------- Season ---------------- */
function pg_fl_view_season($store, $cat, $now, $fl){
  $s = $store['season'];
  $next = pg_fl_next_season($store);
  echo pg_fl_issues_box($fl);
  echo '<div class="fl-season">';
  $body = '<div class="fl-sid"><span class="fl-sid-k">Aktuelle Kennung</span><code class="fl-sid-v">' . pg_h($s['id'] !== '' ? $s['id'] : 'eingebaut') . '</code>'
        . '<span class="hint">' . ($s['id'] !== '' ? 'seit ' . pg_h(date('d.m.Y H:i', (int) $s['since'])) : 'Es gilt die Season, die im Spiel eingebaut ist.') . '</span></div>'
        . '<form method="post" action="index.php?action=fl" class="fl-sform"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="kind" value="season"><input type="hidden" name="do" value="name">'
        . '<div class="fl-grid">' . pg_fl_field('Season-Name (Englisch)', '<input type="text" name="name" maxlength="60" value="' . pg_h($s['name']) . '" placeholder="z. B. Season 2">', 'Steht im Spiel unter „THIS SEASON“. Höchstens 40 Zeichen.')
        . pg_fl_field('Season-Name (Deutsch)', '<input type="text" name="nameDe" maxlength="60" value="' . pg_h($s['nameDe']) . '" placeholder="z. B. Saison 2">', '') . '</div>'
        . '<div class="fl-foot"><div class="fl-foot-l"><button class="btn btn-primary btn-sm" type="submit">' . pg_icon('check') . 'Namen speichern &amp; veröffentlichen</button></div>'
        . '<span class="hint">Nur der Name ändert sich – der Fortschritt der Spieler bleibt.</span></div></form>';
  echo pg_gv_card('cal', 'Aktuelle Season', $body);
  $danger = '<p>Eine neue Season-Kennung startet für <b>alle Spieler</b> eine neue Season: <b>Season-Zähler und erledigte Season-Challenges beginnen bei 0.</b> '
          . 'Tägliche und wöchentliche Challenges sind nicht betroffen.</p>'
          . '<form method="post" action="index.php?action=fl" class="fl-sform" data-fl-season-new><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="kind" value="season"><input type="hidden" name="do" value="new">'
          . '<div class="fl-grid">' . pg_fl_field('Neue Kennung', '<input type="text" name="newId" value="' . pg_h($next) . '" maxlength="32" class="mono">', 'Vorschlag: ' . pg_h($next) . '. Einmal vergebene Kennungen nie wiederverwenden.')
          . pg_fl_field('Name der neuen Season (EN)', '<input type="text" name="name" maxlength="60" value="" placeholder="z. B. ' . pg_h(preg_match('/^s(\d+)$/i', $next, $mm) ? 'Season ' . $mm[1] : 'Season') . '">', '')
          . pg_fl_field('Name der neuen Season (DE)', '<input type="text" name="nameDe" maxlength="60" value="" placeholder="z. B. ' . pg_h(preg_match('/^s(\d+)$/i', $next, $mm) ? 'Saison ' . $mm[1] : 'Saison') . '">', '') . '</div>'
          . '<label class="fl-confirm"><input type="checkbox" name="confirm" value="1" required> Mir ist klar: Der Season-Fortschritt aller Spieler beginnt bei 0.</label>'
          . '<div class="fl-foot"><div class="fl-foot-l"><button class="btn-danger" type="submit" data-fl-confirm="Wirklich eine neue Season starten?&#10;&#10;Für ALLE Spieler beginnen Season-Zähler und erledigte Season-Challenges bei 0.">' . pg_icon('refresh') . 'Neue Season starten</button></div></div></form>';
  echo '<section class="ck-card g-card fl-danger"><div class="ck-card-h"><span class="ck-card-t">' . pg_icon('alert') . 'Neue Season starten</span></div><div class="g-card-b">' . $danger . '</div></section>';
  $hist = array_reverse($s['history']);
  $hb = $hist ? '<ul class="fl-hist">' . implode('', array_map(fn($x) => '<li><code>' . pg_h(($x['id'] ?? '') !== '' ? $x['id'] : 'eingebaut') . '</code><span>' . pg_h(trim(($x['name'] ?? '') . (($x['nameDe'] ?? '') !== '' ? ' / ' . $x['nameDe'] : ''))) . '</span><small>'
        . (!empty($x['from']) ? pg_h(date('d.m.Y', (int) $x['from'])) : '…') . ' – ' . pg_h(date('d.m.Y', (int) ($x['to'] ?? 0))) . '</small></li>', $hist)) . '</ul>' : '<p class="hint">Noch keine Season-Wechsel über die Website.</p>';
  if ($s['id'] !== '') $hb .= '<details class="fl-adv"><summary>Zurück zur eingebauten Season</summary><p class="hint">Auch das zählt als Wechsel: Der Season-Fortschritt aller Spieler beginnt wieder bei 0.</p>'
     . '<form method="post" action="index.php?action=fl"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="kind" value="season"><input type="hidden" name="do" value="builtin">'
     . '<label class="fl-confirm"><input type="checkbox" name="confirm" value="1" required> Mir ist klar: Der Season-Fortschritt aller Spieler beginnt bei 0.</label>'
     . '<button class="btn-danger btn-sm" type="submit" data-fl-confirm="Zur eingebauten Season zurückkehren?&#10;&#10;Der Season-Fortschritt aller Spieler beginnt bei 0.">' . pg_icon('undo') . 'Zur eingebauten Season</button></form></details>';
  echo pg_gv_card('clock', 'Verlauf', $hb);
  echo '</div>';
}

/* ---------------- Katalog & Schnittstelle ---------------- */
function pg_fl_view_setup($store, $cat, $now, $fl){
  echo pg_fl_issues_box($fl);
  echo '<div class="g-grid2 fl-setup">';
  $src = ['upload' => ['hochgeladen', 'st-rel'], 'default' => ['mitgeliefert', 'st-ann'], 'none' => ['fehlt', 'st-dev']][$cat['_src']];
  $rows = [['Titel', count($cat['titles'])], ['Visitenkarten', count($cat['cards'])], ['Tarnmuster', count($cat['camos'])], ['Uniformen', count($cat['uniforms'])],
           ['Fahrzeug-Tarnungen', count($cat['vehicleCamos'])], ['Waffen', count($cat['weapons'])], ['Aufsätze', count($cat['attachments'])],
           ['Zählarten', count($cat['challengeStats'])], ['Icons', count($cat['challengeIcons'])], ['Eingebaute Challenges', count($cat['challenges'])]];
  $b = '<div class="fl-catmeta"><span class="chip ' . $src[1] . '"><i></i>' . $src[0] . '</span>'
     . ($cat['version'] !== '' ? '<span>Version <b>' . pg_h($cat['version']) . '</b></span>' : '')
     . ($cat['made'] !== '' && ($t = strtotime($cat['made'])) ? '<span>erstellt ' . pg_h(date('d.m.Y H:i', $t)) . '</span>' : '') . '</div>'
     . '<dl class="fl-dl">' . implode('', array_map(fn($r) => '<dt>' . $r[0] . '</dt><dd>' . $r[1] . '</dd>', $rows)) . '</dl>'
     . '<form method="post" action="index.php?action=fl" enctype="multipart/form-data" class="fl-upload"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '">'
     . '<input type="hidden" name="kind" value="catalog"><input type="hidden" name="do" value="upload">'
     . '<label class="fl-file"><input type="file" name="catalog" accept=".json,application/json" required><span>' . pg_icon('upload') . 'catalog.json wählen …</span></label>'
     . '<button class="btn btn-primary btn-sm" type="submit">' . pg_icon('upload') . 'Hochladen</button></form>'
     . '<p class="hint">Aus dem FRONTLINERS-Dashboard in Unreal: Seite <b>INBOX</b> → <b>EXPORT FOR THE WEBSITE</b> → <code>Saved/Online/catalog.json</code>. Nach jedem Spiel-Update neu hochladen – er liefert die Auswahllisten.</p>'
     . ($cat['_src'] === 'upload' ? '<form method="post" action="index.php?action=fl"><input type="hidden" name="csrf" value="' . pg_h(pg_csrf()) . '"><input type="hidden" name="kind" value="catalog"><input type="hidden" name="do" value="default">'
       . '<button class="btn btn-sm" type="submit" data-fl-confirm="Hochgeladenen Katalog entfernen und den mitgelieferten verwenden?">' . pg_icon('undo') . 'Mitgelieferten Katalog verwenden</button></form>' : '');
  echo pg_gv_card('book', 'Katalog des Spiels', $b);

  $file = function ($label, $path, $url, $pub) {
    $ok = is_file($path);
    $j = $ok ? json_decode((string) file_get_contents($path), true) : null;
    $n = is_array($j) ? count($j[$label === 'news.json' ? 'messages' : 'challenges'] ?? []) : 0;
    return '<li><span class="fl-fn"><code>' . $label . '</code>' . ($ok ? '<span class="chip st-rel"><i></i>online</span>' : '<span class="chip st-ann"><i></i>noch nicht veröffentlicht</span>') . '</span>'
         . '<span class="fl-fd">' . ($ok ? $n . ' Einträge · ' . max(1, round(filesize($path) / 1024)) . ' KB von 256 KB'
           . (!empty($pub['at']) ? ' · zuletzt ' . pg_h(date('d.m.Y H:i', (int) $pub['at'])) . (!empty($pub['by']) ? ' von ' . pg_h($pub['by']) : '') : '') : 'Das Spiel behält bis dahin seinen letzten Stand.') . '</span>'
         . '<a class="btn btn-sm" href="' . pg_h($url) . '" target="_blank" rel="noopener">' . pg_icon('ext') . 'Ansehen</a></li>';
  };
  $host = preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'planigames.com'));
  $i = '<ul class="fl-files">' . $file('news.json', PG_FL_NEWS, '../frontliners/news.json', $store['pub']['news'] ?? []) . $file('challenges.json', PG_FL_CHAL, '../frontliners/challenges.json', $store['pub']['challenges'] ?? []) . '</ul>'
     . '<p class="hint">Fest im Spiel: <code>https://planigames.com/frontliners/news.json</code> und <code>…/challenges.json</code>' . ($host !== 'planigames.com' && $host !== 'www.planigames.com' ? ' (hier gerade: ' . pg_h($host) . ')' : '') . '. '
     . 'Das Spiel holt beide beim Start und alle 10 Minuten. Fehlt eine Datei oder ist sie kaputt, gilt im Spiel einfach der letzte Stand – zum Leeren wird deshalb eine leere Liste geschrieben (alles zurückziehen).</p>';
  echo pg_gv_card('server', 'Schnittstelle zum Spiel', $i);

  $t = '<ol class="fl-steps"><li>Veröffentlichen und die Datei oben mit „Ansehen“ öffnen – sie muss die erwarteten Einträge zeigen.</li>'
     . '<li>Im Spiel: neu starten oder 10 Minuten warten.</li>'
     . '<li>Spiel-Log: <code>%LOCALAPPDATA%\FRONTLINERS\Saved\Logs\FRONTLINERS.log</code> – dort stehen Zeilen wie<br>'
     . '<code>WCNews: 1 online messages read, 4 in the inbox now</code><br><code>WCChallenges: 4 online challenges read (2 / 1 / 1), 1 rows switched off, 2 left out, season \'s2\' (SEASON 2)</code><br>'
     . 'Weggelassene Einträge mit Grund: <code>WCChallenges: &lt;id&gt; left out - period …, stat …, goal …</code></li></ol>'
     . '<p class="hint">Wichtig: Erst das nächste Spiel-Update liest Challenges und deutsche Texte von der Website (und behebt das Lesen der Adresse). Ab dann braucht es für Nachrichten und Challenges kein Update mehr.</p>';
  echo pg_gv_card('help', 'So testest du', $t);
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
  echo pg_gv_card('shield', 'Zugriff & Sicherheit', '<ul class="fl-steps">'
     . ($https ? '<li>Verbindung: <b>HTTPS</b> ✓</li>' : '<li><b>Achtung: Diese Seite läuft gerade ohne HTTPS.</b> Bitte den Admin nur über https:// öffnen (bei All-Inkl: SSL für die Domain aktivieren).</li>')
     . '<li>Nur <b>Inhaber</b> sehen und ändern diesen Bereich – wer hier schreibt, kann allen Spielern Geschenke machen.</li>'
     . '<li>Jede Aktion steht im Protokoll (System → Protokoll).</li>'
     . '<li>In die öffentlichen Dateien kommt nur, was das Spiel braucht – Entwürfe und Notizen bleiben im geschützten Admin-Speicher.</li>'
     . '<li>Das Spiel nimmt nur Ids, die es kennt, und kappt alle Zahlen (Nachrichten bis $1.000.000 / 1.000.000 XP, Challenges bis $10.000.000 / 1.000.000 XP).</li></ul>');
  echo '</div>';
}
