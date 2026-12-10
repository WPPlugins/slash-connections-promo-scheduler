<?php
/**
 * Schema, activation, upgrade.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

final class PromoSched_Install {

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'promosched_' . $name;
	}

	public static function activate(): void {
		self::create_tables();
		update_option( 'promosched_db_version', PROMOSCHED_DB_VERSION, false );
		if ( ! get_option( 'promosched_settings' ) ) {
			add_option( 'promosched_settings', array(), '', false );
		}
		// Schedule the daily verify once WooCommerce (and Action Scheduler) are loaded.
		add_action( 'woocommerce_init', array( 'PromoSched_Scheduler', 'ensure_verify_scheduled' ) );
	}

	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( PromoSched_Scheduler::HOOK_VERIFY, array(), PromoSched_Scheduler::GROUP );
		}
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'promosched_db_version' ) !== PROMOSCHED_DB_VERSION ) {
			self::create_tables();
			update_option( 'promosched_db_version', PROMOSCHED_DB_VERSION, false );
		}
	}

	public static function hpos_enabled(): bool {
		return class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$campaigns = self::table( 'campaigns' );
		$items     = self::table( 'items' );
		$orders    = self::table( 'order_items' );

		$sql = "
CREATE TABLE {$campaigns} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'draft',
  starts_at datetime NULL DEFAULT NULL,
  ends_at datetime NULL DEFAULT NULL,
  badge_enabled tinyint(1) NOT NULL DEFAULT 1,
  badge_text varchar(60) NOT NULL DEFAULT '',
  badge_color varchar(7) NOT NULL DEFAULT '#d9482b',
  tag_enabled tinyint(1) NOT NULL DEFAULT 0,
  tag_slug varchar(190) NOT NULL DEFAULT '',
  tag_id bigint(20) unsigned NOT NULL DEFAULT 0,
  rules longtext NULL,
  stats longtext NULL,
  generation int(10) unsigned NOT NULL DEFAULT 0,
  last_processed_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status),
  KEY starts_at (starts_at),
  KEY ends_at (ends_at)
) {$charset};
CREATE TABLE {$items} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campaign_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source varchar(10) NOT NULL DEFAULT 'manual',
  source_ref varchar(190) NOT NULL DEFAULT '',
  discount_type varchar(10) NOT NULL DEFAULT 'percent',
  discount_value decimal(14,4) NOT NULL DEFAULT 0,
  original_price decimal(14,4) NULL DEFAULT NULL,
  original_sale_price decimal(14,4) NULL DEFAULT NULL,
  applied_type varchar(10) NULL DEFAULT NULL,
  applied_value decimal(14,4) NULL DEFAULT NULL,
  applied_price decimal(14,4) NULL DEFAULT NULL,
  effective_price decimal(14,4) NULL DEFAULT NULL,
  state varchar(16) NOT NULL DEFAULT 'pending',
  pending_removal tinyint(1) NOT NULL DEFAULT 0,
  tag_added tinyint(1) NOT NULL DEFAULT 0,
  generation int(10) unsigned NOT NULL DEFAULT 0,
  last_error varchar(255) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY campaign_product (campaign_id,product_id),
  KEY campaign_state (campaign_id,state),
  KEY product_state (product_id,state),
  KEY campaign_source (campaign_id,source),
  KEY campaign_generation (campaign_id,generation)
) {$charset};
CREATE TABLE {$orders} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campaign_id bigint(20) unsigned NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  order_item_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  qty int(11) NOT NULL DEFAULT 1,
  regular_price decimal(14,4) NOT NULL DEFAULT 0,
  promo_price decimal(14,4) NOT NULL DEFAULT 0,
  discount decimal(14,4) NOT NULL DEFAULT 0,
  line_total decimal(14,4) NOT NULL DEFAULT 0,
  order_status varchar(20) NOT NULL DEFAULT 'pending',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_item (order_item_id),
  KEY campaign_created (campaign_id,created_at),
  KEY campaign_product (campaign_id,product_id),
  KEY order_id (order_id)
) {$charset};
";
		dbDelta( $sql );
	}
}
