<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApplicationBootstrapTest extends TestCase
{
    public function test_the_homepage_renders_the_vue_mount_point(): void
    {
        $this->withoutVite()
            ->get('/')
            ->assertOk()
            ->assertSee('<div id="app"></div>', escape: false);
    }

    public function test_the_vue_status_endpoint_returns_json(): void
    {
        $this->getJson('/api/status')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }
}
