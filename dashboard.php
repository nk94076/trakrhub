<?php
require __DIR__ . '/required/ui.php';
require __DIR__ . '/required/widgets.php';
$me = require_login();
$reg = widget_registry();
$mine = array_filter(user_widgets((int) $me['id']));

ui_header('Dashboard', 'dashboard');
$hour = (int) date('G');
page_head(($hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening')) . ', ' . explode(' ', display_name($me))[0],
          'Today, yesterday and this month at a glance.',
          '<a class="btn ghost" href="' . url('settings/widgets.php') . '">' . icon('edit') . 'Customize widgets</a>'
          . '<a class="btn ghost" href="' . url('reports/performance.php') . '">' . icon('bars') . 'Performance report</a>', true, ' <span class="wave-hand" aria-hidden="true">&#128075;</span>');

[$w, $t, $p] = scope('c');
$hasLinks = (int) (db_one("SELECT COUNT(*) n FROM campaigns c WHERE $w", $t, $p)['n'] ?? 0);
if (!$hasLinks): ?>
<section class="panel"><div class="empty"><?= empty_art() ?><h3>Create your first link</h3>
  <p>Give it a name and your landing page URL. Then use its tracking link, or paste its template in Google Ads.</p>
  <a class="btn" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>New link</a></div></section>
<?php endif; ?>

<div class="wgrid">
<?php foreach ($mine as $key => $_):
    [$title, , $span, , $fn] = $reg[$key];
    $html = $fn === 'w_stat' ? w_stat($key, $title) : $fn();
    $cls = $fn === 'w_stat' ? 'wcard' : 'panel wpanel'; ?>
  <section class="<?= $cls ?> span-<?= (int) $span ?>" data-widget="<?= h($key) ?>"><?= $html ?></section>
<?php endforeach; ?>
</div>
<?php if (!$mine): ?>
  <section class="panel"><div class="empty"><h3>All widgets are hidden</h3><p>Turn some back on to see your numbers here.</p><a class="btn" href="<?= url('settings/widgets.php') ?>">Customize widgets</a></div></section>
<?php endif; ?>
<p style="text-align:center;margin:8px 0 0"><a class="btn ghost" href="<?= url('settings/widgets.php') ?>"><?= icon('edit') ?>Customize widgets</a></p>
<?php
$last = (int) ($GLOBALS['live_last_id'] ?? 0);
ui_footer(<<<JS
document.querySelectorAll('.wtabs a').forEach(function (a) {
  a.addEventListener('click', function (e) {
    e.preventDefault(); var g = a.parentNode;
    g.querySelectorAll('a').forEach(function (x) { x.classList.remove('on'); document.getElementById(x.dataset.tab).hidden = true; });
    a.classList.add('on'); document.getElementById(a.dataset.tab).hidden = false;
  });
});
(function () {
  var ul = document.getElementById('stream'); if (!ul) return; var last = {$last};
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function poll() {
    fetch('/api/live.php?after=' + last, {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (rows) {
      if (!rows.length) return; var e = document.getElementById('stream-empty'); if (e) e.remove();
      rows.reverse().forEach(function (c) {
        last = Math.max(last, c.id); var li = document.createElement('li'); li.className = 'new';
        li.innerHTML = '<span class="src ' + (c.g ? 'g' : 'd') + '">' + (c.g ? 'G' : 'D') + '</span><div class="what"><b>' + esc(c.link) + '</b><span>' + esc(c.meta) + (c.bot ? ' (bot)' : '') + '</span></div><time>' + esc(c.time) + '</time>';
        ul.insertBefore(li, ul.firstChild);
      });
      while (ul.children.length > 30) ul.removeChild(ul.lastChild);
    }).catch(function () {});
  }
  setInterval(function () { if (!document.hidden) poll(); }, 10000);
})();
JS);
