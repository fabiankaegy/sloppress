/** Adds the position of the focal point. It is the same in the editor and on the site. */
export const imageStyle = ( image, style, hasFocalPoint ) => {
	const { x, y } = ( hasFocalPoint && image?.focalPoint ) || {};
	return x === undefined ? style : { ...style, objectPosition: `${ Math.round( x * 100 ) }% ${ Math.round( y * 100 ) }%` };
};
