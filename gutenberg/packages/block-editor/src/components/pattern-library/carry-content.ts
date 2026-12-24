import { cloneBlock, getBlockAttributesNamesByRole } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { hasPatternOverridesDefaultBinding } from '../../utils/block-bindings';

interface Field {
	block: Block;
	/** What someone writes or picks, without the design. */
	content: Record< string, unknown >;
}

type Metadata =
	| {
			name?: string;
			bindings?: Parameters<
				typeof hasPatternOverridesDefaultBinding
			>[ 0 ];
	  }
	| undefined;

const getMetadata = ( { attributes }: Block ) =>
	attributes.metadata as Metadata;

/**
 * Lists the blocks that hold content, in the order of the page.
 *
 * @param blocks The blocks, with everything in them.
 */
function getFields( blocks: Block[] ): Field[] {
	return blocks.flatMap( ( block ) => {
		// What an instance of a pattern stores is also in its blocks.
		const names =
			block.name === 'core/block'
				? []
				: getBlockAttributesNamesByRole( block.name, 'content' );
		return [
			...( names.length
				? [
						{
							block,
							content: Object.fromEntries(
								names.map( ( name ) => [
									name,
									block.attributes[ name ],
								] )
							),
						},
					]
				: [] ),
			...getFields( block.innerBlocks ),
		];
	} );
}

const getKey = ( { block, content }: Field ) =>
	block.name + JSON.stringify( content );

/**
 * Whether an instance of a pattern can have its own content for a block.
 *
 * @param block A block of the pattern.
 */
const isOverridable = ( block: Block ) =>
	!! getMetadata( block )?.name &&
	hasPatternOverridesDefaultBinding( getMetadata( block )?.bindings );

/**
 * Puts the content of blocks into another pattern.
 *
 * Only what someone changed is moved, because the text that a pattern comes with
 * belongs to its design. A block goes to the one with the same name in the other
 * pattern, or to the same place among the blocks of its type: the second heading
 * becomes the second heading.
 *
 * @param from            The current blocks.
 * @param original        The blocks of the pattern that they are from.
 * @param to              The blocks of the new pattern.
 * @param onlyOverridable Whether the new pattern is synced, so that only some of
 *                        its content can change.
 *
 * @return The new blocks, the content by block name for an instance, and the
 *         current blocks that have no place for their content.
 */
export function carryContent(
	from: Block[],
	original: Block[],
	to: Block[],
	onlyOverridable = false
) {
	const blocks = to.map( ( block ) => cloneBlock( block ) );
	const targets = getFields( blocks ).filter(
		( { block } ) => ! onlyOverridable || isOverridable( block )
	);
	const unchanged = new Set( getFields( original ).map( getKey ) );
	const placeByType: Record< string, number > = {};
	const changed = getFields( from )
		.map( ( field ) => {
			const { name } = field.block;
			placeByType[ name ] = ( placeByType[ name ] ?? -1 ) + 1;
			return { ...field, place: placeByType[ name ] };
		} )
		.filter(
			( field ) =>
				! unchanged.has( getKey( field ) ) &&
				Object.values( field.content ).some( ( value ) =>
					Boolean( value && String( value ) )
				)
		);

	const overrides: Record< string, Record< string, unknown > > = {};
	const taken = new Set< Field >();
	const put = (
		fields: typeof changed,
		find: (
			field: ( typeof changed )[ number ],
			sameType: Field[]
		) => Field | undefined
	) =>
		fields.filter( ( field ) => {
			const target = find(
				field,
				targets.filter(
					( { block } ) => block.name === field.block.name
				)
			);
			if ( ! target || taken.has( target ) ) {
				return true;
			}
			taken.add( target );
			Object.assign( target.block.attributes, field.content );
			const name = getMetadata( target.block )?.name;
			if ( name ) {
				overrides[ name ] = field.content;
			}
			return false;
		} );

	let left = put( changed, ( { block }, sameType ) => {
		const name = getMetadata( block )?.name;
		return name
			? sameType.find(
					( target ) => getMetadata( target.block )?.name === name
				)
			: undefined;
	} );
	left = put( left, ( { place }, sameType ) => sameType[ place ] );
	left = put( left, ( field, sameType ) =>
		sameType.find( ( target ) => ! taken.has( target ) )
	);

	return { blocks, overrides, lost: left.map( ( { block } ) => block ) };
}
