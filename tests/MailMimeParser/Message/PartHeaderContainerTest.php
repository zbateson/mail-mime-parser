<?php

namespace ZBateson\MailMimeParser\Message;

use PHPUnit\Framework\TestCase;
use ZBateson\MailMimeParser\ConsecutiveCallsTrait;
use ZBateson\MailMimeParser\Header\IHeader;
use ZBateson\MailMimeParser\Header\IHeaderPart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Description of HeaderContainerTest
 *
 * @author Zaahid Bateson
 */
#[CoversClass(PartHeaderContainer::class)]
#[Group('Message')]
#[Group('PartHeaderContainer')]
class PartHeaderContainerTest extends TestCase
{
    use ConsecutiveCallsTrait;

    // @phpstan-ignore-next-line
    protected $mhf;

    protected $instance;

    protected function setUp() : void
    {
        $this->mhf = $this->getMockBuilder(\ZBateson\MailMimeParser\Header\HeaderFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['newInstance', 'newInstanceOf'])
            ->getMock();
        $this->instance = new PartHeaderContainer(\mmpGetTestLogger(), $this->mhf);
    }

    public function testCloneCopiesErrors() : void
    {
        $source = new PartHeaderContainer(\mmpGetTestLogger(), $this->mhf);
        $source->add('first', 'value');
        $source->addError('something went wrong', \Psr\Log\LogLevel::ERROR);

        $clone = new PartHeaderContainer(\mmpGetTestLogger(), $this->mhf, $source);

        $this->assertTrue($clone->exists('first'));
        $this->assertCount(1, $clone->getErrors());
        $this->assertEquals('something went wrong', $clone->getErrors()[0]->getMessage());
    }

    public function testCloneSharesBudget() : void
    {
        $budget = new HeaderBudget(10, 100, 1000);
        $source = new PartHeaderContainer(\mmpGetTestLogger(), $this->mhf, null, $budget);
        $clone = new PartHeaderContainer(\mmpGetTestLogger(), $this->mhf, $source);
        $other = new PartHeaderContainer(\mmpGetTestLogger(), $this->mhf, $source, new HeaderBudget(3, 30, 300));

        $this->assertSame($budget, $source->getBudget());
        $this->assertSame($budget, $clone->getBudget());
        $this->assertSame(3, $other->getBudget()->getMaxTokenCount());
        $this->assertNull($this->instance->getBudget());
    }

    public function testGetConsumesTokenBudgetAndRecordsErrorWhenSpent() : void
    {
        $budget = new HeaderBudget(4, 100, 1000);
        $ob = new PartHeaderContainer(\mmpGetTestLogger(), $this->mhf, null, $budget);
        $ob->add('first', 'value');
        $ob->add('second', 'value');

        $part = $this->getMockBuilder(IHeaderPart::class)->getMock();
        $mockFirstHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockFirstHeader->method('getAllParts')->willReturn([$part, $part, $part]);
        $mockFirstHeader->expects($this->never())->method('addError');
        $mockSecondHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondHeader->method('getAllParts')->willReturn([$part]);
        $mockSecondHeader->expects($this->once())
            ->method('addError')
            ->with($this->stringContains('Message header token limit of 4 reached'));

        $this->mhf
            ->expects($this->exactly(2))
            ->method('newInstance')
            ->with(...$this->consecutive(
                ['first', 'value', 4],
                ['second', 'value', 1]
            ))
            ->willReturnOnConsecutiveCalls($mockFirstHeader, $mockSecondHeader);

        $this->assertSame($mockFirstHeader, $ob->get('first'));
        $this->assertSame(1, $budget->getRemainingTokens());
        $this->assertSame($mockSecondHeader, $ob->get('second'));
        $this->assertSame(0, $budget->getRemainingTokens());
        // already built headers don't consume anything further
        $this->assertSame($mockFirstHeader, $ob->get('first'));
        $this->assertSame(0, $budget->getRemainingTokens());
        $this->assertSame(100, $budget->getRemainingHeaders());
    }

    public function testGetAsCapsTheHeaderWithoutConsumingTheBudget() : void
    {
        $budget = new HeaderBudget(4, 100, 1000);
        $ob = new PartHeaderContainer(\mmpGetTestLogger(), $this->mhf, null, $budget);
        $ob->add('first', 'value');

        $part = $this->getMockBuilder(IHeaderPart::class)->getMock();
        $mockHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockHeader->method('getAllParts')->willReturn([$part, $part]);
        $this->mhf
            ->expects($this->exactly(2))
            ->method('newInstanceOf')
            ->with('first', 'value', 'IHeaderClass', 4)
            ->willReturn($mockHeader);

        $this->assertSame($mockHeader, $ob->getAs('first', 'IHeaderClass'));
        $this->assertSame($mockHeader, $ob->getAs('first', 'IHeaderClass'));
        $this->assertSame(4, $budget->getRemainingTokens());
    }

    public function testAddExistsGet() : void
    {
        $ob = $this->instance;
        $ob->add('first', 'value');
        $ob->add('second', 'value');

        $this->assertTrue($ob->exists('first'));
        $this->assertTrue($ob->exists('second'));
        $this->assertFalse($ob->exists('third'));
        $this->assertFalse($ob->exists('first', 1));

        $mockFirstHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondHeader = $this->getMockBuilder(IHeader::class)->getMock();

        $this->mhf
            ->expects($this->exactly(2))
            ->method('newInstance')
            ->with(...$this->consecutive(
                ['first', 'value'],
                ['second', 'value']
            ))
            ->willReturnOnConsecutiveCalls($mockFirstHeader, $mockSecondHeader);

        $this->assertSame($mockFirstHeader, $ob->get('first'));
        $this->assertSame($mockSecondHeader, $ob->get('second'));
        $this->assertSame($mockFirstHeader, $ob->get('first', 0));
        $this->assertSame($mockFirstHeader, $ob->get('first'));
        $this->assertSame($mockSecondHeader, $ob->get('second', 0));
        $this->assertSame($mockSecondHeader, $ob->get('second'));

        $this->assertNull($ob->get('other'));
        $this->assertNull($ob->get('second', 1));

        $headers = [['first', 'value'], ['second', 'value']];
        $this->assertEquals($headers, $ob->getHeaders());
    }

    public function testAddExistsGetSameName() : void
    {
        $ob = $this->instance;
        $ob->add('repeated', 'first');
        $ob->add('repeated', 'second');
        $ob->add('repeated', 'third');

        $this->assertTrue($ob->exists('repeated'));
        $this->assertTrue($ob->exists('repeated', 0));
        $this->assertTrue($ob->exists('repeated', 1));
        $this->assertTrue($ob->exists('repeated', 2));
        $this->assertFalse($ob->exists('repeated', 3));
        $this->assertFalse($ob->exists('something-else'));

        $mockFirstHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockThirdHeader = $this->getMockBuilder(IHeader::class)->getMock();

        $this->mhf
            ->expects($this->exactly(3))
            ->method('newInstance')
            ->with(...$this->consecutive(
                ['repeated', 'first'],
                ['repeated', 'second'],
                ['repeated', 'third']
            ))
            ->willReturnOnConsecutiveCalls($mockFirstHeader, $mockSecondHeader, $mockThirdHeader);

        $this->assertSame($mockFirstHeader, $ob->get('repeated'));
        $this->assertSame($mockFirstHeader, $ob->get('repeated', 0));
        $this->assertSame($mockSecondHeader, $ob->get('repeated', 1));
        $this->assertSame($mockThirdHeader, $ob->get('repeated', 2));

        $instanceHeaders = [
            $mockFirstHeader, $mockSecondHeader, $mockThirdHeader
        ];
        $this->assertEquals($instanceHeaders, $ob->getAll('repeated'));

        $this->assertNull($ob->get('other'));
        $this->assertNull($ob->get('repeated', 3));

        $headers = [
            ['repeated', 'first'],
            ['repeated', 'second'],
            ['repeated', 'third']
        ];
        $this->assertEquals($headers, $ob->getHeaders());
    }

    public function testAddSetExistsGet() : void
    {
        $ob = $this->instance;
        $ob->set('first', 'value');
        $ob->set('second', 'value');
        $ob->set('third', 'value');

        $ob->add('first', 'second-first');
        $ob->add('second', 'second-second');

        $ob->set('first', 'updated-value');
        $ob->set('second', 'second-updated-value', 1);

        $this->assertTrue($ob->exists('first'));
        $this->assertTrue($ob->exists('first', 1));
        $this->assertTrue($ob->exists('second'));
        $this->assertTrue($ob->exists('second', 1));
        $this->assertTrue($ob->exists('third'));

        $mockFirstUpdatedHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondUpdatedHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondFirstHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockThirdHeader = $this->getMockBuilder(IHeader::class)->getMock();

        $this->mhf
            ->expects($this->exactly(5))
            ->method('newInstance')
            ->with(...$this->consecutive(
                ['first', 'updated-value'],
                ['second', 'second-updated-value'],
                ['first', 'second-first'],
                ['second', 'value'],
                ['third', 'value']
            ))
            ->willReturnOnConsecutiveCalls(
                $mockFirstUpdatedHeader,
                $mockSecondUpdatedHeader,
                $mockSecondFirstHeader,
                $mockSecondHeader,
                $mockThirdHeader
            );

        $this->assertSame($mockFirstUpdatedHeader, $ob->get('first'));
        $this->assertSame($mockSecondUpdatedHeader, $ob->get('second', 1));
        $this->assertSame($mockSecondFirstHeader, $ob->get('first', 1));
        $this->assertSame($mockSecondHeader, $ob->get('second'));
        $this->assertSame($mockThirdHeader, $ob->get('third'));

        $instanceHeaders = [
            $mockFirstUpdatedHeader, $mockSecondFirstHeader
        ];
        $this->assertEquals($instanceHeaders, $ob->getAll('first'));

        $headers = [
            ['first', 'updated-value'],
            ['second', 'value'],
            ['third', 'value'],
            ['first', 'second-first'],
            ['second', 'second-updated-value']
        ];
        $this->assertEquals($headers, $ob->getHeaders());
    }

    public function testAddRemoveGetGetAs() : void
    {
        $ob = $this->instance;
        $ob->add('first', 'value');
        $ob->add('second', 'value');
        $ob->add('third', 'value');
        $ob->add('fourth', 'value');

        $this->assertTrue($ob->exists('first'));
        $this->assertTrue($ob->exists('second'));
        $this->assertTrue($ob->exists('third'));
        $this->assertTrue($ob->exists('fourth'));

        $ob->remove('first');

        $this->assertFalse($ob->exists('first'));
        $this->assertTrue($ob->exists('second'));
        $this->assertTrue($ob->exists('third'));
        $this->assertTrue($ob->exists('fourth'));

        $mockFirstHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockThirdHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondUpdatedHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $this->mhf
            ->expects($this->exactly(4))
            ->method('newInstance')
            ->with(...$this->consecutive(
                ['second', 'value'],
                ['third', 'value'],
                ['fourth', 'value'],
                ['second', 'updated']
            ))
            ->willReturnOnConsecutiveCalls($mockFirstHeader, $mockSecondHeader, $mockThirdHeader, $mockSecondUpdatedHeader);

        $custRet = $this->createMock(\ZBateson\MailMimeParser\Header\IHeader::class);
        $this->mhf->expects($this->once())
            ->method('newInstanceOf')
            ->with('fourth', 'value', 'IHeaderClass')
            ->willReturn($custRet);

        $this->assertNull($ob->get('first'));
        $this->assertSame($mockFirstHeader, $ob->get('second'));
        $this->assertSame($mockSecondHeader, $ob->get('third'));
        $this->assertSame($mockThirdHeader, $ob->get('fourth'));
        $headers = [
            ['second', 'value'],
            ['third', 'value'],
            ['fourth', 'value'],
        ];
        $this->assertEquals($headers, $ob->getHeaders());

        $ob->remove('second');
        $headers = [
            ['third', 'value'],
            ['fourth', 'value']
        ];
        $this->assertNull($ob->get('second'));
        $this->assertSame($mockSecondHeader, $ob->get('third'));
        $this->assertEquals($headers, $ob->getHeaders());

        $ob->set('second', 'updated');
        $headers = [
            ['third', 'value'],
            ['fourth', 'value'],
            ['second', 'updated']
        ];
        $this->assertEquals($headers, $ob->getHeaders());
        $this->assertSame($mockSecondUpdatedHeader, $ob->get('second'));

        $h = $ob->getAs('fourth', 'IHeaderClass');
        $this->assertEquals($custRet, $h);
    }

    public function testAddRemoveAllGet() : void
    {
        $ob = $this->instance;
        $ob->add('first', 'value');
        $ob->add('first', 'second-first');
        $ob->add('second', 'value');
        $ob->add('second', 'second-second');
        $ob->add('second', 'third-second');
        $ob->add('third', 'value');

        $this->assertTrue($ob->exists('FIRST'));
        $this->assertTrue($ob->exists('first', 1));
        $this->assertTrue($ob->exists('second'));
        $this->assertTrue($ob->exists('SECOND', 1));
        $this->assertTrue($ob->exists('second', 2));
        $this->assertTrue($ob->exists('third'));

        $ob->remove('FIRST');

        $this->assertTrue($ob->exists('FiRST'));
        $this->assertFalse($ob->exists('fIRst', 1));
        $this->assertTrue($ob->exists('second'));
        $this->assertTrue($ob->exists('second', 1));
        $this->assertTrue($ob->exists('second', 2));
        $this->assertTrue($ob->exists('third'));

        $mockSecondFirstHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $mockSecondThirdSecondHeader = $this->getMockBuilder(IHeader::class)->getMock();
        $this->mhf
            ->expects($this->exactly(3))
            ->method('newInstance')
            ->with(...$this->consecutive(
                ['first', 'second-first'],
                ['second', 'value'],
                ['second', 'third-second']
            ))
            ->willReturnOnConsecutiveCalls($mockSecondFirstHeader, $mockSecondHeader, $mockSecondThirdSecondHeader);

        $this->assertNull($ob->get('first', 1));
        $this->assertSame($mockSecondFirstHeader, $ob->get('first'));

        $ob->remove('second', 1);
        $this->assertTrue($ob->exists('second'));
        $this->assertTrue($ob->exists('second', 1));
        $this->assertFalse($ob->exists('second', 2));

        $this->assertSame($mockSecondHeader, $ob->get('second'));
        $this->assertSame($mockSecondThirdSecondHeader, $ob->get('second', 1));
        $this->assertNull($ob->get('second', 2));

        $ob->removeAll('second');
        $this->assertFalse($ob->exists('second'));

        $headers = [
            ['first', 'second-first'],
            ['third', 'value'],
        ];
        $this->assertEquals($headers, $ob->getHeaders());

        $ob->set('second', 'new-value', 3);
        $headers[] = ['second', 'new-value'];
        $this->assertEquals($headers, $ob->getHeaders());
    }

    public function testGetWithSimilarlyNamedHeaderBefore() : void
    {
        $ob = $this->instance;
        $ob->add('messageid', 'similar');
        $ob->add('Message-ID', 'first');
        $ob->add('Message-ID', 'second');

        $first = $this->getMockBuilder(IHeader::class)->getMock();
        $second = $this->getMockBuilder(IHeader::class)->getMock();
        $similar = $this->getMockBuilder(IHeader::class)->getMock();
        $this->mhf->method('newInstance')->willReturnMap([
            ['Message-ID', 'first', null, $first],
            ['Message-ID', 'second', null, $second],
            ['messageid', 'similar', null, $similar],
        ]);
        $this->mhf->method('newInstanceOf')->willReturn($first);

        $this->assertSame($first, $ob->get('Message-ID'));
        $this->assertSame($second, $ob->get('Message-ID', 1));
        $this->assertNull($ob->get('Message-ID', 2));
        $this->assertSame($similar, $ob->get('messageid'));
        $this->assertSame([$first, $second], $ob->getAll('Message-ID'));
        $this->assertSame($first, $ob->getAs('Message-ID', IHeader::class));
    }
}
