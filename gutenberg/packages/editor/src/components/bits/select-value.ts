import { __unstableSerializeAndClean } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import type { SelectFunction } from '@wordpress/data';
import { dateI18n } from '@wordpress/date';
import type { RichTextFormat } from '@wordpress/rich-text';
import { decodeEntities } from '@wordpress/html-entities';
import { _n, _x, sprintf } from '@wordpress/i18n';
import { count as countWords } from '@wordpress/wordcount';
import { formatBitDate } from './date';
import { escapeText, getPlainText, sanitizeInlineHTML } from './html';
import { store as bitsStore } from './store';
import type { ServerItem } from './store';
import { getBitAttributes, parseBit } from './utils';
import type { Bit, BitArgs, BlockContext } from './utils';
import { selectItemPart } from '../../bindings/item';
import type { ItemContext } from '../../bindings/item';
import { findMetaPart, selectPart } from '../../bindings/meta-parts';
import type { MetaArgs } from '../../bindings/meta-parts';
import { toList } from '../../bindings/values';
import type { BindingSelect } from '../../bindings/types';
import { store as editorStore } from '../../store';

type EntityRecord = Record< string, unknown >;

/**
 * HTML, null when there is no value, or undefined while it is not known yet.
 */
type Value = string | null | undefined;

const toText = ( text: unknown ) =>
	escapeText( decodeEntities( String( text ?? '' ) ) );

const toLink = ( html: string, { link }: BitArgs ) =>
	link && html ? `<a>${ html }</a>` : html;

const readingTimes = new WeakMap< object, string >();

function getReadingTime( record: EntityRecord ) {
	const blocks = record.blocks as Block[] | undefined;
	const cached = blocks && readingTimes.get( blocks );
	if ( cached ) {
		return cached;
	}

	let content = record.content as string;
	if ( blocks ) {
		content = __unstableSerializeAndClean( blocks );
	} else if ( typeof content !== 'string' ) {
		content = '';
	}

	/*
	 * translators: If your word count is based on single characters (e.g. East Asian characters),
	 * enter 'characters_excluding_spaces' or 'characters_including_spaces'. Otherwise, enter 'words'.
	 * Do not translate into your own language.
	 */
	const type = _x(
		'words',
		'Word count type. Do not translate!'
	) as Parameters< typeof countWords >[ 1 ];
	// The same speed as the Time to Read block.
	const minutes = Math.max(
		1,
		Math.round( countWords( content, type ) / 189 )
	);
	const time = sprintf(
		/* translators: %s: The number of minutes to read the post. */
		_n( '%s minute', '%s minutes', minutes ),
		String( minutes )
	);
	if ( blocks ) {
		readingTimes.set( blocks, time );
	}
	return time;
}

function selectTerms(
	select: SelectFunction,
	record: EntityRecord,
	args: BitArgs
): Value {
	const { getEntityRecords, getTaxonomy } = select( coreStore ) as any;
	const taxonomy = getTaxonomy( args.taxonomy );
	const ids = taxonomy && record[ taxonomy.rest_base ];
	if ( ! ids?.length ) {
		return ids ? '' : undefined;
	}
	const terms: { name: string }[] | null = getEntityRecords(
		'taxonomy',
		args.taxonomy,
		{ include: ids, per_page: 100, context: 'view' }
	);
	return terms
		? toList( terms.map( ( { name } ) => toLink( toText( name ), args ) ) )
		: undefined;
}

function selectPost( select: SelectFunction, context: BlockContext ) {
	const { postType, postId } = context as {
		postType?: string;
		postId?: number;
	};
	return postType && postId
		? ( select( coreStore ).getEditedEntityRecord(
				'postType',
				postType,
				postId
			) as unknown as EntityRecord | undefined )
		: undefined;
}

type SourceSelector = (
	select: SelectFunction,
	args: BitArgs,
	context: BlockContext
) => unknown;

/**
 * The sources whose values the editor knows, so that they include changes that
 * are not saved.
 */
const sourceSelectors: Record< string, SourceSelector > = {
	'core/post-data'( select, args, context ) {
		const post = selectPost( select, context );
		if ( ! post ) {
			return;
		}
		switch ( args.field ) {
			case 'title':
				return toLink( String( post.title ?? '' ), args );
			case 'author': {
				if ( ! post.author ) {
					return null;
				}
				const author = select( coreStore ).getUser(
					post.author as number,
					{ context: 'view' }
				);
				return author && toLink( toText( author.name ), args );
			}
			case 'reading-time':
				return getReadingTime( post );
			case 'terms':
				return selectTerms( select, post, args );
			default:
				return post[ args.field as string ];
		}
	},

	'core/post-meta'( select, args, context ) {
		const post = selectPost( select, context );
		if ( ! post ) {
			return;
		}
		const meta = post.meta as EntityRecord | undefined;
		const part =
			args.property &&
			findMetaPart( args as MetaArgs, context.postType as string );
		const value = meta?.[ args.key as string ];
		return (
			( part
				? selectPart(
						select as BindingSelect,
						value,
						args.property as string,
						part
					)
				: value ) ?? null
		);
	},

	'core/item': ( select, args, context ) =>
		selectItemPart(
			select as BindingSelect,
			context[ 'repeat/item' ] as ItemContext,
			args as { property?: string }
		) ?? null,

	'core/term-data'( select, args, { taxonomy, termId } ) {
		const term = select( coreStore ).getEditedEntityRecord(
			'taxonomy',
			taxonomy as string,
			termId as number
		) as unknown as EntityRecord | undefined;
		if ( ! term ) {
			return;
		}
		const value = term[ args.field as string ];
		return args.field === 'name' ? toText( value ) : value;
	},

	'core/site-data'( select, args ) {
		if ( args.field === 'year' ) {
			const year = dateI18n( 'Y', new Date() );
			const startYear = Number( args.startYear );
			return startYear > 0 && startYear < Number( year )
				? `${ startYear }–${ year }`
				: year;
		}
		const { canUser, getEditedEntityRecord, getEntityRecord } = select(
			coreStore
		) as any;
		if ( args.field === 'url' ) {
			const home = getEntityRecord( 'root', '__unstableBase' )?.home;
			return home && `${ home.replace( /\/$/, '' ) }/`;
		}
		// Only who can change the settings can read them.
		const value = canUser( 'update', { kind: 'root', name: 'site' } )
			? getEditedEntityRecord( 'root', 'site' )?.[
					args.field === 'title' ? 'title' : 'description'
				]
			: getEntityRecord( 'root', '__unstableBase' )?.[
					args.field === 'title' ? 'name' : 'description'
				];
		return value === undefined ? undefined : toText( value );
	},
};

function toHTML( value: unknown, { field, args }: Bit ): Value {
	if ( value === undefined || value === null ) {
		return value as undefined | null;
	}
	if ( Array.isArray( value ) ) {
		return sanitizeInlineHTML( toList( value.map( String ) ) );
	}
	if ( typeof value !== 'string' && typeof value !== 'number' ) {
		return null;
	}
	const text = String( value );
	if ( field.type === 'date' && text ) {
		const date = formatBitDate( text, args.format as string | null );
		return date === null ? null : escapeText( date );
	}
	return sanitizeInlineHTML( text );
}

/**
 * Whether a bit gets its value from a post or a term that is not known, as in
 * a template.
 *
 * @param bit     The bit.
 * @param context The context of the block that holds the text.
 */
function isMissingContext( bit: Bit, context: BlockContext ) {
	if ( bit.usesContext.includes( 'repeat/item' ) ) {
		const item = context[ 'repeat/item' ] as ItemContext | undefined;
		return item?.value === undefined;
	}
	return [ 'postId', 'termId' ].some(
		( key ) => bit.usesContext.includes( key ) && ! context[ key ]
	);
}

function getServerQuery( bit: Bit, context: BlockContext ) {
	const { value: name, ...attributes } = getBitAttributes( bit );
	return JSON.stringify( {
		name,
		attributes: Object.fromEntries(
			Object.entries( attributes ).map( ( [ key, saved ] ) => [
				key.slice( 'data-'.length ),
				saved,
			] )
		),
		block_context: Object.fromEntries(
			bit.usesContext
				.filter( ( key ) =>
					[ 'postId', 'postType', 'termId', 'taxonomy' ].includes(
						key
					)
				)
				.map( ( key ) => [ key, context[ key ] ] )
		),
	} );
}

function selectServerValue(
	select: SelectFunction,
	bit: Bit,
	context: BlockContext
): Value {
	const post = bit.usesContext.includes( 'postId' )
		? selectPost( select, context )
		: undefined;
	return select( bitsStore ).getServerValue(
		getServerQuery( bit, context ),
		post?.modified
	);
}

/**
 * Selects the date of a bit before it is formatted.
 *
 * @param select  The select function.
 * @param bit     The bit.
 * @param context The context of the block that holds the text.
 */
export function selectBitDate(
	select: SelectFunction,
	bit: Bit,
	context: BlockContext
): string | undefined {
	if ( isMissingContext( bit, context ) ) {
		return;
	}
	const selectSource = sourceSelectors[ bit.name ];
	if ( selectSource ) {
		const date = selectSource( select, bit.args, context );
		return typeof date === 'string' && date ? date : undefined;
	}
	return selectServerValue( select, bit, context )?.match(
		/ datetime="([^"]+)"/
	)?.[ 1 ];
}

/**
 * Selects the current value of a bit, with changes that are not saved.
 *
 * @param select  The select function.
 * @param bit     The bit.
 * @param context The context of the block that holds the text.
 *
 * @return Safe HTML, null when there is no value, or undefined while it loads.
 */
export function selectBitValue(
	select: SelectFunction,
	bit: Bit,
	context: BlockContext
): Value {
	if ( isMissingContext( bit, context ) ) {
		return null;
	}
	const selectSource = sourceSelectors[ bit.name ];
	if ( selectSource ) {
		return toHTML( selectSource( select, bit.args, context ), bit );
	}

	const value = bit.field.value ?? selectServerValue( select, bit, context );
	return typeof value === 'string' ? sanitizeInlineHTML( value ) : value;
}

/**
 * Selects the items of a list that only the server knows.
 *
 * @param select  The select function.
 * @param bit     The field with the list.
 * @param context The context of the block that shows the list.
 *
 * @return The items, or undefined when they are not known.
 */
export function selectServerItems(
	select: SelectFunction,
	bit: Bit,
	context: BlockContext
): ServerItem[] | undefined {
	const items =
		! isMissingContext( bit, context ) &&
		select( bitsStore ).getServerItems( getServerQuery( bit, context ) );
	return items || undefined;
}

/**
 * Selects what a saved bit shows in the editor.
 *
 * @param select  The select function.
 * @param object  The object in rich text.
 * @param context The context of the block that holds the text.
 *
 * @return The HTML, or undefined to show the saved text, as the server does when
 *         there is no value.
 */
export function selectBitContent(
	select: SelectFunction,
	object: RichTextFormat,
	context: BlockContext
) {
	const bit = parseBit( object, context );
	if ( ! bit ) {
		return;
	}
	const value = selectBitValue( select, bit, context );
	// Without a post there is no value, and an empty one has nothing to click.
	return value === '' || isMissingContext( bit, context )
		? `<span class="wp-bit__label">${ escapeText( bit.field.label ) }</span>`
		: ( value ?? undefined );
}

/**
 * Selects the current value as plain text, unless it belongs to another post
 * than the one that is edited.
 *
 * @param select  The select function.
 * @param bit     The bit.
 * @param context The context of the block that holds the text.
 */
export function selectOwnValue(
	select: SelectFunction,
	bit: Bit,
	context: BlockContext
) {
	const { getCurrentPostId } = select( editorStore );
	const isOwnValue =
		! bit.usesContext.length ||
		( ! bit.usesContext.includes( 'repeat/item' ) &&
			!! context.postId &&
			context.postId === getCurrentPostId() &&
			context.queryId === undefined );
	return getPlainText(
		( isOwnValue && selectBitValue( select, bit, context ) ) || ''
	);
}

/**
 * Selects the text that is saved in a bit, which shows when its source is gone.
 * It is the name of the field when the value belongs to another post.
 *
 * @param select  The select function.
 * @param bit     The bit.
 * @param context The context of the block that holds the text.
 */
export function selectFallback(
	select: SelectFunction,
	bit: Bit,
	context: BlockContext
) {
	return selectOwnValue( select, bit, context ) || bit.field.label;
}
