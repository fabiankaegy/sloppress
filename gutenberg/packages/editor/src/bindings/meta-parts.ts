import { getBlockBindingsSource } from '@wordpress/blocks';
import type { BlockBindingsSourceField } from '@wordpress/blocks';
import { store as coreDataStore } from '@wordpress/core-data';
import { decodeEntities } from '@wordpress/html-entities';
import { escapeText } from '../components/bits/html';
import type { BindingSelect } from './types';

export type MetaArgs = { key: string; property?: string };

type Meta = Record< string, unknown >;

type EntityRecord = {
	name?: string;
	title?: { rendered: string };
	link?: string;
	source_url?: string;
	alt_text?: string;
	caption?: { rendered: string };
};

const SOURCE = 'core/post-meta';

/**
 * Returns the parts of the fields that a block can show, as PHP declares them
 * in `_wp_get_meta_parts()`.
 *
 * @param postType The post type.
 */
export const getMetaParts = ( postType?: string ) =>
	( getBlockBindingsSource( SOURCE )?.fields ?? [] ).filter(
		( { post_types: postTypes } ) =>
			! postTypes?.length || ! postType || postTypes.includes( postType )
	);

/**
 * Finds the part that the arguments of a binding select.
 *
 * @param args          The arguments.
 * @param args.key
 * @param args.property
 * @param postType      The post type.
 */
export const findMetaPart = (
	{ key, property }: MetaArgs,
	postType?: string
): BlockBindingsSourceField | undefined =>
	getMetaParts( postType ).find(
		( { args } ) => args.key === key && args.property === property
	);

/**
 * Whether a part only refers to what it shows, such as the ID of an image to
 * its address. Nobody can edit that in the place where it shows.
 *
 * @param field The part.
 */
export const isReference = ( field: BlockBindingsSourceField ) =>
	!! ( field.entity || field.elements );

function getDetail( record: EntityRecord, detail: string ) {
	switch ( detail ) {
		case 'url':
			return record.source_url;
		case 'link':
			return record.link;
		case 'alt':
			return escapeText( record.alt_text ?? '' );
		case 'caption':
			return record.caption?.rendered
				.trim()
				.replace( /^<p>|<\/p>$/g, '' );
		default:
			// Titles are HTML. Names of users and terms are too, with entities.
			return (
				record.title?.rendered ??
				escapeText( decodeEntities( record.name ?? '' ) )
			);
	}
}

/**
 * Selects what a part of a value shows. The server does the same in
 * `_wp_get_meta_part()` and `_wp_get_item_part()`.
 *
 * @param select   The select function.
 * @param value    The value, such as a group or the ID of an image.
 * @param property Where the part is in the value.
 * @param field    The part.
 * @return HTML, a list of it, or undefined when there is nothing to show.
 */
export function selectPart(
	select: BindingSelect,
	value: unknown,
	property: string | undefined,
	field: BlockBindingsSourceField
): unknown {
	const path = property?.split( '.' ) ?? [];
	// The last name is a detail that is only known from somewhere else.
	const detail = isReference( field ) ? path.pop() : undefined;
	const stored = path.reduce< unknown >(
		( parent, name ) => ( parent as Meta | null | undefined )?.[ name ],
		value
	);
	if ( ! detail ) {
		return stored ?? undefined;
	}

	const { getEntityRecord } = select( coreDataStore );
	const show = ( item: unknown ) => {
		if ( field.elements ) {
			const element = field.elements.find(
				( option ) => String( option.value ) === String( item ?? '' )
			);
			return element && element.value !== ''
				? escapeText( element.label )
				: undefined;
		}
		const record =
			item &&
			getEntityRecord(
				field.entity!.kind,
				field.entity!.name,
				item as number,
				{ context: 'view' }
			);
		return record
			? getDetail( record as unknown as EntityRecord, detail )
			: undefined;
	};
	return Array.isArray( stored )
		? stored.map( show ).filter( ( item ) => item !== undefined )
		: show( stored );
}

/**
 * Puts a new value into a copy of a group.
 *
 * @param group    The group.
 * @param property Where the value belongs. Without it, the new value replaces
 *                 the group.
 * @param value    The new value.
 */
export function setPart(
	group: unknown,
	property: string | undefined,
	value: unknown
): unknown {
	const set = ( parent: unknown, path: string[] ): unknown =>
		path.length
			? {
					...( parent as Meta | null | undefined ),
					[ path[ 0 ] ]: set(
						( parent as Meta | null | undefined )?.[ path[ 0 ] ],
						path.slice( 1 )
					),
				}
			: value;
	return set( group, property?.split( '.' ) ?? [] );
}

/** A field in the menu that connects a block. */
export type ListedField = {
	label: string;
	args: Record< string, unknown >;
	type?: string;
	alongside?: Record< string, BlockBindingsSourceField[ 'args' ] >;
	items?: BlockBindingsSourceField[];
};

/**
 * Returns the parts that a block can be connected to.
 *
 * @param parts All parts of a field.
 */
export const getListedParts = (
	parts: BlockBindingsSourceField[]
): ListedField[] =>
	parts
		.filter( ( { type } ) => type !== 'raw' )
		.map( ( { label, args, type, items } ) => ( {
			label,
			args,
			type: { id: 'number', list: 'array' }[ type as string ] ?? 'string',
			...( items && { items } ),
			...( args.property?.match( /(^|\.)url$/ ) && {
				alongside: getImageParts( args, parts ),
			} ),
		} ) );

/**
 * Returns the parts of an image that a block gets together with its address.
 *
 * @param args          The arguments of the address.
 * @param args.key
 * @param args.property
 * @param parts         All parts.
 */
function getImageParts(
	{ key, property }: BlockBindingsSourceField[ 'args' ],
	parts: BlockBindingsSourceField[]
) {
	const path = property.split( '.' ).slice( 0, -1 );
	const find = ( name?: string ) => {
		const other = [ ...path, name ].filter( Boolean ).join( '.' );
		return parts.find(
			( { args } ) =>
				args.key === key && ( args.property ?? '' ) === other
		)?.args;
	};
	return Object.fromEntries(
		[
			[ 'id', find() ],
			[ 'alt', find( 'alt' ) ],
		].filter( ( [ , args ] ) => args )
	) as Record< string, BlockBindingsSourceField[ 'args' ] >;
}
