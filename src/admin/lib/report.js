/**
 * Plain-text form of a validation report, for pasting back into an AI
 * assistant or a support ticket.
 *
 * @param {Object} report Report from the REST API ({status, errors, warnings, passed}).
 * @return {string} One line per entry.
 */
export function reportText( report ) {
	if ( ! report ) {
		return '';
	}
	const line = ( level, e ) => `${ level } ${ e.path }: ${ e.message }`;
	return [
		`Validation status: ${ String( report.status ).toUpperCase() }`,
		...( report.errors || [] ).map( ( e ) => line( 'ERROR', e ) ),
		...( report.warnings || [] ).map( ( w ) => line( 'WARNING', w ) ),
	].join( '\n' );
}
