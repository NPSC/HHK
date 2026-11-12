<?php
namespace Tests\Unit\House\Search;

use HHK\House\Search\GlobalSearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GlobalSearch::class)]
class GlobalSearchTest extends TestCase
{
    /**
     * Search words must come out in the same compact forms sql/CreateSearchIndex.sql indexes (si_cmp, si_phone,
     * si_dt), or a typed phone/email/MRN/date can never match.
     *
     * @return array<string, array{string, string[]}>
     */
    public static function inputs(): array
    {
        return [
            'name' => ['Wednesday Addams', ['wednesday', 'addams']],
            'apostrophe name' => ["O'Brien", ['obrien']],
            'hyphenated name' => ['Smith-Jones', ['smithjones']],
            'entity-encoded input' => ['O&#39;Brien', ['obrien']],
            'formatted phone' => ['(555) 867-5309', ['5558675309']],
            'phone with country code' => ['+1 555 867 5309', ['5558675309']],
            'local phone' => ['867-5309', ['8675309']],
            'last four' => ['5309', ['5309']],
            'email fragment' => ['will.obrien@ex', ['willobrienex']],
            'mrn' => ['ZQ-77123', ['zq77123']],
            'date' => ['10/29/2026', ['10292026']],
            'short words kept' => ['jo sm', ['jo', 'sm']],
            'duplicates dropped' => ['jo jo', ['jo']],
            'punctuation only' => ['- / .', []],
        ];
    }

    /** @param string[] $expected */
    #[DataProvider('inputs')]
    public function testTokenize(string $input, array $expected): void
    {
        $this->assertSame($expected, GlobalSearch::tokenize(html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public function testConstructorDecodesAndTokenizes(): void
    {
        $this->assertSame(['obrien', 'will'], (new GlobalSearch('  O&#39;Brien  Will '))->getTokens());
    }

    public function testShortDigitRunsAreWordsNotPhones(): void
    {
        // three digits isn't phone-shaped: stays a plain word (a visit, reservation or PSG number)
        $this->assertSame(['103'], GlobalSearch::tokenize('103'));
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function invoices(): array
    {
        return [
            'paid' => ['p', ['amount' => 25.00, 'balance' => 0.00], 'paid'],
            'unpaid' => ['up', ['amount' => 25.00, 'balance' => 25.00], 'unpaid'],
            'partially paid' => ['up', ['amount' => 25.00, 'balance' => 15.00], 'partial'],
            'unpaid with nothing owing' => ['up', ['amount' => 25.00, 'balance' => 0.00], 'paid'],
            'carried' => ['c', ['amount' => 25.00, 'balance' => 25.00], 'carried'],
            'string amounts' => ['up', ['amount' => '25.0000', 'balance' => '25.00'], 'unpaid'],
            'credit invoice owing' => ['up', ['amount' => -40.00, 'balance' => -40.00], 'unpaid'],
            'no amounts indexed yet' => ['up', [], 'paid'],
        ];
    }

    /** @param array<string, mixed> $detail */
    #[DataProvider('invoices')]
    public function testInvoicePill(string $status, array $detail, string $style): void
    {
        $this->assertSame($style, GlobalSearch::invoicePill($status, $detail)['style']);
    }

    /**
     * The search index SQL is loaded by splitting on its statement marker; a comment that mentions the marker
     * cuts a statement in half (this happened once while writing it).
     */
    public function testSearchIndexSqlCommentsDoNotContainTheStatementMarker(): void
    {
        $sql = file_get_contents(__DIR__ . '/../../../../sql/CreateSearchIndex.sql');
        $this->assertNotFalse($sql);

        foreach (explode("\n", $sql) as $n => $line) {
            $pos = strpos($line, '-- ;');
            if ($pos === false) {
                continue;
            }
            $this->assertSame(strlen(rtrim($line)) - 4, $pos, 'line ' . ($n + 1) . ': marker must only end a statement');
            $this->assertStringStartsNotWith('--', ltrim($line), 'line ' . ($n + 1) . ': marker inside a comment');
        }
    }
}
