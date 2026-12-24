import apiFetch from '@wordpress/api-fetch';
import { getBlockBindingsSource } from '@wordpress/blocks';
import { Button as WCButton } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { InputControl, SelectControl, Stack, Text } from '@wordpress/ui';
import { formatBitDate } from './date';
import { detectFact } from './fact-type';
import { SITE_FACTS, store as bitsStore } from './store';
import type { SiteFact } from './store';
import { getAvailableBits } from './utils';
import type { Bit } from './utils';

type Settings = { site_facts: SiteFact[] };

/**
 * Whether the user can add and change the facts of the site.
 */
export function useCanEditSiteFacts(): boolean {
	return useSelect(
		( select: SelectFunction ) =>
			!! getBlockBindingsSource( SITE_FACTS ) &&
			!! select( coreStore ).canUser( 'update', {
				kind: 'root',
				name: 'site',
			} ),
		[]
	);
}

/**
 * Adds a fact to the site, and to the bits that the editor offers.
 *
 * @return A function that returns the bit of the new fact.
 */
function useAddSiteFact() {
	const { receiveSiteFacts } = useDispatch( bitsStore );

	return async ( fact: Omit< SiteFact, 'key' > ): Promise< Bit > => {
		// Not from the store, because someone else may have changed them since.
		const { site_facts: facts } = await apiFetch< Settings >( {
			path: '/wp/v2/settings?_fields=site_facts',
		} );
		const {
			site_facts: [ { key } ],
		} = await apiFetch< Settings >( {
			path: '/wp/v2/settings?_fields=site_facts',
			method: 'POST',
			data: { site_facts: [ fact, ...facts ] },
		} );
		// These also have the facts of plugins.
		await receiveSiteFacts(
			await apiFetch< SiteFact[] >( {
				path: '/wp-block-editor/v1/site-facts',
			} )
		);
		return getAvailableBits( {}, [ fact.type ] ).find(
			( { name, args } ) => name === SITE_FACTS && args.key === key
		)!;
	};
}

/**
 * A form that turns a text into a fact of the site.
 *
 * @param props
 * @param props.text     The selected text.
 * @param props.onAdd    Called with the bit of the new fact, and its text.
 * @param props.onCancel Called when the writer goes back to the list.
 */
export function NewSiteFact( {
	text,
	onAdd,
	onCancel,
}: {
	text: string;
	onAdd: ( bit: Bit, text: string ) => void;
	onCancel: () => void;
} ) {
	const addSiteFact = useAddSiteFact();
	const [ label, setLabel ] = useState( '' );
	const [ { type, value }, setFact ] = useState( () => detectFact( text ) );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState< string >();
	const isComplete = !! label.trim() && !! value.trim();
	const types = [
		{ value: 'string', label: __( 'Text' ) },
		{ value: 'url', label: __( 'Link' ) },
		{ value: 'date', label: __( 'Date' ) },
	];

	async function onSubmit( event: React.FormEvent ) {
		event.preventDefault();
		if ( ! isComplete || isSaving ) {
			return;
		}
		setIsSaving( true );
		setError( undefined );
		try {
			const bit = await addSiteFact( {
				label: label.trim(),
				type,
				value: value.trim(),
			} );
			onAdd(
				bit,
				( type === 'date' && formatBitDate( value ) ) || value.trim()
			);
		} catch ( exception ) {
			setError(
				( exception as Error ).message ||
					__( 'The fact could not be saved.' )
			);
			setIsSaving( false );
		}
	}

	return (
		<form onSubmit={ onSubmit }>
			<Stack direction="column" gap="lg">
				<Stack direction="column" gap="xs">
					<Text variant="heading-md">{ __( 'New site fact' ) }</Text>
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
					type={ type === 'string' ? 'text' : type }
					value={ value }
					onValueChange={ ( newValue ) =>
						setFact( { type, value: newValue } )
					}
				/>
				<SelectControl
					label={ __( 'Type' ) }
					items={ types }
					value={ types.find( ( item ) => item.value === type ) }
					onValueChange={ ( item ) =>
						item &&
						setFact( {
							type: item.value as SiteFact[ 'type' ],
							value,
						} )
					}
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
