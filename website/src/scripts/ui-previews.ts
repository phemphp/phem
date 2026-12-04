// The previews of the Base UI examples (components/UiExample.astro): each iframe takes the height
// of its page, also when the page changes (an accordion opens). The preview page is on the same
// origin, so the script reads its size. The height of the <html> element is the height of its
// content: scrollHeight is never less than the iframe, so the iframe could only grow.
export function setUpPreviews(): void {
    for (const frame of document.querySelectorAll<HTMLIFrameElement>('iframe[data-ui-preview]')) {
        frame.addEventListener('load', () => fit(frame));

        // A lazy iframe can load before this script runs.
        if ('complete' === frame.contentDocument?.readyState && 'about:blank' !== frame.contentWindow?.location.href) {
            fit(frame);
        }
    }
}

function fit(frame: HTMLIFrameElement): void {
    const root = frame.contentDocument?.documentElement;

    if (!root) {
        return;
    }

    const resize = () => (frame.style.height = `${Math.ceil(root.getBoundingClientRect().height)}px`);
    new ResizeObserver(resize).observe(root);
    resize();
}
