import { store as coreStore } from '@wordpress/core-data';
import { RichTextData } from '@wordpress/rich-text';
import { getQueryArgs } from '@wordpress/url';
import type { MarkRange } from '../plugin-canvas-mark/use-text-highlight';
import type { Block, Select } from './types';

interface Link {
	url?: string;
	id?: string;
	type?: string;
	range?: MarkRange;
}

export interface LinkedPost {
	id: number;
	status: string;
	title?: { rendered?: string };
}

const PER_PAGE = 100;

const linksByAttributes = new WeakMap< object, Link[] >();

/**
 * Returns the links in the texts of a block, and the one of a button.
 *
 * @param block            The block.
 * @param block.name       Its name.
 * @param block.attributes Its attributes, which are the same object until they change.
 * @return The links.
 */
export function getLinks( {
	name,
	attributes,
}: Pick< Block, 'name' | 'attributes' > ): Link[] {
	let links = linksByAttributes.get( attributes );
	if ( links ) {
		return links;
	}
	links = [];
	if ( name === 'core/button' && attributes.url ) {
		links.push( { url: attributes.url } );
	}
	for ( const [ attributeKey, value ] of Object.entries( attributes ) ) {
		if ( ! ( value instanceof RichTextData ) ) {
			continue;
		}
		let current: { format: object; range: MarkRange } | undefined;
		// The array is empty where the text has no format.
		value.formats.forEach( ( formats, index ) => {
			const format = formats?.find(
				( { type } ) => type === 'core/link'
			);
			if ( ! format ) {
				return;
			}
			if ( current?.format === format && current.range.end === index ) {
				current.range.end++;
				return;
			}
			const range = { attributeKey, start: index, end: index + 1 };
			current = { format, range };
			links!.push( { ...format.attributes, range } );
		} );
	}
	linksByAttributes.set( attributes, links );
	return links;
}

/**
 * Returns the address of the site.
 *
 * @param select The `select` function.
 * @return The address, once it is known.
 */
const getHome = ( select: Select ) =>
	(
		select( coreStore ).getEntityRecord(
			'root',
			'__unstableBase',
			undefined
		) as { home?: string } | undefined
	 )?.home;

/**
 * Returns the type and the ID of the post that a link leads to. The address
 * only tells it for a post without a permalink, such as a new draft.
 *
 * @param link The link.
 * @param home The address of the site.
 * @return The type and the ID, or undefined.
 */
function getTarget( link: Link, home?: string ) {
	const { id, type, url } = link;
	if ( id && type ) {
		return { type, id: Number( id ) };
	}
	if ( ! home || ! url?.startsWith( home ) ) {
		return undefined;
	}
	const args = getQueryArgs( url ) as Record< string, string >;
	return args.page_id
		? { type: 'page', id: Number( args.page_id ) }
		: { type: args.post_type ?? 'post', id: Number( args.p ) };
}

/**
 * The posts that nobody can visit, by ID. It stays the same object until that changes,
 * also while a request runs, so that marks do not disappear when someone adds a link.
 */
let unpublished = new Map< number, LinkedPost >();

/**
 * Finds out which of the linked posts nobody can visit, with one request for
 * each post type.
 *
 * @param blocks The blocks.
 * @param select The `select` function.
 * @return The posts.
 */
export function findUnpublishedPosts( blocks: Block[], select: Select ) {
	const links = blocks.flatMap( getLinks );
	if ( ! links.length ) {
		return unpublished;
	}
	const { getEntityRecords, getPostTypes, hasFinishedResolution } =
		select( coreStore );
	const postTypes = getPostTypes( { per_page: -1 } )?.map(
		( { slug } ) => slug
	);
	const statuses = getEntityRecords( 'root', 'status', {
		per_page: -1,
	} ) as { slug: string; public: boolean; private: boolean }[] | null;
	if ( ! postTypes || ! statuses ) {
		return unpublished;
	}

	const idsByType = new Map< string, Set< number > >();
	const home = getHome( select );
	for ( const link of links ) {
		const { type, id } = getTarget( link, home ) ?? {};
		// Links to a category, or to a file, have an ID too.
		if ( id && type !== 'attachment' && postTypes.includes( type! ) ) {
			idsByType.set(
				type!,
				( idsByType.get( type! ) ?? new Set() ).add( id )
			);
		}
	}

	const status = statuses
		.filter( ( item ) => ! item.public && ! item.private )
		.map( ( { slug } ) => slug );
	const found = new Map< number, LinkedPost >();
	for ( const [ type, ids ] of idsByType ) {
		const include = [ ...ids ].sort( ( a, b ) => a - b );
		for ( let start = 0; start < include.length; start += PER_PAGE ) {
			const query = [
				'postType',
				type,
				{
					include: include.slice( start, start + PER_PAGE ),
					per_page: PER_PAGE,
					status,
					_fields: 'id,status,title',
				},
			] as const;
			const records = getEntityRecords( ...query ) as LinkedPost[] | null;
			if (
				! records &&
				! hasFinishedResolution( 'getEntityRecords', [ ...query ] )
			) {
				return unpublished;
			}
			records?.forEach( ( record ) => found.set( record.id, record ) );
		}
	}
	if (
		found.size !== unpublished.size ||
		[ ...found ].some( ( [ id, post ] ) => unpublished.get( id ) !== post )
	) {
		unpublished = found;
	}
	return unpublished;
}

export function getUnpublishedPost( link: Link, select: Select ) {
	return unpublished.get( getTarget( link, getHome( select ) )?.id ?? 0 );
}
