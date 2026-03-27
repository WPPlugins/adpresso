// Import the default webpack configuration from @wordpress/scripts
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const MiniCssExtractPlugin = require( 'mini-css-extract-plugin' );
const CssMinimizerPlugin = require( 'css-minimizer-webpack-plugin' );
const RemoveEmptyScriptsPlugin = require( 'webpack-remove-empty-scripts' );
// Import the path utility from Node.js
const path = require( 'path' );
const isProd = process.env.NODE_ENV === 'production';

// --- Configuration for the Ad Inserter Gutenberg Block ---
const adInserterBlockConfig = {
	...defaultConfig, // Start with the default WordPress config
	entry:  {
		index: path.resolve( process.cwd(), 'admin/assets/block/src', 'index.js' )
	},
	output: {
		...defaultConfig.output,
		// Set the output path specifically for this block
		path: path.resolve( process.cwd(), 'admin/assets/block/build' )
	}
};

// --- Configuration for the main React List Table App ---
const reactAppConfig = {
	...defaultConfig,
	entry:  {
		index: path.resolve( process.cwd(), 'admin/assets/app/src', 'index.js' )
	},
	output: {
		...defaultConfig.output,
		// Set the output path specifically for this app
		path: path.resolve( process.cwd(), 'admin/assets/app/build' )
	}
};

// --- Configuration for the Gutenberg Editor (if it's a separate bundle) ---
// You mentioned this directory, so I am including it here.
// If it's not a separate entry point, you can remove this object.
const gutenbergEditorConfig = {
	...defaultConfig,
	entry:  {
		index: path.resolve( process.cwd(), 'admin/assets/gutenberg-editor/src', 'index.js' )
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( process.cwd(), 'admin/assets/gutenberg-editor/build' )
	}
};
const conditionBuilderConfig = {
	...defaultConfig,
	entry:  {
		index: path.resolve( process.cwd(), 'admin/assets/condition-builder/src', 'index.js' )
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( process.cwd(), 'admin/assets/condition-builder/build' )
	}
};
const modalConfig = {
	...defaultConfig,
	entry:  {
		index: path.resolve( process.cwd(), 'admin/assets/modal/src', 'index.js' )
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( process.cwd(), 'admin/assets/modal/build' )
	}
};
const headerConfig = {
	...defaultConfig,
	entry:  {
		index: path.resolve( process.cwd(), 'admin/assets/header/src', 'index.js' )
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( process.cwd(), 'admin/assets/header/build' )
	}
};
const globalSearchConfig = {
	...defaultConfig,
	entry:  {
		index: path.resolve( process.cwd(), 'admin/assets/global-search/src', 'GlobalSearch.js' )
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( process.cwd(), 'admin/assets/global-search/build' )
	}
};
const statisticConfig = {
	...defaultConfig,
	entry:  {
		index: path.resolve( process.cwd(), 'modules/tracking/assets/src', 'index.js' )
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( process.cwd(), 'modules/tracking/assets/build' )
	}
};

const adminStyleConfig = {
	...defaultConfig,
	entry:        {
		'admin-styles': path.resolve( process.cwd(), 'admin/assets/src/index.js' )
	},
	output:       {
		path:     path.resolve( process.cwd(), 'admin/assets/styles/build' ),
		filename: '[name].js', // wird entfernt (siehe RemoveEmptyScriptsPlugin)
		clean:    true
	},
	module:       {
		rules: [
			// existierende JS-Regeln beibehalten
			{
				test: /\.s?css$/i,
				use:  [
					MiniCssExtractPlugin.loader,
					{loader: 'css-loader', options: {sourceMap: !isProd}},
					{
						loader:  'postcss-loader',
						options: {
							sourceMap:      !isProd,
							postcssOptions: {plugins: [require( 'autoprefixer' )]}
						}
					},
					{loader: 'sass-loader', options: {sourceMap: !isProd}}
				]
			}
		]
	},
	plugins:      [
		new RemoveEmptyScriptsPlugin(),
		new MiniCssExtractPlugin( {filename: '[name].css'} )
	],
	optimization: {
		minimizer: [
			'...',                   // bestehende Minimizer
			new CssMinimizerPlugin() // minifiziert CSS in PROD
		]
	},
	devtool:      isProd ? 'source-map' : 'eval-cheap-source-map'
};

const frontendStyleConfig = {
	...defaultConfig,
	entry: {
		'frontend-styles': path.resolve(process.cwd(), 'frontend/assets/css/index.js'),
	},
	output: {
		path: path.resolve(process.cwd(), 'frontend/assets/css/build'),
		filename: '[name].js', // wird entfernt
		clean: true,
	},
	module: {
		rules: [
			{
				test: /\.s?css$/i,
				use: [
					MiniCssExtractPlugin.loader,
					{ loader: 'css-loader', options: { sourceMap: !isProd } },
					{
						loader: 'postcss-loader',
						options: {
							sourceMap: !isProd,
							postcssOptions: { plugins: [require('autoprefixer')] },
						},
					},
					{ loader: 'sass-loader', options: { sourceMap: !isProd } },
				],
			},
		],
	},
	plugins: [
		new RemoveEmptyScriptsPlugin(),
		new MiniCssExtractPlugin({ filename: '[name].css' }),
	],
	optimization: {
		minimizer: ['...', new CssMinimizerPlugin()],
	},
	devtool: isProd ? 'source-map' : 'eval-cheap-source-map', // oder false, wenn du kein JS-File in Dev willst
};

// Export an array of configuration objects.
// Webpack will run a separate build process for each one.
module.exports = [
	adInserterBlockConfig,
	reactAppConfig,
	gutenbergEditorConfig,
	conditionBuilderConfig,
	modalConfig,
	headerConfig,
	globalSearchConfig,
	statisticConfig,
	adminStyleConfig,
	frontendStyleConfig,
];
