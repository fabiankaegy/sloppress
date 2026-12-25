import fastDeepEqual from 'fast-deep-equal/es6/index.js';
import { useContext } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { getBlockType, store as blocksStore } from '@wordpress/blocks';
import type {
	BlockBindingsSource,
	BlockBindingsSourceField,
} from '@wordpress/blocks';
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
	/**
	 * The list that has the field, for a block inside of a List of Items block.
	 */
	list?: BoundField;
}

/** A field as a source lists it. */
type ListedField = {
	args?: unknown;
	type?: string | string[];
	label?: string;
	items?: BlockBindingsSourceField[];
};

type BoundList = {
	label?: string;
	/** The parts that each item has. Undefined when the list does not exist. */
	fields?: BlockBindingsSourceField[];
	isEditable: boolean;
};

/**
 * The block that shows its inner blocks for each item of a list.
 */
const LIST_BLOCK = 'core/repeat';

/**
 * Blocks that show the fields of another post, term, comment, or item than the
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
	LIST_BLOCK,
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
 * @param select    The select function of the registry.
 * @param clientId  The block. An empty string returns the fields of all blocks.
 * @param withItems Whether to return the fields of the items of a list too.
 * @return The fields.
 */
export function getBoundFields(
	select: SelectFunction,
	clientId: string,
	withItems = false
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

	function visit( id: string, list?: BoundField ) {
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
					list,
				} );
			}
		}

		const isList = withItems && name === LIST_BLOCK;
		if ( isList || ! FIELD_SCOPES.includes( name ) ) {
			const ownList = isList
				? fields.find( ( field ) => field.clientId === id )
				: list;
			getBlockOrder( id ).forEach( ( innerId ) =>
				visit( innerId, ownList )
			);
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
	const { clientId, attribute, args, source, list } = field;
	const name = select( blockEditorStore ).getBlockName( clientId ) ?? '';
	const context = getBlockBindingsContext(
		list
			? {
					...blockContext,
					'repeat/item': getList( select, list, blockContext ),
				}
			: blockContext,
		undefined,
		[ source ]
	);
	if (
		FIELD_BLOCKS.includes( name ) ||
		! source.setValues ||
		! source.canUserEditValue?.( { select, context, args } )
	) {
		return false;
	}

	// Text in a field for numbers would make the post impossible to save.
	const fieldTypes = (
		( source.getFieldsList?.( { select, context } ) ?? [] ) as ListedField[]
	 )
		.filter( ( item ) => fastDeepEqual( item.args, args ) )
		.map( ( { type } ) => ( type === 'integer' ? 'number' : type ) );
	const attributeType = getBlockType( name )?.attributes[ attribute ]?.type;

	return (
		! fieldTypes.length ||
		fieldTypes.includes(
			attributeType === 'rich-text' ? 'string' : attributeType
		)
	);
}

/**
 * Returns what is known about the items of a list.
 *
 * @param select       The select function of the registry.
 * @param list         The list.
 * @param blockContext The block context around the list.
 * @return The parts that each item has, and whether the user may edit them.
 */
function getList(
	select: SelectFunction,
	list: BoundField,
	blockContext: Record< string, unknown >
): BoundList {
	const { source, args } = list;
	const context = getBlockBindingsContext( blockContext, undefined, [
		source,
	] );
	const field = (
		( source.getFieldsList?.( { select, context } ) ?? [] ) as ListedField[]
	 ).find( ( item ) => item.items && fastDeepEqual( item.args, args ) );
	return {
		label: field?.label,
		fields: field?.items,
		isEditable: isFieldEditable( select, list, blockContext ),
	};
}

/**
 * Returns what is known about the list that a List of Items block shows.
 *
 * @param clientId The block.
 * @return The parts that each item has, and whether the user may edit them.
 */
export function useBoundList( clientId: string ): BoundList {
	const blockContext = useContext( BlockContext );
	return useSelect(
		( select ) => {
			const list = getBoundFields( select, clientId ).find(
				( field ) => field.clientId === clientId
			);
			return list
				? getList( select, list, blockContext )
				: { isEditable: false };
		},
		[ clientId, blockContext ]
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
				getBoundFields( select, '', true )
					.filter(
						( field ) =>
							// The items are edited, and not the list.
							select( blockEditorStore ).getBlockName(
								field.clientId
							) !== LIST_BLOCK &&
							! (
								field.list &&
								isFieldEmpty( select, field.list, blockContext )
							) &&
							isFieldEditable( select, field, blockContext )
					)
					.map( ( { clientId } ) => clientId )
			),
		],
		[ blockContext ]
	);
}
