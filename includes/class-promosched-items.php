<?php
/**
 * promo_items repository: rule expansion (SQL, batched), idempotent diff,
 * manual add/remove, server-side pagination.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own indexed tables (see PromoSched_Install) and bulk SQL on core tables; repeated reads are cached explicitly (badge map and analytics transients).

final class PromoSched_Items {

	public static function table(): string {
		return PromoSched_Install::table( 'items' );
	}

	public static function sanitize_type( $type ): string {
		return 'fixed' === $type ? 'fixed' : 'percent';
	}

	public static function sanitize_value( $value ): float {
		$v = (float) str_replace( ',', '.', (string) $value );
		return max( 0, round( $v, 4 ) );
	}

	/* ------------------------------------------------------------------ */
	/*  Counts                                                             */
	/* ------------------------------------------------------------------ */

	public static function counts( int $campaign_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT state, COUNT(*) n FROM %i WHERE campaign_id = %d GROUP BY state", self::table(), $campaign_id ), OBJECT_K );
		$out  = array( 'total' => 0, 'pending' => 0, 'applied' => 0, 'revert_pending' => 0, 'reverted' => 0, 'review' => 0, 'skipped' => 0, 'error' => 0 );
		foreach ( (array) $rows as $state => $r ) {
			$out[ $state ] = (int) $r->n;
			$out['total'] += (int) $r->n;
		}
		$out['queue'] = $out['pending'] + $out['revert_pending'];
		return $out;
	}

	public static function counts_many( array $campaign_ids ): array {
		global $wpdb;
		if ( ! $campaign_ids ) {
			return array();
		}
		$campaign_ids = array_map( 'intval', $campaign_ids );
		$ph           = implode( ',', array_fill( 0, count( $campaign_ids ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT campaign_id, state, COUNT(*) n FROM %i WHERE campaign_id IN ($ph) GROUP BY campaign_id, state", array_merge( array( self::table() ), $campaign_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $ph is only a list of %d/%s placeholders built from the item count.
		$out  = array();
		foreach ( $campaign_ids as $id ) {
			$out[ $id ] = array( 'total' => 0, 'pending' => 0, 'applied' => 0, 'revert_pending' => 0, 'reverted' => 0, 'review' => 0, 'skipped' => 0, 'error' => 0 );
		}
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->campaign_id ][ $r->state ] = (int) $r->n;
			$out[ (int) $r->campaign_id ]['total']   += (int) $r->n;
		}
		return $out;
	}

	public static function source_counts( int $campaign_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT source, source_ref, COUNT(*) n FROM %i WHERE campaign_id = %d AND pending_removal = 0 GROUP BY source, source_ref", self::table(), $campaign_id ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r->source . ':' . $r->source_ref ] = (int) $r->n;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/*  Expansion + diff (the heart of "reprocess")                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Re-expands the campaign rules into promo_items and computes the diff
	 * against what is currently applied. Pure SQL, bounded per rule; never
	 * loads product objects. Returns the resulting counts.
	 */
	public static function expand_and_diff( object $c ): array {
		global $wpdb;
		$t   = self::table();
		$gen = PromoSched_Campaigns::bump_generation( (int) $c->id );
		$now = current_time( 'mysql', true );

		// 1. Manual and CSV rows are stored persistently: just carry them to the new generation.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET generation = %d WHERE campaign_id = %d AND source IN ('manual','csv') AND pending_removal = 0", $t, $gen, $c->id ) );

		// 2. Category rules expand via INSERT ... SELECT (products + variations), in order so later rules win ties.
		foreach ( $c->rules['categories'] as $rule ) {
			$term_ids = array( (int) $rule['term_id'] );
			if ( ! empty( $rule['include_children'] ) ) {
				$children = get_term_children( (int) $rule['term_id'], 'product_cat' );
				if ( ! is_wp_error( $children ) ) {
					$term_ids = array_merge( $term_ids, array_map( 'intval', $children ) );
				}
			}
			self::expand_category( (int) $c->id, $term_ids, (int) $rule['term_id'], $rule['type'], (float) $rule['value'], $gen, $now );
		}

		$is_active = 'active' === $c->status;

		// 3. Rows that fell out of the rules.
		if ( $is_active ) {
			// Applied → needs revert, then removal.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'revert_pending', pending_removal = 1, updated_at = %s WHERE campaign_id = %d AND generation < %d AND state IN ('applied','review','skipped','error')", $t, $now, $c->id, $gen ) );
		}
		// Never applied (or already reverted) → drop immediately.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE campaign_id = %d AND generation < %d AND state IN ('pending','reverted','skipped','error')", $t, $c->id, $gen ) );
		if ( ! $is_active ) {
			// Inactive campaign: nothing is applied, so leftovers can just go.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE campaign_id = %d AND generation < %d AND pending_removal = 0", $t, $c->id, $gen ) );
		}

		// 4. Applied rows whose desired discount changed → re-apply. Reviewed drift → re-apply on explicit reprocess.
		if ( $is_active ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'pending', updated_at = %s WHERE campaign_id = %d AND state IN ('applied','review','skipped') AND pending_removal = 0 AND (applied_type IS NULL OR applied_type <> discount_type OR applied_value <> discount_value OR state IN ('review','skipped'))", $t, $now, $c->id ) );
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'pending', last_error = '', updated_at = %s WHERE campaign_id = %d AND state = 'error' AND pending_removal = 0", $t, $now, $c->id ) );
		}

		return self::counts( (int) $c->id );
	}

	/**
	 * INSERT ... SELECT for one category rule. Two statements: simple/other products
	 * (those without variations) and variations of variable products in the category.
	 */
	private static function expand_category( int $campaign_id, array $term_ids, int $ref_term, string $type, float $value, int $gen, string $now ): void {
		global $wpdb;
		$t        = self::table();
		$term_ids = array_map( 'intval', $term_ids );
		$ph       = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );

		// $ph is only a list of %d placeholders built from the term count; the replacements are passed as one array.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		// Products without variations.
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO %i (campaign_id, product_id, parent_id, source, source_ref, discount_type, discount_value, state, generation, updated_at)
			 SELECT DISTINCT %d, p.ID, 0, 'category', %s, %s, %f, 'pending', %d, %s
			 FROM %i p
			 INNER JOIN %i tr ON tr.object_id = p.ID
			 INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_cat' AND tt.term_id IN ($ph)
			 WHERE p.post_type = 'product' AND p.post_status = 'publish'
			   AND NOT EXISTS (SELECT 1 FROM %i v WHERE v.post_parent = p.ID AND v.post_type = 'product_variation' AND v.post_status = 'publish')
			 ON DUPLICATE KEY UPDATE
			   discount_type   = IF(source = 'category', VALUES(discount_type), discount_type),
			   discount_value  = IF(source = 'category', VALUES(discount_value), discount_value),
			   source_ref      = IF(source = 'category', VALUES(source_ref), source_ref),
			   generation      = VALUES(generation),
			   pending_removal = 0,
			   state           = IF(state = 'revert_pending' AND pending_removal = 1, 'applied', state),
			   updated_at      = VALUES(updated_at)",
			array_merge(
				array( $t, $campaign_id, (string) $ref_term, $type, $value, $gen, $now, $wpdb->posts, $wpdb->term_relationships, $wpdb->term_taxonomy ),
				$term_ids,
				array( $wpdb->posts )
			)
		) );

		// Variations, treated as individual products.
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO %i (campaign_id, product_id, parent_id, source, source_ref, discount_type, discount_value, state, generation, updated_at)
			 SELECT DISTINCT %d, v.ID, p.ID, 'category', %s, %s, %f, 'pending', %d, %s
			 FROM %i v
			 INNER JOIN %i p ON p.ID = v.post_parent AND p.post_type = 'product' AND p.post_status = 'publish'
			 INNER JOIN %i tr ON tr.object_id = p.ID
			 INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_cat' AND tt.term_id IN ($ph)
			 WHERE v.post_type = 'product_variation' AND v.post_status = 'publish'
			 ON DUPLICATE KEY UPDATE
			   discount_type   = IF(source = 'category', VALUES(discount_type), discount_type),
			   discount_value  = IF(source = 'category', VALUES(discount_value), discount_value),
			   source_ref      = IF(source = 'category', VALUES(source_ref), source_ref),
			   generation      = VALUES(generation),
			   pending_removal = 0,
			   state           = IF(state = 'revert_pending' AND pending_removal = 1, 'applied', state),
			   updated_at      = VALUES(updated_at)",
			array_merge(
				array( $t, $campaign_id, (string) $ref_term, $type, $value, $gen, $now, $wpdb->posts, $wpdb->posts, $wpdb->term_relationships, $wpdb->term_taxonomy ),
				$term_ids
			)
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	}

	/**
	 * Upsert a set of explicit product ids (manual or csv). Variable parents are
	 * expanded to their variations. Returns number of rows touched.
	 */
	public static function upsert_products( object $c, array $product_ids, string $type, float $value, string $source = 'manual', string $source_ref = '' ): int {
		global $wpdb;
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		if ( ! $product_ids ) {
			return 0;
		}
		$t   = self::table();
		$now = current_time( 'mysql', true );
		$ph  = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );

		// Resolve: product_id → (id, parent). Variable parents → variations.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph is only a list of %d placeholders built from the id count.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT p.ID, p.post_type, p.post_parent,
			        (SELECT COUNT(*) FROM %i v WHERE v.post_parent = p.ID AND v.post_type = 'product_variation' AND v.post_status = 'publish') AS variations
			 FROM %i p WHERE p.ID IN ($ph) AND p.post_status = 'publish' AND p.post_type IN ('product','product_variation')",
			array_merge( array( $wpdb->posts, $wpdb->posts ), $product_ids )
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$targets = array(); // product_id => parent_id
		$expand  = array();
		foreach ( $rows as $r ) {
			if ( 'product_variation' === $r->post_type ) {
				$targets[ (int) $r->ID ] = (int) $r->post_parent;
			} elseif ( (int) $r->variations > 0 ) {
				$expand[] = (int) $r->ID;
			} else {
				$targets[ (int) $r->ID ] = 0;
			}
		}
		if ( $expand ) {
			$vph  = implode( ',', array_fill( 0, count( $expand ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $vph is only a list of %d placeholders built from the id count.
			$vars = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_parent FROM %i WHERE post_parent IN ($vph) AND post_type = 'product_variation' AND post_status = 'publish'", array_merge( array( $wpdb->posts ), $expand ) ) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $vars as $v ) {
				$targets[ (int) $v->ID ] = (int) $v->post_parent;
			}
		}
		if ( ! $targets ) {
			return 0;
		}

		$args = array( $t );
		foreach ( $targets as $pid => $parent ) {
			array_push( $args, $c->id, $pid, $parent, $source, $source_ref, $type, $value, 'pending', $c->generation, $now );
		}
		$ph = implode( ',', array_fill( 0, count( $targets ), '(%d,%d,%d,%s,%s,%s,%f,%s,%d,%s)' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $ph is only a list of placeholder tuples built from the row count.
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO %i (campaign_id, product_id, parent_id, source, source_ref, discount_type, discount_value, state, generation, updated_at) VALUES $ph
			 ON DUPLICATE KEY UPDATE
			   source = VALUES(source), source_ref = VALUES(source_ref),
			   discount_type = VALUES(discount_type), discount_value = VALUES(discount_value),
			   generation = VALUES(generation), pending_removal = 0,
			   state = CASE WHEN state IN ('applied','review','skipped','error','revert_pending') THEN 'pending' ELSE state END,
			   updated_at = VALUES(updated_at)",
			$args
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return count( $targets );
	}

	/** Update the discount of a single row; marks it pending if it was applied. */
	public static function update_discount( int $campaign_id, int $item_id, string $type, float $value ): bool {
		global $wpdb;
		$t = self::table();
		$n = $wpdb->query( $wpdb->prepare( "UPDATE %i SET discount_type = %s, discount_value = %f, source = IF(source = 'category', 'manual', source),
			   state = CASE WHEN state IN ('applied','review','skipped','error') AND (applied_type IS NULL OR applied_type <> %s OR applied_value <> %f) THEN 'pending' ELSE state END,
			   updated_at = %s
			 WHERE id = %d AND campaign_id = %d", $t, $type, $value, $type, $value, current_time( 'mysql', true ), $item_id, $campaign_id ) );
		return false !== $n;
	}

	/** Remove a row: delete if never applied, otherwise flag for revert+removal. */
	public static function remove( int $campaign_id, int $item_id ): bool {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND campaign_id = %d", $t, $item_id, $campaign_id ) );
		if ( ! $row ) {
			return false;
		}
		if ( in_array( $row->state, array( 'pending', 'reverted', 'skipped', 'error' ), true ) && null === $row->applied_price ) {
			$wpdb->delete( $t, array( 'id' => $item_id ) );
		} else {
			$wpdb->update( $t, array( 'state' => 'revert_pending', 'pending_removal' => 1, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $item_id ) );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/*  Listing (server-side pagination)                                   */
	/* ------------------------------------------------------------------ */

	public static function paginate( int $campaign_id, int $page = 1, int $per_page = 20, string $search = '' ): array {
		global $wpdb;
		$t      = self::table();
		$offset = max( 0, ( $page - 1 ) * $per_page );
		// An empty search matches everything, so the SQL stays fixed.
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.*, p.post_title AS title, par.post_title AS parent_title, l.sku, l.min_price, l.max_price,
				        (SELECT meta_value FROM %i WHERE post_id = i.product_id AND meta_key = '_regular_price' LIMIT 1) AS regular_price,
				        (SELECT meta_value FROM %i WHERE post_id = i.product_id AND meta_key = '_sale_price' LIMIT 1) AS sale_price,
				        (SELECT meta_value FROM %i WHERE post_id = i.product_id AND meta_key = '_thumbnail_id' LIMIT 1) AS thumb_id
				 FROM %i i
				 LEFT JOIN %i p ON p.ID = i.product_id
				 LEFT JOIN %i par ON par.ID = i.parent_id
				 LEFT JOIN %i l ON l.product_id = i.product_id
				 WHERE i.campaign_id = %d AND i.pending_removal = 0
				   AND (%s = '' OR p.post_title LIKE %s OR l.sku LIKE %s OR par.post_title LIKE %s)
				 ORDER BY i.id ASC LIMIT %d OFFSET %d",
				$wpdb->postmeta, $wpdb->postmeta, $wpdb->postmeta, $t, $wpdb->posts, $wpdb->posts, $wpdb->wc_product_meta_lookup,
				$campaign_id, $search, $like, $like, $like, $per_page, $offset
			)
		);
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i i
				 LEFT JOIN %i p ON p.ID = i.product_id
				 LEFT JOIN %i par ON par.ID = i.parent_id
				 LEFT JOIN %i l ON l.product_id = i.product_id
				 WHERE i.campaign_id = %d AND i.pending_removal = 0
				   AND (%s = '' OR p.post_title LIKE %s OR l.sku LIKE %s OR par.post_title LIKE %s)",
				$t, $wpdb->posts, $wpdb->posts, $wpdb->wc_product_meta_lookup,
				$campaign_id, $search, $like, $like, $like
			)
		);

		return array(
			'rows'  => array_map( array( __CLASS__, 'present_row' ), $rows ?: array() ),
			'total' => $total,
			'page'  => $page,
			'pages' => (int) ceil( $total / max( 1, $per_page ) ),
		);
	}

	private static function present_row( object $r ): array {
		$regular = '' !== (string) $r->regular_price ? (float) $r->regular_price : null;
		if ( null === $regular && null !== $r->original_price ) {
			$regular = (float) $r->original_price;
		}
		$base    = null !== $r->original_price ? (float) $r->original_price : $regular;
		$promo   = null !== $base ? PromoSched_Processor::compute_price( $base, $r->discount_type, (float) $r->discount_value ) : null;
		$title   = $r->title ?: sprintf( '#%d', $r->product_id );
		if ( $r->parent_id && $r->parent_title && false === strpos( $title, $r->parent_title ) ) {
			$title = $r->parent_title . ' — ' . $title;
		}
		$thumb = $r->thumb_id ? wp_get_attachment_image_url( (int) $r->thumb_id, 'thumbnail' ) : '';
		if ( ! $thumb && $r->parent_id ) {
			$pt = get_post_thumbnail_id( (int) $r->parent_id );
			if ( $pt ) {
				$thumb = wp_get_attachment_image_url( $pt, 'thumbnail' );
			}
		}
		return array(
			'id'             => (int) $r->id,
			'product_id'     => (int) $r->product_id,
			'parent_id'      => (int) $r->parent_id,
			'title'          => $title,
			'sku'            => (string) $r->sku,
			'thumb'          => $thumb ?: '',
			'edit_link'      => get_edit_post_link( $r->parent_id ?: $r->product_id, 'raw' ),
			'source'         => $r->source,
			'source_ref'     => $r->source_ref,
			'discount_type'  => $r->discount_type,
			'discount_value' => (float) $r->discount_value,
			'regular_price'  => $regular,
			'regular_html'   => null !== $regular ? html_entity_decode( wp_strip_all_tags( wc_price( $regular ) ), ENT_QUOTES, 'UTF-8' ) : '—',
			'promo_price'    => $promo,
			'promo_html'     => null !== $promo ? html_entity_decode( wp_strip_all_tags( wc_price( $promo ) ), ENT_QUOTES, 'UTF-8' ) : '—',
			'state'          => $r->state,
			'last_error'     => $r->last_error,
			'overlap'        => self::overlap_label( (int) $r->product_id, (int) $r->campaign_id ),
		);
	}

	/** Other active campaigns that also include this product (for the "gana la de mayor descuento" hint). */
	private static function overlap_label( int $product_id, int $campaign_id ): string {
		global $wpdb;
		static $cache = array();
		if ( isset( $cache[ $product_id ] ) ) {
			return $cache[ $product_id ];
		}
		$name = $wpdb->get_var( $wpdb->prepare( "SELECT c.name FROM %i i INNER JOIN %i c ON c.id = i.campaign_id
			 WHERE i.product_id = %d AND i.campaign_id <> %d AND c.status IN ('active','scheduled') AND i.pending_removal = 0 LIMIT 1", self::table(), PromoSched_Campaigns::table(), $product_id, $campaign_id ) );
		$cache[ $product_id ] = $name ? (string) $name : '';
		return $cache[ $product_id ];
	}
}
