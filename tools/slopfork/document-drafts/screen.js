/**
 * The screen Posts → From a document. It has no build, so it uses `createElement()` and not JSX.
 */
( function ( { adminApp, adminAppUi, element, i18n } ) {
	const { AdminPanel, AdminScreen, callFunction, registerBundle, useAdminScreen } = adminApp;
	const { Badge, Button } = adminAppUi;
	const { createElement: el, Fragment, useCallback, useEffect, useRef, useState } = element;
	const { __, _n, sprintf } = i18n;

	const FRAME = 'document-drafts-preview';
	const TYPES = '.docx,.md,.markdown,.txt';
	const DOMAIN = 'document-drafts';

	/** Sends the file. The server does not keep it, so this is for the details and again for the draft. */
	async function sendFile( screen, file, type, create ) {
		const body = new FormData();
		body.append( 'action', 'document_drafts_file' );
		body.append( '_ajax_nonce', screen.nonce );
		body.append( 'type', type );
		body.append( 'document', file );
		if ( create ) {
			body.append( 'create', '1' );
		}
		const response = await fetch( screen.ajaxUrl, { method: 'POST', body } );
		const answer = await response.json().catch( () => null );
		if ( ! answer?.success ) {
			throw new Error( typeof answer?.data === 'string' ? answer.data : __( 'The file could not be read.', DOMAIN ) );
		}
		return answer.data;
	}

	/** Shows the draft in the frame. A file goes there with a form, because it has no address. */
	function showPreview( screen, item ) {
		const url = new URL( screen.previewUrl );
		url.searchParams.set( '_wpnonce', screen.nonce );
		if ( ! item.file ) {
			url.searchParams.set( 'document', item.id );
			window.frames[ FRAME ]?.location.replace( url );
			return;
		}
		const form = document.createElement( 'form' );
		Object.assign( form, { method: 'post', enctype: 'multipart/form-data', action: url, target: FRAME, hidden: true } );
		const input = document.createElement( 'input' );
		Object.assign( input, { type: 'file', name: 'document' } );
		const files = new DataTransfer();
		files.items.add( item.file );
		input.files = files.files;
		form.append( input );
		document.body.append( form );
		form.submit();
		form.remove();
	}

	function DocumentRow( { item, isOpen, isPicked, canPick, onOpen, onPick } ) {
		const facts = [ item.folder, item.updated ].filter( Boolean ).join( ' · ' );
		return el(
			'li',
			{ className: `document-drafts__row${ isOpen ? ' is-open' : '' }` },
			canPick &&
				el( 'input', {
					type: 'checkbox',
					checked: isPicked,
					onChange: onPick,
					'aria-label': sprintf( /* translators: %s: Title of a document. */ __( 'Select “%s”', DOMAIN ), item.title ),
				} ),
			el(
				'button',
				{ type: 'button', className: 'document-drafts__open', 'aria-current': isOpen || undefined, onClick: onOpen },
				el( 'span', { className: 'document-drafts__title' }, item.title ),
				el( 'span', { className: 'document-drafts__facts' }, facts )
			),
			item.hasPost ? el( Badge, null, item.hasNews ? __( 'Has changed', DOMAIN ) : __( 'Has a draft', DOMAIN ) ) : item.status && el( Badge, null, item.status )
		);
	}

	/** What someone should know before there is a draft. */
	function Details( { details, hasNews } ) {
		const { notes, fields, comments, hasPost, editUrl } = details;
		if ( ! notes.length && ! fields.length && ! hasPost ) {
			return null;
		}
		return el(
			'div',
			{ className: 'document-drafts__details' },
			hasPost &&
				el(
					'p',
					null,
					hasNews ? __( 'This document has a draft already, and has changed since then.', DOMAIN ) : __( 'This document has a draft already.', DOMAIN ),
					' ',
					editUrl && el( 'a', { href: editUrl }, hasNews ? __( 'See what changed', DOMAIN ) : __( 'Open it', DOMAIN ) )
				),
			notes.length > 0 && el( 'ul', null, notes.map( ( note ) => el( 'li', { key: note }, note ) ) ),
			comments.length > 0 &&
				el(
					'details',
					null,
					el( 'summary', null, __( 'Read the comments', DOMAIN ) ),
					el(
						'ul',
						null,
						comments.map( ( comment, index ) =>
							el(
								'li',
								{ key: index },
								comment.quote && el( 'q', null, comment.quote ),
								el( 'span', null, comment.author ? `${ comment.author }: ${ comment.text }` : comment.text )
							)
						)
					)
				),
			fields.length > 0 &&
				el(
					'dl',
					null,
					fields.map( ( { label, value, problem } ) =>
						el( 'div', { key: label }, el( 'dt', null, label ), el( 'dd', null, value, problem && el( 'span', { className: 'document-drafts__problem' }, problem ) ) )
					)
				)
		);
	}

	function DocumentsScreen( { screen } ) {
		const admin = useAdminScreen( screen );
		const [ type, setType ] = useState( screen.postType );
		const [ search, setSearch ] = useState( screen.search );
		const [ upload, setUpload ] = useState( null );
		const [ openId, setOpenId ] = useState( null );
		const [ details, setDetails ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ picked, setPicked ] = useState( [] );
		const [ progress, setProgress ] = useState( null );
		const [ isPanelOpen, setIsPanelOpen ] = useState( false );
		const [ isFrameReady, setIsFrameReady ] = useState( false );
		const inputRef = useRef( null );
		const requestRef = useRef( 0 );

		const documents = upload ? [ upload, ...screen.documents ] : screen.documents;
		const item = documents.find( ( { id } ) => id === openId );

		const open = useCallback(
			async ( next, nextType ) => {
				const request = ++requestRef.current;
				setOpenId( next.id );
				setDetails( null );
				setError( '' );
				// The last one stays until this one is there.
				showPreview( screen, next );
				try {
					const answer = next.file ? await sendFile( screen, next.file, nextType ) : await callFunction( 'document-drafts/read', next.id, nextType );
					if ( request === requestRef.current ) {
						setDetails( answer );
					}
				} catch ( problem ) {
					if ( request === requestRef.current ) {
						setError( problem.message );
					}
				}
			},
			[ screen ]
		);

		// With room for both panels, the newest document is there from the start. Its panel says whether there is room.
		useEffect( () => {
			const [ first ] = screen.documents;
			if ( item ) {
				return;
			}
			if ( first ) {
				open( first, type );
			} else {
				requestRef.current++;
				setOpenId( null );
				setDetails( null );
				setIsFrameReady( false );
			}
			// eslint-disable-next-line react-hooks/exhaustive-deps -- Only for a new list.
		}, [ screen.documents ] );

		const addFile = ( file ) => {
			if ( file ) {
				const next = { id: `file/${ file.name }/${ file.lastModified }`, title: file.name, file, folder: __( 'From this computer', DOMAIN ), updated: '', status: '' };
				setUpload( next );
				setPicked( [] );
				setIsPanelOpen( true );
				open( next, type );
			}
		};

		const create = async () => {
			const chosen = picked.length ? screen.documents.filter( ( { id } ) => picked.includes( id ) ) : [ item ];
			const problems = [];
			let last;
			setProgress( { done: 0, total: chosen.length } );
			for ( const [ index, each ] of chosen.entries() ) {
				try {
					last = each.file ? await sendFile( screen, each.file, type, true ) : await callFunction( 'document-drafts/create', each.id, type );
					if ( last.leftOut.length ) {
						problems.push( `${ each.title }: ${ sprintf( /* translators: %s: Parts of a text. */ __( 'not in the draft: %s', DOMAIN ), last.leftOut.join( ' | ' ) ) }` );
					}
				} catch ( problem ) {
					problems.push( `${ each.title }: ${ problem.message }` );
				}
				setProgress( { done: index + 1, total: chosen.length } );
			}
			setProgress( null );
			if ( chosen.length === 1 && last && ! problems.length ) {
				window.location.assign( last.editUrl );
				return;
			}
			setPicked( [] );
			if ( item && ! picked.length ) {
				// Its details have the link to the draft now.
				await open( item, type );
			}
			setError( problems.join( '\n' ) );
			const count = chosen.length - problems.length;
			if ( count ) {
				admin.showMessage( sprintf( /* translators: %d: Number of drafts. */ _n( '%d draft created.', '%d drafts created.', count, DOMAIN ), count ) );
			}
			adminApp.refreshScreen();
		};

		const count = picked.length || 1;
		const isBusy = !! progress;
		let label = sprintf( /* translators: %d: Number of drafts. */ _n( 'Create draft', 'Create %d drafts', count, DOMAIN ), count );
		if ( ! picked.length && details?.hasPost ) {
			label = __( 'Create another draft', DOMAIN );
		}
		if ( isBusy ) {
			label = progress.total > 1 ? sprintf( /* translators: 1: Number of finished drafts. 2: Number of all. */ __( 'Creating, %1$d of %2$d', DOMAIN ), progress.done, progress.total ) : __( 'Creating…', DOMAIN );
		}

		let hint = '';
		if ( ! screen.canRead ) {
			hint = __( 'You can not read the documents that this site is connected to. You can upload a file.', DOMAIN );
		} else if ( screen.mustChoose ) {
			hint = __( 'Several services with documents are connected. Somebody has to choose one for “Drafts from documents”.', DOMAIN );
		} else if ( ! screen.service ) {
			hint = __( 'No service with documents is connected. You can upload a Word or Markdown file.', DOMAIN );
		} else if ( screen.error ) {
			hint = screen.error;
		} else if ( ! screen.documents.length ) {
			hint = screen.search ? __( 'No document has these words.', DOMAIN ) : __( 'There are no documents yet. Share a folder with the connection.', DOMAIN );
		}

		const input = el( 'input', {
			ref: inputRef,
			type: 'file',
			accept: TYPES,
			hidden: true,
			onChange: ( event ) => {
				addFile( event.target.files[ 0 ] );
				event.target.value = '';
			},
		} );

		return el(
			AdminScreen,
			{
				admin,
				width: 'list',
				actions: [ { id: 'open-panel', label: __( 'Preview', DOMAIN ), opensPanel: true, variant: 'secondary', isPrimary: true, disabled: ! item, onClick: () => setIsPanelOpen( true ) } ],
				footer: el( Button, { variant: 'outline', tone: 'neutral', size: 'compact', onClick: () => inputRef.current.click() }, __( 'Upload a file', DOMAIN ) ),
				panels: el(
					AdminPanel,
					{
						title: item ? details?.title ?? item.title : __( 'Draft', DOMAIN ),
						isOpen: isPanelOpen,
						isEmpty: ! item,
						onClose: () => setIsPanelOpen( false ),
						actions: details?.url && el( 'a', { className: 'document-drafts__source', href: details.url, target: '_blank', rel: 'noreferrer' }, __( 'Open the document', DOMAIN ) ),
						footer: el(
							Fragment,
							null,
							el(
								'label',
								{ className: 'document-drafts__type' },
								__( 'Create a', DOMAIN ),
								' ',
								el(
									'select',
									{
										value: type,
										onChange: ( event ) => {
											setType( event.target.value );
											if ( item ) {
												open( item, event.target.value );
											}
										},
									},
									Object.entries( screen.postTypes ).map( ( [ value, name ] ) => el( 'option', { key: value, value }, name ) )
								)
							),
							el( Button, { size: 'compact', disabled: isBusy || ( ! picked.length && ! details ), loading: isBusy, onClick: create }, label )
						),
					},
					error && el( 'p', { className: 'document-drafts__error', role: 'alert' }, error ),
					item && details && el( Details, { details, hasNews: item.hasNews } ),
					! item && el( 'p', { className: 'document-drafts__hint' }, __( 'Choose a document to see how it will look on this site.', DOMAIN ) ),
					el( 'iframe', {
						name: FRAME,
						title: __( 'Preview of the draft', DOMAIN ),
						className: `document-drafts__frame${ item && isFrameReady && ( details || ! error ) ? ' is-ready' : '' }`,
						sandbox: 'allow-same-origin',
						onLoad: () => setIsFrameReady( true ),
					} )
				),
			},
			input,
			el(
				'div',
				{
					className: 'document-drafts__list',
					onDragOver: ( event ) => event.preventDefault(),
					onDrop: ( event ) => {
						event.preventDefault();
						addFile( event.dataTransfer.files[ 0 ] );
					},
				},
				screen.service &&
					screen.canRead &&
					el(
						'form',
						{
							role: 'search',
							onSubmit: ( event ) => {
								event.preventDefault();
								admin.navigate( `edit.php?${ new URLSearchParams( { page: 'document-drafts', type, ...( search && { s: search } ) } ) }` );
							},
						},
						el( 'input', {
							type: 'search',
							value: search,
							placeholder: sprintf( /* translators: %s: Name of a service. */ __( 'Search in %s', DOMAIN ), screen.service ),
							'aria-label': sprintf( /* translators: %s: Name of a service. */ __( 'Search in %s', DOMAIN ), screen.service ),
							onChange: ( event ) => setSearch( event.target.value ),
						} )
					),
				documents.length > 0 &&
					el(
						'ul',
						null,
						documents.map( ( each ) =>
							el( DocumentRow, {
								key: each.id,
								item: each,
								isOpen: each.id === openId,
								canPick: ! upload,
								isPicked: picked.includes( each.id ),
								onOpen: () => {
									setIsPanelOpen( true );
									if ( each.id !== openId ) {
										open( each, type );
									}
								},
								onPick: () => setPicked( ( all ) => ( all.includes( each.id ) ? all.filter( ( id ) => id !== each.id ) : [ ...all, each.id ] ) ),
							} )
						)
					),
				hint &&
					el(
						'p',
						{ className: 'document-drafts__hint' },
						hint,
						! screen.service && screen.connectUrl && el( Fragment, null, ' ', el( 'a', { href: screen.connectUrl }, screen.mustChoose ? __( 'Choose a service', DOMAIN ) : __( 'Connect a service', DOMAIN ) ) )
					)
			)
		);
	}

	registerBundle( 'page-document-drafts', DocumentsScreen );
} )( window.wp );
