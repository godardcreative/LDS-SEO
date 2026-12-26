<?php
/**
 * Small site behaviors Rank Math handled: attachment, author and date
 * archive redirects, external links in a new tab, the RSS footer, and
 * empty image alt text filled from the Media Library.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Content and archive behaviors.
 */
class LDS_SEO_Content {

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'template_redirect', array( $this, 'archive_redirects' ), 0 );
		if ( lds_seo()->get( 'external_new_tab' ) ) {
			add_filter( 'the_content', array( $this, 'external_links' ), 999 );
		}
		if ( lds_seo()->get( 'fill_alt' ) ) {
			add_action( 'template_redirect', array( $this, 'start_alt_buffer' ), 1 );
		}
		if ( '' !== trim( (string) lds_seo()->get( 'rss_footer' ) ) ) {
			add_filter( 'the_content_feed', array( $this, 'rss_footer' ) );
			add_filter( 'the_excerpt_rss', array( $this, 'rss_footer' ) );
		}
	}

	/**
	 * Send attachment pages to their post, and turned-off archives home.
	 */
	public function archive_redirects() {
		$s = lds_seo()->settings();

		if ( ! empty( $s['attachment_redirect'] ) && is_attachment() ) {
			$parent = (int) get_post_field( 'post_parent', get_queried_object_id() );
			$to     = $parent && 'publish' === get_post_status( $parent ) ? get_permalink( $parent ) : home_url( '/' );
			wp_safe_redirect( $to, 301, 'LDS SEO' );
			exit;
		}
		if ( ( ! empty( $s['disable_author'] ) && is_author() ) || ( ! empty( $s['disable_date'] ) && is_date() ) ) {
			wp_safe_redirect( home_url( '/' ), 301, 'LDS SEO' );
			exit;
		}
	}

	/**
	 * Open links to other sites in a new tab.
	 *
	 * @param string $content HTML.
	 * @return string
	 */
	public function external_links( $content ) {
		if ( false === strpos( $content, '<a ' ) || is_feed() ) {
			return $content;
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return preg_replace_callback(
			'/<a\s[^>]*>/i',
			function ( $m ) use ( $host ) {
				$tag = $m[0];
				if ( ! preg_match( '/href=["\'](https?:\/\/[^"\']+)["\']/i', $tag, $h ) ) {
					return $tag;
				}
				$link_host = wp_parse_url( $h[1], PHP_URL_HOST );
				if ( ! $link_host || 0 === strcasecmp( $link_host, $host ) || false !== stripos( $tag, 'target=' ) ) {
					return $tag;
				}
				$tag = preg_replace( '/^<a\s/i', '<a target="_blank" ', $tag );
				if ( preg_match( '/rel=["\']([^"\']*)["\']/i', $tag, $r ) ) {
					$rel = array_unique( array_merge( preg_split( '/\s+/', trim( $r[1] ) ), array( 'noopener' ) ) );
					return str_replace( $r[0], 'rel="' . esc_attr( trim( implode( ' ', $rel ) ) ) . '"', $tag );
				}
				return preg_replace( '/>$/', ' rel="noopener">', $tag );
			},
			$content
		);
	}

	/**
	 * Buffer front-end pages so images with empty alt text get the Media Library's.
	 * Page builders such as Divi print the alt saved in each module, which is
	 * often blank even when the image has alt text in the Media Library.
	 */
	public function start_alt_buffer() {
		if ( is_admin() || is_feed() || is_robots() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_customize_preview() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, to stay out of the Divi builder.
		if ( isset( $_GET['et_fb'] ) || isset( $_GET['et_pb_preview'] ) ) {
			return;
		}
		ob_start( array( $this, 'fill_alt' ) );
	}

	/**
	 * Give every <img> with a missing or empty alt the alt text of its attachment.
	 * Images whose attachment has no alt text are left as they are.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function fill_alt( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<img' ) ) {
			return $html;
		}
		if ( ! preg_match_all( '/<img\b[^>]*>/i', $html, $m ) ) {
			return $html;
		}

		$tags = array();
		foreach ( array_unique( $m[0] ) as $tag ) {
			if ( preg_match( '/\salt\s*=\s*(?:"\s*[^"\s][^"]*"|\'\s*[^\'\s][^\']*\')/i', $tag ) ) {
				continue; // Already has alt text.
			}
			$tags[] = $tag;
		}
		if ( ! $tags ) {
			return $html;
		}

		$alts = $this->alts_for( $tags );
		if ( ! $alts ) {
			return $html;
		}

		$swap = array();
		foreach ( $tags as $tag ) {
			if ( empty( $alts[ $tag ] ) ) {
				continue;
			}
			$alt = 'alt="' . esc_attr( $alts[ $tag ] ) . '"';
			if ( preg_match( '/\salt\s*=\s*(["\'])\s*\1/i', $tag ) ) {
				$new = preg_replace( '/(\s)alt\s*=\s*(["\'])\s*\2/i', '$1' . str_replace( '$', '\$', $alt ), $tag, 1 );
			} elseif ( preg_match( '/\salt(?=[\s>\/])/i', $tag ) ) {
				$new = preg_replace( '/(\s)alt(?=[\s>\/])/i', '$1' . str_replace( '$', '\$', $alt ), $tag, 1 );
			} else {
				$new = preg_replace( '/^<img\b/i', '<img ' . str_replace( '$', '\$', $alt ), $tag, 1 );
			}
			$swap[ $tag ] = $new;
		}
		return $swap ? strtr( $html, $swap ) : $html;
	}

	/**
	 * Alt text for each tag, from its attachment.
	 *
	 * @param string[] $tags <img> tags.
	 * @return array Tag => alt text.
	 */
	private function alts_for( array $tags ) {
		global $wpdb;

		$uploads = wp_get_upload_dir();
		$base    = preg_replace( '#^https?:#i', '', trailingslashit( $uploads['baseurl'] ) );
		$tag_id  = array();
		$tag_rel = array();
		$rels    = array();

		foreach ( $tags as $tag ) {
			if ( preg_match( '/\bwp-image-(\d+)\b/', $tag, $c ) || preg_match( '/\sdata-(?:attachment-)?id\s*=\s*["\'](\d+)["\']/i', $tag, $c ) ) {
				$tag_id[ $tag ] = (int) $c[1];
				continue;
			}
			if ( ! preg_match( '/\s(?:data-src|src)\s*=\s*["\']([^"\']+)["\']/i', $tag, $s ) ) {
				continue;
			}
			$url = preg_replace( '#^https?:#i', '', html_entity_decode( $s[1], ENT_QUOTES ) );
			$url = strtok( $url, '?#' );
			if ( 0 !== strpos( $url, $base ) ) {
				continue;
			}
			$rel  = substr( $url, strlen( $base ) );
			$full = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $rel );
			$orig = preg_replace( '/-scaled(?=\.[a-z0-9]+$)/i', '', $full );
			$scal = preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $orig );

			$tag_rel[ $tag ] = array_unique( array( $rel, $full, $orig, $scal ) );
			foreach ( $tag_rel[ $tag ] as $r ) {
				$rels[ $r ] = true;
			}
		}

		$by_file = array();
		if ( $rels ) {
			$files        = array_keys( $rels );
			$placeholders = implode( ',', array_fill( 0, count( $files ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One lookup per page; placeholders built above.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ($placeholders)", $files ) );
			foreach ( (array) $rows as $row ) {
				$by_file[ $row->meta_value ] = (int) $row->post_id;
			}
		}
		foreach ( $tag_rel as $tag => $candidates ) {
			foreach ( $candidates as $r ) {
				if ( isset( $by_file[ $r ] ) ) {
					$tag_id[ $tag ] = $by_file[ $r ];
					break;
				}
			}
		}
		if ( ! $tag_id ) {
			return array();
		}

		update_meta_cache( 'post', array_unique( array_values( $tag_id ) ) );
		$out = array();
		foreach ( $tag_id as $tag => $id ) {
			$alt = trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );
			if ( '' !== $alt ) {
				$out[ $tag ] = $alt;
			}
		}
		return $out;
	}

	/**
	 * Credit line under each feed item, so scraped copies link home.
	 *
	 * @param string $content Feed content.
	 * @return string
	 */
	public function rss_footer( $content ) {
		if ( ! is_feed() ) {
			return $content;
		}
		$text = (string) lds_seo()->get( 'rss_footer' );
		$text = str_replace(
			array( '%POSTLINK%', '%BLOGLINK%' ),
			array(
				'<a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a>',
				'<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>',
			),
			esc_html( $text )
		);
		return $content . '<p>' . wp_kses_post( $text ) . '</p>';
	}
}
