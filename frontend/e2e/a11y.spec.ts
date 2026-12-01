import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { expect, test } from '@playwright/test';
import { installApiMock } from './support/api-mock';
import { login } from './support/ui';

const require = createRequire(__filename);
const axeSource = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

interface AxeNode {
  target: string[];
  failureSummary?: string;
}

interface AxeViolation {
  id: string;
  impact: string | null;
  help: string;
  nodes: AxeNode[];
}

interface AxeResult {
  violations: AxeViolation[];
}

async function runAxe(page: import('@playwright/test').Page): Promise<AxeResult> {
  await page.addScriptTag({ content: axeSource });

  return page.evaluate(async () => {
    const axe = (window as unknown as {
      axe: {
        run: (
          context: Document,
          options: { runOnly: { type: 'tag'; values: string[] } },
        ) => Promise<{
          violations: Array<{
            id: string;
            impact: string | null;
            help: string;
            nodes: Array<{ target: string[]; failureSummary?: string }>;
          }>;
        }>;
      };
    }).axe;

    return axe.run(document, {
      runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] },
    });
  });
}

const BASELINE_SERIOUS_COLOR_CONTRAST = 'color-contrast';
const BASELINE_GRAVITY_COMPOSITE_BAR = 'gn-composite-bar-item__btn-icon';

function isKnownGravityCompositeBarViolation(violation: AxeViolation): boolean {
  return (
    violation.id === 'aria-allowed-attr' &&
    violation.nodes.length > 0 &&
    violation.nodes.every((node) =>
      node.target.some((target) => target.includes(BASELINE_GRAVITY_COMPOSITE_BAR)),
    )
  );
}

/**
 * Serious color-contrast issues are tracked as a baseline until the Gravity
 * theme is adjusted: the current secondary text and outlined-success button
 * colours do not reach 4.5:1 on white. The composite-bar aria attribute is a
 * documented Gravity-internal issue. Everything else serious/critical blocks.
 */
function blockingViolations(result: AxeResult): AxeViolation[] {
  return result.violations.filter(
    (violation) =>
      !isKnownGravityCompositeBarViolation(violation) &&
      (violation.impact === 'critical' ||
        (violation.impact === 'serious' && violation.id !== BASELINE_SERIOUS_COLOR_CONTRAST)),
  );
}

function baselineColorContrastViolations(result: AxeResult): AxeViolation[] {
  return result.violations.filter(
    (violation) =>
      violation.id === BASELINE_SERIOUS_COLOR_CONTRAST &&
      (violation.impact === 'serious' || violation.impact === 'critical'),
  );
}

function violationSummary(violations: AxeViolation[]): string {
  return violations
    .map(
      (violation) =>
        `${violation.impact ?? 'unknown'} ${violation.id}: ${violation.help} (${violation.nodes
          .map((node) => node.target.join(' '))
          .join(', ')})`,
    )
    .join('\n');
}

test.describe('WCAG 2 A/AA smoke', () => {
  test('login page has no blocking violations (critical / serious non-contrast)', async ({ page }) => {
    await installApiMock(page, 'admin');
    await page.goto('/#/login');
    await expect(page.locator('[data-qa="login-input"]')).toBeVisible();

    const result = await runAxe(page);
    const blocking = blockingViolations(result);
    const baseline = baselineColorContrastViolations(result);
    if (baseline.length > 0) {
      console.warn(`[a11y baseline] ${violationSummary(baseline)}`);
    }
    expect(blocking, violationSummary(blocking)).toEqual([]);
  });

  test('dashboard has no blocking violations (critical / serious non-contrast)', async ({ page }) => {
    await login(page, 'admin');
    await page.waitForTimeout(800);

    const result = await runAxe(page);
    const blocking = blockingViolations(result);
    const baseline = baselineColorContrastViolations(result);
    if (baseline.length > 0) {
      console.warn(`[a11y baseline] ${violationSummary(baseline)}`);
    }
    expect(blocking, violationSummary(blocking)).toEqual([]);
  });

  test('automation builder has no blocking violations (critical / serious non-contrast)', async ({ page }) => {
    await login(page, 'admin', {
      automationRules: [
        {
          id: 1,
          name: 'A11y правило',
          entity: 'deal',
          event: 'deal.created',
          conditions: [{ field: 'amount', operator: 'gt', value: 100_000 }],
          actions: [{ type: 'create_task', params: { title: 'Проверить' } }],
        },
      ],
    });
    await page.evaluate(() => {
      window.location.hash = '#/crm/automation/rules/new';
    });
    await expect(page.locator('[data-qa="automation-name"]')).toBeVisible();
    await page.waitForTimeout(800);

    const result = await runAxe(page);
    const blocking = blockingViolations(result);
    const baseline = baselineColorContrastViolations(result);
    if (baseline.length > 0) {
      console.warn(`[a11y baseline] ${violationSummary(baseline)}`);
    }
    expect(blocking, violationSummary(blocking)).toEqual([]);
  });

  test('transactions list has no blocking violations (critical / serious non-contrast)', async ({ page }) => {
    await login(page, 'admin');
    await page.evaluate(() => {
      window.location.hash = '#/transactions';
    });
    await expect(page.locator('[data-qa="transaction-create-expense"]')).toBeVisible();
    await page.waitForTimeout(800);

    const result = await runAxe(page);
    const blocking = blockingViolations(result);
    const baseline = baselineColorContrastViolations(result);
    if (baseline.length > 0) {
      console.warn(`[a11y baseline] ${violationSummary(baseline)}`);
    }
    expect(blocking, violationSummary(blocking)).toEqual([]);
  });
});
