<?php

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;

/**
 * Get the app's settings as they would be read with only these environment variables set.
 *
 * @param  array<string, string>  $environment
 * @return array<string, mixed>
 */
function appConfigWith(array $environment): array
{
    $original = $_SERVER;

    try {
        $_SERVER = [...$_SERVER, 'APP_KEY' => '', 'APP_SECRET_SEED' => '', 'APP_PREVIOUS_KEYS' => '', ...$environment];

        return require config_path('app.php');
    } finally {
        $_SERVER = $original;
    }
}

test('the key derived from a seed never changes', function () {
    // Every install that uses a seed depends on this exact result, so it must not be updated to match new code. See ADR 0003.
    // printf %s 'optigo-tasks-test-seed' | openssl dgst -sha256 -binary | openssl base64
    expect(appConfigWith(['APP_SECRET_SEED' => 'optigo-tasks-test-seed'])['key'])
        ->toBe('base64:HYdFS0+wRhZrLovLvn4vQIInSI3kfALm3G0SqXJlRVQ=');
});

test('different seeds give different keys', function () {
    expect(appConfigWith(['APP_SECRET_SEED' => 'one'])['key'])
        ->not->toBe(appConfigWith(['APP_SECRET_SEED' => 'another'])['key']);
});

test('a derived key fits the cipher', function () {
    $config = appConfigWith(['APP_SECRET_SEED' => 'optigo-tasks-test-seed']);
    $key = base64_decode(substr($config['key'], strlen('base64:')), strict: true);

    expect(Encrypter::supported($key, $config['cipher']))->toBeTrue();
});

test('an explicit key wins over a seed', function () {
    expect(appConfigWith(['APP_KEY' => 'base64:explicit', 'APP_SECRET_SEED' => 'optigo-tasks-test-seed'])['key'])
        ->toBe('base64:explicit');
});

test('no key is made up when there is neither a key nor a seed', function () {
    expect(appConfigWith([])['key'])->toBeEmpty();
});

test('data encrypted with a previous key can still be read after changing to a seed', function () {
    $oldKey = Encrypter::generateKey('AES-256-CBC');
    $secret = (new Encrypter($oldKey, 'AES-256-CBC'))->encrypt('a two-factor secret');

    config(['app' => appConfigWith([
        'APP_SECRET_SEED' => 'optigo-tasks-test-seed',
        'APP_PREVIOUS_KEYS' => 'base64:'.base64_encode($oldKey),
    ])]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstances();

    expect(Crypt::decrypt($secret))->toBe('a two-factor secret');
});
