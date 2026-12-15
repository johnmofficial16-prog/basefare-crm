<?php
/**
 * Make a bill: choices on the left, the finished document on the right as you go.
 *
 * @var string $start, $end   starting dates
 * @var array  $cabs, $users
 * @var string $kind          owner | staff
 * @var string $pick          preselected cab or person
 */
use App\Services\CabService;

$css    = ['assets/css/cab-doc.css'];
$title  = 'Make invoice';
$sub    = 'Choose who it is for. The bill fills itself in from the cab record.';
$action = '<a href="/cabs/invoices" class="cab-btn"><span class="material-symbols-outlined">arrow_back</span> All invoices</a>';
require __DIR__ . '/_top.php';
?>
<?php if (!$users): ?>
  <div class="cab-card cab-empty"><span class="material-symbols-outlined">group_add</span><h2>Add the cab users first</h2><p>A bill is made from the days marked for each person.</p><a href="/cabs/users" class="cab-btn go">Open cab users</a></div>
<?php else: ?>
  <div class="cab-make">
    <form class="cab-card cab-form p-6" id="cab-make" autocomplete="off">
      <div class="cab-f"><span class="lab">What are you making?</span>
        <div class="cab-pick">
          <input type="radio" name="kind" value="owner" id="k-owner"<?= $kind === 'owner' ? ' checked' : '' ?>><label for="k-owner">Cab owner's bill</label>
          <input type="radio" name="kind" value="staff" id="k-staff"<?= $kind === 'staff' ? ' checked' : '' ?>><label for="k-staff">Staff invoice</label>
        </div>
      </div>
      <div class="cab-f" data-for="owner"<?= $kind === 'staff' ? ' hidden' : '' ?>><label for="m-cab">Cab</label>
        <select id="m-cab" class="cab-in">
          <?php foreach ($cabs as $c): ?><option value="<?= (int) $c->id ?>"<?= $kind === 'owner' && $pick === (string) $c->id ? ' selected' : '' ?>><?= $h(CabService::cabLabel($c)) ?><?= $c->active ? '' : ', not in use' ?></option><?php endforeach; ?>
        </select></div>
      <div class="cab-f" data-for="staff"<?= $kind === 'staff' ? '' : ' hidden' ?>><label for="m-user">Who is it for?</label>
        <select id="m-user" class="cab-in">
          <option value="all">Everyone, one invoice each</option>
          <?php foreach ($users as $u): ?><option value="<?= (int) $u->id ?>"<?= $kind === 'staff' && $pick === (string) $u->id ? ' selected' : '' ?>><?= $h($u->name) ?></option><?php endforeach; ?>
        </select></div>
      <div class="cab-f"><label for="m-month">Month</label><input type="month" id="m-month" class="cab-in" value="<?= substr($start, 0, 7) ?>" max="<?= date('Y-m') ?>"></div>
      <div class="cab-two" style="gap:12px">
        <div class="cab-f"><label for="m-start">From</label><input type="date" id="m-start" class="cab-in" value="<?= $start ?>" max="<?= date('Y-m-d') ?>"></div>
        <div class="cab-f"><label for="m-end">To</label><input type="date" id="m-end" class="cab-in" value="<?= $end ?>" max="<?= date('Y-m-d') ?>"></div>
      </div>
      <div class="cab-f" data-single><span class="lab">Extra charges or deductions <span class="opt">(optional)</span></span>
        <div id="m-extras"></div>
        <button type="button" class="cab-link" id="m-add"><span class="material-symbols-outlined" style="font-size:19px;vertical-align:-4px">add</span> Add an amount</button>
        <small>Toll, parking, or an advance already paid. Use a minus sign to take money off.</small>
      </div>
      <div class="cab-f"><label for="m-notes">Note on the bill <span class="opt">(optional)</span></label><textarea id="m-notes" class="cab-in" maxlength="600"></textarea></div>
      <button class="cab-btn go" id="m-save" style="width:100%" disabled>Save the bill</button>
      <p class="cab-muted" style="font-size:14px;margin-top:-6px">Saving locks these days, so the record always matches the bill.</p>
    </form>
    <div style="min-width:0">
      <div class="cab-msg bad" id="m-error" role="alert" hidden><span class="material-symbols-outlined">error</span><span></span></div>
      <div class="cab-msg note" id="m-gaps" hidden><span class="material-symbols-outlined">edit_calendar</span><span></span></div>
      <div class="cab-paper" id="m-paper"><p class="cab-muted" style="padding:60px 0;text-align:center">Working out the bill…</p></div>
    </div>
  </div>
<?php endif; ?>
</main>
</body>
</html>
