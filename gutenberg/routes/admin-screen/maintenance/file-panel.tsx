import { Button as WCButton } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	invalidateScreens,
	refreshScreen,
	RequestError,
	trackChange,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { CheckboxControl, Notice, SelectControl } from '@wordpress/ui';
import {
	CodeEditor,
	type CodeEditorHandle,
	type LintError,
} from './code-editor';
import { HtmlText } from './html';
import { saveFile, type SaveError } from './save-file';
import type { FileForm } from './file-editor-types';

/** The texts about the Tab key in the help of WordPress, for screen readers. */
const HELP = [ 1, 2, 3, 4 ]
	.map( ( number ) => `editor-keyboard-trap-help-${ number }` )
	.join( ' ' );

/**
 * Finds the documentation of a function that is in the file.
 *
 * @param props
 * @param props.functions The functions.
 * @param props.lookUpUrl The URL without the name of the function.
 */
function Documentation( {
	functions,
	lookUpUrl,
}: Pick< FileForm, 'functions' | 'lookUpUrl' > ) {
	const [ name, setName ] = useState< string | null >( null );
	const items = [
		{ value: null, label: __( 'Function Name…' ) },
		...functions.map( ( value ) => ( { value, label: `${ value }()` } ) ),
	];
	return (
		<div className="admin-app__documentation">
			<SelectControl
				label={ __( 'Documentation' ) }
				hideLabelFromVision
				items={ items }
				value={ items.find( ( { value } ) => value === name ) }
				onValueChange={ ( item ) => setName( item?.value ?? null ) }
			/>
			<WCButton
				__next40pxDefaultSize
				variant="secondary"
				disabled={ ! name }
				accessibleWhenDisabled
				onClick={ () => {
					const url = new URL( lookUpUrl );
					url.searchParams.set( 'function', name! );
					window.open( url );
				} }
			>
				{ __( 'Look Up' ) }
			</WCButton>
		</div>
	);
}

/**
 * The panel with the code of a file.
 *
 * To show another file, give it another `key`.
 *
 * @param props
 * @param props.path         The path of the file.
 * @param props.editor       The form for it.
 * @param props.isOpen       Whether to show it when there is only room for one panel.
 * @param props.onClose      Goes back to the files.
 * @param props.onFocusFiles Moves the focus to the files.
 * @param props.showMessage  Shows a message.
 */
export function FilePanel( {
	path,
	editor,
	isOpen,
	onClose,
	onFocusFiles,
	showMessage,
}: {
	path: string;
	editor: FileForm;
	isOpen: boolean;
	onClose: () => void;
	onFocusFiles: () => void;
	showMessage: AdminScreenState[ 'showMessage' ];
} ) {
	const { label, fields, submit, readOnly, notices, functions } = editor;
	const codeRef = useRef< CodeEditorHandle >( null );
	const footerRef = useRef< HTMLDivElement >( null );
	const [ isChanged, setIsChanged ] = useState( false );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ problem, setProblem ] = useState< string >();
	const lintErrorsRef = useRef< LintError[] >( [] );
	const [ errorCount, setErrorCount ] = useState( 0 );
	const [ canIgnoreErrors, setCanIgnoreErrors ] = useState( false );

	const save = async () => {
		if ( ! submit || ! isChanged || isSaving ) {
			return;
		}
		const [ firstError ] = lintErrorsRef.current;
		if ( firstError && ! canIgnoreErrors ) {
			setErrorCount( lintErrorsRef.current.length );
			codeRef.current!.goTo( firstError.from.line, firstError.from.ch );
			return;
		}
		setProblem( undefined );
		setIsSaving( true );
		const setSaved = codeRef.current!.startSaving();
		const request = saveFile( fields, path, codeRef.current!.getValue() );
		trackChange( request );
		try {
			const message = await request;
			setSaved();
			showMessage( message );
		} catch ( error ) {
			if ( ! ( error instanceof RequestError ) ) {
				// eslint-disable-next-line no-console
				console.error( error );
			}
			const { message, line } = error as SaveError;
			setProblem( message );
			if ( line ) {
				codeRef.current?.goTo( line - 1 );
			}
		}
		setIsSaving( false );
		// This screen and the ones before have the old file, such as the version of a plugin.
		invalidateScreens();
		refreshScreen();
	};

	const saveRef = useRef( save );
	useEffect( () => void ( saveRef.current = save ) );
	useEffect( () => {
		const onKeyDown = ( event: KeyboardEvent ) => {
			if (
				( event.metaKey || event.ctrlKey ) &&
				! event.shiftKey &&
				! event.altKey &&
				event.key.toLowerCase() === 's'
			) {
				event.preventDefault();
				void saveRef.current();
			}
		};
		window.addEventListener( 'keydown', onKeyDown );
		return () => window.removeEventListener( 'keydown', onKeyDown );
	}, [] );

	useEffect( () => {
		if ( ! isChanged ) {
			return undefined;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ isChanged ] );

	return (
		<AdminPanel
			title={ path }
			isOpen={ isOpen }
			onClose={ onClose }
			footer={
				<div ref={ footerRef } className="admin-app__file-footer">
					<div className="admin-app__file-notices">
						{ notices.map( ( notice ) => (
							<Notice.Root key={ notice } intent="warning">
								<Notice.Description
									dangerouslySetInnerHTML={ {
										__html: notice,
									} }
								/>
							</Notice.Root>
						) ) }
						<Notice.List>
							{ errorCount > 0 && (
								<Notice.Root intent="error">
									<Notice.Description>
										{ sprintf(
											/* translators: %s: Error count. */
											_n(
												'There is %s error which must be fixed before you can update this file.',
												'There are %s errors which must be fixed before you can update this file.',
												errorCount
											),
											errorCount.toLocaleString()
										) }
									</Notice.Description>
									<Notice.Actions>
										<CheckboxControl
											label={ __(
												'Update anyway, even though it might break your site?'
											) }
											checked={ canIgnoreErrors }
											onCheckedChange={
												setCanIgnoreErrors
											}
										/>
									</Notice.Actions>
								</Notice.Root>
							) }
							{ problem && (
								<Notice.Root
									intent="error"
									politeness="assertive"
								>
									<Notice.Description>
										{ problem }
									</Notice.Description>
									<Notice.CloseIconButton
										onClick={ () =>
											setProblem( undefined )
										}
									/>
								</Notice.Root>
							) }
						</Notice.List>
					</div>
					{ functions.length > 0 && (
						<Documentation
							functions={ functions }
							lookUpUrl={ editor.lookUpUrl }
						/>
					) }
					{ submit && (
						<WCButton
							__next40pxDefaultSize
							className="admin-app__file-save"
							variant="primary"
							type="submit"
							form="template"
							isBusy={ isSaving }
							disabled={
								! isChanged ||
								isSaving ||
								( errorCount > 0 && ! canIgnoreErrors )
							}
							accessibleWhenDisabled
						>
							{ submit }
						</WCButton>
					) }
					{ readOnly && (
						<HtmlText
							className="admin-app__file-read-only"
							html={ readOnly }
						/>
					) }
				</div>
			}
		>
			<form
				// eslint-disable-next-line no-restricted-syntax -- Plugins look for it. The button is in the footer.
				id="template"
				className="admin-app__file"
				method="post"
				action={ editor.url }
				onSubmit={ ( event ) => {
					event.preventDefault();
					void save();
				} }
			>
				{ fields.map( ( [ name, value ] ) => (
					<input
						key={ name }
						type="hidden"
						name={ name }
						value={ value }
					/>
				) ) }
				<CodeEditor
					ref={ codeRef }
					label={ `${ label }: ${ path }` }
					content={ editor.content }
					settings={ editor.codeEditor }
					describedBy={ HELP }
					isReadOnly={ ! submit }
					onChange={ setIsChanged }
					onLint={ ( errors ) => {
						lintErrorsRef.current = errors;
						if ( ! errors.length ) {
							setErrorCount( 0 );
							setCanIgnoreErrors( false );
						}
					} }
					onShowErrors={ ( errors ) =>
						setErrorCount( errors.length )
					}
					onLeave={ ( isBack ) => {
						if ( isBack ) {
							onFocusFiles();
							return;
						}
						footerRef.current
							?.querySelector< HTMLElement >(
								'button, a[href], input:not([type="hidden"]), [tabindex="0"]'
							)
							?.focus();
					} }
				/>
			</form>
		</AdminPanel>
	);
}
