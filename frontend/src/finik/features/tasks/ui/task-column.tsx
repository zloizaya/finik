import { Icon, Label, Text } from '@gravity-ui/uikit';
import { FolderOpen } from '@gravity-ui/icons';
import type { Task, TaskStatus } from '../../../entities/task';
import { TaskCard } from './task-card';
import { TASK_STATUS_META } from './task-status-meta';
import styles from './task-column.module.css';

export function TaskColumn({
  status,
  tasks,
  draggingId,
  isDragOver,
  onDragStart,
  onDragEnd,
  onDragOver,
  onDrop,
  onEmptyClick,
}: {
  status: TaskStatus;
  tasks: Task[];
  draggingId: number | null;
  isDragOver: boolean;
  onDragStart: (id: number) => void;
  onDragEnd: () => void;
  onDragOver: () => void;
  onDrop: (id: number) => void;
  onEmptyClick: () => void;
}) {
  const meta = TASK_STATUS_META[status];

  return (
    <section
      className={[styles.column, isDragOver ? styles.dragOver : ''].filter(Boolean).join(' ')}
      aria-labelledby={`task-column-title-${status}`}
      data-qa={`task-column-${status}`}
    >
      <header className={styles.header}>
        <span className={styles.dot} style={{ backgroundColor: meta.dotColor }} aria-hidden />
        <Text id={`task-column-title-${status}`} variant="subheader-2" className={styles.title}>
          {meta.label}
        </Text>
        <Label size="xs" theme={meta.theme} className={styles.count} qa={`task-column-count-${status}`}>
          {tasks.length}
        </Label>
      </header>
      <div
        className={styles.body}
        onDragOver={(event) => {
          event.preventDefault();
          event.dataTransfer.dropEffect = 'move';
          onDragOver();
        }}
        onDrop={(event) => {
          event.preventDefault();
          const id = Number(event.dataTransfer.getData('text/task-id'));
          if (id) onDrop(id);
        }}
      >
        {tasks.length === 0 ? (
          <button
            type="button"
            className={styles.empty}
            onClick={onEmptyClick}
            data-qa={`task-column-empty-${status}`}
          >
            <span className={styles.emptyIcon}>
              <Icon data={FolderOpen} size={24} />
            </span>
            <Text variant="subheader-3" className={styles.emptyTitle}>
              Нет задач
            </Text>
            <Text variant="caption-1" color="secondary">
              Перетащите карточку сюда
            </Text>
          </button>
        ) : (
          tasks.map((task) => (
            <TaskCard
              key={task.id}
              task={task}
              isDragging={draggingId === task.id}
              onDragStart={onDragStart}
              onDragEnd={onDragEnd}
            />
          ))
        )}
      </div>
    </section>
  );
}
