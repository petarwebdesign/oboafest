<?php
/* Sends email with PHP mail() when the host allows it, otherwise through SMTP
   (settings SMTP_* in config.php). Returns true/false, never throws. */

function send_mail(string $to, string $subject, string $body, string $replyTo = '', string $html = '', string $extra = ''): bool {
  global $FROM;
  $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
  $hdr  = "From: Oboa Fest <$FROM>\r\n" . ($replyTo ? "Reply-To: $replyTo\r\n" : '') . ($extra !== '' ? rtrim(preg_replace('/[\r\n]+(?![A-Za-z-]+:)/', ' ', $extra)) . "\r\n" : '') . "MIME-Version: 1.0\r\n";
  if ($html !== '') {
    // Plain text + HTML in one message; mail apps show the HTML, others the text.
    $b = 'of-' . bin2hex(random_bytes(8));
    $hdr .= "Content-Type: multipart/alternative; boundary=\"$b\"";
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body))
          . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
          . "--$b--\r\n";
  } else {
    $hdr .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
  }
  if (defined('SMTP_HOST') && SMTP_HOST !== '') {
    try { return smtp_send($to, $subj, $body, $hdr); } catch (Throwable $e) { if (function_exists('flog')) flog('smtp: ' . $e->getMessage()); return false; }
  }
  if (function_exists('mail')) return @mail($to, $subj, $body, $hdr);
  if (function_exists('flog')) flog('no mail(): set SMTP_* in config.php to send email');
  return false;
}

function smtp_send(string $to, string $subj, string $body, string $hdr): bool {
  global $FROM;
  $port  = (int) SMTP_PORT;
  // Same server: 'localhost' talks to the local mail server directly, no TLS needed.
  $local = in_array(strtolower(SMTP_HOST), ['localhost', '127.0.0.1'], true);
  $host  = ($port === 465 && !$local ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . $port;
  $ctx  = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
  $s = @stream_socket_client($host, $errno, $err, 15, STREAM_CLIENT_CONNECT, $ctx);
  if (!$s) throw new RuntimeException("connect $host: $err");
  stream_set_timeout($s, 15);
  $read = function () use ($s) { $r = ''; while (($l = fgets($s, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $r; };
  $cmd  = function ($c, $ok, $label = null) use ($s, $read) { if ($c !== null) fwrite($s, $c . "\r\n"); $r = $read();
    // Never put the command itself in an error for login steps: it carries the user name / password.
    if (!in_array((int) substr($r, 0, 3), (array) $ok, true)) throw new RuntimeException(trim(($label ?? ($c ? explode(' ', $c)[0] : '')) . ' ' . $r)); return $r; };
  $me = $_SERVER['SERVER_NAME'] ?? 'localhost';
  $cmd(null, 220);
  $cmd("EHLO $me", 250);
  if ($port !== 465 && !$local) {
    $cmd('STARTTLS', 220);
    if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('STARTTLS failed');
    $cmd("EHLO $me", 250);
  }
  $cmd('AUTH LOGIN', 334);
  $cmd(base64_encode(SMTP_USER), 334, 'AUTH user');
  $cmd(base64_encode(SMTP_PASS), 235, 'AUTH password');
  $cmd("MAIL FROM:<$FROM>", 250);
  $cmd("RCPT TO:<$to>", [250, 251]);
  $cmd('DATA', 354);
  $dom = substr(strrchr($FROM, '@'), 1) ?: 'localhost';
  $mid = '<' . bin2hex(random_bytes(12)) . '@' . $dom . '>';
  $msg = "To: <$to>\r\nSubject: $subj\r\nDate: " . date('r') . "\r\nMessage-ID: $mid\r\n$hdr\r\n\r\n"
       . preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $body));
  $cmd($msg . "\r\n.", 250, 'DATA end');
  $cmd('QUIT', 221);
  fclose($s);
  return true;
}
