<?php
/**
 * Plugin Name:       ShivWeb Image Gallery
 * Description:       A fast lightbox and extra gallery layouts for the core Image and Gallery blocks. No jQuery, no external libraries.
 * Version:           1.0.0
 * Requires at least: 7.1
 * Requires PHP:      8.2
 * Author:            ShivWeb
 * Author URI:        https://profiles.wordpress.org/shivweb/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       shivweb-image-gallery
 * Domain Path:       /languages
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

defined( 'ABSPATH' ) || exit;

define( 'SHIVWEB_IG_VERSION', '1.0.0' );
define( 'SHIVWEB_IG_FILE', __FILE__ );
define( 'SHIVWEB_IG_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHIVWEB_IG_URL', plugin_dir_url( __FILE__ ) );

/*
 * Maps ShivWeb\ImageGallery\Some_Class to includes/class-some-class.php.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = __NAMESPACE__ . '\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$file = SHIVWEB_IG_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', substr( $class_name, strlen( $prefix ) ) ) ) . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( __NAMESPACE__ . '\Settings', 'install' ) );

add_action( 'plugins_loaded', array( __NAMESPACE__ . '\Plugin', 'boot' ) );
