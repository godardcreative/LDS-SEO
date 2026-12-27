<?php
/**
 * Small site behaviors Rank Math handled: attachment, author and date
 * archive redirects, external links in a new tab, the RSS footer, empty
 * image alt text filled from the Media Library, and image sizes and lazy
 * loading for images page builders print without them.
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
		if ( lds_seo()->get( 'fill_alt' ) || lds_seo()->get( 'img_perf' ) || lds_seo()->get( 'allow_zoom' ) ) {
			add_action( 'template_redirect', array( $this, 'start_alt_buffer' ), 1 );
		}
		add_action( 'send_headers', array( $this, 'security_headers' ) );
		add_action( 'admin_init', array( $this, 'security_headers' ) );
		add_action( 'login_init', array( $this, 'security_headers' ) );
		if ( lds_seo()->get( 'hide_users' ) ) {
			add_filter( 'rest_request_before_callbacks', array( $this, 'hide_user_list' ), 10, 3 );
			add_filter( 'oembed_response_data', array( $this, 'hide_oembed_author' ) );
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
	 * Buffer front-end pages so images can be fixed as the page prints.
	 * Page builders such as Divi print the alt saved in each module, which is
	 * often blank even when the image has alt text in the Media Library, and
	 * print images outside the_content, so WordPress never adds their width,
	 * height or lazy loading.
	 */
	public function start_alt_buffer() {
		if ( is_admin() || is_feed() || is_robots() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_customize_preview() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, to stay out of the Divi builder.
		if ( isset( $_GET['et_fb'] ) || isset( $_GET['et_pb_preview'] ) ) {
			return;
		}
		ob_start( array( $this, 'filter_images' ) );
	}

	/**
	 * Fix the page's images: empty alt text (fill_alt), and missing width,
	 * height and lazy loading (img_perf).
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function filter_images( $html ) {
		if ( ! is_string( $html ) ) {
			return $html;
		}
		if ( lds_seo()->get( 'allow_zoom' ) ) {
			$html = $this->allow_zoom( $html );
		}
		if ( false === stripos( $html, '<img' ) ) {
			return $html;
		}
		$do_alt  = (bool) lds_seo()->get( 'fill_alt' );
		$do_perf = (bool) lds_seo()->get( 'img_perf' );
		if ( $do_alt ) {
			$html = $this->fill_alt( $html );
		}
		if ( $do_perf ) {
			$html = $this->tune_images( $html );
		}
		return $html;
	}

	/**
	 * Let phone visitors pinch to zoom. Themes such as Divi print a viewport
	 * tag with maximum-scale=1 and user-scalable=0, which blocks zoom for
	 * people who need larger text (WCAG 1.4.4).
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function allow_zoom( $html ) {
		return (string) preg_replace_callback(
			'/<meta\b[^>]*\bname\s*=\s*(["\'])viewport\1[^>]*>/i',
			function ( $m ) {
				$tag = $m[0];
				if ( ! preg_match( '/maximum-scale\s*=\s*1(\.0+)?\b|user-scalable\s*=\s*(0|no)\b/i', $tag ) ) {
					return $tag;
				}
				return '<meta name="viewport" content="width=device-width, initial-scale=1" />';
			},
			$html,
			1
		);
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
	 * Add width and height from the attachment, and lazy loading after the
	 * first few images, to images printed without them. Attributes already
	 * on a tag are kept. Width and height reserve each image's space before
	 * it loads, so the page doesn't jump; lazy images load as visitors scroll.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function tune_images( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<img' ) ) {
			return $html;
		}
		if ( ! preg_match_all( '/<img\b[^>]*>/i', $html, $m ) ) {
			return $html;
		}

		$media = $this->media_for( array_unique( $m[0] ) );

		/**
		 * How many images at the top of the page load right away.
		 *
		 * @param int $eager Image count.
		 */
		$eager = max( 0, (int) apply_filters( 'lds_seo_eager_images', 4 ) );
		$index = 0;

		// Skip images inside <noscript>, which other plugins print as fallbacks.
		$parts = preg_split( '/(<noscript\b.*?<\/noscript>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $i => $part ) {
			if ( 1 === $i % 2 || false === stripos( $part, '<img' ) ) {
				continue;
			}
			$parts[ $i ] = preg_replace_callback(
				'/<img\b[^>]*>/i',
				function ( $mm ) use ( $media, $eager, &$index ) {
					$tag = $mm[0];
					++$index;
					$info     = $media[ $tag ] ?? array();
					$add      = '';
					$has_dims = preg_match( '/\swidth\s*=/i', $tag ) && preg_match( '/\sheight\s*=/i', $tag );
					if ( ! empty( $info['dims'] ) && ! preg_match( '/\swidth\s*=/i', $tag ) && ! preg_match( '/\sheight\s*=/i', $tag ) ) {
						$add     .= ' width="' . (int) $info['dims'][0] . '" height="' . (int) $info['dims'][1] . '"';
						$has_dims = true;
					}
					if ( ! empty( $info['files'] ) && preg_match( '/\ssrcset\s*=\s*(["\'])(.*?)\1/i', $tag, $ss ) ) {
						$fixed = $this->true_widths( $ss[2], $info );
						if ( $fixed !== $ss[2] ) {
							$tag = str_replace( $ss[0], ' srcset=' . $ss[1] . $fixed . $ss[1], $tag );
						}
					}
					$lazy = false;
					if ( $index > $eager && ! preg_match( '/\sloading\s*=/i', $tag ) && ! $this->skip_lazy( $tag ) ) {
						$add .= ' loading="lazy"';
						$lazy = true;
					}
					if ( $lazy && ! preg_match( '/\sdecoding\s*=/i', $tag ) ) {
						$add .= ' decoding="async"';
					}
					if ( $lazy && $has_dims && preg_match( '/\ssizes\s*=\s*(["\'])(.*?)\1/i', $tag, $sz ) && 0 !== stripos( ltrim( $sz[2] ), 'auto' ) ) {
						// Let the browser pick the srcset file from the size the image is shown at.
						$tag = str_replace( $sz[0], ' sizes=' . $sz[1] . 'auto, ' . $sz[2] . $sz[1], $tag );
					}
					if ( $lazy && ! empty( $info['light'] ) && preg_match( '/\ssrcset\s*=\s*["\'][^"\']*\d+w/i', $tag ) && apply_filters( 'lds_seo_light_src', true, $tag ) ) {
						// Browsers show the srcset file, but gallery scripts (imagesLoaded) download
						// src in the background for every image. A small src keeps that cheap.
						$tag = preg_replace( '/(\ssrc\s*=\s*)(["\'])[^"\']*\2/i', '$1"' . str_replace( '$', '\$', esc_url( $info['light'] ) ) . '"', $tag, 1 );
					}
					if ( '' === $add ) {
						return $tag;
					}
					return preg_replace( '/^<img\b/i', '<img' . $add, $tag, 1 );
				},
				$part
			);
		}
		return implode( '', $parts );
	}

	/**
	 * Give each srcset file its real width. Some page builders label files
	 * with the slot widths they were meant for (a 1024px file as "768w", the
	 * full photo as "1024w"), so browsers pick the wrong file.
	 *
	 * @param string $srcset srcset value.
	 * @param array  $info   From media_for().
	 * @return string
	 */
	private function true_widths( $srcset, array $info ) {
		$out  = array();
		$seen = array();
		foreach ( explode( ',', $srcset ) as $cand ) {
			$cand = trim( $cand );
			if ( ! preg_match( '/^(\S+)\s+(\d+)w$/', $cand, $c ) ) {
				return $srcset; // Leave density (x) or unusual lists alone.
			}
			$url  = $c[1];
			$name = wp_basename( strtok( html_entity_decode( $url, ENT_QUOTES ), '?#' ) );
			$w    = (int) $c[2];
			if ( isset( $info['files'][ $name ] ) && 0 === strpos( html_entity_decode( $url, ENT_QUOTES ), $info['dir'] ) ) {
				$w = (int) $info['files'][ $name ][0];
			}
			if ( isset( $seen[ $url ] ) ) {
				continue; // Same file listed twice.
			}
			$seen[ $url ] = true;
			$out[]        = $url . ' ' . $w . 'w';
		}
		return implode( ', ', $out );
	}

	/**
	 * Whether an image should keep loading right away: images another lazy
	 * loader handles, images marked to skip lazy loading, and high-priority images.
	 *
	 * @param string $tag <img> tag.
	 * @return bool
	 */
	private function skip_lazy( $tag ) {
		if ( preg_match( '/\sdata-(?:lazy-)?src(?:set)?\s*=/i', $tag ) || preg_match( '/\sfetchpriority\s*=\s*["\']?high/i', $tag ) ) {
			return true;
		}
		if ( preg_match( '/\sclass\s*=\s*(["\'])(.*?)\1/i', $tag, $c ) && preg_match( '/(?:^|\s)(?:skip-lazy|no-lazy|lazyload|lazyloaded|lazy)(?:\s|$)/i', $c[2] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * For each tag, from the attachment metadata of the exact file it points to:
	 * its width and height, and a small same-shape size to use as src.
	 *
	 * @param string[] $tags <img> tags.
	 * @return array Tag => array( 'dims' => array( w, h ), 'light' => URL ).
	 */
	private function media_for( array $tags ) {
		$ids = $this->ids_for( $tags );
		$out = array();
		foreach ( $ids as $tag => $id ) {
			if ( ! preg_match( '/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $s ) ) {
				continue;
			}
			$src  = strtok( html_entity_decode( $s[1], ENT_QUOTES ), '?#' );
			$file = wp_basename( $src );
			$meta = wp_get_attachment_metadata( $id );
			if ( ! is_array( $meta ) || empty( $meta['file'] ) ) {
				continue;
			}
			$known = array();
			if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$known[ wp_basename( $meta['file'] ) ] = array( (int) $meta['width'], (int) $meta['height'] );
			}
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
				if ( ! empty( $size['file'] ) && ! empty( $size['width'] ) && ! empty( $size['height'] ) ) {
					$known[ $size['file'] ] = array( (int) $size['width'], (int) $size['height'] );
				}
			}
			if ( ! isset( $known[ $file ] ) ) {
				continue;
			}
			$info          = array(
				'dims'  => $known[ $file ],
				'dir'   => substr( $src, 0, -strlen( $file ) ),
				'files' => $known,
			);
			list( $w, $h ) = $known[ $file ];
			$small         = null;
			foreach ( $known as $name => $wh ) {
				// Smallest size at least 200px wide with the same shape (not a crop).
				if ( $wh[0] >= 200 && $wh[0] < $w && $h > 0 && abs( $wh[0] / $wh[1] - $w / $h ) < 0.02 && ( null === $small || $wh[0] < $small[1] ) ) {
					$small = array( $name, $wh[0] );
				}
			}
			if ( $small ) {
				$info['light'] = substr( $src, 0, -strlen( $file ) ) . $small[0];
			}
			$out[ $tag ] = $info;
		}
		return $out;
	}

	/**
	 * Attachment ID for each tag, from its class, data attribute or file URL.
	 *
	 * @param string[] $tags <img> tags.
	 * @return array Tag => attachment ID.
	 */
	private function ids_for( array $tags ) {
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
		return $tag_id;
	}

	/**
	 * Alt text for each tag, from its attachment.
	 *
	 * @param string[] $tags <img> tags.
	 * @return array Tag => alt text.
	 */
	private function alts_for( array $tags ) {
		$tag_id = $this->ids_for( $tags );
		$out    = array();
		foreach ( $tag_id as $tag => $id ) {
			$alt = trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );
			if ( '' !== $alt ) {
				$out[ $tag ] = $alt;
			}
		}
		return $out;
	}

	/**
	 * Browser security headers, each its own setting. A header the server or
	 * another plugin already sent is left alone.
	 */
	public function security_headers() {
		if ( headers_sent() ) {
			return;
		}
		$have = array();
		foreach ( headers_list() as $line ) {
			$have[ strtolower( trim( strtok( $line, ':' ) ) ) ] = true;
		}
		$s   = lds_seo()->settings();
		$add = array();
		if ( ! empty( $s['hdr_hsts'] ) && is_ssl() ) {
			// One year, this host only: no subdomains, no preload list.
			$add['Strict-Transport-Security'] = 'max-age=31536000';
		}
		if ( ! empty( $s['hdr_nosniff'] ) ) {
			$add['X-Content-Type-Options'] = 'nosniff';
		}
		if ( ! empty( $s['hdr_frame'] ) ) {
			$add['X-Frame-Options'] = 'SAMEORIGIN';
		}
		if ( ! empty( $s['hdr_referrer'] ) ) {
			$add['Referrer-Policy'] = 'strict-origin-when-cross-origin';
		}
		foreach ( $add as $name => $value ) {
			if ( empty( $have[ strtolower( $name ) ] ) ) {
				header( $name . ': ' . $value );
			}
		}
	}

	/**
	 * Keep the REST API's user list from visitors who aren't signed in. It
	 * hands anyone each account's login slug, the first half of a guessed
	 * login. Signed-in users (the block editor's author picker) still get it.
	 *
	 * @param mixed           $response Response so far.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function hide_user_list( $response, $handler, $request ) {
		if ( is_user_logged_in() || ! $request instanceof WP_REST_Request ) {
			return $response;
		}
		if ( preg_match( '#^/wp/v2/users(?:/|$)#', $request->get_route() ) ) {
			return new WP_Error( 'rest_user_cannot_view', __( 'Sorry, you are not allowed to list users.', 'lds-seo' ), array( 'status' => 401 ) );
		}
		return $response;
	}

	/**
	 * Leave the author's name and profile link out of oEmbed data, which
	 * otherwise shows each page author's login slug.
	 *
	 * @param array $data oEmbed response data.
	 * @return array
	 */
	public function hide_oembed_author( $data ) {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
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
