<?php

namespace App\Service;

use App\Entity\Article;
use App\Entity\Transaction;
use App\Entity\User;
use App\Exception\AccountBalanceBoundaryException;
use App\Exception\ArticleInactiveException;
use App\Exception\ArticleNotFoundException;
use App\Exception\TransactionBoundaryException;
use App\Exception\TransactionInvalidException;
use App\Exception\TransactionNotDeletableException;
use App\Exception\TransactionNotFoundException;
use App\Exception\UserNotFoundException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class TransactionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $dispatcher,
        #[Autowire(env: 'bool:STRICHLISTE_PAYMENT_UNDO_ENABLED')] private readonly bool $undoEnabled,
        #[Autowire(env: 'bool:STRICHLISTE_PAYMENT_UNDO_DELETE')] private readonly bool $undoDeletes,
        #[Autowire(env: 'STRICHLISTE_PAYMENT_UNDO_TIMEOUT')] private readonly string $undoTimeout,
        #[Autowire(env: 'int:STRICHLISTE_PAYMENT_BOUNDARY_UPPER')] private readonly int $paymentUpper,
        #[Autowire(env: 'int:STRICHLISTE_PAYMENT_BOUNDARY_LOWER')] private readonly int $paymentLower,
        #[Autowire(env: 'int:STRICHLISTE_ACCOUNT_BOUNDARY_UPPER')] private readonly int $accountUpper,
        #[Autowire(env: 'int:STRICHLISTE_ACCOUNT_BOUNDARY_LOWER')] private readonly int $accountLower,
    ) {
    }

    /** @return list<array{tx: Transaction, deletable: bool}> */
    public function recentFor(User $user): array
    {
        $transactions = $this->entityManager->getRepository(Transaction::class)->findByUser($user, 5, 0);

        return array_map(fn (Transaction $tx) => ['tx' => $tx, 'deletable' => $this->isDeletable($tx)], $transactions);
    }

    // Preview a preset without changing the user. Writes still validate under lock.
    public function checkCashAmount(User $user, int $cents): void
    {
        $this->checkTransactionBoundary($cents);
        $this->checkAccountBalanceBoundary($user, $cents);
    }

    public function isDeletable(Transaction $transaction): bool
    {
        if ($transaction->isDeleted()) {
            return false;
        }

        if (!$this->undoEnabled) {
            return false;
        }

        if ('' !== $this->undoTimeout) {
            $dateTime = new \DateTime();
            $dateTime->sub(\DateInterval::createFromDateString($this->undoTimeout));

            if ($transaction->getCreated() < $dateTime) {
                return false;
            }
        }

        return true;
    }

    /**
     * @throws AccountBalanceBoundaryException
     * @throws TransactionBoundaryException
     * @throws TransactionInvalidException
     */
    public function doTransaction(User $user, ?int $amount, ?string $comment = null, ?int $quantity = 1, ?int $articleId = null, ?int $recipientId = null): Transaction
    {
        $transaction = $this->book($user, $amount, $comment, $quantity, $articleId, $recipientId);
        $this->dispatcher->dispatch($transaction, 'transaction.created');

        return $transaction;
    }

    // without the event: inside a split it could still be rolled back
    private function book(User $user, ?int $amount, ?string $comment, ?int $quantity, ?int $articleId, ?int $recipientId): Transaction
    {
        if (($recipientId || $articleId) && $amount > 0) {
            throw new TransactionInvalidException('Amount can\'t be positive when sending money or buying an article');
        }

        $senderId = $user->getId();

        return $this->entityManager->wrapInTransaction(function () use ($senderId, $amount, $comment, $quantity, $articleId, $recipientId) {
            $transaction = new Transaction();
            $transaction->setComment($comment);

            $userRepo = $this->entityManager->getRepository(User::class);

            $userIds = $recipientId ? [$senderId, $recipientId] : [$senderId];
            sort($userIds, SORT_NUMERIC);

            $lockedUsers = [];
            foreach ($userIds as $id) {
                $u = $userRepo->find($id);
                if (!$u) {
                    throw new UserNotFoundException($id);
                }
                $this->lockAndRefresh($u);
                $lockedUsers[$id] = $u;
            }

            $article = null;
            if ($articleId) {
                $article = $this->entityManager->getRepository(Article::class)->find($articleId);
                if (!$article) {
                    throw new ArticleNotFoundException($articleId);
                }
                $this->lockAndRefresh($article);

                if (!$article->isActive()) {
                    throw new ArticleInactiveException($article);
                }

                $transaction->setQuantity($quantity ?: 1);

                $amount ??= $article->getAmount() * $transaction->getQuantity() * -1;

                $transaction->setArticle($article);

                $article->incrementUsageCount();
                $this->entityManager->persist($article);
            }

            // a deposit/dispense/transfer needs an explicit amount; only the article
            // path derives one. Without this guard setAmount(null) throws a raw
            // TypeError (unhandled 500) instead of the 400 envelope for e.g. `{}`.
            if (null === $amount) {
                throw new TransactionInvalidException('amount is required unless buying an article');
            }

            if ($recipientId) {
                $recipient = $lockedUsers[$recipientId];

                $recipientTransaction = new Transaction();
                $recipientTransaction->setAmount($amount * -1);
                $recipientTransaction->setArticle($article);
                $recipientTransaction->setComment($comment);
                $recipientTransaction->setUser($recipient);

                $recipientTransaction->setSenderTransaction($transaction);
                $transaction->setRecipientTransaction($recipientTransaction);

                $recipient->addBalance($amount * -1);
                $this->checkAccountBalanceBoundary($recipient);

                $this->entityManager->persist($recipientTransaction);
                $this->entityManager->persist($recipient);
            }

            $sender = $lockedUsers[$senderId];

            $transaction->setUser($sender);
            $transaction->setAmount($amount);
            $this->checkTransactionBoundary($amount);

            $sender->addBalance($amount);
            $this->checkAccountBalanceBoundary($sender);

            $this->entityManager->persist($transaction);
            $this->entityManager->persist($sender);

            return $transaction;
        });
    }

    /**
     * Deposit (positive) or dispense (negative) cents on a single user account.
     */
    public function createForUser(User $user, int $cents, ?string $comment = null): Transaction
    {
        return $this->doTransaction($user, $cents, $comment);
    }

    /**
     * Transfer `$cents` (negative — debits the sender) from $sender to $recipient.
     */
    public function transferBetween(User $sender, User $recipient, int $cents, ?string $comment = null): Transaction
    {
        $debit = $cents > 0 ? -$cents : $cents;

        return $this->doTransaction($sender, $debit, $comment, null, null, $recipient->getId());
    }

    public function purchaseArticle(User $user, Article $article, int $quantity = 1, ?string $comment = null): Transaction
    {
        return $this->doTransaction($user, null, $comment, $quantity, $article->getId());
    }

    /**
     * Atomic: relies on use_savepoints so the nested book() calls roll
     * back as one unit. Locks all involved users in id order first so two
     * concurrent splits can't deadlock.
     *
     * @param User[] $participants
     * @param int[]  $perRowCents  debit per row in cents; sums to the operator's total
     *
     * @return Transaction[] sender-side transaction per participant
     *
     * @throws AccountBalanceBoundaryException
     * @throws TransactionBoundaryException
     * @throws TransactionInvalidException
     */
    public function doSplit(array $participants, User $recipient, array $perRowCents, ?string $comment = null): array
    {
        if (0 === count($participants)) {
            throw new TransactionInvalidException('split needs at least one participant');
        }
        if (count($participants) !== count($perRowCents)) {
            throw new TransactionInvalidException('participants and perRowCents must align');
        }
        foreach ($perRowCents as $c) {
            if ($c <= 0) {
                throw new TransactionInvalidException('per-row amount must be a positive int');
            }
        }

        $transactions = $this->entityManager->wrapInTransaction(function () use ($participants, $recipient, $perRowCents, $comment) {
            // take every lock upfront; book()'s own locking is then a no-op
            $allIds = array_unique(array_merge(
                [$recipient->getId()],
                array_map(fn (User $u) => $u->getId(), $participants),
            ));
            sort($allIds, SORT_NUMERIC);
            $userRepo = $this->entityManager->getRepository(User::class);
            foreach ($allIds as $uid) {
                $u = $userRepo->find($uid);
                if (null !== $u) {
                    $this->lockAndRefresh($u);
                }
            }

            $results = [];
            foreach ($participants as $idx => $participant) {
                $results[] = $this->book(
                    $participant,
                    -$perRowCents[$idx],
                    $comment,
                    null,
                    null,
                    $recipient->getId(),
                );
            }

            return $results;
        });
        foreach ($transactions as $transaction) {
            $this->dispatcher->dispatch($transaction, 'transaction.created');
        }

        return $transactions;
    }

    /**
     * @throws TransactionNotFoundException
     * @throws TransactionNotDeletableException
     * @throws AccountBalanceBoundaryException
     * @throws TransactionBoundaryException
     * @throws TransactionInvalidException
     */
    public function revertTransaction(int $transactionId): Transaction
    {
        $reverted = $this->entityManager->wrapInTransaction(function () use ($transactionId) {
            $txRepo = $this->entityManager->getRepository(Transaction::class);

            $primaryTx = $txRepo->find($transactionId);
            if (!$primaryTx) {
                throw new TransactionNotFoundException($transactionId);
            }

            $transactionIds = [$primaryTx->getId()];
            $userIds = [$primaryTx->getUser()->getId()];

            $pairedTx = $primaryTx->getRecipientTransaction() ?? $primaryTx->getSenderTransaction();
            if ($pairedTx) {
                $transactionIds[] = $pairedTx->getId();
                $userIds[] = $pairedTx->getUser()->getId();
            }

            sort($transactionIds, SORT_NUMERIC);
            sort($userIds, SORT_NUMERIC);

            $lockedTx = [];
            foreach ($transactionIds as $id) {
                $t = $txRepo->find($id);
                if (!$t) {
                    throw new TransactionNotFoundException($id);
                }
                $this->lockAndRefresh($t);
                $lockedTx[$id] = $t;
            }

            $userRepo = $this->entityManager->getRepository(User::class);
            foreach ($userIds as $id) {
                $u = $userRepo->find($id);
                if (!$u) {
                    throw new UserNotFoundException($id);
                }
                $this->lockAndRefresh($u);
            }

            $articleRef = $primaryTx->getArticle();
            if ($articleRef) {
                $article = $this->entityManager->getRepository(Article::class)->find($articleRef->getId());
                if (!$article) {
                    throw new ArticleNotFoundException($articleRef->getId());
                }
                $this->lockAndRefresh($article);

                $article->decrementUsageCount();
                $this->entityManager->persist($article);
            }

            foreach ($lockedTx as $t) {
                if ($t->isDeleted()) {
                    throw new TransactionNotDeletableException($t);
                }
                $this->undoTransaction($t);
            }

            // a copy, because Doctrine clears the id of a removed row on flush
            return clone $lockedTx[$transactionId];
        });
        $this->dispatcher->dispatch($reverted, 'transaction.reverted');

        return $reverted;
    }

    /**
     * @throws AccountBalanceBoundaryException
     * @throws TransactionBoundaryException
     * @throws TransactionInvalidException
     */
    private function undoTransaction(Transaction $transaction): void
    {
        $user = $transaction->getUser();

        // only the account limit applies; the per-transaction limit must not block a reversal
        $user->addBalance($transaction->getAmount() * -1);
        $this->checkAccountBalanceBoundary($user);

        $transaction->setDeleted(true);
        if ($this->undoDeletes) {
            $this->entityManager->remove($transaction);
        } else {
            $this->entityManager->persist($transaction);
        }

        $this->entityManager->persist($user);
    }

    /**
     * @throws \Doctrine\ORM\Exception\ORMException
     * @throws \Doctrine\ORM\PessimisticLockException
     */
    private function lockAndRefresh(object $entity): void
    {
        $this->entityManager->lock($entity, LockMode::PESSIMISTIC_WRITE);
        $this->entityManager->refresh($entity);
    }

    /**
     * @throws TransactionBoundaryException
     * @throws TransactionInvalidException
     */
    private function checkTransactionBoundary(?int $amount): void
    {
        if (!$amount) {
            throw new TransactionInvalidException();
        }

        if ($amount > $this->paymentUpper) {
            throw new TransactionBoundaryException($amount, $this->paymentUpper);
        }

        if ($amount < $this->paymentLower) {
            throw new TransactionBoundaryException($amount, $this->paymentLower);
        }
    }

    /**
     * @throws AccountBalanceBoundaryException
     */
    private function checkAccountBalanceBoundary(User $user, int $delta = 0): void
    {
        $balance = $user->getBalance() + $delta;

        if ($balance > $this->accountUpper) {
            throw new AccountBalanceBoundaryException($user, $balance, $this->accountUpper);
        }

        if ($balance < $this->accountLower) {
            throw new AccountBalanceBoundaryException($user, $balance, $this->accountLower);
        }
    }
}
