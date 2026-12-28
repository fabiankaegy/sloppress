import clsx from 'clsx';
import type { ChangeRowProps } from './types';
import styles from './style.module.css';

/**
 * One change in a list: what it is about, what changes, and then who did it and when.
 *
 * All of the row opens it, and only its title is the link or the button.
 *
 * @param props           The props.
 * @param props.title     What it is about.
 * @param props.href      Where it leads to.
 * @param props.onOpen    Opens it next to the list.
 * @param props.isCurrent Whether it is open.
 * @param props.state     A word for the state.
 * @param props.what      What kind of change it is.
 * @param props.from      Who did it.
 * @param props.time      When.
 * @param props.children  What changes.
 * @param props.note      What to know before somebody decides.
 * @param props.actions   What one click can finish.
 * @param props.isInText  Whether it stands on its own in a text.
 */
export function ChangeRow( {
	title,
	href,
	onOpen,
	isCurrent = false,
	state,
	what,
	from,
	time,
	children,
	note,
	actions,
	isInText = false,
}: ChangeRowProps ) {
	// The text around it says who did it.
	const [ first, ...others ] = (
		isInText ? [ state, what, from, time ] : [ from, time ]
	).filter( Boolean );
	let name = <bdi>{ title }</bdi>;
	if ( href ) {
		name = (
			<a className={ styles.link } href={ href }>
				<bdi>{ title }</bdi>
			</a>
		);
	} else if ( onOpen ) {
		name = (
			<button
				type="button"
				className={ styles.link }
				aria-current={ isCurrent || undefined }
				onClick={ onOpen }
			>
				<bdi>{ title }</bdi>
			</button>
		);
	}
	return (
		<article
			className={ clsx(
				styles.row,
				isCurrent && styles[ 'is-current' ],
				isInText && styles[ 'is-in-text' ]
			) }
		>
			<div className={ styles.top }>
				<h3 className={ styles.title }>{ name }</h3>
				{ state && ! isInText && (
					<span className={ styles.small }>{ state }</span>
				) }
			</div>
			{ children && <div className={ styles.content }>{ children }</div> }
			{ note && <p className={ styles.note }>{ note }</p> }
			{ ( first || actions ) && (
				<div className={ styles.end }>
					<span className={ clsx( styles.small, styles.by ) }>
						<span
							dir="auto"
							className={ styles.from }
							title={ first }
						>
							{ first }
						</span>
						{ others.map( ( other ) => (
							<span key={ other } className={ styles.time }>
								<bdi>{ other }</bdi>
							</span>
						) ) }
					</span>
					{ actions && (
						<span className={ styles.actions }>{ actions }</span>
					) }
				</div>
			) }
		</article>
	);
}
