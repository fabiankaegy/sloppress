import type { KeyboardEvent, ReactNode } from 'react';
import {
	Button as WCButton,
	Icon as WCIcon,
	SearchControl as WCSearchControl,
} from '@wordpress/components';
import { useDebouncedInput } from '@wordpress/compose';
import {
	privateApis as coreDataPrivateApis,
	store as coreStore,
	useEntityRecords,
} from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import { useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The menu next to it uses these overlays too.
	Popover,
	VisuallyHidden,
} from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';
import { TEMPLATE_POST_TYPE } from '../../store/constants';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

const { getTemplateInfo } = unlock( coreDataPrivateApis );

/** How many entries each list has before someone searches. */
const MAX_ITEMS = 6;

export interface PreviousDocument {
	postId: string | number;
	postType: string;
	navigate: () => void;
}

interface PostRecord {
	id: number;
	type: string;
	modified: string;
	title?: { rendered: string };
}

interface TemplateRecord {
	id: string;
	slug: string;
	title?: { rendered: string };
}

/**
 * Returns the posts of a type that match a search, or those that were edited last.
 *
 * @param postType The post type.
 * @param search   The search.
 * @param enabled  Whether to load them.
 */
function usePosts( postType: string, search: string, enabled = true ) {
	const { records, isResolving } = useEntityRecords< PostRecord >(
		'postType',
		postType,
		{
			_fields: 'id,modified,title,type',
			// One of them can be the current one.
			per_page: MAX_ITEMS + 1,
			status: [ 'publish', 'future', 'draft', 'pending', 'private' ],
			...( search
				? { search, orderby: 'relevance' }
				: { orderby: 'modified', order: 'desc' } ),
		},
		{ enabled }
	);
	return { posts: records ?? [], isResolving };
}

/**
 * Finds what can be opened: what was edited last, or what matches a search.
 *
 * @param search The search.
 */
function useDocuments( search: string ) {
	const { current, hasOwnList, hasTemplates, templateId, templateTypes } =
		useSelect( ( select ) => {
			const { getCurrentPost, getCurrentTemplateId, getEditorSettings } =
				select( editorStore );
			const { canUser, getCurrentTheme, getPostType } =
				select( coreStore );
			const theme = getCurrentTheme();
			const post = getCurrentPost() as { id: number; type: string };
			return {
				current: post,
				hasOwnList:
					! [ 'page', 'post' ].includes( post.type ) &&
					!! getPostType( post.type )?.viewable,
				hasTemplates:
					!! getEditorSettings().onNavigateToEntityRecord &&
					!! theme?.is_block_theme &&
					!! canUser( 'create', {
						kind: 'postType',
						name: TEMPLATE_POST_TYPE,
					} ),
				templateId: getCurrentTemplateId(),
				templateTypes: theme?.default_template_types,
			};
		}, [] );
	const lists = [
		usePosts( 'page', search ),
		usePosts( 'post', search ),
		usePosts( current.type, search, hasOwnList ),
	];
	const { records: templates } = useEntityRecords< TemplateRecord >(
		'postType',
		TEMPLATE_POST_TYPE,
		{ per_page: -1 },
		{ enabled: hasTemplates }
	);

	const matches = ( title: string ) =>
		title.toLowerCase().includes( search.toLowerCase() );
	const posts = lists
		.flatMap( ( list ) => list.posts )
		.filter( ( { id } ) => id !== current.id )
		.map( ( { title, ...post } ) => ( {
			...post,
			title: decodeEntities( title?.rendered ?? '' ),
		} ) )
		.sort( ( a, b ) =>
			search
				? // The server also finds text in the content.
					Number( matches( b.title ) ) - Number( matches( a.title ) )
				: b.modified.localeCompare( a.modified )
		);
	return {
		isLoading: lists.some( ( { isResolving } ) => isResolving ),
		posts: search ? posts : posts.slice( 0, MAX_ITEMS ),
		templates: ( templates ?? [] )
			.map( ( template ) => ( {
				id: template.id,
				isUsed: template.id === templateId,
				title: decodeEntities(
					getTemplateInfo( { template, templateTypes } ).title ?? ''
				),
			} ) )
			.filter(
				( { id, title } ) =>
					id !== String( current.id ) && matches( title )
			)
			.sort( ( a, b ) => Number( b.isUsed ) - Number( a.isUsed ) )
			.slice( 0, MAX_ITEMS ),
	};
}

function DocumentItem( {
	postType,
	title,
	detail,
	...props
}: {
	postType: string;
	title: string;
	detail?: string;
	href?: string;
	onClick?: () => void;
} ) {
	const { icon, kind } = useSelect(
		( select ) => ( {
			icon: unlock( select( editorStore ) ).getPostIcon( postType, {} ),
			kind:
				postType === TEMPLATE_POST_TYPE
					? undefined
					: select( coreStore ).getPostType( postType )?.labels
							?.singular_name,
		} ),
		[ postType ]
	);
	return (
		<li>
			<WCButton
				__next40pxDefaultSize
				className="editor-document-switcher__item"
				{ ...props }
			>
				<WCIcon icon={ icon } />
				<span className="editor-document-switcher__title">
					{ title || __( 'No title' ) }
				</span>
				<span className="editor-document-switcher__detail">
					{ detail ?? decodeEntities( kind ?? '' ) }
				</span>
			</WCButton>
		</li>
	);
}

function DocumentGroup( {
	label,
	children,
}: {
	label: string;
	children: ReactNode;
} ) {
	const id = useId();
	return (
		<>
			<h3 id={ id } className="editor-document-switcher__label">
				{ label }
			</h3>
			<ul aria-labelledby={ id }>{ children }</ul>
		</>
	);
}

/**
 * Moves the focus with the arrow keys, and opens the first result with Enter.
 *
 * @param event The event of the popover.
 */
function onKeyDown( event: KeyboardEvent< HTMLElement > ) {
	const { currentTarget, key, target } = event;
	const items = Array.from(
		currentTarget.querySelectorAll< HTMLElement >(
			'input, .editor-document-switcher__item'
		)
	);
	const index = items.indexOf( target as HTMLElement );
	const step = { ArrowDown: 1, ArrowUp: -1 }[ key ];
	if ( step && index !== -1 ) {
		event.preventDefault();
		items[ ( index + step + items.length ) % items.length ].focus();
	} else if ( key === 'Enter' && index === 0 ) {
		event.preventDefault();
		items[ 1 ]?.click();
	}
}

interface DocumentSettings {
	onNavigateToEntityRecord: ( document: {
		postId: string;
		postType: string;
	} ) => void;
	/** The documents that people came from. Only the post editor has them. */
	previousEntityRecords?: PreviousDocument[];
}

function DocumentList( { onClose }: { onClose: () => void } ) {
	const [ value, setValue, delayedValue ] = useDebouncedInput();
	const search = value && delayedValue;
	const { isLoading, posts, templates } = useDocuments( search );
	const { getCurrentPostType, getEditorSettings } = useSelect( editorStore );
	const {
		onNavigateToEntityRecord: navigateTo,
		previousEntityRecords: path,
	} = getEditorSettings() as Partial< DocumentSettings >;
	// The site editor has pages, but no posts.
	const isInPlace = ( postType: string ) =>
		!! navigateTo && ! path && postType === 'page';

	function openTemplate( postId: string ) {
		const { onNavigateToEntityRecord, previousEntityRecords } =
			getEditorSettings() as Partial< DocumentSettings >;
		onClose();
		if ( getCurrentPostType() === TEMPLATE_POST_TYPE ) {
			// It replaces this template. It is not inside of it.
			previousEntityRecords?.at( -1 )?.navigate();
		}
		onNavigateToEntityRecord?.( {
			postId,
			postType: TEMPLATE_POST_TYPE,
		} );
	}

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions
		<div className="editor-document-switcher" onKeyDown={ onKeyDown }>
			<WCSearchControl
				label={ __( 'Search pages, posts, and templates' ) }
				placeholder={ __( 'Open another page' ) }
				value={ value }
				onChange={ setValue }
			/>
			<div
				className="editor-document-switcher__results"
				aria-busy={ isLoading }
			>
				{ posts.length > 0 && (
					<DocumentGroup
						label={
							search
								? __( 'Pages and posts' )
								: __( 'Recently edited' )
						}
					>
						{ posts.map( ( { id, title, type } ) => (
							<DocumentItem
								key={ id }
								{ ...( isInPlace( type )
									? {
											onClick: () => {
												onClose();
												navigateTo?.( {
													postId: String( id ),
													postType: type,
												} );
											},
										}
									: {
											href: addQueryArgs( 'post.php', {
												post: id,
												action: 'edit',
											} ),
											onClick: onClose,
										} ) }
								postType={ type }
								title={ title }
							/>
						) ) }
					</DocumentGroup>
				) }
				{ templates.length > 0 && (
					<DocumentGroup label={ __( 'Templates' ) }>
						{ templates.map( ( { id, isUsed, title } ) => (
							<DocumentItem
								key={ id }
								postType={ TEMPLATE_POST_TYPE }
								title={ title }
								detail={
									isUsed ? __( 'Used here' ) : undefined
								}
								onClick={ () => openTemplate( id ) }
							/>
						) ) }
					</DocumentGroup>
				) }
				{ ! isLoading && ! posts.length && ! templates.length && (
					<p className="editor-document-switcher__empty">
						{ __( 'No results found.' ) }
					</p>
				) }
			</div>
		</div>
	);
}

/**
 * The name of the document in the header. It opens a list of other documents, so that
 * people can go to another page without leaving the editor.
 *
 * @param props          The component props.
 * @param props.children The content of the button.
 */
export default function DocumentSwitcher( {
	children,
}: {
	children: ReactNode;
} ) {
	const [ isOpen, setIsOpen ] = useState( false );
	return (
		<Popover.Root open={ isOpen } onOpenChange={ setIsOpen }>
			<Popover.Trigger
				render={
					<WCButton
						className="editor-document-bar__document"
						description={ __( 'Open another page' ) }
						size="compact"
					/>
				}
			>
				{ children }
			</Popover.Trigger>
			<Popover.Popup className="editor-document-switcher__popup">
				<VisuallyHidden render={ <Popover.Title /> }>
					{ __( 'Open another page' ) }
				</VisuallyHidden>
				<DocumentList onClose={ () => setIsOpen( false ) } />
			</Popover.Popup>
		</Popover.Root>
	);
}
