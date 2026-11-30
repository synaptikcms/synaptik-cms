<?php
require_once __DIR__ . '/includes/session-config.php';
session_start();
require_once __DIR__ . '/includes/admin-functions.php';

// ── Auth ────────────────────────────────────────────────────────────────────
if (!admin_is_logged_in()) {
	http_response_code(401);
	header('Content-Type: application/json');
	echo json_encode(['ok' => false, 'error' => 'not_authenticated']);
	exit;
}
if (!admin_is_admin()) {
	http_response_code(403);
	header('Content-Type: application/json');
	echo json_encode(['ok' => false, 'error' => 'not_authorized']);
	exit;
}

header('Content-Type: application/json');

function trl_parse_scope($value): string {
	return in_array($value, ['admin', 'theme'], true) ? $value : 'front';
}

$op    = $_GET['op'] ?? '';
$scope = trl_parse_scope($_GET['scope'] ?? '');

// ── Path helpers ────────────────────────────────────────────────────────────
$CMS_ROOT = dirname(__DIR__);
$LANG_FRONT = $CMS_ROOT . '/lang/front/';
$LANG_ADMIN = $CMS_ROOT . '/lang/admin/';

/**
 * Return the absolute directory for a given scope.
 */
function trl_scope_dir(string $scope): string {
	global $LANG_FRONT, $LANG_ADMIN;
	if ($scope === 'theme') return admin_theme_lang_dir();
	return $scope === 'admin' ? $LANG_ADMIN : $LANG_FRONT;
}

function trl_require_scope(string $scope): void {
	if (trl_scope_dir($scope) !== '') return;
	http_response_code(404);
	echo json_encode(['ok' => false, 'error' => 'theme_no_lang']);
	exit;
}

function trl_string($value): string {
	return is_string($value) ? $value : '';
}

function trl_valid_locale(string $code): bool {
	return (bool)preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $code);
}

function trl_read_locale(string $scope, string $locale): array {
	$dir = trl_scope_dir($scope);
	if ($dir === '') return [];
	$path = $dir . $locale . '.json';
	if (!is_file($path)) return [];
	$decoded = json_decode(file_get_contents($path), true);
	return is_array($decoded) ? $decoded : [];
}

function trl_write_locale(string $scope, string $locale, array $data): bool {
	$dir = trl_scope_dir($scope);
	if ($dir === '') return false;
	$path    = $dir . $locale . '.json';
	$tmpPath = $path . '.tmp.' . getmypid();

	$json = json_encode(
		$data,
		JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	);
	if ($json === false) return false;

	if (file_put_contents($tmpPath, $json, LOCK_EX) === false) return false;
	if (!rename($tmpPath, $path)) {
		@unlink($tmpPath);
		return false;
	}

	trl_purge_cache_file($scope, $locale);

	return true;
}

function trl_purge_cache_file(string $scope, string $locale): void {
	global $CMS_ROOT;
	if ($scope === 'theme') return;
	$cacheFile = $CMS_ROOT . '/cache/lang/' . ($scope === 'admin' ? 'admin' : 'front') . '/' . $locale . '.php';
	if (is_file($cacheFile)) {
		@unlink($cacheFile);
		if (function_exists('opcache_invalidate')) {
			opcache_invalidate($cacheFile, true);
		}
	}
}

function trl_placeholder_sig(string $s): string {
	preg_match_all('/%[0-9]*\$?[sdf]/', $s, $m);
	$tokens = $m[0] ?? [];
	sort($tokens);
	return implode('|', $tokens);
}

if ($op === 'load') {
	trl_require_scope($scope);
	$locale = trl_string($_GET['locale'] ?? '');
	if (!trl_valid_locale($locale)) {
		http_response_code(400);
		echo json_encode(['ok' => false, 'error' => 'invalid_locale']);
		exit;
	}

	$reference = trl_read_locale($scope, 'en');
	$current   = trl_read_locale($scope, $locale);

	$refMeta = $reference['_meta'] ?? null;
	$curMeta = $current['_meta']   ?? null;
	unset($reference['_meta'], $current['_meta']);

	echo json_encode([
		'ok'        => true,
		'scope'     => $scope,
		'locale'    => $locale,
		'reference' => $reference,
		'current'   => $current,
		'meta'      => [
			'reference' => $refMeta,
			'current'   => $curMeta,
		],
	], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($op === 'save') {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		http_response_code(405);
		echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
		exit;
	}

	$raw     = file_get_contents('php://input');
	$payload = json_decode($raw, true);
	if (!is_array($payload)) {
		http_response_code(400);
		echo json_encode(['ok' => false, 'error' => 'invalid_payload']);
		exit;
	}

	$token = $payload['csrf_token'] ?? '';
	if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
		http_response_code(403);
		echo json_encode(['ok' => false, 'error' => 'csrf_failed']);
		exit;
	}

	$scope  = trl_parse_scope($payload['scope'] ?? '');
	trl_require_scope($scope);
	$locale = trl_string($payload['locale'] ?? '');
	if (!trl_valid_locale($locale)) {
		http_response_code(400);
		echo json_encode(['ok' => false, 'error' => 'invalid_locale']);
		exit;
	}

	$strings = $payload['strings'] ?? null;
	if (!is_array($strings)) {
		http_response_code(400);
		echo json_encode(['ok' => false, 'error' => 'invalid_strings']);
		exit;
	}

	// Locale file must exist — we never create on save, only update
	$current = trl_read_locale($scope, $locale);
	if (empty($current)) {
		http_response_code(404);
		echo json_encode(['ok' => false, 'error' => 'locale_not_found']);
		exit;
	}

	// Reference (en.json) is the schema. Reject any key not present in it.
	$reference = trl_read_locale($scope, 'en');
	if (empty($reference)) {
		http_response_code(500);
		echo json_encode(['ok' => false, 'error' => 'reference_missing']);
		exit;
	}

	$rejected = [];
	$warnings = [];
	$applied  = 0;

	foreach ($strings as $key => $value) {
		// Whitelist: must exist in reference (excluding _meta which is handled separately)
		if ($key === '_meta' || !array_key_exists($key, $reference)) {
			$rejected[] = $key;
			continue;
		}
		// Type guard
		if (!is_string($value)) {
			$rejected[] = $key;
			continue;
		}
		// Hard length cap to avoid a malicious 100MB string DoSing the file
		if (strlen($value) > 20000) {
			$rejected[] = $key;
			continue;
		}
		// Placeholder mismatch is a warning, not a rejection (Dorian wants the choice)
		if ($value !== '' && trl_placeholder_sig($reference[$key]) !== trl_placeholder_sig($value)) {
			$warnings[] = $key;
		}

		$current[$key] = $value;
		$applied++;
	}

	if (!trl_write_locale($scope, $locale, $current)) {
		http_response_code(500);
		echo json_encode(['ok' => false, 'error' => 'write_failed']);
		exit;
	}

	echo json_encode([
		'ok'       => true,
		'applied'  => $applied,
		'rejected' => $rejected,
		'warnings' => $warnings,
	], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($op === 'create') {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		http_response_code(405);
		echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
		exit;
	}

	$raw     = file_get_contents('php://input');
	$payload = json_decode($raw, true);
	if (!is_array($payload)) {
		http_response_code(400);
		echo json_encode(['ok' => false, 'error' => 'invalid_payload']);
		exit;
	}

	$token = $payload['csrf_token'] ?? '';
	if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
		http_response_code(403);
		echo json_encode(['ok' => false, 'error' => 'csrf_failed']);
		exit;
	}

	$locale = trl_string($payload['locale'] ?? '');
	$label  = trim((string)($payload['label'] ?? ''));
	$both   = !empty($payload['both_scopes']);

	if (!trl_valid_locale($locale)) {
		http_response_code(400);
		echo json_encode(['ok' => false, 'error' => 'invalid_locale']);
		exit;
	}
	if ($label === '' || mb_strlen($label) > 50) {
		http_response_code(400);
		echo json_encode(['ok' => false, 'error' => 'invalid_label']);
		exit;
	}
	if ($locale === 'en') {
		http_response_code(400);
		echo json_encode(['ok' => false, 'error' => 'cannot_overwrite_reference']);
		exit;
	}

	$scope = trl_parse_scope($_GET['scope'] ?? '');
	trl_require_scope($scope);
	$created = [];
	$scopes  = ($both && $scope !== 'theme') ? ['front', 'admin'] : [$scope];

	foreach ($scopes as $sc) {
		$dest = trl_scope_dir($sc) . $locale . '.json';
		if (file_exists($dest)) {
			// Don't silently overwrite — refuse and report
			http_response_code(409);
			echo json_encode([
				'ok'    => false,
				'error' => 'already_exists',
				'scope' => $sc,
			]);
			exit;
		}

		$reference = trl_read_locale($sc, 'en');
		if (empty($reference)) {
			http_response_code(500);
			echo json_encode(['ok' => false, 'error' => 'reference_missing', 'scope' => $sc]);
			exit;
		}

		$reference['_meta'] = [
			'language' => $label,
			'locale'   => $locale,
			'author'   => admin_get_display_name(),
			'version'  => '1.0',
		];

		if (!trl_write_locale($sc, $locale, $reference)) {
			http_response_code(500);
			echo json_encode(['ok' => false, 'error' => 'write_failed', 'scope' => $sc]);
			exit;
		}

		$created[] = $sc;
	}

	echo json_encode([
		'ok'      => true,
		'locale'  => $locale,
		'label'   => $label,
		'created' => $created,
	], JSON_UNESCAPED_UNICODE);
	exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'unknown_op']);
