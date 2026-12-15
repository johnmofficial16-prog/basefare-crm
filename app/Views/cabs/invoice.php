<?php
/**
 * One saved bill.
 *
 * @var object $inv  CabService::invoice(), ->data holds everything printed
 */
use App\Services\CabService;

$css    = ['assets/css/cab-doc.css'];
$title  = $inv->invoice_no;
$sub    = ($inv->kind === 'owner' ? "Cab owner's bill for " : 'Staff invoice for ') . $inv->party_name . ', ' . CabService::periodLabel($inv->period_start, $inv->period_end);
$file   = $inv->invoice_no . ' ' . trim((string) preg_replace('/[^\p{L}\p{N} ]+/u', '', $inv->party_name));
$action = '<div class="flex gap-2 flex-wrap"><button type="button" class="cab-btn" id="cab-pdf" data-name="' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '"><span class="material-symbols-outlined">download</span> Download PDF</button>'
        . '<button type="button" class="cab-btn go" id="cab-print-btn"><span class="material-symbols-outlined">print</span> Print</button></div>';
require __DIR__ . '/_top.php';
$paid = $inv->status === 'paid' ? CabService::nice($inv->paid_on, 'j M Y') . ($inv->paid_how !== '' ? ', ' . $inv->paid_how : '') : null;
$how  = $inv->paid_how === 'UPI' ? 'UPI' : mb_strtolower($inv->paid_how);
?>
<script src="/assets/js/html2pdf.bundle.min.js" defer></script>
  <div class="cab-make cab-bill">
    <div class="cab-paper"><?php $d = $inv->data; $no = $inv->invoice_no; $made = substr($inv->created_at, 0, 10); $status = $inv->status; require __DIR__ . '/_document.php'; ?></div>
    <aside class="cab-card p-6">
      <span class="cab-chip <?= $h($inv->status) ?>"><?= ucfirst($h($inv->status)) ?></span>
      <p class="text-3xl font-bold mt-3"><?= CabService::inr($inv->total) ?></p>
      <p class="cab-muted mt-1"><?= CabService::dayCount($inv->days) ?> cab <?= (float) $inv->days === 1.0 ? 'day' : 'days' ?></p>
      <?php if ($inv->status === 'paid'): ?>
      <p class="mt-4">Paid on <?= CabService::nice($inv->paid_on) ?><?= $how !== '' ? ' by ' . $h($how) : '' ?>.<?php if ($inv->paid_ref !== ''): ?><br><span class="cab-muted">Reference: <?= $h($inv->paid_ref) ?></span><?php endif; ?></p>
      <?php elseif ($inv->status === 'cancelled'): ?>
      <p class="mt-4"><span class="cab-muted">Why it was cancelled:</span><br><?= $h($inv->cancel_reason) ?></p>
      <?php endif; ?>
      <div class="grid gap-3 mt-6">
        <?php if ($inv->status === 'unpaid'): ?>
        <button type="button" class="cab-btn go" data-open="cab-pay"><span class="material-symbols-outlined">check</span> Mark as paid</button>
        <button type="button" class="cab-btn bad" data-open="cab-void">Cancel this bill</button>
        <?php elseif ($inv->status === 'paid'): ?>
        <form method="post" action="/cabs/invoices/<?= (int) $inv->id ?>/unpaid" data-ask="Change this bill back to unpaid? The payment date and reference are removed."><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="cab-btn" style="width:100%">Not paid after all</button></form>
        <?php endif; ?>
      </div>
      <p class="cab-muted mt-6" style="font-size:14px">Made by <?= $h($inv->creator ?? 'a former user') ?> on <?= CabService::nice(substr($inv->created_at, 0, 10)) ?>.</p>
    </aside>
  </div>

  <?php if ($inv->status === 'unpaid'): ?>
  <dialog class="cab-dialog" id="cab-pay"><form method="post" action="/cabs/invoices/<?= (int) $inv->id ?>/paid" class="cab-form">
    <div><h2>Mark as paid</h2><p class="cab-muted"><?= CabService::inr($inv->total) ?> <?= $inv->kind === 'owner' ? 'to' : 'from' ?> <?= $h($inv->party_name) ?></p></div>
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
    <div class="cab-two">
      <div class="cab-f"><label for="p-on">Paid on</label><input type="date" id="p-on" name="paid_on" class="cab-in" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
      <div class="cab-f"><label for="p-how">How</label><select id="p-how" name="paid_how" class="cab-in"><?php foreach (CabService::PAID_HOW as $x): ?><option><?= $h($x) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="cab-f"><label for="p-ref">Reference <span class="opt">(optional)</span></label><input id="p-ref" name="paid_ref" class="cab-in" maxlength="120" placeholder="UTR or receipt number"></div>
    <div class="act" style="margin-top:4px"><button type="button" class="cab-btn" data-close>Close</button><button class="cab-btn go">Mark as paid</button></div>
  </form></dialog>
  <dialog class="cab-dialog" id="cab-void"><form method="post" action="/cabs/invoices/<?= (int) $inv->id ?>/cancel" class="cab-form">
    <div><h2>Cancel this bill</h2><p class="cab-muted">The bill stays on record as cancelled. Its days can then be changed and billed again.</p></div>
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
    <div class="cab-f"><label for="v-why">Why?</label><input id="v-why" name="reason" class="cab-in" maxlength="255" required placeholder="Wrong rate for one person"></div>
    <div class="act" style="margin-top:4px"><button type="button" class="cab-btn" data-close>Keep the bill</button><button class="cab-btn bad">Cancel the bill</button></div>
  </form></dialog>
  <?php endif; ?>
</main>
</body>
</html>
