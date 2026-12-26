import { describe, expect, it } from 'vitest';
import {
	applyEdits,
	getAbilityText,
	getGroupState,
	getInheritedText,
	OTHER_APPS,
} from '../app-permissions/choices';
import type {
	Ability,
	Answer,
	Choice,
	Effect,
	Person,
} from '../app-permissions/types';

const choice = (
	id: string,
	[ read, change, live, remove, person ]: Answer[]
): Choice => ( {
	id,
	label: id,
	short: id,
	hint: '',
	answers: {
		read,
		change,
		live,
		delete: remove,
		person,
		always: person === 'off' ? 'off' : 'ask',
	},
} );

// The same as `wp_get_ability_access_choices()`.
const CHOICES = [
	choice( 'off', [ 'off', 'off', 'off', 'off', 'off' ] ),
	choice( 'read', [ 'allow', 'off', 'off', 'off', 'ask' ] ),
	choice( 'ask', [ 'allow', 'ask', 'ask', 'ask', 'ask' ] ),
	choice( 'review', [ 'allow', 'allow', 'review', 'review', 'ask' ] ),
	choice( 'draft', [ 'allow', 'allow', 'ask', 'ask', 'ask' ] ),
	choice( 'change', [ 'allow', 'allow', 'allow', 'ask', 'ask' ] ),
	choice( 'all', [ 'allow', 'allow', 'allow', 'allow', 'allow' ] ),
];

const ability = ( ...cases: Effect[][] ): Ability => ( {
	name: 'x',
	label: 'x',
	group: 'x',
	category: 'x',
	isDeclared: true,
	cases: cases.map( ( effects ) => ( { label: '', effects, group: 'x' } ) ),
} );

it( 'takes a choice away with null', () => {
	expect(
		applyEdits(
			{ groups: { a: 'read', b: 'all' }, abilities: {} },
			{ groups: { a: null }, abilities: { x: 'off' } }
		)
	).toEqual( { groups: { b: 'all' }, abilities: { x: 'off' } } );
} );

describe( 'the state of a group', () => {
	const group = { id: 'x', label: 'Content' };
	const none = { groups: {}, abilities: {} };
	const abilities = [
		ability( [ 'read' ] ),
		ability( [ 'change' ], [ 'live' ] ),
		ability( [ 'delete' ] ),
	];
	const getPerson = ( person: Partial< Person > ): Person => ( {
		scope: 'roles',
		id: 'x',
		name: 'x',
		section: '',
		about: '',
		settings: none,
		defaults: [ 'draft' ],
		cannot: [],
		...person,
	} );
	const everyone = getPerson( {
		scope: 'everyone',
		defaults: [ 'change', 'draft' ],
	} );
	const getState = ( person: Person, used = abilities, all = none ) =>
		getGroupState( person, person.settings, all, group, CHOICES, used );

	it( 'says what administrators and others have, only when it differs', () => {
		expect( getInheritedText( getState( everyone ).inherited ) ).toBe(
			'Administrators: change · Others: draft'
		);
		expect(
			getInheritedText(
				getState( { ...everyone, defaults: [ 'ask', 'ask' ] } )
					.inherited
			)
		).toBe( 'ask' );
	} );

	it( 'shows the rule, also when nothing changes anything yet', () => {
		const state = getState( getPerson( {} ), [ ability( [ 'read' ] ) ] );
		expect( state.inherited[ 0 ].id ).toBe( 'draft' );
		expect( state.hasChanges ).toBe( false );
		expect( state.isReadOnly ).toBe( false );
	} );

	it( 'is read-only when the role has no rights for more', () => {
		const get = { ...ability( [ 'read' ] ), name: 'get' };
		const state = getState( getPerson( { cannot: [ 'x:x' ] } ), [
			get,
			ability( [ 'change' ] ),
		] );
		expect( state.isReadOnly ).toBe( true );
		expect( state.isUsable ).toBe( true );
	} );

	it( 'takes what everyone has, and then the default', () => {
		const role = getPerson( {} );
		const all = { groups: { x: 'ask' }, abilities: {} };
		expect( getState( role ).inherited[ 0 ].id ).toBe( 'draft' );
		expect( getState( role, abilities, all ).inherited[ 0 ].id ).toBe(
			'ask'
		);
		const other = getPerson( {
			scope: 'apps',
			id: OTHER_APPS,
			defaults: [],
		} );
		expect( getState( other, abilities, all ).inherited ).toEqual( [] );
	} );

	it( 'says what happens to an ability, with the limit for everyone', () => {
		const answers = {
			allow: 'Allowed',
			ask: 'Ask first',
			review: 'Review',
			off: 'Off',
		};
		const change = {
			...ability(),
			cases: [
				{ label: 'Draft', effects: [ 'change' as const ], group: 'x' },
				{ label: 'Live', effects: [ 'live' as const ], group: 'x' },
			],
		};
		const get = ( ids: number[], limit?: Answer ) =>
			getAbilityText(
				change,
				ids.map( ( id ) => CHOICES[ id ] ),
				limit,
				answers
			);
		expect( get( [ 4 ] ) ).toBe( 'Draft: Allowed · Live: Ask first' );
		expect( get( [ 5 ] ) ).toBe( 'Allowed' );
		expect( get( [ 4 ], 'ask' ) ).toBe( 'Ask first' );
		expect( get( [ 5, 2 ] ) ).toBe(
			'Administrators: Allowed · Others: Ask first'
		);
		expect( get( [] ) ).toBe( '' );
	} );
} );
