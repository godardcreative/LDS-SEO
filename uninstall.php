<?php
/**
 * Uninstall. Removes settings and redirects; keeps per-post SEO fields so a
 * reinstall picks up where it left off. Delete those by hand if wanted.
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die;
}

delete_option( 'lds_seo_settings' );
delete_option( 'lds_seo_redirects' );
delete_option( 'lds_seo_redirect_hits' );
delete_option( 'lds_seo_import_log' );
