'use client';

import { Button as WCButton, Modal } from '@wordpress/components';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import {
	useContext,
	useMemo,
	useState,
	useTransition,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { invalidateScreens } from '@wordpress/routes-admin-app';
import { Notice, Stack } from '@wordpress/ui';
import { QuickEditContext } from './quick-edit-context';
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
	const { postType, nonce, ids, form } = props;
	const fields = useMemo(
		() => props.fields.map( getField ),
		[ props.fields ]
	);
	const isBulk = ids.length > 1;
	const { onClose, onSaved, saveQuickEdit } = useContext( QuickEditContext );
	const [ changes, setChanges ] = useState< Record< string, unknown > >( {} );
	const [ problem, setProblem ] = useState< string >();
	const [ fieldErrors, setFieldErrors ] =
		useState< Record< string, string > >();
	const [ isSaving, startSaving ] = useTransition();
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
		errors: fieldErrors,
	} );

	const save = () => {
		if ( ! isDirty ) {
			onClose();
			return;
		}
		if ( isSaving || ! validate() ) {
			return;
		}
		startSaving( async () => {
			setProblem( undefined );
			try {
				const result = await saveQuickEdit!(
					postType,
					nonce,
					ids,
					changes
				);
				invalidateScreens();
				setFieldErrors( result.fieldErrors );
				if (
					result.errors.length ||
					Object.keys( result.fieldErrors ).length
				) {
					setProblem( result.errors.join( ' ' ) );
					return;
				}
				onSaved(
					sprintf(
						/* translators: %s: Number of posts. */
						_n(
							'%s item updated.',
							'%s items updated.',
							result.done
						),
						String( result.done )
					)
				);
			} catch ( error ) {
				// eslint-disable-next-line no-console
				console.error( error );
				setProblem(
					__(
						'The changes could not be saved. Copy them, reload the page and try again.'
					)
				);
			}
		} );
	};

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
				{ problem && (
					<Notice.Root intent="error">
						<Notice.Description>{ problem }</Notice.Description>
					</Notice.Root>
				) }
				<RecordForm { ...formProps } onSubmit={ save } />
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
						onClick={ save }
						isBusy={ isSaving }
						disabled={ isSaving }
						accessibleWhenDisabled
					>
						{ __( 'Save' ) }
					</WCButton>
				</Stack>
			</Stack>
		</Modal>
	);
}
