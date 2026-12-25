import { getBlockType } from '@wordpress/blocks';
import type {
	BlockBindingsSource,
	BlockBindingsSourceField,
} from '@wordpress/blocks';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { getListedParts, isReference, selectPart, setPart } from './meta-parts';
import { toAttributeValue, toFieldValue } from './values';
import type { BindingEntry, BindingSelect } from './types';

/**
 * The item that the blocks inside of the block "List of Items" show.
 */
export type ItemContext = {
	/** Undefined when the items are not known, as in a template. */
	value?: unknown;
	/** The parts that an item has. Undefined when its list does not exist. */
	fields?: BlockBindingsSourceField[];
	/** Whether the user can change the item. */
	isEditable?: boolean;
	setValue?: ( value: unknown ) => void;
};

type ItemArgs = { property?: string };

const getItem = ( context?: Record< string, unknown > ) =>
	context?.[ 'repeat/item' ] as ItemContext | undefined;

const findPart = ( item: ItemContext | undefined, args?: ItemArgs ) =>
	item?.fields?.find(
		( field ) => ( field.args.property ?? '' ) === ( args?.property ?? '' )
	);

/**
 * Selects a part of an item. The server does the same in `_wp_get_item_part()`.
 *
 * @param select The select function.
 * @param item   The item.
 * @param args   The arguments that select the part.
 * @return HTML, a list of it, or undefined when there is nothing to show.
 */
export function selectItemPart(
	select: BindingSelect,
	item: ItemContext,
	args?: ItemArgs
) {
	const { value } = item;
	const property = args?.property ?? '';
	// A source can give the parts by their name.
	if ( value && typeof value === 'object' && property in value ) {
		return ( value as Record< string, unknown > )[ property ] ?? undefined;
	}
	const field = findPart( item, args );
	return field && selectPart( select, value, args?.property, field );
}

export default {
	name: 'core/item',
	getValues( {
		select,
		context,
		clientId,
		bindings,
	}: {
		select: BindingSelect;
		context: Record< string, unknown >;
		clientId?: string;
		bindings: Record< string, BindingEntry< ItemArgs | undefined > >;
	} ) {
		const attributes =
			clientId &&
			getBlockType( select( blockEditorStore ).getBlockName( clientId )! )
				?.attributes;
		const item = getItem( context );
		return Object.fromEntries(
			Object.entries( bindings ).map( ( [ attribute, { args } ] ) => [
				attribute,
				item?.value === undefined
					? ( findPart( item, args )?.label ?? args?.property )
					: toAttributeValue(
							selectItemPart( select, item, args ),
							attributes
								? attributes[ attribute ]?.type
								: 'string',
							true
						),
			] )
		);
	},
	setValues( {
		context,
		bindings,
	}: {
		context: Record< string, unknown >;
		bindings: Record< string, BindingEntry< ItemArgs | undefined > >;
	} ) {
		const item = getItem( context );
		let next = item?.value;
		for ( const { args, newValue } of Object.values( bindings ) ) {
			const part = findPart( item, args );
			// The address of an image, for example, comes with its ID.
			if ( part && ! isReference( part ) ) {
				next = setPart(
					next,
					args?.property,
					toFieldValue( newValue )
				);
			}
		}
		if ( next !== item?.value ) {
			item?.setValue?.( next );
		}
	},
	canUserEditValue( {
		context,
		args,
	}: {
		context?: Record< string, unknown >;
		args?: ItemArgs;
	} ) {
		const item = getItem( context );
		const part = findPart( item, args );
		return !! item?.isEditable && !! part && ! isReference( part );
	},
	getFieldsList: ( { context } ) =>
		getListedParts( getItem( context )?.fields ?? [] ),
} satisfies BlockBindingsSource;
