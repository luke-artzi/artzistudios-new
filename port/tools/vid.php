<?php
// Copia os vídeos do Instagram para o servidor (uso único; será removido).
header('Content-Type: application/json');
if (!hash_equals('53ac9bb239a69c69796722981c6c3497', $_GET['t'] ?? '')) { http_response_code(403); echo '{"erro":"token"}'; exit; }
@set_time_limit(300);
$list = json_decode(file_get_contents(__DIR__.'/vid-list.json'), true);
$i = intval($_GET['i'] ?? 0); if (!isset($list[$i])) { echo '{"fim":true}'; exit; }
$it = $list[$i]; $dir = dirname(__DIR__).'/media/v'; if (!is_dir($dir)) mkdir($dir, 0755, true);
$dest = $dir.'/'.preg_replace('/[^\w-]/','',$it['id']).'.mp4';
if (file_exists($dest) && filesize($dest) > 100000) { echo json_encode(['id'=>$it['id'],'ok'=>true,'bytes'=>filesize($dest),'cache'=>true]); exit; }
$fp = fopen($dest.'.part', 'w');
$ch = curl_init($it['u']);
curl_setopt_array($ch, [CURLOPT_FILE=>$fp, CURLOPT_FOLLOWLOCATION=>1, CURLOPT_TIMEOUT=>240, CURLOPT_USERAGENT=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36', CURLOPT_HTTPHEADER=>['Referer: https://www.instagram.com/']]);
curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch); fclose($fp);
$sz = filesize($dest.'.part');
if ($code == 200 && $sz > 100000) { rename($dest.'.part', $dest); echo json_encode(['id'=>$it['id'],'ok'=>true,'bytes'=>$sz,'type'=>$type]); }
else { @unlink($dest.'.part'); echo json_encode(['id'=>$it['id'],'ok'=>false,'code'=>$code,'bytes'=>$sz]); }
