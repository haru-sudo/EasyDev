<?php

declare(strict_types=1);

namespace EasyDev\Tests\Unit;

use EasyDev\GitHub\PathPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PathPolicyTest extends TestCase
{
    /** @return list<array{string}> */
    public static function badPaths(): array
    {
        return [['../etc/passwd'], ['/abs'], ['a/../b'], ['.git/config'], ['src/.GIT/x'], ['a\\b'], ['a//b'], [''], ["a\0b"]];
    }

    #[DataProvider('badPaths')]
    public function testRejectsUnsafePaths(string $p): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new PathPolicy())->normalize($p);
    }

    public function testNormalizesLeadingDotSlash(): void
    {
        $this->assertSame('src/a.ts', (new PathPolicy())->normalize('./src/a.ts'));
    }

    public function testDefaultProtectedPaths(): void
    {
        $p = new PathPolicy();
        $this->assertTrue($p->isProtected('.github/workflows/ci.yml'));
        $this->assertTrue($p->isProtected('.env'));
        $this->assertTrue($p->isProtected('app/.env.local'));
        $this->assertTrue($p->isProtected('.easydev.yml'));
        $this->assertFalse($p->isProtected('src/env.ts'));
        $this->assertFalse($p->isProtected('.github/ISSUE_TEMPLATE.md'));
    }

    public function testGlobSemantics(): void
    {
        $this->assertMatchesRegularExpression(PathPolicy::globToRegex('src/*.ts'), 'src/a.ts');
        $this->assertDoesNotMatchRegularExpression(PathPolicy::globToRegex('src/*.ts'), 'src/x/a.ts');
        $this->assertMatchesRegularExpression(PathPolicy::globToRegex('**/secret.json'), 'secret.json');
        $this->assertMatchesRegularExpression(PathPolicy::globToRegex('**/secret.json'), 'a/b/secret.json');
    }

    public function testChangeSetRejectsProtected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new PathPolicy())->validateChangeSet(['.github/workflows/x.yml' => 'on: push']);
    }

    public function testChangeSetAcceptsNormalFilesAndDeletions(): void
    {
        $out = (new PathPolicy())->validateChangeSet(['./index.html' => '<h1>x</h1>', 'old.txt' => null]);
        $this->assertSame(['index.html' => '<h1>x</h1>', 'old.txt' => null], $out);
    }
}
