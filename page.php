<?php
/* Oboa Fest — every page has its own address (/masterclass/, /archive/ …).
   .htaccess sends those addresses here; this file returns index.html with the right
   title, description and link for that page, so Google and link previews show the page itself.
   The app in index.html then opens the page from the address. */
const CANON = 'https://oboafest.com/';
$P = [
  'home'        => ['Oboa Fest — zvanična stranica | Festival oboe Beograd', 'Zvanična stranica Oboa Festa, međunarodnog festivala oboe u Beogradu. Masterklas sa vodećim oboistima i besplatni koncerti, 28. jun – 1. jul 2027.'],
  'about'       => ['O festivalu — Oboa Fest, festival oboe u Beogradu', 'Oboa Fest je međunarodni festival oboe u Beogradu od 2018: kako je nastao, ko ga organizuje i zašto su svi koncerti besplatni.'],
  'program'     => ['Program 2027 — Oboa Fest 10, Beograd', 'Program 10. Oboa Festa, 28. jun – 1. jul 2027, Sala Beogradske filharmonije: koncerti, masterklas, radionica piskova i izložba instrumenata.'],
  'archive'     => ['Arhiva izdanja 2018–2026 — Oboa Fest', 'Svih devet izdanja Oboa Festa: mentori, programi, plakati, nagrade, fotografije i tekstovi iz medija, od 2018. do 2026.'],
  'award'       => ['Nagrada „Ljubiša Petruševski“ — Oboa Fest', 'Nagrada Oboa Festa za najboljeg mladog oboistu masterklasa: solistički resital u Sali Beogradske filharmonije. Dobitnici od 2022.'],
  'mentors'     => ['Mentori masterklasa — Oboa Fest', 'Gostujući mentori Oboa Festa: solo oboisti vodećih orkestara Evrope i Amerike i profesori konzervatorijuma, od 2018. do danas.'],
  'gallery'     => ['Galerija fotografija — Oboa Fest', 'Fotografije sa Oboa Festa po godinama: koncerti, masterklasi, radionice pravljenja piskova i popravka instrumenata.'],
  'privacy'     => ['Zaštita podataka — Oboa Fest', 'Kako Oboa Fest čuva podatke iz prijava i poruka, koje kolačiće koristi i kako možeš da ih isključiš.'],
  'belgrade'    => ['Boravak u Beogradu — Oboa Fest', 'Kako stići do Sale Beogradske filharmonije, gde odsesti i šta videti u Beogradu tokom Oboa Festa. Vodič za polaznike i goste.'],
  'press'       => ['Mediji o festivalu — Oboa Fest', 'Tekstovi, TV i radio prilozi o Oboa Festu po godinama, od prvog izdanja 2018. do danas.'],
  'presskit'    => ['Materijali za novinare — Oboa Fest', 'Press kit Oboa Festa: osnovne činjenice, gotovi tekstovi za objavu, logo i plakati za preuzimanje.'],
  'reviews'     => ['Utisci polaznika i publike — Oboa Fest', 'Šta kažu polaznici, mentori i publika Oboa Festa. Ostavi i svoj utisak o festivalu oboe u Beogradu.'],
  'masterclass' => ['Masterklas za obou 2027 — prijave | Oboa Fest', 'Prijavi se za masterklas Oboa Fest 10 sa Filipom Tondrom (Filadelfijski orkestar): 10 mesta, 2 časa, radionica piskova. Beograd, 28. jun – 1. jul 2027.'],
  'donate'      => ['Doniraj — podrži Oboa Fest', 'Podrži Oboa Fest uplatom na račun ili IPS QR kodom. Donacije pokrivaju mentore, salu i radionice, da koncerti ostanu besplatni.'],
  'partners'    => ['Sponzori i partneri — Oboa Fest', 'Institucije, proizvođači instrumenata i prijatelji koji podržavaju Oboa Fest: Beogradska filharmonija, SOKOJ, Marigaux i drugi.'],
  'contact'     => ['Kontakt — Oboa Fest', 'Piši Oboa Festu: masterklas, koncerti, mediji i saradnja. Odgovori na česta pitanja o festivalu i prijavama.'],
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
