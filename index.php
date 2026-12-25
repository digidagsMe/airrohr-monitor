<?php
/**
 * AirRohr-Monitor – Dashboard
 *
 * Liefert das Web-Frontend aus und beantwortet unter ?api=series
 * die Datenabfragen des Frontends.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/layout.php';

$cfg = am_config();

// ---------------------------------------------------------------------
// API-Endpunkt
// ---------------------------------------------------------------------

if (($_GET['api'] ?? '') === 'series') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    try {
        // Wenn kein Cronjob eingerichtet ist, holt der erste Seitenaufruf
        // nach Ablauf des Intervalls die Daten selbst nach.
        if (($cfg['collect_on_view'] ?? true)) {
            @am_collect(false);
        }

        $ranges = [
            '1h'  => 3600,
            '6h'  => 6 * 3600,
            '24h' => 86400,
            '7d'  => 7 * 86400,
            '30d' => 30 * 86400,
            'all' => 0,
        ];
        $key  = $_GET['range'] ?? '24h';
        $span = $ranges[$key] ?? 86400;
        $from = $span > 0 ? time() - $span : 0;

        // Lange Zeitraeume verdichten: Seit dem Archiv-Import umfasst die
        // Datenbank ein ganzes Jahr, teils mit einem Wert alle 145 s.
        $first = $span > 0
            ? $from
            : (int) (am_db()->query('SELECT MIN(ts) FROM measurements')->fetchColumn() ?: time());
        $bucket = am_bucket_for(time() - $first);

        $series  = am_series($from, $bucket);
        $outages = am_outages($from);
        $climate = am_climate_series($from, $bucket);

        // Feste Achsengrenzen mitliefern. Ohne sie zieht Chart.js die
        // Zeitachse bei nur einem Messwert auf wenige Millisekunden
        // zusammen und der Graph wirkt leer.
        $winTo   = time();
        $winFrom = $span > 0
            ? $winTo - $span
            : ($series ? (int) $series[0][0] : $winTo - 3600);
        if ($winFrom >= $winTo) {
            $winFrom = $winTo - 3600;
        }

        echo json_encode([
            'status'   => am_status(),
            'series'   => $series,
            'outages'  => $outages,
            'climate'  => $climate,
            'humid'    => am_humid_periods($climate, $bucket),
            'bucket'   => $bucket,
            'phases'   => array_map(static fn ($p) => [
                'from' => $p['from'], 'to' => $p['to'], 'type' => $p['type'],
                'label' => $p['label'], 'text' => $p['text'],
            ], array_values(array_filter(am_phases(), static fn ($p) => $p['chart']))),
            'stats'    => am_outage_stats($from, $outages, $series),
            'window'   => ['from' => $winFrom, 'to' => $winTo],
            'limits'   => $cfg['limits'],
            'range'    => $key,
            'interval' => (int) $cfg['poll_interval_minutes'],
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Sensorbezeichnung und genauer Standort bleiben verborgen; fuer
// Suchmaschinen wird nur die Stadt genannt.
$showDetails = (bool) ($cfg['show_sensor_details'] ?? false);
$title       = htmlspecialchars((string) ($cfg['public_title'] ?? 'Feinstaub-Messstation'), ENT_QUOTES, 'UTF-8');
$heading     = htmlspecialchars((string) ($cfg['public_heading'] ?? 'Feinstaub-Messstation'), ENT_QUOTES, 'UTF-8');
// Einleitung: im Repository gepflegt, nicht mehr in config.php
$intro = 'Diese Messstation gehört zu einem Schülerprojekt von '
    . '<a href="' . h($cfg['link_project'] ?? 'https://digidags.org/openlab26') . '" rel="noopener">'
    . h($cfg['organisation'] ?? 'DIGIdags') . '</a>. '
    . 'In den Kursen Digital Tinkering, Lego Club und Robotics haben Kinder im Sommersemester 2026 '
    . 'an <em>Miniville</em> gebaut – einer Miniaturstadt aus Karton, Papier und funktionierender '
    . 'Elektronik. Es geht dabei immer um dieselbe Kette: '
    . '<strong>Sensor → Messwert → Verarbeitung → Aktor.</strong> '
    . 'Ein Ultraschallsensor öffnet eine Schranke, eine Solarzelle dreht ein Haus zur Sonne. '
    . 'Der Feinstaubsensor ist das reale Gegenstück dazu: Er misst im Dauerbetrieb die '
    . 'Luftqualität im Freien und zeigt, dass Sensorik keine Spielerei ist, sondern '
    . 'Umweltbedingungen sichtbar macht.';
$label       = $showDetails
    ? htmlspecialchars((string) ($cfg['sensor_label'] ?? ''), ENT_QUOTES, 'UTF-8')
    : '';

$e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};

$indexable = (bool) ($cfg['indexable'] ?? false);
$canonical = rtrim((string) ($cfg['canonical_url'] ?? ''), '/');
$descr     = (string) ($cfg['meta_description'] ?? '');
$place     = (string) ($cfg['place_name'] ?? '');
$org       = (string) ($cfg['organisation'] ?? '');

// Serverseitig gerenderte Messwerte. Wichtig fuer Suchmaschinen:
// Crawler fuehren kein JavaScript aus, sehen ohne diese Werte also
// eine leere Seite.
try {
    $ssr = am_status();
} catch (Throwable $ex) {
    $ssr = ['last_ts' => null, 'last_pm25' => null, 'last_pm10' => null,
            'online' => false, 'age_seconds' => null];
}

$ssrPm25 = $ssr['last_pm25'] !== null ? number_format((float) $ssr['last_pm25'], 1, ',', '') : null;
$ssrPm10 = $ssr['last_pm10'] !== null ? number_format((float) $ssr['last_pm10'], 1, ',', '') : null;
$ssrWhen = $ssr['last_ts'] !== null ? (int) $ssr['last_ts'] : null;

// --- Strukturierte Daten (schema.org) --------------------------------
$ld = [
    '@context' => 'https://schema.org',
    '@graph'   => [
        [
            '@type'       => 'Dataset',
            '@id'         => $canonical . '#dataset',
            'name'        => 'Feinstaubmessungen PM2.5 und PM10, ' . $place,
            'description' => 'Fortlaufende Messreihe der Partikelkonzentrationen '
                . 'PM2.5 und PM10 einer Sensor.Community-Messstation in ' . $place
                . '. Die Werte werden alle fünf Minuten aktualisiert.',
            'license'     => 'https://creativecommons.org/publicdomain/zero/1.0/',
            'creator'     => ['@type' => 'Organization', 'name' => $org,
                              'url' => (string) ($cfg['link_home'] ?? '')],
            'isAccessibleForFree' => true,
            'keywords'    => ['Feinstaub', 'PM2.5', 'PM10', 'Luftqualität',
                              $place, 'Umweltmessung', 'Sensor.Community'],
            'spatialCoverage' => [
                '@type'   => 'Place',
                'address' => ['@type' => 'PostalAddress',
                              'addressLocality' => $place,
                              'addressCountry'  => (string) ($cfg['place_country'] ?? 'DE')],
            ],
            'variableMeasured' => [
                ['@type' => 'PropertyValue', 'name' => 'PM2.5', 'unitText' => 'µg/m³',
                 'description' => 'Partikel mit einem Durchmesser bis 2,5 Mikrometer']
                 + ($ssrPm25 !== null ? ['value' => (float) $ssr['last_pm25']] : []),
                ['@type' => 'PropertyValue', 'name' => 'PM10', 'unitText' => 'µg/m³',
                 'description' => 'Partikel mit einem Durchmesser bis 10 Mikrometer']
                 + ($ssrPm10 !== null ? ['value' => (float) $ssr['last_pm10']] : []),
            ],
            'measurementTechnique' => 'Optische Streulichtmessung (Nova Fitness SDS011)',
        ],
        [
            '@type' => 'WebPage',
            '@id'   => $canonical . '#webpage',
            'url'   => $canonical,
            'name'  => (string) ($cfg['public_title'] ?? ''),
            'description' => $descr,
            'inLanguage'  => 'de-DE',
            'about'       => ['@id' => $canonical . '#dataset'],
            'isPartOf'    => ['@type' => 'WebSite', 'name' => $org,
                              'url' => (string) ($cfg['link_home'] ?? '')],
        ],
    ],
];
if ($ssrWhen !== null) {
    $ld['@graph'][0]['temporalCoverage'] = date('c', $ssrWhen);
    $ld['@graph'][1]['dateModified']     = date('c', $ssrWhen);
}
// Seitenrahmen mit Meta-Angaben, Navigation und strukturierten Daten
am_page_start([
    'slug'        => 'live',
    'title'       => (string) ($cfg['public_title'] ?? 'Feinstaub-Messstation'),
    'description' => $descr,
    'ld'          => [$ld['@graph'][0]],
    'modified'    => $ssrWhen,
    'updated'     => max(filemtime(__FILE__), (int) @filemtime(__DIR__ . '/phasen.php')),
    'measured'    => $ssrWhen,
    'head'        => '<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>',
]);
?>

  <header>
    <h1><?= $heading ?></h1>

<?php if ($intro !== ''): ?>
    <p class="intro"><?= $intro ?></p>
<?php endif; ?>

<?php if ($showDetails && $label !== ''): ?>
    <p class="sub">
      <?= $label ?> ·
      <a href="https://devices.sensor.community/sensors/<?= (int) $cfg['sensor_id'] ?>/data"
         target="_blank" rel="noopener">bei Sensor.Community ansehen</a>
    </p>
<?php endif; ?>
  </header>

<main>

  <div id="err"></div>
  <div id="alarm"></div>

  <section aria-labelledby="h-aktuell">
  <h2 id="h-aktuell" class="visually-hidden">Aktuelle Messwerte</h2>

  <div class="cards">
    <div class="card">
      <h3>Status</h3>
      <div class="val" id="statusVal" style="font-size:24px"><?=
        $ssrWhen === null ? '–' : ($ssr['online'] ? 'online' : 'offline') ?></div>
      <div class="meta" id="statusMeta"><?php
        if ($ssrWhen === null) {
            echo 'wird geladen …';
        } else {
            echo 'letzter Wert: <time datetime="' . $e(date('c', $ssrWhen)) . '">'
               . $e(date('d.m.Y, H:i', $ssrWhen)) . ' Uhr</time>';
        }
      ?></div>
    </div>
    <div class="card">
      <h3>Feinstaub PM2.5 aktuell</h3>
      <div class="val" id="pm25Val"><?= $ssrPm25 === null ? '–' : $e($ssrPm25) ?><small>µg/m³</small></div>
      <div class="meta" id="pm25Meta">Richtwert 24 h: <?= (float) $cfg['limits']['pm25']['good'] ?>
        · Grenzwert: <?= (float) $cfg['limits']['pm25']['bad'] ?></div>
    </div>
    <div class="card">
      <h3>Feinstaub PM10 aktuell</h3>
      <div class="val" id="pm10Val"><?= $ssrPm10 === null ? '–' : $e($ssrPm10) ?><small>µg/m³</small></div>
      <div class="meta" id="pm10Meta">Richtwert 24 h: <?= (float) $cfg['limits']['pm10']['good'] ?>
        · Grenzwert: <?= (float) $cfg['limits']['pm10']['bad'] ?></div>
    </div>
<?php if (am_has_climate()): ?>
    <div class="card">
      <h3>Temperatur</h3>
      <div class="val" id="tempVal"><?=
        isset($ssr['climate']['temp']) && $ssr['climate']['temp'] !== null
          ? $e(number_format((float) $ssr['climate']['temp'], 1, ',', '')) : '–'
      ?><small>°C</small></div>
      <div class="meta" id="tempMeta">&nbsp;</div>
    </div>
    <div class="card">
      <h3>Luftfeuchte</h3>
      <div class="val" id="humVal"><?=
        isset($ssr['climate']['humidity']) && $ssr['climate']['humidity'] !== null
          ? $e(number_format((float) $ssr['climate']['humidity'], 1, ',', '')) : '–'
      ?><small>%</small></div>
      <div class="meta" id="humMeta">&nbsp;</div>
    </div>
<?php endif; ?>
    <div class="card">
      <h3>Letzte Abfrage</h3>
      <div class="val" id="pollVal" style="font-size:20px">–</div>
      <div class="meta" id="pollMeta">&nbsp;</div>
    </div>
  </div>

<?php if ($ssrPm25 !== null || $ssrPm10 !== null): ?>
  <p class="ssr-summary">
    Zuletzt gemessen<?= $ssrWhen !== null ? ' am ' . $e(am_date_de($ssrWhen))
      . ' um ' . $e(date('H:i', $ssrWhen)) . ' Uhr' : '' ?><?= $place !== ''
      ? ' in ' . $e($place) : '' ?>:
    <strong>PM2.5 <?= $e($ssrPm25 ?? '–') ?> µg/m³</strong> und
    <strong>PM10 <?= $e($ssrPm10 ?? '–') ?> µg/m³</strong>.
    Die Werte auf dieser Seite aktualisieren sich automatisch jede Minute.
  </p>
<?php endif; ?>
  </section>

  <section aria-labelledby="h-verlauf">
  <h2 id="h-verlauf" class="visually-hidden">Verlauf der Messwerte</h2>

  <div class="toolbar">
    <button class="rng" data-range="1h">1 Std</button>
    <button class="rng" data-range="6h">6 Std</button>
    <button class="rng" data-range="24h" aria-pressed="true">24 Std</button>
    <button class="rng" data-range="7d">7 Tage</button>
    <button class="rng" data-range="30d">30 Tage</button>
    <button class="rng" data-range="all">alles</button>
    <span class="spacer"></span>
<?php if (am_has_climate()): ?>
    <label class="toggle"><input type="checkbox" id="showHum" checked>
      Luftfeuchte einblenden</label>
<?php endif; ?>
    <button class="rng" id="resetZoom">Zoom zurücksetzen</button>
  </div>

  <div id="thin" class="banner b-warn" style="display:none"></div>

  <div class="chartbox"><canvas id="chart"></canvas></div>
  <div id="clipNote" class="hint" style="display:none"></div>

  <div class="navrow">
    <button class="rng nav" id="panStart" title="Zum Anfang">&#9198;</button>
    <button class="rng nav" id="panLeft" title="Ein halbes Fenster zurück">&#9664;</button>
    <input type="range" id="posSlider" min="0" max="1000" value="1000"
           aria-label="Zeitfenster verschieben">
    <button class="rng nav" id="panRight" title="Ein halbes Fenster vorwärts">&#9654;</button>
    <button class="rng nav" id="panNow" title="Zum aktuellsten Wert">&#9197;</button>
  </div>

  <div class="legend">
    <span><i style="background:var(--pm25)"></i>PM2.5</span>
    <span><i style="background:var(--pm10)"></i>PM10</span>
    <span><i style="background:repeating-linear-gradient(90deg,var(--pm25) 0 5px,transparent 5px 8px);height:3px;vertical-align:3px"></i>WHO-Richtwerte (Tagesmittel) – <a href="<?= h(am_link('feinstaub', 'grenzwerte')) ?>">mehr</a></span>
    <span><i style="background:rgba(217,72,15,.28)"></i>Station sendet nicht</span>
    <span><i style="background:rgba(232,161,58,.32)"></i>Sensor.Community nicht erreichbar</span>
    <span><i style="background:rgba(120,120,120,.28)"></i>Monitor lief nicht (unklar)</span>
    <span><i style="background:repeating-linear-gradient(135deg,rgba(150,150,150,.45) 0 2px,transparent 2px 5px)"></i>Messwerte ungültig – <a href="<?= h(am_link('fehlersuche', 'falsche-werte')) ?>">warum?</a></span>
<?php if (am_has_climate()): ?>
    <span><i style="background:rgba(31,111,235,.18)"></i>hohe Luftfeuchte – Werte zu hoch</span>
<?php endif; ?>
  </div>
  <div class="hint">
    <strong>Zoomen:</strong> Mausrad oder Pinch-Geste.
    <strong>Verschieben:</strong> Schieberegler und Pfeil-Schaltflächen oben,
    waagrechtes Wischen mit zwei Fingern auf dem Trackpad, Pfeiltasten
    ← und → (Pos1 und Ende springen an den Rand) – oder mit gedrückter
    Maustaste ziehen.
    Die Seite aktualisiert sich automatisch jede Minute.
    <br>Die gestrichelten Linien zeigen die WHO-Richtwerte für das Tagesmittel
    (PM2.5: <?= (float) $cfg['limits']['pm25']['good'] ?> µg/m³,
    PM10: <?= (float) $cfg['limits']['pm10']['good'] ?> µg/m³). Einzelne Messwerte
    dürfen kurz darüber liegen – entscheidend ist der Durchschnitt über den Tag.
  </div>

<?php if (am_has_climate()): ?>
  <div class="card" style="margin-top:16px">
    <h3>Temperatur und Luftfeuchte im selben Zeitraum</h3>
    <div class="chartsm" style="height:240px"><canvas id="climChart"></canvas></div>
    <div class="hint">
      Dieses Diagramm läuft mit dem oberen im Gleichlauf: Zoomst oder
      verschiebst du hier, folgt das Feinstaub-Diagramm – und umgekehrt.
      Für den direkten Vergleich kannst du die Luftfeuchte oben auch als
      gestrichelte Linie einblenden.
      Steigt sie nachts stark an und fällt vormittags wieder, während die
      Feinstaubwerte demselben Muster folgen, misst der Sensor überwiegend
      Feuchte und nicht Staub. Die blau hinterlegten Bereiche markieren
      Zeiten über <?= (float) $cfg['humidity_flag_threshold'] ?> % Luftfeuchte.
    </div>
  </div>
<?php endif; ?>

  </section>

  <section aria-labelledby="h-stat">
  <h2 id="h-stat" class="sec">Zuverlässigkeit der Messstation</h2>

  <div class="cards" id="kpis">
    <div class="card"><h3>Verfügbarkeit</h3>
      <div class="val" id="kUptime">–</div><div class="meta" id="kUptimeMeta">&nbsp;</div></div>
    <div class="card"><h3>Ausfälle</h3>
      <div class="val" id="kCount">–</div><div class="meta" id="kCountMeta">&nbsp;</div></div>
    <div class="card"><h3>Typische Dauer</h3>
      <div class="val" id="kMedian" style="font-size:26px">–</div>
      <div class="meta" id="kMedianMeta">&nbsp;</div></div>
    <div class="card"><h3>Längster Ausfall</h3>
      <div class="val" id="kMax" style="font-size:26px">–</div>
      <div class="meta" id="kMaxMeta">&nbsp;</div></div>
  </div>

  <div class="grid2">
    <div class="card">
      <h3>Ausfallzeit nach Tageszeit</h3>
      <div class="chartsm"><canvas id="hourChart"></canvas></div>
      <div class="hint">Ein Balken pro Stunde des Tages, über den gesamten
        Zeitraum aufsummiert. Ein deutlicher Ausschlag am Nachmittag deutet
        auf Hitze hin, ein einzelner immer gleicher Balken auf einen
        regelmäßigen Vorgang wie den LTE-Neuaufbau des Routers.</div>
    </div>
    <div class="card">
      <h3>Ausfallzeit pro Tag</h3>
      <div class="chartsm"><canvas id="dayChart"></canvas></div>
      <div class="hint">Zeigt, ob sich die Lage verbessert oder
        verschlechtert – etwa nach einem Tausch des Netzteils.</div>
    </div>
  </div>

  <div class="card" style="margin-top:16px">
    <h3>Einzelne Ausfälle</h3>
    <div id="outWrap"><div class="meta">wird geladen …</div></div>
  </div>
  </section>

</main>

<section class="prose" aria-labelledby="h-mehr">
  <h2 id="h-mehr">Mehr über die Station</h2>

  <p>Diese Messstation ist ein Lernprojekt: Schüler*innen erfahren an ihr,
  wie aus einem Sensor ein Messwert wird – und wie man herausfindet, ob man
  diesem Messwert trauen kann. Deshalb zeigt das Diagramm oben auch die
  Zeiträume, in denen die Station ausgefallen ist oder falsch gemessen hat.
  Schraffierte Flächen markieren ungültige Messwerte.</p>

  <div class="teasers">
    <a href="<?= h(am_link('aufbau')) ?>"><strong>Aufbau der Station</strong>
      <span>Sensor, Mikrocontroller, Mobilfunk und der Weg der Daten bis auf diese Seite.</span></a>
    <a href="<?= h(am_link('fehlersuche')) ?>"><strong>Fehlersuche</strong>
      <span>Was schiefging, woran man es erkannt hat und wie es behoben wurde.</span></a>
    <a href="<?= h(am_link('feinstaub')) ?>"><strong>Feinstaub erklärt</strong>
      <span>PM2.5 und PM10, Quellen, Grenzwerte und die Grenzen der Messung.</span></a>
    <a href="<?= h(am_link('microbit')) ?>"><strong>micro:bit-Projekt</strong>
      <span>Selbst messen: Luftampel mit micro:bit und Gassensor MQ135.</span></a>
  </div>
</section>


<?php am_page_end(false); ?>

<!-- defer: die Diagramm-Bibliotheken blockieren den Seitenaufbau nicht mehr.
     Das verbessert die Ladezeit und damit auch die Bewertung durch
     Suchmaschinen. Der Text der Seite steht ohnehin ohne JavaScript da. -->
<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script defer src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@3.0.0/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
<script defer src="https://cdn.jsdelivr.net/npm/chartjs-plugin-zoom@2.0.1/dist/chartjs-plugin-zoom.min.js"></script>
<script>
(function () {
  'use strict';

  var currentRange = '24h';
  var chart = null, hourChart = null, dayChart = null, climChart = null;
  var outages = [];
  var humidBands = [];
  var limits = null;   // Richt- und Grenzwerte aus config.php

  var css = getComputedStyle(document.documentElement);
  function v(n) { return css.getPropertyValue(n).trim(); }

  function fmtTime(ts) {
    return new Date(ts * 1000).toLocaleString('de-DE',
      { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
  }

  function fmtDuration(s) {
    if (s < 90) return Math.round(s) + ' s';
    var m = Math.round(s / 60);
    if (m < 90) return m + ' min';
    var h = m / 60;
    if (h < 48) return h.toFixed(1).replace('.', ',') + ' Std';
    return (h / 24).toFixed(1).replace('.', ',') + ' Tage';
  }

  function cls(value, lim) {
    if (value == null) return '';
    if (value <= lim.good) return 'good';
    if (value <= lim.bad) return 'warn';
    return 'bad';
  }

  // Zeichnet farbige Flächen hinter den Kurven: Ausfälle (rot/grau) und
  // Zeiträume mit hoher Luftfeuchte (blau).
  function fillBands(c, bands, colorFor) {
    if (!bands.length) return;
    var x = c.scales.x, area = c.chartArea, ctx = c.ctx;
    if (!x || !area) return;
    ctx.save();
    ctx.beginPath();
    ctx.rect(area.left, area.top, area.right - area.left, area.bottom - area.top);
    ctx.clip();
    bands.forEach(function (o) {
      var x1 = x.getPixelForValue(o.from * 1000);
      var x2 = x.getPixelForValue(o.to * 1000);
      if (x2 < area.left || x1 > area.right) return;
      x1 = Math.max(x1, area.left);
      x2 = Math.min(x2, area.right);
      ctx.fillStyle = colorFor(o);
      ctx.fillRect(x1, area.top, Math.max(x2 - x1, 2), area.bottom - area.top);
    });
    ctx.restore();
  }

  var OUTAGE_COLORS = {
    sensor:  'rgba(217,72,15,0.22)',    // Station hat nichts geliefert
    source:  'rgba(232,161,58,0.28)',   // Sensor.Community nicht erreichbar
    monitor: 'rgba(120,120,120,0.22)'   // Monitor lief nicht
  };
  var OUTAGE_LABELS = {
    sensor:  'Station sendet nicht',
    source:  'Sensor.Community nicht erreichbar',
    monitor: 'Monitor lief nicht'
  };

  var outagePlugin = {
    id: 'outageBands',
    beforeDatasetsDraw: function (c) {
      // Feuchte zuerst, damit Ausfälle darüber liegen
      fillBands(c, humidBands, function () { return 'rgba(31,111,235,0.16)'; });
      fillBands(c, outages, function (o) {
        return OUTAGE_COLORS[o.type] || OUTAGE_COLORS.sensor;
      });
    },
    // Ursache direkt in die Lücke schreiben: waagrecht, wenn sie breit
    // genug ist, sonst senkrecht. Sehr schmale Lücken bleiben ohne Text,
    // beim Hineinzoomen erscheint er.
    afterDatasetsDraw: function (c) {
      var x = c.scales.x, area = c.chartArea, ctx = c.ctx;
      if (!x || !area) return;
      ctx.save();
      ctx.font = '11px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.lineJoin = 'round';
      ctx.lineWidth = 3;
      ctx.strokeStyle = v('--card');
      ctx.fillStyle = v('--ink');
      outages.forEach(function (o) {
        var x1 = Math.max(x.getPixelForValue(o.from * 1000), area.left);
        var x2 = Math.min(x.getPixelForValue(o.to * 1000), area.right);
        var width = x2 - x1;
        if (width < 14) return;
        var text = OUTAGE_LABELS[o.type] || OUTAGE_LABELS.sensor;
        var len = ctx.measureText(text).width;
        var flat = len + 8 <= width;
        if (!flat && len + 8 > area.bottom - area.top) return;
        ctx.save();
        ctx.translate((x1 + x2) / 2, (area.top + area.bottom) / 2);
        if (!flat) ctx.rotate(-Math.PI / 2);
        ctx.strokeText(text, 0, 0);
        ctx.fillText(text, 0, 0);
        ctx.restore();
      });
      ctx.restore();
    }
  };

  // ---- Phasen und Ereignisse (aus phasen.php) ------------------------
  //
  //   location  farbiger Streifen am oberen Rand mit Beschriftung
  //   invalid   schraffierte Fläche, Kurve darin blass
  //   outage    bekannter Ausfall: Beschriftung über der Lücke
  //   event     senkrechte gestrichelte Linie mit Beschriftung
  var phases = [];
  var LOC_COLORS = ['rgba(47,158,68,0.55)', 'rgba(112,72,232,0.55)',
                    'rgba(31,111,235,0.55)', 'rgba(232,89,12,0.55)'];

  function invalidAt(ms) {
    for (var i = 0; i < phases.length; i++) {
      var p = phases[i];
      if (p.type === 'invalid' && ms >= p.from * 1000 &&
          ms <= (p.to || Date.now() / 1000) * 1000) return true;
    }
    return false;
  }

  var hatch = null;
  function hatchPattern(ctx) {
    if (hatch) return hatch;
    var c = document.createElement('canvas');
    c.width = c.height = 8;
    var g = c.getContext('2d');
    g.strokeStyle = 'rgba(150,150,150,0.35)';
    g.lineWidth = 1.5;
    g.beginPath(); g.moveTo(0, 8); g.lineTo(8, 0); g.stroke();
    hatch = ctx.createPattern(c, 'repeat');
    return hatch;
  }

  // ---- Richtwerte als waagrechte Linien ------------------------------
  // WHO-Richtwerte für das Tagesmittel: PM2.5 15 µg/m³, PM10 45 µg/m³.
  // Sie gelten für den Durchschnitt eines ganzen Tages, nicht für einzelne
  // Messwerte – die Linien sind eine Orientierung, kein Alarm.
  var limitPlugin = {
    id: 'limitLines',
    afterDatasetsDraw: function (c) {
      if (!limits) return;
      var y = c.scales.y, area = c.chartArea, ctx = c.ctx;
      if (!y || !area) return;
      var lines = [
        { v: limits.pm25 && limits.pm25.good, color: v('--pm25'), text: 'Richtwert PM2.5' },
        { v: limits.pm10 && limits.pm10.good, color: v('--pm10'), text: 'Richtwert PM10' }
      ];
      ctx.save();
      ctx.font = '11px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
      ctx.textBaseline = 'bottom';
      ctx.textAlign = 'right';
      lines.forEach(function (l) {
        if (!l.v) return;
        var py = y.getPixelForValue(l.v);
        if (py < area.top || py > area.bottom) return;
        ctx.strokeStyle = l.color;
        ctx.globalAlpha = 0.85;
        ctx.lineWidth = 1.5;
        ctx.setLineDash([8, 5]);
        ctx.beginPath();
        ctx.moveTo(area.left, py);
        ctx.lineTo(area.right, py);
        ctx.stroke();
        ctx.setLineDash([]);
        ctx.globalAlpha = 1;
        var label = l.text + ' ' + String(l.v).replace('.', ',') + ' µg/m³';
        var w = ctx.measureText(label).width;
        ctx.fillStyle = v('--card');
        ctx.fillRect(area.right - w - 8, py - 15, w + 6, 13);
        ctx.fillStyle = l.color;
        ctx.fillText(label, area.right - 4, py - 2);
      });
      ctx.restore();
    }
  };

  var phasePlugin = {
    id: 'phases',
    beforeDatasetsDraw: function (c) {
      var inv = phases.filter(function (p) { return p.type === 'invalid'; });
      if (!inv.length) return;
      var pat = hatchPattern(c.ctx);
      fillBands(c, inv.map(function (p) {
        return { from: p.from, to: p.to || Date.now() / 1000 };
      }), function () { return pat; });
    },
    afterDatasetsDraw: function (c) {
      if (!phases.length) return;
      var x = c.scales.x, area = c.chartArea, ctx = c.ctx;
      if (!x || !area) return;
      ctx.save();
      ctx.beginPath();
      ctx.rect(area.left, area.top - 20, area.right - area.left, area.bottom - area.top + 20);
      ctx.clip();
      ctx.font = '11px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
      ctx.textBaseline = 'middle';

      // Beschriftungen in Zeilen verteilen, damit sie sich nicht überlappen
      var rows = [-1e9, -1e9, -1e9];
      function label(text, px, color) {
        var w = ctx.measureText(text).width;
        var lx = px + 4;
        if (lx + w > area.right - 2) lx = Math.max(area.left + 2, px - 4 - w);
        for (var r = 0; r < rows.length; r++) {
          if (lx > rows[r] + 6) {
            rows[r] = lx + w;
            ctx.fillStyle = color;
            ctx.fillText(text, lx, area.top + 26 + r * 14);
            return;
          }
        }
      }

      var locIdx = 0;
      phases.forEach(function (p) {
        var x1 = x.getPixelForValue(p.from * 1000);
        var x2 = p.to ? x.getPixelForValue(p.to * 1000) : x1;
        if (x2 < area.left || x1 > area.right) {
          if (p.type === 'location') locIdx++;
          return;
        }
        var cx1 = Math.max(x1, area.left), cx2 = Math.min(x2, area.right);

        if (p.type === 'location') {
          ctx.fillStyle = LOC_COLORS[locIdx++ % LOC_COLORS.length];
          ctx.fillRect(cx1, area.top, Math.max(cx2 - cx1, 2), 14);
          if (cx2 - cx1 > 60) {
            ctx.fillStyle = '#fff';
            ctx.fillText(p.label, cx1 + 6, area.top + 7);
          }
        } else if (p.type === 'event') {
          ctx.strokeStyle = v('--muted');
          ctx.setLineDash([4, 3]);
          ctx.beginPath();
          ctx.moveTo(x1, area.top + 16);
          ctx.lineTo(x1, area.bottom);
          ctx.stroke();
          ctx.setLineDash([]);
          label(p.label, x1, v('--ink'));
        } else if (p.type === 'invalid' || p.type === 'outage') {
          if (cx2 - cx1 > 70) label(p.label, cx1 + 2, v('--muted'));
        }
      });
      ctx.restore();
    }
  };

  // Kurvenabschnitte in ungültigen Zeiträumen blass zeichnen
  function fadedIfInvalid(color) {
    return function (seg) {
      return invalidAt(seg.p0.parsed.x) ? 'rgba(140,140,140,0.45)' : color;
    };
  }

  // ---- Navigation in der Zeitachse --------------------------------------
  //
  // Drei Wege, die alle dasselbe tun:
  //   1. waagrechtes Wischen mit zwei Fingern auf dem Trackpad
  //   2. die Schaltflächen und der Schieberegler unter dem Graphen
  //   3. Pfeiltasten links/rechts, Pos1/Ende
  // Das Ziehen mit der Maus funktioniert weiterhin, ist aber nicht mehr
  // der einzige Weg.

  var fullWin = null;   // {from, to} in Sekunden – der komplette Zeitraum
  var syncing = false;  // verhindert Endlosschleifen beim Gleichlauf

  // Hält die Zeitachse des Klima-Diagramms mit der des Feinstaub-
  // Diagramms im Gleichlauf – egal ob gezoomt, geschoben oder gesprungen
  // wurde. Ohne das lassen sich die beiden Verläufe kaum vergleichen.
  function syncAxes(source) {
    if (syncing || !chart || !climChart) return;
    var target = (source === chart) ? climChart : chart;
    var s = source.scales.x;
    if (!s) return;
    syncing = true;
    target.options.scales.x.min = s.min;
    target.options.scales.x.max = s.max;
    target.update('none');
    syncing = false;
  }

  // Verschiebt das Sichtfenster um eine Pixelzahl. Positive Werte gehen
  // in die Vergangenheit. Die Umrechnung übernimmt das Zoom-Plugin, damit
  // seine Begrenzungen respektiert werden.
  function panPixels(px) {
    if (!chart || typeof chart.pan !== 'function' || !px) return;
    chart.pan({ x: px }, undefined, 'none');
    syncNav();
    syncAxes(chart);
  }

  // Ein halbes Sichtfenster weit springen
  function panScreens(frac) {
    if (!chart || !chart.chartArea) return;
    var w = chart.chartArea.right - chart.chartArea.left;
    panPixels(-frac * w);
  }

  // Sprung an den Anfang bzw. an das Ende des Zeitraums
  function panToEdge(which) {
    var x = chart && chart.scales ? chart.scales.x : null;
    if (!x || !fullWin) return;
    var span   = x.max - x.min;
    var target = which === 'start'
      ? fullWin.from * 1000
      : fullWin.to * 1000 - span;
    var pxPerMs = (x.right - x.left) / span;
    panPixels((x.min - target) * pxPerMs);
  }

  // Regler und Schaltflächen an den aktuellen Zoom-Zustand anpassen
  function syncNav() {
    var sl = document.getElementById('posSlider');
    var x  = chart && chart.scales ? chart.scales.x : null;
    if (!sl || !x || !fullWin) return;

    var lo    = fullWin.from * 1000;
    var hi    = fullWin.to * 1000;
    var span  = x.max - x.min;
    var range = (hi - lo) - span;

    var atStart = (x.min - lo) <= span * 0.005;
    var atEnd   = (hi - x.max) <= span * 0.005;

    if (range <= 0) {
      // Der gesamte Zeitraum ist sichtbar – nichts zu verschieben
      sl.disabled = true;
      sl.value = 1000;
      atStart = atEnd = true;
    } else {
      sl.disabled = false;
      if (document.activeElement !== sl) {
        sl.value = Math.round(Math.min(1, Math.max(0, (x.min - lo) / range)) * 1000);
      }
    }

    document.getElementById('panStart').disabled = atStart;
    document.getElementById('panLeft').disabled  = atStart;
    document.getElementById('panRight').disabled = atEnd;
    document.getElementById('panNow').disabled   = atEnd;
  }

  function wireNav() {
    document.getElementById('panLeft')
      .addEventListener('click', function () { panScreens(-0.5); });
    document.getElementById('panRight')
      .addEventListener('click', function () { panScreens(0.5); });
    document.getElementById('panStart')
      .addEventListener('click', function () { panToEdge('start'); });
    document.getElementById('panNow')
      .addEventListener('click', function () { panToEdge('end'); });

    var sl = document.getElementById('posSlider');
    sl.addEventListener('input', function () {
      var x = chart && chart.scales ? chart.scales.x : null;
      if (!x || !fullWin) return;
      var lo    = fullWin.from * 1000;
      var hi    = fullWin.to * 1000;
      var span  = x.max - x.min;
      var range = (hi - lo) - span;
      if (range <= 0) return;
      var target  = lo + (Number(sl.value) / 1000) * range;
      var pxPerMs = (x.right - x.left) / span;
      if (chart.pan) chart.pan({ x: (x.min - target) * pxPerMs }, undefined, 'none');
    });

    // Waagrechtes Wischen auf dem Trackpad. Das Zoom-Plugin wertet nur
    // deltaY aus, deshalb gibt es hier keinen Konflikt.
    document.getElementById('chart').addEventListener('wheel', function (e) {
      if (Math.abs(e.deltaX) > Math.abs(e.deltaY) && e.deltaX !== 0) {
        e.preventDefault();
        panPixels(-e.deltaX * 1.5);
      }
    }, { passive: false });

    // Pfeiltasten – solange kein Eingabefeld den Fokus hat
    document.addEventListener('keydown', function (e) {
      var t = document.activeElement;
      if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA')) return;
      if (e.key === 'ArrowLeft')       { e.preventDefault(); panScreens(-0.25); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); panScreens(0.25); }
      else if (e.key === 'Home')       { e.preventDefault(); panToEdge('start'); }
      else if (e.key === 'End')        { e.preventDefault(); panToEdge('end'); }
    });
  }

  // Bei wenigen Messwerten die Punkte sichtbar machen - eine Linie aus
  // einem einzigen Punkt waere sonst unsichtbar.
  function dynamicPointRadius(ctx) {
    var d = ctx.chart.data.datasets[ctx.datasetIndex].data;
    var n = 0;
    for (var i = 0; i < d.length; i++) { if (d[i] && d[i].y !== null) n++; }
    if (n <= 12) return 4;
    if (n <= 60) return 2;
    return 0;
  }

  function buildChart() {
    var ctx = document.getElementById('chart').getContext('2d');
    chart = new Chart(ctx, {
      type: 'line',
      data: {
        datasets: [
          { label: 'PM2.5', data: [], borderColor: v('--pm25'),
            backgroundColor: v('--pm25'), borderWidth: 2,
            pointRadius: dynamicPointRadius, pointHoverRadius: 4,
            tension: 0.25, spanGaps: false,
            segment: { borderColor: fadedIfInvalid(v('--pm25')) } },
          { label: 'PM10', data: [], borderColor: v('--pm10'),
            backgroundColor: v('--pm10'), borderWidth: 2,
            pointRadius: dynamicPointRadius, pointHoverRadius: 4,
            tension: 0.25, spanGaps: false,
            segment: { borderColor: fadedIfInvalid(v('--pm10')) } },
          // Luftfeuchte auf eigener rechter Achse - dieselbe Zeitachse,
          // damit sich der Zusammenhang direkt ablesen lässt.
          { label: 'Luftfeuchte', yAxisID: 'yH', data: [],
            borderColor: v('--hum'), backgroundColor: v('--hum'),
            borderWidth: 1.5, borderDash: [5, 3], pointRadius: 0,
            tension: 0.25, spanGaps: false }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        parsing: false,
        interaction: { mode: 'nearest', axis: 'x', intersect: false },
        scales: {
          x: {
            type: 'time',
            time: { tooltipFormat: 'dd.MM.yyyy HH:mm' },
            grid: { color: v('--line') },
            ticks: { color: v('--muted'), maxRotation: 0, autoSkipPadding: 20 }
          },
          y: {
            beginAtZero: true,
            title: { display: true, text: 'µg/m³', color: v('--muted') },
            grid: { color: v('--line') },
            ticks: { color: v('--muted') }
          },
          yH: {
            position: 'right', min: 0, max: 100, display: false,
            grid: { drawOnChartArea: false },
            title: { display: true, text: '% rel. Feuchte', color: v('--hum') },
            ticks: { color: v('--muted') }
          }
        },
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: function (c) {
                if (c.parsed.y == null) return c.dataset.label + ': –';
                var unit = (c.dataset.yAxisID === 'yH') ? ' %' : ' µg/m³';
                return c.dataset.label + ': ' + c.parsed.y.toFixed(1) + unit;
              }
            }
          },
          zoom: {
            // threshold 2 statt der Voreinstellung 10: das Ziehen setzt
            // fast sofort ein und ringt nicht mehr mit dem Tooltip.
            pan: { enabled: true, mode: 'x', threshold: 2,
                   onPan: function (c) { syncAxes(c.chart); },
                   onPanComplete: function (c) { syncNav(); syncAxes(c.chart); } },
            zoom: { wheel: { enabled: true }, pinch: { enabled: true }, mode: 'x',
                    onZoom: function (c) { syncAxes(c.chart); },
                    onZoomComplete: function (c) { syncNav(); syncAxes(c.chart); } }
          }
        }
      },
      plugins: [outagePlugin, phasePlugin, limitPlugin]
    });
  }

  function renderStatus(s, limits) {
    var sv = document.getElementById('statusVal');
    var sm = document.getElementById('statusMeta');
    var alarm = document.getElementById('alarm');
    alarm.innerHTML = '';

    if (s.last_ts === null) {
      sv.innerHTML = '<span class="dot bg-bad"></span>keine Daten';
      sm.textContent = 'Es wurden noch keine Messwerte gespeichert.';
    } else if (!s.online && s.last_poll_ok === false) {
      // Die Abfrage selbst schlägt fehl: Ob die Station sendet, ist offen.
      sv.innerHTML = '<span class="dot bg-warn"></span>unklar';
      sm.textContent = 'Sensor.Community nicht erreichbar – letzter Wert ' +
                       fmtTime(s.last_ts) + '. Die Station sendet vermutlich weiter.';
    } else if (!s.online) {
      sv.innerHTML = '<span class="dot bg-bad"></span>offline';
      sm.textContent = 'seit ' + fmtDuration(s.age_seconds) +
                       ' keine Daten – zuletzt ' + fmtTime(s.last_ts);
    } else if (s.stale) {
      sv.innerHTML = '<span class="dot bg-warn"></span>verzögert';
      sm.textContent = 'letzter Wert vor ' + fmtDuration(s.age_seconds) +
                       ' (' + fmtTime(s.last_ts) + ')';
    } else {
      sv.innerHTML = '<span class="dot bg-good"></span>online';
      sm.textContent = 'letzter Wert vor ' + fmtDuration(s.age_seconds) +
                       ' (' + fmtTime(s.last_ts) + ')';
    }

    // Frühwarnung. Maßstab ist das ALTER des letzten Messwerts, nicht die
    // Zahl leerer Abfragen: Sendet der Sensor seltener als das 5-Minuten-
    // Fenster der API breit ist, sind leere Antworten der Normalfall und
    // kein Anzeichen für einen Ausfall.
    if (s.stale && s.last_ts !== null) {
      alarm.innerHTML =
        '<div class="banner b-warn"><b>Der Sensor ist überfällig.</b>' +
        'Der letzte Messwert ist ' + fmtDuration(s.age_seconds) + ' alt. ' +
        'Im Normalbetrieb wird er höchstens ' + fmtDuration(s.normal_max_age) +
        ' alt (Sendeintervall ' + fmtDuration(s.send_interval) +
        ' plus Abfrageintervall). Als Ausfall gewertet wird das nach ' +
        fmtDuration(s.threshold) + '.' +
        '</div>';
    } else if (s.last_poll_ok === false) {
      alarm.innerHTML =
        '<div class="banner b-warn"><b>Die letzte Abfrage ist fehlgeschlagen.</b>' +
        (s.last_poll_note ? s.last_poll_note + ' – ' : '') +
        'Das sagt noch nichts über den Sensor aus, sondern über die Verbindung ' +
        'dieses Servers zu Sensor.Community.</div>';
    }

    // Karte "Letzte Abfrage"
    var pv = document.getElementById('pollVal');
    var pm = document.getElementById('pollMeta');
    if (s.last_poll_ts === null) {
      pv.innerHTML = '<span class="dot bg-bad"></span>nie';
      pm.textContent = 'Es wurde noch nie abgefragt – läuft der Cronjob?';
    } else {
      var pAge = s.now - s.last_poll_ts;
      // Eine leere Antwort ist bei langem Sendeintervall normal und wird
      // deshalb nicht als Warnung eingefärbt.
      pv.innerHTML = '<span class="dot ' +
        (s.last_poll_ok ? 'bg-good' : 'bg-bad') +
        '"></span>vor ' + fmtDuration(pAge);
      pm.textContent = s.last_poll_ok
        ? ('erfolgreich, ' + fmtTime(s.last_poll_ts) +
           (s.empty_streak > 0
              ? ' · ' + s.empty_streak + '× ohne neue Werte' : ''))
        : ('fehlgeschlagen: ' + (s.last_poll_note || 'unbekannt'));
    }

    function card(id, val, lim) {
      var e = document.getElementById(id + 'Val');
      var m = document.getElementById(id + 'Meta');
      if (val == null) {
        e.innerHTML = '–<small>µg/m³</small>';
        e.className = 'val';
        m.textContent = '';
        return;
      }
      e.innerHTML = val.toFixed(1).replace('.', ',') + '<small>µg/m³</small>';
      e.className = 'val ' + cls(val, lim);
      m.textContent = 'Richtwert 24 h: ' + lim.good + ' · Grenzwert: ' + lim.bad;
    }

    card('pm25', s.last_pm25, limits.pm25);
    card('pm10', s.last_pm10, limits.pm10);
  }

  // ---- Ausfall-Statistik ------------------------------------------------

  function barOptions(unitLabel) {
    return {
      responsive: true,
      maintainAspectRatio: false,
      animation: false,
      scales: {
        x: { grid: { display: false },
             ticks: { color: v('--muted'), autoSkip: true, maxRotation: 0 } },
        y: { beginAtZero: true,
             title: { display: true, text: unitLabel, color: v('--muted') },
             grid: { color: v('--line') },
             ticks: { color: v('--muted'), precision: 0 } }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: function (c) { return fmtDuration(c.parsed.y * 60); }
          }
        }
      }
    };
  }

  // Zweites Diagramm: Temperatur (linke Achse) und Luftfeuchte (rechts)
  function buildClimateChart() {
    var el = document.getElementById('climChart');
    if (!el) return;
    climChart = new Chart(el.getContext('2d'), {
      type: 'line',
      data: {
        datasets: [
          { label: 'Temperatur', yAxisID: 'yT', data: [], borderColor: '#e8590c',
            backgroundColor: '#e8590c', borderWidth: 2,
            pointRadius: dynamicPointRadius, tension: 0.25, spanGaps: false },
          { label: 'Luftfeuchte', yAxisID: 'yH', data: [], borderColor: '#1f6feb',
            backgroundColor: '#1f6feb', borderWidth: 2, borderDash: [4, 3],
            pointRadius: dynamicPointRadius, tension: 0.25, spanGaps: false }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false, animation: false,
        parsing: false,
        interaction: { mode: 'nearest', axis: 'x', intersect: false },
        scales: {
          x: { type: 'time', time: { tooltipFormat: 'dd.MM.yyyy HH:mm' },
               grid: { color: v('--line') },
               ticks: { color: v('--muted'), maxRotation: 0, autoSkipPadding: 20 } },
          yT: { position: 'left', title: { display: true, text: '°C', color: '#e8590c' },
                grid: { color: v('--line') }, ticks: { color: v('--muted') } },
          yH: { position: 'right', min: 0, max: 100, grid: { drawOnChartArea: false },
                title: { display: true, text: '% rel. Feuchte', color: '#1f6feb' },
                ticks: { color: v('--muted') } }
        },
        plugins: {
          legend: { display: true, labels: { color: v('--muted'), boxWidth: 12 } },
          tooltip: {
            callbacks: {
              label: function (c) {
                if (c.parsed.y == null) return c.dataset.label + ': –';
                return c.dataset.label + ': ' + c.parsed.y.toFixed(1) +
                       (c.datasetIndex === 0 ? ' °C' : ' %');
              }
            }
          },
          // Auch hier zoomen und schieben – die Änderung wird auf das
          // Feinstaub-Diagramm übertragen.
          zoom: {
            pan: { enabled: true, mode: 'x', threshold: 2,
                   onPan: function (c) { syncAxes(c.chart); },
                   onPanComplete: function (c) { syncAxes(c.chart); syncNav(); } },
            zoom: { wheel: { enabled: true }, pinch: { enabled: true }, mode: 'x',
                    onZoom: function (c) { syncAxes(c.chart); },
                    onZoomComplete: function (c) { syncAxes(c.chart); syncNav(); } }
          }
        }
      },
      plugins: [{
        id: 'climBands',
        beforeDatasetsDraw: function (c) {
          fillBands(c, humidBands, function () { return 'rgba(31,111,235,0.16)'; });
        }
      }]
    });
  }

  // Fuegt in jeder Ausfall-Luecke einen Leerpunkt ein, damit die Linie
  // dort abbricht statt die Luecke gerade zu ueberbruecken
  // (wie bei den Feinstaub-Linien in load()).
  function breakAtOutages(arr) {
    (outages || []).forEach(function (o) {
      arr.push({ x: (o.from + o.to) / 2 * 1000, y: null });
    });
    arr.sort(function (p, q) { return p.x - q.x; });
  }

  function renderClimate(d) {
    var st = d.status || {};
    var cl = st.climate;

    var tv = document.getElementById('tempVal');
    var hv = document.getElementById('humVal');
    if (tv && cl) {
      if (cl.temp !== null) {
        tv.innerHTML = cl.temp.toFixed(1).replace('.', ',') + '<small>°C</small>';
      }
      document.getElementById('tempMeta').textContent =
        cl.pressure !== null ? 'Luftdruck ' + Math.round(cl.pressure) + ' hPa' : '';
    }
    if (hv && cl) {
      if (cl.humidity !== null) {
        hv.innerHTML = cl.humidity.toFixed(1).replace('.', ',') + '<small>%</small>';
        var high = cl.humidity >= (st.humidity_limit || 85);
        hv.className = 'val ' + (high ? 'warn' : '');
        document.getElementById('humMeta').textContent = high
          ? 'über ' + (st.humidity_limit || 85) + ' % – Feinstaubwerte zu hoch'
          : 'unkritisch für die Feinstaubmessung';
      }
    }

    if (!climChart) return;
    var t = [], h = [];
    (d.climate || []).forEach(function (r) {
      var x = r[0] * 1000;
      t.push({ x: x, y: r[1] });
      h.push({ x: x, y: r[2] });
    });
    breakAtOutages(t);
    breakAtOutages(h);
    climChart.data.datasets[0].data = t;
    climChart.data.datasets[1].data = h;
    // Zeitachse vom Feinstaub-Diagramm übernehmen, nicht neu setzen –
    // sonst würde ein bestehender Zoom beim Neuladen verlorengehen.
    var x = chart && chart.scales ? chart.scales.x : null;
    if (x) {
      climChart.options.scales.x.min = x.min;
      climChart.options.scales.x.max = x.max;
    } else if (d.window) {
      climChart.options.scales.x.min = d.window.from * 1000;
      climChart.options.scales.x.max = d.window.to * 1000;
    }
    climChart.update('none');
  }

  function buildStatCharts() {
    hourChart = new Chart(document.getElementById('hourChart').getContext('2d'), {
      type: 'bar',
      data: {
        labels: Array.from({ length: 24 }, function (_, i) {
          return (i < 10 ? '0' : '') + i;
        }),
        datasets: [{ data: [], backgroundColor: 'rgba(217,72,15,0.65)',
                     borderRadius: 3, barPercentage: 0.9, categoryPercentage: 0.9 }]
      },
      options: barOptions('Minuten')
    });

    dayChart = new Chart(document.getElementById('dayChart').getContext('2d'), {
      type: 'bar',
      data: { labels: [], datasets: [{ data: [],
              backgroundColor: 'rgba(217,72,15,0.65)', borderRadius: 3 }] },
      options: barOptions('Minuten')
    });
  }

  function renderStats(st) {
    if (!st) return;

    function set(id, val, meta) {
      document.getElementById(id).textContent = val;
      document.getElementById(id + 'Meta').textContent = meta;
    }

    var up = st.uptime_pct;
    var e  = document.getElementById('kUptime');
    e.textContent = up.toFixed(2).replace('.', ',') + ' %';
    e.className = 'val ' + (up >= 99 ? 'good' : (up >= 95 ? 'warn' : 'bad'));
    document.getElementById('kUptimeMeta').textContent =
      'beobachtet seit ' + fmtTime(st.window_start);

    set('kCount', String(st.count),
        st.count === 0 ? 'keine Ausfälle im Zeitraum'
                       : st.per_day.toFixed(1).replace('.', ',') + ' pro Tag im Schnitt');

    set('kMedian', st.count ? fmtDuration(st.median_secs) : '–',
        st.count ? 'Mittelwert ' + fmtDuration(st.avg_secs) : '');

    set('kMax', st.count ? fmtDuration(st.max_secs) : '–',
        st.count ? 'insgesamt ' + fmtDuration(st.total_secs) + ' ohne Daten' : '');

    hourChart.data.datasets[0].data = st.by_hour.map(function (s) {
      return Math.round(s / 60);
    });
    hourChart.update('none');

    dayChart.data.labels = st.by_day.map(function (d) {
      var p = d.date.split('-');
      return p[2] + '.' + p[1] + '.';
    });
    dayChart.data.datasets[0].data = st.by_day.map(function (d) {
      return Math.round(d.secs / 60);
    });
    dayChart.update('none');
  }

  function renderOutages(list) {
    var wrap = document.getElementById('outWrap');
    if (!list.length) {
      wrap.innerHTML = '<div class="meta">Keine Ausfälle im gewählten Zeitraum.</div>';
      return;
    }
    var rows = list.slice().reverse().map(function (o) {
      return '<tr><td>' + fmtTime(o.from) + '</td><td>' + fmtTime(o.to) +
             '</td><td>' + fmtDuration(o.secs) + '</td><td><span class="pill">' +
             (OUTAGE_LABELS[o.type] || OUTAGE_LABELS.sensor) +
             '</span></td></tr>';
    }).join('');
    wrap.innerHTML =
      '<table class="out"><thead><tr><th>von</th><th>bis</th><th>Dauer</th>' +
      '<th>Einordnung</th></tr></thead><tbody>' + rows + '</tbody></table>';
  }

  function load(keepZoom) {
    fetch('?api=series&range=' + encodeURIComponent(currentRange), { cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.error) throw new Error(d.error);
        document.getElementById('err').style.display = 'none';

        outages    = d.outages || [];
        humidBands = d.humid || [];
        limits     = d.limits || null;
        phases     = d.phases || [];

        var a = [], b = [];
        (d.series || []).forEach(function (row) {
          var t = row[0] * 1000;
          a.push({ x: t, y: row[1] });
          b.push({ x: t, y: row[2] });
        });

        // Ausfälle als Lücke in der Linie sichtbar machen
        outages.forEach(function (o) {
          var mid = (o.from + o.to) / 2 * 1000;
          a.push({ x: mid, y: null });
          b.push({ x: mid, y: null });
        });
        a.sort(function (p, q) { return p.x - q.x; });
        b.sort(function (p, q) { return p.x - q.x; });

        // Luftfeuchte auf der rechten Achse desselben Diagramms
        var hum = [];
        (d.climate || []).forEach(function (r) {
          hum.push({ x: r[0] * 1000, y: r[2] });
        });
        breakAtOutages(hum);

        chart.data.datasets[0].data = a;
        chart.data.datasets[1].data = b;

        // Die y-Achse richtet sich nach den gültigen Werten. Ungültige
        // Spitzen (z. B. 1999,9 µg/m³ kurz vor dem Sensorausfall) würden die
        // Kurve sonst zu einem Strich am Boden zusammendrücken.
        var maxAll = 0, maxValid = 0;
        a.concat(b).forEach(function (pt) {
          if (pt.y == null) return;
          if (pt.y > maxAll) maxAll = pt.y;
          if (!invalidAt(pt.x) && pt.y > maxValid) maxValid = pt.y;
        });
        var clip = maxValid > 0 && maxAll > maxValid * 1.3;
        // Die Richtwert-Linien sollen immer sichtbar sein
        var limitTop = limits && limits.pm10 ? limits.pm10.good * 1.15 : 0;
        chart.options.scales.y.max = clip
          ? Math.ceil(Math.max(maxValid * 1.2, limitTop) / 10) * 10
          : undefined;
        chart.options.scales.y.suggestedMax = limitTop || undefined;
        var clipNote = document.getElementById('clipNote');
        if (clipNote) {
          clipNote.style.display = clip ? 'block' : 'none';
          clipNote.textContent = clip
            ? 'Die Skala ist auf die gültigen Messwerte zugeschnitten. Ungültige Werte reichen '
              + 'bis ' + Math.round(maxAll) + ' µg/m³ und sind oben abgeschnitten.'
            : '';
        }
        if (chart.data.datasets[2]) {
          chart.data.datasets[2].data = hum;
        }

        // Zoom zuerst zurücksetzen, damit das Zoom-Plugin die neuen
        // Achsengrenzen als Ausgangszustand übernimmt.
        if (!keepZoom && chart.resetZoom) {
          try { chart.resetZoom('none'); } catch (ignore) {}
        }

        // Zeitachse fest auf den gewählten Zeitraum setzen
        if (d.window) {
          fullWin = d.window;
          chart.options.scales.x.min = d.window.from * 1000;
          chart.options.scales.x.max = d.window.to * 1000;
        }

        applyHumVisibility();
        chart.update('none');
        syncNav();

        // Hinweis, solange die Historie noch zu dünn für eine Linie ist
        var pts = (d.series || []).length;
        var note = document.getElementById('thin');
        if (pts === 0) {
          note.style.display = 'block';
          note.textContent = 'Noch keine Messwerte in diesem Zeitraum. '
            + 'Die Aufzeichnung beginnt mit der ersten Abfrage.';
        } else if (pts < 3) {
          note.style.display = 'block';
          note.textContent = 'Erst ' + pts + ' Messwert' + (pts === 1 ? '' : 'e')
            + ' aufgezeichnet – für eine Linie braucht es mindestens zwei. '
            + 'Die Punkte sind hervorgehoben dargestellt.';
        } else {
          note.style.display = 'none';
        }

        renderStatus(d.status, d.limits);

        // Zeitpunkt des letzten Messwerts auch in der Fußzeile nachführen
        var fm = document.getElementById('footMeasured');
        if (fm && d.status && d.status.last_ts) {
          var lt = new Date(d.status.last_ts * 1000);
          fm.dateTime = lt.toISOString();
          fm.textContent = lt.toLocaleString('de-DE', { day: '2-digit', month: '2-digit',
            year: 'numeric', hour: '2-digit', minute: '2-digit' }) + ' Uhr';
        }
        renderClimate(d);
        renderStats(d.stats);
        renderOutages(outages);
      })
      .catch(function (e) {
        var box = document.getElementById('err');
        box.textContent = 'Fehler beim Laden: ' + e.message;
        box.style.display = 'block';
      });
  }

  document.querySelectorAll('button.rng[data-range]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('button.rng[data-range]').forEach(function (o) {
        o.setAttribute('aria-pressed', 'false');
      });
      btn.setAttribute('aria-pressed', 'true');
      currentRange = btn.dataset.range;
      load(false);
    });
  });

  document.getElementById('resetZoom').addEventListener('click', function () {
    if (chart && chart.resetZoom) chart.resetZoom();
    syncAxes(chart);
    syncNav();
  });

  // Luftfeuchte im Feinstaub-Diagramm ein- und ausblenden
  var humBox = document.getElementById('showHum');
  if (humBox) {
    humBox.addEventListener('change', function () {
      applyHumVisibility();
    });
  }

  function applyHumVisibility() {
    if (!chart || !chart.data.datasets[2]) return;
    var on = !humBox || humBox.checked;
    chart.setDatasetVisibility(2, on);
    chart.options.scales.yH.display = on;
    chart.update('none');
  }

  // Die Bibliotheken oben sind mit "defer" eingebunden und stehen erst
  // zum DOMContentLoaded bereit - deshalb erst dann starten.
  document.addEventListener('DOMContentLoaded', function () {
    buildChart();
    buildClimateChart();
    buildStatCharts();
    wireNav();
    load(false);
    setInterval(function () { load(true); }, 60000);
  });
})();
</script>
</body>
</html>
