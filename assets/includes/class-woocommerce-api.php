<?php
/**
 * WooCommerce API handler for Odoo WooCommerce Sync
 */

if (!defined('ABSPATH')) {
    exit;
}

class OdooWC_WooCommerce_API {
    
    private $settings;
    private $base_url;
    
    public function __construct() {
        $settings_handler = new OdooWC_Settings();
        $this->settings = $settings_handler->get_settings();
        $this->base_url = get_site_url();
    }
    
    /**
     * Make authenticated request to WooCommerce API
     */
    private function make_request($endpoint, $method = 'GET', $data = null) {
        if (empty($this->settings['wc_consumer_key']) || empty($this->settings['wc_consumer_secret'])) {
            error_log("❌ WooCommerce API credentials not configured");
            return false;
        }
        
        $url = $this->base_url . "/wp-json/wc/v3/" . ltrim($endpoint, '/');
        $url .= (strpos($url, '?') !== false ? '&' : '?') . 
                "consumer_key=" . $this->settings['wc_consumer_key'] . 
                "&consumer_secret=" . $this->settings['wc_consumer_secret'];
        
        $args = array(
            'method' => $method,
            'headers' => array(
                'Content-Type' => 'application/json'
            ),
            'timeout' => 30
        );
        
        if ($data && in_array($method, ['POST', 'PUT'])) {
            $args['body'] = json_encode($data);
        }
        
        $response = wp_remote_request($url, $args);
        
        if (is_wp_error($response)) {
            error_log("❌ WooCommerce API error: " . $response->get_error_message());
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $response_code = wp_remote_retrieve_response_code($response);
        
        if ($response_code >= 400) {
            error_log("❌ WooCommerce API HTTP error $response_code: $body");
            return false;
        }
        
        return json_decode($body, true);
    }
    
    /**
     * Get existing product by name
     */
    public function get_product_by_name($product_name) {
        $products = $this->make_request("products?search=" . urlencode($product_name));
        
        if (!$products) {
            return null;
        }
        
        foreach ($products as $product) {
            if (isset($product['name']) && $product['name'] === $product_name) {
                return $product;
            }
        }
        
        return null;
    }
    
    /**
     * Get WooCommerce categories
     */
    public function get_categories() {
        // First get custom categories from CPT UI
        $custom_categories = $this->get_custom_cpt_ui_categories();
        
        $category_map = [];
        foreach ($custom_categories as $name => $id) {
            $category_map[strtolower($name)] = $id;
        }
        
        // Now get WooCommerce categories
        $categories = $this->make_request("products/categories?per_page=100");
        
        if ($categories) {
            foreach ($categories as $category) {
                $category_map[strtolower($category["name"])] = $category["id"];
            }
        }
        
        error_log("✅ WooCommerce categories fetched: " . json_encode(array_keys($category_map)));
        return $category_map;
    }
    
    /**
     * Get custom CPT UI categories
     */
    private function get_custom_cpt_ui_categories() {
        $custom_categories = get_terms([
            'taxonomy'   => 'rental_cat',
            'hide_empty' => false
        ]);
        
        $category_list = [];
        if (!is_wp_error($custom_categories)) {
            foreach ($custom_categories as $category) {
                $category_list[strtolower($category->name)] = $category->term_id;
            }
        }
        
        return $category_list;
    }
    
    /**
     * Get WooCommerce tags
     */
    public function get_tags() {
        $tags = $this->make_request("products/tags?per_page=100");
        
        if (!$tags) {
            return [];
        }
        
        $tag_map = [];
        foreach ($tags as $tag) {
            $tag_map[strtolower($tag["name"])] = $tag["id"];
        }
        
        error_log("🏷️ WooCommerce tags fetched: " . count($tag_map) . " tags");
        return $tag_map;
    }
    
    /**
     * Create new tag
     */
    public function create_tag($tag_name) {
        $data = ["name" => $tag_name];
        $result = $this->make_request("products/tags", 'POST', $data);
        
        return $result["id"] ?? null;
    }
    
    /**
     * Create or update product
     */
    public function save_product($product_data, $product_id = null) {
        if ($product_id) {
            // Update existing product
            return $this->make_request("products/$product_id", 'PUT', $product_data);
        } else {
            // Create new product
            return $this->make_request("products", 'POST', $product_data);
        }
    }
    
    /**
     * Get product variations
     */
    public function get_product_variations($product_id) {
        return $this->make_request("products/$product_id/variations");
    }
    
    /**
     * Create or update product variation
     */
    public function save_product_variation($product_id, $variation_data, $variation_id = null) {
        if ($variation_id) {
            // Update existing variation
            return $this->make_request("products/$product_id/variations/$variation_id", 'PUT', $variation_data);
        } else {
            // Create new variation
            return $this->make_request("products/$product_id/variations", 'POST', $variation_data);
        }
    }
    
    /**
     * Test WooCommerce connection
     */
    public function test_connection() {
        if (empty($this->settings['wc_consumer_key']) || empty($this->settings['wc_consumer_secret'])) {
            return array('success' => false, 'message' => 'Missing WooCommerce credentials');
        }
        
        $result = $this->make_request("system_status");
        
        if ($result && isset($result['environment'])) {
            return array(
                'success' => true, 
                'message' => 'Connection successful! WooCommerce version: ' . ($result['environment']['version'] ?? 'Unknown')
            );
        } else {
            return array('success' => false, 'message' => 'Connection failed. Please check your credentials.');
        }
    }
}

// Add AJAX handler for connection testing
add_action('wp_ajax_test_api_connection', 'handle_test_api_connection');

function handle_test_api_connection() {
    if (!wp_verify_nonce($_POST['nonce'], 'test_connection')) {
        wp_die('Security check failed');
    }
    
    if (!current_user_can('manage_options')) {
        wp_die('Insufficient permissions');
    }
    
    $type = sanitize_text_field($_POST['type']);
    
    if ($type === 'woocommerce') {
        $api = new OdooWC_WooCommerce_API();
        $result = $api->test_connection();
    } elseif ($type === 'odoo') {
        $api = new OdooWC_Odoo_API();
        $result = $api->test_connection();
    } else {
        wp_send_json_error('Invalid connection type');
        return;
    }
    
    if ($result['success']) {
        wp_send_json_success($result['message']);
    } else {
        wp_send_json_error($result['message']);
    }
}
?>