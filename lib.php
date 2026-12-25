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

    // Luftfeuchte und Temperatur fremder Nachbarstationen als Vergleich
    // fuer den eigenen BME280 (siehe am_ref_sensors()).
    $pdo->exec('CREATE TABLE IF NOT EXISTS ref_climate (
        sensor_id INTEGER NOT NULL,
        ts        INTEGER NOT NULL,
        temp      REAL,
        humidity  REAL,
        PRIMARY KEY (sensor_id, ts)
    )');

    // Protokoll des Archiv-Imports (import_archive.php): welcher Tag
    // wurde fuer welchen Sensor schon aus archive.sensor.community geholt?
    // status: ok = Datei gelesen, empty = keine Datei (Sensor schwieg),
    //         error = Archiv nicht erreichbar, spaeter erneut versuchen
    $pdo->exec('CREATE TABLE IF NOT EXISTS archive_days (
        day        TEXT    NOT NULL,
        kind       TEXT    NOT NULL,
        status     TEXT    NOT NULL,
        rows_read  INTEGER NOT NULL DEFAULT 0,
        rows_new   INTEGER NOT NULL DEFAULT 0,
        location   INTEGER,
        fetched_at INTEGER NOT NULL,
        PRIMARY KEY (day, kind)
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
    } elseif (!$st['online'] && $st['last_poll_ok'] === false) {
        // Nicht die Station, sondern die Abfrage bei Sensor.Community
        // schlaegt fehl - das ist ein eigener Zustand.
        $state = 'source';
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

    if ($state === 'source') {
        return "Sensor.Community ist nicht erreichbar.\n\n"
            . 'Der Monitor kann seit ' . $mins($st['age_seconds']) . ' Minuten keine Messwerte abholen. '
            . "Die Station selbst sendet vermutlich weiter; fehlende Werte lassen sich spaeter "
            . "mit import_archive.php aus dem Archiv nachtragen.\n\n"
            . 'Letzter Messwert: ' . date('d.m.Y H:i', (int) $st['last_ts']) . "\n"
            . 'Fehler: ' . ($st['last_poll_note'] ?? '?') . "\n";
    }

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

    // Vergleichsstationen: ebenfalls in einem eigenen try-Block
    $reference = null;
    if (am_ref_sensors()) {
        try {
            $reference = am_collect_reference();
        } catch (Throwable $e) {
            $reference = ['ok' => false, 'note' => $e->getMessage()];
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
        'reference' => $reference,
    ];
}

/**
 * Fremde Nachbarstationen, deren Luftfeuchte als Vergleich mitlaeuft.
 *
 * In config.php unter 'reference_climate' ueberschreibbar; eine leere
 * Liste schaltet den Vergleich ab. Ohne Eintrag gelten die Vorgaben unten.
 *
 * @return array<int, array{id:int, type:string, label:string, start:string}>
 */
function am_ref_sensors(): array
{
    $list = am_config()['reference_climate'] ?? [
        ['id' => 101656, 'type' => 'bme280', 'label' => 'Nachbarstation 101656 (BME280)', 'start' => '2026-11-26'],
        ['id' => 80978,  'type' => 'htu21d', 'label' => 'Nachbarstation 80978 (HTU21D)',  'start' => '2026-11-26'],
    ];
    $out = [];
    foreach ((array) $list as $s) {
        $id = (int) ($s['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $out[] = [
            'id'    => $id,
            'type'  => strtolower((string) ($s['type'] ?? 'bme280')),
            'label' => (string) ($s['label'] ?? ('Sensor ' . $id)),
            'start' => (string) ($s['start'] ?? gmdate('Y-m-d')),
        ];
    }
    return $out;
}

/**
 * Fragt die Vergleichsstationen ab und speichert Temperatur und Luftfeuchte.
 * Ein Fehler bei einer Station haelt die anderen nicht auf.
 */
function am_collect_reference(): array
{
    $ins = am_db()->prepare(
        'INSERT OR IGNORE INTO ref_climate (sensor_id, ts, temp, humidity) VALUES (?, ?, ?, ?)'
    );
    $report = [];

    foreach (am_ref_sensors() as $s) {
        $id  = $s['id'];
        $res = am_http_get(sprintf('https://data.sensor.community/airrohr/v1/sensor/%d/', $id), 10);
        if ($res['body'] === null || ($res['code'] !== 0 && $res['code'] !== 200)) {
            $report[$id] = 'Abruf fehlgeschlagen: ' . ($res['error'] ?? ('HTTP ' . $res['code']));
            continue;
        }
        $data = json_decode($res['body'], true);
        if (!is_array($data)) {
            $report[$id] = 'Antwort ist kein gueltiges JSON';
            continue;
        }

        $new = 0;
        foreach ($data as $entry) {
            if (!isset($entry['timestamp'], $entry['sensordatavalues'])
                || (int) ($entry['sensor']['id'] ?? $id) !== $id) {
                continue;
            }
            try {
                $ts = (new DateTimeImmutable($entry['timestamp'], new DateTimeZone('UTC')))->getTimestamp();
            } catch (Exception $e) {
                continue;
            }
            $t = $h = null;
            foreach ($entry['sensordatavalues'] as $v) {
                if (($v['value_type'] ?? '') === 'temperature') {
                    $t = (float) $v['value'];
                } elseif (($v['value_type'] ?? '') === 'humidity') {
                    $h = (float) $v['value'];
                }
            }
            if ($t === null && $h === null) {
                continue;
            }
            $ins->execute([$id, $ts, $t, $h]);
            $new += $ins->rowCount();
        }
        $report[$id] = $new . ' neu';
    }

    return ['ok' => true, 'sensors' => $report];
}

/**
 * Luftfeuchte einer Vergleichsstation ab $from, optional verdichtet.
 *
 * @return array<int, array{0:int, 1:?float}> [ts, humidity]
 */
function am_ref_series(int $sensorId, int $from, int $bucket = 0): array
{
    $sql = $bucket > 0
        ? 'SELECT MIN(ts) AS ts, AVG(humidity) AS humidity FROM ref_climate
            WHERE sensor_id = ? AND ts >= ? GROUP BY ts / ' . (int) $bucket . ' ORDER BY ts ASC'
        : 'SELECT ts, humidity FROM ref_climate WHERE sensor_id = ? AND ts >= ? ORDER BY ts ASC';
    $st = am_db()->prepare($sql);
    $st->execute([$sensorId, $from]);

    $out = [];
    while ($r = $st->fetch()) {
        $out[] = [(int) $r['ts'], $r['humidity'] === null ? null : round((float) $r['humidity'], 1)];
    }
    return $out;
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
function am_climate_series(int $from, int $bucket = 0): array
{
    if (!am_has_climate()) {
        return [];
    }
    if ($bucket > 0) {
        $st = am_db()->prepare(
            'SELECT MIN(ts) AS ts, AVG(temp) AS temp, AVG(humidity) AS humidity,
                    AVG(pressure) AS pressure
               FROM climate WHERE ts >= ?
              GROUP BY ts / ' . (int) $bucket . ' ORDER BY ts ASC'
        );
    } else {
        $st = am_db()->prepare(
            'SELECT ts, temp, humidity, pressure FROM climate WHERE ts >= ? ORDER BY ts ASC'
        );
    }
    $st->execute([$from]);

    $out = [];
    while ($r = $st->fetch()) {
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
function am_humid_periods(array $climate, int $bucket = 0): array
{
    $cfg = am_config();
    $thr = (float) ($cfg['humidity_flag_threshold'] ?? 85);
    if ($thr <= 0 || !$climate) {
        return [];
    }

    // Groesster Abstand, ueber den hinweg zwei Messpunkte noch als
    // zusammenhaengend gelten. Bei verdichteten Daten liegen die Punkte
    // eine Zeitscheibe auseinander.
    $maxGap = max(
        max(1, (int) $cfg['expected_send_interval_minutes']) * 60 * 3,
        $bucket * 2
    );
    // Ein verdichteter Punkt steht fuer die ganze Zeitscheibe
    $width = $bucket;

    $out   = [];
    $start = null;
    $prev  = null;

    $close = static function () use (&$out, &$start, &$prev, $width) {
        if ($start !== null && $prev !== null && ($prev + $width) > $start) {
            $out[] = ['from' => $start, 'to' => $prev + $width];
        }
        $start = null;
        $prev  = null;
    };

    foreach ($climate as $row) {
        $ts   = $row[0];
        $h    = $row[2];
        $high = ($h !== null && $h >= $thr);

        if ($high) {
            if ($start !== null && $prev !== null && ($ts - $prev) > $maxGap) {
                $close();
            }
            if ($start === null) {
                $start = $ts;
            }
            $prev = $ts;
        } elseif ($start !== null) {
            $close();
        }
    }
    $close();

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
    $db->prepare('DELETE FROM ref_climate WHERE ts < ?')->execute([$cut]);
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

/** Datum mit deutschem Monatsnamen, z. B. "6. Dezember 2026" */
function am_date_de(int $ts): string
{
    $m = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli',
          'August', 'September', 'Oktober', 'November', 'Dezember'];
    return date('j', $ts) . '. ' . $m[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

/**
 * Phasen und Ereignisse aus phasen.php, mit Zeitstempeln (UTC-Sekunden).
 * Entwuerfe ('draft' => true) werden ausgelassen.
 */
function am_phases(bool $includeDrafts = false): array
{
    $file = __DIR__ . '/phasen.php';
    if (!is_file($file)) {
        return [];
    }
    $raw = require $file;
    if (!is_array($raw)) {
        return [];
    }

    $tz  = new DateTimeZone((string) (am_config()['timezone'] ?? 'Europe/Berlin'));
    $now = time();
    $ts  = static function (?string $s) use ($tz, $now): ?int {
        if ($s === null || $s === '') {
            return null;
        }
        if ($s === 'jetzt') {
            return $now;
        }
        try {
            return (new DateTimeImmutable($s, $tz))->getTimestamp();
        } catch (Exception $e) {
            return null;
        }
    };

    $out = [];
    foreach ($raw as $p) {
        if (!is_array($p) || (!$includeDrafts && !empty($p['draft']))) {
            continue;
        }
        $from = $ts($p['from'] ?? null);
        if ($from === null) {
            continue;
        }
        $to = $ts($p['to'] ?? null);
        // Reines Datum als Ende meint "bis einschliesslich dieses Tages"
        if ($to !== null && isset($p['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $p['to'])) {
            $to += 86400;
        }
        $out[] = [
            'from'   => $from,
            'to'     => $to,
            'type'   => (string) ($p['type'] ?? 'event'),
            'label'  => (string) ($p['label'] ?? ''),
            'text'   => (string) ($p['text'] ?? ''),
            'anchor' => (string) ($p['anchor'] ?? ''),
            'draft'  => !empty($p['draft']),
            'chart'  => (bool) ($p['chart'] ?? true),
            'fromStr' => (string) $p['from'],
            'toStr'   => isset($p['to']) ? (string) $p['to'] : '',
        ];
    }
    usort($out, static fn ($a, $b) => $a['from'] <=> $b['from']);
    return $out;
}

/**
 * Sinnvolle Verdichtung fuer einen Zeitraum: hoechstens ~2500 Punkte pro
 * Kurve. Bis zwei Tage werden Rohwerte geliefert (Rueckgabe 0).
 */
function am_bucket_for(int $spanSeconds): int
{
    if ($spanSeconds <= 2 * 86400) {
        return 0;
    }
    $steps = [600, 900, 1800, 3600, 7200, 10800, 21600];
    foreach ($steps as $s) {
        if ($spanSeconds / $s <= 2500) {
            return $s;
        }
    }
    return 43200;
}

/**
 * Messwerte ab Zeitstempel $from.
 *
 * Mit $bucket > 0 werden Mittelwerte je Zeitscheibe geliefert. Der
 * Zeitstempel ist dann der erste Messwert der Scheibe, damit Luecken
 * an der richtigen Stelle bleiben.
 */
function am_series(int $from, int $bucket = 0): array
{
    $db = am_db();
    if ($bucket > 0) {
        $st = $db->prepare(
            'SELECT MIN(ts) AS ts, AVG(pm25) AS pm25, AVG(pm10) AS pm10
               FROM measurements WHERE ts >= ?
              GROUP BY ts / ' . (int) $bucket . ' ORDER BY ts ASC'
        );
    } else {
        $st = $db->prepare(
            'SELECT ts, pm25, pm10 FROM measurements WHERE ts >= ? ORDER BY ts ASC'
        );
    }
    $st->execute([$from]);

    $out = [];
    while ($r = $st->fetch()) {
        $out[] = [
            (int) $r['ts'],
            $r['pm25'] === null ? null : round((float) $r['pm25'], 2),
            $r['pm10'] === null ? null : round((float) $r['pm10'], 2),
        ];
    }
    return $out;
}

/**
 * Liefert alle Luecken [vorher, nachher] zwischen aufeinanderfolgenden
 * Messwerten ab $from, die laenger als $thr Sekunden sind.
 *
 * Bevorzugt in SQL (Fensterfunktion LAG), damit auch ein Jahr in hoher
 * Aufloesung nicht komplett in PHP geladen werden muss. Fallback fuer
 * aeltere SQLite-Versionen: nur die Zeitstempel in PHP durchgehen.
 */
function am_gaps(int $from, int $thr): array
{
    $db = am_db();
    try {
        $st = $db->prepare(
            'SELECT prev, ts FROM (
                 SELECT ts, LAG(ts) OVER (ORDER BY ts) AS prev
                   FROM measurements WHERE ts >= ?
             ) WHERE prev IS NOT NULL AND ts - prev > CAST(? AS INTEGER)'
        );
        $st->execute([$from, $thr]);
        $gaps = [];
        while ($r = $st->fetch()) {
            $gaps[] = [(int) $r['prev'], (int) $r['ts']];
        }
        return $gaps;
    } catch (Throwable $e) {
        $st = $db->prepare('SELECT ts FROM measurements WHERE ts >= ? ORDER BY ts');
        $st->execute([$from]);
        $gaps = [];
        $prev = null;
        while (($t = $st->fetchColumn()) !== false) {
            $t = (int) $t;
            if ($prev !== null && $t - $prev > $thr) {
                $gaps[] = [$prev, $t];
            }
            $prev = $t;
        }
        return $gaps;
    }
}

/**
 * Wurden alle Tage zwischen $a und $b fuer den Feinstaubsensor
 * vollstaendig aus dem Archiv geholt? Dann ist eine Luecke dort
 * gesichert ein Ausfall der Station - das Archiv ist die vollstaendige
 * Quelle, unabhaengig davon, ob der Monitor damals lief.
 */
function am_archive_covers(int $a, int $b): bool
{
    $d1 = gmdate('Y-m-d', $a);
    $d2 = gmdate('Y-m-d', $b);
    $days = (int) ((strtotime($d2 . ' UTC') - strtotime($d1 . ' UTC')) / 86400) + 1;
    if ($days <= 0 || $days > 400) {
        return false;
    }
    $st = am_db()->prepare(
        "SELECT COUNT(*) FROM archive_days
          WHERE kind = 'pm' AND status IN ('ok','empty') AND day BETWEEN ? AND ?"
    );
    $st->execute([$d1, $d2]);
    return (int) $st->fetchColumn() >= $days;
}

/**
 * Berechnet Ausfallzeiten aus den Luecken zwischen Messwerten.
 *
 * type = 'sensor'  -> die Station hat nichts geliefert (Monitor lief und
 *                     bekam leere Antworten, oder das Archiv bestaetigt es)
 * type = 'source'  -> Sensor.Community war nicht erreichbar; ob die
 *                     Station lief, ist offen (fuellt sich ggf. spaeter
 *                     durch den Archiv-Import)
 * type = 'monitor' -> in der Luecke gab es kaum Abfrageversuche,
 *                     der Ausfall kann also auch am Monitor liegen
 *
 * Der zweite Parameter wird nicht mehr gebraucht und bleibt nur aus
 * Kompatibilitaetsgruenden erhalten.
 */
function am_outages(int $from, array $unused = []): array
{
    $db   = am_db();
    $thr  = am_outage_threshold();
    $now  = time();
    $gaps = am_gaps($from, $thr);

    // Laufender Ausfall am rechten Rand bzw. gar keine Daten im Fenster
    $lastAny = $db->query('SELECT MAX(ts) AS t FROM measurements')->fetch();
    $last    = ($lastAny && $lastAny['t'] !== null) ? (int) $lastAny['t'] : null;
    $start   = $last === null ? $from : max($from, $last);
    if ($now - $start > $thr) {
        $gaps[] = [$start, $now];
    }

    $pollStmt = $db->prepare(
        'SELECT SUM(ok = 1) AS good, SUM(ok = 0) AS bad
           FROM polls WHERE ts > ? AND ts < ?'
    );
    $pollSecs = max(1, (int) am_config()['poll_interval_minutes']) * 60;

    $out = [];
    foreach ($gaps as [$a, $b]) {
        $pollStmt->execute([$a, $b]);
        $row     = $pollStmt->fetch();
        $good    = (int) ($row['good'] ?? 0);
        $bad     = (int) ($row['bad'] ?? 0);
        $expects = (int) floor(($b - $a) / $pollSecs);
        $half    = max(1, (int) ($expects / 2));

        if (am_archive_covers($a, $b)) {
            $type = 'sensor';
        } elseif ($expects >= 2 && $bad >= $half && $bad >= $good) {
            $type = 'source';
        } elseif ($expects >= 2 && ($good + $bad) < $half) {
            $type = 'monitor';
        } else {
            $type = 'sensor';
        }

        $out[] = [
            'from'  => $a,
            'to'    => $b,
            'secs'  => $b - $a,
            'type'  => $type,
            'polls' => $good + $bad,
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
