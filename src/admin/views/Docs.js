/**
 * In-app documentation (short guides). The full specification lives in the
 * plugin repository under docs/.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { Page } from '../components/common';
import { config, viewUrl } from '../api';

const GUIDES = [
	{
		id: 'start',
		title: __( 'Getting started', 'advercio-story-studio' ),
		body: [
			__(
				'Story Studio turns a written article into a designed, immersive story page. Designers build templates; editors and reporters fill them with content.',
				'advercio-story-studio'
			),
			__(
				'1. Open Template Library and pick a starter template (or import one).',
				'advercio-story-studio'
			),
			__(
				'2. Click “Use” to create a draft story, then paste or upload the article in the Import tab. Headings become chapters automatically.',
				'advercio-story-studio'
			),
			__(
				'3. Check every field in the Content tab, add images from the Media Library, and review the preview on desktop, tablet and mobile.',
				'advercio-story-studio'
			),
			__(
				'4. Publish from the Publish tab. Reporters submit for review; editors publish.',
				'advercio-story-studio'
			),
		],
	},
	{
		id: 'composer',
		title: __( 'Writing a story', 'advercio-story-studio' ),
		body: [
			__(
				'Drafts save automatically a few seconds after you stop typing, and with Ctrl/⌘+S.',
				'advercio-story-studio'
			),
			__(
				'Required fields are marked; publishing is blocked until they are filled (editors can override).',
				'advercio-story-studio'
			),
			__(
				'Repeatable groups such as chapters can be added, reordered, duplicated and removed.',
				'advercio-story-studio'
			),
			__(
				'In the Design tab you can change the template colours for one story, or click an element in the preview to adjust it. Elements locked by the designer cannot be changed.',
				'advercio-story-studio'
			),
			__(
				'A story keeps its own copy of the template. When the template is updated you can review the changes and update, then roll back if needed.',
				'advercio-story-studio'
			),
			__(
				'The story is also saved as plain readable HTML in the post, so it stays readable in feeds, search and if the plugin is ever deactivated.',
				'advercio-story-studio'
			),
		],
	},
	{
		id: 'studio',
		title: __( 'Designing templates', 'advercio-story-studio' ),
		body: [
			__(
				'Elements tab: drag elements onto the canvas or Layers, or click to insert after the selected element.',
				'advercio-story-studio'
			),
			__(
				'Fields tab: define the content editors will fill in (title, introduction, chapters…). Then select an element and bind it to a field in the Inspector’s Content tab.',
				'advercio-story-studio'
			),
			__(
				'Use a “Repeatable group” element bound to a repeatable field to design one chapter; it repeats for every chapter in the story.',
				'advercio-story-studio'
			),
			__(
				'Style tab: styles are per device. Desktop styles apply everywhere unless tablet or mobile override them.',
				'advercio-story-studio'
			),
			__(
				'Design tab: colours, fonts (with Devanagari stacks), text styles and page settings.',
				'advercio-story-studio'
			),
			__(
				'Saving creates a new version. Earlier versions can be restored from the Library.',
				'advercio-story-studio'
			),
		],
	},
	{
		id: 'import',
		title: __( 'Importing templates', 'advercio-story-studio' ),
		body: [
			__(
				'Templates are shared as Advercio Template Packages: a .zip (manifest.json, template.json, optional images and documentation.txt) or a single .atp.json file.',
				'advercio-story-studio'
			),
			__(
				'Every package is validated and previewed before installation. The report shows PASS, WARNING and ERROR items; packages with errors cannot be installed.',
				'advercio-story-studio'
			),
			__(
				'Packages never contain code. Scripts, CSS strings, unsafe URLs and unknown files are rejected.',
				'advercio-story-studio'
			),
			__(
				'If a template with the same ID exists you can install a copy, or (with permission) update it. Existing stories are not changed until they are migrated.',
				'advercio-story-studio'
			),
			__(
				'The “Generate with AI” tab builds a prompt you can paste into any AI assistant to draft a template package. No API key is needed.',
				'advercio-story-studio'
			),
		],
	},
	{
		id: 'hindi',
		title: __( 'Hindi and Devanagari', 'advercio-story-studio' ),
		body: [
			__(
				'Set the story language to Hindi so the page uses lang="hi"; Devanagari font stacks and taller line height are then applied automatically.',
				'advercio-story-studio'
			),
			__(
				'Letter-spacing is disabled for Devanagari text because it breaks conjunct characters, and drop caps fall back to normal letters.',
				'advercio-story-studio'
			),
			__(
				'Recommended fonts: Noto Serif Devanagari, Tiro Devanagari Hindi, Mukta, Hind. Enable Google Fonts in Settings, or install the fonts in your theme.',
				'advercio-story-studio'
			),
		],
	},
	{
		id: 'roles',
		title: __( 'Roles and permissions', 'advercio-story-studio' ),
		body: [
			__(
				'Administrator: everything, including Story Studio settings.',
				'advercio-story-studio'
			),
			__(
				'Managing Editor: create and publish stories, and design, import, archive and delete templates.',
				'advercio-story-studio'
			),
			__(
				'Editor: create and publish stories using existing templates.',
				'advercio-story-studio'
			),
			__(
				'Reporter: create stories and submit them for review; cannot publish.',
				'advercio-story-studio'
			),
			__(
				'Designer: design and import templates; cannot publish stories.',
				'advercio-story-studio'
			),
		],
	},
];

/** Reference files shipped with the plugin in docs/template-format/. */
const REFERENCE = [
	[
		'ATP_SPECIFICATION.md',
		__( 'Template package specification', 'advercio-story-studio' ),
	],
	[
		'TEMPLATE_JSON_SCHEMA.json',
		__(
			'JSON Schema (for editors and validators)',
			'advercio-story-studio'
		),
	],
	[
		'TEMPLATE_AUTHORING_GUIDE.md',
		__( 'Template authoring guide', 'advercio-story-studio' ),
	],
	[
		'SUPPORTED_COMPONENTS.md',
		__( 'Supported components', 'advercio-story-studio' ),
	],
	[
		'SUPPORTED_LAYOUTS.md',
		__( 'Layouts and style properties', 'advercio-story-studio' ),
	],
	[
		'RESPONSIVE_DESIGN_GUIDE.md',
		__( 'Responsive design guide', 'advercio-story-studio' ),
	],
	[
		'AI_TEMPLATE_GENERATION_PROMPT.md',
		__( 'Generating templates with AI', 'advercio-story-studio' ),
	],
	[
		'IMPORT_EXPORT_GUIDE.md',
		__( 'Import and export guide', 'advercio-story-studio' ),
	],
	[
		'examples/historical-documentary.atp.json',
		__(
			'Example package: Historical documentary',
			'advercio-story-studio'
		),
	],
	[
		'examples/investigative-feature.atp.json',
		__( 'Example package: Investigative feature', 'advercio-story-studio' ),
	],
	[
		'examples/photo-essay.atp.json',
		__( 'Example package: Photo essay', 'advercio-story-studio' ),
	],
];

export default function Docs() {
	const [ open, setOpen ] = useState( 'start' );
	const guide = GUIDES.find( ( g ) => g.id === open );
	return (
		<Page title={ __( 'Documentation', 'advercio-story-studio' ) }>
			<div className="ass-docs">
				<nav className="ass-docs__nav">
					{ GUIDES.map( ( g ) => (
						<Button
							key={ g.id }
							isPressed={ open === g.id }
							onClick={ () => setOpen( g.id ) }
						>
							{ g.title }
						</Button>
					) ) }
				</nav>
				<article className="ass-docs__body">
					<h2>{ guide.title }</h2>
					{ guide.body.map( ( p, i ) => (
						<p key={ i }>{ p }</p>
					) ) }
					{ open === 'import' && (
						<Button
							variant="secondary"
							href={ viewUrl( 'import' ) }
						>
							{ __(
								'Open Import Studio',
								'advercio-story-studio'
							) }
						</Button>
					) }
					<h3>
						{ __( 'Reference files', 'advercio-story-studio' ) }
					</h3>
					<ul className="ass-docs__files">
						{ REFERENCE.map( ( [ file, label ] ) => (
							<li key={ file }>
								<a
									href={ `${ config.pluginUrl }docs/template-format/${ file }` }
									target="_blank"
									rel="noreferrer"
								>
									{ label }
								</a>{ ' ' }
								<code>{ file }</code>
							</li>
						) ) }
					</ul>
				</article>
			</div>
		</Page>
	);
}
