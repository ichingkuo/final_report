<?php
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'message' => 'Method not allowed']);
  exit;
}

$configPath = __DIR__ . DIRECTORY_SEPARATOR . 'db_config.php';
if (!file_exists($configPath)) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'message' => '請先把 db_config.example.php 複製成 db_config.php 並填入資料庫帳密']);
  exit;
}

$config = require $configPath;
$dsn = sprintf(
  'mysql:host=%s;port=%d;dbname=%s;charset=%s',
  $config['host'],
  $config['port'] ?? 3306,
  $config['database'],
  $config['charset'] ?? 'utf8mb4'
);

try {
  $pdo = new PDO($dsn, $config['username'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
  ]);
  $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'message' => '資料庫連線失敗：' . $e->getMessage()]);
  exit;
}

function ensure_live_tables(PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS live_users (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    frontend_id VARCHAR(40) NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(180) NOT NULL UNIQUE,
    role VARCHAR(40) NOT NULL DEFAULT 'user',
    gender VARCHAR(20) NOT NULL,
    age_group VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_vendor_reviews (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    festival_key VARCHAR(40) NOT NULL,
    vendor_frontend_id VARCHAR(40) NOT NULL,
    reviewer VARCHAR(100) NOT NULL,
    stars TINYINT UNSIGNED NOT NULL,
    content TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_forum_posts (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    frontend_id VARCHAR(40) NOT NULL UNIQUE,
    category VARCHAR(40) NOT NULL,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(100) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_forum_comments (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    post_frontend_id VARCHAR(40) NOT NULL,
    commenter VARCHAR(100) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_orders (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    festival_key VARCHAR(40) NOT NULL,
    order_no VARCHAR(60) NOT NULL UNIQUE,
    buyer_name VARCHAR(100) NOT NULL,
    buyer_email VARCHAR(180) NOT NULL,
    total_amount INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_order_items (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    order_no VARCHAR(60) NOT NULL,
    product_frontend_id VARCHAR(40) NOT NULL,
    product_name VARCHAR(180) NOT NULL,
    price INT UNSIGNED NOT NULL,
    qty INT UNSIGNED NOT NULL,
    subtotal INT UNSIGNED NOT NULL
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_email_logs (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    festival_key VARCHAR(40) NULL,
    recipient_email VARCHAR(180) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_admin_content (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    festival_key VARCHAR(40) NOT NULL,
    content_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_hotel_reviews (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    hotel_frontend_id VARCHAR(40) NOT NULL,
    reviewer VARCHAR(100) NOT NULL,
    content TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $pdo->exec("CREATE TABLE IF NOT EXISTS live_vendor_menus (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    festival_key VARCHAR(40) NOT NULL,
    vendor_key VARCHAR(80) NOT NULL,
    vendor_frontend_id VARCHAR(40) NOT NULL,
    vendor_name VARCHAR(180) NOT NULL,
    food_type VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    photo_data LONGTEXT NULL,
    updated_by VARCHAR(100) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_vendor_menu (festival_key, vendor_key)
  ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

ensure_live_tables($pdo);
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $input['action'] ?? '';

try {
  if ($action === 'register_user') {
    $user = $input['user'] ?? [];
    $frontendId = strval($user['id'] ?? '');
    $accountKey = strval($user['accountKey'] ?? ($frontendId !== '' ? $frontendId : ($user['name'] ?? uniqid('user_', true))));
    $internalEmail = preg_replace('/[^a-zA-Z0-9._-]/', '_', $accountKey) . '@no-email.local';
    $stmt = $pdo->prepare('INSERT INTO live_users (frontend_id, name, email, role, gender, age_group, created_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name), role=VALUES(role), gender=VALUES(gender), age_group=VALUES(age_group), updated_at=CURRENT_TIMESTAMP');
    $stmt->execute([
      $frontendId,
      $user['name'] ?? '未命名使用者',
      $internalEmail,
      $user['role'] ?? 'user',
      $user['gender'] ?? '',
      $user['ageGroup'] ?? '',
      isset($user['createdAt']) ? date('Y-m-d H:i:s', strtotime($user['createdAt'])) : date('Y-m-d H:i:s'),
    ]);
  } elseif ($action === 'save_vendor_menu') {
    $vendor = $input['vendor'] ?? [];
    $stmt = $pdo->prepare('INSERT INTO live_vendor_menus (festival_key, vendor_key, vendor_frontend_id, vendor_name, food_type, description, photo_data, updated_by) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE vendor_frontend_id=VALUES(vendor_frontend_id), vendor_name=VALUES(vendor_name), food_type=VALUES(food_type), description=VALUES(description), photo_data=COALESCE(VALUES(photo_data), photo_data), updated_by=VALUES(updated_by), updated_at=CURRENT_TIMESTAMP');
    $stmt->execute([
      $input['festival'] ?? 'all',
      strval($vendor['key'] ?? ''),
      strval($vendor['id'] ?? ''),
      $vendor['name'] ?? '',
      $vendor['type'] ?? '',
      $vendor['desc'] ?? '',
      array_key_exists('photo', $vendor) ? $vendor['photo'] : null,
      $input['updatedBy'] ?? '',
    ]);
  } elseif ($action === 'get_vendor_menus') {
    $stmt = $pdo->prepare('SELECT festival_key, vendor_key, vendor_frontend_id, vendor_name, food_type, description, photo_data, updated_at FROM live_vendor_menus WHERE festival_key = ? ORDER BY id ASC');
    $stmt->execute([$input['festival'] ?? 'all']);
    echo json_encode(['ok' => true, 'menus' => $stmt->fetchAll()]);
    exit;
  } elseif ($action === 'add_review') {
    $review = $input['review'] ?? [];
    $stmt = $pdo->prepare('INSERT INTO live_vendor_reviews (festival_key, vendor_frontend_id, reviewer, stars, content, created_at) VALUES (?,?,?,?,?,?)');
    $stmt->execute([
      $input['festival'] ?? 'megaport',
      strval($input['vendorId'] ?? ''),
      $review['user'] ?? '匿名',
      intval($review['stars'] ?? 0),
      $review['text'] ?? '',
      isset($review['createdAt']) ? date('Y-m-d H:i:s', strtotime($review['createdAt'])) : date('Y-m-d H:i:s'),
    ]);
  } elseif ($action === 'add_post') {
    $post = $input['post'] ?? [];
    $stmt = $pdo->prepare('INSERT INTO live_forum_posts (frontend_id, category, title, author, body, created_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title), body=VALUES(body)');
    $stmt->execute([
      strval($post['id'] ?? ''),
      $post['cat'] ?? 'review',
      $post['title'] ?? '',
      $post['author'] ?? '匿名',
      $post['body'] ?? '',
      isset($post['createdAt']) ? date('Y-m-d H:i:s', strtotime($post['createdAt'])) : date('Y-m-d H:i:s'),
    ]);
  } elseif ($action === 'add_comment') {
    $comment = $input['comment'] ?? [];
    $stmt = $pdo->prepare('INSERT INTO live_forum_comments (post_frontend_id, commenter, body, created_at) VALUES (?,?,?,?)');
    $stmt->execute([
      strval($input['postId'] ?? ''),
      $comment['user'] ?? '匿名',
      $comment['text'] ?? '',
      isset($comment['createdAt']) ? date('Y-m-d H:i:s', strtotime($comment['createdAt'])) : date('Y-m-d H:i:s'),
    ]);
  } elseif ($action === 'add_order') {
    $order = $input['order'] ?? [];
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('INSERT INTO live_orders (festival_key, order_no, buyer_name, buyer_email, total_amount, created_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE total_amount=VALUES(total_amount)');
    $stmt->execute([
      $input['festival'] ?? 'megaport',
      $order['id'] ?? '',
      $order['name'] ?? '',
      $order['email'] ?? 'no-email@local',
      intval($order['total'] ?? 0),
      isset($order['createdAt']) ? date('Y-m-d H:i:s', strtotime($order['createdAt'])) : date('Y-m-d H:i:s'),
    ]);
    $itemStmt = $pdo->prepare('INSERT INTO live_order_items (order_no, product_frontend_id, product_name, price, qty, subtotal) VALUES (?,?,?,?,?,?)');
    foreach (($order['items'] ?? []) as $item) {
      $itemStmt->execute([
        $order['id'] ?? '',
        strval($item['id'] ?? ''),
        $item['name'] ?? '',
        intval($item['price'] ?? 0),
        intval($item['qty'] ?? 0),
        intval($item['subtotal'] ?? 0),
      ]);
    }
    $pdo->commit();
  } elseif ($action === 'low_stock_email') {
    $stmt = $pdo->prepare('INSERT INTO live_email_logs (festival_key, recipient_email, subject, body) VALUES (?,?,?,?)');
    $stmt->execute([
      $input['festival'] ?? null,
      $input['to'] ?? '',
      $input['subject'] ?? '',
      $input['body'] ?? '',
    ]);
  } elseif ($action === 'admin_content') {
    $stmt = $pdo->prepare('INSERT INTO live_admin_content (festival_key, content_json) VALUES (?,?)');
    $stmt->execute([
      $input['festival'] ?? 'all',
      json_encode($input['content'] ?? [], JSON_UNESCAPED_UNICODE),
    ]);
  } elseif ($action === 'add_hotel_review') {
    $review = $input['review'] ?? [];
    $stmt = $pdo->prepare('INSERT INTO live_hotel_reviews (hotel_frontend_id, reviewer, content, created_at) VALUES (?,?,?,?)');
    $stmt->execute([
      strval($input['hotelId'] ?? ''),
      $review['user'] ?? '匿名',
      $review['text'] ?? '',
      isset($review['createdAt']) ? date('Y-m-d H:i:s', strtotime($review['createdAt'])) : date('Y-m-d H:i:s'),
    ]);
  } elseif ($action === 'reviews') {
    echo json_encode(['ok' => true, 'message' => 'reviews snapshot received']);
    exit;
  } else {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Unknown action']);
    exit;
  }

  echo json_encode(['ok' => true, 'message' => 'saved']);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  http_response_code(500);
  echo json_encode(['ok' => false, 'message' => '儲存失敗：' . $e->getMessage()]);
}
