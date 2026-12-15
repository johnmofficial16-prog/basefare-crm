<?php
/**
 * Add or change a cab.
 *
 * @var object|null $cab
 * @var array|null  $old
 * @var string|null $error
 */
$v     = $old ?? (array) ($cab ?? []);
$g     = fn(string $k): string => htmlspecialchars((string) ($v[$k] ?? ''), ENT_QUOTES, 'UTF-8');
$title = $cab ? \App\Services\CabService::cabLabel($cab) : 'Add a cab';
$sub   = "These details are printed on the cab owner's bill.";
$action = '<a href="/cabs/users" class="cab-btn"><span class="material-symbols-outlined">arrow_back</span> Back to list</a>';
require __DIR__ . '/_top.php';
?>
  <?php if ($error): ?><div class="cab-msg bad" role="alert"><span class="material-symbols-outlined">error</span><span><?= $h($error) ?></span></div><?php endif; ?>
  <div style="max-width:720px" class="grid gap-6">
  <form method="post" action="/cabs/cab/<?= $cab ? (int) $cab->id : 'new' ?>" class="cab-card cab-form p-6">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
    <div class="cab-two">
      <div class="cab-f"><label for="c-owner">Cab owner</label><input id="c-owner" name="owner_name" class="cab-in" maxlength="120" value="<?= $g('owner_name') ?>" placeholder="Cab company or driver" required autofocus></div>
      <div class="cab-f"><label for="c-no">Cab number</label><input id="c-no" name="vehicle_no" class="cab-in" maxlength="40" value="<?= $g('vehicle_no') ?>" placeholder="PB65 AB 1234"></div>
    </div>
    <div class="cab-two">
      <div class="cab-f"><label for="c-driver">Driver <span class="opt">(optional)</span></label><input id="c-driver" name="driver_name" class="cab-in" maxlength="120" value="<?= $g('driver_name') ?>"></div>
      <div class="cab-f"><label for="c-phone">Phone <span class="opt">(optional)</span></label><input id="c-phone" name="phone" class="cab-in" maxlength="40" value="<?= $g('phone') ?>" inputmode="tel"></div>
    </div>
    <div class="cab-f"><label for="c-address">Address <span class="opt">(optional)</span></label><input id="c-address" name="address" class="cab-in" maxlength="255" value="<?= $g('address') ?>"></div>
    <div class="cab-f"><label for="c-pay">How to pay them <span class="opt">(optional)</span></label><input id="c-pay" name="pay_details" class="cab-in" maxlength="255" value="<?= $g('pay_details') ?>" placeholder="UPI ID, or bank and account number"></div>
    <div><button class="cab-btn go"><?= $cab ? 'Save changes' : 'Add the cab' ?></button></div>
  </form>
  <?php if ($cab && $cab->active): ?>
  <form method="post" action="/cabs/cab/<?= (int) $cab->id ?>/remove" data-ask="Stop using this cab? Past bills are kept.">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="cab-btn bad"><span class="material-symbols-outlined">block</span> Stop using this cab</button>
  </form>
  <?php elseif ($cab): ?>
  <form method="post" action="/cabs/cab/<?= (int) $cab->id ?>/restore"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="cab-btn"><span class="material-symbols-outlined">undo</span> Use this cab again</button></form>
  <?php endif; ?>
  </div>
</main>
</body>
</html>
