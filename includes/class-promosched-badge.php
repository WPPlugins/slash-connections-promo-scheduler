<?php
/**
 * Storefront badge via woocommerce_sale_flash, fed by a product→badge map kept
 * in a transient. Zero extra queries per product on the shop loop.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own indexed tables (see PromoSched_Install) and bulk SQL on core tables; repeated reads are cached explicitly (badge map and analytics transients).

final class PromoSched_Badge {

	const TRANSIENT = 'promosched_badge_map';

	private static ?array $map        = null;
	private static array $fallback    = array();

	public static function init(): void {
		add_filter( 'woocommerce_sale_flash', array( __CLASS__, 'filter_sale_flash' ), 20, 3 );
	}

	/**
	 * Rebuilds the map from active campaigns. Called at the end of every batch and
	 * on start/end. Above `badge_map_max` products the map is not stored and the
	 * filter falls back to one indexed lookup per product (still cheap).
	 */
	public static function rebuild_map(): void {
		global $wpdb;
		$items = PromoSched_Items::table();
		$camps = PromoSched_Campaigns::table();
		$max   = (int) PromoSched_Plugin::setting( 'badge_map_max' );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i i INNER JOIN %i c ON c.id = i.campaign_id WHERE c.status = 'active' AND c.badge_enabled = 1 AND c.badge_text <> '' AND i.state IN ('applied','review') AND i.applied_price IS NOT NULL", $items, $camps ) );
		if ( $total > $max ) {
			set_transient( self::TRANSIENT, array( '__large' => 1 ) );
			self::$map = null;
			return;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT i.product_id, i.parent_id, i.applied_price, i.effective_price, c.badge_text, c.badge_color
			 FROM %i i INNER JOIN %i c ON c.id = i.campaign_id
			 WHERE c.status = 'active' AND c.badge_enabled = 1 AND c.badge_text <> '' AND i.state IN ('applied','review') AND i.applied_price IS NOT NULL
			 ORDER BY i.applied_price ASC", $items, $camps ) );
		$map = array();
		foreach ( $rows as $r ) {
			$pid = (int) $r->product_id;
			// Ordered by price asc: the first row per product is the winner.
			if ( ! isset( $map[ $pid ] ) ) {
				$map[ $pid ] = array( $r->badge_text, $r->badge_color );
			}
			if ( $r->parent_id && ! isset( $map[ (int) $r->parent_id ] ) ) {
				$map[ (int) $r->parent_id ] = array( $r->badge_text, $r->badge_color );
			}
		}
		set_transient( self::TRANSIENT, $map );
		self::$map = $map;
	}

	private static function map(): array {
		if ( null === self::$map ) {
			$m = get_transient( self::TRANSIENT );
			if ( ! is_array( $m ) ) {
				// Expired or evicted (object cache flush, migration): rebuild once instead of hiding every badge until the next batch.
				self::rebuild_map();
				$m = get_transient( self::TRANSIENT );
			}
			self::$map = is_array( $m ) ? $m : array();
		}
		return self::$map;
	}

	private static function lookup( int $product_id ): ?array {
		$map = self::map();
		if ( isset( $map['__large'] ) ) {
			return self::lookup_db( $product_id );
		}
		return $map[ $product_id ] ?? null;
	}

	private static function lookup_db( int $product_id ): ?array {
		global $wpdb;
		if ( array_key_exists( $product_id, self::$fallback ) ) {
			return self::$fallback[ $product_id ];
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT c.badge_text, c.badge_color FROM %i i INNER JOIN %i c ON c.id = i.campaign_id
			 WHERE (i.product_id = %d OR i.parent_id = %d) AND i.state IN ('applied','review') AND c.status = 'active' AND c.badge_enabled = 1 AND c.badge_text <> ''
			 ORDER BY i.applied_price ASC LIMIT 1", PromoSched_Items::table(), PromoSched_Campaigns::table(), $product_id, $product_id ) );
		self::$fallback[ $product_id ] = $row ? array( $row->badge_text, $row->badge_color ) : null;
		return self::$fallback[ $product_id ];
	}

	public static function filter_sale_flash( $html, $post, $product ) {
		if ( ! $product instanceof WC_Product ) {
			return $html;
		}
		$badge = self::lookup( $product->get_id() );
		if ( ! $badge && $product->is_type( 'variation' ) ) {
			$badge = self::lookup( $product->get_parent_id() );
		}
		if ( ! $badge ) {
			return $html;
		}
		$color = sanitize_hex_color( $badge[1] ) ?: '#d9482b';
		return sprintf(
			'<span class="onsale promosched-badge" style="background:%1$s;border-color:%1$s;color:#fff">%2$s</span>',
			esc_attr( $color ),
			esc_html( $badge[0] )
		);
	}
}
