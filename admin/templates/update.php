<?php
if (!defined('INCLUDED')) {
	header('HTTP/1.1 403 Forbidden');
	exit('Direct access to this file is not allowed');
}

require_once dirname(__DIR__) . '/includes/backup-functions.php';
require_once dirname(__DIR__) . '/includes/update-progress.php';

$root      = dirname(dirname(__DIR__));
$_upd_info = admin_check_for_update();

$_skipPrefixes = ['__MACOSX/', 'data/', 'files/', 'bckps/', 'cache/', 'private/', 'admin/cache/', 'theme/default/'];
$_skipFiles    = ['.DS_Store', 'config.json', 'install.lock', 'install.php'];

if (!function_exists('_upd_sweep_orphans')) {
	function _upd_sweep_orphans(string $bckpsDir): void
	{
		if (!is_dir($bckpsDir)) return;
		foreach (glob($bckpsDir . '/tmp-update-*', GLOB_ONLYDIR) ?: [] as $orphan) {
			_backup_clear_dir($orphan, false);
			@rmdir($orphan);
		}
	}
}
_upd_sweep_orphans($root . '/bckps');

if (!function_exists('_upd_detect_prefix')) {
	function _upd_detect_prefix(ZipArchive $zip): string
	{
		if ($zip->numFiles === 0) return '';
		$first = $zip->getNameIndex(0);
		$slash = strpos($first, '/');
		if ($slash === false) return '';
		$candidate = substr($first, 0, $slash + 1);
		for ($i = 1; $i < $zip->numFiles; $i++) {
			if (strpos($zip->getNameIndex($i), $candidate) !== 0) return '';
		}
		return $candidate;
	}
}

if (!function_exists('_upd_should_skip')) {
	function _upd_should_skip(string $entryName, array $skipPrefixes, array $skipFiles): bool
	{
		foreach ($skipPrefixes as $prefix) {
			if (strpos($entryName, $prefix) === 0) return true;
		}
		return in_array($entryName, $skipFiles, true);
	}
}

// ── Apply update ──────────────────────────────────────────────────────────────
if (isset($_POST['apply_update'])) {

	admin_csrf_check();
	upd_progress_begin();

	if (!class_exists('ZipArchive')) {
		$_SESSION['error'] = __t('update_failed_no_ziparchive');
		header('Location: index.php?action=update');
		exit;
	}

	if (empty($_upd_info['download_url']) || strtolower(substr($_upd_info['download_url'], -4)) !== '.zip') {
		$_SESSION['error'] = __t('update_no_zip');
		header('Location: index.php?action=update');
		exit;
	}

	$downloadUrl = $_upd_info['download_url'];
	$bckpsDir    = $root . '/bckps';
	if (!is_dir($bckpsDir)) mkdir($bckpsDir, 0755, true);
	$releaseZip  = $bckpsDir . '/update-download-' . date('Y-m-d-His') . '.zip';

	// ── Download ───────────────────────────────────────────────────────────────
	$downloaded = false;
	if (function_exists('curl_init')) {
		$ch = curl_init($downloadUrl);
		$fh = fopen($releaseZip, 'wb');
		curl_setopt_array($ch, [
			CURLOPT_FILE           => $fh,
			CURLOPT_TIMEOUT        => 120,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_USERAGENT      => 'SynaptikCMS-Updater/1.0',
		] + upd_progress_curl_callback(2, 55));
		curl_exec($ch);
		$curlErr = curl_errno($ch);
		curl_close($ch);
		fclose($fh);
		$downloaded = ($curlErr === 0 && file_exists($releaseZip) && filesize($releaseZip) > 0);
	}

	if (!$downloaded && ini_get('allow_url_fopen')) {
		$ctx        = stream_context_create(['http' => ['timeout' => 120]]);
		$data       = @file_get_contents($downloadUrl, false, $ctx);
		$downloaded = ($data !== false && file_put_contents($releaseZip, $data) !== false);
		unset($data);
	}

	if (!$downloaded) {
		@unlink($releaseZip);
		$_SESSION['error'] = __t('update_failed_download');
		header('Location: index.php?action=update');
		exit;
	}

	upd_progress_set(57, 'validate');
	// ── Validate ───────────────────────────────────────────────────────────────
	$zip = new ZipArchive();
	if ($zip->open($releaseZip) !== true) {
		@unlink($releaseZip);
		$_SESSION['error'] = __t('update_failed_invalid');
		header('Location: index.php?action=update');
		exit;
	}

	$_zipPrefix     = _upd_detect_prefix($zip);
	$hasVersionJson = ($zip->locateName($_zipPrefix . 'version.json') !== false);
	$hasCoreFile    = ($zip->locateName($_zipPrefix . 'index.php') !== false
	                || $zip->locateName($_zipPrefix . 'functions.php') !== false);

	if (!$hasVersionJson || !$hasCoreFile) {
		$zip->close();
		@unlink($releaseZip);
		$_SESSION['error'] = __t('update_failed_invalid');
		header('Location: index.php?action=update');
		exit;
	}
	$zip->close();

	upd_progress_set(62, 'backup');
	$safetyZip = $bckpsDir . '/pre-update-backup-' . date('Y-m-d-His') . '.zip';
	if (!_backup_build_zip($root, $safetyZip)) {
		@unlink($releaseZip);
		$_SESSION['error'] = __t('update_failed_safety');
		header('Location: index.php?action=update');
		exit;
	}

	upd_progress_set(72, 'backup');
	$coreSafetyZip = $bckpsDir . '/pre-update-core-backup-' . date('Y-m-d-His') . '.zip';
	if (!_backup_build_core_zip($root, $coreSafetyZip, basename(dirname(__DIR__)))) {
		@unlink($releaseZip);
		@unlink($safetyZip);
		$_SESSION['error'] = __t('update_failed_safety');
		header('Location: index.php?action=update');
		exit;
	}

	upd_progress_set(80, 'extract');
	// ── Extract ────────────────────────────────────────────────────────────────
	$tmpDir = $bckpsDir . '/tmp-update-' . uniqid();
	if (!mkdir($tmpDir, 0755, true)) {
		@unlink($releaseZip);
		$_SESSION['error'] = __t('update_failed_extract');
		header('Location: index.php?action=update');
		exit;
	}

	register_shutdown_function(function () use ($tmpDir) {
		if (is_dir($tmpDir)) {
			_backup_clear_dir($tmpDir, false);
			@rmdir($tmpDir);
		}
	});

	$zip = new ZipArchive();
	$zip->open($releaseZip);
	$_extractPrefix = _upd_detect_prefix($zip);
	if (!$zip->extractTo($tmpDir)) {
		$zip->close();
		@unlink($releaseZip);
		_backup_clear_dir($tmpDir, false);
		@rmdir($tmpDir);
		$_SESSION['error'] = __t('update_failed_extract');
		header('Location: index.php?action=update');
		exit;
	}
	$zip->close();
	@unlink($releaseZip);

	upd_progress_set(88, 'install');
	$_adminFolderName = basename(dirname(__DIR__)); // e.g. 'adminy'

	$ok          = true;
	$failedFiles = [];
	$dirIter     = new RecursiveDirectoryIterator($tmpDir, RecursiveDirectoryIterator::SKIP_DOTS);
	$items   = new RecursiveIteratorIterator($dirIter, RecursiveIteratorIterator::SELF_FIRST);
	foreach ($items as $item) {
		$rel = str_replace('\\', '/', $items->getSubPathname());

		// Strip common root prefix if ZIP is wrapped in a subfolder
		if ($_extractPrefix !== '' && strpos($rel, $_extractPrefix) === 0) {
			$rel = substr($rel, strlen($_extractPrefix));
		}
		if ($rel === '') continue;

		// Skip list uses original ZIP names ('admin/...') — check BEFORE remapping
		if (_upd_should_skip($rel, $_skipPrefixes, $_skipFiles)) continue;

		// Remap 'admin/' to the actual admin folder name
		if ($_adminFolderName !== 'admin') {
			if ($rel === 'admin') {
				$rel = $_adminFolderName;
			} elseif (strpos($rel, 'admin/') === 0) {
				$rel = $_adminFolderName . '/' . substr($rel, strlen('admin/'));
			}
		}

		$dest = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
		if ($item->isDir()) {
			if (!is_dir($dest)) mkdir($dest, 0755, true);
		} else {
			$destDir = dirname($dest);
			if (!is_dir($destDir)) mkdir($destDir, 0755, true);
			if (!copy($item->getRealPath(), $dest)) {
				$ok            = false;
				$failedFiles[] = $rel;
			}
		}
	}

	// ── Cleanup ────────────────────────────────────────────────────────────────
	_backup_clear_dir($tmpDir, false);
	@rmdir($tmpDir);

	$updateCacheFile = dirname(__DIR__) . '/cache/update-check.json';
	if (file_exists($updateCacheFile)) @unlink($updateCacheFile);
	if (function_exists('sl_clear_all_cache')) sl_clear_all_cache();

	if ($ok) {
		require_once dirname(__DIR__) . '/includes/htaccess-manager.php';
		$_customRules = sl_htaccess_load_custom();
		if ($_customRules !== '') {
			$_reapply = sl_htaccess_apply($_customRules);
			if (empty($_reapply['ok'])) {
				$_SESSION['error'] = __t('htaccess_reapply_failed');
			}
		}
		$_SESSION['message'] = __t('update_success');
		header('Location: index.php');
	} else {
		$_shown = array_slice($failedFiles, 0, 10);
		$_list  = implode(', ', $_shown);
		if (count($failedFiles) > count($_shown)) {
			$_list .= sprintf(__t('update_failed_files_more', ' and %d more'), count($failedFiles) - count($_shown));
		}
		$_SESSION['error'] = __t('update_failed_apply') . ' ' . sprintf(__t('update_failed_files_list', 'Failed files: %s'), $_list);
		header('Location: index.php?action=update');
	}
	exit;
}

// ── Page display ──────────────────────────────────────────────────────────────
$_canAutoUpdate = !empty($_upd_info['download_url'])
	&& strtolower(substr($_upd_info['download_url'], -4)) === '.zip'
	&& class_exists('ZipArchive');

$_localVersion = '';
$_vPath        = $root . '/version.json';
if (file_exists($_vPath)) {
	$_vData        = json_decode(file_get_contents($_vPath), true);
	$_localVersion = $_vData['version'] ?? '';
}
?>

	<?php if (empty($_upd_info)): ?>
		<div class="site-settings-section">
			<p class="help-text"><?php _e('update_up_to_date'); ?></p>
		</div>

	<?php else: ?>
		<div class="site-settings-section">
			<h3><?php _e('update_available'); ?> — <?php echo hsc($_upd_info['version']); ?></h3>
			<div class="form-group">
				<div style="display:grid;gap:10px;max-width:520px;margin-bottom:20px;">
					<div style="display:flex;gap:12px;">
						<span style="color:var(--text-muted);min-width:140px;"><?php _e('update_current_version'); ?></span>
						<strong><?php echo hsc($_localVersion); ?></strong>
					</div>
					<div style="display:flex;gap:12px;">
						<span style="color:var(--text-muted);min-width:140px;"><?php _e('update_available_version'); ?></span>
						<strong style="color:var(--primary);"><?php echo hsc($_upd_info['version']); ?></strong>
					</div>
					<?php if (!empty($_upd_info['released'])): ?>
					<div style="display:flex;gap:12px;">
						<span style="color:var(--text-muted);min-width:140px;"><?php _e('update_release_date'); ?></span>
						<span><?php echo hsc($_upd_info['released']); ?></span>
					</div>
					<?php endif; ?>
					<?php if (!empty($_upd_info['notes'])): ?>
					<div style="display:flex;gap:12px;">
						<span style="color:var(--text-muted);min-width:140px;"><?php _e('update_release_notes'); ?></span>
						<span><?php echo hsc($_upd_info['notes']); ?></span>
					</div>
					<?php endif; ?>
					<?php if (!empty($_upd_info['changelog_url'])): ?>
					<div style="display:flex;gap:12px;">
						<span style="min-width:140px;"></span>
						<a href="<?php echo hsc($_upd_info['changelog_url']); ?>" target="_blank" rel="noopener"><?php _e('update_changelog_link'); ?> →</a>
					</div>
					<?php endif; ?>
				</div>

				<?php if ($_canAutoUpdate): ?>
					<div class="message warning" style="margin-bottom:16px;"><?php _e('update_warning'); ?></div>
					<form method="POST" action="index.php?action=update" id="update-form">
						<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
						<button type="button" class="btn btn-primary" id="confirm-update-btn">
							<?php echo admin_icon('arrow-up', 'style="margin-right:5px;vertical-align:-1px"', 13); ?><?php _e('update_apply_btn'); ?>
						</button>
					</form>
				<?php else: ?>
					<div class="message warning"><?php _e('update_no_zip'); ?>
						<?php if (!empty($_upd_info['download_url'])): ?>
							<br><a href="<?php echo hsc($_upd_info['download_url']); ?>" target="_blank" rel="noopener" style="margin-top:6px;display:inline-block;"><?php _e('download'); ?> →</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>

	<script src="assets/js/update.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/update.js'); ?>"></script>