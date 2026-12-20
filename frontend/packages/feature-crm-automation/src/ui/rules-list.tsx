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
  Switch,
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
  EMPTY_CONDITIONS_TOOLTIP,
  actionsCountText,
  automationRuleStatus,
  conditionsCountText,
  describeRuleActions,
  describeRuleConditions,
  ruleContentCounts,
  ruleDateInfo,
  RULE_STATUS_LABELS,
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

interface RuleStatusBadgeProps {
  rule: AutomationRule;
}

function RuleStatusBadge({ rule }: RuleStatusBadgeProps) {
  const status = automationRuleStatus(rule);
  const active = status === 'active';
  return (
    <Label
      size="s"
      theme={active ? 'success' : 'normal'}
      className={styles.statusBadge}
      icon={<Icon data={active ? CircleCheck : CircleMinus} size={14} aria-hidden />}
      qa={`automation-rule-status-${rule.id}`}
    >
      {RULE_STATUS_LABELS[status]}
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
      : 'Порядок выполнения';

  return (
    <div
      ref={setDropRef}
      className={`${styles.priorityCell} ${isOver ? styles.priorityCellOver : ''}`}
      data-qa={`automation-priority-${rule.id}`}
    >
      <Tooltip content={tooltipContent} openDelay={300}>
        <span
          className={styles.tooltipAnchor}
          title={disabled ? tooltipContent : undefined}
        >
          <button
            ref={(node) => {
              setNodeRef(node);
              registerHandle(rule.id, node);
            }}
            type="button"
            className={`${styles.dragButton} ${isDragging ? styles.dragButtonDragging : ''}`}
            aria-label={`Порядок выполнения: перетащить правило «${rule.name}» для изменения приоритета`}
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
      <Label size="xs" theme="utility" className={styles.priorityNumber}>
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
  const disabled = !canActivate || pending;
  const disabledReason = !canActivate ? ONLY_ADMIN_REASON : 'Сохранение статуса…';
  const actionLabel = rule.isActive ? 'Выключить правило' : 'Включить правило';
  const switchControl = (
    <Switch
      size="m"
      checked={rule.isActive}
      loading={pending}
      disabled={disabled}
      onUpdate={() => onToggle(rule)}
      qa={`automation-rule-toggle-${rule.id}`}
      controlProps={{
        'aria-label': `${actionLabel} «${rule.name}»`,
        title: disabled ? disabledReason : actionLabel,
      }}
    />
  );

  return (
    <div className={styles.statusControl} data-qa={`automation-rule-status-control-${rule.id}`}>
      <RuleStatusBadge rule={rule} />
      <Tooltip content={disabled ? disabledReason : actionLabel} openDelay={300}>
        <span
          className={styles.tooltipAnchor}
          title={disabled ? disabledReason : undefined}
          tabIndex={disabled ? 0 : undefined}
          aria-label={disabled ? disabledReason : undefined}
        >
          {switchControl}
        </span>
      </Tooltip>
    </div>
  );
}

function ContentToggle({
  rule,
  meta,
  expanded,
  onToggle,
}: {
  rule: AutomationRule;
  meta: AutomationMeta | undefined;
  expanded: boolean;
  onToggle: () => void;
}) {
  void meta;
  const counts = ruleContentCounts(rule);
  const zero = counts.conditions === 0;
  const tooltip = zero ? EMPTY_CONDITIONS_TOOLTIP : undefined;
  const button = (
    <button
      type="button"
      className={styles.contentToggle}
      aria-expanded={expanded}
      aria-controls={`automation-rule-detail-${rule.id}`}
      onClick={onToggle}
      title={tooltip}
      data-qa={`automation-rule-expand-${rule.id}`}
    >
      <span>{conditionsCountText(counts.conditions)}</span>
      <span className={styles.contentSeparator} aria-hidden>
        {' · '}
      </span>
      <span>{actionsCountText(counts.actions)}</span>
      <Icon data={expanded ? ChevronUp : ChevronDown} size={14} className={styles.contentChevron} aria-hidden />
    </button>
  );

  return tooltip ? (
    <Tooltip content={tooltip} openDelay={300}>
      <span className={styles.tooltipAnchor + ' ' + styles.contentToggleAnchor}>{button}</span>
    </Tooltip>
  ) : (
    button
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
  if (!expanded) return null;
  const conditions = describeRuleConditions(rule, meta);
  const actions = describeRuleActions(rule, meta);
  return (
    <div
      id={`automation-rule-detail-${rule.id}`}
      className={styles.ruleDetail}
      data-qa={`automation-rule-detail-${rule.id}`}
    >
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
  );
}

interface IconActionButtonProps {
  label: string;
  tooltip: string;
  icon: IconData;
  disabled: boolean;
  onClick: () => void;
  qa: string;
}

function IconActionButton({
  label,
  tooltip,
  icon,
  disabled,
  onClick,
  qa,
}: IconActionButtonProps) {
  const content = disabled ? ONLY_ADMIN_REASON : tooltip;
  return (
    <Tooltip content={content} openDelay={300}>
      <span
        className={styles.tooltipAnchor}
        title={disabled ? content : undefined}
        tabIndex={disabled ? 0 : undefined}
        aria-label={disabled ? `${label}: ${content}` : undefined}
      >
        <Button
          view="flat"
          size="m"
          className={styles.iconActionButton}
          aria-label={label}
          disabled={disabled}
          onClick={onClick}
          qa={qa}
        >
          <Icon data={icon} size={16} aria-hidden />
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
}: RuleActionsProps) {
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

  const menuItems: DropdownMenuItem[] = [
    {
      action: () => onDuplicate(rule),
      text: 'Копировать',
      iconStart: <Icon data={Copy} size={16} aria-hidden />,
      disabled: !permissions.canDuplicate,
      title: duplicateReason,
    },
    {
      action: () => onMove(rule, -1),
      text: 'Выше',
      iconStart: <Icon data={ArrowUp} size={16} aria-hidden />,
      disabled: !canMoveUp,
      title: !permissions.canReorder || reorderPending ? moveUpReason : index === 0 ? 'Правило уже первое' : undefined,
    },
    {
      action: () => onMove(rule, 1),
      text: 'Ниже',
      iconStart: <Icon data={ArrowDown} size={16} aria-hidden />,
      disabled: !canMoveDown,
      title: !permissions.canReorder || reorderPending ? moveDownReason : index === total - 1 ? 'Правило уже последнее' : undefined,
    },
    {
      action: () => onDelete(rule),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <Icon data={TrashBin} size={16} aria-hidden />,
      disabled: !permissions.canDelete,
      title: deleteReason,
    },
  ];

  return (
    <div className={styles.rowActions} data-qa={`automation-rule-quick-actions-${rule.id}`}>
      <IconActionButton
        label={`Тест (dry-run) правила «${rule.name}»`}
        tooltip="Тест (dry-run)"
        icon={CirclePlay}
        disabled={!permissions.canTest}
        onClick={() => onTest(rule)}
        qa={`automation-rule-test-${rule.id}`}
      />
      <IconActionButton
        label={`Запустить правило «${rule.name}»`}
        tooltip="Запустить"
        icon={Play}
        disabled={!permissions.canRun}
        onClick={() => onRun(rule)}
        qa={`automation-rule-run-${rule.id}`}
      />
      <IconActionButton
        label={`Изменить правило «${rule.name}»`}
        tooltip="Изменить"
        icon={Pencil}
        disabled={!permissions.canUpdate}
        onClick={() => onEdit(rule)}
        qa={`automation-rule-edit-${rule.id}`}
      />
      {showOverflow ? (
        <span data-qa={`automation-rule-actions-${rule.id}`}>
          <DropdownMenu
            items={menuItems}
            size="m"
            renderSwitcher={(props) => (
              <Button
                {...props}
                view="flat"
                size="m"
                className={styles.iconActionButton}
                aria-label={`Действия с правилом «${rule.name}»`}
                qa={`automation-rule-menu-${rule.id}`}
              >
                <Icon data={EllipsisVertical} size={16} aria-hidden />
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
  canOpen = true,
  onOpen,
}: {
  rule: AutomationRule;
  canOpen?: boolean;
  onOpen: (rule: AutomationRule) => void;
}) {
  return (
    <div className={styles.titleCell}>
      <button
        type="button"
        className={styles.titleButton}
        onClick={() => {
          if (canOpen) onOpen(rule);
        }}
        disabled={!canOpen}
        data-qa={`automation-rule-open-${rule.id}`}
        title={rule.name}
      >
        {rule.name}
      </button>
      {rule.description ? (
        <Tooltip content={rule.description} openDelay={300}>
          <span className={styles.descriptionClamp} tabIndex={0} title={rule.description}>
            {rule.description}
          </span>
        </Tooltip>
      ) : null}
    </div>
  );
}

function RuleAuthorDate({
  rule,
  userName,
}: {
  rule: AutomationRule;
  userName: (id: number | null) => string;
}) {
  const dateInfo = ruleDateInfo(rule);
  return (
    <div className={styles.authorCell}>
      <span className={styles.authorName}>{userName(rule.createdByUserId)}</span>
      <Tooltip content={dateInfo.tooltip} openDelay={300}>
        <time className={styles.metaText} dateTime={dateInfo.iso === '' ? undefined : dateInfo.iso} title={dateInfo.tooltip}>
          {dateInfo.display}
        </time>
      </Tooltip>
    </div>
  );
}

interface RulesListProps {
  rules: AutomationRule[];
  meta: AutomationMeta | undefined;
  userName: (id: number | null) => string;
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

/** Список правил: desktop-таблица (>=1100px) и мобильные/планшетные карточки. */
export function AutomationRulesList({
  rules,
  meta,
  userName,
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

  const actionsCell = (rule: AutomationRule, index: number) => (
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
                aria-label={rule.name}
                data-qa={`automation-rule-card-${rule.id}`}
              >
                <div className={styles.ruleCardTop}>
                  {priorityCell(rule)}
                  {statusCell(rule)}
                </div>
                <RuleTitleCell rule={rule} onOpen={onEdit} />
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
                    <dt>Автор / дата</dt>
                    <dd>
                      <RuleAuthorDate rule={rule} userName={userName} />
                    </dd>
                  </div>
                </dl>
                <div className={styles.ruleCardContent}>
                  <ContentToggle
                    rule={rule}
                    meta={meta}
                    expanded={expanded}
                    onToggle={() => onToggleExpand(rule.id)}
                  />
                  <RuleContentDetail rule={rule} meta={meta} expanded={expanded} />
                </div>
                <div className={styles.ruleCardActions}>{actionsCell(rule, index)}</div>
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
                <th scope="col" aria-sort="ascending" className={styles.priorityHeader}>
                  <span title="Порядок выполнения">Приоритет</span>
                </th>
                <th scope="col">Название</th>
                <th scope="col">Сущность</th>
                <th scope="col">Событие</th>
                <th scope="col">Условия / действия</th>
                <th scope="col">Статус</th>
                <th scope="col">Автор / дата</th>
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
                    expanded={expanded}
                    onToggleExpand={() => onToggleExpand(rule.id)}
                    onOpen={onEdit}
                    priority={priorityCell(rule)}
                    status={statusCell(rule)}
                    actions={actionsCell(rule, index)}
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
  expanded,
  onToggleExpand,
  onOpen,
  priority,
  status,
  actions,
}: {
  rule: AutomationRule;
  meta: AutomationMeta | undefined;
  userName: (id: number | null) => string;
  expanded: boolean;
  onToggleExpand: () => void;
  onOpen: (rule: AutomationRule) => void;
  priority: ReactNode;
  status: ReactNode;
  actions: ReactNode;
}) {
  const eventLabel = automationEventLabel(meta, rule.event);
  return (
    <>
      <tr className={styles.ruleRow} data-qa={`automation-rule-row-${rule.id}`}>
        <td className={styles.priorityTd}>{priority}</td>
        <td>
          <RuleTitleCell rule={rule} onOpen={onOpen} />
        </td>
        <td>
          <EntityBadge entity={rule.entity} meta={meta} ruleId={rule.id} />
        </td>
        <td>
          <span className={styles.eventLabel} title={eventLabel}>
            {eventLabel}
          </span>
        </td>
        <td>
          <ContentToggle rule={rule} meta={meta} expanded={expanded} onToggle={onToggleExpand} />
        </td>
        <td>{status}</td>
        <td>
          <RuleAuthorDate rule={rule} userName={userName} />
        </td>
        <td className={styles.actionsTd}>{actions}</td>
      </tr>
      {expanded ? (
        <tr className={styles.ruleDetailRow}>
          <td colSpan={8}>
            <RuleContentDetail rule={rule} meta={meta} expanded={expanded} />
          </td>
        </tr>
      ) : null}
    </>
  );
}
