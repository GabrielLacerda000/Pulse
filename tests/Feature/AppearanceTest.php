<?php

test('the light theme is the default when no appearance was chosen', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertViewHas('appearance', 'light')
        ->assertDontSee('class="dark"', false);
});

test('a saved dark appearance is still respected', function () {
    $this->withUnencryptedCookie('appearance', 'dark')
        ->get(route('home'))
        ->assertOk()
        ->assertViewHas('appearance', 'dark')
        ->assertSee('class="dark"', false);
});
