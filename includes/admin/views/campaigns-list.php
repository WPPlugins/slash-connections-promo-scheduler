<?php
/**
 * View: campaigns list.
 *
 * Data: array  $campaigns
 * Data: array  $counts
 * Data: array  $revenue
 * Data: array  $by_status
 * Data: string $status
 * Data: string $search
 * Data: array  $health
 * Data: array|null $kpi30
 * Data: bool   $is_pro
 * Data: string $notice
 *
 * @var array $args View data, see PromoSched_Admin::render_file().
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are local to PromoSched_Admin::render_file(), which includes this view.

$campaigns = $args['campaigns'];
$counts    = $args['counts'];
$revenue   = $args['revenue'];
$by_status = $args['by_status'];
$status    = $args['status'];
$search    = $args['search'];
$health    = $args['health'];
$kpi30     = $args['kpi30'];
$is_pro    = $args['is_pro'];
$notice    = $args['notice'];

$active_products = 0;
$next_start      = null;
foreach ( PromoSched_Campaigns::query( array( 'limit' => 200 ) ) as $row ) {
	if ( 'active' === $row->status ) {
		$active_products += ( $counts[ (int) $row->id ]['applied'] ?? PromoSched_Items::counts( (int) $row->id )['applied'] );
	} elseif ( 'scheduled' === $row->status && $row->starts_at ) {
		$ts         = strtotime( $row->starts_at . ' UTC' );
		$next_start = null === $next_start ? $ts : min( $next_start, $ts );
	}
}
$health_labels = array(
	'ok'     => __( 'Up to date', 'slash-connections-promo-scheduler' ),
	'busy'   => _x( 'Processing', 'health', 'slash-connections-promo-scheduler' ),
	'late'   => __( 'Late', 'slash-connections-promo-scheduler' ),
	'failed' => __( 'Failing', 'slash-connections-promo-scheduler' ),
);
$new_url = wp_nonce_url( add_query_arg( 'action', 'promosched_new_campaign', admin_url( 'admin-post.php' ) ), 'promosched_new' );
?>
<div class="wrap promosched-wrap">
	<?php echo PromoSched_Admin::notice_html( $notice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<header class="promosched-page-head">
		<div>
			<div class="promosched-title-row">
				<span class="promosched-logo"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg></span>
				<h1><?php esc_html_e( 'Promotions', 'slash-connections-promo-scheduler' ); ?></h1>
			</div>
			<p class="promosched-sub"><?php esc_html_e( 'Schedule per-product discounts, apply badges and tags, and measure the result.', 'slash-connections-promo-scheduler' ); ?></p>
		</div>
		<div class="promosched-actions">
			<?php
			/**
			 * Extra buttons next to "New promotion" (Pro adds "Import CSV").
			 *
			 * @param string $new_url Nonce-protected URL that creates a draft promotion.
			 */
			do_action( 'promosched_list_header_actions', $new_url );
			?>
			<a class="promosched-btn promosched-btn-primary" href="<?php echo esc_url( $new_url ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg><?php esc_html_e( 'New promotion', 'slash-connections-promo-scheduler' ); ?></a>
		</div>
	</header>

	<div class="promosched-kpis <?php echo $is_pro ? 'promosched-kpis-4' : 'promosched-kpis-3'; ?>">
		<div class="promosched-kpi">
			<span class="promosched-kpi-label"><?php esc_html_e( 'Active now', 'slash-connections-promo-scheduler' ); ?></span>
			<span class="promosched-kpi-value"><?php echo esc_html( number_format_i18n( $by_status['active'] ) ); ?></span>
			<span class="promosched-kpi-foot"><?php echo esc_html( sprintf( /* translators: %s: number of products */ _n( '%s discounted product', '%s discounted products', $active_products, 'slash-connections-promo-scheduler' ), number_format_i18n( $active_products ) ) ); ?></span>
		</div>
		<div class="promosched-kpi">
			<span class="promosched-kpi-label"><?php esc_html_e( 'Scheduled', 'slash-connections-promo-scheduler' ); ?></span>
			<span class="promosched-kpi-value"><?php echo esc_html( number_format_i18n( $by_status['scheduled'] ) ); ?></span>
			<span class="promosched-kpi-foot"><?php echo $next_start ? esc_html( sprintf( /* translators: %s: date and time of the next campaign start */ __( 'next: %s', 'slash-connections-promo-scheduler' ), wp_date( 'j M, H:i', $next_start ) ) ) : esc_html__( 'none queued', 'slash-connections-promo-scheduler' ); ?></span>
		</div>
		<?php if ( $is_pro ) : ?>
		<div class="promosched-kpi">
			<span class="promosched-kpi-label"><?php esc_html_e( 'Promo revenue · 30 d', 'slash-connections-promo-scheduler' ); ?></span>
			<span class="promosched-kpi-value"><?php echo wp_kses_post( wc_price( $kpi30['revenue'] ) ); ?></span>
			<?php if ( null !== $kpi30['delta'] ) : ?>
				<span class="promosched-kpi-foot <?php echo $kpi30['delta'] >= 0 ? 'promosched-pos' : 'promosched-neg'; ?>"><?php echo esc_html( sprintf( /* translators: %+d signed percent change */ __( '%+d%% vs. previous period', 'slash-connections-promo-scheduler' ), round( $kpi30['delta'] ) ) ); ?></span>
			<?php else : ?>
				<span class="promosched-kpi-foot"><?php esc_html_e( 'no comparable previous period', 'slash-connections-promo-scheduler' ); ?></span>
			<?php endif; ?>
		</div>
		<?php endif; ?>
		<div class="promosched-kpi">
			<span class="promosched-kpi-label"><?php esc_html_e( 'Action Scheduler', 'slash-connections-promo-scheduler' ); ?></span>
			<span class="promosched-kpi-value promosched-health promosched-health-<?php echo esc_attr( $health['state'] ); ?>"><span class="promosched-dot"></span><?php echo esc_html( $health_labels[ $health['state'] ] ); ?></span>
			<span class="promosched-kpi-foot"><?php
				echo esc_html( sprintf( /* translators: %d: number of queued background jobs */ _n( '%d pending', '%d pending', $health['pending'], 'slash-connections-promo-scheduler' ), $health['pending'] ) );
				if ( $health['failed'] ) {
					echo esc_html( ' · ' . sprintf( /* translators: %d: number of failed background jobs */ _n( '%d failed', '%d failed', $health['failed'], 'slash-connections-promo-scheduler' ), $health['failed'] ) );
				}
				echo ' · ';
				echo $health['last_run'] ? esc_html( sprintf( /* translators: %s: human time difference, e.g. 5 minutes */ __( 'last run %s ago', 'slash-connections-promo-scheduler' ), human_time_diff( $health['last_run'] ) ) ) : esc_html__( 'no runs yet', 'slash-connections-promo-scheduler' );
			?></span>
		</div>
	</div>

	<section class="promosched-card promosched-table-card">
		<div class="promosched-table-toolbar">
			<div class="promosched-tabs">
				<?php
				$tabs = array( '' => __( 'All', 'slash-connections-promo-scheduler' ), 'active' => __( 'Active', 'slash-connections-promo-scheduler' ), 'scheduled' => __( 'Scheduled', 'slash-connections-promo-scheduler' ), 'ended' => __( 'Ended', 'slash-connections-promo-scheduler' ), 'draft' => __( 'Drafts', 'slash-connections-promo-scheduler' ) );
				foreach ( $tabs as $key => $label ) :
					$args = array();
					if ( $key ) {
						$args['status'] = $key;
					}
					if ( $search ) {
						$args['s'] = $search;
					}
					?>
					<a class="promosched-tab <?php echo $status === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url( PromoSched_Admin::url( 'promosched-campaigns', $args ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>
			<form method="get" class="promosched-search">
				<input type="hidden" name="page" value="promosched-campaigns">
				<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search promotion…', 'slash-connections-promo-scheduler' ); ?>" aria-label="<?php esc_attr_e( 'Search promotion', 'slash-connections-promo-scheduler' ); ?>">
			</form>
		</div>

		<div class="promosched-grid promosched-grid-campaigns<?php echo $is_pro ? '' : ' promosched-grid-campaigns-free'; ?> promosched-grid-head">
			<span><?php esc_html_e( 'Promotion', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Status', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Dates', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Products', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Badge · Tag', 'slash-connections-promo-scheduler' ); ?></span><?php if ( $is_pro ) : ?><span><?php esc_html_e( 'Sales', 'slash-connections-promo-scheduler' ); ?></span><?php endif; ?><span></span>
		</div>

		<?php if ( ! $campaigns ) : ?>
			<div class="promosched-empty"><?php esc_html_e( 'No promotions yet. Create the first one with "New promotion".', 'slash-connections-promo-scheduler' ); ?></div>
		<?php endif; ?>

		<?php foreach ( $campaigns as $c ) :
			$n        = $counts[ (int) $c->id ] ?? array( 'total' => 0 );
			$edit     = PromoSched_Admin::url( 'promosched-campaigns', array( 'action' => 'edit', 'id' => $c->id ) );
			$products = 'ended' === $c->status ? $n['total'] : $n['total'] - ( $n['reverted'] ?? 0 );
			?>
			<div class="promosched-grid promosched-grid-campaigns<?php echo $is_pro ? '' : ' promosched-grid-campaigns-free'; ?> promosched-row">
				<div class="promosched-cell-name">
					<a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $c->name ); ?></a>
					<span class="promosched-muted"><?php echo esc_html( PromoSched_Campaigns::summary_line( $c, $n ) ); ?></span>
				</div>
				<span class="promosched-status promosched-status-<?php echo esc_attr( $c->status ); ?>"><span class="promosched-dot"></span><?php echo esc_html( PromoSched_Campaigns::status_label( $c->status ) ); ?></span>
				<span class="<?php echo $c->starts_at ? '' : 'promosched-muted'; ?>"><?php echo esc_html( PromoSched_Campaigns::format_range( $c ) ); ?></span>
				<span><?php echo esc_html( number_format_i18n( $products ) ); ?></span>
				<div class="promosched-chips-inline">
					<?php if ( $c->badge_enabled && $c->badge_text ) : ?>
						<span class="promosched-badge-pill <?php echo 'ended' === $c->status ? 'is-off' : ''; ?>" style="<?php echo 'ended' === $c->status ? '' : 'background:' . esc_attr( $c->badge_color ); ?>"><?php echo esc_html( $c->badge_text ); ?></span>
					<?php else : ?>
						<span class="promosched-muted promosched-small"><?php esc_html_e( 'no badge', 'slash-connections-promo-scheduler' ); ?></span>
					<?php endif; ?>
					<?php if ( $c->tag_enabled && $c->tag_slug ) : ?>
						<span class="promosched-tag-pill"><?php echo esc_html( $c->tag_slug ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( $is_pro ) : ?>
					<span class="<?php echo $revenue[ (int) $c->id ] > 0 ? 'promosched-strong' : 'promosched-muted'; ?>"><?php echo $revenue[ (int) $c->id ] > 0 ? wp_kses_post( wc_price( $revenue[ (int) $c->id ] ) ) : '—'; ?></span>
				<?php endif; ?>
				<div class="promosched-menu">
					<button type="button" class="promosched-icon-btn promosched-menu-toggle" aria-label="<?php esc_attr_e( 'More actions', 'slash-connections-promo-scheduler' ); ?>" aria-haspopup="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></button>
					<div class="promosched-menu-list" role="menu">
						<a role="menuitem" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'slash-connections-promo-scheduler' ); ?></a>
						<?php if ( $is_pro ) : ?>
							<a role="menuitem" href="<?php echo esc_url( PromoSched_Admin::url( 'promosched-analytics', array( 'campaign' => $c->id ) ) ); ?>"><?php esc_html_e( 'Analytics', 'slash-connections-promo-scheduler' ); ?></a>
						<?php endif; ?>
						<?php if ( 'active' === $c->status ) : ?>
							<a role="menuitem" href="<?php echo esc_url( PromoSched_Admin::action_url( 'reprocess', (int) $c->id ) ); ?>"><?php esc_html_e( 'Reprocess now', 'slash-connections-promo-scheduler' ); ?></a>
							<a role="menuitem" class="promosched-danger" href="<?php echo esc_url( PromoSched_Admin::action_url( 'end_now', (int) $c->id ) ); ?>" data-confirm="<?php esc_attr_e( 'End the promotion now? Original prices will be restored.', 'slash-connections-promo-scheduler' ); ?>"><?php esc_html_e( 'End now', 'slash-connections-promo-scheduler' ); ?></a>
						<?php else : ?>
							<?php if ( 'scheduled' === $c->status ) : ?>
								<a role="menuitem" href="<?php echo esc_url( PromoSched_Admin::action_url( 'start_now', (int) $c->id ) ); ?>" data-confirm="<?php esc_attr_e( 'Start the promotion now?', 'slash-connections-promo-scheduler' ); ?>"><?php esc_html_e( 'Start now', 'slash-connections-promo-scheduler' ); ?></a>
							<?php endif; ?>
							<a role="menuitem" class="promosched-danger" href="<?php echo esc_url( PromoSched_Admin::action_url( 'delete', (int) $c->id ) ); ?>" data-confirm="<?php esc_attr_e( 'Delete this promotion? Attributed sales history is kept.', 'slash-connections-promo-scheduler' ); ?>"><?php esc_html_e( 'Delete', 'slash-connections-promo-scheduler' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			</div>
		<?php endforeach; ?>
	</section>
</div>
