<?php
/* Oboa Fest — public festival schedule, read from the team app (tim.oboafest.com).
   The team app has no CORS for this site, so the server fetches it and caches it for 5 minutes.
   GET forms/schedule.php?lang=sr|en  →  {"fest":{...},"events":[...]}  */

const TIM_API   = 'https://tim.oboafest.com/api.php?a=public';
const CACHE_TTL = 300;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=120');
$lang  = (($_GET['lang'] ?? 'sr') === 'en') ? 'en' : 'sr';
$dir   = __DIR__ . '/data';
$cache = $dir . '/schedule-' . $lang . '.json';

if (is_file($cache) && time() - filemtime($cache) < CACHE_TTL) { readfile($cache); exit; }

function fetch_url(string $url): ?string {
  if (function_exists('curl_init')) {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
      CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'OboaFest-site/1.0']);
    $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
    return ($r !== false && $code === 200) ? $r : null;
  }
  if (ini_get('allow_url_fopen')) {
    $r = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 8]]));
    return $r === false ? null : $r;
  }
  return null;
}

$raw  = fetch_url(TIM_API . ($lang === 'en' ? '&lang=en' : ''));
$data = $raw ? json_decode($raw, true) : null;
if (is_array($data) && isset($data['events']) && is_array($data['events'])) {
  // Keep only public fields.
  $out = ['fest' => array_intersect_key($data['fest'] ?? [], array_flip(['start','end','name','short','venue'])), 'events' => []];
  foreach ($data['events'] as $e) {
    $out['events'][] = array_intersect_key((array) $e, array_flip(['title','person','starts_at','ends_at','location']));
  }
  $json = json_encode($out, JSON_UNESCAPED_UNICODE);
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  @file_put_contents($cache, $json, LOCK_EX);
  echo $json; exit;
}
if (is_file($cache)) { readfile($cache); exit; }   // team app unreachable: serve the last good copy
http_response_code(502);
echo '{"events":[],"error":"unavailable"}';
