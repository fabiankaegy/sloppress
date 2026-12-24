import clsx from 'clsx';
import deprecated from '@wordpress/deprecated';
import { Children, Fragment, forwardRef, isValidElement } from 'react';
import Icon from '../icon/index.mjs';
import { positionToPlacement } from '../popover/utils.mjs';
import Tooltip from '../tooltip/index.mjs';
import { VisuallyHidden } from '../visually-hidden/index.mjs';

/* The original copies its props four times. */

const hasContent = ( children ) =>
	Children.toArray( children ).some( ( child ) => {
		if ( ! isValidElement( child ) ) {
			return child !== '';
		}
		return child.type === Fragment ? hasContent( child.props.children ) : child.props.className !== 'components-tooltip';
	} );

/** The number of buttons so far, which is in the ID of a description. */
let count = 0;

export const Button = forwardRef( function Button( props, ref ) {
	const {
		__experimentalIsFocusable,
		__next40pxDefaultSize,
		accessibleWhenDisabled,
		isBusy,
		isDefault,
		isDestructive,
		isLink,
		isPressed,
		isPrimary,
		isSecondary,
		isSmall,
		isTertiary,
		className,
		describedBy,
		description: ownDescription,
		disabled,
		href,
		icon,
		iconPosition = 'left',
		iconSize,
		label,
		shortcut,
		showTooltip,
		size,
		target,
		text,
		tooltipPosition,
		variant,
		children,
		...otherProps
	} = props;
	const id = `components-button__description-${ count++ }`;
	const description = 'description' in props ? ownDescription : describedBy;
	const pressed = 'aria-pressed' in props ? props[ 'aria-pressed' ] : isPressed;
	const isAccessible = 'accessibleWhenDisabled' in props ? accessibleWhenDisabled : __experimentalIsFocusable;
	const style = variant ?? ( isPrimary ? 'primary' : isTertiary ? 'tertiary' : isSecondary || isDefault ? 'secondary' : isLink ? 'link' : undefined );
	const isLinkTag = href !== undefined && ! disabled;
	if ( isDefault ) {
		deprecated( 'wp.components.Button `isDefault` prop', { since: '5.4', alternative: 'variant="secondary"' } );
	}

	let classes = className ? clsx( 'components-button', className ) : 'components-button';
	if ( __next40pxDefaultSize ) {
		classes += ' is-next-40px-default-size';
	}
	if ( style === 'secondary' || style === 'primary' ) {
		classes += ` is-${ style }`;
	}
	if ( size === 'compact' ) {
		classes += ' is-compact';
	} else if ( size === 'small' || ( isSmall && ( size ?? null ) === null ) ) {
		classes += ' is-small';
	}
	if ( style === 'tertiary' ) {
		classes += ' is-tertiary';
	}
	if ( pressed === true || pressed === 'true' || pressed === 'mixed' ) {
		classes += pressed === 'mixed' ? ' is-pressed is-pressed-mixed' : ' is-pressed';
	}
	if ( isBusy ) {
		classes += ' is-busy';
	}
	if ( style === 'link' ) {
		classes += ' is-link';
	}
	if ( isDestructive ) {
		classes += ' is-destructive';
	}
	if ( icon ) {
		classes += text || hasContent( children ) ? ' has-text has-icon' : ' has-icon';
	}
	if ( iconPosition === 'right' ) {
		classes += ' has-icon-right';
	}

	const Tag = isLinkTag ? 'a' : 'button';
	const attributes = isLinkTag
		? { href, target }
		: { type: 'button', disabled: disabled && ! isAccessible, 'aria-checked': props[ 'aria-checked' ], 'aria-pressed': pressed, 'aria-selected': props[ 'aria-selected' ] };
	if ( disabled && isAccessible ) {
		attributes[ 'aria-disabled' ] = true;
	}
	delete otherProps[ 'aria-checked' ];
	delete otherProps[ 'aria-pressed' ];
	delete otherProps[ 'aria-selected' ];
	Object.assign( attributes, otherProps );
	attributes.className = classes;
	attributes[ 'aria-label' ] = otherProps[ 'aria-label' ] || label;
	attributes[ 'aria-describedby' ] = otherProps[ 'aria-describedby' ] || ( description ? id : undefined );
	attributes.ref = ref;

	const image = icon && <Icon icon={ icon } size={ iconSize } />;
	const element = (
		<Tag { ...attributes }>
			{ iconPosition === 'left' && image }
			{ text && <>{ text }</> }
			{ children }
			{ iconPosition === 'right' && image }
		</Tag>
	);
	const hasTooltip = ( isLinkTag || ! disabled || isAccessible ) && ( ( showTooltip && label ) || shortcut || ( label && ! children?.length && showTooltip !== false ) );
	const tooltip = hasTooltip ? { text: children?.length && description ? description : label, shortcut, placement: tooltipPosition && positionToPlacement( tooltipPosition ) } : {};
	return (
		<>
			<Tooltip { ...tooltip }>{ element }</Tooltip>
			{ description && (
				<VisuallyHidden>
					<span id={ description ? id : undefined }>{ description }</span>
				</VisuallyHidden>
			) }
		</>
	);
} );

export default Button;
