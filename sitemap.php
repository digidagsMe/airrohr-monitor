<?php
// AirRohr-Monitor – Sitemap
//
// Liefert eine XML-Sitemap mit der kanonischen Adresse der Seite.
// Das Datum der letzten Änderung entspricht dem jüngsten Messwert,
// die Sitemap ist also immer aktuell.
//
// Aufruf: https://dein-server/airrohr-monitor/sitemap.php
//
// In der robots.txt im Wurzelverzeichnis der Domain darauf verweisen:
//   Sitemap: https://dein-server/airrohr-monitor/sitemap.php

declare(strict_types=1);

require_once __DIR__ . '/inc/layout.php';

$cfg       = am_config();
$canonical = rtrim((string) ($cfg['canonical_url'] ?? ''), '/');

header('Content-Type: application/xml; charset=utf-8');

if ($canonical === '' || strpos($canonical, 'BITTE-EINTRAGEN') !== false) {
    http_response_code(500);
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo "<!-- Bitte zuerst 'canonical_url' in config.php eintragen. -->\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
    exit;
}

$lastmod = date('c');
try {
    $row = am_db()->query('SELECT MAX(ts) AS t FROM measurements')->fetch();
    if ($row && $row['t'] !== null) {
        $lastmod = date('c', (int) $row['t']);
    }
} catch (Throwable $e) {
    // Standarddatum beibehalten
}

// Textseiten: Datum der letzten Aenderung der Datei
$files = [
    'aufbau'      => [__DIR__ . '/aufbau.php'],
    'fehlersuche' => [__DIR__ . '/fehlersuche.php', __DIR__ . '/phasen.php'],
    'feinstaub'   => [__DIR__ . '/feinstaub.php'],
    'microbit'    => [__DIR__ . '/microbit.php'],
];
$urls = [['loc' => am_abs_url('live'), 'lastmod' => $lastmod, 'freq' => 'hourly', 'prio' => '1.0']];
foreach ($files as $slug => $fs) {
    $m = max(array_map(static fn ($f) => (int) @filemtime($f), $fs));
    $urls[] = ['loc' => am_abs_url($slug), 'lastmod' => date('c', $m ?: time()),
               'freq' => 'monthly', 'prio' => '0.8'];
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($urls as $u): ?>
  <url>
    <loc><?= htmlspecialchars($u['loc'], ENT_QUOTES, 'UTF-8') ?></loc>
    <lastmod><?= htmlspecialchars($u['lastmod'], ENT_QUOTES, 'UTF-8') ?></lastmod>
    <changefreq><?= $u['freq'] ?></changefreq>
    <priority><?= $u['prio'] ?></priority>
  </url>
<?php endforeach; ?>
</urlset>
