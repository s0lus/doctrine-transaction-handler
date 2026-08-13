<?php

declare(strict_types=1);

namespace Sbooker\TransactionManager;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineTransactionHandler implements TransactionHandler
{
    private EntityManagerInterface $em;

    /** @var null|\Closure():EntityManagerInterface */
    private ?\Closure $entityManagerFactory;

    /**
     * @param null|callable():EntityManagerInterface $entityManagerFactory Produces a working entity manager
     *        after doctrine has closed the current one, e.g. `fn() => $registry->resetManager()`.
     */
    public function __construct(EntityManagerInterface $em, ?callable $entityManagerFactory = null)
    {
        $this->em = $em;
        $this->entityManagerFactory =
            null === $entityManagerFactory ? null : \Closure::fromCallable($entityManagerFactory);
    }

    public function begin(): void
    {
        $this->reopenEntityManager();

        $this->getEntityManager()->beginTransaction();
    }

    /**
     * @param array $entities
     * @throws \Exception
     */
    public function commit(array $entities): void
    {
        if (!$this->getEntityManager()->isOpen()) {
            throw new \Exception('Entity manager closed');
        }

        try {
            $this->getEntityManager()->flush();
            $this->getEntityManager()->commit();
            $this->clear();
        } catch (UniqueConstraintViolationException $exception) {
            throw new UniqueConstraintViolation($exception->getMessage(), $exception->getCode(), $exception);
        }
    }

    public function rollback(): void
    {
        try {
            if ($this->isTransactionActive()) {
                $this->getEntityManager()->rollback();
            }
        } finally {
            $this->clear();
            $this->reopenEntityManager();
        }
    }

    public function clear(): void
    {
        if (!$this->isTransactionActive()) {
            $this->getEntityManager()->clear();
        }
    }

    public function persist(object $entity): void
    {
        $this->getEntityManager()->persist($entity);
    }

    public function detach(object $entity): void
    {
        $this->getEntityManager()->getUnitOfWork()->detach($entity);
    }

    public function getLocked(string $entityClassName, $entityId): ?object
    {
        return $this->getEntityManager()->getRepository($entityClassName)->find($entityId, LockMode::PESSIMISTIC_WRITE);
    }

    private function getEntityManager(): EntityManagerInterface
    {
        return $this->em;
    }

    private function isTransactionActive(): bool
    {
        return $this->getEntityManager()->getConnection()->isTransactionActive();
    }

    private function reopenEntityManager(): void
    {
        if (null === $this->entityManagerFactory || $this->getEntityManager()->isOpen()) {
            return;
        }

        $this->em = $this->createEntityManager();
    }

    private function createEntityManager(): EntityManagerInterface
    {
        $em = ($this->entityManagerFactory)();

        if (!$em instanceof EntityManagerInterface) {
            throw new \RuntimeException(
                sprintf('Entity manager factory must return an instance of %s.', EntityManagerInterface::class)
            );
        }

        if (!$em->isOpen()) {
            throw new \RuntimeException('Entity manager factory returned a closed entity manager.');
        }

        return $em;
    }
}
