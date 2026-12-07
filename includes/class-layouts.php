<?php
/**
 * Gallery layouts, captions, hover effects and focal points.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Adds classes and CSS variables to core Gallery blocks.
 *
 * Every layout is pure CSS. The server writes each image's aspect ratio
 * from attachment data, so the browser can place images before they load
 * and nothing jumps. A gallery left on the core look gets no extra markup.
 */
final class Layouts {

	/**
	 * Captions, hover effects and what every plugin layout shares.
	 */
	const STYLE = 'shivweb-ig-layouts';

	/**
	 * One small stylesheet per layout, so a page loads only what its
	 * galleries use, and core's own gallery styles still fit in the CSS
	 * WordPress prints inline.
	 */
	const LAYOUT_STYLES = array(
		'masonry'   => 'shivweb-ig-layout-masonry',
		'justified' => 'shivweb-ig-layout-justified',
		'carousel'  => 'shivweb-ig-layout-carousel',
	);

	/**
	 * Masonry row units per column width. Firefox stops at 10,000 grid
	 * rows, and a twentieth of a column keeps a column of about 300
	 * portrait or 600 landscape photos inside that. The crop of each image
	 * takes up the rounding.
	 * Mirrors UNITS in src/editor/preview.js and the 20 in layout.scss.
	 */
	const MASONRY_UNITS = 20;

	/**
	 * Block attributes this class adds, with their types.
	 */
	const GALLERY_ATTRIBUTES = array(
		'swigLayout'         => 'string',
		'swigColumnsTablet'  => 'number',
		'swigColumnsMobile'  => 'number',
		'swigRowHeight'      => 'number',
		'swigHover'          => 'string',
		'swigCaption'        => 'string',
		'swigCaptionDisplay' => 'string',
		'swigAutoplay'       => 'number',
		'swigLoop'           => 'boolean',
		'swigArrows'         => 'boolean',
		'swigDots'           => 'boolean',
	);

	const LAYOUTS = array( 'grid', 'masonry', 'justified', 'carousel' );

	/**
	 * Core's default gap for the Gallery block.
	 */
	const DEFAULT_GAP = 'var( --wp--style--gallery-gap-default, var( --gallery-block--gutter-size, var( --wp--style--block-gap, 0.5em ) ) )';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'register_block_type_args', array( __CLASS__, 'add_attributes' ), 10, 2 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_style' ) );
		add_filter( 'render_block_core/gallery', array( __CLASS__, 'render_gallery' ), 20, 2 );
		add_filter( 'render_block_core/image', array( __CLASS__, 'render_focal_point' ), 30, 3 );
	}

	/**
	 * Registers the attributes on the server too.
	 *
	 * @param array  $args Block type arguments.
	 * @param string $name Block name.
	 * @return array
	 */
	public static function add_attributes( $args, $name ) {
		if ( 'core/gallery' === $name ) {
			foreach ( self::GALLERY_ATTRIBUTES as $key => $type ) {
				$args['attributes'][ $key ] = array( 'type' => $type );
			}
		}

		return $args;
	}

	/**
	 * Registers a stylesheet the first time a gallery needs it, never on
	 * init. Creating the style list on init stops the login page from
	 * combining its files, and reading theme.json on init freezes it before
	 * themes and plugins register their own blocks.
	 *
	 * @param string $layout Layout name, or '' for the shared stylesheet.
	 * @return string The handle, or '' when the file is missing.
	 */
	private static function register_style( $layout = '' ) {
		// A grid has no stylesheet of its own.
		$layout = isset( self::LAYOUT_STYLES[ $layout ] ) ? $layout : '';
		$handle = '' === $layout ? self::STYLE : self::LAYOUT_STYLES[ $layout ];

		if ( wp_style_is( $handle, 'registered' ) ) {
			return $handle;
		}

		// Every layout stylesheet builds on the shared one.
		if ( '' !== $layout && '' === self::register_style() ) {
			return '';
		}

		$name = '' === $layout ? 'layouts' : 'layout-' . $layout;
		$file = SHIVWEB_IG_DIR . 'build/' . $name . ( is_rtl() ? '-rtl' : '' ) . '.css';

		if ( ! is_readable( $file ) ) {
			return '';
		}

		// The rules print inside the page, a few kilobytes at most. So they
		// cost no extra request, no Remove Unused CSS tool can separate them
		// from the galleries that use them, and they take none of the room
		// WordPress keeps for printing core's block styles inline, such as
		// the gallery's own.
		wp_register_style( $handle, false, '' === $layout ? array() : array( self::STYLE ), SHIVWEB_IG_VERSION );

		// After the file's rules come its per device rules, built from the
		// site's breakpoints, so they override the base rules at the same
		// priority.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this plugin's own build.
		$css = trim( (string) file_get_contents( $file ) ) . self::breakpoint_css( $layout );

		wp_add_inline_style( $handle, $css );

		return $handle;
	}

	/**
	 * Loads the stylesheets of one layout on this page, called by each
	 * gallery that uses a plugin feature. A plain core gallery loads nothing.
	 *
	 * Block themes render the page before its head, so the stylesheets land
	 * in the head. On classic themes WordPress moves styles that galleries
	 * ask for late into the head too. A site that switched that off, or a
	 * gallery rendered after WordPress collected those styles, would get
	 * them at the end of the page or not at all, so there they print right
	 * before the gallery instead.
	 *
	 * @param string $layout Layout name: grid, masonry, justified or carousel.
	 * @return string Markup to print before the gallery, usually empty.
	 */
	private static function enqueue_style( $layout ) {
		static $printed = array();

		$handle = self::register_style( $layout );

		if ( '' === $handle || wp_style_is( $handle, 'done' ) ) {
			return '';
		}

		wp_enqueue_style( $handle );

		if ( isset( $printed[ $handle ] ) || ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) || self::styles_reach_head() ) {
			return '';
		}

		// What this request printed before a gallery already counts as done
		// here, so each stylesheet prints once.
		$styles       = wp_styles();
		$done         = $styles->done;
		$styles->done = array_values( array_unique( array_merge( $done, array_keys( $printed ) ) ) );

		ob_start();
		$styles->do_items( array( $handle ) );

		// Without ids: the copy WordPress prints at the end has them.
		$html = (string) preg_replace( '/(<(?:style|link)\b[^>]*?)\s+id=([\'"])[^\'"]*\2/i', '$1', (string) ob_get_clean() );

		foreach ( array_diff( $styles->done, $done ) as $name ) {
			$printed[ $name ] = true;
		}

		// WordPress still prints them at the end of the page too: a plugin
		// that renders the content in advance and keeps only its text, such
		// as a reading time counter, throws this copy away.
		$styles->done = $done;

		return $html;
	}

	/**
	 * Whether WordPress will still move a style asked for now into the head:
	 * classic themes with on demand block styles and its output buffer, the
	 * default since WordPress 6.9, until it collects the late styles in the
	 * footer, at wp_footer priority 20.
	 *
	 * @return bool
	 */
	private static function styles_reach_head() {
		global $wp_filter;

		if ( ! did_action( 'wp_template_enhancement_output_buffer_started' )
			|| false === has_action( 'wp_template_enhancement_output_buffer_started', 'wp_hoist_late_printed_styles' )
			|| did_action( 'wp_print_footer_scripts' ) ) {
			return false;
		}

		return ! doing_action( 'wp_footer' ) || ( isset( $wp_filter['wp_footer'] ) && $wp_filter['wp_footer']->current_priority() < 20 );
	}

	/**
	 * Loads every layout in the block editor, which previews any gallery.
	 */
	public static function editor_style() {
		if ( ! is_admin() ) {
			return;
		}

		foreach ( array_keys( self::LAYOUT_STYLES ) as $layout ) {
			$handle = self::register_style( $layout );

			if ( '' !== $handle ) {
				wp_enqueue_style( $handle );
			}
		}
	}

	/**
	 * Media queries for tablets and phones, from the site's viewport
	 * settings in theme.json, as WordPress builds its responsive styles.
	 *
	 * WP_Theme_JSON is marked private in core, but core's own Gallery and
	 * Navigation blocks read the queries through this method in the same
	 * guarded way, the Gutenberg plugin's copy first. If it ever goes, or
	 * returns something else, the 7.1 defaults apply.
	 *
	 * @return array Media query for 'tablet' and 'mobile'.
	 */
	public static function media_queries() {
		$queries = array(
			'tablet' => '@media (480px < width <= 782px)',
			'mobile' => '@media (width <= 480px)',
		);

		foreach ( array( 'WP_Theme_JSON_Gutenberg', 'WP_Theme_JSON' ) as $class ) {
			// Only a public static method will do, and any surprise inside
			// it leaves the defaults.
			if ( class_exists( $class ) && is_callable( array( $class, 'get_viewport_media_queries' ) ) ) {
				$settings = wp_get_global_settings();

				try {
					$core = call_user_func( array( $class, 'get_viewport_media_queries' ), isset( $settings['viewport'] ) ? $settings['viewport'] : null );
				} catch ( \Throwable $error ) {
					$core = null;
				}

				foreach ( array( 'tablet', 'mobile' ) as $device ) {
					if ( is_array( $core ) && isset( $core[ '@' . $device ] ) && is_string( $core[ '@' . $device ] ) && 0 === strpos( $core[ '@' . $device ], '@media' ) ) {
						$queries[ $device ] = $core[ '@' . $device ];
					}
				}

				break;
			}
		}

		return $queries;
	}

	/**
	 * CSS for the rules of one stylesheet that change per device.
	 *
	 * @param string $layout Layout name, or '' for the shared stylesheet.
	 * @return string
	 */
	public static function breakpoint_css( $layout = '' ) {
		$queries = self::media_queries();
		$gallery = '.wp-block-gallery.has-nested-images.swig-gallery';
		$image   = 'figure.wp-block-image:not(#swig-image)';
		$width   = 'width:calc((100% - (var(--swig-c) - 1) * var(--swig-gap)) / var(--swig-c))';

		if ( 'justified' === $layout ) {
			return $queries['mobile'] . '{' . $gallery . '.swig-justified{--swig-h:calc(var(--swig-row-h,240px) * 0.6);--swig-hn:calc(var(--swig-row-n,240) * 0.6)}}';
		}

		if ( '' !== $layout ) {
			return '';
		}

		return $queries['tablet'] . '{'
				. $gallery . '{--swig-c:var(--swig-cols-t,var(--swig-cols,3))}'
				. $gallery . '.swig-has-tablet:not(.swig-masonry,.swig-justified,.swig-carousel) ' . $image . '{' . $width . '}'
			. '}'
			. $queries['mobile'] . '{'
				. $gallery . '{--swig-c:var(--swig-cols-m,2)}'
				. $gallery . '.swig-has-mobile:not(.swig-masonry,.swig-justified,.swig-carousel) ' . $image . '{' . $width . '}'
			. '}';
	}

	/**
	 * The gallery's options, from its own attributes or the global defaults.
	 * With no column count saved, a gallery shows as many columns as it has
	 * images, up to 3, as core does.
	 *
	 * @param array $attrs Gallery attributes.
	 * @param int   $count Number of images, 0 when unknown.
	 * @return array
	 */
	public static function options( array $attrs, $count = 0 ) {
		$defaults = Settings::get( 'gallery' );
		$schema   = Settings::schema()['gallery'];

		$pick = static function ( $key, $setting ) use ( $attrs, $defaults, $schema ) {
			$value = isset( $attrs[ $key ] ) ? $attrs[ $key ] : null;

			return in_array( $value, $schema[ $setting ]['choices'], true ) ? $value : $defaults[ $setting ];
		};

		$layout = isset( $attrs['swigLayout'] ) && in_array( $attrs['swigLayout'], self::LAYOUTS, true ) ? $attrs['swigLayout'] : 'grid';
		$cols   = self::whole( isset( $attrs['columns'] ) ? $attrs['columns'] : null, 1, 8, $count > 0 ? min( 3, (int) $count ) : 3 );

		return array(
			'layout'   => $layout,
			'columns'  => $cols,
			'tablet'   => self::column_count( $attrs, 'swigColumnsTablet' ),
			'mobile'   => self::phone_columns( $attrs ),
			'height'   => self::whole( isset( $attrs['swigRowHeight'] ) ? $attrs['swigRowHeight'] : null, 80, 600, (int) $defaults['justified_row_height'] ),
			'hover'    => $pick( 'swigHover', 'hover_effect' ),
			'caption'  => $pick( 'swigCaption', 'caption_style' ),
			'display'  => $pick( 'swigCaptionDisplay', 'caption_visibility' ),
			'ratio'    => self::slide_ratio( isset( $attrs['aspectRatio'] ) ? $attrs['aspectRatio'] : '' ),
			'autoplay' => self::whole( isset( $attrs['swigAutoplay'] ) ? $attrs['swigAutoplay'] : null, 0, 30, 0 ),
			'loop'     => isset( $attrs['swigLoop'] ) && true === $attrs['swigLoop'],
			'arrows'   => ! isset( $attrs['swigArrows'] ) || false !== $attrs['swigArrows'],
			'dots'     => ! isset( $attrs['swigDots'] ) || false !== $attrs['swigDots'],
		);
	}

	/**
	 * The phone column count. With no phone count saved, phones never get
	 * more columns than tablets: a tablet count of 1 gives phones 1 too.
	 * Every other phone default is 2 at most, so it never passes the tablet
	 * count.
	 * Mirrors serverAttributes() in src/editor/utils.js.
	 *
	 * @param array $attrs Gallery attributes.
	 * @return int 0 when phones keep the default.
	 */
	private static function phone_columns( array $attrs ) {
		$phone = self::column_count( $attrs, 'swigColumnsMobile' );

		return $phone ? $phone : ( 1 === self::column_count( $attrs, 'swigColumnsTablet' ) ? 1 : 0 );
	}

	/**
	 * Slide shape for the carousel, from the gallery's Aspect ratio setting.
	 * Original has no single shape, so slides use 4/3.
	 *
	 * @param mixed $value Core aspectRatio attribute, such as 16/9 or 1.
	 * @return string CSS aspect-ratio value.
	 */
	private static function slide_ratio( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		if ( ! preg_match( '#^\d+(\.\d+)?(\s*/\s*\d+(\.\d+)?)?$#', $value ) ) {
			return '4/3';
		}

		// A zero gives the slide no shape at all, and a shape far from any
		// photo's makes slides millions of pixels tall or a pixel thin.
		$parts = array_map( 'floatval', explode( '/', $value ) );
		$ratio = isset( $parts[1] ) ? ( $parts[1] > 0 ? $parts[0] / $parts[1] : 0 ) : $parts[0];

		return $ratio >= 0.1 && $ratio <= 10 ? $value : '4/3';
	}

	/**
	 * A per device column count, or 0 when the editor never set one.
	 *
	 * @param array  $attrs Gallery attributes.
	 * @param string $key   Attribute name.
	 * @return int
	 */
	private static function column_count( array $attrs, $key ) {
		return self::whole( isset( $attrs[ $key ] ) ? $attrs[ $key ] : null, 1, 8, 0 );
	}

	/**
	 * A whole number from a saved value, kept between two limits. Clamped
	 * before the cast: a huge saved number cast to int warns on PHP 8.5.
	 * A number saved as text counts as no value, as in the block editor,
	 * whose parser drops it for a number attribute.
	 *
	 * @param mixed $value    Saved value.
	 * @param int   $min      Lowest result.
	 * @param int   $max      Highest result.
	 * @param int   $fallback Result when the value is not a number.
	 * @return int
	 */
	private static function whole( $value, $min, $max, $fallback ) {
		if ( ! is_int( $value ) && ! is_float( $value ) ) {
			return $fallback;
		}

		$value = (float) $value;

		return is_nan( $value ) ? $fallback : (int) max( $min, min( $max, $value ) );
	}

	/**
	 * Adds layout classes and variables to the gallery.
	 *
	 * @param string $content Rendered gallery HTML.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public static function render_gallery( $content, $block ) {
		$attrs = is_array( $block ) && isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		// A gallery saved before WordPress 5.9 keeps its images in its own
		// markup and keeps the core look until it is saved again in the
		// editor. A gallery that shows attached media has no inner blocks
		// either, but core renders its images the current way.
		if ( ! is_string( $content ) || ( empty( $block['innerBlocks'] ) && empty( $attrs['dynamicContent'] ) ) ) {
			return $content;
		}

		// A gallery with no images, for example after every image was
		// removed, gets no wrappers, no keyboard stop and no script.
		if ( false === stripos( $content, '<img' ) ) {
			return $content;
		}

		$options = self::options( $attrs );
		$layout  = $options['layout'];

		// Masonry, justified rows and carousel give every image its own
		// space, so captions sit on the image. Below would break the shape.
		if ( 'grid' !== $layout && 'below' === $options['caption'] ) {
			$options['caption'] = 'overlay';
		}

		$display = 'always' !== $options['display'] && 'below' !== $options['caption'] ? $options['display'] : '';
		$classes = self::gallery_classes( $options, $display );

		// Left on the core look: change nothing and load nothing.
		if ( ! $classes ) {
			return $content;
		}

		/*
		 * Read the gallery before changing anything. When the markup is not
		 * what core makes, for example because another plugin put something
		 * around the gallery, it keeps the core look rather than half a
		 * layout. A grid needs nothing from its images, unless its captions
		 * show on hover.
		 */
		$processor = new Html_Editor( $content );
		$shaped    = 'masonry' === $layout || 'justified' === $layout;
		$gallery   = self::read_gallery( $processor, 'grid' !== $layout || 'hover' === $display, $shaped );

		if ( null === $gallery ) {
			return $content;
		}

		// A caption shown on hover appears when its image has keyboard
		// focus. An image with a caption but no link can never have it,
		// so then the gallery shows its captions all the time.
		if ( 'hover' === $display && $gallery['bare_captions'] ) {
			$classes = self::gallery_classes( $options, '' );

			if ( ! $classes ) {
				return $content;
			}
		}

		// Now the number of images is known.
		if ( $gallery['count'] ) {
			$options['columns'] = self::options( $attrs, $gallery['count'] )['columns'];
		}

		$processor->add_class( 'swig-gallery' );

		foreach ( $classes as $class ) {
			$processor->add_class( $class );
		}

		self::append_style( $processor, self::gallery_variables( $options ) );

		if ( 'grid' !== $layout ) {
			self::add_gaps( $attrs, $processor, $layout );
		}

		if ( 'carousel' === $layout ) {
			$slides = self::set_carousel_data( $processor, $options );
		}

		if ( $shaped ) {
			self::add_image_shapes( $processor, $gallery['shapes'] );
		}

		if ( 'masonry' === $layout ) {
			$html = $processor->wrap_between( 'gallery', 'images-end', '<div class="swig-lanes">', '</div>' );
		} elseif ( 'carousel' === $layout ) {
			$html = $processor->wrap_between(
				'gallery',
				'images-end',
				self::carousel_before(),
				self::carousel_after( $options, $slides )
			);
		} else {
			$html = $processor->get_updated_html();
		}

		if ( null === $html ) {
			return $content;
		}

		if ( 'carousel' === $layout ) {
			Assets::request( 'carousel' );
		}

		return self::enqueue_style( $layout ) . $html;
	}

	/**
	 * The plugin classes a gallery gets, besides swig-gallery.
	 *
	 * @param array  $options Resolved options.
	 * @param string $display Caption display: hover, hide-on-hover, or '' for always.
	 * @return string[]
	 */
	private static function gallery_classes( array $options, $display ) {
		$layout = $options['layout'];

		return array_values(
			array_filter(
				array(
					'grid' !== $layout ? 'swig-' . $layout : '',
					'overlay' !== $options['caption'] ? 'swig-caption-' . $options['caption'] : '',
					'' !== $display ? 'swig-caption-' . $display : '',
					'none' !== $options['hover'] ? 'swig-hover-' . $options['hover'] : '',
					$options['tablet'] ? 'swig-has-tablet' : '',
					$options['mobile'] ? 'swig-has-mobile' : '',
				)
			)
		);
	}

	/**
	 * Reads the gallery in one pass, never going back per image. Leaves the
	 * editor on the gallery figure, bookmarked as 'gallery'.
	 *
	 * With $images it also reads to where the images end and bookmarks it
	 * as 'images-end': the gallery's own caption, a direct child, or else
	 * its closing tag. Image captions sit inside image figures, one level
	 * deeper, so they never count. It notes whether an image figure has a
	 * caption but nothing that can take keyboard focus. With
	 * $shapes it also notes the shape of each image figure, in order, from
	 * the first img inside that figure.
	 *
	 * @param Html_Editor $processor Editor at the start of the gallery markup.
	 * @param bool        $images    Whether to read the images.
	 * @param bool        $shapes    Whether to note their shapes.
	 * @return array|null The number of image figures, their shapes, width /
	 *                    height or 0 when unknown or not read, and whether
	 *                    any has a caption but no link. Null when the markup
	 *                    is not a gallery the plugin knows.
	 */
	private static function read_gallery( Html_Editor $processor, $images, $shapes ) {
		if ( ! $processor->next_tag( 'figure' ) || ! $processor->has_class( 'wp-block-gallery' ) ) {
			return null;
		}

		$processor->set_bookmark( 'gallery' );

		$gallery = array(
			'count'         => 0,
			'shapes'        => array(),
			'bare_captions' => false,
		);

		if ( ! $images ) {
			return $gallery;
		}

		$depth   = 1;
		$found   = false;
		$current = -1;
		$level   = 0;
		$read    = false;
		$linked  = false;
		$caption = false;

		while ( ! $found && $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag    = $processor->get_tag();
			$closer = $processor->is_tag_closer();

			if ( 'FIGURE' === $tag && ! $closer ) {
				++$depth;

				// Every image figure counts, at any depth, the same ones
				// add_image_shapes() finds in the same order.
				if ( $processor->has_class( 'wp-block-image' ) ) {
					$gallery['shapes'][] = 0;
					$current             = count( $gallery['shapes'] ) - 1;
					$level               = $depth;
					$read                = false;
					$linked              = false;
					$caption             = false;
				}
			} elseif ( 'FIGURE' === $tag ) {
				if ( $current >= 0 && $depth === $level ) {
					$gallery['bare_captions'] = $gallery['bare_captions'] || ( $caption && ! $linked );
					$current                  = -1;
				}

				--$depth;
				$found = 0 === $depth;
			} elseif ( 'FIGCAPTION' === $tag && ! $closer && 1 === $depth ) {
				$found = true;
			} elseif ( $current >= 0 && ! $closer ) {
				if ( 'IMG' === $tag && $shapes && ! $read ) {
					$gallery['shapes'][ $current ] = self::ratio( $processor );
					$read                          = true;
				}

				// A link, a button such as core's own lightbox trigger, or
				// anything else that takes keyboard focus.
				$tabindex = $processor->get_attribute( 'tabindex' );

				if ( ( 'A' === $tag && null !== $processor->get_attribute( 'href' ) )
					|| ( 'BUTTON' === $tag && null === $processor->get_attribute( 'disabled' ) )
					|| ( is_string( $tabindex ) && is_numeric( $tabindex ) && (int) $tabindex >= 0 ) ) {
					$linked = true;
				}

				if ( 'FIGCAPTION' === $tag ) {
					$caption = true;
				}
			}

			if ( $found ) {
				$processor->set_bookmark( 'images-end' );
			}
		}

		$gallery['count'] = count( $gallery['shapes'] );

		return $found && $processor->seek( 'gallery' ) ? $gallery : null;
	}

	/**
	 * Most page dots a carousel shows. With more pages, the carousel script
	 * shows a page counter such as "3 of 48" instead.
	 */
	const CAROUSEL_DOTS = 10;

	/**
	 * Carousels named so far in this request, so each gets its own name.
	 *
	 * @var int
	 */
	private static $carousels = 0;

	/**
	 * Carousel settings for the script, and the labels screen readers need,
	 * on the gallery and its slides.
	 *
	 * Every slide image and picture source gets a3-notlazy, a3 Lazy Load's
	 * own opt out: a3 checks images only when the page scrolls, so it would
	 * leave slides brought in sideways blank. Plugins that load an image once
	 * it comes into view, such as WP Rocket and LiteSpeed Cache, keep
	 * handling the slides, so a slide can show empty for a moment as it
	 * arrives. The general skip-lazy class would avoid that, but WP Rocket
	 * then strips loading="lazy" and loads every slide at page load.
	 * Autoptimize skips any class with "notlazy" in it and leaves the slides
	 * to the browser. Slides after the first page get loading="lazy" when
	 * nothing set it, because these plugins switch off the one core adds.
	 *
	 * Leaves the processor on the gallery tag.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on the gallery tag,
	 *                                         with the bookmarks 'gallery' and 'images-end'.
	 * @param array                 $options   Resolved options.
	 * @return int Number of slides.
	 */
	private static function set_carousel_data( WP_HTML_Tag_Processor $processor, array $options ) {
		$processor->set_attribute( 'data-swig-carousel', '' );

		if ( $options['autoplay'] ) {
			$processor->set_attribute( 'data-swig-autoplay', (string) $options['autoplay'] );
		}

		if ( $options['loop'] ) {
			$processor->set_attribute( 'data-swig-loop', '' );
		}

		$processor->set_attribute( 'aria-roledescription', _x( 'carousel', 'screen reader role name', 'shivweb-image-gallery' ) );

		// A caption with text already names the figure. Without one the
		// carousel is a region, and every region on a page needs its own name.
		if ( ! self::has_caption_text( $processor ) && null === $processor->get_attribute( 'aria-label' ) ) {
			$number = ++self::$carousels;

			$processor->set_attribute( 'role', 'region' );
			$processor->set_attribute(
				'aria-label',
				1 === $number
					? __( 'Image carousel', 'shivweb-image-gallery' )
					/* translators: %1$s: Carousel number on the page. */
					: sprintf( __( 'Image carousel %1$s', 'shivweb-image-gallery' ), $number )
			);
		}

		// Count the slides first: each one says which of how many it is.
		$slides = 0;

		self::walk_slides(
			$processor,
			static function ( $slide ) use ( &$slides ) {
				$slides = max( $slides, $slide + 1 );
			}
		);

		// The stylesheet keeps room for the dots only where slides overflow.
		self::append_style( $processor, array( '--swig-n' => $slides ) );

		self::walk_slides(
			$processor,
			static function ( $slide, $tag ) use ( $processor, $slides, $options ) {
				if ( 'FIGURE' === $tag ) {
					$processor->set_attribute( 'aria-roledescription', _x( 'slide', 'screen reader role name', 'shivweb-image-gallery' ) );
					/* translators: 1: Slide number, 2: Total number of slides. */
					$processor->set_attribute( 'aria-label', sprintf( _x( '%1$s of %2$s', 'slide position', 'shivweb-image-gallery' ), $slide + 1, $slides ) );
					return;
				}

				$processor->add_class( 'a3-notlazy' );

				if ( 'IMG' === $tag && $slide >= $options['columns'] && null === $processor->get_attribute( 'loading' ) ) {
					$processor->set_attribute( 'loading', 'lazy' );
				}
			}
		);

		return $slides;
	}

	/**
	 * Calls $visit for every slide figure, and for every image and picture
	 * source inside a slide, with the slide's number and the tag name. Stops
	 * where the gallery's images end: at its own caption or its
	 * closing tag, never in markup after the gallery. Starts and ends on the
	 * bookmark 'gallery'.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor with the bookmark 'gallery'.
	 * @param callable              $visit     Called with ( int $slide, string $tag ).
	 */
	private static function walk_slides( WP_HTML_Tag_Processor $processor, callable $visit ) {
		$processor->seek( 'gallery' );

		$depth = 0;
		$slide = -1;

		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag    = $processor->get_tag();
			$closer = $processor->is_tag_closer();

			if ( 'FIGURE' === $tag && $closer ) {
				if ( 0 === $depth-- ) {
					break;
				}
			} elseif ( 'FIGURE' === $tag ) {
				if ( 1 === ++$depth && $processor->has_class( 'wp-block-image' ) ) {
					$visit( ++$slide, 'FIGURE' );
				}
			} elseif ( 'FIGCAPTION' === $tag && ! $closer && 0 === $depth ) {
				break;
			} elseif ( ( 'IMG' === $tag || 'SOURCE' === $tag ) && $depth > 0 && $slide > -1 ) {
				$visit( $slide, $tag );
			}
		}

		$processor->seek( 'gallery' );
	}

	/**
	 * Whether the gallery has its own caption with some text in it. Leaves
	 * the processor on the bookmark 'gallery'.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor with the bookmarks 'gallery' and 'images-end'.
	 * @return bool
	 */
	private static function has_caption_text( WP_HTML_Tag_Processor $processor ) {
		$text = false;

		if ( $processor->seek( 'images-end' ) && 'FIGCAPTION' === $processor->get_tag() && ! $processor->is_tag_closer() ) {
			while ( ! $text && $processor->next_token() ) {
				if ( 'FIGCAPTION' === $processor->get_token_name() && $processor->is_tag_closer() ) {
					break;
				}

				// A no-break space alone is no name either.
				$text = '#text' === $processor->get_token_name() && 0 !== preg_match( '/[^\s\x{00A0}]/u', $processor->get_modifiable_text() );
			}
		}

		$processor->seek( 'gallery' );

		return $text;
	}

	/**
	 * Markup that opens the carousel's scrolling strip.
	 *
	 * @return string
	 */
	private static function carousel_before() {
		return '<div class="swig-viewport"><div class="swig-track" tabindex="0" role="group" aria-label="' . esc_attr__( 'Slides', 'shivweb-image-gallery' ) . '">';
	}

	/**
	 * Markup that closes the strip, with the carousel's controls. They are
	 * printed hidden, so they never show without the carousel script, and
	 * the classes and attributes that style them are in the page HTML, which
	 * tools that remove unused CSS read. The script shows those that have
	 * something to do. The stylesheet gives the bar under the strip room
	 * only at sizes where the slides overflow, so nothing moves when the
	 * script shows or hides it.
	 *
	 * @param array $options Resolved options.
	 * @param int   $slides  Number of slides.
	 * @return string
	 */
	private static function carousel_after( array $options, $slides ) {
		$html = '</div>';

		if ( $options['arrows'] ) {
			// One chevron. The stylesheet turns it for Next.
			$icon = self::carousel_icon( 'M15 5l-7 7 7 7' );

			$html .= '<button type="button" class="swig-arrow swig-prev" aria-label="' . esc_attr__( 'Previous slides', 'shivweb-image-gallery' ) . '"' . ( $options['loop'] ? '' : ' aria-disabled="true"' ) . ' hidden>' . $icon . '</button>'
				. '<button type="button" class="swig-arrow swig-next" aria-label="' . esc_attr__( 'Next slides', 'shivweb-image-gallery' ) . '" hidden>' . $icon . '</button>';
		}

		$html .= '</div>';
		$bar   = '';

		if ( $options['autoplay'] ) {
			$stop = __( 'Stop automatic sliding', 'shivweb-image-gallery' );
			$bar .= '<button type="button" class="swig-autoplay" aria-label="' . esc_attr( $stop ) . '" data-swig-stop="' . esc_attr( $stop ) . '" data-swig-start="' . esc_attr__( 'Start automatic sliding', 'shivweb-image-gallery' ) . '" hidden>' . self::carousel_icon( 'M8 5v14M16 5v14' ) . '</button>';
		}

		if ( $options['dots'] ) {
			$dots  = '';
			$shown = min( $slides, self::CAROUSEL_DOTS );

			for ( $page = 1; $page <= $shown; $page++ ) {
				/* translators: %1$s: Page number in the carousel. */
				$dots .= '<button type="button" class="swig-dot" aria-label="' . esc_attr( sprintf( __( 'Go to page %1$s', 'shivweb-image-gallery' ), $page ) ) . '"' . ( 1 === $page ? ' aria-current="true"' : '' ) . '></button>';
			}

			if ( $slides > self::CAROUSEL_DOTS ) {
				/* translators: 1: Page number, 2: Total number of pages. */
				$dots .= '<span class="swig-count" data-swig-label="' . esc_attr( _x( '%1$s of %2$s', 'carousel page counter', 'shivweb-image-gallery' ) ) . '" hidden></span>';
			}

			$bar .= '<div class="swig-dot-list" hidden>' . $dots . '</div>';
		}

		if ( '' === $bar ) {
			return $html;
		}

		// Every screen size shows all slides at once: nothing to show.
		$fallback = self::default_columns( $options );
		$one_page = $slides <= min( $options['columns'], $options['tablet'] ? $options['tablet'] : $fallback['tablet'], $options['mobile'] ? $options['mobile'] : $fallback['mobile'] );

		return $html . '<div class="swig-dots"' . ( $one_page ? ' hidden' : '' ) . '>' . $bar . '</div>';
	}

	/**
	 * An icon for a carousel button, hidden from screen readers. Its own
	 * size keeps it small when an optimization plugin loads the stylesheet
	 * after the script has shown the buttons.
	 *
	 * @param string $path SVG path data.
	 * @return string
	 */
	private static function carousel_icon( $path ) {
		return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="' . $path . '"/></svg>';
	}

	/**
	 * CSS variables on the gallery. Tablet and mobile counts fall back to
	 * sensible numbers for masonry and carousel, which always need one.
	 *
	 * @param array $options Resolved options.
	 * @return array
	 */
	private static function gallery_variables( array $options ) {
		$fallback = self::default_columns( $options );
		$vars     = array(
			'--swig-cols'   => $options['columns'],
			'--swig-cols-t' => $options['tablet'] ? $options['tablet'] : $fallback['tablet'],
			'--swig-cols-m' => $options['mobile'] ? $options['mobile'] : $fallback['mobile'],
		);

		if ( 'justified' === $options['layout'] ) {
			$vars['--swig-row-h'] = $options['height'] . 'px';
			// The same as a plain number, for the starting height's maths.
			$vars['--swig-row-n'] = $options['height'];
		}

		if ( 'carousel' === $options['layout'] ) {
			$vars['--swig-slide-r'] = $options['ratio'];
		}

		return $vars;
	}

	/**
	 * Column counts for devices the editor left empty.
	 * Mirrors defaultColumns() in src/editor/utils.js, apart from a grid's
	 * tablet count, which a grid reads only once a tablet count is saved.
	 *
	 * @param array $options Resolved options.
	 * @return array
	 */
	public static function default_columns( array $options ) {
		if ( 'carousel' === $options['layout'] ) {
			return array(
				'tablet' => min( $options['columns'], 2 ),
				'mobile' => 1,
			);
		}

		return array(
			'tablet' => min( $options['columns'], 3 ),
			'mobile' => min( $options['columns'], 2 ),
		);
	}

	/**
	 * Writes each image's shape, read by read_gallery(), on its figure, so
	 * the browser can place it before it loads. For masonry the span says
	 * how many row units tall it is.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on the gallery tag.
	 * @param float[]               $shapes    Width / height per image figure, 0 when unknown.
	 */
	private static function add_image_shapes( WP_HTML_Tag_Processor $processor, array $shapes ) {
		foreach ( $shapes as $index => $ratio ) {
			// The processor looks at every pending change on each tag it
			// passes. Applying them every few images keeps the time linear
			// in the size of the gallery, not quadratic.
			if ( $index && 0 === $index % 32 ) {
				$processor->get_updated_html();
			}

			if ( ! $processor->next_tag(
				array(
					'tag_name'   => 'figure',
					'class_name' => 'wp-block-image',
				)
			) ) {
				return;
			}

			// An image of unknown shape gets a square space and shows whole.
			self::append_style(
				$processor,
				$ratio > 0
					? array(
						'--swig-r'    => sprintf( '%.4F', $ratio ),
						// Rows of a twentieth of the column width. The browser
						// rounds this plus the gap below to whole rows once.
						'--swig-span' => sprintf( '%.4F', max( 1, self::MASONRY_UNITS / $ratio ) ),
					)
					: array( '--swig-fit' => 'contain' )
			);
		}
	}

	/**
	 * Width divided by height of the file the img tag shows, from the
	 * attachment's metadata when the img names its attachment, else from
	 * the img's own width and height.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on an img tag.
	 * @return float 0 when unknown.
	 */
	private static function ratio( WP_HTML_Tag_Processor $processor ) {
		$id = 0;

		foreach ( $processor->class_list() as $class ) {
			if ( 0 === strpos( $class, 'wp-image-' ) ) {
				$id = Util::id( substr( $class, 9 ) );
				break;
			}
		}

		$size = $id ? Util::shown_size( $id, $processor->get_attribute( 'src' ) ) : null;

		if ( $size ) {
			return $size[0] / $size[1];
		}

		$width  = Util::size( $processor->get_attribute( 'width' ) );
		$height = Util::size( $processor->get_attribute( 'height' ) );

		return $width && $height ? $width / $height : 0;
	}

	/**
	 * The gap between rows, when the gallery sets one apart from the gap
	 * between columns. Core's own grid uses both in block themes, and core
	 * gives plugin layouts only the column gap, as a CSS variable. This
	 * resolves the row gap the same way core resolves the column gap: the
	 * block's own value, else the Gallery block's global style, and per
	 * device values. It prints next to core's variable, on the class core
	 * gave this gallery, so per device values can override the base one.
	 *
	 * Masonry measures its rows in parts of a column width, which a gap in
	 * percent cannot be divided by. The gallery is the size container, so
	 * there a percent of its width is written as cqi, the column gap too.
	 *
	 * A carousel has no rows. It needs only the zero below: its slide
	 * width subtracts the column gap from a length too.
	 *
	 * @param array                 $attrs     Gallery attributes.
	 * @param WP_HTML_Tag_Processor $processor Processor on the gallery tag.
	 * @param string                $layout    masonry, justified or carousel.
	 */
	private static function add_gaps( array $attrs, WP_HTML_Tag_Processor $processor, $layout ) {
		static $global = null;

		$masonry = 'masonry' === $layout;

		// Read from the whole tree: asked for a path that is not set,
		// wp_get_global_styles() returns the whole tree instead.
		if ( null === $global ) {
			$styles = wp_get_global_styles();
			$global = isset( $styles['blocks']['core/gallery'] ) && is_array( $styles['blocks']['core/gallery'] ) ? $styles['blocks']['core/gallery'] : array();
		}

		$class = '';

		foreach ( $processor->class_list() as $name ) {
			if ( preg_match( '/^wp-block-gallery-\d+$/', $name ) ) {
				$class = $name;
				break;
			}
		}

		if ( '' === $class ) {
			return;
		}

		$style = self::core_gaps( isset( $attrs['style'] ) && is_array( $attrs['style'] ) ? $attrs['style'] : array() );
		$own   = self::has_gap( $style );
		$rules = array();

		// Gallery global values apply only to a gallery with no gap of its own.
		$values = array( '' => $own ? $style['spacing']['blockGap'] : ( self::has_gap( $global ) ? $global['spacing']['blockGap'] : null ) );

		foreach ( self::media_queries() as $device => $query ) {
			$key = '@' . $device;

			if ( isset( $style[ $key ] ) && is_array( $style[ $key ] ) && self::has_gap( $style[ $key ] ) ) {
				$values[ $query ] = $style[ $key ]['spacing']['blockGap'];
			} elseif ( ! $own && isset( $global[ $key ] ) && is_array( $global[ $key ] ) && self::has_gap( $global[ $key ] ) ) {
				$values[ $query ] = $global[ $key ]['spacing']['blockGap'];
			}
		}

		// Masonry needs a percent in container units wherever it comes
		// from. A gallery with no gap of its own or from the Gallery style
		// gets the site's block gap from core.
		static $site_gap = false;

		// Classic themes without gap support print no site gap; core uses
		// 0.5em there.
		if ( false === $site_gap ) {
			$site     = wp_get_global_styles();
			$settings = wp_get_global_settings();
			$site_gap = isset( $settings['spacing']['blockGap'], $site['spacing']['blockGap'] ) ? $site['spacing']['blockGap'] : null;
		}

		if ( null === $values[''] ) {
			$values[''] = $site_gap;
		}

		$rows    = array();
		$columns = array();
		$percent = false;

		foreach ( $values as $query => $gap ) {
			$rows[ $query ] = self::row_value( $gap, $global, '' !== $query );
			// A gap with no column side gets the site's gap, as in core.
			$column = is_array( $gap ) ? ( isset( $gap['left'] ) ? $gap['left'] : ( is_array( $site_gap ) ? null : $site_gap ) ) : $gap;
			$css    = self::css_gap( $column );
			$raw    = is_string( $column ) ? trim( $column ) : '';

			// A site gap with a percent inside a function, such as
			// clamp(0.5rem, 2%, 2rem), passes no gap check but still
			// reaches masonry through core's variable.
			if ( $masonry && null === $css && '' !== $raw && $column === $site_gap && false !== strpos( $raw, '%' ) && preg_match( '%^[\w\s.\%(),+*/-]+$%', $raw ) ) {
				$css = $raw;
			}

			// Core passes a zero such as 0.0, or a site gap of 0, on as it
			// is, which masonry and justified rows cannot subtract from a
			// length.
			$zero = '0px' === $css && '0px' !== $raw && ( '0' !== $raw || $column === $site_gap );

			if ( $zero ) {
				$percent = true;
			}

			// Justified rows need a column gap of their own only for a zero.
			$columns[ $query ] = $masonry || $zero ? $css : null;
			$percent           = $percent || self::in_container_units( $rows[ $query ] ) !== $rows[ $query ] || self::in_container_units( $columns[ $query ] ) !== $columns[ $query ];
		}

		// A site gap that holds a percent inside a function, such as
		// clamp(0.5rem, 2%, 2rem), passes no gap check but still reaches
		// masonry through core's variable.
		// Rows left to core's default chain meet the site's percent there.
		$site_css = is_string( $site_gap ) ? self::css_gap( $site_gap ) : null;

		if ( null === $site_css && is_string( $site_gap ) && false !== strpos( $site_gap, '%' ) && preg_match( '%^[\w\s.\%(),+*/-]+$%', $site_gap ) ) {
			$site_css = $site_gap;
		}

		foreach ( $rows as $query => $row ) {
			if ( $masonry && self::DEFAULT_GAP === $row && null !== $site_css && ( self::in_container_units( $site_css ) !== $site_css || ( '0px' === $site_css && '0px' !== trim( (string) $site_gap ) ) ) ) {
				$rows[ $query ] = $site_css;
				$percent        = true;
			}
		}

		foreach ( $values as $query => $gap ) {
			$declarations = array();

			if ( null !== $rows[ $query ] && 'carousel' !== $layout ) {
				$declarations['--swig-row-gap'] = $masonry ? self::in_container_units( $rows[ $query ] ) : $rows[ $query ];
			}

			// Core's column variable keeps the percent. Once one value has
			// one, every device with a value gets the column gap here too.
			// A device whose column this cannot read goes back to core's
			// variable rather than take the base value.
			if ( $percent && null !== $columns[ $query ] ) {
				$declarations['--swig-col-gap'] = $masonry ? self::in_container_units( $columns[ $query ] ) : $columns[ $query ];
			} elseif ( $percent && '' !== $query && null !== $columns[''] ) {
				$declarations['--swig-col-gap'] = 'initial';
			}

			if ( ! $declarations ) {
				continue;
			}

			$rule = array(
				'selector'     => '.wp-block-gallery.' . $class,
				'declarations' => $declarations,
			);

			if ( '' !== $query ) {
				$rule['rules_group'] = $query;
			}

			$rules[] = $rule;
		}

		if ( $rules ) {
			wp_style_engine_get_stylesheet_from_css_rules( $rules, array( 'context' => 'block-supports' ) );
		}
	}

	/**
	 * The gallery's gaps as core reads them: a value core refuses, such as
	 * one with a bracket or one saved as a number, counts as not set. On the
	 * base value the Gallery style or the site's gap then applies, as in
	 * core. A refused device value becomes a gap with no sides, so the
	 * site's gap applies on that device, where core writes its gap chain.
	 *
	 * @param array $style Style attribute.
	 * @return array
	 */
	private static function core_gaps( array $style ) {
		$clean = static function ( $gap ) {
			$bad = static function ( $value ) {
				return is_string( $value ) ? (bool) preg_match( '%[\\\\(&=}]|/\*%', $value ) : null !== $value;
			};

			if ( is_array( $gap ) ) {
				return array_filter(
					$gap,
					static function ( $value ) use ( $bad ) {
						return ! $bad( $value );
					}
				);
			}

			return $bad( $gap ) ? null : $gap;
		};

		$keys = array( '' );

		foreach ( array_keys( self::media_queries() ) as $device ) {
			$keys[] = '@' . $device;
		}

		foreach ( $keys as $key ) {
			$part = '' === $key ? $style : ( isset( $style[ $key ] ) && is_array( $style[ $key ] ) ? $style[ $key ] : null );

			if ( ! is_array( $part ) || ! self::has_gap( $part ) ) {
				continue;
			}

			$gap = $clean( $part['spacing']['blockGap'] );

			if ( ( null === $gap || array() === $gap ) && '' !== $key && null !== $part['spacing']['blockGap'] ) {
				$part['spacing']['blockGap'] = array();
			} elseif ( null === $gap || array() === $gap ) {
				unset( $part['spacing']['blockGap'] );
			} else {
				$part['spacing']['blockGap'] = $gap;
			}

			if ( '' === $key ) {
				$style = array_merge( $style, array( 'spacing' => $part['spacing'] ) );
			} else {
				$style[ $key ] = $part;
			}
		}

		return $style;
	}

	/**
	 * Whether a style array holds a block gap.
	 *
	 * @param array $style Style attribute, or a part of it.
	 * @return bool
	 */
	private static function has_gap( array $style ) {
		return isset( $style['spacing'] ) && is_array( $style['spacing'] ) && array_key_exists( 'blockGap', $style['spacing'] );
	}

	/**
	 * The row part of a block gap, as CSS. A single base value sets rows and
	 * columns alike, so it needs no row gap of its own; a single per device
	 * value does, to override the base row gap on that device. A gap with
	 * only a column value leaves rows at the theme's gap, as core's layout
	 * does.
	 *
	 * @param mixed $gap     Block gap value.
	 * @param array $gallery The Gallery block's global styles.
	 * @param bool  $device  Whether the value is for one device.
	 * @return string|null CSS value, or null when the rows use the column gap.
	 */
	private static function row_value( $gap, array $gallery, $device = false ) {
		if ( ! is_array( $gap ) ) {
			return $device ? self::css_gap( $gap ) : null;
		}

		if ( ! isset( $gap['top'] ) ) {
			// The Gallery style's gap, else core's default chain, which ends
			// in the site's gap where the theme prints one. A null gap
			// counts as none, as core reads it with ??.
			$fallback = isset( $gallery['spacing']['blockGap'] ) ? $gallery['spacing']['blockGap'] : null;
			$fallback = is_array( $fallback ) ? ( isset( $fallback['top'] ) ? $fallback['top'] : ( isset( $fallback['left'] ) ? $fallback['left'] : null ) ) : $fallback;

			if ( ! is_string( $fallback ) || '' === trim( $fallback ) ) {
				return self::DEFAULT_GAP;
			}

			$gap = array( 'top' => $fallback );
		}

		return self::css_gap( $gap['top'] );
	}

	/**
	 * A percent as cqi, for masonry, whose gallery is the size container.
	 *
	 * @param string|null $value CSS value.
	 * @return string|null
	 */
	private static function in_container_units( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}

		// A spacing preset whose size holds a percent, such as
		// clamp(1rem, 4%, 3rem), is written out with cqi in its place.
		if ( preg_match( '/^var\(--wp--preset--spacing--([a-z0-9-]+)\)$/', $value, $match ) ) {
			$size = self::spacing_size( $match[1] );

			return null !== $size && false !== strpos( $size, '%' ) ? preg_replace( '/(\d*\.?\d+)%/', '$1cqi', $size ) : $value;
		}

		return false !== strpos( $value, '%' ) ? preg_replace( '/(\d*\.?\d+)%/', '$1cqi', $value ) : $value;
	}

	/**
	 * The size of a spacing preset, by the slug in its CSS variable name.
	 * Read from the whole settings tree: wp_get_global_settings() returns
	 * the whole tree for a path that is not set.
	 *
	 * @param string $slug Preset slug, as in its CSS variable.
	 * @return string|null Its size, or null when unknown or not plain CSS.
	 */
	private static function spacing_size( $slug ) {
		static $sizes = null;

		if ( null === $sizes ) {
			$sizes    = array();
			$settings = wp_get_global_settings();
			$origins  = isset( $settings['spacing']['spacingSizes'] ) && is_array( $settings['spacing']['spacingSizes'] ) ? $settings['spacing']['spacingSizes'] : array();

			// Default, theme and custom sizes, later ones winning.
			foreach ( $origins as $presets ) {
				foreach ( is_array( $presets ) ? $presets : array() as $preset ) {
					if ( is_array( $preset ) && isset( $preset['slug'], $preset['size'] ) && is_string( $preset['size'] ) && preg_match( '%^[\w\s.\%(),+*/-]+$%', $preset['size'] ) ) {
						$sizes[ _wp_to_kebab_case( (string) $preset['slug'] ) ] = $preset['size'];
					}
				}
			}
		}

		return isset( $sizes[ $slug ] ) ? $sizes[ $slug ] : null;
	}

	/**
	 * One gap value as CSS: a length, a zero, or a spacing preset, which
	 * becomes its variable. Anything else, such as a theme.json reference
	 * or a keyword, is no gap at all, as in core, because masonry divides
	 * by it.
	 *
	 * @param mixed $value Gap value.
	 * @return string|null CSS value, or null when it is not usable.
	 */
	private static function css_gap( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		// The site's own gap can already be a preset variable.
		if ( preg_match( '/^var\(--wp--preset--spacing--([a-z0-9-]+)\)$/', $value, $match ) ) {
			$slug = $match[1];
		} elseif ( preg_match( '/^var:preset\|spacing\|([a-zA-Z0-9_.-]+)$/', $value, $match ) ) {
			$slug = _wp_to_kebab_case( $match[1] );
		}

		if ( isset( $slug ) ) {
			// A preset of size 0 reaches the page as a 0 without a unit.
			$size = self::spacing_size( $slug );

			return null !== $size && preg_match( '/^0*\.?0+$/', trim( $size ) ) ? '0px' : 'var(--wp--preset--spacing--' . $slug . ')';
		}

		if ( preg_match( '/^0*\.?0+$/', $value ) ) {
			return '0px';
		}

		// Container units would mean the gallery in masonry only, so they
		// count as unknown, as in a grid.
		return preg_match( '/^\d*\.?\d+(px|em|rem|%|ex|ch|vw|vh|vi|vb|vmin|vmax|[sld]v[whib]|pt|pc|cm|mm|in)$/i', $value ) ? $value : null;
	}

	/**
	 * Applies an image's focal point when its gallery crops it.
	 *
	 * @param string         $content  Rendered image HTML.
	 * @param array          $block    Parsed block.
	 * @param \WP_Block|null $instance Block instance, whose context says whether its gallery crops.
	 * @return string
	 */
	public static function render_focal_point( $content, $block, $instance = null ) {
		// Only an image its gallery crops shows a part of itself, so a focus
		// kept from before the image left its gallery, or from before the
		// gallery stopped cropping, does nothing. The editor offers the
		// picker in a cropped grid or carousel. Masonry and justified rows
		// show each image in its own shape, where the focus changes nothing.
		if ( ! $instance instanceof \WP_Block || empty( $instance->context['imageCrop'] ) ) {
			return $content;
		}

		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		// The focal point is core's own field. Core prints it itself on an
		// image it scales to a shape, so only a gallery's crop needs it here.
		$focal = empty( $attrs['scale'] ) && isset( $attrs['focalPoint'] ) ? $attrs['focalPoint'] : null;

		if ( ! is_array( $focal ) || ! isset( $focal['x'], $focal['y'] ) || ! is_numeric( $focal['x'] ) || ! is_numeric( $focal['y'] ) ) {
			return $content;
		}

		$x = max( 0, min( 100, (float) $focal['x'] * 100 ) );
		$y = max( 0, min( 100, (float) $focal['y'] * 100 ) );

		if ( abs( $x - 50 ) < 0.5 && abs( $y - 50 ) < 0.5 ) {
			return $content;
		}

		// %F ignores the server locale, which could otherwise print a comma.
		$x = sprintf( '%.1F', $x );
		$y = sprintf( '%.1F', $y );

		$processor = new WP_HTML_Tag_Processor( $content );

		if ( $processor->next_tag( 'img' ) ) {
			self::append_style( $processor, array( 'object-position' => "{$x}% {$y}%" ) );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Adds declarations to an element's style attribute.
	 *
	 * @param WP_HTML_Tag_Processor $processor    Processor on the element.
	 * @param array                 $declarations Property and value pairs.
	 */
	private static function append_style( WP_HTML_Tag_Processor $processor, array $declarations ) {
		$css = '';

		foreach ( $declarations as $property => $value ) {
			$css .= $property . ':' . $value . ';';
		}

		$existing = $processor->get_attribute( 'style' );
		$existing = is_string( $existing ) ? rtrim( trim( $existing ), ';' ) : '';

		$processor->set_attribute( 'style', ( '' === $existing ? '' : $existing . ';' ) . $css );
	}
}
