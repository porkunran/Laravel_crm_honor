<?php

test('a field is checked when the person leaves it, before saving', function () {
    $this->actingAs(executive());

    visit('/leads/new')->resize(1440, 900)->fill('#f-email', 'not-an-email')->keys('#f-email', 'Tab')->assertSee('name@example.com')->assertNoSmoke();
});
