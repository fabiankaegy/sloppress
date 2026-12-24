import {
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
	__experimentalToggleGroupControlOptionIcon as ToggleGroupControlOptionIcon,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { desktop, mobile, tablet } from '@wordpress/icons';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Spinner } from '@wordpress/ui';
import type { ComponentProps } from 'react';
import { SiteFrame } from '../site-frame';

/**
 * Where the scripts of the editor put the Style Book.
 *
 * @param props
 * @param props.isReady Whether they are there.
 * @param props.setRef  Gets the element.
 */
function StyleBook( {
	isReady,
	setRef,
}: {
	isReady: boolean;
	setRef: ( element: HTMLElement | null ) => void;
} ) {
	return (
		<div ref={ setRef } className="admin-app__style-book">
			{ ! isReady && <Spinner /> }
		</div>
	);
}

/** The only preview of a classic theme. */
export const StyleBookPreview = (
	props: ComponentProps< typeof StyleBook >
) => (
	<div className="admin-app__canvas" data-device="desktop">
		<StyleBook { ...props } />
	</div>
);

/**
 * The panel with the site, or the Style Book.
 *
 * @param props
 * @param props.title        What the preview is of, when it is not the site as it is.
 * @param props.url          The URL of the site as a preview, or null when only the Style Book works.
 * @param props.isStyleBook  Whether the Style Book is open.
 * @param props.onChange     Opens the Style Book or the site.
 * @param props.isReady      Whether the Style Book can show.
 * @param props.isOpen       Whether the panel shows when there is only room for one.
 * @param props.onClose      Goes back to the controls then.
 * @param props.setFrame     Gets the frame with the site.
 * @param props.setStyleBook Gets the element for the Style Book.
 */
export function SitePreview( {
	title = __( 'Preview' ),
	url,
	isStyleBook,
	onChange,
	isReady,
	isOpen,
	onClose,
	setFrame,
	setStyleBook,
}: {
	title?: string;
	url: string | null;
	isStyleBook: boolean;
	onChange: ( isStyleBook: boolean ) => void;
	isReady: boolean;
	isOpen: boolean;
	onClose: () => void;
	setFrame: ( element: HTMLIFrameElement | null ) => void;
	setStyleBook: ( element: HTMLElement | null ) => void;
} ) {
	const [ device, setDevice ] = useState( 'desktop' );

	return (
		<AdminPanel
			title={ title }
			isOpen={ isOpen }
			onClose={ onClose }
			actions={
				<div className="admin-app__preview-actions">
					{ url && (
						<ToggleGroupControl
							label={ __( 'Preview' ) }
							hideLabelFromVision
							isAdaptiveWidth
							value={ isStyleBook ? 'stylebook' : 'site' }
							onChange={ ( value ) =>
								onChange( value === 'stylebook' )
							}
						>
							<ToggleGroupControlOption
								value="site"
								label={ __( 'Site' ) }
							/>
							<ToggleGroupControlOption
								value="stylebook"
								label={ __( 'Style Book' ) }
							/>
						</ToggleGroupControl>
					) }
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
				</div>
			}
		>
			<div className="admin-app__canvas" data-device={ device }>
				{ url && (
					<SiteFrame
						url={ url }
						hidden={ isStyleBook }
						setFrame={ setFrame }
					/>
				) }
				{ isStyleBook && (
					<StyleBook isReady={ isReady } setRef={ setStyleBook } />
				) }
			</div>
		</AdminPanel>
	);
}
