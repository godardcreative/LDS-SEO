<?php
/**
 * A short list of 301s, kept in one option.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Matches the request path against the list and redirects.
 */
class LDS_SEO_Redirects {

	const OPTION = 'lds_seo_redirects';
	const HITS   = 'lds_seo_redirect_hits';

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), -10 );
	}

	/**
	 * All redirects.
	 *
	 * @return array[] Each: from, to, code, match (exact|start|regex).
	 */
	public static function all() {
		$redirects = get_option( self::OPTION, array() );
		return is_array( $redirects ) ? array_values( $redirects ) : array();
	}

	/**
	 * Save the list.
	 *
	 * @param array $redirects Redirects.
	 */
	public static function save( array $redirects ) {
		$clean = array();
		foreach ( $redirects as $r ) {
			$from = self::normalize( (string) ( $r['from'] ?? '' ) );
			$to   = trim( (string) ( $r['to'] ?? '' ) );
			if ( '' === $from || '' === $to ) {
				continue;
			}
			$match = in_array( $r['match'] ?? 'exact', array( 'exact', 'start', 'regex' ), true ) ? $r['match'] : 'exact';
			if ( 'regex' === $match && false === @preg_match( '#' . str_replace( '#', '\#', $from ) . '#', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Testing a pattern.
				continue;
			}
			$code    = in_array( (int) ( $r['code'] ?? 301 ), array( 301, 302, 307, 308, 410, 451 ), true ) ? (int) $r['code'] : 301;
			$clean[] = array(
				'from'  => $from,
				'to'    => 0 === strpos( $to, '/' ) ? $to : esc_url_raw( $to ),
				'code'  => $code,
				'match' => $match,
			);
		}
		update_option( self::OPTION, $clean, true );
	}

	/**
	 * Path without slashes at either end or a query string.
	 *
	 * @param string $path Path or URL.
	 * @return string
	 */
	public static function normalize( $path ) {
		$path = trim( $path );
		if ( preg_match( '#^https?://#i', $path ) ) {
			$path = (string) wp_parse_url( $path, PHP_URL_PATH );
		}
		$path = strtok( $path, '?' );
		return trim( rawurldecode( (string) $path ), '/' );
	}

	/**
	 * Redirect when the request matches.
	 */
	public function maybe_redirect() {
		$redirects = self::all();
		if ( ! $redirects ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared, never stored or printed.
		$path = self::normalize( (string) $uri );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home ) ) {
			$path = ltrim( substr( $path, strlen( $home ) ), '/' );
		}

		foreach ( $redirects as $i => $r ) {
			$to = $this->match( $r, $path );
			if ( null === $to ) {
				continue;
			}
			$this->count_hit( $i );
			if ( in_array( (int) $r['code'], array( 410, 451 ), true ) ) {
				status_header( (int) $r['code'] );
				nocache_headers();
				exit;
			}
			$to = 0 === strpos( $to, '/' ) ? home_url( $to ) : $to;
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Targets are set by an administrator and may be off-site.
			wp_redirect( $to, (int) $r['code'], 'LDS SEO' );
			exit;
		}
	}

	/**
	 * Target URL when a redirect matches the path, null otherwise.
	 *
	 * @param array  $r    Redirect.
	 * @param string $path Request path.
	 * @return string|null
	 */
	private function match( array $r, $path ) {
		$from = (string) $r['from'];
		switch ( $r['match'] ) {
			case 'start':
				return ( '' !== $from && 0 === strpos( $path, $from ) ) ? $r['to'] : null;
			case 'regex':
				$pattern = '#' . str_replace( '#', '\#', $from ) . '#i';
				if ( @preg_match( $pattern, $path, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bad patterns are rejected on save; belt and braces.
					// "$1" in the target fills from the match.
					return false !== strpos( $r['to'], '$' ) ? (string) preg_replace( $pattern, $r['to'], $m[0] ) : $r['to'];
				}
				return null;
			default:
				return 0 === strcasecmp( $from, $path ) ? $r['to'] : null;
		}
	}

	/**
	 * Count a hit, cheaply: one small non-autoloaded option.
	 *
	 * @param int $i Index.
	 */
	private function count_hit( $i ) {
		$hits         = get_option( self::HITS, array() );
		$hits         = is_array( $hits ) ? $hits : array();
		$key          = md5( wp_json_encode( self::all()[ $i ] ) );
		$hits[ $key ] = ( $hits[ $key ] ?? 0 ) + 1;
		update_option( self::HITS, $hits, false );
	}

	/**
	 * Hits for one redirect.
	 *
	 * @param array $r Redirect.
	 * @return int
	 */
	public static function hits( array $r ) {
		$hits = get_option( self::HITS, array() );
		return (int) ( $hits[ md5( wp_json_encode( $r ) ) ] ?? 0 );
	}
}
