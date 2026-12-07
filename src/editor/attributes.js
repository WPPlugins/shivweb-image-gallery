/**
 * Registers the plugin's attributes on core/image and core/gallery.
 *
 * The list comes from the server, which registers the same attributes in
 * PHP, so the two can never differ. The server's own list reaches only the
 * current version of each block. This filter also runs for every older
 * version core keeps to upgrade saved content, so a block upgraded on load
 * keeps the plugin's attributes.
 */

import { addFilter } from '@wordpress/hooks';

const ATTRIBUTES = window.swigEditor?.attributes || {};

addFilter(
	'blocks.registerBlockType',
	'shivweb-image-gallery/attributes',
	( settings, name ) =>
		ATTRIBUTES[ name ]
			? {
					...settings,
					attributes: {
						...settings.attributes,
						...ATTRIBUTES[ name ],
					},
				}
			: settings
);
