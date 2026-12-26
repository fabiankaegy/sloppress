import { describe, expect, it } from 'vitest';
import {
	applyEdits,
	getAbilityText,
	getGroupState,
	alwaysAsks,
	getAnswer,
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
		default: 'draft',
		cannot: [],
		...person,
	} );
	const getState = ( person: Person, used = abilities, all = none ) =>
		getGroupState( person, person.settings, all, group, CHOICES, used );

	it( 'shows the rule, also when nothing changes anything yet', () => {
		const state = getState( getPerson( {} ), [ ability( [ 'read' ] ) ] );
		expect( state.inherited?.id ).toBe( 'draft' );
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
		expect( getState( role ).inherited?.id ).toBe( 'draft' );
		expect( getState( role, abilities, all ).inherited?.id ).toBe(
			'ask'
		);
		const other = getPerson( {
			scope: 'apps',
			id: OTHER_APPS,
			default: '',
		} );
		expect( getState( other, abilities, all ).inherited ).toBeUndefined();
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
		const get = ( id?: string, limit?: Answer ) =>
			getAbilityText(
				change,
				CHOICES.find( ( item ) => item.id === id ),
				limit,
				answers
			);
		expect( get( 'draft' ) ).toBe( 'Draft: Allowed · Live: Ask first' );
		expect( get( 'all' ) ).toBe( 'Allowed' );
		expect( get( 'draft', 'ask' ) ).toBe( 'Ask first' );
		expect( get() ).toBe( '' );
	} );

	it( 'knows what no choice allows', () => {
		expect( alwaysAsks( ability( [ 'change', 'person', 'always' ] ) ) ).toBe(
			true
		);
		expect( alwaysAsks( ability( [ 'change', 'person' ] ) ) ).toBe( false );
		const all = CHOICES[ CHOICES.length - 1 ];
		expect( getAnswer( all, [ 'delete', 'person' ] ) ).toBe( 'allow' );
		expect( getAnswer( all, [ 'change', 'always' ] ) ).toBe( 'ask' );
	} );
} );
