.PHONY: assets test lint test-js test-e2e test-ui test-starter test-claude-code test-grammar eval-agents bench bench-browser fuzz shell lsp lsp-stubs vscode vscode-install phpstorm phpstorm-install phpstorm-verify phpstorm-publish docs docs-build docs-test sandbox

# The build context of the dev image is the repository.
COMPOSE = docker compose -f docker/compose.yaml

test: lint test-js test-e2e test-ui test-starter test-claude-code test-grammar ## Run the static checks, cargo test, PHPUnit, the JS tests, the e2e tests (with the browser tests of the Phem\Ui examples), the checks of the Phem\Ui components, the test of the starter app, the tests of the Claude Code plugin and the tests of the Tree-sitter grammar
	$(COMPOSE) run --rm --build dev

lint: ## Check the code without running it: PHPStan, the code style (php-cs-fixer) and Clippy
	$(COMPOSE) run --rm --build dev sh -c 'composer install --quiet --no-interaction && composer phpstan -- --no-progress && composer cs && cargo clippy --locked --manifest-path compiler/Cargo.toml --workspace --all-targets -- -D warnings'

eval-agents: ## Run the agent eval of the Claude Code plugin: real `claude -p` sessions, with the account of the user (about $0.30 a run). Pass options with ARGS="--tasks=otp-form --repeat=2"
	php editors/claude-code/evals/run.php --docker $(ARGS)

test-claude-code: ## Run the tests of the Claude Code plugin (editors/claude-code/): the phemc check hook, the MCP launcher, the skills
	$(COMPOSE) run --rm -T --entrypoint sh dev -c 'cargo build --release --quiet --manifest-path compiler/Cargo.toml -p phemc-cli && PHEMC_BIN=/cargo-target/release/phemc php editors/claude-code/tests/run.php'

# The client that a page loads (assets/dist/): it is in git, because Composer installs phem/phem from
# its tag. The targets that run the client in a browser build it first.
ASSETS_NODE = docker run --rm -e NPM_CONFIG_UPDATE_NOTIFIER=false -e NPM_CONFIG_LOGLEVEL=warn

assets: ## Build the minified client (assets/dist/) from its sources (assets/src/)
	$(ASSETS_NODE) -v "$(CURDIR)/assets:/assets" -w /assets node:22-alpine sh -c ' \
		npm install --ignore-scripts --no-fund --no-audit && \
		npm run build'

test-js: ## Run the tests of the phem Stimulus controller (Vitest, jsdom)
	$(ASSETS_NODE) -v "$(CURDIR)/assets:/assets" -v "$(CURDIR)/src/Test/Resources:/src/Test/Resources:ro" -w /assets node:22-alpine sh -c ' \
		npm install --ignore-scripts --no-fund --no-audit && \
		npm test'

# The Tree-sitter grammar (editors/tree-sitter-phem/). The container gets the repository, because
# the tests parse all its .phem files. node_modules stays in a volume: the host and the container
# need different tree-sitter binaries. The tree-sitter binary needs glibc 2.39 (Debian trixie), and
# the image has the C compiler of `tree-sitter test`. The binary stays in the volume, so the recipe
# downloads it only for a new version of tree-sitter-cli. In a git worktree, .git is a file that
# points into the .git directory of the main checkout, so the recipe also mounts that directory at
# the same path (docs-build does the same).
GIT_COMMON_DIR = $(shell git rev-parse --path-format=absolute --git-common-dir 2>/dev/null)

test-grammar: ## Run the tests of the Tree-sitter grammar: the parser in src/ is up to date, the corpus tests, and all the valid .phem files parse
	docker run --rm -e NPM_CONFIG_UPDATE_NOTIFIER=false -e NPM_CONFIG_LOGLEVEL=warn \
		-v "$(CURDIR):/repo" $(if $(GIT_COMMON_DIR),-v "$(GIT_COMMON_DIR):$(GIT_COMMON_DIR)") -v phem-tree-sitter-node-modules:/repo/editors/tree-sitter-phem/node_modules -w /repo/editors/tree-sitter-phem node:22-trixie sh -c ' \
		git config --global --add safe.directory /repo && \
		npm install --ignore-scripts --no-fund --no-audit && \
		cd node_modules/tree-sitter-cli && \
		{ ./tree-sitter --version 2>/dev/null | grep -qF "$$(node -p "require(\"./package.json\").version")" || node install.js > /dev/null; } && \
		cd ../.. && bin/test'

test-e2e: assets ## Run the e2e tests in Chromium (e2e/, Playwright PHP). Pass PHPUnit options with ARGS="--filter Smoke"
	$(COMPOSE) run --rm --build e2e /app/e2e/bin/test $(ARGS)

# The Phem\Ui components (src/Ui/). PHPUnit runs their render tests (tests/Ui/).
test-ui: ## Check the Phem\Ui components and their examples with phemc, and run the retrieval eval of the search
	$(COMPOSE) run --rm --build dev sh -c 'phemc check tests/Ui/app/src --examples-of phem/phem && phemc search --eval tests/Ui/retrieval.yaml --src tests/Ui/app/src'

test-starter: ## Create an app from starter/ with this checkout of phem/phem, run its tests, and load its page
	$(COMPOSE) run --rm --build dev tests/starter.sh

bench:  ## Run the benchmark of the client/server flow (bench/run.php): server time, bytes, requests
	$(COMPOSE) run --rm --build dev php bench/run.php

bench-browser: assets ## Run the browser benchmarks in Chromium (e2e/tests/Bench/): a move on a board, and an event of a page with a long list
	$(COMPOSE) run --rm --build e2e /app/e2e/bin/test --testsuite bench $(ARGS)

fuzz: ## Test the compiler, the formatter and the language server with broken .phem files for a minute (compiler/crates/phemc-fuzz). Pass options with ARGS="--seconds=600 --seed=1"
	$(COMPOSE) run --rm --build --no-deps dev sh -c 'cargo build --profile fuzz --quiet --manifest-path compiler/Cargo.toml -p phemc-fuzz -p phemc-lsp && /cargo-target/fuzz/phemc-fuzz $(ARGS)'

lsp:    ## Build the language server for the editors: editors/server/phem-lsp.wasm
	$(COMPOSE) run --rm --build --no-deps dev sh -c ' \
		cargo build --release --quiet --manifest-path compiler/Cargo.toml -p phemc-lsp --bin phem-lsp --target wasm32-wasip1 && \
		cp /cargo-target/wasm32-wasip1/release/phem-lsp.wasm editors/server/phem-lsp.wasm'

lsp-stubs: ## Generate the PHP stubs of the language server (compiler/crates/phemc-lsp/stubs/) from JetBrains/phpstorm-stubs
	$(COMPOSE) run --rm --build --no-deps --entrypoint sh dev -c ' \
		dir=$$(mktemp -d) && \
		git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$$(php compiler/crates/phemc-lsp/stubs/generate.php --ref)" https://github.com/JetBrains/phpstorm-stubs.git "$$dir" && \
		php compiler/crates/phemc-lsp/stubs/generate.php "$$dir"'

vscode: lsp ## Build the VS Code extension: editors/vscode/phem-<version>.vsix
	rm -rf editors/vscode/server && mkdir editors/vscode/server && cp editors/server/phem-lsp.cjs editors/server/phem-lsp.wasm editors/vscode/server/
	docker run --rm -e NPM_CONFIG_UPDATE_NOTIFIER=false -e NPM_CONFIG_LOGLEVEL=warn -v "$(CURDIR)/editors/vscode:/ext" -w /ext node:22-alpine sh -c ' \
		npm install --global --no-fund --no-audit npm@12.2.0 > /dev/null && \
		npm install --ignore-scripts --no-fund --no-audit && \
		npx --yes @vscode/vsce@4.0.0 package'

VSCODE_VERSION = $(shell sed -n 's/^    "version": "\(.*\)",/\1/p' editors/vscode/package.json)
# The VS Code profile to install the extension in. Empty means the Default profile.
VSCODE_PROFILE ?=

vscode-install: vscode ## Build the VS Code extension and install it (then reload the VS Code window)
	code --install-extension editors/vscode/phem-$(VSCODE_VERSION).vsix --force $(if $(VSCODE_PROFILE),--profile "$(VSCODE_PROFILE)")

PHPSTORM_VERSION = $(shell sed -n 's/^pluginVersion = //p' editors/phpstorm/gradle.properties)
# The oldest PhpStorm that the plugin supports. Verify and publish a build against it.
PHPSTORM_MIN = $(shell sed -n 's/^phpstormMinVersion = //p' editors/phpstorm/gradle.properties)
# The plugins directory of the newest PhpStorm configuration (macOS).
PHPSTORM_PLUGINS ?= $(shell ls -d "$(HOME)/Library/Application Support/JetBrains/"PhpStorm* 2>/dev/null | sort | tail -n 1)/plugins

phpstorm: lsp ## Build the PhpStorm plugin: editors/phpstorm/build/distributions/phem-phpstorm-<version>.zip (needs Java 21 and Gradle)
	gradle --quiet -p editors/phpstorm buildPlugin

phpstorm-install: phpstorm ## Build the PhpStorm plugin and install it (then restart PhpStorm)
	mkdir -p "$(PHPSTORM_PLUGINS)"
	rm -rf "$(PHPSTORM_PLUGINS)/phem-phpstorm"
	unzip -q editors/phpstorm/build/distributions/phem-phpstorm-$(PHPSTORM_VERSION).zip -d "$(PHPSTORM_PLUGINS)"
	@echo "Installed in $(PHPSTORM_PLUGINS)/phem-phpstorm. Restart PhpStorm."

phpstorm-verify: lsp ## Build the PhpStorm plugin against the oldest supported PhpStorm and verify it against all the supported versions (downloads each IDE)
	gradle -p editors/phpstorm verifyPlugin -PphpstormVersion=$(PHPSTORM_MIN) -PverifyRecommended=true

# The JetBrains Marketplace token. An environment variable wins. Otherwise the recipe reads it
# from the macOS Keychain. The value never goes in a file, in the shell, or in the output.
PHPSTORM_TOKEN_SERVICE = phem-jetbrains-marketplace

phpstorm-publish: lsp ## Build, verify and publish a new version of the PhpStorm plugin to the JetBrains Marketplace (token in the Keychain)
	@token="$${PUBLISH_TOKEN:-$$(security find-generic-password -s $(PHPSTORM_TOKEN_SERVICE) -w 2>/dev/null)}"; \
	if [ -z "$$token" ]; then \
		echo "No JetBrains Marketplace token. Add it to the Keychain (it asks for the value):"; \
		echo '  security add-generic-password -a "$$USER" -s $(PHPSTORM_TOKEN_SERVICE) -w'; \
		exit 1; \
	fi; \
	echo "gradle -p editors/phpstorm verifyPlugin publishPlugin -PphpstormVersion=$(PHPSTORM_MIN) -PverifyRecommended=true"; \
	PUBLISH_TOKEN="$$token" gradle -p editors/phpstorm verifyPlugin publishPlugin -PphpstormVersion=$(PHPSTORM_MIN) -PverifyRecommended=true

# The docs website (website/, Astro). It reads docs/ and the grammar of editors/, so the container
# gets the repository. git gives the "Last updated" date of each page. node_modules stays in a
# volume: the host and the container need different native binaries.
DOCS_NODE = docker run --rm $(DOCS_FLAGS) -e NPM_CONFIG_UPDATE_NOTIFIER=false -e NPM_CONFIG_LOGLEVEL=warn \
	-v "$(CURDIR):/repo" $(if $(GIT_COMMON_DIR),-v "$(GIT_COMMON_DIR):$(GIT_COMMON_DIR)") -v phem-website-node-modules:/repo/website/node_modules -w /repo/website node:22-alpine sh -c ' \
		apk add --no-cache git > /dev/null && git config --global --add safe.directory /repo && \
		npm ci --no-fund --no-audit &&

docs: DOCS_FLAGS = -it -p 4321:4321
docs: sandbox ## Run the docs website on http://localhost:4321/phem/ (it builds the pages again on each save)
	$(DOCS_NODE) npm run dev -- --host 0.0.0.0'

sandbox: assets ## Build the sandbox of the docs website (the examples of docs/, and the app for php-wasm) into website/public/sandbox/build/
	$(COMPOSE) run --rm dev php website/sandbox/build.php

docs-build: sandbox ## Build the docs website into website/dist/ and check its links
	$(DOCS_NODE) npm run build'

# The browser tests run in the Playwright image (glibc), so its node_modules stays in a volume of
# its own. A build of the site has no "Last updated" dates here: git does not run in this image.
docs-test: sandbox ## Run the browser tests of the docs website (website/tests/: the sandbox) on a build of the site
	docker run --rm -e CI=1 -e NPM_CONFIG_UPDATE_NOTIFIER=false -e NPM_CONFIG_LOGLEVEL=warn \
		-v "$(CURDIR):/repo" -v phem-website-test-node-modules:/repo/website/node_modules -w /repo/website \
		mcr.microsoft.com/playwright:v1.65.2-noble sh -c 'npm ci --no-fund --no-audit && npm run build && npx playwright test'

shell:  ## Open a shell in the dev image (phemc, cargo, composer and PHPUnit)
	$(COMPOSE) run --rm dev sh
