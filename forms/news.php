<?php
/* Oboa Fest — the two newsletter emails ("applications are open", "the festival begins").
   Texts can be changed in admin (Novosti); changes are kept in the settings table. */

function news_defaults(): array {
  return [
    'open' => [
      'name' => 'Prijave su otvorene',
      'url'  => 'masterclass/',
      'sr' => ['subject' => 'Prijave za masterklas Oboa Fest 10 su otvorene',
               'title'   => 'Prijave su otvorene',
               'body'    => "Otvorene su prijave za masterklas desetog Oboa Festa, od 28. juna do 1. jula 2027. u Sali Beogradske filharmonije. Gostujući mentor je Philippe Tondre.\n\nBroj mesta je ograničen. Prijava traje nekoliko minuta, a odgovor stiže na tvoj imejl.",
               'button'  => 'Prijavi se za masterklas'],
      'en' => ['subject' => 'Applications for the Oboa Fest 10 masterclass are open',
               'title'   => 'Applications are open',
               'body'    => "Applications are open for the masterclass of the tenth Oboa Fest, 28 June – 1 July 2027 at the Belgrade Philharmonic Hall. The guest mentor is Philippe Tondre.\n\nPlaces are limited. Applying takes a few minutes, and the answer comes to your email.",
               'button'  => 'Apply for the masterclass'],
    ],
    'fest' => [
      'name' => 'Festival počinje',
      'url'  => 'program/',
      'sr' => ['subject' => 'Oboa Fest 10 počinje 28. juna',
               'title'   => 'Vidimo se na festivalu',
               'body'    => "Deseti Oboa Fest počinje 28. juna u Sali Beogradske filharmonije, Studentski trg 11. Ulaz na koncerte je slobodan.\n\nU programu su koncerti, masterklas sa Philippeom Tondreom, radionica pravljenja piskova i izložba instrumenata. Ceo raspored je na sajtu, a koncerte možeš da dodaš u svoj kalendar.",
               'button'  => 'Pogledaj program'],
      'en' => ['subject' => 'Oboa Fest 10 begins on 28 June',
               'title'   => 'See you at the festival',
               'body'    => "The tenth Oboa Fest begins on 28 June at the Belgrade Philharmonic Hall, Studentski trg 11. Admission to the concerts is free.\n\nThe programme has concerts, a masterclass with Philippe Tondre, a reed-making workshop and an instrument exhibition. The full schedule is on the website, and you can add the concerts to your calendar.",
               'button'  => 'See the programme'],
    ],
  ];
}

/** Texts of one email in one language: saved version from admin, otherwise the default. */
function news_text(string $c, string $l): array {
  $d = news_defaults()[$c][$l];
  $saved = json_decode(setting("news_{$c}_{$l}"), true);
  return is_array($saved) ? array_merge($d, array_intersect_key($saved, $d)) : $d;
}

/** Builds one email: [subject, plain text, html]. $token makes the personal unsubscribe link. */
function news_build(string $c, string $l, string $token): array {
  $t = news_text($c, $l);
  $url = SITE_URL . news_defaults()[$c]['url'];
  $unsub = SITE_URL . 'forms/unsub.php?t=' . rawurlencode($token);
  $paras = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', str_replace("\r", '', $t['body'])))));
  $why = $l === 'sr' ? 'Primaš ovaj mejl jer si se prijavio/la na novosti Oboa Festa na sajtu.' : 'You receive this email because you signed up for Oboa Fest news on the website.';
  $out = $l === 'sr' ? 'Odjavi se' : 'Unsubscribe';
  $html = email_layout($paras[0] ?? $t['title'],
    email_h1($t['title'])
    . implode('', array_map(fn($p) => email_p(nl2br(e_h($p))), $paras))
    . ($t['button'] !== '' ? email_button($url, $t['button']) : '')
    . email_p(e_h($why) . ' <a href="' . e_h($unsub) . '" style="color:' . E_MUTED . ';">' . e_h($out) . '</a>', true), $l);
  $txt = $t['title'] . "\n\n" . implode("\n\n", $paras) . "\n\n" . ($t['button'] !== '' ? $t['button'] . ': ' . $url . "\n\n" : '') . $why . "\n" . $out . ': ' . $unsub . "\n";
  return [$t['subject'], $txt, $html];
}

/** Extra headers so mail apps show their own "Unsubscribe" button. */
function news_headers(string $token): string {
  global $TO;
  return 'List-Unsubscribe: <' . SITE_URL . 'forms/unsub.php?t=' . rawurlencode($token) . '>, <mailto:' . $TO['newsletter'] . "?subject=unsubscribe>\r\n"
       . 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
}
