module.exports = {
	root: true,
	extends: [ 'plugin:@wordpress/eslint-plugin/recommended' ],
	globals: { window: 'readonly', document: 'readonly' },
	rules: {
		// Component props are documented by name and usage; per-param JSDoc adds noise.
		'jsdoc/require-param': 'off',
	},
	overrides: [
		{
			files: [ 'tests/js/**/*.js', 'tests/js/**/*.ts' ],
			env: { jest: true, node: true },
		},
		{
			// Command-line build scripts report to the terminal.
			files: [ 'bin/**/*.mjs' ],
			env: { node: true },
			parserOptions: { sourceType: 'module', ecmaVersion: 2022 },
			rules: { 'no-console': 'off' },
		},
	],
};
