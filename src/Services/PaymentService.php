<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use SloukaPetr\Bank\Data\Payments\PaymentBatch;
use SloukaPetr\Bank\Data\Payments\PaymentOrder;
use SloukaPetr\Bank\Data\Payments\PaymentSubmission;
use SloukaPetr\Fio\FioClient;
use SloukaPetr\Fio\Payments\FioXmlBuilder;
use SloukaPetr\Fio\Payments\ImportResponseParser;

/**
 * Payment import. Chapter 6. Orders are not executed until somebody authorizes
 * the batch in Fio internet banking. A read-only token is rejected by Fio; the
 * exact response is still unverified and is not specially mapped.
 */
final class PaymentService
{
    private const int MAX_BYTES = 2 * 1024 * 1024;

    /** @var list<string> */
    private const array TYPES = ['abo', 'xml', 'pain001_xml', 'pain008_xml'];

    public function __construct(
        private readonly FioClient $client,
        private readonly FioXmlBuilder $builder = new FioXmlBuilder,
        private readonly ImportResponseParser $parser = new ImportResponseParser,
    ) {}

    /**
     * Build Fio XML and upload it.
     *
     * A bare list of orders has no debtor account, so pass a {@see PaymentBatch}.
     *
     * @param  PaymentBatch|list<PaymentOrder>  $orders
     */
    public function submit(PaymentBatch|array $orders): PaymentSubmission
    {
        $batch = $this->batch($orders);
        $built = $this->builder->build($batch);
        $filename = sprintf(
            'fio-import-%s-%d.xml',
            CarbonImmutable::now('Europe/Prague')->toDateString(),
            count($batch->orders),
        );

        $this->guardSize($built['xml']);

        $response = $this->client->upload('xml', $filename, $built['xml']);

        return $this->parser->parse($response->body(), $built['indexMap']);
    }

    /**
     * Upload an ABO, Fio XML, pain.001 or pain.008 file unchanged.
     */
    public function uploadFile(string $type, string $filename, string $content): PaymentSubmission
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Fio import type must be abo, xml, pain001_xml, or pain008_xml.');
        }

        $this->guardSize($content);

        $response = $this->client->upload($type, $filename, $content);

        return $this->parser->parse($response->body());
    }

    /**
     * @param  PaymentBatch|list<PaymentOrder>  $orders
     */
    private function batch(PaymentBatch|array $orders): PaymentBatch
    {
        if ($orders instanceof PaymentBatch) {
            return $orders;
        }

        throw new InvalidArgumentException('Submit a PaymentBatch so Fio knows the debtor account.');
    }

    private function guardSize(string $content): void
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Import file exceeds the 2 MB limit.');
        }
    }
}
