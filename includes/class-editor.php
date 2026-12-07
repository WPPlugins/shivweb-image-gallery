<?php
/**
 * Block editor integration: the Lightbox panel in the block sidebar.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the block attribute and the editor script.
 */
final class Editor {

	/**
	 * Block attribute that stores the per block choice. Missing means
	 * "follow the gallery, Enlarge on click or the site wide setting".
	 */
	const ATTRIBUTE = 'swigLightbox';

	const HANDLE = 'shivweb-ig-editor';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'register_block_type_args', array( __CLASS__, 'add_attribute' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'hide_core_option' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_backup_files' ) );
	}

	/**
	 * Adds the attribute to core/image and core/gallery on the server too,
	 * so REST validation and server side rendering know it.
	 *
	 * @param array  $args Block type arguments.
	 * @param string $name Block name.
	 * @return array
	 */
	public static function add_attribute( $args, $name ) {
		if ( 'core/image' === $name || 'core/gallery' === $name ) {
			$args['attributes'][ self::ATTRIBUTE ] = array( 'type' => 'boolean' );
		}

		return $args;
	}

	/**
	 * Adds the files an image had before it was edited in the media library
	 * to its REST data, for people who can edit it. A post can still show
	 * such a file, and the server counts it as the image's own (see
	 * Lightbox::library_id()). The Lightbox panel needs the list to say the
	 * same. Only the edit context has it, so the old file names stay private.
	 */
	public static function register_backup_files() {
		register_rest_field(
			'attachment',
			'swig_backup_files',
			array(
				'get_callback' => array( __CLASS__, 'backup_files' ),
				'schema'       => array(
					'description' => __( 'Addresses of the files from before the image was edited.', 'shivweb-image-gallery' ),
					'type'        => 'array',
					'items'       => array(
						'type'   => 'string',
						'format' => 'uri',
					),
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}

	/**
	 * The addresses of an image's files from before it was edited, built the
	 * way Lightbox::own_file_urls() builds them.
	 *
	 * @param array $data Attachment data prepared for the response.
	 * @return string[]
	 */
	public static function backup_files( $data ) {
		$id  = is_array( $data ) && isset( $data['id'] ) ? Util::id( $data['id'] ) : 0;
		$url = $id > 0 && wp_attachment_is_image( $id ) ? wp_get_attachment_url( $id ) : false;

		if ( ! is_string( $url ) || '' === $url ) {
			return array();
		}

		$old    = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
		$folder = substr( $url, 0, strrpos( $url, '/' ) + 1 );
		$files  = array();

		foreach ( is_array( $old ) ? $old : array() as $size ) {
			if ( is_array( $size ) && isset( $size['file'] ) && is_string( $size['file'] ) && '' !== $size['file'] ) {
				$files[] = $folder . $size['file'];
			}
		}

		return array_values( array_unique( $files ) );
	}

	/**
	 * Hides core's Enlarge on click option. Our panel replaces it, and two
	 * controls for one lightbox would only confuse. Images that already
	 * use Enlarge on click keep opening in our lightbox.
	 *
	 * @param \WP_Theme_JSON_Data $theme_json Theme layer of theme.json.
	 * @return \WP_Theme_JSON_Data
	 */
	public static function hide_core_option( $theme_json ) {
		return $theme_json->update_with(
			array(
				'version'  => 3,
				'settings' => array(
					'blocks' => array(
						'core/image' => array(
							'lightbox' => array( 'allowEditing' => false ),
						),
					),
				),
			)
		);
	}

	/**
	 * Loads the editor script with the site wide settings it needs to show
	 * what a block does when nobody has chosen yet.
	 */
	public static function enqueue() {
		$file = SHIVWEB_IG_DIR . 'build/editor.asset.php';

		if ( ! is_readable( $file ) ) {
			return;
		}

		$asset = require $file;

		wp_enqueue_script(
			self::HANDLE,
			SHIVWEB_IG_URL . 'build/editor.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_add_inline_script(
			self::HANDLE,
			'window.swigEditor = ' . wp_json_encode(
				array(
					'sitewide'   => ! empty( Settings::get( 'lightbox' )['sitewide'] ),
					'minSize'    => Lightbox::min_size(),
					'gallery'    => Settings::get( 'gallery' ),
					// The choices and limits the server checks saved values against.
					'schema'     => Settings::schema()['gallery'],
					'attributes' => self::own_attributes(),
				)
			) . ';',
			'before'
		);

		wp_set_script_translations( self::HANDLE, 'shivweb-image-gallery' );
	}

	/**
	 * The attributes the plugin registered on core/image and core/gallery,
	 * read back from the block types, so the editor script uses the same
	 * list. The editor gets them from the server only for the current
	 * version of each block. The script adds them to the older versions
	 * too, so a block that core upgrades on load keeps them.
	 *
	 * @return array Attribute types by block name and attribute name.
	 */
	private static function own_attributes() {
		$registry   = \WP_Block_Type_Registry::get_instance();
		$attributes = array();

		foreach ( array( 'core/image', 'core/gallery' ) as $name ) {
			$type = $registry->get_registered( $name );
			$own  = array();

			foreach ( $type && is_array( $type->attributes ) ? $type->attributes : array() as $key => $schema ) {
				if ( 0 === strpos( $key, 'swig' ) && is_array( $schema ) && isset( $schema['type'] ) ) {
					$own[ $key ] = array( 'type' => $schema['type'] );
				}
			}

			$attributes[ $name ] = (object) $own;
		}

		return $attributes;
	}
}
