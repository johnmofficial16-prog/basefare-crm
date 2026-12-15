<?php
/**
 * All cab bills.
 *
 * @var array $list
 * @var array $f        kind, status, month
 * @var array $unpaid   CabService::unpaid()
 * @var array $company
 */
use App\Services\CabService;

$title  = 'Office Cab';
$action = '<a href="/cabs/invoices/new" class="cab-btn go"><span class="material-symbols-outlined">receipt_long</span> Make invoice</a>';
require __DIR__ . '/_top.php';
$any = $f['kind'] !== '' || $f['status'] !== '' || $f['month'] !== '';
$box = function (string $label, array $u, string $one, string $many): void { ?>
    <div class="cab-card p-5"><p class="cab-muted"><?= $label ?></p><p class="text-3xl font-bold mt-1"><?= CabService::inr($u['total']) ?></p><p class="cab-muted mt-1" style="font-size:14px"><?= $u['n'] ? $u['n'] . ' unpaid ' . ($u['n'] === 1 ? $one : $many) : 'Nothing unpaid' ?></p></div>
<?php }; ?>
  <div class="cab-two mb-6" style="max-width:820px">
    <?php $box('To pay cab owners', $unpaid['owner'], 'bill', 'bills'); $box('To collect from staff', $unpaid['staff'], 'invoice', 'invoices'); ?>
  </div>

  <form method="get" action="/cabs/invoices" class="flex gap-3 flex-wrap items-center mb-4" data-auto>
    <select name="kind" class="cab-in" style="width:auto" aria-label="Type">
      <option value="">All types</option>
      <option value="owner"<?= $f['kind'] === 'owner' ? ' selected' : '' ?>>Cab owner bills</option>
      <option value="staff"<?= $f['kind'] === 'staff' ? ' selected' : '' ?>>Staff invoices</option>
    </select>
    <select name="status" class="cab-in" style="width:auto" aria-label="Status">
      <option value="">Any status</option>
      <?php foreach (['unpaid' => 'Unpaid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'] as $k => $t): ?><option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
    </select>
    <input type="month" name="month" class="cab-in" style="width:auto" value="<?= $h($f['month']) ?>" max="<?= date('Y-m') ?>" aria-label="Month">
    <?php if ($any): ?><a href="/cabs/invoices" class="cab-link">Clear</a><?php endif; ?>
    <button type="button" class="cab-link" style="margin-left:auto" data-open="cab-company">Company details on bills</button>
  </form>

  <?php if (!$list): ?>
  <div class="cab-card cab-empty"><span class="material-symbols-outlined">receipt_long</span><h2><?= $any ? 'No bills match' : 'No bills yet' ?></h2><p><?= $any ? 'Try another month or status.' : 'Mark the days the cab came, then make a bill for the cab owner or an invoice for each staff member.' ?></p></div>
  <?php else: ?>
  <div class="cab-card cab-scroll">
    <table class="cab-table">
      <thead><tr><th scope="col">Number</th><th scope="col">For</th><th scope="col">Dates</th><th scope="col" class="r">Days</th><th scope="col" class="r">Amount</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php foreach ($list as $i): ?>
        <tr class="link<?= $i->status === 'cancelled' ? ' void' : '' ?>" data-href="/cabs/invoices/<?= (int) $i->id ?>">
          <td style="white-space:nowrap"><a class="main" href="/cabs/invoices/<?= (int) $i->id ?>"><?= $h($i->invoice_no) ?></a></td>
          <td><?= $h($i->party_name) ?><div class="cab-muted" style="font-size:14px"><?= $i->kind === 'owner' ? 'Cab owner' : 'Staff' ?></div></td>
          <td style="white-space:nowrap"><?= $h(CabService::periodLabel($i->period_start, $i->period_end)) ?></td>
          <td class="r"><?= CabService::dayCount($i->days) ?></td>
          <td class="r" style="font-weight:600"><?= CabService::inr($i->total) ?></td>
          <td style="white-space:nowrap"><span class="cab-chip <?= $h($i->status) ?>"><?= ucfirst($h($i->status)) ?></span><?php if ($i->paid_on): ?><span class="cab-muted" style="font-size:14px"> <?= CabService::nice($i->paid_on, 'j M') ?></span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (count($list) === 500): ?><p class="cab-muted mt-3" style="font-size:14px">Showing the latest 500. Pick a month to see older ones.</p><?php endif; ?>
  <?php endif; ?>

  <dialog class="cab-dialog" id="cab-company">
    <form method="post" action="/cabs/company" class="cab-form">
      <div><h2>Company details on bills</h2><p class="cab-muted">Used on new bills. Saved bills don't change.</p></div>
      <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
      <div class="cab-f"><label for="co-name">Company name</label><input id="co-name" name="name" class="cab-in" maxlength="120" value="<?= $h($company['name']) ?>" required></div>
      <div class="cab-f"><label for="co-address">Address</label><textarea id="co-address" name="address" class="cab-in" maxlength="255"><?= $h($company['address']) ?></textarea></div>
      <div class="cab-f"><label for="co-extra">CIN, GST or PAN <span class="opt">(optional)</span></label><input id="co-extra" name="extra" class="cab-in" maxlength="120" value="<?= $h($company['extra']) ?>"></div>
      <div class="cab-f"><label for="co-phone">Phone or email <span class="opt">(optional)</span></label><input id="co-phone" name="phone" class="cab-in" maxlength="60" value="<?= $h($company['phone']) ?>"></div>
      <div class="act" style="margin-top:4px"><button type="button" class="cab-btn" data-close>Close</button><button class="cab-btn go">Save details</button></div>
    </form>
  </dialog>
</main>
</body>
</html>
