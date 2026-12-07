/**
 * Shared UI pieces.
 */
import { useState } from '@wordpress/element';
import { Button, Notice, Spinner, Modal } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { config, viewUrl } from '../api';
import { reportText } from '../lib/report';

export function Page( { title, subtitle, actions, children, wide } ) {
	return (
		<div className={ 'ass-page' + ( wide ? ' ass-page--wide' : '' ) }>
			<header className="ass-page__header">
				<div>
					<h1 className="ass-page__title">{ title }</h1>
					{ subtitle && (
						<p className="ass-page__subtitle">{ subtitle }</p>
					) }
				</div>
				{ actions && (
					<div className="ass-page__actions">{ actions }</div>
				) }
			</header>
			{ children }
		</div>
	);
}

export function Loading( { label } ) {
	return (
		<div className="ass-loading-state">
			<Spinner /> { label || __( 'Loading…', 'advercio-story-studio' ) }
		</div>
	);
}

export function ErrorNotice( { error, onRetry } ) {
	if ( ! error ) {
		return null;
	}
	return (
		<Notice status="error" isDismissible={ false }>
			{ typeof error === 'string' ? error : error.message }
			{ onRetry && (
				<Button variant="link" onClick={ onRetry }>
					{ __( 'Try again', 'advercio-story-studio' ) }
				</Button>
			) }
		</Notice>
	);
}

export function Empty( { title, children, action } ) {
	return (
		<div className="ass-empty">
			<h2>{ title }</h2>
			{ children && <p>{ children }</p> }
			{ action }
		</div>
	);
}

export function Badge( { tone = 'neutral', children } ) {
	return (
		<span className={ `ass-badge ass-badge--${ tone }` }>{ children }</span>
	);
}

const STATUS_TONE = { pass: 'success', warning: 'warning', error: 'error' };
const STATUS_LABEL = {
	pass: __( 'PASS', 'advercio-story-studio' ),
	warning: __( 'WARNING', 'advercio-story-studio' ),
	error: __( 'ERROR', 'advercio-story-studio' ),
};

/** Validation report: PASS / WARNING / ERROR with details. */
export function Report( { report, compact, showPassed = true } ) {
	const [ open, setOpen ] = useState( ! compact );
	const [ copied, setCopied ] = useState( false );
	if ( ! report ) {
		return null;
	}
	const errors = report.errors || [];
	const warnings = report.warnings || [];
	const passed = report.passed || [];
	return (
		<div className={ `ass-report ass-report--${ report.status }` }>
			<div className="ass-report__head">
				<Badge tone={ STATUS_TONE[ report.status ] }>
					{ STATUS_LABEL[ report.status ] }
				</Badge>
				<span>
					{ sprintf(
						/* translators: 1: errors, 2: warnings, 3: passed checks */
						__(
							'%1$d errors · %2$d warnings · %3$d checks passed',
							'advercio-story-studio'
						),
						errors.length,
						warnings.length,
						passed.length
					) }
				</span>
				{ compact && ( errors.length > 0 || warnings.length > 0 ) && (
					<Button variant="link" onClick={ () => setOpen( ! open ) }>
						{ open
							? __( 'Hide details', 'advercio-story-studio' )
							: __( 'Show details', 'advercio-story-studio' ) }
					</Button>
				) }
				{ ( errors.length > 0 || warnings.length > 0 ) &&
					window.navigator?.clipboard && (
						<Button
							variant="link"
							onClick={ async () => {
								await window.navigator.clipboard.writeText(
									reportText( report )
								);
								setCopied( true );
								window.setTimeout(
									() => setCopied( false ),
									2000
								);
							} }
						>
							{ copied
								? __( 'Copied!', 'advercio-story-studio' )
								: __( 'Copy report', 'advercio-story-studio' ) }
						</Button>
					) }
			</div>
			{ open && (
				<ul className="ass-report__list">
					{ errors.map( ( e, i ) => (
						<li
							key={ 'e' + i }
							className="ass-report__item ass-report__item--error"
						>
							<Badge tone="error">{ STATUS_LABEL.error }</Badge>{ ' ' }
							<code>{ e.path }</code> { e.message }
						</li>
					) ) }
					{ warnings.map( ( w, i ) => (
						<li
							key={ 'w' + i }
							className="ass-report__item ass-report__item--warning"
						>
							<Badge tone="warning">
								{ STATUS_LABEL.warning }
							</Badge>{ ' ' }
							<code>{ w.path }</code> { w.message }
						</li>
					) ) }
					{ showPassed &&
						passed.map( ( p, i ) => (
							<li
								key={ 'p' + i }
								className="ass-report__item ass-report__item--pass"
							>
								<Badge tone="success">
									{ STATUS_LABEL.pass }
								</Badge>{ ' ' }
								{ p }
							</li>
						) ) }
				</ul>
			) }
		</div>
	);
}

/** Button that asks for confirmation in a modal. */
export function ConfirmButton( {
	children,
	title,
	message,
	confirmLabel,
	onConfirm,
	isDestructive,
	...props
} ) {
	const [ open, setOpen ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	return (
		<>
			<Button
				{ ...props }
				isDestructive={ isDestructive }
				onClick={ () => setOpen( true ) }
			>
				{ children }
			</Button>
			{ open && (
				<Modal
					title={ title }
					onRequestClose={ () => setOpen( false ) }
					size="small"
				>
					<p>{ message }</p>
					<div className="ass-modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setOpen( false ) }
						>
							{ __( 'Cancel', 'advercio-story-studio' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive={ isDestructive }
							isBusy={ busy }
							disabled={ busy }
							onClick={ async () => {
								setBusy( true );
								try {
									await onConfirm();
								} finally {
									setBusy( false );
									setOpen( false );
								}
							} }
						>
							{ confirmLabel ||
								__( 'Confirm', 'advercio-story-studio' ) }
						</Button>
					</div>
				</Modal>
			) }
		</>
	);
}

export function LinkButton( { view, params, children, ...props } ) {
	return (
		<Button href={ viewUrl( view, params ) } { ...props }>
			{ children }
		</Button>
	);
}

export const can = ( cap ) => !! config.can?.[ cap ];

export function formatDate( iso ) {
	if ( ! iso ) {
		return '—';
	}
	const d = new Date( iso );
	if ( Number.isNaN( d.getTime() ) ) {
		return iso;
	}
	return d.toLocaleString(
		config.locale ? config.locale.replace( '_', '-' ) : undefined,
		{
			dateStyle: 'medium',
			timeStyle: 'short',
		}
	);
}

/** Download text as a file. */
export function downloadText( filename, text, type = 'application/json' ) {
	const blob = new window.Blob( [ text ], { type } );
	const url = window.URL.createObjectURL( blob );
	const a = document.createElement( 'a' );
	a.href = url;
	a.download = filename;
	document.body.appendChild( a );
	a.click();
	a.remove();
	window.setTimeout( () => window.URL.revokeObjectURL( url ), 1000 );
}
