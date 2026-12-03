<?php
// Receives the intake form, saves it, emails a copy.
const NOTIFY = 'mike@thedayoneplaybook.com';
const FROM   = 'forms@thedayoneplaybook.com';

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }

$raw = file_get_contents('php://input', false, null, 0, 200000);
$data = json_decode($raw, true);
if (!is_array($data) || empty($data['biz']) || empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
  http_response_code(400); echo '{"ok":false,"error":"Missing business name or email"}'; exit;
}

// crude flood guard: max 5 submissions per IP per hour
$dir = __DIR__ . '/submissions';
if (!is_dir($dir)) { mkdir($dir, 0750, true); file_put_contents("$dir/.htaccess", "Require all denied\nDeny from all\n"); }
$ip = $_SERVER['REMOTE_ADDR'] ?? 'x';
$recent = 0;
foreach (glob("$dir/*.json") as $file) {
  if (filemtime($file) > time() - 3600) { $j = json_decode(file_get_contents($file), true); if (($j['_ip'] ?? '') === $ip) $recent++; }
}
if ($recent >= 5) { http_response_code(429); echo '{"ok":false,"error":"Too many submissions"}'; exit; }

$data['_ip'] = $ip;
$data['_received'] = date('c');
$slug = preg_replace('/[^a-z0-9]+/', '-', strtolower(substr($data['biz'], 0, 40)));
$name = date('Ymd-His') . '-' . trim($slug, '-') . '.json';
file_put_contents("$dir/$name", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// readable email
$lines = [];
foreach ($data as $k => $v) {
  if ($k[0] === '_') continue;
  if (is_array($v)) $v = implode(', ', $v);
  if ($v === '' || $v === null) continue;
  $lines[] = strtoupper($k) . ': ' . str_replace(["\r", "\n"], [' ', "\n    "], (string)$v);
}
$biz = str_replace(["\r", "\n"], ' ', $data['biz']);
$subject = 'New intake: ' . $biz . ' [' . ($data['plan'] ?? '') . ']';
$body = implode("\n", $lines) . "\n\nSaved as $name";
$headers = "From: The Day One Playbook <" . FROM . ">\r\nReply-To: " . $data['email'] . "\r\nContent-Type: text/plain; charset=UTF-8";
@mail(NOTIFY, $subject, $body, $headers);

echo '{"ok":true}';
