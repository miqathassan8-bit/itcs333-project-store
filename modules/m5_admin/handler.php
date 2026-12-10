<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

function m5_require_admin(PDO $pdo): int
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }
    $uid = (int) $_SESSION['user_id'];

    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $row = $stmt->fetch();

    if (!$row || (int) $row['is_admin'] !== 1) {
        send_error(403, 'FORBIDDEN');
    }
    return $uid;
}

function m5_log(PDO $pdo, int $adminId, string $action): void
{
    db_insert_and_get_id($pdo, 'admin_log', [
        'admin_id' => $adminId,
        'action' => $action,
        'created_at' => date('Y-m-d\TH:i:s'),
    ]);
}

function m5_product_row(array $r): array
{
    return [
        'id' => (int) $r['id'],
        'category_id' => (int) $r['category_id'],
        'name' => $r['name'],
        'price' => (float) $r['price'],
        'stock' => (int) $r['stock'],
    ];
}

function m5_validate_product(array $b): array
{
    $fields = [];

    if (trim((string) ($b['name'] ?? '')) === '') {
        $fields['name'] = 'required';
    }
    if (!isset($b['price']) || !is_numeric($b['price']) || (float) $b['price'] < 0) {
        $fields['price'] = 'must be >= 0';
    }
    if (isset($b['stock']) && (!is_numeric($b['stock']) || (int) $b['stock'] < 0)) {
        $fields['stock'] = 'must be >= 0';
    }
    if (empty($b['category_id']) || !is_numeric($b['category_id'])) {
        $fields['category_id'] = 'required';
    }
    return $fields;
}

if ($method === 'POST' && $rest === '/products') {
    $adminId = m5_require_admin($pdo);
    $b = json_body();

    $fields = m5_validate_product($b);
    if (count($fields) > 0) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $stock = isset($b['stock']) ? (int) $b['stock'] : 0;
    $name = trim((string) $b['name']);

    $id = db_insert_and_get_id($pdo, 'products', [
        'category_id' => (int) $b['category_id'],
        'name' => $name,
        'price' => (float) $b['price'],
        'stock' => $stock,
    ]);

    m5_log($pdo, $adminId, 'create product ' . $id);

    send_json(201, m5_product_row([
        'id' => $id,
        'category_id' => (int) $b['category_id'],
        'name' => $name,
        'price' => (float) $b['price'],
        'stock' => $stock,
    ]));
}

if ($method === 'PUT' && preg_match('#^/products/(\d+)$#', $rest, $mm)) {
    $adminId = m5_require_admin($pdo);
    $id = (int) $mm[1];

    // check the product exists
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        send_error(404, 'NOT_FOUND');
    }

    $b = json_body();
    $fields = m5_validate_product($b);
    if (count($fields) > 0) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $stmt = $pdo->prepare('UPDATE products SET category_id = ?, name = ?, price = ?, stock = ? WHERE id = ?');
    $stmt->execute([
        (int) $b['category_id'],
        trim((string) $b['name']),
        (float) $b['price'],
        (int) ($b['stock'] ?? 0),
        $id,
    ]);

    m5_log($pdo, $adminId, 'update product ' . $id);

    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    send_json(200, m5_product_row($stmt->fetch()));
}

if ($method === 'DELETE' && preg_match('#^/products/(\d+)$#', $rest, $mm)) {
    $adminId = m5_require_admin($pdo);
    $id = (int) $mm[1];

    $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $stmt->execute([$id]);

    // nothing deleted means the product is not there
    if ($stmt->rowCount() === 0) {
        send_error(404, 'NOT_FOUND');
    }

    m5_log($pdo, $adminId, 'delete product ' . $id);
    send_json(200, ['deleted' => true]);
}

if ($method === 'GET' && $rest === '/reports/sales') {
    m5_require_admin($pdo);

    $stmt = $pdo->prepare('SELECT order_id, user_id, total, created_at FROM v_sales ORDER BY order_id');
    $stmt->execute();

    $data = [];
    $revenue = 0.0;
    while ($r = $stmt->fetch()) {
        $data[] = [
            'order_id' => (int) $r['order_id'],
            'user_id' => (int) $r['user_id'],
            'total' => (float) $r['total'],
            'created_at' => $r['created_at'],
        ];
        $revenue += (float) $r['total'];
    }
    send_json(200, ['data' => $data, 'revenue' => round($revenue, 2)]);
}

send_error(404, 'NOT_FOUND');