/* The controls of a form, each in the usual layout and in a panel, and whole forms. */
import { DataForm, RecordForm, useRecordForm } from '@wordpress/dataviews';
import { KnownValue, PendingControl } from '../../../gutenberg/packages/core-fields/src/controls/pending';

const elements = [
	{ value: 'a', label: 'Apple' },
	{ value: 'b', label: 'Banana & co' },
	{ value: 'c', label: 'Cherry' },
];
const manyElements = Array.from( { length: 30 }, ( _, index ) => ( { value: `${ index }`, label: `Item ${ index }` } ) );
const street = { id: 'street', type: 'text', label: 'Street' };
const nameField = { id: 'name', type: 'text', label: 'Name' };

/** What PHP adds to the controls that load later. */
const items = {
	1: { label: 'Moby “Dick”', image: 'https://example.org/1.jpg', alt: 'A <whale>' },
	2: { label: 'Contract.pdf' },
};
const known = [ { value: '<p><b>Hi</b> you</p>', html: 'Hi <em>you</em>', text: 'Hi you' } ];
const pending = ( config, field ) => ( {
	type: 'integer',
	...field,
	Edit: ( props ) => <PendingControl { ...props } config={ config } isBusy={ false } />,
	render: ( props ) => <KnownValue { ...props } config={ config } />,
} );

/** The definition of a field and its value, by the ID. */
const all = {
	text: [ { type: 'text' }, 'Moby "Dick" <b>' ],
	textRequired: [ { type: 'text', description: 'Help', placeholder: 'Placeholder', isValid: { required: true, maxLength: 20 } }, '' ],
	textarea: [ { type: 'text', Edit: 'textarea' }, 'Two\nlines' ],
	textareaRows: [ { type: 'text', Edit: { control: 'textarea', rows: 6 } }, '' ],
	prefix: [ { type: 'text', Edit: { control: 'text', prefix: () => <span>pre</span> } }, 'x' ],
	integer: [ { type: 'integer', isValid: { min: 1, max: 9 } }, 5 ],
	integerEmpty: [ { type: 'integer' }, null ],
	number: [ { type: 'number', format: { decimals: 'any' } }, 5.25 ],
	numberTwo: [ { type: 'number' }, 5 ],
	date: [ { type: 'date' }, '2026-12-24' ],
	dateEmpty: [ { type: 'date' }, '' ],
	datetime: [ { type: 'datetime' }, '2026-12-24T10:30:00' ],
	datetimeEmpty: [ { type: 'datetime' }, '' ],
	time: [ { type: 'text', Edit: 'time' }, '10:30' ],
	email: [ { type: 'email' }, 'a@example.org' ],
	telephone: [ { type: 'telephone' }, '+49 1' ],
	url: [ { type: 'url' }, 'https://example.org' ],
	color: [ { type: 'color' }, '#ff0000' ],
	colorEmpty: [ { type: 'color' }, '' ],
	password: [ { type: 'password' }, 'secret' ],
	boolean: [ { type: 'boolean' }, true ],
	toggle: [ { type: 'boolean', Edit: 'toggle' }, false ],
	select: [ { type: 'text', elements }, 'b' ],
	selectControl: [ { type: 'text', elements, Edit: 'select' }, 'b' ],
	selectMany: [ { type: 'text', elements: manyElements }, '12' ],
	radio: [ { type: 'text', elements, Edit: 'radio' }, 'a' ],
	toggleGroup: [ { type: 'text', elements, Edit: 'toggleGroup' }, 'c' ],
	combobox: [ { type: 'text', elements, Edit: 'combobox' }, 'c' ],
	array: [ { type: 'array', elements }, [ 'a', 'c' ] ],
	arrayFree: [ { type: 'array' }, [ 'free' ] ],
	readOnly: [ { type: 'text', readOnly: true }, 'Fixed' ],
	disabled: [ { type: 'text', isDisabled: true }, 'Disabled' ],
	group: [ { type: 'text', Edit: { control: 'group', fields: [ street, { id: 'number', type: 'integer', label: 'Number' } ] } }, { street: 'Main', number: 3 } ],
	repeater: [
		{ type: 'array', Edit: { control: 'repeater', fields: [ nameField, { id: 'born', type: 'date', label: 'Born' } ] } },
		[ { name: 'Ada', born: '1815-12-10' }, { name: 'Grace' } ],
	],
	repeaterEmpty: [ { type: 'array', Edit: { control: 'repeater', fields: [ nameField ] } }, [] ],
	image: [ pending( { control: 'image', items } ), 1 ],
	imageEmpty: [ pending( { control: 'image', items: {} }, { description: 'Help', isValid: { required: true } } ), 0 ],
	imageGone: [ pending( { control: 'image', items: {} } ), 9 ],
	gallery: [ pending( { control: 'gallery', items } ), [ 1, 2 ] ],
	file: [ pending( { control: 'file', items } ), 2 ],
	fileEmpty: [ pending( { control: 'file', items: {} } ), 0 ],
	relation: [ pending( { control: 'relation', kind: 'postType', name: 'page', items } ), 1 ],
	relationEmpty: [ pending( { control: 'relation', kind: 'postType', name: 'page', items: {} } ), 0 ],
	relations: [ pending( { control: 'relation', kind: 'postType', name: 'page', multiple: true, items } ), [ 1, 2 ] ],
	link: [ pending( { control: 'link' }, { type: 'url' } ), 'https://example.org/a/' ],
	linkObject: [ pending( { control: 'link' }, { type: 'text' } ), { url: 'https://example.org/', title: 'Example' } ],
	linkEmpty: [ pending( { control: 'link' }, { type: 'url' } ), '' ],
	richText: [ pending( { control: 'richText', known }, { type: 'text' } ), known[ 0 ].value ],
	richTextEmpty: [ pending( { control: 'richText' }, { type: 'text', placeholder: 'Write' } ), '' ],
};
const ids = Object.keys( all );
const fields = ids.map( ( id ) => ( { id, label: `Label ${ id }`, ...all[ id ][ 0 ] } ) );
const data = Object.fromEntries( ids.map( ( id ) => [ id, all[ id ][ 1 ] ] ) );

const form = ( value ) => () => <DataForm data={ data } fields={ fields } form={ value } onChange={ () => {} } />;

function Record( { form: value, errors } ) {
	const { formProps } = useRecordForm( { data, fields, form: value, onChange: () => {}, errors } );
	return <RecordForm { ...formProps } label="Book" onSubmit={ () => {} } />;
}
const record = {
	fields: [
		{ id: 'main', label: 'Main', layout: { type: 'card' }, children: ids.slice( 0, 10 ) },
		{ id: 'closed', label: 'Closed', layout: { type: 'card', isOpened: false, summary: 'text' }, children: ids.slice( 10 ) },
		{ id: 'status', layout: { type: 'panel' } },
		'select',
		{ id: 'date', layout: { type: 'panel' } },
	],
};

export default {
	...Object.fromEntries( ids.map( ( id ) => [ id, form( { fields: [ id ] } ) ] ) ),
	...Object.fromEntries( ids.map( ( id ) => [ `${ id } in a panel`, form( { layout: { type: 'panel' }, fields: [ id ] } ) ] ) ),
	row: form( { fields: [ { id: 'row', label: 'Row', layout: { type: 'row' }, children: [ 'text', 'date' ] } ] } ),
	details: form( { fields: [ { id: 'details', label: 'Details', layout: { type: 'details' }, children: [ 'text' ] } ] } ),
	'labels at the side': form( { layout: { type: 'regular', labelPosition: 'side' }, fields: ids } ),
	'hidden labels': form( { layout: { type: 'regular', labelPosition: 'none' }, fields: ids } ),
	record: () => <Record form={ record } />,
	'record with errors': () => <Record form={ record } errors={ { text: 'No good', group: 'No' } } />,
};
