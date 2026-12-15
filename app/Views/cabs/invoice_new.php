<?php
/**
 * Make a bill: choices on the left, the finished document on the right as you go.
 *
 * @var string $start, $end   dates the form opens with
 * @var array  $cabs
 * @var int    $pick          the cab chosen
 */
use App\Services\CabService;

$css    = ['assets/css/cab-doc.css'];
$title  = 'Make invoice';
$sub    = 'The bill fills itself in from the cab record.';
$action = '<a href="/cabs/invoices" class="cab-btn"><span class="material-symbols-outlined">arrow_back</span> All invoices</a>';
require __DIR__ . '/_top.php';
?>
<?php if (!$cabs): ?>
  <div class="cab-card cab-empty"><span class="material-symbols-outlined">airport_shuttle</span><h2>Add the cab first</h2><p>A bill is made from the days the cab ran.</p><a href="/cabs/cab/new" class="cab-btn go">Add the cab</a></div>
<?php else: ?>
  <div class="cab-make">
    <form class="cab-card cab-form p-6" id="cab-make" autocomplete="off">
      <div class="cab-f"><label for="m-cab">Cab</label>
        <select id="m-cab" class="cab-in">
          <?php foreach ($cabs as $c): ?><option value="<?= (int) $c->id ?>"<?= $pick === (int) $c->id ? ' selected' : '' ?>><?= $h(CabService::cabLabel($c)) ?><?= $c->active ? '' : ', not in use' ?></option><?php endforeach; ?>
        </select></div>
      <div class="cab-f"><label for="m-month">Month</label><input type="month" id="m-month" class="cab-in" value="<?= substr($start, 0, 7) ?>" max="<?= date('Y-m') ?>"></div>
      <div class="cab-two" style="gap:12px">
        <div class="cab-f"><label for="m-start">From</label><input type="date" id="m-start" class="cab-in" value="<?= $start ?>" max="<?= date('Y-m-d') ?>"></div>
        <div class="cab-f"><label for="m-end">To</label><input type="date" id="m-end" class="cab-in" value="<?= $end ?>" max="<?= date('Y-m-d') ?>"></div>
      </div>
      <div class="cab-f"><span class="lab">Extra charges or deductions <span class="opt">(optional)</span></span>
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
      <div class="cab-paper" id="m-paper"><p class="cab-muted" style="padding:60px 0;text-align:center">Working out the bill…</p></div>
    </div>
  </div>
<?php endif; ?>
</main>
</body>
</html>
