<?php
require 'lib.php'; require 'firebase.php'; session_boot();
if (($_SESSION['uid'] ?? 0) != 1) { http_response_code(403); exit('Admin only'); }
header('Content-Type: text/plain');
$mail = @stream_socket_client('ssl://imap.gmail.com:993', $no, $err, 10);
foreach (['PHP 8.0+' => PHP_VERSION_ID >= 80000, 'pdo_sqlite' => extension_loaded('pdo_sqlite'), 'openssl' => extension_loaded('openssl'),
  'curl' => extension_loaded('curl'), 'data folder writable' => is_writable(__DIR__.'/data'), 'HTTPS' => !empty($_SERVER['HTTPS']),
  'Gmail auto verify (port 993)' => (bool)$mail, 'Firebase login' => fb_on() && fb_token() !== null] as $name => $ok)
  echo ($ok ? 'OK    ' : 'FAIL  ').$name."\n";
