<?php
/**
 * The SEO box on the post editor.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Title, description, preview, noindex, canonical and share overrides.
 */
class LDS_SEO_Metabox {

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
	}

	/**
	 * Add the box to every public post type.
	 */
	public function add() {
		foreach ( array_keys( LDS_SEO_Admin::post_types() ) as $type ) {
			add_meta_box( 'lds-seo', __( 'SEO', 'lds-seo' ), array( $this, 'render' ), $type, 'normal', 'high' );
		}
	}

	/**
	 * Render.
	 *
	 * @param WP_Post $post Post.
	 */
	public function render( $post ) {
		wp_nonce_field( 'lds_seo_meta', 'lds_seo_meta_nonce' );
		$m       = LDS_SEO_Context::post_meta( $post->ID );
		$s       = lds_seo()->settings();
		$tpl     = $s['title_pt'][ $post->post_type ] ?? '%title% %page% %sep% %sitename%';
		$dtpl    = $s['desc_pt'][ $post->post_type ] ?? '%excerpt%';
		$ctx     = array( 'post' => $post );
		$def_t   = LDS_SEO_Vars::replace( $tpl, $ctx );
		$def_d   = LDS_SEO_Vars::replace( $dtpl, $ctx );
		$shown_t = '' !== $m['title'] ? LDS_SEO_Vars::replace( $m['title'], $ctx ) : $def_t;
		$shown_d = '' !== $m['desc'] ? LDS_SEO_Vars::replace( $m['desc'], $ctx ) : $def_d;
		$url     = get_permalink( $post );
		$img_url = $m['og_image'] ? wp_get_attachment_image_url( $m['og_image'], 'medium' ) : '';
		?>
		<div class="lds-seo-box">
			<div class="lds-preview" aria-hidden="true">
				<div class="lds-preview-url"><?php echo esc_html( $url ? $url : home_url( '/' ) ); ?></div>
				<div class="lds-preview-title" data-default="<?php echo esc_attr( $def_t ); ?>"><?php echo esc_html( $shown_t ); ?></div>
				<div class="lds-preview-desc" data-default="<?php echo esc_attr( $def_d ); ?>"><?php echo esc_html( $shown_d ); ?></div>
			</div>

			<p><label for="lds-seo-title"><strong><?php esc_html_e( 'SEO title', 'lds-seo' ); ?></strong> <span class="lds-count" data-for="lds-seo-title" data-max="60"></span></label>
			<input type="text" class="widefat" id="lds-seo-title" name="lds_seo[title]" value="<?php echo esc_attr( $m['title'] ); ?>" placeholder="<?php echo esc_attr( $def_t ); ?>"></p>

			<p><label for="lds-seo-desc"><strong><?php esc_html_e( 'Meta description', 'lds-seo' ); ?></strong> <span class="lds-count" data-for="lds-seo-desc" data-max="160"></span></label>
			<textarea class="widefat" rows="3" id="lds-seo-desc" name="lds_seo[desc]" placeholder="<?php echo esc_attr( $def_d ); ?>"><?php echo esc_textarea( $m['desc'] ); ?></textarea></p>

			<details>
				<summary><?php esc_html_e( 'Advanced', 'lds-seo' ); ?></summary>
				<p><label><input type="checkbox" name="lds_seo[noindex]" value="1" <?php checked( $m['noindex'] ); ?>> <?php esc_html_e( 'Hide this page from search engines (noindex) and leave it out of the sitemap', 'lds-seo' ); ?></label></p>
				<p><label for="lds-seo-canonical"><?php esc_html_e( 'Canonical URL', 'lds-seo' ); ?></label>
				<input type="url" class="widefat" id="lds-seo-canonical" name="lds_seo[canonical]" value="<?php echo esc_attr( $m['canonical'] ); ?>" placeholder="<?php echo esc_attr( $url ); ?>"></p>
			</details>

			<details>
				<summary><?php esc_html_e( 'Social sharing', 'lds-seo' ); ?></summary>
				<p><label for="lds-seo-og-title"><?php esc_html_e( 'Share title', 'lds-seo' ); ?></label>
				<input type="text" class="widefat" id="lds-seo-og-title" name="lds_seo[og_title]" value="<?php echo esc_attr( $m['og_title'] ); ?>" placeholder="<?php esc_attr_e( 'Same as the SEO title', 'lds-seo' ); ?>"></p>
				<p><label for="lds-seo-og-desc"><?php esc_html_e( 'Share description', 'lds-seo' ); ?></label>
				<textarea class="widefat" rows="2" id="lds-seo-og-desc" name="lds_seo[og_desc]" placeholder="<?php esc_attr_e( 'Same as the meta description', 'lds-seo' ); ?>"><?php echo esc_textarea( $m['og_desc'] ); ?></textarea></p>
				<p><?php esc_html_e( 'Share image', 'lds-seo' ); ?><br>
				<input type="hidden" id="lds-seo-og-image" name="lds_seo[og_image]" value="<?php echo esc_attr( $m['og_image'] ? (string) $m['og_image'] : '' ); ?>">
				<img class="lds-og-thumb" src="<?php echo esc_url( (string) $img_url ); ?>" alt="" <?php echo $img_url ? '' : 'hidden'; ?>>
				<button type="button" class="button lds-pick-image"><?php esc_html_e( 'Choose image', 'lds-seo' ); ?></button>
				<button type="button" class="button-link lds-clear-image" <?php echo $img_url ? '' : 'hidden'; ?>><?php esc_html_e( 'Use the featured image', 'lds-seo' ); ?></button></p>
			</details>
		</div>
		<?php
	}

	/**
	 * Save. Empty fields are deleted so defaults apply.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save( $post_id, $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature of save_post.
		if ( ! isset( $_POST['lds_seo_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lds_seo_meta_nonce'] ) ), 'lds_seo_meta' ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per field below.
		$in = isset( $_POST['lds_seo'] ) && is_array( $_POST['lds_seo'] ) ? wp_unslash( $_POST['lds_seo'] ) : array();

		$fields = array(
			LDS_SEO_Context::META_TITLE     => sanitize_text_field( (string) ( $in['title'] ?? '' ) ),
			LDS_SEO_Context::META_DESC      => sanitize_textarea_field( (string) ( $in['desc'] ?? '' ) ),
			LDS_SEO_Context::META_NOINDEX   => empty( $in['noindex'] ) ? '' : '1',
			LDS_SEO_Context::META_CANONICAL => esc_url_raw( (string) ( $in['canonical'] ?? '' ) ),
			LDS_SEO_Context::META_OG_TITLE  => sanitize_text_field( (string) ( $in['og_title'] ?? '' ) ),
			LDS_SEO_Context::META_OG_DESC   => sanitize_textarea_field( (string) ( $in['og_desc'] ?? '' ) ),
			LDS_SEO_Context::META_OG_IMAGE  => absint( $in['og_image'] ?? 0 ) ? (string) absint( $in['og_image'] ) : '',
		);
		foreach ( $fields as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}
}
