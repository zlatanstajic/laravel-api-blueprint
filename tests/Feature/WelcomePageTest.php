<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The public welcome page must render its view.
 */
class WelcomePageTest extends TestCase
{
    /**
     * A guest request to the home page returns the welcome view.
     */
    public function test_home_page_renders_welcome_view(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertViewIs('welcome');
    }
}
