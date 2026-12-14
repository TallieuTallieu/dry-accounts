<?php

namespace Tnt\Account\Tests;

use Oak\Session\Session;
use Oak\Session\SessionIdentifier;
use Tnt\Account\SessionUserStorage;
use Tnt\Account\Tests\Fakes\FakeCookie;
use Tnt\Account\Tests\Fakes\FakeUser;
use Tnt\Account\Tests\Fakes\FakeUserRepository;
use Tnt\Account\Tests\Fakes\InMemorySessionHandler;

/**
 * The session id rotation on login. PHPUnit buffers what a test prints and
 * writes its own report straight to STDOUT, so headers_sent() stays false.
 */
class SessionUserStorageTest extends TestCase
{
    /**
     * @var InMemorySessionHandler
     */
    private $handler;

    /**
     * @var FakeCookie
     */
    private $cookie;

    /**
     * @var FakeUserRepository
     */
    private $users;

    protected function setUp(): void
    {
        parent::setUp();

        $this->handler = new InMemorySessionHandler();
        $this->cookie = new FakeCookie();
        $this->users = new FakeUserRepository();
        $this->users->add(new FakeUser(7, 'jane@example.com'), 'secret');
    }

    private function session(bool $withCookie = true): Session
    {
        $session = new Session(
            'app',
            $this->handler,
            new SessionIdentifier(),
            $withCookie ? $this->cookie : null
        );

        $this->container->instance(Session::class, $session);

        return $session;
    }

    public function test_storing_the_user_moves_the_session_to_a_new_id(): void
    {
        $session = $this->session();
        $session->start();
        $oldId = $session->getId();
        $session->set('cart', 'kept');
        $session->save();

        (new SessionUserStorage($this->users))->store(
            $this->users->withIdentifier(7)
        );

        $newId = $session->getId();

        $this->assertNotSame($oldId, $newId);
        $this->assertSame($newId, $this->cookie->get('session_app'));
        $this->assertArrayNotHasKey($oldId, $this->handler->sessions);
        $this->assertSame(
            ['cart' => 'kept', 'user' => 7],
            unserialize($this->handler->sessions[$newId])
        );
    }

    public function test_a_session_that_was_never_started_is_not_started_by_a_login(): void
    {
        $session = $this->session();

        (new SessionUserStorage($this->users))->store(
            $this->users->withIdentifier(7)
        );

        $this->assertNull($session->getId());
        $this->assertSame([], $this->cookie->values);
        $this->assertSame([], $this->handler->sessions);
    }

    public function test_a_session_that_cannot_send_a_cookie_keeps_its_id(): void
    {
        $session = $this->session(false);
        $session->setId('abc123');

        (new SessionUserStorage($this->users))->store(
            $this->users->withIdentifier(7)
        );

        $this->assertSame('abc123', $session->getId());
        $this->assertSame(
            ['user' => 7],
            unserialize($this->handler->sessions['abc123'])
        );
    }
}
