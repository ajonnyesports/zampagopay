<?php
// SQLite = main database, Firebase Realtime Database = live cloud copy
require_once __DIR__.'/lib.php';

function fb_on(): bool { return defined('FIREBASE_URL') && FIREBASE_URL !== '' && is_file(__DIR__.'/data/firebase-key.json'); }

function fb_http(string $url, string $method, $body, array $head = []): ?string {
  $c = curl_init($url);
  curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>8, CURLOPT_HTTPHEADER=>$head]);
  if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $body);
  $r = curl_exec($c);
  return $r !== false && curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200 ? $r : null;
}

function fb_token(): ?string {
  $cache = __DIR__.'/data/fb-token.php';
  if (is_file($cache)) { $t = include $cache; if ($t[1] > time()+60) return $t[0]; }
  $k = json_decode((string)file_get_contents(__DIR__.'/data/firebase-key.json'), true);
  if (empty($k['private_key'])) return null;
  $b = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
  $jwt = $b('{"alg":"RS256","typ":"JWT"}').'.'.$b(json_encode(['iss'=>$k['client_email'], 'aud'=>'https://oauth2.googleapis.com/token',
    'scope'=>'https://www.googleapis.com/auth/firebase.database https://www.googleapis.com/auth/userinfo.email', 'iat'=>time(), 'exp'=>time()+3600]));
  if (!openssl_sign($jwt, $sig, $k['private_key'], 'sha256')) return null;
  $r = json_decode((string)fb_http('https://oauth2.googleapis.com/token', 'POST',
    http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion'=>$jwt.'.'.$b($sig)])), true);
  if (empty($r['access_token'])) return null;
  file_put_contents($cache, '<?php return '.var_export([$r['access_token'], time()+3500], true).';', LOCK_EX);
  return $r['access_token'];
}

function fb_call(string $method, ?array $data = null): ?string {
  $t = fb_token();
  return $t ? fb_http(rtrim(FIREBASE_URL,'/').'/ajonnypay.json', $method, $data === null ? null : json_encode($data),
    ['Authorization: Bearer '.$t, 'Content-Type: application/json']) : null;
}

// changed rows pathao; fail korle queue-te thake, porer bar abar jabe
function fb_sync(): bool {
  if (!fb_on()) return false;
  $rows = q('SELECT seq,tbl,row_id FROM sync ORDER BY seq LIMIT 200')->fetchAll();
  if (!$rows) return true;
  $patch = [];
  foreach ($rows as $s) {
    $t = $s['tbl'] === 'users' ? 'users' : 'orders';
    $r = q("SELECT * FROM $t WHERE id=?", [$s['row_id']])->fetch();
    if ($r) $patch["$t/".($t === 'users' ? 'u' : '').$s['row_id']] = $r;
  }
  if ($patch && fb_call('PATCH', $patch) === null) { error_log('Firebase sync failed'); return false; }
  q('DELETE FROM sync WHERE seq<=?', [end($rows)['seq']]);
  return true;
}

// CLI:  php firebase.php push   (purono sob data pathao)
//       php firebase.php restore (khali database-e Firebase theke fire ano)
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
  if (!fb_on()) exit("FIREBASE_URL ba data/firebase-key.json nei\n");
  $do = $argv[1] ?? '';
  if ($do === 'push') {
    q("INSERT INTO sync(tbl,row_id) SELECT 'users',id FROM users"); q("INSERT INTO sync(tbl,row_id) SELECT 'orders',id FROM orders");
    while (q('SELECT COUNT(*) FROM sync')->fetchColumn() > 0) if (!fb_sync()) exit("Failed\n");
  } elseif ($do === 'restore') {
    if (q('SELECT COUNT(*) FROM users')->fetchColumn() > 0) exit("Database khali na, restore bondho\n");
    $all = json_decode((string)fb_call('GET'), true);
    if (empty($all['users'])) exit("Firebase-e data nei\n");
    db()->beginTransaction();
    foreach (['users','orders'] as $t) {
      $cols = array_column(q("PRAGMA table_info($t)")->fetchAll(), 'name');
      foreach ($all[$t] ?? [] as $r) {
        $r = array_intersect_key($r, array_flip($cols));
        q("INSERT INTO $t(".implode(',', array_keys($r)).') VALUES('.implode(',', array_fill(0, count($r), '?')).')', array_values($r));
      }
    }
    db()->commit();
  } else exit("Use: php firebase.php push|restore\n");
  echo "done\n";
}
