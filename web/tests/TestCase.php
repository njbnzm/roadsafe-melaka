<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** User IDs are IC numbers, so tests look them up by the dummy account's email prefix, e.g. uid('aiman.police'). */
    protected function uid(string $emailPrefix): string
    {
        return \App\Models\User::where('email', "{$emailPrefix}@example.com")->value('user_id');
    }
}
