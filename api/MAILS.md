# roofmates · Alle Mails

Die Vorlagen liegen in `api/vorlagen/`. Der Betreff steht im `<title>` der Vorlage, die Textfassung entsteht beim Versand. Platzhalter heißen `{{name}}`, alle Links führen auf `{{basis}}/?a=…` (siehe unten).

**Aktiv** heißt: Der Server verschickt die Mail schon (sobald `api/modus.txt` auf `echt` steht). Die übrigen Vorlagen sind fertig, ihre Auslöser kommen mit den nächsten Etappen, weil Beiträge, Treffen und Nachrichten noch nur im Browser liegen.

Abbestellbar sind nur Benachrichtigungen (Spalte „Art“). Mails zu Konto und Sicherheit kommen immer.

| Nr | Datei | Betreff | Wann | Stand | Art |
|---|---|---|---|---|---|
| 01 | `01-email-bestaetigen.html` | Drück START: Bestätige deine E-Mail-Adresse | Registrieren | **aktiv** | Pflicht |
| 02 | `02-willkommen.html` | Willkommen unter dem Dach, {{vorname}}! | Klick auf den Link in Mail 01 | **aktiv** | Pflicht |
| 03 | `03-passwort-zuruecksetzen.html` | Neues Passwort für roofmates | „Passwort vergessen?“ | **aktiv** | Pflicht |
| 04 | `04-passwort-geaendert.html` | Dein roofmates-Passwort wurde geändert | Passwort neu gesetzt oder geändert | **aktiv** | Pflicht |
| 05 | `05-neue-email-bestaetigen.html` | Bestätige deine neue E-Mail-Adresse | E-Mail-Adresse ändern (geht an die neue Adresse) | **aktiv** | Pflicht |
| 06 | `06-neue-anmeldung.html` | Neue Anmeldung bei roofmates | Anmeldung mit einem unbekannten Gerät oder Browser | **aktiv** | Pflicht |
| 07 | `07-konto-geloescht.html` | Dein roofmates-Konto wurde gelöscht | Konto löschen | **aktiv** | Pflicht |
| 08 | `08-neue-antwort.html` | {{antwort_name}} hat auf deine Frage geantwortet | Jemand antwortet auf eine Frage des Mitglieds. | Etappe 2 | Antworten |
| 09 | `09-expertenantwort.html` | Ein verifizierter Experte hat auf deine Frage geantwortet | Ein verifizierter Experte der FAIRkaufswerkstatt antwortet auf eine Frage des Mitglieds. | Etappe 2 | Antworten |
| 10 | `10-erwaehnung.html` | {{name}} hat dich erwähnt | Das Mitglied wird mit @Benutzername in einem Beitrag oder einer Antwort erwähnt. | Etappe 2 | Antworten |
| 11 | `11-neuer-follower.html` | {{follower_name}} folgt dir jetzt | Jemand folgt einem öffentlichen Profil (einmal je Person) | **aktiv** | Follower |
| 12 | `12-follower-anfrage.html` | {{follower_name}} möchte dir folgen | Jemand möchte einem privaten Profil folgen (höchstens einmal am Tag je Person) | **aktiv** | Follower |
| 13 | `13-neue-nachricht.html` | Neue Nachricht von {{absender_name}} | Das Mitglied bekommt eine private Nachricht (höchstens eine Mail pro Stunde und Absender). | Etappe 2 | Nachrichten |
| 14 | `14-frage-unbeantwortet.html` | Deine Frage wartet noch auf eine Antwort | Eine Frage ist nach 3 Tagen noch unbeantwortet (einmalig pro Frage). | Etappe 3 | Antworten |
| 15 | `15-abzeichen-erhalten.html` | Neues Abzeichen: {{abzeichen_name}} | Neue Stufe bei Hilfsbereitschaft (10, 50, 150 Zustimmungen) oder Aktivität (4, 12, 26 aktive Wochen). | Etappe 3 | Abzeichen |
| 16 | `16-kiezkenner.html` | LEVEL UP! Du bist jetzt Kiezkenner*in in {{kiez}} | Das Mitglied wird Kiezkenner*in (10 Kommentare mit zusammen 25 Herzen im Kiez oder 5 besuchte Treffen). | Etappe 3 | Abzeichen |
| 17 | `17-treffen-neu-im-kiez.html` | Neues Treffen in {{stadtteil}}: {{treffen_titel}} | In einem abonnierten Kiez wird ein neues Treffen angelegt. | Etappe 2 | Treffen |
| 18 | `18-treffen-zusage.html` | Du bist dabei: {{treffen_titel}} | Das Mitglied klickt bei einem Treffen auf „Ich bin dabei“. | Etappe 2 | Pflicht |
| 19 | `19-treffen-erinnerung.html` | Morgen: {{treffen_titel}} in {{stadtteil}} | 24 Stunden vor einem Treffen, für alle mit Zusage. | Etappe 2 | Treffen |
| 20 | `20-treffen-warst-du-dabei.html` | Warst du beim Treffen dabei? | Am Tag nach einem Treffen, für alle mit Zusage. | Etappe 2 | Treffen |
| 21 | `21-treffen-abgesagt.html` | Abgesagt: {{treffen_titel}} | Der Organisator sagt ein Treffen ab, an alle mit Zusage. | Etappe 2 | Pflicht |
| 22 | `22-kiez-wochenreport.html` | Deine Woche in {{stadtteil}} | Wöchentlich (z. B. sonntags, 10 Uhr) an alle, die einen Kiez abonniert haben. | Etappe 3 | Wochenreport |
| 23 | `23-einladung.html` | {{einlader_name}} lädt dich zu roofmates ein | „Freunde einladen“ (einmal je Adresse) | **aktiv** | Pflicht |
| 24 | `24-feedback-erhalten.html` | Danke für dein Feedback! (#{{ticket_nr}}) | „Feedback“ (Kopie an die Person, Mail ans Team) | **aktiv** | Pflicht |
| 25 | `25-beitrag-ausgeblendet.html` | Dein Beitrag wurde ausgeblendet | Ein Beitrag wird nach Meldungen, durch die Moderation oder wegen vieler negativer Stimmen ausgeblendet. | Etappe 3 | Pflicht |

## Links in den Mails

Alle Links öffnen die Website mit `?a=…`. Die Seite erledigt die Aktion und räumt die Adresse danach auf.

| Link | Was passiert |
|---|---|
| `?a=bestaetigen&m=…` | E-Mail-Adresse bestätigen (Mail 01), danach Mail 02 |
| `?a=passwort&m=…` | Fenster „Neues Passwort festlegen“ (Mail 03) |
| `?a=email&m=…` | Neue E-Mail-Adresse übernehmen (Mail 05) |
| `?a=passwort-vergessen` | Anmelden mit Hinweis auf „Passwort vergessen?“ (Mails 04, 06) |
| `?a=anfrage-annehmen&id=…&t=…` · `?a=anfrage-ablehnen&id=…&t=…` | Folgen-Anfrage beantworten, auch ohne Anmeldung (Prüfsumme `t`) (Mail 12) |
| `?a=profil&u=…` · `?a=folgen&u=…` | Profil eines Mitglieds öffnen bzw. zurückfolgen (Mail 11) |
| `?a=abbestellen&k=…&c=…&t=…` | Eine Art von Benachrichtigungen abbestellen, ohne Anmeldung |
| `?a=einstellungen` | E-Mail-Einstellungen (SELECT-Knopf in jeder Mail) |
| `?a=registrieren&von=…` | Registrieren über eine Einladung (Mail 23) |
| `?a=hilfe` · `?a=regeln` · `?a=datenschutz` | Feedback, Community-Richtlinien, Datenschutz |
| `?a=beitrag` · `nachricht` · `treffen` · `zusagen` · `absagen` · `kalender` · `dabei` · `nicht-dabei` · `kiez` · `widerspruch` | Führen vorerst auf die passende Seite. Die Aktionen selbst kommen mit Etappe 2 und 3 |

## Vor dem Start klären

1. **Einladung (23):** Empfehlungsmails, die ein Anbieter auf Wunsch eines Mitglieds verschickt, gelten in Deutschland nach BGH-Rechtsprechung als Werbung ohne Einwilligung. Im Fenster „Freunde einladen“ gibt es deshalb zusätzlich einen Link zum selbst Teilen. Bitte rechtlich prüfen, bevor ihr den Mail-Versand nutzt.
2. **Konto löschen (07):** Der Text sagt, dass öffentliche Beiträge ohne Namen stehen bleiben. Das muss zur Datenschutzerklärung passen.
3. **Moderation (25):** Nach dem Digital Services Act braucht eine Sperrung Begründung, Angabe zur automatischen Entscheidung und einen Weg zum Widerspruch. Ist in der Vorlage, kommt mit Etappe 3.
