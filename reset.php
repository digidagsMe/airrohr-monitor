<?php
// AirRohr-Monitor – Datenbank leeren
//
// Loescht alle gespeicherten Messwerte und Abfrageprotokolle.
// Noetig zum Beispiel, wenn versehentlich die Daten eines fremden
// Sensors gesammelt wurden.
//
// Aufruf im Browser:
//   https://dein-server/airrohr-monitor/reset.php?token=DEIN-TOKEN&confirm=JA
// Auf der Kommandozeile:
//   php reset.php --confirm

declare(strict_types=1);

require __DIR__ . '/lib.php';

$cfg   = am_config();
$isCli = (PHP_SAPI === 'cli');

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    $token = $_GET['token'] ?? '';
    if (!is_string($token) || $token === ''
        || !hash_equals((string) $cfg['web_cron_token'], $token)) {
        http_response_code(403);
        echo "Ungueltiger Token.\n";
        exit;
    }
    $confirmed = (($_GET['confirm'] ?? '') === 'JA');
} else {
    $confirmed = in_array('--confirm', $argv ?? [], true);
}

$db = am_db();
$m  = (int) $db->query('SELECT COUNT(*) AS c FROM measurements')->fetch()['c'];
$p  = (int) $db->query('SELECT COUNT(*) AS c FROM polls')->fetch()['c'];

echo "Gespeichert: $m Messwerte, $p Abfrageprotokolle.\n";

if (!$confirmed) {
    echo "\nEs wurde NICHTS geloescht.\n";
    echo $isCli
        ? "Zum Ausfuehren:  php reset.php --confirm\n"
        : "Zum Ausfuehren die URL um  &confirm=JA  ergaenzen.\n";
    exit;
}

$db->exec('DELETE FROM measurements');
$db->exec('DELETE FROM polls');
$db->exec('VACUUM');

echo "\nAlle Messwerte und Protokolle wurden geloescht.\n";
echo "Die Aufzeichnung beginnt mit der naechsten Abfrage von vorn.\n";
