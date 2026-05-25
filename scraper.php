<?php
// Scraper: fetches free Udemy courses from RSS coupon feeds and stores to DB.
// Monetisation is handled by the Linkvertise Full Script API on the frontend.
// Run via browser: http://localhost/udemy-free/scraper.php
// Cron every 3 hours: 0 */3 * * * php /path/to/scraper.php

require __DIR__ . '/config.php';

if (php_sapi_name() !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

function log_msg(string $msg): void {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n";
    flush();
}

// ─── RSS feed sources ─────────────────────────────────────────────────────────
$feeds = [
    'https://www.discudemy.com/feed',
    'https://coursevania.com/?feed=rss2',
    'https://www.udemyfreebies.com/feed',
    'https://learnviral.com/category/udemy-free-course/feed/',
];

// ─── Fetch helpers ────────────────────────────────────────────────────────────

function http_get(string $url, bool $headOnly = false): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 6,
        CURLOPT_NOBODY         => $headOnly,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/124.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'],
    ]);
    $body    = curl_exec($ch);
    $code    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'url' => $finalUrl];
}

function parse_rss(string $xml): array {
    libxml_use_internal_errors(true);
    $doc = simplexml_load_string($xml);
    if (!$doc) return [];

    $items = [];
    $channel = $doc->channel ?? $doc;

    foreach ($channel->item as $item) {
        $ns = $item->getNamespaces(true);

        // Image — try media:content, enclosure, or itunes:image
        $image = '';
        foreach (['media', 'itunes'] as $prefix) {
            if (isset($ns[$prefix])) {
                $child = $item->children($ns[$prefix]);
                if (!empty($child->content)) {
                    $attrs = $child->content->attributes();
                    $image = (string)($attrs['url'] ?? '');
                    break;
                }
                if (!empty($child->image)) {
                    $image = (string)$child->image;
                    break;
                }
            }
        }
        if (!$image && !empty($item->enclosure)) {
            $enc = $item->enclosure->attributes();
            $image = (string)($enc['url'] ?? '');
        }

        // Thumbnail from description img tag as fallback
        if (!$image) {
            preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', (string)$item->description, $m);
            $image = $m[1] ?? '';
        }

        $items[] = [
            'title'       => trim((string)$item->title),
            'link'        => trim((string)$item->link),
            'description' => trim(strip_tags((string)$item->description)),
            'category'    => trim((string)$item->category),
            'image'       => $image,
        ];
    }
    return $items;
}

function extract_og_image(string $html): string {
    // og:image comes in two attribute orders
    if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/', $html, $m)) return $m[1];
    if (preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']/', $html, $m)) return $m[1];
    return '';
}

function resolve_udemy(string $url): array {
    $result = ['url' => $url, 'image' => ''];

    // Already a Udemy URL — fetch page for og:image
    if (strpos($url, 'udemy.com/course') !== false) {
        $res = http_get($url);
        $result['image'] = extract_og_image($res['body']);
        return $result;
    }

    // Follow redirect (GET so we get the body)
    $res = http_get($url);

    if (strpos($res['url'], 'udemy.com/course') !== false) {
        $result['url']   = $res['url'];
        $result['image'] = extract_og_image($res['body']);
        return $result;
    }

    // Extract Udemy URL from body and fetch its page
    if (preg_match('#https?://(?:www\.)?udemy\.com/course/[^\s"\'<>]+#', $res['body'], $m)) {
        $result['url'] = $m[0];
        $uRes = http_get($m[0]);
        $result['image'] = extract_og_image($uRes['body']);
    }

    return $result;
}

function make_slug(string $title): string {
    $slug = strtolower(trim($title));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-');
}

// ─── Main ─────────────────────────────────────────────────────────────────────

log_msg('Scraper started.');
$pdo = db();

$insertStmt = $pdo->prepare("
    INSERT IGNORE INTO courses
        (title, slug, description, category, image_url, original_url)
    VALUES
        (:title, :slug, :description, :category, :image_url, :original_url)
");
$catStmt   = $pdo->prepare("INSERT IGNORE INTO categories (name, slug) VALUES (:name, :slug)");
$checkStmt = $pdo->prepare("SELECT id FROM courses WHERE slug = ? LIMIT 1");

$added = $skipped = 0;

foreach ($feeds as $feedUrl) {
    log_msg("Fetching feed: {$feedUrl}");
    $res = http_get($feedUrl);

    if ($res['code'] !== 200 || !$res['body']) {
        log_msg("  → HTTP {$res['code']}, skipping.");
        continue;
    }

    $items = parse_rss($res['body']);
    log_msg("  → Parsed " . count($items) . " items.");

    foreach ($items as $item) {
        if (!$item['title'] || !$item['link']) { $skipped++; continue; }

        $slug = make_slug($item['title']);
        $checkStmt->execute([$slug]);
        if ($checkStmt->fetch()) { $skipped++; continue; }

        log_msg("  Resolving: {$item['title']}");
        $resolved = resolve_udemy($item['link']);

        if (strpos($resolved['url'], 'udemy.com') === false) {
            log_msg("  → Could not resolve to Udemy, skipping.");
            $skipped++;
            continue;
        }

        $image    = $resolved['image'] ?: $item['image'];
        $category = $item['category'] ?: 'General';
        $catStmt->execute(['name' => $category, 'slug' => make_slug($category)]);

        $insertStmt->execute([
            ':title'       => $item['title'],
            ':slug'        => $slug,
            ':description' => substr($item['description'], 0, 1000),
            ':category'    => $category,
            ':image_url'   => $image,
            ':original_url'=> $resolved['url'],
        ]);

        log_msg("  ✓ Added: {$item['title']}");
        $added++;
        usleep(500000); // 0.5s between courses to be polite
    }

    sleep(2); // 2s between feeds
}

log_msg("Done. Added: {$added}, Skipped: {$skipped}.");
