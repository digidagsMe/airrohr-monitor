<?php
/**
 * AirRohr-Monitor – gemeinsamer Rahmen aller Seiten
 *
 * Kopfbereich mit Meta-Angaben fuer Suchmaschinen, Navigation und
 * Fusszeile. Jede Seite ruft am_page_start() und am_page_end() auf.
 */

declare(strict_types=1);

require_once __DIR__ . '/../lib.php';

/** HTML-sicher ausgeben */
function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/**
 * Die Seiten der Website in Navigationsreihenfolge.
 * path = Adresse relativ zum Ordner (ohne .php, siehe .htaccess)
 */
function am_pages(): array
{
    return [
        'live'        => ['nav' => 'Live-Messwerte',    'path' => ''],
        'aufbau'      => ['nav' => 'Aufbau',            'path' => 'aufbau'],
        'fehlersuche' => ['nav' => 'Fehlersuche',       'path' => 'fehlersuche'],
        'feinstaub'   => ['nav' => 'Feinstaub erklärt', 'path' => 'feinstaub'],
        'microbit'    => ['nav' => 'micro:bit-Projekt', 'path' => 'microbit'],
    ];
}

/** Basisadresse ohne abschliessenden Schraegstrich, '' wenn nicht gesetzt */
function am_base_url(): string
{
    $c = rtrim((string) (am_config()['canonical_url'] ?? ''), '/');
    return strpos($c, 'BITTE-EINTRAGEN') === false ? $c : '';
}

/** Absolute Adresse einer Seite (fuer canonical, Open Graph, Sitemap) */
function am_abs_url(string $slug): string
{
    $p = am_pages()[$slug]['path'] ?? '';
    return am_base_url() . '/' . $p;
}

/** Relativer Link innerhalb der Website */
function am_link(string $slug, string $anchor = ''): string
{
    $p = am_pages()[$slug]['path'] ?? '';
    return ($p === '' ? './' : $p) . ($anchor !== '' ? '#' . $anchor : '');
}

/**
 * Seitenanfang.
 *
 * $p = [
 *   'slug'        => 'aufbau',
 *   'title'       => '<title> der Seite',
 *   'description' => 'Meta-Description, 140–160 Zeichen',
 *   'ld'          => [ ... weitere schema.org-Knoten ... ],
 *   'modified'    => Unix-Zeit der letzten inhaltlichen Aenderung (optional),
 *   'head'        => zusaetzliches HTML im <head> (optional),
 * ]
 */
function am_page_start(array $p): void
{
    $cfg       = am_config();
    $slug      = (string) $p['slug'];
    $pages     = am_pages();
    $base      = am_base_url();
    $url       = $base !== '' ? am_abs_url($slug) : '';
    $org       = (string) ($cfg['organisation'] ?? '');
    $home      = (string) ($cfg['link_home'] ?? '');
    $indexable = (bool) ($cfg['indexable'] ?? false);
    $title     = (string) $p['title'];
    $descr     = (string) $p['description'];

    // Fuer die Fusszeile: wann wurde der Inhalt dieser Seite zuletzt
    // geaendert, und (Startseite) wann kam der letzte Messwert?
    $GLOBALS['am_page_updated']  = (int) ($p['updated'] ?? $p['modified'] ?? 0);
    $GLOBALS['am_page_measured'] = isset($p['measured']) ? (int) $p['measured'] : null;

    // --- strukturierte Daten -----------------------------------------
    $graph = [
        [
            '@type' => 'WebSite',
            '@id'   => $base . '/#website',
            'url'   => $base . '/',
            'name'  => (string) ($cfg['public_heading'] ?? 'Feinstaub-Messstation'),
            'inLanguage' => 'de-DE',
            'publisher'  => ['@id' => $base . '/#org'],
        ],
        [
            '@type' => 'EducationalOrganization',
            '@id'   => $base . '/#org',
            'name'  => $org,
            'url'   => $home,
        ],
    ];
    $page = [
        '@type'       => $p['pageType'] ?? 'WebPage',
        '@id'         => $url . '#webpage',
        'url'         => $url,
        'name'        => $title,
        'description' => $descr,
        'inLanguage'  => 'de-DE',
        'isPartOf'    => ['@id' => $base . '/#website'],
    ];
    if (!empty($p['modified'])) {
        $page['dateModified'] = date('c', (int) $p['modified']);
    }
    $graph[] = $page;

    if ($slug !== 'live') {
        $graph[] = [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1,
                 'name' => (string) ($cfg['public_heading'] ?? 'Start'), 'item' => $base . '/'],
                ['@type' => 'ListItem', 'position' => 2,
                 'name' => $pages[$slug]['nav'], 'item' => $url],
            ],
        ];
    }
    foreach (($p['ld'] ?? []) as $node) {
        if (($node['@type'] ?? '') === 'Article' && $url !== '') {
            $node['@id'] = $url . '#article';
            $node['mainEntityOfPage'] = ['@id' => $url . '#webpage'];
            $node['isPartOf'] = ['@id' => $url . '#webpage'];
        }
        $graph[] = $node;
    }
    $ld = ['@context' => 'https://schema.org', '@graph' => $graph];

    $cssVer = @filemtime(__DIR__ . '/../assets/style.css') ?: 1;
    ?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="<?= $indexable ? 'index, follow, max-image-preview:large' : 'noindex, nofollow' ?>">
<title><?= h($title) ?></title>
<meta name="description" content="<?= h($descr) ?>">
<?php if ($url !== ''): ?>
<link rel="canonical" href="<?= h($url) ?>">
<meta property="og:url" content="<?= h($url) ?>">
<?php endif; ?>
<meta property="og:type" content="<?= $slug === 'live' ? 'website' : 'article' ?>">
<meta property="og:locale" content="de_DE">
<meta property="og:site_name" content="<?= h($org) ?>">
<meta property="og:title" content="<?= h($title) ?>">
<meta property="og:description" content="<?= h($descr) ?>">
<?php
    // Vorschaubild fuer soziale Netze: eigenes Foto der Station auf allen Seiten
    $ogImg = (string) ($p['image'] ?? 'assets/img/messstation-gehaeuse.jpg');
    if ($ogImg !== '' && !preg_match('~^https?://~', $ogImg) && $base !== '') {
        $ogImg = $base . '/' . ltrim($ogImg, '/');
    }
    if (preg_match('~^https?://~', $ogImg)):
?>
<meta property="og:image" content="<?= h($ogImg) ?>">
<meta property="og:image:alt" content="Feinstaub-Messstation mit geöffnetem Gehäuse und LTE-Router">
<meta name="twitter:card" content="summary_large_image">
<?php else: ?>
<meta name="twitter:card" content="summary">
<?php endif; ?>
<meta name="twitter:title" content="<?= h($title) ?>">
<meta name="twitter:description" content="<?= h($descr) ?>">
<meta name="theme-color" content="#1f6feb">
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" href="assets/img/favicon-64.png" type="image/png">
<link rel="stylesheet" href="assets/style.css?v=<?= (int) $cssVer ?>">
<?= $p['head'] ?? '' ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
</head>
<body>
<div class="wrap">

<a class="logo" href="<?= h($home !== '' ? $home : 'https://digidags.me/') ?>">
  <?php /* Logo der Hauptseite: liegt im Grav-Theme auf demselben Webspace */ ?>
  <img src="/user/themes/x-corporation/img/logo1.png" alt="DIGIdags – zur Startseite" width="185" height="98">
</a>
<div class="site">
  <a class="brand" href="./"><?= h($cfg['public_heading'] ?? 'Feinstaub-Messstation') ?></a>
  <nav aria-label="Hauptnavigation">
<?php foreach ($pages as $s => $pg): ?>
    <a href="<?= h(am_link($s)) ?>"<?= $s === $slug ? ' aria-current="page"' : '' ?>><?= h($pg['nav']) ?></a>
<?php endforeach; ?>
  </nav>
</div>
<?php if ($slug !== 'live'): ?>
<div class="crumbs"><a href="./"><?= h($cfg['public_heading'] ?? 'Start') ?></a> › <?= h($pages[$slug]['nav']) ?></div>
<?php endif;
}

/**
 * Fusszeile. Schliesst den Inhaltsbereich. $close = false laesst
 * </body></html> offen, damit eine Seite danach noch Skripte anhaengen kann.
 */
function am_page_end(bool $close = true): void
{
    $cfg = am_config();
    ?>
<footer>
  <nav aria-label="Seiten" style="margin-bottom:8px">
    <?= implode(' · ', array_map(
        static fn ($s, $pg) => '<a href="' . h(am_link($s)) . '">' . h($pg['nav']) . '</a>',
        array_keys(am_pages()), am_pages()
    )) ?>
  </nav>
  <p>
    Ein Schülerprojekt von
    <a href="<?= h($cfg['link_home'] ?? '#') ?>" rel="noopener"><?= h($cfg['organisation'] ?? '') ?></a>
    · <a href="<?= h($cfg['link_project'] ?? '#') ?>" rel="noopener">OpenLab26</a>
    · <a href="<?= h($cfg['link_imprint'] ?? '#') ?>" rel="noopener">Impressum</a>
    · <a href="<?= h($cfg['link_privacy'] ?? '#') ?>" rel="noopener">Datenschutz</a>
  </p>
<?php
    $upd  = (int) ($GLOBALS['am_page_updated'] ?? 0);
    $meas = $GLOBALS['am_page_measured'] ?? null;
    if ($upd > 0 || $meas): ?>
  <p class="small">
<?php if ($upd > 0): ?>
    Seite zuletzt aktualisiert:
    <time datetime="<?= h(date('c', $upd)) ?>"><?= h(am_date_de($upd)) ?></time>
<?php endif; ?>
<?php if ($meas): ?>
    <?= $upd > 0 ? '·' : '' ?> Messwerte werden alle fünf Minuten aktualisiert, zuletzt
    <time id="footMeasured" datetime="<?= h(date('c', (int) $meas)) ?>"><?= h(date('d.m.Y, H:i', (int) $meas)) ?> Uhr</time>
<?php endif; ?>
  </p>
<?php endif; ?>
  <p class="small">
    Messwerte über <a href="https://sensor.community/" rel="noopener">Sensor.Community</a>.
    Diese Station ist keine amtliche Messstelle; die Werte sind orientierende
    Angaben und für rechtsverbindliche Aussagen nicht geeignet.
  </p>
</footer>

</div>
<?php
    if ($close) {
        echo "</body>\n</html>\n";
    }
}

/** Kasten in einfacher Sprache fuer Schueler*innen */
function am_kids(string $html, string $title = 'Für Kinder erklärt'): string
{
    return '<aside class="kids"><span class="kids-title">' . h($title) . '</span>' . $html . '</aside>';
}
