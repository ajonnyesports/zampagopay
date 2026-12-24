<?php
require 'lib.php';
session_boot();
if (isset($_SESSION['uid']) && q('SELECT 1 FROM users WHERE id=? AND blocked=0', [$_SESSION['uid']])->fetch()) { header('Location: dashboard.php'); exit; }
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $r = q('SELECT * FROM users WHERE email=? AND blocked=0', [strtolower(trim((string)($_POST['email'] ?? '')))])->fetch();
  if ($r && password_verify((string)($_POST['password'] ?? ''), $r['pass'])) {
    session_regenerate_id(true); $_SESSION['uid'] = $r['id']; header('Location: dashboard.php'); exit;
  }
  sleep(2); $msg = 'Email or password is incorrect.';
}
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#0c1b33"><link rel="manifest" href="manifest.json"><title>Sign in - AJonny Pay</title><link rel="stylesheet" href="style.css?v=5">
<header><a class="brand" href="index.php">AJonny Pay</a></header>
<main class="auth"><h1>Sign in</h1><p class="err"><?=e($msg)?></p>
<form method="post" class="card"><?=csrf_field()?>
<label>Email<input type="email" name="email" required></label>
<label>Password<input type="password" name="password" required></label>
<button>Sign in</button><p><a href="forgot.php">Forgot password?</a></p><p>New here? <a href="signup.php">Sign up</a></p></form></main>
<script>for(const i of document.querySelectorAll("input[type=password]")){const b=document.createElement("button");b.type="button";b.className="peek";b.textContent="Show";b.onclick=()=>{const h=i.type==="password";i.type=h?"text":"password";b.textContent=h?"Hide":"Show"};i.after(b)}</script>
