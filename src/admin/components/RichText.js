/**
 * Minimal rich-text editor (contenteditable). Output is filtered on the
 * server with the same allow-list (wp_kses) used for rendering.
 */
import { useEffect, useRef } from '@wordpress/element';
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const TOOLS = [
	{
		cmd: 'bold',
		icon: 'editor-bold',
		label: __( 'Bold', 'advercio-story-studio' ),
	},
	{
		cmd: 'italic',
		icon: 'editor-italic',
		label: __( 'Italic', 'advercio-story-studio' ),
	},
	{
		cmd: 'formatBlock',
		arg: 'h2',
		icon: 'heading',
		label: __( 'Heading', 'advercio-story-studio' ),
	},
	{
		cmd: 'formatBlock',
		arg: 'h3',
		icon: 'editor-textcolor',
		label: __( 'Sub-heading', 'advercio-story-studio' ),
	},
	{
		cmd: 'formatBlock',
		arg: 'p',
		icon: 'editor-paragraph',
		label: __( 'Paragraph', 'advercio-story-studio' ),
	},
	{
		cmd: 'insertUnorderedList',
		icon: 'editor-ul',
		label: __( 'Bulleted list', 'advercio-story-studio' ),
	},
	{
		cmd: 'insertOrderedList',
		icon: 'editor-ol',
		label: __( 'Numbered list', 'advercio-story-studio' ),
	},
	{
		cmd: 'formatBlock',
		arg: 'blockquote',
		icon: 'editor-quote',
		label: __( 'Quote', 'advercio-story-studio' ),
	},
	{
		cmd: 'createLink',
		icon: 'admin-links',
		label: __( 'Link', 'advercio-story-studio' ),
	},
	{
		cmd: 'removeFormat',
		icon: 'editor-removeformatting',
		label: __( 'Clear formatting', 'advercio-story-studio' ),
	},
];

export default function RichText( {
	label,
	value,
	onChange,
	lang,
	minHeight = 120,
} ) {
	const ref = useRef();
	const last = useRef( value );

	useEffect( () => {
		if (
			ref.current &&
			value !== last.current &&
			ref.current.innerHTML !== value
		) {
			ref.current.innerHTML = value || '';
			last.current = value;
		}
	}, [ value ] );

	useEffect( () => {
		if ( ref.current ) {
			ref.current.innerHTML = value || '';
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const emit = () => {
		const html =
			ref.current.innerHTML === '<br>' ? '' : ref.current.innerHTML;
		last.current = html;
		onChange( html );
	};

	const run = ( tool ) => {
		ref.current.focus();
		if ( tool.cmd === 'createLink' ) {
			// eslint-disable-next-line no-alert
			const url = window.prompt(
				__( 'Link URL (https://…)', 'advercio-story-studio' )
			);
			if ( ! url || ! /^(https?:|mailto:|\/|#)/i.test( url.trim() ) ) {
				return;
			}
			document.execCommand( 'createLink', false, url.trim() );
		} else {
			document.execCommand( tool.cmd, false, tool.arg );
		}
		emit();
	};

	return (
		<div className="ass-richtext">
			{ label && <span className="ass-field-label">{ label }</span> }
			<div
				className="ass-richtext__toolbar"
				role="toolbar"
				aria-label={ __( 'Formatting', 'advercio-story-studio' ) }
			>
				{ TOOLS.map( ( t ) => (
					<Button
						key={ t.cmd + ( t.arg || '' ) }
						icon={ t.icon }
						label={ t.label }
						size="small"
						onMouseDown={ ( e ) => e.preventDefault() }
						onClick={ () => run( t ) }
					/>
				) ) }
			</div>
			<div
				ref={ ref }
				className="ass-richtext__area"
				contentEditable
				suppressContentEditableWarning
				role="textbox"
				aria-multiline="true"
				aria-label={ label }
				lang={ lang || undefined }
				style={ { minHeight } }
				onInput={ emit }
				onBlur={ emit }
				onPaste={ ( e ) => {
					// Paste as clean paragraphs; formatting from Word etc. is dropped.
					e.preventDefault();
					const text = e.clipboardData.getData( 'text/plain' );
					const html = text
						.split( /\n{2,}/ )
						.map(
							( p ) =>
								'<p>' +
								p
									.replace( /&/g, '&amp;' )
									.replace( /</g, '&lt;' )
									.replace( /\n/g, '<br>' ) +
								'</p>'
						)
						.join( '' );
					document.execCommand( 'insertHTML', false, html );
					emit();
				} }
			/>
		</div>
	);
}
