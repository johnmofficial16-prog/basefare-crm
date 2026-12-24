<?php
/**
 * The month: what each day counts for, and what still needs an admin.
 *
 * @var array       $cabs
 * @var object|null $cab
 * @var string      $start, $end
 * @var string      $latest   last month that can be opened (Y-m)
 * @var array       $days     CabRecord::days()
 * @var array       $sum      CabRecord::summary()
 * @var array       $cards    the same days in words (CabController::cards)
 * @var bool        $planned  the cab has a rate and times
 * @var array|null  $late     days still waiting in earlier months: n, month
 */
use App\Services\CabService;

$month  = substr($start, 0, 7);
$today  = date('Y-m-d');
$shift  = fn(int $n): string => date('Y-m', strtotime($start . ' ' . ($n > 0 ? '+' : '') . $n . ' month'));
$link   = fn(string $m): string => '/cabs?cab=' . (int) ($cab->id ?? 0) . '&month=' . $m;
$title  = 'Office Cab';
$action = $cab && $planned && $month <= date('Y-m') ? '<a href="/cabs/invoices/new?cab=' . (int) $cab->id . '&month=' . $month . '" class="cab-btn go"><span class="material-symbols-outlined">receipt_long</span> Make invoice</a>' : '';
require __DIR__ . '/_top.php';
$ICON = ['full' => 'check', 'none' => 'close', 'check' => 'schedule', 'missing' => 'edit_calendar', 'off' => 'weekend', 'holiday' => 'celebration', 'open' => 'airport_shuttle'];
$live = array_filter($cabs, fn($c) => $c->active);
?>
<?php if (!$cab): ?>
  <div class="cab-card cab-empty">
    <span class="material-symbols-outlined">airport_shuttle</span>
    <h2>Start by adding the cab</h2>
    <p>Add the cab with its daily rate, times and driver. The driver fills in each day on their phone, and it shows up here.</p>
    <a href="/cabs/cab/new" class="cab-btn go"><span class="material-symbols-outlined">add</span> Add the cab</a>
  </div>
<?php else: ?>
  <?php if ($vendorWaits = \App\Services\CabVendors::pending()): ?>
  <div class="cab-msg note"><span class="material-symbols-outlined">storefront</span><span><?= $vendorWaits === 1 ? '1 thing' : $vendorWaits . ' things' ?> from the cab vendor <?= $vendorWaits === 1 ? 'needs' : 'need' ?> you. <a class="cab-link" href="/cabs/vendor">Open</a></span></div>
  <?php endif; ?>
  <?php if (count($live) > 1 || !$cab->active): ?>
  <nav class="cab-chips" aria-label="Choose a cab">
    <?php foreach ($cabs as $c): if (!$c->active && (int) $c->id !== (int) $cab->id) continue; ?>
    <a href="/cabs?cab=<?= (int) $c->id ?>&month=<?= $month ?>"<?= (int) $c->id === (int) $cab->id ? ' aria-current="true"' : '' ?>><?= $h(CabService::cabLabel($c)) ?><?= $c->active ? '' : ', not in use' ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <?php if (!$planned): ?>
  <div class="cab-card cab-empty">
    <span class="material-symbols-outlined">schedule</span>
    <h2>Set the rate and times for this cab</h2>
    <p>The cab is now paid per day. Add the rate for a day and the pick-up and drop times, then the driver can start filling in days.</p>
    <a href="/cabs/cab/<?= (int) $cab->id ?>" class="cab-btn go">Set rate and times</a>
  </div>
  <?php else: ?>
  <div class="cab-bar">
    <div class="flex items-center gap-2">
      <a class="cab-btn icon" href="<?= $link($shift(-1)) ?>" aria-label="Previous month"><span class="material-symbols-outlined">chevron_left</span></a>
      <h2><?= $h(CabService::nice($start, 'F Y')) ?></h2>
      <?php if ($shift(1) <= $latest): ?><a class="cab-btn icon" href="<?= $link($shift(1)) ?>" aria-label="Next month"><span class="material-symbols-outlined">chevron_right</span></a><?php endif; ?>
      <?php if ($month !== date('Y-m')): ?><a class="cab-btn" href="<?= $link(date('Y-m')) ?>">This month</a><?php endif; ?>
    </div>
    <button type="button" class="cab-btn" data-open="cab-many"><span class="material-symbols-outlined">date_range</span> Change several days</button>
  </div>

  <?php if ($late): ?>
  <div class="cab-msg note"><span class="material-symbols-outlined">schedule</span><span><?= $late['n'] === 1 ? '1 earlier day still needs' : $late['n'] . ' earlier days still need' ?> you. <a class="cab-link" href="<?= $link($late['month']) ?>">Open <?= $h(CabService::nice($late['month'] . '-01', 'F')) ?></a></span></div>
  <?php endif; ?>

  <div class="cab-stats">
    <div class="cab-card"><b><?= $sum['full'] ?></b>Full days</div>
    <div class="cab-card"><b><?= $sum['half'] ?></b>Half days</div>
    <div class="cab-card"><b><?= count($sum['need']) ?></b>Need you</div>
    <div class="cab-card"><b><?= CabService::inr($sum['money']) ?></b>To pay for <?= CabService::dayCount($sum['share']) ?> <?= $sum['share'] === 1.0 ? 'day' : 'days' ?></div>
  </div>

  <?php if ($sum['need']):
      // A long run of empty days would push the calendar off the screen: say it once instead
      $empty  = array_values(array_filter($sum['need'], fn($d) => $cards[$d]['status'] === 'missing'));
      $fold   = count($empty) > 3;
      $hidden = fn(string $d): string => '<input type="hidden" name="csrf_token" value="' . $h($csrf) . '"><input type="hidden" name="cab" value="' . (int) $cab->id . '"><input type="hidden" name="day" value="' . $d . '"><input type="hidden" name="seen" value="' . $cards[$d]['mark'] . '">'; ?>
  <section class="cab-card cab-need" aria-labelledby="need-h">
    <h2 id="need-h">Needs you</h2>
    <?php if ($fold): ?>
    <div class="r">
      <p><b><?= count($empty) ?> days are not filled in</b><span><?= $h(CabService::dayList($empty, 8)) ?>. Click a day below, or fill in several at once.</span></p>
      <span class="act"><button type="button" class="cab-btn" data-open="cab-many" data-set="<?= $empty[0] ?>|<?= end($empty) ?>">Fill in several days</button></span>
    </div>
    <?php endif; ?>
    <?php foreach ($sum['need'] as $d): $c = $cards[$d]; if ($fold && $c['status'] === 'missing') continue; ?>
    <form method="post" action="/cabs/day" class="r">
      <?= $hidden($d) ?>
      <p><b><?= $h($c['title']) ?></b><span><?= $c['status'] === 'missing' ? ($c['answered'] ? $h('Only partly filled in. Pick-up: ' . lcfirst($c['pick']) . '. Drop: ' . lcfirst($c['drop']) . '.') : "The driver hasn't filled this day in.") : $h(trim($c['what'] . ' ' . implode(' ', $c['why']))) ?></span></p>
      <span class="act">
        <button type="button" class="cab-btn" data-day="<?= $d ?>"><?= $c['status'] === 'missing' ? 'Fill it in' : 'Change' ?></button>
        <?php if ($c['status'] === 'check' && $c['oneway']): ?>
        <button class="cab-btn" name="do" value="half">Half day</button><button class="cab-btn" name="do" value="full">Full day</button>
        <?php elseif ($c['status'] === 'check'): ?>
        <button class="cab-btn go" name="do" value="<?= $c['ran'] ? 'full' : 'none' ?>">Approve</button>
        <?php endif; ?>
      </span>
    </form>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <div class="cab-cal" id="cab-cal">
    <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $w): ?><span aria-hidden="true"><?= $w ?></span><?php endforeach; ?>
    <?php for ($i = (int) CabService::nice($start, 'w'); $i > 0; $i--): ?><i></i><?php endfor; ?>
    <?php foreach ($days as $d => $x): $c = $cards[$d]; ?>
    <button type="button" data-day="<?= $d ?>" class="<?= $x['status'] ?><?= $d === $today ? ' now' : '' ?><?= $x['lock'] ? ' billed' : '' ?>"<?= $x['state'] === 'before' && !$x['lock'] ? ' disabled' : '' ?> aria-label="<?= $h($c['title'] . ': ' . ($c['label'] !== '' ? $c['label'] : ($c['small'] !== '' ? $c['small'] : 'nothing yet')) . ($x['lock'] ? ', billed' : '')) ?>">
      <b><?= CabService::nice($d, 'j') ?><?php if ($x['lock']): ?><span class="material-symbols-outlined" aria-hidden="true">lock</span><?php endif; ?></b>
      <?php if (isset($ICON[$x['status']])): ?><span class="material-symbols-outlined ic" aria-hidden="true"><?= $ICON[$x['status']] ?></span><?php elseif ($x['status'] === 'half'): ?><span class="ic" aria-hidden="true">½</span><?php endif; ?>
      <em><?= $h($c['label']) ?></em><?php if ($c['small'] !== ''): ?><small><?= $h($c['small']) ?></small><?php endif; ?>
    </button>
    <?php endforeach; ?>
  </div>
  <p class="cab-muted mt-4" style="font-size:14px">Click a day to change it. A cab day is the pick-up and the drop after it, so a drop the next morning belongs to the day before.</p>

  <dialog class="cab-dialog wide" id="cab-day"><form method="post" action="/cabs/day" class="cab-form">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="cab" value="<?= (int) $cab->id ?>"><input type="hidden" name="day"><input type="hidden" name="seen">
    <div><div class="cab-dh"><h2 data-x="title"></h2><button type="button" class="cab-btn icon" data-close aria-label="Close"><span class="material-symbols-outlined">close</span></button></div><p class="cab-muted" data-x="due"></p></div>
    <dl class="cab-facts" data-x="facts"><div><dt>Pick-up</dt><dd data-x="pick"></dd></div><div><dt>Drop</dt><dd data-x="drop"></dd></div></dl>
    <p class="cab-why" data-x="why"></p>
    <p data-x="by"></p>
    <p data-x="lock"><a class="cab-link" href="#"></a></p>
    <div data-x="settle" class="cab-f"><span class="lab">What does this day count for?</span>
      <div class="cab-seg3"><button name="do" value="full">Full day</button><button name="do" value="half">Half day</button><button name="do" value="none">No cab</button></div>
      <input class="cab-in mt-3" name="note" maxlength="200" placeholder="Note (optional)" aria-label="Note">
      <button class="cab-link mt-3" name="do" value="undo" data-x="undo"></button>
    </div>
    <div data-x="plan" class="cab-f"><span class="lab">Was the cab meant to run?</span>
      <div class="cab-seg3"><button name="do" value="normal">Yes, it runs</button><button name="do" value="off">Day off</button><button type="button" data-show="holiday">Holiday</button></div>
      <div class="cab-more" data-more="holiday" hidden><input class="cab-in" name="name" maxlength="80" placeholder="Diwali" aria-label="Name of the holiday"><button class="cab-btn" name="do" value="holiday">Save holiday</button></div>
      <button type="button" class="cab-link mt-3" data-show="times">Different times on this day</button>
      <div class="cab-more three" data-more="times" hidden>
        <label>From home<input type="time" class="cab-in" name="pick_time"></label><label>Back home<input type="time" class="cab-in" name="drop_time"></label>
        <label>Back home is<select class="cab-in" name="drop_next_day"><option value="1">Next day</option><option value="0">Same day</option></select></label>
        <button class="cab-btn" name="do" value="times">Save times</button>
      </div>
    </div>
  </form></dialog>

  <?php $any = null; foreach ($cards as $c) if ($c['times']) $any = $c['times']; ?>
  <dialog class="cab-dialog wide" id="cab-many"><form method="post" action="/cabs/days" class="cab-form">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="cab" value="<?= (int) $cab->id ?>"><input type="hidden" name="month" value="<?= $month ?>">
    <div><div class="cab-dh"><h2>Change several days</h2><button type="button" class="cab-btn icon" data-close aria-label="Close"><span class="material-symbols-outlined">close</span></button></div></div>
    <div class="cab-two"><div class="cab-f"><label for="s-from">First day</label><input type="date" id="s-from" name="from" class="cab-in" data-today="<?= $today ?>" value="<?= $month === date('Y-m') ? $today : $start ?>" required></div>
      <div class="cab-f"><label for="s-to">Last day</label><input type="date" id="s-to" name="to" class="cab-in" value="<?= $month === date('Y-m') ? $today : $end ?>" required></div></div>
    <p class="cab-span" id="s-span" role="status"></p>
    <div class="cab-f" data-side="past"><span class="lab">Did the cab run on these days?</span>
      <div class="cab-seg3 pair"><button name="do" value="full">Yes, full days</button><button name="do" value="none">No cab</button></div></div>
    <div class="cab-f" data-side="next"><span class="lab">Will the cab run on these days?</span>
      <div class="cab-seg3"><button name="do" value="normal">Yes, it runs</button><button name="do" value="off">Days off</button><button type="button" data-show="s-holiday">Holiday</button></div>
      <div class="cab-more" data-more="s-holiday" hidden><input class="cab-in" name="name" maxlength="80" placeholder="Diwali" aria-label="Name of the holiday"><button class="cab-btn" name="do" value="holiday">Save holiday</button></div>
      <button type="button" class="cab-link mt-3" data-show="s-times">At different times</button>
      <div class="cab-more three" data-more="s-times" hidden>
        <label>From home<input type="time" class="cab-in" name="pick_time" value="<?= $any[0] ?? '' ?>"></label><label>Back home<input type="time" class="cab-in" name="drop_time" value="<?= $any[1] ?? '' ?>"></label>
        <label>Back home is<select class="cab-in" name="drop_next_day"><option value="1"<?= ($any[2] ?? 1) ? ' selected' : '' ?>>Next day</option><option value="0"<?= ($any[2] ?? 1) ? '' : ' selected' ?>>Same day</option></select></label>
        <button class="cab-btn" name="do" value="times">The cab runs at these times</button>
      </div></div>
    <p class="cab-muted" style="font-size:14px">Billed days, and days that are already filled in, stay as they are.</p>
  </form></dialog>
  <script type="application/json" id="cab-cards"><?= json_encode($cards, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
