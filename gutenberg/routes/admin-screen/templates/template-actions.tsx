import type { Action } from '@wordpress/dataviews';
import { __, _x, sprintf } from '@wordpress/i18n';
import { backup, trash } from '@wordpress/icons';
import {
	ActionForm,
	type ActionParts,
} from '../../admin-post-list/post-actions';
import type { ListAction } from '../../admin-post-list/types';
import { getDeleteDialog, type UsedItem } from '../used-by';
import type { Template } from './types';

const getTitle = ( [ { title } ]: Template[] ) => title || __( '(no title)' );

/** The parts of the actions that change templates. The server has their names, and runs them. */
const getActionParts = (): Record< string, ActionParts< Template > > => ( {
	'rename-post': {
		input: { label: __( 'Name' ), getValue: ( { title } ) => title },
		getMessage: () => __( 'Name updated' ),
	},
	'reset-post': {
		icon: backup,
		getQuestion: ( items ) => ( {
			title:
				items.length > 1
					? sprintf(
							/* translators: %d: The number of items. */
							__( 'Reset %d items?' ),
							items.length
						)
					: sprintf(
							/* translators: %s: Name of a template. */
							__( 'Reset “%s”?' ),
							getTitle( items )
						),
			label: __( 'Reset' ),
			text: __(
				'It goes back to how the theme has it. All changes to it are lost.'
			),
			isDestructive: true,
		} ),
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
		getMessage: ( items ) =>
			items.length > 1
				? __( 'Items deleted.' )
				: sprintf(
						/* translators: %s: The template/part's name. */
						_x( '"%s" deleted.', 'template part' ),
						getTitle( items )
					),
	},
} );

/**
 * Returns the actions of the list.
 *
 * @param actions     The actions of core that no plugin removed.
 * @param run         Runs an action, and shows the message.
 * @param onDuplicate Opens the dialog for a copy.
 * @param onEdit      Opens the editor.
 * @param getUsedItem Returns what `wp_get_uses()` needs to know about a template.
 */
export function getTemplateActions(
	actions: ListAction[],
	run: (
		id: string,
		items: Template[],
		message: string,
		value?: string
	) => void,
	onDuplicate: ( item: Template ) => void,
	onEdit: ( item: Template ) => void,
	getUsedItem: ( item: Template ) => UsedItem
) {
	const allParts = getActionParts();
	// Most templates are files of the theme, which have no other action.
	const edit: Action< Template > = {
		id: 'edit-post',
		label: __( 'Edit' ),
		callback: ( [ item ] ) => onEdit( item ),
	};
	const others = actions.flatMap(
		( { id, label, supportsBulk } ): Action< Template >[] => {
			const base = {
				id,
				label,
				supportsBulk,
				isEligible: ( item: Template ) => item.actions.includes( id ),
			};
			if ( id === 'view-post-revisions' ) {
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
			}
			if ( id === 'duplicate-template-part' ) {
				return [
					{ ...base, callback: ( [ item ] ) => onDuplicate( item ) },
				];
			}
			const parts = allParts[ id ];
			if ( ! parts ) {
				return [];
			}
			if ( id === 'delete-post' ) {
				return [
					{
						...base,
						icon: parts.icon,
						modalFocusOnMount: 'firstContentElement',
						...getDeleteDialog( getUsedItem, parts, ( items ) =>
							run( id, items, parts.getMessage( items ) )
						),
					},
				];
			}
			return [
				{
					...base,
					icon: parts.icon,
					modalHeader: ( items ) =>
						parts.getQuestion?.( items ).title ?? label,
					modalSize: 'small',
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
	return [ edit, ...others ];
}
