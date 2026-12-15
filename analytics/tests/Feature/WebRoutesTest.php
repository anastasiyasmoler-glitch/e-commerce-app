<?php

namespace Tests\Feature;

use Tests\TestCase;

class WebRoutesTest extends TestCase
{
    public function test_root_redirects_to_docs(): void
    {
        $this->get('/')->assertRedirect('/docs');
    }

    public function test_docs_index_is_available(): void
    {
        $this->get('/docs')->assertOk();
    }
}
