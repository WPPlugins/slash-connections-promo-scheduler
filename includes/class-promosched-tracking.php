<?php
/**
 * Sale attribution. On checkout, each order line is matched (one indexed read)
 * against applied items of active campaigns and frozen into promo_order_items.
 * Reprocessing later never changes history.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own indexed tables (see PromoSched_Install) and bulk SQL on core tables; repeated reads are cached explicitly (badge map and analytics transients).

final class PromoSched_Tracking {

	const ITEM_META = '_promosched_campaign_id';

	public static function table(): string {
		return PromoSched_Install::table( 'order_items' );
	}

	public static function init(): void {
		// Classic checkout.
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_checkout_processed' ), 10, 3 );
		// Block checkout (Store API).
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'attribute_order' ), 10, 1 );
		// Keep status in sync so analytics count only paid orders.
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 10, 3 );
		// Order screen: show which campaign each line was sold under (Free and Pro).
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'render_item_campaign' ), 10, 2 );
		add_filter(
			'woocommerce_hidden_order_itemmeta',
			static function ( $keys ) {
				$keys[] = self::ITEM_META;
				return $keys;
			}
		);
	}

	public static function render_item_campaign( $item_id, $item ): void {
		static $names = array();
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return;
		}
		$cid = (int) $item->get_meta( self::ITEM_META );
		if ( ! $cid ) {
			return;
		}
		if ( ! isset( $names[ $cid ] ) ) {
			$c             = PromoSched_Campaigns::get( $cid );
			$names[ $cid ] = $c ? $c->name : sprintf( '#%d', $cid );
		}
		printf(
			'<div class="promosched-order-item-campaign" style="margin-top:4px;font-size:12px;color:#1f7a4d">%s <a href="%s">%s</a></div>',
			esc_html__( 'Sold during promotion:', 'slash-connections-promo-scheduler' ),
			esc_url( add_query_arg( array( 'page' => 'promosched-campaigns', 'action' => 'edit', 'id' => $cid ), admin_url( 'admin.php' ) ) ),
			esc_html( $names[ $cid ] )
		);
	}

	public static function on_checkout_processed( $order_id, $posted, $order ): void {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order ) {
			self::attribute_order( $order );
		}
	}

	public static function attribute_order( $order ): void {
		global $wpdb;
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$t     = self::table();
		$items = PromoSched_Items::table();
		$camps = PromoSched_Campaigns::table();
		$now   = current_time( 'mysql', true );

		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			/** @var WC_Order_Item_Product $item */
			$pid = $item->get_variation_id() ?: $item->get_product_id();
			if ( ! $pid ) {
				continue;
			}
			$match = $wpdb->get_row( $wpdb->prepare( "SELECT i.campaign_id, i.parent_id, i.original_price, i.applied_price, i.effective_price
				 FROM %i i INNER JOIN %i c ON c.id = i.campaign_id
				 WHERE i.product_id = %d AND i.state IN ('applied','review') AND c.status = 'active' AND i.applied_price IS NOT NULL
				 ORDER BY i.applied_price ASC LIMIT 1", $items, $camps, $pid ) );
			if ( ! $match ) {
				continue;
			}
			$qty      = max( 1, (int) $item->get_quantity() );
			$regular  = (float) $match->original_price;
			$promo    = (float) ( $match->effective_price ?? $match->applied_price );
			$discount = max( 0, ( $regular - $promo ) * $qty );

			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (campaign_id, order_id, order_item_id, product_id, parent_id, qty, regular_price, promo_price, discount, line_total, order_status, created_at)
				 VALUES (%d,%d,%d,%d,%d,%d,%f,%f,%f,%f,%s,%s)", $t, $match->campaign_id, $order->get_id(), $item_id, $pid, $match->parent_id, $qty, $regular, $promo, $discount, (float) $item->get_total(), $order->get_status(), $now ) );
			if ( ! $item->get_meta( self::ITEM_META ) ) {
				$item->add_meta_data( self::ITEM_META, (int) $match->campaign_id, true );
				$item->save();
			}
		}
	}

	public static function on_status_changed( $order_id, $from, $to ): void {
		global $wpdb;
		$wpdb->update( self::table(), array( 'order_status' => $to ), array( 'order_id' => (int) $order_id ) );
	}

	public static function paid_statuses_sql(): string {
		$statuses = array_map( 'esc_sql', wc_get_is_paid_statuses() );
		return "'" . implode( "','", $statuses ) . "'";
	}
}
