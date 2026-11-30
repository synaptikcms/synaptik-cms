<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$token = (string)($_GET['token'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
	http_response_code(400);
	echo '{}';
	exit;
}
$path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'synaptik_upd_' . $token . '.json';
$raw  = is_file($path) ? @file_get_contents($path) : false;
$data = $raw !== false ? json_decode($raw, true) : null;
if (!is_array($data)) {
	echo '{"percent":0,"stage":""}';
	exit;
}
echo json_encode([
	'percent' => (int)($data['percent'] ?? 0),
	'stage'   => preg_replace('/[^a-z_]/', '', (string)($data['stage'] ?? '')),
]);
