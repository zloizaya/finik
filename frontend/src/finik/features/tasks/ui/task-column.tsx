import { Icon, Label, Text } from '@gravity-ui/uikit';
import { ListCheck } from '@gravity-ui/icons';
import { TASK_STAGE_DEFAULT_COLOR, type TaskStage } from '../../../entities/task-stage';
import type { Task } from '../../../entities/task';
import { TaskCard } from './task-card';
import styles from './task-column.module.css';

export function TaskColumn({
  stage,
  tasks,
  assigneeNames,
  draggingId,
  isDragOver,
  onDragStart,
  onDragEnd,
  onDragOver,
  onDrop,
  onEmptyClick,
}: {
  stage: TaskStage;
  tasks: Task[];
  assigneeNames: ReadonlyMap<number, string>;
  draggingId: number | null;
  isDragOver: boolean;
  onDragStart: (id: number) => void;
  onDragEnd: () => void;
  onDragOver: () => void;
  onDrop: (id: number) => void;
  onEmptyClick: () => void;
}) {
  const stageKey = String(stage.id);

  return (
    <section
      className={[styles.column, isDragOver ? styles.dragOver : ''].filter(Boolean).join(' ')}
      aria-labelledby={`task-column-title-${stageKey}`}
      data-qa={`task-column-${stageKey}`}
      data-stage-name={stage.name}
    >
      <header className={styles.header}>
        <span
          className={styles.dot}
          style={{ backgroundColor: stage.color ?? TASK_STAGE_DEFAULT_COLOR }}
          aria-hidden
        />
        <Text id={`task-column-title-${stageKey}`} variant="subheader-2" className={styles.title}>
          {stage.name}
        </Text>
        <Label size="s" theme="normal" className={styles.count} qa={`task-column-count-${stageKey}`}>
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
            data-qa={`task-column-empty-${stageKey}`}
          >
            <span className={styles.emptyIcon}>
              <Icon data={ListCheck} size={24} />
            </span>
            <Text variant="subheader-3" className={styles.emptyTitle}>
              Задач нет
            </Text>
            <Text variant="caption-1" color="secondary">
              Создайте задачу
            </Text>
          </button>
        ) : (
          tasks.map((task) => (
            <TaskCard
              key={task.id}
              task={task}
              assigneeNames={assigneeNames}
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
