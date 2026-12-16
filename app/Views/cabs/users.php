<?php
/**
 * Cab users: the people who ride. No money here, the cab is paid per day.
 *
 * @var array $users  id => cab user
 * @var array $cabs   id => cab
 * @var array|null $logins  cab user id => sign-in for the cab app; null until the vendor update has run
 */
use App\Controllers\CabVendorController;
use App\Services\CabLogin;
use App\Services\CabService;

$today = date('Y-m-d');
$now = $past = [];
foreach ($users as $id => $u) {
    if ($u->ends_on !== null && $u->ends_on < $today) $past[$id] = $u; else $now[$id] = $u;
}
$title  = 'Office Cab';
$action = $cabs ? '<a href="/cabs/users/new" class="cab-btn go"><span class="material-symbols-outlined">person_add</span> Add a person</a>' : '';
require __DIR__ . '/_top.php';
$hid  = '<input type="hidden" name="csrf_token" value="' . $h($csrf) . '">';
/** Where one person stands with the cab app, and the one thing to do next. */
$app = function (int $id, object $u) use ($logins, $hid, $h): void {
    $ask = ['ask' => 'Waiting for the vendor', 'charge' => 'New charge waits for you', 'no' => 'Vendor says no seat'][$u->vendor_state] ?? null;
    if ($ask !== null) { echo '<span class="cab-chip unpaid">' . $ask . '</span>' . ($u->vendor_state === 'ask' ? '<form method="post" action="/cabs/users/' . $id . '/ok" data-ask="Only do this if you have agreed it with the vendor." style="margin-top:4px">' . $hid . '<button class="cab-link" style="font-size:14px">Put on the cab now</button></form>' : '<div style="margin-top:4px;font-size:14px"><a class="cab-link" href="/cabs/vendor">Open</a></div>'); return; }
    $l = $logins[$id] ?? null;
    $link = CabLogin::link($l);
    if ($link) { echo '<a class="cab-btn go" style="min-height:40px" href="' . $h(CabVendorController::whatsApp($u->name, $u->phone, $link)) . '" target="_blank" rel="noopener noreferrer"><span class="material-symbols-outlined">send</span> Send on WhatsApp</a>'; return; }
    $in = $l && $l->pin_hash !== null;
    if ($in) echo '<span class="cab-chip on">Signed in</span>';
    if (CabLogin::phoneKey($u->phone) === null) { echo $in ? '' : '<span class="cab-muted">Add a mobile number</span>'; return; }
    echo '<form method="post" action="/cabs/users/' . $id . '/link"' . ($in ? ' data-ask="Make a new link for ' . $h($u->name) . '? They are signed out until they open it."' : '') . ' style="' . ($in ? 'margin-top:4px' : '') . '">' . $hid . '<button class="cab-link"' . ($in ? ' style="font-size:14px"' : '') . '>' . ($in ? 'New link' : 'Make a sign-in link') . '</button></form>';
};
$table = function (array $people, bool $old = false) use ($cabs, $h, $logins, $app) { ?>
  <div class="cab-card cab-scroll">
    <table class="cab-table stack">
      <thead><tr><th scope="col">Name</th><th scope="col">Pick-up point</th><th scope="col">Phone</th><th scope="col">Cab</th><?php if ($logins !== null && !$old): ?><th scope="col">Cab app</th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($people as $id => $u): ?>
        <tr class="link" data-href="/cabs/users/<?= $id ?>">
          <td><a class="main" href="/cabs/users/<?= $id ?>"><?= $h($u->name) ?></a><?php if ($u->ends_on !== null): ?><div class="cab-muted" style="font-size:14px">Last day <?= CabService::nice($u->ends_on, 'j M Y') ?></div><?php elseif ($u->starts_on > date('Y-m-d')): ?><div class="cab-muted" style="font-size:14px">From <?= CabService::nice($u->starts_on, 'j M Y') ?></div><?php endif; ?></td>
          <td data-l="Pick-up"><?= $u->area !== '' ? $h($u->area) : '<span class="cab-muted">Not set</span>' ?></td>
          <td data-l="Phone" style="white-space:nowrap"><?= $u->phone !== '' ? $h($u->phone) : '<span class="cab-muted">Not set</span>' ?></td>
          <td data-l="Cab"><?= isset($cabs[(int) $u->cab_id]) ? $h(CabService::cabLabel($cabs[(int) $u->cab_id])) : '<span class="cab-muted">Not set</span>' ?></td>
          <?php if ($logins !== null && !$old): ?><td data-l="Cab app"><?php $app((int) $id, $u); ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php }; ?>

  <?php if ($now && $logins !== null && array_filter($now, fn($u) => $u->vendor_state === 'ok' && CabLogin::phoneKey($u->phone) !== null && CabLogin::link($logins[(int) $u->id] ?? null) === null && (($logins[(int) $u->id] ?? null)?->pin_hash ?? null) === null)): ?>
  <form method="post" action="/cabs/users/logins" class="cab-card flex items-center justify-between gap-4 flex-wrap" style="padding:14px 20px;margin-bottom:16px"><?= $hid ?><span>In the cab app, staff see their cab, cancel, and get alerts from the vendor.</span><button class="cab-btn">Make links for everyone</button></form>
  <?php endif; ?>
  <?php if ($now): $table($now); ?>
  <p class="cab-muted mt-3" style="font-size:14px">If the driver says the cab ran but none of these people clocked in that day, the day waits for you to check.</p>
  <?php else: ?>
  <div class="cab-card cab-empty"><span class="material-symbols-outlined">group_add</span><h2>Nobody on the list yet</h2><p><?= $cabs ? 'Add the people who ride in the office cab.' : 'Add the cab first, then the people who use it.' ?></p>
    <a href="<?= $cabs ? '/cabs/users/new' : '/cabs/cab/new' ?>" class="cab-btn go"><?= $cabs ? 'Add a person' : 'Add the cab' ?></a></div>
  <?php endif; ?>

  <?php if ($past): ?>
  <h2 class="text-xl font-bold mt-9 mb-3">No longer using the cab (<?= count($past) ?>)</h2>
  <?php $table($past, true); endif; ?>
</main>
</body>
</html>
