/**
 * Layout panel for the Gallery block and the crop focus picker for images
 * inside a cropped gallery.
 */

import {
	InspectorControls,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import * as components from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { panelIcon } from './panel-icon';
import {
	GALLERY_DEFAULTS,
	defaultColumns,
	galleryOptions,
	useDeviceType,
	useParentGallery,
} from './utils';

const {
	FocalPointPicker,
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
} = components;

/**
 * The item that puts a control into a panel of the Styles tab, such as the
 * Layout group. WordPress 7.1 has it only under its experimental name, and
 * core uses it for every block support control there. The stable name
 * wins as soon as a WordPress version adds it. Read this way, the lint rule
 * for experimental APIs no longer flags it, so check it on each WordPress
 * release.
 */
const ToolsPanelItem =
	components.ToolsPanelItem || components.__experimentalToolsPanelItem;

const HOVER = {
	none: __( 'None', 'shivweb-image-gallery' ),
	zoom: __( 'Zoom', 'shivweb-image-gallery' ),
	fade: __( 'Fade', 'shivweb-image-gallery' ),
};

const CAPTION = {
	overlay: __( 'On the image, faded', 'shivweb-image-gallery' ),
	bar: __( 'On the image, dark bar', 'shivweb-image-gallery' ),
	below: __( 'Below the image', 'shivweb-image-gallery' ),
};

const DISPLAY = {
	always: __( 'Always', 'shivweb-image-gallery' ),
	hover: __( 'On hover', 'shivweb-image-gallery' ),
	'hide-on-hover': __( 'Hide on hover', 'shivweb-image-gallery' ),
};

/**
 * Select options with a first entry that follows the site setting.
 *
 * @param {Object} labels       Value to label map.
 * @param {string} defaultValue Site wide value.
 * @param {Array}  [disabled]   Values to disable.
 * @return {Array} Options.
 */
function withDefault( labels, defaultValue, disabled = [] ) {
	return [
		{
			value: '',
			label: sprintf(
				/* translators: %s: The site wide value, for example Zoom. */
				__( 'Site default (%s)', 'shivweb-image-gallery' ),
				labels[ defaultValue ] || defaultValue
			),
		},
		...Object.entries( labels ).map( ( [ value, label ] ) => ( {
			value,
			label,
			disabled: disabled.includes( value ),
		} ) ),
	];
}

function layoutHelp( layout ) {
	switch ( layout ) {
		case 'masonry':
			return __(
				'Shows every image in its own shape at the chosen resolution. Captions sit on the image.',
				'shivweb-image-gallery'
			);
		case 'justified':
			return __(
				'Rows of similar height that fill the width; a very wide or tall image can stand alone. Rows can start up to 40% lower than the row height where that lets photos share a row. Captions sit on the image.',
				'shivweb-image-gallery'
			);
		case 'carousel':
			return __(
				'The Aspect ratio setting above sets the slide shape. Original uses 4:3.',
				'shivweb-image-gallery'
			);
	}

	return '';
}

/**
 * Most columns the Gallery block allows, same as core.
 */
const MAX_COLUMNS = 8;

/**
 * Column count for the device shown in the editor preview, as an item in
 * the Layout group of the Styles tab. Core shows that group in normal
 * editing and also when Responsive styles is on, next to its own
 * responsive style controls. Desktop edits core's own columns attribute,
 * so a gallery keeps its columns if the plugin is ever deactivated.
 *
 * @param {Object}                       props               Block edit props.
 * @param {string}                       props.clientId      Block client ID.
 * @param {Object}                       props.attributes    Gallery attributes.
 * @param {(attributes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element|null} Tools panel item, or nothing when columns do not apply.
 */
export function GalleryColumns( { clientId, attributes, setAttributes } ) {
	const device = useDeviceType();
	const imageCount = useSelect(
		( select ) => select( blockEditorStore ).getBlockCount( clientId ),
		[ clientId ]
	);
	const options = galleryOptions( attributes, imageCount );

	// Dynamic galleries load their images later, so allow every count.
	const count = attributes.dynamicContent ? MAX_COLUMNS : imageCount;

	if ( count < 2 || options.layout === 'justified' ) {
		return null;
	}

	const isCarousel = options.layout === 'carousel';
	let key = 'columns';
	let max = Math.min( MAX_COLUMNS, count );
	let fallback = Math.min( 3, count );
	let label = isCarousel
		? __( 'Slides', 'shivweb-image-gallery' )
		: __( 'Columns', 'shivweb-image-gallery' );
	let help = isCarousel
		? __(
				'Slides shown on desktops. To set tablets and phones, switch the preview at the top of the editor to Tablet or Mobile.',
				'shivweb-image-gallery'
			)
		: __(
				'Columns on desktops. To set tablets and phones, switch the preview at the top of the editor to Tablet or Mobile.',
				'shivweb-image-gallery'
			);

	if ( device === 'Tablet' || device === 'Mobile' ) {
		const isTablet = device === 'Tablet';

		key = isTablet ? 'swigColumnsTablet' : 'swigColumnsMobile';
		max = MAX_COLUMNS;
		fallback = isTablet
			? defaultColumns( options ).tablet
			: defaultColumns( options ).mobile;
		label = isTablet
			? __( 'Columns on tablets', 'shivweb-image-gallery' )
			: __( 'Columns on phones', 'shivweb-image-gallery' );

		if ( isCarousel ) {
			label = isTablet
				? __( 'Slides on tablets', 'shivweb-image-gallery' )
				: __( 'Slides on phones', 'shivweb-image-gallery' );
		}

		// A grid keeps core's own count, unless phones follow a tablet
		// count of 1.
		help =
			options.layout === 'grid' && ( isTablet || options.tablet !== 1 )
				? __(
						'Empty keeps the WordPress default.',
						'shivweb-image-gallery'
					)
				: sprintf(
						/* translators: %s: Number of columns. */
						__( 'Empty uses %s.', 'shivweb-image-gallery' ),
						fallback
					);
	}

	return (
		<InspectorControls group="layout">
			<ToolsPanelItem
				className="swig-columns"
				panelId={ clientId }
				label={ label }
				isShownByDefault
				hasValue={ () => attributes[ key ] !== undefined }
				onDeselect={ () => setAttributes( { [ key ]: undefined } ) }
				resetAllFilter={ ( values ) => ( {
					...values,
					[ key ]: undefined,
				} ) }
			>
				<RangeControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ label }
					value={ attributes[ key ] }
					initialPosition={ fallback }
					min={ 1 }
					max={ max }
					onChange={ ( value ) =>
						setAttributes( { [ key ]: value } )
					}
					help={ help }
				/>
			</ToolsPanelItem>
		</InspectorControls>
	);
}

/**
 * Hides core's own Columns control in the Settings tab of the selected
 * Gallery block, because GalleryColumns replaces it in the Styles tab, so
 * the gallery has one Columns control. Also hides its entry in that
 * panel's options menu, where it would only reset the value.
 *
 * What it depends on, to check with every WordPress release: the Gallery
 * block's edit puts a ToolsPanelItem labelled "Columns" into its Settings
 * ToolsPanel, holding a RangeControl with the same label. Core gives that
 * item no class name, so its label is the only way to find it. It runs
 * only while a gallery is selected, only inside the block sidebar, and
 * leaves the plugin's own item (.swig-columns) alone. If core renames the
 * label or the markup, the result is safe: core's slider shows again next
 * to the plugin's, and both edit the same columns attribute.
 *
 * Reset all in core's Settings menu still clears the columns, because
 * core resets them itself. The plugin cannot change that from outside.
 *
 * @return {null} Renders nothing.
 */
export function HideCoreColumns() {
	useEffect( () => {
		// Core's own strings, so they match the labels in any language: no
		// text domain on purpose. Both are in WordPress's default domain in
		// 7.1: "Columns" is the Gallery block's own label (block-library),
		// "Reset %s" the ToolsPanel menu item (components).
		const name = String( __( 'Columns' ) );
		/* translators: %s: The name of the control being reset e.g. "Padding". */
		const reset = sprintf( __( 'Reset %s' ), name );
		const core = `.components-tools-panel-item:not(.swig-columns):has(input[type="range"][aria-label="${ name.replace(
			/["\\]/g,
			'\\$&'
		) }"])`;
		const style = document.createElement( 'style' );

		style.textContent = `.block-editor-block-inspector ${ core }{display:none}`;
		document.head.append( style );

		/**
		 * Whether a menu entry is core's Columns entry. With a value set, core
		 * adds a Reset label after the name and names the entry "Reset
		 * Columns", so the name is read from the entry's own label part.
		 *
		 * @param {Element} item Menu entry.
		 * @return {boolean} True for the Columns entry.
		 */
		const isColumns = ( item ) =>
			item.getAttribute( 'aria-label' ) === reset ||
			(
				item.querySelector( '.components-menu-item__item' ) || item
			).textContent.trim() === name;

		// The options menu opens in a popover outside the sidebar, so look
		// for it whenever the menu button of core's panel is open.
		const observer = new window.MutationObserver( () => {
			const button = document.querySelector(
				'.block-editor-block-inspector .components-tools-panel-header [aria-expanded="true"]'
			);
			const panel = button?.closest( '.components-tools-panel' );

			if ( ! panel?.querySelector( core ) ) {
				return;
			}

			document
				.querySelectorAll(
					'.components-dropdown-menu__menu [role^="menuitem"]'
				)
				.forEach( ( item ) => {
					if ( isColumns( item ) ) {
						item.style.display = 'none';
					}
				} );
		} );

		observer.observe( document.body, { childList: true, subtree: true } );

		return () => {
			observer.disconnect();
			style.remove();
		};
	}, [] );

	return null;
}

export function LayoutPanel( { attributes, setAttributes } ) {
	const options = galleryOptions( attributes );
	const isGrid = options.layout === 'grid';
	const isCarousel = options.layout === 'carousel';
	const set = ( key ) => ( value ) =>
		setAttributes( { [ key ]: value === '' ? undefined : value } );

	return (
		<InspectorControls>
			<PanelBody
				title={ __( 'Layout', 'shivweb-image-gallery' ) }
				icon={ panelIcon }
			>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Layout', 'shivweb-image-gallery' ) }
					value={ options.layout }
					options={ [
						{
							value: 'grid',
							label: __( 'Grid', 'shivweb-image-gallery' ),
						},
						{
							value: 'masonry',
							label: __( 'Masonry', 'shivweb-image-gallery' ),
						},
						{
							value: 'justified',
							label: __(
								'Justified rows',
								'shivweb-image-gallery'
							),
						},
						{
							value: 'carousel',
							label: __( 'Carousel', 'shivweb-image-gallery' ),
						},
					] }
					onChange={ ( value ) =>
						setAttributes( {
							swigLayout: value === 'grid' ? undefined : value,
						} )
					}
					help={ layoutHelp( options.layout ) }
				/>

				{ isCarousel && (
					<>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Show arrows',
								'shivweb-image-gallery'
							) }
							checked={ attributes.swigArrows !== false }
							onChange={ ( value ) =>
								setAttributes( {
									swigArrows: value ? undefined : false,
								} )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Show dots', 'shivweb-image-gallery' ) }
							checked={ attributes.swigDots !== false }
							onChange={ ( value ) =>
								setAttributes( {
									swigDots: value ? undefined : false,
								} )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Go back to the start after the last slide',
								'shivweb-image-gallery'
							) }
							checked={ Boolean( attributes.swigLoop ) }
							onChange={ ( value ) =>
								setAttributes( {
									swigLoop: value || undefined,
								} )
							}
						/>
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Slide automatically every (seconds)',
								'shivweb-image-gallery'
							) }
							value={ attributes.swigAutoplay || 0 }
							min={ 0 }
							max={ 30 }
							onChange={ ( value ) =>
								setAttributes( {
									swigAutoplay: value || undefined,
								} )
							}
							help={ __(
								'0 turns it off. It pauses on hover and focus, and visitors can stop it. Devices set to reduce motion never start it.',
								'shivweb-image-gallery'
							) }
						/>
					</>
				) }

				{ options.layout === 'justified' && (
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Row height', 'shivweb-image-gallery' ) }
						value={ options.height }
						min={ 80 }
						max={ 600 }
						step={ 10 }
						allowReset
						resetFallbackValue={
							GALLERY_DEFAULTS.justified_row_height
						}
						onChange={ ( value ) =>
							setAttributes( {
								swigRowHeight:
									value ===
									GALLERY_DEFAULTS.justified_row_height
										? undefined
										: value,
							} )
						}
						help={ __(
							'Phones use 60% of this height.',
							'shivweb-image-gallery'
						) }
					/>
				) }

				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Hover effect', 'shivweb-image-gallery' ) }
					value={ attributes.swigHover || '' }
					options={ withDefault(
						HOVER,
						GALLERY_DEFAULTS.hover_effect
					) }
					onChange={ set( 'swigHover' ) }
				/>

				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Captions', 'shivweb-image-gallery' ) }
					value={ attributes.swigCaption || '' }
					options={ withDefault(
						CAPTION,
						GALLERY_DEFAULTS.caption_style,
						isGrid ? [] : [ 'below' ]
					) }
					onChange={ set( 'swigCaption' ) }
				/>

				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Show captions', 'shivweb-image-gallery' ) }
					value={ attributes.swigCaptionDisplay || '' }
					options={ withDefault(
						DISPLAY,
						GALLERY_DEFAULTS.caption_visibility
					) }
					disabled={ options.caption === 'below' }
					onChange={ set( 'swigCaptionDisplay' ) }
					help={
						options.caption === 'below'
							? __(
									'Captions below the image are always shown.',
									'shivweb-image-gallery'
								)
							: __(
									'Touch screens have no hover, so they always show captions.',
									'shivweb-image-gallery'
								)
					}
				/>
			</PanelBody>
		</InspectorControls>
	);
}

/**
 * Picks which part of an image stays visible when its gallery crops it:
 * a grid or a carousel with Crop images to fit on. Masonry and justified
 * rows show each image in its own shape. The value goes into core's own
 * focalPoint attribute. Core shows its own Focal point control on an image
 * it scales to a shape, for example in a gallery with an aspect ratio, so
 * this panel shows only where core's does not.
 *
 * @param {Object}                       props               Block edit props.
 * @param {string}                       props.name          Block name.
 * @param {string}                       props.clientId      Block client ID.
 * @param {Object}                       props.attributes    Block attributes.
 * @param {(attributes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element|null} Panel, or nothing when the image is not cropped.
 */
export function FocalPanel( { name, clientId, attributes, setAttributes } ) {
	const gallery = useParentGallery( clientId, name );

	if (
		! gallery ||
		gallery.imageCrop === false ||
		! [ 'grid', 'carousel' ].includes( galleryOptions( gallery ).layout ) ||
		attributes.scale ||
		! attributes.url
	) {
		return null;
	}

	return (
		<InspectorControls>
			<PanelBody
				title={ __( 'Crop focus', 'shivweb-image-gallery' ) }
				icon={ panelIcon }
			>
				<FocalPointPicker
					__nextHasNoMarginBottom
					label={ __(
						'Part of the image to keep in view',
						'shivweb-image-gallery'
					) }
					url={ attributes.url }
					value={ attributes.focalPoint || { x: 0.5, y: 0.5 } }
					onChange={ ( value ) =>
						setAttributes( { focalPoint: value } )
					}
				/>
			</PanelBody>
		</InspectorControls>
	);
}
