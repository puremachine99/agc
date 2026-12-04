<?php

test('db:backup refuses a database that is not mysql or mariadb', function () {
    // The test suite runs on in-memory sqlite.
    $this->artisan('db:backup')
        ->expectsOutputToContain('only supports MySQL/MariaDB')
        ->assertFailed();
});
