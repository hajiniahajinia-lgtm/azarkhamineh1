<?php
header('Content-Type: application/xml; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$baseUrl = 'https://azarkhamineh.ir';
function sitemap_url($url) {
    return htmlspecialchars($url, ENT_XML1 | ENT_COMPAT, 'UTF-8');
}
$publicPages = [
    '',
    'about.php',
    'workshop.php',
    'history-wood-bending.html',
    'factory-story.php',
    'material-journey.php',
    'events.php',
    'rules.php',
];
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($publicPages as $page): ?>
  <url><loc><?= sitemap_url($baseUrl . '/' . $page) ?></loc></url>
<?php endforeach; ?>
</urlset>
