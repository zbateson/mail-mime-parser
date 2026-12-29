<?php

namespace ZBateson\MailMimeParser\IntegrationTests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ZBateson\MailMimeParser\MailMimeParser;

/**
 * Verifies that a missing end boundary is reported for a message that's cut
 * off, and not for a complete one.
 */
#[Group('Parser')]
#[Group('Base')]
class MissingBoundaryIntegrationTest extends TestCase
{
    private const PLAIN = "Content-Type: text/plain\r\n\r\nx\r\n";

    private const INNER = "Content-Type: multipart/alternative; boundary=in\r\n\r\n"
        . "--in\r\n" . self::PLAIN . "--in--\r\n";

    /**
     * Parses all of $raw and returns how many missing boundaries are logged.
     */
    private function countMissingBoundaries(string $raw) : int
    {
        $parser = new MailMimeParser(\mmpGetTestLogger());
        $handler = \mmpGetAndClearTestHandler();
        $parser->parse($raw, false)->getAllParts();

        return \count(\array_filter(
            $handler->getRecords(),
            fn ($record) => \str_contains($record['message'], 'End boundary for part not found')
        ));
    }

    /**
     * @return array<string, string[]>
     */
    public static function completeMessages() : array
    {
        $head = "Content-Type: multipart/mixed; boundary=out\r\n\r\n";
        return [
            'two parts' => [$head . "--out\r\n" . self::PLAIN . "--out\r\n" . self::PLAIN . "--out--\r\n"],
            'no line ending after the last boundary' => [$head . "--out\r\n" . self::PLAIN . '--out--'],
            'text before and after the parts' => [$head . "before\r\n--out\r\n" . self::PLAIN . "--out--\r\nafter\r\n"],
            'nested' => [$head . "--out\r\n" . self::INNER . "\r\n--out\r\n" . self::PLAIN . "--out--\r\n"],
            'no parts' => [$head . "--out--\r\n"],
        ];
    }

    #[DataProvider('completeMessages')]
    public function testCompleteMessageHasNoMissingBoundary(string $raw) : void
    {
        $this->assertSame(0, $this->countMissingBoundaries($raw));
    }

    /**
     * @return array<string, string[]>
     */
    public static function cutOffMessages() : array
    {
        $head = "Content-Type: multipart/mixed; boundary=out\r\n\r\n--out\r\n";
        return [
            'in the last part' => [$head . self::PLAIN],
            'in the last part of a nested multipart' => [$head . \str_replace("--in--\r\n", '', self::INNER)],
            'after a nested multipart' => [$head . self::INNER],
        ];
    }

    #[DataProvider('cutOffMessages')]
    public function testCutOffMessageHasMissingBoundary(string $raw) : void
    {
        $this->assertSame(1, $this->countMissingBoundaries($raw));
    }
}
