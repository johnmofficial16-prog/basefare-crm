<?php
/**
 * Preview when making one invoice for everyone.
 *
 * @var array $ready    drafts that will be saved
 * @var array $skipped  ['name', 'why']
 */
use App\Services\CabService;
$e = fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="cab-card cab-scroll">
  <table class="cab-table">
    <thead><tr><th scope="col">Invoice for</th><th scope="col" class="r">Days</th><th scope="col" class="r">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($ready as $d): $gaps = $d['unmarked'] ? count(reset($d['unmarked'])) : 0; ?>
      <tr><td><b style="font-weight:600"><?= $e($d['party']['name']) ?></b><?php if ($gaps): ?><div class="cab-muted" style="font-size:14px"><?= $gaps ?> <?= $gaps === 1 ? 'day' : 'days' ?> not marked, counted as no cab</div><?php endif; ?></td><td class="r"><?= CabService::dayCount($d['days']) ?></td><td class="r"><?= CabService::inr($d['total']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$ready): ?>
      <tr><td colspan="3" class="cab-muted">Nobody has anything to pay for these dates.</td></tr>
    <?php else: ?>
      <tr><td><b>Total</b></td><td></td><td class="r"><b><?= CabService::inr(array_sum(array_column($ready, 'total'))) ?></b></td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>
<?php if ($skipped): ?>
<div class="cab-card mt-4 p-5"><p class="font-semibold mb-2">No invoice for these people</p>
  <?php foreach ($skipped as $s): ?><p class="py-1.5 cab-muted"><?php if (!str_starts_with($s['why'], $s['name'])): ?><b style="font-weight:600;color:rgb(var(--bf-on-surface))"><?= $e($s['name']) ?></b>: <?php endif; ?><?= $e($s['why']) ?></p><?php endforeach; ?>
</div>
<?php endif; ?>
