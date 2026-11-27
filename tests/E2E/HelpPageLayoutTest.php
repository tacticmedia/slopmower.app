<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Tests\Support\E2E\FullStackTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class HelpPageLayoutTest extends FullStackTestCase
{
    private const int PHONE_WIDTH_PX = 320;

    #[TestDox('At 320 px, a help page does not scroll sideways, and its header keeps the full labels')]
    public function testHeaderFitsAPhoneWidth(): void
    {
        $this->page->setViewportSize(self::PHONE_WIDTH_PX, 800);

        $this->visit('/docs');

        $header = $this->page->locator('header');
        $this->expect($header->getByRole('link', ['name' => 'Slopmower Help', 'exact' => true]))->toBeVisible();
        $appLink = $header->getByRole('link', ['name' => 'Open Slopmower', 'exact' => true]);
        $this->expect($appLink)->toBeVisible();
        self::assertLessThanOrEqual(self::PHONE_WIDTH_PX, $this->page->evaluate('document.documentElement.scrollWidth'));
        $box = $appLink->boundingBox();
        self::assertNotNull($box);
        self::assertLessThanOrEqual(self::PHONE_WIDTH_PX, $box['x'] + $box['width']);
    }
}
