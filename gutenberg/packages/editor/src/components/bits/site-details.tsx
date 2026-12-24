import apiFetch from '@wordpress/api-fetch';
import {
	getBlockBindingsSource,
	store as blocksStore,
} from '@wordpress/blocks';
import type { BlockBindingsSourceField } from '@wordpress/blocks';
import { Button as WCButton } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { InputControl, Stack, Text } from '@wordpress/ui';
import { getDefaultArgs } from './utils';
import type { Bit } from './utils';
import { unlock } from '../../lock-unlock';

export const SITE_DETAILS = 'core/site-details';

type SiteDetail = {
	key: string;
	label: string;
	type: BlockBindingsSourceField[ 'type' ];
	value: string;
};

type Settings = { site_details: SiteDetail[] };

/**
 * Whether the user can add and change the details of the site.
 */
export function useCanEditSiteDetails(): boolean {
	return useSelect(
		( select: SelectFunction ) =>
			!! getBlockBindingsSource( SITE_DETAILS ) &&
			!! select( coreStore ).canUser( 'update', {
				kind: 'root',
				name: 'site',
			} ),
		[]
	);
}

/**
 * Adds a detail to the site, and to the bits that the editor offers.
 *
 * @return A function that returns the bit of the new detail.
 */
function useAddSiteDetail() {
	const { addBlockBindingsSource } = unlock( useDispatch( blocksStore ) );

	return async ( label: string, value: string ): Promise< Bit > => {
		// Not from the store, because someone else may have changed them since.
		const { site_details: details } = await apiFetch< Settings >( {
			path: '/wp/v2/settings?_fields=site_details',
		} );
		const saved = await apiFetch< Settings >( {
			path: '/wp/v2/settings?_fields=site_details',
			method: 'POST',
			data: { site_details: [ ...details, { label, value } ] },
		} );
		const fields = saved.site_details.map( ( detail ) => ( {
			label: detail.label,
			type: detail.type,
			args: { key: detail.key },
			settings:
				getBlockBindingsSource( SITE_DETAILS )?.fields?.find(
					( { args } ) => args.key === detail.key
				)?.settings ?? {},
		} ) );
		addBlockBindingsSource( {
			...getBlockBindingsSource( SITE_DETAILS ),
			name: SITE_DETAILS,
			fields,
		} );
		const field = fields[ fields.length - 1 ];
		return {
			name: SITE_DETAILS,
			usesContext: [],
			field,
			args: getDefaultArgs( field ),
		};
	};
}

/**
 * A form that turns a text into a detail of the site.
 *
 * @param props
 * @param props.text     The selected text.
 * @param props.onAdd    Called with the bit of the new detail, and its value.
 * @param props.onCancel Called when the writer goes back to the list.
 */
export function NewSiteDetail( {
	text,
	onAdd,
	onCancel,
}: {
	text: string;
	onAdd: ( bit: Bit, value: string ) => void;
	onCancel: () => void;
} ) {
	const addSiteDetail = useAddSiteDetail();
	const [ label, setLabel ] = useState( '' );
	const [ value, setValue ] = useState( text );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState< string >();
	const isComplete = !! label.trim() && !! value.trim();

	async function onSubmit( event: React.FormEvent ) {
		event.preventDefault();
		if ( ! isComplete || isSaving ) {
			return;
		}
		setIsSaving( true );
		setError( undefined );
		try {
			onAdd(
				await addSiteDetail( label.trim(), value.trim() ),
				value.trim()
			);
		} catch ( exception ) {
			setError(
				( exception as Error ).message ||
					__( 'The detail could not be saved.' )
			);
			setIsSaving( false );
		}
	}

	return (
		<form onSubmit={ onSubmit }>
			<Stack direction="column" gap="lg">
				<Stack direction="column" gap="xs">
					<Text variant="heading-md">
						{ __( 'New site detail' ) }
					</Text>
					<Text
						variant="body-sm"
						className="editor-bits-settings__source"
					>
						{ __(
							'Other texts can use it too. When you change it in the settings, it changes everywhere.'
						) }
					</Text>
				</Stack>
				<InputControl
					// eslint-disable-next-line jsx-a11y/no-autofocus
					autoFocus
					label={ __( 'Name' ) }
					placeholder={ __( 'Phone number' ) }
					value={ label }
					onValueChange={ setLabel }
				/>
				<InputControl
					label={ __( 'Value' ) }
					value={ value }
					onValueChange={ setValue }
				/>
				{ !! error && <Text role="alert">{ error }</Text> }
				<Stack justify="flex-end" gap="sm">
					<WCButton
						variant="tertiary"
						size="compact"
						onClick={ onCancel }
					>
						{ __( 'Back' ) }
					</WCButton>
					<WCButton
						type="submit"
						variant="primary"
						size="compact"
						accessibleWhenDisabled
						disabled={ ! isComplete || isSaving }
						isBusy={ isSaving }
					>
						{ __( 'Save and insert' ) }
					</WCButton>
				</Stack>
			</Stack>
		</form>
	);
}
