import { Button, Icon, Tooltip } from '@wordpress/components';
import { arrowLeft, check, moreVertical } from '@wordpress/icons';
import { clsx } from 'clsx';
import classes from 'clsx';
import { useId } from 'react';

const Id = () => <i id={ useId() } />;
const noop = () => {};

// Some of these props are deprecated.
console.warn = noop;

export const buttons = () => (
	<>
		{ [
			{},
			{ children: 'Text' },
			{ text: 'Text', icon: check },
			{ text: 'Text', icon: check, iconPosition: 'right', iconSize: 12 },
			{ icon: moreVertical, label: 'Options' },
			{ icon: moreVertical, label: 'Options', showTooltip: false, children: <Id /> },
			{ icon: 'admin-post', label: 'Options', showTooltip: true, tooltipPosition: 'bottom left', children: 'Text' },
			{ icon: check, children: [ null, false, '' ] },
			{ icon: check, children: <>{ null }</> },
			{ icon: check, children: <><Id /></> },
			{ icon: check, children: <b className="components-tooltip" /> },
			{ icon: check, children: 0 },
			{ shortcut: 'Ctrl+S', children: [ <Id key="a" />, 'Text' ] },
			{ description: 'Description', label: 'Label', children: 'Text' },
			{ description: 'Description', describedBy: 'Other', 'aria-describedby': 'own', 'aria-label': 'own' },
			{ describedBy: 'Other' },
			{ describedBy: 'Other', description: undefined },
			{ disabled: true },
			{ disabled: true, accessibleWhenDisabled: true, onClick: noop, label: 'Label' },
			{ disabled: true, __experimentalIsFocusable: true },
			{ disabled: true, __experimentalIsFocusable: true, accessibleWhenDisabled: false, label: 'Label' },
			{ disabled: true, href: '/' },
			{ href: '/', target: '_blank', rel: 'me', 'aria-pressed': true, 'aria-checked': true, label: 'Label' },
			{ href: '' },
			{ href: undefined, target: '_blank' },
			{ type: 'submit', id: 'own', 'data-a': 1, className: 'own', style: { color: 'red' }, tabIndex: 1 },
			{ className: [ 'a', { b: true } ] },
			{ isPressed: true },
			{ isPressed: true, 'aria-pressed': undefined },
			{ isPressed: false, 'aria-pressed': 'mixed' },
			{ 'aria-pressed': 'true', 'aria-checked': false, 'aria-selected': true },
			{ __next40pxDefaultSize: true, isBusy: true, isDestructive: true, variant: 'primary' },
			{ variant: 'secondary', isPrimary: true, size: 'compact', isSmall: true },
			{ variant: 'tertiary', size: 'small' },
			{ variant: 'link', size: null, isSmall: true },
			{ isDefault: true, isSmall: true },
			{ isPrimary: true },
			{ isTertiary: true, isSecondary: true },
			{ isSecondary: true, isLink: true },
			{ isLink: true, size: 'default' },
		].map( ( props, index ) => (
			<Button key={ index } { ...props } />
		) ) }
		<Tooltip text="Outer">
			<Button label="Inner" icon={ <Icon icon={ arrowLeft } className="own" /> }>
				<Id />
			</Button>
		</Tooltip>
	</>
);

class Styles {
	own = true;
}
Styles.prototype.inherited = true;

const VALUES = [
	[],
	[ '' ],
	[ 'a', null, undefined, false, true, 0, 'b' ],
	[ 1, 0.5, -0, NaN, Infinity, 5n ],
	[ [ 'a', [ '', [ 'b' ] ], { c: 1, d: 0, e: '', f: 'x', g: null, h: NaN } ], 'i' ],
	[ { b: true, 2: true, 1: [], 'c d': {} }, {} ],
	[ new Styles(), Object.create( { a: true, b: false } ), new Map( [ [ 'a', 1 ] ] ), new Date( 0 ), Object.assign( [ 'a' ], { b: true } ) ],
	[ noop, Object.assign( () => {}, { a: true } ), Symbol( 'a' ), new String( 'ab' ) ],
	[ { get a() { return true; }, get b() { return false; }, [ Symbol( 'a' ) ]: true } ],
	[ Object.defineProperty( { a: true }, 'b', { value: true } ), Object.assign( Object.create( null ), { c: 1 } ) ],
	[ new Proxy( { a: 1, b: 1 }, { get: ( target, name ) => name === 'b' } ) ],
];

export const joined = () => VALUES.map( ( values, index ) => <p key={ index } className={ `(${ clsx( ...values ) })` } title={ `(${ classes( ...values ) })` } /> );
