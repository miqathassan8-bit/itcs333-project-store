<?php
declare(strict_types=1);

$endpoint = ltrim($GLOBALS['__route']['rest'] ?? '', '/');
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function send_catalog_response(int $statusCode, array $responseData): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode($responseData);
    exit;
}

function format_product_data(array $record): array
{
    return [
        'id' => (int) $record['id'],
        'category_id' => (int) $record['category_id'],
        'name' => (string) $record['name'],
        'price' => (float) $record['price'],
        'stock' => (int) $record['stock']
    ];
}

if ($requestMethod !== 'GET') {
    send_catalog_response(405, [
        'error' => 'METHOD_NOT_ALLOWED'
    ]);
}

try {
    $database = db();

    if ($endpoint === 'products') {

        $query = 'SELECT id, category_id, name, price, stock
                  FROM products';

        $filters = [];
        $queryParams = [];

        if (isset($_GET['category_id']) && $_GET['category_id'] !== '') {

            $selectedCategory = filter_var(
                $_GET['category_id'],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($selectedCategory === false) {
                send_catalog_response(400, [
                    'error' => 'INVALID_CATEGORY_ID'
                ]);
            }

            $filters[] = 'category_id = :category_id';
            $queryParams[':category_id'] = $selectedCategory;
        }

        if (isset($_GET['q']) && trim((string) $_GET['q']) !== '') {

            $searchText = trim((string) $_GET['q']);

            $filters[] = 'name LIKE :search';
            $queryParams[':search'] = '%' . $searchText . '%';
        }

        if (!empty($filters)) {
            $query .= ' WHERE ' . implode(' AND ', $filters);
        }

        $query .= ' ORDER BY id ASC';

        $statement = $database->prepare($query);
        $statement->execute($queryParams);

        $productList = [];

        while ($record = $statement->fetch(PDO::FETCH_ASSOC)) {
            $productList[] = format_product_data($record);
        }

        send_catalog_response(200, [
            'data' => $productList
        ]);
    }

    if (preg_match('#^products/([0-9]+)$#', $endpoint, $urlMatches)) {

        $productId = (int) $urlMatches[1];

        if ($productId < 1) {
            send_catalog_response(404, [
                'error' => 'NOT_FOUND'
            ]);
        }

        $query = 'SELECT id, category_id, name, price, stock
                  FROM products
                  WHERE id = :id';

        $statement = $database->prepare($query);
        $statement->execute([':id' => $productId]);

        $productDetails = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$productDetails) {
            send_catalog_response(404, [
                'error' => 'NOT_FOUND'
            ]);
        }

        send_catalog_response(
            200,
            format_product_data($productDetails)
        );
    }

    if ($endpoint === 'categories') {

        $query = 'SELECT id, name
                  FROM categories
                  ORDER BY id ASC';

        $statement = $database->query($query);

        $categoryList = [];

        while ($record = $statement->fetch(PDO::FETCH_ASSOC)) {
            $categoryList[] = [
                'id' => (int) $record['id'],
                'name' => (string) $record['name']
            ];
        }

        send_catalog_response(200, [
            'data' => $categoryList
        ]);
    }

    send_catalog_response(404, [
        'error' => 'NOT_FOUND'
    ]);

} catch (Throwable $error) {

    send_catalog_response(500, [
        'error' => 'INTERNAL_ERROR'
    ]);
}
