<?php
/**
 * Odoo API handler for Odoo WooCommerce Sync
 */

if (!defined('ABSPATH')) {
    exit;
}

class OdooWC_Odoo_API {
    
    private $settings;
    
    public function __construct() {
        $settings_handler = new OdooWC_Settings();
        $this->settings = $settings_handler->get_settings();
    }
    
    /**
     * Make API call to Odoo
     */
    private function make_api_call($model, $method, $domain = [], $fields = []) {
        if (empty($this->settings['odoo_url']) || empty($this->settings['odoo_db']) || 
            empty($this->settings['odoo_uid']) || empty($this->settings['odoo_password'])) {
            error_log("❌ Odoo API credentials not configured");
            return false;
        }
        
        $data = [
            "jsonrpc" => "2.0",
            "method" => "call",
            "params" => [
                "service" => "object",
                "method" => "execute_kw",
                "args" => [
                    $this->settings['odoo_db'],
                    intval($this->settings['odoo_uid']),
                    $this->settings['odoo_password'],
                    $model,
                    $method,
                    [$domain],
                    $fields ? ["fields" => $fields] : []
                ]
            ],
            "id" => rand(1, 1000)
        ];
        
        $options = [
            "http" => [
                "header" => "Content-Type: application/json\r\n",
                "method" => "POST",
                "content" => json_encode($data)
            ]
        ];
        
        $context = stream_context_create($options);
        $result = file_get_contents($this->settings['odoo_url'], false, $context);
        
        if ($result === FALSE) {
            error_log("❌ Failed to make API call to Odoo for model: $model");
            return false;
        }
        
        $decoded_result = json_decode($result, true);
        
        if (isset($decoded_result['error'])) {
            error_log("❌ Odoo API error: " . json_encode($decoded_result['error']));
            return false;
        }
        
        return $decoded_result["result"] ?? false;
    }
    
    /**
     * Get rental prices from Odoo
     */
    public function get_rental_prices() {
        return $this->make_api_call(
            "product.pricing",
            "search_read",
            [],
            ["price", "recurrence_id", "product_template_id"]
        );
    }
    
    /**
     * Get products from Odoo
     */
    public function get_products() {
        $products = $this->make_api_call(
            "product.template",
            "search_read",
            [["website_published", "=", true]],
            ["id", "name", "list_price", "qty_available", "default_code", "description_sale", 
             "image_512", "public_categ_ids", "product_tag_ids", "website_url"]
        );
        
        if (!$products) {
            return [];
        }
        
        // Fetch and merge rental prices
        $rental_prices = $this->get_rental_prices();
        $rental_map = [];
        
        if ($rental_prices) {
            foreach ($rental_prices as $price) {
                $product_id = $price["product_template_id"][0];  
                $recurrence_id = $price["recurrence_id"][1];  
                $rental_price = $price["price"];
                
                if (!isset($rental_map[$product_id])) {
                    $rental_map[$product_id] = ["per_day" => null, "per_week" => null];
                }
                
                if (stripos($recurrence_id, "Daily") !== false) {
                    $rental_map[$product_id]["per_day"] = $rental_price;
                } elseif (stripos($recurrence_id, "Weekly") !== false) {
                    $rental_map[$product_id]["per_week"] = $rental_price;
                }
            }
        }
        
        // Merge rental prices and tags into products
        foreach ($products as &$product) {
            $product["tags"] = !empty($product["product_tag_ids"]) ? 
                $this->get_tag_names($product["product_tag_ids"]) : [];
            
            $product_id = $product["id"];
            
            // Set rental prices (if found)
            if (isset($rental_map[$product_id])) {
                $product["rental_price_per_day"] = $rental_map[$product_id]["per_day"] ?? null;
                $product["rental_price_per_week"] = $rental_map[$product_id]["per_week"] ?? null;
            }
        }
        
        return $products;
    }
    
    /**
     * Get category name by ID
     */
    public function get_category_name_by_id($category_id) {
        $categories = $this->make_api_call(
            "product.public.category",
            "search_read",
            [["id", "=", $category_id]],
            ["name"]
        );
        
        return $categories[0]["name"] ?? null;
    }
    
    /**
     * Get tag names by IDs
     */
    public function get_tag_names($tag_ids) {
        if (empty($tag_ids)) {
            return [];
        }
        
        $tags = $this->make_api_call(
            "product.tag",
            "search_read",
            [["id", "in", $tag_ids]],
            ["id", "name"]
        );
        
        if (!$tags) {
            return [];
        }
        
        return array_map(fn($tag) => $tag["name"], $tags);
    }
    
    /**
     * Test Odoo connection
     */
    public function test_connection() {
        if (empty($this->settings['odoo_url']) || empty($this->settings['odoo_db']) || 
            empty($this->settings['odoo_uid']) || empty($this->settings['odoo_password'])) {
            return array('success' => false, 'message' => 'Missing Odoo credentials');
        }
        
        $result = $this->make_api_call("res.users", "search_read", [["id", "=", $this->settings['odoo_uid']]], ["name"]);
        
        if ($result && !empty($result)) {
            return array('success' => true, 'message' => 'Connection successful! Connected as: ' . $result[0]['name']);
        } else {
            return array('success' => false, 'message' => 'Connection failed. Please check your credentials.');
        }
    }
}
?>