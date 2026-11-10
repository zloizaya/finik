import { Card, Flex, Icon, Label, Text } from '@gravity-ui/uikit';
import { Clock } from '@gravity-ui/icons';
import { dateTime } from '@gravity-ui/date-utils';
import { API_DATE_FORMAT, formatDateRu } from '../../../shared/lib/date';
import { navigateToTask } from '../../../app/router';
import {
  TASK_PRIORITY_LABELS,
  type Task,
  type TaskPriority,
} from '../../../entities/task';
import styles from './task-card.module.css';

const PRIORITY_THEME: Record<TaskPriority, 'normal' | 'info' | 'warning' | 'danger'> = {
  low: 'normal',
  normal: 'info',
  high: 'warning',
  urgent: 'danger',
};

function daysUntil(value: string): number | null {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  if (!parsed.isValid()) return null;
  return parsed.startOf('day').diff(dateTime().startOf('day'), 'day');
}

function dueLabel(task: Task, days: number | null): string {
  if (days === 0) return 'Сегодня';
  if (days === 1) return 'Завтра';
  return task.dueDate ? formatDateRu(task.dueDate) : '';
}

function dueTone(task: Task, days: number | null): 'danger' | 'warning' | 'muted' {
  if (task.status === 'done' || task.status === 'cancelled' || days === null) return 'muted';
  if (days < 0) return 'danger';
  if (days === 0) return 'warning';
  return 'muted';
}

export function TaskCard({
  task,
  isDragging,
  onDragStart,
  onDragEnd,
}: {
  task: Task;
  isDragging: boolean;
  onDragStart: (id: number) => void;
  onDragEnd: () => void;
}) {
  const days = task.dueDate ? daysUntil(task.dueDate) : null;
  const isFinished = task.status === 'done' || task.status === 'cancelled';
  const tone = dueTone(task, days);
  const toneClass =
    tone === 'danger' ? styles.dueDanger : tone === 'warning' ? styles.dueWarning : styles.dueMuted;

  const openTask = () => {
    navigateToTask(task.id);
  };

  return (
    <div
      role="button"
      tabIndex={0}
      draggable
      aria-label={`Открыть задачу «${task.title}»`}
      data-qa={`task-card-${task.id}`}
      className={[
        styles.card,
        isDragging ? styles.dragging : '',
        isFinished ? styles.finished : '',
      ]
        .filter(Boolean)
        .join(' ')}
      onClick={openTask}
      onKeyDown={(event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        openTask();
      }}
      onDragStart={(event) => {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/task-id', String(task.id));
        onDragStart(task.id);
      }}
      onDragEnd={onDragEnd}
    >
      <Card view="raised" className={styles.surface}>
        <h3 className={styles.title}>{task.title}</h3>
        {task.description ? <p className={styles.description}>{task.description}</p> : null}
        <div className={styles.meta}>
          <Label
            size="s"
            theme={PRIORITY_THEME[task.priority]}
            qa={`task-card-priority-${task.id}`}
          >
            {TASK_PRIORITY_LABELS[task.priority]}
          </Label>
          {task.dueDate ? (
            <Flex
              alignItems="center"
              gap="1"
              className={`${styles.due} ${toneClass}`}
              qa={`task-card-due-${task.id}`}
            >
              <Icon data={Clock} size={12} />
              <Text variant="caption-2">{dueLabel(task, days)}</Text>
            </Flex>
          ) : null}
        </div>
      </Card>
    </div>
  );
}
