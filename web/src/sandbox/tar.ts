/** Minimal tar (ustar + pax path) reader for GitHub tarballs. */
export interface TarEntry {
  path: string;
  data: Uint8Array;
  mode: number;
}

const dec = new TextDecoder();

function str(buf: Uint8Array, off: number, len: number): string {
  let end = off;
  while (end < off + len && buf[end] !== 0) end++;
  return dec.decode(buf.subarray(off, end));
}

function octal(buf: Uint8Array, off: number, len: number): number {
  const s = str(buf, off, len).trim();
  return s ? parseInt(s, 8) : 0;
}

function parsePax(data: Uint8Array): Record<string, string> {
  const out: Record<string, string> = {};
  const text = dec.decode(data);
  let i = 0;
  while (i < text.length) {
    const sp = text.indexOf(' ', i);
    if (sp < 0) break;
    const len = parseInt(text.slice(i, sp), 10);
    if (!len) break;
    const rec = text.slice(sp + 1, i + len - 1);
    const eq = rec.indexOf('=');
    if (eq > 0) out[rec.slice(0, eq)] = rec.slice(eq + 1);
    i += len;
  }
  return out;
}

/** Parses an uncompressed tar archive. Strips the first path component (GitHub's "owner-repo-sha/"). */
export function parseTar(buf: Uint8Array, stripFirst = true): TarEntry[] {
  const entries: TarEntry[] = [];
  let off = 0;
  let paxPath: string | null = null;
  let longName: string | null = null;
  while (off + 512 <= buf.length) {
    const header = buf.subarray(off, off + 512);
    if (header.every((b) => b === 0)) break;
    const name = str(header, 0, 100);
    const mode = octal(header, 100, 8);
    const size = octal(header, 124, 12);
    const type = String.fromCharCode(header[156] || 48);
    const prefix = str(header, 345, 155);
    const dataStart = off + 512;
    const data = buf.subarray(dataStart, dataStart + size);
    off = dataStart + Math.ceil(size / 512) * 512;

    if (type === 'x') {
      paxPath = parsePax(data).path ?? null;
      continue;
    }
    if (type === 'g') continue;
    if (type === 'L') {
      longName = str(data, 0, data.length);
      continue;
    }
    let path = paxPath ?? longName ?? (prefix ? `${prefix}/${name}` : name);
    paxPath = null;
    longName = null;
    if (type !== '0' && type !== '\0' && type !== '7') continue; // files only
    if (stripFirst) {
      const slash = path.indexOf('/');
      path = slash >= 0 ? path.slice(slash + 1) : '';
    }
    if (!path || path.endsWith('/')) continue;
    entries.push({ path, data: data.slice(), mode });
  }
  return entries;
}

export async function gunzip(data: ArrayBuffer): Promise<Uint8Array> {
  const stream = new Blob([data]).stream().pipeThrough(new DecompressionStream('gzip'));
  return new Uint8Array(await new Response(stream).arrayBuffer());
}
