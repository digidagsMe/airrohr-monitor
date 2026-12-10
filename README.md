# AirRohr-Monitor

Sammelt die Messwerte des Feinstaubsensors über die öffentliche
Sensor.Community-API, speichert sie dauerhaft in einer SQLite-Datei und
zeigt sie in einem scrollbaren Graphen mit Markierung der Ausfallzeiten.

Wichtig: Die Abfrage läuft gegen die Server von Sensor.Community, **nicht**
gegen den Sensor selbst. Sie verbraucht daher **kein Datenvolumen der
1NCE-SIM**, egal wie oft du das Dashboard aufrufst.

---

## Voraussetzungen

- PHP 7.4 oder neuer
- PDO-SQLite (`pdo_sqlite`) – auf praktisch jedem Webspace vorhanden
- cURL **oder** `allow_url_fopen`
- Ein Verzeichnis, in das PHP schreiben darf

Prüfen kannst du das mit einer Datei `test.php` mit dem Inhalt
`<?php phpinfo();` – suche dort nach `pdo_sqlite` und `curl`.

---

## Installation

1. Den kompletten Ordner `airrohr-monitor` auf den Webspace hochladen,
   z. B. nach `/httpdocs/airrohr-monitor/`.

2. Das Unterverzeichnis `data/` beschreibbar machen:

   ```
   chmod 775 data
   ```

   Bei manchen Hostern muss es `777` sein. Die mitgelieferte
   `data/.htaccess` verhindert, dass die Datenbank über das Web
   abrufbar ist.

3. `config.example.php` als `config.php` kopieren, öffnen und anpassen.
   `config.php` steht in `.gitignore` und kommt nie ins Repository –
   Sensor-IDs und Token bleiben so nur auf dem Server:

   - `sensor_id` – **die Sensor-ID, nicht die Node-ID** (siehe Kasten unten)
   - `expected_send_interval_minutes` – das, was du im AirRohr-Webinterface
     als „Messintervall" eingestellt hast
   - `web_cron_token` – **unbedingt** durch ein eigenes Geheimnis ersetzen
   - `public_title` und `project_intro` – Titel und Beschreibung der Seite

4. Im Browser öffnen: `https://dein-server/airrohr-monitor/`

Beim ersten Aufruf ist der Graph leer – die API liefert nur die Messwerte
der letzten fünf Minuten. Die Historie baut sich ab jetzt auf.

---

## ⚠ Node-ID ist nicht Sensor-ID

Bei Sensor.Community gibt es zwei verschiedene Nummern, und sie werden
leicht verwechselt:

| | wo sie steht | wofür |
|---|---|---|
| **Node-ID** | in der URL `devices.sensor.community/sensors/`**`59366`**`/data` | Verwaltungsportal |
| **Sensor-ID** | auf ebendieser Seite im Feld **„Sensor ID"** unter „Feinstaub-Sensor SDS011" | **die Daten-API – diese gehört in `config.php`** |

Der Haken: Trägst du die Node-ID ein, meldet die API **keinen Fehler**. Sie
liefert brav Daten – nur eben die eines fremden Sensors, der zufällig
dieselbe Nummer als Sensor-ID hat. Der Monitor zeigt dann dauerhaft „online"
und plausible Werte, die nichts mit deinem Gerät zu tun haben.

Deshalb prüft der Monitor das inzwischen selbst:

- `collect.php` vergleicht die konfigurierte ID mit der ID in der
  API-Antwort und **speichert im Konfliktfall nichts**, sondern schreibt
  einen deutlichen Hinweis ins Abfrageprotokoll.
- `diag.php` zeigt unter „Identitätsprüfung" die gemeldete Sensor-ID, den
  Sensortyp und den Standort.

Kontrolliere nach jeder ID-Änderung, ob die Werte in `diag.php` zu denen
auf `devices.sensor.community` passen.

Hast du versehentlich fremde Daten gesammelt, leere die Datenbank mit
`reset.php` (siehe unten) – sonst bleibt die falsche Historie im Graphen.

---

## Pflege über GitHub

Änderungen werden im Repository gemacht. Bei jedem Push auf `main` lädt
die GitHub Action `.github/workflows/deploy.yml` die geänderten Dateien
per FTPS auf den Webspace. `config.php` und die Datenbank in `data/`
werden dabei nie hochgeladen oder überschrieben – sie existieren nur auf
dem Server.

Einrichtung einmalig:

1. Im KAS einen eigenen FTP-Benutzer anlegen, der nur auf den Ordner
   `airrohr-monitor` zugreifen darf.
2. Im Repository unter *Settings → Secrets and variables → Actions* die
   Secrets `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` und
   `FTP_SERVER_DIR` (beim eigenen FTP-Benutzer: `./`) anlegen.
3. Unter *Actions → Deploy zu ALL-INKL → Run workflow* einen Probelauf
   starten (*dry run* ist vorausgewählt) und im Protokoll prüfen, welche
   Dateien hochgeladen würden.
4. Passt alles, den Workflow einmal ohne *dry run* ausführen. Danach
   genügt ein Push.

Die Action legt im Zielordner die Datei `.ftp-deploy-sync-state.json` an.
Darüber erkennt sie, was sich geändert hat – nicht löschen.

---

## Seiten

| Adresse | Datei | Inhalt |
|---|---|---|
| `/` | `index.php` | Live-Messwerte, Diagramme, Ausfallstatistik |
| `/aufbau` | `aufbau.php` | Bauteile, Datenweg, Mobilfunk-Tipps |
| `/fehlersuche` | `fehlersuche.php` | Fehlertagebuch mit Zeitleiste |
| `/feinstaub` | `feinstaub.php` | Feinstaub erklärt, Grenzwerte |

Kurze Adressen ohne `.php` regelt die `.htaccess`. Kopf, Navigation und
Fußzeile kommen aus `inc/layout.php`, die Gestaltung aus `assets/style.css`.

**Phasen und Ereignisse** (Standorte, ungültige Messwerte, Reparaturen)
stehen in `phasen.php`. Sie werden im Diagramm eingezeichnet und auf der
Seite Fehlersuche als Zeitleiste ausgegeben. Einträge mit `'draft' => true`
bleiben unsichtbar, bis sie bestätigt sind.

---

## Archiv-Import

`import_archive.php` trägt Messwerte aus `archive.sensor.community` nach –
für die Zeit vor dem Monitor und für Lücken, in denen nur die Live-API
gestört war. Er arbeitet tageweise, merkt sich den Stand in der Tabelle
`archive_days` und setzt abgebrochene Läufe fort.

Auch die Vergleichsstationen (`reference_climate` in `config.php`, Tabelle
`ref_climate`) werden so nachgetragen – als Art `ref:<Sensor-ID>`. Ihre
Luftfeuchte erscheint auf der Seite Fehlersuche im Abschnitt
„Luftfeuchte hängt bei 100 % fest“ neben der eigenen.

Einmalig im Browser, lädt sich selbst neu, bis alles erledigt ist:

```
https://DEINE-DOMAIN/airrohr-monitor/import_archive.php?token=DEIN-TOKEN&auto=1
```

Optional als nächtlicher KAS-Cronjob (z. B. täglich 4 Uhr), um Lücken der
Vortage aufzufüllen:

```
https://DEINE-DOMAIN/airrohr-monitor/import_archive.php?token=DEIN-TOKEN&quiet=1
```

Startdaten in `config.php`: `archive_start` (Feinstaubsensor) und
`archive_start_climate` (BME280). Fehlen sie, gelten 11.01.2026 bzw.
11.08.2026.

---

## Datensammlung einrichten

Ohne regelmäßigen Auslöser sammelt der Monitor nur, wenn jemand das
Dashboard geöffnet hat. Für eine Station, die auch nachts und am
Wochenende beobachtet werden soll, reicht das nicht.

### Weg A – Cronjob bei ALL-INKL (empfohlen)

ALL-INKL ruft Cronjobs **per HTTP(S)** auf, nicht als Shell-Befehl. Es
wird also eine URL eingetragen, kein `php`-Aufruf.

1. Im [KAS](https://kas.all-inkl.com/login) anmelden
2. Menü **Tools** → rechts **Cronjobs** → **Cronjob anlegen**
3. Bei **Protokoll / Pfad** eintragen:

   ```
   https://dein-server/airrohr-monitor/collect.php?token=DEIN-TOKEN&quiet=1
   ```

4. **Ausführungsintervall**: alle **5 Minuten**
5. **E-Mail-Adresse**: hier deine Adresse eintragen – siehe unten
6. Speichern

Das Cron-Intervall und `poll_interval_minutes` in `config.php` müssen
übereinstimmen – beide stehen auf `5`.

Cronjobs stehen nicht in jedem ALL-INKL-Tarif zur Verfügung. Ab
*Privat Plus* sind sie enthalten, im *Privat*-Tarif als Zusatzoption
bestellbar.

### E-Mail-Alarm gratis dazu

ALL-INKL verschickt die Ausgabe eines Cronjobs per E-Mail, sofern eine
Adresse eingetragen ist und das Skript etwas ausgibt.

Genau dafür ist der Parameter **`quiet=1`** da: Im Normalbetrieb gibt
`collect.php` dann nichts aus – also keine Mail. Ausgegeben wird nur bei
einem **Zustandswechsel**:

- die Station meldet sich nicht mehr → eine Mail
- die Station liefert wieder → eine Mail

Also zwei Mails pro Ausfall, nicht alle fünf Minuten eine. Ohne `quiet=1`
würdest du im Minutentakt zugemüllt.

### Weg B – ohne Cronjob

Lass `'collect_on_view' => true` stehen. Dann holt jeder Aufruf des
Dashboards die Daten nach, sofern das Intervall abgelaufen ist. Ein
offener Browser-Tab lädt sich jede Minute selbst nach und wirkt so wie
ein Cronjob – aber nur, solange er offen ist und der Rechner wach.

Lücken ohne Abfrage werden im Graphen **grau** markiert statt rot, weil
der Monitor ehrlich nicht weiß, ob der Sensor in dieser Zeit lief.

---

## Zweiter Sensor: BME280

Hat deine Station zusätzlich einen BME280 (Temperatur, Luftfeuchte,
Luftdruck), trage dessen **eigene Sensor-ID** in `config.php` unter
`sensor_id_climate` ein. Steht dort `0`, bleibt die gesamte
Klima-Anzeige ausgeblendet.

Achtung: Der BME280 hat bei Sensor.Community eine andere Sensor-ID als
der SDS011. Beide gehören zur selben Station, sind dort aber getrennte
Komponenten.

Ist die ID eingetragen, kommen hinzu:

- zwei Karten oben: **Temperatur** und **Luftfeuchte**
- ein zweites Diagramm mit beiden Verläufen (Temperatur links,
  Luftfeuchte rechts)
- **blau hinterlegte Bereiche im Feinstaub-Diagramm** für Zeiträume über
  `humidity_flag_threshold` Prozent Luftfeuchte

Der letzte Punkt ist der eigentliche Nutzen. Optische Feinstaubsensoren
wie der SDS011 können ein Staubkorn nicht von einem angequollenen
Wassertröpfchen unterscheiden. Bei hoher Luftfeuchte messen sie deshalb
systematisch zu hoch. Die blauen Bereiche zeigen dir, welchen
PM-Spitzen du trauen kannst und welchen nicht.

Ein reiner **BMP280** liefert keine Luftfeuchte. Dann bleibt die
Feuchte-Anzeige leer und es werden keine blauen Bereiche gezeichnet;
Temperatur und Luftdruck funktionieren trotzdem.

Der Abruf des zweiten Sensors läuft im selben Takt wie der erste und in
einem eigenen Fehlerbereich: Ein Problem mit dem BME280 kann die
Feinstauberfassung nicht stören.

---

## Die drei Intervalle – und wie sie zusammenspielen

Es gibt drei Zeitangaben, die man leicht verwechselt:

| Was | Wo eingestellt | Bei diesem Aufbau |
|---|---|---|
| **Sendeintervall** des Sensors | AirRohr-Weboberfläche → *Weitere Einstellungen* → *Messintervall* (Sekunden) | 600 s = 10 min |
| **Abfrageintervall** des Monitors | `config.php` → `poll_interval_minutes` **und** das Cron-Intervall | 5 min |
| **API-Fenster** von Sensor.Community | fest vorgegeben | 5 min |

Die API liefert immer nur die Messwerte der **letzten fünf Minuten**. Ein
Messwert ist also genau fünf Minuten lang abrufbar – danach ist er für den
Monitor verloren.

**Das Abfrageintervall darf 5 Minuten nicht überschreiten.** Bei genau 5
Minuten deckt sich die Abfrage exakt mit dem Fenster – das reicht, kann
aber bei einem verspäteten Cron-Lauf einzelne Messwerte kosten. Für die
Ausfallerkennung ist das unerheblich, weil dafür das Alter des letzten
Messwerts zählt und nicht die Vollständigkeit der Reihe. Doppelte Abrufe
schaden nicht, sie werden über den Zeitstempel verworfen.

### Leere Antworten sind normal

Sendet der Sensor alle 10 Minuten, das API-Fenster ist aber nur 5 Minuten
breit, dann kommt **etwa jede zweite Abfrage leer zurück**. Das ist kein
Ausfall.

Die Frühwarnung richtet sich deshalb nach dem **Alter des letzten
Messwerts** und nicht nach der Zahl leerer Abfragen:

- älter als 1,5 × Sendeintervall → Status *verzögert* (gelb)
- älter als `expected_send_interval_minutes` × `outage_factor` → *offline* (rot)

Bei 10 Minuten Sendeintervall heißt das: gelb nach 15 Minuten, rot nach 30.

### Wichtig beim Ändern

Änderst du das Messintervall am Sensor, musst du
`expected_send_interval_minutes` in `config.php` mit anpassen. Sonst
meldet der Monitor Ausfälle, die es nicht gibt – oder erkennt echte zu
spät.

---

## Wie Ausfälle erkannt werden

Eine Lücke gilt als Ausfall, wenn zwischen zwei Messwerten mehr Zeit liegt
als `expected_send_interval_minutes × outage_factor`.

Bei den Voreinstellungen (10 Minuten Sendeintervall, Faktor 3) ist das nach
30 Minuten ohne Wert der Fall.

Der Monitor unterscheidet dabei zwei Fälle:

| Farbe | Bedeutung |
|---|---|
| **rot** | In dieser Zeit wurde abgefragt, der Sensor lieferte aber nichts. Echter Ausfall. |
| **grau** | In dieser Zeit fand kaum oder keine Abfrage statt. Der Ausfall kann auch am Monitor liegen. |

Diese Unterscheidung ist wichtig, damit du nicht dem Sensor anlastest, was
ein ausgefallener Cronjob war.

---

## Suchmaschinen

Die Seite ist für die Indexierung vorbereitet. **Ein Eintrag ist dafür
zwingend**: `canonical_url` in `config.php` – die vollständige öffentliche
Adresse ohne abschließenden Schrägstrich, z. B.
`https://www.deine-domain.de/airrohr-monitor`. Ohne diesen Wert fehlen
Canonical-Tag und Sitemap.

Weitere Felder in `config.php`: `indexable`, `public_title`,
`public_heading`, `meta_description`, `place_name` sowie die vier
`link_*`-Angaben für die Fußzeile.

### Was eingebaut ist

- **Serverseitig gerenderte Messwerte.** Suchmaschinen führen kein
  JavaScript aus. Die aktuellen Werte, der Zeitstempel und der gesamte
  Text stehen deshalb direkt im HTML.
- **Rund 1200 Wörter redaktioneller Text** zu Feinstaub, PM2.5/PM10,
  Grenzwerten, den Grenzen der Messmethode und dem Projekt. Das ist der
  eigentlich wirksame Teil – Struktur allein rankt nicht.
- **Strukturierte Daten** nach schema.org (`Dataset` und `WebPage`) mit
  Messgrößen, Einheiten, Ort und Zeitbezug.
- **Meta-Angaben**: Description, Canonical, Open Graph, Twitter Card.
- **Semantische Gliederung**: eine `<h1>`, darunter `<header>`, `<main>`,
  `<article>`, `<footer>`, Abschnitte mit `<section>` und `<time>`-Angaben.
- **Ladezeit**: Diagramm-Bibliotheken mit `defer`, `preconnect` zum CDN.
- **`sitemap.php`** – XML-Sitemap, deren `lastmod` dem jüngsten Messwert
  entspricht.

### robots.txt

Die Datei `robots.txt.vorlage` gehört als `robots.txt` in das
**Wurzelverzeichnis der Domain**, nicht in diesen Ordner. Sie schließt
`collect.php`, `diag.php`, `reset.php` und `data/` vom Index aus und
verweist auf die Sitemap. Existiert dort bereits eine `robots.txt`,
ergänze nur die `Sitemap:`-Zeile.

### Danach

Die Seite in der [Google Search Console](https://search.google.com/search-console)
und den [Bing Webmaster Tools](https://www.bing.com/webmasters) anmelden und
die Sitemap dort einreichen. Ohne diesen Schritt dauert die Aufnahme
deutlich länger.

Realistische Erwartung: Für allgemeine Begriffe wie „Feinstaub“ ist die
Konkurrenz erdrückend. Chancen bestehen bei längeren, spezifischen
Suchanfragen – etwa „Feinstaub Messstation Schulprojekt Berlin“ oder
„Feinstaubsensor Unterricht Sensor Aktor“. Eingehende Links, vor allem von
digidags.org auf diese Seite, wirken dabei stärker als jede weitere
technische Maßnahme.

---

## Sichtbarkeit der Sensordaten

Die Option `show_sensor_details` in `config.php` steht standardmäßig auf
`false`. In diesem Zustand erscheinen **Sensorbezeichnung, Sensor-ID,
Standort und der Link zu Sensor.Community weder auf der Seite noch im
HTML-Quelltext**. Die `sensor_id` wird ausschließlich serverseitig für den
API-Abruf verwendet und niemals an den Browser ausgeliefert.

Zusätzlich setzt die Seite `robots: noindex, nofollow`.

Willst du die Angaben später wieder zeigen, setze `show_sensor_details` auf
`true` und trage bei `sensor_label` die gewünschte Bezeichnung ein.

Wichtig: `config.php` liegt im Webverzeichnis. Solange PHP korrekt läuft,
wird sie ausgeführt und nicht ausgeliefert. Falls dein Hoster PHP jemals
deaktiviert, wäre der Inhalt lesbar – wer ganz sichergehen will, legt
`config.php` und `lib.php` eine Ebene oberhalb des Webverzeichnisses ab und
passt die `require`-Pfade an.

---

## Ausfall-Statistik

Unter dem Messwert-Graphen findest du vier Kennzahlen und zwei Diagramme.
Sie beziehen sich immer auf den oben gewählten Zeitraum.

| Kennzahl | Bedeutung |
|---|---|
| **Verfügbarkeit** | Anteil der Zeit mit Daten. Grün ab 99 %, gelb ab 95 %. |
| **Ausfälle** | Anzahl und Schnitt pro Tag |
| **Typische Dauer** | Median – aussagekräftiger als der Mittelwert, den ein einzelner langer Ausfall verzerrt |
| **Längster Ausfall** | plus Gesamtzeit ohne Daten |

**Ausfallzeit nach Tageszeit** summiert alle Ausfallminuten über 24
Stundenbalken. Lange Ausfälle werden dabei stundenweise aufgeteilt, nicht
nur ihrer Startstunde zugeschlagen. Das Muster ist der eigentliche Hinweis:

- Ausschlag am **Nachmittag** → Verdacht auf Hitze
- **immer dieselbe Stunde** → regelmäßiger Vorgang, etwa LTE-Neuaufbau des Routers
- **gleichmäßig verteilt** → eher Stromversorgung oder WLAN-Reichweite

**Ausfallzeit pro Tag** zeigt die Entwicklung – ob ein Eingriff wie ein
neues Netzteil etwas gebracht hat.

Wichtig: In die Statistik gehen nur Ausfälle vom Typ *Sensor* ein. Lücken,
in denen der Monitor selbst nicht lief, würden das Bild verfälschen und
bleiben außen vor.

---

## Bedienung des Graphen

- **Zeitraum** oben umschalten: 1 Std bis „alles"
- **Zoomen**: Mausrad oder Pinch-Geste
- **Zoom zurücksetzen**: Schaltfläche rechts oben

Zum **Verschieben** der Zeitachse gibt es vier Wege – nimm den, der dir
liegt:

| Weg | Bedienung |
|---|---|
| Schieberegler | unter dem Graphen, verschiebt das Fenster über den ganzen Zeitraum |
| Schaltflächen | ◀ ▶ springen ein halbes Fenster, ⏮ ⏭ an den Anfang bzw. zum aktuellsten Wert |
| Trackpad | waagrecht mit zwei Fingern wischen |
| Tastatur | ← und → verschieben um ein Viertel, Pos1 und Ende springen an den Rand |

Ziehen mit gedrückter Maustaste funktioniert auch, reagiert jetzt aber
schon nach 2 Pixeln statt erst nach 10.

Solange der gesamte Zeitraum ins Bild passt, sind Regler und
Schaltflächen ausgegraut – es gibt dann nichts zu verschieben. Zoome
erst hinein.
- Die Karten oben zeigen immer den **aktuellsten** Wert, unabhängig vom Zoom
- Die Seite lädt die Daten automatisch jede Minute nach

---

## Dateien

| Datei | Zweck |
|---|---|
| `config.example.php` | Vorlage für die Einstellungen (im Repository, ohne echte IDs und Token) |
| `config.php` | Einstellungen – die einzige Datei, die du normalerweise anfasst (nicht im Repository) |
| `lib.php` | Datenbank, API-Abruf, Ausfallberechnung |
| `collect.php` | Sammler für Cronjob oder Web-Cron |
| `index.php` | Dashboard und JSON-Schnittstelle |
| `diag.php` | Diagnose: rohe API-Antwort, Identitätsprüfung, letzte Abfragen |
| `reset.php` | Leert die Datenbank (nach ID-Korrektur nötig) |
| `sitemap.php` | XML-Sitemap für Suchmaschinen |
| `robots.txt.vorlage` | Vorlage – gehört ins Wurzelverzeichnis der Domain |
| `data/airrohr.sqlite` | Die gesammelten Messwerte (wird automatisch angelegt) |
| `archiv/` | Sicherungen des Webspace samt Datenbank – wird nicht hochgeladen |
| `tools/mac/` | Skripte für die Wartung vor Ort am Mac – wird nicht hochgeladen |

Die SQLite-Datei ist deine Historie. Sichere sie, bevor du den Ordner
überschreibst.

---

## Fehlersuche

### diag.php – zeigt alles auf einen Blick

```
https://dein-server/airrohr-monitor/diag.php?token=DEIN-TOKEN
```

oder auf der Kommandozeile `php diag.php`. Ausgegeben werden:

- ob cURL, `allow_url_fopen` und `pdo_sqlite` verfügbar sind
- die **rohe API-Antwort**, live abgerufen, mit Anzahl der Einträge
- der berechnete Status inkl. Alter des letzten Werts und Schwelle
- die letzten 15 Abfrageversuche mit HTTP-Code und Hinweis
- die letzten 10 gespeicherten Messwerte
- alle erkannten Ausfälle der letzten 7 Tage

Steht dort `Eintraege: 0`, liefert Sensor.Community aktuell nichts – dann
liegt es am Sensor, nicht am Monitor.

### collect.php

```
php collect.php --force
```

Gibt eine JSON-Zeile mit `ok`, `http_code`, `new_rows` und ggf. `note` aus.

Typische Meldungen:

- `"note":"API antwortete, lieferte aber keine Messwerte"` – der Sensor hat
  in den letzten 5 Minuten nichts hochgeladen. Genau der Fall, den du
  beobachten willst.
- `"note":"HTTP 404"` – die `sensor_id` stimmt nicht.
- `Datenverzeichnis nicht beschreibbar` – Rechte auf `data/` prüfen.
