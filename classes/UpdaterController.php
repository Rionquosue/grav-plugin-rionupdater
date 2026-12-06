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
    /**
     * GET /rionupdater/packages: one row per package, from the last check of the latest releases.
     * With ?check=1, GitHub is asked again first.
     */
    public function packages(ServerRequestInterface $request): ResponseInterface
    {
        $this->requirePermission($request, 'api.gpm.read');
        $check = ($request->getQueryParams()['check'] ?? '') === '1';

        return ApiResponse::create((new Updater($this->grav))->status($check));
    }

    /** POST /rionupdater/install with {"slug": "..."}: installs a package that isn't installed. */
    public function install(ServerRequestInterface $request): ResponseInterface
    {
        $this->requirePermission($request, 'api.gpm.write');
        $body = $request->getParsedBody();
        if (!\is_array($body)) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }

        return ApiResponse::create(['message' => (new Updater($this->grav))->install((string) ($body['slug'] ?? ''))]);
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
