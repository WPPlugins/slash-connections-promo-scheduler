<?php
/**
 * View (Free): Free vs Pro comparison.
 *
 * Data: string $notice
 *
 * @var array $args View data, see PromoSched_Admin::render_file().
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are local to PromoSched_Admin::render_file(), which includes this view.

$rows = array(
	array( __( 'Scheduled promotions with start and end date', 'slash-connections-promo-scheduler' ), true ),
	array( __( 'Per-product discount: percentage or fixed amount', 'slash-connections-promo-scheduler' ), true ),
	array( __( 'Whole categories, including subcategories', 'slash-connections-promo-scheduler' ), true ),
	array( __( 'Product badge and automatic tag', 'slash-connections-promo-scheduler' ), true ),
	array( __( 'Batched processing for large catalogues on modest hosting', 'slash-connections-promo-scheduler' ), true ),
	array( __( 'Reprocess mid-promotion and daily price check', 'slash-connections-promo-scheduler' ), true ),
	array( __( 'Sale attribution on every order line', 'slash-connections-promo-scheduler' ), true ),
	array( __( 'Import products from CSV (sku, type, value)', 'slash-connections-promo-scheduler' ), false ),
	array( __( 'Analytics dashboard per promotion', 'slash-connections-promo-scheduler' ), false ),
	array( __( 'Comparison with the previous period', 'slash-connections-promo-scheduler' ), false ),
	array( __( 'Daily revenue chart and best-selling products', 'slash-connections-promo-scheduler' ), false ),
	array( __( 'Sales per promotion on the promotion list', 'slash-connections-promo-scheduler' ), false ),
	array( __( 'CSV export of attributed sales', 'slash-connections-promo-scheduler' ), false ),
);
$yes = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1f7a4d" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-label="' . esc_attr__( 'Included', 'slash-connections-promo-scheduler' ) . '"><path d="m5 12 4 4L19 7"/></svg>';
$no  = '<span class="promosched-muted" aria-label="' . esc_attr__( 'Not included', 'slash-connections-promo-scheduler' ) . '">—</span>';
?>
<div class="wrap promosched-wrap promosched-upsell">
	<header class="promosched-page-head">
		<div>
			<span class="promosched-crumb"><?php esc_html_e( 'Promo Scheduler / Upgrade', 'slash-connections-promo-scheduler' ); ?></span>
			<h1><?php esc_html_e( 'Promo Scheduler Pro', 'slash-connections-promo-scheduler' ); ?></h1>
			<p class="promosched-sub"><?php esc_html_e( 'Everything in Free, plus the numbers that tell you whether a promotion was worth it.', 'slash-connections-promo-scheduler' ); ?></p>
		</div>
		<div class="promosched-actions">
			<a class="promosched-btn promosched-btn-primary" href="<?php echo esc_url( PromoSched_Plugin::upgrade_url( 'upgrade-page' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to Pro', 'slash-connections-promo-scheduler' ); ?></a>
		</div>
	</header>

	<section class="promosched-card promosched-compare">
		<div class="promosched-grid promosched-grid-compare promosched-grid-head">
			<span><?php esc_html_e( 'Feature', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Free', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Pro', 'slash-connections-promo-scheduler' ); ?></span>
		</div>
		<?php foreach ( $rows as $r ) : ?>
			<div class="promosched-grid promosched-grid-compare promosched-row<?php echo $r[1] ? '' : ' is-pro'; ?>">
				<span><?php echo esc_html( $r[0] ); ?></span>
				<span><?php echo $r[1] ? $yes : $no; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span><?php echo $yes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</div>
		<?php endforeach; ?>
	</section>

	<div class="promosched-upsell-foot">
		<p class="promosched-muted"><?php esc_html_e( 'Installing Pro deactivates Free automatically. Promotions, settings and recorded sales stay exactly as they are.', 'slash-connections-promo-scheduler' ); ?></p>
		<a class="promosched-btn promosched-btn-primary" href="<?php echo esc_url( PromoSched_Plugin::upgrade_url( 'upgrade-page-bottom' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to Pro', 'slash-connections-promo-scheduler' ); ?></a>
	</div>
</div>
