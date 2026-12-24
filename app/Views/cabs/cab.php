<?php
/**
 * One cab: its name and number, its drivers and their links, rate and times.
 *
 * @var object      $cab
 * @var array       $plans    oldest first
 * @var array       $drivers
 * @var array|null  $old      what was typed, after an error
 * @var string|null $error
 * @var string|null $part     which form the error belongs to: details | plan
 */
use App\Services\CabRecord;
use App\Services\CabService;

$today = date('Y-m-d');
$now   = null;
foreach ($plans as $p) if ($p->from_date <= $today) $now = $p;
$base  = $now ?? ($plans[0] ?? null);
$num   = fn($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
$esc   = fn($v): string => htmlspecialchars((string) (is_array($v) ? '' : $v), ENT_QUOTES, 'UTF-8');
$clock = fn(string $t): string => date('g:i a', strtotime("2000-01-01 {$t}"));
$title = CabService::cabLabel($cab);
$sub   = $cab->active ? "Its name, the rate and times, and who drives it." : 'This cab is not in use.';
$action = '<div class="flex gap-2 flex-wrap"><a href="/cabs/list" class="cab-btn"><span class="material-symbols-outlined">arrow_back</span> All cabs</a><a href="/cabs?cab=' . (int) $cab->id . '" class="cab-btn">Open its record</a></div>';
require __DIR__ . '/_top.php';
$WA = ['pa' => 'ਸਤ ਸ੍ਰੀ ਅਕਾਲ %s ਜੀ। ਕੈਬ ਦੀ ਪਿਕ ਅਤੇ ਡਰਾਪ ਭਰਨ ਲਈ ਇਹ ਖੋਲ੍ਹੋ: %s', 'hi' => 'नमस्ते %s जी। कैब की पिक और ड्रॉप भरने के लिए इसे खोलें: %s', 'en' => 'Hello %s. Open this to fill in your cab pick-up and drop: %s'];
$hid = '<input type="hidden" name="csrf_token" value="' . $h($csrf) . '">';
$at  = '/cabs/cab/' . (int) $cab->id;
$msg = function (string $for) use ($error, $part, $h): void { if ($error !== null && $part === $for): ?><div class="cab-msg bad" role="alert" style="margin:0"><span class="material-symbols-outlined">error</span><span><?= $h($error) ?></span></div><?php endif; };
$driverForm = function (?object $d, string $name = '', string $phone = '') use ($hid, $at, $esc): void { $k = $d ? (int) $d->id : 'new'; ?>
    <form method="post" action="<?= $at ?>/driver<?= $d ? '/' . (int) $d->id : '' ?>" class="cab-form">
      <?= $hid ?>
      <div class="cab-three">
        <div class="cab-f"><label for="d-name-<?= $k ?>">Name</label><input id="d-name-<?= $k ?>" name="name" class="cab-in" maxlength="80" required value="<?= $esc($d->name ?? $name) ?>"></div>
        <div class="cab-f"><label for="d-phone-<?= $k ?>">WhatsApp number</label><input id="d-phone-<?= $k ?>" name="phone" class="cab-in" maxlength="40" inputmode="tel" value="<?= $esc($d->phone ?? $phone) ?>" placeholder="98765 43210"></div>
        <div class="cab-f"><label for="d-lang-<?= $k ?>">App language</label><select id="d-lang-<?= $k ?>" name="lang" class="cab-in"><?php foreach (CabRecord::LANGS as $l => $n): ?><option value="<?= $l ?>"<?= ($d->lang ?? 'pa') === $l ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
      </div>
      <div><button class="cab-btn<?= $d ? '' : ' go' ?>"><?= $d ? 'Save changes' : 'Add the driver' ?></button></div>
    </form>
<?php };
?>
  <div class="cab-stack">
  <?php $v = $part === 'details' && $old !== null ? $old : (array) $cab; $g = fn(string $k): string => $esc($v[$k] ?? ''); ?>
  <section class="cab-card p-6">
    <h2 class="cab-h">Name and number</h2>
    <form method="post" action="<?= $at ?>" class="cab-form">
      <?= $hid ?><?php $msg('details'); ?>
      <div class="cab-two">
        <div class="cab-f"><label for="c-owner">Cab company or owner</label><input id="c-owner" name="owner_name" class="cab-in" maxlength="120" value="<?= $g('owner_name') ?>" required><small>This name is shown everywhere, also on the bill.</small></div>
        <div class="cab-f"><label for="c-no">Cab number</label><input id="c-no" name="vehicle_no" class="cab-in" maxlength="40" value="<?= $g('vehicle_no') ?>"></div>
      </div>
      <details><summary class="cab-link">More for the bill</summary><div class="cab-form" style="padding-top:14px">
      <div class="cab-two">
        <div class="cab-f"><label for="c-phone">Owner's phone <span class="opt">(optional)</span></label><input id="c-phone" name="phone" class="cab-in" maxlength="40" value="<?= $g('phone') ?>" inputmode="tel"></div>
        <div class="cab-f"><label for="c-pay">How to pay them <span class="opt">(optional)</span></label><input id="c-pay" name="pay_details" class="cab-in" maxlength="255" value="<?= $g('pay_details') ?>" placeholder="UPI ID, or bank and account number"></div>
      </div>
      <div class="cab-f"><label for="c-address">Address <span class="opt">(optional)</span></label><input id="c-address" name="address" class="cab-in" maxlength="255" value="<?= $g('address') ?>"></div>
      </div></details>
      <div><button class="cab-btn">Save</button></div>
    </form>
  </section>

  <section class="cab-card p-6" id="drivers">
    <h2 class="cab-h"><?= count($drivers) > 1 ? 'Drivers' : 'Driver' ?></h2>
    <p class="cab-muted mb-4">The link is the driver's key to the app, so send it only to them. No password is needed, and it doesn't open the CRM.</p>
    <?php foreach ($drivers as $d):
        $link  = CabRecord::link($d);
        $phone = ltrim((string) preg_replace('/\D/', '', $d->phone), '0');
        if (strlen($phone) === 10) $phone = '91' . $phone;
        $wa = $link ? 'https://wa.me/' . (strlen($phone) >= 11 && strlen($phone) <= 15 ? $phone : '') . '?text=' . rawurlencode(sprintf($WA[$d->lang] ?? $WA['en'], $d->name, $link)) : null;
    ?>
    <div class="cab-driver<?= $d->active ? '' : ' offd' ?>">
      <div class="who"><b><?= $h($d->name) ?></b><span class="cab-muted"><?= $h(implode(', ', array_filter([$d->phone, CabRecord::LANGS[$d->lang] ?? '']))) ?></span>
        <span class="cab-muted"><?= !$d->active ? 'Link switched off' : ($d->last_seen_at ? 'App last opened ' . date('j M, g:i a', strtotime($d->last_seen_at)) . ($d->push ? '. Reminders on' : '. Reminders off') : "Hasn't opened the link yet") ?></span></div>
      <?php if ($d->active && $cab->active): ?>
      <div class="act">
        <?php if ($link): ?>
        <a class="cab-btn go" href="<?= $h($wa) ?>" target="_blank" rel="noopener noreferrer"><span class="material-symbols-outlined">send</span> Send on WhatsApp</a>
        <button type="button" class="cab-btn" data-copy="<?= $h($link) ?>"><span class="material-symbols-outlined">content_copy</span> <span>Copy link</span></button>
        <?php else: ?><span class="cab-muted">This link can't be shown again. Make a new one.</span><?php endif; ?>
      </div>
      <?php endif; ?>
      <details><summary class="cab-link">Change</summary>
        <div class="in">
          <?php $driverForm($d); ?>
          <div class="flex gap-3 flex-wrap mt-5">
            <?php if ($d->active): ?>
            <form method="post" action="<?= $at ?>/driver/<?= (int) $d->id ?>/link" data-ask="Make a new link for <?= $h($d->name) ?>? The link they have now stops working, so you will need to send the new one. Use this if the phone was lost."><?= $hid ?><button class="cab-btn">Make a new link</button></form>
            <form method="post" action="<?= $at ?>/driver/<?= (int) $d->id ?>/stop" data-ask="Switch off <?= $h($d->name) ?>'s link? They can't fill in days until you switch it on again. The record is kept."><?= $hid ?><button class="cab-btn bad">Switch off the link</button></form>
            <?php else: ?>
            <form method="post" action="<?= $at ?>/driver/<?= (int) $d->id ?>/start"><?= $hid ?><button class="cab-btn">Switch the link on again</button></form>
            <?php endif; ?>
          </div>
        </div>
      </details>
    </div>
    <?php endforeach; ?>
    <?php if ($cab->active): ?>
      <?php if ($drivers): ?><details class="mt-4"><summary class="cab-link">Add another driver</summary><div class="pt-4"><?php $driverForm(null); ?></div></details>
      <?php else: $driverForm(null, (string) $cab->driver_name, $cab->driver_name !== '' ? (string) $cab->phone : ''); endif; ?>
    <?php endif; ?>
  </section>

  <section class="cab-card p-6">
    <h2 class="cab-h">Rate and times</h2>
    <?php if ($plans): ?>
    <div class="cab-plans">
      <?php foreach (array_reverse($plans) as $p): $off = array_filter(explode(',', $p->off_days), 'strlen'); ?>
      <div<?= $now && $p->id === $now->id ? ' class="on"' : '' ?>>
        <p><b><?= CabService::inr($p->rate) ?> a day</b><span><?= $clock($p->pick_time) ?> pick-up, <?= $clock($p->drop_time) ?> drop <?= $p->drop_next_day ? 'the next day' : 'the same day' ?><?= $off ? '. Off on ' . implode(', ', array_map(fn($i) => CabRecord::WEEK[(int) $i], $off)) : '' ?></span></p>
        <p class="cab-muted"><?= $now && $p->id === $now->id ? 'Now, since ' : ($p->from_date > $today ? 'Starts ' : 'From ') ?><?= CabService::nice($p->from_date, 'j M Y') ?></p>
        <?php if (count($plans) > 1): ?><form method="post" action="<?= $at ?>/plan/<?= (int) $p->id ?>/remove" data-ask="Remove this rate and these times? The days it covers go back to the rate before it."><?= $hid ?><button class="cab-link">Remove</button></form><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php
    $v    = $part === 'plan' && $old !== null ? $old : ($base ? ['rate' => $num($base->rate), 'pick_time' => $base->pick_time, 'drop_time' => $base->drop_time, 'drop_next_day' => (string) $base->drop_next_day, 'from_date' => $today]
        : ['pick_time' => '17:00', 'drop_time' => '09:00', 'drop_next_day' => '1', 'from_date' => date('Y-m-01')]);
    $offs = $part === 'plan' && $old !== null ? array_map('strval', (array) ($old['off_days'] ?? [])) : ($base ? explode(',', $base->off_days) : []);
    $g    = fn(string $k): string => $esc($v[$k] ?? '');
    $fromHint = $plans ? 'Days before this keep the old rate and times.' : 'Days before this are not tracked.';
    ?>
    <?php if ($plans): ?><details<?= $part === 'plan' ? ' open' : '' ?>><summary class="cab-link">Change the rate or times</summary><?php endif; ?>
    <form method="post" action="<?= $at ?>/plan" class="cab-form<?= $plans ? ' pt-4' : '' ?>">
      <?= $hid ?><?php $msg('plan'); require __DIR__ . '/_plan_fields.php'; ?>
      <div><button class="cab-btn<?= $plans ? '' : ' go' ?>">Save rate and times</button></div>
    </form>
    <?php if ($plans): ?></details><p class="cab-muted mt-4" style="font-size:14px">Only one week or one day is different? Change those days on the Cab record instead.</p><?php endif; ?>
  </section>

  <?php if ($cab->active): ?>
  <form method="post" action="<?= $at ?>/remove" data-ask="Stop using this cab? Its record and bills are kept, and the driver's link stops working."><?= $hid ?><button class="cab-btn bad"><span class="material-symbols-outlined">block</span> Stop using this cab</button></form>
  <?php else: ?>
  <form method="post" action="<?= $at ?>/restore"><?= $hid ?><button class="cab-btn"><span class="material-symbols-outlined">undo</span> Use this cab again</button></form>
  <?php endif; ?>
  </div>
</main>
</body>
</html>
