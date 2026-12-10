<?php
/**
 * View: settings.
 *
 * Data: array  $settings
 * Data: string $notice
 *
 * @var array $args View data, see PromoSched_Admin::render_file().
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are local to PromoSched_Admin::render_file(), which includes this view.

$settings = $args['settings'];
$notice   = $args['notice'];
$next_verify = PromoSched_Scheduler::next_verify();
?>
<div class="wrap promosched-wrap">
	<?php echo PromoSched_Admin::notice_html( $notice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<header class="promosched-page-head">
		<div><span class="promosched-crumb"><?php esc_html_e( 'Promo Scheduler / Settings', 'slash-connections-promo-scheduler' ); ?></span><h1><?php esc_html_e( 'Settings', 'slash-connections-promo-scheduler' ); ?></h1></div>
	</header>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="promosched-settings">
		<input type="hidden" name="action" value="promosched_save_settings">
		<?php wp_nonce_field( 'promosched_settings' ); ?>
		<section class="promosched-card promosched-pad">
			<h2><?php esc_html_e( 'Processing', 'slash-connections-promo-scheduler' ); ?></h2>
			<div class="promosched-fields promosched-fields-3">
				<div class="promosched-field">
					<label for="batch_size"><?php esc_html_e( 'Batch size', 'slash-connections-promo-scheduler' ); ?></label>
					<input type="number" id="batch_size" name="batch_size" min="10" max="1000" value="<?php echo (int) $settings['batch_size']; ?>">
					<span class="promosched-muted promosched-small"><?php esc_html_e( 'Products per Action Scheduler action. 100 works well on shared hosting; raise it if your server has headroom.', 'slash-connections-promo-scheduler' ); ?></span>
				</div>
				<div class="promosched-field">
					<label for="verify_hour"><?php esc_html_e( 'Daily check hour', 'slash-connections-promo-scheduler' ); ?></label>
					<input type="number" id="verify_hour" name="verify_hour" min="0" max="23" value="<?php echo (int) $settings['verify_hour']; ?>">
					<span class="promosched-muted promosched-small"><?php echo $next_verify ? esc_html( sprintf( /* translators: %s: date and time of the next daily check */ __( 'Next: %s (store time)', 'slash-connections-promo-scheduler' ), wp_date( 'j M H:i', $next_verify ) ) ) : esc_html__( 'Scheduled on save.', 'slash-connections-promo-scheduler' ); ?></span>
				</div>
				<?php
				/**
				 * Extra fields in the Processing card (e.g. analytics cache in Pro).
				 *
				 * @param array $settings Current settings.
				 */
				do_action( 'promosched_settings_fields', $settings );
				?>
			</div>
		</section>
		<section class="promosched-card promosched-pad">
			<h2><?php esc_html_e( 'Store', 'slash-connections-promo-scheduler' ); ?></h2>
			<div class="promosched-fields promosched-fields-3">
				<div class="promosched-field">
					<label for="badge_color"><?php esc_html_e( 'Default badge color', 'slash-connections-promo-scheduler' ); ?></label>
					<div class="promosched-color"><input type="color" value="<?php echo esc_attr( $settings['badge_color'] ); ?>" oninput="document.getElementById('badge_color').value=this.value"><input type="text" id="badge_color" name="badge_color" class="promosched-mono" value="<?php echo esc_attr( $settings['badge_color'] ); ?>"></div>
				</div>
				<div class="promosched-field">
					<label for="badge_map_max"><?php esc_html_e( 'Max products in the badge map', 'slash-connections-promo-scheduler' ); ?></label>
					<input type="number" id="badge_map_max" name="badge_map_max" min="100" max="50000" value="<?php echo (int) $settings['badge_map_max']; ?>">
					<span class="promosched-muted promosched-small"><?php esc_html_e( 'Below this, the product→badge map lives in a transient (zero queries on the shop loop). Above it, one indexed query per product is used.', 'slash-connections-promo-scheduler' ); ?></span>
				</div>
				<div class="promosched-field">
					<label><?php esc_html_e( 'On uninstall', 'slash-connections-promo-scheduler' ); ?></label>
					<label class="promosched-check"><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( $settings['delete_on_uninstall'] ); ?>><?php esc_html_e( 'Delete plugin tables and data', 'slash-connections-promo-scheduler' ); ?></label>
				</div>
			</div>
		</section>
		<section class="promosched-card promosched-pad">
			<h2><?php esc_html_e( 'Fixed rules', 'slash-connections-promo-scheduler' ); ?></h2>
			<ul class="promosched-checklist">
				<li><?php esc_html_e( 'A product in two active promotions: the bigger discount wins; the sale is attributed to the winner.', 'slash-connections-promo-scheduler' ); ?></li>
				<li><?php esc_html_e( 'Variations are treated as individual products; the tag and badge show on the parent product.', 'slash-connections-promo-scheduler' ); ?></li>
				<li><?php esc_html_e( 'The price is written to the native _sale_price; attribution is frozen at purchase time.', 'slash-connections-promo-scheduler' ); ?></li>
				<li><?php esc_html_e( 'Requires HPOS (High-Performance Order Storage).', 'slash-connections-promo-scheduler' ); ?></li>
			</ul>
		</section>
		<div class="promosched-actions"><button type="submit" class="promosched-btn promosched-btn-primary"><?php esc_html_e( 'Save settings', 'slash-connections-promo-scheduler' ); ?></button></div>
	</form>

	<section class="promosched-card promosched-pad promosched-help-card" aria-labelledby="promosched-help-title">
		<div class="promosched-help-head">
			<h2 id="promosched-help-title"><?php esc_html_e( 'Help and custom work', 'slash-connections-promo-scheduler' ); ?></h2>
			<span class="promosched-muted promosched-small"><?php esc_html_e( 'Promo Scheduler is built and maintained by Slash Connections.', 'slash-connections-promo-scheduler' ); ?></span>
		</div>
		<div class="promosched-help-grid">
			<div>
				<strong><?php esc_html_e( 'Custom integrations', 'slash-connections-promo-scheduler' ); ?></strong>
				<p class="promosched-muted promosched-small"><?php esc_html_e( 'Connect promotions to your ERP, POS, marketplace or marketing tools, or adapt the plugin to how your store works.', 'slash-connections-promo-scheduler' ); ?></p>
				<a class="promosched-btn promosched-btn-secondary promosched-btn-sm" href="<?php echo esc_url( PromoSched_Plugin::company_url( 'custom-work' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Hire us', 'slash-connections-promo-scheduler' ); ?></a>
			</div>
			<div>
				<strong><?php esc_html_e( 'Found a bug?', 'slash-connections-promo-scheduler' ); ?></strong>
				<p class="promosched-muted promosched-small"><?php echo esc_html( sprintf( /* translators: %s: plugin version */ __( 'Tell us what happened, the steps to reproduce it and your version (Promo Scheduler %s). We read every report.', 'slash-connections-promo-scheduler' ), PROMOSCHED_VERSION ) ); ?></p>
				<?php if ( PromoSched_Plugin::is_pro() ) : ?>
					<a class="promosched-btn promosched-btn-secondary promosched-btn-sm" href="<?php echo esc_url( PromoSched_Plugin::bug_report_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Report a bug', 'slash-connections-promo-scheduler' ); ?></a>
				<?php else : ?>
					<a class="promosched-btn promosched-btn-secondary promosched-btn-sm" href="https://wordpress.org/support/plugin/slash-connections-promo-scheduler/" target="_blank" rel="noopener"><?php esc_html_e( 'Open the support forum', 'slash-connections-promo-scheduler' ); ?></a>
					<a class="promosched-small" href="<?php echo esc_url( PromoSched_Plugin::bug_report_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'or chat with us directly', 'slash-connections-promo-scheduler' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</section>
</div>
