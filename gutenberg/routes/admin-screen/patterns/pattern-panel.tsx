import {
	Button as WCButton,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOptionIcon as ToggleGroupControlOptionIcon,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { desktop, mobile, tablet } from '@wordpress/icons';
import { UsesOfItem } from '@wordpress/admin-ui';
import { AdminPanel, openLink } from '@wordpress/routes-admin-app';
import type { ReactNode } from 'react';
import { SiteFrame } from '../site-frame';
import { getSource, getUsedItem } from './groups';
import {
	FavoriteButton,
	getPreviewUrl,
	PatternOptions,
} from './pattern-options';
import type { Pattern, PatternCategory } from './types';

const doNothing = () => {};

const getSourceLabel = ( pattern: Pattern ) => {
	if ( pattern.author ) {
		return pattern.author;
	}
	return {
		user: __( 'User' ),
		theme: pattern.source === 'plugin' ? __( 'Plugin' ) : __( 'Theme' ),
		directory: pattern.source.startsWith( 'pattern-directory' )
			? __( 'Pattern Directory' )
			: 'WordPress',
	}[ getSource( pattern ) ];
};

/**
 * A pattern at its real size, with everything there is to know about it.
 *
 * @param props
 * @param props.pattern          The pattern.
 * @param props.categories       The categories.
 * @param props.values           The options that are chosen for the preview.
 * @param props.onChangeValues   Called with other ones.
 * @param props.isFavorite       Whether it is a favorite.
 * @param props.onToggleFavorite Changes that.
 * @param props.onDuplicate      Opens the form for a copy, if the user can create patterns.
 * @param props.onPreview        Called when the preview is there.
 * @param props.onClose          Closes the panel.
 */
export function PatternPanel( {
	pattern,
	categories,
	values,
	onChangeValues,
	isFavorite,
	onToggleFavorite,
	onDuplicate,
	onPreview,
	onClose,
}: {
	pattern: Pattern;
	categories: PatternCategory[];
	values?: Record< string, string >;
	onChangeValues: ( values: Record< string, string > ) => void;
	isFavorite: boolean;
	onToggleFavorite: () => void;
	onDuplicate?: () => void;
	onPreview: ( doc: Document ) => void;
	onClose: () => void;
} ) {
	const [ device, setDevice ] = useState( 'desktop' );
	const names = categories
		.filter( ( { name } ) => pattern.categories.includes( name ) )
		.map( ( { label } ) => label );
	const details: [ string, ReactNode ][] = [
		[ __( 'From' ), getSourceLabel( pattern ) ],
		[ __( 'Categories' ), names.join( ', ' ) ],
		[
			__( 'Used by' ),
			pattern.isSynced && (
				<UsesOfItem { ...getUsedItem( pattern ) } limit={ 5 } />
			),
		],
		[ __( 'Blocks' ), pattern.blocks.join( ', ' ) ],
		...pattern.slots.map( ( { name, accepts } ): [ string, string ] => [
			/* translators: %s: Name of a place for blocks in a pattern. */
			sprintf( __( 'In “%s”' ), name ),
			accepts.length ? accepts.join( ', ' ) : __( 'Any block' ),
		] ),
	];
	return (
		<AdminPanel
			title={ pattern.title || __( '(no title)' ) }
			isOpen
			canClose
			onClose={ onClose }
			actions={
				<div className="admin-app__preview-actions">
					<FavoriteButton
						isFavorite={ isFavorite }
						onToggle={ onToggleFavorite }
					/>
					<div className="admin-app__devices">
						<ToggleGroupControl
							label={ __( 'Screen size' ) }
							hideLabelFromVision
							isAdaptiveWidth
							value={ device }
							onChange={ ( value ) =>
								setDevice( String( value ) )
							}
						>
							<ToggleGroupControlOptionIcon
								value="desktop"
								icon={ desktop }
								label={ __( 'Desktop' ) }
							/>
							<ToggleGroupControlOptionIcon
								value="tablet"
								icon={ tablet }
								label={ __( 'Tablet' ) }
							/>
							<ToggleGroupControlOptionIcon
								value="mobile"
								icon={ mobile }
								label={ __( 'Mobile' ) }
							/>
						</ToggleGroupControl>
					</div>
					{ pattern.editUrl ? (
						<WCButton
							size="compact"
							variant="secondary"
							href={ pattern.editUrl }
							onClick={ ( { nativeEvent }: React.MouseEvent ) =>
								openLink( nativeEvent )
							}
						>
							{ __( 'Edit' ) }
						</WCButton>
					) : (
						onDuplicate && (
							// A pattern from code can not change, but a copy can.
							<WCButton
								size="compact"
								variant="secondary"
								onClick={ onDuplicate }
							>
								{ __( 'Duplicate' ) }
							</WCButton>
						)
					) }
				</div>
			}
		>
			<div className="admin-app__canvas" data-device={ device }>
				<SiteFrame
					url={ getPreviewUrl( pattern, values ) }
					setFrame={ doNothing }
					onLoad={ onPreview }
				/>
			</div>
			<div className="admin-app__pattern-details">
				{ pattern.description && <p>{ pattern.description }</p> }
				{ pattern.options.length > 0 && (
					<div className="admin-app__pattern-controls">
						<PatternOptions
							pattern={ pattern }
							values={ values }
							onChange={ onChangeValues }
						/>
					</div>
				) }
				<dl>
					{ details.map(
						( [ label, value ] ) =>
							value && (
								<div key={ label }>
									<dt>{ label }</dt>
									<dd>{ value }</dd>
								</div>
							)
					) }
				</dl>
			</div>
		</AdminPanel>
	);
}
