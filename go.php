<?php
/**
 * Click tracker + redirect page.
 * Renders an HTML page with the Linkvertise Full Script so it can intercept
 * the outbound link before sending the user to Udemy.
 */
require __DIR__ . '/config.php';

$id = (int)($_GET['id'] ?? 0);

// Validate and fetch course
$course = null;
if ($id) {
    $pdo  = db();
    $stmt = $pdo->prepare("SELECT id, title, original_url, is_active FROM courses WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $course = $stmt->fetch();
}

if (!$course || !$course['is_active']) {
    header('Location: /');
    exit;
}

// Increment click counter
try {
    $pdo->prepare("UPDATE courses SET clicks = clicks + 1 WHERE id = ?")->execute([$id]);
} catch (Throwable $e) { /* non-fatal */ }

$target = htmlspecialchars($course['original_url'], ENT_QUOTES);
$title  = htmlspecialchars($course['title']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Getting your free course…</title>
<script src="https://publisher.linkvertise.com/cdn/linkvertise.js"></script>
<script>linkvertise(490677, {whitelist: [], blacklist: []});</script>
<style>
  body {
    font-family: 'Inter', sans-serif;
    background: #1c1d1f;
    color: #fff;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 100vh;
    text-align: center;
    padding: 20px;
  }
  .logo { color: #e65c00; font-size: 1.6rem; font-weight: 700; margin-bottom: 24px; }
  h1 { font-size: 1.1rem; font-weight: 500; color: #ccc; margin-bottom: 28px; max-width: 500px; line-height: 1.5; }
  .btn {
    display: inline-block;
    background: #e65c00;
    color: #fff;
    padding: 14px 32px;
    border-radius: 8px;
    font-weight: 700;
    font-size: 1rem;
    text-decoration: none;
    transition: background .15s;
  }
  .btn:hover { background: #c44f00; }
  small { display: block; margin-top: 14px; color: #666; font-size: .8rem; }
</style>
</head>
<body>
  <div class="logo"><?= htmlspecialchars(SITE_NAME) ?></div>
  <h1>You're getting: <strong style="color:#fff"><?= $title ?></strong></h1>
  <a href="<?= $target ?>" class="btn" id="go-btn">Click here to get your free course →</a>
  <small>You will be redirected to Udemy with the coupon applied automatically.</small>

  <script>
    // Auto-click after 1 second so Linkvertise JS is fully loaded first
    setTimeout(function() {
      document.getElementById('go-btn').click();
    }, 1000);
  </script>
</body>
</html>
