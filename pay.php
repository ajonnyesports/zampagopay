<?php
require 'lib.php'; require 'verify.php';
session_boot();
$o = q('SELECT * FROM orders WHERE id=?', [$_GET['id'] ?? ''])->fetch();
if (!$o) { http_response_code(404); exit('Order not found'); }
$u = q('SELECT * FROM users WHERE id=?', [$o['user_id']])->fetch();
if (paytm_check($u, $o)) $o = q('SELECT * FROM orders WHERE id=?', [$o['id']])->fetch();
if (isset($_GET['json'])) { header('Content-Type: application/json'); header('Access-Control-Allow-Origin: *'); exit(json_encode(['status'=>$o['status']])); }
if ($u['blocked'] && $o['status'] !== 'paid') exit('This merchant is not accepting payments.');
if ($o['status'] === 'cancelled') exit('This order was cancelled.');
$msg = '';
if (!empty($o['test'])) {
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && $o['status'] === 'pending') {
    csrf_check(); $o['utr'] = 'TEST'.strtoupper(bin2hex(random_bytes(6)));
    if (q("UPDATE orders SET status='paid', utr=? WHERE id=? AND status='pending'", [$o['utr'], $o['id']])->rowCount()) send_webhook($u, $o);
    header('Location: pay.php?id='.$o['id']); exit;
  }
  echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="style.css?v=5"><main class="slip"><h2>Test payment (no real money)</h2><p>₹'.number_format($o['paise']/100,2).'</p>';
  echo $o['status']==='paid' ? '<h2 class="ok">Test successful</h2>'.($o['redirect'] ? '<a class="btn" href="'.e($o['redirect']).'">Back to store</a>' : '') : '<form method="post">'.csrf_field().'<button>Simulate success</button></form>';
  exit('</main>');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $o['status'] === 'pending') {
  csrf_check();
  $utr = preg_replace('/^FMPIB/', '', strtoupper(preg_replace('/[\s\-]/', '', (string)($_POST['utr'] ?? ''))));
  if (!preg_match('/^(?=.*\d)[A-Z0-9]{8,40}$/', $utr)) $msg = 'UTR / Transaction ID sahi se daalo.';
  elseif (time() > $o['created']+86400 || $o['tries'] >= 8) $msg = 'Limit khatam. Merchant se contact karo.';
  elseif (time()-$o['last_try'] < 15) $msg = '15 second baad dobara try karo.';
  else {
    q('UPDATE orders SET tries=tries+1, last_try=? WHERE id=?', [time(), $o['id']]);
    $r = q('SELECT 1 FROM orders WHERE utr=?', [$utr])->fetch() ? 'used' : ($u['gmail'] && $u['gpass'] ? verify_utr($u, $o, $utr) : 'manual');
    if ($r === 'paid') {
      try {
        if (q("UPDATE orders SET status='paid', utr=? WHERE id=? AND status='pending'", [$utr, $o['id']])->rowCount()) {
          $o['status'] = 'paid'; $o['utr'] = $utr; send_webhook($u, $o);
        }
      } catch (PDOException $x) { $msg = 'Ye UTR pehle use ho chuka hai.'; }
    } else {
      if ($r !== 'used') { q("UPDATE orders SET submitted_utr=? WHERE id=? AND status='pending'", [$utr, $o['id']]); $o['submitted_utr'] = $utr; }
      $msg = ['used'=>'Ye UTR pehle use ho chuka hai.', 'error'=>'Verification abhi available nahi. Thodi der me try karo.',
      'manual'=>'UTR submitted. The merchant will confirm it.', 'not_found'=>'Payment abhi nahi mili. 1 minute baad dobara Verify dabao.'][$r];
    }
  }
}
$amt = number_format($o['paise']/100, 2, '.', '');
$upi = 'upi://pay?'.http_build_query(['pa'=>$u['upi'],'pn'=>$u['store'],'am'=>$amt,'cu'=>'INR','tn'=>$o['id']] + ($u['mid'] ? ['tr'=>$o['id']] : []), '', '&', PHP_QUERY_RFC3986);
$left = max(0, $o['created']+ORDER_TTL-time());
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#0c1b33"><link rel="manifest" href="manifest.json"><title>Pay ₹<?=e($amt)?></title><link rel="stylesheet" href="style.css?v=5">
<main class="slip">
<p><?=e($u['store'])?></p><h1>₹<?=e($amt)?></h1><p class="muted">Order <?=e($o['id'])?></p>
<?php if ($o['status']==='paid'): ?>
  <h2 class="ok">Payment received</h2><p>UTR <?=e($o['utr'])?></p>
  <?php if ($o['redirect']): ?><a class="btn" href="<?=e($o['redirect'])?>">Back to store</a><?php endif ?>
<?php else: ?>
  <?php if ($left): ?>
    <div id="qr"></div><p class="muted">Scan with any UPI app. Time left <b id="t"></b></p><p class="upi"><span><?=e($u['upi'])?></span><button type="button" class="alt" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent);this.textContent='Copied'">Copy UPI ID</button></p><a class="btn" href="<?=e($upi)?>">Open UPI app</a>
    <div class="apps"><?php foreach (['Google Pay'=>'tez://upi/pay','PhonePe'=>'phonepe://pay','Paytm'=>'paytmmp://pay'] as $n=>$scheme): ?><a href="<?=e(str_replace('upi://pay', $scheme, $upi))?>"><?=$n?></a><?php endforeach ?></div>
  <?php else: ?><p class="err">QR expire ho gaya. Payment ho chuki hai to UTR daalo, warna naya order banao.</p><?php endif ?>
  <form method="post"><?=csrf_field()?><label>Payment ke baad UTR / Transaction ID<input name="utr" required maxlength="50"></label><button>Verify payment</button></form>
  <p class="err"><?=e($msg)?></p>
  <?php if ($o['submitted_utr']): ?><p class="muted">UTR <?=e($o['submitted_utr'])?> is waiting for review.</p><?php endif ?>
  <?php if ($o['submitted_utr'] || $u['mid']): ?>
  <script>setInterval(()=>fetch('pay.php?id=<?=e($o['id'])?>&json=1').then(r=>r.json()).then(d=>{if(d.status==='paid')location.href=location.href}),8000)</script><?php endif ?>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <script>
  const el=document.getElementById('qr');
  if(el){new QRCode(el,{text:<?=json_encode($upi, JSON_HEX_TAG)?>,width:220,height:220});
  let s=<?=$left?>;const tick=()=>{document.getElementById('t').textContent=Math.floor(s/60)+':'+String(s%60).padStart(2,'0');if(s-->0)setTimeout(tick,1000);else location.href=location.href};tick();}
  </script>
<?php endif ?>
</main>
