import { __experimentalDateFormatPicker as DateFormatPicker } from '@wordpress/block-editor';
import { getBlockBindingsSource } from '@wordpress/blocks';
import {
	Button as WCButton,
	Popover as WCPopover,
} from '@wordpress/components';
import { DataForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { getSettings } from '@wordpress/date';
import { forwardRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useAnchor } from '@wordpress/rich-text';
import type { RichTextFormat } from '@wordpress/rich-text';
import { Stack, Text } from '@wordpress/ui';
import { getSavedAttributes, parseBit } from './utils';
import type { Bit, BitArgs } from './utils';

const ANCHOR_SETTINGS = { tagName: 'data', className: 'wp-bit' };

type SettingsProps = {
	object: RichTextFormat;
	contentRef: React.RefObject< HTMLElement >;
	onChange: ( bit: Bit ) => void;
	onPickAnother: () => void;
	onConvert: () => void;
	onClose: () => void;
};

/**
 * The popover of a selected bit.
 */
export const BitSettings = forwardRef< HTMLDivElement, SettingsProps >(
	function UnforwardedBitSettings(
		{ object, contentRef, onChange, onPickAnother, onConvert, onClose },
		ref
	) {
		const anchor = useAnchor( {
			// eslint-disable-next-line react-hooks/refs
			editableContentElement: contentRef.current,
			settings: ANCHOR_SETTINGS,
		} );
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
					<Stack direction="column" gap="xs">
						<Text variant="heading-md">
							{ bit?.field.label ?? __( 'Unknown bit' ) }
						</Text>
						<Text
							variant="body-sm"
							className="editor-bits-settings__source"
						>
							{ bit
								? getBlockBindingsSource( name )?.label
								: __(
										'The saved text shows, because the plugin that provides the value is not active.'
									) }
						</Text>
					</Stack>
					{ bit && <BitForm bit={ bit } onChange={ onChange } /> }
					<Stack gap="sm">
						<WCButton
							variant="secondary"
							size="compact"
							onClick={ onPickAnother }
						>
							{ __( 'Replace' ) }
						</WCButton>
						<WCButton
							variant="tertiary"
							size="compact"
							onClick={ onConvert }
						>
							{ __( 'Convert to text' ) }
						</WCButton>
					</Stack>
				</Stack>
			</WCPopover>
		);
	}
);

function BitForm( {
	bit,
	onChange,
}: {
	bit: Bit;
	onChange: ( bit: Bit ) => void;
} ) {
	const setArgs = ( args: BitArgs ) =>
		onChange( { ...bit, args: { ...bit.args, ...args } } );
	const settings = Object.entries( bit.field.settings ).filter(
		( [ id ] ) => bit.field.type !== 'date' || id !== 'format'
	);

	return (
		<>
			{ bit.field.type === 'date' && (
				<DateFormatPicker
					format={ bit.args.format as string }
					defaultFormat={ getSettings().formats.date }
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
