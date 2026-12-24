import { mergeProps, useRender } from '@base-ui/react';
import { Checkbox as BaseCheckbox } from '@base-ui/react/checkbox';
import { CheckboxGroup } from '@base-ui/react/checkbox-group';
import { Button as BaseButton } from '@base-ui/react/button';
import { Field } from '@base-ui/react/field';
import { Form } from '@base-ui/react/form';
import { Toggle } from '@base-ui/react/toggle';
import { Toolbar } from '@base-ui/react/toolbar';
import { Badge, Button, IconButton, Link, Stack, Text } from '@wordpress/ui';
import { forwardRef, lazy, useId } from 'react';

const icon = <svg viewBox="0 0 24 24" />;
const Id = ( { children } ) => <i id={ useId() }>{ children }</i>;
const noop = () => {};

const Indicator = ( props ) => (
	<BaseCheckbox.Indicator { ...props }>
		<Id />
	</BaseCheckbox.Indicator>
);

export const checkboxes = () => (
	<>
		{ [
			{},
			{ checked: true, 'aria-label': 'Select' },
			{ checked: false, defaultChecked: true },
			{ defaultChecked: true, name: 'a', value: 'b' },
			{ indeterminate: true, className: 'own', style: { color: 'red' } },
			{ name: 'a', uncheckedValue: 'no', form: 'other' },
			{ name: 'a', checked: true, uncheckedValue: 'no' },
			{ disabled: true, name: 'a', uncheckedValue: 'no' },
			{ readOnly: true, required: true, value: '' },
			{ id: 'own' },
			{ id: '' },
			{ id: 'own', nativeButton: true, render: <button data-own="" /> },
			{ 'aria-labelledby': 'label', role: 'switch', tabIndex: 3, onClick: noop, onFocus: undefined },
			{ className: ( state ) => Object.keys( state ).join( ' ' ), style: ( { checked } ) => ( { order: checked ? 1 : 2 } ) },
			{ render: ( props, state ) => <b { ...props } data-state={ JSON.stringify( state ) } /> },
		].map( ( props, index ) => (
			<BaseCheckbox.Root key={ index } { ...props }>
				<Indicator />
				<Indicator keepMounted className="kept" />
				<Id />
			</BaseCheckbox.Root>
		) ) }
		<Id />
	</>
);

export const checkboxesInside = () => (
	<Form>
		<Field.Root name="color" disabled>
			<Field.Label>Color</Field.Label>
			<BaseCheckbox.Root>
				<Indicator />
			</BaseCheckbox.Root>
			<Field.Description>Text</Field.Description>
		</Field.Root>
		<Field.Root>
			<CheckboxGroup allValues={ [ 'a', 'b' ] } defaultValue={ [ 'a' ] }>
				<BaseCheckbox.Root parent />
				<BaseCheckbox.Root value="a">
					<Indicator />
				</BaseCheckbox.Root>
				<Field.Item disabled>
					<BaseCheckbox.Root value="b" />
				</Field.Item>
			</CheckboxGroup>
		</Field.Root>
		<Toolbar.Root>
			<Toolbar.Button render={ <BaseCheckbox.Root /> } nativeButton={ false } />
		</Toolbar.Root>
		<Id />
	</Form>
);

/** What a component gets, without the functions, whose names can be different. */
const Show = forwardRef( function Show( { children, ...props }, ref ) {
	const values = Object.fromEntries( Object.entries( props ).map( ( [ name, value ] ) => [ name, typeof value === 'function' ? 'function' : value ?? String( value ) ] ) );
	return (
		<output data-ref={ typeof ref }>
			{ JSON.stringify( values, Object.keys( values ).concat( 'color', 'margin' ).sort() ) }
			{ children }
		</output>
	);
} );

export const buttons = () => (
	<>
		{ [ {}, { disabled: true }, { disabled: true, focusableWhenDisabled: true }, { nativeButton: false }, { nativeButton: false, disabled: true }, { type: 'submit', onClick: noop, onKeyDown: undefined }, { tabIndex: 2, className: 'own' } ].map( ( props, index ) => (
			<p key={ index }>
				<BaseButton { ...props }>
					<Id />
				</BaseButton>
				<BaseButton { ...props } render={ <Show data-own="" className="inner" /> } />
				<Toggle { ...props } defaultPressed />
				<Button { ...props }>Text</Button>
				<IconButton { ...props } label="Label" icon={ icon } />
			</p>
		) ) }
		<Toolbar.Root disabled>
			<Toolbar.Button>A</Toolbar.Button>
			<Toolbar.Button focusableWhenDisabled={ false }>B</Toolbar.Button>
			<Toolbar.Button render={ <Toggle /> } />
		</Toolbar.Root>
	</>
);

const Element = ( { tag, state, attributes, ...props } ) => useRender( { defaultTagName: tag, state, stateAttributesMapping: attributes, props, ...props.own } );
const Lazy = lazy( async () => ( { default: ( props ) => <Show { ...props } /> } ) );

export const elements = () => (
	<>
		<Element tag="button" />
		<Element tag="button" type="submit" />
		<Element tag="img" />
		<Element tag="img" alt="Text" />
		<Element state={ { open: true, side: 'top', count: 0, isBig: true, none: null } } />
		<Element data-open="own" state={ { open: true } } />
		<Element state={ { open: true, size: 2 } } attributes={ { open: ( value ) => ( value ? { 'data-popup-open': '' } : null ), size: () => null } } />
		<Element own={ { enabled: false } } />
		<Element own={ { props: [ { className: 'a', style: { color: 'red' } }, undefined, { className: 'b', style: { margin: 1 } }, ( props ) => ( { ...props, title: props.className } ), { onClick: noop } ], render: <Show className="c" style={ { color: 'blue' } } /> } } />
		<Element own={ { props: [ Object.freeze( { title: 'a' } ), () => Object.freeze( { id: 'b' } ) ], className: 'c', style: { margin: 2 } } } />
		<Element own={ { props: [] } } />
		<Element own={ { render: ( props ) => <Show { ...props } /> } } onClick={ noop } onFocus={ undefined } className="a" />
		<Element own={ { render: <Lazy /> } } title="a">
			Text
		</Element>
		<Show { ...mergeProps( { onClick: noop, title: 'a' }, { onClick: undefined, title: undefined, online: undefined } ) } />
		<Show { ...mergeProps( undefined, { className: 'a' } ) } />
		<Show { ...mergeProps( ( props ) => ( { ...props, title: 'a' } ), { className: 'b' }, undefined, { className: undefined }, { className: 'c' } ) } />
	</>
);

export const layout = () => (
	<Stack direction="column" gap="md" className="own" style={ { gap: 5, margin: 1 } }>
		<Stack render={ <section title="a" /> } align="center" justify="end" wrap="wrap" />
		<Text variant="body-md" render={ <p /> }>
			<Link href="/">Link</Link>
		</Text>
		<Badge>New</Badge>
	</Stack>
);
