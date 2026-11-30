<?php
if (!defined('INCLUDED')) {
	http_response_code(403);
	exit;
}

if (!function_exists('_backup_parts_all')) {

	function _backup_parts_all(): array
	{
		return ['themes', 'plugins', 'private'];
	}

	function _backup_parts_clean($raw): array
	{
		if (!is_array($raw)) return [];
		$given = [];
		foreach ($raw as $v) {
			if (is_string($v)) $given[] = $v;
		}
		return array_values(array_intersect(_backup_parts_all(), $given));
	}

	function _backup_name_safe(string $name): bool
	{
		return $name !== ''
			&& strlen($name) <= 64
			&& strpos($name, '..') === false
			&& preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.\-]*$/', $name) === 1;
	}

	function _backup_bundled_themes(): array
	{
		return ['default', 'starter', 'child_theme'];
	}

	function _backup_part_root(string $part): string
	{
		return ['themes' => 'theme', 'plugins' => 'plugins', 'private' => 'private'][$part] ?? '';
	}

	function _backup_ext_list(string $part): array
	{
		$base = ['php', 'css', 'js', 'json', 'html', 'htm', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'otf', 'txt', 'md'];
		if ($part === 'plugins') return array_merge($base, ['secret', 'token', 'stamp', 'lock', 'bin']);
		if ($part === 'private') return ['json', 'secret', 'token', 'stamp', 'lock', 'txt'];
		return $base;
	}

	function _backup_ext_ok(string $rel, array $exts): bool
	{
		$base  = rtrim(basename($rel), ". \t");
		$parts = array_map(fn($p) => trim($p, " \t"), explode('.', strtolower($base)));
		array_shift($parts);
		if ($parts === []) return true;
		$last = array_pop($parts);
		if (!in_array($last, $exts, true)) return false;
		$dangerous = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps', 'phar', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'exe', 'htaccess', 'htpasswd'];
		foreach ($parts as $seg) {
			if (in_array($seg, $dangerous, true)) return false;
		}
		return true;
	}

	function _backup_htaccess_safe(string $content): bool
	{
		if (strlen($content) > 4096 || strpos($content, "\0") !== false) return false;
		$patterns = [
			'#^<IfModule\s+!?[A-Za-z0-9_.]+>$#i',
			'#^</IfModule>$#i',
			'#^<Files(Match)?\s+("[^"<>]+"|[^\s"<>]+)>$#i',
			'#^</Files(Match)?>$#i',
			'#^Require\s+all\s+(denied|granted)$#i',
			'#^(Deny|Allow)\s+from\s+all$#i',
			'#^Order\s+(allow,deny|deny,allow)$#i',
			'#^Options\s+-Indexes$#i',
			'#^Header\s+(always\s+)?set\s+[A-Za-z0-9\-]+\s+"[^"\\\\]*"$#i',
		];
		foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
			$line = trim($line);
			if ($line === '' || $line[0] === '#') continue;
			$ok = false;
			foreach ($patterns as $re) {
				if (preg_match($re, $line) === 1) {
					$ok = true;
					break;
				}
			}
			if (!$ok) return false;
		}
		return true;
	}

	function _backup_part_volatile(string $part, string $rel): bool
	{
		if (preg_match('#(^|/)(render-cache|cache|htaccess-backups)(/|$)#', $rel)) return true;
		if ($part === 'private') {
			$name = basename($rel);
			if (preg_match('/^auth_lock_.*\.json$/', $name) || preg_match('/_rate\.json$/', $name)) return true;
		}
		return false;
	}

	function _backup_collect_part(string $root, string $part): array
	{
		$files   = [];
		$skipped = [];
		$prefix  = _backup_part_root($part);
		$base    = $root . '/' . $prefix;
		if ($prefix === '' || !is_dir($base)) return ['files' => $files, 'skipped' => $skipped];

		$exts    = _backup_ext_list($part);
		$targets = [];

		if ($part === 'private') {
			$targets[] = ['', $base];
		} else {
			foreach (scandir($base) ?: [] as $d) {
				if ($d === '.' || $d === '..') continue;
				$abs = $base . '/' . $d;
				if (is_link($abs) || !is_dir($abs)) continue;
				if (!_backup_name_safe($d)) {
					$skipped[] = $prefix . '/' . $d;
					continue;
				}
				if ($part === 'themes' && in_array($d, _backup_bundled_themes(), true)) continue;
				if ($part === 'plugins' && !is_file($abs . '/plugin.json')) {
					$skipped[] = $prefix . '/' . $d;
					continue;
				}
				if ($part === 'themes' && !is_file($abs . '/theme.json')) {
					$skipped[] = $prefix . '/' . $d;
					continue;
				}
				$targets[] = [$d, $abs];
			}
		}

		foreach ($targets as [$d, $absDir]) {
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($absDir, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
			foreach ($it as $f) {
				if ($f->isLink() || !$f->isFile()) continue;
				$sub  = str_replace('\\', '/', $it->getSubPathname());
				$rel  = $prefix . '/' . ($d !== '' ? $d . '/' : '') . $sub;
				$name = basename($rel);
				if ($name === '.DS_Store') continue;
				if (_backup_part_volatile($part, $rel)) continue;
				if ($name === '.user.ini') {
					$skipped[] = $rel;
					continue;
				}
				if ($name === '.htaccess') {
					if ($part === 'plugins' && _backup_htaccess_safe((string) @file_get_contents($f->getPathname()))) {
						$files[] = [$f->getPathname(), $rel];
					} elseif ($part !== 'private') {
						$skipped[] = $rel;
					}
					continue;
				}
				if (!_backup_ext_ok($rel, $exts)) {
					$skipped[] = $rel;
					continue;
				}
				$files[] = [$f->getPathname(), $rel];
			}
		}

		return ['files' => $files, 'skipped' => $skipped];
	}

	function _backup_add_parts(ZipArchive $zip, string $root, array $parts): array
	{
		$included = [];
		$skipped  = [];
		foreach ($parts as $part) {
			$collected = _backup_collect_part($root, $part);
			foreach ($collected['files'] as [$abs, $rel]) {
				$zip->addFile($abs, $rel);
			}
			$included[$part] = count($collected['files']);
			$skipped         = array_merge($skipped, $collected['skipped']);
		}
		return [$included, $skipped];
	}

	function _backup_zip_precheck(ZipArchive $zip, bool $strictTop): ?string
	{
		$allowedTop = ['config.json', 'settings.json', 'version.json', '.htaccess', 'backup-manifest.json', 'data', 'files', 'theme', 'plugins', 'private', '__MACOSX'];
		$total = 0;
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$st = $zip->statIndex($i);
			if ($st === false) return 'restore_zip_invalid';
			$total += (int) $st['size'];
			if ($total > 1073741824) return 'restore_zip_too_large';
			if ($strictTop) {
				$top = explode('/', str_replace('\\', '/', $st['name']), 2)[0];
				if (!in_array($top, $allowedTop, true)) return 'restore_zip_unknown_entries';
			}
		}
		return null;
	}

	function _backup_extract_list(ZipArchive $zip, array $parts): array
	{
		$out = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$n = (string) $zip->getNameIndex($i);
			$base = $n === 'config.json' || $n === 'settings.json' || $n === '.htaccess'
				|| strpos($n, 'data/') === 0 || strpos($n, 'files/') === 0 || strpos($n, 'theme/child_theme/') === 0;
			$themes  = in_array('themes', $parts, true) && strpos($n, 'theme/') === 0 && strpos($n, 'theme/child_theme/') !== 0;
			$plugins = in_array('plugins', $parts, true) && strpos($n, 'plugins/') === 0;
			$private = in_array('private', $parts, true) && strpos($n, 'private/') === 0;
			if ($base || $themes || $plugins || $private) $out[] = $n;
		}
		return $out;
	}

	function _backup_tree_scan(string $dir): ?string
	{
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ($it as $f) {
			if ($f->isLink()) return $f->getFilename();
			if ($f->getFilename() === '.user.ini') return $f->getFilename();
		}
		return null;
	}

	function _backup_stage_plan(string $tmp, array $parts): array
	{
		$plan = ['ok' => true, 'error' => '', 'arg' => '', 'themes' => [], 'plugins' => [], 'private' => false, 'skipped' => []];
		$fail = function (string $key, string $arg = '') use (&$plan): array {
			$plan['ok'] = false;
			$plan['error'] = $key;
			$plan['arg'] = $arg;
			return $plan;
		};

		if (in_array('themes', $parts, true) && is_dir($tmp . '/theme')) {
			foreach (scandir($tmp . '/theme') ?: [] as $d) {
				if ($d === '.' || $d === '..' || $d === 'child_theme' || $d === '__MACOSX') continue;
				$abs = $tmp . '/theme/' . $d;
				if (!is_dir($abs)) continue;
				if (!_backup_name_safe($d)) return $fail('restore_stage_bad_name', $d);
				if (in_array($d, _backup_bundled_themes(), true)) {
					$plan['skipped'][] = $d;
					continue;
				}
				$meta = is_file($abs . '/theme.json') ? json_decode((string) file_get_contents($abs . '/theme.json'), true) : null;
				if (!is_array($meta) || empty($meta['synaptik_theme']) || (($meta['folder'] ?? '') === 'default')) {
					return $fail('restore_stage_bad_theme', $d);
				}
				if (_backup_tree_scan($abs) !== null) return $fail('restore_stage_unsafe_file', $d);
				if (_backup_find_all_htaccess($abs) !== []) return $fail('restore_stage_unsafe_file', $d);
				$plan['themes'][] = $d;
			}
		}

		if (in_array('plugins', $parts, true) && is_dir($tmp . '/plugins')) {
			foreach (scandir($tmp . '/plugins') ?: [] as $d) {
				if ($d === '.' || $d === '..' || $d === '__MACOSX') continue;
				$abs = $tmp . '/plugins/' . $d;
				if (!is_dir($abs)) continue;
				if (!_backup_name_safe($d)) return $fail('restore_stage_bad_name', $d);
				$meta = is_file($abs . '/plugin.json') ? json_decode((string) file_get_contents($abs . '/plugin.json'), true) : null;
				if (!is_array($meta) || empty($meta['synaptik_plugin']) || ($meta['slug'] ?? '') !== $d) {
					return $fail('restore_stage_bad_plugin', $d);
				}
				if (!empty($meta['entry']) && (!is_string($meta['entry']) || strpos($meta['entry'], '..') !== false || !is_file($abs . '/' . $meta['entry']))) {
					return $fail('restore_stage_bad_plugin', $d);
				}
				if (_backup_tree_scan($abs) !== null) return $fail('restore_stage_unsafe_file', $d);
				foreach (_backup_find_all_htaccess($abs) as $h) {
					if (!_backup_htaccess_safe((string) file_get_contents($h))) return $fail('restore_stage_unsafe_file', $d);
				}
				$plan['plugins'][] = $d;
			}
		}

		if (in_array('private', $parts, true) && is_dir($tmp . '/private')) {
			if (_backup_tree_scan($tmp . '/private') !== null) return $fail('restore_stage_unsafe_file', 'private');
			$plan['private'] = true;
		}

		return $plan;
	}

	function _backup_find_all_htaccess(string $dir): array
	{
		$found = [];
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::LEAVES_ONLY
		);
		foreach ($it as $f) {
			if ($f->getFilename() === '.htaccess') $found[] = $f->getPathname();
		}
		return $found;
	}

	function _backup_swap_dir(string $src, string $dst): bool
	{
		$parent = dirname($dst);
		if (!is_dir($parent) && !@mkdir($parent, 0755, true)) return false;
		$new = $dst . '.restore-new-' . uniqid();
		if (!_backup_copy_dir($src, $new)) {
			_backup_remove_dir($new);
			return false;
		}
		$old = null;
		if (is_dir($dst)) {
			$old = $dst . '.restore-old-' . uniqid();
			if (!@rename($dst, $old)) {
				_backup_remove_dir($new);
				return false;
			}
		}
		if (!@rename($new, $dst)) {
			if ($old !== null) @rename($old, $dst);
			_backup_remove_dir($new);
			return false;
		}
		if ($old !== null) _backup_remove_dir($old);
		return true;
	}

	function _backup_apply_private(string $src, string $dst): bool
	{
		$exts = _backup_ext_list('private');
		$ok   = true;
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::LEAVES_ONLY
		);
		foreach ($it as $f) {
			if (!$f->isFile() || $f->isLink()) continue;
			$sub = str_replace('\\', '/', $it->getSubPathname());
			if (basename($sub) === '.htaccess') continue;
			if (!_backup_ext_ok($sub, $exts)) continue;
			if (_backup_part_volatile('private', $sub)) continue;
			$target = $dst . '/' . $sub;
			$dir    = dirname($target);
			if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
				$ok = false;
				continue;
			}
			$tmp = $target . '.restore-tmp';
			if (!@copy($f->getPathname(), $tmp) || !@rename($tmp, $target)) {
				@unlink($tmp);
				$ok = false;
			}
		}
		return $ok;
	}

	function _backup_apply_parts(string $tmp, string $root, array $plan): array
	{
		$result = ['ok' => true, 'themes' => 0, 'plugins' => 0, 'private' => false];

		foreach ($plan['themes'] as $d) {
			if (_backup_swap_dir($tmp . '/theme/' . $d, $root . '/theme/' . $d)) $result['themes']++;
			else $result['ok'] = false;
		}

		$restoredPlugins = [];
		foreach ($plan['plugins'] as $d) {
			if (_backup_swap_dir($tmp . '/plugins/' . $d, $root . '/plugins/' . $d)) {
				$result['plugins']++;
				$restoredPlugins[] = $d;
			} else {
				$result['ok'] = false;
			}
		}
		if ($restoredPlugins !== [] && function_exists('pl_load_registry') && function_exists('pl_save_registry')) {
			$registry = pl_load_registry();
			$changed  = false;
			foreach ($restoredPlugins as $d) {
				if (!empty($registry[$d]['active'])) {
					$registry[$d]['active'] = false;
					$changed = true;
				}
			}
			if ($changed && !pl_save_registry($registry)) $result['ok'] = false;
		}

		if ($plan['private']) {
			if (!is_dir($root . '/private')) @mkdir($root . '/private', 0755, true);
			if (_backup_apply_private($tmp . '/private', $root . '/private')) $result['private'] = true;
			else $result['ok'] = false;
		}

		return $result;
	}
}
