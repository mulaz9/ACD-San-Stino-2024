<?php

add_action('wp_nav_menu_item_custom_fields', 'acd_menu_item_separator_field', 10, 2);
add_action('wp_update_nav_menu_item', 'acd_save_menu_item_separator', 10, 2);
add_filter('nav_menu_css_class', 'acd_menu_item_separator_class', 10, 2);

function acd_menu_item_separator_field($item_id, $item)
{
    $value = get_post_meta($item_id, '_menu_item_separator', true);
    ?>
    <p class="field-separator description description-wide">
        <label for="edit-menu-item-separator-<?php echo esc_attr($item_id); ?>">
            <input type="checkbox"
                id="edit-menu-item-separator-<?php echo esc_attr($item_id); ?>"
                name="menu-item-separator[<?php echo esc_attr($item_id); ?>]"
                value="1" <?php checked($value, '1'); ?> />
            <?php echo esc_html('Separatore'); ?>
        </label>
    </p>
    <?php
}

function acd_save_menu_item_separator($menu_id, $menu_item_db_id)
{
    if (isset($_POST['menu-item-separator'][$menu_item_db_id])) {
        update_post_meta($menu_item_db_id, '_menu_item_separator', '1');
    } else {
        delete_post_meta($menu_item_db_id, '_menu_item_separator');
    }
}

function acd_menu_item_separator_class($classes, $item)
{
    if (get_post_meta($item->ID, '_menu_item_separator', true) === '1') {
        $classes[] = 'separator';
    }

    return $classes;
}
