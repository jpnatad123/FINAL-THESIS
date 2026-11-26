<?php
require_once __DIR__ . '/config.php';
$data = loadData();
$visibleItems = array_values(array_filter($data['items'] ?? [], function ($item) {
    return ($item['status'] ?? 'active') === 'active';
}));

$q = trim((string)($_GET['q'] ?? ''));
$type = strtolower(trim((string)($_GET['type'] ?? 'all')));
$category = trim((string)($_GET['category'] ?? 'all'));
$sort = (string)($_GET['sort'] ?? 'newest');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

$categories = [];
foreach ($visibleItems as $it) {
    $c = trim((string)($it['category'] ?? ''));
    if ($c !== '') $categories[$c] = true;
}
$categories = array_keys($categories);
sort($categories, SORT_NATURAL | SORT_FLAG_CASE);

$filtered = array_values(array_filter($visibleItems, function ($item) use ($q, $type, $category) {
    $itemType = strtolower((string)($item['type'] ?? ''));
    $itemCat = trim((string)($item['category'] ?? ''));
    $price = trim((string)($item['price'] ?? ''));
    $hay = strtolower(trim(($item['title'] ?? '') . ' ' . ($item['category'] ?? '') . ' ' . ($item['condition'] ?? '') . ' ' . ($item['description'] ?? '') . ' ' . ($item['type'] ?? '') . ' ' . $price . ' ' . ($item['meetup_location'] ?? '')));
    if ($q !== '' && strpos($hay, strtolower($q)) === false) return false;
    if ($type !== 'all' && $itemType !== $type) return false;
    if ($category !== 'all' && strcasecmp($itemCat, $category) !== 0) return false;
    return true;
}));

usort($filtered, function ($a, $b) use ($sort) {
    if ($sort === 'title') return strcasecmp($a['title'] ?? '', $b['title'] ?? '');
    if ($sort === 'type') return strcasecmp($a['type'] ?? '', $b['type'] ?? '');
    $da = (string)($a['created_at'] ?? ''); $db = (string)($b['created_at'] ?? '');
    return strcmp($db, $da); // newest first
});

$total = count($filtered);
$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;
$itemsPage = array_slice($filtered, $offset, $perPage);

function browse_url($overrides = []) {
    $params = array_merge($_GET, $overrides);
    if (isset($params['page']) && (int)$params['page'] <= 1) unset($params['page']);
    return BASE_URL . '/browse.php' . ($params ? ('?' . http_build_query($params)) : '');
}

$pageTitle = 'Resources for our campus';
include __DIR__ . '/header.php';
?>

<section class="section">
  <div class="container">
    <div class="section-head">
      <p class="eyebrow">Browse listings</p>
      <h1>Resources for our campus</h1>
      <p class="lead">Find something useful or pass along what you no longer need. Meetups happen on campus for easy exchanges.</p>
      <div class="meta-bar">
        <span class="count-chip"><span id="results-count"><?= $total ?></span> <span id="results-label">listing<?= $total === 1 ? '' : 's' ?></span> found</span>
        <span class="muted small">Free · Donate · Reuse · Swap · Sell</span>
      </div>
    </div>

    <form class="toolbar" role="search" aria-label="Filter listings" method="get" action="<?= BASE_URL ?>/browse.php" id="browse-filter-form">
      <label class="toolbar-field toolbar-search">
        <span class="toolbar-label">Search</span>
        <input type="search" id="listing-search" name="q" value="<?= e($q) ?>" placeholder="Search title, category, condition, meetup..." autocomplete="off">
      </label>
      <label class="toolbar-field">
        <span class="toolbar-label">Type</span>
        <select id="listing-type" name="type">
          <option value="all" <?= $type==='all'?'selected':'' ?>>All types</option>
          <option value="free" <?= $type==='free'?'selected':'' ?>>Free</option>
          <option value="donate" <?= $type==='donate'?'selected':'' ?>>Donate</option>
          <option value="reuse" <?= $type==='reuse'?'selected':'' ?>>Reuse</option>
          <option value="swap" <?= $type==='swap'?'selected':'' ?>>Swap</option>
          <option value="sell" <?= $type==='sell'?'selected':'' ?>>Sell</option>
        </select>
      </label>
      <label class="toolbar-field">
        <span class="toolbar-label">Category</span>
        <select id="listing-category" name="category">
          <option value="all" <?= $category==='all'?'selected':'' ?>>All categories</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= e($cat) ?>" <?= strcasecmp($category,$cat)===0?'selected':'' ?>><?= e($cat) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="toolbar-field">
        <span class="toolbar-label">Sort</span>
        <select id="listing-sort" name="sort">
          <option value="newest" <?= $sort==='newest'?'selected':'' ?>>Newest</option>
          <option value="title" <?= $sort==='title'?'selected':'' ?>>Title A–Z</option>
          <option value="type" <?= $sort==='type'?'selected':'' ?>>Type</option>
        </select>
      </label>
      <button type="submit" class="btn btn-primary btn-small">Apply</button>
      <a class="btn btn-ghost btn-small" href="<?= BASE_URL ?>/browse.php" id="listing-reset">Clear</a>
    </form>

    <?php if (empty($itemsPage)): ?>
      <div class="empty" id="no-results">
        <p><strong><?= $total === 0 && !empty($visibleItems) ? 'No matching listings.' : 'No listings yet.' ?></strong></p>
        <p class="muted"><?= $total === 0 && !empty($visibleItems) ? 'Try different filters or clear them to see all listings.' : 'Check back soon, or sign in to share the first resource with the community.' ?></p>
      </div>
    <?php else: ?>
      <div class="card-grid" id="listing-grid">
        <?php foreach ($itemsPage as $item): ?>
          <?php
            $itype = strtolower($item['type'] ?? '');
            $price = trim((string)($item['price'] ?? ''));
            $searchText = strtolower(trim(($item['title'] ?? '') . ' ' . ($item['category'] ?? '') . ' ' . ($item['condition'] ?? '') . ' ' . ($item['type'] ?? '') . ' ' . $price . ' ' . ($item['description'] ?? '') . ' ' . ($item['meetup_location'] ?? '')));
          ?>
          <a class="card listing-card card-link" href="<?= BASE_URL ?>/listing.php?id=<?= urlencode((string)($item['id'] ?? '')) ?>" data-type="<?= e($itype) ?>" data-search="<?= e($searchText) ?>">
            <img class="card-img" src="<?= e(assetUrl($item['image'] ?? '')) ?>" alt="<?= e($item['title']) ?>" loading="lazy" referrerpolicy="no-referrer">
            <div class="card-body">
              <div class="card-meta">
                <span class="tag tag-<?= e($itype) ?>"><?= e($item['type']) ?></span>
                <span class="card-category"><?= e($item['category']) ?></span>
              </div>
              <h3><?= e($item['title']) ?></h3>
              <?php if (($item['type'] ?? '') === 'Sell' && $price !== ''): ?>
                <p class="price">₱<?= e($price) ?></p>
              <?php endif; ?>
              <p class="condition"><?= e($item['condition']) ?><?php if (!empty($item['quantity']) && (int)$item['quantity'] > 1): ?> · Qty <?= e($item['quantity']) ?><?php endif; ?></p>
              <?php if (!empty($item['description'])): ?><p class="muted small"><?= e(mb_strimwidth((string)$item['description'], 0, 90, '…')) ?></p><?php endif; ?>
              <?php if (!empty($item['meetup_location'])): ?><p class="muted small">Meetup: <?= e($item['meetup_location']) ?></p><?php endif; ?>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
      <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Browse pages" style="margin-top:1.25rem;display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
          <?php if ($page > 1): ?><a class="btn btn-ghost btn-small" href="<?= e(browse_url(['page'=>$page-1])) ?>">Previous</a><?php endif; ?>
          <span class="muted small">Page <?= $page ?> of <?= $totalPages ?></span>
          <?php if ($page < $totalPages): ?><a class="btn btn-ghost btn-small" href="<?= e(browse_url(['page'=>$page+1])) ?>">Next</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>