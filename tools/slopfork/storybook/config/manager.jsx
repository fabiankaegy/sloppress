/** What WordPress adds to the interface of Storybook. */

import * as React from 'react';
import { useState } from 'react';
import { ActionList, Badge, Button, EmptyTabContent, Form, PopoverProvider } from 'storybook/internal/components';
import { addons, types, useChannel, useStorybookApi, useStorybookState } from 'storybook/manager-api';
import { create, styled } from 'storybook/theming';

const { isStatic, title } = window.wordpressProject;
const DIFFERENCES = 'wordpress/differences';
const MARKUP = 'wordpress/markup';
const PANEL = 'wordpress/panel';

let latest = {};
let markup = '';
let saveable = {};

const Table = styled.table( ( { theme } ) => ( {
	width: '100%',
	borderCollapse: 'collapse',
	fontSize: theme.typography.size.s2,
	'th, td': { padding: '10px 20px', textAlign: 'start', verticalAlign: 'top', borderBottom: `1px solid ${ theme.appBorderColor }` },
	th: { color: theme.textMutedColor, fontWeight: 600 },
	td: { fontVariantNumeric: 'tabular-nums' },
} ) );

function useDifferences() {
	const [ , update ] = useState();
	const { storyId } = useStorybookApi().getUrlState();
	useChannel( { [ DIFFERENCES ]: ( next ) => update( ( latest = next ) ) } );
	return latest.storyId === storyId ? latest.differences : null;
}

function PanelTitle() {
	const differences = useDifferences()?.filter( ( { reason } ) => ! reason );
	return (
		<span style={ { display: 'flex', alignItems: 'center', gap: 6 } }>
			Site and editor { differences?.length > 0 && <Badge compact status="warning">{ differences.length }</Badge> }
		</span>
	);
}

function Panel() {
	const differences = useDifferences();
	if ( ! differences?.length ) {
		return <EmptyTabContent title={ differences ? 'It looks the same in the editor' : 'Comparing…' } description="Texts, images, their place and size, and how texts look." />;
	}
	return (
		<Table>
			<thead>
				<tr>
					<th>What</th>
					<th>Where</th>
					<th>Site</th>
					<th>Editor</th>
				</tr>
			</thead>
			<tbody>
				{ [ ...differences ].sort( ( a, b ) => Boolean( a.reason ) - Boolean( b.reason ) ).map( ( { cause, reason, site, editor, texts } ) => (
					<tr key={ cause } style={ { opacity: reason ? 0.6 : 1 } }>
						<td>
							{ cause.split( '`' ).map( ( part, index ) => ( index % 2 ? <code key={ index }>{ part }</code> : part ) ) }
							{ reason && <div>Intended: { reason }</div> }
						</td>
						<td>
							{ texts[ 0 ].slice( 0, 60 ) }
							{ texts.length > 1 && ` and ${ texts.length - 1 } more` }
						</td>
						<td>{ site }</td>
						<td>{ editor }</td>
					</tr>
				) ) }
			</tbody>
		</Table>
	);
}

/** Whether WordPress renders the story. A shared React component has no block markup. */
function useStoryInWordPress() {
	const [ , update ] = useState();
	const { storyId } = useStorybookApi().getUrlState();
	useChannel( { 'wordpress/can-save': ( next ) => update( ( saveable = next ) ) } );
	return saveable.storyId === storyId;
}

function CopyMarkup() {
	const [ isCopied, setIsCopied ] = useState( false );
	const isInWordPress = useStoryInWordPress();
	useChannel( { [ MARKUP ]: ( next ) => ( markup = next ) } );
	if ( ! isInWordPress ) {
		return null;
	}
	const copy = async () => {
		await navigator.clipboard.writeText( markup );
		setIsCopied( true );
		setTimeout( () => setIsCopied( false ), 1500 );
	};
	return (
		<ActionList.Button size="small" ariaLabel={ false } onClick={ copy }>
			{ isCopied ? 'Copied' : 'Copy as block markup' }
		</ActionList.Button>
	);
}

/** Saves the story with everything that someone changed, in the editor or in the controls. */
function NewStoryForm( { onHide } ) {
	const api = useStorybookApi();
	const [ name, setName ] = useState( '' );
	const [ error, setError ] = useState( null );
	const { args, id, importPath } = api.getCurrentStoryData();
	const { index } = useStorybookState();
	const [ saved, setSaved ] = useState( null );
	const emit = useChannel( {
		'wordpress/saved-story': ( result ) => {
			if ( result.id === id ) {
				setError( result.error ?? null );
				setSaved( result.storyId ?? null );
			}
		},
	} );
	// Storybook needs a moment until it knows the story.
	React.useEffect( () => {
		if ( saved && index?.[ saved ] ) {
			api.selectStory( saved );
			onHide();
		}
	}, [ saved, index ] );
	return (
		<form
			style={ { display: 'grid', gap: 10, width: 260 } }
			onSubmit={ ( event ) => {
				event.preventDefault();
				setError( null );
				emit( 'wordpress/save-story', { id, importPath, name, args } );
			} }
		>
			<label htmlFor="wordpress-story-name">Name of the new story</label>
			<Form.Input id="wordpress-story-name" value={ name } onChange={ ( event ) => setName( event.target.value ) } autoFocus required />
			{ error && <div role="alert">{ error }</div> }
			<Button type="submit" variant="solid" ariaLabel={ false } disabled={ Boolean( saved ) }>
				{ saved ? 'Saving…' : 'Save' }
			</Button>
		</form>
	);
}

function NewStory() {
	if ( ! useStoryInWordPress() || ! saveable.canSave ) {
		return null;
	}
	return (
		<PopoverProvider ariaLabel="New story" padding={ 16 } placement="bottom" popover={ ( { onHide } ) => <NewStoryForm onHide={ onHide } /> }>
			<ActionList.Button size="small" ariaLabel={ false }>
				Save as story
			</ActionList.Button>
		</PopoverProvider>
	);
}

/** Shows why no story loads, see `loading.js`. Storybook covers the frame until a story is there. */
function showLoadingError( { data, origin, source } ) {
	const frame = document.querySelector( '#storybook-preview-iframe' );
	if ( origin !== window.location.origin || source !== frame?.contentWindow || ! ( 'loadingError' in Object( data ) ) ) {
		return;
	}
	document.getElementById( 'wordpress-loading-error' )?.remove();
	if ( data.loadingError ) {
		const { left, top, width, height } = frame.getBoundingClientRect();
		const element = Object.assign( document.createElement( 'pre' ), { id: 'wordpress-loading-error', role: 'alert', textContent: data.loadingError } );
		Object.assign( element.style, { position: 'fixed', zIndex: 10, left: `${ left }px`, top: `${ top }px`, width: `${ width }px`, maxHeight: `${ height }px`, boxSizing: 'border-box', margin: 0, padding: '24px', overflow: 'auto', whiteSpace: 'pre-wrap', font: '14px/1.6 ui-monospace, monospace', color: '#8a2424', background: '#fff' } );
		element.style.height = `${ height }px`;
		document.body.append( element );
	}
}

const isStory = ( { viewMode } ) => viewMode === 'story';

addons.setConfig( { theme: create( { base: window.matchMedia( '(prefers-color-scheme: dark)' ).matches ? 'dark' : 'light', brandTitle: title, brandUrl: './' } ) } );
addons.register( 'wordpress', () => {
	window.addEventListener( 'message', showLoadingError );
	addons.add( PANEL, { type: types.PANEL, title: PanelTitle, match: isStory, render: ( { active } ) => ( active ? <Panel /> : null ) } );
	addons.add( 'wordpress/copy', { type: types.TOOLEXTRA, title: 'Copy as block markup', match: isStory, render: () => <CopyMarkup /> } );
	if ( ! isStatic ) {
		addons.add( 'wordpress/new-story', { type: types.TOOLEXTRA, title: 'Save as story', match: isStory, render: () => <NewStory /> } );
	}
} );
