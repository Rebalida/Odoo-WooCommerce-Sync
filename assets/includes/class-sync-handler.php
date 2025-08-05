<?php
/**
 * Sync handler for Odoo WooCommerce Sync
 */

if (!defined('ABSPATH')) {
    exit;
}

class OdooWC_Sync_Handler {
    
    private $odoo_api;
    private $wc_api;
    private $image_handler;
    
    public function __construct() {
        $this->odoo_api = new OdooWC_Odoo_API();
        $this->wc_api = new OdooWC_WooCommerce_API();
        $this->image_handler = new OdooWC_Image_Handler();
    }
    
    /**
     * Main sync function
     */
    public function sync_products() {
        error_log("🚀 Starting Odoo to WooCommerce product sync...");
        echo "<h2>🚀 Starting Product Sync</h2>";

        try {
            // Get products from Odoo
            $odoo_products = $this->odoo_api->get_products();
            if (!$odoo_products) {
                error_log("❌ No products fetched from Odoo.");
                echo "❌ No products fetched from Odoo.<br>";
                return;
            }

            error_log("✅ Fetched " . count($odoo_products) . " products from Odoo.");
            echo "✅ Fetched " . count($odoo_products) . " products from Odoo.<br><br>";

            // Get WooCommerce categories and tags
            $category_map = $this->wc_api->get_categories();
            if (empty($category_map)) {
                error_log("⚠️ WooCommerce category map is empty.");
                echo "⚠️ Warning: No categories found in WooCommerce.<br>";
            }

            $woo_tags = $this->wc_api->get_tags();
            if (empty($woo_tags)) {
                error_log("⚠️ WooCommerce tags list is empty.");
                echo "⚠️ Warning: No tags found in WooCommerce.<br>";
            }

            echo "<hr>";

            // Sync each product
            $success_count = 0;
            $failed_count = 0;
            
            foreach ($odoo_products as $product) {
                try {
                    $result = $this->sync_single_product($product, $category_map, $woo_tags);

                    if ($result) {
                        $success_count++;
                        error_log("✅ Synced: {$result['name']} (ID: {$result['id']})");
                        echo "✅ Product Synced: " . $result["name"] . " (ID: " . $result["id"] . ")<br>";
                    } else {
                        $failed_count++;
                        error_log("❌ Sync failed for: " . $product["name"]);
                        echo "❌ Sync failed for: " . $product["name"] . "<br>";
                    }
                } catch (Exception $e) {
                    $failed_count++;
                    error_log("❌ Exception syncing product '{$product['name']}': " . $e->getMessage());
                    echo "❌ Exception syncing '{$product['name']}': " . $e->getMessage() . "<br>";
                }
            }

            echo "<hr>";
            echo "<h3>Sync Summary</h3>";
            echo "✅ Successfully synced: $success_count products<br>";
            echo "❌ Failed to sync: $failed_count products<br>";
            echo "📊 Total processed: " . count($odoo_products) . " products<br>";
            
            error_log("✅ Sync completed. Success: $success_count, Failed: $failed_count");
        } catch (Throwable $e) {
            error_log("❌ Fatal error in sync_products: " . $e->getMessage());
            echo "❌ Fatal error: " . $e->getMessage();
        }
    }
    
    /**
     * Sync a single product
     */
    private function sync_single_product($product, $category_map, &$woo_tags) {
        // Check if product already exists
        $existing_product = $this->wc_api->get_product_by_name($product["name"]);
        
        // Get category information
        $category_name = $this->get_product_category_name($product);
        $category_id = $this->get_category_id($category_name, $category_map);
        
        if (!$category_id) {
            echo "❌ Skipping product '{$product['name']}' - Category '{$category_name}' does not exist in WooCommerce.<br>";
            return null;
        }
        
        // Process image
        $image_result = $this->image_handler->process_product_image($product, $existing_product);
        
        // Process tags
        $tags = $this->process_product_tags($product, $woo_tags);
        $is_rental = $this->is_rental_product($product["tags"] ?? []);
        
        // Prepare product data
        $product_data = $this->prepare_product_data($product, $category_id, $tags, $is_rental, $image_result);
        
        // Save product to WooCommerce
        $wc_result = $this->wc_api->save_product($product_data, $existing_product ? $existing_product["id"] : null);
        
        if (!$wc_result || !isset($wc_result["id"])) {
            error_log("❌ Failed to save product '{$product['name']}' to WooCommerce");
            return null;
        }
        
        $product_id = $wc_result["id"];
        
        // Update ACF field for Odoo URL if it exists
        $this->update_odoo_url_field($product, $product_id);
        
        // Handle rental variations if this is a rental product
        if ($is_rental) {
            $this->handle_rental_variations($product_id, $product);
            echo "✅ Synced rental product: '{$product['name']}'<br>";
        } else {
            echo "✅ Synced simple product: '{$product['name']}'<br>";
        }
        
        return $wc_result;
    }
    
    /**
     * Get product category name from Odoo data
     */
    private function get_product_category_name($product) {
        if (empty($product["public_categ_ids"])) {
            return null;
        }
        
        $last_id = end($product["public_categ_ids"]);
        if (is_array($last_id) && isset($last_id[1])) {
            return $last_id[1];
        } else {
            return $this->odoo_api->get_category_name_by_id($last_id);
        }
    }
    
    /**
     * Get category ID from category map
     */
    private function get_category_id($category_name, $category_map) {
        if (!$category_name) {
            return null;
        }
        
        return $category_map[strtolower($category_name)] ?? null;
    }
    
    /**
     * Process product tags
     */
    private function process_product_tags($product, &$woo_tags) {
        $tags = [];
        
        if (!empty($product["tags"])) {
            foreach ($product["tags"] as $tag_name) {
                // Create tag if it doesn't exist
                if (!isset($woo_tags[strtolower($tag_name)])) {
                    $new_tag_id = $this->wc_api->create_tag($tag_name);
                    if ($new_tag_id) {
                        $woo_tags[strtolower($tag_name)] = $new_tag_id;
                    }
                }
                
                if (isset($woo_tags[strtolower($tag_name)])) {
                    $tags[] = ["id" => $woo_tags[strtolower($tag_name)]];
                }
            }
        }
        
        return $tags;
    }
    
    /**
     * Check if product is rental
     */
    private function is_rental_product($tags) {
        foreach ($tags as $tag_name) {
            if (strtolower($tag_name) === "rental") {
                return true;
            }
        }
        return false;
    }
    
    /**
     * Prepare product data for WooCommerce
     */
    private function prepare_product_data($product, $category_id, $tags, $is_rental, $image_result) {
        $stock_quantity = isset($product["qty_available"]) ? intval($product["qty_available"]) : 0;
        $stock_status = $stock_quantity > 0 ? "instock" : "outofstock";

        $data = [
            "name" => $product['name'] ?? "No Name",
            "sku" => isset($product["default_code"]) ? strval($product["default_code"]) : "",
            "description" => isset($product["description_sale"]) ? strval($product["description_sale"]) : "",
            "status" => "publish",
            "categories" => [["id" => $category_id]],
            "manage_stock" => true,
            "stock_quantity" => $stock_quantity,
            "stock_status" => $stock_status,
        ];

        // Only set images if we should update them
        if ($image_result['should_update_images'] && $image_result['image_url']) {
            $data["images"] = [["src" => $image_result['image_url']]];
        }

        if (!empty($tags)) {
            $data["tags"] = $tags;
        }

        if ($is_rental) {
            $data["type"] = "variable";
            $data["attributes"] = [
                [
                    "name" => "Rental Option",
                    "options" => ["Per Day", "Per Week", "Purchase"],
                    "visible" => true,
                    "variation" => true
                ]
            ];
        } else {
            $data["type"] = "simple";
            $data["regular_price"] = isset($product["list_price"]) ? strval($product["list_price"]) : "0";
        }
        
        return $data;
    }
    
    /**
     * Update ACF field for Odoo URL
     */
    private function update_odoo_url_field($product, $product_id) {
        if (function_exists('update_field') && isset($product['website_url'])) {
            $static_base_url = 'https://shop.experttesting.wistec.com.au/'; 
            $odoo_product_path = parse_url($product['website_url'], PHP_URL_PATH); 
            
            $full_redirect_url = rtrim($static_base_url, '/') . '/' . ltrim($odoo_product_path, '/');
            update_field('odoo_url', $full_redirect_url, $product_id);
            
            error_log("✅ Updated Odoo URL for '{$product['name']}': " . $full_redirect_url);
            echo "✅ Updated redirect URL: {$full_redirect_url}<br>";
        }
    }
    
    /**
     * Handle rental product variations
     */
    private function handle_rental_variations($product_id, $product) {
        // Get existing variations
        $existing_variations = $this->wc_api->get_product_variations($product_id);
        
        $variation_map = [];
        if ($existing_variations) {
            foreach ($existing_variations as $variation) {
                foreach ($variation["attributes"] as $attribute) {
                    if ($attribute["name"] == "Rental Option") {
                        $variation_map[$attribute["option"]] = $variation["id"];
                    }
                }
            }
        }
        
        // Prepare variations data
        $variations = [
            "Per Day" => $product["rental_price_per_day"] ?? null,
            "Per Week" => $product["rental_price_per_week"] ?? null,
            "Purchase" => $product["list_price"]
        ];
        
        $stock_quantity = isset($product["qty_available"]) ? intval($product["qty_available"]) : 0;
        $stock_status = $stock_quantity > 0 ? "instock" : "outofstock";
        
        foreach ($variations as $option => $price) {
            if ($price === null) {
                continue; 
            }

            $variation_data = [
                "attributes" => [["name" => "Rental Option", "option" => $option]],
                "regular_price" => strval($price),
                "manage_stock" => true,
                "stock_quantity" => $stock_quantity,
                "stock_status" => $stock_status,
                "status" => "publish"
            ];

            $variation_id = isset($variation_map[$option]) ? $variation_map[$option] : null;
            $this->wc_api->save_product_variation($product_id, $variation_data, $variation_id);
        }
    }
}
?>