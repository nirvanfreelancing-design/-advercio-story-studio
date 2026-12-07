/**
 * Shared types for the template document (mirrors docs/template-format).
 */

export type Breakpoint = 'desktop' | 'tablet' | 'mobile';
export const BREAKPOINTS: Breakpoint[] = [ 'desktop', 'tablet', 'mobile' ];

export type StyleMap = Record< string, string | number >;
export type ResponsiveStyle = Partial< Record< Breakpoint, StyleMap > >;

export interface TemplateNode {
	id: string;
	type: string;
	name?: string;
	props?: Record< string, unknown >;
	style?: ResponsiveStyle;
	bind?: Record< string, string >;
	hidden?: Partial< Record< Breakpoint, boolean > >;
	locked?: boolean;
	customizable?: boolean;
	optional?: boolean;
	children?: TemplateNode[];
}

export interface Placeholder {
	id: string;
	name: string;
	type: string;
	required?: boolean;
	editable?: boolean;
	description?: string;
	role?: string;
	default?: unknown;
	validation?: Record< string, number >;
	formats?: string[];
	fields?: Placeholder[];
}

export interface TemplateDoc {
	schemaVersion: string;
	id: string;
	name: string;
	description?: string;
	author?: string;
	version: string;
	category?: string;
	tags?: string[];
	tokens?: {
		colors?: Record< string, string >;
		fonts?: Record<
			string,
			{ family: string; devanagari?: string; webfonts?: string[] }
		>;
		textStyles?: Record< string, ResponsiveStyle >;
	};
	settings?: Record< string, unknown >;
	placeholders: Placeholder[];
	sections: TemplateNode[];
	components?: {
		id: string;
		name: string;
		description?: string;
		node: TemplateNode;
	}[];
	assets?: { id: string; file?: string; url?: string; alt?: string }[];
	[ key: string ]: unknown;
}

export interface PropDef {
	type: string;
	default?: unknown;
	options?: string[];
	min?: number;
	max?: number;
	maxLength?: number;
	placeholderType?: string;
}

export interface ElementDef {
	label: string;
	group: string;
	container: boolean;
	children?: string;
	props?: Record< string, PropDef >;
	bindProps?: Record< string, string[] > | null;
	primaryProp?: string;
	defaultStyle?: ResponsiveStyle;
	allowAbsolute?: boolean;
	description?: string;
}

export interface Registry {
	registryVersion: string;
	breakpoints: Record<
		Breakpoint,
		{ label: string; maxWidth: number | null; previewWidth: number }
	>;
	placeholderTypes: Record<
		string,
		{ label: string; shape: string; formats?: string[] }
	>;
	elements: Record< string, ElementDef >;
	presets: {
		id: string;
		label: string;
		group: string;
		node: Partial< TemplateNode >;
	}[];
	effects: string[];
	textStyleKeys: string[];
}

export interface StyleRegistry {
	properties: Record<
		string,
		{
			type: string;
			css: string;
			options?: string[];
			min?: number;
			max?: number;
		}
	>;
	shadowPresets: Record< string, string >;
	patterns: Record< string, { image: string; size: string } >;
}
