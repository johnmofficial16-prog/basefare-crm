<?php
/**
 * Staff: the people who ride. No money here, the cab is paid per day.
 *
 * @var array $users  id => cab user
 * @var array $cabs   id => cab
 * @var array|null $logins  cab user id => sign-in for the cab app; null until the vendor update has run
 * @var array $vendors  id => name
 */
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
$app = function (int $id, object $u) use ($logins, $vendors, $cabs, $hid, $h): void {
    $small = 'style="margin-top:4px;font-size:14px"';
    if ($u->vendor_state === 'ask') {
        $v = $h($vendors[(int) ($cabs[(int) $u->cab_id]->vendor_id ?? 0)] ?? 'The vendor');
        echo '<span class="cab-chip unpaid">' . $v . ' must say yes</span><form method="post" action="/cabs/users/' . $id . '/ok" data-ask="Did ' . $v . ' say yes to ' . $h($u->name) . ' on the phone?" ' . $small . '>' . $hid . '<button class="cab-link">They said yes on the phone</button></form>';
        return;
    }
    if ($u->vendor_state !== 'ok') { echo '<span class="cab-chip unpaid">' . ($u->vendor_state === 'charge' ? 'New charge: you decide' : 'No seat: you decide') . '</span><div ' . $small . '><a class="cab-link" href="/cabs/vendor">Open</a></div>'; return; }
    if (CabLogin::phoneKey($u->phone) === null) { echo '<a class="cab-link" href="/cabs/users/' . $id . '">Add a mobile number</a>'; return; }
    $l    = $logins[$id] ?? null;
    $in   = $l && $l->pin_hash !== null;
    $link = CabLogin::link($l);
    if ($in || $link) echo '<span class="cab-chip' . ($in ? ' on">Uses the app' : ' unpaid">Not opened yet') . '</span>';
    echo '<form method="post" target="_blank" action="/cabs/users/' . $id . '/send"' . ($in ? ' data-ask="Did ' . $h($u->name) . ' lose the phone or forget the PIN? The old sign-in stops, and WhatsApp opens with a new link."' : '') . ($in || $link ? ' ' . $small : '') . '>' . $hid . ($in ? '<input type="hidden" name="new" value="1"><button class="cab-link">New link</button>'
        : ($link ? '<button class="cab-link">Send again</button>' : '<button class="cab-btn go" style="min-height:40px"><span class="material-symbols-outlined">send</span> Send on WhatsApp</button>')) . '</form>';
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
          <td data-l="Phone" style="white-space:nowrap"><?= $u->phone !== '' ? $h($u->phone) : '<span class="cab-muted">Not set</span>' ?><?= ($u->phone2 ?? '') !== '' ? '<div>' . $h($u->phone2) . '</div>' : '' ?></td>
          <td data-l="Cab"><?= isset($cabs[(int) $u->cab_id]) ? $h(CabService::cabLabel($cabs[(int) $u->cab_id])) : '<span class="cab-muted">Not set</span>' ?></td>
          <?php if ($logins !== null && !$old): ?><td data-l="Cab app"><?php $app((int) $id, $u); ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php }; ?>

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
