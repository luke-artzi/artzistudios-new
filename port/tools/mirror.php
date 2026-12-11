<?php
// Copia as imagens externas do portfólio para o próprio servidor (uso único; será removido).
header('Content-Type: application/json');
if (!hash_equals('53ac9bb239a69c69796722981c6c3497', $_GET['t'] ?? '')) { http_response_code(403); echo '{"erro":"token"}'; exit; }
@set_time_limit(120);
$list = json_decode(file_get_contents(__DIR__.'/mirror-list.json'), true);
$off = max(0, intval($_GET['o'] ?? 0)); $lim = min(40, max(1, intval($_GET['l'] ?? 20)));
$dir = dirname(__DIR__).'/media'; if (!is_dir($dir)) mkdir($dir, 0755, true);
$webp = function_exists('imagewebp');
$out = ['ok'=>[], 'falha'=>[], 'total'=>count($list), 'webp'=>$webp];
foreach (array_slice($list, $off, $lim) as $it) {
  $dest = $dir.'/'.$it['n'].'.webp';
  if (file_exists($dest) && filesize($dest) > 0) { $out['ok'][] = $it['n']; continue; }
  $ch = curl_init($it['u']);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>1, CURLOPT_FOLLOWLOCATION=>1, CURLOPT_MAXREDIRS=>5, CURLOPT_TIMEOUT=>25,
    CURLOPT_USERAGENT=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36',
    CURLOPT_HTTPHEADER=>['Accept: image/avif,image/webp,image/*,*/*']]);
  $data = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  if (!$data || $code >= 400) { $out['falha'][] = [$it['n'], $code]; continue; }
  $im = @imagecreatefromstring($data);
  if (!$im) { $out['falha'][] = [$it['n'], 'img']; continue; }
  $w = imagesx($im); $h = imagesy($im); $m = $it['m'];
  if ($w > $m) { $nh = (int)round($h * $m / $w); $r = imagecreatetruecolor($m, $nh); imagealphablending($r, false); imagesavealpha($r, true); imagecopyresampled($r, $im, 0,0,0,0, $m, $nh, $w, $h); imagedestroy($im); $im = $r; }
  else { imagepalettetotruecolor($im); imagealphablending($im, false); imagesavealpha($im, true); }
  $okw = $webp ? imagewebp($im, $dest, 82) : false; imagedestroy($im);
  if ($okw) $out['ok'][] = $it['n']; else $out['falha'][] = [$it['n'], 'webp'];
}
echo json_encode($out);
