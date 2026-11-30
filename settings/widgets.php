<?php
require __DIR__ . '/../required/ui.php';
require __DIR__ . '/../required/widgets.php';
$me = require_login();
$uid = (int) $me['id'];
$reg = widget_registry();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    db_exec("DELETE FROM dashboard_widgets WHERE user_id = ?", 'i', [$uid]);
    if (($_POST['do'] ?? '') === 'reset') {
        flash('Dashboard reset to the default layout.');
        redirect('settings/widgets.php');
    }
    $pos = 0;
    foreach ((array) ($_POST['order'] ?? []) as $k) {
        if (!isset($reg[$k])) continue;
        $en = !empty($_POST['on'][$k]) ? 1 : 0;
        db_exec("INSERT INTO dashboard_widgets (user_id, widget, position, enabled) VALUES (?, ?, ?, ?)", 'isii', [$uid, $k, $pos++, $en]);
    }
    flash('Dashboard saved.');
    redirect(isset($_POST['view']) ? 'dashboard.php' : 'settings/widgets.php');
}

$mine = user_widgets($uid);
$sizes = [1 => 'Small', 2 => 'Wide', 3 => 'Full width'];
ui_header('Customize widgets', 'dashboard');
page_head('Customize your dashboard', 'Turn widgets on or off, and drag or use the arrows to change their order.',
          '<a class="btn ghost" href="' . url('dashboard.php') . '">Back to dashboard</a>');
?>
<form method="post" id="wform">
  <?= csrf_field() ?>
  <ul class="wlist" id="wlist">
  <?php $i = 0; foreach ($mine as $k => $en): [$title, $desc, $span] = $reg[$k]; $i++; ?>
    <li class="witem<?= $en ? '' : ' off' ?>" draggable="true" data-key="<?= h($k) ?>">
      <span class="grip" title="Drag to move" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg></span>
      <span class="no"><?= $i ?></span>
      <input type="hidden" name="order[]" value="<?= h($k) ?>">
      <div class="info"><b><?= h($title) ?></b><span><?= h($desc) ?></span></div>
      <span class="size"><?= $sizes[$span] ?></span>
      <div class="mv">
        <button type="button" class="btn ghost icon" data-move="-1" title="Move up" aria-label="Move <?= h($title) ?> up"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 15 6-6 6 6"/></svg></button>
        <button type="button" class="btn ghost icon" data-move="1" title="Move down" aria-label="Move <?= h($title) ?> down"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></button>
      </div>
      <label class="switch<?= $en ? ' on' : '' ?>" title="Show or hide"><input type="checkbox" name="on[<?= h($k) ?>]" value="1" <?= $en ? 'checked' : '' ?> hidden><span class="track"></span><span class="lbl"><?= $en ? 'On' : 'Off' ?></span></label>
    </li>
  <?php endforeach; ?>
  </ul>
  <div class="save-bar">
    <button class="btn primary-lg" name="view" value="1">Save and view dashboard</button>
    <button class="btn ghost">Save</button>
    <span class="spacer" style="flex:1"></span>
    <button class="btn quiet" name="do" value="reset" formnovalidate data-reset>Reset to default</button>
  </div>
</form>
<?php ui_footer(<<<'JS'
(function () {
  var list = document.getElementById('wlist'), dragged = null;
  function renumber() { list.querySelectorAll('.witem').forEach(function (li, i) { li.querySelector('.no').textContent = i + 1; }); }
  list.addEventListener('click', function (e) {
    var b = e.target.closest('[data-move]'); if (!b) return;
    var li = b.closest('.witem'), d = +b.dataset.move;
    if (d < 0 && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
    if (d > 0 && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
    renumber(); b.focus();
  });
  list.addEventListener('change', function (e) {
    var c = e.target; if (c.type !== 'checkbox') return;
    var sw = c.closest('.switch'), li = c.closest('.witem');
    sw.classList.toggle('on', c.checked); sw.querySelector('.lbl').textContent = c.checked ? 'On' : 'Off'; li.classList.toggle('off', !c.checked);
  });
  list.addEventListener('dragstart', function (e) { dragged = e.target.closest('.witem'); if (dragged) { dragged.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; } });
  list.addEventListener('dragend', function () { if (dragged) dragged.classList.remove('dragging'); dragged = null; renumber(); });
  list.addEventListener('dragover', function (e) {
    e.preventDefault(); var over = e.target.closest('.witem'); if (!dragged || !over || over === dragged) return;
    var r = over.getBoundingClientRect(); list.insertBefore(dragged, (e.clientY - r.top) > r.height / 2 ? over.nextSibling : over);
  });
  var rs = document.querySelector('[data-reset]');
  rs.addEventListener('click', function (e) { if (!confirm('Reset your dashboard to the default widgets and order?')) e.preventDefault(); });
})();
JS);
