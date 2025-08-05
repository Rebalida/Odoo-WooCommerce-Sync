<?php
/**
 * Settings handler for Odoo WooCommerce Sync
 */

if (!defined('ABSPATH')) {
    exit;
}

class OdooWC_Settings {
    
    private $option_name = 'odoo_wc_sync_settings';
    
    public function __construct() {
        add_action('admin_init', array($this, 'init_settings'));
    }
    
    public function init_settings() {
        register_setting('odoo_wc_sync_settings', $this->option_name, array($this, 'sanitize_settings'));
        
        // WooCommerce Settings Section
        add_settings_section(
            'woocommerce_api',
            'WooCommerce API Settings',
            array($this, 'woocommerce_section_callback'),
            'odoo_wc_sync_settings'
        );
        
        add_settings_field(
            'wc_consumer_key',
            'Consumer Key',
            array($this, 'text_field_callback'),
            'odoo_wc_sync_settings',
            'woocommerce_api',
            array('field' => 'wc_consumer_key', 'placeholder' => 'ck_xxxxxxxxxxxxx')
        );
        
        add_settings_field(
            'wc_consumer_secret',
            'Consumer Secret',
            array($this, 'text_field_callback'),
            'odoo_wc_sync_settings',
            'woocommerce_api',
            array('field' => 'wc_consumer_secret', 'placeholder' => 'cs_xxxxxxxxxxxxx')
        );
        
        // Odoo Settings Section
        add_settings_section(
            'odoo_api',
            'Odoo API Settings',
            array($this, 'odoo_section_callback'),
            'odoo_wc_sync_settings'
        );
        
        add_settings_field(
            'odoo_url',
            'Odoo URL',
            array($this, 'text_field_callback'),
            'odoo_wc_sync_settings',
            'odoo_api',
            array('field' => 'odoo_url', 'placeholder' => 'https://yoursite.odoo.com/jsonrpc')
        );
        
        add_settings_field(
            'odoo_db',
            'Database Name',
            array($this, 'text_field_callback'),
            'odoo_wc_sync_settings',
            'odoo_api',
            array('field' => 'odoo_db', 'placeholder' => 'your_database_name')
        );
        
        add_settings_field(
            'odoo_uid',
            'User ID',
            array($this, 'number_field_callback'),
            'odoo_wc_sync_settings',
            'odoo_api',
            array('field' => 'odoo_uid', 'placeholder' => '2')
        );
        
        add_settings_field(
            'odoo_password',
            'API Key/Password',
            array($this, 'password_field_callback'),
            'odoo_wc_sync_settings',
            'odoo_api',
            array('field' => 'odoo_password', 'placeholder' => 'your_api_key')
        );
    }
    
    public function woocommerce_section_callback() {
        echo '<p>Enter your WooCommerce REST API credentials. You can generate these in WooCommerce > Settings > Advanced > REST API.</p>';
    }
    
    public function odoo_section_callback() {
        echo '<p>Enter your Odoo API credentials. You can generate these in Odoo > Preferences > Account Security > API Keys.</p>';
    }
    
    public function text_field_callback($args) {
        $settings = $this->get_settings();
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : '';
        
        printf(
            '<input type="text" id="%s" name="%s[%s]" value="%s" placeholder="%s" class="regular-text" />',
            $args['field'],
            $this->option_name,
            $args['field'],
            esc_attr($value),
            esc_attr($args['placeholder'])
        );
    }
    
    public function number_field_callback($args) {
        $settings = $this->get_settings();
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : '';
        
        printf(
            '<input type="number" id="%s" name="%s[%s]" value="%s" placeholder="%s" class="regular-text" />',
            $args['field'],
            $this->option_name,
            $args['field'],
            esc_attr($value),
            esc_attr($args['placeholder'])
        );
    }
    
    public function password_field_callback($args) {
        $settings = $this->get_settings();
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : '';
        
        printf(
            '<input type="password" id="%s" name="%s[%s]" value="%s" placeholder="%s" class="regular-text" />',
            $args['field'],
            $this->option_name,
            $args['field'],
            esc_attr($value),
            esc_attr($args['placeholder'])
        );
    }
    
    public function sanitize_settings($input) {
        $sanitized = array();
        
        if (isset($input['wc_consumer_key'])) {
            $sanitized['wc_consumer_key'] = sanitize_text_field($input['wc_consumer_key']);
        }
        
        if (isset($input['wc_consumer_secret'])) {
            $sanitized['wc_consumer_secret'] = sanitize_text_field($input['wc_consumer_secret']);
        }
        
        if (isset($input['odoo_url'])) {
            $sanitized['odoo_url'] = esc_url_raw($input['odoo_url']);
        }
        
        if (isset($input['odoo_db'])) {
            $sanitized['odoo_db'] = sanitize_text_field($input['odoo_db']);
        }
        
        if (isset($input['odoo_uid'])) {
            $sanitized['odoo_uid'] = intval($input['odoo_uid']);
        }
        
        if (isset($input['odoo_password'])) {
            $sanitized['odoo_password'] = sanitize_text_field($input['odoo_password']);
        }
        
        return $sanitized;
    }
    
    public function get_settings() {
        return get_option($this->option_name, array());
    }
    
    public function settings_page() {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <?php settings_errors(); ?>
            
            <form action="options.php" method="post">
                <?php
                settings_fields('odoo_wc_sync_settings');
                do_settings_sections('odoo_wc_sync_settings');
                submit_button('Save Settings');
                ?>
            </form>
            
            <div class="card">
                <h2>Test Connection</h2>
                <p>Use the buttons below to test your API connections:</p>
                <button type="button" id="test-wc-connection" class="button">Test WooCommerce Connection</button>
                <button type="button" id="test-odoo-connection" class="button">Test Odoo Connection</button>
                <div id="connection-results"></div>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            $('#test-wc-connection').on('click', function() {
                testConnection('woocommerce');
            });
            
            $('#test-odoo-connection').on('click', function() {
                testConnection('odoo');
            });
            
            function testConnection(type) {
                $('#connection-results').html('<p>Testing ' + type + ' connection...</p>');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'test_api_connection',
                        type: type,
                        nonce: '<?php echo wp_create_nonce('test_connection'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#connection-results').html('<p style="color: green;">✅ ' + response.data + '</p>');
                        } else {
                            $('#connection-results').html('<p style="color: red;">❌ ' + response.data + '</p>');
                        }
                    },
                    error: function() {
                        $('#connection-results').html('<p style="color: red;">❌ Connection test failed</p>');
                    }
                });
            }
        });
        </script>
        <?php
    }
}
?>