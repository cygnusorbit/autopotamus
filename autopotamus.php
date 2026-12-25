<?php
/**
 * Plugin Name:       Autopotamus
 * Description:       AI-powered self SEO ranking plugin: automated niche articles, competitor analysis, images and lead capture.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            1Hotdesigns
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       autopotamus
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'AUTOPOTAMUS_VERSION' ) ) {
	return;
}

define( 'AUTOPOTAMUS_VERSION', '0.1.0' );
define( 'AUTOPOTAMUS_API_VERSION', 1 );
define( 'AUTOPOTAMUS_FILE', __FILE__ );
define( 'AUTOPOTAMUS_DIR', plugin_dir_path( __FILE__ ) );
define( 'AUTOPOTAMUS_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Autopotamus needs PHP 8.1 or newer.', 'autopotamus' ) . '</p></div>';
		}
	);
	return;
}

require_once AUTOPOTAMUS_DIR . 'core/Autoloader.php';
\Autopotamus\Core\Autoloader::register( AUTOPOTAMUS_DIR );

// Bundled translations (languages/). Priority 0: modules start at init 5.
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'autopotamus', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	0
);

register_activation_hook( __FILE__, array( '\Autopotamus\Core\Plugin', 'activate' ) );
add_action( 'plugins_loaded', array( '\Autopotamus\Core\Plugin', 'boot' ), 5 );
