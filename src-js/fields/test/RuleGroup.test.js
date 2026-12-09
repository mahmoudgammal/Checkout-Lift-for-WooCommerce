/**
 * The rule group shared by field conditions and Pro's bump rules.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { fireEvent, render, screen } from '@testing-library/react';

import { RuleGroup } from '../Conditions';

const SUBJECTS = [
	{ value: 'billing_city', label: 'City' },
	{ value: 'billing_phone', label: 'Phone' },
];

const GROUP = { action: 'show', logic: 'all', rules: [ { field: 'billing_city', operator: 'contains', value: 'Cairo' } ] };

describe( 'RuleGroup', () => {
	it( 'keeps the value and comparison when a field condition changes field', () => {
		const onChange = jest.fn();

		render(
			<RuleGroup
				title="Conditions"
				group={ GROUP }
				onChange={ onChange }
				subjects={ SUBJECTS }
				operators={ [ { value: 'is', label: 'is' }, { value: 'contains', label: 'contains' } ] }
				subjectKey="field"
			/>
		);

		fireEvent.change( screen.getByDisplayValue( 'City' ), { target: { value: 'billing_phone' } } );

		expect( onChange ).toHaveBeenLastCalledWith( { ...GROUP, rules: [ { field: 'billing_phone', operator: 'contains', value: 'Cairo' } ] } );
	} );
} );
