'use client';

import { speak } from '@wordpress/a11y';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	invalidateScreens,
	RequestError,
	useAdminScreen,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { Badge } from '@wordpress/ui';
import type { ComponentProps } from 'react';
import { getScore } from '../dashboard/widgets/site-health';
import { getNavigation } from '../tabs';
import { Disclosure } from './disclosure';
import {
	countResults,
	isResult,
	runTest,
	STATUSES,
	storeResults,
	type HealthCounts,
} from './health-tests';
import type { Health, HealthResult, HealthStatus, ToolProps } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/** The colors that WordPress and plugins use for the category of a test. */
const BADGES: Record< string, ComponentProps< typeof Badge >[ 'intent' ] > = {
	blue: 'none',
	gray: 'draft',
	green: 'stable',
	orange: 'medium',
	purple: 'informational',
	red: 'high',
};

const RADIUS = 34;
const LENGTH = 2 * Math.PI * RADIUS;

/** A result, or only the status when the test has not run again. */
type Entry = Pick< HealthResult, 'test' | 'status' | 'label' > &
	Partial< HealthResult >;

type Results = Record<
	string,
	{ result: HealthResult; isStored: boolean } | null
>;

/**
 * Runs the tests that need the browser, one after another, because each makes the server work.
 *
 * @param health            The data of the screen.
 * @param admin             What `useAdminScreen()` returned.
 * @param admin.showMessage
 * @return The results by the ID of the test, and whether some are missing.
 */
function useTests(
	health: Health,
	{ showMessage }: AdminScreenState
): { results: Results; isRunning: boolean } {
	const [ results, setResults ] = useState< Results >( {} );
	const [ isRunning, setIsRunning ] = useState( true );
	// They run once for each visit, and not again when only the data of the screen is new.
	const [ { direct, async: tests, nonces } ] = useState( health );
	useEffect( () => {
		let isOpen = true;
		const run = async () => {
			const newResults: Results = {};
			for ( const test of tests ) {
				newResults[ test.id ] = await runTest( test, nonces.test );
				if ( ! isOpen ) {
					return;
				}
				setResults( { ...newResults } );
			}
			setIsRunning( false );
			const all = direct.filter( isResult );
			const stored = [
				...all,
				...Object.values( newResults ).flatMap( ( item ) =>
					item?.isStored ? [ item.result ] : []
				),
			];
			const counts = countResults( stored );
			speak(
				getScore( counts ) >= 80 && ! counts.critical
					? __(
							'All site health tests have finished running. Your site is looking good.'
						)
					: __(
							'All site health tests have finished running. There are items that should be addressed.'
						)
			);
			await storeResults( stored, nonces.result );
			invalidateScreens();
		};
		run().catch( ( error ) => {
			console.error( error );
			if ( isOpen ) {
				setIsRunning( false );
				showMessage(
					error instanceof RequestError
						? error.message
						: __(
								'The server could not be reached. Check your connection and try again.'
							)
				);
			}
		} );
		return () => void ( isOpen = false );
	}, [ direct, tests, nonces, showMessage ] );
	return { results, isRunning };
}

function getDetail( { critical, recommended }: HealthCounts ) {
	if ( critical ) {
		return __(
			'Your site has critical issues that should be addressed as soon as possible to improve its performance and security.'
		);
	}
	if ( recommended ) {
		return __(
			'Your site’s health is looking good, but there are still some things you can do to improve its performance and security.'
		);
	}
	return __( 'Everything is running smoothly here.' );
}

const COUNT_LABELS: Record< HealthStatus, ( count: number ) => string > = {
	critical: ( count ) =>
		sprintf(
			/* translators: %d: Number of issues. */
			_n( '%d critical issue', '%d critical issues', count ),
			count
		),
	recommended: ( count ) =>
		sprintf(
			/* translators: %d: Number of improvements. */
			_n(
				'%d recommended improvement',
				'%d recommended improvements',
				count
			),
			count
		),
	good: ( count ) =>
		sprintf(
			/* translators: %d: Number of tests. */
			_n( '%d passed test', '%d passed tests', count ),
			count
		),
};

const DESCRIPTIONS = {
	critical: __(
		'Critical issues are items that may have a high impact on your site’s performance or security. Resolving these issues should be prioritized.'
	),
	recommended: __(
		'Recommended items are considered beneficial to your site, although not as important to prioritize as a critical issue. They may include improvements in areas such as security, performance, and user experience.'
	),
	good: null,
};

/**
 * What the results say about the site.
 *
 * @param props
 * @param props.counts The number of results.
 * @param props.time   When the tests ran.
 */
function Summary( { counts, time }: { counts: HealthCounts; time: string } ) {
	const score = Math.min( 100, Math.max( 0, getScore( counts ) ) );
	const isGood = score >= 80 && ! counts.critical;
	return (
		<div
			className={ `admin-app__health-summary ${ isGood ? 'is-good' : 'is-bad' }` }
		>
			<div className="admin-app__health-ring">
				<svg viewBox="0 0 80 80" aria-hidden="true">
					<circle cx="40" cy="40" r={ RADIUS } />
					<circle
						cx="40"
						cy="40"
						r={ RADIUS }
						strokeDasharray={ LENGTH }
						strokeDashoffset={ LENGTH * ( 1 - score / 100 ) }
					/>
				</svg>
				<span>{ score }</span>
			</div>
			<div>
				<h2>{ isGood ? __( 'Good' ) : __( 'Should be improved' ) }</h2>
				<p>{ getDetail( counts ) }</p>
				<ul>
					{ STATUSES.map( ( status ) => (
						<li key={ status } className={ `is-${ status }` }>
							{ COUNT_LABELS[ status ]( counts[ status ] ) }
						</li>
					) ) }
				</ul>
				{ time && <p className="admin-app__health-time">{ time }</p> }
			</div>
		</div>
	);
}

function ResultRow( { entry }: { entry: Entry } ) {
	const { status, label, badge, description, actions } = entry;
	return (
		<Disclosure
			title={
				<>
					<span
						className={ `admin-app__health-dot is-${ status }` }
					/>
					<span className="admin-app__disclosure-title">
						{ label }
					</span>
				</>
			}
			detail={
				badge?.label && (
					<Badge
						className="admin-app__health-badge"
						intent={ BADGES[ badge.color ] ?? 'none' }
					>
						{ badge.label }
					</Badge>
				)
			}
		>
			{ description === undefined ? (
				<p>
					{ __(
						'This is the result of the last time. The details show up here when the test has run again.'
					) }
				</p>
			) : (
				<>
					<div
						className="admin-app__plugin-html"
						dangerouslySetInnerHTML={ { __html: description } }
					/>
					{ actions && (
						<div
							className="admin-app__plugin-html admin-app__health-actions"
							dangerouslySetInnerHTML={ { __html: actions } }
						/>
					) }
				</>
			) }
		</Disclosure>
	);
}

function ResultList( { entries }: { entries: Entry[] } ) {
	return (
		<div className="admin-app__disclosures">
			{ entries.map( ( entry ) => (
				<ResultRow key={ entry.test } entry={ entry } />
			) ) }
		</div>
	);
}

/**
 * The status of the site. The first HTML has what the tests said the last time, and new results
 * replace that when they arrive.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The results and the tests.
 */
export function HealthScreen( { screen, tool }: ToolProps< Health > ) {
	const admin = useAdminScreen( screen );
	const { results, isRunning } = useTests( tool, admin );

	const entries = useMemo(
		() => [
			...tool.direct.filter( isResult ),
			...tool.async.flatMap( ( { id, label, lastStatus } ): Entry[] => {
				if ( id in results ) {
					const item = results[ id ];
					return item ? [ item.result ] : [];
				}
				return lastStatus
					? [ { test: id, status: lastStatus, label } ]
					: [];
			} ),
		],
		[ tool, results ]
	);
	const counts = countResults( entries );
	const isMissing = tool.async.some( ( { id } ) => ! ( id in results ) );
	const lastRun =
		isMissing && tool.lastRun
			? /* translators: %s: Human-readable time difference, such as "2 hours ago". */
				sprintf( __( 'Last checked %s.' ), tool.lastRun )
			: '';
	// It always says something, because the results below would move without it.
	const time = isMissing
		? [ lastRun, isRunning && __( 'Checking again…' ) ]
				.filter( Boolean )
				.join( ' ' )
		: __( 'Checked just now.' );

	const issues = STATUSES.filter(
		( status ) => status !== 'good' && counts[ status ]
	);
	return (
		<AdminScreen admin={ admin } navigation={ getNavigation( screen ) }>
			<div className="admin-app__tool admin-app__health-screen">
				<Summary counts={ counts } time={ time } />
				{ issues.map( ( status ) => (
					<section key={ status }>
						<h2>{ COUNT_LABELS[ status ]( counts[ status ] ) }</h2>
						<p>{ DESCRIPTIONS[ status ] }</p>
						<ResultList
							entries={ entries.filter(
								( entry ) => entry.status === status
							) }
						/>
					</section>
				) ) }
				{ counts.good > 0 && (
					<details className="admin-app__health-passed">
						<summary>{ COUNT_LABELS.good( counts.good ) }</summary>
						<ResultList
							entries={ entries.filter(
								( { status } ) => status === 'good'
							) }
						/>
					</details>
				) }
			</div>
		</AdminScreen>
	);
}
