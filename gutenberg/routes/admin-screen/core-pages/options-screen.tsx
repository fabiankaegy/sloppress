import { Button as WCButton } from '@wordpress/components';
import {
	filterSortAndPaginate,
	type Field,
	type View,
} from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	AdminScreen,
	canShowAgain,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import {
	getItemCount,
	AdminList,
	type ItemWords,
} from '@wordpress/routes-admin-app/list';
import { InputControl, TextareaControl } from '@wordpress/ui';
import type { ChangeEvent } from 'react';
import { ServerHtml } from '../server-html';
import { getNavigation } from '../tabs';
import type { Screen } from '../types';
import type { Option, Options } from './types';

/** What the items are. */
const getWords = (): ItemWords => [
	/* translators: %s: Number of settings. */
	__( '%s setting' ),
	/* translators: %s: Number of settings. */
	__( '%s settings' ),
];

type Changes = Record< string, string >;

const DEFAULT_VIEW: View = {
	type: 'table',
	fields: [ 'name', 'value' ],
	layout: {
		density: 'compact',
		styles: { name: { width: '36%' }, value: { width: '64%' } },
	},
	page: 1,
	perPage: 50,
	filters: [],
};

const LAYOUTS = { table: {} };

const getItemId = ( { name }: Option ) => name;

/** What is different from the server, and how to change it. Only the fields read it, not the list. */
const ChangesContext = createContext< {
	changes: Changes;
	change: ( option: Option, value: string ) => void;
} >( { changes: {}, change: () => {} } );

function OptionValue( { item }: { item: Option } ) {
	const { changes, change } = useContext( ChangesContext );
	if ( ! item.isEditable ) {
		return <span className="admin-app__fixed-option">{ item.value }</span>;
	}
	const props = {
		label: item.name,
		hideLabelFromVision: true,
		spellCheck: false,
		value: changes[ item.name ] ?? item.value,
		onChange: ( {
			target,
		}: ChangeEvent< HTMLInputElement | HTMLTextAreaElement > ) =>
			change( item, target.value ),
	};
	return item.value.includes( '\n' ) ? (
		<TextareaControl
			{ ...props }
			className="admin-app__option-value"
			rows={ 4 }
		/>
	) : (
		// The Enter key saves, as in every other form.
		<InputControl
			{ ...props }
			className="admin-app__option-value"
			size="compact"
			form="admin-app-options"
			autoComplete="off"
		/>
	);
}

const fields: Field< Option >[] = [
	{
		id: 'name',
		label: __( 'Name' ),
		enableGlobalSearch: true,
		enableHiding: false,
		filterBy: false,
		render: ( { item } ) => (
			<code className="admin-app__option-name">{ item.name }</code>
		),
	},
	{
		id: 'value',
		label: __( 'Value' ),
		enableGlobalSearch: true,
		enableHiding: false,
		enableSorting: false,
		filterBy: false,
		render: OptionValue,
	},
];

/**
 * All options of a site. Unlike the classic form, it only sends those that are different.
 * The others can have changed on the server since the screen opened.
 *
 * @param props
 * @param props.screen  The data of the screen.
 * @param props.options The options.
 */
export function OptionsScreen( {
	screen,
	options: { url, fields: formFields, prefix, isList, items },
}: {
	screen: Screen;
	options: Options;
} ) {
	const admin = useAdminScreen( screen );
	const { submit, isNavigating } = admin;
	const [ view, setView ] = useState< View >( DEFAULT_VIEW );
	const [ changes, setChanges ] = useState< Changes >( {} );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ isSaved, setIsSaved ] = useState( false );
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( items, view, fields ),
		[ items, view ]
	);
	const context = useMemo(
		() => ( {
			changes,
			change: ( { name, value: old }: Option, value: string ) => {
				setIsSaved( false );
				setChanges( ( { [ name ]: _, ...others } ) =>
					value === old ? others : { ...others, [ name ]: value }
				);
			},
		} ),
		[ changes ]
	);
	const pluginFields = screen.parts?.fields;
	const isChanged = Object.keys( changes ).length > 0;
	// Nobody knows when the fields of a plugin are different.
	const canSave = isChanged || !! pluginFields;

	useEffect( () => {
		if ( ! isChanged || isSaving ) {
			return undefined;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ isChanged, isSaving ] );

	const save = async ( form: HTMLFormElement ) => {
		const body = new FormData( form );
		setIsSaving( true );
		await submit( async ( send ) => {
			await send( url, { method: 'POST', body } );
			setChanges( {} );
			setIsSaved( true );
		} );
		setIsSaving( false );
	};

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			count={
				paginationInfo.totalItems
					? getItemCount(
							data.length,
							paginationInfo.totalItems,
							getWords()
						)
					: undefined
			}
		>
			<ChangesContext.Provider value={ context }>
				<AdminList
					data={ data }
					fields={ fields }
					view={ view }
					onChangeView={ setView }
					isLoading={ isNavigating && ! isSaving }
					paginationInfo={ paginationInfo }
					defaultLayouts={ LAYOUTS }
					getItemId={ getItemId }
					emptyTitle={ __( 'No settings found' ) }
					searchLabel={ __( 'Search names and values' ) }
				/>
			</ChangesContext.Provider>
			<form
				// eslint-disable-next-line no-restricted-syntax -- The fields are not in the form, and a page has one.
				id="admin-app-options"
				className="admin-app__options-form"
				action={ url }
				method="post"
				onSubmit={ ( event ) => {
					if ( ! canSave || isSaving ) {
						event.preventDefault();
					} else if ( canShowAgain() ) {
						event.preventDefault();
						void save( event.currentTarget );
					} else {
						// The browser sends it, and does not ask whether to leave.
						setIsSaving( true );
					}
				} }
			>
				{ formFields.map( ( [ name, value ] ) => (
					<input
						key={ name }
						type="hidden"
						name={ name }
						value={ value }
					/>
				) ) }
				{ isList && (
					<input
						type="hidden"
						name="page_options"
						value={ Object.keys( changes ).join( ',' ) }
					/>
				) }
				{ Object.entries( changes ).map( ( [ name, value ] ) => (
					<textarea
						key={ name }
						name={ prefix.replace( '%s', () => name ) }
						value={ value }
						hidden
						readOnly
					/>
				) ) }
				{ pluginFields && (
					<ServerHtml
						name="fields"
						html={ pluginFields }
						className="admin-app__option-fields"
					/>
				) }
				<div className="admin-app__form-footer">
					<span className="admin-app__form-status" role="status">
						{ isChanged && __( 'You have unsaved changes.' ) }
					</span>
					<WCButton
						__next40pxDefaultSize
						type="submit"
						variant="primary"
						isBusy={ isSaving }
						disabled={ ! canSave || isSaving }
						accessibleWhenDisabled
					>
						{ isSaved ? __( 'Saved' ) : __( 'Save' ) }
					</WCButton>
				</div>
			</form>
		</AdminScreen>
	);
}
