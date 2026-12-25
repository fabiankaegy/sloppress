import fastDeepEqual from 'fast-deep-equal/es6/index.js';
import { useContext } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { getBlockType, store as blocksStore } from '@wordpress/blocks';
import type { BlockBindingsSource } from '@wordpress/blocks';
import type { SelectFunction } from '@wordpress/data';
import { unlock } from '../lock-unlock';
import { store as blockEditorStore } from '../store';
import BlockContext from '../components/block-context';
import { getBlockBindingsContext } from './block-bindings';
import type { Bindings } from './block-bindings';

/**
 * An attribute of a block that shows the value of a field.
 */
export interface BoundField {
	clientId: string;
	attribute: string;
	args?: Record< string, unknown >;
	source: Omit< BlockBindingsSource, 'name' >;
}

/**
 * Blocks that show the fields of another post, term, or comment than the
 * blocks around them do.
 *
 * Keep in sync with `WP_Block::FIELD_SCOPES`.
 */
const FIELD_SCOPES = [
	'core/query',
	'core/terms-query',
	'core/comments',
	'core/navigation',
	'core/post-content',
];

/**
 * Blocks that are always connected to a field, and that have more settings than
 * the value of the field.
 */
const FIELD_BLOCKS = [
	'core/post-date',
	'core/navigation-link',
	'core/navigation-submenu',
];

/**
 * Returns the fields shown by a block and the blocks inside it, in the order
 * of the document.
 *
 * @param select   The select function of the registry.
 * @param clientId The block. An empty string returns the fields of all blocks.
 * @return The fields.
 */
export function getBoundFields(
	select: SelectFunction,
	clientId: string
): BoundField[] {
	const { getBlockAttributes, getBlockName, getBlockOrder, getSettings } =
		select( blockEditorStore );
	const sources = unlock(
		select( blocksStore )
	).getAllBlockBindingsSources();
	const bindableAttributes = ( getSettings()
		.__experimentalBlockBindingsSupportedAttributes ?? {} ) as Record<
		string,
		string[]
	>;
	const fields: BoundField[] = [];

	function visit( id: string ) {
		const name = getBlockName( id ) ?? '';
		const bindings = getBlockAttributes( id )?.metadata?.bindings as
			Bindings | undefined;

		for ( const [ attribute, binding ] of Object.entries(
			bindings ?? {}
		) ) {
			const source = sources[ binding?.source as string ];
			if (
				source &&
				// Pattern overrides are the content of a pattern, and not a field.
				binding.source !== 'core/pattern-overrides' &&
				bindableAttributes[ name ]?.includes( attribute )
			) {
				fields.push( {
					clientId: id,
					attribute,
					args: binding.args,
					source,
				} );
			}
		}

		if ( ! FIELD_SCOPES.includes( name ) ) {
			getBlockOrder( id ).forEach( visit );
		}
	}
	visit( clientId );

	return fields;
}

/**
 * Checks if a field has no value. Zero is a value.
 *
 * @param select       The select function of the registry.
 * @param field        The field.
 * @param blockContext The block context around the field.
 * @return Whether the field is empty.
 */
export function isFieldEmpty(
	select: SelectFunction,
	field: BoundField,
	blockContext: Record< string, unknown >
): boolean {
	const { clientId, attribute, args, source } = field;
	if ( ! source.getValues ) {
		return false;
	}
	const value = source.getValues( {
		select,
		context: getBlockBindingsContext( blockContext, undefined, [ source ] ),
		clientId,
		bindings: { [ attribute ]: { args } },
	} )[ attribute ];

	return (
		value === undefined ||
		value === null ||
		value === false ||
		( Array.isArray( value ) && ! value.length ) ||
		( typeof value === 'string' && ! value.trim() )
	);
}

/**
 * Checks if the user may edit a field through the block that shows it.
 *
 * @param select       The select function of the registry.
 * @param field        The field.
 * @param blockContext The block context around the field.
 * @return Whether the field can be edited.
 */
export function isFieldEditable(
	select: SelectFunction,
	field: BoundField,
	blockContext: Record< string, unknown >
): boolean {
	const { clientId, attribute, args, source } = field;
	const name = select( blockEditorStore ).getBlockName( clientId ) ?? '';
	const context = getBlockBindingsContext( blockContext, undefined, [
		source,
	] );
	if (
		FIELD_BLOCKS.includes( name ) ||
		! source.setValues ||
		! source.canUserEditValue?.( { select, context, args } )
	) {
		return false;
	}

	// Text in a field for numbers would make the post impossible to save.
	const fieldType = (
		source.getFieldsList?.( { select, context } ) as
			Array< { args?: unknown; type?: string } > | undefined
	 )?.find( ( item ) => fastDeepEqual( item.args, args ) )?.type;
	const attributeType = getBlockType( name )?.attributes[ attribute ]?.type;

	return (
		! fieldType ||
		( fieldType === 'integer' ? 'number' : fieldType ) ===
			( attributeType === 'rich-text' ? 'string' : attributeType )
	);
}

/**
 * Returns the attributes of a block that show a field that the user may edit.
 *
 * @param clientId The block.
 * @return The names of the attributes.
 */
export function useEditableBoundAttributes( clientId: string ): string[] {
	const blockContext = useContext( BlockContext );
	return useSelect(
		( select ) =>
			getBoundFields( select, clientId )
				.filter(
					( field ) =>
						field.clientId === clientId &&
						isFieldEditable( select, field, blockContext )
				)
				.map( ( { attribute } ) => attribute ),
		[ clientId, blockContext ]
	);
}

/**
 * Returns the blocks that show a field that the user may edit.
 *
 * @return The client IDs of the blocks, in the order of the document.
 */
export function useBlocksWithEditableFields(): string[] {
	const blockContext = useContext( BlockContext );
	return useSelect(
		( select ) => [
			...new Set(
				getBoundFields( select, '' )
					.filter( ( field ) =>
						isFieldEditable( select, field, blockContext )
					)
					.map( ( { clientId } ) => clientId )
			),
		],
		[ blockContext ]
	);
}
