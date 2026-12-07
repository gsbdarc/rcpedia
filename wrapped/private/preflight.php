<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$ok = true;
$tests = ['PHP 8.2+' => PHP_VERSION_ID >= 80200];
foreach (['dom', 'openssl', 'zlib', 'session'] as $ext) { $tests['Extension ' . $ext] = extension_loaded($ext); }
$tests['Composer dependencies'] = is_file(__DIR__ . '/vendor/autoload.php');
$tests['Private config'] = is_file(__DIR__ . '/config.php');
foreach ($tests as $label=>$pass) { echo ($pass ? 'PASS ' : 'FAIL ') . $label . PHP_EOL; $ok = $ok && $pass; }
if ($tests['Private config']) {
 $c = require __DIR__ . '/config.php';
 foreach (array_merge([$c['sp_cert_file'], $c['sp_key_file']], $c['idp_cert_files']) as $f) {
  $pass = is_readable($f); echo ($pass ? 'PASS ' : 'FAIL ') . basename($f) . PHP_EOL; $ok = $ok && $pass;
 }
 $pass = is_dir($c['session_dir']) && is_writable($c['session_dir']);
 echo ($pass ? 'PASS ' : 'FAIL ') . 'Private session storage' . PHP_EOL; $ok = $ok && $pass;
}
exit($ok ? 0 : 1);
