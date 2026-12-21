/**
 * Lightweight stand-ins for @wordpress/components.
 *
 * The real package pulls a deep chain of TypeScript and ESM dependencies that
 * Jest will not parse without transforming most of node_modules, which costs
 * more than it returns here. These stubs keep the component tests focused on
 * what this plugin actually owns: fetching, rendering its own data, and
 * handling failure.
 *
 * The trade-off is explicit: these tests cannot catch a wrong prop passed to a
 * real WordPress component. Those surface in the browser, which is where the
 * screens are also checked.
 *
 * @package SimpleCheckoutFieldsEditor
 */

// React directly rather than through @wordpress/element: the test renderer
// uses react-dom, and a second React instance makes every hook call invalid.
const { createElement, Fragment, useState } = require( 'react' );

const passthrough = ( tag ) => ( { children, ...props } ) =>
	createElement( tag, { 'data-testid': props[ 'data-testid' ] }, children );

const Card = passthrough( 'div' );
const CardBody = passthrough( 'div' );
const CardHeader = passthrough( 'div' );
const Flex = passthrough( 'div' );
const FlexItem = passthrough( 'div' );
const Modal = ( { title, children } ) => createElement( 'div', null, title, children );
const Notice = ( { children } ) => createElement( 'div', null, children );
const Spinner = () => createElement( 'div', null, 'Loading' );

const Button = ( { children, onClick, disabled, label } ) =>
	createElement( 'button', { onClick, disabled, 'aria-label': label }, children );

const CheckboxControl = ( { label, checked, onChange } ) =>
	createElement(
		'label',
		null,
		createElement( 'input', {
			type: 'checkbox',
			checked: !! checked,
			onChange: ( e ) => onChange && onChange( e.target.checked ),
		} ),
		label
	);

// A switch: the real one is a checkbox the props are spread on.
const FormToggle = ( { checked, disabled, onChange, ...props } ) =>
	createElement( 'input', {
		type: 'checkbox',
		checked: !! checked,
		disabled,
		onChange,
		'aria-label': props[ 'aria-label' ],
	} );

// A labelled switch: the real one is a checkbox with its label.
const ToggleControl = ( { label, checked, onChange } ) =>
	createElement(
		'label',
		null,
		createElement( 'input', {
			type: 'checkbox',
			checked: !! checked,
			onChange: ( e ) => onChange && onChange( e.target.checked ),
		} ),
		label
	);

// The help text sits beside the label, as in the real component, so it is not
// part of the field's accessible name.
// Like the real control, other props (onBlur, onKeyDown, min, max...) reach the input.
// eslint-disable-next-line no-unused-vars
const TextControl = ( { label, value, onChange, type, help, __nextHasNoMarginBottom, __next40pxDefaultSize, hideLabelFromVision, ...rest } ) =>
	createElement(
		Fragment,
		null,
		createElement(
			'label',
			null,
			label,
			createElement( 'input', {
				...rest,
				type: type || 'text',
				value: value ?? '',
				onChange: ( e ) => onChange && onChange( e.target.value ),
			} )
		),
		help ? createElement( 'p', null, help ) : null
	);

const TextareaControl = ( { label, value, onChange, help } ) =>
	createElement(
		Fragment,
		null,
		createElement(
			'label',
			null,
			label,
			createElement( 'textarea', {
				value: value ?? '',
				onChange: ( e ) => onChange && onChange( e.target.value ),
			} )
		),
		help ? createElement( 'p', null, help ) : null
	);

const SelectControl = ( { label, value, options = [], onChange } ) =>
	createElement(
		'label',
		null,
		label,
		createElement(
			'select',
			{ value: value ?? '', onChange: ( e ) => onChange && onChange( e.target.value ) },
			options.map( ( o ) => createElement( 'option', { key: o.value, value: o.value }, o.label ) )
		)
	);

/**
 * Shows each token and adds the typed text as a token on Enter, as the real
 * field does once a suggestion is picked.
 *
 * @param {Object}   props          Component props.
 * @param {string}   props.label    Label.
 * @param {Array}    props.value    Tokens.
 * @param {Function} props.onChange Receives the new tokens.
 * @return {Object} Element.
 */
const FormTokenField = ( { label, value = [], onChange } ) => {
	const [ typed, setTyped ] = useState( '' );

	return createElement(
		'div',
		null,
		createElement( 'span', null, label ),
		value.map( ( token ) => createElement( 'span', { key: token }, token ) ),
		createElement( 'input', {
			role: 'combobox',
			value: typed,
			onChange: ( e ) => setTyped( e.target.value ),
			onKeyDown: ( e ) => {
				if ( 'Enter' === e.key && onChange ) {
					onChange( [ ...value, typed ] );
					setTyped( '' );
				}
			},
		} )
	);
};

const RadioControl = ( { label, selected, options = [], onChange } ) =>
	createElement(
		'fieldset',
		null,
		createElement( 'legend', null, label ),
		options.map( ( o ) =>
			createElement(
				'label',
				{ key: o.value },
				createElement( 'input', {
					type: 'radio',
					value: o.value,
					checked: o.value === selected,
					onChange: () => onChange && onChange( o.value ),
				} ),
				o.label
			)
		)
	);

/**
 * Renders every tab title and the active panel, which is what the tests read.
 *
 * @param {Object}   props        Component props.
 * @param {Array}    props.tabs   Tab definitions.
 * @param {Function} props.children Panel renderer.
 * @return {Object} Element.
 */
const TabPanel = ( { tabs = [], children } ) => {
	const [ active, setActive ] = useState( tabs[ 0 ]?.name );

	return createElement(
		'div',
		null,
		tabs.map( ( tab ) =>
			createElement(
				'button',
				{ key: tab.name, role: 'tab', onClick: () => setActive( tab.name ) },
				tab.title
			)
		),
		children( tabs.find( ( t ) => t.name === active ) || tabs[ 0 ] )
	);
};

module.exports = {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Flex,
	FlexItem,
	FormToggle,
	FormTokenField,
	Modal,
	Notice,
	RadioControl,
	SelectControl,
	Spinner,
	TabPanel,
	TextControl,
	TextareaControl,
	ToggleControl,
};
