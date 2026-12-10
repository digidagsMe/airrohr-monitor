<?php
// AirRohr-Monitor – Seite „Aufbau der Station"

declare(strict_types=1);

require_once __DIR__ . '/inc/layout.php';

$cfg   = am_config();
$place = (string) ($cfg['place_name'] ?? 'Berlin');
$send  = (int) ($cfg['expected_send_interval_minutes'] ?? 5);

am_page_start([
    'slug'        => 'aufbau',
    'title'       => 'Feinstaub-Messstation bauen: SDS011, BME280 und LTE-Anbindung',
    'description' => 'So ist unsere Feinstaubstation aufgebaut: airRohr mit SDS011, BME280 '
                   . 'und ESP8266, per LTE-Router und IoT-SIM online – mit Datenweg und Tipps.',
    'modified'    => filemtime(__FILE__),
    'ld'          => [[
        '@type'    => 'Article',
        'headline' => 'Aufbau einer Feinstaub-Messstation für ein Schülerprojekt',
        'inLanguage' => 'de-DE',
        'about'    => ['airRohr', 'Sensor.Community', 'SDS011', 'BME280', 'ESP8266', 'Feinstaubsensor'],
        'author'   => ['@id' => am_base_url() . '/#org'],
        'dateModified' => date('c', filemtime(__FILE__)),
    ]],
]);
?>
<main class="page">
<article>

  <h1>Aufbau der Feinstaub-Messstation</h1>
  <p class="lead">Aus welchen Teilen die Station besteht, wie ihre Messwerte ohne
  WLAN ins Internet kommen und wie sie auf dieser Website landen.</p>

  <h2 id="projekt">Das Projekt</h2>

  <p>Die Messstation gehört zu einem Schülerprojekt von
  <?= h($cfg['organisation'] ?? 'DIGIdags') ?> in <?= h($place) ?>. In den
  Kursen Digital Tinkering, Lego Club und Robotics haben Kinder der 4. und
  5. Klasse im Sommersemester 2026 an
  <a href="<?= h($cfg['link_project'] ?? '#') ?>" rel="noopener"><em>Miniville</em></a>
  gebaut – einer Miniaturstadt aus Karton, Papier und funktionierender
  Elektronik.</p>

  <p>Der rote Faden ist dabei immer derselbe:
  <strong>Sensor → Messwert → Verarbeitung → Entscheidung → Aktor.</strong>
  Ein Ultraschallsensor erkennt ein Fahrzeug, ein Mikrocontroller verarbeitet
  das Signal, ein Servomotor öffnet die Schranke. Die Feinstaubstation ist das
  reale Gegenstück zu diesen Modellen: Sie zeigt, dass dieselbe Kette auch
  außerhalb des Klassenraums funktioniert und etwas sichtbar macht, das man
  weder sehen noch riechen kann.</p>

  <p>Die Kinder bauen die Station nicht selbst. Sie ist ein Anschauungsobjekt –
  und ein Lernobjekt für etwas, das in kleinen Experimenten selten vorkommt:
  Was tut man, wenn eine Messung über Wochen und Monate laufen soll und dabei
  Dinge schiefgehen? Davon erzählt die Seite
  <a href="<?= h(am_link('fehlersuche')) ?>">Fehlersuche</a>.</p>

  <p>Wer selbst messen möchte, kann das mit einem micro:bit und einem
  Gassensor tun. Ein Schüler hat das nach unserem Unterrichtsmaterial schon
  allein umgesetzt: <a href="<?= h(am_link('microbit')) ?>">Luftqualität messen
  mit dem micro:bit</a>.</p>

  <p>Nach einer Erprobung im Schulgebäude misst die Station ab Februar 2026
  draußen am Fenster der Schule.
  In den Sommerferien kam sie zum Ausbauen und Testen in einen Garten, nach einem
  Sensortausch im November für einige Wochen in eine Wohnung. Seit dem
  26. November 2026 misst sie wieder an der Schule.</p>

  <h2 id="bauteile">Die Bauteile</h2>

  <p>Die Station folgt der offenen Bauanleitung
  <a href="https://sensor.community/de/sensors/airrohr/" rel="noopener">airRohr</a>
  von Sensor.Community, einem weltweiten Netz aus selbstgebauten Messstationen.</p>

  <figure>
    <img src="assets/img/messstation-gehaeuse.jpg" width="1600" height="1064" loading="lazy"
      alt="Geöffnetes graues Kabelgehäuse mit NodeMCU, Feinstaubsensor SDS011 und durchsichtigem Ansaugschlauch, dahinter der schwarze LTE-Router an der Steckdosenleiste, davor ein Arbeitsblatt zu SDS011, ESP8266 und IoT-SIM"
      style="width:100%;height:auto;border-radius:10px">
    <figcaption>Die Station mit geöffnetem Gehäuse: innen NodeMCU und SDS011,
    rechts der Ansaugschlauch, hinten der LTE-Router mit IoT-SIM. Davor liegt
    ein Arbeitsblatt aus dem Unterricht.</figcaption>
  </figure>

  <table>
    <thead><tr><th>Bauteil</th><th>Aufgabe</th></tr></thead>
    <tbody>
      <tr><td><strong>Nova Fitness SDS011</strong></td>
          <td>Feinstaubsensor. Ein Lüfter saugt Luft durch einen Schlauch an, ein
          Laser durchleuchtet sie, aus dem Streulicht werden PM2.5 und PM10
          berechnet.</td></tr>
      <tr><td><strong>Bosch BME280</strong></td>
          <td>Misst Temperatur, Luftfeuchte und Luftdruck. Seit August 2026 dabei –
          vor allem, um zu erkennen, wann hohe Luftfeuchte die
          Feinstaubwerte verfälscht.</td></tr>
      <tr><td><strong>NodeMCU mit ESP8266</strong></td>
          <td>Mikrocontroller mit WLAN. Liest beide Sensoren aus und schickt die
          Werte ins Internet. Darauf läuft die freie airRohr-Firmware.</td></tr>
      <tr><td><strong>Mercusys MT110</strong></td>
          <td>Kleiner LTE-Router. Spannt ein eigenes WLAN auf, über das die Station
          ins Mobilfunknetz kommt.</td></tr>
      <tr><td><strong>1NCE IoT-SIM</strong></td>
          <td>Mobilfunkkarte für Geräte mit wenig Datenverkehr, mit festem
          Datenvolumen für die ganze Laufzeit.</td></tr>
    </tbody>
  </table>

  <h3 id="kosten">Was kostet so eine Station?</h3>

  <p>Eine grobe Schätzung für unsere Station (Stand Dezember 2026, Preise
  schwanken je nach Händler):</p>

  <table>
    <thead><tr><th>Teil</th><th style="text-align:right">ca. Preis</th></tr></thead>
    <tbody>
      <tr><td>Feinstaubsensor SDS011</td><td style="text-align:right">30–40 €</td></tr>
      <tr><td>NodeMCU mit ESP8266</td><td style="text-align:right">5–10 €</td></tr>
      <tr><td>BME280</td><td style="text-align:right">5–10 €</td></tr>
      <tr><td>Gehäuse mit Kabelverschraubungen</td><td style="text-align:right">10–20 €</td></tr>
      <tr><td>Ansaugschlauch, Kabel, Kleinteile</td><td style="text-align:right">5–10 €</td></tr>
      <tr><td>USB-Netzteil mit zwei Anschlüssen (Station und Router)</td><td style="text-align:right">10–15 €</td></tr>
      <tr><td>LTE-Router Mercusys MT110</td><td style="text-align:right">33–40 €</td></tr>
      <tr><td>1NCE IoT-SIM (500 MB für 10 Jahre)</td><td style="text-align:right">15–20 €</td></tr>
      <tr><th>Summe</th><th style="text-align:right">ca. 115–165 €</th></tr>
    </tbody>
  </table>

  <p>Gut ein Drittel davon entfällt auf Router und SIM-Karte – sie sind nur
  nötig, weil am Standort kein zuverlässiges WLAN zur Verfügung steht – der
  Gastzugang des Schul-WLANs läuft sehr unzuverlässig. Wo es stabiles WLAN gibt,
  kommt man deutlich günstiger weg. Nicht eingerechnet ist der zweite Feinstaubsensor,
  den wir im November 2026 nach dem
  <a href="<?= h(am_link('fehlersuche', 'ausfall-herbst')) ?>">Ausfall im Herbst</a>
  einbauen mussten.</p>

  <h3>Verkabelung</h3>

  <p>Der SDS011 hängt an den Anschlüssen <code>D1</code> und <code>D2</code> des
  NodeMCU und muss mit <strong>5 Volt</strong> versorgt werden – beim NodeMCU über
  den Anschluss <code>VIN</code> bzw. <code>VU</code>, nicht über <code>3V</code>.
  Mit 3 Volt misst er weiter, aber falsch; das war bei uns die Ursache für
  monatelang unbrauchbare Werte. Der BME280 wird über I²C angeschlossen – bei der
  airRohr-Firmware allerdings nicht wie sonst bei ESP8266-Boards üblich an
  D1/D2, sondern an <code>D3</code> (SDA) und <code>D4</code> (SCL), weil D1 und
  D2 schon vom Feinstaubsensor belegt sind. Versorgt wird er mit 3,3 Volt.
  Über diesen Unterschied stolpern viele, die nach einer allgemeinen
  BME280-Anleitung vorgehen.</p>

  <p>Außerdem gilt: <strong>Der Ansaugschlauch des Feinstaubsensors muss frei
  bleiben.</strong> Wird er verengt – etwa weil Kabel hindurchgeführt werden –,
  stimmt der Luftstrom nicht mehr. Wie wir den Spannungsfehler gefunden haben,
  steht auf der Seite
  <a href="<?= h(am_link('fehlersuche', 'falsche-werte')) ?>">Fehlersuche</a>.</p>

  <?= am_kids(
      '<p>Die Station hat zwei Sensoren. Der eine zählt Staubkrümel in der Luft, '
    . 'der andere misst, wie warm und wie feucht es ist. Ein kleiner Computer, '
    . 'so groß wie ein Schokoriegel, fragt beide Sensoren regelmäßig: '
    . '„Was misst du gerade?" Dann schickt er die Antwort über einen '
    . 'Handy-Router ins Internet.</p>'
  ) ?>

  <h2 id="datenweg">Der Weg der Daten</h2>

  <figure>
    <a href="assets/img/datenweg-messstation.png"><img
      src="assets/img/datenweg-messstation.png" width="1600" height="463" loading="lazy"
      alt="Übersicht in drei Schritten: Sammeln – der Feinstaubsensor SDS011 misst Staubkörnchen mit Lüfter, Laser und Lichtsensor; Übertragen – per Kabel zum ESP8266, per WLAN zum Router mit IoT-SIM-Karte, per Mobilfunk zum Server; Darstellen – farbige Waben auf der Karte von Sensor.Community"
      style="width:100%;height:auto;border:1px solid var(--line);border-radius:10px"></a>
    <figcaption>Sammeln, übertragen, darstellen – Ausschnitt aus einem Arbeitsblatt
    unseres Kurses (zum Vergrößern anklicken). Wie dieselbe Kette mit einem
    micro:bit aussieht, zeigt das <a href="<?= h(am_link('microbit', 'wer-macht-was')) ?>">micro:bit-Projekt</a>.</figcaption>
  </figure>

  <p>Am Standort gibt es zwar das WLAN der Schule, wir können aber nur den
  Gastzugang nutzen, und der läuft sehr unzuverlässig. Deshalb geht die Station
  über Mobilfunk ins Internet:</p>

  <ol>
    <li>Der <strong>SDS011</strong> und der <strong>BME280</strong> messen.</li>
    <li>Der <strong>ESP8266</strong> bildet alle <?= $send ?> Minuten einen
    Messwert und schickt ihn über das WLAN des LTE-Routers ab.</li>
    <li>Der <strong>Router</strong> leitet ihn über das Mobilfunknetz an die
    Server von <strong>Sensor.Community</strong> weiter. Dort erscheint er auf der
    weltweiten Feinstaubkarte und im öffentlichen Datenarchiv.</li>
    <li>Ein kleines Programm auf dem Webserver dieser Seite holt die neuen Werte
    alle fünf Minuten bei Sensor.Community ab, speichert sie in einer eigenen
    Datenbank und prüft, ob die Station noch sendet. Fällt sie aus, kann es
    eine E-Mail verschicken.</li>
    <li>Diese Website zeigt die gespeicherten Werte als Diagramm.</li>
  </ol>

  <p>Messwerte aus Zeiten, in denen diese Website noch nicht existierte oder
  Sensor.Community kurz nicht erreichbar war, werden aus dem öffentlichen
  Tagesarchiv von Sensor.Community nachgetragen.</p>

  <?= am_kids(
      '<p>Das ist genau die Kette aus dem Unterricht: Der <strong>Sensor</strong> '
    . 'misst. Der kleine Computer macht daraus einen <strong>Messwert</strong>. '
    . 'Ein Programm im Internet <strong>verarbeitet</strong> ihn und prüft: '
    . 'Ist alles in Ordnung? Wenn nicht, trifft es eine <strong>Entscheidung</strong> '
    . 'und schickt eine Nachricht. Die E-Mail ist hier der <strong>Aktor</strong> – '
    . 'so wie der Motor, der bei der Schranke den Balken hebt.</p>',
      'Kennst du das schon?'
  ) ?>

  <h2 id="mobilfunk">Tipps zur Mobilfunk-Anbindung</h2>

  <p>Für alle, die eine Station ebenfalls ohne WLAN betreiben wollen, ein paar
  Erfahrungen aus diesem Projekt:</p>

  <ul>
    <li><strong>Zugangspunkt (APN) prüfen.</strong> Bei unserer 1NCE-SIM
    funktionierte nicht der häufig genannte APN <code>iot.1nce.net</code>,
    sondern <code>sensor.net</code>. Welcher richtig ist, hängt von der Karte ab.</li>
    <li><strong>Datenlimit im Router kennen.</strong> Viele LTE-Router trennen die
    Verbindung, sobald ein eingestelltes Volumen erreicht ist – auch wenn auf
    der SIM längst neues Guthaben liegt. Der Zähler im Router muss dann von Hand
    zurückgesetzt werden.</li>
    <li><strong>Nur an ein Ziel senden.</strong> Die airRohr-Firmware kann Werte
    an mehrere Dienste gleichzeitig schicken. Jeder zusätzliche Dienst kostet
    Datenvolumen. Wir senden nur noch an Sensor.Community.</li>
    <li><strong>Messintervall mit Bedacht wählen.</strong> Ab Werk misst die
    Station alle 145 Sekunden. Wir nutzen 5 Minuten: Das passt zum
    5-Minuten-Raster der Feinstaubkarte und halbiert den Verbrauch.</li>
    <li><strong>Unverschlüsselt senden spart.</strong> Ein HTTPS-Verbindungsaufbau
    kostet bei jeder Übertragung einige Kilobyte. Bei öffentlichen Messwerten
    ohne Personenbezug ist HTTP vertretbar.</li>
  </ul>

  <h2 id="website">Diese Website</h2>

  <p>Die Website besteht aus wenigen PHP-Dateien und einer SQLite-Datenbank und
  läuft auf gewöhnlichem Webspace, ohne Datenbankserver. Der Programmcode wird
  in einem Git-Repository gepflegt; jede Änderung wird automatisch auf den
  Webserver übertragen. Die Diagramme zeichnet die freie Bibliothek Chart.js.</p>

  <p>Die Website unterscheidet bei Lücken in den Messwerten bewusst zwischen
  drei Fällen: Die Station hat nichts gesendet, Sensor.Community war nicht
  erreichbar, oder diese Website selbst hat nicht abgefragt. Nur so lässt sich
  später sagen, wo ein Fehler wirklich lag.</p>


</article>
</main>
<?php am_page_end(); ?>
