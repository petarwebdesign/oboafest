<?php
/* Oboa Fest — every page has its own address (/masterclass/, /archive/ …).
   .htaccess sends those addresses here; this file returns index.html with the right
   title, description and link for that page, so Google and link previews show the page itself.
   The app in index.html then opens the page from the address. */
const CANON = 'https://oboafest.com/';
$P = [
  'home'        => ['Oboa Fest — međunarodni festival oboe u Beogradu', 'Oboa Fest — međunarodni festival oboe u Beogradu od 2018. Masterklas sa vodećim oboistima Evrope, besplatni koncerti u Sali Beogradske filharmonije i arhiva devet izdanja.'],
  'about'       => ['O festivalu — Oboa Fest', 'Kako je nastao Oboa Fest, ko ga organizuje i zašto su svi koncerti besplatni. International oboe festival in Belgrade since 2018.'],
  'program'     => ['Program 2027 — Oboa Fest', 'Program 10. Oboa Festa, 28. jun – 1. jul 2027, Sala Beogradske filharmonije: koncerti, masterklas, radionice i izložbe. Ulaz na sve koncerte je besplatan.'],
  'archive'     => ['Arhiva — Oboa Fest', 'Sva izdanja Oboa Festa od 2018: mentori, programi, plakati, nagrade, fotografije i tekstovi iz medija.'],
  'award'       => ['Nagrada „Ljubiša Petruševski“ — Oboa Fest', 'Nagrada za najperspektivnijeg mladog oboistu masterklasa, nazvana po solo oboisti Beogradske filharmonije i profesoru FMU. Dobitnici od 2022.'],
  'mentors'     => ['Mentori — Oboa Fest', 'Gostujući mentori Oboa Festa: solo oboisti vodećih evropskih i američkih orkestara i profesori konzervatorijuma.'],
  'gallery'     => ['Galerija — Oboa Fest', 'Fotografije sa koncerata, masterklasa i radionica pravljenja piskova Oboa Festa.'],
  'privacy'     => ['Privatnost — Oboa Fest', 'Kako Oboa Fest čuva podatke iz prijava i poruka. Sajt ne koristi kolačiće za praćenje.'],
  'belgrade'    => ['Boravak u Beogradu — Oboa Fest', 'Kako stići do Sale Beogradske filharmonije, gde odsesti i šta videti u Beogradu tokom Oboa Festa.'],
  'press'       => ['Mediji — Oboa Fest', 'Tekstovi, TV i radio prilozi o Oboa Festu po godinama.'],
  'presskit'    => ['Materijali za novinare — Oboa Fest', 'Osnovne činjenice, gotovi tekstovi za objavu, logo i plakati Oboa Festa za preuzimanje.'],
  'reviews'     => ['Utisci — Oboa Fest', 'Utisci polaznika, mentora i publike Oboa Festa.'],
  'masterclass' => ['Masterklas 2027 — prijave — Oboa Fest', 'Prijavi se za masterklas Oboa Fest 10 sa Philippeom Tondreom (Philadelphia Orchestra): 10 mesta za aktivne polaznike, 2 časa sa mentorom, završni koncert, Beograd, 28. jun – 1. jul 2027.'],
  'donate'      => ['Doniraj — Oboa Fest', 'Podrži Oboa Fest uplatom na račun ili IPS QR kodom. Koncerti su besplatni zahvaljujući donatorima i partnerima.'],
  'partners'    => ['Sponzori i prijatelji — Oboa Fest', 'Institucije, proizvođači instrumenata i prijatelji koji podržavaju Oboa Fest.'],
  'contact'     => ['Kontakt — Oboa Fest', 'Piši Oboa Festu: masterklas, koncerti, mediji, saradnja. Česta pitanja o festivalu i prijavama.'],
];
$p = $_GET['p'] ?? 'home';
if (!isset($P[$p])) { header('Location: /', true, 301); exit; }
[$title, $desc] = $P[$p];
$url = CANON . ($p === 'home' ? '' : $p . '/');
$html = @file_get_contents(__DIR__ . '/index.html');
if ($html === false) { http_response_code(500); exit('index.html missing'); }
$e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$rep = [
  '/<title>[^<]*<\/title>/' => '<title>' . $e($title) . '</title>',
  '/<meta name="description" content="[^"]*">/' => '<meta name="description" content="' . $e($desc) . '">',
  '/<link rel="canonical" href="[^"]*">/' => '<link rel="canonical" href="' . $e($url) . '">',
  '/<meta property="og:title" content="[^"]*">/' => '<meta property="og:title" content="' . $e($title) . '">',
  '/<meta property="og:description" content="[^"]*">/' => '<meta property="og:description" content="' . $e($desc) . '">',
  '/<meta property="og:url" content="[^"]*">/' => '<meta property="og:url" content="' . $e($url) . '">',
];
foreach ($rep as $re => $to) $html = preg_replace($re, str_replace(['\\', '$'], ['\\\\', '\\$'], $to), $html, 1);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
echo $html;
