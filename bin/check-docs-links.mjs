#!/usr/bin/env node
// Checks the relative links and anchors of the Markdown documentation (offline; web links are not
// fetched). Usage: node bin/check-docs-links.mjs [file or directory ...]
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';

const root = resolve(import.meta.dirname, '..');
const targets = process.argv.slice(2).length ? process.argv.slice(2) : ['README.md', 'CHANGELOG_en-GB.md', 'CHANGELOG_de-DE.md', 'docs'];

function markdownFiles(path) {
    if (statSync(path).isDirectory()) {
        return readdirSync(path).flatMap((name) => markdownFiles(join(path, name)));
    }

    return path.endsWith('.md') ? [path] : [];
}

/** Markdown without fenced code blocks and inline code. */
function prose(text) {
    return text.replace(/^(```|~~~)[^\n]*\n[\s\S]*?^\1[^\n]*$/gm, '').replace(/`[^`\n]*`/g, '');
}

/** GitHub heading anchors of a Markdown file. */
const anchorCache = new Map();
function anchors(file) {
    if (!anchorCache.has(file)) {
        const seen = new Map();
        const result = new Set();
        const text = readFileSync(file, 'utf8').replace(/^(```|~~~)[^\n]*\n[\s\S]*?^\1[^\n]*$/gm, '');
        for (const [, heading] of text.matchAll(/^#{1,6}\s+(.+?)\s*#*\s*$/gm)) {
            const base = heading
                .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
                .toLowerCase()
                .replace(/[^\p{L}\p{N}\s_-]/gu, '')
                .replace(/\s/g, '-');
            const count = seen.get(base) ?? 0;
            seen.set(base, count + 1);
            result.add(count === 0 ? base : `${base}-${count}`);
        }
        anchorCache.set(file, result);
    }

    return anchorCache.get(file);
}

const errors = [];
const files = targets.flatMap((target) => markdownFiles(resolve(root, target)));
for (const file of files) {
    const text = prose(readFileSync(file, 'utf8'));
    for (const [, target] of text.matchAll(/!?\[[^\]]*\]\(<?([^)\s>]+)>?(?:\s+"[^"]*")?\)/g)) {
        if (/^[a-z][a-z0-9+.-]*:/i.test(target)) {
            continue; // https:, mailto:, ...
        }
        const [path, anchor] = target.split('#');
        const linked = path === '' ? file : resolve(dirname(file), decodeURIComponent(path));
        const where = `${relative(root, file)}: ${target}`;
        if (!existsSync(linked)) {
            errors.push(`${where} (file not found)`);
        } else if (anchor !== undefined && linked.endsWith('.md') && !anchors(linked).has(anchor)) {
            errors.push(`${where} (anchor not found)`);
        }
    }
}

if (errors.length) {
    console.error(`Broken links:\n  ${errors.join('\n  ')}`);
    process.exit(1);
}
console.log(`${files.length} Markdown files, all relative links and anchors found.`);
