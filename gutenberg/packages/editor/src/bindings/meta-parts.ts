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
 * Returns where the value of a part is stored: the path in the value of the
 * meta, and the detail that is only known from somewhere else.
 *
 * @param args          The arguments.
 * @param args.property
 * @param part          The part.
 */
function parsePath( { property }: MetaArgs, part?: BlockBindingsSourceField ) {
	const path = property?.split( '.' ) ?? [];
	const detail =
		part?.entity || part?.elements ? ( path.pop() as string ) : undefined;
	return { path, detail };
}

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
 * Selects what a part of a field shows, with changes that are not saved. The
 * server does the same in `_wp_get_meta_part()`.
 *
 * @param select The select function.
 * @param meta   The meta of the post.
 * @param args   The arguments, with a `property`.
 * @param part   The part.
 * @return HTML, a list of it, or undefined when there is nothing to show.
 */
export function selectMetaPart(
	select: BindingSelect,
	meta: Meta | undefined,
	args: MetaArgs,
	part: BlockBindingsSourceField
): unknown {
	const { path, detail } = parsePath( args, part );
	const value = path.reduce< unknown >(
		( parent, name ) => ( parent as Meta | null | undefined )?.[ name ],
		meta?.[ args.key ]
	);
	if ( ! detail ) {
		return value ?? undefined;
	}

	const { getEntityRecord } = select( coreDataStore );
	const show = ( item: unknown ) => {
		if ( part.elements ) {
			const element = part.elements.find(
				( option ) => String( option.value ) === String( item ?? '' )
			);
			return element && element.value !== ''
				? escapeText( element.label )
				: undefined;
		}
		const record =
			item &&
			getEntityRecord(
				part.entity!.kind,
				part.entity!.name,
				item as number,
				{ context: 'view' }
			);
		return record
			? getDetail( record as unknown as EntityRecord, detail )
			: undefined;
	};
	return Array.isArray( value )
		? value.map( show ).filter( ( item ) => item !== undefined )
		: show( value );
}

/**
 * Puts a new value into the meta of a post.
 *
 * @param meta          The meta.
 * @param args          The arguments that select the part.
 * @param args.key
 * @param args.property
 * @param value         The new value.
 * @return The changed value of the key.
 */
export function setMetaPart(
	meta: Meta,
	{ key, property }: MetaArgs,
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
	return set( meta[ key ], property?.split( '.' ) ?? [] );
}
