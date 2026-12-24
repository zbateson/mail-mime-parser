<?php

namespace ZBateson\MailMimeParser\Header;

use PHPUnit\Framework\TestCase;
use ZBateson\MailMimeParser\Header\Consumer\CommentConsumerService;
use ZBateson\MailMimeParser\Header\Consumer\ParameterConsumerService;
use ZBateson\MailMimeParser\Header\Consumer\ParameterNameValueConsumerService;
use ZBateson\MailMimeParser\Header\Consumer\ParameterValueConsumerService;
use ZBateson\MailMimeParser\Header\Consumer\QuotedStringConsumerService;
use ZBateson\MailMimeParser\Header\Consumer\QuotedStringMimeLiteralPartConsumerService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Description of ParametersHeaderTest
 *
 * @author Zaahid Bateson
 */
#[CoversClass(ParameterHeader::class)]
#[CoversClass(AbstractHeader::class)]
#[Group('Headers')]
#[Group('ParameterHeader')]
class ParameterHeaderTest extends TestCase
{
    // @phpstan-ignore-next-line
    protected $consumerService;

    private $logger;

    protected function setUp() : void
    {
        $this->logger = \mmpGetTestLogger();
        $charsetConverter = $this->getMockBuilder(\ZBateson\MbWrapper\MbWrapper::class)
            ->onlyMethods([])
            ->getMock();
        $pf = $this->getMockBuilder(\ZBateson\MailMimeParser\Header\Part\HeaderPartFactory::class)
            ->setConstructorArgs([$this->logger, $charsetConverter])
            ->onlyMethods([])
            ->getMock();
        $mpf = $this->getMockBuilder(\ZBateson\MailMimeParser\Header\Part\MimeTokenPartFactory::class)
            ->setConstructorArgs([$this->logger, $charsetConverter])
            ->onlyMethods([])
            ->getMock();
        $qscs = $this->getMockBuilder(QuotedStringConsumerService::class)
            ->setConstructorArgs([$this->logger, $pf])
            ->onlyMethods([])
            ->getMock();
        $ccs = $this->getMockBuilder(CommentConsumerService::class)
            ->setConstructorArgs([$this->logger, $mpf, $qscs])
            ->onlyMethods([])
            ->getMock();

        $qsmlpcs = $this->getMockBuilder(QuotedStringMimeLiteralPartConsumerService::class)
            ->setConstructorArgs([$this->logger, $pf])
            ->onlyMethods([])
            ->getMock();
        $pvcs = $this->getMockBuilder(ParameterValueConsumerService::class)
            ->setConstructorArgs([$this->logger, $mpf, $ccs, $qsmlpcs])
            ->onlyMethods([])
            ->getMock();
        $pnvcs = $this->getMockBuilder(ParameterNameValueConsumerService::class)
            ->setConstructorArgs([$this->logger, $mpf, $pvcs, $ccs, $qscs])
            ->onlyMethods([])
            ->getMock();
        $this->consumerService = $this->getMockBuilder(ParameterConsumerService::class)
            ->setConstructorArgs([$this->logger, $pf, $pnvcs, $ccs, $qscs])
            ->onlyMethods([])
            ->getMock();
    }

    private function newParameterHeader($name, $value)
    {
        return new ParameterHeader($name, $value, $this->logger, $this->consumerService);
    }

    public function testParsingContentTypeWithoutParameters() : void
    {
        $header = $this->newParameterHeader('Content-Type', 'text/html');
        $this->assertEquals('text/html', $header->getValue());
    }

    public function testParsingContentType() : void
    {
        $header = $this->newParameterHeader('Content-Type', 'text/html; CHARSET="utf-8"');
        $this->assertEquals('text/html', $header->getValue());
        $this->assertEquals('utf-8', $header->getValueFor('charset'));
    }

    public function testParsingMultipleParts() : void
    {
        $header = $this->newParameterHeader('Content-Type', 'TEXT/html; CHARSET=utf-8; Boundary="blooh";answer-to-everything=42');
        $this->assertEquals('TEXT/html', $header->getValue());
        $this->assertEquals('utf-8', $header->getValueFor('charset'));
        $this->assertEquals('blooh', $header->getValueFor('boundary'));
        $this->assertEquals('42', $header->getValueFor('answer-to-everything'));
    }

    public function testParsingHeaderWithNoValue() : void
    {
        $header = $this->newParameterHeader('Autocrypt', 'addr=brosif@example.com; keydata=example');
        $this->assertEquals('brosif@example.com', $header->getValue());
        $this->assertEquals('brosif@example.com', $header->getValueFor('addr'));
        $this->assertEquals('example', $header->getValueFor('keydata'));
    }

    public function testDefaultParameterValue() : void
    {
        $header = $this->newParameterHeader('Content-Type', 'text/html; CHARSET="utf-8"');
        $this->assertEquals(null, $header->getValueFor('boundary'));
        $this->assertEquals('default', $header->getValueFor('test', 'default'));
    }

    public static function splitEncodedParameterProvider() : array
    {
        return [
            'utf-8 character split between sections' => ["filename*0*=utf-8''%E3%81; filename*1*=%82x.txt", 'あx.txt'],
            'utf-16be character split between sections' => ["filename*0*=utf-16be''%30; filename*1*=%42", 'あ'],
            'shift state continued in the next section' => ["filename*0*=iso-2022-jp''%1B%24%42%24%22; filename*1*=%24%24%1B%28%42.txt", 'あい.txt'],
            'apostrophe in a later section' => ["filename*0*=utf-8''it; filename*1*='s.txt", "it's.txt"],
            'two apostrophes in a later section' => ["filename*0*=utf-8''Miles%20; filename*1*=O'Brien's.txt", "Miles O'Brien's.txt"],
            'encoded, unencoded and encoded sections' => ["filename*0*=utf-8''%C3%A9; filename*1=%41; filename*2*=%C3%A8", 'é%41è'],
            'repeated charset within a character' => ["filename*0*=utf-8''%E3%81; filename*1*=UTF-8''%82.txt", 'あ.txt'],
            'repeated charset' => ["filename*0*=utf-8''%C3%A9; filename*1*=UTF-8''%C3%A8.txt", 'éè.txt'],
        ];
    }

    #[DataProvider('splitEncodedParameterProvider')]
    public function testSplitEncodedParameter(string $params, string $expected) : void
    {
        $header = $this->newParameterHeader('Content-Disposition', 'attachment; ' . $params);
        $this->assertSame($expected, $header->getValueFor('filename'));
    }

    public function testParameterHeaderToString() : void
    {
        $header = $this->newParameterHeader('Content-Type', 'text/html; CHARSET="utf-8"');
        $this->assertEquals('Content-Type: text/html; CHARSET="utf-8"', $header);
    }
}
