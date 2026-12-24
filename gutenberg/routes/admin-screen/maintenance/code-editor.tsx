import {
	useEffect,
	useImperativeHandle,
	useRef,
	type Ref,
} from '@wordpress/element';

/** What this uses of CodeMirror. */
interface CodeMirror {
	getValue: () => string;
	setValue: ( value: string ) => void;
	changeGeneration: ( closeEvent: boolean ) => number;
	isClean: ( generation: number ) => boolean;
	setCursor: ( line: number, ch?: number ) => void;
	setOption: ( name: string, value: unknown ) => void;
	getWrapperElement: () => HTMLElement;
	getInputField: () => HTMLElement;
	focus: () => void;
	refresh: () => void;
	clearHistory: () => void;
	toTextArea: () => void;
	on: ( type: string, listener: () => void ) => void;
	display: { lineDiv: HTMLElement };
}

/** A problem that the code has, which CodeMirror finds. */
export interface LintError {
	from: { line: number; ch: number };
}

/** What the screen can do with the code. */
export interface CodeEditorHandle {
	getValue: () => string;
	/** What is in the editor was sent. The function it returns says that it was saved. */
	startSaving: () => () => void;
	/** Moves the cursor to a line. The first one is 0. */
	goTo: ( line: number, ch?: number ) => void;
}

interface CodeEditorProps {
	ref: Ref< CodeEditorHandle >;
	label: string;
	content: string;
	/** Null for a text area without colors. */
	settings: Record< string, unknown > | null;
	/** What a screen reader says about the Tab key. */
	describedBy: string;
	isReadOnly: boolean;
	onChange: ( isChanged: boolean ) => void;
	/** The problems, right after a change. */
	onLint: ( errors: LintError[] ) => void;
	/** The same once the user stops typing, so that it can show them. */
	onShowErrors: ( errors: LintError[] ) => void;
	/** Moves the focus out of the editor. The Tab key does that after the Escape key. */
	onLeave: ( isBack: boolean ) => void;
}

const getWp = () => ( window as any ).wp;

/** The linters, by the name of a mode. The page loads them after the editor. */
const LINTERS: Record< string, string > = {
	css: 'CSSLint',
	'text/css': 'CSSLint',
	htmlmixed: 'HTMLHint',
	php: 'HTMLHint',
	javascript: 'jsonlint',
	'application/json': 'jsonlint',
};

/**
 * Waits for the scripts of the code editor. They run after the screen shows.
 *
 * @param settings The settings of the code editor.
 * @param onReady  Called once they did.
 * @return Stops to wait.
 */
function waitForScripts( settings: any, onReady: () => void ) {
	const { mode, lint } = settings.codemirror ?? {};
	const linter = lint && LINTERS[ mode?.name ?? mode ];
	const start = Date.now();
	let timeout: ReturnType< typeof setTimeout >;
	const check = () => {
		if (
			getWp()?.codeEditor &&
			( ! linter ||
				( window as any )[ linter ] ||
				Date.now() - start > 2000 )
		) {
			onReady();
		} else {
			timeout = setTimeout( check, 20 );
		}
	};
	check();
	return () => clearTimeout( timeout );
}

/**
 * The code editor of WordPress. It is a text area until its scripts run, and when the user turned
 * it off.
 *
 * It has its own state, because a file can be large. To show another file, give it another `key`.
 *
 * @param props
 */
export function CodeEditor( props: CodeEditorProps ) {
	const { ref, label, content, settings, describedBy, isReadOnly } = props;
	const textareaRef = useRef< HTMLTextAreaElement >( null );
	const editorRef = useRef< CodeMirror | null >( null );
	const propsRef = useRef( props );
	useEffect( () => void ( propsRef.current = props ) );

	// What the server has: the text, or its place in the history of CodeMirror.
	const savedRef = useRef< { value: string; generation?: number } >( {
		value: content,
	} );
	const isChanged = () =>
		editorRef.current
			? ! editorRef.current.isClean( savedRef.current.generation! )
			: textareaRef.current!.value !== savedRef.current.value;
	const update = () => propsRef.current.onChange( isChanged() );
	const getValue = () =>
		editorRef.current?.getValue() ?? textareaRef.current!.value;

	useImperativeHandle( ref, () => ( {
		getValue,
		startSaving() {
			// What the user types from now on is a change of its own.
			const state = {
				value: getValue(),
				generation: editorRef.current?.changeGeneration( true ),
			};
			return () => {
				savedRef.current = state;
				// The user can be on another screen by then.
				if ( textareaRef.current ) {
					update();
				}
			};
		},
		goTo( line, ch = 0 ) {
			if ( editorRef.current ) {
				editorRef.current.focus();
				editorRef.current.setCursor( line, ch );
				return;
			}
			const { value } = textareaRef.current!;
			const start = value
				.split( '\n', line )
				.reduce( ( length, text ) => length + text.length + 1, 0 );
			textareaRef.current!.focus();
			textareaRef.current!.setSelectionRange( start, start );
		},
	} ) );

	useEffect( () => {
		if ( ! settings ) {
			return undefined;
		}
		const element = textareaRef.current!;
		let observer: ResizeObserver | undefined;
		const stop = waitForScripts( settings, () => {
			const hadFocus = element.ownerDocument.activeElement === element;
			// Someone can type before the scripts are there.
			const { value } = element;
			element.value = savedRef.current.value;
			const { codemirror }: { codemirror: CodeMirror } =
				getWp().codeEditor.initialize( element, {
					...settings,
					onChangeLintingErrors: ( errors: LintError[] ) =>
						propsRef.current.onLint( errors ),
					onUpdateErrorNotice: ( errors: LintError[] ) =>
						propsRef.current.onShowErrors( errors ),
					onTabPrevious: () => propsRef.current.onLeave( true ),
					onTabNext: () => propsRef.current.onLeave( false ),
				} );
			editorRef.current = codemirror;
			savedRef.current.generation = codemirror.changeGeneration( true );
			if ( value !== savedRef.current.value ) {
				codemirror.setValue( value );
			}
			const { lineDiv } = codemirror.display;
			// The input of CodeMirror is hidden from screen readers, which read this.
			lineDiv.setAttribute( 'role', 'textbox' );
			lineDiv.setAttribute( 'aria-multiline', 'true' );
			lineDiv.setAttribute( 'aria-label', propsRef.current.label );
			lineDiv.setAttribute(
				'aria-describedby',
				propsRef.current.describedBy
			);
			lineDiv.addEventListener( 'click', () => codemirror.focus() );
			codemirror.setOption( 'readOnly', propsRef.current.isReadOnly );
			codemirror.on( 'change', update );
			if ( hadFocus ) {
				codemirror.focus();
			}
			// It can not measure anything while its panel is closed.
			observer = new ResizeObserver( () => codemirror.refresh() );
			observer.observe( codemirror.getWrapperElement() );
			update();
		} );
		return () => {
			stop();
			observer?.disconnect();
			editorRef.current?.toTextArea();
			editorRef.current = null;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- The settings belong to the file, and another one has its own editor.
	}, [] );

	useEffect( () => {
		// Someone else can save the file, or it was open before from the cache.
		if ( content !== savedRef.current.value && ! isChanged() ) {
			if ( editorRef.current ) {
				editorRef.current.setValue( content );
				editorRef.current.clearHistory();
			} else {
				textareaRef.current!.value = content;
			}
			savedRef.current = {
				value: content,
				generation: editorRef.current?.changeGeneration( true ),
			};
			update();
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only for a new version of the file.
	}, [ content ] );

	return (
		<div className="admin-app__code" dir="ltr">
			<textarea
				ref={ textareaRef }
				// eslint-disable-next-line no-restricted-syntax -- Plugins look for it.
				id="newcontent"
				name="newcontent"
				aria-label={ label }
				aria-describedby={ describedBy }
				readOnly={ isReadOnly }
				spellCheck={ false }
				defaultValue={ content }
				onChange={ update }
			/>
		</div>
	);
}
