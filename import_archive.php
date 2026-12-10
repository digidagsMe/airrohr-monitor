<?php
// AirRohr-Monitor – Import aus dem Archiv von Sensor.Community
//
// archive.sensor.community legt fuer jeden Sensor und jeden Tag eine
// CSV-Datei ab. Dieses Skript holt sie tageweise und traegt die Werte in
// die eigene Datenbank ein. So lassen sich
//
//   - die Messwerte aus der Zeit vor dem Monitor nachtragen
//     (Registrierung der Station: Januar 2026) und
//   - Luecken fuellen, in denen nur die Live-API von Sensor.Community
//     gestoert war, die Station aber weiter gesendet hat.
//
// Das Skript arbeitet in kleinen Portionen und merkt sich in der Tabelle
// archive_days, welche Tage erledigt sind. Abgebrochene Laeufe werden
// einfach fortgesetzt. Bereits vorhandene Messwerte werden nicht doppelt
// eingetragen.
//
// Aufruf im Browser (laedt sich selbst neu, bis alles importiert ist):
//   https://dein-server/airrohr-monitor/import_archive.php?token=DEIN-TOKEN&auto=1
//
// Als naechtlicher Cronjob (holt jeweils die letzten Tage nach, still):
//   https://dein-server/airrohr-monitor/import_archive.php?token=DEIN-TOKEN&quiet=1
//
// Auf der Kommandozeile:
//   php import_archive.php            eine Portion
//   php import_archive.php --all      bis alles erledigt ist
//   php import_archive.php --retry    auch als fehlerhaft markierte Tage erneut versuchen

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
    header('X-Robots-Tag: noindex, nofollow');
}

$args  = $isCli ? ($argv ?? []) : [];
$all   = $isCli && in_array('--all', $args, true);
$quiet = $isCli ? in_array('--quiet', $args, true) : isset($_GET['quiet']);
$auto  = !$isCli && isset($_GET['auto']);
$retry = $isCli ? in_array('--retry', $args, true) : isset($_GET['retry']);

@set_time_limit(150);

// Wartezeit, bevor ein fehlgeschlagener Tag erneut versucht wird. Im
// Auto-Modus kurz, damit der Import nach einer Stoerung von selbst weiterlaeuft.
$backoff = $auto ? 55 : 1800;

// ---------------------------------------------------------------------
// Was ist zu importieren?
// ---------------------------------------------------------------------

/**
 * Liste der Sensoren, die importiert werden: Art, Sensor-ID, Dateityp
 * im Archiv und erster Tag.
 */
function ai_sources(): array
{
    $cfg = am_config();
    $out = [];
    if ((int) $cfg['sensor_id'] > 0) {
        $out['pm'] = [
            'id'    => (int) $cfg['sensor_id'],
            'type'  => strtolower((string) ($cfg['expected_sensor_type'] ?? 'SDS011')) ?: 'sds011',
            'start' => (string) ($cfg['archive_start'] ?? '2026-01-11'),
        ];
    }
    if (am_has_climate()) {
        $out['climate'] = [
            'id'    => (int) $cfg['sensor_id_climate'],
            'type'  => strtolower((string) ($cfg['climate_sensor_type'] ?? 'BME280')) ?: 'bme280',
            'start' => (string) ($cfg['archive_start_climate'] ?? '2026-08-11'),
        ];
    }
    // Vergleichsstationen (fremde Sensoren), Art "ref:<Sensor-ID>"
    foreach (am_ref_sensors() as $s) {
        $out['ref:' . $s['id']] = ['id' => $s['id'], 'type' => $s['type'], 'start' => $s['start']];
    }
    return $out;
}

/**
 * Offene Aufgaben: Paare [Tag, Art], noch nicht erledigt.
 * Die letzten drei Tage zuerst (fuer den naechtlichen Lauf), danach die
 * aelteste Luecke zuerst.
 */
function ai_pending(bool $retry, int $backoff = 1800): array
{
    $db      = am_db();
    $sources = ai_sources();
    $today   = gmdate('Y-m-d');

    // Erledigt sind gelesene Tage und Tage ohne Datei. Fehlgeschlagene
    // Tage werden fruehestens nach 30 Minuten erneut versucht, damit ein
    // gestoertes Archiv nicht im Sekundentakt abgefragt wird.
    $done  = [];
    $since = time() - $backoff;
    $st    = $db->query('SELECT day, kind, status, fetched_at FROM archive_days');
    while ($r = $st->fetch()) {
        if ($r['status'] === 'ok' || $r['status'] === 'empty'
            || (!$retry && $r['status'] === 'error' && (int) $r['fetched_at'] > $since)) {
            $done[$r['day'] . '|' . $r['kind']] = true;
        }
    }

    $recent = [];
    $older  = [];
    foreach ($sources as $kind => $src) {
        $t = strtotime($src['start'] . ' UTC');
        while (($d = gmdate('Y-m-d', $t)) < $today) {
            if (!isset($done[$d . '|' . $kind])) {
                if ($d >= gmdate('Y-m-d', strtotime('-3 days'))) {
                    $recent[] = [$d, $kind];
                } else {
                    $older[] = [$d, $kind];
                }
            }
            $t += 86400;
        }
    }
    sort($older);
    rsort($recent);
    return array_merge($recent, $older);
}

// ---------------------------------------------------------------------
// Einen Tag holen und eintragen
// ---------------------------------------------------------------------

/**
 * Moegliche Adressen einer Tagesdatei. Das laufende Jahr liegt direkt im
 * Wurzelverzeichnis, abgeschlossene Jahre in einem Jahresordner, teils
 * komprimiert.
 */
function ai_urls(string $day, string $type, int $id): array
{
    $base = 'https://archive.sensor.community/';
    $file = sprintf('%s_%s_sensor_%d.csv', $day, $type, $id);
    $year = substr($day, 0, 4);
    return [
        $base . $day . '/' . $file,
        $base . $year . '/' . $day . '/' . $file,
        $base . $year . '/' . $day . '/' . $file . '.gz',
        $base . $day . '/' . $file . '.gz',
    ];
}

/**
 * @return array{status:string, read:int, new:int, location:?int, note:?string}
 */
function ai_import_day(string $day, string $kind, array $src): array
{
    $db  = am_db();
    $csv = null;

    foreach (ai_urls($day, $src['type'], $src['id']) as $url) {
        // Das Archiv antwortet manchmal minutenlang gar nicht oder sehr
        // langsam. Einmal kurz warten und erneut versuchen.
        $res = am_http_get($url, 30);
        if ($res['code'] === 0 || $res['code'] >= 500) {
            sleep(3);
            $res = am_http_get($url, 45);
        }
        if ($res['code'] === 404) {
            continue;
        }
        if ($res['body'] === null || $res['code'] === 0 || $res['code'] >= 400) {
            return ['status' => 'error', 'read' => 0, 'new' => 0, 'location' => null,
                    'note' => 'Archiv nicht erreichbar: '
                        . ($res['error'] ?? ('HTTP ' . $res['code']))];
        }
        $csv = $res['body'];
        if (substr($url, -3) === '.gz') {
            $csv = @gzdecode($csv);
            if ($csv === false) {
                return ['status' => 'error', 'read' => 0, 'new' => 0, 'location' => null,
                        'note' => 'gz-Datei nicht lesbar'];
            }
        }
        break;
    }

    if ($csv === null) {
        // Keine Datei: Die Station hat an diesem Tag nichts gesendet.
        // Fuer die juengsten Tage kann das Archiv aber auch nur noch nicht
        // fertig sein - dann spaeter erneut versuchen.
        $young = $day >= gmdate('Y-m-d', strtotime('-2 days'));
        return ['status' => $young ? 'error' : 'empty', 'read' => 0, 'new' => 0,
                'location' => null,
                'note' => $young ? 'Tagesdatei noch nicht vorhanden' : null];
    }

    $lines = preg_split('/\r\n|\r|\n/', trim($csv));
    $head  = str_getcsv((string) array_shift($lines), ';', '"', '\\');
    $col   = array_flip(array_map('trim', $head));
    if (!isset($col['timestamp'])) {
        return ['status' => 'error', 'read' => 0, 'new' => 0, 'location' => null,
                'note' => 'Unbekanntes Dateiformat'];
    }

    $val = static function (array $r, string $name) use ($col): ?float {
        if (!isset($col[$name])) {
            return null;
        }
        $v = trim((string) ($r[$col[$name]] ?? ''));
        return ($v === '' || !is_numeric($v)) ? null : (float) $v;
    };

    // Doppelte Werte vermeiden: Ein Messwert gilt als vorhanden, wenn
    // innerhalb von 30 Sekunden schon einer gespeichert ist (z. B. aus
    // der Live-Abfrage).
    $isRef = strncmp($kind, 'ref:', 4) === 0;
    if ($kind === 'pm') {
        $ins = $db->prepare(
            'INSERT INTO measurements (ts, pm25, pm10)
             SELECT ?, ?, ? WHERE NOT EXISTS
               (SELECT 1 FROM measurements WHERE ts BETWEEN ? AND ?)'
        );
    } elseif ($isRef) {
        $ins = $db->prepare(
            'INSERT INTO ref_climate (sensor_id, ts, temp, humidity)
             SELECT ?, ?, ?, ? WHERE NOT EXISTS
               (SELECT 1 FROM ref_climate WHERE sensor_id = ? AND ts BETWEEN ? AND ?)'
        );
    } else {
        $ins = $db->prepare(
            'INSERT INTO climate (ts, temp, humidity, pressure)
             SELECT ?, ?, ?, ? WHERE NOT EXISTS
               (SELECT 1 FROM climate WHERE ts BETWEEN ? AND ?)'
        );
    }

    $read = 0;
    $new  = 0;
    $loc  = null;
    $utc  = new DateTimeZone('UTC');

    $db->beginTransaction();
    try {
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $r = str_getcsv($line, ';', '"', '\\');
            try {
                $ts = (new DateTimeImmutable((string) $r[$col['timestamp']], $utc))->getTimestamp();
            } catch (Exception $e) {
                continue;
            }
            if ($loc === null && isset($col['location']) && is_numeric($r[$col['location']] ?? '')) {
                $loc = (int) $r[$col['location']];
            }
            $read++;

            if ($kind === 'pm') {
                $p10 = $val($r, 'P1');
                $p25 = $val($r, 'P2');
                if ($p10 === null && $p25 === null) {
                    continue;
                }
                $ins->execute([$ts, $p25, $p10, $ts - 30, $ts + 30]);
            } elseif ($isRef) {
                $t = $val($r, 'temperature');
                $h = $val($r, 'humidity');
                if ($t === null && $h === null) {
                    continue;
                }
                $ins->execute([$src['id'], $ts, $t, $h, $src['id'], $ts - 30, $ts + 30]);
            } else {
                $t = $val($r, 'temperature');
                $h = $val($r, 'humidity');
                $p = $val($r, 'pressure');
                if ($p !== null && $p > 2000) {
                    $p = $p / 100;   // Pa -> hPa
                }
                if ($t === null && $h === null && $p === null) {
                    continue;
                }
                $ins->execute([$ts, $t, $h, $p, $ts - 30, $ts + 30]);
            }
            $new += $ins->rowCount();
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        return ['status' => 'error', 'read' => $read, 'new' => 0, 'location' => $loc,
                'note' => 'Fehler beim Eintragen: ' . $e->getMessage()];
    }

    return ['status' => 'ok', 'read' => $read, 'new' => $new, 'location' => $loc, 'note' => null];
}

// ---------------------------------------------------------------------
// Ablauf
// ---------------------------------------------------------------------

$sources = ai_sources();
$started = microtime(true);
$budget  = $all ? PHP_INT_MAX : 20;     // Sekunden pro Aufruf
$maxJobs = $all ? PHP_INT_MAX : 24;
$log     = [];
$stopped = null;

$save = am_db()->prepare(
    'INSERT OR REPLACE INTO archive_days (day, kind, status, rows_read, rows_new, location, fetched_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);

$jobs = 0;
foreach (ai_pending($retry, $backoff) as [$day, $kind]) {
    if ($jobs >= $maxJobs || (microtime(true) - $started) > $budget) {
        break;
    }
    $jobs++;
    $r = ai_import_day($day, $kind, $sources[$kind]);
    $save->execute([$day, $kind, $r['status'], $r['read'], $r['new'], $r['location'], time()]);
    $log[] = [$day, $kind, $r['status'], $r['read'], $r['new'], $r['note']];

    if ($r['status'] === 'error' && strpos((string) $r['note'], 'nicht erreichbar') !== false) {
        // Das Archiv ist gestoert - weitere Versuche jetzt sind sinnlos.
        $stopped = $r['note'];
        break;
    }
}

$left  = count(ai_pending(false, $backoff));
$later = count(ai_pending(true)) - $left;   // fehlgeschlagen, Wartezeit laeuft

// Zusammenfassung ueber alles bisher Importierte
$sum = am_db()->query(
    "SELECT kind,
            SUM(status = 'ok')    AS ok,
            SUM(status = 'empty') AS empty,
            SUM(status = 'error') AS err,
            SUM(rows_new)         AS added,
            MIN(day)              AS first,
            MAX(day)              AS last
       FROM archive_days GROUP BY kind"
)->fetchAll();

// Standortwechsel laut Archiv (Location-ID aendert sich, wenn die
// Station bei Sensor.Community an einen neuen Ort verlegt wurde)
$locs = am_db()->query(
    "SELECT location, MIN(day) AS von, MAX(day) AS bis, COUNT(*) AS tage
       FROM archive_days WHERE kind = 'pm' AND location IS NOT NULL
      GROUP BY location ORDER BY von"
)->fetchAll();

// ---------------------------------------------------------------------
// Ausgabe
// ---------------------------------------------------------------------

if ($quiet) {
    exit(0);
}

$lines = [];
$lines[] = 'Archiv-Import ' . date('d.m.Y H:i');
$lines[] = sprintf('In diesem Lauf: %d Tagesdateien, %.1f s', count($log), microtime(true) - $started);
foreach ($log as [$d, $k, $s, $read, $new, $note]) {
    $lines[] = sprintf('  %s  %-7s  %-6s  gelesen %5d  neu %5d  %s', $d, $k, $s, $read, $new, $note ?? '');
}
if ($stopped) {
    $lines[] = '';
    $lines[] = 'ABGEBROCHEN: ' . $stopped;
    $lines[] = $auto
        ? 'Neuer Versuch automatisch in 60 Sekunden - Seite einfach offen lassen.'
        : 'Spaeter erneut aufrufen - der Import setzt dort fort, wo er aufgehoert hat.';
}
$lines[] = '';
$lines[] = 'Gesamtstand:';
foreach ($sum as $s) {
    $lines[] = sprintf('  %-7s  %s bis %s   ok %d   ohne Datei %d   Fehler %d   neu eingetragen %d',
        $s['kind'], $s['first'], $s['last'], $s['ok'], $s['empty'], $s['err'], $s['added']);
}
if ($locs) {
    $lines[] = '';
    $lines[] = 'Standorte laut Archiv (Location-ID):';
    foreach ($locs as $l) {
        $lines[] = sprintf('  %-8s %s bis %s  (%d Tage)', $l['location'], $l['von'], $l['bis'], $l['tage']);
    }
}
$lines[] = '';
$lines[] = $left > 0 ? "Noch offen: $left Tagesdateien." : 'Alle verfuegbaren Tage importiert.';
if ($later > 0) {
    $lines[] = "$later Tagesdatei(en) werden " . ($auto ? 'gleich' : 'in 30 Minuten') . " erneut versucht "
             . '(Archiv gestoert oder Datei noch nicht erzeugt).';
}

if ($isCli) {
    echo implode(PHP_EOL, $lines) . PHP_EOL;
    exit($stopped ? 1 : 0);
}

$continue = $auto && ($left > 0 || $later > 0);
$wait     = $stopped ? 60 : 2;
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<?php if ($continue): ?><meta http-equiv="refresh" content="<?= $wait ?>"><?php endif; ?>
<title>Archiv-Import</title>
<style>body{font:14px/1.5 ui-monospace,Menlo,monospace;margin:24px;background:#14171c;color:#e8eaed}
pre{white-space:pre-wrap}.hint{font-family:-apple-system,sans-serif;color:#9aa3af}</style>
</head><body>
<pre><?= htmlspecialchars(implode("\n", $lines), ENT_QUOTES, 'UTF-8') ?></pre>
<?php if ($continue): ?>
<p class="hint">Läuft weiter … die Seite lädt sich in <?= $wait ?> Sekunden neu. Du kannst sie jederzeit schließen und später wieder öffnen.</p>
<?php elseif ($left > 0 && !$auto): ?>
<p class="hint">Mit <code>&amp;auto=1</code> in der Adresse läuft der Import selbstständig weiter, bis alles erledigt ist.</p>
<?php endif; ?>
</body></html>
