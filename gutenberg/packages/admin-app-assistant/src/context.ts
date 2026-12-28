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

/** Goes on with the pages that the person has ticked. Null when nobody waits for that. */
export const TurnContext = createContext<
	( ( ids: string[] ) => void ) | null
>( null );

export const useAssistant = () => useContext( Context );
