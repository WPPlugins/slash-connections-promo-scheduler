<?php
/**
 * Plugin Name:       Slash Connections Promo Scheduler for WooCommerce
 * Description:       Scheduled promotions for WooCommerce: per-product percentage or fixed discounts, badge, automatic tag and sales attribution. Built for large catalogues on modest hosting.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            Slash Connections
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       slash-connections-promo-scheduler
 * WC requires at least: 8.2
 * WC tested up to:   11.3
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;


/*
 * Promo Scheduler and Promo Scheduler Pro share class names and data. Only one
 * may run: this copy steps aside when the Pro plugin is active, and never loads twice.
 */
if ( defined( 'PROMOSCHED_VERSION' ) ) {
	return;
}
if ( 'slash-connections-promo-scheduler/slash-connections-promo-scheduler.php' === plugin_basename( __FILE__ ) ) {
	$promosched_active = array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	if ( in_array( 'slash-connections-promo-scheduler-pro/slash-connections-promo-scheduler.php', $promosched_active, true ) ) {
		return;
	}
}

define( 'PROMOSCHED_VERSION', '1.0.0' );
define( 'PROMOSCHED_FILE', __FILE__ );
define( 'PROMOSCHED_DIR', plugin_dir_path( __FILE__ ) );
define( 'PROMOSCHED_URL', plugin_dir_url( __FILE__ ) );
define( 'PROMOSCHED_DB_VERSION', '1.0.0' );

require_once PROMOSCHED_DIR . 'includes/class-promosched-plugin.php';

register_activation_hook( __FILE__, array( 'PromoSched_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PromoSched_Install', 'deactivate' ) );

// HPOS (custom order tables) compatibility declaration. The plugin only supports HPOS.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'PromoSched_Plugin', 'instance' ), 20 );
