import { getBlockBindingsSource } from '@wordpress/blocks';
import {
	Button as WCButton,
	Popover as WCPopover,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import { DataForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { forwardRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useAnchor } from '@wordpress/rich-text';
import type { RichTextFormat } from '@wordpress/rich-text';
import { replace, trash, typography } from '@wordpress/icons';
import { Link, Stack, Text } from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';
import { BitDateFormat } from './date-format';
import { selectBitDate } from './select-value';
import { useCanEditSiteFacts } from './site-facts';
import { SITE_FACTS } from './store';
import { getSavedAttributes, parseBit } from './utils';
import type { Bit, BitArgs, BlockContext } from './utils';

const ANCHOR_SETTINGS = { tagName: 'data', className: 'wp-bit' };

type SettingsProps = {
	object: RichTextFormat;
	contentRef: React.RefObject< HTMLElement >;
	context: BlockContext;
	onChange: ( bit: Bit ) => void;
	onPickAnother: () => void;
	onConvert: () => void;
	onRemove: () => void;
	onClose: () => void;
};

/**
 * The popover of a selected bit.
 */
export const BitSettings = forwardRef< HTMLDivElement, SettingsProps >(
	function UnforwardedBitSettings(
		{
			object,
			contentRef,
			context,
			onChange,
			onPickAnother,
			onConvert,
			onRemove,
			onClose,
		},
		ref
	) {
		const anchor = useAnchor( {
			// eslint-disable-next-line react-hooks/refs
			editableContentElement: contentRef.current,
			settings: ANCHOR_SETTINGS,
		} );
		const canEditSiteFacts = useCanEditSiteFacts();
		const bit = parseBit( object );
		const name = getSavedAttributes( object ).value;

		return (
			<WCPopover
				ref={ ref }
				anchor={ anchor }
				className="editor-bits-settings"
				placement="bottom-start"
				offset={ 8 }
				// The caret stays in the text.
				focusOnMount={ false }
				onClose={ onClose }
				// It closes with the selection of the bit.
				onFocusOutside={ () => {} }
			>
				<Stack direction="column" gap="lg">
					<Stack justify="space-between" gap="sm">
						<Stack direction="column" gap="xs">
							<Text variant="heading-md">
								{ bit?.field.label ?? __( 'Unknown bit' ) }
							</Text>
							{ bit && (
								<Text
									variant="body-sm"
									className="editor-bits-settings__source"
								>
									{ getBlockBindingsSource( name )?.label }
								</Text>
							) }
						</Stack>
						<Stack className="editor-bits-settings__actions">
							{ [
								{
									icon: replace,
									label: __( 'Replace' ),
									onClick: onPickAnother,
								},
								{
									icon: typography,
									label: __( 'Convert to text' ),
									onClick: onConvert,
								},
								{
									icon: trash,
									label: __( 'Remove' ),
									onClick: onRemove,
								},
							].map( ( action ) => (
								<WCButton
									key={ action.label }
									size="compact"
									{ ...action }
								/>
							) ) }
						</Stack>
					</Stack>
					{ bit ? (
						<BitForm
							bit={ bit }
							context={ context }
							onChange={ onChange }
						/>
					) : (
						<Text
							variant="body-sm"
							className="editor-bits-settings__source"
						>
							{ __(
								'The saved text shows, because this value is not available anymore.'
							) }
						</Text>
					) }
					{ bit?.field.removed && (
						<Text
							variant="body-sm"
							className="editor-bits-settings__source"
						>
							{ __(
								'This was removed. The text stays as it is, but nobody can change it in the settings anymore.'
							) }
						</Text>
					) }
					{ name === SITE_FACTS &&
						canEditSiteFacts &&
						bit &&
						! bit.field.removed && (
							<Link
								openInNewTab
								href={ addQueryArgs( 'options-general.php', {
									page: 'site-facts',
									fact: getSavedAttributes( object )[
										'data-key'
									],
								} ) }
							>
								{ __( 'Edit in settings' ) }
							</Link>
						) }
				</Stack>
			</WCPopover>
		);
	}
);

function BitForm( {
	bit,
	context,
	onChange,
}: {
	bit: Bit;
	context: BlockContext;
	onChange: ( bit: Bit ) => void;
} ) {
	const setArgs = ( args: BitArgs ) =>
		onChange( { ...bit, args: { ...bit.args, ...args } } );
	const date = useSelect(
		( select: SelectFunction ) =>
			bit.field.type === 'date'
				? selectBitDate( select, bit, context )
				: undefined,
		[ bit, context ]
	);
	const settings = Object.entries( bit.field.settings ).filter(
		( [ id ] ) => bit.field.type !== 'date' || id !== 'format'
	);

	return (
		<>
			{ bit.field.type === 'date' && (
				<BitDateFormat
					// Without a post, today is an example.
					date={ date ?? new Date().toISOString() }
					format={ bit.args.format as string | null }
					onChange={ ( format ) => setArgs( { format } ) }
				/>
			) }
			{ settings.length > 0 && (
				<DataForm< BitArgs >
					data={ bit.args }
					fields={ settings.map(
						( [ id, { label, type = 'string', elements } ] ) =>
							( {
								id,
								label,
								type: type === 'string' ? 'text' : type,
								elements,
								Edit: type === 'boolean' ? 'toggle' : undefined,
							} ) as Field< BitArgs >
					) }
					form={ {
						layout: { type: 'regular' },
						fields: settings.map( ( [ id ] ) => id ),
					} }
					onChange={ setArgs }
				/>
			) }
		</>
	);
}
