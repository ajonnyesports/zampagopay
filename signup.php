<?php
require 'lib.php';
session_boot();
if (isset($_SESSION['uid'])) {
  if (q('SELECT 1 FROM users WHERE id=? AND blocked=0', [$_SESSION['uid']])->fetch()) { header('Location: dashboard.php'); exit; }
  unset($_SESSION['uid']);   // stale login
}
$msg = '';
$f = fn($k) => trim((string)($_POST[$k] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $pass = (string)($_POST['password'] ?? '');
  if (strlen($f('name')) < 2) $msg = 'Please enter your name.';
  elseif (!filter_var($f('email'), FILTER_VALIDATE_EMAIL)) $msg = 'Please enter a valid email.';
  elseif (!preg_match('/^[6-9]\d{9}$/', $f('mobile'))) $msg = 'Please enter a 10 digit mobile number.';
  elseif (strlen($pass) < 8) $msg = 'Password needs at least 8 characters.';
  elseif ($pass !== (string)($_POST['confirm'] ?? '')) $msg = 'Passwords do not match.';
  else try {
    q('INSERT INTO users(name,mobile,email,pass,api_key,secret) VALUES(?,?,?,?,?,?)', [$f('name'), $f('mobile'), strtolower($f('email')),
      password_hash($pass, PASSWORD_DEFAULT), 'pk_'.bin2hex(random_bytes(16)), bin2hex(random_bytes(24))]);
    session_regenerate_id(true);
    $_SESSION['uid'] = db()->lastInsertId();
    header('Location: dashboard.php'); exit;
  } catch (Throwable $x) {
    error_log($x->getMessage());
    $msg = str_contains($x->getMessage(), 'users.email') ? 'This email is already registered.' : 'Could not save the account: '.$x->getMessage();
  }
}
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#0c1b33"><link rel="manifest" href="manifest.json"><title>Sign up - AJonny Pay</title><link rel="stylesheet" href="style.css?v=5">
<header><a class="brand" href="index.php">AJonny Pay</a></header>
<main class="auth"><h1>Create your account</h1><p class="err"><?=e($msg)?></p>
<form method="post" class="card"><?=csrf_field()?>
<label>Name<input name="name" value="<?=e($f('name'))?>" required></label>
<label>Email<input type="email" name="email" value="<?=e($f('email'))?>" required></label>
<label>Mobile number<input type="tel" name="mobile" value="<?=e($f('mobile'))?>" pattern="[6-9][0-9]{9}" maxlength="10" required></label>
<label>Password<input type="password" name="password" minlength="8" required></label>
<label>Confirm password<input type="password" name="confirm" minlength="8" required></label>
<button>Sign up</button><p>Already have an account? <a href="signin.php">Sign in</a></p></form></main>
<script>for(const i of document.querySelectorAll("input[type=password]")){const b=document.createElement("button");b.type="button";b.className="peek";b.textContent="Show";b.onclick=()=>{const h=i.type==="password";i.type=h?"text":"password";b.textContent=h?"Hide":"Show"};i.after(b)}</script>
