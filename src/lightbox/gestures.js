/**
 * Turns pointer events into taps, double taps, drags and pinches.
 *
 * Pointer events cover mouse, touch and pen with one code path. This file
 * only recognises gestures. The lightbox decides what each one means.
 */

const MOVE_THRESHOLD = 8;
const DOUBLE_TAP_TIME = 300;
const DOUBLE_TAP_DISTANCE = 30;
const SINGLE_TAP_DELAY = 260;

function distance( a, b ) {
	return Math.hypot( a.x - b.x, a.y - b.y );
}

function middle( a, b ) {
	return { x: ( a.x + b.x ) / 2, y: ( a.y + b.y ) / 2 };
}

/**
 * @param {HTMLElement} element  Element that receives the gestures.
 * @param {Object}      handlers Callbacks: ignore, tap, doubleTap,
 *                               waitForDoubleTap, pan, panEnd, pinchStart,
 *                               pinch, pinchEnd.
 */
export function gestures( element, handlers ) {
	const pointers = new Map();
	let start = null;
	let pinch = null;
	let moved = false;
	let lastTap = null;
	let tapTimer = 0;

	function call( name, ...args ) {
		return handlers[ name ] ? handlers[ name ]( ...args ) : undefined;
	}

	function positions() {
		return [ ...pointers.values() ];
	}

	element.addEventListener( 'pointerdown', ( event ) => {
		const ignored = call( 'ignore', event.target );

		if (
			event.pointerType === 'mouse' &&
			( event.button !== 0 || ignored )
		) {
			return;
		}

		// A finger on a control or the caption still counts toward a pinch,
		// but never starts a drag or a tap of its own.
		pointers.set( event.pointerId, {
			x: event.clientX,
			y: event.clientY,
			target: event.target,
		} );

		if ( pointers.size === 1 ) {
			start = ignored
				? null
				: {
						x: event.clientX,
						y: event.clientY,
						time: event.timeStamp,
						type: event.pointerType,
						target: event.target,
					};
			moved = false;
		} else if ( pointers.size === 2 ) {
			const [ a, b ] = positions();
			const center = middle( a, b );

			pinch = { distance: distance( a, b ) || 1 };
			start = null;
			call( 'pinchStart', center.x, center.y, [ a.target, b.target ] );
		}
	} );

	element.addEventListener( 'pointermove', ( event ) => {
		if ( ! pointers.has( event.pointerId ) ) {
			return;
		}

		pointers.get( event.pointerId ).x = event.clientX;
		pointers.get( event.pointerId ).y = event.clientY;

		if ( pinch && pointers.size >= 2 ) {
			const [ a, b ] = positions();
			const center = middle( a, b );

			call(
				'pinch',
				distance( a, b ) / pinch.distance,
				center.x,
				center.y
			);
			return;
		}

		if ( ! start ) {
			return;
		}

		const dx = event.clientX - start.x;
		const dy = event.clientY - start.y;

		if ( ! moved && Math.hypot( dx, dy ) > MOVE_THRESHOLD ) {
			moved = true;
			// Capture only once it is a drag, so plain clicks keep their
			// real target.
			try {
				element.setPointerCapture( event.pointerId );
			} catch {
				// The pointer is already gone. The drag still works without it.
			}
		}

		if ( moved ) {
			call( 'pan', dx, dy, start.type );
		}
	} );

	function finish( event, cancelled ) {
		if ( ! pointers.has( event.pointerId ) ) {
			return;
		}

		pointers.delete( event.pointerId );

		if ( pinch ) {
			if ( pointers.size < 2 ) {
				pinch = null;
				call( 'pinchEnd' );
			}
			return;
		}

		if ( ! start ) {
			return;
		}

		const begin = start;
		const dx = event.clientX - begin.x;
		const dy = event.clientY - begin.y;
		const time = Math.max( 1, event.timeStamp - begin.time );

		start = null;

		if ( moved || cancelled ) {
			call( 'panEnd', dx, dy, dx / time, dy / time );
			return;
		}

		const point = { x: event.clientX, y: event.clientY };

		if (
			lastTap &&
			event.timeStamp - lastTap.time < DOUBLE_TAP_TIME &&
			distance( point, lastTap ) < DOUBLE_TAP_DISTANCE
		) {
			window.clearTimeout( tapTimer );
			lastTap = null;
			call( 'doubleTap', point.x, point.y, begin.target, begin.type );
			return;
		}

		lastTap = { ...point, time: event.timeStamp };

		// Wait for a possible second tap only when a double tap means
		// something, so plain taps stay instant.
		if ( call( 'waitForDoubleTap', begin.type, begin.target ) ) {
			tapTimer = window.setTimeout(
				() => call( 'tap', point.x, point.y, begin.target, begin.type ),
				SINGLE_TAP_DELAY
			);
		} else {
			call( 'tap', point.x, point.y, begin.target, begin.type );
		}
	}

	element.addEventListener( 'pointerup', ( event ) =>
		finish( event, false )
	);
	element.addEventListener( 'pointercancel', ( event ) =>
		finish( event, true )
	);
}
