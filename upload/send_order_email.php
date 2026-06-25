<?php
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'message' => 'Method not allowed']);
  exit;
}

$order = json_decode(file_get_contents('php://input'), true);
if (!$order || empty($order['email']) || empty($order['id']) || empty($order['items'])) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'message' => '訂單資料不完整']);
  exit;
}

$to = filter_var($order['email'], FILTER_VALIDATE_EMAIL);
if (!$to) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'message' => 'Email 格式不正確']);
  exit;
}

$name = trim($order['name'] ?? '樂迷');
$orderId = preg_replace('/[^A-Za-z0-9_-]/', '', $order['id']);
$total = intval($order['total'] ?? 0);
$festival = trim($order['festival'] ?? '高屏祭總匯');

$lines = [];
foreach ($order['items'] as $item) {
  $itemName = trim($item['name'] ?? '商品');
  $qty = intval($item['qty'] ?? 0);
  $subtotal = intval($item['subtotal'] ?? 0);
  $lines[] = "{$itemName} x {$qty} = NT$" . number_format($subtotal);
}

$subject = "{$festival} 訂單成立通知 {$orderId}";
$body = "{$name} 你好：\n\n你的訂單已成立。\n\n訂單編號：{$orderId}\n訂單明細：\n" .
  implode("\n", $lines) .
  "\n\n總金額：NT$" . number_format($total) .
  "\n\n請保留此信件作為訂單紀錄。\n{$festival}";

function send_with_phpmailer($to, $subject, $body) {
  $configPath = __DIR__ . DIRECTORY_SEPARATOR . 'mail_config.php';
  $autoload = __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
  if (!file_exists($configPath) || !file_exists($autoload)) return [false, 'PHPMailer 或 mail_config.php 尚未設定'];

  $config = require $configPath;
  require_once $autoload;

  $mail = new PHPMailer\PHPMailer\PHPMailer(true);
  try {
    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = $config['secure'] ?? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = intval($config['port'] ?? 587);
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($config['from_email'], $config['from_name'] ?? '高屏祭總匯');
    $mail->addAddress($to);
    $mail->Subject = $subject;
    $mail->Body = $body;
    $mail->send();
    return [true, 'sent'];
  } catch (Throwable $e) {
    return [false, $e->getMessage()];
  }
}

[$sent, $message] = send_with_phpmailer($to, $subject, $body);
if (!$sent) {
  $headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: 高屏祭總匯 <no-reply@kp-festival.local>',
    'Reply-To: no-reply@kp-festival.local',
  ];
  $sent = @mail($to, $subject, $body, implode("\r\n", $headers));
  $message = $sent ? 'sent by mail()' : $message;
}

$logDir = __DIR__ . DIRECTORY_SEPARATOR . 'mail_logs';
if (!is_dir($logDir)) @mkdir($logDir, 0777, true);
@file_put_contents(
  $logDir . DIRECTORY_SEPARATOR . date('Ymd_His') . "_{$orderId}.json",
  json_encode(['to' => $to, 'subject' => $subject, 'body' => $body, 'sent' => $sent, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
);

if (!$sent) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'message' => 'Email 未寄出：' . $message]);
  exit;
}

echo json_encode(['ok' => true, 'message' => '訂單 Email 已寄出']);
