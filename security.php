<?php require 'app.php'; head('Security'); ?>
<form method="post" class="panel"><?=csrf_field()?><label>Current password<input type="password" name="old" required></label><label>New password<input type="password" name="new" minlength="8" required></label><button name="do" value="password">Change password</button></form>
<?php foot();
