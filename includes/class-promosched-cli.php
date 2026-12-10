<?php
/**
 * WP-CLI: wp promo <command>
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

final class PromoSched_CLI {

	/**
	 * List campaigns.
	 *
	 * ## EXAMPLES
	 *     wp promo list
	 */
	public function list( $args, $assoc ) {
		$rows = array();
		foreach ( PromoSched_Campaigns::query( array( 'limit' => 200 ) ) as $c ) {
			$n      = PromoSched_Items::counts( (int) $c->id );
			$rows[] = array( 'id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'starts_at' => $c->starts_at, 'ends_at' => $c->ends_at, 'items' => $n['total'], 'applied' => $n['applied'], 'queue' => $n['queue'] );
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'name', 'status', 'starts_at', 'ends_at', 'items', 'applied', 'queue' ) );
	}

	/**
	 * Reprocess a campaign (diff + enqueue).
	 *
	 * ## OPTIONS
	 * <id>
	 * [--sync] Run the batches right now instead of enqueuing.
	 */
	public function reprocess( $args, $assoc ) {
		$id     = (int) $args[0];
		$counts = PromoSched_Scheduler::reprocess( $id );
		WP_CLI::log( 'Queue: ' . $counts['queue'] );
		if ( isset( $assoc['sync'] ) ) {
			$this->drain( $id );
		}
	}

	/** Run every pending batch of a campaign synchronously. <id> */
	public function drain( $args, $assoc = array() ) {
		$id = is_array( $args ) ? (int) $args[0] : (int) $args;
		do {
			$r = PromoSched_Scheduler::run_batch_locked( $id );
			if ( null === $r ) {
				WP_CLI::log( 'locked by another runner, waiting…' );
				sleep( 2 );
				continue;
			}
			WP_CLI::log( sprintf( 'batch done=%d failed=%d remaining=%d mem=%s', $r['done'], $r['failed'], $r['remaining'], size_format( memory_get_peak_usage( true ) ) ) );
		} while ( null === $r || $r['remaining'] > 0 );
		PromoSched_Campaigns::update_stats( $id, array( 'processing' => 0 ) );
		as_unschedule_all_actions( PromoSched_Scheduler::HOOK_PROCESS, array( $id ), PromoSched_Scheduler::GROUP );
		WP_CLI::success( 'Drained.' );
	}

	/** Start a scheduled campaign now. <id> */
	public function start( $args ) {
		PromoSched_Scheduler::start_now( (int) $args[0] );
		WP_CLI::success( 'Started (batches enqueued).' );
	}

	/** End an active campaign now. <id> */
	public function end( $args ) {
		PromoSched_Scheduler::end_now( (int) $args[0] );
		WP_CLI::success( 'Ending (revert batches enqueued).' );
	}

	/** Run the daily verify now. */
	public function verify() {
		foreach ( PromoSched_Campaigns::active_ids() as $id ) {
			WP_CLI::log( "campaign {$id}: drift=" . PromoSched_Processor::verify_campaign( $id ) );
		}
	}

	/** Rebuild the badge map. */
	public function badges() {
		PromoSched_Badge::rebuild_map();
		WP_CLI::success( 'Badge map rebuilt.' );
	}
}
