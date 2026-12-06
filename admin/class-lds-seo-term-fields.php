<?php
/**
 * SEO fields on category, tag and other term edit screens.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Title, description and noindex per term.
 */
class LDS_SEO_Term_Fields {

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	/**
	 * Attach to each public taxonomy.
	 */
	public function register() {
		foreach ( array_keys( LDS_SEO_Admin::taxonomies() ) as $tax ) {
			add_action( "{$tax}_edit_form_fields", array( $this, 'render' ), 20 );
			add_action( "edited_{$tax}", array( $this, 'save' ) );
		}
	}

	/**
	 * Render.
	 *
	 * @param WP_Term $term Term.
	 */
	public function render( $term ) {
		$m = LDS_SEO_Context::term_meta( $term->term_id );
		wp_nonce_field( 'lds_seo_term', 'lds_seo_term_nonce' );
		?>
		<tr class="form-field"><th scope="row"><label for="lds-seo-title"><?php esc_html_e( 'SEO title', 'lds-seo' ); ?></label></th>
		<td><input type="text" id="lds-seo-title" name="lds_seo[title]" value="<?php echo esc_attr( $m['title'] ); ?>"></td></tr>
		<tr class="form-field"><th scope="row"><label for="lds-seo-desc"><?php esc_html_e( 'Meta description', 'lds-seo' ); ?></label></th>
		<td><textarea id="lds-seo-desc" name="lds_seo[desc]" rows="3"><?php echo esc_textarea( $m['desc'] ); ?></textarea></td></tr>
		<tr class="form-field"><th scope="row"><?php esc_html_e( 'Search engines', 'lds-seo' ); ?></th>
		<td><label><input type="checkbox" name="lds_seo[noindex]" value="1" <?php checked( $m['noindex'] ); ?>> <?php esc_html_e( 'Hide this archive from search engines', 'lds-seo' ); ?></label></td></tr>
		<?php
	}

	/**
	 * Save.
	 *
	 * @param int $term_id Term ID.
	 */
	public function save( $term_id ) {
		if ( ! isset( $_POST['lds_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lds_seo_term_nonce'] ) ), 'lds_seo_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per field below.
		$in     = isset( $_POST['lds_seo'] ) && is_array( $_POST['lds_seo'] ) ? wp_unslash( $_POST['lds_seo'] ) : array();
		$fields = array(
			LDS_SEO_Context::META_TITLE   => sanitize_text_field( (string) ( $in['title'] ?? '' ) ),
			LDS_SEO_Context::META_DESC    => sanitize_textarea_field( (string) ( $in['desc'] ?? '' ) ),
			LDS_SEO_Context::META_NOINDEX => empty( $in['noindex'] ) ? '' : '1',
		);
		foreach ( $fields as $key => $value ) {
			if ( '' === $value ) {
				delete_term_meta( $term_id, $key );
			} else {
				update_term_meta( $term_id, $key, $value );
			}
		}
	}
}
