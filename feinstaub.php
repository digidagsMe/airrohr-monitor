<?php
// AirRohr-Monitor – Seite „Feinstaub erklärt"

declare(strict_types=1);

require_once __DIR__ . '/inc/layout.php';

$cfg   = am_config();
$place = (string) ($cfg['place_name'] ?? 'Berlin');

am_page_start([
    'slug'        => 'feinstaub',
    'title'       => 'Feinstaub PM2.5 und PM10 einfach erklärt – Quellen und Grenzwerte',
    'description' => 'Was sind PM2.5 und PM10, woher kommt Feinstaub und ab wann ist er '
                   . 'schädlich? WHO-Richtwerte, EU-Grenzwerte und Erklärungen für Kinder.',
    'modified'    => filemtime(__FILE__),
    'ld'          => [[
        '@type'    => 'Article',
        'headline' => 'Feinstaub PM2.5 und PM10 einfach erklärt',
        'inLanguage' => 'de-DE',
        'about'    => ['Feinstaub', 'PM2.5', 'PM10', 'Luftqualität'],
        'educationalLevel' => 'Grundschule bis Erwachsene',
        'author'   => ['@id' => am_base_url() . '/#org'],
        'dateModified' => date('c', filemtime(__FILE__)),
    ]],
]);
?>
<main class="page">
<article>

  <h1>Feinstaub einfach erklärt</h1>
  <p class="lead">Was PM2.5 und PM10 bedeuten, woher Feinstaub kommt, ab wann
  er schädlich ist – und was ein preiswerter Sensor wie der an unserer
  <a href="./">Messstation in <?= h($place) ?></a> messen kann und was nicht.</p>

  <h2 id="was-ist-feinstaub">Was ist Feinstaub?</h2>

  <p>Feinstaub besteht aus winzigen festen und flüssigen Teilchen, die in der
  Luft schweben. Anders als grober Staub sinken sie nicht einfach zu Boden,
  sondern bleiben stunden- bis tagelang in der Luft und legen dabei manchmal
  hunderte Kilometer zurück.</p>

  <p>Die Einteilung erfolgt nach Größe:</p>

  <ul>
    <li><strong>PM10</strong> umfasst alle Teilchen mit einem Durchmesser bis
    10 Mikrometer. Zum Vergleich: Ein menschliches Haar ist etwa 50 bis 70
    Mikrometer dick – diese Teilchen sind also rund fünf- bis siebenmal dünner
    als ein Haar.</li>
    <li><strong>PM2.5</strong> umfasst die noch kleineren Teilchen bis
    2,5 Mikrometer. Sie sind in PM10 bereits enthalten. Deshalb ist der
    PM2.5-Wert immer kleiner oder gleich dem PM10-Wert.</li>
  </ul>

  <p>„PM" steht für <em>particulate matter</em>, englisch für Schwebstaub. Die
  Werte werden in Mikrogramm pro Kubikmeter Luft angegeben (µg/m³). Ein
  Mikrogramm ist ein Millionstel Gramm.</p>

  <?= am_kids(
      '<p>Feinstaub sind winzig kleine Krümel in der Luft. Sie sind so klein, '
    . 'dass man sie nicht sehen kann – viel dünner als ein Haar. Weil sie so '
    . 'leicht sind, fallen sie nicht auf den Boden, sondern schweben herum. '
    . 'Wenn wir atmen, atmen wir sie mit ein.</p>'
    . '<p><strong>PM10</strong> zählt alle Krümel bis zu einer bestimmten Größe. '
    . '<strong>PM2.5</strong> zählt nur die allerkleinsten davon.</p>'
  ) ?>

  <h2 id="gesundheit">Warum die Größe wichtig ist</h2>

  <p>Die Größe entscheidet darüber, wie tief die Teilchen in den Körper
  gelangen. Gröbere Partikel bleiben überwiegend in Nase und Rachen hängen.
  PM2.5 dringt bis in die Lungenbläschen vor, wo der Gasaustausch stattfindet,
  und die feinsten Teilchen können von dort aus in den Blutkreislauf übergehen.
  Genau deshalb gilt PM2.5 in der Forschung als der gesundheitlich kritischere
  Wert.</p>

  <h2 id="quellen">Woher kommt der Feinstaub?</h2>

  <p>Ein großer Teil stammt aus menschlichen Aktivitäten. Im Verkehr entsteht
  Feinstaub nicht nur aus Abgasen, sondern in erheblichem Umfang auch durch
  Abrieb von Bremsen, Reifen und Fahrbahn sowie durch aufgewirbelten
  Straßenstaub. Dieser Anteil bleibt auch bei Elektroautos bestehen.</p>

  <p>Hinzu kommen Holzfeuerungen und Heizungen, die vor allem im Winter zu
  Buche schlagen, dazu Industrie, Baustellen und die Landwirtschaft. Und es
  gibt natürliche Quellen: Pollen, Bodenerosion, Meersalz und gelegentlich
  Saharastaub, der bis nach Mitteleuropa getragen wird.</p>

  <p>Deshalb schwanken die Werte im Tagesverlauf oft deutlich. Typisch sind
  Anstiege zu den Verkehrsspitzen am Morgen und am Nachmittag sowie an kalten,
  windstillen Wintertagen, an denen die Luft sich kaum austauscht und die
  Teilchen sich unter einer Inversionsschicht sammeln.</p>

  <?= am_kids(
      '<p>Feinstaub entsteht zum Beispiel, wenn Autos bremsen und ihre Reifen '
    . 'über die Straße rollen, wenn Öfen mit Holz heizen oder wenn auf einer '
    . 'Baustelle gearbeitet wird. Auch die Natur macht Feinstaub: Blütenstaub '
    . 'von Pflanzen, Salz vom Meer oder Sand aus der Wüste, den der Wind '
    . 'bis zu uns trägt.</p>'
  ) ?>

  <h2 id="grenzwerte">Wie sind die Werte einzuordnen?</h2>

  <p>Es gibt zwei Maßstäbe, die man nicht verwechseln sollte: die
  gesundheitlichen Richtwerte der Weltgesundheitsorganisation und die rechtlich
  verbindlichen Grenzwerte der Europäischen Union.</p>

  <table>
    <thead><tr><th></th><th>PM2.5</th><th>PM10</th></tr></thead>
    <tbody>
      <tr><td>WHO-Richtwert, Tagesmittel</td><td>15 µg/m³</td><td>45 µg/m³</td></tr>
      <tr><td>WHO-Richtwert, Jahresmittel</td><td>5 µg/m³</td><td>15 µg/m³</td></tr>
      <tr><td>EU-Grenzwert, Jahresmittel (bisher)</td><td>25 µg/m³</td><td>40 µg/m³</td></tr>
      <tr><td>EU-Grenzwert, Jahresmittel (ab 2030)</td><td>10 µg/m³</td><td>20 µg/m³</td></tr>
    </tbody>
  </table>

  <p>Die <strong>WHO</strong> hat ihre Luftgüteleitlinien 2021 deutlich
  verschärft. Ihre Werte beschreiben, ab wann nach heutigem Wissensstand
  gesundheitliche Risiken deutlich ansteigen – sie sind Empfehlungen, kein
  Gesetz.</p>

  <p>Die <strong>EU-Grenzwerte</strong> liegen bislang höher. Mit der
  überarbeiteten Luftqualitätsrichtlinie (EU) 2024/2881, die im Dezember 2024 in
  Kraft getreten ist, werden sie ab 2030 verbindlich abgesenkt. Die EU nähert
  sich damit den WHO-Empfehlungen an, bleibt aber darüber.</p>

  <p>Wichtig für das Verständnis unserer Messwerte: All diese Werte sind
  <strong>Mittelwerte über einen Tag oder ein Jahr</strong>. Ein Momentanwert
  kann kurzzeitig deutlich darüber liegen, ohne dass ein Grenzwert
  überschritten wäre – etwa wenn gerade ein Lastwagen vorbeifährt oder jemand in
  der Nachbarschaft den Kamin anheizt. Aussagekräftig wird die Messung erst über
  längere Zeiträume.</p>

  <h2 id="grenzen-der-messung">Was ein preiswerter Sensor messen kann – und was nicht</h2>

  <p>Unsere Station arbeitet mit einem optischen Sensor. Ein Ventilator saugt
  Luft an, ein Laserstrahl durchleuchtet sie, und aus dem gestreuten Licht wird
  berechnet, wie viele Teilchen welcher Größe unterwegs sind. Das ist ein
  robustes und preiswertes Verfahren – aber es hat Schwächen, die man kennen
  muss, um die Werte richtig zu lesen.</p>

  <h3>Luftfeuchtigkeit</h3>

  <p>Der Sensor kann nicht unterscheiden, ob ein Teilchen ein Staubkorn oder ein
  Wassertröpfchen ist. Bei hoher Luftfeuchtigkeit lagern sich Wassermoleküle an
  Partikel an und lassen sie anschwellen. Der Sensor misst dann zu hoch,
  manchmal um ein Vielfaches. Deshalb misst unsere Station seit August 2026 auch
  die Luftfeuchte. Zeiträume mit über 85 % Feuchte sind im Diagramm blau
  hinterlegt.</p>

  <h3>Technische Fehler</h3>

  <p>Liegen PM2.5 und PM10 fast gleichauf, ist das ein Warnzeichen. Lange haben
  wir dafür die Luftfeuchte verantwortlich gemacht – bis die Messdaten das
  widerlegt haben: Das Muster blieb auch bei trockener Luft bestehen. Die
  Ursache war eine zu niedrige Versorgungsspannung: Der Sensor lief mit 3 statt
  mit 5 Volt. Wie wir das herausgefunden haben, steht auf der Seite
  <a href="<?= h(am_link('fehlersuche', 'falsche-werte')) ?>">Fehlersuche</a>.</p>

  <h3>Keine amtliche Messung</h3>

  <p>Diese Station ist deshalb <strong>keine amtliche Messstelle</strong>. Für
  rechtsverbindliche Aussagen sind die Messnetze der Länder und des
  Umweltbundesamtes zuständig, die mit erheblich aufwendigeren Referenzverfahren
  arbeiten. Der Wert solcher Stationen liegt woanders: in der räumlichen Dichte
  vieler Geräte, in der Sichtbarkeit lokaler Unterschiede – und darin, dass
  Messen nachvollziehbar und anfassbar wird.</p>

  <?= am_kids(
      '<p>Unser Sensor zählt die Krümel mit Licht: Ein kleiner Ventilator saugt '
    . 'Luft an, ein Laser leuchtet hinein, und jedes Teilchen glitzert kurz auf. '
    . 'Aber der Sensor ist nicht schlau genug, um ein Staubkorn von einem '
    . 'winzigen Wassertropfen zu unterscheiden. Wenn es draußen sehr feucht ist, '
    . 'zählt er zu viel. Und wenn die Luft nicht richtig hineinkommt, zählt er '
    . 'falsch. Darum muss man Messwerte immer prüfen, bevor man ihnen glaubt.</p>',
      'Für Kinder erklärt'
  ) ?>

  <h2 id="fragen">Häufige Fragen</h2>

  <h3>Warum ist PM10 immer größer als PM2.5?</h3>
  <p>Weil PM10 die kleineren Teilchen mit einschließt. PM10 bedeutet „alle
  Teilchen bis 10 Mikrometer", und die Teilchen bis 2,5 Mikrometer gehören dazu.
  Liegen beide Werte dicht beieinander, besteht der Staub entweder fast nur aus
  sehr feinen Partikeln, der Sensor misst Luftfeuchtigkeit – oder mit dem
  Sensor stimmt etwas nicht.</p>

  <h3>Ab welchem Wert wird es kritisch?</h3>
  <p>Für einen einzelnen Momentanwert lässt sich das nicht sagen, weil alle
  Richt- und Grenzwerte Mittelwerte über einen Tag oder ein Jahr sind. Als grobe
  Orientierung: Tagesmittelwerte unter 15 µg/m³ (PM2.5) gelten nach WHO als
  unbedenklich, ab 25 µg/m³ wird der bisherige EU-Grenzwert erreicht.</p>

  <h3>Wo finde ich die Rohdaten?</h3>
  <p>Die Station sendet ihre Messwerte an
  <a href="https://sensor.community/" rel="noopener">Sensor.Community</a>, ein
  weltweites Netz aus vielen tausend selbstgebauten Messstationen. Alle Daten
  dort stehen unter einer freien Lizenz und können von jedem heruntergeladen und
  ausgewertet werden.</p>

  <h3>Kann ich selbst so eine Station bauen?</h3>
  <p>Ja. Die Bauanleitung von Sensor.Community ist frei verfügbar, und die
  Grundversion lässt sich ohne Löten aufbauen. Was sie kostet, hängt stark vom
  Standort ab: Wo WLAN vorhanden ist, reichen Sensor, Mikrocontroller, Gehäuse
  und Netzteil. Ohne WLAN – wie bei uns – kommen ein LTE-Router und eine
  Mobilfunkkarte dazu, und das kostet deutlich mehr als die Sensoren selbst. Wie
  unsere Station aufgebaut ist, steht auf der Seite
  <a href="<?= h(am_link('aufbau')) ?>">Aufbau</a>.</p>


</article>
</main>
<?php am_page_end(); ?>
