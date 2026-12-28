import { createContext, useContext } from '@wordpress/element';
import type { References } from './references';
import type { Thing } from './types';

export interface AssistantContext {
	references: References;
	/** What is open next to the text. */
	thing: Thing | null;
	open: ( thing: Thing | null ) => void;
	/** For after a click on something that goes away. */
	focusField: () => void;
}

export const Context = createContext< AssistantContext >( null! );

export interface TurnChoice {
	/** Goes on with the pages that the person has ticked. Null when nobody waits for that. */
	choose: ( ( ids: string[], total: number ) => void ) | null;
	/** The pages that the person has ticked before. Null when they did not choose. */
	chosen: string[] | null;
}

export const TurnContext = createContext< TurnChoice >( {
	choose: null,
	chosen: null,
} );

export const useAssistant = () => useContext( Context );
