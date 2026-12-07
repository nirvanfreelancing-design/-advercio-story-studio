import { __ } from '@wordpress/i18n';

/** Mirrors TemplateValidator::CATEGORIES. */
export const CATEGORIES = [
	{
		value: 'documentary',
		label: __( 'Documentary', 'advercio-story-studio' ),
	},
	{ value: 'historical', label: __( 'Historical', 'advercio-story-studio' ) },
	{
		value: 'investigative',
		label: __( 'Investigative', 'advercio-story-studio' ),
	},
	{
		value: 'photo-essay',
		label: __( 'Photo essay', 'advercio-story-studio' ),
	},
	{ value: 'biography', label: __( 'Biography', 'advercio-story-studio' ) },
	{
		value: 'visual-explainer',
		label: __( 'Visual explainer', 'advercio-story-studio' ),
	},
	{
		value: 'special-report',
		label: __( 'Special report', 'advercio-story-studio' ),
	},
	{ value: 'general', label: __( 'General', 'advercio-story-studio' ) },
];

export const categoryLabel = ( v ) =>
	CATEGORIES.find( ( c ) => c.value === v )?.label || v;

export const SOURCE_LABELS = {
	starter: __( 'Starter', 'advercio-story-studio' ),
	custom: __( 'Custom', 'advercio-story-studio' ),
	imported: __( 'Imported', 'advercio-story-studio' ),
	duplicated: __( 'Duplicated', 'advercio-story-studio' ),
};
