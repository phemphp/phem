// The PHP 8.5 build of php-wasm ships no types.
declare module '@php-wasm/web-8-5' {
    import type { PHPLoaderModule } from '@php-wasm/universal';

    export function getPHPLoaderModule(): Promise<PHPLoaderModule>;
    export function jspi(): Promise<boolean>;
}
