<?php
/**
 * Settings screen: Settings › LDS SEO.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Tabs: Titles, Business, Social, Sitemap & archives, Redirects, Import.
 */
class LDS_SEO_Admin {

	const SLUG = 'lds-seo';

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_lds_seo_save', array( $this, 'save' ) );
		add_action( 'admin_post_lds_seo_redirects', array( $this, 'save_redirects' ) );
		add_action( 'admin_post_lds_seo_import', array( $this, 'import' ) );
		add_action( 'admin_notices', array( $this, 'standby_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LDS_SEO_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Menu item.
	 */
	public function menu() {
		add_options_page( __( 'LDS SEO', 'lds-seo' ), __( 'LDS SEO', 'lds-seo' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'lds-seo' ) . '</a>' );
		return $links;
	}

	/**
	 * CSS and JS for our screen and the post editor.
	 *
	 * @param string $hook Screen hook.
	 */
	public function assets( $hook ) {
		if ( 'settings_page_' . self::SLUG !== $hook && ! in_array( $hook, array( 'post.php', 'post-new.php', 'term.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'lds-seo-admin', LDS_SEO_URL . 'admin/css/admin.css', array(), LDS_SEO_VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'lds-seo-admin', LDS_SEO_URL . 'admin/js/admin.js', array( 'jquery' ), LDS_SEO_VERSION, true );
	}

	/**
	 * While Rank Math runs, say so on our screen and the Plugins screen.
	 */
	public function standby_notice() {
		if ( ! LDS_SEO::rank_math_active() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'settings_page_' . self::SLUG, 'plugins' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>';
		esc_html_e( 'LDS SEO is in standby while Rank Math is active. Import from Rank Math, check the settings, then deactivate Rank Math and LDS SEO takes over.', 'lds-seo' );
		echo '</p></div>';
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private function tabs() {
		return array(
			'titles'    => __( 'Titles', 'lds-seo' ),
			'business'  => __( 'Business', 'lds-seo' ),
			'social'    => __( 'Social & verification', 'lds-seo' ),
			'indexing'  => __( 'Sitemap & indexing', 'lds-seo' ),
			'redirects' => __( 'Redirects', 'lds-seo' ),
			'import'    => __( 'Import', 'lds-seo' ),
		);
	}

	/**
	 * Post types with public pages.
	 *
	 * @return WP_Post_Type[]
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Public taxonomies.
	 *
	 * @return WP_Taxonomy[]
	 */
	public static function taxonomies() {
		$tax = get_taxonomies( array( 'public' => true ), 'objects' );
		unset( $tax['post_format'] );
		return $tax;
	}

	/**
	 * Render the screen.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab choice only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'titles';
		$tab = array_key_exists( $tab, $this->tabs() ) ? $tab : 'titles';
		$s   = lds_seo()->settings();

		echo '<div class="wrap lds-seo"><h1>' . esc_html__( 'LDS SEO', 'lds-seo' ) . '</h1>';
		$this->notice();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $this->tabs() as $key => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=' . self::SLUG . '&tab=' . $key ) ),
				$key === $tab ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		if ( 'redirects' === $tab ) {
			$this->render_redirects();
		} elseif ( 'import' === $tab ) {
			$this->render_import();
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="lds_seo_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
			wp_nonce_field( 'lds_seo_save', 'lds_seo_nonce' );
			call_user_func( array( $this, 'render_' . $tab ), $s );
			submit_button();
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Saved / imported messages.
	 */
	private function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$msg = isset( $_GET['lds_msg'] ) ? sanitize_key( wp_unslash( $_GET['lds_msg'] ) ) : '';
		$map = array(
			'saved'     => __( 'Settings saved.', 'lds-seo' ),
			'redirects' => __( 'Redirects saved.', 'lds-seo' ),
			'imported'  => __( 'Import finished. The log is below.', 'lds-seo' ),
			'previewed' => __( 'Preview finished. Nothing was changed. The report is below.', 'lds-seo' ),
		);
		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
	}

	/**
	 * One text row.
	 *
	 * @param string $name  Field name (inside lds[]).
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $help  Help text.
	 * @param string $type  Input type.
	 */
	private function text_row( $name, $label, $value, $help = '', $type = 'text' ) {
		$id = 'lds-' . preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="' . esc_attr( $type ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="lds[' . esc_attr( str_replace( array( '[', ']' ), array( '][', '' ), $name ) ) . ']" value="' . esc_attr( (string) $value ) . '">';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * One checkbox row.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param mixed  $on    Checked.
	 * @param string $text  Text beside the box.
	 */
	private function check_row( $name, $label, $on, $text ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label>';
		echo '<input type="hidden" name="lds[' . esc_attr( $name ) . ']" value="0">';
		echo '<input type="checkbox" name="lds[' . esc_attr( $name ) . ']" value="1"' . checked( ! empty( $on ), true, false ) . '> ' . esc_html( $text );
		echo '</label></td></tr>';
	}

	/**
	 * Titles tab.
	 *
	 * @param array $s Settings.
	 */
	private function render_titles( array $s ) {
		// phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment, WordPress.WP.I18n.UnorderedPlaceholdersText -- The %words% are template variables, not placeholders.
		echo '<p>' . esc_html__( 'Variables: %title% %sitename% %sitedesc% %sep% %page% %excerpt% %term% %term_description% %name% %category% %currentyear%. A title or description set on a post wins over these.', 'lds-seo' ) . '</p>';
		echo '<table class="form-table" role="presentation">';
		// phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- %sep% is a template variable.
		$this->text_row( 'separator', __( 'Separator', 'lds-seo' ), $s['separator'], __( 'Fills %sep%. Examples: - | · ⋆', 'lds-seo' ) );
		if ( 'posts' === get_option( 'show_on_front' ) ) {
			$this->text_row( 'title_home', __( 'Home page title', 'lds-seo' ), $s['title_home'] );
			$this->text_row( 'desc_home', __( 'Home page description', 'lds-seo' ), $s['desc_home'] );
		}
		foreach ( self::post_types() as $type => $obj ) {
			$this->text_row( "title_pt[{$type}]", $obj->labels->name . ': ' . __( 'title', 'lds-seo' ), $s['title_pt'][ $type ] ?? '%title% %page% %sep% %sitename%' );
			$this->text_row( "desc_pt[{$type}]", $obj->labels->name . ': ' . __( 'description', 'lds-seo' ), $s['desc_pt'][ $type ] ?? '%excerpt%' );
		}
		foreach ( self::taxonomies() as $tax => $obj ) {
			$this->text_row( "title_tax[{$tax}]", $obj->labels->name . ': ' . __( 'title', 'lds-seo' ), $s['title_tax'][ $tax ] ?? '%term% Archives %page% %sep% %sitename%' );
			$this->text_row( "desc_tax[{$tax}]", $obj->labels->name . ': ' . __( 'description', 'lds-seo' ), $s['desc_tax'][ $tax ] ?? '%term_description%' );
		}
		$this->text_row( 'title_author', __( 'Author archive title', 'lds-seo' ), $s['title_author'] );
		$this->text_row( 'title_date', __( 'Date archive title', 'lds-seo' ), $s['title_date'] );
		$this->text_row( 'title_archive', __( 'Post type archive title', 'lds-seo' ), $s['title_archive'] );
		$this->text_row( 'title_search', __( 'Search results title', 'lds-seo' ), $s['title_search'] );
		$this->text_row( 'title_404', __( 'Not found title', 'lds-seo' ), $s['title_404'] );
		echo '</table>';
	}

	/**
	 * Business tab.
	 *
	 * @param array $s Settings.
	 */
	private function render_business( array $s ) {
		echo '<p>' . esc_html__( 'This becomes the business details Google reads on every page.', 'lds-seo' ) . '</p><table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'This site represents', 'lds-seo' ) . '</th><td><select name="lds[org_kind]">';
		foreach ( array(
			'Organization' => __( 'A business', 'lds-seo' ),
			'Person'       => __( 'A person', 'lds-seo' ),
		) as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $s['org_kind'], $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		$this->text_row( 'org_type', __( 'Business type', 'lds-seo' ), $s['org_type'], __( 'A schema.org type: ProfessionalService, LocalBusiness, Winery, Restaurant…', 'lds-seo' ) );
		$this->text_row( 'org_name', __( 'Name', 'lds-seo' ), $s['org_name'] );
		$this->text_row( 'org_url', __( 'Website', 'lds-seo' ), $s['org_url'], '', 'url' );
		$this->text_row( 'org_logo', __( 'Logo URL', 'lds-seo' ), $s['org_logo'], __( 'Square, at least 112px. Blank uses the site icon.', 'lds-seo' ), 'url' );
		$this->text_row( 'org_email', __( 'Email', 'lds-seo' ), $s['org_email'], '', 'email' );
		$this->text_row( 'org_phone', __( 'Phone', 'lds-seo' ), $s['org_phone'] );
		$this->text_row( 'org_street', __( 'Street', 'lds-seo' ), $s['org_street'] );
		$this->text_row( 'org_locality', __( 'City', 'lds-seo' ), $s['org_locality'] );
		$this->text_row( 'org_region', __( 'State', 'lds-seo' ), $s['org_region'] );
		$this->text_row( 'org_postal', __( 'ZIP', 'lds-seo' ), $s['org_postal'] );
		$this->text_row( 'org_country', __( 'Country code', 'lds-seo' ), $s['org_country'], __( 'Two letters, like US.', 'lds-seo' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Hours', 'lds-seo' ) . '</th><td>';
		foreach ( LDS_SEO_Settings::days() as $day ) {
			echo '<label class="lds-day"><span>' . esc_html( $day ) . '</span> <input type="text" placeholder="09:00-17:00" name="lds[org_hours][' . esc_attr( strtolower( $day ) ) . ']" value="' . esc_attr( $s['org_hours'][ $day ] ?? '' ) . '"></label>';
		}
		echo '<p class="description">' . esc_html__( 'Leave a day blank when closed.', 'lds-seo' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="lds-same-as">' . esc_html__( 'Profiles', 'lds-seo' ) . '</label></th><td><textarea id="lds-same-as" class="large-text" rows="4" name="lds[same_as]">' . esc_textarea( $s['same_as'] ) . '</textarea><p class="description">' . esc_html__( 'Instagram, LinkedIn and the like. One URL per line.', 'lds-seo' ) . '</p></td></tr>';
		$this->text_row( 'website_name', __( 'Website name', 'lds-seo' ), $s['website_name'], __( 'Blank uses the site title.', 'lds-seo' ) );
		echo '</table>';
		echo '<h2>' . esc_html__( 'Article schema', 'lds-seo' ) . '</h2><table class="form-table" role="presentation">';
		foreach ( self::post_types() as $type => $obj ) {
			echo '<tr><th scope="row">' . esc_html( $obj->labels->name ) . '</th><td><select name="lds[schema_pt][' . esc_attr( $type ) . ']">';
			foreach ( array(
				''            => __( 'Web page only', 'lds-seo' ),
				'Article'     => 'Article',
				'BlogPosting' => 'BlogPosting',
				'NewsArticle' => 'NewsArticle',
			) as $v => $l ) {
				echo '<option value="' . esc_attr( $v ) . '"' . selected( $s['schema_pt'][ $type ] ?? '', $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</table>';
	}

	/**
	 * Social tab.
	 *
	 * @param array $s Settings.
	 */
	private function render_social( array $s ) {
		echo '<table class="form-table" role="presentation">';
		$this->text_row( 'og_image', __( 'Default share image', 'lds-seo' ), $s['og_image'], __( 'Used when a page has no featured image. 1200×630 works everywhere.', 'lds-seo' ), 'url' );
		echo '<tr><th scope="row">' . esc_html__( 'Twitter/X card', 'lds-seo' ) . '</th><td><select name="lds[twitter_card]">';
		foreach ( array(
			'summary_large_image' => __( 'Large image', 'lds-seo' ),
			'summary'             => __( 'Small image', 'lds-seo' ),
		) as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $s['twitter_card'], $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		$this->text_row( 'verify_google', __( 'Google verification code', 'lds-seo' ), $s['verify_google'], __( 'Just the content="…" value.', 'lds-seo' ) );
		$this->text_row( 'verify_bing', __( 'Bing verification code', 'lds-seo' ), $s['verify_bing'] );
		echo '</table>';
	}

	/**
	 * Sitemap and indexing tab.
	 *
	 * @param array $s Settings.
	 */
	private function render_indexing( array $s ) {
		echo '<p>' . esc_html__( 'Sitemap:', 'lds-seo' ) . ' <a href="' . esc_url( home_url( '/sitemap_index.xml' ) ) . '" target="_blank" rel="noopener">' . esc_html( home_url( '/sitemap_index.xml' ) ) . '</a></p>';
		echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Post types', 'lds-seo' ) . '</th><td>';
		foreach ( self::post_types() as $type => $obj ) {
			echo '<p><strong>' . esc_html( $obj->labels->name ) . '</strong> ';
			echo '<input type="hidden" name="lds[sitemap_pt][' . esc_attr( $type ) . ']" value="0"><label><input type="checkbox" name="lds[sitemap_pt][' . esc_attr( $type ) . ']" value="1"' . checked( ! empty( $s['sitemap_pt'][ $type ] ), true, false ) . '> ' . esc_html__( 'In sitemap', 'lds-seo' ) . '</label> &nbsp; ';
			echo '<input type="hidden" name="lds[noindex_pt][' . esc_attr( $type ) . ']" value="0"><label><input type="checkbox" name="lds[noindex_pt][' . esc_attr( $type ) . ']" value="1"' . checked( ! empty( $s['noindex_pt'][ $type ] ), true, false ) . '> ' . esc_html__( 'Hide from search', 'lds-seo' ) . '</label></p>';
		}
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Taxonomies', 'lds-seo' ) . '</th><td>';
		foreach ( self::taxonomies() as $tax => $obj ) {
			echo '<p><input type="hidden" name="lds[noindex_tax][' . esc_attr( $tax ) . ']" value="0"><label><input type="checkbox" name="lds[noindex_tax][' . esc_attr( $tax ) . ']" value="1"' . checked( ! empty( $s['noindex_tax'][ $tax ] ), true, false ) . '> ' . esc_html( $obj->labels->name ) . ': ' . esc_html__( 'hide from search', 'lds-seo' ) . '</label></p>';
		}
		echo '</td></tr>';
		$this->check_row( 'sitemap_images', __( 'Images', 'lds-seo' ), $s['sitemap_images'], __( 'List each page\'s images in the sitemap', 'lds-seo' ) );
		$this->check_row( 'noindex_empty_tax', __( 'Empty archives', 'lds-seo' ), $s['noindex_empty_tax'], __( 'Hide category and tag pages with no posts', 'lds-seo' ) );
		$this->check_row( 'noindex_search', __( 'Search results', 'lds-seo' ), $s['noindex_search'], __( 'Hide from search engines', 'lds-seo' ) );
		$this->check_row( 'noindex_author', __( 'Author archives', 'lds-seo' ), $s['noindex_author'], __( 'Hide from search engines', 'lds-seo' ) );
		$this->check_row( 'disable_author', '', $s['disable_author'], __( 'Turn author archives off (redirect home)', 'lds-seo' ) );
		$this->check_row( 'hide_users', '', $s['hide_users'], __( 'Hide the user list and author names from visitors (REST API and embeds)', 'lds-seo' ) );
		$this->check_row( 'noindex_date', __( 'Date archives', 'lds-seo' ), $s['noindex_date'], __( 'Hide from search engines', 'lds-seo' ) );
		$this->check_row( 'disable_date', '', $s['disable_date'], __( 'Turn date archives off (redirect home)', 'lds-seo' ) );
		$this->check_row( 'attachment_redirect', __( 'Attachment pages', 'lds-seo' ), $s['attachment_redirect'], __( 'Send them to the post they belong to', 'lds-seo' ) );
		$this->check_row( 'external_new_tab', __( 'External links', 'lds-seo' ), $s['external_new_tab'], __( 'Open links to other sites in a new tab', 'lds-seo' ) );
		$this->check_row( 'fill_alt', __( 'Image alt text', 'lds-seo' ), $s['fill_alt'], __( 'Fill empty alt text from the Media Library (page builders often save it blank)', 'lds-seo' ) );
		$this->check_row( 'img_perf', __( 'Image loading', 'lds-seo' ), $s['img_perf'], __( 'Add missing image sizes, and load images below the first few as visitors scroll', 'lds-seo' ) );
		$this->check_row( 'allow_zoom', __( 'Phone zoom', 'lds-seo' ), $s['allow_zoom'], __( 'Let visitors pinch to zoom on phones (some themes block it)', 'lds-seo' ) );
		$this->check_row( 'hdr_hsts', __( 'Security headers', 'lds-seo' ), $s['hdr_hsts'], __( 'HTTPS only: browsers always use HTTPS for a year (Strict-Transport-Security)', 'lds-seo' ) );
		$this->check_row( 'hdr_nosniff', '', $s['hdr_nosniff'], __( 'Files are read as their stated type (X-Content-Type-Options)', 'lds-seo' ) );
		$this->check_row( 'hdr_frame', '', $s['hdr_frame'], __( 'Other sites can\'t show these pages in a frame (X-Frame-Options)', 'lds-seo' ) );
		$this->check_row( 'hdr_referrer', '', $s['hdr_referrer'], __( 'Links to other sites pass only the domain, not the page address (Referrer-Policy)', 'lds-seo' ) );
		echo '<tr><th scope="row"><label for="lds-rss">' . esc_html__( 'Feed credit line', 'lds-seo' ) . '</label></th><td><input type="text" class="large-text" id="lds-rss" name="lds[rss_footer]" value="' . esc_attr( $s['rss_footer'] ) . '"><p class="description">' . esc_html__( 'Added under each post in the RSS feed. %POSTLINK% and %BLOGLINK% become links.', 'lds-seo' ) . '</p></td></tr>';
		echo '</table>';
	}

	/**
	 * Save a settings tab. Only the fields on that tab change.
	 */
	public function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'lds-seo' ) );
		}
		check_admin_referer( 'lds_seo_save', 'lds_seo_nonce' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'titles';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized key by key in LDS_SEO_Settings::sanitize().
		$posted = isset( $_POST['lds'] ) && is_array( $_POST['lds'] ) ? wp_unslash( $_POST['lds'] ) : array();

		$current = lds_seo()->settings();
		$merged  = $current;
		foreach ( $posted as $k => $v ) {
			if ( ! array_key_exists( $k, $current ) ) {
				continue;
			}
			$merged[ $k ] = is_array( $v ) && is_array( $current[ $k ] ) && 'org_hours' !== $k ? array_merge( (array) $current[ $k ], $v ) : $v;
		}
		if ( isset( $posted['org_hours'] ) ) {
			$hours = array();
			foreach ( (array) $posted['org_hours'] as $day => $time ) {
				$hours[ ucfirst( sanitize_key( $day ) ) ] = $time;
			}
			$merged['org_hours'] = $hours;
		}
		update_option( LDS_SEO::OPTION, LDS_SEO_Settings::sanitize( $merged ), true );
		lds_seo()->flush_settings();

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '&tab=' . $tab . '&lds_msg=saved' ) );
		exit;
	}

	/**
	 * Redirects tab.
	 */
	private function render_redirects() {
		$list   = LDS_SEO_Redirects::all();
		$list[] = array(
			'from'  => '',
			'to'    => '',
			'code'  => 301,
			'match' => 'exact',
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="lds_seo_redirects">';
		wp_nonce_field( 'lds_seo_redirects', 'lds_seo_nonce' );
		echo '<p>' . esc_html__( 'From is a path on this site, like old-page/. To can be a path or a full URL. Clear a row to delete it.', 'lds-seo' ) . '</p>';
		echo '<table class="widefat striped lds-redirects"><thead><tr><th>' . esc_html__( 'From', 'lds-seo' ) . '</th><th>' . esc_html__( 'Match', 'lds-seo' ) . '</th><th>' . esc_html__( 'To', 'lds-seo' ) . '</th><th>' . esc_html__( 'Type', 'lds-seo' ) . '</th><th>' . esc_html__( 'Hits', 'lds-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $list as $i => $r ) {
			echo '<tr><td><input type="text" class="regular-text" name="r[' . (int) $i . '][from]" value="' . esc_attr( $r['from'] ) . '"></td><td><select name="r[' . (int) $i . '][match]">';
			foreach ( array(
				'exact' => __( 'Exact', 'lds-seo' ),
				'start' => __( 'Starts with', 'lds-seo' ),
				'regex' => __( 'Pattern', 'lds-seo' ),
			) as $v => $l ) {
				echo '<option value="' . esc_attr( $v ) . '"' . selected( $r['match'], $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></td><td><input type="text" class="regular-text" name="r[' . (int) $i . '][to]" value="' . esc_attr( $r['to'] ) . '"></td><td><select name="r[' . (int) $i . '][code]">';
			foreach ( array( 301, 302, 307, 410 ) as $code ) {
				echo '<option value="' . (int) $code . '"' . selected( (int) $r['code'], $code, false ) . '>' . (int) $code . '</option>';
			}
			echo '</select></td><td>' . ( '' !== $r['from'] ? (int) LDS_SEO_Redirects::hits( $r ) : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Save redirects', 'lds-seo' ) );
		echo '</form>';
	}

	/**
	 * Save redirects.
	 */
	public function save_redirects() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'lds-seo' ) );
		}
		check_admin_referer( 'lds_seo_redirects', 'lds_seo_nonce' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned in LDS_SEO_Redirects::save().
		$rows = isset( $_POST['r'] ) && is_array( $_POST['r'] ) ? wp_unslash( $_POST['r'] ) : array();
		$list = array();
		foreach ( $rows as $row ) {
			$list[] = array(
				'from'  => sanitize_text_field( (string) ( $row['from'] ?? '' ) ),
				'to'    => sanitize_text_field( (string) ( $row['to'] ?? '' ) ),
				'code'  => absint( $row['code'] ?? 301 ),
				'match' => sanitize_key( (string) ( $row['match'] ?? 'exact' ) ),
			);
		}
		LDS_SEO_Redirects::save( $list );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '&tab=redirects&lds_msg=redirects' ) );
		exit;
	}

	/**
	 * Import tab.
	 */
	private function render_import() {
		$has_rm = LDS_SEO_Importer::has_rank_math_data();
		echo '<h2>' . esc_html__( 'Import from Rank Math', 'lds-seo' ) . '</h2>';
		if ( ! $has_rm ) {
			echo '<p>' . esc_html__( 'No Rank Math data found on this site.', 'lds-seo' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Copies titles, descriptions, noindex settings and canonicals from every post and term, plus Rank Math\'s title templates, business details, verification code and redirects. Rank Math\'s own data stays untouched, so you can switch back. Fields you have already set in LDS SEO are kept.', 'lds-seo' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="lds_seo_import">';
			wp_nonce_field( 'lds_seo_import', 'lds_seo_nonce' );
			echo '<p><label><input type="checkbox" name="social" value="1"> ' . esc_html__( 'Also import per-post Facebook and Twitter overrides', 'lds-seo' ) . '</label><br><span class="description">' . esc_html__( 'Off by default. Without them, shares use each page\'s SEO title, description and featured image.', 'lds-seo' ) . '</span></p>';
			echo '<p><button class="button" name="mode" value="preview">' . esc_html__( 'Preview import', 'lds-seo' ) . '</button> ';
			echo '<button class="button button-primary" name="mode" value="run">' . esc_html__( 'Run import', 'lds-seo' ) . '</button></p></form>';
		}
		$log = get_option( 'lds_seo_import_log', array() );
		if ( $log ) {
			echo '<h2>' . esc_html__( 'Last run', 'lds-seo' ) . '</h2><pre class="lds-log">' . esc_html( implode( "\n", (array) $log ) ) . '</pre>';
		}
	}

	/**
	 * Run or preview the import.
	 */
	public function import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'lds-seo' ) );
		}
		check_admin_referer( 'lds_seo_import', 'lds_seo_nonce' );
		$run    = isset( $_POST['mode'] ) && 'run' === sanitize_key( wp_unslash( $_POST['mode'] ) );
		$social = ! empty( $_POST['social'] );
		$log    = ( new LDS_SEO_Importer() )->run( ! $run, $social );
		update_option( 'lds_seo_import_log', $log, false );
		lds_seo()->flush_settings();
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '&tab=import&lds_msg=' . ( $run ? 'imported' : 'previewed' ) ) );
		exit;
	}
}
