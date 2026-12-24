<?php
require 'lib.php';
session_boot();
if (($_SESSION['uid'] ?? 0) != 1) { http_response_code(403); exit('Admin only'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0); $do = $_POST['do'] ?? '';
  if ($id > 1 && $do === 'block') q('UPDATE users SET blocked=1-blocked WHERE id=?', [$id]);
  if ($id > 1 && $do === 'plan' && isset(PLANS[$_POST['plan'] ?? ''])) q('UPDATE users SET plan=?, plan_until=? WHERE id=?', [$_POST['plan'], time()+30*86400, $id]);
  if ($id > 1 && $do === 'reset') { $t = bin2hex(random_bytes(6)); q('UPDATE users SET pass=? WHERE id=?', [password_hash($t, PASSWORD_DEFAULT), $id]); $_SESSION['flash'] = "Temporary password for merchant #$id: $t"; }
  header('Location: admin.php'); exit;
}
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#0c1b33"><link rel="manifest" href="manifest.json"><title>Admin - AJonny Pay</title><link rel="stylesheet" href="style.css?v=5">
<main><h1>Merchants</h1><p><a href="dashboard.php">Back to dashboard</a> | <a href="health.php">Server check</a></p>
<?php if (!empty($_SESSION['flash'])): ?><p class="flash"><?=e($_SESSION['flash'])?></p><?php unset($_SESSION['flash']); endif;
$t = q("SELECT (SELECT COUNT(*) FROM users) m, COUNT(*) n, COALESCE(SUM(CASE WHEN status='paid' THEN paise END),0) s FROM orders WHERE COALESCE(test,0)=0")->fetch(); ?>
<p><b><?=$t['m']?></b> merchants, <b><?=$t['n']?></b> orders, <b>₹<?=number_format($t['s']/100,2)?></b> verified</p>
<?php foreach (q("SELECT u.*, COUNT(o.id) n, COALESCE(SUM(CASE WHEN o.status='paid' THEN o.paise END),0) s FROM users u LEFT JOIN orders o ON o.user_id=u.id AND COALESCE(o.test,0)=0 GROUP BY u.id ORDER BY u.id") as $m): ?>
<div class="card"><b><?=e($m['name'] ?: $m['email'])?></b><p class="muted"><?=e($m['email'])?> <?=e($m['mobile'])?></p>
<p><?=$m['n']?> orders, ₹<?=number_format($m['s']/100,2)?> received</p>
<?php if ($m['id'] != 1): ?><p>Plan: <?=e(PLANS[plan_of($m)]['name'])?><?=plan_of($m)!=='free'?' until '.date('d M Y',$m['plan_until']):''?></p>
<form method="post"><?=csrf_field()?><input type="hidden" name="id" value="<?=$m['id']?>"><select name="plan" aria-label="Plan"><?php foreach (PLANS as $k=>$p): ?><option value="<?=$k?>"<?=$k===plan_of($m)?' selected':''?>><?=$p['name']?></option><?php endforeach ?></select><button name="do" value="plan">Set plan for 30 days</button><button name="do" value="reset" class="alt">Reset password</button><button name="do" value="block" class="alt"><?=$m['blocked']?'Unblock':'Block'?></button></form><?php endif ?></div>
<?php endforeach ?></main>
