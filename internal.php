<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$hash = internal_password_hash();
if ($hash === '') {
    http_response_code(404);
    exit;
}

start_secure_session();
$grant = $_SESSION['internal_access'] ?? [];
$fingerprint = hash('sha256', $hash);
$unlocked = ($grant['until'] ?? 0) > time() && hash_equals($fingerprint, $grant['key'] ?? '');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !valid_csrf($token)) {
        http_response_code(403);
        $error = '验证已失效，请刷新后重试。';
    } elseif (isset($_POST['lock'])) {
        unset($_SESSION['internal_access']);
        header('Location: index.php', true, 303);
        exit;
    } else {
        $now = time();
        $client = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
        $limit = db()->prepare(
            'INSERT INTO internal_login_attempts(client,started_at,attempts) VALUES(?,?,1)
             ON CONFLICT(client) DO UPDATE SET
               attempts = CASE WHEN started_at <= ? THEN 1 ELSE attempts + 1 END,
               started_at = CASE WHEN started_at <= ? THEN excluded.started_at ELSE started_at END
             WHERE started_at <= ? OR attempts < 8'
        );
        $cutoff = $now - 300;
        $limit->execute([$client, $now, $cutoff, $cutoff, $cutoff]);
        $password = $_POST['password'] ?? '';
        if ($limit->rowCount() === 0) {
            http_response_code(429);
            $error = '尝试次数过多，请稍后再试。';
        } elseif (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0") || !password_verify($password, $hash)) {
            http_response_code(401);
            $error = '密码不正确，请重新输入。';
        } else {
            session_regenerate_id(true);
            $_SESSION['internal_access'] = ['until' => $now + 1800, 'key' => $fingerprint];
            header('Location: internal.php', true, 303);
            exit;
        }
    }
}

$projects = [];
if ($unlocked) {
    $list = db()->prepare(
        'SELECT p.name,p.url,p.icon,p.description,p.tags,p.environment,c.name AS category
         FROM projects p JOIN categories c ON p.category_id=c.id
         WHERE p.category_id=? ORDER BY p.sort_order,p.id'
    );
    $list->execute([INTERNAL_CATEGORY_ID]);
    $projects = $list->fetchAll();
}
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title><?= $unlocked ? '后台管理' : '内部入口' ?> · 三奇项目导航</title>
  <link rel="stylesheet" href="assets/style.css">
  <?php if ($unlocked): ?>
    <link rel="stylesheet" href="assets/style-v2.css">
    <link rel="stylesheet" href="assets/theme-glass-matrix.css">
    <link rel="stylesheet" href="assets/front-layout-fixes.css?v=compact-intro">
    <link rel="stylesheet" href="assets/navigation-mobile.css">
  <?php endif; ?>
  <link rel="stylesheet" href="assets/internal.css?v=project-count-right">
  <link rel="stylesheet" href="assets/site-footer.css?v=page-bottom">
</head>
<body class="internal-page<?= $unlocked ? ' internal-page--projects' : '' ?>">
  <main class="internal-shell<?= $unlocked ? ' internal-projects navigation-page' : '' ?>">
    <header class="internal-top">
      <div class="internal-brand">
        <span class="internal-brand-mark"><img src="assets/sanqi-logo-cropped.png" alt="" width="34" height="22"></span>
        <span>三奇 · 项目导航</span>
      </div>
      <?php if ($unlocked): ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= $escape(csrf_token()) ?>">
          <button class="internal-top-action" name="lock" value="1" type="submit">退出内部分类</button>
        </form>
      <?php else: ?>
        <a class="internal-top-action" href="index.php">返回首页</a>
      <?php endif; ?>
    </header>
    <?php if ($unlocked): ?>
      <div class="internal-title">
        <h1>后台管理</h1><p><?= count($projects) ?> 个内部项目</p>
      </div>
      <section class="project-container internal-card-area" aria-label="后台管理项目">
        <?php if ($projects): ?>
          <div class="grid">
            <?php foreach ($projects as $project): ?>
              <?php
                if (!in_array(parse_url($project['url'], PHP_URL_SCHEME), ['http', 'https'], true)) continue;
                $online = $project['environment'] === 'online';
                $tags = json_decode($project['tags'], true);
                $tags = is_array($tags) ? array_slice(array_filter($tags, 'is_string'), 0, 2) : [];
              ?>
              <a class="card internal-project-link" href="<?= $escape($project['url']) ?>" target="_blank" rel="noopener noreferrer">
                <div class="card-accent"></div>
                <div class="card-top">
                  <div class="card-icon" aria-hidden="true"><?= $escape($project['icon']) ?></div>
                  <div class="card-tools"><span class="category-label"><?= $escape($project['category']) ?></span></div>
                </div>
                <h3><?= $escape($project['name']) ?><span class="open-arrow" aria-hidden="true">↗</span></h3>
                <p class="card-desc"><?= $escape($project['description'] ?: '暂无项目描述') ?></p>
                <div class="card-footer">
                  <div class="tags"><?php foreach ($tags as $tag): ?><span class="tag"><?= $escape($tag) ?></span><?php endforeach; ?></div>
                  <span class="env <?= $online ? 'online' : 'local' ?>"><?= $online ? '线上' : '本地' ?></span>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php else: ?><p class="empty internal-empty">该分类下暂无项目。</p><?php endif; ?>
      </section>
    <?php else: ?>
      <section class="internal-unlock">
        <h1>内部入口</h1>
        <p>请输入独立访问密码。</p>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= $escape(csrf_token()) ?>">
          <label for="internalPassword">访问密码</label>
          <input type="password" id="internalPassword" name="password" autocomplete="current-password" maxlength="72" required>
          <?php if ($error): ?><p class="internal-error" role="alert"><?= $escape($error) ?></p><?php endif; ?>
          <button type="submit">验证并进入</button>
        </form>
      </section>
    <?php endif; ?>
    <?php require __DIR__ . '/partials/site-footer.php'; ?>
  </main>
</body>
</html>
