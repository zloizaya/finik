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

import { useState, type FormEvent } from 'react';
import { Button, Text, TextInput } from '@gravity-ui/uikit';
import { ContentCard, SectionLoader } from '../../shared/ui';
import { useAskAssistantMutation } from '../../features/assistant/api/assistant-api';
import { useSectionGrant } from './use-section-grant';
import { ASSISTANT_QUICK_QUESTIONS } from '../../entities/assistant';
import styles from './dashboard-page.module.css';

const MIN_QUESTION_LENGTH = 3;

/**
 * Виджет «Финансовый ассистент» (N5.5): вопрос в свободной форме плюс быстрые
 * чипсы по гарантированным интентам парсера. Нераспознанный вопрос — 422 —
 * показывается локально, запрос уходит с silentForbidden и не уводит со страницы.
 */
export function AssistantSection() {
  const enabled = useSectionGrant('assistant');
  const [question, setQuestion] = useState('');
  const ask = useAskAssistantMutation();

  if (!enabled) return null;

  const askQuestion = (value: string) => {
    const trimmed = value.trim();
    if (trimmed.length < MIN_QUESTION_LENGTH || ask.isPending) return;
    ask.mutate(trimmed);
  };

  const onSubmit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    askQuestion(question);
  };

  const answer = ask.data;

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-assistant">
        <div className={styles.sectionHeader}>
          <Text variant="subheader-3">Финансовый ассистент</Text>
          <Text variant="caption-1" color="secondary">
            вопрос о данных системы
          </Text>
        </div>

        <div className={styles.statGrid} data-qa="dashboard-assistant-quick">
          {ASSISTANT_QUICK_QUESTIONS.map((quick) => (
            <Button
              key={quick.intent}
              view="outlined"
              size="s"
              disabled={ask.isPending}
              onClick={() => {
                setQuestion(quick.question);
                askQuestion(quick.question);
              }}
              qa={`assistant-quick-${quick.intent}`}
            >
              {quick.question}
            </Button>
          ))}
        </div>

        <form onSubmit={onSubmit} className={styles.sectionHeader} data-qa="dashboard-assistant-form">
          <TextInput
            value={question}
            onUpdate={(value) => setQuestion(value)}
            placeholder="Например: сколько потратили в этом месяце?"
            qa="assistant-question-input"
          />
          <Button
            type="submit"
            view="action"
            size="s"
            loading={ask.isPending}
            disabled={question.trim().length < MIN_QUESTION_LENGTH}
            qa="assistant-ask"
          >
            Спросить
          </Button>
        </form>

        {ask.isPending ? <SectionLoader /> : null}

        {ask.isError ? (
          <Text variant="body-2" className={styles.statValueDanger} data-qa="dashboard-assistant-error">
            {ask.error.message}
          </Text>
        ) : null}

        {answer ? (
          <div data-qa="dashboard-assistant-answer">
            <Text variant="body-1">{answer.answer}</Text>
            <Text variant="caption-1" color="secondary">
              Источник: {answer.sourceEndpoint} · intent: {answer.intent}
            </Text>
          </div>
        ) : null}
      </div>
    </ContentCard>
  );
}
