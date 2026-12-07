<?php
/**
 * Turns core Image blocks into lightbox triggers.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which images get the lightbox and adds the trigger markup.
 *
 * The trigger is a real link to the full size file, so the image still opens
 * without JavaScript and with any optimization plugin. The files the
 * lightbox shows come from attachment data on the server, never from the
 * img tag on the page, which lazy load and WebP plugins rewrite. The page
 * image serves only as a quick preview while the full size loads.
 */
final class Lightbox {

	/**
	 * Internal flag set on blocks that use our lightbox.
	 */
	const FLAG = 'swigActive';

	/**
	 * Core's lightbox script module.
	 */
	const CORE_MODULE = '@wordpress/block-library/image/view';

	/**
	 * Name of the empty marker blocks around a header or footer that a
	 * classic theme prints with block_template_part().
	 */
	const ZONE = 'shivweb-ig/quiet-zone';

	/**
	 * Block context that carries a gallery's own lightbox choices to its
	 * images. A gallery set to show attached media renders its images
	 * itself, outside render_block_data, so context is the only way they
	 * learn about their gallery.
	 */
	const GALLERY_CONTEXT = 'shivweb-ig/gallery';

	/**
	 * Whether we took an image over after core had already prepared its
	 * lightbox for it, and whether core's lightbox still runs on this page.
	 *
	 * @var array
	 */
	private static $core = array(
		'replaced' => false,
		'used'     => false,
	);

	/**
	 * Whether each template part being rendered is a header or a footer,
	 * innermost last.
	 *
	 * @var bool[]
	 */
	private static $parts = array();

	/**
	 * How many headers, footers and widget areas are being rendered right
	 * now. Images inside them get the lightbox only when an editor chose it.
	 *
	 * @var int
	 */
	private static $quiet = 0;

	/**
	 * The gallery whose images are being numbered, and the next place in it.
	 *
	 * @var array
	 */
	private static $placing = array(
		'gallery' => null,
		'next'    => 0,
	);

	/**
	 * Random key of this request's zone markers, so a marker copied into
	 * a post does nothing.
	 *
	 * @var string
	 */
	private static $zone_key = '';

	/**
	 * Results of library_id(), by ID and saved file path.
	 *
	 * @var int[]
	 */
	private static $library = array();

	/**
	 * Random key of this render's lightbox links. The scripts open only
	 * links that carry a key the plugin also printed on one of its own JSON
	 * script elements, which an Author cannot write.
	 *
	 * @var string
	 */
	private static $key = '';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'render_block_data', array( __CLASS__, 'strip_saved_markers' ), 5 );
		add_filter( 'render_block_data', array( __CLASS__, 'claim_block' ), 10, 3 );
		add_filter( 'register_block_type_args', array( __CLASS__, 'use_gallery_context' ), 10, 2 );
		add_filter( 'render_block_context', array( __CLASS__, 'add_gallery_context' ), 10, 2 );
		add_filter( 'render_block_core/image', array( __CLASS__, 'claim_late' ), 14, 3 );
		add_filter( 'render_block_core/image', array( __CLASS__, 'note_core_lightbox' ), 16 );
		add_filter( 'render_block_core/image', array( __CLASS__, 'render_image' ), 20, 3 );
		add_filter( 'render_block_core/template-part', array( __CLASS__, 'leave_template_part' ), 1 );
		add_filter( 'render_block_core/gallery', array( __CLASS__, 'render_old_gallery' ), 25, 2 );
		add_filter( 'get_block_template', array( __CLASS__, 'mark_classic_part' ), 10, 3 );
		add_filter( 'the_content', array( __CLASS__, 'prime_content' ), 8 );
		add_filter( 'the_content', array( __CLASS__, 'add_key_to_content' ), 20 );
		add_filter( 'render_block_core/query', array( __CLASS__, 'add_key_to_query' ), 20 );
		add_filter( 'render_block_core/query', array( __CLASS__, 'prepare_query' ), 10, 2 );
		add_action( 'wp', array( __CLASS__, 'prepare_listing' ) );
		add_action( 'dynamic_sidebar_before', array( __CLASS__, 'enter_quiet_zone' ), 1, 0 );
		add_action( 'dynamic_sidebar_after', array( __CLASS__, 'leave_quiet_zone' ), 999, 0 );

		// Block themes print script modules in the head, after the blocks
		// rendered. Classic themes print them in the footer.
		add_action( 'wp_head', array( __CLASS__, 'drop_core_script' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'drop_core_script' ), 1 );
	}

	/**
	 * Removes data-swig-* attributes from the saved markup of every block.
	 * Only the plugin prints them, while it renders, so a copy in saved
	 * content is never its own. Without this an Author could hand write a
	 * lightbox link to any address, or a link that takes over a shared
	 * image link, a #swig-N address.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	public static function strip_saved_markers( $block ) {
		if ( ! is_array( $block ) ) {
			return $block;
		}

		if ( isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
			$block['innerHTML'] = self::strip_markers( $block['innerHTML'] );
		}

		if ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $index => $chunk ) {
				if ( is_string( $chunk ) ) {
					$block['innerContent'][ $index ] = self::strip_markers( $chunk );
				}
			}
		}

		return $block;
	}

	/**
	 * Removes every data-swig-* attribute from a piece of HTML.
	 *
	 * @param string $html Saved markup.
	 * @return string
	 */
	private static function strip_markers( $html ) {
		// With the hyphen: another plugin's data-swiggle-x is not ours.
		if ( false === stripos( $html, 'data-swig-' ) ) {
			return $html;
		}

		$processor = new WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag() ) {
			foreach ( (array) $processor->get_attribute_names_with_prefix( 'data-swig-' ) as $name ) {
				$processor->remove_attribute( $name );
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Marks Image blocks that should use our lightbox and switches off the
	 * core lightbox for them, before core renders the block. For a gallery,
	 * loads the data of all its images in one query instead of one per image.
	 *
	 * @param array          $block        Parsed block.
	 * @param array|null     $source_block Parsed block before any filter.
	 * @param \WP_Block|null $parent_block The block this one renders inside.
	 * @return array
	 */
	public static function claim_block( $block, $source_block = null, $parent_block = null ) {
		if ( ! is_array( $block ) || ! isset( $block['blockName'] ) ) {
			return $block;
		}

		if ( 'core/gallery' === $block['blockName'] ) {
			self::prime_gallery( $block );
			return $block;
		}

		if ( self::ZONE === $block['blockName'] ) {
			self::read_zone_marker( $block );
			return $block;
		}

		if ( 'core/template-part' === $block['blockName'] ) {
			$quiet         = self::is_header_or_footer( $block );
			self::$parts[] = $quiet;
			self::$quiet  += $quiet ? 1 : 0;
			return $block;
		}

		if ( 'core/image' !== $block['blockName'] ) {
			return $block;
		}

		// The flag is ours alone. A copy in saved content never counts.
		if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
			unset( $block['attrs'][ self::FLAG ] );
		}

		/*
		 * The gallery an image belongs to is its parent block, which core
		 * passes along. Nothing is kept between hooks, so a gallery that
		 * renders in an unusual way cannot leave its choice behind.
		 */
		$gallery  = $parent_block instanceof \WP_Block && 'core/gallery' === $parent_block->name && is_array( $parent_block->parsed_block ) ? $parent_block->parsed_block : null;
		$decision = self::decide( self::facts( $block, $gallery ) );

		if ( ! isset( $block['attrs'] ) || ! is_array( $block['attrs'] ) ) {
			$block['attrs'] = array();
		}

		// Every decision is recorded, so claim_late() never decides again
		// without the gallery this hook could see. With it goes the checked
		// media library ID, which the link needs.
		$block['attrs'][ self::FLAG ] = array(
			'how'   => $decision,
			'id'    => 'ours' === $decision || 'chosen' === $decision ? self::library_id( $block ) : 0,
			'place' => $gallery ? self::place_in_gallery( $source_block, $gallery, $parent_block ) : null,
			'key'   => self::key(),
		);

		if ( 'leave' === $decision ) {
			return $block;
		}

		/*
		 * Ours or switched off: core's lightbox must not run either way.
		 * The saved value is replaced, not written into. Saved content can
		 * hold any type here, and core reads only the enabled key. The flag
		 * keeps the saved value for a bound image, judged again later.
		 */
		$block['attrs'][ self::FLAG ]['lightbox'] = isset( $block['attrs']['lightbox'] ) ? $block['attrs']['lightbox'] : null;
		$block['attrs']['lightbox']               = array( 'enabled' => false );

		return $block;
	}

	/**
	 * Leaves a template part once it and its blocks have rendered.
	 *
	 * @param string $content Rendered template part HTML.
	 * @return string
	 */
	public static function leave_template_part( $content ) {
		if ( array_pop( self::$parts ) ) {
			self::leave_quiet_zone();
		}

		return $content;
	}

	/**
	 * Puts empty marker blocks around a header or footer template part that
	 * a classic theme prints with block_template_part(). That function
	 * renders the blocks of the part without a Template Part block around
	 * them, so the markers tell claim_block() where the part starts and
	 * ends. They render nothing.
	 *
	 * @param \WP_Block_Template|null $template Template part.
	 * @param string                  $id       Template ID.
	 * @param string                  $type     wp_template or wp_template_part.
	 * @return \WP_Block_Template|null
	 */
	public static function mark_classic_part( $template, $id, $type ) {
		if (
			'wp_template_part' !== $type
			|| ! $template instanceof \WP_Block_Template
			|| ! is_string( $template->content )
			|| '' === $template->content
			|| ! self::is_classic_header_or_footer( $template )
			|| wp_is_block_theme()
			|| is_admin()
			|| wp_is_serving_rest_request()
		) {
			return $template;
		}

		if ( '' === self::$zone_key ) {
			self::$zone_key = self::random_key();
		}

		$template          = clone $template;
		$template->content = sprintf(
			'<!-- wp:%1$s {"key":"%2$s"} /-->%3$s<!-- wp:%1$s {"key":"%2$s","end":true} /-->',
			self::ZONE,
			self::$zone_key,
			$template->content
		);

		return $template;
	}

	/**
	 * A random key of 16 letters and digits.
	 *
	 * @return string
	 */
	private static function random_key() {
		try {
			return bin2hex( random_bytes( 8 ) );
		} catch ( \Exception $e ) {
			return substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 16 );
		}
	}

	/**
	 * The key of this render's lightbox links, made on first use.
	 *
	 * @return string
	 */
	public static function key() {
		if ( '' === self::$key ) {
			self::$key = self::random_key();
		}

		return self::$key;
	}

	/**
	 * Whether this render printed any lightbox link.
	 *
	 * @return bool
	 */
	public static function has_key() {
		return '' !== self::$key;
	}

	/**
	 * Adds the key element after post content that holds lightbox links.
	 * Content loaded later, for example by infinite scroll, comes from a
	 * render with another key, and this element lets the scripts trust it.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function add_key_to_content( $content ) {
		if ( ! self::holds_own_links( $content ) || is_feed() ) {
			return $content;
		}

		return $content . self::key_element();
	}

	/**
	 * Adds the key element inside a Query block that holds lightbox links.
	 * Enhanced pagination swaps the block's content in place with content
	 * from another render, which has another key. Inside the block, the key
	 * element travels with it, also for images in the post template outside
	 * post content.
	 *
	 * @param string $content Rendered Query block.
	 * @return string
	 */
	public static function add_key_to_query( $content ) {
		$end = self::holds_own_links( $content ) ? strrpos( $content, '</' ) : false;

		if ( false === $end ) {
			return $content;
		}

		return substr( $content, 0, $end ) . self::key_element() . substr( $content, $end );
	}

	/**
	 * Blog, archive and search pages with more than one page can load more
	 * posts without a reload, through an infinite scroll or a load more
	 * button. Images in those posts need the loader even when the first
	 * posts have none. The loader is under 1 KB and downloads nothing more
	 * until a visitor points at an image.
	 */
	public static function prepare_listing() {
		global $wp_query;

		if ( ( is_home() || is_archive() || is_search() ) && $wp_query instanceof \WP_Query && $wp_query->max_num_pages > 1 && self::use_lightbox() ) {
			Assets::request( 'lightbox' );
		}
	}

	/**
	 * A Query Loop with enhanced pagination swaps in later pages without a
	 * reload. Their images need the loader and the settings, which a first
	 * page without images would not have asked for. Also with the site wide
	 * lightbox off: an editor can switch it on for one image on a later
	 * page. The loader is under 1 KB and downloads nothing more until a
	 * visitor points at an image.
	 *
	 * @param string $content Rendered Query block.
	 * @param array  $block   Parsed Query block.
	 * @return string The same content.
	 */
	public static function prepare_query( $content, $block ) {
		if ( ! empty( $block['attrs']['enhancedPagination'] ) && self::use_lightbox() ) {
			Assets::request( 'lightbox' );
		}

		return $content;
	}

	/**
	 * Whether HTML holds a lightbox link of this render.
	 *
	 * @param mixed $html Rendered HTML.
	 * @return bool
	 */
	private static function holds_own_links( $html ) {
		return self::has_key() && is_string( $html ) && false !== strpos( $html, 'data-swig-lightbox="' . self::$key . '"' );
	}

	/**
	 * The empty JSON script element that carries this render's key.
	 *
	 * @return string
	 */
	private static function key_element() {
		return wp_get_inline_script_tag(
			'',
			array(
				'type'          => 'application/json',
				'data-swig-key' => self::$key,
			)
		);
	}

	/**
	 * Whether a classic theme's template part is its header or footer. A
	 * theme that does not name its parts in theme.json gets the area
	 * "uncategorized" from core. Then the slug decides: header and footer
	 * are the parts block_header_area() and block_footer_area() print.
	 *
	 * @param \WP_Block_Template $template Template part.
	 * @return bool
	 */
	private static function is_classic_header_or_footer( \WP_Block_Template $template ) {
		$area = is_string( $template->area ) ? $template->area : '';

		if ( '' === $area || 'uncategorized' === $area ) {
			$area = is_string( $template->slug ) ? $template->slug : '';
		}

		return 'header' === $area || 'footer' === $area;
	}

	/**
	 * Enters or leaves a header or footer at one of this request's markers.
	 *
	 * @param array $block Parsed marker block.
	 */
	private static function read_zone_marker( array $block ) {
		$key = isset( $block['attrs']['key'] ) && is_string( $block['attrs']['key'] ) ? $block['attrs']['key'] : '';

		if ( '' === self::$zone_key || ! hash_equals( self::$zone_key, $key ) ) {
			return;
		}

		if ( empty( $block['attrs']['end'] ) ) {
			self::enter_quiet_zone();
		} else {
			self::leave_quiet_zone();
		}
	}

	/**
	 * Called when a widget area starts to render.
	 */
	public static function enter_quiet_zone() {
		++self::$quiet;
	}

	/**
	 * Called when a widget area, header or footer has rendered.
	 */
	public static function leave_quiet_zone() {
		self::$quiet = max( 0, self::$quiet - 1 );
	}

	/**
	 * Whether a Template Part block is the site header or footer.
	 *
	 * @param array $block Parsed template part block.
	 * @return bool
	 */
	private static function is_header_or_footer( array $block ) {
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$area  = isset( $attrs['area'] ) && is_string( $attrs['area'] ) ? $attrs['area'] : '';
		$slug  = isset( $attrs['slug'] ) && is_string( $attrs['slug'] ) ? $attrs['slug'] : '';

		if ( '' === $area && '' !== $slug ) {
			// The theme names its parts in theme.json. Core keeps that list in memory.
			$named = wp_get_theme_data_template_parts();

			if ( isset( $named[ $slug ]['area'] ) && is_string( $named[ $slug ]['area'] ) ) {
				$area = $named[ $slug ]['area'];
			} else {
				// A part made in the Site Editor keeps its area on the saved part.
				$theme = isset( $attrs['theme'] ) && is_string( $attrs['theme'] ) ? $attrs['theme'] : get_stylesheet();
				$part  = get_block_template( $theme . '//' . $slug, 'wp_template_part' );
				$area  = $part && isset( $part->area ) && is_string( $part->area ) ? $part->area : '';
			}
		}

		return 'header' === $area || 'footer' === $area;
	}

	/**
	 * Whether the Additional CSS class(es) field of a block opts it out.
	 * nolightbox is the class other lightbox plugins use for the same thing.
	 *
	 * @param array $block Parsed block.
	 * @return bool
	 */
	private static function has_opt_out_class( array $block ) {
		$class_name = isset( $block['attrs']['className'] ) && is_string( $block['attrs']['className'] ) ? $block['attrs']['className'] : '';

		// Any letter case counts: someone who types NoLightbox means it.
		return '' !== $class_name && 1 === preg_match( '/(^|\s)(no-lightbox|nolightbox|swig-no-lightbox)(\s|$)/i', $class_name );
	}

	/**
	 * A block's own on or off choice from the Lightbox panel.
	 *
	 * @param array $block Parsed block.
	 * @return bool|null Null when the editor never chose.
	 */
	private static function own_choice( array $block ) {
		$value = isset( $block['attrs'][ Editor::ATTRIBUTE ] ) ? $block['attrs'][ Editor::ATTRIBUTE ] : null;

		return is_bool( $value ) ? $value : null;
	}

	/**
	 * The decision the plugin recorded on a block in this request. It
	 * carries the request's random key, so a flag saved in content, which
	 * an Author can write, never counts, also on a block that some code
	 * renders directly, past the step that strips saved flags.
	 *
	 * @param mixed $block Parsed block.
	 * @return array|null The flag, or null.
	 */
	private static function own_flag( $block ) {
		$flag = is_array( $block ) && isset( $block['attrs'][ self::FLAG ] ) && is_array( $block['attrs'][ self::FLAG ] ) ? $block['attrs'][ self::FLAG ] : null;

		return $flag && isset( $flag['key'] ) && is_string( $flag['key'] ) && hash_equals( self::key(), $flag['key'] ) ? $flag : null;
	}

	/**
	 * Lets Gallery and Image blocks receive the gallery context.
	 *
	 * @param array  $args Block type arguments.
	 * @param string $name Block name.
	 * @return array
	 */
	public static function use_gallery_context( $args, $name ) {
		if ( 'core/gallery' === $name || 'core/image' === $name ) {
			$uses = isset( $args['uses_context'] ) && is_array( $args['uses_context'] ) ? $args['uses_context'] : array();

			$args['uses_context'] = array_values( array_unique( array_merge( $uses, array( self::GALLERY_CONTEXT ) ) ) );
		}

		return $args;
	}

	/**
	 * Puts a gallery's opt out class and Lightbox panel choice into the
	 * context its images receive.
	 *
	 * @param array $context Block context.
	 * @param array $block   Parsed block being rendered.
	 * @return array
	 */
	public static function add_gallery_context( $context, $block ) {
		if ( ! is_array( $context ) || ! is_array( $block ) || ! isset( $block['blockName'] ) || 'core/gallery' !== $block['blockName'] ) {
			return $context;
		}

		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		$context[ self::GALLERY_CONTEXT ] = array(
			'className'       => isset( $attrs['className'] ) && is_string( $attrs['className'] ) ? $attrs['className'] : '',
			Editor::ATTRIBUTE => isset( $attrs[ Editor::ATTRIBUTE ] ) && is_bool( $attrs[ Editor::ATTRIBUTE ] ) ? $attrs[ Editor::ATTRIBUTE ] : null,
			'swigLayout'      => isset( $attrs['swigLayout'] ) && is_string( $attrs['swigLayout'] ) ? $attrs['swigLayout'] : '',
		);

		return $context;
	}

	/**
	 * Takes over images that skipped render_block_data, such as the images
	 * of a gallery set to show attached media. Core has already switched
	 * its lightbox on for these, so remove it for this block and wrap the
	 * image here instead.
	 *
	 * @param string         $content  Rendered block HTML.
	 * @param array          $block    Parsed block.
	 * @param \WP_Block|null $instance Block instance, whose context names the gallery.
	 * @return string
	 */
	public static function claim_late( $content, $block, $instance = null ) {
		if ( self::own_flag( $block ) ) {
			return $content;
		}

		// These images skipped render_block_data. Their gallery's own
		// choices, if any, arrive through block context.
		$decision = self::decide( self::facts( $block, self::context_gallery( $instance ) ) );

		if ( 'leave' === $decision ) {
			return $content;
		}

		remove_filter( 'render_block_core/image', 'block_core_image_render_lightbox', 15 );
		self::$core['replaced'] = true;

		if ( 'off' === $decision ) {
			return $content;
		}

		$block['attrs'][ self::FLAG ] = array(
			'how' => $decision,
			'id'  => self::library_id( $block ),
			'key' => self::key(),
		);

		return self::render_image( $content, $block, $instance );
	}

	/**
	 * Notes whether core's own lightbox was still used, for example on an
	 * image with the no-lightbox class.
	 *
	 * @param string $content Rendered block HTML.
	 * @return string
	 */
	public static function note_core_lightbox( $content ) {
		if ( false !== strpos( $content, 'wp-lightbox-container' ) ) {
			self::$core['used'] = true;
		}

		return $content;
	}

	/**
	 * Removes core's lightbox script when we replaced every core lightbox.
	 */
	public static function drop_core_script() {
		if ( self::$core['replaced'] && ! self::$core['used'] ) {
			wp_dequeue_script_module( self::CORE_MODULE );
		}
	}

	/**
	 * Loads the posts and metadata of every image in a gallery in one go.
	 * Galleries outside post content, such as in a template, come here.
	 *
	 * @param array $block Parsed gallery block.
	 */
	private static function prime_gallery( array $block ) {
		self::prime( self::image_ids( array( $block ) ) );
	}

	/**
	 * Loads the posts and metadata of every image in post content in one
	 * go, before its blocks render. Without it each single image costs two
	 * queries on a site with no object cache.
	 *
	 * @param string $content Post content.
	 * @return string The same content.
	 */
	public static function prime_content( $content ) {
		// One image needs no batch, so a single image post does not pay for the parse.
		if ( is_string( $content ) && 1 < substr_count( $content, '<!-- wp:image' ) ) {
			self::prime( self::image_ids( parse_blocks( $content ) ) );
		}

		return $content;
	}

	/**
	 * The media library IDs of every Image block in a tree of parsed blocks.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return int[]
	 */
	private static function image_ids( array $blocks ) {
		$ids = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			if ( isset( $block['blockName'], $block['attrs']['id'] ) && 'core/image' === $block['blockName'] ) {
				$ids[] = Util::id( $block['attrs']['id'] );
			}

			// A gallery saved before WordPress 5.9 lists its images itself.
			if ( isset( $block['blockName'], $block['attrs']['ids'] ) && 'core/gallery' === $block['blockName'] && empty( $block['innerBlocks'] ) && is_array( $block['attrs']['ids'] ) ) {
				$ids = array_merge( $ids, array_map( array( Util::class, 'id' ), $block['attrs']['ids'] ) );
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$ids = array_merge( $ids, self::image_ids( $block['innerBlocks'] ) );
			}
		}

		return $ids;
	}

	/**
	 * Loads attachment posts and their metadata into the object cache with
	 * one query each, when two or more of them are not cached yet.
	 *
	 * @param int[] $ids Attachment IDs.
	 */
	private static function prime( array $ids ) {
		$missing = array();

		foreach ( array_unique( $ids ) as $id ) {
			if ( $id > 0 && ( false === wp_cache_get( $id, 'posts' ) || false === wp_cache_get( $id, 'post_meta' ) ) ) {
				$missing[] = $id;
			}
		}

		if ( count( $missing ) < 2 ) {
			return;
		}

		// get_posts() runs no query filters by default, so other plugins
		// cannot change which attachments this loads.
		get_posts(
			array(
				'post__in'               => $missing,
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => count( $missing ),
				'orderby'                => 'post__in',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);
	}

	/**
	 * Everything about an Image block that decides whether it gets the
	 * lightbox. Saved content can hold any type in any attribute, so each
	 * value is checked before use. The size is looked up only when needed.
	 *
	 * @param array      $block   Parsed Image block.
	 * @param array|null $gallery Parsed Gallery block around it, if any.
	 * @param array|null $saved   What the markup says, when already read.
	 * @return array
	 */
	private static function facts( array $block, $gallery, $saved = null ) {
		$attrs   = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$enlarge = isset( $attrs['lightbox'] ) && is_array( $attrs['lightbox'] ) && isset( $attrs['lightbox']['enabled'] ) && is_bool( $attrs['lightbox']['enabled'] ) ? $attrs['lightbox']['enabled'] : null;

		return array(
			// A value that is not text is not a link setting we know.
			'destination' => self::destination( $block, $saved ),
			'opt_out'     => self::has_opt_out_class( $block ) || ( $gallery && self::has_opt_out_class( $gallery ) ),
			'own_choice'  => self::own_choice( $block ),
			'gallery'     => $gallery ? self::own_choice( $gallery ) : null,
			'enlarge'     => $enlarge,
			'quiet'       => self::$quiet > 0,
			'output'      => self::use_lightbox(),
			'library'     => static function () use ( $block, $saved ) {
				return self::library_id( $block, $saved ) > 0;
			},
			'sitewide'    => ! empty( Settings::get( 'lightbox' )['sitewide'] ),
			'small'       => static function () use ( $attrs ) {
				return self::is_too_small( $attrs );
			},
		);
	}

	/**
	 * Whether this request shows a page that can open the lightbox. A feed
	 * or REST content has no lightbox script, so the lightbox markup would
	 * only add a link to the file and a label that promises a dialog.
	 *
	 * @return bool
	 */
	private static function use_lightbox() {
		$use = ! is_feed() && ! wp_is_serving_rest_request();

		/**
		 * Filters whether images on this request may get the lightbox.
		 *
		 * Return false for output that has no lightbox, such as an email, or
		 * true to keep the lightbox markup in REST content for a headless site.
		 *
		 * @param bool $use True on normal pages, false in feeds and REST content.
		 */
		return (bool) apply_filters( 'shivweb_ig_use_lightbox', $use );
	}

	/**
	 * The block's link setting. Images converted from the classic editor
	 * often say "custom" for a link to their own file, because the link
	 * points to the full size while the image shows a smaller one. Such a
	 * link counts as a media file link.
	 *
	 * @param array      $block Parsed Image block.
	 * @param array|null $saved What the markup says, when already read.
	 * @return mixed The link setting, 'none' when there is none.
	 */
	private static function destination( array $block, $saved = null ) {
		$destination = isset( $block['attrs']['linkDestination'] ) ? $block['attrs']['linkDestination'] : 'none';

		if ( 'custom' !== $destination ) {
			return $destination;
		}

		$id    = self::library_id( $block, $saved );
		$saved = $id ? ( $saved ? $saved : self::saved_image( $block ) ) : null;
		$url   = $saved && $saved['linked'] ? wp_get_attachment_url( $id ) : false;

		$own = array(
			'id'  => $id,
			'url' => $url,
		);

		return $url && self::links_to_own_file( $saved['href'], $own ) ? 'media' : $destination;
	}

	/**
	 * What to do with an Image block, from its facts alone, in the same order
	 * the editor panel explains it.
	 *
	 * @param array $facts From facts().
	 * @return string 'ours' to use our lightbox by default, 'chosen' when an
	 *                editor switched it on in the Lightbox panel or set
	 *                Enlarge on click on the image, 'off' when an editor
	 *                switched it off, 'leave' to change nothing.
	 */
	private static function decide( array $facts ) {
		// Feeds and REST content have no lightbox. Their markup stays as core made it.
		if ( ! $facts['output'] ) {
			return 'leave';
		}

		// A custom link or attachment page link is the editor's choice. Keep it.
		if ( 'none' !== $facts['destination'] && 'media' !== $facts['destination'] ) {
			return 'leave';
		}

		// Opt out with the extra CSS class field, on the image or its gallery.
		// Core's lightbox stays.
		if ( $facts['opt_out'] ) {
			return 'leave';
		}

		// The image's own choice in the Lightbox panel comes first.
		if ( null !== $facts['own_choice'] ) {
			return $facts['own_choice'] ? 'chosen' : 'off';
		}

		/*
		 * Then the choice of the gallery around it. It beats Enlarge on click
		 * off on the image, because core writes that off onto every image of
		 * a gallery whose link changes while the theme has Enlarge on.
		 */
		if ( null !== $facts['gallery'] ) {
			return $facts['gallery'] ? 'chosen' : 'off';
		}

		// Core "Enlarge on click" switched off for this image is an opt out too.
		if ( false === $facts['enlarge'] ) {
			return 'off';
		}

		// Enlarge on click switched on for this one image is a choice for the
		// lightbox, the same as switching it on in the Lightbox panel.
		if ( true === $facts['enlarge'] && 'none' === $facts['destination'] ) {
			return 'chosen';
		}

		/*
		 * Nobody chose. Left alone: images in a header, footer or widget area,
		 * images with no media library ID, and every image when the site wide
		 * lightbox is off, so a theme that sets Enlarge on click for all
		 * images keeps core's own lightbox then.
		 */
		if ( $facts['quiet'] || ! $facts['sitewide'] || ! call_user_func( $facts['library'] ) ) {
			return 'leave';
		}

		// Only then look up the size. Icons, logos and other very small images
		// are left alone too, so core's own Enlarge on click still works for
		// them if the theme sets it.
		return call_user_func( $facts['small'] ) ? 'leave' : 'ours';
	}

	/**
	 * Turns the image into a lightbox trigger: reuses the link around it, or
	 * wraps the image, or the picture element around it, in a new link.
	 *
	 * @param string         $content  Rendered block HTML.
	 * @param array          $block    Parsed block.
	 * @param \WP_Block|null $instance Block instance, for bound attributes and the gallery context.
	 * @return string
	 */
	public static function render_image( $content, $block, $instance = null ) {
		$flag = self::own_flag( $block );
		$how  = $flag && isset( $flag['how'] ) ? $flag['how'] : '';

		// A synced pattern's override or a block binding swaps the image only
		// now, so such an image is judged again below, on what it shows.
		$bound = $flag && self::is_bound( $instance );

		if ( ( ! $bound && 'ours' !== $how && 'chosen' !== $how ) || ! isset( $flag['id'] ) || ! is_string( $content ) || false === stripos( $content, '<img' ) ) {
			return $content;
		}

		// One pass over the markup finds everything the steps below need.
		$editor = new Html_Editor( $content );
		$found  = self::find_image( $editor );

		if ( ! $found ) {
			return $content;
		}

		if ( $bound ) {
			$how = self::decide( self::facts( self::bound_block( $block, $instance ), self::context_gallery( $instance ), $found ) );

			// Core's own lightbox already runs on an image the plugin left.
			if ( ( 'ours' !== $how && 'chosen' !== $how ) || false !== strpos( $content, 'wp-lightbox-container' ) ) {
				return $content;
			}

			$flag['how'] = $how;
		}

		$flag['id'] = self::shown_id( $flag, $found, $instance );

		// Only an image the plugin can name in the media library opens by
		// default. An image the editor switched on opens its shown file.
		if ( 'ours' === $how && $flag['id'] < 1 ) {
			return $content;
		}

		// In a grid gallery core lays a link out as a column but never makes
		// it a flex box. Inside a new link Chromium then gives an image
		// that has not loaded yet no height, and the page jumps as images
		// arrive. As a flex column the new link sizes the image as core
		// sizes an image with no link. The plugin's other layouts size the
		// link themselves, and a reused link keeps core's look.
		$context = $instance instanceof \WP_Block && isset( $instance->context[ self::GALLERY_CONTEXT ] ) && is_array( $instance->context[ self::GALLERY_CONTEXT ] ) ? $instance->context[ self::GALLERY_CONTEXT ] : null;
		$layout  = $context && isset( $context['swigLayout'] ) ? $context['swigLayout'] : null;

		if ( null !== $layout && ! in_array( $layout, array( 'masonry', 'justified', 'carousel' ), true ) ) {
			$flag['link_style'] = 'display:flex;flex-direction:column';
		}

		$html = self::make_trigger( $editor, $found, $flag );

		return null === $html ? $content : $html;
	}

	/**
	 * Gives the images of a gallery saved before WordPress 5.9 the lightbox.
	 * Such a gallery keeps its images in its own markup, not as Image
	 * blocks, until someone opens it in the editor. Each image goes through
	 * the same rules as an Image block, with the gallery's link setting.
	 *
	 * @param string $content Rendered gallery HTML.
	 * @param array  $block   Parsed Gallery block.
	 * @return string
	 */
	public static function render_old_gallery( $content, $block ) {
		// A gallery set to show attached media has no inner blocks either,
		// but its images went through claim_late() already.
		if ( ! is_array( $block ) || ! empty( $block['innerBlocks'] ) || ! empty( $block['attrs']['dynamicContent'] ) || ! is_string( $content ) || false === stripos( $content, '<img' ) ) {
			return $content;
		}

		$attrs   = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$link_to = isset( $attrs['linkTo'] ) && is_string( $attrs['linkTo'] ) ? $attrs['linkTo'] : 'none';

		// Old galleries said file and post where new ones say media and attachment.
		$destination = 'none' === $link_to ? 'none' : ( in_array( $link_to, array( 'media', 'file' ), true ) ? 'media' : 'attachment' );

		/*
		 * One pass finds where each image's own part of the gallery starts:
		 * at the link or picture element around it, else at the img. Each
		 * part then goes through the rules on its own, so the time grows
		 * in step with the number of images. An image that shares its link
		 * or picture with the image before stays in that image's part and
		 * keeps its markup.
		 */
		$starts  = array();
		$last    = -1;
		$link    = null;
		$picture = null;
		$walker  = new Html_Editor( $content );

		while ( $walker->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag    = $walker->get_tag();
			$closer = $walker->is_tag_closer();

			if ( 'A' === $tag ) {
				$link = $closer ? null : $walker->tag_start();
			} elseif ( 'PICTURE' === $tag ) {
				$picture = $closer ? null : $walker->tag_start();
			} elseif ( 'IMG' === $tag && ! $closer && null !== $walker->tag_start() ) {
				$start    = min( array_filter( array( $link, $picture, $walker->tag_start() ), 'is_int' ) );
				$starts[] = $start > $last ? $start : null;
				$last     = max( $last, $start );
			}
		}

		$count = count( $starts );
		$kept  = array_filter( $starts, 'is_int' );

		if ( ! $kept ) {
			return $content;
		}

		$ends = array_merge( array_slice( array_values( $kept ), 1 ), array( strlen( $content ) ) );
		$out  = substr( $content, 0, reset( $kept ) );

		foreach ( array_keys( $kept ) as $number => $index ) {
			$part   = substr( $content, $kept[ $index ], $ends[ $number ] - $kept[ $index ] );
			$editor = new Html_Editor( $part );
			$found  = self::find_image( $editor );

			if ( ! $found ) {
				$out .= $part;
				continue;
			}

			$image = array(
				'blockName' => 'core/image',
				'attrs'     => array(
					'id'              => $found['id'],
					'linkDestination' => $destination,
				),
			);
			$how   = self::decide( self::facts( $image, $block, $found ) );

			if ( 'ours' !== $how && 'chosen' !== $how ) {
				$out .= $part;
				continue;
			}

			// Firefox gives an image that has not loaded yet no space inside
			// a new link in an old gallery. A full width link keeps it.
			$flag = array(
				'how'        => $how,
				'id'         => self::library_id( $image, $found ),
				'place'      => array( $index + 1, $count ),
				'link_style' => 'width:100%',
			);
			$html = self::make_trigger( $editor, $found, $flag );
			$out .= null === $html ? $part : $html;
		}

		return $out;
	}

	/**
	 * Turns one found image into a lightbox trigger: reuses its link, or
	 * wraps the image, or the picture element around it, in a new link.
	 *
	 * @param Html_Editor $editor Editor that found the image.
	 * @param array       $found  From find_image().
	 * @param array       $flag   The decision, the checked ID and the place in the gallery.
	 * @return string|null The whole updated HTML, or null to leave it as it was.
	 */
	private static function make_trigger( Html_Editor $editor, array $found, array $flag ) {
		$image = self::image_data( (int) $flag['id'], $found );

		if ( ! $image ) {
			return null;
		}

		// Only a choice made in the Lightbox panel overrides the rule below.
		$chosen         = 'chosen' === $flag['how'];
		$image['label'] = self::label( $found['alt'], $editor, $flag, $image['id'] );
		$image['style'] = 'cursor:zoom-in' . ( empty( $flag['link_style'] ) ? '' : ';' . $flag['link_style'] );

		if ( $found['linked'] ) {
			// A file link set to open in a new tab is the editor's choice. Keep it.
			if ( ! $chosen && '_blank' === strtolower( trim( $found['target'] ) ) ) {
				return null;
			}

			/*
			 * Reuse the link only when it opens this image's own file. A link
			 * to a page, or a media file link whose address was changed by
			 * hand, stays a plain link, so a shared image link and the
			 * download button never point somewhere else.
			 */
			if ( ! self::links_to_own_file( $found['href'], $image ) || ! $editor->seek( 'link' ) ) {
				return null;
			}

			self::set_trigger_attributes( $editor, $image );
			$html = $editor->get_updated_html();
		} else {
			$html = $editor->wrap( 'first', 'last', self::link_open( $image ), '</a>' );

			if ( null === $html ) {
				return null;
			}
		}

		Assets::request( 'lightbox' );

		return $html;
	}

	/**
	 * The gallery an image belongs to, as far as the lightbox rules need
	 * it: its opt out class and Lightbox panel choice, from block context.
	 *
	 * @param mixed $instance Block instance.
	 * @return array|null A parsed Gallery block with those attributes, or null.
	 */
	private static function context_gallery( $instance ) {
		$choices = $instance instanceof \WP_Block && isset( $instance->context[ self::GALLERY_CONTEXT ] ) && is_array( $instance->context[ self::GALLERY_CONTEXT ] )
			? $instance->context[ self::GALLERY_CONTEXT ]
			: null;

		return $choices ? array(
			'blockName' => 'core/gallery',
			'attrs'     => $choices,
		) : null;
	}

	/**
	 * Whether a block has bound attributes, such as a synced pattern's
	 * override, which change only while it renders.
	 *
	 * @param mixed $instance Block instance.
	 * @return bool
	 */
	private static function is_bound( $instance ) {
		return $instance instanceof \WP_Block && ! empty( $instance->parsed_block['attrs']['metadata']['bindings'] );
	}

	/**
	 * The parsed block with its bound attribute values, for a decision on
	 * the image it shows.
	 *
	 * @param array     $block    Parsed block.
	 * @param \WP_Block $instance Block instance.
	 * @return array
	 */
	private static function bound_block( array $block, \WP_Block $instance ) {
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		$attrs = array_merge( $attrs, is_array( $instance->attributes ) ? $instance->attributes : array() );
		$flag  = self::own_flag( $block );

		// The saved Enlarge on click setting, not the one the plugin wrote.
		if ( $flag && array_key_exists( 'lightbox', $flag ) ) {
			unset( $attrs['lightbox'] );

			if ( null !== $flag['lightbox'] ) {
				$attrs['lightbox'] = $flag['lightbox'];
			}
		}

		$block['attrs'] = $attrs;

		return $block;
	}

	/**
	 * The media library ID of the image the block shows now. The ID was
	 * checked against the saved markup. A synced pattern's override or a
	 * block binding can swap the image at render time, so then the shown
	 * file is checked again: against the checked ID, the bound ID and the
	 * ID on the img. Other images keep the checked ID, so a plugin that
	 * swaps the file for a WebP copy at render time changes nothing.
	 *
	 * @param array          $flag     The decision, with the checked ID.
	 * @param array          $found    From find_image(), on the rendered markup.
	 * @param \WP_Block|null $instance Block instance, with bound attributes.
	 * @return int The ID, or 0 when the shown file belongs to none of them.
	 */
	private static function shown_id( array $flag, array $found, $instance ) {
		$id = (int) $flag['id'];

		if ( ! self::is_bound( $instance ) && ( ! $found['id'] || $found['id'] === $id ) ) {
			return $id;
		}

		$candidates = array( $id, $found['id'] );

		if ( $instance instanceof \WP_Block && isset( $instance->attributes['id'] ) && is_numeric( $instance->attributes['id'] ) ) {
			array_unshift( $candidates, Util::id( $instance->attributes['id'] ) );
		}

		foreach ( array_unique( $candidates ) as $candidate ) {
			$checked = $candidate > 0 ? self::library_id( array( 'attrs' => array( 'id' => $candidate ) ), $found ) : 0;

			if ( $checked > 0 ) {
				return $checked;
			}
		}

		return 0;
	}

	/**
	 * Whether the full size file is too small to be worth a lightbox.
	 * Only files from the media library are measured.
	 *
	 * @param array $attrs Image block attributes.
	 * @return bool
	 */
	private static function is_too_small( array $attrs ) {
		$limit = self::min_size();
		$id    = isset( $attrs['id'] ) ? Util::id( $attrs['id'] ) : 0;

		if ( $limit < 1 || $id < 1 ) {
			return false;
		}

		$meta   = wp_get_attachment_metadata( $id );
		$width  = is_array( $meta ) && isset( $meta['width'] ) ? Util::size( $meta['width'] ) : 0;
		$height = is_array( $meta ) && isset( $meta['height'] ) ? Util::size( $meta['height'] ) : 0;

		return $width > 0 && $height > 0 && min( $width, $height ) < $limit;
	}

	/**
	 * The shorter side, in pixels, below which an image is left out of the
	 * lightbox. The editor panel reads it too.
	 *
	 * @return int 0 when the rule is switched off.
	 */
	public static function min_size() {
		/**
		 * Filters the size below which an image is left out of the lightbox.
		 *
		 * @param int $size Shorter side of the full size file in pixels. 0 switches the rule off.
		 */
		$size = apply_filters( 'shivweb_ig_min_lightbox_size', 150 );
		$size = is_numeric( $size ) ? (float) $size : 0;

		// Clamped before the cast, which warns on PHP 8.5 for huge numbers.
		return is_nan( $size ) ? 0 : (int) max( 0, min( 100000, $size ) );
	}

	/**
	 * The block's media library ID, when its saved file really belongs to
	 * it: an image attachment whose original, full size, a size, or a file
	 * from before the image was edited has the same path as the saved img
	 * src. Imported content can carry the ID of another attachment, and an
	 * Author can type any ID. Then the image counts as one from a web
	 * address, and the lightbox never shows another attachment.
	 *
	 * @param array      $block Parsed Image block.
	 * @param array|null $saved What the markup says, when already read.
	 * @return int The ID, or 0.
	 */
	private static function library_id( array $block, $saved = null ) {
		$id = isset( $block['attrs']['id'] ) ? Util::id( $block['attrs']['id'] ) : 0;

		if ( $id < 1 ) {
			return 0;
		}

		$saved = $saved ? $saved : self::saved_image( $block );
		$src   = $saved ? self::host_and_path( $saved['src'] ) : null;
		$key   = $id . ' ' . ( $src ? $src[1] : '' );

		if ( isset( self::$library[ $key ] ) ) {
			return self::$library[ $key ];
		}

		$url    = $src && wp_attachment_is_image( $id ) ? wp_get_attachment_url( $id ) : false;
		$result = 0;

		if ( $url ) {
			$own = array(
				'id'  => $id,
				'url' => $url,
			);

			foreach ( self::own_file_urls( $own, true ) as $file ) {
				$file = self::host_and_path( $file );

				// The host does not matter here: a CDN can serve the same file.
				if ( $file && $file[1] === $src[1] ) {
					$result = $id;
					break;
				}
			}
		}

		self::$library[ $key ] = $result;

		return $result;
	}

	/**
	 * What the saved markup of an Image block says about its image.
	 *
	 * @param array $block Parsed Image block.
	 * @return array|null From find_image(), or null without an img.
	 */
	private static function saved_image( array $block ) {
		$html = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';

		return '' === $html ? null : self::find_image( new Html_Editor( $html ) );
	}

	/**
	 * Full size URL, srcset and dimensions for the lightbox.
	 *
	 * @param int   $id    Media library ID checked by library_id(), 0 for none.
	 * @param array $found What find_image() read from the img tag.
	 * @return array|null
	 */
	private static function image_data( $id, array $found ) {
		if ( $id > 0 ) {
			$url  = wp_get_attachment_url( $id );
			$meta = wp_get_attachment_metadata( $id );

			if ( $url ) {
				$width  = is_array( $meta ) && isset( $meta['width'] ) ? Util::size( $meta['width'] ) : 0;
				$height = is_array( $meta ) && isset( $meta['height'] ) ? Util::size( $meta['height'] ) : 0;

				return array(
					'id'     => $id,
					'url'    => $url,
					'srcset' => $width && $height && self::sizes_are_sound( $meta ) && ! self::shows_same_shape( $found, $meta ) ? (string) wp_get_attachment_image_srcset( $id, array( $width, $height ) ) : '',
					'width'  => $width,
					'height' => $height,
				);
			}
		}

		// Images inserted from a URL have no attachment. Use their src, if it
		// is a web address: a data: or blob: image has nothing to link to.
		$url = esc_url_raw( $found['src'], array( 'http', 'https' ) );

		if ( '' === $url ) {
			return null;
		}

		return array(
			'id'     => 0,
			'url'    => $url,
			'srcset' => '',
			'width'  => $found['width'],
			'height' => $found['height'],
		);
	}

	/**
	 * Whether a saved link is plainly a link to the image's own file: the
	 * original, the full size or one of its sizes, on this site or on the
	 * host its file address uses, for example a CDN. For an image from a web
	 * address, its own file is the address it shows, on the same host. The
	 * link's path must equal one of those files' paths exactly.
	 *
	 * The answer only decides whether the link opens the lightbox. The
	 * address the lightbox uses always comes from the attachment, see
	 * set_trigger_attributes(), so a link that slips through can never
	 * point the lightbox, the download button or a shared link elsewhere.
	 *
	 * @param string|null|bool $href  Link address.
	 * @param array            $image Data from image_data().
	 * @return bool
	 */
	private static function links_to_own_file( $href, array $image ) {
		$link = self::host_and_path( $href );

		if ( ! $link ) {
			return false;
		}

		// Most links are the file's own address, letter for letter.
		if ( '' !== $link[0] && $href === $image['url'] ) {
			return true;
		}

		// A path with no host is on this site, as a browser reads it.
		$site = self::host_and_path( home_url( '/' ) );
		$site = $site ? $site[0] : '';
		$host = '' === $link[0] ? $site : $link[0];

		foreach ( self::own_file_urls( $image ) as $url ) {
			$file = self::host_and_path( $url );

			if ( $file && $file[1] === $link[1] && ( $file[0] === $host || ( $image['id'] && $site === $host ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The addresses of an image's own files.
	 *
	 * @param array $image   Data from image_data().
	 * @param bool  $backups Also the files from before the image was edited.
	 * @return string[]
	 */
	private static function own_file_urls( array $image, $backups = false ) {
		$urls = array( $image['url'] );

		if ( ! $image['id'] ) {
			return $urls;
		}

		$original = wp_get_original_image_url( $image['id'] );

		if ( is_string( $original ) && '' !== $original ) {
			$urls[] = $original;
		}

		$meta   = wp_get_attachment_metadata( $image['id'] );
		$folder = substr( $image['url'], 0, strrpos( $image['url'], '/' ) + 1 );

		$sizes = is_array( $meta ) && isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array();

		if ( $backups ) {
			$old   = get_post_meta( $image['id'], '_wp_attachment_backup_sizes', true );
			$sizes = array_merge( $sizes, is_array( $old ) ? array_values( $old ) : array() );
		}

		if ( $sizes ) {
			foreach ( $sizes as $size ) {
				if ( is_array( $size ) && isset( $size['file'] ) && is_string( $size['file'] ) && '' !== $size['file'] ) {
					$urls[] = $folder . $size['file'];
				}
			}
		}

		return $urls;
	}

	/**
	 * Host and path of an address, read the way a browser reads a link:
	 * spaces and control characters at the ends are dropped, tabs and line
	 * breaks inside are removed, the query and fragment are ignored and the
	 * path is decoded. An address with a scheme but no host is not plain.
	 *
	 * @param mixed $url Address.
	 * @return array|null Lower case host, empty for a path on this site, and path.
	 */
	private static function host_and_path( $url ) {
		if ( ! is_string( $url ) ) {
			return null;
		}

		$url = trim( str_replace( array( "\t", "\n", "\r" ), '', $url ), "\x00..\x20" );

		// Browsers read a backslash as a slash, PHP does not. Not plain.
		$parsed = '' === $url || false !== strpos( $url, '\\' ) ? false : wp_parse_url( $url );

		// A user name before the host is not a plain address either.
		if ( ! is_array( $parsed ) || empty( $parsed['path'] ) || isset( $parsed['user'] ) || isset( $parsed['pass'] ) ) {
			return null;
		}

		$host = isset( $parsed['host'] ) ? strtolower( $parsed['host'] ) : '';

		if ( '' === $host && isset( $parsed['scheme'] ) ) {
			return null;
		}

		return array( $host, rawurldecode( $parsed['path'] ) );
	}

	/**
	 * Finds the block's image in one pass and bookmarks what will change:
	 * the link around the image, if any, and the first and last tag of what
	 * a new link would wrap, the img or the picture element around it. A
	 * link that comes after the image, such as one in the caption, is not
	 * the image link.
	 *
	 * @param Html_Editor $editor Editor at the start of the block.
	 * @return array|null What the img tag says, or null when there is no img.
	 */
	private static function find_image( Html_Editor $editor ) {
		$link    = false;
		$picture = false;

		while ( $editor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag    = $editor->get_tag();
			$closer = $editor->is_tag_closer();

			if ( 'A' === $tag ) {
				$link = ! $closer;

				if ( $link ) {
					$editor->set_bookmark( 'link' );
				}
			} elseif ( 'PICTURE' === $tag ) {
				$picture = ! $closer;

				if ( $picture ) {
					$editor->set_bookmark( 'first' );
				}
			} elseif ( 'IMG' === $tag && ! $closer ) {
				$found = array(
					'linked' => $link,
					'href'   => '',
					'target' => '',
					'src'    => self::text( $editor->get_attribute( 'src' ) ),
					'alt'    => self::text( $editor->get_attribute( 'alt' ) ),
					'id'     => self::id_on_img( $editor ),
					'width'  => Util::size( self::text( $editor->get_attribute( 'width' ) ) ),
					'height' => Util::size( self::text( $editor->get_attribute( 'height' ) ) ),
				);

				if ( ! $picture ) {
					$editor->set_bookmark( 'first' );
					$editor->set_bookmark( 'last' );
				} else {
					// A new link wraps the whole picture element.
					while ( $editor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
						if ( 'PICTURE' === $editor->get_tag() && $editor->is_tag_closer() ) {
							$editor->set_bookmark( 'last' );
							break;
						}
					}
				}

				if ( $link && $editor->seek( 'link' ) ) {
					$found['href']   = self::text( $editor->get_attribute( 'href' ) );
					$found['target'] = self::text( $editor->get_attribute( 'target' ) );
				}

				return $found;
			}
		}

		return null;
	}

	/**
	 * Whether every size in the metadata has a usable width and height.
	 * Core's srcset code stops with a fatal error on text there, so the
	 * plugin skips its own srcset then. The lightbox still works, from the
	 * page image's sizes and the full size file.
	 *
	 * @param mixed $meta Attachment metadata.
	 * @return bool
	 */
	private static function sizes_are_sound( $meta ) {
		$sizes = is_array( $meta ) && isset( $meta['sizes'] ) ? $meta['sizes'] : array();

		if ( ! is_array( $sizes ) ) {
			return false;
		}

		foreach ( $sizes as $size ) {
			if ( ! is_array( $size ) || ! isset( $size['width'], $size['height'] ) || ! Util::size( $size['width'] ) || ! Util::size( $size['height'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the page image shows a file with the same shape as the full
	 * size. Then the lightbox builds its list of sizes from the page
	 * image's own srcset plus the full size, and the trigger does not need
	 * a second copy of the list, which was most of the bytes the plugin
	 * added to a page. A cropped size, such as a square thumbnail, has
	 * another shape, so its trigger keeps the list.
	 *
	 * @param array $found From find_image().
	 * @param mixed $meta  Attachment metadata.
	 * @return bool
	 */
	private static function shows_same_shape( array $found, $meta ) {
		$width  = is_array( $meta ) && isset( $meta['width'] ) ? Util::size( $meta['width'] ) : 0;
		$height = is_array( $meta ) && isset( $meta['height'] ) ? Util::size( $meta['height'] ) : 0;
		$shown  = self::host_and_path( $found['src'] );

		if ( ! $width || ! $height || ! $shown || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
			return false;
		}

		// The full size itself, or the scaled copy WordPress makes of a big upload.
		if ( isset( $meta['file'] ) && is_string( $meta['file'] ) && wp_basename( $meta['file'] ) === wp_basename( $shown[1] ) ) {
			return true;
		}

		foreach ( $meta['sizes'] as $size ) {
			if ( ! is_array( $size ) || ! isset( $size['file'] ) || ! is_string( $size['file'] ) || wp_basename( $shown[1] ) !== $size['file'] ) {
				continue;
			}

			$size_width  = isset( $size['width'] ) ? Util::size( $size['width'] ) : 0;
			$size_height = isset( $size['height'] ) ? Util::size( $size['height'] ) : 0;

			// The same shape when the rounded sizes agree, as core decides for srcset.
			return $size_width && $size_height && abs( $size_width / $size_height - $width / $height ) < 0.01;
		}

		return false;
	}

	/**
	 * The media library ID an img tag carries: data-id, as old galleries
	 * write it, or else its wp-image class.
	 *
	 * @param Html_Editor $editor Editor on the img tag.
	 * @return int The ID, or 0.
	 */
	private static function id_on_img( Html_Editor $editor ) {
		$id = self::text( $editor->get_attribute( 'data-id' ) );

		if ( is_numeric( $id ) ) {
			return Util::id( $id );
		}

		foreach ( $editor->class_list() as $class ) {
			if ( 0 === strpos( $class, 'wp-image-' ) && ctype_digit( substr( $class, 9 ) ) ) {
				return Util::id( substr( $class, 9 ) );
			}
		}

		return 0;
	}

	/**
	 * An attribute value as text. A missing or valueless attribute is empty.
	 *
	 * @param mixed $value Value from get_attribute().
	 * @return string
	 */
	private static function text( $value ) {
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Accessible name for the trigger link. Many images have no alt text,
	 * so the name falls back to the caption, then to the image's place in
	 * its gallery, then to the attachment title.
	 *
	 * @param string      $alt    Image alt text.
	 * @param Html_Editor $editor Editor just after the image, for the caption.
	 * @param array       $flag   The decision, with the place in the gallery.
	 * @param int         $id     Media library ID, 0 for none.
	 * @return string
	 */
	private static function label( $alt, Html_Editor $editor, array $flag, $id ) {
		$name = self::clean_text( $alt );

		// The caption is read right after the link anyway, so the name
		// needs only its start.
		if ( '' === $name ) {
			$name = self::shorten( self::caption_text( $editor ) );
		}

		if ( '' === $name && isset( $flag['place'] ) && is_array( $flag['place'] ) ) {
			return sprintf(
				/* translators: 1: Image number, 2: Number of images in the gallery. */
				__( 'Enlarge image %1$d of %2$d', 'shivweb-image-gallery' ),
				$flag['place'][0],
				$flag['place'][1]
			);
		}

		if ( '' === $name && $id ) {
			$name = trim( wp_strip_all_tags( get_the_title( $id ) ) );
		}

		return '' === $name
			? __( 'Enlarge image', 'shivweb-image-gallery' )
			/* translators: %s: Image alt text, caption or title. */
			: sprintf( __( 'Enlarge image: %s', 'shivweb-image-gallery' ), $name );
	}

	/**
	 * The text of the block's caption, read from the editor's position on.
	 *
	 * @param Html_Editor $editor Editor just after the image.
	 * @return string
	 */
	private static function caption_text( Html_Editor $editor ) {
		$text = '';
		$in   = false;

		while ( $editor->next_token() ) {
			$tag = $editor->get_tag();

			if ( 'FIGCAPTION' === $tag ) {
				if ( $editor->is_tag_closer() ) {
					break;
				}

				$in = true;
			} elseif ( 'FIGURE' === $tag && $editor->is_tag_closer() ) {
				// The image's own figure ends: any later caption is another image's.
				break;
			} elseif ( $in && '#text' === $editor->get_token_name() ) {
				$text .= $editor->get_modifiable_text();

				// The name uses only the start of a long caption.
				if ( strlen( $text ) > 4000 ) {
					break;
				}
			}
		}

		return self::clean_text( $text );
	}

	/**
	 * Text with its spaces collapsed and trimmed. A no-break space alone is
	 * no text either.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean_text( $text ) {
		$clean = preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );

		return trim( is_string( $clean ) ? $clean : preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * Text cut to about 100 characters, at a space where there is one.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function shorten( $text ) {
		if ( mb_strlen( $text ) <= 100 ) {
			return $text;
		}

		$cut  = mb_substr( $text, 0, 100 );
		$word = preg_replace( '/\s+\S*$/u', '', $cut );

		return ( is_string( $word ) && mb_strlen( $word ) >= 60 ? $word : $cut ) . '…';
	}

	/**
	 * The image's place among the images of its gallery, as number and total.
	 *
	 * Core renders a gallery's images one after another, so the place is a
	 * count, which tells identical Image blocks apart. When the count does
	 * not match, for example because something rendered an image another
	 * way, the place is looked up instead.
	 *
	 * @param mixed     $source_block Parsed Image block, as its gallery holds it.
	 * @param array     $gallery      Parsed Gallery block.
	 * @param \WP_Block $instance     The gallery's block instance.
	 * @return int[]|null
	 */
	private static function place_in_gallery( $source_block, array $gallery, $instance ) {
		$images = array();

		foreach ( isset( $gallery['innerBlocks'] ) && is_array( $gallery['innerBlocks'] ) ? $gallery['innerBlocks'] : array() as $inner ) {
			if ( is_array( $inner ) && isset( $inner['blockName'] ) && 'core/image' === $inner['blockName'] ) {
				$images[] = $inner;
			}
		}

		$count = count( $images );

		if ( self::$placing['gallery'] !== $instance || self::$placing['next'] >= $count ) {
			self::$placing = array(
				'gallery' => $instance,
				'next'    => 0,
			);
		}

		$index = self::$placing['next'];

		if ( ! isset( $images[ $index ] ) || $images[ $index ] !== $source_block ) {
			$index = array_search( $source_block, $images, true );
		}

		if ( false === $index ) {
			return null;
		}

		self::$placing['next'] = $index + 1;

		return array( $index + 1, $count );
	}

	/**
	 * The attributes that make a link a lightbox trigger. The address always
	 * comes from the attachment, also on a reused link, so the lightbox, the
	 * download button and a shared link open the image's own file whatever
	 * the saved link said.
	 *
	 * @param array $image Data from image_data(), with the label.
	 * @return array Attribute names and raw values.
	 */
	private static function trigger_attributes( array $image ) {
		$attributes = array(
			'href'               => esc_url_raw( $image['url'] ),
			'data-swig-lightbox' => self::key(),
			'aria-haspopup'      => 'dialog',
			'aria-label'         => $image['label'],
		);

		if ( $image['srcset'] ) {
			$attributes['data-swig-srcset'] = $image['srcset'];
		}

		if ( $image['id'] ) {
			$attributes['data-swig-id'] = (string) $image['id'];
		}

		if ( $image['width'] && $image['height'] ) {
			$attributes['data-swig-width']  = (string) $image['width'];
			$attributes['data-swig-height'] = (string) $image['height'];
		}

		return $attributes;
	}

	/**
	 * Adds the trigger attributes to the link the editor is on.
	 *
	 * @param Html_Editor $editor Editor positioned on the link.
	 * @param array       $image  Data from image_data(), with the label.
	 */
	private static function set_trigger_attributes( Html_Editor $editor, array $image ) {
		// The processor escapes every value.
		foreach ( self::trigger_attributes( $image ) as $name => $value ) {
			$editor->set_attribute( $name, $value );
		}

		$editor->add_class( 'swig-trigger' );

		// A reused link keeps the look core gives it.
		if ( null === $editor->get_attribute( 'style' ) ) {
			$editor->set_attribute( 'style', 'cursor:zoom-in' );
		}
	}

	/**
	 * The opening tag of a new trigger link.
	 *
	 * @param array $image Data from image_data(), with the label and style.
	 * @return string
	 */
	private static function link_open( array $image ) {
		$attributes = array( 'class' => 'swig-trigger' ) + self::trigger_attributes( $image ) + array( 'style' => $image['style'] );
		$html       = '<a';

		foreach ( $attributes as $name => $value ) {
			$html .= ' ' . $name . '="' . ( 'href' === $name ? esc_url( $value ) : esc_attr( $value ) ) . '"';
		}

		return $html . '>';
	}
}
