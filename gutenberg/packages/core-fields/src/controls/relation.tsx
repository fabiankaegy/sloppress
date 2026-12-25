import { ComboboxControl } from '@wordpress/components';
import { useDebouncedInput, useEvent } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { resolveSelect, useDispatch, useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { SearchableChipSelectControl } from '@wordpress/ui';
import type { ConfigOf, Control } from './types';
import { Validated } from './validated';

type Config = ConfigOf< 'relation' >;
type Option = { value: string; label: string; creatable?: boolean };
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
 * @param names  The names that are known without a request, by ID.
 */
function useSelectedOptions(
	config: Config,
	value: unknown,
	names: Record< string, string > = {}
) {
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
		if ( isResolving && names[ id ] ) {
			return { value: String( id ), label: names[ id ] };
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

/** The value of the entry that creates a term, because the IDs of terms are numbers. */
const NEW = 'new';

/**
 * Creates terms from the names that people write.
 *
 * @param config The configuration of the control.
 * @param onAdd  Gets the term.
 */
function useNewTerm( config: Config, onAdd: ( term: Option ) => void ) {
	const { saveEntityRecord } = useDispatch( coreStore );
	const [ newName, setNewName ] = useState( '' );
	const [ problem, setProblem ] = useState( '' );
	const add = useEvent( onAdd );
	const create = async ( termName: string ) => {
		setProblem( '' );
		setNewName( termName );
		try {
			const term = ( await saveEntityRecord(
				config.kind,
				config.name,
				{ name: termName },
				{ throwOnError: true }
			) ) as EntityRecord;
			add( toOption( term ) );
		} catch ( error: any ) {
			// The list has only the first results, so the term can exist.
			if ( error.code === 'term_exists' && error.data?.term_id ) {
				add( {
					value: String( error.data.term_id ),
					label: termName,
				} );
			} else {
				setProblem( error.message );
			}
		}
		setNewName( '' );
	};
	return { newName, problem, setProblem, create };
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
		const { kind, name, multiple, canCreate } = config;
		const value = field.getValue( { item: data } );
		// Without these, all of them would be loading after each change.
		const [ names, setNames ] = useState< Record< string, string > >( {} );
		const selected = useSelectedOptions( config, value, names );
		const [ input, setSearch, search ] = useDebouncedInput( '' );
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
			.map( toOption )
			// Until the server searches, Enter must not choose what does not match.
			.filter(
				( { label } ) =>
					input === search ||
					label.toLowerCase().includes( input.toLowerCase() )
			);
		const help =
			typeof field.description === 'string'
				? field.description
				: undefined;
		const setValue = ( newValue: unknown ) =>
			onChange( field.setValue( { item: data, value: newValue } ) );
		const setOptions = ( items: Option[] ) => {
			setNames(
				Object.fromEntries(
					items.map( ( item ) => [ item.value, item.label ] )
				)
			);
			setValue( [
				...new Set( items.map( ( item ) => Number( item.value ) ) ),
			] );
		};
		const { newName, problem, setProblem, create } = useNewTerm(
			config,
			( term ) => setOptions( [ ...selected, term ] )
		);
		const searchedName = search.trim();
		const isKnown = [ ...options, ...selected ].some(
			( { label } ) => label.toLowerCase() === searchedName.toLowerCase()
		);
		if (
			canCreate &&
			searchedName &&
			input === search &&
			! isLoading &&
			! isKnown &&
			! newName
		) {
			options.push( {
				value: NEW,
				/* translators: %s: The name of a new category or tag. */
				label: sprintf( __( 'Create “%s”' ), searchedName ),
				creatable: true,
			} );
		}

		return (
			<Validated
				field={ field }
				validity={
					problem
						? { custom: { type: 'invalid', message: problem } }
						: validity
				}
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
							value={
								newName
									? [
											...selected,
											{ value: NEW, label: newName },
										]
									: selected
							}
							// A name and Enter are enough then.
							autoHighlight={ canCreate }
							isItemEqualToValue={ ( a, b ) =>
								a.value === b.value
							}
							// The server does the search.
							filter={ null }
							onInputValueChange={ ( newInput ) => {
								setSearch( newInput );
								setProblem( '' );
							} }
							emptyContent={
								isLoading || input !== search
									? __( 'Loading…' )
									: undefined
							}
							onValueChange={ ( items ) => {
								if (
									items.some( ( item ) => item.creatable )
								) {
									create( searchedName );
									return;
								}
								setOptions(
									items.filter(
										( item ) => item.value !== NEW
									)
								);
							} }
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
