import {
	// The same label as in the real controls.
	// eslint-disable-next-line @wordpress/use-recommended-components
	BaseControl,
	ComboboxControl,
	Icon as WCIcon,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { file as fileIcon } from '@wordpress/icons';
import {
	Field,
	InputLayout,
	SearchableChipSelectControl,
	Spinner,
} from '@wordpress/ui';
import { LinkButton, toLink } from './link-button';
import type {
	Control,
	ControlConfig,
	EditProps,
	KnownItem,
	RenderProps,
} from './types';
import { Validated } from './validated';
import styles from './style.module.css';

/*
 * What the controls of this module look like before the browser has loaded them.
 *
 * A screen of the admin shows these, and PHP adds what they need to know about the value to
 * the configuration of the control. They only have small dependencies. The first use replaces
 * them with the real ones, which look the same.
 */

export type { ControlConfig, EditProps, RenderProps } from './types';

const getIds = ( value: unknown ): number[] =>
	( Array.isArray( value ) ? value : [ value ] ).filter( Boolean );

const NO_OPTIONS: { value: string; label: string }[] = [];

/**
 * Returns what PHP knows about the items in a value.
 *
 * @param config The configuration of the control.
 * @param value  The value of the field.
 */
function getItems( config: ControlConfig, value: unknown ) {
	return getIds( value ).map( ( id ): KnownItem & { id: number } => ( {
		id,
		...( config.items?.[ id ] ?? {
			/* translators: %d: The ID of an item that is not available. */
			label: sprintf( __( 'Unavailable (%d)' ), id ),
		} ),
	} ) );
}

const getKnownText = ( config: ControlConfig, value: unknown ) =>
	config.known?.find( ( text ) => text.value === value );

/**
 * Checks whether PHP added all that is needed to show a value.
 *
 * @param config The configuration of the control.
 * @param value  The value of the field.
 */
export function isKnownValue( config: ControlConfig, value: unknown ) {
	switch ( config.control ) {
		case 'link':
			return true;
		case 'richText':
			return ! value || !! getKnownText( config, value );
		default:
			return getIds( value ).every( ( id ) => config.items?.[ id ] );
	}
}

function PendingMedia( {
	config,
	field,
	data,
	validity,
	markWhenOptional,
	hideLabelFromVision,
}: EditProps< ControlConfig > ) {
	const items = getItems( config, field.getValue( { item: data } ) );
	const isMultiple = config.control === 'gallery';
	const isFile = config.control === 'file';
	const buttonText =
		field.placeholder ||
		( isMultiple ? __( 'Choose files' ) : __( 'Choose file' ) );

	// The classes are those of the control in `@wordpress/media-utils`.
	const buttons = items.map( ( { id, label, image, alt } ) => {
		const preview = image ? (
			<img
				className="media-edit__thumbnail"
				alt={ alt ?? '' }
				src={ image }
			/>
		) : (
			<WCIcon icon={ fileIcon } />
		);
		const button = (
			<div
				key={ id }
				className="media-edit__picker-button has-attachment"
				role="button"
				tabIndex={ 0 }
				aria-label={
					isFile
						? __( 'Replace' )
						: /* translators: %s: The title of the media item. */
							sprintf( __( 'Replace %s' ), label )
				}
			>
				{ isFile ? (
					<>
						{ preview }
						<span className="media-edit__filename">{ label }</span>
					</>
				) : (
					<div className="media-edit__expanded-preview">
						<div className="media-edit__expanded-preview-stack">
							{ preview }
						</div>
					</div>
				) }
			</div>
		);
		return isFile ? (
			button
		) : (
			<div
				key={ id }
				className="media-edit__expanded-item has-preview-image"
			>
				{ button }
			</div>
		);
	} );
	const placeholder = ( isMultiple || ! items.length ) && (
		<div
			className="media-edit__picker-button"
			role="button"
			tabIndex={ 0 }
			aria-label={ buttonText }
		>
			<span className="media-edit__placeholder">{ buttonText }</span>
		</div>
	);

	return (
		<Validated
			field={ field }
			validity={ validity }
			markWhenOptional={ markWhenOptional }
			hasValue={ items.length > 0 }
		>
			{ ( label ) => (
				<div
					className={
						config.control === 'image' ? styles.image : undefined
					}
				>
					<fieldset
						className="media-edit"
						aria-label={ hideLabelFromVision ? label : undefined }
					>
						<div className={ styles[ 'pending-media' ] }>
							{ ! hideLabelFromVision && (
								<BaseControl.VisualLabel
									as="legend"
									style={ { marginBottom: 0 } }
								>
									{ label }
								</BaseControl.VisualLabel>
							) }
							{ isFile ? (
								<>
									{ items.length > 0 && (
										<div className="media-edit__compact-group is-single">
											{ buttons }
										</div>
									) }
									{ placeholder }
								</>
							) : (
								<div
									className={ [
										'media-edit__expanded',
										isMultiple
											? 'is-multiple'
											: 'is-single',
										items.length ? '' : 'is-empty',
									]
										.filter( Boolean )
										.join( ' ' ) }
								>
									{ buttons }
									{ placeholder }
								</div>
							) }
							{ field.description && (
								<div className={ styles.description }>
									{ field.description }
								</div>
							) }
						</div>
					</fieldset>
				</div>
			) }
		</Validated>
	);
}

function PendingRelation( {
	config,
	field,
	data,
	validity,
	markWhenOptional,
	hideLabelFromVision,
}: EditProps< Extract< ControlConfig, { control: 'relation' } > > ) {
	const selected = getItems( config, field.getValue( { item: data } ) ).map(
		( { id, label } ) => ( { value: String( id ), label } )
	);
	const help =
		typeof field.description === 'string' ? field.description : undefined;
	return (
		<Validated
			field={ field }
			validity={ validity }
			markWhenOptional={ markWhenOptional }
			hasValue={ selected.length > 0 }
		>
			{ ( label ) =>
				config.multiple ? (
					<SearchableChipSelectControl
						label={ label }
						hideLabelFromVision={ hideLabelFromVision }
						description={ help }
						items={ NO_OPTIONS }
						value={ selected }
						emptyContent={ __( 'Loading…' ) }
					/>
				) : (
					<ComboboxControl
						label={ label }
						hideLabelFromVision={ hideLabelFromVision }
						help={ help }
						expandOnFocus={ false }
						options={ selected }
						value={ selected[ 0 ]?.value ?? null }
						onChange={ () => {} }
					/>
				)
			}
		</Validated>
	);
}

function PendingLink( {
	field,
	data,
	validity,
	markWhenOptional,
	hideLabelFromVision,
}: EditProps< ControlConfig > ) {
	const link = toLink( field.getValue( { item: data } ) );
	return (
		<Validated
			field={ field }
			validity={ validity }
			markWhenOptional={ markWhenOptional }
			hasValue={ !! link.url }
		>
			{ ( label ) => (
				<div
					role="group"
					aria-label={ label }
					className={ styles[ 'link-control' ] }
				>
					{ ! hideLabelFromVision && (
						<Field.VisualLabel>{ label }</Field.VisualLabel>
					) }
					<div className={ styles.link }>
						<LinkButton link={ link } />
					</div>
					{ field.description && (
						<div className={ styles.description }>
							{ field.description }
						</div>
					) }
				</div>
			) }
		</Validated>
	);
}

function PendingRichText( {
	config,
	field,
	data,
	validity,
	markWhenOptional,
	hideLabelFromVision,
}: EditProps< Extract< ControlConfig, { control: 'richText' } > > ) {
	const value = field.getValue( { item: data } );
	return (
		<Validated
			field={ field }
			validity={ validity }
			markWhenOptional={ markWhenOptional }
			hasValue={ !! value }
		>
			{ ( label ) => (
				<div>
					{ ! hideLabelFromVision && (
						<BaseControl.VisualLabel>
							{ label }
						</BaseControl.VisualLabel>
					) }
					<InputLayout className={ styles[ 'pending-text' ] }>
						<div className={ styles[ 'pending-toolbar' ] } />
						<div
							role="textbox"
							aria-multiline
							aria-label={ label }
							aria-placeholder={ field.placeholder || undefined }
							tabIndex={ 0 }
							// PHP removed what the control does not know.
							dangerouslySetInnerHTML={ {
								__html:
									getKnownText( config, value )?.html ||
									'&#8203;',
							} }
						/>
					</InputLayout>
					{ field.description && (
						<div className={ styles.description }>
							{ field.description }
						</div>
					) }
				</div>
			) }
		</Validated>
	);
}

const PENDING: Record< ControlConfig[ 'control' ], Control< any >[ 'Edit' ] > =
	{
		file: PendingMedia,
		gallery: PendingMedia,
		image: PendingMedia,
		link: PendingLink,
		relation: PendingRelation,
		richText: PendingRichText,
	};

/**
 * Checks whether a control is one of this module.
 *
 * @param name The name of the control.
 */
export const isPendingControl = (
	name: unknown
): name is ControlConfig[ 'control' ] =>
	typeof name === 'string' && Object.hasOwn( PENDING, name );

/**
 * A control before the real one is there.
 *
 * @param props        The props of the control.
 * @param props.isBusy Whether someone waits for the real one.
 */
export function PendingControl( {
	isBusy,
	...props
}: EditProps< ControlConfig > & { isBusy: boolean } ) {
	const Pending = PENDING[ props.config.control ];
	return (
		<div className={ styles.pending } aria-busy={ isBusy }>
			<Pending { ...props } />
			{ isBusy && (
				<span className={ styles[ 'pending-spinner' ] }>
					<Spinner />
				</span>
			) }
		</div>
	);
}

/**
 * The value of a control, from what PHP knows about it.
 *
 * @param props
 * @param props.config The configuration of the control.
 * @param props.item   The item.
 * @param props.field  The field.
 */
export function KnownValue( {
	config,
	item,
	field,
}: RenderProps< ControlConfig > ) {
	const value = field.getValue( { item } );
	if ( config.control === 'link' ) {
		const { title, url } = toLink( value );
		return title || url || null;
	}
	if ( config.control === 'richText' ) {
		return getKnownText( config, value )?.text || null;
	}
	const items = getItems( config, value );
	if ( config.control === 'image' || config.control === 'gallery' ) {
		return (
			<span className={ styles.thumbnails }>
				{ items.map( ( { id, image, alt } ) => (
					<img
						key={ id }
						className={ styles.thumbnail }
						src={ image }
						alt={ alt ?? '' }
					/>
				) ) }
			</span>
		);
	}
	return items.map( ( { label } ) => label ).join( ', ' );
}
