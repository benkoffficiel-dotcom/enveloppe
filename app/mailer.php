<?php
declare(strict_types=1);

/**
 * Envoi d'e-mails HTML. Pilotes : smtp (Hostinger), mail (fonction PHP), log (tests).
 */
function send_mail(string $to, string $subject, string $html, array $attachments = []): bool
{
    $driver = config('mail.driver', 'mail');
    $from = config('mail.from', 'noreply@localhost');
    $fromName = config('mail.from_name', 'Mes enveloppes');
    $message = build_mime($from, $fromName, $to, $subject, $html, $attachments);

    if ($driver === 'log') {
        log_line('mail.log', "À: $to | Sujet: $subject\n" . strip_tags(str_replace(['<br>', '</p>', '</tr>'], "\n", $html)));
        return true;
    }
    try {
        if ($driver === 'smtp') {
            smtp_send($from, $to, $message);
            return true;
        }
        [$headers, $body] = explode("\r\n\r\n", $message, 2);
        $headers = preg_replace('/^(To|Subject): .*\r\n/m', '', $headers);
        return mail($to, mime_header($subject), $body, $headers);
    } catch (Throwable $e) {
        log_line('mail.log', "ÉCHEC vers $to : " . $e->getMessage());
        return false;
    }
}

function mime_header(string $s): string
{
    return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

function build_mime(string $from, string $fromName, string $to, string $subject, string $html, array $attachments): string
{
    $boundary = 'b' . bin2hex(random_bytes(8));
    $alt = 'a' . bin2hex(random_bytes(8));
    $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
    $h = [
        'Date: ' . date('r'),
        'From: ' . mime_header($fromName) . " <$from>",
        "To: <$to>",
        'Subject: ' . mime_header($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . "@$domain>",
        'MIME-Version: 1.0',
        "Content-Type: multipart/mixed; boundary=\"$boundary\"",
    ];
    $text = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/tr|\/h\d|\/li)>/i', "\n", $html)), ENT_QUOTES, 'UTF-8');
    $body = "--$boundary\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n";
    $body .= "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
    $body .= "--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
    $body .= "--$alt--\r\n";
    foreach ($attachments as $a) {
        $body .= "--$boundary\r\nContent-Type: {$a['type']}; name=\"{$a['name']}\"\r\nContent-Transfer-Encoding: base64\r\n"
            . "Content-Disposition: attachment; filename=\"{$a['name']}\"\r\n\r\n" . chunk_split(base64_encode($a['data']));
    }
    $body .= "--$boundary--\r\n";
    return implode("\r\n", $h) . "\r\n\r\n" . $body;
}

function smtp_send(string $from, string $to, string $message): void
{
    $host = config('mail.host');
    $port = (int) config('mail.port', 465);
    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 20);
    if (!$fp) {
        throw new RuntimeException("Connexion SMTP impossible : $errstr");
    }
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $cmd = function (string $c, array $ok) use ($fp, $read): string {
        if ($c !== '') {
            fwrite($fp, $c . "\r\n");
        }
        $r = $read();
        if (!in_array((int) substr($r, 0, 3), $ok, true)) {
            throw new RuntimeException('SMTP : ' . trim($r));
        }
        return $r;
    };
    $cmd('', [220]);
    $ehlo = 'EHLO ' . (parse_url((string) config('app_url'), PHP_URL_HOST) ?: 'localhost');
    $r = $cmd($ehlo, [250]);
    if ($port === 587 && str_contains($r, 'STARTTLS')) {
        $cmd('STARTTLS', [220]);
        stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $cmd($ehlo, [250]);
    }
    $cmd('AUTH LOGIN', [334]);
    $cmd(base64_encode((string) config('mail.user')), [334]);
    $cmd(base64_encode((string) config('mail.pass')), [235]);
    $cmd("MAIL FROM:<$from>", [250]);
    $cmd("RCPT TO:<$to>", [250, 251]);
    $cmd('DATA', [354]);
    $data = preg_replace('/^\./m', '..', $message);
    $cmd($data . "\r\n.", [250]);
    $cmd('QUIT', [221]);
    fclose($fp);
}

/** Habillage commun des e-mails. */
function mail_layout(string $title, string $content): string
{
    return '<!doctype html><html><body style="margin:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a">'
        . '<div style="max-width:600px;margin:0 auto;padding:24px">'
        . '<div style="background:linear-gradient(135deg,#065f46,#0f766e);color:#fff;border-radius:16px;padding:20px 24px">'
        . '<div style="font-size:13px;opacity:.85">Mes enveloppes</div><div style="font-size:20px;font-weight:bold;margin-top:4px">' . e($title) . '</div></div>'
        . '<div style="background:#fff;border-radius:16px;padding:20px 24px;margin-top:12px">' . $content . '</div>'
        . '<p style="font-size:12px;color:#64748b;text-align:center;margin-top:16px">' . e((string) config('app_url')) . '</p>'
        . '</div></body></html>';
}
