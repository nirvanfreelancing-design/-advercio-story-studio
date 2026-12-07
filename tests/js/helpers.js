/**
 * Shared fixtures for the admin library tests.
 */
import registry from '../../schema/elements.json';

export { registry };

export function doc( sections = [], placeholders = [] ) {
	return {
		schemaVersion: '1.0',
		id: 'test.doc',
		name: 'Test',
		placeholders,
		sections,
	};
}

/** A small tree: s1 > [ h1, c1 > [ p1, p2 ] ], s2 > [ rep > [ h2 ] ]. */
export function sample() {
	return doc(
		[
			{
				id: 's1',
				type: 'section',
				props: {},
				children: [
					{ id: 'h1', type: 'heading', props: { text: 'Title' } },
					{
						id: 'c1',
						type: 'container',
						props: {},
						children: [
							{ id: 'p1', type: 'paragraph', props: {} },
							{ id: 'p2', type: 'paragraph', props: {} },
						],
					},
				],
			},
			{
				id: 's2',
				type: 'section',
				props: {},
				children: [
					{
						id: 'rep',
						type: 'repeater',
						props: { source: 'chapters' },
						children: [
							{
								id: 'h2',
								type: 'heading',
								props: {},
								bind: { text: 'chapters.heading' },
							},
						],
					},
				],
			},
		],
		[
			{ id: 'title', name: 'Title', type: 'text' },
			{ id: 'byline', name: 'Byline', type: 'author' },
			{ id: 'hero', name: 'Hero', type: 'image' },
			{
				id: 'chapters',
				name: 'Chapters',
				type: 'repeater',
				fields: [
					{ id: 'heading', name: 'Heading', type: 'text' },
					{ id: 'photo', name: 'Photo', type: 'image' },
				],
			},
		]
	);
}
