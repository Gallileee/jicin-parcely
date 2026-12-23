<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Http;

use Parcely\Http\HttpException;
use Parcely\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    public function testReadsTextAndMissingParameter(): void
    {
        $request = new Request('GET', '/', ['ku' => 'Jičín']);

        self::assertSame('Jičín', $request->query('ku'));
        self::assertNull($request->query('obec'));
    }

    /** @return iterable<string, array{mixed}> */
    public static function unreadableValues(): iterable
    {
        yield 'array, from ?ku[]=1' => [['1']];
        yield 'not UTF-8' => ["\xFF\xFE"];
        yield 'NUL byte, which PostgreSQL cannot store' => ["a\0b"];
    }

    #[DataProvider('unreadableValues')]
    public function testUnreadableValueIs400(mixed $value): void
    {
        $this->expectExceptionObject(new HttpException(400, 'invalid_parameter'));
        (new Request('GET', '/', ['ku' => $value]))->query('ku');
    }
}
