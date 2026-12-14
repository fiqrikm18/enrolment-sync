<?php

declare(strict_types=1);

namespace App\Delivery\Http\Routing;

use App\Delivery\Http\Controller\HealthController;
use App\Delivery\Http\Controller\HomeController;
use App\Delivery\Http\Controller\ImportController;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

final readonly class ApiRoutes
{
    public function __construct(
        private HomeController $homeController,
        private HealthController $healthController,
        private ImportController $importController,
    ) {}

    public function register(App $app): void
    {
        $app->group('/api/v1', function (RouteCollectorProxy $group): void {
            $group->get('', $this->homeController);
            $group->get('/health', $this->healthController);

            $group->post('/imports', [$this->importController, 'preview']);
            $group->get('/imports/{id}', [$this->importController, 'show']);
            $group->get('/imports/{id}/rows', [$this->importController, 'rows']);
            $group->post('/imports/{id}/apply', [$this->importController, 'apply']);
        });
    }
}
