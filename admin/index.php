<?php
require_once __DIR__ . '/includes/session-config.php';
session_start();
if (empty($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
require_once 'includes/admin-functions.php';

if (!admin_is_logged_in()) {
	admin_redirect_to_login();
}

sm_regenerate_if_stale();

$_legacyCoreAdmin = dirname(__DIR__) . '/core/admin';
if (is_dir($_legacyCoreAdmin) && is_dir(dirname(__DIR__) . '/core/data-write')) {
	require_once __DIR__ . '/includes/backup-functions.php';
	_backup_clear_dir($_legacyCoreAdmin, false);
	@rmdir($_legacyCoreAdmin);
}
unset($_legacyCoreAdmin);

function admin_verify_csrf(): bool {
	$token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
	return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function admin_csrf_check(): void {
	if (!admin_verify_csrf()) {
		http_response_code(403);
		$_SESSION['error'] = 'Security token invalid or expired. Please try again.';
		header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
		exit;
	}
}

if (isset($_GET['action']) && $_GET['action'] === 'get_content_items' &&
	isset($_GET['type']) && !empty($_GET['type'])) {

	if (!admin_is_logged_in()) {
		header('Content-Type: application/json');
		echo json_encode(['error' => 'Not authorized']);
		exit;
	}

	$data = loadData();
	$contentType = $_GET['type'];

	header('Content-Type: application/json');

	if ($contentType === 'tag') {
		$tags = [];
		if (!empty($data['tags'])) {
			foreach ($data['tags'] as $slug => $tag) {
				$tags[$slug] = $tag['name'];
			}
		}
		foreach (['article', 'project'] as $type) {
			if (!empty($data[$type])) {
				foreach ($data[$type] as $item) {
					if (!empty($item['tags']) && is_array($item['tags'])) {
						foreach ($item['tags'] as $tagName) {
							$slug = sanitizeSlug($tagName);
							if (!isset($tags[$slug])) $tags[$slug] = $tagName;
						}
					}
				}
			}
		}
		$items = [];
		foreach ($tags as $slug => $name) {
			$items[] = ['title' => $name, 'slug' => $slug];
		}
		echo json_encode($items);
	} elseif ($contentType === 'category') {
		$categories = [];
		foreach (sl_all_type_slugs() as $type) {
			if (!empty($data[$type])) {
				foreach ($data[$type] as $item) {
					if (!empty($item['category'])) {
						$slug = sanitizeSlug($item['category']);
						if (!isset($categories[$slug])) $categories[$slug] = $item['category'];
					}
				}
			}
		}
		$items = [];
		foreach ($categories as $slug => $name) {
			$items[] = ['title' => $name, 'slug' => $slug];
		}
		echo json_encode($items);
	} elseif (isset($data[$contentType])) {
		$now = time();
		$items = [];
		foreach ($data[$contentType] as $item) {
			$status = $item['status'] ?? 'published';
			if ($status === 'draft' || $status === 'unpublished') continue;
			if ($status === 'scheduled') {
				$at = isset($item['publish_at']) ? strtotime($item['publish_at']) : false;
				if ($at === false || $at > $now) continue;
			}

			$slug = !empty($item['custom_slug']) ? $item['custom_slug'] : $item['slug'];
			$items[] = [
				'title' => $item['title'],
				'slug' => $slug,
				'has_custom_slug' => !empty($item['custom_slug']),
				'category' => $item['category'] ?? '',
				'url' => admin_content_url($contentType, $item['slug'] ?? '', $item['custom_slug'] ?? '', $item['category'] ?? '')
			];
		}
		echo json_encode($items);
	} else {
		echo json_encode([]);
	}
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['batch_action']) && $_POST['batch_action'] === 'delete') {
	admin_csrf_check();
	include_once 'content.php';
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['trash_action']) && in_array($_POST['trash_action'], ['batch_restore', 'batch_purge'], true)) {
	admin_csrf_check();
	include_once 'content.php';
	exit;
}

$_currentAction = $_GET['action'] ?? '';
$_currentDraftAction = $_GET['draft_action'] ?? '';
$_currentTrashAction = $_GET['trash_action'] ?? '';
$_currentCategoryAction = $_GET['category_action'] ?? '';
$_currentTagAction = $_GET['tag_action'] ?? '';

$_isDestructiveGet = (
	in_array($_currentDraftAction, ['delete', 'batch_delete', 'restore'], true) ||
	in_array($_currentTrashAction, ['restore', 'purge', 'purge_all'], true) ||
	($_currentCategoryAction === 'delete') ||
	($_currentTagAction === 'delete') ||
	($_currentAction === 'delete') ||
	($_currentAction === 'revision_restore') ||
	($_currentAction === 'delete_revision') ||
	($_currentAction === 'duplicate') ||
	($_currentAction === 'unpublish')
);

if ($_isDestructiveGet) {
	admin_csrf_check();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_alt_save']) && ($_GET['action'] ?? '') === 'tools') {
	header('Content-Type: application/json');
	if (!admin_verify_csrf()) {
		http_response_code(403);
		echo json_encode(['ok' => false, 'error' => 'invalid_token']);
		exit;
	}
	$_alt_data      = loadData();
	$_allowed_types = sl_all_type_slugs();
	$_allowed_fields = ['alt_text', 'caption'];
	$_post_type   = $_POST['post_type']     ?? '';
	$_post_index  = (int)($_POST['post_index']    ?? -1);
	$_gallery_idx = (int)($_POST['gallery_index'] ?? -1);
	$_image_idx   = (int)($_POST['image_index']   ?? -1);
	$_field       = $_POST['field']         ?? '';
	$_value       = trim($_POST['value']    ?? '');
	if (!in_array($_post_type, $_allowed_types, true) || !in_array($_field, $_allowed_fields, true)
		|| $_post_index < 0 || $_gallery_idx < 0 || $_image_idx < 0) {
		echo json_encode(['ok' => false, 'error' => 'invalid_params']); exit;
	}
	if (!isset($_alt_data[$_post_type][$_post_index]['galleries'][$_gallery_idx]['images'][$_image_idx])) {
		echo json_encode(['ok' => false, 'error' => 'not_found']); exit;
	}
	if (!admin_can_edit_item($_alt_data[$_post_type][$_post_index])) {
		echo json_encode(['ok' => false, 'error' => 'not_authorized']); exit;
	}
	$_value = mb_substr(strip_tags($_value), 0, 500);
	$_alt_data[$_post_type][$_post_index]['galleries'][$_gallery_idx]['images'][$_image_idx][$_field] = $_value;
	$_result = saveData($_alt_data);
	echo json_encode(['ok' => $_result !== false, 'value' => $_value]);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cf_quick_add'])) {
	header('Content-Type: application/json');
	$_cfToken = $_POST['csrf_token'] ?? '';
	if (empty($_cfToken) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_cfToken)) {
		echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']); exit;
	}
	if (!admin_is_admin()) {
		echo json_encode(['ok' => false, 'error' => 'not_authorized']); exit;
	}
	$_cfField = admin_add_custom_field(
		$_POST['cf_type']  ?? '',
		$_POST['cf_label'] ?? '',
		$_POST['cf_ftype'] ?? 'text'
	);
	echo json_encode($_cfField ? ['ok' => true, 'field' => $_cfField] : ['ok' => false, 'error' => 'invalid_input']);
	exit;
}

$action = $_GET['action'] ?? '';
$type   = $_GET['type']   ?? '';

if ($type !== '' && sl_content_type_exists($type) && $action === '') {
	$contentType = $type;
	$data = [
		'article'    => [],
		'page'       => [],
		'project'    => [],
		'categories' => sl_load_categories(),
		'tags'       => sl_load_tags(),
	];
	$data[$contentType] = sl_load_index($contentType);
} else {
	$data = admin_load_data();
}

if ($action === 'plugin_page') {
	require_once dirname(__DIR__) . '/core/plugin-api.php';

	$_pluginSlug = preg_replace('/[^a-z0-9_-]/', '', $_GET['slug'] ?? '');
	$_pluginView = preg_replace('/[^a-z0-9_-]/', '', $_GET['view'] ?? '');

	if ($_pluginSlug === '' || !pl_is_active($_pluginSlug)) {
		http_response_code(404);
		$pageTitle   = __t('extensions_title', 'Extensions');
		$pageContent = '<div class="site-settings-section"><p>' . hsc(__t('extensions_no_plugins', 'Plugin not found or not active.')) . '</p></div>';
		require_once 'includes/layout.php';
		exit;
	}

	pl_load_active_plugins();

	$_pluginRenderFn = preg_replace('/[^a-z0-9_]/', '_', $_pluginSlug) . '_render_admin_page';

	if (!function_exists($_pluginRenderFn)) {
		http_response_code(500);
		$pageTitle   = __t('extensions_title', 'Extensions');
		$pageContent = '<div class="site-settings-section"><p>Plugin "' . hsc($_pluginSlug) . '" does not expose an admin page renderer.</p></div>';
		require_once 'includes/layout.php';
		exit;
	}

	$_pluginResult = $_pluginRenderFn($_pluginView);

	$pageTitle   = $_pluginResult['title']      ?? $_pluginSlug;
	$pageContent = $_pluginResult['html']       ?? '';
	$extraHead   = $_pluginResult['extra_head'] ?? '';

	require_once 'includes/layout.php';
	exit;
}

$_adminOnlyActions        = ['settings', 'translations', 'system_info', 'activity_log', 'backup', 'update', 'plugins', 'manage_themes'];
$_editorAndAboveActions   = ['menu_builder', 'manage_categories', 'manage_tags', 'manage_content_types'];

if (in_array($action, $_adminOnlyActions, true) && !admin_is_admin()) {
	http_response_code(403);
	ob_start();
	echo '<div class="site-settings-section"><p>' . hsc(__t('access_denied', 'Access denied.')) . '</p></div>';
	$pageContent = ob_get_clean();
	$pageTitle   = __t('access_denied', 'Access denied.');
	require_once 'includes/layout.php';
	exit;
}
if (in_array($action, $_editorAndAboveActions, true) && !admin_can_manage_all_content()) {
	http_response_code(403);
	ob_start();
	echo '<div class="site-settings-section"><p>' . hsc(__t('access_denied', 'Access denied.')) . '</p></div>';
	$pageContent = ob_get_clean();
	$pageTitle   = __t('access_denied', 'Access denied.');
	require_once 'includes/layout.php';
	exit;
}

ob_start();
if ($action === 'add' || $action === 'edit' || $action === 'delete' || $action === 'unpublish' || $action === 'drafts' || $action === 'trash' || $action === 'revision_diff' || $action === 'revision_restore' || $action === 'delete_revision' || $action === 'pending_diff' || $action === 'manage_categories' || $action === 'manage_tags' || $action === 'manage_content_types' || $action === 'manage_themes') {
	include_once 'content.php';
} elseif ($action === 'settings' || $action === 'menu_builder') {
	include_once 'settings.php';
} elseif ($action === 'account') {
	include 'templates/account.php';
} elseif ($action === 'users') {
	include 'templates/users.php';
} elseif ($action === 'translations') {
	include 'templates/translations.php';
} elseif ($action === 'system_info') {
	include 'templates/system-info.php';
} elseif ($action === 'activity_log') {
	include 'templates/activity-log.php';
} elseif ($action === 'tools') {
	include 'templates/tools-view.php';
} elseif ($action === 'backup') {
	include 'templates/backup.php';
} elseif ($action === 'update') {
	include 'templates/update.php';
} elseif ($action === 'plugins') {
	include 'templates/plugins-manager.php';
} elseif ($type !== '' && sl_content_type_exists($type)) {
	include_once 'content.php';
} else {
	include_once 'dashboard.php';
}
$pageContent = ob_get_clean();

require_once 'includes/layout.php';