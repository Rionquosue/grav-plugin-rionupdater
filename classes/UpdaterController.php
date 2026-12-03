<?php

declare(strict_types=1);

namespace Grav\Plugin\Rionupdater;

use Grav\Plugin\Api\Controllers\AbstractApiController;
use Grav\Plugin\Api\Response\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * API routes behind the Admin2 page: the status form's data and the Update button.
 */
final class UpdaterController extends AbstractApiController
{
    /** GET /rionupdater/status */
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

    /** POST /rionupdater/update */
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $this->requirePermission($request, 'api.gpm.write');

        return ApiResponse::create([
            'message' => implode('; ', (new Updater($this->grav))->update()),
        ]);
    }
}
