import {
	RichTextToolbarButton,
	privateApis as blockEditorPrivateApis,
} from '@wordpress/block-editor';
import { useEffect, useRef, useState } from '@wordpress/element';
import { useRegistry } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { shortcode as icon } from '@wordpress/icons';
import {
	getTextContent,
	insert,
	insertObject,
	remove,
	slice,
} from '@wordpress/rich-text';
import type { RichTextValue } from '@wordpress/rich-text';
import { BitPicker } from './picker';
import { BitSettings } from './settings';
import { escapeText, getPlainText } from './html';
import { selectBitContent, selectFallback } from './select-value';
import { BIT_FORMAT_NAME, getBitAttributes } from './utils';
import type { Bit, BlockContext } from './utils';
import { unlock } from '../../lock-unlock';

const { selectObjectContentKey, usesContextKey } = unlock(
	blockEditorPrivateApis
);

type EditProps = {
	isObjectActive: boolean;
	value: RichTextValue;
	onChange: ( value: RichTextValue ) => void;
	onFocus: () => void;
	contentRef: React.RefObject< HTMLElement >;
	context: BlockContext;
};

function Edit( {
	isObjectActive,
	value,
	onChange,
	onFocus,
	contentRef,
	context,
}: EditProps ) {
	const registry = useRegistry();
	const [ isPicking, setIsPicking ] = useState( false );
	const start = value.start ?? 0;
	// The position of the bit whose settings the writer closed.
	const [ dismissed, setDismissed ] = useState< number >();
	const settingsRef = useRef< HTMLDivElement >( null );
	const hasSettings = isObjectActive && ! isPicking && dismissed !== start;

	if ( dismissed !== undefined && ! isObjectActive ) {
		setDismissed( undefined );
	}

	// The caret stays in the text when the settings open. Without this, Escape
	// would leave the canvas.
	useEffect( () => {
		const element = contentRef.current;
		if ( ! hasSettings || ! element ) {
			return;
		}
		function onKeyDown( event: KeyboardEvent ) {
			const target = event.target as Node;
			if (
				event.key === 'Escape' &&
				( element!.contains( target ) || target.contains( element ) )
			) {
				event.preventDefault();
				setDismissed( start );
			}
		}
		const { ownerDocument } = element;
		ownerDocument.addEventListener( 'keydown', onKeyDown, true );
		return () =>
			ownerDocument.removeEventListener( 'keydown', onKeyDown, true );
	}, [ contentRef, hasSettings, start ] );

	function toObject( bit: Bit, text?: string ) {
		return {
			type: BIT_FORMAT_NAME,
			attributes: getBitAttributes( bit ),
			innerHTML: escapeText(
				text ?? selectFallback( registry.select, bit, context )
			),
		};
	}

	/**
	 * Replaces the selected bit. It stays selected.
	 *
	 * @param bit  The new bit.
	 * @param text Its value, when the editor does not know it yet.
	 */
	function onReplace( bit: Bit, text?: string ) {
		const replacements = value.replacements.slice();
		replacements[ start ] = toObject( bit, text );
		onChange( { ...value, replacements } );
	}

	function onPick( bit: Bit, text?: string ) {
		setIsPicking( false );
		if ( isObjectActive ) {
			onReplace( bit, text );
		} else {
			onChange( insertObject( value, toObject( bit, text ) ) );
		}
		onFocus();
	}

	function onConvert() {
		const object = value.replacements[ start ];
		const html =
			selectBitContent( registry.select, object, context ) ??
			object.innerHTML ??
			'';
		onChange( insert( value, getPlainText( html ) ) );
		onFocus();
	}

	return (
		<>
			<RichTextToolbarButton
				name="bit"
				icon={ icon }
				title={ __( 'Bit' ) }
				isActive={ isObjectActive }
				onClick={ () => {
					if ( ! isObjectActive ) {
						setIsPicking( true );
						return;
					}
					// The keyboard has no other way into the settings.
					setDismissed( undefined );
					settingsRef.current
						?.querySelector< HTMLElement >( 'button, input' )
						?.focus();
				} }
			/>
			{ isPicking && (
				<BitPicker
					contentRef={ contentRef }
					context={ context }
					text={
						isObjectActive ? '' : getTextContent( slice( value ) )
					}
					onPick={ onPick }
					onClose={ () => {
						setIsPicking( false );
						onFocus();
					} }
				/>
			) }
			{ hasSettings && (
				<BitSettings
					ref={ settingsRef }
					object={ value.replacements[ start ] }
					contentRef={ contentRef }
					context={ context }
					onChange={ onReplace }
					onPickAnother={ () => setIsPicking( true ) }
					onConvert={ onConvert }
					onRemove={ () => {
						onChange( remove( value, start, start + 1 ) );
						onFocus();
					} }
					onClose={ () => {
						setDismissed( start );
						onFocus();
					} }
				/>
			) }
		</>
	);
}

/**
 * A live value inside a sentence. It shows the current value, and saves a
 * readable text for when there is none.
 */
export const bitFormat = {
	title: __( 'Bit' ),
	tagName: 'data',
	className: 'wp-bit',
	contentEditable: false,
	edit: Edit,
	[ usesContextKey ]: [
		'postId',
		'postType',
		'termId',
		'taxonomy',
		'queryId',
	],
	[ selectObjectContentKey ]: selectBitContent,
};
