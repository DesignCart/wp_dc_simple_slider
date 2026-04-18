<?php
/**
 * Plugin Name: Design Cart Simple Slider
 * Description: Zarzadzanie sliderami i slajdami dla strony WordPress.
 * Version: 1.0.0
 * Author: Design Cart
 * Text Domain: dc-simple-slider
 */

if (! defined('ABSPATH')) {
    exit;
}

final class DC_Simple_Slider
{
    const OPTION_KEY = 'dcss_settings';

    public function __construct()
    {
        add_action('init', [$this, 'register_post_types']);
        add_shortcode('dc_simple_slider', [$this, 'render_slider_shortcode']);
        add_action('admin_menu', [$this, 'register_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_front_assets']);
        add_action('admin_post_dcss_save_slider', [$this, 'save_slider']);
        add_action('admin_post_dcss_save_slide', [$this, 'save_slide']);
        add_action('admin_post_dcss_copy_slider', [$this, 'copy_slider']);
        add_action('admin_post_dcss_copy_slide', [$this, 'copy_slide']);
        add_action('admin_post_dcss_delete_slider', [$this, 'delete_slider']);
        add_action('admin_post_dcss_delete_slide', [$this, 'delete_slide']);
        add_action('wp_ajax_dcss_search_slides', [$this, 'ajax_search_slides']);
    }

    public function enqueue_front_assets(): void
    {
        $settings = wp_parse_args((array) get_option(self::OPTION_KEY, []), ['load_owl_cdn' => 1, 'load_jquery' => 0]);
        wp_enqueue_style('dcss-front', plugin_dir_url(__FILE__) . 'assets/front.css', [], '1.0.0');
        if ((int) $settings['load_jquery'] === 1) {
            wp_enqueue_script('jquery');
        }
        if ((int) $settings['load_owl_cdn'] === 1) {
            wp_enqueue_style('owl-carousel', 'https://cdn.jsdelivr.net/npm/owl.carousel@2.3.4/dist/assets/owl.carousel.min.css', [], '2.3.4');
            wp_enqueue_script('owl-carousel', 'https://cdn.jsdelivr.net/npm/owl.carousel@2.3.4/dist/owl.carousel.min.js', ['jquery'], '2.3.4', true);
        }
    }

    public function register_post_types(): void
    {
        register_post_type('dc_slider', [
            'label' => 'Slidery',
            'public' => false,
            'show_ui' => false,
            'supports' => ['title'],
        ]);

        register_post_type('dc_slide', [
            'label' => 'Slajdy',
            'public' => false,
            'show_ui' => false,
            'supports' => ['title', 'editor', 'thumbnail'],
        ]);
    }

    public function register_admin_menu(): void
    {
        add_menu_page(
            __('Simple Slider', 'dc-simple-slider'),
            __('Simple Slider', 'dc-simple-slider'),
            'manage_options',
            'dcss',
            [$this, 'render_slider_list_page'],
            'dashicons-images-alt2',
            58
        );

        add_submenu_page('dcss', __('Slidery', 'dc-simple-slider'), __('Slidery', 'dc-simple-slider'), 'manage_options', 'dcss', [$this, 'render_slider_list_page']);
        add_submenu_page('dcss', __('Slajdy', 'dc-simple-slider'), __('Slajdy', 'dc-simple-slider'), 'manage_options', 'dcss-slides', [$this, 'render_slide_list_page']);
        add_submenu_page('dcss', __('Ustawienia', 'dc-simple-slider'), __('Ustawienia', 'dc-simple-slider'), 'manage_options', 'dcss-settings', [$this, 'render_settings_page']);
    }

    public function enqueue_admin_assets(string $hook): void
    {
        if (strpos($hook, 'dcss') === false) {
            return;
        }

        wp_enqueue_style('wp-color-picker');
        wp_enqueue_media();
        wp_enqueue_script('jquery-ui-sortable');
        wp_enqueue_style('dcss-admin', plugin_dir_url(__FILE__) . 'assets/admin.css', [], '1.0.0');
        wp_enqueue_script('dcss-admin', plugin_dir_url(__FILE__) . 'assets/admin.js', ['jquery', 'wp-color-picker', 'jquery-ui-sortable'], '1.0.0', true);
        wp_localize_script('dcss-admin', 'dcssAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('dcss_search_slides'),
            'searchMinChars' => 3,
        ]);
    }

    private function slider_status_label(int $post_id): string
    {
        return (bool) get_post_meta($post_id, '_dcss_enabled', true) ? 'Włączony' : 'Wyłączony';
    }

    public function render_slider_list_page(): void
    {
        if (isset($_GET['action']) && in_array($_GET['action'], ['new', 'edit'], true)) {
            $this->render_slider_form_page();
            return;
        }

        $sliders = get_posts([
            'post_type' => 'dc_slider',
            'post_status' => ['publish', 'draft'],
            'numberposts' => -1,
            'orderby' => 'date',
            'order' => 'DESC',
        ]);
        ?>
        <div class="wrap dcss-wrap">
            <h1 class="wp-heading-inline">Slidery</h1>
            <a class="page-title-action" href="<?php echo esc_url(admin_url('admin.php?page=dcss&action=new')); ?>">Dodaj Slider</a>
            <hr class="wp-header-end" />
            <table class="widefat striped dcss-table">
                <thead><tr><th>Nazwa</th><th>Shortcode</th><th>Data utworzenia</th><th>Status publikacji</th><th>Akcje</th></tr></thead>
                <tbody>
                <?php if (empty($sliders)) : ?>
                    <tr><td colspan="5">Brak sliderów.</td></tr>
                <?php else : foreach ($sliders as $slider) : ?>
                    <tr>
                        <td><?php echo esc_html($slider->post_title ?: '(bez nazwy)'); ?></td>
                        <td><code>[dc_simple_slider id="<?php echo (int) $slider->ID; ?>"]</code></td>
                        <td><?php echo esc_html(get_the_date('Y-m-d H:i', $slider)); ?></td>
                        <td><?php echo esc_html($this->slider_status_label((int) $slider->ID)); ?></td>
                        <td class="dcss-actions">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=dcss&action=edit&id=' . (int) $slider->ID)); ?>" title="Edytuj"><span class="dashicons dashicons-edit"></span></a>
                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dcss_copy_slider&id=' . (int) $slider->ID), 'dcss_copy_slider_' . (int) $slider->ID)); ?>" title="Kopiuj"><span class="dashicons dashicons-admin-page"></span></a>
                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dcss_delete_slider&id=' . (int) $slider->ID), 'dcss_delete_slider_' . (int) $slider->ID)); ?>" title="Usuń" onclick="return confirm('Usunąć slider?');"><span class="dashicons dashicons-trash"></span></a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function render_slider_form_page(): void
    {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $slider = $id ? get_post($id) : null;
        $title = $slider ? $slider->post_title : '';
        $enabled = (bool) get_post_meta($id, '_dcss_enabled', true);
        $selected_slides = array_filter(array_map('intval', (array) get_post_meta($id, '_dcss_selected_slides', true)));
        $appearance = (array) get_post_meta($id, '_dcss_appearance', true);

        $available = get_posts([
            'post_type' => 'dc_slide',
            'post_status' => ['publish', 'draft'],
            'numberposts' => 20,
            'post__not_in' => $selected_slides,
            'orderby' => 'date',
            'order' => 'DESC',
        ]);
        $selected_posts = [];
        foreach ($selected_slides as $slide_id) {
            $p = get_post($slide_id);
            if ($p && $p->post_type === 'dc_slide') {
                $selected_posts[] = $p;
            }
        }
        ?>
        <div class="wrap dcss-wrap">
            <h1><?php echo $id ? 'Edytuj slider' : 'Dodaj slider'; ?></h1>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('dcss_save_slider'); ?>
                <input type="hidden" name="action" value="dcss_save_slider" />
                <input type="hidden" name="slider_id" value="<?php echo (int) $id; ?>" />
                <div class="dcss-tabs">
                    <button type="button" class="dcss-tab-link is-active" data-tab="dcss-tab-general">Ogólne</button>
                    <button type="button" class="dcss-tab-link" data-tab="dcss-tab-slides">Slajdy</button>
                    <button type="button" class="dcss-tab-link" data-tab="dcss-tab-appearance">Wygląd</button>
                </div>
                <div id="dcss-tab-general" class="dcss-tab-panel is-active">
                    <table class="form-table">
                        <tr><th><label for="dcss_slider_title">Nazwa slidera</label></th><td><input id="dcss_slider_title" name="title" type="text" class="regular-text" value="<?php echo esc_attr($title); ?>" required /></td></tr>
                        <tr><th>Włącz/wyłącz</th><td><label class="dcss-switch"><input type="checkbox" name="enabled" value="1" <?php checked($enabled); ?> /><span class="dcss-slider-toggle"></span></label></td></tr>
                    </table>
                </div>
                <div id="dcss-tab-slides" class="dcss-tab-panel">
                    <div class="dcss-panel">
                        <h3>Wybrane slajdy (przeciągnij, aby sortować)</h3>
                        <div class="dcss-cards dcss-selected-cards dcss-sortable" id="dcss-selected-slides"><?php foreach ($selected_posts as $post) { $this->render_slide_card($post, true); } ?></div>
                    </div>
                    <div class="dcss-panel">
                        <div class="dcss-panel-header"><h3>Dostępne slajdy</h3><input type="search" id="dcss-slide-search" placeholder="Wpisz min. 3 znaki" /></div>
                        <div class="dcss-cards dcss-available-cards dcss-sortable" id="dcss-available-slides"><?php foreach ($available as $post) { $this->render_slide_card($post, false); } ?></div>
                    </div>
                    <input type="hidden" id="dcss_selected_slides_input" name="selected_slides" value="<?php echo esc_attr(implode(',', $selected_slides)); ?>" />
                </div>
                <div id="dcss-tab-appearance" class="dcss-tab-panel"><?php $this->render_appearance_fields($appearance); ?></div>
                <?php submit_button('Zapisz slider'); ?>
            </form>
        </div>
        <?php
    }

    private function render_appearance_fields(array $appearance): void
    {
        $defaults = ['bg_color' => '#ffffff', 'show_nav' => '0', 'nav_size' => '42', 'nav_bg' => '#000000', 'nav_bg_hover' => '#333333', 'nav_border' => '#000000', 'nav_border_hover' => '#333333', 'nav_text' => '#ffffff', 'nav_text_hover' => '#f5f5f5', 'nav_font_size' => '16', 'speed' => '5000', 'show_pagination' => '1', 'pagination_color' => '#222222', 'container_width' => '100', 'container_unit' => '%'];
        $v = wp_parse_args($appearance, $defaults);
        ?>
        <table class="form-table">
            <tr><th>Szerokość kontenera slidera</th><td class="dcss-grid-fields"><label>Wartość <input type="number" min="1" name="appearance[container_width]" value="<?php echo esc_attr($v['container_width']); ?>" /></label><label>Jednostka <select name="appearance[container_unit]"><option value="%" <?php selected((string) $v['container_unit'], '%'); ?>>%</option><option value="px" <?php selected((string) $v['container_unit'], 'px'); ?>>px</option></select></label></td></tr>
            <tr><th>Tło slidera</th><td><span class="dcss-field-label">Kolor tła slidera</span><input class="dcss-color" type="text" name="appearance[bg_color]" value="<?php echo esc_attr($v['bg_color']); ?>" /></td></tr>
            <tr><th>Nawigacja prev/next</th><td><input type="hidden" name="appearance[show_nav]" value="0" /><label class="dcss-switch-row"><span>Widoczna</span><span class="dcss-switch"><input type="checkbox" name="appearance[show_nav]" value="1" <?php checked('1', (string) $v['show_nav']); ?> /><span class="dcss-slider-toggle"></span></span></label></td></tr>
            <tr><th>Ustawienia przycisków nawigacji</th><td class="dcss-grid-fields">
                <label>Wielkość przycisków (px) <input type="number" name="appearance[nav_size]" value="<?php echo esc_attr($v['nav_size']); ?>" /></label>
                <div><span class="dcss-field-label">Kolor tła przycisku nawigacji (normalny)</span><input class="dcss-color" type="text" name="appearance[nav_bg]" value="<?php echo esc_attr($v['nav_bg']); ?>" /></div>
                <div><span class="dcss-field-label">Kolor tła przycisku nawigacji (hover)</span><input class="dcss-color" type="text" name="appearance[nav_bg_hover]" value="<?php echo esc_attr($v['nav_bg_hover']); ?>" /></div>
                <div><span class="dcss-field-label">Kolor obramowania przycisku nawigacji (normalny)</span><input class="dcss-color" type="text" name="appearance[nav_border]" value="<?php echo esc_attr($v['nav_border']); ?>" /></div>
                <div><span class="dcss-field-label">Kolor obramowania przycisku nawigacji (hover)</span><input class="dcss-color" type="text" name="appearance[nav_border_hover]" value="<?php echo esc_attr($v['nav_border_hover']); ?>" /></div>
                <div><span class="dcss-field-label">Kolor ikony/tekstu nawigacji (normalny)</span><input class="dcss-color" type="text" name="appearance[nav_text]" value="<?php echo esc_attr($v['nav_text']); ?>" /></div>
                <div><span class="dcss-field-label">Kolor ikony/tekstu nawigacji (hover)</span><input class="dcss-color" type="text" name="appearance[nav_text_hover]" value="<?php echo esc_attr($v['nav_text_hover']); ?>" /></div>
                <label>Wielkość czcionki (px) <input type="number" name="appearance[nav_font_size]" value="<?php echo esc_attr($v['nav_font_size']); ?>" /></label>
            </td></tr>
            <tr><th>Prędkość działania (ms)</th><td><input type="number" name="appearance[speed]" value="<?php echo esc_attr($v['speed']); ?>" /></td></tr>
            <tr><th>Paginacja</th><td><input type="hidden" name="appearance[show_pagination]" value="0" /><label class="dcss-switch-row"><span>Widoczna</span><span class="dcss-switch"><input type="checkbox" name="appearance[show_pagination]" value="1" <?php checked('1', (string) $v['show_pagination']); ?> /><span class="dcss-slider-toggle"></span></span></label><br /><br /><span class="dcss-field-label">Kolor paginacji</span><input class="dcss-color" type="text" name="appearance[pagination_color]" value="<?php echo esc_attr($v['pagination_color']); ?>" /></td></tr>
        </table>
        <?php
    }

    private function render_slide_card(WP_Post $post, bool $selected): void
    {
        $desktop_image = (string) get_post_meta($post->ID, '_dcss_img_desktop', true);
        $thumb = $desktop_image ?: get_the_post_thumbnail_url($post, 'thumbnail');
        if (! $thumb) {
            $thumb = 'https://via.placeholder.com/90x60?text=Slide';
        }
        ?>
        <div class="dcss-slide-card" data-slide-id="<?php echo (int) $post->ID; ?>">
            <img src="<?php echo esc_url($thumb); ?>" alt="" />
            <div>
                <strong><?php echo esc_html($post->post_title ?: '(bez tytułu)'); ?></strong>
                <div class="dcss-meta"><?php echo esc_html(get_the_date('Y-m-d', $post)); ?> | ID: <?php echo (int) $post->ID; ?></div>
                <?php if (! $selected) : ?><small>Przeciągnij do góry</small><?php endif; ?>
            </div>
        </div>
        <?php
    }

    public function save_slider(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Brak uprawnień.');
        }
        check_admin_referer('dcss_save_slider');
        $id = isset($_POST['slider_id']) ? (int) $_POST['slider_id'] : 0;
        $post_data = ['post_type' => 'dc_slider', 'post_title' => sanitize_text_field($_POST['title'] ?? ''), 'post_status' => 'publish'];
        $id = $id > 0 ? wp_update_post(array_merge($post_data, ['ID' => $id]), true) : wp_insert_post($post_data, true);
        if (is_wp_error($id)) {
            wp_die('Nie udało się zapisać slidera.');
        }
        update_post_meta($id, '_dcss_enabled', isset($_POST['enabled']) ? 1 : 0);
        $selected = sanitize_text_field($_POST['selected_slides'] ?? '');
        update_post_meta($id, '_dcss_selected_slides', array_values(array_filter(array_map('intval', explode(',', $selected)))));
        $appearance = (array) ($_POST['appearance'] ?? []);
        $appearance_clean = [];
        foreach ($appearance as $k => $value) {
            $appearance_clean[sanitize_key($k)] = sanitize_text_field((string) $value);
        }
        update_post_meta($id, '_dcss_appearance', $appearance_clean);
        wp_safe_redirect(admin_url('admin.php?page=dcss&saved=1'));
        exit;
    }

    public function render_slide_list_page(): void
    {
        if (isset($_GET['action']) && in_array($_GET['action'], ['new', 'edit'], true)) {
            $this->render_slide_form_page();
            return;
        }
        $slides = get_posts(['post_type' => 'dc_slide', 'post_status' => ['publish', 'draft'], 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC']);
        ?>
        <div class="wrap dcss-wrap">
            <h1 class="wp-heading-inline">Slajdy</h1>
            <a class="page-title-action" href="<?php echo esc_url(admin_url('admin.php?page=dcss-slides&action=new')); ?>">Dodaj slajd</a>
            <hr class="wp-header-end" />
            <table class="widefat striped dcss-table">
                <thead><tr><th>Obraz</th><th>Tytuł</th><th>CTA Link</th><th>Data utworzenia</th><th>Akcje</th></tr></thead>
                <tbody>
                <?php if (empty($slides)) : ?>
                    <tr><td colspan="5">Brak slajdów.</td></tr>
                <?php else : foreach ($slides as $slide) : $desktop_img = get_post_meta($slide->ID, '_dcss_img_desktop', true); ?>
                    <tr>
                        <td><?php if ($desktop_img) : ?><img src="<?php echo esc_url($desktop_img); ?>" class="dcss-thumb" alt="" /><?php endif; ?></td>
                        <td><?php echo esc_html($slide->post_title ?: '(bez tytułu)'); ?></td>
                        <td><?php echo esc_html((string) get_post_meta($slide->ID, '_dcss_cta_url', true)); ?></td>
                        <td><?php echo esc_html(get_the_date('Y-m-d H:i', $slide)); ?></td>
                        <td class="dcss-actions">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=dcss-slides&action=edit&id=' . (int) $slide->ID)); ?>" title="Edytuj"><span class="dashicons dashicons-edit"></span></a>
                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dcss_copy_slide&id=' . (int) $slide->ID), 'dcss_copy_slide_' . (int) $slide->ID)); ?>" title="Kopiuj"><span class="dashicons dashicons-admin-page"></span></a>
                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dcss_delete_slide&id=' . (int) $slide->ID), 'dcss_delete_slide_' . (int) $slide->ID)); ?>" title="Usuń" onclick="return confirm('Usunąć slajd?');"><span class="dashicons dashicons-trash"></span></a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function render_slide_form_page(): void
    {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $slide = $id ? get_post($id) : null;
        $stored_title_html = (string) get_post_meta($id, '_dcss_title_html', true);
        $title = $stored_title_html !== '' ? $stored_title_html : ($slide ? $slide->post_title : '');
        $content = $slide ? $slide->post_content : '';
        $img_desktop = (string) get_post_meta($id, '_dcss_img_desktop', true);
        $img_tablet = (string) get_post_meta($id, '_dcss_img_tablet', true);
        $img_mobile = (string) get_post_meta($id, '_dcss_img_mobile', true);
        $heading_tag = (string) get_post_meta($id, '_dcss_heading_tag', true);
        $cta_text = (string) get_post_meta($id, '_dcss_cta_text', true);
        $cta_url = (string) get_post_meta($id, '_dcss_cta_url', true);
        $typography = (array) get_post_meta($id, '_dcss_typography', true);
        $layout = (array) get_post_meta($id, '_dcss_layout', true);
        ?>
        <div class="wrap dcss-wrap">
            <h1><?php echo $id ? 'Edytuj slajd' : 'Dodaj slajd'; ?></h1>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('dcss_save_slide'); ?>
                <input type="hidden" name="action" value="dcss_save_slide" />
                <input type="hidden" name="slide_id" value="<?php echo (int) $id; ?>" />
                <table class="form-table"><tr><th>Tytuł slajdu</th><td><input type="text" name="title" class="regular-text" value="<?php echo esc_attr($title); ?>" required /><p class="description">Dozwolone: &lt;b&gt;, &lt;strong&gt;, &lt;em&gt;, &lt;i&gt;, &lt;br&gt;, &lt;span&gt;</p></td></tr></table>
                <h2>Obrazy</h2>
                <?php $this->render_media_field('desktop', 'Obraz desktop', $img_desktop); ?>
                <?php $this->render_media_field('tablet', 'Obraz tablet', $img_tablet); ?>
                <?php $this->render_media_field('mobile', 'Obraz mobile', $img_mobile); ?>
                <h2>Treść slajdu</h2>
                <table class="form-table">
                    <tr><th>Tag nagłówka</th><td><select name="heading_tag"><?php foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $h) : ?><option value="<?php echo esc_attr($h); ?>" <?php selected($heading_tag ?: 'h2', $h); ?>><?php echo esc_html(strtoupper($h)); ?></option><?php endforeach; ?></select></td></tr>
                    <tr><th>Opis slajdu</th><td><?php wp_editor($content, 'dcss_slide_content', ['textarea_name' => 'content']); ?></td></tr>
                    <tr><th>CTA</th><td class="dcss-grid-fields"><label>Tekst przycisku <input type="text" name="cta_text" value="<?php echo esc_attr($cta_text); ?>" /></label><label>URL przycisku <input type="text" name="cta_url" value="<?php echo esc_attr($cta_url); ?>" placeholder="#" /></label></td></tr>
                </table>
                <h2>Typografia i kolory</h2>
                <?php $this->render_typography_fields($typography); ?>
                <h2>Ustawienia per urządzenie</h2>
                <?php $this->render_device_settings_fields($layout); ?>
                <?php submit_button('Zapisz slajd'); ?>
            </form>
        </div>
        <?php
    }

    private function render_device_settings_fields(array $layout): void
    {
        $devices = ['desktop' => 'Desktop', 'tablet' => 'Tablet', 'mobile' => 'Mobile'];
        ?>
        <div class="dcss-device-tabs">
            <button type="button" class="dcss-device-tab-link is-active" data-device-tab="dcss-device-desktop">Desktop</button>
            <button type="button" class="dcss-device-tab-link" data-device-tab="dcss-device-tablet">Tablet</button>
            <button type="button" class="dcss-device-tab-link" data-device-tab="dcss-device-mobile">Mobile</button>
        </div>
        <?php
        foreach ($devices as $device => $label) {
            $position = (int) ($layout[$device . '_position'] ?? 5);
            $width = (int) ($layout[$device . '_width'] ?? 50);
            $unit = (string) ($layout[$device . '_unit'] ?? '%');
            $align = (string) ($layout[$device . '_align'] ?? 'left');
            $title_size = (int) ($layout[$device . '_title_size'] ?? ($device === 'mobile' ? 24 : 36));
            $desc_size = (int) ($layout[$device . '_desc_size'] ?? ($device === 'mobile' ? 14 : 16));
            $btn_size = (int) ($layout[$device . '_btn_size'] ?? 15);
            ?>
            <div id="dcss-device-<?php echo esc_attr($device); ?>" class="dcss-device-tab-panel<?php echo $device === 'desktop' ? ' is-active' : ''; ?>">
            <div class="dcss-layout-section">
                <h3><?php echo esc_html($label); ?></h3>
                <h4>Rozmiary czcionek</h4>
                <div class="dcss-grid-fields">
                    <label>Tytuł (px) <input type="number" min="1" name="layout[<?php echo esc_attr($device); ?>_title_size]" value="<?php echo esc_attr((string) $title_size); ?>" /></label>
                    <label>Opis (px) <input type="number" min="1" name="layout[<?php echo esc_attr($device); ?>_desc_size]" value="<?php echo esc_attr((string) $desc_size); ?>" /></label>
                    <label>Button CTA (px) <input type="number" min="1" name="layout[<?php echo esc_attr($device); ?>_btn_size]" value="<?php echo esc_attr((string) $btn_size); ?>" /></label>
                </div>
                <h4>Pozycja kontentu</h4>
                <div class="dcss-layout-grid">
                    <?php for ($i = 1; $i <= 9; $i++) : ?>
                        <label class="dcss-layout-cell">
                            <input type="radio" name="layout[<?php echo esc_attr($device); ?>_position]" value="<?php echo (int) $i; ?>" <?php checked($position, $i); ?> />
                            <span><?php echo (int) $i; ?></span>
                        </label>
                    <?php endfor; ?>
                </div>
                <div class="dcss-grid-fields">
                    <label>Szerokość kontenera treści <input type="number" min="1" name="layout[<?php echo esc_attr($device); ?>_width]" value="<?php echo esc_attr((string) $width); ?>" /></label>
                    <label>Jednostka <select name="layout[<?php echo esc_attr($device); ?>_unit]"><option value="%" <?php selected($unit, '%'); ?>>%</option><option value="px" <?php selected($unit, 'px'); ?>>px</option></select></label>
                    <label>Wyrównanie <select name="layout[<?php echo esc_attr($device); ?>_align]"><option value="left" <?php selected($align, 'left'); ?>>Do lewej</option><option value="center" <?php selected($align, 'center'); ?>>Wyśrodkowane</option></select></label>
                </div>
            </div>
            </div>
            <?php
        }
    }

    private function render_media_field(string $key, string $label, string $value): void
    {
        ?>
        <table class="form-table">
            <tr><th><?php echo esc_html($label); ?></th><td><input class="regular-text dcss-media-input" type="text" name="img_<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>" /><button class="button dcss-media-btn" type="button">Wybierz obraz</button><?php if ($value) : ?><div><img src="<?php echo esc_url($value); ?>" class="dcss-thumb" alt="" /></div><?php endif; ?></td></tr>
        </table>
        <?php
    }

    private function render_typography_fields(array $t): void
    {
        $defaults = ['title_weight' => '700', 'title_upper' => '0', 'title_color' => '#ffffff', 'desc_weight' => '400', 'desc_upper' => '0', 'desc_color' => '#ffffff', 'btn_weight' => '600', 'btn_upper' => '1', 'btn_color' => '#ffffff', 'btn_hover' => '#ffffff', 'btn_bg' => '#111111', 'btn_bg_hover' => '#000000'];
        $v = wp_parse_args($t, $defaults);
        ?>
        <table class="form-table">
            <tr>
                <th>Tytuł</th>
                <td class="dcss-grid-fields">
                    <label>Grubość <input type="number" name="typography[title_weight]" value="<?php echo esc_attr($v['title_weight']); ?>" /></label>
                    <div><span class="dcss-field-label">Uppercase</span><input type="hidden" name="typography[title_upper]" value="0" /><label class="dcss-switch"><input type="checkbox" name="typography[title_upper]" value="1" <?php checked('1', (string) $v['title_upper']); ?> /><span class="dcss-slider-toggle"></span></label></div>
                    <div><span class="dcss-field-label">Kolor tekstu tytułu</span><input class="dcss-color" type="text" name="typography[title_color]" value="<?php echo esc_attr($v['title_color']); ?>" /></div>
                </td>
            </tr>
            <tr>
                <th>Opis</th>
                <td class="dcss-grid-fields">
                    <label>Grubość <input type="number" name="typography[desc_weight]" value="<?php echo esc_attr($v['desc_weight']); ?>" /></label>
                    <div><span class="dcss-field-label">Uppercase</span><input type="hidden" name="typography[desc_upper]" value="0" /><label class="dcss-switch"><input type="checkbox" name="typography[desc_upper]" value="1" <?php checked('1', (string) $v['desc_upper']); ?> /><span class="dcss-slider-toggle"></span></label></div>
                    <div><span class="dcss-field-label">Kolor tekstu opisu</span><input class="dcss-color" type="text" name="typography[desc_color]" value="<?php echo esc_attr($v['desc_color']); ?>" /></div>
                </td>
            </tr>
            <tr>
                <th>Przycisk CTA</th>
                <td class="dcss-grid-fields">
                    <label>Grubość <input type="number" name="typography[btn_weight]" value="<?php echo esc_attr($v['btn_weight']); ?>" /></label>
                    <div><span class="dcss-field-label">Uppercase</span><input type="hidden" name="typography[btn_upper]" value="0" /><label class="dcss-switch"><input type="checkbox" name="typography[btn_upper]" value="1" <?php checked('1', (string) $v['btn_upper']); ?> /><span class="dcss-slider-toggle"></span></label></div>
                    <div><span class="dcss-field-label">Kolor tekstu CTA (normalny)</span><input class="dcss-color" type="text" name="typography[btn_color]" value="<?php echo esc_attr($v['btn_color']); ?>" /></div>
                    <div><span class="dcss-field-label">Kolor tekstu CTA (hover)</span><input class="dcss-color" type="text" name="typography[btn_hover]" value="<?php echo esc_attr($v['btn_hover']); ?>" /></div>
                    <div><span class="dcss-field-label">Kolor tła CTA (normalny)</span><input class="dcss-color" type="text" name="typography[btn_bg]" value="<?php echo esc_attr($v['btn_bg']); ?>" /></div>
                    <div><span class="dcss-field-label">Kolor tła CTA (hover)</span><input class="dcss-color" type="text" name="typography[btn_bg_hover]" value="<?php echo esc_attr($v['btn_bg_hover']); ?>" /></div>
                </td>
            </tr>
        </table>
        <?php
    }

    public function save_slide(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Brak uprawnień.');
        }
        check_admin_referer('dcss_save_slide');
        $id = isset($_POST['slide_id']) ? (int) $_POST['slide_id'] : 0;
        $allowed_title_tags = [
            'b' => [],
            'strong' => [],
            'em' => [],
            'i' => [],
            'br' => [],
            'span' => ['class' => [], 'style' => []],
        ];
        $raw_title = (string) ($_POST['title'] ?? '');
        $title_html = wp_kses(wp_unslash($raw_title), $allowed_title_tags);
        $post_data = ['post_type' => 'dc_slide', 'post_title' => sanitize_text_field(wp_strip_all_tags($title_html)), 'post_content' => wp_kses_post($_POST['content'] ?? ''), 'post_status' => 'publish'];
        $id = $id > 0 ? wp_update_post(array_merge($post_data, ['ID' => $id]), true) : wp_insert_post($post_data, true);
        if (is_wp_error($id)) {
            wp_die('Nie udało się zapisać slajdu.');
        }
        $fields = ['_dcss_img_desktop' => 'img_desktop', '_dcss_img_tablet' => 'img_tablet', '_dcss_img_mobile' => 'img_mobile', '_dcss_heading_tag' => 'heading_tag', '_dcss_cta_text' => 'cta_text', '_dcss_cta_url' => 'cta_url'];
        foreach ($fields as $meta_key => $request_key) {
            update_post_meta($id, $meta_key, sanitize_text_field((string) ($_POST[$request_key] ?? '')));
        }
        update_post_meta($id, '_dcss_title_html', $title_html);
        $typography = (array) ($_POST['typography'] ?? []);
        $typography_clean = [];
        foreach ($typography as $k => $value) {
            $typography_clean[sanitize_key($k)] = sanitize_text_field((string) $value);
        }
        update_post_meta($id, '_dcss_typography', $typography_clean);
        $layout = (array) ($_POST['layout'] ?? []);
        $layout_clean = [];
        foreach ($layout as $k => $value) {
            $layout_clean[sanitize_key($k)] = sanitize_text_field((string) $value);
        }
        update_post_meta($id, '_dcss_layout', $layout_clean);
        wp_safe_redirect(admin_url('admin.php?page=dcss-slides&saved=1'));
        exit;
    }

    public function copy_slider(): void { $this->copy_post('dc_slider', 'dcss_copy_slider_', 'dcss'); }
    public function copy_slide(): void { $this->copy_post('dc_slide', 'dcss_copy_slide_', 'dcss-slides'); }
    public function delete_slider(): void { $this->delete_post('dc_slider', 'dcss_delete_slider_', 'dcss'); }
    public function delete_slide(): void { $this->delete_post('dc_slide', 'dcss_delete_slide_', 'dcss-slides'); }

    private function copy_post(string $post_type, string $nonce_prefix, string $redirect_page): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Brak uprawnień.');
        }
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        check_admin_referer($nonce_prefix . $id);
        $post = get_post($id);
        if (! $post || $post->post_type !== $post_type) {
            wp_die('Niepoprawny element do kopiowania.');
        }
        $new_id = wp_insert_post(['post_type' => $post_type, 'post_title' => $post->post_title . ' (kopia)', 'post_content' => $post->post_content, 'post_status' => 'publish']);
        if ($new_id) {
            foreach (get_post_meta($id) as $key => $values) {
                foreach ((array) $values as $value) {
                    add_post_meta($new_id, $key, maybe_unserialize($value));
                }
            }
        }
        wp_safe_redirect(admin_url('admin.php?page=' . $redirect_page));
        exit;
    }

    private function delete_post(string $post_type, string $nonce_prefix, string $redirect_page): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Brak uprawnień.');
        }
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        check_admin_referer($nonce_prefix . $id);
        $post = get_post($id);
        if ($post && $post->post_type === $post_type) {
            wp_trash_post($id);
        }
        wp_safe_redirect(admin_url('admin.php?page=' . $redirect_page));
        exit;
    }

    public function render_settings_page(): void
    {
        if (isset($_POST['dcss_settings_nonce']) && wp_verify_nonce(sanitize_text_field($_POST['dcss_settings_nonce']), 'dcss_save_settings') && current_user_can('manage_options')) {
            update_option(self::OPTION_KEY, ['load_owl_cdn' => isset($_POST['load_owl_cdn']) ? 1 : 0, 'load_jquery' => isset($_POST['load_jquery']) ? 1 : 0]);
            echo '<div class="notice notice-success is-dismissible"><p>Ustawienia zapisane.</p></div>';
        }
        $settings = wp_parse_args((array) get_option(self::OPTION_KEY, []), ['load_owl_cdn' => 1, 'load_jquery' => 0]);
        ?>
        <div class="wrap dcss-wrap">
            <h1>Ustawienia</h1>
            <form method="post">
                <?php wp_nonce_field('dcss_save_settings', 'dcss_settings_nonce'); ?>
                <table class="form-table">
                    <tr><th>Ładować Owl Carousel z CDN</th><td><label class="dcss-switch"><input type="checkbox" name="load_owl_cdn" value="1" <?php checked(1, (int) $settings['load_owl_cdn']); ?> /><span class="dcss-slider-toggle"></span></label></td></tr>
                    <tr><th>Ładować jQuery</th><td><label class="dcss-switch"><input type="checkbox" name="load_jquery" value="1" <?php checked(1, (int) $settings['load_jquery']); ?> /><span class="dcss-slider-toggle"></span></label></td></tr>
                </table>
                <?php submit_button('Zapisz ustawienia'); ?>
            </form>
        </div>
        <?php
    }

    public function ajax_search_slides(): void
    {
        check_ajax_referer('dcss_search_slides', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Brak uprawnień.'], 403);
        }
        $query = sanitize_text_field($_GET['q'] ?? '');
        if (mb_strlen($query) < 3) {
            wp_send_json_success(['items' => []]);
        }
        $exclude_ids = array_filter(array_map('intval', explode(',', sanitize_text_field((string) ($_GET['exclude'] ?? '')))));
        $posts = get_posts(['post_type' => 'dc_slide', 'post_status' => ['publish', 'draft'], 's' => $query, 'numberposts' => 20, 'post__not_in' => $exclude_ids]);
        $items = [];
        foreach ($posts as $p) {
            $desktop_image = (string) get_post_meta($p->ID, '_dcss_img_desktop', true);
            $thumb = $desktop_image ?: get_the_post_thumbnail_url($p, 'thumbnail');
            if (! $thumb) {
                $thumb = 'https://via.placeholder.com/90x60?text=Slide';
            }
            $items[] = ['id' => (int) $p->ID, 'title' => $p->post_title ?: '(bez tytułu)', 'date' => get_the_date('Y-m-d', $p), 'thumb' => $thumb];
        }
        wp_send_json_success(['items' => $items]);
    }

    public function render_slider_shortcode(array $atts): string
    {
        $atts = shortcode_atts(['id' => 0], $atts, 'dc_simple_slider');
        $slider_id = (int) $atts['id'];
        if ($slider_id <= 0 || ! get_post($slider_id)) {
            return '';
        }

        $enabled = (bool) get_post_meta($slider_id, '_dcss_enabled', true);
        if (! $enabled) {
            return '';
        }

        $slide_ids = array_filter(array_map('intval', (array) get_post_meta($slider_id, '_dcss_selected_slides', true)));
        if (empty($slide_ids)) {
            return '';
        }

        $appearance = wp_parse_args((array) get_post_meta($slider_id, '_dcss_appearance', true), [
            'bg_color' => '#ffffff',
            'show_nav' => '1',
            'show_pagination' => '1',
            'speed' => '5000',
            'container_width' => '100',
            'container_unit' => '%',
        ]);

        $container_width = max(1, (int) $appearance['container_width']);
        $container_unit = ((string) $appearance['container_unit'] === 'px') ? 'px' : '%';
        $wrapper_style = ($container_unit === 'px')
            ? 'max-width: ' . $container_width . 'px; width: 100%; margin: 0 auto;'
            : 'width: ' . $container_width . '%; margin: 0 auto;';

        $uid = 'dcss-slider-' . $slider_id . '-' . wp_rand(100, 999);
        ob_start();
        ?>
        <div class="dcss-front-slider-wrap" style="<?php echo esc_attr($wrapper_style); ?>">
        <div id="<?php echo esc_attr($uid); ?>" class="dcss-front-slider owl-carousel" style="background: <?php echo esc_attr($appearance['bg_color']); ?>;">
            <?php foreach ($slide_ids as $slide_id) : $slide = get_post($slide_id); if (! $slide) { continue; } ?>
                <?php
                $layout = wp_parse_args((array) get_post_meta($slide_id, '_dcss_layout', true), [
                    'desktop_position' => '5', 'desktop_width' => '50', 'desktop_unit' => '%', 'desktop_align' => 'left',
                    'tablet_position' => '5', 'tablet_width' => '60', 'tablet_unit' => '%', 'tablet_align' => 'left',
                    'mobile_position' => '8', 'mobile_width' => '90', 'mobile_unit' => '%', 'mobile_align' => 'left',
                ]);
                $pos_d = $this->position_vars((int) $layout['desktop_position']);
                $pos_t = $this->position_vars((int) $layout['tablet_position']);
                $pos_m = $this->position_vars((int) $layout['mobile_position']);
                $width_d = $this->width_vars((int) $layout['desktop_width'], (string) $layout['desktop_unit']);
                $width_t = $this->width_vars((int) $layout['tablet_width'], (string) $layout['tablet_unit']);
                $width_m = $this->width_vars((int) $layout['mobile_width'], (string) $layout['mobile_unit']);
                $typography = wp_parse_args((array) get_post_meta($slide_id, '_dcss_typography', true), [
                    'title_weight' => '700',
                    'title_upper' => '0',
                    'title_color' => '#ffffff',
                    'desc_weight' => '400',
                    'desc_upper' => '0',
                    'desc_color' => '#ffffff',
                    'btn_weight' => '600',
                    'btn_upper' => '1',
                    'btn_color' => '#ffffff',
                    'btn_hover' => '#ffffff',
                    'btn_bg' => '#111111',
                    'btn_bg_hover' => '#000000',
                ]);
                $title_size_d = max(1, (int) ($layout['desktop_title_size'] ?? 36));
                $title_size_t = max(1, (int) ($layout['tablet_title_size'] ?? 30));
                $title_size_m = max(1, (int) ($layout['mobile_title_size'] ?? 24));
                $desc_size_d = max(1, (int) ($layout['desktop_desc_size'] ?? 16));
                $desc_size_t = max(1, (int) ($layout['tablet_desc_size'] ?? 15));
                $desc_size_m = max(1, (int) ($layout['mobile_desc_size'] ?? 14));
                $btn_size_d = max(1, (int) ($layout['desktop_btn_size'] ?? 15));
                $btn_size_t = max(1, (int) ($layout['tablet_btn_size'] ?? 15));
                $btn_size_m = max(1, (int) ($layout['mobile_btn_size'] ?? 14));
                ?>
                <div class="dcss-front-item">
                    <?php
                    $img_desktop = (string) get_post_meta($slide_id, '_dcss_img_desktop', true);
                    $img_tablet = (string) get_post_meta($slide_id, '_dcss_img_tablet', true);
                    $img_mobile = (string) get_post_meta($slide_id, '_dcss_img_mobile', true);
                    ?>
                    <?php if ($img_desktop || $img_tablet || $img_mobile) : ?>
                        <picture>
                            <?php if ($img_mobile) : ?><source media="(max-width: 767px)" srcset="<?php echo esc_url($img_mobile); ?>" /><?php endif; ?>
                            <?php if ($img_tablet) : ?><source media="(max-width: 1024px)" srcset="<?php echo esc_url($img_tablet); ?>" /><?php endif; ?>
                            <img src="<?php echo esc_url($img_desktop ?: $img_tablet ?: $img_mobile); ?>" alt="<?php echo esc_attr($slide->post_title); ?>" />
                        </picture>
                    <?php endif; ?>
                    <div class="dcss-front-content" style="
                    --dcss-top-d: <?php echo esc_attr($pos_d['top']); ?>;
                    --dcss-left-d: <?php echo esc_attr($pos_d['left']); ?>;
                    --dcss-transform-d: <?php echo esc_attr($pos_d['transform']); ?>;
                    --dcss-width-d: <?php echo esc_attr($width_d['width']); ?>;
                    --dcss-max-width-d: <?php echo esc_attr($width_d['max_width']); ?>;
                    --dcss-align-d: <?php echo esc_attr((string) $layout['desktop_align']); ?>;
                    --dcss-top-t: <?php echo esc_attr($pos_t['top']); ?>;
                    --dcss-left-t: <?php echo esc_attr($pos_t['left']); ?>;
                    --dcss-transform-t: <?php echo esc_attr($pos_t['transform']); ?>;
                    --dcss-width-t: <?php echo esc_attr($width_t['width']); ?>;
                    --dcss-max-width-t: <?php echo esc_attr($width_t['max_width']); ?>;
                    --dcss-align-t: <?php echo esc_attr((string) $layout['tablet_align']); ?>;
                    --dcss-top-m: <?php echo esc_attr($pos_m['top']); ?>;
                    --dcss-left-m: <?php echo esc_attr($pos_m['left']); ?>;
                    --dcss-transform-m: <?php echo esc_attr($pos_m['transform']); ?>;
                    --dcss-width-m: <?php echo esc_attr($width_m['width']); ?>;
                    --dcss-max-width-m: <?php echo esc_attr($width_m['max_width']); ?>;
                    --dcss-align-m: <?php echo esc_attr((string) $layout['mobile_align']); ?>;
                    --dcss-title-size-d: <?php echo (int) $title_size_d; ?>px;
                    --dcss-title-size-t: <?php echo (int) $title_size_t; ?>px;
                    --dcss-title-size-m: <?php echo (int) $title_size_m; ?>px;
                    --dcss-desc-size-d: <?php echo (int) $desc_size_d; ?>px;
                    --dcss-desc-size-t: <?php echo (int) $desc_size_t; ?>px;
                    --dcss-desc-size-m: <?php echo (int) $desc_size_m; ?>px;
                    --dcss-btn-size-d: <?php echo (int) $btn_size_d; ?>px;
                    --dcss-btn-size-t: <?php echo (int) $btn_size_t; ?>px;
                    --dcss-btn-size-m: <?php echo (int) $btn_size_m; ?>px;
                    --dcss-title-color: <?php echo esc_attr((string) $typography['title_color']); ?>;
                    --dcss-desc-color: <?php echo esc_attr((string) $typography['desc_color']); ?>;
                    --dcss-btn-color: <?php echo esc_attr((string) $typography['btn_color']); ?>;
                    --dcss-btn-color-hover: <?php echo esc_attr((string) $typography['btn_hover']); ?>;
                    --dcss-btn-bg: <?php echo esc_attr((string) $typography['btn_bg']); ?>;
                    --dcss-btn-bg-hover: <?php echo esc_attr((string) $typography['btn_bg_hover']); ?>;
                    --dcss-title-weight: <?php echo (int) $typography['title_weight']; ?>;
                    --dcss-desc-weight: <?php echo (int) $typography['desc_weight']; ?>;
                    --dcss-btn-weight: <?php echo (int) $typography['btn_weight']; ?>;
                    --dcss-title-transform: <?php echo ((string) $typography['title_upper'] === '1') ? 'uppercase' : 'none'; ?>;
                    --dcss-desc-transform: <?php echo ((string) $typography['desc_upper'] === '1') ? 'uppercase' : 'none'; ?>;
                    --dcss-btn-transform: <?php echo ((string) $typography['btn_upper'] === '1') ? 'uppercase' : 'none'; ?>;">
                        <?php $tag = in_array(get_post_meta($slide_id, '_dcss_heading_tag', true), ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true) ? get_post_meta($slide_id, '_dcss_heading_tag', true) : 'h2'; ?>
                        <?php
                        $title_html = (string) get_post_meta($slide_id, '_dcss_title_html', true);
                        $allowed_title_tags = [
                            'b' => [],
                            'strong' => [],
                            'em' => [],
                            'i' => [],
                            'br' => [],
                            'span' => ['class' => [], 'style' => []],
                        ];
                        $title_output = $title_html !== '' ? wp_kses($title_html, $allowed_title_tags) : esc_html($slide->post_title);
                        ?>
                        <<?php echo esc_html($tag); ?> class="dcss-front-title"><?php echo $title_output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></<?php echo esc_html($tag); ?>>
                        <div class="dcss-front-desc"><?php echo wp_kses_post($slide->post_content); ?></div>
                        <?php $cta_text = (string) get_post_meta($slide_id, '_dcss_cta_text', true); ?>
                        <?php $cta_url = (string) get_post_meta($slide_id, '_dcss_cta_url', true); ?>
                        <?php if ($cta_text && $cta_url) : ?><a href="<?php echo esc_url($cta_url); ?>" class="dcss-front-cta"><?php echo esc_html($cta_text); ?></a><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        </div>
        <style>
            #<?php echo esc_attr($uid); ?> {
                --dcss-nav-size-min: <?php echo (int) $appearance['nav_size']; ?>px;
                --dcss-nav-font-size: <?php echo (int) $appearance['nav_font_size']; ?>px;
                --dcss-nav-bg: <?php echo esc_attr((string) $appearance['nav_bg']); ?>;
                --dcss-nav-bg-hover: <?php echo esc_attr((string) $appearance['nav_bg_hover']); ?>;
                --dcss-nav-border: <?php echo esc_attr((string) $appearance['nav_border']); ?>;
                --dcss-nav-border-hover: <?php echo esc_attr((string) $appearance['nav_border_hover']); ?>;
                --dcss-nav-color: <?php echo esc_attr((string) $appearance['nav_text']); ?>;
                --dcss-nav-color-hover: <?php echo esc_attr((string) $appearance['nav_text_hover']); ?>;
                --dcss-dot-color: <?php echo esc_attr((string) $appearance['nav_bg']); ?>;
                --dcss-dot-color-active: <?php echo esc_attr((string) $appearance['nav_bg_hover']); ?>;
            }
        </style>
        <script>
            jQuery(function($){
                if ($.fn.owlCarousel) {
                    $("#<?php echo esc_js($uid); ?>").owlCarousel({
                        items: 1,
                        loop: true,
                        nav: <?php echo ((string) $appearance['show_nav'] === '1') ? 'true' : 'false'; ?>,
                        dots: <?php echo ((string) $appearance['show_pagination'] === '1') ? 'true' : 'false'; ?>,
                        autoplay: true,
                        autoplayTimeout: <?php echo (int) $appearance['speed']; ?>
                    });
                }
            });
        </script>
        <?php
        return (string) ob_get_clean();
    }

    private function position_vars(int $position): array
    {
        $map = [
            1 => ['top' => '10%', 'left' => '8%', 'transform' => 'translate(0, 0)'],
            2 => ['top' => '10%', 'left' => '50%', 'transform' => 'translate(-50%, 0)'],
            3 => ['top' => '10%', 'left' => '92%', 'transform' => 'translate(-100%, 0)'],
            4 => ['top' => '50%', 'left' => '8%', 'transform' => 'translate(0, -50%)'],
            5 => ['top' => '50%', 'left' => '50%', 'transform' => 'translate(-50%, -50%)'],
            6 => ['top' => '50%', 'left' => '92%', 'transform' => 'translate(-100%, -50%)'],
            7 => ['top' => '90%', 'left' => '8%', 'transform' => 'translate(0, -100%)'],
            8 => ['top' => '90%', 'left' => '50%', 'transform' => 'translate(-50%, -100%)'],
            9 => ['top' => '90%', 'left' => '92%', 'transform' => 'translate(-100%, -100%)'],
        ];
        return $map[$position] ?? $map[5];
    }

    private function width_vars(int $value, string $unit): array
    {
        $v = max(1, $value);
        if ($unit === 'px') {
            return ['width' => '100%', 'max_width' => $v . 'px'];
        }
        return ['width' => $v . '%', 'max_width' => 'none'];
    }
}

new DC_Simple_Slider();
