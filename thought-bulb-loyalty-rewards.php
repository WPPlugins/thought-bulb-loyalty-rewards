<?php
/**
 * Plugin Name:          Thought Bulb Loyalty & Rewards for WooCommerce
 * Plugin URI:           https://thoughtbulb.dev/plugins/tb-loyalty-rewards/
 * Description:          A complete loyalty program for WooCommerce: points, referrals, store credit and gift cards, spent at checkout. Already have a program? Import it from Shopify or any loyalty app.
 * Version:              1.4.2
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Thought Bulb
 * Author URI:           https://thoughtbulb.dev
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          thought-bulb-loyalty-rewards
 * Domain Path:          /languages
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package TBLR
 */

defined( 'ABSPATH' ) || exit;

define( 'TBLR_VERSION', '1.4.2' );
define( 'TBLR_DB_VERSION', '1.4.0' );
define( 'TBLR_FILE', __FILE__ );
define( 'TBLR_DIR', plugin_dir_path( __FILE__ ) );
define( 'TBLR_URL', plugin_dir_url( __FILE__ ) );

require_once TBLR_DIR . 'includes/class-autoloader.php';
\TBLR\Autoloader::register( 'TBLR\\', TBLR_DIR . 'includes/' );

register_activation_hook( __FILE__, array( '\TBLR\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\TBLR\Install', 'deactivate' ) );

// Declare compatibility with WooCommerce HPOS and cart/checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Thought Bulb Loyalty & Rewards requires WooCommerce to be installed and active.', 'thought-bulb-loyalty-rewards' ) . '</p></div>';
				}
			);
			return;
		}
		\TBLR\Plugin::instance()->boot();
	},
	20
);

/**
 * Global accessor.
 *
 * @return \TBLR\Plugin
 */
function tblr() {
	return \TBLR\Plugin::instance();
}
