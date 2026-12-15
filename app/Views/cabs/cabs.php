<?php
/**
 * The cabs.
 *
 * @var array $rows  id => [cab, plan (rate and times now), drivers (active)]
 */
use App\Services\CabService;

$title  = 'Office Cab';
$action = '<a href="/cabs/cab/new" class="cab-btn go"><span class="material-symbols-outlined">add</span> Add a cab</a>';
require __DIR__ . '/_top.php';
$clock = fn(string $t): string => date('g:i a', strtotime("2000-01-01 {$t}"));
?>
<?php if (!$rows): ?>
  <div class="cab-card cab-empty"><span class="material-symbols-outlined">airport_shuttle</span><h2>No cabs yet</h2><p>Add the cab with its daily rate, times and driver.</p><a href="/cabs/cab/new" class="cab-btn go">Add the cab</a></div>
<?php else: ?>
  <div class="cab-card cab-scroll">
    <table class="cab-table">
      <thead><tr><th scope="col">Cab</th><th scope="col">Driver</th><th scope="col">Pick-up and drop</th><th scope="col" class="r">Rate</th><th scope="col">Driver's app</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $id => $r): $c = $r['cab']; $p = $r['plan']; $seen = array_filter(array_column($r['drivers'], 'last_seen_at')); ?>
        <tr class="link" data-href="/cabs/cab/<?= $id ?>">
          <td><a class="main" href="/cabs/cab/<?= $id ?>"><?= $h($c->owner_name) ?></a><?php if (!$c->active): ?> <span class="cab-chip">Not in use</span><?php endif; ?><div class="cab-muted" style="font-size:14px"><?= $h($c->vehicle_no) ?></div></td>
          <td><?= $r['drivers'] ? $h(implode(', ', array_column($r['drivers'], 'name'))) : '<span class="cab-muted">Not added</span>' ?></td>
          <td style="white-space:nowrap"><?php if ($p): ?><?= $clock($p->pick_time) ?>, <?= $clock($p->drop_time) ?><div class="cab-muted" style="font-size:14px">Drop the <?= $p->drop_next_day ? 'next day' : 'same day' ?></div><?php else: ?><span class="cab-muted">Not set</span><?php endif; ?></td>
          <td class="r"><?= $p ? CabService::inr($p->rate) . ' a day' : '<span class="cab-muted">Not set</span>' ?></td>
          <td style="white-space:nowrap"><?php if ($seen): ?><span class="cab-chip on">In use</span><div class="cab-muted" style="font-size:14px">Last opened <?= date('j M, g:i a', strtotime(max($seen))) ?></div><?php else: ?><span class="cab-chip<?= $r['drivers'] ? ' unpaid' : '' ?>"><?= $r['drivers'] ? 'Not opened yet' : 'No driver' ?></span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
</main>
</body>
</html>
