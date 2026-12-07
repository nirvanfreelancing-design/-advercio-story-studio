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
	],
};
