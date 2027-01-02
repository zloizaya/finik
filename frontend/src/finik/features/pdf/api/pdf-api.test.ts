import { describe, expect, it } from 'vitest';
import { fallbackName } from './pdf-api';

describe('PDF fallback filenames', () => {
  it('builds Russian document names with number and date', () => {
    expect(fallbackName('invoice', 1, '135', '2027-01-01')).toBe(
      'Счет 135 от 01.01.2027.pdf',
    );
    expect(fallbackName('act', 1, '135', '2027-01-01')).toBe('Акт 135 от 01.01.2027.pdf');
    expect(fallbackName('contract', 1, 'CT-1', '2027-01-01')).toBe(
      'Договор CT-1 от 01.01.2027.pdf',
    );
    expect(fallbackName('vat-invoice', 1, 'СФ-1', '2027-01-01')).toBe(
      'Счет-фактура СФ-1 от 01.01.2027.pdf',
    );
  });

  it('omits missing parts and sanitizes forbidden characters', () => {
    expect(fallbackName('invoice', 1, null, '2027-01-01')).toBe(
      'Счет от 01.01.2027.pdf',
    );
    expect(fallbackName('invoice', 1, 'A/B:C', null)).toBe('Счет A-B-C.pdf');
    expect(
      fallbackName('document', 10, 'UPD-1', '2027-01-01', 'УПД'),
    ).toBe('УПД UPD-1 от 01.01.2027.pdf');
  });
});
