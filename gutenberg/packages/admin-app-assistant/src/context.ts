import { createContext, useContext } from '@wordpress/element';
import type { References } from './references';
import type { Thing } from './types';

export interface AssistantContext {
	references: References;
	/** What is open next to the text. */
	thing: Thing | null;
	open: ( thing: Thing | null ) => void;
}

export const Context = createContext< AssistantContext >( null! );

export const useAssistant = () => useContext( Context );
