<?php

namespace Tnt\Account\Tests;

use Oak\Config\Repository;
use Oak\Container\Container;
use Oak\Contracts\Config\RepositoryInterface;
use Oak\Contracts\Dispatcher\DispatcherInterface;
use Oak\Dispatcher\Dispatcher;
use Oak\Facade;

/**
 * Boots just enough of Oak for the Config and Dispatcher facades the traits
 * and Authentication use. No database, no session, no dry.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Container
     */
    protected $container;

    /**
     * @var array<int, array{0: string, 1: object}>
     */
    protected $dispatched = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new Container();
        $this->container->instance(
            RepositoryInterface::class,
            new Repository(['accounts' => []])
        );
        $this->container->singleton(
            DispatcherInterface::class,
            Dispatcher::class
        );

        Facade::setContainer($this->container);
    }

    /**
     * @param array<string, mixed> $accounts
     */
    protected function setAccountsConfig(array $accounts): void
    {
        $this->container->instance(
            RepositoryInterface::class,
            new Repository(['accounts' => $accounts])
        );
    }

    /**
     * Record every dispatch of the given event classes.
     *
     * @param string[] $events
     */
    protected function recordEvents(array $events): void
    {
        $dispatcher = $this->container->get(DispatcherInterface::class);

        foreach ($events as $event) {
            $dispatcher->addListener($event, function ($payload) use ($event) {
                $this->dispatched[] = [$event, $payload];
            });
        }
    }

    /**
     * @param string $event
     * @return int
     */
    protected function dispatchCount(string $event): int
    {
        return count(
            array_filter($this->dispatched, function (array $entry) use (
                $event
            ) {
                return $entry[0] === $event;
            })
        );
    }
}
