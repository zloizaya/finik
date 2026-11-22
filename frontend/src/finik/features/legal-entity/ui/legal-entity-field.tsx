'use client';

import { Text } from '@gravity-ui/uikit';
import { LegalEntitySelect } from './legal-entity-select';

export function LegalEntityField({
  value,
  onChange,
  label = 'Юрлицо',
}: {
  value: number | null;
  onChange: (value: number | null) => void;
  label?: string;
}) {
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>
      <Text variant="caption-1" color="secondary">{label}</Text>
      <LegalEntitySelect
        value={value}
        onChange={onChange}
        emptyLabel="Доступно для всех"
        qa="legal-entity-field"
      />
    </div>
  );
}
