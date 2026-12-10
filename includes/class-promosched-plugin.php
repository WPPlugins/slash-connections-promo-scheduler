<?php
/**
 * Bootstrap: autoload + wiring of every component.
 *
 * @package PromoScheduler
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	function ( $class ) {
		if ( 0 !== strpos( $class, 'PromoSched_' ) ) {
			return;
		}
		$file = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		$dirs = array( PROMOSCHED_DIR . 'includes/', PROMOSCHED_DIR . 'includes/admin/' );
		foreach ( $dirs as $dir ) {
			if ( file_exists( $dir . $file ) ) {
				require_once $dir . $file;
				return;
			}
		}
	}
);

final class PromoSched_Plugin {

	private static ?PromoSched_Plugin $instance = null;

	public static function instance(): PromoSched_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'notice_missing_wc' ) );
			return;
		}


		PromoSched_Install::maybe_upgrade();

		PromoSched_Scheduler::init();
		PromoSched_Badge::init();
		PromoSched_Tracking::init();

		if ( is_admin() ) {
			PromoSched_Admin::init();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'promo', 'PromoSched_CLI' );
		}

		add_action( 'admin_notices', array( $this, 'notice_hpos' ) );
	}

	public function notice_missing_wc(): void {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Promo Scheduler requires WooCommerce to be active.', 'slash-connections-promo-scheduler' ) . '</p></div>';
	}

	/** Shown only on the Plugins screen and the plugin's own screens, never site-wide. */
	public function notice_hpos(): void {
		global $pagenow;
		if ( 'plugins.php' !== $pagenow && ! PromoSched_Admin::is_our_screen() ) {
			return;
		}
		if ( ! PromoSched_Install::hpos_enabled() && current_user_can( 'manage_woocommerce' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Promo Scheduler only works with High-Performance Order Storage (HPOS). Enable it under WooCommerce → Settings → Advanced → Features.', 'slash-connections-promo-scheduler' ) . '</p></div>';
		}
	}

	/**
	 * Pro = the analytics module ships with this copy. The Free build is
	 * produced by tools/build.sh, which removes those files entirely.
	 */
	public static function is_pro(): bool {
		static $pro = null;
		if ( null === $pro ) {
			/** True when an add-on (the Pro module) provides the analytics screens. */
			$pro = (bool) apply_filters( 'promosched_is_pro', false );
		}
		return $pro;
	}

	/** Where "Upgrade to Pro" sends people. Override with the promosched_upgrade_url filter. */
	public static function upgrade_url( string $source = 'menu' ): string {
		$url = apply_filters( 'promosched_upgrade_url', 'https://slashconnections.com/en/promo-scheduler' );
		return add_query_arg(
			array(
				'utm_source'   => 'plugin-free',
				'utm_medium'   => 'wp-admin',
				'utm_campaign' => $source,
			),
			$url
		);
	}

	/**
	 * Link to Slash Connections (custom work, support). Plain link with UTM tags; nothing is loaded from the site.
	 * Override with the promosched_company_url filter.
	 */
	public static function company_url( string $source = 'settings' ): string {
		$url = apply_filters( 'promosched_company_url', 'https://slashconnections.com/' );
		return add_query_arg(
			array(
				'utm_source'   => self::is_pro() ? 'plugin-pro' : 'plugin-free',
				'utm_medium'   => 'wp-admin',
				'utm_campaign' => $source,
			),
			$url
		);
	}

	/**
	 * Where "Report a bug" goes: Slash Connections' Crisp chat, opened directly on Crisp's hosted chat page.
	 * A plain link (nothing is loaded inside wp-admin). Override with the promosched_bug_report_url filter,
	 * e.g. 'https://slashconnections.com/#report-bug' once the site opens its widget on that anchor.
	 */
	public static function bug_report_url(): string {
		return (string) apply_filters( 'promosched_bug_report_url', 'https://go.crisp.chat/chat/embed/?website_id=3ccfc67e-4a27-4ff7-a73a-057416b2704c' );
	}

	/** Default options, merged with saved ones. */
	public static function settings(): array {
		$defaults = array(
			'batch_size'         => 100,
			'verify_hour'        => 3,
			'badge_color'        => '#d9482b',
			'badge_map_max'      => 5000,
			'delete_on_uninstall' => 0,
		);
		/** Add-ons register their own defaults here. */
		$defaults = (array) apply_filters( 'promosched_default_settings', $defaults );
		$saved    = get_option( 'promosched_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	public static function setting( string $key ) {
		$s = self::settings();
		return $s[ $key ] ?? null;
	}
}
