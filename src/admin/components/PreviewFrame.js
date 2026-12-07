/**
 * Live preview of server-rendered story/template HTML in an iframe.
 *
 * The HTML comes from the PHP renderer (the same code that renders the
 * front end), so the preview matches the published story. For untrusted
 * import previews pass `sandboxed`: the frame then gets an empty sandbox
 * (no scripts, opaque origin).
 *
 * The frame behaves like a device screen: it is as tall as the space left
 * in the window and scrolls inside. Sizing it to its content instead would
 * loop forever, because templates use viewport units (a 100vh hero grows
 * whenever the frame grows).
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { config } from '../api';
import { dropPosition } from '../lib/drop';

const EDITOR_CSS = `
html{background:#fff}
body{margin:0}
[data-ass-node]{cursor:default}
body.ass-editing [data-ass-node]:hover{outline:1px dashed rgba(56,88,233,.6);outline-offset:-1px}
.ass-selected{outline:2px solid #3858e9 !important;outline-offset:-2px}
.ass-drop-line{position:absolute;z-index:99999;pointer-events:none;background:#3858e9;height:3px;border-radius:2px;box-shadow:0 0 0 2px rgba(255,255,255,.8)}
.ass-drop-box{position:absolute;z-index:99999;pointer-events:none;border:2px dashed #3858e9;background:rgba(56,88,233,.08)}
`;

function escapeAttr( s ) {
	return String( s )
		.replace( /&/g, '&amp;' )
		.replace( /"/g, '&quot;' )
		.replace( /</g, '&lt;' );
}

function buildDoc( output, { editing, withScript } ) {
	const fonts = output?.fontsUrl
		? `<link rel="stylesheet" href="${ escapeAttr( output.fontsUrl ) }">`
		: '';
	const script =
		withScript && config.storyJs
			? `<script src="${ escapeAttr( config.storyJs ) }" defer></script>`
			: '';
	return `<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="${ escapeAttr(
		config.storyCss || ''
	) }">${ fonts }
<style id="ass-editor-css">${ EDITOR_CSS }</style>
<style id="ass-preview-css">${ output?.css || '' }</style></head>
<body class="${ editing ? 'ass-editing' : '' }"><div id="ass-preview-root">${
		output?.html || ''
	}</div>${ script }</body></html>`;
}

export default function PreviewFrame( {
	output,
	device = 'desktop',
	selectedId,
	onSelect,
	onDrop,
	canDropInside,
	sandboxed = false,
	withScript = false,
	fixedHeight,
	title,
} ) {
	const frameRef = useRef();
	const wrapRef = useRef();
	const [ screenHeight, setScreenHeight ] = useState( 600 );
	const [ scale, setScale ] = useState( 1 );
	const [ loadedDoc, setLoadedDoc ] = useState( null );
	const callbacks = useRef( {} );
	callbacks.current = { onSelect, onDrop, canDropInside };
	const editing = !! onSelect;
	const width =
		config.breakpoints?.[ device ]?.previewWidth ||
		{ desktop: 1280, tablet: 820, mobile: 390 }[ device ] ||
		1280;

	// Fit the device width into the available space.
	useEffect( () => {
		const el = wrapRef.current;
		if ( ! el || ! window.ResizeObserver ) {
			return;
		}
		const ro = new window.ResizeObserver( () => {
			setScale( Math.min( 1, ( el.clientWidth - 2 ) / width ) );
		} );
		ro.observe( el );
		return () => ro.disconnect();
	}, [ width ] );

	// Screen height: the room left below the preview's top edge.
	useEffect( () => {
		if ( fixedHeight ) {
			return;
		}
		const fit = () => {
			const el = wrapRef.current;
			if ( ! el ) {
				return;
			}
			const top = el.getBoundingClientRect().top;
			setScreenHeight(
				Math.max( 360, Math.round( window.innerHeight - top - 24 ) )
			);
		};
		fit();
		window.addEventListener( 'resize', fit );
		return () => window.removeEventListener( 'resize', fit );
	}, [ fixedHeight ] );
	const height = fixedHeight || Math.round( screenHeight / scale );

	// Initial document (sandboxed frames are always rebuilt).
	const [ srcDoc, setSrcDoc ] = useState( () =>
		buildDoc( output, { editing, withScript } )
	);
	useEffect( () => {
		if ( sandboxed || ! loadedDoc ) {
			setSrcDoc( buildDoc( output, { editing, withScript } ) );
			return;
		}
		// Patch in place to keep scroll position and avoid flicker.
		const doc = loadedDoc;
		const css = doc.getElementById( 'ass-preview-css' );
		const root = doc.getElementById( 'ass-preview-root' );
		if ( css && root ) {
			css.textContent = output?.css || '';
			root.innerHTML = output?.html || '';
			const head = doc.head;
			const fontsHref = output?.fontsUrl || '';
			let fonts = head.querySelector( 'link[data-ass-fonts]' );
			if ( fontsHref && ! fonts ) {
				fonts = doc.createElement( 'link' );
				fonts.rel = 'stylesheet';
				fonts.setAttribute( 'data-ass-fonts', '1' );
				head.appendChild( fonts );
			}
			if ( fonts && fonts.getAttribute( 'href' ) !== fontsHref ) {
				fonts.setAttribute( 'href', fontsHref );
			}
			if (
				withScript &&
				frameRef.current.contentWindow.advercioStoryStudioInit
			) {
				frameRef.current.contentWindow.advercioStoryStudioInit();
			}
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ output, sandboxed ] );

	// Hover outlines only while selection is enabled.
	useEffect( () => {
		loadedDoc?.body?.classList.toggle( 'ass-editing', editing );
	}, [ loadedDoc, editing ] );

	// Selection highlight.
	useEffect( () => {
		const doc = loadedDoc;
		if ( ! doc ) {
			return;
		}
		doc.querySelectorAll( '.ass-selected' ).forEach( ( el ) =>
			el.classList.remove( 'ass-selected' )
		);
		if ( selectedId ) {
			const el = doc.querySelector(
				`[data-ass-node="${
					window.CSS?.escape
						? window.CSS.escape( selectedId )
						: selectedId
				}"]`
			);
			if ( el ) {
				el.classList.add( 'ass-selected' );
				const r = el.getBoundingClientRect();
				const view = doc.defaultView;
				if ( r.top < 0 || r.bottom > view.innerHeight ) {
					el.scrollIntoView( { block: 'nearest' } );
				}
			}
		}
	}, [ selectedId, loadedDoc, output ] );

	const onLoad = () => {
		if ( sandboxed ) {
			return;
		}
		const doc = frameRef.current?.contentDocument;
		if ( ! doc ) {
			return;
		}
		setLoadedDoc( doc );
		doc.addEventListener( 'click', ( e ) => {
			const target = e.target.closest?.( '[data-ass-node]' );
			if ( e.target.closest?.( 'a' ) ) {
				e.preventDefault();
			}
			if ( target && callbacks.current.onSelect ) {
				e.preventDefault();
				callbacks.current.onSelect(
					target.getAttribute( 'data-ass-node' )
				);
			}
		} );
		// Drag & drop from the element palette / layers onto the canvas.
		let marker = null;
		let drop = null;
		const clear = () => {
			marker?.remove();
			marker = null;
			drop = null;
		};
		doc.addEventListener( 'dragover', ( e ) => {
			if (
				! callbacks.current.onDrop ||
				! window.advercioStoryStudioDrag
			) {
				return;
			}
			const target = e.target.closest?.( '[data-ass-node]' );
			if ( ! target ) {
				return;
			}
			e.preventDefault();
			const id = target.getAttribute( 'data-ass-node' );
			const r = target.getBoundingClientRect();
			const y = ( e.clientY - r.top ) / Math.max( 1, r.height );
			const position = dropPosition(
				!! callbacks.current.canDropInside?.( id ),
				y
			);
			const sx = doc.defaultView.scrollX;
			const sy = doc.defaultView.scrollY;
			if ( ! marker ) {
				marker = doc.createElement( 'div' );
				doc.body.appendChild( marker );
			}
			if ( position === 'inside' ) {
				marker.className = 'ass-drop-box';
				Object.assign( marker.style, {
					left: r.left + sx + 'px',
					top: r.top + sy + 'px',
					width: r.width + 'px',
					height: r.height + 'px',
				} );
			} else {
				marker.className = 'ass-drop-line';
				Object.assign( marker.style, {
					left: r.left + sx + 'px',
					top:
						( position === 'before' ? r.top : r.bottom ) +
						sy -
						1 +
						'px',
					width: r.width + 'px',
					height: '3px',
				} );
			}
			drop = { id, position };
		} );
		doc.addEventListener( 'dragleave', ( e ) => {
			if ( ! e.relatedTarget ) {
				clear();
			}
		} );
		doc.addEventListener( 'drop', ( e ) => {
			e.preventDefault();
			const d = drop;
			clear();
			if ( d && callbacks.current.onDrop ) {
				callbacks.current.onDrop( d.id, d.position );
			}
		} );
	};

	return (
		<div
			className={ `ass-preview ass-preview--${ device }` }
			ref={ wrapRef }
		>
			<div
				className="ass-preview__stage"
				style={ {
					width: width * scale,
					height: height * scale,
				} }
			>
				<iframe
					ref={ frameRef }
					title={ title || 'Preview' }
					srcDoc={ srcDoc }
					onLoad={ onLoad }
					sandbox={ sandboxed ? '' : undefined }
					style={ {
						width,
						height,
						transform: `scale(${ scale })`,
						transformOrigin: '0 0',
					} }
				/>
			</div>
		</div>
	);
}
