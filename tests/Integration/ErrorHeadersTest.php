<?php

namespace Wexample\SymfonyApi\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Wexample\SymfonyApi\EventSubscriber\ApiEventSubscriber;
use Wexample\SymfonyApi\Tests\Fixtures\App\Controller\DeviceApiController;

/**
 * An error answered in the api's envelope still carries what its exception
 * says in headers: when to come back, how to authenticate.
 */
class ErrorHeadersTest extends KernelTestCase
{
    public function testTheHeadersOfAnHttpExceptionAreOnItsAnswer(): void
    {
        self::bootKernel();
        $request = Request::create('/api/device/whoami');
        $request->attributes->set('_controller', DeviceApiController::class . '::whoami');
        // What an action does of a quota of its own, once spent.
        $event = new ExceptionEvent(self::$kernel, $request, HttpKernelInterface::MAIN_REQUEST, new TooManyRequestsHttpException(30, 'Quota spent.'));

        self::getContainer()->get(ApiEventSubscriber::class)->onKernelException($event);
        $response = $event->getResponse();

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame('Quota spent.', json_decode($response->getContent(), true)['message']);
        $this->assertSame('30', $response->headers->get('Retry-After'));
        $this->assertSame('application/json', $response->headers->get('Content-Type'));
    }
}
