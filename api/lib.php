<?php
/* =============================================================
   roofmates · Serverteil · gemeinsame Funktionen

   Aufgebaut wie der Serverteil des FAIRkaufsCAMPUS (fkw-portal/campus/api),
   aber vollständig getrennt davon: eigener Code, eigene Datenbank,
   eigene Konten, eigene Konfiguration. Einrichtung: api/SERVER.md

   - Konten, Sitzungen und Folgen liegen in einer eigenen SQLite-Datenbank
     im Ordner api/daten (auf dem Server außerhalb des Web-Verzeichnisses
     eingehängt, von der Übernahme nie angefasst).
   - Mails gehen über das Google-Konto campus@fairkaufswerkstatt.de raus
     (Absendername „roofmates“), siehe mails.php.

   Schalter in api/modus.txt (nie löschen, nur den Inhalt ändern):
     vorschau  Serverteil aus. Die Website läuft wie bisher als Prototyp
               (alles nur im Browser der Person).
     echt      Echte Konten und Mails.
   ============================================================= */

if (!defined('ROOFMATES')) { http_response_code(404); exit; }
date_default_timezone_set('Europe/Berlin');

const SITZUNG_COOKIE = 'rm_s';
const SITZUNG_TAGE_MERKEN = 30;
const SITZUNG_STUNDEN = 12;
const PASSWORT_MIN = 8;

// E-Mail-Benachrichtigungen, die man in den Einstellungen abschalten kann.
// Alles andere (Konto, Sicherheit, eigene Zusagen) sind Pflicht-Mails.
// Benachrichtigungen über die eigene Aktivität sind keine Werbung; sie sind
// deshalb voreingestellt an und mit einem Klick abbestellbar.
const MAIL_EINST = [
    'antworten'    => 'Antworten und Erwähnungen',
    'follower'     => 'Neue Follower und Folgen-Anfragen',
    'nachrichten'  => 'Private Nachrichten',
    'abzeichen'    => 'Neue Abzeichen und Kiezkenner*in',
    'treffen'      => 'Neue Treffen und Erinnerungen',
    'wochenreport' => 'Wochenreport aus meinem Kiez',
];

/* ---------- Modus ---------- */

function rm_vorschau(): bool {
    return trim((string)@file_get_contents(__DIR__ . '/modus.txt')) !== 'echt';
}

/** Im Vorschau-Modus keine JSON-Antwort: Die Website erkennt daran „kein Serverteil“
    und läuft als Prototyp weiter (wie auf GitHub Pages, wo gar kein PHP läuft). */
function vorschau_antwort(): void {
    if (!rm_vorschau()) return;
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo 'Vorschau';
    exit;
}

/* ---------- Antworten ---------- */

function antwort(array $daten, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    echo json_encode(['ok' => $status < 400] + $daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fehler(string $meldung, int $status = 400, array $extra = []): never {
    antwort(['fehler' => $meldung] + $extra, $status);
}

function protokoll(string $zeile): void {
    @file_put_contents(daten_ordner() . '/protokoll.txt', date('Y-m-d H:i:s') . ' ' . $zeile . "\n", FILE_APPEND | LOCK_EX);
}

/* ---------- Anfrage ---------- */

/** JSON-Körper einer POST-Anfrage. Nur mit eigenem Kopf X-Roofmates: Fremde Seiten
    können so keine Anfragen im Namen der angemeldeten Person schicken (CSRF). */
function eingabe(int $max = 20000): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fehler('Ungültige Anfrage.', 405);
    $typ = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($typ, 'application/json') !== 0 || ($_SERVER['HTTP_X_ROOFMATES'] ?? '') !== '1') fehler('Ungültige Anfrage.', 415);
    herkunft_pruefen();
    $roh = file_get_contents('php://input', false, null, 0, $max + 1);
    if (strlen((string)$roh) > $max) fehler('Das ist zu viel auf einmal.', 413);
    $d = json_decode($roh ?: '', true);
    if (!is_array($d)) fehler('Ungültige Anfrage.', 400);
    return $d;
}

function herkunft_pruefen(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') return;
    $host = (string)parse_url($origin, PHP_URL_HOST);
    $port = parse_url($origin, PHP_URL_PORT);
    $eigen = (string)($_SERVER['HTTP_HOST'] ?? '');
    if (strcasecmp($host, $eigen) !== 0 && strcasecmp($host . ':' . $port, $eigen) !== 0) fehler('Anfrage von fremder Seite abgelehnt.', 403);
}

function feld(array $e, string $name, int $max = 200): string {
    $w = $e[$name] ?? '';
    if (!is_string($w) && !is_numeric($w)) return '';
    return mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', (string)$w)), 0, $max);
}

function email_pruefen(string $e): string {
    $e = mb_strtolower(trim($e));
    if (!preg_match('/^[^@\s]{1,64}@[^@\s]{1,190}\.[a-z]{2,24}$/u', $e)) fehler('Bitte gib eine gültige E-Mail-Adresse ein.', 400, ['feld' => 'mail']);
    return $e;
}

function benutzername_pruefen(string $u): string {
    $u = mb_strtolower(ltrim(trim($u), '@'));
    if (!preg_match('/^[a-z0-9._]{3,20}$/', $u)) fehler('Bitte 3 bis 20 Zeichen: Kleinbuchstaben, Zahlen, Punkt oder Unterstrich.', 400, ['feld' => 'user']);
    return $u;
}

function ip(): string {
    return preg_replace('/[^0-9a-fA-F:.]/', '', (string)($_SERVER['REMOTE_ADDR'] ?? ''));
}

function https(): bool {
    return (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/* ---------- Konfiguration ---------- */

function konfig(): array {
    static $k = null;
    if ($k !== null) return $k;
    $datei = __DIR__ . '/config.php';
    $k = is_file($datei) ? (array)(require $datei) : [];
    return $k;
}

/** Adresse der Website ohne Schrägstrich am Ende. Daraus werden alle Links in den Mails gebaut. */
function basis_url(): string {
    if (!empty(konfig()['basis_url'])) return rtrim((string)konfig()['basis_url'], '/');
    if (rm_lokal()) return (https() ? 'https://' : 'http://') . (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    return 'https://roofmates.de';
}

/** Auf dem eigenen Rechner (php -S localhost:…): Mails landen als Datei in api/daten/mails. */
function rm_lokal(): bool {
    if (PHP_SAPI === 'cli') return getenv('ROOFMATES_LOKAL') === '1';
    return (bool)preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/', (string)($_SERVER['HTTP_HOST'] ?? ''));
}

/** Geheimer Schlüssel für Prüfsummen in Mail-Links (Abbestellen, Anfrage annehmen).
    Steht in config.php; ohne Eintrag wird einmalig einer erzeugt und im Datenordner abgelegt. */
function geheimnis(): string {
    $s = (string)(konfig()['geheimnis'] ?? '');
    if (strlen($s) >= 32) return $s;
    $datei = daten_ordner() . '/geheimnis.txt';
    $s = trim((string)@file_get_contents($datei));
    if (strlen($s) < 32) { $s = bin2hex(random_bytes(32)); @file_put_contents($datei, $s, LOCK_EX); @chmod($datei, 0600); }
    return $s;
}

function pruefsumme(string $was): string {
    return substr(hash_hmac('sha256', $was, geheimnis()), 0, 24);
}

/* ---------- Datenbank ---------- */

function daten_ordner(): string {
    $o = (string)(konfig()['daten_ordner'] ?? (__DIR__ . '/daten'));
    if (!is_dir($o)) @mkdir($o, 0770, true);
    return $o;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $ordner = daten_ordner();
    if (!is_dir($ordner) || !is_writable($ordner)) fehler('roofmates kann gerade nichts speichern.', 503);
    $pdo = new PDO('sqlite:' . $ordner . '/roofmates.db', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON;');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS konten (
            id TEXT PRIMARY KEY,
            email TEXT UNIQUE NOT NULL,
            benutzer TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL DEFAULT '',
            pw_hash TEXT NOT NULL,
            bio TEXT NOT NULL DEFAULT '',
            rollen TEXT NOT NULL DEFAULT '[]',
            farbe TEXT NOT NULL DEFAULT '#C9B8F0',
            kiez TEXT NOT NULL DEFAULT '',
            privat INTEGER NOT NULL DEFAULT 0,
            mail_einst TEXT NOT NULL DEFAULT '{}',
            bestaetigt_am TEXT,
            zustimmung_am TEXT,
            geworben_von TEXT,
            angelegt_am TEXT NOT NULL,
            angemeldet_am TEXT
        );
        CREATE TABLE IF NOT EXISTS sitzungen (
            hash TEXT PRIMARY KEY,
            konto_id TEXT NOT NULL REFERENCES konten(id) ON DELETE CASCADE,
            ablauf INTEGER NOT NULL,
            angelegt_am TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS marken (
            hash TEXT PRIMARY KEY,
            konto_id TEXT NOT NULL REFERENCES konten(id) ON DELETE CASCADE,
            art TEXT NOT NULL,
            wert TEXT NOT NULL DEFAULT '',
            ablauf INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS geraete (
            konto_id TEXT NOT NULL REFERENCES konten(id) ON DELETE CASCADE,
            hash TEXT NOT NULL,
            name TEXT,
            erstes_mal TEXT NOT NULL,
            letztes_mal TEXT NOT NULL,
            PRIMARY KEY (konto_id, hash)
        );
        CREATE TABLE IF NOT EXISTS folgen (
            von TEXT NOT NULL REFERENCES konten(id) ON DELETE CASCADE,
            an TEXT NOT NULL REFERENCES konten(id) ON DELETE CASCADE,
            seit TEXT NOT NULL,
            PRIMARY KEY (von, an)
        );
        CREATE TABLE IF NOT EXISTS anfragen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            von TEXT NOT NULL REFERENCES konten(id) ON DELETE CASCADE,
            an TEXT NOT NULL REFERENCES konten(id) ON DELETE CASCADE,
            am TEXT NOT NULL,
            UNIQUE (von, an)
        );
        CREATE TABLE IF NOT EXISTS einladungen (
            konto_id TEXT NOT NULL REFERENCES konten(id) ON DELETE CASCADE,
            email_hash TEXT NOT NULL,
            am TEXT NOT NULL,
            PRIMARY KEY (konto_id, email_hash)
        );
        CREATE TABLE IF NOT EXISTS mails_gesendet (
            konto_id TEXT NOT NULL,
            schluessel TEXT NOT NULL,
            am TEXT NOT NULL,
            PRIMARY KEY (konto_id, schluessel)
        );
        CREATE TABLE IF NOT EXISTS bremse (
            schluessel TEXT PRIMARY KEY,
            anzahl INTEGER NOT NULL,
            bis INTEGER NOT NULL
        );
    ");
    if (mt_rand(1, 100) === 1) {
        $pdo->prepare('DELETE FROM sitzungen WHERE ablauf < ?')->execute([time()]);
        $pdo->prepare('DELETE FROM marken WHERE ablauf < ?')->execute([time()]);
        $pdo->prepare('DELETE FROM bremse WHERE bis < ?')->execute([time()]);
    }
    return $pdo;
}

function jetzt(): string { return date('c'); }

/** Höchstens $max Versuche je $sekunden für diesen Schlüssel, sonst 429. */
function bremse(string $art, string $wer, int $max, int $sekunden): void {
    $k = $art . ':' . hash('sha256', $wer);
    $db = db();
    $z = $db->prepare('SELECT anzahl, bis FROM bremse WHERE schluessel = ?');
    $z->execute([$k]);
    $r = $z->fetch();
    if (!$r || $r['bis'] < time()) {
        $db->prepare('INSERT OR REPLACE INTO bremse (schluessel, anzahl, bis) VALUES (?, 1, ?)')->execute([$k, time() + $sekunden]);
        return;
    }
    if ($r['anzahl'] >= $max) fehler('Zu viele Versuche. Bitte warte ein paar Minuten und versuch es dann noch einmal.', 429);
    $db->prepare('UPDATE bremse SET anzahl = anzahl + 1 WHERE schluessel = ?')->execute([$k]);
}

/* ---------- Sitzung ---------- */

function sitzung_anlegen(string $konto_id, bool $merken): void {
    $marke = bin2hex(random_bytes(32));
    $dauer = $merken ? SITZUNG_TAGE_MERKEN * 86400 : SITZUNG_STUNDEN * 3600;
    db()->prepare('INSERT INTO sitzungen (hash, konto_id, ablauf, angelegt_am) VALUES (?,?,?,?)')
        ->execute([hash('sha256', $marke), $konto_id, time() + $dauer, jetzt()]);
    db()->prepare('UPDATE konten SET angemeldet_am = ? WHERE id = ?')->execute([jetzt(), $konto_id]);
    setcookie(SITZUNG_COOKIE, $marke, [
        'expires' => $merken ? time() + $dauer : 0, 'path' => '/', 'secure' => https(),
        'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function sitzung_beenden(): void {
    $marke = (string)($_COOKIE[SITZUNG_COOKIE] ?? '');
    if ($marke !== '') db()->prepare('DELETE FROM sitzungen WHERE hash = ?')->execute([hash('sha256', $marke)]);
    setcookie(SITZUNG_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** Das angemeldete Konto oder null. */
function konto(bool $neu = false): ?array {
    static $k = false;
    if ($k !== false && !$neu) return $k;
    $marke = (string)($_COOKIE[SITZUNG_COOKIE] ?? '');
    if (!preg_match('/^[0-9a-f]{64}$/', $marke)) return $k = null;
    $z = db()->prepare('SELECT k.* FROM sitzungen s JOIN konten k ON k.id = s.konto_id WHERE s.hash = ? AND s.ablauf > ?');
    $z->execute([hash('sha256', $marke), time()]);
    return $k = ($z->fetch() ?: null);
}

function konto_noetig(): array {
    $k = konto();
    if (!$k) fehler('Bitte melde dich zuerst an.', 401, ['anmelden' => true]);
    return $k;
}

function konto_laden(string $id): ?array {
    $z = db()->prepare('SELECT * FROM konten WHERE id = ?');
    $z->execute([$id]);
    return $z->fetch() ?: null;
}

function konto_per_benutzer(string $u): ?array {
    $z = db()->prepare('SELECT * FROM konten WHERE benutzer = ?');
    $z->execute([mb_strtolower(ltrim($u, '@'))]);
    return $z->fetch() ?: null;
}

/* ---------- Marken für Mail-Links (Bestätigen, Passwort, neue Adresse) ---------- */

function marke_anlegen(string $konto_id, string $art, int $sekunden, string $wert = ''): string {
    $m = bin2hex(random_bytes(24));
    db()->prepare('DELETE FROM marken WHERE konto_id = ? AND art = ?')->execute([$konto_id, $art]);
    db()->prepare('INSERT INTO marken (hash, konto_id, art, wert, ablauf) VALUES (?,?,?,?,?)')
        ->execute([hash('sha256', $m), $konto_id, $art, $wert, time() + $sekunden]);
    return $m;
}

/** Löst eine Marke ein (nur einmal). Gibt [konto_id, wert] oder null. */
function marke_einloesen(string $marke, string $art): ?array {
    if (!preg_match('/^[0-9a-f]{48}$/', $marke)) return null;
    $h = hash('sha256', $marke);
    $z = db()->prepare('SELECT konto_id, wert FROM marken WHERE hash = ? AND art = ? AND ablauf > ?');
    $z->execute([$h, $art, time()]);
    $r = $z->fetch();
    if (!$r) return null;
    db()->prepare('DELETE FROM marken WHERE hash = ?')->execute([$h]);
    return [$r['konto_id'], $r['wert']];
}

/* ---------- Geräte (Mail „Neue Anmeldung“) ---------- */

function geraet_name(): string {
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $sys = preg_match('/iPhone|iPad|Android|Macintosh|Windows|Linux/', $ua, $m) ? str_replace('Macintosh', 'Mac', $m[0]) : 'unbekanntes Gerät';
    $br = 'Browser';
    if (preg_match('/Edg\//', $ua)) $br = 'Edge';
    elseif (preg_match('/Firefox\//', $ua)) $br = 'Firefox';
    elseif (preg_match('/Chrome\//', $ua)) $br = 'Chrome';
    elseif (preg_match('/Safari\//', $ua)) $br = 'Safari';
    return "$br auf $sys";
}

/** Merkt sich das Gerät. Gibt true zurück, wenn es neu ist (und das Konto schon andere Geräte kennt). */
function geraet_merken(string $konto_id, bool $erstes = false): bool {
    $name = geraet_name();
    $h = hash('sha256', $konto_id . '|' . $name);
    $z = db()->prepare('SELECT 1 FROM geraete WHERE konto_id = ? AND hash = ?');
    $z->execute([$konto_id, $h]);
    if ($z->fetch()) {
        db()->prepare('UPDATE geraete SET letztes_mal = ? WHERE konto_id = ? AND hash = ?')->execute([jetzt(), $konto_id, $h]);
        return false;
    }
    db()->prepare('INSERT INTO geraete (konto_id, hash, name, erstes_mal, letztes_mal) VALUES (?,?,?,?,?)')->execute([$konto_id, $h, $name, jetzt(), jetzt()]);
    return !$erstes;
}

/* ---------- Ausgabe ---------- */

function rollen(array $k): array {
    $r = json_decode((string)$k['rollen'], true);
    return is_array($r) ? array_values(array_filter($r, 'is_string')) : [];
}

function mail_einst(array $k): array {
    $e = json_decode((string)$k['mail_einst'], true);
    $e = is_array($e) ? $e : [];
    $out = [];
    foreach (MAIL_EINST as $art => $_) $out[$art] = !array_key_exists($art, $e) || (bool)$e[$art];
    return $out;
}

function zaehlen(string $sql, array $p): int {
    $z = db()->prepare($sql);
    $z->execute($p);
    return (int)$z->fetchColumn();
}

/** Das eigene Konto für den Browser. */
function konto_fuer_browser(array $k): array {
    return [
        'user' => $k['benutzer'], 'name' => $k['name'] !== '' ? $k['name'] : $k['benutzer'], 'mail' => $k['email'],
        'bio' => $k['bio'], 'roles' => rollen($k), 'color' => $k['farbe'], 'kiez' => $k['kiez'], 'priv' => (bool)$k['privat'],
        'bestaetigt' => !empty($k['bestaetigt_am']), 'mailEinst' => mail_einst($k), 'mailEinstNamen' => MAIL_EINST,
        'follower' => zaehlen('SELECT COUNT(*) FROM folgen WHERE an = ?', [$k['id']]),
        'folgeIch' => zaehlen('SELECT COUNT(*) FROM folgen WHERE von = ?', [$k['id']]),
        'anfragen' => zaehlen('SELECT COUNT(*) FROM anfragen WHERE an = ?', [$k['id']]),
    ];
}

/** Ein anderes Mitglied, so wie es die angemeldete Person sehen darf. */
function mitglied_fuer_browser(array $m, ?array $ich): array {
    $id = $m['id'];
    $ichId = $ich['id'] ?? '';
    $folge = $ichId !== '' && zaehlen('SELECT COUNT(*) FROM folgen WHERE von = ? AND an = ?', [$ichId, $id]) > 0;
    $angefragt = !$folge && $ichId !== '' && zaehlen('SELECT COUNT(*) FROM anfragen WHERE von = ? AND an = ?', [$ichId, $id]) > 0;
    return [
        'user' => $m['benutzer'], 'name' => $m['name'] !== '' ? $m['name'] : $m['benutzer'], 'bio' => $m['bio'],
        'roles' => rollen($m), 'color' => $m['farbe'], 'kiez' => $m['kiez'], 'priv' => (bool)$m['privat'],
        'follower' => zaehlen('SELECT COUNT(*) FROM folgen WHERE an = ?', [$id]),
        'folgeIch' => zaehlen('SELECT COUNT(*) FROM folgen WHERE von = ?', [$id]),
        'ichFolge' => $folge ? 'ja' : ($angefragt ? 'angefragt' : 'nein'),
        'folgtMir' => $ichId !== '' && zaehlen('SELECT COUNT(*) FROM folgen WHERE von = ? AND an = ?', [$id, $ichId]) > 0,
        'ich' => $ichId === $id,
    ];
}
