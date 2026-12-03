// The service worker of the sandbox of the docs (src/sandbox/). It controls the iframes of the
// examples: <scope><page>/<example>/<path>. The compiled assets come from sandbox/build/assets/,
// and the page that owns the iframe answers the other requests with php-wasm.
const scope = new URL(self.registration.scope);
const assets = new URL('../build/assets/', scope);

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    if (url.origin !== scope.origin || !url.pathname.startsWith(scope.pathname)) {
        return;
    }

    const [host, example, ...path] = url.pathname.slice(scope.pathname.length).split('/');

    if (!host || !example) {
        return;
    }

    event.respondWith('assets' === path[0] ? asset(path.slice(1).join('/')) : forward(event.request, host, example));
});

// A compiled asset of the app. The URL stays in sandbox/build/assets/: an empty, "." or ".."
// segment or a backslash (a "/" for the URL parser) could leave it, and "//host" would fetch
// another site and serve it as a page of this origin. The response is a new one: it keeps the URL
// of the request. A module resolves its relative imports from the URL of its response, and the
// importmap of the app uses the URLs of the iframe.
async function asset(path) {
    const unsafe = path.split('/').some((segment) => ['', '.', '..'].includes(decodeSegment(segment)) || decodeSegment(segment).includes('\\'));
    const target = new URL(path, assets);

    if (unsafe || target.origin !== assets.origin || !target.pathname.startsWith(assets.pathname)) {
        return new Response('Not found', { status: 404 });
    }

    const response = await fetch(target, { redirect: 'error' });

    return new Response(response.body, { status: response.status, headers: response.headers });
}

function decodeSegment(segment) {
    try {
        return decodeURIComponent(segment);
    } catch {
        return '';
    }
}

async function forward(request, host, example) {
    const body = ['GET', 'HEAD'].includes(request.method) ? null : await request.arrayBuffer();
    const pages = (await self.clients.matchAll({ type: 'window', includeUncontrolled: true })).filter((client) => !new URL(client.url).pathname.startsWith(scope.pathname));
    const message = {
        type: 'phem-sandbox:request',
        host,
        request: {
            example,
            base: new URL(`${host}/${example}/`, scope).href,
            method: request.method,
            url: request.url,
            headers: Object.fromEntries(request.headers),
            body,
        },
    };

    // Each page gets its own reply port and checks the host id: only the page that owns the
    // iframe answers, and the first answer wins.
    const reply = new Promise((resolve) => {
        for (const page of pages) {
            const channel = new MessageChannel();
            channel.port1.onmessage = (event) => resolve(event.data);
            page.postMessage(message, [channel.port2]);
        }

        setTimeout(() => resolve({ error: 'The page of this example is closed. Open the example again from the docs.' }), 60000);
    });

    const response = await reply;

    if (response.error) {
        return new Response(response.error, { status: 502, headers: { 'content-type': 'text/plain; charset=utf-8' } });
    }

    return new Response([101, 204, 205, 304].includes(response.status) ? null : response.body, { status: response.status, headers: response.headers });
}
