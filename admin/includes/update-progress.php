<?php
if (!defined('INCLUDED')) {
	header('HTTP/1.1 403 Forbidden');
	exit('Direct access to this file is not allowed');
}

function upd_progress_path(string $token): string {
	return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'synaptik_upd_' . $token . '.json';
}

function upd_progress_token(?string $set = null): string {
	static $token = '';
	if ($set !== null) $token = $set;
	return $token;
}

function upd_progress_begin(): void {
	$token = (string)($_POST['progress_token'] ?? '');
	if (!preg_match('/^[a-f0-9]{32}$/', $token)) return;
	upd_progress_token($token);
	foreach (glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'synaptik_upd_*.json') ?: [] as $old) {
		if (filemtime($old) < time() - 3600) @unlink($old);
	}
	upd_progress_set(1, 'download');
}

function upd_progress_set(int $percent, string $stage): void {
	static $last = -1;
	$token = upd_progress_token();
	if ($token === '') return;
	$percent = max(0, min(100, $percent));
	if ($percent === $last) return;
	$last = $percent;
	$path = upd_progress_path($token);
	$tmp  = $path . '.tmp';
	if (file_put_contents($tmp, json_encode(['percent' => $percent, 'stage' => $stage]), LOCK_EX) !== false) {
		@rename($tmp, $path);
	}
}

function upd_progress_end(): void {
	$token = upd_progress_token();
	if ($token === '') return;
	@unlink(upd_progress_path($token));
}

function upd_progress_curl_callback(int $from, int $to): array {
	return [
		CURLOPT_NOPROGRESS       => false,
		CURLOPT_PROGRESSFUNCTION => function ($ch, $dlTotal, $dlNow) use ($from, $to) {
			if ($dlTotal > 0) {
				upd_progress_set($from + (int)floor(($to - $from) * min(1, $dlNow / $dlTotal)), 'download');
			}
			return 0;
		},
	];
}
