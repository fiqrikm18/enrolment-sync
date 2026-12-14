<?php

declare(strict_types=1);

namespace App\Delivery\Http\Controller;

use App\Delivery\Http\Response\JsonResponseFactory;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class HomeController
{
    public function __construct(
        private JsonResponseFactory $responseFactory,
    ) {}

    public function __invoke(RequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->create([
            'application' => 'Enrolment Sync',
            'status' => 'running',
        ]);
    }
}
