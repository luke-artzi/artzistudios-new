<?php
// Recebe a versão otimizada (720p) de cada vídeo, em partes. Temporário.
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals('53ac9bb239a69c69796722981c6c3497', $_GET['t'] ?? '')) { http_response_code(403); exit('token'); }
$list = json_decode(file_get_contents(__DIR__.'/drive-list.json'), true);
$id = $_GET['id'] ?? ''; if (!in_array($id, $list, true)) { http_response_code(400); exit('id'); }
$dir = dirname(__DIR__).'/media/v'; $part = "$dir/$id-web.part"; $final = "$dir/$id-web.mp4";
$off = intval($_GET['o'] ?? 0);
if ($off === 0) @unlink($part);
$cur = file_exists($part) ? filesize($part) : 0;
if ($cur !== $off) { http_response_code(409); exit("offset $cur"); }
$in = fopen('php://input', 'rb'); $out = fopen($part, 'ab'); $n = stream_copy_to_stream($in, $out); fclose($out);
if (!empty($_GET['fim'])) { rename($part, $final); exit('ok '.filesize($final)); }
echo 'parte '.$n;
