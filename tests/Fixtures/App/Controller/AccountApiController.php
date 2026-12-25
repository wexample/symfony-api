<?php

namespace Wexample\SymfonyApi\Tests\Fixtures\App\Controller;

use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Validator\Constraints\Type;
use Wexample\SymfonyApi\Api\Attribute\ApiCache;
use Wexample\SymfonyApi\Api\Attribute\ApiResponseData;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\CustomQueryOption;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\DateQueryOption;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\SearchQueryOption;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\YearQueryOption;
use Wexample\SymfonyApi\Api\Class\ApiResponse;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyApi\Tests\Fixtures\App\Dto\AccountDto;

/**
 * An API route of the pages' session firewall.
 */
#[Route(path: '/_api/app/', name: 'api_app_')]
class AccountApiController extends AbstractApiController
{
    #[Route(path: 'account', name: 'account', methods: ['GET'])]
    #[DateQueryOption]
    #[YearQueryOption]
    #[SearchQueryOption]
    #[CustomQueryOption(key: 'tags', constraint: new Type(type: 'array'))]
    #[ApiResponseData(AccountDto::class)]
    public function account(#[CurrentUser] UserInterface $user): ApiResponse
    {
        return self::apiResponseSuccess(data: ['identifier' => $user->getUserIdentifier()]);
    }

    /**
     * The same account, its answer kept: each caller's is their own.
     */
    #[Route(path: 'account-kept', name: 'account_kept', methods: ['GET'])]
    #[ApiCache(maxAge: 60)]
    public function accountKept(#[CurrentUser] UserInterface $user): ApiResponse
    {
        return self::apiResponseSuccess(data: ['identifier' => $user->getUserIdentifier()]);
    }
}
