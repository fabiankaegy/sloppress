import { useMemo, useState, type RefObject } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { drawerRight } from '@wordpress/icons';
import {
	AdminPanel,
	AdminScreen,
	postAjax,
	useOptimisticState,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import type { ReactNode } from 'react';
import { announceResize } from '../dashboard/board-element';
import { ShowMenu } from '../dashboard/show-menu';
import { useBoard, type Layout } from '../dashboard/use-board';
import { ServerHtml } from '../server-html';
import type { Screen } from '../types';
import { useForms } from '../use-forms';
import { HiddenFields, type HiddenField } from './hidden-fields';
import { SaveButton } from './save-button';
import { CONTEXTS, type MetaBoxes } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import '../forms.css';
import '../dashboard/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const changeLayout = ( layout: Layout, change: Partial< Layout > ) => ( {
	...layout,
	...change,
} );

/**
 * A form with meta boxes, such as the one for a link: what it is about, with boxes below, and a
 * panel for the details with more boxes and the button that saves.
 *
 * One `<form>` is around both, with the fields and the names of the classic screen. So the file of
 * WordPress saves it, and the boxes and the scripts of plugins work. The user can move, close and
 * hide the boxes, with the same options as on the classic screen.
 *
 * @param props
 * @param props.screen      The data of the screen. Its `parts` have the markup of plugins, by `box-` and the ID.
 * @param props.admin       What `useAdminScreen()` returned.
 * @param props.formRef     Gets the form. `useFormValues()` needs it, too.
 * @param props.id          The ID and the name of the form.
 * @param props.action      The file that saves it.
 * @param props.fields      Its hidden fields.
 * @param props.boxes       The boxes.
 * @param props.components  The content of the boxes that the app draws, by ID.
 * @param props.onSent      Runs when the server has answered, for a form without a notice.
 * @param props.detailsLink What is in the header of the panel, such as a link to see the item.
 * @param props.details     What is in the panel, above its boxes.
 * @param props.remove      The button that deletes the item.
 * @param props.children    What the item is about, above the other boxes.
 */
export function MetaBoxForm( {
	screen,
	admin,
	formRef,
	id,
	action,
	fields,
	boxes,
	components,
	onSent,
	detailsLink,
	details,
	remove,
	children,
}: {
	screen: Screen;
	admin: AdminScreenState;
	formRef: RefObject< HTMLFormElement | null >;
	id: string;
	action: string;
	fields: HiddenField[];
	boxes: MetaBoxes;
	components: Record< string, ReactNode >;
	onSent?: () => void;
	detailsLink?: ReactNode;
	details: ReactNode;
	remove?: ReactNode;
	children: ReactNode;
} ) {
	const { page, fixed, widgets, nonces } = boxes;
	const [ hasDetails, setHasDetails ] = useState( false );
	useForms( formRef, screen, admin, onSent );

	const [ layout, applyLayout ] = useOptimisticState(
		admin,
		useMemo(
			(): Layout => ( {
				columns: boxes.columns,
				closed: boxes.closed,
				hidden: boxes.hidden,
			} ),
			[ boxes ]
		),
		changeLayout
	);
	const onChange = ( change: Partial< Layout > ) =>
		applyLayout(
			change,
			async () => {
				const { columns } = change;
				if ( columns ) {
					await postAjax( {
						action: 'meta-box-order',
						_ajax_nonce: nonces.order,
						page,
						page_columns: 2,
						...Object.fromEntries(
							CONTEXTS.map( ( name, index ) => [
								`order[${ name }]`,
								[ ...fixed[ index ], ...columns[ index ] ].join(
									','
								),
							] )
						),
					} );
					return;
				}
				const { closed, hidden } = { ...layout, ...change };
				await postAjax( {
					action: 'closed-postboxes',
					closedpostboxesnonce: nonces.boxes,
					page,
					closed: closed.join( ',' ),
					hidden: hidden.join( ',' ),
				} );
			},
			__( 'The boxes are as they were before.' )
		);
	const toggle = ( box: string ) => {
		const isHidden = layout.hidden.includes( box );
		onChange( {
			hidden: isHidden
				? layout.hidden.filter( ( other ) => other !== box )
				: [ ...layout.hidden, box ],
		} );
		if ( isHidden ) {
			announceResize();
		}
	};

	const renderList = useBoard( {
		ref: formRef,
		names: CONTEXTS,
		widgets,
		layout,
		onChange,
		hideLabel: __( 'Hide from this screen' ),
		dragLabel: __( 'Drag boxes here' ),
		renderBody: ( box ) =>
			widgets[ box ].hasComponent ? (
				<div className="inside admin-app__meta-box">
					{ components[ box ] }
				</div>
			) : (
				<ServerHtml
					name={ `box-${ box }` }
					className="inside"
					html={ screen.parts?.[ `box-${ box }` ] ?? '' }
				/>
			),
	} );
	const ids = layout.columns.flat();

	return (
		<AdminScreen
			admin={ admin }
			form={ {
				ref: formRef,
				id,
				name: id,
				method: 'post',
				action,
				className: 'admin-app__meta-boxes',
				// The browser shows what is missing, which can be in the panel that has no room.
				onInvalidCapture: ( { target } ) =>
					setHasDetails(
						!! ( target as Element ).closest(
							'.admin-app__panel.is-details'
						)
					),
			} }
			actions={ [
				{
					id: 'details',
					label: __( 'Details' ),
					icon: drawerRight,
					opensPanel: true,
					onClick: () => setHasDetails( true ),
				},
			] }
			menu={
				ids.length > 0 && (
					<ShowMenu
						label={ __( 'Show on this screen' ) }
						onToggle={ toggle }
						items={ ids.map( ( box ) => ( {
							id: box,
							title: widgets[ box ].title,
							isShown: ! layout.hidden.includes( box ),
						} ) ) }
					/>
				)
			}
			hasDetails
			panels={
				<AdminPanel
					title={ __( 'Details' ) }
					width="details"
					isOpen={ hasDetails }
					onClose={ () => setHasDetails( false ) }
					actions={ detailsLink }
					footer={
						<>
							{ remove }
							<SaveButton name="save" />
						</>
					}
				>
					<div className="admin-app__meta-box-column">
						{ details }
						{ renderList( 1 ) }
					</div>
				</AdminPanel>
			}
		>
			<HiddenFields fields={ fields } />
			<div className="admin-app__meta-box-column">
				{ children }
				{ renderList( 0 ) }
				{ renderList( 2 ) }
			</div>
		</AdminScreen>
	);
}
