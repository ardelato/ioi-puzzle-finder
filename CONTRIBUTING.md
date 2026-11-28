# Contributing

Use [Issues](https://github.com/ardelato/ioi-puzzle-finder/issues) to report a
reproducible bug or discuss a change. Include the Puzzle Finder version and steps from
the [test checklist](docs/TESTING.md). Remove account IDs, personal paths
and tokens from excerpts before posting. Keep saves, full crash directories,
archive keys and local build inputs on your machine.

For a code change, open a pull request with the reason for the change and the
checks you ran. Keep changes focused and include tests or screenshots where they
help explain the result. The [build guide](docs/BUILDING.md) covers synthetic
tests and local asset integration.

Hosted tests run on every pull request and on each push to `main`. They use
synthetic data only: no secrets, game files or saves. Checks that need the game
(asset integration, the package build, in-game probes) run on a maintainer's
machine with `scripts/check.ps1`; see the [build guide](docs/BUILDING.md).
