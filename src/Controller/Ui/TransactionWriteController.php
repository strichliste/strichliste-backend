<?php

namespace App\Controller\Ui;

use App\Entity\User;
use App\Exception\AccountBalanceBoundaryException;
use App\Exception\TransactionBoundaryException;
use App\Exception\TransactionInvalidException;
use App\Exception\TransactionNotDeletableException;
use App\Exception\TransactionNotFoundException;
use App\Exception\UserNotFoundException;
use App\Form\CreateTransactionType;
use App\Form\TransferTransactionType;
use App\Repository\TransactionRepository;
use App\Service\MoneyParser;
use App\Service\TransactionErrorMessage;
use App\Service\TransactionService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class TransactionWriteController extends AbstractController
{
    /**
     * @param list<int> $depositSteps
     * @param list<int> $dispenseSteps
     */
    public function __construct(
        private readonly TransactionService $transactionService,
        private readonly TransactionErrorMessage $errors,
        private readonly TransactionRepository $transactionRepository,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'bool:STRICHLISTE_PAYMENT_TRANSACTIONS_ENABLED')] private readonly bool $transfersEnabled,
        #[Autowire(env: 'bool:STRICHLISTE_PAYMENT_DEPOSIT_ENABLED')] private readonly bool $depositEnabled,
        #[Autowire(env: 'bool:STRICHLISTE_PAYMENT_DEPOSIT_CUSTOM')] private readonly bool $depositCustom,
        #[Autowire(env: 'json:STRICHLISTE_PAYMENT_DEPOSIT_STEPS')] private readonly array $depositSteps,
        #[Autowire(env: 'bool:STRICHLISTE_PAYMENT_DISPENSE_ENABLED')] private readonly bool $dispenseEnabled,
        #[Autowire(env: 'bool:STRICHLISTE_PAYMENT_DISPENSE_CUSTOM')] private readonly bool $dispenseCustom,
        #[Autowire(env: 'json:STRICHLISTE_PAYMENT_DISPENSE_STEPS')] private readonly array $dispenseSteps,
    ) {
    }

    #[Route('/user/{id}/transactions/create', name: 'transactions_create', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function create(User $user, Request $request): Response
    {
        // the forms are hidden for disabled users, but enforce it on the POST too
        if ($user->isDisabled()) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.account_disabled'));

            return $this->redirectToRoute('users_detail', ['id' => $user->getId(), 'tab' => 'cash'], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(CreateTransactionType::class, null, ['user_id' => $user->getId()]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.invalid'));

            return $this->retry($user, $request, 'cash', $form->getName());
        }

        $data = $form->getData();
        $direction = $data['direction'];
        $cents = MoneyParser::majorToCents((float) $data['amount']);
        if (!$this->isCashAmountOffered($direction, $cents)) {
            throw $this->createNotFoundException();
        }
        $amount = 'dispense' === $direction ? -$cents : $cents;
        $comment = $data['comment'] ?: null;

        try {
            $tx = $this->transactionService->createForUser($user, $amount, $comment);
            $this->addFlash('success', $this->translator->trans(
                'dispense' === $direction ? 'transactions.flash.dispense_success' : 'transactions.flash.deposit_success'
            ));
            $this->addFlash('transaction_success', '1');
            $this->addFlash('receipt', $tx->getId());

            return $this->redirectToRoute('users_detail', ['id' => $user->getId(), 'tab' => 'cash'], Response::HTTP_SEE_OTHER);
        } catch (TransactionBoundaryException|AccountBalanceBoundaryException|TransactionInvalidException $e) {
            $this->addFlash('error', $this->errors->describe($e));
        } catch (\Throwable $e) {
            $this->logger->error('Transaction create failed unexpectedly.', ['exception' => $e, 'user' => $user->getId()]);
            $this->addFlash('error', $this->translator->trans('transactions.errors.generic'));
        }

        return $this->retry($user, $request, 'cash', $form->getName());
    }

    private function isCashAmountOffered(string $direction, int $cents): bool
    {
        [$enabled, $custom, $steps] = 'deposit' === $direction
            ? [$this->depositEnabled, $this->depositCustom, $this->depositSteps]
            : [$this->dispenseEnabled, $this->dispenseCustom, $this->dispenseSteps];

        return $custom || ($enabled && in_array($cents, $steps));
    }

    #[Route('/user/{id}/transactions/transfer', name: 'transactions_transfer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function transfer(User $user, Request $request): Response
    {
        if (!$this->transfersEnabled) {
            throw $this->createNotFoundException();
        }

        if ($user->isDisabled()) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.account_disabled'));

            return $this->redirectToRoute('users_detail', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(TransferTransactionType::class, null, ['exclude_user' => $user]);
        $form->handleRequest($request);

        // reopen the send tab on errors so the form doesn't vanish behind a flash
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', $this->translator->trans($form->get('recipient')->getErrors()->count()
                ? 'transactions.errors.recipient_missing' : 'transactions.errors.invalid'));

            return $this->retry($user, $request, 'send', $form->getName());
        }

        $data = $form->getData();
        $recipient = $data['recipient'];
        if ($recipient->getId() === $user->getId()) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.self_transfer'));

            return $this->retry($user, $request, 'send', $form->getName());
        }
        if ($recipient->isDisabled()) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.recipient_disabled'));

            return $this->retry($user, $request, 'send', $form->getName());
        }

        // amount is major units; transfer always debits the current user.
        $cents = MoneyParser::majorToCents((float) $data['amount']);
        $amount = -$cents;
        $comment = $data['comment'] ?: null;

        try {
            $tx = $this->transactionService->transferBetween($user, $recipient, $amount, $comment);
            $this->addFlash('success', $this->translator->trans('transactions.flash.transfer_success', [
                '%recipient%' => $recipient->getName(),
            ]));
            $this->addFlash('transaction_success', '1');
            $this->addFlash('receipt', $tx->getId());

            return $this->redirectToRoute('users_detail', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
        } catch (TransactionBoundaryException|AccountBalanceBoundaryException|TransactionInvalidException $e) {
            $this->addFlash('error', $this->errors->describe($e));
        } catch (UserNotFoundException) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.recipient_missing'));
        } catch (\Throwable $e) {
            $this->logger->error('Transfer failed unexpectedly.', ['exception' => $e, 'user' => $user->getId()]);
            $this->addFlash('error', $this->translator->trans('transactions.errors.generic'));
        }

        return $this->retry($user, $request, 'send', $form->getName());
    }

    // A failed write may have closed Doctrine's entity manager. Redirect to
    // reload the actual balance and keep only the editable fields for one GET.
    private function retry(User $user, Request $request, string $tab, string $formName): Response
    {
        $fields = $request->request->all($formName);
        $draft = ['user' => $user->getId(), 'tab' => $tab];
        foreach (['amount', 'recipient', 'comment'] as $name) {
            if (is_string($fields[$name] ?? null)) {
                $draft[$name] = mb_substr($fields[$name], 0, 255);
            }
        }
        $this->addFlash('transaction_draft', $draft);

        return $this->redirectToRoute('users_detail', ['id' => $user->getId(), 'tab' => $tab], Response::HTTP_SEE_OTHER);
    }

    #[Route('/user/{id}/transactions/{txId}/undo', name: 'transactions_undo', methods: ['POST'], requirements: ['id' => '\d+', 'txId' => '\d+'])]
    public function undo(User $user, int $txId, Request $request): Response
    {
        $return = $request->request->getString('return');
        $back = ['id' => $user->getId()];
        if (in_array($return, ['cash', 'buy'], true)) {
            $back['tab'] = $return;
        }

        if (!$this->isCsrfTokenValid('undo'.$user->getId().'_'.$txId, $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.generic'));

            return $this->redirectToRoute('users_detail', $back, Response::HTTP_SEE_OTHER);
        }

        // make sure the transaction belongs to this user — the {id} segment alone authorizes nothing
        $transaction = $this->transactionRepository->find($txId);
        if (!$transaction || $transaction->getUser()->getId() !== $user->getId()) {
            throw new NotFoundHttpException();
        }

        // a stale tab keeps a valid CSRF token forever — enforce the undo window on the POST too
        if (!$this->transactionService->isDeletable($transaction)) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.not_deletable'));

            return $this->redirectToRoute('users_detail', $back, Response::HTTP_SEE_OTHER);
        }

        try {
            $this->transactionService->revertTransaction($txId);
            $this->addFlash('success', $this->translator->trans('transactions.flash.undo_success'));
            $this->addFlash('transaction_success', '1');
        } catch (TransactionNotFoundException) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.generic'));
        } catch (TransactionNotDeletableException) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.not_deletable'));
        } catch (\Throwable $e) {
            $this->logger->error('Undo failed unexpectedly.', ['exception' => $e, 'user' => $user->getId(), 'tx' => $txId]);
            $this->addFlash('error', $this->translator->trans('transactions.errors.generic'));
        }

        if ('history' === $return) {
            return $this->redirectToRoute('users_transactions', $back, Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('users_detail', $back, Response::HTTP_SEE_OTHER);
    }
}
