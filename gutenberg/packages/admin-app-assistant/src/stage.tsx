import { ChangeBar, getPlainText, getReadableLines } from '@wordpress/admin-ui';
import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { ButtonLink, IconButton } from '@wordpress/ui';
import { useAssistant } from './context';
import { getKey } from './markdown';
import { getNote, getPreviewUrl, useChangeActions } from './parts';
import { useReference } from './references';
import type { ChangeData, PageData, Thing } from './types';

function ChangeFooter( { change }: { change: ChangeData } ) {
	const { actions, ...problems } = useChangeActions( change );
	return (
		<ChangeBar
			title={
				change.status === 'waiting'
					? __(
							'Visitors see this page until you publish the change'
						)
					: change.details
			}
			details={ getNote( change, problems ) }
		>
			{ actions }
		</ChangeBar>
	);
}

function PageFooter( { page }: { page: PageData } ) {
	return (
		<ChangeBar title={ page.status || __( 'As visitors see it now' ) }>
			{ page.editUrl && (
				<ButtonLink
					size="compact"
					variant="outline"
					tone="neutral"
					href={ page.editUrl }
				>
					{ __( 'Edit' ) }
				</ButtonLink>
			) }
		</ChangeBar>
	);
}

/**
 * Shows the place of a change in the page. A page has no marks, because nothing of a proposal is in it.
 *
 * @param page   The page.
 * @param change The change.
 */
function showPlace( page: Document, change: ChangeData ) {
	const when = change.status === 'published' ? 'after' : 'before';
	const normalize = ( text: string ) => text.replace( /\s+/g, ' ' ).trim();
	for ( const { diff } of change.fields ) {
		for ( const { isChanged, parts } of getReadableLines( diff ) ) {
			const text = normalize( getPlainText( parts, when ) );
			const element =
				isChanged && text
					? Array.from(
							page.querySelectorAll(
								'p, h1, h2, h3, h4, h5, h6, li, td, figcaption, a'
							)
						).find( ( { textContent } ) =>
							normalize( textContent ).includes( text )
						)
					: undefined;
			if ( element ) {
				element.scrollIntoView( { block: 'center' } );
				return;
			}
		}
	}
}

/**
 * A page of the site next to the text, as it is now. A change is only marked in the text: nothing of it runs here.
 *
 * @param props
 * @param props.thing What is open.
 */
export function Stage( { thing }: { thing: Thing } ) {
	const { references, open } = useAssistant();
	const reference = useReference(
		references,
		getKey( thing.kind, thing.id )
	);
	const ref = useRef< HTMLElement >( null );
	useEffect( () => {
		ref.current?.focus( { preventScroll: true } );
	}, [ thing.id, thing.kind ] );
	if ( reference.state !== 'ready' ) {
		return null;
	}
	const { data } = reference;
	// Another version of the page after a decision.
	const version = reference.kind === 'change' ? reference.data.status : '';
	return (
		// eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- Escape closes it from everything that is in it.
		<section
			ref={ ref }
			tabIndex={ -1 }
			className="assistant__stage"
			aria-label={ data.title }
			onKeyDown={ ( event ) => {
				if ( event.key === 'Escape' && ! event.defaultPrevented ) {
					event.preventDefault();
					open( null );
				}
			} }
		>
			<header className="assistant__header">
				<h2>{ data.title }</h2>
				<IconButton
					size="compact"
					variant="minimal"
					tone="neutral"
					icon={ closeSmall }
					label={ __( 'Close' ) }
					onClick={ () => open( null ) }
				/>
			</header>
			{ data.viewUrl ? (
				<iframe
					key={ `${ data.viewUrl } ${ version }` }
					title={ data.title }
					src={ getPreviewUrl( data.viewUrl ) }
					onLoad={ ( { currentTarget: { contentDocument } } ) => {
						if ( contentDocument && reference.kind === 'change' ) {
							showPlace( contentDocument, reference.data );
						}
					} }
					// Without its scripts.
					sandbox="allow-same-origin"
				/>
			) : (
				<p className="assistant__problem">
					{ __( 'This has no page on the site.' ) }
				</p>
			) }
			<footer>
				{ reference.kind === 'change' ? (
					<ChangeFooter change={ reference.data } />
				) : (
					<PageFooter page={ reference.data } />
				) }
			</footer>
		</section>
	);
}
