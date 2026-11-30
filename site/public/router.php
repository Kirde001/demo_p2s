<?php
declare(strict_types=1);

// Let the development server stream only the public shop assets.
$assetPath = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);
if (preg_match('~^/(?:shop\.(?:css|js)|favicon\.svg|(?:media|fonts|assets)/[a-zA-Z0-9_./-]+\.(?:jpe?g|png|webp|avif|svg|css|js|woff2?))$~D', $assetPath)
    && !str_contains($assetPath, '..') && is_file(__DIR__ . $assetPath)) {
    return false;
}
require __DIR__ . '/index.php';
