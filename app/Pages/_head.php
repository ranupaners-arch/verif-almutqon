<?php
// app/Pages/_head.php — blok <head> bersama untuk semua halaman.
// Variabel opsional sebelum include:
//   $pageTitle     string isi <title> (tanpa suffix "- AL MUTQON")
//   $pageTitleFull string isi <title> persis seperti yang tertulis, tanpa
//                             perubahan apa pun; bila diisi, $pageTitle diabaikan
//   $extraCss   array path aset tambahan, mis. ['assets/portal.css']
//   $extraJs    array <script src> tambahan (tanpa cache-buster)
//   $bodyClass  string kelas tambahan pada <body>
//   $seoPublic  bool true hanya untuk halaman depan publik; halaman lain
//               (login, dashboard staf) otomatis noindex
//   $seoDescription string meta description halaman publik
$seoTitle = $pageTitleFull ?? (($pageTitle ?? 'AL MUTQON') . ' - AL MUTQON');
$seoDescription = $seoDescription ?? 'Periksa keaslian dokumen AL MUTQON Arabic Learning dengan kode 6 digit atau QR Code yang tertera pada dokumen.';
$seoCanonical = 'https://verif.almutqon.id/';
$seoImage = 'https://verif.almutqon.id/assets/1.png';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <?php if (!empty($seoPublic)): ?>
    <meta name="description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="canonical" href="<?= htmlspecialchars($seoCanonical, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="AL MUTQON">
    <meta property="og:url" content="<?= htmlspecialchars($seoCanonical, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($seoImage, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($seoImage, ENT_QUOTES, 'UTF-8') ?>">
    <?php else: ?>
    <meta name="robots" content="noindex,nofollow">
    <?php endif; ?>
    <link rel="icon" type="image/png" href="assets/favicon.png?v=<?= ASSET_VERSION ?>">
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=<?= ASSET_VERSION ?>">
    <link href="assets/app.css?v=<?= ASSET_VERSION ?>" rel="stylesheet">
    <?php foreach (($extraCss ?? []) as $css): ?>
    <link href="<?= htmlspecialchars($css, ENT_QUOTES, 'UTF-8') ?>?v=<?= ASSET_VERSION ?>" rel="stylesheet">
    <?php endforeach; ?>
    <?php foreach (($extraJs ?? []) as $js): ?>
    <script src="<?= htmlspecialchars($js, ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php endforeach; ?>
</head>
<body<?= !empty($bodyClass) ? ' class="' . htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
