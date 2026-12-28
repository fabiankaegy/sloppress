import { describe, expect, it } from 'vitest';
import {
	applyEdits,
	getAbilitiesWithMore,
	getAbilityText,
	getGroupState,
	isOpening,
	alwaysAsks,
	getAnswer,
	getEffective,
	getEffectiveAnswer,
	OTHER_APPS,
} from '../connections/choices';
import type {
	Ability,
	Answer,
	Choice,
	Effect,
	Person,
} from '../connections/limit-types';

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
		hasPassword: false,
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

	it( 'has only choices that mean something else in the group', () => {
		const get = ( ...cases: Effect[][] ) => {
			const { options, inherited } = getState( getPerson( {} ), [
				ability( ...cases ),
			] );
			return [ options.map( ( { id } ) => id ).join(), inherited?.id ];
		};
		// Such as users: a person always decides.
		expect( get( [ 'change', 'person', 'always' ] ) ).toEqual( [
			'off,read,ask',
			'ask',
		] );
		// Such as settings.
		expect( get( [ 'live', 'delete', 'person' ] ) ).toEqual( [
			'off,read,ask,all',
			'ask',
		] );
		// Such as media.
		expect( get( [ 'change' ], [ 'live', 'person' ] ) ).toEqual( [
			'off,read,ask,draft,all',
			'draft',
		] );
		// Nobody knows what comes.
		expect( get( [ 'read' ] ) ).toEqual( [
			'off,read,ask,draft,all',
			'draft',
		] );
	} );

	it( 'takes what everyone has, and then the default', () => {
		const role = getPerson( {} );
		const all = { groups: { x: 'ask' }, abilities: {} };
		expect( getState( role ).inherited?.id ).toBe( 'draft' );
		expect( getState( role, abilities, all ).inherited?.id ).toBe( 'ask' );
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
				{ client: 'app' },
				[
					getPerson( {
						scope: 'everyone',
						settings: {
							groups: {},
							abilities: limit ? { x: limit } : {},
						},
					} ),
					getPerson( {
						scope: 'apps',
						id: 'app',
						settings: {
							groups: id ? { x: id } : {},
							abilities: {},
						},
					} ),
				] as Person[],
				CHOICES,
				answers
			);
		expect( get( 'draft' ) ).toBe( 'Draft: Allowed · Live: Ask first' );
		expect( get( 'all' ) ).toBe( 'Allowed' );
		expect( get( 'draft', 'ask' ) ).toBe( 'Ask first' );
		expect( get() ).toBe( '' );
	} );

	it( 'knows what no choice allows', () => {
		expect(
			alwaysAsks( ability( [ 'change', 'person', 'always' ] ) )
		).toBe( true );
		expect( alwaysAsks( ability( [ 'change', 'person' ] ) ) ).toBe( false );
		const all = CHOICES[ CHOICES.length - 1 ];
		expect( getAnswer( all, [ 'delete', 'person' ] ) ).toBe( 'allow' );
		expect( getAnswer( all, [ 'change', 'always' ] ) ).toBe( 'ask' );
	} );
} );

describe( 'what counts for the app of a person', () => {
	const person = (
		scope: Person[ 'scope' ],
		id: string,
		content?: string
	): Person => ( {
		scope,
		id,
		name: id,
		section: '',
		about: '',
		hasPassword: false,
		settings: {
			groups: content
				? { x: content }
				: ( {} as Record< string, string > ),
			abilities: {},
		},
		default: 'draft',
		cannot: [],
	} );
	const get = ( people: Person[], roles = [ 'editor' ] ) => {
		const { choices, isLimited } = getEffective(
			'x',
			'app',
			roles,
			[ person( 'everyone', '' ), ...people ],
			CHOICES
		);
		return [ choices.map( ( { id } ) => id ).join(), isLimited ];
	};

	it( 'is the default without any choice', () => {
		expect( get( [] ) ).toEqual( [ 'draft', false ] );
	} );

	it( 'is the choice for the app, and otherwise the one for all other apps', () => {
		const others = person( 'apps', OTHER_APPS, 'read' );
		expect( get( [ others ] ) ).toEqual( [ 'read', false ] );
		expect( get( [ others, person( 'apps', 'app', 'ask' ) ] ) ).toEqual( [
			'ask',
			false,
		] );
	} );

	it( 'is never more than the role allows', () => {
		const app = person( 'apps', 'app', 'all' );
		expect( get( [ app ] ) ).toEqual( [ 'draft', true ] );
		expect( get( [ app, person( 'roles', 'editor', 'all' ) ] ) ).toEqual( [
			'all',
			false,
		] );
		expect(
			get(
				[
					app,
					person( 'roles', 'editor', 'all' ),
					person( 'roles', 'author', 'read' ),
				],
				[ 'editor', 'author' ]
			)
		).toEqual( [ 'read', true ] );
	} );

	it( 'names both when none of them is stricter in everything', () => {
		expect(
			get( [
				person( 'roles', 'editor', 'review' ),
				person( 'apps', 'app', 'ask' ),
			] )
		).toEqual( [ 'ask,review', true ] );
	} );
} );

describe( 'exceptions for single abilities', () => {
	const person = (
		scope: Person[ 'scope' ],
		id: string,
		group?: string,
		exception?: Answer
	) =>
		( {
			scope,
			id,
			settings: {
				groups: group ? { x: group } : {},
				abilities: exception ? { x: exception } : {},
			},
			default: 'draft',
		} ) as unknown as Person;
	const live = ability( [ 'live' ] );
	const who = { roles: [ 'editor' ], client: 'app' };
	const get = ( people: Person[], item = live ) =>
		getEffectiveAnswer( 'x', item.cases[ 0 ], who, people, CHOICES );

	it( 'count for an app, no matter whose they are', () => {
		const everyone = person( 'everyone', '', 'read', 'allow' );
		expect( get( [ everyone ] ) ).toBe( 'allow' );
		expect( get( [ everyone, person( 'roles', 'editor', 'ask' ) ] ) ).toBe(
			'ask'
		);
		expect(
			get( [
				person( 'everyone', '', 'read' ),
				person( 'roles', 'editor', 'read', 'allow' ),
				person( 'apps', OTHER_APPS, 'read', 'allow' ),
			] )
		).toBe( 'allow' );
		expect( get( [ everyone, person( 'apps', 'app', 'read' ) ] ) ).toBe(
			'off'
		);
		// No setting changes that.
		expect( get( [ everyone ], ability( [ 'change', 'always' ] ) ) ).toBe(
			'ask'
		);
	} );

	it( 'are named when they allow more than the group says', () => {
		const names = ( people: Person[] ) =>
			getAbilitiesWithMore( [ live ], who, people, CHOICES ).length;
		expect( names( [ person( 'everyone', '', 'ask', 'allow' ) ] ) ).toBe(
			1
		);
		expect( names( [ person( 'everyone', '', 'ask', 'off' ) ] ) ).toBe( 0 );
		expect( names( [ person( 'everyone', '', 'all', 'allow' ) ] ) ).toBe(
			0
		);
	} );

	it( 'are a question when visitors see something without one after it', () => {
		const everyone = person( 'everyone', '', 'all' );
		const limited = [ everyone, person( 'apps', 'app', 'read' ) ];
		const open = ( before: Person[], after: Person[] ) =>
			isOpening( [ live ], who, before, after, CHOICES );
		// Also when a limit goes away.
		expect( open( limited, [ everyone ] ) ).toBe( true );
		expect( open( [ everyone ], limited ) ).toBe( false );
		// The app of an editor, who can do more than everyone.
		const people = [
			person( 'everyone', '' ),
			person( 'roles', 'editor', 'all' ),
		];
		expect(
			isOpening(
				[ live ],
				{ client: OTHER_APPS },
				[ ...people, person( 'apps', OTHER_APPS, 'read' ) ],
				people,
				CHOICES
			)
		).toBe( true );
		expect(
			open( limited, [
				everyone,
				person( 'apps', 'app', 'read', 'allow' ),
			] )
		).toBe( true );
	} );
} );
