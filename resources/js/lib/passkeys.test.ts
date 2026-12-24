import { expect, test } from 'vitest';
import { findPasskeyProblem } from '@/lib/passkeys';

const TASKS = 'https://tasks.example.com';

/** Find the problem on a page, in a browser that supports passkeys unless told otherwise. */
function problemAt(
    pageOrigin: string,
    passkeyAddress: string,
    browserSupportsPasskeys = true,
): string | null {
    return findPasskeyProblem({
        pageOrigin,
        passkeyAddress,
        browserSupportsPasskeys,
    });
}

// oxfmt-ignore
test.each([
    ['over HTTPS', TASKS, TASKS],
    ['on a custom port', 'https://umbrel.local:8462', 'https://umbrel.local:8462'],
    ['when the set-up address ends in a slash or names the usual port', TASKS, 'https://tasks.example.com:443/'],
    ['on localhost, even over plain HTTP', 'http://localhost:8080', 'http://localhost:8080'],
])('passkeys work %s', (_case, pageOrigin, passkeyAddress) => {
    expect(problemAt(pageOrigin, passkeyAddress)).toBeNull();
});

test.each([
    ['host', 'https://umbrel.local'],
    ['port', 'https://tasks.example.com:8462'],
    ['scheme', 'http://tasks.example.com'],
])(
    'passkeys do not work on a page with a different %s',
    (_part, pageOrigin) => {
        expect(problemAt(pageOrigin, TASKS)).toBe(
            'Passkeys only work at https://tasks.example.com.',
        );
    },
);

test('passkeys do not work when the app is set up for plain HTTP', () => {
    expect(
        problemAt('http://umbrel.local:8080', 'http://umbrel.local:8080'),
    ).toBe(
        'Passkeys need HTTPS, but this app is set up for http://umbrel.local:8080.',
    );
});

test.each([
    'http://192.168.1.20:8080',
    'https://192.168.1.20:8080',
    'https://[fd00::2]:8080',
])(
    'passkeys do not work when the app is set up for an IP address: %s',
    (address) => {
        expect(problemAt(address, address)).toBe(
            `Passkeys need a domain name and HTTPS, but this app is set up for ${address}.`,
        );
    },
);

test.each(['', 'umbrel.local', 'localhost:8000'])(
    'passkeys do not work when the set-up address is not a full one: "%s"',
    (passkeyAddress) => {
        expect(problemAt(TASKS, passkeyAddress)).toBe(
            'Passkeys need this app to be set up with its full address, starting with https://.',
        );
    },
);

test('passkeys do not work in a browser without support for them', () => {
    expect(problemAt(TASKS, TASKS, false)).toBe(
        'This browser does not support passkeys.',
    );
});
