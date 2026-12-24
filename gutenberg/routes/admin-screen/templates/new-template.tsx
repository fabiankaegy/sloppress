import {
	Button as WCButton,
	Modal,
	SearchControl,
} from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import {
	useCallback,
	useEffect,
	useState,
	useTransition,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	archive,
	blockMeta,
	calendar,
	category,
	commentAuthorAvatar,
	home,
	layout,
	list,
	notFound,
	page,
	pencil,
	pin,
	search as searchIcon,
	tag,
	verse,
} from '@wordpress/icons';
import {
	Icon,
	InputControl,
	// eslint-disable-next-line @wordpress/use-recommended-components -- The app has its own copy of the package.
	Item,
	Notice,
	RadioGroupControl,
	Stack,
	Text,
} from '@wordpress/ui';
import type { ReactNode } from 'react';
import type {
	Choice,
	ChoiceItems,
	FoundItem,
	NewTemplate,
	Template,
	TemplatesData,
} from './types';

const ICONS: Record< string, typeof home > = {
	'front-page': home,
	home: verse,
	single: pin,
	page,
	archive,
	search: searchIcon,
	404: notFound,
	index: list,
	category,
	author: commentAuthorAvatar,
	date: calendar,
	tag,
};

function getIcon( { slug, items }: Choice ) {
	if ( slug.startsWith( 'archive-' ) ) {
		return archive;
	}
	return ICONS[ slug ] ?? ( items?.type === 'term' ? blockMeta : layout );
}

type Search = ( items: ChoiceItems, search: string ) => Promise< FoundItem[] >;

/**
 * Buttons below each other, for a choice.
 *
 * @param props
 * @param props.label The name of the list.
 * @param props.rows  The choices.
 */
function Choices( {
	label,
	rows,
}: {
	label: string;
	rows: {
		id: string;
		title: string;
		description?: string;
		icon?: ReactNode;
		onClick: () => void;
	}[];
} ) {
	return (
		<Item.Group aria-label={ label } density="compact">
			{ rows.map( ( { id, title, description, icon, onClick } ) => (
				<Item.ButtonRow key={ id } onClick={ onClick }>
					{ icon && <Item.Visual>{ icon }</Item.Visual> }
					<Item.Label>{ title }</Item.Label>
					{ description && (
						<Item.Description>{ description }</Item.Description>
					) }
				</Item.ButtonRow>
			) ) }
		</Item.Group>
	);
}

/**
 * The search for the one item that a template is for.
 *
 * @param props
 * @param props.items    What to search for.
 * @param props.onSearch Searches on the server.
 * @param props.onSelect Gets the template for the item.
 */
function ItemSearch( {
	items,
	onSearch,
	onSelect,
}: {
	items: ChoiceItems;
	onSearch: Search;
	onSelect: ( template: NewTemplate ) => void;
} ) {
	const [ text, setText ] = useState( '' );
	const [ found, setFound ] = useState< FoundItem[] | null >( null );
	const [ isSearching, startSearch ] = useTransition();
	const run = useCallback(
		( search: string ) =>
			startSearch( async () => {
				const result = await onSearch( items, search ).catch(
					() => []
				);
				// React ignores all but the last one.
				startSearch( () => setFound( result ) );
			} ),
		[ items, onSearch ]
	);
	const runSoon = useDebounce( run, 200 );
	useEffect( () => run( '' ), [ run ] );

	return (
		<Stack
			direction="column"
			gap="md"
			className="admin-app__template-search"
			aria-busy={ isSearching }
		>
			<SearchControl
				label={ items.search }
				placeholder={ items.search }
				value={ text }
				onChange={ ( value ) => {
					setText( value );
					runSoon( value );
				} }
			/>
			{ found?.length === 0 && <Text>{ items.notFound }</Text> }
			{ !! found?.length && (
				<Choices
					label={ items.singular }
					rows={ found.map( ( { title, link, template } ) => ( {
						id: template.slug!,
						title: title || __( '(no title)' ),
						description: link,
						onClick: () => onSelect( template ),
					} ) ) }
				/>
			) }
		</Stack>
	);
}

/**
 * The dialog that adds a template or a template part, or copies a template part.
 *
 * @param props
 * @param props.screen   The data of the screen.
 * @param props.original The template part to copy.
 * @param props.area     The area that is selected first.
 * @param props.onClose  Closes the dialog.
 * @param props.onSearch Searches for the items that can have a template of their own.
 * @param props.onCreate Creates the template. Returns what went wrong.
 */
export function NewTemplateModal( {
	screen: { postType, labels, areas, choices },
	original,
	area: defaultArea = 'uncategorized',
	onClose,
	onSearch,
	onCreate,
}: {
	screen: TemplatesData;
	original?: Template;
	area?: string;
	onClose: () => void;
	onSearch: Search;
	onCreate: ( template: NewTemplate ) => Promise< string | undefined >;
} ) {
	const isPart = postType === 'wp_template_part';
	// The steps so far. The last one shows.
	const [ steps, setSteps ] = useState<
		( 'name' | { choice: Choice; isSearch: boolean } )[]
	>( [] );
	const [ title, setTitle ] = useState(
		original
			? sprintf(
					/* translators: %s: Existing template part title */
					__( '%s (Copy)' ),
					original.title
				)
			: ''
	);
	const [ area, setArea ] = useState( original?.area || defaultArea );
	const [ error, setError ] = useState< string >();
	const [ isBusy, startCreating ] = useTransition();
	const create = ( template: NewTemplate ) => {
		if ( ! isBusy ) {
			startCreating( async () => setError( await onCreate( template ) ) );
		}
	};

	const step = isPart ? 'name' : steps.at( -1 );
	const add = ( next: ( typeof steps )[ number ] ) =>
		setSteps( [ ...steps, next ] );
	const back = steps.length > 0 && (
		<WCButton
			__next40pxDefaultSize
			variant="tertiary"
			onClick={ () => {
				setError( undefined );
				setSteps( steps.slice( 0, -1 ) );
			} }
		>
			{ __( 'Back' ) }
		</WCButton>
	);

	let heading = original ? __( 'Duplicate template part' ) : labels.add;
	let content;
	if ( step === 'name' ) {
		heading = isPart ? heading : __( 'Create custom template' );
		const defaultTitle = __( 'Custom Template' );
		content = (
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					create(
						isPart
							? { title, area, copy: original?.id }
							: { title: title || defaultTitle }
					);
				} }
			>
				<Stack direction="column" gap="xl">
					<InputControl
						label={ __( 'Name' ) }
						value={ title }
						onValueChange={ setTitle }
						required={ isPart }
						placeholder={ isPart ? undefined : defaultTitle }
						description={
							isPart
								? undefined
								: __(
										// eslint-disable-next-line no-restricted-syntax -- 'sidebar' is a common web design term for layouts
										'Describe the template, e.g. "Post with sidebar". A custom template can be manually applied to any post or page.'
									)
						}
					/>
					{ isPart && (
						<RadioGroupControl
							label={ __( 'Area' ) }
							value={ area }
							onValueChange={ ( value ) => setArea( value ) }
							items={ areas.map( ( item ) => ( {
								label: item.label,
								value: item.area,
								description: item.description,
							} ) ) }
						/>
					) }
					<Stack direction="row" gap="sm" justify="flex-end">
						{ back || (
							<WCButton
								__next40pxDefaultSize
								variant="tertiary"
								onClick={ onClose }
							>
								{ __( 'Cancel' ) }
							</WCButton>
						) }
						<WCButton
							__next40pxDefaultSize
							variant="primary"
							type="submit"
							isBusy={ isBusy }
							disabled={ isBusy }
							accessibleWhenDisabled
						>
							{ original ? __( 'Duplicate' ) : __( 'Create' ) }
						</WCButton>
					</Stack>
				</Stack>
			</form>
		);
	} else if ( step ) {
		const { choice, isSearch } = step;
		const { slug, items } = choice;
		heading = sprintf(
			// translators: %s: Name of the post type e.g: "Post".
			__( 'Add template: %s' ),
			items!.singular
		);
		content = (
			<Stack direction="column" gap="lg">
				<Text>
					{ isSearch
						? __(
								'This template will be used only for the specific item chosen.'
							)
						: __(
								'Select whether to create a single template for all items or a specific one.'
							) }
				</Text>
				{ isSearch ? (
					<ItemSearch
						items={ items! }
						onSearch={ onSearch }
						onSelect={ create }
					/>
				) : (
					<Choices
						label={ choice.title }
						rows={ [
							{
								id: 'all',
								title: items!.all,
								// translators: The user is given the choice to set up a template for all items of a post type or taxonomy, or just a specific one.
								description: __( 'For all items' ),
								onClick: () =>
									create( {
										slug,
										title: choice.title,
										description: choice.description,
									} ),
							},
							{
								id: 'one',
								title: items!.singular,
								// translators: The user is given the choice to set up a template for all items of a post type or taxonomy, or just a specific one.
								description: __( 'For a specific item' ),
								onClick: () =>
									add( { choice, isSearch: true } ),
							},
						] }
					/>
				) }
				<Stack direction="row" justify="flex-end">
					{ back }
				</Stack>
			</Stack>
		);
	} else {
		content = (
			<Stack direction="column" gap="lg">
				<Text>
					{ __( 'Select what the new template should apply to:' ) }
				</Text>
				<Choices
					label={ heading }
					rows={ [
						...choices.map( ( choice ) => ( {
							id: choice.slug,
							title: choice.title,
							description: choice.description,
							icon: <Icon icon={ getIcon( choice ) } />,
							onClick: () =>
								choice.items
									? add( {
											choice,
											isSearch: choice.exists,
										} )
									: create( {
											slug: choice.slug,
											title: choice.title,
											description: choice.description,
										} ),
						} ) ),
						{
							id: 'custom',
							title: __( 'Custom template' ),
							description: __(
								'A custom template can be manually applied to any post or page.'
							),
							icon: <Icon icon={ pencil } />,
							onClick: () => add( 'name' ),
						},
					] }
				/>
			</Stack>
		);
	}

	return (
		<Modal
			title={ heading }
			size="medium"
			focusOnMount="firstContentElement"
			onRequestClose={ onClose }
		>
			<Stack direction="column" gap="lg">
				{ error && (
					<Notice.Root intent="error">
						<Notice.Description>{ error }</Notice.Description>
					</Notice.Root>
				) }
				<div key={ steps.length }>{ content }</div>
			</Stack>
		</Modal>
	);
}
