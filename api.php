<?php
require 'lib.php'; require 'verify.php';
header('Content-Type: application/json');
function out(array $d, int $c = 200) { http_response_code($c); exit(json_encode($d)); }
$key = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
$test = str_starts_with($key, 'test_');
$u = q('SELECT * FROM users WHERE api_key=? AND blocked=0', [$test ? substr($key,5) : $key])->fetch();
if (!$u) out(['error'=>'Invalid API key'], 401);
$a = $_GET['action'] ?? '';
if ($a === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
  $r = create_order($u, $in['amount'] ?? 0, (string)($in['order_id'] ?? ''), (string)($in['redirect_url'] ?? ''),
    (string)($in['customer_mobile'] ?? ''), (string)($in['remark'] ?? ''), $test);
  out($r, isset($r['error']) ? 422 : 201);
}
if ($a === 'status') {
  $o = q('SELECT * FROM orders WHERE user_id=? AND COALESCE(test,0)=? AND (id=? OR ref=?)', [$u['id'], (int)$test, $_GET['id'] ?? '', ($test ? 'TEST-' : '').($_GET['id'] ?? '')])->fetch();
  if (!$o) out(['error'=>'Order not found'], 404);
  if (paytm_check($u, $o)) $o = q('SELECT * FROM orders WHERE id=?', [$o['id']])->fetch();
  out(['order_id'=>$o['id'],'ref'=>$o['ref'],'amount'=>$o['paise']/100,'status'=>$o['status'],'utr'=>$o['utr'],'test'=>(bool)$o['test']]);
}
if ($a === 'list') {
  $rows = q('SELECT id,ref,paise,status,utr,created FROM orders WHERE user_id=? AND COALESCE(test,0)=? ORDER BY created DESC LIMIT 50', [$u['id'], (int)$test])->fetchAll();
  out(['orders'=>array_map(fn($o) => ['order_id'=>$o['id'],'ref'=>$o['ref'],'amount'=>$o['paise']/100,'status'=>$o['status'],'utr'=>$o['utr'],'created'=>(int)$o['created']], $rows)]);
}
if ($a === 'cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  // UTR submit kora order cancel hobe na
  $n = q("UPDATE orders SET status='cancelled' WHERE id=? AND user_id=? AND COALESCE(test,0)=? AND status='pending' AND submitted_utr IS NULL", [$_GET['id'] ?? '', $u['id'], (int)$test])->rowCount();
  out($n ? ['status'=>'cancelled'] : ['error'=>'Order cancel kora jabe na'], $n ? 200 : 409);
}
out(['error'=>'Unknown action'], 404);
