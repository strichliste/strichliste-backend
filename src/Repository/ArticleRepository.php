<?php

namespace App\Repository;

use App\Entity\Article;
use App\Entity\Transaction;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Article>
 */
class ArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    public function findOneActive(int|string $id): ?Article
    {
        return $this->findOneBy(['active' => true, 'id' => $id]);
    }

    public function countActive(): int
    {
        return $this->count([
            'active' => true,
        ]);
    }

    /**
     * @return list<Article> what the user bought most often and can still buy
     */
    public function findFavorites(User $user, int $limit): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('COUNT(t.id) AS HIDDEN purchases')
            ->innerJoin(Transaction::class, 't', Join::ON, 't.article = a')
            ->where('t.user = :user')
            ->andWhere('t.deleted = false')
            ->andWhere('a.active = true')
            ->setParameter('user', $user)
            ->groupBy('a')
            ->orderBy('purchases', \SortDirection::Descending)
            ->addOrderBy('a.name')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Article> what the user bought most often first, then what everyone bought most often, then by name
     */
    public function findActiveForUser(User $user): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('COUNT(t.id) AS HIDDEN purchases')
            ->leftJoin(Transaction::class, 't', Join::ON, 't.article = a AND t.user = :user AND t.deleted = false')
            ->where('a.active = true')
            ->setParameter('user', $user)
            ->groupBy('a')
            ->orderBy('purchases', \SortDirection::Descending)
            ->addOrderBy('a.usageCount', \SortDirection::Descending)
            ->addOrderBy('a.name')
            ->getQuery()
            ->getResult();
    }
}
