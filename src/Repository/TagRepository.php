<?php

namespace App\Repository;

use App\Entity\Tag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Tag>
 */
class TagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tag::class);
    }

    /**
     * Joins the links, so getUsageCount() costs no query per tag.
     *
     * @return list<Tag>
     */
    public function findAllWithUsage(): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('at')
            ->leftJoin('t.articleTags', 'at')
            ->getQuery()
            ->getResult();
    }

    public function findByTag(string $tag): ?Tag
    {
        return $this->findOneBy(['tag' => $tag]);
    }
}
