<?php

namespace App\Service;

use App\Entity\Article;
use App\Entity\ArticleTag;
use App\Entity\Barcode;
use App\Entity\Tag;
use App\Exception\ArticleBarcodeAlreadyExistsException;
use App\Exception\ArticleTagAlreadyExistsException;
use App\Exception\BarcodeNotFoundException;
use App\Exception\TagNotFoundException;
use App\Repository\BarcodeRepository;
use App\Repository\TagRepository;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;

class ArticleService
{
    public function __construct(
        private readonly TransactionRepository $transactionRepository,
        private readonly TagRepository $tagRepository,
        private readonly BarcodeRepository $barcodeRepository,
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

    public function create(string $name, int $amountCents): Article
    {
        $article = new Article()->setName($name)->setAmount($amountCents);
        $this->entityManager->persist($article);
        $this->entityManager->flush();

        return $article;
    }

    /**
     * @throws ArticleTagAlreadyExistsException
     */
    public function addTag(Article $article, string $name): void
    {
        $tag = $this->tagRepository->findByTag($name);
        if ($tag && $article->hasTag($tag)) {
            throw new ArticleTagAlreadyExistsException($article, $tag);
        }

        $article->addTag($tag ?? new Tag($name));
        $this->entityManager->flush();
    }

    /**
     * Also deletes the tag itself once no article uses it.
     *
     * @throws TagNotFoundException
     */
    public function removeTag(Article $article, int $tagId): void
    {
        $repository = $this->entityManager->getRepository(ArticleTag::class);
        $articleTag = $repository->findOneBy(['article' => $article, 'tag' => $tagId]);
        if (!$articleTag) {
            throw new TagNotFoundException($tagId);
        }

        $this->entityManager->wrapInTransaction(function () use ($repository, $articleTag) {
            $tag = $articleTag->getTag();
            $this->entityManager->remove($articleTag);
            $this->entityManager->flush();

            // count in the database: a loaded collection can miss a concurrent change
            if (0 === $repository->count(['tag' => $tag])) {
                $this->entityManager->remove($tag);
            }
        });
    }

    /**
     * @throws ArticleBarcodeAlreadyExistsException
     */
    public function addBarcode(Article $article, string $code): void
    {
        $existing = $this->barcodeRepository->findByBarcode($code);
        if ($existing) {
            throw new ArticleBarcodeAlreadyExistsException($existing);
        }

        $article->addBarcode(new Barcode($code));
        $this->entityManager->flush();
    }

    /**
     * @throws BarcodeNotFoundException
     */
    public function removeBarcode(Article $article, int $barcodeId): void
    {
        $barcode = $this->barcodeRepository->findOneBy(['id' => $barcodeId, 'article' => $article]);
        if (!$barcode) {
            throw new BarcodeNotFoundException($barcodeId);
        }

        $this->entityManager->remove($barcode);
        $this->entityManager->flush();
    }
}
