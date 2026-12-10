<?php
/**
 * View: campaign editor.
 *
 * Data: object $c
 * Data: string $notice
 *
 * @var array $args View data, see PromoSched_Admin::render_file().
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are local to PromoSched_Admin::render_file(), which includes this view.

$c      = $args['c'];
$notice = $args['notice'];

$tz       = wp_timezone_string();
$offset   = ( new DateTime( 'now', wp_timezone() ) )->format( 'P' );
$tag_base = home_url( '/product-tag/' );
$back     = PromoSched_Admin::url( 'promosched-campaigns' );
?>
<div class="wrap promosched-wrap promosched-editor" data-campaign="<?php echo (int) $c->id; ?>" data-status="<?php echo esc_attr( $c->status ); ?>">
	<?php echo PromoSched_Admin::notice_html( $notice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="promosched-form">
		<input type="hidden" name="action" value="promosched_save_campaign">
		<input type="hidden" name="campaign_id" value="<?php echo (int) $c->id; ?>">
		<input type="hidden" name="promosched_do" id="promosched-do" value="save">
		<input type="hidden" name="categories_json" id="promosched-categories-json" value="<?php echo esc_attr( wp_json_encode( $c->rules['categories'] ) ); ?>">
		<?php wp_nonce_field( 'promosched_save_campaign' ); ?>

		<header class="promosched-editor-head">
			<div class="promosched-editor-head-left">
				<a class="promosched-icon-btn" href="<?php echo esc_url( $back ); ?>" aria-label="<?php esc_attr_e( 'Back to promotions', 'slash-connections-promo-scheduler' ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></a>
				<div>
					<span class="promosched-crumb"><?php esc_html_e( 'Promotions / Edit', 'slash-connections-promo-scheduler' ); ?></span>
					<h1 id="promosched-head-name"><?php echo esc_html( $c->name ); ?></h1>
				</div>
				<span class="promosched-status promosched-status-<?php echo esc_attr( $c->status ); ?>" id="promosched-head-status"><span class="promosched-dot"></span><?php echo esc_html( PromoSched_Campaigns::status_label( $c->status ) ); ?></span>
			</div>
			<div class="promosched-actions">
				<button type="submit" class="promosched-btn promosched-btn-secondary" data-do="save"><?php echo 'active' === $c->status ? esc_html__( 'Save without applying', 'slash-connections-promo-scheduler' ) : esc_html__( 'Save', 'slash-connections-promo-scheduler' ); ?></button>
				<button type="submit" class="promosched-btn promosched-btn-primary" data-do="reprocess"><?php echo 'active' === $c->status ? esc_html__( 'Save and reprocess', 'slash-connections-promo-scheduler' ) : esc_html__( 'Save and schedule', 'slash-connections-promo-scheduler' ); ?></button>
			</div>
		</header>

		<div class="promosched-editor-grid">
			<div class="promosched-editor-main">

				<section class="promosched-card promosched-pad">
					<h2><?php esc_html_e( 'General', 'slash-connections-promo-scheduler' ); ?></h2>
					<div class="promosched-fields promosched-fields-3">
						<div class="promosched-field promosched-span-3">
							<label for="promosched-name"><?php esc_html_e( 'Promotion name', 'slash-connections-promo-scheduler' ); ?></label>
							<input id="promosched-name" name="name" type="text" required value="<?php echo esc_attr( $c->name ); ?>">
						</div>
						<div class="promosched-field">
							<label for="promosched-starts"><?php esc_html_e( 'Start', 'slash-connections-promo-scheduler' ); ?></label>
							<input id="promosched-starts" name="starts_at" type="datetime-local" value="<?php echo esc_attr( PromoSched_Campaigns::utc_to_local( $c->starts_at ) ); ?>">
						</div>
						<div class="promosched-field">
							<label for="promosched-ends"><?php esc_html_e( 'End', 'slash-connections-promo-scheduler' ); ?></label>
							<input id="promosched-ends" name="ends_at" type="datetime-local" value="<?php echo esc_attr( PromoSched_Campaigns::utc_to_local( $c->ends_at ) ); ?>">
						</div>
						<div class="promosched-field">
							<label for="promosched-tz"><?php esc_html_e( 'Store time zone', 'slash-connections-promo-scheduler' ); ?></label>
							<input id="promosched-tz" type="text" readonly value="<?php echo esc_attr( sprintf( /* translators: 1 timezone, 2 offset */ __( '%1$s (UTC%2$s)', 'slash-connections-promo-scheduler' ), $tz, $offset ) ); ?>">
						</div>
					</div>
				</section>

				<div class="promosched-two">
					<section class="promosched-card promosched-pad">
						<div class="promosched-card-head">
							<h2><?php esc_html_e( 'Product badge', 'slash-connections-promo-scheduler' ); ?></h2>
							<label class="promosched-check"><input type="checkbox" name="badge_enabled" value="1" <?php checked( $c->badge_enabled ); ?>><?php esc_html_e( 'Show', 'slash-connections-promo-scheduler' ); ?></label>
						</div>
						<div class="promosched-fields promosched-fields-badge">
							<div class="promosched-field">
								<label for="promosched-badge-text"><?php esc_html_e( 'Text', 'slash-connections-promo-scheduler' ); ?></label>
								<input id="promosched-badge-text" name="badge_text" type="text" maxlength="60" value="<?php echo esc_attr( $c->badge_text ); ?>" placeholder="-15%">
							</div>
							<div class="promosched-field">
								<label for="promosched-badge-color"><?php esc_html_e( 'Color', 'slash-connections-promo-scheduler' ); ?></label>
								<div class="promosched-color">
									<input type="color" id="promosched-badge-color-picker" value="<?php echo esc_attr( $c->badge_color ); ?>" aria-label="<?php esc_attr_e( 'Color picker', 'slash-connections-promo-scheduler' ); ?>">
									<input id="promosched-badge-color" name="badge_color" type="text" class="promosched-mono" value="<?php echo esc_attr( $c->badge_color ); ?>" pattern="#?[0-9a-fA-F]{6}">
								</div>
							</div>
						</div>
						<div class="promosched-preview">
							<div class="promosched-preview-thumb"><span class="promosched-badge-pill" id="promosched-badge-preview" style="background:<?php echo esc_attr( $c->badge_color ); ?>"><?php echo esc_html( $c->badge_text ?: '-15%' ); ?></span></div>
							<div>
								<strong><?php esc_html_e( 'Preview', 'slash-connections-promo-scheduler' ); ?></strong>
								<span class="promosched-muted"><?php echo wp_kses_post( __( 'Replaces the native "Sale!" flash via <code>woocommerce_sale_flash</code>. No extra queries per product.', 'slash-connections-promo-scheduler' ) ); ?></span>
							</div>
						</div>
					</section>

					<section class="promosched-card promosched-pad">
						<div class="promosched-card-head">
							<h2><?php esc_html_e( 'Product tag', 'slash-connections-promo-scheduler' ); ?></h2>
							<label class="promosched-check"><input type="checkbox" name="tag_enabled" value="1" <?php checked( $c->tag_enabled ); ?>><?php esc_html_e( 'Assign', 'slash-connections-promo-scheduler' ); ?></label>
						</div>
						<div class="promosched-field">
							<label for="promosched-tag"><?php esc_html_e( 'Tag (created if it does not exist)', 'slash-connections-promo-scheduler' ); ?></label>
							<div class="promosched-input-suffix">
								<input id="promosched-tag" name="tag_slug" type="text" class="promosched-mono" value="<?php echo esc_attr( $c->tag_slug ); ?>" placeholder="liquidacion">
								<span class="promosched-muted promosched-small" id="promosched-tag-path"><?php echo esc_html( str_replace( home_url(), '', $tag_base ) . ( $c->tag_slug ?: '…' ) ); ?></span>
							</div>
						</div>
						<ul class="promosched-checklist">
							<li><?php esc_html_e( 'On start: the tag is added to every product in batches.', 'slash-connections-promo-scheduler' ); ?></li>
							<li><?php esc_html_e( 'On end: the tag is removed and the original price restored.', 'slash-connections-promo-scheduler' ); ?></li>
							<li><?php esc_html_e( 'If the product already had the tag, it is kept.', 'slash-connections-promo-scheduler' ); ?></li>
						</ul>
					</section>
				</div>

				<section class="promosched-card promosched-items-card" id="promosched-items">
					<div class="promosched-items-head">
						<div>
							<h2><?php esc_html_e( 'Products on promotion', 'slash-connections-promo-scheduler' ); ?></h2>
							<span class="promosched-muted" id="promosched-items-summary"></span>
						</div>
						<div class="promosched-actions">
							<button type="button" class="promosched-btn promosched-btn-secondary promosched-btn-sm" id="promosched-add-category"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4zM4 10h16M10 4v16"/></svg><?php esc_html_e( 'Add category', 'slash-connections-promo-scheduler' ); ?></button>
							<?php
							/**
							 * Extra product actions next to "Add category" (Pro adds "Import CSV").
							 *
							 * @param object $c Promotion being edited.
							 */
							do_action( 'promosched_editor_product_actions', $c );
							?>
							<button type="button" class="promosched-btn promosched-btn-dark promosched-btn-sm" id="promosched-search-btn"><?php esc_html_e( 'Find product', 'slash-connections-promo-scheduler' ); ?></button>
						</div>
					</div>

					<div class="promosched-panel promosched-hidden" id="promosched-category-panel">
						<div class="promosched-panel-row">
							<input type="search" id="promosched-category-search" placeholder="<?php esc_attr_e( 'Search category…', 'slash-connections-promo-scheduler' ); ?>">
							<select id="promosched-category-select" size="6"></select>
						</div>
						<div class="promosched-panel-row promosched-panel-row-inline">
							<select id="promosched-category-type"><option value="percent"><?php esc_html_e( 'Percentage', 'slash-connections-promo-scheduler' ); ?></option><option value="fixed"><?php esc_html_e( 'Fixed amount', 'slash-connections-promo-scheduler' ); ?></option></select>
							<input type="number" step="0.01" min="0" id="promosched-category-value" placeholder="15" aria-label="<?php esc_attr_e( 'Value', 'slash-connections-promo-scheduler' ); ?>">
							<label class="promosched-check"><input type="checkbox" id="promosched-category-children" checked><?php esc_html_e( 'Include subcategories', 'slash-connections-promo-scheduler' ); ?></label>
							<span class="promosched-spacer"></span>
							<button type="button" class="promosched-btn promosched-btn-secondary promosched-btn-sm" data-close-panel><?php esc_html_e( 'Cancel', 'slash-connections-promo-scheduler' ); ?></button>
							<button type="button" class="promosched-btn promosched-btn-primary promosched-btn-sm" id="promosched-category-add"><?php esc_html_e( 'Add category', 'slash-connections-promo-scheduler' ); ?></button>
						</div>
						<p class="promosched-muted promosched-small"><?php esc_html_e( 'Categories are stored as rules: on save they expand to products with batched SQL. Products added to the category later are included on start or reprocess.', 'slash-connections-promo-scheduler' ); ?></p>
					</div>

					<div class="promosched-panel promosched-hidden" id="promosched-search-panel">
						<div class="promosched-panel-row promosched-panel-row-inline">
							<input type="search" id="promosched-product-search" placeholder="<?php esc_attr_e( 'Name or SKU…', 'slash-connections-promo-scheduler' ); ?>" autocomplete="off">
							<select id="promosched-search-type"><option value="percent"><?php esc_html_e( 'Percentage', 'slash-connections-promo-scheduler' ); ?></option><option value="fixed"><?php esc_html_e( 'Fixed amount', 'slash-connections-promo-scheduler' ); ?></option></select>
							<input type="number" step="0.01" min="0" id="promosched-search-value" placeholder="15" aria-label="<?php esc_attr_e( 'Value', 'slash-connections-promo-scheduler' ); ?>">
							<button type="button" class="promosched-btn promosched-btn-secondary promosched-btn-sm" data-close-panel><?php esc_html_e( 'Close', 'slash-connections-promo-scheduler' ); ?></button>
						</div>
						<ul class="promosched-search-results" id="promosched-search-results"></ul>
					</div>

					<div class="promosched-chips" id="promosched-chips"></div>

					<div class="promosched-table-scroll">
						<div class="promosched-grid promosched-grid-items promosched-grid-head">
							<span><?php esc_html_e( 'Product', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Price', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Type', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Value', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Promo price', 'slash-connections-promo-scheduler' ); ?></span><span><?php esc_html_e( 'Status', 'slash-connections-promo-scheduler' ); ?></span><span></span>
						</div>
						<div id="promosched-items-body"></div>
					</div>

					<div class="promosched-items-foot">
						<div class="promosched-items-foot-left">
							<input type="search" id="promosched-items-search" placeholder="<?php esc_attr_e( 'Filter by name or SKU…', 'slash-connections-promo-scheduler' ); ?>">
							<span class="promosched-muted promosched-small" id="promosched-items-showing"></span>
						</div>
						<div class="promosched-pager">
							<button type="button" class="promosched-btn promosched-btn-secondary promosched-btn-sm" id="promosched-prev"><?php esc_html_e( 'Previous', 'slash-connections-promo-scheduler' ); ?></button>
							<button type="button" class="promosched-btn promosched-btn-secondary promosched-btn-sm" id="promosched-next"><?php esc_html_e( 'Next', 'slash-connections-promo-scheduler' ); ?></button>
						</div>
					</div>
				</section>
			</div>

			<aside class="promosched-editor-side">
				<section class="promosched-card promosched-card-dark promosched-pad" id="promosched-processing">
					<div class="promosched-card-head">
						<h2><?php esc_html_e( 'Processing', 'slash-connections-promo-scheduler' ); ?></h2>
						<span class="promosched-health promosched-small" id="promosched-proc-health"><span class="promosched-dot"></span><span></span></span>
					</div>
					<dl class="promosched-dl">
						<div><dt><?php esc_html_e( 'Last run', 'slash-connections-promo-scheduler' ); ?></dt><dd id="promosched-proc-last">—</dd></div>
						<div><dt><?php esc_html_e( 'Batches applied', 'slash-connections-promo-scheduler' ); ?></dt><dd class="promosched-mono" id="promosched-proc-batches">—</dd></div>
						<div><dt><?php esc_html_e( 'Batch size', 'slash-connections-promo-scheduler' ); ?></dt><dd class="promosched-mono" id="promosched-proc-size">—</dd></div>
						<div><dt><?php esc_html_e( 'Pending in queue', 'slash-connections-promo-scheduler' ); ?></dt><dd class="promosched-mono" id="promosched-proc-queue">—</dd></div>
						<div><dt><?php esc_html_e( 'Failed', 'slash-connections-promo-scheduler' ); ?></dt><dd class="promosched-mono" id="promosched-proc-failed">—</dd></div>
						<div><dt><?php esc_html_e( 'Drifted prices', 'slash-connections-promo-scheduler' ); ?></dt><dd class="promosched-mono" id="promosched-proc-drift">—</dd></div>
					</dl>
					<div class="promosched-progress"><div id="promosched-proc-bar"></div></div>
					<button type="button" class="promosched-btn promosched-btn-outline" id="promosched-reprocess"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/></svg><?php esc_html_e( 'Reprocess now', 'slash-connections-promo-scheduler' ); ?></button>
					<p class="promosched-small promosched-dim"><?php esc_html_e( 'Recomputes only the difference: applies to new products, reverts removed ones and updates changed values. Unchanged products are left alone.', 'slash-connections-promo-scheduler' ); ?></p>
					<p class="promosched-small promosched-dim" id="promosched-proc-msg" role="status"></p>
				</section>

				<section class="promosched-card promosched-pad">
					<h2><?php esc_html_e( 'Scheduled tasks', 'slash-connections-promo-scheduler' ); ?></h2>
					<ul class="promosched-tasks" id="promosched-tasks"></ul>
				</section>

				<?php
				/**
				 * Extra cards at the bottom of the editor sidebar (Pro adds the CSV import card).
				 *
				 * @param object $c Promotion being edited.
				 */
				do_action( 'promosched_editor_sidebar', $c );
				?>
			</aside>
		</div>
	</form>
</div>
