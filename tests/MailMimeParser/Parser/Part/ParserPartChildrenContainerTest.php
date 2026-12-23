<?php

namespace ZBateson\MailMimeParser\Parser\Part;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * ParserPartChildrenContainerTest
 *
 * @author Zaahid Bateson
 */
#[CoversClass(ParserPartChildrenContainer::class)]
#[Group('Parser')]
#[Group('ParserPartChildrenContainer')]
class ParserPartChildrenContainerTest extends TestCase
{
    // @phpstan-ignore-next-line
    private $instance;

    // @phpstan-ignore-next-line
    private $proxy;

    protected function setUp() : void
    {
        $this->proxy = $this->getMockBuilder(\ZBateson\MailMimeParser\Parser\Proxy\ParserMimePartProxy::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->instance = new ParserPartChildrenContainer($this->proxy);
    }

    public function testOffsetExistsCallsProxyOnceAfterReturningNull() : void
    {
        $this->proxy->expects($this->once())
            ->method('popNextChild')
            ->willReturn(null);
        $this->assertFalse($this->instance->offsetExists(0));
        // doesn't call popNextChild again
        $this->assertFalse($this->instance->offsetExists(0));
    }

    public function testOffsetExistsCallsProxyTwiceAfterNotReturningNull() : void
    {
        $part = $this->getMockBuilder(\ZBateson\MailMimeParser\Message\IMessagePart::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->proxy->expects($this->exactly(2))
            ->method('popNextChild')
            ->willReturnOnConsecutiveCalls($part, null);
        $this->assertTrue($this->instance->offsetExists(0));
        $this->assertFalse($this->instance->offsetExists(1));
        // doesn't call popNextChild again
        $this->assertFalse($this->instance->offsetExists(1));
    }

    public function testAddParsesRemainingChildrenFirst() : void
    {
        $parts = [];
        for ($i = 0; $i < 4; $i++) {
            $parts[] = $this->getMockBuilder(\ZBateson\MailMimeParser\Message\IMessagePart::class)
                ->disableOriginalConstructor()
                ->getMock();
        }
        $this->proxy->expects($this->exactly(3))
            ->method('popNextChild')
            ->willReturnOnConsecutiveCalls($parts[0], $parts[1], null);

        $this->instance->add($parts[2]);
        $this->instance->add($parts[3], 1);

        $this->assertSame($parts[0], $this->instance->offsetGet(0));
        $this->assertSame($parts[3], $this->instance->offsetGet(1));
        $this->assertSame($parts[1], $this->instance->offsetGet(2));
        $this->assertSame($parts[2], $this->instance->offsetGet(3));
        $this->assertFalse($this->instance->offsetExists(4));
    }
}
