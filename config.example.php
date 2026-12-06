<?php
/**
 * AirRohr-Monitor – Konfiguration
 *
 * Die einzige Datei, die du normalerweise anfassen musst.
 *
 * VORLAGE: Diese Datei als config.php kopieren und dort die echten Werte
 * eintragen. config.php steht in .gitignore und landet nicht im Repository.
 */

return [

    // ---------------------------------------------------------------
    // Sensor
    // ---------------------------------------------------------------

    // ---------------------------------------------------------------
    // ACHTUNG - haeufige Fehlerquelle:
    //
    // Bei Sensor.Community gibt es ZWEI verschiedene Nummern:
    //
    //   Node-/Geraete-ID  = die Zahl in der URL des Verwaltungsportals
    //                       devices.sensor.community/sensors/59366/data
    //                       -> wird hier NICHT gebraucht
    //
    //   Sensor-ID         = steht auf ebendieser Seite im Feld "Sensor ID"
    //                       unter der Ueberschrift "Feinstaub-Sensor SDS011"
    //                       -> DIESE Zahl gehoert hier hinein
    //
    // Traegst du versehentlich die Node-ID ein, liefert die API munter
    // Daten - naemlich die eines fremden Sensors. Pruefe nach dem Aendern
    // mit diag.php, ob Sensortyp und Standort zu deinem Geraet passen.
    // ---------------------------------------------------------------
    'sensor_id' => 0,  // <- eigene Sensor-ID eintragen

    // Optional: Zur Kontrolle in diag.php. Leer lassen = keine Pruefung.
    // Erwarteter Sensortyp laut Verwaltungsportal.
    'expected_sensor_type' => 'SDS011',

    // ---------------------------------------------------------------
    // Zweiter Sensor: BME280 (Temperatur, Luftfeuchte, Luftdruck)
    // ---------------------------------------------------------------
    //
    // Auch dieser Sensor hat bei Sensor.Community eine EIGENE Sensor-ID.
    // Sie steht auf derselben Seite wie die des SDS011, im Abschnitt
    // "Temperatur/Luftfeuchte-Sensor BME280".
    //
    // 0 oder null = kein zweiter Sensor, alles Weitere wird ausgeblendet.
    'sensor_id_climate' => 0,  // <- eigene BME280-Sensor-ID eintragen

    // Ein BMP280 liefert keine Luftfeuchte. Dann hier 'BMP280' eintragen -
    // die Feuchte-Anzeige wird dann uebersprungen.
    'climate_sensor_type' => 'BME280',

    // Ab dieser relativen Luftfeuchte (in Prozent) sind die Messwerte
    // eines optischen Feinstaubsensors nur eingeschraenkt aussagekraeftig:
    // Partikel nehmen Wasser auf und erscheinen groesser, als sie sind.
    // Solche Zeitraeume werden im Diagramm blau hinterlegt.
    'humidity_flag_threshold' => 85,

    // ---------------------------------------------------------------
    // Archiv-Import (import_archive.php)
    // ---------------------------------------------------------------

    // Ab welchem Tag sollen Messwerte aus archive.sensor.community
    // nachgetragen werden? Ueblicherweise der Tag der Registrierung.
    'archive_start'         => '2026-01-11',   // Feinstaubsensor
    'archive_start_climate' => '2026-08-11',   // BME280

    // ---------------------------------------------------------------
    // Oeffentliche Darstellung
    // ---------------------------------------------------------------

    // false = Sensorbezeichnung, Sensor-ID, Standort und der Link zu
    //         Sensor.Community erscheinen weder auf der Seite noch im
    //         HTML-Quelltext.
    // true  = Details werden angezeigt (fuer den internen Gebrauch).
    'show_sensor_details' => false,

    // Wird nur angezeigt, wenn show_sensor_details = true
    'sensor_label' => '',

    // Titel der Seite (auch <title> und Ueberschrift)
    'public_title' => 'Feinstaub-Messstation Berlin – Live-Luftqualität aus einem Schülerprojekt',

    // Kurze Ueberschrift ueber dem Dashboard
    'public_heading' => 'Feinstaub-Messstation Berlin',

    // ---------------------------------------------------------------
    // Suchmaschinen
    // ---------------------------------------------------------------

    // false = die Seite wird auf "noindex, nofollow" gesetzt.
    // true  = Suchmaschinen duerfen sie aufnehmen.
    'indexable' => true,

    // Vollstaendige oeffentliche Adresse der Seite, ohne abschliessenden
    // Schraegstrich. WIRD FUER canonical, Open Graph und die Sitemap
    // GEBRAUCHT - bitte unbedingt eintragen!
    // Beispiel: 'https://www.deine-domain.de/airrohr-monitor'
    'canonical_url' => 'https://www.digidags.me/airrohr-monitor',

    // Meta-Description: 140-160 Zeichen, erscheint im Suchergebnis
    'meta_description' =>
        'Aktuelle Feinstaubwerte (PM2.5 und PM10) einer Messstation in Berlin. '
        . 'Live-Diagramm, Erklärungen zu Grenzwerten und Einblick in ein '
        . 'Schülerprojekt zu Sensorik und Luftqualität.',

    // Ortsangabe fuer Text und strukturierte Daten
    'place_name'    => 'Berlin',
    'place_country' => 'DE',

    // Verlinkungen im Fusszeilenbereich
    'link_project'    => 'https://digidags.me/openlab26',
    'link_home'       => 'https://digidags.me/',
    'link_imprint'    => 'https://digidags.me/impressum',
    'link_privacy'    => 'https://digidags.me/datenschutz',
    'organisation'    => 'DIGIdags',

    // Kurzbeschreibung unter dem Titel. Einfaches HTML ist erlaubt.
    'project_intro' =>
        'Diese Messstation gehört zu einem Schülerprojekt von '
        . '<a href="https://digidags.org/openlab26" target="_blank" rel="noopener">DIGIdags</a>. '
        . 'In den Kursen Digital Tinkering, Lego Club und Robotics haben Kinder ein Semester lang '
        . 'an <em>Miniville</em> gebaut – einer Miniaturstadt aus Karton, Papier und funktionierender '
        . 'Elektronik. Es geht dabei immer um dieselbe Kette: '
        . '<strong>Sensor → Messwert → Verarbeitung → Aktor.</strong> '
        . 'Ein Ultraschallsensor öffnet eine Schranke, eine Solarzelle dreht ein Haus zur Sonne. '
        . 'Der Feinstaubsensor ist das reale Gegenstück dazu: Er misst im Dauerbetrieb die '
        . 'Luftqualität im Freien und zeigt, dass Sensorik keine Spielerei ist, sondern '
        . 'Umweltbedingungen sichtbar macht.',

    // ---------------------------------------------------------------
    // Abfrage-Intervall
    // ---------------------------------------------------------------

    // Wie oft collect.php die API abfragen darf (Minuten).
    //
    // WICHTIG: Die Sensor.Community-API liefert immer nur die Messwerte
    // der LETZTEN 5 MINUTEN. Ein Messwert ist also genau 5 Minuten lang
    // abrufbar - danach ist er fuer uns verloren.
    //
    // Dieser Wert MUSS zum Intervall des Cronjobs passen.
    //
    // 5 Minuten deckt sich genau mit dem API-Fenster. Das reicht, kann
    // aber bei einem verspaeteten Cron-Lauf einzelne Messwerte kosten.
    // Fuer die Ausfallerkennung ist das unerheblich - dafuer zaehlt das
    // Alter des letzten Messwerts, nicht die Vollstaendigkeit.
    //
    // Doppelte Werte sind unproblematisch, sie werden ueber den
    // Zeitstempel verworfen.
    'poll_interval_minutes' => 5,

    // Sendeintervall, das im AirRohr-Webinterface unter
    // "Weitere Einstellungen" -> "Messintervall" steht, in SEKUNDEN
    // eingetragen - hier aber in MINUTEN.
    //
    // Beispiel: Messintervall 300 (Sekunden) -> hier 5 eintragen.
    //           Messintervall 600 (Sekunden) -> hier 10 eintragen.
    //
    // Ist dieser Wert zu klein, meldet der Monitor Ausfaelle, die es
    // nicht gibt. Ist er zu gross, erkennt er echte Ausfaelle zu spaet.
    'expected_send_interval_minutes' => 5,

    // Ab dem Wievielfachen des Sendeintervalls gilt eine Luecke
    // als Ausfall. 3 = nach drei ausgefallenen Messungen.
    'outage_factor' => 3,

    // ---------------------------------------------------------------
    // Speicherung
    // ---------------------------------------------------------------

    // SQLite-Datei. Der Ordner muss vom Webserver beschreibbar sein.
    'db_file' => __DIR__ . '/data/airrohr.sqlite',

    // Messwerte aelter als X Tage werden geloescht. 0 = nie loeschen.
    'retention_days' => 730,

    'timezone' => 'Europe/Berlin',

    // ---------------------------------------------------------------
    // Web-Cron
    // ---------------------------------------------------------------

    // Falls dein Hoster keinen echten Cronjob anbietet, kannst du
    // collect.php auch per URL aufrufen:
    //   https://dein-server/airrohr-monitor/collect.php?token=DEIN-TOKEN
    // BITTE UNBEDINGT AENDERN!
    'web_cron_token' => 'BITTE-EIGENES-GEHEIMNIS-EINTRAGEN',

    // Wenn true, holt auch jeder Aufruf des Dashboards die Daten nach,
    // sofern das Intervall abgelaufen ist.
    //
    // ACHTUNG: Das ist KEIN Ersatz fuer einen Cronjob. Ohne Cronjob wird
    // nur gesammelt, solange jemand die Seite offen hat - nachts und am
    // Wochenende entstehen dann Luecken, und der Monitor kann gar nicht
    // erkennen, ob die Station in dieser Zeit lief.
    //
    // Laeuft ein Cronjob, kann das hier auf false stehen. true schadet
    // aber auch nicht und dient als Ausfallsicherung, falls der Cronjob
    // einmal haengt.
    'collect_on_view' => true,

    // ---------------------------------------------------------------
    // Grenzwerte fuer die Farbgebung (µg/m³)
    // ---------------------------------------------------------------

    // WHO-Richtwert (24h) / EU-Grenzwert (24h)
    'limits' => [
        'pm25' => ['good' => 15.0, 'bad' => 25.0],
        'pm10' => ['good' => 45.0, 'bad' => 50.0],
    ],
];
