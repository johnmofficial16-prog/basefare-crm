<?php
/**
 * Month register: everyone in one table, one box per day.
 *
 * @var array  $reg    CabService::register()
 * @var string $start  first of the month
 * @var string $end    last of the month
 * @var bool   $hasCabs, $hasUsers
 */
use App\Services\CabService;

$ICON  = ['both' => '✓', 'pickup' => '↑', 'drop' => '↓', 'none' => '–'];
$today = date('Y-m-d');
$prev  = (new DateTimeImmutable($start))->modify('-1 month')->format('Y-m');
$next  = (new DateTimeImmutable($start))->modify('+1 month')->format('Y-m');
$month = substr($start, 0, 7);
$many  = count(array_filter($reg['cabs'], fn($c) => $c->active)) > 1;
$title = 'Office Cab';
$action = $reg['rows'] ? '<a href="/cabs/invoices/new?month=' . $month . '" class="cab-btn go"><span class="material-symbols-outlined">receipt_long</span> Make invoice</a>' : '';
require __DIR__ . '/_top.php';
?>
<?php if (!$hasUsers): ?>
  <div class="cab-card cab-empty">
    <span class="material-symbols-outlined">airport_shuttle</span>
    <h2><?= $hasCabs ? 'Add the people who use the cab' : 'Start by adding the cab' ?></h2>
    <p><?= $hasCabs ? 'Add each person with their daily rate. Then you can mark the days the cab came.' : 'Add the cab owner and number first, then the people who use it. After that you mark the days it came, and the bill works itself out.' ?></p>
    <a href="<?= $hasCabs ? '/cabs/users/new' : '/cabs/cab/new' ?>" class="cab-btn go"><span class="material-symbols-outlined">add</span> <?= $hasCabs ? 'Add a person' : 'Add the cab' ?></a>
  </div>
<?php else: ?>
  <div class="cab-bar">
    <div class="flex items-center gap-2">
      <a class="cab-btn icon" href="/cabs?month=<?= $prev ?>" aria-label="Previous month"><span class="material-symbols-outlined">chevron_left</span></a>
      <h2><?= $h(CabService::nice($start, 'F Y')) ?></h2>
      <?php if ($next <= date('Y-m')): ?>
      <a class="cab-btn icon" href="/cabs?month=<?= $next ?>" aria-label="Next month"><span class="material-symbols-outlined">chevron_right</span></a>
      <?php endif; ?>
      <a class="cab-btn" href="/cabs/day/<?= $today ?>"><span class="material-symbols-outlined">today</span> Mark today</a>
    </div>
    <div class="cab-key" aria-hidden="true">
      <?php foreach (CabService::STATUSES as $s => [$label]): ?><span><i class="cab-cell" data-s="<?= $s ?>" style="font-style:normal"><?= $ICON[$s] ?></i> <?= $h($label) ?></span><?php endforeach; ?>
    </div>
  </div>

  <?php if (!$reg['rows']): ?>
  <div class="cab-card cab-empty"><span class="material-symbols-outlined">event_busy</span><h2>Nobody was using the cab in <?= $h(CabService::nice($start, 'F')) ?></h2><p>If someone was, change their first day on the Cab users tab.</p><a href="/cabs/users" class="cab-btn">Open cab users</a></div>
  <?php else: ?>
  <div class="cab-card cab-scroll" id="cab-register" data-month="<?= $month ?>">
    <table class="cab-reg">
      <thead><tr>
        <th class="who" scope="col" style="font-size:14px">Cab user</th>
        <?php foreach ($reg['days'] as $d): $lab = '<i>' . CabService::nice($d, 'D')[0] . '</i>' . CabService::nice($d, 'j'); ?>
        <th scope="col" class="<?= $d === $today ? 'now' : '' ?>"><?php if ($d <= $today): ?><a href="/cabs/day/<?= $d ?>" title="Open <?= $h(CabService::nice($d, 'l j F')) ?>"><?= $lab ?></a><?php else: ?><span style="line-height:1.35"><?= $lab ?></span><?php endif; ?></th>
        <?php endforeach; ?>
        <th scope="col" class="num">Days</th>
        <th scope="col" class="num"><?= $reg['differs'] ? 'Cab owner' : 'Amount' ?></th>
        <?php if ($reg['differs']): ?><th scope="col" class="num">Staff pays</th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($reg['rows'] as $id => $r): ?>
        <tr data-user="<?= $id ?>">
          <td class="who"><a href="/cabs/users/<?= $id ?>"><?= $h($r['user']->name) ?></a><small><?= $h(implode(' · ', array_filter([$r['user']->area, $many && $r['cab'] ? ($r['cab']->vehicle_no ?: $r['cab']->owner_name) : '']))) ?></small></td>
          <?php foreach ($r['cells'] as $d => $c): $s = $c['status'] ?? ''; ?>
          <td class="<?= $d === $today ? 'now' : '' ?>"><button type="button" class="cab-cell<?= $c['lock'] ? ' billed' : '' ?><?= $c['note'] !== '' ? ' noted' : '' ?><?= !$c['rides'] ? ' out' : '' ?>" data-d="<?= $d ?>" data-s="<?= $s ?>"
            <?= $c['lock'] ? 'data-lock="' . $h($c['lock']) . '" data-lock-id="' . $c['lock_id'] . '"' : '' ?><?= $c['note'] !== '' ? ' data-note="' . $h($c['note']) . '"' : '' ?>
            aria-label="<?= $h($r['user']->name . ', ' . CabService::nice($d, 'j F') . ': ' . ($s !== '' ? CabService::STATUSES[$s][0] : 'not marked') . ($c['lock'] ? ', billed' : '')) ?>"<?= $c['open'] || $c['lock'] ? '' : ' disabled' ?>><?= $ICON[$s] ?? '' ?></button></td>
          <?php endforeach; ?>
          <td class="num" data-t="days"><?= CabService::dayCount($r['days']) ?></td>
          <td class="num" data-t="owner"><?= CabService::inr($r['owner']) ?></td>
          <?php if ($reg['differs']): ?><td class="num" data-t="staff"><?= CabService::inr($r['staff']) ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr>
        <td class="who">People who rode</td>
        <?php foreach ($reg['days'] as $d): ?><td data-came="<?= $d ?>"><?= $reg['came'][$d] ?: '' ?></td><?php endforeach; ?>
        <td class="num" data-sum="days"><?= CabService::dayCount($reg['sum']['days']) ?></td>
        <td class="num" data-sum="owner"><?= CabService::inr($reg['sum']['owner']) ?></td>
        <?php if ($reg['differs']): ?><td class="num" data-sum="staff"><?= CabService::inr($reg['sum']['staff']) ?></td><?php endif; ?>
      </tr></tfoot>
    </table>
  </div>
  <p class="cab-muted mt-3" style="font-size:14px">Click a box to change it. Click a date to mark everyone for that day. Pick-up only and drop only count as half a day. An underlined box is already billed.</p>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
