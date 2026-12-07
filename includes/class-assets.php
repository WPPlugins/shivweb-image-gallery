<?php
/**
 * Front end assets. Nothing loads unless a rendered block asks for it.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

defined( 'ABSPATH' ) || exit;

/**
 * Registers built files and prints the front end config.
 *
 * Rules that keep the plugin working with caching and optimization plugins:
 *
 * 1. Output never varies per visitor: no nonces, cookies or REST calls on the
 *    front end, so any cached copy of a page is correct for everyone.
 * 2. Config goes in one application/json block. Delay JS, defer and combine
 *    features only touch JavaScript types, so the data survives them. Slashes
 *    stay unescaped so CDN rewriters can still match every URL, except where
 *    they would look like a JavaScript comment to an inline minifier.
 * 3. The loader never works out file URLs from its own script tag, because
 *    minify and combine features move it into another file.
 */
final class Assets {

	const LOADER = 'shivweb-ig-loader';

	const CAROUSEL = 'shivweb-ig-carousel';

	const CONFIG_ID = 'swig-config';

	/**
	 * Features requested by blocks rendered on this page.
	 *
	 * @var array
	 */
	private static $requested = array();

	/**
	 * Registers hooks.
	 */
	public static function init() {
		// The scripts are registered by request(), when the first block asks
		// for them. Touching the script registry on init would stop
		// WordPress from combining the scripts and styles of the login page.
		// Footer scripts print at priority 10 of this hook. Printing just before
		// them counts every block rendered earlier in wp_footer too.
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'print_config' ), 9 );
	}

	/**
	 * Registers the loader and carousel scripts. Both are deferred and
	 * only enqueued by a block that needs them. Block themes render blocks
	 * before wp_enqueue_scripts fires, so request() registers them itself.
	 *
	 * The carousel is a script module marked for client side navigation, so
	 * a Query Loop that changes pages without a reload loads it for the
	 * carousels it brings in.
	 */
	public static function register() {
		$carousel = self::asset( 'carousel' );

		if ( $carousel ) {
			wp_register_script_module( self::CAROUSEL, SHIVWEB_IG_URL . 'build/carousel.js', array(), $carousel['version'], array( 'in_footer' => true ) );
			wp_interactivity()->add_client_navigation_support_to_script_module( self::CAROUSEL );
		}

		$scripts = array(
			self::LOADER => 'loader',
		);

		foreach ( $scripts as $handle => $name ) {
			$asset = self::asset( $name );

			if ( ! $asset ) {
				continue;
			}

			wp_register_script(
				$handle,
				SHIVWEB_IG_URL . 'build/' . $name . '.js',
				$asset['dependencies'],
				$asset['version'],
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * Called while a block renders to load a feature on this page only.
	 *
	 * @param string $feature Feature name, for example 'lightbox'.
	 */
	public static function request( $feature ) {
		self::$requested[ $feature ] = true;

		if ( ! wp_script_is( self::LOADER, 'registered' ) ) {
			self::register();
		}

		if ( 'lightbox' === $feature ) {
			wp_enqueue_script( self::LOADER );
		}

		if ( 'carousel' === $feature ) {
			wp_enqueue_script_module( self::CAROUSEL );
		}
	}

	/**
	 * Whether a rendered block asked for a feature.
	 *
	 * @param string $feature Feature name.
	 * @return bool
	 */
	public static function is_requested( $feature ) {
		return ! empty( self::$requested[ $feature ] );
	}

	/**
	 * Prints the config block, only on pages that use the lightbox. The
	 * carousel reads nothing from it: its labels are in its own markup.
	 */
	public static function print_config() {
		if ( ! self::is_requested( 'lightbox' ) ) {
			return;
		}

		// Strings travel in the config so the lightbox needs no wp-i18n script.
		$config = array(
			'lightbox' => Settings::get( 'lightbox' ),
			'assets'   => (object) self::lightbox_urls(),
			'i18n'     => array(
				'dialog'         => __( 'Enlarged image', 'shivweb-image-gallery' ),
				'loadError'      => __( 'This image could not be loaded.', 'shivweb-image-gallery' ),
				'openFile'       => __( 'Open the image file', 'shivweb-image-gallery' ),
				'close'          => __( 'Close', 'shivweb-image-gallery' ),
				'previous'       => __( 'Previous image', 'shivweb-image-gallery' ),
				'next'           => __( 'Next image', 'shivweb-image-gallery' ),
				'zoomIn'         => __( 'Zoom in', 'shivweb-image-gallery' ),
				'zoomOut'        => __( 'Zoom out', 'shivweb-image-gallery' ),
				'fullscreen'     => __( 'Full screen', 'shivweb-image-gallery' ),
				'exitFullscreen' => __( 'Exit full screen', 'shivweb-image-gallery' ),
				'download'       => __( 'Download image', 'shivweb-image-gallery' ),
				'play'           => __( 'Start slideshow', 'shivweb-image-gallery' ),
				'pause'          => __( 'Pause slideshow', 'shivweb-image-gallery' ),
				/* translators: 1: Current image number, 2: Total number of images. */
				'position'       => __( 'Image %1$s of %2$s', 'shivweb-image-gallery' ),
				/* translators: %1$s: Image number. */
				'goTo'           => __( 'Show image %1$s', 'shivweb-image-gallery' ),
			),
		);

		$attributes = array(
			'type' => 'application/json',
			'id'   => self::CONFIG_ID,
		);

		// The key of this render's lightbox links. See Lightbox::key().
		if ( Lightbox::has_key() ) {
			$attributes['data-swig-key'] = Lightbox::key();
		}

		$json = wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		// Inline minify features, such as Cache Enabler's, strip what looks
		// like a JavaScript comment from every script element, this one too.
		// A slash next to a star, and the first of two slashes unless they
		// follow a colon or a quote as in https:// or //cdn, is written as
		// \u002f, which reads back the same. The other slashes stay plain.
		$json = preg_replace( '~/(?=\*)|(?<=\*)/|(?<![:"])/(?=/)~', '\\u002f', (string) $json );

		wp_print_inline_script_tag( $json, $attributes );
	}

	/**
	 * URLs of the on demand lightbox files, with their content hash
	 * as the version so browser and CDN caches only break on real changes.
	 *
	 * @return array
	 */
	private static function lightbox_urls() {
		$lightbox = self::asset( 'lightbox' );

		if ( ! $lightbox ) {
			return array();
		}

		$urls = array(
			'js' => Compat::cdn_url( add_query_arg( 'ver', $lightbox['version'], SHIVWEB_IG_URL . 'build/lightbox.js' ), 'js' ),
		);

		$css = is_rtl() ? 'build/lightbox-rtl.css' : 'build/lightbox.css';

		if ( is_readable( SHIVWEB_IG_DIR . $css ) ) {
			$urls['css'] = Compat::cdn_url( add_query_arg( 'ver', $lightbox['version'], SHIVWEB_IG_URL . $css ), 'css' );
		}

		return $urls;
	}

	/**
	 * Reads the dependency and version file the build writes next to each script.
	 *
	 * @param string $name Entry name.
	 * @return array|null Null when the file has not been built.
	 */
	private static function asset( $name ) {
		$file = SHIVWEB_IG_DIR . 'build/' . $name . '.asset.php';

		if ( ! is_readable( $file ) ) {
			return null;
		}

		$asset = require $file;

		return array(
			'dependencies' => isset( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
			'version'      => isset( $asset['version'] ) ? $asset['version'] : SHIVWEB_IG_VERSION,
		);
	}
}
