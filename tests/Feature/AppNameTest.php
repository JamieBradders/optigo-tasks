<?php

test('pages are titled "OptiGo Tasks" when no name is set', function () {
    config(['app.name' => appConfigWith(['APP_NAME' => ''])['name']]);

    $response = $this->get(route('register'));

    $response->assertOk()->assertSee('>OptiGo Tasks</title>', escape: false);
});

test('pages are titled with the name that is set', function () {
    config(['app.name' => appConfigWith(['APP_NAME' => 'The Taylors'])['name']]);

    $response = $this->get(route('register'));

    $response->assertOk()->assertSee('>The Taylors</title>', escape: false);
});
