<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASIMAGE_Image_Tools {

    private static $lcp_candidate_cache = null;

    public static function register_settings() {
        register_setting(
            'ffasimage_image_tools',
            'ffasimage_image_tools_settings',
            array( 'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ) )
        );

        add_settings_section(
            'ffasimage_image_webp',
            __( 'WebP Auto-Conversion', 'ffas-image-webp' ),
            '__return_false',
            'ffasimage-image-tools'
        );

        add_settings_field(
            'ffasimage_webp_enabled',
            __( 'Auto-convert to WebP', 'ffas-image-webp' ),
            array( __CLASS__, 'field_webp_toggle' ),
            'ffasimage-image-tools',
            'ffasimage_image_webp'
        );

    }

    public static function field_webp_toggle() {
        $option_name = 'ffasimage_image_tools_settings';
        $opts        = get_option( $option_name, array() );
        $enabled     = ! empty( $opts['webp_enabled'] );
        $keep_original = ! array_key_exists( 'webp_keep_original', $opts ) || ! empty( $opts['webp_keep_original'] );
        ?>
        <label>
            <input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[webp_enabled]" value="1" <?php checked( $enabled ); ?> />
            <?php esc_html_e('Automatically convert uploaded PNG, JPEG, TIFF, AVIF, and HEIF images to WebP format. (Recommended)', 'ffas-image-webp' ); ?>
        </label>
        <p class="description">
            <?php esc_html_e( 'When enabled, all new image uploads will be automatically converted to WebP format for better performance.', 'ffas-image-webp' ); ?>
        </p>
        <p>
            <label>
                <input type="hidden" name="<?php echo esc_attr( $option_name ); ?>[webp_keep_original]" value="0" />
                <input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[webp_keep_original]" value="1" <?php checked( $keep_original ); ?> />
                <?php esc_html_e( 'Keep original image files as filesystem backups', 'ffas-image-webp' ); ?>
            </label>
        </p>
        <p class="description">
            <?php esc_html_e( 'The Media Library attachment and front-end URLs use WebP in both modes. If unchecked, the original files are removed after successful conversion.', 'ffas-image-webp' ); ?>
        </p>
        <?php
    }

    public static function sanitize_settings( $input ) {
        $input = is_array( $input ) ? $input : array();
        $clean = array();
        foreach ( array( 'webp_enabled', 'webp_keep_original', 'add_dimensions', 'regen_thumbs', 'keep_original_edit' ) as $key ) {
            $value = $input[ $key ] ?? ( 'webp_keep_original' === $key );
            $clean[ $key ] = in_array( $value, array( true, 1, '1' ), true ) ? 1 : 0;
        }
        return $clean;
    }

    public static function handle_image_edit_request() {
        if ( ! wp_doing_ajax() || empty( $_POST['postid'] ) ) {
            return;
        }

        $settings = get_option( 'ffasimage_image_tools_settings', array() );
        $regen_thumbs = ! empty( $settings['regen_thumbs'] );
        $prompt_enabled = ! empty( $settings['keep_original_edit'] );
        if ( ! $regen_thumbs && ! $prompt_enabled ) {
            return;
        }

        $attachment_id = intval( $_POST['postid'] );
        $operation = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
        if ( ! in_array( $operation, array( 'save', 'scale' ), true ) || ! current_user_can( 'edit_post', $attachment_id )
            || ! check_ajax_referer( 'image_editor-' . $attachment_id, false, false ) ) {
            return;
        }

        if ( $regen_thumbs && ( ! isset( $_POST['target'] ) || 'all' === sanitize_key( wp_unslash( $_POST['target'] ) ) || 'scale' === $operation ) ) {
            set_transient( 'ffasimage_regen_thumbs_' . $attachment_id, 1, 10 * MINUTE_IN_SECONDS );
        }

        $keep = $prompt_enabled && ! empty( $_POST['ffasimage_keep_original'] );
        if ( ! $keep ) {
            return;
        }

        $file = get_attached_file( $attachment_id );
        if ( ! self::is_safe_upload_file( $file ) ) {
            return;
        }

        $uploads = wp_upload_dir();
        $backup_dir = trailingslashit( $uploads['basedir'] ) . 'ffasimage-originals';
        if ( ! wp_mkdir_p( $backup_dir ) ) {
            return;
        }

        $filename = wp_unique_filename( $backup_dir, basename( $file ) );
        $dest = trailingslashit( $backup_dir ) . $filename;
        if ( @copy( $file, $dest ) ) {
            add_post_meta( $attachment_id, '_ffasimage_original_backup', $dest );
        }
    }

    public static function maybe_regenerate_thumbnails( $metadata, $attachment_id ) {
        if ( empty( $attachment_id ) ) {
            return $metadata;
        }

        $flag = get_transient( 'ffasimage_regen_thumbs_' . $attachment_id );
        if ( ! $flag ) {
            return $metadata;
        }
        delete_transient( 'ffasimage_regen_thumbs_' . $attachment_id );

        static $running = false;
        if ( $running ) {
            return $metadata;
        }
        $running = true;

        $file = get_attached_file( $attachment_id );
        if ( $file && file_exists( $file ) ) {
            $generated = wp_generate_attachment_metadata( $attachment_id, $file );
            if ( is_array( $generated ) && ! empty( $generated ) ) {
                $metadata = $generated;
            }
        }

        $running = false;
        return $metadata;
    }

    public static function maybe_add_dimensions( $content ) {
        if ( is_admin() ) {
            return $content;
        }

        $settings = get_option( 'ffasimage_image_tools_settings', array() );
        if ( empty( $settings['add_dimensions'] ) ) {
            return $content;
        }

        return self::add_dimensions_to_html( $content );
    }

    public static function output_lcp_preload() {
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }

        if ( ! ( is_front_page() || is_home() || is_singular() ) ) {
            return;
        }



        $candidate = self::get_current_lcp_candidate();
        if ( empty( $candidate['src'] ) ) {
            return;
        }

        $src = $candidate['src'];
        if ( strpos( $src, 'data:' ) === 0 ) {
            return;
        }

        $attrs = array(
            'rel'  => 'preload',
            'as'   => 'image',
            'href' => esc_url( $src ),
        );

        if ( ! empty( $candidate['srcset'] ) ) {
            $attrs['imagesrcset'] = esc_attr( $candidate['srcset'] );
        }
        if ( ! empty( $candidate['sizes'] ) ) {
            $attrs['imagesizes'] = esc_attr( $candidate['sizes'] );
        }

        $type = self::guess_image_mime_type( $src );
        if ( $type ) {
            $attrs['type'] = $type;
        }

        $html = '<link';
        foreach ( $attrs as $key => $value ) {
            $html .= ' ' . $key . '="' . $value . '"';
        }
        $html .= " />\n";

        // phpcs:ignore
        echo $html;
    }

    public static function get_lcp_candidate_for_report() {
        return self::get_current_lcp_candidate();
    }

    public static function maybe_add_fetchpriority( $html ) {
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return $html;
        }

        $candidate = self::get_current_lcp_candidate();
        if ( empty( $candidate['src'] ) ) {
            return $html;
        }

        if ( stripos( $html, '<img' ) === false ) {
            return $html;
        }

        $candidate_src = self::normalize_image_src( $candidate['src'] );

        return preg_replace_callback( '/<img\\b[^>]*>/i', function( $matches ) use ( $candidate_src ) {
            $tag = $matches[0];
            if ( stripos( $tag, 'fetchpriority' ) !== false ) {
                return $tag;
            }
            if ( ! preg_match( '/\\bsrc\\s*=\\s*["\\\']([^"\\\']+)["\\\']/i', $tag, $src_match ) ) {
                return $tag;
            }
            $src = self::normalize_image_src( $src_match[1] );
            if ( $src === '' || $candidate_src === '' || $src !== $candidate_src ) {
                return $tag;
            }
            return preg_replace( '/<img\\b/i', '<img fetchpriority="high"', $tag, 1 );
        }, $html );
    }

    public static function maybe_add_fetchpriority_attr( $attrs, $attachment, $size ) {
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return $attrs;
        }

        $candidate = self::get_current_lcp_candidate();
        if ( empty( $candidate['src'] ) ) {
            return $attrs;
        }

        $candidate_src = self::normalize_image_src( $candidate['src'] );
        if ( $candidate_src === '' ) {
            return $attrs;
        }

        $src = isset( $attrs['src'] ) ? self::normalize_image_src( $attrs['src'] ) : '';
        if ( $src !== '' && $src === $candidate_src ) {
            $attrs['fetchpriority'] = 'high';
        }

        return $attrs;
    }

    private static function get_current_lcp_candidate() {
        if ( self::$lcp_candidate_cache !== null ) {
            return self::$lcp_candidate_cache;
        }

        self::$lcp_candidate_cache = self::find_lcp_candidate();
        return self::$lcp_candidate_cache;
    }

    private static function add_dimensions_to_html( $html ) {
        if ( stripos( $html, '<img' ) === false ) {
            return $html;
        }

        if ( ! class_exists( 'DOMDocument' ) ) {
            return $html;
        }

        $previous = libxml_use_internal_errors( true );
        $dom = new DOMDocument();
        $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );

        $images = $dom->getElementsByTagName( 'img' );
        if ( ! $images || $images->length === 0 ) {
            return $html;
        }

        $candidate = self::get_current_lcp_candidate();
        $candidate_src = ! empty( $candidate['src'] ) ? self::normalize_image_src( $candidate['src'] ) : '';

        foreach ( $images as $img ) {
            if ( $img->hasAttribute( 'width' ) && $img->hasAttribute( 'height' ) ) {
                // continue to fetchpriority check
            }

            $src = $img->getAttribute( 'src' );
            if ( $src === '' ) {
                continue;
            }

            $dimensions = self::infer_image_dimensions( $img, $src );
            if ( empty( $dimensions['width'] ) || empty( $dimensions['height'] ) ) {
                // still allow fetchpriority
            }

            if ( ! $img->hasAttribute( 'width' ) && ! empty( $dimensions['width'] ) ) {
                $img->setAttribute( 'width', (string) $dimensions['width'] );
            }
            if ( ! $img->hasAttribute( 'height' ) && ! empty( $dimensions['height'] ) ) {
                $img->setAttribute( 'height', (string) $dimensions['height'] );
            }

            if ( $candidate_src !== '' && ! $img->hasAttribute( 'fetchpriority' ) ) {
                $img_src = self::normalize_image_src( $src );
                if ( $img_src !== '' && $img_src === $candidate_src ) {
                    $img->setAttribute( 'fetchpriority', 'high' );
                }
            }
        }

        $body = $dom->getElementsByTagName( 'body' )->item( 0 );
        if ( ! $body ) {
            return $html;
        }

        $output = '';
        foreach ( $body->childNodes as $child ) {
            $output .= $dom->saveHTML( $child );
        }

        return $output === '' ? $html : $output;
    }

    private static function find_lcp_candidate() {
        $page_id = 0;
        if ( is_front_page() ) {
            $page_id = intval( get_option( 'page_on_front' ) );
        } elseif ( is_home() ) {
            $page_id = intval( get_option( 'page_for_posts' ) );
        } elseif ( is_singular() ) {
            $page_id = get_queried_object_id();
        }

        if ( $page_id && ! post_password_required( $page_id ) ) {
            if ( has_post_thumbnail( $page_id ) ) {
                $thumb_id = get_post_thumbnail_id( $page_id );
                $image = wp_get_attachment_image_src( $thumb_id, 'full' );
                $src = $image ? $image[0] : '';
                return array(
                    'src' => $src,
                    'srcset' => wp_get_attachment_image_srcset( $thumb_id, 'full' ),
                    'sizes' => wp_get_attachment_image_sizes( $thumb_id, 'full' ),
                );
            }

            $content = (string) get_post_field( 'post_content', $page_id );
            $found = self::extract_img_from_html( $content );
            if ( ! empty( $found['src'] ) ) {
                return $found;
            }
        }

        return array();
    }

    private static function extract_img_from_html( $html ) {
        if ( trim( $html ) === '' ) {
            return array();
        }

        if ( ! preg_match( '/<img\\b[^>]*>/i', $html, $match ) ) {
            return array();
        }

        $tag = $match[0];
        $src = self::get_img_attr( $tag, 'src' );
        if ( ! $src ) {
            return array();
        }

        return array(
            'src' => $src,
            'srcset' => self::get_img_attr( $tag, 'srcset' ),
            'sizes' => self::get_img_attr( $tag, 'sizes' ),
        );
    }

    private static function get_img_attr( $tag, $attr ) {
        if ( preg_match( '/\\b' . preg_quote( $attr, '/' ) . '\\s*=\\s*["\\\']([^"\\\']+)["\\\']/i', $tag, $match ) ) {
            return $match[1];
        }
        return '';
    }

    private static function guess_image_mime_type( $src ) {
        $path = wp_parse_url( $src, PHP_URL_PATH );
        if ( ! $path ) {
            return '';
        }

        $ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
        switch ( $ext ) {
            case 'jpg':
            case 'jpeg':
                return 'image/jpeg';
            case 'png':
                return 'image/png';
            case 'webp':
                return 'image/webp';
            case 'avif':
                return 'image/avif';
            case 'gif':
                return 'image/gif';
            case 'svg':
                return 'image/svg+xml';
            default:
                return '';
        }
    }

    private static function normalize_image_src( $src ) {
        $src = trim( (string) $src );
        if ( $src === '' ) {
            return '';
        }
        $parts = wp_parse_url( $src );
        if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
            $src = home_url( '/' . ltrim( $src, '/' ) );
            $parts = wp_parse_url( $src );
        }

        if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
            return '';
        }

        $normalized = strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] );
        if ( ! empty( $parts['port'] ) ) {
            $normalized .= ':' . $parts['port'];
        }
        $normalized .= isset( $parts['path'] ) ? $parts['path'] : '/';
        return $normalized;
    }

    private static function infer_image_dimensions( $img, $src ) {
        $src_clean = preg_replace( '/[?#].*$/', '', $src );
        if ( preg_match( '/-(\\d+)x(\\d+)\\.(?:jpe?g|png|gif|webp|avif|heic|heif|tiff)$/i', $src_clean, $matches ) ) {
            return array(
                'width' => (int) $matches[1],
                'height' => (int) $matches[2],
            );
        }

        $attachment_id = 0;
        $class = $img->getAttribute( 'class' );
        if ( $class && preg_match( '/wp-image-(\\d+)/', $class, $id_matches ) ) {
            $attachment_id = (int) $id_matches[1];
        }
        if ( ! $attachment_id ) {
            $attachment_id = attachment_url_to_postid( $src_clean );
        }

        if ( $attachment_id ) {
            $image_data = wp_get_attachment_image_src( $attachment_id, 'full' );
            if ( is_array( $image_data ) && ! empty( $image_data[1] ) && ! empty( $image_data[2] ) ) {
                return array(
                    'width' => (int) $image_data[1],
                    'height' => (int) $image_data[2],
                );
            }
        }

        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['baseurl'] ) && strpos( $src_clean, $uploads['baseurl'] ) === 0 ) {
            $relative = substr( $src_clean, strlen( $uploads['baseurl'] ) );
            $path = trailingslashit( $uploads['basedir'] ) . ltrim( $relative, '/' );
            if ( self::is_safe_upload_file( $path ) ) {
                $size = @getimagesize( $path );
                if ( is_array( $size ) ) {
                    return array(
                        'width' => (int) $size[0],
                        'height' => (int) $size[1],
                    );
                }
            }
        }

        return array();
    }

    public static function auto_convert_to_webp( $metadata, $attachment_id ) {
        $settings = get_option( 'ffasimage_image_tools_settings', array() );
        if ( empty( $settings['webp_enabled'] ) ) {
            return $metadata;
        }

        $keep_original = ! array_key_exists( 'webp_keep_original', $settings ) || ! empty( $settings['webp_keep_original'] );
        $file = get_attached_file( $attachment_id );
        if ( ! self::is_safe_upload_file( $file ) ) {
            return $metadata;
        }

        $path_info = pathinfo( $file );
        $extension = isset( $path_info['extension'] ) ? strtolower( $path_info['extension'] ) : '';
        $allowed_exts = array( 'jpg', 'jpeg', 'png', 'tiff', 'tif', 'avif', 'heif', 'heic' );
        if ( $extension === '' || ! in_array( $extension, $allowed_exts, true ) ) {
            return $metadata;
        }

        $mime_type = get_post_mime_type( $attachment_id );
        if ( ! $mime_type ) {
            $type = wp_check_filetype( $file );
            $mime_type = isset( $type['type'] ) ? $type['type'] : '';
        }
        $allowed_mimes = array( 'image/jpeg', 'image/png', 'image/tiff', 'image/tif', 'image/avif', 'image/heif', 'image/heic' );
        if ( $mime_type !== '' && ! in_array( $mime_type, $allowed_mimes, true ) ) {
            return $metadata;
        }

        $existing_webp_id = absint( get_post_meta( $attachment_id, '_ffasimage_webp_attachment_id', true ) );
        if ( $existing_webp_id ) {
            $migrated = self::migrate_legacy_webp_attachment( $attachment_id, $existing_webp_id, $file, $metadata, $keep_original );
            if ( is_array( $migrated ) ) {
                return $migrated;
            }
            delete_post_meta( $attachment_id, '_ffasimage_webp_attachment_id' );
        }

        if ( ! self::can_create_webp() ) {
            return $metadata;
        }

        $webp_name = wp_unique_filename( $path_info['dirname'], $path_info['filename'] . '.webp' );
        $webp_file = $path_info['dirname'] . '/' . $webp_name;

        if ( ! self::create_webp_file( $file, $mime_type, $webp_file ) ) {
            wp_delete_file( $webp_file );
            return $metadata;
        }

        $size_map = array();
        if ( isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
            $base_dir = $path_info['dirname'];
            foreach ( $metadata['sizes'] as $size_name => $size_data ) {
                if ( empty( $size_data['file'] ) ) {
                    continue;
                }

                $size_file = $base_dir . '/' . basename( $size_data['file'] );
                if ( ! self::is_safe_upload_file( $size_file ) ) {
                    continue;
                }

                $size_path_info = pathinfo( $size_file );
                $size_webp_name = wp_unique_filename( $size_path_info['dirname'], $size_path_info['filename'] . '.webp' );
                $size_webp_file = $size_path_info['dirname'] . '/' . $size_webp_name;
                $size_mime = isset( $size_data['mime-type'] ) ? $size_data['mime-type'] : '';
                if ( $size_mime === '' ) {
                    $type = wp_check_filetype( $size_file );
                    $size_mime = isset( $type['type'] ) ? $type['type'] : '';
                }
                if ( $size_mime === '' ) {
                    $size_mime = $mime_type;
                }

                if ( self::create_webp_file( $size_file, $size_mime, $size_webp_file ) ) {
                    $size_map[ $size_name ] = array(
                        'file' => basename( $size_webp_file ),
                        'path' => $size_webp_file,
                    );
                } else {
                    wp_delete_file( $size_webp_file );
                }
            }
        }

        if ( count( $size_map ) !== count( $metadata['sizes'] ?? array() ) ) {
            foreach ( $size_map as $size ) {
                wp_delete_file( $size['path'] );
            }
            wp_delete_file( $webp_file );
            return $metadata;
        }

        $webp_meta = self::build_webp_metadata( $webp_file, $metadata, $size_map );
        $original_files = self::original_files_from_metadata( $file, $metadata );
        if ( ! self::switch_attachment( $attachment_id, $webp_file, $webp_meta, $file, $metadata ) ) {
            foreach ( $size_map as $size ) {
                wp_delete_file( $size['path'] );
            }
            wp_delete_file( $webp_file );
            return $metadata;
        }
        self::preserve_or_delete_originals( $attachment_id, $original_files, $keep_original );
        delete_post_meta( $attachment_id, '_ffasimage_webp_attachment_id' );

        return $webp_meta;
    }

    private static function switch_attachment( $id, $webp_file, $webp_meta, $original_file, $original_meta ) {
        $old_mime = get_post_mime_type( $id );
        update_attached_file( $id, $webp_file );
        wp_update_post( array( 'ID' => $id, 'post_mime_type' => 'image/webp' ) );
        wp_update_attachment_metadata( $id, $webp_meta );
        if ( get_attached_file( $id ) === $webp_file && 'image/webp' === get_post_mime_type( $id )
            && wp_get_attachment_metadata( $id ) === $webp_meta ) {
            return true;
        }

        update_attached_file( $id, $original_file );
        wp_update_post( array( 'ID' => $id, 'post_mime_type' => $old_mime ) );
        wp_update_attachment_metadata( $id, $original_meta );
        return false;
    }

    private static function migrate_legacy_webp_attachment( $attachment_id, $webp_attachment_id, $original_file, $original_metadata, $keep_original ) {
        $webp_file = get_attached_file( $webp_attachment_id );
        $webp_metadata = wp_get_attachment_metadata( $webp_attachment_id );
        if ( $webp_attachment_id === $attachment_id || ! $webp_file || ! file_exists( $webp_file ) || ! is_array( $webp_metadata ) || 'webp' !== strtolower( pathinfo( $webp_file, PATHINFO_EXTENSION ) ) ) {
            return false;
        }

        $original_files = self::original_files_from_metadata( $original_file, $original_metadata );
        if ( ! self::is_safe_upload_file( $webp_file ) || 'attachment' !== get_post_type( $webp_attachment_id )
            || ! self::switch_attachment( $attachment_id, $webp_file, $webp_metadata, $original_file, $original_metadata ) ) {
            return false;
        }
        self::preserve_or_delete_originals( $attachment_id, $original_files, $keep_original );
        delete_post_meta( $attachment_id, '_ffasimage_webp_attachment_id' );

        // Remove the obsolete duplicate database record without deleting the WebP files
        // that now belong to the original attachment.
        delete_post_meta( $webp_attachment_id, '_wp_attached_file' );
        delete_post_meta( $webp_attachment_id, '_wp_attachment_metadata' );
        wp_delete_attachment( $webp_attachment_id, true );

        return $webp_metadata;
    }

    private static function original_files_from_metadata( $file, $metadata ) {
        $files = array();
        if ( $file && file_exists( $file ) ) {
            $files[] = wp_normalize_path( $file );
        }

        $base_dir = $file ? dirname( $file ) : '';
        if ( $base_dir && ! empty( $metadata['original_image'] ) ) {
            $original_image = wp_normalize_path( trailingslashit( $base_dir ) . basename( $metadata['original_image'] ) );
            if ( file_exists( $original_image ) ) {
                $files[] = $original_image;
            }
        }
        if ( $base_dir && ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
            foreach ( $metadata['sizes'] as $size ) {
                if ( empty( $size['file'] ) ) {
                    continue;
                }
                $size_file = wp_normalize_path( trailingslashit( $base_dir ) . basename( $size['file'] ) );
                if ( file_exists( $size_file ) ) {
                    $files[] = $size_file;
                }
            }
        }

        return array_values( array_unique( $files ) );
    }

    private static function preserve_or_delete_originals( $attachment_id, array $files, $keep_original ) {
        if ( $keep_original ) {
            update_post_meta( $attachment_id, '_ffasimage_webp_original_files', $files );
            return;
        }

        foreach ( $files as $file ) {
            if ( self::is_safe_upload_file( $file ) && file_exists( $file ) ) {
                wp_delete_file( $file );
            }
        }
        delete_post_meta( $attachment_id, '_ffasimage_webp_original_files' );
    }

    public static function cleanup_preserved_originals( $attachment_id ) {
        $files = get_post_meta( $attachment_id, '_ffasimage_webp_original_files', true );
        $files = array_merge( is_array( $files ) ? $files : array(), get_post_meta( $attachment_id, '_ffasimage_original_backup', false ) );
        foreach ( $files as $file ) {
            if ( self::is_safe_upload_file( $file ) && file_exists( $file ) ) {
                wp_delete_file( $file );
            }
        }
    }

    private static function is_safe_upload_file( $file ) {
        $uploads = wp_upload_dir();
        $base = realpath( $uploads['basedir'] );
        $path = is_string( $file ) && '' !== $file ? realpath( $file ) : false;
        return $base && $path && is_file( $path ) && ! is_link( $file )
            && 0 === strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $base ) ) );
    }

    private static function can_create_webp() {
        if ( function_exists( 'imagewebp' ) ) {
            return true;
        }

        if ( function_exists( 'wp_image_editor_supports' ) ) {
            return wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
        }

        return false;
    }

    private static function create_webp_file( $file, $mime_type, $webp_file ) {
        if ( ! file_exists( $file ) ) {
            return false;
        }

        if ( function_exists( 'imagewebp' ) && in_array( $mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
            $image = null;
            if ( $mime_type === 'image/jpeg' ) {
                $image = @imagecreatefromjpeg( $file );
            } elseif ( $mime_type === 'image/png' ) {
                $image = @imagecreatefrompng( $file );
                if ( $image ) {
                    if ( function_exists( 'imageistruecolor' ) && function_exists( 'imagepalettetotruecolor' ) ) {
                        if ( ! imageistruecolor( $image ) ) {
                            imagepalettetotruecolor( $image );
                        }
                    } elseif ( function_exists( 'imageistruecolor' ) && ! imageistruecolor( $image ) ) {
                        $width = imagesx( $image );
                        $height = imagesy( $image );
                        if ( $width && $height && function_exists( 'imagecreatetruecolor' ) ) {
                            $truecolor = imagecreatetruecolor( $width, $height );
                            imagealphablending( $truecolor, false );
                            imagesavealpha( $truecolor, true );
                            imagecopy( $truecolor, $image, 0, 0, 0, 0, $width, $height );
                            imagedestroy( $image );
                            $image = $truecolor;
                        }
                    }
                    imagealphablending( $image, false );
                    imagesavealpha( $image, true );
                }
            }

            if ( $image ) {
                $result = imagewebp( $image, $webp_file, 85 );
                imagedestroy( $image );

                if ( $result && 'image/webp' === wp_get_image_mime( $webp_file ) ) {
                    return true;
                }
            }
        }

        if ( ! function_exists( 'wp_get_image_editor' ) ) {
            return false;
        }

        $editor = wp_get_image_editor( $file );
        if ( is_wp_error( $editor ) ) {
            return false;
        }

        if ( method_exists( $editor, 'supports_mime_type' ) && ! $editor->supports_mime_type( 'image/webp' ) ) {
            return false;
        }

        $saved = $editor->save( $webp_file, 'image/webp' );
        if ( is_wp_error( $saved ) ) {
            return false;
        }

        return ! empty( $saved['path'] ) && $saved['path'] === $webp_file && 'image/webp' === wp_get_image_mime( $webp_file );
    }

    private static function build_webp_metadata( $webp_file, $metadata, $size_map ) {
        $image_size = @getimagesize( $webp_file );
        $width = $image_size ? $image_size[0] : ( isset( $metadata['width'] ) ? $metadata['width'] : 0 );
        $height = $image_size ? $image_size[1] : ( isset( $metadata['height'] ) ? $metadata['height'] : 0 );

        $webp_meta = array(
            'width'      => $width,
            'height'     => $height,
            'file'       => self::relative_upload_path( $webp_file ),
            'filesize'   => filesize( $webp_file ),
            'sizes'      => array(),
            'image_meta' => isset( $metadata['image_meta'] ) ? $metadata['image_meta'] : array(),
        );

        foreach ( $size_map as $size_name => $size_info ) {
            if ( empty( $size_info['path'] ) ) {
                continue;
            }
            $size_data = @getimagesize( $size_info['path'] );
            $webp_meta['sizes'][ $size_name ] = array(
                'file'      => $size_info['file'],
                'filesize'  => filesize( $size_info['path'] ),
                'width'     => $size_data ? $size_data[0] : 0,
                'height'    => $size_data ? $size_data[1] : 0,
                'mime-type' => 'image/webp',
            );
        }

        return $webp_meta;
    }

    private static function relative_upload_path( $path ) {
        $uploads = wp_upload_dir();
        $base_dir = isset( $uploads['basedir'] ) ? wp_normalize_path( $uploads['basedir'] ) : '';
        $path = wp_normalize_path( $path );

        if ( $base_dir && strpos( $path, $base_dir ) === 0 ) {
            return ltrim( substr( $path, strlen( $base_dir ) ), '/' );
        }

        return basename( $path );
    }

    public static function ajax_get_base64() {
        check_ajax_referer( 'ffasimage-image-tools', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'ffas-image-webp' ) ) );
        }

        $attachment_id = isset( $_POST['attachment_id'] ) ? intval( $_POST['attachment_id'] ) : 0;
        if ( ! $attachment_id ) {
            wp_send_json_error( array( 'message' => __( 'Invalid image ID.', 'ffas-image-webp' ) ) );
        }

        $file = get_attached_file( $attachment_id );
        if ( ! self::is_safe_upload_file( $file ) ) {
            wp_send_json_error( array( 'message' => __( 'Image file not found.', 'ffas-image-webp' ) ) );
        }

        $mime_type = get_post_mime_type( $attachment_id );
        if ( ! in_array( $mime_type, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml' ) ) ) {
            wp_send_json_error( array( 'message' => __( 'Unsupported image format.', 'ffas-image-webp' ) ) );
        }

        if ( filesize( $file ) > 5 * MB_IN_BYTES ) {
            wp_send_json_error( array( 'message' => __( 'Select an image of 5 MB or less for Base64 encoding.', 'ffas-image-webp' ) ) );
        }
        $data = file_get_contents( $file );
        if ( $data === false ) {
            wp_send_json_error( array( 'message' => __( 'Failed to read image file.', 'ffas-image-webp' ) ) );
        }

        $base64 = base64_encode( $data );
        $data_uri = 'data:' . $mime_type . ';base64,' . $base64;

        wp_send_json_success( array(
            'base64'   => $base64,
            'data_uri' => $data_uri,
            'mime'     => $mime_type,
        ) );
    }

    public static function render_media_bulk_button() {
        if ( ! function_exists( 'get_current_screen' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || $screen->id !== 'upload' ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings = get_option( 'ffasimage_image_tools_settings', array() );
        $webp_enabled = ! empty( $settings['webp_enabled'] );

        if ( isset( $_GET['_ffasimage_notice'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_ffasimage_notice'] ) ), 'ffasimage_bulk_notice' ) ) {
            $status = isset( $_GET['ffasimage_webp_bulk'] ) ? sanitize_key( wp_unslash( $_GET['ffasimage_webp_bulk'] ) ) : '';
            if ( 'done' === $status ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended - read-only param, sanitized inline.
                $converted = isset( $_GET['ffasimage_webp_converted'] ) ? intval( wp_unslash( $_GET['ffasimage_webp_converted'] ) ) : 0;
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended - read-only param, sanitized inline.
                $processed = isset( $_GET['ffasimage_webp_processed'] ) ? intval( wp_unslash( $_GET['ffasimage_webp_processed'] ) ) : 0;
                echo '<div class="notice notice-success is-dismissible"><p>' .
                    sprintf(
                        /* translators: 1: number of images processed, 2: number converted to WebP. */
                        esc_html__( 'WebP conversion complete. %1$d images processed, %2$d converted. Image URLs were updated to .webp automatically.', 'ffas-image-webp' ),
                        absint( $processed ),
                        absint( $converted )
                    ) .
                    '</p></div>';
            } elseif ( 'disabled' === $status ) {
                echo '<div class="notice notice-warning is-dismissible"><p>' .
                    esc_html__( 'Enable WebP auto-conversion in Image Tools to run this action. All image URLs will be updated to .webp automatically.', 'ffas-image-webp' ) .
                    '</p></div>';
            }
        }

        ?>
        <div class="notice notice-info">
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'ffasimage_convert_all_webp' ); ?>
                <input type="hidden" name="action" value="ffasimage_convert_all_webp" />
                <button type="submit" class="button button-primary" <?php disabled( ! $webp_enabled ); ?>>
                    <?php esc_html_e( 'Convert all images to WebP', 'ffas-image-webp' ); ?>
                </button>
                <?php if ( ! $webp_enabled ) : ?>
                    <span style="margin-left: 8px;"><?php esc_html_e( 'Enable WebP auto-conversion in Image Tools to run this action.', 'ffas-image-webp' ); ?></span>
                <?php endif; ?>
            </form>
        </div>
        <?php
    }

    public static function handle_bulk_convert() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'ffas-image-webp' ) );
        }

        check_admin_referer( 'ffasimage_convert_all_webp' );

        $settings = get_option( 'ffasimage_image_tools_settings', array() );
        if ( empty( $settings['webp_enabled'] ) ) {
            wp_safe_redirect( add_query_arg( array( 'ffasimage_webp_bulk' => 'disabled', '_ffasimage_notice' => wp_create_nonce( 'ffasimage_bulk_notice' ) ), admin_url( 'upload.php' ) ) );
            exit;
        }

        $allowed_mimes = array( 'image/jpeg', 'image/png', 'image/tiff', 'image/tif', 'image/avif', 'image/heif', 'image/heic' );
        $per_page = 50;
        $processed = 0;
        $converted = 0;
        $count_query = new WP_Query( array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => $allowed_mimes,
            'orderby' => 'ID',
            'order' => 'ASC',
            'posts_per_page' => $per_page,
            'paged'          => 1,
            'fields'         => 'ids',
        ) );

        // Work backwards so changing a converted attachment's MIME type cannot
        // shift later pages and cause half of the library to be skipped.
        for ( $paged = max( 1, intval( $count_query->max_num_pages ) ); $paged >= 1; $paged-- ) {
            $query = new WP_Query( array(
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'post_mime_type' => $allowed_mimes,
            'orderby' => 'ID',
            'order' => 'ASC',
                'posts_per_page' => $per_page,
                'paged'          => $paged,
                'fields'         => 'ids',
            ) );

            if ( ! $query->have_posts() ) {
                break;
            }

            foreach ( $query->posts as $attachment_id ) {
                $processed++;
                $original_metadata = wp_get_attachment_metadata( $attachment_id );
                if ( ! is_array( $original_metadata ) ) {
                    $original_metadata = array();
                }

                $new_metadata = self::auto_convert_to_webp( $original_metadata, $attachment_id );
                if ( $new_metadata !== $original_metadata ) {
                    wp_update_attachment_metadata( $attachment_id, $new_metadata );
                    if ( ! empty( $new_metadata['file'] ) && 'webp' === strtolower( pathinfo( $new_metadata['file'], PATHINFO_EXTENSION ) ) ) {
                        $converted++;
                    }
                }
                if ( $new_metadata !== $original_metadata ) {
                    self::replace_urls_in_database( self::build_webp_replacements( $original_metadata, $new_metadata ) );
                }
            }
        }



        $redirect = add_query_arg(
            array(
                '_ffasimage_notice' => wp_create_nonce( 'ffasimage_bulk_notice' ),
                'ffasimage_webp_bulk' => 'done',
                'ffasimage_webp_converted' => $converted,
                'ffasimage_webp_processed' => $processed,
            ),
            admin_url( 'upload.php' )
        );
        wp_safe_redirect( $redirect );
        exit;
    }

    private static function build_webp_replacements( $original_metadata, $webp_metadata ) {
        if ( empty( $original_metadata['file'] ) || empty( $webp_metadata['file'] ) ) {
            return array();
        }

        $uploads = wp_upload_dir();
        $baseurl = trailingslashit( $uploads['baseurl'] );
        $basedir = trailingslashit( $uploads['basedir'] );

        $original_relative = ltrim( $original_metadata['file'], '/' );
        $webp_relative = ltrim( $webp_metadata['file'], '/' );
        $original_dir = dirname( $original_relative );
        $original_dir = $original_dir === '.' ? '' : trailingslashit( $original_dir );
        $webp_dir = dirname( $webp_relative );
        $webp_dir = $webp_dir === '.' ? '' : trailingslashit( $webp_dir );

        $files = array( $original_relative => $webp_relative );
        if ( ! empty( $original_metadata['original_image'] ) ) {
            $files[ $original_dir . basename( $original_metadata['original_image'] ) ] = $webp_relative;
        }
        if ( ! empty( $original_metadata['sizes'] ) && is_array( $original_metadata['sizes'] ) &&
            ! empty( $webp_metadata['sizes'] ) && is_array( $webp_metadata['sizes'] ) ) {
            foreach ( $original_metadata['sizes'] as $size_name => $size ) {
                if ( empty( $size['file'] ) || empty( $webp_metadata['sizes'][ $size_name ]['file'] ) ) {
                    continue;
                }
                $files[ $original_dir . $size['file'] ] = $webp_dir . $webp_metadata['sizes'][ $size_name ]['file'];
            }
        }

        $replacements = array();
        foreach ( $files as $old_file => $new_file ) {
            if ( ! preg_match( '/\.(jpe?g|png|tiff?|avif|hei[cf])$/i', $old_file ) ||
                'webp' !== strtolower( pathinfo( $new_file, PATHINFO_EXTENSION ) ) ) {
                continue;
            }
            $webp_path = $basedir . $new_file;
            if ( ! file_exists( $webp_path ) ) {
                continue;
            }
            $old_url = $baseurl . $old_file;
            $new_url = $baseurl . $new_file;
            $replacements[ $old_url ] = $new_url;

            $old_path = wp_parse_url( $old_url, PHP_URL_PATH );
            $new_path = wp_parse_url( $new_url, PHP_URL_PATH );
            if ( $old_path && $new_path ) {
                $replacements[ $old_path ] = $new_path;
            }
        }

        return $replacements;
    }

    private static function replace_urls_in_database( array $replacements ) {
        global $wpdb;

        $post_ids_to_clean = array();
        $option_names_to_clean = array();

        foreach ( $replacements as $old => $new ) {
            if ( $old === $new ) {
                continue;
            }
            $like = '%' . $wpdb->esc_like( $old ) . '%';

            $posts = $wpdb->get_results(
                $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s", $like )
            );
            foreach ( $posts as $post ) {
                $content = self::replace_url( $post->post_content, $old, $new );
                if ( $content !== $post->post_content ) {
                    $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post->ID, 'post_content' => $post->post_content ) );
                    $post_ids_to_clean[] = $post->ID;
                }
            }

            $meta_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s AND meta_key NOT IN ('_ffasimage_webp_original_files', '_ffasimage_original_backup', '_wp_attachment_metadata', '_wp_attachment_backup_sizes', '_wp_attached_file')",
                    $like
                )
            );

            foreach ( $meta_rows as $row ) {
                $value = $row->meta_value;
                $updated = self::replace_in_maybe_serialized( $value, $old, $new );
                if ( $updated !== $value ) {
                    $post_ids_to_clean[] = absint( $row->post_id );
                    $wpdb->update(
                        $wpdb->postmeta,
                        array( 'meta_value' => $updated ),
                        array( 'meta_id' => $row->meta_id, 'meta_value' => $value ),
                        array( '%s' ),
                        array( '%d', '%s' )
                    );
                }
            }

            $option_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_value LIKE %s",
                    $like
                )
            );

            foreach ( $option_rows as $row ) {
                $value = $row->option_value;
                $updated = self::replace_in_maybe_serialized( $value, $old, $new );
                if ( $updated !== $value ) {
                    $option_names_to_clean[] = $row->option_name;
                    $wpdb->update(
                        $wpdb->options,
                        array( 'option_value' => $updated ),
                        array( 'option_id' => $row->option_id, 'option_value' => $value ),
                        array( '%s' ),
                        array( '%d', '%s' )
                    );
                }
            }
        }

        foreach ( array_unique( array_filter( $post_ids_to_clean ) ) as $post_id ) {
            clean_post_cache( $post_id );
        }
        foreach ( array_unique( array_filter( $option_names_to_clean ) ) as $option_name ) {
            wp_cache_delete( $option_name, 'options' );
        }
        if ( $option_names_to_clean ) {
            wp_cache_delete( 'alloptions', 'options' );
        }
    }

    private static function replace_url( $text, $old, $new ) {
        // Only replace complete URLs, including root-relative URLs in markup or CSS.
        $pattern = '~(?<![a-zA-Z0-9_./:%-])' . preg_quote( $old, '~' ) . '(?=$|[?#\s\x22\x27<>,)\]\x7d&])~';
        return preg_replace_callback( $pattern, static function () use ( $new ) {
            return $new;
        }, $text );
    }

    private static function replace_in_maybe_serialized( $value, $old, $new ) {
        if ( is_serialized( $value ) ) {
            // Leave serialized objects and references to their owning plugin.
            if ( preg_match( '/(?:^|[;{}])(?:O|C|E|R|r):/', $value ) ) {
                return $value;
            }
            $data = unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Scalar/array values only.

            $data = self::replace_in_data( $data, $old, $new );
            return serialize( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Preserve the original storage format.
        }

        return is_string( $value ) ? self::replace_url( $value, $old, $new ) : $value;
    }

    private static function replace_in_data( $data, $old, $new ) {
        if ( is_string( $data ) ) {
            return self::replace_url( $data, $old, $new );
        }
        if ( is_array( $data ) ) {
            foreach ( $data as $key => $value ) {
                $data[ $key ] = self::replace_in_data( $value, $old, $new );
            }
            return $data;
        }
        return $data;
    }

}
