'use client';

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

import { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Button, Text, TextInput } from '@gravity-ui/uikit';
import { ApiError } from '../../shared/api/http-client';
import { applyServerErrors } from '../../shared/lib/form';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ContentCard, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import {
  useChangePasswordMutation,
  useMeQuery,
  useUpdateProfileMutation,
} from '../../features/auth/api/auth-api';
import { BotLinkCard } from '../../features/bot/ui/bot-link-card';
import styles from './profile-page.module.css';

const PROFILE_SCHEMA = z.object({
  lastName: z.string().trim().max(100, 'Не более 100 символов'),
  firstName: z.string().trim().max(100, 'Не более 100 символов'),
  middleName: z.string().trim().max(100, 'Не более 100 символов'),
  email: z
    .string()
    .trim()
    .min(1, 'Введите email')
    .max(255, 'Не более 255 символов')
    .email('Некорректный email'),
  phone: z.string().trim().max(32, 'Не более 32 символов'),
});

type ProfileFormValues = z.infer<typeof PROFILE_SCHEMA>;
const PASSWORD_SCHEMA = z
  .object({
    currentPassword: z.string().min(1, 'Введите текущий пароль'),
    newPassword: z
      .string()
      .min(6, 'Не менее 6 символов')
      .max(255, 'Не более 255 символов'),
    confirmPassword: z.string().min(1, 'Повторите новый пароль'),
  })
  .superRefine((values, ctx) => {
    if (values.newPassword !== values.confirmPassword) {
      ctx.addIssue({
        code: 'custom',
        path: ['confirmPassword'],
        message: 'Пароли не совпадают',
      });
    }
  });

type PasswordFormValues = z.infer<typeof PASSWORD_SCHEMA>;


function emptyToPayload(values: ProfileFormValues) {
  return values;
}

function PasswordChangeCard() {
  const mutation = useChangePasswordMutation();
  const {
    register,
    handleSubmit,
    setError,
    reset,
    formState: { errors, isValid, isSubmitting },
  } = useForm<PasswordFormValues>({
    resolver: standardSchemaResolver(PASSWORD_SCHEMA),
    mode: 'onChange',
    defaultValues: { currentPassword: '', newPassword: '', confirmPassword: '' },
  });

  const submit = handleSubmit(async (values) => {
    try {
      await mutation.mutateAsync({
        currentPassword: values.currentPassword,
        newPassword: values.newPassword,
      });
      reset();
      notifySuccess('Пароль изменён', 'Войдите с новым паролем');
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, setError);
        return;
      }
      if (error instanceof ApiError && error.status === 422) {
        setError('currentPassword', { type: 'server', message: error.message });
        return;
      }
      notifyError(
        'Не удалось изменить пароль',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  return (
    <ContentCard ariaLabel="Смена пароля" className={styles.formCard}>
      <form className={styles.stack} onSubmit={submit} noValidate aria-label="Смена пароля">
        <div className={styles.metaRow}>
          <div className={styles.metaItem}>
            <Text variant="subheader-2" as="span">Смена пароля</Text>
            <Text className={styles.metaLabel} as="span">
              После смены пароля все активные сессии будут завершены.
            </Text>
          </div>
        </div>

        <div className={styles.grid}>
          <TextInput
            label="Текущий пароль"
            type="password"
            autoComplete="current-password"
            {...register('currentPassword')}
            validationState={errors.currentPassword ? 'invalid' : undefined}
            errorMessage={errors.currentPassword?.message}
            qa="profile-password-current"
          />
          <TextInput
            label="Новый пароль"
            type="password"
            autoComplete="new-password"
            {...register('newPassword')}
            validationState={errors.newPassword ? 'invalid' : undefined}
            errorMessage={errors.newPassword?.message}
            qa="profile-password-new"
          />
          <TextInput
            label="Подтвердите новый пароль"
            type="password"
            autoComplete="new-password"
            {...register('confirmPassword')}
            validationState={errors.confirmPassword ? 'invalid' : undefined}
            errorMessage={errors.confirmPassword?.message}
            qa="profile-password-confirm"
          />
        </div>

        <div className={styles.actions}>
          <Button
            view="action"
            type="submit"
            disabled={!isValid}
            loading={isSubmitting || mutation.isPending}
            qa="profile-password-save"
          >
            Изменить пароль
          </Button>
        </div>
      </form>
    </ContentCard>
  );
}

/** Self-profile page: GET /auth/me + PATCH /auth/me. Available to any authenticated user. */
export function ProfilePage() {
  const meQuery = useMeQuery(true);
  const updateMutation = useUpdateProfileMutation();

  const {
    register,
    handleSubmit,
    setError,
    reset,
    formState: { errors, isValid, isSubmitting },
  } = useForm<ProfileFormValues>({
    resolver: standardSchemaResolver(PROFILE_SCHEMA),
    mode: 'onChange',
  });

  useEffect(() => {
    if (meQuery.data) {
      reset({
        lastName: meQuery.data.lastName ?? '',
        firstName: meQuery.data.firstName ?? '',
        middleName: meQuery.data.middleName ?? '',
        email: meQuery.data.email,
        phone: meQuery.data.phone ?? '',
      });
    }
  }, [meQuery.data, reset]);

  const submit = handleSubmit(async (values) => {
    try {
      await updateMutation.mutateAsync(emptyToPayload(values));
      notifySuccess('Профиль сохранён');
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, setError);
        return;
      }
      notifyError(
        'Не удалось сохранить профиль',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  let content: React.ReactNode;
  if (meQuery.isLoading) {
    content = <SectionLoader />;
  } else if (meQuery.isError) {
    content = <ErrorState message={meQuery.error.message} onRetry={() => void meQuery.refetch()} />;
  } else if (!meQuery.data) {
    content = (
      <ErrorState
        message="Не удалось загрузить профиль"
        onRetry={() => void meQuery.refetch()}
      />
    );
  } else {
    const { userId } = meQuery.data;
    content = (
      <ContentCard ariaLabel="Форма профиля" className={styles.formCard}>
        <form className={styles.stack} onSubmit={submit} noValidate aria-label="Профиль пользователя">
          <div className={styles.metaRow}>
            <div className={styles.metaItem}>
              <Text className={styles.metaLabel} as="span">ID пользователя</Text>
              <Text variant="code-2" qa="profile-user-id">{userId}</Text>
            </div>
          </div>

          <div className={styles.grid}>
            <TextInput
              label="Фамилия"
              placeholder="Иванов"

              {...register('lastName')}
              validationState={errors.lastName ? 'invalid' : undefined}
              errorMessage={errors.lastName?.message}
              qa="profile-last-name"
            />
            <TextInput
              label="Имя"
              placeholder="Иван"

              {...register('firstName')}
              validationState={errors.firstName ? 'invalid' : undefined}
              errorMessage={errors.firstName?.message}
              qa="profile-first-name"
            />
            <TextInput
              label="Отчество"
              placeholder="Иванович"

              {...register('middleName')}
              validationState={errors.middleName ? 'invalid' : undefined}
              errorMessage={errors.middleName?.message}
              qa="profile-middle-name"
            />
            <TextInput
              label="Email"
              placeholder="user@example.com"

              autoComplete="email"
              {...register('email')}
              validationState={errors.email ? 'invalid' : undefined}
              errorMessage={errors.email?.message}
              qa="profile-email"
            />
            <TextInput
              label="Номер телефона"
              placeholder="+7 900 123-45-67"

              {...register('phone')}
              validationState={errors.phone ? 'invalid' : undefined}
              errorMessage={errors.phone?.message}
              qa="profile-phone"
            />
          </div>

          <div className={styles.actions}>
            <Button
              view="action"
              type="submit"
              disabled={!isValid}
              loading={isSubmitting || updateMutation.isPending}
              qa="profile-save"
            >
              Сохранить
            </Button>
          </div>
        </form>
      </ContentCard>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Профиль пользователя"
        subtitle="Ваши персональные данные: фамилия, имя, отчество, email и номер телефона"
      />
      {content}
      {meQuery.data ? <PasswordChangeCard /> : null}
      {meQuery.data ? <BotLinkCard roles={meQuery.data.roles} /> : null}
    </div>
  );
}