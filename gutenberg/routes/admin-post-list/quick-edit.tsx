import { Button as WCButton, Modal } from '@wordpress/components';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { useContext, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Stack } from '@wordpress/ui';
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
function getField(
	field: QuickEditData[ 'fields' ][ number ]
): Field< Values > {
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
	if ( type === 'array' && elements ) {
		// The control searches the values, and people type the name of a term. Two can have the same.
		const names = new Map< string, number >();
		for ( const { value, label } of elements ) {
			names.set(
				names.has( label ) ? `${ label } (${ value })` : label,
				value
			);
		}
		const allNames = Array.from( names.keys() );
		// A new term has its name in place of an ID.
		const getValue = ( { item }: { item: Values } ): string[] =>
			( item[ id ] ?? [] ).flatMap(
				( term: number | string ) =>
					allNames.find( ( name ) => names.get( name ) === term ) ??
					( typeof term === 'string' ? term : [] )
			);
		const getTerm = ( name: string ) =>
			names.get( name ) ??
			names.get(
				allNames.find(
					( other ) => other.toLowerCase() === name.toLowerCase()
				) ?? ''
			) ??
			name;
		return {
			...field,
			elements: allNames.map( ( name ) => ( {
				value: name,
				label: name,
			} ) ),
			isValid: { ...field.isValid, elements: ! field.canCreate },
			getValue,
			setValue: ( { value } ) => ( {
				[ id ]: Array.from( new Set( value.map( getTerm ) ) ),
			} ),
			render: ( { item } ) => getValue( { item } ).join( ', ' ),
		};
	}
	return field;
}

/**
 * Quick edit for one post, or bulk edit for several.
 *
 * @param props What `wp_admin_app_get_quick_edit()` returned.
 */
export function QuickEdit( props: QuickEditData ) {
	const { ids, form } = props;
	const fields = useMemo(
		() => props.fields.map( getField ),
		[ props.fields ]
	);
	const isBulk = ids.length > 1;
	const { onClose, onHide, save } = useContext( QuickEditContext );
	const [ changes, setChanges ] = useState< Changes >( {} );
	const [ problem, setProblem ] = useState< QuickEditProblem >();
	const [ isSaving, setIsSaving ] = useState( false );
	const data = useMemo(
		() => ( { ...props.item, ...changes } ),
		[ props.item, changes ]
	);

	const { formProps, isDirty, validate } = useRecordForm( {
		data,
		fields,
		form,
		onChange: ( edits ) =>
			setChanges( ( old ) => ( { ...old, ...edits } ) ),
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
