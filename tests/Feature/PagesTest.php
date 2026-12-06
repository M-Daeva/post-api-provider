<?php

test('marketing pages render', function (string $url) {
    $this->get($url)->assertOk();
})->with([
    '/',
    '/pricing',
    '/docs',
    '/docs/api',
]);
