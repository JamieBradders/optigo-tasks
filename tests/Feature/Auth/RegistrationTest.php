<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('home', absolute: false));
});

test('registration screen is forbidden once a user exists', function () {
    User::factory()->create();

    $response = $this->get(route('register'));

    $response->assertForbidden();
});

test('registration is forbidden once a user exists', function () {
    $existingUser = User::factory()->create();

    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertForbidden();
    $this->assertGuest();
    expect(User::pluck('id')->all())->toBe([$existingUser->id]);
});

test('open registration lets anyone register once a user exists', function () {
    config(['optigo.open_registration' => true]);
    User::factory()->create();

    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('home', absolute: false));
});

test('the login screen offers sign-up only while registration is open', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('canRegister', true));

    User::factory()->create();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('canRegister', false));
});
