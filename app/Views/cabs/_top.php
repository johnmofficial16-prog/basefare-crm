<?php
/**
 * Top of every Office Cab page: head, sidebar, title, tabs, saved/error message.
 * Loop variables start with $__t: this file shares its variables with the page that includes it.
 *
 * @var string      $title   page title
 * @var string      $tab     days | cabs | users | vendor | invoices
 * @var string      $csrf
 * @var array|null  $flash   ['ok' => ?string, 'bad' => ?string]
 * @var string|null $sub     line under the title
 * @var string|null $action  HTML for the button on the right (already escaped)
 */
$activePage = 'cabs';
$h = fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$sub ??= 'Which days the cab ran, who drives it, and the bills.';
$action ??= '';
$css ??= [];
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title><?= $h($title) ?> - Base Fare CRM</title>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
<script src="<?= \App\Services\Asset::url('assets/js/error-beacon.js') ?>"></script>
<script src="/assets/js/tailwind.js"></script>
<script src="<?= \App\Services\Asset::url('assets/js/buddy-widget.js') ?>" defer></script>
<script>
tailwind.config={darkMode:"class",theme:{extend:{colors:{primary:"#163274","primary-container":"#314a8d",background:"#f8f9fa",surface:"#f8f9fa","on-surface":"#191c1d","on-surface-variant":"#434653"},fontFamily:{headline:["Manrope"],body:["Inter"]}}}}
</script>
<link href="<?= \App\Services\Asset::url('assets/css/cab.css') ?>" rel="stylesheet"/>
<?php foreach ($css as $__tCss): ?><link href="<?= \App\Services\Asset::url($__tCss) ?>" rel="stylesheet"/>
<?php endforeach; ?>
<script src="<?= \App\Services\Asset::url('assets/js/cab.js') ?>" defer></script>
</head>
<body class="bg-background font-body text-on-surface antialiased min-h-screen" data-csrf="<?= $h($csrf) ?>">

<?php require __DIR__ . '/../layout/sidebar.php'; ?>

<main class="cab-main">
  <a href="<?= ($_SESSION['role'] ?? '') === 'admin' ? '/admin/mobile' : '/dashboard' ?>" class="cab-link cab-menu-link"><span class="material-symbols-outlined" style="font-size:20px">arrow_back</span> CRM home</a>
  <div class="cab-head">
    <div>
      <h1 class="font-headline font-extrabold text-primary"><?= $h($title) ?></h1>
      <p class="cab-sub"><?= $h($sub) ?></p>
    </div>
    <?= $action ?>
  </div>
  <nav class="cab-tabs" aria-label="Office Cab">
    <?php foreach (['days' => ['/cabs', 'Cab record'], 'cabs' => ['/cabs/list', 'Cabs &amp; drivers'], 'users' => ['/cabs/users', 'Cab users'], 'vendor' => ['/cabs/vendor', 'Vendor'], 'invoices' => ['/cabs/invoices', 'Invoices']] as $__tKey => [$__tHref, $__tLabel]): ?>
    <a href="<?= $__tHref ?>"<?= $tab === $__tKey ? ' aria-current="page"' : '' ?>><?= $__tLabel ?></a>
    <?php endforeach; ?>
  </nav>
  <?php foreach (['ok' => 'check_circle', 'bad' => 'error'] as $__tKey => $__tIcon): if (!empty($flash[$__tKey])): ?>
  <div class="cab-msg <?= $__tKey ?>" role="<?= $__tKey === 'bad' ? 'alert' : 'status' ?>"><span class="material-symbols-outlined"><?= $__tIcon ?></span><span><?= $h($flash[$__tKey]) ?></span></div>
  <?php endif; endforeach; ?>
