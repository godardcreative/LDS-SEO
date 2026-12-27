<?php
/**
 * Works out the SEO values for the current request, or for one post.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Resolves title, description, robots, canonical and social fields.
 */
class LDS_SEO_Context {

	const META_TITLE       = '_lds_seo_title';
	const META_DESC        = '_lds_seo_desc';
	const META_NOINDEX     = '_lds_seo_noindex';
	const META_CANONICAL   = '_lds_seo_canonical';
	const META_OG_TITLE    = '_lds_seo_og_title';
	const META_OG_DESC     = '_lds_seo_og_desc';
	const META_OG_IMAGE    = '_lds_seo_og_image';
	const META_PRIMARY_CAT = '_lds_seo_primary_category';

	/**
	 * Cache for the main request.
	 *
	 * @var array|null
	 */
	private static $current = null;

	/**
	 * Values for the main request.
	 *
	 * @return array
	 */
	public static function current() {
		if ( null !== self::$current ) {
			return self::$current;
		}
		$c = array(
			'kind'      => 'other',
			'post'      => null,
			'term'      => null,
			'author'    => null,
			'post_type' => '',
		);

		if ( is_front_page() && is_home() ) {
			$c['kind'] = 'blog_front';
		} elseif ( is_singular() ) {
			$c['kind'] = 'singular';
			$c['post'] = get_queried_object();
		} elseif ( is_home() ) {
			$c['kind'] = 'singular';
			$c['post'] = get_post( (int) get_option( 'page_for_posts' ) );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$c['kind'] = 'term';
			$c['term'] = get_queried_object();
		} elseif ( is_author() ) {
			$c['kind']   = 'author';
			$c['author'] = get_queried_object();
		} elseif ( function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() && wc_get_page_id( 'shop' ) > 0 && get_post( wc_get_page_id( 'shop' ) ) instanceof WP_Post ) {
			// WooCommerce shop: use the shop page's own SEO title and description.
			$c['kind'] = 'singular';
			$c['post'] = get_post( wc_get_page_id( 'shop' ) );
		} elseif ( is_post_type_archive() ) {
			$c['kind']      = 'pt_archive';
			$type           = get_query_var( 'post_type' );
			$c['post_type'] = is_array( $type ) ? reset( $type ) : $type;
		} elseif ( is_date() ) {
			$c['kind'] = 'date';
		} elseif ( is_search() ) {
			$c['kind'] = 'search';
		} elseif ( is_404() ) {
			$c['kind'] = '404';
		}

		if ( 'singular' === $c['kind'] && ! ( $c['post'] instanceof WP_Post ) ) {
			$c['kind'] = 'other';
		}

		self::$current = self::resolve( $c );
		return self::$current;
	}

	/**
	 * Values for one post, outside the main request (sitemaps, admin preview).
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function for_post( WP_Post $post ) {
		return self::resolve(
			array(
				'kind'      => 'singular',
				'post'      => $post,
				'term'      => null,
				'author'    => null,
				'post_type' => $post->post_type,
			)
		);
	}

	/**
	 * Fill in every field.
	 *
	 * @param array $c Base context.
	 * @return array
	 */
	private static function resolve( array $c ) {
		$s    = lds_seo()->settings();
		$post = $c['post'];
		$term = $c['term'];

		$title_tpl = '';
		$desc_tpl  = '';
		$noindex   = false;
		$canonical = '';
		$meta      = array();

		switch ( $c['kind'] ) {
			case 'blog_front':
				$title_tpl = $s['title_home'];
				$desc_tpl  = $s['desc_home'];
				$canonical = home_url( '/' );
				break;

			case 'singular':
				$type      = $post->post_type;
				$meta      = self::post_meta( $post->ID );
				$title_tpl = '' !== $meta['title'] ? $meta['title'] : ( $s['title_pt'][ $type ] ?? '%title% %page% %sep% %sitename%' );
				$desc_tpl  = '' !== $meta['desc'] ? $meta['desc'] : ( $s['desc_pt'][ $type ] ?? '%excerpt%' );
				$noindex   = $meta['noindex'] || ! empty( $s['noindex_pt'][ $type ] );
				if ( 'publish' !== $post->post_status && 'inherit' !== $post->post_status ) {
					$noindex = true;
				}
				$canonical = '' !== $meta['canonical'] ? $meta['canonical'] : ( (int) get_option( 'page_on_front' ) === $post->ID ? home_url( '/' ) : (string) wp_get_canonical_url( $post ) );
				break;

			case 'term':
				$tax       = $term->taxonomy;
				$meta      = self::term_meta( $term->term_id );
				$title_tpl = '' !== $meta['title'] ? $meta['title'] : ( $s['title_tax'][ $tax ] ?? '%term% Archives %page% %sep% %sitename%' );
				$desc_tpl  = '' !== $meta['desc'] ? $meta['desc'] : ( $s['desc_tax'][ $tax ] ?? '%term_description%' );
				$noindex   = $meta['noindex'] || ! empty( $s['noindex_tax'][ $tax ] ) || ( ! empty( $s['noindex_empty_tax'] ) && 0 === (int) $term->count );
				$link      = get_term_link( $term );
				$canonical = is_wp_error( $link ) ? '' : self::paged_url( $link );
				break;

			case 'author':
				$title_tpl = $s['title_author'];
				$noindex   = ! empty( $s['noindex_author'] );
				$canonical = $c['author'] instanceof WP_User ? self::paged_url( get_author_posts_url( $c['author']->ID ) ) : '';
				break;

			case 'pt_archive':
				$title_tpl = $s['title_archive'];
				$link      = get_post_type_archive_link( $c['post_type'] );
				$canonical = $link ? self::paged_url( $link ) : '';
				break;

			case 'date':
				$title_tpl = $s['title_date'];
				$noindex   = ! empty( $s['noindex_date'] );
				break;

			case 'search':
				$title_tpl = $s['title_search'];
				$noindex   = ! empty( $s['noindex_search'] );
				break;

			case '404':
				$title_tpl = $s['title_404'];
				break;
		}

		$vars = array(
			'post'      => $post,
			'term'      => $term,
			'author'    => $c['author'],
			'post_type' => $c['post_type'],
		);

		$c['title']              = '' !== $title_tpl ? LDS_SEO_Vars::replace( $title_tpl, $vars ) : '';
		$vars['seo_title']       = $c['title'];
		$c['description']        = '' !== $desc_tpl ? LDS_SEO_Vars::replace( $desc_tpl, $vars ) : '';
		$vars['seo_description'] = $c['description'];
		$c['noindex']            = (bool) $noindex;
		$c['canonical']          = $noindex ? '' : $canonical;

		// Social: overrides when set, otherwise the SEO title and description.
		$og_title      = $meta['og_title'] ?? '';
		$og_desc       = $meta['og_desc'] ?? '';
		$c['og_title'] = '' !== $og_title ? LDS_SEO_Vars::replace( $og_title, $vars ) : $c['title'];
		$c['og_desc']  = '' !== $og_desc ? LDS_SEO_Vars::replace( $og_desc, $vars ) : $c['description'];
		$c['og_image'] = self::image( $post, (int) ( $meta['og_image'] ?? 0 ), 'singular' === $c['kind'] || 'blog_front' === $c['kind'] );
		$c['url']      = $canonical ? $canonical : self::request_url();

		return $c;
	}

	/**
	 * A post's saved SEO fields.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function post_meta( $post_id ) {
		return array(
			'title'     => (string) get_post_meta( $post_id, self::META_TITLE, true ),
			'desc'      => (string) get_post_meta( $post_id, self::META_DESC, true ),
			'noindex'   => (bool) get_post_meta( $post_id, self::META_NOINDEX, true ),
			'canonical' => (string) get_post_meta( $post_id, self::META_CANONICAL, true ),
			'og_title'  => (string) get_post_meta( $post_id, self::META_OG_TITLE, true ),
			'og_desc'   => (string) get_post_meta( $post_id, self::META_OG_DESC, true ),
			'og_image'  => (int) get_post_meta( $post_id, self::META_OG_IMAGE, true ),
		);
	}

	/**
	 * A term's saved SEO fields.
	 *
	 * @param int $term_id Term ID.
	 * @return array
	 */
	public static function term_meta( $term_id ) {
		return array(
			'title'   => (string) get_term_meta( $term_id, self::META_TITLE, true ),
			'desc'    => (string) get_term_meta( $term_id, self::META_DESC, true ),
			'noindex' => (bool) get_term_meta( $term_id, self::META_NOINDEX, true ),
		);
	}

	/**
	 * Share image: the override, then the featured image, then the site default.
	 *
	 * @param WP_Post|null $post        Post.
	 * @param int          $override_id Attachment ID set on the post.
	 * @param bool         $use_default Fall back to the site default image.
	 * @return array|null url, width, height, alt, type.
	 */
	private static function image( $post, $override_id, $use_default ) {
		$id = $override_id;
		if ( ! $id && $post instanceof WP_Post ) {
			$id = (int) get_post_thumbnail_id( $post );
		}
		if ( $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				return array(
					'id'     => $id,
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'alt'    => self::alt( $id, $post ),
					'type'   => (string) get_post_mime_type( $id ),
				);
			}
		}
		$default = (string) lds_seo()->get( 'og_image' );
		if ( $use_default && '' !== $default ) {
			$id = attachment_url_to_postid( $default );
			if ( $id ) {
				return self::image( null, $id, false );
			}
			return array(
				'id'     => 0,
				'url'    => $default,
				'width'  => 0,
				'height' => 0,
				'alt'    => '',
				'type'   => '',
			);
		}
		return null;
	}

	/**
	 * Image alt text, falling back to the post title.
	 *
	 * @param int          $id   Attachment ID.
	 * @param WP_Post|null $post Post it illustrates.
	 * @return string
	 */
	private static function alt( $id, $post ) {
		$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		if ( '' === $alt && $post instanceof WP_Post ) {
			$alt = LDS_SEO_Vars::post_title( $post );
		}
		return $alt;
	}

	/**
	 * Add /page/N/ to an archive URL when paginated.
	 *
	 * @param string $url Base URL.
	 * @return string
	 */
	private static function paged_url( $url ) {
		$paged = (int) get_query_var( 'paged' );
		if ( $paged < 2 ) {
			return $url;
		}
		global $wp_rewrite;
		if ( $wp_rewrite->using_permalinks() ) {
			return user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $paged );
		}
		return add_query_arg( 'paged', $paged, $url );
	}

	/**
	 * The current URL, for pages with no canonical.
	 *
	 * @return string
	 */
	private static function request_url() {
		global $wp;
		return home_url( $wp && isset( $wp->request ) ? user_trailingslashit( $wp->request ) : '/' );
	}

	/**
	 * Reset the cache (tests).
	 */
	public static function reset() {
		self::$current = null;
	}
}
