import type { Action } from '@wordpress/dataviews';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	backup,
	download,
	fullscreen,
	heart,
	pencil,
	trash,
} from '@wordpress/icons';
import {
	ActionForm,
	type ActionParts,
} from '../../admin-post-list/post-actions';
import type { ListAction } from '../../admin-post-list/types';
import { CategoryForm } from './pattern-form';
import type { Pattern, PatternCategory } from './types';

const getTitle = ( [ { title } ]: Pattern[] ) => title || __( '(no title)' );

/** The parts of the actions that change patterns. The server has their names, and runs them. */
const getActionParts = (): Record< string, ActionParts< Pattern > > => ( {
	'rename-post': {
		input: { label: __( 'Name' ), getValue: ( { title } ) => title },
		getMessage: () => __( 'Name updated' ),
	},
	'reset-post': {
		icon: backup,
		submitLabel: __( 'Reset' ),
		getQuestion: () =>
			__(
				'Go back to the original pattern? This changes it everywhere it is used.'
			),
		getMessage: ( items ) =>
			items.length > 1
				? sprintf(
						/* translators: %d: The number of items. */
						__( '%d items reset.' ),
						items.length
					)
				: sprintf(
						/* translators: %s: The template/part's name. */
						__( '"%s" reset.' ),
						getTitle( items )
					),
	},
	'delete-post': {
		icon: trash,
		submitLabel: __( 'Delete' ),
		isDestructive: true,
		getQuestion: ( items ) => {
			const isUsed = items.some( ( { isSynced } ) => isSynced );
			if ( items.length > 1 ) {
				const { length } = items;
				return isUsed
					? sprintf(
							// translators: %d: number of patterns to delete.
							_n(
								'Delete %d pattern? Synced ones disappear everywhere they are used.',
								'Delete %d patterns? Synced ones disappear everywhere they are used.',
								length
							),
							length
						)
					: sprintf(
							// translators: %d: number of patterns to delete.
							_n(
								'Delete %d pattern?',
								'Delete %d patterns?',
								length
							),
							length
						);
			}
			return isUsed
				? sprintf(
						// translators: %s: The title of a pattern.
						__(
							'Delete “%s”? It disappears everywhere it is used.'
						),
						getTitle( items )
					)
				: sprintf(
						// translators: %s: The title of a pattern.
						__( 'Delete “%s”?' ),
						getTitle( items )
					);
		},
		getMessage: ( items ) =>
			items.length > 1
				? __( 'Items deleted.' )
				: sprintf(
						/* translators: %s: The title of a pattern. */
						__( '“%s” deleted.' ),
						getTitle( items )
					),
	},
} );

/**
 * Returns the actions of the list.
 *
 * @param options
 * @param options.actions     The actions of core that no plugin removed.
 * @param options.categories  The categories.
 * @param options.favorites   The IDs of the favorites.
 * @param options.run         Runs an action on the server, and shows the message.
 * @param options.onEdit      Opens the editor.
 * @param options.onPreview   Opens the panel.
 * @param options.onFavorite  Marks a pattern, or removes the mark.
 * @param options.onDuplicate Opens the form for a copy.
 * @param options.onExport    Saves patterns as files.
 */
export function getPatternActions( {
	actions,
	categories,
	favorites,
	run,
	onEdit,
	onPreview,
	onFavorite,
	onDuplicate,
	onExport,
}: {
	actions: ListAction[];
	categories: PatternCategory[];
	favorites: string[];
	run: (
		id: string,
		items: Pattern[],
		message: string,
		value?: string | string[]
	) => void;
	onEdit: ( pattern: Pattern ) => void;
	onPreview: ( pattern: Pattern ) => void;
	onFavorite: ( pattern: Pattern ) => void;
	onDuplicate: ( pattern: Pattern ) => void;
	onExport: ( patterns: Pattern[] ) => void;
} ): Action< Pattern >[] {
	const allParts = getActionParts();
	const fromServer = actions.flatMap(
		( { id, label, supportsBulk } ): Action< Pattern >[] => {
			const base = {
				id,
				label,
				supportsBulk,
				isEligible: ( item: Pattern ) => item.actions.includes( id ),
			};
			switch ( id ) {
				case 'view-post-revisions':
					return [
						{
							...base,
							label: ( [ item ] ) =>
								sprintf(
									/* translators: %d: number of revisions. */
									__( 'View revisions (%d)' ),
									item?.revisions?.count ?? 0
								),
							callback: ( [ { revisions } ] ) =>
								window.location.assign(
									`revision.php?revision=${ revisions?.id }`
								),
						},
					];
				case 'duplicate-pattern':
					return [
						{
							...base,
							callback: ( [ item ] ) => onDuplicate( item ),
						},
					];
				case 'export-pattern':
					return [ { ...base, icon: download, callback: onExport } ];
			}
			const parts = allParts[ id ];
			if ( ! parts ) {
				return [];
			}
			return [
				{
					...base,
					icon: parts.icon,
					modalHeader: label,
					hideModalHeader: ! parts.input,
					modalFocusOnMount: 'firstContentElement',
					RenderModal: ( props ) => (
						<ActionForm
							{ ...props }
							parts={ parts }
							run={ ( items, value ) =>
								run(
									id,
									items,
									parts.getMessage( items ),
									value
								)
							}
						/>
					),
				},
			];
		}
	);
	return [
		{
			id: 'edit-post',
			label: __( 'Edit' ),
			icon: pencil,
			isEligible: ( { editUrl } ) => !! editUrl,
			callback: ( [ item ] ) => onEdit( item ),
		},
		{
			id: 'preview-pattern',
			label: __( 'Preview' ),
			icon: fullscreen,
			callback: ( [ item ] ) => onPreview( item ),
		},
		{
			id: 'favorite-pattern',
			label: ( [ item ] ) =>
				item && favorites.includes( item.id )
					? __( 'Remove from favorites' )
					: __( 'Add to favorites' ),
			icon: heart,
			callback: ( [ item ] ) => onFavorite( item ),
		},
		{
			id: 'add-to-category',
			label: __( 'Add to category' ),
			modalHeader: __( 'Add to category' ),
			modalFocusOnMount: 'firstContentElement',
			supportsBulk: true,
			// Patterns from code have the categories of that code.
			isEligible: ( item ) => item.actions.includes( 'add-to-category' ),
			RenderModal: ( { items, closeModal } ) => (
				<CategoryForm
					categories={ categories }
					onClose={ closeModal }
					onSubmit={ ( labels ) =>
						run(
							'add-to-category',
							items,
							__( 'Pattern categories updated.' ),
							labels
						)
					}
				/>
			),
		},
		...fromServer,
	];
}
