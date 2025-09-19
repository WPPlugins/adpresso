// Import the default webpack configuration from @wordpress/scripts
const defaultConfig = require('@wordpress/scripts/config/webpack.config');

// Import the path utility from Node.js
const path = require('path');

// --- Configuration for the Ad Inserter Gutenberg Block ---
const adInserterBlockConfig = {
	...defaultConfig, // Start with the default WordPress config
	entry: {
		index: path.resolve(process.cwd(), 'admin/assets/block/src', 'index.js'),
	},
	output: {
		...defaultConfig.output,
		// Set the output path specifically for this block
		path: path.resolve(process.cwd(), 'admin/assets/block/build'),
	},
};

// --- Configuration for the main React List Table App ---
const reactAppConfig = {
	...defaultConfig,
	entry: {
		index: path.resolve(process.cwd(), 'admin/assets/app/src', 'index.js'),
	},
	output: {
		...defaultConfig.output,
		// Set the output path specifically for this app
		path: path.resolve(process.cwd(), 'admin/assets/app/build'),
	},
};

// --- Configuration for the Gutenberg Editor (if it's a separate bundle) ---
// You mentioned this directory, so I am including it here.
// If it's not a separate entry point, you can remove this object.
const gutenbergEditorConfig = {
	...defaultConfig,
	entry: {
		index: path.resolve(process.cwd(), 'admin/assets/gutenberg-editor/src', 'index.js'),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve(process.cwd(), 'admin/assets/gutenberg-editor/build'),
	},
};
const conditionBuilderConfig = {
	...defaultConfig,
	entry: {
		index: path.resolve(process.cwd(), 'admin/assets/condition-builder/src', 'index.js'),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve(process.cwd(), 'admin/assets/condition-builder/build'),
	},
};


// Export an array of configuration objects.
// Webpack will run a separate build process for each one.
module.exports = [
	adInserterBlockConfig,
	reactAppConfig,
	gutenbergEditorConfig,
	conditionBuilderConfig,
	// Add other build configurations here if needed in the future
];
