<?php
/* =============================================================
   roofmates · E-Mails

   Die Mails sind gestaltete Vorlagen im Retro-Handheld-Look in
   api/vorlagen/<Nr>-<name>.html (z. B. 01-email-bestaetigen.html).
   Sie enthalten Platzhalter wie {{vorname}}, {{basis}}, {{marke}}.
   Der Betreff steht im <title> der Vorlage, die Textfassung entsteht
   beim Versand aus dem HTML. Übersicht aller Mails: api/MAILS.md

   Versand: über das Google-Konto campus@fairkaufswerkstatt.de mit dem
   Absendernamen „roofmates“ (wie beim FAIRkaufsCAMPUS, aber mit eigener
   Konfiguration in api/config.php → 'mail'). Solange dort kein App-Passwort
   steht, verschickt roofmates nichts und schreibt es ins Protokoll.
   Auf dem eigenen Rechner landen die Mails als Datei in api/daten/mails/.
   ============================================================= */

if (!defined('ROOFMATES')) { http_response_code(404); exit; }

const VORLAGEN_ORDNER = __DIR__ . '/vorlagen';

const MAIL_STANDARD = [
    'host' => 'smtp.gmail.com', 'port' => 465, 'sicherheit' => 'ssl',
    'benutzer' => 'campus@fairkaufswerkstatt.de', 'absender' => 'campus@fairkaufswerkstatt.de',
    'absender_name' => 'roofmates', 'antwort_an' => 'campus@fairkaufswerkstatt.de',
    'team' => 'campus@fairkaufswerkstatt.de',
];

/** Welche Mail zu welcher abbestellbaren Art gehört. Alles andere ist eine Pflicht-Mail. */
const MAIL_ART = [
    'neue-antwort' => 'antworten', 'expertenantwort' => 'antworten', 'erwaehnung' => 'antworten', 'frage-unbeantwortet' => 'antworten',
    'neuer-follower' => 'follower', 'follower-anfrage' => 'follower',
    'neue-nachricht' => 'nachrichten',
    'abzeichen-erhalten' => 'abzeichen', 'kiezkenner' => 'abzeichen',
    'treffen-neu-im-kiez' => 'treffen', 'treffen-erinnerung' => 'treffen', 'treffen-warst-du-dabei' => 'treffen',
    'kiez-wochenreport' => 'wochenreport',
];

function mail_cfg(): array {
    $eigen = array_filter((array)(konfig()['mail'] ?? []), fn($w) => $w !== '' && $w !== null);
    return array_merge(MAIL_STANDARD, $eigen);
}

/** Link zum Abbestellen einer Art, ohne Anmeldung (mit Prüfsumme). */
function abmelde_link(string $konto_id, string $art): string {
    return basis_url() . '/?a=abbestellen&k=' . rawurlencode($konto_id) . '&c=' . rawurlencode($art)
        . '&t=' . pruefsumme('abbestellen:' . $konto_id . ':' . $art);
}

/** Jede Mail mit diesem Schlüssel nur einmal je Konto. */
function mail_einmal(string $konto_id, string $schluessel): bool {
    $z = db()->prepare('INSERT OR IGNORE INTO mails_gesendet (konto_id, schluessel, am) VALUES (?,?,?)');
    $z->execute([$konto_id, $schluessel, jetzt()]);
    return $z->rowCount() === 1;
}

function anzeigename(array $k): string {
    return $k['name'] !== '' && $k['name'] !== $k['benutzer'] ? $k['name'] : '@' . $k['benutzer'];
}

/** Mail an ein Konto. Prüft bei abbestellbaren Mails die Einstellung und ergänzt den Abmeldelink. */
function mail_konto(string $vorlage, array $k, array $d = [], string $an = ''): bool {
    if (empty($k['email'])) return false;
    $art = MAIL_ART[$vorlage] ?? null;
    if ($art !== null) {
        if (empty($k['bestaetigt_am']) || !(mail_einst($k)[$art] ?? true)) return false;
        $d['abmelde_link'] = abmelde_link((string)$k['id'], $art);
    }
    $d += ['vorname' => anzeigename($k), 'benutzername' => $k['benutzer']];
    $ok = vorlage_mail($vorlage, $an !== '' ? $an : (string)$k['email'], $d);
    if (!$ok) protokoll("Mail $vorlage an Konto {$k['id']} nicht verschickt");
    return $ok;
}

/** Mail an eine Adresse ohne Konto (Einladung). */
function mail_adresse(string $vorlage, string $an, array $d = []): bool {
    return vorlage_mail($vorlage, $an, $d + ['vorname' => 'du']);
}

/** Vorlage laden, Platzhalter füllen, verschicken. */
function vorlage_mail(string $vorlage, string $an, array $d, string $antwort_an = ''): bool {
    if (!preg_match('/^[a-z-]+$/', $vorlage) || !filter_var($an, FILTER_VALIDATE_EMAIL)) return false;
    $treffer = glob(VORLAGEN_ORDNER . '/[0-9][0-9]-' . $vorlage . '.html');
    if (!$treffer) { protokoll("Mail-Vorlage $vorlage fehlt"); return false; }
    $html = (string)file_get_contents($treffer[0]);

    $k = konfig();
    $d += [
        'basis' => basis_url(),
        'impressum_link' => (string)($k['impressum_url'] ?? 'https://www.fairkaufswerkstatt.de/impressum'),
        'datenschutz_link' => (string)($k['datenschutz_url'] ?? (basis_url() . '/?a=datenschutz')),
        'firmenadresse' => (string)($k['firmenadresse'] ?? 'roofmates · eine Community der FAIRkaufswerkstatt'),
        'support_email' => (string)(mail_cfg()['team'] ?? ''),
        'abmelde_link' => basis_url() . '/?a=einstellungen',
    ];
    $sauber = fn($w) => trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$w));
    $wert = function (string $name) use ($d, $sauber): string {
        if (str_ends_with($name, '_initial') && !isset($d[$name])) {
            $b = ltrim($sauber($d[substr($name, 0, -8)] ?? ''), '@');
            return mb_strtoupper(mb_substr($b, 0, 1)) ?: '?';
        }
        return $sauber($d[$name] ?? '');
    };
    $fuellen = fn(string $t, bool $alsHtml) => preg_replace_callback('/\{\{([a-z0-9_]+)\}\}/', function ($m) use ($wert, $alsHtml, $d) {
        $w = $wert($m[1]);
        // In Links (basis, marke, IDs …) URL-sicher, sonst HTML-sicher
        if ($alsHtml) return htmlspecialchars($w, ENT_QUOTES, 'UTF-8');
        return $w;
    }, $t);

    preg_match('#<title>(.*?)</title>#s', $html, $m1);
    $betreff = str_replace(["\r", "\n"], ' ', $fuellen(html_entity_decode($m1[1] ?? 'roofmates', ENT_QUOTES, 'UTF-8'), false));
    $html = $fuellen($html, true);
    $text = mail_klartext($html);

    $cfg = mail_cfg();
    if (($cfg['modus'] ?? '') === 'datei' || (empty($cfg['passwort']) && rm_lokal())) {
        $o = daten_ordner() . '/mails';
        if (!is_dir($o)) @mkdir($o, 0770, true);
        $name = $o . '/' . date('Ymd-His') . '-' . $vorlage . '-' . bin2hex(random_bytes(3));
        @file_put_contents($name . '.txt', "An: $an\nBetreff: $betreff\n\n$text\n");
        @file_put_contents($name . '.html', $html);
        return true;
    }
    if (empty($cfg['passwort'])) {
        protokoll("Mail $vorlage NICHT verschickt: App-Passwort fehlt (api/config.php → 'mail' → 'passwort')");
        return false;
    }
    try {
        rm_smtp($cfg, $an, $betreff, $html, $text, $antwort_an !== '' ? $antwort_an : (string)($cfg['antwort_an'] ?? ''));
        return true;
    } catch (Throwable $t) {
        protokoll("Mail $vorlage fehlgeschlagen: " . $t->getMessage());
        return false;
    }
}

/** Kurze, schlichte Mail ans Team (z. B. Feedback). */
function mail_team(string $betreff, string $text, string $antwort_an = ''): bool {
    $cfg = mail_cfg();
    $an = (string)($cfg['team'] ?? '');
    if (!filter_var($an, FILTER_VALIDATE_EMAIL)) return false;
    $html = '<!DOCTYPE html><html lang="de"><body style="font-family:Arial,sans-serif;font-size:15px;line-height:1.5">'
        . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</body></html>';
    if (($cfg['modus'] ?? '') === 'datei' || (empty($cfg['passwort']) && rm_lokal())) {
        $o = daten_ordner() . '/mails';
        if (!is_dir($o)) @mkdir($o, 0770, true);
        @file_put_contents($o . '/' . date('Ymd-His') . '-team-' . bin2hex(random_bytes(3)) . '.txt', "An: $an\nBetreff: $betreff\n\n$text\n");
        return true;
    }
    if (empty($cfg['passwort'])) { protokoll("Team-Mail NICHT verschickt: App-Passwort fehlt"); return false; }
    try { rm_smtp($cfg, $an, $betreff, $html, $text, filter_var($antwort_an, FILTER_VALIDATE_EMAIL) ? $antwort_an : ''); return true; }
    catch (Throwable $t) { protokoll('Team-Mail fehlgeschlagen: ' . $t->getMessage()); return false; }
}

/** Reiner Text aus der gestalteten Mail (für Mailprogramme ohne HTML). */
function mail_klartext(string $html): string {
    $t = preg_replace('#<head.*?</head>#si', '', $html);
    $t = preg_replace('#<div style="display:none[^"]*">.*?</div>#si', '', $t, 1);
    $t = preg_replace('#<!--.*?-->#s', '', $t);
    $t = preg_replace_callback('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#si', function ($m) {
        $txt = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8'));
        $url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        if ($txt === '' || $txt === "\u{00A0}") return '';
        return $txt . ($url !== '#' && !str_starts_with($url, 'mailto:') ? ' (' . $url . ')' : '');
    }, $t);
    $t = preg_replace('#<(br|/p|/tr|/div|/h\d)[^>]*>#i', "\n", $t);
    $t = preg_replace('#</td>#i', ' ', $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
    $t = preg_replace("/[ \t\x{00A0}]+/u", ' ', $t);
    $t = preg_replace("/ *\n */", "\n", $t);
    return trim(preg_replace("/\n{3,}/", "\n\n", $t));
}

/** SMTP mit Anmeldung (SSL auf 465 oder STARTTLS auf 587). Wie campus_smtp im FAIRkaufsCAMPUS. */
function rm_smtp(array $cfg, string $an, string $betreff, string $html, string $text, string $antwort_an = ''): void {
    $sicherheit = $cfg['sicherheit'] ?? 'ssl';
    $ziel = ($sicherheit === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . (int)($cfg['port'] ?? 465);
    $kontext = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $cfg['host']]]);
    $fp = @stream_socket_client($ziel, $nr, $meldung, 20, STREAM_CLIENT_CONNECT, $kontext);
    if (!$fp) throw new RuntimeException("Verbindung fehlgeschlagen: $meldung");
    stream_set_timeout($fp, 20);
    $lies = function () use ($fp): string {
        $a = '';
        while (($z = fgets($fp, 1024)) !== false) { $a .= $z; if (strlen($z) < 4 || $z[3] === ' ') break; }
        return $a;
    };
    $befehl = function (string $cmd, array $ok, string $zeige = '') use ($fp, $lies): void {
        fwrite($fp, $cmd . "\r\n");
        $a = $lies();
        if (!in_array((int)substr($a, 0, 3), $ok, true)) throw new RuntimeException(($zeige ?: strtok($cmd, ' ')) . ': ' . trim($a));
    };
    if ((int)substr($lies(), 0, 3) !== 220) throw new RuntimeException('keine Begrüßung');
    $befehl('EHLO roofmates.de', [250]);
    if ($sicherheit === 'tls') {
        $befehl('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('STARTTLS');
        $befehl('EHLO roofmates.de', [250]);
    }
    if (($cfg['benutzer'] ?? '') !== '') {
        $befehl('AUTH LOGIN', [334]);
        $befehl(base64_encode($cfg['benutzer']), [334], 'Benutzer');
        $befehl(base64_encode((string)($cfg['passwort'] ?? '')), [235], 'Passwort');
    }
    $befehl('MAIL FROM:<' . $cfg['absender'] . '>', [250]);
    $befehl('RCPT TO:<' . $an . '>', [250, 251]);
    $befehl('DATA', [354]);
    $grenze = 'rm_' . bin2hex(random_bytes(10));
    $domain = substr(strrchr($cfg['absender'], '@'), 1) ?: 'roofmates.de';
    $kopf = [
        'From: =?UTF-8?B?' . base64_encode($cfg['absender_name'] ?? 'roofmates') . '?= <' . $cfg['absender'] . '>',
        'To: <' . $an . '>',
        ...($antwort_an !== '' ? ['Reply-To: <' . $antwort_an . '>'] : []),
        'Subject: =?UTF-8?B?' . base64_encode($betreff) . '?=',
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $grenze . '"',
    ];
    $koerper = "--$grenze\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
        . "\r\n--$grenze\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
        . "\r\n--$grenze--\r\n";
    fwrite($fp, preg_replace('/^\./m', '..', implode("\r\n", $kopf) . "\r\n\r\n" . $koerper) . "\r\n.\r\n");
    if ((int)substr($lies(), 0, 3) !== 250) throw new RuntimeException('Mail abgelehnt');
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
}
