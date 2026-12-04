<?php

test('the root url shows the public landing page', function () {
    $response = $this->get(route('landing'));

    $response->assertOk();
});
