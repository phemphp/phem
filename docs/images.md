# Show Images

Use `<Image>` to reserve space for an image before it loads. Phem loads images lazily by default. Give the main image `priority` to start loading it early.

## Show an Asset

For a file at `assets/images/team.jpg`, use the AssetMapper path `images/team.jpg`, just as you would with `asset()`.

```php
use Phem\Attribute\Component;
use Phem\{Image, Node};

#[Component]
function TeamCard(): Node
{
    return (
        <figure>
            <Image src="images/team.jpg" alt="The team at the summit" width={{ 400 }} className="rounded-lg" />
            <figcaption>Our team</figcaption>
        </figure>
    );
}
```

Phem reads the original dimensions. For a 1600 × 1067 photo, setting the width to 400 gives a height of 267 and keeps the aspect ratio.

```html
<img src="/assets/images/team-9c1d0e.jpg" alt="The team at the summit" width="400" height="267" loading="lazy" decoding="async" class="rounded-lg">
```

Always include `alt`. For a decorative image, use `alt=""` so screen readers skip it. The compiler reports a missing `alt`.

| Dimensions you supply | Result |
|---|---|
| Neither | Phem uses the file's dimensions. |
| Only `width` or `height` | Phem calculates the other dimension from the aspect ratio. |
| Both | Phem uses your values as given. |

These attributes reserve space. CSS controls the displayed size. Tailwind's default `max-width: 100%` and `height: auto` let an image shrink to fit its container.

Phem reads JPEG, PNG, GIF, WebP, AVIF and SVG files with a `width`, `height` or `viewBox`. It accounts for EXIF rotation and caches dimensions in `cache.phem.images`. Replacing the file changes its cache key.

With `symfony/asset` installed, the URL comes from `asset()` and respects the app's base path and `framework.assets.base_urls`.

Pass `<Image>` props such as `priority` by name. Other attributes, including `{{ ...rest }}`, go directly on the `<img>` and can override defaults. For example, `loading="eager"` replaces `loading="lazy"`.

The compiler writes the `<img>` into the parent's template. If it's the root element, it receives the parent's component ID.

## Show an Image From a URL

An image that isn't an asset, such as an upload or an image on another host, needs `width` and `height`, because Phem can't read its file:

```php
<Image src={{ user.avatarUrl }} alt={{ user.name }} width={{ 48 }} height={{ 48 }} layout="fixed" />
```

A `src` that starts with `/` or a scheme (`https:`, `data:`) is a URL. Anything else is the logical path of an asset, and a path that AssetMapper doesn't know throws when the page renders. phemc reports a literal URL without both sizes at compile time.

## Load the Main Image First

The largest image at the top of a page is usually its Largest Contentful Paint. Add `priority` to it:

```php
use Phem\Attribute\Page;
use Phem\{Image, Node};

use function App\Ui\Layout\Document;

#[Page('/')]
function HomePage(): Node
{
    return (
        <Document>
            <Image src="images/hero.jpg" alt="Our team at the summit" priority />
            <h1>Welcome</h1>
        </Document>
    );
}
```

The image loads eagerly with a high fetch priority, and Phem adds a preload of it to the page's `<head>`, the same way a [`<link rel="preload">` in a `<Head>`](pages.md#preload-resources) does:

```html
<head>
    …
    <link rel="preload" as="image" href="/assets/images/hero-3f2a1b.jpg" fetchpriority="high" data-phem-head="">
</head>
…
<img src="/assets/images/hero-3f2a1b.jpg" alt="Our team at the summit" width="1600" height="900" loading="eager" fetchpriority="high" decoding="async">
```

So the preload also goes into the response's `Link` header, and the next requests to the route get it in a `103 Early Hints`. The browser starts downloading the image while PHP is still loading the page's data:

```http
HTTP/2 103
link: </assets/images/hero-3f2a1b.jpg>; rel="preload"; as="image"; fetchpriority="high"
```

The early hints follow the [usual rules](pages.md#preload-resources): they need `framework.trusted_hosts` and FrankenPHP, and a route with route values keeps only the hints that its URLs share, so `/products/1` and `/products/2` don't preload each other's photos. The `Link` header of each page still has its own image.

What to expect:

- **A `data:` image gets no preload**, since it's already in the page. It still loads eagerly.
- **Use `priority` on one image per page**, the one at the top. A preload competes with the page's CSS and fonts, so preloading every image makes the main one slower.
- **Keep the main image out of `<Suspense>`.** A streamed boundary arrives after the response's headers, so its preload can't be in the `Link` header or the `103`. The image still loads with a high priority.
- **An event renders the same `<img>`** when the props don't change, and the morph leaves it alone. A new `src` changes its attributes, and the browser loads the new image.
- **A priority `<Image>` as the root of a component** gets a `<phem-c>` wrapper, because the preload's template is a second root, the same as a [`<Head>` next to the root element](pages.md#set-the-title-and-the-meta-tags).

## Serve a Copy for Each Screen

A 1600 px photo is a waste on a 375 px phone. To serve a smaller copy, Phem needs something that resizes images, usually a CDN or an image server. Give `phem.images.url` a URL template with `{src}`, `{width}` and `{quality}`:

```yaml
# config/packages/phem.yaml
phem:
    images:
        # Cloudflare Images
        url: '/cdn-cgi/image/width={width},quality={quality},format=auto{src}'
```

`{src}` is the public URL of the asset. Other services follow the same idea:

| Service | `url` |
|---|---|
| Cloudflare Images | `/cdn-cgi/image/width={width},quality={quality},format=auto{src}` |
| imgix (Web Folder source) | `https://example.imgix.net{src}?w={width}&q={quality}&auto=format` |
| IPX | `/_ipx/w_{width},q_{quality}{src}` |

Now the hero of the previous example gets a `srcset` and a `sizes`, and the preload gets the same candidates, so a phone preloads the small copy:

```html
<img src="/cdn-cgi/image/width=1600,quality=75,format=auto/assets/images/hero-3f2a1b.jpg"
     srcset="/cdn-cgi/image/width=640,quality=75,format=auto/assets/images/hero-3f2a1b.jpg 640w, … , /cdn-cgi/image/width=1600,quality=75,format=auto/assets/images/hero-3f2a1b.jpg 1600w"
     sizes="(min-width: 1600px) 1600px, 100vw"
     alt="Our team at the summit" width="1600" height="900" loading="eager" fetchpriority="high" decoding="async">
```

The template only resizes the app's own images, the ones whose `src` starts with a single `/`. An image from another host keeps its URL and gets no `srcset`, and so does an asset that `framework.assets.base_urls` puts on another host: write your own `ImageUrls` for it (see below). An SVG never gets a `srcset`, because a vector image is the same file at every width.

### Pick a Layout

`layout` tells Phem how the image changes size with the screen. That decides the widths in the `srcset` and the `sizes`:

| `layout` | Use it for | Widths | `sizes` |
|---|---|---|---|
| `constrained` (default) | An image that's at most `width` wide, and narrower on a small screen | `width`, twice `width`, and the screen widths below that | `(min-width: 800px) 800px, 100vw` |
| `fixed` | An avatar or an icon that's always `width` wide | `width` and twice `width` | `48px` |
| `full-width` | A banner that spans the screen | The screen widths | `100vw` |

```php
<Image src="images/banner.jpg" alt="" layout="full-width" />
```

For an asset, Phem never asks for a copy wider than the file: the file's own width replaces the larger ones. Phem can't see the file behind a URL, so its `srcset` goes up to twice the `width` (or the largest screen width for `full-width`), and the resizer decides whether to upscale. Pass `sizes` when the image takes another share of the screen, like a column of a grid: `sizes="(min-width: 1024px) 33vw, 100vw"`. The `layout` doesn't set any CSS, so size the image with your classes as usual.

The screen widths and the default quality are options:

```yaml
phem:
    images:
        url: '/cdn-cgi/image/width={width},quality={quality},format=auto{src}'
        widths: [640, 750, 828, 1080, 1200, 1920, 2048, 3840] # the default
        quality: 75                                            # the default
```

A `quality` prop overrides the default for one image.

### Use Your Own Resizer

When a template isn't enough, for example for signed URLs, implement `Phem\Image\ImageUrls` and give its service id to `phem.images.urls`. Its `url()` method gets the public URL of the image, a width and a quality, and returns the URL of the copy, or `null` when it can't resize that image. Here's one for imgix with [secure URLs](https://docs.imgix.com/en-US/getting-started/setup/securing-images):

```php
namespace App\Image;

use Phem\Image\ImageUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ImgixUrls implements ImageUrls
{
    public function __construct(
        #[Autowire('%env(IMGIX_TOKEN)%')]
        private readonly string $token,
    ) {
    }

    public function url(string $src, int $width, int $quality): ?string
    {
        if (!str_starts_with($src, '/') || str_starts_with($src, '//')) {
            return null;
        }

        $query = http_build_query(['auto' => 'format', 'q' => $quality, 'w' => $width]);

        return 'https://example.imgix.net'.$src.'?'.$query.'&s='.md5($this->token.$src.'?'.$query);
    }
}
```

```yaml
phem:
    images:
        urls: App\Image\ImgixUrls
```

The same works for a resizer in your app, such as LiipImagine or Glide: return the URL of its filter at that width. A copy that a resizer can't make at any one of the widths drops the whole `srcset`, so the browser never gets a list with holes. `url` and `urls` can't be set together.

## Props

| Prop | Type | Default | What it does |
|---|---|---|---|
| `src` | `string` | required | The logical path of an AssetMapper asset, or a URL |
| `alt` | `string` | required | The text alternative. `""` for a decorative image |
| `width` | `int` | the file's width | The width of the `<img>`, in pixels |
| `height` | `int` | the file's height | The height of the `<img>`, in pixels |
| `layout` | `Phem\ImageLayout` | `constrained` | `constrained`, `fixed` or `full-width` |
| `sizes` | `string` | from `layout` | The `sizes` of the `<img>`, when it has a `srcset` |
| `quality` | `int` | `phem.images.quality` | The quality of the copies, from 1 to 100 |
| `priority` | `bool` | `false` | Loads the image first, with a preload and an early hint |
