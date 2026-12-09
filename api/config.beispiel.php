<?php
/* =============================================================
   Konfiguration des roofmates-Serverteils

   1. Diese Datei kopieren und die Kopie  config.php  nennen
      (auf dem Server: /opt/fkw/roofmates/api/config.php).
   2. Die Werte unten eintragen.
   3. config.php NIE in ein Repository legen: Sie enthält das Mail-Passwort.

   Getrennt vom FAIRkaufsCAMPUS: eigene Datei, eigene Datenbank.
   ============================================================= */

if (!defined('ROOFMATES')) { http_response_code(404); exit; }

return [
    // Adresse der Website, ohne Schrägstrich am Ende. Daraus entstehen alle Links in den Mails.
    'basis_url' => 'https://roofmates.de',

    // Mails gehen über das Google-Konto campus@fairkaufswerkstatt.de raus, mit dem Absendernamen „roofmates“.
    // Es fehlt nur das App-Passwort. Es darf dasselbe sein wie beim Campus
    // (myaccount.google.com → Sicherheit → App-Passwörter), oder ihr legt ein eigenes „roofmates“ an.
    'mail' => [
        'passwort'      => '',
        // Voreingestellt (nur bei Bedarf ändern):
        // 'host' => 'smtp.gmail.com', 'port' => 465, 'sicherheit' => 'ssl',
        // 'benutzer' => 'campus@fairkaufswerkstatt.de', 'absender' => 'campus@fairkaufswerkstatt.de',
        // 'absender_name' => 'roofmates',
        // 'antwort_an' => 'campus@fairkaufswerkstatt.de',  // wohin Antworten auf roofmates-Mails gehen
        // 'team' => 'campus@fairkaufswerkstatt.de',        // wohin Feedback geht
        // 'modus' => 'datei',                              // nur zum Testen: Mails als Datei in api/daten/mails
    ],

    // Geheimer Schlüssel für die Links in den Mails (Abbestellen, Anfrage annehmen).
    // Mindestens 32 zufällige Zeichen, z. B.: openssl rand -hex 32
    // Leer lassen geht auch: Dann legt roofmates selbst einen in api/daten/geheimnis.txt an.
    'geheimnis' => '',

    // Werden in jeder Mail verlinkt. roofmates braucht eine EIGENE Datenschutzerklärung.
    'impressum_url'   => 'https://www.fairkaufswerkstatt.de/impressum',
    'datenschutz_url' => 'https://roofmates.de/?a=datenschutz',
    'firmenadresse'   => 'roofmates · eine Community der FAIRkaufswerkstatt',
];
