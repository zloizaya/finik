import { readFileSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const baselinePath = join(root, 'scripts', 'gravity-usage-baseline.json');
const baseline = JSON.parse(readFileSync(baselinePath, 'utf8'));

function collectCss(directory, files = []) {
  for (const entry of readdirSync(directory)) {
    if (entry === 'node_modules' || entry.startsWith('.')) continue;
    const fullPath = join(directory, entry);
    const stat = statSync(fullPath);
    if (stat.isDirectory()) {
      collectCss(fullPath, files);
    } else if (entry.endsWith('.css')) {
      files.push(fullPath);
    }
  }
  return files;
}

const files = ['src', 'packages'].flatMap((base) =>
  collectCss(join(root, base)),
);
const violations = [];

for (const file of files) {
  const key = relative(root, file).split('\\').join('/');
  const content = readFileSync(file, 'utf8');
  const counts = {
    internalSelectors: (content.match(/:global\(\.g-/g) ?? []).length,
    important: (content.match(/!important\b/g) ?? []).length,
  };
  const allowed = baseline[key] ?? { internalSelectors: 0, important: 0 };
  for (const kind of ['internalSelectors', 'important']) {
    if (counts[kind] > allowed[kind]) {
      const label =
        kind === 'internalSelectors' ? ':global(.g-*)' : '!important';
      violations.push(
        `${key}: ${label} ${counts[kind]} > baseline ${allowed[kind]}`,
      );
    }
  }
}

if (violations.length > 0) {
  console.error('Gravity UI guardrail failed:');
  for (const violation of violations) console.error(`  - ${violation}`);
  console.error(
    'Use public Gravity props/tokens/semantic elements instead; ' +
      'if cleanup reduced a baseline, run `node scripts/update-gravity-baseline.mjs`',
  );
  process.exit(1);
}

process.stdout.write(
  `Gravity UI guardrail passed (${files.length} CSS files checked, ` +
    `${Object.keys(baseline).length} baseline allowlisted).\n`,
);
