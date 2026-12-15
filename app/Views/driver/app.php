<?php
/**
 * The cab driver's app: an empty page that /assets/driver/app.js fills in.
 * Kept free of day data on purpose: the phone stores this page for offline use, and
 * the days always come from /data (or from what the phone saved last).
 *
 * @var string      $token
 * @var object      $driver
 * @var string|null $pushKey  needed to switch reminders on, null when they aren't available
 */
use App\Services\Asset;

$e = fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?= $e($driver->lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= ['pa' => 'ਕੈਬ', 'hi' => 'कैब'][$driver->lang] ?? 'Cab' ?></title>
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'none'; form-action 'none'">
<meta name="theme-color" content="#155e75">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= ['pa' => 'ਕੈਬ', 'hi' => 'कैब'][$driver->lang] ?? 'Cab' ?>">
<link rel="manifest" href="/driver/<?= $e($token) ?>/app.webmanifest">
<link rel="apple-touch-icon" href="/assets/driver/icon-180.png">
<link rel="icon" href="/assets/driver/icon-192.png">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Mukta:wght@500;600;700;800&family=Mukta+Mahee:wght@500;600;700;800&display=swap">
<link rel="stylesheet" href="<?= Asset::url('assets/driver/app.css') ?>">
</head>
<body data-token="<?= $e($token) ?>" data-name="<?= $e($driver->name) ?>" data-lang="<?= $e($driver->lang) ?>" data-push="<?= $e($pushKey ?? '') ?>" data-sw="<?= Asset::url('driver-sw.js') ?>">
<main id="app"></main>
<div id="say" class="sr" aria-live="polite"></div>
<noscript><p style="padding:40px 24px;font:700 22px sans-serif;text-align:center">ਇਹ ਫ਼ੋਨ ਇਸ ਨੂੰ ਨਹੀਂ ਖੋਲ੍ਹ ਸਕਦਾ। / यह फोन इसे नहीं खोल सकता। / This phone can't open the app.</p></noscript>
<script src="<?= Asset::url('assets/driver/app.js') ?>"></script>
</body>
</html>
