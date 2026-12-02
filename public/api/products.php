<?php
declare(strict_types=1);

/**
 * ITCS333 A5 — Products CRUD API
 * Uses db() from src/db.php and prepared statements for all queries.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

/**
 * Helper to send a JSON response with an HTTP status code and exit.
 */
function sendResponse(int $statusCode, mixed $data): never
{
    http_response_code($statusCode);
    echo json_encode($data);
    exit;
}

/**
 * Helper to parse incoming JSON request body.
 */
function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sendResponse(400, ['error' => 'Invalid JSON payload']);
    }
    return $data;
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];
    $id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;

    // If ?id= was provided in the query string, ensure it is a valid positive integer
    if (isset($_GET['id']) && ($id === false || $id <= 0)) {
        sendResponse(400, ['error' => 'Invalid product ID']);
    }

    switch ($method) {
        case 'GET':
            if ($id !== null) {
                // Fetch a single product
                $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    sendResponse(404, ['error' => 'Product not found']);
                }
                sendResponse(200, $product);
            } else {
                // List all products
                $stmt = $pdo->query('SELECT * FROM products ORDER BY id ASC');
                $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
                sendResponse(200, $products);
            }
            break;

        case 'POST':
            $data = getJsonBody();

            // Validate required fields (Adjust fields to match your README/schema)
            $name = trim((string)($data['name'] ?? ''));
            $price = $data['price'] ?? null;
            $description = trim((string)($data['description'] ?? ''));
            $stock = $data['stock'] ?? 0;

            if ($name === '' || $price === null || !is_numeric($price) || (float)$price < 0) {
                sendResponse(400, ['error' => 'Valid name and non-negative price are required']);
            }
            if (!is_numeric($stock) || (int)$stock < 0) {
                sendResponse(400, ['error' => 'Stock must be a non-negative integer']);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO products (name, description, price, stock) 
                 VALUES (:name, :description, :price, :stock)'
            );
            $stmt->execute([
                ':name'        => $name,
                ':description' => $description,
                ':price'       => (float)$price,
                ':stock'       => (int)$stock,
            ]);

            $newId = (int)$pdo->lastInsertId();

            // Fetch and return the newly created resource
            $fetchStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
            $fetchStmt->execute([':id' => $newId]);
            $createdProduct = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            sendResponse(201, $createdProduct ?: ['id' => $newId]);
            break;

        case 'PUT':
            if ($id === null) {
                sendResponse(400, ['error' => 'Product ID is required for update']);
            }

            // Check if product exists first
            $checkStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
            $checkStmt->execute([':id' => $id]);
            $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                sendResponse(404, ['error' => 'Product not found']);
            }

            $data = getJsonBody();

            // Fall back to existing values if partial updates are allowed, or enforce full payload per README
            $name = isset($data['name']) ? trim((string)$data['name']) : $existing['name'];
            $description = isset($data['description']) ? trim((string)$data['description']) : $existing['description'];
            $price = $data['price'] ?? $existing['price'];
            $stock = $data['stock'] ?? $existing['stock'];

            if ($name === '' || !is_numeric($price) || (float)$price < 0) {
                sendResponse(400, ['error' => 'Valid name and non-negative price are required']);
            }
            if (!is_numeric($stock) || (int)$stock < 0) {
                sendResponse(400, ['error' => 'Stock must be a non-negative integer']);
            }

            $stmt = $pdo->prepare(
                'UPDATE products 
                 SET name = :name, description = :description, price = :price, stock = :stock 
                 WHERE id = :id'
            );
            $stmt->execute([
                ':name'        => $name,
                ':description' => $description,
                ':price'       => (float)$price,
                ':stock'       => (int)$stock,
                ':id'          => $id,
            ]);

            $fetchStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
            $fetchStmt->execute([':id' => $id]);
            sendResponse(200, $fetchStmt->fetch(PDO::FETCH_ASSOC));
            break;

        case 'DELETE':
            if ($id === null) {
                sendResponse(400, ['error' => 'Product ID is required for deletion']);
            }

            $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $stmt->execute([':id' => $id]);

            if ($stmt->rowCount() === 0) {
                sendResponse(404, ['error' => 'Product not found']);
            }

            // Use 200 with JSON message or 204 No Content depending on your README contract
            sendResponse(200, ['deleted' => true, 'id' => $id]);
            break;

        default:
            header('Allow: GET, POST, PUT, DELETE');
            sendResponse(405, ['error' => 'Method not allowed']);
    }
} catch (PDOException $e) {
    sendResponse(500, ['error' => 'Database error']);
}