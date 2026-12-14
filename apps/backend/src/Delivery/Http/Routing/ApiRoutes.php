<?php

declare(strict_types=1);

namespace App\Delivery\Http\Routing;

use App\Delivery\Http\Controller\HealthController;
use App\Delivery\Http\Controller\HomeController;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

final readonly class ApiRoutes
{
    public function __construct(
        private HomeController $homeController,
        private HealthController $healthController,
    ) {}

    public function register(App $app): void
    {
        $app->group('/api/v1', function (RouteCollectorProxy $group): void {
            $group->get('', $this->homeController);
            $group->get('/health', $this->healthController);
        });
    }
}
