<?php

use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Make the requests that follow reach the app as they do when someone visits https://umbrel.local:8462 and a proxy passes the request on
 * over plain HTTP to http://10.21.0.5:8080.
 */
function throughProxy(string $proxy = '10.21.0.2'): TestCase
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $proxy])
        ->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'umbrel.local:8462',
            'X-Forwarded-For' => '192.168.1.20',
        ]);
}

function sessionCookieIsSecure(TestResponse $response): bool
{
    return $response->getCookie(config('session.cookie'), decrypt: false)->isSecure();
}

test('behind a trusted proxy, page assets use the address the visitor opened', function () {
    config(['trustedproxy.proxies' => '10.21.0.0/16']);

    $response = throughProxy()->get('http://10.21.0.5:8080/login');

    $response->assertOk()
        ->assertSee('https://umbrel.local:8462/build/assets/', escape: false)
        ->assertDontSee('http://10.21.0.5:8080', escape: false);
});

test('behind a trusted proxy, signing in redirects to the address the visitor opened and sets a secure cookie', function () {
    config(['trustedproxy.proxies' => '10.21.0.0/16']);
    $user = User::factory()->create();

    $response = throughProxy()->post('http://10.21.0.5:8080/login', ['email' => $user->email, 'password' => 'password']);

    $response->assertRedirect('https://umbrel.local:8462');
    $this->assertAuthenticatedAs($user);
    expect(sessionCookieIsSecure($response))->toBeTrue();
});

test('behind a trusted proxy, invitation links use the address the visitor opened', function () {
    config(['trustedproxy.proxies' => '10.21.0.0/16']);
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->hasAttached($owner, [], 'members')->create(['key' => 'OPT']);
    $invitation = Invitation::factory()->for($project)->create();
    $this->actingAs($owner);

    $response = throughProxy()->get('http://10.21.0.5:8080/projects/OPT/settings/members');

    $response->assertInertia(fn (Assert $page) => $page
        ->where('invitations.0.url', "https://umbrel.local:8462/invitations/{$invitation->token}")
    );
});

test('behind a trusted proxy, invitation emails link to the address the visitor opened', function () {
    config(['trustedproxy.proxies' => '10.21.0.0/16']);
    $owner = User::factory()->create();
    Project::factory()->for($owner, 'owner')->hasAttached($owner, [], 'members')->create(['key' => 'OPT']);
    $this->actingAs($owner);

    throughProxy()->post('http://10.21.0.5:8080/projects/OPT/invitations', ['email' => 'ada@example.com']);

    $email = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($email->getHtmlBody())->toContain('https://umbrel.local:8462/invitations/'.Invitation::sole()->token);
});

test('a trusted proxy may be any of several addresses or ranges', function (string $proxy) {
    config(['trustedproxy.proxies' => '10.21.0.0/16, 192.168.1.5,fd00::/8']);

    $response = throughProxy($proxy)->get('http://10.21.0.5:8080/login');

    $response->assertSee('https://umbrel.local:8462/build/assets/', escape: false);
})->with([
    'in an IPv4 range' => '10.21.0.2',
    'a single address' => '192.168.1.5',
    'in an IPv6 range' => 'fd00::2',
]);

test('headers that proxies such as Umbrel pass on from the visitor are ignored', function (string $header, string $value) {
    config(['trustedproxy.proxies' => '10.21.0.0/16']);

    $response = throughProxy()->withHeader($header, $value)->get('http://10.21.0.5:8080/login');

    $response->assertOk()->assertSee('https://umbrel.local:8462/build/assets/', escape: false);
})->with([
    'port' => ['X-Forwarded-Port', '9999'],
    'path prefix' => ['X-Forwarded-Prefix', '/evil'],
]);

test('what an untrusted proxy says about the visitor is ignored', function () {
    config(['trustedproxy.proxies' => '192.168.1.5']);

    $response = throughProxy()->get('http://10.21.0.5:8080/login');

    $response->assertOk()
        ->assertSee('http://10.21.0.5:8080/build/assets/', escape: false)
        ->assertDontSee('umbrel.local', escape: false);
    expect(sessionCookieIsSecure($response))->toBeFalse();
});

test('no proxy is trusted unless one is named', function () {
    $response = throughProxy()->get('http://10.21.0.5:8080/login');

    $response->assertOk()
        ->assertSee('http://10.21.0.5:8080/build/assets/', escape: false)
        ->assertDontSee('umbrel.local', escape: false);
    expect(sessionCookieIsSecure($response))->toBeFalse();
});

test('signing in works over plain http without a proxy', function () {
    $user = User::factory()->create();

    $response = $this->post('http://umbrel.local:1234/login', ['email' => $user->email, 'password' => 'password']);

    $response->assertRedirect('http://umbrel.local:1234');
    $this->assertAuthenticatedAs($user);
    expect(sessionCookieIsSecure($response))->toBeFalse();
});
