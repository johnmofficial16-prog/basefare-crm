<?php
/**
 * The cab bill itself: used for the live preview, the saved bill, printing and the PDF.
 * Everything comes from $d (kept with the bill), never from today's names or rates.
 *
 * Bills from before 16 Dec 2026 (no "v" in $d) were per person, some of them for staff. They still print as they did.
 *
 * @var array       $d       CabService::draft()
 * @var string|null $no      bill number, null while it isn't saved
 * @var string      $made    date on the bill
 * @var string      $status  draft | unpaid | paid | cancelled
 * @var string|null $paid    "15 Dec 2026, UPI"
 */
use App\Services\CabService;

$e     = fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$owner = $d['kind'] === 'owner';
$perDay = ($d['v'] ?? 1) >= 2;   // one price a day for the whole cab
$co    = $d['company'];
$pt    = $d['party'];
$logo  = '';
if (!$owner && str_starts_with($co['name'], 'Trio')) {
    $file = dirname(__DIR__, 3) . '/salary slip logo.jpeg';   // the Trio logo the salary slips use
    $logo = is_file($file) ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($file)) : '';
}
$days = CabService::dates($d['start'], $d['end']);
$MARK = ['both' => '✓', 'pickup' => 'P', 'drop' => 'D', 'none' => '–'];
$half = array_sum(array_column($d['lines'], 'half')) > 0;
$from = $owner
    ? [$pt['vehicle_no'] !== '' ? 'Cab ' . $pt['vehicle_no'] : '', $pt['driver_name'] !== '' && $pt['driver_name'] !== $pt['name'] ? 'Driver: ' . $pt['driver_name'] : '', $pt['phone'], $pt['address']]
    : [$co['address'], $co['extra'], $co['phone']];
$to   = $owner
    ? [$co['address']]
    : [$pt['area'] !== '' ? 'Pick-up: ' . $pt['area'] : '', $pt['phone'], $pt['cab'] !== '' ? 'Cab: ' . $pt['cab'] : ''];
?>
<div class="cabdoc" id="cab-doc" data-theme="light">
  <?php if ($status === 'cancelled'): ?><div class="void">CANCELLED</div><?php endif; ?>

  <div class="top">
    <div class="from">
      <?php if ($logo): ?><img src="<?= $logo ?>" alt=""><?php endif; ?>
      <div>
        <div class="name serif"><?= $e($owner ? $pt['name'] : $co['name']) ?></div>
        <?php foreach (array_filter($from) as $line): ?><p><?= $e($line) ?></p><?php endforeach; ?>
      </div>
    </div>
    <div class="kind">
      <div class="t serif"><?= $owner ? 'Cab bill' : 'Cab invoice' ?></div>
      <div class="n"><?= $no !== null ? 'No. <b>' . $e($no) . '</b>' : 'Number given when saved' ?></div>
      <div class="n" style="margin-top:1px">Date <b><?= $e(CabService::nice($made)) ?></b></div>
    </div>
  </div>

  <div class="meta">
    <div><p class="lab">Billed to</p><b><?= $e($owner ? $co['name'] : $pt['name']) ?></b><?php foreach (array_filter($to) as $line): ?><small><?= $e($line) ?></small><?php endforeach; ?></div>
    <div><p class="lab">For</p><b><?= $e(CabService::periodLabel($d['start'], $d['end'])) ?></b><small><?= $perDay ? CabService::dayCount($d['days']) . ($d['days'] == 1 ? ' day' : ' days') : ($owner ? count($d['grid']) . (count($d['grid']) === 1 ? ' person' : ' people') : CabService::dayCount($d['days']) . ($d['days'] == 1 ? ' day' : ' days')) ?></small></div>
    <div><p class="lab"><?= $status === 'paid' ? 'Paid' : 'To pay' ?></p><b class="big serif"><?= CabService::inr($d['total']) ?></b></div>
  </div>

  <table class="lines">
    <thead><tr><th><?= $owner && !$perDay ? 'Person' : 'Details' ?></th><th class="r">Full days</th><?php if ($half): ?><th class="r">Half days</th><?php endif; ?><th class="r">Total days</th><th class="r">Rate a day</th><th class="r">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($d['lines'] as $l): ?>
      <tr><td><?= $owner && !$perDay ? $e($l['name']) : 'Office cab' ?><?php if ($owner && !$perDay && $l['area'] !== ''): ?><small><?= $e($l['area']) ?></small><?php endif; ?></td><td class="r"><?= (int) $l['full'] ?></td><?php if ($half): ?><td class="r"><?= (int) $l['half'] ?></td><?php endif; ?><td class="r"><?= CabService::dayCount($l['days']) ?></td><td class="r"><?= CabService::inr($l['rate']) ?></td><td class="r"><?= CabService::inr($l['amount']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$d['lines']): ?>
      <tr><td colspan="<?= $half ? 6 : 5 ?>" style="color:#6b7280">No cab days marked for these dates.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>

  <div class="sum">
    <div class="words"><?php if ($d['total'] > 0): ?><span class="lab" style="display:block">Amount in words</span><?= $e(CabService::words($d['total'])) ?><?php endif; ?></div>
    <div class="box">
      <?php if ($d['extras']): ?>
      <div><span>Cab days</span><span><?= CabService::inr($d['subtotal']) ?></span></div>
      <?php foreach ($d['extras'] as $x): ?><div><span><?= $e($x['label']) ?></span><span><?= CabService::inr($x['amount']) ?></span></div><?php endforeach; ?>
      <?php endif; ?>
      <div class="tot serif"><span>Total</span><span><?= CabService::inr($d['total']) ?></span></div>
    </div>
  </div>

  <?php if ($perDay): $lead = (int) CabService::nice($d['start'], 'w'); ?>
  <div class="came">
  <h3>Day by day</h3>
  <div class="month">
    <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $w): ?><span><?= $w ?></span><?php endforeach; ?>
    <?php for ($i = 0; $i < $lead; $i++): ?><i></i><?php endfor; ?>
    <?php foreach ($days as $x): $m = $d['grid'][$x] ?? ''; ?><div class="<?= $e($m) ?>"><b><?= CabService::nice($x, 'j') ?></b><?= ['full' => 'Full day', 'half' => 'Half day', 'none' => 'No cab', 'off' => 'Day off', 'holiday' => 'Holiday'][$m] ?? '' ?></div><?php endforeach; ?>
  </div>
  </div>
  <?php elseif ($d['grid']): ?>
  <div class="came">
  <h3>Days the cab came</h3>
  <table class="grid">
    <colgroup><col style="width:122px"><?php foreach ($days as $x): ?><col><?php endforeach; ?></colgroup>
    <thead><tr><th class="w"></th><?php foreach ($days as $x): ?><th><i><?= CabService::nice($x, 'D')[0] ?></i><?= CabService::nice($x, 'j') ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($d['grid'] as $g): ?>
      <tr><td class="w"><?= $e($g['name']) ?></td><?php foreach ($days as $x): $m = $g['marks'][$x] ?? ''; ?><td><span class="mk <?= $m ?>"><?= $MARK[$m] ?? '' ?></span></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="key">✓ both ways &nbsp; P pick-up only (half day) &nbsp; D drop only (half day) &nbsp; – cab didn't come</p>
  </div>
  <?php endif; ?>

  <div class="foot">
    <div class="l">
      <?php if ($owner && $pt['pay_details'] !== ''): ?><p><span class="lab">Pay to</span><br><?= $e($pt['pay_details']) ?></p><?php endif; ?>
      <?php if ($d['notes'] !== ''): ?><p><span class="lab">Note</span><br><?= $e($d['notes']) ?></p><?php endif; ?>
    </div>
    <div class="sign"><?php if ($status === 'paid'): ?><div class="stamp">PAID<?php if ($paid): ?><small><?= $e($paid) ?></small><?php endif; ?></div><?php endif; ?>For <?= $e($owner ? $pt['name'] : $co['name']) ?></div>
  </div>
</div>
