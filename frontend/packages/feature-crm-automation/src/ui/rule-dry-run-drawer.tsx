'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Icon } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { Xmark } from '@gravity-ui/icons';
import type { AutomationMeta, AutomationRule } from '@/finik/entities/crm-automation';
import { MEDIA_MOBILE, useMediaQuery } from '@/finik/shared/lib/use-media-query';
import { DryRunPanel } from './dry-run-panel';
import styles from './crm-automation.module.css';

const DESKTOP_DRAWER_WIDTH = 560;

export interface RuleDryRunDrawerProps {
  rule: AutomationRule | null;
  meta: AutomationMeta | undefined;
  onClose: () => void;
}

/** Side drawer для dry-run правила: 560px на десктопе, полноэкранный на мобильном. */
export function RuleDryRunDrawer({ rule, meta, onClose }: RuleDryRunDrawerProps) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const viewportWidth = typeof window === 'undefined' ? DESKTOP_DRAWER_WIDTH : window.innerWidth;
  const size = isMobile ? viewportWidth : Math.min(DESKTOP_DRAWER_WIDTH, viewportWidth);

  return (
    <Drawer
      open={rule !== null}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
      placement="right"
      size={size}
      contentOverflow="auto"
      aria-labelledby="automation-dry-run-drawer-title"
      returnFocus
      qa="automation-test-drawer"
    >
      {rule ? (
        <div className={styles.drawerBody} data-qa="automation-test-drawer-content">
          <div className={styles.drawerHeader}>
            <div className={styles.drawerTitleWrap}>
              <h2 id="automation-dry-run-drawer-title" className={styles.drawerTitle}>
                Тест правила «{rule.name}»
              </h2>
              {rule.description ? (
                <p className={styles.drawerSubtitle}>{rule.description}</p>
              ) : null}
            </div>
            <Button
              view="flat"
              size="m"
              onClick={onClose}
              aria-label="Закрыть тест правила"
              qa="automation-test-drawer-close"
            >
              <Icon data={Xmark} size={16} aria-hidden />
            </Button>
          </div>
          <DryRunPanel
            key={rule.id}
            ruleId={rule.id}
            rule={rule}
            meta={meta}
            canRun={false}
            titleId="automation-dry-run-panel-title"
          />
        </div>
      ) : null}
    </Drawer>
  );
}
