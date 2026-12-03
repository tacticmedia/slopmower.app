<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Tests\Support\E2E\FullStackTestCase;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use Playwright\Network\RouteInterface;

final class PageBackgroundTest extends FullStackTestCase
{
    #[TestDox('An app page without its styles and scripts declares both colour schemes, and in $colorScheme mode its background is $background')]
    #[TestWith(['dark', 'rgb(13, 17, 23)'])]
    #[TestWith(['light', 'rgba(0, 0, 0, 0)'])]
    public function testBackgroundBeforeTheStylesLoad(string $colorScheme, string $background): void
    {
        $this->page->emulateMedia(['colorScheme' => $colorScheme]);
        $blocked = 0;
        $this->page->route('**/build-e2e/**', static function (RouteInterface $route) use (&$blocked): void {
            ++$blocked;
            $route->abort();
        });
        $this->signInAs('jan');

        $this->visit('/settings');

        $this->expect($this->page->locator('meta[name="color-scheme"]'))->toHaveAttribute('content', 'light dark');
        $this->expect($this->page->locator('html'))->toHaveCSS('background-color', $background);
        self::assertGreaterThan(0, $blocked, 'The page asks for its styles and scripts, and gets none.');
    }
}
