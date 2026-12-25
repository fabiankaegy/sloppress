import { Button as WCButton, Modal } from '@wordpress/components';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { useContext, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Stack } from '@wordpress/ui';
import { prepareMetaField } from '../../packages/editor/src/components/post-record-form/utils';
import { mergeValues } from '../admin-post-form/merge-values';
import {
	QuickEditContext,
	type Changes,
	type QuickEditProblem,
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
	if ( id === 'ping_status' ) {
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
 * Quick edit for one post, or bulk edit for several.
 *
 * @param props What `wp_admin_app_get_quick_edit()` returned.
 */
export function QuickEdit(
	props: QuickEditData & {
		context?: {
			onClose: () => void;
			onHide: () => void;
			save: (
				ids: number[],
				changes: Changes,
				statusLabel?: string
			) => Promise< QuickEditProblem | undefined >;
		};
	}
) {
	const { ids, form } = props;
	const fields = useMemo(
		() => props.fields.map( getField ),
		[ props.fields ]
	);
	const isBulk = ids.length > 1;
	const fallbackContext = useContext( QuickEditContext );
	const { onClose, onHide, save } = props.context ?? fallbackContext;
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
		const values = { ...changes };
		for ( const { id, searchPath } of props.fields ) {
			if ( searchPath && changes[ id ] ) {
				values[ id ] = getTermChanges(
					changes[ id ] as Term[],
					props.item[ id ] as Term[]
				);
			}
		}
		const newProblem = await save( ids, values, status?.label );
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
						variant="secondary"
						className="admin-app__cancel"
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
