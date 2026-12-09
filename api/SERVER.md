# roofmates · Serverteil (Konten, Mails, Folgen-Anfragen)

Stand 09.12.2026. Kurz: roofmates bekommt echte Konten und verschickt seine Mails selbst, genau wie der FAIRkaufsCAMPUS. Die Technik ist dieselbe (PHP, eine SQLite-Datenbank, Versand über Google), aber **vollständig getrennt vom Campus**: eigener Code in diesem Repository, eigene Datenbank, eigene Konten, eigene Konfiguration.

Solange in `api/modus.txt` `vorschau` steht oder kein PHP läuft (GitHub Pages), ändert sich nichts: Die Website läuft als Prototyp weiter, alles nur im Browser.

## Was wo liegt

| Teil | Wo | Was es macht |
|---|---|---|
| Konten, Anmeldung | `api/konto.php`, `api/lib.php` | Registrieren, E-Mail bestätigen, Anmelden, Passwort vergessen/ändern, E-Mail ändern, Profil, E-Mail-Einstellungen, Abbestellen, Feedback, Einladen, Konto löschen |
| Folgen | `api/mitglieder.php` | Mitglieder suchen, Profil ansehen, Folgen, Folgen-Anfragen bei privaten Profilen annehmen oder ablehnen (auch direkt aus der Mail, ohne Anmeldung) |
| Mails | `api/mails.php`, Vorlagen in `api/vorlagen/` | 25 Mails im Retro-Handheld-Look. Liste und Stand: `api/MAILS.md` |
| Datenbank | `api/daten/roofmates.db` (auf dem Server `/opt/fkw/roofmates-daten/`) | Legt sich selbst an. Von außen nicht erreichbar |
| Website | `index.html` | Fragt beim Start `api/konto.php?a=ich`. Antwortet der Server mit JSON, laufen Anmeldung, Profil, Folgen und die Mail-Links über ihn |
| Schalter | `api/modus.txt` | `vorschau` = Serverteil aus · `echt` = an. **Nie löschen**, nur den Inhalt ändern |

Absender aller Mails: `campus@fairkaufswerkstatt.de` mit dem Namen „roofmates“. Antworten auf roofmates-Mails und Feedback landen in diesem Postfach.

## Schritte zur Einrichtung (für Julija)

Nichts davon ist eilig. Ohne diese Schritte bleibt roofmates, wie es ist.

1. **Pull Request mergen.** Ungefährlich: Auf GitHub Pages läuft kein PHP, die Seite bleibt Prototyp.

2. **Code auf den FKW-Server holen.** roofmates läuft im vorhandenen PHP-Dienst `portal-php`, aber in einem eigenen Ordner:
   ```bash
   git clone https://github.com/FAIRkauf/roofmates /opt/fkw/git/roofmates
   rsync -a --delete --exclude='.git/' --exclude='api/config.php' --exclude='api/daten/' \
         /opt/fkw/git/roofmates/ /opt/fkw/roofmates/
   mkdir -p /opt/fkw/roofmates-daten && chown www-data:www-data /opt/fkw/roofmates-daten && chmod 770 /opt/fkw/roofmates-daten
   ```
   Damit spätere Änderungen von selbst ankommen, gehört roofmates in die Übernahme (`/opt/fkw/uebernehmen.sh`), wie das Portal. Dabei nie anfassen: `api/config.php` und `/opt/fkw/roofmates-daten`. Das baue ich gern als Pull Request in `fkw-crm`.

3. **Ordner im PHP-Dienst und in Caddy einhängen** (`/opt/fkw/crm/docker-compose.override.yml`):
   ```yaml
   caddy:
     volumes:
       - /opt/fkw/roofmates:/srv/roofmates:ro
   portal-php:
     volumes:
       - /opt/fkw/roofmates:/srv/roofmates:ro
       - /opt/fkw/roofmates-daten:/srv/roofmates/api/daten
   ```
   Danach `docker compose up -d portal-php caddy`.

4. **Caddy-Block für roofmates.de** (in der Caddyfile neben `portal.fairkaufswerkstatt.de`):
   ```
   roofmates.de, www.roofmates.de {
   	root * /srv/roofmates
   	encode gzip
   	@gesperrt {
   		path /api/lib.php /api/mails.php /api/config.php /api/config.beispiel.php /api/modus.txt
   		path /api/daten /api/daten/* /api/vorlagen /api/vorlagen/* /api/*.md /.git /.git/* /.htaccess /api/.htaccess
   	}
   	respond @gesperrt 404
   	header {
   		Strict-Transport-Security "max-age=31536000"
   		X-Content-Type-Options "nosniff"
   		Referrer-Policy "strict-origin-when-cross-origin"
   	}
   	@seite path / /index.html
   	header @seite Cache-Control "no-cache"
   	php_fastcgi portal-php:9000
   	file_server
   }
   ```

5. **Konfiguration anlegen.** `api/config.beispiel.php` nach `/opt/fkw/roofmates/api/config.php` kopieren und eintragen:
   - `'mail' => ['passwort' => '…']`: das **App-Passwort** von campus@fairkaufswerkstatt.de. Ihr könnt dasselbe wie beim Campus nehmen oder unter myaccount.google.com → Sicherheit → App-Passwörter ein eigenes „roofmates“ anlegen. Ein eigenes lässt sich später einzeln sperren.
   - `'geheimnis'`: 64 zufällige Zeichen (`openssl rand -hex 32`). Damit sind die Links zum Abbestellen und zum Annehmen von Anfragen fälschungssicher.
   - `impressum_url`, `datenschutz_url`, `firmenadresse`: siehe Schritt 8.

6. **Prüfen, bevor die Adresse umzieht.**
   ```bash
   curl --resolve roofmates.de:443:188.245.78.169 https://roofmates.de/api/konto.php?a=ich
   ```
   Richtig ist `Vorschau`. Kommt PHP-Code als Text, fehlt `php_fastcgi` im Caddy-Block.

7. **Adresse umstellen.** Beim Domain-Anbieter von roofmates.de den A-Eintrag von GitHub Pages auf `188.245.78.169` ändern (für `roofmates.de` und `www`). Caddy holt das Zertifikat selbst. Danach in den GitHub-Einstellungen des Repos unter „Pages“ die eigene Domain entfernen.

8. **Vor dem Einschalten: Rechtstexte.** roofmates braucht eine **eigene Datenschutzerklärung** (Konten, Profile, Folgen, Mails über Google) und ein Impressum. Die Adressen in `config.php` eintragen. Jede Mail und die Registrierung verlinken darauf.

9. **Einschalten.** In `api/modus.txt` `echt` eintragen (per Pull Request). Ab dann gibt es echte Konten. Einmal selbst registrieren, die Bestätigungsmail anklicken, Profil privat stellen, mit einem zweiten Konto eine Anfrage schicken und sie aus der Mail heraus annehmen.

**Notbremse:** `vorschau` in `api/modus.txt`. Die Seite läuft dann sofort wieder als Prototyp. Die Konten bleiben in der Datenbank erhalten.

**Protokoll:** `/opt/fkw/roofmates-daten/protokoll.txt`. Fehlt das App-Passwort, verschickt roofmates nichts und schreibt das dort hinein.

## Gut zu wissen

- **Bisherige Prototyp-Konten** lagen nur im Browser der jeweiligen Person. Sie können nicht übernommen werden. Wer schon getestet hat, registriert sich einmal neu.
- **Beiträge, Antworten, Treffen und Nachrichten** liegen in Etappe 1 weiterhin nur im Browser. Deshalb kommen die Mails dazu (Antworten, Abzeichen, Treffen, Wochenreport) erst mit Etappe 2 und 3. Die Vorlagen sind schon fertig (`api/MAILS.md`).
- **Sicherheit:** Passwörter nur als Hash (`password_hash`). Anmelde-Cookie `httponly`, `secure`, `SameSite=Lax`. Jede Änderung braucht den Kopf `X-Roofmates` (Schutz vor fremden Seiten). Bremsen gegen Durchprobieren bei Anmelden, Registrieren und Passwort vergessen. „Passwort vergessen“ verrät nicht, ob es eine Adresse gibt.
- **Auf dem eigenen Rechner testen:** `echo echt > api/modus.txt && php -S localhost:8080`, dann `http://localhost:8080` öffnen. Die Mails landen als Datei in `api/daten/mails/`. Vor dem Hochladen `modus.txt` wieder auf `vorschau` setzen.
