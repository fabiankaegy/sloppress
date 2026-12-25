import { describe, expect, it } from 'vitest';
import {
	applyEdits,
	getOptions,
	getSameOption,
	getSummary,
} from '../agents/choices';
import type { Ability, Answer, Choice, Effect } from '../agents/types';

const choice = (
	id: string,
	[ read, change, live, remove ]: Answer[]
): Choice => ( {
	id,
	label: id,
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

it( 'says what agents can do, and only names visitors where they see it', () => {
	const change = CHOICES[ 5 ];
	const group = ( label: string ) => ( { id: label, label } );
	expect(
		getSummary( [
			{
				group: group( 'Content' ),
				choice: change,
				abilities: [ ability( [ 'change' ], [ 'live' ] ) ],
			},
			{
				group: group( 'Users' ),
				choice: change,
				abilities: [ ability( [ 'change' ] ) ],
			},
			{
				group: group( 'Media' ),
				choice: CHOICES[ 1 ],
				abilities: [ ability( [ 'read' ] ) ],
			},
			{
				group: group( 'Design' ),
				choice: CHOICES[ 1 ],
				abilities: [ ability( [ 'read' ] ) ],
			},
		] )
	).toEqual( [
		'Content: they can read and make changes, also to what visitors see. They ask before they delete.',
		'Users: they can read and make changes. They ask before they delete.',
		'Media and Design: they can only read.',
	] );
} );
