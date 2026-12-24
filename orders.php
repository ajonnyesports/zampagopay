<?php require 'app.php'; head('Orders'); ?>
<?php
$st = (string)($_GET['status'] ?? ''); $s = (string)($_GET['s'] ?? ''); $p = max(1, (int)($_GET['p'] ?? 1));
$where = 'user_id=? AND (ref LIKE ? OR COALESCE(utr,\'\') LIKE ? OR COALESCE(mobile,\'\') LIKE ?)';
if ($st==='paid') $where .= " AND status='paid'";
if ($st==='pending') $where .= " AND status='pending'";
if ($st==='review') $where .= " AND status='pending' AND submitted_utr IS NOT NULL";
$rows = q("SELECT * FROM orders WHERE $where ORDER BY created DESC LIMIT 26 OFFSET ".(($p-1)*25), array_merge([$u['id']], array_fill(0,3,"%$s%")))->fetchAll();
$more = count($rows) > 25; $rows = array_slice($rows, 0, 25);
$url = fn($n) => 'orders.php?'.http_build_query(['status'=>$st,'s'=>$s,'p'=>$n]); ?>
<form class="row filters"><input name="s" value="<?=e($s)?>" placeholder="Order, UTR or mobile" aria-label="Search"><select name="status" aria-label="Status"><?php foreach ([''=>'All','paid'=>'Paid','pending'=>'Pending','review'=>'Review'] as $k=>$l): ?><option value="<?=$k?>"<?=$k===$st?' selected':''?>><?=$l?></option><?php endforeach ?></select><button>Search</button><a href="export.php?status=<?=e($st)?>">Export CSV</a></form>
<div class="panel scroll"><table class="cards"><thead><tr><th>Order<th>Amount<th>Status<th>UTR<th>Date<th>Action</tr></thead><tbody>
<?php foreach ($rows as $o): ?><tr><td data-label="Order"><a href="pay.php?id=<?=e($o['id'])?>"><?=e($o['ref'])?></a><small><?=e(trim($o['mobile'].' '.$o['remark']))?></small><td data-label="Amount" class="num"><?=money($o['paise'])?><td data-label="Status"><span class="tag <?=e($o['status'])?>"><?=e($o['status']==='paid'?'Paid':($o['submitted_utr']?'Review':'Pending'))?></span><td data-label="UTR"><?=e($o['utr'] ?: $o['submitted_utr'])?><td data-label="Date"><?=date('d M, H:i', $o['created'])?><td>
<?php if ($o['status']==='pending' && $o['submitted_utr']): ?><form method="post" class="row"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($o['id'])?>"><button name="do" value="recheck">Recheck</button><button name="do" value="approve">Approve</button><button name="do" value="reject" class="alt">Reject</button></form><?php endif ?></tr><?php endforeach ?>
</tbody></table><?php if (!$rows): ?><p class="muted">No orders here yet. <a href="links.php">Create a payment link</a></p><?php endif ?></div>
<p class="row"><?php if ($p>1): ?><a href="<?=e($url($p-1))?>">Previous</a><?php endif ?><?php if ($more): ?><a href="<?=e($url($p+1))?>">Next</a><?php endif ?></p>
<?php foot();
