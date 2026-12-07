/**
 * The lightbox. Downloaded by the loader on first intent, never with the page.
 *
 * Built on the native dialog element, so the browser handles the focus trap,
 * the Esc key, the inert background and screen reader semantics.
 */

import './lightbox.scss';
import { gestures } from './gestures';
import { isOwnTrigger, readConfig } from '../shared/config';

const config = readConfig() || {};
const settings = config.lightbox || {};
const i18n = config.i18n || {};
const reducedMotion = window.matchMedia( '(prefers-reduced-motion: reduce)' );
const isRtl = document.documentElement.dir === 'rtl';

const DURATION = 280;
const EASING = 'cubic-bezier(0.2, 0.8, 0.2, 1)';
const OPACITY = ( settings.overlay_opacity ?? 90 ) / 100;
const MAX_ZOOM = 2;
// The server prints triggers on links only, and strips copies from saved content.
const TRIGGER = 'a[data-swig-lightbox]';
const HASH = /#swig-(\d+)$/;
// Marks the history entries this page load adds. After a reload the entry
// under one of them belongs to the page before, which Back loads again.
const PAGE = Math.random().toString( 36 ).slice( 2 );

const ICONS = {
	close: '<path d="M6 6l12 12M18 6L6 18"/>',
	prev: '<path d="M15 5l-7 7 7 7"/>',
	next: '<path d="M9 5l7 7-7 7"/>',
	zoom: '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5M11 8v6M8 11h6"/>',
	zoomOut:
		'<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5M8 11h6"/>',
	fullscreen: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
	download: '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
	play: '<path d="M8 5l11 7-11 7z"/>',
	pause: '<path d="M8 5v14M16 5v14"/>',
};

let ui = null;
let current = null;
let busy = false;
let pendingHide = null;
let lockedStyles = null;
let zoom = { scale: 1, x: 0, y: 0 };
let stageRect = null;
let drag = null;
let slideshowTimer = 0;
let playing = false;
let leaving = null;
let scrollAt = null;
let under = null;
let followHash = '';
let lastPointer = '';
let ownFullscreen = false;
let failed = false;

function format( text, ...values ) {
	return values.reduce(
		( result, value, index ) =>
			result.replace( `%${ index + 1 }$s`, String( value ) ),
		text || ''
	);
}

function create( tag, className, attributes = {} ) {
	const node = document.createElement( tag );
	node.className = className;

	Object.entries( attributes ).forEach( ( [ name, value ] ) => {
		if ( value !== undefined && value !== null ) {
			node.setAttribute( name, value );
		}
	} );

	return node;
}

function icon( name ) {
	return `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">${ ICONS[ name ] }</svg>`;
}

function button( className, label, iconName ) {
	const node = create( 'button', `swig-lb__button ${ className }`, {
		type: 'button',
		'aria-label': label,
	} );

	node.innerHTML = icon( iconName );

	return node;
}

/**
 * A six digit hex colour, or black. Short colours such as #fff are widened,
 * and anything else never reaches the page styles.
 *
 * @param {unknown} value Colour from the settings.
 * @return {string} Colour as #rrggbb.
 */
function hexColor( value ) {
	const match = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(
		typeof value === 'string' ? value : ''
	);

	if ( ! match ) {
		return '#000000';
	}

	return match[ 1 ].length === 6
		? value
		: '#' + match[ 1 ].replace( /./g, '$&$&' );
}

/**
 * WCAG relative luminance.
 *
 * @param {number[]} rgb Red, green and blue from 0 to 1.
 * @return {number} Luminance from 0 to 1.
 */
function luminance( rgb ) {
	const [ red, green, blue ] = rgb.map( ( value ) =>
		value <= 0.04045 ? value / 12.92 : ( ( value + 0.055 ) / 1.055 ) ** 2.4
	);

	return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
}

/**
 * The WCAG contrast of white and of black text on the overlay, each in its
 * worst case. The page shows through a see-through overlay: white text is
 * measured over a white page, black text over a black one.
 *
 * @param {string} hex     Overlay colour as #rrggbb.
 * @param {number} opacity How much the overlay covers the page, 0 to 1.
 * @return {{light: number, dark: number}} Contrast ratios.
 */
function contrasts( hex, opacity ) {
	const rgb = [ 1, 3, 5 ].map(
		( start ) => parseInt( hex.slice( start, start + 2 ), 16 ) / 255
	);
	const over = ( page ) =>
		luminance(
			rgb.map( ( value ) => value * opacity + page * ( 1 - opacity ) )
		);

	return {
		light: 1.05 / ( over( 1 ) + 0.05 ),
		dark: ( over( 0 ) + 0.05 ) / 0.05,
	};
}

function build() {
	const dialog = create( 'dialog', 'swig-lb', {
		'aria-label': i18n.dialog,
	} );
	const backdrop = create( 'div', 'swig-lb__backdrop' );
	const stage = create( 'div', 'swig-lb__stage' );
	const layer = create( 'div', 'swig-lb__layer' );
	const placeholder = create( 'img', 'swig-lb__img swig-lb__placeholder', {
		alt: '',
		'aria-hidden': 'true',
	} );
	const image = create( 'img', 'swig-lb__img swig-lb__full', {
		decoding: 'async',
		draggable: 'false',
	} );
	const caption = create( 'div', 'swig-lb__caption', {
		// Ids no post on the page can repeat, for aria-describedby.
		id: `swig-lb-caption-${ PAGE }`,
	} );
	const counter = create( 'div', 'swig-lb__counter', {
		'aria-hidden': 'true',
	} );
	const live = create( 'div', 'swig-lb__live', {
		id: `swig-lb-live-${ PAGE }`,
		'aria-live': 'polite',
	} );
	const toolbar = create( 'div', 'swig-lb__toolbar' );
	const thumbs = create( 'div', 'swig-lb__thumbs' );
	const bottom = create( 'div', 'swig-lb__bottom' );

	const controls = {
		prev: button( 'swig-lb__prev', i18n.previous, isRtl ? 'next' : 'prev' ),
		next: button( 'swig-lb__next', i18n.next, isRtl ? 'prev' : 'next' ),
		zoom: button( 'swig-lb__zoom', i18n.zoomIn, 'zoom' ),
		fullscreen: button(
			'swig-lb__fullscreen',
			i18n.fullscreen,
			'fullscreen'
		),
		download: create( 'a', 'swig-lb__button swig-lb__download', {
			'aria-label': i18n.download,
			download: '',
		} ),
		play: button( 'swig-lb__play', i18n.play, 'play' ),
		close: button( 'swig-lb__close', i18n.close, 'close' ),
	};

	controls.download.innerHTML = icon( 'download' );

	// Focus starts on the close button, not on a link inside the caption.
	controls.close.autofocus = true;

	const overlay = hexColor( settings.overlay_color );
	dialog.style.setProperty( '--swig-overlay', overlay );
	dialog.style.setProperty( '--swig-opacity', String( OPACITY ) );

	// Text and icons in white or black, whichever reads better on the
	// overlay. Buttons sit on a plate of the other colour, and so do the
	// caption, counter and thumbnails when neither colour reaches 4.5:1 on
	// the overlay alone, as on a mid grey or a see-through overlay.
	const { light, dark: shade } = contrasts( overlay, OPACITY );
	const dark = shade > light;

	dialog.style.setProperty( '--swig-fg', dark ? '#000' : '#fff' );
	// The other colour, for the plates and the inner focus ring.
	dialog.style.setProperty( '--swig-fg2', dark ? '#fff' : '#000' );
	dialog.style.setProperty(
		'--swig-plate',
		dark ? 'rgb(255 255 255 / 70%)' : 'rgb(0 0 0 / 60%)'
	);
	dialog.classList.toggle( 'is-plated', Math.max( light, shade ) < 4.5 );

	if ( settings.zoom !== false ) {
		toolbar.append( controls.zoom );
	}
	if ( settings.fullscreen !== false && document.fullscreenEnabled ) {
		toolbar.append( controls.fullscreen );
	}
	if ( settings.download ) {
		toolbar.append( controls.download );
	}
	if ( settings.slideshow ) {
		toolbar.append( controls.play );
	}
	toolbar.append( controls.close );

	// Shown when the full size file does not load, with a link to try the
	// file itself.
	const error = create( 'p', 'swig-lb__error', { hidden: '' } );
	const errorLink = create( 'a', '' );

	errorLink.textContent = i18n.openFile || '';
	error.append( ( i18n.loadError || '' ) + ' ', errorLink );

	layer.append( placeholder, image );
	stage.append( layer );
	bottom.append( thumbs, caption );
	dialog.append(
		backdrop,
		stage,
		error,
		controls.prev,
		controls.next,
		counter,
		toolbar,
		bottom,
		live
	);
	document.body.appendChild( dialog );

	image.addEventListener( 'error', () => {
		// Only for the file shown now. One left behind by a quick step to
		// the next image is no longer loading or complete.
		if ( ! current || ! image.complete || ! image.getAttribute( 'src' ) ) {
			return;
		}

		failed = true;
		errorLink.href = current.trigger.href;
		error.hidden = false;
		live.textContent = i18n.loadError || '';
		dialog.classList.remove( 'is-loading' );
		dialog.classList.add( 'is-error' );

		// No zoom on a file that is not there. Keyboard focus on the Zoom
		// button moves to the link first.
		if ( controls.zoom === dialog.ownerDocument.activeElement ) {
			errorLink.focus();
		}

		resetZoom( false );
		scheduleSlideshow();
	} );

	image.addEventListener( 'load', () => {
		image.classList.add( 'is-loaded' );
		dialog.classList.remove( 'is-loading' );

		if ( current && ! current.size && image.naturalWidth ) {
			current.size = {
				width: image.naturalWidth,
				height: image.naturalHeight,
			};
			layout();
		}

		preloadNeighbours();
		scheduleSlideshow();
	} );

	// Esc, or Back on Android. Neither sends a click to swallow.
	dialog.addEventListener( 'cancel', ( event ) => {
		event.preventDefault();
		lastPointer = '';
		hide();
	} );

	// On the document, so the keys keep working when the control that had
	// focus goes away, such as Zoom when the image fails.
	document.addEventListener( 'keydown', onKeydown );

	// What the visitor last used in the lightbox. A close that follows a
	// touch swallows the click the touch still sends.
	dialog.addEventListener(
		'pointerdown',
		( event ) => ( lastPointer = event.pointerType ),
		true
	);
	dialog.addEventListener( 'keydown', () => ( lastPointer = '' ), true );

	controls.close.addEventListener( 'click', () => hide() );
	controls.prev.addEventListener( 'click', () => step( -1 ) );
	controls.next.addEventListener( 'click', () => step( 1 ) );
	controls.zoom.addEventListener( 'click', () => toggleZoom() );
	controls.fullscreen.addEventListener( 'click', toggleFullscreen );
	controls.play.addEventListener( 'click', () => {
		setPlaying( ! playing );

		// Pausing says which image the slideshow stopped on.
		if ( ! playing ) {
			updateChrome();
		}
	} );

	// A caption link to an anchor on this page closes the lightbox first,
	// then goes to the anchor, so Back returns to the gallery as after any
	// other anchor link.
	caption.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( 'a[href]' );
		const url = link && new URL( link.href, window.location.href );

		if (
			url &&
			url.hash.length > 1 &&
			url.href.split( '#' )[ 0 ] ===
				window.location.href.split( '#' )[ 0 ] &&
			! ( link.target && link.target !== '_self' ) &&
			! event.defaultPrevented &&
			event.button === 0 &&
			! (
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			)
		) {
			event.preventDefault();
			followHash = url.hash;
			hide();
		}
	} );

	thumbs.addEventListener( 'click', ( event ) => {
		const thumb = event.target.closest( 'button' );

		if ( thumb ) {
			go( Number( thumb.dataset.index ) );
		}
	} );

	document.addEventListener( 'fullscreenchange', () => {
		const active = Boolean( document.fullscreenElement );

		if ( ! active ) {
			ownFullscreen = false;
		}

		fullscreenLabel();

		if ( current ) {
			// Safari draws the full screen page over a dialog opened
			// before it. Opening the dialog again puts it back on top.
			// Other browsers do not need it, and it does them no harm.
			if ( active && dialog.open ) {
				const focused = dialog.ownerDocument.activeElement;

				dialog.close();
				dialog.showModal();
				focused?.focus( { preventScroll: true } );
			}

			resetZoom( false );
			layout();
		}
	} );

	// Trackpad pinch arrives as a wheel event with ctrlKey set.
	dialog.addEventListener(
		'wheel',
		( event ) => {
			// Without the lightbox's own zoom the browser zooms the page.
			if ( event.ctrlKey && current && zoomable() ) {
				event.preventDefault();
				zoomTo(
					zoom.scale * Math.exp( -event.deltaY / 100 ),
					event.clientX,
					event.clientY,
					true
				);
			}
		},
		{ passive: false }
	);

	gestures( dialog, {
		ignore: ( target ) =>
			target.closest(
				'.swig-lb__button, .swig-lb__thumbs, .swig-lb__caption, .swig-lb__error'
			),
		waitForDoubleTap: ( type, target ) =>
			type !== 'mouse' && zoomable() && stage.contains( target ),
		tap: onTap,
		doubleTap: ( x, y, target, type ) => {
			if ( type === 'mouse' ) {
				onTap( x, y, target, type );
			} else if ( zoomable() && stage.contains( target ) ) {
				toggleZoom( x, y );
			}
		},
		pan: onPan,
		panEnd: onPanEnd,
		pinchStart: ( x, y, targets ) => {
			// A second finger ends a swipe: put the image and the
			// background back before the pinch takes over.
			if ( drag && drag.axis ) {
				stage.style.transform = '';
				backdrop.style.opacity = '';
			}

			// A pinch with no finger on the image, or on a pinch zoomed
			// page, zooms the page instead.
			drag =
				! zoomedView() &&
				targets.some( ( target ) => stage.contains( target ) )
					? { pinchScale: zoom.scale }
					: null;
		},
		pinch: ( ratio, x, y ) => {
			if ( drag && drag.pinchScale ) {
				zoomTo( drag.pinchScale * ratio, x, y, true );
			}
		},
		pinchEnd: () => {
			drag = null;

			if ( zoom.scale < 1.05 ) {
				resetZoom( true );
			}
		},
	} );

	window.addEventListener( 'popstate', ( event ) => {
		if ( leaving ) {
			arrived();
		} else if ( current ) {
			// Back closes it, and the page stays where it was, as after
			// Esc. A link in the caption to an anchor on the page closes
			// it too, and the browser shows the anchor.
			if ( window.location.href === under ) {
				keepScroll( scrollAt );
			}

			// Back sends no click to swallow.
			lastPointer = '';
			hide( true );
		} else if (
			event.state?.swigLightbox &&
			! ( settings.deep_link && openFromHash() )
		) {
			// Forward landed on a closed lightbox's entry: step over it.
			goBack();
		}
	} );

	// Pinch zooming the page moves and resizes the visual viewport.
	[ 'resize', 'scroll' ].forEach( ( type ) =>
		window.visualViewport?.addEventListener( type, () => {
			if ( current && ! busy ) {
				placeDialog();
				resetZoom( false );
				layout();
			}
		} )
	);

	window.addEventListener( 'resize', () => {
		if ( current && ! busy ) {
			resetZoom( false );
			layout();
		}
	} );

	return {
		dialog,
		backdrop,
		stage,
		layer,
		placeholder,
		image,
		caption,
		counter,
		live,
		thumbs,
		bottom,
		error,
		toolbar,
		controls,
	};
}

/* Items ---------------------------------------------------------------- */

/**
 * The images that open together: every trigger in the same Gallery block,
 * in page order, so random order and dynamic galleries just work.
 *
 * @param {HTMLElement} trigger The clicked trigger.
 * @return {HTMLElement[]} Triggers in the set.
 */
function itemsFor( trigger ) {
	const gallery = trigger.closest( '.wp-block-gallery' );

	return gallery
		? [ ...gallery.querySelectorAll( TRIGGER ) ].filter( isOwnTrigger )
		: [ trigger ];
}

function naturalSize( trigger, thumb ) {
	const width = parseInt( trigger.dataset.swigWidth, 10 );
	const height = parseInt( trigger.dataset.swigHeight, 10 );

	if ( width > 0 && height > 0 ) {
		return { width, height };
	}

	if ( usableThumb( thumb ) ) {
		return { width: thumb.naturalWidth, height: thumb.naturalHeight };
	}

	return null;
}

/**
 * Whether the page image holds a real picture we can show while the full
 * size loads. Lazy load plugins often leave a blank placeholder in it.
 *
 * @param {HTMLImageElement|null} thumb The image on the page.
 * @return {boolean} True when usable.
 */
function usableThumb( thumb ) {
	return Boolean(
		thumb &&
		thumb.complete &&
		thumb.naturalWidth > 2 &&
		! ( thumb.currentSrc || thumb.src ).startsWith( 'data:' )
	);
}

/**
 * The srcset a lazy load plugin keeps in a data attribute until the image
 * scrolls into view. An Author can write data attributes, so only the
 * image's own sizes count: on this site, in the full size file's folder,
 * named exactly like it with at most a size and an image extension added,
 * such as photo-300x200.jpg or photo-300x200.jpg.webp. Anything else, also an
 * encoded slash or dot that a server would read as another folder, is
 * dropped.
 *
 * @param {HTMLElement} img  The page image.
 * @param {string}      href The trigger's address, the full size file.
 * @return {string} A srcset value, or ''.
 */
function lazySrcset( img, href ) {
	const full = new URL( href, window.location.href );
	const slash = full.pathname.lastIndexOf( '/' ) + 1;
	const name = full.pathname
		.slice( slash )
		.replace( /(-scaled)?\.\w+$/, '' )
		.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	const own = new RegExp(
		`^${ name }(-\\d+x\\d+)?(\\.(jpe?g|png|gif|webp|avif|heic|bmp)){1,2}$`,
		'i'
	);

	return ( img.dataset.srcset || img.dataset.lazySrcset || '' )
		.split( ',' )
		.map( ( part ) => {
			// Only ASCII spaces separate an address from its width, as in
			// the browser's own srcset parser. A no-break space is part of
			// the address.
			const [ address, size, ...rest ] = part
				.split( /[\t\n\f\r ]+/ )
				.filter( Boolean );

			try {
				const file = new URL( address, window.location.href );

				// The kept candidate is rebuilt from the checked address, so
				// nothing unchecked reaches the browser.
				return ! rest.length &&
					( ! size || /^\d+(\.\d+)?[wx]$/.test( size ) ) &&
					file.origin === full.origin &&
					! file.search &&
					! file.hash &&
					file.pathname.slice( 0, slash ) ===
						full.pathname.slice( 0, slash ) &&
					own.test( file.pathname.slice( slash ) )
					? `${ file.href } ${ size || '' }`.trim()
					: '';
			} catch {
				return '';
			}
		} )
		.filter( Boolean )
		.join( ', ' );
}

/**
 * The list of image sizes for the lightbox. The trigger carries one when the
 * page image shows a cropped size. Otherwise the page image's own srcset
 * has the right shape, and the full size is added to it. While a lazy load
 * plugin keeps the real srcset aside, that one is used. With no list at
 * all, the full size file alone is used.
 *
 * @param {HTMLElement} trigger The trigger link.
 * @return {string} A srcset value, or ''.
 */
function srcsetFor( trigger ) {
	if ( trigger.dataset.swigSrcset ) {
		return trigger.dataset.swigSrcset;
	}

	const img = trigger.querySelector( 'img' );
	const own =
		( img &&
			( img.getAttribute( 'srcset' ) ||
				lazySrcset( img, trigger.href ) ) ) ||
		'';
	const width = parseInt( trigger.dataset.swigWidth, 10 );

	if ( ! own || own.includes( 'data:' ) || ! width ) {
		return '';
	}

	return own.includes( trigger.href )
		? own
		: `${ own }, ${ trigger.href } ${ width }w`;
}

/**
 * Smallest file in a srcset that is at least the given width.
 *
 * @param {string} srcset   Srcset attribute value.
 * @param {number} minWidth Wanted width in pixels.
 * @return {string} URL, or an empty string.
 */
function pickFromSrcset( srcset, minWidth ) {
	const candidates = ( srcset || '' )
		.split( ',' )
		.map( ( part ) => part.trim().split( /\s+/ ) )
		.map( ( [ url, width ] ) => ( { url, width: parseInt( width, 10 ) } ) )
		.filter( ( item ) => item.url && item.width )
		.sort( ( a, b ) => a.width - b.width );

	const match = candidates.find( ( item ) => item.width >= minWidth );

	return ( match || candidates[ candidates.length - 1 ] || {} ).url || '';
}

/* Layout --------------------------------------------------------------- */

/**
 * The visual viewport while the page is pinch zoomed. The lightbox then
 * covers only the part of the page the visitor sees.
 *
 * @return {VisualViewport|null} The zoomed viewport, or null.
 */
function zoomedView() {
	const view = window.visualViewport;

	return view && view.scale > 1.01 ? view : null;
}

function viewport() {
	const zoomed = zoomedView();

	return zoomed
		? { width: zoomed.width, height: zoomed.height }
		: {
				width:
					document.documentElement.clientWidth || window.innerWidth,
				height: window.innerHeight,
			};
}

/**
 * Puts the dialog over the part of a pinch zoomed page the visitor sees,
 * or back over the whole window.
 */
function placeDialog() {
	const zoomed = zoomedView();

	Object.assign(
		ui.dialog.style,
		zoomed
			? {
					inset: `${ zoomed.offsetTop }px auto auto ${ zoomed.offsetLeft }px`,
					width: `${ zoomed.width }px`,
					height: `${ zoomed.height }px`,
				}
			: { inset: '', width: '', height: '' }
	);

	// While the page is zoomed, every pinch zooms the page, so the visitor
	// can always pinch back out. The image zooms by double tap or button.
	ui.dialog.classList.toggle( 'is-page-zoomed', Boolean( zoomed ) );
}

/**
 * A point in the dialog, from a point in the window.
 *
 * @param {number} x Horizontal position in the window.
 * @param {number} y Vertical position in the window.
 * @return {{x: number, y: number}} Position in the dialog.
 */
function inDialog( x, y ) {
	const box = ui.dialog.getBoundingClientRect();

	return { x: x - box.left, y: y - box.top };
}

/**
 * The sizes attribute for an image shown at a width. A pinch zoomed page
 * shows it larger, so it needs a sharper file.
 *
 * @param {number} width Width in the lightbox.
 * @return {string} Value for the sizes attribute.
 */
function sizes( width ) {
	return `${ Math.ceil( width * ( zoomedView()?.scale || 1 ) ) }px`;
}

function hasSet() {
	return Boolean( current && current.items.length > 1 );
}

/**
 * Space left by the controls, caption and thumbnails, with the image
 * fitted inside. The image never grows past its real size.
 *
 * @param {Object} item Item with a size, or null size to fill the room.
 * @return {Object} Stage box.
 */
function fitRect( item ) {
	const view = viewport();
	const small = view.width < 600;
	let side = small ? 0 : 56;

	if ( hasSet() && ! small ) {
		side = 72;
	}

	const top = chromeTop();
	const bottom = ui.bottom.offsetHeight + ( small ? 8 : 24 );
	const room = {
		width: Math.max( 50, view.width - side * 2 ),
		height: Math.max( 50, view.height - top - bottom ),
	};
	const size = item.size || room;
	const ratio = size.width / size.height;
	let width = Math.min( room.width, room.height * ratio, size.width );
	let height = width / ratio;

	if ( height > room.height ) {
		height = room.height;
		width = height * ratio;
	}

	return {
		left: ( view.width - width ) / 2,
		top: top + ( room.height - height ) / 2,
		width,
		height,
	};
}

/**
 * Where the image area starts: below the toolbar, and below the counter
 * when it had to move under the toolbar.
 *
 * @return {number} Distance from the top of the lightbox.
 */
function chromeTop() {
	const { toolbar, counter } = ui;

	return (
		Math.max(
			toolbar.offsetTop + toolbar.offsetHeight,
			counter.hidden ? 0 : counter.offsetTop + counter.offsetHeight
		) + 6
	);
}

function layout() {
	const { stage, image, thumbs, controls, toolbar, counter } = ui;

	// On a narrow or pinch zoomed screen the toolbar wraps, and the counter
	// goes below it when the two would overlap. Zoom shows or hides first,
	// as updateZoomButton() will, so the toolbar is measured at its width.
	controls.zoom.hidden = settings.zoom === false || failed;
	counter.style.top = '';

	const bar = toolbar.getBoundingClientRect();
	const count = counter.getBoundingClientRect();

	if (
		count.width &&
		count.left < bar.right + 8 &&
		bar.left < count.right + 8
	) {
		counter.style.top = `${ toolbar.offsetTop + toolbar.offsetHeight + 8 }px`;
	}

	// A short screen keeps its height for the image: the thumbnail strip
	// goes when it would leave the image less than 120 pixels.
	if ( current.strip ) {
		const focused = thumbs.contains( thumbs.ownerDocument.activeElement );

		thumbs.hidden = false;
		thumbs.hidden =
			viewport().height - chromeTop() - ui.bottom.offsetHeight < 120;

		// Focus on a thumbnail that went away stays in the lightbox.
		if ( focused && thumbs.hidden ) {
			controls.close.focus();
		}
	}

	stageRect = fitRect( current );

	Object.assign( stage.style, {
		left: `${ stageRect.left }px`,
		top: `${ stageRect.top }px`,
		width: `${ stageRect.width }px`,
		height: `${ stageRect.height }px`,
	} );

	// The arrows sit level with the middle of the image, clear of the
	// thumbnail strip and the caption.
	controls.prev.style.top = controls.next.style.top = `${
		stageRect.top + stageRect.height / 2
	}px`;

	// The browser picks the smallest srcset file that fills this width.
	image.sizes = sizes( stageRect.width * zoom.scale );
	updateZoomButton();
}

/* Zoom ----------------------------------------------------------------- */

// Every image can zoom to twice the size it has in the lightbox, small
// ones included.
function maxScale() {
	return current && stageRect ? MAX_ZOOM : 1;
}

function zoomable() {
	return settings.zoom !== false && ! failed && maxScale() > 1;
}

/**
 * Keeps the zoomed image covering the screen, or centred when smaller.
 *
 * @param {number} scale Zoom level.
 * @param {number} x     Horizontal offset.
 * @param {number} y     Vertical offset.
 * @return {{x: number, y: number}} Clamped offsets.
 */
function clampOffset( scale, x, y ) {
	const view = viewport();

	function axis( value, size, room, start ) {
		if ( size <= room ) {
			return ( room - size ) / 2 - start;
		}

		return Math.min( -start, Math.max( room - size - start, value ) );
	}

	return {
		x: axis( x, stageRect.width * scale, view.width, stageRect.left ),
		y: axis( y, stageRect.height * scale, view.height, stageRect.top ),
	};
}

function applyZoom( animate ) {
	const { layer, image, dialog } = ui;

	layer.style.transition =
		animate && ! reducedMotion.matches ? 'transform 0.25s ease' : 'none';
	layer.style.transform =
		zoom.scale === 1
			? ''
			: `translate(${ zoom.x }px, ${ zoom.y }px) scale(${ zoom.scale })`;
	dialog.classList.toggle( 'is-zoomed', zoom.scale > 1 );
	dialog.classList.toggle( 'is-zoomable', zoomable() );

	// Ask for a sharper file once zoomed in.
	image.sizes = sizes( stageRect.width * zoom.scale );
	updateZoomButton();
}

function zoomTo( scale, pointX, pointY, instant = false ) {
	if ( ! stageRect || ! zoomable() ) {
		return;
	}

	const next = Math.min( maxScale(), Math.max( 1, scale ) );
	const point = inDialog( pointX, pointY );
	const originX = point.x - stageRect.left;
	const originY = point.y - stageRect.top;
	const contentX = ( originX - zoom.x ) / zoom.scale;
	const contentY = ( originY - zoom.y ) / zoom.scale;
	const offset = clampOffset(
		next,
		originX - contentX * next,
		originY - contentY * next
	);

	zoom = next === 1 ? { scale: 1, x: 0, y: 0 } : { scale: next, ...offset };
	applyZoom( ! instant );
}

function toggleZoom( x, y ) {
	if ( zoom.scale > 1 ) {
		resetZoom( true );
		return;
	}

	const box = ui.dialog.getBoundingClientRect();

	zoomTo(
		Math.min( maxScale(), 2.5 ),
		x ?? box.left + box.width / 2,
		y ?? box.top + box.height / 2
	);
}

function resetZoom( animate ) {
	zoom = { scale: 1, x: 0, y: 0 };

	if ( ui && stageRect ) {
		applyZoom( animate );
	}
}

function updateZoomButton() {
	const control = ui.controls.zoom;

	const zoomed = zoom.scale > 1;

	control.hidden = ! zoomable();

	if ( control.dataset.zoomed !== String( zoomed ) ) {
		control.dataset.zoomed = String( zoomed );
		control.innerHTML = icon( zoomed ? 'zoomOut' : 'zoom' );
	}

	control.setAttribute(
		'aria-label',
		zoom.scale > 1 ? i18n.zoomOut : i18n.zoomIn
	);
}

/* Gestures ------------------------------------------------------------- */

function onTap( x, y, target, type ) {
	if ( ! current || busy ) {
		return;
	}

	const onImage = ui.stage.contains( target );

	if ( onImage && type === 'mouse' && zoomable() ) {
		toggleZoom( x, y );
		return;
	}

	// Taps on the image do nothing on touch screens, so a missed double
	// tap never closes the lightbox by surprise.
	if ( onImage && type !== 'mouse' ) {
		return;
	}

	hide();
}

/**
 * Keeps the click a closing tap makes, and a quick second tap, from
 * reaching the page under the lightbox, where it would open another image
 * or follow a link.
 */
function swallowClicks() {
	const stop = ( event ) => {
		event.preventDefault();
		event.stopImmediatePropagation();
	};

	window.addEventListener( 'click', stop, true );
	window.setTimeout(
		() => window.removeEventListener( 'click', stop, true ),
		DURATION + 400
	);
}

function onPan( dx, dy ) {
	if ( ! current || busy ) {
		return;
	}

	const { stage, backdrop } = ui;

	if ( zoom.scale > 1 ) {
		drag = drag || { x: zoom.x, y: zoom.y };
		zoom = {
			...zoom,
			...clampOffset( zoom.scale, drag.x + dx, drag.y + dy ),
		};
		applyZoom( false );
		return;
	}

	if ( ! drag ) {
		drag = { axis: Math.abs( dx ) > Math.abs( dy ) ? 'x' : 'y' };
	}

	if ( drag.axis === 'x' && hasSet() ) {
		stage.style.transform = `translateX(${ dx }px)`;
	} else if ( drag.axis === 'y' && dy > 0 ) {
		stage.style.transform = `translateY(${ dy }px)`;
		backdrop.style.opacity = String(
			OPACITY * Math.max( 0.2, 1 - dy / 400 )
		);
	}
}

function onPanEnd( dx, dy, velocityX, velocityY ) {
	const state = drag;

	drag = null;

	if ( ! current || ! state || ! state.axis ) {
		return;
	}

	const { stage, backdrop } = ui;

	if (
		state.axis === 'x' &&
		hasSet() &&
		( Math.abs( dx ) > 60 || Math.abs( velocityX ) > 0.4 )
	) {
		stage.style.transform = '';
		step( ( dx < 0 ? 1 : -1 ) * ( isRtl ? -1 : 1 ), dx );
		return;
	}

	if ( state.axis === 'y' && ( dy > 100 || velocityY > 0.5 ) ) {
		hide();
		return;
	}

	stage.style.transition = 'transform 0.2s ease';
	stage.style.transform = '';
	backdrop.style.opacity = '';
	window.setTimeout( () => {
		stage.style.transition = '';
	}, 200 );
}

function onKeydown( event ) {
	if ( ! current || event.altKey || event.ctrlKey || event.metaKey ) {
		return;
	}

	// A zoomed image pans with the arrow keys, 80 pixels a press, to show
	// the part in that direction.
	const pan =
		zoom.scale > 1 &&
		{
			ArrowLeft: [ 80, 0 ],
			ArrowRight: [ -80, 0 ],
			ArrowUp: [ 0, 80 ],
			ArrowDown: [ 0, -80 ],
		}[ event.key ];

	if ( pan ) {
		event.preventDefault();
		zoom = {
			...zoom,
			...clampOffset( zoom.scale, zoom.x + pan[ 0 ], zoom.y + pan[ 1 ] ),
		};
		applyZoom( true );
		return;
	}

	const forward = isRtl ? 'ArrowLeft' : 'ArrowRight';
	const back = isRtl ? 'ArrowRight' : 'ArrowLeft';
	const zoomIn = () => zoom.scale === 1 && toggleZoom();
	const actions = {
		[ forward ]: () => step( 1 ),
		[ back ]: () => step( -1 ),
		// These step also while zoomed in.
		PageDown: () => step( 1 ),
		PageUp: () => step( -1 ),
		Home: () => go( 0 ),
		End: () => go( current.items.length - 1 ),
		'+': zoomIn,
		'=': zoomIn,
		'-': () => zoom.scale > 1 && resetZoom( true ),
	};

	if ( actions[ event.key ] ) {
		event.preventDefault();
		actions[ event.key ]();
	}
}

/* Fullscreen and slideshow --------------------------------------------- */

/**
 * The full screen button says what it will do: exit when the page is full
 * screen, also when it was before the lightbox opened.
 */
function fullscreenLabel() {
	ui.controls.fullscreen.setAttribute(
		'aria-label',
		document.fullscreenElement ? i18n.exitFullscreen : i18n.fullscreen
	);
}

function toggleFullscreen() {
	if ( document.fullscreenElement ) {
		document.exitFullscreen().catch( () => {} );
	} else {
		// Browsers refuse to show a dialog full screen. The page goes full
		// screen instead, and the open dialog stays on top of it.
		document.documentElement.requestFullscreen().then(
			() => ( ownFullscreen = true ),
			() => {}
		);
	}
}

function setPlaying( value ) {
	playing = Boolean( value && hasSet() );

	const control = ui.controls.play;

	control.setAttribute( 'aria-label', playing ? i18n.pause : i18n.play );
	control.innerHTML = icon( playing ? 'pause' : 'play' );

	// A playing slideshow does not announce every image.
	ui.live.setAttribute( 'aria-live', playing ? 'off' : 'polite' );

	scheduleSlideshow();
}

function scheduleSlideshow() {
	window.clearTimeout( slideshowTimer );

	if ( ! playing || ! current ) {
		return;
	}

	slideshowTimer = window.setTimeout(
		() => {
			const last = current.index === current.items.length - 1;

			if ( last && ! settings.loop ) {
				setPlaying( false );
				return;
			}

			step( 1 );
		},
		( settings.slideshow_delay || 4 ) * 1000
	);
}

/* Content -------------------------------------------------------------- */

function fillCaption( trigger ) {
	const { caption } = ui;
	const figure = trigger.closest( 'figure' );
	const source = figure && figure.querySelector( 'figcaption' );

	caption.replaceChildren();
	caption.hidden = true;
	// The dialog is described by the image's position and description,
	// and by its caption. A live region filled as the dialog appears is
	// often not read, but a description is.
	ui.dialog.setAttribute( 'aria-describedby', ui.live.id );

	if (
		settings.captions === false ||
		! source ||
		! source.textContent.trim()
	) {
		return;
	}

	source.childNodes.forEach( ( node ) =>
		caption.appendChild( node.cloneNode( true ) )
	);
	// The copy must not repeat the page's ids while the lightbox is open.
	caption
		.querySelectorAll( '[id]' )
		.forEach( ( node ) => node.removeAttribute( 'id' ) );
	caption.hidden = false;
	ui.dialog.setAttribute(
		'aria-describedby',
		`${ ui.live.id } ${ caption.id }`
	);
}

function buildThumbs() {
	const { thumbs } = ui;

	thumbs.replaceChildren();
	thumbs.hidden = ! settings.thumbnails || ! hasSet();
	current.strip = ! thumbs.hidden;

	if ( thumbs.hidden ) {
		return;
	}

	current.items.forEach( ( trigger, index ) => {
		const thumb = create( 'button', 'swig-lb__thumb', {
			type: 'button',
			'data-index': String( index ),
			'aria-label': format( i18n.goTo, index + 1 ),
		} );
		const pageImage = trigger.querySelector( 'img' );
		const src =
			pickFromSrcset( srcsetFor( trigger ), 150 ) ||
			( usableThumb( pageImage ) ? pageImage.currentSrc : trigger.href );

		thumb.appendChild(
			create( 'img', '', {
				src,
				alt: '',
				loading: 'lazy',
				decoding: 'async',
			} )
		);
		thumbs.appendChild( thumb );
	} );
}

function updateChrome() {
	const { counter, live, controls, thumbs, image } = ui;
	const { index, items } = current;
	const total = items.length;
	const set = total > 1;

	controls.prev.hidden = ! set;
	controls.next.hidden = ! set;
	controls.play.hidden = ! set;
	// At the ends the arrows stay focusable and do nothing, so keyboard
	// focus never drops out of the lightbox.
	controls.prev.setAttribute(
		'aria-disabled',
		set && ! settings.loop && index === 0
	);
	controls.next.setAttribute(
		'aria-disabled',
		set && ! settings.loop && index === total - 1
	);

	counter.hidden = ! set || settings.counter === false;
	counter.textContent = `${ index + 1 } / ${ total }`;

	let announcement = set ? format( i18n.position, index + 1, total ) : '';

	// A single image is announced by its description too.
	if ( image.alt ) {
		announcement += set ? `: ${ image.alt }` : image.alt;
	}

	live.textContent = announcement;
	// Browsers save only files from this site. A file on another host,
	// such as a CDN, opens in a new tab instead, so this page stays.
	const away = current.trigger.origin !== window.location.origin;

	controls.download.href = current.trigger.href;
	controls.download.target = away ? '_blank' : '_self';
	controls.download.rel = away ? 'noopener' : '';
	controls.download.setAttribute(
		'aria-label',
		away ? i18n.openFile : i18n.download
	);

	thumbs.querySelectorAll( 'button' ).forEach( ( thumb, position ) => {
		if ( position !== index ) {
			thumb.removeAttribute( 'aria-current' );
			return;
		}

		thumb.setAttribute( 'aria-current', 'true' );
		// Scroll the strip only. scrollIntoView could move the page too.
		thumbs.scrollTo( {
			left:
				thumb.offsetLeft -
				( thumbs.clientWidth - thumb.offsetWidth ) / 2,
			behavior: reducedMotion.matches ? 'auto' : 'smooth',
		} );
	} );
}

/**
 * Shows one item: the page image as a placeholder, then the full file.
 *
 * @param {number} index Item position in the set.
 */
function show( index ) {
	const { placeholder, image } = ui;
	const trigger = current.items[ index ];
	const thumb = trigger.querySelector( 'img' );

	Object.assign( current, {
		index,
		trigger,
		thumb,
		size: naturalSize( trigger, thumb ),
	} );

	// Focus on the error's link, which goes away now, moves to Zoom, or to
	// Close when Zoom is off.
	const onError = ui.error.contains( ui.dialog.ownerDocument.activeElement );

	zoom = { scale: 1, x: 0, y: 0 };
	failed = false;
	ui.error.hidden = true;
	// No shrink from an earlier zoom: the new image starts at its size.
	ui.layer.style.transition = 'none';
	ui.layer.style.transform = '';
	ui.dialog.classList.remove( 'is-zoomed', 'is-error' );

	// A new image never starts from an earlier swipe's offset.
	ui.stage.style.transform = '';
	ui.backdrop.style.opacity = '';
	fillCaption( trigger );

	placeholder.hidden = ! usableThumb( thumb );
	placeholder.src = placeholder.hidden ? '' : thumb.currentSrc || thumb.src;

	// With nothing to show until the file arrives, a spinner says it is on
	// its way.
	ui.dialog.classList.toggle( 'is-loading', placeholder.hidden );

	image.classList.remove( 'is-loaded' );
	image.alt = ( thumb && thumb.alt ) || '';

	// Keep a duotone, the SVG filter a page image can be shown with. Other
	// filters, such as a lazy load blur or a hover effect, are passing
	// states of the page image and stay there.
	const filter = thumb ? window.getComputedStyle( thumb ).filter : '';

	image.style.filter = placeholder.style.filter = filter.includes( 'url(' )
		? filter
		: '';
	image.removeAttribute( 'srcset' );
	image.removeAttribute( 'src' );

	updateChrome();
	layout();

	const srcset = srcsetFor( trigger );

	if ( srcset ) {
		image.srcset = srcset;
	}
	image.src = trigger.href;

	ui.dialog.classList.toggle( 'is-zoomable', zoomable() );

	if ( onError ) {
		( ui.controls.zoom.hidden
			? ui.controls.close
			: ui.controls.zoom
		).focus();
	}
}

/**
 * Warms the browser cache with the next and previous files, at the size
 * this screen needs, so stepping through a gallery feels instant.
 */
function preloadNeighbours() {
	if ( ! hasSet() ) {
		return;
	}

	[ 1, -1 ].forEach( ( offset ) => {
		const index = wrapIndex( current.index + offset );

		if ( index === null || index === current.index ) {
			return;
		}

		const trigger = current.items[ index ];
		const preload = new window.Image();
		const rect = fitRect( {
			size: naturalSize( trigger, trigger.querySelector( 'img' ) ),
		} );

		preload.sizes = sizes( rect.width );

		const srcset = srcsetFor( trigger );

		if ( srcset ) {
			preload.srcset = srcset;
		}

		preload.src = trigger.href;
	} );
}

function wrapIndex( index ) {
	const total = current.items.length;

	if ( index >= 0 && index < total ) {
		return index;
	}

	return settings.loop ? ( index + total ) % total : null;
}

function step( offset, dragged = 0 ) {
	if ( ! current ) {
		return;
	}

	const index = wrapIndex( current.index + offset );

	if ( index !== null ) {
		go( index, offset, dragged );
	}
}

function go( index, direction = 0, dragged = 0 ) {
	if ( ! current || busy || index === current.index ) {
		return;
	}

	const forward = direction || ( index > current.index ? 1 : -1 );

	show( index );
	updateHash();

	if ( animationType() !== 'none' ) {
		const shift = 40 * forward * ( isRtl ? -1 : 1 );
		const from = `translateX(${ dragged || shift }px)`;

		ui.stage.animate(
			reducedMotion.matches
				? [ { opacity: 0 }, { opacity: 1 } ]
				: [
						{ opacity: 0, transform: from },
						{ opacity: 1, transform: 'none' },
					],
			{ duration: 200, easing: EASING }
		);
	}

	scheduleSlideshow();
}

/* Deep links ----------------------------------------------------------- */

function hashFor( trigger ) {
	return settings.deep_link && trigger.dataset.swigId
		? `#swig-${ trigger.dataset.swigId }`
		: '';
}

function cleanUrl() {
	return window.location.href.replace( HASH, '' );
}

/*
 * Opening adds one history entry, so the phone's Back button closes the
 * lightbox, and closing goes back over it. Every write keeps the state
 * other scripts store on the entry. Core's interactive blocks reload the
 * page on Back or Forward when theirs is missing.
 */

function updateHash() {
	const hash = hashFor( current.trigger );

	if ( hash ) {
		window.history.replaceState( window.history.state, '', hash );
	}
}

/**
 * Goes back one entry. The popstate listener then calls arrived().
 */
function goBack() {
	leaving = { x: window.scrollX, y: window.scrollY };
	window.history.back();
}

/**
 * The step back of goBack() is done: the page goes back to where it was,
 * or on to a caption's anchor, and a lightbox opened again meanwhile gets
 * its entry now.
 */
function arrived() {
	const at = leaving;

	leaving = null;

	// The anchor waits a task: the browser restores the page's scroll
	// position for this step right after popstate.
	if ( followHash ) {
		window.setTimeout( follow );
	} else {
		keepScroll( at );
	}

	if ( current ) {
		enterHistory();
	}
}

/**
 * Goes to the anchor a caption link asked for, once the lightbox's own
 * history entry is gone.
 */
function follow() {
	const hash = followHash;

	followHash = '';
	window.location.hash = hash;
}

/**
 * Puts the page back where it was before the next paint. Chromium scrolls
 * to an anchor in the address when history goes back.
 *
 * @param {{x: number, y: number}} at Scroll position.
 */
function keepScroll( at ) {
	window.requestAnimationFrame( () =>
		window.scrollTo( { left: at.x, top: at.y, behavior: 'instant' } )
	);
}

/**
 * Adds the lightbox's entry, or reuses the one a reload or Forward left.
 */
function enterHistory() {
	let state = window.history.state;
	const hash = hashFor( current.trigger );
	const own = state?.swigLightbox === PAGE;
	// A reload while the lightbox was open left this entry, and the
	// loader now opens its image again from the address.
	const reopened =
		state?.swigLightbox &&
		settings.deep_link &&
		HASH.test( window.location.href );

	if ( own || reopened ) {
		// The address under an entry this page added was kept when it was
		// added. Under one left from before a reload is another page load.
		if ( ! own ) {
			under = null;
		}

		window.history.replaceState( state, '', hash || cleanUrl() );
		return;
	}

	// Any other entry left from before a reload becomes a plain one, and
	// the lightbox adds its own on top, so Back closes it in place.
	const stale = Boolean( state?.swigLightbox );

	if ( stale ) {
		state = plainState( state );
	}

	// A shared link opened this. Clean the address first, so closing lands
	// on the page instead of the link.
	if ( stale || HASH.test( window.location.href ) ) {
		window.history.replaceState( state, '', cleanUrl() );
	}

	// The address the entry under the lightbox's has.
	under = window.location.href;
	window.history.pushState(
		{ ...state, swigLightbox: PAGE },
		'',
		hash || undefined
	);
}

/**
 * Removes the lightbox's entry after a close that did not come from Back.
 */
function leaveHistory() {
	const state = window.history.state;

	if ( state?.swigLightbox === PAGE ) {
		goBack();
	} else if ( state?.swigLightbox ) {
		// Added before a reload. Going back would load the page again, so
		// the entry becomes a plain one.
		window.history.replaceState( plainState( state ), '', cleanUrl() );
	}
}

/**
 * A history state without the lightbox's flag.
 *
 * @param {Object} state History state.
 * @return {Object|null} The other scripts' state, or null.
 */
function plainState( state ) {
	const rest = { ...state };

	delete rest.swigLightbox;

	return Object.keys( rest ).length ? rest : null;
}

/* Scroll lock and animation -------------------------------------------- */

function lockScroll() {
	const root = document.documentElement;

	lockedStyles = {
		overflow: root.style.overflow,
		scrollbarGutter: root.style.scrollbarGutter,
	};

	// The page cannot scroll while locked, so this is where it stays.
	scrollAt = { x: window.scrollX, y: window.scrollY };

	// Keeping the gutter stops the page from shifting sideways.
	root.style.scrollbarGutter = 'stable';
	root.style.overflow = 'hidden';
}

function unlockScroll() {
	if ( lockedStyles ) {
		Object.assign( document.documentElement.style, lockedStyles );
		lockedStyles = null;
	}
}

function animationType() {
	if ( settings.animation === 'none' ) {
		return 'none';
	}

	// No movement for people who asked for less motion. A fade is fine.
	if ( reducedMotion.matches || settings.animation === 'fade' ) {
		return 'fade';
	}

	return 'zoom';
}

/**
 * Keyframes that move the stage between the page image and its lightbox spot.
 *
 * @param {DOMRect|null} rect Page image box in the window.
 * @param {Object}       to   Stage box.
 * @return {Array|null} Keyframes, or null when the page image is off screen.
 */
function zoomFrames( rect, to ) {
	const view = viewport();
	const corner = rect && inDialog( rect.left, rect.top );
	const from = rect && {
		left: corner.x,
		top: corner.y,
		right: corner.x + rect.width,
		bottom: corner.y + rect.height,
		width: rect.width,
		height: rect.height,
	};

	if (
		! from ||
		! from.width ||
		from.bottom < 0 ||
		from.top > view.height ||
		from.right < 0 ||
		from.left > view.width
	) {
		return null;
	}

	const scale = from.width / to.width;
	const x = from.left + from.width / 2 - ( to.left + to.width / 2 );
	const y = from.top + from.height / 2 - ( to.top + to.height / 2 );

	return [
		{ transform: `translate(${ x }px, ${ y }px) scale(${ scale })` },
		{ transform: 'none' },
	];
}

function play( reverse ) {
	const type = animationType();

	if ( type === 'none' ) {
		return Promise.resolve( [] );
	}

	const { dialog, backdrop, stage } = ui;
	const timing = {
		duration: type === 'zoom' ? DURATION : 200,
		easing: EASING,
		direction: reverse ? 'reverse' : 'normal',
		fill: 'both',
	};

	// After a swipe down the stage is already moved. Fade from there
	// instead of jumping back to the middle first.
	const moved = reverse && stage.style.transform;
	const frames =
		type === 'zoom' && ! moved
			? zoomFrames(
					current.thumb && current.thumb.getBoundingClientRect(),
					stageRect
				)
			: null;
	const fallback = moved
		? [
				{ opacity: 0, transform: stage.style.transform },
				{ opacity: 1, transform: stage.style.transform },
			]
		: [
				{
					opacity: 0,
					// No movement at all for people who asked for less.
					transform: reducedMotion.matches ? 'none' : 'scale(0.96)',
				},
				{ opacity: 1, transform: 'none' },
			];
	const backdropTo = reverse
		? parseFloat( backdrop.style.opacity ) || OPACITY
		: OPACITY;
	const chrome = dialog.querySelectorAll(
		'.swig-lb__toolbar, .swig-lb__prev, .swig-lb__next, .swig-lb__counter, .swig-lb__bottom'
	);

	const animations = [
		backdrop.animate( [ { opacity: 0 }, { opacity: backdropTo } ], timing ),
		stage.animate( frames || fallback, timing ),
		...[ ...chrome ].map( ( node ) =>
			node.animate( [ { opacity: 0 }, { opacity: 1 } ], timing )
		),
	];

	// Background tabs pause the finished promise, so a timer backs it up.
	// Without it the lightbox could stay stuck open or closed.
	return Promise.race( [
		Promise.all( animations.map( ( item ) => item.finished ) ).catch(
			() => {}
		),
		new Promise( ( resolve ) =>
			window.setTimeout( resolve, timing.duration + 50 )
		),
	] ).then( () => animations );
}

/* Open and close ------------------------------------------------------- */

/**
 * @param {HTMLElement} trigger The clicked trigger link.
 */
function open( trigger ) {
	if ( busy || current ) {
		return;
	}

	ui = ui || build();

	const items = itemsFor( trigger );

	current = { items, index: -1 };
	busy = true;
	lastPointer = '';

	setPlaying( false );
	fullscreenLabel();
	buildThumbs();
	lockScroll();
	// Placed first, so focusing the close button does not pan a pinch
	// zoomed page.
	placeDialog();
	ui.dialog.showModal();
	show( Math.max( 0, items.indexOf( trigger ) ) );

	// The phone's Back button closes the lightbox instead of leaving the
	// page. While a step back is still on its way, arrived() does this.
	if ( ! leaving ) {
		enterHistory();
	}

	play( false ).then( ( animations ) => {
		animations.forEach( ( item ) => item.cancel() );
		busy = false;

		// A close asked for during the opening animation runs now.
		if ( pendingHide !== null ) {
			const fromHistory = pendingHide;
			pendingHide = null;
			hide( fromHistory );
		}
	} );
}

/**
 * Opens the image a shared link points to, if it is on this page.
 *
 * @return {boolean} True when an image was opened.
 */
function openFromHash() {
	const match = HASH.exec( window.location.href );
	const trigger =
		match &&
		[
			...document.querySelectorAll(
				`${ TRIGGER }[data-swig-id="${ match[ 1 ] }"]`
			),
		].find( isOwnTrigger );

	if ( trigger ) {
		open( trigger );
	}

	return Boolean( trigger );
}

function hide( fromHistory = false ) {
	if ( ! current ) {
		return;
	}

	if ( busy ) {
		pendingHide = pendingHide || fromHistory;
		return;
	}

	busy = true;
	setPlaying( false );
	resetZoom( false );

	// A tap's click arrives after the lightbox may be gone. It, and a quick
	// second tap, must not reach the page: on the backdrop, the close
	// button or after a swipe. Esc and Back clear lastPointer first.
	if ( lastPointer === 'touch' || lastPointer === 'pen' ) {
		swallowClicks();
	}

	const { dialog, stage, placeholder, image, backdrop } = ui;
	const { trigger } = current;

	// Leave full screen only when the lightbox turned it on, not when the
	// page was already full screen before.
	if ( ownFullscreen && document.fullscreenElement ) {
		document.exitFullscreen().catch( () => {} );
	}

	// A carousel brings this image's slide into view first, so the image
	// shrinks back to a visible spot.
	trigger.dispatchEvent(
		new window.CustomEvent( 'swig:reveal', { bubbles: true } )
	);

	// The page brings it into view too, so keyboard focus never comes
	// back off screen. Back keeps this spot rather than the old one.
	const box = trigger.getBoundingClientRect();

	if (
		box.bottom < 0 ||
		box.top > window.innerHeight ||
		box.right < 0 ||
		box.left > window.innerWidth
	) {
		trigger.scrollIntoView( {
			block: 'nearest',
			inline: 'nearest',
			behavior: 'instant',
		} );

		if ( scrollAt ) {
			scrollAt.x = window.scrollX;
			scrollAt.y = window.scrollY;
		}
	}

	play( true ).then( () => {
		dialog.close();
		unlockScroll();

		image.removeAttribute( 'srcset' );
		image.removeAttribute( 'src' );
		placeholder.removeAttribute( 'src' );
		stage.style.transform = '';
		backdrop.style.opacity = '';
		dialog
			.getAnimations( { subtree: true } )
			.forEach( ( item ) => item.cancel() );

		current = null;
		busy = false;
		pendingHide = null;

		trigger.focus( { preventScroll: true } );

		// A lightbox reopened during a step back never got its own entry,
		// and the step back already removes the old one.
		if ( ! fromHistory && ! leaving ) {
			leaveHistory();
		}

		// With no step back under way, a caption's anchor link goes now.
		if ( followHash && ! leaving ) {
			follow();
		}
	} );
}

window.swigLightbox = { open, openFromHash, close: hide };
