import { Link, Text } from '@wordpress/ui';
import { useId } from '@wordpress/element';
import styles from './style.module.css';
import type { LayoutLink } from './types';

/**
 * A text that ends with a link to more information.
 *
 * @param props
 * @param props.text The text.
 * @param props.link The link.
 */
export function Description( {
	text,
	link,
}: {
	text?: string;
	link?: LayoutLink;
} ) {
	return (
		<>
			{ text }
			{ text && link && ' ' }
			{ link && (
				<Link href={ link.url } openInNewTab>
					{ link.text }
				</Link>
			) }
		</>
	);
}

/**
 * A part of a screen: what it is about on the left, and its fields on the right.
 *
 * @param props
 * @param props.title       The title.
 * @param props.description What the section is for.
 * @param props.children    The fields.
 */
export function Section( {
	title,
	description,
	children,
}: {
	title?: string;
	description?: React.ReactNode;
	children: React.ReactNode;
} ) {
	const id = useId();
	return (
		<section
			className={ styles.section }
			aria-labelledby={ title ? id : undefined }
		>
			<div>
				{ title && (
					<Text
						id={ id }
						variant="heading-md"
						render={
							<h2 className={ styles[ 'section-title' ] } />
						}
					>
						{ title }
					</Text>
				) }
				{ description && (
					<div className={ styles[ 'section-description' ] }>
						{ description }
					</div>
				) }
			</div>
			<div className={ styles[ 'section-fields' ] }>{ children }</div>
		</section>
	);
}
