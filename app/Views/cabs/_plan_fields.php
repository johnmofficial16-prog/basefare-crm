<?php
/**
 * Rate, times and usual days off. Shared by "Add a cab" and the cab's own page.
 *
 * @var callable $g      current value of a field, escaped
 * @var array    $offs   ticked weekdays, as strings
 * @var string   $fromHint
 */
?>
    <div class="cab-two">
      <div class="cab-f"><label for="p-rate">Rate for a full day</label><div class="cab-rs"><input id="p-rate" name="rate" class="cab-in" inputmode="decimal" value="<?= $g('rate') ?>" placeholder="1500" required></div><small>For the whole cab, however many people ride.</small></div>
      <div class="cab-f"><label for="p-from">Starts from</label><input type="date" id="p-from" name="from_date" class="cab-in" value="<?= $g('from_date') ?>" required><small><?= $fromHint ?></small></div>
    </div>
    <div class="cab-three">
      <div class="cab-f"><label for="p-pick">Pick-up time</label><input type="time" id="p-pick" name="pick_time" class="cab-in" value="<?= substr($g('pick_time'), 0, 5) ?>" required><small>From home to the office.</small></div>
      <div class="cab-f"><label for="p-drop">Drop time</label><input type="time" id="p-drop" name="drop_time" class="cab-in" value="<?= substr($g('drop_time'), 0, 5) ?>" required><small>From the office back home.</small></div>
      <div class="cab-f"><label for="p-next">The drop is on the</label><select id="p-next" name="drop_next_day" class="cab-in"><option value="1"<?= $g('drop_next_day') !== '0' ? ' selected' : '' ?>>Next day</option><option value="0"<?= $g('drop_next_day') === '0' ? ' selected' : '' ?>>Same day</option></select></div>
    </div>
    <fieldset class="cab-f"><legend class="lab">Usual days off <span class="opt">(optional)</span></legend>
      <div class="cab-week">
        <?php foreach (\App\Services\CabRecord::WEEK as $__i => $__w): ?>
        <label><input type="checkbox" name="off_days[]" value="<?= $__i ?>"<?= in_array((string) $__i, $offs, true) ? ' checked' : '' ?>><span><?= substr($__w, 0, 3) ?></span></label>
        <?php endforeach; ?>
      </div>
      <small>If the days off change every week, leave this empty and mark them on the Cab record.</small>
    </fieldset>
