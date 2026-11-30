<?php
require_once __DIR__ . '/includes/session-config.php';
session_start();
require_once('includes/admin-functions.php');
if (!admin_is_logged_in()) {
	if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
		header('Content-Type: application/json');
		http_response_code(401);
		echo json_encode(['status' => 'error', 'message' => 'Not authenticated']);
	} else {
		header('Location: auth.php');
	}
	exit;
}
if (!admin_can_manage_all_content()) {
	if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
		header('Content-Type: application/json');
		http_response_code(403);
		echo json_encode(['status' => 'error', 'message' => 'Not authorized']);
	} else {
		http_response_code(403);
		exit('Access denied.');
	}
	exit;
}
if (empty($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = isset($_SESSION['message']) ? $_SESSION['message'] : null;
$error   = isset($_SESSION['error'])   ? $_SESSION['error']   : null;
unset($_SESSION['message'], $_SESSION['error']);

session_write_close();

set_time_limit(120);
ini_set('memory_limit', '256M');

require_once('image-optimization.php');
require_once(dirname(__DIR__) . '/core/data-functions.php');
require_once(dirname(__DIR__) . '/core/core-functions.php');

$appSettings = [];
if (($raw = file_get_contents(dirname(__DIR__) . '/config.json')) !== false) {
	$dec = json_decode($raw, true);
	if (is_array($dec)) $appSettings = $dec;
}
$maxWidth       = (int)($appSettings['max_width']        ?? 1920);
$maxHeight      = (int)($appSettings['max_height']       ?? 1080);
$quality        = (int)($appSettings['image_quality']    ?? 85);
$webpConversion = (bool)($appSettings['convert_to_webp'] ?? true);
$thumbWidth     = max(50, min(1000, (int)($appSettings['thumb_width']  ?? 300)));
$thumbHeight    = max(50, min(1000, (int)($appSettings['thumb_height'] ?? 300)));
$webpSupported  = function_exists('imagewebp');
if (!$webpSupported) $webpConversion = false;

$imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$baseDirAbs = realpath(__DIR__ . '/../files');

if (isset($_GET['scan'])) {
	header('Content-Type: application/json');

	if ($baseDirAbs === false) {
		echo json_encode(['status' => 'error', 'message' => __t('batch_files_dir_missing')]);
		exit;
	}

	$dir = $_GET['directory'] ?? '';

	if (strpos($dir, '..') !== false) {
		echo json_encode(['status' => 'error', 'message' => __t('batch_invalid_path')]);
		exit;
	}

	if ($dir === '') {
		$scanPath = $baseDirAbs;
	} else {
		$scanPath = $baseDirAbs . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $dir), DIRECTORY_SEPARATOR);
	}

	$realScan = realpath($scanPath);

	if ($realScan === false || !is_dir($realScan)) {
		echo json_encode(['status' => 'error', 'message' => __t('batch_dir_not_found')]);
		exit;
	}

	if ($realScan !== $baseDirAbs && strpos($realScan, $baseDirAbs . DIRECTORY_SEPARATOR) !== 0) {
		echo json_encode(['status' => 'error', 'message' => __t('batch_access_denied')]);
		exit;
	}

	$files = [];
	scanImageFiles($realScan, $files);

	echo json_encode(['status' => 'ok', 'files' => $files, 'count' => count($files)], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
	header('Content-Type: application/json');
	$_csrfToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
	if (!is_string($_csrfToken) || !hash_equals($_SESSION['csrf_token'], $_csrfToken)) {
		http_response_code(403);
		echo json_encode(['status' => 'error', 'message' => __t('auth_csrf_error')]);
		exit;
	}
	$cfg = [];
	if (($raw = file_get_contents(dirname(__DIR__) . '/config.json')) !== false) {
		$dec = json_decode($raw, true);
		if (is_array($dec)) $cfg = $dec;
	}
	$cfg['max_width']       = max(100, min(4000, (int)($_POST['max_width'] ?? 1920)));
	$cfg['max_height']      = max(100, min(4000, (int)($_POST['max_height'] ?? 1080)));
	$cfg['image_quality']   = max(1, min(100, (int)($_POST['image_quality'] ?? 85)));
	$cfg['convert_to_webp'] = !empty($_POST['convert_to_webp']);
	$cfg['thumb_width']     = max(50, min(1000, (int)($_POST['thumb_width'] ?? 300)));
	$cfg['thumb_height']    = max(50, min(1000, (int)($_POST['thumb_height'] ?? 300)));
	if (!sl_admin_save_config($cfg)) {
		echo json_encode(['status' => 'error', 'message' => __t('batch_settings_save_failed')]);
		exit;
	}
	echo json_encode([
		'status'          => 'ok',
		'max_width'       => $cfg['max_width'],
		'max_height'      => $cfg['max_height'],
		'image_quality'   => $cfg['image_quality'],
		'convert_to_webp' => $cfg['convert_to_webp'],
		'thumb_width'     => $cfg['thumb_width'],
		'thumb_height'    => $cfg['thumb_height'],
	]);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_one'])) {
	ignore_user_abort(true);
	header('Content-Type: application/json');
	$_csrfToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
	if (!is_string($_csrfToken) || !hash_equals($_SESSION['csrf_token'], $_csrfToken)) {
		http_response_code(403);
		echo json_encode(['status' => 'error', 'message' => __t('auth_csrf_error')]);
		exit;
	}
	echo json_encode(processOneFile($_POST['file_path'] ?? '', !empty($_POST['thumbs_only'])), JSON_UNESCAPED_UNICODE);
	exit;
}

function scanImageFiles($dir, array &$files) {
	global $imageExtensions;
	if (!is_dir($dir)) return;
	$items = scandir($dir);
	if ($items === false) return;
	foreach ($items as $item) {
		if ($item === '.' || $item === '..') continue;
		$path = $dir . DIRECTORY_SEPARATOR . $item;
		if (is_dir($path)) {
			if ($item !== 'thumbs') scanImageFiles($path, $files);
		} elseif (is_file($path)) {
			$ext = strtolower(pathinfo($item, PATHINFO_EXTENSION));
			if (in_array($ext, $imageExtensions, true)
				&& strpos($item, 'thumb_')  !== 0
				&& strpos($item, 'backup_') !== 0) {
				$files[] = ['path' => $path, 'name' => $item];
			}
		}
	}
}

function regenerate_thumbnail_file($realFile) {
	global $thumbWidth, $thumbHeight, $quality;

	$file = basename($realFile);
	$info = @getimagesize($realFile);
	if ($info === false) {
		return ['status' => 'error', 'file' => $file, 'message' => __t('batch_thumb_failed')];
	}

	if ($info[0] <= $thumbWidth && $info[1] <= $thumbHeight) {
		return ['status' => 'ok', 'file' => $file, 'original_size' => 0, 'optimized_size' => 0, 'thumb' => false];
	}

	$image = null;
	switch ($info[2]) {
		case IMAGETYPE_JPEG: $image = @imagecreatefromjpeg($realFile); break;
		case IMAGETYPE_PNG:  $image = @imagecreatefrompng($realFile);  break;
		case IMAGETYPE_GIF:  $image = @imagecreatefromgif($realFile);  break;
		case IMAGETYPE_WEBP:
			if (function_exists('imagecreatefromwebp')) $image = @imagecreatefromwebp($realFile);
			break;
	}
	if (!$image) {
		return ['status' => 'error', 'file' => $file, 'message' => __t('batch_thumb_failed')];
	}

	$thumbsDir = ensureThumbnailsDir(dirname($realFile));
	if (!$thumbsDir) {
		imagedestroy($image);
		return ['status' => 'error', 'file' => $file, 'message' => __t('batch_thumb_failed')];
	}

	$target = $thumbsDir . '/thumb_' . $file;
	$tmp    = $thumbsDir . '/tmp_' . $file;
	$ok     = createThumbnail($image, $tmp, $thumbWidth, $thumbHeight, $info[2], $quality, false);
	imagedestroy($image);

	if (!$ok || !@rename($tmp, $target)) {
		if (file_exists($tmp)) @unlink($tmp);
		return ['status' => 'error', 'file' => $file, 'message' => __t('batch_thumb_failed')];
	}

	return ['status' => 'ok', 'file' => $file, 'original_size' => 0, 'optimized_size' => 0, 'thumb' => true];
}

function processOneFile($filePath, $thumbsOnly = false) {
	global $maxWidth, $maxHeight, $quality, $webpConversion, $webpSupported, $baseDirAbs;

	if (empty($filePath)) {
		return ['status' => 'error', 'file' => '', 'message' => __t('batch_empty_path')];
	}

	$realFile = realpath($filePath);
	if ($realFile === false || !is_file($realFile)) {
		return ['status' => 'error', 'file' => basename($filePath), 'message' => __t('batch_file_not_found_error')];
	}

	if (strpos($realFile, $baseDirAbs . DIRECTORY_SEPARATOR) !== 0) {
		return ['status' => 'error', 'file' => basename($filePath), 'message' => __t('batch_access_denied')];
	}

	if ($thumbsOnly) {
		return regenerate_thumbnail_file($realFile);
	}

	$dir          = dirname($realFile);
	$file         = basename($realFile);
	$extension    = strtolower(pathinfo($file, PATHINFO_EXTENSION));
	$originalSize = filesize($realFile);
	$backupPath   = $dir . DIRECTORY_SEPARATOR . 'backup_' . $file;
	$doWebP       = $webpConversion && $webpSupported && $extension !== 'webp';
	$webpFile     = $doWebP
		? $dir . DIRECTORY_SEPARATOR . pathinfo($file, PATHINFO_FILENAME) . '.webp'
		: '';

	if (!copy($realFile, $backupPath)) {
		return ['status' => 'error', 'file' => $file, 'message' => __t('batch_backup_failed')];
	}

	$result = optimizeImage(
		$backupPath,   // source = backup
		$realFile,     // destination = fichier original (sera remplacé)
		$maxWidth, $maxHeight, $quality,
		false, '', 0, 0,
		true,          // deleteOriginal → supprime $backupPath après succès
		$webpConversion
	);

	if ($result) {
		$optimizedSize = 0;
		if ($doWebP && file_exists($webpFile)) {
			// Conversion WebP réussie : le fichier original (JPEG/PNG) peut être supprimé
			$optimizedSize = filesize($webpFile);
			if (file_exists($realFile)) @unlink($realFile);

			$oldRelPath = 'files/' . ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($realFile, strlen($baseDirAbs))), '/');
			$newRelPath = 'files/' . ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($webpFile, strlen($baseDirAbs))), '/');
			sl_admin_relink_image_path($oldRelPath, $newRelPath);
		} elseif (file_exists($realFile)) {
			$optimizedSize = filesize($realFile);
		}
		// Le backup est supprimé par optimizeImage (deleteOriginal=true) mais on double-vérifie
		if (file_exists($backupPath)) @unlink($backupPath);

		return [
			'status'         => 'ok',
			'file'           => $file,
			'original_size'  => $originalSize,
			'optimized_size' => $optimizedSize,
			'webp'           => $doWebP,
		];
	} else {
		// Optimisation échouée → restaure l'original
		if (file_exists($backupPath)) {
			copy($backupPath, $realFile);
			@unlink($backupPath);
		}
		return ['status' => 'error', 'file' => $file, 'message' => __t('batch_optimize_failed')];
	}
}

function listDirectories($dir, $rel = '') {
	$dirs  = [];
	$items = scandir($dir);
	if ($items === false) return $dirs;
	foreach ($items as $item) {
		if ($item === '.' || $item === '..') continue;
		$path = $dir . DIRECTORY_SEPARATOR . $item;
		if (is_dir($path)) {
			$relPath = $rel !== '' ? $rel . '/' . $item : $item;
			$dirs[]  = $relPath;
			$dirs    = array_merge($dirs, listDirectories($path, $relPath));
		}
	}
	return $dirs;
}

$availableDirs = ($baseDirAbs !== false)
	? array_merge([''], listDirectories($baseDirAbs))
	: [''];
$pageTitle = __t('image_optimizer');
$extraHead = '<style>#processing-warning{display:none;background-color:var(--warning-soft);color:var(--warning-text);border:1px solid var(--warning);border-left:4px solid var(--warning);padding:12px 20px;border-radius:var(--radius-sm);margin-bottom:20px;font-size:1.1em;}'
	. '.opt-intro{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-md);padding:20px;margin-bottom:20px;}'
	. '.opt-intro p{margin:0 0 6px;}.opt-intro p:last-child{margin:0;}'
	. '.opt-settings{background:var(--surface);border:1px solid var(--border);border-left:4px solid var(--primary);border-radius:var(--radius-md);padding:20px;margin-bottom:24px;}'
	. '.opt-settings-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:4px;}'
	. '.opt-settings-head h3{margin:0;}'
	. '.opt-settings-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:16px;margin:16px 0;}'
	. '.opt-settings-grid .form-group{margin:0;}'
	. '.opt-settings-grid input[type=number]{width:100%;}'
	. '.opt-range{display:flex;align-items:center;gap:10px;}'
	. '.opt-range input[type=range]{flex:1;min-width:0;padding:0;}'
	. '#opt-quality-value{color:var(--primary);font-size:1.2em;font-weight:500;padding:3px 6px;border:1px solid var(--border);border-radius:var(--radius-sm);min-width:2.6em;text-align:center;}'
	. '.opt-settings-foot{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:4px;}'
	. '#opt-settings-status{font-size:.9em;color:var(--text-muted);}'
	. '#opt-settings-status.ok{color:var(--success-text,var(--primary));}'
	. '#opt-settings-status.err{color:var(--danger-text,var(--danger));}</style>';

ob_start();
?>

	<div id="processing-warning">
		⚠️ <span id="processing-warning-text"><?php _e('batch_do_not_close'); ?></span>
	</div>

	<div class="opt-intro">
		<p><?php _e('batch_description'); ?></p>
	</div>

	<div class="opt-settings" id="opt-settings">
		<div class="opt-settings-head">
			<h3><?php _e('batch_settings_title'); ?></h3>
			<a href="index.php?action=settings&tab=images" class="btn btn-outline btn-sm"><?php _e('settings'); ?></a>
		</div>
		<p class="help-text"><?php _e('batch_settings_hint'); ?></p>
		<?php if (!$webpSupported && !empty($appSettings['convert_to_webp'])): ?>
			<p class="message error"><?php _e('batch_webp_not_supported'); ?></p>
		<?php endif; ?>
		<div class="opt-settings-grid">
			<div class="form-group">
				<label for="opt-max-width"><?php _e('max_width'); ?></label>
				<input type="number" id="opt-max-width" value="<?php echo (int)$maxWidth; ?>" min="100" max="4000">
			</div>
			<div class="form-group">
				<label for="opt-max-height"><?php _e('max_height'); ?></label>
				<input type="number" id="opt-max-height" value="<?php echo (int)$maxHeight; ?>" min="100" max="4000">
			</div>
			<div class="form-group">
				<label for="opt-quality"><?php _e('image_quality'); ?></label>
				<div class="opt-range">
					<input type="range" id="opt-quality" value="<?php echo (int)$quality; ?>" min="1" max="100">
					<span id="opt-quality-value"><?php echo (int)$quality; ?></span>
				</div>
			</div>
			<div class="form-group">
				<label for="opt-thumb-width"><?php _e('thumb_width'); ?></label>
				<input type="number" id="opt-thumb-width" value="<?php echo (int)$thumbWidth; ?>" min="50" max="1000">
			</div>
			<div class="form-group">
				<label for="opt-thumb-height"><?php _e('thumb_height'); ?></label>
				<input type="number" id="opt-thumb-height" value="<?php echo (int)$thumbHeight; ?>" min="50" max="1000">
			</div>
		</div>
		<label class="checkbox-label">
			<input type="checkbox" id="opt-webp" <?php echo ($appSettings['convert_to_webp'] ?? true) ? 'checked' : ''; ?>>
			<?php _e('convert_to_webp'); ?>
		</label>
		<div class="opt-settings-foot">
			<button type="button" id="opt-settings-save" class="btn btn-outline"><?php _e('batch_settings_save'); ?></button>
			<span id="opt-settings-status" role="status"></span>
		</div>
	</div>

	<form id="optimize-form" method="post" action="">
		<div class="form-group">
			<label for="directory"><?php _e('batch_select_directory'); ?></label>
			<select id="directory" name="directory" required>
				<?php foreach ($availableDirs as $d): ?>
					<option value="<?php echo hsc($d); ?>">
						<?php echo $d !== '' ? hsc($d) : '/ (' . __t('batch_root_directory') . ')'; ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="form-group">
			<label class="checkbox-label">
				<input type="checkbox" id="thumbs-only" name="thumbs_only" value="1">
				<?php _e('batch_thumbs_only_label'); ?>
			</label>
			<p class="help-text"><?php _e('batch_thumbs_only_help'); ?> (<span id="opt-thumb-size-hint"><?php echo $thumbWidth . 'x' . $thumbHeight; ?></span>)</p>
		</div>
		<div class="form-group">
			<button type="submit" name="optimize" id="start-optimization" class="btn btn-primary">
				<?php _e('batch_start_btn'); ?>
			</button>
		</div>
	</form>
	<div class="progress-container" id="progress-container" style="display:none;">
		<h3 id="progress-heading"><?php _e('batch_progress_heading'); ?></h3>
		<div class="progress-bar">
			<div class="progress-fill" id="progress-fill" style="width:0%"></div>
		</div>
		<div class="current-status" id="current-status"><?php _e('batch_starting'); ?></div>
	</div>
	<div class="progress-container" id="optimization-results" style="display:none;">
		<h3 id="results-heading"><?php _e('batch_results_heading'); ?></h3>
		<div class="stats-grid">
			<div class="stat-card">
				<h4><?php _e('batch_stat_processed'); ?></h4>
				<div class="stat-value" id="stat-processed">0</div>
			</div>
			<div class="stat-card">
				<h4><?php _e('batch_stat_errors'); ?></h4>
				<div class="stat-value" id="stat-errors">0</div>
			</div>
			<div class="stat-card batch-size-stat">
				<h4><?php _e('batch_stat_space_saved'); ?></h4>
				<div class="stat-value" id="stat-saved">0 B</div>
			</div>
			<div class="stat-card batch-size-stat">
				<h4><?php _e('batch_stat_reduction'); ?></h4>
				<div class="stat-value" id="stat-reduction">0%</div>
			</div>
			<div class="stat-card batch-size-stat">
				<h4><?php _e('batch_stat_original_size'); ?></h4>
				<div class="stat-value" id="stat-original">0 B</div>
			</div>
			<div class="stat-card batch-size-stat">
				<h4><?php _e('batch_stat_optimized_size'); ?></h4>
				<div class="stat-value" id="stat-optimized">0 B</div>
			</div>
			<?php if ($webpConversion && $webpSupported): ?>
			<div class="stat-card batch-size-stat">
				<h4><?php _e('batch_stat_webp'); ?></h4>
				<div class="stat-value" id="stat-webp">0</div>
			</div>
			<?php endif; ?>
		</div>
	</div>
<?php
$pageContent = ob_get_clean();

$extraFooterScripts = '<script src="assets/js/batch-optimize.js?v=' . @filemtime(__DIR__ . '/assets/js/batch-optimize.js') . '"></script>';

require_once 'includes/layout.php';