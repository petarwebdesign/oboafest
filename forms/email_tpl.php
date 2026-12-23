<?php
/* Oboa Fest — HTML email templates.
   Table layout with inline styles, so it looks the same in Gmail, Outlook and Apple Mail.
   Every email also has a plain-text version (see send_mail). */

function e_h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

const E_INK = '#111111'; const E_MUTED = '#6B6B6B'; const E_LINE = '#E6E6E6';
const E_BG = '#F4F4F4'; const E_ACCENT = '#D1431A'; const E_SOFT = '#FAFAFA';
const E_FONT = "'DM Sans',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

/** Full email: header with logo, white card with $content, small footer. */
function email_layout(string $preheader, string $content, string $lang = 'sr'): string {
  $site = defined('SITE_URL') ? SITE_URL : 'https://oboafest.com/';
  $logo = $site . 'img/logo.png';
  $foot = $lang === 'sr'
    ? 'Oboa Fest · Međunarodni festival oboe · Sala Beogradske filharmonije, Studentski trg 11, Beograd'
    : 'Oboa Fest · International oboe festival · Belgrade Philharmonic Hall, Studentski trg 11, Belgrade';
  return '<!DOCTYPE html><html lang="' . e_h($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>Oboa Fest</title></head>'
    . '<body style="margin:0;padding:0;background:' . E_BG . ';">'
    . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">' . e_h($preheader) . '</div>'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . E_BG . ';"><tr><td align="center" style="padding:32px 16px;">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">'
    // header
    . '<tr><td style="padding:0 4px 20px 4px;"><a href="' . e_h($site) . '" style="text-decoration:none;">'
    . '<img src="' . e_h($logo) . '" width="40" height="48" alt="Oboa Fest" style="display:block;border:0;width:40px;height:48px;"></a></td></tr>'
    // card
    . '<tr><td style="background:#FFFFFF;border:1px solid ' . E_LINE . ';border-radius:16px;padding:36px 32px;font-family:' . E_FONT . ';color:' . E_INK . ';font-size:16px;line-height:1.6;">'
    . $content
    . '</td></tr>'
    // footer
    . '<tr><td style="padding:20px 4px 0 4px;font-family:' . E_FONT . ';font-size:12px;line-height:1.6;color:' . E_MUTED . ';">'
    . e_h($foot) . '<br><a href="' . e_h($site) . '" style="color:' . E_MUTED . ';">' . e_h(preg_replace('#^https?://|/$#', '', $site)) . '</a>'
    . '</td></tr>'
    . '</table></td></tr></table></body></html>';
}

function email_h1(string $t): string {
  return '<h1 style="margin:0 0 12px 0;font-size:26px;line-height:1.2;font-weight:700;letter-spacing:-0.02em;color:' . E_INK . ';">' . e_h($t) . '</h1>';
}
function email_p(string $html, bool $muted = false): string {
  return '<p style="margin:0 0 16px 0;' . ($muted ? 'color:' . E_MUTED . ';font-size:14px;' : '') . '">' . $html . '</p>';
}
function email_button(string $url, string $label): string {
  return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 24px 0;"><tr>'
    . '<td style="border-radius:999px;background:' . E_ACCENT . ';">'
    . '<a href="' . e_h($url) . '" style="display:inline-block;padding:14px 26px;font-family:' . E_FONT . ';font-size:15px;font-weight:700;color:#FFFFFF;text-decoration:none;border-radius:999px;">' . e_h($label) . '</a>'
    . '</td></tr></table>';
}
/** Big application code in a soft box. */
function email_code(string $label, string $code): string {
  return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 24px 0;"><tr>'
    . '<td style="background:' . E_SOFT . ';border:1px solid ' . E_LINE . ';border-radius:12px;padding:18px 20px;">'
    . '<div style="font-size:12px;color:' . E_MUTED . ';text-transform:uppercase;letter-spacing:0.08em;">' . e_h($label) . '</div>'
    . '<div style="font-size:32px;font-weight:700;letter-spacing:0.18em;color:' . E_INK . ';font-family:' . E_FONT . ';">' . e_h($code) . '</div>'
    . '</td></tr></table>';
}
/** Label / value rows, e.g. the fields of a form. */
function email_rows(array $rows): string {
  $out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 24px 0;border-top:1px solid ' . E_LINE . ';">';
  foreach ($rows as $k => $v) {
    if ($v === '' || $v === null) continue;
    $out .= '<tr><td valign="top" style="padding:10px 12px 10px 0;border-bottom:1px solid ' . E_LINE . ';font-size:13px;color:' . E_MUTED . ';width:34%;">' . e_h($k) . '</td>'
          . '<td valign="top" style="padding:10px 0;border-bottom:1px solid ' . E_LINE . ';font-size:15px;color:' . E_INK . ';white-space:pre-wrap;">' . nl2br(e_h($v)) . '</td></tr>';
  }
  return $out . '</table>';
}

/** Status line in a soft box (smaller than the code, no letter spacing). */
function email_status(string $label, string $value): string {
  return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 20px 0;"><tr>'
    . '<td style="background:' . E_SOFT . ';border:1px solid ' . E_LINE . ';border-left:4px solid ' . E_ACCENT . ';border-radius:12px;padding:16px 20px;">'
    . '<div style="font-size:12px;color:' . E_MUTED . ';text-transform:uppercase;letter-spacing:0.08em;">' . e_h($label) . '</div>'
    . '<div style="font-size:20px;font-weight:700;line-height:1.35;color:' . E_INK . ';font-family:' . E_FONT . ';">' . e_h($value) . '</div>'
    . '</td></tr></table>';
}
