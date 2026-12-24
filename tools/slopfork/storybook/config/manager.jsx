/** What WordPress adds to the interface of Storybook. */

import * as React from 'react';
import { useState } from 'react';
import { ActionList, Badge, EmptyTabContent } from 'storybook/internal/components';
import { addons, types, useChannel, useStorybookApi } from 'storybook/manager-api';
import { create, styled } from 'storybook/theming';

const { title } = window.wordpressProject;
const DIFFERENCES = 'wordpress/differences';
const MARKUP = 'wordpress/markup';
const PANEL = 'wordpress/panel';

let latest = {};
let markup = '';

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

function CopyMarkup() {
	const [ isCopied, setIsCopied ] = useState( false );
	useChannel( { [ MARKUP ]: ( next ) => ( markup = next ) } );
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

const isStory = ( { viewMode } ) => viewMode === 'story';

addons.setConfig( { theme: create( { base: window.matchMedia( '(prefers-color-scheme: dark)' ).matches ? 'dark' : 'light', brandTitle: title, brandUrl: './' } ) } );
addons.register( 'wordpress', () => {
	addons.add( PANEL, { type: types.PANEL, title: PanelTitle, match: isStory, render: ( { active } ) => ( active ? <Panel /> : null ) } );
	addons.add( 'wordpress/copy', { type: types.TOOLEXTRA, title: 'Copy as block markup', match: isStory, render: () => <CopyMarkup /> } );
} );
