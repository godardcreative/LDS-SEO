<?php
/**
 * Small site behaviors Rank Math handled: attachment, author and date
 * archive redirects, external links in a new tab, and the RSS footer.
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
