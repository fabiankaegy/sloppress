import type { Extended } from './types';

export function Crane( props: Extended< { height: number }, 'div' > ) {
	return <div { ...props }>{ props.height } meters</div>;
}
