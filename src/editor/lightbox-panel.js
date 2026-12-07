/**
 * Lightbox panel for the core Image and Gallery blocks.
 *
 * Uses the swigLightbox attribute. When a block has no value of its own,
 * the panel shows what the server will do, in the same order as
 * Lightbox::decide(), and says why when the answer is Off.
 */

import {
	InspectorControls,
	store as blockEditorStore,
	useSettings,
} from '@wordpress/block-editor';
import { Button, PanelBody, ToggleControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { panelIcon } from './panel-icon';
import {
	hostAndPath,
	useMediaFile,
	useParentGallery,
	useQuietArea,
} from './utils';

const ATTRIBUTE = 'swigLightbox';
const SITEWIDE = Boolean( window.swigEditor?.sitewide );
const MIN_SIZE = Math.max( 0, Number( window.swigEditor?.minSize ) || 0 );
export const OPT_OUT = /(^|\s)(no-lightbox|nolightbox|swig-no-lightbox)(\s|$)/i;

function hasOwnChoice( attributes ) {
	return typeof attributes[ ATTRIBUTE ] === 'boolean';
}

/**
 * Whether the Additional CSS class(es) field opts the block out.
 *
 * @param {Object} attributes Block attributes.
 * @return {boolean} True with no-lightbox, nolightbox or swig-no-lightbox.
 */
export function hasOptOutClass( attributes ) {
	return (
		typeof attributes.className === 'string' &&
		OPT_OUT.test( attributes.className )
	);
}

/**
 * Whether the full size file is too small for the lightbox.
 * Mirrors Lightbox::is_too_small().
 *
 * @param {Object|null} size Data from useMediaFile(), if known.
 * @return {boolean} True when the shorter side is under the limit.
 */
function isSmall( size ) {
	return (
		MIN_SIZE > 0 &&
		size?.width > 0 &&
		size?.height > 0 &&
		Math.min( size.width, size.height ) < MIN_SIZE
	);
}

/**
 * Whether the image shows one of its media library files. Imported content
 * can carry the ID of another attachment. Mirrors Lightbox::library_id(),
 * which also accepts files from before the image was edited.
 *
 * @param {Object}      attributes Image attributes.
 * @param {Object|null} media      Data from useMediaFile().
 * @return {boolean} True while unknown.
 */
function showsOwnFile( attributes, media ) {
	if ( ! media || ! attributes.url ) {
		return true;
	}

	const path = hostAndPath( attributes.url )[ 1 ];

	return [ ...media.files, ...media.oldFiles ].some(
		( file ) => hostAndPath( file )[ 1 ] === path
	);
}

/**
 * Whether the image's saved link opens something other than its own file.
 * Such a link stays a plain link. Mirrors Lightbox::links_to_own_file(),
 * which counts today's files only, not those from before an edit.
 *
 * @param {Object}      attributes Image attributes.
 * @param {Object|null} media      Data from useMediaFile().
 * @return {boolean} True for a link to a page or to another address.
 */
function linksElsewhere( attributes, media ) {
	if ( ! attributes.href || ( attributes.id && ! media ) ) {
		return false;
	}

	// An ID that does not match the shown file counts as no ID on the
	// server: the image is then one from a web address.
	const isLibrary =
		Boolean( attributes.id ) && showsOwnFile( attributes, media );

	// The server first takes a link that is letter for letter the file's own
	// address, with a host and no backslash, before it reads the address.
	const fileUrl = isLibrary ? media.files[ 0 ] : attributes.url;

	if (
		attributes.href === fileUrl &&
		/^[a-z][a-z\d+.-]*:\/\/[^/\\@]/i.test( attributes.href ) &&
		! attributes.href.includes( '\\' )
	) {
		return false;
	}

	const link = hostAndPath( attributes.href );

	// A link that is not a plain address never opens the image's own file.
	if ( ! link[ 1 ] ) {
		return true;
	}

	const [ host, path ] = link;
	const files = isLibrary ? media.files : [ attributes.url ];

	return ! files.some( ( file ) => {
		const [ fileHost, filePath ] = hostAndPath( file );

		return (
			filePath === path &&
			( host === fileHost ||
				( isLibrary && host === window.location.hostname ) )
		);
	} );
}

/**
 * Whether an image's link leaves room for the lightbox. A custom link or an
 * attachment page link is the editor's choice and always wins.
 *
 * Any other saved value, also an empty one, is a link setting the server
 * does not know, and it leaves such an image alone.
 *
 * @param {string|undefined} destination Image linkDestination.
 * @return {boolean} True when the lightbox can open.
 */
function linkAllowsLightbox( destination ) {
	return (
		destination === undefined ||
		destination === 'none' ||
		destination === 'media'
	);
}

/**
 * What the server will do with an image. Mirrors Lightbox::decide() and the
 * checks in Lightbox::render_image().
 *
 * @param {Object}      attributes      Image attributes.
 * @param {Object}      context         Where the image sits.
 * @param {Object|null} context.gallery Parent gallery attributes.
 * @param {boolean}     context.quiet   In a header, footer or widget area.
 * @param {Object|null} context.size    Size and files, from useMediaFile().
 * @return {Object} Toggle state and the reason for it.
 */
function imageState( attributes, { gallery, quiet, size } ) {
	// A custom link to the image's own file counts as a media file link, as
	// on the server. Images converted from the classic editor have these.
	// A custom link setting with no link saved, as core leaves it after
	// Replace, stays a custom link setting on the server.
	const ownCustomLink =
		attributes.linkDestination === 'custom' &&
		Boolean( attributes.href ) &&
		attributes.id &&
		size &&
		showsOwnFile( attributes, size ) &&
		! linksElsewhere( attributes, size );

	if (
		( ! ownCustomLink &&
			! linkAllowsLightbox( attributes.linkDestination ) ) ||
		linksElsewhere( attributes, size )
	) {
		// A link setting the server does not know, with no link saved.
		return {
			checked: false,
			blocked: true,
			source: attributes.href ? 'link' : 'linkSetting',
		};
	}

	// The class always wins, so the switch cannot change anything.
	if ( hasOptOutClass( attributes ) ) {
		return { checked: false, blocked: true, source: 'optOut' };
	}

	// An image stored inside the page has no file the lightbox could open.
	if ( /^(data|blob):/i.test( attributes.url || '' ) ) {
		return { checked: false, blocked: true, source: 'inline' };
	}

	// The server links only to web addresses, or to the media library file.
	if (
		/^(?!https?:)[a-z][a-z\d+.-]*:/i.test( attributes.url || '' ) &&
		! ( attributes.id && size && showsOwnFile( attributes, size ) )
	) {
		return { checked: false, blocked: true, source: 'address' };
	}

	if ( gallery && hasOptOutClass( gallery ) ) {
		return { checked: false, blocked: true, source: 'galleryOptOut' };
	}

	if ( hasOwnChoice( attributes ) ) {
		return { checked: attributes[ ATTRIBUTE ], source: 'own' };
	}

	// The gallery's choice beats Enlarge on click off on the image.
	if ( gallery && hasOwnChoice( gallery ) ) {
		return { checked: gallery[ ATTRIBUTE ], source: 'gallery' };
	}

	// Enlarge on click switched off for this image counts as an opt out.
	if ( attributes.lightbox?.enabled === false ) {
		return { checked: false, source: 'enlargeOff' };
	}

	const destination = ownCustomLink
		? 'media'
		: attributes.linkDestination || 'none';

	// Enlarge on click switched on for this image counts as switching the
	// lightbox on, so the size and area rules below do not apply.
	if ( attributes.lightbox?.enabled === true && destination === 'none' ) {
		return { checked: true, source: 'enlarge' };
	}

	// Nobody chose. Images in a header, footer or widget area are left alone.
	if ( quiet ) {
		return { checked: false, source: 'area' };
	}

	// A file link that opens in a new tab is left alone until someone
	// chooses the lightbox.
	if ( destination === 'media' && attributes.linkTarget === '_blank' ) {
		return { checked: false, source: 'newTab' };
	}

	// Images inserted from a web address have no media library ID, and an
	// ID that belongs to another file does not count.
	if ( ! attributes.id || ! showsOwnFile( attributes, size ) ) {
		return { checked: false, source: 'outside' };
	}

	// With the site wide lightbox off, nothing opens by default.
	if ( ! SITEWIDE ) {
		return { checked: false, source: 'sitewideOff' };
	}

	// Icons, logos and other very small images are left alone.
	if ( isSmall( size ) ) {
		return { checked: false, source: 'small' };
	}

	return { checked: true, source: 'sitewide' };
}

/**
 * Whether every image of a gallery linked to Enlarge on click carries that
 * setting. Core writes it on the images only while the theme does not
 * switch Enlarge on click on for every image already. Without it an image
 * follows the site wide setting and the theme, like an unlinked one.
 *
 * @param {Object}        attributes Gallery attributes.
 * @param {Object[]|null} images     Attributes of the gallery's images.
 * @return {boolean} True when every image has Enlarge on click switched on.
 */
function galleryEnlarges( attributes, images ) {
	return (
		attributes.linkTo === 'lightbox' &&
		Array.isArray( images ) &&
		images.length > 0 &&
		images.every( ( image ) => image.lightbox?.enabled === true )
	);
}

/**
 * What the server will do with the images of a gallery that have no choice
 * of their own.
 *
 * @param {Object}        attributes     Gallery attributes.
 * @param {Object}        context        Where the gallery sits.
 * @param {boolean}       context.quiet  In a header, footer or widget area.
 * @param {Object[]|null} context.images Attributes of the gallery's images.
 * @return {Object} Toggle state and the reason for it.
 */
function galleryState( attributes, { quiet, images } ) {
	// Galleries saved before WordPress 5.9 say post for attachment pages.
	if ( attributes.linkTo === 'attachment' || attributes.linkTo === 'post' ) {
		return { checked: false, blocked: true, source: 'link' };
	}

	if ( hasOptOutClass( attributes ) ) {
		return { checked: false, blocked: true, source: 'optOut' };
	}

	if ( hasOwnChoice( attributes ) ) {
		return { checked: attributes[ ATTRIBUTE ], source: 'own' };
	}

	// Enlarge on click on every image counts as a choice.
	if ( galleryEnlarges( attributes, images ) ) {
		return { checked: true, source: 'enlarge' };
	}

	if ( quiet ) {
		return { checked: false, source: 'area' };
	}

	// Images that open their file in a new tab are left alone until
	// someone chooses the lightbox.
	if ( attributes.linkTo === 'media' && attributes.linkTarget === '_blank' ) {
		return { checked: false, source: 'newTab' };
	}

	return { checked: SITEWIDE, source: SITEWIDE ? 'sitewide' : 'sitewideOff' };
}

/**
 * Whether the server leaves an image as WordPress renders it, so that
 * WordPress's own Enlarge on click can still open it. Mirrors the 'leave'
 * answers of Lightbox::decide() for an image with no link.
 *
 * @param {Object}      attributes      Image attributes.
 * @param {Object}      context         Where the image sits.
 * @param {Object|null} context.gallery Parent gallery attributes.
 * @param {boolean}     context.quiet   In a header, footer or widget area.
 * @param {Object|null} context.size    Size and files, from useMediaFile().
 * @return {boolean} True when the plugin leaves the image alone.
 */
function imageLeftAlone( attributes, { gallery, quiet, size } ) {
	if (
		hasOptOutClass( attributes ) ||
		( gallery && hasOptOutClass( gallery ) )
	) {
		return true;
	}

	// A Lightbox panel choice, or Enlarge on click set on the image itself,
	// decides it: the plugin's lightbox, or none at all.
	if (
		hasOwnChoice( attributes ) ||
		( gallery && hasOwnChoice( gallery ) ) ||
		typeof attributes.lightbox?.enabled === 'boolean'
	) {
		return false;
	}

	return (
		quiet ||
		! SITEWIDE ||
		! attributes.id ||
		! showsOwnFile( attributes, size ) ||
		isSmall( size )
	);
}

/**
 * Whether the server leaves the images of a gallery that have no choice of
 * their own as WordPress renders them.
 *
 * @param {Object}        attributes     Gallery attributes.
 * @param {Object}        context        Where the gallery sits.
 * @param {boolean}       context.quiet  In a header, footer or widget area.
 * @param {Object[]|null} context.images Attributes of the gallery's images.
 * @return {boolean} True when the plugin leaves them alone.
 */
function galleryLeftAlone( attributes, { quiet, images } ) {
	if ( hasOptOutClass( attributes ) ) {
		return true;
	}

	// Enlarge on click on every image counts as a choice for the plugin.
	if ( hasOwnChoice( attributes ) || galleryEnlarges( attributes, images ) ) {
		return false;
	}

	return quiet || ! SITEWIDE;
}

/**
 * Whether WordPress's own Enlarge on click lightbox opens an image the
 * plugin leaves alone. Mirrors render_block_core_image(): the image's own
 * Enlarge on click setting, or else the one the theme sets for every
 * image, and no link.
 *
 * @param {Object}        attributes Image attributes, or a gallery's.
 * @param {Object|null}   lightbox   Enlarge on click setting for images.
 * @param {Object[]|null} images     A gallery's image attributes.
 * @return {boolean} True when the WordPress lightbox opens it.
 */
function coreLightboxOpens( attributes, lightbox, images ) {
	if ( galleryEnlarges( attributes, images ) ) {
		return true;
	}

	const setting = attributes.lightbox ? attributes.lightbox : lightbox;
	let link = attributes.linkDestination ?? attributes.linkTo ?? 'none';

	// The images of a gallery linked to Enlarge on click have no link.
	if ( link === 'lightbox' ) {
		link = 'none';
	}

	return setting?.enabled === true && link === 'none';
}

/**
 * What the page does with a block, as the panel shows it: the plugin's
 * lightbox, or, for a block the plugin leaves alone, WordPress's own
 * lightbox when the theme or the image switches Enlarge on click on.
 *
 * @param {string}      name             Block name.
 * @param {Object}      attributes       Block attributes.
 * @param {Object}      context          Where the block sits.
 * @param {Object|null} context.gallery  Parent gallery attributes.
 * @param {boolean}     context.quiet    In a header, footer or widget area.
 * @param {Object|null} context.size     Size and files, from useMediaFile().
 * @param {Object|null} context.lightbox Enlarge on click setting for images.
 * @param {Object[]}    [context.images] A gallery's image attributes.
 * @return {Object} Toggle state and the reason for it.
 */
function panelState( name, attributes, context ) {
	const isImage = name === 'core/image';
	const state = isImage
		? imageState( attributes, context )
		: galleryState( attributes, context );
	const leftAlone = isImage
		? imageLeftAlone( attributes, context )
		: galleryLeftAlone( attributes, context );

	if (
		! leftAlone ||
		! coreLightboxOpens( attributes, context.lightbox, context.images )
	) {
		return state;
	}

	let source = 'themeCore';

	if ( state.source === 'optOut' || state.source === 'galleryOptOut' ) {
		source = state.source + 'Core';
	} else if ( state.blocked ) {
		source = 'blockedCore';
	}

	return { ...state, checked: true, source };
}

function helpText( name, source ) {
	const isGallery = name === 'core/gallery';

	switch ( source ) {
		case 'link':
			return isGallery
				? __(
						'Images link to their attachment pages. Change Link settings to use the lightbox.',
						'shivweb-image-gallery'
					)
				: __(
						'This image links somewhere else. Remove the link to use the lightbox.',
						'shivweb-image-gallery'
					);
		case 'linkSetting':
			return __(
				'Off because this image has a link setting the lightbox does not know. Set its link again in the block toolbar to use the lightbox.',
				'shivweb-image-gallery'
			);
		case 'optOut':
			return isGallery
				? __(
						'Off because this gallery has a no-lightbox class under Advanced. Remove the class to use the lightbox.',
						'shivweb-image-gallery'
					)
				: __(
						'Off because this image has a no-lightbox class under Advanced. Remove the class to use the lightbox.',
						'shivweb-image-gallery'
					);
		case 'inline':
			return __(
				'This image is stored inside the page, not as a file, so there is nothing to open in the lightbox.',
				'shivweb-image-gallery'
			);
		case 'address':
			return __(
				'This image is not at a web address, so there is nothing to open in the lightbox.',
				'shivweb-image-gallery'
			);
		case 'galleryOptOut':
			return __(
				'Off because the gallery has a no-lightbox class under Advanced. Remove the class from the gallery to use the lightbox.',
				'shivweb-image-gallery'
			);
		case 'gallery':
			return __(
				'Follows the gallery setting.',
				'shivweb-image-gallery'
			);
		case 'area':
			return __(
				'Off because images in the header, footer and widget areas are left alone. Switch it on here to use the lightbox.',
				'shivweb-image-gallery'
			);
		case 'outside':
			return __(
				'Off because this image is not from the media library. Switch it on here to use the lightbox.',
				'shivweb-image-gallery'
			);
		case 'small':
			return sprintf(
				/* translators: %d: Size in pixels, such as 150. */
				__(
					'Off because this image is under %d pixels on its shorter side. Switch it on here to use the lightbox.',
					'shivweb-image-gallery'
				),
				MIN_SIZE
			);
		case 'enlargeOff':
			return __(
				'Off because Enlarge on click was switched off for this image. Switch it on here to use the lightbox.',
				'shivweb-image-gallery'
			);
		case 'newTab':
			return isGallery
				? __(
						'Off because these images open their file in a new tab. Switch it on here to use the lightbox instead.',
						'shivweb-image-gallery'
					)
				: __(
						'Off because this image opens its file in a new tab. Switch it on here to use the lightbox instead.',
						'shivweb-image-gallery'
					);
		case 'enlarge':
			return __(
				'On because Enlarge on click was set before.',
				'shivweb-image-gallery'
			);
		case 'sitewide':
			return __(
				'On for every image on this site by default. Switch it off here for this block only, or change the default in Settings > ShivWeb Image Gallery.',
				'shivweb-image-gallery'
			);
		case 'sitewideOff':
			return __(
				'Off because the lightbox is off for the whole site. Switch it on here for this block only, or change the default in Settings > ShivWeb Image Gallery.',
				'shivweb-image-gallery'
			);
		case 'optOutCore':
			return isGallery
				? __(
						'This gallery has a no-lightbox class under Advanced, so its images open in the WordPress lightbox instead. Remove the class to use this lightbox.',
						'shivweb-image-gallery'
					)
				: __(
						'This image has a no-lightbox class under Advanced, so it opens in the WordPress lightbox instead. Remove the class to use this lightbox.',
						'shivweb-image-gallery'
					);
		case 'galleryOptOutCore':
			return __(
				'The gallery has a no-lightbox class under Advanced, so this image opens in the WordPress lightbox instead. Remove the class from the gallery to use this lightbox.',
				'shivweb-image-gallery'
			);
		case 'blockedCore':
			return __(
				'Opens in the WordPress lightbox, because Enlarge on click is on for it.',
				'shivweb-image-gallery'
			);
		case 'themeCore':
			return isGallery
				? __(
						'On, in the WordPress lightbox, because the theme switches Enlarge on click on for every image. Switch it off here to turn it off for this gallery.',
						'shivweb-image-gallery'
					)
				: __(
						'On, in the WordPress lightbox, because the theme switches Enlarge on click on for every image. Switch it off here to turn it off for this image.',
						'shivweb-image-gallery'
					);
		case 'own':
			return isGallery
				? __(
						'Set for this gallery. Images inside can still be switched one by one.',
						'shivweb-image-gallery'
					)
				: __( 'Set for this image.', 'shivweb-image-gallery' );
	}

	return '';
}

export function LightboxPanel( { name, clientId, attributes, setAttributes } ) {
	const isImage = name === 'core/image';
	const gallery = useParentGallery( clientId, name );
	const quiet = useQuietArea( clientId );
	const size = useMediaFile(
		isImage ? attributes.id : 0,
		isImage ? attributes.url : ''
	);
	const toggle = useRef();
	// What the theme sets for Enlarge on click, as the server reads it.
	const [ lightbox ] = useSettings( 'blocks.core/image.lightbox' );
	// A gallery's images, to see which carry Enlarge on click.
	const innerBlocks = useSelect(
		( select ) =>
			isImage
				? null
				: select( blockEditorStore ).getBlock( clientId )?.innerBlocks,
		[ clientId, isImage ]
	);
	const state = panelState( name, attributes, {
		gallery,
		quiet,
		size,
		lightbox,
		images: innerBlocks?.map( ( block ) => block.attributes ),
	} );

	// A block with its own choice can go back to following its gallery or
	// the site setting. The switch alone cannot do that: it always saves
	// on or off.
	// Also while something else locks the switch, so a choice that would
	// come back once the lock goes can be removed now.
	const canReset = hasOwnChoice( attributes );
	let follows =
		isImage && gallery && hasOwnChoice( gallery )
			? __( 'Follow the gallery', 'shivweb-image-gallery' )
			: __( 'Use the default', 'shivweb-image-gallery' );

	// While locked, the switch does not show the saved choice, so say it.
	if ( canReset && state.blocked ) {
		follows = attributes[ ATTRIBUTE ]
			? __(
					'Remove the saved choice for this block (On)',
					'shivweb-image-gallery'
				)
			: __(
					'Remove the saved choice for this block (Off)',
					'shivweb-image-gallery'
				);
	}

	return (
		<InspectorControls>
			<PanelBody
				title={ __( 'Lightbox', 'shivweb-image-gallery' ) }
				icon={ panelIcon }
			>
				<div ref={ toggle }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={
							name === 'core/gallery'
								? __(
										'Open images in a lightbox',
										'shivweb-image-gallery'
									)
								: __(
										'Open in a lightbox',
										'shivweb-image-gallery'
									)
						}
						checked={ state.checked }
						disabled={ Boolean( state.blocked ) }
						help={ helpText( name, state.source ) }
						onChange={ ( value ) =>
							setAttributes( { [ ATTRIBUTE ]: value } )
						}
					/>
				</div>
				{ canReset && (
					<Button
						__next40pxDefaultSize
						variant="link"
						className="swig-lightbox-reset"
						style={ { marginTop: 8 } }
						onClick={ () => {
							setAttributes( { [ ATTRIBUTE ]: undefined } );
							// The link goes away, so keep keyboard focus nearby.
							const input =
								toggle.current?.querySelector( 'input' );

							if ( input && ! input.disabled ) {
								input.focus();
							} else {
								// The panel's title button has a name.
								toggle.current
									?.closest( '.components-panel__body' )
									?.querySelector(
										'.components-panel__body-toggle'
									)
									?.focus();
							}
						} }
					>
						{ follows }
					</Button>
				) }
			</PanelBody>
		</InspectorControls>
	);
}
