'use client';

import { Button as WCButton, Modal } from '@wordpress/components';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { useContext, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { mergeValues, useFormFields } from '@wordpress/routes-admin-app';
import { Notice, Stack } from '@wordpress/ui';
import { prepareMetaField } from '../../packages/editor/src/components/post-record-form/utils';
import {
	QuickEditContext,
	type Changes,
	type QuickEditProblem,
} from './quick-edit-context';
import type { QuickEditData } from './types';

type Values = Record< string, any >;

/**
 * Adds to a field what only JavaScript can have.
 *
 * @param field The field, from PHP.
 * @return The field.
 */
function getField( field: Field< Values > ): Field< Values > {
	const { id, type, elements } = field;
	if ( id === 'ping_status' ) {
		return {
			...field,
			getValue: ( { item } ) => item.ping_status === 'open',
			setValue: ( { value } ) => ( {
				ping_status: value ? 'open' : 'closed',
			} ),
		};
	}
	if ( id.startsWith( 'meta.' ) ) {
		return prepareMetaField( field );
	}
	if ( type === 'array' && elements ) {
		// The control only accepts strings, and terms have numbers.
		const getValue = ( { item }: { item: Values } ): string[] =>
			( item[ id ] ?? [] ).map( String );
		return {
			...field,
			elements: elements.map( ( { value, label } ) => ( {
				value: String( value ),
				label,
			} ) ),
			getValue,
			setValue: ( { value } ) => ( { [ id ]: value.map( Number ) } ),
			render: ( { item } ) => {
				const value = getValue( { item } );
				return elements
					.filter( ( element ) =>
						value.includes( String( element.value ) )
					)
					.map( ( { label } ) => label )
					.join( ', ' );
			},
		};
	}
	return field;
}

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

	return (
		<Modal
			title={
				isBulk
					? sprintf(
							/* translators: %s: Number of items. */
							__( 'Edit %s items' ),
							String( ids.length )
						)
					: __( 'Quick edit' )
			}
			size="medium"
			onRequestClose={ onClose }
			focusOnMount="firstContentElement"
		>
			<Stack direction="column" gap="xl">
				{ problem?.message && (
					<Notice.Root intent="error">
						<Notice.Description>
							{ problem.message }
						</Notice.Description>
					</Notice.Root>
				) }
				<RecordForm { ...formProps } onSubmit={ submit } />
				<Stack direction="row" gap="sm" justify="flex-end">
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ onClose }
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
				</Stack>
			</Stack>
		</Modal>
	);
}
