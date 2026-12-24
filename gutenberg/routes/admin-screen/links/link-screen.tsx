'use client';

import { Button as WCButton } from '@wordpress/components';
import { useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { external } from '@wordpress/icons';
import { useAdminScreen } from '@wordpress/routes-admin-app';
import {
	InputControl,
	RadioGroupControl,
	SelectControl,
	SwitchControl,
	TextareaControl,
} from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import { CANNOT_BE_UNDONE } from '../questions';
import { ValueField } from '../meta-boxes/hidden-fields';
import { MetaBoxForm } from '../meta-boxes/meta-box-form';
import { useFormValues } from '../meta-boxes/use-form-values';
import { ServerHtml } from '../server-html';
import type { ToolProps } from '../tools/types';
import { LinkCategories } from './link-categories';
import { LinkRelationship } from './link-relationship';
import type { LinkForm, LinkValues } from './types';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';

const getRatings = () =>
	Array.from( { length: 11 }, ( _, rating ) => ( {
		value: String( rating ),
		label: rating ? String( rating ) : __( 'No rating' ),
	} ) );

type Values = LinkValues & { categories: number[] };

/**
 * The form for a link.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The link.
 */
export function LinkScreen( { screen, tool }: ToolProps< LinkForm > ) {
	const { id, categories, deleteUrl, metaBoxes } = tool;
	const admin = useAdminScreen(
		useMemo(
			// The one for a new link has a button to itself.
			() =>
				id ? screen : { ...screen, links: [], primaryAction: null },
			[ id, screen ]
		)
	);
	const ref = useRef< HTMLFormElement >( null );
	const [ values, change ] = useFormValues< Values >(
		ref,
		screen,
		useMemo(
			() => ( {
				...tool.values,
				categories: ( tool.categories ?? [] )
					.filter( ( { isChecked } ) => isChecked )
					.map( ( category ) => category.id ),
			} ),
			[ tool ]
		)
	);
	const ratings = useMemo( getRatings, [] );
	const [ isDeleting, setIsDeleting ] = useState( false );

	/**
	 * Returns the props of a field with text.
	 *
	 * @param key   What it is in the values.
	 * @param name  The name in the form.
	 * @param field The ID, when it is another one.
	 */
	const getProps = (
		key: Exclude< keyof LinkValues, 'isPrivate' >,
		name: string,
		field = name
	) => ( {
		id: field,
		name,
		value: values[ key ],
		'data-admin-app-value': tool.values[ key ],
		onChange: ( {
			target,
		}: React.ChangeEvent< HTMLInputElement | HTMLTextAreaElement > ) =>
			change( { [ key ]: target.value } ),
	} );

	return (
		<>
			<MetaBoxForm
				screen={ screen }
				admin={ admin }
				formRef={ ref }
				id={ tool.formId }
				action="link.php"
				fields={ tool.fields }
				boxes={ metaBoxes }
				onSent={ () => {
					// WordPress only says it for a new one.
					if ( id ) {
						admin.showMessage( __( 'Link updated.' ) );
					}
				} }
				detailsLink={
					id > 0 && (
						<WCButton
							variant="tertiary"
							size="compact"
							icon={ external }
							iconPosition="right"
							href={ tool.values.url }
							target="_blank"
						>
							{ __( 'Visit link' ) }
						</WCButton>
					)
				}
				details={
					<>
						<div>
							<SwitchControl
								label={ __( 'Keep this link private' ) }
								checked={ values.isPrivate }
								onCheckedChange={ ( isPrivate ) =>
									change( { isPrivate } )
								}
							/>
							<ValueField
								name="link_visible"
								value={ values.isPrivate ? 'N' : '' }
								saved={ tool.values.isPrivate ? 'N' : '' }
							/>
						</div>
						{ tool.hasSubmitPart && (
							<ServerHtml
								name="submit"
								className="admin-app__side"
								html={ screen.parts?.submit ?? '' }
							/>
						) }
					</>
				}
				remove={
					deleteUrl && (
						<WCButton
							variant="tertiary"
							size="compact"
							isDestructive
							onClick={ () => setIsDeleting( true ) }
						>
							{ __( 'Delete' ) }
						</WCButton>
					)
				}
				components={ {
					linkcategorydiv: (
						<LinkCategories
							categories={ categories ?? [] }
							checked={ values.categories }
							nonce={ tool.categoryNonce }
							onChange={ ( checked ) =>
								change( { categories: checked } )
							}
						/>
					),
					linktargetdiv: (
						<>
							<RadioGroupControl
								label={ __( 'Where the link opens' ) }
								hideLabelFromVision
								value={ values.target || 'none' }
								onValueChange={ ( target ) =>
									change( {
										target: target === 'none' ? '' : target,
									} )
								}
								items={ [
									{
										value: 'none',
										label: __( 'Same window or tab' ),
									},
									{
										value: '_blank',
										label: __( 'New window or tab' ),
									},
									{
										value: '_top',
										label: __(
											'Current window or tab, without frames'
										),
									},
								] }
							/>
							<ValueField
								name="link_target"
								value={ values.target }
								saved={ tool.values.target }
							/>
						</>
					),
					linkxfndiv: (
						<LinkRelationship
							rel={ values.rel }
							saved={ tool.values.rel }
							onChange={ ( rel ) => change( { rel } ) }
						/>
					),
					linkadvanceddiv: (
						<>
							<InputControl
								label={ __( 'Image address' ) }
								maxLength={ 255 }
								{ ...getProps( 'image', 'link_image' ) }
							/>
							<InputControl
								label={ __( 'RSS address' ) }
								maxLength={ 255 }
								{ ...getProps( 'rss', 'link_rss', 'rss_uri' ) }
							/>
							<TextareaControl
								label={ __( 'Notes' ) }
								rows={ 4 }
								{ ...getProps( 'notes', 'link_notes' ) }
							/>
							<SelectControl
								className="admin-app__rating"
								label={ __( 'Rating' ) }
								items={ ratings }
								value={ ratings[ Number( values.rating ) ] }
								onValueChange={ ( rating ) =>
									change( { rating: rating?.value ?? '0' } )
								}
							/>
							<ValueField
								name="link_rating"
								value={ values.rating }
								saved={ tool.values.rating }
							/>
						</>
					),
				} }
			>
				<div className="admin-app__meta-box-fields">
					<InputControl
						label={ __( 'Name' ) }
						maxLength={ 255 }
						required
						{ ...getProps( 'name', 'link_name' ) }
					/>
					<InputControl
						label={ __( 'Web address' ) }
						description={ __( 'Start with https://' ) }
						maxLength={ 255 }
						required
						inputMode="url"
						{ ...getProps( 'url', 'link_url' ) }
					/>
					<InputControl
						label={ __( 'Description' ) }
						description={ __(
							'Themes can show it below the link, or when someone points at it.'
						) }
						maxLength={ 255 }
						{ ...getProps( 'description', 'link_description' ) }
					/>
				</div>
			</MetaBoxForm>
			{ isDeleting && deleteUrl && (
				<ConfirmDialog
					title={ __( 'Delete this link?' ) }
					label={ __( 'Delete link' ) }
					isDestructive
					text={ CANNOT_BE_UNDONE() }
					onClose={ () => setIsDeleting( false ) }
					onConfirm={ () =>
						void admin.submit( ( send ) => send( deleteUrl ) )
					}
				/>
			) }
		</>
	);
}
