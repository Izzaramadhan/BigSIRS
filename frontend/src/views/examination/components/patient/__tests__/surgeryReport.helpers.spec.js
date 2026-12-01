import { describe, expect, it } from 'vitest';
import {
  buildSurgeryReportPayload,
  createEmptySurgeryReport,
  hasUnsavedSurgeryReportDraft,
  normalizeSurgeryReportFromRecord
} from '../surgeryReport.helpers';

describe('surgeryReport.helpers', () => {
  it('membuat struktur laporan operasi kosong default', () => {
    expect(createEmptySurgeryReport()).toEqual({
      pre_op_diagnosis: '',
      post_op_diagnosis: '',
      findings: ''
    });
  });

  it('menormalkan laporan operasi dari respons getExamination (string maupun objek)', () => {
    expect(normalizeSurgeryReportFromRecord(null)).toEqual({
      report: createEmptySurgeryReport(),
      isPersisted: false
    });

    expect(
      normalizeSurgeryReportFromRecord({
        surgery_report: 'Eksisi lipoma selesai tanpa komplikasi.'
      })
    ).toEqual({
      report: {
        pre_op_diagnosis: '',
        post_op_diagnosis: '',
        findings: 'Eksisi lipoma selesai tanpa komplikasi.'
      },
      isPersisted: true
    });

    expect(
      normalizeSurgeryReportFromRecord({
        surgeries: {
          report: {
            pre_op_diagnosis: 'Lipoma antebrachii',
            post_op_diagnosis: 'Post eksisi lipoma',
            findings: 'Perdarahan minimal.'
          }
        }
      })
    ).toEqual({
      report: {
        pre_op_diagnosis: 'Lipoma antebrachii',
        post_op_diagnosis: 'Post eksisi lipoma',
        findings: 'Perdarahan minimal.'
      },
      isPersisted: true
    });
  });

  it('menyusun payload bersih dan mendeteksi status draf belum tersimpan', () => {
    expect(
      buildSurgeryReportPayload({
        pre_op_diagnosis: '  Pre Op ',
        post_op_diagnosis: ' Post Op ',
        findings: '  Temuan klinis  '
      })
    ).toEqual({
      pre_op_diagnosis: 'Pre Op',
      post_op_diagnosis: 'Post Op',
      findings: 'Temuan klinis'
    });

    expect(hasUnsavedSurgeryReportDraft({ findings: 'Catatan draf' }, '', false)).toBe(true);
    expect(hasUnsavedSurgeryReportDraft({ findings: 'Tersimpan' }, 'Tersimpan', true)).toBe(false);
    expect(hasUnsavedSurgeryReportDraft({ findings: 'Diubah' }, 'Tersimpan', true)).toBe(true);
  });
});
