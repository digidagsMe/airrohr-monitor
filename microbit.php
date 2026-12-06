<?php
// AirRohr-Monitor – Seite „Luftqualität messen mit dem micro:bit"

declare(strict_types=1);

require_once __DIR__ . '/inc/layout.php';

$cfg   = am_config();
$place = (string) ($cfg['place_name'] ?? 'Berlin');

// Unterrichtsmaterial (Canva-Website von DIGIdags) – Bilder werden von dort geladen
$canva    = 'https://digidags.my.canva.site/dt-feinstaubsensor';
$imgChain = $canva . '/_assets/media/c81c6edad7267c18957afdba133c0c05.png';
$imgWire  = $canva . '/_assets/media/d5809e466fa839815bf036cd31eea594.png';
$imgVideo = $canva . '/_assets/video/b3a85e974f81fc5b9577cee99f44d464.jpg';
$makecode = 'https://makecode.microbit.org/S46818-06597-49635-65978';

am_page_start([
    'slug'        => 'microbit',
    'title'       => 'Luftqualität messen mit micro:bit und MQ135 – Schülerprojekt',
    'description' => 'Luftampel mit micro:bit und Gassensor MQ135: Schaltplan, MakeCode-Programm '
                   . 'und Vergleich mit unserer Feinstaub-Messstation – ein Schülerprojekt.',
    'modified'    => filemtime(__FILE__),
    'ld'          => [[
        '@type'    => 'Article',
        'headline' => 'Luftqualität messen mit dem micro:bit – ein Schülerprojekt',
        'inLanguage' => 'de-DE',
        'about'    => ['micro:bit', 'MQ135', 'Luftqualität', 'MakeCode', 'Luftampel', 'Feinstaub'],
        'educationalLevel' => 'Grundschule bis Sekundarstufe I',
        'learningResourceType' => 'Projektanleitung',
        'author'   => ['@id' => am_base_url() . '/#org'],
        'image'    => [$imgChain, $imgWire],
        'dateModified' => date('c', filemtime(__FILE__)),
    ]],
]);
?>
<main class="page">
<article>

  <h1>Luftqualität messen mit dem micro:bit</h1>
  <p class="lead">Ein Schüler hat mit unserem Unterrichtsmaterial selbstständig
  eine eigene Luftmessung gebaut: einen micro:bit mit Gassensor, der Messwerte
  an den Laptop schickt und als Luftampel leuchtet. Dieses Schuljahr machen
  wir das Projekt wieder.</p>

  <h2 id="projekt">Vom Anschauungsobjekt zum eigenen Projekt</h2>

  <p>Die <a href="<?= h(am_link('aufbau')) ?>">Feinstaub-Messstation</a> bauen
  die Kinder nicht selbst – sie ist ein Anschauungsobjekt. Im Kurs Digital
  Tinkering gibt es dazu aber ein Projekt, das man mit eigenen Händen
  umsetzen kann: Mit einem <strong>BBC micro:bit</strong> und dem preiswerten
  Gassensor <strong>MQ135</strong> entsteht eine kleine Messstation, die
  dieselbe Kette zeigt wie die große:
  <strong>messen → übertragen → anzeigen.</strong></p>

  <p>Das Material dazu haben wir als
  <a href="<?= h($canva) ?>" rel="noopener">Online-Arbeitsblätter</a>
  zusammengestellt, auf Deutsch und Englisch. Ein Schüler hat das Projekt
  danach ganz allein aufgebaut, programmiert und zum Laufen gebracht. Im
  laufenden Schuljahr wiederholen wir es mit weiteren Schüler*innen.</p>

  <figure>
    <a href="<?= h($canva) ?>#page-PBPBDnRxVhk6tlr8" rel="noopener"><img
      src="<?= h($imgVideo) ?>" width="1280" height="720" loading="lazy"
      alt="micro:bit auf einem Erweiterungsboard mit Gassensor MQ135 und leuchtender LED, daneben ein Laptop, der die Messwerte als Kurve zeigt"
      style="width:100%;height:auto;border-radius:10px"></a>
    <figcaption>Das fertige Projekt: Der micro:bit misst mit dem MQ135, die LED
    zeigt die Luftampel, der Laptop zeichnet die Werte als Kurve.
    <a href="<?= h($canva) ?>#page-PBPBDnRxVhk6tlr8" rel="noopener">Zum Video</a></figcaption>
  </figure>

  <?= am_kids(
      '<p>Der micro:bit ist ein kleiner Computer, so groß wie eine Spielkarte. '
    . 'Wir stecken einen Sensor an, der an der Luft „schnuppert“. Der micro:bit '
    . 'macht daraus eine Zahl. Ist die Zahl groß, ist mehr in der Luft, was da '
    . 'nicht hingehört – dann leuchtet die Lampe gelb oder rot.</p>'
  ) ?>

  <h2 id="wer-macht-was">Messstation und micro:bit – wer macht was?</h2>

  <p>Beide Projekte lösen dieselben drei Aufgaben, nur unterschiedlich groß.
  Wer den micro:bit verstanden hat, versteht auch die echte Station.</p>

  <figure>
    <a href="<?= h($imgChain) ?>" rel="noopener"><img
      src="<?= h($imgChain) ?>" width="2400" height="1697" loading="lazy"
      alt="Übersicht in drei Spalten Sammeln, Übertragen, Darstellen: oben die Feinstaubstation mit SDS011, ESP8266, Router und Karte, unten das micro:bit-Projekt mit MQ135, USB-Kabel und Luftampel"
      style="width:100%;height:auto;border:1px solid var(--line);border-radius:10px"></a>
    <figcaption>Arbeitsblatt aus dem Unterricht (zum Vergrößern anklicken).</figcaption>
  </figure>

  <table>
    <thead>
      <tr><th></th><th>Feinstaub-Messstation</th><th>micro:bit-Projekt</th></tr>
    </thead>
    <tbody>
      <tr><th>Sammeln</th>
          <td>SDS011 zählt Staubteilchen mit Laserlicht und berechnet PM2.5 und PM10.</td>
          <td>MQ135 reagiert auf Gase. Der micro:bit misst dreimal kurz hintereinander
              und bildet daraus einen Mittelwert.</td></tr>
      <tr><th>Übertragen</th>
          <td>Kabel zum ESP8266, WLAN zum Router, Mobilfunk ins Internet, Server bei
              Sensor.Community.</td>
          <td>Nur ein kurzes Stück: per USB-Kabel zum Laptop, jede Zahl in einer
              eigenen Zeile.</td></tr>
      <tr><th>Darstellen</th>
          <td>Farbige Wabe auf der Karte von Sensor.Community und die
              <a href="./">Kurven auf dieser Website</a>.</td>
          <td>Lauftext auf dem LED-Display, Kurve im MakeCode-Datenfenster und die
              Luftampel an der RGB-LED.</td></tr>
    </tbody>
  </table>

  <h2 id="material">Was man braucht</h2>

  <ul>
    <li>BBC micro:bit (V2) und ein USB-Kabel</li>
    <li>Erweiterungsboard mit Stiftleisten (wir nutzen das IO:bit V2.0)</li>
    <li>Gassensor-Modul MQ135 mit vier Anschlüssen (AO, DO, GND, VCC)</li>
    <li>RGB-LED mit gemeinsamer Kathode und Steckkabel</li>
    <li>Laptop mit dem kostenlosen Editor
      <a href="https://makecode.microbit.org/" rel="noopener">MakeCode</a></li>
  </ul>

  <h2 id="schaltung">Die Schaltung</h2>

  <figure>
    <a href="<?= h($imgWire) ?>" rel="noopener"><img
      src="<?= h($imgWire) ?>" width="2400" height="1697" loading="lazy"
      alt="Steckplan: MQ135 mit AO an Pin 1, VCC an 3 V und GND an GND; RGB-LED mit Rot an Pin 2, Grün an Pin 8, Blau an Pin 16 und Kathode an GND auf dem IO:bit V2.0"
      style="width:100%;height:auto;border:1px solid var(--line);border-radius:10px"></a>
    <figcaption>Steckplan für das IO:bit V2.0 (zum Vergrößern anklicken).</figcaption>
  </figure>

  <table>
    <thead><tr><th>Bauteil</th><th>Anschluss</th><th>micro:bit / IO:bit</th></tr></thead>
    <tbody>
      <tr><td rowspan="4">MQ135</td><td>AO (analoges Signal)</td><td>Pin 1</td></tr>
      <tr><td>VCC</td><td>3 V</td></tr>
      <tr><td>GND</td><td>GND</td></tr>
      <tr><td>DO</td><td>frei</td></tr>
      <tr><td rowspan="4">RGB-LED</td><td>Rot</td><td>Pin 2</td></tr>
      <tr><td>Grün</td><td>Pin 8</td></tr>
      <tr><td>Blau</td><td>Pin 16</td></tr>
      <tr><td>Kathode (langes Bein)</td><td>GND</td></tr>
    </tbody>
  </table>

  <p><strong>Warum gerade Pin 2, 8 und 16?</strong> Einige Pins teilt sich der
  micro:bit mit seinem LED-Display und den Tasten, Pin 0 ist auf dem IO:bit mit
  dem Summer verbunden. Die gewählten Pins sind frei. Gelb entsteht, wenn Rot
  und Grün gleichzeitig leuchten.</p>

  <p><strong>Warum 3 V, obwohl der Sensor 5 V möchte?</strong> Laut Datenblatt
  braucht die Heizung im MQ135 5 Volt. An 3 Volt wird sie nur schwach
  geheizt – die Zahlen zeigen dann noch, ob die Luft besser oder schlechter
  wird, sind aber kein genauer Messwert. An 5 Volt könnte der Ausgang AO
  allerdings mehr Spannung liefern, als ein Pin des micro:bit verträgt. Für
  eine Luftampel ist 3 V deshalb der sichere Kompromiss. Dieselbe Frage
  – 3 oder 5 Volt? – hat uns übrigens bei der großen Station
  <a href="<?= h(am_link('fehlersuche', 'falsche-werte')) ?>">monatelang falsche
  Werte</a> beschert.</p>

  <h2 id="programm">Das Programm</h2>

  <p>Das Programm entsteht in MakeCode aus Blöcken. Unser
  <a href="<?= h($makecode) ?>" rel="noopener">Beispielprogramm</a> lässt sich
  direkt im Browser öffnen, ausprobieren und verändern. Es macht in einer
  Dauerschleife immer dasselbe:</p>

  <ol>
    <li>Den Sensor an Pin 1 dreimal kurz hintereinander auslesen
      (je 20 Millisekunden Pause) und den <strong>Mittelwert</strong> bilden –
      so wirkt ein einzelner Ausreißer weniger stark.</li>
    <li>Den Mittelwert über das USB-Kabel an den Laptop schicken. Im Fenster
      „Daten anzeigen“ erscheint jede Zahl in einer neuen Zeile und als Kurve.</li>
    <li>Den Wert als Lauftext auf dem LED-Display zeigen.</li>
    <li>Die Luftampel schalten:</li>
  </ol>

<pre style="background:var(--card);border:1px solid var(--line);border-radius:8px;padding:10px 14px;font-size:13.5px;overflow:auto">WENN Sensorwert größer als 600
    LED rot
SONST WENN Sensorwert größer als 300
    LED gelb
SONST
    LED grün</pre>

  <p>Die Grenzen 300 und 600 sind Startwerte. Jeder Sensor ist etwas anders,
  deshalb lohnt es sich, sie selbst anzupassen.</p>

  <h2 id="kalibrieren">Den Sensor kennenlernen</h2>

  <p>Bevor man Grenzen festlegt, muss man wissen, was „normal“ ist. Dazu misst
  man eine Weile an frischer Luft – zum Beispiel am offenen Fenster – und
  merkt sich den Wert. Dann haucht man den Sensor an oder hält ihn neben einen
  Filzstift: Die Zahl steigt. Wichtig ist, dass der Sensor vorher eine Weile
  läuft, denn seine Heizung braucht Zeit, bis die Werte ruhig werden.</p>

  <p>Das Potentiometer auf dem Modul stellt nur die Schaltschwelle für den
  digitalen Ausgang DO ein. Den nutzen wir nicht – für unsere Messung zählt
  allein der analoge Ausgang AO.</p>

  <h2 id="unterschied">MQ135 und SDS011 messen nicht dasselbe</h2>

  <p>Wichtig für den Vergleich mit der großen Station: Der MQ135 ist
  <strong>kein Feinstaubsensor</strong>. Er reagiert auf Gase wie Ammoniak,
  Alkohol, Rauch oder Kohlendioxid – und zwar auf alle gemeinsam. Seine Zahl
  ist deshalb kein Wert in µg/m³ und auch keine CO₂-Konzentration, sondern
  ein grobes Maß für „mehr oder weniger Fremdes in der Luft“. Der SDS011
  dagegen zählt mit Laserlicht Staubteilchen und rechnet sie in
  <a href="<?= h(am_link('feinstaub')) ?>">PM2.5 und PM10</a> um.</p>

  <p>Die Idee dahinter ist aber dieselbe: Ein Sensor liefert ein elektrisches
  Signal, ein kleiner Computer macht daraus eine Zahl, und erst die
  Darstellung – Kurve, Farbe, Ampel – macht sie verständlich.</p>

  <?= am_kids(
      '<p>Der Sensor am micro:bit „riecht“ Gase, zum Beispiel wenn jemand ihn '
    . 'anhaucht. Der Sensor der großen Station „sieht“ Staubkrümel mit einem '
    . 'Laserstrahl. Beide machen aus der Luft eine Zahl – aber jeder misst etwas '
    . 'anderes.</p>'
  ) ?>

  <h2 id="fehler">Typische Fehler – und wie man sie findet</h2>

  <p>Auch beim kleinen Projekt klappt selten alles beim ersten Mal. Genau das
  macht es lehrreich. Ein paar Dinge, die häufig passieren:</p>

  <ul>
    <li><strong>Die Zahl bleibt bei 0 oder ändert sich nie:</strong> Steckt AO
      wirklich an Pin 1 – und liest das Programm auch Pin 1? Bei manchen
      Modulen sind die Anschlüsse anders angeordnet, also nach der Beschriftung
      stecken, nicht nach dem Bild.</li>
    <li><strong>Die LED leuchtet nicht oder in der falschen Farbe:</strong>
      Ist das lange Bein (Kathode) an GND? Sind Rot, Grün und Blau vertauscht?
      Ein kleiner Test, der jede Farbe einzeln einschaltet, schafft Klarheit.</li>
    <li><strong>Die Werte springen nach dem Einschalten stark:</strong> Der Sensor
      ist noch nicht warm. Ein paar Minuten warten und die Kurve beobachten.</li>
    <li><strong>Im Datenfenster erscheint nichts:</strong> Ist der micro:bit per
      USB verbunden und gekoppelt? Steht der Block „seriell Zahl ausgeben“ in
      der Dauerschleife?</li>
  </ul>

  <p>Wie wir bei der großen Station Fehler gesucht und gefunden haben – und
  warum wir dabei von Kindern gelernt haben, die programmieren – steht auf der
  Seite <a href="<?= h(am_link('fehlersuche')) ?>">Fehlersuche</a>.</p>

  <h2 id="material-online">Das Unterrichtsmaterial</h2>

  <p>Alle Arbeitsblätter – Feinstaub, SDS011, MQ135 mit Programmablauf und
  Pseudocode, Kalibrieren, Messstation und das Video – gibt es auf
  Deutsch und Englisch unter
  <a href="<?= h($canva) ?>" rel="noopener"><?= h(preg_replace('~^https://~', '', $canva)) ?></a>.</p>

  <div class="teasers">
    <a href="./"><strong>Live-Messwerte</strong>
      <span>Was die große Station in <?= h($place) ?> gerade misst.</span></a>
    <a href="<?= h(am_link('aufbau')) ?>"><strong>Aufbau der Station</strong>
      <span>SDS011, ESP8266, LTE-Router – der Weg der Daten.</span></a>
    <a href="<?= h(am_link('feinstaub')) ?>"><strong>Feinstaub erklärt</strong>
      <span>PM2.5 und PM10, Quellen und Richtwerte.</span></a>
  </div>

</article>
</main>
<?php am_page_end(); ?>
