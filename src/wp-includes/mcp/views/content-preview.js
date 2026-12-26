/**
 * The view of `core/content-preview`: the page as visitors would see it, what changed, and what to do with it.
 */
( function () {
	const texts = window.wpView.data;
	const icons = {
		previous: 'M14.6 7 13.4 6l-6 6 6 6 1.2-1-5-5z',
		next: 'm9.4 7 1.2-1 6 6-6 6-1.2-1 5-5z',
		close: 'M12 13.1 17.9 19l1.1-1.1-5.9-5.9L19 6.1 17.9 5 12 10.9 6.1 5 5 6.1l5.9 5.9L5 17.9 6.1 19z',
	};

	// Runs in the page of the preview, which has no other scripts and can not reach anything.
	const pageScript = function () {
		const send = ( data ) => window.parent.postMessage( Object.assign( { preview: true }, data ), '*' );
		const find = ( at ) => document.querySelector( `[data-wp-block-at="${ CSS.escape( at ) }"]` );
		let selected;
		document.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			const block = event.target.closest( '[data-wp-block-at]' );
			send( { select: block && block !== selected ? block.dataset.wpBlockAt : null } );
		}, true );
		document.addEventListener( 'submit', ( event ) => event.preventDefault(), true );
		window.addEventListener( 'message', function ( event ) {
			if ( event.source !== window.parent || ! event.data || ! event.data.preview ) {
				return;
			}
			const block = event.data.select ? find( event.data.select ) : null;
			if ( selected ) {
				delete selected.dataset.wpSelected;
			}
			selected = block;
			if ( block ) {
				block.dataset.wpSelected = '';
				if ( event.data.scroll ) {
					block.scrollIntoView( { block: 'center', behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
				}
			}
		} );
		send( { ready: true } );
	};
	const pageStyle = `
		html { scroll-behavior: auto !important; }
		a, button, input, select, textarea, summary { cursor: default !important; }
		[data-wp-block-at]:hover:not(:has([data-wp-block-at]:hover)) { outline: 2px solid #3858e966; outline-offset: 4px; }
		[data-wp-change] { box-shadow: -8px 0 0 -4px #fff, -12px 0 0 -4px #b26200 !important; }
		[data-wp-change="new"] { box-shadow: -8px 0 0 -4px #fff, -12px 0 0 -4px #008a20 !important; }
		[data-wp-block-at][data-wp-selected] { outline: 2px solid #3858e9 !important; outline-offset: 4px; }
	`;

	function el( tag, props, ...children ) {
		const element = Object.assign( document.createElement( tag ), props );
		element.append( ...children.filter( Boolean ) );
		return element;
	}

	function iconButton( icon, label, onclick ) {
		const button = el( 'button', { className: 'button is-quiet icon-button', type: 'button', onclick } );
		button.setAttribute( 'aria-label', label );
		button.title = label;
		button.innerHTML = `<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true"><path d="${ icons[ icon ] }"/></svg>`;
		return button;
	}

	const format = ( text, ...values ) => values.reduce( ( all, value, index ) => all.replace( `%${ index + 1 }$s`, value ).replace( '%s', value ), text );

	const title = el( 'h1' );
	const status = el( 'span', { className: 'status' } );
	const size = el( 'div', { className: 'size' } );
	size.setAttribute( 'role', 'group' );
	const frame = el( 'iframe', { title: texts.preview } );
	frame.setAttribute( 'sandbox', 'allow-scripts' );
	const message = el( 'p', { className: 'message' }, texts.loading );
	message.setAttribute( 'role', 'status' );
	const stage = el( 'div', { className: 'stage' }, frame, message );
	const changes = el( 'div', { className: 'changes', hidden: true } );
	const notice = el( 'p', { className: 'notice', hidden: true } );
	notice.setAttribute( 'role', 'status' );
	const about = el( 'div', { className: 'about', hidden: true } );
	const request = el( 'textarea', { rows: 1, placeholder: texts.ask } );
	request.setAttribute( 'aria-label', texts.ask );
	const sendButton = el( 'button', { className: 'button', type: 'button', disabled: true, onclick: ask }, texts.send );
	// Many apps do not allow forms in a view.
	const form = el( 'div', { className: 'form' }, about, el( 'div', { className: 'request' }, request, sendButton ) );
	const actions = el( 'div', { className: 'actions' } );
	document.body.append( el( 'main', {}, el( 'header', {}, title, status, size ), changes, stage, notice, form, actions ) );

	let page;
	let input;
	// A desktop would be too small to read there.
	let isPhone = document.documentElement.clientWidth <= 480;
	let selected = null;
	let current = -1;

	function fit() {
		const width = isPhone ? 390 : Math.max( 1280, stage.clientWidth );
		const scale = Math.min( 1, stage.clientWidth / width );
		frame.style.width = `${ width }px`;
		frame.style.height = `${ stage.clientHeight / scale }px`;
		frame.style.transform = `scale(${ scale })`;
		frame.style.insetInlineStart = `${ Math.max( 0, ( stage.clientWidth - width * scale ) / 2 ) }px`;
	}
	new ResizeObserver( fit ).observe( stage );

	[ 'desktop', 'phone' ].forEach( function ( name ) {
		const button = el( 'button', { type: 'button' }, texts[ name ] );
		button.setAttribute( 'aria-pressed', String( isPhone === ( name === 'phone' ) ) );
		button.onclick = function () {
			isPhone = name === 'phone';
			[ ...size.children ].forEach( ( other ) => other.setAttribute( 'aria-pressed', String( other === button ) ) );
			fit();
		};
		size.append( button );
	} );

	function select( at, scroll ) {
		selected = at && page.blocks[ at ] ? at : null;
		frame.contentWindow.postMessage( { preview: true, select: selected, scroll }, '*' );
		about.hidden = ! selected;
		const block = selected ? page.blocks[ selected ] : null;
		request.placeholder = block ? format( texts.askAbout, block.name ) : texts.ask;
		request.setAttribute( 'aria-label', request.placeholder );
		if ( block ) {
			about.replaceChildren(
				el( 'strong', {}, block.name ),
				el( 'span', {}, block.text ),
				iconButton( 'close', texts.clear, () => select( null ) )
			);
		}
	}

	function showChange( index ) {
		const list = page.changes;
		current = ( index + list.length ) % list.length;
		const change = list[ current ];
		const before = change.before || ( change.type === 'removed' ? change.text : '' );
		const what = el( 'button', { className: 'what', type: 'button' }, el( 'strong', {}, change.name ), before && el( 'span', {}, format( texts.before, before ) ) );
		what.onclick = function () {
			// The text before the change can be longer than the row.
			what.setAttribute( 'aria-expanded', String( what.getAttribute( 'aria-expanded' ) !== 'true' ) );
			select( change.at, true );
		};
		const hasMore = list.length > 1;
		changes.replaceChildren(
			...[
				el( 'span', { className: `mark is-${ change.type }` }, texts[ change.type ] ),
				what,
				hasMore && el( 'span', { className: 'position' }, format( texts.position, current + 1, list.length ) ),
				hasMore && iconButton( 'previous', texts.previous, () => moveTo( current - 1, texts.previous ) ),
				hasMore && iconButton( 'next', texts.next, () => moveTo( current + 1, texts.next ) ),
			].filter( Boolean )
		);
	}

	function moveTo( index, label ) {
		showChange( index );
		select( page.changes[ current ].at, true );
		changes.querySelector( `[aria-label="${ CSS.escape( label ) }"]` ).focus();
	}

	function say( text, isError ) {
		notice.hidden = ! text;
		notice.textContent = text;
		notice.classList.toggle( 'is-error', !! isError );
	}

	function showActions( result ) {
		const link = result?.viewUrl || page.viewUrl;
		const button = page.action && ! result ? el( 'button', { className: 'button is-primary', type: 'button' }, texts[ page.action ] ) : null;
		if ( button ) {
			button.onclick = function () {
				button.disabled = true;
				say( '' );
				window.wpView.run( 'core/content-approve', { where: input.where, approval: page.approval } ).then( function ( answer ) {
					status.textContent = answer.status;
					showActions( answer );
					actions.lastElementChild.focus();
					window.wpView.tell( `The person approved "${ page.title }" in the preview. Its status is now "${ answer.status }".${ answer.viewUrl ? ` It is at ${ answer.viewUrl }` : '' }` );
				} ).catch( function ( error ) {
					button.disabled = false;
					say( error.message, true );
				} );
			};
		}
		actions.replaceChildren(
			...[
				el( 'button', { className: 'button', type: 'button', onclick: () => window.wpView.open( page.editUrl ).catch( () => say( page.editUrl ) ) }, texts.edit ),
				link ? el( 'button', { className: 'button', type: 'button', onclick: () => window.wpView.open( link ).catch( () => say( link ) ) }, texts.view ) : null,
				button,
			].filter( Boolean )
		);
	}

	request.addEventListener( 'input', function () {
		sendButton.disabled = ! request.value.trim();
		request.style.height = 'auto';
		request.style.height = `${ request.scrollHeight + 2 }px`;
	} );
	request.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Enter' && ! event.shiftKey && ! event.isComposing ) {
			event.preventDefault();
			if ( request.value.trim() ) {
				ask();
			}
		}
	} );
	function ask() {
		const block = selected ? page.blocks[ selected ] : null;
		const what = block ? `about the ${ block.name } “${ block.text.slice( 0, 80 ) }”${ block.ref ? ` (ref ${ block.ref })` : '' } in “${ page.title.slice( 0, 80 ) }”` : `about “${ page.title.slice( 0, 80 ) }”`;
		sendButton.disabled = true;
		// The words of the person come first. The others are from the content, where somebody else can have written them.
		window.wpView.sendMessage( `${ request.value.trim() } (This is ${ what }.)` ).then( function () {
			request.value = '';
			request.style.height = 'auto';
			select( null );
			say( texts.sent );
		} ).catch( function () {
			sendButton.disabled = false;
			say( texts.notSent, true );
		} );
	}

	window.addEventListener( 'message', function ( event ) {
		if ( event.source !== frame.contentWindow || ! event.data?.preview ) {
			return;
		}
		if ( event.data.ready ) {
			message.hidden = true;
			frame.classList.add( 'is-ready' );
		} else {
			select( event.data.select );
		}
	} );

	function fail( error, retry ) {
		message.hidden = false;
		message.replaceChildren( `${ texts.failed } ${ error?.message || '' } `, el( 'button', { className: 'button', type: 'button', onclick: retry }, texts.retry ) );
	}

	function load( result ) {
		message.replaceChildren( texts.loading );
		window.wpView.run( 'core/content-preview-page', {
			where: input.where,
			version: result.version,
			...( result.before ? { before: result.before } : {} ),
		} ).then( function ( answer ) {
			page = answer;
			if ( ! page || ! page.html ) {
				throw new Error();
			}
			page.blocks = page.blocks || {};
			title.textContent = page.title;
			status.textContent = page.status;
			frame.srcdoc = page.html.replace( /<\/head>/i, () => `<style>${ pageStyle }</style></head>` ).replace( /<\/body>(?![\s\S]*<\/body>)/i, () => `<script>( ${ pageScript } )();<\/script></body>` );
			changes.hidden = ! page.changes.length;
			if ( page.changes.length ) {
				showChange( 0 );
			}
			say( page.isCurrent ? '' : texts.old );
			showActions();
		} ).catch( ( error ) => fail( error, () => load( result ) ) );
	}

	window.wpView.onResult( function ( result, value, error ) {
		input = value;
		if ( error || ! result?.version ) {
			fail( error, () => {} );
			return;
		}
		title.textContent = result.title;
		load( result );
	} );
} )();
