import { CopyButton } from './copy-button';
import './style.css';

/** Goes around the code block of WordPress. The block itself stays as it is. */
export default function CopyCode( { children } ) {
	return (
		<div className="react-demo-code">
			{ children }
			<CopyButton />
		</div>
	);
}
