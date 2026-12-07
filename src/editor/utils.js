/**
 * Helpers shared by the editor panels and the preview.
 *
 * The option logic mirrors includes/class-layouts.php, so the editor shows
 * what the site will render. One known gap, from hand edits or imports: a
 * grid's tablet column variable, which a grid never reads without a tablet
 * count.
 */

import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';

export const GALLERY_DEFAULTS = window.swigEditor?.gallery || {};

const LAYOUTS = [ 'masonry', 'justified', 'carousel' ];

/**
 * Attributes of the Gallery block that holds an image, or null.
 *
 * @param {string} clientId Image block client ID.
 * @param {string} name     Block name.
 * @return {Object|null} Gallery attributes.
 */
export function useParentGallery( clientId, name ) {
	return useSelect(
		( select ) => {
			if ( name !== 'core/image' ) {
				return null;
			}

			const { getBlockParents, getBlockName, getBlockAttributes } =
				select( blockEditorStore );
			const parent = getBlockParents( clientId, true ).find(
				( id ) => getBlockName( id ) === 'core/gallery'
			);

			return parent ? getBlockAttributes( parent ) : null;
		},
		[ clientId, name ]
	);
}

const QUIET_AREAS = [ 'header', 'footer' ];

/**
 * Whether a block sits in a header, footer or widget area, where images
 * are left alone until someone chooses the lightbox. Mirrors
 * Lightbox::is_header_or_footer() and the widget area hooks.
 *
 * @param {string} clientId Block client ID.
 * @return {boolean} True inside a header, footer or widget area.
 */
export function useQuietArea( clientId ) {
	return useSelect(
		( select ) => {
			// The widgets screen and the Customizer edit widget areas only.
			if ( window.wp?.editWidgets || window.wp?.customizeWidgets ) {
				return true;
			}

			const { getBlockParents, getBlockName, getBlockAttributes } =
				select( blockEditorStore );
			const part = getBlockParents( clientId, true ).find(
				( id ) => getBlockName( id ) === 'core/template-part'
			);

			if ( part ) {
				const { area, slug, theme } = getBlockAttributes( part );

				if ( area ) {
					return QUIET_AREAS.includes( area );
				}

				if ( ! slug ) {
					return false;
				}

				// The area of a theme part or a part made in the Site Editor.
				const core = select( coreStore );
				const stylesheet = theme || core.getCurrentTheme()?.stylesheet;
				const record = core.getEditedEntityRecord(
					'postType',
					'wp_template_part',
					`${ stylesheet }//${ slug }`
				);

				return QUIET_AREAS.includes( record?.area );
			}

			// Editing a header or footer on its own in the Site Editor.
			const editor = select( 'core/editor' );

			return (
				editor?.getCurrentPostType?.() === 'wp_template_part' &&
				QUIET_AREAS.includes( editor.getEditedPostAttribute( 'area' ) )
			);
		},
		[ clientId ]
	);
}

/**
 * Host and path of an address, read the way a browser reads a link.
 * Mirrors Lightbox::host_and_path() closely enough for the panel.
 *
 * @param {string} url Address.
 * @return {string[]} Host and decoded path, both empty when not plain.
 */
export function hostAndPath( url ) {
	// Read the address as the server does: spaces at the ends and tabs and
	// line breaks inside dropped.
	const address = String( url )
		.replace( /[\t\n\r]/g, '' )
		.trim();

	// Not plain, as on the server: a scheme with no host after it. Also not
	// plain here: a . or .. segment in the path, which a browser resolves
	// and the server's wp_parse_url() keeps, so the two never agree on it.
	if (
		/^[a-z][a-z\d+.-]*:(?!\/\/[^/\\])/i.test( address ) ||
		/(^|[\/\\])(\.|%2e){1,2}([\/\\]|$)/i.test(
			address.split( /[?#]/ )[ 0 ]
		)
	) {
		return [ '', '' ];
	}

	try {
		const parsed = new URL( address, window.location.href );

		// A backslash or a user name makes an address not plain, as on the server.
		if ( address.includes( '\\' ) || parsed.username || parsed.password ) {
			return [ '', '' ];
		}

		return [ parsed.hostname, decodeURIComponent( parsed.pathname ) ];
	} catch {
		return [ '', '' ];
	}
}

/**
 * Size and file addresses of a media library image, from its REST data.
 * Mirrors Lightbox::own_file_urls(): today's files are the image's own,
 * and the files from before an edit in the media library count only as
 * proof that an image shows its own file, never for a saved link.
 *
 * @param {Object|undefined} media Attachment record, view context.
 * @param {Object|undefined} full  Attachment record, edit context, if read.
 * @return {{width: number, height: number, files: string[], oldFiles: string[]}|null} Data, or null while unknown.
 */
export function mediaData( media, full ) {
	if ( ! media?.source_url ) {
		return null;
	}

	// Only an image counts as a media library image, as on the server.
	if ( media.media_type && media.media_type !== 'image' ) {
		return { width: 0, height: 0, files: [], oldFiles: [] };
	}

	const details = media.media_details || {};
	const folder = media.source_url.replace( /[^/]*$/, '' );
	const files = [
		media.source_url,
		...Object.values( details.sizes || {} ).map(
			( size ) => size.source_url
		),
	];

	if ( details.original_image ) {
		files.push( folder + details.original_image );
	}

	return {
		width: details.width > 0 ? details.width : 0,
		height: details.height > 0 ? details.height : 0,
		files,
		// Files from before an edit in the media library, from the server.
		oldFiles: Array.isArray( full?.swig_backup_files )
			? full.swig_backup_files
			: [],
	};
}

const NO_MEDIA = {};

/**
 * Size and file addresses of a media library image, as the server reads
 * them from the attachment, including the files from before an edit in
 * the media library when the image shows one of those.
 *
 * @param {number|undefined} id  Attachment ID.
 * @param {string|undefined} url Address the image shows.
 * @return {{width: number, height: number, files: string[], oldFiles: string[]}|null} Data, or null while unknown.
 */
export function useMediaFile( id, url ) {
	const { media, full } = useSelect(
		( select ) => {
			if ( ! id ) {
				return NO_MEDIA;
			}

			const store = select( coreStore );

			// Same query as the Image block, so the data is already loaded.
			const view = store.getEntityRecord( 'postType', 'attachment', id, {
				context: 'view',
			} );
			const shown = url ? hostAndPath( url )[ 1 ] : '';

			// The files from before an edit are only for people who can edit
			// the image, so ask for them only when the image shows none of
			// today's files. That costs one request in that rare case. For
			// someone who may not edit the image the answer is empty, and
			// such an image reads as not from the media library: the old
			// file names stay private.
			const old =
				shown &&
				view?.source_url &&
				! mediaData( view ).files.some(
					( file ) => hostAndPath( file )[ 1 ] === shown
				);

			return {
				media: view,
				full: old
					? store.getEntityRecord( 'postType', 'attachment', id )
					: undefined,
			};
		},
		[ id, url ]
	);

	return useMemo( () => mediaData( media, full ), [ media, full ] );
}

/**
 * The last attachment record seen for each image, by ID, for the rest of
 * the editing session. Core's gallery request changes whenever an image is
 * added, removed or moved, and while the new one loads the store has no
 * records, so every image would lose its shape and the gallery would jump.
 */
const lastMedia = new Map();

/**
 * An image's attachment record, from the request the Gallery block around
 * it already makes for all its images, so the preview adds no request of
 * its own while that request works. While it reloads, the last record
 * seen for the image.
 *
 * @param {(store: Object) => Object} select   The useSelect() select function.
 * @param {string}                    clientId Image block client ID.
 * @param {number}                    id       Attachment ID.
 * @return {Object|null} Attachment record, or null while unknown.
 */
export function galleryMedia( select, clientId, id ) {
	const record = galleryRecord( select, clientId, id );

	if ( record ) {
		lastMedia.set( id, record );
		return record;
	}

	return lastMedia.get( id ) || null;
}

/**
 * An image's record from core's gallery request. It must be exactly the
 * query of core's Gallery block (useGetMedia()), because that is how the
 * store finds the records again.
 *
 * @param {(store: Object) => Object} select   The useSelect() select function.
 * @param {string}                    clientId Image block client ID.
 * @param {number}                    id       Attachment ID.
 * @return {Object|null} Attachment record, or null while unknown.
 */
function galleryRecord( select, clientId, id ) {
	const { getBlockParents, getBlockName, getBlock } =
		select( blockEditorStore );
	const parent = getBlockParents( clientId, true ).find(
		( block ) => getBlockName( block ) === 'core/gallery'
	);
	const ids = ( getBlock( parent )?.innerBlocks || [] )
		.map( ( block ) => block.attributes.id )
		.filter( ( value ) => value !== undefined );

	if ( ! ids.length ) {
		return null;
	}

	const store = select( coreStore );
	const query = {
		include: ids.join( ',' ),
		per_page: -1,
		orderby: 'include',
	};
	const found = store
		.getEntityRecords( 'postType', 'attachment', query )
		?.find( ( record ) => record.id === id );

	if ( found ) {
		return found;
	}

	// Core's request reads the edit context, which leaves out every image
	// the user may not edit, such as an Author's view of an editor's
	// uploads. Then ask once more for the whole gallery, in the view
	// context, still one request per gallery.
	if (
		! store.hasFinishedResolution( 'getEntityRecords', [
			'postType',
			'attachment',
			query,
		] )
	) {
		return null;
	}

	return (
		store
			.getEntityRecords( 'postType', 'attachment', {
				...query,
				context: 'view',
			} )
			?.find( ( record ) => record.id === id ) || null
	);
}

/**
 * The device the editor is previewing: Desktop, Tablet or Mobile. Uses
 * the public core/editor store, which the post and site editors share.
 *
 * @return {string} Device type.
 */
export function useDeviceType() {
	return useSelect( ( select ) => {
		const editor = select( 'core/editor' );

		return editor?.getDeviceType?.() || 'Desktop';
	}, [] );
}

/**
 * Choices and limits of the gallery settings, from Settings::schema().
 */
const SCHEMA = window.swigEditor?.schema || {};

/**
 * Most columns a gallery can have, as on the server and in core.
 */
const MAX_COLUMNS = 8;

/**
 * A whole number within limits, as the server's integer casts give it.
 *
 * @param {unknown} value Saved value.
 * @param {number}  min   Lowest value.
 * @param {number}  max   Highest value.
 * @return {number|undefined} The number, or undefined for no number.
 */
function wholeNumber( value, min, max ) {
	return typeof value === 'number' && Number.isFinite( value )
		? Math.max( min, Math.min( max, Math.trunc( value ) ) )
		: undefined;
}

/**
 * A saved choice the server knows, or undefined.
 *
 * @param {unknown} value   Saved value.
 * @param {string}  setting Name of the setting in the schema.
 * @return {string|undefined} The choice.
 */
function knownChoice( value, setting ) {
	return SCHEMA[ setting ]?.choices?.includes( value ) ? value : undefined;
}

/**
 * Gallery attributes as the server reads them. A pattern, an import or a
 * hand edit can save any value, so numbers are made whole and kept within
 * their limits, and choices the server does not know are dropped, the way
 * Layouts::options() does it. A tablet count of 1 with no phone count
 * gives phones 1 too.
 *
 * @param {Object} attributes Gallery attributes.
 * @return {Object} Attributes the preview can trust.
 */
function serverAttributes( attributes ) {
	const height = SCHEMA.justified_row_height || {};
	const tablet = wholeNumber( attributes.swigColumnsTablet, 1, MAX_COLUMNS );

	return {
		...attributes,
		columns: wholeNumber( attributes.columns, 1, MAX_COLUMNS ),
		swigColumnsTablet: tablet,
		// With no phone count, phones never get more columns than tablets.
		// Every phone default is
		// 2 at most, so only a tablet count of 1 changes it. Mirrors
		// Layouts::phone_columns().
		swigColumnsMobile:
			wholeNumber( attributes.swigColumnsMobile, 1, MAX_COLUMNS ) ??
			( tablet === 1 ? 1 : undefined ),
		swigRowHeight: wholeNumber(
			attributes.swigRowHeight,
			height.min ?? 80,
			height.max ?? 600
		),
		swigHover: knownChoice( attributes.swigHover, 'hover_effect' ),
		swigCaption: knownChoice( attributes.swigCaption, 'caption_style' ),
		swigCaptionDisplay: knownChoice(
			attributes.swigCaptionDisplay,
			'caption_visibility'
		),
	};
}

/**
 * Slide shape for the carousel. Mirrors Layouts::slide_ratio().
 *
 * @param {string|undefined} value Core aspectRatio attribute.
 * @return {string} CSS aspect-ratio value.
 */
function slideRatio( value ) {
	const ratio = String( value || '' ).trim();

	if ( ! /^\d+(\.\d+)?(\s*\/\s*\d+(\.\d+)?)?$/.test( ratio ) ) {
		return '4/3';
	}

	// A zero gives the slide no shape at all, and a shape far from any
	// photo's makes slides millions of pixels tall or a pixel thin.
	const [ width, height = 1 ] = ratio
		.split( '/' )
		.map( ( part ) => parseFloat( part ) );
	const shape = height > 0 ? width / height : 0;

	return shape >= 0.1 && shape <= 10 ? ratio : '4/3';
}

/**
 * The gallery options the server will use, with the same fallbacks.
 * Mirrors Layouts::options(): with no column count saved, as many columns
 * as images, up to 3, as core does.
 *
 * @param {Object} attributes Gallery attributes.
 * @param {number} count      Number of images, 0 when unknown.
 * @return {Object} Resolved options.
 */
export function galleryOptions( attributes, count = 0 ) {
	const layout = LAYOUTS.includes( attributes.swigLayout )
		? attributes.swigLayout
		: 'grid';

	attributes = serverAttributes( attributes );

	let caption = attributes.swigCaption || GALLERY_DEFAULTS.caption_style;

	if ( layout !== 'grid' && caption === 'below' ) {
		caption = 'overlay';
	}

	return {
		layout,
		columns: attributes.columns || ( count > 0 ? Math.min( 3, count ) : 3 ),
		tablet: attributes.swigColumnsTablet || 0,
		mobile: attributes.swigColumnsMobile || 0,
		height:
			attributes.swigRowHeight || GALLERY_DEFAULTS.justified_row_height,
		hover: attributes.swigHover || GALLERY_DEFAULTS.hover_effect,
		caption,
		display:
			attributes.swigCaptionDisplay ||
			GALLERY_DEFAULTS.caption_visibility,
		ratio: slideRatio( attributes.aspectRatio ),
	};
}

/**
 * Column counts used when the editor leaves a device empty. Masonry and
 * carousel fall back to fixed numbers, mirroring Layouts::default_columns().
 * Grid keeps core's own behaviour.
 *
 * @param {Object} options Resolved gallery options.
 * @return {{tablet: number, mobile: number}} Default counts.
 */
export function defaultColumns( options ) {
	if ( options.layout === 'carousel' ) {
		return { tablet: Math.min( options.columns, 2 ), mobile: 1 };
	}

	// Phones never get more columns than tablets.
	const tablet = options.tablet || Infinity;

	if ( options.layout === 'masonry' ) {
		return {
			tablet: Math.min( options.columns, 3 ),
			mobile: Math.min( options.columns, 2, tablet ),
		};
	}

	// Core shows a 1 column grid as 1 column on phones too.
	return {
		tablet: options.columns,
		mobile: Math.min( options.columns, 2, tablet ),
	};
}

/**
 * Classes the server adds to the gallery. Mirrors Layouts::render_gallery().
 *
 * @param {Object} options Resolved options.
 * @return {string[]} Class names, empty for the core look.
 */
export function galleryClasses( options ) {
	const classes = [
		options.layout !== 'grid' && `swig-${ options.layout }`,
		options.caption !== 'overlay' && `swig-caption-${ options.caption }`,
		options.display !== 'always' &&
			options.caption !== 'below' &&
			`swig-caption-${ options.display }`,
		options.hover !== 'none' && `swig-hover-${ options.hover }`,
		options.tablet && 'swig-has-tablet',
		options.mobile && 'swig-has-mobile',
	].filter( Boolean );

	return classes.length ? [ 'swig-gallery', ...classes ] : [];
}

/**
 * Core's default gap for the Gallery block.
 */
const DEFAULT_GAP =
	'var( --wp--style--gallery-gap-default, var( --gallery-block--gutter-size, var( --wp--style--block-gap, 0.5em ) ) )';

/**
 * One gap value as CSS: a length, a zero, or a spacing preset, which
 * becomes its variable. Anything else is no gap. Mirrors
 * Layouts::css_gap().
 *
 * @param {string|Object|undefined} value Gap value.
 * @return {string} CSS value, or '' when it is not usable.
 */
function cssGap( value ) {
	const gap = typeof value === 'string' ? value.trim() : '';
	const preset = gap.match( /^var:preset\|spacing\|([a-zA-Z0-9_.-]+)$/ );

	if ( preset ) {
		// The words core's _wp_to_kebab_case() finds in a slug.
		const words =
			preset[ 1 ].match(
				/[A-Z]?[a-z]+(?=[^a-zA-Z0-9]|[A-Z]|$)|[A-Z]+(?=[^a-zA-Z0-9]|[A-Z][a-z]|$)|[A-Z]?[a-z]+|[A-Z]+|\d*(?:1ST|2ND|3RD|(?![123])\dTH)(?=\b|[a-z_])|\d*(?:1st|2nd|3rd|(?![123])\dth)(?=\b|[A-Z_])|\d+/g
			) || [];

		return `var(--wp--preset--spacing--${ words
			.join( '-' )
			.toLowerCase() })`;
	}

	if ( /^0*\.?0+$/.test( gap ) ) {
		return '0px';
	}

	return /^\d*\.?\d+(px|em|rem|%|ex|ch|vw|vh|vi|vb|vmin|vmax|[sld]v[whib]|pt|pc|cm|mm|in)$/i.test(
		gap
	)
		? gap
		: '';
}

/**
 * The row part of a block gap as CSS, or '' when the rows use the column
 * gap. Mirrors Layouts::row_value(), except that the editor cannot read
 * the Gallery block's global style, so a theme's own gallery row gap
 * shows on the site only.
 *
 * @param {string|Object|undefined} gap    Block gap value.
 * @param {boolean}                 device Whether the value is for one device.
 * @return {string} CSS value.
 */
function rowValue( gap, device ) {
	if ( ! gap || typeof gap !== 'object' ) {
		return device ? cssGap( gap ) : '';
	}

	if ( gap.top === undefined || gap.top === null ) {
		return DEFAULT_GAP;
	}

	return cssGap( gap.top );
}

/**
 * Media queries for tablets and phones, as core builds them from the
 * theme's viewport sizes. Mirrors Layouts::media_queries().
 *
 * @param {Object|undefined} viewport Viewport settings.
 * @return {Object} Query per device key, '@tablet' and '@mobile'.
 */
function deviceQueries( viewport ) {
	const size = ( value, fallback ) =>
		typeof value === 'string' &&
		/^\d+(\.\d+)?(px|em|rem)$/.test( value.trim() )
			? value.trim()
			: fallback;
	const mobile = size( viewport?.mobile, '480px' );
	const tablet = size( viewport?.tablet, '782px' );

	return {
		'@tablet': `@media (${ mobile } < width <= ${ tablet })`,
		'@mobile': `@media (width <= ${ mobile })`,
	};
}

/**
 * CSS for a gallery's row gap, when it sets one apart from its column
 * gap: the block's own value and its per device values. Mirrors
 * Layouts::add_gaps(). In masonry a gap in percent is written in
 * container units; in the editor the gallery itself is the grid and its
 * own column gap in percent works, so only the rows need it.
 *
 * @param {string}           selector   Selector of the gallery.
 * @param {Object}           attributes Gallery attributes.
 * @param {Object|undefined} viewport   Viewport settings.
 * @param {boolean}          masonry    Whether the gallery is masonry.
 * @return {string} CSS, or ''.
 */
export function rowGapCSS( selector, attributes, viewport, masonry ) {
	const style = attributes.style || {};
	const has = ( part ) =>
		!! part?.spacing &&
		Object.prototype.hasOwnProperty.call( part.spacing, 'blockGap' );
	const percent = /^(\d*\.?\d+)%$/;
	const rule = ( gap, device ) => {
		let value = rowValue( gap, device );

		if ( masonry && ! value && percent.test( cssGap( gap ) ) ) {
			value = cssGap( gap );
		}

		if ( masonry ) {
			value = value.replace( percent, '$1cqi' );
		}

		return value ? `${ selector }{--swig-row-gap:${ value }}` : '';
	};

	let css = has( style ) ? rule( style.spacing.blockGap, false ) : '';

	Object.entries( deviceQueries( viewport ) ).forEach( ( [ key, query ] ) => {
		const device = has( style[ key ] )
			? rule( style[ key ].spacing.blockGap, true )
			: '';

		css += device ? `${ query }{${ device }}` : '';
	} );

	return css;
}
