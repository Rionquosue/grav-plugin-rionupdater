<?php

declare(strict_types=1);

namespace Grav\Plugin\Rionupdater;

use Grav\Common\Cache;
use Grav\Common\Filesystem\Folder;
use Grav\Common\GPM\Installer;
use Grav\Common\Grav;
use Grav\Common\HTTP\Response;
use RocketTheme\Toolbox\File\YamlFile;
use RuntimeException;
use Throwable;

/**
 * Checks GitHub for the latest release of each package and installs it with Grav's own installer.
 */
final class Updater
{
    /**
     * Packages kept up to date, with the GitHub repository their releases are published in.
     * This plugin comes last, so it replaces its own files only after the others are done.
     */
    public const array PACKAGES = [
        'afterdark' => ['name' => 'After Dark', 'type' => 'plugin', 'repository' => 'Rionquosue/grav-plugin-afterdark'],
        'wingspread' => ['name' => 'Wingspread', 'type' => 'theme', 'repository' => 'Rionquosue/grav-theme-wingspread'],
        'storesync' => ['name' => 'Store Sync', 'type' => 'plugin', 'repository' => 'Rionquosue/grav-plugin-storesync'],
        'constellationbg' => ['name' => 'Constellation Background', 'type' => 'plugin', 'repository' => 'Rionquosue/grav-plugin-constellationbg'],
        'rionupdater' => ['name' => 'Rion Updater', 'type' => 'plugin', 'repository' => 'Rionquosue/grav-plugin-rionupdater'],
    ];

    private const string LATEST_RELEASE = 'https://api.github.com/repos/%s/releases/latest';

    /** Hosts a release download may start from (GitHub then redirects to its file storage). */
    private const array DOWNLOAD_HOSTS = ['github.com', 'api.github.com'];

    public function __construct(private readonly Grav $grav)
    {
    }

    /**
     * Installed and latest version of every package.
     *
     * @return array<string, array{name: string, installed: string, latest: string, update: bool}>
     */
    public function status(): array
    {
        $status = [];
        foreach (self::PACKAGES as $slug => $package) {
            $installed = $this->installedVersion($slug, $package['type']);
            $update = false;
            try {
                $latest = $this->latestRelease($package['repository'])['version'];
                $update = $installed !== null && version_compare($latest, $installed, '>');
            } catch (Throwable $e) {
                $latest = 'Unavailable: ' . $e->getMessage();
            }

            $status[$slug] = [
                'name' => $package['name'],
                'installed' => $installed ?? 'Not installed',
                'latest' => $latest,
                'update' => $update,
            ];
        }

        return $status;
    }

    /**
     * Installs the latest release of every installed package that is out of date.
     *
     * @return list<string> One line per package saying what happened.
     */
    public function update(): array
    {
        $lines = [];
        $updated = false;

        foreach (self::PACKAGES as $slug => $package) {
            try {
                $installed = $this->installedVersion($slug, $package['type']);
                if ($installed === null) {
                    $lines[] = "{$slug}: not installed, skipped";
                    continue;
                }

                $release = $this->latestRelease($package['repository']);
                if (!version_compare($release['version'], $installed, '>')) {
                    $lines[] = "{$slug}: {$installed} is up to date";
                    continue;
                }

                $this->install($slug, $package['type'], $release['download']);
                $lines[] = "{$slug}: updated {$installed} to {$release['version']}";
                $updated = true;
            } catch (Throwable $e) {
                $lines[] = "{$slug}: update failed, {$e->getMessage()}";
                $this->grav['log']->error("rionupdater: {$slug} update failed: {$e->getMessage()}");
            }
        }

        if ($updated) {
            Cache::clearCache('standard');
        }

        return $lines;
    }

    private function installedVersion(string $slug, string $type): ?string
    {
        $file = $this->grav['locator']->findResource("{$type}s://{$slug}/blueprints.yaml");
        if (!$file) {
            return null;
        }

        $version = YamlFile::instance($file)->content()['version'] ?? null;

        return $version === null ? null : (string) $version;
    }

    /**
     * @return array{version: string, download: string}
     */
    private function latestRelease(string $repository): array
    {
        $release = json_decode(
            Response::get(sprintf(self::LATEST_RELEASE, $repository)),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $tag = (string) ($release['tag_name'] ?? '');
        if ($tag === '') {
            throw new RuntimeException("{$repository} has no published release");
        }

        // A .zip attached to the release wins over GitHub's generated source archive.
        $download = (string) ($release['zipball_url'] ?? '');
        foreach ($release['assets'] ?? [] as $asset) {
            if (str_ends_with(strtolower((string) ($asset['name'] ?? '')), '.zip')) {
                $download = (string) $asset['browser_download_url'];
                break;
            }
        }

        $parts = parse_url($download);
        if (($parts['scheme'] ?? '') !== 'https' || !\in_array($parts['host'] ?? '', self::DOWNLOAD_HOSTS, true)) {
            throw new RuntimeException("{$repository} release {$tag} has no GitHub download");
        }

        return ['version' => ltrim($tag, 'vV'), 'download' => $download];
    }

    private function install(string $slug, string $type, string $download): void
    {
        $locator = $this->grav['locator'];
        $installPath = $locator->findResource("{$type}s://{$slug}", false);
        $tmp = $locator->findResource('tmp://', true, true) . '/rionupdater-' . uniqid('', false);

        try {
            Folder::create($tmp);
            $zip = "{$tmp}/{$slug}.zip";
            file_put_contents($zip, Response::get($download));

            $installed = Installer::install($zip, GRAV_ROOT, [
                'install_path' => $installPath,
                'theme' => $type === 'theme',
                'is_update' => true,
            ]);

            if (!$installed) {
                throw new RuntimeException((string) Installer::lastErrorMsg());
            }
        } finally {
            Folder::delete($tmp);
        }
    }
}
