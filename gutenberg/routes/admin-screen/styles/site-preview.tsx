import {
	Button as WCButton,
	MenuGroup,
	MenuItem as WCMenuItem,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
	__experimentalToggleGroupControlOptionIcon as ToggleGroupControlOptionIcon,
} from '@wordpress/components';
import { useCallback, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { check, desktop, mobile, tablet } from '@wordpress/icons';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Badge, Spinner } from '@wordpress/ui';
import type { ComponentProps } from 'react';
import { SiteFrame } from '../site-frame';
import { TitleMenu } from '../title-menu';
import type { OpenPage, PreviewKind, PreviewPage } from './types';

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
 * Reads what the page in the preview says about itself.
 *
 * @param doc The page.
 */
function readPage( doc: Document ): OpenPage | null {
	const data = doc.getElementById( 'wp-styles-preview-page' )?.textContent;
	return data ? JSON.parse( data ) : null;
}

/**
 * The name of the page in the preview, which opens a list of other ones.
 *
 * @param props
 * @param props.title  The name.
 * @param props.url    The address of the page.
 * @param props.pages  The other pages.
 * @param props.onOpen Shows a page in the preview.
 */
function PageSwitcher( {
	title,
	url,
	pages,
	onOpen,
}: {
	title: string;
	url: string;
	pages: PreviewPage[];
	onOpen: ( page: PreviewPage ) => void;
} ) {
	return (
		<TitleMenu
			title={ title }
			label={ sprintf(
				/* translators: %s: Title of a page. */
				__( 'Page in the preview: %s' ),
				title
			) }
		>
			{ ( onClose ) => (
				<MenuGroup>
					{ pages.map( ( page ) => (
						<WCMenuItem
							key={ page.url }
							role="menuitemradio"
							isSelected={ page.url === url }
							icon={ page.url === url ? check : undefined }
							info={ page.info }
							onClick={ () => {
								onOpen( page );
								onClose();
							} }
						>
							{ page.title }
						</WCMenuItem>
					) ) }
				</MenuGroup>
			) }
		</TitleMenu>
	);
}

/**
 * The panel with the site, or the Style Book.
 *
 * @param props
 * @param props.theme        The theme that this is a preview of, when it is not the active one.
 * @param props.url          The URL of the site as a preview, or null when only the Style Book works.
 * @param props.pages        The pages to pick from.
 * @param props.isStyleBook  Whether the Style Book is open.
 * @param props.onChange     Opens the Style Book or the site.
 * @param props.isReady      Whether the Style Book can show.
 * @param props.isOpen       Whether the panel shows when there is only room for one.
 * @param props.onClose      Goes back to the controls then.
 * @param props.setFrame     Gets the frame with the site.
 * @param props.setStyleBook Gets the element for the Style Book.
 */
export function SitePreview( {
	theme,
	url,
	pages,
	isStyleBook,
	onChange,
	isReady,
	isOpen,
	onClose,
	setFrame,
	setStyleBook,
}: {
	theme?: string;
	url: string | null;
	pages: PreviewPage[];
	isStyleBook: boolean;
	onChange: ( kind: PreviewKind ) => void;
	isReady: boolean;
	isOpen: boolean;
	onClose: () => void;
	setFrame: ( element: HTMLIFrameElement | null ) => void;
	setStyleBook: ( element: HTMLElement | null ) => void;
} ) {
	const [ device, setDevice ] = useState( 'desktop' );
	const [ frame, setFrameElement ] = useState< HTMLIFrameElement | null >(
		null
	);
	const ref = useCallback(
		( element: HTMLIFrameElement | null ) => {
			setFrameElement( element );
			setFrame( element );
		},
		[ setFrame ]
	);

	const [ page, setPage ] = useState< OpenPage | null >( null );
	const [ pageUrl, setPageUrl ] = useState( pages[ 0 ]?.url ?? '' );
	const onLoad = useCallback( ( doc: Document ) => {
		setPage( readPage( doc ) );
		setPageUrl( doc.URL );
	}, [] );
	const name = isStyleBook
		? __( 'Style Book' )
		: ( page?.title ?? pages[ 0 ]?.title ?? __( 'Preview' ) );

	return (
		<AdminPanel
			title={ name }
			heading={
				! isStyleBook && (
					<PageSwitcher
						title={ name }
						url={ pageUrl }
						pages={ pages }
						// The address of the frame stays the same when someone follows a link in it.
						onOpen={ ( { url: next } ) =>
							frame?.contentWindow?.location.replace( next )
						}
					/>
				)
			}
			badges={ theme && <Badge>{ theme }</Badge> }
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
								onChange( value as PreviewKind )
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
					{ ! isStyleBook && page?.editUrl && (
						<WCButton
							size="compact"
							variant="secondary"
							href={ page.editUrl }
						>
							{ page.editLabel }
						</WCButton>
					) }
				</div>
			}
		>
			<div className="admin-app__canvas" data-device={ device }>
				{ url && (
					<SiteFrame
						url={ url }
						hidden={ isStyleBook }
						setFrame={ ref }
						onLoad={ onLoad }
					/>
				) }
				{ isStyleBook && (
					<StyleBook isReady={ isReady } setRef={ setStyleBook } />
				) }
			</div>
		</AdminPanel>
	);
}
