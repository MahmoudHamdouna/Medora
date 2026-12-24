<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\TestCase;

class DeploymentTest extends TestCase
{
    public function test_health_check_identifies_the_release_without_a_session(): void
    {
        config(['app.revision' => str_repeat('a', 40)]);

        $this->getJson('/up')
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertExactJson(['status' => 'ok', 'revision' => str_repeat('a', 40)]);
    }
}
