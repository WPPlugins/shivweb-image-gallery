<?php
/**
 * Global plugin settings, stored in one autoloaded option.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

defined( 'ABSPATH' ) || exit;

/**
 * Settings registry. The schema is the single source of truth for defaults
 * and sanitization, so a setting cannot exist without both.
 */
final class Settings {

	const OPTION = 'shivweb_ig_settings';

	/**
	 * The plugin version that last set up this site.
	 */
	const VERSION_OPTION = 'shivweb_ig_version';

	/**
	 * 1 from the first time the plugin sets a site up until the welcome
	 * notice is used up, then 0. See Admin::welcome_notice().
	 */
	const NOTICE_OPTION = 'shivweb_ig_notice';

	/**
	 * Settings for this request, merged with defaults.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * True while maybe_upgrade() stores the default settings.
	 *
	 * @var bool
	 */
	private static $storing_defaults = false;

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );

		// Activation does not run on updates, and on a network it runs on one
		// site only, so each site also sets itself up on its first request.
		// Before other code on init reads the settings.
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 1 );

		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'delete_option_' . self::OPTION, array( __CLASS__, 'flush' ) );

		// Code that switches between the sites of a network reads each
		// site's own settings.
		add_action( 'switch_blog', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Setting groups, keys, types and limits.
	 *
	 * @return array
	 */
	public static function schema() {
		return array(
			'lightbox' => array(
				// On by default: every Image and Gallery block, new and old,
				// opens in the lightbox unless its own panel says otherwise.
				'sitewide'        => array(
					'type'    => 'bool',
					'default' => true,
				),
				'loop'            => array(
					'type'    => 'bool',
					'default' => true,
				),
				'animation'       => array(
					'type'    => 'enum',
					'default' => 'zoom',
					'choices' => array( 'zoom', 'fade', 'none' ),
				),
				'overlay_color'   => array(
					'type'    => 'color',
					'default' => '#000000',
				),
				'overlay_opacity' => array(
					'type'    => 'int',
					'default' => 90,
					'min'     => 0,
					'max'     => 100,
				),
				'captions'        => array(
					'type'    => 'bool',
					'default' => true,
				),
				'counter'         => array(
					'type'    => 'bool',
					'default' => true,
				),
				'zoom'            => array(
					'type'    => 'bool',
					'default' => true,
				),
				'fullscreen'      => array(
					'type'    => 'bool',
					'default' => true,
				),
				'download'        => array(
					'type'    => 'bool',
					'default' => false,
				),
				'deep_link'       => array(
					'type'    => 'bool',
					'default' => false,
				),
				'thumbnails'      => array(
					'type'    => 'bool',
					'default' => false,
				),
				'slideshow'       => array(
					'type'    => 'bool',
					'default' => false,
				),
				// Seconds between slides.
				'slideshow_delay' => array(
					'type'    => 'int',
					'default' => 4,
					'min'     => 1,
					'max'     => 20,
				),
			),
			'gallery'  => array(
				'hover_effect'         => array(
					'type'    => 'enum',
					'default' => 'none',
					'choices' => array( 'none', 'zoom', 'fade' ),
				),
				// Overlay is how core shows gallery captions, so a fresh
				// install changes nothing on existing galleries.
				'caption_style'        => array(
					'type'    => 'enum',
					'default' => 'overlay',
					'choices' => array( 'overlay', 'bar', 'below' ),
				),
				'caption_visibility'   => array(
					'type'    => 'enum',
					'default' => 'always',
					'choices' => array( 'always', 'hover', 'hide-on-hover' ),
				),
				'justified_row_height' => array(
					'type'    => 'int',
					'default' => 240,
					'min'     => 80,
					'max'     => 600,
				),
			),
		);
	}

	/**
	 * Default values for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array();

		foreach ( self::schema() as $group => $fields ) {
			foreach ( $fields as $key => $field ) {
				$defaults[ $group ][ $key ] = $field['default'];
			}
		}

		return $defaults;
	}

	/**
	 * Returns one group of settings, or all of them.
	 *
	 * @param string|null $group Group name, for example 'lightbox'.
	 * @return array
	 */
	public static function get( $group = null ) {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = self::sanitize( is_array( $stored ) ? $stored : array() );
		}

		if ( null === $group ) {
			return self::$cache;
		}

		return isset( self::$cache[ $group ] ) ? self::$cache[ $group ] : array();
	}

	/**
	 * Registers the option so core validates every save through sanitize().
	 *
	 * No default here: get() fills in the defaults itself. A registered
	 * default equal to the stored row makes update_option() add the option
	 * instead of updating it, which skips the update hook that clears page
	 * caches.
	 */
	public static function register() {
		register_setting(
			'shivweb_ig',
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Cleans raw input. Unknown keys are dropped and missing keys get defaults.
	 *
	 * @param mixed $input Raw settings.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array();

		foreach ( self::schema() as $group => $fields ) {
			$values = isset( $input[ $group ] ) && is_array( $input[ $group ] ) ? $input[ $group ] : array();

			foreach ( $fields as $key => $field ) {
				$clean[ $group ][ $key ] = array_key_exists( $key, $values )
					? self::sanitize_value( $values[ $key ], $field )
					: $field['default'];
			}
		}

		return $clean;
	}

	/**
	 * Cleans one value against its schema entry.
	 *
	 * @param mixed $value Raw value.
	 * @param array $field Schema entry.
	 * @return mixed
	 */
	private static function sanitize_value( $value, array $field ) {
		switch ( $field['type'] ) {
			case 'bool':
				return rest_sanitize_boolean( $value );

			case 'int':
				// Clamped before the cast: PHP 8.5 warns when it casts a
				// number too large for an int.
				if ( ! is_numeric( $value ) || is_nan( (float) $value ) ) {
					return $field['default'];
				}
				return (int) max( $field['min'], min( $field['max'], (float) $value ) );

			case 'enum':
				return in_array( $value, $field['choices'], true ) ? $value : $field['default'];

			case 'color':
				$color = sanitize_hex_color( is_string( $value ) ? $value : '' );

				if ( ! $color ) {
					return $field['default'];
				}

				// The colour field on the settings page can only show #rrggbb,
				// and shows black for #fff.
				if ( 4 === strlen( $color ) ) {
					$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
				}

				return strtolower( $color );
		}

		return $field['default'];
	}

	/**
	 * Clears the per request cache after the option changes.
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Sets this site up on activation.
	 */
	public static function install() {
		self::maybe_upgrade();
	}

	/**
	 * Whether maybe_upgrade() is storing the default settings, which change
	 * no page.
	 *
	 * @return bool
	 */
	public static function is_storing_defaults() {
		return self::$storing_defaults;
	}

	/**
	 * Sets up a site the first time this version runs on it: a new install,
	 * an update, or a site of a network where the plugin was activated for
	 * every site. Nothing happens when this version or a newer one already
	 * did it. Reading the version costs no query: it is autoloaded.
	 */
	public static function maybe_upgrade() {
		$version = get_option( self::VERSION_OPTION, '' );
		$version = is_string( $version ) ? $version : '';

		if ( '' !== $version && version_compare( $version, SHIVWEB_IG_VERSION, '>=' ) ) {
			return;
		}

		// Stored and autoloaded, so reading the settings never costs a
		// database query of its own. A stored row is never replaced.
		if ( false === get_option( self::OPTION ) ) {
			self::$storing_defaults = true;
			add_option( self::OPTION, self::defaults(), '', true );
			self::$storing_defaults = false;
		}

		// A site set up for the first time asks for the welcome notice, once:
		// add_option() does nothing when the option exists, so it never comes
		// back, also not after deactivating and activating again. Only
		// deleting the plugin removes it.
		if ( '' === $version ) {
			add_option( self::NOTICE_OPTION, 1, '', true );
		}

		// One time steps of later versions go here, oldest first, each run
		// when version_compare( $version, 'x.y.z', '<' ). They read the raw
		// option, before sanitize() drops renamed keys. An empty $version
		// means a site set up before versions were stored, so by 1.0.0 or
		// earlier code.

		update_option( self::VERSION_OPTION, SHIVWEB_IG_VERSION, true );
	}
}
