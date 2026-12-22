<?php

namespace App\Service;

use App\Exception\AccountBalanceBoundaryException;
use App\Exception\TransactionBoundaryException;
use App\Exception\TransactionInvalidException;
use App\Twig\AppExtension;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TransactionErrorMessage
{
    public function __construct(private TranslatorInterface $translator, private AppExtension $formatter)
    {
    }

    public function describe(TransactionBoundaryException|AccountBalanceBoundaryException|TransactionInvalidException $error): string
    {
        if ($error instanceof TransactionInvalidException) {
            return $this->translator->trans('transactions.errors.invalid');
        }

        $upper = $error->amount > $error->boundary;
        if ($error instanceof AccountBalanceBoundaryException) {
            return $this->translator->trans($upper ? 'transactions.errors.balance_high' : 'transactions.errors.balance_low', [
                '%name%' => $error->name,
                '%limit%' => $this->formatter->currencyFormat($error->boundary),
            ]);
        }

        return $this->translator->trans($upper ? 'transactions.errors.credit_limit' : 'transactions.errors.debit_limit', [
            '%limit%' => $this->formatter->currencyFormat($error->boundary, signed: false),
        ]);
    }
}
