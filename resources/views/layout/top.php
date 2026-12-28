<?php
$assetUrl = static function (string $path) use ($url): string {
    $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    $modified = filemtime($file);
    if ($modified === false) {
        throw new RuntimeException('Unable to read asset modification time.');
    }
    return $url($path) . '?v=' . $modified;
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="A simple home for your files and notes.">
    <title>Filebox | <?= $page === 'drives' ? 'External drives' : 'Your file library' ?></title>
    <meta name="app-base" content="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= $url('assets/vendor/font-awesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= $assetUrl('assets/css/app.css') ?>">
    <script src="<?= $url('assets/js/shell.js') ?>" defer></script>
    <script src="<?= $assetUrl($page === 'drives' ? 'assets/js/drives.js' : 'assets/js/app.js') ?>" defer></script>
</head>
<body>
<a class="skip-link" href="#main">Skip to files</a>
<div class="app-shell">
