<?php
require 'lib.php'; session_boot();
$u = q('SELECT id FROM users WHERE id=? AND blocked=0', [$_SESSION['uid'] ?? 0])->fetch();
if (!$u) { header('Location: signin.php'); exit; }
$st = $_GET['status'] ?? '';
$w = ['paid'=>" AND status='paid'", 'pending'=>" AND status='pending'", 'review'=>" AND status='pending' AND submitted_utr IS NOT NULL"][$st] ?? '';
header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="ajonny-pay-orders.csv"');
$o = fopen('php://output', 'w');
$safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'".$v : $v;   // CSV formula injection
fputcsv($o, ['order_id','ref','amount','status','utr','mobile','note','created'], ',', '"', '');
foreach (q("SELECT * FROM orders WHERE user_id=? AND COALESCE(test,0)=0$w ORDER BY created DESC", [$u['id']]) as $r)
  fputcsv($o, array_map($safe, [$r['id'],$r['ref'],number_format($r['paise']/100,2,'.',''),$r['status'],$r['utr'],$r['mobile'],$r['remark'],date('Y-m-d H:i',$r['created'])]), ',', '"', '');
