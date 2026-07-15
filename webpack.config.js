const defaultConfig = require( "@wordpress/scripts/config/webpack.config" );
const path = require( "path" );
const RemoveEmptyScriptsPlugin = require( "webpack-remove-empty-scripts" );
const CopyPlugin = require( 'copy-webpack-plugin' );

module.exports = {
	...defaultConfig,

	entry: {
		'js/frontend': './assets/src/js/frontend.js',
		'js/backend': './assets/src/js/backend.js',
		'js/lemonway-dokan-payment': './assets/src/js/lemonway-dokan-payment.js',
		'js/lemonway-checkout-payment': './assets/src/js/lemonway-checkout-payment.js',

		'css/frontend': './assets/src/sass/frontend.scss',
		'css/backend': './assets/src/sass/backend.scss',
	},

	output: {
		path: path.resolve( __dirname, "assets/public" ),
		clean: true,
	},
	plugins: [
		...defaultConfig.plugins.filter(
			( p ) =>
				p.constructor.name !== "DependencyExtractionWebpackPlugin" // remove asset.php
				&& p.constructor.name !== "RtlCssPlugin"  // remove rtl CSS
		),
		new RemoveEmptyScriptsPlugin(),

		new CopyPlugin( {
			patterns: [
				{
					from: path.resolve( __dirname, 'assets/src/images' ),
					to: 'images',
				},
				{
					from: path.resolve( __dirname, 'assets/src/svg' ),
					to: 'svg',
				},
			],
		} ),
	],
};