<?php
/**
 * Everything printed in <head>.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Title, robots, description, canonical, social tags and verification.
 */
class LDS_SEO_Head {

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'pre_get_document_title', array( $this, 'title' ), 15 );
		add_filter( 'wp_title', array( $this, 'title' ), 15 );
		add_filter( 'wp_robots', array( $this, 'robots' ), 20 );
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( $this, 'output' ), 1 );
		add_action( 'wp_head', array( new LDS_SEO_Schema(), 'output' ), 2 );
	}

	/**
	 * Document title.
	 *
	 * @param string $title Title WordPress built.
	 * @return string
	 */
	public function title( $title ) {
		if ( is_feed() ) {
			return $title;
		}
		$c = LDS_SEO_Context::current();
		return '' !== $c['title'] ? $c['title'] : $title;
	}

	/**
	 * Robots directives through WordPress's own wp_robots.
	 *
	 * @param array $robots Directives so far.
	 * @return array
	 */
	public function robots( array $robots ) {
		// Settings > Reading > "Discourage search engines" wins: leave WordPress's noindex, nofollow alone.
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			return $robots;
		}
		$c = LDS_SEO_Context::current();
		if ( $c['noindex'] ) {
			unset( $robots['index'], $robots['max-snippet'], $robots['max-video-preview'], $robots['max-image-preview'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
			return $robots;
		}
		if ( '404' === $c['kind'] ) {
			unset( $robots['max-image-preview'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
			return $robots;
		}
		if ( 'other' === $c['kind'] ) {
			return $robots;
		}
		unset( $robots['noindex'] );
		$robots['index']             = true;
		$robots['follow']            = true;
		$robots['max-snippet']       = '-1';
		$robots['max-video-preview'] = '-1';
		$robots['max-image-preview'] = 'large';
		return $robots;
	}

	/**
	 * Print the meta tags.
	 */
	public function output() {
		$c    = LDS_SEO_Context::current();
		$s    = lds_seo()->settings();
		$tags = array();

		$tags[] = '<!-- LDS SEO ' . esc_html( LDS_SEO_VERSION ) . ' -->';

		if ( '' !== $c['description'] ) {
			$tags[] = self::meta( 'name', 'description', $c['description'] );
		}
		if ( '' !== $c['canonical'] ) {
			$tags[] = '<link rel="canonical" href="' . esc_url( $c['canonical'] ) . '" />';
		}
		if ( ! empty( $s['verify_google'] ) && is_front_page() ) {
			$tags[] = self::meta( 'name', 'google-site-verification', $s['verify_google'] );
		}
		if ( ! empty( $s['verify_bing'] ) && is_front_page() ) {
			$tags[] = self::meta( 'name', 'msvalidate.01', $s['verify_bing'] );
		}

		if ( ! in_array( $c['kind'], array( '404', 'search', 'other' ), true ) ) {
			$tags = array_merge( $tags, $this->social( $c, $s ) );
		}

		$tags[] = '<!-- /LDS SEO -->';
		echo "\n" . implode( "\n", $tags ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each tag is escaped as it is built.
	}

	/**
	 * Open Graph and Twitter tags.
	 *
	 * @param array $c Context.
	 * @param array $s Settings.
	 * @return string[]
	 */
	private function social( array $c, array $s ) {
		$post    = $c['post'];
		$is_post = $post instanceof WP_Post && 'singular' === $c['kind'];
		$front   = is_front_page();
		$t       = array();

		$t[] = self::meta( 'property', 'og:locale', get_locale() );
		$t[] = self::meta( 'property', 'og:type', $front ? 'website' : 'article' );
		$t[] = self::meta( 'property', 'og:title', $c['og_title'] );
		if ( '' !== $c['og_desc'] ) {
			$t[] = self::meta( 'property', 'og:description', $c['og_desc'] );
		}
		$t[] = self::meta( 'property', 'og:url', $c['url'], true );
		$t[] = self::meta( 'property', 'og:site_name', get_bloginfo( 'name' ) );

		if ( $is_post && 'post' === $post->post_type ) {
			$cat = LDS_SEO_Vars::primary_category( $post );
			if ( $cat ) {
				$t[] = self::meta( 'property', 'article:section', $cat->name );
			}
		}
		if ( $is_post ) {
			$t[] = self::meta( 'property', 'og:updated_time', get_post_modified_time( 'c', true, $post ) );
		}

		$img = $c['og_image'];
		if ( $img ) {
			$t[] = self::meta( 'property', 'og:image', $img['url'], true );
			if ( 0 === strpos( $img['url'], 'https://' ) ) {
				$t[] = self::meta( 'property', 'og:image:secure_url', $img['url'], true );
			}
			if ( $img['width'] ) {
				$t[] = self::meta( 'property', 'og:image:width', (string) $img['width'] );
				$t[] = self::meta( 'property', 'og:image:height', (string) $img['height'] );
			}
			if ( '' !== $img['alt'] ) {
				$t[] = self::meta( 'property', 'og:image:alt', $img['alt'] );
			}
			if ( '' !== $img['type'] ) {
				$t[] = self::meta( 'property', 'og:image:type', $img['type'] );
			}
		}

		if ( $is_post && 'post' === $post->post_type ) {
			$t[] = self::meta( 'property', 'article:published_time', get_post_time( 'c', true, $post ) );
			$t[] = self::meta( 'property', 'article:modified_time', get_post_modified_time( 'c', true, $post ) );
		}

		$t[] = self::meta( 'name', 'twitter:card', $s['twitter_card'] ? $s['twitter_card'] : 'summary_large_image' );
		$t[] = self::meta( 'name', 'twitter:title', $c['og_title'] );
		if ( '' !== $c['og_desc'] ) {
			$t[] = self::meta( 'name', 'twitter:description', $c['og_desc'] );
		}
		if ( $img ) {
			$t[] = self::meta( 'name', 'twitter:image', $img['url'], true );
		}

		// Slack and other unfurlers show these labels.
		if ( $is_post ) {
			$n = 1;
			if ( 'post' === $post->post_type ) {
				$t[] = self::meta( 'name', 'twitter:label' . $n, __( 'Written by', 'lds-seo' ) );
				$t[] = self::meta( 'name', 'twitter:data' . $n, get_the_author_meta( 'display_name', $post->post_author ) );
				++$n;
			}
			$t[] = self::meta( 'name', 'twitter:label' . $n, __( 'Time to read', 'lds-seo' ) );
			$t[] = self::meta( 'name', 'twitter:data' . $n, self::reading_time( $post ) );
		}

		return $t;
	}

	/**
	 * "4 minutes", from the visible words.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function reading_time( WP_Post $post ) {
		$words   = str_word_count( LDS_SEO_Vars::clean_text( $post->post_content, 0 ) );
		$minutes = (int) round( $words / 200 );
		if ( $minutes < 1 ) {
			return __( 'Less than a minute', 'lds-seo' );
		}
		/* translators: %d: minutes. */
		return sprintf( _n( '%d minute', '%d minutes', $minutes, 'lds-seo' ), $minutes );
	}

	/**
	 * One escaped meta tag.
	 *
	 * @param string $attr  name or property.
	 * @param string $key   Key.
	 * @param string $value Value.
	 * @param bool   $url   Escape as a URL.
	 * @return string
	 */
	public static function meta( $attr, $key, $value, $url = false ) {
		$value = $url ? esc_url( $value ) : esc_attr( wp_strip_all_tags( (string) $value ) );
		return '<meta ' . $attr . '="' . esc_attr( $key ) . '" content="' . $value . '" />';
	}
}
