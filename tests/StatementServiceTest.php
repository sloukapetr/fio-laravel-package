<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LogicException;
use SloukaPetr\Fio\Data\FioTransactionList;
use SloukaPetr\Fio\Enums\StatementFormat;
use SloukaPetr\Fio\Facades\Fio;

final class StatementServiceTest extends TestCase
{
    public function test_pdf_statement_is_returned_unchanged(): void
    {
        $pdf = $this->fixture('statement.pdf');
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
        ]);

        $file = Fio::withToken($this->token())->statements()->get(2026, 10, StatementFormat::Pdf);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://fioapi.fio.cz/v1/rest/by-id/'.$this->token().'/2026/10/transactions.pdf';
        });
        $this->assertSame($pdf, $file->content);
        $this->assertSame('fio-2026-10.pdf', $file->filename);
        $this->assertSame('application/pdf', $file->mimeType);
        $this->assertSame('.xml', StatementFormat::CbaXml->fileExtension());
        $this->assertSame('.sta', StatementFormat::Sta->fileExtension());
    }

    public function test_json_statement_is_balanced(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response($this->fixture('statement-by-id.json'), 200),
        ]);

        $statement = Fio::withToken($this->token())->statements()->json(2026, 10)->toStatement();

        $this->assertSame('2026/10', $statement->number);
        $this->assertSame('fio-json', $statement->format);
        $this->assertCount(3, $statement->transactions);
        $this->assertSame(10000, $statement->openingMinor);
        $this->assertSame(158002, $statement->closingMinor);
        $this->assertSame(150002, $statement->creditsMinor);
        $this->assertSame(2000, $statement->debitsMinor);
        $this->assertTrue($statement->isBalanced());
        $this->assertTrue($statement->transactionsMatchTotals());
    }

    public function test_period_response_cannot_become_a_statement(): void
    {
        $this->expectException(LogicException::class);

        FioTransactionList::fromPayload(
            json_decode($this->fixture('periods.json'), true),
        )->toStatement();
    }

    public function test_last_number_reads_year_and_number_and_empty_body_is_null(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::sequence()
                ->push($this->fixture('last-statement.txt'), 200)
                ->push('', 200)
                ->push("  \n", 200),
        ]);

        $statements = Fio::withToken($this->token())->statements();

        $this->assertSame(['year' => 2026, 'number' => 10], $statements->lastNumber()?->toArray());
        $this->assertNull($statements->lastNumber());
        $this->assertNull($statements->lastNumber());
    }
}
