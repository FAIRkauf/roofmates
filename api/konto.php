<?php
/* =============================================================
   roofmates · Konto-Schnittstelle für den Browser

     GET  konto.php?a=ich                  wer bin ich (Konto, Zähler)
     POST konto.php?a=registrieren         {user, mail, pw, roles, ok, von}          → Mail 01
     POST konto.php?a=anmelden             {mail, pw, merken}                        → Mail 06 bei neuem Gerät
     POST konto.php?a=abmelden
     POST konto.php?a=bestaetigen          {m}       Link aus Mail 01                → Mail 02
     POST konto.php?a=bestaetigung_neu                Mail 01 noch einmal
     POST konto.php?a=passwort_vergessen   {mail}                                    → Mail 03
     POST konto.php?a=passwort_neu         {m, pw}   Link aus Mail 03                → Mail 04
     POST konto.php?a=passwort_aendern     {alt, neu}                                → Mail 04
     POST konto.php?a=email_aendern        {pw, neu}                                 → Mail 05 an die neue Adresse
     POST konto.php?a=email_bestaetigen    {m}       Link aus Mail 05
     POST konto.php?a=profil               {name, bio, roles, color, kiez, priv}
     POST konto.php?a=einstellungen        {mailEinst: {art: bool}}
     POST konto.php?a=abbestellen          {k, c, t} Link aus einer Mail, ohne Anmeldung
     POST konto.php?a=feedback             {text}                                    → Mail 24 + Mail ans Team
     POST konto.php?a=einladen             {mail}                                    → Mail 23
     POST konto.php?a=loeschen             {pw}                                      → Mail 07
   ============================================================= */

define('ROOFMATES', true);
require __DIR__ . '/lib.php';
require __DIR__ . '/mails.php';

vorschau_antwort();
$a = (string)($_GET['a'] ?? '');

if ($a === 'ich') {
    $k = konto();
    antwort(['modus' => 'echt', 'angemeldet' => (bool)$k, 'konto' => $k ? konto_fuer_browser($k) : null]);
}

$e = eingabe();

switch ($a) {

case 'registrieren': {
    bremse('reg', ip(), 10, 3600);
    $user = benutzername_pruefen(feld($e, 'user', 40));
    $mail = email_pruefen(feld($e, 'mail', 254));
    $pw = (string)($e['pw'] ?? '');
    if (mb_strlen($pw) < PASSWORT_MIN) fehler('Das Passwort braucht mindestens ' . PASSWORT_MIN . ' Zeichen.', 400, ['feld' => 'pw']);
    if (empty($e['ok'])) fehler('Bitte bestätige die Community-Richtlinien.', 400, ['feld' => 'ok']);
    if (konto_per_benutzer($user)) fehler('Diesen Benutzernamen gibt es schon. Probier einen anderen.', 409, ['feld' => 'user']);
    $z = db()->prepare('SELECT id FROM konten WHERE email = ?');
    $z->execute([$mail]);
    if ($z->fetch()) fehler('Mit dieser E-Mail-Adresse gibt es schon ein Konto. Melde dich an oder setz dein Passwort zurück.', 409, ['feld' => 'mail']);
    $rollen = array_values(array_slice(array_filter((array)($e['roles'] ?? []), fn($r) => is_string($r) && mb_strlen($r) <= 40), 0, 8));
    $von = konto_per_benutzer(feld($e, 'von', 40));
    $id = bin2hex(random_bytes(12));
    db()->prepare('INSERT INTO konten (id, email, benutzer, name, pw_hash, rollen, zustimmung_am, geworben_von, angelegt_am) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$id, $mail, $user, $user, password_hash($pw, PASSWORD_DEFAULT), json_encode($rollen, JSON_UNESCAPED_UNICODE), jetzt(), $von['id'] ?? null, jetzt()]);
    $k = konto_laden($id);
    geraet_merken($id, true);
    sitzung_anlegen($id, true);
    mail_konto('email-bestaetigen', $k, ['marke' => marke_anlegen($id, 'bestaetigen', 86400)]);
    antwort(['konto' => konto_fuer_browser($k)]);
}

case 'anmelden': {
    $mail = email_pruefen(feld($e, 'mail', 254));
    bremse('anm', $mail, 8, 900);
    bremse('anm-ip', ip(), 30, 900);
    $z = db()->prepare('SELECT * FROM konten WHERE email = ?');
    $z->execute([$mail]);
    $k = $z->fetch();
    if (!$k || !password_verify((string)($e['pw'] ?? ''), $k['pw_hash'])) fehler('E-Mail oder Passwort stimmen nicht. Prüf deine Eingabe oder setz dein Passwort zurück.', 401);
    sitzung_anlegen($k['id'], !empty($e['merken']) || !isset($e['merken']));
    if (geraet_merken($k['id'])) {
        mail_konto('neue-anmeldung', $k, ['datum' => date('d.m.Y'), 'uhrzeit' => date('H:i'), 'geraet' => geraet_name()]);
    }
    antwort(['konto' => konto_fuer_browser($k)]);
}

case 'abmelden':
    sitzung_beenden();
    antwort([]);

case 'bestaetigen': {
    $r = marke_einloesen(feld($e, 'm', 80), 'bestaetigen');
    if (!$r) fehler('Dieser Bestätigungslink ist abgelaufen oder wurde schon benutzt. Melde dich an und lass dir einen neuen schicken.', 410);
    $k = konto_laden($r[0]);
    if (!$k) fehler('Das Konto gibt es nicht mehr.', 404);
    if (empty($k['bestaetigt_am'])) {
        db()->prepare('UPDATE konten SET bestaetigt_am = ? WHERE id = ?')->execute([jetzt(), $k['id']]);
        $k = konto_laden($k['id']);
        if (mail_einmal($k['id'], 'willkommen')) mail_konto('willkommen', $k);
    }
    if (!konto()) sitzung_anlegen($k['id'], true);
    antwort(['konto' => konto_fuer_browser($k)]);
}

case 'bestaetigung_neu': {
    $k = konto_noetig();
    if (!empty($k['bestaetigt_am'])) antwort(['schon' => true]);
    bremse('best-neu', $k['id'], 3, 3600);
    mail_konto('email-bestaetigen', $k, ['marke' => marke_anlegen($k['id'], 'bestaetigen', 86400)]);
    antwort([]);
}

case 'passwort_vergessen': {
    $mail = email_pruefen(feld($e, 'mail', 254));
    bremse('pw-vergessen', $mail, 3, 3600);
    bremse('pw-vergessen-ip', ip(), 10, 3600);
    $z = db()->prepare('SELECT * FROM konten WHERE email = ?');
    $z->execute([$mail]);
    if ($k = $z->fetch()) mail_konto('passwort-zuruecksetzen', $k, ['marke' => marke_anlegen($k['id'], 'passwort', 3600)]);
    // Immer dieselbe Antwort: Niemand soll so herausfinden, welche Adressen ein Konto haben.
    antwort([]);
}

case 'passwort_neu': {
    $pw = (string)($e['pw'] ?? '');
    if (mb_strlen($pw) < PASSWORT_MIN) fehler('Das Passwort braucht mindestens ' . PASSWORT_MIN . ' Zeichen.', 400, ['feld' => 'pw']);
    $r = marke_einloesen(feld($e, 'm', 80), 'passwort');
    if (!$r) fehler('Dieser Link ist abgelaufen oder wurde schon benutzt. Fordere einfach einen neuen an.', 410);
    $k = konto_laden($r[0]);
    if (!$k) fehler('Das Konto gibt es nicht mehr.', 404);
    db()->prepare('UPDATE konten SET pw_hash = ?, bestaetigt_am = COALESCE(bestaetigt_am, ?) WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), jetzt(), $k['id']]);
    db()->prepare('DELETE FROM sitzungen WHERE konto_id = ?')->execute([$k['id']]);
    sitzung_anlegen($k['id'], true);
    $k = konto_laden($k['id']);
    mail_konto('passwort-geaendert', $k, ['datum' => date('d.m.Y'), 'uhrzeit' => date('H:i'), 'geraet' => geraet_name()]);
    antwort(['konto' => konto_fuer_browser($k)]);
}

case 'passwort_aendern': {
    $k = konto_noetig();
    bremse('pw-aendern', $k['id'], 5, 900);
    if (!password_verify((string)($e['alt'] ?? ''), $k['pw_hash'])) fehler('Das bisherige Passwort stimmt nicht.', 403, ['feld' => 'alt']);
    $neu = (string)($e['neu'] ?? '');
    if (mb_strlen($neu) < PASSWORT_MIN) fehler('Das neue Passwort braucht mindestens ' . PASSWORT_MIN . ' Zeichen.', 400, ['feld' => 'neu']);
    db()->prepare('UPDATE konten SET pw_hash = ? WHERE id = ?')->execute([password_hash($neu, PASSWORD_DEFAULT), $k['id']]);
    // Andere Geräte abmelden, dieses bleibt angemeldet
    $eigen = hash('sha256', (string)($_COOKIE[SITZUNG_COOKIE] ?? ''));
    db()->prepare('DELETE FROM sitzungen WHERE konto_id = ? AND hash != ?')->execute([$k['id'], $eigen]);
    mail_konto('passwort-geaendert', $k, ['datum' => date('d.m.Y'), 'uhrzeit' => date('H:i'), 'geraet' => geraet_name()]);
    antwort([]);
}

case 'email_aendern': {
    $k = konto_noetig();
    bremse('mail-aendern', $k['id'], 5, 3600);
    if (!password_verify((string)($e['pw'] ?? ''), $k['pw_hash'])) fehler('Das Passwort stimmt nicht.', 403, ['feld' => 'pw']);
    $neu = email_pruefen(feld($e, 'neu', 254));
    if ($neu === $k['email']) fehler('Das ist schon deine Adresse.', 400, ['feld' => 'neu']);
    $z = db()->prepare('SELECT 1 FROM konten WHERE email = ?');
    $z->execute([$neu]);
    if ($z->fetch()) fehler('Mit dieser Adresse gibt es schon ein Konto.', 409, ['feld' => 'neu']);
    mail_konto('neue-email-bestaetigen', $k, ['neue_email' => $neu, 'marke' => marke_anlegen($k['id'], 'email', 86400, $neu)], $neu);
    antwort(['an' => $neu]);
}

case 'email_bestaetigen': {
    $r = marke_einloesen(feld($e, 'm', 80), 'email');
    if (!$r) fehler('Dieser Link ist abgelaufen oder wurde schon benutzt.', 410);
    [$id, $neu] = $r;
    $z = db()->prepare('SELECT 1 FROM konten WHERE email = ? AND id != ?');
    $z->execute([$neu, $id]);
    if ($z->fetch()) fehler('Mit dieser Adresse gibt es inzwischen ein anderes Konto.', 409);
    db()->prepare('UPDATE konten SET email = ?, bestaetigt_am = ? WHERE id = ?')->execute([$neu, jetzt(), $id]);
    $k = konto_laden($id);
    antwort(['konto' => konto_fuer_browser($k)]);
}

case 'profil': {
    $k = konto_noetig();
    $name = feld($e, 'name', 60);
    $bio = feld($e, 'bio', 150);
    $farbe = preg_match('/^#[0-9a-fA-F]{6}$/', feld($e, 'color', 7)) ? feld($e, 'color', 7) : $k['farbe'];
    $rollen = array_values(array_slice(array_filter((array)($e['roles'] ?? []), fn($r) => is_string($r) && mb_strlen($r) <= 40), 0, 8));
    $privat = !empty($e['priv']) ? 1 : 0;
    db()->prepare('UPDATE konten SET name = ?, bio = ?, farbe = ?, rollen = ?, kiez = ?, privat = ? WHERE id = ?')
        ->execute([$name !== '' ? $name : $k['benutzer'], $bio, $farbe, json_encode($rollen, JSON_UNESCAPED_UNICODE), feld($e, 'kiez', 60), $privat, $k['id']]);
    // Wird ein privates Profil wieder öffentlich, werden offene Anfragen automatisch angenommen.
    if (!$privat && $k['privat']) {
        db()->prepare('INSERT OR IGNORE INTO folgen (von, an, seit) SELECT von, an, ? FROM anfragen WHERE an = ?')->execute([jetzt(), $k['id']]);
        db()->prepare('DELETE FROM anfragen WHERE an = ?')->execute([$k['id']]);
    }
    antwort(['konto' => konto_fuer_browser(konto_laden($k['id']))]);
}

case 'einstellungen': {
    $k = konto_noetig();
    $neu = mail_einst($k);
    foreach ((array)($e['mailEinst'] ?? []) as $art => $an) if (isset(MAIL_EINST[$art])) $neu[$art] = (bool)$an;
    db()->prepare('UPDATE konten SET mail_einst = ? WHERE id = ?')->execute([json_encode($neu), $k['id']]);
    antwort(['konto' => konto_fuer_browser(konto_laden($k['id']))]);
}

case 'abbestellen': {
    $id = feld($e, 'k', 40); $art = feld($e, 'c', 20); $t = feld($e, 't', 40);
    if (!isset(MAIL_EINST[$art]) || !hash_equals(pruefsumme('abbestellen:' . $id . ':' . $art), $t)) fehler('Dieser Abmeldelink ist ungültig.', 400);
    $k = konto_laden($id);
    if (!$k) fehler('Das Konto gibt es nicht mehr.', 404);
    $neu = mail_einst($k); $neu[$art] = false;
    db()->prepare('UPDATE konten SET mail_einst = ? WHERE id = ?')->execute([json_encode($neu), $id]);
    antwort(['art' => MAIL_EINST[$art]]);
}

case 'feedback': {
    $k = konto_noetig();
    bremse('feedback', $k['id'], 5, 3600);
    $text = trim(mb_substr((string)($e['text'] ?? ''), 0, 3000));
    if (mb_strlen($text) < 3) fehler('Schreib uns bitte ein paar Worte.', 400, ['feld' => 'text']);
    $nr = (string)(1000 + zaehlen('SELECT COUNT(*) FROM mails_gesendet WHERE schluessel LIKE ?', ['feedback:%']) + 1);
    mail_einmal($k['id'], 'feedback:' . $nr);
    mail_team("roofmates-Feedback #$nr von @{$k['benutzer']}", "Feedback #$nr von @{$k['benutzer']} ({$k['email']})\n\n$text", $k['email']);
    mail_konto('feedback-erhalten', $k, ['ticket_nr' => $nr, 'feedback_text' => mb_strimwidth($text, 0, 600, ' …')]);
    antwort(['nr' => $nr]);
}

case 'einladen': {
    $k = konto_noetig();
    if (empty($k['bestaetigt_am'])) fehler('Bitte bestätige zuerst deine E-Mail-Adresse.', 403);
    bremse('einladen', $k['id'], 10, 86400);
    $mail = email_pruefen(feld($e, 'mail', 254));
    $z = db()->prepare('SELECT 1 FROM konten WHERE email = ?');
    $z->execute([$mail]);
    if ($z->fetch()) fehler('Diese Person ist schon bei roofmates.', 409, ['feld' => 'mail']);
    $h = hash('sha256', $mail);
    if (zaehlen('SELECT COUNT(*) FROM einladungen WHERE email_hash = ?', [$h]) > 0) fehler('Diese Adresse wurde schon eingeladen.', 409, ['feld' => 'mail']);
    db()->prepare('INSERT INTO einladungen (konto_id, email_hash, am) VALUES (?,?,?)')->execute([$k['id'], $h, jetzt()]);
    mail_adresse('einladung', $mail, ['einlader_name' => anzeigename($k), 'einlader_benutzername' => $k['benutzer']]);
    antwort([]);
}

case 'loeschen': {
    $k = konto_noetig();
    if (!password_verify((string)($e['pw'] ?? ''), $k['pw_hash'])) fehler('Das Passwort stimmt nicht.', 403, ['feld' => 'pw']);
    mail_konto('konto-geloescht', $k, ['datum' => date('d.m.Y')]);
    sitzung_beenden();
    db()->prepare('DELETE FROM konten WHERE id = ?')->execute([$k['id']]);
    db()->prepare('DELETE FROM mails_gesendet WHERE konto_id = ?')->execute([$k['id']]);
    protokoll("Konto gelöscht: {$k['id']}");
    antwort([]);
}

default:
    fehler('Unbekannte Aktion.', 404);
}
