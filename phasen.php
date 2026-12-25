<?php
/**
 * Phasen und Ereignisse der Messstation
 *
 * Diese Liste wird im Diagramm eingezeichnet und auf der Seite
 * „Fehlersuche" als Zeitleiste ausgegeben. Neue Ereignisse einfach unten
 * anfuegen, committen und pushen.
 *
 * Felder:
 *   from   Beginn, 'JJJJ-MM-TT' oder 'JJJJ-MM-TT HH:MM' (Berliner Zeit)
 *   to     Ende (optional). Fehlt es, ist es ein einzelnes Ereignis.
 *          'jetzt' = bis heute
 *   type   location  Standort der Station – farbiger Streifen oben
 *          invalid   Messwerte ungültig – schraffiert, Kurve blass
 *          outage    bekannter Ausfall – Beschriftung über der Lücke
 *          event     einzelnes Ereignis – senkrechte Linie
 *   label  kurze Beschriftung im Diagramm (wenige Wörter)
 *   text   ein bis zwei Sätze für die Zeitleiste auf der Seite Fehlersuche
 *   anchor Sprungmarke auf der Seite Fehlersuche (optional)
 *   chart  false = nur in der Zeitleiste, nicht im Diagramm (optional)
 *
 * Einträge mit 'draft' => true sind noch nicht bestätigt und werden
 * nirgends angezeigt.
 *
 * Quelle der Daten vor August 2026: Kopie der Messwerte bei madavi.de
 * (Tagesmittel), ausgewertet am 06.12.2026.
 */

return [

    // ---------------------------------------------------------------
    // Standorte
    // ---------------------------------------------------------------

    [
        'from'  => '2026-01-01',
        'to'    => '2026-02-09',
        'type'  => 'location',
        'label' => 'Schule (innen)',
        'text'  => 'Die Station steht vermutlich noch im Schulgebäude. PM2.5 und PM10 liegen fast gleichauf – typisch für Innenraumluft.',
    ],
    [
        'from'  => '2026-02-10',
        'to'    => '2026-07-08',          // bis zu den Sommerferien
        'type'  => 'location',
        'label' => 'Schule (Fenster)',
        'text'  => 'Die Station misst draußen am Fenster der Schule.',
    ],
    [
        'from'  => '2026-07-09',          // Beginn der Sommerferien
        'to'    => '2026-11-02',
        'type'  => 'location',
        'label' => 'Garten (Test)',
        'text'  => 'Über die Sommerferien kommt die Station in einen Garten, um sie auszubauen und zu testen.',
    ],
    [
        'from'  => '2026-11-02',
        'to'    => '2026-11-26 11:30',
        'type'  => 'location',
        'label' => 'Wohnung (Test)',
        'text'  => 'Nach dem Sensortausch läuft die Station zum Testen in einer Wohnung. Die Messwerte stammen aus der Innenraumluft.',
    ],
    [
        'from'  => '2026-11-26 17:00',
        'to'    => 'jetzt',
        'type'  => 'location',
        'label' => 'Schule',
        'text'  => 'Die Station misst wieder an der Schule.',
    ],

    // ---------------------------------------------------------------
    // Ausfälle und Fehler
    // ---------------------------------------------------------------

    [
        'from'   => '2026-04-22',
        'to'     => '2026-06-20',
        'type'   => 'outage',
        'label'  => 'keine Verbindung',
        'text'   => 'Die Station sendet nichts mehr – das Datenvolumen ist aufgebraucht.',
        'anchor' => 'datenlimit',
    ],
    [
        'from'   => '2026-06-20',
        'to'     => '2026-11-18 16:40',
        'type'   => 'invalid',
        'label'  => 'Messwerte ungültig',
        'text'   => 'Draußen am Fenster zeigt der Sensor plötzlich 60 bis 80 µg/m³, PM2.5 und PM10 fast gleichauf. Ursache: Er läuft mit 3 statt 5 Volt.',
        'anchor' => 'falsche-werte',
    ],
    [
        'from'   => '2026-07-03',
        'to'     => '2026-07-31',
        'type'   => 'outage',
        'label'  => 'keine Verbindung',
        'text'   => 'Die Station ist erneut offline.',
        'anchor' => 'datenlimit',
    ],
    [
        'from'   => '2026-08-11',
        'type'   => 'event',
        'label'  => 'BME280 ergänzt',
        'text'   => 'Ein zweiter Sensor für Temperatur, Luftfeuchte und Luftdruck kommt dazu.',
        'anchor' => 'falsche-werte',
    ],
    [
        'from'   => '2026-09-10 08:45',
        'to'     => '2026-11-02',
        'type'   => 'outage',
        'label'  => 'Sensor ausgefallen',
        'text'   => 'Der Feinstaubsensor fällt aus, die Station sendet nichts mehr.',
        'anchor' => 'ausfall-herbst',
    ],
    [
        'from'   => '2026-11-02',
        'type'   => 'event',
        'label'  => 'Sensor getauscht',
        'text'   => 'Ein neuer Feinstaubsensor wird eingebaut. Er misst mit demselben Fehler wie der alte.',
        'anchor' => 'ausfall-herbst',
    ],
    [
        'from'   => '2026-11-18 16:40',
        'type'   => 'event',
        'label'  => '5 Volt',
        'text'   => 'Die Stromversorgung des Feinstaubsensors wird von 3 auf 5 Volt umgestellt. Ab jetzt sind die Werte plausibel.',
        'anchor' => 'falsche-werte',
    ],
    [
        'from'   => '2026-11-25',
        'type'   => 'event',
        'label'  => 'Gehäuse geklebt',
        'text'   => 'Das Gehäuse wird für den Außeneinsatz noch einmal geklebt.',
        'anchor' => 'ausfall-herbst',
    ],
    [
        'from'   => '2026-11-25 18:45',
        'to'     => '2026-11-26 00:00',
        'type'   => 'invalid',
        'label'  => 'Arbeiten am Gehäuse',
        'text'   => 'Für einige Stunden steigen die Werte auf bis zu 390 µg/m³ PM10. Vermutlich misst der Sensor Teilchen von den Arbeiten am Gehäuse, nicht die Luft im Raum.',
        'anchor' => 'ausfall-herbst',
    ],
    [
        'from'   => '2026-12-25 03:03',
        'to'     => '2026-12-25 11:14',
        'type'   => 'outage',
        'label'  => 'Aussetzer',
        'text'   => 'Der dritte Ausfall in fünf Tagen, diesmal gut acht Stunden. Danach sendet die Station wieder. Die Ursache ist noch offen.',
        'anchor' => 'aussetzer',
        'chart'  => false,   // das Diagramm beschriftet die Luecke selbst
    ],
];
