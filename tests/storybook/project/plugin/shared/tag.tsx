import type { ReactNode } from 'react';

type Tone = 'calm' | 'loud';

interface Shared {
	children: ReactNode;
}

interface TagProps extends Shared {
	tone: Tone;
	size?: 1 | 2;
	isNew?: boolean;
	names: string[];
	place: { city: string; pier?: number };
	onClick: () => void;
}

/** A short text in a color. */
export default function Tag( { children, tone, size = 1, isNew, names, place, onClick }: TagProps ) {
	return (
		<button type="button" onClick={ onClick } style={ { fontSize: `${ size }rem` } }>
			{ children } is { tone } in { place.city } with { names.join() }
			{ isNew && ', and new' }
		</button>
	);
}
