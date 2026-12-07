/**
 * Human labels and badge tones for WordPress post statuses.
 */
import { __ } from '@wordpress/i18n';

export const STATUS_TONE = {
	publish: 'success',
	pending: 'warning',
	future: 'info',
};

/**
 * Translated label for a post status.
 *
 * @param {string} status Post status slug.
 * @return {string} Label.
 */
export function statusLabel( status ) {
	const labels = {
		publish: __( 'Published', 'advercio-story-studio' ),
		draft: __( 'Draft', 'advercio-story-studio' ),
		pending: __( 'Pending review', 'advercio-story-studio' ),
		future: __( 'Scheduled', 'advercio-story-studio' ),
		private: __( 'Private', 'advercio-story-studio' ),
		trash: __( 'Trash', 'advercio-story-studio' ),
	};
	return labels[ status ] || status;
}
