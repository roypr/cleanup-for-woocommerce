<?php
/**
 * Plugin Name:       Store Cleanup for WooCommerce
 * Description:       Review old customers and orders and delete them manually, safely.
 * Version:           1.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Siphon Technologies
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cleanup-for-woocommerce
 * Domain Path: /languages
 * WC requires at least: 7.1
 * WC tested up to: 11.1
 *
 * @package CleanupForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'CFW_VERSION', '1.1.1' );
define( 'CFW_FILE', __FILE__ );
define( 'CFW_PATH', plugin_dir_path( __FILE__ ) );
define( 'CFW_MAX_PER_PAGE', 500 );

require_once CFW_PATH . 'includes/class-cfw-orders.php';
require_once CFW_PATH . 'includes/class-cfw-users.php';
require_once CFW_PATH . 'includes/class-cfw-admin.php';

/**
 * Declare HPOS (custom order tables) compatibility.
 */
function cfw_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CFW_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'cfw_declare_compatibility' );

/**
 * Bootstrap the plugin once all plugins are loaded.
 */
function cfw_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'cfw_woocommerce_missing_notice' );
		return;
	}

	CFW_Orders::init();
	CFW_Admin::init();
}
add_action( 'plugins_loaded', 'cfw_bootstrap' );

/**
 * Warn the admin when WooCommerce is not active.
 */
function cfw_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'Store Cleanup for WooCommerce requires WooCommerce to be installed and active.', 'cleanup-for-woocommerce' )
	);
}
