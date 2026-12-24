import { Button as WCButton } from '@wordpress/components';
import { DataViews, type Field, type View } from '@wordpress/dataviews';
import { createPortal, useEffect, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { blockTable } from '@wordpress/icons';
import { useNavigate } from '@wordpress/route';
import { Stack, Text } from '@wordpress/ui';
import { getText } from '../dom';
import { getTitle } from '../list-screen';
import { parseListTable } from '../list-table';
import styles from '../style.module.css';
import type { AdminScreen } from '../types';
import { parseUrl } from '../url';

interface Term {
	id: string;
	name: string;
	count: string;
	href?: string;
}

interface Terms {
	title: string;
	items: Term[];
	totalItems: number;
	totalPages: number;
	perPage: number;
}

/** The last answer for each URL, to show while a new one loads. */
const known = new Map< string, Terms >();

const FIELDS: Field< Term >[] = [
	{ id: 'name', label: __( 'Name' ), enableHiding: false },
	{ id: 'count', label: __( 'Count' ) },
];

/**
 * Reads a page of the classic list of terms.
 *
 * @param url The URL of the list.
 */
async function loadTerms( url: string ): Promise< Terms | undefined > {
	const response = await window.fetch( url );
	const { body } = new DOMParser().parseFromString(
		await response.text(),
		'text/html'
	);
	const table = parseListTable( body );
	if ( ! table ) {
		return undefined;
	}
	const terms = {
		title: getText( body.querySelector( '.wrap h1' ) ),
		items: table.rows.map( ( row ) => {
			const count = getText( row.cells.posts );
			return {
				// The default term can have no checkbox.
				id: ( row.href && parseUrl( row.href ).args.tag_ID ) || row.id,
				name: getTitle( row, 'name' ),
				count:
					count &&
					sprintf(
						/* translators: %s: The number of posts. */
						_n( '%s item', '%s items', parseInt( count, 10 ) ),
						count
					),
				href: row.href,
			};
		} ),
		totalItems: table.totalItems,
		totalPages: table.totalPages,
		perPage: Math.max( table.rows.length, 1 ),
	};
	known.set( url, terms );
	return terms;
}

/**
 * The terms of a taxonomy next to the form of one of them.
 *
 * @param props
 * @param props.screen The screen with the form.
 */
export function TermList( { screen }: { screen: AdminScreen } ) {
	const { args } = parseUrl( screen.name );
	const navigate = useNavigate();
	const [ { search, page }, setQuery ] = useState( { search: '', page: 1 } );
	const [ terms, setTerms ] = useState< Terms >();
	const [ isLoading, setIsLoading ] = useState( false );

	const list = new URLSearchParams( { taxonomy: args.taxonomy } );
	if ( args.post_type ) {
		list.set( 'post_type', args.post_type );
	}
	const listUrl = `edit-tags.php?${ list }`;
	if ( search ) {
		list.set( 's', search );
	}
	if ( page > 1 ) {
		list.set( 'paged', String( page ) );
	}
	const url = `edit-tags.php?${ list }`;

	useEffect( () => {
		let isCurrent = true;
		const show = ( newTerms: Terms | undefined ) => {
			if ( isCurrent && newTerms ) {
				setTerms( newTerms );
			}
		};
		show( known.get( url ) );
		setIsLoading( ! known.has( url ) );
		loadTerms( url )
			.then( show )
			// The form works without the list.
			.catch( () => {} )
			.finally( () => isCurrent && setIsLoading( false ) );
		return () => {
			isCurrent = false;
		};
		// The names can be different after the form was saved.
	}, [ url, screen ] );

	const view = useMemo(
		(): View => ( {
			type: 'list',
			titleField: 'name',
			fields: [ 'count' ],
			search,
			page,
			perPage: terms?.perPage ?? 20,
			layout: { density: 'compact' },
		} ),
		[ search, page, terms ]
	);
	const selection = useMemo( () => [ args.tag_ID ], [ args.tag_ID ] );
	const container = document.querySelector( '.boot-start-panels' );

	return (
		container &&
		createPortal(
			<nav
				className={ styles[ 'start-panel' ] }
				aria-label={ terms?.title }
			>
				<header className={ styles[ 'start-panel-header' ] }>
					<Text
						variant="heading-xl"
						render={ <h2 /> }
						className={ styles[ 'start-panel-title' ] }
					>
						{ terms?.title }
					</Text>
					<WCButton
						size="compact"
						icon={ blockTable }
						label={ __( 'Show all details' ) }
						href={ listUrl }
					/>
				</header>
				<DataViews
					data={ terms?.items ?? [] }
					fields={ FIELDS }
					view={ view }
					onChangeView={ ( changed ) =>
						setQuery( {
							search: changed.search ?? '',
							page: changed.page ?? 1,
						} )
					}
					isLoading={ isLoading }
					paginationInfo={ {
						totalItems: terms?.totalItems ?? 0,
						totalPages: terms?.totalPages ?? 1,
					} }
					defaultLayouts={ { list: {} } }
					getItemId={ ( { id } ) => id }
					selection={ selection }
					onChangeSelection={ ( [ id ] ) => {
						const href = terms?.items.find(
							( term ) => term.id === id
						)?.href;
						if ( href && id !== args.tag_ID ) {
							void navigate( {
								to: '/term.php',
								search: parseUrl( href ).args as any,
							} );
						}
					} }
				>
					<Stack
						className={ styles[ 'start-panel-search' ] }
						direction="column"
					>
						<DataViews.Search label={ __( 'Search' ) } />
					</Stack>
					<DataViews.Layout />
					<DataViews.Footer />
				</DataViews>
			</nav>,
			container
		)
	);
}
