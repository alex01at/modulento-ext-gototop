<?php

declare(strict_types=1);

namespace Modulento\GoToTop;

use Modulento\Core\App;
use Modulento\Core\Extension\Extension as ExtensionContract;
use Modulento\Core\Extension\Registrar;
use Modulento\Core\Support\Router;

/**
 * A button on every public page that takes visitors back to the top. How it
 * looks and where it sits is chosen under Administration -> System -> Go to
 * top; the values live in one setting, so there is no table of its own.
 */
final class Extension implements ExtensionContract
{
    private const ICON = '<circle cx="12" cy="12" r="9"/><path d="M8 13l4-4 4 4"/>';

    public function register(Registrar $registrar): void
    {
        $registrar->routes(function (Router $router): void {
            $router->get('/go-to-top/{file}', [SettingsController::class, 'stylesheet'], Router::PUBLIC);
            $router->get('/admin/go-to-top', [SettingsController::class, 'form'], 'core.settings.manage');
            $router->post('/admin/go-to-top', [SettingsController::class, 'save'], 'core.settings.manage');
        });

        $registrar->adminMenu('gototop.menu', '/admin/go-to-top', 'core.settings.manage', 'system', self::ICON);
        $registrar->adminDashboardCard('/admin/go-to-top', 'gototop.card');

        $registrar->bodyScript('@gototop/button.twig', function (App $app): array {
            $style = Style::load($app->settings);

            return ['style' => $style->values, 'stylesheet' => $style->address()];
        });
    }
}
