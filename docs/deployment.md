# Deploy a Phem App

Compile your `.phem` files and deploy the app with [FrankenPHP](https://frankenphp.dev) or PHP-FPM. Run the commands below from the root of your [Symfony project](quickstart.md).

## Serve the App

If your project has a `Caddyfile`, start FrankenPHP from the project directory.

```sh
frankenphp run --config Caddyfile
```

In worker mode, FrankenPHP runs `public/index.php` and boots Symfony once per worker. Between requests, Symfony resets services tagged with `kernel.reset`. Caddy serves static files from `public/`. For PHP-FPM, use `public/index.php` as the front controller.

For pages that [preload resources](pages.md#preload-resources), FrankenPHP can send `103 Early Hints` over HTTP/2 or HTTP/3 when `framework.trusted_hosts` is set. With PHP-FPM, the response still includes the `Link` header.

`FRANKENPHP_WORKER_CONFIG` adds options to the worker. For example, `watch ./src/**/*.php` restarts the workers when a PHP class changes. For a loop that also rebuilds the `.phem` files, see [`phemc watch`](compiler.md#phemc-watch).

If your app uses a database, initialize it before serving requests. In Docker, run first-time setup in the entrypoint only when the database doesn't already exist.

### Turn Off Buffering for Streams

If a [`<Suspense>` page](resilience.md#load-slow-content-after-the-page) or [`#[Streamed]` handler](events.md#stream-a-handlers-output) delivers everything at once, check each layer between PHP and the browser for buffering.

- PHP's `output_buffering` setting. Set it to `0` (or `Off`), or keep it small, as the parts flush it anyway.
- A compression layer. Caddy's `encode` and FrankenPHP flush each part, but some proxies and CDNs compress the whole response first. Turn compression off for `text/event-stream` there.
- nginx. Phem sends `X-Accel-Buffering: no` with its streams, so `proxy_buffering` and `fastcgi_buffering` don't hold them.

For long streams, set proxy timeouts such as nginx's `proxy_read_timeout` above the longest gap between chunks. PHP resets `max_execution_time` for each chunk. If your session handler uses locking, the session stays locked while the stream runs, unless the handler is also `#[Async]`. See [streaming a handler's output](events.md#stream-a-handlers-output).

## Build for Production

Rebuild Symfony's production cache after each `phemc build`. Symfony skips file change checks in production.

```sh
export APP_ENV=prod APP_DEBUG=0
composer install --no-dev --optimize-autoloader
vendor/bin/phemc build src --no-warmup
rm -rf var/cache/prod && php bin/console cache:warmup
php bin/console asset-map:compile
```

`phemc build --no-warmup` compiles the sources and skips the Twig warmup, because `cache:warmup` does it next. `cache:warmup` builds the container, the routes, the Twig cache, the route values of page links, and the OPcache preload file of the components. `asset-map:compile` writes the assets to `public/assets/`.

### Set the Secret

Set a random `APP_SECRET`, for example in `.env.local`. `phem.secret` defaults to `%kernel.secret%`, and it signs the component state in the browser, the Mercure topics, the broadcast keys and the feed items.

> [!WARNING]
> Keep the same secret from one deploy to the next, and use the same one on every server of the app. A new secret makes every open page reload on its next event.

### Turn On the OPcache Preload

`cache:warmup` writes a `phem-preload.php` file to the kernel build directory, and Symfony adds it to its container preload file, so `config/preload.php` needs no change. Turn on the preload in `php.ini`:

```ini
opcache.validate_timestamps=0
opcache.preload=/app/config/preload.php
opcache.preload_user=root
```

## Build a Docker Image

This image uses FrankenPHP and runs the production build. You need [Docker](https://docs.docker.com/get-docker/) and four files next to your app code:

```text
my-app/
├── docker/
│   └── php-prod.ini        OPcache in production
├── .dockerignore
├── Caddyfile               FrankenPHP: public/index.php in worker mode
└── Dockerfile              the production image
```

### Write the Dockerfile

The `Dockerfile` starts from FrankenPHP (PHP 8.5 and Caddy) and runs the [production build](#build-for-production):

```dockerfile
# syntax=docker/dockerfile:1.7
FROM dunglas/frankenphp:1-php8.5
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=prod APP_DEBUG=0
WORKDIR /app
COPY . /app
# composer install boots the kernel before phemc build: build its cache again after.
RUN printf 'APP_SECRET=%s\n' "$(od -An -tx1 -N32 /dev/urandom | tr -d ' \n')" > .env.local \
 && composer install --no-dev --optimize-autoloader --no-interaction \
 && vendor/bin/phemc build src --no-warmup \
 && rm -rf var/cache/prod \
 && php bin/console cache:warmup \
 && php bin/console asset-map:compile
COPY docker/php-prod.ini /usr/local/etc/php/conf.d/zz-app.ini
CMD ["frankenphp", "run", "--config", "Caddyfile"]
```

The random `APP_SECRET` only lets the build boot the kernel. Each build gets a new one, so pass the real secret when the container starts.

### Exclude Local Files

Keep local dependencies, caches and secrets out of the image with `.dockerignore`:

```text
.git
vendor
var
public/assets
assets/vendor
.env.local
```

### Add the OPcache Settings

`docker/php-prod.ini` turns on the [OPcache preload](#turn-on-the-opcache-preload), so PHP loads the container and the compiled components once, at startup:

```ini
opcache.validate_timestamps=0
opcache.preload=/app/config/preload.php
opcache.preload_user=root
```

### Run the App in Worker Mode

The `Caddyfile` runs `public/index.php` in FrankenPHP worker mode:

```caddyfile
{
    frankenphp {
        worker {
            file ./public/index.php
            {$FRANKENPHP_WORKER_CONFIG}
        }
    }
}

{$SERVER_NAME::8080} {
    encode zstd gzip

    root * public
    php_server
}
```

### Build and Run the Image

Build the image and start a container on port 8080 with your app's secret:

```sh
docker build -t my-app .
docker run --rm -p 8080:8080 -e APP_SECRET="$APP_SECRET" my-app
```

Open `http://localhost:8080`. A real environment variable overrides `.env.local`, even an empty one, so make sure `APP_SECRET` is set in your shell. Rebuild the image after each change.

### Add Static Error Pages for the Web Server

When your app doesn't answer, the web server or proxy in front of it shows its own error. To show your app's [error pages](error-pages.md) there too, write them to files after `cache:warmup`:

```dockerfile
 && php bin/console cache:warmup \
 && php bin/console error:dump public/errors 502 503 504 --force \
```

The image sets `APP_DEBUG=0`, so the files don't show the exception. Set `framework.router.default_uri` to your site's URL so links in the pages use its host. To make nginx or Caddy serve the files, see [Serve error pages when PHP is down](error-pages.md#serve-error-pages-when-php-is-down).
