<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASIMAGE_Admin {

    public static function render_image_tools_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $settings = get_option( 'ffasimage_image_tools_settings', array() );
        $add_dimensions = ! empty( $settings['add_dimensions'] );
        $regen_thumbs = ! empty( $settings['regen_thumbs'] );
        $keep_original_edit = ! empty( $settings['keep_original_edit'] );
        ?>
        <div class="wrap ffasimage-wrap">
            <h1><?php esc_html_e( 'Image Tools', 'ffas-image-webp' ); ?></h1>
            
            <form method="post" action="options.php" class="ffasimage-card ffasimage-form-card">
                <?php
                settings_fields( 'ffasimage_image_tools' );
                do_settings_sections( 'ffasimage-image-tools' );
                ?>
                <div class="ffasimage-card2 around">
                    <label>
                        <input type="checkbox" name="ffasimage_image_tools_settings[add_dimensions]" value="1" <?php checked( $add_dimensions ); ?> />
                        <?php esc_html_e( 'Add width and height attributes to images across the site', 'ffas-image-webp' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Adds image dimensions to improve layout stability and reduce CLS. Uses existing image sizes and breakpoints.', 'ffas-image-webp' ); ?>
                    </p>
                </div>
                <div class="ffasimage-card2 around">
                    <label>
                        <input type="checkbox" name="ffasimage_image_tools_settings[regen_thumbs]" value="1" <?php checked( $regen_thumbs ); ?> />
                        <?php esc_html_e( 'Regenerate thumbnails when an image is edited, cropped, or resized', 'ffas-image-webp' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'When enabled, new thumbnails are generated using the latest settings after you click Save in the image editor.', 'ffas-image-webp' ); ?>
                    </p>
                    <label>
                        <input type="checkbox" name="ffasimage_image_tools_settings[keep_original_edit]" value="1" <?php checked( $keep_original_edit ); ?> />
                        <?php esc_html_e( 'Prompt to keep an original copy when editing images', 'ffas-image-webp' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'When saving an edit, choose whether to keep an extra copy of the previous image in the uploads folder.', 'ffas-image-webp' ); ?>
                    </p>
                </div>
                <?php
                submit_button();
                ?>
            </form>

            <hr />

            <div class="ffasimage-card ffasimage-tools-section">
                <h2><?php esc_html_e( 'Base64 Image Encoder', 'ffas-image-webp' ); ?></h2>
                <p><?php esc_html_e( 'Select an image from your media library to convert it to Base64 format.', 'ffas-image-webp' ); ?></p>
                <div class="ffasimage-tool-input">
                    <button type="button" class="button" id="ffasimage-select-image"><?php esc_html_e( 'Select Image from Media Library', 'ffas-image-webp' ); ?></button>
                    <input type="hidden" id="ffasimage-selected-image-id" value="" />
                </div>
                <div id="ffasimage-image-preview" style="display:none; margin-top: 15px;">
                    <img id="ffasimage-preview-img" alt="" style="max-width: 300px; height: auto; border: 1px solid #ddd; padding: 5px;" />
                </div>
                <div id="ffasimage-base64-results" style="display:none; margin-top: 20px;">
                    <div class="ffasimage-card">
                        <h3><?php esc_html_e( 'Base64 Encoded Image', 'ffas-image-webp' ); ?></h3>
                        <p><strong><?php esc_html_e( 'Data URI (ready to use in HTML/CSS):', 'ffas-image-webp' ); ?></strong></p>
                        <textarea id="ffasimage-base64-datauri" class="large-text code" rows="6" readonly></textarea>
                        <button type="button" class="button" id="ffasimage-copy-datauri"><?php esc_html_e( 'Copy Data URI', 'ffas-image-webp' ); ?></button>
                        
                        <p style="margin-top: 20px;"><strong><?php esc_html_e( 'Base64 String (without data URI prefix):', 'ffas-image-webp' ); ?></strong></p>
                        <textarea id="ffasimage-base64-string" class="large-text code" rows="6" readonly></textarea>
                        <button type="button" class="button" id="ffasimage-copy-base64"><?php esc_html_e( 'Copy Base64', 'ffas-image-webp' ); ?></button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

}
