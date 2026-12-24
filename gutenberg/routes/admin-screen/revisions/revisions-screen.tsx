'use client';

import { Button as WCButton } from '@wordpress/components';
import { useCallback, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { backup } from '@wordpress/icons';
import {
	AdminPanel,
	AdminScreen,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { CheckboxControl, Notice } from '@wordpress/ui';
import type { ToolProps } from '../tools/types';
import { RevisionList } from './revision-list';
import { RevisionSlider } from './revision-slider';
import { setCompare, type Selection } from './selection';
import type { Author, Revision, Revisions } from './types';
import { useDiffs } from './use-diffs';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/**
 * Who made a revision, and when.
 *
 * @param props
 * @param props.label    Which one it is.
 * @param props.revision The revision, or undefined when there is nothing to compare with.
 * @param props.authors  The authors.
 */
function RevisionInfo( {
	label,
	revision,
	authors,
}: {
	label: string;
	revision?: Revision;
	authors: Author[];
} ) {
	if ( ! revision ) {
		return (
			<div className="admin-app__revision-info">
				<div>
					<h2>{ label }</h2>
					<p>{ __( 'Nothing. This is the first revision.' ) }</p>
				</div>
			</div>
		);
	}
	const { name, avatar } = authors[ revision.author ];
	let title;
	if ( revision.isAutosave ) {
		/* translators: %s: Name of the author. */
		title = __( 'Autosave by %s' );
	} else if ( revision.isCurrent ) {
		/* translators: %s: Name of the author. */
		title = __( 'Current revision by %s' );
	} else {
		/* translators: %s: Name of the author. */
		title = __( 'Revision by %s' );
	}
	return (
		<div className="admin-app__revision-info">
			{ avatar && (
				<span
					suppressHydrationWarning
					dangerouslySetInnerHTML={ { __html: avatar } }
				/>
			) }
			<div>
				<h2>{ label }</h2>
				<p>
					<strong>{ sprintf( title, name ) }</strong>
				</p>
				<p>{ `${ revision.date } · ${ revision.timeAgo }` }</p>
			</div>
		</div>
	);
}

/**
 * Compares the revisions of a post, and restores one.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The revisions.
 */
export function RevisionsScreen( { screen, tool }: ToolProps< Revisions > ) {
	const admin = useAdminScreen( screen );
	const { revisions, authors, lockedBy, editUrl } = tool;
	const [ selection, setSelection ] = useState< Selection >( () => {
		const to = revisions.findIndex( ( { id } ) => id === tool.to );
		const from = revisions.findIndex( ( { id } ) => id === tool.from );
		return { from, to: Math.max( to, 0 ), isCompare: tool.isCompare };
	} );
	const [ isListOpen, setIsListOpen ] = useState( false );
	const { diff, error, retry } = useDiffs( tool, selection );
	// The last one stays until the next one is there.
	const [ lastDiff, setLastDiff ] = useState( diff );
	if ( diff && diff !== lastDiff ) {
		setLastDiff( diff );
	}
	const { fields } = diff ?? lastDiff ?? { fields: [] };

	const select = ( next: Selection ) => {
		setSelection( next );
		const url = new URL( window.location.href );
		[ 'revision', 'from', 'to', 'action' ].forEach( ( name ) =>
			url.searchParams.delete( name )
		);
		if ( next.isCompare ) {
			url.searchParams.set( 'from', String( revisions[ next.from ].id ) );
			url.searchParams.set( 'to', String( revisions[ next.to ].id ) );
		} else {
			url.searchParams.set(
				'revision',
				String( revisions[ next.to ].id )
			);
		}
		replaceAddress( url.href );
	};
	const describe = useCallback(
		( index: number ) => {
			const { date, author, isAutosave } = revisions[ index ];
			const { name } = authors[ author ];
			return isAutosave
				? sprintf(
						/* translators: 1: Date. 2: Name of the author. */
						__( '%1$s, autosave by %2$s' ),
						date,
						name
					)
				: sprintf(
						/* translators: 1: Date. 2: Name of the author. */
						__( '%1$s by %2$s' ),
						date,
						name
					);
		},
		[ revisions, authors ]
	);

	const revision = revisions[ selection.to ];
	const { restoreUrl, isAutosave, isCurrent } = revision;
	const canCompare = revisions.length > 1;

	return (
		<AdminScreen
			admin={ admin }
			actions={ [
				{
					id: 'list',
					label: __( 'All revisions' ),
					icon: backup,
					opensPanel: true,
					onClick: () => setIsListOpen( true ),
				},
			] }
			hasDetails
			panels={
				<AdminPanel
					title={ __( 'All revisions' ) }
					width="details"
					isOpen={ isListOpen }
					onClose={ () => setIsListOpen( false ) }
					footer={
						<>
							{ editUrl && (
								<WCButton
									variant="tertiary"
									size="compact"
									href={ editUrl }
								>
									{ __( 'Go to editor' ) }
								</WCButton>
							) }
							{ restoreUrl && (
								<WCButton
									variant="primary"
									size="compact"
									disabled={ isCurrent || !! lockedBy }
									accessibleWhenDisabled
									isBusy={ admin.isNavigating }
									onClick={ () =>
										void admin.submit( ( send ) =>
											send( restoreUrl )
										)
									}
								>
									{ isAutosave
										? __( 'Restore this autosave' )
										: __( 'Restore this revision' ) }
								</WCButton>
							) }
						</>
					}
				>
					<RevisionList
						revisions={ revisions }
						authors={ authors }
						selection={ selection }
						describe={ describe }
						onChange={ select }
					/>
				</AdminPanel>
			}
		>
			<div className="admin-app__revisions">
				{ canCompare && (
					<div className="admin-app__revision-controls">
						<RevisionSlider
							count={ revisions.length }
							selection={ selection }
							describe={ describe }
							onChange={ select }
						/>
						<CheckboxControl
							label={ __( 'Compare any two revisions' ) }
							checked={ selection.isCompare }
							onCheckedChange={ ( isCompare ) =>
								select( setCompare( selection, isCompare ) )
							}
						/>
					</div>
				) }
				<div className="admin-app__revision-content">
					{ lockedBy && (
						<Notice.Root intent="info">
							<Notice.Description>
								{ sprintf(
									/* translators: %s: Name of a user. */
									__(
										'%s is editing this right now, so nothing can be restored.'
									),
									lockedBy
								) }
							</Notice.Description>
						</Notice.Root>
					) }
					<div className="admin-app__revision-infos">
						<RevisionInfo
							label={ __( 'From' ) }
							revision={ revisions[ selection.from ] }
							authors={ authors }
						/>
						<RevisionInfo
							label={ __( 'To' ) }
							revision={ revision }
							authors={ authors }
						/>
					</div>
					{ error ? (
						<Notice.Root intent="error">
							<Notice.Description>{ error }</Notice.Description>
							<Notice.Actions>
								<Notice.ActionButton onClick={ retry }>
									{ __( 'Try again' ) }
								</Notice.ActionButton>
							</Notice.Actions>
						</Notice.Root>
					) : (
						<div
							className="admin-app__revision-diff"
							aria-busy={ ! diff }
						>
							{ fields && fields.length ? (
								fields.map( ( field ) => (
									<section key={ field.id }>
										<h2>{ field.name }</h2>
										<div
											suppressHydrationWarning
											dangerouslySetInnerHTML={ {
												__html: field.diff,
											} }
										/>
									</section>
								) )
							) : (
								<p>
									{ fields
										? __( 'These revisions are the same.' )
										: __(
												'These revisions can not be compared.'
											) }
								</p>
							) }
						</div>
					) }
				</div>
			</div>
		</AdminScreen>
	);
}
