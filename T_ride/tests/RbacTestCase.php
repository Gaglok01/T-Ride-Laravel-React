<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

abstract class RbacTestCase extends TestCase
{
    use DatabaseTransactions;
}
