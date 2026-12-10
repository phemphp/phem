# Release a Version

A release publishes the `phem/phem` Composer package on Packagist and the `phemc` binaries on the GitHub release. `vendor/bin/phemc` downloads the binary that matches the installed `phem/phem` version, so the compiler and the runtime always share a version.

## Check the Prerequisites

- Install `git`, `gh` and `curl`.
- Sign in with `gh auth login`. The token needs the `repo` and `workflow` scopes (`gh auth status` shows them).
- Check out `main`. It must be clean and match `origin/main`; the script checks this first.

## Run the Release Script

Run `./release.sh`. A menu shows the latest release and the next versions:

```text
Latest release: v0.1.0
? Which release?
  patch  v0.1.1
> minor  v0.2.0
  major  v1.0.0
  other version
```

Pick a version with the arrow keys (or `j` and `k`) and press **Enter**. Pick `other version` to type one, for example the pre-release `0.2.0-beta.1`. A pre-release doesn't become the latest release.

The script then runs each step and shows the progress of each workflow:

1. It asks you to confirm the version.
2. It dispatches the `Release` workflow and watches it. The workflow sets the compiler version, puts a `## <version> (<date>)` heading over the entries under `## Unreleased` in `CHANGELOG.md`, commits both to `main`, creates the tag, drafts the GitHub release, and starts `phemc.yaml`. A release with no unreleased entries gets no heading, and a pre-release leaves the entries for its final release.
3. It watches `phemc.yaml`, which builds the `phemc` binaries (Linux x86_64 and aarch64, macOS arm64 and x86_64, Windows x86_64), attests them, and uploads them with `phemc-checksums.txt` to the release.
4. It checks that the release has all the binaries and `phemc-checksums.txt`.
5. It asks you to publish the draft release. `vendor/bin/phemc` only downloads from a published release. If you answer `No`, the script prints the command to publish it later.
6. It waits until Packagist has the version.

Afterwards, run `git pull`: the `Release` workflow pushed a commit to `main`.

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

The Zed extension runs the app's `vendor/bin/phemc`, so a phem release doesn't need a new extension version. Publish a change of `editors/zed/` with a pull request to the Zed extension registry (see `editors/zed/README.md`).

## Update the Flex Recipe

The Flex recipe of `phem/phem` lives in [symfony/recipes-contrib](https://github.com/symfony/recipes-contrib), under `phem/phem/<version>/`. This repository has no copy of it. Flex uses the recipe with the highest version that isn't higher than the installed `major.minor`.

When a release needs different recipe files, copy the latest version's directory to a new `<major>.<minor>` directory, change the files, and send a pull request to `symfony/recipes-contrib`.
