<?php
/**
 * AirRohr-Monitor – Dashboard
 *
 * Liefert das Web-Frontend aus und beantwortet unter ?api=series
 * die Datenabfragen des Frontends.
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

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

        $series  = am_series($from);
        $outages = am_outages($from, $series);
        $climate = am_climate_series($from);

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
            'humid'    => am_humid_periods($climate),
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
$intro       = (string) ($cfg['project_intro'] ?? '');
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
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="<?= $indexable ? 'index, follow, max-image-preview:large' : 'noindex, nofollow' ?>">
<title><?= $title ?></title>
<meta name="description" content="<?= $e($descr) ?>">
<?php if ($canonical !== '' && strpos($canonical, 'BITTE-EINTRAGEN') === false): ?>
<link rel="canonical" href="<?= $e($canonical) ?>">
<meta property="og:url" content="<?= $e($canonical) ?>">
<?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:locale" content="de_DE">
<meta property="og:site_name" content="<?= $e($org) ?>">
<meta property="og:title" content="<?= $title ?>">
<meta property="og:description" content="<?= $e($descr) ?>">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="<?= $title ?>">
<meta name="twitter:description" content="<?= $e($descr) ?>">
<meta name="theme-color" content="#1f6feb">
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<script type="application/ld+json"><?= json_encode($ld,
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<style>
  :root {
    --bg:#f5f6f8; --card:#fff; --ink:#1c2330; --muted:#6b7280;
    --line:#e3e6ea; --good:#2f9e44; --warn:#e8a13a; --bad:#d9480f;
    --pm25:#1f6feb; --pm10:#7048e8; --out:#d9480f;
    --hum:#0ca678; --temp:#e8590c;
  }
  @media (prefers-color-scheme: dark) {
    :root { --bg:#14171c; --card:#1c2027; --ink:#e8eaed; --muted:#9aa3af; --line:#2b313a; }
  }
  * { box-sizing:border-box; }
  body { margin:0; background:var(--bg); color:var(--ink);
         font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; }
  .wrap { max-width:1100px; margin:0 auto; padding:20px 16px 60px; }
  h1 { font-size:20px; margin:0 0 8px; }
  .intro { color:var(--muted); font-size:13.5px; line-height:1.6;
           max-width:70ch; margin:0 0 18px; }
  .intro a { color:var(--pm25); }
  .intro strong { color:var(--ink); font-weight:600; }
  .sub { color:var(--muted); font-size:13px; margin-bottom:20px; }
  .sub a { color:inherit; }
  .cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
           gap:12px; margin-bottom:18px; }
  .card { background:var(--card); border:1px solid var(--line); border-radius:12px; padding:16px; }
  .card h2, .card h3 { margin:0 0 6px; font-size:12px; font-weight:600;
             text-transform:uppercase; letter-spacing:.06em; color:var(--muted); }
  .visually-hidden { position:absolute; width:1px; height:1px; padding:0; margin:-1px;
             overflow:hidden; clip:rect(0 0 0 0); white-space:nowrap; border:0; }
  .ssr-summary { font-size:13.5px; color:var(--muted); margin:12px 0 0; }
  .ssr-summary strong { color:var(--ink); }
  .prose { max-width:68ch; margin:44px auto 0; padding-top:28px;
           border-top:1px solid var(--line); font-size:15.5px; line-height:1.72; }
  .prose h2 { font-size:20px; margin:34px 0 10px; }
  .prose h3 { font-size:16px; margin:24px 0 6px; }
  .prose p { margin:0 0 14px; }
  .prose ul { margin:0 0 14px; padding-left:22px; }
  .prose li { margin-bottom:8px; }
  .prose a { color:var(--pm25); }
  footer { max-width:68ch; margin:44px auto 0; padding-top:20px;
           border-top:1px solid var(--line); font-size:13px; color:var(--muted); }
  footer a { color:inherit; }
  footer .small { font-size:12px; margin-top:8px; }
  .val { font-size:34px; font-weight:650; line-height:1.1; font-variant-numeric:tabular-nums; }
  .val small { font-size:14px; font-weight:500; color:var(--muted); margin-left:4px; }
  .meta { font-size:12px; color:var(--muted); margin-top:6px; }
  .dot { display:inline-block; width:9px; height:9px; border-radius:50%; margin-right:6px;
         vertical-align:baseline; }
  .good { color:var(--good); } .warn { color:var(--warn); } .bad { color:var(--bad); }
  .bg-good { background:var(--good); } .bg-warn { background:var(--warn); } .bg-bad { background:var(--bad); }
  .toolbar { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:12px; }
  button.rng { background:var(--card); color:var(--ink); border:1px solid var(--line);
               border-radius:8px; padding:6px 12px; font-size:13px; cursor:pointer; }
  button.rng[aria-pressed="true"] { background:var(--ink); color:var(--bg); border-color:var(--ink); }
  .spacer { flex:1; }
  .chartbox { background:var(--card); border:1px solid var(--line); border-radius:12px;
              padding:12px; height:420px; position:relative; }
  .legend { display:flex; gap:16px; flex-wrap:wrap; font-size:12px;
            color:var(--muted); margin-top:10px; }
  .legend i { display:inline-block; width:12px; height:12px; border-radius:3px;
              margin-right:6px; vertical-align:-2px; }
  .hint { font-size:12px; color:var(--muted); margin-top:10px; }
  table.out { width:100%; border-collapse:collapse; margin-top:10px; font-size:13px; }
  table.out th, table.out td { text-align:left; padding:7px 8px; border-bottom:1px solid var(--line); }
  table.out th { color:var(--muted); font-weight:600; font-size:12px; }
  .pill { display:inline-block; padding:1px 8px; border-radius:999px; font-size:11px;
          border:1px solid var(--line); }
  #err { display:none; background:#fdecea; color:#7f1d1d; border:1px solid #f5c2c0;
         padding:10px 12px; border-radius:10px; margin-bottom:14px; font-size:13px; }
  .banner { padding:11px 14px; border-radius:10px; margin-bottom:14px; font-size:13.5px;
            border:1px solid; }
  .banner b { display:block; margin-bottom:2px; }
  .banner.b-bad  { background:#fdecea; color:#7f1d1d; border-color:#f5c2c0; }
  .banner.b-warn { background:#fdf4e3; color:#7a4a05; border-color:#f0dcb0; }
  h3.sec { font-size:15px; margin:30px 0 12px; padding-top:20px;
           border-top:1px solid var(--line); }
  .grid2 { display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:12px; }
  .chartsm { height:210px; position:relative; margin-top:4px; }
  .chartbox canvas { cursor:grab; }
  .chartbox canvas:active { cursor:grabbing; }
  .navrow { display:flex; gap:8px; align-items:center; margin-top:10px; }
  button.rng.nav { padding:5px 11px; font-size:14px; line-height:1.2; }
  button.rng.nav:disabled { opacity:.35; cursor:default; }
  #posSlider { flex:1; min-width:80px; accent-color:var(--pm25); height:22px; }
  #posSlider:disabled { opacity:.35; }
  label.toggle { display:inline-flex; align-items:center; gap:6px; font-size:13px;
                 color:var(--muted); cursor:pointer; user-select:none; }
  label.toggle input { accent-color:var(--hum); cursor:pointer; }
  .card .hint { margin-top:10px; }
</style>
</head>
<body>
<div class="wrap">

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
    Zuletzt gemessen<?= $ssrWhen !== null ? ' am ' . $e(date('j. F Y', $ssrWhen))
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
    <span><i style="background:rgba(217,72,15,.28)"></i>Sensor lieferte keine Daten</span>
    <span><i style="background:rgba(120,120,120,.28)"></i>Monitor lief nicht (unklar)</span>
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

<article class="prose">

  <h2>Was diese Seite zeigt</h2>

  <p>Auf dieser Seite siehst du, wie viel Feinstaub gerade in der Luft
  einer Messstation in <?= $e($place) ?> ist. Zwei Zahlen stehen dabei im
  Mittelpunkt: <strong>PM2.5</strong> und <strong>PM10</strong>. Beide werden in
  Mikrogramm pro Kubikmeter Luft angegeben, abgekürzt µg/m³. Ein Mikrogramm ist
  ein Millionstel Gramm – es geht also um sehr kleine Mengen, verteilt in einem
  Würfel von einem Meter Kantenlänge.</p>

  <p>Die Messwerte werden alle fünf Minuten neu erhoben und laufend
  aufgezeichnet. Im Diagramm oben kannst du dir den Verlauf über die letzte
  Stunde, den letzten Tag oder mehrere Wochen ansehen. Rot markierte Flächen
  zeigen Zeiträume, in denen die Station keine Daten geliefert hat – dazu weiter
  unten mehr.</p>

  <h2>Was ist Feinstaub überhaupt?</h2>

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

  <p>Die Größe entscheidet darüber, wie tief die Teilchen in den Körper
  gelangen. Gröbere Partikel bleiben überwiegend in Nase und Rachen hängen.
  PM2.5 dringt bis in die Lungenbläschen vor, wo der Gasaustausch stattfindet,
  und die feinsten Teilchen können von dort aus in den Blutkreislauf übergehen.
  Genau deshalb gilt PM2.5 in der Forschung als der gesundheitlich kritischere
  Wert.</p>

  <h2>Woher kommt der Feinstaub?</h2>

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

  <h2>Wie sind die Werte einzuordnen?</h2>

  <p>Es gibt zwei Maßstäbe, die man nicht verwechseln sollte: die
  gesundheitlichen Richtwerte der Weltgesundheitsorganisation und die rechtlich
  verbindlichen Grenzwerte der Europäischen Union.</p>

  <p>Die <strong>WHO</strong> hat ihre Luftgüteleitlinien 2021 deutlich
  verschärft. Sie empfiehlt für PM2.5 einen Jahresmittelwert von 5 µg/m³ und
  einen Tagesmittelwert von 15 µg/m³, für PM10 einen Jahresmittelwert von
  15 µg/m³ und einen Tagesmittelwert von 45 µg/m³. Diese Werte beschreiben,
  ab wann nach heutigem Wissensstand gesundheitliche Risiken deutlich ansteigen –
  sie sind Empfehlungen, kein Gesetz.</p>

  <p>Die <strong>EU-Grenzwerte</strong> liegen bislang höher: 40 µg/m³ im
  Jahresmittel für PM10 und 25 µg/m³ für PM2.5. Mit der überarbeiteten
  Luftqualitätsrichtlinie (EU) 2024/2881, die im Dezember 2024 in Kraft getreten
  ist, werden sie ab 2030 verbindlich abgesenkt: auf 20 µg/m³ für PM10 und
  10 µg/m³ für PM2.5 im Jahresmittel. Die EU nähert sich damit den
  WHO-Empfehlungen an, bleibt aber darüber.</p>

  <p>Wichtig für das Verständnis dieser Seite: All diese Werte sind
  <strong>Mittelwerte über einen Tag oder ein Jahr</strong>. Der Momentanwert
  oben kann kurzzeitig deutlich darüber liegen, ohne dass ein Grenzwert
  überschritten wäre – etwa wenn gerade ein Lastwagen vorbeifährt oder jemand in
  der Nachbarschaft den Kamin anheizt. Aussagekräftig wird die Messung erst über
  längere Zeiträume.</p>

  <h2>Was die Messung nicht leisten kann</h2>

  <p>Die Station arbeitet mit einem optischen Sensor. Ein Ventilator saugt Luft
  an, ein Laserstrahl durchleuchtet sie, und aus dem gestreuten Licht wird
  berechnet, wie viele Teilchen welcher Größe unterwegs sind. Das ist ein
  robustes und preiswertes Verfahren – aber es hat eine bekannte Schwäche.</p>

  <p>Der Sensor kann nicht unterscheiden, ob ein Teilchen ein Staubkorn oder ein
  Wassertröpfchen ist. Bei hoher Luftfeuchtigkeit lagern sich Wassermoleküle an
  Partikel an und lassen sie anschwellen. Der Sensor misst dann zu hoch,
  manchmal um ein Vielfaches. Ein verlässliches Erkennungszeichen dafür: Wenn
  PM2.5 und PM10 fast identisch sind und die Werte nachts stark ansteigen, um am
  Vormittag wieder zu fallen, misst der Sensor überwiegend Feuchte und nicht
  Staub.</p>

  <p>Diese Station ist deshalb <strong>keine amtliche Messstelle</strong>. Für
  rechtsverbindliche Aussagen sind die Messnetze der Länder und des
  Umweltbundesamtes zuständig, die mit erheblich aufwendigeren Referenzverfahren
  arbeiten. Der Wert dieser Station liegt woanders: in der räumlichen Dichte
  vieler solcher Geräte, in der Sichtbarkeit lokaler Unterschiede – und darin,
  dass Messen hier nachvollziehbar und anfassbar wird.</p>

  <h2>Das Projekt hinter der Station</h2>

  <p>Die Messstation gehört zu einem Schülerprojekt von <?= $e($org) ?> in
  <?= $e($place) ?>. In drei Kursen – Digital Tinkering, Lego Club und
  Robotics – haben Kinder ein Semester lang gemeinsam an einer Miniaturstadt aus
  Karton, Papier und funktionierender Elektronik gebaut.</p>

  <p>Der rote Faden ist dabei immer derselbe:
  <strong>Sensor → Messwert → Verarbeitung → Entscheidung → Aktor.</strong>
  Ein Ultraschallsensor erkennt ein Fahrzeug, ein Mikrocontroller verarbeitet
  das Signal, ein Servomotor öffnet die Schranke. Eine Solarzelle meldet, wo die
  Sonne steht, und ein Motor dreht das Haus dorthin. Ein Lichtsensor lässt eine
  Straßenlaterne angehen.</p>

  <p>Die Feinstaubstation ist das reale Gegenstück zu diesen Modellen. Sie zeigt,
  dass die gleiche Kette auch außerhalb des Klassenraums funktioniert und dass
  Sensorik keine technische Spielerei ist: Sie macht etwas sichtbar, das man
  weder sehen noch riechen kann, und liefert damit die Grundlage für
  Entscheidungen – wann man lüftet, wo man joggt, welche Route Kinder zur Schule
  nehmen.</p>

  <p>Die Kinder bauen diese Station nicht selbst. Sie ist ein
  Anschauungsobjekt, an dem sichtbar wird, wohin die kleinen Experimente führen
  können. Aufgebaut ist sie bewusst offen: Wer nachfragt, bekommt jedes Kabel
  erklärt.</p>

  <h2>Warum hier auch Ausfälle dokumentiert werden</h2>

  <p>Ungewöhnlich an dieser Seite ist, dass sie ihre eigenen Lücken zeigt. Die
  Station hängt an einer Mobilfunkverbindung mit knappem Datenvolumen und ist
  Wind, Regen und Hitze ausgesetzt. Sie fällt gelegentlich aus.</p>

  <p>Das zu verschweigen wäre die einfachere Lösung gewesen. Aber zu einer
  ehrlichen Messung gehört die Auskunft darüber, wann nicht gemessen wurde – und
  der Umgang mit Fehlern ist ohnehin der lehrreichste Teil solcher Projekte.
  Neben der Seilbahnwinde in der Miniaturstadt lag während der Ausstellung ein
  Blatt mit der Überschrift „Troubleshooting the Cable Car“. Es erzählte, was
  nicht funktioniert hat und wie der Fehler Schritt für Schritt gefunden wurde.
  Die Ausfallstatistik auf dieser Seite ist dasselbe in digitaler Form.</p>

  <h2>Häufige Fragen</h2>

  <h3>Warum ist PM10 immer größer als PM2.5?</h3>
  <p>Weil PM10 die kleineren Teilchen mit einschließt. PM10 bedeutet „alle
  Teilchen bis 10 Mikrometer“, und die Teilchen bis 2,5 Mikrometer gehören dazu.
  Liegen beide Werte dicht beieinander, besteht der Staub fast nur aus sehr
  feinen Partikeln – oder der Sensor misst Luftfeuchtigkeit.</p>

  <h3>Ab welchem Wert wird es kritisch?</h3>
  <p>Für einen einzelnen Momentanwert lässt sich das nicht sagen, weil alle
  Richt- und Grenzwerte Mittelwerte über einen Tag oder ein Jahr sind. Als grobe
  Orientierung: Tagesmittelwerte unter 15 µg/m³ (PM2.5) gelten nach WHO als
  unbedenklich, ab 25 µg/m³ wird der bisherige EU-Grenzwert erreicht.</p>

  <h3>Wo finde ich die Rohdaten?</h3>
  <p>Die Station sendet ihre Messwerte an
  <a href="https://sensor.community/" rel="noopener">Sensor.Community</a>, ein
  weltweites Netz aus mehreren tausend selbstgebauten Messstationen. Alle Daten
  dort stehen unter einer freien Lizenz und können von jedem heruntergeladen und
  ausgewertet werden.</p>

  <h3>Kann ich selbst so eine Station bauen?</h3>
  <p>Ja. Die Bauanleitung von Sensor.Community ist frei verfügbar, die Bauteile
  kosten etwa 50 Euro, und der Aufbau ist ohne Löten möglich. Nötig sind ein
  Mikrocontroller, ein Feinstaubsensor und ein WLAN in Reichweite.</p>

</article>

<footer>
  <p>
    Ein Schülerprojekt von
    <a href="<?= $e($cfg['link_home'] ?? '#') ?>" rel="noopener"><?= $e($org) ?></a>
    · <a href="<?= $e($cfg['link_project'] ?? '#') ?>" rel="noopener">Über das Projekt</a>
    · <a href="<?= $e($cfg['link_imprint'] ?? '#') ?>" rel="noopener">Impressum</a>
    · <a href="<?= $e($cfg['link_privacy'] ?? '#') ?>" rel="noopener">Datenschutz</a>
  </p>
  <p class="small">
    Messwerte über <a href="https://sensor.community/" rel="noopener">Sensor.Community</a>.
    Diese Station ist keine amtliche Messstelle; die Werte sind orientierende
    Angaben und für rechtsverbindliche Aussagen nicht geeignet.
  </p>
</footer>

</div>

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

  var outagePlugin = {
    id: 'outageBands',
    beforeDatasetsDraw: function (c) {
      // Feuchte zuerst, damit Ausfälle darüber liegen
      fillBands(c, humidBands, function () { return 'rgba(31,111,235,0.16)'; });
      fillBands(c, outages, function (o) {
        return o.type === 'monitor'
          ? 'rgba(120,120,120,0.22)'
          : 'rgba(217,72,15,0.22)';
      });
    }
  };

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
            tension: 0.25, spanGaps: false },
          { label: 'PM10', data: [], borderColor: v('--pm10'),
            backgroundColor: v('--pm10'), borderWidth: 2,
            pointRadius: dynamicPointRadius, pointHoverRadius: 4,
            tension: 0.25, spanGaps: false },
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
      plugins: [outagePlugin]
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
             (o.type === 'monitor' ? 'Monitor lief nicht' : 'Sensor lieferte nicht') +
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
