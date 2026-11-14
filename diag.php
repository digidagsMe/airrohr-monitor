<?php
// AirRohr-Monitor – Diagnose
//
// Zeigt im Klartext, was der Monitor gerade sieht: die rohe API-Antwort,
// die letzten Abfrageversuche, die letzten Messwerte und die berechneten
// Schwellenwerte.
//
// Aufruf im Browser:
//   https://dein-server/airrohr-monitor/diag.php?token=DEIN-TOKEN
// Auf der Kommandozeile:
//   php diag.php

declare(strict_types=1);

require __DIR__ . '/lib.php';

$cfg   = am_config();
$isCli = (PHP_SAPI === 'cli');

if (!$isCli) {
    $token = $_GET['token'] ?? '';
    if (!is_string($token) || $token === ''
        || !hash_equals((string) $cfg['web_cron_token'], $token)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Ungueltiger Token.\n";
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
}

function h(string $t): void { echo "\n== $t ==\n"; }
function ts(?int $t): string { return $t === null ? '–' : date('Y-m-d H:i:s', $t) . ' (' . $t . ')'; }
function dur(int $s): string {
    if ($s < 90) return $s . ' s';
    if ($s < 5400) return round($s / 60) . ' min';
    return round($s / 3600, 1) . ' Std';
}

echo "AirRohr-Monitor – Diagnose\n";
echo "Serverzeit: " . date('Y-m-d H:i:s T') . "  (Unix " . time() . ")\n";
echo "PHP " . PHP_VERSION . ", SAPI " . PHP_SAPI . "\n";

// ---------------------------------------------------------------------
h('Umgebung');
printf("  cURL              : %s\n", function_exists('curl_init') ? 'vorhanden' : 'FEHLT');
printf("  allow_url_fopen   : %s\n", ini_get('allow_url_fopen') ? 'an' : 'aus');
printf("  pdo_sqlite        : %s\n", extension_loaded('pdo_sqlite') ? 'vorhanden' : 'FEHLT');
printf("  DB-Datei          : %s\n", $cfg['db_file']);
printf("  DB beschreibbar   : %s\n",
    (is_file($cfg['db_file']) && is_writable($cfg['db_file'])) ? 'ja'
        : (is_writable(dirname($cfg['db_file'])) ? 'Ordner ja, Datei noch nicht angelegt' : 'NEIN'));
if (is_file($cfg['db_file'])) {
    printf("  DB-Groesse        : %d Bytes\n", filesize($cfg['db_file']));
}

// ---------------------------------------------------------------------
h('Konfiguration');
printf("  sensor_id                       : %d\n", (int) $cfg['sensor_id']);
printf("  poll_interval_minutes           : %d\n", (int) $cfg['poll_interval_minutes']);
printf("  expected_send_interval_minutes  : %d\n", (int) $cfg['expected_send_interval_minutes']);
printf("  outage_factor                   : %d\n", (int) $cfg['outage_factor']);
printf("  collect_on_view                 : %s\n", ($cfg['collect_on_view'] ?? true) ? 'true' : 'false');
printf("  -> max. Alter im Normalbetrieb  : %s  (Sende- + Abfrageintervall)\n",
    dur(am_normal_max_age()));
printf("  -> Schwelle 'verzoegert' (gelb) : %s\n", dur(am_stale_threshold()));
printf("  -> Ausfallschwelle (rot)        : %s\n", dur(am_outage_threshold()));

// ---------------------------------------------------------------------
h('Rohe API-Antwort (live abgerufen)');
$url = sprintf('https://data.sensor.community/airrohr/v1/sensor/%d/', (int) $cfg['sensor_id']);
echo "  URL: $url\n";
$res = am_http_get($url);
printf("  HTTP-Code : %d\n", $res['code']);
printf("  Fehler    : %s\n", $res['error'] ?? '–');
if ($res['body'] === null) {
    echo "  Body      : (kein Body)\n";
} else {
    $len = strlen($res['body']);
    printf("  Body-Laenge: %d Bytes\n", $len);
    $j = json_decode($res['body'], true);
    if (!is_array($j)) {
        echo "  JSON      : NICHT PARSEBAR\n";
        echo "  Anfang    : " . substr($res['body'], 0, 400) . "\n";
    } else {
        printf("  Eintraege : %d\n", count($j));
        if (count($j) === 0) {
            echo "  ==> Die API liefert derzeit KEINE Messwerte.\n";
            echo "      Der Sensor hat in den letzten 5 Minuten nichts hochgeladen.\n";
        }
        foreach (array_slice($j, 0, 3) as $e) {
            $vals = [];
            foreach (($e['sensordatavalues'] ?? []) as $v) {
                $vals[] = ($v['value_type'] ?? '?') . '=' . ($v['value'] ?? '?');
            }
            printf("    %s UTC  %s\n", $e['timestamp'] ?? '?', implode(' ', $vals));
        }

        // -------------------------------------------------------------
        // Plausibilitaetspruefung: Gehoeren die Daten wirklich zu MEINEM
        // Sensor? Wer versehentlich die Node-ID statt der Sensor-ID
        // eintraegt, bekommt die Daten eines fremden Geraets geliefert -
        // ohne jede Fehlermeldung.
        // -------------------------------------------------------------
        if (count($j) > 0) {
            $first  = $j[0];
            $sid    = $first['sensor']['id'] ?? null;
            $stype  = $first['sensor']['sensor_type']['name'] ?? null;
            $loc    = $first['location'] ?? [];

            echo "\n  -- Identitaetspruefung --\n";
            printf("  gemeldete Sensor-ID : %s\n", $sid === null ? '?' : (string) $sid);
            printf("  Sensortyp           : %s\n", $stype ?? '?');
            printf("  Standort-ID         : %s\n", $loc['id'] ?? '?');
            printf("  Land / Ort          : %s %s\n",
                $loc['country'] ?? '?',
                isset($loc['latitude'], $loc['longitude'])
                    ? '(' . $loc['latitude'] . ', ' . $loc['longitude'] . ')' : '');

            $problem = false;
            if ($sid !== null && (int) $sid !== (int) $cfg['sensor_id']) {
                echo "  !! Die API meldet eine ANDERE Sensor-ID als konfiguriert.\n";
                $problem = true;
            }
            $expType = trim((string) ($cfg['expected_sensor_type'] ?? ''));
            if ($expType !== '' && $stype !== null
                && strcasecmp($expType, (string) $stype) !== 0) {
                printf("  !! Sensortyp weicht ab (erwartet: %s).\n", $expType);
                $problem = true;
            }
            if ($problem) {
                echo "\n  ==> VERMUTLICH FALSCHE ID IN config.php.\n";
                echo "      In der URL devices.sensor.community/sensors/XXXXX/data\n";
                echo "      steht die NODE-ID. Gebraucht wird die SENSOR-ID, die\n";
                echo "      auf derselben Seite im Feld \"Sensor ID\" steht.\n";
            } else {
                echo "  Identitaet plausibel.\n";
            }
            echo "\n  Gegenpruefung von Hand:\n";
            printf("    devices.sensor.community  ->  Feld \"Letztes Update\" und die\n");
            printf("    dort angezeigten Werte muessen zu den obigen passen.\n");
        }
    }
}

// ---------------------------------------------------------------------
if (am_has_climate()) {
    h('Zweiter Sensor (BME280)');
    $curl = sprintf('https://data.sensor.community/airrohr/v1/sensor/%d/',
        (int) $cfg['sensor_id_climate']);
    echo "  URL: $curl\n";
    $cres = am_http_get($curl);
    printf("  HTTP-Code : %d\n", $cres['code']);
    $cj = $cres['body'] === null ? null : json_decode($cres['body'], true);
    if (!is_array($cj)) {
        echo "  Antwort nicht auswertbar.\n";
    } else {
        printf("  Eintraege : %d\n", count($cj));
        if (count($cj) > 0) {
            printf("  gemeldete Sensor-ID : %s\n", $cj[0]['sensor']['id'] ?? '?');
            printf("  Sensortyp           : %s\n",
                $cj[0]['sensor']['sensor_type']['name'] ?? '?');
            foreach (array_slice($cj, 0, 2) as $en) {
                $vals = [];
                foreach (($en['sensordatavalues'] ?? []) as $v) {
                    $vals[] = ($v['value_type'] ?? '?') . '=' . ($v['value'] ?? '?');
                }
                printf("    %s UTC  %s\n", $en['timestamp'] ?? '?', implode(' ', $vals));
            }
        } else {
            echo "  ==> Derzeit keine Klimawerte. Ist der zweite Sensor bereits\n";
            echo "      bei Sensor.Community registriert?\n";
        }
    }

    $cl = am_db()->query(
        'SELECT COUNT(*) AS c, MAX(ts) AS t FROM climate'
    )->fetch();
    printf("  gespeichert : %d Datensaetze, zuletzt %s\n",
        (int) $cl['c'], $cl['t'] === null ? '–' : date('Y-m-d H:i:s', (int) $cl['t']));
} else {
    h('Zweiter Sensor (BME280)');
    echo "  Nicht konfiguriert ('sensor_id_climate' ist 0).\n";
}

// ---------------------------------------------------------------------
h('Berechneter Status');
$st = am_status();
foreach ($st as $k => $v) {
    if (in_array($k, ['now', 'last_ts', 'last_poll_ts'], true)) {
        printf("  %-16s: %s\n", $k, ts($v === null ? null : (int) $v));
    } elseif (is_bool($v)) {
        printf("  %-16s: %s\n", $k, $v ? 'true' : 'false');
    } else {
        printf("  %-16s: %s\n", $k, $v === null ? '–' : (string) $v);
    }
}
if ($st['age_seconds'] !== null) {
    printf("  %-16s: %s\n", 'Alter letzter Wert', dur((int) $st['age_seconds']));
    printf("  %-16s: %s\n", 'Schwelle', dur((int) $st['threshold']));
    printf("  %-16s: %s\n", 'Bewertung',
        $st['online'] ? ($st['stale'] ? 'ONLINE, aber verzoegert' : 'ONLINE')
                      : 'OFFLINE (Schwelle ueberschritten)');
}

// ---------------------------------------------------------------------
h('Letzte 15 Abfrageversuche');
$db = am_db();
printf("  %-21s %-4s %-6s %-6s %s\n", 'Zeitpunkt', 'ok', 'HTTP', 'neu', 'Hinweis');
foreach ($db->query('SELECT * FROM polls ORDER BY ts DESC LIMIT 15')->fetchAll() as $p) {
    printf("  %-21s %-4s %-6s %-6s %s\n",
        date('Y-m-d H:i:s', (int) $p['ts']),
        ((int) $p['ok'] === 1 ? 'ja' : 'NEIN'),
        (string) $p['http_code'],
        (string) $p['rows_new'],
        (string) ($p['note'] ?? ''));
}

// ---------------------------------------------------------------------
h('Letzte 10 gespeicherte Messwerte');
printf("  %-21s %8s %8s\n", 'Zeitpunkt (lokal)', 'PM2.5', 'PM10');
foreach ($db->query('SELECT * FROM measurements ORDER BY ts DESC LIMIT 10')->fetchAll() as $m) {
    printf("  %-21s %8s %8s\n",
        date('Y-m-d H:i:s', (int) $m['ts']),
        $m['pm25'] === null ? '–' : number_format((float) $m['pm25'], 1),
        $m['pm10'] === null ? '–' : number_format((float) $m['pm10'], 1));
}

// ---------------------------------------------------------------------
h('Erkannte Ausfaelle der letzten 7 Tage');
$from   = time() - 7 * 86400;
$series = am_series($from);
$outs   = am_outages($from, $series);
printf("  Messwerte im Zeitraum: %d\n", count($series));
if (!$outs) {
    echo "  Keine Ausfaelle erkannt.\n";
} else {
    foreach ($outs as $o) {
        printf("  %s  bis  %s   %-8s  %s (%d Abfragen)\n",
            date('d.m. H:i', $o['from']), date('d.m. H:i', $o['to']),
            dur($o['secs']), $o['type'], $o['polls']);
    }
}

echo "\nFertig.\n";
