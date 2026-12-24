import { usePage } from '@inertiajs/react';
import { Passkeys } from '@laravel/passkeys';
import { useIsHydrated } from '@/hooks/use-is-hydrated';
import { findPasskeyProblem } from '@/lib/passkeys';

type PasskeyAvailability = {
    isAvailable: boolean;
    problem: string | null;
};

/**
 * Whether passkeys can work on this page, and if not, why. Only the browser knows, so until the page is hydrated they are unavailable without
 * a problem to show.
 */
export function usePasskeyAvailability(): PasskeyAvailability {
    const { passkeyAddress } = usePage().props;
    const isHydrated = useIsHydrated();

    if (!isHydrated) {
        return { isAvailable: false, problem: null };
    }

    const problem = findPasskeyProblem({
        pageOrigin: window.location.origin,
        passkeyAddress,
        browserSupportsPasskeys: Passkeys.isSupported(),
    });

    return { isAvailable: problem === null, problem };
}
