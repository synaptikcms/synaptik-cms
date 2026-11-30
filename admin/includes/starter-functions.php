<?php
if (!defined('INCLUDED')) {
	http_response_code(403);
	exit;
}

const STARTER_MAX_ITEMS = 200;
const STARTER_MAX_FILES = 60;
const STARTER_MAX_JSON_BYTES = 1048576;
const STARTER_MAX_FILE_BYTES = 1572864;
const STARTER_IMAGE_EXTS = ['png', 'jpg', 'jpeg', 'webp', 'gif'];
const STARTER_SETTINGS_KEYS = [
	'articles_per_page', 'projects_per_page', 'show_articles_on_homepage', 'show_projects_on_homepage',
	'show_breadcrumbs', 'show_search_icon', 'type_labels', 'date_format', 'default_menu_style', 'default_menu_order',
];
const STARTER_IDENTITY_KEYS = ['site_title', 'site_description', 'footer_text', 'footer_social_links', 'contact_email'];

if (!function_exists('starter_theme_name_ok')) {

	function starter_theme_name_ok(string $theme): bool
	{
		return $theme !== '' && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $theme) === 1
			&& is_dir(CMS_ROOT . '/theme/' . $theme);
	}

	function starter_slug_ok(string $slug): bool
	{
		return preg_match('/^[a-z0-9][a-z0-9_-]{0,100}$/', $slug) === 1;
	}

	function starter_read_json(string $path): ?array
	{
		if (!is_file($path) || is_link($path)) return null;
		$size = filesize($path);
		if ($size === false || $size > STARTER_MAX_JSON_BYTES) return null;
		$raw = file_get_contents($path);
		if ($raw === false) return null;
		$data = json_decode($raw, true);
		return is_array($data) ? $data : null;
	}

	function starter_pack_dir(string $theme, string $lang = ''): string
	{
		if (!starter_theme_name_ok($theme)) return '';
		$base = CMS_ROOT . '/theme/' . $theme . '/starter';
		if ($lang !== '' && preg_match('/^[a-z]{2,3}$/', $lang) === 1 && is_file($base . '/' . $lang . '/starter.json')) {
			return $base . '/' . $lang;
		}
		return is_file($base . '/starter.json') ? $base : '';
	}

	function starter_has_pack(string $theme): bool
	{
		return starter_pack_dir($theme) !== '';
	}

	function starter_state_path(): string
	{
		return CMS_ROOT . '/private/starter-state.json';
	}

	function starter_load_state(): array
	{
		return starter_read_json(starter_state_path()) ?? [];
	}

	function starter_save_state(array $state): bool
	{
		if (!is_dir(CMS_ROOT . '/private')) return false;
		return _sl_write_json(starter_state_path(), $state);
	}

	function starter_is_installed(string $theme): bool
	{
		$state = starter_load_state();
		return isset($state[$theme]) && is_array($state[$theme]);
	}

	function starter_replace_tokens($value, string $filesRel)
	{
		if (is_string($value)) return str_replace('@starter/', $filesRel . '/', $value);
		if (is_array($value)) {
			foreach ($value as $k => $v) $value[$k] = starter_replace_tokens($v, $filesRel);
			return $value;
		}
		return $value;
	}

	function starter_collect_items(string $packDir): array
	{
		$out = [];
		$count = 0;
		foreach (sl_all_type_slugs() as $type) {
			$dir = $packDir . '/content/' . $type;
			if (!is_dir($dir)) continue;
			$names = scandir($dir) ?: [];
			sort($names);
			foreach ($names as $name) {
				if (substr($name, -5) !== '.json') continue;
				$slug = substr($name, 0, -5);
				if (!starter_slug_ok($slug)) continue;
				$item = starter_read_json($dir . '/' . $name);
				if ($item === null) continue;
				if (++$count > STARTER_MAX_ITEMS) return $out;
				$out[] = [$type, $slug, $item];
			}
		}
		return $out;
	}

	function starter_clean_item(string $type, string $slug, array $item, string $filesRel): array
	{
		$item = starter_replace_tokens($item, $filesRel);
		unset($item['_file']);
		$item['title'] = trim((string) ($item['title'] ?? $slug));
		if ($item['title'] === '') $item['title'] = $slug;
		$item['slug'] = $slug;
		$item['custom_slug'] = $slug;
		$item['status'] = 'published';
		$item['publish_at'] = '';
		if (empty($item['date']) || !is_string($item['date'])) $item['date'] = date('Y-m-d');
		$item['last_modified'] = date('Y-m-d H:i');
		if (isset($item['content']) && is_string($item['content']) && $item['content'] !== '') {
			$format = $item['content_format'] ?? 'html';
			if (function_exists('admin_purify_html') && $format !== 'markdown') {
				$item['content'] = admin_purify_html($item['content']);
			} elseif (function_exists('admin_purify_markdown') && $format === 'markdown') {
				$item['content'] = admin_purify_markdown($item['content']);
			}
		}
		if (!isset($item['custom_fields']) || !is_array($item['custom_fields'])) $item['custom_fields'] = [];
		return $item;
	}

	function starter_effective_slugs(array $index): array
	{
		$set = [];
		foreach ($index as $entry) {
			$eff = (string) ($entry['custom_slug'] ?? '') !== '' ? $entry['custom_slug'] : ($entry['slug'] ?? '');
			if ($eff !== '') $set[$eff] = true;
			$file = sl_file_slug($entry);
			if ($file !== '') $set[$file] = true;
		}
		return $set;
	}

	function starter_copy_files(string $theme, array &$copied): void
	{
		$filesDir = CMS_ROOT . '/theme/' . $theme . '/starter/files';
		if (!is_dir($filesDir)) return;
		$destRel = 'files/starter-' . $theme;
		$dest = CMS_ROOT . '/' . $destRel;
		$n = 0;
		foreach (scandir($filesDir) ?: [] as $name) {
			if ($name === '.' || $name === '..') continue;
			$path = $filesDir . '/' . $name;
			if (!is_file($path) || is_link($path)) continue;
			$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
			if (!in_array($ext, STARTER_IMAGE_EXTS, true)) continue;
			if (preg_match('/^[A-Za-z0-9._-]{1,120}$/', $name) !== 1 || $name[0] === '.') continue;
			$size = filesize($path);
			if ($size === false || $size > STARTER_MAX_FILE_BYTES) continue;
			if (++$n > STARTER_MAX_FILES) break;
			if (!is_dir($dest) && !mkdir($dest, 0755, true)) return;
			$target = $dest . '/' . $name;
			if (file_exists($target)) continue;
			$tmp = $target . '.' . getmypid() . '.tmp';
			if (copy($path, $tmp) && rename($tmp, $target)) {
				$copied[] = $destRel . '/' . $name;
			} else {
				@unlink($tmp);
			}
		}
	}

	function starter_install_layouts(string $packDir, array &$keys): void
	{
		$dir = $packDir . '/layouts';
		if (!is_dir($dir) || !function_exists('vpb_save_layout') || !function_exists('vpb_manifest') || !function_exists('vpb_clean_layout')) return;
		$manifest = vpb_manifest();
		if (!is_array($manifest)) return;
		$count = 0;
		foreach (scandir($dir) ?: [] as $name) {
			if (substr($name, -5) !== '.json') continue;
			$key = substr($name, 0, -5);
			if (!vpb_valid_key($key) || vpb_layout_exists($key)) continue;
			if (++$count > STARTER_MAX_ITEMS) break;
			$layout = starter_read_json($dir . '/' . $name);
			if ($layout === null) continue;
			$clean = vpb_clean_layout($layout, $manifest);
			if (empty($clean['blocks'])) continue;
			if (vpb_save_layout($key, $clean)) $keys[] = $key;
		}
		if ($keys && function_exists('vpb_bump_cache')) vpb_bump_cache();
	}

	function starter_merge_custom_fields(array &$config, array $schema, array &$added): void
	{
		$allowed = ['text', 'textarea', 'number', 'url', 'checkbox', 'select'];
		foreach ($schema as $type => $fields) {
			if (!is_array($fields) || !in_array($type, sl_all_type_slugs(), true)) continue;
			$current = $config['custom_fields_schema'][$type] ?? [];
			if (!is_array($current)) $current = [];
			$have = [];
			foreach ($current as $f) $have[$f['key'] ?? ''] = true;
			foreach ($fields as $field) {
				if (!is_array($field)) continue;
				$key = preg_replace('/[^a-z0-9\-_]/', '', strtolower(trim((string) ($field['key'] ?? ''))));
				if ($key === '' || isset($have[$key])) continue;
				$ftype = in_array($field['type'] ?? '', $allowed, true) ? $field['type'] : 'text';
				$entry = [
					'key'      => $key,
					'label'    => hsc(trim((string) ($field['label'] ?? $key))),
					'type'     => $ftype,
					'required' => !empty($field['required']),
				];
				if ($ftype === 'select' && !empty($field['options'])) $entry['options'] = trim((string) $field['options']);
				$current[] = $entry;
				$have[$key] = true;
				$added[$type][] = $key;
			}
			$config['custom_fields_schema'][$type] = $current;
		}
	}

	function starter_menu_from_manifest(array $menu): array
	{
		$out = [];
		$i = 0;
		foreach ($menu as $entry) {
			if (!is_array($entry)) continue;
			$label = trim((string) ($entry['label'] ?? ''));
			if ($label === '') continue;
			$url = trim((string) ($entry['url'] ?? ''));
			if (preg_match('#^(https?:)?//#i', $url) !== 1 && preg_match('#^[A-Za-z0-9/_\-.\#?=&%]*$#', $url) !== 1) continue;
			$out[] = [
				'type'      => 'custom',
				'label'     => hsc($label),
				'url'       => $url,
				'id'        => 'starter' . (++$i),
				'parent_id' => null,
				'target'    => '',
			];
		}
		return $out;
	}

	function starter_apply_config_keys(array &$config, array $values, array $allowedKeys, array &$before, array &$set): void
	{
		foreach ($allowedKeys as $key) {
			if (!array_key_exists($key, $values)) continue;
			$before[$key] = array_key_exists($key, $config) ? ['v' => $config[$key]] : ['absent' => true];
			$config[$key] = $values[$key];
			$set[$key] = $values[$key];
		}
	}

	function starter_install(string $theme, bool $applySettings, bool $applyIdentity): array
	{
		if (!starter_theme_name_ok($theme)) return ['ok' => false, 'error' => 'starter_err_missing'];
		$config = admin_load_config();
		if (($config['active_theme'] ?? '') !== $theme) return ['ok' => false, 'error' => 'starter_err_not_active'];
		$packDir = starter_pack_dir($theme, (string) ($config['active_language'] ?? ''));
		if ($packDir === '') return ['ok' => false, 'error' => 'starter_err_missing'];
		if (starter_is_installed($theme)) return ['ok' => false, 'error' => 'starter_err_installed'];
		$manifest = starter_read_json($packDir . '/starter.json');
		if ($manifest === null) return ['ok' => false, 'error' => 'starter_err_invalid'];
		if (!is_dir(CMS_ROOT . '/private') || !is_writable(CMS_ROOT . '/private')) return ['ok' => false, 'error' => 'starter_err_write'];

		$filesRel = 'files/starter-' . $theme;
		$entries = starter_collect_items($packDir);
		sl_admin_ensure_dirs();

		$record = [
			'installed_at' => date('Y-m-d H:i:s'),
			'items'        => [],
			'categories'   => [],
			'tags'         => [],
			'files'        => [],
			'config_before' => [],
			'config_set'   => [],
			'cf_added'     => [],
			'layouts'      => [],
		];
		$created = 0;
		$skipped = 0;

		starter_copy_files($theme, $record['files']);

		$indexes = [];
		$taken = [];
		foreach ($entries as [$type, $slug, $raw]) {
			if (!isset($indexes[$type])) {
				$indexes[$type] = sl_load_index_unfiltered($type);
				$taken[$type] = starter_effective_slugs($indexes[$type]);
			}
			if (isset($taken[$type][$slug]) || file_exists(sl_item_path($type, $slug))) {
				$skipped++;
				continue;
			}
			$item = starter_clean_item($type, $slug, $raw, $filesRel);
			if (!sl_admin_save_item($type, $slug, $item)) {
				$skipped++;
				continue;
			}
			$indexEntry = sl_admin_extract_index_entry($type, $item);
			$indexEntry['_file'] = $slug;
			$indexes[$type][] = $indexEntry;
			$taken[$type][$slug] = true;
			$record['items'][$type][] = $slug;
			$created++;
		}
		foreach ($indexes as $type => $index) {
			if (!empty($record['items'][$type])) sl_admin_write_index($type, array_values($index));
		}

		starter_install_layouts($packDir, $record['layouts']);

		foreach (['categories' => 'sl_load_categories', 'tags' => 'sl_load_tags'] as $kind => $loader) {
			$wanted = isset($manifest[$kind]) && is_array($manifest[$kind]) ? $manifest[$kind] : [];
			if (!$wanted) continue;
			$current = $loader();
			$changed = false;
			foreach ($wanted as $key => $val) {
				$key = (string) $key;
				if (!starter_slug_ok($key) || isset($current[$key]) || !is_array($val)) continue;
				$current[$key] = ['name' => hsc(trim((string) ($val['name'] ?? $key)))];
				$record[$kind][] = $key;
				$changed = true;
			}
			if ($changed) {
				$kind === 'categories' ? sl_admin_save_categories($current) : sl_admin_save_tags($current);
			}
		}

		if (isset($manifest['custom_fields']) && is_array($manifest['custom_fields'])) {
			starter_merge_custom_fields($config, $manifest['custom_fields'], $record['cf_added']);
		}
		if ($applySettings) {
			$settings = isset($manifest['settings']) && is_array($manifest['settings']) ? $manifest['settings'] : [];
			starter_apply_config_keys($config, $settings, STARTER_SETTINGS_KEYS, $record['config_before'], $record['config_set']);
			$menu = isset($manifest['menu']) && is_array($manifest['menu']) ? starter_menu_from_manifest($manifest['menu']) : [];
			if ($menu) {
				starter_apply_config_keys($config, ['main_menu' => $menu, 'use_custom_menu' => true], ['main_menu', 'use_custom_menu'], $record['config_before'], $record['config_set']);
			}
		}
		if ($applyIdentity) {
			$identity = isset($manifest['identity']) && is_array($manifest['identity']) ? $manifest['identity'] : [];
			starter_apply_config_keys($config, $identity, STARTER_IDENTITY_KEYS, $record['config_before'], $record['config_set']);
		}
		sl_admin_save_config($config);

		$state = starter_load_state();
		$state[$theme] = $record;
		if (!starter_save_state($state)) return ['ok' => false, 'error' => 'starter_err_write'];

		if (function_exists('sl_admin_log_activity')) sl_admin_log_activity('starter_install', $theme);
		return ['ok' => true, 'created' => $created, 'skipped' => $skipped];
	}

	function starter_remove(string $theme): array
	{
		if (!starter_theme_name_ok($theme)) return ['ok' => false, 'error' => 'starter_err_missing'];
		$state = starter_load_state();
		if (!isset($state[$theme]) || !is_array($state[$theme])) return ['ok' => false, 'error' => 'starter_err_not_installed'];
		$record = $state[$theme];
		$removed = 0;

		foreach ((array) ($record['items'] ?? []) as $type => $slugs) {
			if (!in_array($type, sl_all_type_slugs(), true) || !is_array($slugs)) continue;
			$index = sl_load_index_unfiltered($type);
			$drop = [];
			foreach ($slugs as $slug) {
				if (!is_string($slug) || !starter_slug_ok($slug)) continue;
				if (file_exists(sl_item_path($type, $slug)) && sl_admin_delete_item($type, $slug)) $removed++;
				$drop[$slug] = true;
			}
			$kept = array_values(array_filter($index, fn($e) => !isset($drop[sl_file_slug($e)])));
			if (count($kept) !== count($index)) sl_admin_write_index($type, $kept);
		}

		if (function_exists('vpb_delete_layout') && function_exists('vpb_valid_key')) {
			foreach ((array) ($record['layouts'] ?? []) as $key) {
				if (is_string($key) && vpb_valid_key($key)) vpb_delete_layout($key);
			}
			if (function_exists('vpb_bump_cache')) vpb_bump_cache();
		}

		$used = ['categories' => [], 'tags' => []];
		foreach (sl_all_type_slugs() as $type) {
			foreach (sl_load_index_unfiltered($type) as $e) {
				if (!empty($e['category'])) $used['categories'][(string) $e['category']] = true;
				foreach ((array) ($e['tags'] ?? []) as $t) $used['tags'][(string) $t] = true;
			}
		}
		foreach (['categories' => 'sl_load_categories', 'tags' => 'sl_load_tags'] as $kind => $loader) {
			$mine = (array) ($record[$kind] ?? []);
			if (!$mine) continue;
			$current = $loader();
			$changed = false;
			foreach ($mine as $key) {
				if (isset($current[$key]) && !isset($used[$kind][$key])) {
					unset($current[$key]);
					$changed = true;
				}
			}
			if ($changed) {
				$kind === 'categories' ? sl_admin_save_categories($current) : sl_admin_save_tags($current);
			}
		}

		$dirs = [];
		foreach ((array) ($record['files'] ?? []) as $rel) {
			if (!is_string($rel) || preg_match('#^files/starter-' . preg_quote($theme, '#') . '/[A-Za-z0-9._-]+$#', $rel) !== 1) continue;
			$path = CMS_ROOT . '/' . $rel;
			if (is_file($path) && !is_link($path)) @unlink($path);
			$dirs[dirname($path)] = true;
		}
		foreach (array_keys($dirs) as $dir) {
			$left = array_diff(scandir($dir) ?: [], ['.', '..']);
			if (!$left) @rmdir($dir);
		}

		$config = admin_load_config();
		foreach ((array) ($record['config_before'] ?? []) as $key => $before) {
			if (!is_string($key) || !is_array($before)) continue;
			$set = $record['config_set'][$key] ?? null;
			if (json_encode($config[$key] ?? null) !== json_encode($set)) continue;
			if (isset($before['absent'])) {
				unset($config[$key]);
			} else {
				$config[$key] = $before['v'] ?? null;
			}
		}
		foreach ((array) ($record['cf_added'] ?? []) as $type => $keys) {
			if (!isset($config['custom_fields_schema'][$type]) || !is_array($keys)) continue;
			$config['custom_fields_schema'][$type] = array_values(array_filter(
				$config['custom_fields_schema'][$type],
				fn($f) => !in_array($f['key'] ?? '', $keys, true)
			));
		}
		sl_admin_save_config($config);

		unset($state[$theme]);
		starter_save_state($state);
		if (function_exists('sl_admin_log_activity')) sl_admin_log_activity('starter_remove', $theme);
		return ['ok' => true, 'removed' => $removed];
	}
}
