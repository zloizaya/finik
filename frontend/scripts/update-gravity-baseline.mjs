import { readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const baselinePath = join(root, 'scripts', 'gravity-usage-baseline.json');

function collectCss(directory, files = []) {
  for (const entry of readdirSync(directory)) {
    if (entry === 'node_modules' || entry.startsWith('.')) continue;
    const fullPath = join(directory, entry);
    const stat = statSync(fullPath);
    if (stat.isDirectory()) collectCss(fullPath, files);
    else if (entry.endsWith('.css')) files.push(fullPath);
  }
  return files;
}

const baseline = {};
for (const base of ['src', 'packages']) {
  for (const file of collectCss(join(root, base))) {
    const content = readFileSync(file, 'utf8');
    const internalSelectors = (content.match(/:global\(\.g-/g) ?? []).length;
    const important = (content.match(/!important\b/g) ?? []).length;
    if (internalSelectors || important) {
      baseline[relative(root, file).split('\\').join('/')] = {
        internalSelectors,
        important,
      };
    }
  }
}

writeFileSync(baselinePath, `${JSON.stringify(baseline, null, 2)}\n`);
process.stdout.write(
  `Updated ${Object.keys(baseline).length} allowlist entries in ${relative(root, baselinePath)}\n`,
);
