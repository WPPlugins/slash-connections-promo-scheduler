<?php
/**
 * Admin: menus, screens, form handlers and AJAX endpoints.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own indexed tables (see PromoSched_Install) and bulk SQL on core tables; repeated reads are cached explicitly (badge map and analytics transients).

final class PromoSched_Admin {

	const CAP   = 'manage_woocommerce';
	const NONCE = 'promosched_admin';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		add_action( 'admin_post_promosched_new_campaign', array( __CLASS__, 'handle_new' ) );
		add_action( 'admin_post_promosched_save_campaign', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_promosched_campaign_action', array( __CLASS__, 'handle_action' ) );
		if ( ! PromoSched_Plugin::is_pro() ) {
			add_filter( 'plugin_action_links_' . plugin_basename( PROMOSCHED_FILE ), array( __CLASS__, 'plugin_links' ) );
		}
		add_action( 'admin_post_promosched_save_settings', array( __CLASS__, 'handle_settings' ) );

		foreach ( array( 'items', 'search_products', 'add_products', 'update_item', 'remove_item', 'categories', 'reprocess', 'status' ) as $a ) {
			add_action( 'wp_ajax_promosched_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/*  Menu + assets                                                      */
	/* ------------------------------------------------------------------ */

	public static function menu(): void {
		add_menu_page( __( 'Promo Scheduler', 'slash-connections-promo-scheduler' ), __( 'Promo Scheduler', 'slash-connections-promo-scheduler' ), self::CAP, 'promosched-campaigns', array( __CLASS__, 'screen_campaigns' ), 'dashicons-tag', 56 );
		add_submenu_page( 'promosched-campaigns', __( 'Promotions', 'slash-connections-promo-scheduler' ), __( 'Promotions', 'slash-connections-promo-scheduler' ), self::CAP, 'promosched-campaigns', array( __CLASS__, 'screen_campaigns' ) );
		/**
		 * Fires right after the Campaigns submenu, so add-on screens keep their place in the menu.
		 */
		do_action( 'promosched_admin_menu_after_campaigns', self::CAP );
		add_submenu_page( 'promosched-campaigns', __( 'Settings', 'slash-connections-promo-scheduler' ), __( 'Settings', 'slash-connections-promo-scheduler' ), self::CAP, 'promosched-settings', array( __CLASS__, 'screen_settings' ) );
		if ( ! PromoSched_Plugin::is_pro() ) {
			add_submenu_page( 'promosched-campaigns', __( 'Upgrade to Pro', 'slash-connections-promo-scheduler' ), __( 'Upgrade to Pro', 'slash-connections-promo-scheduler' ), self::CAP, 'promosched-upgrade', array( __CLASS__, 'screen_upgrade' ) );
		}
	}

	/** "Upgrade to Pro" next to Deactivate on the Plugins screen. */
	public static function plugin_links( array $links ): array {
		$links['promosched-upgrade'] = sprintf( '<a href="%s">%s</a>', esc_url( self::url( 'promosched-upgrade' ) ), esc_html__( 'Upgrade to Pro', 'slash-connections-promo-scheduler' ) );
		return $links;
	}

	public static function is_our_screen(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $page, array( 'promosched-campaigns', 'promosched-analytics', 'promosched-settings', 'promosched-upgrade' ), true );
	}

	public static function assets( string $hook ): void {
		if ( ! self::is_our_screen() ) {
			return;
		}
		wp_enqueue_style( 'promosched-admin', PROMOSCHED_URL . 'assets/admin.css', array(), PROMOSCHED_VERSION );
		wp_enqueue_script( 'promosched-admin', PROMOSCHED_URL . 'assets/admin.js', array(), PROMOSCHED_VERSION, true );
		wp_localize_script(
			'promosched-admin',
			'PromoSched',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE ),
				'currency' => get_woocommerce_currency_symbol(),
				'decimals' => wc_get_price_decimals(),
				/** Optional editor features supplied by add-ons, e.g. array( 'csv' => true ). */
				'features' => (object) apply_filters( 'promosched_admin_features', array() ),
				'i18n'     => array(
					'percent'     => __( 'Percentage', 'slash-connections-promo-scheduler' ),
					'fixed'       => __( 'Fixed amount', 'slash-connections-promo-scheduler' ),
					'remove'      => __( 'Remove product', 'slash-connections-promo-scheduler' ),
					'noResults'   => __( 'No results', 'slash-connections-promo-scheduler' ),
					'empty'       => __( 'No products yet. Add a category or search for a product.', 'slash-connections-promo-scheduler' ),
					'showing'     => /* translators: 1: range of rows shown, e.g. 1–20, 2: total rows */ __( 'Showing %1$s of %2$s · the table is paginated server-side and never loads the full catalogue', 'slash-connections-promo-scheduler' ),
					'overlap'     => /* translators: %s: name of the other campaign */ __( 'Already in "%s" · the bigger discount wins', 'slash-connections-promo-scheduler' ),
					'category'    => __( 'Category', 'slash-connections-promo-scheduler' ),
					'children'    => __( 'incl. subcategories', 'slash-connections-promo-scheduler' ),
					'reprocessed' => /* translators: %d: number of products to update */ __( 'Reprocess queued: %d changes.', 'slash-connections-promo-scheduler' ),
					'nothing'     => __( 'Nothing to reprocess: everything is up to date.', 'slash-connections-promo-scheduler' ),
					'notActive'   => __( 'The promotion is not active; changes will be applied when it starts.', 'slash-connections-promo-scheduler' ),
					'value'       => __( 'Value', 'slash-connections-promo-scheduler' ),
					'products'    => /* translators: %s: number of products */ __( '%s products', 'slash-connections-promo-scheduler' ),
					'fullCats'    => /* translators: %s: number of category rules */ __( '%s full categories', 'slash-connections-promo-scheduler' ),
					'manual'      => /* translators: %s: number of products */ __( '%s added manually', 'slash-connections-promo-scheduler' ),
					'queued'      => /* translators: %s: number of products */ __( '%s pending processing', 'slash-connections-promo-scheduler' ),
					'unmatched'   => __( 'unmatched SKUs', 'slash-connections-promo-scheduler' ),
					'ruleAdded'   => __( 'Rule added. Save the promotion to expand it into products.', 'slash-connections-promo-scheduler' ),
					'health'      => array(
						'ok'     => __( 'Up to date', 'slash-connections-promo-scheduler' ),
						'busy'   => _x( 'Processing', 'health', 'slash-connections-promo-scheduler' ),
						'late'   => __( 'Late', 'slash-connections-promo-scheduler' ),
						'failed' => __( 'Failing', 'slash-connections-promo-scheduler' ),
					),
					'states'      => array(
						'pending'        => _x( 'Pending', 'item state', 'slash-connections-promo-scheduler' ),
						'applied'        => __( 'Applied', 'slash-connections-promo-scheduler' ),
						'revert_pending' => __( 'To revert', 'slash-connections-promo-scheduler' ),
						'reverted'       => __( 'Reverted', 'slash-connections-promo-scheduler' ),
						'review'         => __( 'Review', 'slash-connections-promo-scheduler' ),
						'skipped'        => __( 'No price', 'slash-connections-promo-scheduler' ),
						'error'          => __( 'Error', 'slash-connections-promo-scheduler' ),
					),
				),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/*  Screens                                                            */
	/* ------------------------------------------------------------------ */

	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	public static function action_url( string $do, int $id ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => 'promosched_campaign_action', 'do' => $do, 'id' => $id ), admin_url( 'admin-post.php' ) ), 'promosched_campaign_action' );
	}

	public static function screen_campaigns(): void {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id     = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'edit' === $action && $id ) {
			$campaign = PromoSched_Campaigns::get( $id );
			if ( $campaign ) {
				// Initial editor state for admin.js, printed just before the script (which loads in the footer).
				wp_add_inline_script(
					'promosched-admin',
					'window.PromoSchedInitial = ' . wp_json_encode(
						array(
							'status'  => self::status_payload( $campaign ),
							'sources' => self::sources_payload( $campaign ),
						)
					) . ';',
					'before'
				);
				self::render( 'campaign-editor', array( 'c' => $campaign ) );
				return;
			}
		}
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$list    = PromoSched_Campaigns::query( array( 'status' => $status, 'search' => $search, 'limit' => 100 ) );
		$ids     = array_map( fn( $c ) => (int) $c->id, $list );
		self::render(
			'campaigns-list',
			array(
				'campaigns' => $list,
				'counts'    => PromoSched_Items::counts_many( $ids ),
				/** Attributed revenue per campaign id, supplied by the analytics add-on. */
				'revenue'   => (array) apply_filters( 'promosched_campaign_revenue', array(), $ids ),
				'by_status' => PromoSched_Campaigns::count_by_status(),
				'status'    => $status,
				'search'    => $search,
				'health'    => PromoSched_Scheduler::health(),
				/** ['revenue' => float, 'delta' => ?float] for the last 30 days, supplied by the analytics add-on. */
				'kpi30'     => apply_filters( 'promosched_revenue_kpi', null ),
				'is_pro'    => PromoSched_Plugin::is_pro(),
			)
		);
	}


	public static function screen_upgrade(): void {
		self::render( 'upgrade', array() );
	}

	public static function screen_settings(): void {
		self::render( 'settings', array( 'settings' => PromoSched_Plugin::settings() ) );
	}

	private static function render( string $view, array $args ): void {
		self::render_file( PROMOSCHED_DIR . 'includes/admin/views/' . $view . '.php', $args );
	}

	/**
	 * Includes a view with its data in $args. Views read what they need from $args explicitly.
	 * $args['notice'] carries the one-shot notice key from the redirect.
	 */
	public static function render_file( string $file, array $args ): void {
		$args['notice'] = isset( $_GET['promosched_notice'] ) ? sanitize_key( wp_unslash( $_GET['promosched_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
		include $file;
	}

	public static function notice_html( string $key ): string {
		$map = array(
			'saved'       => array( 'success', __( 'Promotion saved.', 'slash-connections-promo-scheduler' ) ),
			'reprocessed' => array( 'success', __( 'Promotion saved and reprocess queued.', 'slash-connections-promo-scheduler' ) ),
			'ended'       => array( 'success', __( 'The promotion is ending: prices are being restored in batches.', 'slash-connections-promo-scheduler' ) ),
			'started'     => array( 'success', __( 'The promotion started: discounts are being applied in batches.', 'slash-connections-promo-scheduler' ) ),
			'deleted'     => array( 'success', __( 'Promotion deleted.', 'slash-connections-promo-scheduler' ) ),
			'cant_delete' => array( 'error', __( 'Cannot delete: the promotion is active or still has prices to revert. End it and wait for processing to finish.', 'slash-connections-promo-scheduler' ) ),
			'settings'    => array( 'success', __( 'Settings saved.', 'slash-connections-promo-scheduler' ) ),
		);
		if ( ! isset( $map[ $key ] ) ) {
			return '';
		}
		return sprintf( '<div class="promosched-notice promosched-notice-%s">%s</div>', esc_attr( $map[ $key ][0] ), esc_html( $map[ $key ][1] ) );
	}

	/* ------------------------------------------------------------------ */
	/*  Form handlers                                                      */
	/* ------------------------------------------------------------------ */

	/** Capability gate for form handlers. Each handler verifies its own nonce right after. */
	public static function require_cap(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'slash-connections-promo-scheduler' ) );
		}
	}

	public static function handle_new(): void {
		self::require_cap();
		check_admin_referer( 'promosched_new' );
		$id = PromoSched_Campaigns::create_draft();
		$to = self::url( 'promosched-campaigns', array( 'action' => 'edit', 'id' => $id ) );
		// Optional anchor to land on a section of the new promotion (e.g. an add-on's import card).
		if ( isset( $_GET['focus'] ) ) {
			$to .= '#promosched-' . sanitize_key( wp_unslash( $_GET['focus'] ) );
		}
		wp_safe_redirect( $to );
		exit;
	}

	public static function handle_save(): void {
		self::require_cap();
		check_admin_referer( 'promosched_save_campaign' );
		$id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( $_POST['campaign_id'] ) ) : 0;
		// Every field is sanitized here; category rules are re-validated in PromoSched_Campaigns::save().
		$cats = array();
		if ( ! empty( $_POST['categories_json'] ) ) {
			$decoded = json_decode( sanitize_text_field( wp_unslash( $_POST['categories_json'] ) ), true );
			$cats    = is_array( $decoded ) ? $decoded : array();
		}
		$tag_slug = isset( $_POST['tag_slug'] ) ? sanitize_title( wp_unslash( $_POST['tag_slug'] ) ) : '';
		$data     = array(
			'name'          => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'starts_at'     => isset( $_POST['starts_at'] ) ? sanitize_text_field( wp_unslash( $_POST['starts_at'] ) ) : '',
			'ends_at'       => isset( $_POST['ends_at'] ) ? sanitize_text_field( wp_unslash( $_POST['ends_at'] ) ) : '',
			'badge_enabled' => ! empty( $_POST['badge_enabled'] ),
			'badge_text'    => isset( $_POST['badge_text'] ) ? sanitize_text_field( wp_unslash( $_POST['badge_text'] ) ) : '',
			'badge_color'   => isset( $_POST['badge_color'] ) ? (string) sanitize_hex_color( '#' . ltrim( sanitize_text_field( wp_unslash( $_POST['badge_color'] ) ), '#' ) ) : '',
			'tag_enabled'   => ! empty( $_POST['tag_enabled'] ),
			'tag_slug'      => $tag_slug,
			'tag_name'      => $tag_slug,
			'categories'    => $cats,
		);
		$c = PromoSched_Campaigns::save( $id, $data );
		if ( ! $c ) {
			wp_safe_redirect( self::url( 'promosched-campaigns' ) );
			exit;
		}
		$do = isset( $_POST['promosched_do'] ) ? sanitize_key( wp_unslash( $_POST['promosched_do'] ) ) : 'save';
		if ( 'reprocess' === $do ) {
			PromoSched_Scheduler::reprocess( $id );
			$notice = 'reprocessed';
		} else {
			PromoSched_Items::expand_and_diff( $c );
			$notice = 'saved';
		}
		wp_safe_redirect( self::url( 'promosched-campaigns', array( 'action' => 'edit', 'id' => $id, 'promosched_notice' => $notice ) ) );
		exit;
	}

	public static function handle_action(): void {
		self::require_cap();
		check_admin_referer( 'promosched_campaign_action' );
		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$do     = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$notice = '';
		$to     = self::url( 'promosched-campaigns' );
		switch ( $do ) {
			case 'end_now':
				PromoSched_Scheduler::end_now( $id );
				$notice = 'ended';
				break;
			case 'start_now':
				PromoSched_Scheduler::start_now( $id );
				$notice = 'started';
				break;
			case 'reprocess':
				PromoSched_Scheduler::reprocess( $id );
				$notice = 'reprocessed';
				$to     = self::url( 'promosched-campaigns', array( 'action' => 'edit', 'id' => $id ) );
				break;
			case 'delete':
				$notice = PromoSched_Campaigns::delete( $id ) ? 'deleted' : 'cant_delete';
				break;
		}
		wp_safe_redirect( add_query_arg( 'promosched_notice', $notice, $to ) );
		exit;
	}


	public static function handle_settings(): void {
		self::require_cap();
		check_admin_referer( 'promosched_settings' );
		$old = PromoSched_Plugin::settings();
		$new = array(
			'batch_size'          => min( 1000, max( 10, isset( $_POST['batch_size'] ) ? absint( wp_unslash( $_POST['batch_size'] ) ) : 100 ) ),
			'verify_hour'         => min( 23, isset( $_POST['verify_hour'] ) ? absint( wp_unslash( $_POST['verify_hour'] ) ) : 3 ),
			'badge_color'         => isset( $_POST['badge_color'] ) ? ( sanitize_hex_color( sanitize_text_field( wp_unslash( $_POST['badge_color'] ) ) ) ?: '#d9482b' ) : '#d9482b',
			'badge_map_max'       => min( 50000, max( 100, isset( $_POST['badge_map_max'] ) ? absint( wp_unslash( $_POST['badge_map_max'] ) ) : 5000 ) ),
			'delete_on_uninstall' => empty( $_POST['delete_on_uninstall'] ) ? 0 : 1,
		);
		/**
		 * Lets add-ons sanitize and keep their own settings.
		 *
		 * @param array $new Sanitized core settings.
		 * @param array $old Previously saved settings.
		 */
		$new = (array) apply_filters( 'promosched_sanitize_settings', $new, $old );
		update_option( 'promosched_settings', $new, false );
		if ( $new['verify_hour'] !== (int) $old['verify_hour'] ) {
			PromoSched_Scheduler::reschedule_verify();
		}
		if ( $new['badge_map_max'] !== (int) $old['badge_map_max'] ) {
			PromoSched_Badge::rebuild_map();
		}
		wp_safe_redirect( self::url( 'promosched-settings', array( 'promosched_notice' => 'settings' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/*  AJAX                                                               */
	/* ------------------------------------------------------------------ */

	/** Capability gate for AJAX endpoints. Each endpoint verifies the nonce itself first. */
	private static function ajax_cap(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
	}

	/** Capability gate plus the campaign named in the request (called after the endpoint verified its nonce). */
	public static function ajax_campaign(): object {
		self::ajax_cap();
		$id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( $_POST['campaign_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller runs check_ajax_referer() first.
		$c  = $id ? PromoSched_Campaigns::get( $id ) : null;
		if ( ! $c ) {
			wp_send_json_error( array( 'message' => 'campaign not found' ), 404 );
		}
		return $c;
	}

	private static function post_str( string $key, string $default = '' ): string {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller runs check_ajax_referer() first.
	}

	public static function ajax_items(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$c = self::ajax_campaign();
		wp_send_json_success( PromoSched_Items::paginate( (int) $c->id, max( 1, isset( $_POST['paged'] ) ? absint( wp_unslash( $_POST['paged'] ) ) : 1 ), 20, self::post_str( 's' ) ) );
	}

	public static function ajax_status(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$c = self::ajax_campaign();
		wp_send_json_success( self::status_payload( $c ) );
	}

	public static function status_payload( object $c ): array {
		$c      = PromoSched_Campaigns::get( (int) $c->id );
		$counts = PromoSched_Items::counts( (int) $c->id );
		$stats  = $c->stats;
		$batch  = max( 10, (int) PromoSched_Plugin::setting( 'batch_size' ) );
		$total_batches = (int) ceil( ( $counts['queue'] + ( $stats['batches_done'] ?? 0 ) * $batch ) / $batch );
		$tz     = wp_timezone();
		$fmt    = function ( $ts ) use ( $tz ) {
			if ( ! $ts ) {
				return '';
			}
			return ( new DateTime( '@' . $ts ) )->setTimezone( $tz )->format( 'j M H:i' );
		};
		$last_run_ts = ! empty( $stats['last_run_at'] ) ? strtotime( $stats['last_run_at'] . ' UTC' ) : null;
		$next_start  = PromoSched_Scheduler::next_for( PromoSched_Scheduler::HOOK_START, (int) $c->id );
		$next_end    = PromoSched_Scheduler::next_for( PromoSched_Scheduler::HOOK_END, (int) $c->id );
		$job_live    = as_has_scheduled_action( PromoSched_Scheduler::HOOK_PROCESS, array( (int) $c->id ), PromoSched_Scheduler::GROUP );
		return array(
			'status'        => $c->status,
			'status_label'  => PromoSched_Campaigns::status_label( $c->status ),
			'counts'        => $counts,
			'processing'    => $job_live || ! empty( $stats['processing'] ),
			'job_live'      => $job_live,
			'batches_done'  => (int) ( $stats['batches_done'] ?? 0 ),
			'batches_total' => max( (int) ( $stats['batches_done'] ?? 0 ), $total_batches ),
			'batch_size'    => $batch,
			'failed'        => (int) ( $stats['items_failed'] ?? 0 ) + $counts['error'],
			'last_run'      => $last_run_ts ? sprintf( '%s · %s', $fmt( $last_run_ts ), human_time_diff( $last_run_ts ) ) : '—',
			'duration'      => ! empty( $stats['last_run_duration_ms'] ) ? self::fmt_ms( (int) $stats['last_run_duration_ms'] ) : '—',
			'peak_memory'   => ! empty( $stats['peak_memory'] ) ? size_format( (int) $stats['peak_memory'] ) : '—',
			'drift'         => $counts['review'],
			'health'        => PromoSched_Scheduler::health(),
			'tasks'         => array(
				array( 'hook' => 'promo/start', 'state' => $next_start ? 'scheduled' : ( ! empty( $stats['started_at'] ) ? 'done' : 'none' ), 'text' => $next_start ? sprintf( /* translators: %s: date and time */ __( 'Scheduled %s', 'slash-connections-promo-scheduler' ), $fmt( $next_start ) ) : ( ! empty( $stats['started_at'] ) ? sprintf( /* translators: %s: date and time */ __( 'Ran %s', 'slash-connections-promo-scheduler' ), $fmt( strtotime( $stats['started_at'] . ' UTC' ) ) ) : __( 'Not scheduled', 'slash-connections-promo-scheduler' ) ) ),
				array( 'hook' => 'promo/end', 'state' => $next_end ? 'scheduled' : ( ! empty( $stats['ended_at'] ) ? 'done' : 'none' ), 'text' => $next_end ? sprintf( /* translators: %s: date and time */ __( 'Scheduled %s', 'slash-connections-promo-scheduler' ), $fmt( $next_end ) ) : ( ! empty( $stats['ended_at'] ) ? sprintf( /* translators: %s: date and time */ __( 'Ran %s', 'slash-connections-promo-scheduler' ), $fmt( strtotime( $stats['ended_at'] . ' UTC' ) ) ) : __( 'Not scheduled', 'slash-connections-promo-scheduler' ) ) ),
				array( 'hook' => 'promo/process_batch', 'state' => $job_live ? 'scheduled' : 'idle', 'text' => $job_live ? sprintf( /* translators: %d: number of products waiting */ __( 'Queued · %d pending', 'slash-connections-promo-scheduler' ), $counts['queue'] ) : __( 'No pending work', 'slash-connections-promo-scheduler' ) ),
				array( 'hook' => 'promo/verify', 'state' => 'recurring', 'text' => sprintf( /* translators: %02d: hour of the day */ __( 'Daily %02d:00 · checks for drifted prices', 'slash-connections-promo-scheduler' ), (int) PromoSched_Plugin::setting( 'verify_hour' ) ) ),
			),
		);
	}

	public static function fmt_ms( int $ms ): string {
		if ( $ms < 1000 ) {
			return $ms . ' ms';
		}
		$s = (int) round( $ms / 1000 );
		return $s >= 60 ? sprintf( '%d min %02d s', intdiv( $s, 60 ), $s % 60 ) : $s . ' s';
	}

	public static function ajax_search_products(): void {
		global $wpdb;
		check_ajax_referer( self::NONCE, 'nonce' );
		self::ajax_cap();
		$q = self::post_str( 'q' );
		if ( strlen( $q ) < 2 ) {
			wp_send_json_success( array() );
		}
		$like = '%' . $wpdb->esc_like( $q ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_type, l.sku, l.min_price, l.max_price
			 FROM %i p LEFT JOIN %i l ON l.product_id = p.ID
			 WHERE p.post_type = 'product' AND p.post_status = 'publish' AND (p.post_title LIKE %s OR l.sku LIKE %s)
			 ORDER BY p.post_title ASC LIMIT 12", $wpdb->posts, $wpdb->wc_product_meta_lookup, $like, $like ) );
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'id'    => (int) $r->ID,
				'title' => $r->post_title,
				'sku'   => (string) $r->sku,
				'price' => null !== $r->min_price ? html_entity_decode( wp_strip_all_tags( $r->min_price === $r->max_price ? wc_price( (float) $r->min_price ) : wc_format_price_range( (float) $r->min_price, (float) $r->max_price ) ), ENT_QUOTES, 'UTF-8' ) : '',
			);
		}
		wp_send_json_success( $out );
	}

	public static function ajax_add_products(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$c   = self::ajax_campaign();
		$ids = isset( $_POST['product_ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['product_ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$n   = PromoSched_Items::upsert_products( $c, $ids, PromoSched_Items::sanitize_type( self::post_str( 'type', 'percent' ) ), PromoSched_Items::sanitize_value( self::post_str( 'value', '0' ) ), 'manual' );
		wp_send_json_success( array( 'added' => $n, 'status' => self::status_payload( $c ) ) );
	}

	public static function ajax_update_item(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$c = self::ajax_campaign();
		PromoSched_Items::update_discount( (int) $c->id, ( isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0 ), PromoSched_Items::sanitize_type( self::post_str( 'type', 'percent' ) ), PromoSched_Items::sanitize_value( self::post_str( 'value', '0' ) ) );
		wp_send_json_success( array( 'status' => self::status_payload( $c ) ) );
	}

	public static function ajax_remove_item(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$c = self::ajax_campaign();
		PromoSched_Items::remove( (int) $c->id, ( isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0 ) );
		wp_send_json_success( array( 'status' => self::status_payload( $c ) ) );
	}

	public static function ajax_categories(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::ajax_cap();
		$q     = self::post_str( 'q' );
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 300,
				'search'     => $q,
				'orderby'    => 'name',
			)
		);
		$out = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
			$out[] = array( 'id' => (int) $t->term_id, 'name' => $t->name, 'count' => (int) $t->count, 'parent' => (int) $t->parent );
		}
		wp_send_json_success( $out );
	}

	public static function ajax_reprocess(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$c      = self::ajax_campaign();
		$counts = PromoSched_Scheduler::reprocess( (int) $c->id );
		wp_send_json_success( array( 'counts' => $counts, 'status' => self::status_payload( $c ) ) );
	}

	/** Chips: category rules with live counts + CSV sources. */
	public static function sources_payload( object $c ): array {
		$counts = PromoSched_Items::source_counts( (int) $c->id );
		$cats   = array();
		foreach ( $c->rules['categories'] as $rule ) {
			$term   = get_term( (int) $rule['term_id'], 'product_cat' );
			$cats[] = array(
				'term_id'          => (int) $rule['term_id'],
				'name'             => $term && ! is_wp_error( $term ) ? $term->name : '#' . $rule['term_id'],
				'type'             => $rule['type'],
				'value'            => (float) $rule['value'],
				'include_children' => ! empty( $rule['include_children'] ),
				'count'            => $counts[ 'category:' . $rule['term_id'] ] ?? 0,
			);
		}
		$csv = array();
		foreach ( $c->rules['csv'] as $src ) {
			$csv[] = array_merge( $src, array( 'count' => $counts[ 'csv:' . $src['name'] ] ?? 0 ) );
		}
		$manual = 0;
		foreach ( $counts as $k => $n ) {
			if ( 0 === strpos( $k, 'manual:' ) ) {
				$manual += $n;
			}
		}
		return array( 'categories' => $cats, 'csv' => $csv, 'manual' => $manual );
	}
}
