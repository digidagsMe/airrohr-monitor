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

// Luftfeuchte-Vergleich: eigener BME280 gegen Nachbarstationen,
// Stundenmittel seit dem Umzug nach draussen (hoechstens 60 Tage).
$rhCompare = null;
if (am_has_climate() && am_ref_sensors()) {
    try {
        $rhFrom = max((int) strtotime('2026-11-26 00:00'), time() - 60 * 86400);
        $toXY   = static fn (array $rows, int $col) => array_map(
            static fn ($r) => ['x' => $r[0] * 1000, 'y' => $r[$col]], $rows
        );
        $rhCompare = [['label' => 'Unsere Station', 'data' => $toXY(am_climate_series($rhFrom, 3600), 2)]];
        foreach (am_ref_sensors() as $s) {
            $rhCompare[] = ['label' => $s['label'], 'data' => $toXY(am_ref_series($s['id'], $rhFrom, 3600), 1)];
        }
    } catch (Throwable $e) {
        $rhCompare = null;   // Diagramm entfaellt, Text bleibt
    }
}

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

  <h2 id="fehlersuche-lernen">Fehlersuche lernen</h2>

  <p>Fehler zu finden und zu beheben ist keine Nebensache, sondern eine der
  Kernfähigkeiten, die man beim Programmieren und Konstruieren erwirbt. Die
  Informatikerin Jeannette Wing hat dafür 2006 den Begriff
  <a href="https://www.cs.cmu.edu/~15110-s13/Wing06-ct.pdf" rel="noopener"><em>Computational Thinking</em></a>
  geprägt und ihn als Grundfähigkeit für alle beschrieben, nicht nur für
  Informatiker. Dazu gehört, ein großes Problem in kleinere Teile zu zerlegen
  und – ihr Beispiel aus dem Alltag – einen verlorenen Handschuh zu finden,
  indem man den eigenen Weg zurückgeht.</p>

  <p>Karen Brennan und Mitchel Resnick vom MIT Media Lab, die
  Entwickler von Scratch, haben untersucht, wie Kinder beim Programmieren
  vorgehen. „Testen und Fehlersuche" ist in
  <a href="https://scratched.gse.harvard.edu/ct/files/AERA2012.pdf" rel="noopener">ihrem Rahmenmodell</a>
  eine von vier zentralen Arbeitsweisen – neben schrittweisem Vorgehen,
  Wiederverwenden und Zerlegen in Teile. Ihre Beobachtung: Kaum etwas
  funktioniert auf Anhieb so, wie man es sich vorgestellt hat. Wer etwas baut,
  braucht deshalb Strategien, um mit Problemen umzugehen – und lernt sie durch
  Ausprobieren, durch Erfahrungen aus anderen Bereichen und mit Hilfe anderer.</p>

  <p>In seinem Buch
  <a href="https://www.media.mit.edu/publications/lifelong-kindergarten-cultivating-creativity-through-projects-passion-peers-and-play/" rel="noopener"><em>Lifelong Kindergarten</em></a>
  rät Resnick Erwachsenen, gescheiterte Versuche genauso zu würdigen wie
  gelungene und Zwischenstände sichtbar zu machen. Wenn bei einem Projekt
  etwas schiefgeht, fragt er gern: „Was sollte es eigentlich tun?" Beim
  Beschreiben erkennen Kinder oft selbst, wo der Fehler liegt. Genau so ist
  diese Seite gedacht.</p>

  <?= am_kids(
      '<p>Forscher am MIT haben Kinder gefragt, wie sie Fehler in ihren '
    . 'Programmen finden. Ein Mädchen namens Renita hat eine ganze Liste '
    . 'aufgezählt. Ihre Tipps helfen auch bei unserer Messstation:</p>'
    . '<ol>'
    . '<li><strong>Herausfinden, wo genau der Fehler steckt.</strong> '
    . 'Liegt es am Sensor, am Router oder an der Website?</li>'
    . '<li><strong>Alles noch einmal genau anschauen.</strong> '
    . 'In den Einstellungen des Routers stand: Datenvolumen aufgebraucht.</li>'
    . '<li><strong>Etwas verändern und ausprobieren.</strong> '
    . 'Wir haben einen Feuchtesensor eingebaut, um eine Vermutung zu prüfen.</li>'
    . '<li><strong>Noch einmal neu bauen.</strong> '
    . 'Wir haben den Feinstaubsensor gegen einen neuen getauscht.</li>'
    . '<li><strong>Mit etwas vergleichen, das funktioniert.</strong> '
    . 'Die Werte aus dem Frühjahr waren richtig – das half, den Fehler zu erkennen.</li>'
    . '<li><strong>Jemandem davon erzählen oder fragen.</strong> '
    . 'Wir haben im Forum von Sensor.Community um Hilfe gebeten.</li>'
    . '<li><strong>Eine Pause machen.</strong> '
    . 'Manchmal fällt einem die Lösung erst später ein.</li>'
    . '</ol>'
    . '<p>Und noch ein Trick: Wenn du deine Handschuhe verloren hast, gehst du '
    . 'den Weg zurück, den du gekommen bist. Bei unserer Station sind wir den '
    . 'Weg der Messwerte zurückgegangen – vom Bildschirm bis zum Sensor.</p>'
    . '<p><strong>Und der allererste Tipp aus unserem Kurs:</strong> Wenn im '
    . 'Digital Tinkering etwas nicht läuft, kennen alle schon die erste Frage, '
    . 'bevor sie gestellt wird: „Hast du auch den Strom eingeschaltet?“ Meistens '
    . 'lachen wir dann – und ziemlich oft war es genau das. Bei unserer '
    . 'Messstation kam noch eine zweite Frage dazu: „Bekommt es auch genug '
    . 'Strom?“ Der Sensor war nämlich eingeschaltet, hat aber zu wenig '
    . 'bekommen – 3 statt 5 Volt. Deshalb hat er falsch gemessen.</p>',
      'Tipps zur Fehlersuche – von Kindern, die programmieren'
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

  <h3 id="datenlimit">1. Die Station schweigt</h3>

  <p>Nach gut zwei Monaten ohne Probleme kamen ab dem 22. April 2026 keine
  Messwerte mehr an. Ende Juni lief die Station noch einmal knapp zwei Wochen,
  dann war wieder Schluss. Die naheliegenden Verdächtigen – Stromversorgung,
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

  <h3 id="falsche-werte">3. Monatelang falsche Messwerte</h3>

  <p>Der hartnäckigste Fehler. Von Februar bis April hatte die Station am
  Schulfenster plausible Werte geliefert: meist 5 bis 25 µg/m³ PM2.5, mit
  PM10 je nach Wetter knapp darüber oder mehr als doppelt so hoch. Als sie
  Ende Juni nach einer Funkpause wieder sendete, zeigte sie dagegen 60 bis
  80 µg/m³ – Tag für Tag, und PM2.5 und PM10 lagen fast genau gleichauf. Im
  August und September im Garten ging es so weiter, im Monatsmittel teils
  über 100 µg/m³.</p>

  <p><strong>Vermutung 1: Luftfeuchtigkeit.</strong> Optische Sensoren messen bei
  feuchter Luft zu hoch, und PM-Werte, die fast gleichauf liegen, gelten als
  typisches Zeichen dafür. Um das zu prüfen, bekam die Station im August einen
  zweiten Sensor für Temperatur und Luftfeuchte. Das Ergebnis: Auch bei
  trockener Luft – unter 80 % relativer Feuchte – blieb das Verhältnis von PM10
  zu PM2.5 bei etwa 1,1. Die Vermutung war damit widerlegt.</p>

  <p><strong>Vermutung 2: gestörter Luftstrom.</strong> Beim Einbau des zweiten
  Sensors wurden dessen Kabel durch einen Luftschlauch des Feinstaubsensors
  geführt, und ein Pappbecher als Wetterschutz verengte die Öffnung. Das klang
  einleuchtend. Die gespeicherten Messwerte zeigen aber: Der Fehler war schon
  im Juni da, zwei Monate vor diesem Umbau und noch an der Schule. Auch diese
  Vermutung war damit vom Tisch.</p>

  <p><strong>Ein neuer Sensor – derselbe Fehler.</strong> Nach dem Ausfall im
  September (siehe unten) wurde der Feinstaubsensor Anfang November
  ausgetauscht und zum Testen in einer Wohnung betrieben. Auch der neue Sensor
  maß zu hoch, mit genau demselben Muster. Damit war klar: Am Sensor selbst
  konnte es nicht liegen. Die Ursache musste etwas sein, das alter und neuer
  Sensor gemeinsam hatten.</p>

  <p><strong>Die Lösung: die Stromversorgung.</strong> Der Feinstaubsensor hing an
  3 Volt. Er ist aber für 5 Volt gebaut. Mit zu niedriger Spannung dreht sein
  Lüfter langsamer und die Elektronik arbeitet außerhalb ihrer Vorgaben – der
  Sensor liefert dann zwar Zahlen, aber keine verlässlichen. Am
  18. November 2026 wurde er auf 5 Volt umgeklemmt. Seitdem sind die Werte
  deutlich niedriger, und PM10 liegt wieder zwei- bis dreimal so hoch wie
  PM2.5.</p>

  <p>Die Messwerte ab Juni zeigen genau dasselbe Muster wie die des neuen
  Sensors im November: ein Verhältnis von PM10 zu PM2.5 von fast genau 1,05,
  Tag für Tag. Vermutlich lief also schon der alte Sensor ab dem Frühsommer
  mit zu niedriger Spannung. Was sich zwischen Ende April und Ende Juni
  geändert hat, lässt sich heute nicht mehr sicher sagen.</p>

  <h4>Was das Verhältnis von PM10 zu PM2.5 verrät</h4>

  <p>Dass PM2.5 und PM10 fast gleich hoch sind, ist nicht automatisch ein
  Fehler. Ende Januar, als die Station vermutlich noch im Schulgebäude stand,
  war das ebenfalls so – bei sehr niedrigen Werten um 2 µg/m³. Das ist typisch für
  Innenraumluft: Grobe Teilchen wie Straßenstaub und Pollen bleiben
  weitgehend draußen. Verdächtig wird es erst, wenn das Verhältnis draußen
  wochenlang wie festgenagelt bei 1 liegt und die Werte zugleich viel zu hoch
  sind.</p>

  <?= am_case([
      'Symptom'      => 'Unrealistisch hohe Werte, PM2.5 und PM10 fast gleich hoch.',
      'Vermutung 1'  => 'Luftfeuchtigkeit – <em>widerlegt</em>: Das Muster blieb auch bei trockener Luft.',
      'Vermutung 2'  => 'Gestörter Luftstrom durch Kabel und Becher – <em>widerlegt</em>: Der Fehler war schon zwei Monate vorher da.',
      'Gegenprobe'   => 'Ein neuer Sensor zeigte denselben Fehler. Also lag es nicht am Sensor, sondern an seiner Umgebung.',
      'Ursache'      => 'Versorgungsspannung 3 Volt statt der vorgeschriebenen 5 Volt.',
      'Lösung'       => 'Am 18. November auf 5 Volt umgeklemmt.',
      'Kontrolle'    => 'Seit dem 19. November plausible Werte; im Dezember an der Schule im Mittel um 11 µg/m³ PM2.5.',
      'Gelernt'      => 'Erst im Datenblatt nachsehen, was ein Bauteil braucht. Und: Ein Bauteil zu tauschen hilft nicht, wenn der Fehler drumherum liegt – aber der Tausch kann genau das beweisen.',
  ]) ?>

  <p>Im <a href="./">Diagramm</a> ist dieser Zeitraum schraffiert und die Kurve
  blass dargestellt. Die Werte sind nicht gelöscht – gerade an ihnen lässt sich
  erkennen, wie ein Messfehler aussieht.</p>

  <?= am_kids(
      '<p>Kennst du einen Spielzeug-Ventilator mit fast leeren Batterien? Er '
    . 'dreht sich noch – aber viel langsamer als sonst. So ging es unserem '
    . 'Feinstaubsensor: Er bekam zu wenig Strom. Er hat trotzdem weiter '
    . 'gemessen und Zahlen geschickt. Die Zahlen sahen ganz normal aus, '
    . 'waren aber falsch.</p>'
    . '<p>Wir haben zuerst an Nebel gedacht, dann an einen verstopften '
    . 'Schlauch, dann einen neuen Sensor eingebaut. Erst als auch der neue '
    . 'falsch gemessen hat, kam die richtige Spur: der Strom.</p>',
      'Für Kinder erklärt'
  ) ?>

  <h3 id="ausfall-herbst">4. Sieben Wochen Funkstille im Herbst</h3>

  <p>Am 10. September 2026 fiel der Feinstaubsensor aus, die Station sendete
  keine Messwerte mehr. Kurz davor meldete er noch 999,9 µg/m³ für PM2.5 – den
  höchsten Wert, den er laut Datenblatt überhaupt anzeigen kann. Ein solcher
  Wert ist kein Messwert, sondern ein Warnsignal. Am 2. November wurde der
  Sensor durch einen neuen ersetzt.
  Warum der alte Sensor ausgefallen ist, wissen wir nicht sicher. Der neue
  Sensor half aber, den Fehler aus Fall 3 zu finden.</p>

  <p>Nach dem Austausch lief die Station gut drei Wochen zum Testen in einer
  Wohnung. Am 25. November wurde das Gehäuse noch einmal geklebt. Am Abend
  stiegen die Werte für einige Stunden auf bis zu 390 µg/m³ PM10 und fielen
  danach wieder auf das niedrige Niveau der Wohnung. Vermutlich hat der Sensor
  Teilchen von den Arbeiten am Gehäuse gemessen. Auch das gehört zur
  Fehlersuche: Wer an einem Messgerät arbeitet, beeinflusst seine Messung.
  Dieser Abschnitt ist im Diagramm deshalb ebenfalls als ungültig markiert.
  Seit dem 26. November misst die Station wieder durchgehend an der Schule.</p>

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
    <li><strong>Station sendet nicht</strong> – der Fehler liegt bei uns.</li>
    <li><strong>Sensor.Community nicht erreichbar</strong> – der Fehler liegt woanders, die
    Messwerte lassen sich später oft aus dem Archiv nachtragen.</li>
    <li><strong>Website hat nicht abgefragt</strong> – ob die Station lief, ist unklar.</li>
  </ul>

  <p><strong>Gelernt:</strong> Bevor man an der eigenen Station schraubt, lohnt
  der Blick, ob das Problem überhaupt dort liegt.</p>

  <h3 id="aussetzer">Noch offen: Die Station setzt aus und kommt wieder</h3>

  <p>Kurz vor Weihnachten 2026 fiel die Station innerhalb von fünf Tagen
  dreimal aus, jedes Mal länger: am 21. Dezember gut eine Stunde (11:07 bis
  12:13 Uhr), am 24. Dezember rund dreieinhalb Stunden (08:14 bis 11:43 Uhr)
  und am 25. Dezember gut acht Stunden (03:03 bis 11:14 Uhr). Danach kamen
  wieder Messwerte, am 25. Dezember ohne dass wir an der Station waren.</p>

  <?= am_case([
      'Symptom'       => 'Stundenlang keine Messwerte, dann sendet die Station plötzlich weiter.',
      'Schon geprüft' => '<ol>'
          . '<li>Sensor.Community war am 25. Dezember erreichbar, hatte aber keine neuen Werte von uns. Die Lücke entstand also vorher auf dem Weg der Daten.</li>'
          . '<li>Der Mobilfunkanbieter zeigte die SIM-Karte während des Ausfalls als „online“ an, mit genügend Datenvolumen und ohne neue Verbindungsereignisse.</li>'
          . '</ol>',
      'Warum das nicht reicht' => 'Station und Router hängen am selben Netzteil, aber nur der Router hat einen Akku. Er hält laut Hersteller bis zu 10 Stunden. Fällt der Strom aus, kann der Router also weiterlaufen, während der Sensor längst aus ist. Von außen sieht beides gleich aus.',
      'Vermutung 1'   => 'Der Strom war zeitweise weg: Steckdose, Netzteil, Kabel oder ein Wackelkontakt. Kälte und Feuchte könnten dabei mitspielen.',
      'Vermutung 2'   => 'Der Sensor lief weiter, hatte aber keine Verbindung zum WLAN des Routers.',
      'Vermutung 3'   => 'Der Mikrocontroller ist abgestürzt und hat sich später neu gestartet.',
      'Nächster Schritt' => 'Der Mikrocontroller zählt mit, wie lange er schon läuft, und merkt sich den Grund für den letzten Neustart. Beim nächsten Besuch lesen wir das ab, bevor wir etwas ausstecken – sonst ist die Spur weg. Lief er durch, war es die Verbindung. Hat er am 25. Dezember neu gestartet, war es der Strom oder ein Absturz.',
      'Geplant'       => 'Die Station soll nach jedem Neustart oder WLAN-Abbruch selbst melden, was passiert ist. Dann müssen wir nicht mehr raten.',
      'Gelernt'       => '„Keine Daten“ sagt nur, dass etwas fehlt, aber nicht warum. Ein Gerät, das aus der Ferne arbeitet, sollte auch über sich selbst Auskunft geben.',
  ]) ?>

  <h3 id="luftfeuchte">Noch offen: Luftfeuchte hängt bei 100 % fest</h3>

  <p>Seit dem 26. November misst die Station wieder draußen. Bis Anfang
  Dezember zeigte der Feuchtesensor Werte zwischen etwa 55 und 97 Prozent –
  für einen Berliner Winter normal. Ab dem 7. Dezember kletterte er auf 99 bis
  100 Prozent, und am 9. Dezember blieb er den ganzen Tag bei 100 Prozent.</p>

  <?= am_case([
      'Warum wichtig' => 'Die Luftfeuchte entscheidet mit, ob wir den Feinstaubwerten trauen: Über 85 Prozent quellen Wassertröpfchen auf, und der Feinstaubsensor misst zu viel. Zeigt der Feuchtesensor falsch, stimmt auch diese Warnung nicht.',
      'Vermutung'     => 'Am Sensor hat sich Wasser niedergeschlagen. Ein nasser Feuchtesensor meldet 100 Prozent, auch wenn die Luft längst trockener ist. Bei Sensoren dieser Bauart im Freien ist das ein bekanntes Problem.',
      'Gegenvermutung'=> 'Es war wirklich so feucht. Im Dezember sind 95 bis 100 Prozent in Berlin nachts und bei Nebel ganz normal. Ein hoher Wert allein beweist also noch keinen Fehler.',
      'Vorgehen'      => '<ol>'
          . '<li>Am 8. Dezember das Rohr unter dem Sensor aufgeschnitten, damit sich dort keine Feuchtigkeit staut.</li>'
          . '<li>Mit einem Wettermodell verglichen: Laut Modell sank die Luftfeuchte am 8. Dezember nachmittags auf etwa 75 Prozent – unser Sensor blieb über 85 Prozent.</li>'
          . '<li>Nachbarstationen von Sensor.Community gesucht. Überraschung: Viele Feuchtesensoren in der Umgebung zeigen dauerhaft 99,9 oder 100 Prozent, auch die erste Station, die wir als Vergleich nehmen wollten. Sie haben offenbar dasselbe Problem.</li>'
          . '<li>Zwei Stationen gefunden, deren Werte steigen und fallen wie das Wetter. Sie laufen jetzt im Diagramm unten mit.</li>'
          . '</ol>',
      'Nächster Schritt' => 'Einige Tage beobachten. Fällt unser Wert bei trockenerem Wetter zusammen mit den Nachbarn, misst der Sensor richtig. Bleibt er bei 100 Prozent, trocknen wir ihn drinnen. Ändert sich auch dann nichts, wird er ausgetauscht.',
      'Gelernt'       => 'Ein Vergleichswert hilft nur, wenn er selbst stimmt. Auch die Nachbarstation muss man erst prüfen.',
  ]) ?>

<?php if ($rhCompare): ?>
  <figure>
    <div class="chartbox" style="height:340px"><canvas id="rhCompare"></canvas></div>
    <figcaption>Luftfeuchte unserer Station im Vergleich mit zwei Nachbarstationen
    von <a href="https://sensor.community/">Sensor.Community</a>, Stundenmittel.
    Die Kurven laufen automatisch weiter. Sensoren verschiedener Bauart und an
    verschiedenen Orten liegen auch im Normalbetrieb einige Prozent auseinander –
    entscheidend ist, ob sie gemeinsam steigen und fallen.</figcaption>
  </figure>
  <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script defer src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@3.0.0/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
  <script>
  document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('rhCompare');
    if (!el || !window.Chart) return;
    var css = getComputedStyle(document.documentElement);
    var v = function (n) { return css.getPropertyValue(n).trim(); };
    var sets = <?= json_encode($rhCompare, JSON_UNESCAPED_UNICODE) ?>;
    var colors = ['#1f6feb', '#2f9e44', '#7048e8', '#e8590c'];
    new Chart(el.getContext('2d'), {
      type: 'line',
      data: { datasets: sets.map(function (s, i) {
        return { label: s.label, data: s.data, borderColor: colors[i % colors.length],
                 backgroundColor: colors[i % colors.length], borderWidth: i === 0 ? 2.5 : 1.5,
                 borderDash: i === 0 ? [] : [5, 3], pointRadius: 0, tension: 0.25, spanGaps: false };
      }) },
      options: {
        responsive: true, maintainAspectRatio: false, animation: false, parsing: false,
        interaction: { mode: 'nearest', axis: 'x', intersect: false },
        scales: {
          x: { type: 'time', time: { tooltipFormat: 'dd.MM.yyyy HH:mm' },
               grid: { color: v('--line') }, ticks: { color: v('--muted'), maxRotation: 0, autoSkipPadding: 20 } },
          y: { min: 40, max: 102, title: { display: true, text: '% rel. Feuchte', color: v('--muted') },
               grid: { color: v('--line') }, ticks: { color: v('--muted') } }
        },
        plugins: {
          legend: { labels: { color: v('--muted'), boxWidth: 12 } },
          tooltip: { callbacks: { label: function (c) {
            return c.dataset.label + ': ' + (c.parsed.y == null ? '–' : c.parsed.y.toFixed(1) + ' %');
          } } }
        }
      }
    });
  });
  </script>
<?php endif; ?>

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
    <li><strong>Ins Datenblatt schauen.</strong> Ein Sensor, der mit der falschen
    Spannung läuft, misst weiter – nur eben falsch. Das merkt man ihm nicht an.</li>
    <li><strong>Den Weg der Daten kennen.</strong> Sensor, Mikrocontroller, Router,
    Mobilfunk, Server, Website – an jeder Station kann etwas schiefgehen.</li>
    <li><strong>Fehler aufschreiben.</strong> Diese Seite ist das Fehlertagebuch
    der Station. Und ohne gespeicherte Messwerte hätten sich weder Beginn noch
    Ende des Messfehlers bestimmen lassen.</li>
  </ul>

  <p>Wie die Station aufgebaut ist, steht auf der Seite
  <a href="<?= h(am_link('aufbau')) ?>">Aufbau</a>. Was Feinstaub eigentlich ist,
  erklärt die Seite <a href="<?= h(am_link('feinstaub')) ?>">Feinstaub erklärt</a>.</p>


</article>
</main>
<?php am_page_end(); ?>
