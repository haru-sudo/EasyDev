<?php

declare(strict_types=1);

namespace EasyDev\Tests\Unit;

use EasyDev\Support\Crypto;
use PHPUnit\Framework\TestCase;

final class CryptoTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $c = new Crypto(Crypto::generateSecret());
        $enc = $c->encrypt('sk-ant-secret');
        $this->assertNotSame('sk-ant-secret', $enc);
        $this->assertSame('sk-ant-secret', $c->decrypt($enc));
        $this->assertNull($c->encrypt(''));
    }

    public function testWrongKeyFails(): void
    {
        $enc = (new Crypto(Crypto::generateSecret()))->encrypt('x');
        $this->expectException(\RuntimeException::class);
        (new Crypto(Crypto::generateSecret()))->decrypt($enc);
    }
}
