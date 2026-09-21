/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Button, Card, Text, TextInput } from '@gravity-ui/uikit';
import { Wallet } from '@gravity-ui/icons';
import { ApiError } from '../../shared/api/http-client';
import { applyServerErrors } from '../../shared/lib/form';
import { useLoginMutation } from '../../features/auth/api/auth-api';
import styles from './login-page.module.css';

const loginSchema = z.object({
  email: z.string().trim().min(1, 'Введите email').email('Некорректный email'),
  password: z.string().min(1, 'Введите пароль'),
});

type LoginFormValues = z.infer<typeof loginSchema>;

/** Authentication screen: POST /auth/tokens. */
export function LoginPage() {
  const loginMutation = useLoginMutation();

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<LoginFormValues>({
    resolver: standardSchemaResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  });

  const onSubmit = handleSubmit(async (values) => {
    try {
      await loginMutation.mutateAsync(values);
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, setError);
        return;
      }
      setError('root', {
        type: 'server',
        message:
          error instanceof ApiError
            ? error.message
            : 'Не удалось выполнить вход. Попробуйте ещё раз.',
      });
    }
  });

  return (
    <main className={styles.loginPage}>
      <Card className={styles.loginCard}>
        <div className={styles.loginLogo}>
          <Wallet width={44} height={44} aria-hidden />
        </div>
        <h1 className={styles.loginTitle}>Finik</h1>
        <p className={styles.loginSubtitle}>
          Управленческий финансовый учёт
          <br />
          Войдите, чтобы продолжить
        </p>

        <form className={styles.loginForm} onSubmit={onSubmit} noValidate>
          <TextInput
            label="Email"
            size="l"
            type="email"
            placeholder="admin@finik.local"
            autoComplete="username"
            validationState={errors.email ? 'invalid' : undefined}
            errorMessage={errors.email?.message}
            qa="login-input"
            {...register('email')}
          />
          <TextInput
            label="Пароль"
            size="l"
            type="password"
            placeholder="••••••••"
            autoComplete="current-password"
            validationState={errors.password ? 'invalid' : undefined}
            errorMessage={errors.password?.message}
            qa="login-password"
            {...register('password')}
          />

          {errors.root ? (
            <Text variant="body-2" color="danger" role="alert">
              {errors.root.message}
            </Text>
          ) : null}

          <Button
            type="submit"
            view="action"
            size="l"
            width="max"
            loading={loginMutation.isPending}
            qa="login-submit"
          >
            Войти
          </Button>
        </form>

        <p className={styles.loginHint}>Демо-доступы: admin@finik.local / secret123</p>
      </Card>
    </main>
  );
}
