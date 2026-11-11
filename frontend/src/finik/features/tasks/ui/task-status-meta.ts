import {
  TASK_STATUS_LABELS,
  type TaskStatus,
} from '../../../entities/task';

type StatusTheme = 'unknown' | 'info' | 'warning' | 'success' | 'danger';

interface TaskStatusMeta {
  label: string;
  /** Цвет точки статуса в заголовке колонки. */
  dotColor: string;
  /** Тема счётчика задач в заголовке колонки. */
  theme: StatusTheme;
}

export const TASK_STATUS_META: Record<TaskStatus, TaskStatusMeta> = {
  todo: {
    label: TASK_STATUS_LABELS.todo,
    dotColor: 'var(--g-color-base-generic)',
    theme: 'unknown',
  },
  in_progress: {
    label: TASK_STATUS_LABELS.in_progress,
    dotColor: 'var(--g-color-base-info-medium)',
    theme: 'info',
  },
  review: {
    label: TASK_STATUS_LABELS.review,
    dotColor: 'var(--g-color-base-warning-medium)',
    theme: 'warning',
  },
  done: {
    label: TASK_STATUS_LABELS.done,
    dotColor: 'var(--g-color-base-positive-medium)',
    theme: 'success',
  },
  cancelled: {
    label: TASK_STATUS_LABELS.cancelled,
    dotColor: 'var(--g-color-base-danger-medium)',
    theme: 'danger',
  },
};
