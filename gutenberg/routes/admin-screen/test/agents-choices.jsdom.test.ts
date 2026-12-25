import { describe, expect, it } from 'vitest';
import {
	applyEdits,
	getAbilityText,
	getGroupState,
	getInheritedText,
	getOptions,
	getSameOption,
	getSummary,
} from '../agents/choices';
import type { Ability, Answer, Choice, Effect, Person } from '../agents/types';

const choice = (
	id: string,
	[ read, change, live, remove ]: Answer[]
): Choice => ( {
	id,
	label: id,
	short: id,
	answers: { read, change, live, delete: remove },
} );

// The same as `wp_get_ability_access_choices()`.
const CHOICES = [
	choice( 'off', [ 'off', 'off', 'off', 'off' ] ),
	choice( 'read', [ 'allow', 'off', 'off', 'off' ] ),
	choice( 'ask', [ 'allow', 'ask', 'ask', 'ask' ] ),
	choice( 'review', [ 'allow', 'allow', 'review', 'review' ] ),
	choice( 'draft', [ 'allow', 'allow', 'ask', 'ask' ] ),
	choice( 'change', [ 'allow', 'allow', 'allow', 'ask' ] ),
	choice( 'all', [ 'allow', 'allow', 'allow', 'allow' ] ),
];

const ability = ( ...cases: Effect[][] ): Ability => ( {
	name: 'x',
	label: 'x',
	group: 'x',
	category: 'x',
	isDeclared: true,
	cases: cases.map( ( effects ) => ( { label: '', effects, group: 'x' } ) ),
} );

const getIds = ( group: string, abilities: Ability[] ) =>
	getOptions( CHOICES, group, abilities ).map( ( { id } ) => id );

describe( 'getOptions', () => {
	it( 'only offers what makes a difference', () => {
		expect( getIds( 'media', [ ability( [ 'read' ] ) ] ) ).toEqual( [
			'off',
			'read',
		] );
		expect(
			getIds( 'users', [
				ability( [ 'read' ] ),
				ability( [ 'change' ] ),
				ability( [ 'delete' ] ),
			] )
		).toEqual( [ 'off', 'read', 'ask', 'change', 'all' ] );
	} );

	it( 'offers a review only for content', () => {
		const abilities = [
			ability( [ 'read' ] ),
			ability( [ 'change' ], [ 'live' ] ),
			ability( [ 'delete' ], [ 'live', 'delete' ] ),
		];
		expect( getIds( 'content', abilities ) ).toHaveLength( 7 );
		expect( getIds( 'plugins', abilities ) ).not.toContain( 'review' );
	} );

	it( 'offers everything for a group that is still empty', () => {
		expect( getIds( 'plugins', [] ) ).toHaveLength( 6 );
	} );
} );

it( 'shows a choice as the option with the same meaning', () => {
	const abilities = [ ability( [ 'read' ] ) ];
	const options = getOptions( CHOICES, 'media', abilities );
	expect( getSameOption( CHOICES[ 4 ], options, abilities ).id ).toBe(
		'read'
	);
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
		const state = getState( everyone );
		expect( getInheritedText( state.inherited ) ).toBe(
			'Administrators: change · Others: draft'
		);
		expect( getSummary( [ state ] ) ).toEqual( [
			'Content, for administrators: they can read and make changes, also to what visitors see. They ask before they delete.',
			'Content, for all others: they can read and make changes. They ask before visitors see one, and before they delete.',
		] );
		const same = getState( everyone, [ ability( [ 'read' ] ) ] );
		expect( getInheritedText( same.inherited ) ).toBe( 'read' );
		expect( getSummary( [ same ] ) ).toEqual( [
			'Content: they can only read.',
		] );
	} );

	it( 'takes what everyone has, and then the default', () => {
		const role = getPerson( {} );
		expect( getState( role ).inherited[ 0 ].id ).toBe( 'draft' );
		expect(
			getState( role, abilities, { groups: { x: 'ask' }, abilities: {} } )
				.inherited[ 0 ].id
		).toBe( 'ask' );
	} );

	it( 'only names visitors where they see it, and nothing without rights', () => {
		expect(
			getSummary( [
				getState( getPerson( { defaults: [ 'change' ] } ), [
					ability( [ 'change' ] ),
					ability( [ 'delete' ] ),
				] ),
				getState( getPerson( { cannot: [ 'x:x' ] } ) ),
			] )
		).toEqual( [
			'Content: they can read and make changes. They ask before they delete.',
		] );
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
