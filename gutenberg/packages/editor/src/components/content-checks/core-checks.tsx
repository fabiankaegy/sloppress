import type { FormEvent } from 'react';
import {
	LinkControl,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { removeFormat } from '@wordpress/rich-text';
import { Stack, TextareaControl } from '@wordpress/ui';
import { addQueryArgs, getFilename, prependHTTPS } from '@wordpress/url';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import type { BlockLayoutProblem } from '../../store/types';
import { toAttribute, toRecord } from '../collab-sidebar/utils/rich-text';
import { findUnpublishedPosts, getLinks, getUnpublishedPost } from './links';
import type {
	Block,
	ContentCheck,
	ContentCheckEditProps,
	Select,
} from './types';

/**
 * Whether the value of an attribute comes from somewhere else, such as a field.
 *
 * @param block     The block.
 * @param attribute The name of the attribute.
 * @return Whether it does.
 */
function isBound( block: Block, attribute: string ) {
	const bindings = block.attributes.metadata?.bindings;
	return !! ( bindings?.[ attribute ] || bindings?.__default );
}

// Patterns have empty images and buttons, so that people fill them.
const isPattern = ( select: Select ) =>
	select( editorStore ).getCurrentPostType() === 'wp_block';

function AlternativeText( { setAttributes }: ContentCheckEditProps ) {
	const [ alt, setAlt ] = useState( '' );
	return (
		<Stack
			direction="column"
			gap="md"
			align="start"
			render={
				<form
					onSubmit={ ( event: FormEvent ) => {
						event.preventDefault();
						setAttributes( { alt: alt.trim() } );
					} }
				/>
			}
		>
			<TextareaControl
				className="editor-content-checks__field"
				label={ __( 'Alternative text' ) }
				description={ __( 'Describe the purpose of the image.' ) }
				rows={ 3 }
				value={ alt }
				onChange={ ( event ) => setAlt( event.target.value ) }
			/>
			<WCButton
				type="submit"
				variant="primary"
				size="compact"
				accessibleWhenDisabled
				disabled={ ! alt.trim() }
			>
				{ __( 'Apply' ) }
			</WCButton>
		</Stack>
	);
}

function ButtonLink( { setAttributes }: ContentCheckEditProps ) {
	return (
		<LinkControl
			forceIsEditingLink
			settings={ [] }
			onChange={ ( { url } ) =>
				setAttributes( { url: prependHTTPS( url ?? '' ) } )
			}
		/>
	);
}

export const coreChecks: ContentCheck[] = [
	{
		name: 'core/image-file',
		blockTypes: [ 'core/image' ],
		check: ( block, select ) =>
			! block.attributes.url &&
			! block.attributes.blob &&
			! isBound( block, 'url' ) &&
			! isPattern( select ) && {
				message: __( 'This image is empty, so visitors don’t see it.' ),
				actions: [
					{
						label: __( 'Choose an image' ),
						// The block has the buttons for that.
						callback: ( { clientId }, { dispatch } ) => {
							dispatch( blockEditorStore ).selectBlock(
								clientId
							);
						},
					},
					{
						label: __( 'Remove block' ),
						callback: ( { clientId }, { dispatch } ) => {
							dispatch( blockEditorStore ).removeBlock(
								clientId
							);
						},
					},
				],
			},
	},
	{
		name: 'core/image-alt',
		blockTypes: [ 'core/image' ],
		check: ( block ) => {
			const { alt, isDecorative, url } = block.attributes;
			return (
				url &&
				! alt &&
				! isDecorative &&
				! isBound( block, 'url' ) &&
				! isBound( block, 'alt' ) && {
					message: sprintf(
						/* translators: %s: The name of a file. */
						__( '%s has no alternative text.' ),
						getFilename( url ) || __( 'This image' )
					),
					actions: [
						{
							label: __( 'Mark as decorative' ),
							callback: () => ( { alt: '', isDecorative: true } ),
						},
					],
				}
			);
		},
		edit: AlternativeText,
	},
	{
		name: 'core/button-link',
		blockTypes: [ 'core/button' ],
		check: ( block, select ) => {
			const { tagName, text, url } = block.attributes;
			const label = toRecord( text ).text.trim();
			return (
				label &&
				! url &&
				tagName !== 'button' &&
				! isBound( block, 'url' ) &&
				! isPattern( select ) && {
					message: sprintf(
						/* translators: %s: The text of a button. */
						__( 'The button “%s” has no link.' ),
						label
					),
				}
			);
		},
		edit: ButtonLink,
	},
	{
		name: 'core/unpublished-link',
		prepare: findUnpublishedPosts,
		check: ( block, select ) =>
			getLinks( block ).flatMap( ( link ) => {
				const post = getUnpublishedPost( link, select );
				if ( ! post ) {
					return [];
				}
				const title =
					decodeEntities( post.title?.rendered ?? '' ) ||
					__( '(no title)' );
				const isTrash = post.status === 'trash';
				return {
					message: isTrash
						? sprintf(
								/* translators: %s: The title of a post. */
								__(
									'This link doesn’t work, because “%s” is in the trash.'
								),
								title
							)
						: sprintf(
								/* translators: %s: The title of a post. */
								__(
									'This link doesn’t work for visitors until “%s” is published.'
								),
								title
							),
					range: link.range,
					actions: [
						...( isTrash
							? []
							: [
									{
										label: sprintf(
											/* translators: %s: The title of a post. */
											__( 'Edit “%s”' ),
											title
										),
										href: addQueryArgs( 'post.php', {
											post: post.id,
											action: 'edit',
										} ),
									},
								] ),
						{
							label: __( 'Remove link' ),
							callback: ( { attributes } ) => {
								const {
									attributeKey = 'url',
									start,
									end,
								} = link.range ?? {};
								const value = attributes[ attributeKey ];
								return {
									[ attributeKey ]: link.range
										? toAttribute(
												removeFormat(
													toRecord( value ),
													'core/link',
													start,
													end
												),
												value
											)
										: undefined,
								};
							},
						},
					],
				};
			} ),
	},
	{
		// The view with all versions finds them, because it has the blocks in each size.
		name: 'core/layout',
		prepare: ( blocks, select ) =>
			unlock( select( editorStore ) ).getLayoutProblems(),
		check: ( block, select ) =>
			(
				unlock(
					select( editorStore )
				).getLayoutProblems() as BlockLayoutProblem[]
			 )
				.filter(
					( { clientId, isInCanvas } ) =>
						isInCanvas && clientId === block.clientId
				)
				.map( ( { message } ) => ( { message } ) ),
	},
];
