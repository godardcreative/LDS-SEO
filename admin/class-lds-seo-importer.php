<?php
/**
 * One-way copy from Rank Math. Reads Rank Math's data, never changes it.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Rank Math importer with a preview mode.
 */
class LDS_SEO_Importer {

	/**
	 * Report lines.
	 *
	 * @var string[]
	 */
	private $log = array();

	/**
	 * Is there anything to import?
	 *
	 * @return bool
	 */
	public static function has_rank_math_data() {
		return (bool) get_option( 'rank-math-options-titles' );
	}

	/**
	 * Import everything. Preview by default.
	 *
	 * @param bool $dry_run Report only, change nothing.
	 * @param bool $social  Include per-post Facebook/Twitter overrides.
	 * @return string[] Report.
	 */
	public function run( $dry_run = true, $social = false ) {
		$this->log   = array();
		$this->log[] = sprintf( '%s %s', $dry_run ? 'PREVIEW' : 'IMPORT', gmdate( 'Y-m-d H:i' ) . ' UTC' );
		$this->settings( $dry_run );
		$this->posts( $dry_run, $social );
		$this->terms( $dry_run );
		$this->redirects( $dry_run );
		if ( ! $dry_run ) {
			LDS_SEO_Sitemap::add_rules();
			flush_rewrite_rules( false );
		}
		$this->log[] = $dry_run ? 'Nothing was changed.' : 'Done. Rank Math\'s data is untouched.';
		return $this->log;
	}

	/**
	 * Rank Math's "on" in its various spellings.
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	private static function on( $v ) {
		return in_array( $v, array( 'on', '1', 1, true ), true );
	}

	/**
	 * Settings.
	 *
	 * @param bool $dry_run Preview.
	 */
	private function settings( $dry_run ) {
		$t = (array) get_option( 'rank-math-options-titles', array() );
		$g = (array) get_option( 'rank-math-options-general', array() );
		$m = (array) get_option( 'rank-math-options-sitemap', array() );

		$new = array(
			'separator'           => html_entity_decode( (string) ( $t['title_separator'] ?? '-' ), ENT_QUOTES, 'UTF-8' ),
			'title_home'          => (string) ( $t['homepage_title'] ?? '' ),
			'desc_home'           => (string) ( $t['homepage_description'] ?? '' ),
			'title_author'        => (string) ( $t['author_archive_title'] ?? '' ),
			'title_date'          => (string) ( $t['date_archive_title'] ?? '' ),
			'title_search'        => (string) ( $t['search_title'] ?? '' ),
			'title_404'           => (string) ( $t['404_title'] ?? '' ),
			'noindex_search'      => self::on( $t['noindex_search'] ?? '' ) ? 1 : 0,
			'noindex_empty_tax'   => self::on( $t['noindex_empty_taxonomies'] ?? '' ) ? 1 : 0,
			'noindex_author'      => in_array( 'noindex', (array) ( $t['author_robots'] ?? array() ), true ) ? 1 : 0,
			'noindex_date'        => in_array( 'noindex', (array) ( $t['date_archive_robots'] ?? array() ), true ) ? 1 : 0,
			// Rank Math only honors "on" here; a stored "1" leaves author archives live.
			'disable_author'      => 'on' === ( $t['disable_author_archives'] ?? '' ) ? 1 : 0,
			'disable_date'        => 'on' === ( $t['disable_date_archives'] ?? '' ) ? 1 : 0,
			'attachment_redirect' => self::on( $g['attachment_redirect_urls'] ?? '' ) ? 1 : 0,
			'org_kind'            => 'person' === ( $t['knowledgegraph_type'] ?? '' ) ? 'Person' : 'Organization',
			'org_type'            => (string) ( $t['local_business_type'] ?? 'Organization' ),
			'org_name'            => (string) ( $t['knowledgegraph_name'] ?? '' ),
			'org_url'             => (string) ( $t['url'] ?? '' ),
			'org_logo'            => (string) ( $t['knowledgegraph_logo'] ?? '' ),
			'org_email'           => (string) ( $t['email'] ?? '' ),
			'org_phone'           => (string) ( $t['phone_numbers'][0]['number'] ?? '' ),
			'org_street'          => (string) ( $t['local_address']['streetAddress'] ?? '' ),
			'org_locality'        => (string) ( $t['local_address']['addressLocality'] ?? '' ),
			'org_region'          => (string) ( $t['local_address']['addressRegion'] ?? '' ),
			'org_postal'          => (string) ( $t['local_address']['postalCode'] ?? '' ),
			'org_country'         => (string) ( $t['local_address']['addressCountry'] ?? '' ),
			'website_name'        => (string) ( $t['website_name'] ?? '' ),
			'og_image'            => (string) ( $t['open_graph_image'] ?? '' ),
			'twitter_card'        => (string) ( $t['twitter_card_type'] ?? 'summary_large_image' ),
			'verify_google'       => (string) ( $g['google_verify'] ?? '' ),
			'verify_bing'         => (string) ( $g['bing_verify'] ?? '' ),
			'sitemap_images'      => self::on( $m['include_images'] ?? '' ) ? 1 : 0,
			'external_new_tab'    => self::on( $g['new_window_external_links'] ?? '' ) ? 1 : 0,
			'rss_footer'          => (string) ( $g['rss_after_content'] ?? '' ),
			'org_hours'           => array(),
			'title_pt'            => array(),
			'desc_pt'             => array(),
			'noindex_pt'          => array(),
			'schema_pt'           => array(),
			'sitemap_pt'          => array(),
			'title_tax'           => array(),
			'desc_tax'            => array(),
			'noindex_tax'         => array(),
		);

		$profiles       = array_filter( array_merge( array( $t['social_url_facebook'] ?? '' ), preg_split( '/[\s,]+/', (string) ( $t['social_additional_profiles'] ?? '' ) ) ) );
		$new['same_as'] = implode( "\n", $profiles );

		foreach ( (array) ( $t['opening_hours'] ?? array() ) as $row ) {
			if ( ! empty( $row['day'] ) && ! empty( $row['time'] ) ) {
				$new['org_hours'][ ucfirst( strtolower( $row['day'] ) ) ] = $row['time'];
			}
		}

		foreach ( array_merge( array_keys( LDS_SEO_Admin::post_types() ), array( 'attachment' ) ) as $type ) {
			if ( isset( $t[ "pt_{$type}_title" ] ) ) {
				$new['title_pt'][ $type ] = (string) $t[ "pt_{$type}_title" ];
			}
			if ( isset( $t[ "pt_{$type}_description" ] ) ) {
				$new['desc_pt'][ $type ] = (string) $t[ "pt_{$type}_description" ];
			}
			$custom                     = self::on( $t[ "pt_{$type}_custom_robots" ] ?? '' );
			$new['noindex_pt'][ $type ] = ( $custom && in_array( 'noindex', (array) ( $t[ "pt_{$type}_robots" ] ?? array() ), true ) ) || 'attachment' === $type ? 1 : 0;
			if ( 'article' === ( $t[ "pt_{$type}_default_rich_snippet" ] ?? '' ) ) {
				$new['schema_pt'][ $type ] = (string) ( $t[ "pt_{$type}_default_article_type" ] ?? 'Article' );
			} else {
				$new['schema_pt'][ $type ] = '';
			}
			if ( 'attachment' !== $type ) {
				$new['sitemap_pt'][ $type ] = self::on( $m[ "pt_{$type}_sitemap" ] ?? '' ) ? 1 : 0;
			}
			if ( '' === ( $new['title_archive_set'] ?? '' ) && ! empty( $t[ "pt_{$type}_archive_title" ] ) ) {
				$new['title_archive']     = (string) $t[ "pt_{$type}_archive_title" ];
				$new['title_archive_set'] = '1';
			}
		}
		unset( $new['title_archive_set'] );

		foreach ( array_keys( LDS_SEO_Admin::taxonomies() ) as $tax ) {
			if ( isset( $t[ "tax_{$tax}_title" ] ) ) {
				$new['title_tax'][ $tax ] = (string) $t[ "tax_{$tax}_title" ];
			}
			if ( isset( $t[ "tax_{$tax}_description" ] ) ) {
				$new['desc_tax'][ $tax ] = (string) $t[ "tax_{$tax}_description" ];
			}
			$custom                     = self::on( $t[ "tax_{$tax}_custom_robots" ] ?? '' );
			$new['noindex_tax'][ $tax ] = $custom && in_array( 'noindex', (array) ( $t[ "tax_{$tax}_robots" ] ?? array() ), true ) ? 1 : 0;
		}

		// Keep anything changed by hand in LDS SEO (differs from the defaults).
		$saved    = get_option( LDS_SEO::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = LDS_SEO_Settings::defaults();
		$merged   = $new;
		$kept     = array();
		foreach ( $saved as $k => $v ) {
			if ( array_key_exists( $k, $defaults ) && $v != $defaults[ $k ] && ( ! is_array( $v ) || $v ) ) { // phpcs:ignore Universal.Operators.StrictComparisons -- Loose on purpose: "1" and 1 match.
				$merged[ $k ] = $v;
				$kept[]       = $k;
			}
		}

		$this->log[] = '';
		$this->log[] = '== Settings';
		$this->log[] = sprintf( 'Separator "%s". Business: %s (%s), %s.', $new['separator'], $new['org_name'], $new['org_type'], trim( $new['org_locality'] . ', ' . $new['org_region'], ', ' ) );
		$this->log[] = sprintf( 'Google verification: %s. Default share image: %s.', $new['verify_google'] ? 'yes' : 'none', $new['og_image'] ? $new['og_image'] : 'none' );
		foreach ( $new['title_pt'] as $type => $tpl ) {
			$this->log[] = sprintf( '  %s: title "%s"%s%s', $type, $tpl, ! empty( $new['noindex_pt'][ $type ] ) ? ', hidden from search' : '', ! empty( $new['sitemap_pt'][ $type ] ) ? ', in sitemap' : '' );
		}
		foreach ( $new['noindex_tax'] as $tax => $on ) {
			if ( $on ) {
				$this->log[] = sprintf( '  %s archives: hidden from search', $tax );
			}
		}
		if ( $kept ) {
			$this->log[] = sprintf( 'Kept %d settings already saved in LDS SEO.', count( $kept ) );
		}
		if ( self::on( $g['add_img_alt'] ?? '' ) ) {
			$this->log[] = 'Not imported: automatic image alt text (one phrase on every image).';
		}

		if ( ! $dry_run ) {
			update_option( LDS_SEO::OPTION, LDS_SEO_Settings::sanitize( LDS_SEO_Settings::merge( $merged ) ), true );
			lds_seo()->flush_settings();
		}
	}

	/**
	 * Post fields.
	 *
	 * @param bool $dry_run Preview.
	 * @param bool $social  Include social overrides.
	 */
	private function posts( $dry_run, $social ) {
		global $wpdb;
		$map = array(
			'rank_math_title'            => LDS_SEO_Context::META_TITLE,
			'rank_math_description'      => LDS_SEO_Context::META_DESC,
			'rank_math_canonical_url'    => LDS_SEO_Context::META_CANONICAL,
			'rank_math_primary_category' => LDS_SEO_Context::META_PRIMARY_CAT,
		);
		if ( $social ) {
			$map['rank_math_facebook_title']       = LDS_SEO_Context::META_OG_TITLE;
			$map['rank_math_facebook_description'] = LDS_SEO_Context::META_OG_DESC;
			$map['rank_math_facebook_image_id']    = LDS_SEO_Context::META_OG_IMAGE;
		}
		$keys = array_merge( array_keys( $map ), array( 'rank_math_robots' ) );
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_key, m.meta_value, p.post_status FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ($in) AND p.post_type <> 'revision'", $keys ) );

		$counts = array();
		$skip   = 0;
		$noidx  = array();
		foreach ( $rows as $row ) {
			$value = trim( (string) $row->meta_value );
			if ( 'rank_math_robots' === $row->meta_key ) {
				$robots = maybe_unserialize( $row->meta_value );
				if ( ! is_array( $robots ) || ! in_array( 'noindex', $robots, true ) ) {
					continue;
				}
				$target = LDS_SEO_Context::META_NOINDEX;
				$value  = '1';
				if ( 'publish' === $row->post_status ) {
					$noidx[] = get_permalink( (int) $row->post_id );
				}
			} else {
				$target = $map[ $row->meta_key ];
			}
			if ( '' === $value || '0' === $value ) {
				continue;
			}
			if ( '' !== (string) get_post_meta( (int) $row->post_id, $target, true ) ) {
				++$skip;
				continue;
			}
			$counts[ $target ] = ( $counts[ $target ] ?? 0 ) + 1;
			if ( ! $dry_run ) {
				update_post_meta( (int) $row->post_id, $target, wp_slash( $value ) );
			}
		}

		$this->log[] = '';
		$this->log[] = '== Posts and pages';
		$labels      = array(
			LDS_SEO_Context::META_TITLE       => 'SEO titles',
			LDS_SEO_Context::META_DESC        => 'descriptions',
			LDS_SEO_Context::META_CANONICAL   => 'canonical URLs',
			LDS_SEO_Context::META_PRIMARY_CAT => 'primary categories',
			LDS_SEO_Context::META_NOINDEX     => 'noindex flags',
			LDS_SEO_Context::META_OG_TITLE    => 'share titles',
			LDS_SEO_Context::META_OG_DESC     => 'share descriptions',
			LDS_SEO_Context::META_OG_IMAGE    => 'share images',
		);
		foreach ( $labels as $key => $label ) {
			$this->log[] = sprintf( '%d %s', $counts[ $key ] ?? 0, $label );
		}
		foreach ( $noidx as $url ) {
			$this->log[] = '  noindex: ' . $url;
		}
		if ( $skip ) {
			$this->log[] = sprintf( '%d fields skipped because LDS SEO already has a value.', $skip );
		}
		if ( ! $social ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$n = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ('rank_math_facebook_title','rank_math_facebook_description','rank_math_facebook_image_id','rank_math_twitter_title','rank_math_twitter_description','rank_math_twitter_image_id') AND meta_value <> ''" );
			if ( $n ) {
				$this->log[] = sprintf( 'Left out: social overrides on %d posts (shares use the SEO title, description and featured image).', $n );
			}
		}
	}

	/**
	 * Term fields.
	 *
	 * @param bool $dry_run Preview.
	 */
	private function terms( $dry_run ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows  = $wpdb->get_results( "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ('rank_math_title','rank_math_description','rank_math_robots')" );
		$count = 0;
		foreach ( $rows as $row ) {
			if ( 'rank_math_robots' === $row->meta_key ) {
				$robots = maybe_unserialize( $row->meta_value );
				if ( ! is_array( $robots ) || ! in_array( 'noindex', $robots, true ) ) {
					continue;
				}
				$key   = LDS_SEO_Context::META_NOINDEX;
				$value = '1';
			} else {
				$key   = 'rank_math_title' === $row->meta_key ? LDS_SEO_Context::META_TITLE : LDS_SEO_Context::META_DESC;
				$value = trim( (string) $row->meta_value );
			}
			if ( '' === $value || '' !== (string) get_term_meta( (int) $row->term_id, $key, true ) ) {
				continue;
			}
			++$count;
			if ( ! $dry_run ) {
				update_term_meta( (int) $row->term_id, $key, wp_slash( $value ) );
			}
		}
		$this->log[] = '';
		$this->log[] = '== Categories and tags';
		$this->log[] = sprintf( '%d fields', $count );
	}

	/**
	 * Redirects.
	 *
	 * @param bool $dry_run Preview.
	 */
	private function redirects( $dry_run ) {
		global $wpdb;
		$table       = $wpdb->prefix . 'rank_math_redirections';
		$this->log[] = '';
		$this->log[] = '== Redirects';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
			$this->log[] = 'No Rank Math redirect table.';
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
		$rows     = $wpdb->get_results( "SELECT sources, url_to, header_code, hits FROM {$table} WHERE status = 'active'" );
		$existing = LDS_SEO_Redirects::all();
		$have     = wp_list_pluck( $existing, 'from' );
		$added    = 0;
		foreach ( $rows as $row ) {
			foreach ( (array) maybe_unserialize( $row->sources ) as $src ) {
				$pattern = (string) ( $src['pattern'] ?? '' );
				$cmp     = (string) ( $src['comparison'] ?? 'exact' );
				if ( '' === $pattern ) {
					continue;
				}
				switch ( $cmp ) {
					case 'start':
						$match = 'start';
						$from  = $pattern;
						break;
					case 'regex':
						$match = 'regex';
						$from  = $pattern;
						break;
					case 'contains':
						$match = 'regex';
						$from  = preg_quote( $pattern, '#' );
						break;
					case 'end':
						$match = 'regex';
						$from  = preg_quote( $pattern, '#' ) . '$';
						break;
					default:
						$match = 'exact';
						$from  = $pattern;
				}
				$norm = 'regex' === $match ? $from : LDS_SEO_Redirects::normalize( $from );
				if ( in_array( $norm, $have, true ) ) {
					continue;
				}
				$existing[]  = array(
					'from'  => $norm,
					'to'    => (string) $row->url_to,
					'code'  => (int) $row->header_code,
					'match' => $match,
				);
				$have[]      = $norm;
				$this->log[] = sprintf( '%s /%s -> %s (%d hits in Rank Math)', $row->header_code, $norm, $row->url_to, (int) $row->hits );
				++$added;
			}
		}
		$this->log[] = sprintf( '%d redirects', $added );
		if ( ! $dry_run && $added ) {
			LDS_SEO_Redirects::save( $existing );
		}
	}
}
