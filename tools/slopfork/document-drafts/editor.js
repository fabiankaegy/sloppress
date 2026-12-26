/**
 * The panel "Document" of the editor: where the post is from, and what has changed in the document since then.
 *
 * It looks for each change in the blocks of the editor. What someone takes over is a change that is not saved, so it can be
 * undone. It has no build, so it uses `createElement()` and not JSX.
 */
( function ( { apiFetch, blocks, components, data, editor, element, i18n, plugins } ) {
	const { Button, CheckboxControl, Modal } = components;
	const { createElement: el, Fragment, useEffect, useRef, useState } = element;
	const { __, _n, sprintf } = i18n;
	const { useSelect, useDispatch } = data;

	const DOMAIN = 'document-drafts';
	const NOTICE = 'document-drafts-changed';
	const DECIDED = 'document_drafts_decided';

	const parse = ( markup ) => ( markup ? blocks.parse( markup ).find( ( { name } ) => name !== 'core/freeform' ) : undefined );

	/** What makes a block the same, no matter how WordPress wrote its HTML or which IDs it has. */
	const getKey = ( block ) =>
		JSON.stringify( [
			block.name,
			Object.entries( block.attributes )
				.filter( ( [ name, value ] ) => ! [ 'url', 'id', 'metadata', 'className', 'align' ].includes( name ) && value !== undefined && value !== '' )
				.map( ( [ name, value ] ) => [ name, typeof value === 'object' && value?.toHTMLString ? value.toHTMLString() : value ] )
				.sort( ( [ a ], [ b ] ) => a.localeCompare( b ) ),
			block.innerBlocks.map( getKey ),
		] ).replace( / class=\\"fn\\"|;(?=\\")|(?<=>)(?:\d+|\*)(?=<\/a><\/sup>)/g, '' );

	const getWords = ( block ) =>
		new Set(
			blocks
				.serialize( block )
				.replace( /<!--.*?-->|<[^>]+>/gs, ' ' )
				.toLowerCase()
				.match( /[\p{L}\p{N}]+/gu ) ?? []
		);

	const flatten = ( list ) => list.flatMap( ( block ) => [ block, ...flatten( block.innerBlocks ) ] );

	/** Returns a list of blocks where others are in the place of one. */
	const replaceIn = ( list, block, others ) =>
		list.includes( block )
			? list.flatMap( ( each ) => ( each === block ? others : [ each ] ) )
			: list.map( ( each ) => {
					const innerBlocks = replaceIn( each.innerBlocks, block, others );
					return innerBlocks.some( ( inner, index ) => inner !== each.innerBlocks[ index ] ) || innerBlocks.length !== each.innerBlocks.length ? { ...each, innerBlocks } : each;
			  } );

	/**
	 * Finds the block of the post that a block of the document became.
	 *
	 * @return The block and whether it is still the same, or undefined when nothing on the page is like it.
	 */
	function findBlock( markup, all ) {
		const wanted = parse( markup );
		if ( ! wanted ) {
			return undefined;
		}
		const key = getKey( wanted );
		const same = all.find( ( block ) => block.name === wanted.name && getKey( block ) === key );
		if ( same ) {
			return { block: same, isSame: true };
		}
		const words = getWords( wanted );
		let best;
		let most = 0.5;
		for ( const block of all ) {
			if ( block.name === wanted.name ) {
				const own = getWords( block );
				const both = [ ...words ].filter( ( word ) => own.has( word ) ).length;
				const share = both / Math.max( 1, words.size, own.size );
				if ( share > most ) {
					most = share;
					best = block;
				}
			}
		}
		return best && { block: best, isSame: false };
	}

	/** Checks if a change is on the page already, for example because somebody or an agent has made it here too. */
	function isThere( { type, before, after }, all, title ) {
		if ( type === 'title' ) {
			return title === decode( after );
		}
		if ( type === 'footnote' ) {
			return false;
		}
		return type === 'gone' ? ! findBlock( before, all ) : !! findBlock( after, all )?.isSame;
	}

	/** Says for each change where it belongs, and whether somebody has changed the same place in WordPress. */
	function placeChanges( changes, all, title ) {
		return changes.map( ( change, index ) => {
			const { type, before } = change;
			if ( type === 'title' ) {
				return { ...change, index, canTake: true, isConflict: title !== decode( before ) };
			}
			if ( type === 'footnote' || type === 'new' ) {
				return { ...change, index, canTake: true, isConflict: false };
			}
			const found = findBlock( before, all );
			return { ...change, index, canTake: !! found, isConflict: !! found && ! found.isSame, own: found && ! found.isSame ? found.block : undefined };
		} );
	}

	function decode( html ) {
		return new window.DOMParser().parseFromString( html, 'text/html' ).body.textContent;
	}

	const LABELS = {
		title: __( 'Title', DOMAIN ),
		changed: __( 'Changed', DOMAIN ),
		new: __( 'New', DOMAIN ),
		gone: __( 'Removed', DOMAIN ),
		footnote: __( 'Footnote', DOMAIN ),
	};

	function Words( { parts } ) {
		const tags = { gone: 'del', new: 'ins', same: 'span' };
		return parts.map( ( { type, text }, index ) => el( Fragment, { key: index }, el( tags[ type ], null, text ), ' ' ) );
	}

	function Change( { change, isTaken, onToggle } ) {
		const { type, difference, isConflict, canTake, own, after, before } = change;
		const hasImage = ! difference.length && /wp:image/.test( after || before );
		return el(
			'li',
			{ className: 'document-drafts-change' },
			canTake
				? el( CheckboxControl, { __nextHasNoMarginBottom: true, label: LABELS[ type ], checked: isTaken, onChange: onToggle } )
				: el( 'strong', null, LABELS[ type ] ),
			el( 'p', null, hasImage ? __( 'A picture', DOMAIN ) : el( Words, { parts: difference } ) ),
			isConflict &&
				el(
					'p',
					{ className: 'document-drafts-change__note' },
					type === 'title' || ! own
						? __( 'Somebody has changed this in WordPress. Taking it over replaces that.', DOMAIN )
						: el( Fragment, null, __( 'Somebody has changed this in WordPress. Taking it over replaces:', DOMAIN ), ' ', el( 'q', null, decode( blocks.serialize( own ).replace( /<!--.*?-->/gs, '' ) ).trim().replace( /\s+/g, ' ' ) ) )
				),
			! canTake && el( 'p', { className: 'document-drafts-change__note' }, __( 'This is not on the page in this form, for example because it is in a component now. Change it there.', DOMAIN ) )
		);
	}

	function ChangesModal( { answer, onClose, onDecided } ) {
		const { all, title, footnotes } = useSelect( ( select ) => {
			const { getEditedPostAttribute } = select( 'core/editor' );
			return { all: select( 'core/block-editor' ).getBlocks(), title: getEditedPostAttribute( 'title' ), footnotes: getEditedPostAttribute( 'meta' )?.footnotes };
		}, [] );
		// Where things are when the dialog opens. It does not change while someone looks at it.
		const [ changes ] = useState( () => placeChanges( answer.changes, flatten( all ), title ) );
		const [ taken, setTaken ] = useState( () => changes.filter( ( { canTake, isConflict } ) => canTake && ! isConflict ).map( ( { index } ) => index ) );
		const { editPost } = useDispatch( 'core/editor' );
		const { createSuccessNotice } = useDispatch( 'core/notices' );

		// All of it is one edit of the post, so one undo takes it back.
		const apply = () => {
			const edits = { meta: { [ DECIDED ]: answer.version } };
			const texts = new Map( ( footnotes ? JSON.parse( footnotes ) : [] ).map( ( note ) => [ note.id, note ] ) );
			let next = all;
			for ( const { index, type, before, after, follows } of changes ) {
				if ( ! taken.includes( index ) ) {
					continue;
				}
				if ( type === 'title' ) {
					edits.title = decode( after );
				} else if ( type === 'footnote' ) {
					const note = answer.footnotes.find( ( { content } ) => content === after );
					texts.set( note.id, note );
				} else if ( type === 'new' ) {
					const previous = follows && findBlock( follows, flatten( next ) );
					const block = parse( after );
					if ( previous ) {
						next = replaceIn( next, previous.block, [ previous.block, block ] );
					} else {
						const end = next.findIndex( ( { name } ) => name === 'core/footnotes' );
						next = next.toSpliced( ! follows ? 0 : end === -1 ? next.length : end, 0, block );
					}
				} else {
					next = replaceIn( next, findBlock( before, flatten( next ) ).block, type === 'gone' ? [] : [ parse( after ) ] );
				}
			}
			// The marks in new blocks need their texts, in the order of the page, and the right numbers.
			answer.footnotes.forEach( ( note ) => texts.has( note.id ) || texts.set( note.id, note ) );
			if ( next !== all && texts.size ) {
				const order = [];
				const markup = blocks.serialize( next ).replace( /(<a href="#([\w-]+)"[^>]*>)[^<]*(<\/a><\/sup>)/g, ( mark, start, id, end ) => {
					if ( ! texts.has( id ) ) {
						return mark;
					}
					if ( ! order.includes( id ) ) {
						order.push( id );
					}
					return `${ start }${ order.indexOf( id ) + 1 }${ end }`;
				} );
				next = blocks.parse( markup );
				if ( order.length && ! next.some( ( { name } ) => name === 'core/footnotes' ) ) {
					next.push( blocks.createBlock( 'core/footnotes' ) );
				}
				edits.meta.footnotes = JSON.stringify( order.map( ( id ) => texts.get( id ) ) );
			} else if ( texts.size ) {
				edits.meta.footnotes = JSON.stringify( [ ...texts.values() ].filter( ( { id } ) => blocks.serialize( all ).includes( id ) ) );
			}
			if ( next !== all ) {
				edits.blocks = next;
				edits.content = ( { blocks: list = [] } ) => blocks.serialize( list );
			}
			editPost( edits );
			onDecided();
			createSuccessNotice(
				taken.length
					? sprintf( /* translators: %d: Number of changes. */ _n( '%d change taken over. Save to keep it.', '%d changes taken over. Save to keep them.', taken.length, DOMAIN ), taken.length )
					: __( 'Nothing was taken over. Save, and you are not asked about these changes again.', DOMAIN ),
				{ type: 'snackbar' }
			);
		};

		return el(
			Modal,
			{ title: __( 'What has changed in the document', DOMAIN ), onRequestClose: onClose, size: 'medium' },
			changes.some( ( { isConflict } ) => isConflict ) && el( 'p', null, __( 'What would replace something that was changed in WordPress is not selected.', DOMAIN ) ),
			el( 'ul', { className: 'document-drafts-changes' }, changes.map( ( change ) => el( Change, { key: change.index, change, isTaken: taken.includes( change.index ), onToggle: ( isOn ) => setTaken( ( list ) => ( isOn ? [ ...list, change.index ] : list.filter( ( index ) => index !== change.index ) ) ) } ) ) ),
			el(
				'div',
				{ className: 'document-drafts-changes__buttons' },
				el( Button, { __next40pxDefaultSize: true, variant: 'tertiary', onClick: onClose }, __( 'Cancel', DOMAIN ) ),
				el( Button, { __next40pxDefaultSize: true, variant: 'primary', onClick: apply }, taken.length ? sprintf( /* translators: %d: Number of changes. */ _n( 'Take over %d change', 'Take over %d changes', taken.length, DOMAIN ), taken.length ) : __( 'Keep the post as it is', DOMAIN ) )
			)
		);
	}

	function withoutThere( answer ) {
		const all = flatten( data.select( 'core/block-editor' ).getBlocks() );
		const title = data.select( 'core/editor' ).getEditedPostAttribute( 'title' );
		return { ...answer, changes: answer.changes.filter( ( change ) => ! isThere( change, all, title ) ) };
	}

	function DocumentPanel() {
		const { postId, decided } = useSelect( ( select ) => ( { postId: select( 'core/editor' ).getCurrentPostId(), decided: select( 'core/editor' ).getEditedPostAttribute( 'meta' )?.[ DECIDED ] } ), [] );
		const [ answer, setAnswer ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ isOpen, setIsOpen ] = useState( false );
		const [ isBusy, setIsBusy ] = useState( false );
		const inputRef = useRef( null );
		const { createWarningNotice, removeNotice } = useDispatch( 'core/notices' );
		const path = `/document-drafts/v1/posts/${ postId }/changes`;

		useEffect( () => {
			apiFetch( { path } ).then( ( next ) => setAnswer( withoutThere( next ) ), ( { message } ) => setError( message ) );
		}, [ path ] );

		// Undo brings the changes back.
		const count = answer && ( ! answer.version || answer.version !== decided ) ? answer.changes.length : 0;
		useEffect( () => {
			if ( count ) {
				createWarningNotice( sprintf( /* translators: %s: Date. */ __( 'The document of this post has changed since %s.', DOMAIN ), answer.date ), {
					id: NOTICE,
					actions: [ { label: __( 'See what changed', DOMAIN ), onClick: () => setIsOpen( true ) } ],
				} );
			} else {
				removeNotice( NOTICE );
			}
		}, [ count, answer, createWarningNotice, removeNotice ] );

		const upload = async ( file ) => {
			const body = new window.FormData();
			body.append( 'document', file );
			setIsBusy( true );
			setError( '' );
			try {
				const next = withoutThere( await apiFetch( { path, method: 'POST', body } ) );
				setAnswer( next );
				setIsOpen( next.changes.length > 0 );
			} catch ( { message } ) {
				setError( message );
			}
			setIsBusy( false );
		};

		let state = '';
		if ( answer ) {
			state = count
				? sprintf( /* translators: 1: Number of changes. 2: Date. */ _n( '%1$d change since %2$s.', '%1$d changes since %2$s.', count, DOMAIN ), count, answer.date )
				: sprintf( /* translators: %s: Date. */ __( 'Nothing has changed since %s.', DOMAIN ), answer.date );
			if ( answer.isFile && ! answer.version ) {
				state = sprintf( /* translators: %s: Date. */ __( 'From a file, on %s.', DOMAIN ), answer.date );
			}
		}
		return el(
			Fragment,
			null,
			el(
				editor.PluginDocumentSettingPanel,
				{ name: 'document', title: __( 'Document', DOMAIN ) },
				el( 'p', null, answer && ( answer.url ? el( 'a', { href: answer.url, target: '_blank', rel: 'noreferrer' }, answer.title ) : answer.title ), answer && el( 'br' ), error || state ),
				count > 0 && el( Button, { __next40pxDefaultSize: true, variant: 'secondary', onClick: () => setIsOpen( true ) }, __( 'See what changed', DOMAIN ) ),
				answer?.isFile &&
					! count &&
					el( Fragment, null, el( Button, { __next40pxDefaultSize: true, variant: 'secondary', isBusy, onClick: () => inputRef.current.click() }, __( 'Upload a newer version', DOMAIN ) ), el( 'input', { ref: inputRef, type: 'file', hidden: true, accept: '.docx,.md,.markdown,.txt', onChange: ( event ) => event.target.files[ 0 ] && upload( event.target.files[ 0 ] ) } ) )
			),
			isOpen && el( ChangesModal, { answer, onClose: () => setIsOpen( false ), onDecided: () => setIsOpen( false ) } )
		);
	}

	plugins.registerPlugin( 'document-drafts', { render: DocumentPanel } );
} )( window.wp );
