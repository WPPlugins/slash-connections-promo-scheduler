<?php
/**
 * Applies / reverts discounts in bounded batches. Never loads the catalogue;
 * one product object at a time, freed between batches.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own indexed tables (see PromoSched_Install) and bulk SQL on core tables; repeated reads are cached explicitly (badge map and analytics transients).

final class PromoSched_Processor {

	public static function compute_price( float $regular, string $type, float $value ): float {
		$price = 'fixed' === $type ? $regular - $value : $regular * ( 1 - $value / 100 );
		$price = max( 0, $price );
		return round( $price, wc_get_price_decimals() );
	}

	/**
	 * One batch: reverts first, then applies. Returns ['done'=>n,'remaining'=>n,'failed'=>n].
	 */
	public static function process_batch( int $campaign_id ): array {
		global $wpdb;
		$c = PromoSched_Campaigns::get( $campaign_id );
		if ( ! $c ) {
			return array( 'done' => 0, 'remaining' => 0, 'failed' => 0 );
		}
		$t     = PromoSched_Items::table();
		$size  = max( 10, (int) PromoSched_Plugin::setting( 'batch_size' ) );
		$start = microtime( true );

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE campaign_id = %d AND state IN ('pending','revert_pending') ORDER BY FIELD(state,'revert_pending','pending'), id ASC LIMIT %d", $t, $campaign_id, $size ) );

		$done   = 0;
		$failed = 0;
		wp_defer_term_counting( true );
		wp_suspend_cache_addition( false );

		foreach ( $rows as $row ) {
			try {
				if ( 'revert_pending' === $row->state ) {
					self::revert_item( $row, $c );
				} else {
					self::apply_item( $row, $c );
				}
				$done++;
			} catch ( \Throwable $e ) {
				$failed++;
				$wpdb->update( $t, array( 'state' => 'error', 'last_error' => substr( $e->getMessage(), 0, 250 ), 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $row->id ) );
			}
		}

		wp_defer_term_counting( false );

		$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE campaign_id = %d AND state IN ('pending','revert_pending')", $t, $campaign_id ) );

		$stats = $c->stats;
		$stats['batches_done']   = (int) ( $stats['batches_done'] ?? 0 ) + 1;
		$stats['batches_failed'] = (int) ( $stats['batches_failed'] ?? 0 ) + ( $failed ? 1 : 0 );
		$stats['items_failed']   = (int) ( $stats['items_failed'] ?? 0 ) + $failed;
		$stats['last_batch_ms']  = (int) round( ( microtime( true ) - $start ) * 1000 );
		$stats['run_ms']         = (int) ( $stats['run_ms'] ?? 0 ) + $stats['last_batch_ms'];
		$stats['peak_memory']    = max( (int) ( $stats['peak_memory'] ?? 0 ), memory_get_peak_usage( true ) );
		$stats['processing']     = $remaining > 0 ? 1 : 0;
		$stats['last_run_at']    = current_time( 'mysql', true );
		if ( 0 === $remaining ) {
			$stats['last_run_duration_ms'] = $stats['run_ms'];
			$stats['run_ms']               = 0;
		}
		PromoSched_Campaigns::update_stats( $campaign_id, $stats );
		$wpdb->update( PromoSched_Campaigns::table(), array( 'last_processed_at' => current_time( 'mysql', true ) ), array( 'id' => $campaign_id ) );

		if ( 0 === $remaining ) {
			// Housekeeping once the queue drains.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE campaign_id = %d AND pending_removal = 1 AND state = 'reverted'", $t, $campaign_id ) );
		}

		PromoSched_Badge::rebuild_map();
		self::release_memory();

		return array( 'done' => $done, 'remaining' => $remaining, 'failed' => $failed );
	}

	public static function release_memory(): void {
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		} elseif ( ! wp_using_ext_object_cache() ) {
			wp_cache_flush();
		}
		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}
	}

	/* ------------------------------------------------------------------ */

	private static function apply_item( object $row, object $c ): void {
		global $wpdb;
		$t       = PromoSched_Items::table();
		$product = wc_get_product( (int) $row->product_id );
		$now     = current_time( 'mysql', true );

		if ( ! $product || ! $product->exists() ) {
			$wpdb->delete( $t, array( 'id' => $row->id ) );
			return;
		}

		// Originals: reuse the ones stored by another campaign that already touched this product.
		$orig_regular = $row->original_price;
		$orig_sale    = $row->original_sale_price;
		if ( null === $orig_regular ) {
			$other = $wpdb->get_row( $wpdb->prepare( "SELECT original_price, original_sale_price FROM %i WHERE product_id = %d AND campaign_id <> %d AND state IN ('applied','review') AND original_price IS NOT NULL LIMIT 1", $t, $row->product_id, $c->id ) );
			if ( $other ) {
				$orig_regular = $other->original_price;
				$orig_sale    = $other->original_sale_price;
			} else {
				$orig_regular = '' !== (string) $product->get_regular_price( 'edit' ) ? (float) $product->get_regular_price( 'edit' ) : null;
				$orig_sale    = '' !== (string) $product->get_sale_price( 'edit' ) ? (float) $product->get_sale_price( 'edit' ) : null;
			}
		}

		if ( null === $orig_regular || (float) $orig_regular <= 0 ) {
			$wpdb->update( $t, array( 'state' => 'skipped', 'last_error' => __( 'Product has no regular price', 'slash-connections-promo-scheduler' ), 'updated_at' => $now ), array( 'id' => $row->id ) );
			return;
		}

		$promo = self::compute_price( (float) $orig_regular, $row->discount_type, (float) $row->discount_value );

		// Overlap: the lowest price among active campaigns wins.
		$effective = self::winning_price( (int) $row->product_id, (int) $c->id, $promo );
		self::write_price( $product, $effective, (float) $orig_regular );

		// Tag (on the parent for variations). Only remember that we added it if it was not there before.
		$tag_added = (int) $row->tag_added;
		if ( $c->tag_enabled && $c->tag_id ) {
			$target = $row->parent_id ? (int) $row->parent_id : (int) $row->product_id;
			if ( ! has_term( (int) $c->tag_id, 'product_tag', $target ) ) {
				wp_add_object_terms( $target, (int) $c->tag_id, 'product_tag' );
				$tag_added = 1;
			}
		}

		$wpdb->update(
			$t,
			array(
				'original_price'      => $orig_regular,
				'original_sale_price' => $orig_sale,
				'applied_type'        => $row->discount_type,
				'applied_value'       => $row->discount_value,
				'applied_price'       => $promo,
				'effective_price'     => $effective,
				'state'               => 'applied',
				'tag_added'           => $tag_added,
				'last_error'          => '',
				'updated_at'          => $now,
			),
			array( 'id' => $row->id )
		);
		self::sync_effective( (int) $row->product_id, $effective );
	}

	private static function revert_item( object $row, object $c ): void {
		global $wpdb;
		$t       = PromoSched_Items::table();
		$now     = current_time( 'mysql', true );
		$product = wc_get_product( (int) $row->product_id );

		if ( $product && $product->exists() && null !== $row->applied_price ) {
			// Another active campaign still discounting this product? Fall back to its price.
			$other_price = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(i.applied_price) FROM %i i INNER JOIN %i ca ON ca.id = i.campaign_id
				 WHERE i.product_id = %d AND i.campaign_id <> %d AND i.state IN ('applied','review') AND ca.status = 'active' AND i.applied_price IS NOT NULL", $t, PromoSched_Campaigns::table(), $row->product_id, $c->id ) );
			if ( null !== $other_price ) {
				self::write_price( $product, (float) $other_price, (float) $row->original_price );
				self::sync_effective( (int) $row->product_id, (float) $other_price );
			} else {
				self::restore_price( $product, $row );
			}
		}

		if ( $row->tag_added && $c->tag_id ) {
			$target = $row->parent_id ? (int) $row->parent_id : (int) $row->product_id;
			$others = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i i INNER JOIN %i ca ON ca.id = i.campaign_id
				 WHERE i.id <> %d AND ca.tag_id = %d AND ca.status = 'active' AND i.state IN ('applied','review') AND i.tag_added = 1 AND IF(i.parent_id > 0, i.parent_id, i.product_id) = %d", $t, PromoSched_Campaigns::table(), $row->id, $c->tag_id, $target ) );
			if ( 0 === $others ) {
				wp_remove_object_terms( $target, (int) $c->tag_id, 'product_tag' );
			}
		}

		if ( $row->pending_removal ) {
			$wpdb->delete( $t, array( 'id' => $row->id ) );
		} else {
			$wpdb->update(
				$t,
				array( 'state' => 'reverted', 'applied_type' => null, 'applied_value' => null, 'applied_price' => null, 'effective_price' => null, 'tag_added' => 0, 'updated_at' => $now ),
				array( 'id' => $row->id )
			);
		}
	}

	/** Lowest promo price among this campaign's candidate and other active campaigns' applied rows. */
	private static function winning_price( int $product_id, int $campaign_id, float $candidate ): float {
		global $wpdb;
		$t     = PromoSched_Items::table();
		$other = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(i.applied_price) FROM %i i INNER JOIN %i ca ON ca.id = i.campaign_id
			 WHERE i.product_id = %d AND i.campaign_id <> %d AND i.state IN ('applied','review') AND ca.status = 'active' AND i.applied_price IS NOT NULL", $t, PromoSched_Campaigns::table(), $product_id, $campaign_id ) );
		return null === $other ? $candidate : min( $candidate, (float) $other );
	}

	private static function sync_effective( int $product_id, float $effective ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET effective_price = %f WHERE product_id = %d AND state IN ('applied','review')", PromoSched_Items::table(), $effective, $product_id ) );
	}

	private static function write_price( WC_Product $product, float $sale, float $regular ): void {
		$current = (string) $product->get_sale_price( 'edit' );
		if ( '' !== $current && abs( (float) $current - $sale ) < 0.00001 && '' === (string) $product->get_date_on_sale_to( 'edit' ) ) {
			return; // Already there: no write, no cache purge.
		}
		if ( $sale >= $regular ) {
			// A "discount" that does not lower the price: leave the product as is (no fake sale).
			$product->set_sale_price( '' );
		} else {
			$product->set_sale_price( wc_format_decimal( $sale ) );
		}
		// Own sale schedule would let WooCommerce's cron undo/override us.
		$product->set_date_on_sale_from( null );
		$product->set_date_on_sale_to( null );
		$product->save();
	}

	private static function restore_price( WC_Product $product, object $row ): void {
		$product->set_sale_price( null !== $row->original_sale_price ? wc_format_decimal( (float) $row->original_sale_price ) : '' );
		$product->save();
	}

	/* ------------------------------------------------------------------ */
	/*  Daily verify: detect prices changed from the outside               */
	/* ------------------------------------------------------------------ */

	public static function verify_campaign( int $campaign_id ): int {
		global $wpdb;
		$t = PromoSched_Items::table();
		// Compare the stored effective price with the live _sale_price meta. Indexed join, no product loads.
		$n = $wpdb->query( $wpdb->prepare( "UPDATE %i i
			 LEFT JOIN %i pm ON pm.post_id = i.product_id AND pm.meta_key = '_sale_price'
			 SET i.state = 'review', i.last_error = %s, i.updated_at = %s
			 WHERE i.campaign_id = %d AND i.state = 'applied' AND i.effective_price IS NOT NULL
			   AND (pm.meta_value IS NULL OR pm.meta_value = '' OR ABS(CAST(pm.meta_value AS DECIMAL(14,4)) - i.effective_price) > 0.00001)", $t, $wpdb->postmeta, __( 'Price changed outside the promotion', 'slash-connections-promo-scheduler' ), current_time( 'mysql', true ), $campaign_id ) );
		$n = (int) $n;
		$stats = array(
			'last_verify_at'    => current_time( 'mysql', true ),
			'last_verify_drift' => $n,
		);
		PromoSched_Campaigns::update_stats( $campaign_id, $stats );
		return $n;
	}
}
