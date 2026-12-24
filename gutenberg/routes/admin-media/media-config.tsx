import type { Action, Field } from '@wordpress/dataviews';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	audio,
	copy,
	download,
	external,
	file as fileIcon,
	link,
	linkOff,
	pencil,
	trash,
	undo,
	video,
} from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import { getText } from '../admin-screen/dom';
import type { ListConfig } from '../admin-screen/list-config';
import type { ListTable, Row } from '../admin-screen/list-table';
import screenStyles from '../admin-screen/style.module.css';
import type { AdminScreen } from '../admin-screen/types';
import { AttachModal } from './attach-modal';
import styles from './style.module.css';
import type { MediaData } from './types';

const ICONS: Record< string, typeof fileIcon > = { audio, video };

const getFile = ( screen: AdminScreen, { id }: Row ) =>
	screen.data.items?.[ id ] as MediaData | undefined;

/**
 * The small image of a file. One without an image has its icon, and its name in the grid.
 *
 * @param props
 * @param props.file The file.
 */
function Thumbnail( { file }: { file?: MediaData } ) {
	if ( file?.image ) {
		return (
			<span className={ styles.thumbnail }>
				<img src={ file.image } alt="" loading="lazy" />
				{ file.type !== 'image' && (
					<span className={ styles.format }>{ file.format }</span>
				) }
			</span>
		);
	}
	return (
		<span className={ styles.thumbnail }>
			<span className={ styles.file }>
				<Icon icon={ ICONS[ file?.type ?? '' ] ?? fileIcon } />
				<span className={ styles.filename }>{ file?.filename }</span>
			</span>
		</span>
	);
}

const getTitle = ( { cells }: Row ) =>
	getText( cells.title?.querySelector( 'strong' ) );

/**
 * Splits the filter for the type of files. Whether a file is attached, and who it
 * belongs to, are the views of the list. The rest is a filter, which works in each view.
 *
 * @param table The list table.
 */
function splitFilter( table: ListTable ) {
	const filter = table.filters.find(
		( { name } ) => name === 'attachment-filter'
	);
	if ( ! filter ) {
		return;
	}
	const current = new URLSearchParams( window.location.search ).get(
		filter.name
	);
	const types = filter.elements.filter( ( { value } ) =>
		value.startsWith( 'post_mime_type:' )
	);
	const views = [
		{ value: filter.defaultValue, label: __( 'All' ) },
		...filter.elements.filter( ( element ) => ! types.includes( element ) ),
	];
	table.views = [
		...views.map( ( { value, label } ) => ( {
			slug: value || 'all',
			label,
			href: value
				? `upload.php?${ filter.name }=${ value }`
				: 'upload.php',
			isCurrent: value === ( current ?? '' ),
		} ) ),
		...table.views,
	];
	table.filters = [
		...table.filters.filter( ( other ) => other !== filter ),
		{
			name: 'post_mime_type',
			label: __( 'Type' ),
			defaultValue: '',
			elements: types.map( ( { value, label } ) => ( {
				value: value.replace( 'post_mime_type:', '' ),
				label,
			} ) ),
		},
	];
}

/** The media library. */
export const mediaConfig: ListConfig = {
	hasGrid: true,
	addFile: 'media-new.php',
	view: { mediaField: 'thumbnail' },
	filterLabels: { m: __( 'Date' ) },
	prepare: ( table ) => {
		splitFilter( table );
		for ( const row of table.rows ) {
			// Links that are next to the post, and not below the title.
			const parent = row.cells.parent;
			const detach = parent?.querySelector< HTMLElement >(
				'.detach-from-parent'
			);
			const attach = parent?.querySelector< HTMLElement >(
				'[onclick*="findPosts"]'
			);
			if ( detach ) {
				row.actions.detach = detach;
			}
			if ( attach ) {
				row.actions.attach = attach;
			}
			[ detach, attach, parent?.querySelector( 'br' ) ].forEach(
				( part ) => part?.remove()
			);
		}
	},
	fields: {
		title: {
			getValue: ( { item } ) => getTitle( item ),
			render: ( { item } ) => (
				<span className={ screenStyles.lines }>
					{ getTitle( item ) }
					<span className={ screenStyles.detail }>
						{ getText(
							item.cells.title?.querySelector( '.filename' )
						) }
					</span>
				</span>
			),
		},
	},
	getExtraFields: ( _table, screen ): Field< Row >[] => [
		{
			id: 'thumbnail',
			label: __( 'Preview' ),
			enableSorting: false,
			filterBy: false,
			render: ( { item } ) => (
				<Thumbnail file={ getFile( screen, item ) } />
			),
		},
		{
			id: 'size',
			label: __( 'File size' ),
			enableSorting: false,
			filterBy: false,
			getValue: ( { item } ) => getFile( screen, item )?.size,
		},
	],
	extraColumns: [ 'size' ],
	order: [ 'author', 'parent', 'size', 'date' ],
	actions: {
		known: {
			edit: { icon: pencil },
			copy: {
				icon: copy,
				// The script of the classic list copies it, also without HTTPS.
				run: async ( [ item ] ) => {
					item.actions.copy.click();
					return __( 'File URL copied.' );
				},
			},
			download: {
				icon: download,
				run: async ( [ item ] ) => item.actions.download.click(),
			},
			view: { icon: external },
			detach: { icon: linkOff },
			trash: { icon: trash },
			untrash: { icon: undo, isPrimary: true },
			delete: {
				icon: trash,
				confirm: ( items ) =>
					sprintf(
						/* translators: %d: Number of files. */
						_n(
							'You are about to permanently delete %d file. Posts that use it will no longer show it. This cannot be undone.',
							'You are about to permanently delete %d files. Posts that use them will no longer show them. This cannot be undone.',
							items.length
						),
						items.length
					),
			},
		},
		hidden: [ 'attach' ],
	},
	getExtraActions: ( table, screen ): Action< Row >[] => [
		{
			id: 'attach',
			label: __( 'Attach to a post' ),
			icon: link,
			supportsBulk: true,
			modalSize: 'medium',
			isEligible: ( { actions } ) => !! actions.attach,
			RenderModal: ( props ) => (
				<AttachModal { ...props } table={ table } screen={ screen } />
			),
		},
	],
};
