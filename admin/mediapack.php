<?php
/**
 * Media pack: adds a batch of images and videos to existing projects in one click.
 * The owner unzips a pack into uploads/ (cPanel File Manager → Extract). The pack holds the files
 * plus uploads/import/pack.json, which lists, per project slug, the gallery items to append.
 * Only galleries change: titles, text, covers, order and status are never touched.
 * Items already in a gallery, and items whose file is missing, are skipped, so applying twice is safe.
 */
require __DIR__ . '/_inc.php';
require_login();

const PACK = UPLOAD_DIR . '/import/pack.json';

function pack_plan(array $pack, array $works): array {
    $bySlug = [];
    foreach ($works as $i => $w) $bySlug[$w['slug'] ?? ''] = $i;
    $byTitle = [];
    foreach ($works as $i => $w) $byTitle[strtolower(trim($w['title'] ?? ''))] = $i;
    $plan = [];
    foreach ((array)($pack['projects'] ?? []) as $slug => $p) {
        $i = $bySlug[$slug] ?? $byTitle[strtolower(trim((string)($p['title'] ?? '')))] ?? null;
        $have = $i === null ? [] : array_column($works[$i]['gallery'] ?? [], 'src');
        $add = $skip = $missing = [];
        foreach ((array)($p['add'] ?? []) as $it) {
            $src = (string)($it['src'] ?? '');
            // only plain relative paths inside uploads/import
            if (!preg_match('~^uploads/import/[A-Za-z0-9._/-]+$~', $src) || str_contains($src, '..')) { $missing[] = $src; continue; }
            if (in_array($src, $have, true)) { $skip[] = $src; continue; }
            if (!is_file(ROOT . '/' . $src)) { $missing[] = $src; continue; }
            $thumb = (string)($it['thumb'] ?? '');
            $add[] = [
                'type'    => in_array($it['type'] ?? '', ['image', 'video'], true) ? $it['type'] : 'image',
                'src'     => $src,
                'thumb'   => ($thumb && is_file(ROOT . '/' . $thumb) && !str_contains($thumb, '..')) ? $thumb : '',
                'caption' => (string)($it['caption'] ?? ''),
                'wide'    => !empty($it['wide']),
            ];
        }
        $plan[] = ['slug' => $slug, 'title' => $i === null ? ($p['title'] ?? $slug) : $works[$i]['title'],
                   'index' => $i, 'add' => $add, 'skip' => count($skip), 'missing' => $missing];
    }
    return $plan;
}

$works = all_works();
$pack = is_file(PACK) ? json_decode((string) file_get_contents(PACK), true) : null;
$plan = is_array($pack) ? pack_plan($pack, $works) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $plan) {
    check_csrf();
    $added = 0;
    foreach ($plan as $p) {
        if ($p['index'] === null || !$p['add']) continue;
        $works[$p['index']]['gallery'] = array_merge($works[$p['index']]['gallery'] ?? [], $p['add']);
        $works[$p['index']]['updated'] = date('c');
        $added += count($p['add']);
    }
    write_json('works', $works);
    $missing = array_sum(array_map(fn($p) => count($p['missing']), $plan));
    if ($missing) {
        // keep the pack so the rest can be added once the other zips are extracted (already-added items are skipped)
        flash("Added $added items. $missing files weren’t found yet: extract the other zips into uploads, then open Media pack again.");
    } else {
        @rename(PACK, UPLOAD_DIR . '/import/pack-applied-' . date('Ymd-His') . '.json');
        flash("Media pack added: $added new images and videos. Open a project to reorder or caption them.");
    }
    redirect(url('admin/'));
}

admin_head('Media pack', 'work');
$total = array_sum(array_map(fn($p) => $p['index'] === null ? 0 : count($p['add']), $plan));
?>
<div class="a-head"><h1>Media pack</h1></div>
<?php if (!$plan): ?>
  <p>No media pack is waiting. To add one, upload the pack zip to your site's <code>uploads</code> folder in cPanel File Manager and choose <b>Extract</b>. Then come back here.</p>
<?php else: ?>
  <p>This adds the images and videos below to the end of each project's gallery. Titles, text, covers and order stay exactly as they are. Anything already there is skipped.</p>
  <ul class="packlist">
    <?php foreach ($plan as $p): ?>
      <li>
        <b><?= e($p['title']) ?></b>
          <span class="hint"><?php if ($p['index'] === null): ?>No project with this name: skipped<?php else: ?>
            <?= count($p['add']) ?> to add<?= $p['skip'] ? ' · ' . $p['skip'] . ' already there' : '' ?><?= $p['missing'] ? ' · <b>' . count($p['missing']) . ' files not found</b>' : '' ?>
          <?php endif; ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if (array_filter($plan, fn($p) => $p['missing'])): ?>
    <p class="flash flash--err">Some files weren’t found. The zip may not have finished extracting into <code>uploads</code>. You can still add the rest now and run it again later.</p>
  <?php endif; ?>
  <form method="post" style="margin-top:20px">
    <?= csrf_field() ?>
    <button class="btn"<?= $total ? '' : ' disabled' ?>>Add <?= $total ?> items to my projects</button>
  </form>
<?php endif; ?>
<?php admin_foot();
