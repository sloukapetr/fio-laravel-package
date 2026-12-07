<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Payments;

use DOMDocument;
use DOMElement;
use DOMNode;
use SloukaPetr\Bank\Data\Payments\PaymentMessage;
use SloukaPetr\Bank\Data\Payments\PaymentSubmission;
use SloukaPetr\Bank\Enums\PaymentStatus;
use SloukaPetr\Bank\Exceptions\BankUnavailable;
use SloukaPetr\Bank\Exceptions\PaymentRejected;

/**
 * Reads `responseImport` (`responseImportIB.xsd`). A live import sample is still missing.
 *
 * `0` / `ok` waits for authorization. `2` / `warning` is accepted with warnings.
 * `error`, `fatal`, and any other error code reject the batch.
 *
 * `$indexMap` maps the 1-based file position to the original order index.
 *
 * @phpstan-type IndexMap array<int, int>
 */
final class ImportResponseParser
{
    /**
     * @param  array<int, int>  $indexMap
     */
    public function parse(string $xml, array $indexMap = []): PaymentSubmission
    {
        $document = $this->load($xml);
        $result = $this->child($document->documentElement, 'result');

        if (! $result instanceof DOMElement) {
            throw new BankUnavailable('Fio import response has no result.');
        }

        $errorCode = (int) $this->text($result, 'errorCode');
        $status = $this->text($result, 'status');
        $instructions = $this->texts($result, 'idInstruction');
        $bankReference = $instructions[0] ?? null;
        $messages = [];

        foreach ($this->texts($result, 'message') as $message) {
            $messages[] = new PaymentMessage(
                level: $this->level($status),
                message: $message,
                code: (string) $errorCode,
            );
        }

        $details = $this->child($document->documentElement, 'ordersDetails');

        if ($details instanceof DOMElement) {
            foreach ($details->getElementsByTagName('detail') as $detail) {
                if (! $detail instanceof DOMElement || $detail->parentNode !== $details) {
                    continue;
                }

                $messages = array_merge($messages, $this->detailMessages($detail, $indexMap));
            }
        }

        $raw = [
            'errorCode' => $errorCode,
            'status' => $status,
            'idInstruction' => $instructions,
            'sums' => $this->sums($result),
        ];

        if ($status === 'error' || $status === 'fatal' || ($errorCode !== 0 && $errorCode !== 2)) {
            throw new PaymentRejected($messages === [] ? [new PaymentMessage(
                level: 'error',
                message: 'Fio rejected the payment batch.',
                code: (string) $errorCode,
            )] : $messages);
        }

        $paymentStatus = $errorCode === 2 || $status === 'warning'
            ? PaymentStatus::AcceptedWithWarnings
            : PaymentStatus::AwaitingAuthorization;

        return new PaymentSubmission(
            bankReference: $bankReference,
            status: $paymentStatus,
            messages: $messages,
            orderReferences: $this->references($indexMap, $bankReference),
            raw: $raw,
        );
    }

    private function load(string $xml): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;

        try {
            $loaded = $document->loadXML($xml, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($loaded !== true || ! $document->documentElement instanceof DOMElement) {
            throw new BankUnavailable('Fio import response is not valid XML.');
        }

        return $document;
    }

    /**
     * @param  array<int, int>  $indexMap
     * @return list<PaymentMessage>
     */
    private function detailMessages(DOMElement $detail, array $indexMap): array
    {
        $position = (int) $detail->getAttribute('id');
        $orderIndex = $indexMap[$position] ?? ($position > 0 ? $position - 1 : null);
        $messages = [];

        foreach ($detail->getElementsByTagName('message') as $message) {
            if (! $message instanceof DOMElement) {
                continue;
            }

            $text = trim($message->textContent);

            if ($text === '') {
                continue;
            }

            $status = $message->getAttribute('status');
            $code = $message->getAttribute('errorCode');

            $messages[] = new PaymentMessage(
                level: $this->level($status !== '' ? $status : 'info'),
                message: $text,
                orderIndex: $orderIndex,
                code: $code !== '' ? $code : null,
            );
        }

        return $messages;
    }

    /**
     * @param  array<int, int>  $indexMap
     * @return array<int, string>
     */
    private function references(array $indexMap, ?string $bankReference): array
    {
        if ($bankReference === null) {
            return [];
        }

        $references = [];

        foreach ($indexMap as $original) {
            $references[$original] = $bankReference;
        }

        ksort($references);

        return $references;
    }

    /**
     * @return list<array{id: ?string, sumCredit: ?string, sumDebet: ?string}>
     */
    private function sums(DOMElement $result): array
    {
        $sums = $this->child($result, 'sums');

        if (! $sums instanceof DOMElement) {
            return [];
        }

        $rows = [];

        foreach ($sums->getElementsByTagName('sum') as $sum) {
            if (! $sum instanceof DOMElement || $sum->parentNode !== $sums) {
                continue;
            }

            $rows[] = [
                'id' => $sum->getAttribute('id') !== '' ? $sum->getAttribute('id') : null,
                'sumCredit' => $this->optionalText($sum, 'sumCredit'),
                'sumDebet' => $this->optionalText($sum, 'sumDebet'),
            ];
        }

        return $rows;
    }

    private function level(string $status): string
    {
        return match ($status) {
            'warning' => 'warning',
            'error', 'fatal' => 'error',
            default => 'info',
        };
    }

    private function child(?DOMNode $parent, string $name): ?DOMElement
    {
        if (! $parent instanceof DOMElement) {
            return null;
        }

        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                return $child;
            }
        }

        return null;
    }

    private function text(DOMElement $parent, string $name): string
    {
        return $this->optionalText($parent, $name) ?? '';
    }

    private function optionalText(DOMElement $parent, string $name): ?string
    {
        $child = $this->child($parent, $name);

        if (! $child instanceof DOMElement) {
            return null;
        }

        $text = trim($child->textContent);

        return $text === '' ? null : $text;
    }

    /**
     * @return list<string>
     */
    private function texts(DOMElement $parent, string $name): array
    {
        $values = [];

        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                $text = trim($child->textContent);

                if ($text !== '') {
                    $values[] = $text;
                }
            }
        }

        return $values;
    }
}
