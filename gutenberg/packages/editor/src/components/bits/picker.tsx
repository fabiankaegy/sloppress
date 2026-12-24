import {
	Button as WCButton,
	Popover as WCPopover,
} from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useAnchor } from '@wordpress/rich-text';
import { Autocomplete } from '@wordpress/ui';
import { NewSiteDetail, useCanEditSiteDetails } from './site-details';
import { useBitOptions } from './use-bit-options';
import type { BitOption } from './use-bit-options';
import type { Bit, BlockContext } from './utils';

type OptionGroup = { value: string; items: BitOption[] };

/**
 * A searchable list of the bits, at the caret.
 *
 * @param props
 * @param props.contentRef The editable element.
 * @param props.context    The context of the block that holds the text.
 * @param props.text       The selected text, which can become a site detail.
 * @param props.onPick     Called with the chosen bit, and its value if it is new.
 * @param props.onClose    Called when the list closes without a choice.
 */
export function BitPicker( {
	contentRef,
	context,
	text,
	onPick,
	onClose,
}: {
	contentRef: React.RefObject< HTMLElement >;
	context: BlockContext;
	text: string;
	onPick: ( bit: Bit, value?: string ) => void;
	onClose: () => void;
} ) {
	const anchor = useAnchor( {
		// eslint-disable-next-line react-hooks/refs
		editableContentElement: contentRef.current,
	} );
	const canAdd = useCanEditSiteDetails();
	const [ isAdding, setIsAdding ] = useState( false );
	const options = useBitOptions( context );
	const groups = useMemo( () => {
		const result: OptionGroup[] = [];
		for ( const option of options ) {
			const group = result.find(
				( { value } ) => value === option.group
			);
			if ( group ) {
				group.items.push( option );
			} else {
				result.push( { value: option.group, items: [ option ] } );
			}
		}
		return result;
	}, [ options ] );

	return (
		<WCPopover
			anchor={ anchor }
			className="editor-bits-picker"
			placement="bottom-start"
			offset={ 8 }
			onClose={ onClose }
		>
			{ isAdding ? (
				<NewSiteDetail
					text={ text }
					onAdd={ onPick }
					onCancel={ () => setIsAdding( false ) }
				/>
			) : (
				<>
					<Autocomplete.Root
						items={ groups }
						itemToStringValue={ ( { label, group }: BitOption ) =>
							`${ label } ${ group }`
						}
						inline
						open
						autoHighlight="always"
					>
						<Autocomplete.Input
							// Also when the writer comes back from the form.
							// eslint-disable-next-line jsx-a11y/no-autofocus
							autoFocus
							aria-label={ __( 'Search bits' ) }
							placeholder={ __( 'Search bits' ) }
						/>
						<Autocomplete.Empty>
							{ __( 'No bits found.' ) }
						</Autocomplete.Empty>
						<Autocomplete.List aria-label={ __( 'Bits' ) }>
							<Autocomplete.ListBody className="editor-bits-picker__list">
								<Autocomplete.Collection>
									{ ( group: OptionGroup ) => (
										<Autocomplete.Group
											key={ group.value }
											items={ group.items }
										>
											<Autocomplete.GroupLabel>
												{ group.value }
											</Autocomplete.GroupLabel>
											<Autocomplete.Collection>
												{ ( option: BitOption ) => (
													<Autocomplete.Item
														key={ option.key }
														className="editor-bits-picker__item"
														value={ option }
														onClick={ () =>
															onPick( option.bit )
														}
													>
														<Autocomplete.ItemLabel>
															{ option.label }
														</Autocomplete.ItemLabel>
														{ !! option.preview && (
															<Autocomplete.ItemDescription
																className="editor-bits-picker__preview"
																dir="auto"
															>
																{
																	option.preview
																}
															</Autocomplete.ItemDescription>
														) }
													</Autocomplete.Item>
												) }
											</Autocomplete.Collection>
										</Autocomplete.Group>
									) }
								</Autocomplete.Collection>
							</Autocomplete.ListBody>
						</Autocomplete.List>
					</Autocomplete.Root>
					{ canAdd && (
						<div className="editor-bits-picker__add">
							<WCButton
								size="compact"
								onClick={ () => setIsAdding( true ) }
							>
								{ __( 'New site detail' ) }
							</WCButton>
						</div>
					) }
				</>
			) }
		</WCPopover>
	);
}
