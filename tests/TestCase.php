<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function asUser(User $user): static
    {
        app('auth')->forgetGuards();

        return $this->withToken(
            $user->createToken('feature-test', ['*'])->plainTextToken
        );
    }
}
