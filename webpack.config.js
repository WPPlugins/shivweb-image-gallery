/**
 * Extends the default @wordpress/scripts config with named entries.
 * Each entry builds to build/<name>.js plus build/<name>.asset.php.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	entry: {
		loader: './src/loader/index.js',
		lightbox: './src/lightbox/index.js',
		editor: './src/editor/index.js',
		layouts: './src/layouts/index.js',
		'layout-masonry': './src/layout-masonry/index.js',
		'layout-justified': './src/layout-justified/index.js',
		'layout-carousel': './src/layout-carousel/index.js',
		carousel: './src/carousel/index.js',
	},
};
