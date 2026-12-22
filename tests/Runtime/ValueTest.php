<?php

/*
 * This file is part of the Magallanes package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Mage\Tests\Runtime;

use Mage\Runtime\Value;
use PHPUnit\Framework\TestCase;

class ValueTest extends TestCase
{
    public function testString(): void
    {
        $this->assertSame('abc', Value::string('abc'));
        $this->assertSame('22', Value::string(22));
        $this->assertSame('1.5', Value::string(1.5));
        $this->assertSame('1', Value::string(true));
        $this->assertSame('', Value::string(false));
        $this->assertSame('dflt', Value::string(null, 'dflt'));
        $this->assertSame('dflt', Value::string(['a'], 'dflt'));
    }

    public function testNullableString(): void
    {
        $this->assertNull(Value::nullableString(null));
        $this->assertSame('7', Value::nullableString(7));
    }

    public function testInt(): void
    {
        $this->assertSame(22, Value::int(22));
        $this->assertSame(22, Value::int(' 22 '));
        $this->assertSame(-3, Value::int('-3'));
        $this->assertSame(2, Value::int(2.9));
        $this->assertSame(5, Value::int('22a', 5));
        $this->assertSame(5, Value::int(null, 5));
    }

    public function testStringList(): void
    {
        $this->assertSame(['a', '1'], Value::stringList(['a', 1, ['nested'], null]));
        $this->assertSame([], Value::stringList('a'));
    }

    public function testMap(): void
    {
        $this->assertSame(['a' => 1, '0' => 'b'], Value::map(['a' => 1, 'b']));
        $this->assertSame([], Value::map('a'));
    }
}
