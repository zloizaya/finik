'use client';

import { useEffect } from 'react';
import { Button } from '@gravity-ui/uikit';
import { ErrorState } from '@/finik/shared/ui';
import styles from './error.module.css';

interface AppErrorProps {
  error: Error & { digest?: string };
  reset: () => void;
}

/** Корневой error boundary: не оставляем пользователя на стандартном экране Next. */
export default function AppError({ error, reset }: AppErrorProps) {
  useEffect(() => {
    console.error(error);
  }, [error]);

  return (
    <div className={styles.page}>
      <ErrorState
        message={error.message || 'Не удалось выполнить операцию. Повторите попытку.'}
        onRetry={() => reset()}
      />
      <div className={styles.actions}>
        <Button
          view="outlined"
          onClick={() => {
            window.location.hash = '#/';
            window.location.reload();
          }}
        >
          На главную
        </Button>
      </div>
    </div>
  );
}
