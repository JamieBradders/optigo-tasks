/** Matches the host of a URL when it is an IP address. Browsers write IPv6 addresses in brackets, and every form of IPv4 as four numbers. */
const IP_ADDRESS = /^(\[.*\]|\d+\.\d+\.\d+\.\d+)$/;

/**
 * Explain why passkeys cannot work on a page, or return null when they can.
 *
 * A passkey belongs to one address, the one the app is set up for, and browsers allow only a domain name over HTTPS, or localhost. Problems
 * with that address come first, because opening the page elsewhere or in another browser would not solve them.
 */
export function findPasskeyProblem({
    pageOrigin,
    passkeyAddress,
    browserSupportsPasskeys,
}: {
    pageOrigin: string;
    passkeyAddress: string;
    browserSupportsPasskeys: boolean;
}): string | null {
    if (!/^https?:/i.test(passkeyAddress) || !URL.canParse(passkeyAddress)) {
        return 'Passkeys need this app to be set up with its full address, starting with https://.';
    }

    const { origin, protocol, hostname } = new URL(passkeyAddress);

    if (IP_ADDRESS.test(hostname)) {
        return `Passkeys need a domain name and HTTPS, but this app is set up for ${origin}.`;
    }

    if (protocol !== 'https:' && !isLocalhost(hostname)) {
        return `Passkeys need HTTPS, but this app is set up for ${origin}.`;
    }

    if (pageOrigin !== origin) {
        return `Passkeys only work at ${origin}.`;
    }

    if (!browserSupportsPasskeys) {
        return 'This browser does not support passkeys.';
    }

    return null;
}

function isLocalhost(hostname: string): boolean {
    return hostname === 'localhost' || hostname.endsWith('.localhost');
}
