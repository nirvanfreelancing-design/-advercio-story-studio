/**
 * REST client for advercio-story-studio/v1.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

export const config = window.advercioStoryStudio || {};
const NS = config.namespace || 'advercio-story-studio/v1';

export function request( path, options = {} ) {
	return apiFetch( { path: `/${ NS }${ path }`, ...options } );
}

export const get = ( path, query ) => {
	const qs = query
		? '?' +
		  new URLSearchParams(
				Object.entries( query ).filter(
					( [ , v ] ) => v !== undefined && v !== null && v !== ''
				)
		  ).toString()
		: '';
	return request( path + ( qs === '?' ? '' : qs ) );
};
export const post = ( path, data ) => request( path, { method: 'POST', data } );
export const put = ( path, data ) => request( path, { method: 'PUT', data } );
export const del = ( path ) => request( path, { method: 'DELETE' } );

/** Multipart upload (FormData) through apiFetch so the nonce is attached. */
export const upload = ( path, file, fields = {} ) => {
	const body = new window.FormData();
	body.append( 'file', file );
	Object.entries( fields ).forEach( ( [ k, v ] ) => body.append( k, v ) );
	return request( path, { method: 'POST', body } );
};

export function errorMessage( error ) {
	if ( ! error ) {
		return '';
	}
	if ( typeof error === 'string' ) {
		return error;
	}
	return (
		error.message ||
		__( 'Something went wrong. Please try again.', 'advercio-story-studio' )
	);
}

/** Validation report attached to a REST error, if any. */
export function errorReport( error ) {
	return error?.data?.validation || null;
}

/** Admin URL for a Story Studio view. */
export function viewUrl( view, params = {} ) {
	const page =
		view === 'dashboard'
			? 'advercio-story-studio'
			: `advercio-story-studio-${ view }`;
	const qs = new URLSearchParams( { page, ...params } );
	return `${ config.adminUrl || 'admin.php' }?${ qs.toString() }`;
}

export function queryParam( name ) {
	return new URLSearchParams( window.location.search ).get( name );
}
