<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Enums;

/**
 * Movement list extensions from chapter 5. The client reads JSON.
 * Extensions other than those shown in the PDF examples are unverified.
 */
enum TransactionFormat: string
{
    case Json = 'json';
    case Xml = 'xml';
    case Csv = 'csv';
    case Gpc = 'gpc';
    case Html = 'html';
    case Ofx = 'ofx';

    public function extension(): string
    {
        return $this->value;
    }
}
