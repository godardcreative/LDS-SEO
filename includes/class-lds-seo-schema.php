<?php
/**
 * JSON-LD graph.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Builds one connected @graph per page: business, website, page, breadcrumb,
 * and for articles the author and the article itself.
 */
class LDS_SEO_Schema {

	/**
	 * Print the graph.
	 */
	public function output() {
		$c = LDS_SEO_Context::current();
		if ( in_array( $c['kind'], array( '404', 'other' ), true ) ) {
			return;
		}
		$graph = $this->graph( $c );
		/**
		 * Filter the schema graph before it prints.
		 *
		 * @param array $graph Nodes.
		 * @param array $c     Context.
		 */
		$graph = apply_filters( 'lds_seo_schema_graph', $graph, $c );
		if ( ! $graph ) {
			return;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( $graph ),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		echo '<script type="application/ld+json" class="lds-seo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with tags and ampersands hex-escaped.
	}

	/**
	 * Build the nodes.
	 *
	 * @param array $c Context.
	 * @return array
	 */
	public function graph( array $c ) {
		$s      = lds_seo()->settings();
		$home   = home_url( '/' );
		$base   = untrailingslashit( $home );
		$lang   = get_bloginfo( 'language' );
		$g      = array();
		$org_id = $base . '/#organization';

		// The business, or the person behind the site.
		$address     = array_filter(
			array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $s['org_street'],
				'addressLocality' => $s['org_locality'],
				'addressRegion'   => $s['org_region'],
				'postalCode'      => $s['org_postal'],
				'addressCountry'  => $s['org_country'],
			)
		);
		$has_address = count( $address ) > 1;
		if ( $has_address && 'Organization' === $s['org_kind'] ) {
			$g['place'] = array(
				'@type'   => 'Place',
				'@id'     => $base . '/#place',
				'address' => $address,
			);
		}

		$name    = '' !== $s['org_name'] ? $s['org_name'] : get_bloginfo( 'name' );
		$same_as = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['same_as'] ) ) ) );

		if ( 'Person' === $s['org_kind'] ) {
			$org = array(
				'@type' => array( 'Person', 'Organization' ),
				'@id'   => $org_id,
				'name'  => $name,
				'url'   => $s['org_url'] ? $s['org_url'] : $base,
			);
		} else {
			$types = array_values( array_unique( array_filter( array( $s['org_type'], 'Organization' ) ) ) );
			$org   = array(
				'@type' => 1 === count( $types ) ? $types[0] : $types,
				'@id'   => $org_id,
				'name'  => $name,
				'url'   => $s['org_url'] ? $s['org_url'] : $base,
			);
		}
		if ( $same_as ) {
			$org['sameAs'] = $same_as;
		}
		if ( $s['org_email'] ) {
			$org['email'] = $s['org_email'];
		}
		if ( $has_address ) {
			$org['address'] = $address;
		}
		$logo = $this->logo( $s['org_logo'], $base, $name, $lang );
		if ( $logo ) {
			$org['logo']  = $logo;
			$org['image'] = array( '@id' => $logo['@id'] );
		}
		$hours = $this->hours( (array) $s['org_hours'] );
		if ( $hours && 'Organization' === $s['org_kind'] ) {
			$org['openingHours'] = $hours;
		}
		if ( isset( $g['place'] ) ) {
			$org['location'] = array( '@id' => $base . '/#place' );
		}
		if ( $s['org_phone'] ) {
			$org['telephone'] = $s['org_phone'];
		}
		$g['org'] = $org;

		$g['website'] = array(
			'@type'           => 'WebSite',
			'@id'             => $base . '/#website',
			'url'             => $base,
			'name'            => $s['website_name'] ? $s['website_name'] : get_bloginfo( 'name' ),
			'publisher'       => array( '@id' => $org_id ),
			'inLanguage'      => $lang,
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => $home . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			),
		);

		$url     = $c['url'];
		$page_id = $url . '#webpage';
		$post    = $c['post'];

		// Primary image.
		$img = $c['og_image'];
		if ( $img && 'singular' === $c['kind'] ) {
			$node = array(
				'@type'      => 'ImageObject',
				'@id'        => $img['url'],
				'url'        => $img['url'],
				'inLanguage' => $lang,
			);
			if ( $img['width'] ) {
				$node['width']  = (string) $img['width'];
				$node['height'] = (string) $img['height'];
			}
			if ( '' !== $img['alt'] ) {
				$node['caption'] = $img['alt'];
			}
			$g['image'] = $node;
		}

		// Breadcrumb, everywhere but the front page.
		$crumbs = is_front_page() ? array() : $this->crumbs( $c );
		if ( $crumbs ) {
			$items = array();
			foreach ( $crumbs as $i => $crumb ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => (string) ( $i + 1 ),
					'item'     => array(
						'@id'  => $crumb[1],
						'name' => $crumb[0],
					),
				);
			}
			$g['breadcrumb'] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $items,
			);
		}

		// The page itself.
		$page_type = 'WebPage';
		if ( in_array( $c['kind'], array( 'term', 'pt_archive', 'date' ), true ) ) {
			$page_type = 'CollectionPage';
		} elseif ( 'search' === $c['kind'] ) {
			$page_type = 'SearchResultsPage';
		} elseif ( 'author' === $c['kind'] ) {
			$page_type = 'ProfilePage';
		}
		$page = array(
			'@type' => $page_type,
			'@id'   => $page_id,
			'url'   => $url,
			'name'  => $c['title'],
		);
		if ( $post instanceof WP_Post && 'singular' === $c['kind'] ) {
			$page['datePublished'] = get_post_time( 'c', true, $post );
			$page['dateModified']  = get_post_modified_time( 'c', true, $post );
		}
		if ( is_front_page() ) {
			$page['about'] = array( '@id' => $org_id );
		}
		$page['isPartOf'] = array( '@id' => $base . '/#website' );
		if ( isset( $g['image'] ) ) {
			$page['primaryImageOfPage'] = array( '@id' => $g['image']['@id'] );
		}
		$page['inLanguage'] = $lang;
		if ( isset( $g['breadcrumb'] ) ) {
			$page['breadcrumb'] = array( '@id' => $g['breadcrumb']['@id'] );
		}
		if ( '' !== $c['description'] ) {
			$page['description'] = $c['description'];
		}
		$g['webpage'] = $page;

		// Articles: author and article.
		$article_type = ( $post instanceof WP_Post && 'singular' === $c['kind'] ) ? ( $s['schema_pt'][ $post->post_type ] ?? '' ) : '';
		if ( $article_type && ! is_front_page() ) {
			$author_name = get_the_author_meta( 'display_name', $post->post_author );
			$person      = array(
				'@type' => 'Person',
				'@id'   => $url . '#author',
				'name'  => $author_name,
			);
			$avatar      = get_avatar_url( $post->post_author, array( 'size' => 96 ) );
			if ( $avatar ) {
				$person['image'] = array(
					'@type'      => 'ImageObject',
					'@id'        => $avatar,
					'url'        => $avatar,
					'caption'    => $author_name,
					'inLanguage' => $lang,
				);
			}
			$person['sameAs']   = array( $base );
			$person['worksFor'] = array( '@id' => $org_id );
			$g['author']        = $person;

			$article = array(
				'@type'            => $article_type,
				'headline'         => $c['title'],
				'datePublished'    => get_post_time( 'c', true, $post ),
				'dateModified'     => get_post_modified_time( 'c', true, $post ),
				'author'           => array(
					'@id'  => $url . '#author',
					'name' => $author_name,
				),
				'publisher'        => array( '@id' => $org_id ),
				'@id'              => $url . '#article',
				'isPartOf'         => array( '@id' => $page_id ),
				'inLanguage'       => $lang,
				'mainEntityOfPage' => array( '@id' => $page_id ),
			);
			if ( 'post' === $post->post_type ) {
				$cat = LDS_SEO_Vars::primary_category( $post );
				if ( $cat ) {
					$article['articleSection'] = $cat->name;
				}
			}
			if ( '' !== $c['description'] ) {
				$article['description'] = $c['description'];
			}
			if ( isset( $g['image'] ) ) {
				$article['image'] = array( '@id' => $g['image']['@id'] );
			}
			$g['article'] = $article;
		}

		return $g;
	}

	/**
	 * Breadcrumb trail as [name, url] pairs.
	 *
	 * @param array $c Context.
	 * @return array
	 */
	private function crumbs( array $c ) {
		$trail = array( array( get_bloginfo( 'name' ), home_url( '/' ) ) );
		switch ( $c['kind'] ) {
			case 'singular':
				$post = $c['post'];
				foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
					$trail[] = array( LDS_SEO_Vars::post_title( get_post( $ancestor ) ), get_permalink( $ancestor ) );
				}
				$trail[] = array( LDS_SEO_Vars::post_title( $post ), $c['url'] );
				break;
			case 'term':
				$term = $c['term'];
				foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
					$ancestor = get_term( $ancestor_id, $term->taxonomy );
					if ( $ancestor && ! is_wp_error( $ancestor ) ) {
						$trail[] = array( $ancestor->name, get_term_link( $ancestor ) );
					}
				}
				$trail[] = array( $term->name, $c['url'] );
				break;
			case 'author':
				$trail[] = array( $c['author'] instanceof WP_User ? $c['author']->display_name : '', $c['url'] );
				break;
			case 'pt_archive':
				$obj     = get_post_type_object( $c['post_type'] );
				$trail[] = array( $obj ? $obj->labels->name : '', $c['url'] );
				break;
			case 'search':
				/* translators: %s: search terms. */
				$trail[] = array( sprintf( __( 'You searched for %s', 'lds-seo' ), get_search_query() ), $c['url'] );
				break;
			default:
				return array();
		}
		return $trail;
	}

	/**
	 * Logo node.
	 *
	 * @param string $url  Logo URL.
	 * @param string $base Site base.
	 * @param string $name Business name.
	 * @param string $lang Language.
	 * @return array|null
	 */
	private function logo( $url, $base, $name, $lang ) {
		if ( '' === $url ) {
			$icon = (int) get_option( 'site_icon' );
			$url  = $icon ? (string) wp_get_attachment_image_url( $icon, 'full' ) : '';
		}
		if ( '' === $url ) {
			return null;
		}
		$node = array(
			'@type'      => 'ImageObject',
			'@id'        => $base . '/#logo',
			'url'        => $url,
			'contentUrl' => $url,
			'caption'    => $name,
			'inLanguage' => $lang,
		);
		$id   = attachment_url_to_postid( $url );
		if ( $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				$node['width']  = (string) $src[1];
				$node['height'] = (string) $src[2];
			}
		}
		return $node;
	}

	/**
	 * Group days with the same hours: "Mo,Tu,We 09:00-17:00".
	 *
	 * @param array $hours Day => hours.
	 * @return string[]
	 */
	private function hours( array $hours ) {
		$by_time = array();
		foreach ( LDS_SEO_Settings::days() as $day ) {
			if ( ! empty( $hours[ $day ] ) ) {
				$by_time[ $hours[ $day ] ][] = substr( $day, 0, 2 );
			}
		}
		$out = array();
		foreach ( $by_time as $time => $days ) {
			$out[] = implode( ',', $days ) . ' ' . $time;
		}
		return $out;
	}
}
