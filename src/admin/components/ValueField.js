/**
 * Renders the right editor for a value type (element prop or placeholder).
 */
import {
	TextField,
	NumberField,
	EnumField,
	BoolField,
	ColorField,
	StringListField,
	RecordListField,
	RECORD_FIELDS,
	ChartField,
	QuoteField,
} from '../studio/controls';
import { ImageField, GalleryField } from './media';
import RichText from './RichText';

export default function ValueField( {
	type,
	label,
	value,
	onChange,
	def = {},
	tokens,
	lang,
	help,
} ) {
	switch ( type ) {
		case 'html':
		case 'richtext':
			return (
				<RichText
					label={ label }
					value={ value }
					onChange={ onChange }
					lang={ lang }
				/>
			);
		case 'integer':
		case 'number':
			return (
				<NumberField
					label={ label }
					value={ value }
					onChange={ onChange }
					min={ def.min }
					max={ def.max }
					step={ type === 'number' ? 0.05 : 1 }
				/>
			);
		case 'boolean':
			return (
				<BoolField
					label={ label }
					value={ value }
					onChange={ onChange }
					help={ help }
				/>
			);
		case 'enum':
			return (
				<EnumField
					label={ label }
					value={ value }
					options={ def.options || [] }
					onChange={ onChange }
					allowEmpty={ false }
				/>
			);
		case 'color':
			return (
				<ColorField
					label={ label }
					value={ value }
					onChange={ onChange }
					tokens={ tokens }
				/>
			);
		case 'image':
			return (
				<ImageField
					label={ label }
					value={ value }
					onChange={ onChange }
					help={ help }
				/>
			);
		case 'imageList':
		case 'gallery':
			return (
				<GalleryField
					label={ label }
					value={ value }
					onChange={ onChange }
				/>
			);
		case 'stringList':
		case 'list':
		case 'facts':
			return (
				<StringListField
					label={ label }
					value={ value }
					onChange={ onChange }
				/>
			);
		case 'timeline':
		case 'stats':
		case 'sources':
			return (
				<RecordListField
					label={ label }
					value={ value }
					onChange={ onChange }
					fields={ RECORD_FIELDS[ type ] }
				/>
			);
		case 'chart':
			return (
				<ChartField
					label={ label }
					value={ value }
					onChange={ onChange }
				/>
			);
		case 'quote':
			return (
				<QuoteField
					label={ label }
					value={ value }
					onChange={ onChange }
				/>
			);
		case 'date':
			return (
				<TextField
					label={ label }
					value={ value }
					onChange={ onChange }
					help={ help }
					placeholder="2026-08-15 / 15 अगस्त 1947"
				/>
			);
		case 'url':
		case 'video':
		case 'audio':
		case 'map':
			return (
				<TextField
					label={ label }
					value={ value }
					onChange={ onChange }
					help={ help }
					placeholder="https://"
				/>
			);
		default:
			return (
				<TextField
					label={ label }
					value={ value }
					onChange={ onChange }
					help={ help }
					multiline={ ( def.maxLength || 0 ) > 300 }
				/>
			);
	}
}
