<?php
/**
 * Plugin Name:       NitroShock Image Lightbox
 * Plugin URI:        https://nitroshock.ai/nitrolitebox/
 * Description:       A fast, zero-dependency lightbox for full-size images. Works with any WordPress theme or Oxygen Builder. Auto-detects linked images - no setup needed.
 * Version:           1.2.0
 * Requires at least: 5.5
 * Requires PHP:      7.4
 * Author:            NitroShock
 * Author URI:        https://nitroshock.ai/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nitroshock-image-lightbox
 */

defined( 'ABSPATH' ) || exit;

define( 'NITROLITEBOX_VERSION',     '1.2.0' );
define( 'NITROLITEBOX_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'NITROLITEBOX_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

// Reusable NitroShock promo banner (shared across all NitroShock plugins).
require_once NITROLITEBOX_PLUGIN_DIR . 'includes/nitroshock-banner.php';

/* -----------------------------------------------------------------------
 * Assets - neither the CSS nor the JS blocks rendering.
 *
 * Loaded only on pages that output something the lightbox will handle.
 * When matching markup is rendered (post content, blocks, shortcodes,
 * widgets) the assets are only marked as needed; a wp_footer callback at
 * priority 1 enqueues them, which works the same on classic and block
 * themes. Oxygen runs every element it outputs through do_shortcode_tag,
 * so Oxygen pages use the same check.
 *
 * The script is deferred. The stylesheet is small (about 2 KB gzipped) and
 * is printed inline with wp_add_inline_style rather than linked: WordPress
 * 6.9+ moves late-enqueued stylesheets into the head, where a linked file
 * would be a render-blocking request for styles that only apply once the
 * lightbox opens.
 *
 * "Always load" in Settings (or the nitrolitebox_force_load filter) loads
 * the files on every page, for markup rendered outside these paths,
 * e.g. an image link hard-coded in a theme template.
 * ----------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', 'nitrolitebox_register_assets' );
function nitrolitebox_register_assets() {
    if ( is_admin() ) {
        return;
    }

    wp_register_script(
        'nitrolitebox',
        NITROLITEBOX_PLUGIN_URL . 'assets/js/nitrolitebox.js',
        [], // zero dependencies - no jQuery
        NITROLITEBOX_VERSION,
        [ 'strategy' => 'defer', 'in_footer' => true ]
    );

    // Pass user-configurable options to JS (alwaysLoad is PHP-only).
    $options = nitrolitebox_get_options();
    unset( $options['alwaysLoad'] );
    wp_localize_script( 'nitrolitebox', 'nitroliteboxConfig', $options );

    if ( nitrolitebox_always_load() ) {
        nitrolitebox_mark_assets_needed();
    }
}

/**
 * Whether to load on every front-end page regardless of content.
 * A custom selector can match anything, so it also forces loading.
 */
function nitrolitebox_always_load() {
    $opts   = nitrolitebox_get_options();
    $always = ! empty( $opts['alwaysLoad'] ) || '' !== trim( (string) $opts['selector'] );

    /**
     * Filter whether NitroShock Image Lightbox assets load on every page.
     *
     * @param bool $always True to load everywhere.
     */
    return (bool) apply_filters( 'nitrolitebox_force_load', $always );
}

/**
 * Whether the assets are needed on this request. Pass true to set the flag.
 */
function nitrolitebox_assets_needed( $set = false ) {
    static $needed = false;
    if ( $set ) {
        $needed = true;
    }
    return $needed;
}

/**
 * Mark the assets as needed. If the footer callback has already run,
 * enqueue now so they still make the wp_footer priority 20 print.
 */
function nitrolitebox_mark_assets_needed() {
    nitrolitebox_assets_needed( true );
    if ( did_action( 'wp_footer' ) ) {
        nitrolitebox_enqueue_assets();
    }
}

/** Footer callback: enqueue the assets if anything on the page needs them. */
add_action( 'wp_footer', 'nitrolitebox_footer_enqueue', 1 );
function nitrolitebox_footer_enqueue() {
    if ( nitrolitebox_assets_needed() ) {
        nitrolitebox_enqueue_assets();
    }
}

/** Enqueue the registered assets (once). */
function nitrolitebox_enqueue_assets() {
    static $done = false;
    if ( $done || ! wp_script_is( 'nitrolitebox', 'registered' ) ) {
        return;
    }
    $done = true;

    // Inline the lightbox CSS (see the note above). If the file cannot be
    // read, fall back to linking it.
    $css = file_get_contents( NITROLITEBOX_PLUGIN_DIR . 'assets/css/nitrolitebox.css' );
    if ( $css ) {
        wp_register_style( 'nitrolitebox', false, [], NITROLITEBOX_VERSION );
        wp_add_inline_style( 'nitrolitebox', $css );
    } else {
        wp_register_style(
            'nitrolitebox',
            NITROLITEBOX_PLUGIN_URL . 'assets/css/nitrolitebox.css',
            [],
            NITROLITEBOX_VERSION
        );
    }

    wp_enqueue_style( 'nitrolitebox' );
    wp_enqueue_script( 'nitrolitebox' );
}

/**
 * Does this HTML contain anything the lightbox script would pick up?
 * Mirrors collectLinks() in nitrolitebox.js: an image-file link wrapping
 * an <img>, a data-nitrolitebox link, or a group-prefix class.
 */
function nitrolitebox_html_needs_lightbox( $html ) {
    if ( ! is_string( $html ) || false === stripos( $html, '<a' ) ) {
        return false;
    }
    if ( false !== stripos( $html, 'data-nitrolitebox' ) ) {
        return true;
    }
    $opts   = nitrolitebox_get_options();
    $prefix = (string) $opts['groupClassPrefix'];
    if ( '' !== $prefix && false !== strpos( $html, $prefix ) ) {
        return true;
    }
    if ( empty( $opts['autoInit'] ) ) {
        return false;
    }
    // <a ... href="....jpg?x" ...> ... <img  (before the link closes)
    return (bool) preg_match(
        '~<a\s[^>]*href\s*=\s*["\']?[^"\'\s>]+\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?)(?:\?[^"\'\s>]*)?["\']?[^>]*>(?:(?!</a>).)*?<img\b~is',
        $html
    );
}

/** Content filter callback: mark the assets as needed if the markup needs them. */
function nitrolitebox_detect_in_output( $html ) {
    static $found = false;
    if ( ! $found && ! is_admin() && nitrolitebox_html_needs_lightbox( $html ) ) {
        $found = true;
        nitrolitebox_mark_assets_needed();
    }
    return $html;
}
add_filter( 'the_content',         'nitrolitebox_detect_in_output', 999 );
add_filter( 'render_block',        'nitrolitebox_detect_in_output', 999 );
add_filter( 'do_shortcode_tag',    'nitrolitebox_detect_in_output', 999 );
add_filter( 'widget_text_content', 'nitrolitebox_detect_in_output', 999 );
add_filter( 'widget_block_content', 'nitrolitebox_detect_in_output', 999 );

/* -----------------------------------------------------------------------
 * Options - sensible defaults, easily filterable.
 * ----------------------------------------------------------------------- */
function nitrolitebox_get_options() {
    $defaults = [
        'autoInit'         => true,
        'selector'         => '',
        'captionSource'    => 'auto',  // 'auto' | 'title' | 'alt' | 'none'
        'loop'             => true,
        'keyboard'         => true,
        'swipe'            => true,
        'zoomIn'           => true,
        'zoom'             => true,
        'zoomMax'          => 4,
        'zoomStep'         => 0.4,
        'groupClassPrefix' => 'nlb-group-',
        'counterPos'       => 'top',   // 'top' | 'bottom' | 'none'
        'bgColor'          => 'rgba(0,0,0,0.94)',
        'accentColor'      => '#ffffff',
        'alwaysLoad'       => false,
    ];

    // Saved settings override the defaults (previously the settings page
    // saved them but the front end never read them back).
    $saved = get_option( 'nitrolitebox_settings', [] );
    if ( is_array( $saved ) ) {
        $defaults = array_merge( $defaults, $saved );
    }

    /**
     * Filter nitrolitebox config passed to JavaScript.
     *
     * @param array $options Default option values.
     */
    return apply_filters( 'nitrolitebox_options', $defaults );
}

/* -----------------------------------------------------------------------
 * Shortcode: [nitrolitebox src="https://..." caption="..." group="set1"]
 * ----------------------------------------------------------------------- */
add_shortcode( 'nitrolitebox', 'nitrolitebox_shortcode' );
function nitrolitebox_shortcode( $atts ) {
    $a = shortcode_atts( [
        'src'     => '',
        'thumb'   => '',
        'caption' => '',
        'group'   => '',
        'class'   => '',
        'width'   => '',
        'height'  => '',
    ], $atts, 'nitrolitebox' );

    if ( empty( $a['src'] ) ) {
        return '';
    }

    $thumb   = ! empty( $a['thumb'] ) ? esc_url( $a['thumb'] ) : esc_url( $a['src'] );
    $src     = esc_url( $a['src'] );
    $caption = esc_attr( $a['caption'] );
    $group   = ! empty( $a['group'] ) ? esc_attr( $a['group'] ) : 'nlb-sc-' . get_the_ID();
    $class   = 'nitrolitebox-link ' . esc_attr( $a['class'] );
    $w_attr  = $a['width']  ? ' width="'  . absint( $a['width']  ) . '"' : '';
    $h_attr  = $a['height'] ? ' height="' . absint( $a['height'] ) . '"' : '';

    return sprintf(
        '<a href="%s" data-nitrolitebox data-nlb-group="%s" data-nlb-caption="%s" class="%s">'
        . '<img src="%s" alt="%s"%s%s loading="lazy" class="nitrolitebox-thumb">'
        . '</a>',
        $src, $group, $caption, $class,
        $thumb, $caption, $w_attr, $h_attr
    );
}

/* -----------------------------------------------------------------------
 * REST endpoint - lets JS fetch attachment caption/alt by URL.
 * ----------------------------------------------------------------------- */
add_action( 'rest_api_init', 'nitrolitebox_register_rest_route' );
function nitrolitebox_register_rest_route() {
    register_rest_route( 'nitrolitebox/v1', '/caption', [
        'methods'             => 'GET',
        'callback'            => 'nitrolitebox_rest_caption',
        'permission_callback' => '__return_true',
        'args'                => [
            'url' => [ 'required' => true, 'sanitize_callback' => 'esc_url_raw' ],
        ],
    ] );
}

function nitrolitebox_rest_caption( WP_REST_Request $request ) {
    $url = $request->get_param( 'url' );
    $id  = attachment_url_to_postid( $url );
    if ( ! $id ) {
        $url_no_size = preg_replace( '/-\d+x\d+(\.[a-z]+)$/i', '$1', $url );
        $id = attachment_url_to_postid( $url_no_size );
    }
    if ( ! $id ) {
        return new WP_REST_Response( [ 'caption' => '', 'alt' => '', 'title' => '' ] );
    }
    return new WP_REST_Response( [
        'caption' => wp_get_attachment_caption( $id ),
        'alt'     => get_post_meta( $id, '_wp_attachment_image_alt', true ),
        'title'   => get_the_title( $id ),
    ] );
}

/* -----------------------------------------------------------------------
 * Settings page.
 * ----------------------------------------------------------------------- */
add_action( 'admin_menu', 'nitrolitebox_admin_menu' );
function nitrolitebox_admin_menu() {
    add_options_page(
        __( 'NitroShock Image Lightbox Settings', 'nitroshock-image-lightbox' ),
        __( 'NitroShock Lightbox', 'nitroshock-image-lightbox' ),
        'manage_options',
        'nitrolitebox',
        'nitrolitebox_settings_page'
    );
}

/** Settings page styles, loaded only on this plugin's settings screen. */
add_action( 'admin_enqueue_scripts', 'nitrolitebox_admin_assets' );
function nitrolitebox_admin_assets( $hook_suffix ) {
    if ( 'settings_page_nitrolitebox' !== $hook_suffix ) {
        return;
    }
    wp_enqueue_style(
        'nitrolitebox-admin',
        NITROLITEBOX_PLUGIN_URL . 'assets/css/admin.css',
        [],
        NITROLITEBOX_VERSION
    );
}

add_action( 'admin_init', 'nitrolitebox_register_settings' );
function nitrolitebox_register_settings() {
    register_setting( 'nitrolitebox_settings', 'nitrolitebox_settings', [
        'sanitize_callback' => 'nitrolitebox_sanitize_options',
        'default'           => [],
    ] );
}

function nitrolitebox_sanitize_options( $input ) {
    if ( ! is_array( $input ) ) {
        $input = [];
    }
    $clean = [];
    $clean['autoInit']         = ! empty( $input['autoInit'] );
    $clean['loop']             = ! empty( $input['loop'] );
    $clean['keyboard']         = ! empty( $input['keyboard'] );
    $clean['swipe']            = ! empty( $input['swipe'] );
    $clean['zoomIn']           = ! empty( $input['zoomIn'] );
    $clean['zoom']             = ! empty( $input['zoom'] );
    $clean['zoomMax']          = isset( $input['zoomMax'] ) ? max( 2, min( 10, (float) $input['zoomMax'] ) ) : 4;
    $clean['groupClassPrefix'] = isset( $input['groupClassPrefix'] )
                                 ? sanitize_html_class( $input['groupClassPrefix'] )
                                 : 'nlb-group-';
    $clean['captionSource']    = in_array( $input['captionSource'] ?? '', [ 'auto', 'title', 'alt', 'none' ], true )
                                 ? $input['captionSource'] : 'auto';
    $clean['counterPos']       = in_array( $input['counterPos'] ?? '', [ 'top', 'bottom', 'none' ], true )
                                 ? $input['counterPos'] : 'top';
    $clean['selector']         = sanitize_text_field( $input['selector'] ?? '' );
    $clean['alwaysLoad']       = ! empty( $input['alwaysLoad'] );
    return $clean;
}

/**
 * Echo one of the settings page SVG icons (monochrome, inherits currentColor).
 * Output goes through wp_kses() with an SVG allowlist. Attribute names in
 * the allowlist must be lowercase, so viewBox is listed as viewbox.
 *
 * @param string $name Icon key.
 */
function nitrolitebox_icon( $name ) {
    $icons = [
        'detection' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
        'behaviour' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
        'shortcode' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>',
        'docs'      => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>',
        'globe'     => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
    ];

    if ( ! isset( $icons[ $name ] ) ) {
        return;
    }

    $shape   = [ 'fill' => true, 'stroke' => true ];
    $allowed = [
        'svg'      => [
            'width'           => true,
            'height'          => true,
            'viewbox'         => true,
            'fill'            => true,
            'stroke'          => true,
            'stroke-width'    => true,
            'stroke-linecap'  => true,
            'stroke-linejoin' => true,
        ],
        'circle'   => array_merge( $shape, [ 'cx' => true, 'cy' => true, 'r' => true ] ),
        'line'     => array_merge( $shape, [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ] ),
        'path'     => array_merge( $shape, [ 'd' => true ] ),
        'polyline' => array_merge( $shape, [ 'points' => true ] ),
    ];

    echo wp_kses( $icons[ $name ], $allowed );
}

function nitrolitebox_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $opts       = wp_parse_args( get_option( 'nitrolitebox_settings', [] ), nitrolitebox_get_options() );
    $banner_url = esc_url( NITROLITEBOX_PLUGIN_URL . 'assets/images/nlb-banner.png' );
    $banner_2x  = esc_url( NITROLITEBOX_PLUGIN_URL . 'assets/images/nlb-banner-2x.png' );
    $docs_url   = 'https://nitroshock.ai/docs/nitrolitebox/';
    ?>
    <div class="wrap" id="nlb-settings-wrap">

        <!-- Banner -->
        <a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener" class="nlb-banner-wrap">
            <img
                src="<?php echo esc_url( $banner_url ); ?>"
                srcset="<?php echo esc_url( $banner_url ); ?> 1x, <?php echo esc_url( $banner_2x ); ?> 2x"
                alt="<?php esc_attr_e( 'NitroShock Image Lightbox - Zero-Dependency Image Lightbox', 'nitroshock-image-lightbox' ); ?>"
                width="772" height="250"
            >
        </a>

        <!-- Page header -->
        <div class="nlb-page-header">
            <h1>
                <?php esc_html_e( 'NitroShock Image Lightbox Settings', 'nitroshock-image-lightbox' ); ?>
                <span class="nlb-version-badge">v<?php echo esc_html( NITROLITEBOX_VERSION ); ?></span>
            </h1>
            <div class="nlb-header-links">
                <a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener">
                    <?php nitrolitebox_icon( 'docs' ); ?> <?php esc_html_e( 'Documentation', 'nitroshock-image-lightbox' ); ?>
                </a>
                <a href="https://nitroshock.ai/" target="_blank" rel="noopener">
                    <?php nitrolitebox_icon( 'globe' ); ?> nitroshock.ai
                </a>
            </div>
        </div>

        <?php // WordPress moves admin notices to this marker instead of into the header row. ?>
        <hr class="wp-header-end">

        <form method="post" action="options.php">
            <?php settings_fields( 'nitrolitebox_settings' ); ?>

            <!-- Detection & Display -->
            <div class="nlb-settings-card">
                <div class="nlb-card-header">
                    <span class="nlb-card-icon"><?php nitrolitebox_icon( 'detection' ); ?></span>
                    <h2><?php esc_html_e( 'Detection &amp; Display', 'nitroshock-image-lightbox' ); ?></h2>
                </div>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Auto-detect images', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="nitrolitebox_settings[autoInit]" value="1" <?php checked( $opts['autoInit'] ); ?>>
                                <?php esc_html_e( 'Automatically lightbox all linked images in content', 'nitroshock-image-lightbox' ); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Load on every page', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="nitrolitebox_settings[alwaysLoad]" value="1" <?php checked( ! empty( $opts['alwaysLoad'] ) ); ?>>
                                <?php esc_html_e( 'Always load the lightbox files', 'nitroshock-image-lightbox' ); ?>
                            </label>
                            <p class="description"><?php esc_html_e( 'By default the lightbox loads only on pages whose content, blocks, shortcodes or widgets contain a lightbox image. Tick this if an image link sits somewhere else, such as hard-coded in a theme template. Setting Extra selectors also loads it on every page.', 'nitroshock-image-lightbox' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Extra selectors', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
                            <input type="text" name="nitrolitebox_settings[selector]" value="<?php echo esc_attr( $opts['selector'] ); ?>" class="regular-text" placeholder=".my-gallery a, .hero-img">
                            <p class="description"><?php esc_html_e( 'Additional CSS selectors to lightbox (comma-separated).', 'nitroshock-image-lightbox' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Caption source', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
                            <select name="nitrolitebox_settings[captionSource]">
                                <?php foreach ( [
                                    'auto'  => __( 'Auto (title > alt > figcaption)', 'nitroshock-image-lightbox' ),
                                    'title' => __( 'Title attribute', 'nitroshock-image-lightbox' ),
                                    'alt'   => __( 'Alt attribute', 'nitroshock-image-lightbox' ),
                                    'none'  => __( 'None', 'nitroshock-image-lightbox' ),
                                ] as $val => $label ) : ?>
                                    <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $opts['captionSource'], $val ); ?>><?php echo esc_html( $label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Counter position', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
                            <select name="nitrolitebox_settings[counterPos]">
                                <?php foreach ( [
                                    'top'    => __( 'Top', 'nitroshock-image-lightbox' ),
                                    'bottom' => __( 'Bottom', 'nitroshock-image-lightbox' ),
                                    'none'   => __( 'Hidden', 'nitroshock-image-lightbox' ),
                                ] as $val => $label ) : ?>
                                    <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $opts['counterPos'], $val ); ?>><?php echo esc_html( $label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e( 'Position of the "1 / 4" gallery counter.', 'nitroshock-image-lightbox' ); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Behaviour -->
            <div class="nlb-settings-card">
                <div class="nlb-card-header">
                    <span class="nlb-card-icon"><?php nitrolitebox_icon( 'behaviour' ); ?></span>
                    <h2><?php esc_html_e( 'Behaviour', 'nitroshock-image-lightbox' ); ?></h2>
                </div>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Options', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
                            <div class="nlb-check-group">
                            <?php foreach ( [
                                'loop'     => __( 'Loop through gallery (wrap around at ends)', 'nitroshock-image-lightbox' ),
                                'keyboard' => __( 'Keyboard navigation (&larr; &rarr; Esc)', 'nitroshock-image-lightbox' ),
                                'swipe'    => __( 'Touch swipe navigation', 'nitroshock-image-lightbox' ),
                                'zoomIn'   => __( 'Zoom-in entrance animation', 'nitroshock-image-lightbox' ),
                                'zoom'     => __( 'Enable pan &amp; zoom (scroll-wheel, double-click, pinch)', 'nitroshock-image-lightbox' ),
                            ] as $key => $label ) : ?>
                                <label>
                                    <input type="checkbox" name="nitrolitebox_settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $opts[ $key ] ?? true ); ?>>
                                    <?php echo wp_kses_post( $label ); ?>
                                </label>
                            <?php endforeach; ?>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Max zoom level', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
                            <input type="number" name="nitrolitebox_settings[zoomMax]" value="<?php echo esc_attr( $opts['zoomMax'] ?? 4 ); ?>" min="2" max="10" step="0.5" class="small-text">
                            <span class="nlb-zoom-suffix">&times;</span>
                            <p class="description"><?php esc_html_e( 'Maximum multiplier for scroll / pinch zoom (default: 4&times;).', 'nitroshock-image-lightbox' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Group class prefix', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
                            <input type="text" name="nitrolitebox_settings[groupClassPrefix]" value="<?php echo esc_attr( $opts['groupClassPrefix'] ?? 'nlb-group-' ); ?>" class="regular-text" placeholder="nlb-group-">
                            <p class="description"><?php esc_html_e( 'Links sharing a class starting with this prefix are auto-grouped. Example: class="nlb-group-portfolio"', 'nitroshock-image-lightbox' ); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Shortcode -->
            <div class="nlb-settings-card">
                <div class="nlb-card-header">
                    <span class="nlb-card-icon"><?php nitrolitebox_icon( 'shortcode' ); ?></span>
                    <h2><?php esc_html_e( 'Shortcode', 'nitroshock-image-lightbox' ); ?></h2>
                </div>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Usage', 'nitroshock-image-lightbox' ); ?></th>
                        <td>
<pre class="nlb-sc-block">[nitrolitebox
  src="https://example.com/full.jpg"
  thumb="https://example.com/thumb.jpg"
  caption="My photo"
  group="gallery1"]</pre>
                            <p class="description nlb-sc-note"><?php esc_html_e( 'Or add data-nitrolitebox to any &lt;a&gt; tag linking directly to an image.', 'nitroshock-image-lightbox' ); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Save bar -->
            <div class="nlb-save-bar">
                <?php submit_button( __( 'Save Settings', 'nitroshock-image-lightbox' ), 'primary', 'submit', false ); ?>
                <span class="nlb-save-note"><?php esc_html_e( 'Changes take effect immediately on the frontend.', 'nitroshock-image-lightbox' ); ?></span>
            </div>
        </form>

        <!-- NitroShock promo banner (reusable include) -->
        <?php nitrolitebox_render_nitroshock_banner( NITROLITEBOX_PLUGIN_URL ); ?>

    </div>
    <?php
}
