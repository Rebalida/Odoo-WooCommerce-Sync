<?php
/**
 * Image handler for Odoo WooCommerce Sync
 */

if (!defined('ABSPATH')) {
    exit;
}

class OdooWC_Image_Handler {
    
    /**
     * Upload image to WordPress media library
     */
    public function upload_image_to_wordpress($base64_image, $filename) {
        if (!$base64_image) {
            return null;
        }

        $clean_filename = sanitize_file_name($filename);
        $filename_without_ext = pathinfo($clean_filename, PATHINFO_FILENAME);

        global $wpdb;

        // Check for any existing image with the same base name
        $like_pattern = $filename_without_ext . '%';
        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = '_wp_attached_file'
             AND (meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s)
             ORDER BY post_id DESC LIMIT 1",
            $like_pattern . '.jpg',
            $like_pattern . '.jpeg',
            $like_pattern . '.webp',
            $like_pattern . '.png'
        ));

        if ($attachment_id) {
            $existing_url = wp_get_attachment_url($attachment_id);
            if ($existing_url) {
                error_log("✅ REUSING existing image by filename: " . $clean_filename);
                return $existing_url;
            }
        }

        // Check by content hash if no filename match
        $image_data = base64_decode($base64_image);
        if (!$image_data) {
            error_log("❌ Failed to decode base64 image for: " . $filename);
            return null;
        }
        
        $image_hash = md5($image_data);
        $existing_by_hash = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} 
            WHERE meta_key = '_image_hash' 
            AND meta_value = %s 
            LIMIT 1",
            $image_hash
        ));

        if ($existing_by_hash) {
            $existing_url = wp_get_attachment_url($existing_by_hash);
            if ($existing_url) {
                error_log("✅ REUSING identical image by content hash: " . $filename);
                return $existing_url;
            }
        }

        // Only upload if no existing image found
        error_log("🔄 UPLOADING new image: " . $clean_filename);
        
        $upload_dir = wp_upload_dir();
        $temp_file = $upload_dir['path'] . '/' . $clean_filename;

        if (!file_put_contents($temp_file, $image_data)) {
            error_log("❌ Failed to write temp file for: " . $filename);
            return null;
        }

        // Detect actual file type
        $file_info = wp_check_filetype($clean_filename);
        $mime_type = $file_info['type'] ?: 'image/jpeg';

        $upload = wp_upload_bits($clean_filename, null, file_get_contents($temp_file));

        if (!$upload['url']) {
            unlink($temp_file);
            error_log("❌ Failed to upload image: " . $clean_filename);
            return null;
        }

        $attachment = [
            'post_mime_type' => $mime_type,
            'post_title'     => $filename_without_ext,
            'post_content'   => '',
            'post_status'    => 'inherit'
        ];

        $attach_id = wp_insert_attachment($attachment, $upload['file']);

        if (!is_wp_error($attach_id)) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            wp_generate_attachment_metadata($attach_id, $upload['file']);
            update_post_meta($attach_id, '_image_hash', $image_hash);
            error_log("✅ Uploaded new image: " . $clean_filename);
        } else {
            error_log("❌ Failed to create attachment: " . $clean_filename);
            unlink($temp_file);
            return null;
        }

        unlink($temp_file);
        return wp_get_attachment_url($attach_id);
    }
    
    /**
     * Check if product already has images
     */
    public function product_has_images($product_data) {
        return !empty($product_data['images']) && count($product_data['images']) > 0;
    }
    
    /**
     * Check for existing image by filename
     */
    public function check_existing_image_by_filename($filename) {
        global $wpdb;

        $clean_filename = sanitize_file_name($filename);
        $filename_without_ext = pathinfo($clean_filename, PATHINFO_FILENAME);
        
        // First check by post_title (attachment title)
        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} 
            WHERE post_type = 'attachment' 
            AND post_title = %s 
            ORDER BY ID DESC LIMIT 1",
            $filename_without_ext
        ));

        // If not found by title, check by actual filename in post_name (slug)
        if (!$attachment_id) {
            $attachment_id = $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} 
                WHERE post_type = 'attachment' 
                AND post_name = %s 
                ORDER BY ID DESC LIMIT 1",
                $filename_without_ext
            ));
        }

        // If still not found, check by meta_value (actual file path)
        if (!$attachment_id) {
            $attachment_id = $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} 
                WHERE meta_key = '_wp_attached_file' 
                AND meta_value LIKE %s 
                ORDER BY post_id DESC LIMIT 1",
                '%' . $clean_filename
            ));
        }

        if ($attachment_id) {
            $attachment_url = wp_get_attachment_url($attachment_id);
            if ($attachment_url) {
                error_log("✅ Found existing image: " . $clean_filename . " (ID: " . $attachment_id . ")");
                return $attachment_url;
            }
        }

        return null;
    }
    
    /**
     * Process product image
     */
    public function process_product_image($product, $existing_product = null) {
        $has_existing_images = false;
        $should_update_images = false;
        $image_url = null;
        
        // Check if product exists and has images
        if ($existing_product && !empty($existing_product['images'])) {
            foreach ($existing_product['images'] as $img) {
                if (!empty($img['src'])) {
                    $has_existing_images = true;
                    break;
                }
            }
        }
        
        // Only process image if product doesn't have existing images
        if (!$has_existing_images && !empty($product["image_512"])) {
            $image_filename = !empty($product["default_code"]) 
                ? $product["default_code"] . ".jpg" 
                : "product_" . $product["id"] . ".jpg";
                
            $image_url = $this->upload_image_to_wordpress($product["image_512"], $image_filename);
            
            if ($image_url) {
                echo "✅ New image uploaded for product '{$product['name']}'<br>";
                $should_update_images = true;
            }
        } elseif ($has_existing_images) {
            echo "ℹ️ Product '{$product['name']}' already has images - skipping image upload<br>";
        }
        
        return array(
            'image_url' => $image_url,
            'should_update_images' => $should_update_images
        );
    }
}
?>