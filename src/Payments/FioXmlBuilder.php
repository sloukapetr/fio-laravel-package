<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Payments;

use DOMDocument;
use DOMElement;
use SloukaPetr\Bank\Data\Payments\PaymentBatch;
use SloukaPetr\Bank\Data\Payments\PaymentMessage;
use SloukaPetr\Bank\Data\Payments\PaymentOrder;
use SloukaPetr\Bank\Enums\ChargeBearer;
use SloukaPetr\Bank\Enums\PaymentPriority;
use SloukaPetr\Bank\Enums\PaymentType;
use SloukaPetr\Bank\Exceptions\InvalidPaymentOrder;
use SloukaPetr\Bank\Support\MinorAmount;

/**
 * Builds Fio XML (`importIB.xsd`) from a payment batch.
 * Orders are rewritten to domestic, then SEPA, then foreign. `indexMap` maps
 * the 1-based position in the file back to the original order index.
 *
 * Chapter 6.
 */
final class FioXmlBuilder
{
    /**
     * @return array{xml: string, indexMap: array<int, int>}
     */
    public function build(PaymentBatch $batch): array
    {
        $accountFrom = $this->accountFrom($batch);
        $ordered = $this->ordered($batch);
        $document = new DOMDocument('1.0', 'UTF-8');
        $import = $document->createElement('Import');
        $document->appendChild($import);
        $orders = $document->createElement('Orders');
        $import->appendChild($orders);

        $indexMap = [];

        foreach ($ordered as $position => $item) {
            $indexMap[$position + 1] = $item['index'];
            $orders->appendChild($this->transaction($document, $item['order'], $item['index'], $accountFrom));
        }

        $xml = $document->saveXML();

        if (! is_string($xml) || $xml === '') {
            throw new InvalidPaymentOrder(new PaymentMessage(
                level: 'error',
                message: 'Fio XML could not be built.',
                field: 'xml',
            ));
        }

        return [
            'xml' => $xml,
            'indexMap' => $indexMap,
        ];
    }

    /**
     * @return list<array{index: int, order: PaymentOrder}>
     */
    private function ordered(PaymentBatch $batch): array
    {
        $groups = [
            PaymentType::Domestic->value => [],
            PaymentType::Sepa->value => [],
            PaymentType::Foreign->value => [],
        ];

        foreach ($batch->orders as $index => $order) {
            $groups[$order->type->value][] = [
                'index' => $index,
                'order' => $order,
            ];
        }

        return array_merge($groups[PaymentType::Domestic->value], $groups[PaymentType::Sepa->value], $groups[PaymentType::Foreign->value]);
    }

    private function accountFrom(PaymentBatch $batch): string
    {
        $account = $batch->from->accountNumber;

        if ($account === null || preg_match('/^\d{1,10}$/', $account) !== 1) {
            throw new InvalidPaymentOrder(new PaymentMessage(
                level: 'error',
                message: 'Fio accountFrom must be 1 to 10 digits without a bank code or prefix.',
                field: 'accountFrom',
            ));
        }

        return $account;
    }

    private function transaction(DOMDocument $document, PaymentOrder $order, int $index, string $accountFrom): DOMElement
    {
        $name = match ($order->type) {
            PaymentType::Domestic => 'DomesticTransaction',
            PaymentType::Sepa => 'T2Transaction',
            PaymentType::Foreign => 'ForeignTransaction',
        };

        $element = $document->createElement($name);
        $this->append($element, 'accountFrom', $accountFrom);
        $this->append($element, 'currency', $this->currency($order, $index));
        $this->append($element, 'amount', MinorAmount::toDecimal($order->amountMinor));
        $this->append($element, 'accountTo', $this->accountTo($order, $index));

        if ($order->type === PaymentType::Domestic) {
            $this->append($element, 'bankCode', $this->bankCode($order, $index));
        }

        if ($order->type !== PaymentType::Foreign) {
            $this->append($element, 'ks', $this->bounded($order->constantSymbol, 4, 'constantSymbol', $index));
            $this->append($element, 'vs', $this->bounded($order->variableSymbol, 10, 'variableSymbol', $index));
            $this->append($element, 'ss', $this->bounded($order->specificSymbol, 10, 'specificSymbol', $index));
        }

        if ($order->type === PaymentType::Sepa) {
            $this->append($element, 'bic', $this->optionalBic($order, $index));
        }

        if ($order->type === PaymentType::Foreign) {
            $this->append($element, 'bic', $this->requiredBic($order, $index));
        }

        $this->append($element, 'date', $order->requestedOn->setTimezone('Europe/Prague')->toDateString());

        if ($order->type === PaymentType::Domestic) {
            $this->append($element, 'messageForRecipient', $this->single($order->message, 140, 'message', $index));
        }

        $this->append($element, 'comment', $this->single($order->comment, 140, 'comment', $index));

        if ($order->type !== PaymentType::Domestic) {
            $this->beneficiary($element, $order, $index);
            $this->remittance($element, $order, $index);
        }

        if ($order->type === PaymentType::Foreign) {
            $this->append($element, 'detailsOfCharges', $this->charges($order, $index));
        }

        $this->append($element, 'paymentReason', $this->reason($order, $index));

        if ($order->type !== PaymentType::Foreign) {
            $this->append($element, 'paymentType', $this->paymentType($order, $index));
        }

        return $element;
    }

    private function beneficiary(DOMElement $element, PaymentOrder $order, int $index): void
    {
        $this->append($element, 'benefName', $this->requiredText($order->counterName, 50, 'counterName', $index));
        $street = $this->bounded($order->counterStreet, 50, 'counterStreet', $index);
        $city = $this->bounded($order->counterCity, 50, 'counterCity', $index);
        $country = $this->country($order->counterCountry, $index, $order->type === PaymentType::Foreign);

        if ($order->type === PaymentType::Foreign) {
            $street = $this->requiredText($street, 50, 'counterStreet', $index);
            $city = $this->requiredText($city, 50, 'counterCity', $index);
        }

        $this->append($element, 'benefStreet', $street);
        $this->append($element, 'benefCity', $city);
        $this->append($element, 'benefCountry', $country);
    }

    private function remittance(DOMElement $element, PaymentOrder $order, int $index): void
    {
        $limit = $order->type === PaymentType::Foreign ? 4 : 3;
        $chunks = $this->chunks($order->message, 35, $limit, 'message', $index);

        if ($order->type === PaymentType::Foreign && $chunks === []) {
            throw $this->invalid($index, 'message', 'Foreign payment requires a message.');
        }

        foreach ($chunks as $offset => $chunk) {
            $this->append($element, 'remittanceInfo'.($offset + 1), $chunk);
        }
    }

    private function currency(PaymentOrder $order, int $index): string
    {
        if (preg_match('/^[A-Z]{3}$/', $order->currency) !== 1) {
            throw $this->invalid($index, 'currency', 'Currency must be three letters.');
        }

        if ($order->type === PaymentType::Sepa && $order->currency !== 'EUR') {
            throw $this->invalid($index, 'currency', 'SEPA payment currency must be EUR.');
        }

        return $order->currency;
    }

    private function accountTo(PaymentOrder $order, int $index): string
    {
        if ($order->type === PaymentType::Domestic) {
            $account = $order->counterAccountNumber ?? '';

            if (preg_match('/^(\d{1,6}-)?\d{1,10}$/', $account) !== 1) {
                throw $this->invalid($index, 'counterAccountNumber', 'Domestic account number is not valid for Fio.');
            }

            return $account;
        }

        $iban = $order->counterIban ?? '';

        if ($iban === '' || strlen($iban) > 34) {
            throw $this->invalid($index, 'counterIban', 'Payment requires an IBAN of at most 34 characters.');
        }

        return $iban;
    }

    private function bankCode(PaymentOrder $order, int $index): string
    {
        $code = $order->counterBankCode ?? '';

        if (preg_match('/^\d{4}$/', $code) !== 1) {
            throw $this->invalid($index, 'counterBankCode', 'Domestic payment requires a 4-digit bank code.');
        }

        return $code;
    }

    private function optionalBic(PaymentOrder $order, int $index): ?string
    {
        if ($order->bic === null) {
            return null;
        }

        return $this->bic($order->bic, $index);
    }

    private function requiredBic(PaymentOrder $order, int $index): string
    {
        if ($order->bic === null) {
            throw $this->invalid($index, 'bic', 'Foreign payment requires a BIC.');
        }

        return $this->bic($order->bic, $index);
    }

    private function bic(string $value, int $index): string
    {
        $bic = strtoupper(trim($value));

        if (preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic) !== 1) {
            throw $this->invalid($index, 'bic', 'BIC must be 8 or 11 characters.');
        }

        return $bic;
    }

    private function charges(PaymentOrder $order, int $index): string
    {
        $code = match ($order->chargeBearer) {
            ChargeBearer::Our => '470501',
            ChargeBearer::Ben => '470502',
            ChargeBearer::Sha => '470503',
            null => null,
        };

        if ($code === null) {
            throw $this->invalid($index, 'chargeBearer', 'Foreign payment requires a charge bearer.');
        }

        return $code;
    }

    private function reason(PaymentOrder $order, int $index): ?string
    {
        $reason = $order->paymentReason;

        if ($reason === null || $reason === '') {
            if ($order->type === PaymentType::Foreign) {
                throw $this->invalid($index, 'paymentReason', 'Foreign payment requires a payment reason.');
            }

            return null;
        }

        if (preg_match('/^\d{3}$/', $reason) !== 1) {
            throw $this->invalid($index, 'paymentReason', 'Payment reason must be three digits.');
        }

        return $reason;
    }

    private function paymentType(PaymentOrder $order, int $index): ?string
    {
        $override = $order->extra['fio_payment_type'] ?? null;

        if ($override !== null && $override !== '') {
            $code = (string) $override;
            $allowed = $order->type === PaymentType::Sepa
                ? ['431008', '431009', '431018']
                : ['431001', '431005', '431022'];

            if (! in_array($code, $allowed, true)) {
                throw $this->invalid($index, 'fio_payment_type', 'Fio payment type is not valid for this order.');
            }

            return $code;
        }

        if ($order->type === PaymentType::Sepa) {
            return match ($order->priority) {
                PaymentPriority::Standard => '431008',
                PaymentPriority::Express => '431009',
                PaymentPriority::Instant => '431018',
            };
        }

        return match ($order->priority) {
            PaymentPriority::Standard => '431001',
            PaymentPriority::Express, PaymentPriority::Instant => '431005',
        };
    }

    private function country(?string $value, int $index, bool $required): ?string
    {
        if ($value === null || trim($value) === '') {
            if ($required) {
                throw $this->invalid($index, 'counterCountry', 'Foreign payment requires a country.');
            }

            return null;
        }

        $country = strtoupper(trim($value));

        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw $this->invalid($index, 'counterCountry', 'Country must be two letters.');
        }

        return $country;
    }

    private function single(?string $value, int $limit, string $field, int $index): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (mb_strlen($value) > $limit) {
            throw $this->invalid($index, $field, 'Value is longer than '.$limit.' characters.');
        }

        return $value;
    }

    private function bounded(?string $value, int $limit, string $field, int $index): ?string
    {
        return $this->single($value, $limit, $field, $index);
    }

    private function requiredText(?string $value, int $limit, string $field, int $index): string
    {
        $text = $this->single($value, $limit, $field, $index);

        if ($text === null) {
            throw $this->invalid($index, $field, 'Value is required.');
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private function chunks(?string $value, int $size, int $maxChunks, string $field, int $index): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $length = mb_strlen($value);

        if ($length > $size * $maxChunks) {
            throw $this->invalid($index, $field, 'Value is longer than '.($size * $maxChunks).' characters.');
        }

        $chunks = [];

        for ($offset = 0; $offset < $length; $offset += $size) {
            $chunks[] = mb_substr($value, $offset, $size);
        }

        return $chunks;
    }

    private function append(DOMElement $parent, string $name, ?string $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $document = $parent->ownerDocument;

        if (! $document instanceof DOMDocument) {
            return;
        }

        $parent->appendChild($document->createElement($name, $value));
    }

    private function invalid(int $index, string $field, string $message): InvalidPaymentOrder
    {
        return new InvalidPaymentOrder(new PaymentMessage(
            level: 'error',
            message: $message,
            orderIndex: $index,
            field: $field,
        ));
    }
}
