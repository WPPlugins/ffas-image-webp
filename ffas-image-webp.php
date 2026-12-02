<?php
/**
 * Plugin Name: FFAS Image WebP
 * Description: Convert images to WebP and improve WordPress image delivery and markup.
 * Version: 1.0.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Fernando Fas
 * Author URI: https://profiles.wordpress.org/fernandofas2909/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ffas-image-webp
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'FFASIMAGE_VERSION', '1.0.1' );
define( 'FFASIMAGE_PLUGIN_FILE', __FILE__ );
define( 'FFASIMAGE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FFASIMAGE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
require_once FFASIMAGE_PLUGIN_DIR . 'includes/class-ffasimage-image-tools.php';
require_once FFASIMAGE_PLUGIN_DIR . 'includes/class-ffasimage-admin.php';
require_once FFASIMAGE_PLUGIN_DIR . 'includes/class-ffasimage-settings-transfer.php';

add_action( 'admin_init', array( 'FFASIMAGE_Image_Tools', 'register_settings' ) );
add_filter( 'wp_generate_attachment_metadata', array( 'FFASIMAGE_Image_Tools', 'auto_convert_to_webp' ), 10, 2 );
add_filter( 'the_content', array( 'FFASIMAGE_Image_Tools', 'maybe_add_dimensions' ), 20 );
add_filter( 'wp_get_attachment_image_attributes', array( 'FFASIMAGE_Image_Tools', 'maybe_add_fetchpriority_attr' ), 20, 3 );
add_action( 'admin_post_ffasimage_convert_all_webp', array( 'FFASIMAGE_Image_Tools', 'handle_bulk_convert' ) );
add_action( 'wp_ajax_ffasimage_get_base64', array( 'FFASIMAGE_Image_Tools', 'ajax_get_base64' ) );
add_action( 'wp_head', array( 'FFASIMAGE_Image_Tools', 'output_lcp_preload' ), 1 );
add_filter( 'post_thumbnail_html', array( 'FFASIMAGE_Image_Tools', 'maybe_add_dimensions' ), 20 );
add_filter( 'widget_text', array( 'FFASIMAGE_Image_Tools', 'maybe_add_dimensions' ), 20 );
add_filter( 'the_content', array( 'FFASIMAGE_Image_Tools', 'maybe_add_fetchpriority' ), 21 );
add_filter( 'post_thumbnail_html', array( 'FFASIMAGE_Image_Tools', 'maybe_add_fetchpriority' ), 21 );
add_action( 'delete_attachment', array( 'FFASIMAGE_Image_Tools', 'cleanup_preserved_originals' ), 5 );
add_action( 'wp_ajax_image-editor', array( 'FFASIMAGE_Image_Tools', 'handle_image_edit_request' ), 0 );
add_filter( 'wp_update_attachment_metadata', array( 'FFASIMAGE_Image_Tools', 'maybe_regenerate_thumbnails' ), 20, 2 );
add_action( 'admin_notices', array( 'FFASIMAGE_Image_Tools', 'render_media_bulk_button' ) );
FFASIMAGE_Settings_Transfer::hooks();

function ffasimage_admin_menu() {
    $title = __( 'FFAS Image WebP', 'ffas-image-webp' );
    add_menu_page( $title, $title, 'manage_options', 'ffasimage-image-tools', array( 'FFASIMAGE_Admin', 'render_image_tools_page' ), 'dashicons-format-image' );
    $transfer = __( 'Export / Import', 'ffas-image-webp' );
    add_submenu_page( 'ffasimage-image-tools', $transfer, $transfer, 'manage_options', 'ffasimage-settings-transfer', array( 'FFASIMAGE_Settings_Transfer', 'render_page' ) );
}
add_action( 'admin_menu', 'ffasimage_admin_menu' );

function ffasimage_admin_assets( $hook ) {
    $settings = get_option( 'ffasimage_image_tools_settings', array() );
    if ( ! empty( $settings['keep_original_edit'] ) && in_array( $hook, array( 'upload.php', 'post.php', 'post-new.php', 'media.php' ), true ) ) {
        wp_enqueue_script( 'ffasimage-image-edit', FFASIMAGE_PLUGIN_URL . 'assets/media-image-edit.min.js', array( 'jquery' ), FFASIMAGE_VERSION, true );
        wp_localize_script( 'ffasimage-image-edit', 'FFASIMAGE_IMAGE_EDIT', array( 'prompt' => __( 'Keep an extra copy of this image before applying edits?', 'ffas-image-webp' ) ) );
    }
    if ( 'toplevel_page_ffasimage-image-tools' !== $hook ) {
        return;
    }
    wp_enqueue_style( 'ffasimage-admin', FFASIMAGE_PLUGIN_URL . 'assets/admin.min.css', array(), FFASIMAGE_VERSION );
    wp_enqueue_media();
    wp_enqueue_script( 'ffasimage-admin', FFASIMAGE_PLUGIN_URL . 'assets/admin.min.js', array( 'jquery' ), FFASIMAGE_VERSION, true );
    wp_localize_script( 'ffasimage-admin', 'FFASIMAGE_AJAX', array(
        'nonce_image_tools' => wp_create_nonce( 'ffasimage-image-tools' ),
        'selectImage' => __( 'Select image', 'ffas-image-webp' ),
        'select' => __( 'Select', 'ffas-image-webp' ),
        'failed' => __( 'Image encoding failed.', 'ffas-image-webp' ),
        'copied' => __( 'Copied!', 'ffas-image-webp' ),
        'copyUri' => __( 'Copy Data URI', 'ffas-image-webp' ),
        'copyBase64' => __( 'Copy Base64', 'ffas-image-webp' ),
    ) );
}
add_action( 'admin_enqueue_scripts', 'ffasimage_admin_assets' );
