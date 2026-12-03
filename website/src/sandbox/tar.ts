// Reads the files of a tar archive (ustar, as PharData writes it): the sandbox app.
export interface TarFile {
    path: string;
    data: Uint8Array;
}

export function* untar(bytes: Uint8Array): Generator<TarFile> {
    const decoder = new TextDecoder();
    let offset = 0;

    while (offset + 512 <= bytes.length) {
        const header = bytes.subarray(offset, offset + 512);
        const field = (start: number, length: number): string => decoder.decode(header.subarray(start, start + length)).replace(/\0[\s\S]*$/, '');
        const name = field(0, 100);

        // Two empty blocks end the archive.
        if ('' === name) {
            return;
        }

        const size = parseInt(field(124, 12).trim() || '0', 8);
        const type = header[156];
        const prefix = field(345, 155);
        offset += 512;

        // A regular file: "0", or NUL in old archives.
        if (0x30 === type || 0 === type) {
            yield { path: prefix ? `${prefix}/${name}` : name, data: bytes.subarray(offset, offset + size) };
        }

        offset += Math.ceil(size / 512) * 512;
    }
}
