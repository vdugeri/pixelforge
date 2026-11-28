/** "1536x1024" -> CSS aspect-ratio value "1536 / 1024"; square if unparseable. */
export function aspectRatio(size: string): string {
    const match = /^(\d+)x(\d+)$/.exec(size);

    return match ? `${match[1]} / ${match[2]}` : '1 / 1';
}

/** Width and height (in px) of a glyph that fits `box` and keeps the aspect. */
export function glyphSize(size: string, box = 24): { w: number; h: number } {
    const match = /^(\d+)x(\d+)$/.exec(size);

    if (!match) {
        return { w: box, h: box };
    }

    const width = Number(match[1]);
    const height = Number(match[2]);
    const scale = box / Math.max(width, height);

    return { w: Math.round(width * scale), h: Math.round(height * scale) };
}
