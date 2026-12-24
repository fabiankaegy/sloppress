import { count, increase } from './shared.mjs';

console.log( 'later', count );
export const value = { count };
export default () => increase( 10 );
