<?php
/**
 * Plugin Name: PearlGrid
 * Description: Show posts in a justified or masonry card grid. Set the layout and colors once, then paste the shortcode on any page.
 * Version: 1.7.2
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: PearlGrid
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pearlgrid
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PEARLGRID_VERSION', '1.7.2');
define('PEARLGRID_FILE', __FILE__);

add_action('admin_init', 'pearlgrid_register_setting');
add_action('admin_menu', 'pearlgrid_menu');
add_action('wp', 'pearlgrid_maybe_enqueue');
add_shortcode('pearlgrid', 'pearlgrid_shortcode');
add_action('wp_ajax_pearlgrid_load', 'pearlgrid_ajax_load');
add_action('wp_ajax_nopriv_pearlgrid_load', 'pearlgrid_ajax_load');
add_filter('posts_orderby', 'pearlgrid_posts_orderby', 10, 2);

function pearlgrid_get_arg($key) {
    if (!isset($_GET[$key])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation query arg, not a form submission.
        return '';
    }
    return sanitize_text_field(wp_unslash($_GET[$key])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation query arg, not a form submission.
}

function pearlgrid_defaults() {
    return array(
        'posts_per_page' => 6,
        'orderby' => 'date',
        'order' => 'DESC',
        'layout' => 'justified',
        'pagination' => 'load_more',
        'content_type' => 'post',
        'background' => '#f3eee6',
        'card' => '#ffffff',
        'border' => '#e3d9cc',
        'title' => '#1c1915',
        'text' => '#3f382f',
        'button' => '#1c1915',
        'button_text' => '#fbf7f1',
        'configured' => false,
    );
}

function pearlgrid_color($value, $fallback) {
    if (!is_string($value)) {
        return $fallback;
    }
    $color = sanitize_hex_color($value);
    if (!$color && preg_match('/^#([0-9a-fA-F]{3})$/', $value, $parts)) {
        $body = $parts[1];
        $color = sanitize_hex_color('#' . $body[0] . $body[0] . $body[1] . $body[1] . $body[2] . $body[2]);
    }
    return $color ? $color : $fallback;
}

function pearlgrid_normalize($input, $configured = null) {
    if (!is_array($input)) {
        $input = array();
    }
    $defaults = pearlgrid_defaults();
    $count = isset($input['posts_per_page']) ? absint($input['posts_per_page']) : 6;
    if ($count < 1) {
        $count = 6;
    }
    if ($count > 12) {
        $count = 12;
    }
    $orderby = (isset($input['orderby']) && $input['orderby'] === 'rand') ? 'rand' : 'date';
    $order = (isset($input['order']) && strtoupper((string) $input['order']) === 'ASC') ? 'ASC' : 'DESC';
    $layout = (isset($input['layout']) && $input['layout'] === 'masonry') ? 'masonry' : 'justified';
    $pagination = 'load_more';
    if (isset($input['pagination']) && in_array($input['pagination'], array('load_more', 'prev_next', 'numbers'), true)) {
        $pagination = $input['pagination'];
    }
    $content_type = 'post';
    if (isset($input['content_type']) && in_array($input['content_type'], array('post', 'page', 'media'), true)) {
        $content_type = $input['content_type'];
    }
    if ($configured === null) {
        $configured = !empty($input['configured']);
    }
    return array(
        'posts_per_page' => $count,
        'orderby' => $orderby,
        'order' => $order,
        'layout' => $layout,
        'pagination' => $pagination,
        'content_type' => $content_type,
        'background' => pearlgrid_color(isset($input['background']) ? $input['background'] : '', $defaults['background']),
        'card' => pearlgrid_color(isset($input['card']) ? $input['card'] : '', $defaults['card']),
        'border' => pearlgrid_color(isset($input['border']) ? $input['border'] : '', $defaults['border']),
        'title' => pearlgrid_color(isset($input['title']) ? $input['title'] : '', $defaults['title']),
        'text' => pearlgrid_color(isset($input['text']) ? $input['text'] : '', $defaults['text']),
        'button' => pearlgrid_color(isset($input['button']) ? $input['button'] : '', $defaults['button']),
        'button_text' => pearlgrid_color(isset($input['button_text']) ? $input['button_text'] : '', $defaults['button_text']),
        'configured' => (bool) $configured,
    );
}

function pearlgrid_slug($value, $fallback = 'grid') {
    $slug = sanitize_title(is_string($value) ? $value : '');
    $slug = substr($slug, 0, 40);
    return $slug !== '' ? $slug : $fallback;
}

function pearlgrid_unique_slug($name, $taken) {
    $base = pearlgrid_slug($name, 'grid');
    if (!in_array($base, $taken, true)) {
        return $base;
    }
    $index = 2;
    while (in_array($base . '-' . $index, $taken, true)) {
        $index++;
    }
    return substr($base . '-' . $index, 0, 40);
}

function pearlgrid_default_library() {
    $grid = pearlgrid_defaults();
    $grid['name'] = 'Main';
    return array(
        'active' => 'main',
        'grids' => array(
            'main' => $grid,
        ),
    );
}

function pearlgrid_normalize_library($input) {
    $grids = array();
    $raw = (is_array($input) && isset($input['grids']) && is_array($input['grids'])) ? $input['grids'] : array();
    foreach ($raw as $id => $grid) {
        if (!is_array($grid)) {
            continue;
        }
        $slug = pearlgrid_slug(is_string($id) ? $id : '', '');
        if ($slug === '') {
            continue;
        }
        $normalized = pearlgrid_normalize($grid, !empty($grid['configured']));
        $name = isset($grid['name']) ? sanitize_text_field((string) $grid['name']) : '';
        $normalized['name'] = $name !== '' ? $name : $slug;
        $grids[$slug] = $normalized;
        if (count($grids) >= 30) {
            break;
        }
    }
    if (!$grids) {
        return pearlgrid_default_library();
    }
    $active = (is_array($input) && isset($input['active'])) ? pearlgrid_slug((string) $input['active'], '') : '';
    if (!isset($grids[$active])) {
        $active = (string) array_key_first($grids);
    }
    return array(
        'active' => $active,
        'grids' => $grids,
    );
}

function pearlgrid_get_library() {
    $saved = get_option('pearlgrid_library');
    if (is_array($saved) && !empty($saved['grids']) && is_array($saved['grids'])) {
        return pearlgrid_normalize_library($saved);
    }
    $old = get_option('pearlgrid_settings');
    if (is_array($old)) {
        $grid = pearlgrid_normalize($old);
        $grid['name'] = 'Main';
        return array(
            'active' => 'main',
            'grids' => array(
                'main' => $grid,
            ),
        );
    }
    return pearlgrid_default_library();
}

function pearlgrid_get_settings() {
    $library = pearlgrid_get_library();
    return $library['grids'][$library['active']];
}

function pearlgrid_sanitize_library($input) {
    if (!is_array($input)) {
        return pearlgrid_get_library();
    }
    if (isset($input['grids']) && is_array($input['grids'])) {
        return pearlgrid_normalize_library($input);
    }
    $library = pearlgrid_get_library();
    $id = isset($input['grid_id']) ? pearlgrid_slug((string) $input['grid_id'], '') : '';
    if ($id === '' || !isset($library['grids'][$id])) {
        return $library;
    }
    $current = $library['grids'][$id];
    $merged = array_merge($current, $input);
    $normalized = pearlgrid_normalize($merged, true);
    $name = isset($input['name']) ? sanitize_text_field((string) $input['name']) : (isset($current['name']) ? $current['name'] : $id);
    $normalized['name'] = $name !== '' ? $name : $id;
    $library['grids'][$id] = $normalized;
    $library['active'] = $id;
    return pearlgrid_normalize_library($library);
}

function pearlgrid_create_grid() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You cannot create a grid.', 'pearlgrid'));
    }
    check_admin_referer('pearlgrid_create');
    $name = isset($_POST['grid_name']) ? sanitize_text_field(wp_unslash($_POST['grid_name'])) : '';
    if ($name === '') {
        $name = 'New grid';
    }
    $library = pearlgrid_get_library();
    $id = pearlgrid_unique_slug($name, array_keys($library['grids']));
    $grid = pearlgrid_defaults();
    $grid['name'] = $name;
    $grid['configured'] = true;
    $library['grids'][$id] = $grid;
    $library['active'] = $id;
    update_option('pearlgrid_library', pearlgrid_normalize_library($library));
    wp_safe_redirect(admin_url('admin.php?page=pearlgrid&tab=grids&created=1'));
    exit;
}

function pearlgrid_delete_grid() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You cannot delete a grid.', 'pearlgrid'));
    }
    check_admin_referer('pearlgrid_delete');
    $id = isset($_POST['grid_id']) ? pearlgrid_slug(sanitize_text_field(wp_unslash($_POST['grid_id'])), '') : '';
    $library = pearlgrid_get_library();
    if ($id !== '' && isset($library['grids'][$id]) && count($library['grids']) > 1) {
        unset($library['grids'][$id]);
        if (!isset($library['grids'][$library['active']])) {
            $library['active'] = (string) array_key_first($library['grids']);
        }
        update_option('pearlgrid_library', pearlgrid_normalize_library($library));
    }
    $active = pearlgrid_get_library()['active'];
    wp_safe_redirect(admin_url('admin.php?page=pearlgrid&tab=grids&grid=' . rawurlencode($active)));
    exit;
}

add_action('admin_post_pearlgrid_create', 'pearlgrid_create_grid');
add_action('admin_post_pearlgrid_delete', 'pearlgrid_delete_grid');

function pearlgrid_register_setting() {
    register_setting(
        'pearlgrid_group',
        'pearlgrid_library',
        array(
            'type' => 'array',
            'sanitize_callback' => 'pearlgrid_sanitize_library',
            'default' => pearlgrid_default_library(),
        )
    );
}

function pearlgrid_menu() {
    $hook = add_menu_page(
        __('PearlGrid', 'pearlgrid'),
        __('PearlGrid', 'pearlgrid'),
        'manage_options',
        'pearlgrid',
        'pearlgrid_admin_page',
        'dashicons-grid-view',
        26
    );

    add_action('admin_enqueue_scripts', function ($suffix) use ($hook) {
        if ($suffix !== $hook) {
            return;
        }
        pearlgrid_enqueue_assets();
        wp_enqueue_style(
            'pearlgrid-admin',
            plugins_url('assets/css/admin.css', PEARLGRID_FILE),
            array('pearlgrid'),
            PEARLGRID_VERSION
        );
        wp_enqueue_script(
            'pearlgrid-admin',
            plugins_url('assets/js/admin.js', PEARLGRID_FILE),
            array(),
            PEARLGRID_VERSION,
            true
        );
    });
}

function pearlgrid_admin_tabs() {
    return array(
        'grids' => __('All Grids', 'pearlgrid'),
        'posts' => __('Posts', 'pearlgrid'),
        'pagination' => __('Pagination', 'pearlgrid'),
        'layout' => __('Layout', 'pearlgrid'),
        'colors' => __('Colors', 'pearlgrid'),
        'shortcode' => __('Shortcode', 'pearlgrid'),
    );
}

function pearlgrid_admin_tab() {
    $tabs = pearlgrid_admin_tabs();
    $tab = sanitize_key(pearlgrid_get_arg('tab'));
    if ($tab === '' || !isset($tabs[$tab])) {
        return 'grids';
    }
    return $tab;
}

function pearlgrid_hidden_settings($settings, $skip) {
    $keys = array(
        'posts_per_page',
        'orderby',
        'order',
        'pagination',
        'content_type',
        'layout',
        'background',
        'card',
        'border',
        'title',
        'text',
        'button',
        'button_text',
    );
    foreach ($keys as $key) {
        if (in_array($key, $skip, true) || !isset($settings[$key])) {
            continue;
        }
        echo '<input type="hidden" name="pearlgrid_library[' . esc_attr($key) . ']" value="' . esc_attr((string) $settings[$key]) . '" />';
    }
}

function pearlgrid_admin_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $library = pearlgrid_get_library();
    $requested = pearlgrid_slug(pearlgrid_get_arg('grid'), '');
    $grid_id = ($requested !== '' && isset($library['grids'][$requested])) ? $requested : $library['active'];
    $tabs = pearlgrid_admin_tabs();
    $tab = pearlgrid_admin_tab();
    $editing = pearlgrid_get_arg('edit') === '1' && $requested !== '' && isset($library['grids'][$requested]);
    if (!$editing) {
        $tab = 'grids';
    }
    $settings = $library['grids'][$grid_id];
    $locked = sprintf(
        '[pearlgrid id="%s" per_page="%d" content_type="%s" orderby="%s" order="%s" layout="%s" pagination="%s" bg="%s" card="%s" border="%s" title="%s" text="%s" button="%s" button_text="%s"]',
        $grid_id,
        $settings['posts_per_page'],
        $settings['content_type'],
        $settings['orderby'],
        $settings['order'],
        $settings['layout'],
        $settings['pagination'],
        $settings['background'],
        $settings['card'],
        $settings['border'],
        $settings['title'],
        $settings['text'],
        $settings['button'],
        $settings['button_text']
    );
    $base = admin_url('admin.php?page=pearlgrid&grid=' . rawurlencode($grid_id));
    ?>
    <div class="wrap pearlgrid-admin">
        <h1><?php esc_html_e('PearlGrid', 'pearlgrid'); ?></h1>
        <p class="pearlgrid-admin__lead">
            <?php esc_html_e('All Grids lists every grid. Choose Edit to open the other pages for that grid.', 'pearlgrid'); ?>
        </p>
        <?php if (pearlgrid_get_arg('created') !== '') : ?>
            <div class="notice notice-success is-dismissible">
                <p><?php esc_html_e('Grid created. It is in the list below.', 'pearlgrid'); ?></p>
            </div>
        <?php endif; ?>
        <?php if (pearlgrid_get_arg('settings-updated') !== '') : ?>
            <div class="notice notice-success is-dismissible">
                <p><?php esc_html_e('Saved. The shortcode is on the Shortcode page.', 'pearlgrid'); ?></p>
            </div>
        <?php endif; ?>

        <div class="pearlgrid-admin__shell">
            <nav class="pearlgrid-admin__nav" aria-label="<?php esc_attr_e('Dashboard', 'pearlgrid'); ?>">
                <?php foreach ($tabs as $id => $label) : ?>
                    <?php
                    $open = ($id === 'grids') || $editing;
                    $href = $id === 'grids'
                        ? admin_url('admin.php?page=pearlgrid&tab=grids')
                        : add_query_arg('tab', $id, admin_url('admin.php?page=pearlgrid&grid=' . rawurlencode($grid_id) . '&edit=1'));
                    ?>
                    <?php if ($open) : ?>
                        <a class="<?php echo $tab === $id ? 'is-current' : ''; ?>" href="<?php echo esc_url($href); ?>" <?php echo $tab === $id ? 'aria-current="page"' : ''; ?>>
                            <?php echo esc_html($label); ?>
                        </a>
                    <?php else : ?>
                        <span class="is-disabled"><?php echo esc_html($label); ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>

            <div>
            <?php if ($tab === 'grids') : ?>
                <div class="pearlgrid-admin__form is-auto">
                    <h2><?php esc_html_e('All grids', 'pearlgrid'); ?></h2>
                    <p class="pearlgrid-admin__hint"><?php esc_html_e('Create a grid, then choose Edit. That opens Posts, Pagination, Layout, Colors, and Shortcode for that grid only.', 'pearlgrid'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="pearlgrid-admin__create">
                        <?php wp_nonce_field('pearlgrid_create'); ?>
                        <input type="hidden" name="action" value="pearlgrid_create" />
                        <label class="screen-reader-text" for="pearlgrid-new-name"><?php esc_html_e('New grid name', 'pearlgrid'); ?></label>
                        <input id="pearlgrid-new-name" type="text" name="grid_name" placeholder="<?php esc_attr_e('Summer posts', 'pearlgrid'); ?>" />
                        <button type="submit" class="button button-primary"><?php esc_html_e('Create grid', 'pearlgrid'); ?></button>
                    </form>
                    <ul class="pearlgrid-admin__grids">
                        <?php foreach ($library['grids'] as $id => $grid) : ?>
                            <li>
                                <div>
                                    <strong><?php echo esc_html($grid['name']); ?></strong>
                                    <code>[pearlgrid id="<?php echo esc_html($id); ?>"]</code>
                                </div>
                                <div class="pearlgrid-admin__grid-actions">
                                    <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=pearlgrid&tab=posts&edit=1&grid=' . rawurlencode($id))); ?>"><?php esc_html_e('Edit', 'pearlgrid'); ?></a>
                                    <?php if (count($library['grids']) > 1) : ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                            <?php wp_nonce_field('pearlgrid_delete'); ?>
                                            <input type="hidden" name="action" value="pearlgrid_delete" />
                                            <input type="hidden" name="grid_id" value="<?php echo esc_attr($id); ?>" />
                                            <button type="submit" class="button-link-delete"><?php esc_html_e('Delete', 'pearlgrid'); ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php else : ?>
            <form method="post" action="options.php" class="pearlgrid-admin__form">
                <?php settings_fields('pearlgrid_group'); ?>
                <input type="hidden" name="pearlgrid_library[grid_id]" value="<?php echo esc_attr($grid_id); ?>" />
                <?php if ($tab !== 'grids') : ?>
                    <input type="hidden" name="pearlgrid_library[name]" value="<?php echo esc_attr($settings['name']); ?>" />
                <?php endif; ?>

                <?php if ($tab === 'posts') : ?>
                    <?php pearlgrid_hidden_settings($settings, array('posts_per_page', 'content_type', 'orderby', 'order')); ?>
                    <h2><?php esc_html_e('Which posts appear', 'pearlgrid'); ?></h2>
                    <p class="pearlgrid-admin__hint"><?php
                    echo esc_html(
                        sprintf(
                            /* translators: 1: grid name, 2: grid id. */
                            __('Editing %1$s. Shortcode [pearlgrid id="%2$s"]', 'pearlgrid'),
                            $settings['name'],
                            $grid_id
                        )
                    );
                    ?></p>
                    <fieldset>
                        <legend><?php esc_html_e('Content type', 'pearlgrid'); ?></legend>
                        <select name="pearlgrid_library[content_type]">
                            <option value="post" <?php selected($settings['content_type'], 'post'); ?>><?php esc_html_e('Post', 'pearlgrid'); ?></option>
                            <option value="page" <?php selected($settings['content_type'], 'page'); ?>><?php esc_html_e('Pages', 'pearlgrid'); ?></option>
                            <option value="media" <?php selected($settings['content_type'], 'media'); ?>><?php esc_html_e('Media', 'pearlgrid'); ?></option>
                        </select>
                    </fieldset>
                    <fieldset>
                        <legend><?php esc_html_e('Number of posts per page', 'pearlgrid'); ?></legend>
                        <input type="number" min="1" max="12" name="pearlgrid_library[posts_per_page]" value="<?php echo esc_attr((string) $settings['posts_per_page']); ?>" />
                    </fieldset>
                    <fieldset>
                        <legend><?php esc_html_e('Post display', 'pearlgrid'); ?></legend>
                        <div class="pearlgrid-admin__choices">
                            <label>
                                <input type="radio" name="pearlgrid_library[orderby]" value="date" <?php checked($settings['orderby'], 'date'); ?> />
                                <?php esc_html_e('By date', 'pearlgrid'); ?>
                            </label>
                            <label>
                                <input type="radio" name="pearlgrid_library[orderby]" value="rand" <?php checked($settings['orderby'], 'rand'); ?> />
                                <?php esc_html_e('Random', 'pearlgrid'); ?>
                            </label>
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend><?php esc_html_e('Post order', 'pearlgrid'); ?></legend>
                        <div class="pearlgrid-admin__choices">
                            <label>
                                <input type="radio" name="pearlgrid_library[order]" value="ASC" <?php checked($settings['order'], 'ASC'); ?> />
                                <?php esc_html_e('Ascending', 'pearlgrid'); ?>
                            </label>
                            <label>
                                <input type="radio" name="pearlgrid_library[order]" value="DESC" <?php checked($settings['order'], 'DESC'); ?> />
                                <?php esc_html_e('Descending', 'pearlgrid'); ?>
                            </label>
                        </div>
                        <p class="pearlgrid-admin__hint">
                            <?php esc_html_e('Used when posts are shown by date. Ascending is oldest first. Random ignores this.', 'pearlgrid'); ?>
                        </p>
                    </fieldset>
                <?php elseif ($tab === 'pagination') : ?>
                    <?php pearlgrid_hidden_settings($settings, array('pagination')); ?>
                    <h2><?php esc_html_e('How more posts open', 'pearlgrid'); ?></h2>
                    <fieldset>
                        <div class="pearlgrid-admin__choices pearlgrid-admin__choices--stack">
                            <label>
                                <input type="radio" name="pearlgrid_library[pagination]" value="load_more" <?php checked($settings['pagination'], 'load_more'); ?> />
                                <?php esc_html_e('Load more on the same page', 'pearlgrid'); ?>
                            </label>
                            <label>
                                <input type="radio" name="pearlgrid_library[pagination]" value="prev_next" <?php checked($settings['pagination'], 'prev_next'); ?> />
                                <?php esc_html_e('Previous and next', 'pearlgrid'); ?>
                            </label>
                            <label>
                                <input type="radio" name="pearlgrid_library[pagination]" value="numbers" <?php checked($settings['pagination'], 'numbers'); ?> />
                                <?php esc_html_e('Numbers', 'pearlgrid'); ?>
                            </label>
                        </div>
                    </fieldset>
                <?php elseif ($tab === 'layout') : ?>
                    <?php pearlgrid_hidden_settings($settings, array('layout')); ?>
                    <h2><?php esc_html_e('How the cards sit', 'pearlgrid'); ?></h2>
                    <fieldset>
                        <div class="pearlgrid-admin__layout-picks">
                            <label class="pearlgrid-admin__layout-pick">
                                <input type="radio" name="pearlgrid_library[layout]" value="justified" <?php checked($settings['layout'], 'justified'); ?> />
                                <span class="pearlgrid-admin__sample is-justified" aria-hidden="true">
                                    <?php for ($sample = 0; $sample < 6; $sample++) : ?>
                                        <span><i></i><b></b><b></b></span>
                                    <?php endfor; ?>
                                </span>
                                <strong><?php esc_html_e('Justified', 'pearlgrid'); ?></strong>
                                <span class="pearlgrid-admin__layout-copy"><?php esc_html_e('Equal cards in a row. One on a phone, two on a tablet, three or four on a wider screen.', 'pearlgrid'); ?></span>
                            </label>
                            <label class="pearlgrid-admin__layout-pick">
                                <input type="radio" name="pearlgrid_library[layout]" value="masonry" <?php checked($settings['layout'], 'masonry'); ?> />
                                <span class="pearlgrid-admin__sample is-masonry" aria-hidden="true">
                                    <span><i style="height:28px"></i><i style="height:46px"></i></span>
                                    <span><i style="height:52px"></i><i style="height:22px"></i></span>
                                    <span><i style="height:18px"></i><i style="height:34px"></i><i style="height:16px"></i></span>
                                </span>
                                <strong><?php esc_html_e('Masonry', 'pearlgrid'); ?></strong>
                                <span class="pearlgrid-admin__layout-copy"><?php esc_html_e('Columns of uneven cards. Photos keep their own height and stack like a wall.', 'pearlgrid'); ?></span>
                            </label>
                        </div>
                    </fieldset>
                <?php elseif ($tab === 'colors') : ?>
                    <?php pearlgrid_hidden_settings($settings, array('background', 'card', 'border', 'title', 'text', 'button', 'button_text')); ?>
                    <h2><?php esc_html_e('Background and cards', 'pearlgrid'); ?></h2>
                    <fieldset>
                        <div class="pearlgrid-admin__colors">
                            <?php
                            $color_fields = array(
                                'background' => __('Background', 'pearlgrid'),
                                'card' => __('Card', 'pearlgrid'),
                                'border' => __('Border', 'pearlgrid'),
                                'title' => __('Title', 'pearlgrid'),
                                'text' => __('Text', 'pearlgrid'),
                                'button' => __('Button', 'pearlgrid'),
                                'button_text' => __('Button text', 'pearlgrid'),
                            );
                            foreach ($color_fields as $key => $label) :
                                ?>
                                <label class="pearlgrid-admin__color">
                                    <span><?php echo esc_html($label); ?></span>
                                    <input type="color" name="pearlgrid_library[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($settings[$key]); ?>" data-pearlgrid-color />
                                    <input type="text" value="<?php echo esc_attr($settings[$key]); ?>" maxlength="7" spellcheck="false" data-pearlgrid-hex autocomplete="off" />
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php else : ?>
                    <?php pearlgrid_hidden_settings($settings, array()); ?>
                    <h2><?php esc_html_e('Paste this on a page', 'pearlgrid'); ?></h2>
                    <p class="pearlgrid-admin__kicker"><?php esc_html_e('Shortcode', 'pearlgrid'); ?></p>
                    <label class="screen-reader-text" for="pearlgrid-shortcode"><?php esc_html_e('Shortcode', 'pearlgrid'); ?></label>
                    <input id="pearlgrid-shortcode" type="text" readonly value="<?php echo esc_attr('[pearlgrid id="' . $grid_id . '"]'); ?>" />
                    <div class="pearlgrid-admin__code-actions">
                        <button type="button" class="button button-primary" id="pearlgrid-copy"><?php esc_html_e('Copy', 'pearlgrid'); ?></button>
                    </div>
                    <p class="pearlgrid-admin__hint">
                        <?php esc_html_e('Paste this into any page, post, or text widget. This shortcode belongs only to this grid.', 'pearlgrid'); ?>
                    </p>
                    <label class="screen-reader-text" for="pearlgrid-shortcode-locked"><?php esc_html_e('Shortcode with values', 'pearlgrid'); ?></label>
                    <input id="pearlgrid-shortcode-locked" type="text" readonly value="<?php echo esc_attr($locked); ?>" />
                    <div class="pearlgrid-admin__code-actions">
                        <button type="button" class="button" id="pearlgrid-copy-locked"><?php esc_html_e('Copy with values', 'pearlgrid'); ?></button>
                    </div>
                <?php endif; ?>

                <div class="pearlgrid-admin__save">
                    <?php submit_button(__('Save', 'pearlgrid'), 'primary', 'submit', false); ?>
                </div>
            </form>
            <?php endif; ?>
            </div>
        </div>

        <h2><?php esc_html_e('Preview', 'pearlgrid'); ?></h2>
        <p class="pearlgrid-admin__hint">
            <?php esc_html_e('Published posts, using the last saved settings.', 'pearlgrid'); ?>
        </p>
        <?php echo pearlgrid_render($settings, false, $grid_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside pearlgrid_render. ?>
    </div>
    <?php
}

function pearlgrid_maybe_enqueue() {
    if (is_admin() || !is_singular()) {
        return;
    }
    $post = get_queried_object();
    if ($post instanceof WP_Post && has_shortcode($post->post_content, 'pearlgrid')) {
        pearlgrid_enqueue_assets();
    }
}

function pearlgrid_enqueue_assets() {
    wp_enqueue_style(
        'pearlgrid',
        plugins_url('assets/css/frontend.css', PEARLGRID_FILE),
        array(),
        PEARLGRID_VERSION
    );
    wp_enqueue_script(
        'pearlgrid',
        plugins_url('assets/js/frontend.js', PEARLGRID_FILE),
        array(),
        PEARLGRID_VERSION,
        true
    );
    wp_localize_script(
        'pearlgrid',
        'pearlgridData',
        array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('pearlgrid'),
            'loading' => __('Loading…', 'pearlgrid'),
            'load' => __('Load more', 'pearlgrid'),
            'end' => __('All posts shown', 'pearlgrid'),
            'error' => __('Could not load more posts.', 'pearlgrid'),
        )
    );
}

function pearlgrid_resolve_atts($atts, $saved) {
    $atts = shortcode_atts(
        array(
            'id' => '',
            'per_page' => $saved['posts_per_page'],
            'orderby' => $saved['orderby'],
            'order' => $saved['order'],
            'layout' => $saved['layout'],
            'pagination' => $saved['pagination'],
            'content_type' => $saved['content_type'],
            'bg' => $saved['background'],
            'card' => $saved['card'],
            'border' => $saved['border'],
            'title' => $saved['title'],
            'text' => $saved['text'],
            'button' => $saved['button'],
            'button_text' => $saved['button_text'],
        ),
        is_array($atts) ? $atts : array(),
        'pearlgrid'
    );
    return pearlgrid_normalize(
        array(
            'posts_per_page' => $atts['per_page'],
            'orderby' => $atts['orderby'],
            'order' => $atts['order'],
            'layout' => $atts['layout'],
            'pagination' => $atts['pagination'],
            'content_type' => $atts['content_type'],
            'background' => $atts['bg'],
            'card' => $atts['card'],
            'border' => $atts['border'],
            'title' => $atts['title'],
            'text' => $atts['text'],
            'button' => $atts['button'],
            'button_text' => $atts['button_text'],
            'configured' => true,
        ),
        true
    );
}

function pearlgrid_shortcode($atts) {
    $library = pearlgrid_get_library();
    $incoming = is_array($atts) ? $atts : array();
    $requested = isset($incoming['id']) ? pearlgrid_slug((string) $incoming['id'], '') : '';
    if ($requested !== '' && !isset($library['grids'][$requested])) {
        return '<p class="pearlgrid__empty">' . esc_html__('That PearlGrid does not exist.', 'pearlgrid') . '</p>';
    }
    $id = $requested !== '' ? $requested : $library['active'];
    $saved = $library['grids'][$id];
    pearlgrid_enqueue_assets();
    return pearlgrid_render(pearlgrid_resolve_atts($atts, $saved), true, $id);
}

function pearlgrid_render($settings, $fresh_seed, $id = 'main') {
    $page = 1;
    $seed = 1;
    if ($settings['pagination'] !== 'load_more') {
        $page = pearlgrid_requested_page($id);
    }
    if ($settings['orderby'] === 'rand') {
        $seed = pearlgrid_requested_seed($fresh_seed, $settings['pagination'] !== 'load_more', $id);
    }
    $query = pearlgrid_query($settings, $page, $seed);
    $uid = wp_unique_id('pearlgrid-');
    $html = pearlgrid_cards_markup($query);
    $total = max(1, (int) $query->max_num_pages);
    if ($page > $total) {
        $page = $total;
    }
    $has_more = $page < (int) $query->max_num_pages;
    wp_reset_postdata();

    ob_start();
    ?>
    <div
        class="pearlgrid-wrap"
        style="<?php echo esc_attr(pearlgrid_color_style($settings)); ?>"
        data-grid="<?php echo esc_attr($id); ?>"
        data-page="<?php echo esc_attr((string) $page); ?>"
        data-per-page="<?php echo esc_attr((string) $settings['posts_per_page']); ?>"
        data-orderby="<?php echo esc_attr($settings['orderby']); ?>"
        data-order="<?php echo esc_attr($settings['order']); ?>"
        data-seed="<?php echo esc_attr((string) $seed); ?>"
        data-layout="<?php echo esc_attr($settings['layout']); ?>"
        data-pagination="<?php echo esc_attr($settings['pagination']); ?>"
    >
        <div class="pearlgrid<?php echo $settings['layout'] === 'masonry' ? ' is-masonry' : ' is-justified'; ?>" id="<?php echo esc_attr($uid); ?>" role="list">
            <?php
            if ($html === '') {
                echo '<p class="pearlgrid__empty">' . esc_html__('No posts to show yet.', 'pearlgrid') . '</p>';
            } else {
                echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside pearlgrid_card.
            }
            ?>
        </div>
        <?php
        if ($html !== '') {
            echo pearlgrid_pagination_nav($settings, $page, $total, $seed, $uid, $has_more, $id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside pearlgrid_pagination_nav.
        }
        ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

function pearlgrid_query_key($id, $suffix) {
    return 'pearlgrid_' . str_replace('-', '_', $id) . '_' . $suffix;
}

function pearlgrid_requested_page($id = 'main') {
    $page = absint(pearlgrid_get_arg(pearlgrid_query_key($id, 'page')));
    if ($page < 1) {
        return 1;
    }
    if ($page > 500) {
        return 500;
    }
    return $page;
}

function pearlgrid_requested_seed($fresh, $from_url, $id = 'main') {
    if ($from_url) {
        $seed = absint(pearlgrid_get_arg(pearlgrid_query_key($id, 'seed')));
        if ($seed > 0) {
            return $seed;
        }
    }
    return $fresh ? wp_rand(1, 999999999) : 1;
}

function pearlgrid_page_link($page, $seed, $id = 'main') {
    $page_key = pearlgrid_query_key($id, 'page');
    $seed_key = pearlgrid_query_key($id, 'seed');
    $url = remove_query_arg(array($page_key, $seed_key));
    $args = array();
    if ($page > 1) {
        $args[$page_key] = $page;
    }
    if ($seed > 1) {
        $args[$seed_key] = $seed;
    }
    if (!empty($args)) {
        $url = add_query_arg($args, $url);
    }
    return $url;
}

function pearlgrid_page_items($current, $total) {
    if ($total <= 7) {
        return range(1, $total);
    }
    $items = array(1);
    $start = max(2, $current - 1);
    $end = min($total - 1, $current + 1);
    if ($start > 2) {
        $items[] = 'gap';
    }
    for ($i = $start; $i <= $end; $i++) {
        $items[] = $i;
    }
    if ($end < $total - 1) {
        $items[] = 'gap';
    }
    $items[] = $total;
    return $items;
}

function pearlgrid_pagination_nav($settings, $page, $total, $seed, $uid, $has_more, $id = 'main') {
    if ($settings['pagination'] === 'load_more') {
        if (!$has_more) {
            return '<p class="pearlgrid__end">' . esc_html__('All posts shown', 'pearlgrid') . '</p>';
        }
        return '<div class="pearlgrid__more"><button type="button" class="pearlgrid__load" aria-controls="' . esc_attr($uid) . '">' . esc_html__('Load more', 'pearlgrid') . '</button></div>';
    }

    $html = '<nav class="pearlgrid__pages" aria-label="' . esc_attr__('Posts', 'pearlgrid') . '">';
    $html .= pearlgrid_page_control(__('Previous', 'pearlgrid'), $page > 1 ? pearlgrid_page_link($page - 1, $seed, $id) : '', $page <= 1, false, 'prev');
    if ($settings['pagination'] === 'numbers') {
        foreach (pearlgrid_page_items($page, $total) as $item) {
            if ($item === 'gap') {
                $html .= '<span class="pearlgrid__gap" aria-hidden="true">…</span>';
                continue;
            }
            $number = (int) $item;
            $html .= pearlgrid_page_control((string) $number, pearlgrid_page_link($number, $seed, $id), false, $number === $page, '');
        }
    }
    $html .= pearlgrid_page_control(__('Next', 'pearlgrid'), $page < $total ? pearlgrid_page_link($page + 1, $seed, $id) : '', $page >= $total, false, 'next');
    $html .= '</nav>';
    return $html;
}

function pearlgrid_page_control($label, $url, $disabled, $current, $rel) {
    if ($disabled) {
        return '<span class="pearlgrid__page is-disabled">' . esc_html($label) . '</span>';
    }
    if ($current) {
        return '<span class="pearlgrid__page is-current" aria-current="page">' . esc_html($label) . '</span>';
    }
    $rel_attr = $rel !== '' ? ' rel="' . esc_attr($rel) . '"' : '';
    return '<a class="pearlgrid__page" href="' . esc_url($url) . '"' . $rel_attr . '>' . esc_html($label) . '</a>';
}

function pearlgrid_color_style($settings) {
    $map = array(
        '--pg-bg' => $settings['background'],
        '--pg-card' => $settings['card'],
        '--pg-border' => $settings['border'],
        '--pg-title' => $settings['title'],
        '--pg-text' => $settings['text'],
        '--pg-btn' => $settings['button'],
        '--pg-btn-text' => $settings['button_text'],
    );
    $parts = array();
    foreach ($map as $name => $color) {
        $parts[] = $name . ':' . $color;
    }
    return implode(';', $parts);
}

function pearlgrid_query($settings, $page, $seed) {
    $type = isset($settings['content_type']) ? $settings['content_type'] : 'post';
    $args = array(
        'post_type' => 'post',
        'post_status' => 'publish',
        'posts_per_page' => $settings['posts_per_page'],
        'paged' => max(1, absint($page)),
        'ignore_sticky_posts' => true,
    );
    if ($type === 'page') {
        $args['post_type'] = 'page';
    } elseif ($type === 'media') {
        $args['post_type'] = 'attachment';
        $args['post_status'] = 'inherit';
        $args['post_mime_type'] = 'image';
    }
    if ($settings['orderby'] === 'rand') {
        $args['orderby'] = 'date';
        $args['pearlgrid_rand_seed'] = max(1, absint($seed));
    } else {
        $args['orderby'] = 'date';
        $args['order'] = $settings['order'];
    }
    return new WP_Query($args);
}

function pearlgrid_posts_orderby($orderby, $query) {
    if (!($query instanceof WP_Query)) {
        return $orderby;
    }
    $seed = absint($query->get('pearlgrid_rand_seed'));
    if ($seed < 1) {
        return $orderby;
    }
    return 'RAND(' . $seed . ')';
}

function pearlgrid_cards_markup($query) {
    $html = '';
    if (!($query instanceof WP_Query) || empty($query->posts)) {
        return $html;
    }
    foreach ($query->posts as $post) {
        if ($post instanceof WP_Post) {
            $html .= pearlgrid_card($post);
        }
    }
    return $html;
}

function pearlgrid_card($post) {
    $permalink = get_permalink($post);
    $title = get_the_title($post);
    $excerpt = pearlgrid_excerpt($post);
    $thumb_id = get_post_thumbnail_id($post);
    if (!$thumb_id && $post->post_type === 'attachment' && wp_attachment_is_image($post)) {
        $thumb_id = $post->ID;
    }
    $aspect = 1.4;
    $media = '';

    if ($thumb_id) {
        $src = wp_get_attachment_image_src($thumb_id, 'medium_large');
        if (is_array($src) && !empty($src[2])) {
            $aspect = (float) $src[1] / (float) $src[2];
        }
        $alt = get_post_meta($thumb_id, '_wp_attachment_image_alt', true);
        if (!is_string($alt) || $alt === '') {
            $alt = $title;
        }
        $image = wp_get_attachment_image(
            $thumb_id,
            'medium_large',
            false,
            array(
                'class' => 'pearlgrid-card__img',
                'alt' => $alt,
                'loading' => 'lazy',
                'decoding' => 'async',
            )
        );
        $media = '<a class="pearlgrid-card__media" href="' . esc_url($permalink) . '">' . $image . '</a>';
    } else {
        $label = __('Note', 'pearlgrid');
        $categories = get_the_category($post->ID);
        if (is_array($categories) && isset($categories[0]->name) && $categories[0]->name !== '') {
            $label = $categories[0]->name;
        }
        $media = '<div class="pearlgrid-card__media pearlgrid-card__media--empty"><span class="pearlgrid-card__kicker">' . esc_html($label) . '</span></div>';
    }

    $aspect = pearlgrid_clamp_aspect($aspect);
    $date_attr = get_the_date('c', $post);
    $date_label = get_the_date('', $post);

    $html = '<article class="pearlgrid-card" role="listitem" data-aspect="' . esc_attr((string) $aspect) . '">';
    $html .= $media;
    $html .= '<div class="pearlgrid-card__body">';
    if ($date_label) {
        $html .= '<time class="pearlgrid-card__date" datetime="' . esc_attr($date_attr) . '">' . esc_html($date_label) . '</time>';
    }
    $html .= '<h2 class="pearlgrid-card__title"><a href="' . esc_url($permalink) . '">' . esc_html($title) . '</a></h2>';
    if ($excerpt !== '') {
        $html .= '<p class="pearlgrid-card__excerpt">' . esc_html($excerpt) . '</p>';
    }
    $html .= '<a class="pearlgrid-card__more" href="' . esc_url($permalink) . '">' . esc_html__('Read more', 'pearlgrid') . '</a>';
    $html .= '</div></article>';
    return $html;
}

function pearlgrid_clamp_aspect($aspect) {
    $aspect = (float) $aspect;
    if ($aspect <= 0) {
        $aspect = 1.4;
    }
    if ($aspect < 1.12) {
        $aspect = 1.12;
    }
    if ($aspect > 1.9) {
        $aspect = 1.9;
    }
    return $aspect;
}

function pearlgrid_excerpt($post) {
    $raw = strip_shortcodes($post->post_content);
    $raw = wp_strip_all_tags($raw);
    $raw = preg_replace('/\s+/u', ' ', (string) $raw);
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    $words = preg_split('/\s+/u', $raw, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($words) || count($words) === 0) {
        return '';
    }
    if (count($words) > 30) {
        return implode(' ', array_slice($words, 0, 25)) . '…';
    }
    return implode(' ', $words);
}

function pearlgrid_ajax_load() {
    check_ajax_referer('pearlgrid', 'nonce');
    $page = isset($_POST['page']) ? absint(wp_unslash($_POST['page'])) : 1;
    if ($page < 1) {
        $page = 1;
    }
    if ($page > 40) {
        $page = 40;
    }
    $seed = isset($_POST['seed']) ? absint(wp_unslash($_POST['seed'])) : 1;
    if ($seed < 1) {
        $seed = 1;
    }
    $grid_id = isset($_POST['grid']) ? pearlgrid_slug(sanitize_text_field(wp_unslash($_POST['grid'])), '') : '';
    $library = pearlgrid_get_library();
    if ($grid_id === '' || !isset($library['grids'][$grid_id])) {
        wp_send_json_error(array('message' => 'grid'), 400);
    }
    $settings = $library['grids'][$grid_id];
    $query = pearlgrid_query($settings, $page, $seed);
    $html = pearlgrid_cards_markup($query);
    $has_more = $page < (int) $query->max_num_pages;
    wp_reset_postdata();
    wp_send_json_success(
        array(
            'html' => $html,
            'hasMore' => $has_more,
        )
    );
}
