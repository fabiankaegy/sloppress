import {
	Button as WCButton,
	ComboboxControl,
	Modal,
} from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, RadioGroupControl, Stack } from '@wordpress/ui';
import type { ChosenPage, HomepageSettingsData, PageOption } from './types';

/** What the form gets from the list that opened it. */
export interface HomepageContext {
	onClose: () => void;
	findPages: ( search: string ) => Promise< PageOption[] >;
	/** Saves the pages. Returns what is wrong, or nothing when they are saved. */
	save: (
		homepage: ChosenPage | null,
		posts: ChosenPage | null
	) => Promise< string | undefined >;
}

/** What the value of an option starts with that creates a page. The title comes after it. */
const CREATE = 'create:';

const getChosenPage = ( option: PageOption | null ): ChosenPage | null =>
	option &&
	( option.value.startsWith( CREATE )
		? { title: option.value.slice( CREATE.length ) }
		: { id: Number( option.value ) } );

/**
 * A field for a page. Someone can also type the title of a page that does not exist, to create it.
 *
 * @param props
 * @param props.label     The label.
 * @param props.help      What the page is for.
 * @param props.value     The chosen page.
 * @param props.onChange  Gets the page that someone chose.
 * @param props.pages     The pages before someone searches.
 * @param props.canCreate Whether the user can create a page.
 * @param props.findPages Searches for pages.
 */
function PageControl( {
	label,
	help,
	value,
	onChange,
	pages,
	canCreate,
	findPages,
}: {
	label: string;
	help: string;
	value: PageOption | null;
	onChange: ( page: PageOption | null ) => void;
	pages: PageOption[];
	canCreate: boolean;
	findPages: HomepageContext[ 'findPages' ];
} ) {
	const [ found, setFound ] = useState( pages );
	const [ search, setSearch ] = useState( '' );
	const lastSearchRef = useRef( '' );
	const find = useDebounce( async ( text: string ) => {
		const results = await findPages( text );
		// The answer to an older search can come later.
		if ( lastSearchRef.current === text ) {
			setFound( results );
		}
	}, 200 );

	const title = search.trim();
	const isNew =
		canCreate &&
		!! title &&
		! found.some(
			( page ) => page.label.toLowerCase() === title.toLowerCase()
		);
	const options = [
		...( value && ! found.some( ( page ) => page.value === value.value )
			? [ value ]
			: [] ),
		...found,
		...( isNew
			? [
					{
						value: CREATE + title,
						label: sprintf(
							/* translators: %s: The title of a new page. */
							__( 'Create the page “%s”' ),
							title
						),
					},
				]
			: [] ),
	];

	return (
		<ComboboxControl
			label={ label }
			help={ help }
			value={ value?.value ?? null }
			options={ options }
			expandOnFocus={ false }
			onFilterValueChange={ ( text ) => {
				setSearch( text );
				lastSearchRef.current = text.trim();
				find( text.trim() );
			} }
			onChange={ ( chosen ) =>
				onChange(
					options.find( ( option ) => option.value === chosen ) ??
						null
				)
			}
		/>
	);
}

/**
 * The form for what visitors see first: the latest posts, or a page. The browser only loads this
 * when someone opens it.
 *
 * @param props What `wp_admin_app_get_homepage_settings()` returned, and the list. React context does not work here,
 *              because the form is in another script.
 */
export function HomepageSettings(
	props: HomepageSettingsData & { context: HomepageContext }
) {
	const { pages, canCreate } = props;
	const { onClose, save, findPages } = props.context;
	const [ isPage, setIsPage ] = useState( !! props.homepage );
	const [ homepage, setHomepage ] = useState( props.homepage );
	const [ posts, setPosts ] = useState( props.posts );
	const [ problem, setProblem ] = useState< string >();
	const [ isSaving, setIsSaving ] = useState( false );

	const submit = async () => {
		if ( isSaving ) {
			return;
		}
		if ( isPage && ! homepage ) {
			setProblem( __( 'Choose the page that visitors see first.' ) );
			return;
		}
		setIsSaving( true );
		const newProblem = await save(
			isPage ? getChosenPage( homepage ) : null,
			isPage ? getChosenPage( posts ) : null
		);
		if ( newProblem ) {
			setProblem( newProblem );
			setIsSaving( false );
		} else {
			onClose();
		}
	};

	return (
		<Modal
			title={ __( 'Homepage settings' ) }
			size="medium"
			onRequestClose={ onClose }
			focusOnMount="firstContentElement"
		>
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					submit();
				} }
			>
				<Stack direction="column" gap="xl">
					{ problem && (
						<Notice.Root intent="error">
							<Notice.Description>{ problem }</Notice.Description>
						</Notice.Root>
					) }
					<RadioGroupControl
						label={ __( 'Your homepage shows' ) }
						value={ isPage ? 'page' : 'posts' }
						items={ [
							{
								value: 'posts',
								label: __( 'Your latest posts' ),
							},
							{ value: 'page', label: __( 'A page' ) },
						] }
						onValueChange={ ( value ) =>
							setIsPage( value === 'page' )
						}
					/>
					{ isPage && (
						<>
							<PageControl
								label={ __( 'Homepage' ) }
								help={ __( 'What visitors see first.' ) }
								value={ homepage }
								onChange={ setHomepage }
								pages={ pages }
								canCreate={ canCreate }
								findPages={ findPages }
							/>
							<PageControl
								label={ __( 'Posts page' ) }
								help={ __(
									'Shows your latest posts, instead of its own content. Leave it empty if your site has no blog.'
								) }
								value={ posts }
								onChange={ setPosts }
								pages={ pages }
								canCreate={ canCreate }
								findPages={ findPages }
							/>
						</>
					) }
					<Stack direction="row" gap="sm" justify="flex-end">
						<WCButton
							__next40pxDefaultSize
							variant="secondary"
							className="admin-app__cancel"
							onClick={ onClose }
						>
							{ __( 'Cancel' ) }
						</WCButton>
						<WCButton
							__next40pxDefaultSize
							variant="primary"
							type="submit"
							isBusy={ isSaving }
							aria-disabled={ isSaving }
						>
							{ __( 'Save' ) }
						</WCButton>
					</Stack>
				</Stack>
			</form>
		</Modal>
	);
}
