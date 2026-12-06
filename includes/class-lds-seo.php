<?php
/**
 * Orchestrator.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Loads the pieces and holds the settings.
 */
final class LDS_SEO {

	const OPTION = 'lds_seo_settings';

	/**
	 * Singleton.
	 *
	 * @var LDS_SEO|null
	 */
	private static $instance = null;

	/**
	 * Merged settings.
	 *
	 * @var array|null
	 */
	private $settings = null;

	/**
	 * Get the instance, booting on first call.
	 *
	 * @return LDS_SEO
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Wire everything.
	 */
	private function boot() {
		$this->log_own_errors();

		foreach ( array( 'settings', 'vars', 'context', 'head', 'schema', 'sitemap', 'redirects', 'content' ) as $part ) {
			require_once LDS_SEO_PATH . "includes/class-lds-seo-{$part}.php";
		}

		load_plugin_textdomain( 'lds-seo', false, dirname( plugin_basename( LDS_SEO_FILE ) ) . '/languages' );

		// One owner at a time. While Rank Math is active, LDS SEO stays in
		// standby: settings and the importer work, nothing prints on the site.
		if ( ! self::rank_math_active() ) {
			( new LDS_SEO_Head() )->hooks();
			( new LDS_SEO_Sitemap() )->hooks();
			( new LDS_SEO_Redirects() )->hooks();
			( new LDS_SEO_Content() )->hooks();
		}

		if ( is_admin() ) {
			foreach ( array( 'admin', 'metabox', 'term-fields', 'importer' ) as $part ) {
				require_once LDS_SEO_PATH . "admin/class-lds-seo-{$part}.php";
			}
			( new LDS_SEO_Admin() )->hooks();
			( new LDS_SEO_Metabox() )->hooks();
			( new LDS_SEO_Term_Fields() )->hooks();
		}
	}

	/**
	 * True when Rank Math is running.
	 *
	 * @return bool
	 */
	public static function rank_math_active() {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	/**
	 * All settings, defaults filled in.
	 *
	 * @return array
	 */
	public function settings() {
		if ( null === $this->settings ) {
			$saved          = get_option( self::OPTION, array() );
			$this->settings = LDS_SEO_Settings::merge( is_array( $saved ) ? $saved : array() );
		}
		return $this->settings;
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	public function get( $key, $fallback = '' ) {
		$s = $this->settings();
		return array_key_exists( $key, $s ) ? $s[ $key ] : $fallback;
	}

	/**
	 * Drop the cached settings after a save.
	 */
	public function flush_settings() {
		$this->settings = null;
	}

	/**
	 * Activation: register the sitemap rules, then flush.
	 */
	public static function activate() {
		require_once LDS_SEO_PATH . 'includes/class-lds-seo-sitemap.php';
		LDS_SEO_Sitemap::add_rules();
		flush_rewrite_rules( false );
	}

	/**
	 * Deactivation: let WordPress forget the sitemap rules.
	 */
	public static function deactivate() {
		flush_rewrite_rules( false );
	}

	/**
	 * Log PHP issues from this plugin's own files to logs/, never to the screen.
	 */
	private function log_own_errors() {
		$previous = null;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Scoped to this plugin's files; everything else goes to the handler that was there before.
		$previous = set_error_handler(
			function ( $errno, $errstr, $errfile, $errline ) use ( &$previous ) {
				if ( 0 !== strpos( (string) $errfile, LDS_SEO_PATH ) ) {
					return $previous ? call_user_func( $previous, $errno, $errstr, $errfile, $errline ) : false;
				}
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( "[%s] %s:%d %s\n", gmdate( 'Y-m-d H:i:s' ), $errfile, $errline, $errstr ), 3, LDS_SEO_PATH . 'logs/php-issues.log' );
				return true;
			}
		);
	}
}
