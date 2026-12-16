<?php
/**
 * The cab app for the vendor and the staff: an empty page that /assets/ride/app.js fills in.
 * No names or numbers here on purpose: the phone keeps this page to open it without internet.
 *
 * @var string|null $pushKey  needed to switch alerts on, null when they aren't available
 */
use App\Services\Asset;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Cab</title>
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self'; worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'none'; form-action 'none'">
<meta name="theme-color" content="#1f3f8f">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Cab">
<link rel="manifest" href="/ride/app.webmanifest">
<link rel="apple-touch-icon" href="/assets/ride/icon-180.png">
<link rel="icon" href="/assets/ride/icon-192.png">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Mukta:wght@500;600;700;800&family=Mukta+Mahee:wght@500;600;700;800&display=swap">
<link rel="stylesheet" href="<?= Asset::url('assets/ride/app.css') ?>">
</head>
<body data-push="<?= htmlspecialchars($pushKey ?? '', ENT_QUOTES) ?>" data-sw="<?= Asset::url('ride-sw.js') ?>">
<main id="app"></main>
<div id="say" class="sr" role="status"></div>
<noscript><p>This phone can't open the app. / यह फोन इसे नहीं खोल सकता। / ਇਹ ਫ਼ੋਨ ਇਸ ਨੂੰ ਨਹੀਂ ਖੋਲ੍ਹ ਸਕਦਾ।</p></noscript>
<script src="<?= Asset::url('assets/ride/app.js') ?>"></script>
</body>
</html>
