<?php
if (!defined('INCLUDED')) {
	header('HTTP/1.1 403 Forbidden');
	exit('Direct access to this file is not allowed');
}

require_once __DIR__ . '/backup-parts.php';

if (!function_exists('_backup_build_zip')) {
	function _backup_build_zip(string $root, string $zipPath, array $parts = []): bool
	{
		$parts = _backup_parts_clean($parts);
		if (!class_exists('ZipArchive')) return false;
		$zip = new ZipArchive();
		if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return false;
		if (file_exists($root . '/config.json')) $zip->addFile($root . '/config.json', 'config.json');
		if (file_exists($root . '/version.json'))  $zip->addFile($root . '/version.json',  'version.json');
		if (file_exists($root . '/.htaccess'))     $zip->addFile($root . '/.htaccess',     '.htaccess');
		$addDir = function(string $absDir, string $prefix) use ($zip): void {
			if (!is_dir($absDir)) return;
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($absDir, RecursiveDirectoryIterator::SKIP_DOTS),
				RecursiveIteratorIterator::SELF_FIRST
			);
			foreach ($it as $f) {
				$rel = $prefix . '/' . str_replace('\\', '/', $it->getSubPathname());
				$f->isDir() ? $zip->addEmptyDir($rel) : $zip->addFile($f->getRealPath(), $rel);
			}
		};
		$addDir($root . '/data',  'data');
		$addDir($root . '/files', 'files');
		$addDir($root . '/theme/child_theme', 'theme/child_theme');
		$manifest = ['format' => 1, 'created' => gmdate('c'), 'parts' => [], 'skipped' => []];
		if (file_exists($root . '/version.json')) {
			$_v = json_decode((string) file_get_contents($root . '/version.json'), true);
			$manifest['cms_version'] = is_array($_v) ? ($_v['version'] ?? '') : '';
		}
		if ($parts !== []) {
			[$included, $skipped] = _backup_add_parts($zip, $root, $parts);
			$manifest['parts']   = $included;
			$manifest['skipped'] = array_slice($skipped, 0, 200);
		}
		$zip->addFromString('backup-manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
		$zip->close();
		return file_exists($zipPath) && filesize($zipPath) > 0;
	}
}

if (!function_exists('_backup_clear_dir')) {
	function _backup_clear_dir(string $dir, bool $preserveHtaccess = true): void
	{
		if (!is_dir($dir)) return;
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($it as $f) {
			if ($preserveHtaccess && basename($f->getPathname()) === '.htaccess') continue;
			$f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
		}
	}
}

if (!function_exists('_backup_copy_dir')) {
	function _backup_copy_dir(string $src, string $dst): bool
	{
		if (!is_dir($src)) return true;
		if (!is_dir($dst)) mkdir($dst, 0755, true);
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ($it as $f) {
			$target = $dst . DIRECTORY_SEPARATOR . $it->getSubPathname();
			if ($f->isDir()) {
				if (!is_dir($target)) mkdir($target, 0755, true);
			} else {
				if (!copy($f->getRealPath(), $target)) return false;
			}
		}
		return true;
	}
}

if (!function_exists('_backup_remove_dir')) {
	function _backup_remove_dir(string $dir): void
	{
		if (!is_dir($dir)) return;
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($it as $f) {
			$f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
		}
		@rmdir($dir);
	}
}

if (!function_exists('_backup_build_core_zip')) {
	function _backup_build_core_zip(string $root, string $zipPath, string $adminFolderName): bool
	{
		if (!class_exists('ZipArchive')) return false;
		$zip = new ZipArchive();
		if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return false;

		if (file_exists($root . '/index.php')) $zip->addFile($root . '/index.php', 'index.php');

		$addDir = function(string $absDir, string $prefix, array $skipRelPrefixes = []) use ($zip): void {
			if (!is_dir($absDir)) return;
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($absDir, RecursiveDirectoryIterator::SKIP_DOTS),
				RecursiveIteratorIterator::SELF_FIRST
			);
			foreach ($it as $f) {
				$subPath = str_replace('\\', '/', $it->getSubPathname());
				foreach ($skipRelPrefixes as $skip) {
					$bareSkip = rtrim($skip, '/');
					if ($subPath === $bareSkip || strpos($subPath, $skip) === 0) continue 2;
				}
				$rel = $prefix . '/' . $subPath;
				$f->isDir() ? $zip->addEmptyDir($rel) : $zip->addFile($f->getRealPath(), $rel);
			}
		};

		$addDir($root . '/core', 'core');
		$addDir($root . '/' . $adminFolderName, 'admin', ['cache/']);

		$zip->close();
		return file_exists($zipPath) && filesize($zipPath) > 0;
	}
}