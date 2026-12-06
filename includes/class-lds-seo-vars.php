<?php
/**
 * %variable% replacement, compatible with Rank Math's names.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Replaces %variables% in templates.
 */
class LDS_SEO_Vars {

	/**
	 * Replace variables, then tidy the spacing left by empty ones.
	 *
	 * @param string $template Template.
	 * @param array  $ctx      Context: post (WP_Post), term (WP_Term), author (WP_User), and overrides.
	 * @return string
	 */
	public static function replace( $template, array $ctx = array() ) {
		$template = (string) $template;
		if ( false === strpos( $template, '%' ) ) {
			return self::tidy( $template );
		}
		$out = preg_replace_callback(
			'/%([a-z_]+)(?:\(([^)]*)\))?%/',
			function ( $m ) use ( $ctx ) {
				return (string) self::value( $m[1], $ctx );
			},
			$template
		);
		return self::tidy( $out );
	}

	/**
	 * Collapse spaces and drop a separator left dangling at either end.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function tidy( $s ) {
		$s   = trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
		$sep = preg_quote( html_entity_decode( self::sep(), ENT_QUOTES, 'UTF-8' ), '/' );
		$s   = html_entity_decode( $s, ENT_QUOTES, 'UTF-8' );
		$s   = preg_replace( '/^(?:' . $sep . '\s*)+|(?:\s*' . $sep . ')+$/u', '', $s );
		return trim( $s );
	}

	/**
	 * The separator.
	 *
	 * @return string
	 */
	public static function sep() {
		return (string) lds_seo()->get( 'separator', '-' );
	}

	/**
	 * One variable's value.
	 *
	 * @param string $name Variable name.
	 * @param array  $ctx  Context.
	 * @return string
	 */
	private static function value( $name, array $ctx ) {
		$post = $ctx['post'] ?? null;
		$term = $ctx['term'] ?? null;
		switch ( $name ) {
			case 'sep':
				return self::sep();
			case 'sitename':
				return get_bloginfo( 'name' );
			case 'sitedesc':
				return get_bloginfo( 'description' );
			case 'page':
				return self::page();
			case 'title':
				if ( $post instanceof WP_Post ) {
					return self::post_title( $post );
				}
				return $term instanceof WP_Term ? $term->name : '';
			case 'excerpt':
			case 'excerpt_only':
				return $post instanceof WP_Post ? self::excerpt( $post, 'excerpt_only' === $name ) : '';
			case 'seo_title':
				return $ctx['seo_title'] ?? '';
			case 'seo_description':
				return $ctx['seo_description'] ?? '';
			case 'term':
				return $term instanceof WP_Term ? $term->name : '';
			case 'term_description':
				return $term instanceof WP_Term ? wp_strip_all_tags( term_description( $term ) ) : '';
			case 'category':
			case 'primary_category':
				$cat = $post instanceof WP_Post ? self::primary_category( $post ) : null;
				return $cat ? $cat->name : '';
			case 'name':
				$author = $ctx['author'] ?? null;
				if ( $author instanceof WP_User ) {
					return $author->display_name;
				}
				return $post instanceof WP_Post ? get_the_author_meta( 'display_name', $post->post_author ) : '';
			case 'search_query':
				return get_search_query();
			case 'date':
				return self::archive_date();
			case 'pt_plural':
			case 'pt_single':
				$type = $ctx['post_type'] ?? ( $post instanceof WP_Post ? $post->post_type : '' );
				$obj  = $type ? get_post_type_object( $type ) : null;
				if ( ! $obj ) {
					return '';
				}
				return 'pt_plural' === $name ? $obj->labels->name : $obj->labels->singular_name;
			case 'currentyear':
				return wp_date( 'Y' );
			case 'currentmonth':
				return wp_date( 'F' );
			case 'currentdate':
				return wp_date( get_option( 'date_format' ) );
			case 'parent_title':
				return ( $post instanceof WP_Post && $post->post_parent ) ? get_the_title( $post->post_parent ) : '';
			default:
				return '';
		}
	}

	/**
	 * The title as typed, without WordPress turning -- into a dash.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function post_title( WP_Post $post ) {
		return trim( wp_strip_all_tags( $post->post_title ) );
	}

	/**
	 * The primary category: the one picked on the post, else the first.
	 *
	 * @param WP_Post $post Post.
	 * @return WP_Term|null
	 */
	public static function primary_category( WP_Post $post ) {
		if ( ! is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			return null;
		}
		$id = (int) get_post_meta( $post->ID, LDS_SEO_Context::META_PRIMARY_CAT, true );
		if ( $id && has_term( $id, 'category', $post ) ) {
			$term = get_term( $id, 'category' );
			if ( $term instanceof WP_Term ) {
				return $term;
			}
		}
		$cats = get_the_category( $post->ID );
		return $cats ? $cats[0] : null;
	}

	/**
	 * "Page 2 of 5" on paginated views, empty otherwise.
	 *
	 * @return string
	 */
	private static function page() {
		global $wp_query;
		$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		if ( $paged < 2 ) {
			return '';
		}
		$max = ( $wp_query && isset( $wp_query->max_num_pages ) ) ? (int) $wp_query->max_num_pages : 0;
		/* translators: 1: current page, 2: total pages. */
		return $max > 1 ? sprintf( __( 'Page %1$d of %2$d', 'lds-seo' ), $paged, $max ) : sprintf( __( 'Page %d', 'lds-seo' ), $paged );
	}

	/**
	 * Date archive label.
	 *
	 * @return string
	 */
	private static function archive_date() {
		if ( is_day() ) {
			return get_the_date();
		}
		if ( is_month() ) {
			return get_the_date( 'F Y' );
		}
		if ( is_year() ) {
			return get_the_date( 'Y' );
		}
		return '';
	}

	/**
	 * The excerpt, or the start of the content when there's none.
	 *
	 * @param WP_Post $post      Post.
	 * @param bool    $only_real Only a hand-written excerpt.
	 * @return string
	 */
	public static function excerpt( WP_Post $post, $only_real = false ) {
		if ( '' !== trim( $post->post_excerpt ) ) {
			return self::clean_text( $post->post_excerpt, 160 );
		}
		if ( $only_real || post_password_required( $post ) ) {
			return '';
		}
		// Like Rank Math: the first real paragraph, so the description reads
		// as a sentence rather than a cut-off run of the whole page.
		if ( preg_match_all( '#<p[^>]*>(.*?)</p>#is', do_blocks( $post->post_content ), $m ) ) {
			foreach ( $m[1] as $para ) {
				$text = self::clean_text( $para, 160 );
				if ( mb_strlen( $text ) >= 40 ) {
					return $text;
				}
			}
		}
		return self::clean_text( $post->post_content, 160 );
	}

	/**
	 * Plain text from content: no shortcodes, blocks, tags or extra spaces.
	 *
	 * @param string $text  Raw content.
	 * @param int    $limit Max characters, cut on a word.
	 * @return string
	 */
	public static function clean_text( $text, $limit = 160 ) {
		$text = strip_shortcodes( (string) $text );
		$text = preg_replace( '/\[\/?[a-z0-9_\-]+[^\]]*\]/i', ' ', $text ); // Page-builder shortcodes that aren't registered here.
		$text = excerpt_remove_blocks( $text );
		$text = wp_strip_all_tags( $text, true );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( $limit > 0 && mb_strlen( $text ) > $limit ) {
			$cut  = mb_substr( $text, 0, $limit );
			$last = mb_strrpos( $cut, ' ' );
			$text = rtrim( false !== $last ? mb_substr( $cut, 0, $last ) : $cut, " ,;:-\u{2014}" );
		}
		return $text;
	}
}
