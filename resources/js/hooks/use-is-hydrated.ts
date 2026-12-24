import { useSyncExternalStore } from 'react';

const neverChanges = (): (() => void) => () => {};

/**
 * Whether the page has taken over from the HTML the server drew. Anything only the browser knows, such as what it remembers from before a
 * reload, must wait for this. React expects its first render to match the server's, and does not correct what differs.
 */
export function useIsHydrated(): boolean {
    return useSyncExternalStore(
        neverChanges,
        () => true,
        () => false,
    );
}
