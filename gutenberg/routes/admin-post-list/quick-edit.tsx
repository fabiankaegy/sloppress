'use client';

import { Button as WCButton } from '@wordpress/components';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { useContext, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	ListDrawer,
	mergeValues,
	useFormFields,
} from '@wordpress/routes-admin-app';
import { Notice } from '@wordpress/ui';
import { prepareMetaField } from '../../packages/editor/src/components/post-record-form/utils';
import { getPostField } from '../admin-post-form/fields';
import {
	QuickEditContext,
	type Changes,
	type QuickEditProblem,
} from './quick-edit-context';
import type { QuickEditData } from './types';

type Values = Record< string, any >;

const getField = ( field: Field< Values > ) =>
	field.id.startsWith( 'meta.' )
		? prepareMetaField( field )
		: getPostField( field );

/**
 * Quick edit for one post, or bulk edit for several. The browser only loads this
 * when someone opens it.
 *
 * @param props What `wp_admin_app_get_quick_edit()` returned.
 */
export function QuickEdit( props: QuickEditData ) {
	const { ids, form } = props;
	const formFields = useFormFields( props.fields, props.modules );
	const fields = useMemo( () => formFields.map( getField ), [ formFields ] );
	const isBulk = ids.length > 1;
	const { onClose, onHide, save } = useContext( QuickEditContext );
	const [ changes, setChanges ] = useState< Changes >( {} );
	const [ problem, setProblem ] = useState< QuickEditProblem >();
	const [ isSaving, setIsSaving ] = useState( false );
	const data = useMemo(
		() => mergeValues( props.item, changes ),
		[ props.item, changes ]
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
		if ( isSaving || ! validate() ) {
			return;
		}
		const status = props.fields
			.find( ( { id } ) => id === 'status' )
			?.elements?.find( ( { value } ) => value === changes.status );
		setIsSaving( true );
		const newProblem = await save( ids, changes, status?.label );
		if ( newProblem ) {
			setProblem( newProblem );
			setIsSaving( false );
		} else {
			onClose();
		}
	};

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

	// After React has removed the dialog.
	useEffect( () => ( isSaving ? undefined : onHide ), [ isSaving, onHide ] );

	if ( isSaving ) {
		// The list shows the changes. The form comes back with them when something is wrong.
		return null;
	}

	const title = isBulk
		? sprintf(
				/* translators: %s: Number of items. */
				__( 'Edit %s items' ),
				String( ids.length )
			)
		: __( 'Quick edit' );
	const close = () => {
		onClose();
		return true;
	};

	return (
		<ListDrawer label={ title } onClose={ close }>
			<AdminPanel
				title={ title }
				hasPadding
				isOpen
				canClose
				onClose={ close }
				footer={
					<>
						<WCButton
							__next40pxDefaultSize
							variant="secondary"
							className="admin-app__cancel"
							onClick={ close }
						>
							{ __( 'Cancel' ) }
						</WCButton>
						<WCButton
							__next40pxDefaultSize
							variant="primary"
							onClick={ submit }
						>
							{ __( 'Save' ) }
						</WCButton>
					</>
				}
			>
				{ problem?.message && (
					<Notice.Root
						intent="error"
						className="admin-post-list__problem"
					>
						<Notice.Description>
							{ problem.message }
						</Notice.Description>
					</Notice.Root>
				) }
				<RecordForm { ...formProps } onSubmit={ submit } />
			</AdminPanel>
		</ListDrawer>
	);
}
