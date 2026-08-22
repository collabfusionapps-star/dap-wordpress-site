/* eslint-env node */
/* eslint-disable @typescript-eslint/no-var-requires */

const path = require( 'path' );
const MiniCssExtractPlugin = require( 'mini-css-extract-plugin' );
const CssMinimizerPlugin = require( 'css-minimizer-webpack-plugin' );
const { WebpackManifestPlugin } = require( 'webpack-manifest-plugin' );

const isProduction = process.env.NODE_ENV === 'production' || process.argv.includes( '--mode=production' );

/**
 * Webpack configuration for Modern WordPress Theme.
 *
 * - Entry points: app (frontend), admin (WP admin), editor (block editor)
 * - Output: hashed filenames in /dist/ with manifest.json
 * - CSS: Tailwind via PostCSS, extracted to separate files
 * - JS: Babel transpilation with @babel/preset-env
 */
module.exports = {
	mode: isProduction ? 'production' : 'development',
	devtool: isProduction ? false : 'eval-source-map',

	entry: {
		app: './src/js/app.js',
		admin: './src/js/admin.js',
		editor: './src/css/editor.css',
	},

	output: {
		path: path.resolve( __dirname, 'dist' ),
		filename: isProduction ? 'js/[name].[contenthash:8].js' : 'js/[name].js',
		chunkFilename: isProduction ? 'js/[id].[contenthash:8].js' : 'js/[id].js',
		clean: true,
	},

	module: {
		rules: [
			{
				test: /\.js$/,
				exclude: /node_modules/,
				use: {
					loader: 'babel-loader',
					options: {
						presets: [ '@babel/preset-env' ],
					},
				},
			},
			{
				test: /\.css$/,
				use: [
					MiniCssExtractPlugin.loader,
					{
						loader: 'css-loader',
						options: {
							importLoaders: 1,
							url: false,
						},
					},
					{
						loader: 'postcss-loader',
						options: {
							postcssOptions: {
								// tailwindcss must be called WITH the config object —
								// a bare `require('tailwindcss')` silently falls back to
								// Tailwind's default config (no typography/forms plugins),
								// which is why `@apply ... not-prose` failed to build even
								// though tailwind.config.js correctly registers that plugin.
								plugins: [
									require( 'postcss-import' ),
									require( 'tailwindcss' )( require( './tailwind.config.js' ) ),
									require( 'autoprefixer' ),
								],
							},
						},
					},
				],
			},
		],
	},

	plugins: [
		new MiniCssExtractPlugin( {
			filename: isProduction ? 'css/[name].[contenthash:8].css' : 'css/[name].css',
		} ),
		new WebpackManifestPlugin( {
			fileName: 'manifest.json',
			publicPath: '',
		} ),
	],

	optimization: {
		minimizer: [
			'...', // Default JS minimizer (Terser)
			new CssMinimizerPlugin(),
		],
		splitChunks: {
			cacheGroups: {
				vendor: {
					test: /[\\/]node_modules[\\/]/,
					name: 'vendor',
					chunks: 'all',
					priority: -10,
					reuseExistingChunk: true,
				},
			},
		},
	},

	resolve: {
		alias: {
			'@': path.resolve( __dirname, 'src/js' ),
			'@css': path.resolve( __dirname, 'src/css' ),
		},
	},

	// Performance hints: increase bundle size limits for WordPress themes.
	performance: {
		maxEntrypointSize: 512000,
		maxAssetSize: 512000,
	},
};
