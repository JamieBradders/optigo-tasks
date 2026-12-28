import { afterEach, beforeEach, expect, test, vi } from 'vitest';

/** Load the module as a build with this app name would. */
async function pageTitleWith(appName: string) {
    vi.stubEnv('VITE_APP_NAME', appName);

    return (await import('@/lib/page-title')).pageTitle;
}

beforeEach(() => {
    vi.resetModules();
});

afterEach(() => {
    vi.unstubAllEnvs();
});

test('titles end with "OptiGo Tasks" when no name is set', async () => {
    const pageTitle = await pageTitleWith('');

    expect(pageTitle('Log in')).toBe('Log in - OptiGo Tasks');
    expect(pageTitle('')).toBe('OptiGo Tasks');
});

test('titles end with the name that is set', async () => {
    const pageTitle = await pageTitleWith('The Taylors');

    expect(pageTitle('Log in')).toBe('Log in - The Taylors');
});
