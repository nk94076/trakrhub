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

ui_header($link ? 'Edit link' : 'Create link', $link ? 'links' : 'links-new', $link ? $link['campaign_name'] : 'One link per offer or landing page');
$err = fn($k) => isset($errors[$k]) ? '<div class="help" style="color:var(--bad)">' . h($errors[$k]) . '</div>' : '';
?>
<?php if (isset($errors['_'])): ?><div class="flash err"><?= h($errors['_']) ?></div><?php endif; ?>
<div class="card form">
  <form method="post">
    <?= csrf_field() ?>
    <div class="field">
      <label for="n">Link name</label>
      <input type="text" id="n" name="campaign_name" value="<?= h($vals['campaign_name']) ?>" placeholder="e.g. Flipkart Home Decor – Search" required>
      <div class="help">Only you see this. Use something you will recognise in reports.</div><?= $err('campaign_name') ?>
    </div>
    <div class="field">
      <label for="u">Destination URL</label>
      <input type="url" id="u" name="main_url" value="<?= h($vals['main_url']) ?>" placeholder="https://www.example.com/landing-page" required>
      <div class="help">Where visitors go when they click your <b>tracking link</b>. For Google Ads, visitors always go to the ad's Final URL instead.</div><?= $err('main_url') ?>
    </div>
    <div class="field">
      <label>Status</label>
      <select name="status" style="max-width:240px">
        <option value="active" <?= $vals['status'] === 'active' ? 'selected' : '' ?>>Active – link works</option>
        <option value="paused" <?= $vals['status'] === 'paused' ? 'selected' : '' ?>>Paused – tracking link shows "not active"</option>
      </select>
      <div class="help">Pausing never breaks Google Ads clicks; they always reach the Final URL.</div>
    </div>
    <details class="adv" <?= ($vals['gclid_param'] || $vals['blocked_params'] || $vals['description']) ? 'open' : '' ?>>
      <summary>Optional settings</summary>
      <div class="field" style="margin-top:14px">
        <label for="g">Affiliate sub-ID parameter</label>
        <input type="text" id="g" name="gclid_param" value="<?= h($vals['gclid_param']) ?>" placeholder="e.g. subId1, aff_sub, sub1" style="max-width:300px">
        <div class="help">If your affiliate network accepts a sub-ID, we show you the exact Final URL suffix to send the Google click ID to it.</div>
      </div>
      <div class="field">
        <label for="b">Don't pass these parameters</label>
        <input type="text" id="b" name="blocked_params" value="<?= h($vals['blocked_params']) ?>" placeholder="e.g. fbclid, utm_source">
        <div class="help">Tracking links normally pass incoming parameters on to the destination. List any you want to drop, comma separated.</div>
      </div>
      <div class="field" style="margin-bottom:0">
        <label for="d">Notes</label>
        <textarea id="d" name="description" rows="2" placeholder="Anything you want to remember about this link"><?= h($vals['description']) ?></textarea>
      </div>
    </details>
    <div class="actions">
      <button class="btn"><?= $link ? 'Save changes' : 'Create link' ?></button>
      <a class="btn ghost" href="<?= url($link ? 'links/view.php?id=' . $id : 'links/') ?>">Cancel</a>
    </div>
  </form>
</div>
<?php if ($link): ?>
<div class="card form">
  <h2>Delete link</h2>
  <p class="sub">The tracking link stops working and its clicks no longer show in reports. To stop it temporarily, set Status to Paused instead.</p>
  <form method="post" action="<?= url('links/action.php') ?>" data-confirm="Delete this link? The tracking link will stop working.">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="delete">
    <button class="btn danger">Delete link</button>
  </form>
</div>
<?php endif; ?>
<?php ui_footer();
