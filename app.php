<?php
require __DIR__.'/lib.php'; require __DIR__.'/verify.php';
session_boot();
function back(string $m): void { $_SESSION['flash'] = $m; header('Location: '.basename($_SERVER['SCRIPT_NAME'])); exit; }
function money(int $p): string { return '₹'.number_format($p/100, 2); }
$msg = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
$u = isset($_SESSION['uid']) ? q('SELECT * FROM users WHERE id=? AND blocked=0', [$_SESSION['uid']])->fetch() : null;
if (!$u) { header('Location: signin.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $do = $_POST['do'] ?? '';
  $f = fn($k) => trim((string)($_POST[$k] ?? ''));
  if ($u && $do === 'logout') { session_destroy(); header('Location: index.php'); exit; }
  elseif ($u && $do === 'save') {
    $gp = str_replace(' ', '', $f('gpass'));
    q('UPDATE users SET store=?,upi=?,gmail=?,gpass=?,webhook=?,mid=? WHERE id=?',
      [$f('store'), $f('upi'), $f('gmail'), $gp ? seal($gp) : $u['gpass'], $f('webhook'), preg_replace('/[^A-Za-z0-9]/', '', $f('mid')), $u['id']]);
    back('Saved.');
  } elseif ($u && in_array($do, ['approve','reject','recheck'], true)) {
    $o = q("SELECT * FROM orders WHERE id=? AND user_id=? AND status='pending'", [$f('id'), $u['id']])->fetch();
    if ($o && $o['submitted_utr']) {
      $utr = $o['submitted_utr'];
      if ($do === 'reject') q('UPDATE orders SET submitted_utr=NULL WHERE id=?', [$o['id']]);
      elseif ($do === 'recheck' && verify_utr($u, $o, $utr) !== 'paid') $msg = 'Matching payment mail not found.';
      else try {
        if (q("UPDATE orders SET status='paid', utr=? WHERE id=? AND status='pending'", [$utr, $o['id']])->rowCount()) {
          $o['utr'] = $utr; send_webhook($u, $o);
        }
      } catch (PDOException $x) { $msg = 'This UTR is already used.'; }
    }
  } elseif ($do === 'regen') {
    q('UPDATE users SET api_key=?, secret=? WHERE id=?', ['pk_'.bin2hex(random_bytes(16)), bin2hex(random_bytes(24)), $u['id']]);
    back('Saved.');
  } elseif ($do === 'password') {
    $new = (string)($_POST['new'] ?? '');
    if (!password_verify((string)($_POST['old'] ?? ''), $u['pass'])) $msg = 'Current password is wrong.';
    elseif (strlen($new) < 8) $msg = 'Password needs at least 8 characters.';
    else { q('UPDATE users SET pass=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]); back('Password changed.'); }
  } elseif ($do === 'resend') {
    $o = q("SELECT * FROM orders WHERE id=? AND user_id=? AND status='paid'", [$f('id'), $u['id']])->fetch();
    if ($o) { send_webhook($u, $o); back('Webhook sent. Check its status below.'); }
  } elseif ($u && $do === 'order') {
    $r = create_order($u, $f('amount'), $f('ref'), '', $f('mobile'), $f('remark'));
    if (isset($r['payment_url'])) { $_SESSION['link'] = $r['payment_url']; back('Payment link created.'); }
    $msg = $r['error'];
  }
}

function head(string $title): void { global $u, $msg;
  $here = basename($_SERVER['SCRIPT_NAME']);
  $nav = ['dashboard.php'=>'Overview','links.php'=>'Payment links','orders.php'=>'Orders','webhooks.php'=>'Webhooks','settings.php'=>'Settings','developers.php'=>'Developers','plans.php'=>'Plan','security.php'=>'Security'];
  if ($u['id']==1) $nav['admin.php'] = 'Merchants';
  $icons = ['dashboard.php'=>'M3 11l9-8 9 8v10h-6v-6H9v6H3z','links.php'=>'M10 14a4 4 0 006 0l4-4a4 4 0 00-6-6l-1 1M14 10a4 4 0 00-6 0l-4 4a4 4 0 006 6l1-1',
    'orders.php'=>'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6','webhooks.php'=>'M4 12h12M12 6l6 6-6 6M20 4v16','settings.php'=>'M4 7h16M4 17h16M9 4v6M15 14v6',
    'developers.php'=>'M8 7l-5 5 5 5M16 7l5 5-5 5','security.php'=>'M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z','plans.php'=>'M3 6h18v12H3zM3 10h18','admin.php'=>'M9 11a4 4 0 100-8 4 4 0 000 8zM2 21c0-4 3-6 7-6s7 2 7 6M17 4a4 4 0 010 7M19 15c2 1 3 3 3 6'];
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#0c1b33"><link rel="manifest" href="manifest.json"><title><?=e($title)?> - AJonny Pay</title><link rel="stylesheet" href="style.css?v=5">
<div class="shell"><aside><a class="brand" href="dashboard.php">AJonny Pay</a><nav>
<?php foreach ($nav as $file=>$label): ?><a href="<?=$file?>"<?=in_array($file,['settings.php','developers.php','plans.php','security.php','admin.php'])?' class="extra"':''?><?=$file===$here?' aria-current="page"':''?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?=$icons[$file]?>"/></svg><?=$label?></a><?php endforeach ?><button type="button" class="more<?=in_array($here,['settings.php','developers.php','plans.php','security.php','admin.php'])?' on':''?>" aria-expanded="false" onclick="this.setAttribute('aria-expanded',this.parentNode.classList.toggle('open'))"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h.01M12 12h.01M19 12h.01"/></svg>More</button></nav>
<form method="post" action="dashboard.php"><?=csrf_field()?><button class="alt" name="do" value="logout">Log out</button></form></aside>
<div class="page"><div class="top"><h1><?=e($title)?></h1><?php if ($here!=='links.php'): ?><a class="btn" href="links.php">New payment link</a><?php endif ?></div><?php if (!$u['upi'] && $here!=='settings.php'): ?><p class="flash">Add your UPI ID to start taking payments. <a href="settings.php">Open Settings</a></p><?php endif ?><?php if ($msg): ?><p class="flash" role="status"><?=e($msg)?></p><?php endif ?>
<?php }
function foot(): void { echo '</div></div>'; }
