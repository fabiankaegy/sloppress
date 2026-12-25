import { Button as WCButton } from '@wordpress/components';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	// `ListDrawer` has it in a layer below the other components.
	// eslint-disable-next-line @wordpress/use-recommended-components
	Drawer,
	Notice,
	Stack,
} from '@wordpress/ui';
import { prepareMetaField } from '../../packages/editor/src/components/post-record-form/utils';
import { ListDrawer } from '../admin-post-form/list-drawer';
import { mergeValues } from '../admin-post-form/merge-values';
import { getText } from './get-text';
import type {
	Changes,
	QuickEditContext,
	QuickEditProblem,
} from './quick-edit-context';
import { getTermChanges, TermsControl, type Term } from './terms-control';
import type { QuickEditData } from './types';

type Values = Record< string, any >;

/**
 * Adds to a field what only JavaScript can have.
 *
 * @param data The field, from PHP.
 * @return The field.
 */
function getField(
	data: QuickEditData[ 'fields' ][ number ]
): Field< Values > {
	const { searchPath, canCreate, ...field } = data;
	const { id } = field;
	if ( id.startsWith( 'meta.' ) ) {
		return prepareMetaField( field );
	}
	// For several posts, it is a choice.
	if ( id === 'ping_status' && field.type === 'boolean' ) {
		return {
			...field,
			getValue: ( { item } ) => item.ping_status === 'open',
			setValue: ( { value } ) => ( {
				ping_status: value ? 'open' : 'closed',
			} ),
		};
	}
	if ( searchPath ) {
		return {
			...field,
			Edit: ( props ) => (
				<TermsControl
					{ ...props }
					searchPath={ searchPath }
					canCreate={ canCreate }
				/>
			),
			render: ( { item } ) =>
				( item[ id ] as Term[] | undefined )
					?.map( ( { name } ) => name )
					.join( ', ' ),
		};
	}
	return field;
}

/**
 * Quick edit for one post, or bulk edit for several, in a drawer over the list.
 *
 * @param props What `wp_admin_app_get_quick_edit()` returned, and what the list knows.
 */
export function QuickEdit(
	props: QuickEditData & { context: QuickEditContext }
) {
	const { ids, form, item, context } = props;
	const { isOpen, onClose, onChange, onEnd } = context;
	const fields = useMemo(
		() => props.fields.map( getField ),
		[ props.fields ]
	);
	const [ changes, setChanges ] = useState< Changes >( {} );
	const [ problem, setProblem ] = useState< QuickEditProblem >();
	const [ isSaving, setIsSaving ] = useState( false );
	const [ isClosed, setIsClosed ] = useState( false );
	const data = useMemo(
		() => mergeValues( item, changes ),
		[ item, changes ]
	);

	const { formProps, isDirty, validate } = useRecordForm( {
		data,
		fields,
		form,
		onChange: ( edits ) =>
			setChanges( ( old ) => mergeValues( old, edits ) ),
		errors: problem?.fieldErrors,
	} );

	const submit = async () => {
		if ( ! isDirty ) {
			onClose();
			return;
		}
		if ( ! isOpen || ! validate() ) {
			return;
		}
		const status = props.fields
			.find( ( { id } ) => id === 'status' )
			?.elements?.find( ( { value } ) => value === changes.status );
		const values = { ...changes };
		for ( const { id, searchPath } of props.fields ) {
			if ( searchPath && changes[ id ] ) {
				values[ id ] = getTermChanges(
					changes[ id ] as Term[],
					item[ id ] as Term[]
				);
			}
		}
		// The list shows the changes. The form comes back with them when something is wrong.
		setIsSaving( true );
		await context.onSubmit();
		const newProblem = await context.save( ids, values, status?.label );
		setIsSaving( false );
		if ( newProblem ) {
			setProblem( newProblem );
			setIsClosed( false );
			context.onRefused();
		}
	};

	useEffect( () => {
		if ( isClosed && ! isSaving ) {
			onEnd();
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- It is a new function each time.
	}, [ isClosed, isSaving ] );

	// Someone can leave while the server still has to say whether it takes the changes.
	useEffect( () => {
		if ( ! isDirty ) {
			return;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ isDirty ] );
	useEffect( () => {
		if ( isOpen ) {
			onChange( isDirty );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- It is a new function each time.
	}, [ isOpen, isDirty ] );

	// The list can be used while the drawer slides out.
	const wasOpenRef = useRef( isOpen );
	const { formRef } = formProps;
	useEffect( () => {
		if ( wasOpenRef.current && ! isOpen ) {
			const { activeElement } = document;
			if (
				formRef.current
					?.closest( '[role="dialog"]' )
					?.contains( activeElement )
			) {
				( activeElement as HTMLElement ).blur();
			}
			context.focusPost();
		}
		wasOpenRef.current = isOpen;
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only closing moves the focus.
	}, [ isOpen ] );

	return (
		<ListDrawer
			isOpen={ isOpen }
			onClose={ onClose }
			onClosed={ () => setIsClosed( true ) }
			finalFocus={ false }
		>
			<Drawer.Header>
				<Drawer.Title className="admin-post-list__quick-edit-title">
					{ ids.length > 1
						? sprintf(
								/* translators: %s: Number of items. */
								__( 'Edit %s items' ),
								ids.length.toLocaleString()
							)
						: sprintf(
								/* translators: 1: What the form does. 2: Title of a post. */
								__( '%1$s: %2$s' ),
								__( 'Quick edit' ),
								getText( String( item.title ?? '' ) ) ||
									__( '(no title)' )
							) }
				</Drawer.Title>
				<Drawer.CloseIconButton />
			</Drawer.Header>
			<Drawer.Content>
				<Stack direction="column" gap="xl">
					{ problem?.message && (
						<Notice.Root intent="error">
							<Notice.Description>
								{ problem.message }
							</Notice.Description>
						</Notice.Root>
					) }
					<RecordForm { ...formProps } onSubmit={ submit } />
				</Stack>
			</Drawer.Content>
			<Drawer.Footer>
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
					accessibleWhenDisabled
					disabled={ ! isDirty }
					onClick={ submit }
				>
					{ __( 'Save' ) }
				</WCButton>
			</Drawer.Footer>
		</ListDrawer>
	);
}
