<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LegionHQ\LaravelPayrex\Testing\InteractsWithPayrex;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithPayrex;
}
