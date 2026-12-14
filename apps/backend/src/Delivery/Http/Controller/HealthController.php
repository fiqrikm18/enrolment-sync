<?php

declare(strict_types=1);

namespace App\Delivery\Http\Controller;

use App\Delivery\Http\Response\JsonResponseFactory;
use PDO;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class HealthController
{
    public function __construct(
        private PDO $pdo,
        private JsonResponseFactory $responseFactory,
    ) {}

    public function __invoke(RequestInterface $request): ResponseInterface
    {
        $this->pdo->query('SELECT 1');

        return $this->responseFactory->create([
            'status' => 'ok',
            'database' => 'connected',
        ]);
    }
}
