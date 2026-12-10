<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $data, int $status = 200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function input(): array { $data = json_decode(file_get_contents('php://input'), true); return is_array($data) ? $data : $_POST; }
function clip(string $value, int $length): string { return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length * 4); }
function clean_project(array $data): array {
    $name = trim((string)($data['name'] ?? ''));
    $url = trim((string)($data['url'] ?? ''));
    if ($name === '' || $url === '') throw new InvalidArgumentException('项目名称和地址不能为空');
    if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true)) throw new InvalidArgumentException('请输入有效的 http/https 地址');
    $tags = $data['tags'] ?? [];
    if (is_string($tags)) $tags = preg_split('/[,，]/u', $tags, -1, PREG_SPLIT_NO_EMPTY);
    $tags = array_values(array_unique(array_filter(array_map(fn($v) => clip(trim((string)$v), 24), (array)$tags))));
    return [clip($name,80), $url, clip(trim((string)($data['icon'] ?? '🚀')),12) ?: '🚀', clip(trim((string)($data['description'] ?? '')),240), (string)($data['category_id'] ?? ''), json_encode($tags, JSON_UNESCAPED_UNICODE), ($data['environment'] ?? 'local') === 'online' ? 'online' : 'local', !empty($data['is_featured']) ? 1 : 0];
}
function clean_category(array $data, bool $editing = false): array {
    $id = trim((string)($data['id'] ?? ''));
    $name = trim((string)($data['name'] ?? ''));
    $icon = clip(trim((string)($data['icon'] ?? '◇')), 12) ?: '◇';
    if ($name === '') throw new InvalidArgumentException('分类名称不能为空');
    if ($id !== '' && !preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $id)) throw new InvalidArgumentException('分类标识须以小写字母开头，只能包含小写字母、数字、横线和下划线');
    if ($editing && $id === '') throw new InvalidArgumentException('分类标识不能为空');
    return [$id, clip($name, 40), $icon];
}

try {
    $pdo = db(); $method = $_SERVER['REQUEST_METHOD']; $action = $_GET['action'] ?? 'list';
    if ($method === 'GET' && $action === 'list') {
        $scope = $_GET['scope'] ?? 'public';
        if ($scope !== 'public' && $scope !== 'admin') {
            respond(['ok'=>false,'message'=>'请求范围无效'],400);
        }
        if ($scope === 'admin' && !is_admin()) {
            respond(['ok'=>false,'message'=>'登录已失效，请重新登录'],401);
        }
        $includeInternal = $scope === 'admin' ? 1 : 0;
        $categoryList = $pdo->prepare('SELECT id,name,icon FROM categories WHERE CAST(? AS INTEGER) = 1 OR id <> ? ORDER BY sort_order,name');
        $categoryList->execute([$includeInternal, INTERNAL_CATEGORY_ID]);
        $categories = $categoryList->fetchAll();
        $projectList = $pdo->prepare(
            'SELECT id,name,url,icon,description,category_id,tags,environment,is_featured,click_count,last_opened_at
             FROM projects WHERE CAST(? AS INTEGER) = 1 OR category_id <> ? ORDER BY sort_order,id'
        );
        $projectList->execute([$includeInternal, INTERNAL_CATEGORY_ID]);
        $projects = $projectList->fetchAll();
        foreach ($projects as &$p) $p['tags'] = json_decode($p['tags'], true) ?: [];
        respond(['ok'=>true,'categories'=>$categories,'projects'=>$projects]);
    }
    if ($method === 'POST' && $action === 'track') {
        $id = (int)(input()['id'] ?? 0);
        if ($id < 1) throw new InvalidArgumentException('项目编号无效');
        $stmt = $pdo->prepare('UPDATE projects SET click_count=click_count+1,last_opened_at=CURRENT_TIMESTAMP WHERE id=? AND category_id<>?');
        $stmt->execute([$id, INTERNAL_CATEGORY_ID]);
        if ($stmt->rowCount() !== 1) throw new InvalidArgumentException('项目不存在');
        respond(['ok'=>true]);
    }
    if (in_array($method, ['POST','PUT','PATCH','DELETE'], true)) {
        if (!is_admin()) respond(['ok'=>false,'message'=>'登录已失效，请重新登录'],401);
        if (!valid_csrf((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) respond(['ok'=>false,'message'=>'安全校验失败，请刷新后台页面'],403);
    }
    if ($method === 'POST' && $action === 'save') {
        $data=input(); $values=clean_project($data);
        $exists=$pdo->prepare('SELECT 1 FROM categories WHERE id=?'); $exists->execute([$values[4]]);
        if (!$exists->fetchColumn()) throw new InvalidArgumentException('请选择有效分类');
        if (!empty($data['id'])) {
            $stmt=$pdo->prepare('UPDATE projects SET name=?,url=?,icon=?,description=?,category_id=?,tags=?,environment=?,is_featured=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([...$values,(int)$data['id']]); $id=(int)$data['id'];
        } else {
            $stmt=$pdo->prepare('INSERT INTO projects(name,url,icon,description,category_id,tags,environment,is_featured,sort_order) VALUES(?,?,?,?,?,?,?, ?, (SELECT COALESCE(MAX(sort_order),0)+10 FROM projects))');
            $stmt->execute($values); $id=(int)$pdo->lastInsertId();
        }
        respond(['ok'=>true,'id'=>$id]);
    }
    if ($method === 'POST' && $action === 'reorder') {
        $ids = array_values(array_unique(array_map('intval', (array)(input()['ids'] ?? []))));
        $total = (int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn();
        if (count($ids) !== $total || in_array(0, $ids, true)) throw new InvalidArgumentException('排序数据不完整，请刷新页面后重试');
        $known = array_map('intval', $pdo->query('SELECT id FROM projects')->fetchAll(PDO::FETCH_COLUMN));
        sort($known); $check = $ids; sort($check);
        if ($known !== $check) throw new InvalidArgumentException('排序数据无效，请刷新页面后重试');
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('UPDATE projects SET sort_order=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');
        foreach ($ids as $index => $id) $stmt->execute([($index + 1) * 10, $id]);
        $pdo->commit();
        respond(['ok'=>true]);
    }
    if ($method === 'POST' && $action === 'save_category') {
        $data = input(); [$id, $name, $icon] = clean_category($data, !empty($data['original_id']));
        $originalId = trim((string)($data['original_id'] ?? ''));
        if ($originalId !== '') {
            if ($id !== $originalId) throw new InvalidArgumentException('已有分类的标识不能修改');
            $stmt = $pdo->prepare('UPDATE categories SET name=?,icon=? WHERE id=?');
            $stmt->execute([$name,$icon,$id]);
            if ($stmt->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT 1 FROM categories WHERE id=?'); $exists->execute([$id]);
                if (!$exists->fetchColumn()) throw new InvalidArgumentException('分类不存在');
            }
        } else {
            if ($id === '') $id = 'category_' . bin2hex(random_bytes(4));
            $exists = $pdo->prepare('SELECT 1 FROM categories WHERE id=?'); $exists->execute([$id]);
            if ($exists->fetchColumn()) throw new InvalidArgumentException('分类标识已存在');
            $stmt = $pdo->prepare('INSERT INTO categories(id,name,icon,sort_order) VALUES(?,?,?,(SELECT COALESCE(MAX(sort_order),0)+10 FROM categories))');
            $stmt->execute([$id,$name,$icon]);
        }
        respond(['ok'=>true,'id'=>$id]);
    }
    if ($method === 'POST' && $action === 'reorder_categories') {
        $ids = array_values(array_unique(array_map(fn($id) => trim((string)$id), (array)(input()['ids'] ?? []))));
        $known = $pdo->query('SELECT id FROM categories')->fetchAll(PDO::FETCH_COLUMN);
        $check = $ids; sort($known); sort($check);
        if ($known !== $check) throw new InvalidArgumentException('分类排序数据无效，请刷新后重试');
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('UPDATE categories SET sort_order=? WHERE id=?');
        foreach ($ids as $index => $id) $stmt->execute([($index + 1) * 10, $id]);
        $pdo->commit();
        respond(['ok'=>true]);
    }
    if ($method === 'DELETE' && $action === 'delete_category') {
        $id = trim((string)($_GET['id'] ?? ''));
        if ($id === INTERNAL_CATEGORY_ID) throw new InvalidArgumentException('这是系统保护分类，不能删除');
        $count = $pdo->prepare('SELECT COUNT(*) FROM projects WHERE category_id=?'); $count->execute([$id]);
        if ((int)$count->fetchColumn() > 0) throw new InvalidArgumentException('该分类下仍有项目，请先移动或删除这些项目');
        $stmt = $pdo->prepare('DELETE FROM categories WHERE id=?'); $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) throw new InvalidArgumentException('分类不存在');
        respond(['ok'=>true]);
    }
    if ($method === 'DELETE' && $action === 'delete') {
        $id=(int)($_GET['id']??0); $stmt=$pdo->prepare('DELETE FROM projects WHERE id=?'); $stmt->execute([$id]);
        respond(['ok'=>true,'deleted'=>$stmt->rowCount()]);
    }
    respond(['ok'=>false,'message'=>'接口不存在'],404);
} catch (InvalidArgumentException $e) { respond(['ok'=>false,'message'=>$e->getMessage()],422); }
  catch (Throwable $e) { error_log((string)$e); respond(['ok'=>false,'message'=>'服务暂时不可用'],500); }
