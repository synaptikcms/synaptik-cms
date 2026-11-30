<?php
if (!defined('INCLUDED')) {
	header('HTTP/1.1 403 Forbidden');
	exit('Direct access to this file is not allowed');
}

require_once dirname(__DIR__) . '/includes/backup-functions.php';
if (isset($_POST['delete_backup'])) {
	admin_csrf_check();
	$root      = dirname(dirname(__DIR__));
	$backupDir = realpath($root . '/bckps');
	$filepath  = $backupDir ? realpath($backupDir . DIRECTORY_SEPARATOR . basename($_POST['backup_file'] ?? '')) : false;

	if ($filepath && strpos($filepath, $backupDir) === 0 && is_file($filepath)) {
		unlink($filepath);
		$_SESSION['message'] = __t('backup_deleted');
	} else {
		$_SESSION['error'] = __t('backup_not_found');
	}
	header('Location: index.php?action=backup');
	exit;
}

// ── Download full ZIP backup ───────────────────────────────────────────────────
if (isset($_POST['create_full_zip_backup'])) {
	admin_csrf_check();
	if (!class_exists('ZipArchive')) {
		$_SESSION['error'] = __t('backup_zip_unavailable');
		header('Location: index.php?action=backup');
		exit;
	}

	$root      = dirname(dirname(__DIR__));
	$siteSlug  = str_replace('-', '', sanitizeSlug(admin_load_config()['site_title'] ?? ''));
	if ($siteSlug === '') $siteSlug = 'site';
	$filename  = $siteSlug . '-snk-fullbkp-' . date('Y-m-d-His') . '.zip';
	$zipPath   = $root . '/bckps/' . $filename;

	if (!is_dir($root . '/bckps')) mkdir($root . '/bckps', 0755, true);

	$createParts = _backup_parts_clean($_POST['backup_parts'] ?? []);
	if ($createParts !== [] && !admin_is_admin()) {
		$_SESSION['error'] = __t('restore_admin_only');
		header('Location: index.php?action=backup');
		exit;
	}

	if (!_backup_build_zip($root, $zipPath, $createParts)) {
		$_SESSION['error'] = __t('backup_zip_open_failed');
		header('Location: index.php?action=backup');
		exit;
	}

	$filesize = filesize($zipPath);
	header('Content-Type: application/zip');
	header('Content-Disposition: attachment; filename="' . $filename . '"');
	header('Content-Length: ' . $filesize);
	header('Cache-Control: no-cache, no-store, must-revalidate');
	header('Pragma: no-cache');
	header('Expires: 0');
	if (ob_get_level()) ob_end_clean();
	readfile($zipPath);
	@unlink($zipPath);
	exit;
}

// ── Restore from ZIP backup ────────────────────────────────────────────────────
if (isset($_POST['restore_zip_backup']) && isset($_FILES['backup_zip_file'])) {

	admin_csrf_check();
	$root = dirname(dirname(__DIR__));

	$restoreParts = _backup_parts_clean($_POST['restore_parts'] ?? []);
	if ($restoreParts !== []) {
		if (!admin_is_admin()) {
			$_SESSION['error'] = __t('restore_admin_only');
			header('Location: index.php?action=backup');
			exit;
		}
		if (empty($_POST['restore_own_backup'])) {
			$_SESSION['error'] = __t('restore_own_required');
			header('Location: index.php?action=backup');
			exit;
		}
	}

	// ── Upload validation ──────────────────────────────────────────────────────
	$uploadErr = $_FILES['backup_zip_file']['error'] ?? UPLOAD_ERR_NO_FILE;
	if ($uploadErr !== UPLOAD_ERR_OK) {
		$uploadErrMap = [
			UPLOAD_ERR_INI_SIZE   => __t('upload_err_ini_size'),
			UPLOAD_ERR_FORM_SIZE  => __t('upload_err_form_size'),
			UPLOAD_ERR_PARTIAL    => __t('upload_err_partial'),
			UPLOAD_ERR_NO_FILE    => __t('upload_err_no_file'),
			UPLOAD_ERR_NO_TMP_DIR => __t('upload_err_no_tmp'),
			UPLOAD_ERR_CANT_WRITE => __t('upload_err_cant_write'),
			UPLOAD_ERR_EXTENSION  => __t('upload_err_extension'),
		];
		$_SESSION['error'] = __t('restore_zip_upload_error') . ': ' . ($uploadErrMap[$uploadErr] ?? __t('upload_err_unknown'));
		header('Location: index.php?action=backup');
		exit;
	}

	if (!class_exists('ZipArchive')) {
		$_SESSION['error'] = __t('backup_zip_unavailable');
		header('Location: index.php?action=backup');
		exit;
	}

	$uploadedName = $_FILES['backup_zip_file']['name'];
	if (strtolower(pathinfo($uploadedName, PATHINFO_EXTENSION)) !== 'zip') {
		$_SESSION['error'] = __t('restore_zip_invalid_type');
		header('Location: index.php?action=backup');
		exit;
	}

	require_once dirname(__DIR__) . '/includes/zip-validation.php';

	// ── Open and validate ZIP structure ───────────────────────────────────────
	$zip = new ZipArchive();
	if ($zip->open($_FILES['backup_zip_file']['tmp_name']) !== true) {
		$_SESSION['error'] = __t('restore_zip_invalid');
		header('Location: index.php?action=backup');
		exit;
	}

	$preErr = _backup_zip_precheck($zip, $restoreParts !== []);
	if ($preErr !== null) {
		$zip->close();
		$_SESSION['error'] = __t($preErr);
		header('Location: index.php?action=backup');
		exit;
	}

	// Must contain config.json (or legacy settings.json) and at least one file under data/
	$hasSettings = ($zip->locateName('config.json') !== false) || ($zip->locateName('settings.json') !== false);
	$hasData     = false;
	for ($i = 0; $i < $zip->numFiles; $i++) {
		if (strpos($zip->getNameIndex($i), 'data/') === 0) { $hasData = true; break; }
	}

	if (!$hasSettings || !$hasData) {
		$zip->close();
		$_SESSION['error'] = __t('restore_zip_invalid');
		header('Location: index.php?action=backup');
		exit;
	}

	$bckpAllowedExt = ['json','jpg','jpeg','png','gif','webp','svg','ico','mp4','webm','pdf','txt','md','csv'];
	$bckpChildThemeExt = ['php', 'css', 'js', 'woff', 'woff2', 'ttf', 'otf', 'eot'];
	$valResult = zip_validate_entries(
		$zip,
		$bckpAllowedExt,
		['data/', 'files/', 'private/', 'plugins/', '.htaccess'],
		[
			'theme/'   => array_values(array_unique(array_merge($bckpChildThemeExt, _backup_ext_list('themes')))),
			'plugins/' => _backup_ext_list('plugins'),
			'private/' => _backup_ext_list('private'),
		]
	);
	if (!$valResult['ok']) {
		$zip->close();
		$_SESSION['error'] = $valResult['error'];
		header('Location: index.php?action=backup');
		exit;
	}

	// ── Safety backup of current state ────────────────────────────────────────
	$bckpsDir      = $root . '/bckps';
	if (!is_dir($bckpsDir)) mkdir($bckpsDir, 0755, true);
	$safetyZipPath = $bckpsDir . '/pre-restore-backup-' . date('Y-m-d-His') . '.zip';

	if (!_backup_build_zip($root, $safetyZipPath, $restoreParts)) {
		$zip->close();
		$_SESSION['error'] = __t('restore_zip_safety_failed');
		header('Location: index.php?action=backup');
		exit;
	}

	// ── Extract to temp directory ─────────────────────────────────────────────
	$tmpDir = $bckpsDir . '/tmp-restore-' . uniqid();
	if (!mkdir($tmpDir, 0755, true)) {
		$zip->close();
		$_SESSION['error'] = __t('restore_zip_extract_failed');
		header('Location: index.php?action=backup');
		exit;
	}

	register_shutdown_function(function () use ($tmpDir) {
		if (is_dir($tmpDir)) {
			_backup_remove_dir($tmpDir);
		}
	});

	if (!$zip->extractTo($tmpDir, _backup_extract_list($zip, $restoreParts))) {
		$zip->close();
		_backup_remove_dir($tmpDir);
		$_SESSION['error'] = __t('restore_zip_extract_failed');
		header('Location: index.php?action=backup');
		exit;
	}
	$zip->close();
	$ok = true;

	$plan = _backup_stage_plan($tmpDir, $restoreParts);
	if (!$plan['ok']) {
		_backup_remove_dir($tmpDir);
		$_SESSION['error'] = sprintf(__t($plan['error']), preg_replace('/[^A-Za-z0-9 _.\-]/', '?', $plan['arg']));
		header('Location: index.php?action=backup');
		exit;
	}

	$tmpSettings = $tmpDir . '/config.json';
	if (!file_exists($tmpSettings)) {
		$tmpSettings = $tmpDir . '/settings.json';
	}
	if (file_exists($tmpSettings)) {
		$restoredConfig = json_decode((string) file_get_contents($tmpSettings), true);
		$ok = $ok && is_array($restoredConfig) && sl_admin_save_config($restoredConfig);
	}

	// /data/ — clear existing JSON content, then copy from ZIP
	_backup_clear_dir($root . '/data');
	$ok = $ok && _backup_copy_dir($tmpDir . '/data', $root . '/data');

	// /files/ — clear existing media, then copy from ZIP (only if ZIP contains files/)
	if (is_dir($tmpDir . '/files')) {
		_backup_clear_dir($root . '/files');
		$ok = $ok && _backup_copy_dir($tmpDir . '/files', $root . '/files');
	}

	if (is_dir($tmpDir . '/theme/child_theme')) {
		_backup_clear_dir($root . '/theme/child_theme');
		$ok = $ok && _backup_copy_dir($tmpDir . '/theme/child_theme', $root . '/theme/child_theme');
	}

	if (file_exists($tmpDir . '/.htaccess')) {
		$ok = $ok && (copy($tmpDir . '/.htaccess', $root . '/.htaccess') !== false);
	}

	$partsResult = ['ok' => true, 'themes' => 0, 'plugins' => 0, 'private' => false];
	if ($restoreParts !== []) {
		if (!function_exists('pl_load_registry')) require_once dirname(dirname(__DIR__)) . '/core/plugin-api.php';
		$partsResult = _backup_apply_parts($tmpDir, $root, $plan);
		$ok = $ok && $partsResult['ok'];
		if (function_exists('sl_clear_all_cache')) sl_clear_all_cache();
	}

	// ── Cleanup temp ──────────────────────────────────────────────────────────
	_backup_remove_dir($tmpDir);

	if ($ok) {
		$_SESSION['message'] = __t('restore_zip_success');
		if ($restoreParts !== []) {
			$_SESSION['message'] .= ' ' . sprintf(__t('restore_parts_summary'), $partsResult['themes'], $partsResult['plugins']);
			if ($partsResult['private']) $_SESSION['message'] .= ' ' . __t('restore_parts_private_done');
		}
		sl_admin_log_activity('backup_restored');
	} else {
		$_SESSION['error'] = __t('restore_zip_failed');
	}
	header('Location: index.php?action=backup');
	exit;
}
$_bckpsDir = dirname(dirname(__DIR__)) . '/bckps';
if (is_dir($_bckpsDir)) {
	foreach (scandir($_bckpsDir) as $_d) {
		if (strpos($_d, 'tmp-restore-') === 0 && is_dir($_bckpsDir . '/' . $_d)) {
			_backup_remove_dir($_bckpsDir . '/' . $_d);
		}
	}
}

$_backups  = [];
if (is_dir($_bckpsDir)) {
	foreach (scandir($_bckpsDir) as $_f) {
		$_ext = strtolower(pathinfo($_f, PATHINFO_EXTENSION));
		if ($_ext !== 'zip' && $_ext !== 'json') continue;
		if (strpos($_f, 'tmp-') === 0) continue;
		$_backups[] = [
			'name' => $_f,
			'size' => filesize($_bckpsDir . '/' . $_f),
			'date' => filemtime($_bckpsDir . '/' . $_f),
		];
	}
	usort($_backups, fn($a, $b) => $b['date'] - $a['date']);
}
?>

	<p><?php _e('backup_page_desc'); ?></p>

	<div class="backup-content">
		<div class="tab-content">
			<div class="site-settings-section">
				<h3><?php _e('backup_full_zip_title'); ?></h3>
				<div class="form-group">
					<p><?php _e('backup_full_zip_desc'); ?></p>
					<?php if (!class_exists('ZipArchive')): ?>
						<div class="message warning"><?php _e('backup_zip_unavailable'); ?></div>
					<?php else: ?>
						<form method="POST" action="index.php?action=backup" style="margin-top:16px;">
							<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
							<div class="form-group">
								<label><?php _e('backup_parts_label'); ?></label>
								<div><label class="checkbox-label"><input type="checkbox" checked disabled> <?php _e('backup_part_content'); ?></label></div>
								<div><label class="checkbox-label"><input type="checkbox" name="backup_parts[]" value="themes"> <?php _e('backup_part_themes'); ?></label></div>
								<div><label class="checkbox-label"><input type="checkbox" name="backup_parts[]" value="plugins"> <?php _e('backup_part_plugins'); ?></label></div>
								<div><label class="checkbox-label"><input type="checkbox" name="backup_parts[]" value="private" id="backup-part-private"> <?php _e('backup_part_private'); ?></label></div>
								<p class="help-text" id="backup-private-warning" style="display:none;color:var(--warning-text);"><?php _e('backup_part_private_warn'); ?></p>
							</div>
							<button type="submit" name="create_full_zip_backup" class="btn btn-primary">
								<?php echo admin_icon('download', 'style="margin-right:5px;vertical-align:-1px"', 13); ?><?php _e('backup_full_zip_btn'); ?>
							</button>
						</form>
						<p class="help-text" style="margin-top:10px;"><?php _e('backup_full_zip_help'); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="site-settings-section">
				<h3><?php _e('restore_zip_title'); ?></h3>
				<div class="form-group">
					<div class="blockquote warning"><strong><?php _e('warning'); ?> :</strong> <?php _e('restore_zip_warning'); ?></div>
					<?php if (!class_exists('ZipArchive')): ?>
						<div class="blockquote warning" style="margin-top:10px;"><?php _e('backup_zip_unavailable'); ?></div>
					<?php else: ?>
						<form method="POST" action="index.php?action=backup" enctype="multipart/form-data" id="restore-zip-form" style="margin-top:16px;">
							<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
							<div class="form-group">
								<label for="backup_zip_file"><?php _e('restore_zip_select'); ?> :</label>
								<input type="file" style="width:auto;" name="backup_zip_file" id="backup_zip_file" accept=".zip" required>
							</div>
							<div class="form-group">
								<label><?php _e('restore_parts_label'); ?></label>
								<div><label class="checkbox-label"><input type="checkbox" name="restore_parts[]" value="themes" class="restore-code-part"> <?php _e('restore_part_themes'); ?></label></div>
								<div><label class="checkbox-label"><input type="checkbox" name="restore_parts[]" value="plugins" class="restore-code-part"> <?php _e('restore_part_plugins'); ?></label></div>
								<div><label class="checkbox-label"><input type="checkbox" name="restore_parts[]" value="private" class="restore-code-part"> <?php _e('restore_part_private'); ?></label></div>
							</div>
							<div id="restore-code-warning" style="display:none;">
								<div class="blockquote warning"><?php _e('restore_code_warning'); ?></div>
								<div class="form-group" style="margin-top:10px;">
									<label class="checkbox-label"><input type="checkbox" name="restore_own_backup" value="1" id="restore-own-backup"> <?php _e('restore_own_backup'); ?></label>
								</div>
							</div>
							<button type="button" class="btn btn-warning" id="restore-zip-confirm-btn">
								<?php echo admin_icon('update', 'style="margin-right:5px;vertical-align:-1px"', 13); ?><?php _e('restore_zip_btn'); ?>
							</button>
						</form>
						<p class="help-text" style="margin-top:10px;"><?php _e('restore_zip_desc'); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="site-settings-section">
				<h3><?php _e('server_backups'); ?></h3>
				<div class="form-group">
					<p><?php _e('server_backups_desc'); ?></p>
					<?php if (empty($_backups)): ?>
						<p class="help-text" style="margin-top:12px;"><?php _e('no_backups'); ?></p>
					<?php else: ?>
						<table style="margin-top:16px;">
							<thead>
								<tr>
									<th><?php _e('filename'); ?></th>
									<th><?php _e('date_created'); ?></th>
									<th><?php _e('size'); ?></th>
									<th><?php _e('actions'); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($_backups as $_b): ?>
								<tr>
									<td style="font-family:monospace;font-size:.82em;"><?php echo hsc($_b['name']); ?></td>
									<td><?php echo date('Y-m-d H:i', $_b['date']); ?></td>
									<td><?php echo admin_format_file_size($_b['size']); ?></td>
									<td>
										<a href="backup-dl.php?file=<?php echo urlencode($_b['name']); ?>" class="table-btn view-btn">
											<?php echo admin_icon('download', '', 12); ?><?php _e('download'); ?>
										</a>
										<button type="button" class="table-btn delete-btn delete-backup-btn" data-backup-name="<?php echo hsc($_b['name'], ENT_QUOTES); ?>">
											<?php echo admin_icon('trash', '', 12); ?><?php _e('delete'); ?>
										</button>
									</td>
								</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>

		</div>
	</div>
	<script src="assets/js/backup.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/backup.js'); ?>"></script>