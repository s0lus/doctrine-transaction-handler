[Read in Russian](README.md)

# Doctrine Transaction Handler (`sbooker/doctrine-transaction-handler`)

[![Latest Version][badge-release]][release]
[![Software License][badge-license]][license]
[![PHP Version][badge-php]][php]
[![Total Downloads][badge-downloads]][downloads]

A ready-to-use `TransactionHandler` implementation for integrating [sbooker/transaction-manager](https://github.com/sbooker/transaction-manager) with Doctrine ORM.

## Library's Purpose

This library is a "bridge" between the abstract transaction manager and the Doctrine ORM. It saves you from having to write your own adapter.

The library also solves the fundamental problem of **memory and state management in long-running processes** (workers, consumers), which is one of the use cases for `transaction-manager`.

## Key Features

*   **Automatic Memory and State Management:** After each successful commit, the handler calls `EntityManager::clear()`. This is **critically important** for long-running processes and provides:
    *   **Memory Leak Prevention:** The Unit of Work does not grow indefinitely.
    *   **Data Freshness Guarantee:** On each new iteration, entities will be re-loaded from the DB.
    *   **Operation Isolation:** The state of the previous transaction does not affect the next one.
*   **Failure Recovery:** A single failed transaction does not break the whole long-running process: the handler rolls back the transaction left open and, when a factory is given, replaces the `EntityManager` closed by Doctrine.
*   **Ready-to-use Solution:** Just install and use.
*   **Pessimistic Locking:** Guarantees data integrity during concurrent access out of the box (`LockMode::PESSIMISTIC_WRITE`).
*   **Correct Exception Handling:** Properly converts `UniqueConstraintViolationException` into `UniqueConstraintViolation` from `transaction-manager`.

## Installation

```bash
composer require sbooker/doctrine-transaction-handler
```
**Dependencies:**
*   `sbooker/transaction-manager`
*   `doctrine/orm`

## Usage

Using the library comes down to a single step: creating an instance of `DoctrineTransactionHandler` and passing it to the `TransactionManager`.

```php
// bootstrap.php or your DI container

use Doctrine\ORM\EntityManagerInterface;
use Sbooker\TransactionManager\TransactionManager;
use Sbooker\TransactionManager\DoctrineTransactionHandler;

/** @var EntityManagerInterface $entityManager */

// 1. Create the handler, passing the EntityManager to it
$transactionHandler = new DoctrineTransactionHandler($entityManager);

// 2. Create the transaction manager
$transactionManager = new TransactionManager($transactionHandler);

// 3. Done! Now use $transactionManager in your application code
$transactionManager->transactional(function () {
    // ... your code ...
});
// After this block executes successfully, $entityManager->clear() will be called automatically.
```

After this simple setup, you can fully use the `TransactionManager` throughout your application as described in its [documentation](https://github.com/sbooker/transaction-manager).

## Failure Recovery

On any `flush()` failure — a deadlock, a constraint violation, a lost connection — Doctrine closes the `EntityManager` and never reopens it. The transaction opened by `begin()` stays active meanwhile: Doctrine only rolls back its own nested one. In a worker this means a single failed transaction holds database locks and breaks every following iteration.

The handler takes care of both:

*   it rolls back the transaction left open, so locks are released right away instead of when the connection returns to the pool. This always happens;
*   it replaces the closed `EntityManager` before the next transaction starts — but only through a factory passed as the second constructor argument.

The handler does not build an `EntityManager` on its own: swapping one in behind the container's back would hand the reopened manager to the handler alone and leave the rest of the application with the closed one. So you decide where the new manager comes from:

```php
use Doctrine\Persistence\ManagerRegistry;

/** @var ManagerRegistry $registry */

$transactionHandler = new DoctrineTransactionHandler(
    $registry->getManager(),
    fn () => $registry->resetManager()
);
```

The factory is called only after Doctrine has closed the current `EntityManager`, and must return an open `EntityManagerInterface`. Without a factory a closed `EntityManager` is not reopened, and the next transaction fails with `Entity manager closed`.

### Symfony configuration

A closure cannot be expressed in YAML, so the factory is assembled from the container instead: a non-shared service produced by `resetManager()`, injected as a `!service_closure`.

```yaml
services:
    app.doctrine.reopened_entity_manager:
        class: Doctrine\ORM\EntityManagerInterface
        factory: ['@doctrine', 'resetManager']
        shared: false
        public: false

    Sbooker\TransactionManager\DoctrineTransactionHandler:
        arguments:
            - '@doctrine.orm.default_entity_manager'
            - !service_closure '@app.doctrine.reopened_entity_manager'

    Sbooker\TransactionManager\TransactionManager:
        arguments:
            - '@Sbooker\TransactionManager\DoctrineTransactionHandler'
```

`shared: false` is required: otherwise the container caches the first result and the handler gets the already closed `EntityManager` after the next failure. For a manager other than `default`, add `arguments: ['name']` — those are the arguments of `resetManager()`.

## License
See [LICENSE][license] file.

[badge-release]: https://img.shields.io/packagist/v/sbooker/doctrine-transaction-handler.svg?style=flat-square
[badge-license]: https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square
[badge-php]: https://img.shields.io/packagist/php-v/sbooker/doctrine-transaction-handler.svg?style=flat-square
[badge-downloads]: https://img.shields.io/packagist/dt/sbooker/doctrine-transaction-handler.svg?style=flat-square

[release]: https://packagist.org/packages/sbooker/doctrine-transaction-handler
[license]: https://github.com/sbooker/doctrine-transaction-handler/blob/master/LICENSE
[php]: https://php.net
[downloads]: https://packagist.org/packages/sbooker/doctrine-transaction-handler

[badge-release]: https://img.shields.io/packagist/v/sbooker/doctrine-transaction-handler.svg?style=flat-square
[badge-license]: https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square
[badge-php]: https://img.shields.io/packagist/php-v/sbooker/doctrine-transaction-handler.svg?style=flat-square
[badge-downloads]: https://img.shields.io/packagist/dt/sbooker/doctrine-transaction-handler.svg?style=flat-square

[release]: https://img.shields.io/packagist/v/sbooker/doctrine-transaction-handler
[license]: https://github.com/sbooker/doctrine-transaction-handler/blob/master/LICENSE
[php]: https://php.net
[downloads]: https://packagist.org/packages/sbooker/doctrine-transaction-handler