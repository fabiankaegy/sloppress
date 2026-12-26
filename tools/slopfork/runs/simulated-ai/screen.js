/**
 * The screen of simulated-ai.php. Plain JavaScript, so that it needs no build.
 */
( ( { adminApp, components, element, runs } ) => {
	const { AdminPanel, AdminScreen, registerBundle, replaceAddress, useAdminScreen } = adminApp;
	const { Button, SelectControl, Spinner, TextareaControl } = components;
	const { createElement: el, useEffect, useRef, useState } = element;

	const STATES = {
		queued: 'Waits for its turn',
		running: 'In progress',
		waiting: 'Needs an answer',
		completed: 'Done',
		failed: 'Failed',
		canceled: 'Stopped',
	};
	const isOver = ( run ) => [ 'completed', 'failed', 'canceled' ].includes( run?.state );

	/**
	 * Follows a run. Everything comes from its log, so this is the same for a new run, after a reload and in another tab.
	 *
	 * @param {string}   id       ID of the run.
	 * @param {Function} onChange Gets the run when its state changes.
	 */
	function useAnswer( id, onChange ) {
		const [ answer, setAnswer ] = useState( { text: '', thought: '' } );
		const [ error, setError ] = useState( null );
		const changed = useRef( onChange );
		changed.current = onChange;

		useEffect( () => {
			setAnswer( { text: '', thought: '' } );
			setError( null );
			if ( ! id ) {
				return;
			}
			const controller = new AbortController();
			runs.watchRun( id, {
				signal: controller.signal,
				onEvent( { type, data } ) {
					if ( controller.signal.aborted ) {
						return;
					}
					if ( type === 'restart' ) {
						setAnswer( ( { changes } ) => ( { text: '', thought: '', changes } ) );
					} else if ( type === 'change' ) {
						setAnswer( ( current ) => ( { ...current, changes: [ ...( current.changes ?? [] ), data ] } ) );
					} else if ( type === 'progress' ) {
						setAnswer( ( current ) => ( { ...current, progress: data } ) );
					} else if ( type === 'text' ) {
						setAnswer( ( current ) => ( { ...current, text: current.text + data.text, thought: current.thought + ( data.thought ?? '' ) } ) );
					}
				},
				onChange: ( run ) => ! controller.signal.aborted && changed.current( run ),
				onConnection: ( problem ) => setError( problem && 'The site can not be reached. Trying again…' ),
			} ).catch( ( problem ) => setError( problem.message || 'This answer is not there anymore.' ) );
			return () => controller.abort();
		}, [ id ] );

		return { ...answer, error };
	}

	/**
	 * Lets text appear evenly, although it arrives in pieces.
	 *
	 * @param {string}  text      The text.
	 * @param {boolean} isWriting Whether more comes. A text that is complete shows at once.
	 */
	function useSmoothText( text, isWriting ) {
		const [ length, setLength ] = useState( 0 );
		// What is there when the answer opens is not new.
		const isBehind = isWriting && length < text.length && text.length - length < 400;
		useEffect( () => {
			if ( ! isBehind ) {
				setLength( text.length );
				return;
			}
			const frame = window.requestAnimationFrame( () => setLength( length + Math.ceil( ( text.length - length ) / 24 ) ) );
			return () => window.cancelAnimationFrame( frame );
		}, [ text, length, isBehind ] );
		return isBehind ? text.slice( 0, length ) : text;
	}

	/** A question with choices, an own answer, and a no with a reason. Each run has at most one at a time here. */
	function Question( { run, name, question, onChange } ) {
		const [ text, setText ] = useState( '' );
		const [ error, setError ] = useState( null );
		const answer = ( data ) => runs.answerRun( run.id, name, data ).then( onChange, ( problem ) => setError( problem.message ) );
		const accept = ( content ) => answer( { action: 'accept', content } );
		if ( question.schema?.type === 'boolean' ) {
			return el( 'div', { className: 'long-answers__question' }, el( 'strong', null, question.message ), el( 'div', null, el( Button, { variant: 'primary', onClick: () => answer( true ) }, 'Yes' ), el( Button, { variant: 'tertiary', onClick: () => answer( false ) }, 'No' ) ) );
		}
		if ( question.items ) {
			return el( 'div', { className: 'long-answers__question' }, el( 'strong', null, question.message ), el( 'div', null, el( Button, { variant: 'primary', href: `admin.php?page=request&id=${ run.id }` }, 'Look at them' ) ) );
		}
		const field = question.fields?.answer;
		return el(
			'div',
			{ className: 'long-answers__question' },
			el( 'strong', null, question.message ),
			el(
				'div',
				null,
				...( field?.examples ?? [] ).map( ( choice ) => el( Button, { key: choice, variant: 'secondary', onClick: () => accept( { answer: choice } ) }, choice ) ),
				! field && el( Button, { key: 'yes', variant: 'primary', onClick: () => accept( {} ) }, 'Allow' )
			),
			el( TextareaControl, { label: field ? 'Or something else' : 'What should happen instead?', value: text, onChange: setText, rows: 2, __nextHasNoMarginBottom: true } ),
			el(
				'div',
				null,
				field && el( Button, { variant: 'primary', disabled: ! text.trim(), accessibleWhenDisabled: true, onClick: () => accept( { answer: text } ) }, 'Send' ),
				el( Button, { variant: 'tertiary', onClick: () => answer( { action: 'decline', reason: text } ) }, text.trim() ? 'No, because of this' : 'No' )
			),
			error && el( 'p', { className: 'long-answers__error', role: 'alert' }, error )
		);
	}

	function Answer( { run, onChange } ) {
		const { text, thought, error, changes = [], progress } = useAnswer( run.id, onChange );
		const isWriting = ! isOver( run );
		const shown = useSmoothText( text, isWriting );
		const end = useRef();
		const isAtEnd = useRef( true );

		useEffect( () => {
			// Only for somebody who reads along.
			if ( isWriting && isAtEnd.current ) {
				end.current?.scrollIntoView( { block: 'end' } );
			}
		}, [ shown, isWriting ] );
		useEffect( () => {
			const observer = new window.IntersectionObserver( ( [ entry ] ) => ( isAtEnd.current = entry.isIntersecting ), { rootMargin: '120px' } );
			observer.observe( end.current );
			return () => observer.disconnect();
		}, [] );

		let status = STATES[ run.state ];
		if ( run.state === 'queued' && run.ahead ) {
			status = `Waits for ${ run.ahead } other ${ run.ahead === 1 ? 'answer' : 'answers' }`;
		} else if ( run.state === 'running' ) {
			status = progress ? progress.message + ( progress.total ? ` (${ progress.done + 1 } of ${ progress.total })` : '' ) : text ? 'Writing…' : 'Thinking…';
		}
		const words = text.split( /\s+/ ).filter( Boolean ).length;

		return el(
			'div',
			{ className: 'long-answers__answer' },
			el(
				'div',
				{ className: 'long-answers__status', role: 'status' },
				isWriting && run.state !== 'waiting' && el( Spinner ),
				el( 'strong', null, status ),
				words > 0 && el( 'span', { 'aria-hidden': true }, `${ words } words` ),
				isWriting && el( 'span', { className: 'long-answers__hint' }, 'You can close this tab. It goes on.' )
			),
			( error || run.error ) && el( 'p', { className: 'long-answers__error', role: 'alert' }, error || run.error ),
			thought &&
				el(
					'details',
					{ open: isWriting && ! text, className: 'long-answers__thought' },
					el( 'summary', null, 'What the model thought' ),
					el( 'p', null, thought )
				),
			el(
				'div',
				{ className: 'long-answers__text' },
				shown.split( /\n\n+/ ).filter( Boolean ).map( ( block, index ) => block.startsWith( '# ' ) ? el( 'h2', { key: index }, block.slice( 2 ) ) : el( 'p', { key: index }, block ) )
			),
			...Object.entries( run.questions ?? {} ).map( ( [ name, question ] ) => el( Question, { key: name, run, name, question, onChange } ) ),
			changes.length > 0 && el( 'h3', null, `${ changes.length } ${ changes.length === 1 ? 'change' : 'changes' }` ),
			changes.length > 0 && el( 'ul', { className: 'long-answers__changes' }, changes.map( ( { object }, index ) => el( 'li', { key: index }, object.title ) ) ),
			el( 'div', { ref: end } )
		);
	}

	function LongAnswers( { screen } ) {
		const admin = useAdminScreen( screen );
		const [ list, setList ] = useState( screen.runs );
		const [ current, setCurrent ] = useState( () => new URLSearchParams( window.location.search ).get( 'run' ) ?? '' );
		const [ question, setQuestion ] = useState( '' );
		const [ seconds, setSeconds ] = useState( '60' );
		const [ model, setModel ] = useState( 'simulated-long' );
		const [ isStarting, setIsStarting ] = useState( false );
		const run = list.find( ( { id } ) => id === current );

		const open = ( id ) => {
			setCurrent( id );
			const url = new URL( window.location.href );
			if ( id ) {
				url.searchParams.set( 'run', id );
			} else {
				url.searchParams.delete( 'run' );
			}
			replaceAddress( url.href );
		};
		const update = ( changed ) => setList( ( all ) => all.map( ( item ) => ( item.id === changed.id ? { ...item, ...changed } : item ) ) );
		const start = async ( event ) => {
			event.preventDefault();
			setIsStarting( true );
			try {
				const title = question.trim();
				const started = await runs.startRun( [ 'agent', 'publish' ].includes( seconds ) ? 'simulated-ai/agent' : 'simulated-ai/answer', { question: seconds === 'publish' ? `Publish: ${ title }` : title, model, seconds: Number( seconds ) || undefined, thinking: 6 }, { title } );
				setList( ( all ) => [ started, ...all ] );
				setQuestion( '' );
				open( started.id );
			} catch ( error ) {
				admin.showMessage( error.message );
			}
			setIsStarting( false );
		};

		return el(
			AdminScreen,
			{
				admin,
				width: 'list',
				panels: el(
					AdminPanel,
					{
						title: run ? run.title : 'Answer',
						hasPadding: true,
						isOpen: !! run,
						isEmpty: ! run,
						onClose: () => open( '' ),
						actions: run && el( element.Fragment, null, el( Button, { variant: 'tertiary', size: 'compact', href: `admin.php?page=request&id=${ run.id }` }, 'Open request' ), ! isOver( run ) && el( Button, { variant: 'secondary', size: 'compact', onClick: () => runs.cancelRun( run.id ).then( update, ( error ) => admin.showMessage( error.message ) ) }, 'Stop' ) ),
					},
					run ? el( Answer, { key: run.id, run, onChange: update } ) : el( 'p', { className: 'long-answers__empty' }, 'Ask something. The answer appears here while it is written, and it is still there when you come back.' )
				),
			},
			el(
				'form',
				{ className: 'long-answers__form', onSubmit: start },
				el( TextareaControl, { label: 'What do you want?', value: question, onChange: setQuestion, rows: 3, required: true, __nextHasNoMarginBottom: true } ),
				el( SelectControl, { label: 'What to do', value: seconds, onChange: setSeconds, options: [ { value: '60', label: 'Write for one minute' }, { value: '300', label: 'Write for five minutes' }, { value: '600', label: 'Write for ten minutes' }, { value: 'agent', label: 'Change the titles of the posts' }, { value: 'publish', label: 'Publish the newest draft' } ], __next40pxDefaultSize: true, __nextHasNoMarginBottom: true } ),
				el( SelectControl, { label: 'Provider', value: model, onChange: setModel, options: [ { value: 'simulated-long', label: 'Goes on in the background' }, { value: 'simulated-plain', label: 'Needs an open connection' } ], help: model === 'simulated-plain' ? 'The site keeps the connection, not your browser.' : undefined, __next40pxDefaultSize: true, __nextHasNoMarginBottom: true } ),
				el( Button, { variant: 'primary', type: 'submit', __next40pxDefaultSize: true, isBusy: isStarting, disabled: isStarting || ! question.trim(), accessibleWhenDisabled: true }, 'Start' )
			),
			list.length > 0 &&
				el(
					'ul',
					{ className: 'long-answers__list', 'aria-label': 'Answers' },
					list.map( ( item ) =>
						el(
							'li',
							{ key: item.id },
							el(
								'button',
								{ type: 'button', 'aria-current': item.id === current || undefined, onClick: () => open( item.id ) },
								el( 'span', null, item.title ),
								el( 'small', null, STATES[ item.state ] )
							)
						)
					)
				)
		);
	}

	registerBundle( 'page-long-answers', LongAnswers );
} )( window.wp );
