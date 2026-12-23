<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
[$w, $t, $p] = scope('c');
$camps = db_all("SELECT c.id, c.campaign_name FROM campaigns c WHERE $w ORDER BY c.id DESC", $t, $p);
$campIds = array_map(fn($c) => (int) $c['id'], $camps);
$types = ['image' => 'Banner image', 'html' => 'HTML code', 'text' => 'Text / email copy'];
$dir = __DIR__ . '/../uploads/creatives';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? 'add';
    $back = 'links/creatives.php' . (!empty($_POST['back']) ? '?campaign=' . (int) $_POST['back'] : '');
    if (in_array($do, ['delete', 'toggle'], true)) {
        $cr = db_one("SELECT * FROM creatives WHERE id = ?", 'i', [(int) ($_POST['id'] ?? 0)]);
        if ($cr && in_array((int) $cr['campaign_id'], $campIds, true)) {
            if ($do === 'delete') {
                if ($cr['file'] && is_file($dir . '/' . basename($cr['file']))) @unlink($dir . '/' . basename($cr['file']));
                db_exec("DELETE FROM creatives WHERE id = ?", 'i', [(int) $cr['id']]); flash('Creative deleted.');
            } else {
                db_exec("UPDATE creatives SET status = ? WHERE id = ?", 'si', [$cr['status'] === 'active' ? 'paused' : 'active', (int) $cr['id']]); flash('Creative updated.');
            }
        }
        redirect($back);
    }
    $cid = (int) ($_POST['campaign_id'] ?? 0);
    $type = array_key_exists($_POST['type'] ?? '', $types) ? $_POST['type'] : 'image';
    $name = substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
    if (!in_array($cid, $campIds, true)) { flash('Pick one of your campaigns.', 'err'); redirect($back); }
    $file = null; $wd = null; $ht = null; $body = null;
    if ($type === 'image') {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) { flash('Choose an image file (PNG, JPG, GIF or WebP, up to 2 MB).', 'err'); redirect($back); }
        if ($f['size'] > 2 * 1024 * 1024) { flash('Image is larger than 2 MB.', 'err'); redirect($back); }
        $info = @getimagesize($f['tmp_name']);
        $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        if (!$info || !$ext) { flash('That file is not a PNG, JPG, GIF or WebP image.', 'err'); redirect($back); }
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $file = 'c' . $cid . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $file)) { flash('Could not save the image on the server. Check that the uploads folder is writable.', 'err'); redirect($back); }
        [$wd, $ht] = [(int) $info[0], (int) $info[1]];
        if ($name === '') $name = $wd . 'x' . $ht . ' banner';
    } else {
        $body = trim((string) ($_POST['body'] ?? ''));
        if ($body === '') { flash('Paste the ' . ($type === 'html' ? 'HTML code' : 'text') . '.', 'err'); redirect($back); }
        if ($name === '') $name = $type === 'html' ? 'HTML creative' : 'Text creative';
    }
    db_exec("INSERT INTO creatives (campaign_id, type, name, file, width, height, body, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?)",
            'isssiiss', [$cid, $type, $name, $file, $wd, $ht, $body, date('Y-m-d H:i:s')]);
    flash('Creative added. Publishers with access to the campaign can use it now.');
    redirect('links/creatives.php?campaign=' . $cid);
}

$filter = (int) ($_GET['campaign'] ?? 0);
$in = $campIds ? implode(',', $campIds) : '0';
$rows = db_all("SELECT cr.*, c.campaign_name FROM creatives cr JOIN campaigns c ON c.id = cr.campaign_id WHERE cr.campaign_id IN ($in)"
             . ($filter ? ' AND cr.campaign_id = ' . $filter : '') . " ORDER BY cr.id DESC LIMIT 300");

ui_header('Creatives', 'camp-creatives');
page_head('Creatives', 'Banners, HTML and text that publishers can use. Each one comes with the publisher\'s own tracking link.');
?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('plus') ?><div><h2>Add creative</h2><p>In HTML or text, write <code>{tracking_link}</code> where the link goes. We fill in each publisher's link.</p></div></div></div>
  <form method="post" enctype="multipart/form-data" class="panel-body" id="crf"><?= csrf_field() ?><input type="hidden" name="back" value="<?= $filter ?>">
    <div class="mini-form">
      <div class="f">Campaign *<select name="campaign_id" required><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $filter === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['campaign_name']) ?> (#<?= (int) $c['id'] ?>)</option><?php endforeach; ?></select></div>
      <div class="f">Type<select name="type" id="crtype"><?php foreach ($types as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="f">Name<input type="text" name="name" placeholder="300x250 Diwali banner"></div>
      <div class="f" id="crfile">Image (PNG, JPG, GIF, WebP, 2 MB max)<input type="file" name="file" accept="image/png,image/jpeg,image/gif,image/webp"></div>
    </div>
    <div class="f" id="crbody" style="margin-top:12px;display:none">Code / text<textarea name="body" rows="5" class="mono" placeholder='<a href="{tracking_link}">Shop the Big Sale - up to 80% off</a>'></textarea></div>
    <div class="actions" style="margin-top:12px"><button class="btn"><?= icon('plus') ?>Add creative</button></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>All creatives</h2><p><?= count($rows) ?> shown</p></div>
    <form method="get"><select name="campaign" onchange="this.form.submit()"><option value="">All campaigns</option><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $filter === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['campaign_name']) ?></option><?php endforeach; ?></select></form></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No creatives yet</h3><p>Upload a banner or paste HTML / text above.</p></div>
  <?php else: ?><div class="cr-grid">
    <?php foreach ($rows as $r): ?><div class="cr-card <?= $r['status'] !== 'active' ? 'off' : '' ?>">
      <div class="cr-prev"><?php if ($r['type'] === 'image'): ?><img src="<?= url('uploads/creatives/' . rawurlencode((string) $r['file'])) ?>" alt="<?= h($r['name']) ?>" loading="lazy">
        <?php elseif ($r['type'] === 'html'): ?><iframe sandbox srcdoc="<?= h(str_replace('{tracking_link}', '#', (string) $r['body'])) ?>" title="HTML preview"></iframe>
        <?php else: ?><div class="cr-text"><?= nl2br(h(str_replace('{tracking_link}', '[link]', (string) $r['body']))) ?></div><?php endif; ?></div>
      <div class="cr-meta"><b><?= h($r['name']) ?></b><span class="small"><?= h($types[$r['type']] ?? $r['type']) ?><?= $r['width'] ? ' &middot; ' . (int) $r['width'] . '×' . (int) $r['height'] : '' ?> &middot; <a href="<?= url('links/view.php?id=' . (int) $r['campaign_id']) ?>"><?= h($r['campaign_name']) ?></a></span></div>
      <div class="actions cr-act">
        <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= $filter ?>"><button class="btn ghost sm"><?= $r['status'] === 'active' ? 'Hide' : 'Show' ?></button></form>
        <form method="post" style="margin:0" data-confirm="Delete this creative?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= $filter ?>"><button class="btn danger sm">Delete</button></form>
        <?= $r['status'] !== 'active' ? '<span class="pill off">Hidden</span>' : '' ?>
      </div>
    </div><?php endforeach; ?>
  </div><?php endif; ?>
</section>
<?php ui_footer('var t=document.getElementById("crtype");function sw(){var i=t.value==="image";document.getElementById("crfile").style.display=i?"":"none";document.getElementById("crbody").style.display=i?"none":"";}t.addEventListener("change",sw);sw();');
