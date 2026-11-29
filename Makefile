# Everyday commands for developing with Laravel Sail. `make` lists them all.

SAIL := ./vendor/bin/sail

# Runs a command in the app container as the sail user with extra environment
# variables (sail itself passes none) – never as root, or storage/ gets files
# the app can no longer write.
SAIL_EXEC := WWWUSER=$$(id -u) WWWGROUP=$$(id -g) docker compose exec -u sail

.DEFAULT_GOAL := help

##@ Help

help: ## Show all commands
	@awk 'BEGIN {FS = ":.*## "} \
		/^##@/ {printf "\n\033[1m%s\033[0m\n", substr($$0, 5)} \
		/^[a-zA-Z0-9_-]+:.*## / {printf "  \033[36m%-24s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)

##@ Setup

install: ## Install dependencies, migrate and clear caches – also after switching branches
	$(SAIL) composer install
	$(SAIL) npm ci
	$(SAIL) artisan migrate --force
	$(SAIL) artisan optimize:clear

install-fresh: ## Like install, but with a fresh database full of demo data
	$(SAIL) composer install
	$(SAIL) npm ci
	$(SAIL) artisan migrate:fresh --force
	$(SAIL) artisan db:seed --class=ShowcaseSeeder --force
	$(SAIL) artisan optimize:clear

##@ Containers

containers-start: ## Start the containers (app and Mailpit)
	$(SAIL) up -d

containers-stop: ## Stop the containers
	$(SAIL) stop

containers-build: ## Rebuild the app image (after a Sail or PHP update)
	$(SAIL) build --no-cache

containers-shell: ## Open a shell in the app container
	$(SAIL) shell

##@ Frontend

frontend-dev: ## Start the Vite dev server with hot reload
	$(SAIL) npm run dev

frontend-build: ## Build the frontend
	$(SAIL) npm run build

##@ Tests

run-test: ## PHP tests in parallel (without browser tests)
	$(SAIL) artisan test --parallel --exclude-testsuite=Browser

run-test-coverage: ## PHP tests in parallel, coverage report in reports/
	$(SAIL_EXEC) -e XDEBUG_MODE=coverage laravel.test php artisan test --parallel --exclude-testsuite=Browser --coverage-html reports/

run-test-browser: browser-install frontend-build ## Browser tests (installs Chromium and builds first)
	$(SAIL) composer test:browser

run-test-frontend: ## TypeScript, ESLint, Prettier and Vitest
	$(SAIL) npm run check

browser-install: ## Install Chromium for the browser tests in the container
	$(SAIL) npx playwright install chromium

##@ Code quality

run-pint: ## Fix the code style
	$(SAIL) php vendor/bin/pint

run-phpstan: ## Static analysis (Larastan)
	$(SAIL) composer analyse

run-audit: ## Look for known vulnerabilities in Composer and npm packages
	$(SAIL) composer audit
	$(SAIL) npm audit

check: ## Everything a release requires: code style, Larastan, PHP and frontend tests
	$(SAIL) composer lint
	@$(MAKE) --no-print-directory run-phpstan run-test run-test-frontend

##@ Caches

config-cache: ## Cache the configuration
	$(SAIL) artisan config:cache

config-clear: ## Clear the configuration cache
	$(SAIL) artisan config:clear

route-cache: ## Cache the routes
	$(SAIL) artisan route:cache

optimize: ## Cache configuration, routes, events and views
	$(SAIL) artisan optimize

optimize-clear: ## Clear all caches
	$(SAIL) artisan optimize:clear

composer-dump-autoload: ## Regenerate the Composer autoloader
	$(SAIL) composer dump-autoload

.PHONY: help install install-fresh \
	containers-start containers-stop containers-build containers-shell \
	frontend-dev frontend-build \
	run-test run-test-coverage run-test-browser run-test-frontend browser-install \
	run-pint run-phpstan run-audit check \
	config-cache config-clear route-cache optimize optimize-clear composer-dump-autoload
