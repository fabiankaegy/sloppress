import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { Button as WCButton, Modal as WCModal } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import type { Term } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import {
	SearchableChipSelectControl,
	SelectControl,
	Stack,
} from '@wordpress/ui';
import { unlock } from '../../lock-unlock';

const { getNameOfTermState } = unlock( blockEditorPrivateApis );

interface TermItem {
	value: string;
	label: string;
	slug: string;
}

/**
 * Chooses the terms that a card has another design for. With several, a post needs only one of them.
 *
 * @param props            Component props.
 * @param props.taxonomies The taxonomies to choose from.
 * @param props.onSelect   Gets the name of the state.
 * @param props.onClose    Closes the dialog.
 */
export default function TermsDialog( {
	taxonomies,
	onSelect,
	onClose,
}: {
	taxonomies: { name: string; label: string }[];
	onSelect: ( name: string ) => void;
	onClose: () => void;
} ) {
	const [ taxonomy, setTaxonomy ] = useState( taxonomies[ 0 ].name );
	const [ chosen, setChosen ] = useState< TermItem[] >( [] );
	const [ inputValue, setInputValue ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const searchLater = useDebounce( setSearch, 250 );
	const { terms, isSearching } = useSelect(
		( select ) => {
			const { getEntityRecords, hasFinishedResolution } =
				select( coreStore );
			const args = [
				'taxonomy',
				taxonomy,
				{
					per_page: 20,
					orderby: 'count',
					order: 'desc',
					...( search && { search } ),
				},
			] as const;
			return {
				terms: getEntityRecords( ...args ) as Term[] | null,
				isSearching: ! hasFinishedResolution( 'getEntityRecords', [
					...args,
				] ),
			};
		},
		[ taxonomy, search ]
	);
	const items = useMemo(
		() =>
			( terms ?? [] ).map( ( { id, name, slug } ) => ( {
				value: String( id ),
				label: decodeEntities( name ),
				slug,
			} ) ),
		[ terms ]
	);
	const taxonomyItems = taxonomies.map( ( { name, label } ) => ( {
		value: name,
		label,
	} ) );

	return (
		<WCModal
			title={ __( 'Category or tag' ) }
			size="small"
			onRequestClose={ onClose }
		>
			<Stack
				direction="column"
				gap="lg"
				render={
					<form
						onSubmit={ ( event ) => {
							event.preventDefault();
							if ( chosen.length > 0 ) {
								onSelect(
									getNameOfTermState(
										taxonomy,
										chosen.map( ( { value, slug } ) => ( {
											id: Number( value ),
											slug,
										} ) )
									)
								);
							}
						} }
					/>
				}
			>
				{ taxonomies.length > 1 && (
					<SelectControl
						label={ __( 'Taxonomy' ) }
						items={ taxonomyItems }
						value={ taxonomyItems.find(
							( { value } ) => value === taxonomy
						) }
						onValueChange={ ( item ) => {
							if ( item?.value ) {
								setTaxonomy( item.value );
								setChosen( [] );
							}
						} }
					/>
				) }
				<SearchableChipSelectControl
					label={ __( 'Terms' ) }
					description={ __(
						'With several, a post needs only one of them.'
					) }
					// Terms are searched through the REST API.
					filter={ null }
					items={ items }
					value={ chosen }
					onValueChange={ ( value ) =>
						setChosen( value as TermItem[] )
					}
					isItemEqualToValue={ (
						a: { value: string },
						b: { value: string }
					) => a.value === b.value }
					inputValue={ inputValue }
					onInputValueChange={ ( value: string ) => {
						setInputValue( value );
						searchLater( value );
					} }
					statusContent={
						isSearching && (
							<SearchableChipSelectControl.LoadingIndicator>
								{ __( 'Searching…' ) }
							</SearchableChipSelectControl.LoadingIndicator>
						)
					}
					emptyContent={
						isSearching ? null : __( 'No results found.' )
					}
				/>
				<Stack justify="flex-end" gap="sm">
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ onClose }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						accessibleWhenDisabled
						disabled={ chosen.length === 0 }
					>
						{ __( 'Design this state' ) }
					</WCButton>
				</Stack>
			</Stack>
		</WCModal>
	);
}
