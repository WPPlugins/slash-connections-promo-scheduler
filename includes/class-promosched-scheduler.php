<?php
/**
 * Action Scheduler integration. One start, one end, one chained batch job per
 * campaign, plus a single daily verify for all active campaigns.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own indexed tables (see PromoSched_Install) and bulk SQL on core tables; repeated reads are cached explicitly (badge map and analytics transients).

final class PromoSched_Scheduler {

	const GROUP        = 'promo-scheduler';
	const HOOK_START   = 'promosched_campaign_start';
	const HOOK_END     = 'promosched_campaign_end';
	const HOOK_PROCESS = 'promosched_process_batch';
	const HOOK_VERIFY  = 'promosched_verify';

	public static function init(): void {
		add_action( self::HOOK_START, array( __CLASS__, 'run_start' ), 10, 1 );
		add_action( self::HOOK_END, array( __CLASS__, 'run_end' ), 10, 1 );
		add_action( self::HOOK_PROCESS, array( __CLASS__, 'run_process' ), 10, 1 );
		add_action( self::HOOK_VERIFY, array( __CLASS__, 'run_verify' ) );
		add_action( 'init', array( __CLASS__, 'ensure_verify_scheduled' ) );
	}

	/* ---------------- scheduling ---------------- */

	public static function schedule_start( int $campaign_id, int $timestamp ): void {
		as_schedule_single_action( $timestamp, self::HOOK_START, array( $campaign_id ), self::GROUP, true );
	}

	public static function schedule_end( int $campaign_id, int $timestamp ): void {
		as_schedule_single_action( $timestamp, self::HOOK_END, array( $campaign_id ), self::GROUP, true );
	}

	public static function unschedule_campaign( int $campaign_id ): void {
		as_unschedule_all_actions( self::HOOK_START, array( $campaign_id ), self::GROUP );
		as_unschedule_all_actions( self::HOOK_END, array( $campaign_id ), self::GROUP );
	}

	/**
	 * Enqueue the (single) chained batch job. We check for a *pending* twin
	 * ourselves instead of using AS `unique`: while a batch is running its own
	 * action is "in-progress", and `unique` would refuse the re-enqueue that
	 * keeps the chain alive.
	 */
	public static function enqueue_process( int $campaign_id ): void {
		if ( self::has_pending_process( $campaign_id ) ) {
			return;
		}
		as_enqueue_async_action( self::HOOK_PROCESS, array( $campaign_id ), self::GROUP );
		PromoSched_Campaigns::update_stats( $campaign_id, array( 'processing' => 1 ) );
	}

	public static function has_pending_process( int $campaign_id ): bool {
		$n = ActionScheduler::store()->query_actions(
			array(
				'hook'     => self::HOOK_PROCESS,
				'args'     => array( $campaign_id ),
				'group'    => self::GROUP,
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 0,
			),
			'count'
		);
		return (int) $n > 0;
	}

	public static function ensure_verify_scheduled(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || as_has_scheduled_action( self::HOOK_VERIFY, array(), self::GROUP ) ) {
			return;
		}
		$hour = (int) PromoSched_Plugin::setting( 'verify_hour' );
		$next = new DateTime( 'today ' . sprintf( '%02d:00', $hour ), wp_timezone() );
		if ( $next->getTimestamp() <= time() ) {
			$next->modify( '+1 day' );
		}
		as_schedule_recurring_action( $next->getTimestamp(), DAY_IN_SECONDS, self::HOOK_VERIFY, array(), self::GROUP, true );
	}

	public static function reschedule_verify(): void {
		as_unschedule_all_actions( self::HOOK_VERIFY, array(), self::GROUP );
		self::ensure_verify_scheduled();
	}

	/* ---------------- runners ---------------- */

	public static function run_start( $campaign_id ): void {
		global $wpdb;
		$c = PromoSched_Campaigns::get( (int) $campaign_id );
		if ( ! $c || 'scheduled' !== $c->status ) {
			return;
		}
		if ( $c->ends_at && strtotime( $c->ends_at . ' UTC' ) <= time() ) {
			PromoSched_Campaigns::set_status( (int) $c->id, 'ended' );
			return;
		}
		PromoSched_Campaigns::set_status( (int) $c->id, 'active' );
		$c = PromoSched_Campaigns::get( (int) $c->id );
		// Everything the rules describe must be (re)applied.
		PromoSched_Items::expand_and_diff( $c );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'pending', updated_at = %s WHERE campaign_id = %d AND state IN ('reverted','skipped','error') AND pending_removal = 0", PromoSched_Items::table(), current_time( 'mysql', true ), $c->id ) );
		PromoSched_Campaigns::update_stats( (int) $c->id, array( 'batches_done' => 0, 'batches_failed' => 0, 'items_failed' => 0, 'run_ms' => 0, 'started_at' => current_time( 'mysql', true ) ) );
		self::enqueue_process( (int) $c->id );
	}

	public static function run_end( $campaign_id ): void {
		global $wpdb;
		$c = PromoSched_Campaigns::get( (int) $campaign_id );
		if ( ! $c || 'active' !== $c->status ) {
			return;
		}
		PromoSched_Campaigns::set_status( (int) $c->id, 'ended' );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'revert_pending', updated_at = %s WHERE campaign_id = %d AND state IN ('applied','review','skipped','error')", PromoSched_Items::table(), current_time( 'mysql', true ), $c->id ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE campaign_id = %d AND state = 'pending' AND applied_price IS NULL AND pending_removal = 1", PromoSched_Items::table(), $c->id ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'reverted', updated_at = %s WHERE campaign_id = %d AND state = 'pending'", PromoSched_Items::table(), current_time( 'mysql', true ), $c->id ) );
		PromoSched_Campaigns::update_stats( (int) $c->id, array( 'batches_done' => 0, 'batches_failed' => 0, 'items_failed' => 0, 'run_ms' => 0, 'ended_at' => current_time( 'mysql', true ) ) );
		PromoSched_Badge::rebuild_map();
		self::enqueue_process( (int) $c->id );
	}

	public static function run_process( $campaign_id ): void {
		$campaign_id = (int) $campaign_id;
		$result      = self::run_batch_locked( $campaign_id );
		if ( null === $result ) {
			// Another runner is on this campaign; try again shortly.
			if ( ! self::has_pending_process( $campaign_id ) ) {
				as_schedule_single_action( time() + 30, self::HOOK_PROCESS, array( $campaign_id ), self::GROUP );
			}
			return;
		}
		if ( $result['remaining'] > 0 ) {
			self::enqueue_process( $campaign_id );
		} else {
			PromoSched_Campaigns::update_stats( $campaign_id, array( 'processing' => 0 ) );
		}
	}

	/**
	 * Runs one batch under a per-campaign lock so two runners (WP-Cron, the AS
	 * async loopback, WP-CLI) never touch the same product at once. Returns null
	 * when the lock is held. The lock is an option row with add_option semantics,
	 * which is atomic on the primary key (a transient get/set would race).
	 */
	public static function run_batch_locked( int $campaign_id ): ?array {
		global $wpdb;
		$key = 'promosched_lock_' . $campaign_id;
		$now = time();
		// Atomic acquire: INSERT fails on the unique option_name if someone holds it.
		$acquired = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, $key, (string) $now ) );
		if ( ! $acquired ) {
			$held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM %i WHERE option_name = %s", $wpdb->options, $key ) );
			if ( $held && $now - $held < 10 * MINUTE_IN_SECONDS ) {
				return null;
			}
			// Stale lock (crashed runner): take it over.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET option_value = %s WHERE option_name = %s", $wpdb->options, (string) $now, $key ) );
		}
		try {
			return PromoSched_Processor::process_batch( $campaign_id );
		} finally {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $key ) );
			wp_cache_delete( $key, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
	}

	public static function run_verify(): void {
		foreach ( PromoSched_Campaigns::active_ids() as $id ) {
			PromoSched_Processor::verify_campaign( $id );
		}
	}

	/* ---------------- manual triggers ---------------- */

	/** Save-time or button-time reprocess: diff + enqueue. Returns counts. */
	public static function reprocess( int $campaign_id ): array {
		$c = PromoSched_Campaigns::get( $campaign_id );
		if ( ! $c ) {
			return array();
		}
		$counts = PromoSched_Items::expand_and_diff( $c );
		if ( 'active' === $c->status && $counts['queue'] > 0 ) {
			PromoSched_Campaigns::update_stats( $campaign_id, array( 'run_ms' => 0, 'batches_done' => 0, 'batches_failed' => 0, 'items_failed' => 0 ) );
			self::enqueue_process( $campaign_id );
		}
		return $counts;
	}

	/** "Finalizar ahora": end regardless of the date. */
	public static function end_now( int $campaign_id ): void {
		global $wpdb;
		self::unschedule_campaign( $campaign_id );
		$wpdb->update( PromoSched_Campaigns::table(), array( 'ends_at' => current_time( 'mysql', true ) ), array( 'id' => $campaign_id ) );
		self::run_end( $campaign_id );
	}

	/** "Iniciar ahora": start a scheduled campaign immediately. */
	public static function start_now( int $campaign_id ): void {
		global $wpdb;
		$c = PromoSched_Campaigns::get( $campaign_id );
		if ( ! $c || 'scheduled' !== $c->status ) {
			return;
		}
		as_unschedule_all_actions( self::HOOK_START, array( $campaign_id ), self::GROUP );
		$wpdb->update( PromoSched_Campaigns::table(), array( 'starts_at' => current_time( 'mysql', true ) ), array( 'id' => $campaign_id ) );
		self::run_start( $campaign_id );
	}

	/* ---------------- health ---------------- */

	/** Snapshot of the Action Scheduler queue for our group. */
	public static function health(): array {
		$store   = ActionScheduler::store();
		// Backlog = batch jobs waiting. Future start/end actions and the daily verify are schedules, not backlog.
		$pending = (int) $store->query_actions( array( 'hook' => self::HOOK_PROCESS, 'group' => self::GROUP, 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => 0 ), 'count' );
		$overdue = (int) $store->query_actions( array( 'group' => self::GROUP, 'status' => ActionScheduler_Store::STATUS_PENDING, 'date' => as_get_datetime_object( time() - 5 * MINUTE_IN_SECONDS ), 'date_compare' => '<=', 'per_page' => 0 ), 'count' );
		$failed  = (int) $store->query_actions( array( 'group' => self::GROUP, 'status' => ActionScheduler_Store::STATUS_FAILED, 'per_page' => 0 ), 'count' );
		$running = (int) $store->query_actions( array( 'group' => self::GROUP, 'status' => ActionScheduler_Store::STATUS_RUNNING, 'per_page' => 0 ), 'count' );

		$last_ids = $store->query_actions( array( 'group' => self::GROUP, 'status' => ActionScheduler_Store::STATUS_COMPLETE, 'per_page' => 1, 'orderby' => 'date', 'order' => 'DESC' ) );
		$last_run = null;
		if ( $last_ids ) {
			$dt = $store->get_date( (int) $last_ids[0] );
			if ( $dt ) {
				$last_run = $dt->getTimestamp();
			}
		}
		$state = 'ok';
		if ( $failed > 0 ) {
			$state = 'failed';
		} elseif ( $overdue > 0 ) {
			$state = 'late';
		} elseif ( $pending > 0 || $running > 0 ) {
			$state = 'busy';
		}
		return array(
			'state'    => $state,
			'pending'  => $pending,
			'overdue'  => $overdue,
			'failed'   => $failed,
			'running'  => $running,
			'last_run' => $last_run,
		);
	}

	/** Next scheduled timestamp for a hook/campaign, or null. */
	public static function next_for( string $hook, int $campaign_id ): ?int {
		$ts = as_next_scheduled_action( $hook, array( $campaign_id ), self::GROUP );
		return is_int( $ts ) ? $ts : null;
	}

	public static function next_verify(): ?int {
		$ts = as_next_scheduled_action( self::HOOK_VERIFY, array(), self::GROUP );
		return is_int( $ts ) ? $ts : null;
	}
}
