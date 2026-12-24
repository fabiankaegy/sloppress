'use client';

import { Button as WCButton } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { RadioGroupControl, SelectControl } from '@wordpress/ui';
import { getNavigation } from '../tabs';
import { PluginSections, Section } from './section';
import type { Export, ExportFilter, ToolProps } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

function Filter( { filter }: { filter: ExportFilter } ) {
	const { name, label, elements } = filter;
	return elements.length ? (
		<SelectControl
			name={ name }
			label={ label }
			items={ elements }
			defaultValue={ elements[ 0 ] }
		/>
	) : (
		<input type="hidden" name={ name } value="0" />
	);
}

/**
 * The form for an export. The browser sends it, because the answer is a file.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   What an export can have.
 */
export function ExportScreen( { screen, tool }: ToolProps< Export > ) {
	const admin = useAdminScreen( screen );
	const [ content, setContent ] = useState( tool.contents[ 0 ].value );

	// A plugin can add another choice, with markup of its own. React fails when such a radio has
	// the name of one that it draws. So those have no name, and this does what the browser would.
	const isOwnContent = tool.contents.some(
		( { value } ) => value === content
	);
	const form = useRef< HTMLFormElement >( null );
	useEffect( () => {
		const element = form.current!;
		const onChange = ( { target }: Event ) => {
			const { name, value } = target as HTMLInputElement;
			if ( name === 'content' ) {
				setContent( value );
			}
		};
		element.addEventListener( 'change', onChange );
		return () => element.removeEventListener( 'change', onChange );
	}, [] );
	useEffect( () => {
		const radios = form.current!.querySelectorAll< HTMLInputElement >(
			'input[type="radio"][name="content"]'
		);
		radios.forEach( ( radio ) => {
			radio.checked = radio.value === content;
		} );
	}, [ content ] );

	return (
		<AdminScreen admin={ admin } navigation={ getNavigation( screen ) }>
			<form
				ref={ form }
				// eslint-disable-next-line no-restricted-syntax -- Scripts of plugins look for it.
				id="export-filters"
				method="get"
				className="admin-app__form"
			>
				<input type="hidden" name="download" value="true" />
				{ isOwnContent && (
					<input type="hidden" name="content" value={ content } />
				) }
				<div className="admin-app__sections">
					<Section
						title={ __( 'Content' ) }
						description={ __(
							'Everything, or one kind of content. Narrow posts and pages down by author, date, or status.'
						) }
					>
						<RadioGroupControl
							label={ __( 'Choose what to export' ) }
							value={ content }
							items={ tool.contents.map(
								( { value, label, description } ) => ( {
									value,
									label,
									description: description || undefined,
								} )
							) }
							onValueChange={ setContent }
						/>
						{ tool.contents.map(
							( { value, label, filters } ) =>
								filters.length > 0 && (
									// Like on the classic screen, the form also sends the ones that do not show.
									<div
										key={ value }
										role="group"
										aria-label={ label }
										className="admin-app__export-filters"
										hidden={ value !== content }
									>
										{ filters.map( ( filter ) => (
											<Filter
												key={ filter.name }
												filter={ filter }
											/>
										) ) }
									</div>
								)
						) }
					</Section>
					<PluginSections
						screen={ screen }
						sections={ tool.sections }
					/>
				</div>
				<div className="admin-app__form-footer">
					<p className="admin-app__export-format">
						{ __(
							'An XML file in the WordPress export format (WXR).'
						) }
					</p>
					<WCButton variant="primary" size="compact" type="submit">
						{ __( 'Download export file' ) }
					</WCButton>
				</div>
			</form>
		</AdminScreen>
	);
}
