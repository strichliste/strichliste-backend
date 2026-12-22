<?php

namespace App\Controller\Ui;

use App\Entity\Article;
use App\Exception\ArticleTagAlreadyExistsException;
use App\Exception\TagNotFoundException;
use App\Service\ArticleService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class ArticleTagController extends AbstractController
{
    public function __construct(
        private readonly ArticleService $articleService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/articles/{id}/tags', name: 'articles_tags_add', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function add(Article $article, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('add_tag'.$article->getId(), $request->request->getString('_token'))) {
            return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
        }

        $name = trim($request->request->getString('tag'));
        if ('' === $name || mb_strlen($name) > 64) {
            $this->addFlash('error', $this->translator->trans('articles.tags.errors.invalid'));

            return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
        }

        try {
            $this->articleService->addTag($article, $name);
            $this->addFlash('success', $this->translator->trans('articles.tags.added'));
        } catch (ArticleTagAlreadyExistsException) {
            $this->addFlash('error', $this->translator->trans('articles.tags.errors.already_attached'));
        }

        return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/articles/{id}/tags/{tid}/delete', name: 'articles_tags_delete', methods: ['POST'], requirements: ['id' => '\d+', 'tid' => '\d+'])]
    public function delete(Article $article, int $tid, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete_tag'.$tid, $request->request->getString('_token'))) {
            return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
        }

        try {
            $this->articleService->removeTag($article, $tid);
            $this->addFlash('success', $this->translator->trans('articles.tags.removed'));
        } catch (TagNotFoundException) {
            // already removed, e.g. from another tab
        }

        return $this->redirectToRoute('articles_edit', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
    }
}
