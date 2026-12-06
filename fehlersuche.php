<?php
// AirRohr-Monitor – Seite „Fehlersuche"
//
// Die Zeitleiste kommt aus phasen.php. Die Fehlerfälle stehen unten als
// Text; neue Fälle nach demselben Muster anlegen.

declare(strict_types=1);

require_once __DIR__ . '/inc/layout.php';

$cfg   = am_config();
$place = (string) ($cfg['place_name'] ?? 'Berlin');

/** Ein Fehlerfall: Symptom – Wie erkannt – Ursache – Lösung – Gelernt */
function am_case(array $rows): string
{
    $html = '<div class="case"><dl>';
    foreach ($rows as $dt => $dd) {
        $html .= '<dt>' . h($dt) . '</dt><dd>' . $dd . '</dd>';
    }
    return $html . '</dl></div>';
}

/** Datum fuer die Zeitleiste */
function am_tl_date(array $p): string
{
    $f = static fn (string $s) => date('d.m.Y', (int) strtotime(substr($s, 0, 10)));
    $from = $f($p['fromStr']);
    if ($p['toStr'] === '') {
        return $from;
    }
    return $from . ' – ' . ($p['toStr'] === 'jetzt' ? 'heute' : $f($p['toStr']));
}

$phases = am_phases();

am_page_start([
    'slug'        => 'fehlersuche',
    'title'       => 'Fehlersuche an einer Feinstaub-Messstation – ein Lernprojekt',
    'description' => 'Ausfälle und falsche Messwerte einer Feinstaubstation: wie wir die '
                   . 'Fehler erkannt und behoben haben – Schritt für Schritt, auch für Kinder.',
    'modified'    => max(filemtime(__FILE__), (int) @filemtime(__DIR__ . '/phasen.php')),
    'ld'          => [[
        '@type'    => 'Article',
        'headline' => 'Fehlersuche an einer Feinstaub-Messstation',
        'inLanguage' => 'de-DE',
        'about'    => ['Fehlersuche', 'Troubleshooting', 'Feinstaubsensor', 'SDS011',
                       'Sensor.Community', 'Messfehler', 'Datenqualität'],
        'educationalUse' => 'Unterricht',
        'author'   => ['@id' => am_base_url() . '/#org'],
        'dateModified' => date('c', max(filemtime(__FILE__), (int) @filemtime(__DIR__ . '/phasen.php'))),
    ]],
]);
?>
<main class="page">
<article>

  <h1>Fehlersuche: Was bei unserer Messstation schiefging – und was wir daraus gelernt haben</h1>
  <p class="lead">Eine Messung, die monatelang draußen läuft, geht nicht immer
  gut. Hier steht, welche Fehler aufgetreten sind, woran wir sie erkannt haben
  und wie sie behoben wurden. Denn genau darum geht es in diesem Projekt.</p>

  <?= am_kids(
      '<p>Wer etwas baut, macht Fehler. Das ist ganz normal – auch bei Profis. '
    . 'Wichtig ist, dass man sie findet. Das geht in fünf Schritten:</p>'
    . '<ol><li><strong>Bemerken:</strong> Irgendetwas stimmt nicht.</li>'
    . '<li><strong>Vermuten:</strong> Woran könnte es liegen?</li>'
    . '<li><strong>Prüfen:</strong> Stimmt die Vermutung? Manchmal nicht – dann neu vermuten!</li>'
    . '<li><strong>Reparieren:</strong> Den Fehler beheben.</li>'
    . '<li><strong>Kontrollieren:</strong> Klappt es jetzt wirklich?</li></ol>',
      'So geht Fehlersuche'
  ) ?>

  <h2 id="warum">Warum diese Website ihre Fehler zeigt</h2>

  <p>Die Station hängt an einer Mobilfunkverbindung mit knappem Datenvolumen,
  ist Wind, Regen und Hitze ausgesetzt und wurde während des Projekts
  umgebaut und an einen anderen Ort gebracht. Sie ist ausgefallen, und sie hat
  über Wochen falsch gemessen.</p>

  <p>Das zu verschweigen wäre die einfachere Lösung gewesen. Aber zu einer
  ehrlichen Messung gehört die Auskunft darüber, wann nicht oder falsch
  gemessen wurde. Und der Umgang mit Fehlern ist der lehrreichste Teil solcher
  Projekte. Neben der Seilbahnwinde in der Miniaturstadt
  <a href="<?= h($cfg['link_project'] ?? '#') ?>" rel="noopener">Miniville</a>
  lag während der Ausstellung ein Blatt mit der Überschrift
  „Troubleshooting the Cable Car". Es erzählte, was nicht funktioniert hat und
  wie der Fehler Schritt für Schritt gefunden wurde. Diese Seite ist dasselbe
  für die Feinstaubstation.</p>

  <p>Im <a href="./">Diagramm der Live-Messwerte</a> sind die Fehler deshalb
  sichtbar: Ausfälle als farbige Flächen, ungültige Messwerte schraffiert und
  mit blasser Kurve.</p>

<?php if ($phases): ?>
  <h2 id="zeitleiste">Zeitleiste</h2>
  <ol class="timeline">
<?php foreach ($phases as $p): ?>
    <li class="t-<?= h($p['type']) ?>">
      <span class="when"><?= h(am_tl_date($p)) ?></span>
      <span class="what"><?= h($p['label']) ?></span>
      <?php if ($p['text'] !== ''): ?> – <?= h($p['text']) ?><?php endif; ?>
      <?php if ($p['anchor'] !== ''): ?> <a href="#<?= h($p['anchor']) ?>">Details</a><?php endif; ?>
    </li>
<?php endforeach; ?>
  </ol>
<?php endif; ?>

  <h2 id="faelle">Die Fehler im Einzelnen</h2>

  <h3 id="datenlimit">1. Die Station schweigt seit Mai</h3>

  <p>Nach Monaten ohne Probleme kamen im Mai 2026 plötzlich keine Messwerte
  mehr bei Sensor.Community an. Die naheliegenden Verdächtigen – Stromversorgung,
  Sensor, WLAN – waren es nicht.</p>

  <?= am_case([
      'Symptom'      => 'Keine neuen Messwerte mehr, die Station ist auf der Karte verschwunden.',
      'Wie erkannt'  => 'In der Verwaltungsoberfläche des LTE-Routers: Datenverbrauch 500 MB von 500 MB, Datenlimit aktiv.',
      'Ursache'      => 'Der Router hatte ein eigenes Datenlimit. Als es erreicht war, trennte er die Internetverbindung – obwohl auf der SIM-Karte inzwischen neues Volumen gebucht war. Router und Mobilfunkanbieter zählen getrennt.',
      'Lösung'       => 'Datenlimit im Router angepasst. Außerdem den Verbrauch gesenkt: seltener senden und nur noch an einen Dienst statt an mehrere gleichzeitig.',
      'Gelernt'      => 'Ein Gerät kann aus einem ganz anderen Grund ausfallen als vermutet. Wer den Weg der Daten Schritt für Schritt abgeht, findet die Stelle, an der sie verloren gehen.',
  ]) ?>

  <h3 id="fremder-sensor">2. Die Website zeigt die Werte eines fremden Sensors</h3>

  <p>Als im August die Website eingerichtet wurde, zeigte sie konstant sehr
  niedrige Werte und meldete die Station stets als „online" – auch dann, als
  sie in Wirklichkeit ausgefallen war.</p>

  <?= am_case([
      'Symptom'      => 'Gleichbleibend 0,8 bis 0,9 µg/m³ und nie ein Ausfall, während das Verwaltungsportal von Sensor.Community ganz andere Werte zeigte.',
      'Wie erkannt'  => 'Durch Vergleich mit einer zweiten Quelle: Die Zahlen auf der Website passten nicht zu denen im Portal.',
      'Ursache'      => 'Sensor.Community vergibt zwei verschiedene Nummern – eine für die Station und eine für jeden einzelnen Sensor. In der Website war die Stationsnummer eingetragen. Unter dieser Nummer gibt es zufällig einen anderen Sensor irgendwo auf der Welt.',
      'Lösung'       => 'Richtige Nummer eingetragen, die falschen Daten gelöscht. Seitdem prüft die Website bei jeder Abfrage, ob die Antwort wirklich vom eigenen Sensor stammt.',
      'Gelernt'      => 'Ein Messwert, der „vernünftig aussieht", kann trotzdem falsch sein. Gegenprüfen mit einer zweiten Quelle deckt solche Fehler auf.',
  ]) ?>

  <h3 id="ansaugung">3. Monatelang falsche Messwerte</h3>

  <p>Der hartnäckigste Fehler. Von August bis Mitte November 2026 lagen die
  Feinstaubwerte weit über allem, was in <?= h($place) ?> realistisch ist – im
  Monatsmittel teils über 100 µg/m³. Auffällig war außerdem, dass PM2.5 und
  PM10 fast gleich hoch waren.</p>

  <p>Die erste Vermutung war <strong>Luftfeuchtigkeit</strong>: Optische Sensoren
  messen bei feuchter Luft zu hoch, und PM-Werte, die fast gleichauf liegen,
  gelten als typisches Zeichen dafür. Um das zu prüfen, bekam die Station einen
  zweiten Sensor für Temperatur und Luftfeuchte.</p>

  <p>Die Prüfung fiel anders aus als erwartet: Auch in Zeiten mit trockener Luft
  – unter 80 % relativer Feuchte – blieb das Verhältnis von PM10 zu PM2.5 bei
  etwa 1,1. Bei korrekt arbeitendem Sensor liegt es in der Regel deutlich höher.
  Die Feuchte-Vermutung war damit widerlegt.</p>

  <p>Die zweite Vermutung betraf den <strong>Aufbau</strong>: Beim Einbau des
  zweiten Sensors wurden dessen Kabel durch einen Luftschlauch des
  Feinstaubsensors geführt, und ein Pappbecher als Wetterschutz verengte die
  Öffnung. Ein optischer Sensor braucht aber einen gleichmäßigen Luftstrom, um
  Teilchengrößen richtig zu bestimmen.</p>

  <p>Die Daten zeigen allerdings auch: Die Werte waren schon vor diesem Umbau
  auffällig. Kabel und Becher können also nicht die einzige Ursache gewesen
  sein. Auch das ist ein typischer Moment bei der Fehlersuche – eine
  Erklärung passt gut, aber nicht ganz.</p>

  <p>Am 18. November 2026 wurde die Station überarbeitet. Seit dem 19. November
  liefert sie wieder plausible Werte: im Dezember im Mittel um 11 µg/m³ PM2.5,
  und PM10 liegt wieder zwei- bis dreimal so hoch wie PM2.5.</p>

  <?= am_case([
      'Symptom'      => 'Unrealistisch hohe Werte, PM2.5 und PM10 fast gleich hoch.',
      'Vermutung 1'  => 'Luftfeuchtigkeit – <em>widerlegt</em>: Das Muster blieb auch bei trockener Luft bestehen.',
      'Vermutung 2'  => 'Gestörter Luftstrom am Sensor, unter anderem durch Kabel im Schlauch und einen Pappbecher. Passt, erklärt aber nicht den Beginn.',
      'Kontrolle'    => 'Nach der Überarbeitung am 18. November sind die Werte plausibel und das Verhältnis der beiden Größenklassen normal.',
      'Gelernt'      => 'Eine Vermutung ist erst dann richtig, wenn die Daten sie bestätigen. Die erste Erklärung, die einem einfällt, ist nicht immer die richtige – und eine widerlegte Vermutung ist auch ein Ergebnis.',
  ]) ?>

  <p>Im <a href="./">Diagramm</a> ist dieser Zeitraum schraffiert und die Kurve
  blass dargestellt. Die Werte sind nicht gelöscht – gerade an ihnen lässt sich
  erkennen, wie ein Messfehler aussieht.</p>

  <?= am_kids(
      '<p>Stell dir vor, du willst zählen, wie viele Autos an deinem Fenster '
    . 'vorbeifahren – aber jemand hat einen Vorhang halb davorgehängt. Dann '
    . 'zählst du falsch, obwohl du dir ganz viel Mühe gibst. So ähnlich ging es '
    . 'wohl unserem Sensor: Er bekam nicht richtig Luft. Wir haben zuerst etwas ganz anderes '
    . 'vermutet. Erst als wir die Zahlen genau angeschaut haben, kam die '
    . 'richtige Spur.</p>',
      'Für Kinder erklärt'
  ) ?>

  <h3 id="ausfall-herbst">4. Sieben Wochen Funkstille im Herbst</h3>

  <p>Vom 10. September bis zum 1. November 2026 hat die Station 52 Tage lang
  keine Messwerte gesendet. Die Ursache ist noch nicht abschließend geklärt;
  wir ergänzen sie hier, sobald sie feststeht.</p>

  <h3 id="intervalle">5. Fehlalarme durch falsch berechnete Zeiten</h3>

  <p>Nicht jeder Fehler sitzt in der Station. Die Website meldete zeitweise
  Verzögerungen, obwohl alles in Ordnung war, und auf der Feinstaubkarte von
  Sensor.Community verschwand die Station immer wieder für einige Minuten.</p>

  <?= am_case([
      'Symptom'      => 'Warnungen ohne Grund; jede zweite Abfrage lieferte keinen neuen Wert; Station auf der Karte zeitweise unsichtbar.',
      'Ursache'      => 'Drei Zeittakte passten nicht zusammen: Die Station sendete alle 10 Minuten, Sensor.Community stellt immer nur die Werte der letzten 5 Minuten bereit, und die Karte rechnet in 5-Minuten-Abschnitten.',
      'Lösung'       => 'Sendetakt auf 5 Minuten gesetzt und die Warnschwellen so berechnet, dass sie die Wartezeit zwischen Senden und Abholen berücksichtigen.',
      'Gelernt'      => 'Wenn mehrere Geräte zusammenarbeiten, muss man auch ihre Zeittakte zusammen betrachten.',
  ]) ?>

  <h3 id="sensor-community">6. Wenn nicht die eigene Station ausfällt</h3>

  <p>Am 6. Dezember 2026 waren die Datenschnittstelle, das Verwaltungsportal
  und das Archiv von Sensor.Community für einige Zeit nicht erreichbar. Die
  Website zeigte eine Lücke – obwohl die Station vermutlich weiter gemessen
  und gesendet hat, denn die Annahmestelle für ihre Daten war erreichbar.</p>

  <p>Seitdem unterscheidet die Website drei Arten von Lücken:</p>
  <ul>
    <li><strong>Station lieferte keine Daten</strong> – der Fehler liegt bei uns.</li>
    <li><strong>Sensor.Community gestört</strong> – der Fehler liegt woanders, die
    Messwerte lassen sich später oft aus dem Archiv nachtragen.</li>
    <li><strong>Website hat nicht abgefragt</strong> – ob die Station lief, ist unklar.</li>
  </ul>

  <p><strong>Gelernt:</strong> Bevor man an der eigenen Station schraubt, lohnt
  der Blick, ob das Problem überhaupt dort liegt.</p>

  <h3 id="bme280">Noch offen: springende Temperaturen</h3>

  <p>Kurz nach dem Einbau des Temperatursensors im August schwankte die
  Temperatur zeitweise um mehrere Grad innerhalb weniger Minuten – für
  Außenluft nicht plausibel. Wahrscheinliche Ursachen sind direkte Sonne oder
  die Abwärme der Elektronik. Ob das Problem behoben ist, beobachten wir
  weiter. Auch das gehört dazu: Nicht jede Beobachtung lässt sich sofort
  erklären.</p>

  <h2 id="lernen">Was man daraus für den Unterricht mitnehmen kann</h2>

  <ul>
    <li><strong>Messwerte sind Behauptungen.</strong> Ein Sensor liefert immer
    eine Zahl – auch wenn sie falsch ist. Ob man ihr glauben kann, muss man
    prüfen.</li>
    <li><strong>Mit einer zweiten Quelle vergleichen.</strong> Nachbarstationen,
    das Verwaltungsportal, eine Wetterstation: Ein Vergleich deckt Fehler auf,
    die man allein nicht bemerkt.</li>
    <li><strong>Vermutungen prüfen statt glauben.</strong> Die Erklärung
    „Luftfeuchtigkeit" klang überzeugend und war trotzdem falsch.</li>
    <li><strong>Den Weg der Daten kennen.</strong> Sensor, Mikrocontroller, Router,
    Mobilfunk, Server, Website – an jeder Station kann etwas schiefgehen.</li>
    <li><strong>Fehler aufschreiben.</strong> Diese Seite ist das Fehlertagebuch
    der Station. Und ohne gespeicherte Messwerte hätten sich weder Beginn noch
    Ende des Messfehlers bestimmen lassen.</li>
  </ul>

  <p>Wie die Station aufgebaut ist, steht auf der Seite
  <a href="<?= h(am_link('aufbau')) ?>">Aufbau</a>. Was Feinstaub eigentlich ist,
  erklärt die Seite <a href="<?= h(am_link('feinstaub')) ?>">Feinstaub erklärt</a>.</p>

  <p class="updated">Zuletzt aktualisiert:
  <?= h(date('d.m.Y', max(filemtime(__FILE__), (int) @filemtime(__DIR__ . '/phasen.php')))) ?></p>

</article>
</main>
<?php am_page_end(); ?>
