import type { SelectFunction } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { decodeEntities } from '@wordpress/html-entities';
import { store } from './store';
import TermsDialog from './terms-dialog';
import { unlock } from '../../lock-unlock';

const { getContentStates } = unlock( blockEditorPrivateApis );

interface EditedPost {
	meta?: Record< string, unknown >;
	featured_media?: number;
	excerpt?: string | { raw?: string };
}

/**
 * Checks if a field has nothing to show. A group is empty when all of its parts are.
 *
 * Mirror of `_wp_is_empty_field()`.
 *
 * @param value The value.
 */
export const isEmptyField = ( value: unknown ): boolean =>
	value && typeof value === 'object'
		? Object.values( value ).every( isEmptyField )
		: value === null ||
			value === undefined ||
			value === false ||
			String( value ).trim() === '';

/**
 * Returns which states changes that are not saved start and end.
 *
 * Someone who empties a field sees right away what that does to the layout. For what only PHP
 * knows, the canvas waits for the save.
 *
 * @param edits                The changes.
 * @param edits.meta
 * @param edits.featured_media
 * @param edits.excerpt
 */
export function getStatesOfEdits( {
	meta,
	featured_media: featuredMedia,
	excerpt,
}: EditedPost ) {
	const states: [ string, boolean ][] = [];
	if ( meta ) {
		for ( const { name, metaKey } of getContentStates() ) {
			if ( metaKey && metaKey in meta ) {
				states.push( [ name, isEmptyField( meta[ metaKey ] ) ] );
			}
		}
	}
	if ( featuredMedia !== undefined ) {
		states.push( [ '-no-image', ! featuredMedia ] );
	}
	if ( excerpt !== undefined ) {
		states.push( [
			'-no-excerpt',
			isEmptyField(
				typeof excerpt === 'object' ? excerpt?.raw : excerpt
			),
		] );
	}
	return states;
}

/** The last result for each post, because a selector returns the same array for the same states. */
const lastStates = new Map< number, string[] >();

/**
 * Tells the block editor which states posts are in, such as an event that is sold out. It is a setting,
 * because the block editor makes no requests.
 */
export const contentStates = {
	selectStates( select: SelectFunction, postType: string, postId: number ) {
		const { getEntityRecord, getEntityRecordNonTransientEdits } =
			select( coreStore );
		const post = getEntityRecord( 'postType', postType, postId ) as
			{ modified?: string } | undefined;
		// What the server says can be different after each save.
		const saved = select( store ).getStates( postId, post?.modified );
		const changes = getStatesOfEdits(
			getEntityRecordNonTransientEdits( 'postType', postType, postId )
		);
		if ( ! saved || changes.length === 0 ) {
			return saved;
		}
		const changed = new Map( changes );
		const states = [
			...saved.filter( ( name ) => changed.get( name ) !== false ),
			...changes
				.filter(
					( [ name, isIn ] ) => isIn && ! saved.includes( name )
				)
				.map( ( [ name ] ) => name ),
		];
		const last = lastStates.get( postId );
		if ( last?.join() === states.join() ) {
			return last;
		}
		lastStates.set( postId, states );
		return states;
	},
	selectExample: ( select: SelectFunction, postType: string, name: string ) =>
		select( store ).getExample( postType, name ),
	selectTermName( select: SelectFunction, taxonomy: string, term: string ) {
		const { getEntityRecord, getEntityRecords } = select( coreStore );
		const id = /^id-(\d+)$/.exec( term )?.[ 1 ];
		const found = (
			id
				? getEntityRecord( 'taxonomy', taxonomy, Number( id ) )
				: getEntityRecords( 'taxonomy', taxonomy, {
						slug: term,
					} )?.[ 0 ]
		) as { name: string } | undefined;
		return found && decodeEntities( found.name );
	},
	TermsDialog,
};
