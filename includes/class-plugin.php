<?php
/**
 * Wires every part of the plugin to WordPress.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Registers all hooks. Runs once on plugins_loaded.
	 */
	public static function boot() {
		Settings::init();

		// Installed from the source code without the built files, no script
		// or style could load. Leave every image and gallery as WordPress
		// renders it, and say why.
		if ( ! is_readable( SHIVWEB_IG_DIR . 'build/loader.asset.php' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_build_notice' ) );
			return;
		}

		Assets::init();
		Compat::init();
		Lightbox::init();
		Editor::init();
		Layouts::init();

		if ( is_admin() ) {
			Admin::init();
		}
	}

	/**
	 * Tells administrators why the plugin does nothing.
	 */
	public static function missing_build_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'ShivWeb Image Gallery is missing its built files, so it leaves your images and galleries as they are. Install it from WordPress.org, or run npm run build in its folder.', 'shivweb-image-gallery' )
		);
	}
}
