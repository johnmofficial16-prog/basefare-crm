<?php
/**
 * Cab users: the people who ride, and the cabs.
 *
 * @var array $users  id => cab user
 * @var array $terms  id => their rates, oldest first
 * @var array $cabs   id => cab
 */
use App\Services\CabService;

$today = date('Y-m-d');
$now = $past = [];
foreach ($users as $id => $u) {
    if ($u->ends_on !== null && $u->ends_on < $today) $past[$id] = $u; else $now[$id] = $u;
}
$title  = 'Office Cab';
$action = '<div class="flex gap-2 flex-wrap"><a href="/cabs/cab/new" class="cab-btn"><span class="material-symbols-outlined">add</span> Add a cab</a>'
        . ($cabs ? '<a href="/cabs/users/new" class="cab-btn go"><span class="material-symbols-outlined">person_add</span> Add a person</a>' : '') . '</div>';
require __DIR__ . '/_top.php';
$riders = [];
foreach ($now as $id => $u) {
    $t = end($terms[$id]);
    if ($t) $riders[(int) $t->cab_id] = ($riders[(int) $t->cab_id] ?? 0) + 1;
}
$table = function (array $people) use ($terms, $cabs, $h, $today) { ?>
  <div class="cab-card cab-scroll">
    <table class="cab-table">
      <thead><tr><th scope="col">Name</th><th scope="col">Pick-up point</th><th scope="col">Cab</th><th scope="col" class="r">Cab owner gets</th><th scope="col" class="r">Staff pays</th><th scope="col">Using the cab</th></tr></thead>
      <tbody>
      <?php foreach ($people as $id => $u): $t = CabService::termOn($terms[$id], min($today, $u->ends_on ?? $today)); $later = end($terms[$id]); ?>
        <tr class="link" data-href="/cabs/users/<?= $id ?>">
          <td><a class="main" href="/cabs/users/<?= $id ?>"><?= $h($u->name) ?></a><?php if ($u->phone !== ''): ?><div class="cab-muted" style="font-size:14px"><?= $h($u->phone) ?></div><?php endif; ?></td>
          <td><?= $u->area !== '' ? $h($u->area) : '<span class="cab-muted">Not set</span>' ?></td>
          <td><?= $h(CabService::cabLabel($t ? ($cabs[(int) $t->cab_id] ?? null) : null)) ?></td>
          <td class="r"><?= CabService::inr($t->rate ?? 0) ?> a day<?php if ($t && $later && $later->id !== $t->id): ?><div class="cab-muted" style="font-size:13px"><?= CabService::inr($later->rate) ?> from <?= CabService::nice($later->from_date, 'j M') ?></div><?php endif; ?></td>
          <td class="r"><?= CabService::inr($t->staff_rate ?? 0) ?> a day</td>
          <td style="white-space:nowrap">Since <?= CabService::nice($u->starts_on, 'j M Y') ?><?php if ($u->ends_on !== null): ?><div class="cab-muted" style="font-size:14px">Last day <?= CabService::nice($u->ends_on, 'j M Y') ?></div><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php }; ?>

  <h2 class="text-xl font-bold mb-3">People using the cab<?= $now ? ' (' . count($now) . ')' : '' ?></h2>
  <?php if ($now): $table($now); else: ?>
  <div class="cab-card cab-empty"><span class="material-symbols-outlined">group_add</span><h2>Nobody on the list yet</h2><p><?= $cabs ? 'Add each person who uses the office cab, with their daily rate.' : 'Add the cab first, then the people who use it.' ?></p>
    <a href="<?= $cabs ? '/cabs/users/new' : '/cabs/cab/new' ?>" class="cab-btn go"><?= $cabs ? 'Add a person' : 'Add the cab' ?></a></div>
  <?php endif; ?>

  <?php if ($cabs): ?>
  <h2 class="text-xl font-bold mt-9 mb-3">Cabs</h2>
  <div class="cab-card cab-scroll">
    <table class="cab-table">
      <thead><tr><th scope="col">Cab owner</th><th scope="col">Cab number</th><th scope="col">Driver</th><th scope="col">Phone</th><th scope="col" class="r">People</th></tr></thead>
      <tbody>
      <?php foreach ($cabs as $id => $c): ?>
        <tr class="link" data-href="/cabs/cab/<?= $id ?>">
          <td><a class="main" href="/cabs/cab/<?= $id ?>"><?= $h($c->owner_name) ?></a><?php if (!$c->active): ?> <span class="cab-chip">Not in use</span><?php endif; ?></td>
          <td style="white-space:nowrap"><?= $h($c->vehicle_no) ?: '<span class="cab-muted">Not set</span>' ?></td><td><?= $h($c->driver_name) ?: '<span class="cab-muted">Not set</span>' ?></td>
          <td style="white-space:nowrap"><?= $h($c->phone) ?: '<span class="cab-muted">Not set</span>' ?></td><td class="r"><?= $riders[$id] ?? 0 ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($past): ?>
  <h2 class="text-xl font-bold mt-9 mb-3">No longer using the cab (<?= count($past) ?>)</h2>
  <?php $table($past); endif; ?>
</main>
</body>
</html>
