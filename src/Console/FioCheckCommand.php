<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Data\Credentials;
use SloukaPetr\Bank\Exceptions\AuthenticationFailed;
use SloukaPetr\Bank\Exceptions\BankException;
use SloukaPetr\Bank\Facades\Bank;

final class FioCheckCommand extends Command
{
    protected $signature = 'fio:check {--token=}';

    protected $description = 'Verify a Fio API token and print the account number, IBAN and currency.';

    public function handle(): int
    {
        $configured = config('fio.token');
        $token = $this->option('token');
        $token = is_string($token) && $token !== '' ? $token : (is_string($configured) ? $configured : '');

        if ($token === '') {
            $this->error('Fio token is not configured.');

            return self::FAILURE;
        }

        try {
            $account = Bank::driver('fio')->verify(new AccountRef(
                accountNumber: null,
                bankCode: null,
                iban: null,
                currency: 'CZK',
                credentials: Credentials::of(['token' => $token]),
            ));
        } catch (AuthenticationFailed) {
            $this->error('Token neexistuje nebo není aktivní (Fio vrací 500). Nový token funguje až 5 minut po autorizaci.');

            return self::FAILURE;
        } catch (InvalidArgumentException) {
            $this->error('Fio token must be exactly 64 characters without whitespace.');

            return self::FAILURE;
        } catch (BankException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $number = $account->accountNumber;
        $bank = $account->bankCode;

        if (is_string($number) && $number !== '' && is_string($bank) && $bank !== '') {
            $this->line($number.'/'.$bank);
        }

        if (is_string($account->iban) && $account->iban !== '') {
            $this->line($account->iban);
        }

        $this->line($account->currency);

        return self::SUCCESS;
    }
}
