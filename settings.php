<?php require 'app.php'; head('Settings'); ?>
<form method="post" class="panel"><?=csrf_field()?>
<?php foreach (['store'=>'Store name','upi'=>'UPI ID (FamPay or Paytm Business)','mid'=>'Paytm Business MID (optional, auto verify)','gmail'=>'Gmail that receives FamPay mail','webhook'=>'Webhook URL (https, optional)'] as $k=>$l): ?><label><?=$l?><input name="<?=$k?>" value="<?=e($u[$k])?>"></label><?php endforeach ?>
<label>Gmail App Password<input type="password" name="gpass" placeholder="<?=$u['gpass']?'Saved. Type to replace':'16 characters'?>"></label><button name="do" value="save">Save settings</button></form>
<?php foot();
