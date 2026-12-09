<?php
/* =============================================================
   roofmates · Mitglieder, Folgen und Folgen-Anfragen

     GET  mitglieder.php?a=suche&q=…          Mitglieder nach @Benutzername oder Name (höchstens 20)
     GET  mitglieder.php?a=mitglied&u=…       ein Profil, so wie die angemeldete Person es sehen darf
     GET  mitglieder.php?a=anfragen           offene Folgen-Anfragen an mich
     GET  mitglieder.php?a=liste&u=…&art=follower|folgt
     POST mitglieder.php?a=folgen     {u}     öffentliches Profil: sofort (Mail 11) · privates: Anfrage (Mail 12)
     POST mitglieder.php?a=entfolgen  {u}     auch eine offene Anfrage zurückziehen
     POST mitglieder.php?a=anfrage    {id, antwort: ja|nein, t?}
          Mit t (Prüfsumme aus dem Mail-Link) geht das auch ohne Anmeldung.
     POST mitglieder.php?a=entfernen  {u}     jemanden aus den eigenen Followern entfernen
   ============================================================= */

define('ROOFMATES', true);
require __DIR__ . '/lib.php';
require __DIR__ . '/mails.php';

vorschau_antwort();
$a = (string)($_GET['a'] ?? '');

/** Kurzinfo über ein Mitglied für die Mails 11 und 12: Rollen und Kiez. */
function info_zeile(array $m): string {
    $teile = array_filter([implode(', ', array_slice(rollen($m), 0, 2)), $m['kiez']]);
    return $teile ? implode(' · ', $teile) : 'Mitglied seit ' . date('m/Y', strtotime($m['angelegt_am']));
}

function anfrage_pruefsumme(int $id, string $an): string {
    return pruefsumme('anfrage:' . $id . ':' . $an);
}

if ($a === 'suche') {
    $ich = konto_noetig();
    $q = mb_strtolower(ltrim(trim((string)($_GET['q'] ?? '')), '@'));
    if (mb_strlen($q) < 2) antwort(['treffer' => []]);
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $z = db()->prepare("SELECT * FROM konten WHERE id != ? AND (benutzer LIKE ? ESCAPE '\\' OR LOWER(name) LIKE ? ESCAPE '\\')
                        ORDER BY (benutzer LIKE ? ESCAPE '\\') DESC, benutzer LIMIT 20");
    $z->execute([$ich['id'], $like, $like, str_replace('%', '', $like) . '%']);
    antwort(['treffer' => array_map(fn($m) => mitglied_fuer_browser($m, $ich), $z->fetchAll())]);
}

if ($a === 'mitglied') {
    $ich = konto_noetig();
    $m = konto_per_benutzer((string)($_GET['u'] ?? ''));
    if (!$m) fehler('Dieses Mitglied gibt es nicht (mehr).', 404);
    antwort(['mitglied' => mitglied_fuer_browser($m, $ich)]);
}

if ($a === 'anfragen') {
    $ich = konto_noetig();
    $z = db()->prepare('SELECT k.*, a.id AS anfrage_id, a.am AS anfrage_am FROM anfragen a JOIN konten k ON k.id = a.von WHERE a.an = ? ORDER BY a.am DESC');
    $z->execute([$ich['id']]);
    antwort(['anfragen' => array_map(fn($r) => ['id' => (int)$r['anfrage_id'], 'am' => $r['anfrage_am']] + mitglied_fuer_browser($r, $ich), $z->fetchAll())]);
}

if ($a === 'liste') {
    $ich = konto_noetig();
    $m = konto_per_benutzer((string)($_GET['u'] ?? ''));
    if (!$m) fehler('Dieses Mitglied gibt es nicht (mehr).', 404);
    $sichtbar = $m['id'] === $ich['id'] || !$m['privat'] || zaehlen('SELECT COUNT(*) FROM folgen WHERE von = ? AND an = ?', [$ich['id'], $m['id']]) > 0;
    if (!$sichtbar) fehler('Dieses Profil ist privat.', 403);
    $sql = ($_GET['art'] ?? '') === 'folgt'
        ? 'SELECT k.* FROM folgen f JOIN konten k ON k.id = f.an WHERE f.von = ? ORDER BY f.seit DESC LIMIT 200'
        : 'SELECT k.* FROM folgen f JOIN konten k ON k.id = f.von WHERE f.an = ? ORDER BY f.seit DESC LIMIT 200';
    $z = db()->prepare($sql);
    $z->execute([$m['id']]);
    antwort(['liste' => array_map(fn($x) => mitglied_fuer_browser($x, $ich), $z->fetchAll())]);
}

$e = eingabe();

switch ($a) {

case 'folgen': {
    $ich = konto_noetig();
    bremse('folgen', $ich['id'], 60, 3600);
    $m = konto_per_benutzer(feld($e, 'u', 40));
    if (!$m) fehler('Dieses Mitglied gibt es nicht (mehr).', 404);
    if ($m['id'] === $ich['id']) fehler('Dir selbst kannst du nicht folgen.', 400);
    if (zaehlen('SELECT COUNT(*) FROM folgen WHERE von = ? AND an = ?', [$ich['id'], $m['id']]) > 0) antwort(['mitglied' => mitglied_fuer_browser($m, $ich)]);
    $info = ['follower_name' => anzeigename($ich), 'follower_benutzername' => $ich['benutzer'],
             'follower_info' => info_zeile($ich), 'follower_bio' => $ich['bio'] !== '' ? $ich['bio'] : 'Noch keine Bio.'];
    if ($m['privat']) {
        $z = db()->prepare('INSERT OR IGNORE INTO anfragen (von, an, am) VALUES (?,?,?)');
        $z->execute([$ich['id'], $m['id'], jetzt()]);
        if ($z->rowCount() === 1) {
            $id = (int)db()->lastInsertId();
            // Nur eine Mail je Person und Tag, auch wenn jemand mehrfach anfragt und zurückzieht
            if (mail_einmal($m['id'], 'anfrage:' . $ich['id'] . ':' . date('Y-m-d'))) {
                mail_konto('follower-anfrage', $m, $info + ['anfrage_id' => (string)$id, 'anfrage_t' => anfrage_pruefsumme($id, $m['id'])]);
            }
        }
    } else {
        db()->prepare('INSERT OR IGNORE INTO folgen (von, an, seit) VALUES (?,?,?)')->execute([$ich['id'], $m['id'], jetzt()]);
        if (mail_einmal($m['id'], 'follower:' . $ich['id'])) mail_konto('neuer-follower', $m, $info);
    }
    antwort(['mitglied' => mitglied_fuer_browser($m, $ich)]);
}

case 'entfolgen': {
    $ich = konto_noetig();
    $m = konto_per_benutzer(feld($e, 'u', 40));
    if (!$m) fehler('Dieses Mitglied gibt es nicht (mehr).', 404);
    db()->prepare('DELETE FROM folgen WHERE von = ? AND an = ?')->execute([$ich['id'], $m['id']]);
    db()->prepare('DELETE FROM anfragen WHERE von = ? AND an = ?')->execute([$ich['id'], $m['id']]);
    antwort(['mitglied' => mitglied_fuer_browser($m, $ich)]);
}

case 'entfernen': {
    $ich = konto_noetig();
    $m = konto_per_benutzer(feld($e, 'u', 40));
    if (!$m) fehler('Dieses Mitglied gibt es nicht (mehr).', 404);
    db()->prepare('DELETE FROM folgen WHERE von = ? AND an = ?')->execute([$m['id'], $ich['id']]);
    antwort([]);
}

case 'anfrage': {
    $id = (int)($e['id'] ?? 0);
    $ja = ($e['antwort'] ?? '') === 'ja';
    $z = db()->prepare('SELECT * FROM anfragen WHERE id = ?');
    $z->execute([$id]);
    $r = $z->fetch();
    $ich = konto();
    $t = feld($e, 't', 40);
    if (!$r) fehler('Diese Anfrage gibt es nicht mehr. Vielleicht hast du sie schon beantwortet, oder sie wurde zurückgezogen.', 410);
    $erlaubt = ($ich && $ich['id'] === $r['an']) || ($t !== '' && hash_equals(anfrage_pruefsumme($id, (string)$r['an']), $t));
    if (!$erlaubt) fehler('Bitte melde dich an, um die Anfrage zu beantworten.', 401, ['anmelden' => true]);
    $von = konto_laden((string)$r['von']);
    db()->prepare('DELETE FROM anfragen WHERE id = ?')->execute([$id]);
    if ($ja && $von) db()->prepare('INSERT OR IGNORE INTO folgen (von, an, seit) VALUES (?,?,?)')->execute([$von['id'], $r['an'], jetzt()]);
    antwort(['angenommen' => $ja, 'von' => $von ? ['user' => $von['benutzer'], 'name' => anzeigename($von)] : null]);
}

default:
    fehler('Unbekannte Aktion.', 404);
}
