<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Tests;

use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Data\Credentials;
use SloukaPetr\Bank\Data\Payments\PaymentBatch;
use SloukaPetr\Bank\Data\Payments\PaymentOrder;
use SloukaPetr\Bank\Enums\Capability;
use SloukaPetr\Bank\Enums\ChargeBearer;
use SloukaPetr\Bank\Enums\PaymentPriority;
use SloukaPetr\Bank\Enums\PaymentStatus;
use SloukaPetr\Bank\Enums\PaymentType;
use SloukaPetr\Bank\Exceptions\InvalidPaymentOrder;
use SloukaPetr\Bank\Exceptions\PaymentRejected;
use SloukaPetr\Bank\Facades\Bank;
use SloukaPetr\Fio\Facades\Fio;

final class PaymentServiceTest extends TestCase
{
    public function test_xml_matches_the_schema_and_reorders_payments(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response($this->acceptedXml(), 200),
        ]);

        $submission = Fio::withToken($this->token())->payments()->submit($this->batch());

        Http::assertSent(function (Request $request): bool {
            $xml = $this->uploadedXml($request);
            $document = new DOMDocument;
            $this->assertTrue($document->loadXML($xml));
            $this->assertTrue($document->schemaValidate(dirname(__DIR__).'/.ai/specs/fio/xsd/importIB.xsd'));

            $names = [];

            foreach ($document->getElementsByTagName('Orders')->item(0)->childNodes ?? [] as $child) {
                if ($child instanceof \DOMElement) {
                    $names[] = $child->localName;
                }
            }

            $this->assertSame([
                'DomesticTransaction',
                'DomesticTransaction',
                'T2Transaction',
                'ForeignTransaction',
            ], $names);
            $this->assertStringContainsString('<amount>1500.00</amount>', $xml);
            $this->assertStringContainsString('<paymentType>431018</paymentType>', $xml);
            $this->assertStringContainsString('<detailsOfCharges>470503</detailsOfCharges>', $xml);
            $this->assertStringNotContainsString($this->token(), $xml);

            return str_contains($request->url(), '/import/');
        });

        $this->assertSame('1234567', $submission->bankReference);
        $this->assertSame(PaymentStatus::AwaitingAuthorization, $submission->status);
        $this->assertSame(2, $submission->messages[0]->orderIndex);
        $this->assertSame([
            0 => '1234567',
            1 => '1234567',
            2 => '1234567',
            3 => '1234567',
        ], $submission->orderReferences);
        $this->assertSame('1500.00', $submission->raw['sums'][0]['sumDebet']);
    }

    public function test_long_message_and_missing_bic_never_call_the_api(): void
    {
        Http::fake();
        $payments = Fio::withToken($this->token())->payments();

        try {
            $payments->submit(new PaymentBatch($this->debtor(), [
                $this->domestic(message: str_repeat('A', 141)),
            ]));
            $this->fail('A long message must be rejected.');
        } catch (InvalidPaymentOrder $exception) {
            $this->assertSame(0, $exception->paymentMessage->orderIndex);
            $this->assertSame('message', $exception->paymentMessage->field);
            $this->assertStringNotContainsString($this->token(), $exception->getMessage());
        }

        try {
            $payments->submit(new PaymentBatch($this->debtor(), [
                new PaymentOrder(
                    type: PaymentType::Foreign,
                    amountMinor: 250000,
                    currency: 'USD',
                    requestedOn: CarbonImmutable::parse('2026-12-07'),
                    counterIban: 'DE89370400440532013000',
                    counterName: 'Firma A s.r.o.',
                    counterStreet: 'Hlavni 1',
                    counterCity: 'Berlin',
                    counterCountry: 'DE',
                    message: 'Platba 1',
                    chargeBearer: ChargeBearer::Sha,
                    paymentReason: '110',
                ),
            ]));
            $this->fail('A foreign payment without BIC must be rejected.');
        } catch (InvalidPaymentOrder $exception) {
            $this->assertSame('bic', $exception->paymentMessage->field);
        }

        Http::assertNothingSent();
    }

    public function test_import_responses_map_to_status_or_rejection(): void
    {
        $accepted = [
            [0, 'ok', PaymentStatus::AwaitingAuthorization],
            [2, 'warning', PaymentStatus::AcceptedWithWarnings],
        ];

        foreach ($accepted as [$code, $status, $expected]) {
            $this->fakeFio(Http::response($this->resultXml($code, $status, 'Pozor'), 200));

            $submission = Fio::withToken($this->token())->payments()->uploadFile('abo', 'batch.abo', 'content');

            $this->assertSame($expected, $submission->status);
            $this->assertStringNotContainsString($this->token(), json_encode($submission->toArray(), JSON_THROW_ON_ERROR));
        }

        foreach ([1, 11, 12, 13, 14] as $code) {
            $this->assertImportRejected($code, 'error');
        }

        $this->assertImportRejected(0, 'fatal');
    }

    public function test_oversized_file_is_rejected_locally(): void
    {
        Http::fake();

        try {
            Fio::withToken($this->token())->payments()->uploadFile('xml', 'big.xml', str_repeat('a', (2 * 1024 * 1024) + 1));
            $this->fail('A file over 2 MB must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringNotContainsString($this->token(), $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_bank_payments_use_the_fake_and_capabilities_include_payments(): void
    {
        $fake = Fio::fake()->acceptImport('1234567', 'ok');
        $fake->assertNoPaymentsSubmitted();

        $submission = Bank::payments('fio')->submit($this->batch());

        $this->assertSame(PaymentStatus::AwaitingAuthorization, $submission->status);
        $this->assertContains(Capability::Payments, Bank::capabilities()['fio']);
        $fake->assertPaymentsSubmitted(function (array $orders): bool {
            return count($orders) === 4
                && $orders[0]['type'] === 'domestic'
                && $orders[0]['amount'] === '1500.00'
                && $orders[2]['type'] === 'sepa'
                && $orders[2]['paymentType'] === '431018'
                && $orders[3]['type'] === 'foreign'
                && $orders[3]['detailsOfCharges'] === '470503';
        });
    }

    private function assertImportRejected(int $code, string $status): void
    {
        $this->fakeFio(Http::response($this->resultXml($code, $status, 'Odmitnuto'), 200));

        try {
            Fio::withToken($this->token())->payments()->uploadFile('xml', 'batch.xml', '<Import/>');
            $this->fail('Import '.$code.'/'.$status.' must be rejected.');
        } catch (PaymentRejected $exception) {
            $this->assertStringNotContainsString($this->token(), $exception->getMessage());
            $this->assertStringContainsString('Odmitnuto', $exception->getMessage());
        }
    }

    private function batch(): PaymentBatch
    {
        return new PaymentBatch($this->debtor(), [
            $this->foreign(),
            $this->domestic(amountMinor: 150000, message: 'Platba 1'),
            $this->sepa(),
            $this->domestic(amountMinor: 5000, message: 'Platba 2'),
        ]);
    }

    private function debtor(): AccountRef
    {
        return AccountRef::fromAccountNumber('2000000018/2010', 'CZK', Credentials::of(['token' => $this->token()]));
    }

    private function domestic(int $amountMinor = 150000, string $message = 'Platba 1'): PaymentOrder
    {
        return new PaymentOrder(
            type: PaymentType::Domestic,
            amountMinor: $amountMinor,
            currency: 'CZK',
            requestedOn: CarbonImmutable::parse('2026-12-07'),
            counterAccountNumber: '1000000005',
            counterBankCode: '0100',
            variableSymbol: '2026001',
            constantSymbol: '0558',
            message: $message,
        );
    }

    private function sepa(): PaymentOrder
    {
        return new PaymentOrder(
            type: PaymentType::Sepa,
            amountMinor: 5000,
            currency: 'EUR',
            requestedOn: CarbonImmutable::parse('2026-12-07'),
            counterIban: 'DE89370400440532013000',
            counterName: 'Firma A s.r.o.',
            priority: PaymentPriority::Instant,
            message: 'Platba SEPA',
        );
    }

    private function foreign(): PaymentOrder
    {
        return new PaymentOrder(
            type: PaymentType::Foreign,
            amountMinor: 250000,
            currency: 'USD',
            requestedOn: CarbonImmutable::parse('2026-12-07'),
            counterIban: 'DE89370400440532013000',
            bic: 'DEUTDEFFXXX',
            counterName: 'Firma A s.r.o.',
            counterStreet: 'Hlavni 1',
            counterCity: 'Berlin',
            counterCountry: 'DE',
            message: 'Platba 1',
            chargeBearer: ChargeBearer::Sha,
            paymentReason: '110',
        );
    }

    private function acceptedXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<responseImport>
    <result>
        <errorCode>0</errorCode>
        <idInstruction>1234567</idInstruction>
        <status>ok</status>
        <sums>
            <sum id="CZK">
                <sumCredit>0.00</sumCredit>
                <sumDebet>1500.00</sumDebet>
            </sum>
        </sums>
    </result>
    <ordersDetails>
        <detail id="3">
            <messages>
                <message status="warning" errorCode="2">Pozor</message>
            </messages>
        </detail>
    </ordersDetails>
</responseImport>
XML;
    }

    private function resultXml(int $code, string $status, string $message): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><responseImport><result><errorCode>'.$code
            .'</errorCode><idInstruction>1234567</idInstruction><status>'.$status
            .'</status><message>'.$message.'</message></result></responseImport>';
    }

    private function uploadedXml(Request $request): string
    {
        if (preg_match('/<\?xml[\s\S]*<\/Import>/', $request->body(), $matches) !== 1) {
            $this->fail('The upload does not contain Fio XML.');
        }

        return $matches[0];
    }
}
