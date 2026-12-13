/**
 * Small form helpers shared by the settings sections.
 */
import { TextControl } from '@wordpress/components';

/**
 * Number field bound to a setting.
 *
 * @param {Object}   props
 * @param {string}   props.label
 * @param {string}   props.help
 * @param {*}        props.value
 * @param {Function} props.onChange
 * @param {number}   props.min
 * @param {number}   props.max
 * @param {number}   props.step
 * @param {boolean}  props.disabled
 */
export function NumberField( {
	label,
	help,
	value,
	onChange,
	min,
	max,
	step = 1,
	disabled,
} ) {
	return (
		<TextControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			type="number"
			label={ label }
			help={ help }
			value={
				value === undefined || value === null ? '' : String( value )
			}
			min={ min }
			max={ max }
			step={ step }
			disabled={ disabled }
			onChange={ ( v ) => onChange( v === '' ? '' : Number( v ) ) }
		/>
	);
}

/**
 * Plain-language preview line.
 *
 * @param {Object} props
 * @param {*}      props.children
 */
export function Preview( { children } ) {
	return (
		<p className="tblr-preview" role="status">
			{ children }
		</p>
	);
}
