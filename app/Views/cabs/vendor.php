<?php
/**
 * The cab vendor: what waits for the office, sign-in, roster, invoices, papers, bank account and details.
 *
 * @var array       $all      id => vendor
 * @var object|null $v        the one shown, null when adding
 * @var array|null  $old      what was typed, after an error
 * @var string|null $error
 * @var array       $cabs     id => cab, in use
 * With a vendor also: $login, $charges, $refused, $files, $drivers, $months
 */
use App\Services\CabLogin;
use App\Services\CabService;
use App\Services\CabVendors;

$title = $v->name ?? 'Cab vendor';
$sub   = $v ? 'Their app, papers and invoices, and what needs your approval.' : 'The company that runs the cab. They get their own app for drivers, staff and invoices.';
$action = count($all) && $v ? '<a href="/cabs/vendor?v=new" class="cab-btn"><span class="material-symbols-outlined">add</span> Another vendor</a>' : '';
require __DIR__ . '/_top.php';
$hid  = '<input type="hidden" name="csrf_token" value="' . $h($csrf) . '">';
$at   = $v ? '/cabs/vendor/' . (int) $v->id : '';
$g    = fn(string $k): string => $h($old[$k] ?? ($v->{$k} ?? ''));
$kind = [];
foreach ($files ?? [] as $f) $kind[$f->kind . ':' . (int) $f->driver_id][] = $f;
$view = fn(?object $f, string $none): string => $f ? '<a class="cab-link" href="/cabs/file/' . (int) $f->id . '" target="_blank" rel="noopener">' . $h($f->name) . '</a>' : '<span class="cab-muted">' . $none . '</span>';
?>
  <?php if (count($all) > 1): ?>
  <nav class="cab-chips" aria-label="Vendors"><?php foreach ($all as $id => $x): ?><a href="/cabs/vendor?v=<?= $id ?>"<?= $v && (int) $v->id === $id ? ' aria-current="page"' : '' ?>><?= $h($x->name) ?><?= $x->active ? '' : ' (off)' ?></a><?php endforeach; ?></nav>
  <?php endif; ?>

  <div class="cab-stack">
  <?php if ($v): $bankNew = CabVendors::bank($v->bank_new_enc); $bank = CabVendors::bank($v->bank_enc); ?>

  <?php if ($charges || $refused || $v->bank_new_enc !== null): ?>
  <section class="cab-card cab-need" style="margin:0" id="needs">
    <h2>Needs you</h2>
    <?php foreach ($charges as $c): ?>
    <div class="r"><p><b><?= CabService::inr($c->rate_new) ?> a day instead of <?= CabService::inr($c->rate_now) ?></b><span>Asked to take <?= $h($c->name) ?><?= $c->area !== '' ? ' from ' . $h($c->area) : '' ?>. Cab <?= $h($c->vehicle_no ?: $c->owner_name) ?>.</span></p>
      <div class="act">
        <form method="post" action="/cabs/vendor/charge/<?= (int) $c->id ?>/no"><?= $hid ?><input type="hidden" name="v" value="<?= (int) $v->id ?>"><button class="cab-btn">Keep <?= CabService::inr($c->rate_now) ?></button></form>
        <form method="post" action="/cabs/vendor/charge/<?= (int) $c->id ?>/yes" class="flex gap-2 items-center flex-wrap" data-ask="Pay <?= CabService::inr($c->rate_new) ?> a day from the date you chose?"><?= $hid ?><input type="hidden" name="v" value="<?= (int) $v->id ?>">
          <label for="from-<?= (int) $c->id ?>">From</label><input type="date" id="from-<?= (int) $c->id ?>" name="from" class="cab-in" style="width:165px" required value="<?= max($c->starts_on, date('Y-m-d')) ?>"><button class="cab-btn go">Approve</button></form>
      </div></div>
    <?php endforeach; ?>
    <?php if ($v->bank_new_enc !== null): ?>
    <div class="r"><p><b>New bank account</b><span>Call <?= $h($v->contact_name ?: $v->name) ?> on <a class="cab-link" href="tel:<?= $h(preg_replace('/[^\d+]/', '', $v->phone)) ?>"><?= $h($v->phone) ?></a> and check the number before you approve it.</span>
      <?php foreach (['holder' => 'Name', 'account' => 'Account', 'ifsc' => 'IFSC', 'upi' => 'G-Pay or UPI'] as $k => $l): if (($bankNew[$k] ?? '') !== ''): ?><span style="display:block"><?= $l ?>: <b style="display:inline"><?= $h($bankNew[$k]) ?></b><?= ($bank[$k] ?? '') !== '' && $bank[$k] !== $bankNew[$k] ? ' (now ' . $h($bank[$k]) . ')' : '' ?></span><?php endif; endforeach; ?></p>
      <div class="act">
        <?php foreach (['no' => ['', "Don't approve"], 'yes' => [' go', 'Approve']] as $k => [$c, $l]): ?>
        <form method="post" action="<?= $at ?>/bank-<?= $k ?>"<?= $k === 'yes' ? ' data-ask="Did you call them and check this account? Payments will go to it from now on."' : '' ?>><?= $hid ?><input type="hidden" name="seen" value="<?= CabVendors::bankMark($v) ?>"><button class="cab-btn<?= $c ?>"><?= $l ?></button></form>
        <?php endforeach; ?>
      </div></div>
    <?php endif; ?>
    <?php foreach ($refused as $u): ?>
    <div class="r"><p><b>No seat for <?= $h($u->name) ?></b><span><?= $u->vendor_note !== '' ? '“' . $h($u->vendor_note) . '”' : 'The vendor gave no reason.' ?></span></p>
      <div class="act">
        <?php foreach (['ask' => 'Ask again', 'ok' => 'Put them on the cab'] as $k => $l): ?><form method="post" action="/cabs/users/<?= (int) $u->id ?>/<?= $k ?>"<?= $k === 'ok' ? ' data-ask="Only do this if you have agreed it with the vendor."' : '' ?>><?= $hid ?><input type="hidden" name="to" value="/cabs/vendor?v=<?= (int) $v->id ?>"><button class="cab-btn"><?= $l ?></button></form><?php endforeach; ?>
        <a class="cab-btn" href="/cabs/users/<?= (int) $u->id ?>">Open</a>
      </div></div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <section class="cab-card p-6" id="signin">
    <h2 class="cab-h">Their app</h2>
    <?php $link = CabLogin::link($login); if (!$v->active): ?>
    <p class="cab-muted mb-4">This vendor is switched off and can't sign in.</p>
    <form method="post" action="<?= $at ?>/on"><?= $hid ?><button class="cab-btn">Use this vendor again</button></form>
    <?php elseif ($login && $login->pin_hash !== null): ?>
    <p class="cab-muted mb-4">Uses the app with <?= $h($v->phone) ?><?= $login->last_seen_at ? '. Last opened ' . date('j M, g:i a', strtotime($login->last_seen_at)) : '' ?>.</p>
    <form method="post" target="_blank" action="<?= $at ?>/send" data-ask="Did they lose the phone or forget the PIN? The old sign-in stops, and WhatsApp opens with a new link."><?= $hid ?><input type="hidden" name="new" value="1"><button class="cab-btn">New link (forgot PIN or lost phone)</button></form>
    <?php else: ?>
    <p class="cab-muted mb-4"><?= $link ? 'Not opened yet. The link works once, until ' . date('j M, g:i a', strtotime($login->link_until)) . '.' : 'WhatsApp opens with a message for ' . $h($v->phone) . '. They open the link on their phone and choose a PIN.' ?></p>
    <div class="flex gap-2 flex-wrap"><form method="post" target="_blank" action="<?= $at ?>/send"><?= $hid ?><button class="cab-btn go"><span class="material-symbols-outlined">send</span> <?= $link ? 'Send again' : 'Send on WhatsApp' ?></button></form>
      <?php if ($link): ?><button type="button" class="cab-btn" data-copy="<?= $h($link) ?>"><span class="material-symbols-outlined">content_copy</span> <span>Copy link</span></button><?php endif; ?></div>
    <?php endif; ?>
  </section>

  <section class="cab-card p-6" id="roster">
    <h2 class="cab-h">Roster</h2>
    <p class="cab-muted mb-4">Upload the file and the vendor can open it in the app. PDF, photo or Excel.</p>
    <?php foreach (array_slice($kind['roster:0'] ?? [], 0, 3) as $i => $f): ?>
    <form method="post" action="/cabs/file/<?= (int) $f->id ?>/remove" class="flex gap-3 items-center flex-wrap mb-2" data-ask="Remove this roster?"><?= $hid ?><span><?= $view($f, '') ?> <span class="cab-muted"><?= date('j M, g:i a', strtotime($f->created_at)) ?><?= $i === 0 ? ', the one they see' : '' ?></span></span><button class="cab-link">Remove</button></form>
    <?php endforeach; ?>
    <form method="post" action="<?= $at ?>/file" enctype="multipart/form-data" class="flex gap-3 flex-wrap items-center mt-3"><?= $hid ?><input type="hidden" name="kind" value="roster">
      <label class="sr-only" for="v-roster">Roster file</label><input type="file" id="v-roster" name="file" class="cab-in" style="max-width:360px;padding:8px" required accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.xls,.csv"><button class="cab-btn">Upload the roster</button></form>
  </section>

  <section id="money">
    <h2 class="text-xl font-bold mb-3">Invoices and payments</h2>
    <?php if (!$months): ?><p class="cab-muted">Nothing yet. Tick their cab below, and the months appear here.</p><?php else: ?>
    <div class="cab-card cab-scroll"><table class="cab-table stack">
      <thead><tr><th scope="col">Month</th><th scope="col">Our count</th><th scope="col">Their invoice</th><th scope="col">Pay by</th><th scope="col">Payment</th></tr></thead><tbody>
      <?php foreach ($months as $m => $x): $diff = $x['sent'] ? (float) $x['sent']->amount - $x['money'] : 0.0; $f = null; foreach ($kind['invoice:0'] ?? [] as $y) if ($x['sent'] && (int) $y->id === (int) $x['sent']->file_id) $f = $y; ?>
      <tr>
        <td class="main"><?= date('F Y', strtotime($m . '-01')) ?></td>
        <td data-l="Our count"><b><?= CabService::inr($x['money']) ?></b><div class="cab-muted" style="font-size:14px"><?= $h(CabService::dayCount($x['days'])) ?> <?= $x['days'] == 1 ? 'day' : 'days' ?><?= $x['wait'] ? ', ' . $x['wait'] . ' still open' : '' ?></div></td>
        <td data-l="Their invoice"><?php if ($x['sent']): ?><b><?= CabService::inr($x['sent']->amount) ?></b> <?= $view($f, '') ?><div style="font-size:14px;font-weight:600;color:rgb(var(--bf-<?= abs($diff) < .005 ? 'emerald-700' : 'rose-700' ?>))"><?= !$x['over'] ? 'Month not over yet' : (abs($diff) < .005 ? 'Matches' : CabService::inr(abs($diff)) . ($diff > 0 ? ' more than our count' : ' less than our count')) ?></div><?php else: ?><span class="cab-muted">Not uploaded</span><?php endif; ?></td>
        <td data-l="Pay by" style="white-space:nowrap"><?= CabService::nice($x['due'], 'j M Y') ?></td>
        <td data-l="Payment"><?php foreach ($x['bills'] as $b): ?><div><a class="cab-link" href="/cabs/invoices/<?= (int) $b->id ?>"><?= $h($b->invoice_no) ?></a> <span class="cab-chip <?= $h($b->status) ?>"><?= $b->status === 'paid' ? 'Paid ' . CabService::nice($b->paid_on, 'j M') : 'To pay' ?></span></div><?php endforeach;
          $ended = !array_filter($cabs, fn($c) => (int) ($c->vendor_id ?? 0) === (int) $v->id);   // they have no cab any more: settle up now, not at the end of the month
          if ($x['over'] || $ended): foreach ($x['todo'] as $t): ?><div><a class="cab-link" href="/cabs/invoices/new?cab=<?= (int) $t['cab']->id ?>&month=<?= $m ?>&from=<?= $t['from'] ?>&to=<?= $t['to'] ?>">Make the bill<?= count($x['todo']) > 1 || $x['bills'] ? ' for ' . $h($t['cab']->vehicle_no ?: $t['cab']->owner_name) . ', ' . $h(CabService::periodLabel($t['from'], $t['to'])) : '' ?></a></div><?php endforeach; elseif (!$x['bills']): ?><span class="cab-muted">This month</span><?php endif; ?></td>
      </tr>
      <?php endforeach; ?></tbody></table></div>
    <p class="cab-muted mt-3" style="font-size:14px">What you pay is the CRM's bill. Make it, pay by G-Pay or NEFT, then mark it paid there: the vendor sees it.</p>
    <?php endif; ?>
  </section>

  <section class="cab-card p-6" id="papers">
    <h2 class="cab-h">Bank account and papers</h2>
    <dl class="cab-facts" style="margin-top:12px">
      <div style="grid-template-columns:130px 1fr"><dt>Bank account</dt><dd><?php if ($bank): ?><?= $h($bank['holder']) ?><?= $bank['account'] !== '' ? '<br>' . $h($bank['account']) . ', ' . $h($bank['ifsc']) : '' ?><?= $bank['upi'] !== '' ? '<br>G-Pay or UPI: ' . $h($bank['upi']) : '' ?><?php else: ?><span class="cab-muted">Not approved yet. They enter it in their app.</span><?php endif; ?></dd></div>
      <div style="grid-template-columns:130px 1fr"><dt>Agreement</dt><dd><?= $view($kind['agreement:0'][0] ?? null, 'Not uploaded') ?></dd></div>
      <?php foreach ($drivers as $d): ?>
      <div style="grid-template-columns:130px 1fr"><dt>Driver</dt><dd><?= $h($d->name) ?><?= $d->phone !== '' ? ', ' . $h($d->phone) : '' ?><?= $d->active ? '' : ' <span class="cab-muted">(switched off)</span>' ?><br><span style="font-weight:400">Licence <?= $d->licence_no !== '' ? $h($d->licence_no) : '' ?> <?= $view($kind['licence:' . $d->id][0] ?? null, 'not uploaded') ?>. Photo <?= $view($kind['photo:' . $d->id][0] ?? null, 'not uploaded') ?></span></dd></div>
      <?php endforeach; ?>
    </dl>
    <form method="post" action="<?= $at ?>/file" enctype="multipart/form-data" class="flex gap-3 flex-wrap items-center mt-5"><?= $hid ?><input type="hidden" name="kind" value="agreement">
      <label class="sr-only" for="v-agree">Agreement file</label><input type="file" id="v-agree" name="file" class="cab-in" style="max-width:360px;padding:8px" required accept=".pdf,.jpg,.jpeg,.png,.webp"><button class="cab-btn">Upload the agreement</button></form>
  </section>
  <?php endif; ?>

  <section class="cab-card p-6" id="details">
    <h2 class="cab-h<?= $v ? '' : ' mb-4' ?>"><?= $v ? 'Details' : 'Add the vendor' ?></h2>
    <?php if ($v): $mine = array_filter($cabs, fn($c) => (int) ($c->vendor_id ?? 0) === (int) $v->id); ?>
    <p class="cab-muted mb-4"><?= $h(implode(', ', array_filter([$v->phone, $v->contact_name, $v->address]))) ?>. <?= $mine ? 'Runs ' . $h(implode(', ', array_map(fn($c) => $c->vehicle_no ?: $c->owner_name, $mine))) . '.' : '<b>No cab is ticked yet.</b>' ?></p>
    <details<?= $error || !$mine || array_filter($cabs, fn($c) => empty($c->vendor_id)) ? ' open' : '' ?>><summary class="cab-link">Change details or cabs</summary><div class="pt-4">
    <?php endif; ?>
    <?php if ($error): ?><div class="cab-msg bad" role="alert"><span class="material-symbols-outlined">error</span><span><?= $h($error) ?></span></div><?php endif; ?>
    <form method="post" action="/cabs/vendor/save" class="cab-form">
      <?= $hid ?><input type="hidden" name="id" value="<?= $v ? (int) $v->id : '' ?>">
      <div class="cab-two">
        <div class="cab-f"><label for="v-name">Vendor's name</label><input id="v-name" name="name" class="cab-in" maxlength="120" required value="<?= $g('name') ?>" placeholder="Mehak Transport"></div>
        <div class="cab-f"><label for="v-phone">Mobile number <span class="opt">(they sign in with it)</span></label><input id="v-phone" name="phone" class="cab-in" maxlength="40" inputmode="tel" required value="<?= $g('phone') ?>"></div>
      </div>
      <div class="cab-two">
        <div class="cab-f"><label for="v-contact">Contact person <span class="opt">(optional)</span></label><input id="v-contact" name="contact_name" class="cab-in" maxlength="120" value="<?= $g('contact_name') ?>"></div>
        <div class="cab-f"><label for="v-tax">PAN or GST number <span class="opt">(optional)</span></label><input id="v-tax" name="tax_no" class="cab-in" maxlength="40" value="<?= $g('tax_no') ?>"></div>
      </div>
      <div class="cab-f"><label for="v-address">Address <span class="opt">(optional)</span></label><input id="v-address" name="address" class="cab-in" maxlength="255" value="<?= $g('address') ?>"></div>
      <fieldset class="cab-f" id="their-cabs"><legend style="font-weight:600;margin-bottom:6px">Their cabs</legend>
        <?php if (!$cabs): ?><p class="cab-muted">No cab yet. <a class="cab-link" href="/cabs/cab/new">Add a cab</a> first, then tick it here.</p><?php endif; ?>
        <?php foreach ($cabs as $id => $c): $on = $old !== null ? in_array((string) $id, array_map('strval', $old['cabs_on'] ?? []), true) : ($v ? (int) ($c->vendor_id ?? 0) === (int) $v->id : count($cabs) === 1 && !$c->vendor_id); ?>
        <label class="flex gap-3 items-center" style="min-height:40px;font-weight:500"><input type="checkbox" name="cabs[]" value="<?= $id ?>" style="width:20px;height:20px"<?= $on ? ' checked' : '' ?>> <?= $h(CabService::cabLabel($c)) ?><?= !$c->vendor_id ? ($v ? ' <span class="cab-muted">(no vendor yet)</span>' : '') : (!$v || (int) $c->vendor_id !== (int) $v->id ? ' <span class="cab-muted">(with ' . $h($all[(int) $c->vendor_id]->name ?? 'another vendor') . ' now)</span>' : '') ?></label>
        <?php endforeach; ?>
      </fieldset>
      <div><button class="cab-btn go"><?= $v ? 'Save changes' : 'Add the vendor' ?></button></div>
    </form>
    <?php if ($v): ?></div></details><?php endif; ?>
  </section>
  <?php if ($v && $v->active): ?>
  <form method="post" action="<?= $at ?>/off" data-ask="Switch off <?= $h($v->name) ?>? They are signed out at once and can't see your staff any more. The cab's record and bills stay."><?= $hid ?><button class="cab-btn bad"><span class="material-symbols-outlined">block</span> Switch off this vendor</button></form>
  <?php endif; ?>
  </div>
</main>
</body>
</html>
