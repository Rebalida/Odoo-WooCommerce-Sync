<?php
/**
 * Plugin Name: Odoo WooCommerce Sync
 * Description: Sync products from Odoo to WooCommerce.
 * Version: 2.5
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Define plugin constants
define('ODOO_WC_SYNC_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('ODOO_WC_SYNC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ODOO_WC_SYNC_VERSION', '2.5');

// Required files
require_once ODOO_WC_SYNC_PLUGIN_PATH . 'includes/class-settings.php';
require_once ODOO_WC_SYNC_PLUGIN_PATH . 'includes/class-odoo-api.php';
require_once ODOO_WC_SYNC_PLUGIN_PATH . 'includes/class-woocommerce-api.php';
require_once ODOO_WC_SYNC_PLUGIN_PATH . 'includes/class-sync-handler.php';
require_once ODOO_WC_SYNC_PLUGIN_PATH . 'includes/class-image-handler.php';

/**
 * Main plugin class
 */
class OdooWooCommerceSync {
    
    private $settings;
    private $sync_handler;
    
    public function __construct() {
        $this->settings = new OdooWC_Settings();
        $this->sync_handler = new OdooWC_Sync_Handler();
        
        add_action('init', array($this, 'init'));
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Schedule daily sync
        add_action('odoo_sync_daily', array($this->sync_handler, 'sync_products'));
        
        // Activation/Deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    public function init() {
    }
    
    public function add_admin_menu() {
        add_menu_page(
            'Odoo Sync',
            'Odoo Sync',
            'manage_options',
            'odoo-sync',
            array($this, 'admin_page'),
            'dashicons-update',
            30
        );
        
        add_submenu_page(
            'odoo-sync',
            'Settings',
            'Settings',
            'manage_options',
            'odoo-sync-settings',
            array($this->settings, 'settings_page')
        );
    }
    
    public function admin_page() {
        $settings = $this->settings->get_settings();
        
        // Check if credentials are configured
        if (empty($settings['odoo_url']) || empty($settings['wc_consumer_key'])) {
            echo '<div class="wrap">';
            echo '<h1>Odoo WooCommerce Sync</h1>';
            echo '<div class="notice notice-warning"><p>Please configure your API credentials in <a href="' . admin_url('admin.php?page=odoo-sync-settings') . '">Settings</a> before running sync.</p></div>';
            echo '</div>';
            return;
        }
        
        // Handle sync action
        if (isset($_POST['run_sync']) && wp_verify_nonce($_POST['sync_nonce'], 'run_odoo_sync')) {
            echo '<div class="wrap">';
            echo '<h1>Odoo WooCommerce Sync</h1>';
            echo '<div class="notice notice-info"><p>Starting sync process...</p></div>';
            echo '<div id="sync-output">';
            
            ob_start();
            $this->sync_handler->sync_products();
            $output = ob_get_clean();
            
            echo $output;
            echo '</div>';
            echo '</div>';
            return;
        }
        
        // Show sync page
        ?>
        <div class="wrap">
            <h1>Odoo WooCommerce Sync</h1>
            <div class="card">
                <h2>Manual Sync</h2>
                <p>Click the button below to manually sync products from Odoo to WooCommerce.</p>
                <form method="post" action="">
                    <?php wp_nonce_field('run_odoo_sync', 'sync_nonce'); ?>
                    <input type="submit" name="run_sync" class="button button-primary" value="Run Sync Now" onclick="return confirm('Are you sure you want to run the sync? This may take a while.');">
                </form>
            </div>
            
            <div class="card">
                <h2>Automatic Sync</h2>
                <p>Automatic sync is scheduled to run daily. Next scheduled run: 
                <?php 
                $next_run = wp_next_scheduled('odoo_sync_daily');
                echo $next_run ? date('Y-m-d H:i:s', $next_run) : 'Not scheduled';
                ?>
                </p>
            </div>
        </div>
        <?php
    }
    
    public function activate() {
        // Schedule daily sync
        if (!wp_next_scheduled('odoo_sync_daily')) {
            wp_schedule_event(time(), 'daily', 'odoo_sync_daily');
        }
    }
    
    public function deactivate() {
        // Clear scheduled sync
        wp_clear_scheduled_hook('odoo_sync_daily');
    }
}

// Initialize the plugin
new OdooWooCommerceSync();
?>