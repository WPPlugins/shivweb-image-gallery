<?php
/**
 * Small helpers shared by the plugin's classes.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

defined( 'ABSPATH' ) || exit;

/**
 * Helpers that read values the plugin cannot trust to have the right type.
 */
final class Util {

	/**
	 * A width or height in pixels, from attachment metadata or an attribute.
	 * Damaged data can hold text, an array or a huge number, so anything
	 * that is not a plain positive number gives 0, which callers read as
	 * "size unknown".
	 *
	 * @param mixed $value Value to read.
	 * @return int Pixels, or 0.
	 */
	public static function size( $value ) {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) ) {
			return 0;
		}

		$value = (float) $value;

		return is_finite( $value ) && $value >= 1 && $value <= 100000 ? (int) $value : 0;
	}

	/**
	 * A post ID from a block attribute or an HTML attribute. Saved content
	 * can hold any number, and casting a huge one warns on PHP 8.5.
	 *
	 * @param mixed $value Value to read.
	 * @return int The ID, or 0.
	 */
	public static function id( $value ) {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		if ( ! is_float( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) ) {
			return 0;
		}

		$value = (float) $value;

		return is_finite( $value ) && $value >= 1 && $value < PHP_INT_MAX ? (int) $value : 0;
	}

	/**
	 * Width and height of the file an img tag shows, found by its file name
	 * among the attachment's files: the full size, the original of a big
	 * upload, each size, and the files from before an edit in the media
	 * library. A cropped size, such as a square thumbnail, has its own
	 * shape. Like core's wp_image_src_get_dimensions(), without its notices
	 * on damaged metadata. A name that is none of these still tells the
	 * shape when it ends in a size, or is the full size in another format.
	 *
	 * @param int   $id  Attachment ID.
	 * @param mixed $src The img src.
	 * @return int[]|null Width and height, or null when the file is not one
	 *                    of the attachment's or its size is unknown.
	 */
	public static function shown_size( $id, $src ) {
		$meta = wp_get_attachment_metadata( $id );
		$path = is_string( $src ) ? wp_parse_url( $src, PHP_URL_PATH ) : null;
		$name = is_string( $path ) ? wp_basename( rawurldecode( $path ) ) : '';

		if ( ! is_array( $meta ) || '' === $name ) {
			return null;
		}

		$full = isset( $meta['file'] ) && is_string( $meta['file'] ) ? wp_basename( $meta['file'] ) : '';

		// The original of a big upload has the shape of its scaled copy.
		if ( $name === $full || ( isset( $meta['original_image'] ) && $name === $meta['original_image'] ) ) {
			return self::dimensions( $meta );
		}

		$sizes = isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array();
		$old   = get_post_meta( $id, '_wp_attachment_backup_sizes', true );

		foreach ( array_merge( $sizes, is_array( $old ) ? array_values( $old ) : array() ) as $size ) {
			if ( is_array( $size ) && isset( $size['file'] ) && $size['file'] === $name ) {
				$found = self::dimensions( $size );

				if ( $found ) {
					return $found;
				}

				break;
			}
		}

		// A size made before the site's sizes changed still names its
		// width and height, as photo-1024x683.jpg.
		if ( preg_match( '/-(\d+)x(\d+)\.[a-z0-9]+$/i', $name, $match ) ) {
			return self::dimensions(
				array(
					'width'  => $match[1],
					'height' => $match[2],
				)
			);
		}

		// The same file in another format, such as a WebP copy, has the
		// full size's shape.
		$stem = static function ( $file ) {
			return preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', wp_basename( (string) $file ) );
		};

		if ( '' !== $full && $stem( $name ) === $stem( $full ) ) {
			return self::dimensions( $meta );
		}

		return null;
	}

	/**
	 * Width and height from metadata, when both are sound.
	 *
	 * @param array $data Metadata of a file.
	 * @return int[]|null
	 */
	private static function dimensions( array $data ) {
		$width  = isset( $data['width'] ) ? self::size( $data['width'] ) : 0;
		$height = isset( $data['height'] ) ? self::size( $data['height'] ) : 0;

		return $width && $height ? array( $width, $height ) : null;
	}
}
