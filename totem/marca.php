<?php
/* Leitor de marca: recebe {url, senha} e devolve nome, logos, cores e imagens do site. */
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors', '0'); ini_set('memory_limit', '256M'); set_time_limit(55);
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0 Safari/537.36';
const PROD = '~produt|product|energydrink|drink|packshot|sku|catalog|card[aá]pio|loja|shop|cole[cç][aã]o|collection|sabor|flavou?r|linha-~iu';

function sai(int $c, array $d): never { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; }

/* ---------- acesso ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') sai(405, ['erro' => 'Use o painel do totem.']);
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($in)) sai(400, ['erro' => 'Pedido inválido.']);
$dir = __DIR__ . '/dados'; if (!is_dir($dir)) @mkdir($dir, 0700);
if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
$arq = "$dir/senha.php"; $senha = is_string($in['senha'] ?? null) ? $in['senha'] : '';
if (!is_file($arq)) {
  if (mb_strlen($senha) < 8) sai(401, ['criar' => true, 'erro' => 'Crie uma senha de pelo menos 8 caracteres para o leitor.']);
  $f = @fopen($arq, 'x'); if (!$f) sai(500, ['erro' => 'Não consegui gravar a senha no servidor.']);
  fwrite($f, '<?php return ' . var_export(password_hash($senha, PASSWORD_DEFAULT), true) . ';'); fclose($f);
} else {
  $tf = "$dir/tentativas.json"; $t = json_decode((string)@file_get_contents($tf), true) ?: ['d' => 0, 'n' => 0];
  if (time() - $t['d'] > 600) $t = ['d' => time(), 'n' => 0];
  if ($t['n'] >= 20) sai(429, ['erro' => 'Muitas senhas erradas. Espere 10 minutos.']);
  if (!password_verify($senha, (string)include $arq)) { if ($senha !== '') { $t['n']++; @file_put_contents($tf, json_encode($t), LOCK_EX); } sai(401, ['erro' => $senha === '' ? 'Digite a senha do leitor.' : 'Senha incorreta.']); }
}

/* ---------- rede: só http(s) público, com IP fixado, para ninguém alcançar a rede interna ---------- */
function ipPublico(string $host): ?string {
  $host = trim($host, '[]');
  $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
  if (!$ips) return null;
  foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || preg_match('~^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])|192\.0\.0|198\.1[89]|2(2[4-9]|[34]\d|5[0-5]))\.~', $ip)) return TESTE ? $ip : null;
  return $ips[0];
}
define('TESTE', PHP_SAPI === 'cli-server' && getenv('TOTEM_TESTE') === '1');
function absoluta(string $u, string $b): ?string {
  $u = trim(html_entity_decode($u, ENT_QUOTES | ENT_HTML5)); if ($u === '' || preg_match('~^(data|blob|javascript|mailto|tel|#)~i', $u)) return null;
  if (preg_match('~^https?://~i', $u)) $r = $u;
  else { $p = parse_url($b); $o = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    if (str_starts_with($u, '//')) $r = $p['scheme'] . ':' . $u; elseif ($u[0] === '/') $r = $o . $u;
    else { $d = preg_replace('~[^/]*$~', '', $p['path'] ?? '/') ?: '/'; $c = $d . $u; $q = ''; if (($i = strpos($c, '?')) !== false) { $q = substr($c, $i); $c = substr($c, 0, $i); }
      $s = []; foreach (explode('/', $c) as $x) { if ($x === '..') array_pop($s); elseif ($x !== '.') $s[] = $x; } $r = $o . '/' . ltrim(implode('/', $s), '/') . $q; } }
  return str_replace(' ', '%20', $r);
}
/** @return array<string,array{url:string,tipo:string,corpo:string,cod:int}> */
function baixa(array $urls, int $max, int $seg, string $ac, string $ref = ''): array {
  $out = []; $fila = []; foreach (array_unique($urls) as $u) $fila[$u] = $u;
  for ($v = 0; $v < 6 && $fila; $v++) {
    $m = curl_multi_init(); $hs = []; $buf = [];
    foreach ($fila as $orig => $u) {
      $p = parse_url($u); if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) continue;
      $porta = $p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80); if (!TESTE && !in_array($porta, [80, 443], true)) continue;
      $ip = ipPublico($p['host']); if (!$ip) continue;
      $buf[$orig] = ''; $h = curl_init($u);
      curl_setopt_array($h, [CURLOPT_RESOLVE => ["{$p['host']}:$porta:$ip"], CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => $seg, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => UA, CURLOPT_REFERER => $ref,
        CURLOPT_HTTPHEADER => ["Accept: $ac", 'Accept-Language: pt-BR,pt;q=0.9,en;q=0.6'],
        CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf, $orig, $max) { if (strlen($buf[$orig]) + strlen($d) > $max) return 0; $buf[$orig] .= $d; return strlen($d); }]);
      curl_multi_add_handle($m, $h); $hs[$orig] = [$h, $u];
    }
    do { $s = curl_multi_exec($m, $a); if ($a) curl_multi_select($m, 1); } while ($a && $s === CURLM_OK);
    $fila = [];
    foreach ($hs as $orig => [$h, $u]) {
      $cod = (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE); $loc = (string)curl_getinfo($h, CURLINFO_REDIRECT_URL);
      if ($cod >= 300 && $cod < 400 && $loc !== '') $fila[$orig] = $loc;
      else $out[$orig] = ['url' => $u, 'tipo' => strtolower((string)curl_getinfo($h, CURLINFO_CONTENT_TYPE)), 'corpo' => curl_errno($h) ? '' : $buf[$orig], 'cod' => $cod];
      curl_multi_remove_handle($m, $h);
    }
    curl_multi_close($m);
  }
  return $out;
}

/* ---------- endereço ---------- */
$url = trim((string)($in['url'] ?? '')); if ($url === '') sai(200, ['ok' => true]);
if (!preg_match('~^https?://~i', $url)) $url = 'https://' . $url;
$p = parse_url($url); if (!$p || empty($p['host']) || (!TESTE && !str_contains($p['host'], '.'))) sai(400, ['erro' => 'Esse link não parece um site.']);
$q = []; parse_str($p['query'] ?? '', $q); foreach (array_keys($q) as $k) if (preg_match('~^(utm_|gad|gclid|gbraid|wbraid|fbclid|msclkid|_ga|mc_)~i', (string)$k)) unset($q[$k]);
$url = strtolower($p['scheme']) . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . ($p['path'] ?? '/') . ($q ? '?' . http_build_query($q) : '');
$HT = 'text/html,application/xhtml+xml,*/*;q=0.5';
$r = baixa([$url], 6_000_000, 15, $HT)[$url] ?? null;
if (!$r || !$r['cod']) sai(502, ['erro' => 'Não consegui abrir esse site. Confira o link.']);
if ($r['cod'] >= 400 || strlen($r['corpo']) < 300) sai(502, ['erro' => "O site recusou a leitura automática (código {$r['cod']}). Preencha logo e cores à mão nesta marca."]);
$base = $r['url'];

/* ---------- HTML ---------- */
function dom(string $h, string $tipo): DOMXPath {
  $cs = preg_match('~charset=["\']?([\w-]+)~i', $tipo . ' ' . substr($h, 0, 3000), $m) ? $m[1] : 'UTF-8';
  if (strcasecmp($cs, 'utf-8')) { $c = @iconv($cs, 'UTF-8//IGNORE', $h); if ($c) $h = $c; }
  $d = new DOMDocument; libxml_use_internal_errors(true); $d->loadHTML('<?xml encoding="UTF-8">' . $h, LIBXML_NONET | LIBXML_NOERROR); libxml_clear_errors(); return new DOMXPath($d);
}
$x = dom($r['corpo'], $r['tipo']);
$um = fn(string $q) => trim((string)$x->evaluate("string($q)"));
$meta = fn(string $n) => $um("//meta[@property='$n' or @name='$n']/@content");
$limpa = fn(string $s) => trim((string)preg_replace('~\s+~u', ' ', $s));

/* dados estruturados */
$ld = []; foreach ($x->query("//script[@type='application/ld+json']") as $s) { $j = json_decode($s->textContent, true); if ($j) array_walk_recursive_nos($j, $ld); }
function array_walk_recursive_nos(array $j, array &$o): void { if (isset($j['@type'])) $o[] = $j; foreach ($j as $v) if (is_array($v)) array_walk_recursive_nos($v, $o); }
$um1 = function ($v) use (&$um1) { if (is_string($v)) return $v; if (is_array($v)) { if (isset($v['url'])) return $um1($v['url']); if (isset($v['contentUrl'])) return $um1($v['contentUrl']); if (isset($v[0])) return $um1($v[0]); } return ''; };

/* nome: palavras do site que, juntas, formam o domínio ("Red Bull" + redbull.com) */
$partes = explode('.', preg_replace('~^www\.~', '', strtolower(parse_url($base, PHP_URL_HOST)))); $core = $partes[0];
if (count($partes) > 2 && strlen($core) < 5 && strlen($partes[1]) > 3) $core = $partes[1];
$achata = fn(string $s) => preg_replace('~[^a-z0-9]~', '', strtolower((string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s)));
$tit = $limpa($um('//title')); $fontes = [$meta('og:site_name')]; $org = '';
foreach ($ld as $n) if (preg_match('~Organization|Store|Brand|Business|Restaurant~', json_encode($n['@type'])) && is_string($n['name'] ?? null)) { $org = $org ?: $n['name']; $fontes[] = $n['name']; }
array_push($fontes, $tit, $meta('og:title'), $meta('description')); $nome = '';
foreach ($fontes as $f) { $w = preg_split('~[\s|–—:•]+~u', $limpa($f)); for ($i = 0; $i < count($w) && !$nome; $i++) for ($k = 1; $k <= 4; $k++) { $t = implode(' ', array_slice($w, $i, $k)); if ($achata($t) !== '' && $achata($t) === $achata($core)) { $nome = trim($t, " .,-®™"); break; } } if ($nome) break; }
if (!$nome) $nome = $meta('og:site_name') ?: $org ?: (preg_split('~\s[-|–—·:]\s~u', $tit)[0] ?: ucfirst($core));
$nome = mb_substr($limpa($nome), 0, 28);

/* contexto de um elemento */
function contexto(DOMNode $n, int $ate = 7): array { $t = ''; $topo = $rod = false; $href = null;
  for ($i = 0; $n instanceof DOMElement && $i < 14; $n = $n->parentNode, $i++) { $g = strtolower($n->nodeName); if ($g === 'header' || $g === 'nav') $topo = true; if ($g === 'footer') $rod = true;
    if ($i < $ate) { $t .= ' ' . $n->getAttribute('class') . ' ' . $n->getAttribute('id') . ' ' . $n->getAttribute('aria-label'); if ($g === 'a' && $href === null) { $href = $n->getAttribute('href'); $t .= ' ' . $href; } } elseif (preg_match('~header|navbar~i', $n->getAttribute('class') . $n->getAttribute('id'))) $topo = true; }
  return [$t, $topo, $rod, $href]; }
function melhorSrc(DOMElement $i): string { $b = ''; $bw = 0;
  foreach (['srcset', 'data-srcset'] as $a) foreach (preg_split('~,\s+~', $i->getAttribute($a)) as $c) if (preg_match('~^(\S+)\s+(\d+)w~', trim($c), $m) && $m[2] <= 1100 && $m[2] > $bw) { $b = $m[1]; $bw = (int)$m[2]; }
  foreach ([$b, $i->getAttribute('data-src'), $i->getAttribute('data-lazy-src'), $i->getAttribute('data-original'), $i->getAttribute('src')] as $s) if ($s !== '' && !str_starts_with($s, 'data:')) return $s; return ''; }

/* ---------- logos e imagens ---------- */
$logos = []; $imgs = []; $nA = $achata($nome);
$addL = function (?string $u, int $s) use (&$logos) { if ($u) $logos[$u] = max($logos[$u] ?? -99, $s); };
$varre = function (DOMXPath $x, string $base, bool $casa, int $bonus) use (&$imgs, $addL, $achata, $nA, $limpa) {
  foreach ($x->query('//img') as $i) { $u = absoluta(melhorSrc($i), $base); if (!$u) continue; $alt = $limpa($i->getAttribute('alt')); [$c, $topo, $rod, $href] = contexto($i); $tudo = strtolower("$alt $u $c"); $prop = strtolower($alt . ' ' . $u . ' ' . $i->getAttribute('class') . ' ' . $i->getAttribute('id'));
    if ($casa && preg_match('~logo|brand|marca~', $prop . ($topo ? " $c" : ''))) { $s = 5 + ($topo ? 4 : 0) - ($rod ? 2 : 0); $hp = $href === null ? null : parse_url((string)absoluta($href ?: '/', $base), PHP_URL_PATH);
      if ($hp === null ? false : preg_match('~^/([a-z]{2}(-[a-z]{2})?/?)?$~i', $hp ?: '/')) $s += 4; if ($nA && str_contains($achata($alt . basename((string)parse_url($u, PHP_URL_PATH))), $nA)) $s += 2;
      if (preg_match('~event|parceir|partner|client|pagament|payment|visa|master|selo|flag|app-?store|google-?play~', $tudo)) $s -= 7; $addL($u, $s); if ($s > 4) continue; }
    $s = $bonus; if (preg_match(PROD, $tudo)) $s += 4; if (preg_match('~trim|transparent|\.png|cutout~', strtolower($u))) $s += 2; if ($topo || $rod) $s -= 4;
    if (preg_match('~icon|sprite|flag|pixel|avatar|logo|arrow|seta|badge|selo|\.gif~', $prop)) $s -= 7; if (preg_match('~athlet|atleta|event|news|not[ií]cia|blog|stor(y|ies)|hist[oó]ria|banner|hero|team|equipe|depoiment|/tv/~u', $tudo)) $s -= 4;
    $w = (int)$i->getAttribute('width'); if ($w && $w < 60) $s -= 6; $k = basename((string)parse_url($u, PHP_URL_PATH)); if (!isset($imgs[$k]) || $imgs[$k]['s'] < $s) $imgs[$k] = ['u' => $u, 'n' => $alt, 's' => $s]; } };
$varre($x, $base, true, 0);
foreach ($ld as $n) { $t = json_encode($n['@type']); if (!empty($n['logo'])) $addL(absoluta($um1($n['logo']), $base), 8);
  if (str_contains($t, 'Product') && !empty($n['image']) && ($u = absoluta($um1($n['image']), $base))) $imgs[basename((string)parse_url($u, PHP_URL_PATH))] = ['u' => $u, 'n' => is_string($n['name'] ?? null) ? $n['name'] : '', 's' => 7]; }
foreach ($x->query("//link[contains(@rel,'icon')]") as $l) $addL(absoluta($l->getAttribute('href'), $base), str_contains($l->getAttribute('rel'), 'apple') ? 2 : (str_contains($l->getAttribute('href'), '.svg') ? 1 : 0));
$svgs = []; foreach ($x->query('//svg') as $s) { [$c, $topo, , $href] = contexto($s); $tx = $s->ownerDocument->saveXML($s); if (strlen($tx) > 120000 || strlen($tx) < 200 || stripos($tx, '<use') !== false) continue;
  $casa = $href !== null && preg_match('~^/([a-z]{2}(-[a-z]{2})?/?)?$~i', (string)(parse_url((string)absoluta($href ?: '/', $base), PHP_URL_PATH) ?: '/'));
  $pt = (preg_match('~logo|brand~i', $c . $s->getAttribute('aria-label')) ? 6 : 0) + ($topo ? 3 : 0) + ($casa ? 4 : 0); if ($pt < 7) continue;
  if (!str_contains($tx, 'xmlns="http')) $tx = preg_replace('~<svg~', '<svg xmlns="http://www.w3.org/2000/svg"', $tx, 1); $tx = preg_replace_callback('~\sviewbox=~', fn() => ' viewBox=', $tx); $svgs[] = [$pt, str_ireplace('currentcolor', '#111111', $tx)]; }

/* página de produtos, quando a inicial mostra poucos */
$bons = count(array_filter($imgs, fn($i) => $i['s'] >= 4)); $hostB = parse_url($base, PHP_URL_HOST); $css = [];
if ($bons < 8) { $cand = []; foreach ($x->query('//a[@href]') as $a) { $u = absoluta($a->getAttribute('href'), $base); if (!$u || parse_url($u, PHP_URL_HOST) !== $hostB) continue; $u = strtok($u, '#'); $pa = (string)parse_url($u, PHP_URL_PATH);
    if ($u !== $base && preg_match(PROD, $pa)) $cand[$u] = substr_count(trim($pa, '/'), '/'); } asort($cand);
  foreach (baixa(array_slice(array_keys($cand), 0, 4), 5_000_000, 10, $HT, $base) as $g) if ($g['cod'] === 200 && $g['corpo'] !== '') $varre(dom($g['corpo'], $g['tipo']), $g['url'], false, 2); }

/* ---------- cores do CSS ---------- */
$folhas = []; foreach ($x->query("//link[contains(@rel,'stylesheet')]/@href") as $h) if ($u = absoluta($h->value, $base)) $folhas[] = $u;
$txt = ''; foreach ($x->query('//style') as $s) $txt .= $s->textContent . "\n"; foreach ($x->query('//@style') as $s) $txt .= '{' . $s->value . "}\n";
foreach (baixa(array_slice($folhas, 0, 8), 2_000_000, 8, 'text/css,*/*;q=0.1', $base) as $g) if ($g['cod'] === 200) $txt .= $g['corpo'] . "\n";
$cor = []; $hex = function (string $c): ?string { if (preg_match('~^#([0-9a-f]{3})$~i', $c, $m)) return strtolower('#' . preg_replace('~(.)~', '$1$1', $m[1])); if (preg_match('~^#[0-9a-f]{6}~i', $c)) return strtolower(substr($c, 0, 7));
  if (preg_match('~^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)~i', $c, $m)) return sprintf('#%02x%02x%02x', min(255, (int)$m[1]), min(255, (int)$m[2]), min(255, (int)$m[3])); return null; };
if (preg_match_all('~([\w-]+)\s*:\s*[^;{}]*?(#[0-9a-f]{3,8}\b|rgba?\([^)]+\))~i', $txt, $mm, PREG_SET_ORDER)) foreach ($mm as $m) if ($h = $hex($m[2])) { $pr = strtolower($m[1]);
  $cor[$h] = ($cor[$h] ?? 0) + (preg_match('~^--.*(brand|primary|accent|main|prim[aá]ri|destaque)~', $pr) ? 8 : (str_starts_with($pr, 'background') ? 2 : 1)); }
arsort($cor); $tema = $hex($meta('theme-color')) ?? $hex($meta('msapplication-TileColor'));
$serif = preg_match('~h1[^{}]*\{[^}]*font-family:[^;}]*(?<!sans-)serif~i', $txt) && !preg_match('~h1[^{}]*\{[^}]*font-family:[^;}]*sans-serif~i', $txt);

/* ---------- imagens para dataURL ---------- */
function prepara(string $b, string $tipo, int $lado): ?array {
  if (preg_match('~^\s*(<\?xml|<svg|<!--|<!DOCTYPE svg)~i', $b) && stripos($b, '<svg') !== false) return strlen($b) > 300000 ? null : ['d' => 'data:image/svg+xml;base64,' . base64_encode($b), 'f' => 3];
  $t = @getimagesizefromstring($b); if (!$t || $t[0] * $t[1] > 24_000_000 || $t[0] < 40 || $t[1] < 24) return null; $i = @imagecreatefromstring($b); if (!$i) return null;
  imagepalettetotruecolor($i); $w = imagesx($i); $h = imagesy($i); $k = min(1, $lado / max($w, $h)); $nw = max(1, (int)($w * $k)); $nh = max(1, (int)($h * $k)); $o = imagecreatetruecolor($nw, $nh); imagealphablending($o, false); imagesavealpha($o, true); imagecopyresampled($o, $i, 0, 0, 0, 0, $nw, $nh, $w, $h);
  $tr = $br = 0; foreach ([[1, 1], [$nw - 2, 1], [1, $nh - 2], [$nw - 2, $nh - 2]] as [$a, $c]) { $p = imagecolorat($o, $a, $c); if (($p >> 24 & 127) > 100) $tr++; elseif (($p >> 16 & 255) > 238 && ($p >> 8 & 255) > 238 && ($p & 255) > 238) $br++; }
  ob_start(); if (function_exists('imagewebp')) { imagewebp($o, null, 86); $m = 'webp'; } else { imagepng($o); $m = 'png'; } $s = (string)ob_get_clean(); return ['d' => "data:image/$m;base64," . base64_encode($s), 'f' => $tr >= 3 ? 3 : ($tr + $br >= 3 ? 2 : 0)]; }
$IM = 'image/webp,image/png,image/svg+xml,image/jpeg;q=0.9,*/*;q=0.3'; $nomeImg = [];
arsort($logos); usort($imgs, fn($a, $b) => $b['s'] <=> $a['s']); $imgs = array_slice(array_filter($imgs, fn($i) => $i['s'] > -3), 0, 24);
$lu = array_slice(array_keys($logos), 0, 6); $got = baixa(array_merge($lu, array_column($imgs, 'u')), 8_000_000, 12, $IM, $base);
$saiL = []; foreach ($svgs as [$pt, $t]) $saiL[] = ['s' => $pt, 'd' => 'data:image/svg+xml;base64,' . base64_encode($t)];
foreach ($lu as $u) if (($g = $got[$u] ?? null) && $g['cod'] === 200 && ($o = prepara($g['corpo'], $g['tipo'], 700))) $saiL[] = ['s' => $logos[$u], 'd' => $o['d']];
usort($saiL, fn($a, $b) => $b['s'] <=> $a['s']);
$saiI = []; $vis = []; foreach ($imgs as $i) { $g = $got[$i['u']] ?? null; if (!$g || $g['cod'] !== 200 || !($o = prepara($g['corpo'], $g['tipo'], 420))) continue; $k = md5($o['d']); if (isset($vis[$k])) continue; $vis[$k] = 1;
  $s = $i['s'] + $o['f']; $saiI[] = ['d' => $o['d'], 'n' => mb_substr($limpa($i['n']), 0, 60), 's' => $s, 'fundo' => $o['f'], 'on' => $i['s'] >= 4 && $s >= 6]; }
usort($saiI, fn($a, $b) => $b['s'] <=> $a['s']);
sai(200, ['ok' => true, 'site' => $hostB, 'nome' => $nome, 'logos' => array_slice($saiL, 0, 5), 'imagens' => array_slice($saiI, 0, 16), 'tema' => $tema, 'cores' => array_slice($cor, 0, 40, true), 'serif' => (bool)$serif]);
