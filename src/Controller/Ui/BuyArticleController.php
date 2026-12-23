<?php

namespace App\Controller\Ui;

use App\Entity\User;
use App\Exception\AccountBalanceBoundaryException;
use App\Exception\ArticleInactiveException;
use App\Exception\ArticleNotFoundException;
use App\Exception\TransactionBoundaryException;
use App\Exception\TransactionInvalidException;
use App\Repository\ArticleRepository;
use App\Repository\BarcodeRepository;
use App\Service\TransactionErrorMessage;
use App\Service\TransactionService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\Turbo\TurboBundle;

class BuyArticleController extends AbstractController
{
    public function __construct(
        private readonly ArticleRepository $articleRepository,
        private readonly BarcodeRepository $barcodeRepository,
        private readonly TransactionService $transactionService,
        private readonly TransactionErrorMessage $errors,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'bool:STRICHLISTE_ARTICLE_ENABLED')] private readonly bool $enabled,
    ) {
    }

    #[Route('/user/{id}/transactions/buy', name: 'transactions_buy', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function buy(User $user, Request $request): Response
    {
        if (!$this->enabled) {
            throw $this->createNotFoundException();
        }

        $tab = 'cash' === $request->request->getString('return') ? 'cash' : 'buy';

        if (!$this->isCsrfTokenValid('buy'.$user->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.generic'));

            return $this->redirectToRoute('users_detail', ['id' => $user->getId(), 'tab' => $tab], Response::HTTP_SEE_OTHER);
        }

        // the buy tab is hidden for disabled users, but enforce it on the POST too
        if ($user->isDisabled()) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.account_disabled'));

            return $this->redirectToRoute('users_detail', ['id' => $user->getId(), 'tab' => $tab], Response::HTTP_SEE_OTHER);
        }

        $articleId = $request->request->getString('articleId');
        $code = trim($request->request->getString('barcode'));

        $article = null;
        if ('' !== $articleId) {
            $article = $this->articleRepository->findOneActive((int) $articleId);
        } elseif ('' !== $code) {
            $barcode = $this->barcodeRepository->findByBarcode($code);
            if ($barcode) {
                $article = $barcode->getArticle();
            }
        }

        if (!$article) {
            $this->addFlash('error', $this->translator->trans('' !== $articleId ? 'articles.errors.inactive' : 'user.buy.errors.unknown_barcode', ['%barcode%' => $code]));

            return $this->redirectToRoute('users_detail', ['id' => $user->getId(), 'tab' => $tab], Response::HTTP_SEE_OTHER);
        }

        try {
            $tx = $this->transactionService->purchaseArticle($user, $article);
            $this->addFlash('success', $this->translator->trans('user.buy.success', [
                '%article%' => $article->getName(),
            ]));
            $this->addFlash('transaction_success', '1');
        } catch (TransactionBoundaryException|AccountBalanceBoundaryException|TransactionInvalidException $e) {
            $this->addFlash('error', $this->errors->describe($e));
        } catch (ArticleInactiveException) {
            $this->addFlash('error', $this->translator->trans('articles.errors.inactive'));
        } catch (ArticleNotFoundException) {
            $this->addFlash('error', $this->translator->trans('articles.errors.not_found'));
        } catch (\Throwable $e) {
            $this->logger->error('Article purchase failed unexpectedly.', ['exception' => $e, 'user' => $user->getId()]);
            $this->addFlash('error', $this->translator->trans('transactions.errors.generic'));
        }

        if (isset($tx)) {
            // Leave the picker untouched, including its order, search text and scroll position.
            if ('buy' === $tab && TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
                return $this->render('users/_purchase.stream.html.twig', [
                    'user' => $user,
                    'activeTab' => 'buy',
                    'receipt' => ['tx' => $tx, 'deletable' => $this->transactionService->isDeletable($tx)],
                    'recentTransactions' => $this->transactionService->recentFor($user),
                ], new Response(headers: ['Content-Type' => TurboBundle::STREAM_MEDIA_TYPE]));
            }
            $this->addFlash('receipt', $tx->getId());
        }

        return $this->redirectToRoute('users_detail', ['id' => $user->getId(), 'tab' => $tab], Response::HTTP_SEE_OTHER);
    }
}
