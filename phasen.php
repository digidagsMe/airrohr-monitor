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
 *          outage    bekannter Ausfall mit geklärter Ursache
 *          event     einzelnes Ereignis – senkrechte Linie
 *   label  kurze Beschriftung im Diagramm (wenige Wörter)
 *   text   ein bis zwei Sätze für die Zeitleiste auf der Seite Fehlersuche
 *   anchor Sprungmarke auf der Seite Fehlersuche (optional)
 *
 * Einträge mit 'draft' => true sind noch nicht bestätigt und werden
 * nirgends angezeigt.
 */

return [

    // ---------------------------------------------------------------
    // Standorte
    // ---------------------------------------------------------------

    [
        'from'  => '2026-01-11',
        'to'    => '2026-07-08',          // bis zu den Sommerferien
        'type'  => 'location',
        'label' => 'Schule',
        'text'  => 'Die Station hängt an der Außenwand der Schule.',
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
        'from'   => '2026-05-01',         // TODO: genaues Datum aus dem Archiv
        'to'     => '2026-08-07',
        'type'   => 'outage',
        'label'  => 'Datenlimit erreicht',
        'text'   => 'Der LTE-Router hat sein eingestelltes Datenlimit erreicht und sich vom Internet getrennt.',
        'anchor' => 'datenlimit',
        'draft'  => true,
    ],
    [
        'from'   => '2026-08-08',         // TODO: Beginn evtl. früher (Archiv prüfen)
        'to'     => '2026-11-18 16:40',
        'type'   => 'invalid',
        'label'  => 'Messwerte ungültig',
        'text'   => 'PM2.5 und PM10 liegen fast gleichauf und weit über realistischen Werten. Ursache: Der Feinstaubsensor lief mit 3 statt 5 Volt.',
        'anchor' => 'falsche-werte',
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
];
