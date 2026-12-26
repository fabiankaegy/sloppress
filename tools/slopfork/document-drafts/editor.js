/**
 * What has changed in the document of a post since it was imported: marks at the changed places of the page, and a dialog
 * with all of them.
 *
 * The changes come from the server. Where they belong is found here, in the blocks of the editor. What someone takes over is
 * a change that is not saved, so it can be undone. It has no build, so it uses `createElement()` and not JSX.
 */
( function ( { apiFetch, blocks, components, data, editor, element, i18n, plugins } ) {
	const { Button, CheckboxControl, Modal } = components;
	const { createElement: el, Fragment, useEffect, useMemo, useRef, useState } = element;
	const { __, _n, sprintf } = i18n;
	const { useSelect, useDispatch } = data;

	const DOMAIN = 'document-drafts';
	const NOTICE = 'document-drafts-changed';
	const DECIDED = 'document_drafts_decided';

	const parsed = new Map();
	const parse = ( markup ) => {
		if ( ! parsed.has( markup ) ) {
			parsed.set( markup, markup ? blocks.parse( markup ).find( ( { name } ) => name !== 'core/freeform' ) : undefined );
		}
		return parsed.get( markup );
	};

	/** Remembers what is known about a block. A block that changes is a new object. */
	const remember = ( get ) => {
		const known = new WeakMap();
		return ( block ) => {
			if ( ! known.has( block ) ) {
				known.set( block, get( block ) );
			}
			return known.get( block );
		};
	};

	/** What makes a block the same, no matter how WordPress wrote its HTML or which IDs it has. */
	const getKey = remember( ( block ) =>
		JSON.stringify( [
			block.name,
			Object.entries( block.attributes )
				.filter( ( [ name, value ] ) => ! [ 'url', 'id', 'metadata', 'className', 'align' ].includes( name ) && value !== undefined && value !== '' )
				.map( ( [ name, value ] ) => [ name, typeof value === 'object' && value?.toHTMLString ? value.toHTMLString() : value ] )
				.sort( ( [ a ], [ b ] ) => a.localeCompare( b ) ),
			block.innerBlocks.map( getKey ),
		] ).replace( / class=\\"fn\\"|;(?=\\")|(?<=>)(?:\d+|\*)(?=<\/a><\/sup>)/g, '' ) );

	const getWords = remember( ( block ) =>
		new Set(
			blocks
				.serialize( block )
				.replace( /<!--.*?-->|<[^>]+>/gs, ' ' )
				.toLowerCase()
				.match( /[\p{L}\p{N}]+/gu ) ?? []
		) );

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

	function decode( html ) {
		return new window.DOMParser().parseFromString( html, 'text/html' ).body.textContent;
	}

	const getText = ( block ) => decode( blocks.serialize( block ).replace( /<!--.*?-->/gs, '' ).replace( /<(br|\/(p|li|td|th|tr|h\d))\b/g, ' $&' ) ).trim().replace( /\s+/g, ' ' );

	const readNotes = ( footnotes ) => ( footnotes ? JSON.parse( footnotes ) : [] );

	/**
	 * Says for each change where it belongs, without those that are on the page already, for example because an agent has made
	 * them here too.
	 */
	function placeChanges( { changes, footnotes }, all, title, notes ) {
		return changes.flatMap( ( change, index ) => {
			const { type, before, after, follows } = change;
			const add = ( more ) => [ { ...change, index, ...more } ];
			if ( type === 'title' ) {
				return title === decode( after ) ? [] : add( { canTake: true, own: title === decode( before ) ? undefined : title } );
			}
			if ( type === 'footnote' ) {
				const { id } = footnotes.find( ( { content } ) => content === after );
				const now = readNotes( notes ).find( ( note ) => note.id === id )?.content;
				return ! now || now === after ? [] : add( { canTake: true, noteId: id, own: now === before ? undefined : decode( now ) } );
			}
			if ( type === 'new' ) {
				return findBlock( after, all )?.isSame ? [] : add( { canTake: true, clientId: follows ? findBlock( follows, all )?.block.clientId : undefined } );
			}
			if ( type === 'changed' && findBlock( after, all )?.isSame ) {
				return [];
			}
			const found = findBlock( before, all );
			if ( ! found ) {
				return type === 'gone' ? [] : add( { canTake: false } );
			}
			return add( { canTake: true, clientId: found.block.clientId, own: found.isSame ? undefined : found.block } );
		} );
	}

	/**
	 * Puts changes into the post, as one edit, so that one undo takes them back.
	 *
	 * @param {Object[]} chosen  The changes.
	 * @param {Object}   answer  What the server said.
	 * @param {boolean}  isLast  Whether there is nothing to decide after that.
	 */
	function takeOver( chosen, answer, isLast ) {
		const all = data.select( 'core/block-editor' ).getBlocks();
		const meta = data.select( 'core/editor' ).getEditedPostAttribute( 'meta' ) ?? {};
		const edits = { meta: isLast ? { [ DECIDED ]: answer.version } : {} };
		const texts = new Map( readNotes( meta.footnotes ).map( ( note ) => [ note.id, note ] ) );
		let next = all;
		let hasNewText = false;
		for ( const { type, before, after, follows, noteId } of chosen ) {
			if ( type === 'title' ) {
				edits.title = decode( after );
			} else if ( type === 'footnote' ) {
				texts.set( noteId, { id: noteId, content: after } );
				hasNewText = true;
			} else if ( type === 'new' ) {
				const previous = follows && findBlock( follows, flatten( next ) );
				const block = blocks.cloneBlock( parse( after ) );
				if ( previous ) {
					next = replaceIn( next, previous.block, [ previous.block, block ] );
				} else {
					const end = next.findIndex( ( { name } ) => name === 'core/footnotes' );
					next = next.toSpliced( ! follows ? 0 : end === -1 ? next.length : end, 0, block );
				}
			} else {
				next = replaceIn( next, findBlock( before, flatten( next ) ).block, type === 'gone' ? [] : [ blocks.cloneBlock( parse( after ) ) ] );
			}
		}
		if ( next !== all ) {
			// The marks in new blocks need their texts, in the order of the page, and the right numbers.
			answer.footnotes.forEach( ( note ) => texts.has( note.id ) || texts.set( note.id, note ) );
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
			if ( order.length ) {
				next = blocks.parse( markup );
				if ( ! next.some( ( { name } ) => name === 'core/footnotes' ) ) {
					next.push( blocks.createBlock( 'core/footnotes' ) );
				}
			}
			if ( order.length || meta.footnotes ) {
				edits.meta.footnotes = JSON.stringify( order.map( ( id ) => texts.get( id ) ) );
			}
			edits.blocks = next;
			edits.content = ( { blocks: list = [] } ) => blocks.serialize( list );
		} else if ( hasNewText ) {
			edits.meta.footnotes = JSON.stringify( [ ...texts.values() ] );
		}
		data.dispatch( 'core/editor' ).editPost( edits );
	}

	const LABELS = {
		title: __( 'Title changed', DOMAIN ),
		changed: __( 'Changed', DOMAIN ),
		new: __( 'New', DOMAIN ),
		gone: __( 'Removed', DOMAIN ),
		footnote: __( 'Footnote changed', DOMAIN ),
	};

	function Words( { parts } ) {
		const tags = { gone: 'del', new: 'ins', same: 'span' };
		return parts.map( ( { type, text }, index ) => el( Fragment, { key: index }, el( tags[ type ], null, text ), ' ' ) );
	}

	const getRows = ( { attributes: { head, body, foot } } ) => [ ...head, ...body, ...foot ].map( ( { cells } ) => cells.map( ( { content, ...cell } ) => ( { ...cell, text: getText( blocks.createBlock( 'core/paragraph', { content } ) ) } ) ) );

	/** A table stays a table, with marks only in the cells that are different. */
	function TableChange( { before, after } ) {
		const old = before ? getRows( parse( before ) ) : [];
		const now = after ? getRows( parse( after ) ) : [];
		const isSameSize = old.length === now.length;
		const find = ( rows, row, index ) => ( isSameSize ? rows[ index ] : rows.find( ( [ first ] ) => first?.text === row[ 0 ]?.text ) );
		const rows = now.map( ( row, index ) => ( { row, last: find( old, row, index ) } ) );
		old.forEach( ( row, index ) => find( now, row, index ) || rows.splice( index, 0, { row: [], last: row } ) );
		return el(
			'table',
			null,
			el(
				'tbody',
				null,
				rows.map( ( { row, last = [] }, index ) =>
					el(
						'tr',
						{ key: index },
						( row.length ? row : last ).map( ( { tag, colspan, rowspan }, column ) => {
							const was = last[ column ]?.text ?? '';
							const is = row[ column ]?.text ?? '';
							return el( tag, { key: column, colSpan: colspan, rowSpan: rowspan }, was === is ? is : el( Fragment, null, was && el( 'del', null, was ), ' ', is && el( 'ins', null, is ) ) );
						} )
					)
				)
			)
		);
	}

	/** What is different, in the form that it has on the page. */
	function Difference( { change: { before, after, difference, type } } ) {
		const block = type !== 'title' && type !== 'footnote' ? parse( after || before ) : undefined;
		if ( block?.name === 'core/table' ) {
			return el( TableChange, { before, after } );
		}
		return el( 'p', null, block?.name === 'core/image' && ! difference.length ? __( 'A picture', DOMAIN ) : el( Words, { parts: difference } ) );
	}

	/** Both versions, when somebody has changed the same place here. */
	function Versions( { change } ) {
		const { own, type } = change;
		return el(
			'dl',
			{ className: 'document-drafts-versions' },
			el( 'dt', null, __( 'Ours', DOMAIN ) ),
			el( 'dd', null, own.name === 'core/table' ? el( TableChange, { before: blocks.serialize( own ), after: blocks.serialize( own ) } ) : el( 'p', null, typeof own === 'string' ? own : getText( own ) ) ),
			el( 'dt', null, type === 'gone' ? __( 'Removed in the document', DOMAIN ) : __( 'The document', DOMAIN ) ),
			el( 'dd', null, el( Difference, { change } ) )
		);
	}

	function PageMark( { change, onUse, onKeep } ) {
		const { type, clientId, own } = change;
		const label = own ? __( 'Changed in the document and here', DOMAIN ) : { ...LABELS, new: __( 'New after this', DOMAIN ), changed: __( 'Changed in the document', DOMAIN ), gone: __( 'Removed in the document', DOMAIN ) }[ type ];
		return el(
			editor.PluginCanvasMark,
			{ clientId, label, intent: own ? 'medium' : 'informational' },
			el(
				'div',
				{ className: 'document-drafts-change is-in-page' },
				el( 'strong', null, label ),
				own ? el( Versions, { change } ) : el( Difference, { change } ),
				el(
					'div',
					{ className: 'document-drafts-change__buttons' },
					el( Button, { __next40pxDefaultSize: true, variant: 'secondary', onClick: onKeep }, __( 'Keep ours', DOMAIN ) ),
					el( Button, { __next40pxDefaultSize: true, variant: own ? 'secondary' : 'primary', onClick: onUse }, __( 'Use the document', DOMAIN ) )
				)
			)
		);
	}

	function ChangesModal( { changes, onClose, onDone } ) {
		// By default, everything but what would replace something that was changed here.
		const [ taken, setTaken ] = useState( () => changes.filter( ( { canTake, own } ) => canTake && ! own ).map( ( { index } ) => index ) );
		const toggle = ( { index }, isOn ) => setTaken( ( list ) => ( isOn ? [ ...list, index ] : list.filter( ( each ) => each !== index ) ) );
		const groups = [
			[ '', changes.filter( ( { canTake, own } ) => canTake && ! own ) ],
			[ __( 'Also changed here by your team', DOMAIN ), changes.filter( ( { own } ) => own ) ],
			[ __( 'Change these yourself', DOMAIN ), changes.filter( ( { canTake } ) => ! canTake ) ],
		];
		const renderChange = ( change ) => {
			const { index, type, own, canTake } = change;
			const isTaken = taken.includes( index );
			if ( ! canTake ) {
				return el( Difference, { change } );
			}
			if ( ! own ) {
				return el( Fragment, null, el( CheckboxControl, { __nextHasNoMarginBottom: true, label: LABELS[ type ], checked: isTaken, onChange: ( isOn ) => toggle( change, isOn ) } ), el( Difference, { change } ) );
			}
			return el(
				'fieldset',
				null,
				el( 'legend', { className: 'screen-reader-text' }, LABELS[ type ] ),
				el( Versions, { change } ),
				el(
					'div',
					{ className: 'document-drafts-change__buttons' },
					[ false, true ].map( ( isOn ) =>
						el( 'label', { key: String( isOn ) }, el( 'input', { type: 'radio', name: `document-drafts-${ index }`, checked: isTaken === isOn, onChange: () => toggle( change, isOn ) } ), isOn ? __( 'Use the document', DOMAIN ) : __( 'Keep ours', DOMAIN ) )
					)
				)
			);
		};
		return el(
			Modal,
			{ title: __( 'What has changed in the document', DOMAIN ), onRequestClose: onClose, size: 'large', className: 'document-drafts-modal' },
			groups.map(
				( [ title, list ] ) =>
					list.length > 0 &&
					el(
						'section',
						{ key: title },
						title && el( 'h2', null, title ),
						title && ! list[ 0 ].canTake && el( 'p', null, __( 'These texts are not on the page in this form, for example because they are in a component now.', DOMAIN ) ),
						el( 'ul', null, list.map( ( change ) => el( 'li', { key: change.index, className: 'document-drafts-change' }, renderChange( change ) ) ) )
					)
			),
			el(
				'div',
				{ className: 'document-drafts-modal__buttons' },
				el( Button, { __next40pxDefaultSize: true, variant: 'tertiary', onClick: onClose }, __( 'Cancel', DOMAIN ) ),
				el( Button, { __next40pxDefaultSize: true, variant: 'primary', onClick: () => onDone( changes.filter( ( { index } ) => taken.includes( index ) ) ) }, taken.length ? sprintf( /* translators: %d: Number of changes. */ _n( 'Take over %d change', 'Take over %d changes', taken.length, DOMAIN ), taken.length ) : __( 'Keep the post as it is', DOMAIN ) )
			)
		);
	}

	function DocumentPanel() {
		const { postId, decided, title, footnotes, page } = useSelect( ( select ) => {
			const { getCurrentPostId, getEditedPostAttribute } = select( 'core/editor' );
			const meta = getEditedPostAttribute( 'meta' );
			return { postId: getCurrentPostId(), decided: meta?.[ DECIDED ], title: getEditedPostAttribute( 'title' ), footnotes: meta?.footnotes, page: select( 'core/block-editor' ).getBlocks() };
		}, [] );
		const [ answer, setAnswer ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ isOpen, setIsOpen ] = useState( false );
		const [ isBusy, setIsBusy ] = useState( false );
		const [ kept, setKept ] = useState( [] );
		const inputRef = useRef( null );
		const { createWarningNotice, createSuccessNotice, removeNotice } = useDispatch( 'core/notices' );
		const path = `/document-drafts/v1/posts/${ postId }/changes`;

		useEffect( () => {
			apiFetch( { path } ).then( setAnswer, ( { message } ) => setError( message ) );
		}, [ path ] );

		// It follows the page, so undo brings a change back.
		const changes = useMemo( () => {
			if ( ! answer?.version || answer.version === decided ) {
				return [];
			}
			return placeChanges( answer, flatten( page ), title, footnotes ).filter( ( { index } ) => ! kept.includes( index ) );
		}, [ answer, decided, page, title, footnotes, kept ] );
		const count = changes.length;

		useEffect( () => {
			if ( count ) {
				createWarningNotice( sprintf( /* translators: 1: Number of changes. 2: Date. */ _n( '%1$d change in the document since %2$s. It is marked on the page.', '%1$d changes in the document since %2$s. They are marked on the page.', count, DOMAIN ), count, answer.date ), {
					id: NOTICE,
					actions: [ { label: __( 'See all changes', DOMAIN ), onClick: () => setIsOpen( true ) } ],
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
				setKept( [] );
				setAnswer( await apiFetch( { path, method: 'POST', body } ) );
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
				count > 0 && el( Button, { __next40pxDefaultSize: true, variant: 'secondary', onClick: () => setIsOpen( true ) }, __( 'See all changes', DOMAIN ) ),
				answer?.isFile &&
					! count &&
					el( Fragment, null, el( Button, { __next40pxDefaultSize: true, variant: 'secondary', isBusy, onClick: () => inputRef.current.click() }, __( 'Upload a newer version', DOMAIN ) ), el( 'input', { ref: inputRef, type: 'file', hidden: true, accept: '.docx,.md,.markdown,.txt', onChange: ( event ) => event.target.files[ 0 ] && upload( event.target.files[ 0 ] ) } ) )
			),
			changes
				.filter( ( { type, clientId } ) => type === 'title' || clientId )
				.map( ( change ) =>
					el( PageMark, {
						key: change.index,
						change,
						onUse: () => takeOver( [ change ], answer, count === 1 ),
						onKeep: () => {
							setKept( ( list ) => [ ...list, change.index ] );
							if ( count === 1 ) {
								takeOver( [], answer, true );
							}
						},
					} )
				),
			isOpen &&
				count > 0 &&
				el( ChangesModal, {
					changes,
					onClose: () => setIsOpen( false ),
					onDone: ( chosen ) => {
						setIsOpen( false );
						takeOver( chosen, answer, true );
						createSuccessNotice(
							chosen.length
								? sprintf( /* translators: %d: Number of changes. */ _n( '%d change taken over. Save to keep it.', '%d changes taken over. Save to keep them.', chosen.length, DOMAIN ), chosen.length )
								: __( 'Nothing was taken over. Save, and you are not asked about these changes again.', DOMAIN ),
							{ type: 'snackbar' }
						);
					},
				} )
		);
	}

	plugins.registerPlugin( 'document-drafts', { render: DocumentPanel } );
} )( window.wp );
