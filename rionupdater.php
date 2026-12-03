<?php

declare(strict_types=1);

namespace Grav\Plugin;

use Composer\Autoload\ClassLoader;
use Grav\Common\Grav;
use Grav\Common\Plugin;
use Grav\Plugin\Rionupdater\Updater;
use Grav\Plugin\Rionupdater\UpdaterController;
use RocketTheme\Toolbox\Event\Event;

class RionupdaterPlugin extends Plugin
{
    public static function getSubscribedEvents(): array
    {
        return [
            'onSchedulerInitialized' => ['onSchedulerInitialized', 0],
            'onApiRegisterRoutes' => ['onApiRegisterRoutes', 0],
            'onApiPluginPageInfo' => ['onApiPluginPageInfo', 0],
            'onApiDashboardWidgets' => ['onApiDashboardWidgets', 0],
        ];
    }

    public function autoload(): ClassLoader
    {
        $loader = new ClassLoader();
        $loader->addPsr4('Grav\\Plugin\\Rionupdater\\', __DIR__ . '/classes/');
        $loader->register();

        return $loader;
    }

    /**
     * Runs the update on the schedule set in the plugin settings.
     */
    public function onSchedulerInitialized(Event $event): void
    {
        $at = trim((string) $this->config->get('plugins.rionupdater.schedule', ''));
        if ($at === '') {
            return;
        }

        $job = $event['scheduler']->addFunction(self::class . '::scheduledUpdate', [], 'rionupdater');
        $job->at($at);
        $job->output('log://rionupdater.out');
        $job->backlink('/plugins/rionupdater');
    }

    public static function scheduledUpdate(): string
    {
        return implode("\n", (new Updater(Grav::instance()))->update());
    }

    public function onApiRegisterRoutes(Event $event): void
    {
        $routes = $event['routes'];
        $routes->get('/rionupdater/status', [UpdaterController::class, 'status']);
        $routes->get('/rionupdater/packages', [UpdaterController::class, 'packages']);
        $routes->post('/rionupdater/update', [UpdaterController::class, 'update']);
    }

    /**
     * Admin2 dashboard widget listing each package's versions, with an Update now button.
     * It is drawn by admin-next/widgets/rionupdater.js.
     */
    public function onApiDashboardWidgets(Event $event): void
    {
        $widgets = $event['widgets'];
        $widgets[] = [
            'id' => 'rionupdater.updates',
            'plugin' => 'rionupdater',
            'label' => 'Rion Updater',
            'icon' => 'RefreshCw',
            'sizes' => ['sm', 'md', 'lg'],
            'defaultSize' => 'md',
            'authorize' => 'api.gpm.read',
            'scriptUrl' => '/gpm/plugins/rionupdater/widget-script',
            'priority' => 10,
        ];
        $event['widgets'] = $widgets;
    }

    /**
     * Admin2 page showing installed and latest versions, with an Update now button.
     */
    public function onApiPluginPageInfo(Event $event): void
    {
        if ($event['plugin'] !== 'rionupdater') {
            return;
        }

        $event['definition'] = [
            'id' => 'rionupdater',
            'plugin' => 'rionupdater',
            'title' => 'Updates',
            'icon' => 'fa-rotate',
            'page_type' => 'blueprint',
            'blueprint' => 'status',
            'data_endpoint' => '/rionupdater/status',
            'actions' => [
                [
                    'id' => 'update',
                    'label' => 'Update now',
                    'icon' => 'fa-download',
                    'endpoint' => '/rionupdater/update',
                ],
            ],
        ];
    }
}
