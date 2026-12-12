<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$query = trim((string)($_GET['q'] ?? ''));
$articleInput = $_GET['id'] ?? null;
$articleId = (is_string($articleInput) || is_int($articleInput))
    ? filter_var($articleInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$pdo = db();
$article = null;
if ($articleId !== false) {
    $stmt = $pdo->prepare('SELECT article_id, title, category, content, updated_at FROM knowledge_articles WHERE article_id = :id');
    $stmt->execute([':id' => $articleId]);
    $article = $stmt->fetch() ?: null;
    if (!$article) {
        abort(404, 'Knowledge article not found.');
    }
}

$sql = 'SELECT article_id, title, category, keywords, content, updated_at FROM knowledge_articles';
$params = [];
if ($query !== '') {
    $sql .= ' WHERE title LIKE :title OR keywords LIKE :keywords OR content LIKE :content OR category LIKE :category';
    $needle = '%' . mb_substr($query, 0, 100, 'UTF-8') . '%';
    $params = [':title' => $needle, ':keywords' => $needle, ':content' => $needle, ':category' => $needle];
}
$sql .= ' ORDER BY category, title';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$articles = $stmt->fetchAll();

$pageTitle = 'Knowledge base';
require __DIR__ . '/includes/header.php';
?>
<h2>Knowledge base</h2>
<form method="get" action="knowledge_base.php" class="card search-filters">
    <div class="filter-field"><label for="q">Search help articles</label><input type="search" name="q" id="q" value="<?= e($query) ?>" placeholder="Search title, topic, or keywords"></div>
    <div class="filter-actions"><button type="submit">Search</button><a class="button secondary" href="knowledge_base.php">Clear</a></div>
</form>
<?php if ($article): ?>
    <article class="card">
        <h3><?= e($article['title']) ?></h3><span class="badge"><?= e($article['category']) ?></span>
        <p><?= nl2br(e($article['content'])) ?></p><small>Updated <?= e($article['updated_at']) ?></small>
        <p><a href="knowledge_base.php">Back to all articles</a></p>
    </article>
<?php endif; ?>
<div class="article-grid">
    <?php foreach ($articles as $item): ?>
        <article class="card">
            <span class="badge"><?= e($item['category']) ?></span>
            <h3><a href="knowledge_base.php?id=<?= e($item['article_id']) ?>"><?= e($item['title']) ?></a></h3>
            <p><?= e(mb_substr($item['content'], 0, 180, 'UTF-8')) ?><?= mb_strlen($item['content'], 'UTF-8') > 180 ? '…' : '' ?></p>
        </article>
    <?php endforeach; ?>
    <?php if (!$articles): ?><p class="empty">No articles matched your search.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
