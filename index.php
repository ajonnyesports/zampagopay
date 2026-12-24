<?php require 'lib.php'; session_boot(); $in = isset($_SESSION['uid']); ?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#0c1b33"><link rel="manifest" href="manifest.json"><title>AJonny Pay - UPI payments to your own account</title><link rel="stylesheet" href="style.css?v=5">
<header><a class="brand" href="index.php">AJonny Pay</a><nav><?php if ($in): ?><a href="dashboard.php">Dashboard</a><?php else: ?><a href="signin.php">Sign in</a><a href="signup.php">Sign up</a><?php endif ?></nav></header>
<main class="wide">
<section class="hero"><h1>Take UPI payments straight into your own account</h1>
<p>Create a payment link, show a QR, and get your website updated when the money arrives.</p>
<a class="btn" href="<?=$in?'dashboard.php':'signup.php'?>"><?=$in?'Open dashboard':'Create free account'?></a></section>
<h2>How it works</h2>
<ol class="steps"><li>Add your UPI ID and Gmail in Settings.</li><li>Create a payment link or call the API.</li><li>Your customer pays and enters the UTR.</li><li>AJonny Pay checks the payment mail and marks the order paid.</li></ol>
<h2>Pricing</h2>
<div class="plans"><?php foreach (PLANS as $p): ?><div class="card"><h3><?=e($p['name'])?></h3><b>₹<?=$p['price']?><small> / month</small></b><p><?=number_format($p['limit'])?> orders a month</p></div><?php endforeach ?></div>
<section class="card"><h2>For developers</h2><p>Order API, status API and signed webhooks.</p><a href="docs.php">Read the API docs</a></section>
<p class="legal"><a href="legal.php">Terms, privacy and refunds</a></p>
</main>
