/**
 * Where a dragged item lands relative to a target: the middle half of a
 * container means "inside", otherwise before/after by pointer height.
 *
 * @param {boolean} canInside Whether the target accepts children.
 * @param {number}  y         Pointer position within the target, 0–1.
 * @return {string} before | after | inside
 */
export function dropPosition( canInside, y ) {
	if ( canInside && y > 0.25 && y < 0.75 ) {
		return 'inside';
	}
	return y < 0.5 ? 'before' : 'after';
}
