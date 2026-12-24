<?php
/**
 * Add a cab: who it is, what a day costs, when it runs, and the driver. One page, one save.
 *
 * @var array|null  $old    what was typed, after an error
 * @var string|null $error
 */
use App\Services\CabRecord;

$v    = $old ?? ['pick_time' => '17:00', 'drop_time' => '09:00', 'drop_next_day' => '1', 'from_date' => date('Y-m-d'), 'lang' => 'pa'];
$g    = fn(string $k): string => htmlspecialchars((string) (is_array($v[$k] ?? '') ? '' : ($v[$k] ?? '')), ENT_QUOTES, 'UTF-8');
$offs = array_map('strval', (array) ($v['off_days'] ?? []));
$fromHint = 'Days before this are not tracked.';
$title = 'Add a cab';
$sub   = 'The cab, what a day costs, when it runs and who drives it.';
$action = '<a href="/cabs/list" class="cab-btn"><span class="material-symbols-outlined">arrow_back</span> All cabs</a>';
require __DIR__ . '/_top.php';
?>
  <?php if ($error): ?><div class="cab-msg bad" role="alert" style="max-width:760px"><span class="material-symbols-outlined">error</span><span><?= $h($error) ?></span></div><?php endif; ?>
  <form method="post" action="/cabs/cab/new" class="cab-card cab-form p-6" style="max-width:760px">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
    <h2 class="cab-h">The cab</h2>
    <div class="cab-two">
      <div class="cab-f"><label for="c-owner">Cab company or owner</label><input id="c-owner" name="owner_name" class="cab-in" maxlength="120" value="<?= $g('owner_name') ?>" placeholder="Mehak Transport" required autofocus><small>This name is shown everywhere, also on the bill.</small></div>
      <div class="cab-f"><label for="c-no">Cab number</label><input id="c-no" name="vehicle_no" class="cab-in" maxlength="40" value="<?= $g('vehicle_no') ?>" placeholder="PB65 AB 1234"></div>
    </div>
    <h2 class="cab-h line">Rate and times</h2>
    <?php require __DIR__ . '/_plan_fields.php'; ?>
    <h2 class="cab-h line">The driver</h2>
    <div class="cab-three">
      <div class="cab-f"><label for="c-driver">Name <span class="opt">(can be added later)</span></label><input id="c-driver" name="driver" class="cab-in" maxlength="80" value="<?= $g('driver') ?>"></div>
      <div class="cab-f"><label for="c-dphone">WhatsApp number</label><input id="c-dphone" name="driver_phone" class="cab-in" maxlength="40" inputmode="tel" value="<?= $g('driver_phone') ?>" placeholder="98765 43210"></div>
      <div class="cab-f"><label for="c-lang">App language</label><select id="c-lang" name="lang" class="cab-in"><?php foreach (CabRecord::LANGS as $k => $n): ?><option value="<?= $k ?>"<?= $g('lang') === $k ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
    </div>
    <div><button class="cab-btn go">Add the cab</button></div>
  </form>
</main>
</body>
</html>
