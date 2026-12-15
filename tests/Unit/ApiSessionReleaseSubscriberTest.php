<?php

namespace Wexample\SymfonyApi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyApi\EventSubscriber\ApiSessionReleaseSubscriber;

class ApiSessionReleaseSubscriberTest extends TestCase
{
    public function testAReadOfTheApiLetsTheSessionGoBeforeItsAction(): void
    {
        $this->assertFalse($this->release('GET', new class () extends AbstractApiController {
            public function action(): void
            {
            }
        })->isStarted());
    }

    public function testAWriteKeepsIt(): void
    {
        $this->assertTrue($this->release('POST', new class () extends AbstractApiController {
            public function action(): void
            {
            }
        })->isStarted());
    }

    public function testAPageKeepsIt(): void
    {
        $this->assertTrue($this->release('GET', new class () {
            public function action(): void
            {
            }
        })->isStarted());
    }

    private function release(string $method, object $controller): Session
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $request = Request::create('/_api/thing', $method);
        $request->setSession($session);

        (new ApiSessionReleaseSubscriber())->onController(new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            [$controller, 'action'],
            $request,
            HttpKernelInterface::MAIN_REQUEST
        ));

        return $session;
    }
}
