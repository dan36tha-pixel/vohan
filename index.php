<?php
/* PHP AdBlock Browser + Video Finder - proxy duyệt web có chặn quảng cáo & tìm link video
 * Dùng: upload file này vào thư mục htdocs, mở https://ten-mien-cua-ban/
 * Tùy chọn: tạo filters.txt (mỗi dòng 1 domain cần chặn, dòng bắt đầu # là ghi chú). */
error_reporting(0);
set_time_limit(25);
$SELF = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
$AB = ($_COOKIE['ab'] ?? '1') !== '0';   // chặn quảng cáo
$JS = ($_COOKIE['js'] ?? '1') !== '0';   // cho chạy JavaScript của trang

/* ---------- Danh sách chặn (domain quảng cáo / theo dõi) ---------- */
$BLOCK = ['doubleclick.net','googlesyndication.com','googleadservices.com','adservice.google.com',
 'google-analytics.com','googletagmanager.com','googletagservices.com','2mdn.net','adnxs.com',
 'taboola.com','outbrain.com','criteo.com','criteo.net','pubmatic.com','rubiconproject.com',
 'amazon-adsystem.com','scorecardresearch.com','quantserve.com','moatads.com','adform.net',
 'openx.net','smartadserver.com','media.net','mgid.com','revcontent.com','exoclick.com',
 'popads.net','propellerads.com','adsterra.com','hotjar.com','an.yandex.ru','mc.yandex.ru',
 'zedo.com','yieldmo.com','teads.tv','adsafeprotected.com','casalemedia.com','bidswitch.net',
 'ads.yahoo.com','advertising.com','adcolony.com','unityads.unity3d.com','ads.twitter.com',
 'analytics.tiktok.com','connect.facebook.net','ads.linkedin.com','clarity.ms','adskeeper.com',
 'popcash.net','juicyads.com','trafficjunky.net','onclickads.net','histats.com','vliadmin.com'];
if (is_file(__DIR__ . '/filters.txt')) {
  foreach (file(__DIR__ . '/filters.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
    $l = strtolower(trim($l)); if ($l !== '' && $l[0] !== '#') $BLOCK[] = $l;
  }
}
$BLOCK = array_flip($BLOCK);
// class/id dạng quảng cáo (so khớp theo từng token để tránh chặn nhầm như "header", "thread")
$AD_RE = '/^(ad|ads|adv|advert|adverts|advertisement|advertising|adsbox|adslot|adunit|adbox\d*|adsbygoogle|sponsored|quang-?cao|banner-?qc|google-?ad.*|div-gpt-ad.*|gpt-ad.*|taboola.*|outbrain.*|ad[-_](banner|container|wrapper|slot|unit|box|block|zone|space|label|top|bottom|sidebar|inner|holder|placeholder|frame|break|header|footer|leaderboard|content)s?|(banner|top|bottom|side|sidebar|header|footer|sticky|inline|native|google|dfp|gpt|right|left|mid|content|article)[-_]ads?)$/i';
$INLINE_AD = '/adsbygoogle|googletag\.|doubleclick|googlesyndication|taboola|outbrain|popunder|adsterra|propellerads/i';

/* ---------- Biến toàn cục cho video ---------- */
$VEXT = 'mp4|webm|m4v|mov|mkv|ogv|3gp|m3u8|mpd';

/* ---------- Hàm tiện ích ---------- */
function is_blocked($host) {
  global $BLOCK; $p = explode('.', strtolower($host));
  for ($i = 0; $i < count($p) - 1; $i++) if (isset($BLOCK[implode('.', array_slice($p, $i))])) return true;
  return false;
}
function page($t, $b) {
  echo '<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><title>' . $t . '</title><style>body{font:16px system-ui,sans-serif;max-width:720px;margin:8vh auto;padding:0 16px;line-height:1.6;color:#1f2937}@media(prefers-color-scheme:dark){body{background:#111827;color:#e5e7eb}a{color:#93c5fd}}input[type=text]{width:100%;padding:12px;font-size:16px;border-radius:8px;border:1px solid #9ca3af;box-sizing:border-box;margin:8px 0}button{padding:10px 18px;border:0;border-radius:8px;background:#2563eb;color:#fff;font-size:16px;cursor:pointer}label{margin-right:16px}small{color:#6b7280}</style>' . $b;
}
function fail($c, $m) {
  http_response_code($c);
  page('Lỗi', '<h2>⚠️ ' . htmlspecialchars($m) . '</h2><p><a href="javascript:history.back()">← Quay lại</a> · <a href="' . $GLOBALS['SELF'] . '">Trang chủ</a></p>');
  exit;
}
function normalize($q) {
  $q = trim($q);
  if (preg_match('#^https?://#i', $q)) return $q;
  if (!preg_match('/\s/', $q) && preg_match('/^[\w-]+(\.[\w-]+)+(:\d+)?(\/.*)?$/u', $q)) return 'https://' . $q;
  return 'https://html.duckduckgo.com/html/?q=' . urlencode($q);
}
function absurl($base, $rel) {
  $rel = trim($rel);
  if ($rel === '' || $rel[0] === '#' || preg_match('#^(javascript|data|mailto|tel|blob|about):#i', $rel)) return null;
  if (preg_match('#^https?://#i', $rel)) return $rel;
  $b = parse_url($base); if (!$b || empty($b['host'])) return null;
  $root = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
  if (substr($rel, 0, 2) === '//') return $b['scheme'] . ':' . $rel;
  $path = $b['path'] ?? '/';
  if ($rel[0] === '/') $p = $rel;
  elseif ($rel[0] === '?') $p = $path . $rel;
  else $p = substr($path, 0, strrpos($path, '/') + 1) . $rel;
  $q = ''; if (($i = strpos($p, '?')) !== false) { $q = substr($p, $i); $p = substr($p, 0, $i); }
  $out = [];
  foreach (explode('/', $p) as $s) { if ($s === '.') continue; if ($s === '..') { array_pop($out); continue; } $out[] = $s; }
  $p = implode('/', $out); if ($p === '' || $p[0] !== '/') $p = '/' . $p;
  return $root . $p . $q;
}
function px($base, $rel) {
  $a = absurl($base, $rel);
  return $a === null ? $rel : $GLOBALS['SELF'] . '?u=' . rawurlencode($a);
}
function css($s, $base) {
  $s = preg_replace_callback('#url\(\s*([\'"]?)(.*?)\1\s*\)#i', function ($m) use ($base) { return 'url("' . px($base, $m[2]) . '")'; }, $s);
  return preg_replace_callback('#@import\s+([\'"])(.*?)\1#i', function ($m) use ($base) { return '@import "' . px($base, $m[2]) . '"'; }, $s);
}
function inject($html, $re, $str) {
  $n = 0; $r = preg_replace_callback($re, function ($m) use ($str) { return $m[0] . $str; }, $html, 1, $n);
  return $n ? $r : $str . $html;
}
function bar($url, $blocked, $vids = []) {
  global $SELF, $AB, $JS;
  $u = htmlspecialchars($url, ENT_QUOTES);
  $st = 'padding:6px 10px;border-radius:6px;border:0;font:14px system-ui,sans-serif';
  $vb = vbtn($vids);
  return '<div id="pb-bar" style="all:initial;position:fixed;top:0;left:0;right:0;z-index:2147483647;display:flex;gap:8px;align-items:center;padding:6px 8px;background:#1f2937;color:#fff;font:13px system-ui,sans-serif;box-sizing:border-box">'
   . '<a href="' . $SELF . '" style="color:#fff;text-decoration:none;font-size:18px">🛡️</a>'
   . '<form method="get" action="' . $SELF . '" style="flex:1;display:flex;gap:6px;margin:0"><input name="u" value="' . $u . '" style="flex:1;min-width:0;' . $st . '"><button style="' . $st . ';background:#2563eb;color:#fff;cursor:pointer">Đi</button></form>'
   . $vb
   . '<label style="white-space:nowrap;color:#fff"><input type="checkbox" id="pb-ab" ' . ($AB ? 'checked' : '') . '> Chặn QC (' . (int)$blocked . ')</label>'
   . '<label style="white-space:nowrap;color:#fff"><input type="checkbox" id="pb-js" ' . ($JS ? 'checked' : '') . '> JS</label></div>'
   . '<div id="pb-sp" style="height:46px"></div><script>(function(){function s(n,v){document.cookie=n+"="+v+";path=/;max-age=31536000"}'
   . 'document.getElementById("pb-ab").onchange=function(){s("ab",this.checked?1:0);location.reload()};'
   . 'document.getElementById("pb-js").onchange=function(){s("js",this.checked?1:0);location.reload()}})()</script>';
}

/* ---------- Tìm link video & giao diện tải ---------- */
function mkvid($url) {
  $name = basename(urldecode(parse_url($url, PHP_URL_PATH) ?: ''));
  $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  if (!preg_match('/^(mp4|webm|m4v|mov|mkv|ogv|3gp|m3u8|mpd)$/', $ext)) { $ext = 'mp4'; $name = ($name !== '' ? $name : 'video') . '.mp4'; }
  $name = trim(mb_substr((string)preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', $name), 0, 100));
  if ($name === '' || $name[0] === '.') $name = 'video.' . $ext;
  return ['url' => $url, 'ext' => $ext, 'name' => $name, 'stream' => in_array($ext, ['m3u8', 'mpd'])];
}
function find_videos($h, $base) {
  global $AB, $VEXT;
  $h = str_replace('\\/', '/', $h);
  $ext = '(?:' . $VEXT . ')';
  $c = []; $o = []; $any = [];
  if (preg_match_all('#["\'(=\s:]((?:https?:)?//[^"\'\s<>()\\\\]+?\.' . $ext . '(?:\?[^"\'\s<>()\\\\]*)?)(?=["\'\s<>()\\\\]|$)#i', $h, $m)) $c = array_merge($c, $m[1]);
  if (preg_match_all('#(?:src|href|content|data-src|data-video|data-url|file|source)["\']?\s*[=:]\s*["\']([^"\'<>\s]+?\.' . $ext . '(?:\?[^"\'<>\s]*)?)["\']#i', $h, $m)) $c = array_merge($c, $m[1]);
  if (preg_match_all('#<meta[^>]+(?:property|name)=["\']og:video(?::url|:secure_url)?["\'][^>]*content=["\']([^"\']+)#i', $h, $m)) $o = array_merge($o, $m[1]);
  if (preg_match_all('#<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']og:video(?::url|:secure_url)?["\']#i', $h, $m)) $o = array_merge($o, $m[1]);
  if (preg_match_all('#<(?:video|source)\b[^>]*\bsrc=["\']([^"\']+)#i', $h, $m)) $any = $m[1];
  $out = []; $seen = [];
  foreach ([[$c, true], [$o, true], [$any, false]] as $set) {
    foreach ($set[0] as $r) {
      $r = html_entity_decode(trim($r), ENT_QUOTES);
      $a = absurl($base, $r);
      if (!$a || !preg_match('#^https?://#i', $a)) continue;
      $path = parse_url($a, PHP_URL_PATH) ?: '';
      if ($set[1] && !preg_match('#\.(' . $VEXT . ')$#i', $path)) continue;
      if ($AB && is_blocked(parse_url($a, PHP_URL_HOST) ?: '')) continue;
      if (isset($seen[$a])) continue;
      $seen[$a] = 1;
      $out[] = mkvid($a);
      if (count($out) >= 40) break 2;
    }
  }
  return $out;
}
function copyjs() {
  return 'window.pbCopy=function(b,t){var d=function(){var o=b.textContent;b.textContent="✓ Đã chép";setTimeout(function(){b.textContent=o},1500)};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t).then(d,function(){prompt("Sao chép link:",t)})}else{prompt("Sao chép link:",t)}};';
}
function vjs() {
  return 'var bar=document.getElementById("pb-bar"),sp=document.getElementById("pb-sp"),vp=document.getElementById("pb-vp"),vb=document.getElementById("pb-vb");'
   . 'function fit(){var h=bar.offsetHeight;sp.style.height=h+"px";if(vp)vp.style.top=h+"px"}fit();addEventListener("resize",fit);addEventListener("load",fit);'
   . 'if(vb)vb.onclick=function(){vp.style.display=vp.style.display==="none"?"block":"none";fit()};' . copyjs();
}
function vbtn($v) {
  return $v ? '<button id="pb-vb" type="button" style="padding:6px 10px;border-radius:6px;border:0;background:#059669;color:#fff;font:600 13px system-ui,sans-serif;cursor:pointer;white-space:nowrap">🎬 Video (' . count($v) . ')</button>' : '';
}
function vrows($vids) {
  global $SELF;
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  $origin = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '');
  $b1 = 'display:inline-block;padding:10px 14px;border-radius:8px;border:0;background:#2563eb;color:#fff;text-decoration:none;font:600 14px system-ui,sans-serif;cursor:pointer;line-height:1.2';
  $b2 = str_replace('#2563eb', '#4b5563', $b1);
  $h = '';
  foreach ($vids as $v) {
    $dl = $SELF . '?dl=' . rawurlencode($v['url']);
    $h .= '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:10px 0;border-bottom:1px solid #374151">'
      . '<div style="flex:1 1 100%;word-break:break-all;font:13px system-ui,sans-serif">🎞️ <b>' . htmlspecialchars($v['name']) . '</b> <span style="opacity:.7">[' . strtoupper($v['ext']) . ']</span></div>';
    if (!$v['stream']) {
      $h .= '<a href="' . htmlspecialchars($dl, ENT_QUOTES) . '" download style="' . $b1 . '">⬇ Tải về</a>'
        . '<a href="' . htmlspecialchars($dl, ENT_QUOTES) . '&amp;i=1" target="_blank" rel="noopener" style="' . $b2 . '">▶ Xem</a>';
    }
    $h .= '<button type="button" data-c="' . htmlspecialchars($v['url'], ENT_QUOTES) . '" onclick="pbCopy(this,this.dataset.c)" style="' . $b2 . '">📋 Link gốc</button>';
    if (!$v['stream']) $h .= '<button type="button" data-c="' . htmlspecialchars($origin . $dl, ENT_QUOTES) . '" onclick="pbCopy(this,this.dataset.c)" style="' . $b2 . '">🔗 Link tải</button>';
    else $h .= '<span style="font:12px system-ui,sans-serif;opacity:.7">Luồng stream: dùng VLC/ứng dụng tải HLS</span>';
    $h .= '</div>';
  }
  return $h;
}
function vpanel($vids) {
  if (!$vids) return '';
  return '<div id="pb-vp" style="display:none;position:fixed;left:0;right:0;top:46px;max-height:65vh;overflow:auto;z-index:2147483646;background:#111827;color:#e5e7eb;padding:6px 14px 14px;box-sizing:border-box;box-shadow:0 8px 24px rgba(0,0,0,.4)">'
    . '<div style="font:600 14px system-ui,sans-serif;padding:6px 0">🎬 Tìm thấy ' . count($vids) . ' video</div>' . vrows($vids) . '</div>';
}
function scan_page($vids, $src) {
  global $SELF;
  $b = '<h2>🎬 Link video tìm thấy</h2><p><small>Nguồn: ' . htmlspecialchars($src) . '</small></p>';
  if ($vids) $b .= vrows($vids) . '<p><small>Link .m3u8/.mpd là luồng stream, chỉ sao chép được. Chỉ tải nội dung bạn có quyền sử dụng.</small></p>';
  else $b .= '<p>Không tìm thấy link video trực tiếp (.mp4, .webm...). Trang có thể phát video bằng JavaScript, nhúng YouTube/mạng xã hội hoặc có mã hóa DRM, các trường hợp này công cụ không hỗ trợ.</p>'
    . '<p><a href="' . $SELF . '?u=' . rawurlencode($src) . '">Mở trang này trong trình duyệt</a></p>';
  $b .= '<p><a href="' . $SELF . '">← Trang chủ</a></p><script>' . copyjs() . '</script>';
  page('Video', $b);
}

/* ---------- Xử lý HTML: chặn QC + viết lại link ---------- */
function process_html($h, $base, $cs) {
  global $AB, $JS, $SELF, $AD_RE, $INLINE_AD, $VEXT;
  if (!$cs && preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($h, 0, 4096), $m)) $cs = $m[1];
  if ($cs && strtolower($cs) !== 'utf-8') { $c = @mb_convert_encoding($h, 'UTF-8', $cs); if ($c !== false) $h = $c; }
  // Tìm video trước khi xử lý DOM (dựa trên HTML gốc)
  $vids = find_videos($h, $base);
  libxml_use_internal_errors(true);
  $d = new DOMDocument();
  $d->loadHTML('<?xml encoding="UTF-8">' . $h, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
  foreach ($d->childNodes as $n) if ($n->nodeType == XML_PI_NODE) { $d->removeChild($n); break; }
  $x = new DOMXPath($d);
  foreach ($x->query('//base[@href]') as $b) {
    $nb = absurl($base, $b->getAttribute('href')); if ($nb) $base = $nb;
    $b->parentNode->removeChild($b);
  }
  $blocked = 0; $rm = [];
  $res = ['script','iframe','img','embed','object','source','video','audio','link','ins'];
  foreach ($x->query('//*') as $e) {
    $t = strtolower($e->nodeName);
    if (in_array($t, ['html','head','body'])) continue;
    if (!$JS && $t === 'script') { $rm[] = $e; continue; }
    if ($AB) {
      $kill = false;
      if (in_array($t, $res)) foreach (['src','href','data'] as $a) if ($e->hasAttribute($a)) {
        $ab = absurl($base, $e->getAttribute($a));
        if ($ab && is_blocked(parse_url($ab, PHP_URL_HOST) ?: '')) $kill = true;
      }
      if ($t === 'script' && !$e->hasAttribute('src') && preg_match($INLINE_AD, $e->textContent)) $kill = true;
      if ($e->hasAttribute('data-ad-slot') || $e->hasAttribute('data-ad-client') || $e->hasAttribute('data-google-query-id')) $kill = true;
      if (!$kill && !in_array($t, ['script','style','link','meta','a'])) {
        foreach (preg_split('/\s+/', trim($e->getAttribute('class') . ' ' . $e->getAttribute('id'))) as $tok)
          if ($tok !== '' && preg_match($AD_RE, $tok)) { $kill = true; break; }
      }
      if ($kill) { $rm[] = $e; $blocked++; continue; }
    }
    foreach (['href','src','data-src','poster','data','data-original','data-lazy-src'] as $a)
      if ($e->hasAttribute($a)) $e->setAttribute($a, px($base, $e->getAttribute($a)));
    foreach (['srcset','data-srcset'] as $a) if ($e->hasAttribute($a)) {
      $parts = [];
      foreach (explode(',', $e->getAttribute($a)) as $p) {
        $p = preg_split('/\s+/', trim($p), 2); if ($p[0] === '') continue;
        $parts[] = px($base, $p[0]) . (isset($p[1]) ? ' ' . $p[1] : '');
      }
      $e->setAttribute($a, implode(', ', $parts));
    }
    if ($e->hasAttribute('style')) $e->setAttribute('style', css($e->getAttribute('style'), $base));
    foreach (['integrity','crossorigin','nonce','ping'] as $a) $e->removeAttribute($a);
    if (!$JS) {
      $names = []; foreach ($e->attributes as $at) if (strncasecmp($at->name, 'on', 2) === 0) $names[] = $at->name;
      foreach ($names as $nme) $e->removeAttribute($nme);
    }
    if ($t === 'style') {
      $new = css($e->textContent, $base);
      while ($e->firstChild) $e->removeChild($e->firstChild);
      $e->appendChild($d->createTextNode($new));
    }
    if ($t === 'meta' && strtolower($e->getAttribute('http-equiv')) === 'refresh'
        && preg_match('/^\s*(\d+)\s*;\s*url=(.+)$/i', $e->getAttribute('content'), $m))
      $e->setAttribute('content', $m[1] . ';url=' . px($base, trim($m[2], "'\" ")));
    if ($t === 'form') {
      $act = $e->getAttribute('action');
      $tg = ($act === '' ? $base : (absurl($base, $act) ?: $base));
      if (strtolower($e->getAttribute('method')) === 'post') {
        $e->setAttribute('action', $SELF . '?u=' . rawurlencode($tg));
      } else {
        $e->setAttribute('action', $SELF);
        $i = $d->createElement('input');
        $i->setAttribute('type', 'hidden'); $i->setAttribute('name', '__f'); $i->setAttribute('value', $tg);
        $e->insertBefore($i, $e->firstChild);
      }
    }
  }
  foreach ($rm as $e) if ($e->parentNode) $e->parentNode->removeChild($e);
  $out = $d->saveHTML();
  if ($JS) {
    $shim = '<script>(function(){var B=' . json_encode($base, JSON_HEX_TAG) . ',S=' . json_encode($SELF, JSON_HEX_TAG) . ';'
      . 'function a(u){u=String(u);if(u.indexOf(S+"?")===0)return u;try{var r=new URL(u,B).href;if(/^https?:/.test(r))return S+"?u="+encodeURIComponent(r)}catch(e){}return u}'
      . 'var f=window.fetch;if(f)window.fetch=function(i,o){if(typeof i==="string")i=a(i);else if(i&&i.url)i=new Request(a(i.url),i);return f.call(this,i,o)};'
      . 'var x=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(m,u){arguments[1]=a(u);return x.apply(this,arguments)}})()</script>';
    $out = inject($out, '/<head[^>]*>/i', $shim);
  }
  $out = inject($out, '/<body[^>]*>/i', bar($base, $blocked, $vids) . ($vids ? vpanel($vids) : ''));
  if ($vids) $out = inject($out, '/<\/body>/i', '<script>' . vjs() . '</script>');
  header('X-Blocked-Count: ' . $blocked);
  header('X-Video-Count: ' . count($vids));
  return $out;
}

/* ---------- Xử lý tải file (dl) ---------- */
if (isset($_GET['dl'])) {
  $url = trim($_GET['dl']);
  if (!preg_match('#^https?://#i', $url)) fail(400, 'URL không hợp lệ.');
  $p = parse_url($url);
  if (!$p || empty($p['host'])) fail(400, 'URL không hợp lệ.');
  $host = strtolower($p['host']);
  $port = $p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80);
  if (!in_array($port, [80, 443, 8080, 8443])) fail(403, 'Cổng không được phép.');
  $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
  if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
    fail(403, 'Không phân giải được tên miền hoặc địa chỉ nội bộ bị chặn.');
  $inline = isset($_GET['i']) && $_GET['i'] === '1';
  $ch = curl_init($url);
  $st = 0; $ct = ''; $cd = '';
  $opt = [
    CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
    CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20,
    CURLOPT_ENCODING => '', CURLOPT_USERAGENT => $_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0',
    CURLOPT_RESOLVE => ["$host:$port:$ip"], CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$st, &$ct, &$cd) {
      if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) { $st = (int)$m[1]; $ct = ''; $cd = ''; }
      elseif (stripos($h, 'content-type:') === 0) $ct = trim(substr($h, 13));
      elseif (stripos($h, 'content-disposition:') === 0) $cd = trim(substr($h, 20));
      return strlen($h);
    },
    CURLOPT_WRITEFUNCTION => function ($c, $d) { echo $d; return strlen($d); },
  ];
  if (isset($_SERVER['HTTP_RANGE'])) $opt[CURLOPT_HTTPHEADER] = ['Range: ' . $_SERVER['HTTP_RANGE']];
  curl_setopt_array($ch, $opt);
  http_response_code($st ?: 200);
  if ($ct !== '') header('Content-Type: ' . $ct);
  else header('Content-Type: application/octet-stream');
  if ($cd !== '') header('Content-Disposition: ' . $cd);
  elseif (!$inline) {
    $name = basename(urldecode(parse_url($url, PHP_URL_PATH) ?: 'video.mp4'));
    header('Content-Disposition: attachment; filename="' . addslashes($name) . '"');
  }
  header('Cache-Control: no-store');
  curl_exec($ch);
  curl_close($ch);
  exit;
}

/* ---------- Trang chủ ---------- */
if (isset($_GET['__f'])) {
  $t = $_GET['__f']; $q = $_GET; unset($q['__f']);
  if ($q) $t .= (strpos($t, '?') === false ? '?' : '&') . http_build_query($q);
  $_GET['u'] = $t;
}
$u = trim($_GET['u'] ?? '');
if ($u === '') {
  page('PHP AdBlock Browser + Video Finder',
   '<h1>🛡️ PHP AdBlock Browser + 🎬 Video Finder</h1><p>Duyệt web qua máy chủ, tự động chặn quảng cáo và theo dõi, đồng thời tìm link video trực tiếp.</p>'
   . '<form method="get" action="' . $SELF . '"><input type="text" name="u" placeholder="Nhập địa chỉ (vd: vnexpress.net) hoặc từ khóa tìm kiếm" autofocus>'
   . '<p><label><input type="checkbox" id="ab" ' . ($AB ? 'checked' : '') . '> Chặn quảng cáo</label>'
   . '<label><input type="checkbox" id="js" ' . ($JS ? 'checked' : '') . '> Cho phép JavaScript</label></p><button>Mở trang</button></form>'
   . '<p><small>Đang chặn ' . count($BLOCK) . ' domain quảng cáo/theo dõi + ẩn phần tử quảng cáo (adsbygoogle, ad-banner, quang-cao...). '
   . 'Tắt JavaScript sẽ chặn QC triệt để hơn và nhẹ hơn, nhưng một số trang sẽ không hiển thị đầy đủ. Tìm kiếm dùng DuckDuckGo.</small></p>'
   . '<p><small>🎬 Nút "Video" trên thanh công cụ sẽ hiện danh sách link video trực tiếp (.mp4, .m3u8...) tìm thấy trên trang, cho phép tải về hoặc sao chép link.</small></p>'
   . '<script>function s(n,v){document.cookie=n+"="+v+";path=/;max-age=31536000"}'
   . 'ab.onchange=function(){s("ab",this.checked?1:0)};js.onchange=function(){s("js",this.checked?1:0)}</script>');
  exit;
}

/* ---------- Tải trang đích ---------- */
$u = normalize($u);
$p = parse_url($u);
if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'])) fail(400, 'Địa chỉ không hợp lệ.');
$host = strtolower($p['host']);
$port = $p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80);
if (!in_array($port, [80, 443, 8080, 8443])) fail(403, 'Cổng không được phép.');
if ($host === strtolower($_SERVER['HTTP_HOST'] ?? '')) fail(403, 'Không thể mở chính trang proxy.');
if ($AB && is_blocked($host)) {
  if (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document')
    { page('Đã chặn', '<h2>🛡️ Đã chặn: ' . htmlspecialchars($host) . '</h2><p>Domain này nằm trong danh sách quảng cáo/theo dõi.</p><p><a href="javascript:history.back()">← Quay lại</a></p>'); exit; }
  http_response_code(204); header('X-Blocked: 1'); exit;
}
$ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
  fail(403, 'Không phân giải được tên miền hoặc địa chỉ nội bộ bị chặn.');

$st = 0; $ct = ''; $loc = ''; $cd = ''; $buf = ''; $started = false; $mode = '';
$ch = curl_init($u);
$hdr = ['Accept: ' . ($_SERVER['HTTP_ACCEPT'] ?? '*/*'), 'Accept-Language: vi,en;q=0.8'];
$opt = [
  CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20,
  CURLOPT_ENCODING => '', CURLOPT_USERAGENT => $_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0',
  CURLOPT_REFERER => $p['scheme'] . '://' . $p['host'] . '/',
  CURLOPT_RESOLVE => ["$host:$port:$ip"], CURLOPT_SSL_VERIFYPEER => true,
  CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$st, &$ct, &$loc, &$cd) {
    if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) { $st = (int)$m[1]; $ct = ''; $loc = ''; $cd = ''; }
    elseif (stripos($h, 'content-type:') === 0) $ct = trim(substr($h, 13));
    elseif (stripos($h, 'location:') === 0) $loc = trim(substr($h, 9));
    elseif (stripos($h, 'content-disposition:') === 0) $cd = trim(substr($h, 20));
    return strlen($h);
  },
  CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$st, &$ct, &$cd, &$buf, &$started, &$mode) {
    if ($st >= 300 && $st < 400) return strlen($d);
    if (!$started) {
      $started = true;
      $mode = preg_match('#text/html|application/xhtml|text/css#i', $ct) ? 'buf' : 'pass';
      if ($mode === 'pass') {
        http_response_code($st ?: 200);
        if ($ct !== '') header('Content-Type: ' . $ct);
        if ($cd !== '') header('Content-Disposition: ' . $cd);
        header('Cache-Control: public, max-age=3600');
      }
    }
    if ($mode === 'pass') echo $d;
    else { $buf .= $d; if (strlen($buf) > 8000000) return 0; }
    return strlen($d);
  },
];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = file_get_contents('php://input');
  if (!empty($_SERVER['CONTENT_TYPE'])) $hdr[] = 'Content-Type: ' . $_SERVER['CONTENT_TYPE'];
}
$opt[CURLOPT_HTTPHEADER] = $hdr;
curl_setopt_array($ch, $opt);
curl_exec($ch);
$err = curl_error($ch);
curl_close($ch);

if ($st >= 300 && $st < 400 && $loc !== '') {
  $n = absurl($u, $loc);
  if ($n) { header('Location: ' . $SELF . '?u=' . rawurlencode($n)); exit; }
}
if (!$started) fail(502, 'Không kết nối được tới trang: ' . ($err ?: 'HTTP ' . $st));
if ($mode === 'pass') exit;

http_response_code($st ?: 200);
header('Cache-Control: no-store');
if (preg_match('#text/css#i', $ct)) { header('Content-Type: text/css; charset=UTF-8'); echo css($buf, $u); exit; }
$cs = preg_match('/charset=([\w-]+)/i', $ct, $m) ? $m[1] : '';
header('Content-Type: text/html; charset=UTF-8');
echo process_html($buf, $u, $cs);
