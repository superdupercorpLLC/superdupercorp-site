<?php
require __DIR__ . '/_inc.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $works = all_works();
    $act = $_POST['action'] ?? '';
    $ids = array_flip((array)($_POST['ids'] ?? []));
    if ($act === 'delete_samples') {
        $works = array_values(array_filter($works, fn($w) => empty($w['sample'])));
        flash('Sample projects removed.');
    } elseif ($act === 'reorder') {
        // Every project gets its position from the list as dragged; anything missing keeps its place after them.
        $pos = array_flip(array_values(array_filter((array)($_POST['order'] ?? []), 'is_string')));
        $n = count($pos);
        foreach ($works as &$w) $w['order'] = $pos[$w['id']] ?? $n++;
        unset($w);
        flash('Order saved. The site now shows your work in this order.');
    } elseif ($act === 'reset_order') {
        foreach ($works as &$w) unset($w['order']);
        unset($w);
        flash('Order reset: newest year first.');
    } else {
        $n = 0;
        foreach ($works as &$w) {
            if (!isset($ids[$w['id']])) continue;
            $n++;
            match ($act) {
                'publish'   => $w['status'] = 'published',
                'draft'     => $w['status'] = 'draft',
                'feature'   => $w['featured'] = true,
                'unfeature' => $w['featured'] = false,
                default     => null,
            };
            if ($act === 'publish') unset($w['needs_details'], $w['ai_suggested']);
            $w['updated'] = date('c');
        }
        unset($w);
        if ($act === 'delete') {
            foreach ($works as $w) if (isset($ids[$w['id']])) {
                remove_upload($w['cover']['large'] ?? null); remove_upload($w['cover']['thumb'] ?? null);
                foreach ($w['gallery'] ?? [] as $g) { remove_upload($g['src'] ?? null); remove_upload($g['thumb'] ?? null); }
            }
            $works = array_values(array_filter($works, fn($w) => !isset($ids[$w['id']])));
        }
        flash($n ? "Updated $n project" . ($n > 1 ? 's' : '') . '.' : 'Select some projects first.', $n ? 'ok' : 'err');
    }
    write_json('works', $works);
    redirect(url('admin/') . (isset($_GET['s']) ? '?s=' . urlencode((string)$_GET['s']) : ''));
}

$works = all_works();
usort($works, 'compare_works');   // same order as the public site
$hasOrder = (bool) array_filter($works, fn($w) => isset($w['order']));
$status = $_GET['s'] ?? 'all';
$counts = ['all' => count($works), 'published' => 0, 'draft' => 0, 'todo' => 0];
foreach ($works as $w) { $counts[$w['status'] ?? 'draft']++; if (!empty($w['needs_details']) || !empty($w['ai_suggested'])) $counts['todo']++; }
if ($status === 'todo') $works = array_filter($works, fn($w) => !empty($w['needs_details']) || !empty($w['ai_suggested']));
elseif ($status !== 'all') $works = array_filter($works, fn($w) => ($w['status'] ?? 'draft') === $status);
$hasSamples = (bool) array_filter(all_works(), fn($w) => !empty($w['sample']));

admin_head('Work', 'work');
?>
<div class="a-head">
  <h1>Work</h1>
  <div class="row">
    <a class="btn" href="<?= url('admin/edit.php') ?>">+ New project</a>
    <a class="btn btn--ghost" href="<?= url('admin/import.php') ?>">Bulk import archive</a>
  </div>
</div>

<?php if (is_file(UPLOAD_DIR . '/import/pack.json')): ?>
<div class="note">
  <span><b>A media pack is waiting.</b> New images and videos for your projects are uploaded and ready to add.</span>
  <a class="btn btn--small" href="<?= url('admin/mediapack.php') ?>">Review & add</a>
</div>
<?php endif; ?>

<?php if ($hasSamples): ?>
<form method="post" class="note">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete_samples">
  <span><b>Sample projects are showing.</b> They only demonstrate the layouts. Remove them once your real work is in.</span>
  <button class="btn btn--small" data-confirm="Delete all sample projects?">Remove samples</button>
</form>
<?php endif; ?>

<nav class="tabs">
  <?php foreach (['all' => 'All', 'published' => 'Live', 'draft' => 'Drafts', 'todo' => 'Needs details'] as $k => $l): ?>
    <a href="?s=<?= $k ?>"<?= $status === $k ? ' aria-current="page"' : '' ?>><?= $l ?> <span><?= $counts[$k] ?></span></a>
  <?php endforeach; ?>
  <input class="tabs__q" type="search" placeholder="Filter list…" data-tablefilter>
</nav>

<form method="post">
  <?= csrf_field() ?>
  <div class="bulk">
    <label class="chk"><input type="checkbox" data-checkall> All</label>
    <select name="action">
      <option value="publish">Publish</option>
      <option value="draft">Move to drafts</option>
      <option value="feature">Feature on home</option>
      <option value="unfeature">Un-feature</option>
      <option value="delete">Delete</option>
    </select>
    <button class="btn btn--small" data-confirm-delete>Apply to selected</button>
  </div>
  <?php if (!$works): ?>
    <p class="empty">Nothing here yet. <a href="<?= url('admin/edit.php') ?>">Add your first project</a> or <a href="<?= url('admin/import.php') ?>">bulk import a folder of work</a>.</p>
  <?php endif; ?>
  <?php $sortable = $status === 'all' && count($works) > 1; ?>
  <?php if ($sortable): ?>
    <p class="hint order-hint">Drag <b>⠿</b> (or use ↑ ↓) to set the order of your work. The home page, the Work page and “Next project” follow it. <?= $hasOrder ? '' : 'Right now it’s newest year first.' ?></p>
  <?php endif; ?>
  <ul class="wlist<?= $sortable ? ' wlist--sortable' : '' ?>" data-table<?= $sortable ? ' data-sortable' : '' ?>>
    <?php foreach ($works as $w): $thumb = $w['cover']['thumb'] ?? ''; ?>
      <li data-id="<?= e($w['id']) ?>" data-hay="<?= e(strtolower(($w['title'] ?? '') . ' ' . ($w['client'] ?? '') . ' ' . ($w['year'] ?? ''))) ?>">
        <?php if ($sortable): ?>
          <span class="wlist__move">
            <span class="wlist__grip" draggable="true" title="Drag to reorder" aria-hidden="true">⠿</span>
            <button type="button" data-move="-1" aria-label="Move <?= e($w['title']) ?> up">↑</button>
            <button type="button" data-move="1" aria-label="Move <?= e($w['title']) ?> down">↓</button>
          </span>
        <?php endif; ?>
        <input type="checkbox" name="ids[]" value="<?= e($w['id']) ?>" aria-label="Select <?= e($w['title']) ?>">
        <a class="wlist__thumb" href="<?= url('admin/edit.php?id=' . e($w['id'])) ?>" style="--cc:<?= e(cat_color($w['category'] ?? '')) ?>">
          <?php if ($thumb): ?><img src="<?= e(media_url($thumb)) ?>" alt="" loading="lazy"><?php endif; ?>
        </a>
        <a class="wlist__title" href="<?= url('admin/edit.php?id=' . e($w['id'])) ?>">
          <b><?= e($w['title'] ?: 'Untitled') ?></b>
          <span><?= e(implode(' · ', array_filter([$w['client'] ?? '', cat_label($w['category'] ?? ''), (string)($w['year'] ?? '')]))) ?></span>
        </a>
        <span class="wlist__tags">
          <?php if (!empty($w['featured'])): ?><i class="tag tag--feat">★ Home</i><?php endif; ?>
          <?php if (!empty($w['sample'])): ?><i class="tag">Sample</i><?php endif; ?>
          <?php if (!empty($w['needs_details'])): ?><i class="tag tag--todo">Needs details</i><?php endif; ?>
          <?php if (!empty($w['ai_suggested'])): ?><i class="tag tag--ai">Claude draft: check it</i><?php endif; ?>
          <i class="tag tag--<?= e($w['status'] ?? 'draft') ?>"><?= ($w['status'] ?? '') === 'published' ? 'Live' : 'Draft' ?></i>
        </span>
        <a class="wlist__view" href="<?= work_url($w) ?>" target="_blank" aria-label="Preview">↗</a>
      </li>
    <?php endforeach; ?>
  </ul>
</form>

<?php if ($sortable): ?>
<form method="post" class="orderbar" data-orderbar hidden>
  <?= csrf_field() ?><input type="hidden" name="action" value="reorder">
  <span><b>New order not saved yet.</b></span>
  <span class="row">
    <button class="btn">Save order</button>
    <a class="btn btn--ghost btn--small" href="<?= url('admin/') ?>">Cancel</a>
  </span>
</form>
<?php if ($hasOrder): ?>
<form method="post" class="order-reset">
  <?= csrf_field() ?><input type="hidden" name="action" value="reset_order">
  <button class="btn btn--ghost btn--small" data-confirm="Forget your custom order and show newest year first?">Reset to newest first</button>
</form>
<?php endif; ?>
<?php endif; ?>
<?php admin_foot();
