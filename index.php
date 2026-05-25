<?php
require __DIR__ . '/config.php';

$pdo = db();

// ─── Filters ─────────────────────────────────────────────────────────────────
$search   = trim($_GET['q']    ?? '');
$category = trim($_GET['cat']  ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));
$offset   = ($page - 1) * COURSES_PER_PAGE;

// ─── Query ───────────────────────────────────────────────────────────────────
$where  = ['c.is_active = 1'];
$params = [];

if ($search !== '') {
    $where[]         = '(c.title LIKE :q OR c.description LIKE :q2 OR c.instructor LIKE :q3)';
    $params[':q']    = '%' . $search . '%';
    $params[':q2']   = '%' . $search . '%';
    $params[':q3']   = '%' . $search . '%';
}

if ($category !== '') {
    $where[]         = 'c.category = :cat';
    $params[':cat']  = $category;
}

$whereClause = 'WHERE ' . implode(' AND ', $where);

$countSql = "SELECT COUNT(*) FROM courses c {$whereClause}";
$s = $pdo->prepare($countSql);
$s->execute($params);
$total = (int)$s->fetchColumn();

$totalPages = max(1, ceil($total / COURSES_PER_PAGE));
$page = min($page, $totalPages);

$sql = "SELECT c.* FROM courses c {$whereClause}
        ORDER BY c.created_at DESC
        LIMIT " . COURSES_PER_PAGE . " OFFSET {$offset}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$courses = $stmt->fetchAll();

// ─── Categories for sidebar ───────────────────────────────────────────────────
$cats = $pdo->query("SELECT cat.name, cat.slug, COUNT(c.id) AS cnt
    FROM categories cat
    LEFT JOIN courses c ON c.category = cat.name AND c.is_active = 1
    GROUP BY cat.id ORDER BY cnt DESC LIMIT 20")->fetchAll();

// ─── Helpers ──────────────────────────────────────────────────────────────────
function stars(float $r): string {
    $full  = floor($r);
    $half  = ($r - $full) >= 0.5 ? 1 : 0;
    $empty = 5 - $full - $half;
    return str_repeat('★', (int)$full) . ($half ? '½' : '') . str_repeat('☆', (int)$empty);
}

function fmt_students(int $n): string {
    if ($n >= 1000000) return round($n / 1000000, 1) . 'M';
    if ($n >= 1000)    return round($n / 1000, 1)    . 'K';
    return (string)$n;
}

function qstr(array $extra = []): string {
    global $search, $category, $page;
    $p = array_filter(['q' => $search, 'cat' => $category, 'page' => $page]);
    return http_build_query(array_merge($p, $extra));
}

function prettify_category(string $cat): string {
    return ucwords(str_replace(['-', '_'], ' ', $cat));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(SITE_NAME) ?> — Free Udemy Courses</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="assets/style.css">
<script src="https://publisher.linkvertise.com/cdn/linkvertise.js"></script>
<script>linkvertise(490677, {whitelist: [], blacklist: []});</script>
</head>
<body>

<!-- ─── Header ─────────────────────────────────────────────────────────────── -->
<header class="site-header">
  <div class="container header-inner">
    <a href="/" class="logo"><?= htmlspecialchars(SITE_NAME) ?></a>
    <form class="search-form" method="get" action="/">
      <?php if ($category): ?>
        <input type="hidden" name="cat" value="<?= htmlspecialchars($category) ?>">
      <?php endif; ?>
      <input type="search" name="q" placeholder="Search free courses…"
             value="<?= htmlspecialchars($search) ?>" autocomplete="off">
      <button type="submit">Search</button>
    </form>
  </div>
</header>

<!-- ─── Hero ───────────────────────────────────────────────────────────────── -->
<?php if (!$search && !$category && $page === 1): ?>
<section class="hero">
  <div class="container">
    <h1>100% Free Udemy Courses — Updated Daily</h1>
    <p>Grab top-rated courses before the coupons expire. No credit card needed.</p>
  </div>
</section>
<?php endif; ?>

<!-- ─── Main ───────────────────────────────────────────────────────────────── -->
<div class="container main-grid">

  <!-- Sidebar -->
  <aside class="sidebar">
    <h3>Categories</h3>
    <ul class="cat-list">
      <li><a href="/" class="<?= (!$category) ? 'active' : '' ?>">All Courses
        <span class="badge"><?= $total ?></span></a></li>
      <?php foreach ($cats as $cat): ?>
      <li>
        <a href="/?<?= http_build_query(['cat' => $cat['name']]) ?>"
           class="<?= ($category === $cat['name']) ? 'active' : '' ?>">
          <?= htmlspecialchars(prettify_category($cat['name'])) ?>
          <span class="badge"><?= $cat['cnt'] ?></span>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
  </aside>

  <!-- Course grid -->
  <main>
    <?php if ($search || $category): ?>
    <div class="results-bar">
      <?php if ($search): ?>
        Results for <strong>"<?= htmlspecialchars($search) ?>"</strong>
      <?php endif; ?>
      <?php if ($category): ?>
        in <strong><?= htmlspecialchars(prettify_category($category)) ?></strong>
      <?php endif; ?>
      — <?= $total ?> course<?= $total !== 1 ? 's' : '' ?>
      <a href="/" class="clear-link">✕ Clear</a>
    </div>
    <?php endif; ?>

    <?php if (empty($courses)): ?>
      <div class="empty-state">
        <p>No courses found. Try a different search or check back soon!</p>
      </div>
    <?php else: ?>
    <div class="course-grid">
      <?php foreach ($courses as $c): ?>
      <article class="course-card">
        <?php if ($c['image_url']): ?>
        <div class="card-thumb">
          <img src="<?= htmlspecialchars($c['image_url']) ?>"
               alt="<?= htmlspecialchars($c['title']) ?>" loading="lazy">
          <span class="badge-free">FREE</span>
        </div>
        <?php else: ?>
        <div class="card-thumb no-img">
          <span class="badge-free">FREE</span>
          <span class="no-img-text"><?= htmlspecialchars(substr($c['title'], 0, 2)) ?></span>
        </div>
        <?php endif; ?>

        <div class="card-body">
          <?php if ($c['category']): ?>
          <span class="cat-tag"><?= htmlspecialchars(prettify_category($c['category'])) ?></span>
          <?php endif; ?>

          <h2 class="card-title">
            <a href="go.php?id=<?= $c['id'] ?>&url=<?= urlencode($c['original_url']) ?>" target="_blank" rel="noopener">
              <?= htmlspecialchars($c['title']) ?>
            </a>
          </h2>

          <?php if ($c['instructor']): ?>
          <p class="card-instructor"><?= htmlspecialchars($c['instructor']) ?></p>
          <?php endif; ?>

          <div class="card-meta">
            <?php if ($c['rating'] > 0): ?>
            <span class="rating" title="<?= $c['rating'] ?>/5">
              <span class="stars"><?= stars((float)$c['rating']) ?></span>
              <?= number_format((float)$c['rating'], 1) ?>
            </span>
            <?php endif; ?>
            <?php if ($c['students'] > 0): ?>
            <span class="students">👤 <?= fmt_students((int)$c['students']) ?></span>
            <?php endif; ?>
            <?php if ($c['duration']): ?>
            <span class="duration">🕐 <?= htmlspecialchars($c['duration']) ?></span>
            <?php endif; ?>
            <?php if ($c['language']): ?>
            <span class="lang">🌐 <?= htmlspecialchars($c['language']) ?></span>
            <?php endif; ?>
          </div>

          <a href="go.php?id=<?= $c['id'] ?>&url=<?= urlencode($c['original_url']) ?>" target="_blank" rel="noopener"
             class="btn-enroll">Get Free Course →</a>
        </div>
      </article>
      <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <nav class="pagination">
      <?php if ($page > 1): ?>
        <a href="?<?= qstr(['page' => $page - 1]) ?>" class="page-btn">← Prev</a>
      <?php endif; ?>

      <?php
      $start = max(1, $page - 2);
      $end   = min($totalPages, $page + 2);
      for ($i = $start; $i <= $end; $i++):
      ?>
        <a href="?<?= qstr(['page' => $i]) ?>"
           class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
      <?php endfor; ?>

      <?php if ($page < $totalPages): ?>
        <a href="?<?= qstr(['page' => $page + 1]) ?>" class="page-btn">Next →</a>
      <?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
  </main>

</div>

<footer class="site-footer">
  <div class="container">
    <p>&copy; <?= date('Y') ?> <?= htmlspecialchars(SITE_NAME) ?> — Coupons sourced from Udemy instructors. Offers expire quickly.</p>
  </div>
</footer>

</body>
</html>
