import { Command } from 'cmdk';
import clsx from 'clsx';
import type { MouseEvent } from 'react';
import { isValidElement } from '@wordpress/element';
import { Icon as WCIcon, TextHighlight } from '@wordpress/components';
import type { IconType } from '@wordpress/components';
import { arrowRight } from '@wordpress/icons';
import { isDestructive } from '../utils/arrange';
import type { CommandItemProps } from './palette-types';

/**
 * Whether `Icon` can render the value. Plugins in plain JS may still pass dashicon names
 * or components, so this accepts more than the `icon` type.
 *
 * @param icon Value to check.
 *
 * @return Whether the value is a renderable icon.
 */
function isValidIcon( icon: unknown ): icon is IconType {
	return (
		( typeof icon === 'string' && icon !== '' ) ||
		typeof icon === 'function' ||
		isValidElement( icon )
	);
}

/** Leaves clicks that open a new tab to the browser, and all others to the palette. */
function onLinkClick( event: MouseEvent ) {
	if ( event.metaKey || event.ctrlKey || event.shiftKey ) {
		event.stopPropagation();
	} else {
		event.preventDefault();
	}
}

/**
 * One row of the palette.
 *
 * @param props See `CommandItemProps`.
 */
export function CommandItem( props: CommandItemProps ) {
	const { command, search, value, onSelect } = props;
	const { label, path, kind, url, image, category } = command;
	// Going somewhere looks the same everywhere, so these commands need no icon of their own.
	const fallbackIcon = category === 'view' ? arrowRight : undefined;
	const icon = isValidIcon( command.icon ) ? command.icon : fallbackIcon;

	const content = (
		<>
			{ image ? (
				<img
					className="commands-command-menu__item-image"
					src={ image }
					alt=""
				/>
			) : (
				icon && <WCIcon icon={ icon } size={ 24 } />
			) }
			<span className="commands-command-menu__item-label">
				<TextHighlight text={ label } highlight={ search } />
			</span>
			{ path && (
				<span className="commands-command-menu__item-detail">
					{ path }
				</span>
			) }
			{ kind && (
				<span className="commands-command-menu__item-detail is-kind">
					{ kind }
				</span>
			) }
		</>
	);
	const className = clsx( 'commands-command-menu__item', {
		'has-icon': !! icon || !! image,
		'is-destructive': isDestructive( command ),
	} );
	return (
		<Command.Item value={ value } onSelect={ onSelect }>
			{ url ? (
				<a
					href={ url }
					// The focus stays in the search field.
					tabIndex={ -1 }
					onClick={ onLinkClick }
					className={ className }
				>
					{ content }
				</a>
			) : (
				<div className={ className }>{ content }</div>
			) }
		</Command.Item>
	);
}
