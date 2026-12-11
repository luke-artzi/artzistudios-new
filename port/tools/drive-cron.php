<?php
// Executado pelo cron (linha de comando): baixa um vídeo do Drive por vez. Temporário.
if (php_sapi_name() !== 'cli') { http_response_code(404); exit; }
@set_time_limit(0);
$list = json_decode(file_get_contents(__DIR__.'/drive-list.json'), true);
$dir = dirname(__DIR__).'/media/v'; if (!is_dir($dir)) mkdir($dir, 0755, true);
$st = [];
$lock = "$dir/.lock"; if (file_exists($lock) && time() - filemtime($lock) < 900) { exit; }
touch($lock);
foreach ($list as $id) {
  $id = preg_replace('/[^\w-]/','',$id); $dest = "$dir/$id.mp4";
  if (file_exists($dest) && filesize($dest) > 100000) continue;
  $fp = fopen("$dest.part", 'w');
  $ch = curl_init("https://drive.usercontent.google.com/download?id=$id&export=download&confirm=t");
  curl_setopt_array($ch, [CURLOPT_FILE=>$fp, CURLOPT_FOLLOWLOCATION=>1, CURLOPT_TIMEOUT=>840, CURLOPT_USERAGENT=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36']);
  curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch); fclose($fp);
  $sz = filesize("$dest.part");
  if ($code == 200 && $sz > 100000 && stripos($type,'html') === false) rename("$dest.part", $dest);
  else { file_put_contents("$dir/$id.erro", "$code $type $sz ".substr(strip_tags(file_get_contents("$dest.part")),0,200)); @unlink("$dest.part"); }
  break; // um por execução
}
foreach ($list as $id) { $f="$dir/$id.mp4"; $st[$id] = file_exists($f) ? filesize($f) : (file_exists("$dir/$id.erro") ? 'erro: '.file_get_contents("$dir/$id.erro") : 'pendente'); }
file_put_contents("$dir/status.html", '<!DOCTYPE html><html><head><title>status</title></head><body><pre>'.htmlspecialchars(json_encode($st, JSON_PRETTY_PRINT)).'</pre></body></html>');
@unlink($lock);
