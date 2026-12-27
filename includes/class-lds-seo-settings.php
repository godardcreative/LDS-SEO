<?php
/**
 * Settings shape and defaults.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Defaults and sanitizing.
 */
class LDS_SEO_Settings {

	/**
	 * Defaults. Templates use the same %variables% Rank Math does, so imported
	 * titles keep working untouched.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'separator'           => '-',
			'title_home'          => '%sitename% %page% %sep% %sitedesc%',
			'desc_home'           => '',
			'title_pt'            => array(),   // post type => template.
			'desc_pt'             => array(),
			'title_tax'           => array(),   // taxonomy => template.
			'desc_tax'            => array(),
			'title_author'        => '%name%, Author at %sitename% %page%',
			'title_date'          => '%date% %page% %sep% %sitename%',
			'title_search'        => 'You searched for %search_query% %page% %sep% %sitename%',
			'title_404'           => 'Page not found %sep% %sitename%',
			'title_archive'       => '%pt_plural% Archive %page% %sep% %sitename%',
			'noindex_pt'          => array( 'attachment' => 1 ),
			'noindex_tax'         => array(),
			'noindex_search'      => 1,
			'noindex_author'      => 1,
			'noindex_date'        => 1,
			'noindex_empty_tax'   => 1,
			'disable_author'      => 0,
			'disable_date'        => 1,
			'attachment_redirect' => 1,
			'org_kind'            => 'Organization', // Organization or Person.
			'org_type'            => 'ProfessionalService',
			'org_name'            => '',
			'org_url'             => '',
			'org_logo'            => '',
			'org_email'           => '',
			'org_phone'           => '',
			'org_street'          => '',
			'org_locality'        => '',
			'org_region'          => '',
			'org_postal'          => '',
			'org_country'         => '',
			'org_hours'           => array(), // Day name => "09:00-17:00".
			'same_as'             => '',      // One URL per line.
			'website_name'        => '',
			'og_image'            => '',
			'twitter_card'        => 'summary_large_image',
			'schema_pt'           => array( 'post' => 'BlogPosting' ),
			'verify_google'       => '',
			'verify_bing'         => '',
			'sitemap_pt'          => array(
				'post' => 1,
				'page' => 1,
			),
			'sitemap_images'      => 1,
			'external_new_tab'    => 0,
			'fill_alt'            => 1,
			'img_perf'            => 1,
			'allow_zoom'          => 1,
			'hide_users'          => 1,
			'hdr_hsts'            => 1,
			'hdr_nosniff'         => 1,
			'hdr_frame'           => 1,
			'hdr_referrer'        => 1,
			'rss_footer'          => '',
		);
	}

	/**
	 * Defaults under saved values, one level deep for the map settings.
	 *
	 * @param array $saved Saved option.
	 * @return array
	 */
	public static function merge( array $saved ) {
		$out = self::defaults();
		foreach ( $saved as $k => $v ) {
			if ( array_key_exists( $k, $out ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Clean a submitted settings array.
	 *
	 * @param array $in Raw input (already unslashed).
	 * @return array
	 */
	public static function sanitize( array $in ) {
		$d   = self::defaults();
		$out = array();
		foreach ( $d as $k => $default ) {
			if ( ! array_key_exists( $k, $in ) ) {
				$out[ $k ] = is_int( $default ) ? 0 : ( is_array( $default ) ? array() : '' );
				continue;
			}
			$v = $in[ $k ];
			if ( is_array( $default ) ) {
				$clean = array();
				foreach ( (array) $v as $mk => $mv ) {
					$mk = sanitize_key( $mk );
					if ( '' === $mk ) {
						continue;
					}
					$clean[ $mk ] = is_numeric( $mv ) && in_array( (string) $mv, array( '0', '1' ), true ) ? (int) $mv : sanitize_text_field( (string) $mv );
				}
				$out[ $k ] = $clean;
			} elseif ( is_int( $default ) ) {
				$out[ $k ] = empty( $v ) ? 0 : 1;
			} elseif ( in_array( $k, array( 'org_url', 'org_logo', 'og_image' ), true ) ) {
				$out[ $k ] = esc_url_raw( (string) $v );
			} elseif ( 'org_email' === $k ) {
				$out[ $k ] = sanitize_email( (string) $v );
			} elseif ( in_array( $k, array( 'same_as', 'rss_footer' ), true ) ) {
				$out[ $k ] = sanitize_textarea_field( (string) $v );
			} else {
				$out[ $k ] = sanitize_text_field( (string) $v );
			}
		}
		// Hours keep their day names as keys.
		$out['org_hours'] = array();
		foreach ( (array) ( $in['org_hours'] ?? array() ) as $day => $time ) {
			$day = ucfirst( sanitize_key( $day ) );
			if ( in_array( $day, self::days(), true ) && preg_match( '/^\d{2}:\d{2}-\d{2}:\d{2}$/', trim( (string) $time ) ) ) {
				$out['org_hours'][ $day ] = trim( (string) $time );
			}
		}
		return $out;
	}

	/**
	 * Week days, in order.
	 *
	 * @return string[]
	 */
	public static function days() {
		return array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );
	}
}
