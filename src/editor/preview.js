/**
 * Shows layouts, captions and hover effects in the editor the way the
 * site shows them, using the same stylesheet.
 *
 * The site measures masonry rows in container units through a wrapper the
 * server adds. The editor has no such wrapper, so a small observer writes
 * the row unit in pixels instead.
 */

import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import {
	store as blockEditorStore,
	useSettings,
	useStyleOverride,
} from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';

import {
	defaultColumns,
	galleryClasses,
	galleryMedia,
	galleryOptions,
	rowGapCSS,
	useParentGallery,
} from './utils';

/**
 * Masonry row units per column width. Mirrors Layouts::MASONRY_UNITS.
 */
const UNITS = 20;

function canvasDocument() {
	const frame = document.querySelector( 'iframe[name="editor-canvas"]' );

	return frame?.contentDocument || document;
}

function useMasonryUnit( clientId, active, gapStyle ) {
	// Core replaces the empty gallery's placeholder with the gallery element
	// when the first image arrives, or when the gallery switches to showing
	// attached media. The observer has to move to it then.
	const hasImages = useSelect(
		( select ) => {
			const store = select( 'core/block-editor' );

			return (
				store.getBlockCount( clientId ) > 0 ||
				Boolean( store.getBlockAttributes( clientId )?.dynamicContent )
			);
		},
		[ clientId ]
	);

	useEffect( () => {
		const element = active
			? canvasDocument().getElementById( `block-${ clientId }` )
			: null;

		if ( ! element ) {
			return;
		}

		const view = element.ownerDocument.defaultView;

		function update() {
			const style = view.getComputedStyle( element );
			const columns =
				parseFloat( style.getPropertyValue( '--swig-c' ) ) || 3;
			const width =
				element.clientWidth -
				parseFloat( style.paddingLeft ) -
				parseFloat( style.paddingRight );
			// Core passes a site gap of 0 on without a unit, and a percent
			// as it is; the images' rows need the gap as a length. Read
			// from core's variable: the gallery's column gap may be the
			// length written here last time.
			const core = style
				.getPropertyValue( '--wp--style--unstable-gallery-gap' )
				.trim();
			let gap;

			if ( /^0*\.?0+$/.test( core ) || core.endsWith( '%' ) ) {
				gap = ( ( parseFloat( core ) || 0 ) * width ) / 100;
				element.style.setProperty( '--swig-col-gap', `${ gap }px` );
			} else {
				element.style.removeProperty( '--swig-col-gap' );
				gap = parseFloat( style.columnGap ) || 0;
			}

			const unit = ( width - ( columns - 1 ) * gap ) / columns / UNITS;

			// The stylesheet works out the gap in row units from this.
			if ( unit > 0 ) {
				element.style.setProperty( '--swig-u', `${ unit }px` );
			}
		}

		const observer = new view.ResizeObserver( update );

		observer.observe( element );
		update();
		// Core may print a changed gap only after this runs.
		const frame = view.requestAnimationFrame( update );

		return () => {
			view.cancelAnimationFrame( frame );
			observer.disconnect();
			element.style.removeProperty( '--swig-u' );
			element.style.removeProperty( '--swig-col-gap' );
		};
	}, [ clientId, active, hasImages, gapStyle ] );
}

/**
 * One coordinate of a focal point in percent, read the way
 * Layouts::render_focal_point() reads it: a number, kept between 0 and 100.
 *
 * @param {unknown} value Saved coordinate, from 0 to 1.
 * @return {number|null} Percent, or null for no number.
 */
function focalPercent( value ) {
	// Decimal text only, like PHP's is_numeric(): no hex, binary or octal.
	const number =
		typeof value === 'number' ||
		( typeof value === 'string' &&
			/^\s*[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?\s*$/i.test( value ) )
			? Number( value )
			: NaN;

	return Number.isFinite( number )
		? Math.max( 0, Math.min( 100, number * 100 ) )
		: null;
}

function mergeWrapper( props, className, style ) {
	const wrapper = props.wrapperProps || {};

	return {
		...props,
		className: [ props.className, className ].filter( Boolean ).join( ' ' ),
		wrapperProps: {
			...wrapper,
			style: { ...( wrapper.style || {} ), ...style },
		},
	};
}

function GalleryPreview( { BlockListBlock, props } ) {
	const count = useSelect(
		( select ) =>
			select( blockEditorStore ).getBlockCount( props.clientId ),
		[ props.clientId ]
	);
	const options = galleryOptions( props.attributes, count );
	const classes = galleryClasses( options );
	const [ viewport ] = useSettings( 'viewport' );
	const rowGap =
		options.layout === 'masonry' || options.layout === 'justified'
			? rowGapCSS(
					`#block-${ props.clientId }`,
					props.attributes,
					viewport,
					options.layout === 'masonry'
				)
			: '';

	useMasonryUnit(
		props.clientId,
		options.layout === 'masonry',
		props.attributes.style
	);
	// Like core's own gap, in a stylesheet, so per device values apply.
	useStyleOverride( { css: rowGap } );

	if ( ! classes.length ) {
		return <BlockListBlock { ...props } />;
	}

	const fallback = defaultColumns( options );
	const style = {
		'--swig-cols': options.columns,
		'--swig-cols-t': options.tablet || fallback.tablet,
		'--swig-cols-m': options.mobile || fallback.mobile,
	};

	if ( options.layout === 'justified' ) {
		style[ '--swig-row-h' ] = `${ options.height }px`;
		style[ '--swig-row-n' ] = options.height;
	}

	if ( options.layout === 'carousel' ) {
		style[ '--swig-slide-r' ] = options.ratio;
	}

	return (
		<BlockListBlock
			{ ...mergeWrapper( props, classes.join( ' ' ), style ) }
		/>
	);
}

function ImagePreview( { BlockListBlock, props } ) {
	const { clientId, name, attributes } = props;
	const gallery = useParentGallery( clientId, name );
	const inLayout = gallery && galleryOptions( gallery ).layout !== 'grid';
	const shaped = inLayout && attributes.id;
	const media = useSelect(
		( select ) =>
			shaped ? galleryMedia( select, clientId, attributes.id ) : null,
		[ shaped, clientId, attributes.id ]
	);

	const style = {};
	const details = media?.media_details;

	// The shape of the size shown, as on the site: a cropped size such as
	// a thumbnail has its own.
	const shown = details?.sizes?.[ attributes.sizeSlug ] || details;

	if ( shaped && shown?.width > 0 && shown?.height > 0 ) {
		const ratio = shown.width / shown.height;

		style[ '--swig-r' ] = ratio.toFixed( 4 );
		style[ '--swig-span' ] = Math.max( 1, UNITS / ratio ).toFixed( 4 );
	} else if ( inLayout && ! attributes.id ) {
		// An image from a web address has no known shape: show it whole.
		style[ '--swig-fit' ] = 'contain';
	}

	// Core's own focal point field. Core applies it itself on an image it
	// scales to a shape, so only a gallery's crop needs it here.
	if (
		gallery &&
		gallery.imageCrop !== false &&
		attributes.focalPoint &&
		! attributes.scale
	) {
		const x = focalPercent( attributes.focalPoint.x );
		const y = focalPercent( attributes.focalPoint.y );

		if ( x !== null && y !== null ) {
			style[ '--swig-focal' ] = `${ x }% ${ y }%`;
		}
	}

	return Object.keys( style ).length ? (
		<BlockListBlock { ...mergeWrapper( props, '', style ) } />
	) : (
		<BlockListBlock { ...props } />
	);
}

addFilter(
	'editor.BlockListBlock',
	'shivweb-image-gallery/preview',
	createHigherOrderComponent(
		( BlockListBlock ) => ( props ) => {
			if ( props.name === 'core/gallery' ) {
				return (
					<GalleryPreview
						BlockListBlock={ BlockListBlock }
						props={ props }
					/>
				);
			}

			if ( props.name === 'core/image' ) {
				return (
					<ImagePreview
						BlockListBlock={ BlockListBlock }
						props={ props }
					/>
				);
			}

			return <BlockListBlock { ...props } />;
		},
		'withShivwebPreview'
	)
);
