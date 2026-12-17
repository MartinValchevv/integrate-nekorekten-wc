<?php
/**
 * Plugin Name: Integrate nekorekten.com for WooCommerce
 * Plugin URI: https://wordpress.org/plugins/integrate-nekorekten-wc/
 * Description: Integrate nekorekten.com for WooCommerce is a plugin that helps to check your customers - whether there are negative reviews about them in the nekorekten.com system, as well as you can report incorrect customers. Everything is done to facilitate the check in the order, also there is an option to receive directly in the email about a new order, if there are negative reviews.
 * Author: Martin Valchev
 * Author URI: https://linktr.ee/martinvalchev
 * Requires Plugins: woocommerce
 * Requires at least: 5.3
 * Requires PHP: 7.4
 * Version: 2.0
 * WC requires at least: 6.0
 * WC tested up to: 11.3
 * Text Domain: integrate-nekorekten-wc
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 */


// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Define constants
 *
 * @since 1.0
 */
if ( ! defined( 'INWC_VERSION_NUM' ) ) 		    define( 'INWC_VERSION_NUM'		    , '2.0' ); // Plugin version constant
if ( ! defined( 'INWC_PLUGIN' ) )		define( 'INWC_PLUGIN'		, trim( dirname( plugin_basename( __FILE__ ) ), '/' ) ); // Name of the plugin folder eg - 'integrate-nekorekten-wc'
if ( ! defined( 'INWC_FILE' ) )	define( 'INWC_FILE'	, __FILE__ ); // Main plugin file.
if ( ! defined( 'INWC_DIR' ) )	define( 'INWC_DIR'	, plugin_dir_path( __FILE__ ) ); // Plugin directory absolute path with the trailing slash. Useful for using with includes eg - /var/www/html/wp-content/plugins/integrate-nekorekten-wc/
if ( ! defined( 'INWC_URL' ) )	define( 'INWC_URL'	, plugin_dir_url( __FILE__ ) ); // URL to the plugin folder with the trailing slash. Useful for referencing src eg - http://localhost/wp/wp-content/plugins/integrate-nekorekten-wc/
if ( ! defined( 'INWC_PHP_MINIMUM_VERSION' ) )	define( 'INWC_PHP_MINIMUM_VERSION'	, '7.4' );
if ( ! defined( 'INWC_WP_MINIMUM_VERSION' ) )	define( 'INWC_WP_MINIMUM_VERSION'	, '5.3' );
if ( ! defined( 'INWC_API_BASE' ) )	define( 'INWC_API_BASE'	, 'https://api.nekorekten.com/api/v1' ); // nekorekten.com API base URL.

/**
 * Declare compatibility with WooCommerce HPOS and the Cart & Checkout blocks.
 *
 * Without this WooCommerce lists the plugin as incompatible on the Features screen.
 *
 * @since 2.0
 */
function inwc_declare_woocommerce_compatibility() {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', INWC_FILE, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', INWC_FILE, true );
    }
}
add_action( 'before_woocommerce_init', 'inwc_declare_woocommerce_compatibility' );

/**
 * Show a notice when WooCommerce is not active.
 *
 * WordPress 6.5+ already enforces this through the "Requires Plugins" header;
 * this covers older versions without printing output too early (see 1.6).
 *
 * @since 2.0
 */
function inwc_woocommerce_missing_notice() {
    if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) ) {
        return;
    }
    ?>
    <div class="notice notice-error">
        <p><?php echo esc_html__( 'Integrate nekorekten.com for WooCommerce requires WooCommerce to be installed and activated. Please activate WooCommerce and try again.', 'integrate-nekorekten-wc' ); ?></p>
    </div>
    <?php
}
add_action( 'admin_notices', 'inwc_woocommerce_missing_notice' );


/**
 * Database upgrade
 *
 * @since 1.0
 */
function inwc_upgrader() {

	// Get the current version of the plugin stored in the database.
	$current_ver = get_option( 'abl_inwc_version', '0.0' );

	// Return if we are already on updated version.
	if ( version_compare( $current_ver, INWC_VERSION_NUM, '==' ) ) {
		return;
	}

	// Make sure every setting has a value (fills in anything added since the stored version).
	update_option( 'inwc_settings_group', inwc_get_settings() );

	// Finally add the current version to the database. Upgrade
	update_option( 'abl_inwc_version', INWC_VERSION_NUM );

}
add_action( 'admin_init', 'inwc_upgrader' );


// Load everything
require_once( INWC_DIR . 'loader.php' );

// Register activation hook (this has to be in the main plugin file or refer bit.ly/2qMbn2O)
register_activation_hook(__FILE__, 'inwc_activate_plugin');
