import { UsesOfItem } from '@wordpress/admin-ui';
import { Button as WCButton } from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { Field, Form } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Stack } from '@wordpress/ui';
import type { ComponentProps } from 'react';
import type { Errors, Fact, FactValues } from './types';

const NO_VALUES: FactValues = { label: '', value: '' };

const FORM: Form = {
	layout: { type: 'regular' },
	fields: [ 'label', 'value' ],
};

const getFields = (): Field< FactValues >[] => [
	{
		id: 'label',
		label: __( 'Name' ),
		type: 'text',
		isValid: { required: true },
	},
	{
		id: 'value',
		label: __( 'Value' ),
		type: 'text',
		isValid: { required: true },
	},
];

/**
 * The form of a fact, next to the list.
 *
 * @param props
 * @param props.fact     The fact, also with changes that the server still has to save. Nothing for a new one.
 * @param props.isSaved  Whether the server knows the fact.
 * @param props.onSave   Saves the values. Returns why the server refused them, or nothing when it did not.
 * @param props.onDelete Deletes the fact.
 */
export function FactPanel( {
	fact,
	isSaved,
	onSave,
	onDelete,
	...panelProps
}: {
	fact?: Fact;
	isSaved: boolean;
	onSave: ( values: FactValues ) => Promise< Errors | undefined >;
	onDelete: () => void;
} & Pick<
	ComponentProps< typeof AdminPanel >,
	'isOpen' | 'onClose' | 'panelProps'
> ) {
	const fields = useMemo( getFields, [] );
	const [ edits, setEdits ] = useState< Partial< FactValues > >( {} );
	const [ errors, setErrors ] = useState< Errors >();
	const [ isSaving, setIsSaving ] = useState( false );
	const [ hasToSaveAgain, setHasToSaveAgain ] = useState( false );
	const [ hasSaved, setHasSaved ] = useState( false );

	const { label, value } = { ...( fact ?? NO_VALUES ), ...edits };
	const data = useMemo( () => ( { label, value } ), [ label, value ] );
	const old = fact ?? NO_VALUES;
	const hasChanges = label !== old.label || value !== old.value;

	const { formProps, validate } = useRecordForm( {
		data,
		fields,
		form: FORM,
		onChange: ( changes ) =>
			setEdits( ( current ) => ( { ...current, ...changes } ) ),
		errors,
	} );

	const save = useEvent( async () => {
		if ( ! hasChanges || ! validate() ) {
			return;
		}
		if ( isSaving ) {
			setHasToSaveAgain( true );
			return;
		}
		setIsSaving( true );
		try {
			const refused = await onSave( data );
			setErrors( refused );
			if ( ! refused ) {
				setHasSaved( true );
				// Unless someone typed something else meanwhile.
				setEdits( ( current ) => ( current === edits ? {} : current ) );
			}
		} finally {
			setIsSaving( false );
		}
	} );
	// A new fact only has its key after the first save, so the next one has to wait.
	useEffect( () => {
		if ( hasToSaveAgain && ! isSaving ) {
			setHasToSaveAgain( false );
			void save();
		}
	}, [ hasToSaveAgain, isSaving, save ] );

	useEffect( () => {
		if ( ! hasChanges ) {
			return;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ hasChanges ] );

	const title = isSaved ? __( 'Edit fact' ) : __( 'Add fact' );
	const savedLabel = hasSaved && ! hasChanges ? __( 'Saved' ) : __( 'Save' );

	return (
		<AdminPanel
			{ ...panelProps }
			title={ title }
			hasPadding
			footer={
				<>
					{ isSaved && (
						<WCButton
							__next40pxDefaultSize
							variant="tertiary"
							isDestructive
							onClick={ onDelete }
						>
							{ __( 'Delete' ) }
						</WCButton>
					) }
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						accessibleWhenDisabled
						disabled={ ! hasChanges || isSaving }
						onClick={ save }
					>
						{ isSaved ? savedLabel : title }
					</WCButton>
				</>
			}
		>
			<Stack
				direction="column"
				gap="2xl"
				className="admin-app__site-fact"
			>
				<RecordForm
					{ ...formProps }
					label={ title }
					onSubmit={ save }
				/>
				{ fact && isSaved && (
					<UsesOfItem type="site_fact" id={ fact.key } limit={ 20 } />
				) }
			</Stack>
		</AdminPanel>
	);
}
