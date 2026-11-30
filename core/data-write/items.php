<?php

function sl_unique_file_slug(string $type, string $effectiveSlug): string
{
    $fileSlug = $effectiveSlug !== '' ? $effectiveSlug : ($type . '-' . time());
    $base     = $fileSlug;
    $n        = 2;
    while (file_exists(sl_item_path($type, $fileSlug))) {
        $fileSlug = $base . '-' . $n++;
    }
    return $fileSlug;
}

function sl_admin_save_item(string $type, string $fileSlug, array $item): bool
{
    sl_admin_ensure_dirs();

    // _file is an index-only field — never persisted inside item files
    unset($item['_file']);

    $item = pl_apply_filter('item_before_save', $item, $type, $fileSlug);

    $path = sl_item_path($type, $fileSlug);
    return _sl_write_json($path, $item);
}

function sl_admin_delete_item(string $type, string $fileSlug): bool
{
    if ($fileSlug === '') return false;
    $path = sl_item_path($type, $fileSlug);
    if (!file_exists($path)) return true; // already gone
    return unlink($path);
}


function sl_slug_redirects_merge(array $map, string $oldPath, string $newPath, int $limit = 2000): array
{
    if ($oldPath === '' || $newPath === '' || $oldPath === $newPath) return $map;
    foreach ($map as $from => $to) {
        if ($to === $oldPath) $map[$from] = $newPath;
    }
    unset($map[$newPath]);
    unset($map[$oldPath]);
    $map[$oldPath] = $newPath;
    return array_slice($map, -$limit, null, true);
}

function sl_admin_update_slug_redirects(callable $change): bool
{
    $file = sl_slug_redirects_path();
    $lock = fopen($file . '.lock', 'c');
    if ($lock === false) return false;
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        return false;
    }
    $ok = _sl_write_json($file, $change(sl_slug_redirects_load()));
    flock($lock, LOCK_UN);
    fclose($lock);
    return $ok;
}

function sl_admin_record_slug_redirect(string $oldPath, string $newPath): bool
{
    if ($oldPath === '' || $newPath === '' || $oldPath === $newPath) return false;
    return sl_admin_update_slug_redirects(fn(array $map) => sl_slug_redirects_merge($map, $oldPath, $newPath));
}

function sl_admin_remove_slug_redirect(string $from): bool
{
    return sl_admin_update_slug_redirects(function (array $map) use ($from): array {
        unset($map[$from]);
        return $map;
    });
}

function sl_admin_clear_slug_redirects(): bool
{
    return sl_admin_update_slug_redirects(fn(array $map): array => []);
}
