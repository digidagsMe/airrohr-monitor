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
        'to'    => '2026-06-30',          // TODO: genaues Datum
        'type'  => 'location',
        'label' => 'Schule',
        'text'  => 'Die Station hängt an der Außenwand der Schule.',
        'draft' => true,
    ],
    [
        'from'  => '2026-07-01',          // TODO: genaues Datum
        'to'    => 'jetzt',               // TODO: noch dort?
        'type'  => 'location',
        'label' => 'Testaufbau',
        'text'  => 'Über den Sommer kommt die Station mit nach Hause, um sie auszubauen und zu testen.',
        'draft' => true,
    ],

    // ---------------------------------------------------------------
    // Ausfälle und Fehler
    // ---------------------------------------------------------------

    [
        'from'   => '2026-05-01',         // TODO: genaues Datum
        'to'     => '2026-08-07',
        'type'   => 'outage',
        'label'  => 'Datenlimit erreicht',
        'text'   => 'Der LTE-Router hat sein eingestelltes Datenlimit von 500 MB erreicht und sich vom Internet getrennt. Die Station misst weiter, kann aber nichts mehr senden.',
        'anchor' => 'datenlimit',
        'draft'  => true,
    ],
    [
        'from'   => '2026-08-08',
        'to'     => '2026-11-18 12:00',
        'type'   => 'invalid',
        'label'  => 'Messwerte ungültig',
        'text'   => 'PM2.5 und PM10 liegen fast gleichauf und weit über realistischen Werten.',  // TODO: Beginn evtl. früher (Archiv prüfen)
        'anchor' => 'ansaugung',
    ],
    [
        'from'   => '2026-08-11',
        'type'   => 'event',
        'label'  => 'BME280 ergänzt',
        'text'   => 'Ein zweiter Sensor für Temperatur, Luftfeuchte und Luftdruck kommt dazu.',
        'anchor' => 'bme280',
    ],
    [
        'from'   => '2026-09-10',
        'to'     => '2026-11-01',
        'type'   => 'outage',
        'label'  => 'Ausfall',
        'text'   => 'Die Station sendet 52 Tage lang nichts.',  // TODO: Ursache
        'anchor' => 'ausfall-herbst',
        'draft'  => true,
    ],
    [
        'from'   => '2026-11-18',
        'type'   => 'event',
        'label'  => 'Werte wieder plausibel',
        'text'   => 'Ab hier liefert der Sensor wieder plausible Werte.',  // TODO: was wurde gemacht?
        'anchor' => 'ansaugung',
    ],
];
