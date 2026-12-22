<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Roles, master data and localities are part of the application, so every test has them. */
    protected bool $seed = true;
}
