'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import {
  Button,
  DropdownMenu,
  Icon,
  Label,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, IconData } from '@gravity-ui/uikit';
import {
  ArrowDown,
  ArrowUp,
  Briefcase,
  Calendar,
  ChevronDown,
  ChevronUp,
  CircleCheck,
  CircleMinus,
  CirclePlay,
  Copy,
  EllipsisVertical,
  FileText,
  Grip,
  Pencil,
  Persons,
  Play,
  Receipt,
  TrashBin,
} from '@gravity-ui/icons';
import {
  DndContext,
  DragOverlay,
  KeyboardSensor,
  PointerSensor,
  closestCenter,
  useDraggable,
  useDroppable,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragStartEvent,
} from '@dnd-kit/core';
import {
  type AutomationMeta,
  type AutomationRule,
  automationEntityLabel,
  automationEventLabel,
} from '@/finik/entities/crm-automation';
import {
  DEMO_BADGE_LABEL,
  EMPTY_CONDITIONS_TOOLTIP,
  PRIORITY_TOOLTIP,
  RULE_ACTION_LABELS,
  describeRuleActions,
  describeRuleConditions,
  reservedRuleStatusPresentation,
  ruleContentBadges,
  ruleDateInfo,
  ruleStatusPresentation,
  ruleTitlePresentation,
} from '../lib/rules-list-view';
import styles from './crm-automation.module.css';

export const ONLY_ADMIN_REASON = 'Доступно только администратору';

export interface RuleActionPermissions {
  canTest: boolean;
  canRun: boolean;
  canUpdate: boolean;
  canDuplicate: boolean;
  canDelete: boolean;
  canActivate: boolean;
  canReorder: boolean;
}

const ENTITY_ICONS: Record<string, IconData> = {
  deal: Briefcase,
  invoice: Receipt,
  contract: FileText,
  counterparty: Persons,
  scheduled_payment: Calendar,
};

function entityIcon(entity: string): IconData {
  return ENTITY_ICONS[entity] ?? FileText;
}

interface EntityBadgeProps {
  entity: string;
  meta: AutomationMeta | undefined;
  ruleId: number;
}

function EntityBadge({ entity, meta, ruleId }: EntityBadgeProps) {
  return (
    <Label
      size="s"
      theme="utility"
      className={styles.entityBadge}
      icon={<Icon data={entityIcon(entity)} size={14} aria-hidden />}
      qa={`automation-rule-entity-${ruleId}`}
    >
      {automationEntityLabel(meta, entity)}
    </Label>
  );
}

interface ReservedStatusBadgeProps {
  ruleId: number;
  status: 'draft' | 'error';
}

/**
 * Зарезервированный бейдж для будущих статусов без переключателя.
 * Сейчас API отдаёт только isActive, поэтому ветка не используется для
 * реальных правил и ничего не выдумывает.
 */
function ReservedStatusBadge({ ruleId, status }: ReservedStatusBadgeProps) {
  const presentation = reservedRuleStatusPresentation(status);
  return (
    <Label
      size="s"
      theme={presentation.theme}
      className={styles.statusBadge}
      icon={
        <Icon
          data={status === 'error' ? CircleMinus : CircleCheck}
          size={14}
          aria-hidden
        />
      }
      qa={`automation-rule-status-${ruleId}`}
    >
      {presentation.label}
    </Label>
  );
}

interface PriorityCellProps {
  rule: AutomationRule;
  canReorder: boolean;
  reorderPending: boolean;
  registerHandle: (id: number, node: HTMLButtonElement | null) => void;
  onKeyboardMove: (delta: number) => void;
}

function PriorityCell({
  rule,
  canReorder,
  reorderPending,
  registerHandle,
  onKeyboardMove,
}: PriorityCellProps) {
  const disabled = !canReorder || reorderPending;
  const { setNodeRef: setDropRef, isOver } = useDroppable({ id: `priority-drop-${rule.id}` });
  const {
    attributes,
    listeners,
    setNodeRef,
    transform,
    isDragging,
  } = useDraggable({
    id: `priority-drag-${rule.id}`,
    disabled,
  });
  const tooltipContent = !canReorder
    ? ONLY_ADMIN_REASON
    : reorderPending
      ? 'Сохранение порядка…'
      : PRIORITY_TOOLTIP;

  return (
    <div
      ref={setDropRef}
      className={`${styles.priorityCell} ${isOver ? styles.priorityCellOver : ''}`}
      data-qa={`automation-priority-${rule.id}`}
    >
      <Tooltip content={tooltipContent} openDelay={300}>
        <span className={styles.tooltipAnchor} title={tooltipContent}>
          <button
            ref={(node) => {
              setNodeRef(node);
              registerHandle(rule.id, node);
            }}
            type="button"
            className={`${styles.dragButton} ${isDragging ? styles.dragButtonDragging : ''}`}
            aria-label={`Приоритет ${rule.priority}: перетащите правило «${rule.name}» или используйте стрелки вверх и вниз`}
            title={tooltipContent}
            disabled={disabled}
            {...attributes}
            {...listeners}
            onKeyDown={(event) => {
              if (event.key === 'ArrowUp') {
                event.preventDefault();
                onKeyboardMove(-1);
              } else if (event.key === 'ArrowDown') {
                event.preventDefault();
                onKeyboardMove(1);
              }
            }}
            style={transform ? { transform: `translate3d(${transform.x}px, ${transform.y}px, 0)` } : undefined}
          >
            <Icon data={Grip} size={16} aria-hidden />
          </button>
        </span>
      </Tooltip>
      <Label
        size="xs"
        theme="utility"
        className={styles.priorityNumber}
        title={PRIORITY_TOOLTIP}
        qa={`automation-priority-number-${rule.id}`}
      >
        {rule.priority}
      </Label>
    </div>
  );
}

interface StatusControlProps {
  rule: AutomationRule;
  canActivate: boolean;
  pending: boolean;
  onToggle: (rule: AutomationRule) => void;
}

function StatusControl({ rule, canActivate, pending, onToggle }: StatusControlProps) {
  const presentation = ruleStatusPresentation(rule);

  if (presentation.kind === 'badge') {
    const reserved = presentation.status === 'draft' ? 'draft' : 'error';
    return (
      <div className={styles.statusControl} data-qa={`automation-rule-status-control-${rule.id}`}>
        <ReservedStatusBadge ruleId={rule.id} status={reserved} />
      </div>
    );
  }

  const disabled = !canActivate || pending;
  const disabledReason = !canActivate ? ONLY_ADMIN_REASON : 'Сохранение статуса…';
  const actionLabel = rule.isActive
    ? `Выключить правило «${rule.name}»`
    : `Включить правило «${rule.name}»`;
  const tooltipContent = disabled ? disabledReason : actionLabel;

  return (
    <div
      className={styles.statusControl}
      data-qa={`automation-rule-status-control-${rule.id}`}
      aria-busy={pending || undefined}
    >
      <Tooltip content={tooltipContent} openDelay={300}>
        <span
          className={`${styles.tooltipAnchor} ${styles.statusAnchor}`}
          title={disabledReason}
          tabIndex={disabled ? 0 : undefined}
          aria-label={disabled ? `${actionLabel}: ${disabledReason}` : undefined}
        >
          <button
            type="button"
            role="switch"
            aria-checked={rule.isActive}
            aria-label={actionLabel}
            aria-busy={pending || undefined}
            disabled={disabled}
            onClick={() => onToggle(rule)}
            title={disabled ? disabledReason : actionLabel}
            className={`${styles.switchControl} ${rule.isActive ? styles.switchControlOn : ''} ${pending ? styles.switchControlLoading : ''}`}
            data-qa={`automation-rule-toggle-${rule.id}`}
          >
            <span className={styles.switchTrack} aria-hidden>
              <span className={styles.switchThumb} />
            </span>
            <span
              className={styles.statusText}
              data-qa={`automation-rule-status-${rule.id}`}
            >
              {presentation.label}
            </span>
          </button>
        </span>
      </Tooltip>
    </div>
  );
}

interface RuleContentCellProps {
  rule: AutomationRule;
  expanded: boolean;
  onToggle: () => void;
}

function RuleContentCell({ rule, expanded, onToggle }: RuleContentCellProps) {
  const badges = ruleContentBadges(rule);
  const disclosureLabel = expanded
    ? `Свернуть условия и действия правила «${rule.name}»`
    : `Показать условия и действия правила «${rule.name}»`;

  return (
    <div className={styles.contentCell} data-qa={`automation-rule-content-${rule.id}`}>
      <div className={styles.contentBadges}>
        {badges.conditions.tooltip ? (
          <Tooltip content={badges.conditions.tooltip} openDelay={300}>
            <span
              className={`${styles.contentBadge} ${styles.contentBadgeMuted}`}
              title={badges.conditions.tooltip}
              tabIndex={0}
              data-qa={`automation-rule-conditions-${rule.id}`}
            >
              {badges.conditions.text}
            </span>
          </Tooltip>
        ) : (
          <span
            className={styles.contentBadge}
            data-qa={`automation-rule-conditions-${rule.id}`}
          >
            {badges.conditions.text}
          </span>
        )}
        <span
          className={`${styles.contentBadge} ${badges.actions.empty ? styles.contentBadgeMuted : ''}`}
          data-qa={`automation-rule-actions-count-${rule.id}`}
        >
          {badges.actions.text}
        </span>
      </div>
      <Tooltip content={expanded ? 'Свернуть' : 'Показать условия и действия'} openDelay={300}>
        <button
          type="button"
          className={styles.expandButton}
          aria-expanded={expanded}
          aria-controls={`automation-rule-detail-${rule.id}`}
          aria-label={disclosureLabel}
          title={disclosureLabel}
          onClick={onToggle}
          data-qa={`automation-rule-expand-${rule.id}`}
        >
          <Icon
            data={expanded ? ChevronUp : ChevronDown}
            size={16}
            className={styles.contentChevron}
            aria-hidden
          />
        </button>
      </Tooltip>
    </div>
  );
}

function RuleContentDetail({
  rule,
  meta,
  expanded,
}: {
  rule: AutomationRule;
  meta: AutomationMeta | undefined;
  expanded: boolean;
}) {
  if (!expanded) {
    return <div id={`automation-rule-detail-${rule.id}`} hidden />;
  }
  const presentation = ruleTitlePresentation(rule);
  const conditions = describeRuleConditions(rule, meta);
  const actions = describeRuleActions(rule, meta);
  return (
    <div
      id={`automation-rule-detail-${rule.id}`}
      className={styles.ruleDetail}
      data-qa={`automation-rule-detail-${rule.id}`}
    >
      {presentation.description ? (
        <div className={styles.ruleDetailDescriptionBlock}>
          <div className={styles.ruleDetailHeading}>Описание</div>
          <p className={styles.ruleDetailDescription}>{presentation.description}</p>
        </div>
      ) : null}
      <div className={styles.ruleDetailGrid}>
        <div className={styles.ruleDetailSection}>
          <div className={styles.ruleDetailHeading}>Условия</div>
          {conditions.length > 0 ? (
            <ul className={styles.ruleDetailList}>
              {conditions.map((line, index) => (
                <li key={`${rule.id}-condition-${index}`}>{line}</li>
              ))}
            </ul>
          ) : (
            <p className={styles.ruleDetailEmpty}>{EMPTY_CONDITIONS_TOOLTIP}</p>
          )}
        </div>
        <div className={styles.ruleDetailSection}>
          <div className={styles.ruleDetailHeading}>Действия</div>
          {actions.length > 0 ? (
            <ol className={styles.ruleDetailList}>
              {actions.map((line, index) => (
                <li key={`${rule.id}-action-${index}`}>{line}</li>
              ))}
            </ol>
          ) : (
            <p className={styles.ruleDetailEmpty}>Действия не настроены.</p>
          )}
        </div>
      </div>
    </div>
  );
}

interface IconActionButtonProps {
  label: string;
  tooltip: string;
  icon: IconData;
  disabled: boolean;
  disabledReason?: string;
  onClick: () => void;
  qa: string;
  showLabel?: boolean;
}

function IconActionButton({
  label,
  tooltip,
  icon,
  disabled,
  disabledReason,
  onClick,
  qa,
  showLabel = false,
}: IconActionButtonProps) {
  const content = disabled ? disabledReason ?? ONLY_ADMIN_REASON : tooltip;
  return (
    <Tooltip content={content} openDelay={300}>
      <span
        className={`${styles.tooltipAnchor} ${showLabel ? styles.cardActionAnchor : ''}`}
        title={content}
        tabIndex={disabled ? 0 : undefined}
        aria-label={disabled ? `${label}: ${content}` : undefined}
      >
        <Button
          view={showLabel ? 'outlined' : 'flat'}
          size="m"
          className={showLabel ? styles.cardActionButton : styles.iconActionButton}
          aria-label={label}
          disabled={disabled}
          onClick={onClick}
          qa={qa}
        >
          <Icon data={icon} size={16} aria-hidden />
          {showLabel ? <span className={styles.actionButtonLabel}>{tooltip}</span> : null}
        </Button>
      </span>
    </Tooltip>
  );
}

interface RuleActionsProps {
  rule: AutomationRule;
  index: number;
  total: number;
  permissions: RuleActionPermissions;
  reorderPending: boolean;
  onTest: (rule: AutomationRule) => void;
  onRun: (rule: AutomationRule) => void;
  onEdit: (rule: AutomationRule) => void;
  onDuplicate: (rule: AutomationRule) => void;
  onDelete: (rule: AutomationRule) => void;
  onMove: (rule: AutomationRule, delta: number) => void;
  variant?: 'table' | 'card';
}

function RuleActions({
  rule,
  index,
  total,
  permissions,
  reorderPending,
  onTest,
  onRun,
  onEdit,
  onDuplicate,
  onDelete,
  onMove,
  variant = 'table',
}: RuleActionsProps) {
  const isCard = variant === 'card';
  const showOverflow =
    permissions.canDuplicate || permissions.canDelete || permissions.canReorder;
  const canMoveUp = permissions.canReorder && index > 0 && !reorderPending;
  const canMoveDown = permissions.canReorder && index < total - 1 && !reorderPending;
  const moveUpReason = !permissions.canReorder
    ? ONLY_ADMIN_REASON
    : reorderPending
      ? 'Сохранение порядка…'
      : 'Правило уже первое';
  const moveDownReason = !permissions.canReorder
    ? ONLY_ADMIN_REASON
    : reorderPending
      ? 'Сохранение порядка…'
      : 'Правило уже последнее';
  const duplicateReason = permissions.canDuplicate ? undefined : ONLY_ADMIN_REASON;
  const deleteReason = permissions.canDelete ? undefined : ONLY_ADMIN_REASON;
  const moveUpDisabledReason = !permissions.canReorder || reorderPending
    ? moveUpReason
    : index === 0
      ? 'Правило уже первое'
      : undefined;
  const moveDownDisabledReason = !permissions.canReorder || reorderPending
    ? moveDownReason
    : index === total - 1
      ? 'Правило уже последнее'
      : undefined;

  const menuText = (label: string, reason?: string) =>
    reason ? (
      <span className={styles.menuItemText}>
        <span>{label}</span>
        <span className={styles.menuItemReason}>{reason}</span>
      </span>
    ) : (
      label
    );

  const menuItems: DropdownMenuItem[] = [
    {
      action: () => onDuplicate(rule),
      text: menuText(RULE_ACTION_LABELS.duplicate, permissions.canDuplicate ? undefined : duplicateReason),
      iconStart: <Icon data={Copy} size={16} aria-hidden />,
      disabled: !permissions.canDuplicate,
      title: duplicateReason,
      qa: `automation-rule-duplicate-${rule.id}`,
      extraProps: !permissions.canDuplicate ? { 'aria-disabled': 'true' } : undefined,
    },
    {
      action: () => onMove(rule, -1),
      text: menuText(RULE_ACTION_LABELS.moveUp, canMoveUp ? undefined : moveUpDisabledReason),
      iconStart: <Icon data={ArrowUp} size={16} aria-hidden />,
      disabled: !canMoveUp,
      title: moveUpDisabledReason,
      qa: `automation-rule-move-up-${rule.id}`,
      extraProps: !canMoveUp ? { 'aria-disabled': 'true' } : undefined,
    },
    {
      action: () => onMove(rule, 1),
      text: menuText(RULE_ACTION_LABELS.moveDown, canMoveDown ? undefined : moveDownDisabledReason),
      iconStart: <Icon data={ArrowDown} size={16} aria-hidden />,
      disabled: !canMoveDown,
      title: moveDownDisabledReason,
      qa: `automation-rule-move-down-${rule.id}`,
      extraProps: !canMoveDown ? { 'aria-disabled': 'true' } : undefined,
    },
    {
      action: () => onDelete(rule),
      text: menuText(RULE_ACTION_LABELS.remove, permissions.canDelete ? undefined : deleteReason),
      theme: 'danger',
      iconStart: <Icon data={TrashBin} size={16} aria-hidden />,
      disabled: !permissions.canDelete,
      title: deleteReason,
      qa: `automation-rule-delete-${rule.id}`,
      extraProps: !permissions.canDelete ? { 'aria-disabled': 'true' } : undefined,
    },
  ];

  return (
    <div
      className={`${styles.rowActions} ${isCard ? styles.rowActionsCard : ''}`}
      data-qa={`automation-rule-quick-actions-${rule.id}`}
    >
      <IconActionButton
        label={`Тест (dry-run) правила «${rule.name}»`}
        tooltip={RULE_ACTION_LABELS.test}
        icon={CirclePlay}
        disabled={!permissions.canTest}
        disabledReason={permissions.canTest ? undefined : ONLY_ADMIN_REASON}
        onClick={() => onTest(rule)}
        qa={`automation-rule-test-${rule.id}`}
        showLabel={isCard}
      />
      <IconActionButton
        label={`Запустить правило «${rule.name}»`}
        tooltip={RULE_ACTION_LABELS.run}
        icon={Play}
        disabled={!permissions.canRun}
        disabledReason={permissions.canRun ? undefined : ONLY_ADMIN_REASON}
        onClick={() => onRun(rule)}
        qa={`automation-rule-run-${rule.id}`}
        showLabel={isCard}
      />
      <IconActionButton
        label={`Изменить правило «${rule.name}»`}
        tooltip={RULE_ACTION_LABELS.edit}
        icon={Pencil}
        disabled={!permissions.canUpdate}
        disabledReason={permissions.canUpdate ? undefined : ONLY_ADMIN_REASON}
        onClick={() => onEdit(rule)}
        qa={`automation-rule-edit-${rule.id}`}
        showLabel={isCard}
      />
      {showOverflow ? (
        <span
          data-qa={`automation-rule-actions-${rule.id}`}
          className={isCard ? styles.cardActionAnchor : undefined}
        >
          <DropdownMenu
            items={menuItems}
            size="m"
            renderSwitcher={(props) => (
              <Button
                {...props}
                view={isCard ? 'outlined' : 'flat'}
                size="m"
                className={isCard ? styles.cardActionButton : styles.iconActionButton}
                aria-label={`Действия с правилом «${rule.name}»`}
                title="Действия"
                qa={`automation-rule-menu-${rule.id}`}
              >
                <Icon data={EllipsisVertical} size={16} aria-hidden />
                {isCard ? <span className={styles.actionButtonLabel}>Ещё</span> : null}
              </Button>
            )}
          />
        </span>
      ) : null}
    </div>
  );
}

function RuleTitleCell({
  rule,
  canOpen,
  onOpen,
}: {
  rule: AutomationRule;
  canOpen: boolean;
  onOpen: (rule: AutomationRule) => void;
}) {
  const presentation = ruleTitlePresentation(rule);
  return (
    <div className={styles.titleCell}>
      <div className={styles.titleRow}>
        {canOpen ? (
          <a
            className={styles.titleLink}
            href={`#/crm/automation/rules/${rule.id}`}
            onClick={(event) => {
              event.preventDefault();
              onOpen(rule);
            }}
            data-qa={`automation-rule-open-${rule.id}`}
            title={presentation.originalTitle}
          >
            {presentation.title}
          </a>
        ) : (
          <span
            className={styles.titleText}
            data-qa={`automation-rule-open-${rule.id}`}
            title={presentation.originalTitle}
          >
            {presentation.title}
          </span>
        )}
        {presentation.isDemo ? (
          <Tooltip content="Демо-правило" openDelay={300}>
            <Label
              size="xs"
              theme="info"
              className={styles.demoBadge}
              qa={`automation-rule-demo-${rule.id}`}
            >
              {DEMO_BADGE_LABEL}
            </Label>
          </Tooltip>
        ) : null}
      </div>
      {presentation.description ? (
        <Tooltip content={presentation.description} openDelay={300}>
          <span
            className={styles.descriptionClamp}
            tabIndex={0}
            title={presentation.description}
            data-qa={`automation-rule-description-${rule.id}`}
          >
            {presentation.description}
          </span>
        </Tooltip>
      ) : null}
    </div>
  );
}

function RuleAuthorDate({
  rule,
  userName,
  authorProfileHref,
}: {
  rule: AutomationRule;
  userName: (id: number | null) => string;
  authorProfileHref?: (id: number | null) => string | null;
}) {
  const dateInfo = ruleDateInfo(rule);
  const authorName = userName(rule.createdByUserId);
  const profileHref = authorProfileHref?.(rule.createdByUserId) ?? null;
  return (
    <div
      className={styles.authorCell}
      data-qa={`automation-rule-author-date-${rule.id}`}
      title={`Автор: ${authorName}. ${dateInfo.tooltip}`}
    >
      <div className={styles.metaLine}>
        <span className={styles.metaLabel}>Автор:</span>{' '}
        {profileHref ? (
          <a
            className={styles.authorLink}
            href={profileHref}
            title={`Открыть профиль: ${authorName}`}
          >
            {authorName}
          </a>
        ) : (
          <span className={styles.authorName} title={authorName}>
            {authorName}
          </span>
        )}
      </div>
      <Tooltip content={dateInfo.tooltip} openDelay={300}>
        <time
          className={`${styles.metaLine} ${styles.metaText}`}
          dateTime={dateInfo.iso === '' ? undefined : dateInfo.iso}
          title={dateInfo.tooltip}
          data-qa={`automation-rule-date-${rule.id}`}
        >
          <span className={styles.metaLabel}>{dateInfo.label}:</span>{' '}
          <span>{dateInfo.display}</span>
        </time>
      </Tooltip>
    </div>
  );
}

interface RulesListProps {
  rules: AutomationRule[];
  meta: AutomationMeta | undefined;
  userName: (id: number | null) => string;
  authorProfileHref?: (id: number | null) => string | null;
  expandedIds: ReadonlySet<number>;
  onToggleExpand: (id: number) => void;
  permissions: RuleActionPermissions;
  reorderPending: boolean;
  activePendingRuleId: number | null;
  onTest: (rule: AutomationRule) => void;
  onRun: (rule: AutomationRule) => void;
  onEdit: (rule: AutomationRule) => void;
  onDuplicate: (rule: AutomationRule) => void;
  onDelete: (rule: AutomationRule) => void;
  onToggleActive: (rule: AutomationRule) => void;
  onMove: (rule: AutomationRule, delta: number) => void;
  onDragMove: (fromId: number, toId: number) => void;
  focusRuleId: number | null;
  onFocusHandled: () => void;
  compact: boolean;
}

/** Список правил: desktop/tablet-таблица (>=768px) и мобильные карточки (<768px). */
export function AutomationRulesList({
  rules,
  meta,
  userName,
  authorProfileHref,
  expandedIds,
  onToggleExpand,
  permissions,
  reorderPending,
  activePendingRuleId,
  onTest,
  onRun,
  onEdit,
  onDuplicate,
  onDelete,
  onToggleActive,
  onMove,
  onDragMove,
  focusRuleId,
  onFocusHandled,
  compact,
}: RulesListProps) {
  const [dragging, setDragging] = useState<AutomationRule | null>(null);
  const handleRefs = useRef(new Map<number, HTMLButtonElement>());

  const registerHandle = useCallback((id: number, node: HTMLButtonElement | null) => {
    if (node) {
      handleRefs.current.set(id, node);
    } else {
      handleRefs.current.delete(id);
    }
  }, []);

  useEffect(() => {
    if (focusRuleId === null) return;
    const node = handleRefs.current.get(focusRuleId);
    if (node) node.focus();
    onFocusHandled();
  }, [focusRuleId, onFocusHandled, rules]);

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
    useSensor(KeyboardSensor),
  );

  const onDragStart = (event: DragStartEvent) => {
    const id = Number(String(event.active.id).replace('priority-drag-', ''));
    setDragging(rules.find((rule) => rule.id === id) ?? null);
  };

  const onDragEnd = (event: DragEndEvent) => {
    setDragging(null);
    if (event.over === null) return;
    const fromId = Number(String(event.active.id).replace('priority-drag-', ''));
    const toId = Number(String(event.over.id).replace('priority-drop-', ''));
    if (Number.isInteger(fromId) && Number.isInteger(toId) && fromId !== toId) {
      onDragMove(fromId, toId);
    }
  };

  const priorityCell = (rule: AutomationRule) => (
    <PriorityCell
      rule={rule}
      canReorder={permissions.canReorder}
      reorderPending={reorderPending}
      registerHandle={registerHandle}
      onKeyboardMove={(delta) => onMove(rule, delta)}
    />
  );

  const actionsCell = (rule: AutomationRule, index: number, variant: 'table' | 'card') => (
    <RuleActions
      rule={rule}
      index={index}
      total={rules.length}
      permissions={permissions}
      reorderPending={reorderPending}
      onTest={onTest}
      onRun={onRun}
      onEdit={onEdit}
      onDuplicate={onDuplicate}
      onDelete={onDelete}
      onMove={onMove}
      variant={variant}
    />
  );

  const statusCell = (rule: AutomationRule) => (
    <StatusControl
      rule={rule}
      canActivate={permissions.canActivate}
      pending={activePendingRuleId === rule.id}
      onToggle={onToggleActive}
    />
  );

  return (
    <DndContext
      sensors={sensors}
      collisionDetection={closestCenter}
      onDragStart={onDragStart}
      onDragEnd={onDragEnd}
      onDragCancel={() => setDragging(null)}
    >
      {compact ? (
        <div
          className={styles.ruleCards}
          role="list"
          aria-label="Правила автоматизации"
          data-qa="automation-rules-cards"
        >
          {rules.map((rule, index) => {
            const expanded = expandedIds.has(rule.id);
            return (
              <article
                key={rule.id}
                className={styles.ruleCard}
                role="listitem"
                aria-label={ruleTitlePresentation(rule).title}
                data-qa={`automation-rule-card-${rule.id}`}
              >
                <div className={styles.ruleCardTop}>
                  {priorityCell(rule)}
                  {statusCell(rule)}
                </div>
                <RuleTitleCell
                  rule={rule}
                  canOpen={permissions.canUpdate}
                  onOpen={onEdit}
                />
                <dl className={styles.ruleCardMeta}>
                  <div className={styles.ruleCardMetaItem}>
                    <dt>Сущность</dt>
                    <dd>
                      <EntityBadge entity={rule.entity} meta={meta} ruleId={rule.id} />
                    </dd>
                  </div>
                  <div className={styles.ruleCardMetaItem}>
                    <dt>Событие</dt>
                    <dd>{automationEventLabel(meta, rule.event)}</dd>
                  </div>
                  <div className={styles.ruleCardMetaItem}>
                    <dt>Автор и дата</dt>
                    <dd>
                      <RuleAuthorDate
                        rule={rule}
                        userName={userName}
                        authorProfileHref={authorProfileHref}
                      />
                    </dd>
                  </div>
                </dl>
                <div className={styles.ruleCardContent}>
                  <RuleContentCell
                    rule={rule}
                    expanded={expanded}
                    onToggle={() => onToggleExpand(rule.id)}
                  />
                  <RuleContentDetail rule={rule} meta={meta} expanded={expanded} />
                </div>
                <div className={styles.ruleCardActions}>
                  {actionsCell(rule, index, 'card')}
                </div>
              </article>
            );
          })}
        </div>
      ) : (
        <div className={styles.rulesTableWrap}>
          <table
            className={styles.rulesTable}
            aria-label="Правила автоматизации CRM"
            data-qa="automation-rules-table"
          >
            <caption className={styles.srOnly}>Список правил автоматизации CRM</caption>
            <thead>
              <tr>
                <th
                  scope="col"
                  aria-sort="ascending"
                  className={`${styles.ruleHeader} ${styles.stickyColumn}`}
                  title={PRIORITY_TOOLTIP}
                >
                  <span>Правило</span>
                  <span className={styles.srOnly}>
                    {' '}
                    — сортировка по приоритету: меньшее число — раньше
                  </span>
                </th>
                <th scope="col" className={styles.entityHeader}>
                  Сущность
                </th>
                <th scope="col" className={styles.eventHeader}>
                  Событие
                </th>
                <th scope="col" className={styles.contentHeader}>
                  Условия / действия
                </th>
                <th scope="col" className={styles.statusHeader}>
                  Статус
                </th>
                <th scope="col" className={styles.authorHeader}>
                  Автор / дата
                </th>
                <th scope="col" className={styles.actionsHeader}>
                  Действия
                </th>
              </tr>
            </thead>
            <tbody>
              {rules.map((rule, index) => {
                const expanded = expandedIds.has(rule.id);
                return (
                  <RuleTableRows
                    key={rule.id}
                    rule={rule}
                    meta={meta}
                    userName={userName}
                    authorProfileHref={authorProfileHref}
                    expanded={expanded}
                    onToggleExpand={() => onToggleExpand(rule.id)}
                    onOpen={onEdit}
                    canOpen={permissions.canUpdate}
                    priority={priorityCell(rule)}
                    status={statusCell(rule)}
                    actions={actionsCell(rule, index, 'table')}
                  />
                );
              })}
            </tbody>
          </table>
        </div>
      )}
      <DragOverlay>
        {dragging ? <div className={styles.dragOverlay}>{dragging.name}</div> : null}
      </DragOverlay>
    </DndContext>
  );
}

function RuleTableRows({
  rule,
  meta,
  userName,
  authorProfileHref,
  expanded,
  onToggleExpand,
  onOpen,
  canOpen,
  priority,
  status,
  actions,
}: {
  rule: AutomationRule;
  meta: AutomationMeta | undefined;
  userName: (id: number | null) => string;
  authorProfileHref?: (id: number | null) => string | null;
  expanded: boolean;
  onToggleExpand: () => void;
  onOpen: (rule: AutomationRule) => void;
  canOpen: boolean;
  priority: ReactNode;
  status: ReactNode;
  actions: ReactNode;
}) {
  const eventLabel = automationEventLabel(meta, rule.event);
  return (
    <>
      <tr className={styles.ruleRow} data-qa={`automation-rule-row-${rule.id}`}>
        <td className={`${styles.ruleTd} ${styles.stickyColumn}`}>
          <div className={styles.ruleCell}>
            {priority}
            <RuleTitleCell rule={rule} canOpen={canOpen} onOpen={onOpen} />
          </div>
        </td>
        <td className={styles.entityTd}>
          <EntityBadge entity={rule.entity} meta={meta} ruleId={rule.id} />
        </td>
        <td className={styles.eventTd}>
          <span className={styles.eventLabel} title={eventLabel}>
            {eventLabel}
          </span>
        </td>
        <td className={styles.contentTd}>
          <RuleContentCell
            rule={rule}
            expanded={expanded}
            onToggle={onToggleExpand}
          />
        </td>
        <td className={styles.statusTd}>{status}</td>
        <td className={styles.authorTd}>
          <RuleAuthorDate
            rule={rule}
            userName={userName}
            authorProfileHref={authorProfileHref}
          />
        </td>
        <td className={styles.actionsTd}>{actions}</td>
      </tr>
      <tr className={styles.ruleDetailRow} hidden={!expanded}>
        <td colSpan={7}>
          <RuleContentDetail rule={rule} meta={meta} expanded={expanded} />
        </td>
      </tr>
    </>
  );
}
