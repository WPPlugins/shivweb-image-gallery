/**
 * Reads the plugin settings the server prints in the footer.
 *
 * Only the plugin's own script element counts. Looking the block up by its
 * ID alone would let anyone who can write a post plant a fake one, because
 * WordPress keeps the id attribute on ordinary tags. It never lets a user
 * without the unfiltered_html capability save a script element.
 */

const SELECTOR = 'script#swig-config[type="application/json"]';

function isObject( value ) {
	return (
		typeof value === 'object' && value !== null && ! Array.isArray( value )
	);
}

function group( value ) {
	return isObject( value ) ? value : {};
}

// The real block prints last, in the footer.
function configNode() {
	const nodes = document.querySelectorAll( SELECTOR );

	return nodes[ nodes.length - 1 ];
}

/**
 * The settings as printed, unchecked, for the loader, which needs only two
 * of them: the file addresses, which go through safeUrl(), and whether
 * shared links are on, which only needs to be truthy.
 *
 * @return {unknown} Parsed settings, {} when broken, or null while the
 *                   settings block is not on the page.
 */
export function parseConfig() {
	const node = configNode();

	if ( ! node ) {
		return null;
	}

	try {
		return JSON.parse( node.textContent );
	} catch {
		// Broken settings count as empty settings.
		return {};
	}
}

/**
 * @return {Object|null} Settings with the lightbox, assets and i18n groups,
 *                       or null while the settings block is not on the page.
 */
export function readConfig() {
	const node = configNode();

	if ( ! node ) {
		return null;
	}

	let data = null;

	try {
		data = JSON.parse( node.textContent );
	} catch {
		// Broken settings count as empty settings.
	}

	data = group( data );

	// Labels are used as text, so anything that is not text is dropped.
	const i18n = {};
	const labels = group( data.i18n );

	Object.keys( labels ).forEach( ( key ) => {
		if ( typeof labels[ key ] === 'string' ) {
			i18n[ key ] = labels[ key ];
		}
	} );

	return {
		lightbox: group( data.lightbox ),
		assets: group( data.assets ),
		i18n,
	};
}

/**
 * A file address the page may load, or an empty string. Only web addresses
 * pass. The host is not checked, because CDN plugins rewrite it.
 *
 * @param {unknown} value Address from the settings.
 * @return {string} Absolute http or https address, or ''.
 */
export function safeUrl( value ) {
	if ( typeof value !== 'string' || value === '' ) {
		return '';
	}

	try {
		const url = new URL( value, window.location.href );

		return url.protocol === 'http:' || url.protocol === 'https:'
			? url.href
			: '';
	} catch {
		return '';
	}
}

/**
 * Whether a lightbox link was printed by the plugin. Each render gives its
 * links a random key and prints the same key on its settings block, and
 * after post content, as a JSON script element. An Author can copy the
 * link markup but cannot write a script element, and cannot know the key
 * of a future render.
 *
 * @param {Element} link Link with the lightbox marker.
 * @return {boolean} True for the plugin's own links.
 */
export function isOwnTrigger( link ) {
	const key = link.getAttribute( 'data-swig-lightbox' );

	return (
		/^\w+$/.test( key ) &&
		!! document.querySelector(
			`script[type="application/json"][data-swig-key="${ key }"]`
		)
	);
}
