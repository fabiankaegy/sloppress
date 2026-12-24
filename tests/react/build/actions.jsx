'use server';

import { Counter } from './counter';

export async function more() {
	return <Counter />;
}
