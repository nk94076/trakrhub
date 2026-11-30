<?php
/* Create (no id) or edit (?id=) a tracking link. */
require __DIR__ . '/../required/ui.php';
$me = require_login();

$id   = (int) ($_GET['id'] ?? 0);
$link = $id ? load_link($id) : null;
$vals = [
    'campaign_name' => $link['campaign_name'] ?? '',
    'main_url'      => $link['main_url'] ?? '',
    'gclid_param'   => $link['gclid_param'] ?? '',
    'blocked_params'=> $link['blocked_params'] ?? '',
    'description'   => $link['description'] ?? '',
    'status'        => $link ? (($link['status'] ?? '') === 'active' ? 'active' : 'paused') : 'active',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach (array_keys($vals) as $k) $vals[$k] = trim((string) ($_POST[$k] ?? ''));
    $vals['status'] = $vals['status'] === 'paused' ? 'paused' : 'active';
    $vals['gclid_param'] = preg_replace('/[^A-Za-z0-9_\-]/', '', $vals['gclid_param']);
    $vals['blocked_params'] = implode(',', array_filter(array_map(fn($x) => preg_replace('/[^A-Za-z0-9_\-]/', '', trim($x)), explode(',', $vals['blocked_params']))));

    if ($vals['campaign_name'] === '') $errors['campaign_name'] = 'Give the link a name.';
    if (!preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $vals['main_url'])) $errors['main_url'] = 'Enter a full URL starting with https://';

    if (!$errors) {
        $cols = table_columns('campaigns');
        $data = [
            'campaign_name' => $vals['campaign_name'], 'main_url' => $vals['main_url'], 'gclid_param' => $vals['gclid_param'],
            'blocked_params' => $vals['blocked_params'], 'description' => $vals['description'], 'status' => $vals['status'],
        ];
        if (!$link) {
            // Neutral values for legacy columns (no safe URL, no targeting, plain 302).
            $data += ['user_id' => (int) $me['id'], 'safe_url' => '', 'google_pixel' => '', 'facebook_pixel' => '', 'note' => '',
                      'category' => '', 'kpi' => '', 'terms_conditions' => '', 'require_tnc' => 0, 'devices' => 'all',
                      'os' => 'all', 'redirect_type' => '302', 'custom_url' => ''];
        }
        $data = array_intersect_key($data, array_flip($cols));
        $types = implode('', array_map(fn($v) => is_int($v) ? 'i' : 's', $data));
        if ($link) {
            $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($data)));
            $ok = db_exec("UPDATE campaigns SET $set WHERE id = ?", $types . 'i', array_merge(array_values($data), [$id]));
            $newId = $id;
        } else {
            $ok = db_exec("INSERT INTO campaigns (`" . implode('`,`', array_keys($data)) . "`) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")", $types, array_values($data));
            global $conn; $newId = (int) $conn->insert_id;
        }
        if ($ok) {
            flash($link ? 'Link saved.' : 'Link created. Copy your tracking link or Google Ads template below.');
            redirect('links/view.php?id=' . $newId);
        }
        $errors['_'] = 'Could not save the link. Please try again.';
    }
}

ui_header($link ? 'Edit link' : 'New link', 'links');
page_head($link ? 'Edit link' : 'New link', $link ? 'Changes apply to the next click.' : 'Takes about a minute. You can change everything later.');
$err = fn($k) => isset($errors[$k]) ? '<div class="error">' . h($errors[$k]) . '</div>' : '';
$base = tracker_base_url();
?>
<?php if (isset($errors['_'])): ?><div class="flash err"><?= h($errors['_']) ?></div><?php endif; ?>
<div class="cols c-form">
  <section class="panel">
    <form method="post" class="panel-body" id="linkForm">
      <?= csrf_field() ?>
      <div class="field">
        <label for="n">Link name</label>
        <input type="text" id="n" name="campaign_name" value="<?= h($vals['campaign_name']) ?>" placeholder="Flipkart Home Decor, Search India" required class="<?= isset($errors['campaign_name']) ? 'has-err' : '' ?>">
        <div class="help">Only you see this. Name it so you recognise it in reports.</div><?= $err('campaign_name') ?>
      </div>
      <div class="field">
        <label for="u">Destination URL</label>
        <input type="url" id="u" name="main_url" value="<?= h($vals['main_url']) ?>" placeholder="https://www.example.com/landing-page" required class="<?= isset($errors['main_url']) ? 'has-err' : '' ?>">
        <div class="help">Where people go when they click your tracking link. Google Ads clicks always go to the ad's Final URL instead.</div><?= $err('main_url') ?>
      </div>
      <div class="field">
        <span class="lbl-strong">Status</span>
        <div class="seg" role="radiogroup">
          <label style="margin:0"><input type="radio" name="status" value="active" <?= $vals['status'] === 'active' ? 'checked' : '' ?> hidden><a class="<?= $vals['status'] === 'active' ? 'on' : '' ?>" onclick="pick(this)">Active</a></label>
          <label style="margin:0"><input type="radio" name="status" value="paused" <?= $vals['status'] === 'paused' ? 'checked' : '' ?> hidden><a class="<?= $vals['status'] === 'paused' ? 'on' : '' ?>" onclick="pick(this)">Paused</a></label>
        </div>
        <div class="help">A paused tracking link shows "not active". Google Ads clicks keep working.</div>
      </div>
      <details class="more" <?= ($vals['gclid_param'] || $vals['blocked_params'] || $vals['description']) ? 'open' : '' ?>>
        <summary>Affiliate and advanced settings</summary>
        <div class="field" style="margin-top:16px">
          <label for="g">Affiliate sub-ID parameter</label>
          <input type="text" id="g" name="gclid_param" value="<?= h($vals['gclid_param']) ?>" placeholder="subId1, aff_sub, sub1" style="max-width:280px">
          <div class="help">The parameter your affiliate network uses for your own IDs. We'll show the Final URL suffix that sends the Google click ID to it.</div>
        </div>
        <div class="field">
          <label for="b">Remove these parameters</label>
          <input type="text" id="b" name="blocked_params" value="<?= h($vals['blocked_params']) ?>" placeholder="fbclid, utm_source">
          <div class="help">Tracking links pass incoming parameters on to the destination. List any you want removed, separated by commas.</div>
        </div>
        <div class="field">
          <label for="d">Notes</label>
          <textarea id="d" name="description" rows="2" placeholder="Payout, network, anything to remember"><?= h($vals['description']) ?></textarea>
        </div>
      </details>
      <div class="actions" style="margin-top:20px">
        <button class="btn"><?= $link ? 'Save changes' : 'Create link' ?></button>
        <a class="btn ghost" href="<?= url($link ? 'links/view.php?id=' . $id : 'links/') ?>">Cancel</a>
      </div>
    </form>
  </section>

  <aside>
    <section class="panel">
      <div class="panel-head"><div><h2>How the click travels</h2><p>Every click is recorded, then sent on with one redirect.</p></div></div>
      <div class="route" style="grid-template-columns:1fr;justify-items:stretch">
        <div class="node"><div class="t">Visitor clicks</div><div class="v">Your ad, post or message</div></div>
        <div class="wire" style="width:2px;height:18px;justify-self:center;background:repeating-linear-gradient(180deg,var(--brand) 0 6px,transparent 6px 11px)"></div>
        <div class="node core"><div class="t">AdsTrackio records it</div><div class="v"><?= h(parse_url($base, PHP_URL_HOST)) ?></div></div>
        <div class="wire" style="width:2px;height:18px;justify-self:center;background:repeating-linear-gradient(180deg,var(--brand) 0 6px,transparent 6px 11px)"></div>
        <div class="node"><div class="t">Lands on</div><div class="v" id="pvDest"><?= h($vals['main_url'] ?: 'Your destination URL') ?></div></div>
      </div>
      <div class="panel-body">
        <p class="small" style="margin:0 0 12px">After you save, you get two links on the next screen:</p>
        <dl class="kv" style="grid-template-columns:150px 1fr">
          <dt>Tracking link</dt><dd>For Facebook, Instagram, Telegram, WhatsApp, email and websites.</dd>
          <dt>Google Ads template</dt><dd>Paste once in your campaign settings. Every ad click is tracked.</dd>
        </dl>
      </div>
    </section>
    <?php if ($link): ?>
    <section class="panel">
      <div class="panel-head"><div><h2>Delete this link</h2><p>The tracking link stops working and its clicks leave your reports. To stop it for a while, pause it instead.</p></div></div>
      <div class="panel-body"><form method="post" action="<?= url('links/action.php') ?>" data-confirm="Delete this link? The tracking link stops working right away.">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="delete">
        <button class="btn danger">Delete link</button></form></div>
    </section>
    <?php endif; ?>
  </aside>
</div>
<?php ui_footer(<<<'JS'
function pick(a){a.closest('.seg').querySelectorAll('a').forEach(function(x){x.classList.remove('on')});a.classList.add('on');a.previousElementSibling.checked=true;}
var u=document.getElementById('u'),pv=document.getElementById('pvDest');u.addEventListener('input',function(){pv.textContent=u.value||'Your destination URL';});
JS);
