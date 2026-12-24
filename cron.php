<?php
require 'lib.php'; require 'verify.php';
if (PHP_SAPI !== 'cli' && (APP_KEY === 'CHANGE-THIS-to-a-long-random-string' || !hash_equals(hash_hmac('sha256','cron',APP_KEY), (string)($_GET['key'] ?? '')))) { http_response_code(403); exit('Denied'); }
$user = fn($id) => q('SELECT * FROM users WHERE id=?', [$id])->fetch();
// Paytm pending orders
foreach (q("SELECT o.* FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='pending' AND u.mid<>'' AND u.blocked=0 AND o.created>? ORDER BY COALESCE(o.last_check,0) LIMIT 20", [time()-86400])->fetchAll() as $o)
  paytm_check($user($o['user_id']), $o);
// failed webhooks retry (max 5)
foreach (q("SELECT * FROM orders WHERE status='paid' AND wh_ok=0 AND wh_tries<5 AND wh_at<=?-60*wh_tries*wh_tries LIMIT 10", [time()])->fetchAll() as $o)
  send_webhook($user($o['user_id']), $o);
echo "done\n";
