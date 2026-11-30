<?php
require __DIR__ . '/required/ui.php';
require_login();
[$w, $t, $p] = scope('c');
$links = db_all("SELECT c.id, c.campaign_name, c.user_id, c.gclid_param FROM campaigns c WHERE $w ORDER BY c.id DESC", $t, $p);
$id = (int) ($_GET['id'] ?? ($links[0]['id'] ?? 0));
$link = null;
foreach ($links as $l) if ((int) $l['id'] === $id) $link = $l;

ui_header('Google Ads Setup', 'google', 'Track Google Ads clicks in 3 steps');
?>
<?php if (!$links): ?>
  <div class="card empty"><h3>Create a link first</h3><p>Every Google Ads campaign needs its own link in AdsTrackio.</p>
    <a class="btn" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>Create link</a></div>
<?php else: ?>
<div class="card">
  <form method="get" class="filters" style="margin:0">
    <div class="f">Choose the link for this Google Ads campaign
      <select name="id" onchange="this.form.submit()" style="min-width:320px">
        <?php foreach ($links as $l): ?><option value="<?= (int) $l['id'] ?>" <?= (int) $l['id'] === $id ? 'selected' : '' ?>><?= h($l['campaign_name']) ?> (#<?= (int) $l['id'] ?>)</option><?php endforeach; ?>
      </select></div>
    <noscript><button class="btn ghost">Show</button></noscript>
  </form>
</div>

<?php if ($link): ?>
<div class="card">
  <h2>Step 1 – Copy your tracking template</h2>
  <p class="sub">This template is unique to "<?= h($link['campaign_name']) ?>".</p>
  <?= copy_box('tpl', google_template($link)) ?>
</div>

<div class="card">
  <h2>Step 2 – Paste it in Google Ads</h2>
  <ol class="step-list" style="margin-top:12px">
    <li><b>Open your campaign</b><span class="small">Google Ads → Campaigns → click the campaign name → <b>Settings</b>.</span></li>
    <li><b>Open URL options</b><span class="small">Scroll to <b>Additional settings</b> → <b>Campaign URL options</b>.</span></li>
    <li><b>Paste the template</b><span class="small">Paste it in <b>Tracking template</b>. Leave your ads' Final URLs as they are.</span></li>
    <?php if ($link['gclid_param']): ?>
    <li><b>Add the Final URL suffix</b><span class="small">In <b>Final URL suffix</b> enter <code><?= h($link['gclid_param']) ?>={gclid}</code> so your affiliate network receives the Google click ID.</span></li>
    <?php endif; ?>
    <li><b>Test, then save</b><span class="small">Click <b>Test</b>. Google should show a redirect through app.adstrackio.com to your Final URL. Then save.</span></li>
  </ol>
</div>
<?php endif; ?>

<div class="card">
  <h2>Step 3 – Check the clicks</h2>
  <p class="sub">After your ads get clicks, they appear in <a href="<?= url('reports/clicks.php?source=google') ?>">Reports → Clicks</a> marked "Google Ads". Use <a href="<?= url('reports/gclid.php') ?>">GCLID lookup</a> to find a single click.</p>
</div>

<div class="card">
  <h2>Good to know</h2>
  <dl class="kv">
    <dt>Where do visitors go?</dt><dd>Always to the ad's <b>Final URL</b>, with a fast server-side 302 redirect. Google requires this.</dd>
    <dt>Destination mismatch?</dt><dd>Your Final URL must be on the same domain as the display URL and must not redirect to a different domain. Don't use a redirecting affiliate link as the Final URL.</dd>
    <dt>Parallel tracking</dt><dd>Fully supported. Google loads the tracker in the background, so the landing page opens instantly.</dd>
    <dt>Paused links</dt><dd>Google Ads clicks still reach the Final URL. Only the plain tracking link stops.</dd>
    <dt>Can I add UTM tags?</dt><dd>Yes. Put them in the Final URL or Final URL suffix in Google Ads, not in the template.</dd>
  </dl>
</div>
<?php endif; ?>
<?php ui_footer();
