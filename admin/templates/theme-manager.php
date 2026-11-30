<?php
// Security check
if (!defined('INCLUDED')) {
	header('HTTP/1.1 403 Forbidden');
	exit('Direct access to this file is not allowed');
}

$appSettings = admin_load_config();
$activeTheme = $appSettings['active_theme'] ?? 'default';
$themesDir   = '../theme/';

require_once __DIR__ . '/../includes/extension-update-functions.php';
require_once __DIR__ . '/../includes/starter-functions.php';

// ── HELPERS ───────────────────────────────────────────────────────────────────
if (!function_exists('tm_delete_dir')) {
	function tm_delete_dir(string $dir): bool {
		if (!is_dir($dir)) return false;
		foreach (scandir($dir) as $item) {
			if ($item === '.' || $item === '..') continue;
			$path = $dir . DIRECTORY_SEPARATOR . $item;
			is_dir($path) ? tm_delete_dir($path) : unlink($path);
		}
		return rmdir($dir);
	}
}

// ── ACTIVATE THEME ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activate_theme'])) {
	admin_csrf_check();
	$themeName = basename($_POST['theme_name'] ?? '');
	$availableThemes = admin_get_themes();

	if (empty($themeName) || !in_array($themeName, $availableThemes)) {
		$_SESSION['error'] = __t('theme_manager_not_found');
	} else {
		$appSettings['active_theme'] = $themeName;
		if (sl_admin_save_config($appSettings)) {
			$_SESSION['message'] = sprintf(__t('theme_manager_activated'), hsc($themeName));
		} else {
			$_SESSION['error'] = __t('theme_manager_activate_failed');
		}
	}

	header('Location: index.php?action=manage_themes');
	exit;
}

// ── DELETE THEME ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_theme'])) {
	admin_csrf_check();
	$themeName = basename($_POST['theme_name'] ?? '');

	if (empty($themeName)) {
		$_SESSION['error'] = __t('theme_manager_invalid_name');
	} elseif ($themeName === 'default') {
		$_SESSION['error'] = __t('theme_manager_cannot_delete_default');
	} elseif ($themeName === $activeTheme) {
		$_SESSION['error'] = __t('theme_manager_cannot_delete_active');
	} else {
		$themePath = realpath($themesDir . $themeName);
		$basePath  = realpath($themesDir);

		if (!$themePath || strpos($themePath, $basePath) !== 0 || !is_dir($themePath)) {
			$_SESSION['error'] = __t('theme_manager_not_found');
		} else {
			if (tm_delete_dir($themePath)) {
				$_SESSION['message'] = sprintf(__t('theme_manager_deleted'), hsc($themeName));
			} else {
				$_SESSION['error'] = __t('theme_manager_delete_failed');
			}
		}
	}

	header('Location: index.php?action=manage_themes');
	exit;
}

// ── UPDATE THEME ───────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_theme'])) {
	admin_csrf_check();

	$themeName = basename($_POST['theme_name'] ?? '');
	$result    = admin_apply_extension_update('theme', $themeName);

	if ($result['success']) {
		$_SESSION['message'] = sprintf(__t('theme_manager_update_success', 'Theme "%s" updated successfully.'), hsc($themeName));
	} else {
		$_SESSION['error'] = $result['error'] ?? __t('update_failed_apply');
	}

	header('Location: index.php?action=manage_themes');
	exit;
}

// ── STARTER CONTENT ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['starter_install'])) {
	admin_csrf_check();
	$themeName = basename($_POST['theme_name'] ?? '');
	$result    = starter_install($themeName, !empty($_POST['starter_settings']), !empty($_POST['starter_identity']));

	if ($result['ok']) {
		$_SESSION['message'] = sprintf(__t('starter_success'), (int) $result['created'], (int) $result['skipped']);
	} else {
		$_SESSION['error'] = __t($result['error']);
	}

	header('Location: index.php?action=manage_themes');
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['starter_remove'])) {
	admin_csrf_check();
	$themeName = basename($_POST['theme_name'] ?? '');
	$result    = starter_remove($themeName);

	if ($result['ok']) {
		$_SESSION['message'] = sprintf(__t('starter_removed'), (int) $result['removed']);
	} else {
		$_SESSION['error'] = __t($result['error']);
	}

	header('Location: index.php?action=manage_themes');
	exit;
}

// ── BUILD THEMES LIST ─────────────────────────────────────────────────────────
$protocol   = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$domain     = $_SERVER['HTTP_HOST'];
$baseDir    = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');
$siteBase   = $protocol . '://' . $domain . $baseDir;

$themes = [];
if (is_dir($themesDir)) {
	foreach (scandir($themesDir) as $dir) {
		if ($dir === '.' || $dir === '..') continue;
		if (!is_dir($themesDir . $dir))    continue;
		if (!file_exists($themesDir . $dir . '/header.php')    ||
			!file_exists($themesDir . $dir . '/footer.php')     ||
			!file_exists($themesDir . $dir . '/home.php')       ||
			!file_exists($themesDir . $dir . '/css/style.css')) continue;

		$previewFile = null;
		foreach (['preview.jpg', 'preview.jpeg', 'preview.png', 'preview.webp'] as $_pf) {
			if (file_exists($themesDir . $dir . '/' . $_pf)) { $previewFile = $_pf; break; }
		}
		$themeMeta = [];
		$themeJson = $themesDir . $dir . '/theme.json';
		if (file_exists($themeJson)) {
			$decoded = json_decode(file_get_contents($themeJson), true);
			if (is_array($decoded)) $themeMeta = $decoded;
		}

		$themes[] = [
			'name'        => $dir,
			'active'      => ($dir === $activeTheme),
			'has_preview' => $previewFile !== null,
			'preview_url' => $previewFile !== null ? ($siteBase . '/theme/' . rawurlencode($dir) . '/' . $previewFile) : '',
			'label'       => $themeMeta['name']        ?? ucfirst($dir),
			'author'      => $themeMeta['author']      ?? '',
			'version'     => $themeMeta['version']     ?? '',
			'description' => $themeMeta['description'] ?? '',
			'has_starter' => starter_has_pack($dir),
			'starter_on'  => starter_is_installed($dir),
		];
	}
}
usort($themes, fn($a, $b) => $b['active'] <=> $a['active']);

// Available updates, keyed by theme slug — fetched once, 24h-cached.
$themeUpdates = admin_check_theme_updates();
?>

<!-- Import thème -->
<div class="site-settings-section" style="margin-bottom: 40px;">
	<h3><?php echo admin_icon('package'); ?> <?php _e('theme_import_title'); ?></h3>
	<div class="form-group">
		<p class="help-text"><?php _e('theme_import_help'); ?></p>
		<?php if (!class_exists('ZipArchive')): ?>
			<p style="color:var(--danger-text);"><?php _e('theme_ziparchive_missing'); ?></p>
		<?php else: ?>
			<form method="POST" action="extension-upload.php" enctype="multipart/form-data" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
				<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
				<input type="hidden" name="_type" value="theme">
				<input type="hidden" name="_redirect" value="index.php?action=manage_themes">
				<input type="file" name="theme_zip" accept=".zip" required style="flex:1; max-width:500px;">
				<button type="submit" class="btn btn-outline"><?php echo admin_icon('upload'); ?> <?php _e('theme_import_btn'); ?></button>
			</form>
			<p class="help-text" style="margin-top:6px;"><?php _e('theme_import_limit'); ?></p>
		<?php endif; ?>
	</div>
</div>

<?php if (empty($themes)): ?>
<div class="theme-empty"><?php _e('theme_manager_no_themes'); ?></div>
<?php else: ?>
<?php if (count($themes) > 1): ?>
<div class="content-filters ext-filter">
	<div class="search-filter has-icon">
		<?php echo admin_icon('search', '', 16, 'admin-icon search-filter-icon'); ?>
		<input type="text" id="theme-filter" placeholder="<?php echo hsc(__t('theme_manager_search_placeholder')); ?>" aria-label="<?php echo hsc(__t('theme_manager_search_placeholder')); ?>" autocomplete="off">
		<button type="button" class="clear-filter-list-btn" id="theme-filter-clear" aria-label="<?php echo hsc(__t('clear')); ?>">&times;</button>
	</div>
	<span class="filter-count" id="theme-filter-count" hidden></span>
</div>
<?php endif; ?>
<div class="theme-grid">
	<?php foreach ($themes as $theme): ?>
	<div class="theme-card <?php echo $theme['active'] ? 'is-active' : ''; ?>" data-theme-search="<?php echo hsc(mb_strtolower($theme['name'] . ' ' . $theme['label'] . ' ' . $theme['author'] . ' ' . $theme['description'])); ?>">

		<?php if ($theme['has_preview']): ?>
			<img
				class="theme-preview"
				src="<?php echo hsc($theme['preview_url']); ?>"
				alt="<?php echo hsc($theme['label']); ?>"
				loading="lazy"
			>
		<?php else: ?>
			<div class="theme-preview-placeholder">
				<?php echo admin_icon('image-off'); ?> <?php _e('theme_manager_no_preview'); ?>
			</div>
		<?php endif; ?>

		<div class="theme-card-body">
			<div class="theme-card-name">
				<?php echo hsc($theme['label']); ?>
				<?php if ($theme['active']): ?>
				<span class="theme-badge-active"><?php _e('theme_active_label'); ?></span>
				<?php endif; ?>
				<?php if (isset($themeUpdates[$theme['name']])): ?>
				<span class="theme-badge-update" title="<?php echo hsc(sprintf(__t('theme_update_available_title', 'Version %s available'), $themeUpdates[$theme['name']]['remote_version'])); ?>"><?php _e('theme_update_badge', 'Update available'); ?></span>
				<?php endif; ?>
			</div>

			<?php if ($theme['author'] || $theme['version']): ?>
			<div class="theme-card-meta">
				<?php if ($theme['author']): ?>
					<?php _e('theme_manager_by'); ?> <?php echo hsc($theme['author']); ?>
				<?php endif; ?>
				<?php if ($theme['version']): ?>
					&nbsp;·&nbsp; v<?php echo hsc($theme['version']); ?>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<?php if ($theme['description']): ?>
			<div class="theme-card-desc"><?php echo hsc($theme['description']); ?></div>
			<?php endif; ?>

			<div class="theme-card-meta" style="font-family: monospace; font-size: 0.78em;"><?php echo hsc($theme['name']); ?></div>

			<div class="theme-card-actions">
				<?php if (!$theme['active']): ?>
				<button
					type="button"
					class="btn btn-primary btn-sm theme-activate-btn"
					data-theme-name="<?php echo hsc($theme['name']); ?>" data-theme-label="<?php echo hsc($theme['label']); ?>"><?php _e('theme_manager_activate_btn'); ?></button>
				<button
					type="button"
					class="btn btn-danger btn-sm theme-delete-btn"
					data-theme-name="<?php echo hsc($theme['name']); ?>" data-theme-label="<?php echo hsc($theme['label']); ?>"><?php _e('delete'); ?></button>
				<?php else: ?>
				<span class="help-text"><?php _e('theme_manager_active_cannot_delete'); ?></span>
				<?php endif; ?>
				<?php if (isset($themeUpdates[$theme['name']])): ?>
				<button
					type="button"
					class="btn btn-primary btn-sm theme-update-btn"
					data-theme-name="<?php echo hsc($theme['name']); ?>" data-theme-label="<?php echo hsc($theme['label']); ?>" data-remote-version="<?php echo hsc($themeUpdates[$theme['name']]['remote_version']); ?>"><?php echo admin_icon('update'); ?> <?php _e('theme_update_btn', 'Update'); ?></button>
				<?php endif; ?>
				<?php if ($theme['has_starter'] && ($theme['active'] || $theme['starter_on'])): ?>
				<button
					type="button"
					class="btn btn-outline btn-sm <?php echo $theme['starter_on'] ? 'starter-remove-btn' : 'starter-install-btn'; ?>"
					data-theme-name="<?php echo hsc($theme['name']); ?>" data-theme-label="<?php echo hsc($theme['label']); ?>"><?php $theme['starter_on'] ? _e('starter_remove_btn') : _e('starter_install_btn'); ?></button>
				<?php endif; ?>
				<button
				type="button"
				class="btn btn-outline theme-preview-btn"
				title="<?php _e('theme_preview_hover'); ?>"
				data-theme-name="<?php echo hsc($theme['name']); ?>"><?php _e('theme_preview_btn'); ?></button>
			</div>
		</div>
	</div>
	<?php endforeach; ?>
</div>
<p class="theme-empty" id="theme-filter-empty" hidden><?php _e('theme_manager_search_empty'); ?></p>
<?php endif; ?>

<!-- Hidden delete form — submitted programmatically -->
<form id="delete-theme-form" method="POST" action="index.php?action=manage_themes" style="display:none;">
	<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
	<input type="hidden" name="delete_theme" value="1">
	<input type="hidden" name="theme_name" id="delete-theme-name" value="">
</form>

<!-- Hidden activate form — submitted programmatically -->
<form id="activate-theme-form" method="POST" action="index.php?action=manage_themes" style="display:none;">
	<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
	<input type="hidden" name="activate_theme" value="1">
	<input type="hidden" name="theme_name" id="activate-theme-name" value="">
</form>

<form id="starter-install-form" method="POST" action="index.php?action=manage_themes" style="display:none;">
	<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
	<input type="hidden" name="starter_install" value="1">
	<input type="hidden" name="theme_name" id="starter-install-name" value="">
	<input type="hidden" name="starter_settings" id="starter-install-settings" value="">
	<input type="hidden" name="starter_identity" id="starter-install-identity" value="">
</form>

<form id="starter-remove-form" method="POST" action="index.php?action=manage_themes" style="display:none;">
	<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
	<input type="hidden" name="starter_remove" value="1">
	<input type="hidden" name="theme_name" id="starter-remove-name" value="">
</form>

<!-- Hidden update form — submitted programmatically -->
<form id="update-theme-form" method="POST" action="index.php?action=manage_themes" style="display:none;">
	<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
	<input type="hidden" name="update_theme" value="1">
	<input type="hidden" name="theme_name" id="update-theme-name" value="">
</form>

<script src="assets/js/theme-manager.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/theme-manager.js'); ?>"></script>