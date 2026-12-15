<?php
/**
 * Add or change a cab user.
 *
 * @var object|null $user
 * @var array       $terms  their rates, oldest first
 * @var array|null  $old    what was typed, after an error
 * @var string|null $error
 * @var array       $cabs, $staff
 */
use App\Services\CabService;

$cur   = $terms ? end($terms) : null;
$today = date('Y-m-d');
$num   = fn($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
$v = $old ?? [
    'user_id' => $user->user_id ?? '', 'name' => $user->name ?? '', 'area' => $user->area ?? '', 'phone' => $user->phone ?? '',
    'cab_id' => $cur->cab_id ?? (count(array_filter($cabs, fn($c) => $c->active)) === 1 ? array_key_first(array_filter($cabs, fn($c) => $c->active)) : ''),
    'rate' => $cur ? $num($cur->rate) : '', 'staff_rate' => $cur && (float) $cur->staff_rate !== (float) $cur->rate ? $num($cur->staff_rate) : '',
    'starts_on' => $user->starts_on ?? date('Y-m-01'), 'ends_on' => $user->ends_on ?? '', 'terms_from' => $today,
];
$g     = fn(string $k): string => htmlspecialchars((string) ($v[$k] ?? ''), ENT_QUOTES, 'UTF-8');
$differs = trim((string) ($v['staff_rate'] ?? '')) !== '';
$title = $user ? $user->name : 'Add a person';
$sub   = $user ? 'Change their details, rate or last day.' : 'Someone who uses the office cab.';
$action = '<a href="/cabs/users" class="cab-btn"><span class="material-symbols-outlined">arrow_back</span> Back to list</a>';
require __DIR__ . '/_top.php';
?>
  <?php if ($error): ?><div class="cab-msg bad" role="alert"><span class="material-symbols-outlined">error</span><span><?= $h($error) ?></span></div><?php endif; ?>
  <div class="grid gap-6 items-start" style="grid-template-columns:minmax(0,720px)">
  <form method="post" action="/cabs/users/<?= $user ? (int) $user->id : 'new' ?>" class="cab-card cab-form p-6" id="cab-user-form" data-rate="<?= $cur ? $num($cur->rate) : '' ?>" data-staff="<?= $cur ? $num($cur->staff_rate) : '' ?>" data-cab="<?= $cur ? (int) $cur->cab_id : '' ?>">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
    <div class="cab-two">
      <div class="cab-f"><label for="f-staff">Staff member</label>
        <select id="f-staff" name="user_id" class="cab-in">
          <option value="">Not in the CRM (type the name)</option>
          <?php $seen = false; foreach ($staff as $s): $seen = $seen || (string) $s->id === (string) $v['user_id']; ?>
          <option value="<?= (int) $s->id ?>" data-name="<?= $h($s->name) ?>"<?= (string) $s->id === (string) $v['user_id'] ? ' selected' : '' ?>><?= $h($s->name) ?></option>
          <?php endforeach; if (!$seen && (string) $v['user_id'] !== '' && $user): ?><option value="<?= (int) $v['user_id'] ?>" selected><?= $h($user->name) ?> (no longer active)</option><?php endif; ?>
        </select></div>
      <div class="cab-f"><label for="f-name">Name on the bill</label><input id="f-name" name="name" class="cab-in" maxlength="120" value="<?= $g('name') ?>" required></div>
    </div>
    <div class="cab-two">
      <div class="cab-f"><label for="f-area">Pick-up point <span class="opt">(optional)</span></label><input id="f-area" name="area" class="cab-in" maxlength="120" value="<?= $g('area') ?>" placeholder="Sector 70"></div>
      <div class="cab-f"><label for="f-phone">Phone <span class="opt">(optional)</span></label><input id="f-phone" name="phone" class="cab-in" maxlength="40" value="<?= $g('phone') ?>" inputmode="tel"></div>
    </div>
    <div class="cab-two">
      <div class="cab-f"><label for="f-cab">Cab</label>
        <select id="f-cab" name="cab_id" class="cab-in" required>
          <option value="">Choose a cab</option>
          <?php foreach ($cabs as $c): if (!$c->active && (int) $c->id !== (int) ($cur->cab_id ?? 0)) continue; ?>
          <option value="<?= (int) $c->id ?>"<?= (string) $c->id === (string) $v['cab_id'] ? ' selected' : '' ?>><?= $h(CabService::cabLabel($c)) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="cab-f"><label for="f-rate">Rate for a full day</label><div class="cab-rs"><input id="f-rate" name="rate" class="cab-in" inputmode="decimal" value="<?= $g('rate') ?>" placeholder="450" required></div><small>Pick-up only or drop only is billed at half.</small></div>
    </div>
    <div class="cab-f">
      <label class="cab-check" style="font-weight:500"><input type="checkbox" id="f-differs"<?= $differs ? ' checked' : '' ?>> The staff member pays a different amount from what the cab owner gets</label>
      <div id="f-staff-rate-wrap" class="mt-3" style="max-width:340px"<?= $differs ? '' : ' hidden' ?>>
        <label for="f-staff-rate">Staff member pays for a full day</label><div class="cab-rs"><input id="f-staff-rate" name="staff_rate" class="cab-in" inputmode="decimal" value="<?= $g('staff_rate') ?>"></div>
        <small>Put 0 if the office pays all of it.</small></div>
    </div>
    <?php if ($user): ?>
    <div class="cab-f" id="f-from-wrap" hidden>
      <label for="f-from">New rate or cab starts from</label><input type="date" id="f-from" name="terms_from" class="cab-in" style="max-width:240px" value="<?= $g('terms_from') ?>">
      <small>Days before this keep the old rate.</small>
    </div>
    <?php endif; ?>
    <div class="cab-two">
      <div class="cab-f"><label for="f-starts">First day using the cab</label><input type="date" id="f-starts" name="starts_on" class="cab-in" value="<?= $g('starts_on') ?>" required></div>
      <div class="cab-f"><label for="f-ends">Last day <span class="opt">(leave empty if still using it)</span></label><input type="date" id="f-ends" name="ends_on" class="cab-in" value="<?= $g('ends_on') ?>"></div>
    </div>
    <div class="flex gap-3 flex-wrap pt-1">
      <button class="cab-btn go"><?= $user ? 'Save changes' : 'Add to the cab' ?></button>
      <?php if (!$user): ?><button class="cab-btn" name="another" value="1">Save and add another</button><?php endif; ?>
    </div>
  </form>

  <?php if ($user): ?>
    <?php if (count($terms) > 1): ?>
    <div class="cab-card p-6"><h2 class="text-lg font-bold mb-3">Rate history</h2>
      <?php foreach (array_reverse($terms) as $t): ?><p class="py-2" style="border-top:1px solid rgb(var(--bf-slate-100))">From <?= CabService::nice($t->from_date) ?>: <b><?= CabService::inr($t->rate) ?></b> a day<?= (float) $t->staff_rate !== (float) $t->rate ? ', staff pays ' . CabService::inr($t->staff_rate) : '' ?> · <?= $h(CabService::cabLabel($cabs[(int) $t->cab_id] ?? null)) ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <form method="post" action="/cabs/users/<?= (int) $user->id ?>/delete" data-ask="This removes <?= $h($user->name) ?> from the cab list. It only works if no cab days have been marked for them.">
      <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="cab-btn bad"><span class="material-symbols-outlined">delete</span> Added by mistake? Remove</button>
    </form>
  <?php endif; ?>
  </div>
</main>
</body>
</html>
