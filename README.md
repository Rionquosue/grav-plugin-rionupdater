# Rion Updater

Keeps the [After Dark](https://github.com/Rionquosue/grav-plugin-afterdark) plugin and the [Wingspread](https://github.com/Rionquosue/grav-theme-wingspread) theme up to date from their GitHub releases.

Grav's built-in updater only reads the official getgrav.org repository and has no setting for adding others. This plugin checks GitHub instead and installs updates with Grav's own installer. It doesn't change Grav's GPM settings.

# Requirements

* Grav 2.2.36 or later
* For the Update now button: Admin2 with the API plugin

# How it works

For each package that is installed:

1. Reads the latest published release from `https://api.github.com/repos/<owner>/<repo>/releases/latest`. Drafts and pre-releases are ignored.
2. Compares the release tag (a leading `v` is dropped) with the `version` in the installed `blueprints.yaml`.
3. If the release is newer, downloads the first `.zip` attached to the release, or GitHub's source archive when none is attached.
4. Installs it over the existing folder with Grav's installer, then clears the cache.

Packages that aren't installed are skipped.

# Running an update

* **Automatically:** the Grav scheduler runs the `rionupdater` job on the `schedule` setting (default `@daily`). The result is written to `logs/rionupdater.out`. The scheduler must be set up for this to run (`bin/grav scheduler -i`).
* **From Admin2:** Plugins → Rion Updater → Open Updates shows the installed version and latest release of each package. **Update now** runs the update and reports the result. It needs the `api.gpm.write` permission.
* **From the command line:** `bin/grav scheduler -r rionupdater`.

# Configuration

``` yaml
enabled: true
schedule: '@daily' # cron expression for the automatic update; empty turns it off
```

# Publishing a release

Tag the version from `blueprints.yaml` (for example `v0.2.0`) and publish a GitHub release for it. Attaching a zip of the package is optional. The zip can hold the package files at its top level or inside a single folder.
