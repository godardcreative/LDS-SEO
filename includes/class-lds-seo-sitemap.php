<?php
/**
 * XML sitemaps at the same addresses Rank Math used, so Search Console keeps
 * reading the sitemap it already knows: /sitemap_index.xml and /{type}-sitemap.xml.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Sitemap index and one sitemap per post type.
 */
class LDS_SEO_Sitemap {

	const PER_PAGE  = 200;
	const CACHE_KEY = 'lds_seo_sitemap_';

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'init', array( __CLASS__, 'add_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'parse_request', array( $this, 'serve' ), 1 );
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 20, 2 );
		add_action( 'save_post', array( $this, 'flush_cache' ) );
		add_action( 'deleted_post', array( $this, 'flush_cache' ) );
		add_action( 'update_option_' . LDS_SEO::OPTION, array( $this, 'flush_cache' ) );
	}

	/**
	 * Rewrite rules.
	 */
	public static function add_rules() {
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?lds_seo_sitemap=index', 'top' );
		add_rewrite_rule( '^([a-z0-9_\-]+)-sitemap([0-9]*)\.xml$', 'index.php?lds_seo_sitemap=$matches[1]&lds_seo_sitemap_n=$matches[2]', 'top' );
	}

	/**
	 * Register query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public function query_vars( $vars ) {
		$vars[] = 'lds_seo_sitemap';
		$vars[] = 'lds_seo_sitemap_n';
		return $vars;
	}

	/**
	 * Post types included.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array();
		foreach ( (array) lds_seo()->get( 'sitemap_pt', array() ) as $type => $on ) {
			if ( $on && post_type_exists( $type ) && empty( lds_seo()->get( 'noindex_pt' )[ $type ] ) ) {
				$types[] = $type;
			}
		}
		return $types;
	}

	/**
	 * Serve a sitemap, or send old sitemap addresses to the index.
	 *
	 * Reads the path itself as well as the rewrite rule, so a stale rule
	 * cache (left by another SEO plugin, or held by the host's object cache)
	 * can't turn the sitemap into a 404.
	 *
	 * @param WP $wp Request.
	 */
	public function serve( $wp ) {
		// No sitemap while Settings > Reading discourages search engines.
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			return;
		}
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		if ( in_array( $path, array( 'wp-sitemap.xml', 'sitemap.xml' ), true ) ) {
			wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301, 'LDS SEO' );
			exit;
		}

		$which = isset( $wp->query_vars['lds_seo_sitemap'] ) ? (string) $wp->query_vars['lds_seo_sitemap'] : '';
		$n     = isset( $wp->query_vars['lds_seo_sitemap_n'] ) ? (int) $wp->query_vars['lds_seo_sitemap_n'] : 0;
		if ( 'sitemap_index.xml' === $path ) {
			$which = 'index';
		} elseif ( preg_match( '/^([a-z0-9_\-]+)-sitemap([0-9]*)\.xml$/', $path, $m ) ) {
			$which = $m[1];
			$n     = (int) $m[2];
		}
		if ( '' === $which ) {
			return;
		}
		$n = max( 1, $n );

		if ( 'index' === $which ) {
			$xml = $this->index();
		} elseif ( in_array( $which, self::post_types(), true ) ) {
			$xml = $this->type_sitemap( $which, $n );
		} else {
			$xml = '';
		}

		if ( '' === $xml ) {
			return; // Not one of ours; WordPress carries on and 404s normally.
		}

		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_xml below.
		exit;
	}

	/**
	 * The index.
	 *
	 * @return string
	 */
	private function index() {
		$cached = get_transient( self::CACHE_KEY . 'index' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( self::post_types() as $type ) {
			$ids = $this->ids( $type );
			if ( ! $ids ) {
				continue;
			}
			$pages = (int) ceil( count( $ids ) / self::PER_PAGE );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$chunk   = array_slice( $ids, ( $i - 1 ) * self::PER_PAGE, self::PER_PAGE );
				$lastmod = $this->latest( $chunk );
				$out    .= "\t<sitemap>\n\t\t<loc>" . esc_xml( home_url( '/' . $type . '-sitemap' . ( $i > 1 ? $i : '' ) . '.xml' ) ) . "</loc>\n";
				$out    .= $lastmod ? "\t\t<lastmod>" . esc_xml( $lastmod ) . "</lastmod>\n" : '';
				$out    .= "\t</sitemap>\n";
			}
		}
		$out .= '</sitemapindex>';
		set_transient( self::CACHE_KEY . 'index', $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * One post type's sitemap.
	 *
	 * @param string $type Post type.
	 * @param int    $n    Page number.
	 * @return string
	 */
	private function type_sitemap( $type, $n ) {
		$key    = self::CACHE_KEY . md5( $type . '|' . $n );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$ids = array_slice( $this->ids( $type ), ( $n - 1 ) * self::PER_PAGE, self::PER_PAGE );
		if ( ! $ids ) {
			return '';
		}
		$images = ! empty( lds_seo()->get( 'sitemap_images' ) );
		$out    = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . ">\n";

		$front = (int) get_option( 'page_on_front' );
		if ( 'page' === $type && 1 === $n && 'posts' === get_option( 'show_on_front' ) ) {
			$out .= "\t<url>\n\t\t<loc>" . esc_xml( home_url( '/' ) ) . "</loc>\n\t</url>\n";
		}

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$meta = LDS_SEO_Context::post_meta( $id );
			$loc  = '' !== $meta['canonical'] ? $meta['canonical'] : ( $front === $id ? home_url( '/' ) : get_permalink( $post ) );
			$out .= "\t<url>\n\t\t<loc>" . esc_xml( $loc ) . "</loc>\n";
			$out .= "\t\t<lastmod>" . esc_xml( get_post_modified_time( 'c', true, $post ) ) . "</lastmod>\n";
			if ( $images ) {
				foreach ( $this->images( $post ) as $src ) {
					$out .= "\t\t<image:image>\n\t\t\t<image:loc>" . esc_xml( $src ) . "</image:loc>\n\t\t</image:image>\n";
				}
			}
			$out .= "\t</url>\n";
		}
		$out .= '</urlset>';
		set_transient( $key, $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Published, indexable IDs of one type, front page first.
	 *
	 * @param string $type Post type.
	 * @return int[]
	 */
	private function ids( $type ) {
		$ids   = get_posts(
			array(
				'post_type'              => $type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small sites, cached for an hour.
				'meta_query'             => array(
					array(
						'key'     => LDS_SEO_Context::META_NOINDEX,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$front = (int) get_option( 'page_on_front' );
		if ( 'page' === $type && $front && in_array( $front, $ids, true ) ) {
			$ids = array_merge( array( $front ), array_diff( $ids, array( $front ) ) );
		}
		return array_map( 'intval', $ids );
	}

	/**
	 * Newest modified date among IDs.
	 *
	 * @param int[] $ids IDs.
	 * @return string
	 */
	private function latest( array $ids ) {
		$latest = 0;
		foreach ( $ids as $id ) {
			$latest = max( $latest, (int) get_post_modified_time( 'U', true, $id ) );
		}
		return $latest ? gmdate( 'c', $latest ) : '';
	}

	/**
	 * Featured image plus images from this site's uploads in the content.
	 *
	 * @param WP_Post $post Post.
	 * @return string[]
	 */
	private function images( WP_Post $post ) {
		$found = array();
		$thumb = get_post_thumbnail_id( $post );
		if ( $thumb ) {
			$src = wp_get_attachment_image_url( $thumb, 'full' );
			if ( $src ) {
				$found[] = $src;
			}
		}
		$uploads = wp_get_upload_dir();
		$base    = preg_replace( '#^https?:#', '', $uploads['baseurl'] );
		if ( preg_match_all( '#(?:src|image|url)=["\']((?:https?:)?' . preg_quote( $base, '#' ) . '/[^"\'\s]+\.(?:jpe?g|png|gif|webp|avif))#i', $post->post_content, $m ) ) {
			foreach ( $m[1] as $src ) {
				$found[] = 0 === strpos( $src, '//' ) ? set_url_scheme( $src ) : $src;
			}
		}
		return array_slice( array_values( array_unique( $found ) ), 0, 100 );
	}

	/**
	 * Point robots.txt at the sitemap.
	 *
	 * @param string $output Robots text.
	 * @param bool   $is_public Site is public.
	 * @return string
	 */
	public function robots_txt( $output, $is_public ) {
		if ( ! $is_public ) {
			return $output;
		}
		$output = preg_replace( '/^Sitemap:.*$/mi', '', (string) $output );
		return rtrim( $output ) . "\n\nSitemap: " . home_url( '/sitemap_index.xml' ) . "\n";
	}

	/**
	 * Clear cached sitemaps.
	 */
	public function flush_cache() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_' . self::CACHE_KEY ) . '%', $wpdb->esc_like( '_transient_timeout_' . self::CACHE_KEY ) . '%' ) );
	}
}
