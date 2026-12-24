<?php
require __DIR__.'/config.php';

// price = Rs/month, limit = orders per month. Apni marzi se badlo.
const PLANS = ['free'=>['name'=>'Free','price'=>0,'limit'=>50], 'starter'=>['name'=>'Starter','price'=>199,'limit'=>1000], 'pro'=>['name'=>'Pro','price'=>499,'limit'=>10000]];
function plan_of(array $u): string { $p = $u['plan'] ?? 'free'; return isset(PLANS[$p]) && ($u['plan_until'] ?? 0) > time() ? $p : 'free'; }
function month_orders(int $uid): int { return (int)q('SELECT COUNT(*) FROM orders WHERE user_id=? AND created>=? AND COALESCE(test,0)=0', [$uid, strtotime(date('Y-m-01'))])->fetchColumn(); }

function db(): PDO {
  static $d;
  if ($d) return $d;
  $d = new PDO('sqlite:'.(defined('DB_FILE') ? DB_FILE : __DIR__.'/data/app.sqlite'), null, null,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $d->exec("PRAGMA busy_timeout=5000");
  $d->exec("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, email TEXT UNIQUE, pass TEXT, api_key TEXT UNIQUE, secret TEXT,
    upi TEXT DEFAULT '', store TEXT DEFAULT '', gmail TEXT DEFAULT '', gpass TEXT DEFAULT '', webhook TEXT DEFAULT '')");
  $d->exec("CREATE TABLE IF NOT EXISTS orders(id TEXT PRIMARY KEY, user_id INT, ref TEXT, paise INT, status TEXT DEFAULT 'pending',
    utr TEXT UNIQUE, redirect TEXT, created INT, tries INT DEFAULT 0, last_try INT DEFAULT 0, UNIQUE(user_id,ref))");
  $cols = array_column($d->query('PRAGMA table_info(users)')->fetchAll(), 'name');
  foreach (['name','mobile'] as $c) if (!in_array($c, $cols)) $d->exec("ALTER TABLE users ADD COLUMN $c TEXT DEFAULT ''");
  if (!in_array('blocked', $cols)) $d->exec("ALTER TABLE users ADD COLUMN blocked INT DEFAULT 0");
  if (!in_array('submitted_utr', array_column($d->query('PRAGMA table_info(orders)')->fetchAll(), 'name')))
    $d->exec("ALTER TABLE orders ADD COLUMN submitted_utr TEXT");
  $cols = array_column($d->query('PRAGMA table_info(users)')->fetchAll(), 'name');
  if (!in_array('mid', $cols)) $d->exec("ALTER TABLE users ADD COLUMN mid TEXT DEFAULT ''");
  $cols = array_column($d->query('PRAGMA table_info(orders)')->fetchAll(), 'name');
  foreach (['mobile'=>'TEXT','remark'=>'TEXT','last_check'=>'INT','wh_ok'=>'INT','wh_code'=>'INT','wh_tries'=>'INT','wh_at'=>'INT'] as $c=>$t)
    if (!in_array($c, $cols)) $d->exec("ALTER TABLE orders ADD COLUMN $c $t");
  $cols = array_column($d->query('PRAGMA table_info(users)')->fetchAll(), 'name');
  foreach (['plan'=>"TEXT DEFAULT 'free'",'plan_until'=>'INT DEFAULT 0'] as $c=>$t)
    if (!in_array($c, $cols)) $d->exec("ALTER TABLE users ADD COLUMN $c $t");
  $cols = array_column($d->query('PRAGMA table_info(orders)')->fetchAll(), 'name');
  foreach (['buy_uid'=>'INT','buy_plan'=>'TEXT'] as $c=>$t) if (!in_array($c, $cols)) $d->exec("ALTER TABLE orders ADD COLUMN $c $t");
  $d->exec("CREATE TRIGGER IF NOT EXISTS plan_paid AFTER UPDATE OF status ON orders
    WHEN NEW.status='paid' AND OLD.status<>'paid' AND NEW.user_id=1 AND NEW.buy_uid IS NOT NULL BEGIN
    UPDATE users SET plan_until=(CASE WHEN plan=NEW.buy_plan AND plan_until>CAST(strftime('%s','now') AS INTEGER) THEN plan_until ELSE CAST(strftime('%s','now') AS INTEGER) END)+2592000,
    plan=NEW.buy_plan WHERE id=NEW.buy_uid; END");
  foreach (['orders'=>['test'=>'INT DEFAULT 0'], 'users'=>['rt'=>'TEXT','rt_exp'=>'INT']] as $t=>$add) {
    $cols = array_column($d->query("PRAGMA table_info($t)")->fetchAll(), 'name');
    foreach ($add as $c=>$type) if (!in_array($c, $cols)) $d->exec("ALTER TABLE $t ADD COLUMN $c $type");
  }
  $d->exec('CREATE TABLE IF NOT EXISTS sync(seq INTEGER PRIMARY KEY AUTOINCREMENT, tbl TEXT, row_id TEXT)');
  foreach (['users','orders'] as $t) foreach (['INSERT','UPDATE'] as $op)
    $d->exec("CREATE TRIGGER IF NOT EXISTS sync_{$t}_$op AFTER $op ON $t BEGIN INSERT INTO sync(tbl,row_id) VALUES('$t',NEW.id); END");
  if (defined('FIREBASE_URL') && FIREBASE_URL !== '') register_shutdown_function(function () {
    if (function_exists('fastcgi_finish_request')) { if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); fastcgi_finish_request(); }
    require_once __DIR__.'/firebase.php';
    try { fb_sync(); } catch (Throwable $x) { error_log($x->getMessage()); }
  });
  return $d;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function seal(string $v): string {
  $iv = random_bytes(16);
  return base64_encode($iv.openssl_encrypt($v, 'aes-256-cbc', hash('sha256', APP_KEY, true), 1, $iv));
}
function unseal(string $v): string {
  $r = base64_decode($v);
  return (string)openssl_decrypt(substr($r,16), 'aes-256-cbc', hash('sha256', APP_KEY, true), 1, substr($r,0,16));
}

function session_boot(): void {
  session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])]);
  session_start();
  $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.$_SESSION['csrf'].'">'; }
function csrf_check(): void {
  if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Session expired. Page reload karo.'); }
}

function create_order(array $u, $amount, string $ref = '', string $redirect = '', string $mobile = '', string $remark = '', bool $test = false): array {
  if (!empty($u['blocked'])) return ['error'=>'Account blocked'];
  if (!$u['upi']) return ['error'=>'Pehle Settings me UPI ID bharo'];
  if (!is_numeric($amount) || $amount < 1 || $amount > 100000) return ['error'=>'Amount 1 se 100000 ke beech hona chahiye'];
  if ($redirect && !preg_match('#^https?://#i', $redirect)) return ['error'=>'redirect_url galat hai'];
  if (!$test && $u['id'] != 1 && month_orders((int)$u['id']) >= PLANS[plan_of($u)]['limit']) return ['error'=>'Is mahine ka order limit khatam. Plan upgrade karo.'];
  $id = 'AJ'.strtoupper(bin2hex(random_bytes(10)));
  if ($test) $ref = 'TEST-'.($ref ?: $id);
  try {
    q('INSERT INTO orders(id,user_id,ref,paise,redirect,created,mobile,remark,test) VALUES(?,?,?,?,?,?,?,?,?)',
      [$id, $u['id'], substr($ref ?: $id,0,64), (int)round($amount*100), $redirect, time(), substr($mobile,0,15), substr($remark,0,100), (int)$test]);
  } catch (PDOException $x) { return ['error'=>'order_id pehle use ho chuka hai']; }
  return ['order_id'=>$id, 'payment_url'=>BASE_URL.'/pay.php?id='.$id, 'expires_at'=>time()+ORDER_TTL];
}
