<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_admin_page();

$error = '';
$success = '';
$internalError = '';
$internalSuccess = '';
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['intent'] ?? '') === 'internal') {
        $token = $_POST['csrf_token'] ?? '';
        $current = $_POST['current_admin_password'] ?? '';
        $new = $_POST['internal_password'] ?? '';
        $confirm = $_POST['internal_password_confirm'] ?? '';
        if (!is_string($token) || !valid_csrf($token)) {
            $internalError = '页面已过期，请刷新后重试';
        } elseif (!is_string($current) || strlen($current) > 1024 || !password_verify($current, admin_password_hash())) {
            $internalError = '当前管理员密码不正确';
        } elseif (!is_string($new) || !is_string($confirm) || strlen($new) > 72 || str_contains($new, "\0") || !preg_match('/\A.{8,}\z/us', $new)) {
            $internalError = '访问密码至少 8 个字符，最多 72 字节';
        } elseif ($new !== $confirm) {
            $internalError = '两次输入的访问密码不一致';
        } elseif (hash_equals($current, $new)) {
            $internalError = '访问密码不能与管理员密码相同';
        } else {
            save_internal_password($new);
            unset($_SESSION['internal_access']);
            $internalSuccess = '内部分类访问密码已保存，此前的访问会话已失效';
        }
    } else {
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (!valid_csrf((string)($_POST['csrf_token'] ?? ''))) $error = '页面已过期，请刷新后重试';
        elseif (strlen($new) < 8) $error = '新密码至少需要 8 个字符';
        elseif ($new !== $confirm) $error = '两次输入的新密码不一致';
        elseif (hash_equals($current, $new)) $error = '新密码不能与当前密码相同';
        elseif (password_verify($new, internal_password_hash())) $error = '管理员密码不能与内部分类访问密码相同';
        elseif (!change_admin_password($current, $new)) $error = '当前密码不正确';
        else $success = '密码修改成功，下次登录请使用新密码';
    }
}
$internalConfigured = internal_password_hash() !== '';
?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>三奇.项目导航</title><link rel="stylesheet" href="assets/admin.css"><link rel="stylesheet" href="assets/admin-auth.css"><link rel="stylesheet" href="assets/password.css?v=internal-access"><link rel="stylesheet" href="assets/brand-logo.css"><link rel="stylesheet" href="assets/site-footer.css?v=page-bottom"></head><body>
<aside class="sidebar"><a class="brand" href="dashboard.php"><span class="brand-logo"><img src="assets/sanqi-logo-cropped.png" alt="三奇 3Q"></span><div class="brand-title">三奇<span class="brand-dot" aria-hidden="true">●</span>项目导航<small>SANQI PROJECT NAVIGATION</small></div></a><nav><a href="dashboard.php">⌂ 后台首页</a><a href="categories.php">▤ 分类管理</a><a href="admin.php">▦ 项目管理</a><a class="active" href="password.php">◇ 修改密码</a><a href="index.php">↗ 浏览前台</a><form action="logout.php" method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>"><button type="submit">⇥ 退出登录</button></form></nav><div class="db-state"><i></i><div>安全会话已启用<small>管理员身份已验证</small></div></div></aside>
<main class="admin-page-content"><header><div><p>WORKSPACE / SECURITY</p><h1>密码管理</h1><span>管理后台登录密码与内部分类访问密码</span></div></header><section class="password-layout"><div class="password-card"><div class="card-head"><span>◇</span><div><h2>更新管理员密码</h2><p>请输入当前密码，并设置一个新的安全密码。</p></div></div><form method="post" autocomplete="off"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>"><label><span>当前密码</span><input name="current_password" type="password" autocomplete="current-password" required placeholder="输入当前登录密码"></label><label><span>新密码</span><input name="new_password" type="password" autocomplete="new-password" required minlength="8" placeholder="至少 8 个字符"></label><label><span>确认新密码</span><input name="confirm_password" type="password" autocomplete="new-password" required minlength="8" placeholder="再次输入新密码"></label><?php if ($error): ?><div class="message error-message"><?= htmlspecialchars($error, ENT_QUOTES) ?></div><?php endif; ?><?php if ($success): ?><div class="message success-message"><?= htmlspecialchars($success, ENT_QUOTES) ?></div><?php endif; ?><footer><a href="admin.php">取消</a><button class="primary" type="submit">确认修改</button></footer></form></div><aside class="tips"><p>SECURITY TIPS</p><h3>安全密码建议</h3><ul><li>使用至少 8 个字符</li><li>组合字母、数字和特殊符号</li><li>避免使用姓名或简单连续数字</li><li>不要与其他系统共用密码</li></ul><div><i></i>密码仅以安全哈希形式保存</div></aside>
  <section class="password-card internal-password-card" id="internal-password" aria-labelledby="internal-password-title">
    <div class="card-head">
      <span aria-hidden="true">🔒</span>
      <div><h2 id="internal-password-title">内部分类访问密码</h2><p><?= $internalConfigured ? '已设置 · 更换后需重新验证' : '尚未设置 · 保存后前台显示小锁入口' ?></p></div>
    </div>
    <form method="post" action="password.php#internal-password" autocomplete="off">
      <input type="hidden" name="intent" value="internal">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>">
      <label><span>当前管理员密码</span><input name="current_admin_password" type="password" autocomplete="current-password" required></label>
      <label><span>新的访问密码</span><input name="internal_password" type="password" autocomplete="new-password" required minlength="8" maxlength="72" placeholder="至少 8 个字符"></label>
      <label><span>确认访问密码</span><input name="internal_password_confirm" type="password" autocomplete="new-password" required minlength="8" maxlength="72"></label>
      <?php if ($internalError): ?><div class="message error-message" role="alert"><?= htmlspecialchars($internalError, ENT_QUOTES) ?></div><?php endif; ?>
      <?php if ($internalSuccess): ?><div class="message success-message" role="status"><?= htmlspecialchars($internalSuccess, ENT_QUOTES) ?></div><?php endif; ?>
      <footer><button class="primary" type="submit">保存访问密码</button></footer>
    </form>
  </section>
</section><?php require __DIR__ . '/partials/site-footer.php'; ?></main></body></html>
