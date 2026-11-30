<?php
if (!defined('INCLUDED')) {
	header('HTTP/1.1 403 Forbidden');
	exit('Direct access to this file is not allowed');
}

$appSettings  = admin_load_config();
$contentTypes = sl_all_type_slugs();
$useCustom    = !empty($appSettings['use_custom_menu']);

function menu_builder_row_html(array $item, $index)
{
	$type     = (string) ($item['type'] ?? '');
	$label    = (string) ($item['label'] ?? '');
	$url      = (string) ($item['url'] ?? '');
	$id       = (string) ($item['id'] ?? '');
	$parentId = (string) ($item['parent_id'] ?? '');
	$name     = 'menu[' . (int) $index . ']';

	$kind = '';
	if (!empty($item['tag_slug'])) {
		$kind = 'tag';
	} elseif (!empty($item['category_slug'])) {
		$kind = 'category';
	} elseif ($type === 'content') {
		$kind = (($item['content_type'] ?? '') === 'list') ? 'list' : 'content';
	} elseif ($type !== '') {
		$kind = 'link';
	}
	$kindLabels = [
		'link'     => __t('menu_kind_link'),
		'content'  => __t('menu_kind_content'),
		'list'     => __t('content_list'),
		'tag'      => __t('tag'),
		'category' => __t('category'),
	];

	$btn = static function (string $class, string $icon, string $key): string {
		return '<button type="button" class="menu-item-btn ' . $class . '" title="' . hsc(__t($key)) . '" aria-label="' . hsc(__t($key)) . '">'
			. admin_icon($icon, '', 16) . '</button>';
	};

	$html  = '<li class="menu-item" data-id="' . hsc($id) . '">';
	$html .= '<span class="menu-item-handle">' . admin_icon('grip', '', 18) . '</span>';
	$html .= '<div class="menu-item-main"><span class="menu-item-title">' . hsc($label) . '</span><span class="menu-item-url">' . hsc($url) . '</span></div>';
	$html .= '<span class="menu-item-kind">' . hsc($kindLabels[$kind] ?? '') . '</span>';
	$html .= '<div class="menu-item-controls">';
	$html .= $btn('outdent-menu-item', 'outdent', 'menu_outdent');
	$html .= $btn('indent-menu-item', 'indent', 'menu_indent');
	$html .= $btn('edit-menu-item', 'writing', 'edit');
	$html .= $btn('remove-menu-item', 'trash', 'remove');
	$html .= '</div>';
	$html .= '<input type="hidden" name="' . $name . '[type]" value="' . hsc($type) . '">';
	$html .= '<input type="hidden" name="' . $name . '[label]" value="' . hsc($label) . '">';
	$html .= '<input type="hidden" name="' . $name . '[url]" value="' . hsc($url) . '">';
	$html .= '<input type="hidden" name="' . $name . '[id]" value="' . hsc($id) . '">';
	$html .= '<input type="hidden" name="' . $name . '[parent_id]" value="' . hsc($parentId) . '">';
	$html .= '<input type="hidden" name="' . $name . '[target]" value="' . hsc((string) ($item['target'] ?? '')) . '">';
	if ($type === 'content' && isset($item['content_type']) && isset($item['content_slug'])) {
		$html .= '<input type="hidden" name="' . $name . '[content_type]" value="' . hsc($item['content_type']) . '">';
		$html .= '<input type="hidden" name="' . $name . '[content_slug]" value="' . hsc($item['content_slug']) . '">';
	}
	if (($item['content_type'] ?? '') === 'list') {
		$html .= '<input type="hidden" name="' . $name . '[label_auto]" value="' . (!empty($item['label_auto']) ? '1' : '0') . '">';
	}
	if (isset($item['tag_slug'])) {
		$html .= '<input type="hidden" name="' . $name . '[tag_slug]" value="' . hsc($item['tag_slug']) . '">';
	}
	if (isset($item['category_slug'])) {
		$html .= '<input type="hidden" name="' . $name . '[category_slug]" value="' . hsc($item['category_slug']) . '">';
	}
	return $html . '</li>';
}

$menuRows = !empty($appSettings['main_menu']) && is_array($appSettings['main_menu']) ? array_values($appSettings['main_menu']) : [];
?>
<form method="post" action="index.php?action=menu_builder">
	<input type="hidden" name="csrf_token" value="<?php echo hsc($_SESSION['csrf_token'] ?? ''); ?>">
	<input type="hidden" name="save_menu" value="1">
	<div class="mb-card">
		<div class="mb-head">
			<div class="mb-head-text">
				<h3><?php _e('menu_navigation'); ?></h3>
				<p class="help-text"><?php _e('use_custom_menu_help'); ?></p>
			</div>
			<label class="admin-toggle">
				<input type="checkbox" name="use_custom_menu" id="use_custom_menu" <?php echo $useCustom ? 'checked' : ''; ?>>
				<span class="admin-toggle-track"><span class="admin-toggle-thumb"></span></span>
				<span class="admin-toggle-label"><?php _e('use_custom_menu'); ?></span>
			</label>
		</div>

		<div class="mb-pane" id="default-menu-settings" <?php echo $useCustom ? 'hidden' : ''; ?>>
			<h4><?php _e('default_menu_settings'); ?></h4>
			<p class="help-text"><?php _e('default_menu_help'); ?></p>
			<div class="form-group">
				<label for="default_menu_style"><?php _e('menu_style'); ?>:</label>
				<select id="default_menu_style" name="default_menu_style">
					<option value="flat"    <?php echo (!isset($appSettings['default_menu_style']) || $appSettings['default_menu_style'] === 'flat')    ? 'selected' : ''; ?>><?php _e('menu_style_flat'); ?></option>
					<option value="grouped" <?php echo (isset($appSettings['default_menu_style']) && $appSettings['default_menu_style'] === 'grouped') ? 'selected' : ''; ?>><?php _e('menu_style_grouped'); ?></option>
				</select>
				<p class="help-text"><?php _e('menu_style_help'); ?></p>
			</div>
			<div class="form-group">
				<label for="default_menu_order"><?php _e('menu_sort'); ?>:</label>
				<select id="default_menu_order" name="default_menu_order">
					<option value="alphabetical" <?php echo (!isset($appSettings['default_menu_order']) || $appSettings['default_menu_order'] === 'alphabetical') ? 'selected' : ''; ?>><?php _e('menu_sort_alpha'); ?></option>
					<option value="date_desc"    <?php echo (isset($appSettings['default_menu_order']) && $appSettings['default_menu_order'] === 'date_desc')    ? 'selected' : ''; ?>><?php _e('menu_sort_date_desc'); ?></option>
					<option value="date_asc"     <?php echo (isset($appSettings['default_menu_order']) && $appSettings['default_menu_order'] === 'date_asc')     ? 'selected' : ''; ?>><?php _e('menu_sort_date_asc'); ?></option>
					<option value="menu_order"   <?php echo (isset($appSettings['default_menu_order']) && $appSettings['default_menu_order'] === 'menu_order')   ? 'selected' : ''; ?>><?php _e('menu_sort_manual'); ?></option>
				</select>
			</div>
		</div>

		<div class="mb-pane" id="custom-menu-builder" <?php echo $useCustom ? '' : 'hidden'; ?>>
			<div class="mb-toolbar">
				<button type="button" class="btn btn-outline btn-sm" id="add-custom-link"><?php echo admin_icon('link', '', 16); ?><?php _e('add_custom_link'); ?></button>
				<button type="button" class="btn btn-outline btn-sm" id="add-content-link"><?php echo admin_icon('page', '', 16); ?><?php _e('add_content_link'); ?></button>
			</div>

			<p class="help-text mb-hint"><?php _e('menu_builder_hint'); ?></p>
			<ul id="menu-items" class="menu-items">
				<?php foreach ($menuRows as $index => $menuItem) {
					echo menu_builder_row_html($menuItem, $index);
				} ?>
			</ul>
			<div id="no-menu-items" class="message info" <?php echo $menuRows ? 'hidden' : ''; ?>>
				<?php _e('no_menu_items'); ?>
			</div>
			<template id="menu-item-template"><?php echo menu_builder_row_html([], 0); ?></template>
		</div>

		<div class="mb-foot">
			<button type="submit" class="btn btn-primary btn-lg"><?php echo admin_icon('save', '', 18); ?><?php _e('save_menu_btn'); ?></button>
		</div>
	</div>
</form>

<div id="custom-link-modal" class="menu-modal">
	<div class="menu-modal-content">
		<h3 class="menu-modal-title"><?php _e('add_custom_link'); ?></h3>
		<div class="form-group">
			<label for="custom-label"><?php _e('menu_label'); ?>:</label>
			<input type="text" id="custom-label" placeholder="<?php _e('link_text'); ?>" autocomplete="off">
		</div>
		<div class="form-group">
			<label for="custom-url"><?php _e('link_url'); ?>:</label>
			<input type="text" id="custom-url" placeholder="https://example.com" autocomplete="off">
		</div>
		<div class="form-group">
			<label for="custom-parent-menu"><?php _e('parent_menu_item'); ?>:</label>
			<select id="custom-parent-menu">
				<option value=""><?php _e('menu_parent_none'); ?></option>
			</select>
		</div>
		<div class="form-group">
			<label class="checkbox-label">
				<input type="checkbox" id="custom-link-new-tab">
				<?php _e('open_in_new_tab'); ?>
			</label>
		</div>
		<div class="menu-modal-footer">
			<button type="button" class="btn btn-neutral menu-modal-cancel"><?php _e('cancel'); ?></button>
			<button type="button" class="btn btn-primary" id="add-custom-link-btn"><?php _e('add_to_menu'); ?></button>
		</div>
	</div>
</div>

<div id="content-link-modal" class="menu-modal">
	<div class="menu-modal-content">
		<h3 class="menu-modal-title"><?php _e('add_content_link'); ?></h3>
		<div class="form-group">
			<label for="content-type"><?php _e('content_type'); ?>:</label>
			<select id="content-type">
				<option value=""><?php _e('select_type'); ?></option>
				<?php foreach ($contentTypes as $type): ?>
				<option value="<?php echo $type; ?>"><?php echo hsc(sl_type_label($type, false)); ?></option>
				<?php endforeach; ?>
				<option value="contentlist"><?php _e('content_list'); ?></option>
				<option value="tag" data-url-slug="<?php echo hsc(admin_front_url_slug('tag')); ?>"><?php _e('tag'); ?></option>
				<option value="category" data-url-slug="<?php echo hsc(admin_front_url_slug('category')); ?>"><?php _e('category'); ?></option>
			</select>
		</div>
		<div id="contentlist-options" class="form-group" hidden>
			<label for="contentlist-type"><?php _e('list_type'); ?>:</label>
			<select id="contentlist-type">
				<?php foreach ($contentTypes as $type): ?>
				<option value="<?php echo $type; ?>" data-plural-slug="<?php echo hsc(sl_type_url_slug($type, true)); ?>"><?php echo hsc(sl_type_label($type, true)); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div id="content-items" class="form-group" hidden></div>
		<div class="form-group">
			<label for="content-label"><?php _e('menu_label_optional'); ?>:</label>
			<input type="text" id="content-label" placeholder="<?php _e('menu_label_placeholder'); ?>" autocomplete="off">
		</div>
		<div class="form-group">
			<label for="content-parent-menu"><?php _e('parent_menu_item'); ?>:</label>
			<select id="content-parent-menu">
				<option value=""><?php _e('menu_parent_none'); ?></option>
			</select>
		</div>
		<div class="form-group">
			<label class="checkbox-label">
				<input type="checkbox" id="content-link-new-tab">
				<?php _e('open_in_new_tab'); ?>
			</label>
		</div>
		<div class="menu-modal-footer">
			<button type="button" class="btn btn-neutral menu-modal-cancel"><?php _e('cancel'); ?></button>
			<button type="button" class="btn btn-primary" id="add-content-link-btn"><?php _e('add_to_menu'); ?></button>
		</div>
	</div>
</div>

<div id="edit-menu-modal" class="menu-modal">
	<div class="menu-modal-content">
		<h3 class="menu-modal-title"><?php _e('edit_menu_item_title'); ?></h3>
		<input type="hidden" id="edit-menu-id" value="">
		<div class="form-group">
			<label for="edit-menu-label"><?php _e('menu_label'); ?>:</label>
			<input type="text" id="edit-menu-label" autocomplete="off">
		</div>
		<div class="form-group" id="edit-menu-url-container">
			<label for="edit-menu-url"><?php _e('link_url'); ?>:</label>
			<input type="text" id="edit-menu-url" autocomplete="off">
		</div>
		<div class="form-group">
			<label class="checkbox-label">
				<input type="checkbox" id="edit-menu-new-tab">
				<?php _e('open_in_new_tab'); ?>
			</label>
		</div>
		<div class="form-group">
			<label for="edit-parent-menu"><?php _e('parent_menu_item'); ?>:</label>
			<select id="edit-parent-menu">
				<option value=""><?php _e('menu_parent_none'); ?></option>
			</select>
		</div>
		<div class="menu-modal-footer">
			<button type="button" class="btn btn-neutral menu-modal-cancel"><?php _e('cancel'); ?></button>
			<button type="button" class="btn btn-primary" id="save-menu-item-btn"><?php _e('save_changes'); ?></button>
		</div>
	</div>
</div>
