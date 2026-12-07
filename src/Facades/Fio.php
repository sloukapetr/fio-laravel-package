<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Facades;

use Illuminate\Support\Facades\Facade;
use SloukaPetr\Fio\Fakes\FioFake;
use SloukaPetr\Fio\FioClient;
use SloukaPetr\Fio\FioManager;
use SloukaPetr\Fio\Services\MerchantService;
use SloukaPetr\Fio\Services\PaymentService;
use SloukaPetr\Fio\Services\StatementService;
use SloukaPetr\Fio\Services\TransactionService;

/**
 * @method static FioClient withToken(string $token)
 * @method static FioClient client()
 * @method static TransactionService transactions()
 * @method static StatementService statements()
 * @method static PaymentService payments()
 * @method static MerchantService merchant()
 *
 * @see FioManager
 */
final class Fio extends Facade
{
    /**
     * Replace the manager with an in-memory transport, including `Bank::source('fio')`.
     */
    public static function fake(): FioFake
    {
        $fake = new FioFake;
        $app = self::getFacadeApplication();
        $app->instance(FioManager::class, $fake);
        $app->instance('fio', $fake);
        self::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return 'fio';
    }
}
