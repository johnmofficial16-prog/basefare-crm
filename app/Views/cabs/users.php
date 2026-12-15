<?php
/**
 * Cab users: the people who ride. No money here, the cab is paid per day.
 *
 * @var array $users  id => cab user
 * @var array $cabs   id => cab
 */
use App\Services\CabService;

$today = date('Y-m-d');
$now = $past = [];
foreach ($users as $id => $u) {
    if ($u->ends_on !== null && $u->ends_on < $today) $past[$id] = $u; else $now[$id] = $u;
}
$title  = 'Office Cab';
$action = $cabs ? '<a href="/cabs/users/new" class="cab-btn go"><span class="material-symbols-outlined">person_add</span> Add a person</a>' : '';
require __DIR__ . '/_top.php';
$table = function (array $people) use ($cabs, $h) { ?>
  <div class="cab-card cab-scroll">
    <table class="cab-table">
      <thead><tr><th scope="col">Name</th><th scope="col">Pick-up point</th><th scope="col">Phone</th><th scope="col">Cab</th></tr></thead>
      <tbody>
      <?php foreach ($people as $id => $u): ?>
        <tr class="link" data-href="/cabs/users/<?= $id ?>">
          <td><a class="main" href="/cabs/users/<?= $id ?>"><?= $h($u->name) ?></a><?php if ($u->ends_on !== null): ?><div class="cab-muted" style="font-size:14px">Last day <?= CabService::nice($u->ends_on, 'j M Y') ?></div><?php endif; ?></td>
          <td><?= $u->area !== '' ? $h($u->area) : '<span class="cab-muted">Not set</span>' ?></td>
          <td style="white-space:nowrap"><?= $u->phone !== '' ? $h($u->phone) : '<span class="cab-muted">Not set</span>' ?></td>
          <td><?= isset($cabs[(int) $u->cab_id]) ? $h(CabService::cabLabel($cabs[(int) $u->cab_id])) : '<span class="cab-muted">Not set</span>' ?></td>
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
  <?php $table($past); endif; ?>
</main>
</body>
</html>
