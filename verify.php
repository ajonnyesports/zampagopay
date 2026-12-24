<?php
// Gmail IMAP (SSL socket, php-imap extension ki zarurat nahi)
function imap_cmd($fp, string $cmd): array {
  static $n = 0;
  $tag = 'A'.(++$n);
  fwrite($fp, "$tag $cmd\r\n");
  $out = ''; $lit = [];
  while (($line = fgets($fp)) !== false) {
    if (str_starts_with($line, "$tag ")) return [str_starts_with($line, "$tag OK"), $out, $lit];
    $out .= $line;
    if (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
      $len = (int)$m[1];
      if ($len > 3000000) break;
      $buf = '';
      while (strlen($buf) < $len && ($c = fread($fp, $len-strlen($buf))) !== false && $c !== '') $buf .= $c;
      $lit[] = $buf;
    }
  }
  return [false, $out, $lit];
}

function mail_split(string $raw): array {
  [$h, $b] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
  return [preg_replace("/\r?\n[ \t]+/", ' ', $h), $b];
}

function mail_text(string $raw, int $depth = 0): string {
  [$h, $b] = mail_split($raw);
  if ($depth < 5 && preg_match('/^Content-Type:\s*multipart\/.*?boundary="?([^";\r\n]+)/mi', $h, $m)) {
    $t = '';
    foreach (array_slice(explode('--'.$m[1], $b), 1) as $p) $t .= ' '.mail_text(ltrim($p, "\r\n"), $depth+1);
    return $t;
  }
  if (preg_match('/^Content-Transfer-Encoding:\s*base64/mi', $h)) $b = (string)base64_decode($b);
  elseif (preg_match('/^Content-Transfer-Encoding:\s*quoted-printable/mi', $h)) $b = quoted_printable_decode($b);
  $b = preg_replace('#<(style|script)\b.*?</\1>#is', ' ', $b);
  return preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $b)), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
}

function domain_ok(string $d): bool {
  foreach (SENDERS as $s) if ($d === $s || str_ends_with($d, ".$s")) return true;
  return false;
}

// Sirf Gmail ka DKIM pass wala FamPay mail trust hota hai
function mail_trusted(string $h): bool {
  if (!preg_match('/^From:.*?@([a-z0-9.\-]+)>?\s*$/mi', $h, $f) || !domain_ok(strtolower($f[1]))) return false;
  if (!preg_match('/^Authentication-Results:\s*(.*)$/mi', $h, $a) || !str_starts_with(strtolower($a[1]), 'mx.google.com')) return false;
  preg_match_all('/dkim=pass[^;]*?header\.[di]=@?([a-z0-9.\-]+)/i', $a[1], $m);
  foreach ($m[1] as $d) if (domain_ok(strtolower($d))) return true;
  return false;
}

// Sirf "paisa aaya" wala mail, aur amount exact
function mail_matches(string $text, string $utr, int $paise): bool {
  if (!preg_match('/\b(?:FMPIB)?'.preg_quote($utr,'/').'\b/i', $text)) return false;
  if (preg_match('/\b(debited|you (have )?(paid|sent)|sent to|paid to|failed|refund)\b/i', $text)) return false;
  $cur = '(?:₹|Rs\.?|INR)\s*([\d,]+(?:\.\d{1,2})?)';
  $found = [];
  foreach (["/(?:received|credited)[^₹\d]{0,40}?$cur/iu", "/$cur\s*(?:has been |was )?(?:received|credited)/iu"] as $rx)
    if (preg_match_all($rx, $text, $m))
      foreach ($m[1] as $v) $found[(int)round((float)str_replace(',', '', $v)*100)] = true;
  return array_keys($found) === [$paise];
}

// return: 'paid' | 'not_found' | 'error'
function verify_utr(array $u, array $o, string $utr): string {
  $fp = @stream_socket_client('ssl://imap.gmail.com:993', $no, $str, 15);
  if (!$fp) return 'error';
  stream_set_timeout($fp, 15);
  fgets($fp);
  $quote = fn($s) => '"'.addcslashes(str_replace(["\r","\n"], '', $s), '"\\').'"';
  [$ok] = imap_cmd($fp, 'LOGIN '.$quote($u['gmail']).' '.$quote(unseal($u['gpass'])));
  if ($ok) [$ok] = imap_cmd($fp, 'SELECT INBOX');
  if (!$ok) { fclose($fp); return 'error'; }
  [, $res] = imap_cmd($fp, 'SEARCH SINCE '.gmdate('j-M-Y', $o['created']-86400).(ctype_digit($utr) ? ' OR TEXT "'.$utr.'" TEXT "FMPIB'.$utr.'"' : ' TEXT "'.$utr.'"'));
  preg_match('/\* SEARCH([ \d]*)/', $res, $m);
  $result = 'not_found';
  foreach (array_slice(array_reverse(preg_split('/\s+/', trim($m[1] ?? ''), -1, PREG_SPLIT_NO_EMPTY)), 0, 5) as $seq) {
    [, $meta, $lit] = imap_cmd($fp, "FETCH $seq (INTERNALDATE BODY.PEEK[])");
    if (!$lit || !preg_match('/INTERNALDATE "\s*([^"]+)"/', $meta.implode('', $lit), $d)) continue;
    $at = strtotime($d[1]);                       // Gmail ka arrival time
    if ($at < $o['created']-300 || $at > $o['created']+ORDER_TTL+3600) continue;
    [$h] = mail_split($lit[0]);
    if (mail_trusted($h) && mail_matches(mail_text($lit[0]), $utr, (int)$o['paise'])) { $result = 'paid'; break; }
  }
  imap_cmd($fp, 'LOGOUT'); fclose($fp);
  return $result;
}

function send_webhook(array $u, array $o): void {
  $p = parse_url($u['webhook']);
  if (($p['scheme'] ?? '') !== 'https' || empty($p['host'])) return;
  $ip = gethostbyname($p['host']);
  if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) { log_webhook($o['id'], 0); return; }
  $body = json_encode(['order_id'=>$o['id'],'ref'=>$o['ref'],'amount'=>$o['paise']/100,'status'=>'paid','utr'=>$o['utr'],'test'=>!empty($o['test']),
    'customer_mobile'=>$o['mobile'] ?? '','remark'=>$o['remark'] ?? '']);
  $c = curl_init($u['webhook']);
  curl_setopt_array($c, [CURLOPT_POSTFIELDS=>$body, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>8,
    CURLOPT_RESOLVE=>[$p['host'].':'.($p['port'] ?? 443).':'.$ip],
    CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Signature: '.hash_hmac('sha256', $body, (empty($o['test']) ? '' : 'test_').$u['secret'])]]);
  curl_exec($c);
  log_webhook($o['id'], (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE));
}

function log_webhook(string $id, int $code): void {
  q('UPDATE orders SET wh_code=?, wh_ok=?, wh_tries=COALESCE(wh_tries,0)+1, wh_at=? WHERE id=?',
    [$code, (int)($code >= 200 && $code < 300), time(), $id]);
}

// Paytm for Business auto check (unofficial status API, upi-gateway theke port)
function paytm_check(array $u, array $o): bool {
  if (!empty($o['test']) || empty($u['mid']) || !empty($u['blocked']) || $o['status'] !== 'pending' || time() > $o['created']+86400) return false;
  if (!q('UPDATE orders SET last_check=? WHERE id=? AND (last_check IS NULL OR last_check<=?)', [time(), $o['id'], time()-5])->rowCount()) return false;
  $c = curl_init(PAYTM_STATUS_URL.'?JsonData='.rawurlencode(json_encode(['MID'=>$u['mid'], 'ORDERID'=>$o['id']])));
  curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10]);
  $d = json_decode((string)curl_exec($c), true);
  if (!is_array($d) || ($d['STATUS'] ?? '') !== 'TXN_SUCCESS' || ($d['ORDERID'] ?? '') !== $o['id']) return false;
  if (!is_numeric($d['TXNAMOUNT'] ?? null) || (int)round($d['TXNAMOUNT']*100) !== (int)$o['paise'] || ($d['CURRENCY'] ?? 'INR') !== 'INR') return false;
  $utr = (string)(($d['BANKTXNID'] ?? '') ?: ($d['TXNID'] ?? ''));
  if ($utr === '') return false;
  try {
    if (!q("UPDATE orders SET status='paid', utr=? WHERE id=? AND status='pending'", [$utr, $o['id']])->rowCount()) return false;
  } catch (PDOException $x) { return false; }
  $o['utr'] = $utr; send_webhook($u, $o);
  return true;
}
