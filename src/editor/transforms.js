/**
 * Keeps each image's lightbox choices when a Gallery block is turned into
 * single Image blocks, or into a Grid that holds them.
 *
 * Core's transform to images builds the new images from a fixed list of
 * attributes. That list leaves out the Lightbox panel choice of the image
 * and of the gallery, Enlarge on click, and the gallery's no-lightbox
 * class. The transform to a Grid keeps the images as they are, but their
 * gallery's choices no longer reach them. Either way an image switched off
 * in its gallery would open in the lightbox again.
 */

import { addFilter } from '@wordpress/hooks';

import { OPT_OUT, hasOptOutClass } from './lightbox-panel';

const ATTRIBUTE = 'swigLightbox';

/**
 * An image made from a gallery image, with the lightbox choices that
 * applied to it inside its gallery, so it opens the same way.
 *
 * @param {Object} block   The image the transform made.
 * @param {Object} image   The gallery image it was made from.
 * @param {Object} gallery The gallery.
 * @return {Object} The image, with those choices.
 */
function withGalleryChoices( block, image, gallery ) {
	if ( block?.name !== 'core/image' || image?.name !== 'core/image' ) {
		return block;
	}

	const attributes = { ...block.attributes };
	const own = image.attributes[ ATTRIBUTE ];
	const fromGallery = gallery.attributes[ ATTRIBUTE ];

	// The image's own choice, or else the gallery's, as the server reads them.
	if ( typeof own === 'boolean' ) {
		attributes[ ATTRIBUTE ] = own;
	} else if ( typeof fromGallery === 'boolean' ) {
		attributes[ ATTRIBUTE ] = fromGallery;
	}

	if ( image.attributes.lightbox && ! attributes.lightbox ) {
		attributes.lightbox = image.attributes.lightbox;
	}

	// The gallery's opt out class covered this image. Keep it on the image.
	if (
		hasOptOutClass( gallery.attributes ) &&
		! hasOptOutClass( attributes )
	) {
		attributes.className = [
			attributes.className,
			gallery.attributes.className.match( OPT_OUT )[ 2 ],
		]
			.filter( Boolean )
			.join( ' ' );
	}

	return { ...block, attributes };
}

/**
 * Applies the gallery's lightbox choices to what a gallery transform made.
 *
 * @param {Object}          block   One block the transform made.
 * @param {Object|Object[]} sources Block or blocks the transform started from.
 * @param {number}          index   Position of the block among the results.
 * @param {Object[]}        results Every block the transform made.
 * @return {Object} The block, with the choices its images had in the gallery.
 */
function keepLightboxChoices( block, sources, index, results ) {
	// Core passes one block as it is, several as a list.
	const from = Array.isArray( sources ) ? sources : [ sources ];
	const gallery = from.length === 1 ? from[ 0 ] : null;
	const images = gallery?.innerBlocks;

	if ( gallery?.name !== 'core/gallery' || ! Array.isArray( images ) ) {
		return block;
	}

	// To images: core makes one image per gallery image, in the same order.
	if (
		block?.name === 'core/image' &&
		Array.isArray( results ) &&
		results.length === images.length
	) {
		return withGalleryChoices( block, images[ index ], gallery );
	}

	// To a Grid: one Group that holds copies of the images, in order.
	if (
		block?.name === 'core/group' &&
		block.innerBlocks?.length === images.length
	) {
		return {
			...block,
			innerBlocks: block.innerBlocks.map( ( inner, i ) =>
				withGalleryChoices( inner, images[ i ], gallery )
			),
		};
	}

	return block;
}

addFilter(
	'blocks.switchToBlockType.transformedBlock',
	'shivweb-image-gallery/keep-lightbox-choices',
	keepLightboxChoices
);
