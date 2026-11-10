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
import { Button, Card, Flex, Text, TextInput } from '@gravity-ui/uikit';
import { useAskAssistantMutation } from '../../features/assistant/api/assistant-api';
import { useSectionGrant } from './use-section-grant';
import { ASSISTANT_QUICK_QUESTIONS } from '../../entities/assistant';
import styles from './dashboard-page.module.css';

const MIN_QUESTION_LENGTH = 3;

/**
 * Виджет «Спросите Finik»: вопрос в свободной форме плюс быстрые чипсы
 * по гарантированным интентам парсера. Поведение отправки и роутинг ответа
 * не менялись — только компактная композиция.
 */
export function AssistantSection({ className }: { className?: string }) {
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
    <Card
      view="outlined"
      className={[styles.card, className].filter(Boolean).join(' ')}
      qa="dashboard-assistant"
    >
      <Flex direction="column" gap="3" className={styles.cardFill}>
        <div className={styles.assistantGrid}>
          <form
            onSubmit={onSubmit}
            className={styles.assistantForm}
            data-qa="dashboard-assistant-form"
          >
            <Text as="h2" variant="subheader-2">
              Спросите Finik
            </Text>
            <div className={styles.assistantInputRow}>
              <div className={styles.assistantInput}>
                <TextInput
                  value={question}
                  onUpdate={(value) => setQuestion(value)}
                  placeholder="Например: сколько потратили в этом месяце?"
                  qa="assistant-question-input"
                />
              </div>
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
            </div>
          </form>

          <div className={styles.assistantChips} data-qa="dashboard-assistant-quick">
            <Text variant="caption-1" color="secondary">
              Быстрые вопросы
            </Text>
            <div className={styles.chipScroll}>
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
          </div>
        </div>

        {ask.isPending ? (
          <Text variant="caption-1" color="secondary">
            Спрашиваю…
          </Text>
        ) : null}

        {ask.isError ? (
          <Text variant="body-2" className={styles.valueDanger} qa="dashboard-assistant-error">
            {ask.error.message}
          </Text>
        ) : null}

        {answer ? (
          <div className={styles.assistantAnswer} data-qa="dashboard-assistant-answer">
            <Text variant="body-1">{answer.answer}</Text>
            <Text variant="caption-1" color="secondary">
              Источник: {answer.sourceEndpoint} · intent: {answer.intent}
            </Text>
          </div>
        ) : null}
      </Flex>
    </Card>
  );
}
