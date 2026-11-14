<?php
/**
 * AirRohr-Monitor – gemeinsame Funktionen
 *
 * Speichert Messwerte und Abfrageversuche in SQLite und berechnet
 * daraus Ausfallzeiten.
 */

declare(strict_types=1);

function am_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
        date_default_timezone_set($cfg['timezone'] ?? 'UTC');
    }
    return $cfg;
}

/**
 * Oeffnet die Datenbank und legt das Schema an, falls noetig.
 */
function am_db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $cfg  = am_config();
    $file = $cfg['db_file'];
    $dir  = dirname($file);

    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException("Datenverzeichnis nicht anlegbar: $dir");
    }
    if (!is_writable($dir)) {
        throw new RuntimeException("Datenverzeichnis nicht beschreibbar: $dir");
    }

    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    // ts = Unix-Zeitstempel (UTC) der Messung, dient als Dublettenschutz
    $pdo->exec('CREATE TABLE IF NOT EXISTS measurements (
        ts    INTEGER PRIMARY KEY,
        pm25  REAL,
        pm10  REAL
    )');

    // Protokoll jedes Abfrageversuchs – damit unterscheidbar ist,
    // ob der Sensor schwieg oder ob der Monitor selbst nicht lief.
    $pdo->exec('CREATE TABLE IF NOT EXISTS polls (
        ts        INTEGER PRIMARY KEY,
        ok        INTEGER NOT NULL,
        http_code INTEGER,
        rows_new  INTEGER NOT NULL DEFAULT 0,
        note      TEXT
    )');

    // Messwerte des BME280. Eigene Tabelle, weil der Sensor eigene
    // Zeitstempel hat und nicht zwingend vorhanden ist.
    $pdo->exec('CREATE TABLE IF NOT EXISTS climate (
        ts       INTEGER PRIMARY KEY,
        temp     REAL,
        humidity REAL,
        pressure REAL
    )');

    // Kleiner Schluessel-Wert-Speicher, u. a. fuer den Alarmzustand
    $pdo->exec('CREATE TABLE IF NOT EXISTS meta (
        k TEXT PRIMARY KEY,
        v TEXT
    )');

    return $pdo;
}

/**
 * Ist ein zweiter Sensor (BME280) konfiguriert?
 */
function am_has_climate(): bool
{
    return ((int) (am_config()['sensor_id_climate'] ?? 0)) > 0;
}

function am_meta_get(string $key, ?string $default = null): ?string
{
    $st = am_db()->prepare('SELECT v FROM meta WHERE k = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    return $row === false ? $default : (string) $row['v'];
}

function am_meta_set(string $key, string $value): void
{
    am_db()->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')
           ->execute([$key, $value]);
}

/**
 * Zustandswechsel-Erkennung fuer den E-Mail-Alarm.
 *
 * Gibt genau dann einen Text zurueck, wenn sich der Zustand seit dem
 * letzten Aufruf GEAENDERT hat - also beim Ausfall und bei der Rueckkehr.
 * So bekommt man zwei Mails pro Ausfall und nicht alle fuenf Minuten eine.
 *
 * @return string|null Meldetext oder null, wenn nichts zu melden ist
 */
function am_alert_check(): ?string
{
    $st = am_status();

    if ($st['last_ts'] === null) {
        $state = 'nodata';
    } elseif (!$st['online']) {
        $state = 'offline';
    } else {
        $state = 'ok';
    }

    $prev = am_meta_get('alert_state');
    am_meta_set('alert_state', $state);

    // Erster Aufruf: nur merken, nicht melden
    if ($prev === null || $prev === $state) {
        return null;
    }

    $mins = static function (?int $s): string {
        return $s === null ? '?' : (string) intdiv($s, 60);
    };

    if ($state === 'offline') {
        return "Die Feinstaub-Station meldet sich nicht mehr.\n\n"
            . 'Letzter Messwert: ' . date('d.m.Y H:i', (int) $st['last_ts'])
            . ' (vor ' . $mins($st['age_seconds']) . " Minuten)\n"
            . 'Ausfallschwelle: ' . $mins($st['threshold']) . " Minuten\n";
    }

    if ($state === 'ok') {
        return "Die Feinstaub-Station liefert wieder Daten.\n\n"
            . 'Letzter Messwert: ' . date('d.m.Y H:i', (int) $st['last_ts']) . "\n"
            . 'PM2.5: ' . ($st['last_pm25'] ?? '?') . " µg/m³\n"
            . 'PM10:  ' . ($st['last_pm10'] ?? '?') . " µg/m³\n";
    }

    return null;
}

/**
 * HTTP-GET mit cURL, Fallback auf file_get_contents.
 *
 * @return array{body:?string, code:int, error:?string}
 */
function am_http_get(string $url, int $timeout = 20): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT      => 'airrohr-monitor/1.0',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err  = curl_error($ch) ?: null;
        curl_close($ch);
        return ['body' => ($body === false ? null : $body), 'code' => $code, 'error' => $err];
    }

    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => [
            'timeout' => $timeout,
            'header'  => "Accept: application/json\r\nUser-Agent: airrohr-monitor/1.0\r\n",
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (isset($http_response_header[0]) &&
            preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
        return [
            'body'  => ($body === false ? null : $body),
            'code'  => $code,
            'error' => ($body === false ? 'file_get_contents fehlgeschlagen' : null),
        ];
    }

    return ['body' => null, 'code' => 0, 'error' => 'Weder cURL noch allow_url_fopen verfuegbar'];
}

/**
 * Fragt die Sensor.Community-API ab und speichert neue Messwerte.
 *
 * @param bool $force Intervallsperre ignorieren
 * @return array Ergebnisbericht
 */
function am_collect(bool $force = false): array
{
    $cfg = am_config();
    $db  = am_db();
    $now = time();

    // Intervallsperre: nicht oefter abfragen als konfiguriert
    if (!$force) {
        $minGap = max(1, (int) $cfg['poll_interval_minutes']) * 60 - 20;
        $last   = $db->query('SELECT MAX(ts) AS t FROM polls')->fetch();
        if ($last && $last['t'] !== null && ($now - (int) $last['t']) < $minGap) {
            return [
                'skipped' => true,
                'reason'  => 'Intervall noch nicht abgelaufen',
                'next_in' => $minGap - ($now - (int) $last['t']),
            ];
        }
    }

    $url = sprintf(
        'https://data.sensor.community/airrohr/v1/sensor/%d/',
        (int) $cfg['sensor_id']
    );

    $res  = am_http_get($url);
    $ok   = 0;
    $new  = 0;
    $note = null;

    if ($res['body'] === null) {
        $note = 'Netzwerkfehler: ' . ($res['error'] ?? 'unbekannt');
    } elseif ($res['code'] !== 0 && $res['code'] !== 200) {
        $note = 'HTTP ' . $res['code'];
    } else {
        $data = json_decode($res['body'], true);
        if (!is_array($data)) {
            $note = 'Antwort ist kein gueltiges JSON';
        } else {
            $ok = 1;

            // Schutz gegen falsch konfigurierte ID: Die API liefert auch
            // dann brav Daten, wenn versehentlich die Node-ID statt der
            // Sensor-ID eingetragen wurde - dann aber die eines fremden
            // Geraets. Solche Daten werden nicht gespeichert.
            if (isset($data[0]['sensor']['id'])
                && (int) $data[0]['sensor']['id'] !== (int) $cfg['sensor_id']) {
                $db->prepare(
                    'INSERT OR REPLACE INTO polls (ts, ok, http_code, rows_new, note)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([$now, 0, $res['code'], 0, sprintf(
                    'ID-Konflikt: API meldet Sensor %d, konfiguriert ist %d. '
                    . 'Vermutlich Node-ID statt Sensor-ID in config.php.',
                    (int) $data[0]['sensor']['id'],
                    (int) $cfg['sensor_id']
                )]);
                return [
                    'skipped' => false,
                    'ok'      => false,
                    'error'   => 'Sensor-ID stimmt nicht mit der API-Antwort ueberein',
                ];
            }

            $ins = $db->prepare(
                'INSERT OR IGNORE INTO measurements (ts, pm25, pm10) VALUES (?, ?, ?)'
            );

            foreach ($data as $entry) {
                if (!isset($entry['timestamp'], $entry['sensordatavalues'])) {
                    continue;
                }
                try {
                    $dt = new DateTimeImmutable($entry['timestamp'], new DateTimeZone('UTC'));
                } catch (Exception $e) {
                    continue;
                }

                $pm25 = null;
                $pm10 = null;
                foreach ($entry['sensordatavalues'] as $v) {
                    if (!isset($v['value_type'], $v['value'])) {
                        continue;
                    }
                    // P1 = PM10, P2 = PM2.5 (Sensor.Community-Konvention)
                    if ($v['value_type'] === 'P1') {
                        $pm10 = (float) $v['value'];
                    } elseif ($v['value_type'] === 'P2') {
                        $pm25 = (float) $v['value'];
                    }
                }

                if ($pm25 === null && $pm10 === null) {
                    continue;
                }

                $ins->execute([$dt->getTimestamp(), $pm25, $pm10]);
                $new += $ins->rowCount();
            }

            if ($new === 0 && count($data) === 0) {
                $note = 'API antwortete, lieferte aber keine Messwerte';
            }
        }
    }

    $db->prepare(
        'INSERT OR REPLACE INTO polls (ts, ok, http_code, rows_new, note) VALUES (?, ?, ?, ?, ?)'
    )->execute([$now, $ok, $res['code'], $new, $note]);

    // Zweiter Sensor (BME280). Bewusst NACH dem Protokolleintrag und in
    // einem eigenen try-Block: Ein Problem mit dem Klimasensor darf die
    // Feinstauberfassung niemals stoeren.
    $climate = null;
    if (am_has_climate()) {
        try {
            $climate = am_collect_climate();
        } catch (Throwable $e) {
            $climate = ['ok' => false, 'note' => $e->getMessage()];
        }
    }

    am_cleanup();

    return [
        'skipped'   => false,
        'ok'        => (bool) $ok,
        'http_code' => $res['code'],
        'new_rows'  => $new,
        'note'      => $note,
        'climate'   => $climate,
    ];
}

/**
 * Fragt den BME280 ab und speichert Temperatur, Luftfeuchte und Luftdruck.
 */
function am_collect_climate(): array
{
    $cfg = am_config();
    $db  = am_db();
    $id  = (int) $cfg['sensor_id_climate'];

    $res = am_http_get(sprintf(
        'https://data.sensor.community/airrohr/v1/sensor/%d/', $id
    ));

    if ($res['body'] === null) {
        return ['ok' => false, 'note' => 'Netzwerkfehler: ' . ($res['error'] ?? 'unbekannt')];
    }
    if ($res['code'] !== 0 && $res['code'] !== 200) {
        return ['ok' => false, 'note' => 'HTTP ' . $res['code']];
    }

    $data = json_decode($res['body'], true);
    if (!is_array($data)) {
        return ['ok' => false, 'note' => 'Antwort ist kein gueltiges JSON'];
    }

    // Gleicher Schutz wie beim Feinstaubsensor
    if (isset($data[0]['sensor']['id']) && (int) $data[0]['sensor']['id'] !== $id) {
        return ['ok' => false, 'note' => sprintf(
            'ID-Konflikt: API meldet Sensor %d, konfiguriert ist %d',
            (int) $data[0]['sensor']['id'], $id
        )];
    }

    $ins = $db->prepare(
        'INSERT OR IGNORE INTO climate (ts, temp, humidity, pressure) VALUES (?, ?, ?, ?)'
    );
    $new = 0;

    foreach ($data as $entry) {
        if (!isset($entry['timestamp'], $entry['sensordatavalues'])) {
            continue;
        }
        try {
            $dt = new DateTimeImmutable($entry['timestamp'], new DateTimeZone('UTC'));
        } catch (Exception $e) {
            continue;
        }

        $t = $h = $p = null;
        foreach ($entry['sensordatavalues'] as $v) {
            if (!isset($v['value_type'], $v['value'])) {
                continue;
            }
            switch ($v['value_type']) {
                case 'temperature': $t = (float) $v['value']; break;
                case 'humidity':    $h = (float) $v['value']; break;
                // Der Sensor liefert je nach Firmware Pascal oder Hektopascal
                case 'pressure':
                    $p = (float) $v['value'];
                    if ($p > 2000) {
                        $p = $p / 100;   // Pa -> hPa
                    }
                    break;
            }
        }

        if ($t === null && $h === null && $p === null) {
            continue;
        }

        $ins->execute([$dt->getTimestamp(), $t, $h, $p]);
        $new += $ins->rowCount();
    }

    return ['ok' => true, 'new_rows' => $new, 'note' => null];
}

/**
 * Klimamesswerte ab Zeitstempel $from.
 */
function am_climate_series(int $from): array
{
    if (!am_has_climate()) {
        return [];
    }
    $st = am_db()->prepare(
        'SELECT ts, temp, humidity, pressure FROM climate WHERE ts >= ? ORDER BY ts ASC'
    );
    $st->execute([$from]);

    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[] = [
            (int) $r['ts'],
            $r['temp']     === null ? null : round((float) $r['temp'], 1),
            $r['humidity'] === null ? null : round((float) $r['humidity'], 1),
            $r['pressure'] === null ? null : round((float) $r['pressure'], 1),
        ];
    }
    return $out;
}

/**
 * Zeitraeume mit hoher Luftfeuchte.
 *
 * Optische Feinstaubsensoren messen bei hoher Luftfeuchte zu hoch, weil
 * Partikel Wasser aufnehmen und dadurch groesser erscheinen. Solche
 * Zeitraeume werden im Diagramm hinterlegt, damit die PM-Werte richtig
 * eingeordnet werden koennen.
 *
 * @param array $climate Rueckgabe von am_climate_series()
 */
function am_humid_periods(array $climate): array
{
    $cfg = am_config();
    $thr = (float) ($cfg['humidity_flag_threshold'] ?? 85);
    if ($thr <= 0 || !$climate) {
        return [];
    }

    // Groesster Abstand, ueber den hinweg zwei Messpunkte noch als
    // zusammenhaengend gelten
    $maxGap = max(1, (int) $cfg['expected_send_interval_minutes']) * 60 * 3;

    $out   = [];
    $start = null;
    $prev  = null;

    foreach ($climate as $row) {
        $ts = $row[0];
        $h  = $row[2];

        $high = ($h !== null && $h >= $thr);

        if ($high) {
            if ($start === null) {
                $start = $ts;
            } elseif ($prev !== null && ($ts - $prev) > $maxGap) {
                $out[] = ['from' => $start, 'to' => $prev];
                $start = $ts;
            }
            $prev = $ts;
        } elseif ($start !== null) {
            $out[] = ['from' => $start, 'to' => $prev ?? $ts];
            $start = null;
            $prev  = null;
        }
    }

    if ($start !== null && $prev !== null && $prev > $start) {
        $out[] = ['from' => $start, 'to' => $prev];
    }

    return $out;
}

/**
 * Loescht alte Daten gemaess retention_days.
 */
function am_cleanup(): void
{
    $cfg  = am_config();
    $days = (int) ($cfg['retention_days'] ?? 0);
    if ($days <= 0) {
        return;
    }
    $cut = time() - $days * 86400;
    $db  = am_db();
    $db->prepare('DELETE FROM measurements WHERE ts < ?')->execute([$cut]);
    $db->prepare('DELETE FROM climate WHERE ts < ?')->execute([$cut]);
    $db->prepare('DELETE FROM polls WHERE ts < ?')->execute([$cut]);
}

/**
 * Wie alt darf der letzte Messwert im NORMALBETRIEB hoechstens werden?
 *
 * Wichtig: Das ist nicht das Sendeintervall. Ein Messwert wird ja erst
 * bei der naechsten Abfrage sichtbar. Kurz bevor die naechste Abfrage
 * laeuft, ist der juengste gespeicherte Wert deshalb bis zu
 *
 *     Sendeintervall + Abfrageintervall
 *
 * alt - voellig ohne Stoerung. Jede Schwelle muss darueber liegen,
 * sonst meldet der Monitor regelmaessig Ausfaelle, die es nicht gibt.
 */
function am_normal_max_age(): int
{
    $cfg  = am_config();
    $send = max(1, (int) $cfg['expected_send_interval_minutes']) * 60;
    $poll = max(1, (int) $cfg['poll_interval_minutes']) * 60;
    return $send + $poll;
}

/**
 * Schwelle in Sekunden, ab der eine Luecke als Ausfall gilt (rot).
 */
function am_outage_threshold(): int
{
    $cfg    = am_config();
    $send   = max(1, (int) $cfg['expected_send_interval_minutes']) * 60;
    $factor = max(2, (int) $cfg['outage_factor']);

    // Mindestens das Doppelte dessen, was im Normalbetrieb vorkommt.
    return max($send * $factor, am_normal_max_age() * 2);
}

/**
 * Schwelle in Sekunden, ab der die Station als "verzoegert" gilt (gelb).
 * Liegt zwischen Normalbetrieb und Ausfallschwelle.
 */
function am_stale_threshold(): int
{
    $normal = am_normal_max_age();
    $outage = am_outage_threshold();

    // 25 % Luft ueber dem Normalbetrieb, aber immer unterhalb der
    // Ausfallschwelle - sonst waere die Vorwarnung sinnlos.
    return (int) min($normal * 1.25, $outage * 0.75);
}

/**
 * Messwerte ab Zeitstempel $from.
 */
function am_series(int $from): array
{
    $st = am_db()->prepare(
        'SELECT ts, pm25, pm10 FROM measurements WHERE ts >= ? ORDER BY ts ASC'
    );
    $st->execute([$from]);

    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[] = [
            (int) $r['ts'],
            $r['pm25'] === null ? null : round((float) $r['pm25'], 2),
            $r['pm10'] === null ? null : round((float) $r['pm10'], 2),
        ];
    }
    return $out;
}

/**
 * Berechnet Ausfallzeiten aus den Luecken zwischen Messwerten.
 *
 * type = 'sensor'  -> der Monitor lief, der Sensor lieferte nichts
 * type = 'monitor' -> in der Luecke gab es keinen Abfrageversuch,
 *                     der Ausfall kann also auch am Monitor liegen
 */
function am_outages(int $from, array $series): array
{
    $db    = am_db();
    $thr   = am_outage_threshold();
    $now   = time();
    $gaps  = [];

    $prev = null;
    foreach ($series as $row) {
        if ($prev !== null && ($row[0] - $prev) > $thr) {
            $gaps[] = [$prev, $row[0]];
        }
        $prev = $row[0];
    }

    // Laufender Ausfall am rechten Rand
    if ($prev !== null && ($now - $prev) > $thr) {
        $gaps[] = [$prev, $now];
    }
    // Gar keine Daten im Zeitfenster
    if ($prev === null) {
        $lastAny = $db->query('SELECT MAX(ts) AS t FROM measurements')->fetch();
        $start   = ($lastAny && $lastAny['t'] !== null)
            ? max($from, (int) $lastAny['t'])
            : $from;
        if (($now - $start) > $thr) {
            $gaps[] = [$start, $now];
        }
    }

    $pollStmt = $db->prepare(
        'SELECT COUNT(*) AS c FROM polls WHERE ts > ? AND ts < ?'
    );

    $out = [];
    foreach ($gaps as [$a, $b]) {
        $pollStmt->execute([$a, $b]);
        $row     = $pollStmt->fetch();
        $polls   = (int) ($row['c'] ?? 0);
        $expects = (int) floor(($b - $a) / (max(1, (int) am_config()['poll_interval_minutes']) * 60));

        $out[] = [
            'from'  => $a,
            'to'    => $b,
            'secs'  => $b - $a,
            // Wenn deutlich weniger Abfragen stattfanden als erwartet,
            // war womoeglich der Monitor selbst offline.
            'type'  => ($expects >= 2 && $polls < max(1, (int) ($expects / 2))) ? 'monitor' : 'sensor',
            'polls' => $polls,
        ];
    }

    return $out;
}

/**
 * Statistik ueber die Ausfaelle im betrachteten Zeitraum.
 *
 * Beruecksichtigt werden nur Ausfaelle vom Typ 'sensor'. Luecken, in denen
 * der Monitor selbst nicht lief ('monitor'), wuerden das Muster verfaelschen
 * und werden deshalb getrennt ausgewiesen.
 */
function am_outage_stats(int $from, array $outages, array $series): array
{
    $now = time();

    // Beobachtungsfenster bestimmen
    $windowStart = $from > 0
        ? $from
        : ($series ? (int) $series[0][0] : $now);
    $windowStart = min($windowStart, $now);
    $windowSecs  = max(1, $now - $windowStart);

    $byHour = array_fill(0, 24, 0);
    $byDay  = [];

    // Alle Tage des Fensters vorbelegen, damit die Grafik keine Luecken hat
    $dayCursor = strtotime(date('Y-m-d 00:00:00', $windowStart));
    $maxDays   = 120;
    while ($dayCursor <= $now && count($byDay) < $maxDays) {
        $byDay[date('Y-m-d', $dayCursor)] = 0;
        $dayCursor += 86400;
    }

    $durations   = [];
    $total       = 0;
    $monitorGaps = 0;

    foreach ($outages as $o) {
        if (($o['type'] ?? 'sensor') !== 'sensor') {
            $monitorGaps++;
            continue;
        }

        $a = max((int) $o['from'], $windowStart);
        $b = min((int) $o['to'], $now);
        if ($b <= $a) {
            continue;
        }

        $total      += $b - $a;
        $durations[] = $b - $a;

        // Ausfall stundenweise aufteilen, damit lange Ausfaelle nicht
        // faelschlich nur ihrer Startstunde zugeschlagen werden.
        $t = $a;
        while ($t < $b) {
            $hourEnd = strtotime(date('Y-m-d H:00:00', $t)) + 3600;
            $seg     = min($hourEnd, $b) - $t;
            if ($seg <= 0) {
                break;
            }
            $byHour[(int) date('G', $t)] += $seg;
            $day = date('Y-m-d', $t);
            if (array_key_exists($day, $byDay)) {
                $byDay[$day] += $seg;
            }
            $t += $seg;
        }
    }

    sort($durations);
    $n      = count($durations);
    $median = $n === 0 ? 0
        : ($n % 2 === 1
            ? $durations[intdiv($n, 2)]
            : (int) round(($durations[$n / 2 - 1] + $durations[$n / 2]) / 2));

    $days = max(0.01, $windowSecs / 86400);

    $dayList = [];
    foreach ($byDay as $d => $secs) {
        $dayList[] = ['date' => $d, 'secs' => $secs];
    }

    return [
        'window_start'  => $windowStart,
        'window_secs'   => $windowSecs,
        'count'         => $n,
        'total_secs'    => $total,
        'uptime_pct'    => round(max(0, 1 - $total / $windowSecs) * 100, 2),
        'per_day'       => round($n / $days, 2),
        'avg_secs'      => $n ? (int) round($total / $n) : 0,
        'median_secs'   => $median,
        'max_secs'      => $n ? $durations[$n - 1] : 0,
        'by_hour'       => array_values($byHour),
        'by_day'        => $dayList,
        'monitor_gaps'  => $monitorGaps,
    ];
}

/**
 * Zusammenfassung fuer die Kopfzeile des Dashboards.
 */
function am_status(): array
{
    $db  = am_db();
    $thr = am_outage_threshold();
    $now = time();

    $last = $db->query(
        'SELECT ts, pm25, pm10 FROM measurements ORDER BY ts DESC LIMIT 1'
    )->fetch();

    $lastPoll = $db->query(
        'SELECT ts, ok, note FROM polls ORDER BY ts DESC LIMIT 1'
    )->fetch();

    $total = (int) $db->query('SELECT COUNT(*) AS c FROM measurements')->fetch()['c'];

    $age = $last ? $now - (int) $last['ts'] : null;

    // Wie viele der juengsten erfolgreichen Abfragen brachten keine neuen
    // Messwerte? Das ist das schnellste Signal fuer einen Ausfall - es
    // schlaegt schon nach ein bis zwei Abfragen an und nicht erst, wenn
    // die Ausfallschwelle erreicht ist.
    $streak = 0;
    $recent = $db->query(
        'SELECT ok, rows_new FROM polls ORDER BY ts DESC LIMIT 40'
    )->fetchAll();
    foreach ($recent as $p) {
        if ((int) $p['ok'] !== 1) {
            break;              // Netzwerkfehler: keine Aussage moeglich
        }
        if ((int) $p['rows_new'] > 0) {
            break;              // hier kamen zuletzt wieder Daten an
        }
        $streak++;
    }

    $send  = max(1, (int) am_config()['expected_send_interval_minutes']) * 60;
    $stale = am_stale_threshold();

    // Letzter Klimamesswert
    $cl = null;
    if (am_has_climate()) {
        $row = $db->query(
            'SELECT ts, temp, humidity, pressure FROM climate ORDER BY ts DESC LIMIT 1'
        )->fetch();
        if ($row) {
            $cl = [
                'ts'       => (int) $row['ts'],
                'temp'     => $row['temp']     === null ? null : round((float) $row['temp'], 1),
                'humidity' => $row['humidity'] === null ? null : round((float) $row['humidity'], 1),
                'pressure' => $row['pressure'] === null ? null : round((float) $row['pressure'], 0),
                'age'      => $now - (int) $row['ts'],
            ];
        }
    }

    return [
        'has_climate'    => am_has_climate(),
        'climate'        => $cl,
        'humidity_limit' => (float) (am_config()['humidity_flag_threshold'] ?? 85),
        'now'            => $now,
        'last_ts'        => $last ? (int) $last['ts'] : null,
        'last_pm25'      => $last && $last['pm25'] !== null ? round((float) $last['pm25'], 1) : null,
        'last_pm10'      => $last && $last['pm10'] !== null ? round((float) $last['pm10'], 1) : null,
        'age_seconds'    => $age,
        'online'         => ($age !== null && $age <= $thr),
        // Zwischenstufe zwischen Normalbetrieb und Ausfall
        'stale'          => ($age !== null && $age > $stale && $age <= $thr),
        'threshold'      => $thr,
        'stale_after'    => $stale,
        'normal_max_age' => am_normal_max_age(),
        'send_interval'  => $send,
        'empty_streak'   => $streak,
        'last_poll_ts'   => $lastPoll ? (int) $lastPoll['ts'] : null,
        'last_poll_ok'   => $lastPoll ? (bool) $lastPoll['ok'] : null,
        'last_poll_note' => $lastPoll['note'] ?? null,
        'total_rows'     => $total,
    ];
}
