import {
	getBlockBindingsSources,
	getBlockType,
	registerBlockBindingsSource,
} from '@wordpress/blocks';
import { store as blockEditorStore } from '@wordpress/block-editor';
import type { SelectFunction } from '@wordpress/data';
import { getPlainText } from '../components/bits/html';
import {
	selectBitValue,
	selectServerItems,
} from '../components/bits/select-value';
import { getAvailableBits, getDefaultArgs } from '../components/bits/utils';
import type { BitArgs, BlockContext } from '../components/bits/utils';
import type { BindingEntry } from './types';

/**
 * Lets the sources that are only registered in PHP, with `fields`, be connected
 * to the attributes of a block. Without this, every one of them needs
 * JavaScript of its own. Their values are read-only.
 */
export function registerFieldsAsBindings() {
	for ( const [ name, source ] of Object.entries(
		getBlockBindingsSources()
	) ) {
		const { fields, usesContext = [] } = source;
		if ( ! fields?.length || source.getValues || source.getFieldsList ) {
			continue;
		}
		registerBlockBindingsSource( {
			name,
			getFieldsList: ( { context } ) =>
				getAvailableBits( context, [ 'string', 'url', 'list' ] )
					.filter( ( bit ) => bit.name === name )
					.map( ( { field, args } ) => ( {
						label: field.label,
						type: field.type === 'list' ? 'array' : 'string',
						items: field.items,
						args: Object.fromEntries(
							Object.entries( args ).filter(
								( [ , value ] ) => value !== null
							)
						),
					} ) ),
			getValues( {
				select,
				context,
				clientId,
				bindings,
			}: {
				select: SelectFunction;
				context: BlockContext;
				clientId?: string;
				bindings: Record< string, BindingEntry< BitArgs > >;
			} ) {
				const attributes =
					clientId &&
					getBlockType(
						select( blockEditorStore ).getBlockName( clientId )!
					)?.attributes;
				return Object.fromEntries(
					Object.entries( bindings ).map(
						( [ attribute, { args = {} } ] ) => {
							const field = fields.find( ( candidate ) =>
								Object.entries( candidate.args ).every(
									( [ key, value ] ) => args[ key ] === value
								)
							);
							if ( ! field ) {
								return [ attribute, source.label ];
							}
							const bit = {
								name,
								usesContext,
								field,
								args: {
									...getDefaultArgs( field ),
									...args,
								},
							};
							if ( field.type === 'list' ) {
								return [
									attribute,
									selectServerItems( select, bit, context ) ??
										field.label,
								];
							}
							const value = selectBitValue(
								select,
								bit,
								context
							);
							if ( typeof value !== 'string' ) {
								return [ attribute, field.label ];
							}
							const isRichText =
								attributes &&
								attributes[ attribute ]?.type === 'rich-text';
							return [
								attribute,
								isRichText ? value : getPlainText( value ),
							];
						}
					)
				);
			},
		} );
	}
}
