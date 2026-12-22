<?php

namespace App\Service;

use App\Entity\Article;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;

class ArticleService
{
    public function __construct(
        private readonly TransactionRepository $transactionRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Purchases store their own amount but read the article's name, so only renaming
     * a purchased article archives it and continues with a copy; everything else is
     * edited in place. Returns the article callers should use afterwards.
     *
     * @param bool|null $active null = leave unchanged
     */
    public function update(Article $article, string $name, int $amountCents, ?bool $active = null): Article
    {
        if ($name === $article->getName() || 0 === $this->transactionRepository->getArticleReferenceCount($article)) {
            $article->setName($name);
            $article->setAmount($amountCents);
            if (null !== $active) {
                $article->setActive($active);
            }
            $this->entityManager->persist($article);
            $this->entityManager->flush();

            return $article;
        }

        return $this->entityManager->wrapInTransaction(function () use ($article, $name, $amountCents, $active) {
            $new = new Article();
            $new->setName($name);
            $new->setAmount($amountCents);
            // an article can only have one successor; renaming an old version again starts a new chain
            if (!$this->entityManager->getRepository(Article::class)->findOneBy(['precursor' => $article])) {
                $new->setPrecursor($article);
            }
            $new->setUsageCount($article->getUsageCount());
            $new->setActive($active ?? true);
            $this->entityManager->persist($new);

            foreach ($article->getBarcodes() as $barcode) {
                $barcode->setArticle($new);
                $this->entityManager->persist($barcode);
            }
            foreach ($article->getArticleTags() as $articleTag) {
                $articleTag->setArticle($new);
                $this->entityManager->persist($articleTag);
            }
            $article->setActive(false);
            $this->entityManager->persist($article);

            $this->entityManager->flush();

            return $new;
        });
    }

    /**
     * Soft-delete: remove the article's barcodes (freeing them for reuse) and
     * mark it inactive. Shared by the API and UI delete paths so they can't drift.
     */
    public function deactivate(Article $article): Article
    {
        foreach ($article->getBarcodes() as $barcode) {
            $this->entityManager->remove($barcode);
        }
        $article->setActive(false);
        $this->entityManager->flush();

        return $article;
    }

    /**
     * Build a new (unpersisted) article. Input is validated upstream by
     * {@see \App\Dto\Api\WriteArticleDto}; `$amountCents` is raw integer cents.
     */
    public function create(string $name, int $amountCents): Article
    {
        $article = new Article();
        $article->setName($name);
        $article->setAmount($amountCents);

        return $article;
    }
}
