# Release a Version

A Phem release publishes `phem/phem` on Packagist and the matching `phemc` binaries on GitHub. Each app downloads the compiler for its installed package version.

## Check the Prerequisites

- Install `git`, `gh` and `curl`.
- Sign in with `gh auth login`. The token needs the `repo` and `workflow` scopes (`gh auth status` shows them).
- Check out `main`. The script checks that the working tree is clean and `main` matches `origin/main`.

A release ships the minified client that's in git (`assets/dist/`). CI checks that it matches its source on every change, so there's nothing to build here.

## Run the Release Script

Run `./release.sh` to see the latest release and choose the next version.

```text
Latest release: v0.1.0
? Which release?
  patch  v0.1.1
> minor  v0.2.0
  major  v1.0.0
  other version
```

Choose a version with the arrow keys or `j` and `k`, then press **Enter**. Select `other version` to enter a version such as `0.2.0-beta.1`. A pre-release keeps the existing latest release in place.

1. Confirm the version. The script starts the `Release` workflow and displays its progress.
2. The workflow updates the compiler version and the `phem/phem` version that the starter app requires, commits the release changes to `main`, creates a tag and drafts the GitHub release. For a stable release, it moves any unreleased changelog entries under a dated version heading. Pre-releases leave them for the final release.
3. `phemc.yaml` builds and attests the binaries for Linux (x86_64 and aarch64), macOS (arm64 and x86_64) and Windows (x86_64). It uploads them with `phemc-checksums.txt`.
4. The script checks that all binaries and the checksum file are present.
5. Confirm publication when prompted. If you choose **No**, run the script again with the same version to publish later. `vendor/bin/phemc` can only download published releases.
6. The script waits for the version to appear on Packagist.
7. The script commits `starter/` to the [phemphp/starter](https://github.com/phemphp/starter) repository, with the same tag. Packagist then has the new version of `phem/starter`. A pre-release skips this step.

Run `git pull` to pick up the release commit on `main`.

### Pass the Version on the Command Line

| Command | Result |
|---|---|
| `./release.sh` | Pick the version in a menu |
| `./release.sh patch` | Bump the latest stable tag. Also `minor` and `major`. |
| `./release.sh 0.2.0-beta.1` | Release this version (no `v` prefix) |
| `./release.sh --yes minor` | Don't ask: confirm the version and publish |

Without a terminal (in a pipe, for example), pass the version. The prompts then read `y` or `n`.

## Resume a Failed Release

When a step fails, the script stops and prints the run URL and the command to read its logs. Fix the cause and run the script again with the exact version, for example `./release.sh 0.2.0`. The `Release` workflow resumes from the tag.

> [!WARNING]
> Don't pass `patch`, `minor` or `major` when you resume. The new tag already exists, so they'd pick the version after it.

If Packagist doesn't have the version after 5 minutes, check the GitHub hook on [the phem/phem Packagist page](https://packagist.org/packages/phem/phem).

## Publish the Editor Plugins

The VS Code extension and the PhpStorm plugin have their own versions and aren't part of a release. Publish them after the phem release, so the new language server ships with the new phem.

- Build them with `make vscode` and `make phpstorm`.
- Publish new versions of both with the `/release-editors` Claude Code skill, or with `vsce publish` and `make phpstorm-publish`. `make phpstorm-publish` reads the token from the macOS Keychain (see `editors/phpstorm/README.md`).
- The first version of the PhpStorm plugin is uploaded by hand in the JetBrains Marketplace.

## Update the Flex Recipe

The Flex recipe of `phem/phem` lives in [symfony/recipes-contrib](https://github.com/symfony/recipes-contrib), under `phem/phem/<version>/`. This repository has no copy of it. Flex uses the recipe with the highest version that isn't higher than the installed `major.minor`.

When a release needs different recipe files, copy the latest version's directory to a new `<major>.<minor>` directory, change the files, and send a pull request to `symfony/recipes-contrib`.
