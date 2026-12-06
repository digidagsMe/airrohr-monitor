# Archiv

Sicherungen, die nicht zum laufenden Code gehören. Dieser Ordner wird
**nicht** auf den Webspace hochgeladen (siehe `exclude` in
`.github/workflows/deploy.yml`).

## 2026-12-06_webspace-sicherung_airrohr-monitor.zip

Kompletter Stand des Webspace-Ordners `airrohr-monitor`, per FTP am
6. Dezember 2026 heruntergeladen – unmittelbar bevor die Seite zum ersten
Mal per GitHub Action aus diesem Repository ausgeliefert wurde.

| Inhalt | Bemerkung |
|---|---|
| PHP-Dateien, README | Stand vom 11. August 2026 (entspricht Commit `3c51f21`) |
| `data/airrohr.sqlite` | Messdatenbank, Stand 06.12.2026 11:40 |
| `data/airrohr.sqlite.bk` | ältere Sicherung der Datenbank vom 16.11.2026 |
| `data/.htaccess` | Zugriffssperre für den Datenordner |

**Nicht enthalten:** `config.php`. Sie enthielt den damaligen Cron-Token
und gehört grundsätzlich nicht ins Repository.

### Datenbank zum Zeitpunkt der Sicherung

| Tabelle | Zeilen | Zeitraum |
|---|---|---|
| `measurements` (PM2.5, PM10) | 17 700 | 08.08.2026 – 06.12.2026 |
| `climate` (Temperatur, Feuchte, Druck) | 16 930 | 11.08.2026 – 06.12.2026 |
| `polls` (Abfrageprotokoll) | 34 862 | 08.08.2026 – 06.12.2026 |

Beide Datenbankdateien haben `PRAGMA integrity_check` bestanden.

### Hinweise zur Auswertung

- Vom **10.09. bis 01.11.2026** fehlen Daten (Ausfall der Station, 52 Tage).
- **Bis einschließlich 17.11.2026 sind die Feinstaubwerte unbrauchbar**:
  PM2.5 und PM10 liegen fast gleichauf (Verhältnis ≈ 1,1) und weit über
  realistischen Werten (Monatsmittel bis 190 µg/m³). Ursache war mit hoher
  Wahrscheinlichkeit eine verengte Ansaugung am Sensor. Ab dem
  19.11.2026 sind die Werte plausibel (Verhältnis 2–5).
- Temperatur- und Feuchtewerte des BME280 sind davon nicht betroffen.

### Wiederherstellen

Zip entpacken, gewünschte `airrohr.sqlite` nach `data/` auf dem Webspace
kopieren. Vorher die laufende Datenbank sichern – sie wird dabei ersetzt.
