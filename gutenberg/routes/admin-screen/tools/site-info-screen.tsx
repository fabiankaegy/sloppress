import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { Button as WCButton, SearchControl } from '@wordpress/components';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	AdminScreen,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { getReason } from '@wordpress/routes-admin-app/list';
import { getNavigation } from '../tabs';
import { useForms } from '../use-forms';
import { copy } from './copy';
import { Disclosure } from './disclosure';
import { getCopyText, searchGroups, type Sizes } from './info';
import { PluginSections } from './section';
import type { InfoGroup, SiteInfo, ToolProps } from './types';

/**
 * Asks for the sizes of the folders, which can take a while.
 *
 * @param groups The groups. A plugin can remove the one with the sizes.
 */
function useSizes( groups: InfoGroup[] ) {
	const [ sizes, setSizes ] = useState< Sizes >( {} );
	const hasSizes = groups.some(
		( { id } ) => id === 'health-check-section-wp-paths-sizes'
	);
	useEffect( () => {
		if ( ! hasSizes ) {
			return;
		}
		const timeout = window.setTimeout(
			() => speak( __( 'Running additional tests… please wait.' ) ),
			3000
		);
		apiFetch< Sizes >( { path: '/wp-site-health/v1/directory-sizes' } )
			.then( ( answer ) => setSizes( answer ?? {} ) )
			.catch( console.error )
			.finally( () => {
				window.clearTimeout( timeout );
				// Plugins can listen to it.
				const { jQuery } = window as any;
				jQuery?.( document ).trigger(
					'site-health-info-dirsizes-done'
				);
			} );
		return () => window.clearTimeout( timeout );
	}, [ hasSizes ] );
	return sizes;
}

function Group( {
	group: { id, label, count, description, fields },
	sizes,
	isOpen,
}: {
	group: InfoGroup;
	sizes: Sizes;
	isOpen: boolean;
} ) {
	return (
		<Disclosure
			id={ id }
			title={
				<span className="admin-app__disclosure-title">
					{ label }
					{ count !== null && (
						<>
							{ ' ' }
							<span className="admin-app__link-count">
								{ count.toLocaleString() }
							</span>
						</>
					) }
				</span>
			}
			isOpen={ isOpen || undefined }
			// The link to this group.
			onClick={ () =>
				replaceAddress(
					window.location.href.replace( /#.*|$/, `#${ id }` )
				)
			}
		>
			{ description && (
				<p dangerouslySetInnerHTML={ { __html: description } } />
			) }
			<table className="admin-app__info">
				<tbody>
					{ fields.map( ( field, index ) => {
						const { size } = sizes[ field.size ] ?? {};
						const values = size ? [ size ] : field.values;
						return (
							// Labels can be there twice.
							<tr key={ index }>
								<th scope="row">{ field.label }</th>
								<td>
									{ values.length > 1 ? (
										<ul>
											{ values.map( ( value, line ) => (
												<li key={ line }>{ value }</li>
											) ) }
										</ul>
									) : (
										values[ 0 ]
									) }
								</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>
		</Disclosure>
	);
}

/**
 * The details about the site.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The details.
 */
export function SiteInfoScreen( { screen, tool }: ToolProps< SiteInfo > ) {
	const admin = useAdminScreen( screen );
	const plugins = useRef< HTMLDivElement >( null );
	useForms( plugins, screen, admin );
	const sizes = useSizes( tool.groups );
	const [ search, setSearch ] = useState( '' );
	const searchRef = useRef< HTMLInputElement >( null );
	const [ reason, clearLabel ] = getReason( search.trim(), false );
	const groups = useMemo(
		() => searchGroups( tool.groups, search ),
		[ tool, search ]
	);

	// The dashboard and support pages can link to a group.
	useEffect( () => {
		const summary = document.getElementById(
			window.location.hash.slice( 1 )
		);
		if ( summary?.matches( '.admin-app__disclosure > summary' ) ) {
			( summary.parentElement as HTMLDetailsElement ).open = true;
			summary.scrollIntoView( { block: 'center' } );
		}
	}, [] );

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			actions={ [
				{
					id: 'copy',
					label: __( 'Copy site info' ),
					isPrimary: true,
					onClick: () =>
						void copy( getCopyText( tool.copyText, sizes ) ).then(
							() =>
								admin.showMessage(
									__(
										'Site information has been copied to your clipboard.'
									)
								),
							() =>
								admin.showMessage(
									__( 'The text could not be copied.' )
								)
						),
				},
			] }
		>
			<div className="admin-app__tool admin-app__health-screen">
				<SearchControl
					ref={ searchRef }
					size="compact"
					className="admin-app__info-search"
					label={ __( 'Search site info' ) }
					placeholder={ __( 'Search site info' ) }
					value={ search }
					onChange={ setSearch }
				/>
				{ groups.length ? (
					<div className="admin-app__disclosures">
						{ groups.map( ( group ) => (
							<Group
								key={ group.id }
								group={ group }
								sizes={ sizes }
								isOpen={ !! search.trim() }
							/>
						) ) }
					</div>
				) : (
					<Empty title={ __( 'Nothing found' ) } text={ reason }>
						<WCButton
							variant="secondary"
							size="compact"
							onClick={ () => {
								setSearch( '' );
								// This button goes away.
								searchRef.current?.focus();
							} }
						>
							{ clearLabel }
						</WCButton>
					</Empty>
				) }
				<div ref={ plugins }>
					<PluginSections
						screen={ screen }
						sections={ tool.sections }
					/>
				</div>
			</div>
		</AdminScreen>
	);
}
