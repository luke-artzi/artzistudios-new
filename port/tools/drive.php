<?php
// Copia os vídeos do Google Drive para o servidor (uso único; será removido).
header('Content-Type: text/html; charset=utf-8'); echo '<!DOCTYPE html><html><head><title>status</title></head><body><pre>';  register_shutdown_function(function(){echo '</pre></body></html>';});
if (!hash_equals('53ac9bb239a69c69796722981c6c3497', $_GET['t'] ?? '')) { http_response_code(403); echo '{"erro":"token"}'; exit; }
ignore_user_abort(true); @set_time_limit(900);
$list = json_decode(file_get_contents(__DIR__.'/drive-list.json'), true);
$dir = dirname(__DIR__).'/media/v'; if (!is_dir($dir)) mkdir($dir, 0755, true);
if (isset($_GET['status'])) { $o=[]; foreach ($list as $id) { $f="$dir/$id.mp4"; $p="$f.part"; $o[$id]= file_exists($f)? filesize($f) : (file_exists($p)? 'baixando:'.filesize($p) : 0); } echo json_encode($o); exit; }
$i = intval($_GET['i'] ?? 0); if (!isset($list[$i])) { echo '{"fim":true}'; exit; }
$id = preg_replace('/[^\w-]/','',$list[$i]); $dest = "$dir/$id.mp4";
if (file_exists($dest) && filesize($dest) > 100000) { echo json_encode(['id'=>$id,'ok'=>true,'bytes'=>filesize($dest),'cache'=>true]); exit; }
$fp = fopen("$dest.part", 'w');
$ch = curl_init("https://drive.usercontent.google.com/download?id=$id&export=download&confirm=t");
curl_setopt_array($ch, [CURLOPT_FILE=>$fp, CURLOPT_FOLLOWLOCATION=>1, CURLOPT_TIMEOUT=>850, CURLOPT_USERAGENT=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36']);
curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch); fclose($fp);
$sz = filesize("$dest.part");
if ($code == 200 && $sz > 100000 && stripos($type,'html') === false) { rename("$dest.part", $dest); echo json_encode(['id'=>$id,'ok'=>true,'bytes'=>$sz,'type'=>$type]); }
else { $head = substr(file_get_contents("$dest.part", false, null, 0, 300),0,300); @unlink("$dest.part"); echo json_encode(['id'=>$id,'ok'=>false,'code'=>$code,'type'=>$type,'bytes'=>$sz,'inicio'=>strip_tags($head)]); }
