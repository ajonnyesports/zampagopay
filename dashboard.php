<?php require 'app.php'; head('Overview'); ?>
<?php
$days = [];
for ($i=6; $i>=0; $i--) { $t = strtotime("today -$i day");
  $days[date('D', $t)] = (int)q("SELECT COALESCE(SUM(paise),0) s FROM orders WHERE user_id=? AND status='paid' AND COALESCE(test,0)=0 AND created>=? AND created<?", [$u['id'], $t, $t+86400])->fetch()['s']; }
$s = q("SELECT COUNT(*) total, COALESCE(SUM(status='paid'),0) paid, COALESCE(SUM(CASE WHEN status='paid' THEN paise END),0) sum,
  COALESCE(SUM(status='pending' AND submitted_utr IS NOT NULL),0) review FROM orders WHERE user_id=? AND COALESCE(test,0)=0", [$u['id']])->fetch();
$max = max(1, max($days)); $rows = q('SELECT * FROM orders WHERE user_id=? ORDER BY created DESC LIMIT 6', [$u['id']])->fetchAll(); ?>
<section class="ledger"><div><p>Collected today</p><strong><?=money(end($days))?></strong></div>
<div class="bars" aria-label="Last 7 days collection"><?php foreach ($days as $d=>$v): ?><div title="<?=money($v)?>"><i style="height:<?=round($v*100/$max)?>%"></i><span><?=$d?></span></div><?php endforeach ?></div></section>
<dl class="stats"><div><dt>Total received<dd><?=money($s['sum'])?></div><div><dt>Paid orders<dd><?=$s['paid']?> of <?=$s['total']?></div><div><dt>Success rate<dd><?=$s['total']?round($s['paid']*100/$s['total']):0?>%</div><div><dt><a href="orders.php?status=review">Waiting review</a><dd><?=$s['review']?></div></dl>
<h2>Latest orders</h2>
<div class="panel scroll"><table class="cards"><thead><tr><th>Order<th>Amount<th>Status<th>UTR<th>Date<th>Action</tr></thead><tbody>
<?php foreach ($rows as $o): ?><tr><td data-label="Order"><a href="pay.php?id=<?=e($o['id'])?>"><?=e($o['ref'])?></a><small><?=e(trim($o['mobile'].' '.$o['remark']))?></small><td data-label="Amount" class="num"><?=money($o['paise'])?><td data-label="Status"><span class="tag <?=e($o['status'])?>"><?=e($o['status']==='paid'?'Paid':($o['submitted_utr']?'Review':'Pending'))?></span><td data-label="UTR"><?=e($o['utr'] ?: $o['submitted_utr'])?><td data-label="Date"><?=date('d M, H:i', $o['created'])?><td>
<?php if ($o['status']==='pending' && $o['submitted_utr']): ?><form method="post" class="row"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($o['id'])?>"><button name="do" value="recheck">Recheck</button><button name="do" value="approve">Approve</button><button name="do" value="reject" class="alt">Reject</button></form><?php endif ?></tr><?php endforeach ?>
</tbody></table><?php if (!$rows): ?><p class="muted">No orders here yet. <a href="links.php">Create a payment link</a></p><?php endif ?></div>
<?php foot();
