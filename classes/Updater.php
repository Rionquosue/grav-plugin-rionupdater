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
        'mediamanager' => ['name' => 'Media Manager', 'type' => 'plugin', 'repository' => 'Rionquosue/grav-plugin-mediamanager'],
        'rionupdater' => ['name' => 'Rion Updater', 'type' => 'plugin', 'repository' => 'Rionquosue/grav-plugin-rionupdater'],
    ];

    private const string LATEST_RELEASE = 'https://api.github.com/repos/%s/releases/latest';

    /** The release page github.com redirects to the latest release's tag, outside the API's rate limit. */
    private const string LATEST_PAGE = 'https://github.com/%s/releases/latest';

    /** A release's zip, as the release workflows name it: <repository name>-<tag>.zip. */
    private const string RELEASE_ZIP = 'https://github.com/%s/releases/download/%s/%s-%s.zip';

    /** Hosts a release download may start from (GitHub then redirects to its file storage). */
    private const array DOWNLOAD_HOSTS = ['github.com', 'api.github.com'];

    public function __construct(private readonly Grav $grav)
    {
    }

    /** Where the last check of each package's latest release is kept. */
    private const string CHECK_FILE = 'user-data://rionupdater/releases.json';

    /**
     * Installed version and latest release of every package, with whether it can be updated. The
     * latest releases come from the last check, made now when $check is true or none was kept.
     *
     * @return array{checked: ?int, packages: list<array{slug: string, name: string, installed: ?string, latest: ?string, error: ?string, update: bool}>}
     */
    public function status(bool $check = false): array
    {
        $kept = $check ? null : $this->keptCheck();
        $kept ??= $this->check();

        $packages = [];
        foreach (self::PACKAGES as $slug => $package) {
            $installed = $this->installedVersion($slug, $package['type']);
            $release = $kept['releases'][$slug] ?? [];
            $latest = isset($release['version']) ? (string) $release['version'] : null;
            $packages[] = [
                'slug' => $slug,
                'name' => $package['name'],
                'installed' => $installed,
                'latest' => $latest,
                'error' => isset($release['error']) ? (string) $release['error'] : null,
                'update' => $installed !== null && $latest !== null && version_compare($latest, $installed, '>'),
            ];
        }

        return ['checked' => $kept['checked'] ?? null, 'packages' => $packages];
    }

    /**
     * Asks GitHub for the latest release of every package and keeps the answers.
     *
     * @return array{checked: int, releases: array<string, array{version?: string, download?: string, error?: string}>}
     */
    public function check(): array
    {
        $releases = [];
        foreach (self::PACKAGES as $slug => $package) {
            try {
                $releases[$slug] = $this->latestRelease($package['repository']);
            } catch (Throwable $e) {
                $releases[$slug] = ['error' => $e->getMessage()];
            }
        }

        return $this->keep($releases);
    }

    /**
     * Installs the latest release of every installed package that is out of date, checking GitHub
     * first. Packages that aren't installed are left alone (see install()).
     *
     * @return list<string> One line per package saying what happened.
     */
    public function update(): array
    {
        $lines = [];
        $updated = false;
        $releases = $this->check()['releases'];

        foreach (self::PACKAGES as $slug => $package) {
            try {
                $installed = $this->installedVersion($slug, $package['type']);
                if ($installed === null) {
                    $lines[] = "{$slug}: not installed, skipped";
                    continue;
                }

                $release = $releases[$slug];
                if (isset($release['error'])) {
                    throw new RuntimeException($release['error']);
                }
                if (!version_compare($release['version'], $installed, '>')) {
                    $lines[] = "{$slug}: {$installed} is up to date";
                    continue;
                }

                $this->installRelease($slug, $package['type'], $release['download'], true);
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

    /**
     * Installs the latest release of one package that isn't installed yet.
     *
     * @return string What happened.
     */
    public function install(string $slug): string
    {
        $package = self::PACKAGES[$slug] ?? null;
        if ($package === null) {
            throw new RuntimeException("{$slug} is not a package this updater looks after");
        }
        $installed = $this->installedVersion($slug, $package['type']);
        if ($installed !== null) {
            return "{$slug}: {$installed} is already installed";
        }

        $release = $this->latestRelease($package['repository']);
        $this->installRelease($slug, $package['type'], $release['download'], false);
        Cache::clearCache('standard');

        return "{$package['name']} {$release['version']} installed";
    }

    /** @return array{checked: int, releases: array<string, array<string, string>>}|null */
    private function keptCheck(): ?array
    {
        $file = $this->grav['locator']->findResource(self::CHECK_FILE, true);
        if (!$file || !is_file($file)) {
            return null;
        }
        $kept = json_decode((string) file_get_contents($file), true);

        return \is_array($kept) && isset($kept['checked'], $kept['releases']) ? $kept : null;
    }

    /**
     * @param array<string, array<string, string>> $releases
     * @return array{checked: int, releases: array<string, array<string, string>>}
     */
    private function keep(array $releases): array
    {
        $kept = ['checked' => time(), 'releases' => $releases];
        $file = $this->grav['locator']->findResource(self::CHECK_FILE, true, true);
        Folder::create(\dirname($file));
        file_put_contents($file, json_encode($kept, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $kept;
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
     * The latest release's version and download. Read from github.com's releases/latest redirect and
     * the release's zip (named <repository>-<tag>.zip), which GitHub's API rate limit (60 requests an
     * hour for a server) doesn't cover; the API is asked only if that fails.
     *
     * @return array{version: string, download: string}
     */
    private function latestRelease(string $repository): array
    {
        try {
            $response = Response::request('HEAD', sprintf(self::LATEST_PAGE, $repository), ['max_redirects' => 0]);
            $location = (string) ($response->getHeaders(false)['location'][0] ?? '');
            if (preg_match('#/releases/tag/([^/?\#]+)$#', $location, $m)) {
                $tag = rawurldecode($m[1]);
                $download = sprintf(self::RELEASE_ZIP, $repository, rawurlencode($tag), basename($repository), rawurlencode($tag));
                // An existing asset redirects to GitHub's file storage; a missing one is a 404.
                $status = Response::request('HEAD', $download, ['max_redirects' => 0])->getStatusCode();
                if ($status === 302) {
                    return ['version' => ltrim($tag, 'vV'), 'download' => $download];
                }
            }
        } catch (\Throwable) {
            // Fall back to the API below.
        }

        return $this->latestReleaseFromApi($repository);
    }

    /**
     * @return array{version: string, download: string}
     */
    private function latestReleaseFromApi(string $repository): array
    {
        $response = Response::request('GET', sprintf(self::LATEST_RELEASE, $repository));
        $status = $response->getStatusCode();
        if ($status === 403 || $status === 429) {
            throw new RuntimeException("GitHub's API limit for this server is used up; try again in an hour");
        }
        $release = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);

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

    private function installRelease(string $slug, string $type, string $download, bool $isUpdate): void
    {
        $locator = $this->grav['locator'];
        $installPath = $isUpdate
            ? $locator->findResource("{$type}s://{$slug}", false)
            : $locator->findResource("{$type}s://", false) . "/{$slug}";
        $tmp = $locator->findResource('tmp://', true, true) . '/rionupdater-' . uniqid('', false);

        try {
            Folder::create($tmp);
            $zip = "{$tmp}/{$slug}.zip";
            file_put_contents($zip, Response::get($download));

            $installed = Installer::install($zip, GRAV_ROOT, [
                'install_path' => $installPath,
                'theme' => $type === 'theme',
                'is_update' => $isUpdate,
            ]);

            if (!$installed) {
                throw new RuntimeException((string) Installer::lastErrorMsg());
            }
        } finally {
            Folder::delete($tmp);
        }
    }
}
