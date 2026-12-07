/**
 * Carousel controls.
 *
 * The carousel is a CSS scroll snap track, so swipe, trackpad and keyboard
 * scrolling work without this script. The server prints the arrows, dots,
 * pause button and every label, hidden. This script measures the track,
 * shows the controls that have something to do and moves the track. It
 * reads no settings, so it works the same on a page a Query Loop loads
 * without a reload.
 *
 * One number holds the state: the slide at the start of the view. Arrows,
 * dots, keys and automatic sliding all step from it, never from a rounded
 * scroll position. It follows the track again once a scroll settles.
 */

const PAUSE = 'M8 5v14M16 5v14';
const PLAY = 'M8 5l11 7-11 7z';

// One observer for every track, so all carousels measure first and write
// after, and the page lays out once. A track that left the page is let go.
const observer = new window.ResizeObserver( ( entries, self ) => {
	const carousels = entries
		.map( ( { target } ) =>
			target.isConnected ? target.swig : self.unobserve( target )
		)
		.filter( Boolean );

	carousels.forEach( ( carousel ) => carousel.read() );
	carousels.forEach( ( carousel ) => carousel.write() );
} );

function format( text, one, two ) {
	return String( text ).replace( '%1$s', one ).replace( '%2$s', two );
}

function setup( gallery ) {
	// Only the parts the server printed, never a look-alike in a caption.
	const find = ( selector ) => gallery.querySelector( ':scope>' + selector );
	const track = find( '.swig-viewport>.swig-track' );

	// Set up already. A property, not a class: a Query Loop that goes back
	// to a page rebuilds it from a copy taken after the setup.
	if ( ! track || track.swig ) {
		return;
	}

	const prev = find( '.swig-viewport>.swig-prev' );
	const next = find( '.swig-viewport>.swig-next' );
	const toggle = find( '.swig-dots>.swig-autoplay' );
	const bar = find( '.swig-dots' );
	const list = find( '.swig-dots>.swig-dot-list' );
	const count = find( '.swig-dots>.swig-dot-list>.swig-count' );
	const dots = list ? list.getElementsByClassName( 'swig-dot' ) : [];
	const loop = 'swigLoop' in gallery.dataset;
	const delay = gallery.dataset.swigAutoplay * 1000;
	const rtl = window.getComputedStyle( track ).direction === 'rtl';

	// The slide at the start of the view, and the last measurements.
	let index = 0;
	let m = { step: 1, view: 1, last: 0, pages: 1 };
	let settle = 0;
	let moving = false;
	let again = 0;
	let timer = 0;
	let stopped = false;
	let started = false;

	// Measures the track. While a move the script started is under way,
	// the index stays where it is going. Otherwise it follows the track,
	// also in the middle of a visitor's swipe.
	function read() {
		const slides = track.children;
		const step =
			( slides[ 1 ] &&
				Math.abs( slides[ 1 ].offsetLeft - slides[ 0 ].offsetLeft ) ) ||
			track.clientWidth ||
			1;
		// The view holds a whole number of slides and one gap less than
		// that many steps: add the missing gap and divide.
		const view =
			Math.round(
				( track.clientWidth +
					step -
					( slides[ 0 ]?.offsetWidth || 0 ) ) /
					step
			) || 1;

		m = {
			step,
			view,
			last: Math.max( 0, slides.length - view ),
			pages: Math.ceil( slides.length / view ) || 1,
		};

		if ( ! moving ) {
			index = Math.min(
				m.last,
				Math.round( Math.abs( track.scrollLeft ) / step )
			);
		}
	}

	// Follows the track again once it has stopped moving.
	function wait() {
		clearTimeout( settle );
		settle = setTimeout( () => {
			// WebKit can drop a move asked for just after a trackpad scroll:
			// ask once more.
			if (
				moving &&
				! again &&
				Math.round( Math.abs( track.scrollLeft ) / m.step ) !== index
			) {
				again = 1;
				scroll();
				wait();
				return;
			}

			again = settle = moving = 0;
			read();
			write();
		}, 150 );
	}

	function write() {
		const active = track.ownerDocument.activeElement;
		const many = m.pages > 1;
		const page =
			index < m.last ? Math.floor( index / m.view ) : m.pages - 1;
		// More pages than dots: the list says "3 of 48" instead.
		const counted = m.pages > dots.length;

		if ( bar ) {
			bar.hidden = ! many;
		}

		// Shown only now, after the first measure, so it never adds height
		// to a bar that is about to hide.
		if ( toggle ) {
			toggle.hidden = ! ( delay > 0 );
		}

		// Arrows stay in place and focusable at the ends, only dimmed.
		if ( prev && next ) {
			prev.hidden = next.hidden = ! many;
			prev.setAttribute( 'aria-disabled', ! loop && ! index );
			next.setAttribute( 'aria-disabled', ! loop && index >= m.last );
		}

		if ( list ) {
			list.hidden = ! many;
			[ ...dots ].forEach( ( dot, number ) => {
				dot.hidden = counted || number >= m.pages;
				dot.setAttribute( 'aria-current', number === page );
			} );
		}

		if ( count ) {
			const text = format( count.dataset.swigLabel, page + 1, m.pages );

			count.hidden = ! counted;

			if ( count.textContent !== text ) {
				count.textContent = text;
			}
		}

		// A resize hid the focused dot or arrow: keep focus in the carousel.
		if ( gallery.contains( active ) && active.closest( '[hidden]' ) ) {
			track.focus( { preventScroll: true } );
		}
	}

	// Without instant, the stylesheet decides: smooth, or a jump for
	// visitors who prefer reduced motion.
	function scroll( instant ) {
		track.scrollTo( {
			left: ( rtl ? -index : index ) * m.step,
			behavior: instant ? 'instant' : 'auto',
		} );
	}

	function go( slide, instant ) {
		moving = true;
		index = Math.max( 0, Math.min( slide, m.last ) );
		scroll( instant );
		write();
		wait();
	}

	// One page on or back. From part way along a page, back first goes to
	// its start. Fast clicks step on from where the last one is going.
	function turn( by ) {
		read();

		const { view, last } = m;

		if ( by > 0 ) {
			go(
				index < last
					? ( Math.floor( index / view ) + 1 ) * view
					: ! loop && last
			);
		} else {
			go(
				index ? ( Math.ceil( index / view ) - 1 ) * view : loop && last
			);
		}
	}

	// A slide that gets focus, or whose image the lightbox closes on,
	// comes into view at once, so the closing image flies back to it.
	function reveal( event ) {
		const slide = [ ...track.children ].findIndex( ( node ) =>
			node.contains( event.target )
		);

		if ( slide > -1 ) {
			read();

			if ( slide < index || slide >= index + m.view ) {
				go( slide - ( slide % m.view ), true );
			}
		}
	}

	prev?.addEventListener( 'click', () => turn( -1 ) );
	next?.addEventListener( 'click', () => turn( 1 ) );

	list?.addEventListener( 'click', ( event ) => {
		const dot = [ ...dots ].indexOf( event.target.closest( '.swig-dot' ) );

		if ( dot > -1 ) {
			go( dot * m.view );
		}
	} );

	// Arrow keys move one slide, Home and End to the first and last, the
	// same in every browser. On the track they move the view. On a slide,
	// focus moves to that slide, and the view follows only when it is out
	// of view.
	track.addEventListener( 'keydown', ( event ) => {
		const by = {
			ArrowLeft: rtl ? 1 : -1,
			ArrowRight: rtl ? -1 : 1,
			Home: -1e9,
			End: 1e9,
		}[ event.key ];
		const slides = [ ...track.children ];

		if (
			by &&
			! (
				event.altKey ||
				event.ctrlKey ||
				event.metaKey ||
				event.shiftKey
			)
		) {
			event.preventDefault();
			read();

			if ( event.target === track ) {
				go( index + by );
				return;
			}

			const slide = Math.max(
				0,
				Math.min(
					slides.length - 1,
					slides.findIndex( ( node ) =>
						node.contains( event.target )
					) + by
				)
			);

			if ( slide < index || slide >= index + m.view ) {
				go( slide < index ? slide : slide - m.view + 1 );
			}

			( slides[ slide ].querySelector( '[href]' ) || track ).focus( {
				preventScroll: true,
			} );
		}
	} );

	// A finger or a wheel takes over from a move the script started.
	[ 'touchstart', 'wheel' ].forEach( ( type ) =>
		track.addEventListener( type, () => ( moving = false ), {
			passive: true,
		} )
	);

	// A swipe, a wheel or a move by the script. After the visitor's own,
	// automatic sliding waits its full time again.
	track.addEventListener(
		'scroll',
		() => {
			wait();

			if ( timer && ! moving ) {
				restart();
			}
		},
		{ passive: true }
	);

	gallery.addEventListener( 'focusin', reveal );
	gallery.addEventListener( 'swig:reveal', reveal );

	/* Automatic sliding ------------------------------------------------- */

	function setStopped( value ) {
		stopped = value;
		toggle.setAttribute(
			'aria-label',
			toggle.dataset[ value ? 'swigStart' : 'swigStop' ]
		);
		toggle
			.querySelector( 'path' )
			?.setAttribute( 'd', value ? PLAY : PAUSE );
	}

	function restart() {
		clearInterval( timer );
		timer = setInterval( tick, delay );
	}

	function tick() {
		if ( ! gallery.isConnected ) {
			clearInterval( timer );
			return;
		}

		// Hold still while someone points at, swipes or uses the carousel,
		// unless they started it with the button, and while a lightbox is
		// open.
		if (
			stopped ||
			( settle && ! moving ) ||
			m.pages < 2 ||
			document.hidden ||
			( ! started && gallery.matches( ':hover, :focus-within' ) ) ||
			// The lightbox opens as a modal dialog; a copy in a post never is.
			document.querySelector( 'dialog.swig-lb:modal' )
		) {
			return;
		}

		// At the end it starts again from the first slide, even without loop.
		if ( index < m.last ) {
			turn( 1 );
		} else {
			go( 0 );
		}
	}

	if ( toggle && delay > 0 ) {
		// Devices set to reduce motion never start it on their own.
		setStopped(
			window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
		);

		restart();

		toggle.addEventListener( 'click', () => {
			setStopped( ! stopped );
			started = ! stopped;
			restart();
		} );
	}

	track.swig = { read, write };
	observer.observe( track );
}

// A carousel that fails to set up leaves the others working.
function init() {
	document
		.querySelectorAll( '[data-swig-carousel]' )
		.forEach( ( gallery ) => {
			try {
				setup( gallery );
			} catch {}
		} );
}

function start() {
	init();

	// A Query Loop that changes pages without a reload swaps its content.
	if ( document.querySelector( '[data-wp-router-region]' ) ) {
		new window.MutationObserver( init ).observe( document.body, {
			childList: true,
			subtree: true,
		} );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}
