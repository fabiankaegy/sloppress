import { ComboboxControl } from '@wordpress/components';
import { useDebouncedInput } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { resolveSelect, useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { SearchableChipSelectControl } from '@wordpress/ui';
import type { ConfigOf, Control } from './types';
import { Validated } from './validated';

type Config = ConfigOf< 'relation' >;
type Option = { value: string; label: string };
type EntityRecord = {
	id: number;
	name?: string;
	title?: { rendered: string };
};

const getIds = ( value: unknown ): number[] =>
	( Array.isArray( value ) ? value : [ value ] ).filter( Boolean );

function toOption( { id, title, name }: EntityRecord ): Option {
	return {
		value: String( id ),
		label:
			decodeEntities( title?.rendered ?? name ?? '' ) ||
			__( '(no title)' ),
	};
}

const getSelectedArgs = ( { kind, name }: Config, include: number[] ) =>
	[ kind, name, { include, per_page: include.length, context: 'view' } ] as [
		string,
		string,
		Record< string, unknown >,
	];

/**
 * Returns the options for the ids in a value. One that was deleted, or that the
 * user cannot read, stays in the value and shows its id.
 *
 * @param config The configuration of the control.
 * @param value  The value of the field.
 */
function useSelectedOptions( config: Config, value: unknown ) {
	const { records, isResolving } = useSelect(
		( select ) => {
			const include = getIds( value );
			if ( include.length === 0 ) {
				return { records: null, isResolving: false };
			}
			const args = getSelectedArgs( config, include );
			const { getEntityRecords, hasFinishedResolution } =
				select( coreStore );
			return {
				records: getEntityRecords( ...args ) as EntityRecord[] | null,
				isResolving: ! hasFinishedResolution(
					'getEntityRecords',
					args
				),
			};
		},
		[ config, value ]
	);

	return getIds( value ).map( ( id ): Option => {
		const record = records?.find( ( candidate ) => candidate.id === id );
		if ( record ) {
			return toOption( record );
		}
		return {
			value: String( id ),
			label: isResolving
				? __( 'Loading…' )
				: /* translators: %d: The ID of an item that is not available. */
					sprintf( __( 'Unavailable (%d)' ), id ),
		};
	} );
}

/**
 * Other posts, terms, or users.
 */
export const relation: Control< Config > = {
	async prepare( config, value ) {
		const include = getIds( value );
		if ( include.length > 0 ) {
			await resolveSelect( coreStore ).getEntityRecords(
				...getSelectedArgs( config, include )
			);
		}
	},
	Edit( {
		config,
		data,
		field,
		onChange,
		hideLabelFromVision,
		markWhenOptional,
		validity,
	} ) {
		const { kind, name, multiple } = config;
		const value = field.getValue( { item: data } );
		const selected = useSelectedOptions( config, value );
		const [ , setSearch, search ] = useDebouncedInput( '' );
		const { found, isLoading } = useSelect(
			( select ) => {
				const args = [
					kind,
					name,
					{
						per_page: 20,
						context: 'view',
						...( search && { search } ),
					},
				] as [ string, string, Record< string, unknown > ];
				const { getEntityRecords, hasFinishedResolution } =
					select( coreStore );
				return {
					found: getEntityRecords( ...args ) as EntityRecord[] | null,
					isLoading: ! hasFinishedResolution(
						'getEntityRecords',
						args
					),
				};
			},
			[ kind, name, search ]
		);
		const options = ( found ?? [] )
			// A post cannot be related to itself.
			.filter( ( { id } ) => name !== data.type || id !== data.id )
			.map( toOption );
		const help =
			typeof field.description === 'string'
				? field.description
				: undefined;
		const setValue = ( newValue: unknown ) =>
			onChange( field.setValue( { item: data, value: newValue } ) );

		return (
			<Validated
				field={ field }
				validity={ validity }
				markWhenOptional={ markWhenOptional }
				hasValue={ selected.length > 0 }
			>
				{ ( label ) =>
					multiple ? (
						<SearchableChipSelectControl
							label={ label }
							hideLabelFromVision={ hideLabelFromVision }
							description={ help }
							disabled={ field.isDisabled( {
								item: data,
								field,
							} ) }
							items={ options }
							value={ selected }
							isItemEqualToValue={ ( a, b ) =>
								a.value === b.value
							}
							// The server does the search.
							filter={ null }
							onInputValueChange={ ( input ) =>
								setSearch( input )
							}
							emptyContent={
								isLoading ? __( 'Loading…' ) : undefined
							}
							onValueChange={ ( items ) =>
								setValue(
									items.map( ( item ) =>
										Number( item.value )
									)
								)
							}
						/>
					) : (
						<ComboboxControl
							label={ label }
							hideLabelFromVision={ hideLabelFromVision }
							help={ help }
							expandOnFocus={ false }
							isLoading={ isLoading }
							options={ [
								...selected,
								...options.filter(
									( option ) =>
										option.value !== selected[ 0 ]?.value
								),
							] }
							value={ selected[ 0 ]?.value ?? null }
							onFilterValueChange={ setSearch }
							onChange={ ( id ) =>
								setValue( id ? Number( id ) : undefined )
							}
						/>
					)
				}
			</Validated>
		);
	},
	render: function Items( { config, item, field } ) {
		return useSelectedOptions( config, field.getValue( { item } ) )
			.map( ( { label } ) => label )
			.join( ', ' );
	},
};
