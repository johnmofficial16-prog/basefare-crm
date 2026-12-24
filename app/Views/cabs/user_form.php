<?php
/**
 * Add or change a cab user.
 *
 * @var object|null $user
 * @var array|null  $old    what was typed, after an error
 * @var string|null $error
 * @var array       $cabs, $staff
 */
use App\Services\CabService;

$live = array_filter($cabs, fn($c) => $c->active);
$v = $old ?? ['user_id' => $user->user_id ?? '', 'name' => $user->name ?? '', 'area' => $user->area ?? '', 'phone' => $user->phone ?? '', 'phone2' => $user->phone2 ?? '',
    'cab_id' => $user->cab_id ?? (count($live) === 1 ? array_key_first($live) : ''), 'ends_on' => $user->ends_on ?? ''];
$g     = fn(string $k): string => htmlspecialchars((string) (is_array($v[$k] ?? '') ? '' : ($v[$k] ?? '')), ENT_QUOTES, 'UTF-8');
$title = $user ? $user->name : 'Add a person';
$sub   = $user ? 'Change their details, or their last day with the cab.' : 'Someone who rides in the office cab. Next you send them the app.';
$action = '<a href="/cabs/users" class="cab-btn"><span class="material-symbols-outlined">arrow_back</span> Back to list</a>';
require __DIR__ . '/_top.php';
?>
  <?php if ($error): ?><div class="cab-msg bad" role="alert" style="max-width:720px"><span class="material-symbols-outlined">error</span><span><?= $h($error) ?></span></div><?php endif; ?>
  <div class="cab-stack" style="max-width:720px">
  <form method="post" action="/cabs/users/<?= $user ? (int) $user->id : 'new' ?>" class="cab-card cab-form p-6" id="cab-user-form">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
    <div class="cab-two">
      <div class="cab-f"><label for="f-name">Name</label><input id="f-name" name="name" class="cab-in" maxlength="120" value="<?= $g('name') ?>" required<?= $user ? '' : ' autofocus' ?>></div>
      <div class="cab-f"><label for="f-phone">Mobile number</label><input id="f-phone" name="phone" class="cab-in" maxlength="40" value="<?= $g('phone') ?>" inputmode="tel" placeholder="98765 43210"><small>They open the cab app with it.</small></div>
    </div>
    <div class="cab-two">
      <div class="cab-f"><label for="f-area">Pick-up point</label><input id="f-area" name="area" class="cab-in" maxlength="120" value="<?= $g('area') ?>" placeholder="Sector 70"></div>
      <?php $one = count($live) === 1 && in_array((string) $v['cab_id'], ['', (string) array_key_first($live)], true);
      if ($one): ?><input type="hidden" name="cab_id" value="<?= (int) array_key_first($live) ?>"><?php else: ?>
      <div class="cab-f"><label for="f-cab">Cab</label>
        <select id="f-cab" name="cab_id" class="cab-in" required>
          <option value="">Choose a cab</option>
          <?php foreach ($cabs as $c): if (!$c->active && (int) $c->id !== (int) ($user->cab_id ?? 0)) continue; ?>
          <option value="<?= (int) $c->id ?>"<?= (string) $c->id === (string) $v['cab_id'] ? ' selected' : '' ?>><?= $h(CabService::cabLabel($c)) ?></option>
          <?php endforeach; ?>
        </select></div>
      <?php endif; ?>
      <?php if ($user): ?><div class="cab-f"><label for="f-ends">Last day <span class="opt">(leave empty if still using it)</span></label><input type="date" id="f-ends" name="ends_on" class="cab-in" value="<?= $g('ends_on') ?>"></div><?php endif; ?>
    </div>
    <details<?= $error && $old && ($g('starts_on') !== '' || $g('phone2') !== '' || $g('user_id') !== '') ? ' open' : '' ?>><summary class="cab-link"><?= CabService::hasSecondPhone() ? 'Another number, and more' : 'More' ?></summary>
      <div class="cab-two" style="padding-top:14px">
        <?php if (CabService::hasSecondPhone()): ?><div class="cab-f"><label for="f-phone2">Another number to call <span class="opt">(optional)</span></label><input id="f-phone2" name="phone2" class="cab-in" maxlength="40" value="<?= $g('phone2') ?>" inputmode="tel"></div><?php endif; ?>
        <?php if (!$user): ?><div class="cab-f"><label for="f-starts">First day <span class="opt">(empty means today)</span></label><input type="date" id="f-starts" name="starts_on" class="cab-in" value="<?= $g('starts_on') ?>"></div><?php endif; ?>
        <div class="cab-f"><label for="f-staff">Their name in the CRM <span class="opt">(optional)</span></label>
          <select id="f-staff" name="user_id" class="cab-in">
            <option value="">Not in the CRM</option>
            <?php $seen = false; foreach ($staff as $s): $seen = $seen || (string) $s->id === (string) $v['user_id']; ?>
            <option value="<?= (int) $s->id ?>" data-name="<?= $h($s->name) ?>"<?= (string) $s->id === (string) $v['user_id'] ? ' selected' : '' ?>><?= $h($s->name) ?></option>
            <?php endforeach; if (!$seen && (string) $v['user_id'] !== '' && $user): ?><option value="<?= (int) $v['user_id'] ?>" selected><?= $h($user->name) ?> (no longer active)</option><?php endif; ?>
          </select><small>Then they leave the cab list by themselves when their CRM login is switched off.</small></div>
      </div>
    </details>
    <div class="flex gap-3 flex-wrap pt-1">
      <button class="cab-btn go"><?= $user ? 'Save changes' : 'Add to the cab' ?></button>
      <?php if (!$user): ?><button class="cab-btn" name="another" value="1">Save and add another</button><?php endif; ?>
    </div>
  </form>
  <?php if ($user): ?>
  <form method="post" action="/cabs/users/<?= (int) $user->id ?>/delete" data-ask="Remove <?= $h($user->name) ?> from the list? This doesn't change any cab days or bills.">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="cab-btn bad"><span class="material-symbols-outlined">delete</span> Remove from the list</button>
  </form>
  <?php endif; ?>
  </div>
</main>
</body>
</html>
