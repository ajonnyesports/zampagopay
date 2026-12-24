<?php
require 'lib.php'; session_boot();
$t = (string)($_GET['t'] ?? ''); $msg = '';
$r = $t ? q('SELECT id FROM users WHERE rt=? AND rt_exp>? AND blocked=0', [hash('sha256',$t), time()])->fetch() : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  if ($t) {
    $p = (string)($_POST['password'] ?? '');
    if (!$r) $msg = 'This link has expired. Ask for a new one.';
    elseif (strlen($p) < 8) $msg = 'Password needs at least 8 characters.';
    else { q('UPDATE users SET pass=?, rt=NULL, rt_exp=0 WHERE id=?', [password_hash($p, PASSWORD_DEFAULT), $r['id']]); header('Location: signin.php'); exit; }
  } else {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $x = q('SELECT id FROM users WHERE email=? AND blocked=0 AND COALESCE(rt_exp,0)<?', [$email, time()+1740])->fetch();
    if ($x) {
      $new = bin2hex(random_bytes(24));
      q('UPDATE users SET rt=?, rt_exp=? WHERE id=?', [hash('sha256',$new), time()+1800, $x['id']]);
      @mail($email, 'AJonny Pay password reset', "Reset link (30 minutes):\n".BASE_URL."/forgot.php?t=$new", 'From: no-reply@'.parse_url(BASE_URL, PHP_URL_HOST));
    }
    $msg = 'If that email is registered, a reset link has been sent.';
  }
}
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title>Reset password - AJonny Pay</title><link rel="stylesheet" href="style.css?v=5">
<main class="auth"><h1>Reset password</h1><p><?=e($msg)?></p>
<form method="post" class="card"><?=csrf_field()?>
<?php if ($t): ?><label>New password<input type="password" name="password" minlength="8" required></label><button>Save password</button>
<?php else: ?><label>Email<input type="email" name="email" required></label><button>Send reset link</button><?php endif ?>
<p><a href="signin.php">Sign in</a></p></form></main>
