<?php
// AirRohr-Monitor – Sammler
//
// ----------------------------------------------------------------------
// Aufruf bei ALL-INKL (Cronjobs laufen dort per HTTP(S)):
//
//   https://dein-server/airrohr-monitor/collect.php?token=DEIN-TOKEN&quiet=1
//
// Der Parameter quiet=1 ist wichtig: Damit gibt das Skript im Normalfall
// NICHTS aus. Trägst du im KAS eine E-Mail-Adresse ein, bekommst du dann
// nur dann eine Mail, wenn es etwas zu melden gibt - also beim Ausfall
// der Station und bei ihrer Rückkehr. Ohne quiet=1 kämen alle fünf
// Minuten eine Mail.
// ----------------------------------------------------------------------
//
// Aufruf per echtem Cronjob auf einem Server mit Shell:
//   */5 * * * * /usr/bin/php /pfad/zu/airrohr-monitor/collect.php >/dev/null 2>&1
//
// Manueller Test auf der Kommandozeile:
//   php collect.php --force
//   php collect.php --force --quiet

declare(strict_types=1);

require __DIR__ . '/lib.php';

$isCli = (PHP_SAPI === 'cli');

if ($isCli) {
    $args  = $argv ?? [];
    $force = in_array('--force', $args, true);
    $quiet = in_array('--quiet', $args, true);
} else {
    $cfg   = am_config();
    $token = $_GET['token'] ?? '';
    if (!is_string($token)
        || $token === ''
        || !hash_equals((string) $cfg['web_cron_token'], $token)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Ungueltiger Token.\n";
        exit;
    }
    header('X-Robots-Tag: noindex, nofollow');
    $force = isset($_GET['force']);
    $quiet = isset($_GET['quiet']);
}

try {
    $result = am_collect($force);
} catch (Throwable $e) {
    $result = ['error' => $e->getMessage()];
    if (!$isCli) {
        http_response_code(500);
    }
}

// ---------------------------------------------------------------------
// Stiller Modus: Ausgabe nur, wenn es etwas zu melden gibt.
// ---------------------------------------------------------------------

if ($quiet) {
    if (!$isCli) {
        header('Content-Type: text/plain; charset=utf-8');
    }

    if (isset($result['error'])) {
        echo "Der Feinstaub-Monitor konnte nicht abfragen.\n\n"
            . 'Fehler: ' . $result['error'] . "\n";
        exit(1);
    }

    // Ein einzelner Netzwerkfehler ist kein Grund für eine Mail - der
    // naechste Lauf folgt in wenigen Minuten. Gemeldet wird nur der
    // Zustandswechsel der Station selbst.
    try {
        $msg = am_alert_check();
    } catch (Throwable $e) {
        $msg = 'Fehler bei der Zustandsprüfung: ' . $e->getMessage() . "\n";
    }

    if ($msg !== null && $msg !== '') {
        echo $msg;
    }
    exit(0);
}

// ---------------------------------------------------------------------
// Ausführliche Ausgabe
// ---------------------------------------------------------------------

if ($isCli) {
    echo date('Y-m-d H:i:s') . '  ' . json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(isset($result['error']) ? 1 : 0);
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
