<?php require 'app.php';
$k = $_POST['buy'] ?? '';
if ($u['id']!=1 && isset(PLANS[$k]) && PLANS[$k]['price']>0) {   // app.php has already checked CSRF
  $admin = q('SELECT * FROM users WHERE id=1')->fetch();
  $r = create_order($admin, PLANS[$k]['price'], '', BASE_URL.'/plans.php', (string)$u['mobile'], PLANS[$k]['name'].' plan, merchant #'.$u['id']);
  if (isset($r['order_id'])) { q('UPDATE orders SET buy_uid=?, buy_plan=? WHERE id=?', [$u['id'], $k, $r['order_id']]); header('Location: '.$r['payment_url']); exit; }
  $msg = 'Online payment is not available right now. Contact the admin.';
}
head('Plan'); $cur = plan_of($u); $used = month_orders((int)$u['id']); ?>
<section class="panel"><h2><?=$u['id']==1?'Owner: no limit':e(PLANS[$cur]['name']).' plan'?></h2>
<p><?=$used?> orders this month<?=$u['id']==1?'':' of '.number_format(PLANS[$cur]['limit'])?></p>
<?php if ($u['id']!=1): ?><progress max="<?=PLANS[$cur]['limit']?>" value="<?=$used?>"></progress><?php endif ?>
<?php if ($cur!=='free'): ?><p class="muted">Valid until <?=date('d M Y', $u['plan_until'])?></p><?php endif ?></section>
<div class="plans"><?php foreach (PLANS as $k=>$p): ?><div class="card<?=$k===$cur?' current':''?>"><h3><?=e($p['name'])?></h3><b>₹<?=$p['price']?><small> / month</small></b><p><?=number_format($p['limit'])?> orders a month</p><?php if ($u['id']!=1 && $p['price']>0): ?><form method="post"><?=csrf_field()?><button name="buy" value="<?=$k?>">Pay for 30 days</button></form><?php endif ?></div><?php endforeach ?></div>
<?php foot();
