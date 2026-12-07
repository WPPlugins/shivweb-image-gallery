/**
 * Lightbox loader.
 *
 * This is the only script that loads with the page. It uses one listener per
 * event on the document, so it needs no setup per image and still works when
 * an optimization plugin runs it late or images are added after load.
 *
 * The full lightbox downloads on the first sign of intent (hover, touch or
 * keyboard focus on an image) and opens on click. Every trigger is a real
 * link to the full size image, so if the lightbox cannot load, the click
 * falls back to opening the image file.
 */

import { isOwnTrigger, parseConfig, safeUrl } from '../shared/config';

// The server prints triggers on links only, and strips copies from saved content.
const TRIGGER = 'a[data-swig-lightbox]';

let config = null;
let loading = null;
let pending = null;
let pendingStyle = '';
let timer = 0;

function getConfig() {
	// Not kept while the settings block is missing, so a loader that an
	// optimization plugin runs early still finds it on the next call.
	if ( ! config ) {
		config = parseConfig();
	}

	// Unchecked: the file addresses go through safeUrl(), and deep_link
	// only needs to be truthy.
	return config || {};
}

function findTrigger( event ) {
	// Text nodes and the document have no closest().
	const link =
		typeof event.target.closest === 'function'
			? event.target.closest( TRIGGER )
			: null;

	return link && isOwnTrigger( link ) ? link : null;
}

/**
 * Adds a file to the page.
 *
 * @param {string} tag   'script' or 'link'.
 * @param {Object} props Its properties.
 * @return {Promise} Settles when the file has loaded or failed.
 */
function add( tag, props ) {
	return new Promise( ( resolve, reject ) =>
		document.head.appendChild(
			Object.assign( document.createElement( tag ), props, {
				onload: resolve,
				onerror: reject,
			} )
		)
	);
}

function load() {
	if ( loading ) {
		return loading;
	}

	const assets = getConfig().assets || {};

	// Web addresses only. A data: or javascript: address is never loaded.
	const js = safeUrl( assets.js );
	const css = safeUrl( assets.css );

	// The lightbox opens only once its stylesheet is in too, so it never
	// shows unstyled. A file that fails opens the image file instead.
	loading = js
		? Promise.all( [
				css && add( 'link', { rel: 'stylesheet', href: css } ),
				add( 'script', { src: js, async: true } ),
			] ).then( () => window.swigLightbox || Promise.reject() )
		: Promise.reject();

	// Allow a retry on the next intent if the network failed.
	loading.catch( () => {
		loading = null;
	} );

	return loading;
}

/**
 * Opens the image tapped last, or its file when the lightbox could not
 * load or took too long.
 *
 * @param {Object} [lightbox] The lightbox, once loaded.
 */
function settle( lightbox ) {
	const trigger = pending;

	if ( trigger ) {
		pending = null;
		clearTimeout( timer );
		trigger.style.cssText = pendingStyle;

		// No lightbox, or one that fails to open, falls back to the file.
		try {
			lightbox.open( trigger );
		} catch {
			window.location.href = trigger.href;
		}
	}
}

function onIntent( event ) {
	if ( findTrigger( event ) ) {
		load().catch( () => {} );
	}
}

function onClick( event ) {
	const trigger = findTrigger( event );

	// Leave modified clicks alone so "open in new tab" keeps working.
	if (
		! trigger ||
		event.defaultPrevented ||
		event.button !== 0 ||
		event.metaKey ||
		event.ctrlKey ||
		event.shiftKey ||
		event.altKey
	) {
		return;
	}

	event.preventDefault();

	// Show that the tap was heard while the lightbox downloads. A later
	// tap on another image wins, and a stalled download gives up.
	if ( pending ) {
		pending.style.cssText = pendingStyle;
	}

	pending = trigger;
	pendingStyle = trigger.style.cssText;
	trigger.style.cursor = 'progress';
	trigger.style.opacity = 0.6;
	clearTimeout( timer );
	timer = setTimeout( settle, 8000 );
	load().then( settle, () => settle() );
}

// A shared link to one image opens it straight away.
function openShared() {
	if (
		/#swig-\d+$/.test( window.location.href ) &&
		getConfig().lightbox?.deep_link
	) {
		load()
			.then( ( lightbox ) => lightbox.openFromHash() )
			.catch( () => {} );
	}
}

// An optimization plugin can move the loader into the head, where it runs
// before the settings in the footer are on the page.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', openShared );
} else {
	openShared();
}

document.addEventListener( 'pointerover', onIntent, { passive: true } );
document.addEventListener( 'touchstart', onIntent, { passive: true } );
document.addEventListener( 'focusin', onIntent );
document.addEventListener( 'click', onClick );
