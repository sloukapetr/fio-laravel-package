<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Enums;

/**
 * Official statement extensions. `xml` and `cba_xml` appear in the PDF examples.
 * The others follow the format list in chapter 5 and are still unverified.
 */
enum StatementFormat: string
{
    case Json = 'json';
    case Xml = 'xml';
    case Csv = 'csv';
    case Gpc = 'gpc';
    case Html = 'html';
    case Ofx = 'ofx';
    case Pdf = 'pdf';
    case Sta = 'sta';
    case CbaXml = 'cba_xml';
    case SbaXml = 'sba_xml';

    public function extension(): string
    {
        return $this->value;
    }

    public function fileExtension(): string
    {
        return match ($this) {
            self::CbaXml, self::SbaXml => '.xml',
            default => '.'.$this->value,
        };
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Json => 'application/json',
            self::Xml, self::CbaXml, self::SbaXml => 'application/xml',
            self::Csv => 'text/csv',
            self::Html => 'text/html',
            self::Ofx => 'application/x-ofx',
            self::Pdf => 'application/pdf',
            self::Gpc => 'application/octet-stream',
            self::Sta => 'text/plain',
        };
    }
}
