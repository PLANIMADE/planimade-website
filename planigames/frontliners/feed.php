<?php
/**
 * FRONTLINERS – liefert news.json / challenges.json fürs Spiel aus.
 * Öffentlich und ohne Anmeldung (das Spiel holt die Dateien beim Start und alle 10 Minuten per HTTPS GET).
 * Geschrieben werden die Dateien nur vom Admin (Spielbetrieb → FRONTLINERS) – immer als Ganzes und atomar.
 * Noch nie veröffentlicht → 404: Das Spiel behält dann einfach seinen letzten Stand.
 */
$files = ['news' => 'frontliners-news.json', 'challenges' => 'frontliners-challenges.json'];
$f = (string) ($_GET['f'] ?? '');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache, max-age=0, must-revalidate');
header('Content-Type: application/json; charset=utf-8');
if (!isset($files[$f])) { http_response_code(404); exit('{"error":"not found"}'); }
$path = __DIR__ . '/../data/' . $files[$f];
clearstatcache(true, $path);
if (!is_file($path)) { http_response_code(404); exit('{"error":"not published yet"}'); }
$body = file_get_contents($path);
if ($body === false) { http_response_code(503); exit('{"error":"unavailable"}'); }
$etag = '"' . substr(md5($body), 0, 20) . '"';
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', (int) filemtime($path)) . ' GMT');
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
header('Content-Length: ' . strlen($body));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
echo $body;
