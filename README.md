# Rion Updater

Keeps the [After Dark](https://github.com/Rionquosue/grav-plugin-afterdark), [Store Sync](https://github.com/Rionquosue/grav-plugin-storesync), [Constellation Background](https://github.com/Rionquosue/grav-plugin-constellationbg) and [Media Manager](https://github.com/Rionquosue/grav-plugin-mediamanager) plugins, the [Wingspread](https://github.com/Rionquosue/grav-theme-wingspread) theme and itself up to date from their GitHub releases.

Grav's built-in updater only reads the official getgrav.org repository and has no setting for adding others. This plugin checks GitHub instead and installs updates with Grav's own installer. It doesn't change Grav's GPM settings.

# Requirements

* Grav 2.2.36 or later
* For the Updates page and dashboard widget: Admin2 with the API plugin
* Public GitHub repositories: releases are read without a token

# How it works

For each package that is installed:

1. Reads the latest published release's tag from where `https://github.com/<owner>/<repo>/releases/latest` redirects. Drafts and pre-releases are ignored. This isn't part of GitHub's API, so its limit of 60 requests an hour for a server doesn't apply. If the redirect fails, or the release has no zip named `<repo>-<tag>.zip`, the release is read from `https://api.github.com/repos/<owner>/<repo>/releases/latest` instead.
2. Compares the release tag (a leading `v` is dropped) with the `version` in the installed `blueprints.yaml`.
3. If the release is newer, downloads its zip: `<repo>-<tag>.zip`, else (read from the API) the first `.zip` attached to the release, or GitHub's source archive when none is attached.
4. Installs it over the existing folder with Grav's installer, then clears the cache.

Packages that aren't installed are skipped by the update; Admin2 offers an **Install** button for them instead. Rion Updater updates itself last, after the others.

Each check of the latest releases is saved to `user/data/rionupdater/releases.json`. The Updates page and dashboard widget show the saved check, so opening them doesn't ask GitHub again; their refresh button does. An update (scheduled or from **Update now**) always checks first.

# Running an update

* **Automatically:** the Grav scheduler runs the `rionupdater` job on the `schedule` setting (default `@daily`). The result is written to `logs/rionupdater.out`. The scheduler must be set up for this to run (`bin/grav scheduler -i`).
* **From Admin2:** Plugins → Rion Updater → Open Updates lists each package's installed version and latest release, from the last check (with when it was made). The refresh button to the left of **Update now** checks GitHub again. **Update now** runs the update and reports the result; it is greyed out when the last check found no updates. A package that isn't installed shows an **Install** button, which installs its latest release. Update now and Install need the `api.gpm.write` permission.
* **From the Admin2 dashboard:** the **Rion Updater** widget shows the same list and buttons. It is on the dashboard by default; it can be moved, resized or hidden in the dashboard's customize mode. It needs the `api.gpm.read` permission to show, and `api.gpm.write` to update or install.
* **From the command line:** `bin/grav scheduler -r rionupdater`.

# Configuration

``` yaml
enabled: true
schedule: '@daily' # cron expression for the automatic update; empty turns it off
```

# Publishing a release

Tag the version from `blueprints.yaml` (for example `v0.2.0`) and publish a GitHub release for it. Attach the package as `<repo>-<tag>.zip` (for example `grav-plugin-afterdark-v0.2.0.zip`, as the release workflows do) so the updater doesn't need GitHub's API; otherwise attaching a zip is optional. The zip can hold the package files at its top level or inside a single folder.
