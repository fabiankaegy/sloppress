/**
 * What a block has saved, but its code does not know anymore, for example because an attribute has
 * another name now. It stays in the post, and people see the texts in it.
 */

import { useRef } from 'react';
import { InspectorControls } from '@wordpress/block-editor';
import { Button, Notice, PanelBody } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useDispatch } from '@wordpress/data';
import { __unstableStripHTML as stripHTML, focus } from '@wordpress/dom';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

/** The attribute that holds these values in the editor. Posts have them as normal attributes. */
export const UNKNOWN = '__unknown';

export const withUnknown = ( attributes ) => ( { ...attributes, [ UNKNOWN ]: { type: 'object', source: 'unknown' } } );

/** Is not true for what only code reads, such as `large`, `#fff`, a URL, or a date. */
const isText = ( text ) => ( /\s/.test( text ) ? /\p{L}/u : /^\p{Lu}\p{L}*[.,!?…]*$|^[^\0-\x7f]/u ).test( text );

/** Returns the texts in a value, also those of the items of a list. */
export function getTexts( value ) {
	if ( typeof value === 'string' ) {
		const text = stripHTML( value ).trim();
		return isText( text ) ? [ text ] : [];
	}
	return value && typeof value === 'object' ? Object.values( value ).flatMap( getTexts ) : [];
}

export function UnknownTexts( { unknown, setAttributes } ) {
	const texts = getTexts( unknown );
	return texts.length > 0 && <UnknownTextsNotice texts={ texts } unknown={ unknown } setAttributes={ setAttributes } />;
}

function UnknownTextsNotice( { texts, unknown, setAttributes } ) {
	const root = useRef( null );
	const { createSuccessNotice } = useDispatch( noticesStore );
	const announce = ( message ) => createSuccessNotice( message, { type: 'snackbar' } );
	const copy = useCopyToClipboard( texts.join( '\n\n' ), () => announce( __( 'Copied to the clipboard.' ) ) );
	const remove = () => {
		// The notice goes away, and the focus must not go with it.
		focus.tabbable.findNext( focus.tabbable.find( root.current ).at( -1 ) )?.focus();
		// What has no text stays, because nobody saw it here.
		const rest = Object.entries( unknown ).filter( ( [ , value ] ) => ! getTexts( value ).length );
		setAttributes( { [ UNKNOWN ]: rest.length ? Object.fromEntries( rest ) : undefined } );
		announce( _n( 'Deleted the text.', 'Deleted the texts.', texts.length ) );
	};
	return (
		<InspectorControls group="content">
			<PanelBody name="notices" ref={ root }>
				<Notice status="warning" isDismissible={ false }>
					{ /* translators: %d: Number of texts. */ }
					<strong>{ sprintf( _n( '%d text has no place anymore', '%d texts have no place anymore', texts.length ), texts.length ) }</strong>
					<p>{ _n( 'This block has changed, so it does not show this text. It stays saved until you delete it.', 'This block has changed, so it does not show these texts. They stay saved until you delete them.', texts.length ) }</p>
					{ texts.map( ( text, index ) => (
						<blockquote key={ index } style={ { margin: '8px 0', maxHeight: 160, overflow: 'auto', overflowWrap: 'anywhere', whiteSpace: 'pre-line' } }>
							{ text }
						</blockquote>
					) ) }
					<Button ref={ copy } variant="secondary" size="compact">
						{ _n( 'Copy text', 'Copy texts', texts.length ) }
					</Button>{ ' ' }
					<Button onClick={ remove } variant="tertiary" size="compact">
						{ __( 'Delete' ) }
					</Button>
				</Notice>
			</PanelBody>
		</InspectorControls>
	);
}
