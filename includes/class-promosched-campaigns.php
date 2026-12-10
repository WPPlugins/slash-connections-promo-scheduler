<?php
/**
 * Campaign repository: CRUD, status, schedule sync, counts.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own indexed tables (see PromoSched_Install) and bulk SQL on core tables; repeated reads are cached explicitly (badge map and analytics transients).

final class PromoSched_Campaigns {

	const STATUSES = array( 'draft', 'scheduled', 'active', 'ended' );

	public static function table(): string {
		return PromoSched_Install::table( 'campaigns' );
	}

	public static function get( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", self::table(), $id ) );
		return $row ? self::hydrate( $row ) : null;
	}

	private static function hydrate( object $row ): object {
		$row->rules = $row->rules ? json_decode( $row->rules, true ) : array();
		$row->stats = $row->stats ? json_decode( $row->stats, true ) : array();
		if ( ! is_array( $row->rules ) ) {
			$row->rules = array();
		}
		if ( ! is_array( $row->stats ) ) {
			$row->stats = array();
		}
		$row->rules = wp_parse_args( $row->rules, array( 'categories' => array(), 'csv' => array() ) );
		return $row;
	}

	/**
	 * @param array $args status, search, limit, offset, orderby.
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$args  = wp_parse_args( $args, array( 'status' => '', 'search' => '', 'limit' => 50, 'offset' => 0 ) );
		$status = ( $args['status'] && in_array( $args['status'], self::STATUSES, true ) ) ? $args['status'] : '';
		$search = (string) $args['search'];
		// Empty filters match everything, so the SQL stays fixed.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				 WHERE (%s = '' OR status = %s) AND (%s = '' OR name LIKE %s)
				 ORDER BY FIELD(status,'active','scheduled','draft','ended'), COALESCE(starts_at, created_at) DESC
				 LIMIT %d OFFSET %d",
				self::table(), $status, $status, $search, '%' . $wpdb->esc_like( $search ) . '%', (int) $args['limit'], (int) $args['offset']
			)
		);
		return array_map( array( __CLASS__, 'hydrate' ), $rows ?: array() );
	}

	public static function count_by_status(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM %i GROUP BY status", self::table() ), OBJECT_K );
		$out  = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $rows as $status => $r ) {
			$out[ $status ] = (int) $r->n;
		}
		return $out;
	}

	public static function active_ids(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'active'", self::table() ) ) );
	}

	/** Creates an empty draft and returns its id. */
	public static function create_draft( string $name = '' ): int {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->insert(
			self::table(),
			array(
				'name'        => $name ?: __( 'New promotion', 'slash-connections-promo-scheduler' ),
				'status'      => 'draft',
				'badge_color' => PromoSched_Plugin::setting( 'badge_color' ),
				'rules'       => wp_json_encode( array( 'categories' => array(), 'csv' => array() ) ),
				'stats'       => wp_json_encode( array() ),
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Persist editable fields. Dates come in as store-local 'Y-m-d\TH:i' strings.
	 * Returns the refreshed campaign.
	 */
	public static function save( int $id, array $data ): ?object {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c ) {
			return null;
		}

		$starts = self::local_to_utc( $data['starts_at'] ?? '' );
		$ends   = self::local_to_utc( $data['ends_at'] ?? '' );

		$tag_slug = sanitize_title( $data['tag_slug'] ?? '' );
		$tag_on   = ! empty( $data['tag_enabled'] ) && '' !== $tag_slug;
		$tag_id   = 0;
		if ( $tag_on ) {
			$term = get_term_by( 'slug', $tag_slug, 'product_tag' );
			if ( ! $term ) {
				$ins = wp_insert_term( $data['tag_name'] ?: $tag_slug, 'product_tag', array( 'slug' => $tag_slug ) );
				if ( ! is_wp_error( $ins ) ) {
					$tag_id = (int) $ins['term_id'];
				}
			} else {
				$tag_id = (int) $term->term_id;
			}
		}

		$rules = $c->rules;
		if ( isset( $data['categories'] ) && is_array( $data['categories'] ) ) {
			$rules['categories'] = array();
			foreach ( $data['categories'] as $rule ) {
				$term_id = (int) ( $rule['term_id'] ?? 0 );
				if ( $term_id <= 0 ) {
					continue;
				}
				$rules['categories'][] = array(
					'term_id'          => $term_id,
					'type'             => PromoSched_Items::sanitize_type( $rule['type'] ?? 'percent' ),
					'value'            => PromoSched_Items::sanitize_value( $rule['value'] ?? 0 ),
					'include_children' => ! empty( $rule['include_children'] ),
				);
			}
		}

		$color = sanitize_hex_color( $data['badge_color'] ?? '' ) ?: $c->badge_color;

		$update = array(
			'name'          => sanitize_text_field( $data['name'] ?? $c->name ) ?: $c->name,
			'starts_at'     => $starts,
			'ends_at'       => $ends,
			'badge_enabled' => empty( $data['badge_enabled'] ) ? 0 : 1,
			'badge_text'    => sanitize_text_field( wp_unslash( $data['badge_text'] ?? '' ) ),
			'badge_color'   => $color,
			'tag_enabled'   => $tag_on ? 1 : 0,
			'tag_slug'      => $tag_slug,
			'tag_id'        => $tag_id,
			'rules'         => wp_json_encode( $rules ),
			'updated_at'    => current_time( 'mysql', true ),
		);
		$wpdb->update( self::table(), $update, array( 'id' => $id ) );

		$c = self::get( $id );
		self::sync_status_and_schedule( $c );
		return self::get( $id );
	}

	/**
	 * Derives draft/scheduled/ended from dates (never touches 'active' — only the
	 * end action does that) and (re)schedules the single start/end actions.
	 */
	public static function sync_status_and_schedule( object $c ): void {
		global $wpdb;
		$now    = time();
		$starts = $c->starts_at ? strtotime( $c->starts_at . ' UTC' ) : null;
		$ends   = $c->ends_at ? strtotime( $c->ends_at . ' UTC' ) : null;
		$status = $c->status;

		if ( ! $starts || ! $ends || $ends <= $starts ) {
			if ( 'active' !== $status ) {
				$status = 'draft';
			}
			PromoSched_Scheduler::unschedule_campaign( (int) $c->id );
			if ( 'active' === $status && $ends && $ends <= $now ) {
				PromoSched_Scheduler::schedule_end( (int) $c->id, $now );
			}
		} else {
			if ( 'active' === $status ) {
				// Keep active; make sure the end is scheduled at the (possibly new) date.
				PromoSched_Scheduler::unschedule_campaign( (int) $c->id );
				PromoSched_Scheduler::schedule_end( (int) $c->id, max( $ends, $now ) );
			} elseif ( $ends <= $now ) {
				$status = 'ended';
				PromoSched_Scheduler::unschedule_campaign( (int) $c->id );
			} else {
				$status = 'scheduled';
				PromoSched_Scheduler::unschedule_campaign( (int) $c->id );
				PromoSched_Scheduler::schedule_start( (int) $c->id, max( $starts, $now ) );
				PromoSched_Scheduler::schedule_end( (int) $c->id, $ends );
			}
		}

		if ( $status !== $c->status ) {
			$wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => $c->id ) );
		}
	}

	public static function set_status( int $id, string $status ): void {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => $status, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
	}

	public static function update_stats( int $id, array $patch ): void {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c ) {
			return;
		}
		$stats = array_merge( $c->stats, $patch );
		$wpdb->update( self::table(), array( 'stats' => wp_json_encode( $stats ) ), array( 'id' => $id ) );
	}

	public static function bump_generation( int $id ): int {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET generation = generation + 1 WHERE id = %d", self::table(), $id ) );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT generation FROM %i WHERE id = %d", self::table(), $id ) );
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c || 'active' === $c->status ) {
			return false;
		}
		// Rows still waiting to be reverted hold live discounts: never orphan them.
		if ( PromoSched_Items::counts( $id )['queue'] > 0 && 'ended' === $c->status ) {
			return false;
		}
		PromoSched_Scheduler::unschedule_campaign( $id );
		$wpdb->delete( PromoSched_Items::table(), array( 'campaign_id' => $id ) );
		$wpdb->delete( self::table(), array( 'id' => $id ) );
		// Attribution rows are kept: they are history.
		PromoSched_Badge::rebuild_map();
		return true;
	}

	/* ---------- helpers ---------- */

	public static function local_to_utc( string $local ): ?string {
		$local = trim( $local );
		if ( '' === $local ) {
			return null;
		}
		try {
			$dt = new DateTime( $local, wp_timezone() );
		} catch ( Exception $e ) {
			return null;
		}
		$dt->setTimezone( new DateTimeZone( 'UTC' ) );
		return $dt->format( 'Y-m-d H:i:s' );
	}

	public static function utc_to_local( ?string $utc, string $format = 'Y-m-d\TH:i' ): string {
		if ( ! $utc ) {
			return '';
		}
		$dt = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
		$dt->setTimezone( wp_timezone() );
		return $dt->format( $format );
	}

	public static function format_range( object $c ): string {
		if ( ! $c->starts_at || ! $c->ends_at ) {
			return '—';
		}
		$s = new DateTime( $c->starts_at, new DateTimeZone( 'UTC' ) );
		$e = new DateTime( $c->ends_at, new DateTimeZone( 'UTC' ) );
		$s->setTimezone( wp_timezone() );
		$e->setTimezone( wp_timezone() );
		$same_year = $s->format( 'Y' ) === $e->format( 'Y' );
		return date_i18n( $same_year ? 'j M' : 'j M Y', $s->getTimestamp() + $s->getOffset() ) . ' → ' . date_i18n( 'j M Y', $e->getTimestamp() + $e->getOffset() );
	}

	public static function status_label( string $status ): string {
		$labels = array(
			'draft'     => _x( 'Draft', 'promotion status', 'slash-connections-promo-scheduler' ),
			'scheduled' => _x( 'Scheduled', 'promotion status', 'slash-connections-promo-scheduler' ),
			'active'    => _x( 'Active', 'promotion status', 'slash-connections-promo-scheduler' ),
			'ended'     => _x( 'Ended', 'promotion status', 'slash-connections-promo-scheduler' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/** Human one-liner shown under the campaign name in the list. */
	public static function summary_line( object $c, array $counts ): string {
		$parts = array();
		$cats  = count( $c->rules['categories'] );
		if ( $cats ) {
			$parts[] = sprintf( /* translators: %d: number of category rules */ _n( '%d category', '%d categories', $cats, 'slash-connections-promo-scheduler' ), $cats );
		}
		if ( ! empty( $c->rules['csv'] ) ) {
			$parts[] = __( 'imported from CSV', 'slash-connections-promo-scheduler' );
		}
		if ( ! empty( $counts['pending'] ) || ! empty( $counts['revert_pending'] ) ) {
			$parts[] = sprintf( /* translators: %d: number of products */ __( '%d changes pending processing', 'slash-connections-promo-scheduler' ), (int) $counts['pending'] + (int) $counts['revert_pending'] );
		} elseif ( 'ended' === $c->status ) {
			$parts[] = __( 'discounts reverted · original prices restored', 'slash-connections-promo-scheduler' );
		} elseif ( 'scheduled' === $c->status ) {
			$parts[] = __( 'will be applied automatically on start', 'slash-connections-promo-scheduler' );
		} elseif ( 'draft' === $c->status ) {
			$parts[] = __( 'no dates set', 'slash-connections-promo-scheduler' );
		} elseif ( $c->last_processed_at ) {
			$parts[] = sprintf( /* translators: %s: human time difference, e.g. 5 minutes */ __( 'processed %s ago', 'slash-connections-promo-scheduler' ), human_time_diff( strtotime( $c->last_processed_at . ' UTC' ) ) );
		}
		return implode( ' · ', $parts );
	}
}
