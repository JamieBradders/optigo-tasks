<?php

/**
 * Get the passkey settings as they would be for an install set up for the given address.
 *
 * @return array<string, mixed>
 */
function passkeySettingsFor(string $appUrl): array
{
    config(['app.url' => $appUrl]);

    return (require config_path('fortify.php'))['passkeys'];
}

test('passkeys belong to the address the app is set up for, written as browsers write it', function () {
    expect(passkeySettingsFor('HTTPS://Umbrel.local:8462'))->toMatchArray([
        'relying_party_id' => 'umbrel.local',
        'allowed_origins' => ['https://umbrel.local:8462'],
    ]);
});
