<?php

namespace App\Tests\Service;

use App\Entity\Article;
use App\Entity\Transaction;
use App\Entity\User;
use App\Service\ArticleService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ArticleServiceTest extends KernelTestCase
{
    public function testOnlyRenamingAPurchasedArticleCopiesIt(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $service = static::getContainer()->get(ArticleService::class);

        $user = new User()->setName('article-service-buyer');
        $article = new Article()->setName('Mate')->setAmount(150);
        $em->persist($user);
        $em->persist($article);
        $em->persist(new Transaction()->setUser($user)->setAmount(-150)->setArticle($article));
        $em->flush();

        self::assertSame($article, $service->update($article, 'Mate', 200, false));
        self::assertSame(200, $article->getAmount());
        self::assertFalse($article->isActive());

        $renamed = $service->update($article, 'Mate Zero', 200, true);
        self::assertNotSame($article, $renamed);
        self::assertSame($article, $renamed->getPrecursor());
        self::assertSame('Mate', $article->getName());

        // the old version already has a successor; this used to violate the unique precursor index
        $again = $service->update($article, 'Mate Classic', 200, true);
        self::assertNull($again->getPrecursor());
    }
}
