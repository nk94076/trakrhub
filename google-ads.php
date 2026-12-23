<?php
require __DIR__ . '/required/ui.php';
require_login();
[$w, $t, $p] = scope('c');
$links = db_all("SELECT c.id, c.campaign_name, c.user_id, c.gclid_param, c.main_url, c.preview_url FROM campaigns c WHERE $w ORDER BY c.id DESC", $t, $p);
$id = (int) ($_GET['id'] ?? ($links[0]['id'] ?? 0));
$link = null;
foreach ($links as $l) if ((int) $l['id'] === $id) $link = $l;

ui_header('Google Ads setup', 'camp-google');
page_head('Google Ads setup', 'Track every ad click in three steps. Your ads keep sending people to the same landing pages.');
?>
<?php if (!$links): ?>
  <section class="panel"><div class="empty"><?= empty_art() ?><h3>Create a link first</h3><p>Make one link for each Google Ads campaign. Then come back here for its template.</p><a class="btn" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>New link</a></div></section>
<?php else: ?>
<div class="cols c-main">
  <section class="panel">
    <div class="panel-head"><div><h2>Your tracking template</h2><p>Each link has its own template.</p></div>
      <form method="get" style="margin:0"><select name="id" onchange="this.form.submit()" aria-label="Choose link" style="min-width:260px"><?php foreach ($links as $l): ?><option value="<?= (int) $l['id'] ?>" <?= (int) $l['id'] === $id ? 'selected' : '' ?>><?= h($l['campaign_name']) ?></option><?php endforeach; ?></select><noscript><button class="btn ghost sm">Show</button></noscript></form></div>
    <?php if ($link): ?>
    <div class="panel-body">
      <?= copy_box('tpl', google_template($link), true) ?>
      <ol class="steps" style="margin-top:24px">
        <li><b>Open your campaign settings</b><span>In Google Ads, open Campaigns, click the campaign name, then Settings.</span></li>
        <li><b>Open Campaign URL options</b><span>Scroll to Additional settings and expand Campaign URL options.</span></li>
        <li><b>Paste the template</b><span>Put it in Tracking template. <?= google_final_url_hint($link) ?></span></li>
        <?php if ($link['gclid_param']): ?><li><b>Add the Final URL suffix</b><span>Enter <code><?= h($link['gclid_param']) ?>={gclid}</code> so your affiliate network receives the Google click ID.</span></li><?php endif; ?>
        <li><b>Test and save</b><span>Click Test. Google shows a redirect through <?= h(parse_url(tracker_base_url(), PHP_URL_HOST)) ?> to your Final URL. Then save.</span></li>
      </ol>
    </div>
    <div class="route" style="border-top:1px solid var(--line-2);border-bottom:0">
      <div class="node"><div class="t">Ad click</div><div class="v">Google Ads</div></div><div class="wire"></div>
      <div class="node core"><div class="t">Recorded in the background</div><div class="v"><?= h(parse_url(tracker_base_url(), PHP_URL_HOST)) ?></div></div><div class="wire"></div>
      <div class="node"><div class="t">Visitor lands on</div><div class="v">Your ad's Final URL</div></div>
    </div>
    <?php endif; ?>
  </section>
  <section class="panel">
    <div class="panel-head"><div><h2>Questions</h2></div></div>
    <div class="panel-body"><dl class="kv" style="grid-template-columns:1fr">
      <dt>Where do visitors go?</dt><dd>Always to the ad's Final URL. <?= h(app_brand()) ?> records the click and redirects with one server-side 302.</dd>
      <dt>Does it slow my landing page?</dt><dd>No. With parallel tracking, Google loads the tracker in the background.</dd>
      <dt>How do I avoid "Destination mismatch"?</dt><dd>Keep the Final URL on the same domain as the display URL. Don't use a redirecting affiliate link as the Final URL.</dd>
      <dt>How do I use an affiliate link?</dt><dd>Put it in the campaign's Campaign URL and the product page in Preview URL. If the network is a Google-certified click tracker, the template goes through the affiliate link, and the ad's Final URL must be the same product page. For any other network, send ads to your own page and put the tracking link on its button.</dd>
      <dt>Can I still use UTM tags?</dt><dd>Yes. Add them to the Final URL or Final URL suffix in Google Ads, not to the template.</dd>
      <dt>What if I pause the link?</dt><dd>Ad clicks keep reaching the Final URL. Only the plain tracking link stops.</dd>
    </dl>
    <p class="small" style="margin:16px 0 0">Clicks appear in the <a href="<?= url('reports/clicks.php?source=google') ?>">Click log</a> marked Google Ads.</p></div>
  </section>
</div>
<?php endif; ?>
<?php ui_footer();
