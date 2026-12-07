/**
 * Stylelint: WordPress SCSS rules.
 *
 * no-descending-specificity is off because the admin stylesheet is organised
 * by component; the rule compares selectors from unrelated components (for
 * example `.ass-list li` and `.ass-layers li`) that never match the same
 * element, so its reports are ordering noise rather than real overrides.
 */
module.exports = {
	extends: './node_modules/@wordpress/scripts/config/.stylelintrc.json',
	rules: {
		'no-descending-specificity': null,
	},
};
