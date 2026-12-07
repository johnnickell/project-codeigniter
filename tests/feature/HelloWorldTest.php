<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Class HelloWorldTest
 */
final class HelloWorldTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function test_home_displays_the_fight_codeigniter_hello_world_message(): void
    {
        $result = $this->get('/');

        $result->assertOK();
        $result->assertSee('Fight CodeIgniter Starter', 'title');
        $result->assertSee('Fight CodeIgniter Starter', 'h1');
        $result->assertSee('Hello, world.', 'p');
    }

    public function test_home_template_renders_dynamic_text_as_text_not_markup(): void
    {
        $page = view('home', ['title' => '<b>Title</b>', 'message' => '<i>Message</i>']);

        self::assertStringContainsString('<title>&lt;b&gt;Title&lt;/b&gt;</title>', $page);
        self::assertStringContainsString('<h1>&lt;b&gt;Title&lt;/b&gt;</h1>', $page);
        self::assertStringContainsString('<p>&lt;i&gt;Message&lt;/i&gt;</p>', $page);
    }
}
