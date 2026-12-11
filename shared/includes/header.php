<?php
/* =====================================================================
   MyFKLab - header.php
   Opens the page. Set these variables BEFORE including it:

       $pageTitle   string        shown in the navbar and browser tab
       $pageCss     string|array  optional, module CSS next to your page, e.g. 'venue.css'
       $pageJs      string|array  optional, module JS next to your page, e.g. 'venue.js'
       $pageLayout  'app' (default: sidebar + navbar)  or  'auth' (login/register card)

   Pair it with footer.php at the bottom of the page.
   ===================================================================== */

require_once __DIR__ . '/auth.php';

$pageTitle  = $pageTitle  ?? 'MyFKLab';
$pageLayout = $pageLayout ?? 'app';
$pageCss    = (array) ($pageCss ?? []);
$pageJs     = (array) ($pageJs ?? []);

if ($pageLayout === 'app') {
    require_login();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | MyFKLab</title>
  <link rel="icon" type="image/png" href="../shared/assets/ump-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="../shared/css/global.css">
  <link rel="stylesheet" href="../shared/css/layout.css">
<?php foreach ($pageCss as $css): ?>
  <link rel="stylesheet" href="<?= e($css) ?>">
<?php endforeach; ?>
</head>
<?php if ($pageLayout === 'auth'): ?>
<body class="auth">
<main class="auth-wrap">
  <section class="auth-card">
    <img class="auth-logo" src="../shared/assets/ump-logo.png" alt="Universiti Malaysia Pahang Al-Sultan Abdullah">
<?php else: ?>
<body>
<div class="app">
<?php include __DIR__ . '/sidebar.php'; ?>
  <div class="main">
<?php include __DIR__ . '/navbar.php'; ?>
    <main class="content" id="content">
<?php foreach (take_flash() as $flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>">
        <span><?= e($flash['message']) ?></span>
        <button type="button" class="alert-close" aria-label="Dismiss message">&times;</button>
      </div>
<?php endforeach; ?>
<?php endif; ?>
