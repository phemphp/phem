// The messages between the page, the PHP worker and the service worker of the sandbox.
export interface SandboxRequest {
    // The id of the example: the phemc output in sandbox/build/examples/<example>.json.
    example: string;
    // The URL of the app of the example, with a trailing slash: the iframe opens it.
    base: string;
    method: string;
    url: string;
    headers: Record<string, string>;
    body: ArrayBuffer | null;
}

export interface SandboxResponse {
    status: number;
    headers: Record<string, string>;
    body: ArrayBuffer;
}

export interface BootOptions {
    // The URL of app.tar.gz.
    app: string;
    // The URL of the examples directory, with a trailing slash.
    examples: string;
}
