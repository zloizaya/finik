'use client';

import { Select, Text } from '@gravity-ui/uikit';
import { useAllLegalEntitiesQuery } from '../api/legal-entity-api';

export function LegalEntityField({
  value,
  onChange,
  label = 'Юрлицо',
}: {
  value: number | null;
  onChange: (value: number | null) => void;
  label?: string;
}) {
  const query = useAllLegalEntitiesQuery();
  const options = query.data ?? [];
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>
      <Text variant="caption-1" color="secondary">{label}</Text>
      <Select
        width="max"
        value={[value ? String(value) : 'all']}
        onUpdate={(values) => {
          const next = values[0] ?? 'all';
          onChange(next === 'all' ? null : Number(next));
        }}
        qa="legal-entity-field"
        options={[
          { value: 'all', content: 'Доступно для всех' },
          ...options.map((entity) => ({ value: String(entity.id), content: entity.name })),
        ]}
      />
    </div>
  );
}
