<?php
/**
 * One day: big buttons for each person.
 *
 * @var string $day
 * @var array  $reg    CabService::register($day, $day)
 * @var array  $strip  CabService::register() for the ten days shown along the top
 */
use App\Services\CabService;

$today  = date('Y-m-d');
$rows   = $reg['rows'];
$open   = array_filter($rows, fn($r) => $r['cells'][$day]['open']);
$marked = array_filter($open, fn($r) => $r['cells'][$day]['status'] !== null);
$same   = fn(string $s): bool => $open && count(array_filter($open, fn($r) => $r['cells'][$day]['status'] === $s)) === count($open);
$label  = ($day === $today ? 'Today, ' : ($day === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday, ' : '')) . CabService::nice($day, 'l j F');
$title  = 'Office Cab';
$action = '<a href="/cabs?month=' . substr($day, 0, 7) . '" class="cab-btn"><span class="material-symbols-outlined">calendar_month</span> Back to month</a>';
require __DIR__ . '/_top.php';
$form = function (string $status, bool $over, string $text, string $cls, string $icon, ?string $ask = null) use ($h, $csrf, $day): string {
    return '<form method="post" action="/cabs/mark-all"' . ($ask ? ' data-ask="' . $h($ask) . '"' : '') . '><input type="hidden" name="csrf_token" value="' . $h($csrf) . '"><input type="hidden" name="day" value="' . $day . '">'
        . '<input type="hidden" name="status" value="' . $status . '">' . ($over ? '<input type="hidden" name="overwrite" value="1">' : '')
        . '<button class="cab-btn ' . $cls . '"><span class="material-symbols-outlined">' . $icon . '</span> ' . $text . '</button></form>';
};
?>
  <nav class="cab-strip" aria-label="Pick a day">
    <?php foreach ($strip['days'] as $d):
        $on = array_filter($strip['rows'], fn($r) => $r['cells'][$d]['rides']);
        $filled = array_filter($on, fn($r) => $r['cells'][$d]['status'] !== null);
        $n = $strip['came'][$d];
        $text = !$on ? 'No users' : (!$filled ? 'Not marked' : ($n ? $n . ' rode' : 'No cab'));
    ?>
    <a href="/cabs/day/<?= $d ?>"<?= $d === $day ? ' aria-current="date"' : '' ?>><small><?= CabService::nice($d, 'D') ?></small><b><?= CabService::nice($d, 'j') ?></b><small><?= $text ?></small></a>
    <?php endforeach; ?>
  </nav>

  <div class="cab-bar">
    <div class="flex items-center gap-3 flex-wrap">
      <h2 style="text-align:left"><?= $h($label) ?></h2>
      <input type="date" class="cab-in" style="width:auto;min-height:42px" value="<?= $day ?>" max="<?= $today ?>" aria-label="Go to another day" data-go-day>
    </div>
    <?php if ($open): ?>
    <div class="flex gap-2 flex-wrap">
      <?php if (!$same('none')) echo $form('none', true, $day === $today ? 'No cab today' : 'No cab that day', '', 'event_busy', $marked ? 'This changes everyone to "Didn\'t come" for ' . CabService::nice($day, 'j F') . ', including the ' . count($marked) . ' already marked.' : null); ?>
      <?php if (!$marked || $same('none')) echo $form('both', true, 'Came for everyone', 'go', 'done_all');
            elseif (count($marked) < count($open)) echo $form('both', false, 'Mark the rest: both ways', 'go', 'done_all'); ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if (!$rows): ?>
  <div class="cab-card cab-empty"><span class="material-symbols-outlined">group_off</span><h2>Nobody was using the cab on this day</h2><p>Add people, or change their first day, on the Cab users tab.</p><a href="/cabs/users" class="cab-btn">Open cab users</a></div>
  <?php else: ?>
  <div class="cab-card" id="cab-day" data-day="<?= $day ?>">
    <?php foreach ($rows as $id => $r): $c = $r['cells'][$day]; ?>
    <div class="cab-row" data-user="<?= $id ?>">
      <div class="cab-person">
        <span class="cab-face" aria-hidden="true"><?= $h(mb_strtoupper(mb_substr($r['user']->name, 0, 1))) ?></span>
        <div class="min-w-0"><b><?= $h($r['user']->name) ?></b><small><?= $h(implode(' · ', array_filter([$r['user']->area, $r['term'] ? CabService::inr($r['term']->rate) . ' a day' : '']))) ?></small></div>
      </div>
      <div class="note">
        <?php if ($c['lock']): ?>
        <a href="/cabs/invoices/<?= $c['lock_id'] ?>" class="cab-link"><span class="material-symbols-outlined" style="font-size:18px;vertical-align:-4px">lock</span> Billed on <?= $h($c['lock']) ?></a>
        <?php else: ?>
        <input class="cab-in" style="min-height:42px;font-size:15px" maxlength="200" placeholder="Note (optional)" value="<?= $h($c['note']) ?>" data-was="<?= $h($c['note']) ?>" aria-label="Note for <?= $h($r['user']->name) ?>"<?= $c['status'] === null ? ' disabled title="Mark the day first"' : '' ?>>
        <?php endif; ?>
      </div>
      <div class="cab-seg" role="group" aria-label="<?= $h($r['user']->name) ?>">
        <?php foreach (CabService::STATUSES as $s => [$text]): ?>
        <button type="button" data-v="<?= $s ?>" aria-pressed="<?= $c['status'] === $s ? 'true' : 'false' ?>"<?= $c['open'] ? '' : ' disabled' ?>><?= $h($text) ?></button>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="cab-muted mt-3" style="font-size:14px">Saves as you click. Click the same button again to clear it.</p>
  <?php endif; ?>
</main>
</body>
</html>
