<?php
// Permanent payment page: store.php?m=MERCHANT_ID
require 'lib.php';
session_boot();
$u = q('SELECT * FROM users WHERE id=? AND blocked=0', [(int)($_GET['m'] ?? 0)])->fetch();
if (!$u || !$u['upi']) { http_response_code(404); exit('Store not found'); }
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  // spam order diye monthly limit sesh kora atkate
  $recent = (int)q("SELECT COUNT(*) FROM orders WHERE user_id=? AND remark LIKE 'Store:%' AND created>?", [$u['id'], time()-600])->fetchColumn();
  if ($recent >= 20) $msg = 'Ektu pore abar cheshta korun.';
  else {
    $r = create_order($u, $_POST['amount'] ?? 0, '', '', (string)($_POST['mobile'] ?? ''), 'Store: '.($_POST['note'] ?? ''));
    if (isset($r['payment_url'])) { header('Location: '.$r['payment_url']); exit; }
    $msg = $r['error'];
  }
}
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="style.css?v=5">
<main class="slip"><h2><?=e($u['store'] ?: 'AJonny Pay')?></h2><?php if ($msg): ?><p class="flash"><?=e($msg)?></p><?php endif ?>
<form method="post"><?=csrf_field()?><label>Amount (₹)<input type="number" name="amount" min="1" max="100000" step="0.01" required></label><label>Mobile<input type="tel" name="mobile" maxlength="15"></label><label>Note<input name="note" maxlength="80"></label><button>Pay now</button></form></main>
