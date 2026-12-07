<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Stylesheets und Skripte tragen eine Version, damit Browser nach einem
 * Update keine veralteten Kopien aus dem Zwischenspeicher verwenden.
 */
final class AssetTest extends TestCase
{
    public function testVersionFollowsFile(): void
    {
        self::assertMatchesRegularExpression('#^/assets/css/admin\.css\?v=[0-9a-f]{10}$#', asset('/assets/css/admin.css'));
        self::assertSame(asset('/assets/css/admin.css'), asset('/assets/css/admin.css'));
        self::assertSame('/assets/css/fehlt.css', asset('/assets/css/fehlt.css'));
    }

    public function testTemplatesUseVersionedAssets(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (glob($root . '/templates/{,*/,*/*/}*.php', GLOB_BRACE) ?: [] as $file) {
            self::assertDoesNotMatchRegularExpression(
                '#(href|src)="/assets/(css|js|vendor)/#',
                (string) file_get_contents($file),
                basename($file) . ' bindet eine Datei ohne asset() ein',
            );
        }
    }
}
