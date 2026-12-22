<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * @return list<User>
     */
    public function findAllEnabled(): array
    {
        return $this->getBaseQueryBuilder()
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<User>
     */
    public function findAllActive(?\DateTime $since): array
    {
        return $this->activeQueryBuilder($since)->getQuery()->getResult();
    }

    /**
     * @return list<User>
     */
    public function findAllInactive(?\DateTime $since): array
    {
        return $this->inactiveQueryBuilder($since)->getQuery()->getResult();
    }

    /**
     * @return array{users: list<User>, total: int}
     */
    public function findAllActivePaginated(?\DateTime $since, int $limit, int $offset): array
    {
        return $this->paginate($this->activeQueryBuilder($since), $limit, $offset);
    }

    /**
     * @return array{users: list<User>, total: int}
     */
    public function findAllInactivePaginated(?\DateTime $since, int $limit, int $offset): array
    {
        return $this->paginate($this->inactiveQueryBuilder($since), $limit, $offset);
    }

    public function findByIdentifier(int|string $identifier): ?User
    {
        if (is_numeric($identifier)) {
            return $this->find($identifier);
        }

        return $this->findByName($identifier);
    }

    public function findByName(string $name): ?User
    {
        return $this->findOneBy(['name' => $name]);
    }

    /** @return array{users: list<User>, total: int} */
    public function searchEnabledPaginated(string $query, int $limit, int $offset): array
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query);
        $matches = $this->getBaseQueryBuilder()
            ->andWhere("LOWER(u.name) LIKE LOWER(:query) ESCAPE '!'")
            ->setParameter('query', '%'.$escaped.'%');

        return $this->paginate($matches, $limit, $offset);
    }

    /**
     * @return array{users: list<User>, total: int}
     */
    private function paginate(QueryBuilder $users, int $limit, int $offset): array
    {
        $total = (clone $users)->select('COUNT(u.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();

        return [
            'users' => $users->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getResult(),
            'total' => (int) $total,
        ];
    }

    // no stale period configured: everybody counts as active
    private function activeQueryBuilder(?\DateTime $since): QueryBuilder
    {
        $users = $this->getBaseQueryBuilder();

        return $since ? $users->andWhere('u.updated >= :since')->setParameter('since', $since) : $users;
    }

    private function inactiveQueryBuilder(?\DateTime $since): QueryBuilder
    {
        $users = $this->getBaseQueryBuilder();

        return $since
            ? $users->andWhere('(u.updated IS NULL or u.updated <= :since)')->setParameter('since', $since)
            : $users->andWhere('1 = 0');
    }

    public function getBaseQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('u')
            ->select('u')
            ->where('u.disabled = false')
            ->orderBy('u.name');
    }
}
