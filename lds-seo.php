<?php
/**
 * Plugin Name:       LDS SEO
 * Plugin URI:        https://limantourdesign.com/
 * Description:       Titles, descriptions, social tags, schema, sitemaps and redirects, with a one-time import from Rank Math.
 * Version:           0.1.0
 * Author:            Godard Creative
 * Author URI:        https://godardcreative.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       lds-seo
 * Domain Path:       /languages
 * Requires at least: 6.4
 * Requires PHP:      8.0
 *
 * @package LDS_SEO
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

define( 'LDS_SEO_VERSION', '0.1.0' );
define( 'LDS_SEO_FILE', __FILE__ );
define( 'LDS_SEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'LDS_SEO_URL', plugin_dir_url( __FILE__ ) );

require_once LDS_SEO_PATH . 'includes/class-lds-seo.php';

register_activation_hook( __FILE__, array( 'LDS_SEO', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LDS_SEO', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'LDS_SEO', 'instance' ) );

/**
 * Shorthand for the plugin instance.
 *
 * @return LDS_SEO
 */
function lds_seo() {
	return LDS_SEO::instance();
}
