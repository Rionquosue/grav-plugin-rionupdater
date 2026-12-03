<?php

declare(strict_types=1);

namespace Grav\Plugin\Rionupdater;

use Grav\Plugin\Api\Controllers\AbstractApiController;
use Grav\Plugin\Api\Response\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * API routes behind the Admin2 Updates page and dashboard widget.
 */
final class UpdaterController extends AbstractApiController
{
    /** GET /rionupdater/status: the Updates page form's data. */
    public function status(ServerRequestInterface $request): ResponseInterface
    {
        $this->requirePermission($request, 'api.gpm.read');

        $data = [];
        foreach ((new Updater($this->grav))->status() as $slug => $versions) {
            $data["{$slug}_installed"] = $versions['installed'];
            $data["{$slug}_latest"] = $versions['latest'];
        }

        return ApiResponse::create($data);
    }

    /** GET /rionupdater/packages: one row per package, for the dashboard widget. */
    public function packages(ServerRequestInterface $request): ResponseInterface
    {
        $this->requirePermission($request, 'api.gpm.read');

        $rows = [];
        foreach ((new Updater($this->grav))->status() as $slug => $versions) {
            $rows[] = ['slug' => $slug] + $versions;
        }

        return ApiResponse::create($rows);
    }

    /** POST /rionupdater/update */
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $this->requirePermission($request, 'api.gpm.write');

        return ApiResponse::create([
            'message' => implode('; ', (new Updater($this->grav))->update()),
        ]);
    }
}
