<?php
header('Content-Type: text/html; charset=utf-8');
if (!hash_equals('53ac9bb239a69c69796722981c6c3497', $_GET['t'] ?? '')) { http_response_code(403); exit; }
$d = ini_get('disable_functions');
echo '<pre>disable: '.htmlspecialchars($d)."\n";
foreach (['shell_exec','exec','proc_open'] as $f) echo $f.': '.(function_exists($f) && stripos($d,$f)===false ? 'sim':'não')."\n";
if (function_exists('shell_exec')) { echo 'ffmpeg: '.htmlspecialchars((string)@shell_exec('command -v ffmpeg; ffmpeg -version 2>&1 | head -1'))."\n"; echo 'disco: '.htmlspecialchars((string)@shell_exec('du -sh '.escapeshellarg(dirname(__DIR__).'/media').' 2>&1'))."\n"; }
echo 'post_max_size: '.ini_get('post_max_size').' upload: '.ini_get('upload_max_filesize')."\n</pre>";
