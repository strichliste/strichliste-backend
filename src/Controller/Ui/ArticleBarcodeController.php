<?php

namespace App\Controller\Ui;

use App\Entity\Article;
use App\Exception\ArticleBarcodeAlreadyExistsException;
use App\Exception\BarcodeNotFoundException;
use App\Service\ArticleService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class ArticleBarcodeController extends AbstractController
{
    public function __construct(
        private readonly ArticleService $articleService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/articles/{id}/barcodes', name: 'articles_barcodes_add', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function add(Article $article, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('add_barcode'.$article->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('transactions.errors.generic'));

            return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
        }

        $code = trim($request->request->getString('barcode'));
        if ('' === $code || mb_strlen($code) > 32) {
            $this->addFlash('error', $this->translator->trans('articles.barcodes.errors.invalid'));

            return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
        }

        try {
            $this->articleService->addBarcode($article, $code);
            $this->addFlash('success', $this->translator->trans('articles.barcodes.added'));
        } catch (ArticleBarcodeAlreadyExistsException $e) {
            $this->addFlash('error', $this->translator->trans('articles.barcodes.errors.taken', [
                '%other%' => $e->barcode->getArticle()->getName(),
            ]));
        }

        return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/articles/{id}/barcodes/{bid}/delete', name: 'articles_barcodes_delete', methods: ['POST'], requirements: ['id' => '\d+', 'bid' => '\d+'])]
    public function delete(Article $article, int $bid, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete_barcode'.$bid, $request->request->getString('_token'))) {
            return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
        }

        try {
            $this->articleService->removeBarcode($article, $bid);
            $this->addFlash('success', $this->translator->trans('articles.barcodes.removed'));
        } catch (BarcodeNotFoundException) {
            // already removed, e.g. from another tab
        }

        return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
    }
}
