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
import { Button, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { MagicWand } from '@gravity-ui/icons';
import type { CreateUserPayload, UpdateUserPayload, User } from '../../../entities/user';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError } from '../../../shared/lib/toasts';
import { generatePassword } from '../lib/password';
import styles from './user-form-modal.module.css';

function buildSchema(mode: 'create' | 'edit') {
  const password = mode === 'create'
    ? z.string().trim().min(6, 'Не короче 6 символов').max(255, 'Не больше 255 символов')
    : z
        .string()
        .trim()
        .max(255, 'Не больше 255 символов')
        .refine((value) => value === '' || value.length >= 6, 'Не короче 6 символов');
  return z.object({
    email: z
      .string()
      .trim()
      .min(1, 'Введите email')
      .max(255, 'Не больше 255 символов')
      .email('Некорректный email'),
    password,
    role: z.string(),
    lastName: z.string().trim().max(100, 'Не больше 100 символов'),
    firstName: z.string().trim().max(100, 'Не больше 100 символов'),
    middleName: z.string().trim().max(100, 'Не больше 100 символов'),
    phone: z.string().trim().max(32, 'Не больше 32 символов'),
  });
}

type UserFormValues = z.infer<ReturnType<typeof buildSchema>>;

export interface UserFormModalProps {
  open: boolean;
  mode: 'create' | 'edit';
  /** Existing user — only for edit mode. */
  user?: User | null;
  /** All available RBAC role names (for the role select). */
  roles: string[];
  onClose: () => void;
  /** Create: POST /users; Edit: PATCH /users/{id}. */
  onSubmit: (payload: CreateUserPayload | UpdateUserPayload) => Promise<void>;
}

/** Create/edit user dialog: email (identifier), password (with generator), role and profile fields. */
export function UserFormModal({ open, mode, user, roles, onClose, onSubmit }: UserFormModalProps) {
  const isCreate = mode === 'create';

  const {
    watch,
    setValue,
    handleSubmit,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<UserFormValues>({
    resolver: standardSchemaResolver(buildSchema(mode)),
    defaultValues: {
      email: '',
      password: '',
      role: '',
      lastName: '',
      firstName: '',
      middleName: '',
      phone: '',
    },
  });

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const emailValue = watch('email');
  const passwordValue = watch('password');
  const roleValue = watch('role');
  const lastNameValue = watch('lastName');
  const firstNameValue = watch('firstName');
  const middleNameValue = watch('middleName');
  const phoneValue = watch('phone');

  useEffect(() => {
    if (!open) return;
    reset({
      email: user?.email ?? '',
      password: '',
      role: isCreate ? '' : user?.roles[0] ?? '',
      lastName: user?.lastName ?? '',
      firstName: user?.firstName ?? '',
      middleName: user?.middleName ?? '',
      phone: user?.phone ?? '',
    });
  }, [open, isCreate, user, reset]);

  const handleGeneratePassword = () => {
    setValue('password', generatePassword(), { shouldValidate: true });
  };

  const submit = handleSubmit(async (values) => {
    const profileFields = {
      lastName: values.lastName,
      firstName: values.firstName,
      middleName: values.middleName,
      email: values.email,
      phone: values.phone,
    };
    const payload: CreateUserPayload | UpdateUserPayload = {
      ...profileFields,
      ...(values.role !== '' ? { role: values.role } : {}),
    };
    if (isCreate) {
      Object.assign(payload, { password: values.password });
    } else if (values.password !== '') {
      Object.assign(payload, { password: values.password });
    }
    try {
      await onSubmit(payload);
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, setError);
        return;
      }
      notifyError('Не удалось сохранить пользователя', error instanceof Error ? error.message : undefined);
    }
  });

  const roleOptions = roles.map((role) => ({ value: role, content: role }));

  return (
    <Dialog open={open} onClose={onClose} qa="user-form-dialog" size="l">
      <Dialog.Header caption={isCreate ? 'Новый пользователь' : `Пользователь «${user?.email ?? ''}»`} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label={isCreate ? 'Форма создания пользователя' : 'Форма изменения пользователя'}>
          <div className={styles.stack}>
            <TextInput
              label="Email"
              placeholder="auditor@example.com"
              type="email"
              autoComplete="email"
              value={emailValue}
              onUpdate={(value) => setValue('email', value)}
              validationState={errors.email ? 'invalid' : undefined}
              errorMessage={errors.email?.message}
              qa="user-email-input"
            />

            <div className={styles.passwordRow}>
              <TextInput
                label="Пароль"
                placeholder={isCreate ? 'Минимум 6 символов' : 'Не менять'}
                type="password"
                autoComplete="new-password"
                value={passwordValue}
                onUpdate={(value) => setValue('password', value)}
                validationState={errors.password ? 'invalid' : undefined}
                errorMessage={errors.password?.message}
                qa="user-password-input"
              />
              <Button
                view="outlined"
                onClick={handleGeneratePassword}
                qa="user-generate-password"
              >
                <MagicWand width={16} height={16} />
                Сгенерировать
              </Button>
            </div>

            <Select
              placeholder={isCreate ? 'Без роли' : 'Не менять'}
              width="max"
              value={roleValue ? [roleValue] : []}
              onUpdate={(values) => setValue('role', values[0] ?? '')}
              options={roleOptions}
              qa="user-role-select"
            />

            <div className={styles.grid}>
              <TextInput
                label="Фамилия"
                placeholder="Иванов"
                value={lastNameValue}
                onUpdate={(value) => setValue('lastName', value)}
                validationState={errors.lastName ? 'invalid' : undefined}
                errorMessage={errors.lastName?.message}
                qa="user-last-name-input"
              />
              <TextInput
                label="Имя"
                placeholder="Иван"
                value={firstNameValue}
                onUpdate={(value) => setValue('firstName', value)}
                validationState={errors.firstName ? 'invalid' : undefined}
                errorMessage={errors.firstName?.message}
                qa="user-first-name-input"
              />
              <TextInput
                label="Отчество"
                placeholder="Иванович"
                value={middleNameValue}
                onUpdate={(value) => setValue('middleName', value)}
                validationState={errors.middleName ? 'invalid' : undefined}
                errorMessage={errors.middleName?.message}
                qa="user-middle-name-input"
              />
              <TextInput
                label="Номер телефона"
                placeholder="+7 900 123-45-67"
                autoComplete="tel"
                value={phoneValue}
                onUpdate={(value) => setValue('phone', value)}
                validationState={errors.phone ? 'invalid' : undefined}
                errorMessage={errors.phone?.message}
                qa="user-phone-input"
              />
            </div>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isCreate ? 'Создать' : 'Сохранить'}
        loading={isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'user-submit' }}
      />
    </Dialog>
  );
}