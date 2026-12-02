<?php
declare(strict_types=1);

/**
 * ITCS333 A5 — Products CRUD API
 * Uses db() from src/db.php and prepared statements for all queries.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

function sendResponse(int $statusCode, mixed $data): never
{
    http_response_code($statusCode);
    echo json_encode($data);
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sendResponse(422, ['error' => 'Invalid JSON payload']);
    }
    return $data;
}

function parsePositiveInt(mixed $value): ?int
{
    if ($value === null || $value === '' || is_bool($value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        return null;
    }
    return $id;
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];

    switch ($method) {
        case 'GET':
            if (isset($_GET['id'])) {
                $id = parsePositiveInt($_GET['id']);
                if ($id === null) {
                    sendResponse(404, ['error' => 'Product not found']);
                }

                $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    sendResponse(404, ['error' => 'Product not found']);
                }
                sendResponse(200, $product);
            } else {
                $stmt = $pdo->query('SELECT id, name, price, stock FROM products ORDER BY id ASC');
                $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
                sendResponse(200, $products);
            }
            break;

        case 'POST':
            $data = getJsonBody();

            $name = isset($data['name']) && is_string($data['name']) ? trim($data['name']) : '';
            $price = $data['price'] ?? null;
            $stock = $data['stock'] ?? 0;

            if ($name === '' || mb_strlen($name) > 100) {
                sendResponse(422, ['error' => 'Invalid product name']);
            }
            if ($price === null || is_bool($price) || !is_numeric($price) || (float)$price < 0) {
                sendResponse(422, ['error' => 'Invalid product price']);
            }
            if (is_bool($stock) || !is_numeric($stock) || (int)$stock < 0 || (string)(int)$stock !== trim((string)$stock)) {
                sendResponse(422, ['error' => 'Invalid product stock']);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)'
            );
            $stmt->execute([
                ':name'  => $name,
                ':price' => (float)$price,
                ':stock' => (int)$stock,
            ]);

            $newId = (int)$pdo->lastInsertId();
            $fetchStmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
            $fetchStmt->execute([':id' => $newId]);
            $created = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            sendResponse(201, $created ?: ['id' => $newId, 'name' => $name, 'price' => (float)$price, 'stock' => (int)$stock]);
            break;

        case 'PUT':
            $data = getJsonBody();
            $id = parsePositiveInt($_GET['id'] ?? ($data['id'] ?? null));
            if ($id === null) {
                sendResponse(400, ['error' => 'Valid product ID is required']);
            }

            $checkStmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
            $checkStmt->execute([':id' => $id]);
            $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                sendResponse(404, ['error' => 'Product not found']);
            }

            $name = array_key_exists('name', $data)
                ? (is_string($data['name']) ? trim($data['name']) : '')
                : (string)$existing['name'];
            $price = array_key_exists('price', $data) ? $data['price'] : $existing['price'];
            $stock = array_key_exists('stock', $data) ? $data['stock'] : $existing['stock'];

            if ($name === '' || mb_strlen($name) > 100) {
                sendResponse(422, ['error' => 'Invalid product name']);
            }
            if ($price === null || is_bool($price) || !is_numeric($price) || (float)$price < 0) {
                sendResponse(422, ['error' => 'Invalid product price']);
            }
            if (is_bool($stock) || !is_numeric($stock) || (int)$stock < 0 || (string)(int)$stock !== trim((string)$stock)) {
                sendResponse(422, ['error' => 'Invalid product stock']);
            }

            $stmt = $pdo->prepare(
                'UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id'
            );
            $stmt->execute([
                ':name'  => $name,
                ':price' => (float)$price,
                ':stock' => (int)$stock,
                ':id'    => $id,
            ]);

            $fetchStmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
            $fetchStmt->execute([':id' => $id]);
            $updated = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            sendResponse(200, $updated);
            break;

        case 'DELETE':
            $rawBody = file_get_contents('php://input');
            $bodyData = [];
            if ($rawBody !== false && trim($rawBody) !== '') {
                $decoded = json_decode($rawBody, true);
                if (is_array($decoded)) {
                    $bodyData = $decoded;
                }
            }

            $id = parsePositiveInt($_GET['id'] ?? ($bodyData['id'] ?? null));
            if ($id === null) {
                sendResponse(400, ['error' => 'Valid product ID is required']);
            }

            $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $stmt->execute([':id' => $id]);

            if ($stmt->rowCount() === 0) {
                sendResponse(404, ['error' => 'Product not found']);
            }

            sendResponse(200, ['deleted' => true, 'id' => $id]);
            break;

        default:
            header('Allow: GET, POST, PUT, DELETE');
            sendResponse(405, ['error' => 'Method not allowed']);
    }
} catch (PDOException $e) {
    sendResponse(500, ['error' => 'Database error']);
}