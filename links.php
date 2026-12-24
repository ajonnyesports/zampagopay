<?php require 'app.php'; head('Payment links'); ?>
<?php $link = $_SESSION['link'] ?? ''; ?>
<?php if ($link): ?><section class="panel"><h2>Your latest link</h2><code><?=e($link)?></code><button onclick="navigator.clipboard.writeText(<?=e(json_encode($link))?>);this.textContent='Copied'">Copy link</button></section><?php endif ?>
<section class="panel"><h2>Your permanent store link</h2><code><?=e(BASE_URL.'/store.php?m='.$u['id'])?></code></section>
<form method="post" class="panel"><?=csrf_field()?><label>Amount (₹)<input type="number" name="amount" min="1" max="100000" step="0.01" required></label><label>Your order number (optional)<input name="ref" maxlength="64"></label><label>Customer mobile (optional)<input type="tel" name="mobile" maxlength="15"></label><label>Note (optional)<input name="remark" maxlength="100"></label><button name="do" value="order">Create link</button></form>
<?php foot();
